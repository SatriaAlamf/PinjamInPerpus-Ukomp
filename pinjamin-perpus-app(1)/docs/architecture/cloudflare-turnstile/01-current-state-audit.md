# 01 — Current State Audit

> **Status: AUDIT ONLY.** No source code, migration, dependency, config, or database
> change was made to produce this document. Everything below is read-only observation.

Tanggal audit: 2026-12-01
Cakupan: `backend-laravel/`, `mobileandroid/`, `web-staff-vite/`

---

## 0. Legenda bukti

| Label | Arti |
|---|---|
| **FAKTA-KODE** | Dibaca langsung dari source code |
| **FAKTA-KONFIG** | Dibaca dari file konfigurasi/environment |
| **UJI** | Hasil eksekusi perintah (grep/npm test/artisan) |
| **ASUMSI** | Belum terbukti, perlu dikonfirmasi Anda |
| **REKOMENDASI** | Usulan, belum diputuskan |
| **KEPUTUSAN** | Menunggu persetujuan Anda |

---

## 1. Inventaris platform

| Platform | Stack aktual | Bukti |
|---|---|---|
| Backend API | Laravel `^12.0`, PHP `^8.2`, Sanctum Bearer token, MySQL, `CACHE_STORE=database` | `backend-laravel/composer.json`, `backend-laravel/.env.example:40` |
| Android | Kotlin, Jetpack Compose, minSdk 26 / targetSdk 36, Retrofit + Gson + OkHttp, DataStore, Firebase FCM, ML Kit barcode, CameraX | `mobileandroid/app/build.gradle.kts:14-15,45-88` |
| Web staff | Vue 3.5 + Vite (`rolldown-vite@7.2.5`) + TypeScript + Pinia + axios + TailwindCSS 3 | `web-staff-vite/package.json` |

**FAKTA-KODE:** `grep -rn "turnstile|captcha|recaptcha"` pada ketiga proyek = **nihil**.
Belum ada CAPTCHA apa pun di sistem.

⚠️ **Catatan:** `docs/turnstile-captcha/README.md` sudah ada dan mendeskripsikan rancangan
awal. Dokumen di folder ini (`docs/architecture/cloudflare-turnstile/`) adalah audit ulang
yang lebih dalam dan **menggantikan** asumsi di rancangan awal tersebut. Lihat
[14-decision-checklist.md](./14-decision-checklist.md) §6 (Konsolidasi).

---

## 2. Kondisi autentikasi backend

### 2.1 Tiga namespace autentikasi paralel

**FAKTA-KODE** — `backend-laravel/routes/api.php` mengekspos **tiga** jalur untuk
operasi autentikasi yang **sama**, semuanya menuju `AuthController` yang sama:

| Namespace | Baris | Throttle? |
|---|---|---|
| `POST /api/auth/register` | 105 | ✅ `throttle:auth-register` |
| `POST /api/auth/verify-email` | 106 | ✅ `throttle:auth-otp` |
| `POST /api/auth/resend-verification` | 107 | ✅ `throttle:auth-otp` |
| `POST /api/auth/login` | 108 | ✅ `throttle:auth-login` |
| `POST /api/auth/google` | 109 | ✅ `throttle:auth-login` |
| `POST /api/auth/forgot-password` | 110 | ✅ `throttle:auth-otp` |
| `POST /api/auth/verify-reset-otp` | 111 | ✅ `throttle:auth-otp` |
| `POST /api/auth/reset-password` | 112 | ✅ `throttle:auth-otp` |
| **`POST /api/staff/login`** | **128** | ❌ **TIDAK ADA** |
| **`POST /api/member/register`** | **172** | ❌ **TIDAK ADA** |
| **`POST /api/member/verify-email`** | **173** | ❌ **TIDAK ADA** |
| **`POST /api/member/resend-verification`** | **174** | ❌ **TIDAK ADA** |
| **`POST /api/member/login`** | **175** | ❌ **TIDAK ADA** |
| **`POST /api/member/google`** | **176** | ❌ **TIDAK ADA** |
| **`POST /api/member/forgot-password`** | **177** | ❌ **TIDAK ADA** |
| **`POST /api/member/verify-reset-otp`** | **178** | ❌ **TIDAK ADA** |
| **`POST /api/member/reset-password`** | **179** | ❌ **TIDAK ADA** |

### 🔴 TEMUAN K-01 (kritis) — Throttle dapat dilewati total

