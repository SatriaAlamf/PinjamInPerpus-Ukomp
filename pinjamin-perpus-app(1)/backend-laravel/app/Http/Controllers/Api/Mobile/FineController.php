<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\FineCase;
use App\Services\Fines\FineManagementService;
use App\Services\Fines\MidtransService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class FineController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly MidtransService $midtransService,
        private readonly FineManagementService $fineManagement,
    ) {}

    public function index(Request $request)
    {
        $member = $request->user();
        try {
            $this->fineManagement->syncPendingGatewayTransactions(memberId: $member->id, limit: 10);
        } catch (\Throwable $e) {
            Log::warning('Fine sync fallback failed on mobile index', ['error' => $e->getMessage()]);
        }

        $query = FineCase::with([
            'charges',
            'transactions',
            'transactions.processedByUser:id,name',
            'borrowing:id,book_id,status,borrow_date,due_date,return_date',
            'borrowing.book:id,title,author,cover',
        ])
            ->where('member_id', $member->id)
            ->orderByDesc('created_at');

        if ($request->filled('status')) {
            $query->where('status', (string) $request->status);
        }

        $fines = $query->paginate((int) $request->get('per_page', 15));

        return $this->paginatedResponse($fines);
    }

    public function show(Request $request, FineCase $fineCase)
    {
        if ($fineCase->member_id !== $request->user()->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke denda ini', 403);
        }

        try {
            $this->fineManagement->syncPendingGatewayTransactions(memberId: $fineCase->member_id, limit: 10);
        } catch (\Throwable $e) {
            Log::warning('Fine sync fallback failed on mobile show', ['error' => $e->getMessage()]);
        }

        $fineCase->load([
            'charges',
            'transactions',
            'transactions.processedByUser:id,name',
            'borrowing:id,book_id,borrow_date,due_date,return_date,status,book_condition',
            'borrowing.book:id,title,author,cover,isbn',
        ]);

        return $this->successResponse($fineCase);
    }

    public function createPayment(Request $request, FineCase $fineCase)
    {
        if ($fineCase->member_id !== $request->user()->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke denda ini', 403);
        }

        if ($fineCase->outstanding_amount <= 0) {
            return $this->errorResponse('Denda sudah lunas', 422);
        }

        $fineCase->loadMissing(['member', 'charges']);

        // Satu tagihan = satu tautan bayar aktif (anti dobel bayar).
        $activePayment = $this->fineManagement->activeGatewayPayment($fineCase);
        if ($activePayment !== null) {
            if ((int) $activePayment->requested_amount !== (int) $fineCase->outstanding_amount) {
                return $this->errorResponse(
                    'Masih ada transaksi pembayaran aktif dengan nominal berbeda. Selesaikan atau tunggu transaksi itu kedaluwarsa.',
                    409,
                );
            }

            $activeSnap = $this->midtransService->reuseSnapTransaction($activePayment);

            return $this->successResponse([
                'transaction_id' => $activePayment->id,
                'payment_code' => $activePayment->payment_code,
                'order_id' => $activeSnap['order_id'],
                'token' => $activeSnap['token'],
                'redirect_url' => $activeSnap['redirect_url'],
                'invoice_url' => $activeSnap['redirect_url'],
                'expires_at' => $activeSnap['expires_at'],
                'reused' => true,
            ], 'Transaksi pembayaran sebelumnya masih aktif — tautan yang sama dipakai ulang');
        }

        $snap = $this->midtransService->createSnapTransaction($fineCase);
        $transaction = $this->midtransService->storePendingTransaction($fineCase, $snap, 'Payment initiated by mobile member');

        $fineCase->recalculateAmounts();

        return $this->createdResponse([
            'transaction_id' => $transaction->id,
            'payment_code' => $transaction->payment_code,
            'order_id' => $snap['order_id'],
            'token' => $snap['token'],
            'redirect_url' => $snap['redirect_url'],
            // Alias lama: aplikasi mobile membaca invoice_url sebagai tautan Snap.
            'invoice_url' => $snap['redirect_url'],
            'expires_at' => $snap['expires_at'],
        ], 'Transaksi Midtrans berhasil dibuat');
    }
}
