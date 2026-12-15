# 14 — Decision Checklist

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
