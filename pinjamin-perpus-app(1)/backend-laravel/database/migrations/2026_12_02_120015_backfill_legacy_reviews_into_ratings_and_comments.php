<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Backfill data review lama ke rating/komentar baru (DB-35..DB-38).
 *
 * Idempoten: hanya membuat baris yang belum ada (unique book+user).
 * Nilai rating lama (1–5) dipertahankan; rating baru boleh 0.5–5.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('book_reviews') && Schema::hasTable('book_ratings')) {
            $this->backfillRatings();
            $this->backfillComments();
        }

        if (Schema::hasTable('review_replies') && Schema::hasTable('book_comments')) {
            $this->backfillReplies();
        }

        if (Schema::hasTable('review_likes') && Schema::hasTable('comment_likes')) {
            $this->backfillLikes();
        }

        $this->recountBooks();
    }

    public function down(): void
    {
        // Backfill tidak di-rollback otomatis.
    }

    private function backfillRatings(): void
    {
        $rows = DB::table('book_reviews as r')
            ->join('members as m', 'm.id', '=', 'r.member_id')
            ->leftJoin('book_ratings as br', function ($join) {
                $join->on('br.book_id', '=', 'r.book_id')
                    ->on('br.user_id', '=', 'm.user_id');
            })
            ->whereNull('br.id')
            ->select('r.id', 'r.book_id', 'r.rating', 'r.created_at', 'r.updated_at', 'm.user_id')
            ->get();

        foreach ($rows as $row) {
            $rating = max(0.5, min(5.0, (float) $row->rating));

            $ratingId = DB::table('book_ratings')->insertGetId([
                'book_id' => $row->book_id,
                'user_id' => $row->user_id,
                'rating' => $rating,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);

            DB::table('book_reviews')
                ->where('id', $row->id)
                ->update(['migrated_rating_id' => $ratingId]);
        }
    }

    private function backfillComments(): void
    {
        $rows = DB::table('book_reviews as r')
            ->join('members as m', 'm.id', '=', 'r.member_id')
            ->whereNotNull('r.comment')
            ->where('r.comment', '<>', '')
            ->select('r.id', 'r.book_id', 'r.comment', 'r.created_at', 'r.updated_at', 'm.user_id')
            ->get();

        foreach ($rows as $row) {
            $commentId = DB::table('book_comments')->insertGetId([
                'book_id' => $row->book_id,
                'user_id' => $row->user_id,
                'parent_id' => null,
                'body' => $row->comment,
                'is_spoiler' => false,
                'status' => 'visible',
                'liked_count' => 0,
                'replies_count' => 0,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);

            DB::table('book_reviews')
                ->where('id', $row->id)
                ->update(['migrated_comment_id' => $commentId]);
        }
    }

    private function backfillReplies(): void
    {
        $rows = DB::table('review_replies as rr')
            ->join('book_reviews as r', 'r.id', '=', 'rr.review_id')
            ->join('members as m', 'm.id', '=', 'rr.member_id')
            ->whereNotNull('r.migrated_comment_id')
            ->select(
                'rr.id',
                'rr.content',
                'rr.is_hidden',
                'rr.created_at',
                'rr.updated_at',
                'r.migrated_comment_id as parent_id',
                'm.user_id',
            )
            ->get();

        foreach ($rows as $row) {
            $exists = DB::table('book_comments')
                ->where('parent_id', $row->parent_id)
                ->where('user_id', $row->user_id)
                ->where('body', $row->content)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('book_comments')->insert([
                'book_id' => DB::table('book_comments')->where('id', $row->parent_id)->value('book_id'),
                'user_id' => $row->user_id,
                'parent_id' => $row->parent_id,
                'body' => $row->content,
                'is_spoiler' => false,
                'status' => $row->is_hidden ? 'hidden' : 'visible',
                'liked_count' => 0,
                'replies_count' => 0,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
        }
    }

    private function backfillLikes(): void
    {
        $rows = DB::table('review_likes as rl')
            ->join('book_reviews as r', 'r.id', '=', 'rl.review_id')
            ->join('members as m', 'm.id', '=', 'rl.member_id')
            ->whereNotNull('r.migrated_comment_id')
            ->select('rl.created_at', 'r.migrated_comment_id as comment_id', 'm.user_id')
            ->get();

        foreach ($rows as $row) {
            $exists = DB::table('comment_likes')
                ->where('comment_id', $row->comment_id)
                ->where('user_id', $row->user_id)
                ->exists();

            if ($exists) {
                continue;
            }

            DB::table('comment_likes')->insert([
                'comment_id' => $row->comment_id,
                'user_id' => $row->user_id,
                'created_at' => $row->created_at,
                'updated_at' => $row->created_at,
            ]);
        }
    }

    private function recountBooks(): void
    {
        if (! Schema::hasColumn('books', 'rating_avg')) {
            return;
        }

        DB::table('books')->update(['rating_avg' => 0, 'rating_count' => 0]);

        $totals = DB::table('book_ratings')
            ->selectRaw('book_id, COUNT(*) as total, AVG(rating) as average')
            ->groupBy('book_id')
            ->get();

        foreach ($totals as $row) {
            DB::table('books')->where('id', $row->book_id)->update([
                'rating_avg' => round((float) $row->average, 2),
                'rating_count' => (int) $row->total,
            ]);
        }

        DB::table('book_comments')
            ->whereNull('parent_id')
            ->selectRaw('id')
            ->orderBy('id')
            ->chunk(200, function ($comments) {
                foreach ($comments as $comment) {
                    DB::table('book_comments')->where('id', $comment->id)->update([
                        'replies_count' => DB::table('book_comments')->where('parent_id', $comment->id)->count(),
                    ]);
                }
            });

        DB::table('book_comments')
            ->selectRaw('id')
            ->orderBy('id')
            ->chunk(200, function ($comments) {
                foreach ($comments as $comment) {
                    DB::table('book_comments')->where('id', $comment->id)->update([
                        'liked_count' => DB::table('comment_likes')->where('comment_id', $comment->id)->count(),
                    ]);
                }
            });
    }
};
