<?php

namespace App\Http\Controllers\Api\Community;

use App\Http\Controllers\Controller;
use App\Models\ContentReport;
use App\Services\Social\ModerationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CommunityReportController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ModerationService $moderation) {}

    public function overview(): JsonResponse
    {
        return $this->successResponse($this->moderation->overview());
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'status' => ['nullable', 'in:pending,triaged,resolved,rejected'],
            'priority' => ['nullable', 'in:low,normal,high,urgent'],
            'type' => ['nullable', 'in:comment,reading_list,user'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $query = ContentReport::query()
            ->with(['reporter.socialProfile', 'moderationCase'])
            ->when($request->query('status'), fn ($q, $status) => $q->where('status', $status))
            ->when(! $request->query('status'), fn ($q) => $q->whereIn('status', ['pending', 'triaged']))
            ->when($request->query('priority'), fn ($q, $priority) => $q->where('priority', $priority))
            ->when($request->query('type'), fn ($q, $type) => $q->where('reportable_type', $type))
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderBy('created_at');

        $paginator = $query->paginate((int) $request->query('per_page', 20));

        return $this->successResponse([
            'items' => collect($paginator->items())
                ->map(fn (ContentReport $report) => $this->moderation->presentReport($report))
                ->all(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(int $report): JsonResponse
    {
        $model = ContentReport::query()->with(['reporter.socialProfile', 'moderationCase'])->find($report);

        if (! $model) {
            return $this->errorResponse('Laporan tidak ditemukan.', 404);
        }

        return $this->successResponse($this->moderation->presentReport($model));
    }

    public function resolve(Request $request, int $report): JsonResponse
    {
        $model = ContentReport::query()->find($report);

        if (! $model) {
            return $this->errorResponse('Laporan tidak ditemukan.', 404);
        }

        $data = $request->validate([
            'action' => ['required', 'in:no_violation,warning,hide_content,delete_content,restrict_feature,suspend_account'],
            'reason_code' => ['required', 'in:'.implode(',', array_keys(\App\Services\Social\ReportService::REASONS))],
            'reason_text' => ['required', 'string', 'min:5', 'max:1000'],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:365'],
        ]);

        $action = $this->moderation->resolve($model, $request->user(), $data);

        return $this->successResponse([
            'action_id' => $action->id,
            'case_id' => $action->case_id,
            'restriction_id' => $action->restriction_id,
            'report_status' => $model->refresh()->status,
        ], 'Aksi moderasi dicatat.');
    }
}
