<?php

namespace App\Services\Circulation;

use App\Enums\CopyCondition;
use App\Enums\CopyEventType;
use App\Enums\CopyStatus;
use App\Enums\ReturnOutcome;
use App\Exceptions\CopyTransitionException;
use App\Models\BookCopy;
use App\Models\Borrowing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya penulis circulation_status (R-ST01) dan pelaksana
 * matriks transisi T-01..T-17 (02 §3.3).
 *
 * Tidak mengakses HTTP dan tidak memanggil LoanService (BE-04).
 */
class CopyStatusService
{
    /** @var array<string,array{from:array<int,string>,to:CopyStatus,event:CopyEventType}> */
    private const SIMPLE_ACTIONS = [
        'verify_label' => [
            'from' => ['pending_label'],
            'to' => CopyStatus::AVAILABLE,
            'event' => CopyEventType::LABEL_VERIFIED,
        ],
        'send_to_maintenance' => [
            'from' => ['available', 'pending_label'],
            'to' => CopyStatus::MAINTENANCE,
            'event' => CopyEventType::MAINTENANCE_OPENED,
        ],
        'retire' => [
            'from' => ['available', 'pending_label', 'lost', 'maintenance'],
            'to' => CopyStatus::RETIRED,
            'event' => CopyEventType::RETIRED,
        ],
        'checkout' => [
            'from' => ['available'],
            'to' => CopyStatus::ON_LOAN,
            'event' => CopyEventType::LOANED,
        ],
        'report_lost' => [
            'from' => ['available', 'pending_label'],
            'to' => CopyStatus::LOST,
            'event' => CopyEventType::MARKED_LOST,
        ],
        'resolve_found' => [
            'from' => ['lost'],
            'to' => CopyStatus::AVAILABLE,
            'event' => CopyEventType::FOUND,
        ],
        'complete_maintenance' => [
            'from' => ['maintenance'],
            'to' => CopyStatus::AVAILABLE,
            'event' => CopyEventType::MAINTENANCE_COMPLETED,
        ],
        'renew' => [
            'from' => ['on_loan'],
            'to' => CopyStatus::ON_LOAN,
            'event' => CopyEventType::LOAN_EXTENDED,
        ],
        'correct_return' => [
            'from' => ['on_loan'],
            'to' => CopyStatus::AVAILABLE,
            'event' => CopyEventType::MANUAL_CORRECTION,
        ],
    ];

    private const CONDITION_RANK = [
        'damaged' => 0,
        'poor' => 1,
        'fair' => 2,
        'good' => 3,
        'excellent' => 4,
    ];

    /** Peringkat kondisi (blueprint v1.0: skala 3 nilai). */
    private function conditionRank(string $value): int
    {
        return match ($value) {
            'damaged', 'poor' => 0,
            'fair' => 1,
            'good', 'excellent' => 2,
            default => 0,
        };
    }

    public function __construct(private readonly CopyHistoryWriter $history) {}

    /**
     * @param  array<string,mixed>  $context  actor_id, actor_role, reason, metadata,
     *                                        outcome, condition, photos, confirm_code, to_status, location_id
     */
    public function apply(BookCopy $copy, string $action, array $context = []): BookCopy
    {
        $action = strtolower(trim($action));

        return DB::transaction(function () use ($copy, $action, $context) {
            /** @var BookCopy $locked */
            $locked = BookCopy::query()->whereKey($copy->id)->lockForUpdate()->firstOrFail();
            $from = CopyStatus::from($locked->circulation_status);
            $fromCondition = $locked->condition;

            if ($from->isTerminal()) {
                throw CopyTransitionException::terminal($from->value, ['copy_id' => $locked->id]);
            }

            [$target, $event] = $this->resolveTarget($locked, $from, $action, $context);

            $this->assertGuards($locked, $from, $target, $action, $context);

            $attributes = $this->statusAttributes($action, $target, $context);

            if ($target->value !== $from->value) {
                $attributes['circulation_status'] = $target->value;
            }

            $locked->forceFill($attributes)->save();

            $this->history->write($locked, $event, [
                'from_status' => $from->value,
                'to_status' => $target->value,
                'from_condition' => $fromCondition,
                'to_condition' => $locked->condition,
                'actor_id' => $context['actor_id'] ?? null,
                'actor_role' => $context['actor_role'] ?? null,
                'reason' => $context['reason'] ?? null,
                'metadata' => $context['metadata'] ?? null,
            ]);

            // D-03: retire memberi tahu admin & book_manager — HANYA dari
            // jalur approval (approveRetirement) agar tidak dobel notifikasi.
            if ($event === CopyEventType::RETIRED && ($context['metadata']['via_approval'] ?? false) !== true) {
                app(\App\Services\Notifications\StaffNotifier::class)->copyRetired(
                    $locked,
                    $context['reason'] ?? null,
                    $context['actor_role'] ?? null
                );
            }

            return $locked->refresh();
        });
    }

