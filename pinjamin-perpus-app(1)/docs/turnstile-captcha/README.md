# Cloudflare Turnstile — Rancangan Integrasi PinjamIn Perpus

Folder ini berisi **audit** dan **blueprint** penambahan Cloudflare Turnstile sebagai
CAPTCHA terpadu untuk **aplikasi Android**, **web staff (Vue + Vite)**, dan **backend
Laravel**. Rancangan ini disusun mengikuti **kondisi nyata kode saat ini**, bukan
asumsi: kapasitas backend, endpoint autentikasi yang sudah ada, pola service yang
sudah dipakai (mis. `GoogleTokenVerifier`), dan konfigurasi domain/ngrok yang
dipakai untuk pengembangan.

**Status: rancangan saja. Belum ada satu baris kode aplikasi yang diubah.**

| Field | Nilai |
|---|---|
| Tanggal audit | 2026-12-01 |
| Backend | Laravel 12, PHP 8.3, auth Bearer **Sanctum token** (bukan session SPA) |
| Web staff | Vue 3 + Vite, Pinia, axios bearer, base URL `VITE_API_URL` |
| Android | Kotlin, Jetpack Compose, minSdk 26, Retrofit + DataStore |
| Tabel baru | 1 tabel opsional (`turnstile_verifications`), tidak wajib untuk MVP |
| Migrasi wajib | **tidak ada** |
| Kode Turnstile saat ini | **belum ada** (pencarian `turnstile|captcha|recaptcha` = nihil) |

## Dokumen

| Dokumen | Isi |
|---|---|
| [01-AUDIT-TITIK-INTEGRASI.md](./01-AUDIT-TITIK-INTEGRASI.md) | Titik integrasi nyata (file + fungsi), peta endpoint auth, celah keamanan yang ditemukan saat audit, kendala hostname/ngrok, dan batas lingkup |
| [02-BLUEPRINT-TURNSTILE.md](./02-BLUEPRINT-TURNSTILE.md) | **Rancangan utama**: arsitektur, kontrak API, service + middleware Laravel, halaman host WebView, komponen Compose, composable Vue, kode error, logging, dan matriks enforcement |
| [03-IMPLEMENTATION-PLAN.md](./03-IMPLEMENTATION-PLAN.md) | Fase `T0…T5`, tiket siap kerja (file, test, DoD, rollback), checklist dashboard Cloudflare, dan env per environment |

## Ringkasan lima kalimat

Aplikasi **belum** punya CAPTCHA apa pun, dan `/api/staff/login` serta seluruh
alias `/api/member/*` bahkan **belum punya throttle** — jadi Turnstile masuk
sebagai lapisan tambahan, bukan pengganti rate limiting. Rancangan memakai
**satu service** (`TurnstileService`) + **satu middleware** (`turnstile:<action>`)
di Laravel, dengan **Cloudflare Siteverify** sebagai satu-satunya sumber
kebenaran; klien tidak pernah memutuskan token valid. Android tidak punya SDK
native, jadi widget dijalankan di **WebView yang memuat halaman host milik domain
backend** (bukan `loadDataWithBaseURL`), lalu token dikirim lewat `JavascriptInterface`
ke Compose. Web staff memakai widget JavaScript resmi di `LoginView.vue`.
Enforcement dibatasi pada **login, registrasi, dan lupa password** — katalog,
detail buku, peminjaman, dan pemindaian QR tetap tanpa CAPTCHA sesuai keputusan
produk, dan Google Sign-In tetap tanpa CAPTCHA karena `id_token` sudah
diverifikasi kriptografis.

## Keputusan yang mengikat rancangan ini

1. **Satu backend validasi.** Secret key hanya di `backend-laravel/.env`.
2. **Enforce per-endpoint, bukan global.** Hanya route yang dideklarasikan.
3. **Fail-closed.** Jika Cloudflare tidak dapat dihubungi, permintaan ditolak
   `503 captcha_unavailable` — bukan dianggap lolos.
4. **Token hanya sekali pakai.** Dijamin Cloudflare + kunci replay lokal di cache
   300 detik.
5. **Android memakai halaman host HTTPS** milik domain backend agar hostname
   widget cocok dengan yang terdaftar di Cloudflare.
6. **Development memakai test key resmi** (`1x00000000000000000000AA` /
   `1x0000000000000000000000000000000AA`) yang berlaku di domain apa pun,
   termasuk ngrok — sehingga tidak perlu mendaftarkan domain ngrok yang berubah-ubah.
7. **Rollback tanpa deploy kode.** `TURNSTILE_ENFORCE=false` mematikan enforcement;
   klien menyembunyikan widget karena membaca endpoint config.

## Yang sengaja TIDAK dilakukan

- Tidak memasang CAPTCHA di katalog, detail buku, peminjaman, atau pemindaian QR.
- Tidak menyimpan secret key di Android/Vite, dan tidak ada verifikasi token di klien.
- Tidak mengubah alur OTP (`OtpService`, `otp_codes`) yang sudah berjalan.
- Tidak memindahkan seluruh domain ke CDN Cloudflare (Turnstile tidak memerlukannya).
- Tidak membuat sistem CAPTCHA sendiri.
