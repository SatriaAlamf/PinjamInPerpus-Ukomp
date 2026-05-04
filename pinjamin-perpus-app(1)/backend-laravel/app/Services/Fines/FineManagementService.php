<?php

namespace App\Services\Fines;

use App\Models\Borrowing;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Models\Notification;
use Illuminate\Support\Facades\DB;

class FineManagementService
{
    public function __construct(
        private readonly \App\Services\Fines\FineCalculatorService $calculator,
        private readonly MidtransService $midtransService,
    ) {
    }

    public function generateFromReturn(Borrowing $borrowing, string $bookCondition = 'good', ?int $processedBy = null): ?FineCase
    {
        $charges = $this->calculator->buildChargesForReturn($borrowing, $bookCondition);

        if (empty($charges)) {
            return null;
        }

        return DB::transaction(function () use ($borrowing, $bookCondition, $processedBy, $charges) {
            $fineCase = FineCase::create([
                'code' => $this->generateFineCode(),
                'member_id' => $borrowing->member_id,
                'borrowing_id' => $borrowing->id,
                'status' => 'unpaid',
                'origin' => 'automatic',
                'currency' => 'IDR',
                'issued_at' => now(),
                'created_by_user_id' => $processedBy,
                'notes' => 'Denda otomatis saat pengembalian buku',
                'metadata' => [
                    'book_condition' => $bookCondition,
                ],
            ]);

            foreach ($charges as $charge) {
                $fineCase->charges()->create($charge);
            }

            $fineCase->recalculateAmounts();

            // Keep legacy compatibility with previous schema.
            $borrowing->update(['fine' => $fineCase->subtotal_amount]);

            $this->syncMemberOutstandingFines($borrowing->member()->firstOrFail());

            Notification::createForMember(
                $borrowing->member_id,
                'Denda Baru Diterbitkan',
                'Anda memiliki denda baru sebesar Rp ' . number_format($fineCase->outstanding_amount, 0, ',', '.') . '. Silakan segera melakukan pembayaran.',
                'fine',
                [
                    'fine_case_id' => $fineCase->id,
                    'fine_code' => $fineCase->code,
                    'borrowing_id' => $borrowing->id,
                ]
            );

            return $fineCase->load('charges');
        });
    }

    public function createManualFine(Member $member, array $charges, ?int $createdBy = null, ?string $notes = null): FineCase
    {
        return DB::transaction(function () use ($member, $charges, $createdBy, $notes) {
            $fineCase = FineCase::create([
                'code' => $this->generateFineCode(),
                'member_id' => $member->id,
                'status' => 'unpaid',
                'origin' => 'manual',
                'currency' => 'IDR',
                'issued_at' => now(),
                'created_by_user_id' => $createdBy,
                'notes' => $notes,
            ]);

            foreach ($charges as $charge) {
                $fineCase->charges()->create($charge);
            }

            $fineCase->recalculateAmounts();
            $this->syncMemberOutstandingFines($member->fresh());

            Notification::createForMember(
                $member->id,
                'Denda Tambahan Diterbitkan',
                'Admin menambahkan denda sebesar Rp ' . number_format($fineCase->outstanding_amount, 0, ',', '.') . '.',
                'fine',
                [
                    'fine_case_id' => $fineCase->id,
                    'fine_code' => $fineCase->code,
                ]
            );

            return $fineCase->load('charges');
        });
    }

    public function applyManualPayment(FineCase $fineCase, int $amount, string $manualMethod, ?int $processedBy = null, ?string $notes = null): FineTransaction
    {
        return DB::transaction(function () use ($fineCase, $amount, $manualMethod, $processedBy, $notes) {
            $payAmount = min($amount, $fineCase->outstanding_amount);

            $transaction = FineTransaction::create([
                'payment_code' => $this->generatePaymentCode('MAN'),
                'fine_case_id' => $fineCase->id,
                'member_id' => $fineCase->member_id,
                'method' => 'manual',
                'status' => 'paid',
                'requested_amount' => $payAmount,
                'paid_amount' => $payAmount,
                'currency' => 'IDR',
                'manual_method' => $manualMethod,
                'notes' => $notes,
                'processed_by_user_id' => $processedBy,
                'paid_at' => now(),
            ]);

            $fineCase->recalculateAmounts();
            $member = $fineCase->member()->firstOrFail();
            $this->syncMemberOutstandingFines($member);

            Notification::createForMember(
                $member->id,
                'Pembayaran Denda Berhasil',
                'Pembayaran denda sebesar Rp ' . number_format($payAmount, 0, ',', '.') . ' telah dikonfirmasi.',
                'fine',
                [
                    'fine_case_id' => $fineCase->id,
                    'payment_id' => $transaction->id,
                    'payment_code' => $transaction->payment_code,
                ]
            );

            return $transaction;
        });
    }

