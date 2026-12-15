<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Anggota tanpa akun tidak punya email login, sehingga members.email
     * harus nullable. Constraint unique tetap dipertahankan: banyak NULL
     * diizinkan, sedangkan email yang terisi tetap unik.
     *
     * members.password sudah nullable sejak
     * 2026_03_19_000001_update_members_for_guest_and_google_auth.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     *
     * Tidak dikembalikan ke NOT NULL karena data anggota tanpa akun
     * (email NULL) akan menggagalkan rollback. Rollback yang aman
     * memerlukan pembersihan data terlebih dahulu.
     */
    public function down(): void
    {
        // Sengaja no-op.
    }
};
