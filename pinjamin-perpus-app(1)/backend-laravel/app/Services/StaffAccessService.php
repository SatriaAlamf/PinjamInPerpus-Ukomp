<?php

namespace App\Services;

use App\Models\Admin;
use App\Models\Permission;
use App\Models\Role;
use App\Models\StaffActivityLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Aturan bisnis manajemen akses staff (RBAC).
 *
 * Semua guard keamanan (admin terakhir, diri sendiri, role sistem) ada di sini
 * agar controller tetap tipis dan tidak ada endpoint yang melewatinya.
 */
class StaffAccessService
{
    /**
     * Daftar staff internal (bukan akun mobile).
     */
    public function staffQuery()
    {
        return User::query()
            ->where(function ($q) {
                $q->whereNotNull('role_id')
                    ->orWhereIn('role', ['admin', 'petugas', 'staff', 'tester']);
            })
            ->with(['rbacRole:id,slug,name,is_admin,is_system', 'adminProfile:id,user_id,nip_nik,department']);
    }

    /**
     * Buat akun staff baru dengan password sementara sekali tampil.
     *
     * @return array{staff: User, temporary_password: string}
     */
    public function createStaff(User $actor, array $data): array
    {
        $temporaryPassword = Str::password(16, symbols: true);

        $staff = DB::transaction(function () use ($actor, $data, $temporaryPassword) {
            $user = User::create([
                'name' => $data['name'],
                'email' => strtolower(trim($data['email'])),
                'password' => $temporaryPassword,
                'phone' => $data['phone'] ?? null,
                'role' => 'staff',
                'role_id' => $data['role_id'],
                'status' => 'active',
                'must_change_password' => true,
                'created_by' => $actor->id,
            ]);

            Admin::create([
                'user_id' => $user->id,
                'nip_nik' => $data['nip_nik'] ?? null,
                'department' => $data['department'] ?? null,
            ]);

            StaffActivityLog::record($actor, 'staff.created', $user, 'Akun staff dibuat.', [
                'role_id' => $user->role_id,
            ]);

            return $user;
        });

        return ['staff' => $staff->fresh(['rbacRole', 'adminProfile']), 'temporary_password' => $temporaryPassword];
    }

    /**
     * Ubah profil staff (bukan role/status).
     */
    public function updateProfile(User $actor, User $staff, array $data): User
    {
        return DB::transaction(function () use ($actor, $staff, $data) {
            $changes = array_filter([
                'name' => $data['name'] ?? null,
                'email' => isset($data['email']) ? strtolower(trim($data['email'])) : null,
                'phone' => $data['phone'] ?? null,
            ], fn ($value) => $value !== null);

            $staff->update($changes);

            $profileData = array_filter([
                'nip_nik' => $data['nip_nik'] ?? null,
                'department' => $data['department'] ?? null,
            ], fn ($value) => $value !== null);

            if ($profileData !== []) {
                Admin::updateOrCreate(['user_id' => $staff->id], $profileData);
            }

            StaffActivityLog::record($actor, 'staff.updated', $staff, 'Profil staff diperbarui.', [
                'changes' => array_keys($changes + $profileData),
            ]);

            return $staff->fresh(['rbacRole', 'adminProfile']);
        });
    }

    /**
     * Ubah role staff. Menolak penurunan admin aktif terakhir.
     */
    public function assignRole(User $actor, User $staff, int $roleId): User
    {
        $role = Role::findOrFail($roleId);

        if ($actor->id === $staff->id) {
            abort(422, 'Anda tidak dapat mengubah role akun sendiri.');
        }

        if ($staff->isSuperAdmin() && ! $role->is_admin) {
            $this->assertNotLastActiveAdmin($staff);
        }

        return DB::transaction(function () use ($actor, $staff, $role) {
            $oldRoleId = $staff->role_id;
            $staff->update(['role_id' => $role->id]);

            StaffActivityLog::record($actor, 'staff.role_assigned', $staff, 'Role staff diubah.', [
                'old_role_id' => $oldRoleId,
                'new_role_id' => $role->id,
                'new_role' => $role->slug,
            ]);

            return $staff->fresh(['rbacRole', 'adminProfile']);
        });
    }

    /**
     * Aktifkan / nonaktifkan staff. Nonaktif mencabut semua token.
     */
    public function updateStatus(User $actor, User $staff, string $status): User
    {
        if ($actor->id === $staff->id) {
            abort(422, 'Anda tidak dapat mengubah status akun sendiri.');
        }

        if ($status === 'suspended') {
            $this->assertNotLastActiveAdmin($staff);
        }

        return DB::transaction(function () use ($actor, $staff, $status) {
            $oldStatus = $staff->status;
            $staff->update(['status' => $status]);

            if ($status !== 'active') {
                $staff->tokens()->delete();
            }

            StaffActivityLog::record($actor, 'staff.status_changed', $staff, 'Status staff diubah.', [
                'old_status' => $oldStatus,
                'new_status' => $status,
            ]);

            return $staff->fresh(['rbacRole', 'adminProfile']);
        });
    }

    /**
     * Reset password staff: password sementara baru + cabut token aktif.
     *
     * @return array{staff: User, temporary_password: string}
     */
    public function resetPassword(User $actor, User $staff): array
    {
        $temporaryPassword = Str::password(16, symbols: true);

        DB::transaction(function () use ($actor, $staff, $temporaryPassword) {
            $staff->update([
                'password' => $temporaryPassword,
                'must_change_password' => true,
            ]);

            $staff->tokens()->delete();

            StaffActivityLog::record($actor, 'staff.password_reset', $staff, 'Password staff direset oleh admin.');
        });

        return ['staff' => $staff->fresh(['rbacRole', 'adminProfile']), 'temporary_password' => $temporaryPassword];
    }

    /**
     * Pastikan masih ada minimal satu admin aktif selain target.
     */
    protected function assertNotLastActiveAdmin(User $staff): void
    {
        if (! $staff->isSuperAdmin()) {
            return;
        }

        $remaining = User::query()
            ->where('status', 'active')
            ->where('id', '!=', $staff->id)
            ->whereHas('rbacRole', fn ($q) => $q->where('is_admin', true))
            ->count();

        if ($remaining === 0) {
            abort(422, 'Tidak dapat menonaktifkan atau menurunkan admin aktif terakhir.');
        }
    }

    /**
     * Slug permission non-admin-only yang boleh diberikan ke custom role.
     *
     * @return list<string>
     */
    public function assignablePermissionSlugs(): array
    {
        return Permission::where('is_admin_only', false)->pluck('slug')->all();
    }
}
