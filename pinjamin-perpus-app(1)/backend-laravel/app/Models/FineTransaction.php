<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FineTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'payment_code',
        'fine_case_id',
        'member_id',
        'method',
        'status',
        'requested_amount',
        'paid_amount',
        'currency',
        'manual_method',
        'notes',
        'processed_by_user_id',
        'paid_at',
        'voided_at',
        'voided_by_user_id',
        'void_reason',
        'expires_at',
        'gateway_provider',
        'gateway_order_id',
        'gateway_transaction_id',
        'gateway_payment_type',
        'gateway_raw_response',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'datetime',
            'voided_at' => 'datetime',
            'expires_at' => 'datetime',
            'gateway_raw_response' => 'array',
        ];
    }

    public function fineCase()
    {
        return $this->belongsTo(FineCase::class);
    }

    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    public function processedByUser()
    {
        return $this->belongsTo(User::class, 'processed_by_user_id');
    }

    public function voidedByUser()
    {
        return $this->belongsTo(User::class, 'voided_by_user_id');
    }
}
