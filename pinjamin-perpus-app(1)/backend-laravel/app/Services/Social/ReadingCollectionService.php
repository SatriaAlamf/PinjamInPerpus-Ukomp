<?php

namespace App\Services\Social;

use App\Models\Book;
use App\Models\BookFavorite;
use App\Models\User;
use App\Models\UserBookEntry;
use App\Models\UserProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Reading collection (C-01..C-04).
 *
 * Collection adalah status baca user-level, terpisah dari peminjaman dan
 * favorit lama. Favorit lama (book_favorites, member-level) disinkronkan
 * dua arah agar tidak ada data ganda yang berbeda (BE-26).
 */
class ReadingCollectionService
{
    public function __construct(private readonly BookPresenter $books) {}

    public function paginate(User $user, array $filters): LengthAwarePaginator
    {
        $query = UserBookEntry::query()
            ->with('book')
            ->where('user_id', $user->id);

        $status = $filters['status'] ?? null;
        if (is_string($status) && $status !== '') {
            $query->where('status', $status);
        }

        if ($this->truthy($filters['favorite'] ?? null)) {
            $query->where('is_favorite', true);
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 20)));

        return $query->orderByDesc('updated_at')->paginate($perPage);
    }

    /**
     * @return array<string,int>
     */
    public function stats(User $user): array
    {
        $counts = UserBookEntry::query()
            ->where('user_id', $user->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $favorites = UserBookEntry::query()
            ->where('user_id', $user->id)
            ->where('is_favorite', true)
            ->count();

        $values = [
            'currently_reading' => (int) ($counts[UserBookEntry::STATUS_CURRENTLY_READING] ?? 0),
            'want_to_read' => (int) ($counts[UserBookEntry::STATUS_WANT_TO_READ] ?? 0),
            'read' => (int) ($counts[UserBookEntry::STATUS_READ] ?? 0),
            'paused' => (int) ($counts[UserBookEntry::STATUS_PAUSED] ?? 0),
            'did_not_finish' => (int) ($counts[UserBookEntry::STATUS_DID_NOT_FINISH] ?? 0),
            'favorites' => $favorites,
        ];

        $values['total'] = array_sum($values);

        return $values;
    }

    /**
     * @param  array{status:string,is_favorite?:bool}  $data
     * @return array{entry:array<string,mixed>,stats:array<string,int>}
     */
    public function upsert(User $user, Book $book, array $data): array
    {
        $entry = UserBookEntry::firstOrNew([
            'user_id' => $user->id,
            'book_id' => $book->id,
        ]);

        $previousStatus = $entry->exists ? $entry->status : null;
        $status = $data['status'];
        $now = now();

        if ($previousStatus !== $status) {
            $entry->last_status_changed_at = $now;

            if ($status === UserBookEntry::STATUS_CURRENTLY_READING && $entry->started_at === null) {
                $entry->started_at = $now;
            }

            if ($status === UserBookEntry::STATUS_READ) {
                $entry->finished_at = $now;
                $entry->started_at ??= $now;
            }

            if ($previousStatus === UserBookEntry::STATUS_READ && $status !== UserBookEntry::STATUS_READ) {
                $entry->finished_at = null;
            }
        }

        $entry->status = $status;

        if (array_key_exists('is_favorite', $data) && $data['is_favorite'] !== null) {
            $entry->is_favorite = (bool) $data['is_favorite'];
        }

        $entry->save();

        if (array_key_exists('is_favorite', $data) && $data['is_favorite'] !== null) {
            $this->syncLegacyFavorite($user, $book, (bool) $data['is_favorite']);
        }

        $this->refreshBooksRead($user);

        $entry->loadMissing('book');

        return [
            'entry' => $this->presentEntry($entry),
            'stats' => $this->stats($user),
        ];
    }

    public function remove(User $user, Book $book): void
    {
        $entry = UserBookEntry::query()
            ->where('user_id', $user->id)
            ->where('book_id', $book->id)
            ->first();

        if (! $entry) {
            return;
        }

        $wasFavorite = $entry->is_favorite;
        $entry->delete();

        if ($wasFavorite) {
            $this->syncLegacyFavorite($user, $book, false);
        }

        $this->refreshBooksRead($user);
    }

    /**
     * @return array<string,mixed>
     */
    public function presentEntry(UserBookEntry $entry): array
    {
        $entry->loadMissing('book');

        return [
            'book' => $entry->book ? $this->books->summary($entry->book) : null,
            'status' => $entry->status,
            'is_favorite' => (bool) $entry->is_favorite,
            'started_at' => $entry->started_at?->toISOString(),
            'finished_at' => $entry->finished_at?->toISOString(),
            'updated_at' => $entry->updated_at?->toISOString(),
        ];
    }

    /**
     * Sinkronkan favorit lama (book_favorites, member_id) dengan entri baru.
     */
    public function syncLegacyFavorite(User $user, Book $book, bool $favorite): void
    {
        $memberId = $user->member?->id;

        if (! $memberId) {
            return;
        }

        if ($favorite) {
            BookFavorite::firstOrCreate([
                'member_id' => $memberId,
                'book_id' => $book->id,
            ]);

            return;
        }

        BookFavorite::query()
            ->where('member_id', $memberId)
            ->where('book_id', $book->id)
            ->delete();
    }

    /**
     * Dual-write dari favorit lama (FavoriteController) ke entri koleksi.
     * Favorit yang dihapus tidak membuat entri baru.
     */
    public function markFavoriteFromLegacy(User $user, Book $book, bool $favorite): void
    {
        $entry = UserBookEntry::query()
            ->where('user_id', $user->id)
            ->where('book_id', $book->id)
            ->first();

        if (! $entry) {
            if (! $favorite) {
                return;
            }

            UserBookEntry::create([
                'user_id' => $user->id,
                'book_id' => $book->id,
                'status' => UserBookEntry::STATUS_WANT_TO_READ,
                'is_favorite' => true,
                'last_status_changed_at' => now(),
            ]);

            return;
        }

        if ($entry->is_favorite !== $favorite) {
            $entry->update(['is_favorite' => $favorite]);
        }
    }

    public function refreshBooksRead(User $user): void
    {
        $profile = UserProfile::query()->firstOrCreate(
            ['user_id' => $user->id],
            [
                'username' => 'user'.$user->id,
                'display_name' => $user->name ?: 'Pembaca',
            ],
        );

        $count = UserBookEntry::query()
            ->where('user_id', $user->id)
            ->where('status', UserBookEntry::STATUS_READ)
            ->count();

        if ($profile->books_read_count !== $count) {
            $profile->forceFill(['books_read_count' => $count])->save();
        }
    }

    private function truthy(mixed $value): bool
    {
        return $value === true || $value === 1 || $value === '1' || $value === 'true';
    }
}
