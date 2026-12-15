<?php

namespace App\Services\Fines;

use App\Models\FineCase;
use App\Models\FineTransaction;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class MidtransService
{
    public function createSnapTransaction(FineCase $fineCase): array
    {
        $fineCase->loadMissing(['member', 'charges']);

        // Midtrans requires gross_amount to equal sum(item_details).
        $payableAmount = (int) $fineCase->outstanding_amount;
        if ($payableAmount <= 0) {
            throw new \RuntimeException('Outstanding amount must be greater than zero.');
        }

        $serverKey = (string) config('services.midtrans.server_key');
        $snapBaseUrl = $this->resolveSnapBaseUrl();
        $expiryMinutes = max(5, (int) config('services.midtrans.expiry_minutes', 60));
        $callbackBaseUrl = rtrim((string) config('services.midtrans.callback_base_url', ''), '/');
        if ($callbackBaseUrl === '') {
            $callbackBaseUrl = rtrim((string) config('app.url', ''), '/');
        }

        $usePublicCallbacks = $this->isPublicCallbackBaseUrl($callbackBaseUrl);
        $enabledPayments = $this->resolveEnabledPayments();

        $orderId = $this->generateOrderId($fineCase);

        $payload = [
            'transaction_details' => [
                'order_id' => $orderId,
                'gross_amount' => $payableAmount,
            ],
            'customer_details' => [
                'first_name' => $fineCase->member->name,
                'email' => $fineCase->member->email,
                'phone' => $fineCase->member->phone,
            ],
            'callbacks' => [
                'finish' => $usePublicCallbacks ? $callbackBaseUrl.'/payment/finish' : null,
                'unfinish' => $usePublicCallbacks ? $callbackBaseUrl.'/payment/pending' : null,
                'error' => $usePublicCallbacks ? $callbackBaseUrl.'/payment/error' : null,
            ],
            'item_details' => [[
                'id' => 'fine-case-'.$fineCase->id,
                'price' => $payableAmount,
                'quantity' => 1,
                'name' => 'Pembayaran denda '.$fineCase->code,
            ]],
            'expiry' => [
                'start_time' => now()->format('Y-m-d H:i:s O'),
                'unit' => 'minute',
                'duration' => $expiryMinutes,
            ],
        ];

        $payload['callbacks'] = array_filter($payload['callbacks']);
        if ($enabledPayments !== []) {
            $payload['enabled_payments'] = $enabledPayments;
        }

        $response = Http::withBasicAuth($serverKey, '')
            ->acceptJson()
            ->post(rtrim($snapBaseUrl, '/').'/snap/v1/transactions', $payload);

        if (! $response->successful()) {
            Log::error('Midtrans Snap create transaction failed', [
                'status' => $response->status(),
                'response' => $response->json(),
                'order_id' => $orderId,
                'fine_case_id' => $fineCase->id,
            ]);

            $response->throw();
        }

        $response = $response->json();

        return [
            'order_id' => $orderId,
            'token' => $response['token'] ?? null,
            'redirect_url' => $response['redirect_url'] ?? null,
            'raw' => $response,
            'expires_at' => now()->addMinutes($expiryMinutes),
        ];
    }

    public function mapGatewayStatus(array $payload): string
    {
        $status = strtolower((string) ($payload['transaction_status'] ?? ''));

        return match ($status) {
            'settlement', 'capture' => 'paid',
            'pending' => 'pending',
            'expire' => 'expired',
            'cancel', 'deny' => 'cancelled',
            default => 'failed',
        };
    }

    public function isValidSignature(array $payload): bool
    {
        $expected = hash(
            'sha512',
            ($payload['order_id'] ?? '')
            .($payload['status_code'] ?? '')
            .($payload['gross_amount'] ?? '')
            .config('services.midtrans.server_key')
        );

        return hash_equals($expected, (string) ($payload['signature_key'] ?? ''));
    }

    public function storePendingTransaction(FineCase $fineCase, array $snap, ?string $notes = null): FineTransaction
    {
        return FineTransaction::create([
            'payment_code' => 'MID-'.now()->format('YmdHis').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
            'fine_case_id' => $fineCase->id,
            'member_id' => $fineCase->member_id,
            'method' => 'midtrans',
            'status' => 'pending',
            'requested_amount' => $fineCase->outstanding_amount,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'notes' => $notes,
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => $snap['order_id'],
            'gateway_raw_response' => $snap['raw'],
            'expires_at' => $snap['expires_at'],
        ]);
    }

    public function fetchTransactionStatus(string $orderId): ?array
    {
        $serverKey = (string) config('services.midtrans.server_key');
        $apiBaseUrl = rtrim($this->resolveApiBaseUrl(), '/');

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->timeout(8)
                ->acceptJson()
                ->get($apiBaseUrl.'/v2/'.urlencode($orderId).'/status');

            if ($response->status() === 404) {
                return null;
            }

            $response->throw();

            return $response->json();
        } catch (ConnectionException $e) {
            Log::warning('Midtrans status check connection failed', [
                'order_id' => $orderId,
                'message' => $e->getMessage(),
            ]);

            return null;
        } catch (RequestException $e) {
            Log::warning('Midtrans status check failed', [
                'order_id' => $orderId,
                'status' => $e->response?->status(),
                'response' => $e->response?->json(),
            ]);

            return null;
        }
    }

    /**
     * Susun ulang payload Snap dari transaksi pending yang sudah ada.
     *
     * Dipakai untuk menolak pembuatan order baru saat tagihan yang sama masih
     * punya transaksi aktif: klien menerima tautan yang sama, bukan order kedua
     * yang bisa membuat anggota membayar dua kali.
     *
     * @return array{order_id:string, token:?string, redirect_url:?string, expires_at:mixed}
     */
    public function reuseSnapTransaction(FineTransaction $transaction): array
    {
        $raw = is_array($transaction->gateway_raw_response) ? $transaction->gateway_raw_response : [];

        return [
            'order_id' => (string) $transaction->gateway_order_id,
            'token' => $raw['token'] ?? null,
            'redirect_url' => $raw['redirect_url'] ?? null,
            'expires_at' => $transaction->expires_at,
        ];
    }

    private function generateOrderId(FineCase $fineCase): string
    {
        return 'fine-'.$fineCase->id.'-'.now()->format('YmdHis').'-'.strtoupper(substr(bin2hex(random_bytes(2)), 0, 4));
    }

    /**
     * Host Snap (`app.sandbox.midtrans.com`). Berbeda dari host Core API
     * (`api.sandbox.midtrans.com`) yang dipakai untuk cek status transaksi.
     */
    private function resolveSnapBaseUrl(): string
    {
        $configured = trim((string) config('services.midtrans.base_url', ''));
        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        return config('services.midtrans.is_production')
            ? 'https://app.midtrans.com'
            : 'https://app.sandbox.midtrans.com';
    }

    private function resolveApiBaseUrl(): string
    {
        $configured = (string) config('services.midtrans.api_base_url', '');
        if ($configured !== '') {
            return $configured;
        }

        $baseUrl = (string) config('services.midtrans.base_url', 'https://app.sandbox.midtrans.com');

        return str_replace(
            ['https://app.sandbox.midtrans.com', 'https://app.midtrans.com'],
            ['https://api.sandbox.midtrans.com', 'https://api.midtrans.com'],
            $baseUrl,
        );
    }

    /**
     * @return array<int, string>
     */
    private function resolveEnabledPayments(): array
    {
        $configured = config('services.midtrans.enabled_payments');

        if (is_string($configured) && trim($configured) !== '') {
            $parts = array_map('trim', explode(',', $configured));

            return array_values(array_filter($parts, static fn (string $value) => $value !== ''));
        }

        if (is_array($configured)) {
            return array_values(array_filter(array_map(static fn ($value) => trim((string) $value), $configured)));
        }

        return [];
    }

    private function isPublicCallbackBaseUrl(string $url): bool
    {
        if ($url === '') {
            return false;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (! $host) {
            return false;
        }

        $host = strtolower($host);

        return ! in_array($host, ['localhost', '127.0.0.1', '::1'], true);
    }
}
