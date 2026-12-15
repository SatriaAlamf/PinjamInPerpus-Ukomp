<?php

namespace App\Services;

use Google\Auth\AccessToken;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class GoogleTokenVerifier
{
    /**
     * Verify Google ID token and extract claims.
     *
     * @return array|null Returns claims array on success, or null on failure.
     */
    public function verify(string $idToken): ?array
    {
        $clientId = config('services.google.client_id');

        // 1. Primary: Cryptographic JWT verification via google/auth library
        try {
            $verifier = new AccessToken;
            $options = [
                'throwException' => true,
            ];

            if (! empty($clientId)) {
                $options['audience'] = $clientId;
            }

            $payload = $verifier->verify($idToken, $options);

            if (is_array($payload) && ! empty($payload['sub']) && ! empty($payload['email'])) {
                return $payload;
            }
        } catch (Throwable $e) {
            Log::warning('GoogleTokenVerifier offline verification failed, attempting tokeninfo fallback', [
                'error' => $e->getMessage(),
            ]);
        }

        // 2. Secondary: Fallback to tokeninfo endpoint
        try {
            $response = Http::timeout(8)->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $idToken,
            ]);

            if ($response->successful()) {
                $data = $response->json();
                if (! empty($data['sub']) && ! empty($data['email'])) {
                    if (! empty($clientId) && isset($data['aud']) && $data['aud'] !== $clientId) {
                        Log::warning('GoogleTokenVerifier audience mismatch', [
                            'expected' => $clientId,
                            'received' => $data['aud'] ?? null,
                        ]);

                        return null;
                    }

                    return $data;
                }
            }
        } catch (Throwable $e) {
            Log::error('GoogleTokenVerifier tokeninfo fallback also failed', [
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }
}
