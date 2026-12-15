# Cloudflare Turnstile — Audit & Blueprint Integrasi

Folder ini berisi **audit repository**, **analisis ancaman berbasis kondisi nyata**, dan
**blueprint integrasi** Cloudflare Turnstile untuk PinjamIn Perpus.

> ## ✅ Status: FASE 0–7 SUDAH DIIMPLEMENTASIKAN · `TURNSTILE_ENFORCE=true` (lokal)
>
> **Lingkup: tugas lokal** — memakai **test keys resmi Cloudflare**, tidak perlu
> widget/domain/nameserver. CAPTCHA sudah **aktif** dan terverifikasi.
>
> Selesai: throttle (termasuk alias Android), logging aman, counter login,
> konfigurasi, `TurnstileVerifier`, middleware, `/captcha`, route, widget web staff,
> **Android WebView**, mode kondisional. Belum: kuota email harian (Fase 8).
>
> ➡️ **[IMPLEMENTATION-STATUS.md](./IMPLEMENTATION-STATUS.md)** — apa yang jadi, hasil tes,
> penyimpangan, dan langkah menjalankannya (termasuk catatan ngrok).

> ### 📦 Bundle audit tunggal
> Semua dokumen di bawah ini juga tersedia dalam **satu file** yang siap diaudit oleh
> AI lain: **`PINJAMIN-TURNSTILE-AUDIT-BUNDLE.md`** (~6 775 baris).
> File itu memuat 14 dokumen secara utuh **plus** instruksi audit, protokol
> verifikasi klaim, tabel 76 klaim ↔ bukti, 10 klaim paling rapuh, dan 7 kecurigaan
> terhadap rancangan sendiri (Lampiran B).
> Gunakan bundle bila ingin diaudit; gunakan folder ini bila ingin membaca per topik.

| Field | Nilai |
|---|---|
| Tanggal audit | 2026-12-01 |
| Backend | Laravel `^12.0`, PHP `^8.2`, Sanctum Bearer token, MySQL, `CACHE_STORE=database` |
| Android | Kotlin, Jetpack Compose, minSdk 26 / targetSdk 36, Retrofit + OkHttp + DataStore |
| Web staff | Vue 3.5 + Vite (rolldown) + TypeScript + Pinia + axios |
| CAPTCHA saat ini | **Tidak ada** (`grep -rn "turnstile\|captcha"` = nihil) |
| WebView di Android | **Tidak ada** (`grep -rn "WebView"` = nihil) |
| Migrasi database baru | **Tidak ada** yang wajib |
| Dependency baru | **Tidak ada** (Cloudflare via CDN/JS, WebView bagian dari framework) |
| File baru | 5 · File berubah: 11 |

---

## Ringkasan lima kalimat

Aplikasi **belum** punya CAPTCHA apa pun, tetapi celah terbesarnya **bukan** ketiadaan
CAPTCHA — melainkan bahwa semua alias `/api/member/*` yang dipakai aplikasi Android dan
`/api/staff/login` yang dipakai dashboard **tidak memiliki rate limiting sama sekali**,
sehingga throttle autentikasi yang sudah ditulis rapi tidak pernah berlaku. Audit
merekomendasikan **Fase 0** (perbaikan tanpa CAPTCHA) dikerjakan lebih dulu, baru
kemudian Turnstile dipasang di **tepat tiga titik** — registrasi, pengiriman email OTP,
dan login setelah kegagalan berulang — sementara 4 baris hipotesis awal di brief Anda
ternyata **tidak membutuhkan** CAPTCHA karena sudah terlindungi autentikasi, deduplikasi,
atau gerbang keanggotaan. Rancangan memakai **satu service** (`TurnstileVerifier`) dan
**satu middleware** (`turnstile:<action>`) di Laravel dengan Cloudflare Siteverify
sebagai satu-satunya sumber kebenaran; web staff memakai widget JavaScript resmi di
`LoginView.vue`, sedangkan Android harus memperkenalkan **WebView pertama** sejak
aplikasi ini dibuat dan memuat halaman host HTTPS milik domain backend. Karena itu
integrasi Android menyerap **± 36% dari total usaha**, dan dokumen ini jujur menyatakan
bahwa tanpa Android pun, ± 75% manfaat keamanan dapat dicapai dengan ± 45% usaha.

