# 10 — Failure & Recovery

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
