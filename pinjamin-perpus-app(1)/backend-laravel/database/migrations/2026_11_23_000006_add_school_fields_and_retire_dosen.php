<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kolom sekolah/universitas + penonaktifan kategori Dosen.
     *
     * Keputusan bisnis (lihat STATUS-IMPLEMENTASI.md):
     * - D-NIK-4: Siswa wajib NISN (10 digit) dan wajib mengisi nama sekolah.
     *   Mahasiswa wajib mengisi nama universitas. Umum tidak punya keduanya.
     * - D-NIK-5: kategori "Dosen / Peneliti" dihapus dari pilihan pendaftaran.
     *
     * Kedua kolom nullable karena data lama tidak memilikinya dan anggota
     * walk-in harus tetap bisa didaftarkan lebih dulu, dilengkapi kemudian.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('nisn', 10)->nullable()->after('institutional_number');
            $table->string('institution_name', 150)->nullable()->after('nisn');
        });

        Schema::table('membership_applications', function (Blueprint $table) {
            $table->string('nisn', 10)->nullable()->after('institutional_number');
            $table->string('institution_name', 150)->nullable()->after('nisn');
        });

        $this->retireDosenMembershipType();
    }

    /**
     * Nonaktifkan tipe keanggotaan Dosen tanpa menghapus barisnya.
     *
     * Baris tidak dihapus karena `members.membership_type_id` dan
     * `membership_applications.membership_type_id` milik data lama masih
     * menunjuk ke sana. Menonaktifkan `is_active` sudah cukup untuk
     * menghilangkannya dari daftar pilihan mobile maupun staf.
     */
    private function retireDosenMembershipType(): void
    {
        if (!Schema::hasTable('membership_types')) {
            return;
        }

        DB::table('membership_types')
            ->whereIn('code', ['DOSEN', 'DOSEN_PENELITI'])
            ->update([
                'is_active' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('membership_types')) {
            DB::table('membership_types')
                ->whereIn('code', ['DOSEN', 'DOSEN_PENELITI'])
                ->update([
                    'is_active' => true,
                    'updated_at' => now(),
                ]);
        }

        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropColumn(['nisn', 'institution_name']);
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn(['nisn', 'institution_name']);
        });
    }
};
