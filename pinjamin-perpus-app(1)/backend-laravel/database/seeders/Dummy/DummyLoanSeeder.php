<?php

namespace Database\Seeders\Dummy;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Borrowing;
use App\Models\FineCase;
use App\Models\User;
use App\Services\Circulation\LoanService;
use App\Services\Fines\FineManagementService;
use Carbon\Carbon;
use Database\Seeders\Dummy\Concerns\UsesDummyData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Simulasi sirkulasi: peminjaman selesai, aktif, terlambat, perpanjangan,
 * permintaan pending, dan denda yang mengikuti business logic.
 *
 * Waktu disimulasikan dengan Carbon::setTestNow supaya LoanService menulis
 * tanggal yang kronologis tanpa melewati validasi.
 */
class DummyLoanSeeder extends Seeder
{
    use UsesDummyData;

    private const CONDITIONS = ['good' => 82, 'fair' => 12, 'poor' => 4, 'damaged' => 2];

    public function run(): void
    {
        mt_srand(778899);

        /** @var LoanService $loans */
        $loans = app(LoanService::class);
        /** @var FineManagementService $fines */
        $fines = app(FineManagementService::class);

        $staff = User::query()->whereIn('role', ['kasir', 'petugas', 'staff'])->orderBy('id')->first()
            ?? User::query()->where('role', 'admin')->first();

        $members = $this->dummyMembers()->shuffle();
        $books = Book::query()->has('copies')->orderBy('id')->get();

        if ($staff === null || $members->isEmpty() || $books->isEmpty()) {
            return;
        }

        $total = $members->count();
        $completedCount = max(1, (int) round($total * 0.55));

        $this->seedCompletedLoans($loans, $members->take($completedCount), $books, $staff);

        // Beri jeda supaya denda yang baru muncul tidak memblokir langkah lain.
        $this->seedActiveLoans($loans, $members->slice($completedCount, 6)->values(), $books, $staff);
        $this->seedPendingRequests($loans, $members->slice($completedCount + 6, 2)->values(), $books);

        $this->seedManualFines($fines, $members->shuffle()->take(4)->values(), $staff);
        $this->seedFinePayments($fines, $staff);
        $this->repairOrphanCopies();

        Carbon::setTestNow();
    }

    /**
     * @param  Collection<int,User>  $members
     * @param  Collection<int,Book>  $books
     */
    private function seedCompletedLoans(LoanService $loans, Collection $members, Collection $books, User $staff): void
    {
        foreach ($members as $user) {
            $member = $user->member;
            if ($member === null) {
                continue;
            }

            $total = mt_rand(1, 3);
            $cursor = Carbon::now()->subDays(mt_rand(120, 170));

            for ($i = 0; $i < $total; $i++) {
                $book = $books->random();
                $borrowAt = $cursor->copy()->addDays(mt_rand(1, 12))->setTime(mt_rand(9, 16), mt_rand(0, 59));

                if ($borrowAt->greaterThan(Carbon::now()->subDays(2))) {
                    break;
                }

                if (! $this->hasAvailableCopy($book)) {
                    continue;
                }

                Carbon::setTestNow($borrowAt);

                try {
                    $borrowing = $loans->createLoan(
                        member: $member,
                        book: $book,
                        actor: $staff,
                        autoConfirm: true,
                        conditionOnLoan: 'good',
                        notes: $this->chance(25) ? 'Dipinjam langsung di meja sirkulasi.' : null,
                        channel: 'staff',
                    );
                } catch (\Throwable $e) {
                    $this->noteSkip('createLoan(completed)', $e);
                    Carbon::setTestNow();
                    continue;
                }

                // Sebagian pinjaman diperpanjang sekali oleh petugas.
                if ($this->chance(18)) {
                    Carbon::setTestNow($borrowAt->copy()->addDays(mt_rand(2, 5)));
                    try {
                        $loans->extendLoan($borrowing, 7, $staff, 'Permintaan perpanjangan anggota');
                    } catch (\Throwable) {
                        // abaikan bila sudah lewat jatuh tempo
                    }
                }

                $due = Carbon::parse($borrowing->fresh()->due_date);
                $returnAt = $this->chance(32)
                    ? $due->copy()->addDays(mt_rand(1, 9))->setTime(mt_rand(9, 17), mt_rand(0, 59))
                    : $borrowAt->copy()->addDays(mt_rand(3, max(4, (int) $borrowAt->diffInDays($due))))->setTime(mt_rand(9, 17), mt_rand(0, 59));

                if ($returnAt->greaterThan(Carbon::now())) {
                    $returnAt = Carbon::now()->subHours(mt_rand(2, 40));
                }

                Carbon::setTestNow($returnAt);

                try {
                    $loans->returnLoan($borrowing, $this->weightedCondition(), $staff, 'staff');
                } catch (\Throwable $e) {
                    $this->noteSkip('returnLoan', $e);
                }

                Carbon::setTestNow();
                $cursor = $returnAt->copy()->addDays(mt_rand(3, 20));
            }
        }
    }

