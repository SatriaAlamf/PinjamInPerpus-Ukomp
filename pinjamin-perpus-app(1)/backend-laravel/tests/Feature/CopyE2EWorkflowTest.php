<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Skenario E2E terotomasi (09 §9). E2E-12 (Android di perangkat) tetap manual.
 */
class CopyE2EWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    private function makeAdmin(): User
    {
        $user = User::create([
            'name' => 'Admin E2E',
            'email' => 'e2e-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(): Member
    {
        return Member::create([
            'member_id' => 'E2E-'.random_int(10000, 99999),
            'account_type' => 'member',
            'name' => 'Anggota E2E',
            'email' => 'e2e-member-'.random_int(1000, 9999).'@example.test',
            'password' => Hash::make('password123'),
            'status' => 'active',
            'type' => 'Mahasiswa',
            'fines' => 0,
        ]);
    }

    private function makeBook(int $copies = 0): Book
    {
        $category = Category::firstOrCreate(['name' => 'E2E Category']);

        $book = Book::create([
            'title' => 'Buku E2E '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'E2E-'.random_int(100000, 999999),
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

    private function checkout(User $staff, Member $member, array $bookIds, ?string $key = null): array
    {
        $headers = $key ? ['Idempotency-Key' => $key] : [];

        return $this->actingAs($staff, 'sanctum')
            ->withHeaders($headers)
            ->postJson('/api/borrowings/checkout', [
                'member_id' => $member->id,
                'items' => array_map(fn ($id) => ['book_id' => $id], $bookIds),
            ])->json('data') ?? [];
    }

    /** Blueprint §7/§8: registrasi langsung operasional — tanpa label. */
    public function test_e2e_01_registration_directly_operational_checkout(): void
    {
        $admin = $this->makeAdmin();
        $member = $this->makeMember();
        $book = $this->makeBook();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/bulk', [
                'book_id' => $book->id,
                'quantity' => 2,
                'condition' => 'good',
                'acquired_at' => now()->toDateString(),
                'acquisition_source' => 'purchase',
                'location_id' => \App\Models\Location::factory()->create()->id,
            ])
            ->assertCreated();

        $copies = BookCopy::where('book_id', $book->id)->get();
        $this->assertCount(2, $copies);
        $this->assertTrue($copies->every(fn ($c) => $c->circulation_status === 'available'));

        $data = $this->checkout($admin, $member, [$book->id]);
        $this->assertCount(1, $data['borrowings'] ?? []);
        $this->assertSame(1, BookCopy::where('book_id', $book->id)->where('circulation_status', 'on_loan')->count());
    }

    public function test_e2e_02_multi_item_checkout_creates_one_batch(): void
    {
        $admin = $this->makeAdmin();
        $member = $this->makeMember();
        $books = [$this->makeBook(1), $this->makeBook(1), $this->makeBook(1)];

        $data = $this->checkout($admin, $member, array_map(fn ($b) => $b->id, $books));

        $this->assertCount(3, $data['borrowings']);
        $this->assertCount(1, array_unique(array_map(fn ($b) => $b['loan_batch_id'] ?? null, $data['borrowings'])));
        $this->assertSame(3, BookCopy::where('circulation_status', 'on_loan')->count());
    }

    public function test_e2e_03_checkin_good_returns_to_shelf(): void
    {
        $admin = $this->makeAdmin();
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $data = $this->checkout($admin, $member, [$book->id]);
        $borrowingId = $data['borrowings'][0]['id'];

        $this->actingAs($admin, 'sanctum')->postJson("/api/borrowings/{$borrowingId}/checkin", [
            'outcome' => 'returned_good',
            'condition' => 'good',
        ])->assertOk();

        $this->assertSame('available', BookCopy::where('book_id', $book->id)->first()->circulation_status);
    }

    public function test_e2e_04_checkin_damaged_opens_maintenance(): void
    {
        $admin = $this->makeAdmin();
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $data = $this->checkout($admin, $member, [$book->id]);
        $borrowingId = $data['borrowings'][0]['id'];
        $copyId = $data['borrowings'][0]['book_copy_id'];

        $this->actingAs($admin, 'sanctum')->postJson("/api/borrowings/{$borrowingId}/checkin", [
            'outcome' => 'returned_damaged',
            'condition' => 'damaged',
            'photos' => ['evidence/e2e-damage.jpg'],
        ])->assertOk();

        $this->assertSame('maintenance', BookCopy::find($copyId)->circulation_status);

        $this->actingAs($admin, 'sanctum')->postJson('/api/maintenance', [
            'book_copy_id' => $copyId,
            'severity' => 'moderate',
            'description' => 'Sampul terlepas setelah pengembalian',
        ])->assertCreated();
    }

    public function test_e2e_05_checkin_lost_marks_lost_and_keeps_stock_cache(): void
    {
        $admin = $this->makeAdmin();
        $member = $this->makeMember();
        $book = $this->makeBook(2);

        $data = $this->checkout($admin, $member, [$book->id]);
        $borrowingId = $data['borrowings'][0]['id'];
        $copyId = $data['borrowings'][0]['book_copy_id'];

        $this->actingAs($admin, 'sanctum')->postJson("/api/borrowings/{$borrowingId}/checkin", [
            'outcome' => 'lost',
            'condition' => 'damaged',
        ])->assertOk();

        $this->assertSame('lost', BookCopy::find($copyId)->circulation_status);
        $this->assertSame(1, (int) $book->fresh()->stock);
    }

    public function test_e2e_06_extension_request_and_approval_changes_due_date(): void
    {
        $admin = $this->makeAdmin();
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $data = $this->checkout($admin, $member, [$book->id]);
        $borrowing = \App\Models\Borrowing::findOrFail($data['borrowings'][0]['id']);
        $originalDue = $borrowing->due_date->toDateString();

        $this->actingAs($admin, 'sanctum')->postJson("/api/borrowings/{$borrowing->id}/extend", [
            'reason' => 'Perpanjangan E2E',
        ])->assertOk();

        $this->assertTrue($borrowing->fresh()->due_date->gt($originalDue));
        $this->assertSame('on_loan', BookCopy::find($borrowing->book_copy_id)->circulation_status);
    }

    public function test_e2e_07_inspection_with_gaps_completes(): void
    {
        $admin = $this->makeAdmin();
        $book = $this->makeBook(3);
        $copies = BookCopy::where('book_id', $book->id)->get();

        $session = $this->actingAs($admin, 'sanctum')->postJson('/api/inspection-sessions', [
            'name' => 'Opname E2E',
            'scope_type' => 'all',
            'scheduled_date' => now()->toDateString(),
        ])->assertCreated()->json('data');

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/start")->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $copies[0]->copy_code,
            'result' => 'found',
        ])->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson("/api/inspection-sessions/{$session['id']}/scan", [
            'code' => $copies[1]->copy_code,
            'result' => 'not_found',
        ])->assertOk();

        $completed = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/inspection-sessions/{$session['id']}/complete", [])
            ->assertOk()
            ->json('data');

        $this->assertSame('completed_with_gaps', $completed['session']['status']);
        $this->assertSame(1, (int) $completed['summary']['not_found']);
    }

    public function test_e2e_08_maintenance_completed_layak_returns_copy_to_shelf(): void
    {
        $admin = $this->makeAdmin();
        $book = $this->makeBook(1);
        $copy = BookCopy::where('book_id', $book->id)->first();

        $case = $this->actingAs($admin, 'sanctum')->postJson('/api/maintenance', [
            'book_copy_id' => $copy->id,
            'severity' => 'minor',
            'description' => 'Perbaikan ringan E2E',
        ])->assertCreated()->json('data');

        // Blueprint §10: submit → approve → start → complete.
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/submit", [
            'severity' => 'minor',
            'action' => 'repair_internal',
        ])->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve", [
            'note' => 'Disetujui E2E.',
        ])->assertOk();

        $this->actingAs($admin, 'sanctum')->putJson("/api/maintenance/{$case['id']}", [
            'action' => 'start',
        ])->assertOk();

        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/complete", [
            'layak' => true,
            'condition' => 'good',
        ])->assertOk();

        $this->assertSame('available', $copy->fresh()->circulation_status);
        $this->assertSame('completed', \App\Models\CopyMaintenance::find($case['id'])->status);
    }

    public function test_e2e_09_lost_then_found_returns_to_shelf(): void
    {
        $admin = $this->makeAdmin();
        $book = $this->makeBook(1);
        $copy = BookCopy::where('book_id', $book->id)->first();

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copy->id}/report-lost", [
            'reason' => 'Tidak ditemukan saat opname',
        ])->assertOk();

        $this->assertSame('lost', $copy->fresh()->circulation_status);

        $this->actingAs($admin, 'sanctum')->postJson("/api/copies/{$copy->id}/resolve-found", [
            'condition' => 'good',
        ])->assertOk();

        $this->assertSame('available', $copy->fresh()->circulation_status);
        $this->assertSame(1, (int) $book->fresh()->stock);
    }

    /** Blueprint §8.3/§10: retire kini lewat approval pemeliharaan. */
    public function test_e2e_10_retire_via_approval_removes_copy_from_loan_stock(): void
    {
        $admin = $this->makeAdmin();
        $book = $this->makeBook(2);
        $copy = BookCopy::where('book_id', $book->id)->first();
        $this->assertSame(2, (int) $book->fresh()->stock);

        $case = $this->actingAs($admin, 'sanctum')->postJson('/api/maintenance', [
            'book_copy_id' => $copy->id,
            'severity' => 'severe',
            'description' => 'Rusak berat dan tidak ekonomis diperbaiki kembali',
        ])->assertCreated()->json('data');

        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/submit", ['severity' => 'severe'])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve", ['note' => 'Disetujui.'])->assertOk();
        $this->actingAs($admin, 'sanctum')->putJson("/api/maintenance/{$case['id']}", ['action' => 'start'])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/request-retirement", [
            'notes' => 'Rusak berat, tidak layak dipertahankan.',
        ])->assertOk();
        $this->actingAs($admin, 'sanctum')->postJson("/api/maintenance/{$case['id']}/approve-retirement", [
            'note' => 'Setuju keluarkan dari koleksi.',
        ])->assertOk();

        $this->assertSame('retired', $copy->fresh()->circulation_status);
        $this->assertSame(1, (int) $book->fresh()->stock);
    }

    /** Blueprint D-Q2: rekonsiliasi read-only — drift terlihat, tidak diaplikasikan. */
    public function test_e2e_11_reconciliation_reports_drift_read_only(): void
    {
        $admin = $this->makeAdmin();
        $book = $this->makeBook(2);

        $book->forceFill(['stock' => 9])->save();
        $this->assertSame(1, $this->actingAs($admin, 'sanctum')->getJson('/api/copies/reconciliation')->json('meta.summary.over'));

        // Apply dihapus — data tidak berubah.
        $this->actingAs($admin, 'sanctum')->postJson('/api/copies/reconciliation/apply', [
            'book_id' => $book->id,
            'action' => 'sync_cache',
            'reason' => 'Koreksi hasil stock opname E2E',
        ])->assertNotFound();

        $this->assertSame(1, $this->actingAs($admin, 'sanctum')->getJson('/api/copies/reconciliation')->json('meta.summary.over'));
        $this->assertSame(9, (int) $book->fresh()->stock);
    }

    public function test_e2e_12_mobile_detail_and_history_show_copy_data(): void
    {
        $admin = $this->makeAdmin();
        $member = $this->makeMember();
        $book = $this->makeBook(1);

        $data = $this->checkout($admin, $member, [$book->id]);
        $copyCode = BookCopy::find($data['borrowings'][0]['book_copy_id'])->copy_code;

        $this->getJson("/api/mobile/catalog/books/{$book->id}")
            ->assertOk()
            ->assertJsonPath('data.copies_availability.total', 1);

        $memberUser = User::create([
            'name' => $member->name,
            'email' => $member->email,
            'password' => Hash::make('password123'),
            'role' => 'member',
            'status' => 'active',
            'email_verified_at' => now(),
        ]);
        $member->update(['user_id' => $memberUser->id]);

        $history = $this->actingAs($memberUser, 'sanctum')
            ->getJson('/api/mobile/borrowings')
            ->assertOk();

        $this->assertSame($copyCode, $history->json('data.0.copy_code'));
    }
}
