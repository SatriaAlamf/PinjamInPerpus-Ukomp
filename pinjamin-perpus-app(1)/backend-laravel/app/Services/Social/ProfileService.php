<?php

namespace App\Services\Social;

use App\Models\Borrowing;
use App\Models\User;
use App\Models\UserPrivacySettings;
use App\Models\UserProfile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class ProfileService
{
    public function __construct(
        private readonly UsernameService $usernames,
    ) {}

    /**
     * Pastikan profil + privacy settings ada (idempoten, aman race).
     */
    public function ensureFor(User $user): UserProfile
    {
        $user->loadMissing('socialProfile', 'privacySettings');

        if ($user->socialProfile && $user->privacySettings) {
            return $user->socialProfile;
        }

        return DB::transaction(function () use ($user) {
            $profile = UserProfile::where('user_id', $user->id)->first();

            if (! $profile) {
                $username = $this->usernames->generateFrom($user->name ?: $user->email);

                try {
                    $profile = UserProfile::create([
                        'user_id' => $user->id,
                        'username' => $username,
                        'display_name' => mb_substr(trim((string) $user->name) ?: 'Pembaca', 0, 60),
                        'profile_visibility' => 'public',
                    ]);
                } catch (QueryException $e) {
                    // Race: baris dibuat request lain.
                    $profile = UserProfile::where('user_id', $user->id)->first();
                    if (! $profile) {
                        throw $e;
                    }
                }
            }

            UserPrivacySettings::firstOrCreate(
                ['user_id' => $user->id],
                UserPrivacySettings::defaults(),
            );

            $user->unsetRelation('socialProfile')->unsetRelation('privacySettings');

            return $profile;
        });
    }

    /**
     * @param  array{display_name?:string,bio?:?string}  $data
     */
    public function update(User $user, array $data): UserProfile
    {
        $profile = $this->ensureFor($user);

        $profile->update(array_filter([
            'display_name' => array_key_exists('display_name', $data) ? trim((string) $data['display_name']) : null,
            'bio' => array_key_exists('bio', $data) ? $data['bio'] : null,
        ], fn ($value, $key) => array_key_exists($key, $data), ARRAY_FILTER_USE_BOTH));

        return $profile->refresh();
    }

    public function privacy(User $user): UserPrivacySettings
    {
        return UserPrivacySettings::firstOrCreate(
            ['user_id' => $user->id],
            UserPrivacySettings::defaults(),
        );
    }

    /**
     * @param  array<string,mixed>  $data
     */
    public function updatePrivacy(User $user, array $data): UserPrivacySettings
    {
        $settings = $this->privacy($user);

        $allowed = [
            'collection_visibility',
            'ratings_visibility',
            'followers_list_visibility',
            'following_list_visibility',
            'lists_default_visibility',
            'allow_mentions',
            'hide_from_search',
        ];

        $payload = array_intersect_key($data, array_flip($allowed));

        if ($payload !== []) {
            $payload['privacy_epoch'] = $settings->privacy_epoch + 1;
            $settings->update($payload);
        }

        return $settings->refresh();
    }

    /**
     * Statistik profil. Hanya agregat; tidak pernah detail pinjaman.
     *
     * @return array{books_read:int,followers:int,following:int,lists:int,borrow_count:int}
     */
    public function stats(User $owner): array
    {
        $profile = $this->ensureFor($owner);

        $borrowCount = Borrowing::query()
            ->whereHas('member', fn ($q) => $q->where('user_id', $owner->id))
            ->whereIn('status', ['active', 'overdue', 'waiting_return', 'returned'])
            ->count();

        return [
            'books_read' => (int) $profile->books_read_count,
            'followers' => (int) $profile->followers_count,
            'following' => (int) $profile->following_count,
            'lists' => (int) $profile->lists_count,
            'borrow_count' => $borrowCount,
        ];
    }

    /**
     * @return array{overview:bool,books:bool,lists:bool,ratings:bool}
     */
    public function tabAccess(User $owner, ?User $viewer, UserPrivacySettings $settings): array
    {
        $isOwner = $viewer !== null && $viewer->id === $owner->id;

        // Tab Books/Lists/Ratings baru aktif pada Phase 2/3.
        return [
            'overview' => true,
            'books' => $isOwner || $this->tabVisible($settings->collection_visibility, $owner, $viewer),
            'lists' => $isOwner || $this->tabVisible($settings->lists_default_visibility, $owner, $viewer),
            'ratings' => $isOwner || $this->tabVisible($settings->ratings_visibility, $owner, $viewer),
        ];
    }

    private function tabVisible(string $visibility, User $owner, ?User $viewer): bool
    {
        return app(SocialAccessService::class)->canViewContent($viewer, $visibility, $owner);
    }
}
