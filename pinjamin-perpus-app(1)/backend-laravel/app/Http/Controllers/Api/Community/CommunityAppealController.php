<?php

namespace App\Http\Controllers\Api\Community;

use App\Http\Controllers\Controller;
use App\Models\ModerationAppeal;
use App\Services\Social\ModerationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommunityAppealController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ModerationService $moderation) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'in:pending,accepted,rejected'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $paginator = ModerationAppeal::query()
            ->with(['action'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when(! $request->query('status'), fn ($q) => $q->where('status', 'pending'))
            ->orderBy('created_at')
            ->paginate((int) $request->query('per_page', 20));

        return $this->successResponse([
            'items' => collect($paginator->items())->map(fn (ModerationAppeal $appeal) => [
                'appeal_id' => $appeal->id,
                'moderation_action_id' => $appeal->moderation_action_id,
                'action' => $appeal->action?->action,
                'reason_text' => $appeal->action?->reason_text,
                'message' => $appeal->message,
                'status' => $appeal->status,
                'created_at' => optional($appeal->created_at)->toISOString(),
            ])->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function decide(Request $request, int $appeal): JsonResponse
    {
        $model = ModerationAppeal::query()->find($appeal);

        if (! $model) {
            return $this->errorResponse('Banding tidak ditemukan.', 404);
        }

        $data = $request->validate([
            'status' => ['required', 'in:accepted,rejected'],
            'decision_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $updated = $this->moderation->decideAppeal(
            $model,
            $request->user(),
            $data['status'],
            $data['decision_note'] ?? null,
        );

        return $this->successResponse([
            'appeal_id' => $updated->id,
            'status' => $updated->status,
            'reviewed_at' => optional($updated->reviewed_at)->toISOString(),
        ], 'Banding diputuskan.');
    }
}
