<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Skenario negatif & edge case (09 §10) yang dapat diotomasi.
 * N-14/N-15 (unggah berkas) belum dapat diuji karena API masih menerima path string.
 * N-24 (override) belum ada endpoint-nya. N-37 (berita acara hilang) belum diimplementasikan.
 */
class CopyNegativeCaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(string $slug = 'admin', string $legacy = 'admin'): User
    {
        $user = User::create([
            'name' => 'Staff '.$slug,
            'email' => $slug.'-neg-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(array $overrides = []): Member
    {
        return Member::create(array_merge([
            'member_id' => 'NEG-'.random_int(10000, 99999),
            'account_type' => 'member',
            'name' => 'Anggota Negatif',
            'email' => 'neg-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ], $overrides));
    }

    private function makeMemberUser(Member $member): User
    {
        $user = User::create([
            'name' => $member->name,
            'email' => 'neg-user-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $member->update(['user_id' => $user->id]);

        return $user;
    }

    private function makeBook(int $copies = 1, string $status = 'available'): array
    {
        $category = Category::firstOrCreate(['name' => 'Negative Category']);

        $book = Book::create([
            'title' => 'Buku Negatif '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'NEG-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        $count = $copies;
        $copies = [];

        for ($i = 1; $i <= $count; $i++) {
            $copies[] = BookCopy::factory()->create([
                'book_id' => $book->id,
                'copy_seq' => $i,
                'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $i),
                'circulation_status' => $status,
            ]);
        }

        return [$book, $copies];
    }

    private function checkout(User $staff, Member $member, array $items)
    {
        return $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => $items,
        ]);
    }

    /** N-01 */
    public function test_checkout_with_copy_of_another_title_is_rejected(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        [$bookA] = $this->makeBook(1);
        [$bookB, $copiesB] = $this->makeBook(1);

        $response = $this->checkout($staff, $member, [
            ['book_id' => $bookA->id, 'copy_code' => $copiesB[0]->copy_code],
        ])->assertStatus(422);

        $this->assertFalse($response->json('success'));
    }

    /** N-04 */
    public function test_returning_borrowing_that_is_not_active_is_rejected(): void
    {
        $staff = $this->makeStaff();
        [$book] = $this->makeBook(1);

        $borrowing = Borrowing::create([
            'member_id' => $this->makeMember()->id,
            'book_id' => $book->id,
            'borrow_date' => now()->subDays(10),
            'due_date' => now()->subDays(3),
            'status' => 'returned',
            'return_date' => now()->subDays(2),
        ]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/borrowings/{$borrowing->id}/checkin", [
                'outcome' => 'returned_good',
                'condition' => 'good',
            ])->assertStatus(409)->assertJsonPath('errors.code', 'DOUBLE_RETURN');
    }

    /** N-05 */
    /** Blueprint §8.3: retire via transisi dihapus — aksi tidak dikenal (422). */
    public function test_retire_rejects_copy_that_is_on_loan(): void
    {
        $admin = $this->makeStaff();
        $member = $this->makeMember();
        [$book] = $this->makeBook(1);

        $this->checkout($admin, $member, [['book_id' => $book->id]])->assertCreated();
        $copy = BookCopy::where('book_id', $book->id)->first();

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copy->id}/transition", [
            'action' => 'retire',
            'reason' => str_repeat('Rusak berat. ', 3),
            'confirm_code' => $copy->copy_code,
        ])->assertStatus(422);
    }

    /** N-08 */
    public function test_inspection_scan_rejects_retired_copy(): void
    {
        $admin = $this->makeStaff();
        [$book, $copies] = $this->makeBook(1, 'retired');

        $session = $this->actingAs($admin, 'sanctum')->postJson('/api/inspection-sessions', [
            'name' => 'Opname Negatif',
            'scope_type' => 'all',
            'scheduled_date' => now()->toDateString(),
        ])->assertCreated()->json('data');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/scan", [
                'code' => $copies[0]->copy_code,
                'result' => 'found',
            ])->assertStatus(422);
    }

    /** N-09 */
    public function test_completing_session_twice_is_rejected(): void
    {
        $admin = $this->makeStaff();
        $this->makeBook(1);

        $session = $this->actingAs($admin, 'sanctum')->postJson('/api/inspection-sessions', [
            'name' => 'Opname Ganda',
            'scope_type' => 'all',
            'scheduled_date' => now()->toDateString(),
        ])->assertCreated()->json('data');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/complete", [])->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/complete", [])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'SESSION_NOT_ACTIVE');
    }

    /** N-10 + N-30 */
    public function test_lost_and_pending_label_copies_cannot_be_checked_out(): void
    {
        $admin = $this->makeStaff();
        $member = $this->makeMember();
        [$lostBook, $lostCopies] = $this->makeBook(1, 'lost');
        [$pendingBook, $pendingCopies] = $this->makeBook(1, 'pending_label');

        $this->checkout($admin, $member, [
            ['book_id' => $lostBook->id, 'copy_code' => $lostCopies[0]->copy_code],
        ])->assertStatus(422);

        $this->checkout($admin, $member, [
            ['book_id' => $pendingBook->id, 'copy_code' => $pendingCopies[0]->copy_code],
        ])->assertStatus(422);

        $this->assertSame('lost', $lostCopies[0]->fresh()->circulation_status);
        $this->assertSame('pending_label', $pendingCopies[0]->fresh()->circulation_status);
    }

    /** N-11 */
    public function test_damaged_copy_cannot_be_checked_out(): void
    {
        $admin = $this->makeStaff();
        $member = $this->makeMember();
        [$book, $copies] = $this->makeBook(1);
        $copies[0]->forceFill(['condition' => 'damaged'])->save();

        $this->checkout($admin, $member, [
            ['book_id' => $book->id, 'copy_code' => $copies[0]->copy_code],
        ])->assertStatus(422);
    }

    /** N-12 */
    public function test_member_with_fines_cannot_checkout(): void
    {
        $admin = $this->makeStaff();
        $member = $this->makeMember(['fines' => 5000]);
        [$book] = $this->makeBook(1);

        \App\Models\FineCase::create([
            'code' => 'FINE-NEG-'.random_int(1000, 9999),
            'member_id' => $member->id,
            'status' => 'unpaid',
            'origin' => 'manual',
            'subtotal_amount' => 5000,
            'paid_amount' => 0,
            'outstanding_amount' => 5000,
            'currency' => 'IDR',
        ]);

        $this->checkout($admin, $member, [['book_id' => $book->id]])->assertStatus(422);
    }

    /** N-16 */
    public function test_member_token_cannot_call_staff_endpoint(): void
    {
        $member = $this->makeMember();
        $user = $this->makeMemberUser($member);

        $this->actingAs($user, 'sanctum')->getJson('/api/copies')->assertForbidden();
        $this->actingAs($user, 'sanctum')->getJson('/api/copies/reconciliation')->assertForbidden();
    }

    /** N-17 */
    public function test_member_cannot_request_return_for_other_member(): void
    {
        [, $member] = [$this->makeMember(), $this->makeMember()];
        $other = $this->makeMember();
        [$book] = $this->makeBook(1);

        $borrowing = Borrowing::create([
            'member_id' => $other->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => now()->addDays(7),
            'status' => 'active',
        ]);

        $user = $this->makeMemberUser($member);

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/mobile/borrowings/{$borrowing->id}/request-return")
            ->assertForbidden();
    }

    /** N-20 — Blueprint §8.3: label/reprint dihapus; penggantinya print/reprint. */
    public function test_print_reprint_is_idempotent_for_payload(): void
    {
        $admin = $this->makeStaff();
        [$book, $copies] = $this->makeBook(1, 'available');

        $first = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/copies/{$copies[0]->id}/print/reprint", ['layout' => '80x50'])->assertOk();
        $second = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/copies/{$copies[0]->id}/print/reprint", ['layout' => '80x50'])->assertOk();

        $this->assertSame($first->json('data.copy_code'), $second->json('data.copy_code'));
    }

    /** N-21 */
    public function test_two_cashiers_checkout_same_title_different_copies(): void
    {
        $kasirA = $this->makeStaff('kasir', 'petugas');
        $kasirB = $this->makeStaff('kasir', 'petugas');
        $memberA = $this->makeMember();
        $memberB = $this->makeMember();
        [$book, $copies] = $this->makeBook(2);

        $this->checkout($kasirA, $memberA, [['book_id' => $book->id, 'copy_code' => $copies[0]->copy_code]])
            ->assertCreated();
        $this->checkout($kasirB, $memberB, [['book_id' => $book->id, 'copy_code' => $copies[1]->copy_code]])
            ->assertCreated();

        $this->assertSame(2, BookCopy::where('book_id', $book->id)->where('circulation_status', 'on_loan')->count());
    }

    /** N-22 */
    public function test_legacy_borrowing_without_copy_can_still_be_returned(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        [$book] = $this->makeBook(1);

        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now()->subDays(3),
            'due_date' => now()->addDays(4),
            'status' => 'active',
        ]);

        $this->assertNull($borrowing->book_copy_id);

        $this->actingAs($staff, 'sanctum')->postJson("/api/borrowings/{$borrowing->id}/checkin", [
            'outcome' => 'returned_good',
            'condition' => 'good',
        ])->assertOk();

        $this->assertSame('returned', $borrowing->fresh()->status);
    }

    /** N-23 — Blueprint D-Q2: apply dihapus; endpoint 404. */
    public function test_reconciliation_apply_is_removed(): void
    {
        $admin = $this->makeStaff();
        [$book] = $this->makeBook(1);
        $book->forceFill(['stock' => 5])->save();

        $this->actingAs($admin, 'sanctum')->postJson('/api/copies/reconciliation/apply', [
            'book_id' => $book->id,
            'action' => 'sync_cache',
            'reason' => 'pendek',
        ])->assertNotFound();
    }

    /** N-27 */
    public function test_maintenance_complete_without_condition_is_rejected(): void
    {
        $admin = $this->makeStaff();
        [$book, $copies] = $this->makeBook(1);

        $case = $this->actingAs($admin, 'sanctum')->postJson('/api/maintenance', [
            'book_copy_id' => $copies[0]->id,
            'severity' => 'minor',
            'description' => 'Perbaikan tanpa kondisi akhir',
        ])->assertCreated()->json('data');

        // Blueprint: submit → approve → start (alur approval).
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/submit", [
            'severity' => 'minor',
            'action' => 'repair_internal',
        ])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve", [
            'note' => 'Disetujui untuk uji.',
        ])->assertOk();
        $this->actingAs($admin, 'sanctum')->putJson("/api/maintenance/{$case['id']}", [
            'action' => 'start',
        ])->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/complete", [
            'layak' => true,
        ])->assertStatus(422)->assertJsonPath('errors.code', 'CONDITION_REQUIRED');
    }

    /** N-29 */
    public function test_book_without_copies_has_zero_availability_and_no_error(): void
    {
        [$book] = $this->makeBook(0);

        $this->getJson("/api/mobile/catalog/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.copies_availability.total', 0)
            ->assertJsonPath('data.copies_availability.available', 0);
    }

    /** N-38 — Blueprint §8.3: retire langsung dihapus (endpoint 404). */
    public function test_kasir_cannot_retire_copy(): void
    {
        $kasir = $this->makeStaff('kasir', 'petugas');
        [$book, $copies] = $this->makeBook(1);

        $this->actingAs($kasir, 'sanctum')->postJson("/api/copies/{$copies[0]->id}/retire", [
            'reason' => str_repeat('Rusak berat. ', 3),
            'confirm_code' => $copies[0]->copy_code,
        ])->assertNotFound();
    }

    /** N-39/N-40 — Blueprint §8.3: retire langsung dihapus (endpoint 404). */
    public function test_retire_endpoints_are_removed(): void
    {
        $admin = $this->makeStaff();
        [$book, $copies] = $this->makeBook(1);

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copies[0]->id}/retire", [
            'reason' => 'rusak',
            'confirm_code' => $copies[0]->copy_code,
        ])->assertNotFound();

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copies[0]->id}/retire", [
            'reason' => str_repeat('Rusak berat. ', 3),
            'confirm_code' => 'PIP-EX-0000-0000',
        ])->assertNotFound();
    }

    /** N-32 / N-33 */
    public function test_member_cannot_request_same_title_twice(): void
    {
        $member = $this->makeMember();
        $user = $this->makeMemberUser($member);
        [$book] = $this->makeBook(1);

        $this->actingAs($user, 'sanctum')->postJson('/api/mobile/borrowings/request', [
            'book_id' => $book->id,
        ])->assertCreated();

        $this->actingAs($user, 'sanctum')->postJson('/api/mobile/borrowings/request', [
            'book_id' => $book->id,
        ])->assertStatus(422);
    }
}
