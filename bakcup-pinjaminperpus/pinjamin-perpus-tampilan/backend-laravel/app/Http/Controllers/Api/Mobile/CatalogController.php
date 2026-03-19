<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    use ApiResponse;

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

        // Get recent reviews
        $recentReviews = $book->reviews()
            ->with('member:id,name,photo')
            ->notReported()
            ->latest()
            ->take(5)
            ->get();

        // Check if current user can review
        $member = request()->user();
        $canReview = false;
        $memberReview = null;

        if ($member) {
            // Check if has borrowed and returned
            $hasBorrowed = $member->borrowings()
                ->where('book_id', $book->id)
                ->where('status', 'returned')
                ->exists();

            // Check if already reviewed
            $memberReview = $book->reviews()
                ->where('member_id', $member->id)
                ->first();

            $canReview = $hasBorrowed && !$memberReview;
        }

        return $this->successResponse([
            'book' => array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'borrowed_count' => $book->borrowed_count,
                'average_rating' => $book->average_rating,
                'total_reviews' => $book->reviews()->notReported()->count(),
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
        ]);
    }

    /**
     * Get all reviews for a book
     */
    public function bookReviews(Request $request, Book $book)
    {
        $query = $book->reviews()
            ->with('member:id,name,photo')
            ->notReported();

        // Filter by rating
        if ($request->has('rating')) {
            $query->where('rating', $request->rating);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 10);
        $reviews = $query->paginate($perPage);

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
            ->map(function ($book) {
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
            ->map(function ($book) {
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
            ->map(function ($book) {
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
                ->map(function ($book) {
                    return array_merge($book->toArray(), [
                        'available_stock' => $book->available_stock,
                        'average_rating' => $book->average_rating,
                    ]);
                });

            $books = $books->concat($additionalBooks);
        }

        return $this->successResponse($books);
    }
}
