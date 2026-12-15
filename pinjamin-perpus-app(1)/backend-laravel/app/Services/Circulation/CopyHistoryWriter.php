<?php

namespace App\Services\Circulation;

use App\Enums\CopyEventType;
use App\Models\BookCopy;
use App\Models\BookCopyEvent;
use Illuminate\Support\Facades\Auth;

/**
 * Satu-satunya pintu penulisan book_copy_events (R-ST03, RH-01).
 *
 * Append-only: tidak ada update/delete. Metadata fleksibel (array).
 */
class CopyHistoryWriter
{
    /**
     * @param  array<string,mixed>  $attributes
     */
    public function write(
        BookCopy $copy,
        CopyEventType|string $eventType,
        array $attributes = []
    ): BookCopyEvent {
        $event = $eventType instanceof CopyEventType ? $eventType->value : $eventType;

        $user = Auth::user();
        $actorId = $attributes['actor_id'] ?? $user?->id;
        $actorRole = $attributes['actor_role'] ?? $user?->role;

        return BookCopyEvent::create([
            'book_copy_id' => $copy->id,
            'event_type' => $event,
            'from_status' => $attributes['from_status'] ?? null,
            'to_status' => $attributes['to_status'] ?? null,
            'from_condition' => $attributes['from_condition'] ?? null,
            'to_condition' => $attributes['to_condition'] ?? null,
            'old_location_id' => $attributes['old_location_id'] ?? null,
            'new_location_id' => $attributes['new_location_id'] ?? null,
            'actor_id' => $actorId,
            'actor_role' => $actorRole,
            'reason' => $attributes['reason'] ?? null,
            'metadata' => $attributes['metadata'] ?? null,
            'ip_address' => $attributes['ip_address'] ?? $this->clientIp(),
            'created_at' => $attributes['created_at'] ?? now(),
        ]);
    }

    private function clientIp(): ?string
    {
        if (app()->runningInConsole()) {
            return null;
        }

        return request()->ip();
    }
}
