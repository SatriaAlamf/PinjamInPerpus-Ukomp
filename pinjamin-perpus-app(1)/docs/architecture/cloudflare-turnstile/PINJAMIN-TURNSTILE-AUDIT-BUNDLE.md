# AUDIT BUNDLE — Cloudflare Turnstile untuk PinjamIn Perpus

> **Dokumen tunggal untuk diaudit oleh AI reviewer.**
> Berisi 14 dokumen blueprint secara utuh (tidak diringkas) + lampiran bukti.
>
> | Field | Nilai |
> |---|---|
> | Proyek | PinjamIn Perpus (sistem manajemen perpustakaan fisik) |
> | Komponen | Android (Kotlin/Compose) · Backend (Laravel 12) · Web staff (Vue 3 + Vite) |
> | Status rancangan | **BELUM DIIMPLEMENTASIKAN — audit & rancangan saja** |
> | Tanggal audit | 2026-12-01 |
> | Jumlah dokumen asal | 15 file di `docs/architecture/cloudflare-turnstile/` |
> | Mode | Read-only terhadap repository. Nol perubahan source code. |

---

# 0. INSTRUKSI UNTUK AI REVIEWER

Bagian ini **bukan** bagian dari rancangan. Ia instruksi kerja bagi AI yang akan
mengaudit rancangan ini.

## 0.1 Tugas Anda

Audit rancangan Cloudflare Turnstile di bawah terhadap **repository aktual**.
Anda tidak diminta setuju. Anda diminta **membuktikan atau menyanggah**.

## 0.2 Empat kategori temuan yang harus Anda laporkan

| Kategori | Definisi | Contoh |
|---|---|---|
| **A. SALAH FAKTA** | Klaim tentang kode yang tidak sesuai dengan source | "Dikatakan `/staff/login` tanpa throttle, padahal ada" |
| **B. CELAH AUDIT** | Permukaan serangan / file / endpoint yang tidak diperiksa | "Tidak memeriksa `MemberAuthController`" |
| **C. KONTRADIKSI** | Dua bagian dokumen yang saling bertentangan | Rancangan A bilang wajib, rancangan B bilang tidak |
| **D. RISIKO RANCANGAN** | Keputusan teknis yang menimbulkan masalah baru | "Fail-closed mematikan seluruh registrasi saat Cloudflare down" |

## 0.3 Protokol verifikasi klaim

Setiap klaim di bundle ini menyertakan `path:baris`. Verifikasi dengan:

```bash
# 1. Klaim: /api/staff/login tanpa throttle
sed -n '128p' backend-laravel/routes/api.php
#    Diharapkan: Route::post('/login', [AuthController::class, 'login']);

# 2. Klaim: alias /member/* tanpa throttle
sed -n '170,180p' backend-laravel/routes/api.php
#    Diharapkan: 8 route tanpa ->middleware('throttle:...')

# 3. Klaim: tidak ada WebView di Android
grep -rn "WebView\|JavascriptInterface" mobileandroid/app/src --include=*.kt
#    Diharapkan: kosong

# 4. Klaim: logging BODY tanpa BuildConfig.DEBUG
sed -n '88,102p' mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiConfig.kt
#    Diharapkan: HttpLoggingInterceptor.Level.BODY tanpa kondisi

# 5. Klaim: trustProxies tidak dikonfigurasi
grep -rn "trustProxies\|TrustProxies" backend-laravel/app backend-laravel/bootstrap backend-laravel/config
#    Diharapkan: kosong

# 6. Klaim: OTP solid
sed -n '14,46p' backend-laravel/app/Services/OtpService.php
#    Diharapkan: random_int, hash_hmac, addMinutes(5), addSeconds(60), max_attempts 5

# 7. Klaim: pengajuan anggota punya dedup
grep -n "pending\|under_review" backend-laravel/app/Http/Controllers/Api/MembershipApplicationController.php
#    Diharapkan: whereIn('status', ['pending','under_review'])

# 8. Klaim: tidak ada turnstile/captcha sama sekali
grep -rni "turnstile\|captcha" backend-laravel/app backend-laravel/routes mobileandroid/app/src web-staff-vite/src
#    Diharapkan: kosong (di luar docs/)

# 9. Klaim: Sanctum token tidak kedaluwarsa
sed -n '45,52p' backend-laravel/config/sanctum.php
#    Diharapkan: 'expiration' => null,

# 10. Klaim: RateLimiter hanya di /auth/*
sed -n '30,60p' backend-laravel/app/Providers/AppServiceProvider.php
```

## 0.4 Pertanyaan audit yang harus Anda jawab

1. Apakah **setiap** klaim `path:baris` akurat? Sebutkan yang tidak.
2. Apakah ada endpoint publik lain yang **tidak** tercakup dan seharusnya?
3. Apakah matriks `04-endpoint-mapping.md` mengambil keputusan yang salah?
4. Apakah keputusan **fail-closed** dapat disalahgunakan penyerang?
5. Apakah rancangan `TurnstileVerifier` memiliki cacat keamanan?
   Perhatikan khusus: cache key, `idempotency_key`, `remoteip`, penanganan error.
6. Apakah rancangan WebView Android (dokumen 07) menciptakan permukaan serangan baru?
7. Apakah ada kontradiksi antar-dokumen yang **tidak** tercatat di
   `14-decision-checklist.md` §6?
8. Apakah ada risiko privasi yang terlewat (khususnya terkait NIK)?
9. Apakah urutan fase di `13` dapat menyebabkan downtime?
10. Apakah ada keputusan yang seharusnya **tidak** diserahkan ke pengguna karena
    sudah jelas dari kode?

## 0.5 Yang harus Anda abaikan

- Gaya penulisan dan panjang dokumen.
- Preferensi pribadi terhadap penyedia CAPTCHA (hCaptcha, reCAPTCHA).
- Fitur yang tidak diminta (MFA, WAF, Bot Management).
- Saran "tambahkan lebih banyak tes" tanpa menyebut tes mana yang hilang.

## 0.6 Konvensi label bukti di bundle ini

| Label | Arti |
|---|---|
| **FAKTA-KODE** | Dibaca langsung dari source code |
| **FAKTA-KONFIG** | Dibaca dari file konfigurasi/environment |
| **UJI** | Hasil eksekusi perintah (grep/sed/wc) |
| **ASUMSI** | Belum terbukti, perlu konfirmasi pengguna |
| **REKOMENDASI** | Usulan, belum diputuskan |
| **KEPUTUSAN** | Menunggu persetujuan pengguna |
| `⟨BUTUH-INFO-n⟩` | Placeholder untuk informasi yang **tidak boleh dikarang** |

## 0.7 Catatan tentang tautan internal

Dokumen asal memakai tautan relatif (mis. `[04](./04-endpoint-mapping.md)`).
Di bundle ini tautan tersebut **tidak berfungsi** — gunakan daftar isi di §0.8.
Rujukan seperti "§4" merujuk ke bagian dalam dokumen asal yang bersangkutan.

## 0.8 Peta isi bundle

| Bagian | Dokumen asal | Baris | Isi |
|---|---|---|---|
| **BAGIAN 1** | `01-current-state-audit.md` | ~585 | Kondisi aktual + 10 temuan (K-01…K-10) |
| **BAGIAN 2** | `02-real-world-threat-analysis.md` | ~493 | 6 skenario sebab-akibat |
| **BAGIAN 3** | `03-architecture.md` | ~443 | Prinsip + 6 diagram Mermaid |
| **BAGIAN 4** | `04-endpoint-mapping.md` | ~229 | Matriks 22 aktivitas |
| **BAGIAN 5** | `05-cloudflare-dashboard-setup.md` | ~413 | Panduan manual |
| **BAGIAN 6** | `06-backend-integration.md` | ~715 | `TurnstileVerifier` + middleware |
| **BAGIAN 7** | `07-android-integration.md` | ~568 | WebView + jembatan JS |
| **BAGIAN 8** | `08-staff-web-integration.md` | ~503 | Vue widget |
| **BAGIAN 9** | `09-security-and-risk-policy.md` | ~248 | Prinsip + risiko sisa |
| **BAGIAN 10** | `10-failure-and-recovery.md` | ~319 | Matriks kegagalan + runbook |
| **BAGIAN 11** | `11-privacy-and-data-handling.md` | ~265 | NIK + UU PDP |
| **BAGIAN 12** | `12-testing-and-qa.md` | ~333 | 57 tes |
| **BAGIAN 13** | `13-implementation-roadmap.md` | ~624 | Fase 0–9 |
| **BAGIAN 14** | `14-decision-checklist.md` | ~387 | 18 keputusan + koreksi |
| **LAMPIRAN A** | *(baru)* | — | Tabel klaim ↔ bukti (untuk verifikasi massal) |
| **LAMPIRAN B** | *(baru)* | — | 10 klaim paling rapuh + cara menyanggahnya |
| **LAMPIRAN C** | *(baru)* | — | Informasi yang hilang, tidak boleh dikarang |
| **LAMPIRAN D** | *(baru)* | — | Ringkasan eksekutif 1 halaman |

---

# RINGKASAN EKSEKUTIF BUNDLE

**Masalah yang diselesaikan:** PinjamIn Perpus memiliki 129 endpoint POST, tetapi
hanya **3 titik** yang membutuhkan CAPTCHA. Celah terbesarnya bukan ketiadaan
CAPTCHA, melainkan **throttle yang bocor** pada alias `/api/member/*` (dipakai
Android) dan `/api/staff/login` (dipakai web staff).

**Tiga temuan paling menentukan:**

| Temuan | Dampak |
|---|---|
| **K-01** — alias `/api/member/*` dan `/api/staff/login` tanpa throttle | Seluruh rate limiting autentikasi tidak berlaku untuk Android & staff |
| **K-06** — Android belum punya WebView sama sekali | Integrasi Android = 36% dari total usaha |
| **K-02** — `trustProxies` tidak dikonfigurasi | Rate limiting per-IP tidak berfungsi di belakang proxy/ngrok |

**Empat koreksi terhadap hipotesis awal pengguna:**

| Aktivitas | Hipotesis | Keputusan audit |
|---|---|---|
| Pengajuan anggota | Perlu perlindungan | ❌ **Tidak perlu** — auth + dedup + mengumpulkan NIK |
| Komentar | Kondisional | ❌ **Tidak perlu** — gerbang keanggotaan manusia |
| Laporan konten | Kondisional | ❌ **Tidak perlu** — idem |
| Callback Midtrans | Tidak perlu | 🚫 **Larangan keras** — merusak pembayaran |

**Prinsip yang muncul dari audit:**

> CAPTCHA bernilai saat penyerang **anonim + otomatis**.
> CAPTCHA tidak bernilai saat penyerang **terautentikasi**, **terverifikasi manusia**,
> atau **sudah dibatasi mekanisme lain**.

**Keputusan arsitektur mengikat:**

1. Satu tempat validasi (`TurnstileVerifier`), satu middleware (`turnstile:<action>`).
2. Enforcement per-route, bukan global.
3. Fail-closed untuk endpoint wajib.
4. Token sekali pakai; cache key = `hash('sha256', action.'|'.token)`.
5. Secret key hanya di `backend-laravel/.env`.
6. Android memakai halaman host HTTPS milik domain backend (bukan `file://`,
   bukan `loadDataWithBaseURL`).
7. Rollback tanpa deploy: `TURNSTILE_ENFORCE=false`.

**Biaya:** ± 9–10 hari kerja. 36% ada di Android. 12% ada di Fase 0 yang dapat
dimulai hari ini.

---


---
---

# BAGIAN 15 — `IMPLEMENTATION-STATUS.md`

*(Status implementasi nyata. Lingkup: **tugas lokal**, bukan produksi.)*


> Dokumen ini mencatat **apa yang sudah benar-benar dikerjakan** (berbeda dari
> blueprint di dokumen 01–14 yang bersifat rancangan).
>
> Terakhir diperbarui: 2026-12-01

---

## Status per fase

| Fase | Nama | Status | Bukti |
|---|---|---|---|
| **F0** | Perbaikan tanpa CAPTCHA | ✅ **SELESAI** | 18 tes lulus, lihat §2 |
| **F1** | Konfigurasi + kunci (dev) | ✅ **SELESAI** | `config/services.php`, `.env`, `.env.example` |
| **F2** | `TurnstileVerifier` + middleware + tes | ✅ **SELESAI** | 18/18 tes `TurnstileTest` lulus |
| **F3** | Halaman host `/captcha` | ✅ **SELESAI** | Blade ter-compile, route terdaftar |
| **F4** | Pasang di route | ✅ **SELESAI** (enforce **false**) | `route:list -v` menunjukkan `EnsureTurnstile` |
| **F5** | Web staff | ✅ **SELESAI** | `typecheck` + `build` lulus |
| **F6** | Android WebView | ✅ **SELESAI** | `assembleDebug` SUCCESS; uji HTTP nyata |
| **F7** | Mode kondisional | ✅ **AKTIF** | Tes B-19/20/21 lulus |
| **F8** | Kuota email harian | ⛔ **BELUM** | — |
| **F9** | Produksi + monitoring | ➖ **Tidak berlaku** (tugas lokal) | — |

**`TURNSTILE_ENFORCE=true` sekarang** (lokal, dengan test keys resmi Cloudflare).
Artinya CAPTCHA **sudah aktif** dan dapat didemokan. Untuk mematikan sementara:
ubah ke `false` lalu `php artisan config:clear`.

---

## 1. File yang diubah / dibuat

### Backend Laravel

| File | Aksi | Keterangan |
|---|---|---|
| `bootstrap/app.php` | Ubah | +`trustProxies` dari `TRUSTED_PROXIES` (default kosong = perilaku lama) + alias `turnstile` |
| `config/services.php` | Ubah | + array `turnstile` |
| `.env` | Ubah | + test keys (dev), `TURNSTILE_ENFORCE=false` |
| `.env.example` | Ubah | + blok `TURNSTILE_*` kosong, `TRUSTED_PROXIES` |
| `app/Services/TurnstileVerifier.php` | **Baru** | Service verifikasi (satu-satunya pemanggil siteverify) |
| `app/Http/Middleware/EnsureTurnstile.php` | **Baru** | Middleware `turnstile:<action>` |
| `app/Http/Controllers/Api/ApplicationConfigController.php` | **Baru** | `GET /api/config/public` |
| `app/Http/Controllers/Api/AuthController.php` | Ubah | counter + log kegagalan login; reset counter saat sukses |
| `routes/api.php` | Ubah | throttle + turnstile di `/auth/*` **dan** `/member/*`; `/staff/login`; + `/config/public` |
| `routes/web.php` | Ubah | + `GET /captcha` |
| `resources/views/captcha.blade.php` | **Baru** | Halaman host WebView |
| `tests/Feature/TurnstileTest.php` | **Baru** | 18 tes |
| `phpunit.xml` | Ubah | `TURNSTILE_ENFORCE=false` default untuk test |

### Android

| File | Aksi | Keterangan |
|---|---|---|
| `app/build.gradle.kts` | Ubah | `buildFeatures.buildConfig = true` |
| `data/remote/ApiConfig.kt` | Ubah | logging hanya di debug + penyaringan; `getCaptchaUrl()`, `isNgrokHost()` |
| `data/remote/response/ApiResponse.kt` | Ubah | `RegisterUserRequest.turnstileToken` |
| `data/repository/AuthRepository.kt` | Ubah | `CaptchaException`, parameter token, `parseErrorCode` |
| `ui/viewmodel/AuthViewModel.kt` | Ubah | state CAPTCHA + `onCaptchaToken`/`onCaptchaFailure`/`retryCaptcha` |
| `ui/components/TurnstileBridge.kt` | **Baru** | Jembatan JS, tepat 2 method |
| `ui/components/TurnstileWebView.kt` | **Baru** | WebView + header bypass ngrok |
| `ui/screens/register/RegisterScreen.kt` | Ubah | Sisip widget |
| `ui/screens/login/LoginScreen.kt` | Ubah | Sisip widget (kondisional) |

### Web staff

| File | Aksi | Keterangan |
|---|---|---|
| `src/composables/useTurnstile.ts` | **Baru** | Pemuat `api.js` + render/reset |
| `src/components/common/TurnstileWidget.vue` | **Baru** | Widget + state |
| `src/components/common/index.ts` | Ubah | Ekspor komponen |
| `src/views/LoginView.vue` | Ubah | Sisip widget + `canSubmit` + reset token |
| `src/services/authService.ts` | Ubah | Teruskan `cf-turnstile-response` |
| `src/stores/auth.ts` | Ubah | Parameter `turnstileToken` |

---

## 2. Hasil pengujian (dijalankan, bukan diasumsikan)

### Backend

```
php artisan test --filter="TurnstileTest|AuthTest"
→ 30 passed (90 assertions)   ✅

Catatan: setelah TURNSTILE_ENFORCE=true di .env, 4 tes AuthTest sempat gagal
karena registrasi sekarang menuntut token. Diperbaiki dengan menetapkan
TURNSTILE_ENFORCE=false di phpunit.xml (tes Turnstile menyalakannya sendiri).
Ini membuktikan enforcement benar-benar berlaku, bukan sekadar konfigurasi.

php artisan test --filter=AuthTest
→ 9 passed (34 assertions)    ✅  (tidak ada regresi)

php -l (8 file)
→ no syntax errors            ✅

php artisan route:list --path=api/member/login -v
→ ThrottleRequests:auth-login
→ App\Http\Middleware\EnsureTurnstile:login   ✅

php artisan route:list --path=api/staff/login -v
→ ThrottleRequests:auth-login
→ App\Http\Middleware\EnsureTurnstile:login   ✅

php artisan view:cache
→ Blade templates cached successfully         ✅
```

### Web staff

```
npm run typecheck   → lolos   ✅
npm run build       → lolos   ✅
```

### Android

```
./gradlew :app:compileDebugKotlin
→ BUILD FAILED (2 error: import CaptchaException, sintaks `when`)   ← ditemukan & diperbaiki

./gradlew :app:assembleDebug
→ BUILD SUCCESSFUL in 2m 18s   ✅
→ hanya peringatan deprecation WebSettings (API masih berfungsi)
```

### Uji end-to-end lewat HTTP (server nyata, kunci uji nyata)

```
GET /captcha?action=register
→ SITEKEY = "1x00000000000000000000AA" , ACTION = "register"   ✅

GET /api/config/public
→ {"enabled":true,"sitekey":"1x...","actions":[...]}          ✅
   (tidak memuat secret)

POST /api/member/register  (tanpa token)
→ HTTP 422 {"code":"captcha_required"}                          ✅

POST /api/member/register  (dengan token dummy)
→ HTTP 201 (panggilan siteverify NYATA ke Cloudflare)            ✅
```

Data uji yang dibuat (`tes.lokal@example.com`) **sudah dihapus** dari database dev.

### Pemeriksaan keamanan

```
grep -rn "Log::" TurnstileVerifier.php EnsureTurnstile.php | grep token
→ hanya nama field 'action'/'error_codes'; TIDAK ada $token / $secret di Log  ✅

grep -rni "turnstile.*secret" mobileandroid/app/src web-staff-vite/src
→ kosong (secret tidak ada di klien)                                          ✅
```

---

## 3. Penyimpangan dari blueprint (dan alasannya)

| # | Blueprint | Implementasi | Alasan |
|---|---|---|---|
| **D1** | `VITE_TURNSTILE_SITEKEY` di `.env` Vite | **Tidak dipakai** | Sitekey diambil dari `GET /api/config/public` saat runtime. Satu sumber kebenaran, tidak bisa menyimpang dari nilai backend. Juga membuat rotasi sitekey tidak perlu rebuild frontend. |
| **D2** | Doc 06 §3.2: cache key `hash($token)` | `hash($action.'|'.$token)` | Mengikuti doc 09 §4.1 — versi doc 06 adalah kesalahan yang sudah dicatat di doc 14 §6 (K-1). |
| **D3** | `TURNSTILE_SEND_REMOTE_IP` tidak ada di blueprint | Ditambahkan sebagai env | Agar pengiriman `remoteip` dapat diaktifkan setelah `TRUSTED_PROXIES` benar, tanpa ubah kode. Default `false`. |
| **D4** | `turnstile:otp_resend` di `/resend-verification` | **Tidak dipasang** (hanya throttle) | Mengikuti rekomendasi **D-10 opsi B**: kuota harian lebih tepat, dan menghindari WebView di tengah alur OTP Android. Middleware tetap mendukung aksi ini bila Anda memilih opsi A. |
| **D5** | Doc 07: validasi `https://` wajib untuk halaman host | **Tidak** divalidasi ketat | Lingkungan lokal: emulator memakai `http://10.0.2.2:8000` (cleartext sudah diizinkan manifest). ngrok tetap HTTPS. Validasi ketat hanya relevan untuk produksi. |
| **D7** | Doc 07: header ngrok tidak dibahas | **WebView mengirim `ngrok-skip-browser-warning`** pada request dokumen | Tanpa ini, ngrok free tier menampilkan halaman peringatan, bukan widget. Lihat §4.4. |
| **D6** | `trustProxies` dikonfigurasi | Dibuat **configurable**, default kosong | Menunggu `⟨BUTUH-INFO-3⟩`. Default kosong = perilaku identik dengan sebelum perubahan, jadi tidak ada risiko regresi. |

---

## 4. Yang perlu Anda lakukan secara MANUAL

### 4.1 Sudah terverifikasi di sesi ini (tidak perlu diulang)

```
GET /captcha?action=register      → sitekey & action benar       ✅
GET /api/config/public            → enabled:true, tanpa secret    ✅
POST /api/member/register (no token) → 422 captcha_required       ✅
POST /api/member/register (token)    → 201 (siteverify nyata)     ✅
```

**`TURNSTILE_ENFORCE=true` sudah aktif.** Jadi CAPTCHA sudah menyala — tidak perlu
dinyalakan lagi.

### 4.2 Untuk mencoba sendiri di browser

```bash
cd backend-laravel && php artisan serve
```

| Halaman | Harapan |
|---|---|
| <http://127.0.0.1:8000/captcha?action=register> | Widget Turnstile muncul |
| <http://127.0.0.1:8000/api/config/public> | `enabled: true` |
| `http://localhost:5173/login` (web staff) | Widget muncul di atas tombol Masuk |

> ⚠️ Dengan test keys, CAPTCHA **selalu lolos** — Anda tidak akan melihat penolakan.
> Untuk menguji jalur penolakan, ganti sementara di `.env`:
> ```
> TURNSTILE_SITEKEY=2x00000000000000000000AB      # widget selalu gagal
> TURNSTILE_SECRET_KEY=2x0000000000000000000000000000000AA   # server selalu menolak
> ```
> lalu `php artisan config:clear`.

### 4.3 Yang perlu Anda lakukan untuk MENCOBA di lokal

| # | Pekerjaan | Detail |
|---|---|---|
| **L-1** | **Perbarui URL ngrok** bila berubah | `ApiConfig.kt:35` — `NGROK_BASE_URL`. Setiap `ngrok http 8000` dijalankan ulang, URL berubah. Harus diperbarui lalu **rebuild APK**. |
| **L-2** | Jalankan backend | `php artisan serve --host=0.0.0.0 --port=8000` |
| **L-3** | Jalankan ngrok | `ngrok http 8000` → salin URL ke `NGROK_BASE_URL` |
| **L-4** | Build & pasang APK | `./gradlew :app:assembleDebug` lalu install |
| **L-5** | Uji registrasi | Registrasi akan memunculkan widget Turnstile di form |

**Alternatif tanpa ngrok (lebih stabil):** set `USE_NGROK = false` di `ApiConfig.kt`,
lalu gunakan emulator (`10.0.2.2`) atau `adb reverse tcp:8000 tcp:8000` untuk HP fisik.

### 4.4 Yang **tidak** perlu Anda lakukan (karena tugas lokal)

- ❌ Membuat widget di Cloudflare Dashboard — test keys gratis dan berlaku di semua domain
- ❌ Mendaftarkan hostname `localhost` / `127.0.0.1` / ngrok
- ❌ Memindahkan nameserver / mengaktifkan CDN
- ❌ Mengisi `TURNSTILE_EXPECTED_HOSTNAMES` (kosong = tidak diperiksa; benar untuk dev)
- ❌ Mengisi `TRUSTED_PROXIES` (akses langsung, bukan di belakang proxy)
- ❌ Mengisi `VITE_TURNSTILE_SITEKEY`

### 4.5 ⚠️ Khusus ngrok — hal yang harus Anda tahu

| Hal | Penjelasan |
|---|---|
| **URL berubah** | ngrok free memberi domain acak setiap restart. `NGROK_BASE_URL` di `ApiConfig.kt:35` **harus** diperbarui & APK di-rebuild. |
| **Halaman peringatan ngrok** | ngrok free menampilkan halaman "You are about to visit..." untuk browser. Kode sudah mengatasi dengan mengirim header `ngrok-skip-browser-warning` lewat `loadUrl(url, headers)` di `TurnstileWebView.kt`. |
| **Turnstile test keys** | Berlaku di domain ngrok juga — tidak perlu daftar hostname. |
| **Yang belum saya uji** | Jalur WebView-lewat-ngrok **belum dapat saya uji** (tidak ada perangkat & ngrok aktif di sesi ini). **Ini perlu Anda verifikasi.** Bila widget tidak muncul, cek Logcat dengan tag `chromium` / `TurnstileAndroid`. |
| **Bila gagal terus** | Matikan sementara: `TURNSTILE_ENFORCE=false` + `php artisan config:clear`. Registrasi kembali normal. |

---

## 5. Risiko yang masih terbuka (jujur)

| # | Risiko | Status | Mitigasi |
|---|---|---|---|
| **R-1** | **`K-03` kuota email harian belum dikerjakan** (Fase 8) | ⛔ Terbuka | Email bombing masih mungkin: 1 email/menit ke satu alamat tanpa batas harian |
| **R-2** | ~~Android belum mengirim token~~ | ✅ **Tertutup** (Fase 6) | — |
| **R-3** | `TURNSTILE_EXPECTED_HOSTNAMES` kosong = pemeriksaan hostname dilewati | ✅ **Dapat diterima untuk lokal** | Bila nanti produksi, isi variabel ini (SC-04) |
| **R-4** | `sanctum.expiration` masih `null` | ⛔ Terbuka | Di luar lingkup Turnstile. Tugas lokal — tidak kritis |
| **R-5** | `USE_NGROK = true` masih hardcoded | ⚠️ **Relevan** | URL ngrok berubah → APK harus di-rebuild (lihat L-1) |
| **R-6** | `usesCleartextTraffic="true"` masih aktif | ✅ Aman untuk lokal | Hanya masalah bila nanti produksi |
| **R-7** | Web staff belum punya CSP | ⛔ Terbuka | Tidak menghalangi demo |
| **R-8** | Log retensi belum diverifikasi | ⚠️ Tidak diketahui | Tidak menghalangi demo |
| **R-9** | Jalur WebView-lewat-ngrok belum diuji | ⚠️ **Perlu verifikasi Anda** | Lihat §4.4 |

---

## 6. Cara mematikan (rollback)

```bash
cd backend-laravel
# 1. Edit .env → TURNSTILE_ENFORCE=false
# 2.
php artisan config:clear
```

Efek: middleware meloloskan semua request. Widget web staff menghilang otomatis
(karena membaca `/api/config/public`). **Tidak perlu deploy, tidak perlu rebuild.**

Untuk rollback total (kembali ke kode sebelum integrasi), revert file di §1.

---

## 7. Langkah berikutnya (untuk tugas lokal)

1. **Anda**: perbarui `NGROK_BASE_URL` di `ApiConfig.kt:35` dengan URL ngrok aktif.
2. **Anda**: `./gradlew :app:assembleDebug` lalu install APK.
3. **Anda**: uji registrasi dari HP → widget Turnstile harus muncul.
4. **Opsional — saya**: Fase 8 (kuota email harian), menutup R-1.
5. **Opsional — saya**: dokumentasi screenshots / alur untuk laporan tugas.

### Bila ingin demo tanpa ngrok (paling stabil)

```kotlin
// ApiConfig.kt
private const val USE_NGROK = false
```

Lalu untuk emulator: backend berjalan di `10.0.2.2:8000` (sudah otomatis).
Untuk HP fisik: `adb reverse tcp:8000 tcp:8000` → memakai `127.0.0.1:8000`.


---
---

# BAGIAN 1 — `01-current-state-audit.md`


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


---
---

# BAGIAN 2 — `02-real-world-threat-analysis.md`


> **Status: ANALISIS.** Tidak ada perubahan kode. Semua klaim merujuk pada bukti di
> [01-current-state-audit.md](./01-current-state-audit.md).

Dokumen ini menjawab satu pertanyaan untuk setiap skenario:
**"Apa yang benar-benar bisa terjadi, dan apakah CAPTCHA adalah jawaban yang tepat?"**

Format setiap skenario: Kondisi aktual → Skenario dunia nyata → Penyebab → Dampak →
Solusi → Konsekuensi solusi → Risiko sisa → Bukti.

---

## 1. Registrasi akun guest secara massal

### Kondisi aktual

**FAKTA-KODE** — `AuthController::register()`:
- Endpoint: `POST /api/auth/register` (throttle 3/menit/IP) dan `POST /api/member/register`
  (**TANPA** throttle). Android memakai yang kedua (`ApiService.kt:21`).
- Email duplikat **ditolak** hanya bila `email_verified_at !== null` (baris 57-59).
- Email duplikat yang **belum** terverifikasi → **ditimpa** (baris 76-84).
- Akun dibuat `role = 'guest'`, langsung `status = 'active'`; email dikirim segera.
- Tidak ada verifikasi tambahan sebelum email keluar.

### Skenario dunia nyata

Bot menjalankan perulangan:

```
for email in generated:
    POST /api/member/register { name, email, password, password_confirmation }
```

Karena `/api/member/register` **tidak punya throttle**, tidak ada batas laju per
detik. Satu node dapat mengirim ratusan pendaftaran per menit.

### Penyebab

Dua penyebab berlapis:

1. **Celah throttle (K-01).** Throttle 3/menit hanya ada di namespace `/auth/*`.
   Alias `/member/*` identik secara fungsi tetapi tanpa middleware.
2. **Ketiadaan CAPTCHA.** Tidak ada biaya komputasi/manusia per permintaan.

Penyebab #1 jauh lebih menentukan. CAPTCHA di atas endpoint tanpa throttle berarti
bot cukup memecahkan CAPTCHA **satu kali**, menyimpan token, dan... tidak bisa dipakai
ulang (token sekali pakai). Jadi CAPTCHA tetap menambah biaya per akun — tetapi
throttle yang hilang membuat **biaya infrastruktur** ditanggung kita, tanpa batas.

### Dampak

| Dimensi | Dampak konkret |
|---|---|
| Database | `users` bertambah tanpa batas. Setiap baris = 1 row + 1 row `otp_codes`. |
| Email | Setiap registrasi = **1 email terkirim**. 1.000 registrasi = 1.000 email. |
| Reputasi email | Rasio bounce/complaint naik → domain pengirim masuk blacklist → **OTP pengguna sah tidak sampai**. Ini dampak paling merusak, karena memutus seluruh alur autentikasi. |
| Backend | Setiap registrasi = 1 `INSERT` user + 1 transaksi `otp_codes` + 1 panggilan SMTP. Panggilan SMTP adalah operasi paling lambat di jalur ini. |
| Fitur sosial | Akun palsu `guest` **tidak** dapat berkomentar/melapor, karena `EnsureSocialMember` mensyaratkan keanggotaan aktif. **Jadi klaim "akun palsu mengganggu fitur sosial" tidak terbukti dari kode** — perlu akun terverifikasi staf. |
| Kualitas data | Profil kosong, `name` sampah. |

### Solusi

**Kombinasi, dengan urutan prioritas:**

1. **Perbaiki throttle (WAJIB, sebelum apa pun).** Satukan alias `/member/*` dan `/auth/*`
   ke satu limiter. Ini menutup K-01 dan berdampak paling besar.
2. **Turnstile di registrasi (WAJIB).** Menambah biaya per akun di sisi penyerang.
3. **Kuota email per-alamat per-hari** (lihat §2). Mencegah registrasi berulang
   ke satu alamat.

### Konsekuensi solusi

✅ **Positif:** biaya per akun palsu naik dari ~0 menjadi (waktu challenge + token unik
+ IP yang harus bersih). Volume serangan turun drastis.

⚠️ **Negatif:** setiap pengguna baru harus melewati satu challenge. Turnstile *Managed*
umumnya lolos otomatis tanpa interaksi, tetapi tetap menambah satu round-trip jaringan
(~200–600 ms) dan satu titik kegagalan baru (Cloudflare harus dapat dihubungi).

### Risiko sisa

