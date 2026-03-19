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

        if ($members->count() < 5 || $books->count() < 10) {
            return;
        }

        $reviews = [
            // Laskar Pelangi (book 0)
            [
                'book_id' => $books[0]->id,
                'member_id' => $members[0]->id,
                'rating' => 5,
                'comment' => 'Novel yang sangat menginspirasi! Cerita tentang perjuangan anak-anak Belitung yang tak pernah menyerah mengejar mimpi. Wajib baca!',
                'created_at' => Carbon::now()->subDays(25),
            ],
            [
                'book_id' => $books[0]->id,
                'member_id' => $members[2]->id,
                'rating' => 4,
                'comment' => 'Ceritanya menyentuh hati. Andrea Hirata berhasil menggambarkan kehidupan di Belitung dengan sangat indah.',
                'created_at' => Carbon::now()->subDays(20),
            ],

            // Atomic Habits (book 1)
            [
                'book_id' => $books[1]->id,
                'member_id' => $members[1]->id,
                'rating' => 5,
                'comment' => 'Buku terbaik tentang membangun kebiasaan baik. Konsep 1% improvement setiap hari sangat powerful. Recommended!',
                'created_at' => Carbon::now()->subDays(18),
            ],
            [
                'book_id' => $books[1]->id,
                'member_id' => $members[4]->id,
                'rating' => 5,
                'comment' => 'Sangat praktis dan mudah diterapkan. Saya sudah mulai menerapkan habit stacking dalam kehidupan sehari-hari.',
                'created_at' => Carbon::now()->subDays(15),
            ],
            [
                'book_id' => $books[1]->id,
                'member_id' => $members[3]->id,
                'rating' => 4,
                'comment' => 'Bagus tapi agak repetitif di beberapa chapter. Secara keseluruhan tetap worth it.',
                'created_at' => Carbon::now()->subDays(10),
            ],

            // Sapiens (book 3)
            [
                'book_id' => $books[3]->id,
                'member_id' => $members[2]->id,
                'rating' => 5,
                'comment' => 'Mind-blowing! Harari berhasil menceritakan sejarah umat manusia dengan cara yang sangat menarik dan mudah dipahami.',
                'created_at' => Carbon::now()->subDays(22),
            ],
            [
                'book_id' => $books[3]->id,
                'member_id' => $members[5]->id,
                'rating' => 4,
                'comment' => 'Buku yang membuka wawasan. Beberapa bagian agak berat tapi sangat informatif.',
                'created_at' => Carbon::now()->subDays(14),
            ],

            // Filosofi Teras (book 4)
            [
                'book_id' => $books[4]->id,
                'member_id' => $members[4]->id,
                'rating' => 5,
                'comment' => 'Henry Manampiring berhasil menjelaskan filosofi Stoikisme dengan bahasa yang ringan dan relatable. Sangat membantu menghadapi kecemasan.',
                'created_at' => Carbon::now()->subDays(12),
            ],
            [
                'book_id' => $books[4]->id,
                'member_id' => $members[0]->id,
                'rating' => 4,
                'comment' => 'Buku filsafat yang paling mudah dipahami. Contoh-contohnya sangat relevan dengan kehidupan sehari-hari.',
                'created_at' => Carbon::now()->subDays(8),
            ],

            // The Midnight Library (book 5)
            [
                'book_id' => $books[5]->id,
                'member_id' => $members[6]->id,
                'rating' => 5,
                'comment' => 'Konsep perpustakaan tengah malam yang berisi buku-buku kehidupan alternatif sangat unik. Ending-nya memuaskan!',
                'created_at' => Carbon::now()->subDays(16),
            ],

            // Bumi (book 9)
            [
                'book_id' => $books[9]->id,
                'member_id' => $members[1]->id,
                'rating' => 5,
                'comment' => 'Tere Liye memang master storytelling! Dunia paralel yang dibangun sangat detail dan imajinasi yang liar.',
                'created_at' => Carbon::now()->subDays(30),
            ],
            [
                'book_id' => $books[9]->id,
                'member_id' => $members[3]->id,
                'rating' => 4,
                'comment' => 'Petualangan yang seru! Cocok untuk pembaca yang suka fantasi dan fiksi ilmiah.',
                'created_at' => Carbon::now()->subDays(28),
            ],

            // Thinking Fast and Slow (book 10)
            [
                'book_id' => $books[10]->id,
                'member_id' => $members[5]->id,
                'rating' => 4,
                'comment' => 'Buku yang cukup berat tapi sangat insightful tentang bagaimana otak kita bekerja dalam mengambil keputusan.',
                'created_at' => Carbon::now()->subDays(19),
            ],

            // Pulang (book 12) - with one reported review
            [
                'book_id' => $books[12]->id,
                'member_id' => $members[0]->id,
                'rating' => 5,
                'comment' => 'Novel Tere Liye yang penuh emosi. Cerita tentang pencarian jati diri yang sangat menyentuh.',
                'created_at' => Carbon::now()->subDays(35),
            ],
            [
                'book_id' => $books[12]->id,
                'member_id' => $members[6]->id,
                'rating' => 1,
                'comment' => 'Tidak suka, ceritanya membosankan sekali.',
                'is_reported' => true,
                'created_at' => Carbon::now()->subDays(33),
            ],

            // Steve Jobs (book 7)
            [
                'book_id' => $books[7]->id,
                'member_id' => $members[3]->id,
                'rating' => 4,
                'comment' => 'Biografi yang sangat detail tentang kehidupan Steve Jobs. Walter Isaacson menulis dengan sangat objektif.',
                'created_at' => Carbon::now()->subDays(11),
            ],

            // Reported review - Sapiens (book 3)
            [
                'book_id' => $books[3]->id,
                'member_id' => $members[6]->id,
                'rating' => 1,
                'comment' => 'Buku ini terlalu panjang dan bertele-tele, buang waktu saja membacanya.',
                'is_reported' => true,
                'created_at' => Carbon::now()->subDays(5),
            ],

            // Reported review - The Midnight Library (book 5)
            [
                'book_id' => $books[5]->id,
                'member_id' => $members[3]->id,
                'rating' => 2,
                'comment' => 'Konsepnya menarik tapi penulisannya sangat mengecewakan. Tidak layak dibaca.',
                'is_reported' => true,
                'created_at' => Carbon::now()->subDays(3),
            ],
        ];

        foreach ($reviews as $review) {
            BookReview::create($review);
        }
    }
}
