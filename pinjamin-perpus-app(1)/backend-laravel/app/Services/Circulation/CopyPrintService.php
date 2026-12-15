<?php

namespace App\Services\Circulation;

use App\Enums\CopyEventType;
use App\Exceptions\CopyTransitionException;
use App\Models\BookCopy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * Blueprint Eksemplar v1.0 — pencetakan QR dari daftar eksemplar (§8).
 *
 * Menggantikan LabelService untuk alur blueprint:
 *  - tanpa status label dan tanpa langkah "tandai tercetak" terpisah;
 *  - satu aksi "Cetak" = pratinjau + pencatatan event qr_printed;
 *  - cetak ulang memakai identitas yang sama (tidak membuat unit baru);
 *  - pencetakan TIDAK mengubah status operasional;
 *  - mendukung dua ukuran stiker (D-Q9): 80x50 dan 50x30 mm.
 */
class CopyPrintService
{
    public const MAX_PER_BATCH = 50;

    public const LAYOUTS = [
        '80x50' => ['width_mm' => 80, 'height_mm' => 50, 'per_a4_row' => 2],
        '50x30' => ['width_mm' => 50, 'height_mm' => 30, 'per_a4_row' => 3],
    ];

    public function __construct(private readonly CopyHistoryWriter $history) {}

    /** Kandidat cetak: seluruh unit kecuali retired (unit retired tidak ditempel ulang). */
    public function candidates(array $filters = [], int $perPage = 20): LengthAwarePaginator
    {
        return BookCopy::query()
            ->with(['book:id,title,author,isbn', 'location:id,code,name'])
            ->where('circulation_status', '!=', 'retired')
            ->when(! empty($filters['book_id']), fn ($q) => $q->where('book_id', (int) $filters['book_id']))
            ->when(! empty($filters['q']), function ($q) use ($filters) {
                $term = '%'.trim((string) $filters['q']).'%';
                $q->where(function ($inner) use ($term) {
                    $inner->where('copy_code', 'like', $term)
                        ->orWhereHas('book', fn ($b) => $b->where('title', 'like', $term));
                });
            })
            ->orderBy('copy_code')
            ->paginate(max(1, min(100, $perPage)));
    }

    /**
     * Susun data label untuk pratinjau cetak.
     *
     * @param  array<int,int>  $copyIds
     * @param  string  $layout  80x50 | 50x30
     * @return array{labels:array<int,array<string,mixed>>,skipped:array<int,array{code:string,reason:string}>,layout:array<string,mixed>}
     */
    public function preview(array $copyIds, string $layout = '80x50'): array
    {
        $ids = $this->normalizeIds($copyIds);
        $layoutMeta = $this->resolveLayout($layout);

        $copies = BookCopy::query()
            ->with(['book:id,title,author,isbn', 'location:id,code,name'])
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        $labels = [];
        $skipped = [];

        foreach ($ids as $id) {
            $copy = $copies->get($id);

            if ($copy === null) {
                $skipped[] = ['code' => "#{$id}", 'reason' => 'COPY_NOT_FOUND'];
                continue;
            }

            if ($copy->circulation_status === 'retired') {
                $skipped[] = ['code' => $copy->copy_code, 'reason' => 'COPY_RETIRED'];
                continue;
            }

            $labels[] = [
                'book_copy_id' => (int) $copy->id,
                'copy_code' => $copy->copy_code,
                'book_title' => $copy->book?->title,
                'author' => $copy->book?->author,
                'isbn' => $copy->book?->isbn,
                'location' => $copy->location?->code,
                'payload' => json_encode([
                    'type' => 'copy',
                    'copy_code' => $copy->copy_code,
                    'ulid' => $copy->ulid,
                    'book_id' => (int) $copy->book_id,
                ]),
            ];
        }

        return ['labels' => $labels, 'skipped' => $skipped, 'layout' => $layoutMeta];
    }

