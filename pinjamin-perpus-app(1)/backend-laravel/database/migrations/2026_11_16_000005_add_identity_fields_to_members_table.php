<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom identitas anggota.
     *
     * Keputusan bisnis yang mendasari (lihat STATUS-IMPLEMENTASI.md):
     * - D-NIK-1: satu kolom generik `institutional_number` + penanda jenisnya.
     *   Siswa=NIS, Mahasiswa=NIM, Dosen=NIP/NIDN, Umum=tidak ada.
     *   Penanda dinamai `institutional_type` (bukan `identity_type`) agar tidak
     *   tertukar dengan `membership_applications.identity_type` yang berarti
     *   JENIS DOKUMEN (KTP/KTM/Kartu Pelajar/SIM/Paspor).
     * - D-NIK-2: NIK wajib saat pendaftaran BARU, tetapi kolomnya nullable agar
     *   data lama dan anggota walk-in yang belum sempat didata tetap jalan.
     * - D-NIK-3: NIK unik antar-anggota. NULL tetap boleh berulang.
     *
     * `membership_applications` juga mendapat kolom yang sama supaya nomor yang
     * diketik pemohon tidak lagi hilang saat pengajuan disetujui.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('nik', 16)->nullable()->unique()->after('identity_card');
            $table->string('institutional_type', 10)->nullable()->after('nik');
            $table->string('institutional_number', 100)->nullable()->after('institutional_type');
        });

        Schema::table('membership_applications', function (Blueprint $table) {
            $table->string('nik', 16)->nullable()->after('identity_number');
            $table->string('institutional_type', 10)->nullable()->after('nik');
            $table->string('institutional_number', 100)->nullable()->after('institutional_type');
        });

        $this->backfillInstitutionalNumbers();
    }

    /**
     * Isi balik nomor institusi dari pengajuan lama (best-effort).
     *
     * Dulu `membership_applications.identity_number` dipakai sebagai
     * "Nomor Kartu Identitas / NIS / NIM / NIDN". Untuk tipe non-Umum nilainya
     * memang nomor institusi, jadi aman dipindahkan. Untuk Umum nomor itu
     * adalah nomor KTP dan TIDAK disalin.
     *
     * `nik` TIDAK diisi balik: pengajuan lama tidak pernah mengumpulkannya,
     * jadi tidak ada sumber data. Anggota lama tetap boleh NULL (D-NIK-2).
     */
    private function backfillInstitutionalNumbers(): void
    {
        $typeByCode = [
            'SISWA' => 'NIS',
            'PELAJAR' => 'NIS',
            'MAHASISWA' => 'NIM',
            'DOSEN' => 'NIP',
        ];

        $applications = DB::table('membership_applications')
            ->join('membership_types', 'membership_types.id', '=', 'membership_applications.membership_type_id')
            ->whereNotNull('membership_applications.identity_number')
            ->orderByDesc('membership_applications.id')
            ->get([
                'membership_applications.id',
                'membership_applications.identity_number',
                'membership_types.code as type_code',
            ]);

        foreach ($applications as $application) {
            $institutionalType = $typeByCode[strtoupper((string) $application->type_code)] ?? null;

            if ($institutionalType === null) {
                continue;
            }

            DB::table('membership_applications')
                ->where('id', $application->id)
                ->update([
                    'institutional_type' => $institutionalType,
                    'institutional_number' => $application->identity_number,
                ]);
        }

        $members = DB::table('membership_applications')
            ->whereNotNull('institutional_number')
            ->orderByDesc('id')
            ->get(['user_id', 'institutional_type', 'institutional_number']);

        $seenUsers = [];

        foreach ($members as $application) {
            if (isset($seenUsers[$application->user_id])) {
                continue;
            }
            $seenUsers[$application->user_id] = true;

            DB::table('members')
                ->where('user_id', $application->user_id)
                ->whereNull('institutional_number')
                ->update([
                    'institutional_type' => $application->institutional_type,
                    'institutional_number' => $application->institutional_number,
                ]);
        }
    }

    public function down(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropColumn(['nik', 'institutional_type', 'institutional_number']);
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropUnique(['nik']);
            $table->dropColumn(['nik', 'institutional_type', 'institutional_number']);
        });
    }
};
