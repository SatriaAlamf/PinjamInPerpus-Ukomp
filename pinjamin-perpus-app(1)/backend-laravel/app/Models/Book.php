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
     * Salinan fisik (eksemplar) dari judul ini.
     */
    public function copies()
    {
        return $this->hasMany(BookCopy::class);
    }

    /**
     * Rating bintang untuk buku ini (sistem baru: rating tanpa ulasan).
     */
    public function ratings()
    {
        return $this->hasMany(BookRating::class);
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
        // `pending` adalah permintaan anggota, bukan peminjaman: tidak boleh
        // mengunci stok (D-09, tanpa reservasi). `waiting_return` masih di luar rak.
        return $this->borrowings()
            ->whereIn('status', ['active', 'overdue', 'waiting_return'])
            ->count();
    }

    /**
     * Get available stock
     */
    public function getAvailableStockAttribute(): int
    {
        // COPIES_STOCK_SOURCE=copies: ketersediaan berasal dari eksemplar fisik.
        if (config('copies.stock_source') === 'copies') {
            return $this->copies()
                ->where('circulation_status', 'available')
                ->count();
        }

        return max(0, $this->stock - $this->borrowed_count);
    }

    /**
     * Get average rating — sumber: kolom agregat rating_avg (diisi saat
     * rating di-upsert), fallback hitung dari book_ratings.
     */
    public function getAverageRatingAttribute(): float
    {
        if ($this->rating_avg !== null) {
            return round((float) $this->rating_avg, 1);
        }

        $avg = $this->ratings()->avg('rating');

        return $avg ? round($avg, 1) : 0;
    }

    /**
     * Get rating count — sumber: kolom agregat rating_count.
     */
    public function getReviewCountAttribute(): int
    {
        return (int) $this->rating_count;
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
