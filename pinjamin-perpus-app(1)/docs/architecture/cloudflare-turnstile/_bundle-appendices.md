
---
---

# LAMPIRAN A — Tabel Klaim ↔ Bukti

Semua klaim faktual di bundle ini, dengan cara verifikasi. Untuk AI reviewer:
periksa setiap baris; laporkan yang tidak akurat sebagai temuan kategori A.

## A.1 Klaim tentang backend Laravel

| # | Klaim | Path:baris | Cara verifikasi | Diharapkan |
|---|---|---|---|---|
| A-01 | Laravel `^12.0`, PHP `^8.2` | `backend-laravel/composer.json` | `grep -E '"laravel/framework"\|"php"' composer.json` | `^12.0`, `^8.2` |
| A-02 | `routes/api.php` 792 baris | `routes/api.php` | `wc -l routes/api.php` | `792` |
| A-03 | 129 endpoint POST | `routes/api.php` | `grep -c "Route::post" routes/api.php` | `129` |
| A-04 | `/api/auth/register` punya `throttle:auth-register` | `routes/api.php:105` | `sed -n '105p'` | `->middleware('throttle:auth-register')` |
| A-05 | 8 route `/api/auth/*` auth punya throttle | `routes/api.php:105-112` | `sed -n '105,112p'` | 8 baris dengan `throttle:` |
| A-06 | **`/api/staff/login` TANPA throttle** | `routes/api.php:128` | `sed -n '128p'` | `Route::post('/login', [AuthController::class, 'login']);` |
| A-07 | **8 route `/api/member/*` auth TANPA throttle** | `routes/api.php:172-179` | `sed -n '172,179p'` | tidak ada `->middleware(...)` |
| A-08 | 3 RateLimiter: `auth-login`, `auth-register`, `auth-otp` | `app/Providers/AppServiceProvider.php:33-49` | `grep -n "RateLimiter::for" ` | 5 limiter (termasuk 2 sosial) |
| A-09 | `auth-login` = 5/menit by `ip\|email` | `AppServiceProvider.php:33-37` | `sed -n '33,37p'` | `Limit::perMinute(5)` |
| A-10 | `auth-register` = 3/menit by `ip` | `AppServiceProvider.php:39-41` | `sed -n '39,41p'` | `Limit::perMinute(3)` |
| A-11 | `social-follow` = 5/mnt + 30/jam | `AppServiceProvider.php:50-57` | `sed -n '50,57p'` | dua `Limit::` |
| A-12 | **`trustProxies` tidak dikonfigurasi** | `bootstrap/app.php` | `grep -rn "trustProxies" app bootstrap config` | kosong |
| A-13 | Alias middleware terdaftar di `bootstrap/app.php:15-24` | `bootstrap/app.php` | `sed -n '13,26p'` | 7 alias |
| A-14 | OTP: `random_int(100000, 999999)` | `app/Services/OtpService.php:26` | `sed -n '26p'` | `random_int` |
| A-15 | OTP: `hash_hmac('sha256', $otp, config('app.key'))` | `OtpService.php:27` | `sed -n '27p'` | HMAC |
| A-16 | OTP: berlaku 5 menit | `OtpService.php:34` | `sed -n '34p'` | `addMinutes(5)` |
| A-17 | OTP: cooldown resend 60 detik | `OtpService.php:33` | `sed -n '33p'` | `addSeconds(60)` |
| A-18 | OTP: maks 5 percobaan | `OtpService.php:32` | `sed -n '32p'` | `'max_attempts' => 5` |
| A-19 | OTP lama dihanguskan saat generate | `OtpService.php:19-23` | `sed -n '19,23p'` | `update(['expires_at' => now()])` |
| A-20 | `hash_equals()` dipakai (timing-safe) | `OtpService.php` | `grep -n "hash_equals"` | ada |
| A-21 | **Tidak ada kuota harian email** | `OtpService.php:14-46` | baca seluruh `generate()` | tidak ada penghitung harian |
| A-22 | Registrasi: email duplikat ditolak **hanya bila sudah verified** | `AuthController.php:57-59` | `sed -n '57,59p'` | `if ($existingUser && $existingUser->email_verified_at !== null)` |
| A-23 | Registrasi ulang menimpa password akun belum-verified | `AuthController.php:76-84` | `sed -n '76,84p'` | `$existingUser->update([... 'password' => Hash::make(...)])` |
| A-24 | Login gagal **tidak dicatat** | `AuthController.php:232-234` | `sed -n '232,234p'` | hanya `return $this->errorResponse(...)` |
| A-25 | `/staff/login` dijaga `isAdmin()` di dalam controller | `AuthController.php:250-253` | `sed -n '250,253p'` | `$request->is('api/staff/login') && ! $user->isAdmin()` |
| A-26 | Login auto-kirim OTP bila belum verified | `AuthController.php:258-269` | `sed -n '258,269p'` | `Mail::to($email)->send(...)` |
| A-27 | `forgotPassword` respons anti-enumerasi | `AuthController.php:389-392` | `sed -n '389,392p'` | respons 200 generik |
| A-28 | `verifyResetOtp` menerbitkan `reset_token` 64 char, 15 menit | `AuthController.php:449-465` | `sed -n '449,465p'` | `Str::random(64)`, `addMinutes(15)` |
| A-29 | `issueToken` maks 5 token per user | `AuthController.php:625-639` | `sed -n '625,639p'` | `count() >= 5` |
| A-30 | **Sanctum token tidak kedaluwarsa** | `config/sanctum.php:50` | `sed -n '50p'` | `'expiration' => null,` |
| A-31 | `GoogleTokenVerifier` pola: `config()`, `Http::timeout(8)`, `Log`, `?array` | `app/Services/GoogleTokenVerifier.php` | baca utuh | sesuai |
| A-32 | Android memakai `/api/member/*` | `ApiService.kt:16,21,70,79,88,97,106` | `grep -n "@POST" ApiService.kt` | 8 endpoint `member/` |
| A-33 | Pengajuan anggota wajib `auth:sanctum` | `routes/api.php:211`, `:187-189` | `sed -n '211p'` | `middleware('auth:sanctum')` |
| A-34 | Pengajuan tolak duplikat pending/under_review | `MembershipApplicationController.php:50-57` | `sed -n '50,57p'` | `whereIn('status', ['pending','under_review'])` |
| A-35 | Pengajuan mengumpulkan NIK | `MembershipApplicationController.php:71-95` | `sed -n '71,95p'` | `'nik' => MemberIdentity::nikRules(...)` |
| A-36 | `social-member` syarat `status==='active'` + `hasActiveMembership()` | `app/Http/Middleware/EnsureSocialMember.php` | baca utuh | sesuai |
| A-37 | Komentar/balasan/laporan/rating ber-`throttle:social-follow` | `routes/api.php:632-648,713-730` | `grep -n "social-follow"` | 12+ kemunculan |
| A-38 | Midtrans webhook verifikasi SHA-512 | `PaymentWebhookController.php:16-37` | `sed -n '16,37p'` | `signature_key`, `403` |
| A-39 | `CACHE_STORE=database` | `.env.example:40` | `grep CACHE_STORE` | `database` |
| A-40 | `.env.example:76-78` memuat kredensial Midtrans sandbox | `.env.example:76-78` | `sed -n '76,78p'` | `MIDTRANS_SERVER_KEY=Mid-server-...` |
| A-41 | Respons memakai trait `ApiResponse` (`success`/`message`/`data`) | `app/Traits/ApiResponse.php` | baca utuh | sesuai |
| A-42 | `tests/Feature/AuthTest.php` ada, 9 tes auth | `tests/Feature/AuthTest.php` | `grep -c "public function test_"` | 9 |

