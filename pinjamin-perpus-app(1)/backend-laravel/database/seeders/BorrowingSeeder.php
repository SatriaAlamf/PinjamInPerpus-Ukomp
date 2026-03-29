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
        $members = Member::where('status', 'active')->where('account_type', 'member')->get();
        $books = Book::all();
        $staff = User::where('role', 'staff')->first() ?? User::first();

        if ($members->count() < 1 || $books->count() < 2) {
            return;
        }

        Borrowing::create([
            'member_id' => $members[0]->id,
            'book_id' => $books[0]->id,
            'borrow_date' => Carbon::now()->subDays(2),
            'due_date' => Carbon::now()->addDays(5),
            'status' => 'active',
            'processed_by' => $staff->id,
            'notes' => 'Contoh peminjaman aktif',
        ]);

        Borrowing::create([
            'member_id' => $members[0]->id,
            'book_id' => $books[1]->id,
            'borrow_date' => Carbon::now()->subDays(14),
            'due_date' => Carbon::now()->subDays(7),
            'return_date' => Carbon::now()->subDays(6),
            'status' => 'returned',
            'fine' => 0,
            'book_condition' => 'good',
            'processed_by' => $staff->id,
            'notes' => 'Contoh riwayat pengembalian',
        ]);
    }
}
