<?php

namespace App\Services\Circulation;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Enums\CopyCondition;
use App\Models\Member;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Fines\FineManagementService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Satu sumber aturan sirkulasi.
 *
 * Sebelumnya aturan peminjaman terduplikasi antara controller staf dan
 * controller mobile, dan tidak ada transaksi DB maupun row lock sama
 * sekali sehingga stok bisa negatif. Semua jalur (staf maupun anggota)
 * sekarang lewat service ini.
 *
 * Model stok yang dipertahankan:
 *   available_stock = max(0, books.stock - jumlah pinjaman aktif)
 * Tidak ada kolom available_stock tersimpan dan tidak ada tabel
 * book_copies/exemplar.
 */
class LoanService
{
    /** Status yang dianggap "masih di tangan anggota". */
    public const ACTIVE_STATUSES = ['pending', 'active', 'overdue', 'waiting_return'];

    /** Status yang benar-benar menahan satu eksemplar di luar rak. */
    public const ON_LOAN_STATUSES = ['active', 'overdue', 'waiting_return'];

    /** Kondisi buku yang sah. */
    public const CONDITIONS = ['good', 'fair', 'poor', 'damaged', 'lost'];

    public function __construct(
        private readonly FineManagementService $fineManagement,
        private readonly AuditLogger $audit,
        private readonly CopyStatusService $copyStatus,
        private readonly MaintenanceService $maintenance,
    ) {}

    // ---------------------------------------------------------------
    // Pembacaan (tanpa lock, tanpa efek samping)
    // ---------------------------------------------------------------

    /**
     * Hitung kelayakan peminjaman tanpa menulis apa pun.
     *
     * Dipakai endpoint pratinjau agar staf melihat konsekuensinya
     * sebelum menekan tombol.
     *
     * @return array<string,mixed>
     */
    public function quote(Member $member, Book $book): array
    {
        $activeLoans = $this->countActiveLoans($member);
        $maxBooks = $member->getMaxBooksAllowed();
        $available = $this->availableStock($book);
        $duration = $member->getBorrowDuration();
        $dueDate = Carbon::now()->startOfDay()->addDays($duration);

        $errors = [];

        if ($member->status !== 'active') {
            $errors[] = 'Anggota tidak aktif (status: '.$member->status.').';
        }

        if ($member->is_blocked_by_fine) {
            $errors[] = 'Anggota diblokir karena denda yang belum dibayar.';
        }

        if ($this->hasOutstandingFines($member)) {
            $errors[] = 'Anggota memiliki denda belum dibayar sebesar Rp '
                .number_format((float) $member->fines, 0, ',', '.').'.';
        }

        if ($activeLoans >= $maxBooks) {
            $errors[] = "Anggota telah mencapai batas maksimal peminjaman ({$maxBooks} buku).";
        }

        if ($available <= 0) {
            $errors[] = 'Stok buku tidak tersedia.';
        }

        if ($this->hasActiveLoanForBook($member, $book)) {
            $errors[] = 'Anggota sudah meminjam buku ini dan belum mengembalikannya.';
        }

        return [
            'eligible' => $errors === [],
            'errors' => $errors,
            'member' => [
                'id' => $member->id,
                'member_id' => $member->member_id,
                'name' => $member->name,
                'max_books' => $maxBooks,
                'active_loans' => $activeLoans,
                'remaining_quota' => max(0, $maxBooks - $activeLoans),
                'outstanding_fines' => (float) $member->fines,
                'blocked_by_fine' => (bool) $member->is_blocked_by_fine,
            ],
            'book' => [
                'id' => $book->id,
                'title' => $book->title,
                'stock' => (int) $book->stock,
                'available_stock' => $available,
            ],
            'loan' => [
                'duration_days' => $duration,
                'borrow_date' => Carbon::now()->toDateString(),
                'due_date' => $dueDate->toDateString(),
            ],
        ];
    }

    /**
     * Stok tersedia. Selalu turunan, tidak pernah kolom.
     */
    public function availableStock(Book $book): int
    {
        // Hanya unit yang benar-benar di luar rak yang mengurangi stok tersedia.
        $borrowed = Borrowing::where('book_id', $book->id)
            ->whereIn('status', self::ON_LOAN_STATUSES)
            ->count();

        return max(0, (int) $book->stock - $borrowed);
    }

