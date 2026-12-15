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
