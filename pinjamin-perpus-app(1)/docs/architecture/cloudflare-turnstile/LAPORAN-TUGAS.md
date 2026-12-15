# LAPORAN TUGAS
## Integrasi Cloudflare Turnstile sebagai Lapisan Keamanan Autentikasi pada PinjamIn Perpus

| | |
|---|---|
| **Sistem** | PinjamIn Perpus — sistem manajemen perpustakaan fisik |
| **Komponen** | Android (Kotlin/Compose) · Backend (Laravel 12) · Web Staff (Vue 3 + Vite) |
| **Teknologi keamanan** | Cloudflare Turnstile (CAPTCHA) |
| **Lingkup** | Lokal (localhost / ngrok / emulator) |
| **Status** | Terimplementasi dan terverifikasi |

---

## BAB I — Pendahuluan

### 1.1 Latar Belakang

PinjamIn Perpus memiliki alur autentikasi yang melibatkan pembuatan akun dan
pengiriman email OTP. Alur tersebut secara alami rentan terhadap penyalahgunaan
otomatis: pembuatan akun massal oleh bot, pembanjiran email OTP, dan percobaan
login berulang.

Cloudflare Turnstile dipilih sebagai lapisan tambahan karena tidak membebani
pengguna normal — mode *Managed* umumnya meloloskan pengunjung biasa tanpa
interaksi apa pun.

### 1.2 Rumusan Masalah

1. Di endpoint mana CAPTCHA benar-benar diperlukan?
2. Bagaimana mengintegrasikannya secara konsisten pada tiga platform yang berbeda?
3. Apakah ada perlindungan lain yang lebih tepat daripada CAPTCHA?

### 1.3 Batasan Masalah

- Hanya lingkungan lokal; tidak menggunakan domain produksi.
- Menggunakan **test keys resmi Cloudflare**, bukan widget sungguhan.
- Tidak mencakup deployment, CDN, atau nameserver.

### 1.4 Metode

1. **Audit repository** (read-only) untuk memahami kondisi nyata setiap modul.
2. **Analisis ancaman** berbasis kondisi kode, bukan asumsi.
3. **Perancangan** arsitektur dan kebijakan per-endpoint.
4. **Implementasi** bertahap dengan verifikasi di setiap fase.
5. **Pengujian** otomatis dan manual.

---

## BAB II — Analisis Kondisi Sistem

### 2.1 Temuan Utama

Audit menemukan bahwa masalah terbesar sistem **bukan** ketiadaan CAPTCHA.

| Kode | Tingkat | Temuan | Bukti |
|---|---|---|---|
| **K-01** | Kritis | Alias `/api/member/*` (dipakai Android) dan `/api/staff/login` (dipakai web staff) **tidak memiliki rate limiting sama sekali**, padahal kembarannya `/api/auth/*` punya. Akibatnya seluruh throttle autentikasi dapat dilewati. | `routes/api.php:105-112` vs `:172-179`, `:128` |
| **K-02** | Kritis | `trustProxies` tidak dikonfigurasi → `$request->ip()` mengembalikan IP proxy, sehingga rate limiting per-IP tidak berfungsi | `bootstrap/app.php` |
| **K-03** | Sedang | OTP punya cooldown 60 detik tetapi **tanpa kuota harian** → hingga 1.440 email/hari ke satu alamat | `OtpService.php:14-46` |
| **K-05** | Sedang | Login gagal tidak dicatat → CAPTCHA kondisional tidak mungkin dipicu | `AuthController.php:232-234` |
| **K-06** | Kritis | Android **belum pernah memakai WebView** → integrasi CAPTCHA menuntut komponen baru | `grep "WebView"` = kosong |
| **K-07** | Kritis | `HttpLoggingInterceptor.Level.BODY` tanpa `BuildConfig.DEBUG` → token auth dan OTP tercetak di logcat build rilis | `ApiConfig.kt:90-93` |
| **K-08** | Tinggi | `POST /api/staff/login` tanpa throttle → brute force tak terbatas pada akun staf | `routes/api.php:128` |
| **K-09** | Info | Pengajuan anggota **sudah** terlindungi (auth + dedup + validasi NIK) | `MembershipApplicationController:32-57` |
| **K-10** | Info | Fitur sosial **sudah** terlindungi (keanggotaan aktif + throttle 5/mnt & 30/jam) | `EnsureSocialMember.php` |

