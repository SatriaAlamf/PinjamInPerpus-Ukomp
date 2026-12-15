<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Services\Social\ReportService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReportController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ReportService $reports) {}

    public function reasons(): JsonResponse
    {
        $items = collect($this->reports->reasons())
            ->map(fn (string $label, string $code) => [
                'code' => $code,
                'label' => $label,
                'requires_text' => $code === 'other',
            ])
            ->values()
            ->all();

        return $this->successResponse(['reasons' => $items]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'reportable_type' => ['required', 'in:comment,reading_list,user'],
            'reportable_id' => ['required', 'integer', 'min:1'],
            'reason_code' => ['required', 'in:'.implode(',', array_keys($this->reports->reasons()))],
            'reason_text' => ['nullable', 'string', 'max:500'],
        ]);

        $result = $this->reports->create($request->user(), $data);

        return $this->successResponse([
            'report_id' => $result['report_id'],
            'status' => $result['status'],
            'duplicate' => $result['duplicate'],
        ], $result['duplicate'] ? 'Laporan sudah ada.' : 'Laporan dikirim.', $result['duplicate'] ? 200 : 201);
    }
}