---

## Dokumen

| # | Dokumen | Isi |
|---|---|---|
| — | [README.md](./README.md) | Indeks, ringkasan, jawaban 18 pertanyaan |
| 01 | [current-state-audit.md](./01-current-state-audit.md) | Kondisi aktual dengan bukti path+baris; **10 temuan** (K-01…K-10) |
| 02 | [real-world-threat-analysis.md](./02-real-world-threat-analysis.md) | 6 skenario nyata, format sebab-akibat |
| 03 | [architecture.md](./03-architecture.md) | Prinsip, diagram Mermaid, kontrak API, pembagian kunci |
| 04 | [endpoint-mapping.md](./04-endpoint-mapping.md) | Matriks 22 aktivitas + peta alias + ambang kondisional |
| 05 | [cloudflare-dashboard-setup.md](./05-cloudflare-dashboard-setup.md) | Panduan manual Cloudflare langkah demi langkah |
| 06 | [backend-integration.md](./06-backend-integration.md) | `TurnstileVerifier`, `EnsureTurnstile`, halaman host, CSP |
| 07 | [android-integration.md](./07-android-integration.md) | WebView, jembatan JS, lifecycle, UX, risiko |
| 08 | [staff-web-integration.md](./08-staff-web-integration.md) | `useTurnstile`, `TurnstileWidget.vue`, CSP, kondisi gagal |
| 09 | [security-and-risk-policy.md](./09-security-and-risk-policy.md) | Prinsip, token sekali pakai, risiko sisa, log |
| 10 | [failure-and-recovery.md](./10-failure-and-recovery.md) | Matriks kegagalan, retry, runbook darurat, rollback |
| 11 | [privacy-and-data-handling.md](./11-privacy-and-data-handling.md) | Data ke Cloudflare, NIK, UU PDP, retensi |
| 12 | [testing-and-qa.md](./12-testing-and-qa.md) | Test keys resmi, 25 tes backend, 16 Android, 16 web |
| 13 | [implementation-roadmap.md](./13-implementation-roadmap.md) | Fase 0–9 dengan dependensi, risiko, DoD |
| 14 | [decision-checklist.md](./14-decision-checklist.md) | 18 keputusan + koreksi antar-dokumen |
| 15 | [IMPLEMENTATION-STATUS.md](./IMPLEMENTATION-STATUS.md) | **Status nyata implementasi**, hasil tes, penyimpangan, pekerjaan manual |

---

## Jawaban atas 18 pertanyaan Anda

### 1. Bagaimana kondisi keamanan autentikasi Android sekarang?

**Sebagian solid, dengan satu celah struktural yang serius.**

Yang **baik** (`app/Services/OtpService.php`): OTP 6 digit dari `random_int` (CSPRNG),
disimpan sebagai **HMAC-SHA256** dengan `app.key` (bukan plaintext), berlaku **5 menit**,
cooldown **60 detik**, maks **5 percobaan**, OTP lama **dihanguskan** saat kode baru dibuat,
perbandingan `hash_equals()` (timing-safe). Tidak ada celah kriptografis yang terlihat.

Yang **serius**:
- 🔴 **K-01:** Android memakai `ApiService.kt:16-106` → `/api/member/*`. Rute itu
  **tidak memiliki middleware throttle** (`routes/api.php:172-179`), padahal kembarannya
  `/api/auth/*` punya (`:105-112`). Seluruh rate limiting autentikasi **tidak berlaku**
  untuk Android.
- 🔴 **K-07:** `ApiConfig.kt:90-93` memasang `HttpLoggingInterceptor.Level.BODY`
  **tanpa** kondisi `BuildConfig.DEBUG` → token Sanctum dan kode OTP dapat tercetak
  di logcat pada build rilis.
- 🔴 **K-06:** belum ada WebView sama sekali — CAPTCHA memerlukan komponen baru.

### 2. Bagaimana kondisi autentikasi web staff?

Sederhana dan bersih secara struktur, tetapi **tanpa perlindungan brute force**.

- `LoginView.vue:60` → `authStore.login()` → `authService.login()` → `POST /api/staff/login`.
- 🔴 **K-08:** `routes/api.php:128` — `POST /api/staff/login` **tanpa middleware apa pun**.
  Ini endpoint yang memberi akses ke RBAC, keuangan denda, dan data pribadi anggota.
