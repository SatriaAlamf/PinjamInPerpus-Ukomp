<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CopyInspectionApiTest extends TestCase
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
            'email' => $slug.'-ins-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeBook(int $copies = 2, ?Location $location = null): Book
    {
        $category = Category::firstOrCreate(['name' => 'Inspection Category']);

        $book = Book::create([
            'title' => 'Buku Inspeksi '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'INS-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);

        for ($i = 1; $i <= $copies; $i++) {
            BookCopy::factory()->available()->create([
                'book_id' => $book->id,
                'copy_seq' => $i,
                'copy_code' => sprintf('PIP-EX-%04d-%04d', $book->id, $i),
                'location_id' => $location?->id,
            ]);
        }

        return $book;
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

    public function test_admin_creates_session_with_generated_code(): void
    {
        $admin = $this->makeStaff();
        $session = $this->createSession($admin);

        $this->assertMatchesRegularExpression('/^INS-\d{4}-\d{4}$/', $session['code']);
        $this->assertSame($admin->id, $session['created_by']);
    }

    public function test_book_manager_can_view_but_not_create_session(): void
    {
        $manager = $this->makeStaff('book_manager', 'staff');
        $admin = $this->makeStaff();

        $this->actingAs($manager, 'sanctum')->getJson('/api/inspection-sessions')->assertOk();

        $this->actingAs($manager, 'sanctum')->postJson('/api/inspection-sessions', [
            'name' => 'Tidak boleh',
            'scope_type' => 'all',
            'scheduled_date' => now()->toDateString(),
        ])->assertForbidden();

        $this->createSession($admin);
    }

    public function test_kasir_cannot_access_inspection_sessions(): void
    {
        $kasir = $this->makeStaff('kasir', 'petugas');

        $this->actingAs($kasir, 'sanctum')->getJson('/api/inspection-sessions')->assertForbidden();
    }

    public function test_start_moves_session_to_in_progress(): void
    {
        $admin = $this->makeStaff();
        $session = $this->createSession($admin);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/start")
            ->assertOk()
            ->assertJsonPath('data.status', 'in_progress')
            ->assertJsonPath('data.code', $session['code']);
    }

    public function test_scan_records_and_updates_same_copy(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBook(1);
        $code = BookCopy::where('book_id', $book->id)->value('copy_code');
        $session = $this->createSession($admin);

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $code,
            'result' => 'found',
        ])->assertOk()->assertJsonPath('data.result', 'found');

        // Scan ulang kode yang sama harus meng-update baris yang sama.
        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $code,
            'result' => 'damaged',
            'notes' => 'sampul lepas',
        ])->assertOk()->assertJsonPath('data.result', 'damaged');

        $this->assertSame(1, \App\Models\CopyInspection::where('inspection_session_id', $session['id'])->count());
    }

    public function test_scan_rejects_copy_outside_location_scope(): void
    {
        $admin = $this->makeStaff();
        $locationA = Location::factory()->create();
        $locationB = Location::factory()->create();
        $bookA = $this->makeBook(1, $locationA);
        $codeA = BookCopy::where('book_id', $bookA->id)->value('copy_code');

        $session = $this->createSession($admin, [
            'scope_type' => 'rack',
            'scope_location_id' => $locationB->id,
        ]);

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $codeA,
            'result' => 'found',
        ])->assertStatus(422)->assertJsonPath('errors.code', 'COPY_OUT_OF_SCOPE');
    }

    public function test_scan_requires_active_session(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBook(1);
        $code = BookCopy::where('book_id', $book->id)->value('copy_code');
        $session = $this->createSession($admin);

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $code,
        ])->assertStatus(409)->assertJsonPath('errors.code', 'SESSION_NOT_ACTIVE');
    }

    public function test_complete_calculates_summary_and_marks_gaps(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBook(2);
        [$codeA, $codeB] = BookCopy::where('book_id', $book->id)->orderBy('copy_seq')->pluck('copy_code')->all();
        $session = $this->createSession($admin);

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", ['code' => $codeA, 'result' => 'found'])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", ['code' => $codeB, 'result' => 'not_found'])->assertOk();

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/complete")
            ->assertOk();

        $this->assertSame('completed_with_gaps', $response->json('data.session.status'));
        $this->assertSame(1, $response->json('data.summary.found'));
        $this->assertSame(1, $response->json('data.summary.not_found'));

        $foundCopy = BookCopy::where('copy_code', $codeA)->first();
        $this->assertNotNull($foundCopy->last_inspected_at);
    }

    /** Blueprint K-3: tidak ada flag otomatis — keputusan hilang lewat laporan. */
    public function test_missing_sessions_do_not_auto_flag_investigation(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBook(1);
        $code = BookCopy::where('book_id', $book->id)->value('copy_code');

        foreach ([1, 2] as $round) {
            $session = $this->createSession($admin, ['name' => 'Opname ronde '.$round]);
            $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();
            $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", [
                'code' => $code,
                'result' => 'not_found',
            ])->assertOk();
            $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/complete")->assertOk();
        }

        $this->assertFalse((bool) BookCopy::where('copy_code', $code)->value('needs_investigation'));
    }

    public function test_scan_with_condition_observed_updates_copy_condition(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBook(1);
        $copy = BookCopy::where('book_id', $book->id)->first();
        $session = $this->createSession($admin);

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $copy->copy_code,
            'result' => 'damaged',
            'condition_observed' => 'damaged',
            'notes' => 'sampul lepas',
        ])->assertOk();

        $this->assertSame('damaged', $copy->fresh()->condition);
    }

    public function test_show_returns_session_summary_and_inspections(): void
    {
        $admin = $this->makeStaff();
        $book = $this->makeBook(1);
        $code = BookCopy::where('book_id', $book->id)->value('copy_code');
        $session = $this->createSession($admin);

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", ['code' => $code])->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/inspection-sessions/{$session['id']}")
            ->assertOk()
            ->assertJsonPath('data.session.code', $session['code'])
            ->assertJsonPath('data.summary.found', 1)
            ->assertJsonCount(1, 'data.inspections');
    }
}
