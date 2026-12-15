<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Http\Requests\Social\UpsertCollectionRequest;
use App\Models\Book;
use App\Models\UserBookEntry;
use App\Services\Social\ReadingCollectionService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReadingCollectionController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ReadingCollectionService $collection) {}

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['sometimes', 'string', Rule::in(UserBookEntry::STATUSES)],
            'favorite' => ['sometimes'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = $this->collection->paginate(
            $request->user(),
            $request->only(['status', 'favorite', 'per_page']),
        );

        $rows = collect($paginator->items())
            ->map(fn (UserBookEntry $entry) => $this->collection->presentEntry($entry))
            ->values()
            ->all();

        return $this->paginatedResponse($paginator, 'OK')->setData([
            'success' => true,
            'message' => 'OK',
            'data' => $rows,
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'from' => $paginator->firstItem(),
                'to' => $paginator->lastItem(),
            ],
            'meta' => [
                'status' => $request->input('status'),
                'favorite' => $request->boolean('favorite'),
            ],
        ]);
    }

    public function stats(Request $request)
    {
        return $this->successResponse($this->collection->stats($request->user()), 'OK');
    }

    public function upsert(UpsertCollectionRequest $request, Book $book)
    {
        $result = $this->collection->upsert($request->user(), $book, $request->validated());

        return $this->successResponse($result, 'Koleksi diperbarui.');
    }

    public function destroy(Request $request, Book $book)
    {
        $this->collection->remove($request->user(), $book);

        return $this->noContentResponse();
    }
}
