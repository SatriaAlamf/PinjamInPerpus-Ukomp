<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\MembershipType;
use App\Models\Role;
use App\Models\User;
use App\Support\MemberIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * R5 — NIK hanya terbuka untuk pemegang izin `members.identity.view`.
 *
 * Tanpa izin itu, API mengirim `nik_masked` dan menghilangkan `nik` penuh.
 * Penyaringan dilakukan di titik serialisasi (Member::toArray) supaya semua
 * endpoint ikut aman.
 */
class MemberNikVisibilityTest extends TestCase
{
    use RefreshDatabase;

    private const NIK = '3273010100010089';

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }

    private function makeStaff(string $rbacSlug): User
    {
        $user = User::create([
            'name' => 'Staff '.$rbacSlug,
            'email' => $rbacSlug.'-nik@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'staff',
            'role_id' => Role::where('slug', $rbacSlug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(string $name = 'Anggota NIK'): Member
    {
        $type = MembershipType::where('code', 'UMUM')->firstOrFail();

        return Member::createWithGeneratedId([
            'account_type' => 'member',
            'membership_type_id' => $type->id,
            'name' => $name,
            'phone' => '081200000099',
            'address' => 'Jl. NIK 9',
            'type' => 'Umum',
            'status' => 'active',
            'nik' => self::NIK,
        ]);
    }

    public function test_member_manager_sees_full_nik_and_masked_version(): void
    {
        $staff = $this->makeStaff('member_manager');
        $member = $this->makeMember();

        $this->actingAs($staff, 'sanctum')
            ->getJson("/api/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('data.nik', self::NIK)
            ->assertJsonPath('data.nik_masked', MemberIdentity::maskNik(self::NIK));
    }

    public function test_kasir_only_gets_masked_nik_on_detail(): void
    {
        $kasir = $this->makeStaff('kasir');
        $member = $this->makeMember();

        $response = $this->actingAs($kasir, 'sanctum')
            ->getJson("/api/members/{$member->id}")
            ->assertOk()
            ->assertJsonPath('data.nik_masked', MemberIdentity::maskNik(self::NIK));

        $this->assertArrayNotHasKey('nik', $response->json('data'));
    }

    public function test_kasir_does_not_get_full_nik_from_list_or_search(): void
    {
        $kasir = $this->makeStaff('kasir');
        $member = $this->makeMember('Anggota Pencarian');

        $list = $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/members?search=Anggota Pencarian')
            ->assertOk();

        $first = $list->json('data.0');
        $this->assertIsArray($first);
        $this->assertArrayNotHasKey('nik', $first);
        $this->assertSame(MemberIdentity::maskNik(self::NIK), $first['nik_masked']);

        $search = $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/members/search?q=Anggota Pencarian')
            ->assertOk();

        $result = $search->json('data.results.0');
        $this->assertIsArray($result);
        $this->assertNull($result['nik']);
        $this->assertSame(MemberIdentity::maskNik(self::NIK), $result['nik_masked']);
    }

    public function test_applicant_sees_own_nik_while_other_staff_get_masked(): void
    {
        $applicant = User::create([
            'name' => 'Pemohon NIK',
            'email' => 'pemohon-nik@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $application = MembershipApplication::create([
            'user_id' => $applicant->id,
            'membership_type_id' => MembershipType::where('code', 'UMUM')->value('id'),
            'full_name' => 'Pemohon NIK',
            'phone' => '081200000098',
            'address' => 'Jl. Pengajuan NIK 9',
            'identity_type' => 'KTP',
            'nik' => self::NIK,
            'status' => 'pending',
        ]);

        // Pemilik pengajuan tetap melihat NIK miliknya sendiri.
        $this->actingAs($applicant, 'sanctum')
            ->getJson('/api/membership/my-application')
            ->assertOk()
            ->assertJsonPath('data.nik', self::NIK);

        // Staff tanpa izin (kasir) tidak boleh melihat NIK utuh.
        $kasir = $this->makeStaff('kasir');
        $response = $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/membership-applications/'.$application->id);

        // Kasir tidak punya izin melihat pengajuan sama sekali (403) atau
        // menerima data tanpa NIK; keduanya aman. Yang dilarang: NIK utuh.
        if ($response->status() === 200) {
            $this->assertArrayNotHasKey('nik', $response->json('data'));
            $this->assertSame(MemberIdentity::maskNik(self::NIK), $response->json('data.nik_masked'));
        } else {
            $response->assertStatus(403);
        }
    }

    public function test_mask_keeps_first_four_and_last_two_digits(): void
    {
        $this->assertSame('3273**********89', MemberIdentity::maskNik(self::NIK));
        $this->assertSame('******', MemberIdentity::maskNik('123456'));
        $this->assertNull(MemberIdentity::maskNik(null));
        $this->assertNull(MemberIdentity::maskNik('   '));
    }
}
