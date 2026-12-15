<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookFavorite;
use App\Models\User;
use App\Services\Social\ReadingCollectionService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class FavoriteController extends Controller
{
    use ApiResponse;

    /**
     * Get member's favorite books
     */
    public function index(Request $request)
    {
        $member = $request->user();

        $query = BookFavorite::where('member_id', $member->id)
            ->with(['book' => function ($q) {
                $q->with('category:id,name');
            }])
            ->latest();

        $perPage = $request->get('per_page', 20);
        $favorites = $query->paginate($perPage);

        // Transform to return books with computed attributes
        $favorites->getCollection()->transform(function ($favorite) {
            $book = $favorite->book;

            return array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'average_rating' => $book->average_rating,
                'favorite_id' => $favorite->id,
                'favorited_at' => $favorite->created_at,
            ]);
        });

        return $this->paginatedResponse($favorites);
    }

    /**
     * Toggle favorite on a book
     */
    public function toggle(Request $request, Book $book)
    {
        $member = $request->user();

        $existing = BookFavorite::where('member_id', $member->id)
            ->where('book_id', $book->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $isFavorited = false;
        } else {
            BookFavorite::create([
                'member_id' => $member->id,
                'book_id' => $book->id,
            ]);
            $isFavorited = true;
        }

        $entryOwner = $member->user_id ? User::find($member->user_id) : null;
        if ($entryOwner) {
            app(ReadingCollectionService::class)
                ->markFavoriteFromLegacy($entryOwner, $book, $isFavorited);
        }

        return $this->successResponse([
            'is_favorited' => $isFavorited,
            'favorite_count' => $book->favorites()->count(),
        ], $isFavorited ? 'Buku ditambahkan ke favorit' : 'Buku dihapus dari favorit');
    }

    /**
     * Check if a book is favorited by current member
     */
    public function check(Request $request, Book $book)
    {
        $member = $request->user();

        $isFavorited = BookFavorite::where('member_id', $member->id)
            ->where('book_id', $book->id)
            ->exists();

        return $this->successResponse([
            'is_favorited' => $isFavorited,
            'favorite_count' => $book->favorites()->count(),
        ]);
    }

    /**
     * Get favorite book IDs for current member (for batch checking in catalog)
     */
    public function ids(Request $request)
    {
        $member = $request->user();

        $ids = BookFavorite::where('member_id', $member->id)
            ->pluck('book_id')
            ->toArray();

        return $this->successResponse([
            'book_ids' => $ids,
        ]);
    }
}