    /**
     * @param  Collection<int,User>  $members
     * @param  Collection<int,Book>  $books
     */
    private function seedActiveLoans(LoanService $loans, Collection $members, Collection $books, User $staff): void
    {
        foreach ($members as $user) {
            $member = $user->member;
            if ($member === null || $member->is_blocked_by_fine) {
                continue;
            }

            $total = $this->chance(30) ? 2 : 1;
            $done = 0;

            foreach ($books->shuffle() as $book) {
                if ($done >= $total) {
                    break;
                }

                if (! $this->hasAvailableCopy($book)) {
                    continue;
                }

                // Sepertiga pinjaman aktif sengaja sudah lewat jatuh tempo.
                $overdue = $this->chance(30);
                $borrowAt = Carbon::now()
                    ->subDays($overdue ? mt_rand(22, 34) : mt_rand(1, 12))
                    ->setTime(mt_rand(9, 16), mt_rand(0, 59));

                Carbon::setTestNow($borrowAt);

                try {
                    $borrowing = $loans->createLoan(
                        member: $member,
                        book: $book,
                        actor: $staff,
                        autoConfirm: true,
                        conditionOnLoan: 'good',
                        channel: 'staff',
                    );
                } catch (\Throwable $e) {
                    $this->noteSkip('createLoan(active)', $e);
                    Carbon::setTestNow();
                    continue;
                }

                Carbon::setTestNow();

                if ($overdue) {
                    $borrowing->update(['status' => 'overdue']);
                }

                $done++;
            }
        }

        // Satu transaksi sedang menunggu konfirmasi pengembalian.
        $waiting = Borrowing::query()->where('status', 'active')->orderByDesc('id')->first();
        if ($waiting !== null) {
            $waiting->update(['status' => 'waiting_return']);
        }
    }

    /**
     * @param  Collection<int,User>  $members
     * @param  Collection<int,Book>  $books
     */
    private function seedPendingRequests(LoanService $loans, Collection $members, Collection $books): void
    {
        foreach ($members as $user) {
            $member = $user->member;
            if ($member === null) {
                continue;
            }

            Carbon::setTestNow(Carbon::now()->subDays(mt_rand(1, 4))->setTime(mt_rand(8, 20), mt_rand(0, 59)));

            try {
                $loans->createLoan(
                    member: $member,
                    book: $books->random(),
                    actor: null,
                    autoConfirm: false,
                    notes: 'Diajukan dari aplikasi mobile, menunggu konfirmasi petugas.',
                    channel: 'mobile',
                );
            } catch (\Throwable) {
                // stok/kuota tidak memenuhi
            }

            Carbon::setTestNow();
        }
    }

    /**
     * @param  Collection<int,User>  $members
     */
    private function seedManualFines(FineManagementService $fines, Collection $members, User $staff): void
    {
        foreach ($members as $index => $user) {
            $member = $user->member;
            if ($member === null) {
                continue;
            }

            $isLost = $index === 0;
            $amount = $isLost ? 85000 : mt_rand(5000, 20000);

            try {
                $fines->createManualFine(
                    $member,
                    [[
                        'type' => $isLost ? 'lost' : 'damage',
                        'calculation_mode' => 'fixed',
                        'description' => $isLost
                            ? 'Buku hilang saat dipinjam, diganti sesuai harga penggantian.'
                            : 'Sampul belakang rusak ringan dan perlu diperbaiki.',
                        'quantity' => 1,
                        'unit_amount' => $amount,
                        'amount' => $amount,
                    ]],
                    $staff->id,
                    $isLost ? 'Laporan kehilangan dari anggota.' : 'Hasil pemeriksaan kondisi saat pengembalian.',
                );
            } catch (\Throwable) {
                continue;
            }
        }
    }

    private function seedFinePayments(FineManagementService $fines, User $staff): void
    {
        $cases = FineCase::query()
            ->whereIn('status', ['unpaid', 'pending', 'partially_paid'])
            ->orderBy('id')
            ->limit(12)
            ->get();

        $paid = 0;

        foreach ($cases as $case) {
            // Sisakan sebagian kasus tanpa pembayaran agar status bervariasi.
            if ($paid >= 2) {
                break;
            }

            $amount = (int) $case->outstanding_amount > 0
                ? (int) $case->outstanding_amount
                : (int) $case->subtotal_amount;

            if ($amount <= 0) {
                continue;
            }

            // Satu kasus dibayar sebagian untuk menguji status partially_paid.
            if ($paid === 1 && $amount > 10000) {
                $amount = (int) floor($amount / 2);
            }

            try {
                $fines->applyManualPayment(
                    $case,
                    $amount,
                    $this->pick(['cash', 'transfer', 'qris']),
                    $staff->id,
                    'Pembayaran diterima di meja sirkulasi.',
                );
            } catch (\Throwable) {
                continue;
            }

            $paid++;
        }

        // Satu kasus dibiarkan menunggu penyelesaian gateway pembayaran.
        FineCase::query()
            ->where('status', 'unpaid')
            ->orderByDesc('id')
            ->limit(1)
            ->update(['status' => 'pending']);
    }

    private function hasAvailableCopy(Book $book): bool
    {
        return BookCopy::query()
            ->where('book_id', $book->id)
            ->where('circulation_status', 'available')
            ->exists();
    }

    private function noteSkip(string $context, \Throwable $e): void
    {
        Log::debug('[dummy:seed] '.$context.' dilewati: '.$e->getMessage());
    }

    /**
     * Rapikan eksemplar yang tertinggal "on_loan" tanpa transaksi aktif
     * (sisa data lama sebelum data dummy dibuat).
     */
    private function repairOrphanCopies(): void
    {
        $orphans = BookCopy::query()
            ->where('circulation_status', 'on_loan')
            ->whereNotExists(function ($query) {
                $query->select(\Illuminate\Support\Facades\DB::raw(1))
                    ->from('borrowings')
                    ->whereColumn('borrowings.book_copy_id', 'book_copies.id')
                    ->whereIn('borrowings.status', ['pending', 'active', 'overdue', 'waiting_return']);
            })
            ->get();

        foreach ($orphans as $copy) {
            $copy->update(['circulation_status' => 'available']);
        }
    }

    private function weightedCondition(): string
    {
        $roll = mt_rand(1, 100);
        $cumulative = 0;

        foreach (self::CONDITIONS as $condition => $weight) {
            $cumulative += $weight;
            if ($roll <= $cumulative) {
                return $condition;
            }
        }

        return 'good';
    }
}
