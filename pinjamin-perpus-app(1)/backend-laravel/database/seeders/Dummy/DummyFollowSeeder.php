<?php

namespace Database\Seeders\Dummy;

use App\Models\FollowRequest;
use App\Models\User;
use App\Models\UserFollow;
use App\Models\UserProfile;
use App\Services\Social\FollowService;
use Database\Seeders\Dummy\Concerns\UsesDummyData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/**
 * Jaringan follow/follower antar member dummy.
 *
 * Relasi dibangun berbasis kemiripan persona + akun populer, memakai
 * FollowService agar counter profil, notifikasi, dan permintaan follow
 * (akun privat) tetap konsisten.
 */
class DummyFollowSeeder extends Seeder
{
    use UsesDummyData;

    public function run(): void
    {
        mt_srand(424242);

        $members = $this->dummyMembers();
        if ($members->isEmpty()) {
            return;
        }

        /** @var FollowService $follows */
        $follows = app(FollowService::class);

        $clusters = $members->groupBy(fn (User $u) => $this->personaOf($u));
        $popular = $members
            ->sortByDesc(fn (User $u) => ((int) $this->personaConfig($u)['followers'] * 10) + mt_rand(0, 5))
            ->take(12)
            ->pluck('id')
            ->all();

        foreach ($members as $user) {
            $persona = $this->personaOf($user);
            $config = $this->personaConfig($user);

            $targets = match ($persona) {
                'sosialita' => mt_rand(8, 14),
                'reviewer', 'diskusionis', 'kurator' => mt_rand(5, 9),
                'pasif' => mt_rand(0, 1),
                default => mt_rand(1, 6),
            };

            if ($targets === 0) {
                continue;
            }

            $pool = collect();

            // 70% dari klaster persona yang sama.
            $same = $clusters->get($persona, collect())->where('id', '!=', $user->id);
            if ($same->isNotEmpty()) {
                $pool = $pool->merge($same->shuffle()->take(max(1, (int) ceil($targets * 0.7))));
            }

            // Sisanya akun populer + acak, supaya jaringan tidak menutup.
            $pool = $pool->merge($members->whereIn('id', collect($popular)->shuffle()->take(2)->all()));
            $pool = $pool->merge($members->where('id', '!=', $user->id)->shuffle()->take($targets));

            foreach ($pool->unique('id')->take($targets) as $target) {
                if ($target->id === $user->id) {
                    continue;
                }

                try {
                    $follows->follow($user, $target);
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        // Sebagian permintaan follow ke akun privat diterima pemiliknya.
        $requests = FollowRequest::query()->where('status', 'pending')->get();
        foreach ($requests as $request) {
            if (! $this->chance(45)) {
                continue;
            }

            $owner = User::find($request->target_id);
            if ($owner === null) {
                continue;
            }

            try {
                $follows->accept($owner, $request);
            } catch (\Throwable) {
                continue;
            }
        }

        // Sinkronkan ulang counter dari relasi nyata (idempoten).
        foreach ($members as $user) {
            UserProfile::query()->where('user_id', $user->id)->update([
                'followers_count' => UserFollow::query()->where('following_id', $user->id)->count(),
                'following_count' => UserFollow::query()->where('follower_id', $user->id)->count(),
            ]);
        }
    }
}
