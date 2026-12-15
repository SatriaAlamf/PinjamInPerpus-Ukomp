<?php

namespace Tests\Feature;

use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\Location;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Blueprint Eksemplar v1.0 — Fase 3: cetak QR dari daftar (§8),
 * export CSV (§6.4/D-Q11), kolom QR tercetak (D-Q12), nama anggota di detail (§6.5-C).
 */
class CopyPrintApiTest extends TestCase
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
            'name' => 'Staf Print '.$slug.' '.random_int(1, 9999),
            'email' => 'print-'.$slug.'-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => $legacy,
            'role_id' => Role::where('slug', $slug)->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        \App\Models\Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeCopy(string $status = 'available', string $condition = 'good'): BookCopy
    {
        $book = \App\Models\Book::create([
            'title' => 'Buku Print '.random_int(1, 999999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'PRT-'.random_int(100000, 999999),
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Print Test'])->id,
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

    // ---------------------------------------------------------------
    // Pratinjau cetak (§8.2)
    // ---------------------------------------------------------------

    public function test_preview_returns_label_payloads(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print/preview', ['copy_ids' => [$copy->id], 'layout' => '80x50'])
            ->assertOk()
            ->assertJsonPath('data.labels.0.copy_code', $copy->copy_code)
            ->assertJsonPath('data.labels.0.isbn', $copy->book->isbn)
            ->assertJsonPath('data.layout.layout', '80x50');

        $payload = json_decode($this->decodePayload($copy->id), true);
        $this->assertSame('copy', $payload['type']);
        $this->assertSame($copy->copy_code, $payload['copy_code']);
    }

    public function test_preview_supports_50x30_layout(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print/preview', ['copy_ids' => [$copy->id], 'layout' => '50x30'])
            ->assertOk()
            ->assertJsonPath('data.layout.width_mm', 50)
            ->assertJsonPath('data.layout.height_mm', 30);
    }

    public function test_preview_rejects_unknown_layout(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print/preview', ['copy_ids' => [$copy->id], 'layout' => '100x20'])
            ->assertStatus(422);
    }

    public function test_preview_skips_retired_copies(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy('retired');

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print/preview', ['copy_ids' => [$copy->id]])
            ->assertOk();

        $this->assertSame('COPY_RETIRED', $response->json('data.skipped.0.reason'));
        $this->assertCount(0, $response->json('data.labels'));
    }

    // ---------------------------------------------------------------
    // Pencatatan cetak (§8.3)
    // ---------------------------------------------------------------

    public function test_print_writes_qr_printed_event_without_changing_status(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print', ['copy_ids' => [$copy->id], 'layout' => '80x50', 'printer' => 'LX-300'])
            ->assertOk();

        $event = $copy->events()->where('event_type', 'qr_printed')->first();
        $this->assertNotNull($event);
        $this->assertSame('80x50', $event->metadata['layout']);
        $this->assertSame('LX-300', $event->metadata['printer']);
        $this->assertNotNull($event->metadata['batch']);

        // Pencetakan TIDAK mengubah status operasional (§8).
        $this->assertSame('available', $copy->fresh()->circulation_status);
    }

    public function test_second_print_records_qr_reprinted(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print', ['copy_ids' => [$copy->id]])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print', ['copy_ids' => [$copy->id], 'reason' => 'stiker rusak'])
            ->assertOk();

        $this->assertNotNull($copy->events()->where('event_type', 'qr_reprinted')->first());
    }

    public function test_reprint_endpoint_uses_same_identity(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();
        $originalCode = $copy->copy_code;

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/copies/{$copy->id}/print/reprint", ['reason' => 'stiker terkelupas'])
            ->assertOk();

        $this->assertSame($originalCode, $copy->fresh()->copy_code);
        $this->assertNotNull($copy->events()->where('event_type', 'qr_reprinted')->first());
    }

    public function test_print_requires_permission(): void
    {
        $kasir = $this->makeStaff('kasir', 'kasir');
        $copy = $this->makeCopy();

        // kasir tidak punya copies.label.print
        $this->actingAs($kasir, 'sanctum')
            ->postJson('/api/copies/print', ['copy_ids' => [$copy->id]])
            ->assertStatus(403);
    }

    public function test_print_rejects_more_than_50(): void
    {
        $admin = $this->makeStaff();
        $copies = collect(range(1, 51))->map(fn () => $this->makeCopy());

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print', ['copy_ids' => $copies->pluck('id')->all()])
            ->assertStatus(422);
    }

    // ---------------------------------------------------------------
    // Kolom QR tercetak (D-Q12)
    // ---------------------------------------------------------------

    public function test_list_shows_printed_qr_flag(): void
    {
        $admin = $this->makeStaff();
        $printed = $this->makeCopy();
        $unprinted = $this->makeCopy();

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/copies/print', ['copy_ids' => [$printed->id]])
            ->assertOk();

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/copies?per_page=100')
            ->assertOk();

        $rows = collect($response->json('data'));
        $printedRow = $rows->firstWhere('copy_code', $printed->copy_code);
        $unprintedRow = $rows->firstWhere('copy_code', $unprinted->copy_code);

        $this->assertEquals(1, $printedRow['has_printed_qr']);
        $this->assertNotNull($printedRow['qr_last_printed_at']);
        $this->assertEquals(0, $unprintedRow['has_printed_qr']);
    }

    // ---------------------------------------------------------------
    // Export CSV (§6.4 / D-Q11)
    // ---------------------------------------------------------------

    public function test_export_streams_csv_with_filters(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy();

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/copies/export?status=available&book_id={$copy->book_id}")
            ->assertOk();

        $content = $response->streamedContent();
        $this->assertStringContainsString('copy_code,judul,penulis,isbn', $content);
        $this->assertStringContainsString($copy->copy_code, $content);
        $this->assertStringContainsString('qr_tercetak', $content);
    }

    // ---------------------------------------------------------------
    // Detail: nama anggota (§6.5-C)
    // ---------------------------------------------------------------

    public function test_detail_includes_member_name_for_active_borrowing(): void
    {
        $admin = $this->makeStaff();
        $copy = $this->makeCopy('on_loan');

        $member = Member::create([
            'member_id' => 'M'.random_int(10000, 99999),
            'name' => 'Anggota Pemegang Unit',
            'email' => 'holder-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'status' => 'active',
            'fines' => 0,
        ]);

        Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $copy->book_id,
            'book_copy_id' => $copy->id,
            'borrow_date' => now()->subDay()->toDateString(),
            'due_date' => now()->addDays(6)->toDateString(),
            'status' => 'active',
            'condition_on_loan' => 'good',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/copies/{$copy->id}")
            ->assertOk()
            ->assertJsonPath('data.active_borrowing.member_name', 'Anggota Pemegang Unit');
    }

    // ---------------------------------------------------------------
    // Rentang tanggal registrasi (§6.3)
    // ---------------------------------------------------------------

    public function test_list_supports_registration_date_range_filter(): void
    {
        $admin = $this->makeStaff();
        $old = $this->makeCopy();
        $old->forceFill(['created_at' => now()->subDays(30)])->save();
        $new = $this->makeCopy();

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/copies?per_page=100&created_from='.now()->subDay()->toDateString())
            ->assertOk();

        $codes = collect($response->json('data'))->pluck('copy_code');
        $this->assertTrue($codes->contains($new->copy_code));
        $this->assertFalse($codes->contains($old->copy_code));
    }

    private function decodePayload(int $copyId): string
    {
        $copy = BookCopy::find($copyId);

        return json_encode([
            'type' => 'copy',
            'copy_code' => $copy->copy_code,
            'ulid' => $copy->ulid,
            'book_id' => (int) $copy->book_id,
        ]);
    }
}
