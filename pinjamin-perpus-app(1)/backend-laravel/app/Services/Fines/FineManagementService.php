<?php

namespace App\Services\Fines;

use App\Models\Borrowing;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class FineManagementService
{
    public function __construct(
        private readonly \App\Services\Fines\FineCalculatorService $calculator,
        private readonly MidtransService $midtransService,
    ) {}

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
                // Tenggat pelunasan (fine_due_days). Tanpa tenggat, anggota bisa
                // menunda pembayaran tanpa batas: tidak ada penalti progresif dan
                // tidak ada pengingat. Null bila admin memilih 0 hari.
                'due_at' => $this->resolveFineDueAt(),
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
                'Anda memiliki denda baru sebesar Rp '.number_format($fineCase->outstanding_amount, 0, ',', '.').'. Silakan segera melakukan pembayaran.',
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
                'due_at' => $this->resolveFineDueAt(),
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
                'Admin menambahkan denda sebesar Rp '.number_format($fineCase->outstanding_amount, 0, ',', '.').'.',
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
        $this->assertPaymentSettlesDebt($fineCase, $amount);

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
                'Pembayaran denda sebesar Rp '.number_format($payAmount, 0, ',', '.').' telah dikonfirmasi.',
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

    /**
     * Batalkan (void) pembayaran manual yang sudah tercatat.
     *
     * Dipakai ketika staff salah input nominal/metode. Baris transaksi TIDAK
     * dihapus — uang benar-benar berpindah dan harus tetap terlihat — tetapi
     * statusnya menjadi `cancelled` sehingga tidak lagi dihitung sebagai
     * pembayaran. Sisa denda kembali seperti sebelum pembayaran dan blokir
     * anggota otomatis aktif lagi bila masih ada tunggakan.
     *
     * Pembayaran gateway tidak boleh di-void dari sini: uangnya sudah masuk
     * ke Midtrans dan pengembaliannya harus lewat mekanisme refund gateway.
     */
    public function voidManualPayment(
        FineCase $fineCase,
        FineTransaction $transaction,
        string $reason,
        ?int $processedBy = null,
    ): FineTransaction {
        if ((int) $transaction->fine_case_id !== (int) $fineCase->id) {
            throw ValidationException::withMessages([
                'transaction' => 'Transaksi ini bukan milik kasus denda tersebut.',
            ]);
        }

        if ($transaction->method !== 'manual') {
            throw ValidationException::withMessages([
                'transaction' => 'Pembayaran online tidak bisa dibatalkan di aplikasi. Selesaikan lewat refund gateway.',
            ]);
        }

        if ($transaction->status !== 'paid') {
            throw ValidationException::withMessages([
                'transaction' => 'Hanya pembayaran berstatus lunas yang bisa dibatalkan.',
            ]);
        }

        $reason = trim($reason);

        if ($reason === '') {
            throw ValidationException::withMessages([
                'reason' => 'Alasan pembatalan wajib diisi untuk jejak audit.',
            ]);
        }

        return DB::transaction(function () use ($fineCase, $transaction, $reason, $processedBy) {
            $transaction->update([
                'status' => 'cancelled',
                'voided_at' => now(),
                'voided_by_user_id' => $processedBy,
                'void_reason' => $reason,
            ]);

            // Void mengubah sisa tagihan, sehingga tautan Snap yang masih aktif
            // untuk kasus ini menjadi tidak valid nominalnya. Batalkan juga di
            // sisi lokal agar tidak ada order menggantung yang bisa dibayar
            // dengan nominal lama.
            FineTransaction::query()
                ->where('fine_case_id', $fineCase->id)
                ->where('method', 'midtrans')
                ->where('status', 'pending')
                ->update([
                    'status' => 'cancelled',
                    'voided_at' => now(),
                    'voided_by_user_id' => $processedBy,
                    'void_reason' => 'Dibatalkan bersama void pembayaran manual',
                ]);

            $fineCase->recalculateAmounts();
            $member = $fineCase->member()->firstOrFail();
            $this->syncMemberOutstandingFines($member);

            Notification::createForMember(
                $member->id,
                'Pembayaran Denda Dibatalkan',
                'Pembayaran denda '.$transaction->payment_code.' dibatalkan oleh petugas'
                    .($reason !== '' ? ' ('.$reason.')' : '')
                    .'. Sisa tagihan kembali Rp '.number_format((int) $fineCase->outstanding_amount, 0, ',', '.').'.',
                'warning',
                [
                    'fine_case_id' => $fineCase->id,
                    'fine_code' => $fineCase->code,
                    'payment_id' => $transaction->id,
                    'void_reason' => $reason,
                ]
            );

            return $transaction->fresh();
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

    /**
     * Denda terbuka yang punya tenggat — dipakai command pengingat.
     *
     * @return \Illuminate\Database\Eloquent\Collection<int, FineCase>
     */
    public function openFinesWithDueDate()
    {
        return FineCase::query()
            ->whereNotNull('due_at')
            ->where('outstanding_amount', '>', 0)
            ->whereNotIn('status', ['paid', 'cancelled', 'expired'])
            ->orderBy('due_at')
            ->get();
    }

    /**
     * Transaksi gateway yang masih aktif untuk satu kasus denda.
     *
     * “Aktif” = status pending dan belum lewat masa berlaku. Dipakai sebelum
     * membuat order Snap baru supaya satu tagihan tidak punya dua tautan bayar
     * (anggota bisa membayar dua kali lalu sistem mencatat kelebihan bayar).
     */
    public function activeGatewayPayment(FineCase $fineCase): ?FineTransaction
    {
        return FineTransaction::query()
            ->where('fine_case_id', $fineCase->id)
            ->where('method', 'midtrans')
            ->where('status', 'pending')
            ->whereNotNull('gateway_order_id')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->orderByDesc('id')
            ->first();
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
            // Yang paling dekat kedaluwarsa disinkronkan lebih dulu: transaksi
            // itulah yang paling mungkin sudah berubah status di gateway.
            ->orderByRaw('COALESCE(expires_at, created_at) asc')
            ->orderBy('id')
            ->limit(max(1, $limit));

        if ($memberId !== null) {
            $query->where('member_id', $memberId);
        }

        $updated = 0;

        /** @var FineTransaction $transaction */
        foreach ($query->get() as $transaction) {
            $payload = $this->midtransService->fetchTransactionStatus((string) $transaction->gateway_order_id);

            // Midtrans memakai kunci transaction_status, bukan status.
            // Tanpa pemeriksaan ini, transaksi pending tidak pernah tersinkron.
            $gatewayStatus = $payload['transaction_status'] ?? null;
            if (! $payload || $gatewayStatus === null || $gatewayStatus === '') {
                continue;
            }

            if ($this->applyGatewayStatus($transaction, $payload)) {
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * Tandai transaksi pending yang sudah lewat masa berlaku sebagai expired.
     *
     * Tanpa langkah ini, transaksi yang tidak pernah dibayar tetap berstatus
     * `pending` selamanya ketika webhook tidak bisa menjangkau server (mis. di
     * mesin lokal). Akibatnya status kasus denda ikut tertahan di `pending`
     * dan tagihan seperti “menggantung” padahal sudah mati di gateway.
     */
    public function expireStalePendingTransactions(?int $limit = 200): int
    {
        $query = FineTransaction::query()
            ->where('method', 'midtrans')
            ->where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('expires_at')
            ->limit(max(1, (int) $limit));

        return DB::transaction(function () use ($query) {
            $expired = 0;

            foreach ($query->get() as $transaction) {
                $wasChanged = $this->applyGatewayStatus($transaction, [
                    'order_id' => $transaction->gateway_order_id,
                    'transaction_status' => 'expire',
                    'transaction_id' => $transaction->gateway_transaction_id,
                    'payment_type' => $transaction->gateway_payment_type,
                    'gross_amount' => (string) $transaction->requested_amount,
                    'status_code' => '200',
                    'source' => 'local_expiry',
                ]);

                if ($wasChanged) {
                    $expired++;
                }
            }

            return $expired;
        });
    }

    /**
     * Rekonsiliasi menyeluruh: kedaluwarsakan yang basi, lalu tanyakan status
     * transaksi pending yang masih berjalan ke gateway.
     *
     * Dipakai command terjadwal dan tombol “Sinkronkan” di web staff, sehingga
     * status denda tidak lagi bergantung pada ada/tidaknya orang membuka
     * halaman Denda saat webhook tidak bisa menjangkau server (localhost).
     *
     * @return array{expired:int, checked:int, updated:int, gateway:bool}
     */
    public function reconcileGatewayTransactions(int $batch = 50): array
    {
        $expired = $this->expireStalePendingTransactions($batch * 4);

        $pending = FineTransaction::query()
            ->where('method', 'midtrans')
            ->where('status', 'pending')
            ->whereNotNull('gateway_order_id')
            ->where(function ($query) {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->count();

        // Tanpa server key, panggilan status hanya akan menghasilkan 401 yang
        // membanjiri log. Cukup bersihkan yang kedaluwarsa.
        $gatewayAvailable = trim((string) config('services.midtrans.server_key')) !== '';

        if (! $gatewayAvailable || $pending === 0) {
            return [
                'expired' => $expired,
                'checked' => 0,
                'updated' => 0,
                'gateway' => $gatewayAvailable,
            ];
        }

        $checked = min($pending, max(1, $batch));
        $updated = $this->syncPendingGatewayTransactions(limit: $checked);

        return [
            'expired' => $expired,
            'checked' => $checked,
            'updated' => $updated,
            'gateway' => true,
        ];
    }

    public function applyGatewayStatus(FineTransaction $transaction, array $payload): bool
    {
        $mappedStatus = $this->midtransService->mapGatewayStatus($payload);
        $statusChanged = $transaction->status !== $mappedStatus;

        DB::transaction(function () use ($transaction, $payload, $mappedStatus, $statusChanged) {
            $fineCase = $transaction->fineCase()->firstOrFail();

            // Deteksi pembayaran kedua untuk tagihan yang sudah lunas (mis. dua
            // order Snap ter-settle). Uang tetap dicatat apa adanya supaya
            // kelebihan bayar tidak hilang dari pembukuan, tetapi kejadiannya
            // harus bisa ditemukan ops untuk refund manual.
            $alreadySettled = (int) $fineCase->outstanding_amount <= 0;

            $updates = [
                'status' => $mappedStatus,
                'gateway_transaction_id' => $payload['transaction_id'] ?? $transaction->gateway_transaction_id,
                'gateway_payment_type' => $payload['payment_type'] ?? $transaction->gateway_payment_type,
                // Gabungkan, jangan timpa: response status API tidak memuat
                // token/redirect_url Snap yang dibutuhkan untuk memakai ulang
                // tautan pembayaran yang masih aktif (anti dobel bayar).
                'gateway_raw_response' => array_merge(
                    is_array($transaction->gateway_raw_response) ? $transaction->gateway_raw_response : [],
                    $payload,
                ),
            ];

            if ($mappedStatus === 'paid') {
                // Nominal DIKUNCI saat transaksi dibuat (`requested_amount`).
                // Tanpa kunci ini, tautan lama yang dibayar setelah tagihan
                // berubah bisa mengkredit lebih/kurang dari yang disepakati.
                $grossAmount = (int) round((float) ($payload['gross_amount'] ?? $transaction->requested_amount ?? 0));
                $lockedAmount = (int) $transaction->requested_amount;
                $credited = $lockedAmount > 0 ? min($grossAmount, $lockedAmount) : $grossAmount;

                $updates['paid_amount'] = max(0, $credited);
                $updates['paid_at'] = $transaction->paid_at ?? now();

                if ($lockedAmount > 0 && $grossAmount !== $lockedAmount) {
                    Log::warning('Nominal gateway berbeda dari nominal terkunci', [
                        'order_id' => $transaction->gateway_order_id,
                        'transaction_id' => $transaction->id,
                        'locked_amount' => $lockedAmount,
                        'gateway_gross_amount' => $grossAmount,
                        'credited_amount' => max(0, $credited),
                    ]);
                }
            }

            $transaction->update($updates);

            if ($mappedStatus === 'paid' && $alreadySettled) {
                Log::warning('Kelebihan bayar denda terdeteksi', [
                    'fine_case_id' => $fineCase->id,
                    'fine_code' => $fineCase->code,
                    'transaction_id' => $transaction->id,
                    'order_id' => $transaction->gateway_order_id,
                    'paid_amount' => $transaction->paid_amount,
                    'subtotal_amount' => $fineCase->subtotal_amount,
                ]);
            }

            $fineCase->recalculateAmounts();
            $member = $fineCase->member()->firstOrFail();
            $this->syncMemberOutstandingFines($member);

            if (! $statusChanged) {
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
                    'Status pembayaran denda Anda: '.strtoupper($mappedStatus).'. Silakan lakukan retry pembayaran.',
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

    /**
     * Tolak pembayaran yang menyisakan tunggakan.
     *
     * Versi lama memakai min($amount, outstanding) sehingga staff bisa mencatat
     * Rp 2.000 dari tagihan Rp 10.000 dan sisa Rp 8.000 menggantung tanpa tenggat
     * maupun penalti. Perilaku itu sekarang hanya boleh lewat opt-in admin
     * (setting fine_allow_partial_payment).
     */
    public function assertPaymentSettlesDebt(FineCase $fineCase, int $amount): void
    {
        if ($amount <= 0) {
            return; // validasi request sudah menangani nominal <= 0
        }

        $outstanding = (int) $fineCase->outstanding_amount;

        if ($outstanding <= 0) {
            return; // ditangani pemanggil sebagai "sudah lunas"
        }

        if ($amount >= $outstanding) {
            return;
        }

        if (Setting::getBool('fine_allow_partial_payment', false)) {
            return;
        }

        throw ValidationException::withMessages([
            'amount' => 'Pembayaran harus melunasi seluruh sisa denda (Rp '
                .number_format($outstanding, 0, ',', '.').').',
        ]);
    }

    /**
     * Tanggal jatuh tempo pelunasan denda.
     *
     * `fine_due_days` = 0 / kosong berarti tanpa tenggat (perilaku lama).
     */
    private function resolveFineDueAt(): ?Carbon
    {
        $days = Setting::getInt('fine_due_days', 14);

        if ($days <= 0) {
            return null;
        }

        return now()->addDays($days);
    }

    private function generateFineCode(): string
    {
        return 'FINE-'.now()->format('YmdHis').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }

    private function generatePaymentCode(string $prefix = 'PAY'): string
    {
        return $prefix.'-'.now()->format('YmdHis').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    }
}
