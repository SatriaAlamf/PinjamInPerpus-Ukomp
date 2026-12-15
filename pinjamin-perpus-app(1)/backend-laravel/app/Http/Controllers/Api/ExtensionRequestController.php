<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Borrowing;
use App\Models\ExtensionRequest;
use App\Models\Notification;
use App\Models\Setting;
use App\Traits\ApiResponse;
use Carbon\Carbon;
use Illuminate\Http\Request;

class ExtensionRequestController extends Controller
{
    use ApiResponse;

    /**
     * Get all extension requests
     */
    public function index(Request $request)
    {
        $query = ExtensionRequest::with([
            'borrowing.member:id,member_id,name',
            'borrowing.book:id,title,author',
            'processedBy:id,name',
        ]);

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $requests = $query->paginate($perPage);

        return $this->paginatedResponse($requests);
    }

    /**
     * Create extension request (by member)
     */
    public function store(Request $request)
    {
        $request->validate([
            'borrowing_id' => 'required|exists:borrowings,id',
            'reason' => 'required|string|max:500',
            'requested_days' => 'sometimes|integer|min:1|max:14',
        ]);

        $borrowing = Borrowing::findOrFail($request->borrowing_id);

        // Validations
        if (! in_array($borrowing->status, ['active'])) {
            return $this->errorResponse('Hanya peminjaman aktif yang dapat diperpanjang', 422);
        }

        // Check if member owns this borrowing (if request from mobile)
        if ($request->user() instanceof \App\Models\Member) {
            if ($borrowing->member_id !== $request->user()->id) {
                return $this->errorResponse('Anda tidak memiliki akses ke peminjaman ini', 403);
            }
        }

        // Check max extensions
        $maxExtensions = Setting::get('max_extensions', 2);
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

        // Check if book is overdue
        if ($borrowing->is_overdue) {
            return $this->errorResponse('Buku yang sudah terlambat tidak dapat diperpanjang', 422);
        }

        // Calculate new due date
        $extensionDays = $request->get('requested_days', 7);
        $newDueDate = Carbon::parse($borrowing->due_date)->addDays($extensionDays);

        // Create extension request
        $extensionRequest = ExtensionRequest::create([
            'borrowing_id' => $borrowing->id,
            'member_id' => $borrowing->member_id,
            'request_date' => now(),
            'current_due_date' => $borrowing->due_date,
            'requested_due_date' => $newDueDate,
            'new_due_date' => $newDueDate,
            'extension_days' => $extensionDays,
            'requested_days' => $extensionDays,
            'reason' => $request->reason,
            'status' => 'pending',
        ]);

        $extensionRequest->load(['borrowing.book', 'borrowing.member']);

        return $this->createdResponse($extensionRequest, 'Permintaan perpanjangan berhasil diajukan');
    }

    /**
     * Show extension request detail
     */
    public function show(ExtensionRequest $extensionRequest)
    {
        $extensionRequest->load([
            'borrowing.member:id,member_id,name,email,phone',
            'borrowing.book:id,title,author,cover',
            'processedBy:id,name',
        ]);

        return $this->successResponse($extensionRequest);
    }

    /**
     * Approve extension request
     */
    public function approve(Request $request, ExtensionRequest $extensionRequest)
    {
        if ($extensionRequest->status !== 'pending') {
            return $this->errorResponse('Hanya permintaan dengan status pending yang dapat disetujui', 422);
        }

        $request->validate([
            'new_due_date' => 'sometimes|date|after:today',
        ]);

        // Use custom date if provided, otherwise use requested date
        $newDueDate = $request->has('new_due_date')
            ? Carbon::parse($request->new_due_date)
            : $extensionRequest->new_due_date;

        // Update extension request
        $extensionRequest->update([
            'status' => 'approved',
            'new_due_date' => $newDueDate,
            'processed_by' => $request->user()->id,
            'processed_date' => now(),
        ]);

        // Update borrowing due date
        $extensionRequest->borrowing->update([
            'due_date' => $newDueDate,
        ]);

        $extensionRequest->load(['borrowing.book', 'borrowing.member']);

        // Send notification
        Notification::createForMember(
            $extensionRequest->borrowing->member_id,
            'Perpanjangan Disetujui',
            "Perpanjangan buku \"{$extensionRequest->borrowing->book->title}\" disetujui. Tanggal pengembalian baru: ".$newDueDate->format('d M Y'),
            'loan'
        );

        return $this->successResponse($extensionRequest, 'Perpanjangan berhasil disetujui');
    }

    /**
     * Reject extension request
     */
    public function reject(Request $request, ExtensionRequest $extensionRequest)
    {
        if ($extensionRequest->status !== 'pending') {
            return $this->errorResponse('Hanya permintaan dengan status pending yang dapat ditolak', 422);
        }

        $request->validate([
            'reason' => 'required|string',
        ]);

        // Update extension request
        $extensionRequest->update([
            'status' => 'rejected',
            'rejection_reason' => $request->reason,
            'processed_by' => $request->user()->id,
            'processed_date' => now(),
        ]);

        $extensionRequest->load(['borrowing.book']);

        // Send notification
        Notification::createForMember(
            $extensionRequest->borrowing->member_id,
            'Perpanjangan Ditolak',
            "Perpanjangan buku \"{$extensionRequest->borrowing->book->title}\" ditolak. Alasan: {$request->reason}",
            'warning'
        );

        return $this->successResponse($extensionRequest, 'Perpanjangan ditolak');
    }

    /**
     * Get pending extension requests
     */
    public function pending(Request $request)
    {
        $query = ExtensionRequest::with([
            'borrowing.member:id,member_id,name',
            'borrowing.book:id,title,author',
        ])
            ->pending()
            ->orderBy('created_at', 'desc');

        $perPage = $request->get('per_page', 15);
        $requests = $query->paginate($perPage);

        return $this->paginatedResponse($requests);
    }

    /**
     * Get extension requests for a specific borrowing
     */
    public function byBorrowing(Borrowing $borrowing)
    {
        $requests = $borrowing->extensionRequests()
            ->with('processedBy:id,name')
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->successResponse($requests);
    }
}
