<?php

namespace App\Http\Controllers\Api;

use App\Enums\CopyCondition;
use App\Http\Controllers\Controller;
use App\Models\CopyMaintenance;
use App\Services\Circulation\MaintenanceService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CopyMaintenanceController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly MaintenanceService $maintenance) {}

    public function index(Request $request): JsonResponse
    {
        $page = $this->maintenance->paginate(
            [
                'status' => $request->query('status'),
                'severity' => $request->query('severity'),
                'source' => $request->query('source'),
                'book_copy_id' => $request->query('book_copy_id'),
            ],
            (int) $request->query('per_page', 20)
        );

        return $this->paginatedResponse($page, 'Kasus pemeliharaan');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'book_copy_id' => ['required', 'integer', 'exists:book_copies,id'],
            'severity' => ['nullable', Rule::in(['minor', 'moderate', 'severe'])],
            'description' => ['required', 'string', 'min:5', 'max:2000'],
            'action' => ['nullable', Rule::in(['repair_internal', 'repair_external', 'replace', 'retire'])],
            'estimated_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'source' => ['nullable', Rule::in(['inspection', 'return', 'report', 'manual'])],
            'borrowing_id' => ['nullable', 'integer', 'exists:borrowings,id'],
            'inspection_id' => ['nullable', 'integer', 'exists:copy_inspections,id'],
            'photo_before' => ['nullable', 'string', 'max:255'],
        ]);

        $case = $this->maintenance->create($validated, $request->user());

        return $this->successResponse($case, 'Kasus pemeliharaan dibuat', 201);
    }

    public function update(Request $request, CopyMaintenance $copyMaintenance): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['assess', 'start', 'cancel'])],
            'severity' => ['nullable', Rule::in(['minor', 'moderate', 'severe'])],
            'action_type' => ['nullable', Rule::in(['repair_internal', 'repair_external', 'replace', 'retire'])],
            'estimated_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $actor = $request->user();

        if ($validated['action'] === 'assess') {
            $case = $this->maintenance->assess($copyMaintenance, [
                'severity' => $validated['severity'] ?? null,
                'action' => $validated['action_type'] ?? null,
                'estimated_cost' => $validated['estimated_cost'] ?? null,
                'pic_user_id' => $validated['pic_user_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ], $actor);
        } elseif ($validated['action'] === 'start') {
            $case = $this->maintenance->start($copyMaintenance, [
                'pic_user_id' => $validated['pic_user_id'] ?? null,
                'notes' => $validated['notes'] ?? null,
            ], $actor);
        } else {
            $case = $this->maintenance->cancel(
                $copyMaintenance,
                (string) ($validated['notes'] ?? ''),
                $actor
            );
        }

        return $this->successResponse($case, 'Kasus pemeliharaan diperbarui');
    }

    public function complete(Request $request, CopyMaintenance $copyMaintenance): JsonResponse
    {
        $validated = $request->validate([
            'layak' => ['required', 'boolean'],
            'condition' => ['nullable', Rule::in(CopyCondition::acceptableValues())],
            'actual_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'action' => ['nullable', Rule::in(['repair_internal', 'repair_external', 'replace', 'retire'])],
            'photo_after' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->maintenance->complete($copyMaintenance, $validated, $request->user());

        return $this->successResponse($result, 'Kasus pemeliharaan diselesaikan');
    }

    // ---------------------------------------------------------------
    // Blueprint v1.0 §10 — alur approval Admin (K-4)
    // ---------------------------------------------------------------

    /** Petugas menyelesaikan pemeriksaan awal lalu mengajukan ke Admin. */
    public function submit(Request $request, CopyMaintenance $copyMaintenance): JsonResponse
    {
        $validated = $request->validate([
            'severity' => ['nullable', Rule::in(['minor', 'moderate', 'severe'])],
            'action' => ['nullable', Rule::in(['repair_internal', 'repair_external', 'replace', 'retire'])],
            'estimated_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'pic_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $case = $this->maintenance->submitForApproval($copyMaintenance, $validated, $request->user());

        return $this->successResponse($case, 'Kasus diajukan untuk persetujuan Admin');
    }

    /** Admin menyetujui pengajuan perbaikan. */
    public function approve(Request $request, CopyMaintenance $copyMaintenance): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        $case = $this->maintenance->approve($copyMaintenance, $validated['note'] ?? null, $request->user());

        return $this->successResponse($case, 'Pemeliharaan disetujui');
    }

    /** Admin menolak pengajuan perbaikan. */
    public function reject(Request $request, CopyMaintenance $copyMaintenance): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $case = $this->maintenance->reject($copyMaintenance, $validated['note'], $request->user());

        return $this->successResponse($case, 'Pengajuan pemeliharaan ditolak');
    }

    /** Petugas mengajukan pengeluaran eksemplar (tidak layak diperbaiki). */
    public function requestRetirement(Request $request, CopyMaintenance $copyMaintenance): JsonResponse
    {
        $validated = $request->validate([
            'notes' => ['required', 'string', 'min:5', 'max:1000'],
            'repair_notes' => ['nullable', 'string', 'max:2000'],
            'actual_cost' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'photo_after' => ['nullable', 'string', 'max:255'],
        ]);

        $case = $this->maintenance->requestRetirement($copyMaintenance, $validated, $request->user());

        return $this->successResponse($case, 'Pengajuan pengeluaran dikirim ke Admin');
    }

    /** Admin menyetujui pengeluaran — eksemplar retired. */
    public function approveRetirement(Request $request, CopyMaintenance $copyMaintenance): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $result = $this->maintenance->approveRetirement($copyMaintenance, $validated['note'], $request->user());

        return $this->successResponse($result, 'Eksemplar dikeluarkan dari koleksi');
    }

    /** Admin menolak pengeluaran — kasus kembali dikerjakan. */
    public function rejectRetirement(Request $request, CopyMaintenance $copyMaintenance): JsonResponse
    {
        $validated = $request->validate([
            'note' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $case = $this->maintenance->rejectRetirement($copyMaintenance, $validated['note'], $request->user());

        return $this->successResponse($case, 'Pengajuan pengeluaran ditolak');
    }
}