    /**
     * Catat pencetakan: satu panggilan = pratinjau tercetak + event.
     * Unit yang sudah pernah dicetak dicatat sebagai qr_reprinted.
     *
     * @param  array<int,int>  $copyIds
     * @return array{printed:array<int,array<string,mixed>>,skipped:array<int,array{code:string,reason:string}>}
     */
    public function recordPrint(array $copyIds, array $context = []): array
    {
        $preview = $this->preview($copyIds, (string) ($context['layout'] ?? '80x50'));
        $printed = [];

        foreach ($preview['labels'] as $label) {
            $result = DB::transaction(function () use ($label, $context) {
                /** @var BookCopy|null $copy */
                $copy = BookCopy::query()->whereKey($label['book_copy_id'])->lockForUpdate()->first();

                if ($copy === null || $copy->circulation_status === 'retired') {
                    return null;
                }

                $alreadyPrinted = $copy->events()
                    ->whereIn('event_type', ['qr_printed', 'qr_reprinted', 'label_printed', 'label_reprinted'])
                    ->exists();

                $this->history->write(
                    $copy,
                    $alreadyPrinted ? CopyEventType::QR_REPRINTED : CopyEventType::QR_PRINTED,
                    [
                        'actor_id' => $context['actor_id'] ?? null,
                        'actor_role' => $context['actor_role'] ?? null,
                        'reason' => $context['reason'] ?? ($alreadyPrinted ? 'cetak ulang QR' : null),
                        'metadata' => [
                            'layout' => $context['layout'] ?? '80x50',
                            'printer' => $context['printer'] ?? null,
                            'batch' => $context['batch'] ?? null,
                        ],
                    ]
                );

                return [
                    'book_copy_id' => (int) $copy->id,
                    'copy_code' => $copy->copy_code,
                    'reprint' => $alreadyPrinted,
                ];
            });

            if ($result !== null) {
                $printed[] = $result;
            }
        }

        return ['printed' => $printed, 'skipped' => $preview['skipped']];
    }

    /**
     * Cetak ulang satu unit dengan identitas yang sama (§8.3).
     */
    public function reprint(BookCopy $copy, array $context = []): BookCopy
    {
        return DB::transaction(function () use ($copy, $context) {
            /** @var BookCopy $locked */
            $locked = BookCopy::query()->whereKey($copy->id)->lockForUpdate()->firstOrFail();

            if ($locked->circulation_status === 'retired') {
                throw CopyTransitionException::terminal('retired', ['copy_id' => $locked->id]);
            }

            $this->history->write($locked, CopyEventType::QR_REPRINTED, [
                'actor_id' => $context['actor_id'] ?? null,
                'actor_role' => $context['actor_role'] ?? null,
                'reason' => $context['reason'] ?? 'cetak ulang QR',
                'metadata' => [
                    'layout' => $context['layout'] ?? '80x50',
                    'printer' => $context['printer'] ?? null,
                ],
            ]);

            return $locked->refresh();
        });
    }

    /** @param  array<int,mixed>  $copyIds */
    private function normalizeIds(array $copyIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $copyIds)));

        if ($ids === []) {
            throw new CopyTransitionException(
                'INVALID_SELECTION',
                'Pilih minimal satu eksemplar.',
                [],
                422
            );
        }

        if (count($ids) > self::MAX_PER_BATCH) {
            throw new CopyTransitionException(
                'TOO_MANY_LABELS',
                'Maksimal '.self::MAX_PER_BATCH.' QR per pencetakan.',
                ['requested' => count($ids)],
                422
            );
        }

        return $ids;
    }

    /** @return array{layout:string,width_mm:int,height_mm:int,per_a4_row:int} */
    private function resolveLayout(string $layout): array
    {
        $meta = self::LAYOUTS[$layout] ?? null;

        if ($meta === null) {
            throw new CopyTransitionException(
                'INVALID_LAYOUT',
                'Tata letak tidak dikenal. Gunakan 80x50 atau 50x30.',
                ['layout' => $layout],
                422
            );
        }

        return ['layout' => $layout] + $meta;
    }
}
