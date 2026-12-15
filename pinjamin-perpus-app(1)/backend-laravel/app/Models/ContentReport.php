<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentReport extends Model
{
    public const TYPES = ['comment', 'reading_list', 'user'];

    public const STATUSES = ['pending', 'triaged', 'resolved', 'rejected'];

    protected $fillable = [
        'reporter_id',
        'reportable_type',
        'reportable_id',
        'reason_code',
        'reason_text',
        'status',
        'priority',
        'case_id',
    ];

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function moderationCase(): BelongsTo
    {
        return $this->belongsTo(ModerationCase::class, 'case_id');
    }

    public function target(): ?Model
    {
        return match ($this->reportable_type) {
            'comment' => BookComment::withTrashed()->find($this->reportable_id),
            'reading_list' => ReadingList::withTrashed()->find($this->reportable_id),
            'user' => User::find($this->reportable_id),
            default => null,
        };
    }

    public function targetOwnerId(): ?int
    {
        $target = $this->target();

        return match ($this->reportable_type) {
            'comment', 'reading_list' => $target?->user_id,
            'user' => $target?->id,
            default => null,
        };
    }
}
