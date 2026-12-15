<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FineTransaction;
use App\Services\Fines\FineManagementService;
use App\Services\Fines\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Callback pembayaran Midtrans (Snap).
 *
 * Midtrans mengirim POST JSON dengan `order_id`, `transaction_status`,
 * `status_code`, `gross_amount`, dan `signature_key`. Signature diverifikasi
 * memakai SHA-512 server key (lihat MidtransService::isValidSignature) supaya
 * status denda tidak bisa dipalsukan dari luar.
 */
class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly MidtransService $midtransService,
        private readonly FineManagementService $fineManagement,
    ) {}

    public function midtrans(Request $request)
    {
        $payload = $request->all();

        if (! $this->midtransService->isValidSignature($payload)) {
            Log::warning('Invalid Midtrans signature', [
                'order_id' => $payload['order_id'] ?? null,
                'transaction_status' => $payload['transaction_status'] ?? null,
            ]);

            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $transaction = FineTransaction::where('gateway_order_id', $orderId)->first();

        if (! $transaction) {
            Log::warning('Midtrans webhook order_id not found', ['order_id' => $orderId]);

            // Tetap 200 agar Midtrans tidak mengulang terus untuk order tak dikenal.
            return response()->json(['success' => true, 'message' => 'Ignored']);
        }

        $this->fineManagement->applyGatewayStatus($transaction, $payload);

        return response()->json(['success' => true]);
    }
}
