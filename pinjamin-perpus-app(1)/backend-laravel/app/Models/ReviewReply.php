<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReviewReply extends Model
{
    use HasFactory;

    protected $table = 'review_replies';

    protected $fillable = [
        'review_id',
        'member_id',
        'content',
        'is_hidden',
        'hidden_reason',
    ];

    protected function casts(): array
    {
        return [
            'is_hidden' => 'boolean',
        ];
    }

    /**
     * Get the review this reply belongs to
     */
    public function review()
    {
        return $this->belongsTo(BookReview::class, 'review_id');
    }

    /**
     * Get the member who wrote this reply
     */
    public function member()
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * Scope for visible (not hidden) replies
     */
    public function scopeVisible($query)
    {
        return $query->where('is_hidden', false);
    }
}