**FAKTA-KODE:** Aplikasi Android memakai alias `/api/member/*`, bukan `/api/auth/*`.
Bukti: `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiService.kt:16,21,70,79,88,97,106`.

**Akibat nyata:** seluruh rate limiting autentikasi yang sudah ditulis rapi di
`AppServiceProvider` **tidak berlaku sama sekali** untuk trafik Android, karena setiap
endpoint punya kembaran tanpa throttle. Penyerang cukup memakai `/api/member/login`
alih-alih `/api/auth/login`.

Ini **bukan** masalah Turnstile. Ini bug keamanan yang harus diperbaiki **lebih dulu**,
dan ia mengubah prioritas seluruh blueprint: CAPTCHA di endpoint yang masih bocor
throttle-nya = menambal atap yang lantainya belum ada.

### 2.2 Definisi rate limiter

**FAKTA-KODE** — `backend-laravel/app/Providers/AppServiceProvider.php:33-49`:

```php
RateLimiter::for('auth-login', fn ($request) =>
    Limit::perMinute(5)->by($request->ip().'|'.strtolower(trim($request->email))));

RateLimiter::for('auth-register', fn ($request) =>
    Limit::perMinute(3)->by($request->ip()));

RateLimiter::for('auth-otp', fn ($request) =>
    Limit::perMinute(5)->by($request->ip().'|'.strtolower(trim($request->email))));

RateLimiter::for('social-follow', fn ($request) => [
    Limit::perMinute(5)->by($key),
    Limit::perHour(30)->by($key),
]);

RateLimiter::for('social-read', fn ($request) =>
    Limit::perMinute(120)->by($key));
```

Penilaian: struktur limiter **baik** (kombinasi IP + email, bukan IP saja). Masalahnya
adalah **jangkauannya**, bukan desainnya.

### 🔴 TEMUAN K-02 (kritis) — `$request->ip()` tidak dapat dipercaya di belakang proxy

**FAKTA-KODE:** `backend-laravel/bootstrap/app.php` hanya mendaftarkan alias middleware;
**tidak ada** `trustProxies` sama sekali.

**FAKTA-UJI:** `grep -rn "trustProxies\|TrustProxies\|trustHosts" app/ bootstrap/ config/` → **kosong**.

**FAKTA-KONFIG:** Base URL Android adalah ngrok:
`ApiConfig.kt:35` → `https://survival-unscathed-luridness.ngrok-free.dev`,
`USE_NGROK = true` (hardcoded, baris 36).

**Akibat nyata:** ketika backend diakses melalui ngrok (atau proxy hosting apa pun),
`$request->ip()` mengembalikan IP proxy, **bukan** IP pengguna. Konsekuensinya:

- Semua pengguna berbagi **satu bucket** untuk limiter berbasis IP
  (`auth-register`: 3/menit untuk **seluruh dunia**).
- Di sisi sebaliknya, penyerang dapat mengganti-ganti IP asal tanpa terlihat,
  jadi rate limit per-IP tidak mengunci apa pun.
- Log IP menjadi tidak berguna untuk investigasi.

**Konsekuensi untuk Turnstile:** Turnstile sendiri **tidak** bergantung pada IP kita
(Cloudflare melihat koneksi asli). Ini keunggulan nyata Turnstile dibanding rate
limiting di kondisi deploy saat ini. Namun Cloudflare juga mengirim `remoteip` opsional
pada siteverify — kita **tidak boleh** memakainya sampai `trustProxies` benar, karena
kita akan melaporkan IP yang salah ke Cloudflare.

### 2.3 Mekanisme OTP

**FAKTA-KODE** — `backend-laravel/app/Services/OtpService.php`:

| Aspek | Nilai aktual | Baris |
|---|---|---|
| Pembuatan kode | `random_int(100000, 999999)` — CSPRNG 6 digit | 26 |
| Penyimpanan | `hash_hmac('sha256', $otp, config('app.key'))` — **tidak** plaintext | 27 |
| Masa berlaku | 5 menit (`expires_at`) | 34 |
| Cooldown resend | 60 detik (`resend_available_at`) | 33 |
| Maks percobaan | 5 (`max_attempts`) | 32 |
| OTP lama saat generate | **dihanguskan** (`expires_at = now()`) | 19-23 |
| Perbandingan | `hash_equals()` — timing-safe | 102 |
| Setelah verifikasi | `verified_at` diisi, tidak bisa dipakai ulang | 128 |

