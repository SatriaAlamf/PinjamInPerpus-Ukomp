# 05 — Cloudflare Dashboard Setup (Panduan Manual)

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
