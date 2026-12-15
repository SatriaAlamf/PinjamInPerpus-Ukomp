# 03 — Architecture

> **Status: RANCANGAN.** Belum diimplementasikan. Setiap komponen di sini akan menjadi
> pekerjaan pada [13-implementation-roadmap.md](./13-implementation-roadmap.md) setelah
> Anda menyetujui [14-decision-checklist.md](./14-decision-checklist.md).

---

## 1. Prinsip arsitektur (mengikat)

Tujuh prinsip di bawah mengikat seluruh dokumen. Jika dokumen lain tampak berbeda,
dokumen inilah yang berlaku.

| # | Prinsip | Konsekuensi praktis |
|---|---|---|
| A1 | **Satu tempat validasi.** Hanya `TurnstileVerifier` yang boleh memanggil siteverify. | Tidak ada `Http::post` ke Cloudflare di controller mana pun. |
| A2 | **Enforcement per-route, bukan global.** Hanya route yang dideklarasikan memasang `turnstile:<action>`. | Catalog, QR scan, peminjaman, webhook Midtrans **tidak** tersentuh. |
| A3 | **Fail-closed untuk endpoint yang mewajibkan.** Gagal verifikasi → tolak (`503`), bukan lolos. | Tidak ada "CAPTCHA down, jadi semua boleh masuk". |
| A4 | **Token sekali pakai; verdict di-cache untuk retry yang sama.** | Cache key = hash token, TTL ≤ 300 s. Bukan "token boleh dipakai 2×". |
| A5 | **Secret hanya di backend.** | Tidak di Android, tidak di `VITE_*`, tidak di Git. Lihat §7. |
| A6 | **Klien tidak pernah memutuskan.** Klien hanya mengirim string token. | Tidak ada validasi format/hostname di sisi klien. |
| A7 | **Android memakai halaman host HTTPS milik domain backend.** | Bukan `loadDataWithBaseURL`, bukan `file://`. Lihat [07](./07-android-integration.md). |

---

## 2. Diagram sistem

```mermaid
graph TB
    subgraph Klien
        A["Android<br/>Kotlin + Compose<br/>(minSdk 26)"]
        W["Web Staff<br/>Vue 3 + Vite"]
        M["Midtrans<br/>(server pembayaran)"]
    end

    subgraph Edge
        CF["Cloudflare Turnstile<br/>challenges.cloudflare.com"]
    end

    subgraph "Backend Laravel 12"
        HP["Halaman host CAPTCHA<br/>GET /captcha"]
        R["routes/api.php"]
        MW["Middleware<br/>turnstile:action"]
        SVC["TurnstileVerifier<br/>(service tunggal)"]
        CC["Cache<br/>(CACHE_STORE=database)"]
        AC["AuthController"]
        OS["OtpService"]
        MS["Mail"]
    end

    subgraph Data
        DB[("MySQL<br/>users · otp_codes")]
    end

    A -->|"1. buka HTTPS"| HP
    HP -->|"2. muat widget JS"| CF
    CF -->|"3. token"| HP
    HP -->|"4. token via JS bridge"| A

    W -->|"1. muat widget"| CF
    CF -->|"2. token"| W

    A -->|"5. POST + cf-turnstile-response"| R
    W -->|"3. POST + cf-turnstile-response"| R

    R --> MW
    MW -->|"6. verifikasi"| SVC
    SVC <-->|"POST /siteverify"| CF
    SVC <-->|"idempotency cache"| CC
    MW -->|"7. lolos"| AC
    AC --> OS
    OS --> MS
    AC --> DB

    M -->|"webhook + SHA-512 signature"| R
```

**Catatan diagram:** jalur Midtrans **tidak** melewati `turnstile:*` sama sekali.
Ia punya autentikasi sendiri (tanda tangan SHA-512, `PaymentWebhookController:16-37`).

---

## 3. Aliran token — Android

