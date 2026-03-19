<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Carbon\Carbon;

class Borrowing extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'member_id',
        'book_id',
        'borrow_date',
        'due_date',
        'return_date',
        'status',
        'fine',
        'book_condition',
        'processed_by',
        'notes',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'borrow_date' => 'date',
            'due_date' => 'date',
            'return_date' => 'date',
            'fine' => 'integer',
        ];
    }

    /**
     * Get the member who borrowed
     */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the borrowed book
     */
    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * Get the staff who processed this borrowing
     */
    public function processedBy()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Get extension requests for this borrowing
     */
    public function extensionRequests()
    {
        return $this->hasMany(ExtensionRequest::class);
    }

    /**
     * Get days remaining until due date
     * Negative value means overdue
     */
    public function getDaysRemainingAttribute(): int
    {
        if ($this->status === 'returned') {
            return 0;
        }
        
        return Carbon::now()->startOfDay()->diffInDays($this->due_date, false);
    }

    /**
     * Check if borrowing is overdue
     */
    public function getIsOverdueAttribute(): bool
    {
        if ($this->status === 'returned') {
            return false;
        }
        
        return $this->due_date < Carbon::now()->startOfDay();
    }

    /**
     * Get days overdue
     */
    public function getDaysOverdueAttribute(): int
    {
        if (!$this->is_overdue) {
            return 0;
        }
        
        return Carbon::now()->startOfDay()->diffInDays($this->due_date);
    }

    /**
     * Calculate fine amount
     */
    public function calculateFine(int $finePerDay = 1000): int
    {
        if (!$this->is_overdue) {
            return 0;
        }
        
        return $this->days_overdue * $finePerDay;
    }

    /**
     * Scope for active borrowings
     */
    public function scopeActive($query)
    {
        return $query->whereIn('status', ['active', 'pending']);
    }

    /**
     * Scope for overdue borrowings
     */
    public function scopeOverdue($query)
    {
        return $query->where('status', 'overdue')
            ->orWhere(function ($q) {
                $q->where('status', 'active')
                    ->where('due_date', '<', Carbon::now()->toDateString());
            });
    }

    /**
     * Scope for returned borrowings
     */
    public function scopeReturned($query)
    {
        return $query->where('status', 'returned');
    }

    /**
     * Scope for pending borrowings
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope for waiting return borrowings
     */
    public function scopeWaitingReturn($query)
    {
        return $query->where('status', 'waiting_return');
    }

    /**
     * Scope for cancelled borrowings
     */
    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    /**
     * Update overdue status
     */
    public function updateOverdueStatus(): void
    {
        if ($this->status === 'active' && $this->is_overdue) {
            $this->update(['status' => 'overdue']);
        }
    }
}
