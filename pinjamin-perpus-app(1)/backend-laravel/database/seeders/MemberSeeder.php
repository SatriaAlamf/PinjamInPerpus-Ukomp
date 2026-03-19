<?php

namespace Database\Seeders;

use App\Models\Member;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class MemberSeeder extends Seeder
{
    public function run(): void
    {
        $members = [
            ['name' => 'Ahmad Rizky', 'email' => 'ahmad.rizky@mail.com', 'phone' => '081234567001', 'address' => 'Jl. Sudirman No. 1, Jakarta Pusat', 'type' => 'Mahasiswa', 'status' => 'active', 'fines' => 0],
            ['name' => 'Budi Prasetyo', 'email' => 'budi.prasetyo@mail.com', 'phone' => '081234567002', 'address' => 'Jl. Thamrin No. 2, Jakarta Pusat', 'type' => 'Dosen', 'status' => 'active', 'fines' => 0],
            ['name' => 'Siti Nurhaliza', 'email' => 'siti.nurhaliza@mail.com', 'phone' => '081234567003', 'address' => 'Jl. Gatot Subroto No. 3, Jakarta Selatan', 'type' => 'Siswa', 'status' => 'active', 'fines' => 0],
            ['name' => 'Eko Susanto', 'email' => 'eko.susanto@mail.com', 'phone' => '081234567004', 'address' => 'Jl. Kuningan No. 4, Jakarta Selatan', 'type' => 'Umum', 'status' => 'active', 'fines' => 0],
            ['name' => 'Dewi Sartika', 'email' => 'dewi.sartika@mail.com', 'phone' => '081234567005', 'address' => 'Jl. Rasuna Said No. 5, Jakarta Selatan', 'type' => 'Mahasiswa', 'status' => 'active', 'fines' => 5000],
            ['name' => 'Rina Wulandari', 'email' => 'rina.wulandari@mail.com', 'phone' => '081234567006', 'address' => 'Jl. Casablanca No. 6, Jakarta Selatan', 'type' => 'Mahasiswa', 'status' => 'active', 'fines' => 0],
            ['name' => 'Dimas Anggara', 'email' => 'dimas.anggara@mail.com', 'phone' => '081234567007', 'address' => 'Jl. Senayan No. 7, Jakarta Selatan', 'type' => 'Siswa', 'status' => 'active', 'fines' => 0],
            ['name' => 'Andi Pratama', 'email' => 'andi.pratama@mail.com', 'phone' => '081234567008', 'address' => 'Jl. Mega Kuningan No. 8, Jakarta Selatan', 'type' => 'Mahasiswa', 'status' => 'blocked', 'fines' => 50000],
            ['name' => 'Fajar Nugroho', 'email' => 'fajar.nugroho@mail.com', 'phone' => '081234567009', 'address' => 'Jl. Kemang No. 9, Jakarta Selatan', 'type' => 'Mahasiswa', 'status' => 'pending', 'fines' => 0],
            ['name' => 'Gita Savitri', 'email' => 'gita.savitri@mail.com', 'phone' => '081234567010', 'address' => 'Jl. Cipete No. 10, Jakarta Selatan', 'type' => 'Siswa', 'status' => 'pending', 'fines' => 0],
            ['name' => 'Hana Permata', 'email' => 'hana.permata@mail.com', 'phone' => '081234567011', 'address' => 'Jl. Pondok Indah No. 11, Jakarta Selatan', 'type' => 'Mahasiswa', 'status' => 'pending', 'fines' => 0],
            ['name' => 'Irfan Hakim', 'email' => 'irfan.hakim@mail.com', 'phone' => '081234567012', 'address' => 'Jl. Tebet No. 12, Jakarta Selatan', 'type' => 'Umum', 'status' => 'pending', 'fines' => 0],
        ];

        $counter = 1;
        foreach ($members as $member) {
            $isPending = $member['status'] === 'pending';
            Member::create([
                'member_id' => $isPending ? null : 'M' . str_pad($counter, 3, '0', STR_PAD_LEFT),
                'name' => $member['name'],
                'email' => $member['email'],
                'password' => Hash::make('password123'),
                'phone' => $member['phone'],
                'address' => $member['address'],
                'type' => $member['type'],
                'status' => $member['status'],
                'fines' => $member['fines'],
            ]);
            if (!$isPending) {
                $counter++;
            }
        }
    }
}
