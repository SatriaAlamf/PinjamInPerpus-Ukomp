<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookReview;
use App\Models\Borrowing;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class ReviewController extends Controller
{
    use ApiResponse;

    /**
     * Get all reviews with filters
     */
    public function index(Request $request)
    {
        $query = BookReview::with([
            'book:id,title,author,cover',
            'member:id,name,photo',
        ]);

        // Filter by book
        if ($request->has('book_id')) {
            $query->where('book_id', $request->book_id);
        }

        // Filter by member
        if ($request->has('member_id')) {
            $query->where('member_id', $request->member_id);
        }

        // Filter by rating
        if ($request->has('rating')) {
            $query->where('rating', $request->rating);
        }

        // Filter reported only
        if ($request->has('reported') && $request->reported) {
            $query->reported();
        } else {
            // By default, exclude reported reviews
            $query->notReported();
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $reviews = $query->paginate($perPage);

        return $this->paginatedResponse($reviews);
    }

    /**
     * Store a new review (by member)
     */
    public function store(Request $request)
    {
        $request->validate([
            'book_id' => 'required|exists:books,id',
            'rating' => 'required|integer|min:1|max:5',
            'comment' => 'required|string|max:1000',
        ]);

        $member = $request->user();
        $bookId = $request->book_id;

        // Check if member has borrowed this book
        $hasBorrowed = Borrowing::where('member_id', $member->id)
            ->where('book_id', $bookId)
            ->where('status', 'returned')
            ->exists();

        if (!$hasBorrowed) {
            return $this->errorResponse('Anda hanya dapat memberikan ulasan untuk buku yang pernah Anda pinjam', 422);
        }

        // Check if member already reviewed this book
        $existingReview = BookReview::where('member_id', $member->id)
            ->where('book_id', $bookId)
            ->first();

        if ($existingReview) {
            return $this->errorResponse('Anda sudah memberikan ulasan untuk buku ini', 422);
        }

        // Create review
        $review = BookReview::create([
            'book_id' => $bookId,
            'member_id' => $member->id,
            'rating' => $request->rating,
            'comment' => $request->comment,
        ]);

        $review->load(['book:id,title', 'member:id,name,photo']);

        return $this->createdResponse($review, 'Ulasan berhasil ditambahkan');
    }

    /**
     * Show a specific review
     */
    public function show(BookReview $review)
    {
        $review->load(['book:id,title,author,cover', 'member:id,name,photo']);

        return $this->successResponse($review);
    }

    /**
     * Update a review (by member - owner only)
     */
    public function update(Request $request, BookReview $review)
    {
        // Check ownership if request from member
        if ($request->user() instanceof \App\Models\Member) {
            if ($review->member_id !== $request->user()->id) {
                return $this->errorResponse('Anda tidak memiliki akses untuk mengubah ulasan ini', 403);
            }
        }

        $request->validate([
            'rating' => 'sometimes|integer|min:1|max:5',
            'comment' => 'sometimes|string|max:1000',
        ]);

        $review->update($request->only(['rating', 'comment']));

        return $this->successResponse($review, 'Ulasan berhasil diperbarui');
    }

    /**
     * Delete a review
     */
    public function destroy(Request $request, BookReview $review)
    {
        // Check ownership if request from member
        if ($request->user() instanceof \App\Models\Member) {
            if ($review->member_id !== $request->user()->id) {
                return $this->errorResponse('Anda tidak memiliki akses untuk menghapus ulasan ini', 403);
            }
        }

        $review->delete();

        return $this->successResponse(null, 'Ulasan berhasil dihapus');
    }

    /**
     * Report a review
     */
    public function report(Request $request, BookReview $review)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $review->update([
            'is_reported' => true,
            'report_reason' => $request->reason,
        ]);

        return $this->successResponse($review, 'Ulasan berhasil dilaporkan');
    }

    /**
     * Unreport a review (by staff)
     */
    public function unreport(BookReview $review)
    {
        $review->update([
            'is_reported' => false,
            'report_reason' => null,
        ]);

        return $this->successResponse($review, 'Laporan ulasan berhasil dibatalkan');
    }

    /**
     * Get reported reviews (for staff)
     */
    public function reported(Request $request)
    {
        $query = BookReview::with([
            'book:id,title,author',
            'member:id,name,photo',
        ])
        ->reported()
        ->orderBy('updated_at', 'desc');

        $perPage = $request->get('per_page', 15);
        $reviews = $query->paginate($perPage);

        return $this->paginatedResponse($reviews);
    }

    /**
     * Get reviews by book
     */
    public function byBook(Request $request, Book $book)
    {
        $query = $book->reviews()
            ->with('member:id,name,photo')
            ->notReported();

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 10);
        $reviews = $query->paginate($perPage);

        // Get statistics
        $stats = [
            'total_reviews' => $book->reviews()->notReported()->count(),
            'average_rating' => round($book->reviews()->notReported()->avg('rating'), 1),
            'rating_distribution' => [
                5 => $book->reviews()->notReported()->where('rating', 5)->count(),
                4 => $book->reviews()->notReported()->where('rating', 4)->count(),
                3 => $book->reviews()->notReported()->where('rating', 3)->count(),
                2 => $book->reviews()->notReported()->where('rating', 2)->count(),
                1 => $book->reviews()->notReported()->where('rating', 1)->count(),
            ],
        ];

        return $this->successResponse([
            'statistics' => $stats,
            'reviews' => $reviews,
        ]);
    }

    /**
     * Get member's review for a book
     */
    public function memberReview(Request $request, Book $book)
    {
        $member = $request->user();

        $review = BookReview::where('member_id', $member->id)
            ->where('book_id', $book->id)
            ->first();

        if (!$review) {
            // Check if can review
            $canReview = Borrowing::where('member_id', $member->id)
                ->where('book_id', $book->id)
                ->where('status', 'returned')
                ->exists();

            return $this->successResponse([
                'review' => null,
                'can_review' => $canReview,
            ]);
        }

        return $this->successResponse([
            'review' => $review,
            'can_review' => false,
        ]);
    }
}
