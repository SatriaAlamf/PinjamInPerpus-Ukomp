<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pengaturan privasi sosial. Dibuat lazy bersamaan dengan profil.
     *
     * privacy_epoch naik setiap perubahan visibilitas/blok dan dipakai
     * sebagai bagian cache key agar perubahan langsung berlaku.
     */
    public function up(): void
    {
        if (Schema::hasTable('user_privacy_settings')) {
            return;
        }

        Schema::create('user_privacy_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->enum('collection_visibility', ['public', 'followers', 'private'])->default('followers');
            $table->enum('ratings_visibility', ['public', 'followers', 'private'])->default('followers');
            $table->enum('followers_list_visibility', ['public', 'followers', 'private'])->default('public');
            $table->enum('following_list_visibility', ['public', 'followers', 'private'])->default('public');
            $table->enum('lists_default_visibility', ['public', 'unlisted', 'followers', 'private'])->default('public');
            $table->boolean('allow_mentions')->default(true);
            $table->boolean('hide_from_search')->default(false);
            $table->unsignedInteger('privacy_epoch')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_privacy_settings');
    }
};
