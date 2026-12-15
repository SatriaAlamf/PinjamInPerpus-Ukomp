<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InspectionSession extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'scope_type',
        'scope_category_id',
        'scope_location_id',
        'scheduled_date',
        'started_at',
        'completed_at',
        'status',
        'assigned_to',
        'created_by',
        'notes',
        // Blueprint v1.0 (Fase 2).
        'started_by',
        'completed_by',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(CopyInspection::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'scope_category_id');
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'scope_location_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
