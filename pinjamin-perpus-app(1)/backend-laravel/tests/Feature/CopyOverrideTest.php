<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyEvent;
use App\Models\Category;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CopyOverrideTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(string $slug, string $legacy): User
    {
        $user = User::create([
            'name' => 'Staff '.$slug,
            'email' => 'override-'.$slug.'-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeCopy(string $status = 'available'): BookCopy
    {
        $category = Category::firstOrCreate(['name' => 'Override Category']);

        $book = Book::create([
            'title' => 'Buku Override '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2026,
            'isbn' => 'OVR-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        return BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => $status,
        ]);
    }

    public function test_admin_can_apply_manual_correction_with_confirmation(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copy->id}/override", [
            'to_status' => 'maintenance',
            'condition' => 'damaged',
            'reason' => 'Koreksi hasil pemeriksaan fisik oleh admin',
            'confirm_code' => $copy->copy_code,
        ])->assertOk()->assertJsonPath('data.circulation_status', 'maintenance');

        $this->assertSame('damaged', $copy->fresh()->condition);
        $this->assertSame(1, BookCopyEvent::where('event_type', 'manual_correction')->count());
    }

    public function test_wrong_confirmation_code_is_rejected(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copy->id}/override", [
            'to_status' => 'maintenance',
            'reason' => 'Koreksi hasil pemeriksaan fisik oleh admin',
            'confirm_code' => 'PIP-EX-0000-0000',
        ])->assertStatus(422)->assertJsonPath('errors.code', 'CONFIRMATION_MISMATCH');

        $this->assertSame('available', $copy->fresh()->circulation_status);
    }

    public function test_short_reason_and_invalid_status_are_rejected(): void
    {
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copy->id}/override", [
            'to_status' => 'available',
            'reason' => 'salah',
            'confirm_code' => $copy->copy_code,
        ])->assertStatus(422);

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copy->id}/override", [
            'to_status' => 'reserved',
            'reason' => 'Mencoba status yang tidak ada',
            'confirm_code' => $copy->copy_code,
        ])->assertStatus(422);
    }

    public function test_kasir_and_book_manager_cannot_override(): void
    {
        $kasir = $this->makeStaff('kasir', 'petugas');
        $manager = $this->makeStaff('book_manager', 'staff');
        $copy = $this->makeCopy();

        foreach ([$kasir, $manager] as $actor) {
            $this->actingAs($actor, 'sanctum')->postJson("/api/copies/{$copy->id}/override", [
                'to_status' => 'maintenance',
                'reason' => 'Percobaan override tanpa izin admin',
                'confirm_code' => $copy->copy_code,
            ])->assertForbidden();
        }
    }
}
