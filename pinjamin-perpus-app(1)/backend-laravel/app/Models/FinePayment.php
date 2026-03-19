<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinePayment extends Model
{
    use HasFactory;

    protected $fillable = [
        'member_id',
        'processed_by',
        'amount',
        'member_fines_before',
        'member_fines_after',
        'payment_method',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'integer',
            'member_fines_before' => 'integer',
            'member_fines_after' => 'integer',
        ];
    }

    /**
     * Get the member who paid
     */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the staff who processed the payment
     */
    public function processedBy()
    {
        return $this->belongsTo(User::class, 'processed_by');
    }
}
