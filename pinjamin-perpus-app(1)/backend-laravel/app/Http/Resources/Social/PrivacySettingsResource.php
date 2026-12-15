<?php

namespace App\Http\Resources\Social;

use App\Models\UserPrivacySettings;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property UserPrivacySettings $resource
 */
class PrivacySettingsResource extends JsonResource
{
    /**
     * @return array<string,mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'profile_visibility' => $this->resource->user?->socialProfile?->profile_visibility ?? 'public',
            'collection_visibility' => $this->resource->collection_visibility,
            'ratings_visibility' => $this->resource->ratings_visibility,
            'followers_list_visibility' => $this->resource->followers_list_visibility,
            'following_list_visibility' => $this->resource->following_list_visibility,
            'lists_default_visibility' => $this->resource->lists_default_visibility,
            'allow_mentions' => (bool) $this->resource->allow_mentions,
            'hide_from_search' => (bool) $this->resource->hide_from_search,
        ];
    }
}
