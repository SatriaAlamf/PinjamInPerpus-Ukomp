<?php

namespace App\Services\Social;

use App\Models\Book;
use App\Models\BookComment;
use App\Models\BookRating;
use App\Models\CommentLike;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Komentar buku & balasan (K-01..K-08).
 *
 * Aturan utama:
 * - balasan maksimum 1 level (ADR-SR-005),
 * - komentar `hidden` hanya terlihat penulisnya; `removed` tidak pernah tampil,
 * - komentar dari pengguna yang diblokir tidak tampil (SocialAccessService).
 */
class CommentService
{
    public function __construct(
        private readonly SocialAccessService $access,
        private readonly CommunityNotificationService $notifications,
        private readonly RestrictionService $restrictions,
    ) {}

    public function paginateThreads(Book $book, ?User $viewer, array $filters): LengthAwarePaginator
    {
        $sort = ($filters['sort'] ?? 'recent') === 'top' ? 'top' : 'recent';
        $blocked = $viewer !== null ? $this->access->blockedUserIds($viewer) : [];

        $query = BookComment::query()
            ->with(['user.socialProfile'])
            ->where('book_id', $book->id)
            ->whereNull('parent_id')
            ->where(function ($q) use ($viewer) {
                $q->whereIn('status', [BookComment::STATUS_VISIBLE])
                    ->orWhere(function ($inner) use ($viewer) {
                        if ($viewer !== null) {
                            $inner->where('user_id', $viewer->id)
                                ->where('status', BookComment::STATUS_HIDDEN);
                        }
                    });
            })
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('user_id', $blocked));

        if ($sort === 'top') {
            $query->orderByDesc('liked_count')->orderByDesc('created_at');
        } else {
            $query->orderByDesc('created_at');
        }

        $perPage = max(1, min(50, (int) ($filters['per_page'] ?? 20)));

        return $query->paginate($perPage);
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    /**
     * @param  int|null  $bookId  Buku yang sedang dibuka — badge rating
     *                            penulis HARUS mengacu pada buku ini
     *                            (konsep §7.3), bukan rata-rata seluruh profil.
     */
    public function presentMany(Collection $comments, ?User $viewer, bool $withPreview = true, ?int $bookId = null): array
    {
        if ($comments->isEmpty()) {
            return [];
        }

        $ids = $comments->pluck('id')->all();
        $authorIds = $comments->pluck('user_id')->unique()->values()->all();

        $profiles = User::query()
            ->with('socialProfile')
            ->whereIn('id', $authorIds)
            ->get()
            ->keyBy('id');

        $badges = BookRating::query()
            ->whereIn('user_id', $authorIds)
            ->when($bookId !== null, fn ($query) => $query->where('book_id', $bookId))
            ->pluck('rating', 'user_id');

        $likedIds = $viewer !== null
            ? CommentLike::query()
                ->where('user_id', $viewer->id)
                ->whereIn('comment_id', $ids)
                ->pluck('comment_id')
                ->all()
            : [];

        $previews = [];

        if ($withPreview) {
            $replies = BookComment::query()
                ->with(['user.socialProfile'])
                ->whereIn('parent_id', $ids)
                ->where('status', BookComment::STATUS_VISIBLE)
                ->orderBy('created_at')
                ->get()
                ->groupBy('parent_id');

            foreach ($ids as $id) {
                $previews[$id] = collect($replies->get($id, []))
                    ->take(3)
                    ->map(fn (BookComment $reply) => $this->presentOne($reply, $viewer, [], [], false))
                    ->values()
                    ->all();
            }
        }

        return $comments->map(function (BookComment $comment) use ($viewer, $profiles, $badges, $likedIds, $previews) {
            return $this->presentOne(
                $comment,
                $viewer,
                $likedIds,
                $badges->all(),
                true,
                $profiles->get($comment->user_id),
                $previews[$comment->id] ?? [],
            );
        })->values()->all();
    }

    /**
     * @param  array<int,int>  $likedIds
     * @param  array<int,float>  $badges
     * @return array<string,mixed>
     */
    public function presentOne(
        BookComment $comment,
        ?User $viewer,
        array $likedIds,
        array $badges,
        bool $_withPreview = false,
        ?User $author = null,
        array $repliesPreview = []
    ): array {
        $author = $author ?? $comment->user;
        $profile = $author?->socialProfile;

        $payload = [
            'id' => $comment->id,
            'body' => $comment->trashed() ? 'Komentar dihapus' : $comment->body,
            'is_spoiler' => (bool) $comment->is_spoiler,
            'status' => $comment->status,
            'liked_count' => (int) $comment->liked_count,
            'replies_count' => (int) $comment->replies_count,
            'liked_by_me' => in_array($comment->id, $likedIds, true),
            'is_mine' => $viewer !== null && $comment->user_id === $viewer->id,
            'edited_at' => $comment->edited_at?->toISOString(),
            'created_at' => $comment->created_at?->toISOString(),
            'author' => [
                'user_id' => $author?->id,
                'username' => $profile?->username,
                'display_name' => $profile?->display_name ?? $author?->name,
                'avatar_url' => $profile?->avatar_path
                    ? Storage::disk('public')->url($profile->avatar_path)
                    : null,
                'badge_rating' => isset($badges[$comment->user_id])
                    ? round((float) $badges[$comment->user_id], 1)
                    : null,
            ],
        ];

        if ($repliesPreview !== []) {
            $payload['replies_preview'] = $repliesPreview;
        }

        return $payload;
    }

