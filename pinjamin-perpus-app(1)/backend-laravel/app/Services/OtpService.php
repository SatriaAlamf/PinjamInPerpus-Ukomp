<?php

namespace App\Services;

use App\Models\OtpCode;
use Illuminate\Support\Facades\DB;

class OtpService
{
    /**
     * Generate fresh 6-digit OTP and store HMAC-SHA256 hash.
     */
    public function generate(string $email, string $purpose, ?int $userId = null): array
    {
        $normalizedEmail = strtolower(trim($email));

        return DB::transaction(function () use ($normalizedEmail, $purpose, $userId) {
            // Invalidate any active OTPs for this email and purpose
            OtpCode::where('email', $normalizedEmail)
                ->where('purpose', $purpose)
                ->whereNull('verified_at')
                ->where('expires_at', '>', now())
                ->update(['expires_at' => now()]);

            // Cryptographically secure 6-digit number
            $otp = (string) random_int(100000, 999999);
            $otpHash = hash_hmac('sha256', $otp, (string) config('app.key'));

            $otpRecord = OtpCode::create([
                'user_id' => $userId,
                'email' => $normalizedEmail,
                'otp_hash' => $otpHash,
                'purpose' => $purpose,
                'attempts' => 0,
                'max_attempts' => 5,
                'resend_available_at' => now()->addSeconds(60),
                'expires_at' => now()->addMinutes(5),
            ]);

            return [
                'code' => $otp,
                'model' => $otpRecord,
            ];
        });
    }

    /**
     * Check if cooldown has elapsed for resending.
     * Returns remaining seconds or 0 if allowed.
     */
    public function getResendCooldown(string $email, string $purpose): int
    {
        $normalizedEmail = strtolower(trim($email));
        $latest = OtpCode::where('email', $normalizedEmail)
            ->where('purpose', $purpose)
            ->latest('id')
            ->first();

        if ($latest && now()->isBefore($latest->resend_available_at)) {
            return now()->diffInSeconds($latest->resend_available_at);
        }

        return 0;
    }

    /**
     * Verify provided OTP against latest unexpired record.
     */
    public function verify(string $email, string $otp, string $purpose): array
    {
        $normalizedEmail = strtolower(trim($email));

        $latest = OtpCode::where('email', $normalizedEmail)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $latest) {
            return [
                'success' => false,
                'status' => 'not_found',
                'message' => 'Kode OTP tidak ditemukan atau sudah digunakan. Silakan minta kode baru.',
            ];
        }

        if ($latest->isExpired()) {
            return [
                'success' => false,
                'status' => 'expired',
                'message' => 'Kode OTP telah kedaluwarsa. Silakan minta kode baru.',
            ];
        }

        if ($latest->isMaxAttemptsReached()) {
            $latest->update(['expires_at' => now()]);

            return [
                'success' => false,
                'status' => 'max_attempts',
                'message' => 'Terlalu banyak percobaan salah. Kode ini telah dihanguskan, silakan minta kode baru.',
            ];
        }

        $expectedHash = hash_hmac('sha256', trim($otp), (string) config('app.key'));

        if (! hash_equals($latest->otp_hash, $expectedHash)) {
            $latest->increment('attempts');
            $remaining = max(0, $latest->max_attempts - $latest->attempts);

            if ($remaining === 0) {
                $latest->update(['expires_at' => now()]);

                return [
                    'success' => false,
                    'status' => 'max_attempts',
                    'message' => 'Kode OTP salah. Batas percobaan habis, silakan minta kode baru.',
                ];
            }

            return [
                'success' => false,
                'status' => 'invalid',
                'message' => "Kode OTP salah. Sisa percobaan: {$remaining}.",
                'remaining_attempts' => $remaining,
            ];
        }

        // OTP Valid
        $latest->update(['verified_at' => now()]);

        return [
            'success' => true,
            'status' => 'verified',
            'message' => 'Kode OTP berhasil diverifikasi.',
            'model' => $latest,
        ];
    }
}
