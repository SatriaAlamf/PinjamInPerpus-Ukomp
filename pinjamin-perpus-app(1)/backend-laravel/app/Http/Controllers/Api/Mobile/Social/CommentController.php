<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Concerns\ResolvesSocialViewer;
use App\Http\Controllers\Controller;
use App\Http\Requests\Social\StoreCommentRequest;
use App\Http\Requests\Social\UpdateCommentRequest;
use App\Models\Book;
use App\Models\BookComment;
use App\Services\Social\CommentService;
use App\Traits\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class CommentController extends Controller
{
    use ApiResponse;
    use ResolvesSocialViewer;

    public function __construct(private readonly CommentService $comments) {}

    public function index(Request $request, Book $book)
    {
        $viewer = $this->optionalUser($request);

        $paginator = $this->comments->paginateThreads(
            $book,
            $viewer,
            $request->only(['sort', 'per_page']),
        );

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $this->comments->presentMany(collect($paginator->items()), $viewer, true, $book->id),
            'pagination' => $this->paginationArray($paginator),
            'meta' => [
                'total_comments' => $paginator->total(),
                'sort' => ($request->input('sort') === 'top') ? 'top' : 'recent',
            ],
        ]);
    }

    public function store(StoreCommentRequest $request, Book $book)
    {
        $comment = $this->comments->store($request->user(), $book, $request->validated());

        return $this->createdResponse(
            $this->comments->presentOne(
                $comment,
                $request->user(),
                [],
                $this->ownBadge($request->user(), $book->id),
                false
            ),
            'Komentar ditambahkan.',
        );
    }

    /**
     * Badge rating penulis terhadap buku tertentu (konsep §7.3).
     *
     * @return array<int,float>
     */
    private function ownBadge(\App\Models\User $user, int $bookId): array
    {
        return \App\Models\BookRating::query()
            ->where('user_id', $user->id)
            ->where('book_id', $bookId)
            ->pluck('rating', 'user_id')
            ->all();
    }

    public function replies(Request $request, BookComment $comment)
    {
        $viewer = $this->optionalUser($request);

        if ($comment->parent_id !== null) {
            abort(404, 'Komentar tidak ditemukan.');
        }

        $paginator = $this->comments->paginateReplies(
            $comment,
            $viewer,
            (int) $request->input('per_page', 20),
        );

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $this->comments->presentMany(collect($paginator->items()), $viewer, false, $comment->book_id),
            'pagination' => $this->paginationArray($paginator),
        ]);
    }

    public function storeReply(StoreCommentRequest $request, BookComment $comment)
    {
        $parent = $this->comments->findVisible($comment->id);

        $reply = $this->comments->storeReply(
            $request->user(),
            $parent->book,
            $parent,
            $request->validated(),
        );

        return $this->createdResponse(
            $this->comments->presentOne(
                $reply,
                $request->user(),
                [],
                $this->ownBadge($request->user(), $parent->book_id),
                false
            ),
            'Balasan ditambahkan.',
        );
    }

    public function update(UpdateCommentRequest $request, BookComment $comment)
    {
        $updated = $this->comments->update($request->user(), $comment, $request->validated());

        return $this->successResponse(
            $this->comments->presentOne(
                $updated,
                $request->user(),
                [],
                $this->ownBadge($request->user(), $updated->book_id),
                false
            ),
            'Komentar diperbarui.',
        );
    }

    public function destroy(Request $request, BookComment $comment)
    {
        $result = $this->comments->delete($request->user(), $comment);

        if ($result['tombstone']) {
            return $this->successResponse(['tombstone' => true], 'Komentar dihapus.');
        }

        return $this->noContentResponse();
    }

    public function like(Request $request, BookComment $comment)
    {
        $this->comments->findVisible($comment->id);

        return $this->successResponse(
            $this->comments->like($request->user(), $comment),
            'Komentar disukai.',
        );
    }

    public function unlike(Request $request, BookComment $comment)
    {
        $this->comments->findVisible($comment->id);

        return $this->successResponse(
            $this->comments->unlike($request->user(), $comment),
            'Suka dibatalkan.',
        );
    }

    /**
     * @return array<string,mixed>
     */
    private function paginationArray(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }
}
