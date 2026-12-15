<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookFavorite;
use App\Models\Category;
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
            ->orderBy('sort_order', 'asc')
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
            // Sort by average rating (kolom agregat rating_avg)
            $query->orderBy('rating_avg', $sortOrder);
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

        $this->applyCatalogFilters($query, $request);
        $this->applyCatalogSort($query, $request);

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

        // Jelajah: hasil pembaca (profil publik yang cocok dengan query).
        $readers = \App\Models\UserProfile::query()
            ->where('profile_visibility', 'public')
            ->where(function ($q) use ($request) {
                $term = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $request->q).'%';
                $q->where('username', 'like', $term)
                    ->orWhere('display_name', 'like', $term);
            })
            ->whereHas('user', fn ($u) => $u->where('status', 'active'))
            ->limit(5)
            ->get(['user_id', 'username', 'display_name', 'avatar_path'])
            ->map(fn ($profile) => [
                'user_id' => $profile->user_id,
                'username' => $profile->username,
                'display_name' => $profile->display_name,
                'avatar_url' => $profile->avatar_path
                    ? \Illuminate\Support\Facades\Storage::disk('public')->url($profile->avatar_path)
                    : null,
            ])
            ->values()
            ->all();

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $books->items(),
            'readers' => $readers,
            'pagination' => [
                'current_page' => $books->currentPage(),
                'last_page' => $books->lastPage(),
                'per_page' => $books->perPage(),
                'total' => $books->total(),
                'from' => $books->firstItem(),
                'to' => $books->lastItem(),
            ],
        ]);
    }

    /**
     * Get book detail
     */
    public function bookDetail(Book $book)
    {
        $book->load('category:id,name');

        $member = $this->resolveOptionalMember(request());
        $isFavorited = false;
        $hasActiveBorrowing = false;

        if ($member) {
            $memberModel = $member->member;

            // Check if has active borrowing
            $hasActiveBorrowing = $memberModel?->borrowings()
                ->where('book_id', $book->id)
                ->whereIn('status', ['active', 'pending', 'overdue'])
                ->exists();

            // Check favorite status
            $isFavorited = BookFavorite::where('member_id', $memberModel?->id)
                ->where('book_id', $book->id)
                ->exists();
        }

        $availability = CopyController::availability($book);

        // Rating & ulasan kini dilayani endpoint Social Reading terpisah:
        // GET /catalog/books/{book}/ratings dan GET /catalog/books/{book}/comments.
        return $this->successResponse([
            'book' => array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'copies_total' => $availability['total'],
                'copies_available' => $availability['available'],
                'copies_maintenance' => $availability['maintenance'],
                // Blueprint Fase 8: payload aditif untuk badge tunggal.
                'copies_on_loan' => $availability['on_loan'],
                'borrowed_count' => $book->borrowed_count,
                'average_rating' => $book->average_rating,
                'total_reviews' => $book->review_count,
                'favorite_count' => $book->favorites()->count(),
            ]),
            'copies_availability' => $availability,
            'has_active_borrowing' => $hasActiveBorrowing,
            'is_favorited' => $isFavorited,
        ]);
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

        if (! $book) {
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
            // Jumlah peminjaman bulan berjalan, dipakai label "N× dipinjam bulan ini".
            ->withCount(['borrowings as borrowings_this_month' => function ($q) {
                $q->where('created_at', '>=', now()->startOfMonth());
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
     * Filter katalog bersama untuk pencarian dan daftar semua buku.
     * Semua parameter berasal dari kolom nyata tabel `books`.
     */
    private function applyCatalogFilters($query, Request $request): void
    {
        if ($request->filled('category_id')) {
            $query->where('category_id', (int) $request->get('category_id'));
        }

        if ($request->has('available') && $request->boolean('available')) {
            $query->whereRaw('stock > (SELECT COUNT(*) FROM borrowings WHERE borrowings.book_id = books.id AND borrowings.status IN ("active", "pending", "overdue"))');
        }

        if ($request->filled('language')) {
            $query->where('language', $request->get('language'));
        }

        if ($request->filled('year_from')) {
            $query->where('publish_year', '>=', (int) $request->get('year_from'));
        }

        if ($request->filled('year_to')) {
            $query->where('publish_year', '<=', (int) $request->get('year_to'));
        }

        if ($request->filled('pages_min')) {
            $query->where('pages', '>=', (int) $request->get('pages_min'));
        }

        if ($request->filled('pages_max')) {
            $query->where('pages', '<=', (int) $request->get('pages_max'));
        }

        if ($request->filled('author')) {
            $query->where('author', 'like', '%'.$request->get('author').'%');
        }

        if ($request->filled('publisher')) {
            $query->where('publisher', 'like', '%'.$request->get('publisher').'%');
        }
    }

    /**
     * Urutan katalog. "relevance" dibiarkan ke pencarian teks (tanpa orderBy).
     * "popular" memakai hitungan relasi, bukan kolom.
     */
    private function applyCatalogSort($query, Request $request): void
    {
        $sortBy = (string) $request->get('sort_by', 'relevance');
        $sortOrder = $request->get('sort_order', 'desc') === 'asc' ? 'asc' : 'desc';

        switch ($sortBy) {
            case 'relevance':
                break;
            case 'popular':
                $query->withCount('borrowings')->orderBy('borrowings_count', 'desc');
                break;
            case 'rating':
                $query->orderBy('rating_avg', 'desc')->orderBy('rating_count', 'desc');
                break;
            case 'created_at':
            case 'publish_year':
            case 'title':
            case 'author':
                $query->orderBy($sortBy, $sortOrder);
                break;
            default:
                $query->orderBy('title', 'asc');
        }

        $query->orderBy('id', 'desc');
    }

    /**
     * Daftar seluruh buku dengan paginasi — dipakai galeri "Jelajahi Buku Lainnya"
     * pada Beranda dan mode hasil Katalog tanpa kata kunci.
     */
    public function allBooks(Request $request)
    {
        $perPage = (int) $request->get('per_page', 12);

        $query = Book::with('category:id,name');

        $this->applyCatalogFilters($query, $request);
        $this->applyCatalogSort($query, $request);

        $books = $query->paginate($perPage);

        $books->getCollection()->transform(function (Book $book) {
            return array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'average_rating' => $book->average_rating,
            ]);
        });

        return $this->paginatedResponse($books);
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
        $user = $request->user();
        $member = $user instanceof \App\Models\User ? $user->member : $user;
        $limit = $request->get('limit', 10);

        if (! $member) {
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
