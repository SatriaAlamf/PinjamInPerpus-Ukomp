<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ModerationCase extends Model
{
    protected $fillable = [
        'case_code',
        'subject_type',
        'subject_id',
        'subject_owner_id',
        'status',
        'priority',
        'assigned_to',
        'reports_count',
        'opened_at',
        'closed_at',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'reports_count' => 'integer',
    ];

    public function reports(): HasMany
    {
        return $this->hasMany(ContentReport::class, 'case_id');
    }

    public function actions(): HasMany
    {
        return $this->hasMany(ModerationAction::class, 'case_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'subject_owner_id');
    }
}
