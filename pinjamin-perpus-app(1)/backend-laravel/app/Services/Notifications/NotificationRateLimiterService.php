<?php

namespace App\Services\Notifications;

use Illuminate\Support\Facades\Cache;

class NotificationRateLimiterService
{
    public function shouldSend(int $memberId, string $eventType, ?string $scopeId = null): bool
    {
        $minutes = config("notifications.rate_limit.{$eventType}", 5);
        $bucket = $scopeId ? $scopeId : 'general';
        $cacheKey = "notif-rate:{$memberId}:{$eventType}:{$bucket}";

        return Cache::add($cacheKey, now()->toISOString(), now()->addMinutes($minutes));
    }
}
