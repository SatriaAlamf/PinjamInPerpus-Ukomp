# 06 — Backend Integration (Laravel)

> **Status: RANCANGAN KODE.** Belum ada file yang diubah. Kode di bawah adalah
> *blueprint* — akan diterapkan pada Fase 2 roadmap setelah persetujuan.

---

## 1. Fakta arsitektur yang mengikat implementasi

| Fakta | Nilai | Bukti |
|---|---|---|
| Framework | Laravel `^12.0`, PHP `^8.2` | `backend-laravel/composer.json` |
| HTTP client | `Illuminate\Support\Facades\Http` (sudah dipakai) | `GoogleTokenVerifier.php:3,47` |
| Pola service | `?array` return, `config()`, `Http::timeout()`, `Log` | `GoogleTokenVerifier.php` |
| Bentuk respons | trait `App\Traits\ApiResponse` — `{success, message, data}` | `app/Traits/ApiResponse.php` |
| Alias middleware | didaftarkan di `bootstrap/app.php` | `bootstrap/app.php:15-24` |
| Config pihak ketiga | `config/services.php` (bukan file terpisah) | `config/services.php` |
| Cache | `CACHE_STORE=database` | `.env.example:40` |
| Rate limiter | `RateLimiter::for()` di `AppServiceProvider::boot()` | `AppServiceProvider.php:33-49` |

**Keputusan desain yang mengikuti fakta di atas:** tidak membuat `config/turnstile.php`
terpisah. Kredensial masuk `config/services.php` seperti Google/Midtrans, karena itulah
konvensi yang sudah dipakai codebase ini.

---

## 2. Fase A — Konfigurasi

### 2.1 `config/services.php` (tambah array baru)

```php
'turnstile' => [
    // Master switch — mematikan enforcement tanpa deploy.
    'enabled' => env('TURNSTILE_ENFORCE', false),

    // Publik. Dipakai halaman host /captcha dan endpoint config Android.
    'sitekey' => env('TURNSTILE_SITEKEY'),

    // RAHASIA. Hanya untuk siteverify. Jangan pernah dikirim ke klien.
    'secret' => env('TURNSTILE_SECRET_KEY'),

    // Daftar hostname yang diterima pada respons siteverify.
    // Kosong = pemeriksaan hostname dilewati (khusus development).
    'expected_hostnames' => array_filter(
        array_map('trim', explode(',', (string) env('TURNSTILE_EXPECTED_HOSTNAMES', '')))
    ),

    'timeout' => (int) env('TURNSTILE_TIMEOUT', 5),

    // Verdict di-cache selama token masih berlaku (300 s) agar retry
    // jaringan tidak memaksa pengguna menyelesaikan challenge ulang.
    'verdict_ttl' => 300,
],
```

### 2.2 `.env` (jangan commit) dan `.env.example` (commit, kosong)

Lihat [05-cloudflare-dashboard-setup.md](./05-cloudflare-dashboard-setup.md) §8.

---

## 3. Fase B — `TurnstileVerifier`

### 3.1 Tanggung jawab

| ✅ Dilakukan | ❌ Tidak dilakukan |
|---|---|
| Memanggil siteverify | Memutuskan route mana yang dilindungi |
| Memetakan `error-codes` ke kode internal | Menyimpan token |
| Memeriksa `hostname` dan `action` | Menangani respons HTTP |
| Menyimpan verdict ke cache | Membaca `Request` |

Satu kelas, satu tanggung jawab. Ini mengikuti bentuk `GoogleTokenVerifier`.

### 3.2 Rancangan kelas

**Lokasi:** `app/Services/TurnstileVerifier.php`

