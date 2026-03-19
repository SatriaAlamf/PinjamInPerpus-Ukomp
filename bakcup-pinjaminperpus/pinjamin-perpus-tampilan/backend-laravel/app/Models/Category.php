<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     */
    protected $fillable = [
        'name',
        'description',
        'icon',
        'color',
    ];

    /**
     * Get books in this category
     */
    public function books()
    {
        return $this->hasMany(Book::class);
    }

    /**
     * Get books count
     */
    public function getBooksCountAttribute(): int
    {
        return $this->books()->count();
    }
}
