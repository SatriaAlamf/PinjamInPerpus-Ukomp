<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\StaffPerRoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffPerRoleSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_creates_one_staff_per_role_and_is_idempotent(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $this->seed(StaffPerRoleSeeder::class);

        $roleCount = Role::count();
        $this->assertSame($roleCount, User::whereNotNull('role_id')->count());

        foreach (Role::all() as $role) {
            $staff = User::where('role_id', $role->id)->first();

            $this->assertNotNull($staff, "Role {$role->slug} tidak punya staff.");
            $this->assertSame('active', $staff->status);
            $this->assertFalse($staff->must_change_password);
            $this->assertTrue($staff->isAdmin());
            $this->assertTrue($staff->hasRbacRole());
            $this->assertNotNull($staff->adminProfile, 'Profil admin belum dibuat.');
            $this->assertTrue(
                \Illuminate\Support\Facades\Hash::check(StaffPerRoleSeeder::PASSWORD, $staff->password)
            );
        }

        $before = User::count();
        $this->seed(StaffPerRoleSeeder::class);
        $this->assertSame($before, User::count(), 'Seeder tidak idempoten: akun ganda.');
    }

    public function test_seeder_skips_role_that_already_has_staff(): void
    {
        $this->seed(RolePermissionSeeder::class);

        $existing = User::create([
            'name' => 'Kasir Lama',
            'email' => 'kasir-lama@perpus.test',
            'password' => 'Password123',
            'role' => 'petugas',
            'role_id' => Role::where('slug', 'kasir')->value('id'),
            'status' => 'active',
        ]);

        $this->seed(StaffPerRoleSeeder::class);

        $this->assertSame(1, User::where('role_id', $existing->role_id)->count());
        $this->assertSame($existing->id, User::where('role_id', $existing->role_id)->value('id'));
    }
}
