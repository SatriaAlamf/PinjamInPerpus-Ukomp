<?php

namespace App\Services;

use App\Models\Member;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Google\Auth\Credentials\ServiceAccountCredentials;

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

    public function __construct()
    {
        $this->projectId = config('services.fcm.project_id');
        $this->credentialsPath = config('services.fcm.credentials_path');
        $this->serverKey = config('services.fcm.server_key');
    }

    /**
     * Send push notification to a specific member.
     * Looks up the member's FCM token and sends a data message.
     */
    public function sendToMember(int $memberId, string $title, string $message, string $type = 'general', ?int $notificationId = null): bool
    {
        $member = Member::find($memberId);

        if (!$member || empty($member->fcm_token)) {
            Log::debug("FCM: No token for member {$memberId}, skipping push");
            return false;
        }

        return $this->sendToToken($member->fcm_token, $title, $message, $type, $memberId, $notificationId);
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

        Log::info("FCM: Sent to {$successCount}/{$members->count()} members (of {$memberIds} requested)");
        return $successCount;
    }

    /**
     * Send push notification to a Firebase topic.
     * Used for broadcast messages (e.g., topic "all_members").
     */
    public function sendToTopic(string $topic, string $title, string $message, string $type = 'general'): bool
    {
        $data = [
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'sent_at' => now()->toISOString(),
        ];

        if ($this->projectId && $this->credentialsPath) {
            return $this->sendViaV1Api(null, $data, $topic);
        } elseif ($this->serverKey) {
            return $this->sendViaLegacyApi(null, $data, $topic);
        }

        Log::warning('FCM: No credentials configured, cannot send push notification');
        return false;
    }

    /**
     * Send a data message to a specific FCM token.
     */
    private function sendToToken(string $token, string $title, string $message, string $type, int $memberId, ?int $notificationId = null): bool
    {
        $data = [
            'notification_id' => (string) ($notificationId ?? 0),
            'title' => $title,
            'message' => $message,
            'type' => $type,
            'member_id' => (string) $memberId,
            'sent_at' => now()->toISOString(),
        ];

        if ($this->projectId && $this->credentialsPath) {
            return $this->sendViaV1Api($token, $data);
        } elseif ($this->serverKey) {
            return $this->sendViaLegacyApi($token, $data);
        }

        Log::warning('FCM: No credentials configured, cannot send push notification');
        return false;
    }

    /**
     * Send via FCM HTTP v1 API (recommended).
     * Uses OAuth2 service account authentication.
     */
    private function sendViaV1Api(string $token = null, array $data = [], string $topic = null): bool
    {
        try {
            $accessToken = $this->getAccessToken();
            if (!$accessToken) {
                Log::error('FCM: Failed to get OAuth2 access token');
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
                return false;
            }

            $response = Http::withToken($accessToken)
                ->timeout(10)
                ->post($url, ['message' => $messagePayload]);

            if ($response->successful()) {
                Log::debug('FCM v1: Message sent successfully', [
                    'target' => $token ? 'token:' . substr($token, 0, 20) . '...' : 'topic:' . $topic,
                ]);
                return true;
            }

            $error = $response->json();
            Log::warning('FCM v1: Failed to send message', [
                'status' => $response->status(),
                'error' => $error['error']['message'] ?? 'Unknown error',
            ]);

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
            return false;
        }
    }

    /**
     * Send via Legacy FCM API (fallback for simpler setup).
     * Uses server key authentication.
     */
    private function sendViaLegacyApi(string $token = null, array $data = [], string $topic = null): bool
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
                $payload['to'] = '/topics/' . $topic;
            } else {
                return false;
            }

            $response = Http::withHeaders([
                'Authorization' => 'key=' . $this->serverKey,
            ])->timeout(10)->post($url, $payload);

            if ($response->successful()) {
                $result = $response->json();

                // Check for errors in the response
                if (isset($result['failure']) && $result['failure'] > 0) {
                    $errorInfo = $result['results'][0]['error'] ?? 'Unknown';
                    Log::warning("FCM Legacy: Message failed - {$errorInfo}");

                    if (in_array($errorInfo, ['NotRegistered', 'InvalidRegistration'])) {
                        $this->invalidateToken($token);
                    }
                    return false;
                }

                Log::debug('FCM Legacy: Message sent successfully');
                return true;
            }

            Log::warning('FCM Legacy: HTTP error', ['status' => $response->status()]);
            return false;
        } catch (\Exception $e) {
            Log::error('FCM Legacy: Exception', ['error' => $e->getMessage()]);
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

            if (!file_exists($credentialsFile)) {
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
        if (!$token) return;

        $affected = Member::where('fcm_token', $token)
            ->update(['fcm_token' => null, 'fcm_token_updated_at' => null]);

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
}