### 2.2 Kondisi OTP (yang sudah baik)

| Aspek | Nilai | Penilaian |
|---|---|---|
| Pembuatan | `random_int(100000, 999999)` | ✅ CSPRNG |
| Penyimpanan | `hash_hmac('sha256', $otp, app.key)` | ✅ Tidak plaintext |
| Masa berlaku | 5 menit | ✅ Wajar |
| Cooldown resend | 60 detik | ✅ |
| Maks percobaan | 5 | ✅ |
| Perbandingan | `hash_equals()` | ✅ Timing-safe |
| Kuota harian | **tidak ada** | ⚠️ Celah |

**Kesimpulan:** implementasi OTP sudah solid dan **tidak diubah** oleh integrasi ini.

---

## BAB III — Analisis Ancaman dan Penentuan Cakupan

### 3.1 Prinsip yang Digunakan

> CAPTCHA bernilai ketika penyerang **anonim dan otomatis**.
> CAPTCHA tidak bernilai ketika penyerang **terautentikasi** atau
> **sudah terverifikasi manusia**.

### 3.2 Hasil Evaluasi 22 Aktivitas

Dari 129 endpoint POST yang ada, hanya **3 aktivitas** yang benar-benar membutuhkan
CAPTCHA. Empat baris hipotesis awal **berubah** setelah melihat kode.

| Aktivitas | Keputusan | Alasan |
|---|---|---|
| **Registrasi** | 🔴 **Wajib** | Anonim + otomatis + memicu email |
| **Login** | 🟠 Kondisional | Hanya setelah ≥3 gagal/akun atau ≥10 gagal/IP |
| **Lupa password** | 🟠 Kondisional | Jalur *email bombing* |
| Kirim ulang OTP | 🟠 Kondisional | Lapis kedua setelah kuota harian |
| Verifikasi kode OTP | ⚪ Tidak perlu | Sudah dibatasi 5 percobaan; tidak kirim email |
| Reset password | ⚪ Tidak perlu | Dijaga `reset_token` 15 menit, sekali pakai |
| Google Sign-In | ⚪ Tidak perlu | `id_token` sudah diverifikasi kriptografis |
| **Pengajuan anggota** | ⚪ Tidak perlu ❗**diubah** | Wajib login + dedup + mengumpulkan **NIK** |
| **Komentar / balasan** | ⚪ Tidak perlu ❗**diubah** | Hanya anggota aktif terverifikasi staf |
| **Laporan konten** | ⚪ Tidak perlu ❗**diubah** | Sama seperti komentar |
| Baca katalog, detail, profil, riwayat | ⚪ Tidak perlu | Baca saja |
| Scan QR, peminjaman, pengembalian | ⚪ Tidak perlu | Alur operasional petugas |
| **Callback Midtrans** | 🚫 **Dilarang keras** | Server pembayaran tidak bisa menyelesaikan CAPTCHA; sudah diautentikasi SHA-512 |

### 3.3 Alasan Ilmiah Perubahan Keputusan

**Pengajuan anggota tidak perlu CAPTCHA:**

1. Wajib melewati `auth:sanctum` — bot harus punya akun terverifikasi lebih dulu.
2. Duplikasi sudah dicegah di level data (satu pengajuan aktif per pengguna).
3. Endpoint mengumpulkan **NIK**. Menambah pihak ketiga di jalur ini **menambah**
   paparan data pribadi tanpa manfaat keamanan.

**Komentar/laporan tidak perlu CAPTCHA:**

