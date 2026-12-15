<?php

namespace App\Console\Commands;

use App\Models\User;
use Database\Seeders\Dummy\DummyDataSeeder;
use Database\Seeders\Dummy\DummyPersonas;
use Illuminate\Console\Command;

class PurgeDummyData extends Command
{
    protected $signature = 'dummy:purge {--force : Lewati konfirmasi}';

    protected $description = 'Hapus hanya akun dummy (@dummy.example.com) beserta seluruh data turunannya';

    public function handle(): int
    {
        $count = User::query()
            ->where('email', 'like', '%@'.DummyPersonas::EMAIL_DOMAIN)
            ->count();

        if ($count === 0) {
            $this->info('Tidak ada data dummy untuk dihapus.');

            return self::SUCCESS;
        }

        $this->line("Ditemukan {$count} akun dummy (@".DummyPersonas::EMAIL_DOMAIN.').');

        if (! $this->option('force') && ! $this->confirm('Hapus seluruh data dummy? Data pengguna asli tidak akan tersentuh.')) {
            $this->info('Dibatalkan.');

            return self::FAILURE;
        }

        $result = DummyDataSeeder::purge();

        $this->info("Selesai: {$result['users']} akun dummy dan {$result['cases']} kasus moderasi dihapus.");

        return self::SUCCESS;
    }
}
