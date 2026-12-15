<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Hasil pemeriksaan per eksemplar dalam satu sesi.
     *
     * UNIQUE (session, copy) menjamin idempotensi scan ganda.
     */
    public function up(): void
    {
        if (Schema::hasTable('copy_inspections')) {
            return;
        }

        Schema::create('copy_inspections', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('inspection_session_id');
            $table->unsignedBigInteger('book_copy_id');
            $table->enum('result', ['found', 'not_found', 'skipped', 'damaged', 'wrong_location']);
            $table->enum('condition_observed', [
                'excellent', 'good', 'fair', 'poor', 'damaged',
            ])->nullable();
            $table->unsignedBigInteger('location_observed_id')->nullable();
            $table->string('notes', 255)->nullable();
            $table->json('photos')->nullable();
            $table->unsignedBigInteger('inspected_by')->nullable();
            $table->timestamp('inspected_at');
            $table->timestamps();

            $table->unique(
                ['inspection_session_id', 'book_copy_id'],
                'uq_copy_inspections_session_copy'
            );
            $table->index(['book_copy_id', 'inspected_at'], 'idx_copy_inspections_copy');
            $table->index('result', 'idx_copy_inspections_result');

            $table->foreign('inspection_session_id', 'fk_copy_inspections_session')
                ->references('id')->on('inspection_sessions')
                ->cascadeOnDelete();

            $table->foreign('book_copy_id', 'fk_copy_inspections_copy')
                ->references('id')->on('book_copies')
                ->restrictOnDelete();

            $table->foreign('location_observed_id', 'fk_copy_inspections_location')
                ->references('id')->on('locations')
                ->nullOnDelete();

            $table->foreign('inspected_by', 'fk_copy_inspections_inspector')
                ->references('id')->on('users')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('copy_inspections');
    }
};
