<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class RbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    protected function makeStaff(string $legacyRole, string $rbacSlug, string $status = 'active', ?string $email = null): User
    {
        $user = User::create([
            'name' => 'Staff '.$rbacSlug,
            'email' => $email ?? ($rbacSlug.'@perpus.test'),
            'password' => Hash::make('Password123'),
            'role' => $legacyRole,
            'role_id' => Role::where('slug', $rbacSlug)->value('id'),
            'status' => $status,
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    public function test_seeded_catalog_matches_design(): void
    {
        $this->assertSame(5, Role::count());
        $this->assertSame(86, Permission::count());
        $this->assertSame(22, Permission::where('is_admin_only', true)->count());
        $this->assertSame(86, Role::where('slug', 'admin')->first()->permissions()->count());
        $this->assertSame(30, Role::where('slug', 'kasir')->first()->permissions()->count());
        $this->assertSame(29, Role::where('slug', 'book_manager')->first()->permissions()->count());
        $this->assertSame(19, Role::where('slug', 'member_manager')->first()->permissions()->count());
        $this->assertSame(4, Role::where('slug', 'moderator')->first()->permissions()->count());
    }

    public function test_staff_access_returns_role_and_permissions(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');

        $response = $this->actingAs($kasir, 'sanctum')->getJson('/api/staff/access');

        $response->assertOk()
            ->assertJsonPath('data.role.slug', 'kasir')
            ->assertJsonPath('data.is_super_admin', false)
            ->assertJsonStructure(['data' => ['role', 'permissions']]);

        $this->assertContains('borrowings.view', $response->json('data.permissions'));
        $this->assertNotContains('books.delete', $response->json('data.permissions'));
    }

    public function test_kasir_cannot_access_admin_only_endpoints(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');

        $this->actingAs($kasir, 'sanctum')->getJson('/api/reports/borrowings')->assertStatus(403);
        $this->actingAs($kasir, 'sanctum')->getJson('/api/staff')->assertStatus(403);
        $this->actingAs($kasir, 'sanctum')->getJson('/api/settings')->assertStatus(403);
        $this->actingAs($kasir, 'sanctum')->getJson('/api/roles')->assertStatus(403);
    }

    public function test_kasir_can_access_operational_endpoints(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');

        $this->actingAs($kasir, 'sanctum')->getJson('/api/dashboard')->assertOk();
        $this->actingAs($kasir, 'sanctum')->getJson('/api/borrowings')->assertOk();
        $this->actingAs($kasir, 'sanctum')->getJson('/api/fines')->assertOk();
    }

    public function test_book_manager_pages_do_not_hit_forbidden(): void
    {
        $manager = $this->makeStaff('staff', 'book_manager');

        // Endpoint yang dipanggil halaman Buku/Kategori/Dashboard/Media.
        $this->actingAs($manager, 'sanctum')->getJson('/api/books')->assertOk();
        $this->actingAs($manager, 'sanctum')->getJson('/api/categories')->assertOk();
        $this->actingAs($manager, 'sanctum')->getJson('/api/dashboard')->assertOk();
        $this->actingAs($manager, 'sanctum')->getJson('/api/dashboard/borrowing-chart?days=7')->assertOk();
        $this->actingAs($manager, 'sanctum')->getJson('/api/dashboard/category-distribution')->assertOk();
        $this->actingAs($manager, 'sanctum')->getJson('/api/media/assets')->assertOk();
        $this->actingAs($manager, 'sanctum')->getJson('/api/media/folders')->assertOk();
        $this->actingAs($manager, 'sanctum')->getJson('/api/staff/access')->assertOk();
        $this->actingAs($manager, 'sanctum')->getJson('/api/staff/profile')->assertOk();

        // Endpoint lintas-modul yang dulu memicu 403 dari layout/dashboard.
        $this->actingAs($manager, 'sanctum')->getJson('/api/notifications/stats')->assertStatus(403);
        $this->actingAs($manager, 'sanctum')->getJson('/api/borrowings')->assertStatus(403);
        $this->actingAs($manager, 'sanctum')->getJson('/api/extensions/pending')->assertStatus(403);
    }

    public function test_moderator_and_member_manager_can_open_their_pages(): void
    {
        $moderator = $this->makeStaff('staff', 'moderator');
        $this->actingAs($moderator, 'sanctum')->getJson('/api/dashboard')->assertOk();
        $this->actingAs($moderator, 'sanctum')->getJson('/api/community/overview')->assertOk();
        $this->actingAs($moderator, 'sanctum')->getJson('/api/community/reports')->assertOk();
        $this->actingAs($moderator, 'sanctum')->getJson('/api/borrowings')->assertStatus(403);

        $memberManager = $this->makeStaff('staff', 'member_manager');
        $this->actingAs($memberManager, 'sanctum')->getJson('/api/dashboard')->assertOk();
        $this->actingAs($memberManager, 'sanctum')->getJson('/api/members')->assertOk();
        $this->actingAs($memberManager, 'sanctum')->getJson('/api/users')->assertOk();
        $this->actingAs($memberManager, 'sanctum')->getJson('/api/confirmations/counts')->assertOk();
        $this->actingAs($memberManager, 'sanctum')->getJson('/api/extensions/pending')->assertOk();
    }

    public function test_book_manager_cannot_delete_books(): void
    {
        $manager = $this->makeStaff('staff', 'book_manager');

        $category = \App\Models\Category::create(['name' => 'Umum', 'description' => null]);
        $book = \App\Models\Book::create([
            'title' => 'Buku Uji',
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => '9780000000001',
            'category_id' => $category->id,
            'stock' => 1,
        ]);

        // Hapus buku = admin-only.
        $this->actingAs($manager, 'sanctum')->deleteJson("/api/books/{$book->id}")->assertStatus(403);
    }

    public function test_moderator_cannot_view_books(): void
    {
        $moderator = $this->makeStaff('staff', 'moderator');

        $this->actingAs($moderator, 'sanctum')->getJson('/api/community/overview')->assertOk();
        $this->actingAs($moderator, 'sanctum')->postJson('/api/books', [])->assertStatus(403);
    }

    public function test_super_admin_bypasses_permission_checks(): void
    {
        $admin = $this->makeStaff('admin', 'admin');

        $this->actingAs($admin, 'sanctum')->getJson('/api/settings')->assertOk();
        $this->actingAs($admin, 'sanctum')->getJson('/api/staff')->assertOk();
    }

    public function test_suspended_staff_is_rejected(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir', 'suspended');

        $this->actingAs($kasir, 'sanctum')->getJson('/api/dashboard')->assertStatus(403);
    }

    public function test_staff_without_rbac_role_is_rejected(): void
    {
        $user = User::create([
            'name' => 'No Role',
            'email' => 'norole@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'petugas',
            'status' => 'active',
        ]);

        $this->actingAs($user, 'sanctum')->getJson('/api/dashboard')->assertStatus(403);
    }

    public function test_member_cannot_access_staff_endpoints(): void
    {
        $member = User::create([
            'name' => 'Member',
            'email' => 'member@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($member, 'sanctum')->getJson('/api/dashboard')->assertStatus(403);
    }

    public function test_must_change_password_blocks_operational_modules(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $kasir->update(['must_change_password' => true]);

        $this->actingAs($kasir, 'sanctum')->getJson('/api/dashboard')
            ->assertStatus(403)
            ->assertJsonPath('code', 'must_change_password');
    }

    public function test_staff_can_change_own_password(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');
        $kasir->update(['must_change_password' => true]);

        $this->actingAs($kasir, 'sanctum')->postJson('/api/staff/change-password', [
            'current_password' => 'Password123',
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ])->assertOk();

        $this->assertFalse($kasir->fresh()->must_change_password);
        $this->assertTrue(Hash::check('NewPassword123', $kasir->fresh()->password));
    }

    public function test_staff_login_rejects_non_staff_account(): void
    {
        $member = User::create([
            'name' => 'Member',
            'email' => 'memberlogin@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/staff/login', [
            'email' => $member->email,
            'password' => 'Password123',
        ])->assertStatus(403);
    }

    public function test_staff_login_accepts_staff_account_and_records_last_login(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');

        $response = $this->postJson('/api/staff/login', [
            'email' => $kasir->email,
            'password' => 'Password123',
        ]);

        $response->assertOk()->assertJsonPath('data.access.role', 'kasir');
        $this->assertNotNull($kasir->fresh()->last_login_at);
    }

    public function test_tester_is_not_a_staff_bypass(): void
    {
        $tester = User::create([
            'name' => 'Tester',
            'email' => 'tester@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'tester',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($tester, 'sanctum')->getJson('/api/dashboard')->assertStatus(403);
    }

    public function test_register_cannot_take_over_staff_account(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $originalHash = $admin->password;

        $this->postJson('/api/auth/register', [
            'name' => 'Attacker',
            'email' => $admin->email,
            'password' => 'Attacker123',
            'password_confirmation' => 'Attacker123',
        ])->assertStatus(422);

        $this->assertSame($originalHash, $admin->fresh()->password);
    }

    public function test_membership_apply_rejects_staff_account(): void
    {
        $kasir = $this->makeStaff('petugas', 'kasir');

        $this->actingAs($kasir, 'sanctum')->postJson('/api/membership/apply', [])
            ->assertStatus(403);
    }

    public function test_admin_can_create_staff_with_temporary_password(): void
    {
        $admin = $this->makeStaff('admin', 'admin');

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/staff', [
            'name' => 'Rina',
            'email' => 'rina@perpus.test',
            'role_id' => Role::where('slug', 'kasir')->value('id'),
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.staff.must_change_password', true);

        $temporaryPassword = $response->json('data.temporary_password');
        $this->assertNotEmpty($temporaryPassword);
        $this->assertStringNotContainsString($temporaryPassword, json_encode(
            $this->actingAs($admin, 'sanctum')->getJson('/api/staff')->json()
        ));
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $admin = $this->makeStaff('admin', 'admin');

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/staff/{$admin->id}/status", ['status' => 'suspended'])
            ->assertStatus(422);
    }

    public function test_last_active_admin_cannot_be_demoted(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $other = $this->makeStaff('petugas', 'kasir');

        $this->actingAs($other, 'sanctum')
            ->patchJson("/api/staff/{$admin->id}/role", [
                'role_id' => Role::where('slug', 'kasir')->value('id'),
            ])->assertStatus(403); // kasir tidak punya staff.role.assign

        // Aktor admin kedua menurunkan admin pertama: masih ada admin aktif lain.
        $secondAdmin = $this->makeStaff('admin', 'admin', 'active', 'admin2@perpus.test');

        $this->actingAs($secondAdmin, 'sanctum')
            ->patchJson("/api/staff/{$admin->id}/role", [
                'role_id' => Role::where('slug', 'kasir')->value('id'),
            ])->assertOk();

        // $secondAdmin kini admin aktif terakhir.
        $this->actingAs($secondAdmin, 'sanctum')
            ->patchJson("/api/staff/{$secondAdmin->id}/status", ['status' => 'suspended'])
            ->assertStatus(422);
    }

    public function test_custom_role_cannot_receive_admin_only_permission(): void
    {
        $admin = $this->makeStaff('admin', 'admin');

        $this->actingAs($admin, 'sanctum')->postJson('/api/roles', [
            'slug' => 'custom_role',
            'name' => 'Custom Role',
            'permissions' => ['books.delete'],
        ])->assertStatus(422);
    }

    public function test_custom_role_can_be_created_with_non_admin_permissions(): void
    {
        $admin = $this->makeStaff('admin', 'admin');

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/roles', [
            'slug' => 'custom_role',
            'name' => 'Custom Role',
            'permissions' => ['books.view', 'community.view'],
        ]);

        $response->assertStatus(201)->assertJsonPath('data.slug', 'custom_role');
        $this->assertFalse($response->json('data.is_system'));
    }

    public function test_system_role_cannot_be_deleted(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $kasirRole = Role::where('slug', 'kasir')->first();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/roles/{$kasirRole->id}")
            ->assertStatus(422);
    }

    public function test_role_in_use_cannot_be_deleted(): void
    {
        $admin = $this->makeStaff('admin', 'admin');

        $role = Role::create([
            'slug' => 'temp_role',
            'name' => 'Temp',
            'is_system' => false,
            'is_admin' => false,
        ]);

        $this->makeStaff('staff', 'kasir')->update(['role_id' => $role->id]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/roles/{$role->id}")
            ->assertStatus(422);
    }
}