**Penilaian: implementasi OTP ini solid.** Tidak ada celah kriptografis yang terlihat.
Turnstile **tidak boleh** mengubah alur ini.

### 🟠 TEMUAN K-03 (sedang) — Tidak ada batas pengiriman email per-alamat per-hari

**FAKTA-KODE:** `OtpService::generate()` (baris 14-46) hanya menegakkan cooldown **60 detik**.
Tidak ada penghitung harian. `otp_codes` (`database/migrations/2026_09_15_000001_...`)
tidak punya kolom penghitung harian.

**Akibat nyata:** 60 detik cooldown = maksimum **1.440 email/hari ke satu alamat**.
Dari sisi penyerang, ini adalah alat *email bombing* yang efisien terhadap satu korban.
Dari sisi biaya, ini adalah 1.440 panggilan provider email per alamat per hari.

**Penting:** Turnstile **tidak menyelesaikan** ini sendirian — CAPTCHA bisa diulang
secara manual. Yang menyelesaikan ini adalah **kuota harian per alamat email**.

### 2.4 Registrasi

**FAKTA-KODE** — `AuthController::register()` (baris 34-105):

1. Validasi `name`, `email` (`email:rfc`), `password` (min 8, `confirmed`).
2. Jika email sudah ada **dan sudah terverifikasi** → `422 Email sudah terdaftar`.
3. Jika pemilik email adalah akun **staf** → `422` (perlindungan anti-takeover, komentar kode menyebut "F-01").
4. Jika email sudah ada **tapi belum terverifikasi** → **menimpa `name` dan `password`** user yang ada (baris 76-84).
5. Buat user `role = 'guest'`, `status = 'active'`, `email_verified_at = null`.
6. Generate OTP `email_verification` + kirim email (baris 87-97).
7. Return `201 { requires_verification: true }`.

### 🟠 TEMUAN K-04 (sedang) — Registrasi ulang menimpa password akun belum-verifikasi

**FAKTA-KODE:** baris 76-84. Jika Budi mendaftar dengan `budi@x.com` tapi belum
memverifikasi email, **siapa pun** yang mengetahui alamat itu dapat mendaftar ulang
dan **mengganti password** akun tersebut sebelum Budi memverifikasi.

**Dampak:** perebutan akun pada jendela waktu sebelum verifikasi. Tidak langsung
berbahaya (email belum terverifikasi → tidak bisa login), tetapi menjadi berbahaya jika
dikombinasikan dengan percobaan tebak OTP 6 digit (maks 5 percobaan per kode, tapi kode
dapat diperbarui tiap 60 detik).

**Ini juga memperkuat argumen Turnstile di registrasi**, karena penyerang dapat
memakai endpoint registrasi sebagai "reset password gratis" untuk akun belum-verifikasi.

### 2.5 Login

**FAKTA-KODE** — `AuthController::login()` (baris 205-288):

1. Validasi `email`, `password`.
2. Fallback legacy: jika `User` tidak ada, cari di tabel `Member` lalu **buat** `User` (baris 213-229).
3. `Hash::check` gagal → `401 Email atau kata sandi salah.`
4. `status = blocked` → 403; `status = suspended` → 403.
5. **Gerbang staf:** `if ($request->is('api/staff/login') && ! $user->isAdmin())` → 403 (baris 250-253).
6. **Auto-kirim OTP** bila belum verifikasi & cooldown habis (baris 258-269).
7. `issueToken` → Sanctum `plainTextToken`; `last_login_at` diisi.

### 🟠 TEMUAN K-05 (sedang) — Login gagal tidak tercatat, tidak ada eskalasi bertingkat

**FAKTA-KODE:** Jalur gagal (baris 232-234) hanya `return $this->errorResponse(...)`.
Tidak ada `Log::warning`, tidak ada counter kegagalan, tidak ada `StaffActivityLog`.

**Dampak:** tidak ada sinyal untuk memicu CAPTCHA kondisional. Kita tidak bisa menjawab
"berapa kali IP ini gagal login dalam 10 menit terakhir?" karena datanya tidak ada.
Untuk menerapkan CAPTCHA kondisional, kita **harus** menambah counter kegagalan.

**Catatan penting terkait `StaffActivityLog`:** ada `StaffActivityLogController` dan
tabel activity log, tetapi dipakai untuk **audit aksi staf yang berhasil**, bukan
percobaan login gagal. Lihat `routes/api.php:162-163`.

