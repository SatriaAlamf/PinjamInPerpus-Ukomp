<?php

namespace App\Services\Social;

use App\Models\BookComment;
use App\Models\ContentReport;
use App\Models\ModerationCase;
use App\Models\ReadingList;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Laporan konten (S-01/S-02).
 *
 * Duplikat (pelapor sama, target sama) mengembalikan laporan yang sudah ada,
 * bukan membuat baris baru.
 */
class ReportService
{
    /** @var array<string,string> */
    public const REASONS = [
        'harassment' => 'Pelecekan atau intimidasi',
        'spam' => 'Spam atau promosi',
        'hate_speech' => 'Ujaran kebencian',
        'misinformation' => 'Informasi menyesatkan',
        'spoiler' => 'Spoiler tanpa penanda',
        'sexual_content' => 'Konten seksual',
        'violence' => 'Kekerasan atau ancaman',
        'impersonation' => 'Menyamar sebagai orang lain',
        'other' => 'Lainnya',
    ];

    private const PRIORITY = [
        'violence' => 'urgent',
        'sexual_content' => 'urgent',
        'harassment' => 'high',
        'hate_speech' => 'high',
        'impersonation' => 'high',
    ];

    /**
     * @return array<string,string>
     */
    public function reasons(): array
    {
        return self::REASONS;
    }

    /**
     * @param  array{reportable_type:string,reportable_id:int,reason_code:string,reason_text?:?string}  $data
     * @return array{report_id:int,status:string,duplicate:bool}
     */
    public function create(User $reporter, array $data): array
    {
        $target = $this->resolveTarget($data['reportable_type'], (int) $data['reportable_id']);

        if ($target === null) {
            throw new NotFoundHttpException('Konten tidak ditemukan.');
        }

        $ownerId = match ($data['reportable_type']) {
            'comment', 'reading_list' => $target->user_id,
            'user' => $target->id,
        };

        if ((int) $ownerId === $reporter->id) {
            throw ValidationException::withMessages([
                'reportable_id' => ['Tidak dapat melaporkan konten milik sendiri.'],
            ]);
        }

        if ($data['reason_code'] === 'other' && blank($data['reason_text'] ?? null)) {
            throw ValidationException::withMessages([
                'reason_text' => ['Alasan wajib diisi untuk kategori "Lainnya".'],
            ]);
        }

        return DB::transaction(function () use ($reporter, $data, $ownerId) {
            $existing = ContentReport::query()
                ->where('reporter_id', $reporter->id)
                ->where('reportable_type', $data['reportable_type'])
                ->where('reportable_id', (int) $data['reportable_id'])
                ->first();

            if ($existing) {
                return [
                    'report_id' => $existing->id,
                    'status' => $existing->status,
                    'duplicate' => true,
                ];
            }

            $case = $this->ensureCase(
                $data['reportable_type'],
                (int) $data['reportable_id'],
                (int) $ownerId,
                self::PRIORITY[$data['reason_code']] ?? 'normal',
            );

            $report = ContentReport::create([
                'reporter_id' => $reporter->id,
                'reportable_type' => $data['reportable_type'],
                'reportable_id' => (int) $data['reportable_id'],
                'reason_code' => $data['reason_code'],
                'reason_text' => $data['reason_text'] ?? null,
                'status' => 'pending',
                'priority' => self::PRIORITY[$data['reason_code']] ?? 'normal',
                'case_id' => $case->id,
            ]);

            $case->increment('reports_count');

            return [
                'report_id' => $report->id,
                'status' => $report->status,
                'duplicate' => false,
            ];
        });
    }

    private function ensureCase(string $type, int $subjectId, int $ownerId, string $priority): ModerationCase
    {
        $existing = ModerationCase::query()
            ->where('subject_type', $type)
            ->where('subject_id', $subjectId)
            ->whereIn('status', ['open', 'in_review'])
            ->first();

        if ($existing) {
            if ($this->priorityRank($priority) > $this->priorityRank($existing->priority)) {
                $existing->update(['priority' => $priority]);
            }

            return $existing;
        }

        return ModerationCase::create([
            'case_code' => 'C'.now()->format('ymd').strtoupper(substr(md5(uniqid('', true)), 0, 8)),
            'subject_type' => $type,
            'subject_id' => $subjectId,
            'subject_owner_id' => $ownerId,
            'status' => 'open',
            'priority' => $priority,
            'reports_count' => 0,
            'opened_at' => now(),
        ]);
    }

    private function priorityRank(string $priority): int
    {
        return match ($priority) {
            'urgent' => 3,
            'high' => 2,
            'low' => 0,
            default => 1,
        };
    }

    private function resolveTarget(string $type, int $id): BookComment|ReadingList|User|null
    {
        return match ($type) {
            'comment' => BookComment::query()->find($id),
            'reading_list' => ReadingList::query()->find($id),
            'user' => User::query()->find($id),
            default => null,
        };
    }
}
