<?php

namespace Database\Seeders\Dummy;

use App\Models\Book;
use App\Models\BookComment;
use App\Models\BookRating;
use App\Models\User;
use App\Models\UserBookEntry;
use App\Services\Social\CommentService;
use App\Services\Social\RatingService;
use Database\Seeders\Dummy\Concerns\UsesDummyData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rating, komentar, balasan, dan likes antar member dummy.
 *
 * Semua lewat service resmi (RatingService & CommentService) sehingga
 * agregat rating, replies_count, liked_count, dan notifikasi tetap konsisten.
 */
class DummySocialSeeder extends Seeder
{
    use UsesDummyData;

    private const POSITIVE = [
        'Awalnya beli karena cover-nya menarik, ternyata ceritanya sebagus ini 😭',
        'Bab terakhirnya bikin aku diem beberapa menit...',
        'Baca semalam suntuk, nggak nyesel begadang.',
        'Gaya bahasanya enak banget, nggak terasa berat.',
        'Baru selesai baca dan langsung pengen baca ulang bagian tertentu.',
        'Aku termasuk yang nggak bisa berhenti baca buku ini.',
        'Recommended banget buat yang baru mulai suka genre ini.',
        'Ini salah satu buku yang bikin aku sadar kenapa suka membaca.',
        'Karakter-karakternya terasa hidup, bukan cuma nama di halaman.',
        'Bagian tengahnya sempat lambat, tapi ending-nya worth it.',
        'Buku ini cocok banget dibaca pas lagi banyak pikiran.',
        'Nggak nyangka sebagus ini, padahal beli gara-gara rekomendasi teman.',
        'Selesai baca langsung masuk daftar favorit pribadi.',
        'Ada beberapa kalimat yang aku tandai karena terlalu bagus.',
        'Buku yang bikin aku duduk diam setelah halaman terakhir.',
    ];

    private const MIXED = [
        'Menurutku bagian tengah agak lambat, tapi ending-nya masih oke.',
        'Bukunya bagus, tapi ada beberapa bagian yang menurutku terlalu panjang.',
        'Suka setengah bagian pertama, sisanya flatt menurutku.',
        'Bintang tiga dari aku. Bukan buruk, cuma bukan seleraku.',
        'Sebenarnya idenya menarik, sayang eksekusinya belum maksimal.',
        'Bisa dinikmati kalau tidak berharap terlalu banyak.',
        'Ada yang punya rekomendasi buku dengan vibes serupa? Ini lumayan tapi pengen coba yang lain.',
        'Buat pemula oke, buat yang sudah sering baca genre ini mungkin biasa.',
    ];

    private const NEGATIVE = [
        'Jujur nggak cocok sama seleraku. Banyak bagian yang saya skip.',
        'Terlalu banyak pengulangan, saya berhenti di tengah.',
        'Ending-nya kurang memuaskan buat saya.',
        'Karakter utamanya sulit saya pahami, jadi susah ikut ceritanya.',
        'Mungkin bukan waktunya saya baca buku ini, tapi belum bisa suka.',
        'Saya berharap lebih dari bagian akhirnya.',
    ];

    private const SPOILER = [
        'Ending-nya benar-benar di luar dugaan, sampai harus baca ulang bagian awal.',
        'Ada satu kejadian di tengah yang mengubah arah cerita seluruhnya.',
        'Karakter favoritku ternyata punya rahasia yang baru terbongkar di akhir.',
        'Bagian klimaksnya bikin aku terkejut, nggak saya sangka arahnya ke sana.',
    ];