### 2.6 Token & sesi

**FAKTA-KODE:**
- `config/sanctum.php:50` → `'expiration' => null` — **token tidak pernah kedaluwarsa**.
- `AuthController::issueToken()` (baris 625-639): maks 5 token per user, token tertua dihapus.
- Device name dari header `X-Device-Name` atau UA.
- Token disimpan klien di: Android DataStore (`AuthPreferences`), web staff `localStorage.auth_token`.

**Relevansi Turnstile:** token CAPTCHA bersifat *per-request*, sedangkan auth token
bersifat *long-lived*. Turnstile hanya menjaga **titik masuk**, bukan sesi. Setelah
token diterbitkan, Turnstile tidak lagi berperan. Ini penting agar ekspektasi benar:
**Turnstile tidak mengurangi risiko pencurian token.**

### 2.7 Pola service yang sudah ada (precedent arsitektur)

**FAKTA-KODE** — `backend-laravel/app/Services/GoogleTokenVerifier.php`:

```php
$clientId = config('services.google.client_id');
// 1) verifikasi kriptografis lokal, 2) fallback Http::timeout(8)->get(...)
return $claims; // atau null
```

Ini **persis** pola yang dibutuhkan Turnstile: kredensial dari `config()`,
panggilan HTTP keluar dengan timeout eksplisit, `Log::warning` saat gagal,
`?array` sebagai hasil. **REKOMENDASI: `TurnstileVerifier` harus mengikuti pola ini**,
bukan pola baru.

### 2.8 Middleware yang tersedia

**FAKTA-KODE** — `bootstrap/app.php` alias:

| Alias | Class | Fungsi |
|---|---|---|
| `staff-only` | `EnsureStaffOrAdmin` | `isAdmin()` + `status === 'active'` |
| `active-member` | `EnsureActiveMember` | resolusi ke model `Member` |
| `permission` | `EnsurePermission` | RBAC per-slug |
| `social-member` | `EnsureSocialMember` | status aktif + keanggotaan aktif |
| `social-enabled` | `EnsureSocialEnabled` | feature flag sosial |

Tidak ada middleware berbasis risiko/CAPTCHA. Akan ditambah 1 alias baru.

---

## 3. Kondisi autentikasi Android

### 3.1 Lapisan dan file

**FAKTA-KODE:**

```
data/remote/ApiConfig.kt        → Retrofit + OkHttp + auth interceptor
data/remote/ApiService.kt       → interface endpoint (Retrofit)
data/repository/AuthRepository.kt → 20+ fungsi auth, save token ke DataStore
ui/viewmodel/AuthViewModel.kt   → StateFlow (loading/error/success)
ui/screens/login/LoginScreen.kt
ui/screens/register/RegisterScreen.kt
ui/screens/auth/VerifyEmailScreen.kt
ui/screens/auth/ForgotPasswordScreen.kt
ui/screens/auth/VerifyResetOtpScreen.kt
ui/screens/auth/ResetPasswordScreen.kt
data/local/AuthPreferences.kt   → DataStore + EncryptedSharedPreferences
```

### 3.2 Alur tombol → Laravel (registrasi)

```
RegisterScreen.kt:409  Button(onClick = ... , enabled = !loading && isFormValid)
  → AuthViewModel.registerUser(name, email, password, confirm)     [AuthViewModel.kt:169]
    → AuthRepository.registerUser(...)                             [AuthRepository.kt:133]
      → ApiService.register(RegisterRequest)                       [ApiService.kt:21]
        → POST {base}/api/member/register   ← TANPA throttle (K-01)
          → AuthController::register()                             [AuthController:34]
            → OtpService::generate(...) → Mail::to(...)->send(...)
            → 201 { requires_verification: true }
  → _registerSuccess = true → onRegisterSuccess(email)             [RegisterScreen.kt:104]
    → navigasi ke VerifyEmailScreen
```

### 3.3 Titik perolehan token Turnstile yang tepat

**REKOMENDASI** berdasarkan alur di atas:

