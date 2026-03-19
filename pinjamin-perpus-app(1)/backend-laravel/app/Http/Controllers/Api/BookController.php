<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Category;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class BookController extends Controller
{
    use ApiResponse;

    /**
     * Get all books with filters
     */
    public function index(Request $request)
    {
        $query = Book::with('category');

        // Search
        if ($request->has('search')) {
            $query->search($request->search);
        }

        // Filter by category
        if ($request->has('category_id')) {
            $query->where('category_id', $request->category_id);
        }

        // Filter by availability
        if ($request->has('available') && $request->available) {
            $query->whereRaw('stock > (SELECT COUNT(*) FROM borrowings WHERE borrowings.book_id = books.id AND borrowings.status IN ("active", "pending", "overdue"))');
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        
        if ($sortBy === 'popularity') {
            $query->withCount(['borrowings' => function ($q) {
                $q->where('status', 'returned');
            }])->orderBy('borrowings_count', $sortOrder);
        } else {
            $query->orderBy($sortBy, $sortOrder);
        }

        // Pagination
        $perPage = $request->get('per_page', 15);
        $books = $query->paginate($perPage);

        // Add computed attributes
        $books->getCollection()->transform(function ($book) {
            return array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'borrowed_count' => $book->borrowed_count,
                'average_rating' => $book->average_rating,
            ]);
        });

        return $this->paginatedResponse($books);
    }

    /**
     * Store a new book
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'author' => 'required|string|max:255',
            'publisher' => 'required|string|max:255',
            'isbn' => 'required|string|max:20|unique:books,isbn',
            'category_id' => 'required|exists:categories,id',
            'publish_year' => 'required|integer|min:1900|max:' . date('Y'),
            'stock' => 'required|integer|min:0',
            'description' => 'nullable|string',
            'cover' => 'nullable|string',
            'pages' => 'nullable|integer|min:1',
            'language' => 'nullable|string|max:50',
        ]);

        $book = Book::create($request->all());
        $book->load('category');

        return $this->createdResponse($book, 'Buku berhasil ditambahkan');
    }

    /**
     * Show a specific book
     */
    public function show(Book $book)
    {
        $book->load(['category', 'reviews' => function ($query) {
            $query->with('member:id,name,photo')
                  ->notReported()
                  ->latest()
                  ->take(5);
        }]);

        return $this->successResponse(array_merge($book->toArray(), [
            'available_stock' => $book->available_stock,
            'borrowed_count' => $book->borrowed_count,
            'average_rating' => $book->average_rating,
            'total_reviews' => $book->reviews()->notReported()->count(),
        ]));
    }

    /**
     * Update a book
     */
    public function update(Request $request, Book $book)
    {
        $request->validate([
            'title' => 'sometimes|string|max:255',
            'author' => 'sometimes|string|max:255',
            'publisher' => 'sometimes|string|max:255',
            'isbn' => 'sometimes|string|max:20|unique:books,isbn,' . $book->id,
            'category_id' => 'sometimes|exists:categories,id',
            'publish_year' => 'sometimes|integer|min:1900|max:' . date('Y'),
            'stock' => 'sometimes|integer|min:0',
            'description' => 'sometimes|nullable|string',
            'cover' => 'sometimes|nullable|string',
            'pages' => 'sometimes|nullable|integer|min:1',
            'language' => 'sometimes|nullable|string|max:50',
        ]);

        $book->update($request->all());
        $book->load('category');

        return $this->successResponse($book, 'Buku berhasil diperbarui');
    }

    /**
     * Delete a book
     */
    public function destroy(Book $book)
    {
        // Check if book has active borrowings
        $activeBorrowings = $book->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->count();

        if ($activeBorrowings > 0) {
            return $this->errorResponse('Tidak dapat menghapus buku yang sedang dipinjam', 422);
        }

        $book->delete();

        return $this->successResponse(null, 'Buku berhasil dihapus');
    }

    /**
     * Generate QR Code for a book
     */
    public function qrCode(Book $book)
    {
        $qrData = json_encode([
            'type' => 'book',
            'id' => $book->id,
            'isbn' => $book->isbn,
            'title' => $book->title,
        ]);

        // Return QR code data URL (base64)
        // Note: You need to install simplesoftwareio/simple-qrcode package
        try {
            $qrCode = base64_encode(QrCode::format('png')->size(300)->generate($qrData));
            
            return $this->successResponse([
                'qr_code' => 'data:image/png;base64,' . $qrCode,
                'book' => [
                    'id' => $book->id,
                    'title' => $book->title,
                    'isbn' => $book->isbn,
                ],
            ]);
        } catch (\Exception $e) {
            // Fallback: return data for external QR generation
            return $this->successResponse([
                'qr_data' => $qrData,
                'book' => [
                    'id' => $book->id,
                    'title' => $book->title,
                    'isbn' => $book->isbn,
                ],
            ]);
        }
    }

    /**
     * Get book reviews
     */
    public function reviews(Request $request, Book $book)
    {
        $query = $book->reviews()
            ->with('member:id,name,photo')
            ->withCount(['likes', 'replies' => function ($q) {
                $q->visible();
            }])
            ->notReported();

        // Sorting - default sort by likes_count desc (most liked at top)
        $sortBy = $request->get('sort_by', 'likes_count');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);
        if ($sortBy !== 'created_at') {
            $query->orderBy('created_at', 'desc');
        }

        // Pagination
        $perPage = $request->get('per_page', 10);
        $reviews = $query->paginate($perPage);

        return $this->paginatedResponse($reviews);
    }

    /**
     * Get popular books
     */
    public function popular(Request $request)
    {
        $limit = $request->get('limit', 10);

        $books = Book::with('category')
            ->withCount(['borrowings' => function ($q) {
                $q->where('status', 'returned');
            }])
            ->orderBy('borrowings_count', 'desc')
            ->take($limit)
            ->get();

        $books->transform(function ($book) {
            return array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'borrowed_count' => $book->borrowed_count,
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

        $books = Book::with('category')
            ->orderBy('created_at', 'desc')
            ->take($limit)
            ->get();

        $books->transform(function ($book) {
            return array_merge($book->toArray(), [
                'available_stock' => $book->available_stock,
                'average_rating' => $book->average_rating,
            ]);
        });

        return $this->successResponse($books);
    }

    /**
     * Search books by QR/ISBN
     */
    public function findByQr(Request $request)
    {
        $request->validate([
            'qr_data' => 'required|string',
        ]);

        $data = json_decode($request->qr_data, true);

        if (!$data || !isset($data['id'])) {
            // Try finding by ISBN directly
            $book = Book::where('isbn', $request->qr_data)->first();
        } else {
            $book = Book::find($data['id']);
        }

        if (!$book) {
            return $this->notFoundResponse('Buku tidak ditemukan');
        }

        $book->load('category');

        return $this->successResponse(array_merge($book->toArray(), [
            'available_stock' => $book->available_stock,
            'borrowed_count' => $book->borrowed_count,
        ]));
    }
}
