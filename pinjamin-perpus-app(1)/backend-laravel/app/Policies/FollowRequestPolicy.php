<?php

namespace App\Policies;

use App\Models\FollowRequest;
use App\Models\User;

class FollowRequestPolicy
{
    public function respond(User $viewer, FollowRequest $request): bool
    {
        return $request->target_id === $viewer->id;
    }

    public function cancel(User $viewer, FollowRequest $request): bool
    {
        return $request->requester_id === $viewer->id;
    }
}
