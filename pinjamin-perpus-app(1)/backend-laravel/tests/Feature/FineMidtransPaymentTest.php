<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Pembayaran denda memakai Midtrans Snap (sandbox), bukan Xendit.
 *
 * Cakupan: pembuatan transaksi dari web-staff dan mobile, verifikasi signature
 * webhook, perubahan status denda menjadi lunas, dan order tak dikenal.
 */
class FineMidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const SERVER_KEY = 'SB-Mid-server-test';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config([
            'services.midtrans.server_key' => self::SERVER_KEY,
            'services.midtrans.base_url' => 'https://app.sandbox.midtrans.com',
            'services.midtrans.api_base_url' => 'https://api.sandbox.midtrans.com',
            'services.midtrans.callback_base_url' => 'https://contoh-perpus.loca.lt',
            'services.midtrans.expiry_minutes' => 60,
        ]);
    }

    private function makeStaff(): User
    {
        $user = User::create([
            'name' => 'Kasir Denda '.random_int(1, 999),
            'email' => 'kasir-denda-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    /**
     * @return array{0:Member,1:FineCase}
     */
    private function makeMemberWithFine(): array
    {
        $user = User::create([
            'name' => 'Anggota Denda',
            'email' => 'anggota-denda-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $member = Member::create([
            'user_id' => $user->id,
            'member_id' => 'M'.random_int(10000, 99999),
            'name' => $user->name,
            'email' => $user->email,
            'phone' => '081200000000',
            'password' => Hash::make('Password123'),
            'type' => 'Umum',
            'account_type' => 'member',
            'status' => 'active',
            'fines' => 25000,
            'is_blocked_by_fine' => false,
        ]);

        $book = Book::create([
            'title' => 'Buku Denda Midtrans '.random_int(1, 99999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'MD-'.random_int(100000, 999999),
            'category_id' => Category::firstOrCreate(['name' => 'Midtrans Test'])->id,
            'stock' => 0,
        ]);

        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now()->subDays(20)->toDateString(),
            'due_date' => now()->subDays(10)->toDateString(),
            'return_date' => now()->subDays(5)->toDateString(),
            'status' => 'returned',
            'source' => 'web_staff',
        ]);

        $fine = FineCase::create([
            'code' => 'FC-MID-'.random_int(1000, 9999),
            'member_id' => $member->id,
            'borrowing_id' => $borrowing->id,
            'status' => 'unpaid',
            'origin' => 'automatic',
            'subtotal_amount' => 25000,
            'paid_amount' => 0,
            'outstanding_amount' => 25000,
            'currency' => 'IDR',
            'issued_at' => now(),
        ]);

        // Baris tagihan seperti yang dibuat FineCalculatorService pada data nyata.
        \App\Models\FineCharge::create([
            'fine_case_id' => $fine->id,
            'type' => 'late',
            'calculation_mode' => 'fixed',
            'description' => 'Terlambat 10 hari',
            'quantity' => 10,
            'unit_amount' => 2500,
            'amount' => 25000,
        ]);

        return [$member, $fine];
    }

    private function fakeSnap(): void
    {
        Http::fake([
            'app.sandbox.midtrans.com/snap/v1/transactions' => Http::response([
                'token' => 'snap-token-abc',
                'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-abc',
            ], 201),
        ]);
    }

    private function signedPayload(array $overrides = []): array
    {
        $payload = array_merge([
            'order_id' => 'fine-order-test',
            'status_code' => '200',
            'gross_amount' => '25000.00',
            'transaction_status' => 'settlement',
            'transaction_id' => 'midtrans-trx-1',
            'payment_type' => 'qris',
        ], $overrides);

        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].self::SERVER_KEY
        );

        return $payload;
    }

    public function test_staff_can_create_midtrans_snap_transaction(): void
    {
        $this->fakeSnap();
        [, $fine] = $this->makeMemberWithFine();

        $response = $this->actingAs($this->makeStaff(), 'sanctum')
            ->postJson("/api/fines/{$fine->id}/pay-midtrans")
            ->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.token', 'snap-token-abc')
            ->assertJsonPath('data.redirect_url', 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-abc');

        $orderId = $response->json('data.order_id');

        $this->assertDatabaseHas('fine_transactions', [
            'fine_case_id' => $fine->id,
            'method' => 'midtrans',
            'gateway_provider' => 'midtrans',
            'status' => 'pending',
            'gateway_order_id' => $orderId,
        ]);

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/snap/v1/transactions')
                && $request['transaction_details']['gross_amount'] === 25000
                && $request->hasHeader('Authorization');
        });
    }

    public function test_member_can_create_midtrans_payment_from_mobile(): void
    {
        $this->fakeSnap();
        [$member, $fine] = $this->makeMemberWithFine();

        $this->actingAs($member->user, 'sanctum')
            ->postJson("/api/mobile/fines/{$fine->id}/pay-midtrans")
            ->assertCreated()
            ->assertJsonPath('data.redirect_url', 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-abc')
            ->assertJsonPath('data.invoice_url', 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-abc');

        $this->assertDatabaseHas('fine_transactions', [
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
        ]);
    }

    public function test_webhook_rejects_invalid_signature(): void
    {
        $this->postJson('/api/payments/midtrans/webhook', [
            'order_id' => 'fine-order-test',
            'status_code' => '200',
            'gross_amount' => '25000.00',
            'transaction_status' => 'settlement',
            'signature_key' => 'palsu',
        ])->assertStatus(403);
    }

    public function test_webhook_settlement_marks_fine_paid(): void
    {
        [$member, $fine] = $this->makeMemberWithFine();

        $transaction = FineTransaction::create([
            'payment_code' => 'MID-TEST-1',
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
            'status' => 'pending',
            'requested_amount' => 25000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => 'fine-order-test',
            'gateway_raw_response' => [],
            'expires_at' => now()->addHour(),
        ]);

        $this->postJson('/api/payments/midtrans/webhook', $this->signedPayload())
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertSame('paid', $transaction->fresh()->status);
        $this->assertSame(25000, (int) $transaction->fresh()->paid_amount);

        $fine->refresh();
        $this->assertSame('paid', $fine->status);
        $this->assertSame(0, (int) $fine->outstanding_amount);

        $this->assertSame(0, (int) $member->fresh()->fines);
    }

    public function test_webhook_ignores_unknown_order_id_with_200(): void
    {
        $this->postJson('/api/payments/midtrans/webhook', $this->signedPayload([
            'order_id' => 'order-yang-tidak-ada',
        ]))->assertOk()->assertJsonPath('success', true);
    }

    public function test_pending_transactions_are_synced_from_midtrans_status_api(): void
    {
        [$member, $fine] = $this->makeMemberWithFine();

        FineTransaction::create([
            'payment_code' => 'MID-SYNC-1',
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
            'status' => 'pending',
            'requested_amount' => 25000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => 'fine-order-sync',
            'gateway_raw_response' => [],
            'expires_at' => now()->addHour(),
        ]);

        Http::fake([
            'api.sandbox.midtrans.com/v2/fine-order-sync/status' => Http::response([
                'status_code' => '200',
                'transaction_status' => 'settlement',
                'transaction_id' => 'midtrans-trx-sync',
                'payment_type' => 'qris',
                'gross_amount' => '25000.00',
            ], 200),
        ]);

        $updated = app(\App\Services\Fines\FineManagementService::class)
            ->syncPendingGatewayTransactions();

        $this->assertSame(1, $updated);
        $this->assertSame('paid', FineTransaction::where('payment_code', 'MID-SYNC-1')->value('status'));
        $this->assertSame('paid', $fine->fresh()->status);
    }

    public function test_webhook_expire_marks_transaction_expired(): void
    {
        [$member, $fine] = $this->makeMemberWithFine();

        $transaction = FineTransaction::create([
            'payment_code' => 'MID-TEST-2',
            'fine_case_id' => $fine->id,
            'member_id' => $member->id,
            'method' => 'midtrans',
            'status' => 'pending',
            'requested_amount' => 25000,
            'paid_amount' => 0,
            'currency' => 'IDR',
            'gateway_provider' => 'midtrans',
            'gateway_order_id' => 'fine-order-test',
            'gateway_raw_response' => [],
            'expires_at' => now()->addHour(),
        ]);

        $this->postJson('/api/payments/midtrans/webhook', $this->signedPayload([
            'transaction_status' => 'expire',
        ]))->assertOk();

        $this->assertSame('expired', $transaction->fresh()->status);
        $this->assertSame('unpaid', $fine->fresh()->status);
    }
}
