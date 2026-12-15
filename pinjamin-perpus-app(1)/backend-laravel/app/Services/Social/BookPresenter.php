<?php

namespace App\Services\Social;

use App\Models\Book;
use Illuminate\Support\Facades\Storage;

/**
 * Bentuk ringkas buku untuk konsumsi fitur sosial.
 *
 * Tidak pernah memuat stok/eksemplar/denda — hanya metadata judul (D-10).
 */
class BookPresenter
{
    /**
     * @return array{id:int,title:string,author:string,cover:?string,cover_url:?string,average_rating:float}
     */
    public function summary(Book $book): array
    {
        $cover = $book->cover;

        return [
            'id' => $book->id,
            'title' => $book->title,
            'author' => $book->author,
            'cover' => $cover,
            'cover_url' => $cover
                ? (str_starts_with($cover, 'http') ? $cover : Storage::disk('public')->url($cover))
                : null,
            'average_rating' => (float) $book->average_rating,
        ];
    }
}
