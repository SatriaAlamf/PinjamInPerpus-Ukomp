<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserRestriction extends Model
{
    public const TYPES = ['warning', 'comment', 'social_interaction', 'account_suspend'];

    protected $fillable = [
        'user_id',
        'type',
        'reason_code',
        'reason_text',
        'moderation_action_id',
        'imposed_by',
        'starts_at',
        'ends_at',
        'revoked_at',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
