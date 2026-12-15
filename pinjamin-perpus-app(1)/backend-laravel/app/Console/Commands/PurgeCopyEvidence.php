<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Hapus foto bukti yang melewati masa retensi (D-05: 1095 hari).
 *
 * Hanya berkas fisik di `evidence/copies` yang dihapus; path di database
 * dibiarkan agar jejak audit tidak berubah. Karena itu UI harus tahan
 * terhadap foto yang sudah tidak tersedia (broken image).
 */
class PurgeCopyEvidence extends Command
{
    protected $signature = 'copies:purge-evidence
        {--days=1095 : Masa retensi foto bukti}
        {--dry-run : Hitung tanpa menghapus}
        {--limit=0 : Batas jumlah berkas per eksekusi (0 = semua)}';

    protected $description = 'Hapus foto bukti eksemplar yang melewati masa retensi';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days)->getTimestamp();
        $disk = Storage::disk('public');

        if (! $disk->exists('evidence/copies')) {
            $this->info('Folder evidence/copies belum ada. Tidak ada yang dihapus.');

            return self::SUCCESS;
        }

        $dryRun = (bool) $this->option('dry-run');
        $limit = max(0, (int) $this->option('limit'));

        $deleted = 0;
        $kept = 0;
        $bytes = 0;

        foreach ($disk->allFiles('evidence/copies') as $path) {
            if ($limit > 0 && $deleted >= $limit) {
                break;
            }

            $modified = $disk->lastModified($path);

            if ($modified > $cutoff) {
                $kept++;

                continue;
            }

            $bytes += $disk->size($path);

            if (! $dryRun) {
                $disk->delete($path);
            }

            $deleted++;
        }

        $label = $dryRun ? '[dry-run] akan dihapus' : 'dihapus';
        $this->info("{$label}: {$deleted} berkas (".number_format($bytes / 1024, 1).' KB), disimpan: '.$kept.'.');
        $this->line('Retensi: '.$days.' hari, batas waktu '.now()->subDays($days)->toDateTimeString().'.');

        return self::SUCCESS;
    }
}
