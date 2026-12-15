<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * Authorize the request against one or more permission slugs.
     *
     * Backend is the single source of truth. The frontend only mirrors this.
     */
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated.',
            ], 401);
        }

        if (! $user->isAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Akses ditolak. Fitur ini hanya untuk staf perpustakaan atau administrator.',
            ], 403);
        }

        if ($user->status !== 'active') {
            return response()->json([
                'success' => false,
                'message' => 'Akun staf/admin Anda sedang tidak aktif.',
            ], 403);
        }

        if (! $user->hasRbacRole()) {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda belum memiliki role. Hubungi administrator.',
            ], 403);
        }

        // Password sementara wajib diganti sebelum modul operasional dipakai.
        if ($user->must_change_password) {
            return response()->json([
                'success' => false,
                'code' => 'must_change_password',
                'message' => 'Anda wajib mengganti password sementara sebelum menggunakan modul ini.',
            ], 403);
        }

        if ($user->isSuperAdmin()) {
            return $next($request);
        }

        if ($permissions === [] || $user->hasAnyPermission($permissions)) {
            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Anda tidak memiliki izin untuk tindakan ini.',
        ], 403);
    }
}
