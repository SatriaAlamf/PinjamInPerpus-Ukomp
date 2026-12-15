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
        'user_id',
        'member_id',
        'actor_id',
        'category',
        'group_key',
        'deep_link',
        'title',
        'message',
        'type',
        'action',
        'subject_type',
        'subject_id',
        'thumbnail_url',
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
     * Pemilik kanonik baru (Phase 4). Guest punya user tanpa member.
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Pengguna pemicu notifikasi (avatar + nama pada kartu).
     */
    public function actor()
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /**
     * Get the member this notification belongs to (legacy)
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
     * @param  bool  $sendPush  Whether to send FCM push notification (default: true)
     * @param  string|null  $idempotencyKey  Kunci unik agar job berulang tidak
     *                                      mengirim notifikasi yang sama dua kali.
     */
    public static function createForMember(
        int $memberId,
        string $title,
        string $message,
        string $type,
        ?array $data = null,
        bool $sendPush = true,
        ?string $idempotencyKey = null
    ): self {
        $notification = self::create([
            'member_id' => $memberId,
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'event_type' => null,
            'channel' => 'in_app,push',
            'delivery_status' => 'pending',
            'idempotency_key' => $idempotencyKey,
            'data' => $data,
        ]);

        // Send FCM push notification asynchronously
        if ($sendPush) {
            try {
                $fcmService = new FcmService;
                $fcmService->sendToMember($memberId, $title, $message, $type, $notification->id);
            } catch (\Exception $e) {
                Log::warning('FCM push failed for notification #'.$notification->id.': '.$e->getMessage());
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
