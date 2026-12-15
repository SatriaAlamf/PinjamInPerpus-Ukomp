<?php

namespace App\Services\Social;

use App\Models\Book;
use App\Models\ReadingList;
use App\Models\ReadingListItem;
use App\Models\User;
use App\Models\UserProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Reading list (L-01..L-15).
 *
 * Semua pengecekan akses memakai SocialAccessService (blokir + visibility),
 * sehingga tidak ada jalur bypass dari controller.
 */
class ReadingListService
{
    public function __construct(
        private readonly SocialAccessService $access,
        private readonly BookPresenter $books,
        private readonly CommunityNotificationService $notifications,
    ) {}

    public function find(string $key): ReadingList
    {
        $query = ReadingList::query()->with('owner.socialProfile');

        $list = ctype_digit($key)
            ? $query->whereKey((int) $key)->first()
            : $query->where('slug', Str::lower($key))->first();

        if (! $list) {
            throw new NotFoundHttpException('Daftar tidak ditemukan.');
        }

        if (! $list->owner || $list->owner->status !== 'active') {
            throw new NotFoundHttpException('Daftar tidak ditemukan.');
        }

        return $list;
    }

    public function canView(?User $viewer, ReadingList $list): bool
    {
        if ($viewer !== null && $list->isOwnedBy($viewer)) {
            return true;
        }

        if ($viewer !== null && $this->access->isBlocked($viewer, $list->owner)) {
            return false;
        }

        return $this->access->canViewContent($viewer, $list->visibility, $list->owner);
    }

    public function assertViewable(?User $viewer, ReadingList $list): void
    {
        if (! $this->canView($viewer, $list)) {
            throw new NotFoundHttpException('Daftar tidak ditemukan.');
        }
    }

