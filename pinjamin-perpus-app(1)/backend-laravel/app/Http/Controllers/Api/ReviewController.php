<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookReview;
use App\Models\Borrowing;
use App\Models\ReviewLike;
use App\Models\ReviewReply;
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
        ])
        ->withCount(['likes', 'replies' => function ($q) {
            $q->visible();
        }]);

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
        $review->loadCount(['likes', 'replies' => function ($q) {
            $q->visible();
        }]);

        return $this->createdResponse($review, 'Ulasan berhasil ditambahkan');
    }

    /**
     * Show a specific review
     */
    public function show(BookReview $review)
    {
        $review->load([
            'book:id,title,author,cover',
            'member:id,name,photo',
            'replies' => function ($q) {
                $q->visible()->with('member:id,name,photo')->latest();
            },
        ]);
        $review->loadCount(['likes', 'replies' => function ($q) {
            $q->visible();
        }]);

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
            'reported_at' => now(),
        ]);

        return $this->successResponse($review, 'Ulasan berhasil dilaporkan');
    }

    /**
     * Get member's own review for a specific book
     */
    public function memberReview(Request $request, Book $book)
    {
        $member = $request->user();

        $review = BookReview::where('member_id', $member->id)
            ->where('book_id', $book->id)
            ->with(['book:id,title', 'member:id,name,photo'])
            ->withCount(['likes', 'replies' => function ($q) {
                $q->visible();
            }])
            ->first();

        $hasBorrowed = $member->borrowings()
            ->where('book_id', $book->id)
            ->where('status', 'returned')
            ->exists();

        return $this->successResponse([
            'review' => $review,
            'can_review' => $hasBorrowed && !$review,
        ]);
    }

    /**
     * Unreport a review (by staff)
     */
    public function unreport(BookReview $review)
    {
        $review->update([
            'is_reported' => false,
            'report_reason' => null,
            'reported_at' => null,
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
        ->withCount(['likes', 'replies' => function ($q) {
            $q->visible();
        }])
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
            ->withCount(['likes', 'replies' => function ($q) {
                $q->visible();
            }])
            ->notReported();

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

        // Check if authenticated member liked each review
        $member = $request->user();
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

    // ==================== LIKES ====================

    /**
     * Toggle like on a review
     */
    public function toggleLike(Request $request, BookReview $review)
    {
        $member = $request->user();

        $existing = ReviewLike::where('review_id', $review->id)
            ->where('member_id', $member->id)
            ->first();

        if ($existing) {
            $existing->delete();
            $isLiked = false;
        } else {
            ReviewLike::create([
                'review_id' => $review->id,
                'member_id' => $member->id,
            ]);
            $isLiked = true;
        }

        return $this->successResponse([
            'is_liked' => $isLiked,
            'likes_count' => $review->likes()->count(),
        ], $isLiked ? 'Ulasan disukai' : 'Like dibatalkan');
    }

    // ==================== REPLIES ====================

    /**
     * Get replies for a review
     */
    public function getReplies(Request $request, BookReview $review)
    {
        $replies = $review->replies()
            ->visible()
            ->with('member:id,name,photo')
            ->orderBy('created_at', 'asc')
            ->get();

        return $this->successResponse($replies);
    }

    /**
     * Submit reply to a review
     */
    public function storeReply(Request $request, BookReview $review)
    {
        $request->validate([
            'content' => 'required|string|max:500',
        ]);

        $member = $request->user();

        $reply = ReviewReply::create([
            'review_id' => $review->id,
            'member_id' => $member->id,
            'content' => $request->content,
        ]);

        $reply->load('member:id,name,photo');

        return $this->createdResponse($reply, 'Balasan berhasil dikirim');
    }

    /**
     * Delete own reply (member)
     */
    public function deleteReply(Request $request, ReviewReply $reply)
    {
        $member = $request->user();

        // Staff can delete any reply, members can only delete own
        if ($member instanceof \App\Models\Member) {
            if ($reply->member_id !== $member->id) {
                return $this->errorResponse('Anda tidak memiliki akses untuk menghapus balasan ini', 403);
            }
        }

        $reply->delete();

        return $this->successResponse(null, 'Balasan berhasil dihapus');
    }

    // ==================== STAFF: REPLY MODERATION ====================

    /**
     * Get all replies (staff moderation) - paginated
     */
    public function allReplies(Request $request)
    {
        $query = ReviewReply::with([
            'member:id,name,photo',
            'review' => function ($q) {
                $q->with(['book:id,title', 'member:id,name']);
            },
        ]);

        // Filter by visibility
        if ($request->has('hidden')) {
            $query->where('is_hidden', $request->boolean('hidden'));
        }

        // Search
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('content', 'like', "%{$search}%")
                    ->orWhereHas('member', function ($q2) use ($search) {
                        $q2->where('name', 'like', "%{$search}%");
                    });
            });
        }

        $query->orderBy('created_at', 'desc');

        $perPage = $request->get('per_page', 15);
        $replies = $query->paginate($perPage);

        return $this->paginatedResponse($replies);
    }

    /**
     * Hide a reply (staff moderation)
     */
    public function hideReply(Request $request, ReviewReply $reply)
    {
        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        $reply->update([
            'is_hidden' => true,
            'hidden_reason' => $request->reason,
        ]);

        $reply->load(['member:id,name,photo', 'review:id,book_id,member_id']);

        return $this->successResponse($reply, 'Balasan berhasil disembunyikan');
    }

    /**
     * Unhide a reply (staff moderation)
     */
    public function unhideReply(ReviewReply $reply)
    {
        $reply->update([
            'is_hidden' => false,
            'hidden_reason' => null,
        ]);

        $reply->load(['member:id,name,photo', 'review:id,book_id,member_id']);

        return $this->successResponse($reply, 'Balasan berhasil ditampilkan kembali');
    }

    /**
     * Delete a reply (staff moderation)
     */
    public function destroyReply(ReviewReply $reply)
    {
        $reply->delete();

        return $this->successResponse(null, 'Balasan berhasil dihapus');
    }

    // ==================== STATISTICS ====================

    /**
     * Get review statistics (for staff dashboard)
     */
    public function statistics()
    {
        $totalReviews = BookReview::count();
        $reportedReviews = BookReview::reported()->count();
        $averageRating = round(BookReview::avg('rating') ?? 0, 1);

        $ratingDistribution = [];
        for ($i = 5; $i >= 1; $i--) {
            $ratingDistribution[] = [
                'rating' => $i,
                'count' => BookReview::where('rating', $i)->count(),
            ];
        }

        return $this->successResponse([
            'total_reviews' => $totalReviews,
            'reported_reviews' => $reportedReviews,
            'average_rating' => $averageRating,
            'rating_distribution' => $ratingDistribution,
        ]);
    }
}
