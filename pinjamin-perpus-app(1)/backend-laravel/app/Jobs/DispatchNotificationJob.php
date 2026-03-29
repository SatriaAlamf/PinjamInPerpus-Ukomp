<?php

namespace App\Jobs;

use App\Services\Notifications\NotificationOrchestratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DispatchNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 1800];

    public function __construct(
        public int $memberId,
        public string $eventType,
        public array $payload = [],
        public ?array $channels = null,
        public ?string $idempotencyKey = null
    ) {
    }

    public function handle(NotificationOrchestratorService $orchestrator): void
    {
        $orchestrator->dispatch(
            memberId: $this->memberId,
            eventType: $this->eventType,
            payload: $this->payload,
            requestedChannels: $this->channels,
            idempotencyKey: $this->idempotencyKey
        );
    }
}