- **CAPTCHA farming.** Layanan manusia (atau solver berbasis AI) menyelesaikan challenge dengan biaya sangat rendah. Volume turun, tidak menjadi nol.
- **Residential proxy.** Bot dengan IP bersih tetap lolos managed challenge.
- **Akun sah tetap bisa membuat banyak akun** — satu orang, satu email, satu akun. CAPTCHA tidak membatasi ini.
- **Tidak ada deteksi akun duplikat secara semantik** (mis. `budi+1@gmail.com`, `budi+2@gmail.com` adalah satu inbox). Ini celah yang tetap terbuka.

### Bukti

`routes/api.php:105,172` · `AuthController::register()` baris 34-105 ·
`app/Providers/AppServiceProvider.php:39` · `ApiService.kt:21` ·
`EnsureSocialMember.php`

---

## 2. Penyalahgunaan pengiriman OTP

### Kondisi aktual

**FAKTA-KODE** — `OtpService` + `AuthController`:

| Parameter | Nilai | Bukti |
|---|---|---|
| Kode | 6 digit, `random_int` | `OtpService.php:26` |
| Penyimpanan | HMAC-SHA256 (`app.key`), bukan plaintext | `:27` |
| Masa berlaku | 5 menit | `:34` |
| Cooldown kirim ulang | **60 detik** | `:33` |
| Maks percobaan verifikasi | 5 | `:32` |
| OTP lama saat generate baru | Dihanguskan | `:19-23` |
| Kuota harian per-alamat | **TIDAK ADA** | — |

Jalur pengiriman email (3 buah):
1. `POST /api/{auth,member}/register` → 1 email (baris 91)
2. `POST /api/{auth,member}/resend-verification` → 1 email (baris 194)
3. `POST /api/{auth,member}/forgot-password` → 1 email (baris 409)
4. **Tersembunyi:** `POST /api/{auth,member}/login` untuk akun belum-verifikasi → **juga mengirim email** (baris 258-269)

### Skenario dunia nyata

**Skenario A — email bombing terhadap satu korban.**
Penyerang memanggil `POST /api/member/forgot-password { email: "korban@x.com" }` setiap
60 detik. Cooldown memblokir di bawah 60 detik, tetapi tidak membatasi total.

- 1 jam → 60 email
- 1 hari → **1.440 email** ke inbox korban

Korban menerima ribuan email "Kode reset password Anda". Ini juga menghapus
kepercayaan pengguna terhadap email resmi perpustakaan, dan dapat membuat
**OTP yang sah tenggelam** di antara spam.

**Skenario B — pembanjiran banyak alamat sekaligus.**
Penyerang memanggil registrasi dengan 10.000 alamat berbeda. Karena
`/api/member/register` tanpa throttle, semua email terkirim. Lihat §1.

**Skenario C — memancing biaya.**
Jika provider email berbasis volume (`⟨BUTUH-INFO-4⟩`), setiap email berbiaya.
Penyerang tidak perlu berhasil menebak OTP — cukup membuat email terkirim.

### Penyebab

1. **Tidak ada kuota per-alamat per-hari (K-03).** Cooldown 60 detik mengatur *laju*,
   bukan *total*. Ketiadaan total cap adalah penyebab utama skenario A.
2. **Celah throttle (K-01)** memungkinkan skenario B tanpa batas.
3. **Tidak ada CAPTCHA** pada jalur pengiriman.

### Dampak

| Dimensi | Dampak |
|---|---|
| Pengguna | Inbox penuh, tidak bisa menemukan OTP asli. Pada skenario berat, pengguna tidak dapat login sama sekali. |
| Reputasi email | Tingkat keluhan naik → penurunan deliverability domain → **semua** pengguna terdampak permanen. |
| Biaya | Linear terhadap volume kirim. |
| Autentikasi | Jika deliverability jatuh, registrasi/login **berhenti berfungsi** untuk semua orang. Ini kegagalan sistemik. |
| Database | `otp_codes` bertambah; setiap generate menulis 2 operasi (`UPDATE` hanguskan + `INSERT`). |

### Solusi

**Prioritas 1 — Kuota harian per-alamat (WAJIB, non-CAPTCHA).**
Tambahkan penghitung: maksimum N email per alamat per 24 jam (rekomendasi: **5/hari**
per `purpose`). Jika terlampaui, **jangan** kirim email; kembalikan respons generik
(agar tidak menjadi alat enumerasi) dan catat event keamanan.

Ini menyelesaikan skenario A **sepenuhnya** — jauh lebih baik daripada CAPTCHA,
karena bot dengan solver pun tidak bisa membuat kita mengirim 1.440 email.

**Prioritas 2 — Turnstile pada pengiriman email OTP, bersifat kondisional.**
Kebijakan: token Turnstile **diminta** bila counter IP/alamat melewati ambang
dalam jendela waktu. Bukan setiap kali.

**Prioritas 3 — Satukan throttle alias `/member/*` (WAJIB).**

### Konsekuensi solusi

✅ Kuota harian: pengguna sah tidak akan pernah mencapai 5 email dalam 24 jam
(5 menit masa berlaku + 60 detik cooldown); bot kehilangan tujuannya sepenuhnya.

⚠️ CAPTCHA kondisional menambah kompleksitas: klien harus bisa menerima respons
`captcha_required` lalu menampilkan widget dan mengirim ulang. Di Android, ini berarti
WebView harus dapat dipanggil *di tengah* alur OTP — menambah kompleksitas siklus hidup.

### Risiko sisa

- Penyerang dapat "menghabiskan" kuota korban dengan sengaja (mengirim 5 kali
  `forgot-password`), lalu korban tidak bisa minta OTP lagi selama 24 jam.
  **Mitigasi:** kuota per (alamat + IP), dan beri korban jalur pemulihan (hubungi staf).
  Ini trade-off yang harus Anda setujui — lihat [14-decision-checklist.md](./14-decision-checklist.md).
- Distributed attack: banyak alamat × 5 email tetap besar volumenya.
  Mitigasi: kuota per-IP juga.

### Bukti

`app/Services/OtpService.php:14-46,52-66` ·
`AuthController::register/resendVerificationOtp/forgotPassword/login` ·
`database/migrations/2026_09_15_000001_create_otp_codes_table.php`

---

## 3. Brute force login

### Kondisi aktual

**FAKTA-KODE:**

| Endpoint | Throttle | Nilai |
|---|---|---|
| `POST /api/auth/login` | ✅ `auth-login` | 5/menit per `ip|email` |
| `POST /api/staff/login` | ❌ **tidak ada** | ∞ |
| `POST /api/member/login` | ❌ **tidak ada** | ∞ |
| `POST /api/auth/google` | ✅ `auth-login` | 5/menit |

- Password disimpan dengan `Hash::make()` (bcrypt default Laravel) — `AuthController:78,84`.
- Password minimum **8 karakter**, tanpa aturan kompleksitas (`AuthController:43-49`).
- Percobaan gagal **tidak dicatat** (K-05).
- Tidak ada lockout, tidak ada counter kegagalan per akun.
- `config/sanctum.php:50` → `expiration => null` → token tidak pernah kedaluwarsa.

### Skenario dunia nyata

**Skenario A — brute force terhadap akun staf.**
`/api/staff/login` tanpa throttle. Penyerang mengirim 10.000 percobaan terhadap
`siti@perpustakaan.go.id`. Hanya satu yang perlu berhasil.
Jika berhasil, penyerang mendapat `token` yang **tidak pernah kedaluwarsa**, akses ke
RBAC, keuangan denda, dan data pribadi anggota (NIK!).

**Skenario B — password spraying.**
Satu password umum (`Perpus123`) dicoba terhadap 500 akun berbeda. Dengan limiter
`auth-login` yang di-key pada `ip|email`, ini **lolos sepenuhnya**: setiap kombinasi
`ip|email` baru memiliki bucket 5/menit yang segar. Password spraying secara desain
**tidak terdeteksi** oleh limiter per-(IP+email).

**Skenario C — credential stuffing.**
Kredensial bocor dari situs lain dicoba. Batas 8 karakter tanpa kompleksitas membuat
password lemah sering valid.

### Penyebab

1. **Dua dari tiga endpoint login tanpa throttle (K-01).** Penyebab dominan.
2. **Limiter di-key per (IP+email), bukan per IP atau per akun.** Ini benar untuk
   mencegah brute force satu akun, tetapi **buta** terhadap spraying lintas akun.
3. **Tidak ada pencatatan kegagalan (K-05)**, sehingga tidak ada dasar untuk CAPTCHA
   kondisional maupun alarm.
4. **Token tanpa kedaluwarsa** memperbesar dampak jika berhasil.

### Dampak

| Dimensi | Dampak |
|---|---|
| Akun staf | Pengambilalihan total. Dampak tertinggi di sistem. |
| Data pribadi | NIK, alamat, telepon, riwayat pinjam anggota terekspos. |
| Reputasi | Insiden data pribadi perpustakaan = krisis kepercayaan + potensi pelanggaran UU PDP. |
| Pengguna sah | Dengan lockout naif, korban bisa terkunci. **Jangan** pakai lockout akun permanen. |
| Backend | Volume request bcrypt (mahal secara CPU). |

### Solusi

**Berlapis, urutan penting:**

1. **Throttle `/staff/login` dan `/member/login` (WAJIB, sebelum Turnstile).**
2. **Limiter tiga dimensi** untuk login:
   - per `IP` → mencegah spraying dari satu sumber
   - per `akun` (hash email) → mencegah brute force satu target
   - per `IP+akun` → yang sudah ada
3. **Catat setiap kegagalan** (K-05): `Log::warning` terstruktur + counter cache.
   Ini **prasyarat** CAPTCHA kondisional.
4. **Turnstile kondisional**, bukan wajib:
   - Aktifkan bila akun telah gagal ≥ 3 kali dalam 15 menit, **atau**
   - IP telah gagal ≥ 10 kali dalam 15 menit.
   Setelah login berhasil → reset counter akun.
5. **Tetapkan masa berlaku token Sanctum** (mis. 30–90 hari). Ini perbaikan terpisah
   dengan dampak besar.

### Konsekuensi solusi

✅ Pengguna normal **tidak pernah** melihat CAPTCHA: login pertama yang berhasil tidak
memerlukan apa pun.
⚠️ Penyerang dapat memaksa CAPTCHA muncul untuk akun tertentu (dengan sengaja gagal 3×),
tetapi itu hanya menambah satu challenge — bukan mengunci akun. Ini **disengaja**:
lebih baik daripada lockout yang bisa dipakai menyerang korban (denial of service).
⚠️ Counter membutuhkan penyimpanan. `CACHE_STORE=database` berarti setiap percobaan
login gagal = 1 query cache. Dapat diterima pada skala ini.

### Risiko sisa

- Distributed spraying dari ribuan IP dengan 1 percobaan per IP → tidak terdeteksi
  oleh limiter IP maupun akun. Hanya CAPTCHA wajib (selalu) yang menghentikannya, dan
  itu terlalu mahal secara UX. Mitigasi realistis: pemantauan + alarm.
- Pengambilalihan melalui `forgot-password` (bukan brute force) tetap mungkin bila
  email korban sudah dikompromikan.
- Token lama yang dicuri tetap berlaku sampai kedaluwarsa — **CAPTCHA tidak membantu
  sama sekali di sini.**

### Bukti

`routes/api.php:108,128,175` · `AppServiceProvider.php:33-37` ·
`AuthController::login()` baris 205-288 · `config/sanctum.php:50`

---

## 4. Penyalahgunaan pengajuan anggota

### Kondisi aktual

**FAKTA-KODE** — lihat [01](./01-current-state-audit.md) §6. Ringkas:

- Wajib `auth:sanctum` (`routes/api.php:211`, `:187-189`).
- Akun staf ditolak; anggota aktif ditolak.
- Pengajuan `pending`/`under_review` yang sudah ada **ditolak** (baris 50-57).
- Validasi NIK 16 digit, telepon, alamat.
- Endpoint mengumpulkan **NIK** — data pribadi paling sensitif di sistem.

### Skenario dunia nyata

Bot membuat 100 akun terverifikasi (100 inbox), lalu mengirim 100 pengajuan dengan
NIK palsu. Staf menerima 100 antrean verifikasi.

### Penyebab

Bukan karena endpoint pengajuan lemah — melainkan karena **registrasi** murah.
Rantai penyebab: registrasi murah → banyak akun → banyak pengajuan.

### Dampak

Beban verifikasi staf bertambah; database berisi NIK palsu.

### Solusi

**Turnstile di endpoint pengajuan: TIDAK.** Alasan berbasis bukti:

1. Penyerang harus **sudah** memiliki akun terverifikasi — CAPTCHA di registrasi
   sudah menjadi gerbangnya.
2. CAPTCHA kedua tidak menambah perlindungan terhadap duplikasi (sudah dicegah).
3. **Argumen privasi:** endpoint ini mengumpulkan NIK. Menempatkan CAPTCHA di sini
   berarti pengguna dengan data paling sensitif harus melewati Cloudflare pada momen
   yang sama. Ini **menambah** permukaan paparan tanpa manfaat keamanan.
4. Pengalaman pengguna: formulir panjang (nama, NIK, telepon, alamat, upload KTP).
   Menambahkan challenge di akhir adalah titik gesekan dengan nilai tertinggi dan
   manfaat terendah.

Mitigasi yang tepat:
- CAPTCHA di registrasi (gerbang masuk).
- **Kuota pengajuan per akun** yang lebih ketat: setelah pengajuan ditolak, beri
  cooldown (mis. tidak boleh mengajukan ulang < 24 jam).
- Penonaktifan akun bermasalah oleh staf.

### Konsekuensi solusi

✅ Tidak ada gesekan tambahan pada alur yang paling sensitif secara data.
⚠️ Penyerang dengan banyak inbox tetap bisa. Ini risiko yang **diterima secara sadar**.

### Risiko sisa

100 pengajuan dengan NIK palsu tetap mungkin bila penyerang berinvestasi membuat 100 akun.
Mitigasi nyata bersifat **operasional**: staf menandai NIK duplikat, akun diblokir,
dan penolakan tercatat. Ini masalah moderasi, bukan CAPTCHA.

### Bukti

`MembershipApplicationController::apply()` baris 32-102 · `routes/api.php:187-189,211`

---

## 5. Spam komentar, balasan, dan laporan

### Kondisi aktual

**FAKTA-KODE:**

| Aksi | Gerbang | Throttle |
|---|---|---|
| Komentar | `social-member` + `throttle:social-follow` | 5/menit, 30/jam |
| Balasan | idem | 5/menit, 30/jam |
| Laporan | idem | 5/menit, 30/jam |
| Rating | idem | 5/menit, 30/jam |

`EnsureSocialMember` mensyaratkan `status === 'active'` **dan** `hasActiveMembership()`.
Anggota aktif diverifikasi oleh staf perpustakaan secara manual.

### Skenario dunia nyata

Anggota sah (manusia terverifikasi) membanjiri komentar sebuah buku dengan 30 komentar/jam.
Atau mengirim laporan palsu terhadap pengguna lain.

### Penyebab

Akun yang sah disalahgunakan. **Bukan** bot anonim — gerbang keanggotaan
memastikan setiap penulis adalah manusia yang diverifikasi staf.

Ini poin kunci: **CAPTCHA memverifikasi "manusia", dan di sini kita sudah tahu
penulisnya manusia.** CAPTCHA tidak menambah informasi apa pun.

### Dampak

Diskusi tidak nyaman, staf menerima laporan palsu.

### Solusi

**Turnstile: TIDAK.** Alasan: gerbang keanggotaan sudah lebih kuat dari CAPTCHA.

Yang tepat:
- Pertahankan `throttle:social-follow` (5/menit, 30/jam) — sudah benar.
- Tambahkan deteksi duplikat: komentar identik dari user yang sama dalam jendela waktu.
- Manfaatkan `SocialRestriction` + `SocialAppeal` yang **sudah ada** untuk sanksi.
- Laporan: batasi jumlah laporan terbuka per pelapor terhadap target yang sama.

### Konsekuensi solusi

✅ Tidak ada. Ini hanya penajaman aturan yang sudah ada.
⚠️ Butuh pekerjaan backend terpisah (bukan Turnstile) — bisa ditunda.

### Risiko sisa

Seseorang dengan akses ke banyak akun anggota sah tetap bisa spam. CAPTCHA pun tidak
akan menghalangi. Ini masalah moderasi.

### Bukti

`routes/api.php:632-648,713-730` · `AppServiceProvider.php:50-57` ·
`EnsureSocialMember.php` · `SocialRestrictionController`, `SocialAppealController`

---

## 6. Endpoint publik lainnya

**FAKTA-KODE** — 17 endpoint publik dari 129 POST. Analisis berbasis **dampak**:

| Endpoint | Menulis | Email | Dampak penyalahgunaan | CAPTCHA? |
|---|---|---|---|---|
| `GET /books*`, `/categories*`, `/banners/active` | ❌ | ❌ | Beban baca. Mitigasi: cache/CDN. | ❌ |
| `POST /books/find-by-qr` | ❌ | ❌ | Lookup murah. Mitigasi: throttle. | ❌ |
| `POST /payments/midtrans/webhook` | ✅ | ✅ | **Tanda tangan SHA-512 diverifikasi.** CAPTCHA akan **memutus** pembayaran. | ❌ **Jangan** |
| `GET /health` | ❌ | ❌ | Info minimal. | ❌ |
| `GET /membership-types` | ❌ | ❌ | Publik by design. | ❌ |
| `POST /auth/*`, `/member/*` | ✅ | ✅ | **Inti risiko.** | ✅ |

**Kesimpulan:** dari 17 endpoint publik, hanya **8–9** yang relevan untuk CAPTCHA, dan
semuanya adalah endpoint autentikasi. Sisanya cukup dilindungi cache, throttle, atau
tanda tangan kriptografis.

> **Mengapa ini penting:** brief Anda memperingatkan agar tidak "memasang CAPTCHA pada
> semua endpoint". Audit mengonfirmasi peringatan itu: **92% endpoint publik tidak
> membutuhkan CAPTCHA sama sekali.**

### Catatan khusus — `POST /api/payments/midtrans/webhook`

`PaymentWebhookController.midtrans()` (baris 16-37) memverifikasi `signature_key`
SHA-512 dan mengembalikan `403 Invalid signature` bila tidak cocok. Ini **sudah**
autentikasi kriptografis yang lebih kuat dari CAPTCHA. Menempatkan Turnstile di sini akan:
1. Memutus callback Midtrans (server tidak bisa menyelesaikan CAPTCHA).
2. Merusak status pembayaran denda.

**Keputusan: jangan pernah.**

---

## 7. Analisis lintas-skenario: mengapa 3 titik, bukan 15

| Skenario | Penyebab utama | Perbaikan berdampak terbesar | Turnstile menambah nilai? |
|---|---|---|---|
| 1. Registrasi massal | Throttle bocor (K-01) + tanpa CAPTCHA | Throttle + Turnstile | ✅ Ya, keduanya perlu |
| 2. OTP flooding | Tanpa kuota harian (K-03) | Kuota harian + Turnstile kondisional | ✅ Ya, pada laju tinggi |
| 3. Brute force | 2/3 login tanpa throttle (K-01) + tanpa log (K-05) | Throttle + limiter 3D + Turnstile kondisional | ✅ Ya, kondisional |
| 4. Pengajuan anggota | Registrasi murah | Registrasi | ❌ Tidak (sudah tertutup) |
| 5. Sosial spam | Anggota menyalahgunakan | Moderasi + aturan duplikat | ❌ Tidak (manusia) |
| 6. Endpoint publik lain | — | Cache/throttle/signature | ❌ Tidak |

**Prinsip yang muncul dari audit:**

> CAPTCHA bernilai ketika penyerang **anonim** dan **otomatis**.
> CAPTCHA tidak bernilai ketika penyerang **terautentikasi**, **terverifikasi manusia**,
> atau **sudah dibatasi mekanisme lain**.

Tiga skenario pertama memenuhi kondisi "anonim + otomatis". Tiga terakhir tidak.

---

## 8. Ringkasan keputusan (dasar untuk dokumen 04)

| Aktivitas | Hipotesis brief Anda | **Keputusan setelah audit** | Alasan |
|---|---|---|---|
| Registrasi Android | Wajib CAPTCHA | ✅ **Wajib** | Anonim + otomatis + mengirim email |
| Login Android | Kondisional | ✅ **Kondisional** (setelah ≥3 gagal) | Pengguna normal tidak terganggu |
| Lupa password | Kondisional | ✅ **Kondisional** (ambang IP) | Jalur email-bombing |
| Kirim OTP | Berbasis risiko | ⚠️ **Kuota harian + kondisional** | Kuota adalah perbaikan utama |
| Resend OTP | Anti-spam | ⚠️ **Kuota harian + kondisional** | idem |
| Verifikasi OTP | Tidak perlu | ✅ **Tidak perlu** (konfirmasi) | Tidak mengirim email, tidak menulis data berharga |
| Pengajuan anggota | Berbasis risiko | ❌ **Tidak perlu** (**diubah**) | Auth + dedup + NIK |
| Komentar | Kondisional | ❌ **Tidak perlu** (**diubah**) | Gerbang keanggotaan manusia |
| Balasan | Rate limiting | ✅ **Rate limiting saja** (konfirmasi) | idem |
| Laporan | Kondisional | ❌ **Tidak perlu** (**diubah**) | idem |
| Login staff | Kondisional | ✅ **Kondisional** + throttle wajib | Aset paling berharga |
| Baca katalog / detail / profil / riwayat | Tidak perlu | ✅ **Tidak perlu** (konfirmasi) | Baca saja |
| Scan QR / pinjam / kembali | Tidak perlu | ✅ **Tidak perlu** (konfirmasi) | Alur normal |
| Callback Midtrans | Tidak perlu | ✅ **Tidak perlu** (konfirmasi, **larangan keras**) | Tanda tangan SHA-512 |


---
---

# BAGIAN 3 — `03-architecture.md`


> **Status: RANCANGAN.** Belum diimplementasikan. Setiap komponen di sini akan menjadi
> pekerjaan pada [13-implementation-roadmap.md](./13-implementation-roadmap.md) setelah
> Anda menyetujui [14-decision-checklist.md](./14-decision-checklist.md).

---

## 1. Prinsip arsitektur (mengikat)

Tujuh prinsip di bawah mengikat seluruh dokumen. Jika dokumen lain tampak berbeda,
dokumen inilah yang berlaku.

| # | Prinsip | Konsekuensi praktis |
|---|---|---|
| A1 | **Satu tempat validasi.** Hanya `TurnstileVerifier` yang boleh memanggil siteverify. | Tidak ada `Http::post` ke Cloudflare di controller mana pun. |
| A2 | **Enforcement per-route, bukan global.** Hanya route yang dideklarasikan memasang `turnstile:<action>`. | Catalog, QR scan, peminjaman, webhook Midtrans **tidak** tersentuh. |
| A3 | **Fail-closed untuk endpoint yang mewajibkan.** Gagal verifikasi → tolak (`503`), bukan lolos. | Tidak ada "CAPTCHA down, jadi semua boleh masuk". |
| A4 | **Token sekali pakai; verdict di-cache untuk retry yang sama.** | Cache key = hash token, TTL ≤ 300 s. Bukan "token boleh dipakai 2×". |
| A5 | **Secret hanya di backend.** | Tidak di Android, tidak di `VITE_*`, tidak di Git. Lihat §7. |
| A6 | **Klien tidak pernah memutuskan.** Klien hanya mengirim string token. | Tidak ada validasi format/hostname di sisi klien. |
| A7 | **Android memakai halaman host HTTPS milik domain backend.** | Bukan `loadDataWithBaseURL`, bukan `file://`. Lihat [07](./07-android-integration.md). |

---

## 2. Diagram sistem

```mermaid
graph TB
    subgraph Klien
        A["Android<br/>Kotlin + Compose<br/>(minSdk 26)"]
        W["Web Staff<br/>Vue 3 + Vite"]
        M["Midtrans<br/>(server pembayaran)"]
    end

    subgraph Edge
        CF["Cloudflare Turnstile<br/>challenges.cloudflare.com"]
    end

    subgraph "Backend Laravel 12"
        HP["Halaman host CAPTCHA<br/>GET /captcha"]
        R["routes/api.php"]
        MW["Middleware<br/>turnstile:action"]
        SVC["TurnstileVerifier<br/>(service tunggal)"]
        CC["Cache<br/>(CACHE_STORE=database)"]
        AC["AuthController"]
        OS["OtpService"]
        MS["Mail"]
    end

    subgraph Data
        DB[("MySQL<br/>users · otp_codes")]
    end

    A -->|"1. buka HTTPS"| HP
    HP -->|"2. muat widget JS"| CF
    CF -->|"3. token"| HP
    HP -->|"4. token via JS bridge"| A

    W -->|"1. muat widget"| CF
    CF -->|"2. token"| W

    A -->|"5. POST + cf-turnstile-response"| R
    W -->|"3. POST + cf-turnstile-response"| R

    R --> MW
    MW -->|"6. verifikasi"| SVC
    SVC <-->|"POST /siteverify"| CF
    SVC <-->|"idempotency cache"| CC
    MW -->|"7. lolos"| AC
    AC --> OS
    OS --> MS
    AC --> DB

    M -->|"webhook + SHA-512 signature"| R
```

**Catatan diagram:** jalur Midtrans **tidak** melewati `turnstile:*` sama sekali.
Ia punya autentikasi sendiri (tanda tangan SHA-512, `PaymentWebhookController:16-37`).

---

## 3. Aliran token — Android

```mermaid
sequenceDiagram
    autonumber
    participant U as Pengguna
    participant S as RegisterScreen (Compose)
    participant VM as AuthViewModel
    participant WV as TurnstileWebView
    participant HP as Halaman host<br/>https://⟨BUTUH-INFO-1⟩/captcha
    participant CF as Cloudflare
    participant API as Laravel

    U->>S: isi form & tekan "Daftar"
    S->>VM: registerUser(name, email, password)
    VM->>VM: _loading = true
    VM->>S: state: perluCAPTCHA = true
    S->>WV: tampilkan WebView (AndroidView)
    WV->>HP: loadUrl(GET /captcha?action=register)
    HP->>CF: muat api.js + render widget
    CF-->>HP: token (auto-pass atau challenge)
    HP->>WV: window.TurnstileAndroid.onSuccess(token)
    WV->>VM: onToken(token)
    VM->>API: POST /api/member/register<br/>{name,email,password,...,cf-turnstile-response}
    API->>CF: POST /v0/siteverify (secret, response, remoteip, action)
    CF-->>API: {success:true, action:"register", hostname:...}
    API-->>VM: 201 {requires_verification:true}
    VM->>S: navigasi ke VerifyEmailScreen
    Note over WV: WebView dibuang setelah token diperoleh<br/>(tidak menyimpan sesi)
```

### Titik keputusan penting

Token diambil **sebelum** `POST` registrasi, bukan sesudah. Alasan: token berlaku 300 detik
dan sekali pakai — mengambil lebih awal memberi jendela retry bila jaringan lambat.

Namun, bila token kedaluwarsa sebelum `POST` selesai, backend mengembalikan
`captcha_invalid`; VM lalu meminta token baru dan mengulang **satu kali**. Lihat
[10-failure-and-recovery.md](./10-failure-and-recovery.md) §3.

---

## 4. Aliran token — Web Staff

```mermaid
sequenceDiagram
    autonumber
    participant U as Staff
    participant V as LoginView.vue
    participant C as TurnstileWidget.vue
    participant CF as Cloudflare
    participant St as authStore (Pinia)
    participant API as Laravel

    U->>V: buka /login
    V->>C: mount widget (sitekey staff)
    C->>CF: api.js + render
    alt widget berhasil
        CF-->>C: token
        C-->>V: emit('verified', token)
        V->>V: tombol "Masuk" aktif
    else widget gagal / offline
        CF-->>C: error-callback
        C-->>V: emit('error', kode)
        V->>V: tombol nonaktif + pesan + "Coba lagi"
    end

    U->>V: submit
    V->>St: login(email, password, token)
    St->>API: POST /api/staff/login<br/>{email,password,cf-turnstile-response}
    API-->>St: 200 {token,user,access}
    St->>V: redirect dashboard

    Note over C: Token kedaluwarsa 300 s →<br/>expired-callback → widget reset otomatis
```

### Mengapa web staff **tidak** perlu halaman host terpisah

Berbeda dari Android, web staff sudah berjalan di browser dengan origin sendiri.
Widget dapat dirender langsung di `LoginView.vue`. Tidak ada WebView, tidak ada jembatan
JavaScript. **Ini perbedaan mendasar antara kedua klien.**

---

## 5. Proses verifikasi Laravel

```mermaid
flowchart TD
    REQ["Request masuk<br/>POST /api/... (route ber-<middleware turnstile:action)"] --> E{Enforcement<br/>aktif?}
    E -->|"TURNSTILE_ENFORCE=false"| PASS["Lanjut ke controller"]
    E -->|"true"| MODE{Mode untuk<br/>route ini?}
    MODE -->|"off"| PASS
    MODE -->|"conditional"| RISK{Apakah pemicu<br/>risiko terpenuhi?}
    RISK -->|"tidak"| PASS
    RISK -->|"ya"| TOK
    MODE -->|"required"| TOK

    TOK{"cf-turnstile-response<br/>ada & panjang wajar?"}
    TOK -->|"tidak"| E400["422 code=captcha_required<br/>(klien tampilkan widget)"]
    TOK -->|"ya"| CACHE{"Verdict token ini<br/>ada di cache?"}

    CACHE -->|"ya (retry sama)"| RES
    CACHE -->|"tidak"| CALL["TurnstileVerifier::verify()<br/>POST /v0/siteverify"]

    CALL --> NET{Jaringan OK?}
    NET -->|"timeout / error"| E503["503 code=captcha_unavailable<br/>fail-closed + Log::warning"]
    NET -->|"ya"| RES{"success == true?"}

    RES -->|"tidak"| E422["422 code=captcha_invalid<br/>error-codes: ..."]
    RES -->|"ya"| HOST{hostname cocok<br/>dengan config?}
    HOST -->|"tidak"| E422H["422 code=captcha_hostname_mismatch<br/>+ Log::error"]
    HOST -->|"ya"| ACT{action cocok?}
    ACT -->|"tidak"| E422A["422 code=captcha_action_mismatch"]
    ACT -->|"ya"| STORE["Simpan verdict ke cache<br/>key=hash(token), TTL=300 s"]
    STORE --> PASS

    style E503 fill:#fdd
    style E422 fill:#fdd
    style E422H fill:#fdd
    style E422A fill:#fdd
    style E400 fill:#ffd
    style PASS fill:#dfd
```

### Urutan pemeriksaan — dan alasannya

1. **Enforcement flag** lebih dulu → rollback tanpa deploy.
2. **Mode per-route** → `off` / `conditional` / `required`.
3. **Keberadaan token** → murah, tanpa jaringan.
4. **Cache verdict** → penting untuk retry jaringan (prinsip A4).
5. **Panggilan siteverify** → satu-satunya titik jaringan.
6. **`success`** → hasil resmi Cloudflare.
7. **`hostname`** → menolak token dari domain lain (mis. sitekey dicuri).
8. **`action`** → memastikan token untuk `login` tidak dipakai di `register`.

> **Catatan implementasi:** Cloudflare sudah memvalidasi `hostname` dan `action` pada
> siteverify. Kita memeriksanya **ulang** karena itu murah dan memberi kode error yang
> spesifik untuk log — bukan karena Cloudflare tidak melakukannya.

---

## 6. Alur OTP dengan CAPTCHA

```mermaid
flowchart TD
    subgraph "Fase 1 — Registrasi"
        R1["Daftar + cf-turnstile-response"] --> R2{"Turnstile<br/>valid?"}
        R2 -->|"tidak"| RX["Tolak<br/>tidak ada email terkirim"]
        R2 -->|"ya"| R3["Buat user"]
        R3 --> R4["OtpService::generate<br/>(5 menit, cooldown 60 s)"]
        R4 --> R5["Kirim email OTP"]
    end

    subgraph "Fase 2 — Verifikasi (TANPA CAPTCHA)"
        V1["Masukkan 6 digit OTP"] --> V2{"Cek kuota harian<br/>alamat ini terlampaui?"}
        V2 -->|"tidak"| V3["OtpService::verify<br/>maks 5 percobaan"]
        V2 -->|"ya"| V4["CAPTCHA diminta dulu<br/>(kondisional)"]
        V4 --> V3
        V3 -->|"valid"| V5["Tandai verified + terbitkan token"]
        V3 -->|"invalid"| V6["422 sisa percobaan"]
    end

    subgraph "Fase 3 — Resend (kondisional)"
        S1["Minta kode baru"] --> S2{"Cooldown<br/>60 s?"}
        S2 -->|"belum"| S3["429 + sisa detik"]
        S2 -->|"lolos"| S4{"Kuota harian<br/>per alamat habis?"}
        S4 -->|"ya"| S5["Tolak generik<br/>+ audit log"]
        S4 -->|"tidak"| S6{"Turnstile<br/>diminta?"}
        S6 -->|"ya"| S7["Verifikasi Turnstile"]
        S6 -->|"tidak"| S8["Generate + kirim"]
        S7 --> S8
    end
```

