<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Rekonsiliasi schema drift WIP (ADR-SR-022).
 *
 * Kondisi dev saat Phase 0: `book_ratings` dan `book_comments` sudah ada dengan
 * kolom `member_id`/`book_rating_id` (WIP), tanpa baris di tabel `migrations`.
 *
 * Aturan:
 * 1. Tabel belum ada            → buat sesuai skema final.
 * 2. Tabel ada + skema final    → lewati.
 * 3. Tabel ada + skema lama kosong → drop & buat ulang (aman, 0 baris).
 * 4. Tabel ada + skema lama berisi data → hentikan dengan pesan jelas
 *    (jalur alter + backfill harus dijalankan manual dan diaudit).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Komentar lama harus dilepas lebih dulu: kolom book_rating_id punya FK
        // ke book_ratings sehingga drop book_ratings akan gagal bila urutannya salah.
        $this->dropLegacyComments();

        $this->reconcile(
            'book_ratings',
            fn () => $this->createRatings(),
            fn () => Schema::hasColumn('book_ratings', 'user_id'),
        );

        if (! Schema::hasTable('book_comments')) {
            $this->createComments();
        }

        if (! Schema::hasTable('comment_likes')) {
            $this->createCommentLikes();
        }
    }

    /**
     * Drop tabel komentar WIP (kosong) agar FK ke book_ratings terlepas.
     */
    private function dropLegacyComments(): void
    {
        if (! Schema::hasTable('book_comments')) {
            return;
        }

        $isFinal = Schema::hasColumn('book_comments', 'user_id')
            && Schema::hasColumn('book_comments', 'parent_id');

        if ($isFinal) {
            return;
        }

        $rows = (int) DB::table('book_comments')->count();

        if ($rows > 0) {
            throw new RuntimeException(
                "Tabel book_comments memakai skema WIP dan berisi {$rows} baris. ".
                'Jalankan jalur alter + backfill manual (docs/architecture/social-reading/16) sebelum migration ini.'
            );
        }

        Schema::drop('book_comments');
    }

    public function down(): void
    {
        // Tidak menghapus tabel: reconcile bersifat aditif dan tidak di-rollback.
    }

    private function reconcile(string $table, callable $create, callable $isFinal): void
    {
        if (! Schema::hasTable($table)) {
            $create();

            return;
        }

        if ($isFinal()) {
            return;
        }

        $rows = (int) DB::table($table)->count();

        if ($rows > 0) {
            throw new RuntimeException(
                "Tabel {$table} memakai skema WIP dan berisi {$rows} baris. ".
                'Jalankan jalur alter + backfill manual (docs/architecture/social-reading/16) sebelum migration ini.'
            );
        }

        Schema::drop($table);
        $create();
    }

    private function createRatings(): void
    {
        Schema::create('book_ratings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->decimal('rating', 2, 1);
            $table->timestamps();

            $table->unique(['book_id', 'user_id'], 'uq_ratings_book_user');
            $table->index(['book_id', 'rating'], 'idx_ratings_book_value');
            $table->index(['user_id', 'updated_at'], 'idx_ratings_user');
        });
    }

    private function createComments(): void
    {
        Schema::create('book_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('book_id')->constrained('books')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->text('body');
            $table->boolean('is_spoiler')->default(false);
            $table->enum('status', ['visible', 'hidden', 'removed'])->default('visible');
            $table->unsignedInteger('liked_count')->default(0);
            $table->unsignedInteger('replies_count')->default(0);
            $table->timestamp('edited_at')->nullable();
            $table->softDeletes();
            $table->timestamps();

            $table->index(['book_id', 'parent_id', 'status', 'created_at'], 'idx_comments_book');
            $table->index(['parent_id', 'created_at'], 'idx_comments_parent');
            $table->index(['user_id', 'created_at'], 'idx_comments_user');

            $table->foreign('parent_id')
                ->references('id')
                ->on('book_comments')
                ->cascadeOnDelete();
        });
    }

    private function createCommentLikes(): void
    {
        Schema::create('comment_likes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('comment_id')->constrained('book_comments')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['comment_id', 'user_id'], 'uq_comment_likes_pair');
            $table->index(['user_id', 'created_at'], 'idx_comment_likes_user');
        });
    }
};
