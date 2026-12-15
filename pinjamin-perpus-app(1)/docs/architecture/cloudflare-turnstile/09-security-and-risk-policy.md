# 09 — Security & Risk Policy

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
