<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Verifikasi token Cloudflare Turnstile.
 *
 * Ini SATU-SATUNYA tempat yang boleh memanggil endpoint siteverify
 * (prinsip A1 di docs/architecture/cloudflare-turnstile/03-architecture.md).
 * Bentuk kelas mengikuti App\Services\GoogleTokenVerifier yang sudah ada:
 * kredensial dari config(), panggilan HTTP dengan timeout eksplisit,
 * Log saat gagal, dan hasil berupa array.
 *
 * ATURAN KEAMANAN:
 * - Token TIDAK PERNAH disimpan sebagai nilai asli; cache memakai hash.
 * - Token TIDAK PERNAH masuk log, utuh maupun terpotong.
 * - Token sekali pakai: cache key memuat action, sehingga token untuk
 *   "register" tidak dapat dipakai ulang untuk "login".
 */
class TurnstileVerifier
{
    private const ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /**
     * Verifikasi token Turnstile.
     *
     * @param  string  $token  Nilai cf-turnstile-response dari klien.
     * @param  string  $action Aksi yang diharapkan (register|login|password_reset|otp_resend).
     * @param  string|null  $remoteIp  Hanya dikirim bila config memercayai IP kita.
     * @return array{success: bool, code: string, error_codes: array<int,string>, hostname: ?string, action: ?string, cached: bool}
     */
    public function verify(string $token, string $action, ?string $remoteIp = null): array
    {
        $secret = (string) config('services.turnstile.secret');

        // Konfigurasi rusak: lebih baik menolak dengan kode yang jelas daripada
        // mengirim permintaan yang pasti gagal.
        if ($secret === '') {
            Log::error('Turnstile secret key belum diisi di environment.');

            return $this->result(false, 'captcha_unavailable');
        }

        $cacheKey = $this->cacheKey($token, $action);

        // Retry jaringan untuk token yang SAMA pada aksi yang SAMA.
        // Ini bukan izin memakai ulang token: kunci memuat action, dan token
        // hanya pernah dipakai untuk satu operasi.
        $cached = Cache::get($cacheKey);
        if (is_array($cached) && ($cached['success'] ?? false) === true) {
            return $cached + ['cached' => true];
        }

        $payload = [
            'secret' => $secret,
            'response' => $token,
            // idempotency_key dipakai Cloudflare untuk mengenali RETRY atas token
            // yang sama, agar tidak muncul "timeout-or-duplicate" palsu saat
            // koneksi kita terputus di tengah jalan.
            'idempotency_key' => $this->idempotencyKey($token, $action),
        ];

        if ($remoteIp !== null && $remoteIp !== '' && config('services.turnstile.send_remote_ip')) {
            $payload['remoteip'] = $remoteIp;
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('services.turnstile.timeout', 5))
                ->post(self::ENDPOINT, $payload);
        } catch (Throwable $e) {
            Log::warning('Turnstile siteverify tidak dapat dihubungi', [
                'action' => $action,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return $this->result(false, 'captcha_unavailable');
        }

        if (! $response->successful()) {
            Log::warning('Turnstile siteverify HTTP error', [
                'action' => $action,
                'status' => $response->status(),
            ]);

            return $this->result(false, 'captcha_unavailable');
        }

        $body = $response->json() ?: [];
        $result = $this->evaluate($body, $action);

        // Hanya verdict SUKSES yang di-cache. Verdict gagal tidak, agar pengguna
        // dapat langsung mencoba lagi dengan token baru.
        if ($result['success']) {
            Cache::put(
                $cacheKey,
                $result,
                (int) config('services.turnstile.verdict_ttl', 300)
            );
        }

        return $result;
    }

    /**
     * @param  array<string,mixed>  $body
     */
    private function evaluate(array $body, string $expectedAction): array
    {
        $success = ($body['success'] ?? false) === true;
        $errorCodes = (array) ($body['error-codes'] ?? []);
        $hostname = isset($body['hostname']) ? (string) $body['hostname'] : null;
        $action = isset($body['action']) ? (string) $body['action'] : null;

        if (! $success) {
            // invalid-input-secret berarti konfigurasi KITA yang rusak, bukan
            // pengguna yang salah. Dilaporkan sebagai error agar alarm menyala.
            if (in_array('invalid-input-secret', $errorCodes, true)
                || in_array('missing-input-secret', $errorCodes, true)) {
                Log::error('Turnstile menolak secret key — periksa TURNSTILE_SECRET_KEY', [
                    'error_codes' => $errorCodes,
                ]);

                return $this->result(false, 'captcha_unavailable', $errorCodes, $hostname, $action);
            }

            Log::info('Turnstile menolak token', [
                'action' => $expectedAction,
                'error_codes' => $errorCodes,
            ]);

            return $this->result(false, 'captcha_invalid', $errorCodes, $hostname, $action);
        }

        // 1. Hostname — menolak token yang diambil dari domain lain.
        $expected = (array) config('services.turnstile.expected_hostnames', []);
        if ($expected !== []) {
            if ($hostname === null || ! in_array($hostname, $expected, true)) {
                Log::error('Turnstile hostname tidak sesuai', [
                    'expected' => $expected,
                    'received' => $hostname,
                    'action' => $expectedAction,
                ]);

                return $this->result(false, 'captcha_hostname_mismatch', [], $hostname, $action);
            }
        }

        // 2. Action — memastikan token untuk 'login' tidak dipakai di 'register'.
        if ($action !== null && $action !== '' && $action !== $expectedAction) {
            Log::warning('Turnstile action tidak sesuai', [
                'expected' => $expectedAction,
                'received' => $action,
            ]);

            return $this->result(false, 'captcha_action_mismatch', [], $hostname, $action);
        }

        return $this->result(true, 'ok', [], $hostname, $action);
    }

    /**
     * @param  array<int,string>  $errorCodes
     */
    private function result(
        bool $success,
        string $code,
        array $errorCodes = [],
        ?string $hostname = null,
        ?string $action = null
    ): array {
        return [
            'success' => $success,
            'code' => $code,
            'error_codes' => $errorCodes,
            'hostname' => $hostname,
            'action' => $action,
            'cached' => false,
        ];
    }

    /**
     * Cache key memuat ACTION.
     *
     * Tanpa action di dalam kunci, token yang sah untuk "register" akan
     * menghasilkan cache hit saat dipakai untuk "login" — dan token sekali
     * pakai berubah menjadi token serbaguna selama 300 detik. Bengkokan itu
     * yang dicegah di sini.
     */
    private function cacheKey(string $token, string $action): string
    {
        return 'turnstile:v1:'.hash('sha256', $action.'|'.$token);
    }

    /**
     * idempotency_key deterministik: stabil untuk token yang sama, berbeda
     * untuk token baru. Cloudflare memerlukan bentuk UUID.
     */
    private function idempotencyKey(string $token, string $action): string
    {
        $h = hash('sha256', 'turnstile-idem:'.$action.'|'.$token);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($h, 0, 8),
            substr($h, 8, 4),
            substr($h, 12, 4),
            substr($h, 16, 4),
            substr($h, 20, 12)
        );
    }
}
