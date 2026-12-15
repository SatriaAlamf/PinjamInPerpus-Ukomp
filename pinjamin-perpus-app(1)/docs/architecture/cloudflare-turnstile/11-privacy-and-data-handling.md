# 11 — Privacy & Data Handling

> **Status: KEBIJAKAN.** Mengikat implementasi.
>
> PinjamIn Perpus memproses data pribadi warga (nama, email, telepon, alamat, **NIK**,
> riwayat pinjam). Menambahkan pihak ketiga ke alur autentikasi **menambah** pemrosesan
> data pribadi. Dokumen ini menetapkan batasnya.

---

## 1. Data pribadi yang sudah ada di sistem

**FAKTA-KODE:**

| Data | Lokasi | Sensitivitas |
|---|---|---|
| Nama | `users.name`, `members.full_name` | Sedang |
| Email | `users.email` | Sedang |
| Password (bcrypt) | `users.password` | Tinggi (jika bocor: kredensial ulang) |
| Nomor telepon | `members.phone` | Sedang |
| Alamat | `members.address` | Sedang |
| **NIK (16 digit)** | `members.nik` — dinormalisasi `MemberIdentity::normalizeNik` | **Sangat tinggi** |
| Foto identitas (KTP/KIA) | `identity_photo`, disimpan via `IdentityStorageService` | **Sangat tinggi** |
| NISN / NIM / NIP | `members.nisn`, `identity_number` | Tinggi |
| Riwayat pinjam | `borrowings` | Sedang |
| Token sesi | `personal_access_tokens` | Tinggi |
| Kode OTP (hash HMAC) | `otp_codes.otp_hash` | Tinggi |

**Catatan penting:** sistem ini **sudah** memproses NIK dan foto identitas. Standar
privasi harus ditetapkan tinggi sejak awal — bukan hanya untuk Turnstile.

---

## 2. Prinsip yang mengikat Turnstile

| # | Prinsip | Penegakan |
|---|---|---|
| P1 | **Minimalisasi** — kirim ke Cloudflare hanya yang diperlukan | Hanya token |
| P2 | **Tanpa PII** — tidak ada data pribadi dalam panggilan siteverify | Tidak ada email/nama/NIK |
| P3 | **Tanpa penyimpanan token** | Token tidak pernah masuk DB |
| P4 | **Tanpa logging token** | Bukan hanya "tidak utuh" — tidak sama sekali |
| P5 | **Tanpa pihak ketiga di jalur NIK** | Turnstile **tidak** dipasang di pengajuan anggota |
| P6 | **Retensi terbatas** | Cache verdict ≤ 300 s; log keamanan 30 hari |

---

## 3. Data yang dikirim ke Cloudflare

### 3.1 Dari klien ke Cloudflare (widget)

Ketika widget dimuat dan pengguna menyelesaikannya, **browser/WebView** berkomunikasi
langsung dengan `challenges.cloudflare.com`. Cloudflare dapat melihat:

| Data | Terkirim? | Catatan |
|---|---|---|
| IP address pengguna | ✅ Ya | Melekat pada koneksi HTTP |
| User-Agent | ✅ Ya | Header standar |
| Hasil analisis browser/lingkungan | ✅ Ya | Ini inti cara kerja Turnstile |
| Cookies pihak pertama Cloudflare | ⚠️ Mungkin | Untuk menandai sesi challenge |
| **Email / nama / NIK** | ❌ **Tidak** | Widget tidak dikirimi data ini |
| **Password** | ❌ **Tidak** | — |
| **Token auth Sanctum** | ❌ **Tidak** | — |

> **Penting untuk dipahami:** JavaScript di halaman host kita **dapat membaca** DOM
> halaman itu. Karena itu halaman `/captcha` untuk Android **tidak boleh** memuat data
> pengguna apa pun. Rancangan di [06](./06-backend-integration.md) §6 mematuhi ini:
> halaman hanya berisi sitekey dan action.

### 3.2 Dari server ke Cloudflare (siteverify)

```http
POST https://challenges.cloudflare.com/turnstile/v0/siteverify
Content-Type: application/x-www-form-urlencoded

secret=<SECRET_KEY>
response=<TOKEN>
idempotency_key=<UUID deterministik>
remoteip=<IP>   ← TIDAK dikirim secara default (lihat §3.3)
```

| Field | Berisi PII? |
|---|---|
| `secret` | ❌ Kredensial kita |
| `response` | ❌ Token acak |
| `idempotency_key` | ❌ Hash token |
| `remoteip` | ⚠️ IP pengguna (PII ringan) |

