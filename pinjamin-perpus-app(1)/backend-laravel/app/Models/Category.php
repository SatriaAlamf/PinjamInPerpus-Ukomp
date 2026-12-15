<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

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
        'cover_path',
        'sort_order',
    ];

    protected $appends = ['cover_url'];

    /**
     * URL gambar mosaic kategori (diunggah staf). Null bila belum ada,
     * sehingga aplikasi memakai `icon` + `color` sebagai sampul generatif.
     */
    public function getCoverUrlAttribute(): ?string
    {
        if (! $this->cover_path) {
            return null;
        }

        if (str_starts_with($this->cover_path, 'http')) {
            return $this->cover_path;
        }

        return Storage::disk('public')->url($this->cover_path);
    }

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
