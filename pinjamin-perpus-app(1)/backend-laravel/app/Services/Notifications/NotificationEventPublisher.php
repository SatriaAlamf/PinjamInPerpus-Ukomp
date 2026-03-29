<?php

namespace App\Services\Notifications;

use App\Events\NotificationTriggered;

class NotificationEventPublisher
{
    public function publish(
        int $memberId,
        string $eventType,
        array $payload = [],
        ?array $channels = null,
        ?string $idempotencyKey = null
    ): void {
        event(new NotificationTriggered(
            $memberId,
            $eventType,
            $payload,
            $channels,
            $idempotencyKey
        ));
    }
}
