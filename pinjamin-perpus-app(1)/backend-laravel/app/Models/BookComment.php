<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BookComment extends Model
{
    use SoftDeletes;

    public const STATUS_VISIBLE = 'visible';

    public const STATUS_HIDDEN = 'hidden';

    public const STATUS_REMOVED = 'removed';

    protected $fillable = [
        'book_id',
        'user_id',
        'parent_id',
        'body',
        'is_spoiler',
        'status',
        'liked_count',
        'replies_count',
        'edited_at',
    ];

    protected $casts = [
        'is_spoiler' => 'boolean',
        'liked_count' => 'integer',
        'replies_count' => 'integer',
        'edited_at' => 'datetime',
    ];

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('created_at');
    }

    public function likes(): HasMany
    {
        return $this->hasMany(CommentLike::class);
    }

    public function isVisible(): bool
    {
        return $this->status === self::STATUS_VISIBLE;
    }
}
