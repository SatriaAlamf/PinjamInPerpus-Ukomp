<?php

namespace App\Models;

use App\Services\FcmService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;

class Notification extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'member_id',
        'title',
        'message',
        'type',
        'event_type',
        'channel',
        'delivery_status',
        'sent_at',
        'failed_at',
        'error_message',
        'idempotency_key',
        'is_read',
        'data',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'data' => 'array',
            'sent_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * Get the member this notification belongs to
     */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Scope for unread notifications
     */
    public function scopeUnread($query)
    {
        return $query->where('is_read', false);
    }

    /**
     * Scope for read notifications
     */
    public function scopeRead($query)
    {
        return $query->where('is_read', true);
    }

    /**
     * Create notification helper — also sends FCM push notification.
     *
     * @param int $memberId
     * @param string $title
     * @param string $message
     * @param string $type
     * @param array|null $data
     * @param bool $sendPush Whether to send FCM push notification (default: true)
     * @return self
     */
    public static function createForMember(
        int $memberId,
        string $title,
        string $message,
        string $type,
        ?array $data = null,
        bool $sendPush = true
    ): self {
        $notification = self::create([
            'member_id' => $memberId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'event_type' => null,
            'channel' => 'in_app,push',
            'delivery_status' => 'pending',
            'data' => $data,
        ]);

        // Send FCM push notification asynchronously
        if ($sendPush) {
            try {
                $fcmService = new FcmService();
                $fcmService->sendToMember($memberId, $title, $message, $type, $notification->id);
            } catch (\Exception $e) {
                Log::warning('FCM push failed for notification #' . $notification->id . ': ' . $e->getMessage());
                // Don't fail the notification creation if FCM fails
            }
        }

        $notification->update([
            'delivery_status' => 'sent',
            'sent_at' => now(),
        ]);

        return $notification;
    }
}