## A.2 Klaim tentang Android

| # | Klaim | Path:baris | Cara verifikasi | Diharapkan |
|---|---|---|---|---|
| B-01 | minSdk 26, targetSdk 36 | `app/build.gradle.kts:14-15` | `sed -n '14,15p'` | `minSdk = 26`, `targetSdk = 36` |
| B-02 | **Tidak ada WebView sama sekali** | `app/src` | `grep -rn "WebView\|JavascriptInterface" --include=*.kt` | kosong |
| B-03 | Tidak ada dependensi `androidx.webkit` | `app/build.gradle.kts` | `grep -i webkit` | kosong |
| B-04 | **`USE_NGROK = true` hardcoded** | `ApiConfig.kt:36` | `sed -n '34,37p'` | `private const val USE_NGROK = true` |
| B-05 | Base URL ngrok | `ApiConfig.kt:35` | `sed -n '35p'` | `https://survival-unscathed-luridness.ngrok-free.dev` |
| B-06 | Header `ngrok-skip-browser-warning` hanya di OkHttp | `ApiConfig.kt:75` | `grep -n "ngrok-skip"` | 1 kemunculan di interceptor |
| B-07 | **`HttpLoggingInterceptor.Level.BODY` tanpa `BuildConfig.DEBUG`** | `ApiConfig.kt:90-93` | `sed -n '88,102p'` | `Level.BODY` tanpa kondisi |
| B-08 | `usesCleartextTraffic="true"` | `AndroidManifest.xml` | `grep usesCleartext` | `true` |
| B-09 | `base-config cleartextTrafficPermitted="true"` | `res/xml/network_security_config.xml` | baca utuh | `true` |
| B-10 | Login body = `Map<String,String>` | `ApiService.kt:17` | `sed -n '16,19p'` | `@Body body: Map<String, String>` |
| B-11 | `AuthViewModel` punya 10 StateFlow | `ui/viewmodel/AuthViewModel.kt` | `grep -c "asStateFlow"` | ≥10 |
| B-12 | `AuthViewModel` **tidak** menyimpan state form | `AuthViewModel.kt` | baca utuh | hanya loading/error/success |
| B-13 | `parseErrorMessage` ada di repository | `AuthRepository.kt:567` | `sed -n '567p'` | fungsi ada |
| B-14 | Tidak ada `BuildConfig` import di `ApiConfig.kt` | `ApiConfig.kt` | `grep -n "BuildConfig"` | kosong |

