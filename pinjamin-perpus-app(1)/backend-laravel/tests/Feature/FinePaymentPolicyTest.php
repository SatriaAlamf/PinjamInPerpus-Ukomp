<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Role;
use App\Models\Setting;
use App\Models\TransactionAuditLog;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kebijakan pelunasan denda.
 *
 * Aturan yang dijaga di sini:
 *  - Pembayaran manual harus melunasi seluruh sisa denda (tidak boleh menunggak),
 *    kecuali admin mengaktifkan fine_allow_partial_payment.
 *  - Setiap denda baru punya tenggat (fine_due_days), dan bisa dimatikan (0).
 *  - Pengingat tenggat dikirim sekali per hari per kasus.
 */
class FinePaymentPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(): User
    {
        $user = User::create([
            'name' => 'Kasir Kebijakan '.random_int(1, 999),
            'email' => 'kasir-kebijakan-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(): Member
    {
        $user = User::create([
            'name' => 'Anggota Kebijakan',
            'email' => 'anggota-kebijakan-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        return Member::create([
            'user_id' => $user->id,
            'member_id' => 'K'.random_int(10000, 99999),
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '081200000000',
            'password' => Hash::make('Password123'),
            'type' => 'Umum',
            'account_type' => 'member',
            'status' => 'active',
            'fines' => 0,
            'is_blocked_by_fine' => false,
        ]);
    }

    private function makeFine(Member $member, int $outstanding = 10000, ?string $dueAt = null): FineCase
    {
        return FineCase::create([
            'code' => 'FC-KEB-'.random_int(10000, 99999),
            'member_id' => $member->id,
            'status' => 'unpaid',
            'origin' => 'manual',
            'subtotal_amount' => $outstanding,
            'paid_amount' => 0,
            'outstanding_amount' => $outstanding,
            'currency' => 'IDR',
            'issued_at' => now(),
            'due_at' => $dueAt ? \Carbon\Carbon::parse($dueAt) : now()->addDays(14),
        ]);
    }

    public function test_partial_manual_payment_is_rejected_by_default(): void
    {
        $member = $this->makeMember();
        $fine = $this->makeFine($member, 10000);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-manual", [
                'amount' => 2000,
                'manual_method' => 'cash',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('amount');

        $this->assertDatabaseMissing('fine_transactions', [
            'fine_case_id' => $fine->id,
        ]);
        $this->assertSame(10000, (int) $fine->fresh()->outstanding_amount);
        $this->assertSame('unpaid', $fine->fresh()->status);
    }

    public function test_full_manual_payment_settles_the_fine(): void
    {
        $member = $this->makeMember();
        $fine = $this->makeFine($member, 10000);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-manual", [
                'amount' => 10000,
                'manual_method' => 'cash',
            ])
            ->assertOk();

        $fine->refresh();
        $this->assertSame('paid', $fine->status);
        $this->assertSame(0, (int) $fine->outstanding_amount);
        $this->assertSame(0, (int) $member->fresh()->fines);
        $this->assertFalse((bool) $member->fresh()->is_blocked_by_fine);
    }

    public function test_overpayment_is_clamped_to_outstanding(): void
    {
        $member = $this->makeMember();
        $fine = $this->makeFine($member, 10000);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-manual", [
                'amount' => 15000,
                'manual_method' => 'cash',
            ])
            ->assertOk();

        $this->assertSame(10000, (int) FineTransaction::where('fine_case_id', $fine->id)->sum('paid_amount'));
        $this->assertSame('paid', $fine->fresh()->status);
    }

    public function test_partial_payment_allowed_when_admin_opts_in(): void
    {
        Setting::set('fine_allow_partial_payment', '1');

        $member = $this->makeMember();
        $fine = $this->makeFine($member, 10000);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-manual", [
                'amount' => 4000,
                'manual_method' => 'cash',
            ])
            ->assertOk();

        $fine->refresh();
        $this->assertSame('partially_paid', $fine->status);
        $this->assertSame(6000, (int) $fine->outstanding_amount);
    }

    public function test_new_manual_fine_has_due_date(): void
    {
        Setting::set('fine_due_days', '14');
        $member = $this->makeMember();

        $response = $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson('/api/fines/manual', [
                'member_id' => $member->id,
                'charges' => [
                    ['description' => 'Denda administratif', 'amount' => 5000],
                ],
            ])
            ->assertCreated();

        $fine = FineCase::findOrFail($response->json('data.id'));

        $this->assertNotNull($fine->due_at);
        $this->assertSame(
            now()->addDays(14)->toDateString(),
            $fine->due_at->toDateString()
        );
    }

    public function test_due_date_can_be_disabled_with_zero_days(): void
    {
        Setting::set('fine_due_days', '0');
        $member = $this->makeMember();

        $response = $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson('/api/fines/manual', [
                'member_id' => $member->id,
                'charges' => [
                    ['description' => 'Denda tanpa tenggat', 'amount' => 5000],
                ],
            ])
            ->assertCreated();

        $this->assertNull(FineCase::findOrFail($response->json('data.id'))->due_at);
    }

    public function test_reminder_is_sent_once_per_day_for_due_fines(): void
    {
        $member = $this->makeMember();
        $this->makeFine($member, 7000, now()->addDays(3)->toDateString());

        $this->artisan('fines:send-reminders')->assertSuccessful();
        $this->artisan('fines:send-reminders')->assertSuccessful();

        $notifications = Notification::where('member_id', $member->id)
            ->where('type', 'fine')
            ->get();

        $this->assertCount(1, $notifications);
        $this->assertStringContainsString('jatuh tempo', strtolower($notifications->first()->message));
        $this->assertNotNull($notifications->first()->idempotency_key);
    }

    public function test_reminder_flags_overdue_fines(): void
    {
        $member = $this->makeMember();
        $this->makeFine($member, 9000, now()->subDays(2)->toDateString());

        $this->artisan('fines:send-reminders')->assertSuccessful();

        $notification = Notification::where('member_id', $member->id)->firstOrFail();

        $this->assertSame('warning', $notification->type);
        $this->assertStringContainsString('melewati jatuh tempo', strtolower($notification->message));
    }

    private function fakeSnap(string $token = 'snap-token-first'): void
    {
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => $token,
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/'.$token,
            ], 201),
        ]);

        config([
            'services.midtrans.server_key' => 'SB-Mid-server-test',
            'services.midtrans.base_url' => 'https://app.sandbox.midtrans.com',
            'services.midtrans.api_base_url' => 'https://api.sandbox.midtrans.com',
            'services.midtrans.expiry_minutes' => 60,
        ]);
    }

    public function test_repeated_gateway_payment_reuses_the_active_order(): void
    {
        $this->fakeSnap();
        $member = $this->makeMember();
        $fine = $this->makeFine($member, 10000);
        $staff = $this->makeStaff();

        $first = $this->actingAs($staff, 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-midtrans")
            ->assertCreated();

        $second = $this->actingAs($staff, 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-midtrans")
            ->assertOk()
            ->assertJsonPath('data.reused', true);

        $this->assertSame($first->json('data.order_id'), $second->json('data.order_id'));
        $this->assertSame(
            'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-first',
            $second->json('data.redirect_url')
        );

        // Hanya satu order Snap yang benar-benar dibuat ke Midtrans.
        Http::assertSentCount(1);
        $this->assertSame(1, FineTransaction::where('fine_case_id', $fine->id)->count());
    }

    public function test_mobile_repeated_payment_reuses_the_active_order(): void
    {
        $this->fakeSnap();
        $member = $this->makeMember();
        $fine = $this->makeFine($member, 8000);

        $first = $this->actingAs($member->user, 'sanctum')
            ->postJson("/api/mobile/fines/{$fine->id}/pay-midtrans")
            ->assertCreated();

        $second = $this->actingAs($member->user, 'sanctum')
            ->postJson("/api/mobile/fines/{$fine->id}/pay-midtrans")
            ->assertOk()
            ->assertJsonPath('data.reused', true);

        $this->assertSame($first->json('data.order_id'), $second->json('data.order_id'));
        Http::assertSentCount(1);
        $this->assertSame(1, FineTransaction::where('fine_case_id', $fine->id)->count());
    }

    public function test_expired_pending_payment_allows_a_new_order(): void
    {
        $this->fakeSnap('snap-token-second');
        $member = $this->makeMember();
        $fine = $this->makeFine($member, 10000);

        FineTransaction::create([
            'payment_code' => 'MID-OLD-1',
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
            'status' => 'pending',
            'requested_amount' => 10000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => 'fine-old-order',
            'gateway_raw_response' => ['token' => 'old-token'],
            'expires_at' => now()->subMinutes(5),
        ]);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-midtrans")
            ->assertCreated()
            ->assertJsonPath('data.token', 'snap-token-second');

        $this->assertSame(2, FineTransaction::where('fine_case_id', $fine->id)->count());
    }

    public function test_active_payment_with_different_amount_is_rejected(): void
    {
        $this->fakeSnap();
        $member = $this->makeMember();
        $fine = $this->makeFine($member, 10000);

        FineTransaction::create([
            'payment_code' => 'MID-STALE-1',
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
            'status' => 'pending',
            'requested_amount' => 4000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => 'fine-stale-order',
            'gateway_raw_response' => ['token' => 'stale-token'],
            'expires_at' => now()->addMinutes(30),
        ]);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-midtrans")
            ->assertStatus(409);

        Http::assertNothingSent();
    }

    /**
     * @return array{0:FineCase,1:FineTransaction}
     */
    private function paidFine(Member $member, int $amount = 10000): array
    {
        $fine = $this->makeFine($member, $amount);

        $response = $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-manual", [
                'amount' => $amount,
                'manual_method' => 'cash',
            ])
            ->assertOk();

        return [$fine->fresh(), FineTransaction::findOrFail($response->json('data.transaction.id'))];
    }

    public function test_voiding_a_manual_payment_restores_the_debt(): void
    {
        $member = $this->makeMember();
        [$fine, $transaction] = $this->paidFine($member, 10000);

        $this->assertSame('paid', $fine->status);
        $this->assertSame(0, (int) $member->fresh()->fines);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/transactions/{$transaction->id}/void", [
                'reason' => 'Salah input nominal',
            ])
            ->assertOk()
            ->assertJsonPath('data.transaction.status', 'cancelled');

        $fine->refresh();
        $freshMember = $member->fresh();

        $this->assertSame('unpaid', $fine->status);
        $this->assertSame(10000, (int) $fine->outstanding_amount);
        $this->assertSame(0, (int) $fine->paid_amount);
        $this->assertSame(10000, (int) $freshMember->fines);
        $this->assertTrue((bool) $freshMember->is_blocked_by_fine);

        // Baris transaksi tetap ada sebagai jejak, hanya statusnya berubah.
        $voided = $transaction->fresh();
        $this->assertSame('cancelled', $voided->status);
        $this->assertSame('Salah input nominal', $voided->void_reason);
        $this->assertNotNull($voided->voided_at);

        $this->assertDatabaseHas('transaction_audit_logs', [
            'action' => 'fine.payment_voided',
            'subject_id' => $transaction->id,
        ]);
    }

    public function test_void_requires_a_reason(): void
    {
        $member = $this->makeMember();
        [$fine, $transaction] = $this->paidFine($member);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/transactions/{$transaction->id}/void", [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('reason');

        $this->assertSame('paid', $transaction->fresh()->status);
    }

    public function test_void_rejects_gateway_payments(): void
    {
        $member = $this->makeMember();
        $fine = $this->makeFine($member, 10000);

        $transaction = FineTransaction::create([
            'payment_code' => 'MID-VOID-1',
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
            'status' => 'paid',
            'requested_amount' => 10000,
            'paid_amount' => 10000,
            'currency' => 'IDR',
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => 'fine-void-order',
            'paid_at' => now(),
        ]);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/transactions/{$transaction->id}/void", [
                'reason' => 'Coba batalkan pembayaran online',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('transaction');

        $this->assertSame('paid', $transaction->fresh()->status);
    }

    public function test_void_cannot_be_repeated(): void
    {
        $member = $this->makeMember();
        [$fine, $transaction] = $this->paidFine($member);
        $staff = $this->makeStaff();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/fines/{$fine->id}/transactions/{$transaction->id}/void", ['reason' => 'Koreksi pertama'])
            ->assertOk();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/fines/{$fine->id}/transactions/{$transaction->id}/void", ['reason' => 'Koreksi kedua'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('transaction');
    }

    public function test_void_rejects_transaction_from_another_fine(): void
    {
        $member = $this->makeMember();
        [$fine, $transaction] = $this->paidFine($member);
        $otherFine = $this->makeFine($member, 5000);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$otherFine->id}/transactions/{$transaction->id}/void", [
                'reason' => 'Salah kasus denda',
            ])
            ->assertStatus(404);

        $this->assertSame('paid', $transaction->fresh()->status);
    }

    /**
     * @return array{0:FineCase,1:FineTransaction}
     */
    private function pendingGatewayPayment(Member $member, int $amount, \Carbon\Carbon $expiresAt): array
    {
        $fine = $this->makeFine($member, $amount);

        $transaction = FineTransaction::create([
            'payment_code' => 'MID-REC-'.random_int(1000, 9999),
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
            'status' => 'pending',
            'requested_amount' => $amount,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => 'fine-rec-'.random_int(1000, 9999),
            'gateway_raw_response' => [
                'token' => 'snap-token-keep',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-keep',
            ],
            'expires_at' => $expiresAt,
        ]);

        $fine->update(['status' => 'pending']);

        return [$fine, $transaction];
    }

    public function test_stale_pending_payment_is_expired_without_webhook(): void
    {
        config(['services.midtrans.server_key' => '']);

        $member = $this->makeMember();
        [$fine, $transaction] = $this->pendingGatewayPayment($member, 10000, now()->subMinutes(10));

        $result = app(\App\Services\Fines\FineManagementService::class)->reconcileGatewayTransactions(10);

        $this->assertSame(1, $result['expired']);
        $this->assertFalse($result['gateway']);
        $this->assertSame(0, $result['checked']);

        $this->assertSame('expired', $transaction->fresh()->status);
        $fine->refresh();
        $this->assertSame('unpaid', $fine->status);
        $this->assertSame(10000, (int) $fine->outstanding_amount);
    }

    public function test_reconcile_pulls_settlement_from_gateway(): void
    {
        $member = $this->makeMember();
        [$fine, $transaction] = $this->pendingGatewayPayment($member, 10000, now()->addMinutes(30));

        Http::fake([
            'api.sandbox.midtrans.com/v2/*' => Http::response([
                'status_code' => '200',
                'transaction_status' => 'settlement',
                'transaction_id' => 'midtrans-rec-1',
                'payment_type' => 'qris',
                'gross_amount' => '10000.00',
            ], 200),
        ]);

        $result = app(\App\Services\Fines\FineManagementService::class)->reconcileGatewayTransactions(10);

        $this->assertTrue($result['gateway']);
        $this->assertSame(1, $result['updated']);
        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertSame('paid', $fine->fresh()->status);

        // Token Snap asli harus tetap ada agar tautan bisa dipakai ulang.
        $this->assertSame('snap-token-keep', $transaction->fresh()->gateway_raw_response['token'] ?? null);
    }

    public function test_reconcile_command_runs_and_reports_counts(): void
    {
        config(['services.midtrans.server_key' => '']);

        $member = $this->makeMember();
        $this->pendingGatewayPayment($member, 5000, now()->subMinutes(1));

        $this->artisan('fines:reconcile-payments', ['--batch' => 5])
            ->expectsOutputToContain('Rekonsiliasi denda')
            ->assertSuccessful();
    }

    public function test_sync_gateway_endpoint_returns_counts(): void
    {
        config(['services.midtrans.server_key' => '']);

        $member = $this->makeMember();
        $this->pendingGatewayPayment($member, 5000, now()->subMinutes(1));

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson('/api/fines/sync-gateway')
            ->assertOk()
            ->assertJsonPath('data.expired', 1)
            ->assertJsonPath('data.gateway', false);
    }

    /**
     * Payload settlement dengan gross_amount berbeda dari nominal terkunci.
     */
    private function settlementFor(FineTransaction $transaction, string $grossAmount): array
    {
        $payload = [
            'order_id' => $transaction->gateway_order_id,
            'status_code' => '200',
            'gross_amount' => $grossAmount,
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-lock-1',
            'payment_type' => 'qris',
        ];

        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].'SB-Mid-server-test'
        );

        return $payload;
    }

    public function test_settlement_credits_only_the_locked_amount(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test']);

        $member = $this->makeMember();
        [$fine, $transaction] = $this->pendingGatewayPayment($member, 10000, now()->addMinutes(30));

        // Gateway melaporkan nominal lebih besar dari yang dikunci saat order dibuat.
        $this->postJson('/api/payments/midtrans/webhook', $this->settlementFor($transaction, '15000.00'))
            ->assertOk();

        $fresh = $transaction->fresh();

        $this->assertSame('paid', $fresh->status);
        $this->assertSame(10000, (int) $fresh->paid_amount);
        $this->assertSame(10000, (int) $fresh->requested_amount);

        $fine->refresh();
        $this->assertSame('paid', $fine->status);
        $this->assertSame(0, (int) $fine->outstanding_amount);
        $this->assertSame(10000, (int) $fine->paid_amount);
    }

    public function test_settlement_below_locked_amount_leaves_a_remainder(): void
    {
        config(['services.midtrans.server_key' => 'SB-Mid-server-test']);

        $member = $this->makeMember();
        [$fine, $transaction] = $this->pendingGatewayPayment($member, 10000, now()->addMinutes(30));

        $this->postJson('/api/payments/midtrans/webhook', $this->settlementFor($transaction, '6000.00'))
            ->assertOk();

        $this->assertSame(6000, (int) $transaction->fresh()->paid_amount);

        $fine->refresh();
        $this->assertSame('partially_paid', $fine->status);
        $this->assertSame(4000, (int) $fine->outstanding_amount);
    }

    public function test_voiding_a_manual_payment_cancels_stale_gateway_links(): void
    {
        $member = $this->makeMember();
        [$fine, $transaction] = $this->paidFine($member, 10000);

        $pending = FineTransaction::create([
            'payment_code' => 'MID-STALE-VOID',
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
            'status' => 'pending',
            'requested_amount' => 10000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => 'fine-stale-void-order',
            'gateway_raw_response' => ['token' => 'stale-token'],
            'expires_at' => now()->addMinutes(30),
        ]);

        $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/transactions/{$transaction->id}/void", [
                'reason' => 'Salah input nominal',
            ])
            ->assertOk();

        $this->assertSame('cancelled', $pending->fresh()->status);
        $this->assertSame('Dibatalkan bersama void pembayaran manual', $pending->fresh()->void_reason);

        $fine->refresh();
        $this->assertSame('unpaid', $fine->status);
        $this->assertSame(10000, (int) $fine->outstanding_amount);
    }
}