    public function store(User $user, Book $book, array $data): BookComment
    {
        $this->assertCanComment($user);

        return BookComment::create([
            'book_id' => $book->id,
            'user_id' => $user->id,
            'parent_id' => null,
            'body' => $this->sanitize($data['body']),
            'is_spoiler' => (bool) ($data['is_spoiler'] ?? false),
            'status' => BookComment::STATUS_VISIBLE,
        ]);
    }

    public function storeReply(User $user, Book $book, BookComment $parent, array $data): BookComment
    {
        $this->assertCanComment($user);

        if ($parent->trashed() || $parent->status === BookComment::STATUS_REMOVED) {
            throw ValidationException::withMessages([
                'parent_id' => ['Komentar induk sudah dihapus.'],
            ]);
        }

        if ($parent->parent_id !== null) {
            throw ValidationException::withMessages([
                'parent_id' => ['Balasan hanya boleh satu tingkat.'],
            ]);
        }

        return DB::transaction(function () use ($user, $book, $parent, $data) {
            $reply = BookComment::create([
                'book_id' => $book->id,
                'user_id' => $user->id,
                'parent_id' => $parent->id,
                'body' => $this->sanitize($data['body']),
                'is_spoiler' => (bool) ($data['is_spoiler'] ?? false),
                'status' => BookComment::STATUS_VISIBLE,
            ]);

            $this->refreshRepliesCount($parent);

            $this->notifications->commentReply($user, $reply, $parent);

            return $reply;
        });
    }

    public function update(User $user, BookComment $comment, array $data): BookComment
    {
        $this->assertCanComment($user);

        if ($comment->user_id !== $user->id) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                'Anda tidak dapat mengubah komentar ini.'
            );
        }

        if (! $comment->isVisible()) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                'Komentar ini tidak dapat diedit.'
            );
        }

        $comment->fill([
            'body' => $this->sanitize($data['body'] ?? $comment->body),
            'is_spoiler' => $data['is_spoiler'] ?? $comment->is_spoiler,
        ]);

        $comment->edited_at = now();
        $comment->save();

        return $comment->refresh();
    }

    /**
     * @return array{tombstone:bool}
     */
    public function delete(User $user, BookComment $comment): array
    {
        if ($comment->user_id !== $user->id) {
            throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(
                'Anda tidak dapat menghapus komentar ini.'
            );
        }

        return DB::transaction(function () use ($comment) {
            $hasReplies = $comment->replies()->exists();

            $comment->delete();

            if ($comment->parent_id !== null) {
                $parent = BookComment::query()->find($comment->parent_id);
                if ($parent) {
                    $this->refreshRepliesCount($parent);
                }
            }

            return ['tombstone' => $hasReplies];
        });
    }

    /**
     * @return array{liked:bool,liked_count:int}
     */
    public function like(User $user, BookComment $comment): array
    {
        return DB::transaction(function () use ($user, $comment) {
            $created = CommentLike::firstOrCreate([
                'comment_id' => $comment->id,
                'user_id' => $user->id,
            ])->wasRecentlyCreated;

            if ($created) {
                $this->notifications->commentLike($user, $comment);
            }

            return [
                'liked' => true,
                'liked_count' => $this->refreshLikedCount($comment),
            ];
        });
    }

    /**
     * @return array{liked:bool,liked_count:int}
     */
    public function unlike(User $user, BookComment $comment): array
    {
        return DB::transaction(function () use ($user, $comment) {
            CommentLike::query()
                ->where('comment_id', $comment->id)
                ->where('user_id', $user->id)
                ->delete();

            return [
                'liked' => false,
                'liked_count' => $this->refreshLikedCount($comment),
            ];
        });
    }

    public function paginateReplies(BookComment $parent, ?User $viewer, int $perPage = 20): LengthAwarePaginator
    {
        $blocked = $viewer !== null ? $this->access->blockedUserIds($viewer) : [];

        return BookComment::query()
            ->with(['user.socialProfile'])
            ->where('parent_id', $parent->id)
            ->where('status', BookComment::STATUS_VISIBLE)
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('user_id', $blocked))
            ->orderBy('created_at')
            ->paginate(max(1, min(50, $perPage)));
    }

    /**
     * Restriksi moderasi: komentar & larangan interaksi sosial.
     */
    private function assertCanComment(User $user): void
    {
        $this->restrictions->assertAllowed(
            $user,
            ['comment', 'social_interaction', 'account_suspend'],
            'Akun Anda sedang dibatasi untuk menulis komentar.',
        );
    }

    public function findVisible(int $id): BookComment
    {
        $comment = BookComment::query()
            ->with(['user.socialProfile'])
            ->whereKey($id)
            ->first();

        if (! $comment || $comment->status === BookComment::STATUS_REMOVED) {
            abort(404, 'Komentar tidak ditemukan.');
        }

        return $comment;
    }

    private function sanitize(string $body): string
    {
        $clean = trim(strip_tags($body));

        if ($clean === '') {
            throw ValidationException::withMessages([
                'body' => ['Komentar tidak boleh kosong.'],
            ]);
        }

        return $clean;
    }

    private function refreshRepliesCount(BookComment $parent): void
    {
        $parent->forceFill([
            'replies_count' => BookComment::query()->where('parent_id', $parent->id)->count(),
        ])->save();
    }

    private function refreshLikedCount(BookComment $comment): int
    {
        $count = CommentLike::query()->where('comment_id', $comment->id)->count();

        $comment->forceFill(['liked_count' => $count])->save();

        return $count;
    }
}
