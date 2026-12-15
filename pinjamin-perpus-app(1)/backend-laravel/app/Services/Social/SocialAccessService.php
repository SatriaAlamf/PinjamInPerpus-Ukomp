<?php

namespace App\Services\Social;

use App\Models\FollowRequest;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserFollow;
use App\Models\UserMute;
use Illuminate\Support\Facades\Cache;

/**
 * Resolver tunggal untuk akses sosial: blokir, follow, visibility.
 *
 * Semua controller dan listing WAJIB memakai service ini agar tidak ada
 * jalur bypass (ADR-SR-002, ADR-SR-004).
 */
class SocialAccessService
{
    private const TTL = 60;

    /**
     * @return array{status:string,mutual:bool,followed_by:bool,following:bool,requested:bool,muted:bool,blocked:bool}
     */
    public function relationship(?User $viewer, User $owner): array
    {
        if ($viewer === null) {
            return [
                'status' => 'not_following',
                'mutual' => false,
                'followed_by' => false,
                'following' => false,
                'requested' => false,
                'muted' => false,
                'blocked' => false,
            ];
        }

        if ($viewer->id === $owner->id) {
            return [
                'status' => 'self',
                'mutual' => false,
                'followed_by' => false,
                'following' => false,
                'requested' => false,
                'muted' => false,
                'blocked' => false,
            ];
        }

        $blocked = $this->isBlocked($viewer, $owner);
        $following = $this->isFollowing($viewer, $owner);
        $followedBy = $this->isFollowing($owner, $viewer);
        $requested = ! $following && $this->hasPendingRequest($viewer, $owner);

        $status = match (true) {
            $blocked => 'blocked',
            $following => 'following',
            $requested => 'requested',
            default => 'not_following',
        };

        return [
            'status' => $status,
            'mutual' => $following && $followedBy,
            'followed_by' => $followedBy,
            'following' => $following,
            'requested' => $requested,
            'muted' => $this->isMuted($viewer, $owner),
            'blocked' => $blocked,
        ];
    }

    public function isFollowing(?User $viewer, User $owner): bool
    {
        if ($viewer === null || $viewer->id === $owner->id) {
            return false;
        }

        return UserFollow::where('follower_id', $viewer->id)
            ->where('following_id', $owner->id)
            ->exists();
    }

    public function hasPendingRequest(User $viewer, User $owner): bool
    {
        return FollowRequest::query()
            ->where('requester_id', $viewer->id)
            ->where('target_id', $owner->id)
            ->pending()
            ->exists();
    }

    public function isMuted(User $viewer, User $owner): bool
    {
        return UserMute::where('muter_id', $viewer->id)
            ->where('muted_id', $owner->id)
            ->exists();
    }

    /**
     * Blokir dua arah, dengan cache pendek + versi per user.
     */
    public function isBlocked(User $a, User $b): bool
    {
        if ($a->id === $b->id) {
            return false;
        }

        $key = 'social:block:'.$a->id.':'.$b->id.':v'.$this->version($a->id).':v'.$this->version($b->id);

        return (bool) Cache::remember($key, self::TTL, function () use ($a, $b) {
            return UserBlock::query()
                ->where(function ($q) use ($a, $b) {
                    $q->where('blocker_id', $a->id)->where('blocked_id', $b->id);
                })
                ->orWhere(function ($q) use ($a, $b) {
                    $q->where('blocker_id', $b->id)->where('blocked_id', $a->id);
                })
                ->exists();
        });
    }

    public function canViewProfile(?User $viewer, User $owner): bool
    {
        if ($owner->status !== 'active') {
            return false;
        }

        if ($viewer !== null && $viewer->id === $owner->id) {
            return true;
        }

        if ($viewer !== null && $this->isBlocked($viewer, $owner)) {
            return false;
        }

        $profile = $owner->socialProfile;
        if ($profile === null) {
            return true;
        }

        if ($profile->profile_visibility === 'private') {
            return $viewer !== null && $this->isFollowing($viewer, $owner);
        }

        return true;
    }

    /**
     * @param  string  $visibility  public|unlisted|followers|private
     */
    public function canViewContent(?User $viewer, string $visibility, User $owner): bool
    {
        if ($viewer !== null && $viewer->id === $owner->id) {
            return true;
        }

        if ($viewer !== null && $this->isBlocked($viewer, $owner)) {
            return false;
        }

        return match ($visibility) {
            'public', 'unlisted' => true,
            'followers' => $viewer !== null && $this->isFollowing($viewer, $owner),
            default => false,
        };
    }

    /**
     * ID pengguna yang terblokir dengan viewer (dua arah), untuk filter listing.
     *
     * @return array<int,int>
     */
    public function blockedUserIds(?User $viewer): array
    {
        if ($viewer === null) {
            return [];
        }

        return Cache::remember('social:blocked:'.$viewer->id.':v'.$this->version($viewer->id), self::TTL, function () use ($viewer) {
            $outgoing = UserBlock::where('blocker_id', $viewer->id)->pluck('blocked_id')->all();
            $incoming = UserBlock::where('blocked_id', $viewer->id)->pluck('blocker_id')->all();

            return array_values(array_unique(array_map('intval', array_merge($outgoing, $incoming))));
        });
    }

    /**
     * Invalidasi cache blokir untuk satu user (dipanggil setelah block/unblock).
     */
    public function clearFor(User $user): void
    {
        $key = 'social:ver:'.$user->id;
        $version = (int) Cache::get($key, 0);
        Cache::forever($key, $version + 1);
        Cache::forget('social:blocked:'.$user->id.':v'.$version);
    }

    private function version(int $userId): int
    {
        return (int) Cache::get('social:ver:'.$userId, 0);
    }
}
