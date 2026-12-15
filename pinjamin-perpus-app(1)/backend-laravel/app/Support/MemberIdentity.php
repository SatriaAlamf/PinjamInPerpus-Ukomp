<?php

namespace App\Support;

use Illuminate\Validation\ValidationException;

/**
 * Aturan nomor identitas anggota (D-NIK-1 .. D-NIK-4).
 *
 * Satu-satunya tempat pemetaan tipe anggota -> jenis nomor institusi.
 * Dipakai oleh pendaftaran staf, pembaruan data, pengajuan keanggotaan
 * mobile, dan persetujuan pengajuan. Jangan menduplikasi peta ini.
 */
final class MemberIdentity
{
    /** Jenis dokumen institusi yang dikenali. */
    public const INSTITUTIONAL_TYPES = ['NIS', 'NIM', 'NIP', 'NIDN'];

    /**
     * Kategori anggota yang boleh dipilih saat pendaftaran.
     *
     * 'Dosen' sengaja tidak ada di sini. Nilainya masih dikenali di bawah
     * agar baris lama tetap bisa dibaca dan diperbarui, tetapi tidak ada
     * jalur pendaftaran baru yang bisa menghasilkannya.
     */
    public const SELECTABLE_TYPES = ['Siswa', 'Mahasiswa', 'Umum'];

    /** Panjang NISN (Nomor Induk Siswa Nasional). */
    public const NISN_LENGTH = 10;

    /**
     * Jenis dokumen identitas yang dikenali saat verifikasi fisik.
     *
     * Ini jenis DOKUMEN, bukan jenis nomor institusi (lihat
     * INSTITUTIONAL_TYPES). Nilai harus sama dengan yang dipakai klien.
     */
    public const IDENTITY_TYPES = ['KTP', 'KIA', 'KTM', 'Kartu Pelajar', 'SIM', 'Paspor'];

    /** Dokumen yang nomornya adalah NIK 16 digit. */
    public const NIK_IDENTITY_TYPES = ['KTP', 'KIA'];

    /**
     * Metode verifikasi identitas yang diizinkan.
     *
     * Hanya pemeriksaan dokumen ASLI oleh petugas. Menambah metode lain
     * (mis. verifikasi digital) harus lewat keputusan kebijakan tersendiri.
     */
    public const VERIFICATION_METHODS = ['physical_document'];

    /**
     * Jenis nomor institusi yang sah untuk sebuah tipe anggota.
     *
     * Siswa=NIS, Mahasiswa=NIM, Umum=tidak ada.
     * Dosen=NIP/NIDN hanya tersisa untuk data lama.
     *
     * @return list<string>
     */
    public static function allowedTypes(?string $memberType): array
    {
        return match ($memberType) {
            'Siswa' => ['NIS'],
            'Mahasiswa' => ['NIM'],
            'Dosen' => ['NIP', 'NIDN'],
            'Pelajar' => ['NIS'],
            'Dosen / Peneliti' => ['NIP', 'NIDN'],
            default => [],
        };
    }

    /**
     * NISN wajib untuk Siswa (D-NIK-4).
     */
    public static function requiresNisn(?string $memberType): bool
    {
        return $memberType === 'Siswa';
    }

    /**
     * Nama sekolah / universitas wajib untuk Siswa dan Mahasiswa.
     */
    public static function requiresInstitutionName(?string $memberType): bool
    {
        return in_array($memberType, ['Siswa', 'Mahasiswa'], true);
    }

    /**
     * Label kolom institusi sesuai tipe anggota.
     */
    public static function institutionNameLabel(?string $memberType): string
    {
        return match ($memberType) {
            'Siswa' => 'Nama Sekolah',
            'Mahasiswa' => 'Nama Universitas',
            default => 'Nama Institusi',
        };
    }

    /**
     * Tolak tipe anggota yang sudah tidak ditawarkan (mis. Dosen).
     *
     * @throws ValidationException
     */
    public static function assertSelectableType(?string $memberType): void
    {
        if (! in_array($memberType, self::SELECTABLE_TYPES, true)) {
            throw ValidationException::withMessages([
                'type' => 'Kategori anggota tidak tersedia. Pilih Siswa, Mahasiswa, atau Umum.',
            ]);
        }
    }

    /**
     * NISN hanya angka, dan pemisah yang diketik dibuang lebih dulu.
     */
    public static function normalizeNisn(?string $value): ?string
    {
        return self::normalizeNik($value);
    }