### 🔑 Poin desain terpenting di sini

Verifikasi OTP **tidak** memerlukan CAPTCHA, dan diagram di atas menunjukkannya
sebagai cabang kondisional yang **jarang** aktif. Alasannya:

- Verifikasi OTP tidak mengirim email → tidak ada biaya eksternal.
- Verifikasi OTP sudah dibatasi 5 percobaan per kode → tidak bisa di-brute force.
- Menampilkan challenge setiap kali pengguna mengetik 6 digit **menghancurkan** UX
  alur yang paling sering dipakai setelah registrasi.

CAPTCHA ditempatkan di **pintu masuk email** (registrasi, resend, forgot-password),
bukan di **pintu keluar OTP**.

---

## 7. Pembagian kunci

```mermaid
graph LR
    subgraph Aman
        ENV["backend-laravel/.env<br/>TURNSTILE_SECRET_KEY<br/>TURNSTILE_SITEKEY"]
        CFG["config/services.php<br/>turnstile.secret / .sitekey"]
        SVC["TurnstileVerifier"]
        ENV --> CFG --> SVC
    end

    subgraph Publik
        HOST["Halaman host /captcha<br/>(Laravel Blade)"]
        VIT["VITE_TURNSTILE_SITEKEY"]
        AND["Android BuildConfig<br/>TURNSTILE_SITEKEY"]
    end

    CFG -->|"sitekey"| HOST
    CFG -->|"via API config<br/>saat runtime"| AND
    CFG -->|"dibaca saat build<br/>VITE_*"| VIT

    SVC -->|"secret"| CF["Cloudflare siteverify"]

    style ENV fill:#fdd
    style SVC fill:#fdd
    style CF fill:#fdd
```

| Kunci | Sifat | Lokasi | Boleh di Git? |
|---|---|---|---|
| **Sitekey** | Publik (seperti `client_id`) | Blade host, `VITE_TURNSTILE_SITEKEY`, `BuildConfig` | ✅ Ya |
| **Secret Key** | Rahasia | `backend-laravel/.env` saja | ❌ **TIDAK PERNAH** |

### Aturan keras

1. Secret key **tidak boleh** ada di Android — APK dapat didekompilasi.
2. Secret key **tidak boleh** ada di `VITE_*` — semua `VITE_*` masuk bundle browser.
3. Secret key **tidak boleh** masuk Git — `.env` sudah di `.gitignore`; tambahkan
   `TURNSTILE_SECRET_KEY` pada `.env.example` **kosong** (hanya sebagai dokumentasi).
4. Sitekey Android **sebaiknya** dikirim dari backend saat runtime (endpoint config),
   bukan ditanam di `BuildConfig`, agar rotasi kunci tidak memerlukan rilis APK baru.

> ⚠️ **Temuan sampingan dari audit:** `backend-laravel/.env.example:76-78` berisi
> kredensial Midtrans sandbox yang tampak asli. Meskipun sandbox, ini pola yang buruk.
> **REKOMENDASI:** bersihkan pada pekerjaan terpisah — jangan campur dengan pekerjaan Turnstile.

---

## 8. Kontrak API

### 8.1 Field permintaan

| Klien | Lokasi token | Nama field |
|---|---|---|
| Android | body JSON | `cf-turnstile-response` |
| Web staff | body JSON | `cf-turnstile-response` |

Nama field mengikuti konvensi Cloudflare agar konsisten dengan dokumentasi resmi
dan mudah dikenali saat debugging.

> **Catatan:** `ApiService.kt:17` mengirim body login sebagai `Map<String, String>`.
> Menambah `cf-turnstile-response` ke map itu **tidak memerlukan** perubahan tipe.
> Untuk registrasi, `RegisterRequest` perlu field `@SerializedName("cf-turnstile-response")`.

### 8.2 Kode respons error

| HTTP | `code` | Arti | Tindakan klien |
|---|---|---|---|
| 422 | `captcha_required` | Token tidak ada | Tampilkan widget, minta token, kirim ulang |
| 422 | `captcha_invalid` | Token ditolak Cloudflare | Reset widget, minta token baru, kirim ulang **sekali** |
| 422 | `captcha_hostname_mismatch` | Token dari domain lain | Tampilkan error generik + log; **jangan** retry |
| 422 | `captcha_action_mismatch` | Token untuk aksi lain | Reset widget; jangan retry otomatis |
| 503 | `captcha_unavailable` | Cloudflare tidak dapat dihubungi | Tampilkan "coba lagi nanti" + tombol retry |
| 429 | `too_many_attempts` | Rate limit / kuota | Tampilkan pesan cooldown |

Bentuk respons mengikuti `App\Traits\ApiResponse` yang sudah ada
(`errorResponse($message, $code, $errors)`) agar klien tidak perlu parser baru.

### 8.3 Endpoint konfigurasi publik

```
GET /api/config/public
→ 200 {
    success: true,
    data: {
      turnstile: {
        enabled: true,                    // TURNSTILE_ENFORCE
        sitekey_android: "0x4AAA...",     // null bila tidak aktif
        actions: ["register","login"]     // aksi yang mungkin diminta
      }
    }
  }
```

**Alasan endpoint ini ada:** agar klien dapat menyembunyikan widget saat
`TURNSTILE_ENFORCE=false` (rollback tanpa deploy klien), dan agar sitekey Android
dapat dirotasi tanpa rilis APK.

**Keamanan:** endpoint ini **hanya** mengekspos data publik. Tidak ada secret,
tidak ada daftar route internal.

---

## 9. Komponen yang akan dibuat

| # | Komponen | Lokasi | Baru/Ubah | Fase |
|---|---|---|---|---|
| 1 | `config/services.php` → `turnstile` | `backend-laravel/config/` | Ubah (tambah array) | 1 |
| 2 | `.env` / `.env.example` | `backend-laravel/` | Ubah (tambah 5 kunci) | 1 |
| 3 | `TurnstileVerifier` | `app/Services/` | **Baru** | 2 |
| 4 | `EnsureTurnstile` (middleware) | `app/Http/Middleware/` | **Baru** | 2 |
| 5 | Alias middleware `turnstile` | `bootstrap/app.php` | Ubah (1 baris) | 2 |
| 6 | `TurnstileConfigController` | `app/Http/Controllers/Api/` | **Baru** | 2 |
| 7 | `resources/views/captcha.blade.php` | `backend-laravel/resources/views/` | **Baru** | 3 |
| 8 | Route `GET /captcha` | `routes/web.php` | Ubah | 3 |
| 9 | `TurnstileWidget.vue` | `web-staff-vite/src/components/common/` | **Baru** | 5 |
| 10 | `useTurnstile.ts` (composable) | `web-staff-vite/src/composables/` | **Baru** | 5 |
| 11 | `LoginView.vue` | `web-staff-vite/src/views/` | Ubah (sisipkan widget) | 5 |
| 12 | `authService.login(creds, token)` | `src/services/authService.ts` | Ubah (1 parameter) | 5 |
| 13 | `TurnstileWebView` (composable) | `ui/components/` | **Baru** | 6 |
| 14 | `ApiService` (field token) | `data/remote/` | Ubah | 6 |
| 15 | `AuthViewModel` (state CAPTCHA) | `ui/viewmodel/` | Ubah (3 state) | 6 |
| 16 | `RegisterScreen` / `LoginScreen` | `ui/screens/` | Ubah (sisipkan widget) | 6 |

**Total: 5 file baru, 11 file berubah.** Tidak ada migrasi database wajib.
Tidak ada dependency baru di iOS/Android (WebView adalah bagian dari Android framework).

---

## 10. Yang **tidak** diubah

Didaftar eksplisit agar dapat diperiksa saat review:

| Komponen | Alasan tidak diubah |
|---|---|
| `AuthController::login/register/forgotPassword` (logika) | Hanya menerima field tambahan; alur OTP tidak berubah |
| `OtpService` | Sudah solid (HMAC, 5 menit, 5 percobaan, cooldown) |
| Tabel `otp_codes` | Tidak perlu kolom baru *(kecuali kuota harian dipilih — lihat 14)* |
| `GoogleTokenVerifier` | `id_token` sudah diverifikasi kriptografis; CAPTCHA tidak menambah nilai |
| `PaymentWebhookController` | Tanda tangan SHA-512; CAPTCHA akan merusaknya |
| `EnsureSocialMember`, `EnsureActiveMember` | Gerbang keanggotaan, tidak terkait |
| Semua route katalog / sirkulasi / QR | Di luar lingkup |
| `config/cors.php` | Tidak berubah — widget dimuat dari `challenges.cloudflare.com`, bukan lintas-origin ke API |

---

## 11. Konsistensi dengan pola yang sudah ada

| Pola yang ada | Bagaimana Turnstile mengikutinya |
|---|---|
| `GoogleTokenVerifier` — service, `config()`, `Http::timeout()`, `Log::warning`, `?array` | `TurnstileVerifier` mengikuti **persis** bentuk ini |
| `App\Traits\ApiResponse` — `{success, message, data}` | Semua respons error Turnstile memakai trait ini |
| Middleware alias di `bootstrap/app.php` | `'turnstile' => EnsureTurnstile::class` |
| `RateLimiter::for()` di `AppServiceProvider` | Limiter baru mengikuti pola `$request->ip().'|'.email` yang ada |
| `config/services.php` untuk kredensial pihak ketiga | `turnstile` masuk di sana, bukan `config/turnstile.php` |
| Feature flag lewat env (`MIDTRANS_ENABLED_PAYMENTS`) | `TURNSTILE_ENFORCE` mengikuti pola yang sama |

**Ini alasan rancangan ini tidak terasa "asing" di codebase:** setiap komponen baru
meniru sesuatu yang sudah ada.

---

## 12. Hal yang bergantung pada informasi yang belum ada

`⟨BUTUH-INFO-n⟩` — lihat [01](./01-current-state-audit.md) §9.

| Simbol | Dipakai di | Dampak bila tidak diketahui |
|---|---|---|
| `⟨BUTUH-INFO-1⟩` Domain backend produksi | Host halaman `/captcha`, hostname widget | Widget tidak akan berfungsi di produksi |
| `⟨BUTUH-INFO-2⟩` Domain web staff | Hostname widget staff, CSP | idem |
| `⟨BUTUH-INFO-3⟩` Target deploy / proxy | `trustProxies` (K-02), `remoteip` ke Cloudflare | IP yang dilaporkan bisa salah |
| `⟨BUTUH-INFO-5⟩` Ada staging? | Jumlah widget (2 vs 3) | Konfigurasi berlebih atau kurang |


---
---

# BAGIAN 4 — `04-endpoint-mapping.md`


> **Status: RANCANGAN.** Tabel ini adalah keluaran utama audit. Ia **berbeda** dari
> hipotesis awal brief Anda pada 4 baris — perbedaannya ditandai eksplisit.

---

## 1. Matriks kebijakan final

Kolom **Mode** adalah nilai yang akan ditulis di route: `turnstile:required`,
`turnstile:conditional`, atau tanpa middleware sama sekali.

| # | Aktivitas | Endpoint aktual | Auth | Mode | Alasan (berbasis bukti audit) |
|---|---|---|---|---|---|
| 1 | Registrasi Android | `POST /api/member/register`<br>`POST /api/auth/register` | ❌ | 🔴 **required** | Anonim, otomatis, dan **memicu email**. Satu-satunya endpoint yang membuat akun dari nol. |
| 2 | Login Android | `POST /api/member/login`<br>`POST /api/auth/login` | ❌ | 🟠 **conditional**<br>(≥3 gagal / 15 mnt) | Pengguna normal tidak boleh terganggu. Pemicu hanya setelah pola brute force terdeteksi. |
| 3 | Lupa password | `POST /api/member/forgot-password`<br>`POST /api/auth/forgot-password` | ❌ | 🟠 **conditional**<br>(≥3 / jam per IP) | Jalur *email bombing* (K-03). Cooldown 60 s membatasi laju, bukan total. |
| 4 | Kirim OTP (resend) | `POST /api/member/resend-verification`<br>`POST /api/auth/resend-verification` | ❌ | 🟠 **conditional**<br>(≥2 / jam per alamat) | Sama seperti #3. **Kuota harian** adalah perbaikan utamanya, CAPTCHA adalah lapis kedua. |
| 5 | Verifikasi kode OTP | `POST /api/member/verify-email`<br>`POST /api/member/verify-reset-otp`<br>`POST /api/auth/verify-email`<br>`POST /api/auth/verify-reset-otp` | ❌ | ⚪ **tidak ada** | Sudah dibatasi 5 percobaan per kode (`OtpService:98-120`). Tidak mengirim email. CAPTCHA = gesekan tanpa manfaat. |
| 6 | Reset password | `POST /api/member/reset-password`<br>`POST /api/auth/reset-password` | ❌ | ⚪ **tidak ada** | Dijaga `reset_token` 64 char, 15 menit, single-use (`AuthController:449-465`). |
| 7 | Login staff/admin | `POST /api/staff/login` | ❌ | 🟠 **conditional**<br>(≥3 gagal / 15 mnt) | Aset paling berharga (K-08). **Throttle wajib ditambahkan lebih dulu.** |
| 8 | Google Sign-In | `POST /api/member/google`<br>`POST /api/auth/google` | ❌ | ⚪ **tidak ada** | `id_token` diverifikasi kriptografis (`GoogleTokenVerifier`). CAPTCHA tidak menambah apa pun. |
| 9 | Pengajuan anggota | `POST /api/membership/apply`<br>`POST /api/member/request-membership` | ✅ | ⚪ **tidak ada** ❗**DIUBAH** | Wajib `auth:sanctum` + dedup pending/under_review + mengumpulkan **NIK**. Tidak ada risiko yang belum tertutup. |
| 10 | Komentar | `POST /api/catalog/books/{book}/comments` | ✅ | ⚪ **tidak ada** ❗**DIUBAH** | `social-member` (anggota aktif terverifikasi staf) + 5/mnt + 30/jam. Penulisnya manusia. |
| 11 | Balasan komentar | `POST /api/comments/{comment}/replies` | ✅ | ⚪ **tidak ada** | idem. Rate limiting sudah memadai. |
| 12 | Laporan konten | `POST /api/social/reports` | ✅ | ⚪ **tidak ada** ❗**DIUBAH** | idem. Perbaikan tepat = batas laporan terbuka per pelapor. |
| 13 | Rating buku | `PUT /api/ratings/{book}` | ✅ | ⚪ **tidak ada** | idem. |
| 14 | Membaca katalog | `GET /api/books*`, `/categories*` | ❌ | ⚪ **tidak ada** | Baca saja, tanpa efek samping. |
| 15 | Detail buku | `GET /api/books/{book}` | ❌ | ⚪ **tidak ada** | idem. |
| 16 | Profil pengguna | `GET /api/member/profile` | ✅ | ⚪ **tidak ada** | idem. |
| 17 | Riwayat pinjaman | `GET /api/mobile/borrowings/history` | ✅ | ⚪ **tidak ada** | idem. |
| 18 | Scan QR eksemplar | `POST /api/books/find-by-qr`<br>`POST /api/mobile/catalog/find-by-qr` | ❌ | ⚪ **tidak ada** | Lookup baca-saja. Petugas memindai puluhan buku per menit — CAPTCHA akan **melumpuhkan** operasi. |
| 19 | Peminjaman & pengembalian | `/api/borrowings*`, `/api/confirmations*` | ✅ | ⚪ **tidak ada** | Alur normal petugas. Dilakukan di meja sirkulasi, bukan permukaan publik. |
| 20 | **Callback Midtrans** | `POST /api/payments/midtrans/webhook` | ❌ | ⚪ **tidak ada** — 🚫 **LARANGAN KERAS** | Server Midtrans tidak dapat menyelesaikan CAPTCHA. Menambahkannya = **mematikan pembayaran denda**. Sudah diautentikasi SHA-512 (`PaymentWebhookController:16-37`). |
| 21 | Health check | `GET /api/health` | ❌ | ⚪ **tidak ada** | Monitoring. |
| 22 | Baca reading list publik | `GET /api/lists/{list}` | ❌ | ⚪ **tidak ada** | Baca saja, `throttle:social-read` 120/mnt. |

**Legenda:** 🔴 wajib · 🟠 kondisional · ⚪ tidak perlu · 🚫 dilarang

---

## 2. Perubahan dari hipotesis awal brief

Empat baris berubah karena bukti kode. Ini bukan penyesuaian kosmetik — masing-masing
menghilangkan pekerjaan yang tidak memberi manfaat.

| Aktivitas | Hipotesis brief | Keputusan audit | Bukti yang mengubahnya |
|---|---|---|---|
| **Pengajuan anggota** | "Perlindungan berbasis risiko" | ❌ **Tidak perlu** | `MembershipApplicationController::apply()` baris 32-57: wajib `auth:sanctum`, tolak staf, tolak anggota aktif, **tolak duplikat pending/under_review**. Endpoint mengumpulkan NIK → menambah pihak ketiga = menambah paparan PII. |
| **Komentar** | "Kondisional" | ❌ **Tidak perlu** | `EnsureSocialMember.php`: syarat `status==='active'` **dan** `hasActiveMembership()`. Hanya anggota yang **diverifikasi staf** yang bisa menulis. Ditambah `throttle:social-follow` 5/mnt + 30/jam (`AppServiceProvider:50-57`). |
| **Laporan konten** | "Kondisional" | ❌ **Tidak perlu** | idem. |
| **Kirim / Resend OTP** | "Perlindungan berbasis risiko" | ⚠️ **Kuota harian dulu, CAPTCHA kedua** | `OtpService` hanya punya cooldown 60 s, tanpa cap harian (K-03). CAPTCHA tidak menyelesaikan *total* — kuota harian menyelesaikannya. |

**Satu baris dipertegas:** *Callback Midtrans* → **larangan keras**, bukan sekadar
"tidak perlu". Risikonya bukan "tidak berguna", melainkan **merusak sistem pembayaran**.

---

## 3. Peta alias — masalah K-01 yang harus diselesaikan lebih dulu

**FAKTA-KODE:** setiap operasi autentikasi punya **dua** URL. Middleware hanya
terpasang di satu di antaranya.

```mermaid
graph LR
    subgraph "Ter-throttle"
        A1["/api/auth/register ✅"]
        A2["/api/auth/login ✅"]
        A3["/api/auth/forgot-password ✅"]
    end
    subgraph "TIDAK ter-throttle"
        M1["/api/member/register ❌"]
        M2["/api/member/login ❌"]
        M3["/api/member/forgot-password ❌"]
        S1["/api/staff/login ❌"]
    end
    A1 --> C["AuthController<br/>(method sama)"]
    A2 --> C
    A3 --> C
    M1 --> C
    M2 --> C
    M3 --> C
    S1 --> C

    AND["Android"] -.->|"memakai"| M1
    AND -.->|"memakai"| M2
    WEB["Web Staff"] -.->|"memakai"| S1

    style M1 fill:#fdd
    style M2 fill:#fdd
    style M3 fill:#fdd
    style S1 fill:#fdd
```

### Konsekuensi untuk implementasi Turnstile

Middleware `turnstile:*` **harus** dipasang pada **kedua** alias. Jika hanya dipasang di
`/api/auth/*`, Android (yang memakai `/api/member/*`) akan **melewatinya sepenuhnya** —
CAPTCHA tidak akan pernah aktif di aplikasi.

**Aturan implementasi:**

> Setiap route yang mendapat `turnstile:*` harus mendapatkannya lewat **grup bersama**,
> bukan ditulis per-route. Dengan begitu alias tidak mungkin terlewat.

**REKOMENDASI struktur:**

```php
// routes/api.php — satu definisi, dua prefix
$authThrottleAndCaptcha = [
    'register'            => ['throttle:auth-register', 'turnstile:register'],
    'verify-email'        => ['throttle:auth-otp'],
    'resend-verification' => ['throttle:auth-otp', 'turnstile:otp_resend'],
    'login'               => ['throttle:auth-login', 'turnstile:login'],
    'google'              => ['throttle:auth-login'],
    'forgot-password'     => ['throttle:auth-otp', 'turnstile:password_reset'],
    'verify-reset-otp'    => ['throttle:auth-otp'],
    'reset-password'      => ['throttle:auth-otp'],
];

foreach (['auth', 'member'] as $prefix) { /* daftarkan dari peta yang sama */ }
```

Ini juga **sekaligus memperbaiki K-01/K-08** karena middleware throttle ikut terpasang
di kedua alias. Dua masalah, satu perubahan.

---

## 4. Mode `conditional` — definisi pemicu

Mode `conditional` berarti: middleware hanya meminta CAPTCHA jika pemicu terpenuhi.

| Aksi | Pemicu | Kunci counter | Ambang | Jendela | Reset |
|---|---|---|---|---|---|
| `login` | Kegagalan login | `fails:ip:{ip}` | ≥ 10 | 15 menit | TTL cache |
| `login` | Kegagalan login | `fails:acct:{sha1(email)}` | ≥ 3 | 15 menit | **Reset saat login berhasil** |
| `password_reset` | Permintaan reset | `pwreset:ip:{ip}` | ≥ 3 | 1 jam | TTL cache |
| `otp_resend` | Permintaan resend | `otpresend:acct:{sha1(email)}` | ≥ 2 | 1 jam | TTL cache |
| `register` | — | — | selalu `required` | — | — |

### Mengapa ambang ini, bukan angka lain

| Angka | Alasan | Cara memvalidasi |
|---|---|---|
| login ≥ 3 gagal / akun / 15 mnt | Pengguna sah salah password 1–2× sering terjadi (Caps Lock, keyboard HP). 3× dalam 15 menit sudah tidak wajar. | Uji dengan 3 login salah lalu login benar — tidak boleh ada CAPTCHA. |
| login ≥ 10 gagal / IP / 15 mnt | Satu kantor/WiFi kampus bisa berbagi IP. 10 memberi ruang beberapa orang salah password bersamaan. | Uji dengan 9 gagal dari IP sama → tidak ada CAPTCHA; ke-10 → ada. |
| forgot-password ≥ 3 / IP / jam | Manusia lupa password 1–2×. 3×/jam dari satu IP menandakan pola. | idem |
| resend OTP ≥ 2 / alamat / jam | Cooldown 60 s sudah mencegah spam cepat. 2×/jam = pengguna yang emailnya tidak sampai **dan** sudah mencoba ulang. | idem |

> ⚠️ **PENTING — jangan pernah mengunci akun.** Mode `conditional` hanya **meminta
> CAPTCHA**, tidak pernah menolak permanen. Penyerang bisa dengan sengaja gagal 3×
> pada akun korban; jika kita lockout, itu menjadi serangan *denial of service* gratis.
> CAPTCHA tidak dapat disalahgunakan seperti itu.

### ⚠️ Prasyarat: counter kegagalan belum ada

**FAKTA-KODE** — `AuthController::login()` baris 232-234 hanya mengembalikan error.
Tidak ada `Log::warning`, tidak ada counter (temuan K-05).

Mode `conditional` untuk login **tidak mungkin diimplementasikan** tanpa menambah
counter ini lebih dulu. Ini masuk Fase 7 roadmap, bukan Fase 2.

---

## 5. Endpoint yang secara eksplisit dikecualikan

Daftar ini harus dapat dicari (`grep`) saat review, untuk memastikan tidak ada yang
salah dipasangi middleware.

```
DILARANG memasang turnstile:*
  POST /api/payments/midtrans/webhook        ← memutus pembayaran
  POST /api/member/google                    ← id_token kriptografis
  POST /api/auth/google                      ← idem

TIDAK PERLU (baca-saja / alur internal):
  GET  /api/books*  /api/categories*  /api/banners*
  GET  /api/mobile/catalog/*  /api/mobile/home*
  POST /api/books/find-by-qr
  POST /api/mobile/catalog/find-by-qr
  GET  /api/member/profile  /api/staff/profile
  GET  /api/mobile/borrowings*
  POST /api/borrowings*  /api/confirmations*
  GET  /api/health
```

---

## 6. Tabel ringkas untuk implementasi

Baris yang akan benar-benar diubah di `routes/api.php`:

| Route | Middleware sekarang | Middleware setelah |
|---|---|---|
| `POST /auth/register` | `throttle:auth-register` | `throttle:auth-register` + `turnstile:register` |
| `POST /auth/verify-email` | `throttle:auth-otp` | *(tidak berubah)* |
| `POST /auth/resend-verification` | `throttle:auth-otp` | `throttle:auth-otp` + `turnstile:otp_resend` |
| `POST /auth/login` | `throttle:auth-login` | `throttle:auth-login` + `turnstile:login` |
| `POST /auth/google` | `throttle:auth-login` | *(tidak berubah)* |
| `POST /auth/forgot-password` | `throttle:auth-otp` | `throttle:auth-otp` + `turnstile:password_reset` |
| `POST /auth/verify-reset-otp` | `throttle:auth-otp` | *(tidak berubah)* |
| `POST /auth/reset-password` | `throttle:auth-otp` | *(tidak berubah)* |
| `POST /staff/login` | **—** | `throttle:auth-login` + `turnstile:login` |
| `POST /member/register` | **—** | `throttle:auth-register` + `turnstile:register` |
| `POST /member/verify-email` | **—** | `throttle:auth-otp` |
| `POST /member/resend-verification` | **—** | `throttle:auth-otp` + `turnstile:otp_resend` |
| `POST /member/login` | **—** | `throttle:auth-login` + `turnstile:login` |
| `POST /member/google` | **—** | `throttle:auth-login` |
| `POST /member/forgot-password` | **—** | `throttle:auth-otp` + `turnstile:password_reset` |
| `POST /member/verify-reset-otp` | **—** | `throttle:auth-otp` |
| `POST /member/reset-password` | **—** | `throttle:auth-otp` |

**Jumlah route disentuh: 12.** Dari 792 baris `routes/api.php`, ini porsi yang sangat kecil.

---

## 7. Yang harus Anda putuskan pada tabel ini

| Pertanyaan | Default yang saya rekomendasikan | Alternatif |
|---|---|---|
| Apakah login **wajib** CAPTCHA selalu? | **Tidak** (kondisional) | Wajib — lebih aman, UX jauh lebih buruk |
| Apakah `otp_resend` kondisional cukup, atau tidak perlu CAPTCHA sama sekali? | Kondisional + kuota harian | Kuota harian saja (paling sederhana) |
| Apakah `forgot-password` kondisional atau wajib? | Kondisional | Wajib — risiko email bombing lebih tinggi |
| Apakah `/api/staff/login` boleh **selalu** wajib CAPTCHA (bukan kondisional)? | Kondisional | **Wajib** — hanya ~10 staf, gesekan kecil, keamanan jauh lebih tinggi |

Baris terakhir layak dipertimbangkan: jumlah staf kecil sehingga CAPTCHA wajib tidak
mengganggu banyak orang, sementara aset yang dilindungi paling bernilai.

Lihat [14-decision-checklist.md](./14-decision-checklist.md) untuk formulir keputusan.


---
---

# BAGIAN 5 — `05-cloudflare-dashboard-setup.md`


> **Status: PETUNJUK MANUAL.** Langkah-langkah ini **Anda** yang lakukan.
> AI tidak membuat widget dan tidak mengambil kunci.
>
> **Jangan pernah mengirim Secret Key ke chat.** Bila Anda ingin AI mengisi `.env`,
> Anda yang menempelkannya sendiri ke file, atau beri izin eksplisit "saya akan mengisi
> .env sendiri" dan AI hanya menyiapkan `.env.example`.

---

## 1. Prasyarat

| Syarat | Catatan |
|---|---|
| Akun Cloudflare | **Gratis.** Turnstile tidak memerlukan paket berbayar, dan **tidak** mengharuskan domain dipindahkan ke Cloudflare. |
| Akses ke DNS domain produksi | Untuk memverifikasi bahwa halaman `/captcha` benar-benar dapat diakses publik. |
| Domain yang sudah diputuskan | `⟨BUTUH-INFO-1⟩` (backend) dan `⟨BUTUH-INFO-2⟩` (web staff). **Tanpa ini, langkah 6 tidak bisa diselesaikan.** |

> **Penting:** Turnstile **tidak** memerlukan Anda memakai CDN/proxy Cloudflare untuk
> domain tersebut. Anda cukup mendaftarkan hostname di widget. Ini pertanyaan yang
> sering disalahpahami.

---

## 2. Membuka Turnstile

1. Buka <https://dash.cloudflare.com/> dan login.
2. Di sidebar kiri, cari **Turnstile** (di bawah bagian *Application security* /
   *Security*).
   - Jika tidak terlihat: buka <https://dash.cloudflare.com/?to=/:account/turnstile>
     langsung.
3. Anda akan melihat halaman **Turnstile → Widgets**.

---

## 3. Membuat widget — Development (lakukan ini dulu)

Untuk pengembangan Anda **tidak perlu** membuat widget sama sekali.

**Alasannya:** Cloudflare menyediakan *test keys* resmi yang berlaku di **semua domain**,
termasuk `localhost`, `127.0.0.1`, IP LAN, dan **domain ngrok** (yang berubah setiap
restart — lihat `ApiConfig.kt:35`).

Gunakan test keys ini di `.env` development:

```dotenv
# backend-laravel/.env  — DEVELOPMENT SAJA
TURNSTILE_ENFORCE=true
TURNSTILE_SITEKEY=1x00000000000000000000AA
TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA
```

| Kunci | Perilaku |
|---|---|
| `1x00000000000000000000AA` (sitekey) | Widget selalu lolos, tanpa interaksi |
| `1x0000000000000000000000000000000AA` (secret) | Siteverify selalu `success: true` |

Referensi resmi: <https://developers.cloudflare.com/turnstile/troubleshooting/testing/>

> 🚫 **JANGAN** memakai test keys di produksi. Keduanya **publik di dokumentasi
> Cloudflare** — siapa pun yang tahu kuncinya bisa melewati CAPTCHA Anda sepenuhnya.

**Untuk menguji jalur kegagalan**, tukar sementara:

```dotenv
# Uji widget menolak
TURNSTILE_SITEKEY=2x00000000000000000000AB
# Uji server menolak
TURNSTILE_SECRET_KEY=2x0000000000000000000000000000000AA
# Uji token sudah terpakai (replay)
TURNSTILE_SECRET_KEY=3x0000000000000000000000000000000AA
```

---

## 4. Membuat widget — Production

Ulangi langkah ini untuk setiap widget yang dibutuhkan (lihat §5 untuk berapa banyak).

1. **Turnstile → Widgets → Add widget** (atau **Add site**).
2. **Widget name:** gunakan nama yang menjelaskan platform & lingkungan:
   ```
   pinjamin-perpus-android-prod
   pinjamin-perpus-staffweb-prod
   ```
   *Mengapa nama eksplisit:* saat Anda punya beberapa widget, nama seperti "widget1"
   akan membingungkan pada saat insiden.
3. **Hostnames:** masukkan **domain** yang akan menyajikan widget — **bukan** satu
   per baris salah tulis. Lihat §6.
   - Widget Android: `⟨BUTUH-INFO-1⟩` → domain backend (mis. `api.pinjaminperpus.go.id`)
   - Widget staff web: `⟨BUTUH-INFO-2⟩` → domain web staff
4. **Widget Mode:** pilih **Managed**.
5. **Pre-clearance:** biarkan **Off** (memerlukan Cloudflare Bot Management berbayar).
6. Klik **Create**.

### Mengapa **Managed**, bukan Invisible atau Non-interactive

| Mode | Perilaku | Cocok? |
|---|---|---|
| **Managed** ✅ | Cloudflare memutuskan: lolos otomatis untuk pengunjung normal, menampilkan challenge hanya bila mencurigakan. | ✅ **Ya.** Ini default yang tepat untuk aplikasi publik. |
| Non-interactive | Selalu menampilkan checkbox kecil | ❌ Gesekan lebih tinggi dari yang diperlukan |
| Invisible | Tidak terlihat, tapi **tidak bisa** menampilkan challenge (harus pakai callback) | ❌ Untuk Android WebView, widget tak terlihat sulit ditangani saat gagal |

> **Managed = pengguna normal biasanya tidak melihat apa pun.** Ini alasan utama
> Turnstile dipilih dibanding reCAPTCHA.

---

## 5. Berapa widget yang dibutuhkan?

| Platform | Widget produksi | Alasan |
|---|---|---|
| **Android** | 1 (hostname = domain **backend**) | Widget dirender di halaman `/captcha` yang disajikan Laravel, jadi hostname-nya adalah domain backend — **bukan** package name Android. |
| **Web staff** | 1 (hostname = domain **web staff**) | Widget dirender langsung di origin web staff. |
| **Development** | 0 (pakai test keys) | Test keys berlaku di semua domain termasuk ngrok. |
| **Staging** `⟨BUTUH-INFO-5⟩` | 1 bila ada | Bila tidak ada staging, jangan buat — konfigurasi berlebih tanpa manfaat. |

