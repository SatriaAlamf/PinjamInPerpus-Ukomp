<?php

namespace App\Console\Commands;

use App\Enums\CopyEventType;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Location;
use App\Models\User;
use App\Services\Circulation\CopyHistoryWriter;
use Database\Seeders\LocationRackSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Menata seluruh eksemplar terdaftar ke rak fisik.
 *
 * Aturan:
 *  - Kategori buku menentukan zona rak (lihat LocationRackSeeder::ZONES).
 *  - Eksemplar dibagi merata (round-robin) ke rak-rak pada zona tersebut.
 *  - Tidak ada eksemplar yang tertinggal di lokasi kosong/UNASSIGNED.
 */
class ShelveBookCopies extends Command
{
    protected $signature = 'copies:shelve
        {--dry-run : hitung dan tampilkan rencana, tanpa menulis}
        {--actor=1 : id user admin yang dicatat sebagai pelaku}';

    protected $description = 'Buat denah rak dan tempatkan semua eksemplar terdaftar ke rak yang sesuai kategori';

    public function handle(CopyHistoryWriter $history): int
    {
        $dryRun = (bool) $this->option('dry-run');

        // Dry-run tetap membuat denah di dalam transaksi lalu di-rollback,
        // supaya rencana dihitung memakai rak yang sebenarnya.
        if ($dryRun) {
            DB::beginTransaction();
        }

        try {
            $this->call('db:seed', ['--class' => LocationRackSeeder::class, '--force' => true]);

            return $this->placeCopies($history, (int) $this->option('actor'), $dryRun);
        } finally {
            if ($dryRun) {
                DB::rollBack();
            }
        }
    }

    private function placeCopies(CopyHistoryWriter $history, int $actorId, bool $dryRun): int
    {
        $actor = User::find($actorId);

        // Peta kategori => zona rak.
        $zoneByCategoryId = $this->buildZoneMap();

        /** @var array<string, array<int, Location>> $racksByZone */
        $racksByZone = Location::query()
            ->whereIn('zone', array_keys(LocationRackSeeder::ZONES))
            ->orderBy('code')
            ->get()
            ->groupBy('zone')
            ->all();

        if ($racksByZone === []) {
            $this->error('Belum ada rak yang bisa dipakai.');

            return self::FAILURE;
        }

        // Semua eksemplar beserta kategori bukunya, urut agar hasil deterministik.
        $copies = DB::table('book_copies as bc')
            ->join('books as b', 'b.id', '=', 'bc.book_id')
            ->orderBy('b.category_id')
            ->orderBy('bc.id')
            ->get(['bc.id', 'bc.copy_code', 'bc.location_id', 'b.category_id'])
            ->all();

        if ($copies === []) {
            $this->info('Tidak ada eksemplar untuk ditempatkan.');

            return self::SUCCESS;
        }

        $cursor = [];
        $plan = [];
        $moved = 0;

        foreach ($copies as $copy) {
            $zone = $zoneByCategoryId[$copy->category_id] ?? 'E';
            $racks = $racksByZone[$zone] ?? [];

            if ($racks === []) {
                $this->error("Zona {$zone} tidak punya rak.");

                return self::FAILURE;
            }

            $index = $cursor[$zone] ?? 0;
            $target = $racks[$index % count($racks)];
            $cursor[$zone] = $index + 1;

            $plan[] = ['copy' => $copy, 'target' => $target];

            if ((int) $copy->location_id !== (int) $target->id) {
                $moved++;
            }
        }

        $this->table(
            ['Rak', 'Lantai', 'Zona', 'Jumlah Eksemplar'],
            collect($plan)
                ->groupBy(fn ($row) => $row['target']->code)
                ->map(fn ($rows) => [
                    $rows->first()['target']->code,
                    $rows->first()['target']->floor,
                    $rows->first()['target']->zone,
                    $rows->count(),
                ])
                ->sortKeys()
                ->values()
                ->all()
        );

        $this->info('Total eksemplar: '.count($plan)." | perlu dipindah: {$moved}");

        if ($dryRun) {
            $this->warn('Mode dry-run: tidak ada perubahan ditulis.');

            return self::SUCCESS;
        }

        $leftover = $this->applyPlan($plan, $actor, $history);

        $this->info('Penataan selesai. Eksemplar tanpa rak: '.$leftover);

        return $leftover === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array<int, array{copy: object, target: Location}>  $plan
     */
    private function applyPlan(array $plan, ?User $actor, CopyHistoryWriter $history): int
    {
        DB::transaction(function () use ($plan, $actor, $history) {
            foreach ($plan as $row) {
                $copy = $row['copy'];
                $target = $row['target'];

                if ((int) $copy->location_id === (int) $target->id) {
                    continue;
                }

                DB::table('book_copies')
                    ->where('id', $copy->id)
                    ->update(['location_id' => $target->id, 'updated_at' => now()]);

                $history->write(
                    BookCopy::findOrFail($copy->id),
                    CopyEventType::LOCATION_CHANGED,
                    [
                        'old_location_id' => $copy->location_id,
                        'new_location_id' => $target->id,
                        'actor_id' => $actor?->id,
                        'actor_role' => $actor?->role,
                        'reason' => 'Penataan rak awal — penempatan koleksi terdaftar',
                    ]
                );
            }
        });

        $unassignedIds = Location::query()->where('code', 'UNASSIGNED')->pluck('id')->all();

        return BookCopy::query()
            ->where(fn ($q) => $q->whereNull('location_id')->orWhereIn('location_id', $unassignedIds))
            ->count();
    }

    /** @return array<int, string> */
    private function buildZoneMap(): array
    {
        $zoneByCategoryName = [];
        foreach (LocationRackSeeder::ZONES as $zone => $config) {
            foreach ($config['categories'] as $name) {
                $zoneByCategoryName[mb_strtolower($name)] = $zone;
            }
        }

        $map = [];
        foreach (Category::query()->get(['id', 'name']) as $category) {
            $map[(int) $category->id] = $zoneByCategoryName[mb_strtolower(trim($category->name))] ?? 'E';
        }

        return $map;
    }
}
