<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\EmailVerificationOtpMail;
use App\Mail\PasswordResetOtpMail;
use App\Models\Member;
use App\Models\User;
use App\Services\GoogleTokenVerifier;
use App\Services\OtpService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    use ApiResponse;

    public function __construct(
        protected OtpService $otpService,
        protected GoogleTokenVerifier $googleVerifier
    ) {}

    /**
     * Central & Mobile User Registration (Account only, no membership coupling)
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => [
                'required',
                'string',
                'min:8',
                'max:64',
                'confirmed',
            ],
        ], [
            'name.required' => 'Nama lengkap wajib diisi.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $email = strtolower(trim($request->email));
        $existingUser = User::where('email', $email)->first();

        if ($existingUser && $existingUser->email_verified_at !== null) {
            return $this->errorResponse('Email sudah terdaftar. Silakan login.', 422);
        }

        // F-01: akun staf tidak boleh diambil alih lewat registrasi publik.
        // Registrasi hanya untuk akun mobile (guest/member).
        if ($existingUser && $existingUser->hasStaffDomainRole()) {
            return $this->errorResponse('Email sudah terdaftar. Silakan login.', 422);
        }

        if ($existingUser) {
            // Re-registration for pending/unverified guest/member: update info and refresh OTP
            $existingUser->update([
                'name' => trim($request->name),
                'password' => Hash::make($request->password),
                'status' => 'active',
            ]);
            $user = $existingUser;
        } else {
            // New user registration
            $user = User::create([
                'name' => trim($request->name),
                'email' => $email,
                'password' => Hash::make($request->password),
                'role' => 'guest',
                'status' => 'active',
                'email_verified_at' => null,
            ]);
        }

        // Generate and send verification OTP
        $otpData = $this->otpService->generate($email, 'email_verification', $user->id);

        try {
            Mail::to($email)->send(new EmailVerificationOtpMail($user->name, $otpData['code']));
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim email verifikasi: '.$e->getMessage(), [
                'email' => $email,
            ]);
        }

        return $this->successResponse([
            'email' => $email,
            'requires_verification' => true,
        ], 'Pendaftaran berhasil. Silakan cek email Anda untuk mendapatkan kode OTP verifikasi.', 201);
    }

    /**
     * Verify Email with OTP
     */
    public function verifyEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6',
        ], [
            'email.required' => 'Email wajib diisi.',
            'otp.required' => 'Kode OTP wajib diisi.',
            'otp.size' => 'Kode OTP harus terdiri dari 6 digit.',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        if (! $user) {
            return $this->errorResponse('Pengguna tidak ditemukan.', 404);
        }

        if ($user->email_verified_at !== null) {
            // Already verified
            $token = $this->issueToken($user, $request);

            return $this->successResponse([
                'token' => $token,
                'user' => $this->userPayload($user),
                'profile' => $this->memberPayload($user),
            ], 'Email sudah terverifikasi sebelumnya.');
        }

        $verification = $this->otpService->verify($email, $request->otp, 'email_verification');

        if (! $verification['success']) {
            $statusCode = ($verification['status'] === 'max_attempts') ? 429 : 422;

            return $this->errorResponse($verification['message'], $statusCode);
        }

        // Mark user email verified
        $user->update([
            'email_verified_at' => now(),
            'status' => 'active',
        ]);

        $token = $this->issueToken($user, $request);

        return $this->successResponse([
            'token' => $token,
            'user' => $this->userPayload($user->fresh()),
            'profile' => $this->memberPayload($user->fresh()),
        ], 'Verifikasi email berhasil! Selamat datang di PinjamIn Perpus.');
    }

    /**
     * Resend Verification OTP
     */
    public function resendVerificationOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        if (! $user) {
            // Anti-enumeration: Return generic success
            return $this->successResponse(null, 'Jika email Anda terdaftar, kode verifikasi baru telah dikirim.');
        }

        if ($user->email_verified_at !== null) {
            return $this->errorResponse('Email ini sudah terverifikasi. Silakan login.', 400);
        }

        $cooldown = $this->otpService->getResendCooldown($email, 'email_verification');
        if ($cooldown > 0) {
            return $this->errorResponse("Harap tunggu {$cooldown} detik sebelum meminta kode baru.", 429);
        }

        $otpData = $this->otpService->generate($email, 'email_verification', $user->id);

        try {
            Mail::to($email)->send(new EmailVerificationOtpMail($user->name, $otpData['code']));
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim ulang OTP verifikasi: '.$e->getMessage(), [
                'email' => $email,
            ]);
        }

        return $this->successResponse([
            'email' => $email,
            'resend_cooldown' => 60,
        ], 'Kode verifikasi baru telah dikirim ke email Anda.');
    }

    /**
     * Central Login (Email + Password)
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        // Fallback for legacy members if user record not synced yet
        if (! $user) {
            $legacyMember = Member::where('email', $email)->first();
            if ($legacyMember) {
                $user = User::create([
                    'name' => $legacyMember->name,
                    'email' => $legacyMember->email,
                    'password' => $legacyMember->password,
                    'phone' => $legacyMember->phone,
                    'photo' => $legacyMember->photo,
                    'role' => ($legacyMember->account_type === 'member' && $legacyMember->status === 'active') ? 'member' : 'guest',
                    'status' => $legacyMember->status === 'blocked' ? 'blocked' : 'active',
                    'email_verified_at' => now(), // Assume legacy active members were verified
                ]);
                $legacyMember->update(['user_id' => $user->id]);
            }
        }

        if (! $user || ! Hash::check($request->password, (string) $user->password)) {
            // K-05: percobaan gagal sebelumnya tidak tercatat sama sekali, sehingga
            // CAPTCHA kondisional (dan alarm keamanan) tidak mungkin dipicu.
            // Counter ini dipakai EnsureTurnstile::riskTriggered().
            RateLimiter::hit('captcha:login:ip:'.$request->ip(), 900);

            if ($email !== '') {
                RateLimiter::hit('captcha:login:acct:'.sha1($email), 900);
            }

            Log::warning('Login gagal', [
                'email_hash' => $email !== '' ? sha1($email) : null, // hash, bukan email mentah
                'ip' => $request->ip(),
                'route' => $request->path(),
                'reason' => $user === null ? 'email_not_registered' : 'invalid_password',
            ]);

            // R12: pesan spesifik agar pengguna tahu apa yang harus diperbaiki.
            // Kedua jalur gagal memakai throttle dan pencatatan yang sama supaya
            // tidak menjadi jalan pintas enumerasi akun tanpa batas.
            if ($user === null) {
                return $this->errorResponse(
                    'Email ini belum terdaftar. Periksa alamat email Anda atau buat akun baru.',
                    401,
                    ['code' => 'email_not_registered']
                );
            }

            return $this->errorResponse(
                'Kata sandi salah. Periksa kembali, atau gunakan fitur lupa password.',
                401,
                ['code' => 'invalid_password']
            );
        }

        if ($user->status === 'blocked') {
            return $this->errorResponse('Akun Anda telah diblokir. Hubungi admin untuk informasi lebih lanjut.', 403);
        }

        if ($user->status === 'suspended') {
            return $this->errorResponse('Akun Anda dinonaktifkan sementara. Hubungi admin.', 403);
        }

        // F-11: /staff/login hanya untuk akun staf. /auth/login tidak diubah.
        if ($request->is('api/staff/login') && ! $user->isAdmin()) {
            return $this->errorResponse('Akun ini bukan akun staf perpustakaan.', 403);
        }

        // Email Verification Check - skip for admin/staff/petugas/tester (no OTP required for web admin login)
        $isStaffRole = in_array($user->role, ['admin', 'petugas', 'staff', 'tester'], true);

        if ($user->email_verified_at === null && ! $isStaffRole) {
            // Auto-send OTP if cooldown elapsed
            if ($this->otpService->getResendCooldown($email, 'email_verification') === 0) {
                $otpData = $this->otpService->generate($email, 'email_verification', $user->id);
                try {
                    Mail::to($email)->send(new EmailVerificationOtpMail($user->name, $otpData['code']));
                } catch (\Throwable $e) {
                    Log::error('Gagal mengirim email OTP saat login: '.$e->getMessage());
                }
            }

            return response()->json([
                'success' => false,
                'email_verified' => false,
                'message' => 'Email Anda belum diverifikasi. Silakan masukkan kode OTP yang telah dikirim ke email Anda.',
                'data' => [
                    'email' => $email,
                    'requires_verification' => true,
                ],
            ], 403);
        }

        $token = $this->issueToken($user, $request);

        // Login berhasil: bersihkan counter kegagalan per-akun agar pengguna sah
        // tidak pernah melihat CAPTCHA karena salah password sebelumnya.
        RateLimiter::clear('captcha:login:acct:'.sha1($email));

        $user->forceFill(['last_login_at' => now()])->save();

        return $this->successResponse([
            'token' => $token,
            'user' => $this->userPayload($user),
            'profile' => $this->memberPayload($user),
            'access' => $this->accessPayload($user),
        ], 'Login berhasil.');
    }

    /**
     * Google Sign-In with Cryptographic Token Verification & Safe Account Linking
     */
    public function googleAuth(Request $request)
    {
        $request->validate([
            'id_token' => 'required|string',
        ], [
            'id_token.required' => 'ID Token Google wajib disertakan.',
        ]);

        $claims = $this->googleVerifier->verify($request->id_token);

        if (! $claims) {
            return $this->errorResponse('Kredensial Google tidak valid atau telah kedaluwarsa.', 401);
        }

        $googleId = $claims['sub'] ?? null;
        $email = strtolower(trim($claims['email'] ?? ''));
        $name = trim($claims['name'] ?? 'Pengguna Google');
        $picture = $claims['picture'] ?? null;
        $emailVerified = $claims['email_verified'] ?? false;

        if (! $googleId || ! $email) {
            return $this->errorResponse('Informasi akun Google tidak lengkap.', 422);
        }

        if ($emailVerified === false || $emailVerified === 'false') {
            return $this->errorResponse('Email Google Anda belum diverifikasi oleh Google.', 422);
        }

        // 1. Check if user with this google_id already exists
        $user = User::where('google_id', $googleId)->first();

        // 2. Anti-takeover check & account linking by email
        if (! $user) {
            $userByEmail = User::where('email', $email)->first();

            if ($userByEmail) {
                // If this email is already bound to a different google_id, reject
                if ($userByEmail->google_id && $userByEmail->google_id !== $googleId) {
                    return $this->errorResponse('Email ini telah tertaut dengan akun Google lain.', 409);
                }

                // Link google_id and mark verified
                $userByEmail->update([
                    'google_id' => $googleId,
                    'email_verified_at' => $userByEmail->email_verified_at ?? now(),
                    'photo' => $userByEmail->photo ?: $picture,
                ]);

                $user = $userByEmail;
            } else {
                // Register new user via Google
                $user = User::create([
                    'name' => $name,
                    'email' => $email,
                    'google_id' => $googleId,
                    'password' => null,
                    'photo' => $picture,
                    'role' => 'guest',
                    'status' => 'active',
                    'email_verified_at' => now(),
                ]);
            }
        } else {
            // Update profile info if changed
            $user->update([
                'name' => $user->name ?: $name,
                'photo' => $user->photo ?: $picture,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ]);
        }

        if ($user->status === 'blocked') {
            return $this->errorResponse('Akun Anda telah diblokir. Hubungi admin untuk informasi lebih lanjut.', 403);
        }

        if ($user->status === 'suspended') {
            return $this->errorResponse('Akun Anda dinonaktifkan sementara. Hubungi admin.', 403);
        }

        $token = $this->issueToken($user, $request);

        return $this->successResponse([
            'token' => $token,
            'user' => $this->userPayload($user),
            'profile' => $this->memberPayload($user),
        ], 'Login Google berhasil.');
    }

    /**
     * Request Password Reset OTP
     */
    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        // Anti-enumeration: If user not found, return 200 generic message
        if (! $user) {
            return $this->successResponse(null, 'Jika email Anda terdaftar, kode OTP untuk reset password telah dikirim.');
        }

        if ($user->status === 'blocked') {
            return $this->errorResponse('Akun Anda diblokir. Hubungi administrator.', 403);
        }

        $cooldown = $this->otpService->getResendCooldown($email, 'password_reset');
        if ($cooldown > 0) {
            return $this->errorResponse("Harap tunggu {$cooldown} detik sebelum meminta kode baru.", 429);
        }

        $otpData = $this->otpService->generate($email, 'password_reset', $user->id);

        try {
            Mail::to($email)->send(new PasswordResetOtpMail($user->name, $otpData['code']));
        } catch (\Throwable $e) {
            Log::error('Gagal mengirim email reset password: '.$e->getMessage());
        }

        return $this->successResponse([
            'email' => $email,
            'resend_cooldown' => 60,
        ], 'Kode OTP untuk reset password telah dikirim ke email Anda.');
    }

    /**
     * Verify Password Reset OTP and generate single-use reset token
     */
    public function verifyResetOtp(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'otp' => 'required|string|size:6',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        if (! $user) {
            return $this->errorResponse('Pengguna tidak ditemukan.', 404);
        }

        $verification = $this->otpService->verify($email, $request->otp, 'password_reset');

        if (! $verification['success']) {
            $statusCode = ($verification['status'] === 'max_attempts') ? 429 : 422;

            return $this->errorResponse($verification['message'], $statusCode);
        }

        // Generate temporary reset token valid for 15 minutes
        $rawResetToken = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => $email],
            [
                'token' => Hash::make($rawResetToken),
                'created_at' => now(),
            ]
        );

        return $this->successResponse([
            'email' => $email,
            'reset_token' => $rawResetToken,
        ], 'Kode OTP terverifikasi. Silakan masukkan kata sandi baru Anda.');
    }

    /**
     * Set new password using verified reset token
     */
    public function resetPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'reset_token' => 'required|string',
            'password' => [
                'required',
                'string',
                'min:8',
                'max:64',
                'confirmed',
            ],
        ], [
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $email = strtolower(trim($request->email));
        $user = User::where('email', $email)->first();

        if (! $user) {
            return $this->errorResponse('Pengguna tidak ditemukan.', 404);
        }

        $resetRecord = DB::table('password_reset_tokens')
            ->where('email', $email)
            ->first();

        if (! $resetRecord) {
            return $this->errorResponse('Permintaan reset password tidak valid atau telah kedaluwarsa.', 422);
        }

        // Check if token expired (> 15 minutes)
        if (Carbon::parse($resetRecord->created_at)->addMinutes(15)->isPast()) {
            DB::table('password_reset_tokens')->where('email', $email)->delete();

            return $this->errorResponse('Token reset password telah kedaluwarsa. Silakan ajukan ulang.', 422);
        }

        if (! Hash::check($request->reset_token, $resetRecord->token)) {
            return $this->errorResponse('Token reset password tidak valid.', 422);
        }

        // Update password and invalidate ALL active tokens across all devices
        $user->update([
            'password' => Hash::make($request->password),
            'email_verified_at' => $user->email_verified_at ?? now(),
        ]);

        // Security requirement: Revoke all existing sessions on password change
        $user->tokens()->delete();

        // Delete used reset token
        DB::table('password_reset_tokens')->where('email', $email)->delete();

        return $this->successResponse(null, 'Kata sandi berhasil diperbarui. Silakan login kembali dengan kata sandi baru.');
    }

    /**
     * Allow Google-only users to set a local password
     */
    public function setPassword(Request $request)
    {
        $request->validate([
            'password' => [
                'required',
                'string',
                'min:8',
                'max:64',
                'confirmed',
            ],
        ]);

        $user = $request->user();

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return $this->successResponse(null, 'Kata sandi berhasil dibuat untuk akun Anda.');
    }

    /**
     * Staff self password change (verifies current password, revokes other tokens)
     */
    public function staffChangePassword(Request $request)
    {
        $request->validate([
            'current_password' => 'required|string',
            'password' => [
                'required',
                'string',
                'min:8',
                'max:64',
                'confirmed',
            ],
        ], [
            'current_password.required' => 'Kata sandi saat ini wajib diisi.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 8 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi baru tidak cocok.',
        ]);

        $user = $request->user();

        if (! Hash::check((string) $request->current_password, (string) $user->password)) {
            return $this->errorResponse('Kata sandi saat ini tidak sesuai.', 401);
        }

        $user->update([
            'password' => Hash::make($request->password),
            'must_change_password' => false,
        ]);

        // Revoke every token except the one used for this request.
        $currentId = $user->currentAccessToken()?->id;
        $user->tokens()->when($currentId, fn ($q) => $q->where('id', '!=', $currentId))->delete();

        return $this->successResponse(null, 'Kata sandi berhasil diperbarui.');
    }

    /**
     * Revoke Current Access Token (Logout Single Device)
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return $this->successResponse(null, 'Logout berhasil.');
    }

    /**
     * Get Central User Profile
     */
    public function profile(Request $request)
    {
        $user = $request->user();

        return $this->successResponse([
            'user' => $this->userPayload($user),
            'profile' => $this->memberPayload($user),
            'access' => $this->accessPayload($user),
        ]);
    }

    /**
     * Helper: RBAC access payload (role + permissions + super admin flag)
     */
    protected function accessPayload(User $user): array
    {
        return [
            'role' => $user->roleSlug(),
            'role_name' => $user->rbacRole?->name,
            'permissions' => $user->permissionSlugs(),
            'is_super_admin' => $user->isSuperAdmin(),
            'must_change_password' => (bool) $user->must_change_password,
        ];
    }

    /**
     * Helper: Generate device-tagged Sanctum token
     */
    protected function issueToken(User $user, Request $request): string
    {
        $deviceName = $request->header('X-Device-Name')
            ?: ($request->userAgent() ? substr($request->userAgent(), 0, 30) : 'device');

        // Optional: limit total active tokens to 5 per user
        if ($user->tokens()->count() >= 5) {
            $user->tokens()->oldest()->first()?->delete();
        }

        return $user->createToken("pinjamin-{$deviceName}")->plainTextToken;
    }

    /**
     * Helper: Clean user resource payload
     */
    protected function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'photo' => $user->photo,
            'role' => $user->role,
            'role_id' => $user->role_id,
            'role_slug' => $user->roleSlug(),
            'status' => $user->status,
            'email_verified' => $user->email_verified_at !== null,
            'has_password' => $user->password !== null,
            'must_change_password' => (bool) $user->must_change_password,
            'last_login_at' => $user->last_login_at?->toISOString(),
        ];
    }

    /**
     * Helper: Member domain profile payload (null if not a registered member)
     */
    protected function memberPayload(User $user): ?array
    {
        $member = $user->member;
        if (! $member) {
            return null;
        }

        return [
            'id' => $member->id,
            'member_id' => $member->member_id,
            'name' => $member->name,
            'email' => $member->email,
            'phone' => $member->phone,
            'type' => $member->type,
            'status' => $member->status,
            'account_type' => $member->account_type,
            'fines' => $member->fines,
            'is_blocked_by_fine' => (bool) ($member->is_blocked_by_fine ?? false),
        ];
    }
}
