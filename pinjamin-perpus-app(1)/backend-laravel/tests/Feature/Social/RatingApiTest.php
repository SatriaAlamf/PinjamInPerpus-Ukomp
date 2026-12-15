<?php

namespace Tests\Feature\Social;

use App\Models\Book;
use App\Models\BookRating;
use App\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class RatingApiTest extends TestCase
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
        $category = Category::firstOrCreate(['name' => 'Rating Sosial']);

        return Book::create([
            'title' => 'Buku Rating '.random_int(1, 99999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'RT-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    public function test_summary_is_public_and_defaults_to_zero(): void
    {
        $book = $this->makeBook();

        $response = $this->getJson("/api/mobile/catalog/books/{$book->id}/ratings");

        $response->assertOk()
            ->assertJsonPath('data.average_rating', 0)
            ->assertJsonPath('data.ratings_count', 0)
            ->assertJsonPath('data.my_rating', null)
            ->assertJsonPath('data.can_rate', false);

        $this->assertSame(0, $response->json('data')['distribution']['5.0']);
    }

    public function test_guest_cannot_rate(): void
    {
        $guest = $this->makeUser('guest');
        $book = $this->makeBook();

        $this->withHeaders($this->apiHeaders($guest))
            ->putJson("/api/mobile/ratings/{$book->id}", ['rating' => 4.5])
            ->assertStatus(403)
            ->assertJsonPath('code', 'membership_required');
    }

    public function test_member_can_rate_and_aggregate_updates(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();

        $response = $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/ratings/{$book->id}", ['rating' => 4.5]);

        $response->assertOk()
            ->assertJsonPath('data.my_rating', 4.5)
            ->assertJsonPath('data.average_rating', 4.5)
            ->assertJsonPath('data.ratings_count', 1);

        $this->assertSame(1, $response->json('data')['distribution']['4.5']);

        $this->assertSame(4.5, (float) $book->fresh()->rating_avg);
        $this->assertSame(1, (int) $book->fresh()->rating_count);

        $updated = $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/ratings/{$book->id}", ['rating' => 3.0]);

        $updated->assertOk();
        $this->assertEquals(3.0, $updated->json('data')['my_rating']);

        $this->assertSame(1, BookRating::count());
    }

    public function test_rating_must_be_half_step_and_in_range(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();

        foreach ([4.3, 0.4, 5.5, -1] as $invalid) {
            $this->withHeaders($this->apiHeaders($member))
                ->putJson("/api/mobile/ratings/{$book->id}", ['rating' => $invalid])
                ->assertStatus(422);
        }

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/ratings/{$book->id}", ['rating' => 0.5])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/ratings/{$book->id}", ['rating' => 5])
            ->assertOk();
    }

    public function test_delete_rating_is_idempotent_and_resets_aggregate(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/ratings/{$book->id}", ['rating' => 4.0])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($member))
            ->deleteJson("/api/mobile/ratings/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.my_rating', null)
            ->assertJsonPath('data.ratings_count', 0);

        $this->withHeaders($this->apiHeaders($member))
            ->deleteJson("/api/mobile/ratings/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.ratings_count', 0);

        $this->assertSame(0.0, (float) $book->fresh()->rating_avg);
    }

    public function test_my_rating_comments_summary(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();

        $this->withHeaders($this->apiHeaders($member))
            ->getJson("/api/mobile/books/{$book->id}/my-rating-comments")
            ->assertOk()
            ->assertJsonPath('data.my_rating', null)
            ->assertJsonPath('data.can_rate', true)
            ->assertJsonPath('data.my_comment_count', 0)
            ->assertJsonPath('data.rating_eligible', true);

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/ratings/{$book->id}", ['rating' => 2.5])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($member))
            ->getJson("/api/mobile/books/{$book->id}/my-rating-comments")
            ->assertOk()
            ->assertJsonPath('data.my_rating', 2.5);
    }
}
