<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Deprekasi legacy ulasan tertulis (konsep Social Reading revisi).
 *
 * - `book_reviews`, `review_replies`, `review_likes` di-ARSIPKAN dengan rename
 *   ke `archived_*` (data legacy tidak hilang; konten sudah di-backfill ke
 *   `book_ratings` + `book_comments` oleh migrasi 2026_12_02_120015).
 * - `reading_list_follows` dihapus: follow/copy koleksi orang lain tidak ada
 *   pada konsep revisi.
 *
 * Kolom `allow_copy`, `allow_save`, `followers_count`, `source_list_id` pada
 * `reading_lists` dibiarkan (tidak lagi dipakai presentasi) agar migrasi tetap
 * additive dan aman dirollback.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Urutan rename: child (FK) lebih dulu agar referensi ikut terbarukan.
        if (Schema::hasTable('review_likes')) {
            Schema::rename('review_likes', 'archived_review_likes');
        }

        if (Schema::hasTable('review_replies')) {
            Schema::rename('review_replies', 'archived_review_replies');
        }

        if (Schema::hasTable('book_reviews')) {
            Schema::rename('book_reviews', 'archived_book_reviews');
        }

        if (Schema::hasTable('reading_list_follows')) {
            Schema::drop('reading_list_follows');
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('archived_book_reviews')) {
            Schema::rename('archived_book_reviews', 'book_reviews');
        }

        if (Schema::hasTable('archived_review_replies')) {
            Schema::rename('archived_review_replies', 'review_replies');
        }

        if (Schema::hasTable('archived_review_likes')) {
            Schema::rename('archived_review_likes', 'review_likes');
        }
    }
};
