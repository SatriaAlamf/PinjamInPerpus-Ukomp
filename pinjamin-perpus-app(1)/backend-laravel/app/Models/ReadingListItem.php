<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReadingListItem extends Model
{
    protected $fillable = [
        'reading_list_id',
        'book_id',
        'position',
        'note',
    ];

    protected $casts = [
        'position' => 'integer',
    ];

    public function list(): BelongsTo
    {
        return $this->belongsTo(ReadingList::class, 'reading_list_id');
    }

    public function book(): BelongsTo
    {
        return $this->belongsTo(Book::class);
    }
}
