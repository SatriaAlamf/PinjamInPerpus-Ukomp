<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ExtensionRequest extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'borrowing_id',
        'member_id',
        'request_date',
        'current_due_date',
        'requested_due_date',
        'new_due_date',
        'extension_days',
        'requested_days',
        'reason',
        'status',
        'processed_by',
        'processed_date',
        'rejection_reason',
        'source',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'request_date' => 'datetime',
            'current_due_date' => 'date',
            'requested_due_date' => 'date',
            'new_due_date' => 'date',
            'processed_date' => 'datetime',
            'extension_days' => 'integer',
            'requested_days' => 'integer',
        ];
    }

    /**
     * Get the borrowing this extension is for
     */
    public function borrowing()
    {
        return $this->belongsTo(Borrowing::class);
    }

    /**
     * Get the member who requested
     */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the staff who processed this request
     */
    public function processedBy()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Scope for pending requests
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for approved requests
     */
    public function scopeApproved($query)
    {
        return $query->where('status', 'approved');
    }

    /**
     * Scope for rejected requests
     */
    public function scopeRejected($query)
    {
        return $query->where('status', 'rejected');
    }
}
