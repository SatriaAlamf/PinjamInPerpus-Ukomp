<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\CopyEventType;
use App\Models\CopyMaintenance;
use App\Models\CopyStatusService as CopyStatusServiceAlias;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Blueprint Eksemplar v1.0 — Fase 6: stock opname (K-3).
 *
 * scope rack|all · expected list · wrong_location · cancel sesi ·
 * ringkasan 6 angka · tanpa flag otomatis · event inspected.
 */
class InspectionBlueprintTest extends TestCase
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
            'name' => 'Staf Opname '.$slug.' '.random_int(1, 9999),
            'email' => 'opname-'.$slug.'-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        \App\Models\Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeLocation(): Location
    {
        return Location::create([
            'code' => 'RACK-'.random_int(100, 999),
            'name' => 'Rak Opname '.random_int(1, 999),
        ]);
    }

    private function makeCopy(?Location $location = null, string $status = 'available'): BookCopy
    {
        $book = Book::create([
            'title' => 'Buku Opname '.random_int(1, 999999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'OPN-'.random_int(100000, 999999),
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Opname Test'])->id,
            'stock' => 0,
        ]);

        return BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => $status,
            'condition' => 'good',
            'location_id' => $location?->id,
        ]);
    }

    private function createSession(User $actor, array $overrides = []): array
    {
        return $this->actingAs($actor, 'sanctum')
            ->postJson('/api/inspection-sessions', array_merge([
                'name' => 'Opname '.random_int(1, 999),
                'scope_type' => 'all',
                'scheduled_date' => now()->toDateString(),
            ], $overrides))
            ->assertCreated()
            ->json('data');
    }

    private function beginSession(int $id): void
    {
        $this->postJson("/api/inspection-sessions/{$id}/start")->assertOk();
    }

    // ---------------------------------------------------------------
    // Scope rack|all (§11.1)
    // ---------------------------------------------------------------

    public function test_rack_scope_session_is_created_with_location(): void
    {
        $admin = $this->makeStaff();
        $rack = $this->makeLocation();

        $session = $this->createSession($admin, [
            'scope_type' => 'rack',
            'scope_location_id' => $rack->id,
        ]);

        $this->assertSame('rack', $session['scope_type']);
        $this->assertSame($rack->id, $session['scope_location_id']);
    }

    public function test_rack_scope_requires_location(): void
    {
        $admin = $this->makeStaff();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inspection-sessions', [
                'name' => 'Opname tanpa rak',
                'scope_type' => 'rack',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.code', 'SCOPE_LOCATION_REQUIRED');
    }

    public function test_category_scope_is_rejected_under_blueprint(): void
    {
        $admin = $this->makeStaff();
        $category = \App\Models\Category::firstOrCreate(['name' => 'Opname Test']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/inspection-sessions', [
                'name' => 'Opname kategori',
                'scope_type' => 'category',
                'scope_category_id' => $category->id,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.code', 'INVALID_SCOPE');
    }

    // ---------------------------------------------------------------
    // Expected list (§11.2)
    // ---------------------------------------------------------------

    public function test_expected_list_categorizes_on_loan_copies(): void
    {
        $admin = $this->makeStaff();
        $rack = $this->makeLocation();
        $shelf = $this->makeCopy($rack, 'available');
        $loaned = $this->makeCopy($rack, 'on_loan');
        $elsewhere = $this->makeCopy(null, 'available'); // rak lain

        $session = $this->createSession($admin, [
            'scope_type' => 'rack',
            'scope_location_id' => $rack->id,
        ]);

        $response = $this->getJson("/api/inspection-sessions/{$session['id']}/expected")->assertOk();
        $items = collect($response->json('data.items'));

        $ids = $items->pluck('id')->all();
        $this->assertContains($shelf->id, $ids);
        $this->assertContains($loaned->id, $ids);
        $this->assertNotContains($elsewhere->id, $ids);

        $this->assertSame('on_shelf', $items->firstWhere('id', $shelf->id)['category']);
        $this->assertSame('known_via_transaction', $items->firstWhere('id', $loaned->id)['category']);
    }

    // ---------------------------------------------------------------
    // Hasil wrong_location (§11.3)
    // ---------------------------------------------------------------

    public function test_wrong_location_requires_observed_location(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();
        $session = $this->createSession($admin);
        $this->beginSession($session['id']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/scan", [
                'code' => $copy->copy_code,
                'result' => 'wrong_location',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.code', 'LOCATION_OBSERVED_REQUIRED');
    }

    public function test_wrong_location_is_recorded_with_observed_rack(): void
    {
        $admin = $this->makeStaff();
        $rack = $this->makeLocation();
        $copy = $this->makeCopy($rack);
        $wrongRack = $this->makeLocation();

        $session = $this->createSession($admin, [
            'scope_type' => 'rack',
            'scope_location_id' => $rack->id,
        ]);
        $this->beginSession($session['id']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/scan", [
                'code' => $copy->copy_code,
                'result' => 'wrong_location',
                'location_observed_id' => $wrongRack->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.result', 'wrong_location');

        // Event inspected tertulis di riwayat eksemplar.
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'inspected',
        ]);
    }

    public function test_skipped_result_is_rejected(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();
        $session = $this->createSession($admin);
        $this->beginSession($session['id']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/scan", [
                'code' => $copy->copy_code,
                'result' => 'skipped',
            ])
            ->assertStatus(422);
    }

    public function test_on_loan_copy_is_not_scannable(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy(null, 'on_loan');
        $session = $this->createSession($admin);
        $this->beginSession($session['id']);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/scan", [
                'code' => $copy->copy_code,
                'result' => 'found',
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.code', 'COPY_ON_TRANSACTION');
    }

    // ---------------------------------------------------------------
    // Ringkasan 6 angka + laporan (§11.4–§11.5)
    // ---------------------------------------------------------------

    public function test_complete_produces_six_number_summary(): void
    {
        $admin = $this->makeStaff();
        $rack = $this->makeLocation();
        $found = $this->makeCopy($rack);
        $wrong = $this->makeCopy($rack);
        $missing = $this->makeCopy($rack);
        $damaged = $this->makeCopy($rack);
        $loaned = $this->makeCopy($rack, 'on_loan');

        $session = $this->createSession($admin, [
            'scope_type' => 'rack',
            'scope_location_id' => $rack->id,
        ]);
        $this->beginSession($session['id']);

        $scan = fn ($copy, $result, $extra = []) => $this->postJson(
            "/api/inspection-sessions/{$session['id']}/scan",
            array_merge(['code' => $copy->copy_code, 'result' => $result], $extra)
        )->assertOk();

        $scan($found, 'found');
        $scan($wrong, 'wrong_location', ['location_observed_id' => $this->makeLocation()->id]);
        $scan($damaged, 'damaged', ['condition_observed' => 'damaged']);

        $response = $this->postJson("/api/inspection-sessions/{$session['id']}/complete")->assertOk();
        $summary = $response->json('data.summary');

        foreach (['expected', 'found', 'wrong_location', 'not_found', 'damaged', 'on_loan'] as $key) {
            $this->assertArrayHasKey($key, $summary);
        }

        $this->assertSame(5, $summary['expected']);
        $this->assertSame(1, $summary['found']);
        $this->assertSame(1, $summary['wrong_location']);
        $this->assertSame(1, $summary['damaged']);
        $this->assertSame(1, $summary['on_loan']);
        // missing tidak discan → tidak tercatat not_found pada sesi ini.
        $this->assertSame(0, $summary['not_found']);
        $this->assertSame('completed_with_gaps', $response->json('data.session.status'));
    }

    public function test_report_is_read_only_with_findings(): void
    {
        $admin = $this->makeStaff();
        $rack = $this->makeLocation();
        $wrong = $this->makeCopy($rack);
        $wrongRack = $this->makeLocation();

        $session = $this->createSession($admin, [
            'scope_type' => 'rack',
            'scope_location_id' => $rack->id,
        ]);
        $this->beginSession($session['id']);

        $this->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $wrong->copy_code,
            'result' => 'wrong_location',
            'location_observed_id' => $wrongRack->id,
        ])->assertOk();

        $this->postJson("/api/inspection-sessions/{$session['id']}/complete")->assertOk();

        $response = $this->getJson("/api/inspection-sessions/{$session['id']}/report")->assertOk();
        $this->assertCount(1, $response->json('data.wrong_location'));
        $this->assertSame(1, $response->json('data.summary.wrong_location'));

        // Laporan tidak mengubah data: unit tetap di rak asalnya.
        $this->assertSame($rack->id, $wrong->fresh()->location_id);
    }

    public function test_damaged_finding_opens_maintenance_case(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();
        $session = $this->createSession($admin);
        $this->beginSession($session['id']);

        $this->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $copy->copy_code,
            'result' => 'found',
            'condition_observed' => 'damaged',
        ])->assertOk();

        $case = CopyMaintenance::query()->where('book_copy_id', $copy->id)->first();
        $this->assertNotNull($case, 'Kasus pemeliharaan otomatis harus terbuka');
        $this->assertSame('inspection', $case->source);
    }

    // ---------------------------------------------------------------
    // Cancel sesi (§11.2)
    // ---------------------------------------------------------------

    public function test_session_can_be_cancelled_with_reason(): void
    {
        $admin = $this->makeStaff();
        $session = $this->createSession($admin);
        $this->beginSession($session['id']);

        $this->postJson("/api/inspection-sessions/{$session['id']}/cancel", [
            'reason' => 'Petugas absen, dijadwalkan ulang.',
        ])->assertOk()->assertJsonPath('data.status', 'cancelled');

        // Sesi batal tidak bisa discan lagi.
        $copy = $this->makeCopy();
        $this->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $copy->copy_code,
            'result' => 'found',
        ])->assertStatus(409);
    }

    public function test_cancel_requires_reason(): void
    {
        $admin = $this->makeStaff();
        $session = $this->createSession($admin);

        $this->postJson("/api/inspection-sessions/{$session['id']}/cancel", [
            'reason' => 'x',
        ])->assertStatus(422);
    }
}