- Token disimpan di `localStorage.auth_token` (`authService.ts:30`), dikirim otomatis
  lewat interceptor (`api.ts:21-27`). 401 → hapus token + redirect (`api.ts:35-39`).
- Submit ganda sudah dicegah (`:disabled="authStore.loading"`).
- **Tidak ada CSP** (`grep` = kosong) dan `config/sanctum.php:50` → token **tidak pernah
  kedaluwarsa**.

### 3. Bagaimana mekanisme autentikasi Laravel?

**Sanctum personal access token (Bearer), bukan sesi SPA.**

- `AuthController::issueToken()` (baris 625-639) → `createToken()`, maks **5 token per user**
  (yang tertua dihapus), nama token dari header `X-Device-Name` atau User-Agent.
- `config/sanctum.php:50` → `expiration => null`.
- Tiga namespace paralel menuju controller yang sama: `/api/auth/*`, `/api/staff/login`,
  `/api/member/*`. Hanya yang pertama memakai throttle.
- Middleware tersedia: `staff-only` (`EnsureStaffOrAdmin` → `isAdmin()` + status aktif),
  `permission` (RBAC), `active-member`, `social-member`, `social-enabled`.
- Google Sign-In: `GoogleTokenVerifier` memverifikasi `id_token` secara kriptografis
  dengan fallback `tokeninfo` (batas waktu 8 detik).

### 4. Bagaimana mekanisme OTP saat ini?

| Aspek | Nilai | Bukti |
|---|---|---|
| Pembuatan | `random_int(100000, 999999)` | `OtpService.php:26` |
| Penyimpanan | `hash_hmac('sha256', $otp, config('app.key'))` | `:27` |
| Tabel | `otp_codes` (`email`, `purpose`, `otp_hash`, `attempts`, `resend_available_at`, `expires_at`, `verified_at`) | migration `2026_09_15_000001` |
| Masa berlaku | 5 menit | `:34` |
| Cooldown resend | 60 detik | `:33` |
| Maks percobaan | 5, lalu kode dihanguskan | `:32`, `:105-120` |
| Purpose | `email_verification`, `password_reset` | enum migrasi |
| **Kuota harian** | ❌ **tidak ada** | K-03 |
| Jalur kirim email | register, resend-verification, forgot-password, **dan login akun belum-verifikasi** | `AuthController:91,194,409,258-269` |

### 5. Endpoint mana yang benar-benar membutuhkan CAPTCHA?

**Hanya tiga**, dan hanya di kedua aliasnya (`/auth/*` **dan** `/member/*`):

| Endpoint | Mode |
|---|---|
| `POST /api/{auth,member}/register` | 🔴 **wajib** |
| `POST /api/{auth,member}/forgot-password` | 🟠 kondisional (≥3/jam/IP) |
| `POST /api/{auth,member}/login` + `POST /api/staff/login` | 🟠 kondisional (≥3 gagal/akun, ≥10/IP per 15 mnt) |

Opsional: `POST /api/{auth,member}/resend-verification` — tetapi **kuota harian email
lebih tepat** dan lebih sederhana (lihat D-10).

### 6. Endpoint mana yang cukup dilindungi rate limiting?

**Empat dari sembilan baris hipotesis Anda berubah** karena bukti kode:

| Aktivitas | Mengapa tidak perlu CAPTCHA |
|---|---|
| **Pengajuan anggota** ❗**diubah** | Wajib `auth:sanctum`; tolak staf; tolak anggota aktif; **tolak duplikat pending/under_review** (`MembershipApplicationController:32-57`). Mengumpulkan **NIK** → menambah pihak ketiga = menambah paparan. |
| **Komentar** ❗**diubah** | `EnsureSocialMember`: wajib `status==='active'` **dan** `hasActiveMembership()`. Penulisnya manusia terverifikasi staf. Plus 5/mnt + 30/jam. |
| **Balasan komentar** | idem — cukup rate limiting (sesuai hipotesis Anda) |
| **Laporan** ❗**diubah** | idem |
| **Verifikasi OTP** | Cukup 5 percobaan per kode; tidak mengirim email |
| **Callback Midtrans** | 🚫 **Dilarang keras** — sudah diautentikasi SHA-512; CAPTCHA akan mematikan pembayaran |