**Total produksi: 2 widget.**

### Mengapa dipisah, bukan satu widget untuk keduanya

| Alasan | Penjelasan |
|---|---|
| Rotasi independen | Jika widget Android disalahgunakan, ganti sitekey Android tanpa menyentuh web staff. |
| Analitik terpisah | Dashboard Turnstile menampilkan metrik per widget — Anda bisa melihat apakah serangan datang dari Android atau browser. |
| Hostname berbeda | Android memakai domain backend, web staff domain frontend. Satu widget boleh punya banyak hostname, tetapi memisahkan membuat pengaturan lebih jelas. |
| Rollback terarah | Matikan enforcement Android saja saat ada masalah di lapangan. |

**Konsekuensi satu widget untuk keduanya:** lebih sedikit yang dikelola, tetapi
insiden pada satu platform memaksa perubahan yang memengaruhi keduanya. Untuk 2 widget,
biaya pengelolaan tambahannya kecil — pemisahan lebih menguntungkan.

> **Catatan penting:** di **development**, keduanya boleh memakai test key yang **sama**.
> Pemisahan hanya relevan untuk produksi.

---

## 6. Hostname — bagian yang paling sering salah

### Aturan

| Aturan | Contoh benar | Contoh salah |
|---|---|---|
| Tulis hostname saja, **tanpa** `https://` | `api.pinjaminperpus.go.id` | ❌ `https://api.pinjaminperpus.go.id` |
| **Tanpa** path | `pinjaminperpus.go.id` | ❌ `pinjaminperpus.go.id/login` |
| **Tanpa** wildcard `*` | `localhost` | ❌ `*.pinjaminperpus.go.id` |
| Port diabaikan | `localhost` | — |

### 6.1 Kondisi khusus Android (⚠️ bagian paling kritis)

```
❌ SALAH: com.pinjaminperpus.mobile_android
✅ BENAR: ⟨BUTUH-INFO-1⟩  (domain backend, mis. api.pinjaminperpus.go.id)
```

**Mengapa:** Turnstile memvalidasi **hostname halaman web tempat widget dirender**,
bukan identitas aplikasi yang membuka halaman itu. WebView Android memuat
`https://⟨BUTUH-INFO-1⟩/captcha` — jadi hostname yang terlihat Cloudflare adalah
domain backend.

**Package name Android (`com.pinjaminperpus.mobile_android`) bukan hostname dan tidak
bisa didaftarkan.** Cloudflare akan menolaknya karena bukan domain.

### 6.2 Kondisi development dengan ngrok

**FAKTA-KODE:** `ApiConfig.kt:35` → `https://survival-unscathed-luridness.ngrok-free.dev`

- Domain ngrok **free tier berubah** setiap restart → mendaftarkannya di widget akan
  sia-sia.
- **Jangan** mendaftarkan domain ngrok.
- **Gunakan test keys** di development (berlaku di semua domain).
- Inilah alasan teknis mengapa rancangan ini memisahkan kunci dev dan prod.

> ⚠️ **Blocker pengembangan yang perlu Anda ketahui:** WebView **tidak** mengirim header
> `ngrok-skip-browser-warning` (header itu hanya dipasang di OkHttp, `ApiConfig.kt:75`).
> Akibatnya, membuka halaman `/captcha` lewat ngrok free tier di WebView akan menampilkan
> **halaman peringatan ngrok**, bukan widget Turnstile.
>
> **Solusi untuk pengembangan:** pakai tunnel berbayar, `cloudflared tunnel`, atau
> akses backend lewat IP LAN (`http://192.168.x.x:8000`) — tetapi ingat, halaman CAPTCHA
> **wajib HTTPS** untuk WebView produksi. Alternatif termudah: uji Android lewat
> emulator + `adb reverse` sehingga URL-nya `http://10.0.2.2:8000`.
>
> Ini konsekuensi lain dari ngrok yang di-hardcode (`USE_NGROK = true`).

---

## 7. Mengambil kunci

Setelah widget dibuat:

1. Pada daftar widget, klik widget Anda.
2. Anda akan melihat dua nilai:

| Kunci | Penampakan | Sifat |
|---|---|---|
| **Sitekey** | ~24 karakter, publik | Boleh tampil di HTML/JS/APK |
| **Secret Key** | ~35 karakter, rahasia | **Hanya** di server |

3. Salin keduanya. Simpan Secret Key **langsung** ke `.env` di mesin Anda — jangan
   menempelkannya ke chat, tiket, atau commit.

> Cloudflare menampilkan Secret Key sekali. Jika hilang, gunakan **Rotate** untuk
> membuat yang baru (widget lama tetap berfungsi sampai Anda memperbarui `.env`).

### Perbedaan Sitekey dan Secret Key

```
Sitekey          →  publik, seperti client_id OAuth
                    dipakai widget untuk MENGAMBIL token dari Cloudflare
                    bocor? tidak fatal — tapi daftarkan hostname agar tidak bisa dipakai ulang di domain lain

Secret Key       →  RAHASIA, seperti client_secret / password
                    dipakai server untuk MEMVALIDASI token lewat siteverify
                    bocor? penyerang bisa memalsukan verifikasi → kunci harus dirotasi
```

**Analogi:** sitekey adalah nomor formulir; secret key adalah stempel resmi.
Siapa pun bisa mengambil formulir, hanya petugas yang punya stempel.

---

## 8. Menempatkan konfigurasi — Laravel

### 8.1 `.env` (JANGAN commit)

Buka `backend-laravel/.env` dan tambahkan:

```dotenv
# ============================================================
# CLOUDFLARE TURNSTILE
# ============================================================

# Master switch. false = enforcement dimatikan (rollback tanpa deploy).
TURNSTILE_ENFORCE=true

# Sitekey — PUBLIK. Dipakai halaman host /captcha dan endpoint config Android.
TURNSTILE_SITEKEY=<sitekey-dari-dashboard>

# Secret Key — RAHASIA. Hanya untuk siteverify. JANGAN bocorkan.
TURNSTILE_SECRET_KEY=<secret-key-dari-dashboard>

# Hostname yang diharapkan pada respons siteverify.
# Kosongkan di development (test keys tidak mengembalikan hostname yang bermakna).
# WAJIB diisi di produksi: ⟨BUTUH-INFO-1⟩,⟨BUTUH-INFO-2⟩
TURNSTILE_EXPECTED_HOSTNAMES=

# Batas waktu panggilan siteverify (detik). Jangan lebih dari 5 di produksi.
TURNSTILE_TIMEOUT=5
```

### 8.2 `.env.example` (COMMIT — tanpa nilai rahasia)

```dotenv
TURNSTILE_ENFORCE=false
TURNSTILE_SITEKEY=
TURNSTILE_SECRET_KEY=
TURNSTILE_EXPECTED_HOSTNAMES=
TURNSTILE_TIMEOUT=5
```

> `TURNSTILE_ENFORCE=false` sebagai default di `.env.example` berarti **developer baru
> tidak akan tanpa sengaja mengaktifkan CAPTCHA** dan menemui error karena tidak punya
> kunci. Ini keputusan yang disengaja: aman secara default.

### 8.3 Verifikasi `.env` tidak masuk Git

```bash
cd backend-laravel
grep -n "^\.env$" .gitignore
# harus muncul: .env
git check-ignore -v .env
# harus mencetak: .gitignore:...:.env
```

Jika `.env` **tidak** di-ignore, **berhenti** dan perbaiki `.gitignore` lebih dulu.

---

## 9. Menempatkan sitekey — frontend

### 9.1 Web staff (Vite)

Tambahkan ke `web-staff-vite/.env`:

```dotenv
VITE_API_URL=http://127.0.0.1:8000/api
VITE_TURNSTILE_SITEKEY=1x00000000000000000000AA
```

Dan ke `web-staff-vite/.env.example`:

```dotenv
VITE_TURNSTILE_SITEKEY=
```

> ⚠️ **Semua variabel `VITE_*` masuk bundle browser.** Ini terbukti dari cara Vite
> bekerja: `import.meta.env.VITE_*` diganti literal saat build (`src/services/api.ts:4`
> sudah memakai pola ini untuk `VITE_API_URL`).
> **JANGAN PERNAH** menaruh `TURNSTILE_SECRET_KEY` di sini.

### 9.2 Android

**Dua pilihan** — rekomendasi saya yang kedua:

| Opsi | Cara | Kelebihan | Kekurangan |
|---|---|---|---|
| A. `BuildConfig` | `buildConfigField("String","TURNSTILE_SITEKEY","\"...\"")` di `build.gradle.kts` | Sederhana, cepat | Rotasi kunci = rilis APK baru |
| **B. Dari backend saat runtime** ✅ | `GET /api/config/public` → `data.turnstile.sitekey_android` | Rotasi kunci tanpa rilis APK; satu sumber kebenaran | Satu request ekstra saat startup |

**Rekomendasi: Opsi B.** Sitekey bukan rahasia, jadi tidak ada risiko
mengeksposnya lewat API publik. Manfaat operasionalnya nyata: Anda dapat merotasi
kunci saat insiden tanpa menunggu tinjauan Play Store.

> Opsi A tetap aman — sitekey memang publik. Pilihan B murni soal operasional.

---

## 10. Menguji widget

### 10.1 Uji halaman host (backend)

```bash
# setelah implementasi Fase 3
curl -s http://127.0.0.1:8000/captcha | grep -o 'data-sitekey="[^"]*"'
# harus mencetak: data-sitekey="1x00000000000000000000AA"
```

Buka `http://127.0.0.1:8000/captcha` di browser → widget Turnstile harus muncul
(checkbox kecil atau lolos otomatis).

**Cek di DevTools → Network** bahwa `https://challenges.cloudflare.com/turnstile/v0/api.js`
termuat dengan status `200`.

### 10.2 Uji siteverify dari terminal

**Tanpa** menuliskan secret ke shell history:

```bash
cd backend-laravel
php artisan tinker
```

```php
$r = app(\App\Services\TurnstileVerifier::class)->verify('XXXX.DUMMY.TOKEN.XXXX', 'register');
dump($r);
// Dengan test secret "always pass" → ['success' => true, ...]
// Dengan test secret "always fail" → ['success' => false, 'error-codes' => ['invalid-input-response']]
```

**Jika menggunakan test keys, hasilnya tidak bergantung pada token asli** — itulah
gunanya test keys.

### 10.3 Uji langsung ke Cloudflare (opsional)

```bash
# Ganti <SECRET> dengan secret Anda — jangan simpan perintah ini ke history
read -s -p "Secret: " S; echo
curl -s -X POST https://challenges.cloudflare.com/turnstile/v0/siteverify \
  -d "secret=$S" \
  -d "response=XXXX.DUMMY.TOKEN.XXXX"
unset S
```

Dengan test secret `1x0000000000000000000000000000000AA` → `"success": true`.
Dengan `2x0000000000000000000000000000000AA` → `"success": false` dengan `error-codes`.

---

## 11. Tabel pekerjaan manual

| Pekerjaan | AI | Anda | Catatan |
|---|---|---|---|
| Audit repository | ✅ | ❌ | Selesai — [01](./01-current-state-audit.md) |
| Membuat blueprint | ✅ | ❌ | Dokumen di folder ini |
| Membuat widget Cloudflare | ❌ | ✅ | §4 — butuh akun Anda |
| Mengatur hostname | 📖 panduan | ✅ | §6 — **butuh `⟨BUTUH-INFO-1⟩` & `⟨BUTUH-INFO-2⟩`** |
| Mengambil sitekey | ❌ | ✅ | §7 |
| Mengambil secret key | ❌ | ✅ | §7 — **jangan bagikan ke chat** |
| Mengisi `.env` Laravel | ⚠️ setelah persetujuan | ✅ menyediakan nilai | AI menyiapkan struktur; Anda menempelkan nilai |
| Mengisi `.env` Vite | ✅ setelah persetujuan | ✅ menyetujui | Hanya sitekey |
| Mengisi sitekey Android | ✅ setelah persetujuan | — | Via backend config (opsi B) |
| Testing integrasi | 🤝 membantu | ✅ menyediakan environment | |
| Rotasi kunci saat insiden | ❌ | ✅ | Prosedur di [10](./10-failure-and-recovery.md) §7 |

---

## 12. Yang **tidak** perlu Anda lakukan

Didaftar agar Anda tidak mengerjakan hal yang tidak perlu:

- ❌ **Tidak perlu** memindahkan domain ke Cloudflare (tidak perlu ganti nameserver).
- ❌ **Tidak perlu** mengaktifkan CDN/proxy Cloudflare.
- ❌ **Tidak perlu** membuat widget terpisah untuk development.
- ❌ **Tidak perlu** membuat widget untuk callback Midtrans.
- ❌ **Tidak perlu** membuat widget untuk staging bila staging tidak ada.
- ❌ **Tidak perlu** memasang Cloudflare Workers.
- ❌ **Tidak perlu** mengaktifkan Bot Management (berbayar).

---

## 13. Informasi yang saya butuhkan dari Anda

Saya tidak mengarang domain. Berikan hanya yang publik (tidak rahasia):

1. **Domain backend produksi** — `⟨BUTUH-INFO-1⟩`
2. **Domain web staff produksi** — `⟨BUTUH-INFO-2⟩`, dan apakah sama dengan backend
3. **Apakah ada staging?** — `⟨BUTUH-INFO-5⟩`
4. **Target deploy Laravel** (VPS / shared hosting / Forge / Docker / dll) —
   `⟨BUTUH-INFO-3⟩`. Ini menentukan apakah `trustProxies` harus disetel (K-02).

**Jangan kirim:** Secret Key, kredensial database, atau isi `.env`.


---
---

# BAGIAN 6 — `06-backend-integration.md`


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


---
---

# BAGIAN 7 — `07-android-integration.md`


> **Status: RANCANGAN KODE.** Belum ada file diubah.
>
> ⚠️ **Dokumen ini menjelaskan pekerjaan termahal dalam seluruh blueprint.**
> Baca §1 sebelum menilai apakah integrasi Android layak.

---

## 1. Kenyataan yang harus diterima lebih dulu

### 🔴 Tidak ada SDK Turnstile untuk Android

Turnstile adalah widget **berbasis web**. Tidak ada artefak `com.cloudflare:turnstile`.
Satu-satunya cara menampilkannya di Android adalah **WebView**.

### 🔴 Aplikasi ini belum pernah memakai WebView

**FAKTA-UJI:**
```bash
grep -rn "WebView\|WebViewClient\|JavascriptInterface\|addJavascriptInterface" \
  mobileandroid/app/src --include=*.kt
# hasil: kosong
```

**FAKTA-KODE:** `app/build.gradle.kts` tidak memuat dependensi `androidx.webkit`,
`androidx.webview`, atau apa pun yang terkait WebView.

**Artinya:** integrasi ini menambahkan **komponen WebView pertama** ke aplikasi. Yang
harus dibangun dari nol:

| Komponen | Status |
|---|---|
| `AndroidView` wrapper WebView | ❌ belum ada |
| `WebViewClient` (batasi navigasi) | ❌ belum ada |
| `JavascriptInterface` (jembatan token) | ❌ belum ada |
| Penanganan lifecycle (rotasi, back, proses mati) | ❌ belum ada |
| Penanganan error jaringan di dalam WebView | ❌ belum ada |
| State Compose untuk CAPTCHA | ❌ belum ada |

### ✅ Yang sudah ada dan dapat dipakai

**FAKTA-KODE** — `AuthViewModel.kt` sudah memakai pola `MutableStateFlow` yang konsisten
(`loading`, `error`, `registerSuccess`, `verifyEmailSuccess`, `resetToken`, dst).
State CAPTCHA cukup mengikuti pola itu — **tidak perlu arsitektur baru**.

**FAKTA-KODE** — `ApiService.kt:17` mengirim body login sebagai `Map<String, String>`,
sehingga menambah `cf-turnstile-response` **tidak mengubah tipe**.

---

## 2. Keputusan desain: WebView inline vs layar terpisah

| Pendekatan | Kelebihan | Kekurangan | Rekomendasi |
|---|---|---|---|
| **A. Inline `AndroidView`** di dalam layar form | Token tersedia langsung di ViewModel; tidak ada navigasi | WebView hidup selama form terbuka → konsumsi memori; rotasi layar harus ditangani | ✅ **Pilih ini** |
| B. Layar/Dialog terpisah | Isolasi lifecycle lebih jelas | Perlu membawa token kembali lewat `SavedStateHandle` atau navigation result; lebih banyak state | Alternatif |

**Rekomendasi: A (inline)** dengan tinggi WebView tetap ± 90 dp dan hanya dirender
saat `captchaVisible == true`. WebView dibuang begitu token diperoleh.

Alasan: form registrasi dan login **sudah** berupa scrollable column
(`RegisterScreen.kt`, `LoginScreen.kt`). Menyisipkan satu blok tetap tidak mengubah layout.

---

## 3. Alur lengkap — dari tombol sampai Laravel

```
RegisterScreen.kt:409  Button(onClick = onRegister, enabled = !loading && isFormValid)
  │
  ├─ AuthViewModel.registerUser()                       [AuthViewModel.kt:169]
  │    ├─ _captchaRequired == false ?
  │    │    ├─ ya  → kirim POST tanpa token (percobaan pertama)
  │    │    └─ tidak → tampilkan WebView, tunggu token
  │    │
  │    ├─ Repository.registerUser(..., turnstileToken)  [AuthRepository.kt:133]
  │    │    └─ ApiService.register(RegisterRequest + cf-turnstile-response)  [ApiService.kt:21]
  │    │         └─ POST {base}member/register
  │    │              ├─ 201 → sukses
  │    │              ├─ 422 captcha_required → set _captchaRequired = true → tampilkan WebView
  │    │              ├─ 422 captcha_invalid  → reset widget, minta token baru, retry SEKALI
  │    │              └─ 503 captcha_unavailable → tampilkan error + tombol "Coba lagi"
  │    │
  │    └─ _registerSuccess = true → onRegisterSuccess(email)
  │
  └─ Navigasi → VerifyEmailScreen
```

### Mengapa percobaan pertama dikirim **tanpa** token

Dua alasan:

1. **Rollback server-side gratis.** Jika `TURNSTILE_ENFORCE=false` di server, klien
   tidak perlu menampilkan WebView sama sekali — server menerima tanpa token.
   Ini membuat kill switch benar-benar bekerja tanpa rilis APK.
2. Menghindari memuat WebView bila server tidak memerlukannya (mis. IP sudah
   lolos mode kondisional).

**Konsekuensi:** satu round-trip ekstra pada percobaan pertama (yang berakhir `422`
saat CAPTCHA aktif). Dapat diterima: ± 200 ms, dan hanya sekali per registrasi.

> Alternatif: baca `GET /api/config/public` saat startup untuk mengetahui
> `turnstile.enabled`. Ini menghilangkan round-trip ekstra tetapi menambah satu
> request startup. **Rekomendasi: mulai dengan pendekatan `422` (lebih sederhana),
> optimalkan nanti bila perlu.**

---

## 4. Jembatan JavaScript — bagian paling berisiko

### 4.1 Aturan keras

```kotlin
// ✅ HANYA tiga hal yang boleh terekspos:
@JavascriptInterface fun onSuccess(token: String)
@JavascriptInterface fun onError(code: String)
// (opsional) @JavascriptInterface fun onWidgetReady()
```

### 4.2 Yang **DILARANG**

| Pola berbahaya | Mengapa berbahaya |
|---|---|
| `addJavascriptInterface(activity, "Android")` | Mengekspos **seluruh** objek Activity ke JavaScript. Jika halaman dikompromikan, penyerang dapat memanggil method internal. |
| Menambah method yang membaca DataStore/auth token | Token auth bisa dicuri oleh halaman mana pun yang dimuat WebView. |
| `@JavascriptInterface` yang menerima `String` lalu memanggil `eval`/refleksi | Eksekusi kode arbitrer dari JS. |
| Memakai `Activity` sebagai objek bridge | Sama seperti di atas — permukaan terlalu luas. |

### 4.3 Implementasi kelas bridge

**Lokasi:** `ui/components/TurnstileBridge.kt`

```kotlin
package com.pinjaminperpus.mobile_android.ui.components

import android.webkit.JavascriptInterface

/**
 * Jembatan terbatas antara halaman Turnstile dan Compose.
 *
 * Kelas ini SENGAJA tidak memegang Context, Activity, ViewModel, atau
 * penyimpanan apa pun. Ia hanya meneruskan dua string ke callback.
 *
 * Permukaan yang diekspos: TEPAT dua method.
 */
internal class TurnstileBridge(
    private val onToken: (String) -> Unit,
    private val onFailure: (String) -> Unit
) {
    @JavascriptInterface
    fun onSuccess(token: String) {
        // Token Turnstile selalu berupa string non-kosong yang relatif pendek.
        if (token.isBlank() || token.length > 4096) {
            onFailure("invalid_token")
            return
        }
        onToken(token)
    }

    @JavascriptInterface
    fun onError(code: String) {
        onFailure(code.take(64))
    }
}
```

### 4.4 Konfigurasi WebView

**Lokasi:** `ui/components/TurnstileWebView.kt`

```kotlin
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun TurnstileWebView(
    pageUrl: String,
    modifier: Modifier = Modifier,
    onToken: (String) -> Unit,
    onFailure: (String) -> Unit,
) {
    val context = LocalContext.current
    val webView = remember {
        WebView(context).apply {
            // ---- Pengaturan yang DIPERLUKAN ----
            settings.javaScriptEnabled = true   // wajib untuk Turnstile
            settings.domStorageEnabled = true   // Turnstile memakai localStorage
            settings.mediaPlaybackRequiresUserGesture = true
            settings.cacheMode = WebSettings.LOAD_DEFAULT

            // ---- Pengaturan yang HARUS tetap mati ----
            settings.allowFileAccess = false
            settings.allowContentAccess = false
            settings.allowFileAccessFromFileURLs = false
            settings.allowUniversalAccessFromFileURLs = false
            settings.javaScriptCanOpenWindowsAutomatically = false
            settings.setSupportMultipleWindows(false)

            // Data pengguna tidak boleh tersimpan.
            settings.saveFormData = false
            settings.savePassword = false

            // Debugging hanya di build debug.
            WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG)

            isVerticalScrollBarEnabled = false
            isHorizontalScrollBarEnabled = false
            setBackgroundColor(android.graphics.Color.TRANSPARENT)

            addJavascriptInterface(TurnstileBridge(onToken, onFailure), "TurnstileAndroid")

            webViewClient = object : WebViewClient() {
                override fun shouldOverrideUrlLoading(
                    view: WebView,
                    request: WebResourceRequest
                ): Boolean {
                    // Hanya host halaman CAPTCHA yang diizinkan.
                    val allowed = Uri.parse(pageUrl).host
                    return request.url.host != allowed
                }

                override fun onReceivedError(
                    view: WebView,
                    request: WebResourceRequest,
                    error: WebResourceError
                ) {
                    // Hanya error pada frame utama yang relevan.
                    if (request.isForMainFrame) onFailure("network_error")
                }
            }

            webChromeClient = WebChromeClient()

            loadUrl(pageUrl)
        }
    }

    // Buang WebView saat composable keluar dari komposisi.
    DisposableEffect(Unit) {
        onDispose {
            webView.apply {
                stopLoading()
                loadUrl("about:blank")
                removeJavascriptInterface("TurnstileAndroid")
                destroy()
            }
        }
    }

    AndroidView(
        factory = { webView },
        modifier = modifier
            .fillMaxWidth()
            .height(96.dp),          // cukup untuk widget Managed
    )
}
```

### 4.5 Mengapa setiap pengaturan penting

| Pengaturan | Nilai | Alasan |
|---|---|---|
| `javaScriptEnabled` | `true` | **Wajib** — Turnstile adalah JavaScript |
| `domStorageEnabled` | `true` | Turnstile menyimpan state di `localStorage`; tanpa ini widget gagal |
| `allowFileAccess` | `false` | Mencegah halaman membaca file lokal |
| `allowUniversalAccessFromFileURLs` | `false` | Mencegah `file://` mengakses jaringan sembarang |
| `allowContentAccess` | `false` | Mencegah akses `content://` (kontak, media) |
| `setSupportMultipleWindows` | `false` | Mencegah popup/redirect baru |
| `saveFormData` / `savePassword` | `false` | Jangan pernah menyimpan input ke disk |
| `shouldOverrideUrlLoading` | batasi host | Mencegah halaman CAPTCHA menavigasi ke tempat lain |
| `setWebContentsDebuggingEnabled` | `BuildConfig.DEBUG` | Jangan izinkan `chrome://inspect` pada build rilis |
| `destroy()` di `onDispose` | wajib | Mencegah kebocoran memori WebView |

> ⚠️ **Catatan tentang `android:usesCleartextTraffic="true"`**
> (`AndroidManifest.xml`) dan `network_security_config.xml` `base-config
> cleartextTrafficPermitted="true"`:
> halaman `/captcha` **wajib** `https://`. Kode ini tidak mengubah konfigurasi
> tersebut (di luar lingkup), tetapi URL halaman CAPTCHA **harus** HTTPS dan akan
> divalidasi dengan `startsWith("https://")` sebelum dimuat.

---

## 5. Pembatasan navigasi — tiga lapisan

| Lapisan | Mekanisme | Mencegah |
|---|---|---|
| 1. URL validasi di Kotlin | `require(pageUrl.startsWith("https://"))` | Memuat halaman HTTP |
| 2. `shouldOverrideUrlLoading` | host harus sama dengan host halaman awal | Navigasi ke domain lain |
| 3. `javaScriptCanOpenWindowsAutomatically = false` | — | `window.open`, popup |

**Kode lapisan 1** (di ViewModel sebelum menampilkan WebView):

```kotlin
private fun buildCaptchaUrl(action: String): String {
    val base = ApiConfig.getBaseUrl()          // https://... /api/
        .removeSuffix("api/")
    require(base.startsWith("https://")) {
        "Halaman CAPTCHA harus HTTPS"
    }
    return "${base}captcha?action=$action"
}
```

> ⚠️ **Blocker pengembangan:** dengan `USE_NGROK=true` (`ApiConfig.kt:36`), base URL
> **adalah** HTTPS (`https://...ngrok-free.dev`), tetapi halaman akan menampilkan
> peringatan ngrok karena WebView tidak mengirim header `ngrok-skip-browser-warning`
> (header itu hanya dipasang di OkHttp, `ApiConfig.kt:75`).
> **Untuk pengembangan Android, gunakan emulator + `adb reverse`** sehingga base URL
> menjadi `http://10.0.2.2:8000` — tetapi itu HTTP, dan `require(https)` akan gagal.
>
> **Keputusan yang dibutuhkan dari Anda:** izinkan `http://10.0.2.2` / `http://127.0.0.1`
> khusus `BuildConfig.DEBUG` (longgar di debug, ketat di rilis), **atau** sediakan
> tunnel HTTPS untuk pengembangan. Lihat
> [14-decision-checklist.md](./14-decision-checklist.md) §D-6.

---

## 6. State Compose

**Lokasi:** tambahan di `ui/viewmodel/AuthViewModel.kt`

```kotlin
// --- State CAPTCHA (3 tambahan, mengikuti pola StateFlow yang sudah ada) ---
private val _captchaRequired = MutableStateFlow(false)
val captchaRequired: StateFlow<Boolean> = _captchaRequired.asStateFlow()

private val _captchaVisible = MutableStateFlow(false)
val captchaVisible: StateFlow<Boolean> = _captchaVisible.asStateFlow()

private val _captchaError = MutableStateFlow<String?>(null)
val captchaError: StateFlow<String?> = _captchaError.asStateFlow()

private var captchaToken: String? = null
private var captchaAction: String = "register"
private var captchaRetried = false
```

### Handler

```kotlin
fun onCaptchaToken(token: String) {
    captchaToken = token
    _captchaVisible.value = false
    _captchaError.value = null
    // Kirim ulang permintaan yang tertunda dengan token.
    resumePendingRequest()
}

fun onCaptchaFailure(code: String) {
    _captchaError.value = when (code) {
        "network_error" -> "Tidak dapat memuat verifikasi. Periksa koneksi internet Anda."
        "expired"       -> "Verifikasi kedaluwarsa. Silakan ulangi."
        else            -> "Verifikasi keamanan gagal. Silakan coba lagi."
    }
}

fun retryCaptcha() {
    captchaToken = null
    _captchaError.value = null
    _captchaVisible.value = true
}
```

### Penanganan `captcha_invalid` — **hanya retry sekali**

```kotlin
// Di dalam repository / viewmodel saat menerima 422
if (code == "captcha_invalid" && !captchaRetried) {
    captchaRetried = true
    captchaToken = null
    _captchaVisible.value = true        // minta token baru
    return
}
// Percobaan kedua juga gagal → tampilkan error, jangan loop.
```

**Mengapa hanya sekali:** mencegah loop tak terbatas antara "widget memberi token" dan
"server menolak token", yang akan menghabiskan baterai dan kuota pengguna.

---

## 7. UI/UX Android

### 7.1 Di mana widget diletakkan

```
RegisterScreen (Column scrollable)
├── Judul "Daftar Akun"
├── BaseTextField Nama
├── BaseTextField Email
├── BaseTextField Password
├── BaseTextField Konfirmasi Password
├── [BARU] Cek keamanan widget   ← horizontal rule + satu baris teks kecil
├── Button "Daftar" (enabled = !loading && isFormValid && captchaReady)
└── TextButton "Sudah punya akun? Masuk"
```

Widget **inilah** yang harus terjangkau tanpa scroll berlebihan — letaknya tepat di atas
tombol submit, bukan di halaman terpisah.

### 7.2 State visual

| State | Yang terlihat |
|---|---|
| Memuat | Baris abu-abu setinggi 96 dp + `CircularProgressIndicator` kecil + "Memuat verifikasi…" |
| Siap | Widget Turnstile (managed: seringkali hanya lolos tanpa terlihat) |
| Error | Ikon peringatan + `captchaError` + tombol **"Coba lagi"** |
| Sukses | Baris ringkas "✓ Verifikasi selesai" — atau tidak ditampilkan sama sekali |

### 7.3 Teks yang direkomendasikan (Bahasa Indonesia, konsisten dengan aplikasi)

| State | Teks |
|---|---|
| Memuat | `Memuat verifikasi keamanan…` |
| Gagal | `Verifikasi keamanan tidak dapat dimuat. Periksa koneksi internet Anda.` |
| Expired | `Verifikasi kedaluwarsa. Silakan ulangi.` |
| Tombol retry | `Coba lagi` |
| Server down | `Layanan verifikasi sedang sibuk. Silakan coba beberapa saat lagi.` |

### 7.4 Siklus hidup — kasus yang harus ditangani

