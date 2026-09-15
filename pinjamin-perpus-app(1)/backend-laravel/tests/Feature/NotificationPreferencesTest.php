<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\Member;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_member_can_get_default_notification_preferences(): void
    {
        $member = $this->createMember();

        $response = $this->actingAs($member->user, 'sanctum')
            ->getJson('/api/member/notification-preferences');

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email_enabled', true)
            ->assertJsonPath('data.push_enabled', true)
            ->assertJsonPath('data.in_app_enabled', true);

        $this->assertDatabaseHas('notification_preferences', [
            'member_id' => $member->id,
            'email_enabled' => 1,
            'push_enabled' => 1,
            'in_app_enabled' => 1,
        ]);
    }

    public function test_authenticated_member_can_update_notification_preferences(): void
    {
        $member = $this->createMember();
        NotificationPreference::create([
            'member_id' => $member->id,
            'email_enabled' => true,
            'push_enabled' => true,
            'in_app_enabled' => true,
            'time_zone' => 'Asia/Jakarta',
        ]);

        $payload = [
            'email_enabled' => false,
            'push_enabled' => true,
            'in_app_enabled' => true,
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '06:00',
            'time_zone' => 'Asia/Jakarta',
        ];

        $response = $this->actingAs($member->user, 'sanctum')
            ->putJson('/api/member/notification-preferences', $payload);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.email_enabled', false)
            ->assertJsonPath('data.push_enabled', true)
            ->assertJsonPath('data.quiet_hours_start', '22:00')
            ->assertJsonPath('data.quiet_hours_end', '06:00');

        $this->assertDatabaseHas('notification_preferences', [
            'member_id' => $member->id,
            'email_enabled' => 0,
            'push_enabled' => 1,
            'in_app_enabled' => 1,
            'quiet_hours_start' => '22:00',
            'quiet_hours_end' => '06:00',
        ]);
    }

    public function test_authenticated_member_can_register_and_remove_device_token(): void
    {
        $member = $this->createMember();
        $token = 'test_fcm_token_12345';

        $registerResponse = $this->actingAs($member->user, 'sanctum')
            ->postJson('/api/member/device-tokens', [
                'token' => $token,
                'platform' => 'android',
                'device_name' => 'Pixel Test',
                'app_version' => '1.0.0',
            ]);

        $registerResponse->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('device_tokens', [
            'member_id' => $member->id,
            'token' => $token,
            'platform' => 'android',
            'is_active' => 1,
        ]);

        $removeResponse = $this->actingAs($member->user, 'sanctum')
            ->deleteJson('/api/member/device-tokens', [
                'token' => $token,
            ]);

        $removeResponse->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('device_tokens', [
            'member_id' => $member->id,
            'token' => $token,
            'is_active' => 0,
        ]);
    }

    public function test_legacy_fcm_token_endpoint_also_syncs_device_tokens_table(): void
    {
        $member = $this->createMember();
        $token = 'legacy_fcm_sync_token';

        $response = $this->actingAs($member->user, 'sanctum')
            ->postJson('/api/member/fcm-token', [
                'fcm_token' => $token,
                'device_type' => 'android',
                'device_name' => 'Legacy Device',
                'app_version' => '1.0.0',
            ]);

        $response->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'fcm_token' => $token,
            'device_type' => 'android',
        ]);

        $this->assertDatabaseHas('device_tokens', [
            'member_id' => $member->id,
            'token' => $token,
            'platform' => 'android',
            'is_active' => 1,
        ]);

        $this->actingAs($member->user, 'sanctum')->deleteJson('/api/member/fcm-token')
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseHas('members', [
            'id' => $member->id,
            'fcm_token' => null,
        ]);

        $this->assertSame(0, DeviceToken::where('member_id', $member->id)->where('is_active', true)->count());
    }

    private function createMember(): Member
    {
        $email = 'member' . random_int(1000, 9999) . '@example.com';
        $user = User::create([
            'name' => 'Test Member',
            'email' => $email,
            'password' => bcrypt('password123'),
            'role' => 'member',
            'status' => 'active',
        ]);

        return Member::create([
            'user_id' => $user->id,
            'member_id' => 'M' . str_pad((string) random_int(100, 999), 3, '0', STR_PAD_LEFT),
            'account_type' => 'member',
            'name' => 'Test Member',
            'email' => $email,
            'password' => $user->password,
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }
}
