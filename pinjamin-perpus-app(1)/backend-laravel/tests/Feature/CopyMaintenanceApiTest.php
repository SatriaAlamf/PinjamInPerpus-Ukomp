<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\CopyMaintenance;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CopyMaintenanceApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeStaff(string $slug = 'book_manager', string $legacy = 'staff'): User
    {
        $user = User::create([
            'name' => 'Staff '.$slug,
            'email' => $slug.'-mnt-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeCopy(string $status = 'available', string $condition = 'good'): BookCopy
    {
        $category = Category::firstOrCreate(['name' => 'Maintenance Category']);
        $book = Book::create([
            'title' => 'Buku Pemeliharaan '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'MNT-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        return BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => $status,
            'condition' => $condition,
        ]);
    }

    private function createCase(User $actor, BookCopy $copy, array $overrides = []): array
    {
        return $this->actingAs($actor, 'sanctum')->postJson('/api/maintenance', array_merge([
            'book_copy_id' => $copy->id,
            'severity' => 'moderate',
            'description' => 'Sampul lepas dan halaman longgar',
        ], $overrides))->assertCreated()->json('data');
    }

    public function test_create_case_moves_available_copy_to_maintenance(): void
    {
        $manager = $this->makeStaff();
        $copy = $this->makeCopy();

        $case = $this->createCase($manager, $copy);

        $this->assertSame('reported', $case['status']);
        $this->assertSame('maintenance', $copy->fresh()->circulation_status);
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'maintenance_opened',
        ]);
    }

    public function test_create_case_rejects_on_loan_copy(): void
    {
        $manager = $this->makeStaff();
        $copy = $this->makeCopy('on_loan');

        $this->actingAs($manager, 'sanctum')->postJson('/api/maintenance', [
            'book_copy_id' => $copy->id,
            'description' => 'Rusak saat dipinjam',
        ])->assertStatus(409)->assertJsonPath('errors.code', 'COPY_ON_LOAN');
    }

    public function test_create_case_for_copy_already_in_maintenance_does_not_duplicate_transition(): void
    {
        $manager = $this->makeStaff();
        $copy = $this->makeCopy('maintenance', 'damaged');

        $case = $this->createCase($manager, $copy, ['source' => 'return']);

        $this->assertSame('reported', $case['status']);
        $this->assertSame(
            0,
            \App\Models\BookCopyEvent::where('book_copy_id', $copy->id)->where('event_type', 'maintenance_opened')->count()
        );
    }

    /** Blueprint §10: submit → approve → start (alur approval). */
    public function test_advance_reported_to_approved_to_in_progress(): void
    {
        $manager = $this->makeStaff();
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy();
        $case = $this->createCase($manager, $copy);

        $this->actingAs($manager, 'sanctum')->postJson("/api/maintenance/{$case['id']}/submit", [
            'severity' => 'severe',
            'action' => 'repair_external',
            'estimated_cost' => 50000,
        ])->assertOk()->assertJsonPath('data.status', 'pending_approval');

        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve", [
            'note' => 'Disetujui vendor.',
        ])->assertOk()->assertJsonPath('data.status', 'approved');

        $this->actingAs($manager, 'sanctum')->putJson("/api/maintenance/{$case['id']}", [
            'action' => 'start',
        ])->assertOk()->assertJsonPath('data.status', 'in_progress');
    }

    /** Blueprint §10: start sebelum persetujuan ditolak. */
    public function test_start_before_approval_is_rejected(): void
    {
        $manager = $this->makeStaff();
        $copy = $this->makeCopy();
        $case = $this->createCase($manager, $copy);

        $this->actingAs($manager, 'sanctum')->putJson("/api/maintenance/{$case['id']}", [
            'action' => 'start',
        ])->assertStatus(409)->assertJsonPath('errors.code', 'INVALID_MAINTENANCE_TRANSITION');
    }

    public function test_complete_layak_returns_copy_to_available(): void
    {
        $manager = $this->makeStaff();
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy();
        $case = $this->createCase($manager, $copy);

        $this->actingAs($manager, 'sanctum')->postJson("/api/maintenance/{$case['id']}/submit", ['severity' => 'minor'])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve", ['note' => 'Disetujui.'])->assertOk();
        $this->actingAs($manager, 'sanctum')->putJson("/api/maintenance/{$case['id']}", ['action' => 'start'])->assertOk();

        $response = $this->actingAs($manager, 'sanctum')->postJson("/api/maintenance/{$case['id']}/complete", [
            'layak' => true,
            'condition' => 'good',
            'actual_cost' => 45000,
        ])->assertOk();

        $this->assertSame('completed', $response->json('data.case.status'));
        $this->assertSame('available', $copy->fresh()->circulation_status);
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'maintenance_completed',
        ]);
    }

    /** Blueprint §10/T-12: tidak layak → wajib pengajuan, bukan retire langsung. */
    public function test_complete_unrepairable_requires_retirement_request(): void
    {
        $manager = $this->makeStaff();
        $admin = $this->makeStaff('admin', 'admin');
        $copy = $this->makeCopy();
        $case = $this->createCase($manager, $copy, ['severity' => 'severe']);

        $this->actingAs($manager, 'sanctum')->postJson("/api/maintenance/{$case['id']}/submit", ['severity' => 'severe'])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve", ['note' => 'Disetujui.'])->assertOk();
        $this->actingAs($manager, 'sanctum')->putJson("/api/maintenance/{$case['id']}", ['action' => 'start'])->assertOk();

        $this->actingAs($manager, 'sanctum')->postJson("/api/maintenance/{$case['id']}/complete", [
            'layak' => false,
            'action' => 'retire',
            'notes' => 'Rusak berat dan tidak ekonomis diperbaiki',
        ])->assertStatus(409)->assertJsonPath('errors.code', 'RETIREMENT_APPROVAL_REQUIRED');

        // Eksemplar tetap di pemeliharaan — tidak ada retire langsung.
        $this->assertSame('maintenance', $copy->fresh()->circulation_status);
    }

    /** Blueprint §10: cancel hanya untuk kasus reported (salah lapor) → rejected. */
    public function test_cancel_requires_reason(): void
    {
        $manager = $this->makeStaff();
        $copy = $this->makeCopy();
        $case = $this->createCase($manager, $copy);

        $this->actingAs($manager, 'sanctum')->putJson("/api/maintenance/{$case['id']}", [
            'action' => 'cancel',
            'notes' => 'ok',
        ])->assertStatus(422)->assertJsonPath('errors.code', 'REASON_REQUIRED');

        $this->actingAs($manager, 'sanctum')->putJson("/api/maintenance/{$case['id']}", [
            'action' => 'cancel',
            'notes' => 'Salah input kasus',
        ])->assertOk()->assertJsonPath('data.status', 'rejected');
    }

    public function test_kasir_can_view_and_report_but_not_manage(): void
    {
        $kasir = $this->makeStaff('kasir', 'petugas');
        $copy = $this->makeCopy();

        $this->actingAs($kasir, 'sanctum')->getJson('/api/maintenance')->assertOk();

        // Blueprint §11: kasir memegang copies.maintenance.report —
        // boleh melaporkan kerusakan, tidak boleh mengelola kasus.
        $this->actingAs($kasir, 'sanctum')->postJson('/api/maintenance', [
            'book_copy_id' => $copy->id,
            'description' => 'Sampul rusak terlihat saat transaksi.',
        ])->assertStatus(201);

        $caseId = CopyMaintenance::query()->where('book_copy_id', $copy->id)->value('id');

        $this->actingAs($kasir, 'sanctum')
            ->putJson("/api/maintenance/{$caseId}", [
                'action' => 'assess',
                'severity' => 'minor',
            ])
            ->assertForbidden();
    }

    public function test_index_filters_by_status(): void
    {
        $manager = $this->makeStaff();
        $copyA = $this->makeCopy();
        $copyB = $this->makeCopy('maintenance', 'poor');

        $this->createCase($manager, $copyA);
        $this->createCase($manager, $copyB);

        $this->actingAs($manager, 'sanctum')
            ->getJson('/api/maintenance?status=reported')
            ->assertOk()
            ->assertJsonPath('pagination.total', 2);

        $this->assertSame(2, CopyMaintenance::count());
    }
}
