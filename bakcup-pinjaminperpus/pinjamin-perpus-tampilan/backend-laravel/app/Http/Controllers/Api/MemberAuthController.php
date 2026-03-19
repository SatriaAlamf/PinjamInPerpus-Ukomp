<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Models\Notification;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class MemberAuthController extends Controller
{
    use ApiResponse;

    /**
     * Member registration
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:members,email',
            'password' => 'required|string|min:6',
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'type' => 'required|in:Siswa,Mahasiswa,Dosen,Umum',
            'photo' => 'nullable|string',
            'identity_card' => 'nullable|string',
        ]);

        $member = Member::create([
            'member_id' => null,
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone' => $request->phone,
            'address' => $request->address,
            'type' => $request->type,
            'status' => 'pending',
            'photo' => $request->photo,
            'identity_card' => $request->identity_card,
        ]);

        return $this->createdResponse([
            'member_id' => $member->member_id,
            'name' => $member->name,
            'email' => $member->email,
            'status' => $member->status,
        ], 'Registrasi berhasil! Akun Anda sedang menunggu persetujuan admin.');
    }

    /**
     * Member login
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $member = Member::where('email', $request->email)->first();

        if (!$member || !Hash::check($request->password, $member->password)) {
            return $this->errorResponse('Email atau password salah', 401);
        }

        if ($member->status === 'pending') {
            return $this->errorResponse('Akun Anda masih menunggu persetujuan admin', 403);
        }

        if ($member->status === 'blocked') {
            return $this->errorResponse('Akun Anda telah diblokir. Hubungi admin untuk informasi lebih lanjut.', 403);
        }

        // Revoke old tokens
        $member->tokens()->delete();

        // Create new token
        $token = $member->createToken('member-token')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'member' => [
                'id' => $member->id,
                'member_id' => $member->member_id,
                'name' => $member->name,
                'email' => $member->email,
                'phone' => $member->phone,
                'address' => $member->address,
                'type' => $member->type,
                'status' => $member->status,
                'photo' => $member->photo,
                'fines' => $member->fines,
                'active_borrowings_count' => $member->active_borrowings_count,
            ],
        ], 'Login berhasil');
    }

    /**
     * Member logout
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return $this->successResponse(null, 'Logout berhasil');
    }

    /**
     * Get member profile
     */
    public function profile(Request $request)
    {
        $member = $request->user();

        // Get statistics
        $totalBorrowed = $member->borrowings()->count();
        $currentBorrowing = $member->borrowings()->whereIn('status', ['active', 'pending', 'overdue'])->count();
        $totalFinesPaid = $member->borrowings()->where('status', 'returned')->sum('fine');

        return $this->successResponse([
            'id' => $member->id,
            'member_id' => $member->member_id,
            'name' => $member->name,
            'email' => $member->email,
            'phone' => $member->phone,
            'address' => $member->address,
            'type' => $member->type,
            'status' => $member->status,
            'photo' => $member->photo,
            'fines' => $member->fines,
            'statistics' => [
                'total_borrowed' => $totalBorrowed,
                'current_borrowing' => $currentBorrowing,
                'total_fines_paid' => $totalFinesPaid,
                'max_books_allowed' => $member->getMaxBooksAllowed(),
                'borrow_duration' => $member->getBorrowDuration(),
            ],
        ]);
    }

    /**
     * Update member profile
     */
    public function updateProfile(Request $request)
    {
        $member = $request->user();

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|string|max:20',
            'address' => 'sometimes|string',
            'photo' => 'sometimes|nullable|string',
        ]);

        $member->update($request->only(['name', 'phone', 'address', 'photo']));

        return $this->successResponse([
            'id' => $member->id,
            'member_id' => $member->member_id,
            'name' => $member->name,
            'email' => $member->email,
            'phone' => $member->phone,
            'address' => $member->address,
            'photo' => $member->photo,
        ], 'Profil berhasil diperbarui');
    }

    /**
     * Change password
     */
    public function changePassword(Request $request)
    {
        $member = $request->user();

        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        if (!Hash::check($request->current_password, $member->password)) {
            return $this->errorResponse('Password saat ini tidak sesuai', 422);
        }

        $member->update([
            'password' => Hash::make($request->new_password),
        ]);

        return $this->successResponse(null, 'Password berhasil diubah');
    }
}
