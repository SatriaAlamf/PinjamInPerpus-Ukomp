<?php

namespace App\Services\Circulation;

use App\Enums\CopyCondition;
use App\Enums\CopyEventType;
use App\Enums\InspectionResult;
use App\Exceptions\CopyTransitionException;
use App\Models\BookCopy;
use App\Models\CopyInspection;
use App\Models\InspectionSession;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Sesi pemeriksaan koleksi / stock opname.
 *
 * Blueprint v1.0 §11 (K-3): scope `rack|all`, expected list, hasil
 * `wrong_location`, sesi dapat dibatalkan, tanpa flag otomatis
 * (`flagMissingTwice` dihapus — keputusan hilang = aksi petugas).
 * Tidak mengubah circulation_status (BE-11).
 */
class InspectionService
{
    public const OPEN_STATUSES = ['draft', 'scheduled', 'in_progress'];

    public function __construct(
        private readonly CopyQrResolver $resolver,
        private readonly CopyStatusService $status,
        private readonly MaintenanceService $maintenance,
        private readonly \App\Services\Circulation\CopyHistoryWriter $history,
    ) {}

    /**
     * @param  array<string,mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return InspectionSession::query()
            ->with(['assignee:id,name', 'creator:id,name', 'location:id,code,name', 'category:id,name'])
            ->withCount('inspections')
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['scope_type']), fn ($q) => $q->where('scope_type', $filters['scope_type']))
            ->orderByDesc('scheduled_date')
            ->orderByDesc('id')
            ->paginate(max(1, min(100, $perPage)));
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function create(array $data, User $actor): InspectionSession
    {
        return DB::transaction(function () use ($data, $actor) {
            $year = (int) now()->format('Y');

            $maxCode = InspectionSession::query()
                ->where('code', 'like', "INS-{$year}-%")
                ->lockForUpdate()
                ->orderByDesc('code')
                ->value('code');

            $seq = $maxCode !== null ? ((int) substr($maxCode, -4)) + 1 : 1;

            // Blueprint §11.1: cakupan hanya rak atau seluruh koleksi.
            {
                $scopeType = $data['scope_type'] ?? 'all';

                if (! in_array($scopeType, ['rack', 'all'], true)) {
                    throw new CopyTransitionException(
                        'INVALID_SCOPE',
                        'Cakupan sesi hanya boleh rak tertentu atau seluruh koleksi.',
                        ['scope_type' => $scopeType],
                        422
                    );
                }

                if ($scopeType === 'rack' && empty($data['scope_location_id'])) {
                    throw new CopyTransitionException(
                        'SCOPE_LOCATION_REQUIRED',
                        'Sesi per rak wajib memilih rak yang diperiksa.',
                        ['scope_type' => $scopeType],
                        422
                    );
                }
            }

            return InspectionSession::create([
                'code' => sprintf('INS-%d-%04d', $year, $seq),
                'name' => $data['name'],
                'scope_type' => $data['scope_type'] ?? 'all',
                'scope_category_id' => $data['scope_category_id'] ?? null,
                'scope_location_id' => $data['scope_location_id'] ?? null,
                'scheduled_date' => $data['scheduled_date'] ?? now()->toDateString(),
                'status' => ! empty($data['scheduled_date']) && $data['scheduled_date'] > now()->toDateString()
                    ? 'scheduled'
                    : 'draft',
                'assigned_to' => $data['assigned_to'] ?? null,
                'created_by' => $actor->id,
                'notes' => $data['notes'] ?? null,
            ]);
        });
    }

    public function start(InspectionSession $session, ?User $actor): InspectionSession
    {
        return DB::transaction(function () use ($session, $actor) {
            /** @var InspectionSession $locked */
            $locked = InspectionSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['draft', 'scheduled'], true)) {
                throw new CopyTransitionException(
                    'SESSION_NOT_STARTABLE',
                    "Sesi berstatus {$locked->status} tidak dapat dimulai.",
                    ['session_id' => $locked->id],
                    409
                );
            }

            $locked->forceFill([
                'status' => 'in_progress',
                'started_at' => now(),
                'assigned_to' => $locked->assigned_to ?? $actor?->id,
                'started_by' => $actor?->id ?? $locked->started_by,
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Blueprint §11.2: sesi dapat dibatalkan dengan alasan.
     */
    public function cancel(InspectionSession $session, string $reason, ?User $actor): InspectionSession
    {
        if (mb_strlen(trim($reason)) < 5) {
            throw CopyTransitionException::reasonRequired('cancel_session', 5, ['session_id' => $session->id]);
        }

        return DB::transaction(function () use ($session, $reason, $actor) {
            /** @var InspectionSession $locked */
            $locked = InspectionSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, self::OPEN_STATUSES, true)) {
                throw new CopyTransitionException(
                    'SESSION_NOT_OPEN',
                    'Sesi sudah selesai dan tidak dapat dibatalkan.',
                    ['session_id' => $locked->id, 'status' => $locked->status],
                    409
                );
            }

            $locked->forceFill([
                'status' => 'cancelled',
                'completed_at' => now(),
                'completed_by' => $actor?->id,
                'notes' => trim($reason),
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Blueprint §11.2: daftar unit yang SEHARUSNYA ada dalam cakupan sesi.
     *
     * Kategori: `on_shelf` (harus ditemukan di rak) dan
     * `known_via_transaction` (sedang dipinjam — tidak wajib discan).
     *
     * @return array{total:int,items:array<int,array<string,mixed>>}
     */
    public function expectedList(InspectionSession $session, int $limit = 500): array
    {
        $query = BookCopy::query()
            ->with('book:id,title,author')
            ->where('circulation_status', '!=', 'retired')
            ->orderBy('copy_code')
            ->limit(max(1, min(2000, $limit)));

        if ($session->scope_type === 'rack') {
            $query->where('location_id', $session->scope_location_id);
        }

        $items = $query->get()->map(fn (BookCopy $copy) => [
            'id' => $copy->id,
            'copy_code' => $copy->copy_code,
            'title' => $copy->book?->title,
            'circulation_status' => $copy->circulation_status,
            'condition' => $copy->condition,
            'category' => $copy->circulation_status === 'on_loan'
                ? 'known_via_transaction'
                : 'on_shelf',
            'scanned' => $copy->inspections()
                ->where('inspection_session_id', $session->id)
                ->exists(),
        ])->all();

        return ['total' => count($items), 'items' => $items];
    }

    /**
     * @param  array<string,mixed>  $data  result, condition_observed?, location_observed_id?, notes?, photos?
     */
    public function scan(InspectionSession $session, string $code, array $data, ?User $actor): CopyInspection
    {
        $result = InspectionResult::tryFrom((string) ($data['result'] ?? InspectionResult::FOUND->value));

        if ($result === null) {
            throw new CopyTransitionException(
                'INVALID_INSPECTION_RESULT',
                'Hasil pemeriksaan tidak dikenal.',
                ['result' => $data['result'] ?? null],
                422
            );
        }

        // D-Q4: `skipped` dihapus — keputusan tidak memeriksa bukan hasil.
        if ($result === InspectionResult::SKIPPED) {
            throw new CopyTransitionException(
                'INVALID_INSPECTION_RESULT',
                'Hasil `skipped` tidak lagi tersedia — gunakan found, not_found, damaged, atau wrong_location.',
                ['result' => $result->value],
                422
            );
        }

        if ($result === InspectionResult::WRONG_LOCATION && empty($data['location_observed_id'])) {
            throw new CopyTransitionException(
                'LOCATION_OBSERVED_REQUIRED',
                'Hasil wrong_location wajib mencatat rak tempat unit ditemukan.',
                ['code' => $code],
                422
            );
        }

        return DB::transaction(function () use ($session, $code, $data, $actor, $result) {
            /** @var InspectionSession $locked */
            $locked = InspectionSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'in_progress') {
                throw new CopyTransitionException(
                    'SESSION_NOT_ACTIVE',
                    'Sesi pemeriksaan belum berjalan atau sudah selesai.',
                    ['session_id' => $locked->id, 'status' => $locked->status],
                    409
                );
            }

            $resolved = $this->resolver->resolve($code);
            $copy = $resolved['copy'];

            if ($copy === null) {
                throw new CopyTransitionException(
                    'COPY_NOT_FOUND',
                    "Eksemplar dengan kode {$code} tidak ditemukan.",
                    ['code' => $code],
                    404
                );
            }

            if ($copy->circulation_status === 'retired') {
                throw new CopyTransitionException(
                    'COPY_RETIRED',
                    'Eksemplar yang sudah retired tidak dapat diperiksa.',
                    ['copy_id' => $copy->id, 'status' => $copy->circulation_status],
                    422
                );
            }

            // Blueprint §11.2: unit dipinjam diketahui via transaksi —
            // tidak wajib discan dan tidak dihitung found di rak.
            if ($copy->circulation_status === 'on_loan') {
                throw new CopyTransitionException(
                    'COPY_ON_TRANSACTION',
                    'Eksemplar sedang dipinjam — diketahui via transaksi, tidak perlu diperiksa.',
                    ['copy_id' => $copy->id, 'copy_code' => $copy->copy_code],
                    422
                );
            }

            $this->assertInScope($locked, $copy);

            $inspection = CopyInspection::updateOrCreate(
                [
                    'inspection_session_id' => $locked->id,
                    'book_copy_id' => $copy->id,
                ],
                [
                    'result' => $result->value,
                    'condition_observed' => $data['condition_observed'] ?? null,
                    'location_observed_id' => $data['location_observed_id'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'photos' => $data['photos'] ?? null,
                    'inspected_by' => $actor?->id,
                    'inspected_at' => now(),
                ]
            );

            // Blueprint §11: setiap hasil menulis event `inspected` di
            // riwayat eksemplar. Legacy (flag off) tidak menulis event ini.
            {
                $this->history->write($copy, CopyEventType::INSPECTED, [
                    'actor_id' => $actor?->id,
                    'actor_role' => $actor?->role,
                    'reason' => $data['notes'] ?? null,
                    'metadata' => [
                        'inspection_session_id' => $locked->id,
                        'session_code' => $locked->code,
                        'result' => $result->value,
                        'condition_observed' => $data['condition_observed'] ?? null,
                        'location_observed_id' => $data['location_observed_id'] ?? null,
                    ],
                ]);
            }

            if (! empty($data['condition_observed'])) {
                $observed = CopyCondition::from((string) $data['condition_observed']);

                // Blueprint §10.1 (K-4): kerusakan ditemukan saat opname
                // otomatis membuka kasus pemeliharaan DAN mengirim unit ke
                // pemeliharaan (T-07) — bukan sekadar perubahan kondisi.
                if ($observed === CopyCondition::DAMAGED) {
                    $autoCase = $this->maintenance->openAutoCase(
                        $copy,
                        'inspection',
                        'damaged',
                        (array) ($data['photos'] ?? []),
                        $actor,
                        null,
                        $inspection->id,
                    );

                    if ($copy->circulation_status === 'available') {
                        $this->status->apply($copy, 'send_to_maintenance', [
                            'actor_id' => $actor?->id,
                            'actor_role' => $actor?->role,
                            'reason' => 'Ditemukan rusak saat inspeksi '.$locked->code,
                            'metadata' => ['inspection_session_id' => $locked->id, 'maintenance_id' => $autoCase->id],
                        ]);
                    }
                }

                $this->status->changeCondition(
                    $copy,
                    $observed,
                    [
                        'actor_id' => $actor?->id,
                        'actor_role' => $actor?->role,
                        'reason' => 'hasil inspeksi '.$locked->code,
                        'metadata' => ['inspection_session_id' => $locked->id],
                    ]
                );
            }

            return $inspection->refresh();
        });
    }

    /**
     * Ringkasan 6 angka (§11.4): expected, found, wrong_location,
     * not_found, damaged, on_loan (diketahui via transaksi).
     *
     * @return array{session:InspectionSession,summary:array<string,int>}
     */
    public function complete(InspectionSession $session, ?User $actor, ?string $notes = null): array
    {
        return DB::transaction(function () use ($session, $notes, $actor) {
            /** @var InspectionSession $locked */
            $locked = InspectionSession::query()->whereKey($session->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'in_progress') {
                throw new CopyTransitionException(
                    'SESSION_NOT_ACTIVE',
                    'Hanya sesi yang sedang berjalan dapat diselesaikan.',
                    ['session_id' => $locked->id, 'status' => $locked->status],
                    409
                );
            }

            $expected = $this->expectedCount($locked);
            $onLoan = $this->onLoanCount($locked);

            $counts = $locked->inspections()
                ->selectRaw('result, COUNT(*) as total')
                ->groupBy('result')
                ->pluck('total', 'result')
                ->all();

            $summary = [
                'expected' => $expected,
                'found' => (int) ($counts[InspectionResult::FOUND->value] ?? 0),
                'wrong_location' => (int) ($counts[InspectionResult::WRONG_LOCATION->value] ?? 0),
                'not_found' => (int) ($counts[InspectionResult::NOT_FOUND->value] ?? 0),
                'damaged' => (int) ($counts[InspectionResult::DAMAGED->value] ?? 0),
                'on_loan' => $onLoan,
            ];

            $hasGaps = $summary['not_found'] > 0 || $summary['damaged'] > 0 || $summary['wrong_location'] > 0;

            $locked->forceFill([
                'status' => $hasGaps ? 'completed_with_gaps' : 'completed',
                'completed_at' => now(),
                'completed_by' => $actor?->id,
                'notes' => $notes ?? $locked->notes,
            ])->save();

            // Terakhir diperiksa untuk unit yang benar-benar terlihat.
            BookCopy::query()
                ->whereIn('id', $locked->inspections()
                    ->whereIn('result', [InspectionResult::FOUND->value, InspectionResult::DAMAGED->value, InspectionResult::WRONG_LOCATION->value])
                    ->pluck('book_copy_id'))
                ->update(['last_inspected_at' => now()]);

            // Blueprint K-3: TIDAK ada flag otomatis — unit tidak ditemukan
            // ditindaklanjuti petugas lewat laporan (aksi + alasan).
            $flagged = 0;

            return ['session' => $locked->refresh(), 'summary' => $summary, 'flagged' => $flagged];
        });
    }

    /**
     * Blueprint §11.5 / D-Q2: laporan opname read-only — daftar temuan
     * dan selisih terhadap daftar ekspektasi, tanpa mengubah data.
     *
     * @return array<string,mixed>
     */
    public function report(InspectionSession $session): array
    {
        $session->load(['assignee:id,name', 'creator:id,name', 'location:id,code,name']);

        $counts = $session->inspections()
            ->selectRaw('result, COUNT(*) as total')
            ->groupBy('result')
            ->pluck('total', 'result')
            ->all();

        $summary = [
            'expected' => $this->expectedCount($session),
            'found' => (int) ($counts[InspectionResult::FOUND->value] ?? 0),
            'wrong_location' => (int) ($counts[InspectionResult::WRONG_LOCATION->value] ?? 0),
            'not_found' => (int) ($counts[InspectionResult::NOT_FOUND->value] ?? 0),
            'damaged' => (int) ($counts[InspectionResult::DAMAGED->value] ?? 0),
            'on_loan' => $this->onLoanCount($session),
        ];

        $withCopy = fn ($query) => $query->with([
            'bookCopy:id,copy_code,book_id,condition,circulation_status,location_id',
            'bookCopy.book:id,title,author',
            'bookCopy.location:id,code,name',
        ]);

        return [
            'session' => $session,
            'summary' => $summary,
            'not_found' => $withCopy($session->inspections()->where('result', 'not_found'))->get()->all(),
            'wrong_location' => $withCopy($session->inspections()->where('result', 'wrong_location'))->get()->all(),
            'damaged' => $withCopy($session->inspections()->where('result', 'damaged'))->get()->all(),
        ];
    }

    private function expectedCount(InspectionSession $session): int
    {
        $query = BookCopy::query()->where('circulation_status', '!=', 'retired');

        if ($session->scope_type === 'rack') {
            $query->where('location_id', $session->scope_location_id);
        }

        return (int) $query->count();
    }

    private function onLoanCount(InspectionSession $session): int
    {
        $query = BookCopy::query()->where('circulation_status', 'on_loan');

        if ($session->scope_type === 'rack') {
            $query->where('location_id', $session->scope_location_id);
        }

        return (int) $query->count();
    }

    private function assertInScope(InspectionSession $session, BookCopy $copy): void
    {
        $inScope = match ($session->scope_type) {
            // Blueprint: `rack` = lokasi eksplisit; nilai lama tetap dipahami
            // untuk sesi historis (read-only).
            'rack', 'location' => (int) $copy->location_id === (int) $session->scope_location_id,
            'category' => (int) $copy->book?->category_id === (int) $session->scope_category_id,
            default => true,
        };

        if (! $inScope) {
            throw new CopyTransitionException(
                'COPY_OUT_OF_SCOPE',
                'Eksemplar tidak termasuk cakupan sesi ini.',
                [
                    'session_id' => $session->id,
                    'copy_id' => $copy->id,
                    'scope_type' => $session->scope_type,
                ],
                422
            );
        }
    }
}
