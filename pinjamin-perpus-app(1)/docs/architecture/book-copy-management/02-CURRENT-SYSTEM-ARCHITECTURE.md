# 02 — CURRENT SYSTEM ARCHITECTURE

Status: **DESIGN ONLY.**
Dokumen ini menjelaskan sistem **sebagaimana adanya** (as-is). Arsitektur target ada di `09-BACKEND-ARCHITECTURE.md`.

---

## 1. Topologi Tiga Lapisan

```
┌──────────────────────────┐        ┌──────────────────────────┐
│  mobileandroid           │        │  web-staff-vite          │
│  Kotlin + Compose        │        │  Vue 3 + TS + Vite       │
│  61 file .kt             │        │  16 view, 16 service     │
│  CameraX + ML Kit 17.3.0 │        │  qrcode.vue, jspdf, xlsx │
└───────────┬──────────────┘        └───────────┬──────────────┘
            │ HTTPS + Bearer token             │ HTTPS + Bearer token
            │ (Sanctum personal access token)   │ (Sanctum personal access token)
            └───────────────┬──────────────────┘
                            ▼
              ┌───────────────────────────────┐
              │  backend-laravel (Laravel 12) │
              │  routes/api.php (452 baris)   │
              │  25 controller                │
              │  12 service, 2 repository     │
              │  1 observer                   │
              │  middleware: auth:sanctum,    │
              │    staff-only, active-member  │
              └───────────────┬───────────────┘
                              │ Eloquent / Query Builder
                              ▼
              ┌───────────────────────────────┐
              │  MySQL — pinjaminperpus       │
              │  41 migration                 │
              └───────────────────────────────┘

  Layanan eksternal:
  ├── FCM (notifikasi push)         → app/Services/FcmService.php
  ├── Xendit (pembayaran denda)     → app/Services/Fines/XenditService.php
  ├── Midtrans (DEPRECATED)         → app/Services/Fines/MidtransService.php
  ├── Google Sign-In                → app/Services/GoogleTokenVerifier.php
  ├── SMTP (OTP & notifikasi email) → app/Mail/*
  └── Storage lokal/disk            → app/Services/IdentityStorageService.php
```

---

## 2. Model Autentikasi

### 2.1 Satu tabel identitas

Sejak migration `2026_09_08_000001_update_users_table_for_central_auth.php` dan `2026_09_08_000004_migrate_members_and_staff_to_users.php`, **semua identitas** berada di `users`.

```
users (id, name, email, password, google_id, phone, photo, role, status, email_verified_at)
  ├── hasOne  Member   (user_id)   → profil keanggotaan perpustakaan
  ├── hasOne  Guest    (user_id)   → profil pengunjung
  └── hasOne  Admin    (user_id)   → profil staff
```

| `users.role` | Profil terkait | Akses |
|---|---|---|
| `admin` | `admins` | Semua route `staff-only` |
| `petugas` | `admins` | Semua route `staff-only` |
| `staff` | `admins` | Sama (nilai ada di kode, **tidak** ada di enum migration) |
| `member` | `members` | Route `auth:sanctum` + `active-member` |
| `guest` | `guests` | Katalog saja |
| `tester` | bebas | **Bypass** semua guard |

### 2.2 Middleware

| Alias | Kelas | Perilaku |
|---|---|---|
| `auth:sanctum` | Sanctum | Validasi Bearer token |
| `staff-only` | `app/Http/Middleware/EnsureStaffOrAdmin.php` | Lolos bila `User::isAdmin()` → `admin, petugas, staff, tester` |
| `active-member` | `app/Http/Middleware/EnsureActiveMember.php` | Lolos bila punya baris `members` aktif & tidak terblokir |

**Registrasi:** `backend-laravel/bootstrap/app.php` → `$middleware->alias([...])`.

### 2.3 Masalah hak akses (GAP-01)

`User::isAdmin()` (`app/Models/User.php:121-124`) menyatukan `admin`, `petugas`, `staff`, `tester` dalam satu boolean. Akibat:

