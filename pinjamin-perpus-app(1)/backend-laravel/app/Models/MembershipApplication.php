<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class MembershipApplication extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'membership_type_id',
        'full_name',
        'phone',
        'address',
        'identity_type',
        'identity_number',
        'nik',
        'date_of_birth',
        'gender',
        'province_code',
        'province_name',
        'city_code',
        'city_name',
        'district_code',
        'district_name',
        'village_code',
        'village_name',
        'postal_code',
        'institutional_type',
        'institutional_number',
        'nisn',
        'institution_name',
        'identity_photo_path',
        'status',
        'rejection_reason',
        'revision_notes',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'reviewed_at' => 'datetime',
            'date_of_birth' => 'date',
        ];
    }

    /**
     * User who submitted the application
     */
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Desired membership type
     */
    public function membershipType()
    {
        return $this->belongsTo(MembershipType::class, 'membership_type_id');
    }

    /**
     * Staff/Admin user who reviewed the application
     */
    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /**
     * Status check helpers
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isUnderReview(): bool
    {
        return $this->status === 'under_review';
    }

    public function isRevisionRequired(): bool
    {
        return $this->status === 'revision_required';
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }

    public function isRejected(): bool
    {
        return $this->status === 'rejected';
    }

    /**
     * Scopes
     */
    public function scopePending(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'under_review']);
    }

    public function scopeNeedsAction(Builder $query): Builder
    {
        return $query->whereIn('status', ['pending', 'under_review', 'revision_required']);
    }
}
