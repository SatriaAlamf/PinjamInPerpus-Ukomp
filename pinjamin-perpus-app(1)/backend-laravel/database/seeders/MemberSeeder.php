<?php

namespace Database\Seeders;

use App\Models\Member;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MemberSeeder extends Seeder
{
    public function run(): void
    {
        Member::create([
            'member_id' => 'M001',
            'name' => 'Member Aktif',
            'email' => 'member1@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567001',
            'address' => 'Jl. Perpustakaan No. 1',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'account_type' => 'member',
            'fines' => 0,
        ]);

        Member::create([
            'member_id' => null,
            'name' => 'User Guest',
            'email' => 'guest1@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => null,
            'address' => null,
            'type' => null,
            'status' => 'pending',
            'account_type' => 'guest',
            'fines' => 0,
        ]);

        Member::create([
            'member_id' => 'M002',
            'name' => 'Member Diblokir',
            'email' => 'blocked1@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567002',
            'address' => 'Jl. Perpustakaan No. 2',
            'type' => 'Umum',
            'status' => 'blocked',
            'account_type' => 'member',
            'fines' => 10000,
        ]);
    }
}
