<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class StaleRequestCancellationTest extends TestCase
{
    use RefreshDatabase;

    private function makeMember(): Member
    {
        return Member::create([
            'member_id' => 'STALE-'.random_int(10000, 99999),
            'account_type' => 'member',
            'name' => 'Anggota Stale',
            'email' => 'stale-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Stale Category']);

        return Book::create([
            'title' => 'Buku Stale '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2026,
            'isbn' => 'STALE-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    private function makeBorrowing(Member $member, Book $book, string $status, int $daysOld): Borrowing
    {
        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now()->subDays($daysOld),
            'due_date' => now()->addDays(7),
            'status' => $status,
            'requested_copy_code' => $status === 'pending' ? 'PIP-EX-0001-0001' : null,
        ]);

        $borrowing->forceFill(['created_at' => now()->subDays($daysOld)])->save();

        return $borrowing;
    }

    public function test_dry_run_reports_without_changing_data(): void
    {
        $member = $this->makeMember();
        $book = $this->makeBook();
        $stale = $this->makeBorrowing($member, $book, 'pending', 10);

        $this->artisan('requests:cancel-stale', ['--dry-run' => true])->assertExitCode(0);

        $this->assertSame('pending', $stale->fresh()->status);
        $this->assertSame(0, DB::table('transaction_audit_logs')->count());
    }

    public function test_only_stale_pending_requests_are_cancelled(): void
    {
        $member = $this->makeMember();
        $book = $this->makeBook();
        $book2 = $this->makeBook();

        $stale = $this->makeBorrowing($member, $book, 'pending', 10);
        $freshRequest = $this->makeBorrowing($member, $book2, 'pending', 2);
        $oldActive = $this->makeBorrowing($member, $book, 'active', 30);

        $this->artisan('requests:cancel-stale', ['--days' => 7])->assertExitCode(0);

        $stale->refresh();
        $this->assertSame('cancelled', $stale->status);
        $this->assertNull($stale->requested_copy_code);
        $this->assertSame('pending', $freshRequest->fresh()->status);
        $this->assertSame('active', $oldActive->fresh()->status);

        $this->assertSame(1, DB::table('transaction_audit_logs')->where('action', 'borrowing.request_expired')->count());
    }

    public function test_command_is_idempotent(): void
    {
        $member = $this->makeMember();
        $book = $this->makeBook();
        $this->makeBorrowing($member, $book, 'pending', 10);

        $this->artisan('requests:cancel-stale')->assertExitCode(0);
        $this->artisan('requests:cancel-stale')->assertExitCode(0);

        $this->assertSame(1, Borrowing::where('status', 'cancelled')->count());
        $this->assertSame(1, DB::table('transaction_audit_logs')->where('action', 'borrowing.request_expired')->count());
    }
}
