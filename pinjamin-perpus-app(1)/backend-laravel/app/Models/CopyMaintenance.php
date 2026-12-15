<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CopyMaintenance extends Model
{
    use HasFactory;

    protected $table = 'copy_maintenance';

    protected $fillable = [
        'book_copy_id',
        'source',
        'inspection_id',
        'borrowing_id',
        'severity',
        'status',
        'action',
        'description',
        'estimated_cost',
        'actual_cost',
        'vendor',
        'pic_user_id',
        'started_at',
        'completed_at',
        'photo_before',
        'photo_after',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'estimated_cost' => 'integer',
            'actual_cost' => 'integer',
            // Kolom blueprint (Fase 2) — disiapkan untuk Fase 5.
            'evidence_photos' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function bookCopy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class);
    }

    public function inspection(): BelongsTo
    {
        return $this->belongsTo(CopyInspection::class, 'inspection_id');
    }

    public function borrowing(): BelongsTo
    {
        return $this->belongsTo(Borrowing::class);
    }

    public function pic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pic_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
