<?php

namespace App\Services\Social;

use App\Models\BookComment;
use App\Models\ContentReport;
use App\Models\ModerationAction;
use App\Models\ModerationAppeal;
use App\Models\ModerationCase;
use App\Models\User;
use App\Models\UserRestriction;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Aksi moderasi (staf). Append-only: tidak ada update/delete aksi.
 */
class ModerationService
{
    /**
     * @return array<string,mixed>
     */
    public function overview(): array
    {
        return [
            'reports' => [
                'new' => ContentReport::query()->where('status', 'pending')->count(),
                'pending' => ContentReport::query()->whereIn('status', ['pending', 'triaged'])->count(),
                'resolved_today' => ContentReport::query()
                    ->where('status', 'resolved')
                    ->whereDate('updated_at', today())
                    ->count(),
            ],
            'cases' => [
                'open' => ModerationCase::query()->where('status', 'open')->count(),
                'in_review' => ModerationCase::query()->where('status', 'in_review')->count(),
            ],
            'appeals' => [
                'pending' => ModerationAppeal::query()->where('status', 'pending')->count(),
            ],
            'restrictions' => [
                'active' => UserRestriction::query()
                    ->where('is_active', true)
                    ->whereNull('revoked_at')
                    ->where(function ($q) {
                        $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
                    })
                    ->count(),
            ],
        ];
    }

    /**
     * @return array<string,mixed>
     */
    public function presentReport(ContentReport $report): array
    {
        $report->loadMissing(['reporter.socialProfile', 'moderationCase']);

        $target = $report->target();
        $owner = $report->targetOwnerId();

        $preview = match ($report->reportable_type) {
            'comment' => $target?->body,
            'reading_list' => $target?->title,
            'user' => $target?->name,
            default => null,
        };

        return [
            'report_id' => $report->id,
            'reportable_type' => $report->reportable_type,
            'reportable_id' => $report->reportable_id,
            'preview' => $preview ? mb_substr((string) $preview, 0, 120) : null,
            'reason_code' => $report->reason_code,
            'reason_text' => $report->reason_text,
            'status' => $report->status,
            'priority' => $report->priority,
            'created_at' => optional($report->created_at)->toISOString(),
            'case_id' => $report->case_id,
            'case_code' => $report->moderationCase?->case_code,
            'target_owner_id' => $owner,
            'is_repeat_target' => $report->case_id !== null
                && ($report->moderationCase?->reports_count ?? 0) > 1,
            'reporter' => [
                'user_id' => $report->reporter?->id,
                'username' => $report->reporter?->socialProfile?->username,
                'display_name' => $report->reporter?->socialProfile?->display_name ?? $report->reporter?->name,
            ],
        ];
    }

    /**
     * @param  array{action:string,reason_code:string,reason_text:string,duration_days?:?int}  $data
     */
    public function resolve(ContentReport $report, User $moderator, array $data): ModerationAction
    {
        return DB::transaction(function () use ($report, $moderator, $data) {
            $case = $report->case_id
                ? ModerationCase::query()->find($report->case_id)
                : null;

            $action = $this->applyAction($report, $moderator, $case, $data);

            $report->update([
                'status' => in_array($data['action'], ['no_violation'], true) ? 'rejected' : 'resolved',
            ]);

            if ($case) {
                $case->update([
                    'status' => in_array($data['action'], ['no_violation'], true) ? 'dismissed' : 'resolved',
                    'closed_at' => now(),
                ]);

                ContentReport::query()
                    ->where('case_id', $case->id)
                    ->where('id', '<>', $report->id)
                    ->update(['status' => $report->status]);
            }

            return $action;
        });
    }

    /**
     * @param  array<string,mixed>  $data
     */
    private function applyAction(
        ContentReport $report,
        User $moderator,
        ?ModerationCase $case,
        array $data
    ): ModerationAction {
        $target = $report->target();
        $ownerId = $report->targetOwnerId();

        if ($target === null) {
            throw ValidationException::withMessages([
                'action' => ['Konten target tidak ditemukan.'],
            ]);
        }

        $snapshot = match ($report->reportable_type) {
            'comment' => ['body' => $target?->body, 'status' => $target?->status],
            'reading_list' => ['title' => $target?->title, 'visibility' => $target?->visibility],
            'user' => ['name' => $target?->name, 'status' => $target?->status],
        };

        $restriction = null;

        switch ($data['action']) {
            case 'hide_content':
                if ($target instanceof BookComment) {
                    $target->update(['status' => BookComment::STATUS_HIDDEN]);
                }
                break;

            case 'delete_content':
                if ($target instanceof BookComment) {
                    $target->update(['status' => BookComment::STATUS_REMOVED]);
                    $target->delete();
                }
                break;

            case 'warning':
            case 'restrict_feature':
            case 'suspend_account':
                $restriction = $this->imposeRestriction($report, $moderator, $data);
                break;
        }

        return ModerationAction::create([
            'case_id' => $case?->id,
            'moderator_id' => $moderator->id,
            'action' => $data['action'],
            'target_type' => $report->reportable_type,
            'target_id' => $report->reportable_id,
            'target_owner_id' => $ownerId,
            'reason_code' => $data['reason_code'],
            'reason_text' => $data['reason_text'],
            'target_snapshot' => $snapshot,
            'previous_state' => $snapshot,
            'new_state' => ['action' => $data['action']],
            'restriction_id' => $restriction?->id,
            'created_at' => now(),
        ]);
    }

    /**
     * @param  array<string,mixed>  $data
     */
    private function imposeRestriction(
        ContentReport $report,
        User $moderator,
        array $data
    ): ?UserRestriction {
        $ownerId = $report->targetOwnerId();

        if (! $ownerId) {
            return null;
        }

        $type = match ($data['action']) {
            'warning' => 'warning',
            'restrict_feature' => 'comment',
            'suspend_account' => 'account_suspend',
            default => 'warning',
        };

        $days = $data['duration_days'] ?? ($type === 'warning' ? 30 : 7);

        $restriction = UserRestriction::create([
            'user_id' => $ownerId,
            'type' => $type,
            'reason_code' => $data['reason_code'],
            'reason_text' => $data['reason_text'],
            'imposed_by' => $moderator->id,
            'starts_at' => now(),
            'ends_at' => $days ? now()->addDays((int) $days) : null,
            'is_active' => true,
        ]);

        if ($type === 'account_suspend') {
            User::query()->whereKey($ownerId)->update(['status' => 'suspended']);
        }

        return $restriction;
    }

    public function decideAppeal(
        ModerationAppeal $appeal,
        User $moderator,
        string $status,
        ?string $note
    ): ModerationAppeal {
        $appeal->update([
            'status' => $status,
            'reviewed_by' => $moderator->id,
            'reviewed_at' => now(),
            'decision_note' => $note,
        ]);

        if ($status === 'accepted' && $appeal->action?->restriction_id) {
            UserRestriction::query()
                ->whereKey($appeal->action->restriction_id)
                ->update([
                    'is_active' => false,
                    'revoked_at' => now(),
                ]);
        }

        return $appeal->refresh();
    }
}
