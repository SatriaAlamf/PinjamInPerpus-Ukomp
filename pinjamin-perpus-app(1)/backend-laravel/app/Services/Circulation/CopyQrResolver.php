<?php

namespace App\Services\Circulation;

use App\Models\Book;
use App\Models\BookCopy;

/**
 * Resolusi payload QR (04 §5.6). Mendukung format baru dan legacy.
 *
 * Urutan: JSON (copy/book) → copy_code → ISBN → book id numerik.
 * Tidak memberi otorisasi apa pun (QR-01).
 */
class CopyQrResolver
{
    /**
     * @return array{type:string,copy:?BookCopy,book:?Book,code:?string,raw:string}
     */
    public function resolve(string $raw): array
    {
        $raw = trim($raw);

        if ($raw === '') {
            return $this->unknown($raw);
        }

        if (str_starts_with($raw, '{')) {
            $resolved = $this->resolveJson($raw);
            if ($resolved !== null) {
                return $resolved;
            }
        }

        $normalized = CopyCodeGenerator::normalize($raw);

        if (preg_match('/^PIP-EX-\d{4,6}-\d{4}$/', $normalized) === 1) {
            $copy = $this->findCopy($normalized);

            if ($copy !== null) {
                return $this->forCopy($copy, $raw);
            }

            return $this->unknown($raw, $normalized);
        }

        // Blueprint v1.0 §12: resolver TIDAK menebak — hanya format yang
        // dikenal tegas (copy_code, JSON). Angka polos/ISBN longgar tidak
        // dipetakan ke buku.
        return $this->unknown($raw);
    }

    /**
     * @return array{type:string,copy:?BookCopy,book:?Book,code:?string,raw:string}|null
     */
    private function resolveJson(string $raw): ?array
    {
        $data = json_decode($raw, true);

        if (! is_array($data)) {
            return null;
        }

        $type = isset($data['type']) ? strtolower((string) $data['type']) : null;

        $copyKey = $data['copy_code'] ?? $data['code'] ?? null;
        if (is_string($copyKey) && $copyKey !== '') {
            $copy = $this->findCopy(CopyCodeGenerator::normalize($copyKey));
            if ($copy !== null) {
                return $this->forCopy($copy, $raw);
            }
        }

        $ulid = $data['ulid'] ?? null;
        if (is_string($ulid) && $ulid !== '') {
            $copy = BookCopy::query()->where('ulid', strtoupper(trim($ulid)))->first();
            if ($copy !== null) {
                return $this->forCopy($copy, $raw);
            }
        }

        $bookId = $data['book_id'] ?? ($type === 'book' ? ($data['id'] ?? null) : null);
        if ($bookId !== null && ctype_digit((string) $bookId)) {
            $book = Book::query()->find((int) $bookId);
            if ($book !== null) {
                return $this->forBook($book, $raw);
            }
        }

        $isbn = $data['isbn'] ?? null;
        if (is_string($isbn) && $isbn !== '') {
            $book = Book::query()->where('isbn', $isbn)->first();
            if ($book !== null) {
                return $this->forBook($book, $raw);
            }
        }

        return null;
    }

    private function findCopy(string $copyCode): ?BookCopy
    {
        return BookCopy::query()
            ->with(['book:id,title,author,isbn,cover', 'location:id,code,name'])
            ->where('copy_code', $copyCode)
            ->first();
    }

    /**
     * @return array{type:string,copy:BookCopy,book:?Book,code:string,raw:string}
     */
    private function forCopy(BookCopy $copy, string $raw): array
    {
        return [
            'type' => 'copy',
            'copy' => $copy,
            'book' => $copy->book,
            'code' => $copy->copy_code,
            'raw' => $raw,
        ];
    }

    /**
     * @return array{type:string,copy:null,book:Book,code:null,raw:string}
     */
    private function forBook(Book $book, string $raw): array
    {
        return [
            'type' => 'book',
            'copy' => null,
            'book' => $book,
            'code' => null,
            'raw' => $raw,
        ];
    }

    /**
     * @return array{type:string,copy:null,book:null,code:?string,raw:string}
     */
    private function unknown(string $raw, ?string $normalized = null): array
    {
        return [
            'type' => 'unknown',
            'copy' => null,
            'book' => null,
            'code' => $normalized,
            'raw' => $raw,
        ];
    }
}
