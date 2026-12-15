<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FineCase extends Model
{
    use HasFactory;

    protected $fillable = [
        'code',
        'member_id',
        'borrowing_id',
        'status',
        'origin',
        'subtotal_amount',
        'paid_amount',
        'outstanding_amount',
        'currency',
        'issued_at',
        'due_at',
        'paid_at',
        'created_by_user_id',
        'notes',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'due_at' => 'datetime',
            'paid_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function borrowing()
    {
        return $this->belongsTo(Borrowing::class);
    }

    /**
     * Eksemplar yang menyebabkan denda (null untuk denda lama).
     */
    public function bookCopy()
    {
        return $this->belongsTo(BookCopy::class, 'book_copy_id');
    }

    public function createdByUser()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function charges()
    {
        return $this->hasMany(\App\Models\FineCharge::class);
    }

    public function transactions()
    {
        return $this->hasMany(\App\Models\FineTransaction::class);
    }

    public function recalculateAmounts(): void
    {
        // Kasus denda lama/manual bisa dibuat tanpa baris `charges`. Jangan
        // menimpa subtotal yang sah menjadi 0 (denda jadi "unpaid" padahal
        // tagihannya masih ada). Bila charges tersedia, jumlahnya yang menang.
        $chargesSubtotal = (int) $this->charges()->sum('amount');
        $subtotal = $chargesSubtotal > 0 ? $chargesSubtotal : (int) $this->subtotal_amount;
        $paid = (int) $this->transactions()->where('status', 'paid')->sum('paid_amount');
        $outstanding = max($subtotal - $paid, 0);

        $status = $this->status;
        if ($outstanding <= 0 && $subtotal > 0) {
            $status = 'paid';
        } elseif ($paid > 0 && $outstanding > 0) {
            $status = 'partially_paid';
        } elseif (in_array($this->status, ['cancelled', 'expired'], true)) {
            $status = $this->status;
        } else {
            $hasPendingGateway = $this->transactions()->where('status', 'pending')->exists();
            $status = $hasPendingGateway ? 'pending' : 'unpaid';
        }

        $this->update([
            'subtotal_amount' => $subtotal,
            'paid_amount' => $paid,
            'outstanding_amount' => $outstanding,
            'status' => $status,
            'paid_at' => $outstanding <= 0 && $subtotal > 0 ? now() : null,
        ]);
    }
}
