<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Sesi stock opname (inspeksi koleksi).
     */
    public function up(): void
    {
        if (Schema::hasTable('inspection_sessions')) {
            return;
        }

        Schema::create('inspection_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique('uq_inspection_sessions_code');
            $table->string('name', 150);
            $table->enum('scope_type', ['all', 'category', 'location', 'custom', 'rack'])->default('all');
            $table->unsignedBigInteger('scope_category_id')->nullable();
            $table->unsignedBigInteger('scope_location_id')->nullable();
            $table->date('scheduled_date');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->enum('status', [
                'draft', 'scheduled', 'in_progress', 'completed', 'completed_with_gaps', 'cancelled',
            ])->default('draft');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->unsignedBigInteger('created_by');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index('status', 'idx_inspection_sessions_status');
            $table->index('scheduled_date', 'idx_inspection_sessions_date');
            $table->index('assigned_to', 'idx_inspection_sessions_assignee');

            $table->foreign('scope_category_id', 'fk_inspection_sessions_category')
                ->references('id')->on('categories')
                ->nullOnDelete();

            $table->foreign('scope_location_id', 'fk_inspection_sessions_location')
                ->references('id')->on('locations')
                ->nullOnDelete();

            $table->foreign('assigned_to', 'fk_inspection_sessions_assignee')
                ->references('id')->on('users')
                ->nullOnDelete();

            $table->foreign('created_by', 'fk_inspection_sessions_creator')
                ->references('id')->on('users')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_sessions');
    }
};
