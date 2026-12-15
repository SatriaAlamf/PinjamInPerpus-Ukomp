<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Profil anggota + jejak verifikasi identitas fisik (R1).
     *
     * Latar belakang (lihat docs/membership-verification-revisi/CATATAN-REVISI.md):
     * - Verifikasi identitas dilakukan petugas dengan melihat dokumen ASLI.
     *   Karena itu yang disimpan adalah JENIS dokumen yang diperiksa, petugas
     *   pemeriksa, waktu, dan metodenya — bukan foto dokumen.
     * - Data kependudukan (tanggal lahir, jenis kelamin, wilayah, kode pos)
     *   dibutuhkan untuk satu standar data anggota, baik yang mendaftar lewat
     *   aplikasi maupun yang didaftarkan petugas di meja layanan.
     *
     * Semua kolom nullable: anggota walk-in harus bisa didaftarkan lebih dulu
     * dan dilengkapi kemudian, dan data lama tidak memilikinya.
     *
     * `membership_expires_at` disiapkan untuk status keanggotaan kedaluwarsa
     * (R6) tanpa menambah kolom lagi nanti.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            // Jenis dokumen yang dilihat petugas (KTP, KIA, KTM, ...).
            // Berbeda dari `institutional_type` yang berarti NIS/NIM/NIP.
            $table->string('identity_type', 30)->nullable()->after('identity_card');
            $table->string('identity_number', 100)->nullable()->after('identity_type');

            $table->date('date_of_birth')->nullable()->after('identity_number');
            $table->string('gender', 20)->nullable()->after('date_of_birth');

            $table->string('province_code', 20)->nullable()->after('gender');
            $table->string('province_name', 100)->nullable()->after('province_code');
            $table->string('city_code', 20)->nullable()->after('province_name');
            $table->string('city_name', 100)->nullable()->after('city_code');
            $table->string('district_code', 20)->nullable()->after('city_name');
            $table->string('district_name', 100)->nullable()->after('district_code');
            $table->string('village_code', 20)->nullable()->after('district_name');
            $table->string('village_name', 100)->nullable()->after('village_code');
            $table->string('postal_code', 5)->nullable()->after('village_name');

            // Masa berlaku keanggotaan (R6) dan jejak verifikasi fisik (R4).
            $table->date('membership_expires_at')->nullable()->after('membership_requested_at');
            $table->timestamp('identity_verified_at')->nullable()->after('membership_expires_at');
            // Tanpa foreign key fisik agar migrasi tetap jalan di SQLite;
            // nilainya merujuk ke users.id (petugas yang memeriksa).
            $table->unsignedBigInteger('identity_verified_by')->nullable()->index()->after('identity_verified_at');
            $table->string('identity_verification_method', 30)->nullable()->after('identity_verified_by');
            $table->string('identity_checked_type', 30)->nullable()->after('identity_verification_method');
        });

        Schema::table('membership_applications', function (Blueprint $table) {
            $table->date('date_of_birth')->nullable()->after('identity_number');
            $table->string('gender', 20)->nullable()->after('date_of_birth');

            $table->string('province_code', 20)->nullable()->after('gender');
            $table->string('province_name', 100)->nullable()->after('province_code');
            $table->string('city_code', 20)->nullable()->after('province_name');
            $table->string('city_name', 100)->nullable()->after('city_code');
            $table->string('district_code', 20)->nullable()->after('city_name');
            $table->string('district_name', 100)->nullable()->after('district_code');
            $table->string('village_code', 20)->nullable()->after('district_name');
            $table->string('village_name', 100)->nullable()->after('village_code');
            $table->string('postal_code', 5)->nullable()->after('village_name');
        });
    }

    public function down(): void
    {
        Schema::table('membership_applications', function (Blueprint $table) {
            $table->dropColumn([
                'date_of_birth', 'gender',
                'province_code', 'province_name',
                'city_code', 'city_name',
                'district_code', 'district_name',
                'village_code', 'village_name',
                'postal_code',
            ]);
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropIndex(['identity_verified_by']);
            $table->dropColumn([
                'identity_type', 'identity_number',
                'date_of_birth', 'gender',
                'province_code', 'province_name',
                'city_code', 'city_name',
                'district_code', 'district_name',
                'village_code', 'village_name',
                'postal_code',
                'membership_expires_at',
                'identity_verified_at', 'identity_verified_by',
                'identity_verification_method', 'identity_checked_type',
            ]);
        });
    }
};
