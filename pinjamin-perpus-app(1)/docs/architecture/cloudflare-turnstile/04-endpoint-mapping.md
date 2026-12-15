# 04 — Endpoint Mapping & Enforcement Policy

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
