<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\Borrowing;
use App\Models\ExtensionRequest;
use App\Models\Setting;
use App\Services\Circulation\CopyQrResolver;
use App\Services\Fines\FineManagementService;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;

class BorrowingController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly FineManagementService $fineManagement) {}

    /**
     * Get member's borrowings
     */
    public function index(Request $request)
    {
        $member = $request->user();

        $query = $member->borrowings()->with('book:id,title,author,cover,isbn');

        // Filter by status
        if ($request->has('status')) {
            if ($request->status === 'active') {
                $query->whereIn('status', ['active', 'pending', 'overdue']);
            } else {
                $query->where('status', $request->status);
            }
        }

        // Sorting
        $query->orderBy('created_at', 'desc');

        // Pagination
        $perPage = $request->get('per_page', 10);
        $borrowings = $query->paginate($perPage);

        // Add computed attributes
        $borrowings->getCollection()->transform(function ($borrowing) {
            return array_merge($borrowing->toArray(), [
                'days_remaining' => $borrowing->days_remaining,
                'is_overdue' => $borrowing->is_overdue,
                'can_extend' => $this->canExtend($borrowing),
                'copy_code' => $borrowing->bookCopy?->copy_code,
            ]);
        });

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Get active borrowings
     */
    public function active(Request $request)
    {
        $member = $request->user();

        $borrowings = $member->borrowings()
            ->with('book:id,title,author,cover,isbn')
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->orderBy('due_date', 'asc')
            ->get()
            ->map(function ($borrowing) {
                return array_merge($borrowing->toArray(), [
                    'days_remaining' => $borrowing->days_remaining,
                    'is_overdue' => $borrowing->is_overdue,
                    'can_extend' => $this->canExtend($borrowing),
                ]);
            });

        return $this->successResponse($borrowings);
    }

    /**
     * Get borrowing history
     */
    public function history(Request $request)
    {
        $member = $request->user();

        $query = $member->borrowings()
            ->with('book:id,title,author,cover,isbn')
            ->where('status', 'returned');

        // Sorting
        $query->orderBy('return_date', 'desc');

        // Pagination
        $perPage = $request->get('per_page', 10);
        $borrowings = $query->paginate($perPage);

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Show borrowing detail
     */
    public function show(Borrowing $borrowing)
    {
        $member = request()->user();

        // Check ownership
        if ($borrowing->member_id !== $member->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke peminjaman ini', 403);
        }

        $borrowing->load(['book.category:id,name', 'extensionRequests']);

        return $this->successResponse(array_merge($borrowing->toArray(), [
            'copy_code' => $borrowing->bookCopy?->copy_code,
            'days_remaining' => $borrowing->days_remaining,
            'is_overdue' => $borrowing->is_overdue,
            'calculated_fine' => $borrowing->calculateFine(),
            'can_extend' => $this->canExtend($borrowing),
        ]));
    }

    /**
     * Request book borrowing via QR scan
     */
    public function requestBorrow(Request $request)
    {
        $request->validate([
            'book_id' => 'required|exists:books,id',
            'copy_code' => 'nullable|string|max:512',
            'notes' => 'nullable|string|max:500',
        ]);

        $member = $request->user();
        $book = Book::findOrFail($request->book_id);

        // Validations
        if ($member->status !== 'active') {
            return $this->errorResponse('Akun Anda tidak aktif', 422);
        }

        if ($this->fineManagement->hasOutstandingFines($member)) {
            $this->fineManagement->syncMemberOutstandingFines($member);

            return $this->errorResponse('Anda memiliki denda yang belum dibayar: Rp '.number_format($member->fresh()->fines, 0, ',', '.'), 422);
        }

        // Check member borrow limit
        $activeBorrowings = $member->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->count();

        if ($activeBorrowings >= $member->getMaxBooksAllowed()) {
            return $this->errorResponse('Anda telah mencapai batas maksimal peminjaman ('.$member->getMaxBooksAllowed().' buku)', 422);
        }

        // Check book availability
        if ($book->available_stock <= 0) {
            return $this->errorResponse('Maaf, stok buku tidak tersedia', 422);
        }

        // Check if member already borrowing this book
        $existingBorrowing = Borrowing::where('member_id', $member->id)
            ->where('book_id', $book->id)
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->first();

        if ($existingBorrowing) {
            return $this->errorResponse('Anda sudah meminjam buku ini dan belum dikembalikan', 422);
        }

        // Eksemplar tertentu hanyalah preferensi; staff tetap memilih unit saat serah terima.
        $requestedCopy = null;

        if ($request->filled('copy_code')) {
            $resolved = app(CopyQrResolver::class)->resolve((string) $request->copy_code);
            $requestedCopy = $resolved['copy'];

            if ($requestedCopy === null || (int) $requestedCopy->book_id !== (int) $book->id) {
                return $this->errorResponse(
                    'Eksemplar tidak sesuai dengan judul yang dipilih',
                    422,
                    ['code' => 'COPY_NOT_LOANABLE']
                );
            }

            if ($requestedCopy->circulation_status !== 'available') {
                return $this->errorResponse(
                    'Eksemplar sedang tidak tersedia untuk dipinjam',
                    422,
                    ['code' => 'COPY_NOT_LOANABLE', 'status' => $requestedCopy->circulation_status]
                );
            }
        }

        // Calculate due date
        $borrowDuration = $member->getBorrowDuration();
        $dueDate = Carbon::now()->addDays($borrowDuration);

        // Create borrowing request
        $borrowing = Borrowing::create([
            'member_id' => $member->id,
            'book_id' => $book->id,
            'borrow_date' => now(),
            'due_date' => $dueDate,
            'status' => 'pending',
            'requested_copy_code' => $requestedCopy !== null ? $requestedCopy->copy_code : null,
            'notes' => $request->input('notes'),
        ]);

        $borrowing->load('book:id,title,author,cover');

        return $this->createdResponse([
            'borrowing' => $borrowing,
            'message' => 'Permintaan peminjaman berhasil. Silakan tunjukkan ke petugas untuk konfirmasi.',
        ], 'Permintaan peminjaman berhasil diajukan');
    }

    /**
     * Request extension for a borrowing
     */
    public function requestExtension(Request $request, Borrowing $borrowing)
    {
        $member = $request->user();

        // Check ownership
        if ($borrowing->member_id !== $member->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke peminjaman ini', 403);
        }

        $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        // Validations
        if ($borrowing->status !== 'active') {
            return $this->errorResponse('Hanya peminjaman aktif yang dapat diperpanjang', 422);
        }

        if ($borrowing->is_overdue) {
            return $this->errorResponse('Buku yang sudah terlambat tidak dapat diperpanjang', 422);
        }

        // Check max extensions
        $maxExtensions = (int) Setting::get('max_extensions', 2);
        $existingExtensions = ExtensionRequest::where('borrowing_id', $borrowing->id)
            ->where('status', 'approved')
            ->count();

        if ($existingExtensions >= $maxExtensions) {
            return $this->errorResponse("Batas perpanjangan maksimal ({$maxExtensions}x) telah tercapai", 422);
        }

        // Check if there's pending extension request
        $pendingRequest = ExtensionRequest::where('borrowing_id', $borrowing->id)
            ->where('status', 'pending')
            ->first();

        if ($pendingRequest) {
            return $this->errorResponse('Sudah ada permintaan perpanjangan yang sedang diproses', 422);
        }

        // Calculate new due date
        $extensionDays = (int) Setting::get('extension_days', 7);
        $newDueDate = Carbon::parse($borrowing->due_date)->addDays($extensionDays);

        // Create extension request
        $extensionRequest = ExtensionRequest::create([
            'borrowing_id' => $borrowing->id,
            'member_id' => $member->id,
            'request_date' => now(),
            'current_due_date' => $borrowing->due_date,
            'requested_due_date' => $newDueDate,
            'new_due_date' => $newDueDate,
            'extension_days' => $extensionDays,
            'requested_days' => $extensionDays,
            'reason' => $request->reason,
            'status' => 'pending',
        ]);

        $extensionRequest->load('borrowing.book:id,title');

        return $this->createdResponse($extensionRequest, 'Permintaan perpanjangan berhasil diajukan');
    }

    /**
     * Request return for a borrowing (member wants to return the book)
     */
    public function requestReturn(Request $request, Borrowing $borrowing)
    {
        $member = $request->user();

        // Check ownership
        if ($borrowing->member_id !== $member->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke peminjaman ini', 403);
        }

        // Validations
        if (! in_array($borrowing->status, ['active', 'overdue'])) {
            return $this->errorResponse('Status peminjaman tidak valid untuk pengembalian', 422);
        }

        // Update status to waiting_return
        $borrowing->update([
            'status' => 'waiting_return',
        ]);

        $borrowing->load('book:id,title,author,cover');

        // Send notification to staff - this would notify in dashboard
        return $this->successResponse([
            'borrowing' => array_merge($borrowing->toArray(), [
                'days_remaining' => $borrowing->days_remaining,
                'is_overdue' => $borrowing->is_overdue,
                'calculated_fine' => $borrowing->calculateFine(),
            ]),
            'message' => 'Permintaan pengembalian berhasil diajukan. Silakan serahkan buku ke petugas untuk konfirmasi.',
        ], 'Permintaan pengembalian berhasil diajukan');
    }

    /**
     * Batalkan permintaan peminjaman yang belum dikonfirmasi staff.
     */
    public function cancel(Request $request, Borrowing $borrowing)
    {
        $member = $request->user();

        if ($borrowing->member_id !== $member->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke peminjaman ini', 403);
        }

        if ($borrowing->status !== 'pending') {
            return $this->errorResponse(
                'Hanya permintaan yang belum dikonfirmasi dapat dibatalkan',
                422,
                ['code' => 'INVALID_CANCEL_STATUS']
            );
        }

        $borrowing->update([
            'status' => 'cancelled',
            'requested_copy_code' => null,
        ]);

        return $this->successResponse([
            'borrowing' => $borrowing->fresh(),
        ], 'Permintaan peminjaman dibatalkan');
    }

    /**
     * Get extension requests for a borrowing
     */
    public function extensionRequests(Borrowing $borrowing)
    {
        $member = request()->user();

        // Check ownership
        if ($borrowing->member_id !== $member->id) {
            return $this->errorResponse('Anda tidak memiliki akses ke peminjaman ini', 403);
        }

        $requests = $borrowing->extensionRequests()
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->successResponse($requests);
    }

    /**
     * Check if borrowing can be extended
     */
    protected function canExtend(Borrowing $borrowing): bool
    {
        if ($borrowing->status !== 'active') {
            return false;
        }

        if ($borrowing->is_overdue) {
            return false;
        }

        $maxExtensions = (int) Setting::get('max_extensions', 2);
        $approvedExtensions = $borrowing->extensionRequests()
            ->where('status', 'approved')
            ->count();

        if ($approvedExtensions >= $maxExtensions) {
            return false;
        }

        $pendingExtension = $borrowing->extensionRequests()
            ->where('status', 'pending')
            ->exists();

        return ! $pendingExtension;
    }

    /**
     * Get borrowing summary/statistics
     */
    public function statistics(Request $request)
    {
        $member = $request->user();

        $totalBorrowed = $member->borrowings()->count();
        $currentBorrowing = $member->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->count();
        $returned = $member->borrowings()
            ->where('status', 'returned')
            ->count();
        $overdue = $member->borrowings()
            ->where('status', 'overdue')
            ->count();
        $totalFinesPaid = $member->borrowings()
            ->where('status', 'returned')
            ->sum('fine');

        // Reading progress this year
        $thisYear = Carbon::now()->year;
        $booksThisYear = $member->borrowings()
            ->where('status', 'returned')
            ->whereYear('return_date', $thisYear)
            ->count();

        return $this->successResponse([
            'total_borrowed' => $totalBorrowed,
            'current_borrowing' => $currentBorrowing,
            'returned' => $returned,
            'overdue' => $overdue,
            'outstanding_fines' => $member->fines,
            'total_fines_paid' => $totalFinesPaid,
            'books_this_year' => $booksThisYear,
            'max_books_allowed' => $member->getMaxBooksAllowed(),
            'remaining_quota' => $member->getMaxBooksAllowed() - $currentBorrowing,
        ]);
    }
}
