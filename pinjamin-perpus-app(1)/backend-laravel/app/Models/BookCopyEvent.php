<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookCopyEvent extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'book_copy_id',
        'event_type',
        'from_status',
        'to_status',
        'from_condition',
        'to_condition',
        'old_location_id',
        'new_location_id',
        'actor_id',
        'actor_role',
        'reason',
        'metadata',
        'ip_address',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function bookCopy(): BelongsTo
    {
        return $this->belongsTo(BookCopy::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
