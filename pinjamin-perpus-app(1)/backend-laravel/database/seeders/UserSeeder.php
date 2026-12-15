<?php

namespace Database\Seeders;

use App\Models\Admin;
use App\Models\Member;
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

        // Tester accounts - bisa mengakses semua fitur (admin, staff, dan member) untuk testing bebas
        $tester1 = User::create([
            'name' => 'Tester Admin',
            'email' => 'tester.admin@perpus.com',
            'password' => Hash::make('tester123'),
            'phone' => '081234567901',
            'role' => 'tester',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        Member::create([
            'user_id' => $tester1->id,
            'member_id' => 'T001',
            'name' => 'Tester Admin',
            'email' => 'tester.admin@perpus.com',
            'phone' => '081234567901',
            'type' => 'Umum',
            'account_type' => 'member',
            'status' => 'active',
            'is_blocked_by_fine' => false,
            'fines' => 0,
        ]);

        $tester2 = User::create([
            'name' => 'Tester Staff',
            'email' => 'tester.staff@perpus.com',
            'password' => Hash::make('tester123'),
            'phone' => '081234567902',
            'role' => 'tester',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        Member::create([
            'user_id' => $tester2->id,
            'member_id' => 'T002',
            'name' => 'Tester Staff',
            'email' => 'tester.staff@perpus.com',
            'phone' => '081234567902',
            'type' => 'Umum',
            'account_type' => 'member',
            'status' => 'active',
            'is_blocked_by_fine' => false,
            'fines' => 0,
        ]);

        $tester3 = User::create([
            'name' => 'Tester Member',
            'email' => 'tester.member@perpus.com',
            'password' => Hash::make('tester123'),
            'phone' => '081234567903',
            'role' => 'tester',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        Member::create([
            'user_id' => $tester3->id,
            'member_id' => 'T003',
            'name' => 'Tester Member',
            'email' => 'tester.member@perpus.com',
            'phone' => '081234567903',
            'type' => 'Mahasiswa',
            'account_type' => 'member',
            'status' => 'active',
            'is_blocked_by_fine' => false,
            'fines' => 0,
        ]);
    }
}
