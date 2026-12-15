<?php

namespace App\Services\Circulation;

use App\Enums\CopyCondition;
use App\Enums\CopyEventType;
use App\Enums\MaintenanceStatus;
use App\Exceptions\CopyTransitionException;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\CopyMaintenance;
use App\Models\User;
use App\Services\Notifications\StaffNotifier;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Kasus pemeliharaan eksemplar (04 §5.11, BE-12/BE-13).
 *
 * Status kasus: reported → assessed → in_progress → completed | unrepairable | cancelled.
 * Perubahan circulation_status didelegasikan ke CopyStatusService.
 */
class MaintenanceService
{
    public function __construct(
        private readonly CopyStatusService $status,
        private readonly CopyHistoryWriter $history,
        private readonly StaffNotifier $notifier,
    ) {}

    /**
     * Blueprint v1.0 §9.2: pengembalian rusak OTOMATIS membuat kasus
     * pemeliharaan — petugas tidak perlu keluar dari Sirkulasi.
     *
     * Kasus lahir pada tahap `reported` (repair_status); persetujuan Admin
     * menyusul lewat alur §10 (Fase 5). Tidak menduplikasi kasus open.
     *
     * @param  array<int,string>  $photos
     */
    public function createFromReturn(
        Borrowing $borrowing,
        BookCopy $copy,
        string $condition,
        array $photos = [],
        ?User $actor = null,
    ): CopyMaintenance {
        return $this->openAutoCase($copy, 'return', $condition, $photos, $actor, $borrowing->id, null);
    }

    /**
     * Blueprint v1.0 §10.1 (K-4): kasus otomatis dari sumber return/inspection.
     * Kasus lahir pada tahap `reported`; tidak menduplikasi kasus open.
     *
     * @param  array<int,string>  $photos
     */
    public function openAutoCase(
        BookCopy $copy,
        string $source,
        string $condition,
        array $photos = [],
        ?User $actor = null,
        ?int $borrowingId = null,
        ?int $inspectionId = null,
    ): CopyMaintenance {
        $existing = CopyMaintenance::query()
            ->where('book_copy_id', $copy->id)
            ->whereIn('status', [
                'reported', 'assessed', 'pending_approval',
                'approved', 'in_progress', 'pending_retirement',
            ])
            ->orderByDesc('id')
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $case = CopyMaintenance::create([
            'book_copy_id' => $copy->id,
            'source' => $source,
            'borrowing_id' => $borrowingId,
            'inspection_id' => $inspectionId,
            'severity' => 'minor',
            'status' => MaintenanceStatus::REPORTED->value,
            'description' => $source === 'return'
                ? 'Kerusakan tercatat saat pengembalian (kondisi: '.CopyCondition::from($condition)->label().').'
                : 'Kerusakan ditemukan saat pemeriksaan (kondisi: '.CopyCondition::from($condition)->label().').',
            'photo_before' => $photos[0] ?? null,
            'created_by' => $actor?->id,
        ]);

        // Kolom blueprint (Fase 2): repair_status + foto bukti lengkap.
        $case->forceFill([
            'repair_status' => 'reported',
            'evidence_photos' => $photos,
        ])->save();

        $this->writeEvent($case, CopyEventType::MAINTENANCE_OPENED, $actor, 'Kasus otomatis dari '.$source);

        return $case;
    }

