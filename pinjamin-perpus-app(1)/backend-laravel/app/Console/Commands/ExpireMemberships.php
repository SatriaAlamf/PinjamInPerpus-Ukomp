<?php

namespace App\Console\Commands;

use App\Models\Member;
use App\Models\TransactionAuditLog;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * R6 — tandai keanggotaan yang masa berlakunya sudah lewat.
 *
 * Status akun tidak disentuh: pengguna tetap bisa login dan memakai fitur
 * guest. Yang berubah hanya `members.status` menjadi `expired` sehingga
 * `canUseMemberFeatures()` dan `User::hasActiveMembership()` bernilai false.
 *
 * Aman dijalankan berulang kali (idempoten) dan mendukung --dry-run.
 */
class ExpireMemberships extends Command
{
    protected $signature = 'members:expire
        {--dry-run : Tampilkan anggota yang akan dikedaluwarsakan tanpa mengubah data}
        {--date= : Anggap tanggal ini sebagai hari ini (Y-m-d), untuk pengujian/manual}';

    protected $description = 'Tandai anggota yang masa keanggotaannya sudah berakhir sebagai expired';

    public function handle(AuditLogger $audit): int
    {
        $today = $this->option('date')
            ? Carbon::parse((string) $this->option('date'))->toDateString()
            : now()->toDateString();

        $dryRun = (bool) $this->option('dry-run');
        $expired = 0;

        Member::query()
            ->where('status', 'active')
            ->whereNotNull('membership_expires_at')
            ->whereDate('membership_expires_at', '<', $today)
            ->orderBy('id')
            ->chunkById(200, function ($members) use (&$expired, $dryRun, $audit) {
                foreach ($members as $member) {
                    if (! $dryRun) {
                        $before = [
                            'status' => $member->status,
                            'membership_expires_at' => $member->membership_expires_at,
                        ];

                        $member->update(['status' => Member::STATUS_EXPIRED]);

                        $audit->log(
                            action: 'membership.expired',
                            subject: $member,
                            before: $before,
                            after: ['status' => Member::STATUS_EXPIRED],
                            notes: 'Masa keanggotaan berakhir pada '.$member->membership_expires_at?->toDateString(),
                            channel: TransactionAuditLog::CHANNEL_SYSTEM,
                        );
                    }

                    $expired++;

                    if ($this->output->isVerbose()) {
                        $this->line(sprintf(
                            '%s %s (%s)',
                            $dryRun ? '[dry-run]' : '[expired]',
                            $member->member_id ?? $member->id,
                            $member->name
                        ));
                    }
                }
            });

        $message = $dryRun
            ? "{$expired} anggota akan dikedaluwarsakan (dry-run, tidak ada perubahan)."
            : "{$expired} anggota ditandai kedaluwarsa.";

        $this->info($message);

        return self::SUCCESS;
    }
}
