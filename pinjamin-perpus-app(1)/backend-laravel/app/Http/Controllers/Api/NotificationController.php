<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Repositories\DeviceTokenRepository;
use App\Services\FcmService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly DeviceTokenRepository $deviceTokenRepository) {}

    /**
     * Get notifications for authenticated member
     */
    public function index(Request $request)
    {
        $query = $this->ownerQuery($request);

        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        if ($request->has('is_read')) {
            $query->where('is_read', $request->boolean('is_read'));
        }

        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        $perPage = (int) $request->get('per_page', 20);

        $paginator = $query->with(['actor.socialProfile'])
            ->orderByDesc('created_at')
            ->paginate(max(1, min(50, $perPage)));

        $paginator->getCollection()->transform(fn (Notification $notification) => $this->present($notification));

        return $this->paginatedResponse($paginator);
    }

    /**
     * Bentuk kartu notifikasi: baris mentah + objek aktor (avatar, nama,
     * username) untuk ditampilkan di samping judul.
     */
    private function present(Notification $notification): array
    {
        $payload = $notification->toArray();

        $actor = $notification->actor;
        $profile = $actor?->socialProfile;

        $payload['actor'] = $actor ? [
            'id' => $actor->id,
            'name' => $profile?->display_name ?? $actor->name,
            'username' => $profile?->username,
            'avatar_url' => $profile?->avatar_path
                ? \Illuminate\Support\Facades\Storage::disk('public')->url($profile->avatar_path)
                : null,
        ] : null;

        return $payload;
    }

    /**
     * Get unread count
     */
    public function unreadCount(Request $request)
    {
        $counts = $this->ownerQuery($request)
            ->where('is_read', false)
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category');

        $payload = [
            'unread_count' => (int) $counts->sum(),
            'total' => (int) $counts->sum(),
            'community' => (int) ($counts['community'] ?? 0),
            'library' => (int) ($counts['library'] ?? 0),
            'system' => (int) ($counts['system'] ?? 0),
        ];

        return $this->successResponse($payload);
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(Notification $notification)
    {
        if (! $this->ownsNotification(request(), $notification)) {
            return $this->errorResponse('Notifikasi tidak ditemukan', 404);
        }

        $notification->update(['is_read' => true, 'read_at' => now()]);

        return $this->successResponse($notification->fresh(), 'Notifikasi ditandai sudah dibaca');
    }

    /**
     * Mark all notifications as read
     */
    public function markAllAsRead(Request $request)
    {
        $query = $this->ownerQuery($request)->where('is_read', false);

        if ($request->filled('category')) {
            $query->where('category', $request->string('category'));
        }

        $updated = $query->update(['is_read' => true, 'read_at' => now()]);

        return $this->successResponse(['updated' => $updated], 'Semua notifikasi ditandai sudah dibaca');
    }

    /**
     * Delete a notification
     */
    public function destroy(Notification $notification)
    {
        if (! $this->ownsNotification(request(), $notification)) {
            return $this->errorResponse('Notifikasi tidak ditemukan', 404);
        }

        $notification->delete();

        return $this->successResponse(null, 'Notifikasi berhasil dihapus');
    }

    /**
     * Delete all read notifications
     */
    public function clearRead(Request $request)
    {
        $this->ownerQuery($request)->where('is_read', true)->delete();

        return $this->successResponse(null, 'Notifikasi yang sudah dibaca berhasil dihapus');
    }

    /**
     * Query notifikasi milik user: kanonik `user_id`, dengan fallback baris
     * legacy (`user_id` null) yang masih memakai `member_id`.
     */
    private function ownerQuery(Request $request)
    {
        $user = $request->user();
        $memberId = $user->member?->id;

        return Notification::query()->where(function ($query) use ($user, $memberId) {
            $query->where('user_id', $user->id);

            if ($memberId) {
                $query->orWhere(function ($legacy) use ($memberId) {
                    $legacy->whereNull('user_id')->where('member_id', $memberId);
                });
            }
        });
    }

    private function ownsNotification(Request $request, Notification $notification): bool
    {
        $user = $request->user();

        if ($notification->user_id !== null) {
            return $notification->user_id === $user->id;
        }

        $memberId = $user->member?->id;

        return $memberId !== null && $notification->member_id === $memberId;
    }

    /**
     * Get all notifications (staff view) - paginated with filters
     */
    public function staffIndex(Request $request)
    {
        $query = Notification::with('member:id,name,email,member_id');

        // Filter by type
        if ($request->has('type') && $request->type) {
            $query->where('type', $request->type);
        }

        // Filter by member
        if ($request->has('member_id') && $request->member_id) {
            $query->where('member_id', $request->member_id);
        }

        // Filter by read status
        if ($request->has('is_read')) {
            $query->where('is_read', $request->boolean('is_read'));
        }

        // Search by title or message
        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('message', 'like', "%{$search}%");
            });
        }

        $query->orderBy('created_at', 'desc');

        $perPage = $request->get('per_page', 20);
        $notifications = $query->paginate($perPage);

        return $this->paginatedResponse($notifications);
    }

    /**
     * Get notification statistics for staff dashboard
     */
    public function staffStats()
    {
        $today = now()->startOfDay();
        $thisWeek = now()->startOfWeek();

        return $this->successResponse([
            'total' => Notification::count(),
            'unread' => Notification::where('is_read', false)->count(),
            'today' => Notification::where('created_at', '>=', $today)->count(),
            'this_week' => Notification::where('created_at', '>=', $thisWeek)->count(),
            'by_type' => Notification::selectRaw('type, count(*) as count')
                ->groupBy('type')
                ->pluck('count', 'type'),
        ]);
    }

    /**
     * Send notification to member (staff only)
     */
    public function send(Request $request)
    {
        $request->validate([
            'member_id' => 'required|exists:members,id',
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'type' => 'sometimes|in:general,loan,return,fine,warning,announcement,system,due_reminder,borrow_success,return_success',
        ]);

        $notification = Notification::createForMember(
            $request->member_id,
            $request->title,
            $request->message,
            $request->get('type', 'general')
        );

        return $this->createdResponse($notification, 'Notifikasi berhasil dikirim');
    }

    /**
     * Send broadcast notification to all active members (staff only)
     */
    public function broadcast(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'message' => 'required|string',
            'type' => 'sometimes|in:general,loan,return,fine,warning,announcement,system',
        ]);

        $type = $request->get('type', 'general');

        // Get all active members
        $memberIds = \App\Models\Member::active()->pluck('id');

        $count = 0;
        foreach ($memberIds as $memberId) {
            // Create notification in DB without individual push (we'll use topic push)
            Notification::createForMember(
                $memberId,
                $request->title,
                $request->message,
                $type,
                null,
                false // Don't send individual FCM push
            );
            $count++;
        }

        // Send one FCM topic push to all subscribed devices
        try {
            $fcmService = new FcmService;
            $fcmService->sendToTopic('all_members', $request->title, $request->message, $type);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::warning('FCM broadcast failed: '.$e->getMessage());
        }

        return $this->successResponse([
            'sent_count' => $count,
        ], 'Notifikasi broadcast berhasil dikirim ke '.$count.' anggota');
    }

    /**
     * Delete notification by staff
     */
    public function staffDestroy(Notification $notification)
    {
        $notification->delete();

        return $this->successResponse(null, 'Notifikasi berhasil dihapus');
    }

    // ==================== FCM TOKEN MANAGEMENT ====================

    /**
     * Register or update FCM token for the authenticated member.
     * Called by mobile app after login and on token refresh.
     *
     * POST /api/member/fcm-token
     * Body: { "fcm_token": "...", "device_type": "android" }
     */
    public function updateFcmToken(Request $request)
    {
        $request->validate([
            'fcm_token' => 'required|string|max:500',
            'device_type' => 'sometimes|string|in:android,ios',
            'device_name' => 'nullable|string|max:100',
            'app_version' => 'nullable|string|max:50',
        ]);

        $user = $request->user();
        $member = $user->member ?? $user;

        // Remove this token from any other member (handles device switching accounts)
        \App\Models\Member::where('fcm_token', $request->fcm_token)
            ->where('id', '!=', $member->id)
            ->update(['fcm_token' => null, 'fcm_token_updated_at' => null]);

        $member->update([
            'fcm_token' => $request->fcm_token,
            'device_type' => $request->get('device_type', 'android'),
            'fcm_token_updated_at' => now(),
        ]);

        $this->deviceTokenRepository->upsertToken(
            memberId: $member->id,
            token: $request->fcm_token,
            platform: $request->get('device_type', 'android'),
            deviceName: $request->get('device_name'),
            appVersion: $request->get('app_version')
        );

        return $this->successResponse(null, 'FCM token berhasil diperbarui');
    }

    /**
     * Remove FCM token for the authenticated member.
     * Called by mobile app on logout.
     *
     * DELETE /api/member/fcm-token
     */
    public function removeFcmToken(Request $request)
    {
        $user = $request->user();
        $member = $user->member ?? $user;

        if (! empty($member->fcm_token)) {
            $this->deviceTokenRepository->deactivateToken($member->fcm_token);
        }

        $this->deviceTokenRepository->deactivateMemberTokens($member->id);

        $member->update([
            'fcm_token' => null,
            'device_type' => null,
            'fcm_token_updated_at' => null,
        ]);

        return $this->successResponse(null, 'FCM token berhasil dihapus');
    }
}
