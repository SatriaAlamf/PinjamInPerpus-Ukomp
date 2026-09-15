# 📑 DOKUMEN ARSITEKTUR & RENCANA IMPLEMENTASI AUTHENTICATION
## PinjamIn Perpus: Unified Central Authentication System

---

## 1. Executive Summary

Dokumen ini merumuskan perancangan ulang menyeluruh arsitektur autentikasi sistem perpustakaan **PinjamIn Perpus** (Backend: Laravel 12 + MySQL; Mobile: Android Kotlin + Jetpack Compose; Web Staff: Vue 3 + Vite).

Tujuan fase ini adalah membangun fondasi autentikasi tunggal (**Central Authentication**) yang aman, modern, dan scalable dengan memisahkan secara tegas antara **User Account (Autentikasi)** dan **Library Membership (Domain Keanggotaan)**. Fitur pengajuan member, persetujuan admin, dan kartu anggota diisolasi ke fase berikutnya.

### Prinsip Utama Desain:
1. **Single Source of Truth**: Tabel `users` menjadi poros tunggal seluruh identitas pengguna (Mobile Guest, Member, Petugas, Administrator).
2. **Account vs Membership Decoupling**: Pendaftaran akun hanya membutuhkan identitas dasar (`name`, `email`, `password`). Pembuatan akun tidak otomatis menjadikannya member perpustakaan berhak pinjam.
3. **Robust OTP & Email Verification**: Kode OTP 6-digit dengan hash HMAC-SHA256, batas waktu 5 menit, attempt limit 5 kali, resend cooldown 60 detik, dan isolasi purpose (`email_verification` vs `password_reset`).
4. **Cryptographic Google Authentication**: Verifikasi Google ID Token secara offline & aman via library resmi `google/auth` (`Google\Auth\AccessToken`), dilengkapi strategi account linking deterministik dan anti-takeover.
5. **Defense-in-Depth Security**: Rate limiting granular berbasis IP & email, perlindungan account enumeration, token Sanctum per perangkat, penyimpanan kredensial aman di Android (`EncryptedSharedPreferences` / Jetpack Security), dan invalidasi token global saat reset password.

---

## 2. Current Project Architecture

### 2.1 Peta Komponen Sistem Saat Ini

```text
┌─────────────────────────────────────────────────────────────────────────────┐
│                          PINJAMIN PERPUS ECOSYSTEM                          │
├────────────────────────────────┬────────────────────────────────────────────┤
│         APLIKASI MOBILE        │              WEB DASHBOARD                 │
│   Android Kotlin + Compose     │           Vue 3 + TypeScript + Vite        │
│   (Pengguna / Calon Member)    │             (Petugas & Administrator)      │
└───────────────┬────────────────┴─────────────────────┬──────────────────────┘
                │ HTTP REST / JSON                     │ HTTP REST / JSON
                │ Bearer Sanctum Token                 │ Bearer Sanctum Token
                ▼                                      ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                             BACKEND (LARAVEL 12)                            │
│  - Sanctum API Tokens (Personal Access Tokens)                              │
│  - Dual Auth Entry: AuthController (/api/auth) & MemberAuthController       │
│  - Mail: SMTP Gmail (pinjaminperpus@gmail.com) via Laravel Mail             │
│  - Push: Firebase Cloud Messaging (FCM) HTTP v1                             │
│  - Payment: Midtrans Snap & Webhook                                         │
└──────────────────────────────────────┬──────────────────────────────────────┘
                                       │ MySQL 8.x
                                       ▼
┌─────────────────────────────────────────────────────────────────────────────┐
│                              DATABASE SCHEMAS                               │
│  users | members | guests | admins | personal_access_tokens | password_...  │
└─────────────────────────────────────────────────────────────────────────────┘
```

### 2.2 Kondisi Branch `feature/perubahan-kompleks-user`
Pada branch ini telah dimulai upaya migrasi menuju central auth:
- Migration `2026_09_08_000001_update_users_table_for_central_auth.php`: Menambahkan `google_id`, kolom `status` (`active`, `suspended`, `blocked`), dan `role` default `guest` pada tabel `users`.
- Migration `2026_09_08_000002_create_guests_table.php` & `000003_create_admins_table.php`: Menyiapkan profil domain 1:1.
- Migration `2026_09_08_000004_migrate_members_and_staff_to_users.php`: Relasi `user_id` ditambahkan ke tabel `members`.

---

## 3. Current Authentication Audit

| Komponen | Status Saat Ini | Masalah / Kesenjangan | Tingkat Urgensi |
| :--- | :--- | :--- | :--- |
| **Registrasi User** | `MemberAuthController@register` | Mencampur registrasi user dengan domain member (meminta `address`, `type`, `phone`, `identity_card` langsung membuat baris di tabel `members`). | **CRITICAL** |
| **Login Dualisme** | `/api/auth/login` vs `/api/member/login` | Terdapat dua controller berbeda (`AuthController` dan `MemberAuthController`) yang menduplikasi logika login dengan format response tidak seragam. | **HIGH** |
| **Email Verification** | Kolom `email_verified_at` ada di `users` | Tidak ada pengecekan verifikasi email saat login; tidak ada flow aktivasi; user yang belum verified langsung bisa akses data. | **CRITICAL** |
| **Sistem OTP** | **Belum Ada** | Tidak ada tabel/layanan OTP di backend; tidak ada mekanisme generate, hash, expiry, dan validasi kode. | **BLOCKER** |
| **Google Auth Backend** | `MemberAuthController@googleAuth` | Menggunakan HTTP request mentah ke `https://oauth2.googleapis.com/tokeninfo`. Berpotensi kena rate limit Google, latensi jaringan ganda, dan kegagalan timeout. Library `google/auth` sudah ada di `composer.json` namun belum dimanfaatkan. | **HIGH** |
| **Google Linking** | Query `where('google_id')->orWhere('email')` | Auto-linking tanpa verifikasi status email existing; celah account takeover bila akun lokal belum diverifikasi. | **HIGH** |
| **Password Reset** | **Belum Ada** | Endpoint `/forgot-password` dan `/reset-password` belum ada sama sekali di `routes/api.php`. | **HIGH** |
| **Token Lifecycle** | `$user->tokens()->delete()` | Login di satu perangkat menghapus semua token aktif di perangkat lain (tidak mendukung multi-device session yang sehat). | **MEDIUM** |
| **Android Storage** | `AuthPreferences.kt` via DataStore | Token disimpan plaintext dalam file proto DataStore tanpa lapisan hardware-backed cryptography (Keystore / EncryptedSharedPreferences). | **HIGH** |
| **Android Auth State** | Flow Boolean `isAuthenticated` | Tidak ada state untuk `EmailVerificationRequired` atau `PasswordReset`; layar login langsung stuck jika email belum diverifikasi. | **HIGH** |
| **Brute Force Defense** | Tidak ada throttling khusus auth | Endpoint login, register, dan Google tidak diproteksi rate limiter granular. Rentan brute-force dan resource exhaustion. | **HIGH** |

