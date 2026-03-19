<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'name' => 'Administrator',
            'email' => 'admin@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567890',
            'role' => 'admin',
        ]);

        User::create([
            'name' => 'Budi Santoso',
            'email' => 'staff1@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567891',
            'role' => 'staff',
        ]);

        User::create([
            'name' => 'Siti Rahayu',
            'email' => 'staff2@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567892',
            'role' => 'staff',
        ]);
    }
}
