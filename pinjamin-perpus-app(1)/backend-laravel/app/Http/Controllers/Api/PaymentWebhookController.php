<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FineTransaction;
use App\Services\Fines\FineManagementService;
use App\Services\Fines\MidtransService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    public function __construct(
        private readonly MidtransService $midtransService,
        private readonly FineManagementService $fineManagement,
    ) {
    }

    public function midtrans(Request $request)
    {
        $payload = $request->all();

        if (!$this->midtransService->isValidSignature($payload)) {
            Log::warning('Invalid Midtrans signature', ['payload' => $payload]);
            return response()->json(['success' => false, 'message' => 'Invalid signature'], 403);
        }

        $orderId = (string) ($payload['order_id'] ?? '');
        $transaction = FineTransaction::where('gateway_order_id', $orderId)->first();

        if (!$transaction) {
            Log::warning('Midtrans webhook order not found', ['order_id' => $orderId]);
            return response()->json(['success' => true, 'message' => 'Ignored']);
        }

        $this->fineManagement->applyGatewayStatus($transaction, $payload);

        return response()->json(['success' => true]);
    }
}
