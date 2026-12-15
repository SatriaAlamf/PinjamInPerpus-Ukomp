<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Feature flag Phase 1: matikan grup route sosial tanpa rollback skema.
 */
class EnsureSocialEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('social.enabled', true)) {
            return response()->json([
                'success' => false,
                'code' => 'feature_disabled',
                'message' => 'Fitur sosial sedang tidak tersedia.',
            ], 503);
        }

        return $next($request);
    }
}