## A.3 Klaim tentang web staff

| # | Klaim | Path:baris | Cara verifikasi | Diharapkan |
|---|---|---|---|---|
| C-01 | Vue 3.5 + Vite (rolldown) + TS + Pinia + axios | `package.json` | baca utuh | sesuai |
| C-02 | Base URL dari `VITE_API_URL` | `src/services/api.ts:4` | `sed -n '4p'` | `import.meta.env.VITE_API_URL` |
| C-03 | Timeout axios 30 000 ms | `src/services/api.ts:9` | `sed -n '9p'` | `timeout: 30000` |
| C-04 | Bearer token dari `localStorage.auth_token` | `src/services/api.ts:21-27` | `sed -n '18,29p'` | interceptor |
| C-05 | 401 → hapus token + redirect `/login` | `src/services/api.ts:35-39` | `sed -n '33,41p'` | sesuai |
| C-06 | `/staff/login` dipanggil dari authService | `src/services/authService.ts:26` | `grep -n "staff/login"` | ada |
| C-07 | Token disimpan di `localStorage` | `src/services/authService.ts:30` | `sed -n '28,36p'` | `localStorage.setItem('auth_token', ...)` |
| C-08 | Form login `@submit.prevent` | `src/views/LoginView.vue:60` | `sed -n '60p'` | sesuai |
| C-09 | Submit dobel dicegah `:disabled="authStore.loading"` | `LoginView.vue:107-108` | `sed -n '103,112p'` | sesuai |
| C-10 | **Tidak ada CSP** | `index.html`, `vite.config.ts`, `src/` | `grep -rn "Content-Security-Policy"` | kosong |
| C-11 | `VITE_API_URL=http://127.0.0.1:8000/api` | `.env` | baca utuh | sesuai |
| C-12 | Guard router `meta.requiresAuth` | `src/router/index.ts:253-267` | `sed -n '253,267p'` | `beforeEach` |

## A.4 Klaim tentang ketiadaan

Klaim "tidak ditemukan" — paling mudah salah. Verifikasi eksplisit:

| # | Klaim | Perintah | Diharapkan |
|---|---|---|---|
| D-01 | Tidak ada CAPTCHA apa pun | `grep -rni "turnstile\|captcha\|recaptcha" backend-laravel/app backend-laravel/routes mobileandroid/app/src web-staff-vite/src` | kosong |
| D-02 | Tidak ada WebView | `grep -rn "WebView" mobileandroid/app/src` | kosong |
| D-03 | Tidak ada `trustProxies` | `grep -rn "trustProxies" backend-laravel/app backend-laravel/bootstrap backend-laravel/config` | kosong |
| D-04 | Tidak ada CSP | `grep -rn "Content-Security-Policy" web-staff-vite/index.html web-staff-vite/vite.config.ts web-staff-vite/src` | kosong |
| D-05 | Tidak ada kuota harian OTP | `grep -rn "daily\|perDay\|send_count" backend-laravel/app/Services/OtpService.php` | kosong |
| D-06 | Tidak ada migrasi `turnstile*` | `ls backend-laravel/database/migrations \| grep -i turnstile` | kosong |

---
---

