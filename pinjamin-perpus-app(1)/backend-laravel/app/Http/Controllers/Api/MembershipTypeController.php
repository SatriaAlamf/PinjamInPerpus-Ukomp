<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MembershipType;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MembershipTypeController extends Controller
{
    use ApiResponse;

    /**
     * Get list of membership types
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $isStaff = $user && method_exists($user, 'isAdmin') && $user->isAdmin();

        $query = MembershipType::query();

        // If staff requests all or filter by status
        if ($isStaff && $request->has('include_inactive') && $request->boolean('include_inactive')) {
            // Keep all
        } else {
            $query->active();
        }

        if ($request->has('search') && $request->filled('search')) {
            $search = (string) $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        if ($isStaff) {
            $query->withCount(['members', 'applications']);
        }

        $query->orderBy('name', 'asc');

        if ($request->has('per_page')) {
            $perPage = (int) $request->get('per_page', 15);

            return $this->paginatedResponse($query->paginate($perPage));
        }

        $types = $query->get();

        return $this->successResponse($types, 'Daftar tipe keanggotaan berhasil diambil');
    }

    /**
     * Get detail of a membership type
     */
    public function show(MembershipType $membershipType): JsonResponse
    {
        $membershipType->loadCount(['members', 'applications']);

        return $this->successResponse($membershipType, 'Detail tipe keanggotaan berhasil diambil');
    }

    /**
     * Create a new membership type (staff only)
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'code' => 'required|string|max:50|unique:membership_types,code',
            'description' => 'nullable|string',
            'max_books' => 'required|integer|min:1|max:20',
            'loan_duration_days' => 'required|integer|min:1|max:90',
            'max_renewals' => 'required|integer|min:0|max:10',
            'renewal_duration_days' => 'required|integer|min:1|max:30',
            'fine_per_day' => 'required|integer|min:0',
            'is_active' => 'sometimes|boolean',
        ]);

        $membershipType = MembershipType::create($validated);

        return $this->createdResponse($membershipType, 'Tipe keanggotaan berhasil ditambahkan');
    }

    /**
     * Update an existing membership type (staff only)
     */
    public function update(Request $request, MembershipType $membershipType): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:100',
            'code' => 'sometimes|string|max:50|unique:membership_types,code,'.$membershipType->id,
            'description' => 'nullable|string',
            'max_books' => 'sometimes|integer|min:1|max:20',
            'loan_duration_days' => 'sometimes|integer|min:1|max:90',
            'max_renewals' => 'sometimes|integer|min:0|max:10',
            'renewal_duration_days' => 'sometimes|integer|min:1|max:30',
            'fine_per_day' => 'sometimes|integer|min:0',
            'is_active' => 'sometimes|boolean',
        ]);

        $membershipType->update($validated);

        return $this->successResponse($membershipType, 'Tipe keanggotaan berhasil diperbarui');
    }

    /**
     * Delete a membership type (staff only)
     */
    public function destroy(MembershipType $membershipType): JsonResponse
    {
        if ($membershipType->members()->count() > 0) {
            return $this->errorResponse(
                'Tidak dapat menghapus tipe keanggotaan karena masih digunakan oleh anggota perpustakaan.',
                422
            );
        }

        if ($membershipType->applications()->whereIn('status', ['pending', 'under_review'])->count() > 0) {
            return $this->errorResponse(
                'Tidak dapat menghapus tipe keanggotaan karena masih ada pengajuan yang belum selesai diproses.',
                422
            );
        }

        $membershipType->delete();

        return $this->successResponse(null, 'Tipe keanggotaan berhasil dihapus');
    }
}
