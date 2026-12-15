<?php

namespace App\Repositories;

use App\Enums\NotificationChannel;
use App\Models\NotificationPreference;

class NotificationPreferenceRepository
{
    public function getOrCreateForMember(int $memberId): NotificationPreference
    {
        return NotificationPreference::firstOrCreate(
            ['member_id' => $memberId],
            [
                'email_enabled' => true,
                'push_enabled' => true,
                'in_app_enabled' => true,
                'time_zone' => config('notifications.defaults.timezone'),
            ]
        );
    }

    public function resolveChannels(int $memberId, ?array $requestedChannels = null): array
    {
        $preferences = $this->getOrCreateForMember($memberId);

        $enabledChannels = [];
        if ($preferences->in_app_enabled) {
            $enabledChannels[] = NotificationChannel::IN_APP;
        }
        if ($preferences->push_enabled) {
            $enabledChannels[] = NotificationChannel::PUSH;
        }
        if ($preferences->email_enabled) {
            $enabledChannels[] = NotificationChannel::EMAIL;
        }

        if (! $requestedChannels || empty($requestedChannels)) {
            return $enabledChannels;
        }

        return array_values(array_intersect($enabledChannels, $requestedChannels));
    }
}
