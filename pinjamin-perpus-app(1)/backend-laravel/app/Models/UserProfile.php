<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserProfile extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'username',
        'display_name',
        'bio',
        'avatar_path',
        'avatar_updated_at',
        'profile_visibility',
        'username_changed_at',
        'last_active_at',
        'followers_count',
        'following_count',
        'books_read_count',
        'lists_count',
    ];

    protected function casts(): array
    {
        return [
            'avatar_updated_at' => 'datetime',
            'username_changed_at' => 'datetime',
            'last_active_at' => 'datetime',
            'followers_count' => 'integer',
            'following_count' => 'integer',
            'books_read_count' => 'integer',
            'lists_count' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isPrivate(): bool
    {
        return $this->profile_visibility === 'private';
    }

    /**
     * Scope pencarian berdasarkan username atau display name.
     */
    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(function ($q) use ($term) {
            $q->where('username', 'like', '%'.$term.'%')
                ->orWhere('display_name', 'like', '%'.$term.'%');
        });
    }
}
