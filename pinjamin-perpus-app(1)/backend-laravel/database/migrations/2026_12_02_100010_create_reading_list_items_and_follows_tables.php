<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reading_list_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reading_list_id')->constrained('reading_lists')->cascadeOnDelete();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('note', 300)->nullable();
            $table->timestamps();

            $table->unique(['reading_list_id', 'book_id'], 'uq_list_items_book');
            $table->index(['reading_list_id', 'position'], 'idx_list_items_order');
            $table->index('book_id', 'idx_list_items_book');
        });

        Schema::create('reading_list_follows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reading_list_id')->constrained('reading_lists')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['reading_list_id', 'user_id'], 'uq_list_follows_pair');
            $table->index(['user_id', 'created_at'], 'idx_list_follows_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reading_list_follows');
        Schema::dropIfExists('reading_list_items');
    }
};
