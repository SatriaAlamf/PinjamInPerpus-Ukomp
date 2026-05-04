<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FineCharge extends Model
{
    use HasFactory;

    protected $fillable = [
        'fine_case_id',
        'type',
        'calculation_mode',
        'description',
        'quantity',
        'unit_amount',
        'percentage',
        'reference_value',
        'amount',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'percentage' => 'decimal:2',
            'metadata' => 'array',
        ];
    }

    public function fineCase()
    {
        return $this->belongsTo(\App\Models\FineCase::class);
    }
}
