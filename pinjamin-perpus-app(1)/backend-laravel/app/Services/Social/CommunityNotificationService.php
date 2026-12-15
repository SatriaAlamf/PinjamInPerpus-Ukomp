<?php

namespace App\Services\Social;

use App\Models\BookComment;
use App\Models\Notification;
use App\Models\NotificationCategoryPreference;
use App\Models\ReadingList;
use App\Models\User;
use App\Models\UserFollow;
use App\Models\UserMute;
use Illuminate\Support\Facades\DB;

/**
 * Notifikasi komunitas user-level (Phase 4).
 *
 * Aturan:
 * - tidak pernah mengirim ke diri sendiri,
 * - menghormati mute (penerima mem-mute aktor) dan blokir dua arah,
 * - menghormati preferensi kategori + channel global,
 * - idempoten lewat `idempotency_key` unik,
 * - `member_id` tetap diisi bila penerima punya baris member (kompatibilitas klien lama).
 */
class CommunityNotificationService
{
    public const CATEGORY = 'community';

    public function __construct(private readonly SocialAccessService $access) {}

    public function follow(User $actor, User $target): void
    {
        $this->notify(
            recipient: $target,
            actor: $actor,
            eventType: 'COMMUNITY_FOLLOW',
            title: 'Pengikut baru',
            message: sprintf('%s mulai mengikuti Anda.', $this->displayName($actor)),
            deepLink: 'pinjamin://profiles/'.$this->username($actor),
            groupKey: 'follow:'.$target->id,
            data: ['actor_username' => $this->username($actor)],
            idempotencyKey: 'community_follow:'.$actor->id.':'.$target->id,
        );
    }

    public function followRequest(User $actor, User $target): void
    {
        $this->notify(
            recipient: $target,
            actor: $actor,
            eventType: 'COMMUNITY_FOLLOW_REQUEST',
            title: 'Permintaan mengikuti',
            message: sprintf('%s meminta untuk mengikuti Anda.', $this->displayName($actor)),
            deepLink: 'pinjamin://profiles/me/followers',
            groupKey: 'follow_request:'.$target->id,
            data: ['actor_username' => $this->username($actor)],
            idempotencyKey: 'community_follow_request:'.$actor->id.':'.$target->id,
        );
    }

    public function followAccepted(User $owner, User $requester): void
    {
        $this->notify(
            recipient: $requester,
            actor: $owner,
            eventType: 'COMMUNITY_FOLLOW_ACCEPTED',
            title: 'Permintaan disetujui',
            message: sprintf('%s menyetujui permintaan mengikuti Anda.', $this->displayName($owner)),
            deepLink: 'pinjamin://profiles/'.$this->username($owner),
            groupKey: null,
            data: ['actor_username' => $this->username($owner)],
            idempotencyKey: 'community_follow_accepted:'.$owner->id.':'.$requester->id,
        );
    }

    public function commentReply(User $actor, BookComment $reply, BookComment $parent): void
    {
        $recipient = User::find($parent->user_id);
        if (! $recipient) {
            return;
        }

        $this->notify(
            recipient: $recipient,
            actor: $actor,
            eventType: 'COMMENT_REPLY',
            title: 'Balasan komentar',
            message: sprintf('%s membalas komentar Anda.', $this->displayName($actor)),
            deepLink: 'pinjamin://books/'.$reply->book_id.'/comments/'.$reply->id,
            groupKey: 'comment:'.$parent->id,
            data: [
                'actor_username' => $this->username($actor),
                'book_id' => $reply->book_id,
                'comment_id' => $reply->id,
            ],
            idempotencyKey: 'comment_reply:'.$reply->id,
        );
    }

    public function commentLike(User $actor, BookComment $comment): void
    {
        $recipient = User::find($comment->user_id);
        if (! $recipient) {
            return;
        }

        $this->notify(
            recipient: $recipient,
            actor: $actor,
            eventType: 'COMMENT_LIKE',
            title: 'Komentar disukai',
            message: sprintf('%s menyukai komentar Anda.', $this->displayName($actor)),
            deepLink: 'pinjamin://books/'.$comment->book_id.'/comments/'.$comment->id,
            groupKey: 'like:'.$comment->id,
            data: [
                'actor_username' => $this->username($actor),
                'book_id' => $comment->book_id,
                'comment_id' => $comment->id,
            ],
            idempotencyKey: 'comment_like:'.$actor->id.':'.$comment->id,
        );
    }

    /**
     * Matriks preferensi kategori (dibuat lazy dengan default).
     *
     * @return array<string,array{in_app:bool,push:bool,email:bool}>
     */
    public function categoryPreferences(User $user): array
    {
        $result = [];

        foreach (NotificationCategoryPreference::CATEGORIES as $category) {
            $row = NotificationCategoryPreference::firstOrCreate(
                ['user_id' => $user->id, 'category' => $category],
                NotificationCategoryPreference::defaults($category),
            );

            // `system` tidak boleh dimatikan untuk in-app (informasi keamanan akun).
            if ($category === 'system' && ! $row->in_app) {
                $row->update(['in_app' => true]);
            }

            $result[$category] = [
                'in_app' => (bool) $row->in_app,
                'push' => (bool) $row->push,
                'email' => (bool) $row->email,
            ];
        }

        return $result;
    }

