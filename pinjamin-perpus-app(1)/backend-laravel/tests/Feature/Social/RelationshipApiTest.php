<?php

namespace Tests\Feature\Social;

use App\Models\UserFollow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RelationshipApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    public function test_block_breaks_follows_hides_profiles_and_prevents_refollow(): void
    {
        $actor = $this->makeUser();
        $target = $this->makeUser();
        $actorProfile = $this->ensureProfile($actor);
        $targetProfile = $this->ensureProfile($target);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$targetProfile->username.'/follow')
            ->assertOk();

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/blocks', ['username' => $targetProfile->username])
            ->assertOk()
            ->assertJsonPath('data.blocked', true);

        $this->assertDatabaseMissing('user_follows', [
            'follower_id' => $actor->id,
            'following_id' => $target->id,
        ]);

        $this->withHeaders($this->apiHeaders($actor))
            ->getJson('/api/mobile/social/profiles/'.$targetProfile->username)
            ->assertStatus(404);

        $this->withHeaders($this->apiHeaders($target))
            ->getJson('/api/mobile/social/profiles/'.$actorProfile->username)
            ->assertStatus(404);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$targetProfile->username.'/follow')
            ->assertStatus(404);

        $this->withHeaders($this->apiHeaders($actor))
            ->getJson('/api/mobile/social/blocks')
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $target->id);

        $this->withHeaders($this->apiHeaders($actor))
            ->deleteJson('/api/mobile/social/blocks/'.$target->id)
            ->assertStatus(204);

        $this->assertDatabaseMissing('user_blocks', [
            'blocker_id' => $actor->id,
            'blocked_id' => $target->id,
        ]);
    }

    public function test_block_cancels_pending_follow_requests(): void
    {
        $actor = $this->makeUser();
        $owner = $this->makeUser();
        $profile = $this->ensureProfile($owner, ['profile_visibility' => 'private']);

        $requestId = $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertStatus(202)
            ->json('data.request_id');

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/blocks', ['user_id' => $owner->id])
            ->assertOk();

        $this->assertDatabaseHas('follow_requests', [
            'id' => $requestId,
            'status' => 'cancelled',
        ]);
    }

    public function test_mute_does_not_break_follow_and_can_be_removed(): void
    {
        $actor = $this->makeUser();
        $target = $this->makeUser();
        $targetProfile = $this->ensureProfile($target);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$targetProfile->username.'/follow')
            ->assertOk();

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/mutes', ['username' => $targetProfile->username])
            ->assertOk()
            ->assertJsonPath('data.muted', true);

        $this->assertDatabaseHas('user_follows', [
            'follower_id' => $actor->id,
            'following_id' => $target->id,
        ]);

        $this->withHeaders($this->apiHeaders($actor))
            ->getJson('/api/mobile/social/profiles/'.$targetProfile->username.'/relationship')
            ->assertOk()
            ->assertJsonPath('data.following', true)
            ->assertJsonPath('data.muted', true);

        $this->withHeaders($this->apiHeaders($actor))
            ->getJson('/api/mobile/social/mutes')
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $target->id);

        $this->withHeaders($this->apiHeaders($actor))
            ->deleteJson('/api/mobile/social/mutes/'.$target->id)
            ->assertStatus(204);
    }

    public function test_blocked_user_excluded_from_follower_list(): void
    {
        $owner = $this->makeUser();
        $follower = $this->makeUser();
        $profile = $this->ensureProfile($owner);

        UserFollow::create([
            'follower_id' => $follower->id,
            'following_id' => $owner->id,
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($owner))
            ->postJson('/api/mobile/social/blocks', ['user_id' => $follower->id])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($owner))
            ->getJson('/api/mobile/social/profiles/'.$profile->username.'/followers')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_cannot_block_self(): void
    {
        $user = $this->makeUser();
        $this->ensureProfile($user);

        $this->withHeaders($this->apiHeaders($user))
            ->postJson('/api/mobile/social/blocks', ['user_id' => $user->id])
            ->assertStatus(422);
    }
}
