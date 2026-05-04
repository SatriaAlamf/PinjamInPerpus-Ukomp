<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FineCase;
use App\Models\FineTransaction;
use App\Models\Member;
use App\Models\Notification;
use App\Services\Fines\FineManagementService;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MemberController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly FineManagementService $fineManagement)
    {
    }

    /**
     * Get all members with filters
     */
    public function index(Request $request)
    {
        $query = Member::query()->where('account_type', 'member');

        // Default: only show active and blocked members (not pending)
        if (!$request->has('status')) {
            $query->whereIn('status', ['active', 'blocked']);
        }

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('member_id', 'like', "%{$search}%")
                  ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        // Filter by status
        if ($request->has('status')) {
            $query->where('status', $request->status);
        }

        // Filter by type
        if ($request->has('type')) {
            $query->where('type', $request->type);
        }

        // Filter members with fines
        if ($request->has('has_fines') && $request->has_fines) {
            $query->where('fines', '>', 0);
        }

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $members = $query->paginate($perPage);

        // Add computed attributes
        $members->getCollection()->transform(function ($member) {
            return array_merge($member->toArray(), [
                'active_borrowings_count' => $member->active_borrowings_count,
            ]);
        });

        return $this->paginatedResponse($members);
    }

    /**
     * Store a new member (by staff)
     */
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:members,email',
            'password' => 'required|string|min:6',
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'type' => 'required|in:Siswa,Mahasiswa,Dosen,Umum',
            'status' => 'sometimes|in:active,pending,blocked',
            'photo' => 'nullable|string',
            'identity_card' => 'nullable|string',
        ]);

        $member = Member::create([
            'member_id' => Member::generateMemberId(),
            'account_type' => 'member',
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone' => $request->phone,
            'address' => $request->address,
            'type' => $request->type,
            'status' => $request->get('status', 'active'),
            'photo' => $request->photo,
            'identity_card' => $request->identity_card,
        ]);

        // Send welcome notification if active
        if ($member->status === 'active') {
            Notification::createForMember(
                $member->id,
                'Selamat Datang!',
                'Akun Anda telah berhasil diaktifkan. Selamat menggunakan layanan perpustakaan.',
                'general'
            );
        }

        return $this->createdResponse($member, 'Anggota berhasil ditambahkan');
    }

    /**
     * Show a specific member
     */
    public function show(Member $member)
    {
        $member->loadCount([
            'borrowings as total_borrowings',
            'borrowings as active_borrowings' => function ($query) {
                $query->whereIn('status', ['active', 'pending', 'overdue']);
            },
            'borrowings as overdue_borrowings' => function ($query) {
                $query->where('status', 'overdue');
            },
        ]);

        return $this->successResponse(array_merge($member->toArray(), [
            'max_books_allowed' => $member->getMaxBooksAllowed(),
            'borrow_duration' => $member->getBorrowDuration(),
        ]));
    }

    /**
     * Update a member
     */
    public function update(Request $request, Member $member)
    {
        $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => 'sometimes|email|unique:members,email,' . $member->id,
            'phone' => 'sometimes|string|max:20',
            'address' => 'sometimes|string',
            'type' => 'sometimes|in:Siswa,Mahasiswa,Dosen,Umum',
            'photo' => 'sometimes|nullable|string',
            'identity_card' => 'sometimes|nullable|string',
        ]);

        $member->update($request->only([
            'name', 'email', 'phone', 'address', 'type', 'photo', 'identity_card'
        ]));

        return $this->successResponse($member, 'Data anggota berhasil diperbarui');
    }

    /**
     * Delete a member
     */
    public function destroy(Member $member)
    {
        // Check if member has active borrowings
        $activeBorrowings = $member->borrowings()
            ->whereIn('status', ['active', 'pending', 'overdue'])
            ->count();

        if ($activeBorrowings > 0) {
            return $this->errorResponse('Tidak dapat menghapus anggota yang masih memiliki peminjaman aktif', 422);
        }

        // Check if member has unpaid fines
        if ($member->fines > 0) {
            return $this->errorResponse('Tidak dapat menghapus anggota yang masih memiliki denda belum dibayar', 422);
        }

        $member->delete();

        return $this->successResponse(null, 'Anggota berhasil dihapus');
    }

    /**
     * Toggle member status (activate/block)
     */
    public function toggleStatus(Request $request, Member $member)
    {
        $request->validate([
            'status' => 'required|in:active,blocked',
            'reason' => 'nullable|string',
        ]);

        $oldStatus = $member->status;
        $member->update(['status' => $request->status]);

        // Send notification
        if ($request->status === 'active' && $oldStatus !== 'active') {
            Notification::createForMember(
                $member->id,
                'Akun Diaktifkan',
                'Akun Anda telah diaktifkan. Sekarang Anda dapat menggunakan layanan perpustakaan.',
                'general'
            );
        } elseif ($request->status === 'blocked') {
            $message = 'Akun Anda telah diblokir.';
            if ($request->reason) {
                $message .= ' Alasan: ' . $request->reason;
            }
            Notification::createForMember(
                $member->id,
                'Akun Diblokir',
                $message,
                'warning'
            );
        }

        return $this->successResponse($member, 'Status anggota berhasil diperbarui');
    }

    /**
     * Approve pending registration
     */
    public function approve(Member $member)
    {
        if ($member->account_type !== 'member') {
            return $this->errorResponse('Akun ini belum mengajukan menjadi member', 422);
        }

        if ($member->status !== 'pending') {
            return $this->errorResponse('Hanya anggota dengan status pending yang dapat disetujui', 422);
        }

        $member->update([
            'status' => 'active',
            'member_id' => Member::generateMemberId(),
            'membership_rejection_reason' => null,
        ]);

        // Send notification
        Notification::createForMember(
            $member->id,
            'Pendaftaran Disetujui',
            'Selamat! Pendaftaran Anda telah disetujui. Sekarang Anda dapat menggunakan layanan perpustakaan.',
            'general'
        );

        return $this->successResponse($member, 'Pendaftaran anggota berhasil disetujui');
    }

    /**
     * Reject pending registration
     */
    public function reject(Request $request, Member $member)
    {
        if ($member->account_type !== 'member') {
            return $this->errorResponse('Akun ini belum mengajukan menjadi member', 422);
        }

        if ($member->status !== 'pending') {
            return $this->errorResponse('Hanya anggota dengan status pending yang dapat ditolak', 422);
        }

        $request->validate([
            'reason' => 'required|string',
        ]);

        // Send notification before deleting or blocking
        Notification::createForMember(
            $member->id,
            'Pendaftaran Ditolak',
            'Maaf, pendaftaran Anda ditolak. Alasan: ' . $request->reason,
            'warning'
        );

        $member->update([
            'status' => 'active',
            'account_type' => 'guest',
            'member_id' => null,
            'membership_rejection_reason' => $request->reason,
        ]);

        return $this->successResponse(null, 'Pendaftaran anggota ditolak');
    }

    /**
     * Pay member fines
     */
    public function payFines(Request $request, Member $member)
    {
        $request->validate([
            'amount' => 'required|numeric|min:1',
            'payment_method' => 'sometimes|string|max:60',
            'notes' => 'sometimes|string|max:255',
        ]);

        $this->fineManagement->syncMemberOutstandingFines($member);

        if ($request->amount > $member->fines) {
            return $this->errorResponse('Jumlah pembayaran melebihi total denda', 422);
        }

        $remaining = (int) $request->amount;
        $payments = [];

        /** @var \Illuminate\Database\Eloquent\Collection<int, \App\Models\FineCase> $openFineCases */
        $openFineCases = FineCase::where('member_id', $member->id)
            ->where('outstanding_amount', '>', 0)
            ->whereNotIn('status', ['paid', 'cancelled'])
            ->orderBy('issued_at')
            ->orderBy('id')
            ->get();

        foreach ($openFineCases as $fineCase) {
            if ($remaining <= 0) {
                break;
            }

            $payAmount = min($remaining, $fineCase->outstanding_amount);
            $payments[] = $this->fineManagement->applyManualPayment(
                $fineCase,
                $payAmount,
                $request->get('payment_method', 'cash'),
                $request->user()->id,
                $request->get('notes')
            );

            $remaining -= $payAmount;
        }

        $member = $member->fresh();

        // Send notification
        Notification::createForMember(
            $member->id,
            'Pembayaran Denda',
            'Pembayaran denda sebesar Rp ' . number_format($request->amount, 0, ',', '.') . ' berhasil. Sisa denda: Rp ' . number_format($member->fines, 0, ',', '.'),
            'fine'
        );

        return $this->successResponse([
            'payments' => collect($payments)->map(fn ($tx) => $tx->load('processedByUser:id,name')),
            'member' => $member,
            'paid_amount' => $request->amount,
            'remaining_fines' => $member->fines,
        ], 'Pembayaran denda berhasil');
    }

    /**
     * Get member fine details: outstanding fines, borrowing fines, payment history
     */
    public function fineDetails(Request $request, Member $member)
    {
        $this->fineManagement->syncMemberOutstandingFines($member);

        $fineCases = FineCase::where('member_id', $member->id)
            ->with(['borrowing.book:id,title,author,cover', 'charges'])
            ->orderByDesc('issued_at')
            ->get()
            ->map(function ($fineCase) {
                return [
                    'id' => $fineCase->id,
                    'code' => $fineCase->code,
                    'book_title' => $fineCase->borrowing?->book?->title ?? 'Denda manual',
                    'book_author' => $fineCase->borrowing?->book?->author ?? '',
                    'borrow_date' => $fineCase->borrowing?->borrow_date?->format('Y-m-d'),
                    'return_date' => $fineCase->borrowing?->return_date?->format('Y-m-d'),
                    'fine' => $fineCase->subtotal_amount,
                    'outstanding' => $fineCase->outstanding_amount,
                    'book_condition' => $fineCase->borrowing?->book_condition,
                    'status' => $fineCase->status,
                    'charges' => $fineCase->charges,
                ];
            });

        // Payment history
        $payments = FineTransaction::where('member_id', $member->id)
            ->with('processedByUser:id,name')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($payment) {
                return [
                    'id' => $payment->id,
                    'payment_code' => $payment->payment_code,
                    'amount' => $payment->paid_amount,
                    'payment_method' => $payment->method === 'manual' ? ($payment->manual_method ?? 'manual') : 'midtrans',
                    'status' => $payment->status,
                    'notes' => $payment->notes,
                    'processed_by' => $payment->processedByUser->name ?? 'System',
                    'created_at' => $payment->created_at->format('Y-m-d H:i:s'),
                ];
            });

        $totalFinesCharged = (int) FineCase::where('member_id', $member->id)->sum('subtotal_amount');
        $totalFinesPaid = (int) FineTransaction::where('member_id', $member->id)->where('status', 'paid')->sum('paid_amount');

        return $this->successResponse([
            'member_id' => $member->id,
            'member_name' => $member->name,
            'outstanding_fines' => $member->fines,
            'total_fines_charged' => $totalFinesCharged,
            'total_fines_paid' => $totalFinesPaid,
            'borrowings_with_fines' => $fineCases,
            'payment_history' => $payments,
        ], 'Detail denda member');
    }

    /**
     * Get pending registrations
     */
    public function pending(Request $request)
    {
        $query = Member::pending()->where('account_type', 'member');

        // Sorting
        $sortBy = $request->get('sort_by', 'created_at');
        $sortOrder = $request->get('sort_order', 'desc');
        $query->orderBy($sortBy, $sortOrder);

        // Pagination
        $perPage = $request->get('per_page', 15);
        $members = $query->paginate($perPage);

        return $this->paginatedResponse($members);
    }

    /**
     * Get member borrowing history
     */
    public function borrowings(Request $request, Member $member)
    {
        $query = $member->borrowings()->with('book:id,title,author,cover');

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
        $borrowings = $query->paginate($perPage);

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Reset member password (by staff)
     */
    public function resetPassword(Request $request, Member $member)
    {
        $request->validate([
            'new_password' => 'required|string|min:6',
        ]);

        $member->update([
            'password' => Hash::make($request->new_password),
        ]);

        // Send notification
        Notification::createForMember(
            $member->id,
            'Password Direset',
            'Password Anda telah direset oleh admin. Silakan login dengan password baru.',
            'general'
        );

        return $this->successResponse(null, 'Password anggota berhasil direset');
    }
}
