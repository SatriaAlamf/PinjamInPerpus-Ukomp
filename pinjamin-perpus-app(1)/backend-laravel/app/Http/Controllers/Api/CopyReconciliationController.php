<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\CopyTransitionException;
use App\Http\Controllers\Controller;
use App\Services\Circulation\ReconciliationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CopyReconciliationController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ReconciliationService $reconciliation) {}

    public function index(Request $request): JsonResponse
    {
        $filters = [
            'q' => $request->query('q'),
            'type' => $request->query('type'),
        ];

        $page = $this->reconciliation->drift($filters, (int) $request->query('per_page', 50));

        return $this->paginatedResponse($page, 'Drift stok', [
            'summary' => $this->reconciliation->summary(),
        ]);
    }

    public function summary(): JsonResponse
    {
        return $this->successResponse($this->reconciliation->summary(), 'Ringkasan rekonsiliasi');
    }
}