# LAMPIRAN B — 10 Klaim Paling Rapuh

Audit diri secara adversarial. Ini klaim yang **paling mungkin salah**, dengan cara
menyanggahnya. Untuk AI reviewer: prioritaskan memeriksa 10 ini.

| # | Klaim rapuh | Mengapa rapuh | Cara menyanggah |
|---|---|---|---|
| **F-01** | "Alias `/api/member/*` tanpa throttle" | Mungkin ada throttle global di `bootstrap/app.php` (`throttleApi()`) | ✅ **Sudah diverifikasi** — `throttleApi()` tidak dipanggil (C.3). Klaim **berdiri** |
| **F-02** | "`/api/staff/login` tanpa throttle" | idem F-01 | ✅ **Sudah diverifikasi** — klaim **berdiri** |
| **F-03** | "Tidak ada WebView" | Mungkin ada di `androidTest/` atau modul lain | `grep -rn "WebView" mobileandroid/ --include=*.kt --include=*.xml` |
| **F-04** | "`trustProxies` tidak dikonfigurasi" | Mungkin ada di `bootstrap/providers.php` atau package pihak ketiga | `grep -rn "trustProxy" backend-laravel/vendor/laravel/framework/src/Illuminate/Foundation/Configuration/Middleware.php` |
| **F-05** | "Pengajuan anggota aman karena dedup" | Dedup hanya mencegah **dua pengajuan aktif**, bukan puluhan akun → puluhan pengajuan | Baca ulang `MembershipApplicationController:50-57`; cek apakah ada batas historis |
| **F-06** | "Fitur sosial aman karena keanggotaan" | Mungkin ada jalur tulis sosial tanpa `social-member` | `grep -n "social-member" backend-laravel/routes/api.php` lalu bandingkan jumlah dengan semua `Route::post` sosial |
| **F-07** | "Fail-closed aman" | Penyerang dapat memicu kegagalan jaringan untuk memaksa `503` = DoS pada registrasi | Analisis: apakah 503 dapat dipicu dari luar tanpa kontrol server? |
| **F-08** | "Cache key dengan `action` mencegah replay" | Cloudflare sendiri sudah menolak token terpakai; tetapi bila cache hit terjadi **sebelum** panggilan Cloudflare, `action` adalah satu-satunya pembeda | Simulasikan: token `register` → request `login`. Cache key `hash("login\|token")` ≠ `hash("register\|token")` → miss → Cloudflare menolak. **Benar.** |
| **F-09** | "Android 36% dari usaha" | Estimasi, bukan fakta | Abaikan sebagai temuan; ini opini berlabel |
| **F-10** | "APK lama tetap berfungsi saat enforcement dimatikan" | Hanya bila **klien lama tidak mengirim token** dan server mengizinkan tanpa token | Baca `EnsureTurnstile` langkah 1: `if (!config(enabled)) return $next()` → **benar** |

## B.1 Cacat yang saya curigai pada rancangan sendiri

Bagian ini sengaja jujur. Bila Anda menemukan ini, itu **bukan** temuan baru —
tetapi konfirmasi bahwa audit bekerja.

| # | Kecurigaan | Status |
|---|---|---|
| **SC-01** | Cache key di dokumen 06 §3.2 **tidak** memuat `action`; hanya di dokumen 09 §4.1 | **Sudah dicatat** di 14 §6 (K-1). Dokumen 06 **salah**, dokumen 09 **benar** |
| **SC-02** | `otp_resend` kondisional di dokumen 03/04 vs "kuota harian cukup" di dokumen 01/02 | **Sudah dicatat** di 14 §6 (K-2). Belum final, bergantung D-10 |
| **SC-03** | `turnstile:login` muncul di tabel dokumen 04 tetapi tidak boleh aktif sampai Fase 7 | **Sudah dicatat** di 14 §6 (K-5) |
| **SC-04** | `TURNSTILE_EXPECTED_HOSTNAMES` kosong di dev berarti pemeriksaan hostname **dilewati** — ini melonggarkan keamanan secara diam-diam bila lupa diisi di produksi | ⚠️ **Belum ada mitigasi wajib.** Rekomendasi: gagalkan boot bila `APP_ENV=production` dan hostname kosong |
| **SC-05** | `EnsureTurnstile` memakai `RateLimiter::tooManyAttempts()` untuk pemicu risiko, tetapi `RateLimiter::hit()` dipanggil di controller (`AuthController`). Bila controller tidak dipanggil (mis. validasi gagal), counter tidak bertambah → pemicu tidak pernah aktif | ⚠️ **Perlu ditinjau.** Lihat catatan di bawah |
| **SC-06** | Rancangan tidak menjelaskan bagaimana `register` menangani kasus email sudah terdaftar **dan** token sudah terpakai → pengguna harus menyelesaikan CAPTCHA lagi untuk mendapat pesan "email sudah terdaftar". Gesekan ganda | ⚠️ **Belum dibahas** |
| **SC-07** | Android: `captchaRetried` adalah variabel di ViewModel yang **tidak** di-reset saat pengguna memulai registrasi baru → retry kedua kalinya akan langsung gagal | ⚠️ **Bug dalam rancangan.** Harus di-reset saat form dibuka |

