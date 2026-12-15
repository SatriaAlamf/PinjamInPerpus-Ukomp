<?php

namespace App\Services\Social;

use App\Models\FollowRequest;
use App\Models\User;
use App\Models\UserFollow;
use App\Models\UserProfile;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class FollowService
{
    public function __construct(
        private readonly ProfileService $profiles,
        private readonly SocialAccessService $access,
        private readonly CommunityNotificationService $notifications,
    ) {}

    /**
     * @return array{status:string,followers_count:int,mutual:bool,request_id:?int}
     */
    public function follow(User $actor, User $target): array
    {
        if ($actor->id === $target->id) {
            throw ValidationException::withMessages([
                'username' => ['Anda tidak dapat mengikuti diri sendiri.'],
            ]);
        }

        if ($this->access->isBlocked($actor, $target) || $target->status !== 'active') {
            throw new NotFoundHttpException('Pengguna tidak ditemukan.');
        }

        $actorProfile = $this->profiles->ensureFor($actor);
        $targetProfile = $this->profiles->ensureFor($target);

        $existing = UserFollow::where('follower_id', $actor->id)
            ->where('following_id', $target->id)
            ->exists();

        if ($existing) {
            return [
                'status' => 'following',
                'followers_count' => (int) $targetProfile->followers_count,
                'mutual' => $this->access->isFollowing($target, $actor),
                'request_id' => null,
            ];
        }

        if ($targetProfile->profile_visibility === 'private') {
            $request = FollowRequest::firstOrCreate(
                ['requester_id' => $actor->id, 'target_id' => $target->id],
                ['status' => FollowRequest::STATUS_PENDING],
            );

            if ($request->status !== FollowRequest::STATUS_PENDING) {
                $request->update([
                    'status' => FollowRequest::STATUS_PENDING,
                    'acted_at' => null,
                ]);
            }

            $this->notifications->followRequest($actor, $target);

            return [
                'status' => 'requested',
                'followers_count' => (int) $targetProfile->followers_count,
                'mutual' => false,
                'request_id' => $request->id,
            ];
        }

        $created = false;

        DB::transaction(function () use ($actor, $target, &$created) {
            $created = UserFollow::firstOrCreate([
                'follower_id' => $actor->id,
                'following_id' => $target->id,
            ], ['created_at' => now()])->wasRecentlyCreated;

            if ($created) {
                UserProfile::where('user_id', $actor->id)->increment('following_count');
                UserProfile::where('user_id', $target->id)->increment('followers_count');
            }
        });

        if ($created) {
            $this->notifications->follow($actor, $target);
        }

        return [
            'status' => 'following',
            'followers_count' => (int) $targetProfile->refresh()->followers_count,
            'mutual' => $this->access->isFollowing($target, $actor),
            'request_id' => null,
        ];
    }

    /**
     * @return array{status:string,followers_count:int}
     */
    public function unfollow(User $actor, User $target): array
    {
        $deleted = UserFollow::where('follower_id', $actor->id)
            ->where('following_id', $target->id)
            ->delete();

        if ($deleted > 0) {
            $this->decrementProfile($actor->id, 'following_count');
            $this->decrementProfile($target->id, 'followers_count');
        }

        $this->profiles->ensureFor($target);

        return [
            'status' => 'not_following',
            'followers_count' => (int) UserProfile::where('user_id', $target->id)->value('followers_count'),
        ];
    }

    public function removeFollower(User $owner, User $follower): void
    {
        $deleted = UserFollow::where('follower_id', $follower->id)
            ->where('following_id', $owner->id)
            ->delete();

        if ($deleted === 0) {
            throw new NotFoundHttpException('Pengguna bukan pengikut Anda.');
        }

        $this->decrementProfile($follower->id, 'following_count');
        $this->decrementProfile($owner->id, 'followers_count');
    }

    public function accept(User $owner, FollowRequest $request): FollowRequest
    {
        return DB::transaction(function () use ($owner, $request) {
            $locked = FollowRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->target_id !== $owner->id) {
                throw new NotFoundHttpException('Permintaan tidak ditemukan.');
            }

            if (! $locked->isPending()) {
                throw new ConflictHttpException('Permintaan sudah diproses.');
            }

            $created = UserFollow::firstOrCreate([
                'follower_id' => $locked->requester_id,
                'following_id' => $locked->target_id,
            ], ['created_at' => now()])->wasRecentlyCreated;

            if ($created) {
                $this->profiles->ensureFor($owner);
                $requester = User::findOrFail($locked->requester_id);
                $this->profiles->ensureFor($requester);
                UserProfile::where('user_id', $locked->requester_id)->increment('following_count');
                UserProfile::where('user_id', $owner->id)->increment('followers_count');
            }

            $locked->update([
                'status' => FollowRequest::STATUS_ACCEPTED,
                'acted_at' => now(),
            ]);

            if ($created) {
                $requester = User::find($locked->requester_id);
                if ($requester) {
                    $this->notifications->followAccepted($owner, $requester);
                }
            }

            return $locked->refresh();
        });
    }

    public function reject(User $owner, FollowRequest $request): FollowRequest
    {
        return $this->respond($owner, $request, FollowRequest::STATUS_REJECTED, 'target_id');
    }

    public function cancel(User $requester, FollowRequest $request): void
    {
        $locked = FollowRequest::whereKey($request->id)->lockForUpdate()->first();

        if (! $locked || $locked->requester_id !== $requester->id) {
            throw new NotFoundHttpException('Permintaan tidak ditemukan.');
        }

        if (! $locked->isPending()) {
            throw new ConflictHttpException('Permintaan sudah diproses.');
        }

        $locked->update([
            'status' => FollowRequest::STATUS_CANCELLED,
            'acted_at' => now(),
        ]);
    }

    /**
     * Pencarian pengguna berdasarkan username/nama tampilan.
     *
     * Menghormati hide_from_search pemilik akun, mengecualikan akun non-aktif,
     * blokir dua arah, dan diri sendiri.
     */
    public function paginateSearch(User $viewer, string $term, array $filters): LengthAwarePaginator
    {
        $perPage = $this->perPage($filters);
        $blocked = $this->access->blockedUserIds($viewer);
        $normalized = mb_strtolower(trim($term));

        return User::query()
            ->select('users.*')
            ->join('user_profiles as up', 'up.user_id', '=', 'users.id')
            ->leftJoin('user_privacy_settings as ups', 'ups.user_id', '=', 'users.id')
            ->where('users.status', 'active')
            ->where('users.id', '<>', $viewer->id)
            ->where(function ($q) use ($normalized) {
                $q->whereRaw('LOWER(up.username) LIKE ?', ['%'.$normalized.'%'])
                    ->orWhereRaw('LOWER(up.display_name) LIKE ?', ['%'.$normalized.'%']);
            })
            ->where(function ($q) {
                $q->whereNull('ups.hide_from_search')->orWhere('ups.hide_from_search', false);
            })
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('users.id', $blocked))
            ->with('socialProfile')
            ->orderByRaw('CASE WHEN LOWER(up.username) = ? THEN 0 ELSE 1 END', [$normalized])
            ->orderByDesc('up.followers_count')
            ->orderBy('up.username')
            ->paginate($perPage);
    }

    public function paginateFollowers(User $owner, ?User $viewer, array $filters): LengthAwarePaginator
    {
        $perPage = $this->perPage($filters);

        return $this->baseFollowQuery('follower', $owner, $viewer, $filters)
            ->orderByDesc('uf.created_at')
            ->paginate($perPage);
    }

    public function paginateFollowing(User $owner, ?User $viewer, array $filters): LengthAwarePaginator
    {
        $perPage = $this->perPage($filters);

        $query = $this->baseFollowQuery('following', $owner, $viewer, $filters);

        if (($filters['mutual'] ?? false) === true || ($filters['mutual'] ?? '') === '1') {
            $query->whereExists(function ($q) use ($owner) {
                $q->select(DB::raw(1))
                    ->from('user_follows as back')
                    ->whereColumn('back.follower_id', 'users.id')
                    ->where('back.following_id', $owner->id);
            });
        }

        if (($filters['not_following_back'] ?? false) === true || ($filters['not_following_back'] ?? '') === '1') {
            $query->whereNotExists(function ($q) use ($owner) {
                $q->select(DB::raw(1))
                    ->from('user_follows as back')
                    ->whereColumn('back.follower_id', 'users.id')
                    ->where('back.following_id', $owner->id);
            });
        }

        return $query->orderByDesc('uf.created_at')->paginate($perPage);
    }

    /**
     * Hapus seluruh relasi follow antara dua user (dipakai block).
     */
    public function removeAllBetween(User $a, User $b): int
    {
        $removed = 0;

        foreach ([[$a, $b], [$b, $a]] as [$follower, $following]) {
            $count = UserFollow::where('follower_id', $follower->id)
                ->where('following_id', $following->id)
                ->delete();

            if ($count > 0) {
                $this->decrementProfile($follower->id, 'following_count');
                $this->decrementProfile($following->id, 'followers_count');
                $removed += $count;
            }
        }

        return $removed;
    }

    /**
     * Lengkapi baris user dengan status relasi untuk viewer.
     *
     * @param  iterable<int,User>  $users
     * @return array<int,array<string,mixed>>
     */
    public function decorate(iterable $users, ?User $viewer): array
    {
        $collection = collect($users);
        $ids = $collection->pluck('id')->all();

        $followingIds = [];
        $followedByIds = [];
        $mutedIds = [];

        if ($viewer !== null && $ids !== []) {
            $followingIds = \App\Models\UserFollow::where('follower_id', $viewer->id)
                ->whereIn('following_id', $ids)
                ->pluck('following_id')
                ->all();

            $followedByIds = \App\Models\UserFollow::where('following_id', $viewer->id)
                ->whereIn('follower_id', $ids)
                ->pluck('follower_id')
                ->all();

            $mutedIds = \App\Models\UserMute::where('muter_id', $viewer->id)
                ->whereIn('muted_id', $ids)
                ->pluck('muted_id')
                ->all();
        }

        return $collection->map(function (User $user) use ($viewer, $followingIds, $followedByIds, $mutedIds) {
            $profile = $user->socialProfile;
            $isFollowing = in_array($user->id, $followingIds, true);
            $followedBy = in_array($user->id, $followedByIds, true);

            return [
                'user_id' => $user->id,
                'username' => $profile?->username,
                'display_name' => $profile?->display_name ?? $user->name,
                'avatar_url' => $this->avatarUrl($profile?->avatar_path),
                'mutual' => $isFollowing && $followedBy,
                'following' => $isFollowing,
                'followed_by' => $followedBy,
                'is_self' => $viewer !== null && $viewer->id === $user->id,
                'is_muted' => in_array($user->id, $mutedIds, true),
            ];
        })->values()->all();
    }

    public function avatarUrl(?string $path): ?string
    {
        return $path ? Storage::disk(config('social.avatar.disk', 'public'))->url($path) : null;
    }

    private function respond(User $owner, FollowRequest $request, string $status, string $ownerColumn)
    {
        $locked = FollowRequest::whereKey($request->id)->lockForUpdate()->first();

        if (! $locked || $locked->{$ownerColumn} !== $owner->id) {
            throw new NotFoundHttpException('Permintaan tidak ditemukan.');
        }

        if (! $locked->isPending()) {
            throw new ConflictHttpException('Permintaan sudah diproses.');
        }

        $locked->update(['status' => $status, 'acted_at' => now()]);

        return $locked->refresh();
    }

    private function baseFollowQuery(string $direction, User $owner, ?User $viewer, array $filters)
    {
        $blocked = $this->access->blockedUserIds($viewer ?? $owner);

        $query = User::query()
            ->select('users.*')
            ->join('user_follows as uf', 'uf.'.$direction.'_id', '=', 'users.id')
            ->where($direction === 'follower' ? 'uf.following_id' : 'uf.follower_id', $owner->id)
            ->where('users.status', 'active')
            ->with('socialProfile')
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('users.id', $blocked));

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                $q->where('users.name', 'like', '%'.$term.'%')
                    ->orWhereHas('socialProfile', function ($p) use ($term) {
                        $p->where('username', 'like', '%'.$term.'%')
                            ->orWhere('display_name', 'like', '%'.$term.'%');
                    });
            });
        }

        return $query;
    }

    private function perPage(array $filters): int
    {
        $max = (int) config('social.pagination.max', 50);
        $default = (int) config('social.pagination.per_page', 20);

        return max(1, min($max, (int) ($filters['per_page'] ?? $default)));
    }

    private function decrementProfile(int $userId, string $column): void
    {
        UserProfile::where('user_id', $userId)
            ->where($column, '>', 0)
            ->decrement($column);
    }
}