| Proses | Titik ambil token | Alasan |
|---|---|---|
| Registrasi | Sebelum `AuthViewModel.registerUser()` dipanggil | Nilai tertinggi; satu token per pendaftaran |
| Login | Sebelum `AuthViewModel.login()` **hanya bila** backend meminta (respons `captcha_required`) | Menghindari CAPTCHA di setiap login |
| Lupa password | Sebelum `AuthViewModel.forgotPassword()` bila backend meminta | Email-bombing vector |
| Resend OTP | Bila backend meminta (429 + `captcha_required`) | Setelah ambang kuota |
| Verifikasi OTP | **TIDAK** | Nilai CAPTCHA rendah, gesekan tinggi |
| Reset password | **TIDAK** | Sudah dijaga `reset_token` 15 menit |

### 3.4 🔴 TEMUAN K-06 (kritis) — Aplikasi belum pernah memakai WebView

**FAKTA-UJI:** `grep -rn "WebView\|WebViewClient\|JavascriptInterface\|addJavascriptInterface" mobileandroid/app/src --include=*.kt` → **kosong**.

**Fakta tambahan:**
- `app/build.gradle.kts` **tidak** memuat dependensi `androidx.webkit` maupun `WebView` apa pun.
- Tidak ada komponen reusable, tidak ada `AndroidView` wrapper WebView di seluruh `ui/`.

**Konsekuensi arsitektural yang harus Anda sadari:**

Cloudflare Turnstile **tidak memiliki SDK Android native**. Satu-satunya cara
menampilkannya di Android adalah melewati WebView. Artinya integrasi Turnstile di Android
**bukan** "tambah satu widget", melainkan:

1. Menambahkan komponen WebView pertama ke dalam aplikasi.
2. Menambahkan halaman HTML+JS yang di-host pada domain HTTPS.
3. Menambahkan jembatan JavaScript→Kotlin.
4. Menangani siklus hidup WebView (rotasi layar, back press, kematian proses).
5. Menangani kegagalan jaringan di dalam WebView **dan** di Compose secara terpisah.

**Ini biaya yang harus dibandingkan dengan manfaatnya**, bukan dianggap gratis.

### 3.5 Konfigurasi jaringan Android yang relevan

**FAKTA-KODE** — `app/src/main/AndroidManifest.xml`:
- `android:usesCleartextTraffic="true"` — seluruh trafik cleartext diizinkan.
- `android:networkSecurityConfig="@xml/network_security_config"`.

**FAKTA-KODE** — `res/xml/network_security_config.xml`:
```xml
<base-config cleartextTrafficPermitted="true">  <!-- fallback: SEMUA cleartext -->
```

**FAKTA-KODE** — `ApiConfig.kt:35-37`: base URL produksi masih **ngrok**, `USE_NGROK = true` hardcoded.

**Konsekuensi untuk Turnstile:**

| Isu | Dampak |
|---|---|
| `USE_NGROK = true` hardcoded | APK rilis akan menembak domain ngrok pengembang. Domain ngrok **berubah** setiap restart → hostname Turnstile yang terdaftar akan tidak cocok. |
| Cleartext diizinkan global | Halaman CAPTCHA **wajib** HTTPS; jangan pernah memuat `http://` untuk widget. |
| `ngrok-skip-browser-warning` header | Header ini hanya untuk OkHttp. **WebView tidak memakainya**, sehingga halaman CAPTCHA yang di-host di ngrok free tier akan menampilkan halaman peringatan ngrok, **bukan** widget Turnstile. Ini blocker nyata untuk pengembangan. |

### 3.6 🔴 TEMUAN K-07 (kritis) — Logging HTTP level BODY mencetak token auth

**FAKTA-KODE** — `ApiConfig.kt:90-93`:
```kotlin
val loggingInterceptor = HttpLoggingInterceptor().apply {
    level = HttpLoggingInterceptor.Level.BODY
}
```
Interceptor ini dipasang **tanpa kondisi `BuildConfig.DEBUG`** (baris 100).

**Dampak:** pada build rilis, body request/response — termasuk `token` Sanctum dan
`otp` — dapat masuk logcat dan, via crash reporter, ke pihak ketiga.

**Relevansi Turnstile:** token Turnstile juga akan tercetak di log jika tidak disaring.
**REKOMENDASI: perbaiki ini sebelum Turnstile**, dan tambahkan penyaringan
`cf-turnstile-response` pada logging.

### 3.7 State management yang tersedia

**FAKTA-KODE** — `AuthViewModel.kt` sudah memiliki StateFlow yang dapat dipakai ulang
untuk state CAPTCHA tanpa arsitektur baru:

```
loading, error, successMessage, registerSuccess,
verificationRequiredEmail, verifyEmailSuccess,
resetOtpRequiredEmail, resetToken, resetPasswordSuccess
```

