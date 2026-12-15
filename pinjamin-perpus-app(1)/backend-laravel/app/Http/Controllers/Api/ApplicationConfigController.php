<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class ApplicationConfigController extends Controller
{
    use ApiResponse;

    /**
     * Konfigurasi publik untuk klien (Android & web).
     *
     * Hanya memuat data yang memang publik. TIDAK memuat secret key, daftar
     * route internal, ambang rate limit, atau nama tabel.
     *
     * Manfaat:
     * - Android dapat merotasi sitekey tanpa rilis APK baru.
     * - Klien dapat menyembunyikan widget saat TURNSTILE_ENFORCE=false,
     *   sehingga kill switch bekerja tanpa deploy klien.
     */
    public function publicConfig(): JsonResponse
    {
        $enabled = (bool) config('services.turnstile.enabled');

        return $this->successResponse([
            'turnstile' => [
                'enabled' => $enabled,
                'sitekey' => $enabled ? config('services.turnstile.sitekey') : null,
                'actions' => ['register', 'login', 'password_reset', 'otp_resend'],
            ],
        ]);
    }
}