    /**
     * @param  array<string,array<string,bool>>  $categories
     * @return array<string,array{in_app:bool,push:bool,email:bool}>
     */
    public function updateCategoryPreferences(User $user, array $categories): array
    {
        foreach ($categories as $category => $values) {
            if (! in_array($category, NotificationCategoryPreference::CATEGORIES, true)) {
                continue;
            }

            $row = NotificationCategoryPreference::firstOrCreate(
                ['user_id' => $user->id, 'category' => $category],
                NotificationCategoryPreference::defaults($category),
            );

            $payload = [];
            foreach (['in_app', 'push', 'email'] as $channel) {
                if (array_key_exists($channel, $values)) {
                    $payload[$channel] = (bool) $values[$channel];
                }
            }

            if ($category === 'system') {
                $payload['in_app'] = true;
            }

            if ($payload !== []) {
                $row->update($payload);
            }
        }

        return $this->categoryPreferences($user);
    }

    /**
     * @param  array<string,mixed>  $data
     */
    private function notify(
        User $recipient,
        User $actor,
        string $eventType,
        string $title,
        string $message,
        ?string $deepLink,
        ?string $groupKey,
        array $data,
        string $idempotencyKey
    ): void {        if ($recipient->id === $actor->id) {
            return;
        }

        if ($this->access->isBlocked($recipient, $actor)) {
            return;
        }

        $mutedByRecipient = UserMute::query()
            ->where('muter_id', $recipient->id)
            ->where('muted_id', $actor->id)
            ->exists();

        if ($mutedByRecipient) {
            return;
        }

        if (! $this->channelAllowed($recipient, self::CATEGORY, 'in_app')) {
            return;
        }

        Notification::firstOrCreate(
            ['idempotency_key' => $idempotencyKey],
            [
                'user_id' => $recipient->id,
                'member_id' => $recipient->member?->id,
                'actor_id' => $actor->id,
                'title' => $title,
                'message' => $message,
                'type' => 'community',
                'action' => $this->actionFor($eventType),
                'subject_type' => $this->subjectTypeFor($eventType),
                'subject_id' => $this->subjectIdFor($eventType, $actor, $data),
                'thumbnail_url' => $this->thumbnailFor($data),
                'event_type' => $eventType,
                'category' => self::CATEGORY,
                'group_key' => $groupKey,
                'deep_link' => $deepLink,
                'channel' => 'in_app',
                'delivery_status' => 'sent',
                'sent_at' => now(),
                'is_read' => false,
                'data' => $data,
            ],
        );
    }

    /**
     * Slug aksi mesin untuk kartu notifikasi Android.
     */
    private function actionFor(string $eventType): string
    {
        return match ($eventType) {
            'COMMUNITY_FOLLOW' => 'follow_new',
            'COMMUNITY_FOLLOW_REQUEST' => 'follow_request',
            'COMMUNITY_FOLLOW_ACCEPTED' => 'follow_accepted',
            'COMMENT_REPLY' => 'comment_reply',
            'COMMENT_LIKE' => 'comment_liked',
            default => strtolower($eventType),
        };
    }

    /**
     * Subject kanonik = tujuan deep link.
     */
    private function subjectTypeFor(string $eventType): ?string
    {
        return match ($eventType) {
            'COMMUNITY_FOLLOW', 'COMMUNITY_FOLLOW_REQUEST', 'COMMUNITY_FOLLOW_ACCEPTED' => 'user',
            'COMMENT_REPLY', 'COMMENT_LIKE' => 'book_comment',
            default => null,
        };
    }

    private function subjectIdFor(string $eventType, User $actor, array $data): ?int
    {
        return match ($eventType) {
            'COMMUNITY_FOLLOW', 'COMMUNITY_FOLLOW_REQUEST', 'COMMUNITY_FOLLOW_ACCEPTED' => $actor->id,
            'COMMENT_REPLY', 'COMMENT_LIKE' => isset($data['comment_id']) ? (int) $data['comment_id'] : null,
            default => null,
        };
    }

    /**
     * Cover buku bila notifikasi terkait buku.
     */
    private function thumbnailFor(array $data): ?string
    {
        if (empty($data['book_id'])) {
            return null;
        }

        return DB::table('books')->where('id', (int) $data['book_id'])->value('cover');
    }

    private function channelAllowed(User $user, string $category, string $channel): bool
    {
        $categoryPref = NotificationCategoryPreference::firstOrCreate(
            ['user_id' => $user->id, 'category' => $category],
            NotificationCategoryPreference::defaults($category),
        );

        if (! $categoryPref->{$channel}) {
            return false;
        }

        $global = DB::table('notification_preferences')
            ->where('user_id', $user->id)
            ->first();

        if (! $global) {
            return true;
        }

        $column = $channel.'_enabled';

        return (bool) ($global->{$column} ?? true);
    }

    private function displayName(User $user): string
    {
        return $user->socialProfile?->display_name ?: ($user->name ?: 'Pengguna');
    }

    private function username(User $user): string
    {
        return $user->socialProfile?->username ?: ('user'.$user->id);
    }
}
