<?php

namespace Tests\Feature;

use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Category;
use App\Models\Member;
use App\Models\MembershipType;
use App\Models\User;
use App\Services\Circulation\LoanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Menjamin LoanService adalah satu-satunya sumber aturan sirkulasi dan
 * bahwa stok tidak pernah negatif.
 */
class LoanServiceTest extends TestCase
{
    use RefreshDatabase;

    private LoanService $loans;

    protected function setUp(): void
    {
        parent::setUp();
        $this->loans = app(LoanService::class);
    }

    // ---------------------------------------------------------------
    // Helper
    // ---------------------------------------------------------------

    private function makeMember(array $overrides = []): Member
    {
        $type = MembershipType::firstOrCreate(
            ['code' => 'UMUM'],
            [
                'name' => 'Umum',
                'max_books' => $overrides['max_books'] ?? 2,
                'loan_duration_days' => 7,
                'max_renewals' => 1,
                'renewal_duration_days' => 7,
                'fine_per_day' => 1000,
                'is_active' => true,
            ]
        );

        return Member::createWithGeneratedId(array_merge([
            'user_id' => null,
            'membership_type_id' => $type->id,
            'account_type' => 'member',
            'name' => 'Anggota Uji',
            'email' => 'anggota'.uniqid().'@example.test',
            'phone' => '08123456789',
            'address' => 'Jl. Uji 1',
            'type' => 'Umum',
            'status' => 'active',
            'is_blocked_by_fine' => false,
            'fines' => 0,
        ], $overrides));
    }

    private function makeBook(int $stock = 1): Book
    {
        $category = Category::firstOrCreate(['name' => 'Uji'], ['description' => 'Kategori uji']);

        return Book::create([
            'title' => 'Buku Uji',
            'author' => 'Penulis',
            'publisher' => 'Penerbit Uji',
            'publish_year' => 2024,
            'isbn' => 'ISBN-'.uniqid(),
            'category_id' => $category->id,
            'stock' => $stock,
            'replacement_price' => 50000,
        ]);
    }

    private function makeStaff(): User
    {
        return User::create([
            'name' => 'Petugas',
            'email' => 'petugas'.uniqid().'@example.test',
            'password' => bcrypt('password'),
            'role' => 'admin',
            'status' => 'active',
        ]);
    }

    // ---------------------------------------------------------------
    // Stok
    // ---------------------------------------------------------------

    public function test_available_stock_is_derived_not_stored(): void
    {
        $book = $this->makeBook(3);
        $member = $this->makeMember();

        $this->assertSame(3, $this->loans->availableStock($book));

        $this->loans->createLoan($member, $book, $this->makeStaff(), autoConfirm: true);

        // Kolom stock TIDAK berubah saat peminjaman.
        $this->assertSame(3, $book->fresh()->stock);
        $this->assertSame(2, $this->loans->availableStock($book->fresh()));
    }

    public function test_borrowing_is_blocked_when_stock_exhausted(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();

        $this->loans->createLoan($this->makeMember(), $book, $staff, autoConfirm: true);

        $this->expectException(ValidationException::class);
        $this->loans->createLoan($this->makeMember(['name' => 'Anggota 2']), $book, $staff, autoConfirm: true);
    }

    public function test_stock_never_goes_negative_under_sequential_load(): void
    {
        $book = $this->makeBook(3);
        $staff = $this->makeStaff();

        $success = 0;
        $failed = 0;

        for ($i = 0; $i < 10; $i++) {
            try {
                $this->loans->createLoan(
                    $this->makeMember(['name' => "Anggota {$i}", 'phone' => "0810000{$i}"]),
                    $book,
                    $staff,
                    autoConfirm: true,
                );
                $success++;
            } catch (ValidationException) {
                $failed++;
            }
        }

        $this->assertSame(3, $success, 'Harus tepat 3 peminjaman berhasil sesuai stok');
        $this->assertSame(7, $failed);
        $this->assertSame(3, $book->fresh()->stock);
        $this->assertSame(0, $this->loans->availableStock($book->fresh()));

        // Tidak pernah ada lebih banyak pinjaman aktif daripada stok.
        $active = Borrowing::where('book_id', $book->id)
            ->whereIn('status', LoanService::ACTIVE_STATUSES)
            ->count();
        $this->assertLessThanOrEqual(3, $active);
    }