Middleware `EnsureSocialMember` mensyaratkan `status === 'active'` **dan**
`hasActiveMembership()`. Artinya setiap penulis sudah diverifikasi staf perpustakaan
secara manual — sudah jelas manusia. CAPTCHA tidak menambah informasi apa pun.

---

## BAB IV — Perancangan Arsitektur

### 4.1 Diagram Sistem

```mermaid
graph TB
    A["Android<br/>Kotlin + Compose"]
    W["Web Staff<br/>Vue 3 + Vite"]
    CF["Cloudflare Turnstile"]
    HP["Halaman host<br/>GET /captcha"]
    MW["Middleware<br/>turnstile:action"]
    SVC["TurnstileVerifier"]
    API["Laravel API"]
    DB[("MySQL")]

    A -->|"1. buka"| HP
    HP -->|"2. widget JS"| CF
    CF -->|"3. token"| HP
    HP -->|"4. JS bridge"| A
    W -->|"widget"| CF
    CF -->|"token"| W
    A -->|"5. POST + token"| API
    W -->|"POST + token"| API
    API --> MW
    MW -->|"6. verifikasi"| SVC
    SVC <-->|"siteverify"| CF
    MW -->|"7. lolos"| DB
```

### 4.2 Prinsip Rancangan

| # | Prinsip | Penerapan |
|---|---|---|
| 1 | Satu tempat validasi | Hanya `TurnstileVerifier` yang memanggil siteverify |
| 2 | Enforcement per-route | Hanya 4 route diberi middleware |
| 3 | **Fail-closed** | Jika Cloudflare tak terhubung → tolak (`503`), bukan lolos |
| 4 | Token sekali pakai | Cache key = `hash(action + token)` |
| 5 | Secret hanya di backend | Tidak di APK, tidak di `VITE_*` |
| 6 | Android pakai halaman host HTTPS | Bukan `file://`, bukan `loadDataWithBaseURL` |

### 4.3 Alur Verifikasi Backend

```mermaid
flowchart TD
    A["Request masuk"] --> B{"Enforcement aktif?"}
    B -->|"tidak"| PASS["Lanjut"]
    B -->|"ya"| C{"Mode kondisional?<br/>risiko terpenuhi?"}
    C -->|"tidak"| PASS
    C -->|"ya / wajib"| D{"Token ada?"}
    D -->|"tidak"| E422["422 captcha_required"]
    D -->|"ya"| F["TurnstileVerifier::verify()"]
    F --> G{"Cloudflare<br/>terhubung?"}
    G -->|"tidak"| E503["503 captcha_unavailable<br/>fail-closed"]
    G -->|"ya"| H{"success?"}
    H -->|"tidak"| E422B["422 captcha_invalid"]
    H -->|"ya"| I{"hostname & action cocok?"}
    I -->|"tidak"| E422C["422 mismatch"]
    I -->|"ya"| PASS

    style E503 fill:#fdd
    style PASS fill:#dfd
```

### 4.4 Mengapa Android Memerlukan Halaman Host

Cloudflare Turnstile **tidak memiliki SDK Android native**. Widget adalah
JavaScript yang wajib berjalan di origin HTTPS nyata.

| Pendekatan | Bisa? | Alasan |
|---|---|---|
| `file:///android_asset/` | ❌ | Tidak punya origin yang dapat divalidasi |
| `loadDataWithBaseURL` | ❌ | Origin palsu; `api.js` gagal |
| **HTTPS dari domain backend** | ✅ | Origin nyata, dapat didaftarkan |

**Penting:** hostname yang didaftarkan Cloudflare adalah **domain backend**,
bukan package name Android (`com.pinjaminperpus.mobile_android` bukan hostname).

### 4.5 Pembagian Kunci

```
Sitekey          → PUBLIK   → halaman /captcha, endpoint config
Secret Key       → RAHASIA  → HANYA backend-laravel/.env
```

---

## BAB V — Implementasi

### 5.1 Ringkasan Perubahan

