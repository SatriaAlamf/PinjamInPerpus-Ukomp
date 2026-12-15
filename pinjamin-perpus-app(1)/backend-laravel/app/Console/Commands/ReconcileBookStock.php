<?php

namespace App\Console\Commands;

use App\Services\Circulation\ReconciliationService;
use Illuminate\Console\Command;

/**
 * CLI rekonsiliasi stok — Blueprint v1.0 (D-Q2): LAPORAN read-only.
 * Drift hanya dilaporkan; perbaikan cache dilakukan lewat Registrasi
 * Eksemplar / stock opname, bukan aksi otomatis.
 *
 * contoh:
 *   php artisan copies:reconcile
 */
class ReconcileBookStock extends Command
{
    protected $signature = 'copies:reconcile
        {--limit=200 : Maksimum judul drift yang ditampilkan}';

    protected $description = 'Laporkan drift stok judul vs salinan aktif (read-only)';

    public function handle(ReconciliationService $service): int
    {
        $summary = $service->summary();

        $this->table(
            ['Judul', 'Drift', 'Stok > salinan', 'Stok < salinan', 'Stok', 'Salinan aktif'],
            [[$summary['books'], $summary['drifted'], $summary['over'], $summary['under'], $summary['stock_total'], $summary['copies_active']]]
        );

        $page = $service->drift([], (int) $this->option('limit'));

        if ($page->total() === 0) {
            $this->info('Tidak ada drift. Cache stok konsisten.');

            return self::SUCCESS;
        }

        $this->table(
            ['ID', 'Judul', 'Stok', 'Salinan aktif', 'Selisih'],
            collect($page->items())->map(fn ($row) => [
                $row->book_id,
                mb_strimwidth((string) $row->title, 0, 40, '…'),
                $row->stock,
                $row->copies_active,
                (int) $row->stock - (int) $row->copies_active,
            ])->all()
        );

        $this->warn('Laporan read-only (D-Q2). Perbaiki lewat Registrasi Eksemplar atau stock opname.');

        return $page->total() > 0 ? self::FAILURE : self::SUCCESS;
    }
}