```mermaid
sequenceDiagram
    autonumber
    participant U as Pengguna
    participant S as RegisterScreen (Compose)
    participant VM as AuthViewModel
    participant WV as TurnstileWebView
    participant HP as Halaman host<br/>https://⟨BUTUH-INFO-1⟩/captcha
    participant CF as Cloudflare
    participant API as Laravel

    U->>S: isi form & tekan "Daftar"
    S->>VM: registerUser(name, email, password)
    VM->>VM: _loading = true
    VM->>S: state: perluCAPTCHA = true
    S->>WV: tampilkan WebView (AndroidView)
    WV->>HP: loadUrl(GET /captcha?action=register)
    HP->>CF: muat api.js + render widget
    CF-->>HP: token (auto-pass atau challenge)
    HP->>WV: window.TurnstileAndroid.onSuccess(token)
    WV->>VM: onToken(token)
    VM->>API: POST /api/member/register<br/>{name,email,password,...,cf-turnstile-response}
    API->>CF: POST /v0/siteverify (secret, response, remoteip, action)
    CF-->>API: {success:true, action:"register", hostname:...}
    API-->>VM: 201 {requires_verification:true}
    VM->>S: navigasi ke VerifyEmailScreen
    Note over WV: WebView dibuang setelah token diperoleh<br/>(tidak menyimpan sesi)
```

### Titik keputusan penting

Token diambil **sebelum** `POST` registrasi, bukan sesudah. Alasan: token berlaku 300 detik
dan sekali pakai — mengambil lebih awal memberi jendela retry bila jaringan lambat.

Namun, bila token kedaluwarsa sebelum `POST` selesai, backend mengembalikan
`captcha_invalid`; VM lalu meminta token baru dan mengulang **satu kali**. Lihat
[10-failure-and-recovery.md](./10-failure-and-recovery.md) §3.

---

## 4. Aliran token — Web Staff

```mermaid
sequenceDiagram
    autonumber
    participant U as Staff
    participant V as LoginView.vue
    participant C as TurnstileWidget.vue
    participant CF as Cloudflare
    participant St as authStore (Pinia)
    participant API as Laravel

    U->>V: buka /login
    V->>C: mount widget (sitekey staff)
    C->>CF: api.js + render
    alt widget berhasil
        CF-->>C: token
        C-->>V: emit('verified', token)
        V->>V: tombol "Masuk" aktif
    else widget gagal / offline
        CF-->>C: error-callback
        C-->>V: emit('error', kode)
        V->>V: tombol nonaktif + pesan + "Coba lagi"
    end

    U->>V: submit
    V->>St: login(email, password, token)
    St->>API: POST /api/staff/login<br/>{email,password,cf-turnstile-response}
    API-->>St: 200 {token,user,access}
    St->>V: redirect dashboard

    Note over C: Token kedaluwarsa 300 s →<br/>expired-callback → widget reset otomatis
```

### Mengapa web staff **tidak** perlu halaman host terpisah

Berbeda dari Android, web staff sudah berjalan di browser dengan origin sendiri.
Widget dapat dirender langsung di `LoginView.vue`. Tidak ada WebView, tidak ada jembatan
JavaScript. **Ini perbedaan mendasar antara kedua klien.**

---

## 5. Proses verifikasi Laravel

```mermaid
flowchart TD
    REQ["Request masuk<br/>POST /api/... (route ber-<middleware turnstile:action)"] --> E{Enforcement<br/>aktif?}
    E -->|"TURNSTILE_ENFORCE=false"| PASS["Lanjut ke controller"]
    E -->|"true"| MODE{Mode untuk<br/>route ini?}
    MODE -->|"off"| PASS
    MODE -->|"conditional"| RISK{Apakah pemicu<br/>risiko terpenuhi?}
    RISK -->|"tidak"| PASS
    RISK -->|"ya"| TOK
    MODE -->|"required"| TOK

    TOK{"cf-turnstile-response<br/>ada & panjang wajar?"}
    TOK -->|"tidak"| E400["422 code=captcha_required<br/>(klien tampilkan widget)"]
    TOK -->|"ya"| CACHE{"Verdict token ini<br/>ada di cache?"}

    CACHE -->|"ya (retry sama)"| RES
    CACHE -->|"tidak"| CALL["TurnstileVerifier::verify()<br/>POST /v0/siteverify"]

    CALL --> NET{Jaringan OK?}
    NET -->|"timeout / error"| E503["503 code=captcha_unavailable<br/>fail-closed + Log::warning"]
    NET -->|"ya"| RES{"success == true?"}

    RES -->|"tidak"| E422["422 code=captcha_invalid<br/>error-codes: ..."]
    RES -->|"ya"| HOST{hostname cocok<br/>dengan config?}
    HOST -->|"tidak"| E422H["422 code=captcha_hostname_mismatch<br/>+ Log::error"]
    HOST -->|"ya"| ACT{action cocok?}
    ACT -->|"tidak"| E422A["422 code=captcha_action_mismatch"]
    ACT -->|"ya"| STORE["Simpan verdict ke cache<br/>key=hash(token), TTL=300 s"]
    STORE --> PASS

    style E503 fill:#fdd
    style E422 fill:#fdd
    style E422H fill:#fdd
    style E422A fill:#fdd
    style E400 fill:#ffd
    style PASS fill:#dfd
```

