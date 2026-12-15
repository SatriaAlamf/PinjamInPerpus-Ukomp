<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CopyCirculationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(string $slug = 'kasir', string $legacy = 'petugas'): User
    {
        $user = User::create([
            'name' => 'Staff '.$slug,
            'email' => $slug.'-circ-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(string $code = 'CIR-M-1'): Member
    {
        return Member::create([
            'member_id' => $code.'-'.random_int(100, 999),
            'account_type' => 'member',
            'name' => 'Anggota Sirkulasi',
            'email' => $code.'-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }

    private function makeBook(int $copies = 2, string $isbn = 'CIR-0001'): Book
    {
        $category = Category::firstOrCreate(['name' => 'Circulation Category']);

        $book = Book::create([
            'title' => 'Buku Sirkulasi '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => $isbn.'-'.random_int(1000, 9999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        for ($i = 1; $i <= $copies; $i++) {
            BookCopy::factory()->available()->create([
                'book_id' => $book->id,
                'copy_seq' => $i,
                'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $i),
            ]);
        }

        return $book;
    }

    public function test_checkout_batch_assigns_copies_and_writes_events(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        $bookA = $this->makeBook(1, 'CIR-A');
        $bookB = $this->makeBook(1, 'CIR-B');

        $response = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [
                ['book_id' => $bookA->id],
                ['book_id' => $bookB->id],
            ],
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.summary.total_items', 2)
            ->assertJsonPath('data.replay', false);

        $batch = $response->json('data.batch');
        $this->assertNotEmpty($batch);

        $borrowings = \App\Models\Borrowing::where('loan_batch_id', $batch)->get();
        $this->assertCount(2, $borrowings);

        foreach ($borrowings as $borrowing) {
            $this->assertNotNull($borrowing->book_copy_id);
            $this->assertSame('on_loan', BookCopy::find($borrowing->book_copy_id)->circulation_status);
        }

        $this->assertSame(2, \App\Models\BookCopyEvent::where('event_type', 'loaned')->count());
    }

    public function test_checkout_is_idempotent_with_key(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $payload = [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id]],
        ];

        $first = $this->actingAs($staff, 'sanctum')
            ->postJson('/api/borrowings/checkout', $payload, ['Idempotency-Key' => 'key-123'])
            ->assertCreated();

        $second = $this->actingAs($staff, 'sanctum')
            ->postJson('/api/borrowings/checkout', $payload, ['Idempotency-Key' => 'key-123'])
            ->assertCreated()
            ->assertJsonPath('data.replay', true);

        $this->assertSame($first->json('data.batch'), $second->json('data.batch'));
        $this->assertSame(1, \App\Models\Borrowing::count());
    }

    public function test_checkout_rejects_duplicate_copy_codes(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        $book = $this->makeBook(1);
        $code = BookCopy::where('book_id', $book->id)->value('copy_code');

        $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [
                ['book_id' => $book->id, 'copy_code' => $code],
                ['book_id' => $book->id, 'copy_code' => $code],
            ],
        ])->assertStatus(422);
    }

    public function test_checkout_rejects_copy_from_other_title(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        $bookA = $this->makeBook(1, 'CIR-X');
        $bookB = $this->makeBook(1, 'CIR-Y');
        $codeB = BookCopy::where('book_id', $bookB->id)->value('copy_code');

        $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $bookA->id, 'copy_code' => $codeB]],
        ])->assertStatus(422);
    }

    public function test_checkout_keeps_legacy_behavior_when_title_has_no_copies(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();

        $category = Category::firstOrCreate(['name' => 'Circulation Category']);
        $book = Book::create([
            'title' => 'Buku Tanpa Eksemplar',
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'CIR-LEGACY-'.random_int(1000, 9999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);

        $response = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id]],
        ])->assertCreated();

        $this->assertNull($response->json('data.borrowings.0.book_copy_id'));
    }

    public function test_confirm_loan_assigns_available_copy(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $borrowing = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings', [
            'member_id' => $member->id,
            'book_id' => $book->id,
        ])->assertCreated()->json('data');

        $this->assertNull($borrowing['book_copy_id']);

        $confirmed = $this->actingAs($staff, 'sanctum')
            ->postJson("/api/borrowings/{$borrowing['id']}/confirm")
            ->assertOk();

        $this->assertNotNull($confirmed->json('data.book_copy_id'));
        $copy = BookCopy::find($confirmed->json('data.book_copy_id'));
        $this->assertSame('on_loan', $copy->circulation_status);
    }

    public function test_checkin_returned_good_makes_copy_available(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $checkout = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id]],
        ])->assertCreated();

        $borrowingId = $checkout->json('data.borrowings.0.id');
        $copyId = $checkout->json('data.borrowings.0.book_copy_id');

        $this->actingAs($staff, 'sanctum')->postJson("/api/borrowings/{$borrowingId}/checkin", [
            'outcome' => 'returned_good',
            'condition' => 'good',
        ])->assertOk()->assertJsonPath('data.copy.circulation_status', 'available');

        $this->assertSame('available', BookCopy::find($copyId)->circulation_status);
    }

    /** Blueprint K-2: foto kerusakan opsional — check-in rusak tetap sukses. */
    public function test_checkin_damaged_without_photo_succeeds(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $checkout = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id]],
        ])->assertCreated();

        $borrowingId = $checkout->json('data.borrowings.0.id');

        $this->actingAs($staff, 'sanctum')->postJson("/api/borrowings/{$borrowingId}/checkin", [
            'outcome' => 'returned_damaged',
            'condition' => 'damaged',
        ])->assertOk()->assertJsonPath('data.copy.circulation_status', 'maintenance');
    }

    public function test_checkin_lost_marks_copy_lost_without_double_decrement(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        $book = $this->makeBook(2);

        $checkout = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id]],
        ])->assertCreated();

        $borrowingId = $checkout->json('data.borrowings.0.id');
        $copyId = $checkout->json('data.borrowings.0.book_copy_id');

        $this->actingAs($staff, 'sanctum')->postJson("/api/borrowings/{$borrowingId}/checkin", [
            'outcome' => 'lost',
            'condition' => 'good',
        ])->assertOk();

        $this->assertSame('lost', BookCopy::find($copyId)->circulation_status);

        $remaining = BookCopy::where('book_id', $book->id)
            ->whereNotIn('circulation_status', ['retired', 'lost'])
            ->count();
        $this->assertSame($remaining, (int) $book->fresh()->stock);
    }

    public function test_scan_return_by_copy_code_targets_the_right_borrowing(): void
    {
        $staff = $this->makeStaff();
        $memberA = $this->makeMember('CIR-A');
        $memberB = $this->makeMember('CIR-B');
        $book = $this->makeBook(2);

        $codes = BookCopy::where('book_id', $book->id)->orderBy('copy_seq')->pluck('copy_code')->all();

        $first = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $memberA->id,
            'items' => [['book_id' => $book->id, 'copy_code' => $codes[0]]],
        ])->assertCreated();

        $second = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $memberB->id,
            'items' => [['book_id' => $book->id, 'copy_code' => $codes[1]]],
        ])->assertCreated();

        $targetBorrowingId = $second->json('data.borrowings.0.id');
        $this->assertNotSame($first->json('data.borrowings.0.id'), $targetBorrowingId);

        $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/scan-return', [
            'qr_data' => $codes[1],
            'book_condition' => 'good',
        ])->assertOk();

        $this->assertSame('returned', \App\Models\Borrowing::find($targetBorrowingId)->status);
        $this->assertSame('active', \App\Models\Borrowing::find($first->json('data.borrowings.0.id'))->status);
    }

    public function test_checkout_requires_approve_permission(): void
    {
        $user = $this->makeStaff('member_manager', 'staff');
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $this->actingAs($user, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id]],
        ])->assertForbidden();
    }
}
