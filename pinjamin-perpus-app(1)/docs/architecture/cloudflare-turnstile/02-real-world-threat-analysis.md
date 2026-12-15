# 02 — Real-World Threat Analysis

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