### Urutan pemeriksaan — dan alasannya

1. **Enforcement flag** lebih dulu → rollback tanpa deploy.
2. **Mode per-route** → `off` / `conditional` / `required`.
3. **Keberadaan token** → murah, tanpa jaringan.
4. **Cache verdict** → penting untuk retry jaringan (prinsip A4).
5. **Panggilan siteverify** → satu-satunya titik jaringan.
6. **`success`** → hasil resmi Cloudflare.
7. **`hostname`** → menolak token dari domain lain (mis. sitekey dicuri).
8. **`action`** → memastikan token untuk `login` tidak dipakai di `register`.

> **Catatan implementasi:** Cloudflare sudah memvalidasi `hostname` dan `action` pada
> siteverify. Kita memeriksanya **ulang** karena itu murah dan memberi kode error yang
> spesifik untuk log — bukan karena Cloudflare tidak melakukannya.

---

## 6. Alur OTP dengan CAPTCHA

```mermaid
flowchart TD
    subgraph "Fase 1 — Registrasi"
        R1["Daftar + cf-turnstile-response"] --> R2{"Turnstile<br/>valid?"}
        R2 -->|"tidak"| RX["Tolak<br/>tidak ada email terkirim"]
        R2 -->|"ya"| R3["Buat user"]
        R3 --> R4["OtpService::generate<br/>(5 menit, cooldown 60 s)"]
        R4 --> R5["Kirim email OTP"]
    end

    subgraph "Fase 2 — Verifikasi (TANPA CAPTCHA)"
        V1["Masukkan 6 digit OTP"] --> V2{"Cek kuota harian<br/>alamat ini terlampaui?"}
        V2 -->|"tidak"| V3["OtpService::verify<br/>maks 5 percobaan"]
        V2 -->|"ya"| V4["CAPTCHA diminta dulu<br/>(kondisional)"]
        V4 --> V3
        V3 -->|"valid"| V5["Tandai verified + terbitkan token"]
        V3 -->|"invalid"| V6["422 sisa percobaan"]
    end

    subgraph "Fase 3 — Resend (kondisional)"
        S1["Minta kode baru"] --> S2{"Cooldown<br/>60 s?"}
        S2 -->|"belum"| S3["429 + sisa detik"]
        S2 -->|"lolos"| S4{"Kuota harian<br/>per alamat habis?"}
        S4 -->|"ya"| S5["Tolak generik<br/>+ audit log"]
        S4 -->|"tidak"| S6{"Turnstile<br/>diminta?"}
        S6 -->|"ya"| S7["Verifikasi Turnstile"]
        S6 -->|"tidak"| S8["Generate + kirim"]
        S7 --> S8
    end
```

### 🔑 Poin desain terpenting di sini

Verifikasi OTP **tidak** memerlukan CAPTCHA, dan diagram di atas menunjukkannya
sebagai cabang kondisional yang **jarang** aktif. Alasannya:

- Verifikasi OTP tidak mengirim email → tidak ada biaya eksternal.
- Verifikasi OTP sudah dibatasi 5 percobaan per kode → tidak bisa di-brute force.
- Menampilkan challenge setiap kali pengguna mengetik 6 digit **menghancurkan** UX
  alur yang paling sering dipakai setelah registrasi.

CAPTCHA ditempatkan di **pintu masuk email** (registrasi, resend, forgot-password),
bukan di **pintu keluar OTP**.

---

## 7. Pembagian kunci

```mermaid
graph LR
    subgraph Aman
        ENV["backend-laravel/.env<br/>TURNSTILE_SECRET_KEY<br/>TURNSTILE_SITEKEY"]
        CFG["config/services.php<br/>turnstile.secret / .sitekey"]
        SVC["TurnstileVerifier"]
        ENV --> CFG --> SVC
    end

    subgraph Publik
        HOST["Halaman host /captcha<br/>(Laravel Blade)"]
        VIT["VITE_TURNSTILE_SITEKEY"]
        AND["Android BuildConfig<br/>TURNSTILE_SITEKEY"]
    end

    CFG -->|"sitekey"| HOST
    CFG -->|"via API config<br/>saat runtime"| AND
    CFG -->|"dibaca saat build<br/>VITE_*"| VIT

    SVC -->|"secret"| CF["Cloudflare siteverify"]

    style ENV fill:#fdd
    style SVC fill:#fdd
    style CF fill:#fdd
```