---

## 4. Problems Found & Architectural Gaps

### 4.1 Pencampuran Tanggung Jawab (God Registration)
Pada `MemberAuthController@register`:
```php
$requestedAsMember = filled($request->type) && filled($request->phone) && filled($request->address);
$accountType = $requestedAsMember ? 'member' : 'guest';
// Langsung insert ke 'users', 'members', dan 'guests' sekaligus!
```
**Dampak:** 
- Alur pendaftaran mobile menjadi rumit (banyak field yang harus diisi di awal).
- Data keanggotaan terbuat bahkan sebelum pengguna membuktikan kepemilikan email.
- Melanggar Single Responsibility Principle (SRP).

### 4.2 Celah Google ID Token Verification via Remote HTTP
```php
$googleResponse = Http::timeout(10)->get('https://oauth2.googleapis.com/tokeninfo', [
    'id_token' => $request->id_token,
]);
```
**Dampak:**
- Membebani latensi server (round-trip HTTP ke Google setiap kali login).
- Bergantung pada ketersediaan endpoint public tokeninfo Google yang memiliki rate limit ketat per IP.
- Library `google/auth: ^1.50` sudah terinstall, yang semestinya digunakan untuk verifikasi kriptografis JWT offline dengan caching public certificate keys.

### 4.3 Ketiadaan OTP dan Verification Gatekeeper
Saat pengguna mendaftar, akun langsung berstatus `active` tanpa verifikasi email. Pengguna bodong (fake email) atau typo email dapat memenuhi database tanpa konsekuensi.

### 4.4 Invalidation Token yang Terlalu Agresif
```php
$user->tokens()->delete();
$token = $user->createToken('member-token')->plainTextToken;
```
Jika pengguna membuka aplikasi di HP dan tablet, login di tablet langsung mengeluarkan (kick) sesi di HP. Seharusnya penghapusan massal token hanya terjadi saat **Reset Password** atau logout all sessions.

---

## 5. Target Authentication Architecture

### 5.1 Diagram Arsitektur Target

```text
┌─────────────────────────────────────────────────────────────────────────────────┐
│                                AUTHENTICATION LAYER                             │
└─────────────────────────────────────────────────────────────────────────────────┘
                                         │
        ┌────────────────────────────────┴────────────────────────────────┐
        ▼                                                                 ▼
┌───────────────────────────────┐                       ┌────────────────────────────────┐
│      LOCAL CREDENTIALS        │                       │        FEDERATED IDENTITY      │
│  - Email (RFC-compliant)      │                       │  - Google Sign-In              │
│  - Password (Bcrypt/Argon2id) │                       │  - ID Token (RS256 JWT)        │
│  - Email Verification (OTP)   │                       │  - Cryptographic Verification  │
│  - Password Reset (OTP)       │                       │  - Account Auto-Linking Gate   │
└───────────────┬───────────────┘                       └────────────────┬───────────────┘
                │                                                        │
                └────────────────────────┬───────────────────────────────┘
                                         ▼
┌─────────────────────────────────────────────────────────────────────────────────┐
│                             CENTRAL USER ENTITY (users)                         │
│  - id: bigint unsigned                                                          │
│  - name: string                                                                 │
│  - email: string (unique, lowercase)                                            │
│  - password: string (nullable)                                                  │
│  - google_id: string (nullable, unique)                                         │
│  - photo: string (nullable)                                                     │
│  - role: enum('guest', 'member', 'petugas', 'admin')                            │
│  - status: enum('active', 'suspended', 'blocked')                               │
│  - email_verified_at: timestamp (nullable)                                      │
└────────────────────────────────────────┬────────────────────────────────────────┘
                                         │
                    ┌────────────────────┴────────────────────┐
                    ▼ (1:0..1)                                ▼ (1:0..1)
┌──────────────────────────────────────┐  ┌──────────────────────────────────────┐
│       GUEST PROFILE (guests)         │  │      MEMBER PROFILE (members)        │
│  - user_id                           │  │  - user_id                           │
│  - registered_at                     │  │  - member_id (e.g. M001)             │
│  - notes                             │  │  - type (Siswa/Mahasiswa/Umum)       │
│  (Pengguna terdaftar biasa)          │  │  - address, identity_card, fines     │
│                                      │  │  (Hanya jika mengajukan & disetujui) │
└──────────────────────────────────────┘  └──────────────────────────────────────┘
```

### 5.2 Keputusan Desain Entitas `users`
1. **`password` Nullable**: Diizinkan `null` untuk akun yang murni mendaftar via Google Sign-In. Hal ini lebih higienis daripada menyimpan string random 40 karakter palsu yang tidak diketahui pengguna.
2. **`google_id` Nullable & Unique**: Diisi sub-ID Google (21 digit numerik).
3. **`email` Normalization**: Disimpan selalu dalam huruf kecil (`strtolower(trim($email))`) untuk mencegah duplikasi kasus `User@gmail.com` vs `user@gmail.com`.
4. **`photo`**: Menyimpan URL avatar (Google Picture atau upload lokal).

---

## 6. Database Changes

### 6.1 Tabel `users` (Penyesuaian Struktur)
Modifikasi kolom via migration revisi/penyempurnaan:
```php
Schema::table('users', function (Blueprint $table) {
    // Memastikan password nullable untuk Google Sign-In
    $table->string('password')->nullable()->change();
    // Memastikan email berindeks dan case-insensitive collation
    $table->string('email')->change();
});
```

### 6.2 Tabel Baru: `otp_codes`
Tabel tunggal terdedikasi untuk menangani semua jenis OTP aplikasi (Email Verification & Password Reset):

```sql
CREATE TABLE `otp_codes` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` BIGINT UNSIGNED NULL,
  `email` VARCHAR(255) NOT NULL,
  `otp_hash` VARCHAR(64) NOT NULL COMMENT 'HMAC-SHA256 hash of 6-digit OTP',
  `purpose` ENUM('email_verification', 'password_reset') NOT NULL,
  `attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  `max_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 5,
  `resend_available_at` TIMESTAMP NOT NULL COMMENT 'Cooldown timer 60s',
  `expires_at` TIMESTAMP NOT NULL COMMENT 'Valid 5 minutes',
  `verified_at` TIMESTAMP NULL DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  INDEX `idx_otp_email_purpose` (`email`, `purpose`),
  INDEX `idx_otp_user_purpose` (`user_id`, `purpose`),
  INDEX `idx_otp_expires_at` (`expires_at`),
  CONSTRAINT `fk_otp_user_id` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Alasan Memilih Tabel `otp_codes` dibanding `password_reset_tokens` bawaan:**
