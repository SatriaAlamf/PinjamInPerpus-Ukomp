<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\StaffNotification;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffNotificationController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $notifications = StaffNotification::query()
            ->where('user_id', $user->id)
            ->orderByDesc('id')
            ->limit(max(1, min(100, (int) $request->query('limit', 30))))
            ->get();

        return $this->successResponse([
            'unread_count' => StaffNotification::where('user_id', $user->id)->unread()->count(),
            'notifications' => $notifications,
        ], 'Notifikasi staf');
    }

    public function markRead(Request $request, StaffNotification $staffNotification): JsonResponse
    {
        if ((int) $staffNotification->user_id !== (int) $request->user()->id) {
            return $this->errorResponse('Notifikasi ini bukan milik Anda', 403);
        }

        $staffNotification->markRead();

        return $this->successResponse($staffNotification->fresh(), 'Notifikasi ditandai dibaca');
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = StaffNotification::query()
            ->where('user_id', $request->user()->id)
            ->unread()
            ->update(['read_at' => now()]);

        return $this->successResponse(['updated' => $updated], 'Semua notifikasi ditandai dibaca');
    }
}
