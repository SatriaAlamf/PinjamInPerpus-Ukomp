<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Tabel audit append-only untuk transaksi bisnis (sirkulasi, denda,
     * keanggotaan). Berbeda dari staff_activity_logs yang hanya mencatat
     * aksi manajemen akun staff.
     */
    public function up(): void
    {
        if (Schema::hasTable('transaction_audit_logs')) {
            return;
        }

        Schema::create('transaction_audit_logs', function (Blueprint $table) {
            $table->id();

            // Pelaku: staf (users), anggota (members), atau sistem (job).
            $table->string('actor_type', 20)->default('system');
            $table->unsignedBigInteger('actor_id')->nullable();

            // Kanal asal aksi.
            $table->string('channel', 20)->default('system');

            // Aksi dalam format domain.verb, mis. borrowing.created.
            $table->string('action', 60);

            // Subjek yang terdampak (polimorfik, tanpa FK ketat agar
            // log tetap utuh walau subjek dihapus).
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();

            // Snapshot sebelum & sesudah.
            $table->json('before')->nullable();
            $table->json('after')->nullable();

            // Konteks request.
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();

            // Catatan manusia (mis. alasan pembatalan).
            $table->text('notes')->nullable();

            $table->timestamp('created_at')->nullable();

            $table->index(['subject_type', 'subject_id'], 'tal_subject_idx');
            $table->index(['actor_type', 'actor_id'], 'tal_actor_idx');
            $table->index(['channel', 'created_at'], 'tal_channel_idx');
            $table->index('action', 'tal_action_idx');
            $table->index('created_at', 'tal_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_audit_logs');
    }
};
