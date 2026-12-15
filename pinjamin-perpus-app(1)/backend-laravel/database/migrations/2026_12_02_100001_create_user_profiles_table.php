<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Identitas sosial 1:1 untuk setiap user (akun), termasuk Guest.
     *
     * Counter (followers/following/books_read/lists) di-cache di sini dan
     * selalu diperbarui dalam transaksi yang sama dengan mutasinya.
     */
    public function up(): void
    {
        if (Schema::hasTable('user_profiles')) {
            return;
        }

        Schema::create('user_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('username', 30)->unique();
            $table->string('display_name', 60);
            $table->string('bio', 300)->nullable();
            $table->string('avatar_path', 255)->nullable();
            $table->timestamp('avatar_updated_at')->nullable();
            $table->enum('profile_visibility', ['public', 'private'])->default('public');
            $table->timestamp('username_changed_at')->nullable();
            $table->timestamp('last_active_at')->nullable();
            $table->unsignedInteger('followers_count')->default(0);
            $table->unsignedInteger('following_count')->default(0);
            $table->unsignedInteger('books_read_count')->default(0);
            $table->unsignedInteger('lists_count')->default(0);
            $table->timestamps();

            $table->index(['profile_visibility', 'created_at'], 'idx_profiles_visibility');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_profiles');
    }
};