### 7. Bagaimana Turnstile bekerja pada Android WebView?

Tidak ada SDK native. Alurnya:

1. Laravel menyajikan halaman **HTTPS** `GET /captcha?action=register` (Blade) yang memuat
   `https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit`.
2. Compose menampilkan halaman itu di **`AndroidView` + WebView**.
3. Widget memberi token → halaman memanggil `window.TurnstileAndroid.onSuccess(token)`
   lewat `@JavascriptInterface`.
4. Kotlin menyimpan token di ViewModel dan mengirimkannya sebagai field
   `cf-turnstile-response` bersama POST biasa (Retrofit).

**Jembatan JS harus terbatas pada 2 method** (`onSuccess`, `onError`). Rancangan
lengkap: [07-android-integration.md](./07-android-integration.md) §4.

### 8. Apakah proyek membutuhkan halaman HTTPS khusus untuk Android?

**Ya — ini wajib, bukan opsional.**

`file:///android_asset/...` dan `loadDataWithBaseURL` **tidak berfungsi**, karena
Cloudflare memerlukan origin HTTPS nyata untuk memvalidasi hostname.

**Konsekuensi:** hostname yang harus didaftarkan di Cloudflare adalah **domain backend**
(`⟨BUTUH-INFO-1⟩`), **bukan** package name Android. `com.pinjaminperpus.mobile_android`
bukan hostname dan akan ditolak Cloudflare.

### 9. Bagaimana integrasi Vite?

Widget dirender langsung di origin web staff — **tidak perlu halaman host**.

- `src/composables/useTurnstile.ts` **(baru)** — memuat `api.js` sekali (lazy, saat
  halaman login dibuka), `render()`, `reset()`, `remove()`.
- `src/components/common/TurnstileWidget.vue` **(baru)** — `min-h-[65px]`, emit
  `verified`/`error`/`expired`.
- `LoginView.vue` — sisipkan satu baris komponen di atas `BaseButton`; tombol
  `:disabled` sampai token ada.
- `authService.login()` — tambah `'cf-turnstile-response'`.
- Sitekey dari `VITE_TURNSTILE_SITEKEY` (**hanya** sitekey; secret tidak boleh).

### 10. Bagaimana Laravel memvalidasi token?

Satu service, satu middleware — bukan logika di setiap controller.

`TurnstileVerifier::verify($token, $action, $remoteIp)`:
1. Cek cache verdict (`hash('sha256', $action.'|'.$token)`, TTL ≤ 300 s) → untuk retry
   jaringan yang sama.
2. `Http::asForm()->timeout(5)->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', [secret, response, idempotency_key])`.
3. Periksa `success`, lalu `hostname` terhadap `config('services.turnstile.expected_hostnames')`,
   lalu `action`.
4. Petakan `error-codes` → kode internal (`captcha_invalid`, dll).
5. Cache verdict **hanya bila sukses**; token **tidak pernah** disimpan atau di-log.

`EnsureTurnstile` (alias `turnstile:<action>`) memeriksa enforcement flag → mode →
keberadaan token → verifikasi → `$request->request->remove('cf-turnstile-response')`.

**Pola ini meniru `GoogleTokenVerifier` yang sudah ada** (config, `Http::timeout`, `Log`,
`?array`), sehingga tidak terasa asing di codebase.

### 11. Bagaimana pembagian Sitekey dan Secret Key?

| Kunci | Sifat | Lokasi | Git? |
|---|---|---|---|
| **Sitekey** | Publik | `backend-laravel/.env` → Blade `/captcha` + `GET /api/config/public` (Android); `VITE_TURNSTILE_SITEKEY` (staff web) | ✅ Boleh |
| **Secret Key** | Rahasia | **Hanya** `backend-laravel/.env` | ❌ **Tidak pernah** |

Aturan keras:
- **Tidak** di Android (APK dapat didekompilasi).
- **Tidak** di `VITE_*` (semua `VITE_*` masuk bundle browser).
- **Tidak** di log.
- Android sebaiknya menerima sitekey dari `GET /api/config/public` saat runtime, agar
  rotasi kunci tidak memerlukan rilis APK.

### 12. Apa saja konfigurasi manual yang harus saya lakukan di Cloudflare?

