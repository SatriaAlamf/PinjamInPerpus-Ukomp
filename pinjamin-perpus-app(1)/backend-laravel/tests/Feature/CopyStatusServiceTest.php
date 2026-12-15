<?php

namespace Tests\Feature;

use App\Enums\CopyCondition;
use App\Enums\CopyStatus;
use App\Exceptions\CopyTransitionException;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyEvent;
use App\Models\Category;
use App\Services\Circulation\CopyStatusService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CopyStatusServiceTest extends TestCase
{
    use RefreshDatabase;

    private CopyStatusService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(CopyStatusService::class);
    }

    private function makeCopy(
        string $status = 'available',
        string $condition = 'good',
    ): BookCopy {        $category = Category::firstOrCreate(['name' => 'Status Category']);

        $book = Book::create([
            'title' => 'Buku Status '.random_int(1, 9999),
            'author' => 'Penulis',
            'publisher' => 'Penerbit',
            'publish_year' => 2024,
            'isbn' => 'STS-'.random_int(100000, 999999),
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

    private function assertErrorCode(callable $callback, string $code): void
    {
        try {
            $callback();
            $this->fail("Seharusnya melempar {$code}.");
        } catch (CopyTransitionException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    /** Blueprint §8: verify_label dihapus — selalu ditolak. */
    public function test_verify_label_is_rejected(): void
    {
        $copy = $this->makeCopy('available', 'good');

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'verify_label'),
            'UNKNOWN_ACTION'
        );
    }

    public function test_checkout_requires_loanable_condition(): void
    {
        $copy = $this->makeCopy('available', 'poor');

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'checkout'),
            'COPY_NOT_LOANABLE'
        );
    }

    public function test_checkout_moves_to_on_loan(): void
    {
        $copy = $this->makeCopy();

        $result = $this->service->apply($copy, 'checkout', ['metadata' => ['borrowing_id' => 77]]);

        $this->assertSame('on_loan', $result->circulation_status);
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'loaned',
        ]);
    }

    public function test_checkin_returned_good_moves_to_available(): void
    {
        $copy = $this->makeCopy('on_loan');

        $result = $this->service->apply($copy, 'checkin', [
            'outcome' => 'returned_good',
            'condition' => 'fair',
        ]);

        $this->assertSame('available', $result->circulation_status);
        $this->assertSame('fair', $result->condition);
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'returned',
            'to_status' => 'available',
        ]);
    }

    /** Blueprint K-2: foto kerusakan opsional — check-in rusak tetap sukses. */
    public function test_checkin_damaged_without_photo_succeeds(): void
    {
        $copy = $this->makeCopy('on_loan');

        $result = $this->service->apply($copy, 'checkin', [
            'outcome' => 'returned_damaged',
            'condition' => 'damaged',
        ]);

        $this->assertSame('maintenance', $result->circulation_status);
    }

    public function test_checkin_lost_moves_to_lost(): void
    {
        $copy = $this->makeCopy('on_loan');

        $result = $this->service->apply($copy, 'checkin', [
            'outcome' => 'lost',
            'condition' => 'good',
        ]);

        $this->assertSame('lost', $result->circulation_status);
    }

    public function test_checkin_requires_condition_and_valid_outcome(): void
    {
        $copy = $this->makeCopy('on_loan');

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'checkin', ['outcome' => 'returned_good']),
            'RETURN_CONDITION_REQUIRED'
        );

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'checkin', ['condition' => 'good']),
            'INVALID_OUTCOME'
        );
    }

    public function test_checkin_from_available_is_invalid(): void
    {
        $copy = $this->makeCopy('available');

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'checkin', [
                'outcome' => 'returned_good',
                'condition' => 'good',
            ]),
            'INVALID_TRANSITION'
        );
    }

    public function test_report_lost_requires_reason_and_sets_lost_timestamp(): void
    {
        $copy = $this->makeCopy();

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'report_lost', ['reason' => 'abc']),
            'REASON_REQUIRED'
        );

        $result = $this->service->apply($copy, 'report_lost', ['reason' => 'tidak ditemukan di rak']);

        $this->assertSame('lost', $result->circulation_status);
        $this->assertNotNull($result->lost_reported_at);
    }

    public function test_resolve_found_requires_condition_and_clears_lost_flag(): void
    {
        $copy = $this->makeCopy('lost');
        $copy->forceFill(['lost_reported_at' => now()->subDay()])->save();

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'resolve_found'),
            'CONDITION_REQUIRED'
        );

        $result = $this->service->apply($copy, 'resolve_found', ['condition' => 'fair']);

        $this->assertSame('available', $result->circulation_status);
        $this->assertNull($result->lost_reported_at);
        $this->assertSame('fair', $result->condition);
    }

    public function test_retire_requires_long_reason_and_typed_code(): void
    {
        $copy = $this->makeCopy();

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'retire', [
                'reason' => 'rusak',
                'confirm_code' => $copy->copy_code,
            ]),
            'REASON_REQUIRED'
        );

        $reason = 'Rusak berat dan tidak ekonomis untuk diperbaiki lagi.';

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'retire', [
                'reason' => $reason,
                'confirm_code' => 'PIP-EX-0000-0000',
            ]),
            'CONFIRMATION_MISMATCH'
        );

        $result = $this->service->apply($copy, 'retire', [
            'reason' => $reason,
            'confirm_code' => $copy->copy_code,
        ]);

        $this->assertSame('retired', $result->circulation_status);
        $this->assertNotNull($result->retired_at);
        $this->assertSame($reason, $result->retired_reason);
    }

    public function test_retired_is_terminal(): void
    {
        $copy = $this->makeCopy('retired');

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'verify_label'),
            'COPY_RETIRED'
        );
    }

    public function test_retire_from_lost_does_not_require_typed_code(): void
    {
        $copy = $this->makeCopy('lost');

        $result = $this->service->apply($copy, 'retire', [
            'reason' => 'Sudah lama hilang dan dihapus dari koleksi aktif.',
        ]);

        $this->assertSame('retired', $result->circulation_status);
    }

    public function test_complete_maintenance_returns_to_available(): void
    {
        $copy = $this->makeCopy('maintenance', 'poor');

        $result = $this->service->apply($copy, 'complete_maintenance', [
            'condition' => 'good',
            'metadata' => ['maintenance_id' => 9, 'layak' => true],
        ]);

        $this->assertSame('available', $result->circulation_status);
        $this->assertSame('good', $result->condition);
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'maintenance_completed',
        ]);
    }

    public function test_correct_return_requires_reason(): void
    {
        $copy = $this->makeCopy('on_loan');

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'correct_return', ['reason' => 'salah']),
            'REASON_REQUIRED'
        );

        $result = $this->service->apply($copy, 'correct_return', [
            'reason' => 'Salah menandai kembali, dikoreksi admin.',
            'actor_role' => 'admin',
        ]);

        $this->assertSame('available', $result->circulation_status);
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'manual_correction',
        ]);
    }

    public function test_renew_keeps_status_and_writes_extension_event(): void
    {
        $copy = $this->makeCopy('on_loan');

        $result = $this->service->apply($copy, 'renew', ['metadata' => ['days' => 7]]);

        $this->assertSame('on_loan', $result->circulation_status);
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'loan_extended',
        ]);
    }

    public function test_unknown_action_is_rejected(): void
    {
        $copy = $this->makeCopy();

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'teleport'),
            'UNKNOWN_ACTION'
        );
    }

    public function test_manual_correction_requires_target_and_reason(): void
    {
        $copy = $this->makeCopy('available');

        $this->assertErrorCode(
            fn () => $this->service->apply($copy, 'manual_correction', [
                'reason' => 'koreksi data lama',
            ]),
            'INVALID_TARGET_STATUS'
        );

        $result = $this->service->apply($copy, 'manual_correction', [
            'reason' => 'koreksi data lama setelah audit',
            'to_status' => CopyStatus::LOST->value,
            'actor_role' => 'admin',
        ]);

        $this->assertSame('lost', $result->circulation_status);
    }

    public function test_change_condition_downgrade_requires_reason(): void
    {
        $copy = $this->makeCopy('available', 'good');

        $this->assertErrorCode(
            fn () => $this->service->changeCondition($copy, CopyCondition::FAIR),
            'REASON_REQUIRED'
        );

        $result = $this->service->changeCondition($copy, CopyCondition::FAIR, [
            'reason' => 'sampul lepas saat inspeksi',
            'actor_role' => 'book_manager',
        ]);

        $this->assertSame('fair', $result->condition);
        $this->assertDatabaseHas('book_copy_events', [
            'book_copy_id' => $copy->id,
            'event_type' => 'condition_changed',
            'to_condition' => 'fair',
        ]);
    }

    public function test_change_condition_upgrade_requires_manager_role(): void
    {
        $copy = $this->makeCopy('available', 'poor');

        $this->assertErrorCode(
            fn () => $this->service->changeCondition($copy, CopyCondition::FAIR, ['actor_role' => 'kasir']),
            'CONDITION_UPGRADE_FORBIDDEN'
        );

        $result = $this->service->changeCondition($copy, CopyCondition::FAIR, [
            'reason' => 'selesai diperbaiki',
            'actor_role' => 'admin',
        ]);

        $this->assertSame('fair', $result->condition);
    }

    public function test_transition_writes_single_event_per_call(): void
    {
        $copy = $this->makeCopy();

        $this->service->apply($copy, 'checkout', ['actor_role' => 'kasir']);

        $this->assertSame(1, BookCopyEvent::where('book_copy_id', $copy->id)->count());
    }
}
