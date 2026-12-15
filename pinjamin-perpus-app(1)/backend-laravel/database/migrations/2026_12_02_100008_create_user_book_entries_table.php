<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_book_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->enum('status', [
                'currently_reading',
                'want_to_read',
                'read',
                'paused',
                'did_not_finish',
            ])->default('want_to_read');
            $table->boolean('is_favorite')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('last_status_changed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'book_id'], 'uq_entries_user_book');
            $table->index(['user_id', 'status', 'updated_at'], 'idx_entries_user_status');
            $table->index(['user_id', 'is_favorite', 'updated_at'], 'idx_entries_user_fav');
            $table->index('book_id', 'idx_entries_book');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_book_entries');
    }
};