    public function countActiveLoans(Member $member): int
    {
        return Borrowing::where('member_id', $member->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->count();
    }

    public function hasActiveLoanForBook(Member $member, Book $book): bool
    {
        return Borrowing::where('member_id', $member->id)
            ->where('book_id', $book->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->exists();
    }

    public function hasOutstandingFines(Member $member): bool
    {
        // Delegasi ke sumber aturan denda yang sudah ada agar tidak ada
        // definisi "denda belum dibayar" yang kedua.
        return $this->fineManagement->hasOutstandingFines($member);
    }

    // ---------------------------------------------------------------
    // Mutasi
    // ---------------------------------------------------------------

    /**
     * Buat peminjaman.
     *
     * @param  bool  $autoConfirm  true = langsung aktif (staf menyerahkan buku di meja)
     * @param  string|null  $channel  Kanal asal; null = ditentukan AuditLogger
     *
     * @throws ValidationException
     */
    public function createLoan(
        Member $member,
        Book $book,
        ?User $actor = null,
        bool $autoConfirm = false,
        ?string $conditionOnLoan = null,
        ?string $notes = null,
        ?string $channel = null,
        ?BookCopy $preferredCopy = null,
        ?string $loanBatchId = null,
        ?string $checkoutKey = null,
    ): Borrowing {
        return DB::transaction(function () use (
            $member, $book, $actor, $autoConfirm, $conditionOnLoan, $notes, $channel,
            $preferredCopy, $loanBatchId, $checkoutKey
        ) {
            // Urutan lock selalu books lalu members untuk menghindari deadlock.
            $lockedBook = Book::whereKey($book->id)->lockForUpdate()->firstOrFail();
            $lockedMember = Member::whereKey($member->id)->lockForUpdate()->firstOrFail();

            // Validasi ulang DI DALAM lock: data bisa berubah sejak request masuk.
            $this->assertCanBorrow($lockedMember, $lockedBook);

            if (config('copies.enforce_checkout')
                && $preferredCopy === null
                && $lockedBook->copies()->exists()) {
                throw ValidationException::withMessages([
                    'book_id' => 'Checkout wajib memilih eksemplar (scan label eksemplar).',
                ]);
            }

            $duration = $lockedMember->getBorrowDuration();
            $borrowDate = Carbon::now()->startOfDay();

            $borrowing = Borrowing::create([
                'member_id' => $lockedMember->id,
                'book_id' => $lockedBook->id,
                'borrow_date' => $borrowDate->toDateString(),
                'due_date' => $borrowDate->copy()->addDays($duration)->toDateString(),
                'status' => $autoConfirm ? 'active' : 'pending',
                'notes' => $notes,
                'processed_by' => $actor?->id,
                'condition_on_loan' => $autoConfirm
                    ? ($conditionOnLoan ?? 'good')
                    : null,
                'source' => $this->resolveSource($channel),
            ]);

            if ($autoConfirm) {
                $this->assignCopy($lockedBook, $borrowing, $actor, $preferredCopy, $loanBatchId, $checkoutKey);
            }

            $this->audit->log(
                action: $autoConfirm ? 'borrowing.created_confirmed' : 'borrowing.created',
                subject: $borrowing,
                after: $this->snapshot($borrowing),
                notes: $notes,
                channel: $channel,
                actor: $actor,
            );

            return $borrowing->fresh(['member', 'book']);
        });
    }

    /**
     * Aktifkan peminjaman berstatus pending.
     *
     * @throws ValidationException
     */
    public function confirmLoan(
        Borrowing $borrowing,
        ?User $actor = null,
        ?string $conditionOnLoan = null,
        ?string $channel = null,
    ): Borrowing {
        return DB::transaction(function () use ($borrowing, $actor, $conditionOnLoan, $channel) {
            $lockedBook = Book::whereKey($borrowing->book_id)->lockForUpdate()->firstOrFail();
            $lockedMember = Member::whereKey($borrowing->member_id)->lockForUpdate()->firstOrFail();
            $locked = Borrowing::whereKey($borrowing->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya peminjaman berstatus pending yang dapat dikonfirmasi.',
                ]);
            }

            // confirm() lama tidak memvalidasi ulang apa pun. Sekarang
            // stok, kuota, dan denda dicek lagi terhadap data terkini.
            $this->assertCanBorrow($lockedMember, $lockedBook, ignoreBorrowingId: $locked->id);

            $before = $this->snapshot($locked);

            $locked->update([
                'status' => 'active',
                'processed_by' => $actor?->id ?? $locked->processed_by,
                'condition_on_loan' => $conditionOnLoan ?? $locked->condition_on_loan ?? 'good',
            ]);

            if ($locked->book_copy_id === null) {
                $this->assignCopy($lockedBook, $locked, $actor);
            }

            $this->audit->log(
                action: 'borrowing.confirmed',
                subject: $locked,
                before: $before,
                after: $this->snapshot($locked->fresh()),
                channel: $channel,
                actor: $actor,
            );

            return $locked->fresh(['member', 'book']);
        });
    }

