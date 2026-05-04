<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Book extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'title',
        'author',
        'publisher',
        'publish_year',
        'isbn',
        'category_id',
        'stock',
        'replacement_price',
        'description',
        'cover',
        'pages',
        'language',
    ];

    /**
     * Get the attributes that should be cast.
     */
    protected function casts(): array
    {
        return [
            'publish_year' => 'integer',
            'stock' => 'integer',
            'replacement_price' => 'integer',
            'pages' => 'integer',
        ];
    }

    /**
     * Get the category of this book
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get borrowings for this book
     */
    public function borrowings()
    {
        return $this->hasMany(Borrowing::class);
    }

    /**
     * Get reviews for this book
     */
    public function reviews()
    {
        return $this->hasMany(BookReview::class);
    }

    /**
     * Get favorites for this book
     */
    public function favorites()
    {
        return $this->hasMany(BookFavorite::class);
    }

    /**
     * Get favorite count
     */
    public function getFavoriteCountAttribute(): int
    {
        return $this->favorites()->count();
    }

    /**
     * Get count of currently borrowed copies
     */
    public function getBorrowedCountAttribute(): int
    {
        return $this->borrowings()
            ->whereIn('status', ['active', 'overdue', 'pending'])
            ->count();
    }

    /**
     * Get available stock
     */
    public function getAvailableStockAttribute(): int
    {
        return max(0, $this->stock - $this->borrowed_count);
    }

    /**
     * Get average rating
     */
    public function getAverageRatingAttribute(): float
    {
        $avg = $this->reviews()->avg('rating');
        return $avg ? round($avg, 1) : 0;
    }

    /**
     * Get review count
     */
    public function getReviewCountAttribute(): int
    {
        return $this->reviews()->count();
    }

    /**
     * Check if book is available
     */
    public function getIsAvailableAttribute(): bool
    {
        return $this->available_stock > 0;
    }

    /**
     * Get total borrow count (all time)
     */
    public function getTotalBorrowedAttribute(): int
    {
        return $this->borrowings()->count();
    }

    /**
     * Scope for available books
     */
    public function scopeAvailable($query)
    {
        return $query->whereRaw('stock > (
            SELECT COUNT(*) FROM borrowings 
            WHERE borrowings.book_id = books.id 
            AND borrowings.status IN ("active", "overdue", "pending")
        )');
    }

    /**
     * Scope for books by category
     */
    public function scopeByCategory($query, $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    /**
     * Scope for searching books
     */
    public function scopeSearch($query, $keyword)
    {
        return $query->where(function ($q) use ($keyword) {
            $q->where('title', 'like', "%{$keyword}%")
                ->orWhere('author', 'like', "%{$keyword}%")
                ->orWhere('isbn', 'like', "%{$keyword}%");
        });
    }
}