    // ---------------------------------------------------------------
    // Kuota anggota
    // ---------------------------------------------------------------

    public function test_member_quota_is_enforced(): void
    {
        $member = $this->makeMember(['max_books' => 2]);
        $staff = $this->makeStaff();

        $this->loans->createLoan($member, $this->makeBook(5), $staff, autoConfirm: true);
        $this->loans->createLoan($member, $this->makeBook(5), $staff, autoConfirm: true);

        $this->expectException(ValidationException::class);
        $this->loans->createLoan($member, $this->makeBook(5), $staff, autoConfirm: true);
    }

    public function test_same_book_cannot_be_borrowed_twice_by_same_member(): void
    {
        $member = $this->makeMember();
        $book = $this->makeBook(5);
        $staff = $this->makeStaff();

        $this->loans->createLoan($member, $book, $staff, autoConfirm: true);

        $this->expectException(ValidationException::class);
        $this->loans->createLoan($member, $book, $staff, autoConfirm: true);
    }

    // ---------------------------------------------------------------
    // Dua langkah vs satu langkah
    // ---------------------------------------------------------------

    public function test_default_mode_creates_pending_and_confirm_activates(): void
    {
        $book = $this->makeBook(1);
        $member = $this->makeMember();
        $staff = $this->makeStaff();

        $borrowing = $this->loans->createLoan($member, $book, $staff);
        $this->assertSame('pending', $borrowing->status);

        $confirmed = $this->loans->confirmLoan($borrowing, $staff, 'good');
        $this->assertSame('active', $confirmed->status);
        // BE-23: kondisi saat serah-terima kini benar-benar tersimpan.
        $this->assertSame('good', $confirmed->condition_on_loan);
    }

    public function test_auto_confirm_activates_immediately_and_records_condition(): void
    {
        $book = $this->makeBook(2);
        $member = $this->makeMember();

        $borrowing = $this->loans->createLoan(
            $member,
            $book,
            $this->makeStaff(),
            autoConfirm: true,
            conditionOnLoan: 'fair',
        );

        $this->assertSame('active', $borrowing->status);
        $this->assertSame('fair', $borrowing->condition_on_loan);
        $this->assertSame('web_staff', $borrowing->source);
    }

    public function test_pending_request_does_not_reserve_stock(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();

        // D-09: permintaan anggota bukan reservasi, stok tidak terkunci.
        $pending = $this->loans->createLoan($this->makeMember(), $book, $staff);
        $this->assertSame('pending', $pending->status);
        $this->assertSame(1, $this->loans->availableStock($book->fresh()));

        // Setelah unit benar-benar diserahkan, stok baru berkurang.
        $this->loans->confirmLoan($pending, $staff);
        $this->assertSame(0, $this->loans->availableStock($book->fresh()));

        $this->expectException(ValidationException::class);
        $this->loans->createLoan(
            $this->makeMember(['name' => 'Anggota 2', 'phone' => '08199']),
            $book,
            $staff,
            autoConfirm: true,
        );
    }

    public function test_confirm_revalidates_member_state_changed_while_pending(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();
        $member = $this->makeMember();

        $pending = $this->loans->createLoan($member, $book, $staff);

        // Di antara pengajuan dan konfirmasi, anggota terkena blokir denda
        // (FineManagementService menulis status ini saat denda timbul).
        $member->update(['is_blocked_by_fine' => true]);

        // Konfirmasi harus menolak, bukan meloloskan state yang sudah basi.
        $this->expectException(ValidationException::class);
        $this->loans->confirmLoan($pending, $staff, 'good');
    }

    // ---------------------------------------------------------------
    // Pengembalian
    // ---------------------------------------------------------------

    public function test_return_marks_returned_and_stores_condition(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();
        $borrowing = $this->loans->createLoan($this->makeMember(), $book, $staff, autoConfirm: true);

        $result = $this->loans->returnLoan($borrowing, 'poor', $staff);

        $this->assertSame('returned', $result['borrowing']->status);
        $this->assertSame('poor', $result['borrowing']->book_condition);
        $this->assertNotNull($result['borrowing']->received_by);
        // Stok tidak berubah untuk buku yang kembali.
        $this->assertSame(1, $book->fresh()->stock);
    }