1. Buka <https://dash.cloudflare.com/?to=/:account/turnstile>.
2. **Development:** tidak membuat widget — pakai test keys resmi
   (`1x00000000000000000000AA` / `1x0000000000000000000000000000000AA`), yang berlaku
   di **semua domain termasuk ngrok**.
3. **Production:** buat **2 widget**, keduanya mode **Managed**:
   - `pinjamin-perpus-android-prod` → hostname = **domain backend** (`⟨BUTUH-INFO-1⟩`)
   - `pinjamin-perpus-staffweb-prod` → hostname = domain web staff (`⟨BUTUH-INFO-2⟩`)
4. Hostname ditulis **tanpa** `https://`, **tanpa** path, **tanpa** wildcard.
5. Salin sitekey → `.env` / `VITE_*` / endpoint config. Salin secret → **hanya** `.env`.
6. Isi `TURNSTILE_EXPECTED_HOSTNAMES` di produksi.
7. Uji: `GET /captcha` menampilkan widget; `php artisan tinker` memanggil verifier.

**Tidak perlu:** memindahkan nameserver, mengaktifkan CDN, atau Bot Management.

Panduan lengkap: [05-cloudflare-dashboard-setup.md](./05-cloudflare-dashboard-setup.md).

### 13. Apakah terdapat konflik dengan sistem autentikasi yang sekarang?

**Tidak ada konflik yang memaksa arsitektur diubah** — tetapi ada **empat interaksi**
yang harus ditangani hati-hati:

| # | Interaksi | Penanganan |
|---|---|---|
| 1 | `AuthController::register()` menerima field baru | Tambah `cf-turnstile-response` ke validasi; **tidak** mengubah alur OTP |
| 2 | `AuthController::login()` auto-kirim OTP untuk akun belum-verifikasi (baris 258-269) | Biarkan; cooldown tetap berlaku. Ini jalur kirim email keempat — perlu masuk hitungan kuota harian |
| 3 | `GoogleTokenVerifier` — login Google | **Jangan** pasangi CAPTCHA; `id_token` sudah kriptografis |
| 4 | `EnsureSocialMember` / `EnsureActiveMember` | Tidak terkait sama sekali |

Yang **tidak** berubah: `OtpService`, tabel `otp_codes`, sirkulasi, katalog, QR,
webhook Midtrans.

### 14. Apa risiko jika Cloudflare tidak tersedia?

**Fail-closed: operasi yang mewajibkan CAPTCHA berhenti (`503`).**

| Skenario | Dampak |
|---|---|
| Cloudflare down | Registrasi & login-kondisional berhenti. **Pengguna normal yang tidak memicu risiko tetap bisa login** (mode kondisional) |
| Cloudflare lambat (>5 s) | `503` setelah timeout |
| Jaringan server putus | `503` |
| **Secret key salah** | **Outage total** pada jalur autentikasi, bahkan bila Cloudflare sehat |

**Mengapa fail-closed, bukan fail-open:** dengan fail-open, penyerang dapat memperoleh
bypass CAPTCHA total hanya dengan menyebabkan kegagalan jaringan. Itu membuat CAPTCHA
tidak berguna.

**Mitigasi:** `TURNSTILE_ENFORCE=false` + `php artisan config:clear` → pulih < 1 menit,
**tanpa deploy dan tanpa rilis APK**. Alarm pada `invalid-input-secret`.
Runbook: [10-failure-and-recovery.md](./10-failure-and-recovery.md) §7.

### 15. Apa risiko jika pengguna mengalami masalah WebView?

| Risiko | Kemungkinan | Mitigasi |
|---|---|---|
| WebView terlalu usang (< Chrome 80) | Rendah (WebView diperbarui via Play Store) | `onReceivedError` → pesan jelas |
| WebView dinonaktifkan/di-`disable` | Sangat rendah | Deteksi via `PackageManager`, arahkan ke meja petugas |
| Memori bocor (WebView tidak `destroy()`) | Sedang bila salah implementasi | `DisposableEffect` wajib |
| Rotasi layar menghilangkan token | **Sedang** | Token di ViewModel, bukan `remember` |
| Jaringan perpustakaan memblokir `challenges.cloudflare.com` | **Sedang** | Uji dari jaringan itu **sebelum** aktivasi; allowlist firewall |
| ngrok free tier menampilkan peringatan, bukan widget | **Tinggi di dev** | `adb reverse` atau tunnel HTTPS (D-6) |
| Pengguna dengan pembaca layar | **Tinggi** | **Wajib** jalur alternatif: petugas mendaftarkan akun (**D-7**) |

