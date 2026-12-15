<?php

namespace App\Console\Commands;

use App\Models\Notification;
use App\Services\Fines\FineManagementService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * Pengingat pelunasan denda (H-3, H-1, hari H, dan setelah tenggat).
 *
 * Sebelum command ini ada, denda yang belum dibayar tidak pernah diingatkan:
 * scheduler hanya menangani pengingat buku. Tanpa pengingat, anggota baru tahu
 * ada tunggakan ketika mencoba meminjam lagi dan ditolak middleware.
 *
 * Idempotensi memakai kolom `notifications.idempotency_key` (unik) sehingga
 * command boleh dijalankan lebih dari sekali sehari tanpa notifikasi ganda.
 */
class SendFinePaymentReminders extends Command
{
    protected $signature = 'fines:send-reminders {--dry-run : Tampilkan target tanpa mengirim notifikasi}';

    protected $description = 'Kirim pengingat denda yang mendekati atau melewati jatuh tempo';

    public function __construct(private readonly FineManagementService $fines)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $today = Carbon::today();
        $sent = 0;
        $skipped = 0;

        $fines = $this->fines->openFinesWithDueDate();

        foreach ($fines as $fine) {
            // Carbon 3 mengembalikan float; bandingkan sebagai integer.
            $daysLeft = (int) $today->diffInDays(Carbon::parse($fine->due_at)->startOfDay(), false);

            // Hanya titik yang berguna: mendekati, hari-H, dan setelah lewat.
            if (! in_array($daysLeft, [3, 1, 0], true) && $daysLeft >= 0) {
                continue;
            }

            $key = "fine-due:{$fine->id}:{$today->toDateString()}";

            if (Notification::where('idempotency_key', $key)->exists()) {
                $skipped++;

                continue;
            }

            [$title, $message] = $this->composeMessage($fine, $daysLeft);

            if ($this->option('dry-run')) {
                $this->line("[dry-run] {$fine->code} → member #{$fine->member_id}: {$title}");
                $sent++;

                continue;
            }

            Notification::createForMember(
                (int) $fine->member_id,
                $title,
                $message,
                $daysLeft < 0 ? 'warning' : 'fine',
                [
                    'fine_case_id' => $fine->id,
                    'fine_code' => $fine->code,
                    'outstanding_amount' => (int) $fine->outstanding_amount,
                    'due_at' => $fine->due_at?->toDateTimeString(),
                    'days_left' => $daysLeft,
                ],
                true,
                $key,
            );

            $sent++;
        }

        $this->info("Pengingat denda terkirim: {$sent}, dilewati (sudah ada): {$skipped}");

        return self::SUCCESS;
    }

    /**
     * @return array{0:string,1:string}
     */
    private function composeMessage($fine, int $daysLeft): array
    {
        $amount = 'Rp '.number_format((int) $fine->outstanding_amount, 0, ',', '.');

        if ($daysLeft < 0) {
            return [
                'Denda Melewati Jatuh Tempo',
                "Denda {$fine->code} sebesar {$amount} sudah melewati jatuh tempo "
                    .abs($daysLeft).' hari. Sisa denda harus dilunasi sekaligus sebelum meminjam kembali.',
            ];
        }

        if ($daysLeft === 0) {
            return [
                'Denda Jatuh Tempo Hari Ini',
                "Denda {$fine->code} sebesar {$amount} jatuh tempo hari ini. Pelunasan dilakukan sekaligus, tidak bisa dicicil.",
            ];
        }

        return [
            'Pengingat Pelunasan Denda',
            "Denda {$fine->code} sebesar {$amount} jatuh tempo dalam {$daysLeft} hari. "
                .'Silakan lunasi seluruhnya sebelum tenggat.',
        ];
    }
}
