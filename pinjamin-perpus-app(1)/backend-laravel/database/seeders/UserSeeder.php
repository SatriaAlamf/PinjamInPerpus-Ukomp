<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $adminUser = User::create([
            'name' => 'Administrator',
            'email' => 'admin@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567890',
            'role' => 'admin',
            'status' => 'active',
        ]);

        Admin::create([
            'user_id' => $adminUser->id,
            'nip_nik' => '199001012020011001',
            'department' => 'Perpustakaan Pusat',
        ]);

        $staffUser = User::create([
            'name' => 'Petugas Perpustakaan',
            'email' => 'staff1@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567891',
            'role' => 'petugas',
            'status' => 'active',
        ]);

        Admin::create([
            'user_id' => $staffUser->id,
            'nip_nik' => '199202022020011002',
            'department' => 'Layanan Sirkulasi',
        ]);
    }
}
