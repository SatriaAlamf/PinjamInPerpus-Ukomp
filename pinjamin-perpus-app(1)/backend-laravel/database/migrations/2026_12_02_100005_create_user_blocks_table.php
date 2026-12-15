<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Blokir dua arah. Baris di sini memutus follow/request dan
     * menyembunyikan konten di kedua arah (lihat SocialAccessService).
     */
    public function up(): void
    {
        if (Schema::hasTable('user_blocks')) {
            return;
        }

        Schema::create('user_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
            $table->string('reason', 200)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['blocker_id', 'blocked_id'], 'uq_user_blocks_pair');
            $table->index('blocked_id', 'idx_user_blocks_blocked');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `user_blocks` ADD CONSTRAINT `chk_user_blocks_self` CHECK (`blocker_id` <> `blocked_id`)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_blocks');
    }
};
