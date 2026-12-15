<?php

namespace App\Services\Social;

use App\Models\ModerationAction;
use App\Models\ModerationAppeal;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Banding pengguna (S-04/S-05).
 */
class AppealService
{
    /**
     * @return array<int,array<string,mixed>>
     */
    public function listFor(User $user): array
    {
        return ModerationAppeal::query()
            ->with('action')
            ->where('user_id', $user->id)
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (ModerationAppeal $appeal) => [
                'appeal_id' => $appeal->id,
                'moderation_action_id' => $appeal->moderation_action_id,
                'action' => $appeal->action?->action,
                'message' => $appeal->message,
                'status' => $appeal->status,
                'decision_note' => $appeal->decision_note,
                'created_at' => optional($appeal->created_at)->toISOString(),
                'reviewed_at' => optional($appeal->reviewed_at)->toISOString(),
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{appeal_id:int,status:string}
     */
    public function create(User $user, int $actionId, string $message): array
    {
        $action = ModerationAction::query()->find($actionId);

        if (! $action || $action->target_owner_id !== $user->id) {
            throw new AccessDeniedHttpException('Aksi moderasi tidak ditemukan untuk akun Anda.');
        }

        if (! in_array($action->action, ModerationAction::APPEALABLE, true)) {
            throw ValidationException::withMessages([
                'moderation_action_id' => ['Aksi ini tidak dapat dibanding.'],
            ]);
        }

        $existing = ModerationAppeal::query()
            ->where('moderation_action_id', $action->id)
            ->where('user_id', $user->id)
            ->first();

        if ($existing) {
            throw ValidationException::withMessages([
                'moderation_action_id' => ['Banding untuk aksi ini sudah dikirim.'],
            ]);
        }

        $appeal = ModerationAppeal::create([
            'moderation_action_id' => $action->id,
            'user_id' => $user->id,
            'message' => trim($message),
            'status' => 'pending',
        ]);

        return [
            'appeal_id' => $appeal->id,
            'status' => $appeal->status,
        ];
    }
}