    public function test_double_return_is_rejected(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();
        $borrowing = $this->loans->createLoan($this->makeMember(), $book, $staff, autoConfirm: true);

        $this->loans->returnLoan($borrowing, 'good', $staff);

        $this->expectException(\App\Exceptions\CopyTransitionException::class);
        $this->loans->returnLoan($borrowing->fresh(), 'good', $staff);
    }

    public function test_lost_book_decrements_stock_permanently(): void
    {
        $book = $this->makeBook(2);
        $staff = $this->makeStaff();
        $borrowing = $this->loans->createLoan($this->makeMember(), $book, $staff, autoConfirm: true);

        $this->loans->returnLoan($borrowing, 'lost', $staff);

        // Satu-satunya mutasi stok di sirkulasi.
        $this->assertSame(1, $book->fresh()->stock);
    }

    public function test_return_creates_fine_when_overdue(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();
        $borrowing = $this->loans->createLoan($this->makeMember(), $book, $staff, autoConfirm: true);

        // Mundurkan jatuh tempo 5 hari.
        $borrowing->update(['due_date' => now()->subDays(5)->toDateString()]);

        $result = $this->loans->returnLoan($borrowing->fresh(), 'good', $staff);

        $this->assertNotNull($result['fine_case']);
        $this->assertGreaterThan(0, $result['fine']);
    }

    // ---------------------------------------------------------------
    // Perpanjangan langsung
    // ---------------------------------------------------------------

    public function test_staff_can_extend_loan_directly(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();
        $borrowing = $this->loans->createLoan($this->makeMember(), $book, $staff, autoConfirm: true);

        $original = $borrowing->due_date->copy();
        $extended = $this->loans->extendLoan($borrowing, 7, $staff, 'Permintaan anggota');

        $this->assertSame(
            $original->addDays(7)->toDateString(),
            $extended->due_date->toDateString()
        );
        // Riwayat perpanjangan tercatat.
        $this->assertSame(1, $extended->extensionRequests()->count());
    }

    public function test_extension_is_capped_by_max_renewals(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();
        $borrowing = $this->loans->createLoan($this->makeMember(), $book, $staff, autoConfirm: true);

        $this->loans->extendLoan($borrowing, 7, $staff); // max_renewals = 1

        $this->expectException(ValidationException::class);
        $this->loans->extendLoan($borrowing->fresh(), 7, $staff);
    }

    // ---------------------------------------------------------------
    // Blokir denda
    // ---------------------------------------------------------------

    public function test_blocked_member_cannot_borrow(): void
    {
        $book = $this->makeBook(1);
        $member = $this->makeMember(['is_blocked_by_fine' => true]);

        $this->expectException(ValidationException::class);
        $this->loans->createLoan($member, $book, $this->makeStaff(), autoConfirm: true);
    }

    // ---------------------------------------------------------------
    // Quote (pratinjau tanpa menulis)
    // ---------------------------------------------------------------

    public function test_quote_does_not_write_anything(): void
    {
        $book = $this->makeBook(2);
        $member = $this->makeMember();

        $quote = $this->loans->quote($member, $book);

        $this->assertTrue($quote['eligible']);
        $this->assertSame(0, Borrowing::count(), 'Quote tidak boleh membuat baris');
    }

    public function test_quote_explains_why_member_is_ineligible(): void
    {
        $book = $this->makeBook(0);
        $quote = $this->loans->quote($this->makeMember(), $book);

        $this->assertFalse($quote['eligible']);
        $this->assertNotEmpty($quote['errors']);
    }

    // ---------------------------------------------------------------
    // Audit
    // ---------------------------------------------------------------

    public function test_mutations_are_audited_with_channel(): void
    {
        $book = $this->makeBook(1);
        $staff = $this->makeStaff();
        $borrowing = $this->loans->createLoan($this->makeMember(), $book, $staff, autoConfirm: true);
        $this->loans->returnLoan($borrowing, 'good', $staff);

        $this->assertDatabaseHas('transaction_audit_logs', [
            'action' => 'borrowing.created_confirmed',
            'subject_type' => 'Borrowing',
            'subject_id' => $borrowing->id,
            'channel' => 'web_staff',
        ]);

        $this->assertDatabaseHas('transaction_audit_logs', [
            'action' => 'borrowing.returned',
            'subject_id' => $borrowing->id,
        ]);
    }
}