    private const PERSONA_FLAVOR = [
        'novelis' => ['Gaya prosanya rapi banget.', 'Pemilihan diksinya bikin nyaman.'],
        'thriller' => ['Plot twist-nya rapi, nggak kelihatan dipaksakan.', 'Teka-tekinya bikin ikut menebak.'],
        'romantis' => ['Interaksi karakternya manis tanpa berlebihan.', 'Baper-nya dapat, tapi masih masuk akal.'],
        'selfhelp' => ['Banyak catatan yang langsung aku praktikkan.', 'Bab per babnya gampang dicerna.'],
        'sejarawan' => ['Konteks sejarahnya ditulis hati-hati.', 'Risetnya terasa, bukan sekadar cerita.'],
        'teknolog' => ['Contoh-contohnya masih relevan.', 'Penjelasannya teknis tapi tetap masuk akal.'],
        'akademisi' => ['Referensinya membantu buat tugas.', 'Bahasanya akademis tapi masih bisa diikuti.'],
        'santai' => ['Ringan, cocok buat teman perjalanan.', 'Nggak bikin pusing.'],
        'reviewer' => ['Menurutku worth empat bintang.', 'Aku kasih catatan khusus buat bagian akhir.'],
        'kolektor' => ['Bukunya kelihatan bagus di rak.', 'Cover dan isinya sama-sama rapi.'],
        'kurator' => ['Sudah masuk daftar bacaan wajibku.', 'Akan aku masukkan ke daftar tematik.'],
        'sosialita' => ['Baca ini gara-gara lihat rak teman.', 'Banyak yang merekomendasikan, ternyata benar.'],
        'diskusionis' => ['Aku pengen bahas bagian itu lebih panjang.', 'Setuju sih, tapi ada bagian yang bisa diperdebatkan.'],
        'pasif' => [],
    ];

    private const REPLIES = [
        'Lho, justru ending-nya yang bikin aku suka wkwk.',
        'Mungkin aku terlalu berharap sama karakter utamanya hahaha.',
        'Aku paham sih, tapi menurutku perkembangan karakternya lumayan masuk akal.',
        'Setuju banget, bagian itu memang paling kuat.',
        'Btw kamu sudah baca buku lain dari penulis yang sama?',
        'Kalau suka yang seperti ini, coba baca {rec}. Vibes-nya mirip.',
        'Waduh, aku malah kebalikannya. Bagian awal yang bikin aku bertahan.',
        'Relate. Aku juga sempat berhenti di tengah.',
        'Menurutku sih worth dilanjutin, mulai menarik di bab lima.',
        'Makasih rekomendasinya, langsung masuk wishlist.',
        'Baru sadar ada yang sepemikiran soal bagian itu.',
        'Nggak setuju dikit, tapi menarik cara lihatnya.',
        'Ada yang punya rekomendasi buku dengan vibes serupa?',
        'Komentar ini bikin aku pengen baca ulang 😅',
        'Setengah setuju. Ending-nya oke, tapi terlalu cepat.',
        'Kamu bacanya versi cetak atau digital?',
        'Hahaha sama, aku juga baper di bagian itu.',
        'Kalau aku justru suka bagian tengahnya, lebih tenang.',
        'Jujur aku lebih suka bagian awalnya daripada ending-nya 😭',
        'Recommended buat diskusi di komunitas nanti.',
        'Tumben ada yang bilang begitu, tapi masuk akal juga.',
        'Nah ini yang aku rasain juga, susah dijelasin tapi relate.',
    ];

    /** @var array<int,int> */
    private array $ratingByBookUser = [];

    public function run(): void
    {
        mt_srand(31337);

        $ratingService = app(RatingService::class);
        $commentService = app(CommentService::class);

        $members = $this->dummyMembers();
        $allBooks = Book::query()->orderBy('id')->get();

        $this->seedRatings($ratingService, $members);
        $comments = $this->seedComments($commentService, $members, $allBooks);
        $this->seedReplies($commentService, $comments, $members, $allBooks);
        $this->seedLikes($commentService, $members);
    }