| Platform | File diubah | File baru |
|---|---|---|
| Backend Laravel | 8 | 5 |
| Android | 7 | 2 |
| Web Staff | 4 | 2 |
| **Total** | **19** | **9** |

### 5.2 Backend

**File baru:**

| File | Fungsi |
|---|---|
| `app/Services/TurnstileVerifier.php` | Satu-satunya pemanggil siteverify. Cache verdict ≤300 dtk, verifikasi `success`/`hostname`/`action`, token **tidak pernah** di-log |
| `app/Http/Middleware/EnsureTurnstile.php` | Middleware `turnstile:<action>` dengan mode wajib & kondisional |
| `app/Http/Controllers/Api/ApplicationConfigController.php` | `GET /api/config/public` — sitekey untuk klien |
| `resources/views/captcha.blade.php` | Halaman host WebView |
| `tests/Feature/TurnstileTest.php` | 18 tes |

**Perbaikan kritis (Fase 0):**

```php
// routes/api.php — K-01 & K-08
Route::prefix('member')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware(['throttle:auth-register', 'turnstile:register']);
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware(['throttle:auth-login', 'turnstile:login']);
    // ...
});

Route::post('/staff/login', [AuthController::class, 'login'])
    ->middleware(['throttle:auth-login', 'turnstile:login']);
```

```php
// AuthController::login() — K-05
if (! $user || ! Hash::check($request->password, (string) $user->password)) {
    RateLimiter::hit('captcha:login:ip:'.$request->ip(), 900);
    if ($email !== '') {
        RateLimiter::hit('captcha:login:acct:'.sha1($email), 900);
    }
    Log::warning('Login gagal', [
        'email_hash' => sha1($email),   // hash, bukan email mentah
        'ip' => $request->ip(),
        'route' => $request->path(),
    ]);
    return $this->errorResponse('Email atau kata sandi salah.', 401);
}
```

**Cache key — mencegah pemakaian ulang token antar-aksi:**

```php
private function cacheKey(string $token, string $action): string
{
    return 'turnstile:v1:'.hash('sha256', $action.'|'.$token);
}
```

Tanpa `action` di dalam kunci, token yang sah untuk `register` akan menghasilkan
cache hit saat dipakai untuk `login` — mengubah token sekali pakai menjadi token
serbaguna selama 300 detik. Ini yang dicegah.

### 5.3 Android

| File | Fungsi |
|---|---|
| `TurnstileBridge.kt` | Jembatan JS — **tepat 2 method** (`onSuccess`, `onError`), tanpa Context/ViewModel |
| `TurnstileWebView.kt` | WebView dengan pengamanan berlapis |

**Pengamanan WebView:**

```kotlin
settings.javaScriptEnabled = true      // wajib Turnstile
settings.domStorageEnabled = true      // Turnstile pakai localStorage
settings.allowFileAccess = false       // cegah baca file lokal
settings.allowContentAccess = false    // cegah akses content://
settings.javaScriptCanOpenWindowsAutomatically = false
settings.saveFormData = false
settings.savePassword = false
WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG)

override fun shouldOverrideUrlLoading(...) = request.url.host != allowedHost
```

**Penanganan khusus ngrok:**

ngrok free menampilkan halaman peringatan "You are about to visit…" untuk browser,
dan WebView adalah browser. Tanpa penanganan, yang tampil adalah halaman ngrok,
bukan widget.

```kotlin
if (ApiConfig.isNgrokHost(pageUrl)) {
    loadUrl(pageUrl, mapOf("ngrok-skip-browser-warning" to "true"))
} else {
    loadUrl(pageUrl)
}
```

**Perbaikan K-07 (kebocoran token ke logcat):**

```kotlin
private fun provideLoggingInterceptor(): HttpLoggingInterceptor {
    return if (!BuildConfig.DEBUG) {
        HttpLoggingInterceptor().apply { level = HttpLoggingInterceptor.Level.NONE }
    } else {
        HttpLoggingInterceptor { message ->
            Log.d("PinjamInHTTP", sanitizeLogMessage(message))
        }.apply { level = HttpLoggingInterceptor.Level.BODY }
    }
}
```

