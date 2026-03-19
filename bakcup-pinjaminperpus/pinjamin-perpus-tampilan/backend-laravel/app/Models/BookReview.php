<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookReview extends Model
{
    use HasFactory;

    /**
     * The table associated with the model.
     */
    protected $table = 'book_reviews';

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'book_id',
        'member_id',
        'rating',
        'comment',
        'is_reported',
        'report_reason',
        'reported_at',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_reported' => 'boolean',
            'reported_at' => 'datetime',
        ];
    }

    /**
     * Get the book being reviewed
     */
    public function book()
    {
        return $this->belongsTo(Book::class);
    }

    /**
     * Get the member who wrote the review
     */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Scope for reported reviews
     */
    public function scopeReported($query)
    {
        return $query->where('is_reported', true);
    }

    /**
     * Scope for normal (not reported) reviews
     */
    public function scopeNotReported($query)
    {
        return $query->where('is_reported', false);
    }
}