1. Mendukung tipe data OTP numerik (bukan random token URL).
2. Membawa metadata keamanan terstruktur: `attempts`, `resend_available_at`, `expires_at`, `verified_at`.
3. Membedakan konteks penggunaan (`purpose`) agar OTP verifikasi email tidak bisa dipakai mereset password.
4. Terintegrasi langsung dengan foreign key `user_id` dengan cascade delete.

### 6.3 Tabel `password_reset_tokens` (Laravel Default)
Tetap dipertahankan untuk menyimpan temporary *single-use exchange token* setelah OTP reset password berhasil diverifikasi sebelum kata sandi baru disubmit.

---

## 7. Register Flow (Email + Password)

### 7.1 Sequence Diagram Registrasi

```mermaid
sequenceDiagram
    autonumber
    actor User as Pengguna Android
    participant App as Android UI/ViewModel
    participant API as Laravel Auth API
    participant DB as MySQL Database
    participant Mail as Gmail SMTP Service

    User->>App: Input Name, Email, Password, Confirmation
    App->>App: Validasi input lokal (min 8 char, match confirmation)
    App->>API: POST /api/auth/register {name, email, password, password_confirmation}
    API->>API: Validasi Request, Normalisasi Email (lowercase)
    API->>DB: Cek keberadaan email di users
    alt Email sudah terdaftar & email_verified_at != null
        API-->>App: 422 Unprocessable Entity (Email sudah terdaftar)
        App-->>User: Tampilkan pesan error "Email sudah terdaftar"
    else Email belum terdaftar
        API->>DB: INSERT INTO users (role='guest', status='active', email_verified_at=NULL)
        API->>DB: Invalidate previous OTP for this email
        API->>API: Generate 6-digit cryptographically secure OTP
        API->>DB: INSERT INTO otp_codes (purpose='email_verification', expires_at=+5m)
        API->>Mail: Queue/Kirim EmailVerificationOtpMail
        API-->>App: 201 Created {success: true, message: "OTP terkirim", email: "s***a@gmail.com"}
        App->>User: Navigasi ke VerifyEmailScreen (Countdown 60s)
    else Email terdaftar tapi email_verified_at == null (Pending re-register)
        API->>DB: UPDATE users SET name=..., password=... WHERE email=...
        API->>DB: Invalidate previous OTP
        API->>API: Generate fresh OTP
        API->>DB: INSERT INTO otp_codes
        API->>Mail: Queue/Kirim EmailVerificationOtpMail
        API-->>App: 200 OK {success: true, message: "Akun belum aktif. Kode OTP baru telah dikirim", email: "s***a@gmail.com"}
        App->>User: Navigasi ke VerifyEmailScreen
    end
```

### 7.2 Aturan Validasi Registrasi Backend
```php
[
    'name' => ['required', 'string', 'min:2', 'max:255'],
    'email' => ['required', 'string', 'email:rfc,dns', 'max:255'],
    'password' => [
        'required',
        'string',
        'min:8',
        'max:64',
        'confirmed',
        \Illuminate\Validation\Rules\Password::min(8)
            ->letters()
            ->numbers()
    ],
]
```

---

## 8. Email Verification Flow

### 8.1 Sequence Diagram Verifikasi Email

```mermaid
sequenceDiagram
    autonumber
    actor User as Pengguna Android
    participant App as Android UI/ViewModel
    participant API as Laravel Auth API
    participant DB as MySQL Database

    User->>App: Masukkan 6 Digit Kode OTP
    App->>API: POST /api/auth/verify-email {email, otp}
    API->>API: Normalisasi email, Hash input OTP (HMAC-SHA256)
    API->>DB: Query otp_codes WHERE email=? AND purpose='email_verification' AND verified_at IS NULL
    alt OTP Tidak Ditemukan atau Expired (now > expires_at)
        API-->>App: 422 Unprocessable Entity ("Kode OTP telah kedaluwarsa")
        App-->>User: Tampilkan error & tawarkan tombol "Kirim Ulang"
    else Attempts >= 5
        API->>DB: Invalidate OTP (expires_at = now())
        API-->>App: 429 Too Many Requests ("Terlalu banyak percobaan salah. Minta kode baru.")
        App-->>User: Kunci input, wajib kirim ulang
    else Hash OTP Tidak Cocok
        API->>DB: UPDATE otp_codes SET attempts = attempts + 1
        API-->>App: 422 Unprocessable Entity ("Kode OTP salah. Sisa percobaan: X")
        App-->>User: Tampilkan error sisa percobaan
    else OTP Valid
        API->>DB: UPDATE otp_codes SET verified_at = now()
        API->>DB: UPDATE users SET email_verified_at = now()
        API->>DB: Pastikan record guests terbuat untuk role guest
        API->>API: Issue Sanctum Token ($user->createToken('android-app'))
        API-->>App: 200 OK {success: true, token: "...", user: {...}}
        App->>App: Simpan token di Encrypted Storage
        App->>User: Navigasi ke HomeScreen (Clear Backstack)
    end
```

---

## 9. OTP Architecture & Security

### 9.1 Mekanisme Kriptografi OTP
- **Pembangkitan Angka Acak**:
  ```php
  $otp = (string) random_int(100000, 999999);
  ```
  Menggunakan CSPRNG bawaan PHP kernel (`random_int`), terbebas dari bias prediktif pseudo-random.
- **Penyimpanan Hash (Bukan Plaintext)**:
  ```php
  $otpHash = hash_hmac('sha256', $otp, config('app.key'));
  ```
  Keuntungan: Jika database bocor, penyerang tidak dapat membaca kode OTP yang sedang aktif. Dibandingkan `bcrypt`, `hash_hmac` menghemat CPU server saat verifikasi kode berulang dan kebal timing attacks melalui `hash_equals()`.

### 9.2 Parameter Keamanan OTP
| Parameter | Nilai | Rationale |
| :--- | :--- | :--- |
| **Panjang Kode** | 6 Digit Numerik | Standar industri (1.000.000 kombinasi). |
| **Masa Berlaku** | 5 Menit (300 detik) | Waktu cukup bagi penerima email membaca kode tanpa memperbesar celah eksploitasi. |
| **Batas Percobaan** | Maksimal 5 Kali | Mengurangi probabilitas brute-force 6 digit menjadi $5 / 1.000.000 = 0.0005\%$. |
| **Resend Cooldown** | 60 Detik | Mencegah spam SMTP dan flooding request. |
| **Batas Resend Harian** | Maksimal 10 per email/24h | Mencegah harassment dan biaya kuota email. |
| **Purpose Binding** | Explicit Context | OTP berlabel `email_verification` tidak bisa dieksekusi di endpoint `password_reset`. |

