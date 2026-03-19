<?php

namespace Database\Seeders;

use App\Models\ExtensionRequest;
use App\Models\Borrowing;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class ExtensionRequestSeeder extends Seeder
{
    public function run(): void
    {
        $activeBorrowings = Borrowing::whereIn('status', ['active', 'overdue'])->get();
        $returnedBorrowings = Borrowing::where('status', 'returned')->get();
        $staff = User::where('role', 'staff')->first() ?? User::first();

        if ($activeBorrowings->count() < 2) {
            return;
        }

        // 1. Approved extension - pada borrowing aktif pertama (Ahmad - Atomic Habits)
        ExtensionRequest::create([
            'borrowing_id' => $activeBorrowings[0]->id,
            'member_id' => $activeBorrowings[0]->member_id,
            'request_date' => Carbon::now()->subDays(2),
            'current_due_date' => $activeBorrowings[0]->due_date,
            'requested_due_date' => Carbon::parse($activeBorrowings[0]->due_date)->addDays(7),
            'new_due_date' => Carbon::parse($activeBorrowings[0]->due_date)->addDays(7),
            'extension_days' => 7,
            'requested_days' => 7,
            'reason' => 'Belum selesai membaca, butuh waktu tambahan.',
            'status' => 'approved',
            'processed_by' => $staff->id,
            'processed_date' => Carbon::now()->subDays(1),
        ]);

        // 2. Pending extension - pada borrowing aktif kedua (Budi - Laut Bercerita)
        ExtensionRequest::create([
            'borrowing_id' => $activeBorrowings[1]->id,
            'member_id' => $activeBorrowings[1]->member_id,
            'request_date' => Carbon::now(),
            'current_due_date' => $activeBorrowings[1]->due_date,
            'requested_due_date' => Carbon::parse($activeBorrowings[1]->due_date)->addDays(7),
            'requested_days' => 7,
            'reason' => 'Masih diperlukan untuk referensi tugas akhir.',
            'status' => 'pending',
        ]);

        // 3. Rejected extension - pada borrowing overdue (Siti - Sapiens)
        if ($activeBorrowings->count() >= 4) {
            ExtensionRequest::create([
                'borrowing_id' => $activeBorrowings[3]->id,
                'member_id' => $activeBorrowings[3]->member_id,
                'request_date' => Carbon::now()->subDays(7),
                'current_due_date' => $activeBorrowings[3]->due_date,
                'requested_due_date' => Carbon::parse($activeBorrowings[3]->due_date)->addDays(7),
                'requested_days' => 7,
                'reason' => 'Ingin memperpanjang waktu peminjaman.',
                'status' => 'rejected',
                'processed_by' => $staff->id,
                'processed_date' => Carbon::now()->subDays(6),
                'rejection_reason' => 'Buku sudah melewati batas waktu pengembalian. Silakan kembalikan buku terlebih dahulu.',
            ]);
        }

        // 4. Approved extension on a returned borrowing (historical data)
        if ($returnedBorrowings->count() >= 1) {
            ExtensionRequest::create([
                'borrowing_id' => $returnedBorrowings[0]->id,
                'member_id' => $returnedBorrowings[0]->member_id,
                'request_date' => Carbon::now()->subDays(25),
                'current_due_date' => $returnedBorrowings[0]->due_date,
                'requested_due_date' => Carbon::parse($returnedBorrowings[0]->due_date)->addDays(7),
                'new_due_date' => Carbon::parse($returnedBorrowings[0]->due_date)->addDays(7),
                'extension_days' => 7,
                'requested_days' => 7,
                'reason' => 'Butuh waktu lebih untuk menyelesaikan buku.',
                'status' => 'approved',
                'processed_by' => $staff->id,
                'processed_date' => Carbon::now()->subDays(24),
            ]);
        }

        // 5. Pending extension - Rina memperpanjang Design of Everyday Things (active borrowing index 2)
        if ($activeBorrowings->count() >= 3) {
            ExtensionRequest::create([
                'borrowing_id' => $activeBorrowings[2]->id,
                'member_id' => $activeBorrowings[2]->member_id,
                'request_date' => Carbon::now()->subDays(1),
                'current_due_date' => $activeBorrowings[2]->due_date,
                'requested_due_date' => Carbon::parse($activeBorrowings[2]->due_date)->addDays(7),
                'requested_days' => 7,
                'reason' => 'Buku masih diperlukan untuk tugas kuliah desain produk.',
                'status' => 'pending',
            ]);
        }

        // 6. Pending extension - Siti memperpanjang overdue Sapiens (overdue borrowing index 3)
        if ($activeBorrowings->count() >= 5) {
            ExtensionRequest::create([
                'borrowing_id' => $activeBorrowings[4]->id,
                'member_id' => $activeBorrowings[4]->member_id,
                'request_date' => Carbon::now(),
                'current_due_date' => $activeBorrowings[4]->due_date,
                'requested_due_date' => Carbon::parse($activeBorrowings[4]->due_date)->addDays(7),
                'requested_days' => 7,
                'reason' => 'Mohon diperpanjang, saya sedang sakit jadi belum bisa mengembalikan.',
                'status' => 'pending',
            ]);
        }
    }
}
