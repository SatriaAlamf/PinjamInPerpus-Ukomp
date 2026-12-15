<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Relasi follow aktif. Unique pair menjamin idempoten.
     */
    public function up(): void
    {
        if (Schema::hasTable('user_follows')) {
            return;
        }

        Schema::create('user_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('following_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['follower_id', 'following_id'], 'uq_user_follows_pair');
            $table->index(['following_id', 'created_at'], 'idx_user_follows_following');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `user_follows` ADD CONSTRAINT `chk_user_follows_self` CHECK (`follower_id` <> `following_id`)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_follows');
    }
};
