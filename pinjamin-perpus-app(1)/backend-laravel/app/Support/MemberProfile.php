<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * Satu definisi field profil anggota (alamat & kependudukan).
 *
 * Dipakai jalur pengajuan mobile, pendaftaran staf, dan pembaruan data agar
 * ketiga jalur tidak bercabang aturannya (satu standar data anggota).
 *
 * Field ini sengaja `nullable` di backend pada tahap ini: skema baru ditambah
 * sebelum formulirnya ada. Kewajiban mengisi tetap diberlakukan di formulir
 * (mobile & dashboard staff) supaya klien lama tidak langsung ditolak 422.
 * Bila nanti dinaikkan menjadi wajib, cukup ubah di sini.
 */
final class MemberProfile
{
    public const GENDERS = ['L', 'P'];

    /**
     * Nama kolom profil yang boleh diisi massal, berurutan sesuai kebutuhan UI.
     *
     * @var list<string>
     */
    public const FIELDS = [
        'date_of_birth',
        'gender',
        'province_code',
        'province_name',
        'city_code',
        'city_name',
        'district_code',
        'district_name',
        'village_code',
        'village_name',
        'postal_code',
    ];

    /**
     * Aturan validasi field profil.
     *
     * @return array<string,mixed>
     */
    public static function rules(): array
    {
        return [
            'date_of_birth' => ['nullable', 'date', 'before:today'],
            'gender' => ['nullable', 'string', Rule::in(self::GENDERS)],

            // Wilayah disimpan sebagai kode + nama agar tetap terbaca walau
            // sumber data wilayah berubah.
            'province_code' => ['nullable', 'string', 'max:20'],
            'province_name' => ['nullable', 'string', 'max:100'],
            'city_code' => ['nullable', 'string', 'max:20'],
            'city_name' => ['nullable', 'string', 'max:100'],
            'district_code' => ['nullable', 'string', 'max:20'],
            'district_name' => ['nullable', 'string', 'max:100'],
            'village_code' => ['nullable', 'string', 'max:20'],
            'village_name' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'digits:5'],
        ];
    }

    /**
     * Ambil hanya kolom profil dari hasil validasi.
     *
     * @param  array<string,mixed>  $validated
     * @return array<string,mixed>
     */
    public static function attributes(array $validated): array
    {
        return array_intersect_key($validated, array_flip(self::FIELDS));
    }
}
