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

        if ($members->count() < 8) {
            return;
        }

        $notifications = [
            // Notifikasi untuk member aktif - Ahmad
            [
                'member_id' => $members[0]->id,
                'title' => 'Peminjaman Berhasil',
                'message' => 'Buku "Atomic Habits" berhasil dipinjam. Jatuh tempo pengembalian: ' . Carbon::now()->addDays(9)->format('d M Y'),
                'type' => 'borrow_success',
                'is_read' => true,
                'created_at' => Carbon::now()->subDays(5),
            ],
            [
                'member_id' => $members[0]->id,
                'title' => 'Pengembalian Berhasil',
                'message' => 'Buku "Laskar Pelangi" berhasil dikembalikan. Terima kasih!',
                'type' => 'return_success',
                'is_read' => true,
                'created_at' => Carbon::now()->subDays(18),
            ],
            [
                'member_id' => $members[0]->id,
                'title' => 'Pengingat Jatuh Tempo',
                'message' => 'Buku "Atomic Habits" akan jatuh tempo dalam 3 hari. Segera kembalikan atau ajukan perpanjangan.',
                'type' => 'due_reminder',
                'is_read' => false,
                'created_at' => Carbon::now()->subDays(1),
            ],

            // Notifikasi untuk Budi
            [
                'member_id' => $members[1]->id,
                'title' => 'Peminjaman Berhasil',
                'message' => 'Buku "Laut Bercerita" berhasil dipinjam. Selamat membaca!',
                'type' => 'borrow_success',
                'is_read' => true,
                'created_at' => Carbon::now()->subDays(10),
            ],

            // Notifikasi untuk Siti - overdue
            [
                'member_id' => $members[2]->id,
                'title' => 'Buku Terlambat!',
                'message' => 'Buku "Sapiens" sudah melewati batas waktu pengembalian. Segera kembalikan untuk menghindari denda lebih lanjut.',
                'type' => 'warning',
                'is_read' => false,
                'created_at' => Carbon::now()->subDays(3),
            ],

            // Notifikasi untuk Eko
            [
                'member_id' => $members[3]->id,
                'title' => 'Denda Keterlambatan',
                'message' => 'Anda memiliki denda keterlambatan sebesar Rp 8.000 untuk buku "Rich Dad Poor Dad". Silakan selesaikan saat pengembalian.',
                'type' => 'fine',
                'is_read' => false,
                'created_at' => Carbon::now()->subDays(2),
            ],

            // Notifikasi untuk Dewi
            [
                'member_id' => $members[4]->id,
                'title' => 'Perpanjangan Disetujui',
                'message' => 'Perpanjangan peminjaman buku "Filosofi Teras" telah disetujui selama 7 hari.',
                'type' => 'extension_approved',
                'is_read' => true,
                'created_at' => Carbon::now()->subDays(9),
            ],

            // Global notifications untuk semua member
            [
                'member_id' => $members[0]->id,
                'title' => 'Buku Baru Tersedia!',
                'message' => 'Koleksi buku baru telah ditambahkan ke perpustakaan. Kunjungi katalog untuk melihat buku-buku terbaru!',
                'type' => 'new_book',
                'is_read' => false,
                'created_at' => Carbon::now()->subDays(1),
            ],
            [
                'member_id' => $members[1]->id,
                'title' => 'Buku Baru Tersedia!',
                'message' => 'Koleksi buku baru telah ditambahkan ke perpustakaan. Kunjungi katalog untuk melihat buku-buku terbaru!',
                'type' => 'new_book',
                'is_read' => false,
                'created_at' => Carbon::now()->subDays(1),
            ],

            // Pengumuman
            [
                'member_id' => $members[0]->id,
                'title' => 'Jam Operasional Berubah',
                'message' => 'Mulai bulan depan, perpustakaan buka setiap hari Senin-Jumat pukul 08.00-20.00 dan Sabtu pukul 09.00-15.00.',
                'type' => 'announcement',
                'is_read' => false,
                'created_at' => Carbon::now()->subDays(3),
            ],
            [
                'member_id' => $members[2]->id,
                'title' => 'Jam Operasional Berubah',
                'message' => 'Mulai bulan depan, perpustakaan buka setiap hari Senin-Jumat pukul 08.00-20.00 dan Sabtu pukul 09.00-15.00.',
                'type' => 'announcement',
                'is_read' => true,
                'created_at' => Carbon::now()->subDays(3),
            ],

            // Registration notifications
            [
                'member_id' => $members[8]->id,
                'title' => 'Registrasi Diterima',
                'message' => 'Selamat! Pendaftaran Anda sebagai anggota perpustakaan sedang dalam proses verifikasi. Kami akan segera menghubungi Anda.',
                'type' => 'general',
                'is_read' => false,
                'created_at' => Carbon::now()->subDays(1),
            ],

            // Rina - waiting return
            [
                'member_id' => $members[5]->id,
                'title' => 'Pengembalian Sedang Diproses',
                'message' => 'Pengembalian buku "The Midnight Library" sedang menunggu konfirmasi dari petugas.',
                'type' => 'general',
                'is_read' => false,
                'created_at' => Carbon::now(),
            ],

            // Extension rejected for overdue
            [
                'member_id' => $members[2]->id,
                'title' => 'Perpanjangan Ditolak',
                'message' => 'Perpanjangan peminjaman buku "Sapiens" ditolak. Alasan: Buku sudah melewati batas waktu pengembalian.',
                'type' => 'extension_rejected',
                'is_read' => false,
                'created_at' => Carbon::now()->subDays(6),
            ],
        ];

        foreach ($notifications as $notification) {
            Notification::create($notification);
        }
    }
}
