<?php

namespace App\Policies;

use App\Models\User;
use App\Models\UserProfile;
use App\Services\Social\SocialAccessService;

class UserProfilePolicy
{
    public function view(?User $viewer, UserProfile $profile): bool
    {
        $owner = $profile->user;

        if (! $owner) {
            return false;
        }

        return app(SocialAccessService::class)->canViewProfile($viewer, $owner);
    }

    public function update(User $viewer, UserProfile $profile): bool
    {
        return $viewer->id === $profile->user_id;
    }
}