### SC-04, SC-05, SC-06, SC-07 adalah celah audit yang saya temukan sendiri saat menyusun bundle ini. Dokumen asal belum memuatnya.

---
---

# LAMPIRAN C — Informasi yang Hilang (Tidak Boleh Dikarang)

## C.1 Placeholder `⟨BUTUH-INFO-n⟩` dan lokasinya

| Placeholder | Kebutuhan | Dipakai di | Mengapa kritis |
|---|---|---|---|
| `⟨BUTUH-INFO-1⟩` | Domain backend produksi | 03 §12, 05 §6.1, 07 §5, 11 §9, 13 §12 | Hostname widget Turnstile **wajib** domain nyata |
| `⟨BUTUH-INFO-2⟩` | Domain web staff + apakah satu domain dengan API | 03 §12, 05 §6 | Hostname widget staff + CSP `connect-src` |
| `⟨BUTUH-INFO-3⟩` | Target deploy Laravel (VPS/shared/Forge/Docker) | 03 §12, 06 §2, 13 §3 (T0-3) | Menentukan `trustProxies` (K-02) |
| `⟨BUTUH-INFO-4⟩` | Provider email transaksional | 02 §2, 07 §15 | Menentukan urgensi biaya K-03 |
| `⟨BUTUH-INFO-5⟩` | Apakah ada staging | 03 §12, 05 §5, 12 §7 | Jumlah widget (2 vs 3) |

## C.2 Yang **tidak** diperiksa dalam audit ini

Jujur tentang batasnya. Untuk AI reviewer: ini bukan "temuan", melainkan cakupan
yang belum disentuh.

| # | Tidak diperiksa | Mengapa | Risiko |
|---|---|---|---|
| 1 | `config/mail.php` | Tidak dibuka | Provider email tidak diketahui |
| 2 | `config/logging.php` | Tidak dibuka | Retensi log tidak terverifikasi |
| 3 | `config/auth.php` | Tidak dibuka | Guard tidak sepenuhnya dipetakan |
| 4 | `MemberAuthController.php` (utuh) | Hanya dilihat dari route | Mungkin ada endpoint auth tambahan |
| 5 | `bootstrap/providers.php` | Tidak dibuka | Mungkin ada registrasi middleware di tempat lain |
| 6 | Semua 129 route POST satu per satu | Hanya klasifikasi kasar | Mungkin ada endpoint publik berbahaya yang terlewat |
| 7 | `androidTest/` | Tidak diperiksa | Tes Android yang ada tidak diketahui |
| 8 | `dist/` (web staff) | Tidak diperiksa | Build lama mungkin memuat kode berbeda |
| 9 | Perilaku `CACHE_STORE=database` di bawah beban | Tidak diuji | Rate limiter per request = 1 query DB |
| 10 | ~~Apakah `throttleApi()` global aktif~~ | ✅ **Sudah diperiksa** (lihat C.3) | Tidak ada risiko tambahan |
| 11 | `.env` produksi (tidak ada akses) | — | `APP_ENV`, `APP_URL` produksi tidak diketahui |
| 12 | Apakah aplikasi Android sudah dirilis ke Play Store | Tidak ditemukan di repo | Menentukan strategi rollout |

## C.3 Verifikasi tandingan atas K-01 (sudah dijalankan)

Butir 10 di atas adalah **satu-satunya** alternatif yang dapat membatalkan K-01:
bila Laravel 12 memanggil `$middleware->throttleApi()` di `bootstrap/app.php`,
throttle global (default 60/menit per IP) akan aktif dan temuan K-01 melemah dari
"tanpa throttle sama sekali" menjadi "throttle global yang terlalu longgar untuk auth".

**Hasil verifikasi:**