---

## 10. Login Flow (Email + Password)

### 10.1 Alur dan Penanganan Status Akun

```text
Pengguna Submit (Email, Password)
       │
       ▼
Rate Limiting (5 percobaan per menit per IP+Email)
       │
       ▼
Cari User berdasarkan Email (lowercase)
       │
       ├── Tidak ditemukan / Password salah ────► Return 401 "Email atau password salah"
       │                                          (Pesan seragam: anti-enumeration)
       ▼
Periksa Status Akun:
       ├── status == 'blocked'   ───────────────► Return 403 "Akun diblokir oleh admin"
       ├── status == 'suspended' ───────────────► Return 403 "Akun dinonaktifkan sementara"
       ▼
Periksa Verifikasi Email:
       ├── email_verified_at == NULL ───────────► Generate fresh OTP & Return 403:
       │                                          {
       │                                            "success": false,
       │                                            "email_verified": false,
       │                                            "message": "Email Anda belum diverifikasi.",
       │                                            "data": { "email": "s***a@gmail.com" }
       │                                          }
       │                                          (Android langsung arahkan ke VerifyEmailScreen)
       ▼
Kredensial & Status Valid:
       │
       ├─► Buat token Sanctum baru (nama: 'android-device-{timestamp}')
       ├─► Return 200 OK dengan Token, User Data, dan Member Profile (bila aktif)
       └─► Android menyimpan token secara aman dan mengarahkan ke Home
```

---

## 11. Forgot Password Flow

```mermaid
sequenceDiagram
    autonumber
    actor User as Pengguna Android
    participant App as Android UI
    participant API as Laravel Auth API
    participant DB as MySQL Database
    participant Mail as Gmail SMTP

    User->>App: Input Email pada ForgotPasswordScreen
    App->>API: POST /api/auth/forgot-password {email}
    API->>API: Rate limiter check (3 req per 15 min per IP/Email)
    API->>DB: Cari user WHERE email=?
    alt User Tidak Ditemukan
        API-->>App: 200 OK {success: true, message: "Jika email terdaftar, kode telah dikirim."}
        Note over API,App: Anti-Enumeration: Status response tetap 200 sukses
    else User Ditemukan
        API->>DB: Invalidate OTP reset password sebelumnya
        API->>API: Generate 6-digit OTP
        API->>DB: INSERT INTO otp_codes (purpose='password_reset', expires_at=+5m)
        API->>Mail: Queue PasswordResetOtpMail
        API-->>App: 200 OK {success: true, message: "Kode reset password telah dikirim", email: "s***a@gmail.com"}
    end
    App->>User: Navigasi ke VerifyResetOtpScreen
```

---

## 12. Reset Password Flow

```mermaid
sequenceDiagram
    autonumber
    actor User as Pengguna Android
    participant App as Android UI
    participant API as Laravel Auth API
    participant DB as MySQL Database

    User->>App: Masukkan 6 Digit OTP di VerifyResetOtpScreen
    App->>API: POST /api/auth/verify-reset-otp {email, otp}
    API->>DB: Validasi OTP (purpose='password_reset', attempts < 5)
    alt OTP Valid
        API->>DB: Mark OTP verified_at = now()
        API->>API: Generate cryptographically secure Reset Token ($resetToken)
        API->>DB: Simpan hash reset token di password_reset_tokens (expires 15 menit)
        API-->>App: 200 OK {success: true, reset_token: "$resetToken"}
        App->>User: Navigasi ke ResetPasswordScreen membawa reset_token
    else OTP Salah / Expired
        API-->>App: 422 Unprocessable Entity ("Kode OTP tidak valid")
    end

    User->>App: Input Password Baru & Konfirmasi
    App->>API: POST /api/auth/reset-password {email, reset_token, password, password_confirmation}
    API->>DB: Validasi reset_token di password_reset_tokens
    API->>DB: UPDATE users SET password = Hash::make($password)
    API->>DB: DELETE FROM personal_access_tokens WHERE tokenable_id = user.id
    Note over API,DB: Sesi di SEMUA perangkat langsung gugur (Invalidated)!
    API->>DB: Hapus reset_token yang telah dipakai
    API-->>App: 200 OK {success: true, message: "Password berhasil diperbarui. Silakan login kembali."}
    App->>User: Tampilkan dialog sukses -> Pindah ke LoginScreen
```

---

## 13. Google Authentication Flow

### 13.1 Offline Cryptographic ID Token Verification

```mermaid
sequenceDiagram
    autonumber
    actor User as Pengguna Android
    participant App as Android Play Services Auth
    participant API as Laravel Backend
    participant KeyCache as Google Public Key Cache
    participant DB as MySQL Database

    User->>App: Tap "Lanjut dengan Google"
    App->>App: Request GoogleSignInClient (webClientId)
    App->>App: Dapatkan Google ID Token (JWT RS256)
    App->>API: POST /api/auth/google {id_token: "..."}
    API->>API: Inisialisasi Google\Auth\AccessToken
    API->>KeyCache: Ambil Google Public Certs (cached via Cache::remember)
    API->>API: Verifikasi Signature RS256, Audience == GOOGLE_CLIENT_ID, Exp > now()
    alt Token Invalid / Expired / Audience Mismatch
        API-->>App: 401 Unauthorized ("Kredensial Google tidak valid")
    else Token Valid & Cryptographically Verified
        API->>API: Ekstrak Klaim: sub, email, email_verified, name, picture
        alt email_verified != true
            API-->>App: 422 Unprocessable Entity ("Email Google belum terverifikasi")
        else
            API->>DB: Jalankan Prosedur Account Linking (Section 14)
            API->>DB: Issue Sanctum Token
            API-->>App: 200 OK {success: true, token: "...", user: {...}}
            App->>User: Navigasi ke Dashboard
        end
    end
```

---

## 14. Google Account Linking Matrix

