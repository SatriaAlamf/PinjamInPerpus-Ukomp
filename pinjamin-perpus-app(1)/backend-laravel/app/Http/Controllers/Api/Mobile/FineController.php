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
    ) {
    }

    public function index(Request $request)
    {
        $member = $request->user();
        try {
            $this->fineManagement->syncPendingGatewayTransactions(memberId: $member->id, limit: 10);
        } catch (\Throwable $e) {
            Log::warning('Fine sync fallback failed on mobile index', ['error' => $e->getMessage()]);
        }

        $query = FineCase::with(['charges', 'transactions', 'borrowing:id,book_id,status,borrow_date,due_date,return_date', 'borrowing.book:id,title,author,cover'])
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

        $snap = $this->midtransService->createSnapTransaction($fineCase);
        $transaction = $this->midtransService->storePendingTransaction($fineCase, $snap, 'Payment initiated by mobile member');

        $fineCase->recalculateAmounts();

        return $this->createdResponse([
            'transaction_id' => $transaction->id,
            'payment_code' => $transaction->payment_code,
            'order_id' => $snap['order_id'],
            'snap_token' => $snap['token'],
            'redirect_url' => $snap['redirect_url'],
            'expires_at' => $snap['expires_at'],
            'client_key' => config('services.midtrans.client_key'),
        ], 'Transaksi pembayaran berhasil dibuat');
    }
}
