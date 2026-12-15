<?php

namespace App\Console\Commands;

use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyEvent;
use App\Models\Borrowing;
use App\Models\Location;
use App\Observers\BookCopyObserver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillBookCopies extends Command
{
    protected $signature = 'copies:backfill
        {--mode=draft : draft (default) atau verified}
        {--dry-run : hitung saja, tidak menulis apa pun}
        {--chunk=200 : jumlah judul per batch}
        {--link-active-loans : tautkan transaksi aktif ke eksemplar}';

    protected $description = 'Backfill book_copies dari books.stock (mode draft) dan opsional menautkan pinjaman aktif';

    private const ACTIVE_STATUSES = ['pending', 'active', 'overdue', 'waiting_return'];

    private const LOANABLE_STATUSES = ['pending_label', 'available'];

    /**
     * Blueprint v1.0: tanpa pending_label, kandidat pengaitan pinjaman
     * aktif hanya unit available.
     */
    private function loanableStatuses(): array
    {
        return ['available'];
    }

    public function handle(): int
    {
        $mode = (string) $this->option('mode');
        if (! in_array($mode, ['draft', 'verified'], true)) {
            $this->error("Mode tidak dikenal: {$mode}. Gunakan draft atau verified.");

            return self::FAILURE;
        }

        if ($mode === 'verified') {
            $this->error('Mode verified belum tersedia: menunggu verifikasi fisik (T7) dan observer stok (T6).');
            $this->line('Gunakan --mode=draft sesuai keputusan D-01.');

            return self::FAILURE;
        }

        if (! Schema::hasTable('book_copies') || ! Schema::hasTable('book_copy_events')) {
            $this->error('Tabel book_copies/book_copy_events belum ada. Jalankan F1 (migrate) lebih dulu.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $chunk = max(1, (int) $this->option('chunk'));
        $linkActive = (bool) $this->option('link-active-loans');

        $startedAt = microtime(true);
        $locationId = $this->unassignedLocationId();

        $booksScanned = 0;
        $copiesToCreate = 0;
        $copiesCreated = 0;
        $conflicts = 0;
        $skipped = 0;
        $stockZeroWithActiveLoan = 0;
        /** @var array<int,bool> $affected */
        $affected = [];

        $activeLoanCount = Borrowing::query()
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNull('book_copy_id')
            ->count();

        $lastId = 0;
        while (true) {
            $books = Book::query()
                ->where('id', '>', $lastId)
                ->orderBy('id')
                ->limit($chunk)
                ->get();

            if ($books->isEmpty()) {
                break;
            }

            foreach ($books as $book) {
                $lastId = $book->id;
                $booksScanned++;

                $target = (int) $book->stock;
                if ($target <= 0) {
                    $skipped++;
                    if ($this->bookHasActiveLoan($book->id)) {
                        $stockZeroWithActiveLoan++;
                    }

                    continue;
                }

                $existing = BookCopy::query()
                    ->where('book_id', $book->id)
                    ->pluck('copy_seq')
                    ->map(fn ($seq) => (int) $seq)
                    ->all();

                $planned = [];
                for ($seq = 1; $seq <= $target; $seq++) {
                    if (in_array($seq, $existing, true)) {
                        continue;
                    }
                    $planned[$seq] = $this->copyCode($book->id, $seq);
                }

                if ($planned === []) {
                    continue;
                }

                $takenCodes = BookCopy::query()
                    ->whereIn('copy_code', array_values($planned))
                    ->pluck('copy_code')
                    ->all();

                if ($takenCodes !== []) {
                    $conflicts += count($takenCodes);
                    $planned = array_filter(
                        $planned,
                        fn (string $code) => ! in_array($code, $takenCodes, true)
                    );
                }

                if ($planned === []) {
                    continue;
                }

                $copiesToCreate += count($planned);

                if ($dryRun) {
                    continue;
                }

                $written = DB::transaction(function () use ($book, $planned, $locationId) {
                    // T4 masih memakai books.stock sebagai target: tahan cache dulu.
                    BookCopyObserver::suppress();

                    try {
                        $batchUlid = (string) \Illuminate\Support\Str::ulid();
                        $created = 0;

                        foreach ($planned as $seq => $code) {
                            $copy = new BookCopy;
                            $copy->forceFill([
                                'ulid' => (string) \Illuminate\Support\Str::ulid(),
                                'copy_code' => $code,
                                'book_id' => $book->id,
                                'copy_seq' => $seq,
                                'location_id' => $locationId,
                                'circulation_status' => 'available', // kondisi good -> available (§4.3)
                                'condition' => 'good',
                                'notes' => 'backfill migration T4',
                            ])->save();

                            BookCopyEvent::create([
                                'book_copy_id' => $copy->id,
                                'event_type' => 'registered',
                                'from_status' => null,
                                'to_status' => $copy->circulation_status,
                                'actor_id' => null,
                                'actor_role' => 'system',
                                'reason' => 'backfill migration T4',
                                'metadata' => [
                                    'batch' => 'bf-t4',
                                    'source' => 'migration',
                                    'mode' => 'draft',
                                    'batch_ulid' => $batchUlid,
                                ],
                                'created_at' => now(),
                            ]);

                            $created++;
                        }

                        return $created;
                    } finally {
                        BookCopyObserver::restore();
                    }
                });

                if ($written > 0) {
                    $affected[$book->id] = true;
                }

                $copiesCreated += $written;
            }
        }

        $linked = 0;
        if ($linkActive && ! $dryRun) {
            $result = $this->linkActiveLoans();
            if ($result['error'] !== null) {
                $this->error($result['error']);

                return self::FAILURE;
            }
            $linked = $result['linked'];
        }

        if (! $dryRun) {
            foreach (array_keys($affected) as $affectedBookId) {
                BookCopyObserver::syncBook((int) $affectedBookId);
            }
        }

        $elapsed = microtime(true) - $startedAt;
        $estimate = $dryRun ? $elapsed * 1.5 : $elapsed;

        $this->newLine();
        $this->line('books scanned: '.$booksScanned);
        $this->line('copies to create: '.$copiesToCreate);
        $this->line('active loans to link: '.$activeLoanCount);
        $this->line('conflicts: '.$conflicts);
        $this->line('skipped (stock=0): '.$skipped);
        $this->line(sprintf('estimated duration: %.2fs%s', $estimate, $dryRun ? ' (estimasi dry-run)' : ''));

        if (! $dryRun) {
            $this->line('copies created: '.$copiesCreated);
            $this->line('active loans linked: '.$linked);
        } else {
            $this->line('dry-run: tidak ada data yang ditulis.');
        }

        if ($stockZeroWithActiveLoan > 0) {
            $this->warn("Peringatan: {$stockZeroWithActiveLoan} judul berstok 0 memiliki pinjaman aktif (audit A-02/A-03).");
        }

        if ($conflicts > 0) {
            $this->error("Ditemukan {$conflicts} konflik copy_code; backfill tidak lengkap.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function unassignedLocationId(): ?int
    {
        $location = Location::query()->firstOrCreate(
            ['code' => 'UNASSIGNED'],
            [
                'name' => 'Belum Ditentukan',
                'description' => 'Lokasi sementara untuk eksemplar yang belum ditempatkan.',
                'is_active' => true,
            ]
        );

        return $location->id;
    }

    private function bookHasActiveLoan(int $bookId): bool
    {
        return Borrowing::query()
            ->where('book_id', $bookId)
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->exists();
    }

    /**
     * @return array{linked:int,error:?string}
     */
    private function linkActiveLoans(): array
    {
        $linked = 0;
        $used = [];

        $active = Borrowing::query()
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNull('book_copy_id')
            ->orderBy('book_id')
            ->orderBy('id')
            ->get();

        foreach ($active as $borrowing) {
            try {
                DB::transaction(function () use ($borrowing, &$used) {
                    $candidate = BookCopy::query()
                        ->where('book_id', $borrowing->book_id)
                        ->whereIn('circulation_status', $this->loanableStatuses())
                        ->when($used !== [], fn ($q) => $q->whereNotIn('id', $used))
                        ->orderBy('copy_seq')
                        ->lockForUpdate()
                        ->first();

                    if ($candidate === null) {
                        throw new \RuntimeException('no-copy');
                    }

                    $from = $candidate->circulation_status;

                    $borrowing->forceFill(['book_copy_id' => $candidate->id])->save();
                    $candidate->forceFill(['circulation_status' => 'on_loan'])->save();
                    $used[] = $candidate->id;

                    BookCopyEvent::create([
                        'book_copy_id' => $candidate->id,
                        'event_type' => 'loaned',
                        'from_status' => $from,
                        'to_status' => 'on_loan',
                        'actor_id' => null,
                        'actor_role' => 'system',
                        'reason' => 'backfill-active-loan',
                        'metadata' => ['batch' => 'bf-t5', 'borrowing_id' => $borrowing->id],
                        'created_at' => now(),
                    ]);
                });
            } catch (\RuntimeException $e) {
                if ($e->getMessage() !== 'no-copy') {
                    throw $e;
                }

                return [
                    'linked' => $linked,
                    'error' => "Pinjaman aktif #{$borrowing->id} (buku {$borrowing->book_id}) tidak punya eksemplar tersedia. "
                        .'Hentikan (PRE-09) dan periksa stok fisik.',
                ];
            }

            $linked++;
        }

        return ['linked' => $linked, 'error' => null];
    }

    private function copyCode(int $bookId, int $seq): string
    {
        return sprintf('PIP-EX-%04d-%04d', $bookId, $seq);
    }
}
