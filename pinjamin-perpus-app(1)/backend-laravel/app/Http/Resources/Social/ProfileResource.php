<?php

namespace App\Http\Resources\Social;

use App\Models\User;
use App\Models\UserProfile;
use App\Services\Social\AvatarStorageService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property UserProfile $resource
 */
class ProfileResource extends JsonResource
{
    /**
     * @param  array<string,mixed>  $stats
     * @param  array<string,mixed>  $relationship
     * @param  array<string,bool>  $tabs
     * @param  array<string,mixed>  $capabilities
     * @param  array<string,int>  $counts
     */
    public function __construct(
        UserProfile $profile,
        public User $owner,
        public array $stats = [],
        public array $relationship = [],
        public array $tabs = [],
        public bool $isSelf = false,
        public array $capabilities = [],
        public array $counts = [],
        public int $pendingRequests = 0,
        public int $unread = 0,
    ) {
        parent::__construct($profile);
    }

    /**
     * @return array<string,mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var AvatarStorageService $avatars */
        $avatars = app(AvatarStorageService::class);

        $payload = [
            'user_id' => $this->owner->id,
            'username' => $this->resource->username,
            'display_name' => $this->resource->display_name,
            'bio' => $this->resource->bio,
            'avatar_url' => $avatars->url($this->resource->avatar_path),
            'is_self' => $this->isSelf,
            'profile_visibility' => $this->resource->profile_visibility,
            'relationship' => $this->relationship,
            'stats' => $this->stats,
            'tabs' => $this->tabs,
            'capabilities' => $this->capabilities,
        ];

        if ($this->isSelf) {
            $payload['counts'] = $this->counts;
            $payload['pending_follow_requests'] = $this->pendingRequests;
            $payload['unread_notifications'] = $this->unread;
        }

        return $payload;
    }
}
