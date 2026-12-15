<?php

namespace Tests\Feature;

use App\Enums\CopyCondition;
use App\Exceptions\CopyTransitionException;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyEvent;
use App\Models\Category;
use App\Models\Location;
use App\Services\Circulation\CopyRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Blueprint Eksemplar v1.0 — registrasi (§7): field wajib, status awal dari
 * kondisi (good/fair → available, damaged → maintenance), tanpa pending_label.
 */
class CopyRegistrationServiceTest extends TestCase
{
    use RefreshDatabase;

    private CopyRegistrationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CopyRegistrationService::class);
    }

    private function makeBook(int $stock = 0): Book
    {
        $category = Category::firstOrCreate(['name' => 'Registration Category']);

        return Book::create([
            'title' => 'Buku Registrasi '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'REG-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => $stock,
        ]);
    }

    /** Opsi registrasi lengkap (§7.3: field wajib, termasuk rak). */
    private function opts(array $overrides = []): array
    {
        return array_merge([
            'condition' => 'good',
            'acquired_at' => now()->toDateString(),
            'acquisition_source' => 'purchase',
            'location_id' => Location::factory()->create(['is_active' => true])->id,
        ], $overrides);
    }

    private function assertErrorCode(callable $callback, string $code): void
    {
        try {
            $callback();
            $this->fail("Seharusnya melempar {$code}.");
        } catch (CopyTransitionException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    public function test_registers_single_copy_as_available(): void
    {
        $book = $this->makeBook();

        $result = $this->service->register($book->id, $this->opts([
            'condition' => 'fair',
            'notes' => 'hadiah',
        ]));

        $this->assertCount(1, $result['copies']);
        $this->assertSame(1, $result['copies'][0]->copy_seq);

        $copy = $result['copies'][0];
        $this->assertSame('available', $copy->circulation_status);
        $this->assertSame('fair', $copy->condition);
        $this->assertSame('hadiah', $copy->notes);
        $this->assertSame($book->id, (int) $copy->book_id);

        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'registered',
            'to_status' => 'available',
        ]);
    }

    public function test_damaged_registration_goes_to_maintenance(): void
    {
        $book = $this->makeBook();

        $result = $this->service->register($book->id, $this->opts(['condition' => 'damaged']));

        $this->assertSame('maintenance', $result['copies'][0]->circulation_status);
    }

    public function test_registration_requires_location_date_and_source(): void
    {
        $book = $this->makeBook();

        // §7.3: tanpa rak → ditolak.
        $this->assertErrorCode(
            fn () => $this->service->register($book->id, ['condition' => 'good', 'acquired_at' => now()->toDateString(), 'acquisition_source' => 'purchase']),
            'LOCATION_REQUIRED'
        );

        // §7.3: tanpa tanggal perolehan → ditolak.
        $this->assertErrorCode(
            fn () => $this->service->register($book->id, ['condition' => 'good', 'acquisition_source' => 'purchase', 'location_id' => Location::factory()->create(['is_active' => true])->id]),
            'ACQUIRED_AT_REQUIRED'
        );

        // §7.3: tanpa sumber perolehan → ditolak.
        $this->assertErrorCode(
            fn () => $this->service->register($book->id, ['condition' => 'good', 'acquired_at' => now()->toDateString(), 'location_id' => Location::factory()->create(['is_active' => true])->id]),
            'ACQUISITION_SOURCE_REQUIRED'
        );
    }

    public function test_registers_bulk_with_sequential_codes_and_updates_stock(): void
    {
        $book = $this->makeBook();

        $result = $this->service->registerBulk($book->id, 3, $this->opts());

        $this->assertSame(
            [1, 2, 3],
            array_map(fn (BookCopy $copy) => $copy->copy_seq, $result['copies'])
        );
        $this->assertSame(3, BookCopy::where('book_id', $book->id)->count());
        $this->assertSame(3, BookCopyEvent::where('event_type', 'registered')->count());
        $this->assertSame(3, $book->fresh()->stock);
        $this->assertSame(3, count($result['generated_codes']));
    }

    public function test_second_registration_continues_sequence(): void
    {
        $book = $this->makeBook();
        $this->service->registerBulk($book->id, 2, $this->opts());
        $result = $this->service->register($book->id, $this->opts());

        $this->assertSame(3, $result['copies'][0]->copy_seq);
    }

    public function test_rejects_invalid_quantity(): void
    {
        $book = $this->makeBook();

        $this->assertErrorCode(fn () => $this->service->register($book->id, $this->opts(['quantity' => 0])), 'INVALID_QUANTITY');
        $this->assertErrorCode(fn () => $this->service->register($book->id, $this->opts(['quantity' => 101])), 'INVALID_QUANTITY');
    }

    public function test_rejects_unknown_book(): void
    {
        $this->assertErrorCode(fn () => $this->service->register(424242, $this->opts()), 'BOOK_NOT_FOUND');
    }

    public function test_rejects_inactive_location(): void
    {
        $book = $this->makeBook();
        $location = Location::factory()->create(['is_active' => false]);

        $this->assertErrorCode(
            fn () => $this->service->register($book->id, $this->opts(['location_id' => $location->id])),
            'LOCATION_NOT_FOUND'
        );
    }

    public function test_accepts_active_location(): void
    {
        $book = $this->makeBook();
        $location = Location::factory()->create(['is_active' => true]);

        $result = $this->service->register($book->id, $this->opts(['location_id' => $location->id]));

        $this->assertSame($location->id, (int) $result['copies'][0]->location_id);
    }

    public function test_rejects_future_acquired_date(): void
    {
        $book = $this->makeBook();

        $this->assertErrorCode(
            fn () => $this->service->register($book->id, $this->opts(['acquired_at' => now()->addDay()->toDateString()])),
            'INVALID_DATE'
        );
    }

    public function test_batch_is_all_or_nothing_when_sequence_exhausted(): void
    {
        $book = $this->makeBook();

        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 9999,
            'copy_code' => sprintf('PIP-EX-%04d-9999', $book->id),
            'condition' => CopyCondition::GOOD->value,
        ]);

        $eventsBefore = BookCopyEvent::count();

        $this->assertErrorCode(fn () => $this->service->registerBulk($book->id, 2, $this->opts()), 'COPY_SEQ_EXHAUSTED');

        $this->assertSame(1, BookCopy::where('book_id', $book->id)->count());
        $this->assertSame($eventsBefore, BookCopyEvent::count());
    }
}
