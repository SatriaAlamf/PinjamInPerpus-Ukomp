<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Menguji endpoint staf untuk Hybrid Library Service dari sisi HTTP:
 * kontrak respons, validasi, dan matriks izin.
 *
 * Fokus utama: fitur baru TIDAK boleh menambah permission slug baru.
 * Semuanya menumpang pada izin yang sudah ada.
 */
class HybridLibraryEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    // ---------------------------------------------------------------
    // Helper
    // ---------------------------------------------------------------

    private function makeStaff(string $legacyRole, string $rbacSlug): User
    {
        $user = User::create([
            'name' => 'Staff '.$rbacSlug,
            'email' => $rbacSlug.'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacyRole,
            'role_id' => Role::where('slug', $rbacSlug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(array $overrides = []): Member
    {
        $type = MembershipType::firstOrCreate(
            ['code' => 'UMUM'],
            [
                'name' => 'Umum',
                'max_books' => 2,
                'loan_duration_days' => 7,
                'max_renewals' => 1,
                'renewal_duration_days' => 7,
                'fine_per_day' => 1000,
                'is_active' => true,
            ]
        );

        return Member::createWithGeneratedId(array_merge([
            'user_id' => null,
            'membership_type_id' => $type->id,
            'account_type' => 'member',
            'name' => 'Anggota Uji',
            'email' => 'anggota'.uniqid().'@example.test',
            'phone' => '08123456789',
            'address' => 'Jl. Uji 1',
            'type' => 'Umum',
            'status' => 'active',
            'is_blocked_by_fine' => false,
            'fines' => 0,
        ], $overrides));
    }

    /**
     * NIK 16 digit yang unik per pemanggilan.
     *
     * Dipakai agar setiap test tidak bentrok dengan constraint unik.
     * Sejak D-NIK-6 NIK tidak lagi wajib untuk semua pendaftaran.
     */
    private function makeNik(): string
    {
        return '3273'.str_pad((string) random_int(0, 999999999999), 12, '0', STR_PAD_LEFT);
    }

    private function makeBook(int $stock = 1): Book
    {
        $category = Category::firstOrCreate(['name' => 'Uji'], ['description' => 'Kategori uji']);

        return Book::create([
            'title' => 'Buku Uji',
            'author' => 'Penulis',
            'publisher' => 'Penerbit Uji',
            'publish_year' => 2024,
            'isbn' => 'ISBN-'.uniqid(),
            'category_id' => $category->id,
            'stock' => $stock,
            'replacement_price' => 50000,
        ]);
    }

    // ---------------------------------------------------------------
    // Quote: pratinjau tanpa menulis
    // ---------------------------------------------------------------

    public function test_quote_returns_eligibility_without_creating_borrowing(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember();
        $book = $this->makeBook(2);

        $this->actingAs($kasir, 'sanctum')
            ->getJson("/api/borrowings/quote?member_id={$member->id}&book_id={$book->id}")
            ->assertOk()
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.book.available_stock', 2)
            ->assertJsonPath('data.member.remaining_quota', 2)
            ->assertJsonStructure([
                'data' => [
                    'eligible', 'errors',
                    'member' => ['id', 'member_id', 'name', 'max_books', 'active_loans', 'remaining_quota'],
                    'book' => ['id', 'title', 'stock', 'available_stock'],
                    'loan' => ['duration_days', 'borrow_date', 'due_date'],
                ],
            ]);

        $this->assertSame(0, Borrowing::count(), 'Quote tidak boleh menulis apa pun');
    }

    public function test_quote_explains_ineligibility_reasons(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember(['is_blocked_by_fine' => true]);
        $book = $this->makeBook(1);

        $response = $this->actingAs($kasir, 'sanctum')
            ->getJson("/api/borrowings/quote?member_id={$member->id}&book_id={$book->id}")
            ->assertOk()
            ->assertJsonPath('data.eligible', false);

        $this->assertNotEmpty($response->json('data.errors'));
    }

    public function test_quote_requires_members_view_permission(): void
    {
        // book_manager tidak punya borrowings.view.
        $bookManager = $this->makeStaff('staff', 'book_manager');
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $this->actingAs($bookManager, 'sanctum')
            ->getJson("/api/borrowings/quote?member_id={$member->id}&book_id={$book->id}")
            ->assertStatus(403);
    }

    // ---------------------------------------------------------------
    // Satu langkah (auto_confirm)
    // ---------------------------------------------------------------

    public function test_staff_with_approve_permission_can_borrow_in_one_step(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/borrowings', [
                'member_id' => $member->id,
                'book_id' => $book->id,
                'auto_confirm' => true,
                'book_condition' => 'good',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.source', 'web_staff')
            ->assertJsonPath('data.condition_on_loan', 'good');

        $this->assertSame(1, Borrowing::count());
    }

    public function test_default_mode_still_creates_pending_for_backward_compatibility(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        // Klien lama yang tidak mengirim auto_confirm harus tetap bekerja.
        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/borrowings', [
                'member_id' => $member->id,
                'book_id' => $book->id,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'pending');
    }

    public function test_auto_confirm_is_rejected_without_approve_permission(): void
    {
        // member_manager punya members.* tapi tidak punya borrowings.approve.
        $memberManager = $this->makeStaff('staff', 'member_manager');
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $this->actingAs($memberManager, 'sanctum')
            ->postJson('/api/borrowings', [
                'member_id' => $member->id,
                'book_id' => $book->id,
                'auto_confirm' => true,
            ])
            ->assertStatus(403);
    }

    // ---------------------------------------------------------------
    // Perpanjangan langsung
    // ---------------------------------------------------------------

    public function test_staff_can_extend_an_active_loan(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember();

        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $this->makeBook(1)->id,
            'borrow_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'active',
            'source' => 'web_staff',
        ]);

        $originalDue = $borrowing->due_date->toDateString();

        $response = $this->actingAs($kasir, 'sanctum')
            ->postJson("/api/borrowings/{$borrowing->id}/extend", [
                'days' => 7,
                'reason' => 'Permintaan anggota',
            ])
            ->assertOk();

        // due_date diserialisasi ISO-8601 oleh cast 'date', jadi bandingkan
        // tanggalnya, bukan string mentahnya.
        $this->assertSame(
            \Carbon\Carbon::parse($originalDue)->addDays(7)->toDateString(),
            \Carbon\Carbon::parse($response->json('data.due_date'))->toDateString()
        );

        // Riwayat perpanjangan tercatat satu baris.
        $this->assertSame(1, $borrowing->fresh()->extensionRequests()->count());
    }

    public function test_extend_respects_extension_cap(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember();

        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $this->makeBook(1)->id,
            'borrow_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'active',
            'source' => 'web_staff',
        ]);

        // max_renewals = 1 untuk tipe UMUM.
        $this->actingAs($kasir, 'sanctum')
            ->postJson("/api/borrowings/{$borrowing->id}/extend", ['days' => 7])
            ->assertOk();

        $this->actingAs($kasir, 'sanctum')
            ->postJson("/api/borrowings/{$borrowing->id}/extend", ['days' => 7])
            ->assertStatus(422);
    }

    public function test_extend_rejects_returned_loan(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember();

        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $this->makeBook(1)->id,
            'borrow_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'status' => 'returned',
            'return_date' => now()->toDateString(),
            'source' => 'web_staff',
        ]);

        $this->actingAs($kasir, 'sanctum')
            ->postJson("/api/borrowings/{$borrowing->id}/extend", ['days' => 7])
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------
    // Pencarian anggota di meja
    // ---------------------------------------------------------------

    public function test_search_finds_member_by_name_and_reports_service_state(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember(['name' => 'Siti Rahmawati']);

        $response = $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/members/search?q=Siti')
            ->assertOk()
            ->assertJsonPath('data.count', 1)
            ->assertJsonPath('data.results.0.id', $member->id)
            ->assertJsonPath('data.results.0.has_account', false);

        // Field yang dibutuhkan petugas saat melayani harus tersedia.
        $result = $response->json('data.results.0');
        foreach (['member_id', 'name', 'phone', 'status', 'active_loans', 'outstanding_fines', 'has_overdue'] as $key) {
            $this->assertArrayHasKey($key, $result);
        }
    }

    public function test_search_finds_member_by_member_number(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember();

        $this->actingAs($kasir, 'sanctum')
            ->getJson("/api/members/search?q={$member->member_id}")
            ->assertOk()
            ->assertJsonPath('data.results.0.member_id', $member->member_id);
    }

    public function test_search_requires_query(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/members/search')
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------
    // Anggota tanpa akun + tautkan akun
    // ---------------------------------------------------------------

    public function test_staff_can_register_member_without_account(): void
    {
        $memberManager = $this->makeStaff('staff', 'member_manager');

        $this->actingAs($memberManager, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Pengunjung Tanpa Akun',
                'create_account' => false,
                'phone' => '081999888777',
                'address' => 'Jl. Tanpa Akun 5',
                'nik' => $this->makeNik(),
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.has_account', false)
            ->assertJsonPath('data.user_id', null);

        // Email tidak wajib: inilah inti dukungan anggota tanpa akun.
        $this->assertDatabaseHas('members', [
            'name' => 'Pengunjung Tanpa Akun',
            'user_id' => null,
            'email' => null,
        ]);
    }

    public function test_create_account_must_be_requested_explicitly(): void
    {
        // R7: default adalah TANPA akun. Pengunjung walk-in tidak boleh
        // dipaksa menyiapkan email/password hanya untuk didaftarkan.
        $memberManager = $this->makeStaff('staff', 'member_manager');

        $this->actingAs($memberManager, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Pendaftaran Default',
                'phone' => '081999888766',
                'address' => 'Jl. Uji 1',
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.has_account', false)
            ->assertJsonPath('data.user_id', null);
    }

    public function test_register_with_account_still_requires_email_and_password(): void
    {
        $memberManager = $this->makeStaff('staff', 'member_manager');

        $this->actingAs($memberManager, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Tanpa Email',
                'create_account' => true,
                'phone' => '081999888777',
                'address' => 'Jl. Uji 1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_member_without_account_can_be_served_at_the_desk(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember(['user_id' => null, 'email' => null]);
        $book = $this->makeBook(1);

        // Anggota tanpa akun tetap bisa meminjam lewat meja.
        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/borrowings', [
                'member_id' => $member->id,
                'book_id' => $book->id,
                'auto_confirm' => true,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'active');
    }

    public function test_account_can_be_linked_to_accountless_member(): void
    {
        $memberManager = $this->makeStaff('staff', 'member_manager');
        $member = $this->makeMember(['user_id' => null, 'email' => null]);

        $this->actingAs($memberManager, 'sanctum')
            ->postJson("/api/members/{$member->id}/link-account", [
                'email' => 'tautan@example.test',
                'password' => 'Password123',
            ])
            ->assertOk();

        $member->refresh();
        $this->assertNotNull($member->user_id);
        $this->assertSame('tautan@example.test', $member->email);

        $linkedUser = User::find($member->user_id);
        $this->assertSame('member', $linkedUser->role);
        $this->assertTrue(Hash::check('Password123', $linkedUser->password));
    }

    public function test_link_account_rejects_member_that_already_has_account(): void
    {
        $memberManager = $this->makeStaff('staff', 'member_manager');
        $member = $this->makeMember();

        // Pasang akun tiruan agar user_id terisi.
        $user = User::create([
            'name' => 'Sudah Punya',
            'email' => 'sudahpunya@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
        ]);
        $member->update(['user_id' => $user->id]);

        $this->actingAs($memberManager, 'sanctum')
            ->postJson("/api/members/{$member->id}/link-account", [
                'email' => 'baru@example.test',
                'password' => 'Password123',
            ])
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------
    // Reset password (BE-26)
    // ---------------------------------------------------------------

    public function test_reset_password_writes_to_users_not_members(): void
    {
        $memberManager = $this->makeStaff('staff', 'member_manager');

        $user = User::create([
            'name' => 'Anggota Berakun',
            'email' => 'berakun@example.test',
            'password' => Hash::make('PasswordLama'),
            'role' => 'member',
            'status' => 'active',
        ]);
        $member = $this->makeMember(['user_id' => $user->id, 'email' => 'berakun@example.test']);

        $this->actingAs($memberManager, 'sanctum')
            ->postJson("/api/members/{$member->id}/reset-password", [
                'new_password' => 'PasswordBaru123',
            ])
            ->assertOk();

        // BE-26: login memverifikasi users.password, bukan members.password.
        $this->assertTrue(
            Hash::check('PasswordBaru123', $user->fresh()->password),
            'users.password harus berubah agar reset benar-benar berlaku'
        );
    }

    public function test_reset_password_rejects_member_without_account(): void
    {
        $memberManager = $this->makeStaff('staff', 'member_manager');
        $member = $this->makeMember(['user_id' => null]);

        $this->actingAs($memberManager, 'sanctum')
            ->postJson("/api/members/{$member->id}/reset-password", [
                'new_password' => 'PasswordBaru123',
            ])
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------
    // Matriks izin: tidak ada slug baru
    // ---------------------------------------------------------------

    public function test_no_new_permission_slugs_were_introduced(): void
    {
        // Hybrid Library Service menumpang izin yang sudah ada.
        // 85 = 60 katalog lama + 20 slug Book Copy Management (F4) + 3 community.* (fase 5 sosial)
        //     - 3 reviews.* (dihapus: ulasan tertulis tidak ada pada konsep Social Reading revisi).
        // +1 members.identity.view (R5: NIK lengkap hanya untuk pemegang izin).
        $this->assertSame(86, \App\Models\Permission::count());

        $existing = \App\Models\Permission::pluck('slug')->all();

        foreach ([
            'borrowings.view', 'borrowings.create', 'borrowings.approve',
            'borrowings.return', 'borrowings.return.approve',
            'members.view', 'members.create', 'members.reset_password',
        ] as $slug) {
            $this->assertContains($slug, $existing);
        }
    }

    public function test_email_unique_constraint_survives_nullable_change(): void
    {
        $memberManager = $this->makeStaff('staff', 'member_manager');

        // Banyak anggota tanpa email (NULL) harus diizinkan.
        $this->actingAs($memberManager, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Tanpa Akun A',
                'create_account' => false,
                'phone' => '0811111111',
                'address' => 'Jl. A',
                'nik' => $this->makeNik(),
            ])->assertStatus(201);

        $this->actingAs($memberManager, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Tanpa Akun B',
                'create_account' => false,
                'phone' => '0822222222',
                'address' => 'Jl. B',
                'nik' => $this->makeNik(),
            ])->assertStatus(201);

        $this->assertSame(2, Member::whereNull('email')->count());

        // Email yang terisi tetap harus unik.
        $this->actingAs($memberManager, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Berakun A',
                'email' => 'sama@example.test',
                'password' => 'Password123',
                'phone' => '0833333333',
                'address' => 'Jl. C',
                'nik' => $this->makeNik(),
            ])->assertStatus(201);

        $this->actingAs($memberManager, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Berakun B',
                'email' => 'sama@example.test',
                'password' => 'Password123',
                'phone' => '0844444444',
                'address' => 'Jl. D',
            ])->assertStatus(422);
    }

    public function test_member_cannot_reach_staff_circulation_endpoints(): void
    {
        $user = User::create([
            'name' => 'Anggota Mobile',
            'email' => 'mobile@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
        ]);
        $member = $this->makeMember(['user_id' => $user->id]);
        $book = $this->makeBook(1);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/borrowings/quote?member_id={$member->id}&book_id={$book->id}")
            ->assertStatus(403);
    }

    public function test_staff_endpoints_require_authentication(): void
    {
        $this->getJson('/api/borrowings/quote')->assertStatus(401);
        $this->getJson('/api/members/search?q=a')->assertStatus(401);
    }

    // ---------------------------------------------------------------
    // Agregat denda: dihitung server, bukan dari halaman aktif
    // ---------------------------------------------------------------

    public function test_paginated_responses_without_meta_keep_old_shape(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');

        // Pemanggil lama tidak boleh tiba-tiba menerima kunci 'meta'.
        $response = $this->actingAs($kasir, 'sanctum')->getJson('/api/borrowings')->assertOk();

        $this->assertArrayNotHasKey('meta', $response->json());
        $this->assertArrayHasKey('pagination', $response->json());
    }

    public function test_fine_stats_aggregate_across_pages(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $member = $this->makeMember();

        // 20 kasus denda => lebih dari satu halaman (per_page default 15).
        for ($i = 0; $i < 20; $i++) {
            \App\Models\FineCase::create([
                'code' => 'FINE-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                'member_id' => $member->id,
                'status' => 'unpaid',
                'origin' => 'manual',
                'subtotal_amount' => 10000,
                'paid_amount' => 0,
                'outstanding_amount' => 10000,
                'currency' => 'IDR',
            ]);
        }

        $response = $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/fines?per_page=15')
            ->assertOk();

        // Halaman hanya berisi 15 baris...
        $this->assertCount(15, $response->json('data'));

        // ...tetapi agregat harus mencakup seluruh 20 baris.
        $this->assertSame(200000, $response->json('meta.total_outstanding'));
        $this->assertSame(200000, $response->json('meta.total_issued'));
        $this->assertSame(20, $response->json('meta.unpaid_count'));
    }
}
