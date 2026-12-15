<?php

namespace App\Console\Commands;

use App\Models\BookCopy;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Ekspor lembar kerja stock opname (CSV) untuk penghitungan fisik.
 *
 * contoh:
 *   php artisan copies:opname
 *   php artisan copies:opname --location=A-01 --status=available
 */
class ExportOpnameSheet extends Command
{
    protected $signature = 'copies:opname
        {--location= : Filter kode lokasi}
        {--status= : Filter circulation_status}
        {--path= : Path tujuan relatif storage/app}
        {--sample=0 : Tulis hanya N baris pertama (uji cepat)}';

    protected $description = 'Ekspor CSV lembar stock opname (satu baris per eksemplar)';

    public function handle(): int
    {
        $query = BookCopy::query()
            ->with(['book:id,title,isbn', 'location:id,code,name'])
            ->when($this->option('location'), fn ($q) => $q->whereHas(
                'location',
                fn ($l) => $l->where('code', $this->option('location'))
            ))
            ->when($this->option('status'), fn ($q) => $q->where('circulation_status', $this->option('status')))
            ->orderBy('copy_code');

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->warn('Tidak ada eksemplar yang cocok dengan filter.');

            return self::SUCCESS;
        }

        $path = $this->option('path')
            ?: 'opname/opname-'.now()->format('Ymd-His').'.csv';

        $sample = (int) $this->option('sample');

        $handle = fopen('php://temp', 'w+');
        fputcsv($handle, [
            'copy_code', 'book_id', 'judul', 'isbn', 'lokasi_kode', 'lokasi_nama',
            'status_sirkulasi', 'kondisi', 'status_label', 'terakhir_diperiksa',
            'hitung_fisik', 'catatan',
        ]);

        $written = 0;

        $query->chunk(500, function ($copies) use ($handle, $sample, &$written) {
            foreach ($copies as $copy) {
                if ($sample > 0 && $written >= $sample) {
                    return false;
                }

                fputcsv($handle, [
                    $copy->copy_code,
                    $copy->book_id,
                    $copy->book?->title,
                    $copy->book?->isbn,
                    $copy->location?->code,
                    $copy->location?->name,
                    $copy->circulation_status,
                    $copy->condition,
                    $copy->last_inspected_at?->toDateTimeString(),
                    '',
                    '',
                ]);

                $written++;
            }
        });

        rewind($handle);
        Storage::disk('local')->put($path, stream_get_contents($handle));
        fclose($handle);

        $this->info('CSV ditulis: '.Storage::disk('local')->path($path));
        $this->line("Baris: {$written} dari {$total} eksemplar.");

        return self::SUCCESS;
    }
}