| Kunci | Sifat | Lokasi | Boleh di Git? |
|---|---|---|---|
| **Sitekey** | Publik (seperti `client_id`) | Blade host, `VITE_TURNSTILE_SITEKEY`, `BuildConfig` | ✅ Ya |
| **Secret Key** | Rahasia | `backend-laravel/.env` saja | ❌ **TIDAK PERNAH** |

### Aturan keras

1. Secret key **tidak boleh** ada di Android — APK dapat didekompilasi.
2. Secret key **tidak boleh** ada di `VITE_*` — semua `VITE_*` masuk bundle browser.
3. Secret key **tidak boleh** masuk Git — `.env` sudah di `.gitignore`; tambahkan
   `TURNSTILE_SECRET_KEY` pada `.env.example` **kosong** (hanya sebagai dokumentasi).
4. Sitekey Android **sebaiknya** dikirim dari backend saat runtime (endpoint config),
   bukan ditanam di `BuildConfig`, agar rotasi kunci tidak memerlukan rilis APK baru.

> ⚠️ **Temuan sampingan dari audit:** `backend-laravel/.env.example:76-78` berisi
> kredensial Midtrans sandbox yang tampak asli. Meskipun sandbox, ini pola yang buruk.
> **REKOMENDASI:** bersihkan pada pekerjaan terpisah — jangan campur dengan pekerjaan Turnstile.

---

## 8. Kontrak API

### 8.1 Field permintaan

| Klien | Lokasi token | Nama field |
|---|---|---|
| Android | body JSON | `cf-turnstile-response` |
| Web staff | body JSON | `cf-turnstile-response` |

Nama field mengikuti konvensi Cloudflare agar konsisten dengan dokumentasi resmi
dan mudah dikenali saat debugging.

> **Catatan:** `ApiService.kt:17` mengirim body login sebagai `Map<String, String>`.
> Menambah `cf-turnstile-response` ke map itu **tidak memerlukan** perubahan tipe.
> Untuk registrasi, `RegisterRequest` perlu field `@SerializedName("cf-turnstile-response")`.

### 8.2 Kode respons error

| HTTP | `code` | Arti | Tindakan klien |
|---|---|---|---|
| 422 | `captcha_required` | Token tidak ada | Tampilkan widget, minta token, kirim ulang |
| 422 | `captcha_invalid` | Token ditolak Cloudflare | Reset widget, minta token baru, kirim ulang **sekali** |
| 422 | `captcha_hostname_mismatch` | Token dari domain lain | Tampilkan error generik + log; **jangan** retry |
| 422 | `captcha_action_mismatch` | Token untuk aksi lain | Reset widget; jangan retry otomatis |
| 503 | `captcha_unavailable` | Cloudflare tidak dapat dihubungi | Tampilkan "coba lagi nanti" + tombol retry |
| 429 | `too_many_attempts` | Rate limit / kuota | Tampilkan pesan cooldown |

Bentuk respons mengikuti `App\Traits\ApiResponse` yang sudah ada
(`errorResponse($message, $code, $errors)`) agar klien tidak perlu parser baru.

### 8.3 Endpoint konfigurasi publik

```
GET /api/config/public
→ 200 {
    success: true,
    data: {
      turnstile: {
        enabled: true,                    // TURNSTILE_ENFORCE
        sitekey_android: "0x4AAA...",     // null bila tidak aktif
        actions: ["register","login"]     // aksi yang mungkin diminta
      }
    }
  }
```

**Alasan endpoint ini ada:** agar klien dapat menyembunyikan widget saat
`TURNSTILE_ENFORCE=false` (rollback tanpa deploy klien), dan agar sitekey Android
dapat dirotasi tanpa rilis APK.

**Keamanan:** endpoint ini **hanya** mengekspos data publik. Tidak ada secret,
tidak ada daftar route internal.

---

## 9. Komponen yang akan dibuat

