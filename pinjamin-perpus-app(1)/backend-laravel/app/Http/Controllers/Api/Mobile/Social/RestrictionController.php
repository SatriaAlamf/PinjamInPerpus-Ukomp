<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Services\Social\AppealService;
use App\Services\Social\RestrictionService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RestrictionController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly RestrictionService $restrictions) {}

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse([
            'restrictions' => $this->restrictions->listFor($request->user()),
        ]);
    }
}
