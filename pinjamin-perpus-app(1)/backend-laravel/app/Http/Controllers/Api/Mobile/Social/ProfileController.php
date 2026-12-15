<?php

namespace App\Http\Controllers\Api\Mobile\Social;

use App\Http\Controllers\Controller;
use App\Http\Requests\Social\ChangeUsernameRequest;
use App\Http\Requests\Social\UpdatePrivacyRequest;
use App\Http\Requests\Social\UpdateProfileRequest;
use App\Http\Requests\Social\UploadAvatarRequest;
use App\Http\Resources\Social\PrivacySettingsResource;
use App\Http\Resources\Social\ProfileResource;
use App\Models\BookRating;
use App\Models\FollowRequest;
use App\Models\Notification;
use App\Models\User;
use App\Models\UserPrivacySettings;
use App\Models\UserProfile;
use App\Services\Social\AvatarStorageService;
use App\Services\Social\BookPresenter;
use App\Services\Social\ProfileService;
use App\Services\Social\ReadingCollectionService;
use App\Services\Social\SocialAccessService;
use App\Services\Social\UsernameService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Laravel\Sanctum\PersonalAccessToken;

class ProfileController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ProfileService $profiles,
        private readonly SocialAccessService $access,
        private readonly UsernameService $usernames,
        private readonly AvatarStorageService $avatars,
        private readonly ReadingCollectionService $collection,
        private readonly BookPresenter $books,
    ) {}

    public function me(Request $request)
    {
        $user = $request->user();

        return $this->successResponse($this->selfPayload($user), 'OK');
    }

    /**
     * Profil publik; autentikasi opsional untuk mengisi relationship.
     */
    public function show(Request $request, string $username)
    {
        $owner = $this->findByUsername($username);
        $viewer = $this->optionalUser($request);

        if (! $this->access->canViewProfile($viewer, $owner)) {
            return $this->notFoundResponse('Pengguna tidak ditemukan.');
        }

        $profile = $this->profiles->ensureFor($owner);
        $settings = $this->profiles->privacy($owner);
        $isSelf = $viewer !== null && $viewer->id === $owner->id;
        $relationship = $this->access->relationship($viewer, $owner);

        $resource = new ProfileResource(
            $profile,
            $owner,
            $this->profiles->stats($owner),
            $relationship,
            $this->profiles->tabAccess($owner, $viewer, $settings),
            $isSelf,
            $this->capabilities($viewer, $owner, $relationship),
            [],
            $isSelf ? $this->pendingRequests($owner) : 0,
            $isSelf ? $this->unreadNotifications($owner) : 0,
        );

        return $this->successResponse($resource, 'OK');
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();
        $this->profiles->update($user, $request->validated());

        return $this->successResponse($this->selfPayload($user), 'Profil berhasil diperbarui');
    }

    public function changeUsername(ChangeUsernameRequest $request)
    {
        $user = $request->user();
        $this->profiles->ensureFor($user);
        $profile = $this->usernames->change($user, $request->validated('username'));

        return $this->successResponse([
            'username' => $profile->username,
            'username_changed_at' => $profile->username_changed_at?->toISOString(),
        ], 'Username berhasil diubah');
    }

    public function uploadAvatar(UploadAvatarRequest $request)
    {
        $user = $request->user();
        $profile = $this->profiles->ensureFor($user);

        $input = $request->hasFile('avatar')
            ? $request->file('avatar')
            : $request->validated('avatar_base64');

        $path = $this->avatars->store($input, $user);

        $old = $profile->avatar_path;
        $profile->update([
            'avatar_path' => $path,
            'avatar_updated_at' => now(),
        ]);

        if ($old && $old !== $path) {
            $this->avatars->delete($old);
        }

        return $this->successResponse([
            'avatar_url' => $this->avatars->url($path),
        ], 'Foto profil berhasil diperbarui');
    }

    public function deleteAvatar(Request $request)
    {
        $user = $request->user();
        $profile = $this->profiles->ensureFor($user);

        if ($profile->avatar_path) {
            $this->avatars->delete($profile->avatar_path);
        }

        $profile->update(['avatar_path' => null, 'avatar_updated_at' => null]);

        return $this->noContentResponse();
    }

    public function privacy(Request $request)
    {
        $settings = $this->profiles->privacy($request->user());

        return $this->successResponse(new PrivacySettingsResource($settings), 'OK');
    }

    public function updatePrivacy(UpdatePrivacyRequest $request)
    {
        $settings = $this->profiles->updatePrivacy($request->user(), $request->validated());

        return $this->successResponse(new PrivacySettingsResource($settings), 'Pengaturan privasi disimpan');
    }

    private function selfPayload(User $user): ProfileResource
    {
        $profile = $this->profiles->ensureFor($user);
        $settings = $this->profiles->privacy($user);
        $relationship = $this->access->relationship($user, $user);

        return new ProfileResource(
            $profile,
            $user,
            $this->profiles->stats($user),
            $relationship,
            $this->profiles->tabAccess($user, $user, $settings),
            true,
            $this->capabilities($user, $user, $relationship),
            ['collection' => 0, 'ratings' => 0, 'comments' => 0],
            $this->pendingRequests($user),
            $this->unreadNotifications($user),
        );
    }

    /**
     * Tab "Buku Saya" milik pemilik profil (sendiri atau publik sesuai
     * privasi collection_visibility). `me` juga didukung.
     */
    public function collection(Request $request, string $username)
    {
        [$owner, $viewer] = $this->resolveTabOwner($request, $username, 'books');

        $paginator = $this->collection->paginate($owner, [
            'status' => $request->input('status'),
            'favorite' => $request->input('favorite'),
            'per_page' => $request->input('per_page', 20),
            'page' => $request->input('page', 1),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => collect($paginator->items())->map(fn ($entry) => $this->collection->presentEntry($entry))->values()->all(),
            'pagination' => $this->paginationArray($paginator),
        ]);
    }

    /**
     * Tab "Rating" milik pemilik profil: daftar buku yang pernah dinilai
     * (tanpa ulasan teks), sesuai privasi ratings_visibility.
     */
    public function ratings(Request $request, string $username)
    {
        [$owner, $viewer] = $this->resolveTabOwner($request, $username, 'ratings');

        $perPage = max(1, min(50, (int) $request->input('per_page', 20)));
        $paginator = BookRating::query()
            ->with('book')
            ->where('user_id', $owner->id)
            ->orderByDesc('updated_at')
            ->paginate($perPage, page: max(1, (int) $request->input('page', 1)));

        return response()->json([
            'success' => true,
            'message' => 'OK',
            'data' => collect($paginator->items())->map(fn (BookRating $rating) => [
                'book' => $rating->book ? $this->books->summary($rating->book) : null,
                'rating' => (float) $rating->rating,
                'rated_at' => $rating->updated_at?->toISOString(),
            ])->values()->all(),
            'pagination' => $this->paginationArray($paginator),
        ]);
    }

    /**
     * Selesaikan pemilik tab + periksa privasi tab terkait.
     *
     * @return array{0:User,1:?User}
     */
    private function resolveTabOwner(Request $request, string $username, string $tab): array
    {
        $viewer = $this->optionalUser($request);
        $owner = $username === 'me' && $viewer !== null
            ? $viewer
            : $this->findByUsername($username);

        if (! $this->access->canViewProfile($viewer, $owner)) {
            abort(404, 'Pengguna tidak ditemukan.');
        }

        $settings = $this->profiles->privacy($owner);
        $tabs = $this->profiles->tabAccess($owner, $viewer, $settings);

        if (! ($tabs[$tab] ?? false)) {
            abort(403, 'Bagian ini privat.');
        }

        return [$owner, $viewer];
    }

    private function findByUsername(string $username): User
    {
        $normalized = strtolower(trim($username));

        $profile = UserProfile::query()
            ->whereRaw('LOWER(username) = ?', [$normalized])
            ->first();

        if (! $profile) {
            abort(404, 'Pengguna tidak ditemukan.');
        }

        return User::findOrFail($profile->user_id);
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

    /**
     * Capability viewer terhadap profil target (UI hint, bukan otorisasi).
     *
     * @param  array<string,mixed>  $relationship
     * @return array<string,mixed>
     */
    private function capabilities(?User $viewer, User $owner, array $relationship): array
    {
        $isSelf = $viewer !== null && $viewer->id === $owner->id;
        $isMember = $viewer?->hasActiveMembership() ?? false;

        return [
            'can_follow' => ! $isSelf && ! $relationship['blocked'] && $owner->status === 'active',
            'can_create_list' => $isMember,
            'can_rate' => $isMember,
            'can_comment' => $isMember,
            'can_moderate' => false,
            'membership_status' => $isMember
                ? 'active'
                : (($viewer?->member?->status === 'pending') ? 'pending' : 'guest'),
            'restricted_until' => null,
        ];
    }

    private function pendingRequests(User $user): int
    {
        return FollowRequest::query()
            ->where('target_id', $user->id)
            ->pending()
            ->count();
    }

    private function unreadNotifications(User $user): int
    {
        $member = $user->member;
        if (! $member) {
            return 0;
        }

        return Notification::query()
            ->where('member_id', $member->id)
            ->where('is_read', false)
            ->count();
    }
}
