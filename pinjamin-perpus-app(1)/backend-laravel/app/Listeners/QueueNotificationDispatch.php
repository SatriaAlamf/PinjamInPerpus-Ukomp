<?php

namespace App\Listeners;

use App\Events\NotificationTriggered;
use App\Jobs\DispatchNotificationJob;
use Illuminate\Support\Facades\Log;

class QueueNotificationDispatch
{
    public function handle(NotificationTriggered $event): void
    {
        $mode = config('notifications.dispatch.mode', 'auto');
        $queue = config('notifications.dispatch.queue', 'notifications');

        if ($mode === 'sync' || ($mode === 'auto' && app()->environment('local'))) {
            Log::info('Notifications dispatched synchronously', [
                'member_id' => $event->memberId,
                'event_type' => $event->eventType,
                'mode' => $mode,
            ]);

            DispatchNotificationJob::dispatchSync(
                memberId: $event->memberId,
                eventType: $event->eventType,
                payload: $event->payload,
                channels: $event->channels,
                idempotencyKey: $event->idempotencyKey
            );

            return;
        }

        DispatchNotificationJob::dispatch(
            memberId: $event->memberId,
            eventType: $event->eventType,
            payload: $event->payload,
            channels: $event->channels,
            idempotencyKey: $event->idempotencyKey
        )->onQueue($queue);
    }
}
