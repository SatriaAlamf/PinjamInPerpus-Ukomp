<?php

namespace App\Http\Middleware;

use App\Services\TurnstileVerifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * Penjaga Turnstile per-route.
 *
 * Pemakaian di routes/api.php:
 *   ->middleware('turnstile:register')
 *   ->middleware('turnstile:login')
 *   ->middleware('turnstile:password_reset')
 *   ->middleware('turnstile:otp_resend')
 *
 * Dua mode:
 *   - WAJIB    : register (selalu meminta token)
 *   - KONDISIONAL: login, password_reset, otp_resend
 *                  (token hanya diminta bila pemicu risiko terpenuhi)
 *
 * Prinsip: fail-closed. Jika verifikasi tidak dapat dilakukan, operasi ditolak.
 */
class EnsureTurnstile
{
    /**
     * Aksi yang selalu memerlukan token.
     *
     * @var array<int,string>
     */
    private const REQUIRED_ACTIONS = ['register'];

    /**
     * Aksi yang hanya meminta token bila pemicu risiko terpenuhi.
     *
     * @var array<int,string>
     */
    private const CONDITIONAL_ACTIONS = ['login', 'password_reset', 'otp_resend'];

    private const MAX_TOKEN_LENGTH = 4096;

    public function __construct(private TurnstileVerifier $verifier) {}

    public function handle(Request $request, Closure $next, string $action): Response
    {
        // 1. Kill switch. Rollback tanpa deploy dan tanpa rilis APK.
        if (! config('services.turnstile.enabled')) {
            return $next($request);
        }

        // 2. Aksi yang tidak dikenal jangan diam-diam diloloskan.
        if (! in_array($action, self::REQUIRED_ACTIONS, true)
            && ! in_array($action, self::CONDITIONAL_ACTIONS, true)) {
            return $next($request);
        }

        // 3. Mode kondisional: minta CAPTCHA hanya bila pola risiko terdeteksi.
        if (in_array($action, self::CONDITIONAL_ACTIONS, true)
            && ! $this->riskTriggered($request, $action)) {
            return $next($request);
        }

        // 4. Token harus ada.
        $token = $request->input('cf-turnstile-response');

        if (! is_string($token) || trim($token) === '') {
            return $this->deny(
                'captcha_required',
                422,
                'Verifikasi keamanan diperlukan. Silakan selesaikan verifikasi lalu kirim ulang.'
            );
        }

        if (strlen($token) > self::MAX_TOKEN_LENGTH) {
            return $this->deny('captcha_invalid', 422, 'Token verifikasi tidak valid.');
        }

        // 5. Verifikasi ke Cloudflare — satu-satunya titik jaringan.
        $result = $this->verifier->verify($token, $action, $request->ip());

        if (! $result['success']) {
            return $this->deny(
                $result['code'],
                $result['code'] === 'captcha_unavailable' ? 503 : 422,
                $this->messageFor($result['code'])
            );
        }

        // 6. Token valid: jangan diteruskan ke controller.
        $request->request->remove('cf-turnstile-response');

        return $next($request);
    }

    /**
     * Pemicu risiko untuk mode kondisional.
     *
     * Counter diisi oleh AuthController::login() saat kredensial salah
     * (RateLimiter::hit('captcha:login:...', 900)) dan dibersihkan saat login
     * berhasil. Ambang & jendela waktu: docs 04 §4.
     */
    private function riskTriggered(Request $request, string $action): bool
    {
        $email = strtolower(trim((string) $request->input('email')));

        return match ($action) {
            'login' => RateLimiter::tooManyAttempts('captcha:login:ip:'.$request->ip(), 10)
                || ($email !== '' && RateLimiter::tooManyAttempts(
                    'captcha:login:acct:'.sha1($email), 3
                )),

            'password_reset' => RateLimiter::tooManyAttempts(
                'captcha:pwreset:ip:'.$request->ip(), 3
            ),

            'otp_resend' => $email !== '' && RateLimiter::tooManyAttempts(
                'captcha:otpresend:acct:'.sha1($email), 2
            ),

            default => false,
        };
    }

    private function messageFor(string $code): string
    {
        return match ($code) {
            'captcha_unavailable' => 'Layanan verifikasi keamanan sedang tidak dapat dihubungi. Silakan coba lagi beberapa saat lagi.',
            'captcha_hostname_mismatch' => 'Verifikasi keamanan tidak valid untuk aplikasi ini.',
            'captcha_action_mismatch' => 'Verifikasi keamanan tidak sesuai untuk tindakan ini.',
            default => 'Verifikasi keamanan gagal atau telah kedaluwarsa. Silakan ulangi verifikasi.',
        };
    }

    private function deny(string $code, int $status, string $message): Response
    {
        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
        ], $status);
    }
}