| Skenario | Kondisi Database | Aksi Backend | Status Keamanan |
| :--- | :--- | :--- | :--- |
| **Case A** | Belum ada `google_id`, akun dibuat via Email & **Sudah Verified** (`email_verified_at != null`). | Link `google_id = sub`, update avatar jika kosong. Terbitkan token. | **AMAN**: Kepemilikan email telah dibuktikan oleh user dan divalidasi oleh Google. |
| **Case B** | Belum ada `google_id`, akun terdaftar via Email tapi **Belum Verified** (`email_verified_at == null`). | Otomatis set `email_verified_at = now()`, link `google_id = sub`. Terbitkan token. | **AMAN**: Google membuktikan kepemilikan email secara resmi, sehingga status pending diangkat. |
| **Case C** | Akun murni Google (`password == null`), user ingin login Google lagi. | Match `google_id == sub`. Update profile name/picture jika ada perubahan. Terbitkan token. | **AMAN**: Identitas langsung cocok. |
| **Case D** | Akun murni Google (`password == null`), user ingin set kata sandi lokal. | Endpoint `POST /api/auth/set-password` (memerlukan auth token aktif). Simpan `password = Hash::make()`. | **AMAN**: Akun kini bisa login via Google MAUPUN Email+Password. |
| **Case E** | Google Email berbeda dengan akun email lokal. | Akun diperlakukan sebagai user terpisah. | **AMAN**: Tidak ada benturan data. |
| **Case F** | `google_id` dari token sudah tertaut ke User A, tapi email di token adalah User B. | Tolak dengan 409 Conflict ("Kredensial Google tertaut pada akun lain"). | **ANTI-TAKEOVER**: Mencegah hijacking akun. |

---

## 15. Token & Session Strategy

### 15.1 Sanctum Token Policy
1. **Penerbitan Token Granular**:
   ```php
   $deviceName = $request->header('X-Device-Name', $request->userAgent() ?? 'Android');
   $token = $user->createToken("pinjamin-{$deviceName}", ['*'])->plainTextToken;
   ```
2. **Device Limits**: Batasi maksimal 5 sesi aktif per user. Jika melebihi 5, hapus token terlama (`orderBy('created_at', 'asc')->first()->delete()`).
3. **Logout Tunggal**:
   ```php
   $request->user()->currentAccessToken()->delete();
   ```
   Hanya menghapus token perangkat yang sedang aktif.
4. **Logout Semua Perangkat**:
   ```php
   $request->user()->tokens()->delete();
   ```
   Dijalankan otomatis saat reset password atau opsi manual di pengaturan akun.

### 15.2 Android Secure Storage Strategy
- **Masalah Saat Ini**: `AuthPreferences.kt` menyimpan `auth_token` di DataStore standar (plaintext XML/Proto).
- **Rekomendasi Arsitektur Android**:
  Gunakan **`EncryptedSharedPreferences`** dari library `androidx.security:security-crypto:1.1.0-alpha06`:
  - Enkripsi Key: AES-256 SIV via Android Keystore Master Key.
  - Enkripsi Value: AES-256 GCM.
  - DataStore tetap dapat dipakai untuk preferensi UI non-sensitif (misal tema/cache nama), namun token autentikasi disimpan di storage terenkripsi hardware.

---

## 16. Backend API Design

Seluruh endpoint autentikasi dipusatkan pada prefix `/api/auth/`:

| HTTP Method | URI Endpoint | Handler Controller | Keterangan |
| :--- | :--- | :--- | :--- |
| `POST` | `/api/auth/register` | `Api\AuthController@register` | Registrasi nama, email, password. Mengirimkan OTP verifikasi email. |
| `POST` | `/api/auth/verify-email` | `Api\AuthController@verifyEmail` | Memverifikasi OTP email. Mengembalikan token autentikasi. |
| `POST` | `/api/auth/resend-verification` | `Api\AuthController@resendVerificationOtp`| Kirim ulang OTP verifikasi (cooldown 60s). |
| `POST` | `/api/auth/login` | `Api\AuthController@login` | Login email + password. Cek status aktif & verified. |
| `POST` | `/api/auth/google` | `Api\AuthController@googleAuth` | Login & registrasi via Google ID Token. |
| `POST` | `/api/auth/forgot-password` | `Api\AuthController@forgotPassword` | Minta OTP untuk reset password. |
| `POST` | `/api/auth/verify-reset-otp`| `Api\AuthController@verifyResetOtp` | Verifikasi OTP reset password. Menghasilkan reset token. |
| `POST` | `/api/auth/reset-password` | `Api\AuthController@resetPassword` | Eksekusi update password baru dengan reset token. |
| `POST` | `/api/auth/logout` | `Api\AuthController@logout` | Revoke current access token (auth:sanctum). |
| `GET`  | `/api/auth/me` | `Api\AuthController@me` | Ambil data profil user aktif (auth:sanctum). |
| `POST` | `/api/auth/set-password` | `Api\AuthController@setPassword` | Tambah password untuk user Google-only (auth:sanctum). |

### Backward Compatibility Alias:
Untuk memastikan frontend Web Staff dan endpoint legacy tidak rusak:
- `/api/member/login` $\rightarrow$ Redirect / Forward ke `AuthController@login`
- `/api/member/google` $\rightarrow$ Redirect / Forward ke `AuthController@googleAuth`
- `/api/staff/login` $\rightarrow$ Tetap memanggil `AuthController@login`

---

## 17. Android Architecture & State Management

### 17.1 ViewModel State Machine (`AuthViewModel`)
```kotlin
sealed interface AuthState {
    data object Idle : AuthState
    data object Loading : AuthState
    data object Unauthenticated : AuthState
    data class VerificationRequired(val email: String, val maskedEmail: String) : AuthState
    data class Authenticated(val user: UserData) : AuthState
    data class Error(val message: String) : AuthState
}
```

### 17.2 Repository Pattern (`AuthRepository`)
```text
┌─────────────────────────────────────────────────────────────┐
│                        AuthViewModel                        │
└──────────────────────────────┬──────────────────────────────┘
                               │
                               ▼
┌─────────────────────────────────────────────────────────────┐
│                        AuthRepository                       │
├──────────────────────────────┬──────────────────────────────┤
│  - Remote Data Source        │  - Local Encrypted Storage   │
│    (Retrofit ApiService)     │    (EncryptedAuthStorage)    │
└──────────────────────────────┴──────────────────────────────┘
```

---

## 18. Android Navigation Flow

```text
               ┌───────────────────────┐
               │     SplashScreen      │
               └───────────┬───────────┘
                           │ Check Stored Token & Verify (/api/auth/me)
             ┌─────────────┴─────────────┐
             ▼                           ▼
      [Token Valid]               [Token Invalid / Null]
             │                           │
             ▼                           ▼
     ┌───────────────┐           ┌───────────────┐
     │  HomeScreen   │◄────┐     │  LoginScreen  │
     └───────────────┘     │     └───────┬───────┘
                           │             │
              ┌────────────┼─────────────┼─────────────┐
              │            │             │             │
              ▼            │             ▼             ▼
       [Google Login]      │     ┌──────────────┐ ┌──────────────────────┐
              │            │     │RegisterScreen│ │ ForgotPasswordScreen │
              │            │     └───────┬──────┘ └──────────┬───────────┘
              │            │             │                   │
              │            │             ▼                   ▼
              │            │     ┌──────────────┐ ┌──────────────────────┐
              │            │     │ VerifyEmail  │ │  VerifyResetOtp      │
              │            │     └───────┬──────┘ └──────────┬───────────┘
              │            │             │                   │
              │            └─────────────┘                   ▼
              │                     (Auto-Login)  ┌──────────────────────┐
              │                                   │  ResetPasswordScreen │
              │                                   └──────────┬───────────┘
              │                                              │ (Success)
              └──────────────────────────────────────────────┴─────► [Ke LoginScreen]
```

