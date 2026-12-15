<?php

namespace Tests\Feature\Social;

use App\Models\Book;
use App\Models\BookRating;
use App\Models\Category;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\UserBookEntry;
use App\Models\UserPrivacySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tab profil (konsep §9): Buku Saya · Rating · Koleksi Saya.
 * Privasi diperiksa di server — konten privat tidak boleh bocor
 * meski URL dibuka langsung.
 */
class ProfileTabsApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Tab Profil']);

        return Book::create([
            'title' => 'Buku Tab '.random_int(1, 99999),
            'author' => 'Penulis Uji',
            'publisher' => 'Penerbit Uji',
            'publish_year' => 2024,
            'isbn' => 'PT-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    public function test_owner_can_read_own_collection_and_ratings_via_me(): void
    {
        $owner = $this->makeMemberUser();
        $this->usernameOf($owner);
        $book = $this->makeBook();

        UserBookEntry::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'status' => 'currently_reading',
            'is_favorite' => true,
        ]);

        BookRating::create([
            'book_id' => $book->id,
            'user_id' => $owner->id,
            'rating' => 4.5,
        ]);

        $this->withHeaders($this->apiHeaders($owner))
            ->getJson('/api/mobile/social/profiles/me/collection')
            ->assertOk()
            ->assertJsonPath('data.0.status', 'currently_reading')
            ->assertJsonPath('data.0.is_favorite', true)
            ->assertJsonPath('data.0.book.id', $book->id);

        $this->withHeaders($this->apiHeaders($owner))
            ->getJson('/api/mobile/social/profiles/me/ratings')
            ->assertOk()
            ->assertJsonPath('data.0.rating', 4.5)
            ->assertJsonPath('data.0.book.id', $book->id);
    }

    public function test_other_user_can_read_public_tabs(): void
    {
        $owner = $this->makeMemberUser();
        $this->usernameOf($owner);
        $viewer = $this->makeMemberUser();
        $book = $this->makeBook();

        UserPrivacySettings::updateOrCreate(
            ['user_id' => $owner->id],
            ['collection_visibility' => 'public', 'ratings_visibility' => 'public']
        );

        UserBookEntry::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'status' => 'read',
        ]);

        BookRating::create([
            'book_id' => $book->id,
            'user_id' => $owner->id,
            'rating' => 3.5,
        ]);

        $username = $this->usernameOf($owner);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson("/api/mobile/social/profiles/{$username}/collection")
            ->assertOk()
            ->assertJsonPath('data.0.book.id', $book->id);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson("/api/mobile/social/profiles/{$username}/ratings")
            ->assertOk()
            ->assertJsonPath('data.0.rating', 3.5);
    }

    public function test_blocked_pair_cannot_access_tabs_even_via_direct_url(): void
    {
        $owner = $this->makeMemberUser();
        $this->usernameOf($owner);
        $viewer = $this->makeMemberUser();
        $book = $this->makeBook();

        UserPrivacySettings::updateOrCreate(
            ['user_id' => $owner->id],
            ['collection_visibility' => 'public', 'ratings_visibility' => 'public']
        );

        UserBookEntry::create([
            'user_id' => $owner->id,
            'book_id' => $book->id,
            'status' => 'read',
        ]);

        BookRating::create([
            'book_id' => $book->id,
            'user_id' => $owner->id,
            'rating' => 4.0,
        ]);

        // Owner memblokir viewer — hubungan akses konten diputus dua arah.
        \App\Models\UserBlock::create(['blocker_id' => $owner->id, 'blocked_id' => $viewer->id]);

        $username = $this->usernameOf($owner);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson("/api/mobile/social/profiles/{$username}/collection")
            ->assertStatus(404);

        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson("/api/mobile/social/profiles/{$username}/ratings")
            ->assertStatus(404);
    }

    public function test_private_ratings_tab_is_blocked_for_others(): void
    {
        $owner = $this->makeMemberUser();
        $this->usernameOf($owner);
        $viewer = $this->makeMemberUser();
        $book = $this->makeBook();

        BookRating::create([
            'book_id' => $book->id,
            'user_id' => $owner->id,
            'rating' => 5.0,
        ]);

        UserPrivacySettings::updateOrCreate(
            ['user_id' => $owner->id],
            ['ratings_visibility' => 'private']
        );

        $username = $this->usernameOf($owner);

        // Pemilik tetap bisa melihat miliknya sendiri.
        $this->withHeaders($this->apiHeaders($owner))
            ->getJson("/api/mobile/social/profiles/{$username}/ratings")
            ->assertOk();

        // Pengguna lain diblokir di server (bukan hanya disembunyikan di UI).
        $this->withHeaders($this->apiHeaders($viewer))
            ->getJson("/api/mobile/social/profiles/{$username}/ratings")
            ->assertStatus(403);
    }
}
