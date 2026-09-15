<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Member;
use App\Traits\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController extends Controller
{
    use ApiResponse;

    /**
     * Staff & Central Login
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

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

        // Revoke old tokens
        $user->tokens()->delete();

        // Create new token
        $token = $user->createToken('auth-token')->plainTextToken;

        // Load profile
        $memberProfile = $user->member;

        return $this->successResponse([
            'token' => $token,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'photo' => $user->photo,
                'role' => $user->role,
                'status' => $user->status,
            ],
            'profile' => $memberProfile ? [
                'id' => $memberProfile->id,
                'member_id' => $memberProfile->member_id,
                'type' => $memberProfile->type,
                'status' => $memberProfile->status,
                'fines' => $memberProfile->fines,
                'is_blocked_by_fine' => $memberProfile->is_blocked_by_fine,
            ] : null,
        ], 'Login berhasil');
    }

    /**
     * Staff & Central Logout
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return $this->successResponse(null, 'Logout berhasil');
    }

    /**
     * Get Central User Profile
     */
    public function profile(Request $request)
    {
        $user = $request->user();
        $memberProfile = $user->member;

        return $this->successResponse([
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'photo' => $user->photo,
            'role' => $user->role,
            'status' => $user->status,
            'profile' => $memberProfile ? [
                'id' => $memberProfile->id,
                'member_id' => $memberProfile->member_id,
                'type' => $memberProfile->type,
                'status' => $memberProfile->status,
                'fines' => $memberProfile->fines,
                'is_blocked_by_fine' => $memberProfile->is_blocked_by_fine,
            ] : null,
        ]);
    }
}
