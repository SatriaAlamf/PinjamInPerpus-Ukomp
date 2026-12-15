<?php

namespace App\Services;

use App\Models\DeviceToken;
use App\Models\Member;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Firebase Cloud Messaging Service
 *
 * Sends push notifications to Android devices via FCM HTTP v1 API.
 * Uses data-only messages so that onMessageReceived is always called
 * (even when the app is in the background).
 *
 * Configuration (in .env):
 * - FCM_PROJECT_ID: Firebase project ID
 * - FCM_CREDENTIALS_PATH: Path to service account JSON (relative to base_path)
 *   OR
 * - FCM_SERVER_KEY: Legacy server key (fallback for simpler setup)
 *
 * Supports:
 * - Send to single member by FCM token
 * - Send to multiple members (batch)
 * - Send to topic (e.g., "all_members" for broadcast)
 */
class FcmService
{
    private ?string $projectId;

    private ?string $credentialsPath;

    private ?string $serverKey;

    private ?string $lastError = null;

    public function __construct()
    {
        $this->projectId = config('services.fcm.project_id');
        $this->credentialsPath = config('services.fcm.credentials_path');
        $this->serverKey = config('services.fcm.server_key');
    }

    public function getLastError(): ?string
    {
        return $this->lastError;
    }

    /**
     * Send push notification to a specific member.
     * Looks up the member's FCM token and sends a data message.
     */
    public function sendToMember(int $memberId, string $title, string $message, string $type = 'general', ?int $notificationId = null): bool
    {
        $this->lastError = null;

        $member = Member::find($memberId);
        if (! $member) {
            $this->lastError = "Member #{$memberId} tidak ditemukan";

            return false;
        }

        $tokens = DeviceToken::where('member_id', $memberId)
            ->where('is_active', true)
            ->pluck('token')
            ->values()
            ->all();

        if (! empty($member->fcm_token) && ! in_array($member->fcm_token, $tokens, true)) {
            $tokens[] = $member->fcm_token;
        }

        if (empty($tokens)) {
            Log::debug("FCM: No token for member {$memberId}, skipping push");
            $this->lastError = "Token FCM tidak ditemukan untuk member #{$memberId}";

            return false;
        }

        $success = false;
        foreach ($tokens as $token) {
            $sent = $this->sendToToken($token, $title, $message, $type, $memberId, $notificationId);
            $success = $success || $sent;
        }

        return $success;
    }

    /**
     * Send push notification to multiple members.
     */
    public function sendToMembers(array $memberIds, string $title, string $message, string $type = 'general'): int
    {
        $members = Member::whereIn('id', $memberIds)
            ->whereNotNull('fcm_token')
            ->where('fcm_token', '!=', '')
            ->get();

        $successCount = 0;
        foreach ($members as $member) {
            if ($this->sendToToken($member->fcm_token, $title, $message, $type, $member->id)) {
                $successCount++;
            }
        }

        $requestedCount = count($memberIds);
        Log::info("FCM: Sent to {$successCount}/{$members->count()} members (of {$requestedCount} requested)");

        return $successCount;
    }

    /**
     * Send push notification to a Firebase topic.
     * Used for broadcast messages (e.g., topic "all_members").
     */
    public function sendToTopic(string $topic, string $title, string $message, string $type = 'general'): bool
    {
        $this->lastError = null;

        $logoUrl = $this->resolveNotificationLogoUrl();

        $data = [
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'sent_at' => now()->toISOString(),
        ];

        if ($logoUrl) {
            $data['logo_url'] = $logoUrl;
        }

        if ($this->projectId && $this->credentialsPath) {
            return $this->sendViaV1Api(null, $data, $topic);
        } elseif ($this->serverKey) {
            return $this->sendViaLegacyApi(null, $data, $topic);
        }

        Log::warning('FCM: No credentials configured, cannot send push notification');
        $this->lastError = 'Kredensial FCM belum dikonfigurasi (project_id/credentials_path/server_key kosong)';

        return false;
    }

    /**
     * Send a data message to a specific FCM token.
     */
    private function sendToToken(string $token, string $title, string $message, string $type, int $memberId, ?int $notificationId = null): bool
    {
        $this->lastError = null;

        $logoUrl = $this->resolveNotificationLogoUrl();

        $data = [
            'notification_id' => (string) ($notificationId ?? 0),
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'member_id' => (string) $memberId,
            'sent_at' => now()->toISOString(),
        ];

        if ($logoUrl) {
            $data['logo_url'] = $logoUrl;
        }

        if ($this->projectId && $this->credentialsPath) {
            return $this->sendViaV1Api($token, $data);
        } elseif ($this->serverKey) {
            return $this->sendViaLegacyApi($token, $data);
        }

        Log::warning('FCM: No credentials configured, cannot send push notification');
        $this->lastError = 'Kredensial FCM belum dikonfigurasi (project_id/credentials_path/server_key kosong)';

        return false;
    }