    /**
     * @param  array<string,mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return CopyMaintenance::query()
            ->with([
                'bookCopy:id,copy_code,book_id,circulation_status,condition',
                'bookCopy.book:id,title,author',
                'pic:id,name',
                'creator:id,name',
            ])
            ->when(! empty($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(! empty($filters['severity']), fn ($q) => $q->where('severity', $filters['severity']))
            ->when(! empty($filters['source']), fn ($q) => $q->where('source', $filters['source']))
            ->when(! empty($filters['book_copy_id']), fn ($q) => $q->where('book_copy_id', (int) $filters['book_copy_id']))
            ->orderByRaw("CASE status WHEN 'reported' THEN 1 WHEN 'assessed' THEN 2 WHEN 'in_progress' THEN 3 WHEN 'completed' THEN 4 WHEN 'unrepairable' THEN 5 ELSE 6 END")
            ->orderByDesc('id')
            ->paginate(max(1, min(100, $perPage)));
    }

    /**
     * @param  array<string,mixed>  $data  book_copy_id, severity?, description, action?, estimated_cost?, pic_user_id?, source?, borrowing_id?, inspection_id?, photo_before?
     */
    public function create(array $data, User $actor): CopyMaintenance
    {
        return DB::transaction(function () use ($data, $actor) {
            /** @var BookCopy $copy */
            $copy = BookCopy::query()->whereKey((int) $data['book_copy_id'])->lockForUpdate()->firstOrFail();

            if ($copy->circulation_status === 'retired') {
                throw CopyTransitionException::terminal('retired', ['copy_id' => $copy->id]);
            }

            if ($copy->circulation_status === 'on_loan') {
                throw new CopyTransitionException(
                    'COPY_ON_LOAN',
                    'Eksemplar sedang dipinjam; proses check-in terlebih dahulu.',
                    ['copy_id' => $copy->id],
                    409
                );
            }

            $case = CopyMaintenance::create([
                'book_copy_id' => $copy->id,
                'source' => $data['source'] ?? 'manual',
                'inspection_id' => $data['inspection_id'] ?? null,
                'borrowing_id' => $data['borrowing_id'] ?? null,
                'severity' => $data['severity'] ?? 'minor',
                'status' => MaintenanceStatus::REPORTED->value,
                'action' => $data['action'] ?? null,
                'description' => $data['description'],
                'estimated_cost' => $data['estimated_cost'] ?? null,
                'pic_user_id' => $data['pic_user_id'] ?? null,
                'photo_before' => $data['photo_before'] ?? null,
                'created_by' => $actor->id,
            ]);

            if (in_array($copy->circulation_status, ['available', 'pending_label'], true)) {
                $this->status->apply($copy, 'send_to_maintenance', [
                    'actor_id' => $actor->id,
                    'actor_role' => $actor->role,
                    'reason' => mb_substr((string) $data['description'], 0, 255),
                    'metadata' => ['maintenance_id' => $case->id],
                ]);
            }

            return $case->fresh(['bookCopy.book', 'pic']);
        });
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function assess(CopyMaintenance $case, array $data, User $actor): CopyMaintenance
    {
        return $this->advance($case, 'assessed', $data, $actor);
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function start(CopyMaintenance $case, array $data, User $actor): CopyMaintenance
    {
        return $this->advance($case, 'in_progress', $data, $actor);
    }

    public function cancel(CopyMaintenance $case, string $reason, User $actor): CopyMaintenance
    {
        return DB::transaction(function () use ($case, $reason, $actor) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if (! MaintenanceStatus::from($locked->status)->isOpen()) {
                throw new CopyTransitionException(
                    'MAINTENANCE_NOT_OPEN',
                    'Kasus sudah selesai dan tidak dapat dibatalkan.',
                    ['case_id' => $locked->id, 'status' => $locked->status],
                    409
                );
            }

            if (mb_strlen(trim($reason)) < 5) {
                throw CopyTransitionException::reasonRequired('cancel_maintenance', 5, ['case_id' => $locked->id]);
            }

            // Blueprint §10: status `cancelled` diganti `rejected`. Kasus yang
            // sudah diajukan ke Admin tidak boleh dibatalkan petugas — hanya
            // kasus baru (reported) yang salah lapor boleh ditutup petugas.
            {
                if ($locked->status !== MaintenanceStatus::REPORTED->value) {
                    throw new CopyTransitionException(
                        'INVALID_MAINTENANCE_TRANSITION',
                        'Kasus yang sudah diajukan hanya dapat diputuskan Admin.',
                        ['case_id' => $locked->id, 'status' => $locked->status],
                        409
                    );
                }

                $locked->forceFill([
                    'status' => MaintenanceStatus::REJECTED->value,
                    'approval_status' => 'rejected',
                    'approval_note' => $reason,
                ])->save();

                $this->writeEvent($locked, CopyEventType::MAINTENANCE_REJECTED, $actor, $reason);

                return $locked->refresh();
            }

            $locked->forceFill([
                'status' => MaintenanceStatus::CANCELLED->value,
                'completed_at' => now(),
            ])->save();

            $this->writeEvent($locked, CopyEventType::MAINTENANCE_UPDATED, $actor, $reason);

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string,mixed>  $data  layak(bool), condition?, actual_cost?, notes?, action?
     * @return array{case:CopyMaintenance,copy:BookCopy}
     */
    public function complete(CopyMaintenance $case, array $data, User $actor): array
    {
        return DB::transaction(function () use ($case, $data, $actor) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MaintenanceStatus::IN_PROGRESS->value) {
                throw new CopyTransitionException(
                    'MAINTENANCE_NOT_IN_PROGRESS',
                    'Hanya kasus yang sedang dikerjakan dapat diselesaikan.',
                    ['case_id' => $locked->id, 'status' => $locked->status],
                    409
                );
            }

            /** @var BookCopy $copy */
            $copy = BookCopy::query()->whereKey($locked->book_copy_id)->lockForUpdate()->firstOrFail();

            $layak = (bool) ($data['layak'] ?? true);
            $action = $data['action'] ?? $locked->action;

            // Blueprint §10/T-12: unit tidak layak WAJIB lewat pengajuan
            // pengeluaran (pending_retirement) — tidak ada retire langsung.
            if (! $layak) {
                throw new CopyTransitionException(
                    'RETIREMENT_APPROVAL_REQUIRED',
                    'Eksemplar tidak layak harus diajukan untuk pengeluaran (persetujuan Admin).',
                    ['case_id' => $locked->id],
                    409
                );
            }

            $retire = ! $layak && $action === 'retire';

            // N-27: menyatakan unit layak tanpa kondisi akhir membuat data
            // kebugaran eksemplar tidak dapat diaudit.
            if ($layak && empty($data['condition'])) {
                throw new CopyTransitionException(
                    'CONDITION_REQUIRED',
                    'Kondisi akhir wajib diisi saat menyatakan eksemplar layak dipinjam.',
                    ['case_id' => $locked->id],
                    422
                );
            }

            $locked->forceFill([
                'status' => $retire
                    ? MaintenanceStatus::UNREPAIRABLE->value
                    : MaintenanceStatus::COMPLETED->value,
                'action' => $action,
                'actual_cost' => $data['actual_cost'] ?? $locked->actual_cost,
                'completed_at' => now(),
                'photo_after' => $data['photo_after'] ?? $locked->photo_after,
            ])->save();

            $context = [
                'actor_id' => $actor->id,
                'actor_role' => $actor->role,
                'reason' => $data['notes'] ?? null,
                'metadata' => ['maintenance_id' => $locked->id, 'layak' => $layak],
            ];

            if ($retire) {
                $this->status->apply($copy, 'retire', $context + [
                    'reason' => 'Tidak dapat diperbaiki: '.($data['notes'] ?? 'hasil pemeliharaan'),
                ]);
            } elseif ($layak) {
                if (! empty($data['condition'])) {
                    $context['condition'] = CopyCondition::from((string) $data['condition'])->value;
                }

                $this->status->apply($copy, 'complete_maintenance', $context);
            }

            $this->writeEvent(
                $locked,
                CopyEventType::MAINTENANCE_COMPLETED,
                $actor,
                $data['notes'] ?? null,
                ['action' => $action, 'layak' => $layak]
            );

            return ['case' => $locked->refresh(), 'copy' => $copy->fresh()];
        });
    }

    /**
     * @param  array<string,mixed>  $data
     */
    private function advance(CopyMaintenance $case, string $target, array $data, User $actor): CopyMaintenance
    {
        $allowedFrom = match ($target) {
            'assessed' => ['reported'],
            // Blueprint: mulai kerja hanya setelah Admin menyetujui.
            'in_progress' => ['approved'],
            default => [],
        };

        return DB::transaction(function () use ($case, $target, $data, $actor, $allowedFrom) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, $allowedFrom, true)) {
                throw new CopyTransitionException(
                    'INVALID_MAINTENANCE_TRANSITION',
                    "Kasus berstatus {$locked->status} tidak dapat menjadi {$target}.",
                    ['case_id' => $locked->id, 'from' => $locked->status, 'to' => $target],
                    409
                );
            }

            $attributes = ['status' => $target];

            if ($target === 'assessed') {
                if (empty($data['severity']) && empty($locked->severity)) {
                    throw CopyTransitionException::reasonRequired('assess_maintenance', 1, ['case_id' => $locked->id]);
                }
                $attributes['severity'] = $data['severity'] ?? $locked->severity;
                $attributes['action'] = $data['action'] ?? $locked->action;
                $attributes['estimated_cost'] = $data['estimated_cost'] ?? $locked->estimated_cost;
                $attributes['pic_user_id'] = $data['pic_user_id'] ?? $locked->pic_user_id;
            }

            if ($target === 'in_progress') {
                $attributes['started_at'] = now();
                $attributes['pic_user_id'] = $data['pic_user_id'] ?? $locked->pic_user_id;
            }

            $locked->forceFill($attributes)->save();

            $this->writeEvent($locked, CopyEventType::MAINTENANCE_UPDATED, $actor, $data['notes'] ?? null, [
                'status' => $target,
            ]);

            return $locked->refresh(['bookCopy.book', 'pic']);
        });
    }

    /**
     * Blueprint §10: petugas menyelesaikan pemeriksaan awal lalu mengajukan
     * kasus ke Admin (pending_approval). Menggantikan legacy `assessed`.
     *
     * @param  array<string,mixed>  $data  severity?, action?, estimated_cost?, pic_user_id?, notes?
     */
    public function submitForApproval(CopyMaintenance $case, array $data, User $actor): CopyMaintenance
    {
        $this->assertBlueprint('submit_for_approval');
        $this->assertPermission($actor, 'copies.maintenance.work');

        return DB::transaction(function () use ($case, $data, $actor) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MaintenanceStatus::REPORTED->value) {
                throw new CopyTransitionException(
                    'INVALID_MAINTENANCE_TRANSITION',
                    "Kasus berstatus {$locked->status} tidak dapat diajukan untuk persetujuan.",
                    ['case_id' => $locked->id, 'from' => $locked->status, 'to' => 'pending_approval'],
                    409
                );
            }

            if (empty($data['severity']) && empty($locked->severity)) {
                throw CopyTransitionException::reasonRequired('submit_maintenance', 1, ['case_id' => $locked->id]);
            }

            $locked->forceFill([
                'status' => MaintenanceStatus::PENDING_APPROVAL->value,
                'approval_status' => 'pending_approval',
                'severity' => $data['severity'] ?? $locked->severity,
                'action' => $data['action'] ?? $locked->action,
                'estimated_cost' => $data['estimated_cost'] ?? $locked->estimated_cost,
                'pic_user_id' => $data['pic_user_id'] ?? $locked->pic_user_id,
            ])->save();

            $this->writeEvent($locked, CopyEventType::MAINTENANCE_UPDATED, $actor, $data['notes'] ?? null, [
                'status' => 'pending_approval',
            ]);

            return $locked->refresh(['bookCopy.book', 'pic']);
        });
    }

    /**
     * Blueprint §10: Admin menyetujui pengajuan perbaikan.
     */
    public function approve(CopyMaintenance $case, ?string $note, User $actor): CopyMaintenance
    {
        $this->assertBlueprint('approve');
        $this->assertPermission($actor, 'copies.maintenance.approve');

        return DB::transaction(function () use ($case, $note, $actor) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MaintenanceStatus::PENDING_APPROVAL->value) {
                throw new CopyTransitionException(
                    'INVALID_MAINTENANCE_TRANSITION',
                    'Hanya kasus menunggu persetujuan yang dapat disetujui.',
                    ['case_id' => $locked->id, 'from' => $locked->status],
                    409
                );
            }

            $locked->forceFill([
                'status' => MaintenanceStatus::APPROVED->value,
                'approval_status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_note' => $note,
            ])->save();

            $this->writeEvent($locked, CopyEventType::MAINTENANCE_APPROVED, $actor, $note);

            return $locked->refresh(['bookCopy.book', 'pic']);
        });
    }

    /**
     * Blueprint §10: Admin menolak pengajuan — kasus ditutup, eksemplar
     * tetap di pemeliharaan sampai petugas menindaklanjuti.
     */
    public function reject(CopyMaintenance $case, string $note, User $actor): CopyMaintenance
    {
        $this->assertBlueprint('reject');
        $this->assertPermission($actor, 'copies.maintenance.approve');

        if (mb_strlen(trim($note)) < 5) {
            throw CopyTransitionException::reasonRequired('reject_maintenance', 5, ['case_id' => $case->id]);
        }

        return DB::transaction(function () use ($case, $note, $actor) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MaintenanceStatus::PENDING_APPROVAL->value) {
                throw new CopyTransitionException(
                    'INVALID_MAINTENANCE_TRANSITION',
                    'Hanya kasus menunggu persetujuan yang dapat ditolak.',
                    ['case_id' => $locked->id, 'from' => $locked->status],
                    409
                );
            }

            $locked->forceFill([
                'status' => MaintenanceStatus::REJECTED->value,
                'approval_status' => 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_note' => $note,
            ])->save();

            $this->writeEvent($locked, CopyEventType::MAINTENANCE_REJECTED, $actor, $note);

            return $locked->refresh(['bookCopy.book', 'pic']);
        });
    }

    /**
     * Blueprint §10/T-12: perbaikan selesai tetapi unit tidak layak —
     * petugas MENGAJUKAN pengeluaran, tidak me-retire langsung.
     *
     * @param  array<string,mixed>  $data  recommendation/notes wajib
     */
    public function requestRetirement(CopyMaintenance $case, array $data, User $actor): CopyMaintenance
    {
        $this->assertBlueprint('request_retirement');
        $this->assertPermission($actor, 'copies.retire.request');

        $reason = trim((string) ($data['notes'] ?? $data['recommendation'] ?? ''));

        if (mb_strlen($reason) < 5) {
            throw CopyTransitionException::reasonRequired('request_retirement', 5, ['case_id' => $case->id]);
        }

        return DB::transaction(function () use ($case, $data, $reason, $actor) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MaintenanceStatus::IN_PROGRESS->value) {
                throw new CopyTransitionException(
                    'MAINTENANCE_NOT_IN_PROGRESS',
                    'Hanya kasus yang sedang dikerjakan dapat diajukan untuk pengeluaran.',
                    ['case_id' => $locked->id, 'status' => $locked->status],
                    409
                );
            }

            $locked->forceFill([
                'status' => MaintenanceStatus::PENDING_RETIREMENT->value,
                'approval_status' => 'pending_approval',
                'action' => 'retire',
                'repair_notes' => $data['repair_notes'] ?? $locked->repair_notes,
                'actual_cost' => $data['actual_cost'] ?? $locked->actual_cost,
                'photo_after' => $data['photo_after'] ?? $locked->photo_after,
            ])->save();

            $this->writeEvent($locked, CopyEventType::MAINTENANCE_UPDATED, $actor, $reason, [
                'status' => 'pending_retirement',
            ]);

            return $locked->refresh(['bookCopy.book', 'pic']);
        });
    }

    /**
     * Blueprint §10/T-13: Admin menyetujui pengeluaran — eksemplar retired.
     *
     * @return array{case:CopyMaintenance,copy:BookCopy}
     */
    public function approveRetirement(CopyMaintenance $case, string $note, User $actor): array
    {
        $this->assertBlueprint('approve_retirement');
        $this->assertPermission($actor, 'copies.retire.approve');

        if (mb_strlen(trim($note)) < 5) {
            throw CopyTransitionException::reasonRequired('approve_retirement', 5, ['case_id' => $case->id]);
        }

        return DB::transaction(function () use ($case, $note, $actor) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MaintenanceStatus::PENDING_RETIREMENT->value) {
                throw new CopyTransitionException(
                    'INVALID_MAINTENANCE_TRANSITION',
                    'Hanya kasus menunggu persetujuan pengeluaran yang dapat diputus.',
                    ['case_id' => $locked->id, 'from' => $locked->status],
                    409
                );
            }

            /** @var BookCopy $copy */
            $copy = BookCopy::query()->whereKey($locked->book_copy_id)->lockForUpdate()->firstOrFail();

            $locked->forceFill([
                'status' => MaintenanceStatus::COMPLETED->value,
                'approval_status' => 'approved',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_note' => $note,
                'final_condition' => 'damaged',
                'completed_by' => $actor->id,
                'completed_at' => now(),
            ])->save();

            $this->status->apply($copy, 'retire', [
                'actor_id' => $actor->id,
                'actor_role' => $actor->role,
                'reason' => $note,
                'metadata' => ['maintenance_id' => $locked->id, 'via_approval' => true],
            ]);

            $this->writeEvent($locked, CopyEventType::MAINTENANCE_COMPLETED, $actor, $note, [
                'action' => 'retire',
                'retirement_approved' => true,
            ]);

            $this->notifier->copyRetired($copy->fresh(), $note, $actor->role);

            return ['case' => $locked->refresh(), 'copy' => $copy->fresh()];
        });
    }

    /**
     * Blueprint: Admin menolak pengeluaran — kasus kembali dikerjakan.
     */
    public function rejectRetirement(CopyMaintenance $case, string $note, User $actor): CopyMaintenance
    {
        $this->assertBlueprint('reject_retirement');
        $this->assertPermission($actor, 'copies.retire.approve');

        if (mb_strlen(trim($note)) < 5) {
            throw CopyTransitionException::reasonRequired('reject_retirement', 5, ['case_id' => $case->id]);
        }

        return DB::transaction(function () use ($case, $note, $actor) {
            /** @var CopyMaintenance $locked */
            $locked = CopyMaintenance::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MaintenanceStatus::PENDING_RETIREMENT->value) {
                throw new CopyTransitionException(
                    'INVALID_MAINTENANCE_TRANSITION',
                    'Hanya kasus menunggu persetujuan pengeluaran yang dapat ditolak.',
                    ['case_id' => $locked->id, 'from' => $locked->status],
                    409
                );
            }

            $locked->forceFill([
                'status' => MaintenanceStatus::IN_PROGRESS->value,
                'approval_status' => 'rejected',
                'approved_by' => $actor->id,
                'approved_at' => now(),
                'approval_note' => $note,
            ])->save();

            $this->writeEvent($locked, CopyEventType::MAINTENANCE_UPDATED, $actor, $note, [
                'status' => 'in_progress',
                'retirement_rejected' => true,
            ]);

            return $locked->refresh(['bookCopy.book', 'pic']);
        });
    }

    private function assertBlueprint(string $action): void
    {
        // Blueprint v1.0 aktif permanen — aksi blueprint selalu tersedia.
        unset($action);
    }

    /** Lapis ke-2 (§15): permission dicek juga di service, bukan hanya route. */
    private function assertPermission(User $actor, string $slug): void
    {
        if (! $actor->hasPermission($slug)) {
            throw new CopyTransitionException(
                'PERMISSION_DENIED',
                'Anda tidak memiliki izin untuk aksi ini.',
                ['permission' => $slug],
                403
            );
        }
    }

    /**
     * @param  array<string,mixed>  $metadata
     */
    private function writeEvent(
        CopyMaintenance $case,
        CopyEventType $event,
        ?User $actor = null,
        ?string $reason = null,
        array $metadata = []
    ): void {
        $copy = BookCopy::query()->whereKey($case->book_copy_id)->first();

        if ($copy === null) {
            return;
        }

        $this->history->write($copy, $event, [
            'actor_id' => $actor?->id,
            'actor_role' => $actor?->role,
            'reason' => $reason,
            'metadata' => $metadata + [
                'maintenance_id' => $case->id,
                'severity' => $case->severity,
                'status' => $case->status,
            ],
        ]);
    }
}