    /**
     * Jenis nomor institusi bawaan untuk sebuah tipe anggota.
     */
    public static function defaultType(?string $memberType): ?string
    {
        return self::allowedTypes($memberType)[0] ?? null;
    }

    /**
     * Apakah tipe anggota ini wajib punya nomor institusi.
     */
    public static function requiresNumber(?string $memberType): bool
    {
        return self::allowedTypes($memberType) !== [];
    }

    /**
     * Seragamkan penulisan jenis dokumen ("ktp" -> "KTP").
     *
     * Mengembalikan null bila kosong, dan nilai asli bila tidak dikenali agar
     * validasi yang menolaknya, bukan normalisasi ini.
     */
    public static function normalizeIdentityType(?string $value): ?string
    {
        $trimmed = trim((string) $value);

        if ($trimmed === '') {
            return null;
        }

        foreach (self::IDENTITY_TYPES as $type) {
            if (strcasecmp($type, $trimmed) === 0) {
                return $type;
            }
        }

        return $trimmed;
    }

    /**
     * NIK hanya wajib untuk dokumen yang memang bernomor NIK (KTP/KIA).
     *
     * Pemegang KTM, kartu pelajar, SIM, atau paspor tidak boleh dipaksa
     * menyerahkan NIK (keputusan revisi keanggotaan; lihat
     * docs/membership-verification-revisi/CATATAN-REVISI.md).
     */
    public static function requiresNik(?string $identityType): bool
    {
        return in_array(self::normalizeIdentityType($identityType), self::NIK_IDENTITY_TYPES, true);
    }

    /**
     * Aturan validasi kolom `nik` sesuai jenis dokumen.
     *
     * @return list<string>
     */
    public static function nikRules(?string $identityType): array
    {
        return self::requiresNik($identityType)
            ? ['required', 'digits:16']
            : ['nullable', 'digits:16'];
    }

    /**
     * Pastikan dokumen yang tidak memakai NIK tetap punya nomor identitas.
     *
     * KTP/KIA cukup dengan NIK. Untuk dokumen lain, nomor pada dokumen itulah
     * pengenal yang dicocokkan petugas saat verifikasi fisik.
     *
     * @param  array<string,mixed>  $data
     *
     * @throws ValidationException
     */
    public static function assertIdentityDocument(array $data): void
    {
        $type = self::normalizeIdentityType($data['identity_type'] ?? null);

        // Jenis dokumen belum dikumpulkan (jalur lama): tidak ada yang dipaksa.
        if ($type === null || self::requiresNik($type)) {
            return;
        }

        // Nomor pada dokumen boleh dikirim sebagai `identity_number`, atau
        // lewat `institutional_number` bila nomor itu sekaligus NIS/NIM/NIP
        // (mis. KTM memuat NIM). Keduanya mewakili hal yang sama: nomor yang
        // dicocokkan petugas pada dokumen fisik.
        $documentNumber = trim((string) ($data['identity_number'] ?? ''));
        $institutionalNumber = trim((string) ($data['institutional_number'] ?? ''));

        if ($documentNumber === '' && $institutionalNumber === '') {
            throw ValidationException::withMessages([
                'identity_number' => sprintf(
                    'Nomor dokumen %s wajib diisi. Untuk KTP/KIA gunakan NIK.',
                    $type
                ),
            ]);
        }
    }

    /**
     * Buang spasi, titik, dan tanda hubung dari NIK.
     *
     * Petugas sering mengetik NIK dengan pemisah; normalisasi mencegah
     * penolakan yang tidak perlu, dan membuat constraint unik tetap efektif.
     */
    public static function normalizeNik(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $value);

