<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom jejak migrasi pada tabel review lama (DB-34).
 * Tabel lama tidak dihapus; hanya diberi penanda agar dapat diaudit.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('book_reviews')) {
            Schema::table('book_reviews', function (Blueprint $table) {
                if (! Schema::hasColumn('book_reviews', 'migrated_rating_id')) {
                    $table->unsignedBigInteger('migrated_rating_id')->nullable()->after('report_reason');
                }

                if (! Schema::hasColumn('book_reviews', 'migrated_comment_id')) {
                    $table->unsignedBigInteger('migrated_comment_id')->nullable()->after('migrated_rating_id');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('book_reviews')) {
            Schema::table('book_reviews', function (Blueprint $table) {
                $table->dropColumn(['migrated_rating_id', 'migrated_comment_id']);
            });
        }
    }
};
