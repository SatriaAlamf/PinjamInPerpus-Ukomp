<?php

namespace App\Console\Commands;

use App\Models\Borrowing;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Batalkan permintaan anggota yang tidak pernah dikonfirmasi staff (N-28).
 *
 * Permintaan `pending` bukan reservasi: setelah melewati batas hari, baris
 * ditutup agar daftar permintaan tidak menumpuk. Tidak ada stok yang perlu
 * dikembalikan karena pending tidak pernah menahan stok (D-09).
 */
class CancelStaleBorrowingRequests extends Command
{
    protected $signature = 'requests:cancel-stale
        {--days=7 : Umur maksimum permintaan pending}
        {--dry-run : Hanya tampilkan jumlah tanpa mengubah data}
        {--limit=500 : Maksimum baris per eksekusi}';

    protected $description = 'Batalkan permintaan peminjaman pending yang melewati batas hari';

    public function handle(AuditLogger $audit): int
    {
        $days = max(1, (int) $this->option('days'));
        $cutoff = now()->subDays($days);

        $query = Borrowing::query()
            ->where('status', 'pending')
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id');

        $total = (clone $query)->count();

        if ($total === 0) {
            $this->info("Tidak ada permintaan pending lebih dari {$days} hari.");

            return self::SUCCESS;
        }

        if ($this->option('dry-run')) {
            $this->info("[dry-run] {$total} permintaan pending melewati {$days} hari akan dibatalkan.");

            return self::SUCCESS;
        }

        $cancelled = 0;

        $query->limit(max(1, (int) $this->option('limit')))
            ->get()
            ->each(function (Borrowing $borrowing) use ($audit, $days, &$cancelled) {
                DB::transaction(function () use ($borrowing, $audit, $days, &$cancelled) {
                    $fresh = Borrowing::query()->whereKey($borrowing->id)->lockForUpdate()->first();

                    if ($fresh === null || $fresh->status !== 'pending') {
                        return;
                    }

                    $fresh->forceFill([
                        'status' => 'cancelled',
                        'requested_copy_code' => null,
                    ])->save();

                    $audit->log(
                        action: 'borrowing.request_expired',
                        subject: $fresh,
                        before: ['status' => 'pending'],
                        after: ['status' => 'cancelled'],
                        notes: "Permintaan pending melewati {$days} hari, dibatalkan otomatis.",
                        channel: 'system',
                    );

                    $cancelled++;
                });
            });

        $this->info("Dibatalkan: {$cancelled} dari {$total} permintaan pending.");

        return self::SUCCESS;
    }
}
