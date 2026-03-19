<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReviewLike extends Model
{
    use HasFactory;

    protected $table = 'review_likes';

    protected $fillable = [
        'review_id',
        'member_id',
    ];

    /**
     * Get the review that was liked
     */
    public function review()
    {
        return $this->belongsTo(BookReview::class, 'review_id');
    }

    /**
     * Get the member who liked the review
     */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }
}
