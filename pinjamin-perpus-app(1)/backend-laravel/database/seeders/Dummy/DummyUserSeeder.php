<?php

namespace Database\Seeders\Dummy;

use App\Models\Guest;
use App\Models\Member;
use App\Models\MembershipApplication;
use App\Models\User;
use App\Models\UserPrivacySettings;
use App\Models\UserProfile;
use App\Services\OtpService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Akun dummy: 50 guest + 100 member.
 *
 * Aturan yang dihormati:
 * - password di-hash Laravel (bukan plaintext),
 * - email diverifikasi lewat OtpService (baris otp_codes benar-benar ada
 *   dan berstatus verified), bukan dengan menulis email_verified_at langsung,
 * - guest tidak punya baris member (tidak bisa meminjam / fitur sosial),
 * - member punya baris member aktif + membership_type + member_id.
 */
class DummyUserSeeder extends Seeder
{
    private const GUESTS = 8;

    private const MEMBERS = 20;

    /** @var array<int,string> */
    private array $usedNames = [];

    /** @var array<string,int> */
    private array $usedUsernames = [];

    private int $sequence = 0;

    public function run(): void
    {
        DummyDataSeeder::purge();

        mt_srand(20260214);
        $passwordHash = Hash::make(DummyPersonas::PASSWORD);
        $staffIds = User::query()
            ->whereIn('role', ['admin', 'petugas', 'staff'])
            ->orderBy('id')
            ->pluck('id')
            ->all();
        $reviewer = $staffIds[0] ?? null;
        $memberStaffReviewer = $this->pickStaff($staffIds, 2) ?? $reviewer;

        $otp = app(OtpService::class);

        // ---------- 50 guest ----------
        for ($i = 0; $i < self::GUESTS; $i++) {
            [$user, $joined, $username] = $this->makeUser('guest', $otp, $passwordHash);
            $persona = DummyPersonas::personaFor($user->email);

            Guest::create([
                'user_id' => $user->id,
                'registered_at' => $joined,
                'notes' => 'Akun dummy pengujian',
            ]);

            $this->makeProfile($user, $persona, $joined, $username, guest: true);
        }

        // ---------- 100 member ----------
        for ($i = 0; $i < self::MEMBERS; $i++) {
            [$user, $joined, $username] = $this->makeUser('member', $otp, $passwordHash);
            $persona = DummyPersonas::personaFor($user->email);
            $seq = $this->sequence;

            $typeName = $this->pick(['Siswa', 'Mahasiswa', 'Mahasiswa', 'Umum']);
            $typeCode = match ($typeName) {
                'Siswa' => 1,
                'Mahasiswa' => 2,
                default => 4,
            };

            $member = Member::create([
                'user_id' => $user->id,
                'member_id' => 'M9'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT),
                'account_type' => 'member',
                'name' => $user->name,
                'email' => $user->email,
                'password' => $user->password,
                'phone' => $user->phone,
                'address' => fake('id_ID')->address(),
                'type' => $typeName,
                'membership_type_id' => $typeCode,
                'status' => 'active',
                'nik' => $this->makeNik($seq),
                'institutional_type' => $typeName === 'Siswa' ? 'NISN' : ($typeName === 'Mahasiswa' ? 'NIM' : null),
                'institutional_number' => $typeName === 'Siswa'
                    ? '00'.str_pad((string) (10000000 + $seq), 8, '0', STR_PAD_LEFT)
                    : ($typeName === 'Mahasiswa' ? '21'.str_pad((string) (10000 + $seq), 5, '0', STR_PAD_LEFT) : null),
                'institution_name' => $typeName === 'Siswa'
                    ? $this->pick(['SMA Negeri 3 Bandung', 'SMP Negeri 12 Jakarta', 'SMK Telkom Malang'])
                    : ($typeName === 'Mahasiswa'
                        ? $this->pick(['Universitas Indonesia', 'Institut Teknologi Bandung', 'Universitas Gadjah Mada', 'Universitas Airlangga'])
                        : null),
                'membership_requested_at' => $joined,
                'fines' => 0,
            ]);

            DB::table('members')->where('id', $member->id)->update([
                'created_at' => $joined,
                'updated_at' => $joined,
            ]);

            // Sebagian member punya riwayat pengajuan yang disetujui staf.
            if ($memberStaffReviewer !== null && mt_rand(1, 100) <= 65) {
                $application = MembershipApplication::create([
                    'user_id' => $user->id,
                    'membership_type_id' => $typeCode,
                    'full_name' => $user->name,
                    'phone' => (string) $user->phone,
                    'address' => $member->address,
                    'identity_type' => 'KTP',
                    'identity_number' => $member->nik,
                    'nik' => $member->nik,
                    'institutional_type' => $member->institutional_type,
                    'institutional_number' => $member->institutional_number,
                    'institution_name' => $member->institution_name,
                    'status' => 'approved',
                    'reviewed_by' => $memberStaffReviewer,
                    'reviewed_at' => $joined,
                ]);

                DB::table('membership_applications')->where('id', $application->id)->update([
                    'created_at' => Carbon::parse($joined)->subDays(2),
                    'updated_at' => $joined,
                ]);
            }

            $this->makeProfile($user, $persona, $joined, $username, guest: false);
        }
    }

    /**
     * @return array{0: User, 1: Carbon, 2: string}
     */
    private function makeUser(string $role, OtpService $otp, string $passwordHash): array
    {
        $this->sequence++;
        $name = $this->uniqueName();
        $username = $this->uniqueUsername($name);
        $joined = Carbon::now()
            ->subDays(mt_rand(2, 250))
            ->setTime(mt_rand(6, 22), mt_rand(0, 59), mt_rand(0, 59));

        $statusRoll = mt_rand(1, 100);
        $status = $statusRoll <= 96 ? 'active' : ($statusRoll <= 98 ? 'suspended' : 'blocked');

        $user = User::create([
            'name' => $name,
            'email' => DummyPersonas::email($username, $this->sequence),
            'password' => $passwordHash,
            'phone' => '08'.str_pad((string) mt_rand(1000000000, 9999999999), 10, '0', STR_PAD_LEFT),
            'role' => $role,
            'status' => $status,
            'email_verified_at' => null,
        ]);

        // Verifikasi email lewat mekanisme OTP aplikasi (bukan hardcode).
        $generated = $otp->generate($user->email, 'email_verification', $user->id);
        $otp->verify($user->email, $generated['code'], 'email_verification');

        DB::table('users')->where('id', $user->id)->update([
            'email_verified_at' => $joined,
            'created_at' => $joined,
            'updated_at' => $joined,
            'last_login_at' => Carbon::parse($joined)->addDays(mt_rand(1, 40)),
        ]);

        return [$user->refresh(), $joined, $username];
    }

    private function makeProfile(User $user, string $persona, Carbon $joined, string $username, bool $guest): void
    {
        $config = DummyPersonas::PERSONAS[$persona];
        $profile = UserProfile::create([
            'user_id' => $user->id,
            'username' => $username,
            'display_name' => $user->name,
            'bio' => $this->pick($config['bios']),
            'profile_visibility' => $guest ? 'public' : (mt_rand(1, 100) <= 85 ? 'public' : 'private'),
            'last_active_at' => Carbon::parse($joined)->addDays(mt_rand(0, 20)),
        ]);

        UserPrivacySettings::create(array_merge(UserPrivacySettings::defaults(), [
            'user_id' => $user->id,
            'collection_visibility' => $this->pick(['public', 'followers', 'private']),
            'ratings_visibility' => $this->pick(['public', 'followers']),
            'lists_default_visibility' => $this->pick(['public', 'public', 'followers', 'private']),
        ]));

        DB::table('user_profiles')->where('id', $profile->id)->update([
            'created_at' => $joined,
            'updated_at' => $joined,
        ]);
    }

    private function uniqueName(): string
    {
        for ($i = 0; $i < 500; $i++) {
            $name = $this->pick(DummyPersonas::FIRST_NAMES).' '.$this->pick(DummyPersonas::LAST_NAMES);
            if (! in_array($name, $this->usedNames, true)) {
                $this->usedNames[] = $name;

                return $name;
            }
        }

        $name = 'Pembaca '.$this->sequence;
        $this->usedNames[] = $name;

        return $name;
    }

    private function uniqueUsername(string $name): string
    {
        $base = preg_replace('/[^a-z0-9]/', '', strtolower($name)) ?: 'pembaca';
        $base = substr($base, 0, 24);
        $candidate = $base;
        $suffix = 1;

        while (isset($this->usedUsernames[$candidate]) || UserProfile::where('username', $candidate)->exists()) {
            $candidate = $base.$suffix;
            $suffix++;
        }

        $this->usedUsernames[$candidate] = 0;

        return $candidate;
    }


    private function makeNik(int $seq): string
    {
        return '3273'.str_pad((string) (100000000000 + $seq), 12, '0', STR_PAD_LEFT);
    }

    /** @param array<int,int> $ids */
    private function pickStaff(array $ids, int $offset): ?int
    {
        return $ids[$offset % max(1, count($ids))] ?? null;
    }

    /** @param array<int,mixed> $items */
    private function pick(array $items): mixed
    {
        return $items[mt_rand(0, count($items) - 1)];
    }
}
