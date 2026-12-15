<?php

namespace Database\Seeders;

use App\Models\Guest;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MemberSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Member Aktif
        $userMember1 = User::create([
            'name' => 'Member Aktif',
            'email' => 'member1@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567001',
            'role' => 'member',
            'status' => 'active',
        ]);

        Member::create([
            'user_id' => $userMember1->id,
            'member_id' => 'M001',
            'name' => 'Member Aktif',
            'email' => 'member1@perpus.com',
            'password' => $userMember1->password,
            'phone' => '081234567001',
            'address' => 'Jl. Perpustakaan No. 1',
            'type' => 'Mahasiswa',
            'status' => 'active',
            'account_type' => 'member',
            'fines' => 0,
        ]);

        // 2. Guest User
        $userGuest = User::create([
            'name' => 'User Guest',
            'email' => 'guest1@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => null,
            'role' => 'guest',
            'status' => 'active',
        ]);

        Guest::create([
            'user_id' => $userGuest->id,
            'registered_at' => now(),
        ]);

        Member::create([
            'user_id' => $userGuest->id,
            'member_id' => null,
            'name' => 'User Guest',
            'email' => 'guest1@perpus.com',
            'password' => $userGuest->password,
            'phone' => null,
            'address' => null,
            'type' => null,
            'status' => 'pending',
            'account_type' => 'guest',
            'fines' => 0,
        ]);

        // 3. Member Diblokir
        $userBlocked = User::create([
            'name' => 'Member Diblokir',
            'email' => 'blocked1@perpus.com',
            'password' => Hash::make('password123'),
            'phone' => '081234567002',
            'role' => 'member',
            'status' => 'blocked',
        ]);

        Member::create([
            'user_id' => $userBlocked->id,
            'member_id' => 'M002',
            'name' => 'Member Diblokir',
            'email' => 'blocked1@perpus.com',
            'password' => $userBlocked->password,
            'phone' => '081234567002',
            'address' => 'Jl. Perpustakaan No. 2',
            'type' => 'Umum',
            'status' => 'blocked',
            'account_type' => 'member',
            'fines' => 10000,
        ]);
    }
}
