<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MembershipType extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'code',
        'description',
        'max_books',
        'loan_duration_days',
        'max_renewals',
        'renewal_duration_days',
        'fine_per_day',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'max_books' => 'integer',
            'loan_duration_days' => 'integer',
            'max_renewals' => 'integer',
            'renewal_duration_days' => 'integer',
            'fine_per_day' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Members belonging to this membership type
     */
    public function members()
    {
        return $this->hasMany(Member::class, 'membership_type_id');
    }

    /**
     * Applications requested for this membership type
     */
    public function applications()
    {
        return $this->hasMany(MembershipApplication::class, 'membership_type_id');
    }

    /**
     * Scope for active membership types
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
