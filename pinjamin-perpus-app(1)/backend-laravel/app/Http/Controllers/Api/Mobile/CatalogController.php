<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookFavorite;
use App\Models\Category;
use App\Models\ReviewLike;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class CatalogController extends Controller
{
    use ApiResponse;

    /**
     * Try to resolve authenticated member from Bearer token on public routes.
     * This allows public endpoints to return personalized data (canReview, isFavorited, isLiked)
     * when the user sends a Bearer token, without requiring auth middleware.
     */
    private function resolveOptionalMember(Request $request)
    {
        // First try the standard way (works when auth middleware is present)
        $member = $request->user();
        if ($member) {
            return $member;
        }

        // Try to resolve from Bearer token manually (for public routes)
        $token = $request->bearerToken();
        if ($token) {
            $accessToken = PersonalAccessToken::findToken($token);
            if ($accessToken) {
                return $accessToken->tokenable;
            }
        }

        return null;
    }

    /**
     * Get all categories
     */
    public function categories()
    {
        $categories = Category::withCount('books')
            ->orderBy('name', 'asc')
            ->get();

        return $this->successResponse($categories);
    }

    /**
     * Get books by category
     */
    public function booksByCategory(Request $request, Category $category)
    {
        $query = $category->books()->with('category:id,name');

        // Search
        if ($request->has('search')) {
            $query->search($request->search);
        }

        // Filter by availability
        if ($request->has('available') && $request->boolean('available')) {
            $query->whereRaw('stock > (SELECT COUNT(*) FROM borrowings WHERE borrowings.book_id = books.id AND borrowings.status IN ("active", "pending", "overdue"))');
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'title');
        $sortOrder = $request->get('sort_order', 'asc');
        
        if ($sortBy === 'popularity') {
            $query->withCount(['borrowings' => function ($q) {
                $q->where('status', 'returned');
            }])->orderBy('borrowings_count', $sortOrder);
        } elseif ($sortBy === 'rating') {
            // Sort by average rating
            $query->withAvg(['reviews' => function ($q) {
                $q->where('is_reported', false);
            }], 'rating')->orderBy('reviews_avg_rating', $sortOrder);
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        // Pagination
        $perPage = $request->get('per_page', 20);
        $books = $query->paginate($perPage);

        // Add computed attributes
        $books->getCollection()->transform(function ($book) {
            return array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'average_rating' => $book->average_rating,
            ]);
        });

        return $this->paginatedResponse($books);
    }

    /**
     * Search books across all categories
     */
    public function search(Request $request)
    {
        $request->validate([
            'q' => 'required|string|min:2',
        ]);

        $query = Book::with('category:id,name')->search($request->q);

        // Filter by category
        if ($request->has('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        // Filter by availability
        if ($request->has('available') && $request->boolean('available')) {
            $query->whereRaw('stock > (SELECT COUNT(*) FROM borrowings WHERE borrowings.book_id = books.id AND borrowings.status IN ("active", "pending", "overdue"))');
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'relevance');
        $sortOrder = $request->get('sort_order', 'desc');
        
        if ($sortBy !== 'relevance') {
            $query->orderBy($sortBy, $sortOrder);
        }

        // Pagination
        $perPage = $request->get('per_page', 20);
        $books = $query->paginate($perPage);

        // Add computed attributes
        $books->getCollection()->transform(function ($book) {
            return array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'average_rating' => $book->average_rating,
            ]);
        });

        return $this->paginatedResponse($books);
    }

    /**
     * Get book detail
     */
    public function bookDetail(Book $book)
    {
        $book->load('category:id,name');

        // Get recent reviews with likes and replies count (sorted by most liked)
        $recentReviews = $book->reviews()
            ->with('member:id,name,photo')
            ->withCount(['likes', 'replies' => function ($q) {
                $q->visible();
            }])
            ->notReported()
            ->orderBy('likes_count', 'desc')
            ->orderBy('created_at', 'desc')
            ->take(5)
            ->get();

        // Check if current user can review and check favorite status
        $member = $this->resolveOptionalMember(request());
        $canReview = false;
        $memberReview = null;
        $isFavorited = false;
        $hasActiveBorrowing = false;

        if ($member) {
            // Check if has active borrowing
            $hasActiveBorrowing = $member->borrowings()
                ->where('book_id', $book->id)
                ->whereIn('status', ['active', 'pending', 'overdue'])
                ->exists();

            // Check if has borrowed and returned
            $hasBorrowed = $member->borrowings()
                ->where('book_id', $book->id)
                ->where('status', 'returned')
                ->exists();

            // Check if already reviewed
            $memberReview = $book->reviews()
                ->where('member_id', $member->id)
                ->withCount(['likes', 'replies' => function ($q) {
                    $q->visible();
                }])
                ->first();

            $canReview = $hasBorrowed && !$memberReview;

            // Check favorite status
            $isFavorited = BookFavorite::where('member_id', $member->id)
                ->where('book_id', $book->id)
                ->exists();

            // Mark which reviews the member has liked
            $likedReviewIds = ReviewLike::where('member_id', $member->id)
                ->whereIn('review_id', $recentReviews->pluck('id'))
                ->pluck('review_id')
                ->toArray();

            $recentReviews->transform(function ($review) use ($likedReviewIds) {
                $review->is_liked = in_array($review->id, $likedReviewIds);
                return $review;
            });
        }

        return $this->successResponse([
            'book' => array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'borrowed_count' => $book->borrowed_count,
                'average_rating' => $book->average_rating,
                'total_reviews' => $book->reviews()->notReported()->count(),
                'favorite_count' => $book->favorites()->count(),
            ]),
            'reviews' => [
                'recent' => $recentReviews,
                'rating_distribution' => [
                    5 => $book->reviews()->notReported()->where('rating', 5)->count(),
                    4 => $book->reviews()->notReported()->where('rating', 4)->count(),
                    3 => $book->reviews()->notReported()->where('rating', 3)->count(),
                    2 => $book->reviews()->notReported()->where('rating', 2)->count(),
                    1 => $book->reviews()->notReported()->where('rating', 1)->count(),
                ],
            ],
            'member_review' => $memberReview,
            'can_review' => $canReview,
            'has_active_borrowing' => $hasActiveBorrowing,
            'is_favorited' => $isFavorited,
        ]);
    }

    /**
     * Get all reviews for a book
     */
    public function bookReviews(Request $request, Book $book)
    {
        $query = $book->reviews()
            ->with('member:id,name,photo')
            ->withCount(['likes', 'replies' => function ($q) {
                $q->visible();
            }])
            ->notReported();

        // Filter by rating
        if ($request->has('rating')) {
            $query->where('rating', $request->rating);
        }

        // Sorting - default sort by likes_count desc (most liked at top)
        $sortBy = $request->get('sort_by', 'likes_count');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);
        // Secondary sort by created_at for reviews with same likes count
        if ($sortBy !== 'created_at') {
            $query->orderBy('created_at', 'desc');
        }

        // Pagination
        $perPage = $request->get('per_page', 10);
        $reviews = $query->paginate($perPage);

        // Check likes status for authenticated member
        $member = $this->resolveOptionalMember($request);
        if ($member) {
            $likedReviewIds = ReviewLike::where('member_id', $member->id)
                ->whereIn('review_id', $reviews->pluck('id'))
                ->pluck('review_id')
                ->toArray();

            $reviews->getCollection()->transform(function ($review) use ($likedReviewIds) {
                $review->is_liked = in_array($review->id, $likedReviewIds);
                return $review;
            });
        }

        return $this->paginatedResponse($reviews);
    }

    /**
     * Find book by QR code
     */
    public function findByQr(Request $request)
    {
        $request->validate([
            'qr_data' => 'required|string',
        ]);

        // Parse QR data
        $data = json_decode($request->qr_data, true);

        if ($data && isset($data['id'])) {
            $book = Book::find($data['id']);
        } elseif ($data && isset($data['isbn'])) {
            $book = Book::where('isbn', $data['isbn'])->first();
        } else {
            // Try as ISBN directly
            $book = Book::where('isbn', $request->qr_data)->first();
        }

        if (!$book) {
            return $this->notFoundResponse('Buku tidak ditemukan');
        }

        return $this->bookDetail($book);
    }

    /**
     * Get popular books
     */
    public function popular(Request $request)
    {
        $limit = $request->get('limit', 10);

        $books = Book::with('category:id,name')
            ->withCount(['borrowings' => function ($q) {
                $q->where('status', 'returned');
            }])
            ->orderBy('borrowings_count', 'desc')
            ->take($limit)
            ->get()
            ->map(function (Book $book) {
                return array_merge($book->toArray(), [
                    'available_stock' => $book->available_stock,
                    'average_rating' => $book->average_rating,
                ]);
            });

        return $this->successResponse($books);
    }

    /**
     * Get new arrivals
     */
    public function newArrivals(Request $request)
    {
        $limit = $request->get('limit', 10);

        $books = Book::with('category:id,name')
            ->orderBy('created_at', 'desc')
            ->take($limit)
            ->get()
            ->map(function (Book $book) {
                return array_merge($book->toArray(), [
                    'available_stock' => $book->available_stock,
                    'average_rating' => $book->average_rating,
                ]);
            });

        return $this->successResponse($books);
    }

    /**
     * Get recommended books based on member's borrowing history
     */
    public function recommendations(Request $request)
    {
        $member = $request->user();
        $limit = $request->get('limit', 10);

        if (!$member) {
            // Return popular books for non-authenticated users
            return $this->popular($request);
        }

        // Get categories the member has borrowed from
        $borrowedCategoryIds = $member->borrowings()
            ->with('book:id,category_id')
            ->get()
            ->pluck('book.category_id')
            ->unique()
            ->filter();

        // Get borrowed book IDs to exclude
        $borrowedBookIds = $member->borrowings()
            ->pluck('book_id');

        if ($borrowedCategoryIds->isEmpty()) {
            // No history, return popular books
            return $this->popular($request);
        }

        // Get books from same categories that member hasn't borrowed
        $books = Book::with('category:id,name')
            ->whereIn('category_id', $borrowedCategoryIds)
            ->whereNotIn('id', $borrowedBookIds)
            ->withCount(['borrowings' => function ($q) {
                $q->where('status', 'returned');
            }])
            ->orderBy('borrowings_count', 'desc')
            ->take($limit)
            ->get()
            ->map(function (Book $book) {
                return array_merge($book->toArray(), [
                    'available_stock' => $book->available_stock,
                    'average_rating' => $book->average_rating,
                ]);
            });

        // If not enough recommendations, fill with popular books
        if ($books->count() < $limit) {
            $additionalBooks = Book::with('category:id,name')
                ->whereNotIn('id', $borrowedBookIds)
                ->whereNotIn('id', $books->pluck('id'))
                ->withCount(['borrowings' => function ($q) {
                    $q->where('status', 'returned');
                }])
                ->orderBy('borrowings_count', 'desc')
                ->take($limit - $books->count())
                ->get()
                ->map(function (Book $book) {
                    return array_merge($book->toArray(), [
                        'available_stock' => $book->available_stock,
                        'average_rating' => $book->average_rating,
                    ]);
                });

            $books = $books->concat($additionalBooks);
        }

        return $this->successResponse($books);
    }

    /**
     * Provide lightweight book updates for near realtime mobile sync.
     */
    public function syncUpdates(Request $request)
    {
        $request->validate([
            'since' => 'nullable|date',
            'limit' => 'nullable|integer|min:1|max:200',
        ]);

        $limit = (int) $request->get('limit', 100);
        $since = $request->get('since');

        $query = Book::with('category:id,name')
            ->select(['id', 'title', 'cover', 'category_id', 'updated_at'])
            ->orderBy('updated_at', 'desc');

        if ($since) {
            $query->where('updated_at', '>', $since);
        }

        $books = $query->take($limit)->get()->map(function ($book) {
            return [
                'id' => $book->id,
                'title' => $book->title,
                'cover' => $book->cover,
                'category_id' => $book->category_id,
                'category' => $book->category,
                'updated_at' => optional($book->updated_at)->toISOString(),
            ];
        });

        return $this->successResponse([
            'server_time' => now()->toISOString(),
            'since' => $since,
            'count' => $books->count(),
            'books' => $books,
        ]);
    }
}
