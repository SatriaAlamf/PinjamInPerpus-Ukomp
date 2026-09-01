<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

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
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'type' => 'nullable|in:Siswa,Mahasiswa,Dosen,Umum',
            'photo' => 'nullable|string',
            'identity_card' => 'nullable|string',
        ]);

        $requestedAsMember = filled($request->type)
            && filled($request->phone)
            && filled($request->address);

        $accountType = $requestedAsMember ? 'member' : 'guest';
        $status = $requestedAsMember ? 'pending' : 'active';

        $member = Member::create([
            'member_id' => null,
            'account_type' => $accountType,
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone' => $request->phone,
            'address' => $request->address,
            'type' => $request->type,
            'status' => $status,
            'photo' => $request->photo,
            'identity_card' => $request->identity_card,
            'membership_requested_at' => $requestedAsMember ? now() : null,
        ]);

        $message = $requestedAsMember
            ? 'Registrasi berhasil! Permintaan member Anda sedang menunggu persetujuan admin.'
            : 'Registrasi berhasil! Anda bisa langsung masuk sebagai pengguna umum dan mengajukan member dari profil.';

        return $this->createdResponse([
            'member_id' => $member->member_id,
            'name' => $member->name,
            'email' => $member->email,
            'status' => $member->status,
            'account_type' => $member->account_type,
            'can_use_member_features' => $member->canUseMemberFeatures(),
        ], $message);
    }

    /**
     * Google login/register for mobile users
     */
    public function googleAuth(Request $request)
    {
        $request->validate([
            'id_token' => 'required|string',
        ]);

        $googleResponse = Http::timeout(10)
            ->get('https://oauth2.googleapis.com/tokeninfo', [
                'id_token' => $request->id_token,
            ]);

        if (!$googleResponse->ok()) {
            return $this->errorResponse('Token Google tidak valid', 401);
        }

        $googleData = $googleResponse->json();

        $clientId = env('GOOGLE_CLIENT_ID');
        if ($clientId && ($googleData['aud'] ?? null) !== $clientId) {
            return $this->errorResponse('Token Google tidak sesuai dengan aplikasi', 401);
        }

        if (($googleData['email_verified'] ?? 'false') !== 'true') {
            return $this->errorResponse('Email Google belum terverifikasi', 422);
        }

        $email = $googleData['email'] ?? null;
        $googleId = $googleData['sub'] ?? null;

        if (!$email || !$googleId) {
            return $this->errorResponse('Data akun Google tidak lengkap', 422);
        }

        $member = Member::where('google_id', $googleId)
            ->orWhere('email', $email)
            ->first();

        if (!$member) {
            $member = Member::create([
                'member_id' => null,
                'account_type' => 'guest',
                'name' => $googleData['name'] ?? 'Pengguna Google',
                'email' => $email,
                'google_id' => $googleId,
                'password' => Hash::make(Str::random(40)),
                'photo' => $googleData['picture'] ?? null,
                'status' => 'active',
            ]);
        } else {
            $member->update([
                'google_id' => $member->google_id ?: $googleId,
                'photo' => $member->photo ?: ($googleData['picture'] ?? null),
                'name' => $member->name ?: ($googleData['name'] ?? 'Pengguna Google'),
            ]);
        }

        if ($member->status === 'blocked') {
            return $this->errorResponse('Akun Anda telah diblokir. Hubungi admin untuk informasi lebih lanjut.', 403);
        }

        $member->tokens()->delete();
        $token = $member->createToken('member-token')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'member' => $this->memberPayload($member->fresh()),
        ], 'Login Google berhasil');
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

        if ($member->status === 'blocked') {
            return $this->errorResponse('Akun Anda telah diblokir. Hubungi admin untuk informasi lebih lanjut.', 403);
        }

        // Revoke old tokens
        $member->tokens()->delete();

        // Create new token
        $token = $member->createToken('member-token')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'member' => $this->memberPayload($member),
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
            ...$this->memberPayload($member),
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
     * Submit membership request from guest account
     */
    public function requestMembership(Request $request)
    {
        $member = $request->user();

        if ($member->canUseMemberFeatures()) {
            return $this->errorResponse('Akun Anda sudah menjadi member aktif', 422);
        }

        if ($member->isMembershipPending()) {
            return $this->errorResponse('Permintaan member Anda sedang diproses admin', 422);
        }

        $request->validate([
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'type' => 'required|in:Siswa,Mahasiswa,Dosen,Umung',
            'identity_card' => 'nullable|string',
        ]);

        // Validasi format
        if (!preg_match('/^08\d{9,11}$/', $request->phone) &&
            !preg_match('/^\+62\d{9,11}$/', $request->phone)) {
            return $this->errorResponse('Format nomor HP tidak valid. Harus diawali 08 atau +62 dan terdiri dari 10-13 digit angka.', 422);
        }

        if (strlen(trim($request->address)) < 10) {
            return $this->errorResponse('Alamat minimal 10 karakter agar domisili jelas.', 422);
        }

        $contactEmail = $member->email;

        $member->update([
            'account_type' => 'member',
            'status' => 'pending',
            'member_id' => null,
            'phone' => $request->phone,
            'address' => $request->address,
            'type' => $request->type,
            'identity_card' => $request->identity_card,
            'membership_contact_email' => $contactEmail,
            'membership_requested_at' => now(),
            'membership_rejection_reason' => null,
        ]);

        return $this->successResponse([
            'status' => $member->status,
            'account_type' => $member->account_type,
            'membership_contact_email' => $member->membership_contact_email,
        ], 'Permintaan menjadi member berhasil dikirim. Mohon tunggu persetujuan admin.');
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
            'account_type' => $member->account_type,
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

    /**
     * Shared member response payload
     */
    private function memberPayload(Member $member): array
    {
        return [
            'id' => $member->id,
            'member_id' => $member->member_id,
            'account_type' => $member->account_type,
            'can_use_member_features' => $member->canUseMemberFeatures(),
            'name' => $member->name,
            'email' => $member->email,
            'phone' => $member->phone,
            'address' => $member->address,
            'type' => $member->type,
            'status' => $member->status,
            'photo' => $member->photo,
            'fines' => $member->fines,
            'active_borrowings_count' => $member->active_borrowings_count,
            'membership_contact_email' => $member->membership_contact_email,
            'membership_rejection_reason' => $member->membership_rejection_reason,
        ];
    }
}
