<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Repositories\DeviceTokenRepository;
use App\Repositories\NotificationPreferenceRepository;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class NotificationPreferenceController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly NotificationPreferenceRepository $preferenceRepository,
        private readonly DeviceTokenRepository $deviceTokenRepository
    ) {}

    public function show(Request $request)
    {
        $preferences = $this->preferenceRepository->getOrCreateForMember($this->memberId($request));

        return $this->successResponse($preferences);
    }

    /**
     * Kolom `notification_preferences.member_id` menunjuk tabel `members`,
     * sedangkan permintaan mobile membawa id pengguna. Petakan ke baris member.
     */
    private function memberId(Request $request): int
    {
        $user = $request->user();

        return (int) ($user->member?->id ?? $user->id);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'email_enabled' => 'sometimes|boolean',
            'push_enabled' => 'sometimes|boolean',
            'in_app_enabled' => 'sometimes|boolean',
            'quiet_hours_start' => 'nullable|date_format:H:i',
            'quiet_hours_end' => 'nullable|date_format:H:i',
            'time_zone' => 'nullable|string|max:64',
        ]);

        $preferences = $this->preferenceRepository->getOrCreateForMember($this->memberId($request));
        $preferences->update($validated);

        return $this->successResponse($preferences->fresh(), 'Preferensi notifikasi berhasil diperbarui');
    }

    public function registerDeviceToken(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|string|max:500',
            'platform' => 'required|string|in:android,ios,web',
            'device_name' => 'nullable|string|max:100',
            'app_version' => 'nullable|string|max:50',
        ]);

        $token = $this->deviceTokenRepository->upsertToken(
            memberId: $this->memberId($request),
            token: $validated['token'],
            platform: $validated['platform'],
            deviceName: $validated['device_name'] ?? null,
            appVersion: $validated['app_version'] ?? null
        );

        return $this->successResponse($token, 'Device token berhasil diregistrasi');
    }

    public function removeDeviceToken(Request $request)
    {
        $validated = $request->validate([
            'token' => 'required|string|max:500',
        ]);

        $this->deviceTokenRepository->deactivateToken($validated['token']);

        return $this->successResponse(null, 'Device token berhasil dinonaktifkan');
    }
}
