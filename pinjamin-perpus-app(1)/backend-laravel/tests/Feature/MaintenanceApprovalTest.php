<?php

namespace Tests\Feature;

use App\Models\BookCopy;
use App\Models\CopyMaintenance;
use App\Models\Role;
use App\Models\StaffNotification;
use App\Models\User;
use App\Services\Circulation\MaintenanceService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Blueprint Eksemplar v1.0 — Fase 5: pemeliharaan + approval Admin (K-4).
 *
 * Alur: reported → pending_approval → approved|rejected → in_progress →
 * completed | pending_retirement → retired. book_manager TIDAK dapat
 * me-retire langsung; retire & approval hanya Admin.
 */
class MaintenanceApprovalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['copies.blueprint_v2' => true]);
    }

    private function makeStaff(string $slug = 'admin'): User
    {
        $user = User::create([
            'name' => 'Staf Maint '.$slug.' '.random_int(1, 9999),
            'email' => 'maint-'.$slug.'-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            // Kolom legacy `role` menandai staf; otorisasi memakai RBAC role_id.
            'role' => 'admin',
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        \App\Models\Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMaintenanceCopy(): BookCopy
    {
        $book = \App\Models\Book::create([
            'title' => 'Buku Pemeliharaan '.random_int(1, 999999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'MNT-'.random_int(100000, 999999),
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Pemeliharaan Test'])->id,
            'stock' => 0,
        ]);

        return \App\Models\BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => 'maintenance',
            'condition' => 'damaged',
        ]);
    }

    private function makeCase(BookCopy $copy, User $creator): CopyMaintenance
    {
        return app(MaintenanceService::class)->create([
            'book_copy_id' => $copy->id,
            'description' => 'Sampul sobek dan halaman lepas.',
            'source' => 'manual',
        ], $creator);
    }

    // ---------------------------------------------------------------
    // Alur bahagia: reported → submit → approve → start → complete
    // ---------------------------------------------------------------

    public function test_full_approval_flow_returns_copy_to_available(): void
    {
        $manager = $this->makeStaff('book_manager');
        $admin = $this->makeStaff('admin');
        $copy = $this->makeMaintenanceCopy();
        $case = $this->makeCase($copy, $manager);

        // 1. Petugas menyelesaikan pemeriksaan awal + mengajukan.
        $case = app(MaintenanceService::class)->submitForApproval($case, [
            'severity' => 'moderate',
            'action' => 'repair_internal',
            'estimated_cost' => 15000,
        ], $manager);
        $this->assertSame('pending_approval', $case->status);
        $this->assertSame('pending_approval', $case->approval_status);

        // 2. Admin menyetujui.
        $case = app(MaintenanceService::class)->approve($case, 'Setuju, perbaiki internal.', $admin);
        $this->assertSame('approved', $case->status);
        $this->assertSame('approved', $case->approval_status);
        $this->assertSame($admin->id, $case->approved_by);

        // 3. Petugas mulai mengerjakan.
        $case = app(MaintenanceService::class)->start($case, [], $manager);
        $this->assertSame('in_progress', $case->status);

        // 4. Selesai — layak dengan kondisi akhir.
        $result = app(MaintenanceService::class)->complete($case, [
            'layak' => true,
            'condition' => 'good',
        ], $manager);

        $this->assertSame('completed', $result['case']->status);
        $this->assertSame('available', $result['copy']->circulation_status);
        $this->assertSame('good', $result['copy']->condition);
    }

    // ---------------------------------------------------------------
    // Dua lapis permission (§15)
    // ---------------------------------------------------------------

    public function test_book_manager_cannot_approve_repair(): void
    {
        $manager = $this->makeStaff('book_manager');
        $copy = $this->makeMaintenanceCopy();
        $case = $this->makeCase($copy, $manager);
        app(MaintenanceService::class)->submitForApproval($case, ['severity' => 'minor'], $manager);

        $this->actingAs($manager, 'sanctum')
            ->postJson("/api/maintenance/{$case->id}/approve", ['note' => 'ya'])
            ->assertStatus(403);

        $this->assertSame('pending_approval', $case->fresh()->status);
    }

    public function test_book_manager_cannot_retire_directly(): void
    {
        // Kriteria §20.D: book_manager tidak bisa retire langsung.
        $manager = $this->makeStaff('book_manager');
        $copy = $this->makeMaintenanceCopy();
        $case = $this->makeCase($copy, $manager);

        app(MaintenanceService::class)->submitForApproval($case, ['severity' => 'severe'], $manager);
        $case = app(MaintenanceService::class)->approve($case, 'Disetujui.', $this->makeStaff('admin'));
        app(MaintenanceService::class)->start($case, [], $manager);

        // complete layak=false → ditolak, wajib lewat pengajuan.
        $this->actingAs($manager, 'sanctum')
            ->postJson("/api/maintenance/{$case->id}/complete", [
                'layak' => false,
                'action' => 'retire',
                'notes' => 'Tidak dapat diperbaiki.',
            ])
            ->assertStatus(409)
            ->assertJsonPath('errors.code', 'RETIREMENT_APPROVAL_REQUIRED');

        $this->assertSame('maintenance', $copy->fresh()->circulation_status);
    }

    public function test_kasir_can_report_but_not_work(): void
    {
        $kasir = $this->makeStaff('kasir');
        $copy = $this->makeMaintenanceCopy();

        // Kasir boleh melaporkan kerusakan (§11).
        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/maintenance', [
                'book_copy_id' => $copy->id,
                'description' => 'Sampul rusak terlihat saat sirkulasi.',
            ])
            ->assertStatus(201);

        $case = CopyMaintenance::query()->where('book_copy_id', $copy->id)->firstOrFail();
        $this->assertSame('reported', $case->status);

        // …tetapi tidak boleh mengajukan/mengerjakan.
        $this->actingAs($kasir, 'sanctum')
            ->postJson("/api/maintenance/{$case->id}/submit", ['severity' => 'minor'])
            ->assertStatus(403);
    }

    // ---------------------------------------------------------------
    // Pengeluaran (retire) via approval
    // ---------------------------------------------------------------

    public function test_retirement_request_and_approval_retires_copy(): void
    {
        $manager = $this->makeStaff('book_manager');
        $admin = $this->makeStaff('admin');
        $copy = $this->makeMaintenanceCopy();
        $case = $this->makeCase($copy, $manager);

        $service = app(MaintenanceService::class);
        $case = $service->submitForApproval($case, ['severity' => 'severe'], $manager);
        $case = $service->approve($case, 'Disetujui.', $admin);
        $case = $service->start($case, [], $manager);

        // T-12: tidak layak → pengajuan, eksemplar tetap maintenance.
        $case = $service->requestRetirement($case, [
            'notes' => 'Halaman rusak parah, tidak layak perbaiki.',
        ], $manager);
        $this->assertSame('pending_retirement', $case->status);
        $this->assertSame('maintenance', $copy->fresh()->circulation_status);

        // T-13: Admin setujui → retired + notifikasi staf.
        $result = $service->approveRetirement($case, 'Setuju, keluarkan dari koleksi.', $admin);

        $this->assertSame('retired', $result['copy']->circulation_status);
        $this->assertSame('completed', $result['case']->status);
        $this->assertSame('approved', $result['case']->approval_status);

        $this->assertGreaterThan(0, StaffNotification::query()->where('type', 'copy_retired')->count());
    }

    public function test_rejected_retirement_returns_case_to_in_progress(): void
    {
        $manager = $this->makeStaff('book_manager');
        $admin = $this->makeStaff('admin');
        $copy = $this->makeMaintenanceCopy();
        $case = $this->makeCase($copy, $manager);

        $service = app(MaintenanceService::class);
        $case = $service->submitForApproval($case, ['severity' => 'severe'], $manager);
        $case = $service->approve($case, 'Disetujui.', $admin);
        $case = $service->start($case, [], $manager);
        $case = $service->requestRetirement($case, ['notes' => 'Usulkan pengeluaran.'], $manager);

        $case = $service->rejectRetirement($case, 'Coba perbaiki dengan vendor dulu.', $admin);

        $this->assertSame('in_progress', $case->status);
        $this->assertSame('rejected', $case->approval_status);
        $this->assertSame('maintenance', $copy->fresh()->circulation_status);
    }

    // ---------------------------------------------------------------
    // Penolakan perbaikan & pembatalan
    // ---------------------------------------------------------------

    public function test_admin_rejects_repair_case(): void
    {
        $manager = $this->makeStaff('book_manager');
        $admin = $this->makeStaff('admin');
        $copy = $this->makeMaintenanceCopy();
        $case = $this->makeCase($copy, $manager);

        app(MaintenanceService::class)->submitForApproval($case, ['severity' => 'minor'], $manager);
        $case = app(MaintenanceService::class)->reject($case, 'Kerusakan kosmetik, tidak perlu perbaikan.', $admin);

        $this->assertSame('rejected', $case->status);
        $this->assertSame('rejected', $case->approval_status);
        // Eksemplar tetap di pemeliharaan sampai petugas menindaklanjuti.
        $this->assertSame('maintenance', $copy->fresh()->circulation_status);
    }

    public function test_cancel_under_blueprint_only_for_reported_cases(): void
    {
        $manager = $this->makeStaff('book_manager');
        $copy = $this->makeMaintenanceCopy();
        $case = $this->makeCase($copy, $manager);

        // Kasus baru (salah lapor) boleh ditutup petugas → rejected.
        $case = app(MaintenanceService::class)->cancel($case, 'Ternyata salah laporkan unit.', $manager);
        $this->assertSame('rejected', $case->status);

        // Kasus yang sudah diajukan tidak boleh dibatalkan petugas.
        $copy2 = $this->makeMaintenanceCopy();
        $case2 = $this->makeCase($copy2, $manager);
        app(MaintenanceService::class)->submitForApproval($case2, ['severity' => 'minor'], $manager);

        $this->expectException(\App\Exceptions\CopyTransitionException::class);
        app(MaintenanceService::class)->cancel($case2, 'Coba batalkan.', $manager);
    }

    public function test_legacy_flag_blocks_blueprint_actions(): void
    {
        // Fase 10: flag dihapus — aksi blueprint selalu tersedia. Test ini
        // kini memastikan submit tetap berjalan tanpa konfigurasi apa pun.
        $manager = $this->makeStaff('book_manager');
        $copy = $this->makeMaintenanceCopy();
        $case = $this->makeCase($copy, $manager);

        $case = app(MaintenanceService::class)->submitForApproval($case, ['severity' => 'minor'], $manager);
        $this->assertSame('pending_approval', $case->status);
    }
}
