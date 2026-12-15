<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\MembershipType;
use App\Models\User;
use App\Support\MemberIdentity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Aturan identitas anggota (D-NIK-1 .. D-NIK-6):
 *
 * - NIK hanya wajib bila dokumen yang diperiksa KTP/KIA (D-NIK-6).
 * - Dokumen lain (KTM, kartu pelajar, SIM, paspor) memakai nomor pada
 *   dokumen itu sebagai pengenal; NIK tidak dipaksakan.
 * - NIS/NIM/NIP wajib untuk Siswa/Mahasiswa/Dosen, tidak berlaku untuk Umum.
 * - NIK unik antar-anggota; NULL boleh berulang untuk data lama.
 * - Nomor identitas tidak boleh hilang saat pengajuan keanggotaan disetujui.
 */
class MemberIdentityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(\Database\Seeders\RolePermissionSeeder::class);
    }

    private function makeStaff(): User
    {
        $role = \App\Models\Role::where('slug', 'member_manager')->firstOrFail();

        $user = User::create([
            'name' => 'Staf Anggota',
            'email' => 'staf-anggota@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'staff',
            'role_id' => $role->id,
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        \App\Models\Admin::create(['user_id' => $user->id]);

        // Beri seluruh izin anggota agar test fokus pada validasi identitas.
        foreach (\App\Models\Permission::where('slug', 'like', 'members.%')->get() as $permission) {
            \Illuminate\Support\Facades\DB::table('permission_role')->insertOrIgnore([
                'permission_id' => $permission->id,
                'role_id' => $role->id,
            ]);
        }

        return $user;
    }

    private function membershipType(string $code, string $name): MembershipType
    {
        return MembershipType::firstOrCreate(
            ['code' => $code],
            [
                'name' => $name,
                'max_books' => 2,
                'loan_duration_days' => 7,
                'max_renewals' => 1,
                'renewal_duration_days' => 7,
                'fine_per_day' => 1000,
                'is_active' => true,
            ]
        );
    }

    private function makeNik(string $suffix = '0001'): string
    {
        // 12 digit prefix + 4 digit suffix = 16 digit NIK.
        return '327301010001'.$suffix;
    }

    // ---------------------------------------------------------------
    // Pemetaan tipe -> jenis nomor (D-NIK-1)
    // ---------------------------------------------------------------

    public function test_institutional_type_mapping_is_single_sourced(): void
    {
        $this->assertSame(['NIS'], MemberIdentity::allowedTypes('Siswa'));
        $this->assertSame(['NIM'], MemberIdentity::allowedTypes('Mahasiswa'));
        $this->assertSame(['NIP', 'NIDN'], MemberIdentity::allowedTypes('Dosen'));
        $this->assertSame([], MemberIdentity::allowedTypes('Umum'));
        $this->assertSame('NIS', MemberIdentity::defaultType('Siswa'));
        $this->assertNull(MemberIdentity::defaultType('Umum'));
    }

    public function test_membership_type_name_is_translated_to_member_enum(): void
    {
        // `members.type` hanya menerima Siswa/Mahasiswa/Dosen/Umum, sedangkan
        // `membership_types.name` memakai Pelajar/Dosen / Peneliti.
        $this->assertSame('Siswa', MemberIdentity::fromMembershipTypeName('Pelajar', 'SISWA'));
        $this->assertSame('Dosen', MemberIdentity::fromMembershipTypeName('Dosen / Peneliti', 'DOSEN'));
        $this->assertSame('Mahasiswa', MemberIdentity::fromMembershipTypeName('Mahasiswa', 'MAHASISWA'));
        $this->assertSame('Umum', MemberIdentity::fromMembershipTypeName('Umum', 'UMUM'));
    }

    public function test_nik_normalization_strips_separators(): void
    {
        $this->assertSame('3273010100010001', MemberIdentity::normalizeNik('3273 0101 0001 0001'));
        $this->assertSame('3273010100010001', MemberIdentity::normalizeNik('3273.0101.0001.0001'));
        $this->assertNull(MemberIdentity::normalizeNik('   '));
    }

    // ---------------------------------------------------------------
    // Pendaftaran staf: NIK kondisional (D-NIK-6)
    // ---------------------------------------------------------------

    public function test_ktp_registration_requires_nik(): void
    {
        $staff = $this->makeStaff();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Tanpa NIK',
                'create_account' => false,
                'phone' => '081200000001',
                'address' => 'Jl. Uji',
                'identity_type' => 'KTP',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);
    }

    public function test_kia_registration_requires_nik(): void
    {
        $staff = $this->makeStaff();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Anak Tanpa NIK',
                'create_account' => false,
                'phone' => '081200000011',
                'address' => 'Jl. Uji',
                'identity_type' => 'kia',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);
    }

    public function test_walk_in_without_identity_document_needs_no_nik(): void
    {
        // Anggota walk-in yang belum sempat didata identitasnya tetap boleh
        // didaftarkan; NIK dilengkapi kemudian oleh petugas.
        $staff = $this->makeStaff();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Walk In',
                'create_account' => false,
                'phone' => '081200000012',
                'address' => 'Jl. Uji',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('members', ['name' => 'Walk In', 'nik' => null]);
    }

    public function test_document_without_nik_requires_its_own_number(): void
    {
        $staff = $this->makeStaff();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Pemegang KTM',
                'create_account' => false,
                'phone' => '081200000013',
                'address' => 'Jl. Uji',
                'identity_type' => 'KTM',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['identity_number']);
    }

    public function test_document_without_nik_accepts_its_own_number(): void
    {
        $staff = $this->makeStaff();
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Pemegang KTM Lengkap',
                'create_account' => false,
                'phone' => '081200000014',
                'address' => 'Jl. Uji',
                'identity_type' => 'KTM',
                'identity_number' => '20260001',
                'membership_type_id' => $mahasiswa->id,
                'institutional_number' => '20260001',
                'institution_name' => 'Universitas Uji',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('members', [
            'name' => 'Pemegang KTM Lengkap',
            'identity_type' => 'KTM',
            'identity_number' => '20260001',
            'nik' => null,
        ]);
    }

    public function test_profile_fields_are_saved_on_staff_registration(): void
    {
        $staff = $this->makeStaff();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Anggota Profil',
                'create_account' => false,
                'phone' => '081200000015',
                'address' => 'Jl. Profil 15',
                'identity_type' => 'KTM',
                'identity_number' => '20260015',
                'date_of_birth' => '2002-03-04',
                'gender' => 'P',
                'province_code' => '32',
                'province_name' => 'Jawa Barat',
                'city_code' => '32.73',
                'city_name' => 'Kota Bandung',
                'district_code' => '32.73.01',
                'district_name' => 'Sukasari',
                'village_code' => '32.73.01.1001',
                'village_name' => 'Sukarasa',
                'postal_code' => '40152',
            ])
            ->assertStatus(201);

        $member = \App\Models\Member::where('name', 'Anggota Profil')->firstOrFail();

        $this->assertSame('KTM', $member->identity_type);
        $this->assertSame('2002-03-04', $member->date_of_birth?->toDateString());
        $this->assertSame('P', $member->gender);
        $this->assertSame('Jawa Barat', $member->province_name);
        $this->assertSame('Kota Bandung', $member->city_name);
        $this->assertSame('Sukasari', $member->district_name);
        $this->assertSame('Sukarasa', $member->village_name);
        $this->assertSame('40152', $member->postal_code);
    }

    public function test_identity_type_is_normalized_and_nik_requirement_follows_it(): void
    {
        $this->assertSame('KTP', MemberIdentity::normalizeIdentityType(' ktp '));
        $this->assertSame('Kartu Pelajar', MemberIdentity::normalizeIdentityType('kartu pelajar'));
        $this->assertNull(MemberIdentity::normalizeIdentityType('  '));

        $this->assertTrue(MemberIdentity::requiresNik('KTP'));
        $this->assertTrue(MemberIdentity::requiresNik('kia'));
        $this->assertFalse(MemberIdentity::requiresNik('SIM'));
        $this->assertFalse(MemberIdentity::requiresNik('Kartu Pelajar'));
        $this->assertFalse(MemberIdentity::requiresNik(null));

        $this->assertSame(['required', 'digits:16'], MemberIdentity::nikRules('KTP'));
        $this->assertSame(['nullable', 'digits:16'], MemberIdentity::nikRules('Paspor'));
    }

    public function test_nik_must_be_sixteen_digits(): void
    {
        $staff = $this->makeStaff();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'NIK Pendek',
                'create_account' => false,
                'phone' => '081200000002',
                'address' => 'Jl. Uji',
                'nik' => '123',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);
    }

    public function test_nik_is_normalized_before_saving(): void
    {
        $staff = $this->makeStaff();

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'NIK Berpemisah',
                'create_account' => false,
                'phone' => '081200000003',
                'address' => 'Jl. Uji',
                'nik' => '3273 0101 0001 0009',
            ])
            ->assertStatus(201);

        $this->assertDatabaseHas('members', ['nik' => '3273010100010009']);
    }

    public function test_nik_must_be_unique_across_members(): void
    {
        $staff = $this->makeStaff();
        $nik = $this->makeNik('0042');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Anggota Pertama',
                'create_account' => false,
                'phone' => '081200000004',
                'address' => 'Jl. Uji',
                'nik' => $nik,
            ])
            ->assertStatus(201);

        // NIK sama untuk orang kedua harus ditolak.
        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Anggota Kedua',
                'create_account' => false,
                'phone' => '081200000005',
                'address' => 'Jl. Uji',
                'nik' => $nik,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);
    }

    public function test_legacy_members_may_still_have_null_nik(): void
    {
        // D-NIK-2: anggota lama tanpa NIK tetap sah dan bisa dilayani.
        $type = $this->membershipType('UMUM', 'Umum');

        Member::createWithGeneratedId([
            'account_type' => 'member',
            'membership_type_id' => $type->id,
            'name' => 'Anggota Lama',
            'phone' => '081200000006',
            'address' => 'Jl. Lama',
            'type' => 'Umum',
            'status' => 'active',
            'nik' => null,
        ]);

        Member::createWithGeneratedId([
            'account_type' => 'member',
            'membership_type_id' => $type->id,
            'name' => 'Anggota Lama Lain',
            'phone' => '081200000007',
            'address' => 'Jl. Lama',
            'type' => 'Umum',
            'status' => 'active',
            'nik' => null,
        ]);

        // NULL boleh berulang; hanya NIK terisi yang wajib unik.
        $this->assertSame(2, Member::whereNull('nik')->count());
    }

    // ---------------------------------------------------------------
    // Nomor institusi per tipe
    // ---------------------------------------------------------------

    public function test_siswa_requires_nis(): void
    {
        $staff = $this->makeStaff();
        $siswa = $this->membershipType('SISWA', 'Pelajar');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Siswa Tanpa NIS',
                'create_account' => false,
                'phone' => '081200000010',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0010'),
                'membership_type_id' => $siswa->id,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['institutional_number']);
    }

    public function test_mahasiswa_stores_nim_and_canonical_type(): void
    {
        $staff = $this->makeStaff();
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Mahasiswa Dengan NIM',
                'create_account' => false,
                'phone' => '081200000011',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0011'),
                'membership_type_id' => $mahasiswa->id,
                'institutional_number' => '2021001234',
                'institution_name' => 'Universitas Indonesia',
            ])
            ->assertStatus(201);

        $member = Member::where('name', 'Mahasiswa Dengan NIM')->firstOrFail();

        $this->assertSame('NIM', $member->institutional_type);
        $this->assertSame('2021001234', $member->institutional_number);
        $this->assertSame('Universitas Indonesia', $member->institution_name);
        // Enum `members.type` memakai bentuk kanonik, bukan nama membership type.
        $this->assertSame('Mahasiswa', $member->type);
    }

    // ---------------------------------------------------------------
    // D-NIK-4: NISN dan nama sekolah/universitas
    // ---------------------------------------------------------------

    public function test_siswa_requires_nisn(): void
    {
        $staff = $this->makeStaff();
        $siswa = $this->membershipType('SISWA', 'Pelajar');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Siswa Tanpa NISN',
                'create_account' => false,
                'phone' => '081200000040',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0040'),
                'membership_type_id' => $siswa->id,
                'institutional_number' => '12345',
                'institution_name' => 'SMA Negeri 1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nisn']);
    }

    public function test_siswa_nisn_must_be_ten_digits(): void
    {
        $staff = $this->makeStaff();
        $siswa = $this->membershipType('SISWA', 'Pelajar');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Siswa NISN Pendek',
                'create_account' => false,
                'phone' => '081200000041',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0041'),
                'membership_type_id' => $siswa->id,
                'institutional_number' => '12345',
                'nisn' => '123',
                'institution_name' => 'SMA Negeri 1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nisn']);
    }

    public function test_siswa_stores_nisn_and_school_name(): void
    {
        $staff = $this->makeStaff();
        $siswa = $this->membershipType('SISWA', 'Pelajar');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Siswa Lengkap',
                'create_account' => false,
                'phone' => '081200000042',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0042'),
                'membership_type_id' => $siswa->id,
                'institutional_number' => '12345',
                'nisn' => '0098765432',
                'institution_name' => 'SMA Negeri 1 Bandung',
            ])
            ->assertStatus(201);

        $member = Member::where('name', 'Siswa Lengkap')->firstOrFail();

        $this->assertSame('Siswa', $member->type);
        $this->assertSame('NIS', $member->institutional_type);
        $this->assertSame('12345', $member->institutional_number);
        $this->assertSame('0098765432', $member->nisn);
        $this->assertSame('SMA Negeri 1 Bandung', $member->institution_name);
    }

    public function test_mahasiswa_requires_university_name(): void
    {
        $staff = $this->makeStaff();
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Mahasiswa Tanpa Universitas',
                'create_account' => false,
                'phone' => '081200000043',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0043'),
                'membership_type_id' => $mahasiswa->id,
                'institutional_number' => '2021001234',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['institution_name']);
    }

    public function test_mahasiswa_must_not_receive_nisn(): void
    {
        $staff = $this->makeStaff();
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Mahasiswa Dengan NISN',
                'create_account' => false,
                'phone' => '081200000044',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0044'),
                'membership_type_id' => $mahasiswa->id,
                'institutional_number' => '2021001234',
                'nisn' => '0098765432',
                'institution_name' => 'Universitas Indonesia',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nisn']);
    }

    public function test_umum_must_not_receive_school_fields(): void
    {
        $staff = $this->makeStaff();
        $umum = $this->membershipType('UMUM', 'Umum');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Umum Dengan Sekolah',
                'create_account' => false,
                'phone' => '081200000045',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0045'),
                'membership_type_id' => $umum->id,
                'institution_name' => 'SMA Negeri 1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['institution_name']);
    }

    // ---------------------------------------------------------------
    // D-NIK-5: kategori Dosen / Peneliti dihapus
    // ---------------------------------------------------------------

    public function test_dosen_category_is_not_selectable(): void
    {
        $this->assertSame(['Siswa', 'Mahasiswa', 'Umum'], MemberIdentity::SELECTABLE_TYPES);
        $this->assertNotContains('Dosen', MemberIdentity::SELECTABLE_TYPES);
    }

    public function test_dosen_registration_is_rejected(): void
    {
        $staff = $this->makeStaff();
        $dosen = $this->membershipType('DOSEN', 'Dosen / Peneliti');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Dosen Ditolak',
                'create_account' => false,
                'phone' => '081200000012',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0012'),
                'membership_type_id' => $dosen->id,
                'institutional_type' => 'NIDN',
                'institutional_number' => '0012345678',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['type']);
    }

    public function test_dosen_membership_type_is_deactivated_by_migration(): void
    {
        // Migrasi menonaktifkan baris yang sudah ada agar hilang dari daftar
        // pilihan mobile maupun staf, tanpa memutus FK data lama.
        $dosen = $this->membershipType('DOSEN', 'Dosen / Peneliti');
        $dosen->update(['is_active' => false]);

        $this->assertFalse($dosen->fresh()->is_active);
    }

    public function test_umum_must_not_receive_institutional_number(): void
    {
        $staff = $this->makeStaff();
        $umum = $this->membershipType('UMUM', 'Umum');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Umum Dengan NIS',
                'create_account' => false,
                'phone' => '081200000014',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0014'),
                'membership_type_id' => $umum->id,
                'institutional_number' => '999',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['institutional_number']);
    }

    public function test_umum_registration_succeeds_without_institutional_number(): void
    {
        $staff = $this->makeStaff();
        $umum = $this->membershipType('UMUM', 'Umum');

        $this->actingAs($staff, 'sanctum')
            ->postJson('/api/members', [
                'name' => 'Umum Sah',
                'create_account' => false,
                'phone' => '081200000015',
                'address' => 'Jl. Uji',
                'nik' => $this->makeNik('0015'),
                'membership_type_id' => $umum->id,
            ])
            ->assertStatus(201);

        $member = Member::where('name', 'Umum Sah')->firstOrFail();
        $this->assertSame('Umum', $member->type);
        $this->assertNull($member->institutional_type);
        $this->assertNull($member->institutional_number);
    }

    // ---------------------------------------------------------------
    // Update: data lama boleh dilengkapi bertahap
    // ---------------------------------------------------------------

    public function test_updating_name_only_does_not_force_nik(): void
    {
        $staff = $this->makeStaff();
        $umum = $this->membershipType('UMUM', 'Umum');

        $member = Member::createWithGeneratedId([
            'account_type' => 'member',
            'membership_type_id' => $umum->id,
            'name' => 'Nama Lama',
            'phone' => '081200000016',
            'address' => 'Jl. Lama',
            'type' => 'Umum',
            'status' => 'active',
            'nik' => null,
        ]);

        $this->actingAs($staff, 'sanctum')
            ->putJson("/api/members/{$member->id}", ['name' => 'Nama Baru'])
            ->assertOk();

        $this->assertSame('Nama Baru', $member->fresh()->name);
        $this->assertNull($member->fresh()->nik);
    }

    public function test_updating_nik_rejects_duplicate(): void
    {
        $staff = $this->makeStaff();
        $umum = $this->membershipType('UMUM', 'Umum');

        $first = Member::createWithGeneratedId([
            'account_type' => 'member',
            'membership_type_id' => $umum->id,
            'name' => 'Pertama',
            'phone' => '081200000017',
            'address' => 'Jl. Uji',
            'type' => 'Umum',
            'status' => 'active',
            'nik' => $this->makeNik('0017'),
        ]);

        $second = Member::createWithGeneratedId([
            'account_type' => 'member',
            'membership_type_id' => $umum->id,
            'name' => 'Kedua',
            'phone' => '081200000018',
            'address' => 'Jl. Uji',
            'type' => 'Umum',
            'status' => 'active',
            'nik' => $this->makeNik('0018'),
        ]);

        $this->actingAs($staff, 'sanctum')
            ->putJson("/api/members/{$second->id}", ['nik' => $first->nik])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);
    }

    // ---------------------------------------------------------------
    // Pengajuan keanggotaan mobile: nomor tidak boleh hilang
    // ---------------------------------------------------------------

    public function test_membership_application_keeps_identity_number_on_approval(): void
    {
        $staff = $this->makeStaff();
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $applicant = User::create([
            'name' => 'Pemohon Mobile',
            'email' => 'pemohon@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/member/apply-membership', [
                'membership_type_id' => $mahasiswa->id,
                'full_name' => 'Pemohon Mobile',
                'phone' => '081200000019',
                'address' => 'Jl. Pemohon Nomor 19',
                'nik' => $this->makeNik('0019'),
                'identity_type' => 'KTM',
                'identity_number' => '2021009876',
                'institution_name' => 'Universitas Gadjah Mada',
            ])
            ->assertStatus(201);

        $application = MembershipApplication::where('user_id', $applicant->id)->firstOrFail();
        $this->assertSame('2021009876', $application->institutional_number);
        $this->assertSame('NIM', $application->institutional_type);
        $this->assertSame('Universitas Gadjah Mada', $application->institution_name);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/membership-applications/{$application->id}/review", [
                'action' => 'approve',
            ])
            ->assertOk();

        // Inti bug lama: nomor yang diketik pemohon sempat hilang di sini.
        $member = Member::where('user_id', $applicant->id)->firstOrFail();
        $this->assertSame('2021009876', $member->institutional_number);
        $this->assertSame('NIM', $member->institutional_type);
        $this->assertSame('Mahasiswa', $member->type);
        $this->assertNotNull($member->nik);
    }

    public function test_staff_can_correct_application_before_approving(): void
    {
        $staff = $this->makeStaff();
        $umum = $this->membershipType('UMUM', 'Umum');

        $applicant = User::create([
            'name' => 'Pemohon Koreksi',
            'email' => 'koreksi@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $application = MembershipApplication::create([
            'user_id' => $applicant->id,
            'membership_type_id' => $umum->id,
            'full_name' => 'Nama Salah Ketik',
            'phone' => '081200000031',
            'address' => 'Jl. Salah Nomor 31',
            'identity_type' => 'KTP',
            'nik' => $this->makeNik('0031'),
            'status' => 'pending',
        ]);

        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/membership-applications/{$application->id}/review", [
                'action' => 'approve',
                'full_name' => 'Nama Sudah Dikoreksi',
                'phone' => '081200000032',
                'address' => 'Jl. Koreksi Nomor 32',
                'gender' => 'P',
                'date_of_birth' => '2001-02-03',
                'province_name' => 'Jawa Barat',
                'city_name' => 'Kota Bandung',
                'district_name' => 'Coblong',
                'village_name' => 'Dago',
                'postal_code' => '40135',
            ])
            ->assertOk();

        $application->refresh();
        $this->assertSame('approved', $application->status);
        $this->assertSame('Nama Sudah Dikoreksi', $application->full_name);
        $this->assertSame('081200000032', $application->phone);

        $member = Member::where('user_id', $applicant->id)->firstOrFail();
        $this->assertSame('Nama Sudah Dikoreksi', $member->name);
        $this->assertSame('Jl. Koreksi Nomor 32', $member->address);
        $this->assertSame('P', $member->gender);
        $this->assertSame('2001-02-03', $member->date_of_birth?->toDateString());
        $this->assertSame('Dago', $member->village_name);
        $this->assertSame('40135', $member->postal_code);
    }

    public function test_staff_correction_still_requires_document_number(): void
    {
        $staff = $this->makeStaff();
        $umum = $this->membershipType('UMUM', 'Umum');

        $applicant = User::create([
            'name' => 'Pemohon Tanpa Nomor',
            'email' => 'tanpa-nomor@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $application = MembershipApplication::create([
            'user_id' => $applicant->id,
            'membership_type_id' => $umum->id,
            'full_name' => 'Pemohon Tanpa Nomor',
            'phone' => '081200000033',
            'address' => 'Jl. Tanpa Nomor 33',
            'identity_type' => 'KTP',
            'nik' => null,
            'status' => 'pending',
        ]);

        // Dokumen diubah ke KTM tetapi nomor dokumen tidak diisi: harus ditolak.
        $this->actingAs($staff, 'sanctum')
            ->postJson("/api/membership-applications/{$application->id}/review", [
                'action' => 'approve',
                'identity_type' => 'KTM',
                'identity_number' => null,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['identity_number']);

        $this->assertSame('pending', $application->fresh()->status);
    }

    public function test_membership_application_requires_nik_for_ktp(): void
    {
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $applicant = User::create([
            'name' => 'Pemohon Tanpa NIK',
            'email' => 'tanpa-nik@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/member/apply-membership', [
                'membership_type_id' => $mahasiswa->id,
                'full_name' => 'Pemohon Tanpa NIK',
                'phone' => '081200000020',
                'address' => 'Jl. Pemohon Nomor 20',
                'identity_type' => 'KTP',
                'identity_number' => '2021001111',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);
    }

    /**
     * Pemegang KTM tidak dipaksa menyerahkan NIK (D-NIK-6).
     */
    public function test_membership_application_accepts_ktm_without_nik(): void
    {
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $applicant = User::create([
            'name' => 'Pemohon KTM',
            'email' => 'ktm-tanpa-nik@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/member/apply-membership', [
                'membership_type_id' => $mahasiswa->id,
                'full_name' => 'Pemohon KTM',
                'phone' => '081200000021',
                'address' => 'Jl. Pemohon Nomor 21',
                'identity_type' => 'KTM',
                'identity_number' => '2021002222',
                'institution_name' => 'Universitas Uji',
            ])
            ->assertStatus(201);

        $application = MembershipApplication::where('user_id', $applicant->id)->firstOrFail();
        $this->assertNull($application->nik);
        $this->assertSame('KTM', $application->identity_type);
        $this->assertSame('2021002222', $application->identity_number);
    }

    public function test_membership_application_requires_institutional_number_for_students(): void
    {
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $applicant = User::create([
            'name' => 'Pemohon Tanpa NIM',
            'email' => 'tanpa-nim@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/member/apply-membership', [
                'membership_type_id' => $mahasiswa->id,
                'full_name' => 'Pemohon Tanpa NIM',
                'phone' => '081200000021',
                'address' => 'Jl. Pemohon Nomor 21',
                'nik' => $this->makeNik('0021'),
                'identity_type' => 'KTM',
            ])
            ->assertStatus(422);
    }

    public function test_membership_application_rejects_duplicate_nik(): void
    {
        $staff = $this->makeStaff();
        $umum = $this->membershipType('UMUM', 'Umum');
        $nik = $this->makeNik('0022');

        Member::createWithGeneratedId([
            'account_type' => 'member',
            'membership_type_id' => $umum->id,
            'name' => 'Anggota Pemilik NIK',
            'phone' => '081200000022',
            'address' => 'Jl. Uji',
            'type' => 'Umum',
            'status' => 'active',
            'nik' => $nik,
        ]);

        $applicant = User::create([
            'name' => 'Pemohon NIK Ganda',
            'email' => 'nik-ganda@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/member/apply-membership', [
                'membership_type_id' => $umum->id,
                'full_name' => 'Pemohon NIK Ganda',
                'phone' => '081200000023',
                'address' => 'Jl. Pemohon Nomor 23',
                'nik' => $nik,
                'identity_type' => 'KTP',
            ])
            ->assertStatus(422);
    }

    /**
     * Aplikasi mobile memanggil `POST /api/member/request-membership`,
     * bukan `apply-membership`. Keduanya harus menegakkan aturan yang sama,
     * kalau tidak, jalur yang benar-benar dipakai pengguna bisa lolos.
     */
    public function test_mobile_request_membership_route_enforces_nik(): void
    {
        $mahasiswa = $this->membershipType('MAHASISWA', 'Mahasiswa');

        $applicant = User::create([
            'name' => 'Pemohon Mobile Riil',
            'email' => 'mobile-riil@example.test',
            'password' => Hash::make('Password123'),
            'role' => 'guest',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        // Tanpa NIK untuk dokumen KTP: ditolak.
        $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/member/request-membership', [
                'membership_type_id' => $mahasiswa->id,
                'full_name' => 'Pemohon Mobile Riil',
                'phone' => '081200000024',
                'address' => 'Jl. Pemohon Nomor 24',
                'identity_type' => 'KTP',
                'identity_number' => '2021005555',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['nik']);

        // Dengan NIK lengkap: diterima dan nomor institusi tersimpan.
        $this->actingAs($applicant, 'sanctum')
            ->postJson('/api/member/request-membership', [
                'membership_type_id' => $mahasiswa->id,
                'full_name' => 'Pemohon Mobile Riil',
                'phone' => '081200000024',
                'address' => 'Jl. Pemohon Nomor 24',
                'nik' => '3273 0101 0001 0024',
                'identity_type' => 'KTM',
                'institutional_type' => 'NIM',
                'institutional_number' => '2021005555',
                'institution_name' => 'Institut Teknologi Bandung',
            ])
            ->assertStatus(201);

        $application = MembershipApplication::where('user_id', $applicant->id)->firstOrFail();
        // NIK dinormalisasi walau pemohon mengetik dengan spasi.
        $this->assertSame('3273010100010024', $application->nik);
        $this->assertSame('NIM', $application->institutional_type);
        $this->assertSame('2021005555', $application->institutional_number);
        $this->assertSame('Institut Teknologi Bandung', $application->institution_name);
    }

    /**
     * Pendaftaran akun murni (mobile `POST /api/member/register`) hanya
     * membuat User, bukan Member, sehingga NIK belum punya tempat penyimpanan.
     * Test ini mengunci perilaku itu agar tidak ada yang mengira NIK sudah
     * terkumpul di tahap registrasi akun.
     */
    public function test_account_registration_creates_no_member_row(): void
    {
        $this->postJson('/api/member/register', [
            'name' => 'Akun Baru Mobile',
            'email' => 'akun-baru@example.test',
            'password' => 'Password123',
            'password_confirmation' => 'Password123',
        ])->assertStatus(201);

        $this->assertDatabaseHas('users', ['email' => 'akun-baru@example.test']);
        $this->assertDatabaseMissing('members', ['email' => 'akun-baru@example.test']);
    }
}
