<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyEvent;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Location;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BackfillCopiesCommandTest extends TestCase
{
    use RefreshDatabase;

    private function makeBook(int $stock, string $isbn = 'BF-0001', string $title = 'Buku Backfill'): Book
    {
        $category = Category::firstOrCreate(
            ['name' => 'Backfill Category'],
            ['description' => 'Kategori uji backfill']
        );

        return Book::create([
            'title' => $title,
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => $isbn,
            'category_id' => $category->id,
            'stock' => $stock,
        ]);
    }

    private function makeMember(string $code = 'BF-M-001'): Member
    {
        return Member::create([
            'member_id' => $code,
            'account_type' => 'member',
            'name' => 'Anggota Backfill',
            'email' => $code.'@example.test',
            'password' => bcrypt('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }

    private function makeBorrowing(Member $member, Book $book, string $status = 'active'): Borrowing
    {
        return Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now()->subDays(3)->toDateString(),
            'due_date' => now()->addDays(4)->toDateString(),
            'status' => $status,
            'fine' => 0,
        ]);
    }

    public function test_dry_run_creates_nothing_but_reports_planned_copies(): void
    {
        $this->makeBook(3, 'BF-DRY-1', 'Buku Dry');

        $this->artisan('copies:backfill', ['--mode' => 'draft', '--dry-run' => true])
            ->expectsOutputToContain('books scanned: 1')
            ->expectsOutputToContain('copies to create: 3')
            ->expectsOutputToContain('dry-run: tidak ada data yang ditulis.')
            ->assertSuccessful();

        $this->assertSame(0, BookCopy::count());
        $this->assertSame(1, Location::where('code', 'UNASSIGNED')->count());
    }

    /** Blueprint: backfill langsung available (tanpa pending_label). */
    public function test_draft_run_creates_available_copies_with_registered_events(): void
    {
        $book = $this->makeBook(3, 'BF-DRAFT-1');

        $this->artisan('copies:backfill', ['--mode' => 'draft'])
            ->expectsOutputToContain('copies to create: 3')
            ->expectsOutputToContain('copies created: 3')
            ->assertSuccessful();

        $copies = BookCopy::where('book_id', $book->id)->orderBy('copy_seq')->get();

        $this->assertCount(3, $copies);
        $this->assertSame([1, 2, 3], $copies->pluck('copy_seq')->all());
        $this->assertSame(
            ["PIP-EX-{$this->pad($book->id)}-0001", "PIP-EX-{$this->pad($book->id)}-0002", "PIP-EX-{$this->pad($book->id)}-0003"],
            $copies->pluck('copy_code')->all()
        );

        foreach ($copies as $copy) {
            $this->assertSame('available', $copy->circulation_status);
            $this->assertSame('good', $copy->condition);
            $this->assertSame('backfill migration T4', $copy->notes);
            $this->assertNotNull($copy->location_id);
            $this->assertSame(26, strlen($copy->ulid));
        }

        $this->assertSame(3, BookCopyEvent::where('event_type', 'registered')->count());
        $this->assertSame(0, $this->copiesWithoutRegisteredEvent());
    }

    public function test_second_run_is_idempotent(): void
    {
        $book = $this->makeBook(2, 'BF-IDEM-1');

        $this->artisan('copies:backfill')->assertSuccessful();
        $this->artisan('copies:backfill')
            ->expectsOutputToContain('copies to create: 0')
            ->expectsOutputToContain('copies created: 0')
            ->assertSuccessful();

        $this->assertSame(2, BookCopy::where('book_id', $book->id)->count());
        $this->assertSame(2, BookCopyEvent::where('event_type', 'registered')->count());
    }

    public function test_books_with_zero_stock_are_skipped(): void
    {
        $this->makeBook(0, 'BF-ZERO-1', 'Buku Kosong');

        $this->artisan('copies:backfill')
            ->expectsOutputToContain('skipped (stock=0): 1')
            ->assertSuccessful();

        $this->assertSame(0, BookCopy::count());
    }

    public function test_partial_existing_copies_only_fill_missing_sequences(): void
    {
        $book = $this->makeBook(3, 'BF-PART-1');

        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => "PIP-EX-{$this->pad($book->id)}-0001",
        ]);

        // Simulasikan data pra-T6: stok judul masih 3 walau baru 1 salinan tercatat.
        Book::query()->whereKey($book->id)->update(['stock' => 3]);

        $this->artisan('copies:backfill')
            ->expectsOutputToContain('copies created: 2')
            ->assertSuccessful();

        $this->assertSame([1, 2, 3], BookCopy::where('book_id', $book->id)->orderBy('copy_seq')->pluck('copy_seq')->all());
        $this->assertSame(2, BookCopyEvent::count());
    }

    public function test_link_active_loans_assigns_copy_and_sets_on_loan(): void
    {
        $book = $this->makeBook(2, 'BF-LINK-1');
        $member = $this->makeMember();
        $borrowing = $this->makeBorrowing($member, $book);

        $this->artisan('copies:backfill', ['--link-active-loans' => true])
            ->expectsOutputToContain('active loans to link: 1')
            ->expectsOutputToContain('active loans linked: 1')
            ->assertSuccessful();

        $borrowing->refresh();
        $this->assertNotNull($borrowing->book_copy_id);

        $copy = BookCopy::find($borrowing->book_copy_id);
        $this->assertSame('on_loan', $copy->circulation_status);
        $this->assertSame(0, Borrowing::whereIn('status', ['pending', 'active', 'overdue', 'waiting_return'])
            ->whereNull('book_copy_id')->count());
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'loaned',
            'reason' => 'backfill-active-loan',
        ]);
    }

    public function test_link_active_loans_stops_when_copies_are_insufficient(): void
    {
        $book = $this->makeBook(1, 'BF-SHORT-1');
        $member = $this->makeMember();
        $this->makeBorrowing($member, $book);
        $this->makeBorrowing($member, $book);

        $this->artisan('copies:backfill', ['--link-active-loans' => true])
            ->expectsOutputToContain('tidak punya eksemplar tersedia')
            ->assertFailed();

        $this->assertSame(1, Borrowing::whereNotNull('book_copy_id')->count());
    }

    public function test_verified_mode_is_rejected_until_physical_verification_exists(): void
    {
        $this->makeBook(1, 'BF-VER-1');

        $this->artisan('copies:backfill', ['--mode' => 'verified'])
            ->expectsOutputToContain('Mode verified belum tersedia')
            ->assertFailed();

        $this->assertSame(0, BookCopy::count());
    }

    public function test_unknown_mode_is_rejected(): void
    {
        $this->artisan('copies:backfill', ['--mode' => 'bogus'])
            ->expectsOutputToContain('Mode tidak dikenal')
            ->assertFailed();
    }

    public function test_code_conflict_aborts_with_failure(): void
    {
        $book = $this->makeBook(2, 'BF-CONFLICT-1');
        $other = $this->makeBook(1, 'BF-CONFLICT-2', 'Buku Lain');

        BookCopy::factory()->create([
            'book_id' => $other->id,
            'copy_seq' => 1,
            'copy_code' => "PIP-EX-{$this->pad($book->id)}-0002",
        ]);

        $this->artisan('copies:backfill')
            ->expectsOutputToContain('konflik copy_code')
            ->assertFailed();

        $this->assertSame(1, BookCopy::where('book_id', $book->id)->count());
    }

    private function pad(int $id): string
    {
        return sprintf('%04d', $id);
    }

    private function copiesWithoutRegisteredEvent(): int
    {
        return (int) DB::table('book_copies as c')
            ->leftJoin('book_copy_events as e', function ($join) {
                $join->on('e.book_copy_id', '=', 'c.id')->where('e.event_type', '=', 'registered');
            })
            ->whereNull('e.id')
            ->count();
    }
}
