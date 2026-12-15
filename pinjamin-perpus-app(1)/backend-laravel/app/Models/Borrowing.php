<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Borrowing extends Model
{
    use HasFactory;

    /**
     * Attributes appended to serialization
     */
    protected $appends = [
        'days_remaining',
        'is_overdue',
        'days_overdue',
        'calculated_fine',
    ];

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'member_id',
        'book_id',
        'book_copy_id',
        'loan_batch_id',
        'checkout_key',
        'return_idempotency_key',
        'requested_copy_code',
        'borrow_date',
        'due_date',
        'return_date',
        'status',
        'outcome',
        'fine',
        'book_condition',
        'condition_on_loan',
        'processed_by',
        'received_by',
        'source',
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
     * Salinan fisik yang dipinjam (null untuk transaksi pra-eksemplar).
     */
    public function bookCopy()
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id');
    }

    /**
     * Filter transaksi dalam satu batch checkout.
     */
    public function scopeSameBatch($query, string $batchId)
    {
        return $query->where('loan_batch_id', $batchId);
    }

    /**
     * Get the staff who processed this borrowing
     */
    public function processedBy()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }

    /**
     * Get the staff who received the book back
     */
    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * Get extension requests for this borrowing
     */
    public function extensionRequests()
    {
        return $this->hasMany(ExtensionRequest::class);
    }

    /**
     * Get structured fine cases for this borrowing
     */
    public function fineCases()
    {
        return $this->hasMany(FineCase::class);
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
        if (! $this->is_overdue) {
            return 0;
        }

        return Carbon::now()->startOfDay()->diffInDays($this->due_date);
    }

    /**
     * Get calculated fine attribute (for serialization)
     */
    public function getCalculatedFineAttribute(): int
    {
        return $this->calculateFine();
    }

    /**
     * Calculate fine amount based on overdue days
     * Reads fine_per_day from settings, applies max cap of 50000 per-book for overdue
     */
    public function calculateFine(): int
    {
        if (! $this->is_overdue) {
            return 0;
        }

        $finePerDay = (int) Setting::get('fine_per_day', 1000);
        $graceDays = max(0, (int) Setting::get('fine_grace_days', 0));
        $maxOverdueFine = (int) Setting::get('max_fine_per_book', 50000);
        $chargedDays = max(0, $this->days_overdue - $graceDays);

        if ($chargedDays <= 0) {
            return 0;
        }

        $overdueFine = min($chargedDays * $finePerDay, $maxOverdueFine);

        return $overdueFine;
    }

    /**
     * Calculate fine with damage/lost condition
     * Returns array with breakdown
     */
    public function calculateFineWithCondition(string $bookCondition = 'good'): array
    {
        $overdueFine = $this->calculateFine();
        $conditionFine = 0;

        if ($bookCondition === 'damaged') {
            $conditionFine = (int) Setting::get('fine_damaged', 50000);
        } elseif ($bookCondition === 'lost') {
            $conditionFine = (int) Setting::get('fine_lost', 100000);
        }

        return [
            'overdue_fine' => $overdueFine,
            'condition_fine' => $conditionFine,
            'condition_type' => $bookCondition !== 'good' ? $bookCondition : null,
            'total_fine' => $overdueFine + $conditionFine,
            'days_overdue' => $this->days_overdue,
            'fine_per_day' => (int) Setting::get('fine_per_day', 1000),
        ];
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
