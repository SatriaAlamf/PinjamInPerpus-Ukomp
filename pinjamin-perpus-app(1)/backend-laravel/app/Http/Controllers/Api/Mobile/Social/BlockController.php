<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Http\Requests\Social\UserTargetRequest;
use App\Models\User;
use App\Services\Social\FollowService;
use App\Services\Social\RelationshipService;
use App\Traits\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class BlockController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly RelationshipService $relationships,
        private readonly FollowService $follows,
    ) {}

    public function index(Request $request)
    {
        $paginator = $this->relationships->paginateBlocks(
            $request->user(),
            $request->only(['per_page']),
        );

        return $this->paginatedPayload($paginator, $request);
    }

    public function store(UserTargetRequest $request)
    {
        $target = $this->relationships->resolveTarget(
            $request->input('username'),
            $request->input('user_id'),
        );

        $result = $this->relationships->block($request->user(), $target);

        return $this->successResponse($result, 'Pengguna diblokir.');
    }

    public function destroy(Request $request, int $user)
    {
        $target = User::findOrFail($user);

        $this->relationships->unblock($request->user(), $target);

        return $this->noContentResponse();
    }

    private function paginatedPayload(LengthAwarePaginator $paginator, Request $request)
    {
        $rows = $this->follows->decorate($paginator->getCollection(), $request->user());

        return response()->json([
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
        ]);
    }
}