**Aturan Backstack PopUpTo:**
1. Dari `SplashScreen` ke `HomeScreen` atau `LoginScreen`: `popUpTo(0) { inclusive = true }`.
2. Dari `VerifyEmailScreen` setelah sukses: `popUpTo(Screen.Login.route) { inclusive = true }` lalu masuk `HomeScreen`.
3. Dari `ResetPasswordScreen` setelah sukses: `popUpTo(Screen.Login.route) { inclusive = false }` mengembalikan ke Login.

---

## 19. UI/UX Specification

### 19.1 Design System Tokens (Konsisten dengan Existing App)
- **Primary Color**: `#307E32` (Forest Library Green)
- **Primary Dark**: `#1B5E20`
- **Primary Container**: `#B8E6B9`
- **Background Light**: `#F7FAF0`
- **Surface Light**: `#FFFFFF`
- **Error**: `#D32F2F`
- **Success**: `#38B438`
- **Text Main**: `#2C3033`
- **Text Muted**: `#636669`

### 19.2 Spesifikasi Detail Tiap Layar

#### A. Login Screen
- Header: Logo PinjamIn Perpus (Drawable), Salam "Selamat Datang 👋", Subtitle "Masuk untuk melanjutkan ke PinjamIn Perpus".
- Field: Email (Leading icon Email, keyboard type Email), Password (Trailing toggle eye visibility).
- Actions: Tombol "Masuk" (Loading state disable), link "Lupa Password?".
- Divider: "──────── atau ────────".
- Social Button: "Masuk dengan Google" (Google Logo, elevated white/outline).
- Footer: "Belum punya akun? Daftar".

#### B. Register Screen
- Header: Back button, Title "Buat Akun", Subtitle "Daftar cepat untuk mulai akses perpustakaan".
- Field Sederhana (Hanya Akun!):
  1. Nama Lengkap
  2. Email
  3. Password (helper text: min 8 karakter, kombinasi huruf & angka)
  4. Konfirmasi Password (real-time match error helper)
- Action: Tombol "Daftar", tombol Google Sign-In, link "Sudah punya akun? Masuk".

#### C. Verify Email Screen
- Ilustrasi: Icon Mail Verification dalam lingkaran warna `Primary.copy(alpha = 0.1f)`.
- Label: "Verifikasi Email", teks "Kami telah mengirimkan 6 digit kode OTP ke: **s***a@gmail.com**".
- Komponen OTP: 6 kotak input terpisah (Pin Input Field):
  - Auto-focus kotak pertama saat layar terbuka.
  - Auto-advance ke kotak berikutnya saat 1 digit diketik.
  - Backspace otomatis memundurkan fokus ke kotak sebelumnya.
  - Mendukung paste 6-digit langsung dari clipboard.
  - Auto-submit begitu digit ke-6 terisi.
- Timer: "Kirim ulang kode dalam 00:59" (Countdown dinamis). Tombol resend aktif saat 00:00.
- Link Bawah: "Salah alamat email? Ubah email" (Kembali ke register).

#### D. Forgot Password Screen
- Teks deskriptif: "Masukkan email yang terdaftar untuk menerima instruksi pemulihan kata sandi".
- Input: Email field.
- Tombol: "Kirim Kode OTP" (dengan status loading).

#### E. Verify Reset OTP Screen & Reset Password Screen
- Input OTP 6 digit khusus reset password.
- Layar Password Baru: Input "Password Baru" dan "Ulangi Password Baru" dengan indikator kekuatan kata sandi.

---

## 20. Email Template Design

Email authentication dikembangkan dengan responsive table-based HTML, inline CSS, kompatibel dengan Gmail Android/iOS, Apple Mail, dan Outlook.

### 20.1 Template 1: Verifikasi Email (`verify-email.blade.php`)
```html
<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Verifikasi Email - PinjamIn Perpus</title>
</head>
<body style="margin:0;padding:0;background-color:#F7FAF0;font-family:'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#2C3033;">
  <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#F7FAF0;padding:32px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:540px;background-color:#FFFFFF;border-radius:16px;overflow:hidden;box-shadow:0 4px 12px rgba(0,0,0,0.05);border:1px solid #DEE3DE;">
          <!-- Header Branding -->
          <tr>
            <td style="padding:28px 32px;background:linear-gradient(135deg, #1B5E20 0%, #307E32 100%);color:#FFFFFF;">
              <h1 style="margin:0;font-size:22px;font-weight:800;letter-spacing:-0.5px;">PinjamIn Perpus</h1>
              <p style="margin:4px 0 0;font-size:13px;opacity:0.9;">Perpustakaan Digital Modern</p>
            </td>
          </tr>
          <!-- Body Content -->
          <tr>
            <td style="padding:32px;">
              <h2 style="margin:0 0 12px;font-size:19px;color:#131613;font-weight:700;">Halo, {{ $name }} 👋</h2>
              <p style="margin:0 0 20px;font-size:14px;line-height:1.6;color:#636669;">
                Terima kasih telah mendaftar di <strong>PinjamIn Perpus</strong>. Masukkan kode verifikasi 6 digit berikut pada aplikasi untuk mengaktifkan akun Anda:
              </p>
              
              <!-- OTP Box -->
              <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin:24px 0;">
                <tr>
                  <td align="center" style="background-color:#F7FAF0;border:2px dashed #307E32;border-radius:12px;padding:18px 24px;">
                    <div style="font-size:34px;font-weight:800;letter-spacing:8px;color:#1B5E20;font-family:Consolas,monospace;">
                      {{ $otp }}
                    </div>
                  </td>
                </tr>
              </table>

              <p style="margin:0 0 8px;font-size:13px;color:#636669;line-height:1.5;">
                ⏱️ Kode di atas berlaku selama <strong>5 menit</strong>.
              </p>
              <p style="margin:0;font-size:12px;color:#9E9E9E;line-height:1.5;">
                Jika Anda tidak merasa mendaftar akun di PinjamIn Perpus, abaikan email ini dengan aman.
              </p>
            </td>
          </tr>
          <!-- Footer -->
          <tr>
            <td style="padding:20px 32px;background-color:#FAFAFA;border-top:1px solid #EEEEEE;font-size:12px;color:#9E9E9E;text-align:center;">
              &copy; {{ date('Y') }} PinjamIn Perpus. Hak Cipta Dilindungi Undang-Undang.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
```

