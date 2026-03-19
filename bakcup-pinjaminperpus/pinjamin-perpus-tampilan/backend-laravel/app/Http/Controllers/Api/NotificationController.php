<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    /**
     * Get notifications for authenticated member
     */
    public function index(Request $request)
    {
        $member = $request->user();
        
        $query = Notification::where('member_id', $member->id);

        // Filter by read status
        if ($request->has('is_read')) {
            $query->where('is_read', $request->boolean('is_read'));
        }

        // Filter by type
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        // Sorting
        $query->orderBy('created_at', 'desc');

        // Pagination
        $perPage = $request->get('per_page', 20);
        $notifications = $query->paginate($perPage);

        return $this->paginatedResponse($notifications);
    }

    /**
     * Get unread count
     */
    public function unreadCount(Request $request)
    {
        $member = $request->user();
        
        $count = Notification::where('member_id', $member->id)
            ->where('is_read', false)
            ->count();

        return $this->successResponse([
            'unread_count' => $count,
        ]);
    }

    /**
     * Mark notification as read
     */
    public function markAsRead(Notification $notification)
    {
        // Check ownership
        if ($notification->member_id !== request()->user()->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke notifikasi ini', 403);
        }

        $notification->update(['is_read' => true]);

        return $this->successResponse($notification, 'Notifikasi ditandai sudah dibaca');
    }

    /**
     * Mark all notifications as read
     */
    public function markAllAsRead(Request $request)
    {
        $member = $request->user();

        Notification::where('member_id', $member->id)
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return $this->successResponse(null, 'Semua notifikasi ditandai sudah dibaca');
    }

    /**
     * Delete a notification
     */
    public function destroy(Notification $notification)
    {
        // Check ownership
        if ($notification->member_id !== request()->user()->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke notifikasi ini', 403);
        }

        $notification->delete();

        return $this->successResponse(null, 'Notifikasi berhasil dihapus');
    }

    /**
     * Delete all read notifications
     */
    public function clearRead(Request $request)
    {
        $member = $request->user();

        Notification::where('member_id', $member->id)
            ->where('is_read', true)
            ->delete();

        return $this->successResponse(null, 'Notifikasi yang sudah dibaca berhasil dihapus');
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
            'type' => 'sometimes|in:general,loan,return,fine,warning',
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
            'type' => 'sometimes|in:general,loan,return,fine,warning',
        ]);

        $type = $request->get('type', 'general');

        // Get all active members
        $memberIds = \App\Models\Member::active()->pluck('id');

        $count = 0;
        foreach ($memberIds as $memberId) {
            Notification::createForMember(
                $memberId,
                $request->title,
                $request->message,
                $type
            );
            $count++;
        }

        return $this->successResponse([
            'sent_count' => $count,
        ], 'Notifikasi broadcast berhasil dikirim ke ' . $count . ' anggota');
    }
}
