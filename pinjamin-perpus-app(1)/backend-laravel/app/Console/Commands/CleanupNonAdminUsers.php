<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CleanupNonAdminUsers extends Command
{
    protected $signature = 'users:cleanup-non-admin {--force}';

    protected $description = 'Hapus semua user yang bukan admin/staff (member & guest) beserta data terkait';

    public function handle(): int
    {
        $roles = ['admin', 'petugas', 'staff'];

        $users = User::whereNotIn('role', $roles)->get();

        if ($users->isEmpty()) {
            $this->info('Tidak ada user non-admin/staff untuk dihapus.');

            return self::SUCCESS;
        }

        $this->info("Ditemukan {$users->count()} user non-admin/staff:");
        foreach ($users as $user) {
            $this->line("  - {$user->name} ({$user->email}) - role: {$user->role}");
        }

        if (! $this->option('force') && ! $this->confirm('Yakin ingin menghapus semua user di atas dan data terkait?')) {
            $this->info('Dibatalkan.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($users) {
            $userIds = $users->pluck('id');

            // Hapus sessions terlebih dahulu (tidak ada onDelete cascade)
            DB::table('sessions')->whereIn('user_id', $userIds)->delete();

            // Hapus personal access tokens untuk user ini (polymorphic, tidak diblokir FK)
            DB::table('personal_access_tokens')
                ->where('tokenable_type', User::class)
                ->whereIn('tokenable_id', $userIds)
                ->delete();

            // Hapus user (cascade akan menangani admins, guests, members, otp_codes, membership_applications)
            $deleted = User::whereIn('id', $userIds)->delete();

            $this->info("Berhasil menghapus {$deleted} user dan data terkait.");
        });

        return self::SUCCESS;
    }
}
