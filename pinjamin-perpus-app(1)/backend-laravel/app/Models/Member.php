<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Member extends Authenticatable
{
    use HasFactory, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'member_id',
        'account_type',
        'name',
        'email',
        'google_id',
        'password',
        'phone',
        'address',
        'type',
        'status',
        'is_blocked_by_fine',
        'photo',
        'identity_card',
        'membership_contact_email',
        'membership_requested_at',
        'membership_rejection_reason',
        'fines',
        'fcm_token',
        'device_type',
        'fcm_token_updated_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
        'fcm_token',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'fines' => 'integer',
            'is_blocked_by_fine' => 'boolean',
            'fcm_token_updated_at' => 'datetime',
            'membership_requested_at' => 'datetime',
        ];
    }

    /**
     * Check whether account can use member-only features
     */
    public function canUseMemberFeatures(): bool
    {
        return $this->account_type === 'member'
            && $this->status === 'active'
            && !empty($this->member_id)
            && !empty($this->type);
    }

    /**
     * Check whether account is currently requesting membership
     */
    public function isMembershipPending(): bool
    {
        return $this->account_type === 'member'
            && $this->status === 'pending';
    }

    /**
     * Get borrowings for this member
     */
    public function borrowings()
    {
        return $this->hasMany(Borrowing::class);
    }

    /**
     * Get extension requests for this member
     */
    public function extensionRequests()
    {
        return $this->hasMany(ExtensionRequest::class);
    }

    /**
     * Get reviews by this member
     */
    public function reviews()
    {
        return $this->hasMany(BookReview::class);
    }

    /**
     * Get notifications for this member
     */
    public function notifications()
    {
        return $this->hasMany(Notification::class);
    }

    /**
     * Get favorite books for this member
     */
    public function favorites()
    {
        return $this->hasMany(BookFavorite::class);
    }

    /**
     * Get review replies by this member
     */
    public function reviewReplies()
    {
        return $this->hasMany(ReviewReply::class);
    }

    /**
     * Get review likes by this member
     */
    public function reviewLikes()
    {
        return $this->hasMany(ReviewLike::class);
    }

    /**
     * Get structured fine cases for this member
     */
    public function fineCases()
    {
        return $this->hasMany(FineCase::class);
    }

    /**
     * Get fine payment transactions for this member
     */
    public function fineTransactions()
    {
        return $this->hasMany(FineTransaction::class);
    }

    /**
     * Get active borrowings count
     */
    public function getActiveBorrowingsCountAttribute(): int
    {
        return $this->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->count();
    }

    /**
     * Check if member has overdue books
     */
    public function getHasOverdueAttribute(): bool
    {
        return $this->borrowings()
            ->where('status', 'overdue')
            ->orWhere(function ($query) {
                $query->where('status', 'active')
                    ->where('due_date', '<', now()->toDateString());
            })
            ->exists();
    }

    /**
     * Scope for active members
     */
    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    /**
     * Scope for active member accounts only (approved memberships)
     */
    public function scopeApprovedMembers($query)
    {
        return $query->where('account_type', 'member')
            ->where('status', 'active')
            ->whereNotNull('member_id');
    }

    /**
     * Scope for guest accounts
     */
    public function scopeGuests($query)
    {
        return $query->where('account_type', 'guest');
    }

    /**
     * Scope for blocked members
     */
    public function scopeBlocked($query)
    {
        return $query->where('status', 'blocked');
    }

    /**
     * Scope for pending members
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Generate new member ID
     */
    public static function generateMemberId(): string
    {
        $lastMember = self::whereNotNull('member_id')
            ->orderByRaw("CAST(SUBSTRING(member_id, 2) AS UNSIGNED) DESC")
            ->first();
        
        if (!$lastMember || !$lastMember->member_id) {
            return 'M001';
        }

        // Extract number from last member_id
        $lastNumber = (int) substr($lastMember->member_id, 1);
        $newNumber = $lastNumber + 1;
        
        return 'M' . str_pad($newNumber, 3, '0', STR_PAD_LEFT);
    }

    /**
     * Get max books allowed based on member type
     */
    public function getMaxBooksAllowed(): int
    {
        return match($this->type) {
            'Siswa' => 2,
            'Mahasiswa' => 3,
            'Dosen' => 5,
            'Umum' => 2,
            default => 2,
        };
    }

    /**
     * Get borrow duration in days based on member type
     */
    public function getBorrowDuration(): int
    {
        return match($this->type) {
            'Siswa' => 7,
            'Mahasiswa' => 14,
            'Dosen' => 30,
            'Umum' => 7,
            default => 7,
        };
    }
}
