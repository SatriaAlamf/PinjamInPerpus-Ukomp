<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Kasus pemeliharaan per eksemplar.
     */
    public function up(): void
    {
        if (Schema::hasTable('copy_maintenance')) {
            return;
        }

        Schema::create('copy_maintenance', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('book_copy_id');
            $table->enum('source', ['inspection', 'return', 'report', 'manual'])->default('manual');
            $table->unsignedBigInteger('inspection_id')->nullable();
            $table->unsignedBigInteger('borrowing_id')->nullable();
            $table->enum('severity', ['minor', 'moderate', 'severe'])->default('minor');
            $table->enum('status', [
                'reported', 'assessed', 'in_progress', 'completed', 'unrepairable', 'cancelled',
                // Blueprint v1.0 §10 (K-4): alur approval Admin.
                'pending_approval', 'approved', 'rejected', 'pending_retirement',
            ])->default('reported');
            $table->enum('action', ['repair_internal', 'repair_external', 'replace', 'retire'])->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('estimated_cost')->nullable();
            $table->unsignedInteger('actual_cost')->nullable();
            $table->string('vendor', 150)->nullable();
            $table->unsignedBigInteger('pic_user_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('photo_before', 255)->nullable();
            $table->string('photo_after', 255)->nullable();
            $table->unsignedBigInteger('created_by');
            $table->timestamps();

            $table->index(['book_copy_id', 'status'], 'idx_copy_maintenance_copy');
            $table->index('status', 'idx_copy_maintenance_status');
            $table->index('pic_user_id', 'idx_copy_maintenance_pic');

            $table->foreign('book_copy_id', 'fk_copy_maintenance_copy')
                ->references('id')->on('book_copies')
                ->restrictOnDelete();

            $table->foreign('inspection_id', 'fk_copy_maintenance_inspection')
                ->references('id')->on('copy_inspections')
                ->nullOnDelete();

            $table->foreign('borrowing_id', 'fk_copy_maintenance_borrowing')
                ->references('id')->on('borrowings')
                ->nullOnDelete();

            $table->foreign('pic_user_id', 'fk_copy_maintenance_pic')
                ->references('id')->on('users')
                ->nullOnDelete();

            $table->foreign('created_by', 'fk_copy_maintenance_creator')
                ->references('id')->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('copy_maintenance');
    }
};
