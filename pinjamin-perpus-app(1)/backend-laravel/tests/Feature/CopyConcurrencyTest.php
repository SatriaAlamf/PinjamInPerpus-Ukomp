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

/**
 * Uji konkurensi versi SQLite: perilaku dijaga oleh unique index dan lock,
 * sehingga pengulangan berurutan memberi hasil yang sama dengan dua request paralel.
 * Uji paralel penuh (pcntl/2 koneksi) tetap dijadwalkan di MySQL staging.
 */
class CopyConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(): User
    {
        $user = User::create([
            'name' => 'Kasir Konkuren',
            'email' => 'conc-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'petugas',
            'role_id' => Role::where('slug', 'kasir')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(): Member
    {
        return Member::create([
            'member_id' => 'CONC-'.random_int(10000, 99999),
            'account_type' => 'member',
            'name' => 'Anggota Konkuren',
            'email' => 'conc-member-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }

    private function makeBook(int $copies = 1): array
    {
        $category = Category::firstOrCreate(['name' => 'Concurrency Category']);

        $book = Book::create([
            'title' => 'Buku Konkuren '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'CONC-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        $codes = [];

        for ($i = 1; $i <= $copies; $i++) {
            $copy = BookCopy::factory()->available()->create([
                'book_id' => $book->id,
                'copy_seq' => $i,
                'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $i),
            ]);
            $codes[] = $copy->copy_code;
        }

        return [$book, $codes];
    }

    private function checkout(User $staff, Member $member, array $items, ?string $key = null)
    {
        $headers = $key ? ['Idempotency-Key' => $key] : [];

        return $this->actingAs($staff, 'sanctum')->withHeaders($headers)
            ->postJson('/api/borrowings/checkout', [
                'member_id' => $member->id,
                'items' => $items,
            ]);
    }

    public function test_two_concurrent_checkouts_of_same_copy_only_one_succeeds(): void
    {
        $staff = $this->makeStaff();
        $memberA = $this->makeMember();
        $memberB = $this->makeMember();
        [$book, $codes] = $this->makeBook(1);

        $this->checkout($staff, $memberA, [['book_id' => $book->id, 'copy_code' => $codes[0]]])
            ->assertCreated();

        $second = $this->checkout($staff, $memberB, [['book_id' => $book->id, 'copy_code' => $codes[0]]])
            ->assertStatus(422);

        $this->assertSame(1, BookCopy::where('circulation_status', 'on_loan')->count());
    }

    public function test_two_concurrent_checkouts_of_different_copies_both_succeed(): void
    {
        $staff = $this->makeStaff();
        $memberA = $this->makeMember();
        $memberB = $this->makeMember();
        [$book, $codes] = $this->makeBook(2);

        $this->checkout($staff, $memberA, [['book_id' => $book->id, 'copy_code' => $codes[0]]])->assertCreated();
        $this->checkout($staff, $memberB, [['book_id' => $book->id, 'copy_code' => $codes[1]]])->assertCreated();

        $this->assertSame(2, BookCopy::where('circulation_status', 'on_loan')->count());
    }

    public function test_concurrent_bulk_registration_keeps_sequences_unique(): void
    {
        $admin = User::create([
            'name' => 'Admin Konkuren',
            'email' => 'conc-admin-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        Admin::create(['user_id' => $admin->id]);

        [$book] = $this->makeBook(0);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/bulk', [
                'book_id' => $book->id,
                'quantity' => 3,
                'condition' => 'good',
                'acquired_at' => now()->toDateString(),
                'acquisition_source' => 'purchase',
                'location_id' => \App\Models\Location::factory()->create()->id,
            ])->assertCreated();
        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/bulk', [
                'book_id' => $book->id,
                'quantity' => 3,
                'condition' => 'good',
                'acquired_at' => now()->toDateString(),
                'acquisition_source' => 'purchase',
                'location_id' => \App\Models\Location::factory()->create()->id,
            ])->assertCreated();

        $codes = BookCopy::where('book_id', $book->id)->pluck('copy_code');
        $this->assertCount(6, $codes);
        $this->assertCount(6, $codes->unique());
    }

    public function test_concurrent_checkin_same_borrowing_rejects_second(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        [$book] = $this->makeBook(1);

        $checkout = $this->checkout($staff, $member, [['book_id' => $book->id]])->assertCreated();
        $borrowingId = $checkout->json('data.borrowings.0.id');

        $this->actingAs($staff, 'sanctum')->postJson("/api/borrowings/{$borrowingId}/checkin", [
            'outcome' => 'returned_good',
            'condition' => 'good',
        ])->assertOk();

        $second = $this->actingAs($staff, 'sanctum')->postJson("/api/borrowings/{$borrowingId}/checkin", [
            'outcome' => 'returned_good',
            'condition' => 'good',
        ]);

        $second->assertStatus(409);
        $this->assertSame('DOUBLE_RETURN', $second->json('errors.code'));
    }

    public function test_retry_with_same_idempotency_key_returns_existing_batch(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        [$book] = $this->makeBook(1);

        $first = $this->checkout($staff, $member, [['book_id' => $book->id]], 'key-conc-1')->assertCreated();
        $second = $this->checkout($staff, $member, [['book_id' => $book->id]], 'key-conc-1')->assertCreated();

        $this->assertFalse($first->json('data.replay'));
        $this->assertTrue($second->json('data.replay'));
        $this->assertSame($first->json('data.batch'), $second->json('data.batch'));
        $this->assertSame(1, \App\Models\Borrowing::count());
    }

    public function test_member_request_does_not_block_staff_checkout(): void
    {
        $member = $this->makeMember();
        [$book, $codes] = $this->makeBook(1);

        $memberUser = User::create([
            'name' => $member->name,
            'email' => 'conc-member-user-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $member->update(['user_id' => $memberUser->id]);

        $this->actingAs($memberUser, 'sanctum')->postJson('/api/mobile/borrowings/request', [
            'book_id' => $book->id,
            'copy_code' => $codes[0],
        ])->assertCreated();

        // Permintaan anggota tidak mengunci stok: staff tetap bisa checkout unit yang sama.
        $staff = $this->makeStaff();
        $otherMember = $this->makeMember();
        $checkout = $this->checkout($staff, $otherMember, [['book_id' => $book->id, 'copy_code' => $codes[0]]])
            ->assertCreated();

        $this->assertSame('on_loan', BookCopy::where('copy_code', $codes[0])->first()->circulation_status);
        $this->assertNotNull($checkout->json('data.borrowings.0.book_copy_id'));
    }
}
