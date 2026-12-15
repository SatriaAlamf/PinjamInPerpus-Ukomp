<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BookCopy extends Model
{
    use HasFactory;

    /** Batas registrasi sekaligus dalam satu request (04 §5.2). */
    public const MAX_REGISTRATION_QUANTITY = 100;

    /**
     * Identitas (id, ulid, copy_code, copy_seq, book_id) tidak mass-assignable.
     */
    protected $fillable = [
        'location_id',
        'circulation_status',
        'condition',
        'acquired_at',
        'acquisition_source',
        'acquisition_price',
        'replacement_price',
        'lost_reported_at',
        'retired_at',
        'retired_reason',
        'last_inspected_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'acquired_at' => 'date',
            'lost_reported_at' => 'datetime',
            'retired_at' => 'datetime',
            'last_inspected_at' => 'datetime',
            'acquisition_price' => 'integer',
            'replacement_price' => 'integer',
            'copy_seq' => 'integer',
        ];
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BookCopyEvent::class);
    }

    public function borrowings(): HasMany
    {
        return $this->hasMany(Borrowing::class);
    }

    public function inspections(): HasMany
    {
        return $this->hasMany(CopyInspection::class);
    }

    public function maintenanceCases(): HasMany
    {
        return $this->hasMany(CopyMaintenance::class);
    }

    public function fineCases(): HasMany
    {
        return $this->hasMany(FineCase::class);
    }

    public function scopeAvailable($query)
    {
        return $query->where('circulation_status', 'available');
    }

    public function scopeLoanable($query)
    {
        return $query->where('circulation_status', 'available')
            ->whereIn('condition', ['excellent', 'good', 'fair']);
    }

    public function isLoanable(): bool
    {
        return $this->circulation_status === 'available'
            && in_array($this->condition, ['excellent', 'good', 'fair'], true);
    }

    public function isTerminal(): bool
    {
        return $this->circulation_status === 'retired';
    }
}
