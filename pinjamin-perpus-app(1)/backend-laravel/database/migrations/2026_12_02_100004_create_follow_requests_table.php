<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Permintaan follow untuk profil privat. Satu baris per pasangan;
     * status direset (bukan insert baru) saat mengajukan ulang.
     */
    public function up(): void
    {
        if (Schema::hasTable('follow_requests')) {
            return;
        }

        Schema::create('follow_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('target_id')->constrained('users')->cascadeOnDelete();
            $table->enum('status', ['pending', 'accepted', 'rejected', 'cancelled'])->default('pending');
            $table->timestamp('acted_at')->nullable();
            $table->timestamps();

            $table->unique(['requester_id', 'target_id'], 'uq_follow_requests_pair');
            $table->index(['target_id', 'status', 'created_at'], 'idx_follow_requests_target');
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `follow_requests` ADD CONSTRAINT `chk_follow_requests_self` CHECK (`requester_id` <> `target_id`)');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('follow_requests');
    }
};
