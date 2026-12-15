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
 * Scan eksemplar di meja sirkulasi tanpa memilih anggota lebih dulu.
 *
 * `POST /api/borrowings/lookup-copy` harus mengembalikan pinjaman aktif beserta
 * data peminjam lengkap, dan `POST /api/copies/lookup` harus menerima payload QR
 * eksemplar berbentuk JSON (lebih dari 64 karakter) agar label asli dapat dipindai.
 */
class CirculationCopyLookupTest extends TestCase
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
            'name' => 'Petugas Sirkulasi '.random_int(1, 9999),
            'email' => 'lookup-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(): Member
    {
        return Member::create([
            'member_id' => 'M'.random_int(10000, 99999),
            'name' => 'Peminjam Eksemplar',
            'email' => 'lookup-m-'.random_int(1000, 9999).'@perpus.test',
            'phone' => '081200000000',
            'password' => Hash::make('Password123'),
            'status' => 'active',
            'fines' => 0,
        ]);
    }

    /**
     * @return array{0:Book,1:BookCopy,2:Borrowing,3:Member}
     */
    private function makeActiveLoan(): array
    {
        $book = Book::create([
            'title' => 'Buku Lookup '.random_int(1, 999999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'LK-'.random_int(100000, 999999),
            'category_id' => Category::firstOrCreate(['name' => 'Lookup Test'])->id,
            'stock' => 0,
        ]);

        $copy = BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => 'on_loan',
            'condition' => 'good',
        ]);

        $member = $this->makeMember();

        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'book_copy_id' => $copy->id,
            'borrow_date' => now()->subDays(3)->toDateString(),
            'due_date' => now()->addDays(4)->toDateString(),
            'status' => 'active',
            'source' => 'web_staff',
        ]);

        return [$book, $copy, $borrowing, $member];
    }

    public function test_lookup_copy_returns_active_loan_and_borrower_for_json_qr(): void
    {
        [$book, $copy, $borrowing, $member] = $this->makeActiveLoan();

        $qr = json_encode([
            'type' => 'copy',
            'copy_code' => $copy->copy_code,
            'ulid' => $copy->ulid,
            'book_id' => (int) $book->id,
        ]);

        $this->assertGreaterThan(64, strlen((string) $qr), 'Payload QR asli melebihi 64 karakter.');

        $response = $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson('/api/borrowings/lookup-copy', ['code' => $qr]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.borrowing.id', $borrowing->id)
            ->assertJsonPath('data.member.id', $member->id)
            ->assertJsonPath('data.member.name', $member->name)
            ->assertJsonPath('data.member.member_id', $member->member_id)
            ->assertJsonPath('data.book.id', $book->id)
            ->assertJsonPath('data.copy.copy_code', $copy->copy_code);
    }

    public function test_lookup_copy_accepts_plain_copy_code(): void
    {
        [, $copy, $borrowing] = $this->makeActiveLoan();

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson('/api/borrowings/lookup-copy', ['code' => strtolower($copy->copy_code)])
            ->assertOk()
            ->assertJsonPath('data.borrowing.id', $borrowing->id);
    }

    public function test_lookup_copy_rejects_copy_that_is_not_on_loan(): void
    {
        [, $copy] = $this->makeActiveLoan();
        $copy->forceFill(['circulation_status' => 'available'])->save();

        // Peminjaman aktif dihapus agar tidak ada yang tertaut.
        Borrowing::query()->update(['status' => 'returned', 'return_date' => now()->toDateString()]);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson('/api/borrowings/lookup-copy', ['code' => $copy->copy_code])
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_lookup_copy_returns_404_for_unknown_code(): void
    {
        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson('/api/borrowings/lookup-copy', ['code' => 'PIP-EX-9999-9999'])
            ->assertStatus(404);
    }

    public function test_copy_lookup_accepts_long_json_payload_from_printed_label(): void
    {
        [$book, $copy] = $this->makeActiveLoan();

        $qr = json_encode([
            'type' => 'copy',
            'copy_code' => $copy->copy_code,
            'ulid' => $copy->ulid,
            'book_id' => (int) $book->id,
        ]);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson('/api/copies/lookup', ['code' => $qr])
            ->assertOk()
            ->assertJsonPath('data.type', 'copy')
            ->assertJsonPath('data.copy.copy_code', $copy->copy_code);
    }

    public function test_borrowing_index_can_search_by_copy_code(): void
    {
        [, $copy, $borrowing] = $this->makeActiveLoan();

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->getJson('/api/borrowings?search='.urlencode($copy->copy_code))
            ->assertOk()
            ->assertJsonFragment(['id' => $borrowing->id]);
    }
}
