<?php

namespace App\Http\Controllers\Concerns;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Resolusi viewer opsional untuk endpoint publik yang ingin tetap
 * menampilkan status personal (mis. my_rating) bila token dikirim.
 */
trait ResolvesSocialViewer
{
    protected function optionalUser(Request $request): ?User
    {
        $user = $request->user();
        if ($user instanceof User) {
            return $user;
        }

        $token = $request->bearerToken();
        if (! $token) {
            return null;
        }

        $accessToken = PersonalAccessToken::findToken($token);
        $owner = $accessToken?->tokenable;

        return $owner instanceof User ? $owner : null;
    }
}
