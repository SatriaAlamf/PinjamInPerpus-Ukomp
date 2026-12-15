<?php

namespace App\Services\Social;

use App\Models\Book;
use App\Models\BookRating;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Rating buku 0.5–5 (step 0.5) — R-01..R-04.
 *
 * Rating tidak mensyaratkan riwayat pinjam (D-8, BR-32); syaratnya
 * keanggotaan aktif yang dicek middleware/controller.
 */
class RatingService
{
    private const LABELS = ['0.5', '1.0', '1.5', '2.0', '2.5', '3.0', '3.5', '4.0', '4.5', '5.0'];

    /**
     * @return array<string,mixed>
     */
    public function summary(Book $book, ?User $viewer): array
    {
        $count = BookRating::query()->where('book_id', $book->id)->count();
        $average = $count > 0
            ? round((float) BookRating::query()->where('book_id', $book->id)->avg('rating'), 1)
            : 0.0;

        $distribution = array_fill_keys(self::LABELS, 0);

        // Jangan memakai pluck: kunci array PHP mengubah "4.5" menjadi integer 4.
        $rows = BookRating::query()
            ->where('book_id', $book->id)
            ->selectRaw('rating, COUNT(*) as total')
            ->groupBy('rating')
            ->get();

        foreach ($rows as $row) {
            $key = number_format((float) $row->rating, 1, '.', '');

            if (array_key_exists($key, $distribution)) {
                $distribution[$key] = (int) $row->total;
            }
        }

        $myRating = null;
        if ($viewer !== null) {
            $myRating = BookRating::query()
                ->where('book_id', $book->id)
                ->where('user_id', $viewer->id)
                ->value('rating');

            $myRating = $myRating !== null ? (float) $myRating : null;
        }

        return [
            'average_rating' => $average,
            'ratings_count' => $count,
            'distribution' => $distribution,
            'my_rating' => $myRating,
            'can_rate' => $viewer?->hasActiveMembership() ?? false,
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function upsert(User $user, Book $book, float $rating): array
    {
        DB::transaction(function () use ($user, $book, $rating) {
            BookRating::updateOrCreate(
                ['book_id' => $book->id, 'user_id' => $user->id],
                ['rating' => $rating],
            );

            $this->recount($book);
        });

        return $this->summary($book->refresh(), $user);
    }

    /**
     * @return array<string,mixed>
     */
    public function remove(User $user, Book $book): array
    {
        DB::transaction(function () use ($user, $book) {
            BookRating::query()
                ->where('book_id', $book->id)
                ->where('user_id', $user->id)
                ->delete();

            $this->recount($book);
        });

        return $this->summary($book->refresh(), $user);
    }

    /**
     * @return array<string,mixed>
     */
    public function mySummary(User $user, Book $book): array
    {
        $myRating = BookRating::query()
            ->where('book_id', $book->id)
            ->where('user_id', $user->id)
            ->value('rating');

        $commentCount = \App\Models\BookComment::query()
            ->where('book_id', $book->id)
            ->where('user_id', $user->id)
            ->count();

        $isMember = $user->hasActiveMembership();

        return [
            'my_rating' => $myRating !== null ? (float) $myRating : null,
            'can_rate' => $isMember,
            'my_comment_count' => $commentCount,
            'rating_eligible' => $isMember,
        ];
    }

    public function recount(Book $book): void
    {
        $stats = BookRating::query()
            ->where('book_id', $book->id)
            ->selectRaw('COUNT(*) as total, AVG(rating) as average')
            ->first();

        $book->forceFill([
            'rating_avg' => $stats && $stats->total > 0 ? round((float) $stats->average, 2) : 0,
            'rating_count' => $stats ? (int) $stats->total : 0,
        ])->save();
    }
}
