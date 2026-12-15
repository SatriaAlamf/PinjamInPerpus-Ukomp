<?php

namespace Tests\Feature;

use App\Models\Borrowing;
use App\Models\CopyMaintenance;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use App\Services\Circulation\CopyCheckoutService;
use App\Services\Circulation\LoanService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Blueprint Eksemplar v1.0 — Fase 4: sirkulasi.
 *
 * §9.1 error per baris checkout · §9.2 kasus pemeliharaan otomatis saat
 * pengembalian rusak · foto opsional · idempotensi check-in.
 */
class CirculationBlueprintTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        // Perilaku blueprint (produksi memakai COPIES_BLUEPRINT_V2=true).
        config(['copies.blueprint_v2' => true]);
    }

    private function makeStaff(): User
    {
        $user = User::create([
            'name' => 'Kasir Blueprint '.random_int(1, 9999),
            'email' => 'circ-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'role' => 'admin',
            'role_id' => Role::where('slug', 'admin')->value('id'),
            'status' => 'active',
            'email_verified_at' => now(),
        ]);

        \App\Models\Admin::create(['user_id' => $user->id]);

        return $user;
    }

    private function makeMember(): Member
    {
        return Member::create([
            'member_id' => 'M'.random_int(10000, 99999),
            'name' => 'Anggota Sirkulasi',
            'email' => 'circ-m-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'status' => 'active',
            'fines' => 0,
        ]);
    }

    private function makeAvailableCopy(string $condition = 'good'): array
    {
        $book = \App\Models\Book::create([
            'title' => 'Buku Sirkulasi '.random_int(1, 999999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'CIR-'.random_int(100000, 999999),
            'category_id' => \App\Models\Category::firstOrCreate(['name' => 'Sirkulasi Test'])->id,
            'stock' => 0,
        ]);

        $copy = \App\Models\BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => 'available',
            'condition' => $condition,
        ]);

        return [$book, $copy];
    }

    // ---------------------------------------------------------------
    // §9.1 — error per baris checkout
    // ---------------------------------------------------------------

    public function test_checkout_reports_error_per_invalid_item(): void
    {
        $member = $this->makeMember();
        [, $goodCopy] = $this->makeAvailableCopy('good');
        [, $onLoanCopy] = $this->makeAvailableCopy('good');
        $onLoanCopy->forceFill(['circulation_status' => 'on_loan'])->save();

        try {
            app(CopyCheckoutService::class)->checkout(
                member: $member,
                items: [
                    ['book_id' => $goodCopy->book_id, 'copy_code' => $goodCopy->copy_code],
                    ['book_id' => $onLoanCopy->book_id, 'copy_code' => $onLoanCopy->copy_code],
                ],
                actor: $this->makeStaff(),
            );
            $this->fail('Seharusnya gagal karena satu unit sedang dipinjam.');
        } catch (ValidationException $e) {
            $errors = $e->errors();

            // Error tertaut ke copy_code unit yang gagal (§9.1), bukan
            // satu pesan umum — UI dapat menampilkannya di baris unit.
            $matched = collect($errors)->first(
                fn ($messages) => str_contains((string) $messages[0], $onLoanCopy->copy_code)
            );
            $this->assertNotNull($matched, 'Error harus merujuk copy_code unit yang gagal.');
            $this->assertStringContainsString('sedang dipinjam', (string) $matched[0]);

            // Transaksi all-or-nothing: tidak ada unit yang terlanjur dipinjam.
            $this->assertSame('available', $goodCopy->fresh()->circulation_status);
            $this->assertSame('on_loan', $onLoanCopy->fresh()->circulation_status);
        }
    }

    public function test_checkout_succeeds_when_all_items_valid(): void
    {
        $member = $this->makeMember();
        [$bookA, $copyA] = $this->makeAvailableCopy('good');
        [$bookB, $copyB] = $this->makeAvailableCopy('fair');

        $result = app(CopyCheckoutService::class)->checkout(
            member: $member,
            items: [
                ['book_id' => $bookA->id, 'copy_code' => $copyA->copy_code],
                ['book_id' => $bookB->id, 'copy_code' => $copyB->copy_code],
            ],
            actor: $this->makeStaff(),
        );

        $this->assertCount(2, $result['borrowings']);
        $this->assertSame('on_loan', $copyA->fresh()->circulation_status);
        $this->assertSame('on_loan', $copyB->fresh()->circulation_status);
    }

    // ---------------------------------------------------------------
    // §9.2 — kasus pemeliharaan otomatis saat pengembalian rusak
    // ---------------------------------------------------------------

    public function test_damaged_return_automatically_creates_maintenance_case(): void
    {
        [$copy, $borrowing, ] = $this->makeOnLoanPair();
        $actor = $this->makeStaff();

        $result = app(LoanService::class)->returnLoan(
            $borrowing,
            'damaged',
            $actor,
            'web_staff',
            ['evidence/copies/2026/01/rusak.jpg'],
        );

        $this->assertSame('maintenance', $copy->fresh()->circulation_status);

        $case = CopyMaintenance::query()->where('book_copy_id', $copy->id)->first();
        $this->assertNotNull($case, 'Kasus pemeliharaan harus dibuat otomatis');
        $this->assertSame('return', $case->source);
        $this->assertSame($borrowing->id, $case->borrowing_id);
        $this->assertSame('reported', $case->repair_status);
        $this->assertSame(['evidence/copies/2026/01/rusak.jpg'], $case->evidence_photos);

        // Respons check-in membawa info kasus untuk banner UI.
        $this->assertNotNull($result['maintenance_case']);
    }

    public function test_good_return_does_not_create_maintenance_case(): void
    {
        [$copy, $borrowing] = $this->makeOnLoanPair();

        app(LoanService::class)->returnLoan($borrowing, 'good', $this->makeStaff());

        $this->assertSame('available', $copy->fresh()->circulation_status);
        $this->assertSame(0, CopyMaintenance::count());
    }

    public function test_damaged_return_does_not_duplicate_open_case(): void
    {
        [$copy, $borrowing] = $this->makeOnLoanPair();
        $actor = $this->makeStaff();

        // Buat kasus open manual terlebih dahulu.
        CopyMaintenance::create([
            'book_copy_id' => $copy->id,
            'source' => 'manual',
            'severity' => 'minor',
            'status' => 'reported',
            'description' => 'Kasus sudah ada',
            'created_by' => $actor->id,
        ]);

        app(LoanService::class)->returnLoan($borrowing, 'damaged', $actor);

        $this->assertSame(1, CopyMaintenance::query()->where('book_copy_id', $copy->id)->count());
    }

    // ---------------------------------------------------------------
    // Foto opsional (K-2) di jalur penuh
    // ---------------------------------------------------------------

    public function test_damaged_return_without_photo_still_succeeds(): void
    {
        [$copy, $borrowing] = $this->makeOnLoanPair();

        $result = app(LoanService::class)->returnLoan($borrowing, 'damaged', $this->makeStaff());

        $this->assertSame('maintenance', $copy->fresh()->circulation_status);
        $this->assertNotNull($result['maintenance_case']);
        $this->assertNull($result['maintenance_case']['photo_before'] ?? null);
    }

    /** @return array{0:\App\Models\BookCopy,1:Borrowing,2:Member} */
    private function makeOnLoanPair(): array
    {
        [$book, $copy] = $this->makeAvailableCopy('good');
        $copy->forceFill(['circulation_status' => 'on_loan'])->save();

        $member = $this->makeMember();
        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'book_copy_id' => $copy->id,
            'borrow_date' => now()->subDays(3)->toDateString(),
            'due_date' => now()->addDays(4)->toDateString(),
            'status' => 'active',
            'condition_on_loan' => 'good',
        ]);

        return [$copy, $borrowing, $member];
    }
}