        return $digits === '' ? null : $digits;
    }

    /**
     * Tampilkan NIK tersamar: 4 digit awal + bintang + 2 digit akhir.
     *
     * Dipakai untuk staff yang tidak berhak melihat NIK lengkap. NIK tetap
     * bisa dicocokkan petugas lewat digit awal/akhir tanpa membuka data utuh.
     */
    public static function maskNik(?string $nik): ?string
    {
        if ($nik === null) {
            return null;
        }

        $digits = preg_replace('/\D/', '', $nik) ?? '';
        $length = strlen($digits);

        if ($length === 0) {
            return null;
        }

        if ($length <= 6) {
            return str_repeat('*', $length);
        }

        return substr($digits, 0, 4)
            .str_repeat('*', $length - 6)
            .substr($digits, -2);
    }

    /**
     * Validasi pasangan nomor institusi terhadap tipe anggota.
     *
     * @param  array<string,mixed>  $data
     *
     * @throws ValidationException
     */
    public static function assertInstitutionalNumber(array $data, ?string $memberType): void
    {
        $allowed = self::allowedTypes($memberType);

        if ($allowed === []) {
            // Umum: nomor institusi tidak berlaku. Menolak lebih jujur daripada
            // membuang diam-diam data yang diketik petugas.
            if (filled($data['institutional_number'] ?? null)) {
                throw ValidationException::withMessages([
                    'institutional_number' => 'Anggota tipe Umum tidak memiliki NIS/NIM/NIP.',
                ]);
            }

            return;
        }

        $type = $data['institutional_type'] ?? null;
        $number = trim((string) ($data['institutional_number'] ?? ''));

        if ($number === '') {
            throw ValidationException::withMessages([
                'institutional_number' => sprintf(
                    'Nomor %s wajib diisi untuk anggota %s.',
                    implode('/', $allowed),
                    $memberType
                ),
            ]);
        }

        if ($type !== null && ! in_array($type, $allowed, true)) {
            throw ValidationException::withMessages([
                'institutional_type' => sprintf(
                    'Jenis nomor untuk anggota %s harus salah satu dari: %s.',
                    $memberType,
                    implode(', ', $allowed)
                ),
            ]);
        }
    }

    /**
     * Validasi kolom identitas tambahan (D-NIK-4).
     *
     * Dipisah dari assertInstitutionalNumber agar jalur pembaruan data lama
     * bisa memanggil aturan yang sama tanpa memaksa kolom yang belum ada.
     *
     * @param  array<string,mixed>  $data
     *
     * @throws ValidationException
     */
    public static function assertSchoolFields(array $data, ?string $memberType): void
    {
        $nisn = trim((string) ($data['nisn'] ?? ''));

        if (self::requiresNisn($memberType)) {
            if ($nisn === '') {
                throw ValidationException::withMessages([
                    'nisn' => 'NISN wajib diisi untuk anggota Siswa.',
                ]);
            }

            if (! preg_match('/^\d{'.self::NISN_LENGTH.'}$/', $nisn)) {
                throw ValidationException::withMessages([
                    'nisn' => sprintf('NISN harus %d digit angka.', self::NISN_LENGTH),
                ]);
            }
        } elseif ($nisn !== '') {
            // Menolak lebih jujur daripada menyimpan nomor yang salah arti.
            throw ValidationException::withMessages([
                'nisn' => 'NISN hanya berlaku untuk anggota Siswa.',
            ]);
        }

        $institutionName = trim((string) ($data['institution_name'] ?? ''));

        if (self::requiresInstitutionName($memberType) && $institutionName === '') {
            throw ValidationException::withMessages([
                'institution_name' => self::institutionNameLabel($memberType).' wajib diisi.',
            ]);
        }

        if (! self::requiresInstitutionName($memberType) && $institutionName !== '') {
            throw ValidationException::withMessages([
                'institution_name' => 'Nama sekolah/universitas hanya berlaku untuk anggota Siswa atau Mahasiswa.',
            ]);
        }
    }

    /**
     * Tipe anggota kanonik dari nama/code membership type.
     *
     * `members.type` memakai enum Siswa/Mahasiswa/Dosen/Umum, sedangkan
     * `membership_types.name` memakai Pelajar/Mahasiswa/Dosen / Peneliti/Umum.
     * Menyalin name mentah ke enum adalah bug; petakan lewat code.
     */
    public static function fromMembershipTypeName(?string $name, ?string $code = null): string
    {
        $normalized = strtoupper(trim((string) $code));

        return match ($normalized) {
            'SISWA', 'PELAJAR' => 'Siswa',
            'MAHASISWA' => 'Mahasiswa',
            'DOSEN' => 'Dosen',
            'UMUM' => 'Umum',
            default => match (trim((string) $name)) {
                'Pelajar', 'Siswa' => 'Siswa',
                'Mahasiswa' => 'Mahasiswa',
                'Dosen', 'Dosen / Peneliti' => 'Dosen',
                default => 'Umum',
            },
        };
    }
}
