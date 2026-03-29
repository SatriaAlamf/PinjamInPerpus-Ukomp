<?php

namespace Database\Seeders;

use App\Models\BookReview;
use App\Models\Book;
use App\Models\Member;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class BookReviewSeeder extends Seeder
{
    public function run(): void
    {
        $members = Member::where('status', 'active')->get();
        $books = Book::all();

        if ($members->count() < 1 || $books->count() < 1) {
            return;
        }

        BookReview::create([
            'book_id' => $books[0]->id,
            'member_id' => $members[0]->id,
            'rating' => 5,
            'comment' => 'Contoh ulasan buku dari data seed minimal.',
            'created_at' => Carbon::now()->subDays(1),
        ]);
    }
}
