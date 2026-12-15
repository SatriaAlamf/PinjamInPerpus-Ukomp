<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class ReadingList extends Model
{
    use SoftDeletes;

    public const VISIBILITIES = ['public', 'unlisted', 'followers', 'private'];

    protected $fillable = [
        'user_id',
        'title',
        'slug',
        'description',
        'cover_path',
        'cover_mode',
        'visibility',
        'allow_comments',
        'allow_copy',
        'allow_save',
        'items_count',
        'followers_count',
        'source_list_id',
    ];

    protected $casts = [
        'allow_comments' => 'boolean',
        'allow_copy' => 'boolean',
        'allow_save' => 'boolean',
        'items_count' => 'integer',
        'followers_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $list) {
            if (blank($list->slug)) {
                $list->slug = self::generateSlug();
            }
        });
    }

    public static function generateSlug(): string
    {
        do {
            $slug = Str::lower(Str::random(10));
        } while (self::withTrashed()->where('slug', $slug)->exists());

        return $slug;
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(ReadingListItem::class)->orderBy('position');
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(self::class, 'source_list_id');
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }
}