    /** @param Collection<int,User> $members */
    private function seedRatings(RatingService $ratings, Collection $members): void
    {
        foreach ($members as $user) {
            $config = $this->personaConfig($user);
            $entries = UserBookEntry::query()
                ->with('book.category')
                ->where('user_id', $user->id)
                ->whereIn('status', [
                    UserBookEntry::STATUS_READ,
                    UserBookEntry::STATUS_DID_NOT_FINISH,
                    UserBookEntry::STATUS_CURRENTLY_READING,
                ])
                ->get();

            $maxRatings = match (true) {
                (int) $config['activity'] >= 3 => 9,
                (int) $config['activity'] === 2 => 6,
                (int) $config['activity'] === 1 => 3,
                default => 1,
            };

            $given = 0;
            foreach ($entries->shuffle() as $entry) {
                if ($given >= $maxRatings) {
                    break;
                }
                if (! $this->chance((int) $config['activity'] >= 2 ? 85 : 60)) {
                    continue;
                }

                $inInterest = in_array($entry->book?->category?->name, $config['categories'], true);
                $value = $this->ratingValue($inInterest);
                $ratedAt = $this->randomDate($user->created_at?->toDateTimeString());

                $ratings->upsert($user, $entry->book, $value);
                $this->ratingByBookUser[$entry->book_id * 10000 + $user->id] = (int) round($value * 10);

                DB::table('book_ratings')
                    ->where('user_id', $user->id)
                    ->where('book_id', $entry->book_id)
                    ->update(['created_at' => $ratedAt, 'updated_at' => $ratedAt]);

                $given++;
            }
        }

        // Pastikan distribusi tetap punya rating rendah (1.0–2.0), bukan hanya
        // rating tinggi — penting untuk menguji tampilan rata-rata bintang.
        $low = BookRating::query()
            ->whereIn('user_id', $members->pluck('id'))
            ->where('rating', '<=', 2.0)
            ->count();

        if ($low < 2) {
            $candidates = BookRating::query()
                ->with('book')
                ->whereIn('user_id', $members->pluck('id'))
                ->where('rating', '>', 2.0)
                ->inRandomOrder()
                ->limit(2 - $low)
                ->get();

            foreach ($candidates as $index => $row) {
                $user = $members->firstWhere('id', $row->user_id);
                if ($user === null || $row->book === null) {
                    continue;
                }

                $value = $index === 0 ? 1.0 : 2.0;
                $ratings->upsert($user, $row->book, $value);
                $this->ratingByBookUser[$row->book_id * 10000 + $user->id] = (int) round($value * 10);
            }
        }
    }

    private function ratingValue(bool $inInterest): float
    {
        $roll = mt_rand(1, 100);

        // 1.0–2.5 hanya untuk pengalaman baca yang kurang berkenan.
        if ($roll <= 8) {
            return $this->pick([1.0, 1.5, 2.0, 2.0, 2.5, 2.5]);
        }

        if ($roll <= 24) {
            return $this->pick([2.5, 3.0, 3.0, 3.5]);
        }

        if ($inInterest) {
            return $this->pick([3.5, 4.0, 4.0, 4.5, 4.5, 5.0, 5.0]);
        }

        return $this->pick([3.0, 3.5, 3.5, 4.0, 4.0, 4.5]);
    }

    /**
     * @param  Collection<int,User>  $members
     * @param  Collection<int,Book>  $books
     * @return Collection<int,BookComment>
     */
    private function seedComments(CommentService $comments, Collection $members, Collection $books): Collection
    {
        $created = collect();

        foreach ($members as $user) {
            $config = $this->personaConfig($user);
            $activity = (int) $config['activity'];

            $count = match (true) {
                $activity >= 3 => mt_rand(2, 5),
                $activity === 2 => mt_rand(1, 3),
                $activity === 1 => mt_rand(0, 2),
                default => $this->chance(30) ? 1 : 0,
            };

            if ($count === 0) {
                continue;
            }

            $candidates = BookRating::query()
                ->with('book.category')
                ->where('user_id', $user->id)
                ->inRandomOrder()
                ->limit($count)
                ->get();

            if ($candidates->isEmpty()) {
                $candidates = $this->preferredBooks($user, $count)->map(function (Book $book) {
                    $rating = new BookRating(['book_id' => $book->id, 'user_id' => 0, 'rating' => 4]);

                    return (object) ['book' => $book, 'rating' => 4];
                });
            }

            foreach ($candidates as $row) {
                $book = $row->book;
                if ($book === null) {
                    continue;
                }

                $rating = (float) $row->rating;
                $isSpoiler = $this->chance(12);
                $body = $this->commentBody($user, $book, $rating, $isSpoiler);

                $comment = $comments->store($user, $book, [
                    'body' => $body,
                    'is_spoiler' => $isSpoiler,
                ]);

                $when = $this->randomDate($user->created_at?->toDateTimeString());
                DB::table('book_comments')->where('id', $comment->id)->update([
                    'created_at' => $when,
                    'updated_at' => $when,
                ]);

                $created->push($comment->refresh());
            }
        }

        return $created;
    }

