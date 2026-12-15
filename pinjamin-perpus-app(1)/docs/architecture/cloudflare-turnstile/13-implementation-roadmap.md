# 13 — Implementation Roadmap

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