### 20.2 Template 2: Reset Password (`reset-password.blade.php`)
- Menggunakan skema desain identik namun dengan penekanan aspek sekuriti:
- Subjek: `[PENTING] Kode Reset Password Akun PinjamIn Perpus`.
- Pesan peringatan tebal: *"Jangan pernah membagikan kode ini kepada siapapun, termasuk staf perpustakaan. Kode ini berlaku selama 5 menit."*

---

## 21. Security Strategy & Hardening

1. **Password Hashing**: Bcrypt dengan work factor 12 (`BCRYPT_ROUNDS=12` di `.env`).
2. **Account Enumeration Prevention**: Endpoint forgot-password dan login tidak membocorkan keberadaan email spesifik di database.
3. **Timing-Safe Comparison**: Validasi hash OTP menggunakan `hash_equals()` untuk menangkal side-channel timing attack.
4. **Input Sanitization**: Email dinormalisasi menggunakan `strtolower(trim($email))` dan divalidasi dengan `filter_var` RFC compliance.
5. **CORS & Headers Security**: Memastikan header `X-Content-Type-Options: nosniff` dan `X-Frame-Options: DENY`.
6. **Token Protection**: Access token di Android dienkripsi dengan hardware-backed key Keystore.

---

## 22. Rate Limiting & Throttling Rules

Penerapan limiter di `AppServiceProvider` / `bootstrap/app.php`:

| Endpoint Action | Batasan / Throttling | Kunci Identifikasi | Aksi Pelanggaran |
| :--- | :--- | :--- | :--- |
| **Login Attempt** | 5 request / menit | IP + Email | 429 Too Many Requests (Lockout 60 detik) |
| **Register Account** | 3 request / menit | IP Address | 429 Too Many Requests |
| **OTP Verification** | 5 attempt / 5 menit | Email + Purpose | OTP hangus (Invalidate row) |
| **Resend OTP** | 1 request / 60 detik | Email + Purpose | 429 Cooldown belum selesai |
| **Forgot Password** | 3 request / 15 menit| IP + Email | 429 Rate limit exceeded |
| **Google Sign-In** | 10 request / menit | IP Address | 429 Rate limit exceeded |

---

## 23. Edge Cases & Resolusi Sistem

1. **User register tetapi menutup aplikasi sebelum input OTP**:
   *Solusi*: Saat user login nanti, backend mendeteksi `email_verified_at == null`, mengembalikan kode respons khusus `403 Verification Required`, dan mengirim OTP baru. Android menangkap state ini dan otomatis membuka layar `VerifyEmailScreen`.
2. **User meminta OTP berkali-kali secara cepat**:
   *Solusi*: Validasi kolom `resend_available_at`. Jika `now() < resend_available_at`, tolak dengan sisa detik cooldown. Maksimal 10 request per hari.
3. **User register ulang dengan email yang sama tapi belum verifikasi**:
   *Solusi*: Sistem tidak memunculkan error "Email duplicate", melainkan memperbarui nama & password yang baru diinputkan, me-refresh OTP, dan mengarahkan kembali ke verifikasi email.
4. **OTP expired saat sedang diketik**:
   *Solusi*: Backend menolak dengan pesan *"Kode telah kedaluwarsa"*. Layar verifikasi menampilkan tombol aktif "Kirim Kode Baru".
5. **Email OTP masuk terlambat dan user meminta OTP baru**:
   *Solusi*: Saat OTP baru di-generate, baris OTP lama langsung diinaktivasi (`expires_at = now()`). Jika user mengetik OTP lama, sistem menolak.
6. **User reset password lalu mencoba memakai token login lama**:
   *Solusi*: Pada saat eksekusi `resetPassword`, backend memanggil `$user->tokens()->delete()`. Semua token sesi lama di seluruh perangkat seketika invalid.
7. **User mendaftar dengan Google, kemudian ingin login dengan email & password**:
   *Solusi*: User menggunakan fitur "Lupa Password" atau menu "Set Password" di profil. Karena email Google sudah terbukti milik user, proses pengesetan password lokal diizinkan.
8. **Koneksi internet putus setelah registrasi berhasil di server**:
   *Solusi*: Saat koneksi kembali, user cukup login dengan email & password. Sistem akan mengenali akun belum verified dan langsung mengarahkan ke input OTP.
9. **Token kedaluwarsa di tengah penggunaan aplikasi (API 401)**:
   *Solusi*: OkHttp Authenticator / Interceptor di Android menangkap status HTTP 401, menghapus token di storage terenkripsi, dan memicu event `AuthState.Unauthenticated` yang me-reset navigasi kembali ke `LoginScreen`.

---

## 24. Testing Strategy

### 24.1 Backend PHPUnit / Pest Test Matrix
- **`Feature/Auth/RegisterTest.php`**:
  - `test_user_can_register_with_valid_data()`
  - `test_registration_fails_with_duplicate_email()`
  - `test_registration_generates_and_sends_otp_email()`
  - `test_pending_user_re_registration_refreshes_otp()`
- **`Feature/Auth/EmailVerificationTest.php`**:
  - `test_user_can_verify_email_with_valid_otp()`
  - `test_verification_fails_with_invalid_otp()`
  - `test_verification_fails_with_expired_otp()`
  - `test_otp_is_invalidated_after_max_attempts()`
  - `test_resend_otp_respects_cooldown()`
- **`Feature/Auth/LoginTest.php`**:
  - `test_user_can_login_with_correct_credentials()`
  - `test_unverified_user_cannot_login_and_receives_prompt()`
  - `test_blocked_user_cannot_login()`
  - `test_login_is_rate_limited_after_repeated_failures()`
- **`Feature/Auth/PasswordResetTest.php`**:
  - `test_forgot_password_sends_otp()`
  - `test_reset_password_invalidates_all_previous_tokens()`
- **`Feature/Auth/GoogleAuthTest.php`**:
  - `test_google_login_links_existing_verified_account()`
  - `test_google_login_creates_new_guest_user()`

### 24.2 Android Testing Matrix
- **`AuthPreferencesTest`**: Uji enkripsi simpan & baca token.
- **`AuthViewModelTest`**: Uji transisi state dari `Idle` $\rightarrow$ `Loading` $\rightarrow$ `VerificationRequired` $\rightarrow$ `Authenticated`.
- **`NavigationTest`**: Uji backstack popUpTo saat login dan logout.

---

## 25. Migration & Rollback Strategy

