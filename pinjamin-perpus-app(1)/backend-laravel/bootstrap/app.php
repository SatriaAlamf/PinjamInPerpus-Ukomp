<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // K-02: tanpa trustProxies, $request->ip() mengembalikan IP proxy
        // (ngrok/hosting), sehingga rate limiting per-IP salah dan IP di log
        // tidak berguna. Default kosong = perilaku lama tidak berubah.
        // Isi TRUSTED_PROXIES di .env bila backend berada di belakang proxy.
        $trustedProxies = array_filter(array_map(
            'trim',
            explode(',', (string) env('TRUSTED_PROXIES', ''))
        ));

        if ($trustedProxies !== []) {
            $middleware->trustProxies(
                at: $trustedProxies,
                headers: \Illuminate\Http\Request::HEADER_X_FORWARDED_FOR
                    | \Illuminate\Http\Request::HEADER_X_FORWARDED_HOST
                    | \Illuminate\Http\Request::HEADER_X_FORWARDED_PORT
                    | \Illuminate\Http\Request::HEADER_X_FORWARDED_PROTO
            );
        }

        $middleware->alias([
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            'active-member' => \App\Http\Middleware\EnsureActiveMember::class,
            'staff-only' => \App\Http\Middleware\EnsureStaffOrAdmin::class,
            'permission' => \App\Http\Middleware\EnsurePermission::class,
            'social-member' => \App\Http\Middleware\EnsureSocialMember::class,
            'social-enabled' => \App\Http\Middleware\EnsureSocialEnabled::class,
            'turnstile' => \App\Http\Middleware\EnsureTurnstile::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