```php
<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TurnstileVerifier
{
    private const ENDPOINT = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    /**
     * Verifikasi token Turnstile.
     *
     * @param  string      $token   Nilai cf-turnstile-response dari klien.
     * @param  string      $action  Aksi yang diharapkan (register|login|password_reset|otp_resend).
     * @param  string|null $remoteIp IP pengguna. Lihat PERINGATAN di bawah.
     * @return array{
     *   success: bool,
     *   code: string,
     *   error_codes: array<int,string>,
     *   hostname: ?string,
     *   action: ?string,
     *   cached: bool
     * }
     */
    public function verify(string $token, string $action, ?string $remoteIp = null): array
    {
        $cacheKey = 'turnstile:v1:'.hash('sha256', $token);

        // Retry jaringan untuk token yang sama → jawab dari cache.
        // Ini BUKAN mengizinkan token dipakai dua kali: kuncinya hash token,
        // dan token hanya boleh dipakai untuk satu operasi.
        if ($cached = Cache::get($cacheKey)) {
            return $cached + ['cached' => true];
        }

        $payload = [
            'secret' => (string) config('services.turnstile.secret'),
            'response' => $token,
        ];

        // idempotency_key WAJIB bila kita mengirim retry HTTP internal.
        // Tanpa ini, retry dapat menghasilkan "timeout-or-duplicate".
        $payload['idempotency_key'] = $this->uuidFor($token);

        // ⚠️ remoteip hanya dikirim bila IP kita benar-benar dapat dipercaya.
        // Saat ini TIDAK (K-02: trustProxies belum dikonfigurasi).
        // Mengirim IP proxy ke Cloudflare = mengotori data mereka.
        if ($remoteIp !== null && config('services.turnstile.send_remote_ip', false)) {
            $payload['remoteip'] = $remoteIp;
        }

        try {
            $response = Http::asForm()
                ->timeout((int) config('services.turnstile.timeout', 5))
                ->post(self::ENDPOINT, $payload);
        } catch (Throwable $e) {
            Log::warning('Turnstile siteverify tidak dapat dihubungi', [
                'action' => $action,
                'exception' => $e::class,
                'message' => $e->getMessage(),
                // token TIDAK dicatat (lihat 11-privacy-and-data-handling.md)
            ]);

            return $this->result(false, 'captcha_unavailable');
        }

        if (! $response->successful()) {
            Log::warning('Turnstile siteverify HTTP error', [
                'action' => $action,
                'status' => $response->status(),
            ]);

            return $this->result(false, 'captcha_unavailable');
        }

        $body = $response->json() ?: [];
        $result = $this->evaluate($body, $action);

        // Hanya verdict yang BERHASIL di-cache. Verdict gagal tidak di-cache
        // agar pengguna dapat langsung mencoba lagi dengan token baru.
        if ($result['success']) {
            Cache::put(
                $cacheKey,
                $result,
                (int) config('services.turnstile.verdict_ttl', 300)
            );
        }

        return $result;
    }

    private function evaluate(array $body, string $expectedAction): array
    {
        $success = ($body['success'] ?? false) === true;
        $errorCodes = (array) ($body['error-codes'] ?? []);
        $hostname = isset($body['hostname']) ? (string) $body['hostname'] : null;
        $action = isset($body['action']) ? (string) $body['action'] : null;

        if (! $success) {
            $code = in_array('timeout-or-duplicate', $errorCodes, true)
                ? 'captcha_invalid'      // token kedaluwarsa / sudah dipakai
                : 'captcha_invalid';

            Log::info('Turnstile menolak token', [
                'action' => $expectedAction,
                'error_codes' => $errorCodes,
            ]);

            return $this->result(false, $code, $errorCodes, $hostname, $action);
        }

        // 1. Hostname — menolak token yang diambil dari domain lain.
        $expected = (array) config('services.turnstile.expected_hostnames', []);
        if ($expected !== []) {
            if ($hostname === null || ! in_array($hostname, $expected, true)) {
                Log::error('Turnstile hostname tidak sesuai', [
                    'expected' => $expected,
                    'received' => $hostname,
                    'action' => $expectedAction,
                ]);

                return $this->result(false, 'captcha_hostname_mismatch', [], $hostname, $action);
            }
        }

        // 2. Action — memastikan token untuk 'login' tidak dipakai di 'register'.
        if ($action !== null && $action !== '' && $action !== $expectedAction) {
            Log::warning('Turnstile action tidak sesuai', [
                'expected' => $expectedAction,
                'received' => $action,
            ]);

            return $this->result(false, 'captcha_action_mismatch', [], $hostname, $action);
        }

        return $this->result(true, 'ok', [], $hostname, $action);
    }

    private function result(
        bool $success,
        string $code,
        array $errorCodes = [],
        ?string $hostname = null,
        ?string $action = null
    ): array {
        return [
            'success' => $success,
            'code' => $code,
            'error_codes' => $errorCodes,
            'hostname' => $hostname,
            'action' => $action,
            'cached' => false,
        ];
    }

    /**
     * idempotency_key deterministik dari token.
     *
     * Cloudflare memakai kunci ini untuk mengenali retry atas TOKEN YANG SAMA.
     * Nilainya harus UUID. Karena token kita hash, hasilnya stabil untuk token
     * yang sama dan berbeda untuk setiap token baru.
     */
    private function uuidFor(string $token): string
    {
        $h = hash('sha256', 'turnstile-idem:'.$token);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4),
            substr($h, 16, 4), substr($h, 20, 12)
        );
    }
}
```

