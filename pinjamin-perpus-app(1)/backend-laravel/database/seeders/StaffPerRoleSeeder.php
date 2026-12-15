<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Pastikan setiap role sistem punya minimal satu akun staff.
 *
 * Idempoten: role yang sudah punya staff dilewati, akun lama tidak diubah.
 * Password seragam `password123` (lingkungan dev/demo), jadi
 * `must_change_password = false` supaya bisa langsung dipakai.
 *
 * Jalankan: php artisan db:seed --class=StaffPerRoleSeeder
 */
class StaffPerRoleSeeder extends Seeder
{
    public const PASSWORD = 'password123';

    /**
     * Penanda domain legacy (`users.role`) per slug role.
     *
     * @var array<string, string>
     */
    protected const LEGACY_ROLE = [
        'admin' => 'admin',
        'kasir' => 'petugas',
    ];

    public function run(): void
    {
        foreach (Role::orderBy('id')->get() as $role) {
            if (User::where('role_id', $role->id)->exists()) {
                $this->command?->info("Lewati {$role->slug}: sudah ada staff.");
                continue;
            }

            $email = $this->availableEmail($role->slug);

            if ($email === null) {
                $this->command?->warn("Lewati {$role->slug}: email sudah dipakai akun lain.");
                continue;
            }

            $user = User::create([
                'name' => $role->name,
                'email' => $email,
                'password' => self::PASSWORD,
                'role' => self::LEGACY_ROLE[$role->slug] ?? 'staff',
                'role_id' => $role->id,
                'status' => 'active',
                'email_verified_at' => now(),
                'must_change_password' => false,
            ]);

            Admin::create(['user_id' => $user->id]);

            $this->command?->info("Dibuat {$role->slug}: {$email} / " . self::PASSWORD);
        }
    }

    /**
     * Email `<slug>@perpus.com`, dengan fallback `<slug>.staff@perpus.com`.
     */
    protected function availableEmail(string $slug): ?string
    {
        foreach (["{$slug}@perpus.com", "{$slug}.staff@perpus.com"] as $candidate) {
            if (!User::where('email', $candidate)->exists()) {
                return $candidate;
            }
        }

        return null;
    }
}
