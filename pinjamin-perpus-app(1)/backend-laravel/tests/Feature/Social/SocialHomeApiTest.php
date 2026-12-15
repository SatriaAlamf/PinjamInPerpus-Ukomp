<?php

namespace Tests\Feature\Social;

use App\Models\Book;
use App\Models\BookComment;
use App\Models\BookRating;
use App\Models\Category;
use App\Models\User;
use App\Models\UserBookEntry;
use App\Models\UserFollow;
use App\Models\UserPrivacySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SocialHomeApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Beranda Uji']);

        return Book::create([
            'title' => 'Buku Beranda '.random_int(1, 99999),
            'author' => 'Penulis Uji',
            'publisher' => 'Penerbit Uji',
            'publish_year' => 2024,
            'isbn' => 'BH-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    public function test_anonymous_gets_public_discovery_sections(): void
    {
        $book = $this->makeBook();
        $member = $this->makeMemberUser();

        BookRating::create([
            'book_id' => $book->id,
            'user_id' => $member->id,
            'rating' => 5.0,
        ]);

        // Agregat buku diisi RatingService pada alur nyata; simulasikan di sini.
        $book->forceFill(['rating_avg' => 5.0, 'rating_count' => 1])->save();

        BookComment::create([
            'book_id' => $book->id,
            'user_id' => $member->id,
            'body' => 'Buku ini seru sekali.',
            'status' => 'visible',
        ]);

        $response = $this->getJson('/api/mobile/social/home');

        $response->assertOk()
            ->assertJsonStructure([
                'data' => ['recommended', 'followed_activity', 'most_commented', 'top_rated', 'continue'],
            ]);

        $this->assertSame($book->id, $response->json('data.top_rated.0.id'));
        $this->assertSame($book->id, $response->json('data.most_commented.0.id'));
        $this->assertSame([], $response->json('data.followed_activity'));
    }

    public function test_followed_activity_shows_actions_of_followed_readers(): void
    {
        $viewer = $this->makeMemberUser();
        $this->usernameOf($viewer);
        $actor = $this->makeMemberUser();
        $this->usernameOf($actor);
        $book = $this->makeBook();

        UserFollow::create([
            'follower_id' => $viewer->id,
            'following_id' => $actor->id,
            'created_at' => now(),
        ]);

        // Privasi aktivitas actor: publik agar terlihat oleh viewer.
        UserPrivacySettings::updateOrCreate(
            ['user_id' => $actor->id],
            ['ratings_visibility' => 'public', 'collection_visibility' => 'public']
        );

        BookRating::create([
            'book_id' => $book->id,
            'user_id' => $actor->id,
            'rating' => 4.5,
        ]);

        UserBookEntry::create([
            'user_id' => $actor->id,
            'book_id' => $book->id,
            'status' => 'currently_reading',
        ]);

        $response = $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/home')
            ->assertOk();

        $response->dump();
        $activity = $response->json('data.followed_activity');
        $this->assertNotEmpty($activity);

        $verbs = array_column($activity, 'verb');
        $this->assertContains('rated', $verbs);
        $this->assertContains('reading_status', $verbs);
        $this->assertSame($actor->id, $activity[0]['actor']['id']);
    }

    public function test_private_actor_activity_is_hidden_from_non_followers(): void
    {
        $viewer = $this->makeMemberUser();
        $this->usernameOf($viewer);
        $actor = $this->makeMemberUser();
        $this->usernameOf($actor);
        $book = $this->makeBook();

        // Tanpa follow; privasi actor followers-only (default).
        BookRating::create([
            'book_id' => $book->id,
            'user_id' => $actor->id,
            'rating' => 4.0,
        ]);

        $response = $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/home')
            ->assertOk();

        $this->assertSame([], $response->json('data.followed_activity'));
    }

    public function test_search_returns_books_and_public_readers(): void
    {
        $book = $this->makeBook();
        $book->update(['title' => 'Sejarah Nusantara']);

        $reader = $this->makeMemberUser();
        app(\App\Services\Social\ProfileService::class)->ensureFor($reader)
            ->update(['username' => 'sejarahindonesia', 'display_name' => 'Pecinta Sejarah', 'profile_visibility' => 'public']);

        $response = $this->getJson('/api/mobile/catalog/search?q=sejarah')
            ->assertOk();
        $q = \App\Models\UserProfile::query()->where('profile_visibility', 'public')->where(function ($qq) { $qq->where('username', 'like', '%sejarah%')->orWhere('display_name', 'like', '%sejarah%'); })->whereHas('user', fn ($u) => $u->where('status', 'active'));

        $this->assertNotEmpty($response->json('data'));
        $this->assertSame($book->id, $response->json('data.0.id'));
        $this->assertSame('sejarahindonesia', $response->json('readers.0.username'));
    }
}
