<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill favorit lama (book_favorites member-level) menjadi entri koleksi
 * user-level. Idempoten: hanya membuat entri yang belum ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('book_favorites') || ! Schema::hasTable('members')) {
            return;
        }

        $rows = DB::table('book_favorites as f')
            ->join('members as m', 'm.id', '=', 'f.member_id')
            ->select('m.user_id', 'f.book_id', 'f.created_at')
            ->whereNotNull('m.user_id')
            ->orderBy('f.id')
            ->get();

        $now = now();

        foreach ($rows as $row) {
            $exists = DB::table('user_book_entries')
                ->where('user_id', $row->user_id)
                ->where('book_id', $row->book_id)
                ->exists();

            if ($exists) {
                DB::table('user_book_entries')
                    ->where('user_id', $row->user_id)
                    ->where('book_id', $row->book_id)
                    ->update(['is_favorite' => true, 'updated_at' => $now]);

                continue;
            }

            DB::table('user_book_entries')->insert([
                'user_id' => $row->user_id,
                'book_id' => $row->book_id,
                'status' => 'want_to_read',
                'is_favorite' => true,
                'last_status_changed_at' => $now,
                'created_at' => $row->created_at ?? $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Backfill tidak di-rollback: data pengguna tidak dihapus otomatis.
    }
};
