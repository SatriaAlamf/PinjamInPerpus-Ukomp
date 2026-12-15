<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserBookEntry extends Model
{
    public const STATUS_CURRENTLY_READING = 'currently_reading';

    public const STATUS_WANT_TO_READ = 'want_to_read';

    public const STATUS_READ = 'read';

    public const STATUS_PAUSED = 'paused';

    public const STATUS_DID_NOT_FINISH = 'did_not_finish';

    public const STATUSES = [
        self::STATUS_CURRENTLY_READING,
        self::STATUS_WANT_TO_READ,
        self::STATUS_READ,
        self::STATUS_PAUSED,
        self::STATUS_DID_NOT_FINISH,
    ];

    protected $fillable = [
        'user_id',
        'book_id',
        'status',
        'is_favorite',
        'started_at',
        'finished_at',
        'last_status_changed_at',
    ];

    protected $casts = [
        'is_favorite' => 'boolean',
        'started_at' => 'datetime',
        'finished_at' => 'datetime',
        'last_status_changed_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