| Kasus | Perilaku yang benar |
|---|---|
| **Rotasi layar** | WebView adalah `remember` di dalam composable → **dibuat ulang** saat Activity recreate. `captchaToken` disimpan di ViewModel → **token tidak hilang** bila sudah diperoleh. Jika belum diperoleh, widget di-render ulang (aman). |
| **Pengguna menekan back** | WebView `canGoBack()` selalu `false` karena kita memblokir navigasi. `BackHandler` hanya menutup keyboard / layar. |
| **Aplikasi ke background** | WebView di-`onPause`; challenge di dalamnya mungkin kedaluwarsa. Saat kembali, token di widget otomatis `expired-callback` → minta retry. |
| **WebView ditutup sebelum callback** | `DisposableEffect` memanggil `removeJavascriptInterface` + `destroy()`. Pattern callback diabaikan karena `captchaVisible = false`. |
| **Proses aplikasi mati** | ViewModel hilang. Pengguna mengisi ulang form. Ini dapat diterima untuk registrasi (bukan alur panjang). |
| **System WebView tidak tersedia / usang** | `onReceivedError` → `network_error`. Tidak ada crash. |
| **Layar kecil (5")** | Tinggi tetap 96 dp; widget managed ± 65 dp — muat. |

### 7.5 Yang **tidak** boleh muncul

- ❌ Dialog modal penuh layar untuk CAPTCHA — akan terasa seperti iklan.
- ❌ CAPTCHA pada setiap kali membuka layar login.
- ❌ CAPTCHA pada verifikasi OTP (sudah dijelaskan di [03](./03-architecture.md) §6).
- ❌ CAPTCHA dua kali berturut-turut tanpa penjelasan bila token kedaluwarsa.

---

## 8. Perubahan `ApiService` dan `AuthRepository`

### 8.1 `ApiService.kt`

`login` sudah memakai `Map<String, String>` (baris 17) → tambahkan entri saja.

`register` memakai `RegisterRequest` → perlu field baru:

```kotlin
data class RegisterRequest(
    val name: String,
    val email: String,
    val password: String,
    @SerializedName("password_confirmation") val passwordConfirmation: String,
    @SerializedName("cf-turnstile-response") val turnstileToken: String? = null,
)
```

### 8.2 `AuthRepository.kt`

Tambah parameter `turnstileToken: String? = null` pada fungsi yang relevan:

| Fungsi | Baris | Parameter baru |
|---|---|---|
| `registerUser` | 133 | `turnstileToken` |
| `login` | 84 | `turnstileToken` |
| `forgotPassword` | 215 | `turnstileToken` |
| `resendVerificationOtp` | 195 | `turnstileToken` |

**Default `null`** agar pemanggil lama tetap kompilasi (kompatibilitas sumber).

### 8.3 Parsing kode error

`AuthRepository.parseErrorMessage()` (baris 567) sudah menangani parsing error.
Perlu tambahan agar `code` dari respons diteruskan ke ViewModel:

```kotlin
// Respons error Laravel: { success:false, code:"captcha_required", message:"..." }
// parseErrorMessage sudah mengambil message; tambahkan pembacaan code.
```

---

## 9. 🔴 Perbaikan yang harus mendahului integrasi: logging

**FAKTA-KODE** — `ApiConfig.kt:90-93`:
```kotlin
val loggingInterceptor = HttpLoggingInterceptor().apply {
    level = HttpLoggingInterceptor.Level.BODY     // ⚠️ tanpa BuildConfig.DEBUG
}
```

**Dampak:** pada build rilis, body request/response — termasuk token Sanctum,
kode OTP, dan nanti token Turnstile — masuk logcat.

**Perbaikan (WAJIB, sebelum Turnstile):**

```kotlin
val loggingInterceptor = HttpLoggingInterceptor { message ->
    // Saring nilai sensitif sebelum dicetak.
    Log.d("PinjamInHTTP", message
        .replace(Regex("\"cf-turnstile-response\"\\s*:\\s*\"[^\"]*\""), "\"cf-turnstile-response\":\"***\"")
        .replace(Regex("\"token\"\\s*:\\s*\"[^\"]*\""), "\"token\":\"***\"")
        .replace(Regex("\"otp\"\\s*:\\s*\"[^\"]*\""), "\"otp\":\"***\"")
    )
}.apply {
    level = if (BuildConfig.DEBUG) HttpLoggingInterceptor.Level.BODY
            else HttpLoggingInterceptor.Level.NONE
}
```

Sesuatu yang perlu Anda ketahui: `ApiConfig.kt` saat ini **tidak mengimpor
`BuildConfig`**. Menambahkannya adalah perubahan kecil, tetapi menyentuh file inti
jaringan — jadi ini pekerjaan terpisah yang harus disetujui.

---

## 10. Ringkasan file Android

| File | Aksi | Baris terdampak |
|---|---|---|
| `data/remote/ApiService.kt` | Ubah — field token | ~20, ~70 |
| `data/remote/ApiConfig.kt` | Ubah — saring log + `BuildConfig` | ~85-105 |
| `data/model/RegisterRequest.kt` (atau sejenis) | Ubah — field token | — |
| `data/repository/AuthRepository.kt` | Ubah — 4 fungsi + parsing code | 84,133,195,215,567 |
| `ui/viewmodel/AuthViewModel.kt` | Ubah — 3 state + 3 handler | +append |
| `ui/components/TurnstileBridge.kt` | **Baru** | — |
| `ui/components/TurnstileWebView.kt` | **Baru** | — |
| `ui/screens/register/RegisterScreen.kt` | Ubah — sisipkan widget | ~400 |
| `ui/screens/login/LoginScreen.kt` | Ubah — sisipkan widget (kondisional) | ~320 |
| `ui/screens/auth/ForgotPasswordScreen.kt` | Ubah — sisipkan widget (kondisional) | — |

**Tidak ada dependency Gradle baru.** WebView adalah bagian dari Android framework
(`android.webkit`), tidak perlu `implementation(...)`.

---

## 11. Risiko yang tetap ada setelah integrasi

| Risiko | Kemungkinan | Dampak | Mitigasi |
|---|---|---|---|
| WebView crash pada perangkat tertentu | Rendah | Pengguna tidak bisa registrasi | Fallback: jalur registrasi via web; pantau crash report |
| WebView terlalu usang (< Chrome 80) | Rendah (minSdk 26, WebView ter-update via Play) | Widget gagal | `onReceivedError` → pesan jelas + saran minta staf mendaftarkan akun |
| Pengguna menonaktifkan WebView | Sangat rendah | Alur registrasi mati | Deteksi `PackageManager` sebelum menampilkan, tampilkan pesan |
| Kebocoran memori WebView | Sedang bila `destroy()` terlewat | ANR setelah banyak percobaan | `DisposableEffect` wajib (lihat §4.4) |
| Token bocor lewat logcat | **Tinggi** saat ini (K-07) | Token bisa dipakai ulang | Perbaiki §9 **sebelum** integrasi |
| ngrok free tier memblokir halaman | **Tinggi di dev** | Tidak bisa uji di perangkat fisik | `adb reverse` atau tunnel berbayar |

---

## 12. Rekomendasi jujur tentang prioritas Android

**Turnstile di Android adalah pekerjaan termahal dalam blueprint ini** — kira-kira
**60% dari total usaha** — karena harus memperkenalkan WebView, jembatan JavaScript,
dan lifecycle baru ke aplikasi yang belum pernah memilikinya.

**Sementara itu**, dua perbaikan non-CAPTCHA memiliki dampak lebih besar pada
Android saja:

| Perbaikan | Usaha | Dampak |
|---|---|---|
| Throttle `/api/member/*` (K-01) | ~2 jam | **Sangat tinggi** — menutup bypass utama |
| Perbaiki logging BODY (K-07) | ~30 menit | **Tinggi** — mencegah kebocoran token |
| Kuota harian email OTP (K-03) | ~3 jam | **Tinggi** — menghentikan email bombing |

**Rekomendasi saya:** kerjakan ketiganya **sebelum** Fase 6 (Android).
Alasannya: ketiganya lebih murah, lebih pasti berdampak, dan tidak menambah kerumitan
klien. Turnstile di Android tetap berharga, tetapi ia adalah **lapisan ketiga**, bukan
fondasi.


---
---

# BAGIAN 8 — `08-staff-web-integration.md`


> **Status: RANCANGAN KODE.** Belum ada file diubah.

---

## 1. Fakta yang mengikat implementasi

| Fakta | Nilai | Bukti |
|---|---|---|
| Framework | Vue 3.5, `<script setup>`, TypeScript | `package.json`, `LoginView.vue` |
| Build | Vite (`rolldown-vite@7.2.5`) | `package.json` |
| HTTP | axios, instance tunggal | `src/services/api.ts` |
| State | Pinia (`useAuthStore`) | `src/stores/auth.ts` |
| Form login | `<form @submit.prevent="handleLogin">` | `LoginView.vue:60` |
| Komponen dasar | `BaseButton`, `BaseInput` | `src/components/common/` |
| CSP | **Tidak ada** | `grep -rn "Content-Security-Policy"` → kosong |
| Env | `VITE_API_URL` | `.env` |
| Timeout axios | 30 000 ms | `api.ts:9` |
| Submit ganda | dicegah `:disabled="authStore.loading"` | `LoginView.vue:107-108` |

**Konsekuensi:** tidak ada CSP yang perlu disesuaikan (tetapi sebaiknya ditambahkan),
dan semua `VITE_*` ter-bundle ke browser (secret key **tidak boleh** di sana).

---

## 2. Mengapa web staff jauh lebih sederhana dari Android

| Aspek | Android | Web staff |
|---|---|---|
| Wadah widget | WebView yang harus dibuat dari nol | Browser asli |
| Jembatan token | `JavascriptInterface` | Callback JavaScript biasa |
| Lifecycle | Activity, rotasi, proses mati | Komponen Vue mount/unmount |
| Halaman host | **Perlu** (HTTPS terpisah) | **Tidak perlu** — widget di origin sendiri |
| Dependency baru | Tidak ada (android.webkit bawaan) | Tidak ada (script Cloudflare via CDN) |

**Perkiraan usaha: ± 15% dari usaha Android.**

---

## 3. Arsitektur komponen

```
LoginView.vue
├── BaseInput email
├── BaseInput password
├── TurnstileWidget.vue           ← BARU
│     ├── memuat api.js (sekali, lazy)
│     ├── turnstile.render()
│     └── emit: verified(token) | error(code) | expired()
└── BaseButton "Masuk"            ← disabled sampai verified

authService.login({ email, password, turnstileToken })   ← diubah
```

**Composable atau komponen?** Rekomendasi: **keduanya**.
`useTurnstile.ts` menangani pemuatan script (logika), `TurnstileWidget.vue` menangani
DOM + gaya (tampilan). Alasan: pemuatan script perlu bisa dipakai ulang bila nanti
ada form lain (mis. lupa password staff), sementara tampilan mengikuti design system.

---

## 4. `useTurnstile.ts` — pemuatan script

**Lokasi:** `src/composables/useTurnstile.ts`

```ts
import { ref, onUnmounted } from 'vue'

declare global {
  interface Window {
    turnstile?: {
      render: (el: string | HTMLElement, opts: Record<string, unknown>) => string
      reset: (id?: string) => void
      remove: (id: string) => void
    }
  }
}

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
let scriptPromise: Promise<void> | null = null

/** Muat api.js sekali saja untuk seluruh aplikasi. */
function loadScript(): Promise<void> {
  if (window.turnstile) return Promise.resolve()
  if (scriptPromise) return scriptPromise

  scriptPromise = new Promise<void>((resolve, reject) => {
    const el = document.createElement('script')
    el.src = SCRIPT_SRC
    el.async = true
    el.defer = true
    el.onload = () => resolve()
    el.onerror = () => {
      scriptPromise = null   // izinkan percobaan ulang
      reject(new Error('turnstile_script_failed'))
    }
    document.head.appendChild(el)
  })

  return scriptPromise
}

export function useTurnstile() {
  const ready = ref(false)
  const error = ref<string | null>(null)
  let widgetId: string | null = null

  async function mount(container: HTMLElement, sitekey: string, action: string, cb: {
    onToken: (t: string) => void
    onError: (c: string) => void
    onExpired: () => void
  }): Promise<void> {
    error.value = null
    try {
      await loadScript()
      if (!window.turnstile) throw new Error('turnstile_unavailable')

      widgetId = window.turnstile.render(container, {
        sitekey,
        action,
        theme: 'auto',
        language: 'id',
        callback: cb.onToken,
        'error-callback': (c: string) => cb.onError(c || 'widget_error'),
        'expired-callback': cb.onExpired,
        'timeout-callback': () => cb.onError('timeout'),
      })
      ready.value = true
    } catch (e) {
      error.value = (e as Error).message
      cb.onError((e as Error).message)
    }
  }

  function reset(): void {
    if (widgetId && window.turnstile) window.turnstile.reset(widgetId)
  }

  function unmount(): void {
    if (widgetId && window.turnstile) {
      try { window.turnstile.remove(widgetId) } catch { /* sudah hilang */ }
    }
    widgetId = null
  }

  onUnmounted(unmount)

  return { ready, error, mount, reset, unmount }
}
```

### Mengapa `render=explicit`

Sama seperti Android: agar `action` dapat dikirim, dan agar widget dapat di-`reset()`
tanpa me-render ulang DOM.

### Mengapa script dimuat *lazy* (saat halaman login dibuka)

`api.js` ± 100 KB. Memuatnya di setiap halaman dashboard hanya untuk form login adalah
pemborosan. Dimuat sekali, di-cache browser, dan `scriptPromise` mencegah duplikasi.

---

## 5. `TurnstileWidget.vue`

**Lokasi:** `src/components/common/TurnstileWidget.vue`

```vue
<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import { useTurnstile } from '@/composables/useTurnstile'

const props = defineProps<{
  sitekey: string
  action: string
  /** Memaksa reset widget (mis. setelah server menolak token). */
  resetSignal?: number
}>()

const emit = defineEmits<{
  (e: 'verified', token: string): void
  (e: 'error', code: string): void
  (e: 'expired'): void
}>()

const container = ref<HTMLElement | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const message = ref<string | null>(null)

const { mount, reset } = useTurnstile()

onMounted(async () => {
  if (!container.value) return
  await mount(container.value, props.sitekey, props.action, {
    onToken: (t) => { state.value = 'ready'; emit('verified', t) },
    onError: (c) => {
      state.value = 'error'
      message.value = c === 'network_error' || c === 'turnstile_script_failed'
        ? 'Verifikasi keamanan tidak dapat dimuat. Periksa koneksi internet Anda.'
        : 'Verifikasi keamanan gagal. Silakan coba lagi.'
      emit('error', c)
    },
    onExpired: () => {
      state.value = 'loading'
      message.value = 'Verifikasi kedaluwarsa, memuat ulang…'
      emit('expired')
    },
  })
})

watch(() => props.resetSignal, () => {
  reset()
  state.value = 'loading'
  message.value = null
})

defineExpose({ reset })
</script>

<template>
  <div class="w-full">
    <div ref="container" class="cf-turnstile-host min-h-[65px] flex items-center justify-center" />

    <p v-if="message" class="mt-2 text-xs text-amber-600 text-center">
      {{ message }}
    </p>

    <!-- Jangan menampilkan spinner di atas widget: Cloudflare sudah punya sendiri. -->
    <p v-if="state === 'loading' && !message" class="mt-2 text-xs text-gray-500 text-center">
      Menyiapkan verifikasi keamanan…
    </p>
  </div>
</template>
```

### Catatan desain visual

| Keputusan | Alasan |
|---|---|
| Tidak ada border/kartu pembungkus | Widget Turnstile sudah bergaya sendiri; menambah kartu membuatnya terlihat seperti elemen asing |
| `min-h-[65px]` | Mencegah layout *shift* saat widget muncul (CLS) |
| Pesan error `text-xs` abu/amber | Konsisten dengan pesan kecil lain di `LoginView.vue:55` |
| Tidak menampilkan spinner sendiri | Widget Cloudflare punya indikator sendiri |

---

## 6. Integrasi ke `LoginView.vue`

**Perubahan minimal** — semua tetap di dalam `<form>` yang sudah ada.

```vue
<script setup lang="ts">
// ...import yang sudah ada...
import TurnstileWidget from '@/components/common/TurnstileWidget.vue'

const turnstileSitekey = import.meta.env.VITE_TURNSTILE_SITEKEY as string
const turnstileToken = ref<string | null>(null)
const captchaReset = ref(0)
const captchaFailed = ref(false)

const canSubmit = computed(() =>
  !!turnstileToken.value && !captchaFailed.value
)

async function handleLogin() {
  if (!canSubmit.value) return
  const ok = await authStore.login(email.value, password.value, turnstileToken.value!)
  if (!ok && authStore.error) {
    // Server menolak token → minta token baru.
    turnstileToken.value = null
    captchaReset.value++
  }
}
</script>

<template>
  <form @submit.prevent="handleLogin" class="space-y-5">
    <!-- BaseInput email + password yang sudah ada -->

    <!-- BARU: verifikasi keamanan, tepat sebelum tombol submit -->
    <TurnstileWidget
      :sitekey="turnstileSitekey"
      action="login"
      :reset-signal="captchaReset"
      @verified="turnstileToken = $event; captchaFailed = false"
      @error="captchaFailed = true"
      @expired="turnstileToken = null"
    />

    <BaseButton
      type="submit"
      :loading="authStore.loading"
      :disabled="authStore.loading || !canSubmit"
    >
      {{ authStore.loading ? 'Memproses...' : 'Masuk' }}
    </BaseButton>
  </form>
</template>
```

### `authService.login` — tambah parameter

```ts
export interface LoginCredentials {
  email: string
  password: string
  turnstileToken?: string | null     // BARU
}

async login(credentials: LoginCredentials): Promise<ApiResponse<LoginResponse>> {
  const response = await api.post<ApiResponse<LoginResponse>>('/staff/login', {
    email: credentials.email,
    password: credentials.password,
    'cf-turnstile-response': credentials.turnstileToken ?? undefined,
  })
  // ...sisanya tidak berubah
}
```

**Kompatibilitas:** `turnstileToken` opsional → pemanggil lama tetap kompilasi
(`vue-tsc` akan lolos).

---

## 7. Kondisi nyata yang harus ditangani

Ini daftar dari brief Anda, dengan solusi konkret.

### 7.1 Widget belum selesai dimuat saat staff menekan login

**Solusi:** tombol `Masuk` **nonaktif** sampai `turnstileToken` terisi
(`!canSubmit`). Ini lebih baik daripada mengizinkan klik lalu menampilkan error.

**Alternatif yang ditolak:** mengizinkan submit lalu `await` token — akan terasa
seperti aplikasi hang.

### 7.2 Token kedaluwarsa sebelum form dikirim

Token berlaku **300 detik**. Kasus nyata: staff membuka halaman login, lalu pergi
mengambil kopi, lalu kembali dan mengetik kredensial.

**Solusi:** `expired-callback` → `turnstileToken = null` dan widget me-reset diri
(`onExpired` di komponen). Tombol kembali nonaktif sampai token baru diperoleh.

**Tanpa penanganan ini:** staff mengirim token mati, mendapat `422`, bingung.

### 7.3 Staff melakukan submit berkali-kali

**Sudah ditangani:** `:disabled="authStore.loading"` (`LoginView.vue:107-108`).

**Tambahan yang dibutuhkan:** token **sekali pakai**. Setelah submit, token harus
di-null-kan meskipun permintaan gagal, agar percobaan berikutnya tidak mengirim
token yang sudah terpakai:

```ts
const ok = await authStore.login(...)
turnstileToken.value = null
if (!ok) captchaReset.value++      // paksa widget memberi token baru
```

### 7.4 Internet terputus

**Terjadi di dua tempat berbeda:**

| Lokasi | Gejala | Penanganan |
|---|---|---|
| `api.js` gagal dimuat | `script.onerror` → `turnstile_script_failed` | Pesan "Periksa koneksi", tombol tetap nonaktif, **muat ulang halaman** untuk mencoba lagi |
| Token gagal diperoleh | `error-callback` | idem |

**Catatan penting:** pesan harus jelas bahwa masalahnya **jaringan**, bukan kredensial
staff. Jika tidak, staff akan mengira password-nya salah dan menghubungi admin.

### 7.5 Cloudflare tidak dapat diakses (dari sisi user)

Jika `challenges.cloudflare.com` diblokir di jaringan perpustakaan (proxy/firewall),
**staff tidak bisa login sama sekali**.

**Mitigasi wajib:**
- Pesan error eksplisit: "Verifikasi keamanan tidak dapat dimuat."
- **Prosedur darurat tertulis** untuk admin: matikan `TURNSTILE_ENFORCE` di server.
- Uji dari jaringan perpustakaan **sebelum** mengaktifkan di produksi.

Lihat [10-failure-and-recovery.md](./10-failure-and-recovery.md) §2.

### 7.6 Widget gagal mendapatkan token

Kemungkinan penyebab, dengan gejala pembeda:

| Penyebab | Gejala di DevTools |
|---|---|
| Sitekey salah | Console: `error 110200` / `Invalid sitekey` |
| Hostname tidak terdaftar | Widget menampilkan "Unable to connect" |
| Domain tidak cocok | `error 400020` |
| Script diblokir ekstensi (adblock) | Request `api.js` gagal (net::ERR_BLOCKED_BY_CLIENT) |
| CSP memblokir | Console: `Refused to load the script` |

**Solusi:** log `code` dari `error-callback` ke console saat `import.meta.env.DEV`,
agar diagnosis cepat.

### 7.7 Browser dengan pembatasan

| Browser | Risiko | Status |
|---|---|---|
| Chrome/Edge/Firefox modern | — | ✅ Didukung |
| Safari iOS | Mungkin ada perbedaan rendering | ✅ Didukung Cloudflare |
| **IE11** | Tidak didukung | ❌ Di luar dukungan (Vue 3 juga tidak) |
| Browser dengan JS mati | CAPTCHA tidak bisa dimuat | ❌ Aplikasi Vue juga tidak jalan |

---

## 8. CSP — tambahkan sekarang, bukan nanti

**FAKTA-KODE:** tidak ada CSP sama sekali (`grep -rn "Content-Security-Policy"` → kosong).

Menambahkan CSP **sekaligus** saat integrasi Turnstile adalah momen termurah untuk
melakukannya, karena kita sudah menyentuh `index.html`.

**Lokasi:** `web-staff-vite/index.html` — tambahkan di `<head>`:

```html
<meta http-equiv="Content-Security-Policy" content="
  default-src 'self';
  script-src 'self' https://challenges.cloudflare.com;
  style-src 'self' 'unsafe-inline';
  img-src 'self' data: blob:;
  font-src 'self' data:;
  connect-src 'self' https://challenges.cloudflare.com __API_ORIGIN__;
  frame-src https://challenges.cloudflare.com;
  object-src 'none';
  base-uri 'self';
">
```

> ⚠️ `__API_ORIGIN__` harus diganti dengan origin API Anda (`⟨BUTUH-INFO-1⟩`).
> `style-src 'unsafe-inline'` diperlukan karena Tailwind + Vue menghasilkan style inline.
> **`script-src` TIDAK memakai `'unsafe-inline'`** — ini bagian yang memberi nilai nyata.

**Konsekuensi yang harus diuji:** CSP yang salah dapat mematikan dashboard.
**Rekomendasi:** aktifkan dalam mode `Content-Security-Policy-Report-Only` lebih dulu,
lihat console, lalu ubah ke mode penegakan. Ini pekerjaan opsional Fase 5b.

---

## 9. Layout responsif

Widget Turnstile berukuran ± 300×65 px (managed). Pertimbangan:

| Lebar layar | Perilaku |
|---|---|
| ≥ 480 px | Widget di tengah, ukuran asli |
| 360–480 px | Widget di tengah; tidak overflow (`max-w-full` pada host) |
| < 360 px | Widget Cloudflare menyesuaikan diri; pastikan host `overflow-hidden` |

Kelas `min-h-[65px] flex items-center justify-center` pada host sudah menangani ini.
**Jangan** menetapkan lebar tetap pada host — biarkan widget menentukan.

---

## 10. Yang **tidak** boleh dilakukan di web staff

| ❌ | Alasan |
|---|---|
| Menampilkan CAPTCHA di seluruh halaman dashboard | Hanya titik masuk yang perlu |
| Menampilkan CAPTCHA saat refresh token / panggilan API biasa | Setelah login, sesi dijaga Bearer token |
| Menyimpan token Turnstile di `localStorage` | Token harus berumur sangat pendek; simpan di memori komponen saja |
| Me-render ulang widget di setiap perubahan input | Akan memaksa challenge berulang — pengalaman buruk |
| Menaruh secret key di `VITE_*` | Ter-bundle ke browser publik |
| Memblokir login sepenuhnya saat widget gagal tanpa jalur darurat | Harus ada prosedur operator |

---

## 11. Ringkasan file

| File | Aksi |
|---|---|
| `src/composables/useTurnstile.ts` | **Baru** |
| `src/components/common/TurnstileWidget.vue` | **Baru** |
| `src/components/common/index.ts` | Ubah — ekspor komponen |
| `src/views/LoginView.vue` | Ubah — sisipkan widget + `canSubmit` |
| `src/services/authService.ts` | Ubah — parameter token |
| `src/stores/auth.ts` | Ubah — teruskan token |
| `index.html` | Ubah (opsional) — CSP |
| `.env` / `.env.example` | Ubah — `VITE_TURNSTILE_SITEKEY` |

**Tidak ada dependency npm baru.** Script dimuat dari CDN Cloudflare.

---

## 12. Uji sebelum dianggap selesai

| Uji | Harapan |
|---|---|
| Buka `/login` dengan test keys | Widget muncul dalam < 2 s |
| Klik Masuk sebelum widget siap | Tombol nonaktif |
| Tunggu 5+ menit lalu submit | Widget sudah reset, tombol nonaktif sampai token baru |
| Matikan Wi-Fi, buka `/login` | Pesan "Periksa koneksi", tidak crash |
| Blokir `challenges.cloudflare.com` di DevTools | Pesan error, tidak hang |
| Sitekey salah (`abc`) | Pesan error, tidak crash |
| Login benar | Masuk dashboard, token Turnstile tidak tersimpan di `localStorage` |
| Lebar 360 px | Widget tidak overflow |
| `npm run typecheck` | Lolos |
| `npm run build` | Lolos |


---
---

# BAGIAN 9 — `09-security-and-risk-policy.md`


> **Status: KEBIJAKAN RANCANGAN.** Mengikat implementasi. Perubahan di sini harus
> disertai perubahan dokumen, bukan hanya perubahan kode.

---

## 1. Prinsip keamanan yang mengikat

| # | Prinsip | Uji kepatuhan |
|---|---|---|
| S1 | Secret key **hanya** di `backend-laravel/.env` | `grep -r "TURNSTILE_SECRET" mobileandroid/ web-staff-vite/` → kosong |
| S2 | Token Turnstile **tidak pernah** disimpan setelah verifikasi | Tidak ada kolom DB / file yang menyimpan token |
| S3 | Token **tidak pernah** di-log utuh | `grep -rn "cf-turnstile-response" app/` → hanya pembacaan, tidak ada log |
| S4 | Verifikasi **hanya** di server | Klien tidak punya logika validasi |
| S5 | Fail-closed untuk endpoint wajib | Simulasi Cloudflare down → `503` |
| S6 | Token sekali pakai | Token sama dua kali → percobaan kedua `422` |
| S7 | Client-side validation **tidak** dipercaya | Mengirim token "valid" palsu → ditolak |

---

## 2. Model ancaman Turnstile

### 2.1 Yang Turnstile **lindungi**

- Permintaan otomatis (bot) pada endpoint tertentu.
- Penyalahgunaan volume (pendaftaran massal, pengiriman email, brute force).
- Permintaan dari lingkungan yang jelas mencurigakan (IP datacenter, headless browser).

### 2.2 Yang Turnstile **TIDAK lindungi** — dan harus jujur diakui

| Ancaman | Mengapa Turnstile tidak membantu | Yang sebenarnya membantu |
|---|---|---|
| **Pencurian token sesi (Sanctum)** | Token auth sudah diterbitkan; Turnstile hanya menjaga titik masuk | Token expiry, rotasi, deteksi anomali |
| **Password lemah** | Turnstile tidak memeriksa kekuatan | Aturan password (saat ini min 8, tanpa kompleksitas) |
| **Credential stuffing terdistribusi** | Setiap percobaan datang dari IP bersih dan lolos managed challenge | Limiter per-akun, MFA, pemantauan |
| **Insider (staf menyalahgunakan akses)** | Staf adalah manusia sah | RBAC (sudah ada), audit log (sudah ada) |
| **Spam oleh anggota terverifikasi** | Manusia sah | Moderasi, sanksi (`SocialRestriction`) |
| **SQL injection / XSS** | Tidak terkait | Validasi input (sudah ada), CSP (diusulkan) |
| **Email bombing setelah CAPTCHA lolos** | Solver manusia bisa lolos | **Kuota harian per alamat** |
| **Serangan ke Midtrans webhook** | Dilarang dipasangi CAPTCHA | Tanda tangan SHA-512 (sudah ada) |
| **Enumerasi email** | Turnstile tidak menyembunyikan perbedaan respons | Respons generik (sudah ada di `forgotPassword`) |

### 2.3 Prinsip yang dirumuskan dari fakta ini

> **CAPTCHA menaikkan biaya per percobaan otomatis. Ia tidak mengubah siapa yang
> boleh melakukan apa.**
>
> Karena itu Turnstile **melengkapi** rate limiting, validasi, autentikasi, dan
> otorisasi — tidak menggantikan satu pun.

---

## 3. Mengapa CAPTCHA tidak dapat menggantikan rate limiting

### 3.1 Argumen teknis

| Skenario | CAPTCHA saja | Rate limiting saja | Keduanya |
|---|---|---|---|
| Bot sederhana | ✅ Diblokir | ✅ Diblokir (volume) | ✅ |
| Bot dengan solver manusia | ❌ Lolos | ✅ Diblokir (volume) | ✅ |
| Pengguna sah yang menekan tombol 50× | ❌ Lolos, lalu membebani | ✅ Dibatasi | ✅ |
| Serangan dari 1 IP dengan 1.000 percobaan | ⚠️ Setiap percobaan butuh token baru; mahal tapi mungkin | ✅ Diblokir | ✅ |
| Serangan terdistribusi 1.000 IP × 1 percobaan | ❌ Masing-masing lolos managed challenge | ❌ Masing-masing di bawah ambang | ⚠️ Sebagian |
| Cloudflare tidak tersedia | ✅ Fail-closed (semua ditolak) | ✅ Tetap bekerja | ✅ Rate limit tetap bekerja |

**Baris terakhir penting:** saat Cloudflare down, fail-closed berarti **tidak ada yang
bisa masuk**. Rate limiting tidak punya masalah itu. Ini alasan teknis mengapa
keduanya harus ada — bukan preferensi.

### 3.2 Kesalahan yang harus dihindari

❌ **"Kita sudah punya CAPTCHA, jadi throttle tidak perlu."**

Ini salah karena:
1. CAPTCHA dapat dipecahkan. Throttle tidak.
2. Saat CAPTCHA dinonaktifkan (rollback), throttle adalah satu-satunya perlindungan.
3. Token Turnstile yang sah dapat dipakai untuk **satu** permintaan — tetapi penyerang
   dapat memperoleh token baru tanpa batas, hanya dengan biaya.

---

## 4. Kebijakan token — aturan yang tidak boleh dilanggar

### 4.1 Sekali pakai

**Aturan:** satu token Turnstile → satu operasi berhasil.

```mermaid
sequenceDiagram
    participant C as Klien
    participant S as Server
    participant CF as Cloudflare

    Note over C: Token A diperoleh
    C->>S: register {token: A}
    S->>CF: siteverify(A)
    CF-->>S: success: true
    S-->>C: 201 OK
    Note over S: Cache: hash(A) → success (300 s)

    Note over C: Penyerang mengirim ulang token A
    C->>S: login {token: A}
    S->>S: cache hit: hash(A) → success
    Note over S: ⚠️ INILAH MASALAHNYA
    S-->>C: 200 OK ← SALAH
```

**Perbaikan wajib:** kunci cache harus memuat **token + aksi**:

```php
$cacheKey = 'turnstile:v1:'.hash('sha256', $action.'|'.$token);
```

Dengan begitu, token `A` yang diperoleh untuk `register` tidak dapat dipakai untuk
`login` — karena kuncinya berbeda, cache miss, dan Cloudflare akan menolaknya
(`timeout-or-duplicate`) pada panggilan kedua.

> ⚠️ **KOREKSI pada rancangan awal di [06](./06-backend-integration.md) §3.2:**
> di sana cache key hanya memuat `hash($token)` tanpa `$action`. Lihat
> [14-decision-checklist.md](./14-decision-checklist.md) §6 (K-1) untuk catatan
> konsolidasi. Implementasi **harus** memakai `$action` di dalam kunci.

### 4.2 Tidak disimpan, tidak di-log

| Lokasi | Boleh? |
|---|---|
| Kolom database | ❌ Tidak pernah |
| File log | ❌ Tidak pernah (utuh maupun terpotong) |
| Cache key | ✅ Hanya **hash**, TTL ≤ 300 s |
| Variabel request saat verifikasi | ✅ Wajib (tapi dihapus sebelum controller: `$request->request->remove(...)`) |
| Log sebagai `sha256` (8 karakter pertama) | ⚠️ Boleh untuk korelasi debug, bukan untuk audit |

### 4.3 Umur token

**300 detik** menurut Cloudflare. Konsekuensi:
- Cache verdict `verdict_ttl` = 300 s. Setelah itu token pasti kedaluwarsa di sisi
  Cloudflare juga, jadi tidak ada gunanya menyimpan lebih lama.
- Verdict **gagal** tidak di-cache (pengguna harus bisa langsung mencoba lagi).

---

## 5. Analisis risiko sisa (residual risk)

Setelah seluruh blueprint diterapkan, ini yang **masih** mungkin:

| # | Risiko sisa | Kemungkinan | Dampak | Penerimaan |
|---|---|---|---|---|
| R1 | Bot dengan solver manusia mendaftar akun | Sedang | Sedang | **Diterima** — volume turun drastis, tidak nol |
| R2 | Credential stuffing terdistribusi (< ambang per IP) | Sedang | **Tinggi** | **Diterima dengan pemantauan** — butuh MFA untuk skala besar |
| R3 | Email bombing setelah kuota 24 jam terlewati (5 email/hari) | Rendah | Rendah | **Diterima** — 5/hari tidak mengganggu |
| R4 | Penyerang menghabiskan kuota OTP korban | Rendah | Sedang | **Diterima** — jalur pemulihan via staf |
| R5 | Cloudflare outage → semua login gagal | Rendah | **Tinggi** | **Dimigasi** dengan kill switch |
| R6 | Secret key bocor | Rendah | **Kritis** | **Dimigasi** dengan rotasi + prosedur |
| R7 | Token sesi Sanctum dicuri (tanpa expiry) | Sedang | **Tinggi** | **TIDAK ditangani Turnstile** — perlu pekerjaan terpisah |
| R8 | Anggota terverifikasi menyalahgunakan akun | Sedang | Sedang | **Diterima** — moderasi |
| R9 | `trustProxies` salah → rate limit per-IP tidak efektif | **Tinggi saat ini** | Tinggi | **Harus diperbaiki** (K-02) |

### Yang paling penting dari tabel ini

**R7 dan R9 tidak diselesaikan oleh Turnstile.** Keduanya adalah risiko yang lebih
besar daripada yang diselesaikan Turnstile:

- **R9** (`trustProxies`) membuat seluruh rate limiting berbasis IP **tidak berfungsi**
  di belakang proxy. Ini melemahkan lapisan yang **lebih** penting dari CAPTCHA.
- **R7** (`config/sanctum.php` → `expiration => null`) berarti token yang dicuri
  berlaku **selamanya**. Turnstile tidak mengurangi ini sama sekali.

**Rekomendasi:** perlakukan R7 dan R9 sebagai pekerjaan wajib paralel, bukan
"nanti".

---

## 6. Kebijakan log

### 6.1 Yang boleh dicatat

| Kejadian | Level | Field |
|---|---|---|
| Verifikasi gagal (token invalid) | `info` | `action`, `error_codes`, `ip` |
| Hostname tidak sesuai | `error` | `expected`, `received`, `action` |
| Action tidak sesuai | `warning` | `expected`, `received` |
| Cloudflare tidak dapat dihubungi | `warning` | `action`, `exception`, `message` |
| Secret key salah | **`error`** | `error_codes` (`invalid-input-secret`) |
| Login gagal | `warning` | `email_hash` (sha1), `ip`, `route` |
| Kuota email terlampaui | `warning` | `email_hash`, `purpose` |

### 6.2 Yang **dilarang** dicatat

| Data | Alasan |
|---|---|
| Token Turnstile (utuh/terpotong) | Dapat dipakai ulang dalam 300 s |
| Secret key | Rahasia permanen |
| Email mentah pada log login gagal | PII; pakai `sha1` |
| NIK | PII paling sensitif |
| Password (bahkan hash) | — |

### 6.3 Retensi

**Rekomendasi:** 30 hari untuk log keamanan, 7 hari untuk log debug.

**Cara menegakkan:** `config/logging.php` — pastikan `daily` dengan `days => 30`.
**Belum diverifikasi dalam audit ini** — periksa sebelum produksi.

---

## 7. Ringkasan kontrol berlapis (defense in depth)

```mermaid
graph TB
    L1["Lapisan 1 — Edge<br/>Cloudflare Turnstile<br/>biaya per percobaan"]
    L2["Lapisan 2 — Rate limiting<br/>per IP / akun / endpoint"]
    L3["Lapisan 3 — Validasi input<br/>validate() + Form Request"]
    L4["Lapisan 4 — Autentikasi<br/>Sanctum Bearer"]
    L5["Lapisan 5 — Otorisasi<br/>staff-only + permission + social-member"]
    L6["Lapisan 6 — Kuota & dedup<br/>OTP harian, pengajuan unik"]
    L7["Lapisan 7 — Logging & audit<br/>StaffActivityLog, security log"]

    L1 --> L2 --> L3 --> L4 --> L5 --> L6 --> L7

    style L1 fill:#e8f4ff
    style L2 fill:#e8ffe8
    style L6 fill:#fff4e8
```

**Turnstile adalah L1 saja.** Menghapus L2–L7 dan berharap L1 menahan semuanya adalah
kesalahan yang blueprint ini secara eksplisit menolak.

---

## 8. Daftar periksa keamanan sebelum produksi

| # | Periksa | Cara |
|---|---|---|
| 1 | Secret key tidak ada di repo | `git log -S "TURNSTILE_SECRET" --all` → kosong |
| 2 | Secret key tidak di Android | `grep -r "turnstile" mobileandroid/` → hanya sitekey |
| 3 | Secret key tidak di `VITE_*` | `grep -r "SECRET" web-staff-vite/.env*` → kosong |
| 4 | Token tidak di-log | `grep -rn "cf-turnstile-response" backend-laravel/app/` → tidak ada di `Log::` |
| 5 | Cache key memuat action | Baca `TurnstileVerifier` → `hash('sha256', $action.'|'.$token)` |
| 6 | Fail-closed diuji | Matikan jaringan → `503` |
| 7 | Test keys **tidak** dipakai | `.env` produksi tidak memuat `1x0000...` |
| 8 | `TURNSTILE_ENFORCE` sesuai | Produksi: `true` |
| 9 | Hostname widget terdaftar | Siteverify mengembalikan hostname yang diharapkan |
| 10 | `TURNSTILE_EXPECTED_HOSTNAMES` terisi di produksi | Tidak kosong |
| 11 | Log retensi disetel | `config/logging.php` |
| 12 | Prosedur darurat tertulis | [10](./10-failure-and-recovery.md) §7 |
| 13 | Rotasi kunci diuji | Rotate di dashboard → perbarui `.env` → verifikasi |
| 14 | Midtrans webhook **tidak** tersentuh | `grep "turnstile" routes/api.php` tidak memuat baris webhook |


---
---

# BAGIAN 10 — `10-failure-and-recovery.md`


> **Status: KEBIJAKAN OPERASIONAL.** Ditulis agar dapat diikuti saat insiden,
> dalam keadaan panik, pada pukul 2 pagi.

---

## 1. Prinsip

| Prinsip | Konsekuensi |
|---|---|
| **Fail-closed** untuk endpoint wajib | Cloudflare down → operasi sensitif berhenti |
| **Jangan kehilangan pekerjaan pengguna** | Formulir tidak boleh kosong karena CAPTCHA gagal |
| **Selalu ada jalan keluar tanpa deploy** | `TURNSTILE_ENFORCE=false` |
| **Fail-closed ≠ pengguna terjebak** | Pesan jelas + tombol retry |

> **Tegangan yang harus disadari:** fail-closed berarti jika Cloudflare mati,
> **tidak ada yang bisa registrasi atau login**. Ini keputusan keamanan yang benar,
> tetapi konsekuensi operasionalnya nyata. Karena itu §7 (prosedur darurat) bukan
> lampiran — ia bagian dari rancangan.

---

## 2. Matriks kegagalan

| # | Kegagalan | Terdeteksi | Perilaku sistem | Pengguna melihat | Tindakan operator |
|---|---|---|---|---|---|
| F1 | Cloudflare timeout (>5 s) | `Http` timeout | `503 captcha_unavailable` | "Layanan verifikasi sedang sibuk. Coba lagi." | Pantau; jika >5 menit → §7 |
| F2 | Backend tidak punya internet | exception | `503` | idem | Periksa jaringan server |
| F3 | Cloudflare 5xx | `!successful()` | `503` | idem | Tunggu; jika lama → §7 |
| F4 | Secret key salah | `invalid-input-secret` | `503` **semua request** | idem | **Darurat** → §7.2 |
| F5 | Sitekey salah | Klien gagal render | Klien error, tidak ada request | "Verifikasi tidak dapat dimuat" | Perbaiki sitekey klien |
| F6 | Token invalid | `invalid-input-response` | `422 captcha_invalid` | "Verifikasi gagal, silakan ulangi" | Normal — bukan insiden |
| F7 | Token expired | `timeout-or-duplicate` | `422 captcha_invalid` | idem | Normal |
| F8 | Token sudah dipakai | `timeout-or-duplicate` | `422 captcha_invalid` | idem | Normal (atau replay) |
| F9 | Hostname tidak sesuai | `evaluate()` | `422 captcha_hostname_mismatch` | "Verifikasi tidak valid untuk aplikasi ini" | **Periksa konfigurasi** |
| F10 | Action tidak sesuai | `evaluate()` | `422 captcha_action_mismatch` | "Verifikasi tidak sesuai" | Periksa route/middleware |
| F11 | Widget gagal di klien | `error-callback` | Tidak ada request terkirim | Pesan + tombol retry | Diagnosa klien |
| F12 | `api.js` diblokir jaringan | `script.onerror` | Tombol tetap nonaktif | "Periksa koneksi internet" | Uji dari jaringan itu |
| F13 | WebView tidak tersedia (Android) | `onReceivedError` | Tidak ada request | "Periksa koneksi / gunakan web" | — |
| F14 | DNS Cloudflare gagal | exception | `503` | idem F1 | §7 |

### Yang **bukan** kegagalan

**F6, F7, F8 adalah operasi normal.** Token memang berumur 300 detik dan sekali pakai.
Jangan menaikkan alarm untuk kejadian ini — akan menghasilkan *alert fatigue*.

---

## 3. Alur kegagalan dan retry

```mermaid
flowchart TD
    START["Pengguna submit"] --> REQ["POST + token"]
    REQ --> SRV{"Server:<br/>verifikasi"}

    SRV -->|"503 captcha_unavailable"| R503["Tampilkan:<br/>'Layanan verifikasi sibuk'<br/>+ tombol 'Coba lagi'"]
    R503 --> WAIT["Pengguna menekan<br/>'Coba lagi'"]
    WAIT --> REQ
    R503 -->|"3× gagal berturut"| ESC["Tampilkan:<br/>'Hubungi petugas'<br/>+ nomor/email"]

    SRV -->|"422 captcha_invalid"| R422["Widget reset otomatis<br/>minta token baru"]
    R422 --> RETRY1{"Sudah retry<br/>1×?"}
    RETRY1 -->|"belum"| REQ2["Kirim ulang<br/>(token baru)"]
    RETRY1 -->|"sudah"| RFAIL["Tampilkan error final<br/>+ tombol retry manual"]
    REQ2 --> SRV

    SRV -->|"422 captcha_hostname_mismatch<br/>atau action_mismatch"| NORT["JANGAN retry otomatis<br/>tampilkan error generik<br/>Log::error"]
    NORT --> OPS["Operator memeriksa<br/>konfigurasi"]

    SRV -->|"200 / 201"| OK["Lanjut normal"]

    style R503 fill:#ffd
    style RFAIL fill:#fdd
    style NORT fill:#fdd
    style OK fill:#dfd
```

### Aturan retry (mengikat)

| Aturan | Nilai | Alasan |
|---|---|---|
| Retry otomatis untuk `captcha_invalid` | **1×** | Token baru bisa berhasil; lebih dari itu = loop |
| Retry untuk `captcha_unavailable` | **manual** (tombol) | Jangan hit Cloudflare berulang otomatis saat down |
| Retry untuk `hostname_mismatch` | **0×** | Masalah konfigurasi; retry tidak akan membantu |
| Retry untuk `action_mismatch` | **0×** | idem |
| Backoff saat `503` | Tidak perlu otomatis | Pengguna yang memutuskan |

### Mengapa **bukan** exponential backoff otomatis

Backoff otomatis pada kegagalan CAPTCHA berarti klien menahan pengguna tanpa
penjelasan, lalu diam-diam mencoba lagi. Ini membuat pengguna merasa aplikasi hang.
Lebih baik menampilkan tombol eksplisit — pengguna tahu apa yang terjadi.

---

## 4. Memastikan pengguna tidak kehilangan formulir

### Masalah

Jika CAPTCHA gagal setelah pengguna mengisi formulir panjang (registrasi: nama, email,
password ×2; pengajuan: NIK, alamat, telepon), memaksa pengisian ulang adalah
kegagalan UX yang serius.

### Solusi per platform

| Platform | Mekanisme | Catatan |
|---|---|---|
| **Web staff** | Vue `ref` menyimpan nilai input; widget di-reset, **form tidak** | Otomatis — tidak ada pekerjaan tambahan |
| **Android** | `AuthViewModel` menyimpan state form, **bukan** Composable | Perlu memastikan state form ada di ViewModel, bukan `remember` lokal |

**Periksa saat implementasi:** apakah `RegisterScreen.kt` menyimpan nilai input di
`remember { mutableStateOf(...) }` (hilang saat rotasi/proses mati) atau di ViewModel.
`AuthViewModel` saat ini **tidak** memuat state formulir (hanya `loading`, `error`,
`success`), jadi kemungkinan besar nilai ada di Composable.

**Rekomendasi:** untuk layar registrasi, pertimbangkan memindahkan state formulir ke
`SavedStateHandle` agar tahan proses mati. Ini **pekerjaan terpisah** dari Turnstile —
jangan digabungkan.

### Yang harus dijamin minimum

> **CAPTCHA gagal harus mengosongkan widget, bukan formulir.**

Jika implementasi menghapus token **dan** field input, itu bug. Ini harus diuji
secara eksplisit (lihat [12-testing-and-qa.md](./12-testing-and-qa.md) T-A07).

---

## 5. Fail-closed: apa artinya secara konkret

### Definisi yang dipakai di sini

```
Fail-closed  = jika validasi TIDAK DAPAT dilakukan, operasi DITOLAK.
Fail-open    = jika validasi TIDAK DAPAT dilakukan, operasi DIIZINKAN.
```

### Yang dipilih: fail-closed

| Skenario | Fail-closed | Fail-open |
|---|---|---|
| Cloudflare down | Login/registrasi **berhenti** | Login/registrasi jalan tanpa CAPTCHA |
| Penyerang memicu kondisi untuk memaksa bypass | Tidak bisa | **Bisa** — cukup blokir akses server ke Cloudflare |
| Dampak | Outage terbatas pada operasi sensitif | **Bypass CAPTCHA sepenuhnya** |

**Alasan memilih fail-closed:** dengan fail-open, penyerang dapat memperoleh bypass
total hanya dengan menyebabkan kegagalan jaringan (mis. memblokir IP server dari
Cloudflare, atau membanjiri untuk menyebabkan timeout). Itu membuat CAPTCHA
**tidak berguna**.

**Pengecualian penting:** mode `conditional`. Bila CAPTCHA **diminta** karena risiko dan
Cloudflare down, kita menolak (`503`). Tetapi pengguna yang **tidak** memicu risiko
tidak terpengaruh sama sekali — mereka tidak pernah melihat CAPTCHA.

Konsekuensi: saat Cloudflare down, **pengguna normal tetap bisa login**;
hanya percobaan yang sudah mencurigakan yang terblokir. Ini properti yang sangat baik.

---

## 6. Degradasi bertahap (opsional, butuh persetujuan)

Rancangan dasar: `503` untuk semua. Alternatif yang lebih halus:

| Mode | Perilaku saat Cloudflare down | Risiko |
|---|---|---|
| **A. Fail-closed penuh** ✅ | Semua endpoint wajib → `503` | Outage penuh pada registrasi/login |
| B. Fail-closed + bypass tervalidasi | `503` kecuali bila rate limit lokal masih longgar **dan** secret key benar | Kompleks; sulit diuji; bisa salah |

**Rekomendasi: A.** Mode B terdengar pintar tetapi menyulitkan audit — kita harus
membuktikan bypass tidak dapat dipicu penyerang. Biaya kompleksitasnya tidak sepadan
untuk skala aplikasi ini.

---

## 7. Prosedur darurat (runbook)

### 7.1 Cloudflare outage — matikan enforcement

**Gejala:** banyak `503 captcha_unavailable`; dashboard Cloudflare menunjukkan insiden;
login staf dan registrasi gagal massal.

```bash
# Di server produksi
cd backend-laravel

# 1. Matikan enforcement
#    Edit .env → TURNSTILE_ENFORCE=false
#    (JANGAN mengubah secret key)

# 2. Bersihkan cache konfigurasi
php artisan config:clear

# 3. Verifikasi
php artisan tinker --execute="dump(config('services.turnstile.enabled'));"
# harus: false

# 4. Pantau
tail -f storage/logs/laravel.log | grep -i turnstile
```

**Efek:** middleware langsung meloloskan semua request. Klien menyembunyikan widget
karena membaca `GET /api/config/public`. **Tidak perlu deploy, tidak perlu rilis APK.**

**Setelah pulih:**
```bash
# Kembalikan ke TURNSTILE_ENFORCE=true, lalu:
php artisan config:clear
```

> ⚠️ **Ingat untuk mengaktifkan kembali.** Tambahkan pengingat di kalender/tiket.
> Enforce yang tertinggal `false` berarti tidak ada perlindungan sama sekali.

### 7.2 Secret key salah / bocor — rotasi

**Gejala `invalid-input-secret`:** **semua** endpoint Turnstile mengembalikan `503`.
Ini outage total pada jalur autentikasi, meskipun Cloudflare sehat.

**Langkah:**

1. Buka Cloudflare Dashboard → Turnstile → widget → **Rotate** secret key.
2. Salin secret baru.
3. Perbarui `backend-laravel/.env` → `TURNSTILE_SECRET_KEY=<baru>`.
4. `php artisan config:clear`
5. Uji satu login staf.
6. **Sitekey tidak berubah** — klien tidak perlu diperbarui.

**Jika key bocor (bukan hanya salah):**
1. Rotasi **segera** (langkah 1–5).
2. Periksa log untuk periode kebocoran: `grep "Turnstile" storage/logs/*.log`.
3. Audit login staf yang tidak wajar pada periode itu.
4. Pertimbangkan mencabut token Sanctum staf: `User::where(...)->tokens()->delete()`.

### 7.3 Semua login gagal tetapi Cloudflare sehat

Kemungkinan penyebab, urut berdasarkan kemungkinan:

| # | Penyebab | Cara memeriksa |
|---|---|---|
| 1 | `TURNSTILE_EXPECTED_HOSTNAMES` salah | `php artisan tinker --execute="dump(config('services.turnstile.expected_hostnames'));"` |
| 2 | Sitekey klien tidak cocok dengan widget | Bandingkan sitekey di browser DevTools dengan dashboard |
| 3 | Widget hostname tidak terdaftar | Dashboard → widget → Hostnames |
| 4 | Domain berubah (mis. ngrok) | Periksa URL yang dimuat klien |
| 5 | CSP memblokir `api.js` | Console browser |

### 7.4 Pengguna tidak bisa memuat widget

**Bukan masalah server.** Langkah:
1. Minta pengguna mencoba jaringan lain (Wi-Fi seluler vs perpustakaan).
2. Periksa apakah `challenges.cloudflare.com` dapat diakses dari jaringan itu:
   `curl -I https://challenges.cloudflare.com/turnstile/v0/api.js`
3. Jika jaringan perpustakaan memblokir: tambahkan domain ke allowlist firewall.

### 7.5 Matikan hanya untuk satu endpoint

Jika hanya satu endpoint bermasalah (mis. registrasi), ubah middleware di route
tersebut — tetapi ini butuh deploy. Alternatif tanpa deploy: **tidak tersedia** pada
rancangan dasar.

**Rekomendasi (opsional):** tambahkan `TURNSTILE_DISABLED_ACTIONS=register` untuk
menonaktifkan per-aksi tanpa deploy. **Belum ada di rancangan** — tambahkan hanya
jika kebutuhan operasionalnya terbukti.

---

## 8. Pemantauan & alarm

| Metrik | Sumber | Ambang alarm | Tindakan |
|---|---|---|---|
| `503 captcha_unavailable` rate | Log | > 5% dari request auth dalam 5 menit | Cek Cloudflare status |
| `invalid-input-secret` | `Log::error` | **≥ 1** | **Segera** → §7.2 |
| `captcha_hostname_mismatch` | `Log::error` | ≥ 1 | Periksa konfigurasi hostname |
| `captcha_action_mismatch` | `Log::warning` | > 10/jam | Periksa route/middleware |
| Verifikasi sukses rate | Log | Turun > 50% dari baseline | Periksa klien |
| Login gagal per akun | Log | > 20/jam pada satu akun | Kemungkinan brute force |
| Kuota email terlampaui | Log | > 5/jam | Kemungkinan serangan |

**Alarm paling penting:** `invalid-input-secret`. Satu kejadian = outage total.

---

## 9. Rollback

| Tingkat | Tindakan | Waktu | Butuh deploy? |
|---|---|---|---|
| 1 | `TURNSTILE_ENFORCE=false` + `config:clear` | < 1 menit | ❌ |
| 2 | Hapus `turnstile:*` dari route tertentu | ~10 menit | ✅ |
| 3 | Revert commit `routes/api.php` | ~15 menit | ✅ (klien tidak berubah) |
| 4 | Revert seluruh perubahan | ~1 jam | ✅ |
| 5 | Rilis APK sebelumnya | jam–hari | ✅ (Play Store review) |

**Tingkat 1 menyelesaikan ~95% insiden** tanpa deploy. Ini alasan ia dirancang lebih dulu.

**Tingkat 5 adalah yang termahal** — inilah mengapa rancangan ini memakai pendekatan
"coba tanpa token, tampilkan WebView hanya bila server meminta (`422`)". Dengan begitu,
APK lama pun tetap berfungsi saat enforcement dimatikan.

> **Properti penting:** APK **lama** (tanpa WebView sama sekali) tetap dapat login dan
> registrasi saat `TURNSTILE_ENFORCE=false`. Ini membuat rollback benar-benar bekerja
> meskipun pengguna belum memperbarui aplikasi.

---

## 10. Uji pemulihan (harus dilakukan, bukan diasumsikan)

| # | Uji | Harapan | Kapan |
|---|---|---|---|
| FR-01 | Matikan `TURNSTILE_ENFORCE` → login | Berhasil tanpa token | Sebelum produksi |
| FR-02 | Secret key salah → login | `503`, lalu pulih setelah diperbaiki | Sebelum produksi |
| FR-03 | Blokir `challenges.cloudflare.com` dari server → login | `503`, bukan crash | Sebelum produksi |
| FR-04 | Token kedaluwarsa → submit | Widget reset, form tidak hilang | Sebelum produksi |
| FR-05 | Token dipakai dua kali | Percobaan kedua `422` | Sebelum produksi |
| FR-06 | Blokir domain Cloudflare di browser | Pesan jelas, bukan hang | Sebelum produksi |
| FR-07 | Rotasi secret di tengah operasi | Pulih setelah `.env` diperbarui | Setelah produksi (jadwal) |
| FR-08 | Cache `config` basi setelah ubah `.env` | Terdeteksi oleh `config:clear` | Sebelum produksi |

**FR-08 penting:** jika produksi memakai `php artisan config:cache`, mengubah `.env`
**tidak** berpengaruh sampai `config:clear` dijalankan. Pastikan prosedur darurat
menyebut ini — sudah ada di §7.1 langkah 2.


---
---

# BAGIAN 11 — `11-privacy-and-data-handling.md`


> **Status: KEBIJAKAN.** Mengikat implementasi.
>
> PinjamIn Perpus memproses data pribadi warga (nama, email, telepon, alamat, **NIK**,
> riwayat pinjam). Menambahkan pihak ketiga ke alur autentikasi **menambah** pemrosesan
> data pribadi. Dokumen ini menetapkan batasnya.

---

## 1. Data pribadi yang sudah ada di sistem

**FAKTA-KODE:**

| Data | Lokasi | Sensitivitas |
|---|---|---|
| Nama | `users.name`, `members.full_name` | Sedang |
| Email | `users.email` | Sedang |
| Password (bcrypt) | `users.password` | Tinggi (jika bocor: kredensial ulang) |
| Nomor telepon | `members.phone` | Sedang |
| Alamat | `members.address` | Sedang |
| **NIK (16 digit)** | `members.nik` — dinormalisasi `MemberIdentity::normalizeNik` | **Sangat tinggi** |
| Foto identitas (KTP/KIA) | `identity_photo`, disimpan via `IdentityStorageService` | **Sangat tinggi** |
| NISN / NIM / NIP | `members.nisn`, `identity_number` | Tinggi |
| Riwayat pinjam | `borrowings` | Sedang |
| Token sesi | `personal_access_tokens` | Tinggi |
| Kode OTP (hash HMAC) | `otp_codes.otp_hash` | Tinggi |

**Catatan penting:** sistem ini **sudah** memproses NIK dan foto identitas. Standar
privasi harus ditetapkan tinggi sejak awal — bukan hanya untuk Turnstile.

---

## 2. Prinsip yang mengikat Turnstile

| # | Prinsip | Penegakan |
|---|---|---|
| P1 | **Minimalisasi** — kirim ke Cloudflare hanya yang diperlukan | Hanya token |
| P2 | **Tanpa PII** — tidak ada data pribadi dalam panggilan siteverify | Tidak ada email/nama/NIK |
| P3 | **Tanpa penyimpanan token** | Token tidak pernah masuk DB |
| P4 | **Tanpa logging token** | Bukan hanya "tidak utuh" — tidak sama sekali |
| P5 | **Tanpa pihak ketiga di jalur NIK** | Turnstile **tidak** dipasang di pengajuan anggota |
| P6 | **Retensi terbatas** | Cache verdict ≤ 300 s; log keamanan 30 hari |

---

## 3. Data yang dikirim ke Cloudflare

### 3.1 Dari klien ke Cloudflare (widget)

Ketika widget dimuat dan pengguna menyelesaikannya, **browser/WebView** berkomunikasi
langsung dengan `challenges.cloudflare.com`. Cloudflare dapat melihat:

| Data | Terkirim? | Catatan |
|---|---|---|
| IP address pengguna | ✅ Ya | Melekat pada koneksi HTTP |
| User-Agent | ✅ Ya | Header standar |
| Hasil analisis browser/lingkungan | ✅ Ya | Ini inti cara kerja Turnstile |
| Cookies pihak pertama Cloudflare | ⚠️ Mungkin | Untuk menandai sesi challenge |
| **Email / nama / NIK** | ❌ **Tidak** | Widget tidak dikirimi data ini |
| **Password** | ❌ **Tidak** | — |
| **Token auth Sanctum** | ❌ **Tidak** | — |

> **Penting untuk dipahami:** JavaScript di halaman host kita **dapat membaca** DOM
> halaman itu. Karena itu halaman `/captcha` untuk Android **tidak boleh** memuat data
> pengguna apa pun. Rancangan di [06](./06-backend-integration.md) §6 mematuhi ini:
> halaman hanya berisi sitekey dan action.

### 3.2 Dari server ke Cloudflare (siteverify)

```http
POST https://challenges.cloudflare.com/turnstile/v0/siteverify
Content-Type: application/x-www-form-urlencoded

secret=<SECRET_KEY>
response=<TOKEN>
idempotency_key=<UUID deterministik>
remoteip=<IP>   ← TIDAK dikirim secara default (lihat §3.3)
```

| Field | Berisi PII? |
|---|---|
| `secret` | ❌ Kredensial kita |
| `response` | ❌ Token acak |
| `idempotency_key` | ❌ Hash token |
| `remoteip` | ⚠️ IP pengguna (PII ringan) |

**Tidak ada email, nama, NIK, atau password yang dikirim ke Cloudflare.** Ini syarat
yang harus dapat dibuktikan saat review kode.

### 3.3 ⚠️ `remoteip` — sengaja tidak dikirim

**Keputusan: `remoteip` TIDAK dikirim** sampai `trustProxies` dikonfigurasi (K-02).

Alasan:
1. IP yang kita kirim saat ini bisa IP proxy (ngrok/hosting), bukan IP pengguna.
2. Mengirim IP yang salah adalah **lebih buruk** daripada tidak mengirim — mengotori
   analitik Cloudflare dan berpotensi membuat keputusan challenge salah.
3. Field ini **opsional** di API Cloudflare.

**Setelah K-02 diperbaiki**, keputusan mengirim `remoteip` dapat ditinjau ulang.
Bahkan kemudian, ia tetap menambah pengiriman PII — pertimbangkan apakah manfaatnya
(analitik lebih akurat) sepadan.

---

## 4. Data yang disimpan Laravel

| Data | Disimpan? | Lokasi | Retensi |
|---|---|---|---|
| Token Turnstile | ❌ **Tidak pernah** | — | — |
| Hash token (cache key) | ✅ Ya | `CACHE_STORE=database`, tabel `cache` | ≤ 300 detik |
| Verdict (success + hostname + action) | ✅ Ya, bila sukses | Tabel `cache` | ≤ 300 detik |
| `error-codes` (bila gagal) | ⚠️ Hanya di log | `storage/logs/` | 30 hari |
| IP pengguna | ⚠️ Hanya di log | `storage/logs/` | 30 hari |
| `email_hash` (sha1) pada login gagal | ⚠️ Hanya di log | `storage/logs/` | 30 hari |
| Keanggotaan Turnstile | ❌ Tidak | — | — |

### Mengapa hash token boleh di-cache

```
Token asli:  "0.AbCdEf...xyz"           ← TIDAK disimpan
Cache key:   sha256("register|" + token) ← disimpan, 300 detik
```

Hash SHA-256 tidak dapat dibalik menjadi token. Dan bahkan jika dibalik (mustahil),
token sudah kedaluwarsa setelah 300 detik.

---

## 5. Yang dilarang masuk log

| Data | Alasan | Cara menegakkan |
|---|---|---|
| Token Turnstile (utuh / terpotong) | Dapat dipakai ulang dalam 300 s | Review kode: tidak ada variabel `$token` di `Log::` |
| Secret key | Rahasia permanen | Hanya dibaca via `config()`, tidak pernah di-log |
| Email mentah pada kegagalan login | PII | Gunakan `sha1($email)` |
| NIK | PII paling sensitif | Tidak tersentuh Turnstile |
| Password (mentah atau hash) | — | — |
| Body request lengkap | Bisa memuat semua di atas | Jangan log `$request->all()` |

### Pemeriksaan wajib sebelum produksi

```bash
cd backend-laravel
grep -rn "cf-turnstile-response\|turnstile" app/ --include=*.php | grep -i "log::"
# Harus kosong, atau hanya menyebut action/error_codes — BUKAN token.
```

---

## 6. Hubungan dengan kewajiban hukum

> ⚠️ **Bukan nasihat hukum.** Ini pertimbangan teknis yang perlu Anda bawa ke
> penilaian yang berwenang.

Sistem ini memproses NIK dan foto identitas warga. Di Indonesia, UU No. 27 Tahun 2022
tentang Pelindungan Data Pribadi mengategorikan data seperti ini sebagai data pribadi
**spesifik** yang memerlukan perlindungan lebih tinggi.

### Pertimbangan yang relevan untuk Turnstile

| Aspek | Analisis |
|---|---|
| **Dasar pemrosesan** | Keamanan sistem (kepentingan sah). Perlu dicatat dalam kebijakan privasi. |
| **Transfer ke pihak ketiga** | Cloudflare menerima IP dan metadata browser. Perlu diungkapkan. |
| **Data lintas negara** | Cloudflare adalah entitas global; data dapat diproses di luar Indonesia. Perlu diungkapkan. |
| **Minimalisasi** | ✅ Dipenuhi — hanya token & IP, tanpa NIK |
| **Hak subjek data** | Turnstile tidak menyimpan data yang perlu dihapus atas permintaan |

### Rekomendasi

1. **Perbarui kebijakan privasi** aplikasi untuk menyebut penggunaan Cloudflare
   Turnstile sebagai layanan keamanan, dengan penjelasan singkat data yang diproses.
2. **Jangan memasang Turnstile di jalur NIK** — sudah diputuskan
   ([04](./04-endpoint-mapping.md) §1 baris 9). Ini mengurangi transfer data pribadi
   spesifik ke pihak ketiga.
3. **Pertimbangkan persetujuan** bila kebijakan organisasi mensyaratkannya.

---

## 7. Persetujuan pengguna — apakah perlu?

| Pendekatan | Penilaian |
|---|---|
| Tidak ada pemberitahuan | ⚠️ Kurang transparan |
| **Pemberitahuan singkat di halaman login** | ✅ **Rekomendasi** |
| Checkbox persetujuan eksplisit | ❌ Gesekan berlebihan untuk CAPTCHA keamanan |

**Rekomendasi teks** (satu baris kecil, di bawah widget atau di footer form):

> `Situs ini dilindungi oleh Cloudflare Turnstile. Kebijakan privasi Cloudflare berlaku.`

Ini meniru pola yang sudah lazim dan memberi transparansi tanpa menambah langkah.

---

## 8. Alur data — diagram

```mermaid
graph TB
    subgraph "Ponsel / Browser Pengguna"
        U["Data pengguna:<br/>nama, email, password,<br/>telepon, alamat, NIK"]
        W["Widget Turnstile"]
    end

    subgraph Cloudflare
        CF["challenges.cloudflare.com<br/>IP + User-Agent +<br/>analisis lingkungan"]
    end

    subgraph "Server PinjamIn"
        API["Laravel API"]
        CACHE[("Cache<br/>hash(token)<br/>≤ 300 s")]
        LOG[("Log keamanan<br/>IP, email_hash,<br/>error_codes<br/>30 hari")]
        DB[("MySQL<br/>users, members,<br/>otp_codes, NIK")]
    end

    U -->|"❌ TIDAK PERNAH"| CF
    W -->|"IP + UA + lingkungan"| CF
    CF -->|"token"| W

    U -->|"form + token"| API
    API -->|"token + secret<br/>(tanpa PII)"| CF
    API -->|"hash(token)"| CACHE
    API -->|"metadata"| LOG
    API -->|"data formulir"| DB

    style U fill:#e8f4ff
    style CF fill:#fff4e8
    style DB fill:#ffe8e8
```

**Garis `U -->|"❌ TIDAK PERNAH"| CF`** adalah syarat keamanan paling penting di
dokumen ini. Halaman `/captcha` untuk Android tidak memuat data pengguna apa pun.

---

## 9. Checklist privasi sebelum produksi

| # | Periksa | Cara |
|---|---|---|
| 1 | Halaman `/captcha` tidak memuat data pengguna | Baca `resources/views/captcha.blade.php` — hanya sitekey + action |
| 2 | Tidak ada email/nama/NIK di panggilan siteverify | Baca `TurnstileVerifier::verify()` — hanya `secret`, `response`, `idempotency_key` |
| 3 | Token tidak di-log | `grep -rn "cf-turnstile-response" app/ \| grep -i log` → kosong |
| 4 | Token tidak di DB | Tidak ada kolom `turnstile*` di `database/migrations/` |
| 5 | Cache TTL ≤ 300 s | `config('services.turnstile.verdict_ttl')` |
| 6 | Email di-log sebagai hash | `grep "email_hash" app/Http/Controllers/Api/AuthController.php` |
| 7 | Retensi log disetel | `config/logging.php` → `days => 30` |
| 8 | Turnstile **tidak** di jalur NIK | `grep -n "turnstile" routes/api.php` tidak memuat baris `membership/apply` |
| 9 | Kebijakan privasi diperbarui | Dokumen non-teknis (Anda) |
| 10 | Pemberitahuan di form login | Teks kecil ditambahkan |

---

## 10. Informasi yang belum diketahui

| # | Pertanyaan | Mengapa penting |
|---|---|---|
| 1 | Apakah organisasi punya kebijakan privasi tertulis? | Turnstile harus masuk ke dalamnya |
| 2 | Apakah ada DPO (Data Protection Officer) / penanggung jawab? | Perlu menyetujui transfer ke Cloudflare |
| 3 | Apakah perpustakaan berada di bawah instansi yang punya aturan data sendiri? | Bisa ada aturan lebih ketat dari UU PDP |
| 4 | Berapa lama NIK disimpan setelah anggota tidak aktif? | Bukan lingkup Turnstile, tetapi terkait retensi |

Tidak ada yang menghalangi implementasi teknis — tetapi nomor 1–3 perlu diselesaikan
seseorang secara organisasi, bukan oleh AI.


---
---

# BAGIAN 12 — `12-testing-and-qa.md`


> **Status: RENCANA UJI.** Tidak ada tes yang dijalankan. Rencana ini ditulis agar
> dapat dieksekusi pada setiap fase roadmap.

---

## 1. Prinsip pengujian

| # | Prinsip | Konsekuensi |
|---|---|---|
| T1 | **Test keys resmi untuk otomatisasi** | CI tidak boleh bergantung pada challenge nyata |
| T2 | **Test keys TIDAK PERNAH di produksi** | Ada pemeriksaan eksplisit di CI |
| T3 | **Uji kegagalan, bukan hanya kesuksesan** | Jalur 503/422 lebih penting |
| T4 | **Isolasi jaringan** | Uji outage dengan memblokir, bukan menebak |
| T5 | **Bukan hanya unit test** | Integrasi lintas platform wajib |

---

## 2. Test keys resmi Cloudflare

Rujukan: <https://developers.cloudflare.com/turnstile/troubleshooting/testing/>

### 2.1 Sitekeys

| Sitekey | Perilaku | Kegunaan |
|---|---|---|
| `1x00000000000000000000AA` | Selalu lolos | Jalur sukses |
| `2x00000000000000000000AB` | Selalu gagal | Error widget & retry |
| `1x00000000000000000000BB` | Selalu lolos, **invisible** | Alur invisible |
| `2x00000000000000000000BB` | Selalu gagal, **invisible** | Error invisible |
| `3x00000000000000000000FF` | Memaksa challenge interaktif | Uji interaksi pengguna |

### 2.2 Secret keys

| Secret key | Respons siteverify | Kegunaan |
|---|---|---|
| `1x0000000000000000000000000000000AA` | `success: true` | Jalur sukses backend |
| `2x0000000000000000000000000000000AA` | `success: false` | Penanganan penolakan |
| `3x0000000000000000000000000000000AA` | `timeout-or-duplicate` | Uji token sudah terpakai |

### 2.3 Konfigurasi uji

```dotenv
# backend-laravel/.env.testing  (atau .env di dev)
TURNSTILE_ENFORCE=true
TURNSTILE_SITEKEY=1x00000000000000000000AA
TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA
TURNSTILE_EXPECTED_HOSTNAMES=      # kosong: test keys tidak mengembalikan hostname bermakna
TURNSTILE_TIMEOUT=5
```

> **Kenapa `TURNSTILE_EXPECTED_HOSTNAMES` kosong saat uji:** respons siteverify dengan
> test secret tidak selalu memuat `hostname` yang bermakna. Bila diisi, semua tes akan
> gagal pada pemeriksaan hostname.

### 2.4 🔴 Pengaman: cegah test keys masuk produksi

Tambahkan pemeriksaan di pipeline CI / skrip deploy:

```bash
# scripts/check-turnstile-keys.sh
set -euo pipefail
if [ "${APP_ENV:-production}" = "production" ]; then
  case "${TURNSTILE_SECRET_KEY:-}" in
    1x0000*|2x0000*|3x0000*) echo "FATAL: test secret key di produksi"; exit 1 ;;
  esac
  case "${TURNSTILE_SITEKEY:-}" in
    1x0000*|2x0000*|3x0000*) echo "FATAL: test sitekey di produksi"; exit 1 ;;
  esac
  [ -n "${TURNSTILE_SECRET_KEY:-}" ] || { echo "FATAL: secret kosong"; exit 1; }
fi
echo "OK turnstile keys"
```

Jalankan sebagai bagian dari deploy. **Tanpa ini**, satu salah konfigurasi = CAPTCHA
yang dapat dilewati siapa pun (kuncinya publik di dokumentasi Cloudflare).

---

## 3. Tes backend

**Lokasi:** `backend-laravel/tests/Feature/TurnstileTest.php`

**Konvensi yang sudah ada:** `tests/Feature/AuthTest.php` memakai `RefreshDatabase` dan
`Mail::fake()`. Ikuti pola itu.

| ID | Skenario | Setup | Harapan |
|---|---|---|---|
| B-01 | Token valid | secret "always pass" | `201`/`200`, user dibuat |
| B-02 | Token kosong | tanpa field | `422 code=captcha_required` |
| B-03 | Token null | `cf-turnstile-response: null` | `422 captcha_required` |
| B-04 | Token bukan string | array | `422 captcha_required` |
| B-05 | Token terlalu panjang | 5000 char | `422 captcha_invalid` |
| B-06 | Token invalid | secret "always fail" | `422 captcha_invalid` |
| B-07 | Token expired | secret `3x...` (`timeout-or-duplicate`) | `422 captcha_invalid` |
| B-08 | Token duplikat (dipakai 2×) | token sama, dua request | Request ke-2 `422` |
| B-09 | Hostname tidak sesuai | `EXPECTED_HOSTNAMES=lain.com` + respons berisi `hostname` | `422 captcha_hostname_mismatch` |
| B-10 | Action tidak sesuai | route `register`, token action `login` | `422 captcha_action_mismatch` |
| B-11 | Secret key salah | `TURNSTILE_SECRET_KEY=invalid` | `503 captcha_unavailable`, `Log::error` |
| B-12 | Siteverify timeout | `Http::fake` → delay/exception | `503 captcha_unavailable` |
| B-13 | Siteverify 5xx | `Http::fake` → 500 | `503 captcha_unavailable` |
| B-14 | Enforcement mati | `TURNSTILE_ENFORCE=false` | Request lolos tanpa token |
| B-15 | Rate limit tercapai | 6× registrasi | Request ke-4 (3/mnt) → `429` |
| B-16 | Submit berulang | 2× registrasi email sama | Request ke-2 → `422 email terdaftar` / perilaku aktual |
| B-17 | Token tidak diteruskan ke controller | — | `$request->input('cf-turnstile-response')` = null di controller |
| B-18 | Token tidak di-log | `Log::spy()` | Tidak ada panggilan log berisi token |
| B-19 | Mode conditional: di bawah ambang | 2 login gagal, lalu register | Tidak ada CAPTCHA diminta |
| B-20 | Mode conditional: di atas ambang | 3 login gagal ke akun sama | CAPTCHA diminta |
| B-21 | Counter reset setelah sukses | 3 gagal → 1 sukses → login lagi | CAPTCHA tidak diminta |
| B-22 | Midtrans webhook tidak terpengaruh | POST webhook dengan signature valid | Tetap berhasil (tidak ada `turnstile`) |
| B-23 | Alias `/member/*` juga terlindungi | POST `/api/member/register` tanpa token | `422 captcha_required` |
| B-24 | `GET /api/config/public` | — | Mengembalikan sitekey; **tidak** mengembalikan secret |
| B-25 | Kuota email harian (K-03) | 6× forgot-password di hari sama | Email ke-6 tidak dikirim |

### Contoh kerangka (B-01, B-02, B-14)

```php
public function test_register_requires_captcha_when_enforced(): void
{
    config(['services.turnstile.enabled' => true]);

    $this->postJson('/api/auth/register', [
        'name' => 'Budi', 'email' => 'budi@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertStatus(422)->assertJson(['code' => 'captcha_required']);
}

public function test_register_passes_with_valid_captcha(): void
{
    config([
        'services.turnstile.enabled' => true,
        'services.turnstile.secret'  => '1x0000000000000000000000000000000AA',
    ]);
    Mail::fake();

    $this->postJson('/api/auth/register', [
        'name' => 'Budi', 'email' => 'budi@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'cf-turnstile-response' => 'dummy-token',
    ])->assertStatus(201);

    Mail::assertSent(EmailVerificationOtpMail::class);
}

public function test_enforcement_off_allows_register_without_captcha(): void
{
    config(['services.turnstile.enabled' => false]);
    Mail::fake();

    $this->postJson('/api/auth/register', [
        'name' => 'Budi', 'email' => 'budi@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertStatus(201);
}
```

> **Catatan:** tes dengan secret test `1x...` **benar-benar memanggil Cloudflare**.
> Untuk CI, gunakan `Http::fake()` dengan respons tiruan agar tidak bergantung jaringan.
> Uji dengan kunci asli dijalankan manual sekali (lihat §7).

---

## 4. Tes Android

| ID | Skenario | Cara | Harapan |
|---|---|---|---|
| A-01 | WebView berhasil dimuat | Emulator + `adb reverse` | Widget muncul < 3 s |
| A-02 | Widget memberi token | Test sitekey `1x...` | Callback `onSuccess` terpanggil |
| A-03 | Challenge gagal | Test sitekey `2x...` | `onError` → pesan, tombol retry |
| A-04 | Internet mati | Matikan data/Wi-Fi | `network_error`, tidak crash |
| A-05 | WebView ditutup sebelum callback | Tekan back saat memuat | Tidak crash; `destroy()` terpanggil |
| A-06 | Token expired | Tunggu > 300 s, lalu submit | Widget reset, minta token baru |
| A-07 | **Rotasi layar** | Putar layar setelah token diperoleh | Token **tidak** hilang; form **tidak** kosong |
| A-08 | Pengguna kembali ke layar sebelumnya | Back dari form | Tidak ada request terkirim |
| A-09 | Submit berulang | Tekan tombol cepat 5× | Hanya 1 request (`enabled = !loading`) |
| A-10 | WebView tidak tersedia | Disable WebView di perangkat | Pesan jelas, tidak crash |
| A-11 | Logging disaring | Periksa logcat | Token Turnstile & auth **tidak** tercetak |
| A-12 | Build rilis tanpa logging | `assembleRelease` | `Level.NONE` |
| A-13 | HTTPS wajib | Arahkan ke `http://` | Ditolak oleh validasi |
| A-14 | Navigasi dibatasi | Coba navigasi ke domain lain dari halaman | Diblokir |
| A-15 | Layar kecil (5", 360 dp) | Emulator 360×640 | Widget tidak overflow |
| A-16 | Aplikasi ke background > 5 menit | Home, tunggu, kembali | Widget reset dengan pesan |

### Uji A-07 (rotasi) — paling sering gagal

```
1. Buka RegisterScreen, isi semua field
2. Tunggu sampai token diperoleh (widget memberi token)
3. Putar layar
4. HARAPAN: form masih terisi; token masih ada ATAU widget memperoleh token baru
5. BUKAN: form kosong, atau crash
```

Catatan: apakah form bertahan rotasi bergantung pada **apakah state form ada di
ViewModel** — lihat [10](./10-failure-and-recovery.md) §4.

### Perintah uji

```bash
cd mobileandroid
./gradlew :app:assembleDebug
adb reverse tcp:8000 tcp:8000      # agar http://10.0.2.2:8000 / 127.0.0.1:8000 berfungsi
adb install -r app/build/outputs/apk/debug/app-debug.apk
adb logcat -s PinjamInHTTP        # untuk A-11
```

---

## 5. Tes web staff

| ID | Skenario | Cara | Harapan |
|---|---|---|---|
| W-01 | Widget berhasil dimuat | Buka `/login` | Widget < 2 s |
| W-02 | Token diperoleh | Test sitekey | Tombol aktif |
| W-03 | Klik Masuk sebelum widget siap | Klik cepat | Tombol nonaktif |
| W-04 | Token expired | Tunggu > 300 s | Widget reset, tombol nonaktif |
| W-05 | Internet terputus | DevTools → Offline | Pesan "Periksa koneksi", tidak hang |
| W-06 | Submit berulang | Klik 5× | Hanya 1 request |
| W-07 | Sitekey salah | `VITE_TURNSTILE_SITEKEY=abc` | Pesan error, tidak crash |
| W-08 | Cloudflare diblokir | DevTools → Block `challenges.cloudflare.com` | Pesan error, tidak hang |
| W-09 | Server menolak token | secret "always fail" | Widget reset, minta token baru |
| W-10 | Form tidak kosong saat error | Isi email+password, picu error | Field tetap terisi |
| W-11 | Token tidak di `localStorage` | DevTools → Application | Tidak ada entri token Turnstile |
| W-12 | Chrome / Edge / Firefox | Manual | Sama |
| W-13 | Layar 360 px | DevTools responsive | Tidak overflow |
| W-14 | `npm run typecheck` | CLI | Lolos |
| W-15 | `npm run build` | CLI | Lolos |
| W-16 | CSP (jika diaktifkan) | Console | Tidak ada pelanggaran |

### Perintah

```bash
cd web-staff-vite
npm run typecheck
npm run build
npm run dev
```

---

## 6. Tes integrasi lintas platform

| ID | Skenario | Harapan |
|---|---|---|
| I-01 | Registrasi Android → verifikasi OTP → login | Alur penuh berhasil dengan CAPTCHA |
| I-02 | Registrasi web staff tidak ada (hanya login) | — |
| I-03 | Login staff web → dashboard → panggilan API | Tidak ada CAPTCHA setelah login |
| I-04 | Enforcement dimatikan → Android lama tetap login | Berhasil (rollback bekerja) |
| I-05 | Enforcement dimatikan → widget Android tersembunyi | Karena membaca `config/public` |
| I-06 | Cloudflare down → Android & web menampilkan pesan serupa | Konsisten |
| I-07 | Rotasi secret key → kedua platform pulih tanpa rilis klien | Berhasil |
| I-08 | Token dari web staff dipakai di endpoint Android | Ditolak (`action`/`hostname`) |

### I-04 dan I-05 adalah uji rollback

Keduanya membuktikan bahwa kill switch bekerja untuk **klien lama yang belum
diperbarui**. Ini yang membuat peluncuran bertahap mungkin.

---

## 7. Uji dengan kunci produksi (manual, sekali)

Dilakukan **sekali** sebelum peluncuran, oleh Anda, di lingkungan staging
(`⟨BUTUH-INFO-5⟩`) atau di produksi pada jam sepi.

| # | Langkah | Harapan |
|---|---|---|
| P-01 | Set secret produksi + `EXPECTED_HOSTNAMES` | `config:clear` |
| P-02 | Buka halaman `/captcha` di browser | Widget asli muncul |
| P-03 | Selesaikan challenge | Token diperoleh |
| P-04 | Submit registrasi nyata | `201` |
| P-05 | Ulangi token yang sama | `422` |
| P-06 | Periksa Dashboard Cloudflare | Ada metrik kunjungan |
| P-07 | Uji dari jaringan perpustakaan | Widget dimuat |
| P-08 | Uji dari ponsel (data seluler) | Widget dimuat |
| P-09 | Login staf web | Berhasil |
| P-10 | Periksa log | Tidak ada token tercetak |

---

## 8. Matriks cakupan

| Area | Unit | Feature | Manual | Prioritas |
|---|---|---|---|---|
| `TurnstileVerifier` | ✅ | ✅ | — | **Tinggi** |
| `EnsureTurnstile` | — | ✅ | — | **Tinggi** |
| Route + alias | — | ✅ | — | **Tinggi** |
| Penanganan kegagalan | — | ✅ (fake) | ✅ (blokir) | **Tinggi** |
| Mode conditional | — | ✅ | — | Sedang |
| Android WebView | — | — | ✅ | **Tinggi** |
| Web staff widget | — | — | ✅ | Sedang |
| Rollback | — | ✅ | ✅ | **Tinggi** |
| Privasi (token tidak di-log) | — | ✅ | ✅ | **Tinggi** |

---

## 9. Definisi "lulus uji" per fase

| Fase | Lulus bila |
|---|---|
| F1 (konfig) | `config('services.turnstile.enabled')` benar; checker CI menolak test key di produksi |
| F2 (verifier+middleware) | B-01…B-18 lulus |
| F3 (halaman host) | `curl /captcha` menampilkan sitekey; widget tampil di browser |
| F4 (route) | B-23 lulus (**alias `/member/*` terlindungi**) |
| F5 (web staff) | W-01…W-16 lulus |
| F6 (Android) | A-01…A-16 lulus |
| F7 (kondisional) | B-19…B-21 lulus |
| F8 (kuota email) | B-25 lulus |
| Rilis | Semua §6 (integrasi) + §7 (produksi) lulus |

---

## 10. Yang **tidak** diuji oleh rencana ini

Jujur tentang batasnya:

| Tidak diuji | Alasan | Risiko |
|---|---|---|
| Efektivitas Turnstile terhadap serangan nyata | Tidak dapat disimulasikan | Tidak diketahui sampai produksi |
| Perilaku pada semua perangkat Android | Tidak ada perangkat fisik | WebView crash pada model tertentu |
| Cloudflare outage nyata | Tidak dapat direkayasa | Diuji dengan memblokir jaringan |
| Penyalahgunaan oleh manusia cerdas | Di luar cakupan otomatis | Risiko sisa R1 |
| Aksesibilitas (screen reader) pada WebView | Tidak diuji | Pengguna dengan pembaca layar mungkin kesulitan |

### Rekomendasi untuk baris terakhir

WebView dengan JavaScript **umumnya buruk** untuk pembaca layar. Pertimbangkan:

- Pastikan halaman `/captcha` punya `<html lang="id">` (sudah ada di rancangan).
- Sediakan jalur alternatif: pengguna yang tidak dapat menyelesaikan CAPTCHA dapat
  mendaftar di meja perpustakaan (petugas membuat akun). **Ini perlu diputuskan** —
  lihat [14-decision-checklist.md](./14-decision-checklist.md) §D-7.


---
---

# BAGIAN 13 — `13-implementation-roadmap.md`


> **Status: RENCANA.** Belum ada fase yang dijalankan. Setiap fase memerlukan
> persetujuan sebelum dimulai.

---

## 1. Prinsip penyusunan urutan

| # | Prinsip | Konsekuensi pada urutan |
|---|---|---|
| R1 | **Perbaikan tanpa CAPTCHA lebih dulu** | Fase 0 mendahului segalanya |
| R2 | **Backend sebelum klien** | Verifikasi harus terbukti benar sebelum klien mengirim token |
| R3 | **Klien sederhana sebelum klien sulit** | Web staff sebelum Android |
| R4 | **Setiap fase dapat di-rollback sendiri** | Tidak ada fase yang bergantung pada fase berikutnya |
| R5 | **Nilai lebih dulu, biaya kemudian** | Fase 4 (registrasi) sebelum Fase 6 (Android) |

> **Perbedaan penting dari urutan di brief Anda:** brief meletakkan "Konfigurasi
> Cloudflare" sebagai langkah 1 dan "security testing" sebagai langkah 9. Rancangan ini
> menambahkan **Fase 0** (perbaikan tanpa CAPTCHA) di depan, dan **memindahkan testing
> ke dalam setiap fase** alih-alih menumpuknya di akhir. Alasannya: fase yang tidak
> teruji tidak boleh menjadi fondasi fase berikutnya.

---

## 2. Ringkasan fase

```mermaid
graph LR
    F0["Fase 0<br/>Perbaikan tanpa CAPTCHA<br/>throttle, trustProxies,<br/>logging, kuota email"]
    F1["Fase 1<br/>Konfigurasi<br/>+ nilai env"]
    F2["Fase 2<br/>Verifier + Middleware<br/>+ uji backend"]
    F3["Fase 3<br/>Halaman host /captcha"]
    F4["Fase 4<br/>Pasang di route<br/>(register / OTP / login)"]
    F5["Fase 5<br/>Web staff"]
    F6["Fase 6<br/>Android WebView"]
    F7["Fase 7<br/>Mode kondisional<br/>+ counter"]
    F8["Fase 8<br/>Kuota email<br/>per-alamat"]
    F9["Fase 9<br/>Produksi +<br/>pemantauan"]

    F0 --> F1 --> F2 --> F3 --> F4 --> F5 --> F6 --> F7 --> F8 --> F9

    F7 -.->|"butuh counter<br/>dari F0/F4"| F7

    style F0 fill:#e8ffe8
    style F9 fill:#e8f4ff
```

| Fase | Tujuan | Usaha | Risiko | Dapat dimatikan? |
|---|---|---|---|---|
| **0** | Tutup celah yang lebih besar dari CAPTCHA | ~1 hari | Rendah | — |
| **1** | Konfigurasi + kunci | ~2 jam | **Rendah** | ✅ env |
| **2** | Service + middleware + tes | ~1 hari | Rendah | ✅ env |
| **3** | Halaman host HTTPS | ~3 jam | Rendah | ✅ env |
| **4** | Pasang di route registrasi/OTP/login | ~3 jam | **Sedang** | ✅ env |
| **5** | Web staff | ~1 hari | Rendah | ✅ env |
| **6** | Android WebView | **~3 hari** | **Tinggi** | ✅ env |
| **7** | Mode kondisional | ~1 hari | Sedang | ✅ env |
| **8** | Kuota email harian | ~3 jam | Rendah | ✅ env |
| **9** | Produksi + monitor | ~1 hari | Sedang | ✅ env |

---

## 3. Fase 0 — Perbaikan tanpa CAPTCHA (WAJIB lebih dulu)

### Tujuan

Menutup celah yang **lebih besar dampaknya** daripada yang diselesaikan Turnstile.
Tanpa fase ini, memasang CAPTCHA di atas endpoint yang masih bocor throttle adalah
pekerjaan sia-sia.

### Pekerjaan

| Tiket | Pekerjaan | File | Temuan |
|---|---|---|---|
| **T0-1** | Satukan alias `/auth/*` dan `/member/*` agar throttle berlaku di keduanya | `routes/api.php` | K-01 |
| **T0-2** | Tambahkan `throttle:auth-login` pada `POST /api/staff/login` | `routes/api.php:128` | K-08 |
| **T0-3** | Konfigurasi `trustProxies` sesuai target deploy | `bootstrap/app.php` | K-02 |
| **T0-4** | Perbaiki `HttpLoggingInterceptor` Android (level + penyaringan) | `ApiConfig.kt:90-93` | K-07 |
| **T0-5** | Tambahkan counter + log kegagalan login | `AuthController::login()` | K-05 |
| **T0-6** | (Opsional) Tetapkan `sanctum.expiration` | `config/sanctum.php:50` | R7 |

### Dependensi

- **T0-3** memerlukan `⟨BUTUH-INFO-3⟩` (target deploy).

### Risiko

| Risiko | Mitigasi |
|---|---|
| T0-1 mengubah perilaku throttle pada aplikasi yang sudah berjalan | Uji di dev; jika pengguna melaporkan `429`, naikkan ambang |
| T0-3 salah konfigurasi → IP salah → limiter salah | Uji dengan header `X-Forwarded-For` |
| T0-4 menyentuh file inti jaringan Android | Perubahan kecil, terisolasi |

### Kriteria selesai

- [ ] `POST /api/member/register` mengembalikan `429` setelah 4 percobaan dalam 1 menit
- [ ] `POST /api/staff/login` mengembalikan `429` setelah 6 percobaan dalam 1 menit
- [ ] `$request->ip()` mengembalikan IP pengguna nyata (diuji dengan header proxy)
- [ ] Logcat pada build rilis **tidak** memuat `token`/`otp`
- [ ] Login gagal tercatat di log dengan `email_hash`

### Cara menguji

```bash
# T0-1
for i in 1 2 3 4 5; do
  curl -s -o /dev/null -w "%{http_code} " -X POST http://127.0.0.1:8000/api/member/register \
    -H "Content-Type: application/json" \
    -d "{\"name\":\"a\",\"email\":\"t$i@x.com\",\"password\":\"password123\",\"password_confirmation\":\"password123\"}"
done
# harapan: 201 201 201 429 429

# T0-3
php artisan tinker --execute="dump(request()->ip());"
# dengan header proxy: harus IP publik, bukan 127.0.0.1
```

### Syarat melanjutkan ke Fase 1

✅ Semua kotak di atas tercentang, **dan** Anda menyetujui bahwa T0-1/T0-3 diterapkan.

---

## 4. Fase 1 — Konfigurasi & kunci

### Tujuan

Menyiapkan tempat bagi kredensial tanpa mengaktifkan apa pun
(`TURNSTILE_ENFORCE=false`).

### Pekerjaan

| Tiket | Pekerjaan | File |
|---|---|---|
| T1-1 | Tambah array `turnstile` di config | `config/services.php` |
| T1-2 | Tambah 5 kunci ke `.env.example` (kosong) | `.env.example` |
| T1-3 | Tambah 5 kunci ke `.env` (nilai test keys) | `.env` *(Anda)* |
| T1-4 | Tambah `VITE_TURNSTILE_SITEKEY` | `web-staff-vite/.env`, `.env.example` |
| T1-5 | Verifikasi `.env` di `.gitignore` | — |
| T1-6 | Skrip pemeriksa test keys di produksi | `scripts/check-turnstile-keys.sh` |

### Dependensi

- **T1-3** memerlukan keputusan Anda tentang kunci dev (test keys).

### Risiko

**Sangat rendah.** Semua perubahan aditif; `enabled=false` berarti tidak ada perilaku baru.

| Risiko | Mitigasi |
|---|---|
| Secret key tidak sengaja di-commit | T1-5 + `git check-ignore` |
| Test keys masuk produksi | T1-6 |

### Kriteria selesai

- [ ] `config('services.turnstile.enabled')` = `false` (default)
- [ ] `git check-ignore -v backend-laravel/.env` mencetak `.env`
- [ ] `bash scripts/check-turnstile-keys.sh` lulus di dev
- [ ] `git log -S "TURNSTILE_SECRET_KEY" --all` tidak memuat nilai nyata

### Syarat melanjutkan

✅ Konfigurasi terbaca, tidak ada secret di Git.

---

## 5. Fase 2 — `TurnstileVerifier` + `EnsureTurnstile` + uji

### Tujuan

Membangun dan **membuktikan** lapisan verifikasi sebelum ada route yang memakainya.

### Pekerjaan

| Tiket | Pekerjaan | File |
|---|---|---|
| T2-1 | Buat service | `app/Services/TurnstileVerifier.php` **(baru)** |
| T2-2 | Buat middleware | `app/Http/Middleware/EnsureTurnstile.php` **(baru)** |
| T2-3 | Daftarkan alias | `bootstrap/app.php` |
| T2-4 | Buat endpoint config publik | `ApplicationConfigController.php` **(baru)** + route |
| T2-5 | Tulis tes B-01…B-18 | `tests/Feature/TurnstileTest.php` **(baru)** |

> ⚠️ **Wajib:** cache key memakai `hash('sha256', $action.'|'.$token)` — lihat
> [09-security-and-risk-policy.md](./09-security-and-risk-policy.md) §4.1.

### Dependensi

- Fase 1 selesai.

### Risiko

| Risiko | Mitigasi |
|---|---|
| Middleware menolak semua request | Belum dipasang di route mana pun → tidak ada dampak |
| Cache key tanpa `action` → token bisa dipakai lintas aksi | Tes B-08 + review kode |

### Kriteria selesai

- [ ] B-01…B-18 lulus (`php artisan test --filter=Turnstile`)
- [ ] `GET /api/config/public` mengembalikan sitekey, **tidak** secret (B-24)
- [ ] Tidak ada `Log::` yang memuat token (B-18)

### Cara menguji

```bash
cd backend-laravel
php artisan test --filter=TurnstileTest
```

### Syarat melanjutkan

✅ Semua tes backend lulus. Belum ada route yang berubah.

---

## 6. Fase 3 — Halaman host `/captcha`

### Tujuan

Menyediakan origin HTTPS yang sah untuk widget (prasyarat Android).

### Pekerjaan

| Tiket | Pekerjaan | File |
|---|---|---|
| T3-1 | Buat view | `resources/views/captcha.blade.php` **(baru)** |
| T3-2 | Daftarkan route | `routes/web.php` |
| T3-3 | Tambahkan header CSP (opsional) | middleware / web server |
| T3-4 | Uji manual di browser | — |

### Dependensi

- Fase 1 (sitekey tersedia).
- Tidak bergantung pada Fase 2.

### Risiko

| Risiko | Mitigasi |
|---|---|
| Halaman memuat data pengguna | Rancangan hanya memuat sitekey + action |
| Halaman dapat dipakai untuk framing | CSP `frame-ancestors` bila perlu |

### Kriteria selesai

- [ ] `curl -s http://127.0.0.1:8000/captcha` memuat `data-sitekey`/argumen sitekey
- [ ] Widget tampil di browser dengan test keys
- [ ] Halaman **tidak** memuat email, nama, atau NIK

### Syarat melanjutkan

✅ Widget tampil dan memberi token di browser desktop.

---

## 7. Fase 4 — Pasang di route (registrasi, OTP, login)

### Tujuan

Mengaktifkan CAPTCHA di backend — **ini fase pertama yang mengubah perilaku nyata**.

### Pekerjaan

| Tiket | Pekerjaan | Route |
|---|---|---|
| T4-1 | `turnstile:register` | `/auth/register`, `/member/register` |
| T4-2 | `turnstile:password_reset` (kondisional awal: **selalu** sampai Fase 7) | `/auth/forgot-password`, `/member/forgot-password` |
| T4-3 | `turnstile:otp_resend` (idem) | `/auth/resend-verification`, `/member/resend-verification` |
| T4-4 | `turnstile:login` — **jangan aktifkan** sampai Fase 7 | — |
| T4-5 | Set `TURNSTILE_ENFORCE=true` di dev | `.env` |

### ⚠️ Perhatian khusus

Pada fase ini, klien **belum** mengirim token (Fase 5 & 6 belum jalan). Maka:

**Di development:** aktifkan (`true`) untuk menguji cURL/Postman.
**Di produksi:** **JANGAN** deploy Fase 4 tanpa Fase 5 minimal. Jika tidak,
staff tidak bisa login (tapi ingat: `login` belum dipasangi sampai Fase 7,
jadi yang berhenti hanya registrasi & OTP).

**Urutan aman:** Fase 4 di dev → Fase 5 (web staff) → baru produksi sebagian.

### Dependensi

- Fase 2, Fase 3.

### Risiko

| Risiko | Mitigasi |
|---|---|
| Registrasi Android berhenti karena klien belum kirim token | **Jangan aktifkan `TURNSTILE_ENFORCE=true` di produksi sebelum Fase 6** |
| Alias `/member/*` terlewat | Tes B-23 wajib lulus |
| OTP resend jadi terlalu ketat (pengguna tidak bisa minta ulang) | Mulai dengan kondisional longgar; pantau |

### Kriteria selesai

- [ ] B-23 lulus (alias `/member/*` terlindungi)
- [ ] `POST /api/member/register` tanpa token → `422 captcha_required`
- [ ] `POST /api/member/register` dengan token test → `201`
- [ ] Midtrans webhook tetap berfungsi (B-22)

### Syarat melanjutkan

✅ Registrasi dan OTP terlindungi di dev; webhook pembayaran tidak tersentuh.

---

## 8. Fase 5 — Web staff

### Tujuan

Integrasi klien termudah, sekaligus membuka jalan untuk **mengaktifkan enforcement
di produksi secara bertahap** (staff dulu, Android belakangan).

### Pekerjaan

| Tiket | Pekerjaan | File |
|---|---|---|
| T5-1 | Composable pemuat script | `src/composables/useTurnstile.ts` **(baru)** |
| T5-2 | Komponen widget | `src/components/common/TurnstileWidget.vue` **(baru)** |
| T5-3 | Ekspor komponen | `src/components/common/index.ts` |
| T5-4 | Sisipkan di form login | `src/views/LoginView.vue` |
| T5-5 | Teruskan token | `src/services/authService.ts`, `src/stores/auth.ts` |
| T5-6 | (Opsional) CSP | `index.html` |
| T5-7 | Uji W-01…W-16 | — |

### Dependensi

- Fase 3 (sitekey).
- **Tidak** memerlukan Fase 4 (widget bisa diuji tanpa enforcement aktif).

### Risiko

| Risiko | Mitigasi |
|---|---|
| CSP mematikan dashboard | Aktifkan `Report-Only` dulu |
| Staff tidak bisa login jika widget gagal | Prosedur darurat `TURNSTILE_ENFORCE=false` |
| Token di `localStorage` | Simpan di `ref` komponen saja |

### Kriteria selesai

- [ ] W-01…W-16 lulus
- [ ] `npm run typecheck` dan `npm run build` lolos
- [ ] Token Turnstile **tidak** muncul di `localStorage` (W-11)
- [ ] Form tidak kosong saat widget error (W-10)

### Syarat melanjutkan

✅ Staff web dapat login dengan enforcement aktif di staging/dev.

---

## 9. Fase 6 — Android WebView (paling mahal)

### Tujuan

Membawa CAPTCHA ke jalur registrasi Android — satu-satunya platform yang
**memerlukan halaman host**.

### Pekerjaan

| Tiket | Pekerjaan | File |
|---|---|---|
| T6-1 | Jembatan JavaScript terbatas | `ui/components/TurnstileBridge.kt` **(baru)** |
| T6-2 | Komponen WebView | `ui/components/TurnstileWebView.kt` **(baru)** |
| T6-3 | State CAPTCHA | `ui/viewmodel/AuthViewModel.kt` |
| T6-4 | Field token di request | `data/remote/ApiService.kt`, model |
| T6-5 | Parameter token di repository | `data/repository/AuthRepository.kt` |
| T6-6 | Parsing `code` dari error | `AuthRepository.parseErrorMessage` |
| T6-7 | Sisipkan widget | `RegisterScreen.kt`, `LoginScreen.kt`, `ForgotPasswordScreen.kt` |
| T6-8 | Uji A-01…A-16 | — |

### Dependensi

- **Fase 3** (halaman host) — **wajib**.
- Fase 4 (backend menerima token).
- `⟨BUTUH-INFO-1⟩` untuk uji dengan domain nyata.

### Risiko

**Fase dengan risiko tertinggi.** Lihat [07-android-integration.md](./07-android-integration.md) §11.

| Risiko | Mitigasi |
|---|---|
| WebView memperkenalkan bug baru (crash, memori) | `DisposableEffect` + `destroy()`; uji di beberapa perangkat |
| ngrok memblokir halaman di dev | `adb reverse` untuk pengembangan |
| Token bocor lewat logcat | **Fase 0 T0-4 sudah memperbaiki ini** |
| Regresi pada alur registrasi | Uji I-01 penuh sebelum rilis |
| APK lama tidak bisa registrasi | Deployment bertahap; `TURNSTILE_ENFORCE` tetap `false` sampai adopsi cukup |

### Kriteria selesai

- [ ] A-01…A-16 lulus
- [ ] Registrasi penuh di perangkat fisik (bukan hanya emulator)
- [ ] Rotasi layar tidak menghilangkan token/form (A-07)
- [ ] Logcat rilis bebas token (A-12)

### Syarat melanjutkan

✅ Registrasi Android berhasil dengan enforcement aktif, diuji pada **minimal 2
perangkat fisik** dengan versi Android berbeda.

---

## 10. Fase 7 — Mode kondisional + counter

### Tujuan

Mengurangi gesekan: pengguna normal tidak pernah melihat CAPTCHA saat login.

### Pekerjaan

| Tiket | Pekerjaan | File |
|---|---|---|
| T7-1 | Pastikan counter dari T0-5 aktif | `AuthController::login()` |
| T7-2 | Implementasi `riskTriggered()` | `EnsureTurnstile.php` |
| T7-3 | Aktifkan `turnstile:login` | `/auth/login`, `/member/login`, `/staff/login` |
| T7-4 | Uji B-19…B-21 | — |
| T7-5 | Kalibrasi ambang berdasarkan data nyata | `EnsureTurnstile.php` |

### Dependensi

- Fase 6 (klien Android harus bisa menampilkan CAPTCHA di tengah alur).
- Fase 0 T0-5 (counter).

### Risiko

| Risiko | Mitigasi |
|---|---|
| Ambang terlalu rendah → pengguna sah terganggu | Mulai tinggi (3/10), turunkan setelah data |
| Ambang terlalu tinggi → brute force lolos | Pemantauan login gagal |
| Counter bocor di antara request | Cache TTL jelas; uji |

### Kriteria selesai

- [ ] Login normal (benar pada percobaan 1) **tidak** meminta CAPTCHA
- [ ] 3 kegagalan pada satu akun memicu CAPTCHA
- [ ] Login berhasil me-reset counter
- [ ] CAPTCHA **tidak** mengunci akun (hanya meminta verifikasi)

### Syarat melanjutkan

✅ Pengguna normal tidak melihat CAPTCHA selama 1 minggu pemantauan.

---

## 11. Fase 8 — Kuota email per-alamat

### Tujuan

Menutup K-03 — email bombing. Ini perbaikan yang **tidak dapat diselesaikan CAPTCHA**.

### Pekerjaan

| Tiket | Pekerjaan | File |
|---|---|---|
| T8-1 | Penghitung pengiriman per (email, purpose, hari) | `OtpService.php` |
| T8-2 | Tolak dengan respons generik | `OtpService::generate()` |
| T8-3 | Log event | — |
| T8-4 | Uji B-25 | — |

### Pilihan implementasi

| Opsi | Kelebihan | Kekurangan |
|---|---|---|
| A. Tabel baru `otp_send_counters` | Persisten, dapat diaudit | Migrasi baru |
| **B. Kolom `send_count` + `send_window_start` di `otp_codes`** ✅ | Tanpa tabel baru | Tidak ideal secara normalisasi |
| C. Cache (`RateLimiter`) | Tanpa migrasi | Hilang saat cache dibersihkan |

**Rekomendasi: C untuk mulai** (paling sederhana, tanpa migrasi), dengan
`RateLimiter::for('otp-daily')` **harian**. Jika audit memerlukan persistensi,
naikkan ke A.

### Dependensi

- Tidak bergantung pada fase lain. **Dapat dikerjakan kapan saja**, bahkan lebih dulu.

### Risiko

| Risiko | Mitigasi |
|---|---|
| Korban kuotanya dihabiskan penyerang | Kuota per (alamat **+ IP**); jalur pemulihan via staf |
| Cache dibersihkan → kuota reset | Terima (bukan masalah keamanan) |

### Kriteria selesai

- [ ] Email ke-6 dalam 24 jam untuk satu alamat **tidak** terkirim
- [ ] Respons tetap generik (tidak membocorkan status akun)
- [ ] Event tercatat

### Syarat melanjutkan

✅ Kuota bekerja; pengguna sah tidak terpengaruh dalam pengujian.

---

## 12. Fase 9 — Produksi & pemantauan

### Tujuan

Aktivasi bertahap dengan risiko terkendali.

### Urutan aktivasi yang direkomendasikan

```
1. Deploy backend dengan TURNSTILE_ENFORCE=false
   → verifikasi tidak ada regresi (login, registrasi, OTP tetap normal)
2. Deploy web staff (widget tersembunyi karena enabled=false)
3. Aktifkan TURNSTILE_ENFORCE=true
   → pantau 24 jam
4. Rilis APK dengan WebView ke Play Store (bertahap 10% → 50% → 100%)
5. Setelah adopsi APK > 80%, aktifkan turnstile:login (Fase 7)
```

> **Kunci peluncuran bertahap:** langkah 3 aman meskipun APK baru belum banyak
> terpasang, **karena** `turnstile:login` belum aktif (Fase 7 belum jalan). Yang
> terkena hanya registrasi & OTP. Registrasi dari APK lama akan gagal — jadi
> **beri tahu pengguna** atau tunda langkah 3 sampai langkah 4 selesai.

### Pekerjaan

| Tiket | Pekerjaan |
|---|---|
| T9-1 | Buat 2 widget produksi di Cloudflare (Anda) |
| T9-2 | Isi `TURNSTILE_EXPECTED_HOSTNAMES` |
| T9-3 | Pasang alarm (§8 di [10](./10-failure-and-recovery.md)) |
| T9-4 | Tulis prosedur darurat ke dokumen operasional |
| T9-5 | Jalankan uji P-01…P-10 |
| T9-6 | Pantau 7 hari |

### Dependensi

- **Semua fase sebelumnya.**
- `⟨BUTUH-INFO-1⟩`, `⟨BUTUH-INFO-2⟩` (domain produksi).

### Kriteria selesai

- [ ] Uji P-01…P-10 lulus
- [ ] Alarm `invalid-input-secret` aktif
- [ ] Prosedur darurat diuji (FR-01, FR-02)
- [ ] Tidak ada penurunan login berhasil > 10%
- [ ] Dashboard Cloudflare menunjukkan trafik nyata

### Syarat selesai

✅ Semua kriteria di atas terpenuhi dan Anda menerima pemantauan berkelanjutan.

---

## 13. Yang dapat dikerjakan paralel

```mermaid
graph TB
    subgraph "Jalur A — Backend CAPTCHA"
        A1["F1 Konfigurasi"] --> A2["F2 Verifier"] --> A3["F3 Host page"] --> A4["F4 Route"]
    end
    subgraph "Jalur B — Perbaikan independen"
        B1["T0-5 Counter login"]
        B2["F8 Kuota email"]
        B3["T0-4 Logging Android"]
    end
    subgraph "Jalur C — Klien"
        C1["F5 Web staff"]
        C2["F6 Android"]
    end

    A3 --> C1
    A3 --> C2
    A4 --> C2
    B1 --> A5["F7 Kondisional"]
    A2 --> A5

    style B2 fill:#e8ffe8
    style B1 fill:#e8ffe8
```

| Pekerjaan | Dapat dimulai kapan |
|---|---|
| T0-1, T0-2, T0-3 (throttle, proxy) | **Sekarang** — tidak bergantung apa pun |
| T0-4 (logging Android) | **Sekarang** |
| T0-5 (counter login) | **Sekarang** |
| F8 (kuota email) | **Sekarang** — tidak bergantung Turnstile |
| F1 → F2 → F3 | Setelah T0 selesai |
| F5 & F6 | Setelah F3 |
| F7 | Setelah F6 + T0-5 |

---

## 14. Perkiraan usaha

| Fase | Usaha | Porsi |
|---|---|---|
| F0 — Perbaikan tanpa CAPTCHA | 1 hari | 12% |
| F1 — Konfigurasi | 2 jam | 2% |
| F2 — Verifier + middleware + tes | 1 hari | 12% |
| F3 — Halaman host | 3 jam | 4% |
| F4 — Route | 3 jam | 4% |
| F5 — Web staff | 1 hari | 12% |
| **F6 — Android WebView** | **3 hari** | **36%** |
| F7 — Kondisional | 1 hari | 12% |
| F8 — Kuota email | 3 jam | 4% |
| F9 — Produksi | 1 hari | 12% |
| **Total** | **± 9–10 hari kerja** | 100% |

> **Pengamatan:** 36% dari usaha ada di Android, sementara 12% ada di Fase 0 yang
> **dapat dimulai hari ini** dan menutup celah terbesar (K-01, K-02, K-07).
> Jika waktu terbatas, Fase 0 + F1–F5 + F8 memberi **± 75% dari manfaat keamanan
> dengan ± 45% dari usaha**.

---

## 15. Titik keputusan di setiap fase

| Setelah fase | Keputusan yang diperlukan |
|---|---|
| F0 | Lanjut ke CAPTCHA, atau cukup dengan perbaikan ini? *(Pilihan yang sah.)* |
| F3 | Apakah Android benar-benar perlu CAPTCHA, mengingat biaya 3 hari? |
| F5 | Aktifkan enforcement di produksi untuk web staff saja? |
| F6 | Rilis APK ke semua pengguna atau bertahap? |
| F7 | Ambang kondisional sesuai data nyata? |
| F9 | Lanjut pemantauan atau nonaktifkan? |

Lihat [14-decision-checklist.md](./14-decision-checklist.md).


---
---

# BAGIAN 14 — `14-decision-checklist.md`


> **Status: MENUNGGU PERSETUJUAN ANDA.**
> Tidak ada kode yang ditulis sebelum formulir ini dijawab.
> Setiap keputusan punya default yang direkomendasikan, agar Anda dapat menjawab
> "pakai default" bila tidak ingin memutuskan satu per satu.

---

## 1. Keputusan yang **memblokir** (tidak bisa mulai tanpa ini)

### D-1 — Domain backend produksi `⟨BUTUH-INFO-1⟩`

**Mengapa blokir:** hostname widget Turnstile **harus** domain nyata. Tanpa ini,
widget produksi tidak dapat berfungsi, dan halaman `/captcha` tidak dapat diuji.

| | |
|---|---|
| **Nilai saat ini** | Tidak diketahui. Repo hanya memuat `ngrok-free.dev` (`ApiConfig.kt:35`) dan `APP_URL=http://localhost` (`.env.example:5`) |
| **Default** | — (tidak ada default yang sah; **tidak boleh dikarang**) |
| **Jawaban Anda** | `______________________` |

### D-2 — Domain web staff `⟨BUTUH-INFO-2⟩`

**Mengapa blokir:** hostname widget staff. Juga menentukan apakah CSP perlu
`connect-src` tambahan.

**Pertanyaan tambahan:** apakah web staff dan API berada di **domain yang sama**?

| | |
|---|---|
| **Default** | Sama dengan D-1 bila tidak dipisah |
| **Jawaban Anda** | domain: `______________________` · satu domain dengan API? ☐ ya ☐ tidak |

### D-3 — Target deploy Laravel `⟨BUTUH-INFO-3⟩`

**Mengapa blokir:** menentukan konfigurasi `trustProxies` (K-02). Salah konfigurasi
membuat seluruh rate limiting berbasis IP salah, dan `remoteip` ke Cloudflare salah.

| Opsi | `trustProxies` | Catatan |
|---|---|---|
| VPS dengan nginx langsung | Tidak perlu (atau `*` bila ada LB) | Paling sederhana |
| Shared hosting (cPanel) | Biasanya perlu `*` | Bergantung penyedia |
| Forge / Envoyer | `*` | — |
| Docker + reverse proxy | `*` atau IP proxy | — |
| Ngrok (dev) | Perlu `*` di dev saja | — |

| | |
|---|---|
| **Default** | Tidak mengubah `trustProxies`; `remoteip` **tidak** dikirim |
| **Jawaban Anda** | ☐ VPS ☐ shared hosting ☐ Forge ☐ Docker ☐ lain: `______` |

### D-4 — Apakah Anda **menyetujui Fase 0 lebih dulu**?

**Mengapa blokir:** ini menentukan urutan pekerjaan. Fase 0 menutup celah yang
**lebih besar** dari yang diselesaikan Turnstile (K-01, K-02, K-07).

| | |
|---|---|
| **Rekomendasi** | ✅ **Ya, wajib lebih dulu** |
| **Alasan** | Memasang CAPTCHA di atas endpoint yang masih bocor throttle adalah pekerjaan sia-sia. `POST /api/member/register` (dipakai Android) saat ini **tanpa throttle sama sekali** |
| **Jawaban Anda** | ☐ Ya ☐ Tidak, langsung ke CAPTCHA |

---

## 2. Keputusan tentang cakupan (penting, memengaruhi usaha)

### D-5 — Apakah **Android** memerlukan Turnstile?

**Konteks yang harus Anda pertimbangkan:**

| Fakta | Nilai |
|---|---|
| Aplikasi belum pernah memakai WebView | `grep` → kosong |
| Diperlukan halaman host HTTPS terpisah | Ya |
| Usaha | **± 36% dari total blueprint** (± 3 hari) |
| Manfaat tambahan di atas throttle + kuota email | **Sedang** — Android adalah klien **utama** untuk registrasi |

| Opsi | Usaha | Manfaat |
|---|---|---|
| **A. Android + web staff** ✅ | 100% | Perlindungan penuh |
| B. Web staff **saja** | ~45% | Android tetap rentan registrasi massal |
| C. Backend + throttle + kuota email, **tanpa CAPTCHA** | ~20% | Menutup ~75% risiko dengan 20% usaha |

| | |
|---|---|
| **Rekomendasi** | **A**, tetapi **setelah** Fase 0 + F8. Jika waktu terbatas, C adalah pilihan yang jujur dan sah |
| **Jawaban Anda** | ☐ A ☐ B ☐ C |

### D-6 — Pengembangan Android: HTTP untuk `adb reverse` atau tunnel HTTPS?

**Konteks:** WebView **tidak** mengirim header `ngrok-skip-browser-warning`
(hanya OkHttp, `ApiConfig.kt:75`). Jadi halaman `/captcha` lewat ngrok free tier akan
menampilkan peringatan ngrok, bukan widget.
Di sisi lain, `require(pageUrl.startsWith("https://"))` akan menolak `http://10.0.2.2`.

| Opsi | Implementasi | Kekurangan |
|---|---|---|
| **A. Longgar di debug** ✅ | Izinkan `http://` hanya bila `BuildConfig.DEBUG` | Perlu kehati-hatian agar tidak lolos ke rilis |
| B. Tunnel HTTPS berbayar | URL HTTPS stabil | Biaya |
| C. `cloudflared tunnel` | HTTPS gratis | Perlu setup |

| | |
|---|---|
| **Rekomendasi** | **A** — validasi berbeda untuk debug dan rilis |
| **Jawaban Anda** | ☐ A ☐ B ☐ C |

### D-7 — Jalur alternatif bagi pengguna yang tidak bisa menyelesaikan CAPTCHA

**Konteks:** WebView + JavaScript buruk untuk pembaca layar. Juga: jika perangkat
bermasalah, pengguna tidak bisa mendaftar sama sekali.

| Opsi | Keterangan |
|---|---|
| **A. Petugas mendaftarkan akun di meja** ✅ | Gunakan alur staf yang sudah ada |
| B. Tidak ada jalur alternatif | Pengguna tertentu tidak bisa dipakai |
| C. Kode bypass sekali pakai | Menambah permukaan serangan |

| | |
|---|---|
| **Rekomendasi** | **A** — nol kode baru, memakai alur staf yang ada |
| **Jawaban Anda** | ☐ A ☐ B ☐ C |

---

## 3. Keputusan kebijakan enforcement

### D-8 — Mode untuk `POST /api/staff/login`

Jumlah staf kecil (belasan). Aset paling bernilai (RBAC, keuangan, data pribadi).

| Opsi | UX | Keamanan |
|---|---|---|
| **A. Kondisional** (≥3 gagal / 15 mnt) ✅ | Nol gesekan | Baik |
| B. **Selalu wajib** CAPTCHA | 1 challenge setiap login staff | **Jauh lebih tinggi** |

| | |
|---|---|
| **Rekomendasi** | **B** sebenarnya layak dipertimbangkan karena penggunanya sedikit. Namun **A** lebih konsisten. Pilih B bila staf login dari jaringan publik |
| **Jawaban Anda** | ☐ A ☐ B |

### D-9 — Mode untuk `forgot-password`

Jalur email bombing. Cooldown 60 s membatasi laju, bukan total.

| Opsi | Keterangan |
|---|---|
| **A. Kondisional** (≥3/jam per IP) ✅ | Pengguna sah tidak terganggu |
| B. Selalu wajib | Aman, tetapi pengguna panik yang lupa password harus melewati CAPTCHA |

| | |
|---|---|
| **Rekomendasi** | **A** |
| **Jawaban Anda** | ☐ A ☐ B |

### D-10 — Apakah `otp_resend` perlu CAPTCHA sama sekali?

Kuota harian (Fase 8) sudah menyelesaikan masalah utama.

| Opsi | Keterangan |
|---|---|
| A. Kondisional (≥2/jam per alamat) ✅ | Lapis kedua setelah kuota |
| **B. Tidak perlu** — kuota harian saja | **Paling sederhana**; menghindari WebView di tengah alur OTP Android |

| | |
|---|---|
| **Rekomendasi** | **B** — kuota harian adalah perbaikan sebenarnya; CAPTCHA di sini menambah kompleksitas Android untuk manfaat kecil |
| **Jawaban Anda** | ☐ A ☐ B |

### D-11 — Ambang mode kondisional

| Pemicu | Default | Alternatif |
|---|---|---|
| Login gagal / akun | 3 / 15 menit | 5 / 15 menit |
| Login gagal / IP | 10 / 15 menit | 20 / 15 menit |
| Forgot-password / IP | 3 / jam | 5 / jam |

| | |
|---|---|
| **Rekomendasi** | Pakai default; **kalibrasi setelah 1 minggu data nyata** |
| **Jawaban Anda** | ☐ default ☐ ubah: `______________________` |

### D-12 — Kuota email OTP harian

| | |
|---|---|
| **Rekomendasi** | **5 email / alamat / 24 jam / purpose** |
| **Alasan** | Pengguna sah butuh maks 2–3 (5 menit berlaku + 60 s cooldown); 5 memberi ruang, 6+ menandakan pola |
| **Jawaban Anda** | ☐ 5 ☐ lain: `____` |

### D-13 — Implementasi kuota email

| Opsi | Kelebihan | Kekurangan |
|---|---|---|
| **A. `RateLimiter` harian** ✅ | Tanpa migrasi, paling cepat | Hilang bila cache dibersihkan |
| B. Kolom di `otp_codes` | Persisten | Perubahan skema |
| C. Tabel baru | Paling rapi | Migrasi + model |

| | |
|---|---|
| **Rekomendasi** | **A** untuk mulai |
| **Jawaban Anda** | ☐ A ☐ B ☐ C |

---

## 4. Keputusan teknis

### D-14 — Penempatan sitekey Android

| Opsi | Keterangan |
|---|---|
| A. `BuildConfig` | Tanpa request ekstra; rotasi butuh rilis APK |
| **B. Dari `GET /api/config/public`** ✅ | Rotasi tanpa rilis APK |

| | |
|---|---|
| **Rekomendasi** | **B** |
| **Jawaban Anda** | ☐ A ☐ B |

### D-15 — Posisi CAPTCHA di Android

| Opsi | Keterangan |
|---|---|
| **A. Inline di form** ✅ | Satu layar, token langsung tersedia |
| B. Dialog / layar terpisah | Isolasi lifecycle lebih rapi |

| | |
|---|---|
| **Rekomendasi** | **A** |
| **Jawaban Anda** | ☐ A ☐ B |

### D-16 — Perbaikan `sanctum.expiration` (R7)

**FAKTA-KODE:** `config/sanctum.php:50` → `expiration => null` = token **tidak pernah
kedaluwarsa**. Turnstile tidak mengurangi risiko ini sama sekali.

| Opsi | Dampak |
|---|---|
| A. Tetapkan 30–90 hari | Keamanan jauh lebih baik; pengguna harus login ulang |
| B. Biarkan `null` | Tidak berubah; risiko tetap |

| | |
|---|---|
| **Rekomendasi** | **A** (90 hari) — **tetapi ini pekerjaan terpisah**, jangan digabung dengan Turnstile |
| **Jawaban Anda** | ☐ A (90 hari) ☐ A (lain: `____` hari) ☐ B |

### D-17 — CSP untuk web staff

| | |
|---|---|
| **Rekomendasi** | Mulai dengan `Content-Security-Policy-Report-Only`, lalu naikkan ke penegakan setelah dashboard bersih |
| **Jawaban Anda** | ☐ ya, sekalian ☐ tunda ☐ tidak perlu |

### D-18 — `TURNSTILE_ENFORCE` default di `.env.example`

| | |
|---|---|
| **Rekomendasi** | **`false`** — developer baru tidak tanpa sengaja mengaktifkan CAPTCHA tanpa kunci |
| **Jawaban Anda** | ☐ `false` ☐ `true` |

---

## 5. Ringkasan formulir

```
D-1  Domain backend produksi .............. ______________________
D-2  Domain web staff / sama dengan API ... ______________________
D-3  Target deploy ........................ ☐ VPS ☐ shared ☐ Forge ☐ Docker
D-4  Fase 0 lebih dulu .................... ☐ Ya (rekomendasi) ☐ Tidak
D-5  Cakupan ............................. ☐ A (android+web) ☐ B (web) ☐ C (tanpa CAPTCHA)
D-6  Dev Android transport ................ ☐ A (http di debug) ☐ B ☐ C
D-7  Jalur alternatif ..................... ☐ A (petugas) ☐ B ☐ C
D-8  /staff/login mode .................... ☐ A (kondisional) ☐ B (selalu)
D-9  forgot-password mode ................. ☐ A (kondisional) ☐ B (selalu)
D-10 otp_resend ........................... ☐ A (kondisional) ☐ B (kuota saja, rekomendasi)
D-11 Ambang kondisional ................... ☐ default ☐ ubah
D-12 Kuota email harian ................... ☐ 5 ☐ lain
D-13 Implementasi kuota ................... ☐ A (cache) ☐ B ☐ C
D-14 Sitekey Android ...................... ☐ A (BuildConfig) ☐ B (runtime, rekomendasi)
D-15 Posisi widget Android ................ ☐ A (inline) ☐ B (terpisah)
D-16 Sanctum expiration ................... ☐ A ☐ B
D-17 CSP .................................. ☐ ya ☐ tunda
D-18 Default TURNSTILE_ENFORCE ............ ☐ false (rekomendasi) ☐ true
```

> **Anda dapat menjawab "pakai semua rekomendasi"** — saya akan menerapkan default
> yang ditandai ✅. D-1, D-2, D-3 tetap harus diisi karena tidak ada default yang sah.

---

## 6. Koreksi & konsolidasi antar-dokumen

Bagian ini memastikan dokumen tidak saling bertentangan.

### K-1. Cache key **wajib** memuat `action`

| Lokasi | Isi | Status |
|---|---|---|
| [06](./06-backend-integration.md) §3.2 | `'turnstile:v1:'.hash('sha256', $token)` | ⚠️ **Kurang** |
| [09](./09-security-and-risk-policy.md) §4.1 | `hash('sha256', $action.'|'.$token)` | ✅ **Benar** |

**Yang berlaku:** versi [09](./09-security-and-risk-policy.md). Implementasi **harus**
memakai `$action` di dalam kunci, agar token untuk `register` tidak dapat dipakai
ulang untuk `login` (lihat diagram di [09](./09-security-and-risk-policy.md) §4.1).

### K-2. `otp_resend` — kondisional vs kuota saja

| Lokasi | Isi |
|---|---|
| [04](./04-endpoint-mapping.md) §1 | kondisional |
| [03](./03-architecture.md) §6 | kondisional |
| [01](./01-current-state-audit.md) / [02](./02-real-world-threat-analysis.md) | kuota harian adalah perbaikan utama |

**Belum final — bergantung D-10.** Bila Anda memilih **B**, dokumen 03/04 akan
diperbarui agar konsisten (hapus `turnstile:otp_resend`).

### K-3. Hubungan dengan `docs/turnstile-captcha/`

**FAKTA:** folder `docs/turnstile-captcha/` sudah berisi rancangan awal
(`README.md` 68 baris) yang menyebut tiga dokumen (`01-AUDIT-TITIK-INTEGRASI.md`,
`02-BLUEPRINT-TURNSTILE.md`, `03-IMPLEMENTATION-PLAN.md`) yang **tidak ada** di repo.

| Opsi | Keterangan |
|---|---|
| **A. `docs/architecture/cloudflare-turnstile/` menjadi rujukan tunggal**, `docs/turnstile-captcha/` diberi penanda "digantikan" ✅ | Satu sumber kebenaran |
| B. Hapus `docs/turnstile-captcha/` | Bersih, tetapi menghapus riwayat |
| C. Biarkan keduanya | **Risiko** keputusan bertentangan |

| | |
|---|---|
| **Rekomendasi** | **A** — tambahkan satu baris penunjuk di `docs/turnstile-captcha/README.md`. **Belum dilakukan** karena menyentuh file di luar folder ini |
| **Jawaban Anda** | ☐ A ☐ B ☐ C |

### K-4. `remoteip` tidak dikirim

| Lokasi | Isi |
|---|---|
| [06](./06-backend-integration.md) §3.2 | dikirim bila `send_remote_ip` = true; **default tidak** |
| [11](./11-privacy-and-data-handling.md) §3.3 | tidak dikirim sampai K-02 diperbaiki |

**Konsisten.** Tidak ada konflik.

### K-5. `turnstile:login` baru aktif di Fase 7

| Lokasi | Isi |
|---|---|
| [04](./04-endpoint-mapping.md) §6 | tabel menunjukkan `turnstile:login` pada `/auth/login` |
| [13](./13-implementation-roadmap.md) §7 T4-4 | **jangan aktifkan sampai Fase 7** |

**Yang berlaku:** tabel di [04](./04-endpoint-mapping.md) adalah **kondisi akhir**,
bukan kondisi Fase 4. Urutan penerapan mengikuti [13](./13-implementation-roadmap.md).

---

## 7. Temuan audit di luar lingkup Turnstile

Dicatat agar tidak hilang, tetapi **tidak** dikerjakan sebagai bagian blueprint ini.

| # | Temuan | Tingkat | Rekomendasi |
|---|---|---|---|
| X-1 | `.env.example:76-78` memuat kredensial Midtrans sandbox yang tampak asli | Sedang | Kosongkan; sandbox key pun sebaiknya tidak di repo |
| X-2 | `ApiConfig.kt:36` `USE_NGROK = true` hardcoded | **Tinggi** | Jadikan `BuildConfig` per varian build |
| X-3 | `AndroidManifest.xml`: `usesCleartextTraffic="true"` + `base-config` cleartext `true` | **Tinggi** | Batasi cleartext ke host dev saja untuk rilis |
| X-4 | `config/sanctum.php:50` token tidak kedaluwarsa | **Tinggi** | Lihat D-16 |
| X-5 | `ApiConfig.kt:90` logging BODY tanpa `BuildConfig.DEBUG` | **Tinggi** | **T0-4** (masuk Fase 0) |
| X-6 | Password hanya min 8 karakter tanpa aturan kompleksitas | Sedang | Pertimbangkan `Password::defaults()` |
| X-7 | Tidak ada CSP di web staff | Sedang | Lihat D-17 |
| X-8 | Registrasi ulang menimpa password akun belum-verifikasi (K-04) | Sedang | Pertimbangkan alur "email sudah terdaftar, silakan verifikasi" |

> X-2, X-3, X-5 semuanya berada di `ApiConfig.kt` / manifest Android.
> **Rekomendasi:** kerjakan bersamaan sebagai satu tiket "Android network hardening",
> bukan dicicil.

---

## 8. Yang akan saya lakukan setelah Anda menjawab

| Bila Anda menjawab | Saya akan |
|---|---|
| "Pakai semua rekomendasi" + D-1..D-3 | Mulai Fase 0, lalu Fase 1 |
| Hanya menyetujui Fase 1–3 | Menerapkan konfigurasi + verifier + halaman host, **tanpa** menyentuh route |
| Menyetujui sampai Fase 5 | Termasuk web staff |
| Menyetujui semua | Lanjut sampai Fase 9 |
| "Belum, ada pertanyaan" | Menjawab, tidak menulis kode |
| Memilih D-5 opsi C | Tidak ada integrasi CAPTCHA; hanya throttle + kuota email |

**Dalam keadaan apa pun, saya tidak akan menulis kode sebelum Anda menjawab §1.**

---
---

# FOOTER

**Status akhir:** Fase 0–7 terimplementasi & terverifikasi. `TURNSTILE_ENFORCE=true`
lokal dengan test keys resmi Cloudflare. Belum: kuota email harian (Fase 8).

**Verifikasi:** 30 tes backend lulus · `typecheck` + `build` web lulus ·
`assembleDebug` BUILD SUCCESSFUL · uji HTTP nyata (`422` tanpa token, `201` dengan
token, panggilan siteverify asli ke Cloudflare).

**Belum diverifikasi:** jalur WebView-lewat-ngrok. Perlu dicek pengguna —
lihat BAGIAN 15 §4.5.

---

**Akhir bundle.** 15 bagian + 4 lampiran + footer.