    /**
     * Perubahan kondisi (CD-01..CD-03). Tidak mengubah circulation_status (CD-02).
     *
     * @param  array<string,mixed>  $context
     */
    public function changeCondition(BookCopy $copy, CopyCondition $newCondition, array $context = []): BookCopy
    {
        return DB::transaction(function () use ($copy, $newCondition, $context) {
            /** @var BookCopy $locked */
            $locked = BookCopy::query()->whereKey($copy->id)->lockForUpdate()->firstOrFail();

            // Blueprint v1.0: normalisasi nilai lama + tolak nilai di luar
            // model 3 kondisi sebagai input eksplisit.
            {
                if (! in_array($newCondition->value, CopyCondition::blueprintValues(), true)) {
                    throw new CopyTransitionException(
                        'INVALID_CONDITION',
                        "Kondisi {$newCondition->value} tidak dipakai lagi. Gunakan good, fair, atau damaged.",
                        ['copy_id' => $locked->id, 'condition' => $newCondition->value],
                        422
                    );
                }

                $newCondition = $newCondition->toBlueprint();
            }

            $current = CopyCondition::from($locked->condition);

            if (CopyStatus::from($locked->circulation_status)->isTerminal()) {
                throw CopyTransitionException::terminal($locked->circulation_status, ['copy_id' => $locked->id]);
            }

            if ($current === $newCondition) {
                return $locked;
            }

            $reason = trim((string) ($context['reason'] ?? ''));
            $downgrade = $this->conditionRank($newCondition->value) < $this->conditionRank($current->value);

            // Blueprint v1.0 §4.2: unit available tidak boleh menjadi damaged
            // lewat perubahan kondisi saja — harus lewat alur pelaporan
            // kerusakan agar kasus pemeliharaan terbentuk.
            if (
                $newCondition === CopyCondition::DAMAGED
                && $locked->circulation_status === 'available'
            ) {
                throw new CopyTransitionException(
                    'CONDITION_STATUS_CONFLICT',
                    'Eksemplar tersedia tidak dapat langsung ditandai rusak. Gunakan aksi pelaporan kerusakan agar kasus pemeliharaan terbentuk.',
                    ['copy_id' => $locked->id],
                    422
                );
            }

            if ($downgrade && mb_strlen($reason) < 5) {
                throw CopyTransitionException::reasonRequired('condition_downgrade', 5, ['copy_id' => $locked->id]);
            }

            if (! $downgrade) {
                $role = $context['actor_role'] ?? Auth::user()?->role;
                if (! in_array($role, ['admin', 'book_manager'], true)) {
                    throw new CopyTransitionException(
                        'CONDITION_UPGRADE_FORBIDDEN',
                        'Menaikkan kondisi hanya boleh oleh admin atau book_manager (CD-03).',
                        ['copy_id' => $locked->id],
                        403
                    );
                }
            }

            $locked->forceFill(['condition' => $newCondition->value])->save();

            $this->history->write($locked, CopyEventType::CONDITION_CHANGED, [
                'from_status' => $locked->circulation_status,
                'to_status' => $locked->circulation_status,
                'from_condition' => $current->value,
                'to_condition' => $newCondition->value,
                'actor_id' => $context['actor_id'] ?? null,
                'actor_role' => $context['actor_role'] ?? null,
                'reason' => $reason !== '' ? $reason : null,
                'metadata' => $context['metadata'] ?? null,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * @param  array<string,mixed>  $context
     * @return array{0:CopyStatus,1:CopyEventType}
     */
    private function resolveTarget(BookCopy $copy, CopyStatus $from, string $action, array $context): array
    {
        if ($action === 'checkin') {
            $outcome = ReturnOutcome::tryFrom((string) ($context['outcome'] ?? ''));

            if ($outcome === null) {
                throw new CopyTransitionException(
                    'INVALID_OUTCOME',
                    'Outcome check-in wajib salah satu: '.implode(', ', ReturnOutcome::values()).'.',
                    ['copy_id' => $copy->id],
                    422
                );
            }

            if ($from !== CopyStatus::ON_LOAN) {
                throw CopyTransitionException::invalidTransition(
                    $from->value,
                    $outcome->targetStatus()->value,
                    ['copy_id' => $copy->id, 'action' => $action]
                );
            }

            return [$outcome->targetStatus(), CopyEventType::RETURNED];
        }

        if ($action === 'manual_correction') {
            $to = CopyStatus::tryFrom((string) ($context['to_status'] ?? ''));

            if ($to === null) {
                throw new CopyTransitionException(
                    'INVALID_TARGET_STATUS',
                    'manual_correction membutuhkan to_status yang valid.',
                    ['copy_id' => $copy->id],
                    422
                );
            }

            return [$to, CopyEventType::MANUAL_CORRECTION];
        }

        // Blueprint v1.0: aksi verifikasi label dihapus — pencetakan QR
        // adalah proses administratif, bukan gerbang status (§8).
        if ($action === 'verify_label') {
            throw new CopyTransitionException(
                'UNKNOWN_ACTION',
                'Aksi verify_label sudah tidak dipakai (Blueprint v1.0). Registrasi langsung menghasilkan status operasional.',
                ['copy_id' => $copy->id, 'action' => $action],
                422
            );
        }

        // Blueprint v1.0: ditemukan kembali wajib pemeriksaan kondisi —
        // good/fair kembali tersedia, damaged masuk pemeliharaan (§4.3).
        if ($action === 'resolve_found') {
            $condition = CopyCondition::tryFrom((string) ($context['condition'] ?? ''));

            if ($condition === null) {
                throw new CopyTransitionException(
                    'CONDITION_REQUIRED',
                    'Menemukan eksemplar wajib menyertakan kondisi hasil pemeriksaan.',
                    ['copy_id' => $copy->id],
                    422
                );
            }

            if ($from !== CopyStatus::LOST) {
                throw CopyTransitionException::invalidTransition(
                    $from->value,
                    CopyStatus::AVAILABLE->value,
                    ['copy_id' => $copy->id, 'action' => $action]
                );
            }

            $target = $condition->requiresMaintenance()
                ? CopyStatus::MAINTENANCE
                : CopyStatus::AVAILABLE;

            return [$target, CopyEventType::FOUND];
        }

        $definition = self::SIMPLE_ACTIONS[$action] ?? null;

        if ($definition === null) {
            throw new CopyTransitionException(
                'UNKNOWN_ACTION',
                "Aksi {$action} tidak dikenal.",
                ['copy_id' => $copy->id, 'action' => $action],
                422
            );
        }

        if (! in_array($from->value, $definition['from'], true)) {
            throw CopyTransitionException::invalidTransition(
                $from->value,
                $definition['to']->value,
                ['copy_id' => $copy->id, 'action' => $action]
            );
        }

        return [$definition['to'], $definition['event']];
    }

    /** @param array<string,mixed> $context */
    private function assertGuards(
        BookCopy $copy,
        CopyStatus $from,
        CopyStatus $target,
        string $action,
        array $context
    ): void {
        $reason = trim((string) ($context['reason'] ?? ''));

        $reasonMinimum = match ($action) {
            'retire' => 30,
            'correct_return', 'manual_correction' => 10,
            'send_to_maintenance', 'report_lost' => 5,
            default => 0,
        };

        if ($reasonMinimum > 0 && mb_strlen($reason) < $reasonMinimum) {
            throw CopyTransitionException::reasonRequired($action, $reasonMinimum, ['copy_id' => $copy->id]);
        }

        if ($action === 'checkout') {
            $condition = CopyCondition::from($copy->condition);
            if (! $condition->isLoanable()) {
                throw new CopyTransitionException(
                    'COPY_NOT_LOANABLE',
                    "Eksemplar berkondisi {$condition->value} tidak boleh dipinjam (CD-06).",
                    ['copy_id' => $copy->id, 'condition' => $condition->value],
                    422
                );
            }
        }

        if ($action === 'retire' && in_array($from->value, ['available', 'pending_label'], true)) {
            $confirm = (string) ($context['confirm_code'] ?? '');
            if ($confirm !== $copy->copy_code) {
                throw new CopyTransitionException(
                    'CONFIRMATION_MISMATCH',
                    'Konfirmasi retire harus mengetik copy_code eksemplar.',
                    ['copy_id' => $copy->id],
                    422
                );
            }
        }

        if ($action === 'resolve_found' && CopyCondition::tryFrom((string) ($context['condition'] ?? '')) === null) {
            throw new CopyTransitionException(
                'CONDITION_REQUIRED',
                'Menemukan eksemplar wajib menyertakan kondisi hasil pemeriksaan.',
                ['copy_id' => $copy->id],
                422
            );
        }

        if ($action === 'checkin') {
            $condition = CopyCondition::tryFrom((string) ($context['condition'] ?? ''));
            if ($condition === null) {
                throw new CopyTransitionException(
                    'RETURN_CONDITION_REQUIRED',
                    'Check-in wajib menyertakan kondisi eksemplar.',
                    ['copy_id' => $copy->id],
                    422
                );
            }

            // Blueprint v1.0 / K-2: foto bukti OPSIONAL — keputusan petugas;
            // guard lama (D-07) dihapus, kasus pemeliharaan tetap terbentuk.
        }

        // Blueprint v1.0 §4.2 / §17-6: eksemplar berkondisi rusak tidak
        // boleh berstatus tersedia — berlaku untuk SEMUA jalur yang
        // bermuara ke available (checkin baik, koreksi manual, dst.).
        if ($target === CopyStatus::AVAILABLE) {
            $effective = isset($context['condition']) && $context['condition'] !== null
                ? CopyCondition::tryFrom((string) $context['condition'])
                : CopyCondition::tryFrom($copy->condition);

            if ($effective === CopyCondition::DAMAGED) {
                throw new CopyTransitionException(
                    'CONDITION_STATUS_CONFLICT',
                    'Eksemplar berkondisi rusak tidak boleh berstatus tersedia. Perbaiki kondisinya atau arahkan ke pemeliharaan.',
                    ['copy_id' => $copy->id, 'condition' => $effective->value],
                    422
                );
            }
        }

        // Blueprint v1.0 §17: koreksi manual tidak boleh menjadi jalan
        // pintas melewati transaksi aktif.
        if (
            in_array($action, ['manual_correction', 'correct_return'], true)
            && $from === CopyStatus::ON_LOAN
        ) {
            $hasActiveBorrowing = Borrowing::query()
                ->where('book_copy_id', $copy->id)
                ->whereIn('status', ['active', 'overdue', 'waiting_return'])
                ->exists();

            if ($hasActiveBorrowing) {
                throw new CopyTransitionException(
                    'ACTIVE_BORROWING_BLOCK',
                    'Eksemplar masih terikat transaksi peminjaman aktif. Selesaikan check-in terlebih dahulu sebelum koreksi manual.',
                    ['copy_id' => $copy->id],
                    409
                );
            }
        }
    }

    /**
     * @param  array<string,mixed>  $context
     * @return array<string,mixed>
     */
    private function statusAttributes(string $action, CopyStatus $target, array $context): array
    {
        $attributes = [];

        if (array_key_exists('condition', $context) && $context['condition'] !== null) {
            $condition = CopyCondition::from((string) $context['condition']);

            // Blueprint v1.0: nilai kondisi lama dinormalisasi saat penulisan.
            $condition = $condition->toBlueprint();

            $attributes['condition'] = $condition->value;
        }

        if ($target === CopyStatus::RETIRED) {
            $attributes['retired_at'] = now();
            $attributes['retired_reason'] = trim((string) ($context['reason'] ?? ''));
        }

        if ($target === CopyStatus::LOST && $action === 'report_lost') {
            $attributes['lost_reported_at'] = now();
        }

        if ($action === 'resolve_found') {
            $attributes['lost_reported_at'] = null;
        }

        return $attributes;
    }
}
