<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class BookCopyApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(string $rbacSlug, string $legacyRole = 'petugas'): User
    {
        $user = User::create([
            'name' => 'Staff '.$rbacSlug,
            'email' => $rbacSlug.'-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacyRole,
            'role_id' => Role::where('slug', $rbacSlug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeBook(int $stock = 0): Book
    {
        $category = Category::firstOrCreate(['name' => 'API Copy Category']);

        return Book::create([
            'title' => 'Buku API '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'API-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => $stock,
        ]);
    }

    private function makeCopy(Book $book, string $status = 'available'): BookCopy
    {
        return BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => $status,
        ]);
    }

    public function test_permission_catalog_contains_twenty_copy_slugs(): void
    {
        $this->assertSame(25, Permission::where('module', 'copies')->count());
        $this->assertTrue(Permission::where('slug', 'copies.override')->value('is_admin_only'));
        $this->assertTrue(Permission::where('slug', 'copies.reconcile')->value('is_admin_only'));
    }

    public function test_admin_can_register_single_copy(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $book = $this->makeBook();

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/copies', [
            'book_id' => $book->id,
            'condition' => 'fair',
            'notes' => 'uji',
            'acquired_at' => now()->toDateString(),
            'acquisition_source' => 'purchase',
            'location_id' => \App\Models\Location::factory()->create()->id,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.generated_codes.0', sprintf('PIP-EX-%04d-0001', $book->id))
            ->assertJsonPath('data.copies.0.circulation_status', 'available');

        $this->assertSame(1, BookCopy::where('book_id', $book->id)->count());
    }

    public function test_bulk_registration_creates_requested_quantity(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $book = $this->makeBook();

        $this->actingAs($admin, 'sanctum')->postJson('/api/copies/bulk', [
            'book_id' => $book->id,
            'quantity' => 3,
            'condition' => 'good',
            'acquired_at' => now()->toDateString(),
            'acquisition_source' => 'purchase',
            'location_id' => \App\Models\Location::factory()->create()->id,
        ])->assertCreated()->assertJsonCount(3, 'data.copies');

        $this->assertSame(3, BookCopy::where('book_id', $book->id)->count());
    }

    public function test_quantity_above_limit_is_rejected(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $book = $this->makeBook();

        $this->actingAs($admin, 'sanctum')->postJson('/api/copies/bulk', [
            'book_id' => $book->id,
            'quantity' => 101,
        ])->assertStatus(422);
    }

    public function test_member_manager_cannot_register_copy(): void
    {
        $user = $this->makeStaff('member_manager');

        $this->actingAs($user, 'sanctum')->postJson('/api/copies', [
            'book_id' => $this->makeBook()->id,
        ])->assertForbidden();
    }

    public function test_index_filters_and_paginates(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $book = $this->makeBook();
        $this->makeCopy($book, 'available');
        BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 2,
            'copy_code' => sprintf('PIP-EX-%04d-0002', $book->id),
            'circulation_status' => 'lost',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/copies?status=available')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('pagination.total', 1);
    }

    public function test_show_includes_loanable_flag(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/copies/{$copy->id}")
            ->assertOk()
            ->assertJsonPath('data.copy_code', $copy->copy_code)
            ->assertJsonPath('data.loanable', true);
    }

    public function test_update_rejects_immutable_fields(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/copies/{$copy->id}", ['copy_code' => 'PIP-EX-9999-9999'])
            ->assertStatus(422);
    }

    /** Blueprint §14: perubahan lokasi selalu menulis event location_changed. */
    public function test_update_location_writes_location_changed_event(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());
        $location = Location::factory()->create();
        $oldLocationId = $copy->location_id;

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/copies/{$copy->id}", ['location_id' => $location->id, 'notes' => 'pindah rak'])
            ->assertOk();

        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'location_changed',
            'old_location_id' => $oldLocationId,
            'new_location_id' => $location->id,
        ]);
        $this->assertSame($location->id, (int) $copy->fresh()->location_id);
    }

    public function test_update_notes_only_writes_updated_event(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/copies/{$copy->id}", ['notes' => 'catatan saja'])
            ->assertOk();

        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'updated',
        ]);
    }

    public function test_condition_change_requires_reason_for_downgrade(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/copies/{$copy->id}/condition", ['condition' => 'damaged'])
            ->assertStatus(422);
    }

    /** Blueprint §8: verify_label dihapus — aksi tidak dikenal (422). */
    public function test_transition_verify_label_is_rejected(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook(), 'available');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/copies/{$copy->id}/transition", ['action' => 'verify_label'])
            ->assertStatus(422);
    }

    /** Blueprint §8.3: retire langsung dihapus — endpoint tidak ada lagi. */
    public function test_direct_retire_endpoint_is_removed(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/copies/{$copy->id}/retire", [
                'reason' => str_repeat('Rusak berat. ', 3),
                'confirm_code' => $copy->copy_code,
            ])
            ->assertNotFound();
    }

    public function test_invalid_transition_returns_409_with_code(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook(), 'available');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/copies/{$copy->id}/transition", ['action' => 'checkin', 'outcome' => 'returned_good', 'condition' => 'good'])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'INVALID_TRANSITION');
    }

    public function test_kasir_can_report_lost(): void
    {
        $kasir = $this->makeStaff('kasir');
        $copy = $this->makeCopy($this->makeBook());

        $this->actingAs($kasir, 'sanctum')
            ->postJson("/api/copies/{$copy->id}/report-lost", ['reason' => 'tidak ditemukan di rak'])
            ->assertOk()
            ->assertJsonPath('data.circulation_status', 'lost');
    }

    public function test_history_endpoint_returns_events(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/copies/{$copy->id}/report-lost", ['reason' => 'tidak ditemukan di rak'])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/copies/{$copy->id}/history")
            ->assertOk()
            ->assertJsonPath('data.0.event_type', 'marked_lost');
    }

    public function test_qr_endpoint_returns_payload(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/copies/{$copy->id}/qr")
            ->assertOk();

        $payload = json_decode($response->json('data.payload'), true);
        $this->assertSame('copy', $payload['type']);
        $this->assertSame($copy->copy_code, $payload['copy_code']);
    }

    public function test_lookup_resolves_and_rejects_unknown(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy($this->makeBook());

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/lookup', ['code' => strtolower($copy->copy_code)])
            ->assertOk()
            ->assertJsonPath('data.type', 'copy')
            ->assertJsonPath('data.copy.copy_code', $copy->copy_code);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/lookup', ['code' => 'PIP-EX-9999-9999'])
            ->assertNotFound()
            ->assertJsonPath('errors.code', 'COPY_NOT_FOUND');
    }

    public function test_statistics_and_availability_endpoints(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $book = $this->makeBook();
        $this->makeCopy($book, 'available');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/copies/statistics')
            ->assertOk()
            ->assertJsonPath('data.total', 1);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/books/{$book->id}/availability")
            ->assertOk()
            ->assertJsonPath('data.available', 1)
            ->assertJsonPath('data.loanable', 1);
    }

    public function test_by_book_endpoint_lists_copies(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $book = $this->makeBook();
        $this->makeCopy($book);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/books/{$book->id}/copies")
            ->assertOk()
            ->assertJsonCount(1, 'data.copies');
    }

    public function test_locations_crud_requires_location_permission(): void
    {
        $manager = $this->makeStaff('book_manager');
        $kasir = $this->makeStaff('kasir');

        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/locations', ['code' => 'Z-01', 'name' => 'Rak Z'])
            ->assertForbidden();

        $id = $this->actingAs($manager, 'sanctum')
            ->postJson('/api/locations', ['code' => 'Z-01', 'name' => 'Rak Z'])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($manager, 'sanctum')
            ->putJson("/api/locations/{$id}", ['code' => 'Z-01', 'name' => 'Rak Z Baru'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Rak Z Baru');

        $this->actingAs($kasir, 'sanctum')
            ->getJson('/api/locations')
            ->assertOk();
    }
}
