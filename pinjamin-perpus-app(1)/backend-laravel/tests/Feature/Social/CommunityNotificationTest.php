<?php

namespace Tests\Feature\Social;

use App\Models\Book;
use App\Models\BookComment;
use App\Models\Category;
use App\Models\Notification;
use App\Models\ReadingList;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class CommunityNotificationTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
    }

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Notifikasi Sosial']);

        return Book::create([
            'title' => 'Buku Notifikasi '.random_int(1, 99999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'NT-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    public function test_follow_creates_user_level_notification(): void
    {
        $actor = $this->makeUser('guest');
        $target = $this->makeUser('guest');
        $username = $this->usernameOf($target);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson("/api/mobile/social/profiles/{$username}/follow")
            ->assertOk();

        $notification = Notification::where('event_type', 'COMMUNITY_FOLLOW')->first();

        $this->assertNotNull($notification);
        $this->assertSame($target->id, $notification->user_id);
        $this->assertSame('community', $notification->category);
        $this->assertSame('follow:'.$target->id, $notification->group_key);
        $this->assertStringContainsString('/profiles/', $notification->deep_link);
        $this->assertFalse((bool) $notification->is_read);
    }

    public function test_duplicate_follow_does_not_duplicate_notification(): void
    {
        $actor = $this->makeUser('guest');
        $target = $this->makeUser('guest');
        $username = $this->usernameOf($target);

        foreach ([1, 2] as $_) {
            $this->withHeaders($this->apiHeaders($actor))
                ->postJson("/api/mobile/social/profiles/{$username}/follow")
                ->assertOk();
        }

        $this->assertSame(1, Notification::where('event_type', 'COMMUNITY_FOLLOW')->count());
    }

    public function test_muted_actor_does_not_trigger_notification(): void
    {
        $actor = $this->makeUser('guest');
        $target = $this->makeUser('guest');
        $targetUsername = $this->usernameOf($target);
        $actorUsername = $this->usernameOf($actor);

        $this->withHeaders($this->apiHeaders($target))
            ->postJson('/api/mobile/social/mutes', ['username' => $actorUsername])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson("/api/mobile/social/profiles/{$targetUsername}/follow")
            ->assertOk();

        $this->assertSame(0, Notification::where('event_type', 'COMMUNITY_FOLLOW')->count());
    }

    public function test_category_preference_can_disable_community_notifications(): void
    {
        $actor = $this->makeUser('guest');
        $target = $this->makeUser('guest');
        $username = $this->usernameOf($target);

        $this->withHeaders($this->apiHeaders($target))
            ->putJson('/api/mobile/social/notification-preferences', [
                'categories' => ['community' => ['in_app' => false]],
            ])
            ->assertOk()
            ->assertJsonPath('data.categories.community.in_app', false)
            ->assertJsonPath('data.categories.system.in_app', true);

        $this->withHeaders($this->apiHeaders($actor))
            ->postJson("/api/mobile/social/profiles/{$username}/follow")
            ->assertOk();

        $this->assertSame(0, Notification::where('event_type', 'COMMUNITY_FOLLOW')->count());
    }

    public function test_reply_notifies_parent_author(): void
    {
        $author = $this->makeMemberUser();
        $replier = $this->makeMemberUser();
        $this->usernameOf($author);
        $this->usernameOf($replier);

        $book = $this->makeBook();

        $root = BookComment::create([
            'book_id' => $book->id,
            'user_id' => $author->id,
            'body' => 'Komentar induk',
            'status' => 'visible',
        ]);

        $this->withHeaders($this->apiHeaders($replier))
            ->postJson("/api/mobile/comments/{$root->id}/replies", ['body' => 'Balasan'])
            ->assertCreated();

        $notification = Notification::where('event_type', 'COMMENT_REPLY')->first();

        $this->assertNotNull($notification);
        $this->assertSame($author->id, $notification->user_id);
        $this->assertSame('comment:'.$root->id, $notification->group_key);
    }

    public function test_like_notifies_author_only_on_first_like(): void
    {
        $author = $this->makeMemberUser();
        $reader = $this->makeMemberUser();
        $this->usernameOf($author);
        $this->usernameOf($reader);

        $book = $this->makeBook();

        $comment = BookComment::create([
            'book_id' => $book->id,
            'user_id' => $author->id,
            'body' => 'Komentar',
            'status' => 'visible',
        ]);

        foreach ([1, 2] as $_) {
            $this->withHeaders($this->apiHeaders($reader))
                ->postJson("/api/mobile/comments/{$comment->id}/like")
                ->assertOk();
        }

        $this->assertSame(1, Notification::where('event_type', 'COMMENT_LIKE')->count());
    }

    public function test_unread_count_aggregates_by_category(): void
    {
        $user = $this->makeUser('guest');

        Notification::create([
            'user_id' => $user->id,
            'title' => 'A',
            'message' => 'a',
            'type' => 'community',
            'event_type' => 'COMMUNITY_FOLLOW',
            'category' => 'community',
            'idempotency_key' => 'test-community-1',
        ]);

        Notification::create([
            'user_id' => $user->id,
            'title' => 'B',
            'message' => 'b',
            'type' => 'system',
            'event_type' => 'SYSTEM',
            'category' => 'system',
            'idempotency_key' => 'test-system-1',
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/mobile/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.total', 2)
            ->assertJsonPath('data.community', 1)
            ->assertJsonPath('data.system', 1)
            ->assertJsonPath('data.library', 0);
    }

    public function test_index_filters_by_category(): void
    {
        $user = $this->makeUser('guest');

        Notification::create([
            'user_id' => $user->id,
            'title' => 'Komunitas',
            'message' => 'x',
            'type' => 'community',
            'event_type' => 'COMMUNITY_FOLLOW',
            'category' => 'community',
            'idempotency_key' => 'idx-community',
        ]);

        Notification::create([
            'user_id' => $user->id,
            'title' => 'Sistem',
            'message' => 'y',
            'type' => 'system',
            'event_type' => 'SYSTEM',
            'category' => 'system',
            'idempotency_key' => 'idx-system',
        ]);

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/mobile/notifications?category=community')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.category', 'community');
    }

    public function test_mark_read_requires_ownership(): void
    {
        $owner = $this->makeUser('guest');
        $stranger = $this->makeUser('guest');

        $notification = Notification::create([
            'user_id' => $owner->id,
            'title' => 'Milik orang',
            'message' => 'z',
            'type' => 'community',
            'event_type' => 'COMMUNITY_FOLLOW',
            'category' => 'community',
            'idempotency_key' => 'own-1',
        ]);

        $this->withHeaders($this->apiHeaders($stranger))
            ->postJson("/api/mobile/notifications/{$notification->id}/read")
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($owner))
            ->postJson("/api/mobile/notifications/{$notification->id}/read")
            ->assertOk()
            ->assertJsonPath('data.is_read', true);
    }

    public function test_preferences_endpoint_returns_defaults(): void
    {
        $user = $this->makeUser('guest');

        $this->withHeaders($this->apiHeaders($user))
            ->getJson('/api/mobile/social/notification-preferences')
            ->assertOk()
            ->assertJsonPath('data.categories.community.in_app', true)
            ->assertJsonPath('data.categories.community.email', false)
            ->assertJsonPath('data.categories.library.email', true)
            ->assertJsonPath('data.channels.in_app', true);
    }
}
