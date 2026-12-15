<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Mute satu arah: menyembunyikan aktivitas tanpa memutus follow
     * dan tanpa memberi tahu pihak yang di-mute.
     */
    public function up(): void
    {
        if (Schema::hasTable('user_mutes')) {
            return;
        }

        Schema::create('user_mutes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('muter_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('muted_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['muter_id', 'muted_id'], 'uq_user_mutes_pair');
            $table->index('muted_id', 'idx_user_mutes_muted');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `user_mutes` ADD CONSTRAINT `chk_user_mutes_self` CHECK (`muter_id` <> `muted_id`)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_mutes');
    }
};
