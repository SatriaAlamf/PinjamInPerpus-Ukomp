<?php

namespace App\Services\Social;

use App\Models\User;
use App\Models\UserRestriction;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Restriksi efektif pengguna (S-03). Dipakai untuk menahan komentar/interaksi.
 */
class RestrictionService
{
    /**
     * @param  array<int,string>  $types
     */
    public function active(User $user, array $types = []): ?UserRestriction
    {
        return UserRestriction::query()
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->whereNull('revoked_at')
            ->where(function ($query) {
                $query->whereNull('ends_at')->orWhere('ends_at', '>', now());
            })
            ->when($types !== [], fn ($query) => $query->whereIn('type', $types))
            ->orderByDesc('starts_at')
            ->first();
    }

    /**
     * @param  array<int,string>  $types
     */
    public function assertAllowed(User $user, array $types, string $message): void
    {
        $restriction = $this->active($user, $types);

        if (! $restriction) {
            return;
        }

        throw new HttpException(
            403,
            $message,
            null,
            ['X-Restriction-Ends-At' => (string) optional($restriction->ends_at)->toISOString()],
        );
    }

    /**
     * @return array<int,array<string,mixed>>
     */
    public function listFor(User $user): array
    {
        return UserRestriction::query()
            ->where('user_id', $user->id)
            ->orderByDesc('starts_at')
            ->get()
            ->map(fn (UserRestriction $restriction) => [
                'type' => $restriction->type,
                'reason_code' => $restriction->reason_code,
                'moderation_action_id' => $restriction->moderation_action_id,
                'starts_at' => optional($restriction->starts_at)->toISOString(),
                'ends_at' => optional($restriction->ends_at)->toISOString(),
                'is_active' => (bool) $restriction->is_active
                    && $restriction->revoked_at === null
                    && ($restriction->ends_at === null || $restriction->ends_at->isFuture()),
                'appealable' => $restriction->moderation_action_id !== null,
            ])
            ->values()
            ->all();
    }
}
