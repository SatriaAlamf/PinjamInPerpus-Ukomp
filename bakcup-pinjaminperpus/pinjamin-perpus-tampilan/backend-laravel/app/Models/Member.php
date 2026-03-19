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
        'name',
        'email',
        'password',
        'phone',
        'address',
        'type',
        'status',
        'photo',
        'identity_card',
        'fines',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'fines' => 'integer',
        ];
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
        $driver = \DB::getDriverName();
        if ($driver === 'sqlite') {
            $lastMember = self::whereNotNull('member_id')
                ->orderByRaw("CAST(SUBSTR(member_id, 2) AS INTEGER) DESC")
                ->first();
        } else {
            $lastMember = self::whereNotNull('member_id')
                ->orderByRaw("CAST(SUBSTRING(member_id, 2) AS UNSIGNED) DESC")
                ->first();
        }
        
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
