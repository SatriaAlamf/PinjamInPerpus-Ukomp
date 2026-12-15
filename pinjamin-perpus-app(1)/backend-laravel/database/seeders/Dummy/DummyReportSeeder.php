<?php

namespace Database\Seeders\Dummy;

use App\Models\BookComment;
use App\Models\ContentReport;
use App\Models\ModerationCase;
use App\Models\User;
use App\Services\Social\ModerationService;
use App\Services\Social\ReportService;
use Database\Seeders\Dummy\Concerns\UsesDummyData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Laporan konten dummy dengan variasi alasan dan status moderasi.
 *
 * Laporan pending ditangani lewat ReportService::create, sedangkan laporan
 * yang sudah ditindaklanjuti memakai ModerationService::resolve agar aksi
 * moderasi, status kasus, dan status konten konsisten.
 */
class DummyReportSeeder extends Seeder
{
    use UsesDummyData;

    public function run(): void
    {
        mt_srand(5150);

        /** @var ReportService $reports */
        $reports = app(ReportService::class);
        /** @var ModerationService $moderation */
        $moderation = app(ModerationService::class);

        $members = $this->dummyMembers();
        $moderator = User::query()->where('role', 'staff')->orderBy('id')->skip(1)->first()
            ?? User::query()->where('role', 'admin')->first();

        $comments = BookComment::query()
            ->whereIn('user_id', $members->pluck('id'))
            ->whereNull('parent_id')
            ->where('status', BookComment::STATUS_VISIBLE)
            ->orderByDesc('created_at')
            ->limit(40)
            ->get()
            ->shuffle()
            ->take(9);

        $reasons = ['spam', 'spoiler', 'spam', 'misinformation', 'harassment', 'spoiler', 'other', 'hate_speech', 'spam'];

        $created = [];

        foreach ($comments->values() as $index => $comment) {
            $reason = $reasons[$index % count($reasons)];
            $reporter = $members->where('id', '!=', $comment->user_id)->random();

            try {
                $result = $reports->create($reporter, [
                    'reportable_type' => 'comment',
                    'reportable_id' => $comment->id,
                    'reason_code' => $reason,
                    'reason_text' => $reason === 'other'
                        ? 'Isinya tidak nyambung dengan buku yang sedang dibahas.'
                        : $this->reasonText($reason),
                ]);
            } catch (\Throwable) {
                continue;
            }

            $created[] = $result['report_id'];
        }

        // Dua pelapor lain pada satu komentar yang sama → kasus dengan 3 laporan.
        if ($comments->isNotEmpty()) {
            $target = $comments->first();
            foreach ($members->where('id', '!=', $target->user_id)->random(2) as $extra) {
                if (ContentReport::where('reporter_id', $extra->id)
                    ->where('reportable_type', 'comment')
                    ->where('reportable_id', $target->id)
                    ->exists()) {
                    continue;
                }
                try {
                    $result = $reports->create($extra, [
                        'reportable_type' => 'comment',
                        'reportable_id' => $target->id,
                        'reason_code' => 'spam',
                        'reason_text' => 'Komentar ini terlihat seperti promosi berulang.',
                    ]);
                    $created[] = $result['report_id'];
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        $all = ContentReport::query()->whereIn('id', array_unique($created))->orderBy('id')->get();

        // Variasi status: sebagian masih menunggu, sebagian sudah ditinjau.
        foreach ($all as $index => $report) {
            if ($index === 1 || $index === 6) {
                $report->update(['status' => 'triaged']);
                if ($report->case_id) {
                    ModerationCase::query()->whereKey($report->case_id)->update(['status' => 'in_review']);
                }
            }
        }

        if ($moderator === null) {
            return;
        }

        // Dua laporan ditindaklanjuti (konten disembunyikan).
        foreach ($all->slice(2, 2) as $report) {
            try {
                $moderation->resolve($report, $moderator, [
                    'action' => 'hide_content',
                    'reason_code' => $report->reason_code,
                    'reason_text' => 'Konten disembunyikan sementara setelah peninjauan moderator.',
                ]);
            } catch (\Throwable) {
                continue;
            }
        }

        // Satu laporan ditolak (tidak terbukti).
        if ($all->count() > 4) {
            try {
                $moderation->resolve($all[4], $moderator, [
                    'action' => 'no_violation',
                    'reason_code' => 'other',
                    'reason_text' => 'Setelah ditinjau, konten tidak melanggar panduan komunitas.',
                ]);
            } catch (\Throwable) {
                // abaikan bila target sudah tidak valid
            }
        }

        // Sebagian laporan mendapat prioritas lebih tinggi.
        ContentReport::query()
            ->whereIn('reason_code', ['harassment', 'hate_speech'])
            ->update(['priority' => 'high']);

        DB::table('content_reports')
            ->whereIn('id', array_unique($created))
            ->orderBy('id')
            ->get()
            ->each(function ($row, $index) {
                $when = now()->subDays(mt_rand(1, 40))->subMinutes($index * 37);
                DB::table('content_reports')->where('id', $row->id)->update([
                    'created_at' => $when,
                    'updated_at' => $when->copy()->addHours(mt_rand(1, 40)),
                ]);
            });
    }

    private function reasonText(string $reason): string
    {
        return match ($reason) {
            'spam' => 'Komentar berisi promosi berulang dan tidak relevan dengan buku.',
            'spoiler' => 'Membocorkan akhir cerita tanpa penanda spoiler.',
            'misinformation' => 'Informasi tentang penulis dan bukunya tidak sesuai fakta.',
            'harassment' => 'Balasan ini menyerang pengguna lain secara pribadi.',
            'hate_speech' => 'Mengandung ujaran yang menyerang kelompok tertentu.',
            default => 'Perlu ditinjau lebih lanjut oleh moderator.',
        };
    }
}
