<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Models\User;
use App\Models\Member;

class EnsureActiveMember
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $authUser = $request->user();

        if (!$authUser) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        // Handle if user is User model or Member model
        if ($authUser instanceof User) {
            $member = $authUser->member ?: Member::where('user_id', $authUser->id)->first();
        } else {
            $member = $authUser;
        }

        if ($member && $member->is_blocked_by_fine) {
            $allowWhenBlocked = $request->is('api/mobile/fines*')
                || $request->is('api/mobile/borrowings/history');

            if ($allowWhenBlocked) {
                return $next($request);
            }

            return response()->json([
                'success' => false,
                'message' => 'Akun Anda diblokir otomatis karena denda belum dibayar. Silakan selesaikan pembayaran denda terlebih dahulu.',
            ], 403);
        }

        if (!$member || !$member->canUseMemberFeatures()) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur ini hanya untuk member aktif. Silakan ajukan menjadi member terlebih dahulu di halaman profil.',
            ], 403);
        }

        return $next($request);
    }
}