### 3.3 Keputusan penting di dalam kelas ini

| Keputusan | Alasan |
|---|---|
| Token **tidak pernah** di-log | [11-privacy](./11-privacy-and-data-handling.md) |
| Hash token untuk cache key | Token asli tidak disimpan di penyimpanan cache |
| `idempotency_key` dikirim | Mencegah `timeout-or-duplicate` saat retry jaringan |
| Verdict **gagal** tidak di-cache | Pengguna harus bisa langsung mencoba lagi |
| `remoteip` **tidak** dikirim secara default | IP tidak dapat dipercaya (K-02). Aktifkan setelah `trustProxies` benar |
| Hostname kosong di config = dilewati | Test keys tidak mengembalikan hostname yang bermakna |
| `timeout-or-duplicate` → `captcha_invalid` | Pesan ke pengguna: "token kedaluwarsa, silakan ulangi" |

### 3.4 ⚠️ Soal `idempotency_key` — jangan disalahpahami

Cloudflare mendokumentasikan `idempotency_key` untuk **retry validasi token yang sama
ketika terjadi gangguan jaringan**.

**Yang benar:** satu token, dua panggilan siteverify karena koneksi putus → hasil konsisten.

**Yang salah:** "token sudah divalidasi sekali, jadi boleh dipakai untuk operasi lain".
Ini akan membuat token sekali-pakai menjadi token serbaguna selama 300 detik —
**melemahkan seluruh mekanisme**.

Karena itu kunci cache memuat **hash token**, dan middleware **tidak** pernah menerima
token lama untuk operasi berbeda. Lihat [09-security-and-risk-policy.md](./09-security-and-risk-policy.md) §4.

---

## 4. Fase B — Middleware `EnsureTurnstile`

**Lokasi:** `app/Http/Middleware/EnsureTurnstile.php`