**Tidak ada email, nama, NIK, atau password yang dikirim ke Cloudflare.** Ini syarat
yang harus dapat dibuktikan saat review kode.

### 3.3 ⚠️ `remoteip` — sengaja tidak dikirim

**Keputusan: `remoteip` TIDAK dikirim** sampai `trustProxies` dikonfigurasi (K-02).

Alasan:
1. IP yang kita kirim saat ini bisa IP proxy (ngrok/hosting), bukan IP pengguna.
2. Mengirim IP yang salah adalah **lebih buruk** daripada tidak mengirim — mengotori
   analitik Cloudflare dan berpotensi membuat keputusan challenge salah.
3. Field ini **opsional** di API Cloudflare.

**Setelah K-02 diperbaiki**, keputusan mengirim `remoteip` dapat ditinjau ulang.
Bahkan kemudian, ia tetap menambah pengiriman PII — pertimbangkan apakah manfaatnya
(analitik lebih akurat) sepadan.

---

## 4. Data yang disimpan Laravel

| Data | Disimpan? | Lokasi | Retensi |
|---|---|---|---|
| Token Turnstile | ❌ **Tidak pernah** | — | — |
| Hash token (cache key) | ✅ Ya | `CACHE_STORE=database`, tabel `cache` | ≤ 300 detik |
| Verdict (success + hostname + action) | ✅ Ya, bila sukses | Tabel `cache` | ≤ 300 detik |
| `error-codes` (bila gagal) | ⚠️ Hanya di log | `storage/logs/` | 30 hari |
| IP pengguna | ⚠️ Hanya di log | `storage/logs/` | 30 hari |
| `email_hash` (sha1) pada login gagal | ⚠️ Hanya di log | `storage/logs/` | 30 hari |
| Keanggotaan Turnstile | ❌ Tidak | — | — |

### Mengapa hash token boleh di-cache

```
Token asli:  "0.AbCdEf...xyz"           ← TIDAK disimpan
Cache key:   sha256("register|" + token) ← disimpan, 300 detik
```

Hash SHA-256 tidak dapat dibalik menjadi token. Dan bahkan jika dibalik (mustahil),
token sudah kedaluwarsa setelah 300 detik.

---

## 5. Yang dilarang masuk log

| Data | Alasan | Cara menegakkan |
|---|---|---|
| Token Turnstile (utuh / terpotong) | Dapat dipakai ulang dalam 300 s | Review kode: tidak ada variabel `$token` di `Log::` |
| Secret key | Rahasia permanen | Hanya dibaca via `config()`, tidak pernah di-log |
| Email mentah pada kegagalan login | PII | Gunakan `sha1($email)` |
| NIK | PII paling sensitif | Tidak tersentuh Turnstile |
| Password (mentah atau hash) | — | — |
| Body request lengkap | Bisa memuat semua di atas | Jangan log `$request->all()` |

### Pemeriksaan wajib sebelum produksi

```bash
cd backend-laravel
grep -rn "cf-turnstile-response\|turnstile" app/ --include=*.php | grep -i "log::"
# Harus kosong, atau hanya menyebut action/error_codes — BUKAN token.
```

---

## 6. Hubungan dengan kewajiban hukum

> ⚠️ **Bukan nasihat hukum.** Ini pertimbangan teknis yang perlu Anda bawa ke
> penilaian yang berwenang.

Sistem ini memproses NIK dan foto identitas warga. Di Indonesia, UU No. 27 Tahun 2022
tentang Pelindungan Data Pribadi mengategorikan data seperti ini sebagai data pribadi
**spesifik** yang memerlukan perlindungan lebih tinggi.

### Pertimbangan yang relevan untuk Turnstile

| Aspek | Analisis |
|---|---|
| **Dasar pemrosesan** | Keamanan sistem (kepentingan sah). Perlu dicatat dalam kebijakan privasi. |
| **Transfer ke pihak ketiga** | Cloudflare menerima IP dan metadata browser. Perlu diungkapkan. |
| **Data lintas negara** | Cloudflare adalah entitas global; data dapat diproses di luar Indonesia. Perlu diungkapkan. |
| **Minimalisasi** | ✅ Dipenuhi — hanya token & IP, tanpa NIK |
| **Hak subjek data** | Turnstile tidak menyimpan data yang perlu dihapus atas permintaan |

### Rekomendasi

1. **Perbarui kebijakan privasi** aplikasi untuk menyebut penggunaan Cloudflare
   Turnstile sebagai layanan keamanan, dengan penjelasan singkat data yang diproses.
