<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class UserPrivacySettings extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'collection_visibility',
        'ratings_visibility',
        'followers_list_visibility',
        'following_list_visibility',
        'lists_default_visibility',
        'allow_mentions',
        'hide_from_search',
        'privacy_epoch',
    ];

    protected function casts(): array
    {
        return [
            'allow_mentions' => 'boolean',
            'hide_from_search' => 'boolean',
            'privacy_epoch' => 'integer',
        ];
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string,mixed>
     */
    public static function defaults(): array
    {
        return [
            'collection_visibility' => 'followers',
            'ratings_visibility' => 'followers',
            'followers_list_visibility' => 'public',
            'following_list_visibility' => 'public',
            'lists_default_visibility' => 'public',
            'allow_mentions' => true,
            'hide_from_search' => false,
            'privacy_epoch' => 0,
        ];
    }
}
