<?php

namespace App\Observers;

use App\Models\Book;
use App\Models\BookCopy;
use Illuminate\Support\Facades\DB;

/**
 * Menjaga books.stock sebagai cache absolut dari jumlah eksemplar.
 *
 * Rekalkulasi absolut (bukan increment) sesuai TX-05: aman terhadap update
 * berulang, rollback sebagian, dan backfill.
 */
class BookCopyObserver
{
    /** Status yang tidak dihitung sebagai stok koleksi. */
    private const EXCLUDED_STATUSES = ['retired', 'lost'];

    private static int $suppressed = 0;

    /**
     * Tahan sinkronisasi sementara. Dipakai command backfill yang masih
     * memakai books.stock sebagai sumber target (T4/T5).
     */
    public static function suppress(): void
    {
        self::$suppressed++;
    }

    public static function restore(): void
    {
        if (self::$suppressed > 0) {
            self::$suppressed--;
        }
    }

    public static function isSuppressed(): bool
    {
        return self::$suppressed > 0;
    }

    public function saved(BookCopy $copy): void
    {
        self::syncBook((int) $copy->book_id);
    }

    public function deleted(BookCopy $copy): void
    {
        self::syncBook((int) $copy->book_id);
    }

    public static function syncBook(int $bookId): void
    {
        if (self::isSuppressed()) {
            return;
        }

        $count = BookCopy::query()
            ->where('book_id', $bookId)
            ->whereNotIn('circulation_status', self::EXCLUDED_STATUSES)
            ->count();

        Book::query()->whereKey($bookId)->update(['stock' => $count]);
    }

    /**
     * Rekalkulasi massal. Dipakai command copies:sync-stock dan setelah backfill.
     *
     * @return array{checked:int,changed:int,changes:array<int,array{id:int,old:int,new:int}>}
     */
    public static function syncAll(bool $dryRun = false, ?int $bookId = null): array
    {
        $countQuery = DB::table('book_copies')
            ->selectRaw('book_id, COUNT(*) as c')
            ->whereNotIn('circulation_status', self::EXCLUDED_STATUSES)
            ->groupBy('book_id');

        if ($bookId !== null) {
            $countQuery->where('book_id', $bookId);
        }

        $counts = $countQuery->pluck('c', 'book_id');

        $booksQuery = Book::query()->select('id', 'stock')->orderBy('id');
        if ($bookId !== null) {
            $booksQuery->whereKey($bookId);
        }

        $checked = 0;
        $changed = 0;
        $changes = [];

        $booksQuery->chunk(500, function ($books) use ($counts, $dryRun, &$checked, &$changed, &$changes) {
            foreach ($books as $book) {
                $checked++;
                $target = (int) ($counts[$book->id] ?? 0);
                $current = (int) $book->stock;

                if ($current === $target) {
                    continue;
                }

                $changes[] = ['id' => (int) $book->id, 'old' => $current, 'new' => $target];
                $changed++;

                if (! $dryRun) {
                    Book::query()->whereKey($book->id)->update(['stock' => $target]);
                }
            }
        });

        return ['checked' => $checked, 'changed' => $changed, 'changes' => $changes];
    }
}