2. **Jangan memasang Turnstile di jalur NIK** — sudah diputuskan
   ([04](./04-endpoint-mapping.md) §1 baris 9). Ini mengurangi transfer data pribadi
   spesifik ke pihak ketiga.
3. **Pertimbangkan persetujuan** bila kebijakan organisasi mensyaratkannya.

---

## 7. Persetujuan pengguna — apakah perlu?

| Pendekatan | Penilaian |
|---|---|
| Tidak ada pemberitahuan | ⚠️ Kurang transparan |
| **Pemberitahuan singkat di halaman login** | ✅ **Rekomendasi** |
| Checkbox persetujuan eksplisit | ❌ Gesekan berlebihan untuk CAPTCHA keamanan |

**Rekomendasi teks** (satu baris kecil, di bawah widget atau di footer form):

> `Situs ini dilindungi oleh Cloudflare Turnstile. Kebijakan privasi Cloudflare berlaku.`

Ini meniru pola yang sudah lazim dan memberi transparansi tanpa menambah langkah.

---

## 8. Alur data — diagram

```mermaid
graph TB
    subgraph "Ponsel / Browser Pengguna"
        U["Data pengguna:<br/>nama, email, password,<br/>telepon, alamat, NIK"]
        W["Widget Turnstile"]
    end

    subgraph Cloudflare
        CF["challenges.cloudflare.com<br/>IP + User-Agent +<br/>analisis lingkungan"]
    end

    subgraph "Server PinjamIn"
        API["Laravel API"]
        CACHE[("Cache<br/>hash(token)<br/>≤ 300 s")]
        LOG[("Log keamanan<br/>IP, email_hash,<br/>error_codes<br/>30 hari")]
        DB[("MySQL<br/>users, members,<br/>otp_codes, NIK")]
    end

    U -->|"❌ TIDAK PERNAH"| CF
    W -->|"IP + UA + lingkungan"| CF
    CF -->|"token"| W

    U -->|"form + token"| API
    API -->|"token + secret<br/>(tanpa PII)"| CF
    API -->|"hash(token)"| CACHE
    API -->|"metadata"| LOG
    API -->|"data formulir"| DB

    style U fill:#e8f4ff
    style CF fill:#fff4e8
    style DB fill:#ffe8e8
```

**Garis `U -->|"❌ TIDAK PERNAH"| CF`** adalah syarat keamanan paling penting di
dokumen ini. Halaman `/captcha` untuk Android tidak memuat data pengguna apa pun.

---

## 9. Checklist privasi sebelum produksi

| # | Periksa | Cara |
|---|---|---|
| 1 | Halaman `/captcha` tidak memuat data pengguna | Baca `resources/views/captcha.blade.php` — hanya sitekey + action |
| 2 | Tidak ada email/nama/NIK di panggilan siteverify | Baca `TurnstileVerifier::verify()` — hanya `secret`, `response`, `idempotency_key` |
| 3 | Token tidak di-log | `grep -rn "cf-turnstile-response" app/ \| grep -i log` → kosong |
| 4 | Token tidak di DB | Tidak ada kolom `turnstile*` di `database/migrations/` |
| 5 | Cache TTL ≤ 300 s | `config('services.turnstile.verdict_ttl')` |
| 6 | Email di-log sebagai hash | `grep "email_hash" app/Http/Controllers/Api/AuthController.php` |
| 7 | Retensi log disetel | `config/logging.php` → `days => 30` |
| 8 | Turnstile **tidak** di jalur NIK | `grep -n "turnstile" routes/api.php` tidak memuat baris `membership/apply` |
| 9 | Kebijakan privasi diperbarui | Dokumen non-teknis (Anda) |
| 10 | Pemberitahuan di form login | Teks kecil ditambahkan |

---

## 10. Informasi yang belum diketahui

| # | Pertanyaan | Mengapa penting |
|---|---|---|
| 1 | Apakah organisasi punya kebijakan privasi tertulis? | Turnstile harus masuk ke dalamnya |
| 2 | Apakah ada DPO (Data Protection Officer) / penanggung jawab? | Perlu menyetujui transfer ke Cloudflare |
| 3 | Apakah perpustakaan berada di bawah instansi yang punya aturan data sendiri? | Bisa ada aturan lebih ketat dari UU PDP |
| 4 | Berapa lama NIK disimpan setelah anggota tidak aktif? | Bukan lingkup Turnstile, tetapi terkait retensi |

Tidak ada yang menghalangi implementasi teknis — tetapi nomor 1–3 perlu diselesaikan
seseorang secara organisasi, bukan oleh AI.
