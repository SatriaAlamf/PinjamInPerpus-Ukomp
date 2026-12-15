<?php

namespace Tests\Feature\Social;

use App\Models\Book;
use App\Models\Category;
use App\Models\ReadingList;
use App\Models\User;
use App\Models\UserPrivacySettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReadingListApiTest extends TestCase
{
    use RefreshDatabase;
    use SocialTestHelpers;

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Daftar Sosial']);

        return Book::create([
            'title' => 'Buku Daftar '.random_int(1, 99999),
            'author' => 'Penulis Uji',
            'publisher' => 'Penerbit Uji',
            'publish_year' => 2024,
            'isbn' => 'RL-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 1,
        ]);
    }

    private function createList(User $owner, array $overrides = []): ReadingList
    {
        $response = $this->withHeaders($this->apiHeaders($owner))
            ->postJson('/api/mobile/social/lists', array_merge([
                'title' => 'Fiksi Indonesia Wajib Baca',
                'description' => 'Sepuluh buku pilihan.',
                'visibility' => 'public',
            ], $overrides));

        $response->assertCreated();

        return ReadingList::findOrFail($response->json('data.id'));
    }

    public function test_guest_cannot_create_list(): void
    {
        $guest = $this->makeUser('guest');

        $this->withHeaders($this->apiHeaders($guest))
            ->postJson('/api/mobile/social/lists', ['title' => 'Daftar Guest'])
            ->assertStatus(403)
            ->assertJsonPath('code', 'membership_required');
    }

    public function test_member_creates_list_with_default_visibility_from_privacy(): void
    {
        $member = $this->makeMemberUser();
        $this->usernameOf($member);

        UserPrivacySettings::where('user_id', $member->id)
            ->update(['lists_default_visibility' => 'followers']);

        $response = $this->withHeaders($this->apiHeaders($member))
            ->postJson('/api/mobile/social/lists', ['title' => 'Daftar Privat']);

        $response->assertCreated()
            ->assertJsonPath('data.visibility', 'followers')
            ->assertJsonPath('data.items_count', 0)
            ->assertJsonPath('data.is_owner', true);

        $this->assertNotEmpty($response->json('data.slug'));
    }

    public function test_title_validation(): void
    {
        $member = $this->makeMemberUser();

        $this->withHeaders($this->apiHeaders($member))
            ->postJson('/api/mobile/social/lists', ['title' => 'ab'])
            ->assertStatus(422);

        $this->withHeaders($this->apiHeaders($member))
            ->postJson('/api/mobile/social/lists', ['title' => str_repeat('a', 121)])
            ->assertStatus(422);
    }

    public function test_only_owner_can_update_or_delete(): void
    {
        $owner = $this->makeMemberUser();
        $stranger = $this->makeMemberUser();
        $list = $this->createList($owner);

        $this->withHeaders($this->apiHeaders($stranger))
            ->putJson("/api/mobile/social/lists/{$list->slug}", ['title' => 'Diambil alih'])
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($stranger))
            ->deleteJson("/api/mobile/social/lists/{$list->slug}")
            ->assertNotFound();

        $this->withHeaders($this->apiHeaders($owner))
            ->putJson("/api/mobile/social/lists/{$list->slug}", ['title' => 'Judul Baru'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Judul Baru');
    }

    public function test_add_books_skips_duplicates_and_tracks_count(): void
    {
        $member = $this->makeMemberUser();
        $list = $this->createList($member);
        $first = $this->makeBook();
        $second = $this->makeBook();

        $this->withHeaders($this->apiHeaders($member))
            ->postJson("/api/mobile/social/lists/{$list->slug}/books", [
                'book_ids' => [$first->id, $second->id, $first->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.added', 2)
            ->assertJsonPath('data.items_count', 2);

        $this->withHeaders($this->apiHeaders($member))
            ->postJson("/api/mobile/social/lists/{$list->slug}/books", [
                'book_ids' => [$first->id],
            ])
            ->assertOk()
            ->assertJsonPath('data.added', 0)
            ->assertJsonPath('data.skipped', [$first->id]);

        $this->withHeaders($this->apiHeaders($member))
            ->deleteJson("/api/mobile/social/lists/{$list->slug}/books/{$first->id}")
            ->assertOk()
            ->assertJsonPath('data.items_count', 1);
    }

    public function test_reorder_requires_exact_set_and_positions(): void
    {
        $member = $this->makeMemberUser();
        $list = $this->createList($member);
        $first = $this->makeBook();
        $second = $this->makeBook();

        $this->withHeaders($this->apiHeaders($member))
            ->postJson("/api/mobile/social/lists/{$list->slug}/books", [
                'book_ids' => [$first->id, $second->id],
            ])->assertOk();

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/lists/{$list->slug}/books/order", [
                'items' => [
                    ['book_id' => $first->id, 'position' => 0],
                ],
            ])
            ->assertStatus(422);

        $this->withHeaders($this->apiHeaders($member))
            ->putJson("/api/mobile/social/lists/{$list->slug}/books/order", [
                'items' => [
                    ['book_id' => $second->id, 'position' => 0],
                    ['book_id' => $first->id, 'position' => 1],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.items.0.book.id', $second->id)
            ->assertJsonPath('data.items.1.book.id', $first->id);
    }

    public function test_public_list_readable_without_token_private_is_not(): void
    {
        $owner = $this->makeMemberUser();
        $public = $this->createList($owner);
        $private = $this->createList($owner, ['title' => 'Daftar Rahasia', 'visibility' => 'private']);

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        $this->getJson("/api/mobile/social/lists/{$public->slug}")
            ->assertOk()
            ->assertJsonPath('data.is_owner', false)
            ->assertJsonPath('data.items', []);

        $this->getJson("/api/mobile/social/lists/{$private->slug}")
            ->assertNotFound();

        $stranger = $this->makeUser();
        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson("/api/mobile/social/lists/{$private->slug}")
            ->assertNotFound();
    }

    public function test_followers_visibility_requires_following_owner(): void
    {
        $owner = $this->makeMemberUser();
        $list = $this->createList($owner, ['visibility' => 'followers']);
        $stranger = $this->makeUser();

        $this->withHeaders($this->apiHeaders($stranger))
            ->getJson("/api/mobile/social/lists/{$list->slug}")
            ->assertNotFound();
    }

    public function test_discover_only_lists_public_from_public_profiles(): void
    {
        $owner = $this->makeMemberUser();
        $other = $this->makeMemberUser();
        $viewer = $this->makeMemberUser();

        $this->usernameOf($owner);
        $this->usernameOf($other);
        $this->usernameOf($viewer);

        $public = $this->createList($owner);
        $this->createList($owner, ['title' => 'Daftar Privat', 'visibility' => 'private']);
        $hiddenOwner = $this->createList($other);

        $other->fresh()->socialProfile->update(['profile_visibility' => 'private']);

        $response = $this->withHeaders($this->apiHeaders($viewer))
            ->getJson('/api/mobile/social/lists/discover');

        $response->assertOk();

        $ids = collect($response->json('data'))->pluck('id')->all();

        $this->assertContains($public->id, $ids);
        $this->assertNotContains($hiddenOwner->id, $ids);
        $this->assertCount(1, $ids);
    }

    public function test_delete_soft_deletes_list(): void
    {
        $owner = $this->makeMemberUser();
        $list = $this->createList($owner);

        $this->withHeaders($this->apiHeaders($owner))
            ->deleteJson("/api/mobile/social/lists/{$list->slug}")
            ->assertNoContent();

        $this->assertSoftDeleted('reading_lists', ['id' => $list->id]);
        $this->getJson("/api/mobile/social/lists/{$list->slug}")->assertNotFound();
    }

    public function test_cover_upload_stores_custom_cover(): void
    {
        Storage::fake('public');

        $owner = $this->makeMemberUser();
        $list = $this->createList($owner);
        $file = UploadedFile::fake()->image('cover.jpg', 600, 900);

        $this->withHeaders($this->apiHeaders($owner))
            ->post("/api/mobile/social/lists/{$list->slug}/cover", ['cover' => $file])
            ->assertOk()
            ->assertJsonPath('data.cover_mode', 'custom');

        $this->assertSame('custom', $list->fresh()->cover_mode);
        $this->assertNotNull($list->fresh()->cover_path);
    }
}
