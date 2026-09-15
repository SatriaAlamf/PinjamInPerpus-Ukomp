<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Guest;
use App\Models\Member;
use App\Models\User;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class MemberAuthController extends Controller
{
    use ApiResponse;

    /**
     * Member / Guest registration (Central User identity)
     */
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email|unique:members,email',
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
        $role = $requestedAsMember ? 'guest' : 'guest'; // Role is guest until membership approved

        // 1. Create Central User
        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
            'phone' => $request->phone,
            'photo' => $request->photo,
            'role' => $role,
            'status' => 'active',
        ]);

        // 2. Create Domain Profile
        $member = Member::create([
            'user_id' => $user->id,
            'member_id' => null,
            'account_type' => $accountType,
            'name' => $request->name,
            'email' => $request->email,
            'password' => $user->password,
            'phone' => $request->phone,
            'address' => $request->address,
            'type' => $request->type,
            'status' => $status,
            'photo' => $request->photo,
            'identity_card' => $request->identity_card,
            'membership_requested_at' => $requestedAsMember ? now() : null,
        ]);

        if ($accountType === 'guest') {
            Guest::create([
                'user_id' => $user->id,
                'registered_at' => now(),
            ]);
        }

        $message = $requestedAsMember
            ? 'Registrasi berhasil! Permintaan member Anda sedang menunggu persetujuan admin.'
            : 'Registrasi berhasil! Anda bisa langsung masuk sebagai pengguna umum dan mengajukan member dari profil.';

        return $this->createdResponse([
            'member_id' => $member->member_id,
            'name' => $user->name,
            'email' => $user->email,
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

        // Find or create Central User
        $user = User::where('google_id', $googleId)
            ->orWhere('email', $email)
            ->first();

        if (!$user) {
            $user = User::create([
                'name' => $googleData['name'] ?? 'Pengguna Google',
                'email' => $email,
                'google_id' => $googleId,
                'password' => Hash::make(Str::random(40)),
                'photo' => $googleData['picture'] ?? null,
                'role' => 'guest',
                'status' => 'active',
            ]);
        } else {
            $user->update([
                'google_id' => $user->google_id ?: $googleId,
                'photo' => $user->photo ?: ($googleData['picture'] ?? null),
                'name' => $user->name ?: ($googleData['name'] ?? 'Pengguna Google'),
            ]);
        }

        // Ensure Member profile exists
        $member = Member::where('user_id', $user->id)->first();
        if (!$member) {
            $member = Member::create([
                'user_id' => $user->id,
                'member_id' => null,
                'account_type' => 'guest',
                'name' => $user->name,
                'email' => $user->email,
                'status' => 'active',
                'photo' => $user->photo,
            ]);
            Guest::create([
                'user_id' => $user->id,
                'registered_at' => now(),
            ]);
        }

        if ($user->status === 'blocked' || $member->status === 'blocked') {
            return $this->errorResponse('Akun Anda telah diblokir. Hubungi admin untuk informasi lebih lanjut.', 403);
        }

        $user->tokens()->delete();
        $token = $user->createToken('member-token')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'member' => $this->memberPayload($user, $member->fresh()),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status,
            ]
        ], 'Login Google berhasil');
    }

    /**
     * Member / Mobile login
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        // Attempt via Central User entity
        $user = User::where('email', $request->email)->first();

        // Fallback check on Member model if migration is pending
        if (!$user) {
            $legacyMember = Member::where('email', $request->email)->first();
            if ($legacyMember) {
                $user = User::create([
                    'name' => $legacyMember->name,
                    'email' => $legacyMember->email,
                    'password' => $legacyMember->password,
                    'phone' => $legacyMember->phone,
                    'photo' => $legacyMember->photo,
                    'role' => ($legacyMember->account_type === 'member' && $legacyMember->status === 'active') ? 'member' : 'guest',
                    'status' => $legacyMember->status === 'blocked' ? 'blocked' : 'active',
                ]);
                $legacyMember->update(['user_id' => $user->id]);
            }
        }

        if (!$user || !Hash::check($request->password, $user->password)) {
            return $this->errorResponse('Email atau password salah', 401);
        }

        if ($user->status === 'blocked') {
            return $this->errorResponse('Akun Anda telah diblokir. Hubungi admin untuk informasi lebih lanjut.', 403);
        }

        $member = Member::where('user_id', $user->id)->first();
        if (!$member) {
            $member = Member::create([
                'user_id' => $user->id,
                'member_id' => null,
                'account_type' => 'guest',
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'status' => 'active',
                'photo' => $user->photo,
            ]);
        }

        if ($member->status === 'blocked') {
            return $this->errorResponse('Akun Anda telah diblokir. Hubungi admin untuk informasi lebih lanjut.', 403);
        }

        // Revoke old tokens
        $user->tokens()->delete();

        // Create new token
        $token = $user->createToken('member-token')->plainTextToken;

        return $this->successResponse([
            'token' => $token,
            'member' => $this->memberPayload($user, $member),
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'status' => $user->status,
            ]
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
        $authUser = $request->user();

        // If authenticated user is User model
        if ($authUser instanceof User) {
            $user = $authUser;
            $member = Member::where('user_id', $user->id)->first();
        } else {
            // Fallback if authenticated via Member guard
            $member = $authUser;
            $user = $member->user ?: User::find($member->user_id);
        }

        if (!$member) {
            $member = Member::create([
                'user_id' => $user->id,
                'account_type' => 'guest',
                'name' => $user->name,
                'email' => $user->email,
                'status' => 'active',
            ]);
        }

        // Get statistics
        $totalBorrowed = $member->borrowings()->count();
        $currentBorrowing = $member->borrowings()->whereIn('status', ['active', 'pending', 'overdue'])->count();
        $totalFinesPaid = $member->borrowings()->where('status', 'returned')->sum('fine');

        return $this->successResponse([
            ...$this->memberPayload($user, $member),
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
        $authUser = $request->user();
        $user = $authUser instanceof User ? $authUser : User::find($authUser->user_id);
        $member = Member::where('user_id', $user->id)->first();

        if ($member && $member->canUseMemberFeatures()) {
            return $this->errorResponse('Akun Anda sudah menjadi member aktif', 422);
        }

        if ($member && $member->isMembershipPending()) {
            return $this->errorResponse('Permintaan member Anda sedang diproses admin', 422);
        }

        $request->validate([
            'phone' => 'required|string|max:20',
            'address' => 'required|string',
            'type' => 'required|in:Siswa,Mahasiswa,Dosen,Umum',
            'identity_card' => 'nullable|string',
        ]);

        if (!preg_match('/^08\d{9,11}$/', $request->phone) &&
            !preg_match('/^\+62\d{9,11}$/', $request->phone)) {
            return $this->errorResponse('Format nomor HP tidak valid. Harus diawali 08 atau +62 dan terdiri dari 10-13 digit angka.', 422);
        }

        if (strlen(trim($request->address)) < 10) {
            return $this->errorResponse('Alamat minimal 10 karakter agar domisili jelas.', 422);
        }

        $user->update(['phone' => $request->phone]);

        if ($member) {
            $member->update([
                'account_type' => 'member',
                'status' => 'pending',
                'member_id' => null,
                'phone' => $request->phone,
                'address' => $request->address,
                'type' => $request->type,
                'identity_card' => $request->identity_card,
                'membership_contact_email' => $user->email,
                'membership_requested_at' => now(),
                'membership_rejection_reason' => null,
            ]);
        } else {
            $member = Member::create([
                'user_id' => $user->id,
                'account_type' => 'member',
                'name' => $user->name,
                'email' => $user->email,
                'status' => 'pending',
                'phone' => $request->phone,
                'address' => $request->address,
                'type' => $request->type,
                'identity_card' => $request->identity_card,
                'membership_contact_email' => $user->email,
                'membership_requested_at' => now(),
            ]);
        }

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
        $authUser = $request->user();
        $user = $authUser instanceof User ? $authUser : User::find($authUser->user_id);
        $member = Member::where('user_id', $user->id)->first();

        $request->validate([
            'name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|string|max:20',
            'address' => 'sometimes|string',
            'photo' => 'sometimes|nullable|string',
        ]);

        $user->update($request->only(['name', 'phone', 'photo']));

        if ($member) {
            $member->update($request->only(['name', 'phone', 'address', 'photo']));
        }

        return $this->successResponse([
            'id' => $member ? $member->id : $user->id,
            'member_id' => $member ? $member->member_id : null,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'address' => $member ? $member->address : null,
            'account_type' => $member ? $member->account_type : 'guest',
            'photo' => $user->photo,
        ], 'Profil berhasil diperbarui');
    }

    /**
     * Change password
     */
    public function changePassword(Request $request)
    {
        $authUser = $request->user();
        $user = $authUser instanceof User ? $authUser : User::find($authUser->user_id);

        $request->validate([
            'current_password' => 'required|string',
            'new_password' => 'required|string|min:6|confirmed',
        ]);

        if (!Hash::check($request->current_password, $user->password)) {
            return $this->errorResponse('Password saat ini tidak sesuai', 422);
        }

        $user->update([
            'password' => Hash::make($request->new_password),
        ]);

        return $this->successResponse(null, 'Password berhasil diubah');
    }

    /**
     * Shared member response payload for API backwards compatibility
     */
    private function memberPayload(?User $user, Member $member): array
    {
        return [
            'id' => $member->id,
            'user_id' => $user ? $user->id : $member->user_id,
            'member_id' => $member->member_id,
            'account_type' => $member->account_type,
            'can_use_member_features' => $member->canUseMemberFeatures(),
            'name' => $user ? $user->name : $member->name,
            'email' => $user ? $user->email : $member->email,
            'phone' => $user ? $user->phone : $member->phone,
            'address' => $member->address,
            'type' => $member->type,
            'status' => $member->status,
            'photo' => $user ? $user->photo : $member->photo,
            'fines' => $member->fines,
            'active_borrowings_count' => $member->active_borrowings_count,
            'membership_contact_email' => $member->membership_contact_email,
            'membership_rejection_reason' => $member->membership_rejection_reason,
        ];
    }
}
