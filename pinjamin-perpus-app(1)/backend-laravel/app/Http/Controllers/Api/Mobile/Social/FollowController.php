<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Models\FollowRequest;
use App\Models\User;
use App\Models\UserPrivacySettings;
use App\Models\UserProfile;
use App\Services\Social\FollowService;
use App\Services\Social\ProfileService;
use App\Services\Social\SocialAccessService;
use App\Traits\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

class FollowController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly FollowService $follows,
        private readonly ProfileService $profiles,
        private readonly SocialAccessService $access,
    ) {}

    public function follow(Request $request, string $username)
    {
        $target = $this->findByUsername($username);
        $result = $this->follows->follow($request->user(), $target);

        $status = $result['status'] === 'requested' ? 202 : 200;

        return $this->successResponse(
            $result,
            $result['status'] === 'requested'
                ? 'Permintaan mengikuti dikirim.'
                : 'Anda mengikuti pengguna ini.',
            $status,
        );
    }

    public function unfollow(Request $request, string $username)
    {
        $target = $this->findByUsername($username);

        return $this->successResponse(
            $this->follows->unfollow($request->user(), $target),
            'Anda berhenti mengikuti pengguna ini.',
        );
    }

    public function followers(Request $request, string $username)
    {
        $owner = $this->findByUsername($username);

        return $this->listUsers($request, $owner, 'followers');
    }

    public function following(Request $request, string $username)
    {
        $owner = $this->findByUsername($username);

        return $this->listUsers($request, $owner, 'following');
    }

    public function search(Request $request)
    {
        $data = $request->validate([
            'q' => ['required', 'string', 'min:2', 'max:50'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);

        $paginator = $this->follows->paginateSearch(
            $request->user(),
            $data['q'],
            $request->only(['per_page']),
        );

        $rows = $this->follows->decorate($paginator->getCollection(), $request->user());

        return $this->paginatedPayload($paginator, $rows);
    }

    public function removeFollower(Request $request, int $user)
    {
        $follower = User::findOrFail($user);

        $this->follows->removeFollower($request->user(), $follower);

        return $this->noContentResponse();
    }

    public function requests(Request $request)
    {
        $owner = $request->user();

        $paginator = FollowRequest::query()
            ->with(['requester.socialProfile'])
            ->where('target_id', $owner->id)
            ->pending()
            ->orderByDesc('created_at')
            ->paginate($this->perPage($request));

        $rows = collect($paginator->items())->map(function (FollowRequest $item) use ($owner) {
            $requester = $item->requester;
            $decorated = $this->follows->decorate([$requester], $owner)[0] ?? [];

            return array_merge($decorated, [
                'request_id' => $item->id,
                'requested_at' => $item->created_at?->toISOString(),
            ]);
        })->values()->all();

        return $this->paginatedPayload($paginator, $rows);
    }

    public function accept(Request $request, FollowRequest $followRequest)
    {
        $result = $this->follows->accept($request->user(), $followRequest);

        return $this->successResponse([
            'request_id' => $result->id,
            'status' => $result->status,
        ], 'Permintaan diterima.');
    }

    public function reject(Request $request, FollowRequest $followRequest)
    {
        $result = $this->follows->reject($request->user(), $followRequest);

        return $this->successResponse([
            'request_id' => $result->id,
            'status' => $result->status,
        ], 'Permintaan ditolak.');
    }

    public function cancel(Request $request, FollowRequest $followRequest)
    {
        $this->follows->cancel($request->user(), $followRequest);

        return $this->noContentResponse();
    }

    public function relationship(Request $request, string $username)
    {
        $owner = $this->findByUsername($username);

        if ($this->access->isBlocked($request->user(), $owner)) {
            return $this->notFoundResponse('Pengguna tidak ditemukan.');
        }

        return $this->successResponse(
            $this->access->relationship($request->user(), $owner),
            'OK',
        );
    }

    private function listUsers(Request $request, User $owner, string $mode)
    {
        $viewer = $request->user();

        if (! $this->access->canViewProfile($viewer, $owner)) {
            return $this->notFoundResponse('Pengguna tidak ditemukan.');
        }

        $settings = $this->profiles->privacy($owner);

        $visibility = $mode === 'followers'
            ? UserPrivacySettings::query()->where('user_id', $owner->id)->value('followers_list_visibility')
            : UserPrivacySettings::query()->where('user_id', $owner->id)->value('following_list_visibility');

        $visibility = $visibility ?: 'public';

        if (! $this->access->canViewContent($viewer, $visibility, $owner)) {
            return response()->json([
                'success' => false,
                'code' => 'forbidden_visibility',
                'message' => 'Daftar ini tidak dapat dilihat.',
            ], 403);
        }

        $filters = $request->only(['q', 'per_page', 'mutual', 'not_following_back']);

        $paginator = $mode === 'followers'
            ? $this->follows->paginateFollowers($owner, $viewer, $filters)
            : $this->follows->paginateFollowing($owner, $viewer, $filters);

        $rows = $this->follows->decorate($paginator->getCollection(), $viewer);

        return $this->paginatedPayload($paginator, $rows);
    }

    private function paginatedPayload(LengthAwarePaginator $paginator, array $rows)
    {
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

    private function findByUsername(string $username): User
    {
        $profile = UserProfile::query()
            ->whereRaw('LOWER(username) = ?', [strtolower(trim($username))])
            ->first();

        if (! $profile) {
            abort(404, 'Pengguna tidak ditemukan.');
        }

        return User::findOrFail($profile->user_id);
    }

    private function perPage(Request $request): int
    {
        $max = (int) config('social.pagination.max', 50);
        $default = (int) config('social.pagination.per_page', 20);

        return max(1, min($max, (int) $request->input('per_page', $default)));
    }
}
