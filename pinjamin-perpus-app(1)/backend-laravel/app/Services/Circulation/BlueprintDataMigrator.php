<?php

namespace App\Services\Circulation;

use App\Enums\CopyCondition;
use App\Enums\CopyEventType;
use App\Models\BookCopy;
use App\Models\Borrowing;
use Illuminate\Support\Facades\DB;

/**
 * Blueprint Eksemplar v1.0 — migrator data (Fase 2).
 *
 * Tugas:
 *  1. Normalisasi kondisi 5 -> 3 nilai (excellent->good, poor->damaged).
 *  2. Pemetaan status `pending_label` PER KASUS (rencana §7.2):
 *     - kelompok 1: label applied            -> available/maintenance
 *     - kelompok 2: label printed            -> available/maintenance (+event qr_printed)
 *     - kelompok 3: dibuat sebelum modul label -> available/maintenance
 *     - kelompok 4: dibuat setelah modul label, label pending -> DILEWATI
 *       (butuh keputusan pemilik; dilaporkan, tidak diubah otomatis).
 *  3. Sinkronisasi cache books.stock (rekalkulasi absolut).
 *
 * Setiap baris yang berubah meninggalkan event `manual_correction` dengan
 * metadata migrasi — data lama tidak pernah berubah tanpa jejak.
 */
class BlueprintDataMigrator
{
    /**
     * Tanggal instalasi modul label (migrasi 2026_12_01_*).
     * Unit yang dibuat SEBELUM tanggal ini dianggap pra-modul.
     */
    public const LABEL_MODULE_SINCE = '2026-12-01 00:00:00';

    /** @return array<string,int|array> */
    public function report(): array
    {
        $rows = BookCopy::query()
            ->where('circulation_status', 'pending_label')
            ->get(['id', 'copy_code', 'condition', 'label_status', 'created_at', 'circulation_status']);

        $groups = ['applied' => 0, 'printed' => 0, 'pre_module' => 0, 'needs_decision' => 0];

        foreach ($rows as $copy) {
            $groups[$this->classify($copy)]++;
        }

        return [
            'pending_label_total' => $rows->count(),
            'groups' => $groups,
            'needs_decision_ids' => $rows
                ->filter(fn ($c) => $this->classify($c) === 'needs_decision')
                ->pluck('copy_code')
                ->values()
                ->all(),
            'condition_legacy' => BookCopy::query()
                ->whereIn('condition', ['excellent', 'poor'])
                ->count(),
        ];
    }

    /**
     * Jalankan migrasi. @return array laporan sebelum/sesudah
     */
    public function migrate(): array
    {
        $before = $this->report();

        // Sinkronisasi observer ditahan selama migrasi; cache stok
        // dihitung ulang absolut di akhir (TX-05).
        \App\Observers\BookCopyObserver::suppress();

        try {
            $conditionChanged = $this->migrateConditions();
            $conflictsFixed = $this->fixAvailableDamagedConflicts();
            $statusResult = $this->migratePendingLabel();
            $stockSync = \App\Observers\BookCopyObserver::syncAll();
        } finally {
            \App\Observers\BookCopyObserver::restore();
        }

        return [
            'before' => $before,
            'condition_changed' => $conditionChanged,
            'status_conflicts_fixed' => $conflictsFixed,
            'status' => $statusResult,
            'stock_sync' => $stockSync,
            'after' => $this->report(),
        ];
    }

    /**
     * Blueprint §4.2: hasil normalisasi kondisi bisa menghasilkan
     * available + damaged (dari available + poor) — tidak boleh.
     * Unit demikian dipindah ke maintenance dengan jejak event.
     */
    private function fixAvailableDamagedConflicts(): int
    {
        $changed = 0;

        BookCopy::query()
            ->where('circulation_status', 'available')
            ->where('condition', 'damaged')
            ->chunkById(500, function ($copies) use (&$changed) {
                foreach ($copies as $copy) {
                    DB::transaction(function () use ($copy, &$changed) {
                        $copy->forceFill(['circulation_status' => 'maintenance'])->save();

                        $this->writeMigrationEvent($copy, [
                            'from_status' => 'available',
                            'to_status' => 'maintenance',
                            'detail' => 'damaged tidak boleh available (§4.2)',
                        ]);

                        $changed++;
                    });
                }
            });

        return $changed;
    }

