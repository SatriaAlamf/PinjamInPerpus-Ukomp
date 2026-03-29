<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveMember
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $request->user();

        if (!$member || !$member->canUseMemberFeatures()) {
            return response()->json([
                'success' => false,
                'message' => 'Fitur ini hanya untuk member aktif. Silakan ajukan menjadi member terlebih dahulu di halaman profil.',
            ], 403);
        }

        return $next($request);
    }
}
