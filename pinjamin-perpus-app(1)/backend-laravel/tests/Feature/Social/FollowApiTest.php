<?php

namespace Tests\Feature\Social;

use App\Models\UserFollow;
use App\Models\UserProfile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FollowApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    public function test_guest_can_follow_public_profile_and_counts_update(): void
    {
        $actor = $this->makeUser('guest');
        $target = $this->makeUser('guest');
        $profile = $this->ensureProfile($target);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertOk()
            ->assertJsonPath('data.status', 'following')
            ->assertJsonPath('data.followers_count', 1);

        $this->assertDatabaseHas('user_follows', [
            'follower_id' => $actor->id,
            'following_id' => $target->id,
        ]);

        $this->assertSame(1, UserProfile::where('user_id', $target->id)->value('followers_count'));
        $this->assertSame(1, UserProfile::where('user_id', $actor->id)->value('following_count'));

        // Idempoten
        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertOk();

        $this->assertSame(1, UserFollow::count());
    }

    public function test_private_follow_creates_request_and_reject_flow(): void
    {
        $actor = $this->makeUser();
        $owner = $this->makeUser();
        $profile = $this->ensureProfile($owner, ['profile_visibility' => 'private']);

        $response = $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'requested');

        $requestId = $response->json('data.request_id');

        $this->withHeaders($this->apiHeaders($owner))
            ->getJson('/api/mobile/social/follow-requests')
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $actor->id)
            ->assertJsonPath('data.0.request_id', $requestId);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/follow-requests/'.$requestId.'/reject')
            ->assertStatus(404);

        $this->withHeaders($this->apiHeaders($owner))
            ->postJson('/api/mobile/social/follow-requests/'.$requestId.'/reject')
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        $this->assertDatabaseMissing('user_follows', [
            'follower_id' => $actor->id,
            'following_id' => $owner->id,
        ]);
    }

    public function test_cancel_request_and_unfollow(): void
    {
        $actor = $this->makeUser();
        $owner = $this->makeUser();
        $profile = $this->ensureProfile($owner, ['profile_visibility' => 'private']);

        $requestId = $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertStatus(202)
            ->json('data.request_id');

        $this->withHeaders($this->apiHeaders($actor))
            ->deleteJson('/api/mobile/social/follow-requests/'.$requestId)
            ->assertStatus(204);

        $this->assertDatabaseHas('follow_requests', [
            'id' => $requestId,
            'status' => 'cancelled',
        ]);
    }

    public function test_unfollow_decrements_counters(): void
    {
        $actor = $this->makeUser();
        $target = $this->makeUser();
        $profile = $this->ensureProfile($target);

        $headers = $this->apiHeaders($actor);

        $this->withHeaders($headers)
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertOk();

        $this->withHeaders($headers)
            ->deleteJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertOk()
            ->assertJsonPath('data.status', 'not_following')
            ->assertJsonPath('data.followers_count', 0);

        $this->assertDatabaseCount('user_follows', 0);
    }

    public function test_owner_removes_follower_and_non_owner_cannot(): void
    {
        $actor = $this->makeUser();
        $owner = $this->makeUser();
        $outsider = $this->makeUser();
        $profile = $this->ensureProfile($owner);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertOk();

        $this->withHeaders($this->apiHeaders($outsider))
            ->deleteJson('/api/mobile/social/profiles/me/followers/'.$actor->id)
            ->assertStatus(404);

        $this->withHeaders($this->apiHeaders($owner))
            ->deleteJson('/api/mobile/social/profiles/me/followers/'.$actor->id)
            ->assertStatus(204);

        $this->assertDatabaseMissing('user_follows', [
            'follower_id' => $actor->id,
            'following_id' => $owner->id,
        ]);
    }

    public function test_followers_list_respects_visibility(): void
    {
        $owner = $this->makeUser();
        $stranger = $this->makeUser();
        $profile = $this->ensureProfile($owner);
        $this->ensureProfile($owner, ['username' => $profile->username]);

        app(\App\Services\Social\ProfileService::class)->updatePrivacy($owner, [
            'followers_list_visibility' => 'private',
        ]);

        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson('/api/mobile/social/profiles/'.$profile->username.'/followers')
            ->assertStatus(403)
            ->assertJsonPath('code', 'forbidden_visibility');

        $this->withHeaders($this->apiHeaders($owner))
            ->getJson('/api/mobile/social/profiles/'.$profile->username.'/followers')
            ->assertOk();
    }

    public function test_self_follow_is_rejected(): void
    {
        $user = $this->makeUser();
        $profile = $this->ensureProfile($user);

        $this->withHeaders($this->apiHeaders($user))
            ->postJson('/api/mobile/social/profiles/'.$profile->username.'/follow')
            ->assertStatus(422);
    }

    public function test_following_filter_mutual_and_not_following_back(): void
    {
        $viewer = $this->makeUser();
        $mutual = $this->makeUser();
        $oneWay = $this->makeUser();
        $viewerProfile = $this->ensureProfile($viewer);

        foreach ([$mutual, $oneWay] as $target) {
            $profile = $this->ensureProfile($target);
            UserFollow::create([
                'follower_id' => $viewer->id,
                'following_id' => $target->id,
                'created_at' => now(),
            ]);
            $profile->increment('followers_count');
            $viewerProfile->increment('following_count');
        }

        UserFollow::create([
            'follower_id' => $mutual->id,
            'following_id' => $viewer->id,
            'created_at' => now(),
        ]);

        $headers = $this->apiHeaders($viewer);

        $this->withHeaders($headers)
            ->getJson('/api/mobile/social/profiles/'.$viewerProfile->username.'/following?mutual=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $mutual->id)
            ->assertJsonPath('data.0.mutual', true);

        $this->withHeaders($headers)
            ->getJson('/api/mobile/social/profiles/'.$viewerProfile->username.'/following?not_following_back=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $oneWay->id);
    }
}
