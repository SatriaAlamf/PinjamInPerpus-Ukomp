<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table) {
            $table->string('google_id')->nullable()->unique()->after('email');
            $table->enum('account_type', ['guest', 'member'])->default('member')->after('member_id');
            $table->string('membership_contact_email')->nullable()->after('identity_card');
            $table->timestamp('membership_requested_at')->nullable()->after('membership_contact_email');
            $table->text('membership_rejection_reason')->nullable()->after('membership_requested_at');
        });

        Schema::table('members', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->string('phone')->nullable()->change();
            $table->text('address')->nullable()->change();
            $table->enum('type', ['Siswa', 'Mahasiswa', 'Dosen', 'Umum'])->nullable()->change();
        });

        DB::table('members')
            ->whereNull('account_type')
            ->update(['account_type' => 'member']);

        DB::table('members')
            ->whereNull('member_id')
            ->update(['account_type' => 'guest']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('members')
            ->whereNull('member_id')
            ->update([
                'member_id' => DB::raw("CONCAT('TMP', id)"),
            ]);

        Schema::table('members', function (Blueprint $table) {
            $table->string('phone')->nullable(false)->change();
            $table->text('address')->nullable(false)->change();
            $table->enum('type', ['Siswa', 'Mahasiswa', 'Dosen', 'Umum'])->nullable(false)->change();
        });

        Schema::table('members', function (Blueprint $table) {
            $table->dropColumn([
                'google_id',
                'account_type',
                'membership_contact_email',
                'membership_requested_at',
                'membership_rejection_reason',
            ]);
        });
    }
};