```php
<?php

namespace App\Http\Middleware;

use App\Services\TurnstileVerifier;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class EnsureTurnstile
{
    public function __construct(private TurnstileVerifier $verifier) {}

    /**
     * @param  string $action  required:<n> | conditional:<n>  (n = pemicu risiko)
     *                         contoh: "register" | "login" | "password_reset" | "otp_resend"
     */
    public function handle(Request $request, Closure $next, string $action): Response
    {
        // 1. Kill switch — rollback tanpa deploy.
        if (! config('services.turnstile.enabled')) {
            return $next($request);
        }

        // 2. Mode kondisional: minta CAPTCHA hanya bila pemicu terpenuhi.
        if ($this->isConditional($action) && ! $this->riskTriggered($request, $action)) {
            return $next($request);
        }

        // 3. Token harus ada.
        $token = $request->input('cf-turnstile-response');

        if (! is_string($token) || trim($token) === '') {
            return $this->deny('captcha_required', 422,
                'Verifikasi keamanan diperlukan. Silakan selesaikan verifikasi dan kirim ulang.');
        }

        // Batas wajar panjang token Cloudflare (± 2 048). Menolak input absurd
        // sebelum menyentuh cache/jaringan.
        if (strlen($token) > 4096) {
            return $this->deny('captcha_invalid', 422, 'Token verifikasi tidak valid.');
        }

        // 4. Verifikasi ke Cloudflare (satu-satunya titik jaringan).
        $result = $this->verifier->verify($token, $action);

        if (! $result['success']) {
            return $this->deny(
                $result['code'],
                $result['code'] === 'captcha_unavailable' ? 503 : 422,
                $this->messageFor($result['code'])
            );
        }

        // 5. Token terverifikasi — jangan diteruskan ke controller (tidak diperlukan).
        $request->request->remove('cf-turnstile-response');

        return $next($request);
    }

    private function isConditional(string $action): bool
    {
        return in_array($action, ['login', 'password_reset', 'otp_resend'], true);
    }

    /**
     * Pemicu risiko. Angka & jendela waktu: lihat 04-endpoint-mapping.md §4.
     * Prasyarat: counter kegagalan login harus sudah ada (K-05).
     */
    private function riskTriggered(Request $request, string $action): bool
    {
        $email = strtolower(trim((string) $request->input('email')));

        return match ($action) {
            'login' => RateLimiter::tooManyAttempts('captcha:login:ip:'.$request->ip(), 10)
                || ($email !== '' && RateLimiter::tooManyAttempts(
                    'captcha:login:acct:'.sha1($email), 3)),

            'password_reset' => RateLimiter::tooManyAttempts('captcha:pwreset:ip:'.$request->ip(), 3),

            'otp_resend' => $email !== '' && RateLimiter::tooManyAttempts(
                'captcha:otpresend:acct:'.sha1($email), 2),

            default => false,
        };
    }

    private function messageFor(string $code): string
    {
        return match ($code) {
            'captcha_unavailable'       => 'Layanan verifikasi keamanan sedang tidak dapat dihubungi. Silakan coba lagi beberapa saat lagi.',
            'captcha_hostname_mismatch' => 'Verifikasi keamanan tidak valid untuk aplikasi ini.',
            'captcha_action_mismatch'   => 'Verifikasi keamanan tidak sesuai untuk tindakan ini.',
            default                     => 'Verifikasi keamanan gagal atau telah kedaluwarsa. Silakan ulangi verifikasi.',
        };
    }

    private function deny(string $code, int $status, string $message): Response
    {
        return response()->json([
            'success' => false,
            'code' => $code,
            'message' => $message,
        ], $status);
    }
}
```

### 4.1 Registrasi alias

**`bootstrap/app.php`** — satu baris di `withMiddleware`:

```php
$middleware->alias([
    // ...yang sudah ada...
    'turnstile' => \App\Http\Middleware\EnsureTurnstile::class,
]);
```

### 4.2 Pemakaian di `routes/api.php`

Lihat [04-endpoint-mapping.md](./04-endpoint-mapping.md) §3 dan §6. Bentuk akhirnya:

```php
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware(['throttle:auth-register', 'turnstile:register']);
    // ...
});
```

**Aturan implementasi:** kedua alias (`/auth/*` dan `/member/*`) **wajib** memakai
middleware yang sama. Ini bagian dari perbaikan K-01.

---

## 5. Fase B — Endpoint konfigurasi publik

**Lokasi:** `app/Http/Controllers/Api/ApplicationConfigController.php`