**Risiko terbesar adalah yang terakhir**: WebView + JavaScript secara inheren buruk untuk
aksesibilitas. Tanpa jalur alternatif, sekelompok pengguna tidak bisa memakai layanan.

### 16. Bagaimana mencegah CAPTCHA mengganggu pengalaman pengguna?

| Teknik | Efek |
|---|---|
| **Mode Managed** | Pengunjung normal lolos **tanpa interaksi** |
| **Kondisional, bukan wajib** | Login pertama yang berhasil tidak pernah melihat CAPTCHA |
| **Tidak di verifikasi OTP** | Alur tersering setelah registrasi tetap mulus |
| **Tidak di pengajuan anggota** | Formulir NIK (terpanjang, paling sensitif) tidak tersentuh |
| **Tidak di fitur sosial** | Anggota aktif tidak pernah melihat CAPTCHA saat berinteraksi |
| **Widget inline, 96 dp** | Tidak ada layar/dialog terpisah |
| **Form tidak dikosongkan** | Hanya token yang di-reset, bukan input |
| **Retry otomatis 1×** | Token kedaluwarsa diperbaiki tanpa campur tangan pengguna |
| **Pesan Bahasa Indonesia spesifik** | "Periksa koneksi internet" ≠ "Password salah" |
| **Pendekatan "coba tanpa token dulu"** | APK lama tetap berfungsi saat enforcement dimatikan |

### 17. Bagaimana urutan implementasi yang paling aman?

**Fase 0 wajib lebih dulu** — mempertahankan urutan brief Anda berarti memasang CAPTCHA
di atas endpoint yang masih bocor throttle.

```
F0  Perbaikan tanpa CAPTCHA     : throttle alias, /staff/login, trustProxies, logging, counter
F1  Konfigurasi + kunci         : enabled=false, tidak mengubah perilaku
F2  Verifier + middleware + tes : belum dipasang di route mana pun
F3  Halaman host /captcha       : diuji di browser
F4  Pasang di route             : registrasi + OTP (JANGAN di produksi sebelum F5/F6)
F5  Web staff                   : membuka jalan aktivasi produksi bertahap
F6  Android WebView             : ± 36% usaha; uji di 2 perangkat fisik
F7  Mode kondisional            : berdasarkan data nyata
F8  Kuota email harian          : menutup K-03 (dapat dikerjakan paralel kapan saja)
F9  Produksi + pemantauan       : aktivasi bertahap, alarm, runbook
```

**Setiap fase dapat di-rollback sendiri** lewat `TURNSTILE_ENFORCE=false`.
Detail: [13-implementation-roadmap.md](./13-implementation-roadmap.md).

### 18. Apa saja keputusan yang masih harus saya tentukan?

**3 memblokir** (tidak ada default yang sah — tidak boleh dikarang):

| # | Keputusan | Mengapa blokir |
|---|---|---|
| **D-1** | Domain backend produksi `⟨BUTUH-INFO-1⟩` | Hostname widget wajib domain nyata |
| **D-2** | Domain web staff `⟨BUTUH-INFO-2⟩` + apakah satu domain dengan API | Hostname widget staff + CSP |
| **D-3** | Target deploy Laravel `⟨BUTUH-INFO-3⟩` | Menentukan konfigurasi `trustProxies` (K-02) |

**15 dapat memakai rekomendasi** — lihat
[14-decision-checklist.md](./14-decision-checklist.md) §2-4. Yang paling menentukan:

| # | Keputusan | Rekomendasi |
|---|---|---|
| **D-4** | Fase 0 lebih dulu? | ✅ Ya |
| **D-5** | Apakah Android ikut? | ✅ Ya, tetapi setelah F0 + F8 (atau opsi C jika waktu terbatas) |
| **D-7** | Jalur alternatif aksesibilitas? | ✅ Petugas mendaftarkan akun |
| **D-10** | `otp_resend` perlu CAPTCHA? | ✅ Tidak — kuota harian cukup |
| **D-16** | `sanctum.expiration` | ✅ 90 hari (**pekerjaan terpisah**) |

---

