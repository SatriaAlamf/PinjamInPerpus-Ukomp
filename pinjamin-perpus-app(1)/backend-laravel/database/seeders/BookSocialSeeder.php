<?php

namespace Database\Seeders;

use App\Models\Book;
use App\Models\BookComment;
use App\Models\BookRating;
use App\Models\Member;
use Illuminate\Database\Seeder;

/**
 * Seed contoh rating & komentar untuk sistem Social Reading baru
 * (pengganti BookReviewSeeder legacy ulasan tertulis).
 */
class BookSocialSeeder extends Seeder
{
    public function run(): void
    {
        $members = Member::where('status', 'active')->with('user')->get();
        $books = Book::all();

        if ($members->count() < 1 || $books->count() < 1) {
            return;
        }

        $user = $members[0]->user;
        if (! $user) {
            return;
        }

        BookRating::firstOrCreate([
            'book_id' => $books[0]->id,
            'user_id' => $user->id,
        ], [
            'rating' => 4.5,
        ]);

        BookComment::firstOrCreate([
            'book_id' => $books[0]->id,
            'user_id' => $user->id,
            'parent_id' => null,
        ], [
            'body' => 'Contoh komentar pembaca dari data seed minimal.',
            'status' => 'visible',
        ]);
    }
}