- Tidak ada operasi yang khusus admin.
- `petugas` bisa menghapus buku, mengubah setting, mengelola user.
- `tester` mendapat akses penuh di produksi.

Desain target memperkenalkan `admin-only` untuk operasi destruktif. Lihat `16-SECURITY-AND-ACCESS-CONTROL.md`.

### 2.4 Alur login

```
Mobile member:
  POST /api/auth/login (email+password)
    -> users.role harus 'member'
    -> Sanctum token
  atau Google Sign-In -> POST /api/auth/google
  atau OTP email      -> OtpService

Web staff:
  POST /api/auth/login
    -> users.role in (admin, petugas, staff, tester)
    -> Sanctum token

Mobile QR login:
  ScanMode.LOGIN membaca field `password` dari QR  ← C-10, HARUS DIHAPUS
  (QR kartu member saat ini TIDAK memuat password → mode ini tidak berfungsi)
```

---

## 3. Struktur Route

`backend-laravel/routes/api.php` — ±210 deklarasi, 452 baris.

```
/api
├── auth/*                     (publik + auth:sanctum)
├── public catalog             (publik)
├── staff/*                    (auth:sanctum)
├── auth:sanctum group
│   ├── member/*               (profil member)
│   ├── membership/*           (pengajuan keanggotaan)
│   └── identities/{path}      (stream KTP/KTM)
├── auth:sanctum + staff-only group
│   ├── dashboard/*
│   ├── confirmations/*
│   ├── media/*
│   ├── members/*
│   ├── membership-types/*
│   ├── membership-applications/*
│   ├── users/*
│   ├── borrowings/*           ← inti sirkulasi
│   ├── extensions/*
│   ├── reviews/*
│   ├── review-replies/*
│   ├── notifications/*
│   ├── reports/*
│   ├── fines/*
│   ├── settings/*
│   └── banners/*
└── mobile/*                   (katalog publik + auth:sanctum + active-member)
    ├── catalog/*
    ├── borrowings/*           (active-member)
    ├── fines/*                (active-member)
    ├── reviews/*              (active-member)
    ├── favorites/*            (active-member)
    └── notifications/*
```

Tidak ada prefix untuk: `book-copies`, `locations`, `inspections`, `maintenance`. **Semua endpoint baru.**

---

## 4. Alur Data Inti (as-is)

### 4.1 Peminjaman (staff langsung)

```
Client → POST /api/borrowings
  BorrowingController::store()            [tanpa DB::transaction]
    validasi member aktif
    validasi kuota     (Member::getMaxBooksAllowed)
    validasi tunggakan (FineManagementService)
    validasi duplikat judul per member
    cek $book->available_stock > 0        ← hanya angka, bukan unit
    INSERT borrowings (status=pending, book_id)
    notifikasi
```

Tidak ada baris yang menunjuk eksemplar fisik. Tidak ada penguncian baris.

### 4.2 Konfirmasi peminjaman

```
POST /api/borrowings/{id}/confirm
  status pending → active
  borrow_date = today, due_date = today + Member::getBorrowDuration()
  menulis book_condition_borrow  ← kolom TIDAK ADA (C-06)
```

### 4.3 Pengembalian

```
POST /api/borrowings/{id}/return
  status active/overdue → returned
  return_date = today
  hitung denda (Borrowing::calculateFine)
  jika condition === 'lost' → $book->decrement('stock')   ← C-08
  buat fine_case bila ada
```

### 4.4 Scan QR (staff)

```
POST /api/borrowings/scan-borrow   { qr_code }
  decode payload {"type":"book","id":..}
  lookup Book by id
  → tidak tahu eksemplar mana

POST /api/borrowings/scan-return   { qr_code }
  decode payload book
  cari borrowings aktif WHERE book_id = ?   ← C-12, bisa salah member
```

### 4.5 Alur member (mobile)

