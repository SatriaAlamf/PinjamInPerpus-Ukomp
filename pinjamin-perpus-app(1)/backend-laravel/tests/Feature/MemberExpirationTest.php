<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\MembershipType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * R6 — status keanggotaan kedaluwarsa.
 */
class MemberExpirationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }

    private function makeMember(array $overrides = []): Member
    {
        $type = MembershipType::where('code', 'UMUM')->firstOrFail();

        return Member::createWithGeneratedId(array_merge([
            'account_type' => 'member',
            'membership_type_id' => $type->id,
            'name' => 'Anggota Uji',
            'phone' => '081200000201',
            'address' => 'Jl. Uji 2',
            'type' => 'Umum',
            'status' => 'active',
        ], $overrides));
    }

    public function test_command_expires_only_members_past_their_expiry(): void
    {
        $past = $this->makeMember([
            'name' => 'Lewat',
            'membership_expires_at' => now()->subDay()->toDateString(),
        ]);
        $future = $this->makeMember([
            'name' => 'Masih Berlaku',
            'membership_expires_at' => now()->addYear()->toDateString(),
        ]);
        $open = $this->makeMember(['name' => 'Tanpa Batas']);

        $this->artisan('members:expire')->assertSuccessful();

        $this->assertSame('expired', $past->fresh()->status);
        $this->assertSame('active', $future->fresh()->status);
        $this->assertSame('active', $open->fresh()->status);

        $log = \App\Models\TransactionAuditLog::where('action', 'membership.expired')
            ->where('subject_id', $past->id)
            ->first();
        $this->assertNotNull($log);
        $this->assertSame('system', $log->actor_type);
    }

    public function test_dry_run_changes_nothing(): void
    {
        $member = $this->makeMember([
            'membership_expires_at' => now()->subDays(3)->toDateString(),
        ]);

        $this->artisan('members:expire', ['--dry-run' => true])->assertSuccessful();

        $this->assertSame('active', $member->fresh()->status);
        $this->assertSame(0, \App\Models\TransactionAuditLog::where('action', 'membership.expired')->count());
    }

    public function test_command_is_idempotent(): void
    {
        $member = $this->makeMember([
            'membership_expires_at' => now()->subDay()->toDateString(),
        ]);

        $this->artisan('members:expire')->assertSuccessful();
        $this->artisan('members:expire')->assertSuccessful();

        $this->assertSame('expired', $member->fresh()->status);
        $this->assertSame(1, \App\Models\TransactionAuditLog::where('action', 'membership.expired')->count());
    }

    public function test_expired_member_loses_member_features_but_keeps_account(): void
    {
        $user = User::create([
            'name' => 'Anggota Expired',
            'email' => 'expired@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $member = $this->makeMember([
            'user_id' => $user->id,
            'member_id' => 'M201',
            'membership_expires_at' => now()->subDay()->toDateString(),
            'status' => 'expired',
        ]);

        $this->assertFalse($member->canUseMemberFeatures());
        $this->assertFalse($user->fresh()->hasActiveMembership());
        // Akun tetap aktif: yang berakhir hanya keanggotaan.
        $this->assertSame('active', $user->fresh()->status);
    }

    public function test_expired_member_may_submit_a_new_application(): void
    {
        $user = User::create([
            'name' => 'Anggota Lama',
            'email' => 'anggota-lama@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // NIK lama tidak boleh hilang saat pengajuan ulang.
        $this->makeMember([
            'user_id' => $user->id,
            'member_id' => 'M202',
            'nik' => '3273010100010202',
            'status' => 'expired',
            'membership_expires_at' => now()->subMonth()->toDateString(),
        ]);

        $type = MembershipType::where('code', 'UMUM')->firstOrFail();

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/member/apply-membership', [
                'membership_type_id' => $type->id,
                'full_name' => 'Anggota Lama',
                'phone' => '081200000202',
                'address' => 'Jl. Pengajuan Ulang 2',
                'identity_type' => 'KTM',
                'identity_number' => '2021009999',
            ])
            ->assertStatus(201);

        $member = Member::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('pending', $member->status);
        $this->assertSame('3273010100010202', $member->nik);
    }

    public function test_approval_clears_past_expiry(): void
    {
        $staffUser = User::create([
            'name' => 'Staf Approve',
            'email' => 'approve-expiry@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'staff',
            'role_id' => Role::where('slug', 'member_manager')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        Admin::create(['user_id' => $staffUser->id]);

        $applicant = User::create([
            'name' => 'Pemohon Ulang',
            'email' => 'pemohon-ulang@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $type = MembershipType::where('code', 'UMUM')->firstOrFail();

        $member = $this->makeMember([
            'user_id' => $applicant->id,
            'member_id' => 'M203',
            'status' => 'expired',
            'membership_expires_at' => now()->subYear()->toDateString(),
        ]);

        $application = MembershipApplication::create([
            'user_id' => $applicant->id,
            'membership_type_id' => $type->id,
            'full_name' => 'Pemohon Ulang',
            'phone' => '081200000203',
            'address' => 'Jl. Pengajuan Ulang 3',
            'identity_type' => 'KTP',
            'nik' => '3273010100010203',
            'status' => 'pending',
        ]);

        $this->actingAs($staffUser, 'sanctum')
            ->postJson("/api/membership-applications/{$application->id}/review", [
                'action' => 'approve',
            ])
            ->assertOk();

        $member->refresh();
        $this->assertSame('active', $member->status);
        $this->assertNull($member->membership_expires_at);
    }
}