    /**
     * Batalkan peminjaman pending.
     */
    public function cancelLoan(
        Borrowing $borrowing,
        string $reason,
        ?User $actor = null,
        ?string $channel = null,
    ): Borrowing {
        return DB::transaction(function () use ($borrowing, $reason, $actor, $channel) {
            $locked = Borrowing::whereKey($borrowing->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'Hanya peminjaman berstatus pending yang dapat ditolak.',
                ]);
            }

            $before = $this->snapshot($locked);

            $locked->update([
                'status' => 'cancelled',
                'notes' => $reason,
                'processed_by' => $actor?->id ?? $locked->processed_by,
            ]);

            $this->audit->log(
                action: 'borrowing.cancelled',
                subject: $locked,
                before: $before,
                after: $this->snapshot($locked->fresh()),
                notes: $reason,
                channel: $channel,
                actor: $actor,
            );

            return $locked->fresh(['member', 'book']);
        });
    }

    /**
     * Terima pengembalian buku.
     *
     * Status TIDAK diubah sebelum denda dibuat. Keduanya commit bersama
     * sehingga tidak mungkin ada pinjaman "returned" tanpa denda.
     *
     * @return array{borrowing:Borrowing,fine_case:\App\Models\FineCase|null,fine:int}
     *
     * @throws ValidationException
     */
    public function returnLoan(
        Borrowing $borrowing,
        string $bookCondition = 'good',
        ?User $actor = null,
        ?string $channel = null,
        array $photos = [],
        ?string $idempotencyKey = null,
    ): array {
        if (! in_array($bookCondition, self::CONDITIONS, true)) {
            throw ValidationException::withMessages([
                'book_condition' => 'Kondisi buku tidak valid.',
            ]);
        }

        return DB::transaction(function () use ($borrowing, $bookCondition, $actor, $channel, $photos, $idempotencyKey) {
            // Blueprint v1.0 §17-14: pengiriman ulang pengembalian dengan
            // kunci yang sama mengembalikan hasil pertama (replay), bukan
            // error — aman terhadap jaringan terputus dan klik ganda.
            // Kunci dipakai ulang pada transaksi BERBEDA = salah klien;
            // biarkan jatuh ke validasi normal.
            if ($idempotencyKey !== null && $idempotencyKey !== '') {
                $replay = Borrowing::query()
                    ->where('return_idempotency_key', $idempotencyKey)
                    ->where('status', 'returned')
                    ->whereKey($borrowing->id)
                    ->first();

                if ($replay !== null) {
                    return [
                        'borrowing' => $replay->fresh(['member', 'book']),
                        'fine_case' => null,
                        'fine' => (int) $replay->fine,
                        'replay' => true,
                    ];
                }
            }

            $lockedBook = Book::whereKey($borrowing->book_id)->lockForUpdate()->firstOrFail();
            $lockedMember = Member::whereKey($borrowing->member_id)->lockForUpdate()->firstOrFail();
            $locked = Borrowing::whereKey($borrowing->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['active', 'overdue', 'waiting_return'], true)) {
                // Kontrak baru: pengembalian ganda memakai 409 + kode stabil
                // agar aplikasi dapat menampilkan pesan yang tepat.
                if ($locked->status === 'returned') {
                    throw new \App\Exceptions\CopyTransitionException(
                        'DOUBLE_RETURN',
                        'Transaksi ini sudah dikembalikan sebelumnya.',
                        ['borrowing_id' => $locked->id, 'return_date' => $locked->return_date?->toDateString()],
                        409
                    );
                }

                throw ValidationException::withMessages([
                    'status' => 'Buku ini tidak dalam status dipinjam.',
                ]);
            }

            $before = $this->snapshot($locked);

            // 1. Tutup pinjaman lebih dulu agar generateFromReturn membaca
            //    return_date yang benar saat menghitung denda keterlambatan.
            $locked->update([
                'status' => 'returned',
                'return_date' => Carbon::now()->toDateString(),
                'book_condition' => $bookCondition,
                'fine' => 0,
                'processed_by' => $actor?->id ?? $locked->processed_by,
                'received_by' => $actor?->id,
                'return_idempotency_key' => $idempotencyKey !== null && $idempotencyKey !== ''
                    ? $idempotencyKey
                    : $locked->return_idempotency_key,
            ]);

            // 2. Buat denda (punya transaksi sendiri, akan ikut rollback
            //    bila transaksi luar gagal pada database yang mendukung).
            $fineCase = $this->fineManagement->generateFromReturn(
                $locked->fresh(),
                $bookCondition,
                $actor?->id,
            );

            // 3. Eksemplar fisik (bila ada) mengikuti hasil inspeksi check-in.
            $maintenanceCase = null;
            if ($locked->book_copy_id !== null) {
                $releasedCopy = $this->releaseCopy($locked, $bookCondition, $photos, $actor);

                // Blueprint v1.0 §9.2: kerusakan otomatis membuka kasus
                // pemeliharaan — petugas tidak perlu keluar dari Sirkulasi.
                if ($releasedCopy !== null && $releasedCopy->circulation_status === 'maintenance') {
                    $maintenanceCase = $this->maintenance->createFromReturn(
                        $locked,
                        $releasedCopy,
                        $bookCondition === 'lost' ? 'damaged' : $bookCondition,
                        $photos,
                        $actor,
                    );
                }
            }

            // 4. Buku hilang TANPA eksemplar mengurangi stok permanen (jalur legacy).
            //    Bila eksemplar ada, cache stok sudah dihitung ulang oleh observer.
            if ($bookCondition === 'lost' && $locked->book_copy_id === null) {
                $lockedBook->decrement('stock');
            }

            $this->audit->log(
                action: 'borrowing.returned',
                subject: $locked,
                before: $before,
                after: $this->snapshot($locked->fresh()),
                notes: $bookCondition !== 'good' ? 'Kondisi kembali: '.$bookCondition : null,
                channel: $channel,
                actor: $actor,
            );

            return [
                'borrowing' => $locked->fresh(['member', 'book']),
                'fine_case' => $fineCase,
                'fine' => $fineCase?->subtotal_amount ?? 0,
                'maintenance_case' => $maintenanceCase?->only(['id', 'status', 'repair_status', 'description']),
            ];
        });
    }

    /**
     * Perpanjang pinjaman langsung oleh staf.
     *
     * Menutup celah BE-07: sebelumnya staf hanya bisa menyetujui
     * pengajuan anggota, tidak bisa memperpanjang sendiri.
     *
     * @throws ValidationException
     */
    public function extendLoan(
        Borrowing $borrowing,
        int $days,
        ?User $actor = null,
        ?string $reason = null,
        ?string $channel = null,
    ): Borrowing {
        return DB::transaction(function () use ($borrowing, $days, $actor, $reason, $channel) {
            $lockedBook = Book::whereKey($borrowing->book_id)->lockForUpdate()->firstOrFail();
            $locked = Borrowing::whereKey($borrowing->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, ['active', 'overdue'], true)) {
                throw ValidationException::withMessages([
                    'status' => 'Hanya peminjaman aktif atau terlambat yang dapat diperpanjang.',
                ]);
            }

            if ($days < 1 || $days > 90) {
                throw ValidationException::withMessages([
                    'days' => 'Durasi perpanjangan harus antara 1 dan 90 hari.',
                ]);
            }

            // Blueprint v1.0 / D-Q10: aturan tunggal untuk semua jalur —
            // pinjaman yang sudah terlambat tidak dapat diperpanjang.
            if ($locked->status === 'overdue') {
                throw ValidationException::withMessages([
                    'status' => 'Pinjaman yang sudah terlambat tidak dapat diperpanjang. Selesaikan pengembalian dan denda terlebih dahulu.',
                ]);
            }

            // Batas jumlah perpanjangan diambil dari tipe keanggotaan,
            // dengan fallback ke setting global bila belum dikonfigurasi.
            $maxRenewals = $locked->extensionRequests()->count();
            $limit = $locked->member?->getMaxRenewals()
                ?? (int) \App\Models\Setting::get('max_extensions', 2);

            if ($maxRenewals >= $limit) {
                throw ValidationException::withMessages([
                    'extensions' => "Batas perpanjangan sudah tercapai ({$limit} kali).",
                ]);
            }

            $before = $this->snapshot($locked);

            $locked->update([
                'due_date' => Carbon::parse($locked->due_date)->addDays($days)->toDateString(),
                'status' => $locked->status === 'overdue' ? 'overdue' : 'active',
            ]);

            // Catat perpanjangan langsung sebagai extension_request yang
            // sudah disetujui, agar riwayat perpanjangan tetap satu tabel.
            $locked->extensionRequests()->create([
                'member_id' => $locked->member_id,
                'request_date' => now(),
                'current_due_date' => Carbon::parse($before['due_date'])->toDateString(),
                'requested_due_date' => Carbon::parse($locked->due_date)->toDateString(),
                'new_due_date' => Carbon::parse($locked->due_date)->toDateString(),
                'extension_days' => $days,
                'requested_days' => $days,
                'reason' => $reason ?: 'Perpanjangan langsung oleh petugas',
                'status' => 'approved',
                'processed_by' => $actor?->id,
                'processed_date' => now(),
                'source' => $this->resolveSource($channel),
            ]);

            $this->audit->log(
                action: 'borrowing.extended',
                subject: $locked,
                before: $before,
                after: $this->snapshot($locked->fresh()),
                notes: $reason,
                channel: $channel,
                actor: $actor,
            );

            if ($locked->book_copy_id !== null) {
                $copy = BookCopy::query()->whereKey($locked->book_copy_id)->first();
                if ($copy !== null) {
                    $this->copyStatus->apply($copy, 'renew', [
                        'actor_id' => $actor?->id,
                        'actor_role' => $actor?->role,
                        'metadata' => [
                            'borrowing_id' => $locked->id,
                            'days' => $days,
                            'new_due_date' => $locked->due_date,
                        ],
                    ]);
                }
            }

            return $locked->fresh(['member', 'book']);
        });
    }

    // ---------------------------------------------------------------
    // Internal
    // ---------------------------------------------------------------

    /**
     * Pilih dan ikat eksemplar fisik ke peminjaman (bila ada).
     *
     * Bila judul belum punya eksemplar (data pra-backfill), transaksi tetap
     * berjalan seperti sebelumnya dengan `book_copy_id = NULL`.
     *
     * @throws ValidationException
     */
    private function assignCopy(
        Book $book,
        Borrowing $borrowing,
        ?User $actor = null,
        ?BookCopy $preferred = null,
        ?string $loanBatchId = null,
        ?string $checkoutKey = null,
    ): ?BookCopy {
        $query = BookCopy::query()
            ->where('book_id', $book->id)
            ->where('circulation_status', 'available')
            ->whereIn('condition', CopyCondition::loanableValues())
            ->orderBy('copy_seq')
            ->lockForUpdate();

        if ($preferred !== null) {
            $query->whereKey($preferred->id);
        }

        $copy = $query->first();

        if ($copy === null) {
            if ($preferred !== null) {
                throw ValidationException::withMessages([
                    'copy_code' => 'Eksemplar yang dipilih tidak tersedia untuk dipinjam.',
                ]);
            }

            return null;
        }

        $attributes = ['book_copy_id' => $copy->id];
        if ($loanBatchId !== null) {
            $attributes['loan_batch_id'] = $loanBatchId;
        }
        if ($checkoutKey !== null) {
            $attributes['checkout_key'] = $checkoutKey;
        }

        $borrowing->forceFill($attributes)->save();

        $this->copyStatus->apply($copy, 'checkout', [
            'actor_id' => $actor?->id,
            'actor_role' => $actor?->role,
            'metadata' => [
                'borrowing_id' => $borrowing->id,
                'loan_batch_id' => $loanBatchId,
                'member_id' => $borrowing->member_id,
            ],
        ]);

        return $copy->fresh();
    }

    /**
     * Kembalikan eksemplar sesuai hasil inspeksi check-in (T-06/T-07/T-08).
     *
     * @param  array<int,string>  $photos
     */
    private function releaseCopy(
        Borrowing $borrowing,
        string $bookCondition,
        array $photos,
        ?User $actor,
    ): ?BookCopy {
        $copy = BookCopy::query()->whereKey($borrowing->book_copy_id)->lockForUpdate()->first();

        if ($copy === null || $copy->circulation_status !== 'on_loan') {
            return null;
        }

        $outcome = match (true) {
            $bookCondition === 'lost' => 'lost',
            in_array($bookCondition, ['poor', 'damaged'], true) => 'returned_damaged',
            default => 'returned_good',
        };

        $observed = $bookCondition === 'lost' ? $copy->condition : $bookCondition;

        $updated = $this->copyStatus->apply($copy, 'checkin', [
            'outcome' => $outcome,
            'condition' => $observed,
            'photos' => $photos,
            'actor_id' => $actor?->id,
            'actor_role' => $actor?->role,
            'metadata' => [
                'borrowing_id' => $borrowing->id,
                'outcome' => $outcome,
                'photos' => $photos,
            ],
        ]);

        return $updated;
    }

    /**
     * Pastikan anggota boleh meminjam buku ini. Dipanggil hanya di dalam lock.
     *
     * @throws ValidationException
     */
    private function assertCanBorrow(Member $member, Book $book, ?int $ignoreBorrowingId = null): void
    {
        if ($member->status !== 'active') {
            throw ValidationException::withMessages([
                'member_id' => 'Anggota tidak aktif.',
            ]);
        }

        if ($member->is_blocked_by_fine) {
            throw ValidationException::withMessages([
                'member_id' => 'Anggota diblokir karena denda yang belum dibayar.',
            ]);
        }

        if ($this->hasOutstandingFines($member)) {
            throw ValidationException::withMessages([
                'member_id' => 'Anggota memiliki denda yang belum dibayar.',
            ]);
        }

        $activeLoans = Borrowing::where('member_id', $member->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->when($ignoreBorrowingId, fn ($q) => $q->where('id', '!=', $ignoreBorrowingId))
            ->count();

        if ($activeLoans >= $member->getMaxBooksAllowed()) {
            throw ValidationException::withMessages([
                'member_id' => 'Anggota telah mencapai batas maksimal peminjaman ('
                    .$member->getMaxBooksAllowed().' buku).',
            ]);
        }

        // Hitung ulang di dalam lock: inilah yang menutup TOCTOU.
        // Permintaan `pending` tidak menahan stok (tanpa reservasi, D-09).
        $borrowed = Borrowing::where('book_id', $book->id)
            ->whereIn('status', self::ON_LOAN_STATUSES)
            ->when($ignoreBorrowingId, fn ($q) => $q->where('id', '!=', $ignoreBorrowingId))
            ->count();

        if ($borrowed >= (int) $book->stock) {
            throw ValidationException::withMessages([
                'book_id' => 'Stok buku tidak tersedia.',
            ]);
        }

        $duplicate = Borrowing::where('member_id', $member->id)
            ->where('book_id', $book->id)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->when($ignoreBorrowingId, fn ($q) => $q->where('id', '!=', $ignoreBorrowingId))
            ->exists();

        if ($duplicate) {
            throw ValidationException::withMessages([
                'book_id' => 'Anggota sudah meminjam buku ini dan belum mengembalikannya.',
            ]);
        }
    }

    /**
     * @return array<string,mixed>
     */
    private function snapshot(Borrowing $borrowing): array
    {
        return [
            'id' => $borrowing->id,
            'status' => $borrowing->status,
            'member_id' => $borrowing->member_id,
            'book_id' => $borrowing->book_id,
            'borrow_date' => optional($borrowing->borrow_date)->toDateString(),
            'due_date' => optional($borrowing->due_date)->toDateString(),
            'return_date' => optional($borrowing->return_date)->toDateString(),
            'book_condition' => $borrowing->book_condition,
            'fine' => (int) $borrowing->fine,
        ];
    }

    private function resolveSource(?string $channel): string
    {
        return match ($channel) {
            'mobile' => 'mobile',
            'web_staff', 'staff' => 'web_staff',
            'system' => 'system',
            default => 'web_staff',
        };
    }
}
