<?php

namespace App\Services\Circulation;

use App\Enums\CopyCondition;
use App\Enums\CopyEventType;
use App\Exceptions\CopyTransitionException;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Location;
use App\Observers\BookCopyObserver;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Registrasi eksemplar single/bulk (04 §5.1–5.2).
 *
 * All-or-nothing: satu kegagalan membatalkan seluruh batch.
 * Tidak melakukan check-in/out (BE-04).
 */
class CopyRegistrationService
{
    public const MAX_QUANTITY = BookCopy::MAX_REGISTRATION_QUANTITY;

    public function __construct(
        private readonly CopyCodeGenerator $generator,
        private readonly CopyHistoryWriter $history,
    ) {}

    /**
     * @param  array<string,mixed>  $options  location_id, condition, acquired_at,
     *                                        acquisition_source, acquisition_price, replacement_price, notes,
     *                                        created_by, actor_role, source
     * @return array{copies:array<int,BookCopy>,generated_codes:array<int,string>,batch:string}
     */
    public function register(int $bookId, array $options = []): array
    {
        $quantity = (int) ($options['quantity'] ?? 1);

        if ($quantity < 1 || $quantity > self::MAX_QUANTITY) {
            throw new CopyTransitionException(
                'INVALID_QUANTITY',
                'Jumlah eksemplar harus antara 1 dan '.self::MAX_QUANTITY.'.',
                ['quantity' => $quantity],
                422
            );
        }

        $condition = CopyCondition::tryFrom((string) ($options['condition'] ?? CopyCondition::GOOD->value));
        if ($condition === null) {
            throw new CopyTransitionException(
                'INVALID_CONDITION',
                'Kondisi eksemplar tidak dikenal.',
                ['condition' => $options['condition'] ?? null],
                422
            );
        }

        // Blueprint v1.0 §7.3: rak, kondisi, tanggal perolehan, dan sumber
        // perolehan wajib. §4.3: status awal ditentukan kondisi —
        // good/fair langsung available, damaged masuk pemeliharaan.
        {
            if (empty($options['location_id'])) {
                throw new CopyTransitionException(
                    'LOCATION_REQUIRED',
                    'Rak/lokasi wajib diisi saat registrasi eksemplar.',
                    [],
                    422
                );
            }

            if (empty($options['acquired_at'])) {
                throw new CopyTransitionException(
                    'ACQUIRED_AT_REQUIRED',
                    'Tanggal perolehan wajib diisi saat registrasi eksemplar.',
                    [],
                    422
                );
            }

            if (empty($options['acquisition_source'])) {
                throw new CopyTransitionException(
                    'ACQUISITION_SOURCE_REQUIRED',
                    'Sumber perolehan wajib diisi saat registrasi eksemplar.',
                    [],
                    422
                );
            }

            $condition = $condition->toBlueprint();
        }

        return DB::transaction(function () use ($bookId, $quantity, $condition, $options) {
            $book = Book::query()->whereKey($bookId)->lockForUpdate()->first();

            if ($book === null) {
                throw new CopyTransitionException(
                    'BOOK_NOT_FOUND',
                    "Buku dengan id {$bookId} tidak ditemukan.",
                    ['book_id' => $bookId],
                    404
                );
            }

            $locationId = $this->resolveLocationId($options['location_id'] ?? null);
            $acquiredAt = $this->resolveDate($options['acquired_at'] ?? null);

            $batch = (string) Str::ulid();
            $source = (string) ($options['source'] ?? ($quantity > 1 ? 'bulk' : 'manual'));

            $copies = [];
            $codes = [];

            BookCopyObserver::suppress();

            try {
                for ($i = 0; $i < $quantity; $i++) {
                    $identity = $this->generator->generate($book);

                    $copy = new BookCopy;
                    $copy->forceFill([
                        'ulid' => $identity['ulid'],
                        'copy_code' => $identity['copy_code'],
                        'book_id' => $book->id,
                        'copy_seq' => $identity['copy_seq'],
                        'location_id' => $locationId,
                        'circulation_status' => $condition->requiresMaintenance() ? 'maintenance' : 'available',
                        'condition' => $condition->value,
                        'acquired_at' => $acquiredAt,
                        'acquisition_source' => $options['acquisition_source'] ?? null,
                        'acquisition_price' => $options['acquisition_price'] ?? null,
                        'replacement_price' => $options['replacement_price'] ?? null,
                        'notes' => $options['notes'] ?? null,
                        'created_by' => $options['created_by'] ?? null,
                    ])->save();

                    $this->history->write($copy, CopyEventType::REGISTERED, [
                        'to_status' => $copy->circulation_status,
                        'actor_id' => $options['created_by'] ?? null,
                        'actor_role' => $options['actor_role'] ?? null,
                        'metadata' => [
                            'batch' => $batch,
                            'quantity' => $quantity,
                            'source' => $source,
                        ],
                    ]);

                    $copies[] = $copy;
                    $codes[] = $identity['copy_code'];
                }
            } finally {
                BookCopyObserver::restore();
            }

            BookCopyObserver::syncBook((int) $book->id);

            return [
                'copies' => $copies,
                'generated_codes' => $codes,
                'batch' => $batch,
            ];
        });
    }

    /**
     * @param  array<string,mixed>  $options
     * @return array{copies:array<int,BookCopy>,generated_codes:array<int,string>,batch:string}
     */
    public function registerBulk(int $bookId, int $quantity, array $options = []): array
    {
        return $this->register($bookId, $options + ['quantity' => $quantity, 'source' => 'bulk']);
    }

    private function resolveLocationId(mixed $locationId): ?int
    {
        if ($locationId === null || $locationId === '') {
            return null;
        }

        $location = Location::query()
            ->whereKey((int) $locationId)
            ->where('is_active', true)
            ->first();

        if ($location === null) {
            throw new CopyTransitionException(
                'LOCATION_NOT_FOUND',
                'Lokasi tidak ditemukan atau tidak aktif.',
                ['location_id' => $locationId],
                422
            );
        }

        return (int) $location->id;
    }

    private function resolveDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $date = Carbon::parse((string) $value);
        } catch (\Throwable) {
            throw new CopyTransitionException(
                'INVALID_DATE',
                'Tanggal perolehan tidak valid.',
                ['acquired_at' => $value],
                422
            );
        }

        if ($date->isAfter(today())) {
            throw new CopyTransitionException(
                'INVALID_DATE',
                'Tanggal perolehan tidak boleh di masa depan.',
                ['acquired_at' => $value],
                422
            );
        }

        return $date->toDateString();
    }
}
