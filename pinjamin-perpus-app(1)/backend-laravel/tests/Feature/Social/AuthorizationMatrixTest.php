<?php

namespace Tests\Feature\Social;

use App\Models\FollowRequest;
use App\Models\User;
use App\Models\UserFollow;
use App\Models\UserPrivacySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * BE-13: matriks otorisasi 24 endpoint sosial.
 *
 * Fokus: tidak ada endpoint yang bisa dipakai tanpa token (kecuali profil
 * publik), aksi hanya boleh oleh pemilik resource, dan blokir/privacy
 * benar-benar menutup akses (404/403, bukan 200 dengan data).
 */
class AuthorizationMatrixTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    private const PROTECTED_ENDPOINTS = [
        ['GET', '/api/mobile/social/profile/me'],
        ['PUT', '/api/mobile/social/profile'],
        ['PUT', '/api/mobile/social/profile/username'],
        ['POST', '/api/mobile/social/profile/avatar'],
        ['DELETE', '/api/mobile/social/profile/avatar'],
        ['GET', '/api/mobile/social/privacy'],
        ['PUT', '/api/mobile/social/privacy'],
        ['GET', '/api/mobile/social/collection'],
        ['GET', '/api/mobile/social/collection/stats'],
        ['PUT', '/api/mobile/social/collection/1'],
        ['DELETE', '/api/mobile/social/collection/1'],
        ['GET', '/api/mobile/social/lists'],
        ['POST', '/api/mobile/social/lists'],
        ['GET', '/api/mobile/social/lists/discover'],
        ['PUT', '/api/mobile/social/lists/1'],
        ['DELETE', '/api/mobile/social/lists/1'],
        ['POST', '/api/mobile/social/lists/1/books'],
        ['DELETE', '/api/mobile/social/lists/1/books/1'],
        ['PUT', '/api/mobile/social/lists/1/books/order'],
        // follow/followers/copy koleksi dihapus per konsep Social Reading revisi
        ['POST', '/api/mobile/social/lists/1/cover'],
        ['PUT', '/api/mobile/ratings/1'],
        ['DELETE', '/api/mobile/ratings/1'],
        ['GET', '/api/mobile/books/1/my-rating-comments'],
        ['POST', '/api/mobile/catalog/books/1/comments'],
        ['POST', '/api/mobile/comments/1/replies'],
        ['PATCH', '/api/mobile/comments/1'],
        ['DELETE', '/api/mobile/comments/1'],
        ['POST', '/api/mobile/comments/1/like'],
        ['DELETE', '/api/mobile/comments/1/like'],
        ['GET', '/api/mobile/notifications'],
        ['GET', '/api/mobile/notifications/unread-count'],
        ['GET', '/api/mobile/social/notification-preferences'],
        ['GET', '/api/mobile/social/reports/reasons'],
        ['POST', '/api/mobile/social/reports'],
        ['GET', '/api/mobile/social/restrictions/me'],
        ['GET', '/api/mobile/social/appeals'],
        ['POST', '/api/mobile/social/appeals'],
        ['GET', '/api/community/overview'],
        ['GET', '/api/community/reports'],
        ['GET', '/api/community/appeals'],
        ['PUT', '/api/mobile/social/notification-preferences'],
        ['GET', '/api/mobile/social/search/users?q=ab'],
        ['GET', '/api/mobile/social/profiles/{username}/relationship'],
        ['POST', '/api/mobile/social/profiles/{username}/follow'],
        ['DELETE', '/api/mobile/social/profiles/{username}/follow'],
        ['GET', '/api/mobile/social/profiles/{username}/followers'],
        ['GET', '/api/mobile/social/profiles/{username}/following'],
        ['DELETE', '/api/mobile/social/profiles/me/followers/1'],
        ['GET', '/api/mobile/social/follow-requests'],
        ['POST', '/api/mobile/social/follow-requests/1/accept'],
        ['POST', '/api/mobile/social/follow-requests/1/reject'],
        ['DELETE', '/api/mobile/social/follow-requests/1'],
        ['GET', '/api/mobile/social/blocks'],
        ['POST', '/api/mobile/social/blocks'],
        ['DELETE', '/api/mobile/social/blocks/1'],
        ['GET', '/api/mobile/social/mutes'],
        ['POST', '/api/mobile/social/mutes'],
        ['DELETE', '/api/mobile/social/mutes/1'],
    ];

    public function test_every_protected_endpoint_rejects_anonymous_requests(): void
    {
        $owner = $this->makeUser();
        $username = $this->usernameOf($owner);

        foreach (self::PROTECTED_ENDPOINTS as [$method, $uri]) {
            $path = str_replace('{username}', $username, $uri);

            $response = $this->json($method, $path, [], ['Accept' => 'application/json']);

            $this->assertSame(
                401,
                $response->status(),
                "$method $path seharusnya 401, dapat {$response->status()}"
            );
        }
    }


    public function test_public_rating_and_comment_endpoints_allow_anonymous_read(): void
    {
        $owner = $this->makeUser();
        $this->usernameOf($owner);

        $category = \App\Models\Category::firstOrCreate(['name' => 'Matriks Publik']);
        $book = \App\Models\Book::create([
            'title' => 'Buku Matriks',
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'MX-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);

        \App\Models\BookComment::create([
            'book_id' => $book->id,
            'user_id' => $owner->id,
            'body' => 'Komentar publik',
            'status' => 'visible',
        ]);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        $this->getJson("/api/mobile/catalog/books/{$book->id}/ratings")
            ->assertOk()
            ->assertJsonPath('data.my_rating', null);

        $this->getJson("/api/mobile/catalog/books/{$book->id}/comments")
            ->assertOk()
            ->assertJsonPath('data.0.body', 'Komentar publik');

        $commentId = \App\Models\BookComment::first()->id;

        $this->getJson("/api/mobile/comments/{$commentId}/replies")
            ->assertOk();
    }

    public function test_public_profile_is_readable_without_token(): void
    {
        $owner = $this->makeUser();
        $username = $this->usernameOf($owner);

        $this->getJson("/api/mobile/social/profiles/{$username}")
            ->assertOk()
            ->assertJsonPath('data.is_self', false)
            ->assertJsonPath('data.relationship.status', 'not_following');
    }

    public function test_guest_account_can_follow_even_without_membership_row(): void
    {
        $actor = $this->makeUser('guest');
        $target = $this->makeUser();
        $username = $this->usernameOf($target);

        $this->assertNull($actor->member);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson("/api/mobile/social/profiles/{$username}/follow")
            ->assertOk()
            ->assertJsonPath('data.status', 'following');

        $this->assertDatabaseHas('user_follows', [
            'follower_id' => $actor->id,
            'following_id' => $target->id,
        ]);
    }

    public function test_guest_account_cannot_create_list_or_rate(): void
    {
        $guest = $this->makeUser('guest');

        $this->withHeaders($this->apiHeaders($guest))
            ->getJson('/api/mobile/social/profile/me')
            ->assertOk()
            ->assertJsonPath('data.capabilities.can_create_list', false)
            ->assertJsonPath('data.capabilities.can_rate', false)
            ->assertJsonPath('data.capabilities.membership_status', 'guest');
    }

    public function test_remove_follower_only_works_for_target_owner(): void
    {
        $owner = $this->makeUser();
        $follower = $this->makeUser();
        $stranger = $this->makeUser();

        UserFollow::create([
            'follower_id' => $follower->id,
            'following_id' => $owner->id,
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($stranger))
            ->deleteJson("/api/mobile/social/profiles/me/followers/{$follower->id}")
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($owner))
            ->deleteJson("/api/mobile/social/profiles/me/followers/{$follower->id}")
            ->assertNoContent();
    }

    public function test_only_target_can_accept_or_reject_follow_request(): void
    {
        $requester = $this->makeUser();
        $target = $this->makeUser();
        $stranger = $this->makeUser();

        $request = FollowRequest::create([
            'requester_id' => $requester->id,
            'target_id' => $target->id,
            'status' => FollowRequest::STATUS_PENDING,
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($stranger))
            ->postJson("/api/mobile/social/follow-requests/{$request->id}/accept")
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($stranger))
            ->postJson("/api/mobile/social/follow-requests/{$request->id}/reject")
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($target))
            ->postJson("/api/mobile/social/follow-requests/{$request->id}/accept")
            ->assertOk();
    }

    public function test_only_requester_can_cancel_follow_request(): void
    {
        $requester = $this->makeUser();
        $target = $this->makeUser();

        $request = FollowRequest::create([
            'requester_id' => $requester->id,
            'target_id' => $target->id,
            'status' => FollowRequest::STATUS_PENDING,
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($target))
            ->deleteJson("/api/mobile/social/follow-requests/{$request->id}")
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($requester))
            ->deleteJson("/api/mobile/social/follow-requests/{$request->id}")
            ->assertNoContent();
    }

    public function test_block_hides_profile_and_related_endpoints(): void
    {
        $actor = $this->makeUser();
        $target = $this->makeUser();
        $username = $this->usernameOf($target);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/blocks', ['username' => $username])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($actor))
            ->getJson("/api/mobile/social/profiles/{$username}")
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($actor))
            ->getJson("/api/mobile/social/profiles/{$username}/relationship")
            ->assertNotFound();

        // Tetap tersembunyi setelah blokir dibuka dari sisi lain.
        $this->withHeaders($this->apiHeaders($target))
            ->getJson("/api/mobile/social/profiles/{$this->usernameOf($actor)}")
            ->assertNotFound();
    }

    public function test_blocking_self_is_rejected(): void
    {
        $actor = $this->makeUser();
        $username = $this->usernameOf($actor);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/blocks', ['username' => $username])
            ->assertStatus(422);
    }

    public function test_private_followers_list_is_forbidden_for_stranger(): void
    {
        $owner = $this->makeUser();
        $username = $this->usernameOf($owner);
        UserPrivacySettings::where('user_id', $owner->id)
            ->update(['followers_list_visibility' => 'private']);
        $stranger = $this->makeUser();

        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson("/api/mobile/social/profiles/{$username}/followers")
            ->assertStatus(403)
            ->assertJsonPath('code', 'forbidden_visibility');
    }

    public function test_followers_only_following_list_requires_follow(): void
    {
        $owner = $this->makeUser();
        $username = $this->usernameOf($owner);
        UserPrivacySettings::where('user_id', $owner->id)
            ->update(['following_list_visibility' => 'followers']);
        $stranger = $this->makeUser();
        $follower = $this->makeUser();

        UserFollow::create([
            'follower_id' => $follower->id,
            'following_id' => $owner->id,
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson("/api/mobile/social/profiles/{$username}/following")
            ->assertStatus(403);

        $this->withHeaders($this->apiHeaders($follower))
            ->getJson("/api/mobile/social/profiles/{$username}/following")
            ->assertOk();
    }

    public function test_private_profile_hides_tabs_from_stranger_but_not_follower(): void
    {
        $owner = $this->makeUser();
        $username = $this->usernameOf($owner);
        $owner->fresh()->socialProfile->update(['profile_visibility' => 'private']);

        $stranger = $this->makeUser();
        $follower = $this->makeUser();

        UserFollow::create([
            'follower_id' => $follower->id,
            'following_id' => $owner->id,
            'created_at' => now(),
        ]);

        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson("/api/mobile/social/profiles/{$username}")
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($follower))
            ->getJson("/api/mobile/social/profiles/{$username}")
            ->assertOk()
            ->assertJsonPath('data.tabs.overview', true);
    }

    public function test_blocked_user_cannot_follow_back_or_view_lists(): void
    {
        $actor = $this->makeUser();
        $target = $this->makeUser();
        $username = $this->usernameOf($target);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson('/api/mobile/social/blocks', ['username' => $username])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($target))
            ->postJson("/api/mobile/social/profiles/{$this->usernameOf($actor)}/follow")
            ->assertNotFound();

        $actorUsername = $this->usernameOf($actor);

        $this->withHeaders($this->apiHeaders($target))
            ->getJson("/api/mobile/social/profiles/{$actorUsername}/followers")
            ->assertNotFound();
    }

    public function test_mute_does_not_hide_content(): void
    {
        $viewer = $this->makeUser();
        $target = $this->makeUser();
        $username = $this->usernameOf($target);

        $this->withHeaders($this->apiHeaders($viewer))
            ->postJson('/api/mobile/social/mutes', ['username' => $username])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson("/api/mobile/social/profiles/{$username}")
            ->assertOk()
            ->assertJsonPath('data.relationship.muted', true);
    }
}