    /**
     * @return array<string,mixed>
     */
    public function presentSummary(ReadingList $list, ?User $viewer): array
    {
        $list->loadMissing(['owner.socialProfile', 'items.book']);

        return [
            'id' => $list->id,
            'slug' => $list->slug,
            'title' => $list->title,
            'description' => $list->description,
            'visibility' => $list->visibility,
            'allow_comments' => (bool) $list->allow_comments,
            'items_count' => (int) $list->items_count,
            'cover_urls' => $this->coverUrls($list),
            'owner' => $this->presentOwner($list),
            'is_owner' => $viewer !== null && $list->user_id === $viewer->id,
            'updated_at' => $list->updated_at?->toISOString(),
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function presentDetail(?User $viewer, ReadingList $list, int $itemsPage = 1): array
    {
        $perPage = 50;

        $items = $list->items()
            ->with('book')
            ->forPage($itemsPage, $perPage)
            ->get()
            ->map(fn (ReadingListItem $item) => [
                'position' => $item->position,
                'note' => $item->note,
                'book' => $item->book ? $this->books->summary($item->book) : null,
            ])
            ->values()
            ->all();

        return array_merge($this->presentSummary($list, $viewer), [
            'items' => $items,
            'items_page' => $itemsPage,
            'items_last_page' => max(1, (int) ceil($list->items_count / $perPage)),
        ]);
    }

    public function defaultVisibility(User $owner): string
    {
        $value = DB::table('user_privacy_settings')
            ->where('user_id', $owner->id)
            ->value('lists_default_visibility');

        return in_array($value, ReadingList::VISIBILITIES, true) ? $value : 'public';
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function create(User $owner, array $data): ReadingList
    {
        return DB::transaction(function () use ($owner, $data) {
            $list = ReadingList::create([
                'user_id' => $owner->id,
                'title' => trim((string) $data['title']),
                'description' => $data['description'] ?? null,
                'visibility' => $data['visibility'] ?? $this->defaultVisibility($owner),
                'allow_comments' => (bool) ($data['allow_comments'] ?? true),
                'allow_copy' => (bool) ($data['allow_copy'] ?? true),
                'allow_save' => (bool) ($data['allow_save'] ?? true),
            ]);

            $this->refreshListsCount($owner);

            return $list;
        });
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function update(User $owner, ReadingList $list, array $data): ReadingList
    {
        if (! $list->isOwnedBy($owner)) {
            throw new NotFoundHttpException('Daftar tidak ditemukan.');
        }

        $list->fill(array_filter([
            'title' => isset($data['title']) ? trim((string) $data['title']) : null,
            'description' => $data['description'] ?? null,
            'visibility' => $data['visibility'] ?? null,
            'allow_comments' => $data['allow_comments'] ?? null,
            'allow_copy' => $data['allow_copy'] ?? null,
            'allow_save' => $data['allow_save'] ?? null,
        ], fn ($value, $key) => array_key_exists($key, $data), ARRAY_FILTER_USE_BOTH));

        $list->save();

        return $list;
    }

    public function delete(User $owner, ReadingList $list): void
    {
        if (! $list->isOwnedBy($owner)) {
            throw new NotFoundHttpException('Daftar tidak ditemukan.');
        }

        DB::transaction(function () use ($owner, $list) {
            $list->delete();
            $this->refreshListsCount($owner);
        });
    }

    public function assertOwner(User $owner, ReadingList $list): void
    {
        if (! $list->isOwnedBy($owner)) {
            throw new NotFoundHttpException('Daftar tidak ditemukan.');
        }
    }

    /**
     * @param  array<int,int>  $bookIds
     * @return array{added:int,skipped:array<int,int>,items_count:int}
     */
    public function addBooks(User $owner, ReadingList $list, array $bookIds, bool $strict = false): array
    {
        $this->assertOwner($owner, $list);

        $ids = array_values(array_unique(array_map('intval', $bookIds)));

        $existingBooks = Book::query()->whereIn('id', $ids)->pluck('id')->all();
        $missing = array_values(array_diff($ids, $existingBooks));

        if ($missing !== [] && $strict) {
            throw new NotFoundHttpException('Buku tidak ditemukan.');
        }

        $ids = array_values(array_intersect($ids, $existingBooks));

        return DB::transaction(function () use ($list, $ids) {
            $already = ReadingListItem::query()
                ->where('reading_list_id', $list->id)
                ->whereIn('book_id', $ids)
                ->pluck('book_id')
                ->all();

            $toAdd = array_values(array_diff($ids, $already));
            $position = (int) ReadingListItem::query()
                ->where('reading_list_id', $list->id)
                ->max('position');

            foreach ($toAdd as $bookId) {
                ReadingListItem::create([
                    'reading_list_id' => $list->id,
                    'book_id' => $bookId,
                    'position' => ++$position,
                ]);
            }

            $this->refreshItemsCount($list);

            return [
                'added' => count($toAdd),
                'skipped' => array_values($already),
                'items_count' => (int) $list->items_count,
            ];
        });
    }

    public function removeBook(User $owner, ReadingList $list, Book $book): int
    {
        $this->assertOwner($owner, $list);

        return DB::transaction(function () use ($list, $book) {
            ReadingListItem::query()
                ->where('reading_list_id', $list->id)
                ->where('book_id', $book->id)
                ->delete();

            $this->reindex($list);
            $this->refreshItemsCount($list);

            return (int) $list->items_count;
        });
    }

    /**
     * @param  array<int,array{book_id:int,position:int}>  $items
     */
    public function reorder(User $owner, ReadingList $list, array $items): void
    {
        $this->assertOwner($owner, $list);

        $current = ReadingListItem::query()
            ->where('reading_list_id', $list->id)
            ->pluck('book_id')
            ->all();

        $incoming = array_map('intval', array_column($items, 'book_id'));

        sort($current);
        $sortedIncoming = $incoming;
        sort($sortedIncoming);

        if ($current !== $sortedIncoming || count(array_unique($incoming)) !== count($incoming)) {
            throw ValidationException::withMessages([
                'items' => ['Urutan tidak cocok dengan isi daftar.'],
            ])->status(422);
        }

        $positions = array_map('intval', array_column($items, 'position'));
        sort($positions);

        if ($positions !== range(0, count($incoming) - 1)) {
            throw ValidationException::withMessages([
                'items' => ['Posisi harus 0..n-1 tanpa celah.'],
            ])->status(422);
        }

        DB::transaction(function () use ($list, $items) {
            foreach ($items as $item) {
                ReadingListItem::query()
                    ->where('reading_list_id', $list->id)
                    ->where('book_id', (int) $item['book_id'])
                    ->update(['position' => (int) $item['position']]);
            }
        });
    }

    public function paginateDiscover(User $viewer, array $filters): LengthAwarePaginator
    {
        $blocked = $this->access->blockedUserIds($viewer);

        return ReadingList::query()
            ->with(['owner.socialProfile', 'items.book'])
            ->where('visibility', 'public')
            ->where('user_id', '<>', $viewer->id)
            ->whereHas('owner', function ($q) {
                $q->where('status', 'active')
                    ->whereHas('socialProfile', fn ($p) => $p->where('profile_visibility', 'public'));
            })
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('user_id', $blocked))
            ->orderByDesc('created_at')
            ->paginate(max(1, min(50, (int) ($filters['per_page'] ?? 20))));
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function presentCollection(LengthAwarePaginator $paginator, ?User $viewer, array $options = []): array
    {
        return collect($paginator->items())->map(function (ReadingList $list) use ($viewer, $options) {
            $row = $this->presentSummary($list, $viewer);

            if (($options['revoked_hint'] ?? false) && ! $this->canView($viewer, $list)) {
                $row['access_revoked'] = true;
            }

            return $row;
        })->values()->all();
    }

    public function storeCover(User $owner, ReadingList $list, UploadedFile $file): string
    {
        $this->assertOwner($owner, $list);

        $name = sprintf('list_%d_%s.%s', $list->id, Str::lower(Str::random(12)), $file->extension() ?: 'jpg');
        $path = 'list-covers/'.$name;

        Storage::disk(config('social.avatar.disk', 'public'))->putFileAs(
            'list-covers',
            $file,
            $name,
        );

        if ($list->cover_path && $list->cover_path !== $path) {
            Storage::disk(config('social.avatar.disk', 'public'))->delete($list->cover_path);
        }

        $list->update([
            'cover_path' => $path,
            'cover_mode' => 'custom',
        ]);

        return Storage::disk(config('social.avatar.disk', 'public'))->url($path);
    }

    /**
     * @return array<int,string>
     */
    private function coverUrls(ReadingList $list): array
    {
        if ($list->cover_path) {
            return [Storage::disk(config('social.avatar.disk', 'public'))->url($list->cover_path)];
        }

        return $list->items
            ->take(3)
            ->map(fn (ReadingListItem $item) => $item->book?->cover
                ? (str_starts_with($item->book->cover, 'http')
                    ? $item->book->cover
                    : Storage::disk('public')->url($item->book->cover))
                : null)
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<string,mixed>|null
     */
    private function presentOwner(ReadingList $list): ?array
    {
        $owner = $list->owner;
        if (! $owner) {
            return null;
        }

        $profile = $owner->socialProfile;

        return [
            'username' => $profile?->username,
            'display_name' => $profile?->display_name ?? $owner->name,
            'avatar_url' => $profile?->avatar_path
                ? Storage::disk('public')->url($profile->avatar_path)
                : null,
        ];
    }

    private function reindex(ReadingList $list): void
    {
        $items = ReadingListItem::query()
            ->where('reading_list_id', $list->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($items as $index => $item) {
            if ($item->position !== $index) {
                $item->update(['position' => $index]);
            }
        }
    }

    private function refreshItemsCount(ReadingList $list): void
    {
        $count = ReadingListItem::query()->where('reading_list_id', $list->id)->count();
        ReadingList::query()->whereKey($list->id)->update(['items_count' => $count]);
        $list->items_count = $count;
    }

    private function refreshListsCount(User $owner): void
    {
        $count = ReadingList::query()->where('user_id', $owner->id)->count();

        UserProfile::query()
            ->where('user_id', $owner->id)
            ->update(['lists_count' => $count]);
    }
}
