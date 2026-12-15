<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class VerifyBookCopies extends Command
{
    protected $signature = 'copies:verify
        {--limit=20 : jumlah baris contoh yang ditampilkan per kegagalan}';

    protected $description = 'Verifikasi V-1..V-5 + duplikat untuk gerbang G-1 koleksi eksemplar';

    private const ACTIVE_STATUSES = ['pending', 'active', 'overdue', 'waiting_return'];

    public function handle(): int
    {
        if (! Schema::hasTable('book_copies') || ! Schema::hasTable('book_copy_events')) {
            $this->error('Tabel book_copies/book_copy_events belum ada. Jalankan F1 (migrate) lebih dulu.');

            return self::FAILURE;
        }

        $limit = max(1, (int) $this->option('limit'));
        $rows = [];
        $failed = 0;

        $checks = [
            'V-1' => [$this->checkStockVsCopies($limit), 'stock judul = jumlah salinan'],
            'V-2' => [$this->checkActiveLoansWithoutCopy($limit), 'pinjaman aktif punya book_copy_id'],
            'V-3' => [$this->checkDuplicateActiveCopy($limit), 'satu salinan tidak dipinjam dua kali'],
            'V-4' => [$this->checkStockCache($limit), 'cache stock = salinan non-retired/lost'],
            'V-5' => [$this->checkCopiesWithoutEvent($limit), 'setiap salinan punya event registered'],
            'D-1' => [$this->checkDuplicateCopyCode($limit), 'copy_code unik'],
            'D-2' => [$this->checkDuplicateBookSeq($limit), 'book_id + copy_seq unik'],
            'D-3' => [$this->checkUnknownStatus($limit), 'tidak ada status di luar enum'],
        ];

        foreach ($checks as $id => [$result, $label]) {
            if ($result['skipped'] ?? false) {
                $rows[] = [$id, $label, 'SKIP', $result['note']];

                continue;
            }

            $ok = $result['count'] === 0;
            if (! $ok) {
                $failed++;
            }

            $rows[] = [
                $id,
                $label,
                $ok ? 'PASS' : 'FAIL',
                $ok
                    ? '0 temuan'
                    : $result['count'].' temuan'.($result['sample'] !== []
                        ? ': '.implode(', ', array_slice($result['sample'], 0, 5))
                        : ''),
            ];
        }

        $this->table(['Cek', 'Aturan', 'Hasil', 'Detail'], $rows);

        if ($failed > 0) {
            $this->error("G-1 BELUM lulus: {$failed} cek gagal.");

            return self::FAILURE;
        }

        $this->info('G-1 lulus untuk V-1..V-5 dan pemeriksaan duplikat.');

        return self::SUCCESS;
    }

    /**
     * @return array{count:int,sample:array<int,string>}
     */
    private function checkStockVsCopies(int $limit): array
    {
        $rows = DB::select(
            'SELECT b.id, b.stock, COUNT(c.id) AS created '
            .'FROM books b LEFT JOIN book_copies c ON c.book_id = b.id '
            .'GROUP BY b.id, b.stock HAVING created <> b.stock '
            .'ORDER BY b.id LIMIT '.$limit
        );

        return $this->result($rows, 'book#%d stock=%d copies=%d');
    }

    private function checkActiveLoansWithoutCopy(int $limit): array
    {
        $count = DB::table('borrowings')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNull('book_copy_id')
            ->count();

        $sample = DB::table('borrowings')
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNull('book_copy_id')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id')
            ->map(fn ($id) => 'borrowing#'.$id)
            ->all();

        return ['count' => $count, 'sample' => $sample];
    }

    private function checkDuplicateActiveCopy(int $limit): array
    {
        if (! Schema::hasColumn('borrowings', 'active_copy_id')) {
            return [
                'count' => 0,
                'sample' => [],
                'skipped' => true,
                'note' => 'generated column hanya ada di MySQL',
            ];
        }

        $count = DB::table('borrowings')
            ->select('active_copy_id')
            ->whereNotNull('active_copy_id')
            ->groupBy('active_copy_id')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        $sample = DB::table('borrowings')
            ->selectRaw('active_copy_id, COUNT(*) AS c')
            ->whereNotNull('active_copy_id')
            ->groupBy('active_copy_id')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('active_copy_id')
            ->limit($limit)
            ->pluck('active_copy_id')
            ->map(fn ($id) => 'copy#'.$id)
            ->all();

        return ['count' => $count, 'sample' => $sample];
    }

    private function checkStockCache(int $limit): array
    {
        $rows = DB::select(
            'SELECT b.id, b.stock, COUNT(c.id) AS copies '
            .'FROM books b JOIN book_copies c ON c.book_id = b.id '
            ."AND c.circulation_status NOT IN ('retired','lost') "
            .'GROUP BY b.id, b.stock HAVING b.stock <> copies ORDER BY b.id LIMIT '.$limit
        );

        return $this->result($rows, 'book#%d stock=%d copies=%d');
    }

    private function checkCopiesWithoutEvent(int $limit): array
    {
        $base = DB::table('book_copies as c')
            ->leftJoin('book_copy_events as e', function ($join) {
                $join->on('e.book_copy_id', '=', 'c.id')->where('e.event_type', '=', 'registered');
            })
            ->whereNull('e.id');

        $count = (clone $base)->count();
        $sample = (clone $base)->orderBy('c.id')->limit($limit)->pluck('c.id')
            ->map(fn ($id) => 'copy#'.$id)
            ->all();

        return ['count' => $count, 'sample' => $sample];
    }

    private function checkDuplicateCopyCode(int $limit): array
    {
        return $this->duplicateCheck('copy_code', 'copy_code', $limit);
    }

    private function checkDuplicateBookSeq(int $limit): array
    {
        $count = DB::table('book_copies')
            ->selectRaw('book_id, copy_seq, COUNT(*) AS c')
            ->groupBy('book_id', 'copy_seq')
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        $sample = DB::table('book_copies')
            ->selectRaw('book_id, copy_seq, COUNT(*) AS c')
            ->groupBy('book_id', 'copy_seq')
            ->havingRaw('COUNT(*) > 1')
            ->orderBy('book_id')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => "book#{$row->book_id} seq={$row->copy_seq}")
            ->all();

        return ['count' => $count, 'sample' => $sample];
    }

    private function checkUnknownStatus(int $limit): array
    {
        $allowed = ['pending_label', 'available', 'on_loan', 'maintenance', 'lost', 'retired'];

        $base = DB::table('book_copies')->whereNotIn('circulation_status', $allowed);

        $count = (clone $base)->count();
        $sample = (clone $base)->orderBy('id')->limit($limit)->get()
            ->map(fn ($row) => "copy#{$row->id} status={$row->circulation_status}")
            ->all();

        return ['count' => $count, 'sample' => $sample];
    }

    /**
     * @return array{count:int,sample:array<int,string>}
     */
    private function duplicateCheck(string $column, string $label, int $limit): array
    {
        $count = DB::table('book_copies')
            ->select($column)
            ->groupBy($column)
            ->havingRaw('COUNT(*) > 1')
            ->get()
            ->count();

        $sample = DB::table('book_copies')
            ->selectRaw("{$column}, COUNT(*) AS c")
            ->groupBy($column)
            ->havingRaw('COUNT(*) > 1')
            ->orderBy($column)
            ->limit($limit)
            ->pluck($column)
            ->map(fn ($value) => $label.'='.$value)
            ->all();

        return ['count' => $count, 'sample' => $sample];
    }

    /**
     * @param  array<int,object>  $rows
     * @return array{count:int,sample:array<int,string>}
     */
    private function result(array $rows, string $format): array
    {
        return [
            'count' => count($rows),
            'sample' => array_map(
                fn ($row) => sprintf($format, $row->id, (int) $row->stock, (int) ($row->copies ?? $row->created)),
                $rows
            ),
        ];
    }
}