Tidak ada `captchaToken`, `captchaRequired`, atau `captchaError`. Tambahan state
minimum: **2** (`captchaToken`, `captchaError`) + 1 flag (`captchaRequired`).

---

## 4. Kondisi web staff

### 4.1 Struktur

**FAKTA-KODE:**

```
web-staff-vite/src/services/api.ts       → instance axios + interceptor
web-staff-vite/src/services/authService.ts → authService.login()
web-staff-vite/src/stores/auth.ts        → useAuthStore (Pinia)
web-staff-vite/src/views/LoginView.vue   → form login
web-staff-vite/src/router/index.ts       → guard beforeEach
web-staff-vite/index.html                → tanpa CSP
```

### 4.2 Alur login staff

```
LoginView.vue:60   <form @submit.prevent="handleLogin">
  → handleLogin()                                  [LoginView.vue:22]
    → useAuthStore().login(email, password)        [stores/auth.ts:~55]
      → authService.login({ email, password })     [authService.ts:26]
        → api.post('/staff/login', credentials)    ← TANPA throttle (K-01)
          → AuthController::login()
            → is('api/staff/login') && !isAdmin() → 403 bila bukan staf
            → 200 { token, user, access }
      → localStorage: auth_token, user, staff_access
```

### 4.3 🔴 TEMUAN K-08 (tinggi) — `/staff/login` tanpa throttle sama sekali

**FAKTA-KODE:** `routes/api.php:128` — `Route::post('/login', [AuthController::class, 'login']);`
tanpa middleware apa pun. Ini satu-satunya endpoint yang memberi akses ke seluruh
dashboard staf, RBAC, keuangan denda, dan data anggota.

**Dampak:** brute force tak terbatas terhadap akun staf/admin. Ini adalah aset
paling bernilai di sistem.

**REKOMENDASI:** ini **harus** diperbaiki lebih dulu daripada Turnstile, dan hasilnya
lebih besar. Turnstile **melengkapi**, bukan menggantikan.

### 4.4 Kondisi teknis lain

| Aspek | Kondisi | Bukti |
|---|---|---|
| CSP | **Tidak ada** | `grep -rn "Content-Security-Policy" index.html vite.config.* src/` → kosong |
| Base URL | `VITE_API_URL=http://127.0.0.1:8000/api` | `web-staff-vite/.env` |
| Timeout axios | 30.000 ms | `api.ts:9` |
| Token storage | `localStorage` | `authService.ts:30` |
| 401 handling | Hapus token + redirect `/login` | `api.ts:35-39` |
| 403 handling | Hanya `must_change_password` yang redirect | `api.ts:47-56` |
| Submit dobel | Dicegah via `:disabled="authStore.loading"` | `LoginView.vue:107-108` |
| Widget container | Belum ada slot di form | `LoginView.vue:60-112` |

**Konsekuensi untuk Turnstile:**
- **Tanpa CSP**, menambahkan `script-src https://challenges.cloudflare.com` tidak
  menimbulkan konflik. **REKOMENDASI:** tambahkan CSP **sekalian** saat integrasi,
  karena itu saat termurah untuk melakukannya.
- `VITE_*` **ter-bundle ke browser**. Secret key **tidak boleh** masuk `.env` Vite. Hanya
  sitekey.
- Form sudah punya pola `:disabled="loading"` → tombol submit aman dari klik ganda,
  tetapi **belum** aman dari token kedaluwarsa (300 detik) bila staff membuka tab lama.

---

## 5. Endpoint publik & permukaan serangan

**FAKTA-KODE** — endpoint tanpa autentikasi di `routes/api.php`:

| Method | Path | Menulis data? | Mengirim email? | Proses berat? | Baris |
|---|---|---|---|---|---|
| GET | `/library-info`, `/borrowing-rules`, `/membership-types` | ❌ | ❌ | ❌ | 74-76 |
| GET | `/banners/active`, `/categories*`, `/books*` | ❌ | ❌ | ❌ | 82-94 |
| POST | `/books/find-by-qr` | ❌ | ❌ | ringan | 95 |
| POST | `/payments/midtrans/webhook` | ✅ | ✅ (notifikasi) | sedang | 98 |
| POST | `/auth/*` (8 rute) | ✅ | ✅ | sedang | 105-112 |
| POST | `/staff/login` | ❌ | ✅ (via OTP) | sedang | 128 |
| POST | `/member/*` (8 rute) | ✅ | ✅ | sedang | 172-179 |
| GET | `/health` | ❌ | ❌ | ❌ | 787 |