```php
public function publicConfig(): JsonResponse
{
    $enabled = (bool) config('services.turnstile.enabled');

    return $this->successResponse([
        'turnstile' => [
            'enabled' => $enabled,
            // Sitekey PUBLIK — aman diekspos.
            'sitekey_android' => $enabled ? config('services.turnstile.sitekey') : null,
            // Klien memakai daftar ini untuk menyiapkan widget pada aksi yang tepat.
            'actions' => ['register', 'login', 'password_reset', 'otp_resend'],
        ],
    ]);
}
```

Route (`routes/api.php`, area publik):

```php
Route::get('/config/public', [ApplicationConfigController::class, 'publicConfig']);
```

**Yang tidak boleh ada di respons ini:** secret key, daftar route internal,
konfigurasi rate limit, nama tabel.

---

## 6. Fase C — Halaman host untuk WebView Android

**Lokasi:** `resources/views/captcha.blade.php`
**Route:** `routes/web.php` → `Route::get('/captcha', fn () => view('captcha'));`

```blade
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1">
  <title>Verifikasi Keamanan</title>
  <script src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit"
          async defer></script>
  <style>
    :root { color-scheme: light dark; }
    body {
      margin: 0; min-height: 100vh; display: flex;
      align-items: center; justify-content: center;
      font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
      background: transparent;
    }
    #widget { padding: 8px; }
    #fallback { display: none; text-align: center; padding: 24px; }
    #fallback p { margin: 0 0 12px; font-size: 14px; line-height: 1.5; }
    button {
      font: inherit; padding: 10px 18px; border-radius: 8px;
      border: 1px solid #d1d5db; background: #fff; cursor: pointer;
    }
  </style>
</head>
<body>
  <div id="widget"></div>
  <div id="fallback">
    <p id="fallback-text">Verifikasi keamanan tidak dapat dimuat.</p>
    <button onclick="retry()">Coba lagi</button>
  </div>

  <script>
    // Jembatan ke Kotlin. Nama method DIBATASI pada tiga ini saja.
    // Tidak ada eval, tidak ada akses ke storage, tidak ada data pengguna.
    var SITEKEY  = @json(config('services.turnstile.sitekey'));
    var ACTION   = @json(request()->query('action', 'register'));
    var widgetId = null;
    var attempts = 0;

    function bridge() {
      return (window.TurnstileAndroid && typeof window.TurnstileAndroid.onSuccess === 'function')
        ? window.TurnstileAndroid : null;
    }

    function notifyError(code) {
      var b = bridge();
      if (b && typeof b.onError === 'function') { b.onError(String(code)); }
    }

    function render() {
      if (typeof turnstile === 'undefined') {
        attempts++;
        if (attempts > 20) { showFallback('Koneksi lambat. Periksa internet Anda.'); return; }
        setTimeout(render, 300);
        return;
      }

      try {
        widgetId = turnstile.render('#widget', {
          sitekey: SITEKEY,
          action: ACTION,
          theme: 'auto',
          language: 'id',
          callback: function (token) {
            var b = bridge();
            // Kirim token ke Kotlin. Ini SATU-SATUNYA data yang keluar.
            if (b && typeof b.onSuccess === 'function') { b.onSuccess(token); }
          },
          'error-callback': function (code) {
            notifyError(code || 'widget_error');
          },
          'expired-callback': function () {
            notifyError('expired');
          },
          'timeout-callback': function () {
            notifyError('timeout');
          }
        });
      } catch (e) {
        notifyError('render_failed');
      }
    }

    function showFallback(msg) {
      document.getElementById('widget').style.display = 'none';
      document.getElementById('fallback').style.display = 'block';
      document.getElementById('fallback-text').textContent = msg;
    }

    function retry() {
      document.getElementById('fallback').style.display = 'none';
      document.getElementById('widget').style.display = 'block';
      if (widgetId !== null && typeof turnstile !== 'undefined') {
        turnstile.reset(widgetId);
      } else {
        attempts = 0;
        render();
      }
    }

    window.addEventListener('load', render);
  </script>
</body>
</html>
```

