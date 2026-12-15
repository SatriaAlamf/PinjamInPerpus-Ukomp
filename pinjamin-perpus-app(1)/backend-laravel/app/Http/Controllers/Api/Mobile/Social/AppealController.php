<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Services\Social\AppealService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AppealController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly AppealService $appeals) {}

    public function index(Request $request): JsonResponse
    {
        return $this->successResponse([
            'appeals' => $this->appeals->listFor($request->user()),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'moderation_action_id' => ['required', 'integer', 'min:1'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $result = $this->appeals->create(
            $request->user(),
            (int) $data['moderation_action_id'],
            $data['message'],
        );

        return $this->successResponse($result, 'Banding dikirim.', 201);
    }
}