1. **Safety First**: Tidak ada operasi drop tabel existing.
2. **Backward Compatibility**: Tabel `members` tetap terhubung dengan `users.id` melalui foreign key `user_id`.
3. **Data Preservation**: Data member dan riwayat peminjaman lama tetap utuh. Akun yang belum memiliki central `users` akan dimigrasikan dengan role yang sesuai.
4. **Rollback Plan**:
   - Jika terjadi kendala saat migrasi, script down migration akan mencabut tabel `otp_codes` dan mengembalikan skema nullable tanpa menghilangkan data riwayat buku/peminjaman.

---

## 26. Implementation Phases (Tahapan Eksekusi)

```text
PHASE 1: Database & Model Preparation
├── Buat migration tabel otp_codes
├── Modifikasi kolom password pada users agar nullable
├── Update model User & buat model OtpCode
└── Unit test model & migration

PHASE 2: OTP Service & Email Engine
├── Buat service OtpService (generate, hash, verify, rate limit)
├── Buat Mailable EmailVerificationOtpMail & PasswordResetOtpMail
├── Buat Blade view responsif untuk kedua email
└── Test pengiriman email via Gmail SMTP

PHASE 3: Backend Central Auth Controller (Register & Verification)
├── Implementasi AuthController@register (hanya User entity)
├── Implementasi AuthController@verifyEmail
├── Implementasi AuthController@resendVerificationOtp
└── Integrasi rate limiter

PHASE 4: Backend Login, Logout & Session Management
├── Implementasi AuthController@login (dengan verifikasi email gate)
├── Implementasi AuthController@logout & AuthController@me
└── Multi-device token management

PHASE 5: Backend Forgot & Reset Password
├── Implementasi AuthController@forgotPassword
├── Implementasi AuthController@verifyResetOtp
├── Implementasi AuthController@resetPassword (global token invalidation)
└── Security test

PHASE 6: Cryptographic Google Authentication
├── Implementasi GoogleAuthService memanfaatkan Google\Auth\AccessToken
├── Verifikasi JWT ID token offline dengan Google Public Keys
├── Logika Account Linking aman
└── Test Google auth endpoint

PHASE 7: Android Secure Storage & Data Layer
├── Tambahkan androidx.security:security-crypto
├── Buat EncryptedAuthStorage menggantikan/melengkapi DataStore plaintext
├── Update ApiService & AuthRepository dengan endpoint baru
└── Interceptor penanganan HTTP 401

PHASE 8: Android UI/UX & Navigation
├── Buat VerifyEmailScreen (6-digit Pin Input & Countdown)
├── Buat ForgotPasswordScreen, VerifyResetOtpScreen, ResetPasswordScreen
├── Sederhanakan RegisterScreen (hanya nama, email, password)
├── Perbarui LoginScreen (error handling & visual polish)
└── Konfigurasi Navigation.kt (Backstack popUpTo)

PHASE 9: Quality Gate, Verification & Testing
├── Jalankan PHPUnit test suite backend
├── Manual end-to-end testing registrasi, verifikasi, login, Google, reset password
└── Dokumentasi panduan operasional
```

---

## 27. Expected File Changes & Creations

### Backend Files to CREATE:
1. `database/migrations/2026_09_15_000001_create_otp_codes_table.php`
2. `database/migrations/2026_09_15_000002_make_password_nullable_in_users_table.php`
3. `app/Models/OtpCode.php`
4. `app/Services/OtpService.php`
5. `app/Services/GoogleTokenVerifier.php`
6. `app/Mail/EmailVerificationOtpMail.php`
7. `app/Mail/PasswordResetOtpMail.php`
8. `resources/views/emails/auth/verify-email.blade.php`
9. `resources/views/emails/auth/reset-password.blade.php`
10. `tests/Feature/AuthTest.php`

### Backend Files to MODIFY:
1. `app/Models/User.php` (tambahkan relasi otpCodes, scopes)
2. `app/Http/Controllers/Api/AuthController.php` (pusatkan seluruh alur login, register, otp, google, reset password)
3. `routes/api.php` (harmonisasikan rute `/auth/*`)
4. `app/Providers/AppServiceProvider.php` (daftarkan rate limiter)

### Android Files to CREATE:
1. `ui/screens/auth/VerifyEmailScreen.kt`
2. `ui/screens/auth/ForgotPasswordScreen.kt`
3. `ui/screens/auth/ResetPasswordScreen.kt`
4. `data/local/EncryptedAuthStorage.kt`

### Android Files to MODIFY:
1. `data/remote/ApiService.kt` (tambahkan endpoint OTP & reset password)
2. `data/remote/response/ApiResponse.kt` (request & response body baru)
3. `data/repository/AuthRepository.kt` (delegasi ke API baru & Encrypted Storage)
4. `ui/viewmodel/AuthViewModel.kt` (implementasi state machine baru)
5. `ui/navigation/Navigation.kt` (tambahkan rute Screen baru & popUpTo)
6. `ui/screens/login/LoginScreen.kt` (sambungkan forgot password & verification redirect)
7. `ui/screens/register/RegisterScreen.kt` (sederhanakan form hanya nama, email, password)

---

## 28. Definition of Done (DoD)

Sistem autentikasi dinyatakan selesai dan siap rilis apabila:
- [ ] Pendaftaran email & password berhasil dan hanya membuat record di tabel `users`.
- [ ] Validasi konfirmasi password dan kekuatan password berfungsi di backend dan Android.
- [ ] Email verifikasi berisi OTP 6-digit berhasil masuk ke inbox pengguna via Gmail SMTP.
- [ ] Tampilan email verifikasi responsif dan sesuai dengan brand visual PinjamIn Perpus.
- [ ] Verifikasi OTP berhasil mengaktifkan status `email_verified_at` dan otomatis login.
- [ ] Kode OTP kedaluwarsa setelah 5 menit dan tidak bisa dipakai ulang.
- [ ] Percobaan OTP salah dibatasi maksimal 5 kali sebelum kode dihanguskan.
- [ ] Tombol kirim ulang OTP memiliki jeda countdown 60 detik yang berfungsi.
- [ ] Login email & password sukses untuk akun yang aktif dan terverifikasi.
- [ ] Akun yang belum terverifikasi dialihkan dengan mulus ke layar OTP saat mencoba login.
- [ ] Alur lupa password dan reset password berhasil memperbarui password dan membatalkan semua sesi aktif sebelumnya.
- [ ] Login Google berhasil memverifikasi ID token secara kriptografis di backend.
- [ ] Account linking bekerja aman tanpa memicu duplikasi akun atau account takeover.
- [ ] Token autentikasi di Android disimpan dalam secure hardware-backed storage.
- [ ] Status autentikasi tetap terjaga setelah aplikasi di-restart.
- [ ] Respon API 401 Unauthorized secara otomatis memicu pembersihan sesi lokal dan navigasi ke halaman login.
- [ ] Seluruh test case otomatis di backend lulus 100%.
- [ ] Tidak ada fitur perpustakaan existing yang rusak.
