<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Http\Requests\Social\AddListBooksRequest;
use App\Http\Requests\Social\ReorderListRequest;
use App\Http\Requests\Social\StoreReadingListRequest;
use App\Http\Requests\Social\UpdateReadingListRequest;
use App\Http\Requests\Social\UploadListCoverRequest;
use App\Models\Book;
use App\Models\ReadingList;
use App\Models\User;
use App\Services\Social\ReadingListService;
use App\Traits\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class ReadingListController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ReadingListService $lists) {}

    public function index(Request $request)
    {
        $paginator = ReadingList::query()
            ->with(['owner.socialProfile', 'items.book'])
            ->where('user_id', $request->user()->id)
            ->orderByDesc('updated_at')
            ->paginate($this->perPage($request));

        return $this->paginatedPayload($paginator, $request->user());
    }

    public function store(StoreReadingListRequest $request)
    {
        $list = $this->lists->create($request->user(), $request->validated());

        return $this->createdResponse(
            $this->lists->presentDetail($request->user(), $list),
            'Daftar dibuat.',
        );
    }

    public function show(Request $request, string $list)
    {
        $viewer = $this->optionalUser($request);
        $model = $this->lists->find($list);

        $this->lists->assertViewable($viewer, $model);

        $itemsPage = max(1, (int) $request->input('items_page', 1));

        return $this->successResponse(
            $this->lists->presentDetail($viewer, $model, $itemsPage),
            'OK',
        );
    }

    public function update(UpdateReadingListRequest $request, string $list)
    {
        $model = $this->lists->find($list);
        $updated = $this->lists->update($request->user(), $model, $request->validated());

        return $this->successResponse(
            $this->lists->presentDetail($request->user(), $updated),
            'Daftar diperbarui.',
        );
    }

    public function destroy(Request $request, string $list)
    {
        $model = $this->lists->find($list);
        $this->lists->delete($request->user(), $model);

        return $this->noContentResponse();
    }

    public function cover(UploadListCoverRequest $request, string $list)
    {
        $model = $this->lists->find($list);
        $url = $this->lists->storeCover($request->user(), $model, $request->file('cover'));

        return $this->successResponse([
            'cover_url' => $url,
            'cover_mode' => 'custom',
        ], 'Sampul diperbarui.');
    }

    public function addBooks(AddListBooksRequest $request, string $list)
    {
        $model = $this->lists->find($list);

        $result = $this->lists->addBooks(
            $request->user(),
            $model,
            $request->validated('book_ids'),
            $request->boolean('strict'),
        );

        return $this->successResponse(
            array_merge($result, [
                'items' => $this->lists->presentDetail($request->user(), $model->refresh())['items'],
            ]),
            'Buku ditambahkan.',
        );
    }

    public function removeBook(Request $request, string $list, Book $book)
    {
        $model = $this->lists->find($list);
        $count = $this->lists->removeBook($request->user(), $model, $book);

        return $this->successResponse(['items_count' => $count], 'Buku dihapus dari daftar.');
    }

    public function reorder(ReorderListRequest $request, string $list)
    {
        $model = $this->lists->find($list);
        $this->lists->reorder($request->user(), $model, $request->validated('items'));

        return $this->successResponse(
            $this->lists->presentDetail($request->user(), $model->refresh()),
            'Urutan disimpan.',
        );
    }

    public function discover(Request $request)
    {
        $paginator = $this->lists->paginateDiscover($request->user(), $request->only(['per_page']));

        return $this->paginatedPayload($paginator, $request->user());
    }

    private function paginatedPayload(
        LengthAwarePaginator $paginator,
        ?User $viewer,
        bool $revokedHint = false
    ) {
        $rows = $this->lists->presentCollection($paginator, $viewer, [
            'revoked_hint' => $revokedHint,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => $rows,
            'pagination' => $this->paginationArray($paginator),
        ]);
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

    private function perPage(Request $request): int
    {
        return max(1, min(50, (int) $request->input('per_page', 20)));
    }

    /**
     * Resolusi viewer opsional untuk endpoint publik (L-03).
     */
    private function optionalUser(Request $request): ?User
    {
        $user = $request->user();
        if ($user instanceof User) {
            return $user;
        }

        $token = $request->bearerToken();
        if (! $token) {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($token);
        $owner = $accessToken?->tokenable;

        return $owner instanceof User ? $owner : null;
    }
}
