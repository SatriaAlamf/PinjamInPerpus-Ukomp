<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookStockCacheTest extends TestCase
{
    use RefreshDatabase;

    private function makeBook(int $stock = 5): Book
    {
        $category = Category::firstOrCreate(
            ['name' => 'Stock Category'],
            ['description' => 'Kategori uji cache stok']
        );

        return Book::create([
            'title' => 'Buku Stok '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'STK-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => $stock,
        ]);
    }

    private function makeCopy(Book $book, int $seq, string $status = 'pending_label'): BookCopy
    {
        return BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => $seq,
            'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $seq),
            'circulation_status' => $status,
        ]);
    }

    public function test_creating_copy_recalculates_stock_absolutely(): void
    {
        $book = $this->makeBook(5);

        $this->makeCopy($book, 1);

        $this->assertSame(1, $book->fresh()->stock);

        $this->makeCopy($book, 2);

        $this->assertSame(2, $book->fresh()->stock);
    }

    public function test_lost_and_retired_copies_are_excluded_from_stock(): void
    {
        $book = $this->makeBook(0);

        $this->makeCopy($book, 1);
        $this->makeCopy($book, 2);
        $this->assertSame(2, $book->fresh()->stock);

        $copyOne = BookCopy::where('book_id', $book->id)->where('copy_seq', 1)->firstOrFail();
        $copyOne->forceFill(['circulation_status' => 'lost'])->save();
        $this->assertSame(1, $book->fresh()->stock);

        $copyTwo = BookCopy::where('book_id', $book->id)->where('copy_seq', 2)->firstOrFail();
        $copyTwo->forceFill(['circulation_status' => 'retired'])->save();
        $this->assertSame(0, $book->fresh()->stock);
    }

    public function test_status_change_updates_cache(): void
    {
        $book = $this->makeBook(0);
        $copy = $this->makeCopy($book, 1);
        $this->assertSame(1, $book->fresh()->stock);

        $copy->forceFill(['circulation_status' => 'on_loan'])->save();
        $this->assertSame(1, $book->fresh()->stock);

        $copy->forceFill(['circulation_status' => 'lost'])->save();
        $this->assertSame(0, $book->fresh()->stock);
    }

    public function test_deleting_copy_updates_cache(): void
    {
        $book = $this->makeBook(0);
        $copy = $this->makeCopy($book, 1);
        $this->makeCopy($book, 2);

        $copy->delete();

        $this->assertSame(1, $book->fresh()->stock);
    }

    public function test_sync_command_fixes_drift(): void
    {
        $book = $this->makeBook(9);
        $this->makeCopy($book, 1);
        Book::query()->whereKey($book->id)->update(['stock' => 99]);

        $this->artisan('copies:sync-stock')
            ->expectsOutputToContain('books checked: 1')
            ->expectsOutputToContain('books changed: 1')
            ->assertSuccessful();

        $this->assertSame(1, $book->fresh()->stock);
    }

    public function test_sync_command_dry_run_does_not_write(): void
    {
        $book = $this->makeBook(9);
        $this->makeCopy($book, 1);
        Book::query()->whereKey($book->id)->update(['stock' => 99]);

        $this->artisan('copies:sync-stock', ['--dry-run' => true])
            ->expectsOutputToContain('books changed: 1')
            ->expectsOutputToContain('dry-run: tidak ada data yang ditulis.')
            ->assertSuccessful();

        $this->assertSame(99, $book->fresh()->stock);
    }

    public function test_sync_command_can_target_single_book(): void
    {
        $first = $this->makeBook(1);
        $second = $this->makeBook(1);
        Book::query()->whereKey($first->id)->update(['stock' => 50]);
        Book::query()->whereKey($second->id)->update(['stock' => 60]);

        $this->artisan('copies:sync-stock', ['--book' => $first->id])
            ->expectsOutputToContain('books checked: 1')
            ->assertSuccessful();

        $this->assertSame(0, $first->fresh()->stock);
        $this->assertSame(60, $second->fresh()->stock);
    }

    public function test_sync_command_rejects_unknown_book(): void
    {
        $this->artisan('copies:sync-stock', ['--book' => 424242])
            ->expectsOutputToContain('tidak ditemukan')
            ->assertFailed();
    }

    public function test_backfill_keeps_target_from_legacy_stock_then_syncs_cache(): void
    {
        $book = $this->makeBook(3);

        $this->artisan('copies:backfill', ['--mode' => 'draft'])
            ->expectsOutputToContain('copies created: 3')
            ->assertSuccessful();

        $this->assertSame(3, BookCopy::where('book_id', $book->id)->count());
        $this->assertSame(3, $book->fresh()->stock);
    }
}
