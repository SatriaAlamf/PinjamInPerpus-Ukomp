<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\Member;
use App\Models\Notification;
use App\Models\Setting;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BorrowingController extends Controller
{
    use ApiResponse;

    /**
     * Get all borrowings with filters
     */
    public function index(Request $request)
    {
        $query = Borrowing::with(['member:id,member_id,name,email,phone', 'book:id,title,author,cover,isbn']);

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
     * Create new borrowing (loan request)
     */
    public function store(Request $request)
    {
        $request->validate([
            'member_id' => 'required|exists:members,id',
            'book_id' => 'required|exists:books,id',
            'notes' => 'nullable|string',
        ]);

        $member = Member::findOrFail($request->member_id);
        $book = Book::findOrFail($request->book_id);

        // Validations
        if ($member->status !== 'active') {
            return $this->errorResponse('Anggota tidak aktif', 422);
        }

        if ($member->fines > 0) {
            return $this->errorResponse('Anggota memiliki denda yang belum dibayar: Rp ' . number_format($member->fines, 0, ',', '.'), 422);
        }

        // Check member borrow limit
        $activeBorrowings = $member->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->count();

        if ($activeBorrowings >= $member->getMaxBooksAllowed()) {
            return $this->errorResponse('Anggota telah mencapai batas maksimal peminjaman (' . $member->getMaxBooksAllowed() . ' buku)', 422);
        }

        // Check book availability
        if ($book->available_stock <= 0) {
            return $this->errorResponse('Stok buku tidak tersedia', 422);
        }

        // Check if member already borrowing this book
        $existingBorrowing = Borrowing::where('member_id', $member->id)
            ->where('book_id', $book->id)
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->first();

        if ($existingBorrowing) {
            return $this->errorResponse('Anggota sudah meminjam buku ini dan belum dikembalikan', 422);
        }

        // Calculate due date
        $borrowDuration = $member->getBorrowDuration();
        $dueDate = Carbon::now()->addDays($borrowDuration);

        // Create borrowing
        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => $dueDate,
            'status' => 'pending',
            'notes' => $request->notes,
            'processed_by' => $request->user()->id,
        ]);

        $borrowing->load(['member:id,member_id,name', 'book:id,title,author,cover']);

        // Send notification to member
        Notification::createForMember(
            $member->id,
            'Peminjaman Baru',
            "Peminjaman buku \"{$book->title}\" sedang diproses. Silakan tunggu konfirmasi dari petugas.",
            'loan'
        );

        return $this->createdResponse($borrowing, 'Peminjaman berhasil dibuat');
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
            'returnedTo:id,name',
            'extensionRequests',
        ]);

        return $this->successResponse(array_merge($borrowing->toArray(), [
            'days_remaining' => $borrowing->days_remaining,
            'is_overdue' => $borrowing->is_overdue,
            'calculated_fine' => $borrowing->calculateFine(),
        ]));
    }

    /**
     * Confirm borrowing (by staff)
     */
    public function confirm(Request $request, Borrowing $borrowing)
    {
        if ($borrowing->status !== 'pending') {
            return $this->errorResponse('Hanya peminjaman dengan status pending yang dapat dikonfirmasi', 422);
        }

        $request->validate([
            'book_condition' => 'sometimes|in:good,fair,poor',
        ]);

        $borrowing->update([
            'status' => 'active',
            'book_condition_borrow' => $request->get('book_condition', 'good'),
            'processed_by' => $request->user()->id,
        ]);

        $borrowing->load(['member', 'book']);

        // Send notification
        Notification::createForMember(
            $borrowing->member_id,
            'Peminjaman Dikonfirmasi',
            "Peminjaman buku \"{$borrowing->book->title}\" telah dikonfirmasi. Batas pengembalian: " . $borrowing->due_date->format('d M Y'),
            'loan'
        );

        return $this->successResponse($borrowing, 'Peminjaman berhasil dikonfirmasi');
    }

    /**
     * Reject borrowing (by staff)
     */
    public function reject(Request $request, Borrowing $borrowing)
    {
        if ($borrowing->status !== 'pending') {
            return $this->errorResponse('Hanya peminjaman dengan status pending yang dapat ditolak', 422);
        }

        $request->validate([
            'reason' => 'required|string',
        ]);

        $borrowing->update([
            'status' => 'cancelled',
            'notes' => $request->reason,
            'processed_by' => $request->user()->id,
        ]);

        $borrowing->load('book');

        // Send notification
        Notification::createForMember(
            $borrowing->member_id,
            'Peminjaman Ditolak',
            "Peminjaman buku \"{$borrowing->book->title}\" ditolak. Alasan: {$request->reason}",
            'loan'
        );

        return $this->successResponse($borrowing, 'Peminjaman ditolak');
    }

    /**
     * Return book
     */
    public function returnBook(Request $request, Borrowing $borrowing)
    {
        if (!in_array($borrowing->status, ['active', 'overdue'])) {
            return $this->errorResponse('Buku ini tidak dalam status dipinjam', 422);
        }

        $request->validate([
            'book_condition' => 'sometimes|in:good,fair,poor,damaged,lost',
        ]);

        $bookCondition = $request->get('book_condition', 'good');

        // Calculate fine with breakdown
        $fineBreakdown = $borrowing->calculateFineWithCondition($bookCondition);
        $fine = $fineBreakdown['total_fine'];

        // Update borrowing
        $borrowing->update([
            'status' => 'returned',
            'return_date' => now(),
            'book_condition' => $bookCondition,
            'fine' => $fine,
            'processed_by' => $request->user()->id,
        ]);

        // Add fine to member if any
        if ($fine > 0) {
            $borrowing->member->increment('fines', $fine);
        }

        // Update book stock (if lost, reduce available stock)
        if ($bookCondition === 'lost') {
            $borrowing->book->decrement('stock');
        }

        $borrowing->load(['member', 'book']);

        // Send notification
        $message = "Pengembalian buku \"{$borrowing->book->title}\" berhasil.";
        if ($fine > 0) {
            $message .= " Denda: Rp " . number_format($fine, 0, ',', '.');
            if ($fineBreakdown['overdue_fine'] > 0) {
                $message .= " (keterlambatan: Rp " . number_format($fineBreakdown['overdue_fine'], 0, ',', '.') . ")";
            }
            if ($fineBreakdown['condition_fine'] > 0) {
                $label = $bookCondition === 'lost' ? 'hilang' : 'rusak';
                $message .= " (buku $label: Rp " . number_format($fineBreakdown['condition_fine'], 0, ',', '.') . ")";
            }
        }
        
        Notification::createForMember(
            $borrowing->member_id,
            'Pengembalian Buku',
            $message,
            $fine > 0 ? 'fine' : 'loan'
        );

        return $this->successResponse([
            'borrowing' => $borrowing,
            'fine' => $fine,
            'fine_breakdown' => $fineBreakdown,
            'member_total_fines' => $borrowing->member->fresh()->fines,
        ], 'Pengembalian buku berhasil');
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
     * Confirm return request (by staff) - when member request return via mobile
     */
    public function confirmReturn(Request $request, Borrowing $borrowing)
    {
        if (!in_array($borrowing->status, ['waiting_return', 'active', 'overdue'])) {
            return $this->errorResponse('Status peminjaman tidak valid untuk pengembalian', 422);
        }

        $request->validate([
            'book_condition' => 'sometimes|in:good,fair,poor,damaged,lost',
        ]);

        $bookCondition = $request->get('book_condition', 'good');

        // Calculate fine with breakdown
        $fineBreakdown = $borrowing->calculateFineWithCondition($bookCondition);
        $fine = $fineBreakdown['total_fine'];

        // Update borrowing
        $borrowing->update([
            'status' => 'returned',
            'return_date' => now(),
            'book_condition' => $bookCondition,
            'fine' => $fine,
            'processed_by' => $request->user()->id,
        ]);

        // Add fine to member if any
        if ($fine > 0) {
            $borrowing->member->increment('fines', $fine);
        }

        // Update book stock (if lost, reduce available stock)
        if ($bookCondition === 'lost') {
            $borrowing->book->decrement('stock');
        }

        $borrowing->load(['member', 'book']);

        // Send notification
        $message = "Pengembalian buku \"{$borrowing->book->title}\" berhasil dikonfirmasi.";
        if ($fine > 0) {
            $message .= " Denda: Rp " . number_format($fine, 0, ',', '.');
            if ($fineBreakdown['overdue_fine'] > 0) {
                $message .= " (keterlambatan: Rp " . number_format($fineBreakdown['overdue_fine'], 0, ',', '.') . ")";
            }
            if ($fineBreakdown['condition_fine'] > 0) {
                $label = $bookCondition === 'lost' ? 'hilang' : 'rusak';
                $message .= " (buku $label: Rp " . number_format($fineBreakdown['condition_fine'], 0, ',', '.') . ")";
            }
        }
        
        Notification::createForMember(
            $borrowing->member_id,
            'Pengembalian Dikonfirmasi',
            $message,
            $fine > 0 ? 'fine' : 'loan'
        );

        return $this->successResponse([
            'borrowing' => $borrowing,
            'fine' => $fine,
            'fine_breakdown' => $fineBreakdown,
            'member_total_fines' => $borrowing->member->fresh()->fines,
        ], 'Pengembalian buku berhasil dikonfirmasi');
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
            'notes' => 'Pengembalian ditolak: ' . $request->reason,
        ]);

        $borrowing->load('book');

        // Send notification
        Notification::createForMember(
            $borrowing->member_id,
            'Pengembalian Ditolak',
            "Permintaan pengembalian buku \"{$borrowing->book->title}\" ditolak. Alasan: {$request->reason}. Silakan bawa buku ke perpustakaan.",
            'warning'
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

        // Parse QR data
        $data = json_decode($request->qr_data, true);
        $bookId = $data['id'] ?? null;

        if (!$bookId) {
            // Try finding by ISBN
            $book = Book::where('isbn', $request->qr_data)->first();
            if ($book) {
                $bookId = $book->id;
            }
        }

        if (!$bookId) {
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

        // Parse QR data
        $data = json_decode($request->qr_data, true);
        $bookId = $data['id'] ?? null;

        if (!$bookId) {
            // Try finding by ISBN
            $book = Book::where('isbn', $request->qr_data)->first();
            if ($book) {
                $bookId = $book->id;
            }
        }

        if (!$bookId) {
            return $this->notFoundResponse('Buku tidak ditemukan');
        }

        // Find active borrowing for this book
        $borrowing = Borrowing::where('book_id', $bookId)
            ->whereIn('status', ['active', 'overdue'])
            ->first();

        if (!$borrowing) {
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

        // Send notifications for newly overdue
        $overdues = Borrowing::with('book')
            ->where('status', 'overdue')
            ->whereDate('due_date', Carbon::yesterday())
            ->get();

        foreach ($overdues as $borrowing) {
            Notification::createForMember(
                $borrowing->member_id,
                'Buku Terlambat',
                "Buku \"{$borrowing->book->title}\" telah melewati batas pengembalian. Segera kembalikan untuk menghindari denda lebih besar.",
                'warning'
            );
        }

        return $this->successResponse([
            'updated_count' => $overdueCount,
        ], 'Status overdue berhasil diperbarui');
    }
}
