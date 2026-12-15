<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom sosial untuk kartu notifikasi (Tahap 1 rancangan Social Reading revisi).
 *
 * - `actor_id`   : pengguna pemicu notifikasi (avatar + nama di kartu).
 * - `action`     : slug aksi mesin (follow_new, comment_reply, due_soon, ...).
 * - subject morph: target kanonik deep link (book | borrowing | comment | user).
 * - `thumbnail_url`: path cover buku untuk notifikasi terkait buku.
 *
 * Semua kolom nullable — baris legacy tetap valid (tampil tanpa avatar).
 * Backfill mengisi data dari `data` JSON yang sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            if (! Schema::hasColumn('notifications', 'actor_id')) {
                $table->foreignId('actor_id')->nullable()->after('user_id')
                    ->constrained('users')->nullOnDelete();
            }

            if (! Schema::hasColumn('notifications', 'action')) {
                $table->string('action', 60)->nullable()->after('type');
            }

            if (! Schema::hasColumn('notifications', 'subject_type')) {
                $table->string('subject_type', 60)->nullable()->after('action');
                $table->unsignedBigInteger('subject_id')->nullable()->after('subject_type');
            }

            if (! Schema::hasColumn('notifications', 'thumbnail_url')) {
                $table->string('thumbnail_url')->nullable()->after('subject_id');
            }
        });

        Schema::table('notifications', function (Blueprint $table) {
            $table->index(['subject_type', 'subject_id'], 'idx_notifications_subject');
        });

        $this->backfillCommunity();
        $this->backfillLibrary();
    }

    public function down(): void
    {
        Schema::table('notifications', function (Blueprint $table) {
            if (Schema::hasColumn('notifications', 'subject_type')) {
                $table->dropIndex('idx_notifications_subject');
                $table->dropColumn(['subject_type', 'subject_id']);
            }
        });

        Schema::table('notifications', function (Blueprint $table) {
            foreach (['actor_id', 'action', 'thumbnail_url'] as $column) {
                if (Schema::hasColumn('notifications', $column)) {
                    $table->dropConstrainedForeignId('actor_id');
                    $table->dropColumn(['action', 'thumbnail_url']);
                    return;
                }
            }
        });
    }

    /**
     * Baris komunitas: aktor dari data.actor_username, aksi dari event_type,
     * subject komentar/buku dari data.
     */
    private function backfillCommunity(): void
    {
        $actionMap = [
            'COMMUNITY_FOLLOW' => 'follow_new',
            'COMMUNITY_FOLLOW_REQUEST' => 'follow_request',
            'COMMUNITY_FOLLOW_ACCEPTED' => 'follow_accepted',
            'COMMENT_REPLY' => 'comment_reply',
            'COMMENT_LIKE' => 'comment_liked',
        ];

        $rows = DB::table('notifications')
            ->where('category', 'community')
            ->whereNull('actor_id')
            ->get(['id', 'event_type', 'data']);

        foreach ($rows as $row) {
            $data = json_decode((string) $row->data, true) ?: [];
            $updates = [];

            $username = $data['actor_username'] ?? null;
            if ($username) {
                $actorId = DB::table('user_profiles')->where('username', $username)->value('user_id');
                if ($actorId) {
                    $updates['actor_id'] = $actorId;
                    $updates['subject_type'] = 'user';
                    $updates['subject_id'] = $actorId;
                }
            }

            if ($row->event_type && isset($actionMap[$row->event_type])) {
                $updates['action'] = $actionMap[$row->event_type];
            }

            $commentId = $data['comment_id'] ?? null;
            if ($commentId) {
                $updates['subject_type'] = 'book_comment';
                $updates['subject_id'] = (int) $commentId;
            }

            $bookId = $data['book_id'] ?? null;
            if ($bookId) {
                $cover = DB::table('books')->where('id', $bookId)->value('cover');
                if ($cover) {
                    $updates['thumbnail_url'] = $cover;
                }
                if (! $commentId) {
                    $updates['subject_type'] = 'book';
                    $updates['subject_id'] = (int) $bookId;
                }
            }

            if ($updates !== []) {
                DB::table('notifications')->where('id', $row->id)->update($updates);
            }
        }
    }

    /**
     * Baris perpustakaan: aksi dari type, subject buku/peminjaman dari data.
     */
    private function backfillLibrary(): void
    {
        $actionMap = [
            'borrow_success' => 'borrowed',
            'due_reminder' => 'due_soon',
            'overdue' => 'overdue',
            'return_success' => 'returned',
            'extension_approved' => 'extension_approved',
            'extension_rejected' => 'extension_rejected',
            'fine' => 'fine',
            'fine_created' => 'fine_created',
            'fine_paid' => 'fine_paid',
            'loan' => 'loan',
            'reservation_available' => 'reservation_available',
        ];

        $rows = DB::table('notifications')
            ->where('category', 'library')
            ->whereNull('action')
            ->get(['id', 'type', 'data']);

        foreach ($rows as $row) {
            $data = json_decode((string) $row->data, true) ?: [];
            $updates = [];

            if ($row->type && isset($actionMap[$row->type])) {
                $updates['action'] = $actionMap[$row->type];
            }

            $bookId = $data['book_id'] ?? null;
            if ($bookId) {
                $cover = DB::table('books')->where('id', $bookId)->value('cover');
                if ($cover) {
                    $updates['thumbnail_url'] = $cover;
                }
                $updates['subject_type'] = 'book';
                $updates['subject_id'] = (int) $bookId;
            }

            $borrowingId = $data['borrowing_id'] ?? null;
            if ($borrowingId) {
                $updates['subject_type'] = 'borrowing';
                $updates['subject_id'] = (int) $borrowingId;
            }

            if ($updates !== []) {
                DB::table('notifications')->where('id', $row->id)->update($updates);
            }
        }
    }
};