### 5.4 Web Staff

| File | Fungsi |
|---|---|
| `useTurnstile.ts` | Pemuat `api.js` (lazy, sekali) + render/reset |
| `TurnstileWidget.vue` | Komponen widget, membaca `/api/config/public` |

**Pendekatan:** sitekey diambil **runtime** dari backend, bukan dari `VITE_*`.
Keuntungan: satu sumber kebenaran, rotasi kunci tanpa rebuild frontend, dan kill
switch bekerja tanpa deploy frontend.

---

## BAB VI — Hasil Pengujian

### 6.1 Pengujian Otomatis Backend

```
php artisan test --filter="TurnstileTest|AuthTest"
→ 30 passed (90 assertions)
```

| Kategori | Jumlah | Contoh |
|---|---|---|
| Token valid | 2 | registrasi sukses, login sukses |
| Token tidak ada | 2 | `422 captcha_required` |
| Token invalid/expired/duplikat | 3 | `422 captcha_invalid` |
| Hostname/action tidak cocok | 2 | `422 mismatch` |
| Cloudflare timeout / 5xx | 2 | `503`, **tidak ada data terbuat** |
| Secret key salah | 1 | `503 captcha_unavailable` |
| Enforcement mati | 1 | lolos tanpa token |
| Alias `/member/*` terlindungi | 1 | membuktikan K-01 tertutup |
| Rate limit `/member/register` | 1 | `429` muncul |
| Rate limit `/staff/login` | 1 | `429` muncul |
| Login kondisional + reset counter | 1 | tidak mengganggu pengguna normal |
| Callback Midtrans tidak tersentuh | 1 | tetap `403` dari signature |
| Config publik tanpa secret | 1 | dibuktikan by string search |
| Token tidak diteruskan ke controller | 1 | dibuktikan dari data DB |

### 6.2 Pengujian Nyata lewat HTTP

```
GET  /captcha?action=register
     → SITEKEY = "1x00000000000000000000AA" , ACTION = "register"     ✅

GET  /api/config/public
     → {"enabled":true,"sitekey":"1x...","actions":[...]}             ✅
       (tidak memuat secret)

POST /api/member/register   (tanpa token)
     → HTTP 422 {"code":"captcha_required"}                           ✅

POST /api/member/register   (dengan token)
     → HTTP 201   ← panggilan siteverify NYATA ke Cloudflare          ✅
```

### 6.3 Pengujian Build

```
npm run typecheck            → lolos        ✅
npm run build                → lolos        ✅
./gradlew :app:assembleDebug → SUCCESSFUL   ✅
```

### 6.4 Temuan Saat Pengujian

Saat enforcement dinyalakan, **4 tes `AuthTest` yang sudah ada menjadi gagal**
karena registrasi kini menuntut token. Ini justru **bukti** enforcement benar-benar
berlaku, bukan hanya konfigurasi. Diperbaiki dengan menetapkan
`TURNSTILE_ENFORCE=false` sebagai default di `phpunit.xml`; tes yang menguji CAPTCHA
menyalakannya sendiri.

---

## BAB VII — Kendala dan Penyelesaian

| # | Kendala | Penyelesaian |
|---|---|---|
| 1 | Turnstile tidak punya SDK Android | WebView + halaman host HTTPS |
| 2 | `file://` dan `loadDataWithBaseURL` tidak berfungsi | Halaman di-host Laravel, dimuat via HTTPS |
| 3 | ngrok menampilkan halaman peringatan di WebView | Kirim header `ngrok-skip-browser-warning` saat `loadUrl` |
| 4 | URL ngrok berubah setiap restart | Catat: `NGROK_BASE_URL` harus diperbarui & APK di-rebuild |
| 5 | Token berumur 300 detik & sekali pakai | Retry otomatis 1×, reset widget setelah submit |
| 6 | Fail-closed berisiko mematikan layanan | Kill switch `TURNSTILE_ENFORCE=false`, pulih < 1 menit |

