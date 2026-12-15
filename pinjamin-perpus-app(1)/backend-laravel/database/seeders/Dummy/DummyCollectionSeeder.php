<?php

namespace Database\Seeders\Dummy;

use App\Models\User;
use App\Models\UserBookEntry;
use App\Services\Social\ReadingCollectionService;
use App\Services\Social\ReadingListService;
use Database\Seeders\Dummy\Concerns\UsesDummyData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Koleksi pribadi (rak baca) + reading list per member dummy.
 */
class DummyCollectionSeeder extends Seeder
{
    use UsesDummyData;

    private const GENERIC_LISTS = [
        'To Be Read 📚',
        'Buku yang Wajib Dibaca Tahun Ini',
        'Teman di Akhir Pekan',
        'Self Improvement Journey',
        'Dunia Misteri dan Thriller',
        'Buku Favorit Sepanjang Masa',
        'Bacaan Sebelum Tidur 🌙',
        'Referensi Kuliah',
        'Buku yang Mengubah Cara Pandang',
        'Wishlist Buku Berikutnya',
        'Rak Buku Impian',
        'Bacaan Ringan Akhir Bulan',
    ];

    private const DESCRIPTIONS = [
        'Daftar bacaan yang sedang saya kejar pelan-pelan.',
        'Kumpulan buku yang saya rekomendasikan ke teman-teman.',
        'Semua yang ingin saya baca sebelum tahun ini berakhir.',
        'Buku-buku yang layak dibaca ulang kapan saja.',
        'Rak pribadi untuk bacaan santai di sela kesibukan.',
        'Pilihan buku yang mengubah cara saya melihat sesuatu.',
        'Catatan kecil untuk mengingat buku-buku bagus.',
        'Koleksi ini saya susun sambil mengingat suasana tiap buku.',
        'Referensi yang sering saya buka lagi saat butuh ide.',
    ];

    public function run(): void
    {
        mt_srand(90210);

        /** @var ReadingCollectionService $collection */
        $collection = app(ReadingCollectionService::class);
        /** @var ReadingListService $lists */
        $lists = app(ReadingListService::class);

        foreach ($this->dummyMembers() as $user) {
            $activity = (int) $this->personaConfig($user)['activity'];
            $entryCount = match (true) {
                $activity >= 3 => mt_rand(6, 9),
                $activity === 2 => mt_rand(4, 6),
                $activity === 1 => mt_rand(2, 4),
                default => mt_rand(0, 2),
            };

            if ($entryCount > 0) {
                $this->seedEntries($user, $collection, $entryCount);
            }

            if ($activity >= 1 && $this->chance(75)) {
                $this->seedReadingLists($user, $lists);
            }
        }
    }

    private function seedEntries(User $user, ReadingCollectionService $collection, int $count): void
    {
        $joined = $user->created_at?->toDateTimeString() ?? now()->subDays(120)->toDateTimeString();

        foreach ($this->preferredBooks($user, $count) as $book) {
            $roll = mt_rand(1, 100);
            $status = match (true) {
                $roll <= 55 => UserBookEntry::STATUS_READ,
                $roll <= 78 => UserBookEntry::STATUS_WANT_TO_READ,
                $roll <= 88 => UserBookEntry::STATUS_CURRENTLY_READING,
                $roll <= 94 => UserBookEntry::STATUS_PAUSED,
                default => UserBookEntry::STATUS_DID_NOT_FINISH,
            };

            $collection->upsert($user, $book, [
                'status' => $status,
                'is_favorite' => $status === UserBookEntry::STATUS_READ && $this->chance(30),
            ]);

            $entry = UserBookEntry::query()
                ->where('user_id', $user->id)
                ->where('book_id', $book->id)
                ->first();

            if ($entry === null) {
                continue;
            }

            $created = $this->randomDate($joined);
            $timestamp = match ($status) {
                UserBookEntry::STATUS_READ => $created->copy()->addDays(mt_rand(2, 12)),
                UserBookEntry::STATUS_CURRENTLY_READING => $created->copy()->addDays(mt_rand(1, 5)),
                default => $created,
            };

            DB::table('user_book_entries')->where('id', $entry->id)->update([
                'created_at' => $created,
                'updated_at' => $timestamp,
                'last_status_changed_at' => $timestamp,
                'started_at' => $status === UserBookEntry::STATUS_WANT_TO_READ ? null : $created,
                'finished_at' => $status === UserBookEntry::STATUS_READ ? $timestamp : null,
            ]);
        }
    }

    private function seedReadingLists(User $user, ReadingListService $lists): void
    {
        $joined = $user->created_at?->toDateTimeString() ?? now()->subDays(120)->toDateTimeString();
        $titles = array_values(array_unique(array_merge(
            $this->personaConfig($user)['lists'],
            self::GENERIC_LISTS
        )));
        shuffle($titles);

        $total = mt_rand(1, 3);

        for ($i = 0; $i < $total && $i < count($titles); $i++) {
            $visibility = $this->pick(['public', 'public', 'public', 'followers', 'followers', 'private', 'unlisted']);
            $created = $this->randomDate($joined);

            $list = $lists->create($user, [
                'title' => $titles[$i],
                'description' => $this->chance(80) ? $this->pick(self::DESCRIPTIONS) : null,
                'visibility' => $visibility,
                'allow_comments' => $visibility === 'public' ? $this->chance(80) : false,
                'allow_copy' => $visibility !== 'private',
            ]);

            $books = $this->preferredBooks($user, mt_rand(2, 7));
            if ($books->isNotEmpty()) {
                $lists->addBooks($user, $list, $books->pluck('id')->all());
            }

            DB::table('reading_lists')->where('id', $list->id)->update([
                'created_at' => $created,
                'updated_at' => $created->copy()->addDays(mt_rand(0, 10)),
            ]);

            DB::table('reading_list_items')
                ->where('reading_list_id', $list->id)
                ->orderBy('id')
                ->get()
                ->each(function ($item, $index) use ($created) {
                    DB::table('reading_list_items')->where('id', $item->id)->update([
                        'created_at' => $created->copy()->addMinutes($index * 7),
                        'updated_at' => $created->copy()->addMinutes($index * 7),
                        'position' => $index + 1,
                    ]);
                });
        }
    }
}