### 6.1 Kenapa halaman ini harus di-host, bukan `file://` / `loadDataWithBaseURL`

| Pendekatan | Bisa? | Alasan |
|---|---|---|
| `file:///android_asset/captcha.html` | ❌ | Cloudflare Turnstile memerlukan origin HTTPS yang sesungguhnya. `file://` tidak punya origin yang dapat divalidasi. |
| `loadDataWithBaseURL` | ❌ | Origin palsu; `api.js` gagal menentukan asal panggilan. |
| **HTTPS dari domain backend** ✅ | ✅ | Origin nyata yang dapat didaftarkan sebagai hostname widget. |

### 6.2 Kenapa `render=explicit`

Kita memanggil `turnstile.render()` sendiri agar `action` dapat dikirim per halaman
(`?action=register` vs `?action=login`). Widget implisit tidak mendukung `action` dinamis.

### 6.3 Kebijakan keamanan halaman

| Aspek | Nilai | Alasan |
|---|---|---|
| Metode | `GET` saja | Halaman statis, tanpa data pengguna |
| Data pengguna | **tidak ada** | Tidak ada session, tidak ada nama/email |
| `JavascriptInterface` | **1 method**: `onSuccess(String)`, `onError(String)` | Lihat [07](./07-android-integration.md) §4 |
| Navigasi | dibatasi di sisi Kotlin (`shouldOverrideUrlLoading`) | Lihat [07](./07-android-integration.md) §5 |
| Header | tambahkan `Content-Security-Policy` **bila** dipakai WebView produksi | Lihat §8 |

---

## 7. Fase D — Pencatatan kegagalan login (prasyarat kondisional)

**FAKTA-KODE (K-05):** `AuthController::login()` baris 232-234 tidak mencatat apa pun.
Tanpa counter, mode `conditional` untuk login **tidak dapat berfungsi**.

Perubahan minimum di `AuthController::login()`, tepat pada cabang kredensial salah:

```php
if (! $user || ! Hash::check($request->password, (string) $user->password)) {
    // Counter untuk CAPTCHA kondisional + sinyal keamanan.
    RateLimiter::hit('captcha:login:ip:'.$request->ip(), 900);          // 15 menit
    if ($email !== '') {
        RateLimiter::hit('captcha:login:acct:'.sha1($email), 900);
    }

    Log::warning('Login gagal', [
        'email_hash' => $email !== '' ? sha1($email) : null, // hash, bukan email
        'ip' => $request->ip(),
        'route' => $request->path(),
    ]);

    return $this->errorResponse('Email atau kata sandi salah.', 401);
}
```

Dan pada cabang sukses (setelah `Hash::check` lolos, sebelum `issueToken`):

```php
// Reset counter akun agar pengguna sah tidak pernah melihat CAPTCHA.
RateLimiter::clear('captcha:login:acct:'.sha1($email));
```

**Catatan:** `hash('sha1')` untuk kunci log — email mentah tidak dicatat, tetapi tetap
dapat dikorelasikan untuk investigasi.

---

## 8. CSP untuk web staff (bukan backend)

Ditangani di [08-staff-web-integration.md](./08-staff-web-integration.md) §6.
Untuk halaman `/captcha` Laravel, tambahkan header via middleware atau `.htaccess`/nginx:

```
Content-Security-Policy: default-src 'none';
  script-src 'self' 'unsafe-inline' https://challenges.cloudflare.com;
  style-src 'self' 'unsafe-inline';
  frame-src https://challenges.cloudflare.com;
  connect-src https://challenges.cloudflare.com;
  img-src 'self' data:;
```

> `'unsafe-inline'` diperlukan karena skrip halaman ini inline. Jika Anda ingin
> menghindarinya, pindahkan skrip ke file terpisah dan gunakan nonce — itu perbaikan
> opsional pada fase lanjutan, bukan syarat.

---

## 9. Penanganan kegagalan — tabel lengkap