---

## BAB VIII — Kesimpulan

### 8.1 Kesimpulan

1. **CAPTCHA bukan solusi utama masalah keamanan sistem ini.** Celah terbesar
   adalah throttle yang bocor pada alias Android dan `/staff/login`, serta
   `trustProxies` yang tidak dikonfigurasi. Keduanya diperbaiki lebih dulu.

2. **Hanya 3 dari 22 aktivitas yang membutuhkan CAPTCHA.** Empat baris hipotesis
   awal gugur setelah memeriksa kode, karena sudah terlindungi autentikasi,
   deduplikasi, atau gerbang keanggotaan.

3. **CAPTCHA melengkapi, bukan menggantikan** rate limiting, validasi, dan
   otorisasi. Saat Cloudflare tidak tersedia, rate limiting tetap bekerja.

4. **Android menyerap porsi terbesar biaya integrasi** karena harus memperkenalkan
   WebView, jembatan JavaScript, dan siklus hidup baru ke aplikasi yang belum
   pernah memilikinya.

5. **Rancangan berhasil diimplementasikan dan diverifikasi** dengan 30 tes otomatis
   serta pengujian HTTP nyata terhadap Cloudflare.

### 8.2 Saran Pengembangan

| # | Saran | Prioritas |
|---|---|---|
| 1 | Kuota email OTP harian per alamat (menutup K-03) | Tinggi |
| 2 | Tetapkan masa berlaku token Sanctum (saat ini `null` = selamanya) | Tinggi |
| 3 | Pindahkan `NGROK_BASE_URL` ke `BuildConfig` per varian build | Sedang |
| 4 | Batasi `usesCleartextTraffic` hanya untuk host development | Sedang |
| 5 | Tambahkan CSP pada web staff | Sedang |
| 6 | Batas laporan terbuka per pelapor untuk fitur sosial | Rendah |

---

## LAMPIRAN A — Cara Menjalankan dan Mendemokan

### A.1 Prasyarat

- PHP 8.2+, Node.js, Android Studio / SDK
- ngrok (opsional)
- Database MySQL sudah ter-setup

### A.2 Langkah

```bash
# 1. Backend
cd backend-laravel
php artisan serve --host=0.0.0.0 --port=8000

# 2. (Opsional) ngrok untuk HP fisik
ngrok http 8000
# → salin URL ke ApiConfig.kt:35 (NGROK_BASE_URL), lalu rebuild APK

# 3. Web staff
cd web-staff-vite
npm run dev
```

### A.3 Skenario Demo yang Disarankan

| # | Skenario | Yang ditunjukkan |
|---|---|---|
| 1 | Buka `http://127.0.0.1:8000/captcha` | Widget Turnstile tampil |
| 2 | Buka `localhost:5173/login` | Widget di atas tombol Masuk |
| 3 | Registrasi dari Android | Widget muncul di form registrasi |
| 4 | Login 1× dengan password benar | **Tidak ada** CAPTCHA (mode kondisional) |
| 5 | Login 3× dengan password salah, lalu benar | CAPTCHA diminta |
| 6 | Matikan `TURNSTILE_ENFORCE` | Widget hilang, aplikasi normal |
| 7 | Tunjukkan hasil `php artisan test` | 30 tes lulus |

### A.4 Konfigurasi Lokal (test keys resmi Cloudflare)

```dotenv
# backend-laravel/.env
TURNSTILE_ENFORCE=true
TURNSTILE_SITEKEY=1x00000000000000000000AA
TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA
TURNSTILE_EXPECTED_HOSTNAMES=
```

