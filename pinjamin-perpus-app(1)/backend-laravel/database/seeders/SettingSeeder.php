<?php

namespace Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            // Durasi peminjaman
            ['key' => 'borrow_duration_siswa', 'value' => '7'],
            ['key' => 'borrow_duration_mahasiswa', 'value' => '14'],
            ['key' => 'borrow_duration_dosen', 'value' => '30'],
            ['key' => 'borrow_duration_umum', 'value' => '7'],

            // Maks buku
            ['key' => 'max_books_siswa', 'value' => '2'],
            ['key' => 'max_books_mahasiswa', 'value' => '3'],
            ['key' => 'max_books_dosen', 'value' => '5'],
            ['key' => 'max_books_umum', 'value' => '2'],

            // Denda
            ['key' => 'fine_per_day', 'value' => '1000'],
            ['key' => 'fine_damaged', 'value' => '50000'],
            ['key' => 'fine_lost', 'value' => '100000'],
            ['key' => 'max_fine_per_book', 'value' => '50000'],
            ['key' => 'fine_grace_days', 'value' => '0'],
            ['key' => 'fine_damage_mode', 'value' => 'fixed'],
            ['key' => 'fine_damage_percentage', 'value' => '50'],
            ['key' => 'fine_lost_mode', 'value' => 'replacement_cost'],

            // Perpanjangan
            ['key' => 'max_extensions', 'value' => '2'],
            ['key' => 'extension_duration', 'value' => '7'],

            // Info perpustakaan
            ['key' => 'library_name', 'value' => 'Perpustakaan PinjamIn'],
            ['key' => 'library_address', 'value' => 'Jl. Pendidikan No. 123, Jakarta Selatan'],
            ['key' => 'library_phone', 'value' => '021-12345678'],
            ['key' => 'library_email', 'value' => 'info@pinjaminperpus.id'],
            ['key' => 'library_open_hours', 'value' => 'Senin-Jumat: 08:00-20:00, Sabtu: 09:00-15:00'],
        ];

        foreach ($settings as $setting) {
            Setting::create($setting);
        }
    }
}
