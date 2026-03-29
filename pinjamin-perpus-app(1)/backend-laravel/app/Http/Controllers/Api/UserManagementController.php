<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;

class UserManagementController extends Controller
{
    use ApiResponse;

    /**
     * Get all mobile app users (guest + member accounts)
     */
    public function index(Request $request)
    {
        $query = Member::query();

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('member_id', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->has('account_type') && $request->account_type) {
            $query->where('account_type', $request->account_type);
        }

        if ($request->has('status') && $request->status) {
            $query->where('status', $request->status);
        }

        $allowedSortBy = [
            'name',
            'email',
            'status',
            'account_type',
            'member_id',
            'membership_requested_at',
            'created_at',
        ];

        $sortBy = $request->get('sort_by', 'created_at');
        if (!in_array($sortBy, $allowedSortBy, true)) {
            $sortBy = 'created_at';
        }

        $sortOrder = strtolower($request->get('sort_order', 'desc'));
        if (!in_array($sortOrder, ['asc', 'desc'], true)) {
            $sortOrder = 'desc';
        }

        $query->orderBy($sortBy, $sortOrder);

        $perPage = $request->get('per_page', 15);
        $users = $query->paginate($perPage);

        $users->getCollection()->transform(function (Member $member) {
            return [
                'id' => $member->id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone,
                'status' => $member->status,
                'account_type' => $member->account_type,
                'member_id' => $member->member_id,
                'membership_status' => $this->membershipStatus($member),
                'membership_requested_at' => $member->membership_requested_at,
                'membership_rejection_reason' => $member->membership_rejection_reason,
                'photo' => $member->photo,
                'created_at' => $member->created_at,
            ];
        });

        return $this->paginatedResponse($users);
    }

    /**
     * Show user detail
     */
    public function show(Member $user)
    {
        return $this->successResponse([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'address' => $user->address,
            'type' => $user->type,
            'status' => $user->status,
            'account_type' => $user->account_type,
            'member_id' => $user->member_id,
            'membership_status' => $this->membershipStatus($user),
            'membership_contact_email' => $user->membership_contact_email,
            'membership_requested_at' => $user->membership_requested_at,
            'membership_rejection_reason' => $user->membership_rejection_reason,
            'photo' => $user->photo,
            'created_at' => $user->created_at,
        ]);
    }

    /**
     * Block or unblock app user account
     */
    public function updateStatus(Request $request, Member $user)
    {
        $request->validate([
            'status' => 'required|in:active,blocked',
        ]);

        $user->update([
            'status' => $request->status,
        ]);

        return $this->successResponse($user->fresh(), 'Status user berhasil diperbarui');
    }

    private function membershipStatus(Member $member): string
    {
        if ($member->canUseMemberFeatures()) {
            return 'member_active';
        }

        if ($member->isMembershipPending()) {
            return 'membership_pending';
        }

        return 'guest';
    }
}