## Daftar file yang diperiksa

**Backend Laravel (14 file):**
```
backend-laravel/composer.json
backend-laravel/.env.example
backend-laravel/bootstrap/app.php
backend-laravel/routes/api.php                       (792 baris)
backend-laravel/routes/web.php
backend-laravel/config/cors.php
backend-laravel/config/sanctum.php
backend-laravel/config/services.php
backend-laravel/app/Providers/AppServiceProvider.php
backend-laravel/app/Http/Controllers/Api/AuthController.php          (683 baris)
backend-laravel/app/Http/Controllers/Api/MembershipApplicationController.php
backend-laravel/app/Http/Controllers/Api/PaymentWebhookController.php
backend-laravel/app/Services/OtpService.php                          (139 baris)
backend-laravel/app/Services/GoogleTokenVerifier.php
backend-laravel/app/Models/OtpCode.php
backend-laravel/app/Traits/ApiResponse.php
backend-laravel/app/Http/Middleware/EnsureSocialMember.php
backend-laravel/app/Http/Middleware/EnsureStaffOrAdmin.php
backend-laravel/database/migrations/2026_09_15_000001_create_otp_codes_table.php
backend-laravel/tests/Feature/AuthTest.php
```

**Android (7 file):**
```
mobileandroid/app/build.gradle.kts
mobileandroid/app/src/main/AndroidManifest.xml
mobileandroid/app/src/main/res/xml/network_security_config.xml
mobileandroid/app/src/main/java/.../data/remote/ApiConfig.kt
mobileandroid/app/src/main/java/.../data/remote/ApiService.kt
mobileandroid/app/src/main/java/.../data/repository/AuthRepository.kt
mobileandroid/app/src/main/java/.../ui/viewmodel/AuthViewModel.kt
mobileandroid/app/src/main/java/.../ui/screens/login/LoginScreen.kt
mobileandroid/app/src/main/java/.../ui/screens/register/RegisterScreen.kt
```

**Web staff (7 file):**
```
web-staff-vite/package.json
web-staff-vite/.env
web-staff-vite/index.html
web-staff-vite/vite.config.ts
web-staff-vite/src/services/api.ts
web-staff-vite/src/services/authService.ts
web-staff-vite/src/stores/auth.ts
web-staff-vite/src/views/LoginView.vue
web-staff-vite/src/router/index.ts
```

**Perintah audit yang dijalankan:** `ls`, `find`, `grep -rn` (12 pola),
`wc -l`, serta pembacaan `read` pada file-file di atas.

---

## Dokumen blueprint yang dibuat

**15 file** di `docs/architecture/cloudflare-turnstile/`:

```
README.md
01-current-state-audit.md
02-real-world-threat-analysis.md
03-architecture.md
04-endpoint-mapping.md
05-cloudflare-dashboard-setup.md
06-backend-integration.md
07-android-integration.md
08-staff-web-integration.md
09-security-and-risk-policy.md
10-failure-and-recovery.md
11-privacy-and-data-handling.md
12-testing-and-qa.md
13-implementation-roadmap.md
14-decision-checklist.md
```

---

## Yang sengaja TIDAK dilakukan

- ❌ Tidak memasang CAPTCHA di katalog, detail buku, profil, riwayat, QR, sirkulasi,
  atau webhook Midtrans.
- ❌ Tidak mengubah `OtpService` atau tabel `otp_codes`.
- ❌ Tidak menempatkan secret key di Android atau `VITE_*`.
- ❌ Tidak membuat sistem CAPTCHA sendiri.
- ❌ Tidak mengharuskan domain dipindahkan ke Cloudflare.
- ❌ Tidak membuat widget untuk development (test keys sudah cukup).
- ❌ Tidak mengarang domain, provider email, atau target deploy.

---

## Langkah berikutnya

1. Baca [14-decision-checklist.md](./14-decision-checklist.md) §1 dan isi **D-1, D-2, D-3**.
2. Nyatakan apakah Anda setuju **Fase 0** dikerjakan lebih dulu (D-4).
3. Untuk keputusan lain, "pakai semua rekomendasi" sudah cukup.

Setelah itu saya mulai dari Fase 0 — memperbaiki throttle yang bocor — karena itu
perbaikan dengan dampak terbesar dan risiko terkecil di seluruh rencana ini.
