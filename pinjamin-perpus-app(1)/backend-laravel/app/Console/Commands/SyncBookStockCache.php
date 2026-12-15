<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Observers\BookCopyObserver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SyncBookStockCache extends Command
{
    protected $signature = 'copies:sync-stock
        {--dry-run : tampilkan selisih tanpa menulis}
        {--book= : batasi ke satu book_id}';

    protected $description = 'Rekalkulasi books.stock dari jumlah eksemplar (cache absolut)';

    public function handle(): int
    {
        if (! Schema::hasTable('book_copies')) {
            $this->error('Tabel book_copies belum ada. Jalankan F1 (migrate) lebih dulu.');

            return self::FAILURE;
        }

        $bookId = $this->option('book');
        if ($bookId !== null) {
            $bookId = (int) $bookId;
            if (! Book::query()->whereKey($bookId)->exists()) {
                $this->error("Buku dengan id {$bookId} tidak ditemukan.");

                return self::FAILURE;
            }
        }

        $dryRun = (bool) $this->option('dry-run');
        $result = BookCopyObserver::syncAll($dryRun, $bookId);

        $this->line('books checked: '.$result['checked']);
        $this->line('books changed: '.$result['changed']);

        if ($result['changes'] !== []) {
            $rows = array_map(
                fn (array $change) => [$change['id'], $change['old'], $change['new']],
                array_slice($result['changes'], 0, 20)
            );
            $this->table(['book_id', 'stock lama', 'stock baru'], $rows);

            if (count($result['changes']) > 20) {
                $this->line('... dan '.(count($result['changes']) - 20).' perubahan lain.');
            }
        }

        if ($dryRun) {
            $this->line('dry-run: tidak ada data yang ditulis.');
        }

        return self::SUCCESS;
    }
}
