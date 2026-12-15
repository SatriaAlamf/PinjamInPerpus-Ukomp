<?php

namespace App\Http\Controllers\Api;

use App\Enums\CopyCondition;
use App\Enums\NotificationEventType;
use App\Enums\ReturnOutcome;
use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Member;
use App\Models\Setting;
use App\Services\Circulation\CopyCheckoutService;
use App\Services\Circulation\CopyQrResolver;
use App\Services\Circulation\LoanService;
use App\Services\Fines\FineManagementService;
use App\Services\Notifications\NotificationEventPublisher;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class BorrowingController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly NotificationEventPublisher $publisher,
        private readonly FineManagementService $fineManagement,
        private readonly LoanService $loans,
        private readonly CopyCheckoutService $checkout,
        private readonly CopyQrResolver $resolver,
    ) {}

    /**
     * Get all borrowings with filters
     */
    public function index(Request $request)
    {
        $query = Borrowing::with(['member:id,member_id,name,email,phone', 'book:id,title,author,cover,isbn', 'bookCopy:id,copy_code']);

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('member', function ($mq) use ($search) {
                    $mq->where('name', 'like', "%{$search}%")
                        ->orWhere('member_id', 'like', "%{$search}%");
                })
                    ->orWhereHas('book', function ($bq) use ($search) {
                        $bq->where('title', 'like', "%{$search}%")
                            ->orWhere('isbn', 'like', "%{$search}%");
                    })
                    // Petugas sering mencari jejak transaksi dari kode eksemplar
                    // yang tertera pada label fisik.
                    ->orWhereHas('bookCopy', function ($cq) use ($search) {
                        $cq->where('copy_code', 'like', "%{$search}%");
                    });
            });
        }

        // Filter by status (supports comma-separated values e.g. active,overdue)
        if ($request->has('status')) {
            $statuses = explode(',', $request->status);
            if (count($statuses) > 1) {
                $query->whereIn('status', $statuses);
            } else {
                $query->where('status', $request->status);
            }
        }

        // Filter kanal transaksi (web_staff / mobile / system)
        if ($request->filled('source')) {
            $query->where('source', $request->query('source'));
        }

        // Filter by member
        if ($request->has('member_id')) {
            $query->where('member_id', $request->member_id);
        }

        // Filter by book
        if ($request->has('book_id')) {
            $query->where('book_id', $request->book_id);
        }

        // Filter by date range
        if ($request->has('from_date')) {
            $query->whereDate('borrow_date', '>=', $request->from_date);
        }
        if ($request->has('to_date')) {
            $query->whereDate('borrow_date', '<=', $request->to_date);
        }

        // Filter overdue only
        if ($request->has('overdue') && $request->overdue) {
            $query->where('status', 'overdue')
                ->orWhere(function ($q) {
                    $q->where('status', 'active')
                        ->where('due_date', '<', now());
                });
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $borrowings = $query->paginate($perPage);

        // Add computed attributes
        $borrowings->getCollection()->transform(function ($borrowing) {
            return array_merge($borrowing->toArray(), [
                'days_remaining' => $borrowing->days_remaining,
                'is_overdue' => $borrowing->is_overdue,
            ]);
        });

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Create new borrowing (loan request).
     *
     * Mendukung dua mode:
     * - default (auto_confirm tidak dikirim/false): membuat 'pending',
     *   perilaku lama dipertahankan untuk kompatibilitas klien.
     * - auto_confirm=true: langsung 'active' (staf menyerahkan buku di meja),
     *   sehingga peminjaman cukup satu langkah.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'book_id' => 'required|exists:books,id',
            'notes' => 'nullable|string',
            'auto_confirm' => 'sometimes|boolean',
            'book_condition' => 'sometimes|in:good,fair,poor,damaged,lost',
            'copy_code' => 'sometimes|nullable|string|max:24',
        ]);

        $member = Member::findOrFail($validated['member_id']);
        $book = Book::findOrFail($validated['book_id']);

        $autoConfirm = (bool) ($validated['auto_confirm'] ?? false);
        $preferredCopy = null;

        if (! empty($validated['copy_code'])) {
            $resolved = $this->resolver->resolve((string) $validated['copy_code']);
            $preferredCopy = $resolved['copy'];

            if ($preferredCopy === null || (int) $preferredCopy->book_id !== (int) $book->id) {
                return $this->validationErrorResponse(
                    ['copy_code' => ['Eksemplar tidak ditemukan untuk judul ini.']],
                    'Peminjaman tidak dapat diproses'
                );
            }
        }

        // Mode satu langkah hanya untuk aktor yang berhak menyetujui.
        if ($autoConfirm && ! $request->user()?->hasPermission('borrowings.approve')) {
            return $this->forbiddenResponse(
                'Anda tidak memiliki izin untuk langsung mengaktifkan peminjaman.'
            );
        }

        try {
            $borrowing = $this->loans->createLoan(
                member: $member,
                book: $book,
                actor: $request->user(),
                autoConfirm: $autoConfirm,
                conditionOnLoan: $validated['book_condition'] ?? null,
                notes: $validated['notes'] ?? null,
                preferredCopy: $preferredCopy,
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors(), 'Peminjaman tidak dapat diproses');
        }

        $borrowing->load(['member:id,member_id,name', 'book:id,title,author,cover']);

        $this->publisher->publish(
            memberId: $member->id,
            eventType: $autoConfirm
                ? NotificationEventType::BORROWING_APPROVED
                : NotificationEventType::BOOK_BORROWED,
            payload: [
                'borrowing_id' => $borrowing->id,
                'book_id' => $book->id,
                'book_title' => $book->title,
                'due_date' => Carbon::parse($borrowing->due_date)->toDateString(),
            ],
            idempotencyKey: "borrow-created:{$borrowing->id}"
        );

        return $this->createdResponse(
            $borrowing,
            $autoConfirm ? 'Peminjaman berhasil dan buku diserahkan' : 'Peminjaman berhasil dibuat'
        );
    }

    /**
     * Pratinjau kelayakan peminjaman tanpa menulis apa pun.
     */
    public function quote(Request $request)
    {
        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'book_id' => 'required|exists:books,id',
        ]);

        $member = Member::findOrFail($validated['member_id']);
        $book = Book::findOrFail($validated['book_id']);

        return $this->successResponse(
            $this->loans->quote($member, $book),
            'Pratinjau peminjaman'
        );
    }

    /**
     * Checkout batch berbasis eksemplar (F4).
     *
     * Body: member_id, items[{book_id, copy_code?}], notes?
     */
    public function checkoutBatch(Request $request)
    {
        $validated = $request->validate([
            'member_id' => 'required|exists:members,id',
            'items' => 'required|array|min:1|max:'.CopyCheckoutService::MAX_ITEMS,
            'items.*.book_id' => 'required|exists:books,id',
            'items.*.copy_code' => 'nullable|string|max:24',
            'notes' => 'nullable|string|max:500',
        ]);

        if (! $request->user()?->hasPermission('borrowings.approve')) {
            return $this->forbiddenResponse('Anda tidak memiliki izin untuk langsung mengaktifkan peminjaman.');
        }

        $member = Member::findOrFail($validated['member_id']);

        try {
            $result = $this->checkout->checkout(
                member: $member,
                items: $validated['items'],
                actor: $request->user(),
                idempotencyKey: $request->header('Idempotency-Key'),
                notes: $validated['notes'] ?? null,
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors(), 'Checkout tidak dapat diproses');
        }

        $borrowings = collect($result['borrowings'])
            ->map(fn ($borrowing) => $borrowing->fresh(['member:id,member_id,name', 'book:id,title,author', 'bookCopy:id,copy_code']))
            ->all();

        return $this->createdResponse([
            'batch' => $result['batch'],
            'checkout_key' => $result['checkout_key'],
            'replay' => $result['replay'],
            'borrowings' => $borrowings,
            'summary' => [
                'total_items' => count($borrowings),
                'due_date' => $borrowings[0]->due_date ?? null,
            ],
        ], $result['replay'] ? 'Checkout sebelumnya dikembalikan (idempotent)' : 'Checkout berhasil');
    }

    /**
     * Check-in satu peminjaman berbasis eksemplar.
     *
     * Body: outcome, condition, photos[], notes?
     */
    public function checkin(Request $request, Borrowing $borrowing)
    {
        $validated = $request->validate([
            'outcome' => ['required', 'string', 'in:'.implode(',', ReturnOutcome::values())],
            'condition' => ['required', 'string', 'in:'.implode(',', CopyCondition::acceptableValues())],
            'photos' => 'nullable|array|max:5',
            'photos.*' => 'string|max:255',
        ]);

        $outcome = ReturnOutcome::from($validated['outcome']);
        $bookCondition = $outcome === ReturnOutcome::LOST ? 'lost' : $validated['condition'];

        try {
            $result = $this->loans->returnLoan(
                borrowing: $borrowing,
                bookCondition: $bookCondition,
                actor: $request->user(),
                photos: $validated['photos'] ?? [],
                idempotencyKey: $request->header('Idempotency-Key'),
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors(), 'Check-in tidak dapat diproses');
        }

        $updated = $result['borrowing']->load(['member:id,member_id,name', 'book:id,title,author', 'bookCopy:id,copy_code,circulation_status,condition']);

        return $this->successResponse([
            'borrowing' => $updated,
            'copy' => $updated->bookCopy,
            'fine' => $result['fine'],
            'fine_case' => $result['fine_case'],
            'maintenance_case' => $result['maintenance_case'] ?? null,
            'outcome' => $outcome->value,
        ], 'Check-in berhasil');
    }

    /**
     * Show a specific borrowing
     */
    public function show(Borrowing $borrowing)
    {
        $borrowing->load([
            'member:id,member_id,name,email,phone,type',
            'book:id,title,author,cover,isbn,category_id',
            'book.category:id,name',
            'processedBy:id,name',
            'receivedBy:id,name',
            'extensionRequests',
        ]);

        return $this->successResponse(array_merge($borrowing->toArray(), [
            'days_remaining' => $borrowing->days_remaining,
            'is_overdue' => $borrowing->is_overdue,
            'calculated_fine' => $borrowing->calculateFine(),
        ]));
    }

    /**
     * Identifikasi eksemplar hasil pindaian pada meja sirkulasi.
     *
     * Dipakai mode Pengembalian/Perpanjangan: petugas memindai QR eksemplar
     * yang dibawa anggota TANPA mencari nama anggota lebih dulu. Balasan berisi
     * pinjaman aktif + data anggota lengkap + buku + eksemplar, sehingga layar
     * dapat menuliskan "eksemplar ini dipinjam oleh siapa".
     */
    public function lookupCopy(Request $request)
    {
        $validated = $request->validate([
            // QR eksemplar = JSON ({type, copy_code, ulid, book_id}).
            'code' => ['required', 'string', 'max:512'],
        ]);

        $resolved = $this->resolver->resolve((string) $validated['code']);

        if ($resolved['type'] === 'unknown') {
            return $this->notFoundResponse('Kode eksemplar tidak dikenali');
        }

        $copy = $resolved['copy'];
        $book = $resolved['book'];
        $activeStatuses = ['active', 'overdue', 'waiting_return'];

        $borrowing = null;

        if ($copy !== null) {
            $borrowing = Borrowing::query()
                ->where('book_copy_id', $copy->id)
                ->whereIn('status', $activeStatuses)
                ->first();

            // Data lama bisa belum menyimpan book_copy_id; jatuh ke judul.
            if (! $borrowing && $copy->circulation_status === 'on_loan') {
                $borrowing = Borrowing::query()
                    ->where('book_id', $copy->book_id)
                    ->whereIn('status', $activeStatuses)
                    ->first();
            }
        } elseif ($book !== null) {
            $borrowing = Borrowing::query()
                ->where('book_id', $book->id)
                ->whereIn('status', $activeStatuses)
                ->first();
        }

        if (! $borrowing) {
            return $this->errorResponse(
                'Tidak ada peminjaman aktif untuk eksemplar ini',
                422,
                ['code' => 'BORROWING_NOT_ACTIVE']
            );
        }

        $borrowing->load([
            'member:id,member_id,name,email,phone,status,type,fines,is_blocked_by_fine,membership_type_id',
            'member.membershipType:id,name,max_books',
            'book:id,title,author,cover,isbn',
            'bookCopy:id,book_id,copy_code,condition,circulation_status,location_id',
            'bookCopy.location:id,code,name',
        ]);

        return $this->successResponse([
            'borrowing' => array_merge($borrowing->toArray(), [
                'days_remaining' => $borrowing->days_remaining,
                'is_overdue' => $borrowing->is_overdue,
                'days_overdue' => $borrowing->days_overdue,
                'calculated_fine' => $borrowing->calculateFine(),
            ]),
            'member' => $borrowing->member,
            'book' => $borrowing->book,
            'copy' => $borrowing->bookCopy,
            'scanned' => [
                'type' => $resolved['type'],
                'copy_code' => $copy?->copy_code,
                'book_id' => $book?->id ?? $copy?->book_id,
            ],
        ], 'Eksemplar tertaut ke peminjaman aktif');
    }

    /**
     * Confirm borrowing (by staff)
     */
    public function confirm(Request $request, Borrowing $borrowing)
    {
        $request->validate([
            'book_condition' => 'sometimes|in:good,fair,poor',
        ]);

        try {
            $borrowing = $this->loans->confirmLoan(
                borrowing: $borrowing,
                actor: $request->user(),
                conditionOnLoan: $request->get('book_condition', 'good'),
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors(), 'Peminjaman tidak dapat dikonfirmasi');
        }

        $borrowing->load(['member', 'book']);

        $this->publisher->publish(
            memberId: $borrowing->member_id,
            eventType: NotificationEventType::BORROWING_APPROVED,
            payload: [
                'borrowing_id' => $borrowing->id,
                'book_id' => $borrowing->book_id,
                'book_title' => $borrowing->book->title,
                'due_date' => Carbon::parse($borrowing->due_date)->toDateString(),
            ],
            idempotencyKey: "borrow-approved:{$borrowing->id}"
        );

        return $this->successResponse($borrowing, 'Peminjaman berhasil dikonfirmasi');
    }

    /**
     * Reject borrowing (by staff)
     */
    public function reject(Request $request, Borrowing $borrowing)
    {
        $request->validate([
            'reason' => 'required|string',
        ]);

        try {
            $borrowing = $this->loans->cancelLoan(
                borrowing: $borrowing,
                reason: $request->reason,
                actor: $request->user(),
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors(), 'Peminjaman tidak dapat ditolak');
        }

        $borrowing->load('book');

        $this->publisher->publish(
            memberId: $borrowing->member_id,
            eventType: NotificationEventType::BORROWING_REJECTED,
            payload: [
                'borrowing_id' => $borrowing->id,
                'book_id' => $borrowing->book_id,
                'book_title' => $borrowing->book?->title,
                'reason' => $request->reason,
            ],
            idempotencyKey: "borrow-rejected:{$borrowing->id}"
        );

        return $this->successResponse($borrowing, 'Peminjaman ditolak');
    }

    /**
     * Return book (staff menerima buku langsung di meja)
     */
    public function returnBook(Request $request, Borrowing $borrowing)
    {
        return $this->processReturn($request, $borrowing, 'Pengembalian buku berhasil');
    }

    /**
     * Confirm return request (by staff) - ketika anggota mengajukan kembali via mobile
     */
    public function confirmReturn(Request $request, Borrowing $borrowing)
    {
        return $this->processReturn($request, $borrowing, 'Pengembalian buku berhasil dikonfirmasi');
    }

    /**
     * Perpanjang pinjaman langsung oleh staf (tanpa pengajuan anggota).
     *
     * Menutup celah BE-07: sebelumnya staf hanya bisa menyetujui
     * pengajuan, tidak bisa memperpanjang sendiri.
     */
    public function extend(Request $request, Borrowing $borrowing)
    {
        $validated = $request->validate([
            'days' => 'nullable|integer|min:1|max:90',
            'reason' => 'nullable|string|max:500',
        ]);

        // Default durasi perpanjangan mengikuti tipe keanggotaan.
        $days = $validated['days']
            ?? $borrowing->member?->getRenewalDuration()
            ?? (int) Setting::get('extension_days', 7);

        try {
            $updated = $this->loans->extendLoan(
                borrowing: $borrowing,
                days: (int) $days,
                actor: $request->user(),
                reason: $validated['reason'] ?? null,
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors(), 'Perpanjangan tidak dapat diproses');
        }

        $updated->load(['member:id,member_id,name', 'book:id,title,author']);

        $this->publisher->publish(
            memberId: $updated->member_id,
            eventType: NotificationEventType::BORROWING_APPROVED,
            payload: [
                'borrowing_id' => $updated->id,
                'book_id' => $updated->book_id,
                'book_title' => $updated->book?->title,
                'due_date' => Carbon::parse($updated->due_date)->toDateString(),
            ],
            idempotencyKey: "borrow-extended:{$updated->id}:".Carbon::parse($updated->due_date)->toDateString()
        );

        return $this->successResponse($updated, 'Peminjaman berhasil diperpanjang');
    }

    /**
     * Jalur pengembalian tunggal.
     *
     * Sebelumnya returnBook dan confirmReturn adalah dua implementasi
     * hampir identik yang meng-update status sebelum denda dibuat.
     * Sekarang keduanya memakai LoanService::returnLoan sehingga status
     * dan denda selalu commit bersama.
     */
    private function processReturn(Request $request, Borrowing $borrowing, string $successMessage)
    {
        $request->validate([
            'book_condition' => 'sometimes|in:good,fair,poor,damaged,lost',
        ]);

        $bookCondition = $request->get('book_condition', 'good');

        try {
            $result = $this->loans->returnLoan(
                borrowing: $borrowing,
                bookCondition: $bookCondition,
                actor: $request->user(),
            );
        } catch (ValidationException $e) {
            return $this->validationErrorResponse($e->errors(), 'Pengembalian tidak dapat diproses');
        }

        $updated = $result['borrowing'];
        $fineCase = $result['fine_case'];
        $fine = $result['fine'];

        $updated->load(['member', 'book']);

        $this->publisher->publish(
            memberId: $updated->member_id,
            eventType: NotificationEventType::BOOK_RETURNED,
            payload: [
                'borrowing_id' => $updated->id,
                'book_id' => $updated->book_id,
                'book_title' => $updated->book?->title,
                'fine' => $fine,
                'book_condition' => $bookCondition,
            ],
            idempotencyKey: "borrow-returned:{$updated->id}"
        );

        return $this->successResponse([
            'borrowing' => $updated,
            'fine' => $fine,
            'fine_breakdown' => $fineCase?->charges ?? [],
            'fine_case' => $fineCase,
            'member_total_fines' => $updated->member?->fresh()->fines,
        ], $successMessage);
    }

    /**
     * Get active borrowings
     */
    public function active(Request $request)
    {
        $query = Borrowing::with(['member:id,member_id,name', 'book:id,title,author,cover'])
            ->whereIn('status', ['active', 'overdue'])
            ->orderBy('due_date', 'asc');

        $perPage = $request->get('per_page', 15);
        $borrowings = $query->paginate($perPage);

        $borrowings->getCollection()->transform(function ($borrowing) {
            return array_merge($borrowing->toArray(), [
                'days_remaining' => $borrowing->days_remaining,
                'is_overdue' => $borrowing->is_overdue,
            ]);
        });

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Get pending borrowings (waiting for staff confirmation)
     */
    public function pending(Request $request)
    {
        $query = Borrowing::with(['member:id,member_id,name,email,phone,type', 'book:id,title,author,cover,isbn'])
            ->where('status', 'pending')
            ->orderBy('created_at', 'desc');

        $perPage = $request->get('per_page', 15);
        $borrowings = $query->paginate($perPage);

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Get borrowings waiting for return confirmation
     */
    public function waitingReturn(Request $request)
    {
        $query = Borrowing::with(['member:id,member_id,name,email,phone,type', 'book:id,title,author,cover,isbn'])
            ->where('status', 'waiting_return')
            ->orderBy('created_at', 'desc');

        $perPage = $request->get('per_page', 15);
        $borrowings = $query->paginate($perPage);

        $borrowings->getCollection()->transform(function ($borrowing) {
            return array_merge($borrowing->toArray(), [
                'days_remaining' => $borrowing->days_remaining,
                'is_overdue' => $borrowing->is_overdue,
                'calculated_fine' => $borrowing->calculateFine(),
            ]);
        });

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Reject return request (by staff)
     */
    public function rejectReturn(Request $request, Borrowing $borrowing)
    {
        if ($borrowing->status !== 'waiting_return') {
            return $this->errorResponse('Hanya permintaan pengembalian dengan status menunggu yang dapat ditolak', 422);
        }

        $request->validate([
            'reason' => 'required|string',
        ]);

        // Revert status back to active or overdue
        $newStatus = $borrowing->is_overdue ? 'overdue' : 'active';

        $borrowing->update([
            'status' => $newStatus,
            'notes' => 'Pengembalian ditolak: '.$request->reason,
        ]);

        $borrowing->load('book');

        $this->publisher->publish(
            memberId: $borrowing->member_id,
            eventType: NotificationEventType::BORROWING_REJECTED,
            payload: [
                'borrowing_id' => $borrowing->id,
                'book_id' => $borrowing->book_id,
                'book_title' => $borrowing->book->title,
                'reason' => 'Pengembalian ditolak: '.$request->reason,
            ],
            idempotencyKey: "return-rejected:{$borrowing->id}"
        );

        return $this->successResponse($borrowing, 'Permintaan pengembalian ditolak');
    }

    /**
     * Get overdue borrowings
     */
    public function overdue(Request $request)
    {
        $query = Borrowing::with(['member:id,member_id,name,phone', 'book:id,title,author'])
            ->where(function ($q) {
                $q->where('status', 'overdue')
                    ->orWhere(function ($sq) {
                        $sq->where('status', 'active')
                            ->where('due_date', '<', now());
                    });
            })
            ->orderBy('due_date', 'asc');

        $perPage = $request->get('per_page', 15);
        $borrowings = $query->paginate($perPage);

        $borrowings->getCollection()->transform(function ($borrowing) {
            return array_merge($borrowing->toArray(), [
                'days_overdue' => abs($borrowing->days_remaining),
                'calculated_fine' => $borrowing->calculateFine(),
            ]);
        });

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Scan QR for borrowing process
     */
    public function scanBorrow(Request $request)
    {
        $request->validate([
            'member_id' => 'required|exists:members,id',
            'qr_data' => 'required|string',
        ]);

        $resolved = $this->resolver->resolve((string) $request->qr_data);

        if ($resolved['type'] === 'copy' && $resolved['copy'] !== null) {
            $request->merge([
                'book_id' => $resolved['copy']->book_id,
                'copy_code' => $resolved['copy']->copy_code,
            ]);

            return $this->store($request);
        }

        $data = json_decode($request->qr_data, true);
        $bookId = is_array($data) ? ($data['id'] ?? null) : null;

        if (! $bookId) {
            $book = Book::where('isbn', $request->qr_data)->first();
            if ($book) {
                $bookId = $book->id;
            }
        }

        if (! $bookId) {
            return $this->notFoundResponse('Buku tidak ditemukan');
        }

        // Create borrowing using store method logic
        $request->merge(['book_id' => $bookId]);

        return $this->store($request);
    }

    /**
     * Scan QR for return process
     */
    public function scanReturn(Request $request)
    {
        $request->validate([
            'qr_data' => 'required|string',
        ]);

        $resolved = $this->resolver->resolve((string) $request->qr_data);

        if ($resolved['type'] === 'copy' && $resolved['copy'] !== null) {
            $borrowing = Borrowing::where('book_copy_id', $resolved['copy']->id)
                ->whereIn('status', ['active', 'overdue', 'waiting_return'])
                ->first();

            if (! $borrowing && $resolved['copy']->circulation_status === 'on_loan') {
                $borrowing = Borrowing::where('book_id', $resolved['copy']->book_id)
                    ->whereIn('status', ['active', 'overdue', 'waiting_return'])
                    ->first();
            }

            if (! $borrowing) {
                return $this->errorResponse('Tidak ada peminjaman aktif untuk eksemplar ini', 422);
            }

            return $this->returnBook($request, $borrowing);
        }

        $data = json_decode($request->qr_data, true);
        $bookId = is_array($data) ? ($data['id'] ?? null) : null;

        if (! $bookId) {
            $book = Book::where('isbn', $request->qr_data)->first();
            if ($book) {
                $bookId = $book->id;
            }
        }

        if (! $bookId) {
            return $this->notFoundResponse('Buku tidak ditemukan');
        }

        $borrowing = Borrowing::where('book_id', $bookId)
            ->whereIn('status', ['active', 'overdue'])
            ->first();

        if (! $borrowing) {
            return $this->errorResponse('Tidak ada peminjaman aktif untuk buku ini', 422);
        }

        return $this->returnBook($request, $borrowing);
    }

    /**
     * Update overdue status (can be run via scheduler)
     */
    public function updateOverdueStatus()
    {
        $overdueCount = Borrowing::where('status', 'active')
            ->where('due_date', '<', now())
            ->update(['status' => 'overdue']);

        // Publish events for newly overdue borrowings.
        $overdues = Borrowing::with('book')
            ->where('status', 'overdue')
            ->whereDate('due_date', Carbon::yesterday())
            ->get();

        foreach ($overdues as $borrowing) {
            $daysOverdue = Carbon::today()->diffInDays(Carbon::parse($borrowing->due_date));
            $finePerDay = (int) Setting::get('fine_per_day', 1000);
            $maxOverdueFine = (int) Setting::get('max_fine_per_book', 50000);
            $fine = min($daysOverdue * $finePerDay, $maxOverdueFine);

            $this->publisher->publish(
                memberId: $borrowing->member_id,
                eventType: NotificationEventType::BOOK_OVERDUE,
                payload: [
                    'borrowing_id' => $borrowing->id,
                    'book_id' => $borrowing->book_id,
                    'book_title' => $borrowing->book?->title,
                    'due_date' => Carbon::parse($borrowing->due_date)->toDateString(),
                    'days_overdue' => $daysOverdue,
                    'fine' => $fine,
                ],
                idempotencyKey: "overdue-update:{$borrowing->id}:".Carbon::today()->toDateString()
            );
        }

        return $this->successResponse([
            'updated_count' => $overdueCount,
        ], 'Status overdue berhasil diperbarui');
    }
}
