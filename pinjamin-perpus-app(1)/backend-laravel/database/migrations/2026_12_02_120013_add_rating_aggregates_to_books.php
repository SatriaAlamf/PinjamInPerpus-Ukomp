<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom agregat rating di tabel books (R-01, DB-33).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('books', 'rating_avg')) {
            Schema::table('books', function (Blueprint $table) {
                $table->decimal('rating_avg', 3, 2)->default(0)->after('cover');
                $table->unsignedInteger('rating_count')->default(0)->after('rating_avg');
                $table->index('rating_avg', 'idx_books_rating_avg');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('books', 'rating_avg')) {
            Schema::table('books', function (Blueprint $table) {
                $table->dropIndex('idx_books_rating_avg');
                $table->dropColumn(['rating_avg', 'rating_count']);
            });
        }
    }
};
