<?php

namespace App\Console\Commands;

use Database\Seeders\Dummy\DummyDataSeeder;
use Illuminate\Console\Command;

class SeedDummyData extends Command
{
    protected $signature = 'dummy:seed';

    protected $description = 'Buat ulang ekosistem data dummy (guest, member, sosial, pinjaman, laporan)';

    public function handle(): int
    {
        if (app()->environment('production')) {
            $this->error('Data dummy tidak boleh dijalankan di environment production.');

            return self::FAILURE;
        }

        $this->warn('Data dummy lama akan dihapus, lalu dibuat ulang.');

        $this->call('db:seed', [
            '--class' => DummyDataSeeder::class,
            '--force' => true,
        ]);

        $this->newLine();
        $this->call('dummy:verify');

        return self::SUCCESS;
    }
}