    private function commentBody(User $user, Book $book, float $rating, bool $isSpoiler): string
    {
        if ($isSpoiler) {
            $base = $this->pick(self::SPOILER);
        } elseif ($rating >= 4.0) {
            $base = $this->pick(self::POSITIVE);
        } elseif ($rating >= 3.0) {
            $base = $this->pick(self::MIXED);
        } else {
            $base = $this->pick(self::NEGATIVE);
        }

        $flavor = self::PERSONA_FLAVOR[$this->personaOf($user)] ?? [];

        if ($flavor !== [] && $this->chance(45)) {
            $base .= ' '.$this->pick($flavor);
        }

        if ($this->chance(15)) {
            $base .= ' '.$this->pick(['Btw ini baru pertama aku baca karyanya.', 'Ada yang sudah baca versi terjemahannya?', 'Semoga penulisnya bikin sekuel.']);
        }

        return $base;
    }

    /**
     * @param  Collection<int,BookComment>  $comments
     * @param  Collection<int,User>  $members
     * @param  Collection<int,Book>  $books
     */
    private function seedReplies(CommentService $service, Collection $comments, Collection $members, Collection $books): void
    {
        $active = $members->filter(fn (User $u) => (int) $this->personaConfig($u)['activity'] >= 1)->values();
        $replied = 0;

        foreach ($comments as $comment) {
            if ($replied > 120 || ! $this->chance(55)) {
                continue;
            }

            $replyCount = mt_rand(1, 2);
            $author = $members->firstWhere('id', $comment->user_id);

            for ($i = 0; $i < $replyCount; $i++) {
                // 25% balasan datang dari pemilik komentar itu sendiri.
                $replier = ($author !== null && $this->chance(25))
                    ? $author
                    : $active->random();

                if ($replier === null || $replier->id === $comment->user_id && $this->chance(50)) {
                    continue;
                }

                $book = $comment->book ?? $books->firstWhere('id', $comment->book_id);
                if ($book === null) {
                    continue;
                }

                $template = $this->pick(self::REPLIES);
                $body = str_replace('{rec}', (string) $books->random()->title, $template);

                try {
                    $reply = $service->storeReply($replier, $book, $comment, ['body' => $body]);
                } catch (\Throwable) {
                    continue;
                }

                $when = \Carbon\Carbon::parse($comment->created_at)
                    ->addMinutes(mt_rand(20, 60 * 24 * 12));

                DB::table('book_comments')->where('id', $reply->id)->update([
                    'created_at' => $when->isFuture() ? now() : $when,
                    'updated_at' => $when->isFuture() ? now() : $when,
                ]);

                $replied++;
            }
        }
    }

    /** @param Collection<int,User> $members */
    private function seedLikes(CommentService $service, Collection $members): void
    {
        $comments = BookComment::query()
            ->whereIn('user_id', $members->pluck('id'))
            ->where('status', BookComment::STATUS_VISIBLE)
            ->orderBy('id')
            ->limit(120)
            ->get();

        $liked = 0;

        foreach ($comments as $comment) {
            if ($liked > 260) {
                break;
            }

            $count = mt_rand(0, 5);
            $pool = $members->where('id', '!=', $comment->user_id)->shuffle()->take($count);

            foreach ($pool as $fan) {
                try {
                    $service->like($fan, $comment);
                } catch (\Throwable) {
                    continue;
                }

                $liked++;
            }
        }
    }
}