    /**
     * Klasifikasi satu unit pending_label menurut rencana §7.2.
     */
    private function classify(BookCopy $copy): string
    {
        return match ($copy->label_status) {
            'applied' => 'applied',
            'printed' => 'printed',
            'pending' => $copy->created_at->lt(self::LABEL_MODULE_SINCE)
                ? 'pre_module'
                : 'needs_decision',
            default => 'needs_decision',
        };
    }

    /**
     * Status operasional target sesuai kondisi (blueprint §4.3):
     * good/fair -> available, damaged -> maintenance.
     */
    private function targetStatus(string $condition): string
    {
        return CopyCondition::from($condition)->requiresMaintenance()
            ? 'maintenance'
            : 'available';
    }

    private function migrateConditions(): int
    {
        $changed = 0;

        foreach (['excellent' => 'good', 'poor' => 'damaged'] as $from => $to) {
            BookCopy::query()
                ->where('condition', $from)
                ->chunkById(500, function ($copies) use ($from, $to, &$changed) {
                    foreach ($copies as $copy) {
                        DB::transaction(function () use ($copy, $from, $to, &$changed) {
                            $copy->forceFill(['condition' => $to])->save();

                            $this->writeMigrationEvent($copy, [
                                'from_condition' => $from,
                                'to_condition' => $to,
                            ]);

                            $changed++;
                        });
                    }
                });
        }

        return $changed;
    }

    private function migratePendingLabel(): array
    {
        $result = ['migrated' => 0, 'qr_printed_trail' => 0, 'skipped_needs_decision' => 0, 'to_status' => []];

        BookCopy::query()
            ->where('circulation_status', 'pending_label')
            ->orderBy('id')
            ->chunkById(500, function ($copies) use (&$result) {
                foreach ($copies as $copy) {
                    $group = $this->classify($copy);

                    if ($group === 'needs_decision') {
                        $result['skipped_needs_decision']++;
                        continue;
                    }

                    DB::transaction(function () use ($copy, $group, &$result) {
                        $from = $copy->circulation_status;
                        $to = $this->targetStatus($copy->condition);

                        $copy->forceFill(['circulation_status' => $to])->save();

                        // Kelompok 2 (printed): unit terlanjur dicetak —
                        // tinggalkan jejak qr_printed agar kolom "QR tercetak"
                        // (D-Q12) memiliki sumber.
                        if ($group === 'printed') {
                            $this->writeMigrationEvent($copy, [
                                'event' => CopyEventType::QR_PRINTED->value,
                                'from_status' => $from,
                                'to_status' => $to,
                            ]);
                            $result['qr_printed_trail']++;
                        }

                        $this->writeMigrationEvent($copy, [
                            'from_status' => $from,
                            'to_status' => $to,
                        ]);

                        $result['migrated']++;
                        $result['to_status'][$to] = ($result['to_status'][$to] ?? 0) + 1;
                    });
                }
            });

        return $result;
    }

    private function writeMigrationEvent(BookCopy $copy, array $extra): void
    {
        $eventType = $extra['event'] ?? CopyEventType::MANUAL_CORRECTION->value;
        unset($extra['event']);

        app(CopyHistoryWriter::class)->write($copy, $eventType, [
            'actor_id' => null,
            'actor_role' => 'system',
            'reason' => 'Migrasi Blueprint Eksemplar v1.0 (Fase 2)',
            'from_status' => $extra['from_status'] ?? null,
            'to_status' => $extra['to_status'] ?? null,
            'from_condition' => $extra['from_condition'] ?? null,
            'to_condition' => $extra['to_condition'] ?? null,
            'metadata' => $extra + ['migration' => 'blueprint-v1'],
        ]);
    }

    /**
     * Verifikasi pasca-migrasi — dipakai command dan test.
     *
     * @return array<string,bool|int>
     */
    public function verify(): array
    {
        return [
            'pending_label_left' => BookCopy::query()->where('circulation_status', 'pending_label')->count(),
            'legacy_condition_left' => BookCopy::query()->whereIn('condition', ['excellent', 'poor'])->count(),
            'on_loan_without_active_borrowing' => BookCopy::query()
                ->where('circulation_status', 'on_loan')
                ->whereNotExists(fn ($q) => $q->selectRaw(1)
                    ->from('borrowings')
                    ->whereColumn('borrowings.book_copy_id', 'book_copies.id')
                    ->whereIn('status', ['active', 'overdue', 'waiting_return']))
                ->count(),
            'available_damaged' => BookCopy::query()
                ->where('circulation_status', 'available')
                ->where('condition', 'damaged')
                ->count(),
        ];
    }
}
