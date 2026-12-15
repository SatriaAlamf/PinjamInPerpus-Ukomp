<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookComment;
use App\Models\BookRating;
use App\Models\User;
use App\Models\UserBookEntry;
use App\Models\UserFollow;
use App\Services\Social\BookPresenter;
use App\Services\Social\SocialAccessService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Beranda Social Reading (konsep §16): aktivitas terstruktur, bukan feed
 * postingan. Semua bagian berasal dari interaksi nyata terhadap buku.
 */
class SocialHomeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly BookPresenter $books,
        private readonly SocialAccessService $access,
    ) {}

    public function index(Request $request)
    {
        $viewer = $request->user() ?? $this->optionalUser($request);

        return $this->successResponse([
            'recommended' => $this->recommended($viewer),
            'followed_activity' => $this->followedActivity($viewer),
            'most_commented' => $this->mostCommented(),
            'top_rated' => $this->topRated($viewer),
            'continue' => $this->continueReading($viewer),
        ]);
    }

    /**
     * Rekomendasi sederhana: buku dengan rating tinggi yang belum dinilai
     * pengguna (fallback: rating tertinggi untuk anonymous).
     */
    private function recommended(?User $viewer): array
    {
        $query = Book::query()
            ->where('rating_count', '>', 0)
            ->orderByDesc('rating_avg')
            ->orderByDesc('rating_count')
            ->limit(8);

        if ($viewer) {
            $ratedIds = BookRating::query()
                ->where('user_id', $viewer->id)
                ->pluck('book_id');

            if ($ratedIds->isNotEmpty()) {
                $query->whereNotIn('id', $ratedIds);
            }
        }

        return $query->get()
            ->map(fn (Book $book) => $this->books->summary($book))
            ->values()
            ->all();
    }

    /**
     * Aktivitas terstruktur dari pembaca yang diikuti: rating terbaru,
     * komentar terbaru, dan status bacaan terbaru (sesuai privasi aktor).
     */
    private function followedActivity(?User $viewer): array
    {
        if (! $viewer) {
            return [];
        }

        $followedIds = UserFollow::query()
            ->where('follower_id', $viewer->id)
            ->pluck('following_id');

        if ($followedIds->isEmpty()) {
            return [];
        }

        $visibleIds = $followedIds
            ->filter(fn ($id) => $this->actorVisible($viewer, (int) $id))
            ->values();

        if ($visibleIds->isEmpty()) {
            return [];
        }

        // Preload aktor + profil sekali (hindari N+1 per item aktivitas).
        $actors = User::query()
            ->with('socialProfile')
            ->whereIn('id', $visibleIds)
            ->get()
            ->keyBy('id');

        $items = [];

        // Rating terbaru
        BookRating::query()
            ->with('book')
            ->whereIn('user_id', $visibleIds)
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get()
            ->each(function (BookRating $rating) use (&$items, $actors) {
                if (! $rating->book) {
                    return;
                }

                $items[] = [
                    'actor' => $this->actorSummary($actors->get((int) $rating->user_id)),
                    'verb' => 'rated',
                    'verb_label' => 'memberikan rating',
                    'book' => $this->books->summary($rating->book),
                    'payload' => ['rating_value' => (float) $rating->rating],
                    'created_at' => $rating->updated_at?->toISOString(),
                ];
            });

        // Komentar terbaru
        BookComment::query()
            ->with('book')
            ->whereIn('user_id', $visibleIds)
            ->where('status', 'visible')
            ->whereNull('parent_id')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get()
            ->each(function (BookComment $comment) use (&$items, $actors) {
                if (! $comment->book) {
                    return;
                }

                $items[] = [
                    'actor' => $this->actorSummary($actors->get((int) $comment->user_id)),
                    'verb' => 'commented',
                    'verb_label' => 'mengomentari',
                    'book' => $this->books->summary($comment->book),
                    'payload' => ['snippet' => mb_substr($comment->body, 0, 140)],
                    'created_at' => $comment->created_at?->toISOString(),
                ];
            });

        // Status bacaan terbaru
        UserBookEntry::query()
            ->with('book')
            ->whereIn('user_id', $visibleIds)
            ->orderByDesc('updated_at')
            ->limit(5)
            ->get()
            ->each(function (UserBookEntry $entry) use (&$items, $actors) {
                if (! $entry->book) {
                    return;
                }

                $items[] = [
                    'actor' => $this->actorSummary($actors->get((int) $entry->user_id)),
                    'verb' => 'reading_status',
                    'verb_label' => $this->readingVerb($entry->status),
                    'book' => $this->books->summary($entry->book),
                    'payload' => ['status' => $entry->status],
                    'created_at' => $entry->updated_at?->toISOString(),
                ];
            });

        usort($items, fn ($a, $b) => strcmp($b['created_at'] ?? '', $a['created_at'] ?? ''));

        return array_slice($items, 0, 8);
    }

    /**
     * Buku yang sedang ramai dikomentari (7 hari terakhir).
     */
    private function mostCommented(): array
    {
        $bookIds = BookComment::query()
            ->where('status', 'visible')
            ->where('created_at', '>=', now()->subDays(7))
            ->groupBy('book_id')
            ->orderByRaw('COUNT(*) DESC')
            ->limit(6)
            ->pluck('book_id');

        if ($bookIds->isEmpty()) {
            return [];
        }

        return Book::query()
            ->whereIn('id', $bookIds)
            ->get()
            ->sortByDesc(fn (Book $book) => array_search($book->id, $bookIds->all(), true) ?? 99)
            ->map(fn (Book $book) => $this->books->summary($book))
            ->values()
            ->all();
    }

    /**
     * Buku dengan rating komunitas menarik.
     */
    private function topRated(?User $viewer): array
    {
        $query = Book::query()
            ->where('rating_count', '>=', 1)
            ->orderByDesc('rating_avg')
            ->orderByDesc('rating_count')
            ->limit(6);

        if ($viewer) {
            $ratedIds = BookRating::query()->where('user_id', $viewer->id)->pluck('book_id');
            if ($ratedIds->isNotEmpty()) {
                $query->whereNotIn('id', $ratedIds);
            }
        }

        return $query->get()
            ->map(fn (Book $book) => $this->books->summary($book))
            ->values()
            ->all();
    }

    /**
     * Lanjutkan membaca: Currently Reading milik member.
     */
    private function continueReading(?User $viewer): array
    {
        if (! $viewer) {
            return [];
        }

        return UserBookEntry::query()
            ->with('book')
            ->where('user_id', $viewer->id)
            ->where('status', 'currently_reading')
            ->orderByDesc('updated_at')
            ->limit(6)
            ->get()
            ->filter(fn (UserBookEntry $entry) => $entry->book !== null)
            ->map(fn (UserBookEntry $entry) => $this->books->summary($entry->book))
            ->values()
            ->all();
    }

    /**
     * Aktivitas bacaan aktor hanya tampil bila privasinya mengizinkan viewer.
     */
    private function actorVisible(User $viewer, int $actorId): bool
    {
        $actor = User::find($actorId);
        if (! $actor || $actor->status !== 'active') {
            return false;
        }

        $settings = DB::table('user_privacy_settings')
            ->where('user_id', $actorId)
            ->first();

        $visibility = $settings->activity_visibility
            ?? $settings->ratings_visibility
            ?? 'followers';

        return $this->access->canViewContent($viewer, $visibility, $actor);
    }

    private function actorSummary(?User $user): array
    {
        $profile = $user?->socialProfile;

        return [
            'id' => $user?->id,
            'name' => $profile?->display_name ?? $user?->name,
            'username' => $profile?->username,
            'avatar_url' => $profile?->avatar_path
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($profile->avatar_path)
                : null,
        ];
    }

    private function readingVerb(string $status): string
    {
        return match ($status) {
            'currently_reading' => 'mulai membaca',
            'read' => 'menyelesaikan',
            'paused' => 'menjeda',
            'did_not_finish' => 'berhenti membaca',
            default => 'menambahkan ke bacaan',
        };
    }

    /**
     * Resolusi opsional pengguna dari Bearer token (route publik).
     */
    private function optionalUser(Request $request): ?User
    {
        $token = $request->bearerToken();
        if (! $token) {
            return null;
        }

        $accessToken = \Laravel\Sanctum\PersonalAccessToken::findToken($token);

        return $accessToken?->tokenable;
    }
}
