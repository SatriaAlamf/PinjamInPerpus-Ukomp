<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Borrowing;
use App\Models\ExtensionRequest;
use App\Models\Member;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class ConfirmationController extends Controller
{
    use ApiResponse;

    /**
     * Get all pending confirmations summary
     */
    public function index()
    {
        $pendingRegistrations = Member::pending()
            ->where('account_type', 'member')
            ->with('membershipType')
            ->orderBy('created_at', 'desc')
            ->get()
            ->map(function ($member) {
                $data = $member->toArray();
                if ($member->identity_card) {
                    $data['identity_card_url'] = url('/api/identities/'.basename($member->identity_card));
                } else {
                    $data['identity_card_url'] = null;
                }

                return $data;
            });

        $pendingBorrowings = Borrowing::with([
            'member:id,member_id,name,email,phone,type',
            'book:id,title,author,cover,isbn',
        ])
            ->where('status', 'pending')
            ->orderBy('created_at', 'desc')
            ->get();

        $pendingReturns = Borrowing::with([
            'member:id,member_id,name,email,phone,type',
            'book:id,title,author,cover,isbn',
        ])
            ->where('status', 'waiting_return')
            ->orderBy('created_at', 'desc')
            ->get();

        $pendingExtensions = ExtensionRequest::with([
            'borrowing.member:id,member_id,name',
            'borrowing.book:id,title,author',
        ])
            ->pending()
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->successResponse([
            'registrations' => $pendingRegistrations,
            'borrowings' => $pendingBorrowings,
            'returns' => $pendingReturns,
            'extensions' => $pendingExtensions,
            'counts' => [
                'registrations' => count($pendingRegistrations),
                'borrowings' => count($pendingBorrowings),
                'returns' => count($pendingReturns),
                'extensions' => count($pendingExtensions),
                'total' => count($pendingRegistrations) + count($pendingBorrowings) + count($pendingReturns) + count($pendingExtensions),
            ],
        ]);
    }

    /**
     * Get counts only for badge/notifications
     */
    public function counts()
    {
        $counts = [
            'registrations' => Member::pending()->where('account_type', 'member')->count(),
            'borrowings' => Borrowing::where('status', 'pending')->count(),
            'returns' => Borrowing::where('status', 'waiting_return')->count(),
            'extensions' => ExtensionRequest::pending()->count(),
        ];

        $counts['total'] = $counts['registrations'] + $counts['borrowings'] + $counts['returns'] + $counts['extensions'];

        return $this->successResponse($counts);
    }

    /**
     * Get pending member registrations
     */
    public function pendingRegistrations(Request $request)
    {
        $query = Member::pending()
            ->where('account_type', 'member')
            ->with('membershipType');

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('member_id', 'like', "%{$search}%");
            });
        }

        $perPage = $request->get('per_page', 15);
        $members = $query->orderBy('created_at', 'desc')->paginate($perPage);

        $members->getCollection()->transform(function ($member) {
            $data = $member->toArray();
            if ($member->identity_card) {
                $data['identity_card_url'] = url('/api/identities/'.basename($member->identity_card));
            } else {
                $data['identity_card_url'] = null;
            }

            return $data;
        });

        return $this->paginatedResponse($members);
    }

    /**
     * Get pending borrowing requests
     */
    public function pendingBorrowings(Request $request)
    {
        $query = Borrowing::with([
            'member:id,member_id,name,email,phone,type',
            'book:id,title,author,cover,isbn',
        ])
            ->where('status', 'pending');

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

        $perPage = $request->get('per_page', 15);
        $borrowings = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return $this->paginatedResponse($borrowings);
    }

    /**
     * Get pending return requests (buku yang diminta kembalikan via mobile)
     */
    public function pendingReturns(Request $request)
    {
        $query = Borrowing::with([
            'member:id,member_id,name,email,phone,type',
            'book:id,title,author,cover,isbn',
        ])
            ->where('status', 'waiting_return');

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('member', function ($mq) use ($search) {
                    $mq->where('name', 'like', "%{$search}%")
                        ->orWhere('member_id', 'like', "%{$search}%");
                })
                    ->orWhereHas('book', function ($bq) use ($search) {
                        $bq->where('title', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = $request->get('per_page', 15);
        $borrowings = $query->orderBy('created_at', 'desc')->paginate($perPage);

        // Add computed attributes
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
     * Get pending extension requests
     */
    public function pendingExtensions(Request $request)
    {
        $query = ExtensionRequest::with([
            'borrowing.member:id,member_id,name',
            'borrowing.book:id,title,author',
        ])
            ->pending();

        // Search
        if ($request->has('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereHas('borrowing.member', function ($mq) use ($search) {
                    $mq->where('name', 'like', "%{$search}%");
                })
                    ->orWhereHas('borrowing.book', function ($bq) use ($search) {
                        $bq->where('title', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = $request->get('per_page', 15);
        $extensions = $query->orderBy('created_at', 'desc')->paginate($perPage);

        return $this->paginatedResponse($extensions);
    }
}
