<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationOtpMail;
use App\Mail\PasswordResetOtpMail;
use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_register_and_receives_otp_email(): void
    {
        Mail::fake();

        $response = $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('users', [
            'email' => 'budi@example.com',
            'name' => 'Budi Santoso',
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => null,
        ]);

        Mail::assertSent(EmailVerificationOtpMail::class, function ($mail) {
            return $mail->hasTo('budi@example.com');
        });
    }

    public function test_registration_fails_if_password_confirmation_mismatch(): void
    {
        $response = $this->postJson('/api/auth/register', [
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'Password123',
            'password_confirmation' => 'WrongPassword',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_password_only_needs_eight_characters(): void
    {
        Mail::fake();

        // R3: minimal 8 karakter, tanpa mewajibkan huruf besar/angka/simbol.
        $this->postJson('/api/auth/register', [
            'name' => 'Sandi Sederhana',
            'email' => 'sederhana@example.com',
            'password' => 'abcdefgh',
            'password_confirmation' => 'abcdefgh',
        ])->assertStatus(201);
    }

    public function test_password_shorter_than_eight_characters_is_rejected(): void
    {
        $this->postJson('/api/auth/register', [
            'name' => 'Sandi Pendek',
            'email' => 'pendek@example.com',
            'password' => 'abcdefg',
            'password_confirmation' => 'abcdefg',
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['password']);
    }

    public function test_user_can_verify_email_with_valid_otp(): void
    {
        Mail::fake();

        $user = User::create([
            'name' => 'Ahmad',
            'email' => 'ahmad@example.com',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => null,
        ]);

        $otp = '123456';
        OtpCode::create([
            'user_id' => $user->id,
            'email' => 'ahmad@example.com',
            'otp_hash' => hash_hmac('sha256', $otp, (string) config('app.key')),
            'purpose' => 'email_verification',
            'attempts' => 0,
            'max_attempts' => 5,
            'resend_available_at' => now()->addSeconds(60),
            'expires_at' => now()->addMinutes(5),
        ]);

        $response = $this->postJson('/api/auth/verify-email', [
            'email' => 'ahmad@example.com',
            'otp' => '123456',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user']]);

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_verify_email_fails_with_invalid_otp(): void
    {
        $user = User::create([
            'name' => 'Ahmad',
            'email' => 'ahmad@example.com',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => null,
        ]);

        OtpCode::create([
            'user_id' => $user->id,
            'email' => 'ahmad@example.com',
            'otp_hash' => hash_hmac('sha256', '654321', (string) config('app.key')),
            'purpose' => 'email_verification',
            'attempts' => 0,
            'max_attempts' => 5,
            'resend_available_at' => now()->addSeconds(60),
            'expires_at' => now()->addMinutes(5),
        ]);

        $response = $this->postJson('/api/auth/verify-email', [
            'email' => 'ahmad@example.com',
            'otp' => '000000',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    public function test_unverified_user_cannot_login_and_receives_prompt(): void
    {
        Mail::fake();

        User::create([
            'name' => 'Citra',
            'email' => 'citra@example.com',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => null,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'citra@example.com',
            'password' => 'Password123',
        ]);

        $response->assertStatus(403)
            ->assertJsonPath('email_verified', false)
            ->assertJsonPath('data.requires_verification', true);
    }

    public function test_verified_user_can_login_successfully(): void
    {
        User::create([
            'name' => 'Dewi',
            'email' => 'dewi@example.com',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'dewi@example.com',
            'password' => 'Password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['data' => ['token', 'user']]);
    }

    public function test_login_with_unknown_email_says_email_not_registered(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'belum-ada@example.com',
            'password' => 'Password123',
        ])
            ->assertStatus(401)
            ->assertJsonPath('success', false)
            ->assertJsonPath('errors.code', 'email_not_registered')
            ->assertJsonPath('message', fn ($message) => str_contains($message, 'belum terdaftar'));
    }

    public function test_login_with_wrong_password_says_password_is_wrong(): void
    {
        User::create([
            'name' => 'Rina',
            'email' => 'rina@example.com',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->postJson('/api/auth/login', [
            'email' => 'rina@example.com',
            'password' => 'SalahSekali',
        ])
            ->assertStatus(401)
            ->assertJsonPath('errors.code', 'invalid_password')
            ->assertJsonPath('message', fn ($message) => str_contains($message, 'Kata sandi salah'));
    }

    public function test_login_validation_messages_are_specific(): void
    {
        $this->postJson('/api/auth/login', [
            'email' => 'bukan-email',
            'password' => 'Password123',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email' => 'Format alamat email tidak valid.']);
    }

    public function test_forgot_and_reset_password_flow(): void
    {
        Mail::fake();

        $user = User::create([
            'name' => 'Eko',
            'email' => 'eko@example.com',
            'password' => Hash::make('OldPassword123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // 1. Forgot Password
        $resForgot = $this->postJson('/api/auth/forgot-password', [
            'email' => 'eko@example.com',
        ]);
        $resForgot->assertStatus(200);

        Mail::assertSent(PasswordResetOtpMail::class);

        // 2. Mock OTP in DB
        $otp = '888999';
        OtpCode::create([
            'user_id' => $user->id,
            'email' => 'eko@example.com',
            'otp_hash' => hash_hmac('sha256', $otp, (string) config('app.key')),
            'purpose' => 'password_reset',
            'attempts' => 0,
            'max_attempts' => 5,
            'resend_available_at' => now()->addSeconds(60),
            'expires_at' => now()->addMinutes(5),
        ]);

        // 3. Verify Reset OTP
        $resVerify = $this->postJson('/api/auth/verify-reset-otp', [
            'email' => 'eko@example.com',
            'otp' => '888999',
        ]);
        $resVerify->assertStatus(200)
            ->assertJsonStructure(['data' => ['reset_token']]);

        $resetToken = $resVerify->json('data.reset_token');

        // 4. Reset Password
        $resReset = $this->postJson('/api/auth/reset-password', [
            'email' => 'eko@example.com',
            'reset_token' => $resetToken,
            'password' => 'NewPassword123',
            'password_confirmation' => 'NewPassword123',
        ]);
        $resReset->assertStatus(200);

        // Verify password updated in DB
        $this->assertTrue(Hash::check('NewPassword123', $user->fresh()->password));
    }
}
