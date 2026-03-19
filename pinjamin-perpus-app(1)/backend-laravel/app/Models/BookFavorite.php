<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookFavorite extends Model
{
    use HasFactory;

    protected $table = 'book_favorites';

    protected $fillable = [
        'member_id',
        'book_id',
    ];

    /**
     * Get the member who favorited the book
     */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Get the favorited book
     */
    public function book()
    {
        return $this->belongsTo(Book::class);
    }
}
