<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasFactory, Notifiable, HasApiTokens;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'google_id',
        'phone',
        'photo',
        'role',
        'status',
        'email_verified_at',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Member domain profile (1:1)
     */
    public function member()
    {
        return $this->hasOne(Member::class, 'user_id');
    }

    /**
     * Guest domain profile (1:1)
     */
    public function guest()
    {
        return $this->hasOne(Guest::class, 'user_id');
    }

    /**
     * Admin/Staff domain profile (1:1)
     */
    public function adminProfile()
    {
        return $this->hasOne(Admin::class, 'user_id');
    }

    /**
     * Get borrowings processed by this staff user
     */
    public function processedBorrowings()
    {
        return $this->hasMany(Borrowing::class, 'processed_by');
    }

    /**
     * Get extension requests processed by this staff user
     */
    public function processedExtensionRequests()
    {
        return $this->hasMany(ExtensionRequest::class, 'processed_by');
    }

    /**
     * Check if user has administrative or staff role
     */
    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'petugas', 'staff'], true);
    }

    /**
     * Check if user is a library member
     */
    public function isMember(): bool
    {
        return $this->role === 'member';
    }

    /**
     * Check if user is a guest
     */
    public function isGuest(): bool
    {
        return $this->role === 'guest';
    }
}
