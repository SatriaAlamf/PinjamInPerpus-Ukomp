<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate fitur sosial interaktif (BR-02).
 *
 * Berbeda dari EnsureActiveMember yang MENGGANTI user resolver menjadi
 * model Member, middleware ini mempertahankan $request->user() sebagai
 * User agar relasi sosial (user_id) tetap tersedia (ADR-SR-018).
 */
class EnsureSocialMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json([
                'success' => false,
                'code' => 'unauthenticated',
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'success' => false,
                'code' => 'account_inactive',
                'message' => 'Akun Anda tidak aktif.',
            ], 403);
        }

        $testerBypass = $user->isTester() && User::testerEnabled();

        if (! $user->hasActiveMembership() && ! $testerBypass) {
            return response()->json([
                'success' => false,
                'code' => 'membership_required',
                'message' => 'Fitur ini hanya untuk anggota perpustakaan aktif.',
            ], 403);
        }

        return $next($request);
    }
}
