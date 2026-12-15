<?php

namespace Tests\Feature\Social;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    public function test_me_creates_profile_and_privacy_without_leaking_sensitive_fields(): void
    {
        $user = $this->makeUser('guest');

        $response = $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/mobile/social/profile/me');

        $response->assertOk()
            ->assertJsonPath('data.is_self', true)
            ->assertJsonPath('data.capabilities.can_follow', false)
            ->assertJsonPath('data.capabilities.can_create_list', false);

        $data = $response->json('data');
        $this->assertIsString($data['username']);
        $this->assertNotSame('', $data['username']);
        $this->assertArrayNotHasKey('email', $data);
        $this->assertArrayNotHasKey('phone', $data);
        $this->assertArrayNotHasKey('borrowings', $data);

        $this->assertDatabaseHas('user_profiles', ['user_id' => $user->id]);
        $this->assertDatabaseHas('user_privacy_settings', ['user_id' => $user->id]);
    }

    public function test_update_profile_validates_and_persists(): void
    {
        $user = $this->makeUser();

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/mobile/social/profile', [
                'display_name' => 'Budi S.',
                'bio' => 'Pembaca fiksi ilmiah.',
            ])
            ->assertOk()
            ->assertJsonPath('data.display_name', 'Budi S.');

        $this->assertDatabaseHas('user_profiles', [
            'user_id' => $user->id,
            'display_name' => 'Budi S.',
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/mobile/social/profile', ['bio' => str_repeat('a', 301)])
            ->assertStatus(422);
    }

    public function test_username_rules_reject_reserved_and_taken(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/mobile/social/profile/username', ['username' => 'admin'])
            ->assertStatus(422);

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/mobile/social/profile/username', ['username' => 'ab'])
            ->assertStatus(422);

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/mobile/social/profile/username', ['username' => 'budi.santoso'])
            ->assertOk()
            ->assertJsonPath('data.username', 'budi.santoso');

        $this->withHeaders($this->apiHeaders($other))
            ->putJson('/api/mobile/social/profile/username', ['username' => 'BUDI.SANTOSO'])
            ->assertStatus(409);
    }

    public function test_username_cooldown_returns_429(): void
    {
        $user = $this->makeUser();
        $this->ensureProfile($user, [
            'username' => 'lama.sekali',
            'username_changed_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/mobile/social/profile/username', ['username' => 'baru.sekali'])
            ->assertStatus(429);
    }

    public function test_private_profile_hidden_from_non_follower_but_visible_to_follower(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUser();
        $follower = $this->makeUser();

        $profile = $this->ensureProfile($owner, ['profile_visibility' => 'private']);

        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson('/api/mobile/social/profiles/'.$profile->username)
            ->assertStatus(404);

        $this->withHeaders($this->apiHeaders($follower))
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertStatus(202);

        // Follower langsung setelah accept.
        $requestId = \App\Models\FollowRequest::where('requester_id', $follower->id)->value('id');
        $this->withHeaders($this->apiHeaders($owner))
            ->postJson('/api/mobile/social/follow-requests/'.$requestId.'/accept')
            ->assertOk();

        $this->withHeaders($this->apiHeaders($follower))
            ->getJson('/api/mobile/social/profiles/'.$profile->username)
            ->assertOk()
            ->assertJsonPath('data.relationship.status', 'following');
    }

    public function test_privacy_settings_update_increments_epoch(): void
    {
        $user = $this->makeUser();

        $before = $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/mobile/social/privacy')
            ->assertOk()
            ->json('data');

        $this->withHeaders($this->apiHeaders($user))
            ->putJson('/api/mobile/social/privacy', [
                'collection_visibility' => 'private',
                'followers_list_visibility' => 'followers',
            ])
            ->assertOk()
            ->assertJsonPath('data.collection_visibility', 'private');

        $epoch = \App\Models\UserPrivacySettings::where('user_id', $user->id)->value('privacy_epoch');
        $this->assertGreaterThan(0, $epoch);
        $this->assertSame('followers', $before['collection_visibility']);
    }

    public function test_avatar_upload_and_rejection(): void
    {
        Storage::fake('public');

        $user = $this->makeUser();

        $response = $this->withHeaders($this->apiHeaders($user))
            ->post('/api/mobile/social/profile/avatar', [
                'avatar' => UploadedFile::fake()->image('avatar.jpg', 300, 300),
            ])
            ->assertOk();

        $this->assertIsString($response->json('data.avatar_url'));
        $this->assertNotSame('', $response->json('data.avatar_url'));

        $profile = \App\Models\UserProfile::where('user_id', $user->id)->firstOrFail();
        $this->assertNotNull($profile->avatar_path);
        Storage::disk('public')->assertExists($profile->avatar_path);

        $this->withHeaders($this->apiHeaders($user))
            ->post('/api/mobile/social/profile/avatar', [
                'avatar' => UploadedFile::fake()->create('dokumen.pdf', 10, 'application/pdf'),
            ])
            ->assertStatus(422);
    }

    public function test_guest_without_token_cannot_open_own_profile_endpoint(): void
    {
        $this->getJson('/api/mobile/social/profile/me')->assertStatus(401);
    }
}