| Kondisi | Terdeteksi oleh | Respons | Fail-open/closed | Log |
|---|---|---|---|---|
| Cloudflare timeout | `Http` timeout (5 s) | `503 captcha_unavailable` | **closed** | `Log::warning` |
| DNS/network putus | exception | `503 captcha_unavailable` | **closed** | `Log::warning` |
| Secret key salah | siteverify `invalid-input-secret` | `503 captcha_unavailable` | **closed** | `Log::error` ⚠️ |
| Sitekey tidak cocok | token tidak pernah dihasilkan klien | `422 captcha_required` | closed | info |
| Token invalid | `invalid-input-response` | `422 captcha_invalid` | closed | `Log::info` |
| Token expired (>300 s) | `timeout-or-duplicate` | `422 captcha_invalid` | closed | info |
| Token sudah dipakai | `timeout-or-duplicate` | `422 captcha_invalid` | closed | info |
| Hostname tidak sesuai | pemeriksaan `evaluate()` | `422 captcha_hostname_mismatch` | closed | **`Log::error`** |
| Action tidak sesuai | pemeriksaan `evaluate()` | `422 captcha_action_mismatch` | closed | `Log::warning` |
| `TURNSTILE_ENFORCE=false` | middleware langkah 1 | lanjut | **open** (disengaja) | — |
| Respons Cloudflare 5xx | `!$response->successful()` | `503` | closed | `Log::warning` |

### ⚠️ Satu kasus perlu perhatian khusus: Secret Key salah

`invalid-input-secret` berarti **konfigurasi kita rusak**, bukan pengguna salah.
Dengan fail-closed, semua login/registrasi akan berhenti — **outage total**.

Ini **benar** secara keamanan (lebih baik berhenti daripada menerima apa pun), tetapi
operasionalnya berbahaya. Mitigasi wajib:

1. **Alarm** pada `Log::error` dengan `invalid-input-secret`.
2. **Prosedur darurat:** `TURNSTILE_ENFORCE=false` + `php artisan config:clear`
   → layanan pulih dalam detik, tanpa deploy.
3. Uji kunci **di staging sebelum produksi** (Fase 1 roadmap).

Detail: [10-failure-and-recovery.md](./10-failure-and-recovery.md).

---

## 10. File yang akan disentuh

| File | Aksi | Risiko |
|---|---|---|
| `config/services.php` | Tambah array `turnstile` | Rendah — aditif |
| `.env` / `.env.example` | Tambah 5 kunci | Rendah |
| `app/Services/TurnstileVerifier.php` | **Baru** | Rendah — belum dipanggil siapa pun |
| `app/Http/Middleware/EnsureTurnstile.php` | **Baru** | Rendah — belum dipasang |
| `bootstrap/app.php` | +1 alias | Rendah |
| `app/Http/Controllers/Api/ApplicationConfigController.php` | **Baru** | Rendah |
| `routes/api.php` | 12 route dapat middleware | **Sedang** — sentuh jalur auth |
| `routes/web.php` | +1 route `/captcha` | Rendah |
| `resources/views/captcha.blade.php` | **Baru** | Rendah |
| `app/Http/Controllers/Api/AuthController.php` | +counter & log pada `login()` | **Sedang** — sentuh auth |

**Tidak ada migrasi. Tidak ada dependency composer baru.** `Illuminate\Support\Facades\Http`
sudah tersedia di Laravel 12.

---

## 11. Yang harus Anda setujui sebelum Fase 2 diterapkan

1. Bentuk respons error (`code` + `message`, tanpa perubahan struktur `ApiResponse`).
2. Nilai ambang kondisional (3/10/3/2 seperti di [04](./04-endpoint-mapping.md) §4).
3. Penambahan counter kegagalan di `AuthController::login()` (mengubah file auth).
4. Bahwa `remoteip` **tidak** dikirim sampai `trustProxies` diperbaiki.
5. Default `TURNSTILE_ENFORCE=false` di `.env.example`.
