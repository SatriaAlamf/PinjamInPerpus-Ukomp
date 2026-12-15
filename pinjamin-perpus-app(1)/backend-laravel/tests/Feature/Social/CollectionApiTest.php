<?php

namespace Tests\Feature\Social;

use App\Models\Book;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CollectionApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Koleksi Sosial']);

        return Book::create([
            'title' => 'Buku '.random_int(1, 99999),
            'author' => 'Penulis Uji',
            'publisher' => 'Penerbit Uji',
            'publish_year' => 2024,
            'isbn' => 'KO-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    public function test_guest_cannot_write_collection(): void
    {
        $guest = $this->makeUser('guest');
        $book = $this->makeBook();

        $this->withHeaders($this->apiHeaders($guest))
            ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => 'read'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'membership_required');
    }

    public function test_member_can_upsert_and_stats_update(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();

        $response = $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$book->id}", [
                'status' => 'currently_reading',
                'is_favorite' => true,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.entry.status', 'currently_reading')
            ->assertJsonPath('data.entry.is_favorite', true)
            ->assertJsonPath('data.stats.currently_reading', 1)
            ->assertJsonPath('data.stats.favorites', 1);

        $this->assertDatabaseHas('user_book_entries', [
            'user_id' => $member->id,
            'book_id' => $book->id,
            'status' => 'currently_reading',
            'is_favorite' => true,
        ]);
    }

    public function test_status_read_sets_finished_at_and_books_read_counter(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => 'currently_reading'])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => 'read'])
            ->assertOk()
            ->assertJsonPath('data.entry.status', 'read');

        $entry = \App\Models\UserBookEntry::first();
        $this->assertNotNull($entry->finished_at);
        $this->assertSame(1, (int) $member->fresh()->socialProfile->books_read_count);

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => 'paused'])
            ->assertOk();

        $this->assertNull($entry->fresh()->finished_at);
        $this->assertSame(0, (int) $member->fresh()->socialProfile->books_read_count);
    }

    public function test_upsert_is_idempotent_and_validates_status(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();

        foreach ([1, 2] as $_) {
            $this->withHeaders($this->apiHeaders($member))
                ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => 'want_to_read'])
                ->assertOk();
        }

        $this->assertSame(1, \App\Models\UserBookEntry::count());

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => 'reading'])
            ->assertStatus(422);
    }

    public function test_index_filters_by_status_and_favorite(): void
    {
        $member = $this->makeMemberUser();
        $first = $this->makeBook();
        $second = $this->makeBook();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$first->id}", [
                'status' => 'read',
                'is_favorite' => true,
            ])->assertOk();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$second->id}", [
                'status' => 'want_to_read',
            ])->assertOk();

        $this->withHeaders($this->apiHeaders($member))
            ->getJson('/api/mobile/social/collection?status=read')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.book.id', $first->id)
            ->assertJsonPath('meta.status', 'read');

        $this->withHeaders($this->apiHeaders($member))
            ->getJson('/api/mobile/social/collection?favorite=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.book.id', $first->id);

        $this->withHeaders($this->apiHeaders($member))
            ->getJson('/api/mobile/social/collection?status=selesai')
            ->assertStatus(422);
    }

    public function test_stats_endpoint_counts_each_status(): void
    {
        $member = $this->makeMemberUser();

        $statuses = ['read', 'read', 'currently_reading', 'paused', 'did_not_finish'];

        foreach ($statuses as $status) {
            $book = $this->makeBook();

            $this->withHeaders($this->apiHeaders($member))
                ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => $status])
                ->assertOk();
        }

        $this->withHeaders($this->apiHeaders($member))
            ->getJson('/api/mobile/social/collection/stats')
            ->assertOk()
            ->assertJsonPath('data.read', 2)
            ->assertJsonPath('data.currently_reading', 1)
            ->assertJsonPath('data.paused', 1)
            ->assertJsonPath('data.did_not_finish', 1)
            ->assertJsonPath('data.total', 5);
    }

    public function test_delete_is_idempotent(): void
    {
        $member = $this->makeMemberUser();
        $book = $this->makeBook();
        $other = $this->makeBook();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => 'read'])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($member))
            ->deleteJson("/api/mobile/social/collection/{$book->id}")
            ->assertNoContent();

        $this->withHeaders($this->apiHeaders($member))
            ->deleteJson("/api/mobile/social/collection/{$book->id}")
            ->assertNoContent();

        $this->withHeaders($this->apiHeaders($member))
            ->deleteJson("/api/mobile/social/collection/{$other->id}")
            ->assertNoContent();

        $this->assertSame(0, \App\Models\UserBookEntry::count());
    }

    public function test_collection_of_other_user_is_not_visible(): void
    {
        $member = $this->makeMemberUser();
        $stranger = $this->makeMemberUser();
        $book = $this->makeBook();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/collection/{$book->id}", ['status' => 'read'])
            ->assertOk();

        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson('/api/mobile/social/collection')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