    /**
     * Send via FCM HTTP v1 API (recommended).
     * Uses OAuth2 service account authentication.
     */
    private function sendViaV1Api(?string $token = null, array $data = [], ?string $topic = null): bool
    {
        try {
            $accessToken = $this->getAccessToken();
            if (! $accessToken) {
                Log::error('FCM: Failed to get OAuth2 access token');
                $this->lastError = 'Gagal mendapatkan OAuth2 access token FCM';

                return false;
            }

            $url = "https://fcm.googleapis.com/v1/projects/{$this->projectId}/messages:send";

            // Build the message payload
            $messagePayload = [
                'data' => $data,
                // Android-specific config for data messages
                'android' => [
                    'priority' => $this->getAndroidPriority($data['type'] ?? 'general'),
                    'ttl' => '86400s', // 24 hours
                ],
            ];

            // Target: token or topic
            if ($token) {
                $messagePayload['token'] = $token;
            } elseif ($topic) {
                $messagePayload['topic'] = $topic;
            } else {
                Log::error('FCM: No token or topic specified');
                $this->lastError = 'Target FCM tidak valid (token/topic kosong)';

                return false;
            }

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post($url, ['message' => $messagePayload]);

            if ($response->successful()) {
                Log::debug('FCM v1: Message sent successfully', [
                    'target' => $token ? 'token:'.substr($token, 0, 20).'...' : 'topic:'.$topic,
                ]);

                return true;
            }

            $error = $response->json();
            $errorMessage = $error['error']['message'] ?? 'Unknown error';
            Log::warning('FCM v1: Failed to send message', [
                'status' => $response->status(),
                'error' => $errorMessage,
            ]);
            $this->lastError = "FCM v1 HTTP {$response->status()}: {$errorMessage}";

            // Handle invalid/expired token
            if ($response->status() === 404 || $response->status() === 400) {
                $errorCode = $error['error']['details'][0]['errorCode'] ?? '';
                if (in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT'])) {
                    $this->invalidateToken($token);
                }
            }

            return false;
        } catch (\Exception $e) {
            Log::error('FCM v1: Exception sending message', ['error' => $e->getMessage()]);
            $this->lastError = 'FCM v1 exception: '.$e->getMessage();

            return false;
        }
    }

    /**
     * Send via Legacy FCM API (fallback for simpler setup).
     * Uses server key authentication.
     */
    private function sendViaLegacyApi(?string $token = null, array $data = [], ?string $topic = null): bool
    {
        try {
            $url = 'https://fcm.googleapis.com/fcm/send';

            $payload = [
                'data' => $data,
                'priority' => 'high',
            ];

            if ($token) {
                $payload['to'] = $token;
            } elseif ($topic) {
                $payload['to'] = '/topics/'.$topic;
            } else {
                $this->lastError = 'Target FCM legacy tidak valid (token/topic kosong)';

                return false;
            }

            $response = Http::withHeaders([
                'Authorization' => 'key='.$this->serverKey,
            ])->timeout(10)->post($url, $payload);

            if ($response->successful()) {
                $result = $response->json();

                // Check for errors in the response
                if (isset($result['failure']) && $result['failure'] > 0) {
                    $errorInfo = $result['results'][0]['error'] ?? 'Unknown';
                    Log::warning("FCM Legacy: Message failed - {$errorInfo}");
                    $this->lastError = "FCM legacy gagal: {$errorInfo}";

                    if (in_array($errorInfo, ['NotRegistered', 'InvalidRegistration'])) {
                        $this->invalidateToken($token);
                    }

                    return false;
                }

                Log::debug('FCM Legacy: Message sent successfully');

                return true;
            }

            Log::warning('FCM Legacy: HTTP error', ['status' => $response->status()]);
            $this->lastError = "FCM legacy HTTP {$response->status()}";

            return false;
        } catch (\Exception $e) {
            Log::error('FCM Legacy: Exception', ['error' => $e->getMessage()]);
            $this->lastError = 'FCM legacy exception: '.$e->getMessage();

            return false;
        }
    }

    /**
     * Get OAuth2 access token for FCM v1 API using service account credentials.
     */
    private function getAccessToken(): ?string
    {
        try {
            $credentialsFile = base_path($this->credentialsPath);

            if (! file_exists($credentialsFile)) {
                Log::error("FCM: Service account file not found: {$credentialsFile}");

                return null;
            }

            $credentials = new ServiceAccountCredentials(
                'https://www.googleapis.com/auth/firebase.messaging',
                json_decode(file_get_contents($credentialsFile), true)
            );

            $token = $credentials->fetchAuthToken();

            return $token['access_token'] ?? null;
        } catch (\Exception $e) {
            Log::error('FCM: Error getting access token', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /**
     * Invalidate a FCM token that is no longer valid.
     * Removes it from the member record.
     */
    private function invalidateToken(?string $token): void
    {
        if (! $token) {
            return;
        }

        $affected = Member::where('fcm_token', $token)
            ->update(['fcm_token' => null, 'fcm_token_updated_at' => null]);

        DeviceToken::where('token', $token)->update(['is_active' => false]);

        if ($affected > 0) {
            Log::info("FCM: Invalidated token for {$affected} member(s)");
        }
    }

    /**
     * Get Android priority based on notification type.
     */
    private function getAndroidPriority(string $type): string
    {
        return match ($type) {
            'due_reminder', 'fine', 'warning', 'borrow_success', 'return_success',
            'extension_approved', 'extension_rejected', 'loan' => 'high',
            default => 'normal',
        };
    }

    private function resolveNotificationLogoUrl(): ?string
    {
        $configured = config('services.notifications.logo_url');
        if (! empty($configured)) {
            return $configured;
        }

        $appUrl = config('app.url');
        if (empty($appUrl)) {
            return null;
        }

        return rtrim($appUrl, '/').'/storage/notification/push-logo.png';
    }
}
