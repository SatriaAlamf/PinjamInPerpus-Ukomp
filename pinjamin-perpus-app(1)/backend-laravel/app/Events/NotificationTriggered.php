<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class NotificationTriggered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public int $memberId,
        public string $eventType,
        public array $payload = [],
        public ?array $channels = null,
        public ?string $idempotencyKey = null
    ) {
    }
}
