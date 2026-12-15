<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * R6 — status keanggotaan kedaluwarsa.
 *
 * `members.status` sebelumnya hanya active/blocked/pending. Status akun
 * (users.status) tetap terpisah; kedaluwarsa hanya berarti hak keanggotaan
 * berakhir, bukan akunnya mati.
 *
 * MySQL memakai ENUM sehingga nilainya diperluas langsung. SQLite (dipakai
 * test) menyimpan enum sebagai varchar + CHECK, jadi kolomnya diubah menjadi
 * varchar biasa supaya nilai baru tidak ditolak.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("
                ALTER TABLE `members`
                MODIFY `status` ENUM('active', 'blocked', 'pending', 'expired')
                NOT NULL DEFAULT 'pending'
            ");

            return;
        }

        // SQLite: lepas CHECK constraint lama dengan mengubahnya ke varchar.
        Schema::table('members', function (Blueprint $table) {
            $table->string('status', 20)->default('pending')->change();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            // SQLite tetap menerima nilai lama; tidak perlu dikembalikan.
            return;
        }

        // Kembalikan baris kedaluwarsa ke blocked agar ALTER tidak gagal.
        DB::table('members')->where('status', 'expired')->update(['status' => 'blocked']);

        DB::statement("
            ALTER TABLE `members`
            MODIFY `status` ENUM('active', 'blocked', 'pending')
            NOT NULL DEFAULT 'pending'
        ");
    }
};
