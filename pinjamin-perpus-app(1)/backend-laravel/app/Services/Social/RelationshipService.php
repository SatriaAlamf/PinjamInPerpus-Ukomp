<?php

namespace App\Services\Social;

use App\Models\FollowRequest;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserFollow;
use App\Models\UserMute;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Blokir & mute (BR-16, BR-17). Blokir selalu dua arah dan memutus
 * follow/request di kedua arah.
 */
class RelationshipService
{
    public function __construct(
        private readonly SocialAccessService $access,
        private readonly FollowService $follows,
        private readonly ProfileService $profiles,
    ) {}

    /**
     * @return array{blocked:bool,removed_follow:int}
     */
    public function block(User $actor, User $target): array
    {
        $this->assertNotSelf($actor, $target);

        $removed = 0;

        DB::transaction(function () use ($actor, $target, &$removed) {
            $created = UserBlock::firstOrCreate(
                ['blocker_id' => $actor->id, 'blocked_id' => $target->id],
                ['created_at' => now()],
            )->wasRecentlyCreated;

            if (! $created) {
                return;
            }

            $removed = $this->follows->removeAllBetween($actor, $target);

            FollowRequest::query()
                ->where(function ($q) use ($actor, $target) {
                    $q->where('requester_id', $actor->id)->where('target_id', $target->id);
                })
                ->orWhere(function ($q) use ($actor, $target) {
                    $q->where('requester_id', $target->id)->where('target_id', $actor->id);
                })
                ->where('status', FollowRequest::STATUS_PENDING)
                ->update([
                    'status' => FollowRequest::STATUS_CANCELLED,
                    'acted_at' => now(),
                ]);

            UserMute::query()
                ->where(function ($q) use ($actor, $target) {
                    $q->where('muter_id', $actor->id)->where('muted_id', $target->id);
                })
                ->orWhere(function ($q) use ($actor, $target) {
                    $q->where('muter_id', $target->id)->where('muted_id', $actor->id);
                })
                ->delete();

            app(\App\Services\Audit\AuditLogger::class)->log(
                'profile.block.created',
                $actor,
                null,
                ['blocked_id' => $target->id],
            );
        });

        $this->access->clearFor($actor);
        $this->access->clearFor($target);

        return ['blocked' => true, 'removed_follow' => $removed];
    }

    public function unblock(User $actor, User $target): void
    {
        $deleted = UserBlock::where('blocker_id', $actor->id)
            ->where('blocked_id', $target->id)
            ->delete();

        if ($deleted === 0) {
            abort(404, 'Blokir tidak ditemukan.');
        }

        $this->access->clearFor($actor);
        $this->access->clearFor($target);
    }

    public function mute(User $actor, User $target): array
    {
        $this->assertNotSelf($actor, $target);

        UserMute::firstOrCreate(
            ['muter_id' => $actor->id, 'muted_id' => $target->id],
            ['created_at' => now()],
        );

        return ['muted' => true];
    }

    public function unmute(User $actor, User $target): void
    {
        $deleted = UserMute::where('muter_id', $actor->id)
            ->where('muted_id', $target->id)
            ->delete();

        if ($deleted === 0) {
            abort(404, 'Mute tidak ditemukan.');
        }
    }

    public function paginateBlocks(User $viewer, array $filters): LengthAwarePaginator
    {
        $perPage = $this->perPage($filters);

        return User::query()
            ->select('users.*')
            ->join('user_blocks as ub', 'ub.blocked_id', '=', 'users.id')
            ->where('ub.blocker_id', $viewer->id)
            ->with('socialProfile')
            ->orderByDesc('ub.created_at')
            ->paginate($perPage);
    }

    public function paginateMutes(User $viewer, array $filters): LengthAwarePaginator
    {
        $perPage = $this->perPage($filters);

        return User::query()
            ->select('users.*')
            ->join('user_mutes as um', 'um.muted_id', '=', 'users.id')
            ->where('um.muter_id', $viewer->id)
            ->with('socialProfile')
            ->orderByDesc('um.created_at')
            ->paginate($perPage);
    }

    /**
     * Cari user berdasarkan username/ID untuk aksi block/mute.
     */
    public function resolveTarget(?string $username, ?int $userId): User
    {
        $query = User::query()->where('status', '!=', 'deleted');

        if ($userId !== null) {
            $query->whereKey($userId);
        } elseif ($username !== null && $username !== '') {
            $normalized = strtolower(trim($username));
            $query->whereHas('socialProfile', fn ($q) => $q->whereRaw('LOWER(username) = ?', [$normalized]));
        } else {
            throw ValidationException::withMessages([
                'user' => ['Pilih pengguna yang ingin ditindak.'],
            ]);
        }

        $user = $query->first();

        if (! $user) {
            abort(404, 'Pengguna tidak ditemukan.');
        }

        return $user;
    }

    private function assertNotSelf(User $actor, User $target): void
    {
        if ($actor->id === $target->id) {
            throw ValidationException::withMessages([
                'user' => ['Anda tidak dapat melakukan aksi ini pada diri sendiri.'],
            ]);
        }
    }

    private function perPage(array $filters): int
    {
        $max = (int) config('social.pagination.max', 50);
        $default = (int) config('social.pagination.per_page', 20);

        return max(1, min($max, (int) ($filters['per_page'] ?? $default)));
    }
}
