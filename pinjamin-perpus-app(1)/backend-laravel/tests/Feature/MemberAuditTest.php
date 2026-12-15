<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * R4 — jejak audit perubahan data anggota dan verifikasi identitas fisik.
 */
class MemberAuditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }

    private function makeStaff(string $rbacSlug = 'member_manager'): User
    {
        $user = User::create([
            'name' => 'Staf Audit',
            'email' => $rbacSlug.'-audit@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'staff',
            'role_id' => Role::where('slug', $rbacSlug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(array $overrides = []): Member
    {
        $type = MembershipType::where('code', 'UMUM')->firstOrFail();

        return Member::createWithGeneratedId(array_merge([
            'account_type' => 'member',
            'membership_type_id' => $type->id,
            'name' => 'Anggota Audit',
            'phone' => '081200000101',
            'address' => 'Jl. Audit 1',
            'type' => 'Umum',
            'status' => 'active',
            'nik' => '3273010100010101',
            'identity_type' => 'KTP',
        ], $overrides));
    }

    public function test_update_is_recorded_with_masked_nik(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();

        $this->actingAs($staff, 'sanctum')
            ->putJson("/api/members/{$member->id}", [
                'name' => 'Anggota Audit Baru',
                'phone' => '081200000102',
            ])
            ->assertOk();

        $log = \App\Models\TransactionAuditLog::where('action', 'member.updated')
            ->where('subject_id', $member->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame('Anggota Audit', $log->before['name']);
        $this->assertSame('Anggota Audit Baru', $log->after['name']);
        $this->assertStringContainsString('name', (string) $log->notes);

        // NIK tidak boleh tersimpan utuh di log audit.
        $this->assertSame('3273**********01', $log->after['nik']);
        $this->assertStringNotContainsString('3273010100010101', json_encode($log->after));
    }

    public function test_update_without_changes_writes_no_audit_row(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();

        $this->actingAs($staff, 'sanctum')
            ->putJson("/api/members/{$member->id}", ['name' => 'Anggota Audit'])
            ->assertOk();

        $this->assertSame(0, \App\Models\TransactionAuditLog::where('action', 'member.updated')->count());
    }

    public function test_audit_log_lists_changes_and_verification(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();

        $this->actingAs($staff, 'sanctum')
            ->putJson("/api/members/{$member->id}", ['name' => 'Nama Riwayat'])
            ->assertOk();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/members/{$member->id}/verify-identity", [
                'identity_checked_type' => 'KTP',
                'identity_check_confirmed' => true,
                'note' => 'Diperiksa di meja',
            ])
            ->assertOk();

        $response = $this->actingAs($staff, 'sanctum')
            ->getJson("/api/members/{$member->id}/audit-logs")
            ->assertOk();

        $logs = $response->json('data.logs');
        $actions = array_column($logs, 'action');

        $this->assertContains('member.updated', $actions);
        $this->assertContains('member.identity_verified', $actions);

        $verified = collect($logs)->firstWhere('action', 'member.identity_verified');
        $this->assertSame('Staf Audit', $verified['actor_name']);
        $this->assertSame('Diperiksa di meja', $verified['notes']);

        $updated = collect($logs)->firstWhere('action', 'member.updated');
        $this->assertContains('name', $updated['changed_fields']);
    }

    public function test_verify_identity_records_officer_time_and_method(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/members/{$member->id}/verify-identity", [
                'identity_checked_type' => 'ktp',
                'identity_check_confirmed' => true,
                'note' => 'KTP asli diperiksa di meja layanan',
            ])
            ->assertOk()
            ->assertJsonPath('data.identity_checked_type', 'KTP')
            ->assertJsonPath('data.identity_verified_by', $staff->id);

        $member->refresh();
        $this->assertNotNull($member->identity_verified_at);
        $this->assertSame($staff->id, (int) $member->identity_verified_by);
        $this->assertSame('physical_document', $member->identity_verification_method);

        $log = \App\Models\TransactionAuditLog::where('action', 'member.identity_verified')
            ->where('subject_id', $member->id)
            ->firstOrFail();

        $this->assertSame('KTP', $log->after['identity_checked_type']);
        $this->assertSame('KTP asli diperiksa di meja layanan', $log->notes);
    }

    public function test_verify_ktp_requires_nik_first(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember(['nik' => null]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/members/{$member->id}/verify-identity", [
                'identity_checked_type' => 'KTP',
                'identity_check_confirmed' => true,
            ])
            ->assertStatus(422);

        $this->assertNull($member->fresh()->identity_verified_at);
    }

    public function test_verify_identity_requires_confirmation_of_physical_check(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember();

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/members/{$member->id}/verify-identity", [
                'identity_checked_type' => 'KTP',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['identity_check_confirmed']);

        $this->assertNull($member->fresh()->identity_verified_at);
    }

    public function test_verify_other_document_requires_document_number(): void
    {
        $staff = $this->makeStaff();
        $member = $this->makeMember(['nik' => null, 'identity_number' => null]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/members/{$member->id}/verify-identity", [
                'identity_checked_type' => 'SIM',
                'identity_check_confirmed' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['identity_number']);
    }
}
