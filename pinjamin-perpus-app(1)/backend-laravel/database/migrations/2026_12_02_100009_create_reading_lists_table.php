<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reading_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('title', 120);
            $table->string('slug', 16)->unique();
            $table->string('description', 1000)->nullable();
            $table->string('cover_path')->nullable();
            $table->enum('cover_mode', ['auto', 'custom'])->default('auto');
            $table->enum('visibility', ['public', 'unlisted', 'followers', 'private'])
                ->default('public');
            $table->boolean('allow_comments')->default(true);
            $table->boolean('allow_copy')->default(true);
            $table->boolean('allow_save')->default(true);
            $table->unsignedInteger('items_count')->default(0);
            $table->unsignedInteger('followers_count')->default(0);
            $table->foreignId('source_list_id')->nullable()
                ->constrained('reading_lists')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['user_id', 'updated_at'], 'idx_lists_owner');
            $table->index(['visibility', 'created_at'], 'idx_lists_discover');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reading_lists');
    }
};
