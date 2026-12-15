<?php

namespace Tests\Feature\Social;

use App\Models\Book;
use App\Models\BookComment;
use App\Models\Category;
use App\Models\CommentLike;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\BookRating;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class CommentApiTest extends TestCase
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
        $category = Category::firstOrCreate(['name' => 'Komentar Sosial']);

        return Book::create([
            'title' => 'Buku Komentar '.random_int(1, 99999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'KM-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    private function makeComment(User $user, Book $book, string $body = 'Komentar uji', array $overrides = []): BookComment
    {
        return BookComment::create(array_merge([
            'book_id' => $book->id,
            'user_id' => $user->id,
            'body' => $body,
            'is_spoiler' => false,
            'status' => BookComment::STATUS_VISIBLE,
        ], $overrides));
    }

    public function test_commenter_badge_rating_refers_to_this_book_only(): void
    {
        $bookA = $this->makeBook();
        $bookB = $this->makeBook();
        $author = $this->makeMemberUser();
        $this->usernameOf($author);

        // Penulis menilai buku A 5,0 dan buku B 2,0.
        BookRating::create(['book_id' => $bookA->id, 'user_id' => $author->id, 'rating' => 5.0]);
        BookRating::create(['book_id' => $bookB->id, 'user_id' => $author->id, 'rating' => 2.0]);

        $this->makeComment($author, $bookA, 'Komentar di buku A');
        $this->makeComment($author, $bookB, 'Komentar di buku B');

        // Badge di buku A = 5,0 (bukan rata-rata 3,5 dari semua rating penulis).
        $responseA = $this->getJson("/api/mobile/catalog/books/{$bookA->id}/comments");
        $responseA->assertOk();
        $this->assertSame(5.0, (float) $responseA->json('data.0.author.badge_rating'));

        // Badge di buku B = 2,0.
        $responseB = $this->getJson("/api/mobile/catalog/books/{$bookB->id}/comments");
        $responseB->assertOk();
        $this->assertSame(2.0, (float) $responseB->json('data.0.author.badge_rating'));
    }

    public function test_public_list_shows_visible_comments_with_author_and_preview(): void
    {
        $book = $this->makeBook();
        $author = $this->makeMemberUser();
        $this->usernameOf($author);
        $comment = $this->makeComment($author, $book, 'Buku ini luar biasa');
        $this->makeComment($author, $book, 'Balasan', ['parent_id' => $comment->id]);
        $comment->forceFill(['replies_count' => 1])->save();

        $response = $this->getJson("/api/mobile/catalog/books/{$book->id}/comments");

        $response->assertOk()
            ->assertJsonPath('data.0.id', $comment->id)
            ->assertJsonPath('data.0.body', 'Buku ini luar biasa')
            ->assertJsonPath('data.0.liked_by_me', false)
            ->assertJsonPath('data.0.is_mine', false)
            ->assertJsonPath('meta.sort', 'recent');

        $this->assertSame(1, $response->json('data')[0]['replies_count']);
        $this->assertCount(1, $response->json('data')[0]['replies_preview']);
        $this->assertNotNull($response->json('data')[0]['author']['username']);
    }

    public function test_guest_cannot_post_comment(): void
    {
        $guest = $this->makeUser('guest');
        $book = $this->makeBook();

        $this->withHeaders($this->apiHeaders($guest))
            ->postJson("/api/mobile/catalog/books/{$book->id}/comments", ['body' => 'Halo'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'membership_required');
    }

    public function test_member_post_strips_html_and_hides_blocked_comments(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();

        $response = $this->withHeaders($this->apiHeaders($member))
            ->postJson("/api/mobile/catalog/books/{$book->id}/comments", [
                'body' => '<script>alert(1)</script>Komentar <b>bagus</b>',
                'is_spoiler' => true,
            ]);

        $response->assertCreated()
            ->assertJsonPath('data.is_spoiler', true)
            ->assertJsonPath('data.is_mine', true);

        $body = $response->json('data')['body'];
        $this->assertStringNotContainsString('<script>', $body);
        $this->assertStringNotContainsString('<b>', $body);
        $this->assertStringContainsString('Komentar bagus', $body);

        // Komentar dari pengguna yang diblokir tidak tampil.
        $other = $this->makeUser();
        $this->makeComment($other, $book, 'Komentar orang lain');

        UserBlock::create([
            'blocker_id' => $member->id,
            'blocked_id' => $other->id,
            'created_at' => now(),
        ]);

        $list = $this->withHeaders($this->apiHeaders($member))
            ->getJson("/api/mobile/catalog/books/{$book->id}/comments")
            ->assertOk();

        $bodies = collect($list->json('data'))->pluck('body')->all();
        $this->assertNotContains('Komentar orang lain', $bodies);
    }

    public function test_reply_depth_is_limited_to_one(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();
        $root = $this->makeComment($member, $book, 'Induk');

        $reply = $this->withHeaders($this->apiHeaders($member))
            ->postJson("/api/mobile/comments/{$root->id}/replies", ['body' => 'Balasan'])
            ->assertCreated();

        $this->assertSame(1, (int) $root->fresh()->replies_count);

        $this->withHeaders($this->apiHeaders($member))
            ->postJson("/api/mobile/comments/{$reply->json('data.id')}/replies", ['body' => 'Balasan dua'])
            ->assertStatus(422);
    }

    public function test_only_owner_can_edit_and_edited_at_is_set(): void
    {
        $owner = $this->makeMemberUser();
        $stranger = $this->makeMemberUser();
        $book = $this->makeBook();
        $comment = $this->makeComment($owner, $book);

        $this->withHeaders($this->apiHeaders($stranger))
            ->patchJson("/api/mobile/comments/{$comment->id}", ['body' => 'Diubah orang'])
            ->assertStatus(403);

        $this->withHeaders($this->apiHeaders($owner))
            ->patchJson("/api/mobile/comments/{$comment->id}", ['body' => 'Diubah pemilik'])
            ->assertOk()
            ->assertJsonPath('data.body', 'Diubah pemilik');

        $this->assertNotNull($comment->fresh()->edited_at);
    }

    public function test_delete_returns_tombstone_when_replies_exist(): void
    {
        $owner = $this->makeMemberUser();
        $book = $this->makeBook();
        $root = $this->makeComment($owner, $book, 'Induk');
        $this->makeComment($owner, $book, 'Balasan', ['parent_id' => $root->id]);

        $this->withHeaders($this->apiHeaders($owner))
            ->deleteJson("/api/mobile/comments/{$root->id}")
            ->assertOk()
            ->assertJsonPath('data.tombstone', true);

        $this->assertSoftDeleted('book_comments', ['id' => $root->id]);

        $second = $this->makeComment($owner, $book, 'Tanpa balasan');

        $this->withHeaders($this->apiHeaders($owner))
            ->deleteJson("/api/mobile/comments/{$second->id}")
            ->assertNoContent();
    }

    public function test_like_and_unlike_are_idempotent(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();
        $comment = $this->makeComment($member, $book);

        $this->withHeaders($this->apiHeaders($member))
            ->postJson("/api/mobile/comments/{$comment->id}/like")
            ->assertOk()
            ->assertJsonPath('data.liked', true)
            ->assertJsonPath('data.liked_count', 1);

        $this->withHeaders($this->apiHeaders($member))
            ->postJson("/api/mobile/comments/{$comment->id}/like")
            ->assertOk()
            ->assertJsonPath('data.liked_count', 1);

        $this->assertSame(1, CommentLike::count());

        $this->withHeaders($this->apiHeaders($member))
            ->deleteJson("/api/mobile/comments/{$comment->id}/like")
            ->assertOk()
            ->assertJsonPath('data.liked', false)
            ->assertJsonPath('data.liked_count', 0);
    }

    public function test_hidden_comment_only_visible_to_author(): void
    {
        $author = $this->makeMemberUser();
        $stranger = $this->makeUser();
        $book = $this->makeBook();

        $hidden = $this->makeComment($author, $book, 'Disembunyikan', [
            'status' => BookComment::STATUS_HIDDEN,
        ]);

        $this->getJson("/api/mobile/catalog/books/{$book->id}/comments")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson("/api/mobile/catalog/books/{$book->id}/comments")
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->withHeaders($this->apiHeaders($author))
            ->getJson("/api/mobile/catalog/books/{$book->id}/comments")
            ->assertOk()
            ->assertJsonPath('data.0.id', $hidden->id)
            ->assertJsonPath('data.0.status', 'hidden');
    }

    public function test_sort_top_orders_by_likes(): void
    {
        $book = $this->makeBook();
        $author = $this->makeMemberUser();

        $recent = $this->makeComment($author, $book, 'Terbaru', ['created_at' => now()]);
        $popular = $this->makeComment($author, $book, 'Populer', ['created_at' => now()->subDay()]);
        $popular->forceFill(['liked_count' => 5])->save();

        $response = $this->getJson("/api/mobile/catalog/books/{$book->id}/comments?sort=top")
            ->assertOk();

        $this->assertSame($popular->id, $response->json('data')[0]['id']);
        $this->assertSame('top', $response->json('meta.sort'));
    }
}