**FAKTA-KODE** — Midtrans webhook **sudah** memverifikasi `signature_key` SHA-512
(`PaymentWebhookController.php:16-37`, `Log::warning('Invalid Midtrans signature')`,
`403 Invalid signature`).

**Konsekuensi:** webhook pembayaran **tidak** membutuhkan CAPTCHA — ia diautentikasi oleh
tanda tangan kriptografis Midtrans. Menambahkan Turnstile di sini akan **merusak**
pembayaran.

### 5.1 Jumlah endpoint POST

**FAKTA-UJI:** `grep -c "Route::post" routes/api.php` → **129**.
Dari 129 endpoint POST, **hanya 17** yang tanpa autentikasi. Dari 17 itu, **9**
adalah endpoint autentikasi yang relevan untuk CAPTCHA.

**Kesimpulan penting:** "aplikasi besar, jadi butuh CAPTCHA di mana-mana" adalah
kesimpulan yang salah. Permukaan serangan CAPTCHA-relevan sangat **sempit**:
**3–4 endpoint**.

---

## 6. Pengajuan keanggotaan (analisis khusus)

**FAKTA-KODE** — `MembershipApplicationController::apply()` (baris 32-102):

1. **Wajib `auth:sanctum`** — `routes/api.php:211` (`Route::prefix('membership')->middleware('auth:sanctum')`), juga `routes/api.php:187-189` di dalam grup `auth:sanctum`.
2. Akun staf ditolak (baris 40-42).
3. Anggota aktif ditolak (baris 44-48).
4. **Pengajuan `pending`/`under_review` yang sudah ada → ditolak** (baris 50-57).
5. Validasi NIK (16 digit, dinormalisasi), telepon `^(08|\+62)\d{8,12}$`, alamat min 10 karakter.
6. `membership_type_id` harus ada dan aktif.

### 🟢 TEMUAN K-09 — Pengajuan anggota sudah terlindungi cukup

**Kesimpulan audit:** endpoint pengajuan keanggotaan **tidak membutuhkan Turnstile**.

Alasannya berbasis bukti, bukan preferensi:
- Penyerang **harus** memiliki akun terverifikasi (auth + OTP) untuk mencapai endpoint ini. Bot tidak bisa menembaknya secara anonim.
- Duplikasi sudah dicegah di level data (satu pengajuan aktif per user).
- Endpoint ini mengumpulkan **NIK** — data pribadi paling sensitif di sistem. Menambahkan
  pihak ketiga (Cloudflare) ke jalur ini **menambah** paparan data pribadi, bukan mengurangi.
- Beban nyata bagi staf adalah **verifikasi**, bukan volume mentah. Satu akun terverifikasi = satu pengajuan.

