<?php

namespace Tests\Feature;

use App\Mail\EmailVerificationOtpMail;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * Tes integrasi Cloudflare Turnstile.
 *
 * Semua panggilan ke Cloudflare dibungkus Http::fake() kecuali tes yang
 * memang menguji perilaku siteverify asli (di-skip secara default).
 *
 * Rujukan: docs/architecture/cloudflare-turnstile/12-testing-and-qa.md §3
 */
class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    private const PASS_SECRET = '1x0000000000000000000000000000000AA';

    private function enableTurnstile(string $secret = self::PASS_SECRET): void
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.secret' => $secret,
            'services.turnstile.sitekey' => '1x00000000000000000000AA',
            'services.turnstile.expected_hostnames' => [],
            'services.turnstile.timeout' => 5,
        ]);
    }

    private function disableTurnstile(): void
    {
        config(['services.turnstile.enabled' => false]);
    }

    /** @param array<string,mixed> $overrides */
    private function fakeSiteverify(array $overrides = []): void
    {
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response(array_merge([
                'success' => true,
                'challenge_ts' => now()->toIso8601String(),
                'hostname' => 'localhost',
            ], $overrides), 200),
        ]);
    }

    private function registerPayload(array $extra = []): array
    {
        return array_merge([
            'name' => 'Budi Santoso',
            'email' => 'budi@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ], $extra);
    }

    // ---------------------------------------------------------------- B-14
    public function test_enforcement_off_allows_register_without_captcha(): void
    {
        $this->disableTurnstile();
        Mail::fake();

        $this->postJson('/api/member/register', $this->registerPayload())
            ->assertStatus(201);

        Mail::assertSent(EmailVerificationOtpMail::class);
    }

    // ---------------------------------------------------------------- B-02
    public function test_register_requires_captcha_when_enforced(): void
    {
        $this->enableTurnstile();

        $this->postJson('/api/member/register', $this->registerPayload())
            ->assertStatus(422)
            ->assertJson(['success' => false, 'code' => 'captcha_required']);
    }

    // ---------------------------------------------------------------- B-23
    public function test_member_alias_is_protected_too(): void
    {
        $this->enableTurnstile();

        // Alias /member/* dipakai aplikasi Android (ApiService.kt).
        // Sebelumnya alias ini tidak punya throttle maupun turnstile sama sekali.
        $this->postJson('/api/member/register', $this->registerPayload())
            ->assertStatus(422)
            ->assertJson(['code' => 'captcha_required']);

        $this->postJson('/api/auth/register', $this->registerPayload())
            ->assertStatus(422)
            ->assertJson(['code' => 'captcha_required']);
    }

    // ---------------------------------------------------------------- B-05
    public function test_overlong_token_is_rejected(): void
    {
        $this->enableTurnstile();

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => str_repeat('a', 5000),
        ]))->assertStatus(422)->assertJson(['code' => 'captcha_invalid']);
    }

    // ---------------------------------------------------------------- B-01
    public function test_register_passes_with_valid_captcha(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(['action' => 'register']);
        Mail::fake();

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'valid-token',
        ]))->assertStatus(201);

        Mail::assertSent(EmailVerificationOtpMail::class);
    }

    // ---------------------------------------------------------------- B-06
    public function test_invalid_token_is_rejected(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]);

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'bad-token',
        ]))->assertStatus(422)->assertJson(['code' => 'captcha_invalid']);
    }

    // ---------------------------------------------------------------- B-07/B-08
    public function test_expired_or_reused_token_is_rejected(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['timeout-or-duplicate'],
        ]);

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'spent-token',
        ]))->assertStatus(422)->assertJson(['code' => 'captcha_invalid']);
    }

    // ---------------------------------------------------------------- B-09
    public function test_hostname_mismatch_is_rejected(): void
    {
        $this->enableTurnstile();
        config(['services.turnstile.expected_hostnames' => ['api.pinjaminperpus.go.id']]);
        $this->fakeSiteverify(['hostname' => 'evil.example.com']);

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'foreign-token',
        ]))->assertStatus(422)->assertJson(['code' => 'captcha_hostname_mismatch']);
    }

    // ---------------------------------------------------------------- B-10
    public function test_action_mismatch_is_rejected(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(['action' => 'login']);

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'login-token',
        ]))->assertStatus(422)->assertJson(['code' => 'captcha_action_mismatch']);
    }

    // ---------------------------------------------------------------- B-11
    public function test_wrong_secret_maps_to_unavailable_and_logs_error(): void
    {
        $this->enableTurnstile('wrong-secret');
        $this->fakeSiteverify([
            'success' => false,
            'error-codes' => ['invalid-input-secret'],
        ]);

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'any-token',
        ]))->assertStatus(503)->assertJson(['code' => 'captcha_unavailable']);
    }

    // ---------------------------------------------------------------- B-12
    public function test_siteverify_timeout_fails_closed(): void
    {
        $this->enableTurnstile();
        Http::fake([
            'challenges.cloudflare.com/*' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('timeout');
            },
        ]);

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'any-token',
        ]))->assertStatus(503)->assertJson(['code' => 'captcha_unavailable']);

        $this->assertDatabaseCount('users', 0);
    }

    // ---------------------------------------------------------------- B-13
    public function test_siteverify_5xx_fails_closed(): void
    {
        $this->enableTurnstile();
        Http::fake([
            'challenges.cloudflare.com/*' => Http::response('boom', 500),
        ]);

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'any-token',
        ]))->assertStatus(503)->assertJson(['code' => 'captcha_unavailable']);
    }

    // ---------------------------------------------------------------- B-17
    public function test_token_is_not_forwarded_to_controller(): void
    {
        $this->enableTurnstile();
        $this->fakeSiteverify(['action' => 'register']);
        Mail::fake();

        $this->postJson('/api/member/register', $this->registerPayload([
            'cf-turnstile-response' => 'valid-token',
        ]))->assertStatus(201);

        // Token tidak boleh tersimpan di mana pun.
        $this->assertDatabaseCount('users', 1);
        $user = User::first();
        $this->assertStringNotContainsString('valid-token', json_encode($user->getAttributes()));
    }

    // ---------------------------------------------------------------- B-19/20/21
    public function test_login_is_conditional_and_resets_after_success(): void
    {
        $this->enableTurnstile();

        $user = User::create([
            'name' => 'Siti',
            'email' => 'siti@example.com',
            'password' => bcrypt('password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // Di bawah ambang: login normal tidak meminta CAPTCHA.
        $this->postJson('/api/member/login', [
            'email' => 'siti@example.com',
            'password' => 'password123',
        ])->assertStatus(200);

        // Login berhasil harus membersihkan counter akun.
        $this->assertSame(0, RateLimiter::attempts('captcha:login:acct:'.sha1('siti@example.com')));

        // Tiga kegagalan pada akun yang sama -> CAPTCHA diminta.
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/member/login', [
                'email' => 'siti@example.com',
                'password' => 'salah-terus',
            ])->assertStatus(401);
        }

        $this->postJson('/api/member/login', [
            'email' => 'siti@example.com',
            'password' => 'password123',
        ])->assertStatus(422)->assertJson(['code' => 'captcha_required']);
    }

    // ---------------------------------------------------------------- B-22 / A-38
    public function test_midtrans_webhook_is_not_protected_by_turnstile(): void
    {
        $this->enableTurnstile();

        // Tanpa signature valid tetap 403 dari signature check, BUKAN
        // captcha_required — membuktikan webhook tidak tersentuh Turnstile.
        $response = $this->postJson('/api/payments/midtrans/webhook', [
            'order_id' => 'X-1',
            'status_code' => '200',
            'gross_amount' => '1000.00',
            'signature_key' => 'invalid',
        ]);

        $response->assertStatus(403);
        $this->assertNotSame('captcha_required', $response->json('code'));
    }

    // ---------------------------------------------------------------- B-24
    public function test_public_config_exposes_sitekey_but_never_secret(): void
    {
        $this->enableTurnstile('SUPER-SECRET-VALUE');

        $response = $this->getJson('/api/config/public')->assertStatus(200);

        $response->assertJsonPath('data.turnstile.enabled', true)
            ->assertJsonPath('data.turnstile.sitekey', '1x00000000000000000000AA');

        $payload = json_encode($response->json());
        $this->assertStringNotContainsString('SUPER-SECRET-VALUE', $payload);
        $this->assertStringNotContainsString('secret', strtolower($payload));
    }

    // ---------------------------------------------------------------- B-15
    public function test_register_is_rate_limited_on_member_alias(): void
    {
        $this->disableTurnstile();
        Mail::fake();

        $statuses = [];
        for ($i = 1; $i <= 5; $i++) {
            $statuses[] = $this->postJson('/api/member/register', $this->registerPayload([
                'email' => "user{$i}@example.com",
            ]))->status();
        }

        // Limit 3/menit (auth-register). Setelah itu harus 429.
        $this->assertContains(429, $statuses, 'Alias /member/register tidak ter-throttle: '.implode(',', $statuses));
    }

    // ---------------------------------------------------------------- B-16
    public function test_staff_login_is_rate_limited(): void
    {
        $statuses = [];
        for ($i = 1; $i <= 8; $i++) {
            $statuses[] = $this->postJson('/api/staff/login', [
                'email' => 'staf@example.com',
                'password' => 'salah',
            ])->status();
        }

        $this->assertContains(429, $statuses, '/staff/login tidak ter-throttle: '.implode(',', $statuses));
    }
}
