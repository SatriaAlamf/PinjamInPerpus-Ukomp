<?php

namespace Tests\Feature\Social;

use App\Models\UserFollow;
use App\Models\UserPrivacySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pencarian pengguna (ADR-SR-023).
 */
class UserSearchTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    public function test_search_requires_query_of_at_least_two_characters(): void
    {
        $viewer = $this->makeUser();

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users')
            ->assertStatus(422);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q=a')
            ->assertStatus(422);
    }

    public function test_search_matches_username_and_display_name(): void
    {
        $viewer = $this->makeUser();
        $target = $this->makeUser();

        $username = $this->usernameOf($target);
        $target->fresh()->socialProfile->update(['display_name' => 'Raka Pustaka']);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q='.urlencode($username))
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $target->id)
            ->assertJsonPath('data.0.username', $username);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q='.urlencode('raka'))
            ->assertOk()
            ->assertJsonPath('data.0.user_id', $target->id);
    }

    public function test_search_excludes_self(): void
    {
        $viewer = $this->makeUser();
        $username = $this->usernameOf($viewer);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q='.urlencode($username))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_search_respects_hide_from_search(): void
    {
        $viewer = $this->makeUser();
        $hidden = $this->makeUser();
        $username = $this->usernameOf($hidden);

        UserPrivacySettings::where('user_id', $hidden->id)
            ->update(['hide_from_search' => true]);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q='.urlencode($username))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_search_excludes_blocked_users_both_directions(): void
    {
        $viewer = $this->makeUser();
        $target = $this->makeUser();
        $username = $this->usernameOf($target);

        UserFollow::query()->delete();

        $this->withHeaders($this->apiHeaders($viewer))
            ->postJson('/api/mobile/social/blocks', ['username' => $username])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q='.urlencode($username))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withHeaders($this->apiHeaders($target))
            ->getJson('/api/mobile/social/search/users?q='.urlencode($this->usernameOf($viewer)))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_search_excludes_inactive_accounts(): void
    {
        $viewer = $this->makeUser();
        $inactive = $this->makeUser('guest', ['status' => 'inactive']);
        $username = $this->usernameOf($inactive);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q='.urlencode($username))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_search_returns_relationship_and_self_flags(): void
    {
        $viewer = $this->makeUser();
        $target = $this->makeUser();
        $username = $this->usernameOf($target);

        UserFollow::create([
            'follower_id' => $viewer->id,
            'following_id' => $target->id,
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q='.urlencode($username))
            ->assertOk()
            ->assertJsonPath('data.0.following', true)
            ->assertJsonPath('data.0.mutual', false)
            ->assertJsonPath('data.0.is_self', false);
    }

    public function test_exact_username_match_is_ranked_first(): void
    {
        $viewer = $this->makeUser();
        $exact = $this->makeUser();
        $partial = $this->makeUser();

        $this->usernameOf($exact);
        $this->usernameOf($partial);
        $exact->fresh()->socialProfile->update(['username' => 'raka']);
        $partial->fresh()->socialProfile->update(['username' => 'rakapustaka']);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/search/users?q=raka')
            ->assertOk()
            ->assertJsonPath('data.0.username', 'raka');
    }
}
