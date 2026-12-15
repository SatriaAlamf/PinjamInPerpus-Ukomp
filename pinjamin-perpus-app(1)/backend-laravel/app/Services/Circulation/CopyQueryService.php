<?php

namespace App\Services\Circulation;

use App\Enums\CopyCondition;
use App\Enums\CopyStatus;
use App\Models\BookCopy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Query baca-saja untuk eksemplar (04 §4). Tidak melakukan mutasi.
 */
class CopyQueryService
{
    /**
     * @param  array<string,mixed>  $filters
     */
    public function paginate(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return $this->baseQuery($filters)
            ->orderBy($this->sortColumn($filters['sort'] ?? 'copy_code'), $this->sortDirection($filters['dir'] ?? 'asc'))
            ->paginate(max(1, min(100, $perPage)))
            ->withQueryString();
    }

    /**
     * @param  array<string,mixed>  $filters
     */
    public function query(array $filters = []): Builder
    {
        return $this->baseQuery($filters);
    }

    /**
     * Cari berdasarkan id, copy_code, atau ulid.
     */
    public function find(int|string $key): ?BookCopy
    {
        $query = BookCopy::query()->with(['book', 'location']);

        if (is_int($key) || ctype_digit((string) $key)) {
            return $query->whereKey((int) $key)->first();
        }

        $normalized = CopyCodeGenerator::normalize((string) $key);

        return $query->where('copy_code', $normalized)
            ->orWhere('ulid', strtoupper(trim((string) $key)))
            ->first();
    }

    /**
     * @return Collection<int,BookCopy>
     */
    public function byBook(int $bookId): Collection
    {
        return BookCopy::query()
            ->where('book_id', $bookId)
            ->with('location')
            ->orderBy('copy_seq')
            ->get();
    }

    /**
     * Agregat jumlah per status (opsional dibatasi satu judul).
     *
     * @return array{total:int,by_status:array<string,int>,loanable:int}
     */
    public function stats(?int $bookId = null): array
    {
        $query = BookCopy::query()->when($bookId !== null, fn (Builder $q) => $q->where('book_id', $bookId));

        $counts = (clone $query)->selectRaw('circulation_status, COUNT(*) as total')
            ->groupBy('circulation_status')
            ->pluck('total', 'circulation_status')
            ->all();

        $byStatus = [];
        foreach (CopyStatus::values() as $status) {
            $byStatus[$status] = (int) ($counts[$status] ?? 0);
        }

        return [
            'total' => array_sum($byStatus),
            'by_status' => $byStatus,
            'loanable' => (clone $query)
                ->where('circulation_status', CopyStatus::AVAILABLE->value)
                ->whereIn('condition', CopyCondition::loanableValues())
                ->count(),
        ];
    }

    /**
     * @param  array<string,mixed>  $filters
     */
    private function baseQuery(array $filters): Builder
    {
        $query = BookCopy::query()->with([
            'book:id,title,author,isbn,cover,category_id,stock',
            'location:id,code,name',
        ]);

        // Blueprint v1.0 / D-Q12: penanda "QR tercetak" dari event cetak
        // (qr_printed/qr_reprinted + nilai lama label_printed/label_reprinted).
        // Read-only — bukan gerbang status.
        $printedTypes = "('qr_printed','qr_reprinted','label_printed','label_reprinted')";
        $query->selectRaw(
            'book_copies.*, '
            ."EXISTS (SELECT 1 FROM book_copy_events pe WHERE pe.book_copy_id = book_copies.id AND pe.event_type IN {$printedTypes}) as has_printed_qr, "
            .'(SELECT MAX(pe.created_at) FROM book_copy_events pe '
            ."WHERE pe.book_copy_id = book_copies.id AND pe.event_type IN {$printedTypes}) as qr_last_printed_at"
        );

        if (! empty($filters['q'])) {
            $term = trim((string) $filters['q']);
            $query->where(function (Builder $q) use ($term) {
                $like = '%'.$term.'%';
                $q->where('copy_code', 'like', $like)
                    ->orWhere('ulid', 'like', $like)
                    ->orWhereHas('book', fn (Builder $b) => $b->where('title', 'like', $like)
                        ->orWhere('author', 'like', $like)
                        ->orWhere('isbn', 'like', $like));
            });
        }

        if (! empty($filters['isbn'])) {
            $isbn = trim((string) $filters['isbn']);
            $digits = preg_replace('/[^0-9Xx]/', '', $isbn);
            $query->whereHas('book', fn (Builder $b) => $b->where('isbn', 'like', "%{$isbn}%")
                ->when($digits !== '', fn (Builder $b2) => $b2->orWhereRaw("REPLACE(REPLACE(isbn, '-', ''), ' ', '') like ?", ["%{$digits}%"])));
        }

        if (! empty($filters['book_id'])) {
            $query->where('book_id', (int) $filters['book_id']);
        }

        if (! empty($filters['location_id'])) {
            $query->where('location_id', (int) $filters['location_id']);
        }

        if (! empty($filters['status'])) {
            $statuses = is_array($filters['status']) ? $filters['status'] : [$filters['status']];
            $query->whereIn('circulation_status', $statuses);
        }

        if (! empty($filters['condition'])) {
            $conditions = is_array($filters['condition']) ? $filters['condition'] : [$filters['condition']];
            $query->whereIn('condition', $conditions);
        }

        // Blueprint v1.0 §6.3: rentang tanggal registrasi.
        if (! empty($filters['created_from'])) {
            $query->where('created_at', '>=', $filters['created_from'].' 00:00:00');
        }

        if (! empty($filters['created_until'])) {
            $query->where('created_at', '<=', $filters['created_until'].' 23:59:59');
        }

        return $query;
    }

    private function sortColumn(mixed $sort): string
    {
        return in_array($sort, ['copy_code', 'created_at', 'last_inspected_at', 'condition'], true)
            ? (string) $sort
            : 'copy_code';
    }

    private function sortDirection(mixed $dir): string
    {
        return strtolower((string) $dir) === 'desc' ? 'desc' : 'asc';
    }
}
