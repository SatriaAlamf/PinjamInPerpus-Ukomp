<?php

namespace App\Http\Controllers\Api;

use App\Enums\CopyCondition;
use App\Enums\InspectionResult;
use App\Http\Controllers\Controller;
use App\Models\InspectionSession;
use App\Services\Circulation\InspectionService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CopyInspectionController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly InspectionService $inspections) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->inspections->paginate(
            [
                'status' => $request->query('status'),
                'scope_type' => $request->query('scope_type'),
            ],
            (int) $request->query('per_page', 20)
        );

        return $this->paginatedResponse($page, 'Sesi pemeriksaan');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            // Blueprint §11.1: rack|all; nilai lama diterima untuk kompatibilitas
            // historis namun ditolak service saat blueprint aktif.
            'scope_type' => ['required', Rule::in(['all', 'category', 'location', 'custom', 'rack'])],
            'scope_category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'scope_location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'scheduled_date' => ['nullable', 'date'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var \App\Models\User $actor */
        $actor = $request->user();
        $session = $this->inspections->create($validated, $actor);

        return $this->successResponse($session, 'Sesi pemeriksaan dibuat', 201);
    }

    public function show(Request $request, InspectionSession $inspectionSession): JsonResponse
    {
        $session = $inspectionSession->load(['assignee:id,name', 'creator:id,name', 'location:id,code,name', 'category:id,name']);

        $inspections = $session->inspections()
            ->with(['bookCopy:id,copy_code,book_id,condition,location_id', 'bookCopy.book:id,title,author', 'inspector:id,name'])
            ->orderByDesc('inspected_at')
            ->paginate((int) $request->query('per_page', 50));

        $counts = $session->inspections()
            ->selectRaw('result, COUNT(*) as total')
            ->groupBy('result')
            ->pluck('total', 'result')
            ->all();

        $summary = [];
        foreach (InspectionResult::values() as $value) {
            $summary[$value] = (int) ($counts[$value] ?? 0);
        }

        return $this->successResponse([
            'session' => $session,
            'summary' => $summary,
            'inspections' => $inspections->items(),
            'pagination' => [
                'current_page' => $inspections->currentPage(),
                'last_page' => $inspections->lastPage(),
                'total' => $inspections->total(),
            ],
        ], 'Detail sesi pemeriksaan');
    }

    public function start(Request $request, InspectionSession $inspectionSession): JsonResponse
    {
        $session = $this->inspections->start($inspectionSession, $request->user());

        return $this->successResponse($session, 'Sesi pemeriksaan dimulai');
    }

    public function scan(Request $request, InspectionSession $inspectionSession): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:512'],
            'result' => ['nullable', Rule::enum(InspectionResult::class)],
            'condition_observed' => ['nullable', Rule::in(CopyCondition::acceptableValues())],
            'location_observed_id' => ['nullable', 'integer', 'exists:locations,id'],
            'notes' => ['nullable', 'string', 'max:255'],
            'photos' => ['nullable', 'array', 'max:3'],
            'photos.*' => ['string', 'max:255'],
        ]);

        $inspection = $this->inspections->scan(
            $inspectionSession,
            (string) $validated['code'],
            $validated,
            $request->user()
        );

        return $this->successResponse($inspection, 'Hasil pemeriksaan dicatat');
    }

    public function complete(Request $request, InspectionSession $inspectionSession): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $result = $this->inspections->complete(
            $inspectionSession,
            $request->user(),
            $validated['notes'] ?? null
        );

        return $this->successResponse($result, 'Sesi pemeriksaan diselesaikan');
    }

    // ---------------------------------------------------------------
    // Blueprint v1.0 §11 (K-3)
    // ---------------------------------------------------------------

    /** Daftar unit yang seharusnya ada dalam cakupan sesi. */
    public function expected(Request $request, InspectionSession $inspectionSession): JsonResponse
    {
        $result = $this->inspections->expectedList(
            $inspectionSession,
            (int) $request->query('limit', 500)
        );

        return $this->successResponse($result, 'Daftar ekspektasi sesi pemeriksaan');
    }

    /** Batalkan sesi dengan alasan (§11.2). */
    public function cancel(Request $request, InspectionSession $inspectionSession): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $session = $this->inspections->cancel(
            $inspectionSession,
            $validated['reason'],
            $request->user()
        );

        return $this->successResponse($session, 'Sesi pemeriksaan dibatalkan');
    }

    /** Laporan opname read-only (§11.5, D-Q2). */
    public function report(InspectionSession $inspectionSession): JsonResponse
    {
        return $this->successResponse(
            $this->inspections->report($inspectionSession),
            'Laporan opname'
        );
    }
}
