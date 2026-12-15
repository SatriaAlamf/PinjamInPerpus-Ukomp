<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookCopy;
use App\Services\Circulation\CopyQrResolver;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Cek kelayakan eksemplar untuk anggota (04 §7.10, API-01).
 *
 * Read-only: tidak mengubah data, tidak mengirim kondisi unit, tidak
 * mengirim kode eksemplar milik anggota lain.
 */
class CopyController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly CopyQrResolver $resolver) {}

    public function eligibility(Request $request): JsonResponse
    {
        $validated = $request->validate([
            // Label QR eksemplar berbentuk JSON ({type,copy_code,ulid,book_id})
            // sehingga batas 64 karakter membuat scan label asli gagal 422.
            'code' => ['required', 'string', 'max:512'],
        ]);

        $resolved = $this->resolver->resolve($validated['code']);

        /** @var BookCopy|null $copy */
        $copy = $resolved['copy'];

        if ($copy === null) {
            return $this->errorResponse('Eksemplar tidak ditemukan', 404, ['code' => 'COPY_NOT_FOUND']);
        }

        $member = $request->user();
        $book = $copy->book ?? Book::find($copy->book_id);

        $activeBorrowing = $member->borrowings()
            ->whereIn('status', ['active', 'overdue', 'waiting_return'])
            ->where('book_id', $copy->book_id)
            ->first();

        $activeCount = $member->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue', 'waiting_return'])
            ->count();

        $quotaLeft = max(0, $member->getMaxBooksAllowed() - $activeCount);
        $hasFines = (float) ($member->fines ?? 0) > 0;

        [$loanable, $reasonCode, $reasonText] = $this->evaluate(
            $copy,
            $member->status === 'active',
            $hasFines,
            $quotaLeft,
            $activeBorrowing !== null
        );

        return $this->successResponse([
            'copy' => [
                'copy_code' => $copy->copy_code,
                'location' => $copy->location?->code,
            ],
            'book' => [
                'id' => $book?->id,
                'title' => $book?->title,
                'author' => $book?->author,
                'cover' => $book?->cover,
            ],
            'loanable' => $loanable,
            'reason_code' => $reasonCode,
            'reason_text' => $reasonText,
            'can_request_borrow' => $loanable,
            'can_request_return' => $activeBorrowing !== null
                && in_array($activeBorrowing->status, ['active', 'overdue'], true),
            'can_request_extension' => $activeBorrowing !== null
                && $activeBorrowing->status === 'active'
                && ! $activeBorrowing->is_overdue,
            'active_borrowing_id' => $activeBorrowing?->id,
            'quota_left' => $quotaLeft,
        ]);
    }

    /**
     * @return array{0:bool,1:?string,2:?string}
     */
    private function evaluate(
        BookCopy $copy,
        bool $memberActive,
        bool $hasFines,
        int $quotaLeft,
        bool $alreadyBorrowingTitle
    ): array {
        if ($copy->circulation_status === 'retired') {
            return [false, 'RETIRED', 'Eksemplar sudah tidak digunakan'];
        }

        if ($copy->circulation_status === 'lost') {
            return [false, 'LOST', 'Eksemplar dinyatakan hilang'];
        }

        if ($copy->circulation_status === 'maintenance') {
            return [false, 'MAINTENANCE', 'Eksemplar sedang diperbaiki'];
        }

        if ($copy->circulation_status === 'on_loan') {
            return [false, 'ON_LOAN', 'Sedang dipinjam'];
        }

        if ($copy->circulation_status === 'pending_label') {
            return [false, 'LABEL_PENDING', 'Eksemplar belum siap dipinjam'];
        }

        if ($copy->circulation_status !== 'available') {
            return [false, 'NOT_AVAILABLE', 'Eksemplar tidak tersedia'];
        }

        if (! $memberActive) {
            return [false, 'MEMBER_INACTIVE', 'Akun Anda tidak aktif'];
        }

        if ($hasFines) {
            return [false, 'MEMBER_HAS_FINES', 'Anda memiliki denda yang belum dibayar'];
        }

        if ($alreadyBorrowingTitle) {
            return [false, 'ALREADY_BORROWED_TITLE', 'Anda sedang meminjam judul ini'];
        }

        if ($quotaLeft <= 0) {
            return [false, 'QUOTA_EXCEEDED', 'Batas peminjaman Anda sudah tercapai'];
        }

        return [true, null, null];
    }

    /**
     * Ringkasan ketersediaan untuk halaman detail buku.
     *
     * Angka agregat tetap seperti blueprint API-01 (tanpa kode unit), ditambah:
     * - `by_location`: rekap per rak beserta lokasi fisik (lantai/zona/rak),
     * - `items`: satu baris per eksemplar berisi status + rak tempat unit itu
     *   berada, agar pembaca tahu harus mengambil buku di rak mana.
     *
     * @return array{total:int,available:int,maintenance:int,on_loan:int,by_location:array<int,array<string,mixed>>,items:array<int,array<string,mixed>>}
     */
    public static function availability(Book $book): array
    {
        $copies = BookCopy::query()
            ->leftJoin('locations', 'locations.id', '=', 'book_copies.location_id')
            ->where('book_copies.book_id', $book->id)
            ->orderBy('book_copies.copy_seq')
            ->get([
                'book_copies.copy_seq',
                'book_copies.circulation_status',
                'locations.code as location_code',
                'locations.name as location_name',
                'locations.floor as location_floor',
                'locations.zone as location_zone',
                'locations.shelf as location_shelf',
            ]);

        // Rekap per rak (code + name lokasi) — urut dari yang paling banyak tersedia.
        $byLocation = $copies
            ->groupBy(fn ($copy) => (string) ($copy->location_code ?? '').'|'.(string) ($copy->location_name ?? ''))
            ->map(function ($group) {
                $first = $group->first();

                return [
                    'code' => $first->location_code,
                    'name' => $first->location_name,
                    'floor' => $first->location_floor,
                    'zone' => $first->location_zone,
                    'shelf' => $first->location_shelf,
                    'total' => $group->count(),
                    'available' => $group->where('circulation_status', 'available')->count(),
                    'on_loan' => $group->where('circulation_status', 'on_loan')->count(),
                    'maintenance' => $group->where('circulation_status', 'maintenance')->count(),
                ];
            })
            ->sortByDesc('available')
            ->values()
            ->all();

        // Satu baris per eksemplar: nomor urut (bukan copy_code) + status + rak.
        $items = $copies
            ->map(fn ($copy) => [
                'seq' => (int) $copy->copy_seq,
                'status' => $copy->circulation_status,
                'status_label' => self::statusLabel($copy->circulation_status),
                'loanable' => $copy->circulation_status === 'available',
                'location' => [
                    'code' => $copy->location_code,
                    'name' => $copy->location_name,
                    'floor' => $copy->location_floor,
                    'zone' => $copy->location_zone,
                    'shelf' => $copy->location_shelf,
                ],
            ])
            ->values()
            ->all();

        return [
            'total' => $copies->count(),
            'available' => $copies->where('circulation_status', 'available')->count(),
            'maintenance' => $copies->where('circulation_status', 'maintenance')->count(),
            'on_loan' => $copies->where('circulation_status', 'on_loan')->count(),
            'by_location' => $byLocation,
            'items' => $items,
        ];
    }

    /** Label status sirkulasi eksemplar untuk tampilan pembaca. */
    private static function statusLabel(?string $status): string
    {
        return match ($status) {
            'available' => 'Tersedia',
            'on_loan' => 'Sedang dipinjam',
            'maintenance' => 'Dalam perawatan',
            'lost' => 'Hilang',
            'retired' => 'Tidak digunakan',
            'pending_label' => 'Belum siap dipinjam',
            default => 'Tidak diketahui',
        };
    }
}
