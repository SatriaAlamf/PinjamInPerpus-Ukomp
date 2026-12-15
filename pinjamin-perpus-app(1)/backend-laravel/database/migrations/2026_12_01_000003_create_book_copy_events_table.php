<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Riwayat eksemplar (append-only).
     *
     * Tanpa updated_at. event_type divalidasi di aplikasi (bukan DB enum)
     * agar penambahan tipe tidak memerlukan migration.
     */
    public function up(): void
    {
        if (Schema::hasTable('book_copy_events')) {
            return;
        }

        Schema::create('book_copy_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_copy_id');
            $table->string('event_type', 40);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->string('from_condition', 20)->nullable();
            $table->string('to_condition', 20)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_role', 20)->nullable();
            $table->string('reason', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['book_copy_id', 'created_at'], 'idx_copy_events_copy_time');
            $table->index('event_type', 'idx_copy_events_type');
            $table->index('actor_id', 'idx_copy_events_actor');
            $table->index('created_at', 'idx_copy_events_created');

            $table->foreign('book_copy_id', 'fk_copy_events_copy')
                ->references('id')->on('book_copies')
                ->restrictOnDelete();

            $table->foreign('actor_id', 'fk_copy_events_actor')
                ->references('id')->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('book_copy_events');
    }
};
