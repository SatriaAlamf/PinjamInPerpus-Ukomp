<?php

namespace App\Repositories;

use App\Models\DeviceToken;

class DeviceTokenRepository
{
    public function upsertToken(int $memberId, string $token, string $platform = 'android', ?string $deviceName = null, ?string $appVersion = null): DeviceToken
    {
        DeviceToken::where('token', $token)
            ->where('member_id', '!=', $memberId)
            ->update(['is_active' => false]);

        return DeviceToken::updateOrCreate(
            ['token' => $token],
            [
                'member_id' => $memberId,
                'platform' => $platform,
                'device_name' => $deviceName,
                'app_version' => $appVersion,
                'is_active' => true,
                'last_used_at' => now(),
            ]
        );
    }

    public function deactivateToken(string $token): void
    {
        DeviceToken::where('token', $token)->update(['is_active' => false]);
    }

    public function deactivateMemberTokens(int $memberId): void
    {
        DeviceToken::where('member_id', $memberId)->update(['is_active' => false]);
    }

    public function getActiveTokensByMember(int $memberId): array
    {
        return DeviceToken::where('member_id', $memberId)
            ->where('is_active', true)
            ->pluck('token')
            ->values()
            ->all();
    }
}
