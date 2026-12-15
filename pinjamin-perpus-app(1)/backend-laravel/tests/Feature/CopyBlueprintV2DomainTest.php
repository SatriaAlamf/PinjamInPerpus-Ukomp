<?php

namespace Tests\Feature;

use App\Enums\CopyCondition;
use App\Exceptions\CopyTransitionException;
use App\Models\Borrowing;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Category;
use App\Models\Location;
use App\Models\Member;
use App\Models\Role;
use App\Models\User;
use App\Services\Circulation\CopyRegistrationService;
use App\Services\Circulation\CopyStatusService;
use App\Services\Circulation\LoanService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Blueprint Eksemplar v1.0 — perilaku domain BARU (flag copies.blueprint_v2 = true).
 *
 * Mencakup: kondisi 3 nilai, registrasi langsung status operasional (§4.3, §7),
 * penghapusan verify_label (§8), resolve_found wajib kondisi (§4.3),
 * guard damaged≠available (§17-6), guard koreksi-manual anti transaksi aktif
 * (§17-8), foto kerusakan opsional (K-2), perpanjangan ditolak saat terlambat (D-Q10).
 */
class CopyBlueprintV2DomainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['copies.blueprint_v2' => true]);
    }

    // ---------------------------------------------------------------
    // Helper
    // ---------------------------------------------------------------

    private function makeBook(): Book
    {
        $category = Category::firstOrCreate(['name' => 'Blueprint V2']);

        return Book::create([
            'title' => 'Buku Blueprint '.random_int(1, 999999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'BP2-'.random_int(100000, 999999),
            'category_id' => $category->id,
            'stock' => 0,
        ]);
    }

    private function makeLocation(): Location
    {
        return Location::factory()->create(['is_active' => true]);
    }

    private function makeCopy(string $status = 'available', string $condition = 'good'): BookCopy
    {
        $book = $this->makeBook();

        return BookCopy::factory()->create([
            'book_id' => $book->id,
            'copy_seq' => 1,
            'copy_code' => sprintf('PIP-EX-%04d-0001', $book->id),
            'circulation_status' => $status,
            'condition' => $condition,
        ]);
    }

    private function makeStaff(): User
    {
        $user = User::create([
            'name' => 'Admin Blueprint '.random_int(1, 9999),
            'email' => 'bp2-admin-'.random_int(1000, 9999).'@perpus.test',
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
            'name' => 'Anggota Blueprint',
            'email' => 'bp2-anggota-'.random_int(1000, 9999).'@perpus.test',
            'password' => Hash::make('Password123'),
            'status' => 'active',
            'fines' => 0,
        ]);
    }

    private function makeOnLoanPair(string $status = 'active'): array
    {
        $copy = $this->makeCopy('on_loan', 'good');
        $member = $this->makeMember();

        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $copy->book_id,
            'book_copy_id' => $copy->id,
            'borrow_date' => now()->subDays(3)->toDateString(),
            'due_date' => $status === 'overdue'
                ? now()->subDay()->toDateString()
                : now()->addDays(4)->toDateString(),
            'status' => $status,
            'condition_on_loan' => 'good',
        ]);

        return [$copy, $borrowing, $member];
    }

    private function assertErrorCode(callable $callback, string $code): void
    {
        try {
            $callback();
            $this->fail("Seharusnya melempar {$code}.");
        } catch (CopyTransitionException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    // ---------------------------------------------------------------
    // Registrasi (§7, §4.3)
    // ---------------------------------------------------------------

    public function test_registration_good_condition_becomes_available(): void
    {
        $book = $this->makeBook();
        $result = app(CopyRegistrationService::class)->register($book->id, [
            'location_id' => $this->makeLocation()->id,
            'condition' => 'good',
            'acquired_at' => now()->toDateString(),
            'acquisition_source' => 'purchase',
        ]);

        $this->assertSame('available', $result['copies'][0]->circulation_status);
    }

    public function test_registration_fair_condition_becomes_available(): void
    {
        $book = $this->makeBook();
        $result = app(CopyRegistrationService::class)->register($book->id, [
            'location_id' => $this->makeLocation()->id,
            'condition' => 'fair',
            'acquired_at' => now()->toDateString(),
            'acquisition_source' => 'donation',
        ]);

        $this->assertSame('available', $result['copies'][0]->circulation_status);
    }

    public function test_registration_damaged_condition_becomes_maintenance(): void
    {
        $book = $this->makeBook();
        $result = app(CopyRegistrationService::class)->register($book->id, [
            'location_id' => $this->makeLocation()->id,
            'condition' => 'damaged',
            'acquired_at' => now()->toDateString(),
            'acquisition_source' => 'donation',
        ]);

        $this->assertSame('maintenance', $result['copies'][0]->circulation_status);
        $this->assertSame(
            'maintenance',
            $result['copies'][0]->events()->where('event_type', 'registered')->first()->to_status
        );
    }

    public function test_registration_requires_location_acquired_at_and_source(): void
    {
        $book = $this->makeBook();
        $service = app(CopyRegistrationService::class);

        $this->assertErrorCode(
            fn () => $service->register($book->id, [
                'condition' => 'good',
                'acquired_at' => now()->toDateString(),
                'acquisition_source' => 'purchase',
            ]),
            'LOCATION_REQUIRED'
        );

        $this->assertErrorCode(
            fn () => $service->register($book->id, [
                'condition' => 'good',
                'location_id' => $this->makeLocation()->id,
                'acquisition_source' => 'purchase',
            ]),
            'ACQUIRED_AT_REQUIRED'
        );

        $this->assertErrorCode(
            fn () => $service->register($book->id, [
                'condition' => 'good',
                'location_id' => $this->makeLocation()->id,
                'acquired_at' => now()->toDateString(),
            ]),
            'ACQUISITION_SOURCE_REQUIRED'
        );
    }

    public function test_registration_normalizes_legacy_condition_values(): void
    {
        $book = $this->makeBook();
        $result = app(CopyRegistrationService::class)->register($book->id, [
            'location_id' => $this->makeLocation()->id,
            'condition' => 'poor', // nilai lama -> damaged
            'acquired_at' => now()->toDateString(),
            'acquisition_source' => 'other',
        ]);

        $this->assertSame('damaged', $result['copies'][0]->condition);
        $this->assertSame('maintenance', $result['copies'][0]->circulation_status);
    }

    // ---------------------------------------------------------------
    // verify_label dihapus (§8)
    // ---------------------------------------------------------------

    public function test_verify_label_action_is_removed(): void
    {
        $copy = $this->makeCopy('available', 'good');

        $this->assertErrorCode(
            fn () => app(CopyStatusService::class)->apply($copy, 'verify_label', []),
            'UNKNOWN_ACTION'
        );
        $this->assertNotContains('verify_label', \App\Http\Requests\TransitionCopyRequest::allowedActions());
    }

    // ---------------------------------------------------------------
    // resolve_found wajib kondisi dan bercabang (§4.3)
    // ---------------------------------------------------------------

    public function test_resolve_found_requires_condition(): void
    {
        $copy = $this->makeCopy('lost', 'good');

        $this->assertErrorCode(
            fn () => app(CopyStatusService::class)->apply($copy, 'resolve_found', []),
            'CONDITION_REQUIRED'
        );
    }

    public function test_resolve_found_good_condition_returns_to_available(): void
    {
        $copy = $this->makeCopy('lost', 'good');

        $updated = app(CopyStatusService::class)->apply($copy, 'resolve_found', [
            'condition' => 'good',
        ]);

        $this->assertSame('available', $updated->circulation_status);
    }

    public function test_resolve_found_damaged_condition_goes_to_maintenance(): void
    {
        $copy = $this->makeCopy('lost', 'good');

        $updated = app(CopyStatusService::class)->apply($copy, 'resolve_found', [
            'condition' => 'damaged',
        ]);

        $this->assertSame('maintenance', $updated->circulation_status);
        $this->assertSame('damaged', $updated->condition);
    }

    // ---------------------------------------------------------------
    // Guard damaged ≠ available (§17-6)
    // ---------------------------------------------------------------

    public function test_manual_correction_cannot_make_damaged_copy_available(): void
    {
        $copy = $this->makeCopy('maintenance', 'damaged');
        $actor = $this->makeStaff();

        $this->assertErrorCode(
            fn () => app(CopyStatusService::class)->apply($copy, 'manual_correction', [
                'to_status' => 'available',
                'reason' => 'Koreksi admin',
                'actor_id' => $actor->id,
                'actor_role' => 'admin',
            ]),
            'CONDITION_STATUS_CONFLICT'
        );
    }

    public function test_checkin_returned_good_with_damaged_condition_is_rejected(): void
    {
        [$copy] = $this->makeOnLoanPair();

        $this->assertErrorCode(
            fn () => app(CopyStatusService::class)->apply($copy, 'checkin', [
                'outcome' => 'returned_good',
                'condition' => 'damaged',
                'photos' => [],
            ]),
            'CONDITION_STATUS_CONFLICT'
        );
    }

    public function test_condition_change_to_damaged_on_available_copy_is_rejected(): void
    {
        $copy = $this->makeCopy('available', 'good');

        $this->assertErrorCode(
            fn () => app(CopyStatusService::class)->changeCondition(
                $copy,
                CopyCondition::from('damaged'),
                ['reason' => 'sampul lepas', 'actor_role' => 'admin']
            ),
            'CONDITION_STATUS_CONFLICT'
        );
    }

    public function test_condition_change_rejects_legacy_values_as_input(): void
    {
        $copy = $this->makeCopy('available', 'good');

        $this->assertErrorCode(
            fn () => app(CopyStatusService::class)->changeCondition(
                $copy,
                CopyCondition::from('excellent'),
                ['reason' => 'naik kondisi', 'actor_role' => 'admin']
            ),
            'INVALID_CONDITION'
        );
    }

    // ---------------------------------------------------------------
    // Koreksi manual anti transaksi aktif (§17-8)
    // ---------------------------------------------------------------

    public function test_manual_correction_blocked_while_active_borrowing_exists(): void
    {
        [$copy, $borrowing] = $this->makeOnLoanPair('active');
        $actor = $this->makeStaff();

        $this->assertErrorCode(
            fn () => app(CopyStatusService::class)->apply($copy, 'manual_correction', [
                'to_status' => 'available',
                'reason' => 'Koreksi admin',
                'actor_id' => $actor->id,
                'actor_role' => 'admin',
            ]),
            'ACTIVE_BORROWING_BLOCK'
        );

        // Transaksi tidak berubah.
        $this->assertSame('active', $borrowing->fresh()->status);
    }

    public function test_manual_correction_allowed_for_dangling_on_loan_copy(): void
    {
        // Unit on_loan TANPA transaksi aktif (data menggantung) — koreksi
        // justru diperlukan untuk memperbaiki data.
        $copy = $this->makeCopy('on_loan', 'good');
        $actor = $this->makeStaff();

        $updated = app(CopyStatusService::class)->apply($copy, 'manual_correction', [
            'to_status' => 'available',
            'reason' => 'Perbaikan data menggantung',
            'actor_id' => $actor->id,
            'actor_role' => 'admin',
        ]);

        $this->assertSame('available', $updated->circulation_status);
    }

    // ---------------------------------------------------------------
    // Foto kerusakan opsional (K-2)
    // ---------------------------------------------------------------

    public function test_damaged_checkin_without_photo_is_accepted(): void
    {
        [$copy] = $this->makeOnLoanPair('good');

        $updated = app(CopyStatusService::class)->apply($copy, 'checkin', [
            'outcome' => 'returned_damaged',
            'condition' => 'damaged',
            'photos' => [],
        ]);

        $this->assertSame('maintenance', $updated->circulation_status);
    }

    // ---------------------------------------------------------------
    // Perpanjangan ditolak saat terlambat (D-Q10)
    // ---------------------------------------------------------------

    public function test_overdue_loan_cannot_be_extended_by_staff(): void
    {
        [$copy, $borrowing] = $this->makeOnLoanPair('overdue');
        $actor = $this->makeStaff();

        $this->expectException(ValidationException::class);

        app(LoanService::class)->extendLoan($borrowing, 7, $actor, 'Uji blueprint');
    }

    public function test_active_loan_can_still_be_extended_by_staff(): void
    {
        [$copy, $borrowing] = $this->makeOnLoanPair('active');
        $actor = $this->makeStaff();

        $extended = app(LoanService::class)->extendLoan($borrowing, 7, $actor, 'Uji blueprint');

        $this->assertGreaterThan(now()->addDays(3)->toDateString(), $extended->due_date);
    }

    // ---------------------------------------------------------------
    // Model kondisi 3 nilai
    // ---------------------------------------------------------------

    public function test_loanable_conditions_are_good_and_fair_only(): void
    {
        $this->assertSame(['good', 'fair'], CopyCondition::loanableValues());
        $this->assertFalse(CopyCondition::from('damaged')->isLoanable());
        $this->assertTrue(CopyCondition::from('fair')->isLoanable());
    }

    public function test_checkout_rejects_damaged_copy(): void
    {
        $copy = $this->makeCopy('available', 'damaged');

        $this->assertErrorCode(
            fn () => app(CopyStatusService::class)->apply($copy, 'checkout', []),
            'COPY_NOT_LOANABLE'
        );
    }
}
