<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CopyInspection extends Model
{
    use HasFactory;

    protected $fillable = [
        'inspection_session_id',
        'book_copy_id',
        'result',
        'condition_observed',
        'location_observed_id',
        'notes',
        'photos',
        'inspected_by',
        'inspected_at',
    ];

    protected function casts(): array
    {
        return [
            'photos' => 'array',
            'inspected_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(InspectionSession::class, 'inspection_session_id');
    }

    public function bookCopy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class);
    }

    public function locationObserved(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'location_observed_id');
    }

    public function inspector(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inspected_by');
    }
}
