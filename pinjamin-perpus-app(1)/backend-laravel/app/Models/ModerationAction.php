<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModerationAction extends Model
{
    public $timestamps = false;

    public const APPEALABLE = ['warning', 'restrict_feature', 'suspend_account'];

    protected $fillable = [
        'case_id',
        'moderator_id',
        'action',
        'target_type',
        'target_id',
        'target_owner_id',
        'reason_code',
        'reason_text',
        'target_snapshot',
        'previous_state',
        'new_state',
        'reversed_action_id',
        'restriction_id',
        'created_at',
    ];

    protected $casts = [
        'target_snapshot' => 'array',
        'previous_state' => 'array',
        'new_state' => 'array',
        'created_at' => 'datetime',
    ];

    public function moderator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'moderator_id');
    }
}
