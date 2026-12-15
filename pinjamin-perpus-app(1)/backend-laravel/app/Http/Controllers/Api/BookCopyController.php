<?php

namespace App\Http\Controllers\Api;

use App\Enums\CopyCondition;
use App\Enums\CopyEventType;
use App\Enums\CopyStatus;
use App\Exceptions\CopyTransitionException;
use App\Http\Controllers\Controller;
use App\Http\Requests\ChangeCopyConditionRequest;
use App\Http\Requests\ScanCopyRequest;
use App\Http\Requests\StoreBulkCopiesRequest;
use App\Http\Requests\StoreCopyRequest;
use App\Http\Requests\TransitionCopyRequest;
use App\Http\Requests\UpdateCopyRequest;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\BookCopyEvent;
use App\Models\Borrowing;
use App\Services\Circulation\CopyHistoryWriter;
use App\Services\Circulation\CopyQrResolver;
use App\Services\Circulation\CopyQueryService;
use App\Services\Circulation\CopyRegistrationService;
use App\Services\Circulation\CopyStatusService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class BookCopyController extends Controller
{
    use ApiResponse;

    /** Permission minimum per aksi transisi (02 §3.3). */
    private const ACTION_PERMISSIONS = [
        'send_to_maintenance' => 'copies.status.update',
        'checkout' => 'copies.status.update',
        'checkin' => 'copies.status.update',
        'report_lost' => 'copies.lost.report',
        'resolve_found' => 'copies.lost.resolve',
        'complete_maintenance' => 'copies.maintenance.manage',
        'renew' => 'copies.status.update',
        'correct_return' => 'copies.override',
        'manual_correction' => 'copies.override',
    ];

    public function __construct(
        private readonly CopyQueryService $queries,
        private readonly CopyRegistrationService $registration,
        private readonly CopyStatusService $status,
        private readonly CopyHistoryWriter $history,
        private readonly CopyQrResolver $resolver,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = [
            'q' => $request->query('q') ?? $request->query('search'),
            'isbn' => $request->query('isbn'),
            'book_id' => $request->query('book_id'),
            'location_id' => $request->query('location_id'),
            'status' => $request->query('status'),
            'condition' => $request->query('condition'),
            'created_from' => $request->query('created_from'),
            'created_until' => $request->query('created_until'),
            'sort' => $request->query('sort', 'copy_code'),
            'dir' => $request->query('dir', 'asc'),
        ];

        $page = $this->queries->paginate($filters, (int) $request->query('per_page', 20));

        return $this->paginatedResponse($page, 'Daftar eksemplar');
    }

    public function show(Request $request, BookCopy $copy): JsonResponse
    {
        $copy->load(['book:id,title,author,isbn,cover,category_id,stock', 'location:id,code,name']);

        $data = $copy->toArray();
        $data['loanable'] = $copy->isLoanable();

        if ($request->user()?->hasPermission('borrowings.view')) {
            $active = Borrowing::query()
                ->with('member:id,member_id,name')
                ->where('book_copy_id', $copy->id)
                ->whereIn('status', ['pending', 'active', 'overdue', 'waiting_return'])
                ->orderByDesc('id')
                ->first();

            $data['active_borrowing'] = $active?->only(['id', 'status', 'borrow_date', 'due_date']);

            // Blueprint v1.0 §6.5-C: detail eksemplar menampilkan nama
            // anggota pemegang unit.
            if ($active !== null) {
                $data['active_borrowing']['member_name'] = $active->member?->name;
                $data['active_borrowing']['member_id'] = $active->member?->member_id;
            }
        }

        return $this->successResponse($data, 'Detail eksemplar');
    }

    public function store(StoreCopyRequest $request): JsonResponse
    {
        $result = $this->registration->register(
            (int) $request->validated('book_id'),
            $this->registrationOptions($request)
        );

        return $this->successResponse([
            'copies' => array_map(fn (BookCopy $copy) => $copy->fresh(['book', 'location']), $result['copies']),
            'generated_codes' => $result['generated_codes'],
            'batch' => $result['batch'],
        ], 'Eksemplar berhasil didaftarkan', 201);
    }

    public function bulkStore(StoreBulkCopiesRequest $request): JsonResponse
    {
        $result = $this->registration->registerBulk(
            (int) $request->validated('book_id'),
            (int) $request->validated('quantity'),
            $this->registrationOptions($request)
        );

        return $this->successResponse([
            'copies' => $result['copies'],
            'generated_codes' => $result['generated_codes'],
            'batch' => $result['batch'],
        ], 'Eksemplar berhasil didaftarkan', 201);
    }

    public function update(UpdateCopyRequest $request, BookCopy $copy): JsonResponse
    {
        $data = array_filter(
            $request->validated(),
            fn ($value) => $value !== null
        );

        $changed = [];
        foreach ($data as $field => $value) {
            $before = $copy->getAttribute($field);
            if ((string) $before !== (string) $value) {
                $changed[$field] = ['before' => $before, 'after' => $value];
            }
        }

        if ($changed === []) {
            return $this->successResponse($copy->load(['book', 'location']), 'Tidak ada perubahan');
        }

        DB::transaction(function () use ($copy, $data, $changed, $request) {
            $oldLocationId = $copy->location_id;

            $copy->forceFill($data)->save();

            // Blueprint v1.0 §14: perubahan lokasi menulis event
            // location_changed dengan lokasi sebelum/sesudah.
            if (array_key_exists('location_id', $changed)) {
                $this->history->write($copy, CopyEventType::LOCATION_CHANGED, [
                    'actor_id' => $request->user()?->id,
                    'actor_role' => $request->user()?->role,
                    'reason' => 'Perubahan lokasi rak',
                    'old_location_id' => $oldLocationId,
                    'new_location_id' => $copy->location_id,
                    'metadata' => ['changed' => $changed],
                ]);
            } else {
                $this->history->write($copy, 'updated', [
                    'actor_id' => $request->user()?->id,
                    'actor_role' => $request->user()?->role,
                    'metadata' => ['changed' => $changed],
                ]);
            }
        });

        return $this->successResponse($copy->fresh(['book', 'location']), 'Eksemplar diperbarui');
    }

    public function condition(ChangeCopyConditionRequest $request, BookCopy $copy): JsonResponse
    {
        $updated = $this->status->changeCondition(
            $copy,
            \App\Enums\CopyCondition::from($request->validated('condition')),
            [
                'actor_id' => $request->user()?->id,
                'actor_role' => $request->user()?->role,
                'reason' => $request->validated('reason'),
                'metadata' => ['photos' => $request->validated('photos', [])],
            ]
        );

        return $this->successResponse($updated, 'Kondisi eksemplar diperbarui');
    }

    public function transition(TransitionCopyRequest $request, BookCopy $copy): JsonResponse
    {
        $action = (string) $request->validated('action');
        $this->assertActionPermission($request, $action);

        $updated = $this->status->apply($copy, $action, $request->context());

        return $this->successResponse($updated, 'Status eksemplar diperbarui');
    }

    /**
     * Koreksi manual oleh admin (T-17, permission copies.override).
     * Wajib alasan >= 10 karakter dan konfirmasi copy_code.
     */
    public function override(Request $request, BookCopy $copy): JsonResponse
    {
        $validated = $request->validate([
            'to_status' => ['required', Rule::enum(CopyStatus::class)],
            'condition' => ['nullable', Rule::in(CopyCondition::acceptableValues())],
            'reason' => ['required', 'string', 'min:10', 'max:255'],
            'confirm_code' => ['required', 'string', 'max:32'],
        ]);

        if (trim($validated['confirm_code']) !== $copy->copy_code) {
            throw new CopyTransitionException(
                'CONFIRMATION_MISMATCH',
                'Kode konfirmasi tidak cocok dengan kode eksemplar.',
                ['copy_id' => $copy->id],
                422
            );
        }

        $updated = $this->status->apply($copy, 'manual_correction', [
            'to_status' => $validated['to_status'],
            'condition' => $validated['condition'] ?? null,
            'reason' => $validated['reason'],
            'actor_id' => $request->user()?->id,
            'actor_role' => $request->user()?->role,
        ]);

        return $this->successResponse($updated, 'Koreksi manual diterapkan');
    }

    public function reportLost(Request $request, BookCopy $copy): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'metadata' => ['nullable', 'array'],
        ]);

        $updated = $this->status->apply($copy, 'report_lost', $validated + [
            'actor_id' => $request->user()?->id,
            'actor_role' => $request->user()?->role,
        ]);

        return $this->successResponse($updated, 'Eksemplar ditandai hilang');
    }

    public function resolveFound(Request $request, BookCopy $copy): JsonResponse
    {
        $validated = $request->validate([
            'condition' => ['required', \Illuminate\Validation\Rule::enum(\App\Enums\CopyCondition::class)],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->status->apply($copy, 'resolve_found', $validated + [
            'actor_id' => $request->user()?->id,
            'actor_role' => $request->user()?->role,
        ]);

        return $this->successResponse($updated, 'Eksemplar ditandai ditemukan');
    }

    public function history(Request $request, BookCopy $copy): JsonResponse
    {
        $events = $copy->events()
            ->with('actor:id,name')
            ->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 20));

        return $this->paginatedResponse($events, 'Riwayat eksemplar');
    }

    public function qr(BookCopy $copy): JsonResponse
    {
        $payload = json_encode([
            'type' => 'copy',
            'copy_code' => $copy->copy_code,
            'ulid' => $copy->ulid,
            'book_id' => (int) $copy->book_id,
        ]);

        $data = ['payload' => $payload, 'copy_code' => $copy->copy_code, 'svg' => null];

        try {
            $svg = QrCode::format('svg')->size(300)->margin(2)->generate($payload);
            $data['svg'] = 'data:image/svg+xml;base64,'.base64_encode($svg);
        } catch (\Throwable $e) {
            $data['error'] = 'QR renderer tidak tersedia';
        }

        return $this->successResponse($data, 'Payload QR eksemplar');
    }

    public function lookup(ScanCopyRequest $request): JsonResponse
    {
        $result = $this->resolver->resolve((string) $request->validated('code'));

        if ($result['type'] === 'unknown') {
            return $this->errorResponse('Kode tidak dikenali', 404, ['code' => 'COPY_NOT_FOUND']);
        }

        return $this->successResponse($this->presentResolution($result), 'Hasil scan');
    }

    public function lookupBatch(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'codes' => ['required', 'array', 'min:1', 'max:50'],
            'codes.*' => ['string', 'max:512'],
        ]);

        $results = [];
        foreach ($validated['codes'] as $code) {
            $result = $this->resolver->resolve((string) $code);
            $results[] = $result['type'] === 'unknown'
                ? ['code' => $code, 'type' => 'unknown']
                : $this->presentResolution($result);
        }

        return $this->successResponse($results, 'Hasil scan batch');
    }

    public function activity(Request $request): JsonResponse
    {
        $events = BookCopyEvent::query()
            ->with(['bookCopy:id,copy_code,book_id', 'bookCopy.book:id,title', 'actor:id,name'])
            ->when($request->filled('event_type'), fn ($q) => $q->where('event_type', $request->query('event_type')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim((string) $request->query('q')).'%';
                $q->whereHas('bookCopy', function ($copy) use ($term) {
                    $copy->where('copy_code', 'like', $term)
                        ->orWhereHas('book', fn ($book) => $book->where('title', 'like', $term));
                });
            })
            ->orderByDesc('id')
            ->paginate((int) $request->query('per_page', 30));

        return $this->paginatedResponse($events, 'Aktivitas eksemplar');
    }

    public function statistics(Request $request): JsonResponse
    {
        $bookId = $request->query('book_id');

        return $this->successResponse(
            $this->queries->stats($bookId !== null ? (int) $bookId : null),
            'Statistik eksemplar'
        );
    }

    /**
     * Blueprint v1.0 §6.4 — export daftar eksemplar (CSV, D-Q11).
     * Memakai filter yang sama dengan halaman daftar.
     */
    public function export(Request $request)
    {
        $filters = [
            'q' => $request->query('q'),
            'book_id' => $request->query('book_id'),
            'location_id' => $request->query('location_id'),
            'status' => $request->query('status'),
            'condition' => $request->query('condition'),
            'created_from' => $request->query('created_from'),
            'created_until' => $request->query('created_until'),
        ];

        $query = $this->queries->query(array_filter($filters, fn ($v) => $v !== null && $v !== ''))
            ->orderBy('copy_code')
            ->limit(10000);

        $filename = 'eksemplar-'.now()->format('Ymd-His').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            // BOM agar Excel membaca UTF-8 dengan benar.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'copy_code', 'judul', 'penulis', 'isbn', 'lokasi',
                'status', 'kondisi', 'qr_tercetak', 'terakhir_cetak',
                'diperoleh', 'catatan',
            ]);

            $query->chunk(500, function ($copies) use ($out) {
                foreach ($copies as $copy) {
                    fputcsv($out, [
                        $copy->copy_code,
                        $copy->book?->title,
                        $copy->book?->author,
                        $copy->book?->isbn,
                        $copy->location?->code,
                        $copy->circulation_status,
                        $copy->condition,
                        $copy->has_printed_qr ? 'ya' : 'tidak',
                        $copy->qr_last_printed_at,
                        $copy->created_at?->toDateString(),
                        $copy->notes,
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function byBook(Book $book): JsonResponse
    {
        return $this->successResponse([
            'book' => $book->only(['id', 'title', 'author', 'isbn', 'stock', 'cover']),
            'copies' => $this->queries->byBook((int) $book->id),
            'stats' => $this->queries->stats((int) $book->id),
        ], 'Eksemplar per judul');
    }

    public function availability(Book $book): JsonResponse
    {
        $stats = $this->queries->stats((int) $book->id);

        return $this->successResponse([
            'book_id' => (int) $book->id,
            'total' => $stats['total'],
            'available' => $stats['by_status'][CopyStatus::AVAILABLE->value],
            'loanable' => $stats['loanable'],
        ], 'Ketersediaan eksemplar');
    }

    /** @return array<string,mixed> */
    private function registrationOptions(StoreCopyRequest $request): array
    {
        $validated = $request->validated();

        return array_filter([
            'quantity' => $validated['quantity'] ?? 1,
            'location_id' => $validated['location_id'] ?? null,
            'condition' => $validated['condition'] ?? null,
            'acquired_at' => $validated['acquired_at'] ?? null,
            'acquisition_source' => $validated['acquisition_source'] ?? null,
            'acquisition_price' => $validated['acquisition_price'] ?? null,
            'replacement_price' => $validated['replacement_price'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'created_by' => $request->user()?->id,
            'actor_role' => $request->user()?->role,
        ], fn ($value) => $value !== null);
    }

    private function assertActionPermission(Request $request, string $action): void
    {
        $required = self::ACTION_PERMISSIONS[$action] ?? null;

        abort_if(
            $required !== null && ! $request->user()?->hasPermission($required),
            403,
            'Anda tidak memiliki izin untuk aksi ini.'
        );
    }

    /**
     * @param  array{type:string,copy:?BookCopy,book:?Book,code:?string}  $result
     * @return array<string,mixed>
     */
    private function presentResolution(array $result): array
    {
        $copy = $result['copy'];
        $book = $result['book'];

        return [
            'type' => $result['type'],
            'code' => $result['code'],
            'copy' => $copy === null ? null : [
                'id' => $copy->id,
                'copy_code' => $copy->copy_code,
                'circulation_status' => $copy->circulation_status,
                'condition' => $copy->condition,
                'loanable' => $copy->isLoanable(),
                'book_id' => (int) $copy->book_id,
                'location' => $copy->location?->only(['id', 'code', 'name']),
            ],
            'book' => $book === null ? null : $book->only(['id', 'title', 'author', 'isbn', 'cover']),
            'active' => $copy !== null && $copy->circulation_status !== CopyStatus::RETIRED->value,
        ];
    }
}
