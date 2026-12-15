<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Location;
use App\Services\Circulation\CopyQueryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CopyQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    private CopyQueryService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CopyQueryService::class);
    }

    private function makeBook(string $title = 'Buku Query', string $isbn = 'QRY-0001'): Book
    {
        $category = Category::firstOrCreate(['name' => 'Query Category']);

        return Book::create([
            'title' => $title,
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => $isbn.'-'.random_int(1000, 9999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);
    }

    private function makeCopy(Book $book, int $seq, string $status, string $condition = 'good'): BookCopy
    {
        return BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => $seq,
            'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $seq),
            'circulation_status' => $status,
            'condition' => $condition,
        ]);
    }

    public function test_filters_by_status_and_book(): void
    {
        $book = $this->makeBook();
        $other = $this->makeBook('Buku Lain', 'QRY-0002');

        $this->makeCopy($book, 1, 'available');
        $this->makeCopy($book, 2, 'lost');
        $this->makeCopy($other, 1, 'available');

        $page = $this->service->paginate(['book_id' => $book->id, 'status' => 'available']);

        $this->assertSame(1, $page->total());
        $this->assertSame('available', $page->items()[0]->circulation_status);
    }

    public function test_searches_by_copy_code_and_book_title(): void
    {
        $book = $this->makeBook('Manajemen Arsip Digital', 'QRY-0003');
        $copy = $this->makeCopy($book, 1, 'available');

        $this->assertSame(1, $this->service->paginate(['q' => $copy->copy_code])->total());
        $this->assertSame(1, $this->service->paginate(['q' => 'Arsip Digital'])->total());
    }

    public function test_filters_by_location(): void
    {
        $book = $this->makeBook();
        $location = Location::factory()->create();

        $copy = $this->makeCopy($book, 1, 'available');
        $copy->forceFill(['location_id' => $location->id])->save();

        $this->makeCopy($book, 2, 'available');

        $this->assertSame(1, $this->service->paginate(['location_id' => $location->id])->total());
    }

    public function test_find_by_id_code_and_ulid(): void
    {
        $book = $this->makeBook();
        $copy = $this->makeCopy($book, 1, 'available');

        $this->assertSame($copy->id, $this->service->find($copy->id)?->id);
        $this->assertSame($copy->id, $this->service->find($copy->copy_code)?->id);
        $this->assertSame($copy->id, $this->service->find(strtolower($copy->copy_code))?->id);
        $this->assertSame($copy->id, $this->service->find($copy->ulid)?->id);
        $this->assertNull($this->service->find('PIP-EX-9999-9999'));
    }

    public function test_by_book_returns_ordered_copies(): void
    {
        $book = $this->makeBook();
        $this->makeCopy($book, 2, 'available');
        $this->makeCopy($book, 1, 'pending_label');

        $copies = $this->service->byBook($book->id);

        $this->assertSame([1, 2], $copies->pluck('copy_seq')->all());
    }

    public function test_stats_counts_every_status_and_loanable(): void
    {
        $book = $this->makeBook();
        $this->makeCopy($book, 1, 'available', 'good');
        $this->makeCopy($book, 2, 'available', 'poor');
        $this->makeCopy($book, 3, 'on_loan');
        $this->makeCopy($book, 4, 'lost');
        $this->makeCopy($book, 5, 'retired');

        $stats = $this->service->stats($book->id);

        $this->assertSame(5, $stats['total']);
        $this->assertSame(2, $stats['by_status']['available']);
        $this->assertSame(1, $stats['by_status']['on_loan']);
        $this->assertSame(1, $stats['by_status']['lost']);
        $this->assertSame(1, $stats['by_status']['retired']);
        $this->assertSame(0, $stats['by_status']['maintenance']);
        $this->assertSame(1, $stats['loanable']);
    }

    /** Blueprint K-3: flag investigasi dihapus — filter juga dihapus. */
    public function test_needs_investigation_filter_is_removed(): void
    {
        $book = $this->makeBook();
        $this->makeCopy($book, 1, 'available');
        $this->makeCopy($book, 2, 'available');

        // Filter tidak lagi dikenali — daftar tetap mengembalikan semua unit.
        $this->assertSame(2, $this->service->paginate(['needs_investigation' => true])->total());
    }
}
