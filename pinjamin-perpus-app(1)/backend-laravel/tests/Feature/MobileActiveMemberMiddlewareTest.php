<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\FineCase;
use App\Models\Member;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Regresi `active-member` untuk anggota yang diblokir karena denda.
 *
 * Bug sebelumnya: cabang "boleh saat diblokir" memanggil $next() tanpa
 * memindahkan user resolver ke model Member, sehingga controller memanggil
 * `App\Models\User::borrowings()` → 500. Selain itu daftar denda memakai id
 * User (bukan id Member) sehingga data denda tidak pernah muncul.
 */
class MobileActiveMemberMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeUser(string $role = 'member'): User
    {
        return User::create([
            'name' => 'Anggota Denda',
            'email' => 'denda-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $role,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
    }

    private function makeMember(User $user, array $attributes = []): Member
    {
        return Member::create(array_merge([
            'user_id' => $user->id,
            'member_id' => 'M'.random_int(10000, 99999),
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '081200000000',
            'password' => Hash::make('Password123'),
            'type' => 'Umum',
            'account_type' => 'member',
            'status' => 'active',
            'fines' => 0,
            'is_blocked_by_fine' => false,
        ], $attributes));
    }

    /**
     * @return array{0:Member,1:Borrowing,2:FineCase}
     */
    private function makeBlockedMemberWithData(): array
    {
        $user = $this->makeUser();
        $member = $this->makeMember($user, [
            'status' => 'blocked',
            'is_blocked_by_fine' => true,
            'fines' => 50000,
        ]);

        $book = Book::create([
            'title' => 'Buku Denda '.random_int(1, 99999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'DN-'.random_int(100000, 999999),
            'category_id' => Category::firstOrCreate(['name' => 'Denda Test'])->id,
            'stock' => 0,
        ]);

        $active = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now()->subDays(20)->toDateString(),
            'due_date' => now()->subDays(13)->toDateString(),
            'status' => 'overdue',
            'source' => 'mobile',
        ]);

        $fine = FineCase::create([
            'code' => 'FC-TEST-'.random_int(1000, 9999),
            'member_id' => $member->id,
            'borrowing_id' => $active->id,
            'status' => 'unpaid',
            'origin' => 'automatic',
            'subtotal_amount' => 50000,
            'paid_amount' => 0,
            'outstanding_amount' => 50000,
            'currency' => 'IDR',
            'issued_at' => now(),
        ]);

        return [$member, $active, $fine];
    }

    public function test_blocked_member_can_still_read_active_borrowings(): void
    {
        [$member, $active] = $this->makeBlockedMemberWithData();

        $this->actingAs($member->user, 'sanctum')
            ->getJson('/api/mobile/borrowings?status=active&per_page=50&page=1')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['id' => $active->id]);
    }

    public function test_blocked_member_history_does_not_throw_user_borrowings_error(): void
    {
        [$member] = $this->makeBlockedMemberWithData();

        // Sebelum perbaikan: 500 "Call to undefined method App\Models\User::borrowings()".
        $this->actingAs($member->user, 'sanctum')
            ->getJson('/api/mobile/borrowings/history?per_page=15&page=1')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_blocked_member_fines_are_scoped_to_their_member_profile(): void
    {
        // Anggota lain dengan denda sendiri: tidak boleh ikut terbaca.
        $otherMember = $this->makeMember($this->makeUser());
        FineCase::create([
            'code' => 'FC-OTHER-'.random_int(1000, 9999),
            'member_id' => $otherMember->id,
            'status' => 'unpaid',
            'origin' => 'automatic',
            'subtotal_amount' => 10000,
            'paid_amount' => 0,
            'outstanding_amount' => 10000,
            'currency' => 'IDR',
            'issued_at' => now(),
        ]);

        [$member, , $fine] = $this->makeBlockedMemberWithData();

        $response = $this->actingAs($member->user, 'sanctum')
            ->getJson('/api/mobile/fines?per_page=50&page=1')
            ->assertOk()
            ->assertJsonPath('data.0.id', $fine->id)
            ->assertJsonPath('data.0.member_id', $member->id);

        $ids = collect($response->json('data'))->pluck('id');
        $this->assertCount(1, $ids, 'Hanya denda milik anggota ini yang boleh tampil.');
    }

    public function test_blocked_member_cannot_extend_loan(): void
    {
        [$member, $active] = $this->makeBlockedMemberWithData();

        $this->actingAs($member->user, 'sanctum')
            ->postJson("/api/mobile/borrowings/{$active->id}/extend", ['reason' => 'coba'])
            ->assertStatus(403)
            ->assertJsonPath('success', false);
    }

    public function test_blocked_member_can_prepare_fine_payment(): void
    {
        // Tanpa izin ini anggota diblokir denda terjebak: diminta melunasi denda
        // tetapi endpoint pembayarannya sendiri mengembalikan 403.
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-test',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-test',
            ], 201),
        ]);

        [$member, , $fine] = $this->makeBlockedMemberWithData();

        $this->actingAs($member->user, 'sanctum')
            ->postJson("/api/mobile/fines/{$fine->id}/pay-midtrans")
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.redirect_url', 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-test');

        $this->assertDatabaseHas('fine_transactions', [
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'status' => 'pending',
        ]);
    }

    public function test_guest_account_still_gets_membership_message(): void
    {
        $user = $this->makeUser('guest');
        $member = $this->makeMember($user, ['account_type' => 'guest']);

        $this->actingAs($member->user, 'sanctum')
            ->getJson('/api/mobile/borrowings?status=active')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Fitur ini hanya untuk member aktif. Silakan ajukan menjadi member terlebih dahulu di halaman profil.');
    }
}
