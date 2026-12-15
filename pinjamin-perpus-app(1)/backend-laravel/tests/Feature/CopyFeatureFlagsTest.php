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
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CopyFeatureFlagsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['copies.stock_source' => 'legacy', 'copies.enforce_checkout' => false]);
    }

    private function makeStaff(): User
    {
        $user = User::create([
            'name' => 'Kasir Flag',
            'email' => 'flag-'.random_int(1000, 9999).'@perpus.test',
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
            'member_id' => 'FLAG-'.random_int(10000, 99999),
            'account_type' => 'member',
            'name' => 'Anggota Flag',
            'email' => 'flag-member-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }

    private function makeBook(int $available = 1, int $onLoan = 0): array
    {
        $category = Category::firstOrCreate(['name' => 'Flag Category']);

        $book = Book::create([
            'title' => 'Buku Flag '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2026,
            'isbn' => 'FLAG-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        $codes = [];
        $seq = 1;

        foreach (['available' => $available, 'on_loan' => $onLoan] as $status => $count) {
            for ($i = 0; $i < $count; $i++) {
                $copy = BookCopy::factory()->create([
                    'book_id' => $book->id,
                    'copy_seq' => $seq,
                    'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $seq),
                    'circulation_status' => $status,
                ]);
                $codes[$status][] = $copy->copy_code;
                $seq++;
            }
        }

        return [$book, $codes];
    }

    public function test_stock_source_legacy_uses_title_stock(): void
    {
        [$book] = $this->makeBook(2);
        $book->forceFill(['stock' => 50])->save();

        $this->assertSame(50, $book->fresh()->available_stock);
    }

    public function test_stock_source_copies_counts_only_available_copies(): void
    {
        [$book] = $this->makeBook(2, 1);
        $book->forceFill(['stock' => 50])->save();
        config(['copies.stock_source' => 'copies']);

        $this->assertSame(2, $book->fresh()->available_stock);
    }

    public function test_enforce_checkout_requires_copy_code_when_copies_exist(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        [$book, $codes] = $this->makeBook(1);
        config(['copies.enforce_checkout' => true]);

        // Blueprint §9.1: error per baris — pesan merujuk unit, bukan kode umum.
        $response = $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id]],
        ])->assertStatus(422);

        $this->assertStringContainsString(
            'wajib memilih eksemplar',
            json_encode($response->json('errors'))
        );

        $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id, 'copy_code' => $codes['available'][0]]],
        ])->assertCreated();
    }

    public function test_enforce_checkout_allows_title_only_for_book_without_copies(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        [$book] = $this->makeBook(0);
        $book->forceFill(['stock' => 1])->save();
        config(['copies.enforce_checkout' => true, 'copies.stock_source' => 'legacy']);

        $this->actingAs($staff, 'sanctum')->postJson('/api/borrowings/checkout', [
            'member_id' => $member->id,
            'items' => [['book_id' => $book->id]],
        ])->assertCreated();
    }

    public function test_legacy_create_loan_is_blocked_when_enforced_and_copies_exist(): void
    {
        [$book] = $this->makeBook(1);
        $loans = app(\App\Services\Circulation\LoanService::class);
        $staff = $this->makeStaff();
        $member = $this->makeMember();
        config(['copies.enforce_checkout' => true]);

        $this->expectException(ValidationException::class);
        $loans->createLoan($member, $book, $staff, autoConfirm: true);
    }
}