> **Ini mengubah hipotesis awal di brief Anda** ("Pengajuan anggota | Perlindungan
> berbasis risiko"). Audit menunjukkan tidak ada risiko yang belum tertutup.

**Risiko sisa yang jujur:** seorang penyerang yang membuat 100 akun terverifikasi
(butuh 100 kotak email) tetap bisa mengirim 100 pengajuan. CAPTCHA di registrasi
membuat ini lebih mahal, tetapi tidak mustahil. Mitigasi yang tepat adalah **kuota
pengajuan per akun** dan **penonaktifan akun bermasalah**, bukan CAPTCHA kedua.

---

## 7. Fitur sosial

**FAKTA-KODE** — semua penulisan sosial sudah di belakang `social-member` +
`throttle:social-follow` (5/menit, 30/jam):

| Aksi | Middleware | Baris |
|---|---|---|
| Komentar | `['social-member', 'throttle:social-follow']` | 637-638 |
| Balasan komentar | `['social-member', 'throttle:social-follow']` | 639-640 |
| Rating | `['social-member', 'throttle:social-follow']` | 632-633 |
| Laporan | `['social-member', 'throttle:social-follow']` | 728-730 |
| Follow | `throttle:social-follow` | 700-713 |
| Reading list | `['social-member', 'throttle:social-follow']` | 736-745 |

**`EnsureSocialMember`** (`app/Http/Middleware/EnsureSocialMember.php`) mensyaratkan
`status === 'active'` **dan** `hasActiveMembership()`.

### 🟢 TEMUAN K-10 — Fitur sosial tidak membutuhkan Turnstile

Pengguna harus anggota perpustakaan aktif (terverifikasi staf!) untuk menulis.
Ini adalah gerbang keanggotaan **manusia**, jauh lebih kuat daripada CAPTCHA mana pun.
Rate limiting 5/menit + 30/jam sudah tepat.

> **Ini mengubah hipotesis awal di brief Anda** ("Komentar | Kondisional", "Laporan | Kondisional").
> Audit menunjukkan keduanya **tidak perlu** CAPTCHA.

**Risiko sisa:** anggota sah yang menyalahgunakan akunnya sendiri untuk spam. CAPTCHA
tidak akan menghentikannya (manusia). Yang menghentikan: moderasi + sanksi
(`SocialRestriction`, `SocialAppeal` sudah ada di kode).

---

## 8. Ringkasan temuan

| ID | Tingkat | Temuan | Turnstile menyelesaikan? |
|---|---|---|---|
| K-01 | 🔴 Kritis | Alias `/api/member/*` dan `/api/staff/login` tanpa throttle | ❌ Tidak — perbaiki throttle |
| K-02 | 🔴 Kritis | `trustProxies` tidak dikonfigurasi → IP tak terpercaya di belakang proxy | ⚠️ Sebagian (Turnstile melihat IP asli) |
| K-03 | 🟠 Sedang | Tidak ada kuota email OTP per-alamat per-hari | ❌ Tidak — perlu kuota harian |
| K-04 | 🟠 Sedang | Registrasi ulang menimpa password akun belum-verifikasi | ⚠️ Sebagian |
| K-05 | 🟠 Sedang | Login gagal tidak dicatat → CAPTCHA kondisional tak mungkin tanpa counter | ➖ Prasyarat |
| K-06 | 🔴 Kritis | Belum ada WebView sama sekali di Android | ➖ Biaya integrasi |
| K-07 | 🔴 Kritis | `HttpLoggingInterceptor.Level.BODY` tanpa `BuildConfig.DEBUG` | ❌ Tidak — tapi penting |
| K-08 | 🔴 Tinggi | `/staff/login` tanpa throttle | ❌ Tidak |
| K-09 | 🟢 Info | Pengajuan anggota sudah cukup terlindungi | ➖ CAPTCHA tidak perlu |
| K-10 | 🟢 Info | Fitur sosial sudah terlindungi keanggotaan + throttle | ➖ CAPTCHA tidak perlu |

**Kesimpulan audit:** Turnstile memiliki nilai nyata, tetapi **hanya pada 3 titik**:
registrasi, pengiriman email OTP, dan login setelah kegagalan berulang. Pada 6 dari 9
baris di atas, perbaikan non-CAPTCHA memiliki dampak lebih besar.

---

## 9. Informasi yang belum diketahui (butuh konfirmasi Anda)

**ASUMSI yang belum terbukti — jangan diisi oleh AI:**

| # | Pertanyaan | Mengapa penting |
|---|---|---|
| 1 | Domain produksi backend API (mis. `api.pinjaminperpus.go.id`)? | Wajib untuk hostname widget Turnstile. **Tidak ditemukan** di repo — hanya ngrok dan `APP_URL=http://localhost`. |
| 2 | Domain produksi web staff? Apakah satu domain dengan API? | Menentukan jumlah hostname pada widget dan strategi CSP. |
| 3 | Target deploy Laravel (VPS? shared hosting? Forge? Docker?) | Menentukan apakah `trustProxies` perlu disetel (K-02) dan apakah ada LB/TLS terminator. |
| 4 | Provider email transaksional (SMTP? Resend? Postmark?) | `config/mail.php` tidak dibaca; `.env.example` tidak menunjukkan provider yang aktif. Menentukan urgensi K-03 (biaya). |
| 5 | Apakah ada lingkungan staging? | Menentukan jumlah widget Turnstile (dev/staging/prod). |
| 6 | Siapa pemegang akun Cloudflare? | Cloudflare Dashboard adalah pekerjaan manual Anda. |
| 7 | Apakah aplikasi Android sudah/telah dirilis ke Play Store? | Riwayat rilis menentukan apakah perubahan WebView bisa disosialisasikan bertahap. |

**Tidak ada satu pun nomor di atas yang boleh diisi dengan tebakan.** Blueprint ini
menandai setiap tempat yang bergantung padanya dengan `⟨BUTUH-INFO-n⟩`.
