<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Services\Audit\AuditLogger;
use App\Services\Fines\FineManagementService;
use App\Services\Fines\MidtransService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FineController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly FineManagementService $fineManagement,
        private readonly MidtransService $midtransService,
        private readonly AuditLogger $auditLogger,
    ) {}

    public function index(Request $request)
    {
        try {
            $this->fineManagement->syncPendingGatewayTransactions(limit: 15);
        } catch (\Throwable $e) {
            Log::warning('Fine sync fallback failed on staff index', ['error' => $e->getMessage()]);
        }

        $query = FineCase::with(['member:id,member_id,name,email', 'borrowing:id,book_id,due_date,return_date,status', 'borrowing.book:id,title,author', 'charges', 'transactions']);

        if ($request->filled('status')) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('member_id')) {
            $query->where('member_id', (int) $request->member_id);
        }

        if ($request->filled('origin')) {
            $query->where('origin', $request->string('origin'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('code', 'like', "%{$search}%")
                    ->orWhereHas('member', function ($memberQuery) use ($search) {
                        $memberQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('member_id', 'like', "%{$search}%");
                    });
            });
        }

        $query->orderByDesc('created_at');

        // Agregat dihitung atas SELURUH hasil filter, bukan hanya halaman
        // ini. Versi lama menjumlahkan 15 baris di frontend sehingga kartu
        // "Total Denda" salah begitu data lebih dari satu halaman.
        $stats = (clone $query)
            ->reorder()
            ->selectRaw('COALESCE(SUM(outstanding_amount), 0) as total_outstanding')
            ->selectRaw('COALESCE(SUM(subtotal_amount), 0) as total_issued')
            ->selectRaw("COALESCE(SUM(CASE WHEN status IN ('unpaid','pending','partially_paid') THEN 1 ELSE 0 END), 0) as unpaid_count")
            ->first();

        $fines = $query->paginate((int) $request->get('per_page', 15));

        return $this->paginatedResponse($fines, 'Success', [
            'total_outstanding' => (int) ($stats->total_outstanding ?? 0),
            'total_issued' => (int) ($stats->total_issued ?? 0),
            'unpaid_count' => (int) ($stats->unpaid_count ?? 0),
        ]);
    }

    /**
     * Picu rekonsiliasi dari web staff.
     *
     * Berguna ketika webhook tidak bisa menjangkau server (localhost) dan
     * staff ingin status denda langsung akurat tanpa menunggu job terjadwal.
     */
    public function syncGateway()
    {
        $result = $this->fineManagement->reconcileGatewayTransactions(50);

        return $this->successResponse($result, sprintf(
            'Sinkronisasi selesai: %d kedaluwarsa, %d diperiksa, %d diperbarui',
            $result['expired'],
            $result['checked'],
            $result['updated'],
        ));
    }

    public function show(FineCase $fineCase)
    {
        try {
            $this->fineManagement->syncPendingGatewayTransactions(memberId: $fineCase->member_id, limit: 15);
        } catch (\Throwable $e) {
            Log::warning('Fine sync fallback failed on staff show', ['error' => $e->getMessage()]);
        }

        $fineCase->load([
            'member:id,member_id,name,email,phone,status,fines',
            'borrowing:id,book_id,borrow_date,due_date,return_date,status,book_condition,fine',
            'borrowing.book:id,title,author,isbn,replacement_price',
            'charges',
            'transactions.processedByUser:id,name',
        ]);

        return $this->successResponse($fineCase);
    }

    public function createManualFine(Request $request)
    {
        $payload = $request->validate([
            'member_id' => 'required|exists:members,id',
            'notes' => 'nullable|string|max:500',
            'charges' => 'required|array|min:1',
            'charges.*.description' => 'required|string|max:255',
            'charges.*.amount' => 'required|integer|min:1',
            'charges.*.type' => 'nullable|in:additional,damage,lost,late',
        ]);

        $member = Member::findOrFail($payload['member_id']);

        $charges = collect($payload['charges'])->map(function (array $charge) {
            $amount = (int) $charge['amount'];

            return [
                'type' => $charge['type'] ?? 'additional',
                'calculation_mode' => 'custom',
                'description' => $charge['description'],
                'quantity' => 1,
                'unit_amount' => $amount,
                'amount' => $amount,
                'metadata' => null,
            ];
        })->all();

        $fineCase = $this->fineManagement->createManualFine(
            $member,
            $charges,
            $request->user()?->id,
            $payload['notes'] ?? null,
        );

        return $this->createdResponse($fineCase, 'Denda manual berhasil dibuat');
    }

    public function payManual(Request $request, FineCase $fineCase)
    {
        $payload = $request->validate([
            'amount' => 'required|integer|min:1',
            'manual_method' => 'required|string|max:60',
            'notes' => 'nullable|string|max:255',
        ]);

        if ($fineCase->outstanding_amount <= 0) {
            return $this->errorResponse('Denda sudah lunas', 422);
        }

        $transaction = $this->fineManagement->applyManualPayment(
            $fineCase,
            $payload['amount'],
            $payload['manual_method'],
            $request->user()?->id,
            $payload['notes'] ?? null,
        );

        return $this->successResponse([
            'transaction' => $transaction,
            'fine_case' => $fineCase->fresh(['charges', 'transactions']),
        ], 'Pembayaran manual berhasil diproses');
    }

    public function createGatewayPayment(Request $request, FineCase $fineCase)
    {
        $request->validate([
            'notes' => 'nullable|string|max:255',
        ]);

        if ($fineCase->outstanding_amount <= 0) {
            return $this->errorResponse('Denda sudah lunas', 422);
        }

        $fineCase->loadMissing(['member', 'charges']);

        // Satu tagihan = satu tautan bayar aktif. Tanpa guard ini, menekan
        // tombol Midtrans dua kali membuat dua order Snap; bila dua-duanya
        // di-settle, paid_amount melebihi subtotal dan kelebihan bayar tidak
        // tercatat sebagai refund.
        $activePayment = $this->fineManagement->activeGatewayPayment($fineCase);
        if ($activePayment !== null) {
            return $this->existingGatewayResponse($fineCase, $activePayment);
        }

        $snap = $this->midtransService->createSnapTransaction($fineCase);
        $transaction = $this->midtransService->storePendingTransaction($fineCase, $snap, $request->get('notes'));

        $fineCase->recalculateAmounts();

        return $this->createdResponse([
            'fine_case_id' => $fineCase->id,
            'transaction_id' => $transaction->id,
            'payment_code' => $transaction->payment_code,
            'order_id' => $snap['order_id'],
            'token' => $snap['token'],
            'redirect_url' => $snap['redirect_url'],
            // Nama lama dipertahankan agar klien yang belum diperbarui tidak pecah.
            'invoice_url' => $snap['redirect_url'],
            'expires_at' => $snap['expires_at'],
        ], 'Transaksi Midtrans berhasil dibuat');
    }

    /**
     * Respons ketika tagihan masih punya transaksi gateway aktif.
     * Klien menerima tautan yang sama (bukan order baru) agar tidak dobel bayar.
     */
    private function existingGatewayResponse(FineCase $fineCase, FineTransaction $transaction)
    {
        if ((int) $transaction->requested_amount !== (int) $fineCase->outstanding_amount) {
            return $this->errorResponse(
                'Masih ada transaksi pembayaran aktif dengan nominal berbeda. Selesaikan atau tunggu transaksi itu kedaluwarsa sebelum membuat yang baru.',
                409,
                [
                    'active_order_id' => $transaction->gateway_order_id,
                    'active_amount' => (int) $transaction->requested_amount,
                    'outstanding_amount' => (int) $fineCase->outstanding_amount,
                    'expires_at' => $transaction->expires_at,
                ]
            );
        }

        $snap = $this->midtransService->reuseSnapTransaction($transaction);

        return $this->successResponse([
            'fine_case_id' => $fineCase->id,
            'transaction_id' => $transaction->id,
            'payment_code' => $transaction->payment_code,
            'order_id' => $snap['order_id'],
            'token' => $snap['token'],
            'redirect_url' => $snap['redirect_url'],
            'invoice_url' => $snap['redirect_url'],
            'expires_at' => $snap['expires_at'],
            'reused' => true,
        ], 'Transaksi pembayaran sebelumnya masih aktif — tautan yang sama dipakai ulang');
    }

    /**
     * Batalkan pembayaran manual yang salah input.
     *
     * Tidak ada penghapusan baris: status berubah menjadi `cancelled`, sisa
     * denda kembali, dan aksi dicatat di transaction_audit_logs.
     */
    public function voidManualPayment(Request $request, FineCase $fineCase, FineTransaction $fineTransaction)
    {
        $payload = $request->validate([
            'reason' => 'required|string|min:3|max:255',
        ]);

        if ((int) $fineTransaction->fine_case_id !== (int) $fineCase->id) {
            return $this->notFoundResponse('Transaksi tidak ditemukan pada kasus denda ini');
        }

        $before = [
            'status' => $fineTransaction->status,
            'paid_amount' => (int) $fineTransaction->paid_amount,
            'outstanding_amount' => (int) $fineCase->outstanding_amount,
            'fine_status' => $fineCase->status,
        ];

        $transaction = $this->fineManagement->voidManualPayment(
            $fineCase,
            $fineTransaction,
            $payload['reason'],
            $request->user()?->id,
        );

        $fineCase->refresh();

        $this->auditLogger->log(
            action: 'fine.payment_voided',
            subject: $transaction,
            before: $before,
            after: [
                'status' => $transaction->status,
                'void_reason' => $transaction->void_reason,
                'outstanding_amount' => (int) $fineCase->outstanding_amount,
                'fine_status' => $fineCase->status,
            ],
            notes: $payload['reason'],
        );

        return $this->successResponse([
            'transaction' => $transaction,
            'fine_case' => $fineCase->fresh(['charges', 'transactions']),
        ], 'Pembayaran berhasil dibatalkan');
    }

    public function invoice(FineTransaction $fineTransaction)
    {
        $fineTransaction->load([
            'fineCase.charges',
            'fineCase.borrowing.book',
            'member',
            'processedByUser:id,name',
        ]);

        return $this->successResponse([
            'invoice_number' => 'INV-'.$fineTransaction->payment_code,
            'issued_at' => $fineTransaction->created_at,
            'payment' => $fineTransaction,
            'fine_case' => $fineTransaction->fineCase,
            'member' => $fineTransaction->member,
            'library' => [
                'name' => \App\Models\Setting::get('library_name', 'PinjamIn Perpus'),
                'address' => \App\Models\Setting::get('library_address'),
                'phone' => \App\Models\Setting::get('library_phone'),
                'email' => \App\Models\Setting::get('library_email'),
            ],
        ]);
    }
}