    public function syncMemberOutstandingFines(Member $member): int
    {
        $outstanding = (int) FineCase::where('member_id', $member->id)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->sum('outstanding_amount');

        $member->fines = $outstanding;

        if ($outstanding > 0) {
            if ($member->status === 'active') {
                $member->status = 'blocked';
                $member->is_blocked_by_fine = true;
            }
        } elseif ($member->is_blocked_by_fine) {
            $member->status = 'active';
            $member->is_blocked_by_fine = false;
        }

        $member->save();

        return $outstanding;
    }

    public function hasOutstandingFines(Member $member): bool
    {
        return FineCase::where('member_id', $member->id)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->where('outstanding_amount', '>', 0)
            ->exists();
    }

    public function syncPendingGatewayTransactions(?int $memberId = null, int $limit = 20): int
    {
        $query = FineTransaction::query()
            ->with('fineCase.member')
            ->where('method', 'midtrans')
            ->where('status', 'pending')
            ->whereNotNull('gateway_order_id')
            ->orderByDesc('id')
            ->limit(max(1, $limit));

        if ($memberId !== null) {
            $query->where('member_id', $memberId);
        }

        $updated = 0;

        /** @var FineTransaction $transaction */
        foreach ($query->get() as $transaction) {
            $payload = $this->midtransService->fetchTransactionStatus((string) $transaction->gateway_order_id);

            if (!$payload || !isset($payload['transaction_status'])) {
                continue;
            }

            if ($this->applyGatewayStatus($transaction, $payload)) {
                $updated++;
            }
        }

        return $updated;
    }

    public function applyGatewayStatus(FineTransaction $transaction, array $payload): bool
    {
        $mappedStatus = $this->midtransService->mapGatewayStatus($payload);
        $statusChanged = $transaction->status !== $mappedStatus;

        DB::transaction(function () use ($transaction, $payload, $mappedStatus, $statusChanged) {
            $updates = [
                'status' => $mappedStatus,
                'gateway_transaction_id' => $payload['transaction_id'] ?? $transaction->gateway_transaction_id,
                'gateway_payment_type' => $payload['payment_type'] ?? $transaction->gateway_payment_type,
                'gateway_raw_response' => $payload,
            ];

            if ($mappedStatus === 'paid') {
                $grossAmount = (float) ($payload['gross_amount'] ?? $transaction->requested_amount ?? 0);
                $updates['paid_amount'] = (int) round($grossAmount);
                $updates['paid_at'] = $transaction->paid_at ?? now();
            }

            $transaction->update($updates);

            $fineCase = $transaction->fineCase()->firstOrFail();
            $fineCase->recalculateAmounts();
            $member = $fineCase->member()->firstOrFail();
            $this->syncMemberOutstandingFines($member);

            if (!$statusChanged) {
                return;
            }

            if ($mappedStatus === 'paid') {
                Notification::createForMember(
                    $fineCase->member_id,
                    'Pembayaran Denda Berhasil',
                    'Pembayaran online denda Anda telah berhasil diverifikasi.',
                    'fine',
                    [
                        'fine_case_id' => $fineCase->id,
                        'payment_id' => $transaction->id,
                        'order_id' => $transaction->gateway_order_id,
                    ]
                );
            }

            if (in_array($mappedStatus, ['failed', 'expired', 'cancelled'], true)) {
                Notification::createForMember(
                    $fineCase->member_id,
                    'Pembayaran Denda Belum Berhasil',
                    'Status pembayaran denda Anda: ' . strtoupper($mappedStatus) . '. Silakan lakukan retry pembayaran.',
                    'warning',
                    [
                        'fine_case_id' => $fineCase->id,
                        'payment_id' => $transaction->id,
                        'order_id' => $transaction->gateway_order_id,
                        'status' => $mappedStatus,
                    ]
                );
            }
        });

        return $statusChanged;
    }

    private function generateFineCode(): string
    {
        return 'FINE-' . now()->format('YmdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    private function generatePaymentCode(string $prefix = 'PAY'): string
    {
        return $prefix . '-' . now()->format('YmdHis') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }
}
