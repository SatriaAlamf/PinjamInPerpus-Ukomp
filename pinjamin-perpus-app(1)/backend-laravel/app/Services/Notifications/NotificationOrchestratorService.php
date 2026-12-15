<?php

namespace App\Services\Notifications;

use App\Enums\NotificationChannel;
use App\Enums\NotificationEventType;
use App\Mail\LibraryEventNotificationMail;
use App\Models\Member;
use App\Models\Notification;
use App\Models\NotificationLog;
use App\Repositories\NotificationPreferenceRepository;
use App\Services\FcmService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificationOrchestratorService
{
    public function __construct(
        private readonly NotificationPreferenceRepository $preferenceRepository,
        private readonly NotificationContentBuilder $contentBuilder,
        private readonly NotificationRateLimiterService $rateLimiter,
        private readonly FcmService $fcmService
    ) {}

    /**
     * Slug aksi mesin untuk kartu notifikasi Android.
     */
    private function actionFor(string $eventType): string
    {
        return match ($eventType) {
            NotificationEventType::BOOK_BORROWED,
            NotificationEventType::BORROWING_APPROVED => 'borrowed',
            NotificationEventType::BOOK_DUE_REMINDER => 'due_soon',
            NotificationEventType::BOOK_OVERDUE => 'overdue',
            NotificationEventType::BOOK_RETURNED => 'returned',
            NotificationEventType::BOOK_AVAILABLE => 'reservation_available',
            NotificationEventType::BORROWING_REJECTED => 'rejected',
            default => strtolower($eventType),
        };
    }

    /**
     * Subject kanonik = target deep link (peminjaman > buku).
     */
    private function subjectTypeFor(array $payload): ?string
    {
        if (! empty($payload['borrowing_id'])) {
            return 'borrowing';
        }

        if (! empty($payload['book_id'])) {
            return 'book';
        }

        return null;
    }

    private function subjectIdFor(array $payload): ?int
    {
        if (! empty($payload['borrowing_id'])) {
            return (int) $payload['borrowing_id'];
        }

        if (! empty($payload['book_id'])) {
            return (int) $payload['book_id'];
        }

        return null;
    }

    /**
     * Cover buku bila payload membawa book_id.
     */
    private function thumbnailFor(array $payload): ?string
    {
        if (empty($payload['book_id'])) {
            return null;
        }

        $book = \App\Models\Book::query()->find((int) $payload['book_id']);

        return $book?->cover;
    }

    /**
     * Deep link kanonik: peminjaman > buku. Android memetakan
     * pinjamin://borrowing/{id} ke tab Riwayat (detail transaksi).
     */
    private function deepLinkFor(array $payload): ?string
    {
        if (! empty($payload['borrowing_id'])) {
            return 'pinjamin://borrowing/'.(int) $payload['borrowing_id'];
        }

        if (! empty($payload['book_id'])) {
            return 'pinjamin://book/'.(int) $payload['book_id'];
        }

        return null;
    }

    public function dispatch(
        int $memberId,
        string $eventType,
        array $payload = [],
        ?array $requestedChannels = null,
        ?string $idempotencyKey = null
    ): void {
        $member = Member::find($memberId);
        if (! $member) {
            return;
        }

        $scopeId = (string) ($payload['borrowing_id'] ?? $payload['book_id'] ?? 'general');
        if (! $this->rateLimiter->shouldSend($memberId, $eventType, $scopeId)) {
            return;
        }

        $channels = $this->preferenceRepository->resolveChannels($memberId, $requestedChannels);
        if (empty($channels)) {
            return;
        }

        $content = $this->contentBuilder->build($member, $eventType, $payload);
        $notificationType = config("notifications.event_type_map.{$eventType}", 'general');

        $notification = Notification::create([
            'member_id' => $memberId,
            'user_id' => $member->user_id,
            'category' => 'library',
            'action' => $this->actionFor($eventType),
            'subject_type' => $this->subjectTypeFor($payload),
            'subject_id' => $this->subjectIdFor($payload),
            'thumbnail_url' => $this->thumbnailFor($payload),
            'deep_link' => $this->deepLinkFor($payload),
            'title' => $content['title'],
            'message' => $content['message'],
            'type' => $notificationType,
            'data' => $payload,
            'event_type' => $eventType,
            'channel' => implode(',', $channels),
            'delivery_status' => 'pending',
            'idempotency_key' => $idempotencyKey,
        ]);

        $results = [];
        foreach ($channels as $channel) {
            $results[$channel] = $this->sendByChannel(
                channel: $channel,
                member: $member,
                eventType: $eventType,
                content: $content,
                payload: $payload,
                notificationId: $notification->id
            );
        }

        $successCount = count(array_filter($results));
        $notification->update([
            'delivery_status' => $successCount > 0 ? 'sent' : 'failed',
            'sent_at' => $successCount > 0 ? now() : null,
            'failed_at' => $successCount === 0 ? now() : null,
            'error_message' => $successCount > 0 ? null : 'Semua channel gagal dikirim',
        ]);

        if ($successCount === 0) {
            throw new \RuntimeException("Notification delivery failed for member #{$memberId}, event {$eventType}");
        }
    }

    private function sendByChannel(
        string $channel,
        Member $member,
        string $eventType,
        array $content,
        array $payload,
        int $notificationId
    ): bool {
        try {
            $errorMessage = null;
            $ok = match ($channel) {
                NotificationChannel::IN_APP => true,
                NotificationChannel::PUSH => $this->fcmService->sendToMember(
                    memberId: $member->id,
                    title: $content['title'],
                    message: $content['message'],
                    type: config("notifications.event_type_map.{$eventType}", 'general'),
                    notificationId: $notificationId
                ),
                NotificationChannel::EMAIL => $this->sendEmail($member, $eventType, $content, $payload),
                default => false,
            };

            if (! $ok && $channel === NotificationChannel::PUSH) {
                $errorMessage = $this->fcmService->getLastError() ?? 'Pengiriman push gagal tanpa detail';            }

            $this->logDelivery($notificationId, $member->id, $eventType, $channel, $ok ? 'sent' : 'failed', $errorMessage);

            return $ok;
        } catch (\Throwable $e) {
            $this->logDelivery($notificationId, $member->id, $eventType, $channel, 'failed', $e->getMessage());
            Log::warning('Notification channel failed', [
                'member_id' => $member->id,
                'event_type' => $eventType,
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function sendEmail(Member $member, string $eventType, array $content, array $payload): bool
    {
        if (empty($member->email)) {
            return false;
        }

        Mail::to($member->email)->send(new LibraryEventNotificationMail(
            member: $member,
            subjectLine: $content['email_subject'],
            title: $content['title'],
            bodyMessage: $content['message'],
            eventType: $eventType,
            payload: $payload
        ));

        return true;
    }

    private function logDelivery(
        int $notificationId,
        int $memberId,
        string $eventType,
        string $channel,
        string $status,
        ?string $errorMessage = null
    ): void {
        NotificationLog::create([
            'notification_id' => $notificationId,
            'member_id' => $memberId,
            'event_type' => $eventType,
            'channel' => $channel,
            'status' => $status,
            'attempt' => 1,
            'error_message' => $errorMessage,
            'sent_at' => now(),
        ]);
    }
}
