<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CopyReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(string $slug = 'admin', string $legacy = 'admin'): User
    {
        $user = User::create([
            'name' => 'Staff '.$slug,
            'email' => $slug.'-rec-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeBookWithCopies(int $copies = 2): Book
    {
        $category = Category::firstOrCreate(['name' => 'Reconciliation Category']);
        $book = Book::create([
            'title' => 'Buku Rekonsiliasi '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'REC-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        for ($i = 1; $i <= $copies; $i++) {
            BookCopy::factory()->available()->create([
                'book_id' => $book->id,
                'copy_seq' => $i,
                'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $i),
            ]);
        }

        return $book;
    }

    public function test_drift_detects_stock_above_copies(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBookWithCopies(2);
        Book::query()->whereKey($book->id)->update(['stock' => 5]);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/copies/reconciliation')
            ->assertOk();

        $row = collect($response->json('data'))->firstWhere('book_id', $book->id);
        $this->assertNotNull($row);
        $this->assertSame(5, (int) $row['stock']);
        $this->assertSame(2, (int) $row['copies_active']);
        $this->assertSame(1, $response->json('meta.summary.over'));
    }

    /** Blueprint D-Q2: aksi apply dihapus — endpoint tidak ada lagi (404). */
    public function test_apply_endpoint_is_removed(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBookWithCopies(2);
        Book::query()->whereKey($book->id)->update(['stock' => 7]);

        $this->actingAs($admin, 'sanctum')->postJson('/api/copies/reconciliation/apply', [
            'book_id' => $book->id,
            'action' => 'sync_cache',
            'reason' => 'koreksi cache setelah stock opname',
        ])->assertNotFound();

        // Data tidak berubah — rekonsiliasi read-only.
        $this->assertSame(7, (int) $book->fresh()->stock);
    }

    public function test_activity_endpoint_lists_events(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBookWithCopies(1);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/copies/activity')
            ->assertOk()
            ->assertJsonStructure(['data', 'pagination']);
    }
}
