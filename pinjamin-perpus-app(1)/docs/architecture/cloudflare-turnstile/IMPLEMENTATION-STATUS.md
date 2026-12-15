# IMPLEMENTATION STATUS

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