> Test keys berlaku di **semua domain** termasuk `localhost`, `127.0.0.1`,
> `10.0.2.2`, dan domain ngrok — tidak perlu membuat widget di Cloudflare Dashboard.
>
> Untuk menguji jalur penolakan, ganti sementara:
> `TURNSTILE_SITEKEY=2x00000000000000000000AB` dan
> `TURNSTILE_SECRET_KEY=2x0000000000000000000000000000000AA`.

---

## LAMPIRAN B — Daftar File

### Backend Laravel

```
app/Services/TurnstileVerifier.php                    (baru)
app/Http/Middleware/EnsureTurnstile.php               (baru)
app/Http/Controllers/Api/ApplicationConfigController.php (baru)
resources/views/captcha.blade.php                     (baru)
tests/Feature/TurnstileTest.php                       (baru)
bootstrap/app.php                                     (diubah)
config/services.php                                   (diubah)
routes/api.php                                        (diubah)
routes/web.php                                        (diubah)
app/Http/Controllers/Api/AuthController.php           (diubah)
phpunit.xml                                           (diubah)
.env / .env.example                                   (diubah)
```

### Android

```
ui/components/TurnstileBridge.kt                      (baru)
ui/components/TurnstileWebView.kt                     (baru)
data/remote/ApiConfig.kt                              (diubah)
data/remote/response/ApiResponse.kt                   (diubah)
data/repository/AuthRepository.kt                     (diubah)
ui/viewmodel/AuthViewModel.kt                         (diubah)
ui/screens/login/LoginScreen.kt                       (diubah)
ui/screens/register/RegisterScreen.kt                 (diubah)
app/build.gradle.kts                                  (diubah)
```

### Web Staff

```
src/composables/useTurnstile.ts                       (baru)
src/components/common/TurnstileWidget.vue             (baru)
src/components/common/index.ts                         (diubah)
src/views/LoginView.vue                                (diubah)
src/services/authService.ts                            (diubah)
src/stores/auth.ts                                     (diubah)
```

---

## LAMPIRAN C — Referensi

1. Cloudflare Turnstile — Dokumentasi resmi: <https://developers.cloudflare.com/turnstile/>
2. Implementasi mobile: <https://developers.cloudflare.com/turnstile/get-started/mobile-implementation/>
3. Validasi sisi server: <https://developers.cloudflare.com/turnstile/get-started/server-side-validation/>
4. Test keys: <https://developers.cloudflare.com/turnstile/troubleshooting/testing/>
5. Laravel 12 — HTTP Client & Middleware
6. Android — `WebView` dan `JavascriptInterface`

## LAMPIRAN D — Dokumen Pendukung

Dokumentasi rinci tersedia di `docs/architecture/cloudflare-turnstile/`:

| Dokumen | Isi |
|---|---|
| `README.md` | Indeks + jawaban 18 pertanyaan |
| `01-current-state-audit.md` | Audit lengkap dengan bukti `path:baris` |
| `02-real-world-threat-analysis.md` | 6 skenario ancaman format sebab-akibat |
| `03-architecture.md` | Arsitektur + diagram |
| `04-endpoint-mapping.md` | Matriks 22 aktivitas |
| `05-cloudflare-dashboard-setup.md` | Panduan dashboard (untuk produksi) |
| `06-backend-integration.md` | Detail backend |
| `07-android-integration.md` | Detail Android |
| `08-staff-web-integration.md` | Detail web staff |
| `09-security-and-risk-policy.md` | Kebijakan keamanan |
| `10-failure-and-recovery.md` | Runbook kegagalan |
| `11-privacy-and-data-handling.md` | Privasi & UU PDP |
| `12-testing-and-qa.md` | Rencana uji lengkap |
| `13-implementation-roadmap.md` | Roadmap Fase 0–9 |
| `14-decision-checklist.md` | Keputusan & koreksi |
| `IMPLEMENTATION-STATUS.md` | **Status implementasi nyata** |
| `PINJAMIN-TURNSTILE-AUDIT-BUNDLE.md` | Seluruh dokumen dalam satu file |
