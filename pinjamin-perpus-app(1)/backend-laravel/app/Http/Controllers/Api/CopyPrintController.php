<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BookCopy;
use App\Services\Circulation\CopyPrintService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Blueprint Eksemplar v1.0 §8 — pencetakan QR dari daftar eksemplar.
 */
class CopyPrintController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly CopyPrintService $prints) {}

    public function preview(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'copy_ids' => ['required', 'array', 'min:1', 'max:'.CopyPrintService::MAX_PER_BATCH],
            'copy_ids.*' => ['integer'],
            'layout' => ['nullable', 'string', 'in:80x50,50x30'],
        ]);

        $result = $this->prints->preview(
            $validated['copy_ids'],
            $validated['layout'] ?? '80x50'
        );

        return $this->successResponse($result, 'Pratinjau QR siap dicetak');
    }

    public function print(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'copy_ids' => ['required', 'array', 'min:1', 'max:'.CopyPrintService::MAX_PER_BATCH],
            'copy_ids.*' => ['integer'],
            'layout' => ['nullable', 'string', 'in:80x50,50x30'],
            'printer' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $result = $this->prints->recordPrint($validated['copy_ids'], [
            'layout' => $validated['layout'] ?? '80x50',
            'printer' => $validated['printer'] ?? null,
            'reason' => $validated['reason'] ?? null,
            'actor_id' => $request->user()?->id,
            'actor_role' => $request->user()?->role,
            'batch' => (string) Str::ulid(),
        ]);

        $reprints = count(array_filter($result['printed'], fn ($row) => $row['reprint']));

        return $this->successResponse($result, sprintf(
            '%d QR dicetak%s.',
            count($result['printed']),
            $reprints > 0 ? sprintf(' (%d cetak ulang)', $reprints) : ''
        ));
    }

    public function reprint(Request $request, BookCopy $copy): JsonResponse
    {
        $validated = $request->validate([
            'layout' => ['nullable', 'string', 'in:80x50,50x30'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->prints->reprint($copy, [
            'layout' => $validated['layout'] ?? '80x50',
            'reason' => $validated['reason'] ?? null,
            'actor_id' => $request->user()?->id,
            'actor_role' => $request->user()?->role,
        ]);

        return $this->successResponse($updated, 'QR dicetak ulang dengan identitas yang sama');
    }
}
