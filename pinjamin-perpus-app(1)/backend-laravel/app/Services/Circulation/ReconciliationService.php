<?php

namespace App\Services\Circulation;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Rekonsiliasi stok judul vs salinan fisik (03 §8.6, 04 §5.12 T7).
 *
 * Blueprint v1.0 (D-Q2): rekonsiliasi adalah LAPORAN read-only —
 * selisih stok vs salinan aktif tidak lagi bisa "diterapkan" dari UI.
 */
class ReconciliationService
{
    public function __construct() {}

    /**
     * @param  array<string,mixed>  $filters  q, type=over|under
     */
    public function drift(array $filters = [], int $perPage = 50): LengthAwarePaginator
    {
        $query = DB::table('books as b')
            ->leftJoin('book_copies as c', 'c.book_id', '=', 'b.id')
            ->selectRaw(
                'b.id as book_id, b.title, b.isbn, b.stock, '
                .'COUNT(c.id) as copies_total, '
                ."SUM(CASE WHEN c.circulation_status NOT IN ('retired','lost') THEN 1 ELSE 0 END) as copies_active, "
                ."SUM(CASE WHEN c.circulation_status = 'retired' THEN 1 ELSE 0 END) as copies_retired, "
                ."SUM(CASE WHEN c.circulation_status = 'lost' THEN 1 ELSE 0 END) as copies_lost"
            )
            ->groupBy('b.id', 'b.title', 'b.isbn', 'b.stock')
            ->havingRaw('b.stock <> SUM(CASE WHEN c.circulation_status NOT IN (\'retired\',\'lost\') THEN 1 ELSE 0 END)');

        if (! empty($filters['q'])) {
            $term = '%'.trim((string) $filters['q']).'%';
            $query->where(fn ($q) => $q->where('b.title', 'like', $term)->orWhere('b.isbn', 'like', $term));
        }

        if (($filters['type'] ?? null) === 'over') {
            $query->havingRaw('b.stock > SUM(CASE WHEN c.circulation_status NOT IN (\'retired\',\'lost\') THEN 1 ELSE 0 END)');
        } elseif (($filters['type'] ?? null) === 'under') {
            $query->havingRaw('b.stock < SUM(CASE WHEN c.circulation_status NOT IN (\'retired\',\'lost\') THEN 1 ELSE 0 END)');
        }

        return $query->orderBy('b.id')->paginate(max(1, min(200, $perPage)));
    }

    /**
     * @return array{books:int,drifted:int,over:int,under:int,stock_total:int,copies_active:int}
     */
    public function summary(): array
    {
        $row = DB::table('books as b')
            ->leftJoin('book_copies as c', 'c.book_id', '=', 'b.id')
            ->selectRaw(
                'COUNT(DISTINCT b.id) as books, COALESCE(SUM(b.stock),0) as stock_total, '
                .'COUNT(c.id) as copies_all, '
                ."SUM(CASE WHEN c.circulation_status NOT IN ('retired','lost') THEN 1 ELSE 0 END) as copies_active"
            )
            ->first();

        $over = $this->drift(['type' => 'over'], 1)->total();
        $under = $this->drift(['type' => 'under'], 1)->total();

        return [
            'books' => (int) ($row->books ?? 0),
            'drifted' => $over + $under,
            'over' => $over,
            'under' => $under,
            'stock_total' => (int) ($row->stock_total ?? 0),
            'copies_active' => (int) ($row->copies_active ?? 0),
        ];
    }
}