| # | Komponen | Lokasi | Baru/Ubah | Fase |
|---|---|---|---|---|
| 1 | `config/services.php` → `turnstile` | `backend-laravel/config/` | Ubah (tambah array) | 1 |
| 2 | `.env` / `.env.example` | `backend-laravel/` | Ubah (tambah 5 kunci) | 1 |
| 3 | `TurnstileVerifier` | `app/Services/` | **Baru** | 2 |
| 4 | `EnsureTurnstile` (middleware) | `app/Http/Middleware/` | **Baru** | 2 |
| 5 | Alias middleware `turnstile` | `bootstrap/app.php` | Ubah (1 baris) | 2 |
| 6 | `TurnstileConfigController` | `app/Http/Controllers/Api/` | **Baru** | 2 |
| 7 | `resources/views/captcha.blade.php` | `backend-laravel/resources/views/` | **Baru** | 3 |
| 8 | Route `GET /captcha` | `routes/web.php` | Ubah | 3 |
| 9 | `TurnstileWidget.vue` | `web-staff-vite/src/components/common/` | **Baru** | 5 |
| 10 | `useTurnstile.ts` (composable) | `web-staff-vite/src/composables/` | **Baru** | 5 |
| 11 | `LoginView.vue` | `web-staff-vite/src/views/` | Ubah (sisipkan widget) | 5 |
| 12 | `authService.login(creds, token)` | `src/services/authService.ts` | Ubah (1 parameter) | 5 |
| 13 | `TurnstileWebView` (composable) | `ui/components/` | **Baru** | 6 |
| 14 | `ApiService` (field token) | `data/remote/` | Ubah | 6 |
| 15 | `AuthViewModel` (state CAPTCHA) | `ui/viewmodel/` | Ubah (3 state) | 6 |
| 16 | `RegisterScreen` / `LoginScreen` | `ui/screens/` | Ubah (sisipkan widget) | 6 |

**Total: 5 file baru, 11 file berubah.** Tidak ada migrasi database wajib.
Tidak ada dependency baru di iOS/Android (WebView adalah bagian dari Android framework).

---

## 10. Yang **tidak** diubah

Didaftar eksplisit agar dapat diperiksa saat review:

| Komponen | Alasan tidak diubah |
|---|---|
| `AuthController::login/register/forgotPassword` (logika) | Hanya menerima field tambahan; alur OTP tidak berubah |
| `OtpService` | Sudah solid (HMAC, 5 menit, 5 percobaan, cooldown) |
| Tabel `otp_codes` | Tidak perlu kolom baru *(kecuali kuota harian dipilih — lihat 14)* |
| `GoogleTokenVerifier` | `id_token` sudah diverifikasi kriptografis; CAPTCHA tidak menambah nilai |
| `PaymentWebhookController` | Tanda tangan SHA-512; CAPTCHA akan merusaknya |
| `EnsureSocialMember`, `EnsureActiveMember` | Gerbang keanggotaan, tidak terkait |
| Semua route katalog / sirkulasi / QR | Di luar lingkup |
| `config/cors.php` | Tidak berubah — widget dimuat dari `challenges.cloudflare.com`, bukan lintas-origin ke API |

---

## 11. Konsistensi dengan pola yang sudah ada

| Pola yang ada | Bagaimana Turnstile mengikutinya |
|---|---|
| `GoogleTokenVerifier` — service, `config()`, `Http::timeout()`, `Log::warning`, `?array` | `TurnstileVerifier` mengikuti **persis** bentuk ini |
| `App\Traits\ApiResponse` — `{success, message, data}` | Semua respons error Turnstile memakai trait ini |
| Middleware alias di `bootstrap/app.php` | `'turnstile' => EnsureTurnstile::class` |
| `RateLimiter::for()` di `AppServiceProvider` | Limiter baru mengikuti pola `$request->ip().'|'.email` yang ada |
| `config/services.php` untuk kredensial pihak ketiga | `turnstile` masuk di sana, bukan `config/turnstile.php` |
| Feature flag lewat env (`MIDTRANS_ENABLED_PAYMENTS`) | `TURNSTILE_ENFORCE` mengikuti pola yang sama |

**Ini alasan rancangan ini tidak terasa "asing" di codebase:** setiap komponen baru
meniru sesuatu yang sudah ada.

---

## 12. Hal yang bergantung pada informasi yang belum ada

`⟨BUTUH-INFO-n⟩` — lihat [01](./01-current-state-audit.md) §9.

| Simbol | Dipakai di | Dampak bila tidak diketahui |
|---|---|---|
| `⟨BUTUH-INFO-1⟩` Domain backend produksi | Host halaman `/captcha`, hostname widget | Widget tidak akan berfungsi di produksi |
| `⟨BUTUH-INFO-2⟩` Domain web staff | Hostname widget staff, CSP | idem |
| `⟨BUTUH-INFO-3⟩` Target deploy / proxy | `trustProxies` (K-02), `remoteip` ke Cloudflare | IP yang dilaporkan bisa salah |
| `⟨BUTUH-INFO-5⟩` Ada staging? | Jumlah widget (2 vs 3) | Konfigurasi berlebih atau kurang |
