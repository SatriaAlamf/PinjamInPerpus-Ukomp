<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Location;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CopySchemaTest extends TestCase
{
    use RefreshDatabase;

    private function makeBook(string $isbn = '978-0000-0000-1'): Book
    {
        $category = Category::firstOrCreate(['name' => 'Fiksi Uji'], ['description' => 'Kategori uji']);

        return Book::create([
            'title' => 'Buku Uji',
            'author' => 'Penulis Uji',
            'publisher' => 'Penerbit Uji',
            'publish_year' => 2024,
            'isbn' => $isbn,
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    public function test_core_tables_exist(): void
    {
        foreach ([
            'locations',
            'book_copies',
            'book_copy_events',
            'inspection_sessions',
            'copy_inspections',
            'copy_maintenance',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Tabel {$table} tidak ada.");
        }
    }

    public function test_book_copies_has_expected_columns_and_label_module_is_dropped(): void
    {
        foreach ([
            'ulid', 'copy_code', 'book_id', 'copy_seq', 'location_id',
            'circulation_status', 'condition',
            'retired_at', 'retired_reason',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('book_copies', $column),
                "Kolom {$column} tidak ada pada book_copies."
            );
        }

        $this->assertFalse(Schema::hasColumn('book_copies', 'reserved_until'));
        $this->assertFalse(Schema::hasColumn('book_copies', 'reserved_for_member_id'));

        // Blueprint Fase 10: kolom modul label & flag otomatis dihapus.
        $this->assertFalse(Schema::hasColumn('book_copies', 'label_status'));
        $this->assertFalse(Schema::hasColumn('book_copies', 'needs_investigation'));
        $this->assertFalse(Schema::hasColumn('book_copies', 'investigation_opened_at'));
    }

    public function test_book_copies_rejects_reserved_status(): void
    {
        $book = $this->makeBook();

        $this->expectException(QueryException::class);

        DB::table('book_copies')->insert([
            'ulid' => (string) \Illuminate\Support\Str::ulid(),
            'copy_code' => 'PIP-EX-000001-0001',
            'book_id' => $book->id,
            'copy_seq' => 1,
            'circulation_status' => 'reserved',
        ]);
    }

    public function test_book_copies_enforces_unique_copy_code(): void
    {
        $book = $this->makeBook();

        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_code' => 'PIP-EX-000001-0001',
            'copy_seq' => 1,
        ]);

        $this->expectException(QueryException::class);

        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_code' => 'PIP-EX-000001-0001',
            'copy_seq' => 2,
        ]);
    }

    public function test_book_copies_enforces_unique_book_seq(): void
    {
        $book = $this->makeBook();

        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_code' => 'PIP-EX-000001-0001',
            'copy_seq' => 1,
        ]);

        $this->expectException(QueryException::class);

        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_code' => 'PIP-EX-000001-0002',
            'copy_seq' => 1,
        ]);
    }

    public function test_locations_unique_code_and_relation(): void
    {
        $location = Location::factory()->create(['code' => 'A-01-03']);
        $this->assertTrue($location->exists);

        $this->expectException(QueryException::class);
        Location::factory()->create(['code' => 'A-01-03']);
    }

    public function test_book_copy_events_is_append_only_shape(): void
    {
        $this->assertTrue(Schema::hasColumn('book_copy_events', 'created_at'));
        $this->assertFalse(Schema::hasColumn('book_copy_events', 'updated_at'));
    }

    public function test_borrowings_has_copy_columns(): void
    {
        foreach ([
            'book_copy_id',
            'loan_batch_id',
            'checkout_key',
            'requested_copy_code',
            'outcome',
        ] as $column) {
            $this->assertTrue(
                Schema::hasColumn('borrowings', $column),
                "Kolom {$column} tidak ada pada borrowings."
            );
        }
    }

    public function test_borrowings_active_copy_generated_column_only_on_mysql(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            $this->assertFalse(Schema::hasColumn('borrowings', 'active_copy_id'));
            $this->markTestSkipped('Generated column hanya dibuat pada MySQL.');
        }

        $this->assertTrue(Schema::hasColumn('borrowings', 'active_copy_id'));
    }

    public function test_fine_cases_has_book_copy_id(): void
    {
        $this->assertTrue(Schema::hasColumn('fine_cases', 'book_copy_id'));
    }

    public function test_location_seeder_is_idempotent(): void
    {
        $this->seed(\Database\Seeders\LocationSeeder::class);
        $this->seed(\Database\Seeders\LocationSeeder::class);

        $this->assertSame(1, Location::where('code', 'UNASSIGNED')->count());
    }
}
