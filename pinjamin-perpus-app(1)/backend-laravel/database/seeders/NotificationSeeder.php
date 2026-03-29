<?php

namespace Database\Seeders;

use App\Models\Notification;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class NotificationSeeder extends Seeder
{
    public function run(): void
    {
        $members = Member::all();

        if ($members->isEmpty()) {
            return;
        }

        Notification::create([
            'member_id' => $members[0]->id,
            'title' => 'Selamat Datang',
            'message' => 'Akun Anda berhasil dibuat. Selamat menggunakan aplikasi perpustakaan.',
            'type' => 'general',
            'is_read' => false,
            'created_at' => Carbon::now()->subHours(2),
        ]);

        Notification::create([
            'member_id' => $members[0]->id,
            'title' => 'Pengingat Peminjaman',
            'message' => 'Segera cek halaman riwayat untuk melihat status peminjaman Anda.',
            'type' => 'due_reminder',
            'is_read' => false,
            'created_at' => Carbon::now()->subHour(),
        ]);
    }
}