```bash
$ grep -n "throttleApi" backend-laravel/bootstrap/app.php backend-laravel/app backend-laravel/config
# → kosong

$ sed -n '14,15p' backend-laravel/bootstrap/app.php
->withMiddleware(function (Middleware $middleware): void {
```

**Kesimpulan: `throttleApi()` TIDAK dipanggil.** Blok `withMiddleware` hanya
mendaftarkan 7 alias; tidak ada middleware global yang ditambahkan.

**K-01 tetap berlaku:** `POST /api/member/register`, `/api/member/login`,
`/api/member/forgot-password`, dan `POST /api/staff/login` benar-benar
**tanpa rate limiting apa pun**.

> Ini contoh verifikasi tandingan yang **seharusnya** dilakukan untuk setiap klaim
> negatif. AI reviewer dipersilakan mencari alternatif serupa untuk klaim negatif lain
> di Lampiran A.4 (D-01…D-06).

---
---

# LAMPIRAN D — Kartu Ringkas untuk Reviewer

Satu halaman, untuk orientasi cepat sebelum membaca 6 500 baris.

## D.1 Tiga klaim inti yang harus Anda uji lebih dulu

```
1. throttle bocor pada alias /api/member/* dan /api/staff/login
   → sed -n '105,112p;128p;170,180p' backend-laravel/routes/api.php
   → Cek juga: grep throttleApi backend-laravel/bootstrap/app.php

2. Android belum punya WebView
   → grep -rn "WebView" mobileandroid/app/src --include=*.kt

3. trustProxies tidak dikonfigurasi
   → grep -rn "trustProxies" backend-laravel/app backend-laravel/bootstrap backend-laravel/config
```

Bila **salah satu** dari tiga ini salah, kesimpulan blueprint berubah secara material.

## D.2 Keputusan yang paling layak dipertanyakan

| # | Keputusan | Argumen melawan | Bila Anda tidak setuju |
|---|---|---|---|
| 1 | Pengajuan anggota **tanpa** CAPTCHA | Penyerang dengan 100 akun tetap bisa 100 pengajuan | Tambahkan `turnstile:required` di `membership/apply` |
| 2 | Fitur sosial **tanpa** CAPTCHA | Anggota aktif bisa spam 30/jam | Turunkan `social-follow` ke 3/jam + deteksi duplikat |
| 3 | Android **memakai** CAPTCHA (36% usaha) | Opsi C (tanpa Android) menutup ~75% risiko dengan ~20% usaha | Pilih D-5 opsi C |
| 4 | **Fail-closed** | Cloudflare outage = registrasi/login mati total | Tambahkan bypass tervalidasi (ditolak di dokumen 10 §6) |
| 5 | `remoteip` **tidak** dikirim | Analitik Cloudflare kurang akurat | Perbaiki `trustProxies` dulu, lalu kirim |
| 6 | Fase 0 mendahului CAPTCHA | Menunda fitur yang diminta | Setujui urutan berbeda, tetapi terima risiko K-01 |

## D.3 Format laporan yang diharapkan dari Anda

```markdown
## Ringkasan
[Satu paragraf: apakah rancangan ini layak, dan apa satu perubahan terpenting]

## Temuan

### A. Salah fakta
| Klaim | Path:baris | Yang sebenarnya | Dampak pada rancangan |

### B. Celah audit
| # | Yang tidak diperiksa | Mengapa penting | Perintah untuk memeriksa |

### C. Kontradiksi
| Lokasi A | Lokasi B | Pertentangan | Mana yang harus berlaku |

### D. Risiko rancangan
| # | Keputusan | Skenario gagal nyata | Mitigasi |

## Verifikasi tiga klaim inti (D.1)
[Hasil aktual dari tiga perintah di atas]

## Jawaban 10 pertanyaan dari §0.4
[Ringkas per nomor]

## Satu perubahan terpenting yang saya sarankan
[Satu, bukan sepuluh]
```

## D.4 Statistik bundle

| Metrik | Nilai |
|---|---|
| Total dokumen | 14 bagian + 4 lampiran |
| Estimasi baris | ~6 800 |
| Temuan audit berlabel | 10 (K-01…K-10) |
| Skenario ancaman | 6 |
| Klaim dengan `path:baris` | 76 (Lampiran A) |
| Tes dirancang | 57 (25 backend, 16 Android, 16 web) |
| Keputusan menunggu | 18 (3 memblokir) |
| Diagram Mermaid | 13 |
| Perubahan source code | **0** |