```
POST /api/mobile/borrowings/request   → borrowing status=pending
POST /api/mobile/borrowings/{id}/return-request → status=waiting_return
POST /api/mobile/borrowings/{id}/extend → extension_requests status=pending
```

Semua berakhir di antrean `ConfirmationsView` (web).

---

## 5. Diagram Status `borrowings` (as-is)

```
        ┌─────────┐
        │ pending │
        └────┬────┘
             │ confirm            ┌──────────┐
             ├───────────────────►│  active  │
             │                    └────┬─────┘
             │ cancel                  │ due_date < today
             ▼                         ▼
        ┌──────────┐              ┌──────────┐
        │cancelled │              │ overdue  │
        └──────────┘              └────┬─────┘
                                       │ return
   pending → waiting_return ───────────┤
   (requestReturn)                     ▼
                                 ┌──────────┐
                                 │ returned │
                                 └──────────┘
```

Catatan: `waiting_return` adalah status yang diminta member, tetapi `returnBook()` langsung set `returned`. Alur `waiting_return` → `returned` tidak konsisten di seluruh controller.

---

## 6. Integrasi Denda (harus dipertahankan)

```
Borrowing::calculateFine()
   settings.fine_per_day       (default 1000)
   settings.fine_grace_days    (default 0)
   settings.max_fine_per_book  (default 50000)

FineCalculatorService::buildLateCharge()
FineManagementService::syncMemberOutstandingFines()
   → members.is_blocked_by_fine

FineCase (status: unpaid/pending/paid/failed/expired/cancelled/partially_paid)
  ├── FineCharge
  ├── FinePayment
  └── FineTransaction (manual | midtrans | xendit)
        PaymentWebhookController::xendit
```

Desain copy-based **tidak boleh** mengubah tabel denda. Yang berubah hanya: denda kerusakan/kehilangan kini merujuk `book_copy_id` (kolom opsional baru di `fine_cases`), bukan hanya `borrowing_id`.

---

## 7. Notifikasi

```
NotificationEventPublisher
   → NotificationOrchestratorService
      → NotificationContentBuilder
      → NotificationRateLimiterService
      → DispatchNotificationJob
         → FcmService  (push)
         → LibraryEventNotificationMail (email)

Enum:
  NotificationChannel   (app/Enums/NotificationChannel.php)
  NotificationEventType (app/Enums/NotificationEventType.php)
```

Event baru yang dibutuhkan desain: `copy_maintenance_started`, `copy_retired`, `inspection_assigned`, `label_reprint_needed`.

---

## 8. Batasan Arsitektur yang Mempengaruhi Desain

| Batasan | Konsekuensi desain |
|---|---|
| Kontrak API `stock`/`available_stock` dipakai mobile & web | Harus tetap ada sebagai nilai turunan (C-02) |
| QR lama beredar di stiker fisik | Resolver harus dual-format (C-05) |
| Tidak ada queue worker terverifikasi | Jangan bergantung pada job async untuk konsistensi stok |
| Timezone aplikasi `UTC`, operasi WIB | Semua perbandingan tanggal harus eksplisit |
| Tidak ada PDF library | Cetak label butuh keputusan dependensi (ADR-006) |
| Satu middleware `staff-only` | Perlu `admin-only` sebelum fitur destruktif |
| `borrowings.book_id` NOT NULL | `book_copy_id` ditambahkan nullable, `book_id` dipertahankan |

---

## 9. Ringkasan Perubahan yang Diperlukan

| Lapisan | Perubahan |
|---|---|
| Database | 7 tabel baru, 3 kolom baru di `borrowings`, 2 perubahan di `books` |
| Backend | 4 model baru, 3 service baru, 4 controller baru, 2 observer baru, 1 policy |
| API | ±28 endpoint baru; 3 endpoint lama diperluas (backward-compatible) |
| Web | 4 view baru, 3 view diubah, 1 komponen scanner |
| Mobile | 1 layar scan baru (mode eksemplar), penghapusan `ScanMode.LOGIN`, penyesuaian model |

Detail per lapisan ada di dokumen 06–14.
