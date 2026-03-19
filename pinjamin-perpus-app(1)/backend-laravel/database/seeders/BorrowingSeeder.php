<?php

namespace Database\Seeders;

use App\Models\Borrowing;
use App\Models\Member;
use App\Models\Book;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class BorrowingSeeder extends Seeder
{
    public function run(): void
    {
        $members = Member::where('status', 'active')->get();
        $books = Book::all();
        $staff = User::where('role', 'staff')->first() ?? User::first();

        if ($members->count() < 5 || $books->count() < 10) {
            return;
        }

        // 1. Active borrowing - Ahmad Rizky meminjam Atomic Habits (book index 1)
        Borrowing::create([
            'member_id' => $members[0]->id,
            'book_id' => $books[1]->id,
            'borrow_date' => Carbon::now()->subDays(5),
            'due_date' => Carbon::now()->addDays(9),
            'status' => 'active',
            'processed_by' => $staff->id,
            'notes' => 'Peminjaman buku Atomic Habits',
        ]);

        // 2. Active borrowing - Budi Prasetyo meminjam Laut Bercerita (book index 2)
        Borrowing::create([
            'member_id' => $members[1]->id,
            'book_id' => $books[2]->id,
            'borrow_date' => Carbon::now()->subDays(10),
            'due_date' => Carbon::now()->addDays(20),
            'status' => 'active',
            'processed_by' => $staff->id,
        ]);

        // 3. Active borrowing - Rina meminjam Design of Everyday Things (book index 8)
        Borrowing::create([
            'member_id' => $members[5]->id,
            'book_id' => $books[8]->id,
            'borrow_date' => Carbon::now()->subDays(3),
            'due_date' => Carbon::now()->addDays(11),
            'status' => 'active',
            'processed_by' => $staff->id,
        ]);

        // 4. Overdue borrowing - Siti meminjam Sapiens (book index 3) - terlambat 5 hari
        Borrowing::create([
            'member_id' => $members[2]->id,
            'book_id' => $books[3]->id,
            'borrow_date' => Carbon::now()->subDays(12),
            'due_date' => Carbon::now()->subDays(5),
            'status' => 'overdue',
            'processed_by' => $staff->id,
        ]);

        // 5. Overdue borrowing - Eko meminjam Rich Dad Poor Dad (book index 11)
        Borrowing::create([
            'member_id' => $members[3]->id,
            'book_id' => $books[11]->id,
            'borrow_date' => Carbon::now()->subDays(15),
            'due_date' => Carbon::now()->subDays(8),
            'status' => 'overdue',
            'processed_by' => $staff->id,
        ]);

        // 6. Pending borrowing - Dimas mengajukan pinjam Filosofi Teras (book index 4)
        Borrowing::create([
            'member_id' => $members[6]->id,
            'book_id' => $books[4]->id,
            'borrow_date' => Carbon::now(),
            'due_date' => Carbon::now()->addDays(7),
            'status' => 'pending',
        ]);

        // 7. Returned - Ahmad mengembalikan Laskar Pelangi (book index 0) tepat waktu
        Borrowing::create([
            'member_id' => $members[0]->id,
            'book_id' => $books[0]->id,
            'borrow_date' => Carbon::now()->subDays(30),
            'due_date' => Carbon::now()->subDays(16),
            'return_date' => Carbon::now()->subDays(18),
            'status' => 'returned',
            'fine' => 0,
            'book_condition' => 'good',
            'processed_by' => $staff->id,
            'notes' => 'Buku dikembalikan dalam kondisi baik',
        ]);

        // 8. Returned - Dewi mengembalikan Filosofi Teras (book index 4) terlambat 3 hari
        Borrowing::create([
            'member_id' => $members[4]->id,
            'book_id' => $books[4]->id,
            'borrow_date' => Carbon::now()->subDays(25),
            'due_date' => Carbon::now()->subDays(11),
            'return_date' => Carbon::now()->subDays(8),
            'status' => 'returned',
            'fine' => 3000,
            'book_condition' => 'good',
            'processed_by' => $staff->id,
            'notes' => 'Terlambat 3 hari, denda Rp 3.000',
        ]);

        // 9. Returned - Eko mengembalikan Psychology of Money (book index 6) kondisi fair
        Borrowing::create([
            'member_id' => $members[3]->id,
            'book_id' => $books[6]->id,
            'borrow_date' => Carbon::now()->subDays(20),
            'due_date' => Carbon::now()->subDays(13),
            'return_date' => Carbon::now()->subDays(13),
            'status' => 'returned',
            'fine' => 0,
            'book_condition' => 'fair',
            'processed_by' => $staff->id,
        ]);

        // 10. Returned - Budi mengembalikan Bumi (book index 9) kondisi damaged + terlambat
        Borrowing::create([
            'member_id' => $members[1]->id,
            'book_id' => $books[9]->id,
            'borrow_date' => Carbon::now()->subDays(40),
            'due_date' => Carbon::now()->subDays(10),
            'return_date' => Carbon::now()->subDays(8),
            'status' => 'returned',
            'fine' => 52000,
            'book_condition' => 'damaged',
            'processed_by' => $staff->id,
            'notes' => 'Buku rusak + terlambat 2 hari. Denda: Rp 2.000 keterlambatan + Rp 50.000 kerusakan',
        ]);

        // 11. Waiting return - Rina menunggu konfirmasi pengembalian Midnight Library (book index 5)
        Borrowing::create([
            'member_id' => $members[5]->id,
            'book_id' => $books[5]->id,
            'borrow_date' => Carbon::now()->subDays(8),
            'due_date' => Carbon::now()->addDays(6),
            'status' => 'waiting_return',
            'processed_by' => $staff->id,
        ]);

        // 12. Pending borrowing - Siti mengajukan pinjam Thinking Fast and Slow (book index 10)
        Borrowing::create([
            'member_id' => $members[2]->id,
            'book_id' => $books[10]->id,
            'borrow_date' => Carbon::now(),
            'due_date' => Carbon::now()->addDays(14),
            'status' => 'pending',
        ]);

        // 13. Pending borrowing - Eko mengajukan pinjam Educated (book index 14)
        Borrowing::create([
            'member_id' => $members[3]->id,
            'book_id' => $books[14]->id,
            'borrow_date' => Carbon::now(),
            'due_date' => Carbon::now()->addDays(7),
            'status' => 'pending',
        ]);

        // 14. Waiting return - Ahmad menunggu konfirmasi pengembalian Pulang (book index 12)
        Borrowing::create([
            'member_id' => $members[0]->id,
            'book_id' => $books[12]->id,
            'borrow_date' => Carbon::now()->subDays(12),
            'due_date' => Carbon::now()->addDays(2),
            'status' => 'waiting_return',
            'processed_by' => $staff->id,
        ]);

        // 15. Waiting return - Dewi menunggu konfirmasi pengembalian Steve Jobs (book index 7)
        Borrowing::create([
            'member_id' => $members[4]->id,
            'book_id' => $books[7]->id,
            'borrow_date' => Carbon::now()->subDays(10),
            'due_date' => Carbon::now()->subDays(3),
            'status' => 'waiting_return',
            'processed_by' => $staff->id,
            'notes' => 'Pengembalian terlambat 3 hari',
        ]);
    }
}
