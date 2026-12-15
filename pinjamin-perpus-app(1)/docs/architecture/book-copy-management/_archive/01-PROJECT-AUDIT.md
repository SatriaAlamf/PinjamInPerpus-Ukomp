# 01 — PROJECT AUDIT

Status: **DESIGN ONLY — tidak ada kode, migration, config, atau dependency yang diubah.**
Metode: pembacaan file langsung, `git status`, inspeksi skema MySQL read-only.
Semua klaim di bawah punya bukti path relatif repo. Yang tidak bisa dibuktikan ditandai **[GAP]**, **[ASUMSI]**, atau **[PERLU KEPUTUSAN PEMILIK]**.

Dokumen ini adalah **satu-satunya sumber temuan (as-is)**. Desain target ada di `02-SYSTEM-DESIGN.md`, `03-DATABASE-BACKEND-DESIGN.md`, `04-APPLICATION-UI-UX-DESIGN.md`, dan `05-IMPLEMENTATION-ROADMAP.md`. Dokumen ini **tidak** memuat spesifikasi middleware, policy, DDL, atau endpoint baru — hanya temuan, bukti, dan requirement.

---

## 1. Ringkasan Eksekutif

1. Aplikasi **sudah** punya kerangka domain yang matang (sirkulasi, denda, notifikasi, keanggotaan, auth terpusat) — **jangan dibongkar**. Bukti inventaris: 25 controller, 26 model, 12 service, 41 migration, `backend-laravel/routes/api.php` 452 baris.
2. Satu-satunya abstraksi yang hilang dan bersifat fundamental adalah **eksemplar fisik (book copy)**. Tidak ada tabel, model, route, atau UI eksemplar — lihat `backend-laravel/routes/api.php` (tidak ada prefix `book-copies`, `inspections`, `maintenance`, `locations`) dan §2.3 di bawah.
3. Semua masalah stok berakar pada `books.stock` sebagai sumber kebenaran: `backend-laravel/app/Models/Book.php:96-99` (`available_stock = max(0, stock - borrowed_count)`) dan `backend-laravel/app/Models/Book.php:137-147` (`scopeAvailable()` subquery `COUNT(*)`).
4. Ketersediaan saat ini **tidak merepresentasikan unit fisik**: peminjaman tidak pernah menyebut eksemplar mana (`backend-laravel/app/Http/Controllers/Api/BorrowingController.php:141` hanya cek `available_stock <= 0`).
5. QR yang ada mengidentifikasi **judul**, bukan unit — `backend-laravel/app/Http/Controllers/Api/BookController.php:158-200` menghasilkan payload `{"type":"book","id":..,"isbn":..,"title":..}`. Lima eksemplar memakai QR identik.
6. Alur tulis sirkulasi **tanpa transaksi DB**: `BorrowingController::store()` (`:110-208`), `confirm()` (`:211-281`), `returnBook()` (`:283-334`) — risiko double-borrow dan drift stok.
7. Tiga temuan **kritis** keamanan: password plaintext di QR member (`web-staff-vite/src/views/MembersView.vue:217-226, 536`), `ScanMode.LOGIN` membaca password dari QR (`mobileandroid/.../ui/viewmodel/QrScannerViewModel.kt:100-127`), dan tidak ada pemisahan admin vs petugas (`backend-laravel/app/Models/User.php:121-124`, `backend-laravel/app/Http/Middleware/EnsureStaffOrAdmin.php`).
8. Tipe frontend **sudah mengantisipasi** model copy-based: `web-staff-vite/src/types/index.ts:2-22` memuat `total_copies`, `available_copies`, `shelf_location` — backend tidak menyediakannya. Ini indikasi arah desain sudah diantisipasi di UI.
9. Risiko terbesar implementasi **bukan skema**, tapi **transisi data & kompatibilitas klien** (kontrak `stock`/`available_stock`/`borrowed_count` dipakai mobile & web; QR lama sudah beredar di stiker fisik). Mitigasi ada di `03-DATABASE-BACKEND-DESIGN.md` §Migrasi data dan `02-SYSTEM-DESIGN.md` §ADR.
10. Satu pertanyaan bisnis **masih memblokir migrasi**: GAP-06 — apakah `books.stock` saat ini akurat secara fisik? **[PERLU KEPUTUSAN PEMILIK]**
11. Verdict audit: **layak dilanjutkan ke desain** (sudah dilakukan di dokumen 02–05), dengan gerbang: GAP-06 dijawab, bug penghalang F0 diperbaiki (C-06, C-07, C-10, SEC-01), koneksi test MySQL tersedia, persetujuan pemilik. Lihat `05-IMPLEMENTATION-ROADMAP.md` §Gate.

---

## 2. Metode Audit & Batasan

### 2.1 Metode

| Langkah | Detail |
|---|---|
| 1 | Baca seluruh kode sumber nyata, bukan ringkasan: `backend-laravel/app/Models/Book.php`, `Borrowing.php`, `User.php`; `backend-laravel/app/Http/Controllers/Api/BorrowingController.php`; migration `2024_01_02_000004_create_borrowings_table.php`, `2026_02_22_000001`, `2026_02_23_000004`; `backend-laravel/routes/api.php`, `routes/console.php`, `config/app.php`, `phpunit.xml`; `web-staff-vite/src/**`; `mobileandroid/app/src/main/java/**`. |
| 2 | Inspeksi skema MySQL **read-only** pada instance lokal `pinjaminperpus`. |
| 3 | `git status` sebelum & sesudah — memastikan tidak ada perubahan source oleh pekerjaan audit. |
| 4 | Setiap klaim teknis dipasangkan bukti path:line. Klaim tanpa bukti ditandai **[GAP]** / **[ASUMSI]**. |
| 5 | Review independen (peran Principal Architect) mencocokkan ulang setiap klaim desain ke kode nyata; hasilnya menjadi §7 (C-11, C-12) dan §11 (status GAP) di dokumen ini. |

### 2.2 Batasan (tidak dapat diverifikasi)

| # | Item | Status |
|---|---|---|
| U-01 | Apakah data `books.stock` saat ini akurat secara fisik | **OPEN QUESTION** (GAP-06) |
| U-02 | Format kode lokasi rak yang dipakai di lapangan | **OPEN QUESTION** (GAP-07) |
| U-03 | Perangkat cetak label (laser A4 vs thermal) | **OPEN QUESTION** (GAP-10) |
| U-04 | Apakah `petugas` boleh retire eksemplar | **OPEN QUESTION** (GAP-01) |
| U-05 | Volume data produksi selain DB lokal (15 buku) | **[GAP]** — tidak ada akses |
| U-06 | Kebijakan retensi foto kondisi | **OPEN QUESTION** (GAP-08) |

### 2.3 Batasan pekerjaan audit

- Tidak mengeksekusi DDL, tidak membuat migration, tidak mengubah kode/konfigurasi/dependency.
- Seluruh keluaran audit hanya file Markdown di `docs/architecture/book-copy-management/`.
- Angka performa, ukuran stiker, dan estimasi beban tetap **estimasi desain**, bukan hasil benchmark.
- Data produksi tidak diakses. Verifikasi DB hanya pada instance lokal: `books`=15, `borrowings`=0, `members`=2, `users`=4.
- Tidak ada queue worker terverifikasi → desain tidak boleh bergantung pada job async untuk konsistensi stok.

---

## 3. Arsitektur Sistem Saat Ini (as-is)

### 3.1 Tiga lapisan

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

Bukti inventaris: `backend-laravel/app/Http/Controllers/Api/` (25 file), `backend-laravel/app/Models/` (26 file), `backend-laravel/app/Services/` (12 file), `backend-laravel/app/Repositories/` (2 file), `backend-laravel/app/Observers/BorrowingObserver.php` (1 file), `backend-laravel/database/migrations/` (41 file), `backend-laravel/routes/api.php` (452 baris, ±210 deklarasi).

Struktur tingkat atas repo:

```
pinjamin-perpus-app(1)/
├── backend-laravel/      # Laravel 12 API (PHP 8.2)
├── mobileandroid/        # Android native, Kotlin + Compose
├── web-staff-vite/       # Dashboard staff, Vue 3 + TS + Vite
├── .claude/ .idea/ .kilo/ # tooling, bukan aplikasi
└── docs/                 # DIBUAT oleh pekerjaan ini
```

### 3.2 Auth & role

Satu tabel identitas. Sejak migration `2026_09_08_000001_update_users_table_for_central_auth.php` dan `2026_09_08_000004_migrate_members_and_staff_to_users.php`, **semua identitas** berada di `users`.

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

Middleware:

| Alias | Kelas | Perilaku |
|---|---|---|
| `auth:sanctum` | Sanctum | Validasi Bearer token |
| `staff-only` | `backend-laravel/app/Http/Middleware/EnsureStaffOrAdmin.php` | Lolos bila `User::isAdmin()` → `admin, petugas, staff, tester` |
| `active-member` | `backend-laravel/app/Http/Middleware/EnsureActiveMember.php` | Lolos bila punya baris `members` aktif & tidak terblokir |

Registrasi alias: `backend-laravel/bootstrap/app.php` → `$middleware->alias([...])`.

Predikat otorisasi aktual (`backend-laravel/app/Models/User.php`):

```
users.role ∈ { admin, petugas, staff, member, guest, tester }

User::isAdmin()      -> role ∈ (admin, petugas, staff, tester)     [User.php:121-124]
User::isMember()     -> role ∈ (member, tester)                    [User.php:137-140]
User::isGuest()      -> role == guest                              [User.php:145-148]
User::isTester()     -> role == tester                             [User.php:129-132]
```

**Tidak ada** `admin-only`. **Tidak ada** Policy. **Tidak ada** Gate.

Masalah hak akses (GAP-01): `User::isAdmin()` menyatukan `admin`, `petugas`, `staff`, `tester` dalam satu boolean. Akibat: tidak ada operasi yang khusus admin; `petugas` bisa menghapus buku, mengubah setting, mengelola user; `tester` mendapat akses penuh di produksi. Desain target memperkenalkan `admin-only` untuk operasi destruktif — lihat `02-SYSTEM-DESIGN.md` §Keamanan.

Alur login aktual:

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

### 3.3 Peta route/endpoint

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

Tidak ada prefix untuk: `book-copies`, `locations`, `inspections`, `maintenance`. **Semua endpoint baru** (A-23).

### 3.4 Alur data stok saat ini

#### 3.4.1 Peminjaman (staff langsung)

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

#### 3.4.2 Konfirmasi peminjaman

```
POST /api/borrowings/{id}/confirm
  status pending → active
  borrow_date = today, due_date = today + Member::getBorrowDuration()
  menulis book_condition_borrow  ← kolom TIDAK ADA (C-06)
```

#### 3.4.3 Pengembalian

```
POST /api/borrowings/{id}/return
  status active/overdue → returned
  return_date = today
  hitung denda (Borrowing::calculateFine)
  jika condition === 'lost' → $book->decrement('stock')   ← C-08
  buat fine_case bila ada
```

#### 3.4.4 Scan QR (staff)

```
POST /api/borrowings/scan-borrow   { qr_code }
  decode payload {"type":"book","id":..}
  lookup Book by id
  → tidak tahu eksemplar mana

POST /api/borrowings/scan-return   { qr_code }
  decode payload book
  cari borrowings aktif WHERE book_id = ?   ← C-12, bisa salah member
```

#### 3.4.5 Alur member (mobile)

```
POST /api/mobile/borrowings/request   → borrowing status=pending
POST /api/mobile/borrowings/{id}/return-request → status=waiting_return
POST /api/mobile/borrowings/{id}/extend → extension_requests status=pending
```

Semua berakhir di antrean `ConfirmationsView` (web): `web-staff-vite/src/views/ConfirmationsView.vue`.

#### 3.4.6 Diagram status `borrowings` (as-is)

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

Catatan: `waiting_return` adalah status yang diminta member, tetapi `returnBook()` langsung set `returned`. Alur `waiting_return` → `returned` tidak konsisten di seluruh controller (C-11).

#### 3.4.7 Integrasi denda (harus dipertahankan)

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

Desain copy-based **tidak boleh** mengubah tabel denda. Yang berubah hanya: denda kerusakan/kehilangan merujuk `book_copy_id` (kolom opsional baru di `fine_cases`), bukan hanya `borrowing_id` — lihat `03-DATABASE-BACKEND-DESIGN.md` §Denda.

#### 3.4.8 Notifikasi

```
NotificationEventPublisher
   → NotificationOrchestratorService
      → NotificationContentBuilder
      → NotificationRateLimiterService
      → DispatchNotificationJob
         → FcmService  (push)
         → LibraryEventNotificationMail (email)

Enum:
  NotificationChannel   (backend-laravel/app/Enums/NotificationChannel.php)
  NotificationEventType (backend-laravel/app/Enums/NotificationEventType.php)
```

Event baru yang dibutuhkan desain: `copy_maintenance_started`, `copy_retired`, `inspection_assigned`, `label_reprint_needed` — lihat `02-SYSTEM-DESIGN.md` §Integrasi modul.

#### 3.4.9 Ketergantungan lintas lapisan

| Alur | Backend | Mobile | Web |
|---|---|---|---|
| Katalog | `BookController::index`, `Mobile\CatalogController::index` | `CatalogScreen` | `BooksView` |
| Pinjam | `Mobile\BorrowingController::requestBorrow` → `BorrowingController::confirm` | `BookDetailScreen` | `ConfirmationsView` |
| Kembali | `Mobile\BorrowingController::requestReturn` → `BorrowingController::returnBook` | `HistoryScreen` | `TransactionsView` |
| Perpanjang | `ExtensionRequestController` | `HistoryScreen` | `ConfirmationsView` |
| Denda | `FineController`, `Mobile\FineController` | `FinesScreen` | `FinesView` |
| QR buku | `BookController::qrCode` | `QrScannerViewModel` | `qrcode.vue` |

**Kesimpulan:** perubahan model buku menyentuh **ketiga lapisan sekaligus**. Karena itu kontrak API lama (`stock`, `available_stock`, `borrowed_count`) dipertahankan sebagai nilai turunan (C-02).

### 3.5 Model data aktual (tabel + enum aktual)

Database: `pinjaminperpus` (MySQL). Inspeksi read-only.

| Tabel | Baris | Catatan |
|---|---|---|
| `books` | 15 | `isbn` NOT NULL UNIQUE, `stock` int, `replacement_price` (dari migration `2026_03_29_100005`) |
| `borrowings` | 0 | `book_id` NOT NULL, `book_condition` enum `good,fair,poor,damaged,lost` |
| `members` | 2 | `is_blocked_by_fine`, `fcm_token` |
| `users` | 4 | role: `admin`, `petugas`, `member`, `guest` |
| `membership_types` | 4 | `max_books`, `loan_duration_days`, `max_renewals` |
| `fine_cases` | 0 | per `borrowing_id` |
| `book_comments`, `book_ratings` | 0 | **tabel basi tanpa migration** — jangan dipakai |

`book_comments` dan `book_ratings` ada di DB tapi tidak ada file migration yang membuatnya dan tidak ada model yang memakainya. **Jangan dijadikan dasar desain.**

Enum aktual yang harus dihormati:

| Kolom | Nilai | Bukti |
|---|---|---|
| `borrowings.status` | `pending, active, waiting_return, returned, overdue, cancelled` | `backend-laravel/database/migrations/2026_02_22_000001_update_borrowings_status_enum.php` |
| `borrowings.book_condition` | `good, fair, poor, damaged, lost` | `backend-laravel/database/migrations/2026_02_23_000004_update_book_condition_enum.php` |
| `extension_requests.status` | `pending, approved, rejected` | `2024_01_02_000005` + `2026_02_22_000002` |
| `fine_cases.status` | `unpaid, pending, paid, failed, expired, cancelled, partially_paid` | `backend-laravel/database/migrations/2026_03_29_100001_create_fine_cases_table.php` |
| `fine_cases.origin` | `automatic, manual` | idem |
| `fine_transactions.method` | `manual, midtrans, xendit` | `2026_10_25_000000` |
| `users.role` | `admin, petugas, member, guest, tester` (+ `staff` di kode) | `2026_09_08_000001` + `backend-laravel/app/Models/User.php` |

**Catatan konflik C-04:** `book_condition` mencampur kondisi fisik dan status kehilangan. Desain baru memisahkan `condition` (`excellent,good,fair,poor,damaged`) dari `circulation_status` (termasuk `lost`).

Modul fungsional yang ada (dan yang tidak ada):

| Modul | Controller | Model | Kondisi |
|---|---|---|---|
| Auth terpusat (users/admins/guests) | `AuthController`, `MemberAuthController` | `User`, `Admin`, `Guest` | Aktif; `users` jadi tabel identitas tunggal |
| Katalog buku | `BookController`, `Mobile\CatalogController` | `Book`, `Category` | **stock-based** — inti masalah |
| Sirkulasi | `BorrowingController`, `Mobile\BorrowingController` | `Borrowing` | Aktif, tanpa transaksi DB |
| Konfirmasi staff | `ConfirmationController` | `Borrowing`, `ExtensionRequest`, `MembershipApplication` | Aktif |
| Perpanjangan | `ExtensionRequestController` | `ExtensionRequest` | Aktif |
| Denda | `FineController`, `Mobile\FineController`, `PaymentWebhookController` | `FineCase`, `FineCharge`, `FinePayment`, `FineTransaction` | Aktif, 2 gateway (Midtrans deprecated, Xendit aktif) |
| Keanggotaan | `MemberController`, `MembershipTypeController`, `MembershipApplicationController` | `Member`, `MembershipType`, `MembershipApplication` | Aktif |
| Notifikasi | `NotificationController`, `NotificationPreferenceController` | `Notification`, `NotificationLog`, `DeviceToken`, `NotificationPreference` | Aktif, FCM |
| Ulasan | `ReviewController` | `BookReview`, `ReviewReply`, `ReviewLike` | Aktif |
| Favorit | `Mobile\FavoriteController` | `BookFavorite` | Aktif |
| Laporan | `ReportController` | — | Aktif |
| Dashboard | `DashboardController` | — | Aktif |
| Pengaturan | `SettingController` | `Setting` | Aktif |
| Media | `MediaStorageController` | — | Aktif |
| **Eksemplar fisik** | **tidak ada** | **tidak ada** | **GAP inti** |
| **Inspeksi / stock opname** | **tidak ada** | **tidak ada** | **GAP** |
| **Maintenance** | **tidak ada** | **tidak ada** | **GAP** |
| **Lokasi rak** | **tidak ada** | **tidak ada** | **GAP** |
| **Reservasi** | **tidak ada** | **tidak ada** | **GAP-03** |

---

## 4. Temuan Backend (A-01..A-23)

| # | File / baris | Temuan | Dampak |
|---|---|---|---|
| A-01 | `backend-laravel/app/Models/Book.php:96-99` | `available_stock = max(0, stock - borrowed_count)` — turunan aritmetika | Ketersediaan tidak merepresentasikan unit fisik |
| A-02 | `backend-laravel/app/Models/Book.php:137-147` | `scopeAvailable()` pakai subquery `COUNT(*)` ke `borrowings` | N+1 dan tidak bisa dipakai untuk pemilihan eksemplar |
| A-03 | `backend-laravel/app/Models/Book.php:86-91` | `borrowed_count` menghitung status `pending` juga | Pending dihitung "dipinjam" padahal belum diserahkan |
| A-04 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:110-208` | `store()` tanpa `DB::transaction`, tanpa `lockForUpdate` | Double-borrow mungkin pada konkurensi |
| A-05 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:141` | Validasi hanya `available_stock <= 0` | Tidak ada pemilihan eksemplar |
| A-06 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:146-153` | Cek duplikat judul per member | Aturan bagus — **dipertahankan** sebagai RULE-05 |
| A-07 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:197` | `with([... 'returnedTo'])` untuk relasi yang tidak ada | `GET /api/borrowings/{id}` berisiko 500 |
| A-08 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:223` | Menulis `book_condition_borrow` yang tidak ada di skema & tidak `fillable` | Nilai hilang diam-diam |
| A-09 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:283-334` | `returnBook()` tidak memeriksa kondisi fisik, tanpa transaksi | Tidak ada bukti kondisi; rawan drift |
| A-10 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:308-310` | `if ($bookCondition === 'lost') $book->decrement('stock')` | Stok dimutasi manual; sumber drift |
| A-11 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:521-552` | `scanBorrow()` menerima `book_id` dari QR judul | 5 eksemplar → QR identik |
| A-12 | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:553-600` | `scanReturn()` mencari pinjaman aktif **hanya** dari `book_id` | Bisa mengembalikan pinjaman milik member lain |
| A-13 | `backend-laravel/app/Http/Controllers/Api/BookController.php:158-200` | `qrCode()` menghasilkan payload `{"type":"book","id":..,"isbn":..,"title":..}` | QR mengidentifikasi judul, bukan unit |
| A-14 | `backend-laravel/app/Http/Controllers/Api/BookController.php:271-300` | `findByQr()` hanya paham format `book`/`member` | Tidak extensible |
| A-15 | `backend-laravel/app/Http/Controllers/Api/BookController.php` (`store`/`update`) | `isbn` wajib + unik | Buku tanpa ISBN tidak bisa didaftarkan |
| A-16 | `backend-laravel/app/Http/Controllers/Api/Mobile/BorrowingController.php` | `requestBorrow()`, `requestReturn()`, `canExtend()` | Alur member ada; perlu penyesuaian `book_copy_id` |
| A-17 | `backend-laravel/app/Services/Fines/FineCalculatorService.php` | `buildLateCharge()` membaca `settings.fine_per_day` | **Dipertahankan** sebagai RULE-03 |
| A-18 | `backend-laravel/app/Services/Fines/FineManagementService.php` | `syncMemberOutstandingFines()` memblokir member | **Dipertahankan** sebagai RULE-04 |
| A-19 | `backend-laravel/app/Models/User.php:110-113` | `isAdmin()` menganggap `petugas`, `staff`, `tester` = admin | Tidak ada pemisahan hak — GAP-01 |
| A-20 | `backend-laravel/app/Http/Middleware/EnsureStaffOrAdmin.php` | Satu middleware untuk ±100 route staff | Operasi destruktif tidak dibatasi |
| A-21 | `backend-laravel/app/Observers/BorrowingObserver.php` | Satu-satunya observer yang ada | Preseden baik untuk observer `BookCopy` |
| A-22 | `backend-laravel/config/app.php` | `timezone => 'UTC'` | Operasi perpustakaan WIB; risiko batas hari untuk `due_date` |
| A-23 | `backend-laravel/routes/api.php` | Tidak ada route `book-copies`, `inspections`, `maintenance`, `locations` | Semua endpoint baru |

Catatan tambahan yang terverifikasi review (bukan ID baru): `BorrowingObserver.php:24` memakai `available_stock > 0`; `ReportController.php:179` menghitung `total_borrowed = sum(stock) - sum(available_stock)`; `Mobile\BorrowingController.php:160` memakai `available_stock <= 0`. Ketiganya ikut rusak bila makna `stock` berubah tanpa penyesuaian (lihat CR-3 di `02-SYSTEM-DESIGN.md` §ADR dan `03-DATABASE-BACKEND-DESIGN.md` §Accessor).

---

## 5. Temuan Mobile (M-01..M-07)

Stack terverifikasi:

| Komponen | Versi / nilai | Bukti |
|---|---|---|
| Bahasa | Kotlin | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/` |
| UI | Jetpack Compose | `mobileandroid/build.gradle.kts` |
| Kamera QR | CameraX + ML Kit barcode scanning `17.3.0` | `mobileandroid/.../ui/components/CameraQrScanner.kt` |
| Jumlah file Kotlin | 61 | hitung `*.kt` |
| Endpoint dipakai | 73 | `mobileandroid/.../data/remote/ApiService.kt` |
| Base URL | hardcoded ngrok | `mobileandroid/.../data/remote/ApiConfig.kt` |

| # | File | Temuan | Dampak |
|---|---|---|---|
| M-01 | `mobileandroid/.../ui/viewmodel/QrScannerViewModel.kt` | `ScanMode.LOGIN` membaca field `password` dari QR | **Berbahaya** — C-10. Hapus. |
| M-02 | `mobileandroid/.../ui/viewmodel/QrScannerViewModel.kt` | `findBookFromQr()` mengasumsikan payload `type=book` | Tidak siap untuk payload eksemplar |
| M-03 | `mobileandroid/.../ui/components/CameraQrScanner.kt` | Tidak ada debounce scan; `unbindAll()` tidak dipanggil | Scan ganda & resource leak |
| M-04 | `mobileandroid/.../data/remote/ApiConfig.kt` | `HttpLoggingInterceptor(BODY)` selalu aktif | Log berisi token di build release |
| M-05 | `mobileandroid/.../ui/screen/ProfileScreen.kt:494-499` | QR kartu member tidak memuat password | Konfirmasi M-01 = mode mati |
| M-06 | Enum status lokal | Mengasumsikan `active/returned/overdue/borrowed` | Perlu dipetakan ke enum backend penuh |
| M-07 | — | Tidak ada UI inspeksi/maintenance | Butuh penambahan |

Detail layar & komponen: `04-APPLICATION-UI-UX-DESIGN.md` §Android.

---

## 6. Temuan Web (W-01..W-08)

Stack terverifikasi:

| Komponen | Versi | Bukti |
|---|---|---|
| Vue | `^3.5.24` | `web-staff-vite/package.json` |
| Vite | `rolldown-vite@7.2.5` (override) | `web-staff-vite/package.json` |
| TypeScript | `~5.9.3` | `web-staff-vite/package.json` |
| Pinia | `^2.3.0` | `web-staff-vite/package.json` |
| Tailwind | `^3.4.17` | `web-staff-vite/package.json` |
| qrcode.vue | `^3.6.0` | `web-staff-vite/package.json` |
| jspdf + jspdf-autotable | `^2.5.2` / `^3.8.4` | `web-staff-vite/package.json` |
| xlsx | `^0.18.5` | `web-staff-vite/package.json` |
| lucide-vue-next | `^0.469.0` | ikon |

Struktur:

| Folder | Isi |
|---|---|
| `src/views/` | 16 view: Books, BookEditor, Categories, Confirmations, Dashboard, Fines, Login, MediaStorage, Members, Notifications, Reports, Reviews, Settings, Transactions, Users |
| `src/components/common/` | `BaseBadge`, `BaseButton`, `BaseCard`, `BaseInput`, `BaseModal`, `BaseSelect`, `ConfirmDialog`, `DataTable`, `SearchInput`, `StatsCard`, `WebcamCapture` |
| `src/components/charts/` | `BarChart`, `DoughnutChart`, `LineChart` |
| `src/services/` | 16 service, satu per domain |
| `src/stores/` | `auth`, `badge`, `notification`, `mockData` |

| # | File | Temuan | Dampak |
|---|---|---|---|
| W-01 | `web-staff-vite/src/types/index.ts:2-22` | `Book` sudah punya field `total_copies`, `available_copies`, `shelf_location` | **Tipe sudah mengantisipasi copy-based** tapi backend tidak menyediakannya |
| W-02 | `web-staff-vite/src/types/index.ts:249-253` | `QRData.type` hanya `'book' \| 'member'` | Perlu tambah `'copy'` |
| W-03 | `web-staff-vite/src/types/index.ts:168` | `BookCondition = 'good' \| 'damaged' \| 'lost'` | Tidak cocok dengan enum backend 5 nilai |
| W-04 | `web-staff-vite/src/views/BookEditorView.vue` | Form buku berbasis `stock` | Perlu tab "Eksemplar" |
| W-05 | `web-staff-vite/src/views/BooksView.vue` | Tabel menampilkan `stock` | Perlu kolom "Eksemplar tersedia" |
| W-06 | `web-staff-vite/src/views/TransactionsView.vue` | Menampilkan transaksi per judul | Perlu `copy_code` |
| W-07 | `web-staff-vite/src/components/common/WebcamCapture.vue` | Ada webcam capture | **Bisa dipakai ulang untuk scan QR** — tidak perlu lib scanner baru |
| W-08 | `web-staff-vite/src/stores/mockData.ts` | Masih ada mock data | Risiko bocor ke produksi |

Detail view & komponen: `04-APPLICATION-UI-UX-DESIGN.md` §Dashboard web.

---

## 7. Konflik Desain (C-01..C-12)

| # | Konflik | Bukti | Rekomendasi |
|---|---|---|---|
| C-01 | `books.isbn` NOT NULL UNIQUE vs kebutuhan buku tanpa ISBN | `backend-laravel/database/migrations/2024_01_02_000003_create_books_table.php` | Migration: `isbn` → nullable, drop unique, tambah index. Lihat `03-DATABASE-BACKEND-DESIGN.md` §Migrasi data |
| C-02 | `books.stock` sebagai sumber kebenaran vs copy-based | `backend-laravel/app/Models/Book.php:96` | `stock` diubah menjadi **cache turunan** yang dipelihara observer. Kontrak API tidak berubah |
| C-03 | `borrowings.book_id` NOT NULL | `backend-laravel/database/migrations/2024_01_02_000004_create_borrowings_table.php` | Tambah `book_copy_id` nullable; `book_id` tetap (denormalisasi sengaja) |
| C-04 | `borrowings.book_condition` mencampur kondisi & status hilang | enum `good,fair,poor,damaged,lost` (`2026_02_23_000004`) | `lost` dipindah ke `circulation_status`; enum kondisi jadi `excellent,good,fair,poor,damaged` |
| C-05 | QR lama berisi `{"type":"book","id":..,"isbn":..,"title":..}` | `BookController::qrCode()`, `Mobile\CatalogController::findByQr()` | Resolver QR harus menerima **format lama dan baru** |
| C-06 | `book_condition_borrow` ditulis tapi tidak ada di DB & tidak fillable | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:223` | Bug laten; hapus atau tambahkan kolom eksplisit di fase berikutnya |
| C-07 | `returnedTo` di-eager-load tapi relasi tidak ada | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:197` | `GET /api/borrowings/{id}` berpotensi 500 — perbaiki sebelum integrasi |
| C-08 | `stock` di-`decrement` saat lost | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:309` | Ganti dengan transisi status eksemplar |
| C-09 | Tidak ada transaksi DB pada alur pinjam/kembali | `store()`, `returnBook()` | Semua transisi wajib `DB::transaction` + `lockForUpdate` |
| C-10 | Mobile `ScanMode.LOGIN` membaca `password` dari QR member | `QrScannerViewModel.handleLoginScan()` (`mobileandroid/.../ui/viewmodel/QrScannerViewModel.kt:100-127`) | **Hapus mode ini.** QR member saat ini tidak memuat password (`mobileandroid/.../ui/screen/ProfileScreen.kt:494-499`), jadi mode mati + berbahaya bila dihidupkan |
| C-11 | Alur `waiting_return` tidak konsisten: `scanReturn()` hanya mencari `active`/`overdue`, sehingga anggota yang sudah mengajukan kembali lewat mobile tidak bisa diproses lewat scan | `BorrowingController.php:576-578` vs `BorrowingController.php:401` | Target: `book_copy_id` menjadi kunci pencarian; `waiting_return` diperlakukan sama dengan `active` untuk checkin |
| C-12 | `scanReturn()` mengambil pinjaman aktif **pertama** untuk sebuah `book_id`, bukan milik member yang discan | `BorrowingController.php:576-578` (SEC-07) | Wajib cocokkan `member_id` + `book_copy_id`; tanpa itu buku member lain bisa ditutup |

C-11 dan C-12 ditambahkan pada revisi review (sebelumnya dirujuk `02` dan `10` tanpa definisi di tabel konflik). Lihat `05-IMPLEMENTATION-ROADMAP.md` §Review.

---

## 8. Temuan Keamanan (SEC-01..SEC-12)

Model otorisasi aktual: lihat §3.2. **Tidak ada** `admin-only`, **tidak ada** Policy, **tidak ada** Gate (`backend-laravel/app/Models/User.php:121-148`, `backend-laravel/bootstrap/app.php`).

| # | Tingkat | Temuan | Bukti | Dampak |
|---|---|---|---|---|
| SEC-01 | **Kritis** | Password plaintext ditanamkan ke QR member & dapat diunduh PNG | `web-staff-vite/src/views/MembersView.vue:217-226, 536` | Kredensial tercetak di kartu anggota |
| SEC-02 | **Kritis** | `ScanMode.LOGIN` membaca `password` dari QR lalu login otomatis | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/viewmodel/QrScannerViewModel.kt:100-127` | Kredensial berpindah antar perangkat tanpa enkripsi |
| SEC-03 | **Tinggi** | Tidak ada pemisahan admin vs petugas | `backend-laravel/app/Models/User.php:121-124`, `backend-laravel/app/Http/Middleware/EnsureStaffOrAdmin.php` | Petugas bisa hapus buku, ubah setting, kelola user |
| SEC-04 | **Tinggi** | `tester` mendapat akses penuh | `User::isAdmin()` mencakup `tester` (`backend-laravel/app/Models/User.php:121-124`) | Bila akun tester bocor → akses total |
| SEC-05 | **Tinggi** | `HttpLoggingInterceptor(BODY)` selalu aktif di Android | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiConfig.kt` | Token & data pribadi di logcat |
| SEC-06 | **Tinggi** | Demo credential tercetak di halaman login | `web-staff-vite/src/views/LoginView.vue:11-12, 114-123` | Kredensial default diketahui publik |
| SEC-07 | **Sedang** | `scanReturn()` mencari pinjaman aktif hanya dari `book_id` | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:576-578` | Mengembalikan pinjaman milik member lain |
| SEC-08 | **Sedang** | Tidak ada rate limit pada endpoint scan/borrow | `backend-laravel/routes/api.php` | Enumerasi & penyalahgunaan |
| SEC-09 | **Sedang** | Base URL ngrok hardcoded | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiConfig.kt` | Trafik berpotensi ke host pihak ketiga |
| SEC-10 | **Sedang** | Role hanya dicek saat login di klien | `web-staff-vite/src/stores/auth.ts:22` | `localStorage.user` dimanipulasi = bypass UI |
| SEC-11 | **Sedang** | Tidak ada audit log | tidak ada tabel | Tidak bisa investigasi kehilangan |
| SEC-12 | **Rendah** | `isbn` unik memaksa staff memakai ISBN palsu | `backend-laravel/database/migrations/2024_01_02_000003_create_books_table.php` | Data kotor |

Temuan terkait yang dicatat terpisah sebagai **SEC-13 — race condition** (tidak ada transaksi):

| File | Baris | Risiko |
|---|---|---|
| `BorrowingController::store()` | 110-208 | Dua member bisa meminjam eksemplar terakhir |
| `BorrowingController::confirm()` | 211-281 | Konfirmasi ganda |
| `BorrowingController::returnBook()` | 283-334 | Pengembalian ganda |
| `Mobile\BorrowingController::requestBorrow()` | — | Sama |

Mitigasi desain (bukan bagian audit): lihat `02-SYSTEM-DESIGN.md` §Keamanan dan `03-DATABASE-BACKEND-DESIGN.md` §Konkurensi.

Risiko residual yang dicatat saat audit:

| # | Risiko | Tingkat | Catatan |
|---|---|---|---|
| RR-01 | Petugas memakai akun admin bersama | tinggi | Kebijakan organisasi, bukan teknis |
| RR-02 | QR difotokopi & ditempel di buku lain | sedang | Mitigasi: `label_mismatch` event + verifikasi fisik |
| RR-03 | `copy_code` ditebak berurutan | rendah | Tidak memberi akses; hanya informasi |
| RR-04 | Inspeksi massal menyembunyikan kehilangan | sedang | Deteksi 2 sesi berturut + audit |
| RR-05 | Backup database tidak teruji | sedang | Di luar cakupan audit |
| RR-06 | Timezone `UTC` menggeser batas hari | sedang | Lihat `05-IMPLEMENTATION-ROADMAP.md` §Operasional |

Di luar cakupan (tidak diminta, dicatat sebagai rekomendasi): 2FA staff, enkripsi kolom DB, rotasi token otomatis, SSO, WAF/DDoS.

---

## 9. Temuan Performa (P-01..P-08)

Baseline kondisi aktual:

| Aspek | Nilai | Bukti |
|---|---|---|
| Data buku | 15 baris | inspeksi DB |
| Data peminjaman | 0 baris | idem |
| Jumlah route | ~210 deklarasi | `backend-laravel/routes/api.php` (452 baris) |
| Pola query katalog | subquery `COUNT(*)` per baris | `backend-laravel/app/Models/Book.php:137-147` |
| Cache | tidak dipakai untuk katalog | — |
| Index pada `borrowings` | hanya PK + FK | `backend-laravel/database/migrations/2024_01_02_000004_create_borrowings_table.php` |
| Transaksi DB | tidak dipakai di alur pinjam | `BorrowingController` |

Dengan 15 buku, semuanya cepat. **Masalah akan muncul saat koleksi tumbuh.**

Titik rawan:

| # | Titik | Masalah | Dampak saat 10.000 eksemplar |
|---|---|---|---|
| P-01 | `Book::getAvailableStockAttribute()` (`backend-laravel/app/Models/Book.php:96-99`) | Memanggil `borrowings()->count()` per buku | N+1 → 100 query untuk 100 buku |
| P-02 | `Book::scopeAvailable()` (`backend-laravel/app/Models/Book.php:137-147`) | Subquery berkorelasi | Full scan `borrowings` per baris |
| P-03 | `getBorrowedCountAttribute()` (`backend-laravel/app/Models/Book.php:86-91`) | Query agregat per akses | Sama dengan P-01 |
| P-04 | `getAverageRatingAttribute()` | Query `avg()` per buku | N+1 |
| P-05 | `getFavoriteCountAttribute()` | Query `count()` per buku | N+1 |
| P-06 | Katalog tanpa paginasi konsisten | Beberapa endpoint mengembalikan semua | Payload besar |
| P-07 | `borrowings` tanpa index komposit | Query "pinjaman aktif per member" full scan | Lambat saat 100k baris |
| P-08 | Dashboard agregat (`backend-laravel/app/Http/Controllers/Api/DashboardController.php`) | Beberapa `COUNT(*)` terpisah | 8–12 query per muat |

Catatan tambahan: `web-staff-vite/src/components/common/DataTable.vue` melakukan paginasi **klien** atas `data`. Untuk daftar eksemplar 10.000 baris ini tidak layak — halaman baru harus paginasi server. Strategi cache turunan, index wajib, dan target query ada di `03-DATABASE-BACKEND-DESIGN.md` §Performa.

---

## 10. Requirement Bisnis

### 10.1 Problem statement (dari kode aktual)

Sistem saat ini memodelkan koleksi sebagai **satu baris `books` dengan kolom `stock` integer**.

| Lokasi | Isi | Konsekuensi |
|---|---|---|
| `backend-laravel/database/migrations/2024_01_02_000003_create_books_table.php` | `$table->integer('stock')->default(0);` | Tidak ada entitas eksemplar |
| `backend-laravel/app/Models/Book.php:96-99` | `available_stock = max(0, stock - borrowed_count)` | Ketersediaan = aritmetika, bukan fakta fisik |
| `backend-laravel/app/Models/Book.php:137-147` | `scopeAvailable()` pakai `whereRaw('stock > (SELECT COUNT(*) ...)')` | Logika ketersediaan tersebar & tidak bisa dilacak per eksemplar |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:141` | `if ($book->available_stock <= 0)` | Peminjaman tidak pernah menyebut eksemplar mana |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:308-310` | `if ($bookCondition === 'lost') $book->decrement('stock')` | Stok dimutasi manual; rawan drift |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:283-334` | `returnBook()` tidak memeriksa kondisi fisik per item | Tidak ada bukti kondisi |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:576-578` | `scanReturn()` cari peminjaman aktif **berdasarkan book_id saja** | Bisa mengembalikan pinjaman milik member lain |

Akibat operasional:

1. Tidak bisa menjawab "eksemplar nomor berapa yang dipinjam Budi?".
2. Tidak bisa membedakan 3 eksemplar Laskar Pelangi: 1 rusak berat, 2 baik.
3. Tidak bisa audit kehilangan/kerusakan per unit.
4. QR yang ada mengidentifikasi **judul** (`{"type":"book","id":1}`), bukan unit fisik — 5 eksemplar memakai QR identik.
5. Inspeksi koleksi, perawatan, dan penelusuran lokasi rak tidak mungkin dilakukan.

**Goal:** ubah model koleksi dari **stock-based** menjadi **copy-based**, tanpa memecah aplikasi menjadi dua sistem.

**Non-goals (fase ini):** tidak membuat aplikasi inventaris terpisah; tidak mengganti framework, arsitektur auth, atau modul denda; tidak menghapus data historis; tidak mewajibkan migrasi data master massal di luar cakupan yang bisa diverifikasi.

### 10.2 Aktor & hak (kondisi aktual + target)

| Aktor | Identitas aktual di kode | Platform | Kemampuan saat ini | Target |
|---|---|---|---|---|
| Visitor | Tanpa token | Mobile | Lihat katalog, cari, lihat ketersediaan | Sama + lihat jumlah eksemplar tersedia |
| Registered member | `users.role = 'member'` + baris `members` aktif | Mobile | Pinjam, perpanjang, ajukan kembali, denda, ulasan | Sama; **tidak** melihat data eksemplar internal |
| Staff / Petugas | `users.role IN ('petugas','staff')` | Web | Semua CRUD buku, konfirmasi, denda, laporan | + scan eksemplar, inspeksi, maintenance |
| Admin | `users.role = 'admin'` | Web | Sama dengan staff (tidak dibedakan) | + konfigurasi, bulk generate, retirement, audit |
| Tester | `users.role = 'tester'` | Mobile+Web | Bypass semua guard | Dipertahankan; **tidak** boleh dipakai di produksi |

Bukti role: `backend-laravel/app/Models/User.php:110-113` (`isAdmin()` mencakup `admin`, `petugas`, `staff`, `tester`), `backend-laravel/app/Http/Middleware/EnsureStaffOrAdmin.php`.

**GAP-01**: tidak ada pemisahan tegas staff vs admin di backend. Satu middleware `staff-only` memberi akses penuh ke 100+ route. Target desain memperkenalkan `admin-only` untuk operasi destruktif/konfigurasi — lihat `02-SYSTEM-DESIGN.md` §Keamanan.

### 10.3 BR-BOOK — Katalog judul

| ID | Requirement | Prioritas | Status awal |
|---|---|---|---|
| BR-BOOK-01 | Sistem menyimpan identitas bibliografis judul: title, author, publisher, publish_year, edition, category, synopsis, cover, pages, language | Must | Sebagian ada (`books`), **edition belum ada** |
| BR-BOOK-02 | ISBN **opsional** dan **tidak unik** | Must | **BLOKIR**: `isbn` NOT NULL + UNIQUE (`2024_01_02_000003`) |
| BR-BOOK-03 | Satu judul boleh punya banyak eksemplar | Must | Tidak ada |
| BR-BOOK-04 | Judul tidak boleh dihapus jika masih ada eksemplar aktif | Must | Hanya cek `borrowings` aktif |
| BR-BOOK-05 | Judul tanpa ISBN harus bisa didaftarkan dan dicari | Must | Tidak mungkin saat ini |

### 10.4 BR-COPY — Eksemplar fisik

| ID | Requirement | Prioritas |
|---|---|---|
| BR-COPY-01 | Setiap eksemplar punya identitas unik permanen yang tidak pernah berubah | Must |
| BR-COPY-02 | Identitas tercetak sebagai QR pada stiker fisik | Must |
| BR-COPY-03 | Eksemplar menyimpan kondisi fisik terpisah dari status sirkulasi | Must |
| BR-COPY-04 | Eksemplar menyimpan lokasi rak | Must |
| BR-COPY-05 | Eksemplar menyimpan info pengadaan (tanggal, sumber, harga) | Should |
| BR-COPY-06 | Eksemplar punya histori lengkap (status, kondisi, lokasi, peminjaman, inspeksi, maintenance) | Must |
| BR-COPY-07 | Eksemplar yang di-retire tetap menyimpan histori dan kode | Must |
| BR-COPY-08 | Kode eksemplar tidak pernah dipakai ulang | Must |
| BR-COPY-09 | Eksemplar bisa dicari lewat scan QR atau input kode manual | Must |

### 10.5 BR-CIRC — Sirkulasi

| ID | Requirement | Prioritas | Catatan |
|---|---|---|---|
| BR-CIRC-01 | Peminjaman mengikat eksemplar spesifik, bukan judul | Must | Perubahan inti |
| BR-CIRC-02 | Satu transaksi peminjaman dapat berisi beberapa eksemplar | Should | Lihat ADR-003 (batch, bukan tabel `loan_items`) |
| BR-CIRC-03 | Eksemplar yang sama tidak bisa dipinjam dua kali bersamaan | Must | Butuh row lock |
| BR-CIRC-04 | Eksemplar `maintenance`, `lost`, `retired` tidak bisa dipinjam | Must |
| BR-CIRC-05 | Status `overdue` dihitung dari `due_date`, bukan status eksemplar | Must | Menghindari status basi |
| BR-CIRC-06 | Pengembalian wajib mencatat kondisi fisik hasil pemeriksaan | Must |
| BR-CIRC-07 | Denda kerusakan/kehilangan hanya terbit setelah verifikasi staff | Must | Jangan otomatis dari selisih kondisi |
| BR-CIRC-08 | Perpanjangan tidak mengubah eksemplar | Must | Hanya `due_date` |
| BR-CIRC-09 | Reservasi/waitlist (antrean judul) **tidak diimplementasikan**; status `reserved` hanya kunci 24 jam pada satu eksemplar | Won't (fase ini) | Lihat ADR-009. Berbeda dari `reserved` sebagai kunci pinjaman. |

### 10.6 BR-INSP / BR-MAINT — Inspeksi & perawatan

| ID | Requirement | Prioritas |
|---|---|---|
| BR-INSP-01 | Admin dapat membuat sesi inspeksi dengan jadwal dan penugasan staff | Must |
| BR-INSP-02 | Staff memindai eksemplar satu per satu; sistem mencatat progres | Must |
| BR-INSP-03 | Eksemplar yang sedang dipinjam **tidak** otomatis dianggap hilang saat tidak ditemukan di rak | Must |
| BR-INSP-04 | Eksemplar tidak ditemukan menghasilkan temuan `not_found`, bukan perubahan status otomatis | Must |
| BR-MAINT-01 | Staff dapat membuat kasus maintenance dari inspeksi atau pengembalian | Must |
| BR-MAINT-02 | Maintenance punya status, penanggung jawab, biaya, dan foto sebelum/sesudah | Should |
| BR-MAINT-03 | Eksemplar selesai maintenance kembali ke `available` hanya lewat aksi eksplisit | Must |

### 10.7 BR-LABEL — Label & cetak

| ID | Requirement | Prioritas |
|---|---|---|
| BR-LABEL-01 | Cetak stiker satuan dan massal | Must |
| BR-LABEL-02 | Cetak ulang tidak membuat kode baru | Must |
| BR-LABEL-03 | Layout A4 dengan grid label 8×5 cm (default) dan 7×4 cm (alternatif) | Must |
| BR-LABEL-04 | QR minimal 300×300 px agar terbaca scanner ponsel | Must |

### 10.8 BR-AUDIT — Audit

| ID | Requirement | Prioritas |
|---|---|---|
| BR-AUDIT-01 | Setiap perubahan status/kondisi/lokasi eksemplar tercatat dengan aktor dan alasan | Must |
| BR-AUDIT-02 | Histori tidak boleh berupa kolom status terakhir saja | Must |
| BR-AUDIT-03 | Member tidak boleh melihat histori peminjam sebelumnya | Must |

### 10.9 RULE-01..RULE-10

| ID | Aturan | Sumber / alasan |
|---|---|---|
| RULE-01 | Batas pinjam per member diambil dari `membership_types.max_books` (fallback `members.type`) | `Member::getMaxBooksAllowed()` sudah begitu |
| RULE-02 | Durasi pinjam dari `membership_types.loan_duration_days` | `Member::getBorrowDuration()` |
| RULE-03 | Denda keterlambatan per hari dari `settings.fine_per_day` | `FineCalculatorService::buildLateCharge()` |
| RULE-04 | Member dengan tunggakan denda diblokir otomatis | `FineManagementService::syncMemberOutstandingFines()` |
| RULE-05 | Satu member tidak boleh meminjam **judul** yang sama dua kali bersamaan | `BorrowingController.php:146-153` — **dipertahankan** |
| RULE-06 | Maks perpanjangan dari `settings.max_extensions` (default 2) | `Mobile\BorrowingController::canExtend()` |
| RULE-07 | Buku terlambat tidak dapat diperpanjang | idem |
| RULE-08 | Eksemplar `lost` tetap dihitung sebagai "tidak tersedia" | pengganti `decrement('stock')` |
| RULE-09 | Kode eksemplar tidak boleh mengandung data pribadi | requirement QR |
| RULE-10 | QR bukan alat otorisasi; setiap endpoint tetap memeriksa token & policy | security |

### 10.10 Konflik keputusan lintas dokumen (hasil review)

Kontradiksi antar dokumen desain yang ditemukan saat review dan resolusinya. Ini **keputusan**, bukan temuan kode — detail implementasi ada di dokumen tujuan.

| # | Konflik keputusan | Resolusi | Dokumen tujuan |
|---|---|---|---|
| CR-1 | Jalur "hilang saat dipinjam" tidak bisa dieksekusi: `condition_in` tanpa `lost`, tetapi dokumen menulis `condition_in = 'lost'` | ADR-011: field `outcome ∈ {returned, lost}`; `condition_in` wajib NULL saat `outcome=lost`; `book_condition=lost` legacy dipetakan ke `outcome=lost` | `02-SYSTEM-DESIGN.md` §ADR-011 |
| CR-2 | Tidak ada jaminan double-loan di level DB (hanya `lockForUpdate`) | ADR-012: generated column `borrowings.active_copy_id` + `UNIQUE KEY uq_borrowings_active_copy`; error 1062 → `409 COPY_ALREADY_ON_LOAN` | `03-DATABASE-BACKEND-DESIGN.md` §Konkurensi |
| CR-3 | `available_stock`/`borrowed_count` berubah makna tanpa perubahan kode | Definisi resmi: keduanya **accessor yang menghitung `book_copies`**; pekerjaan dipindah ke F2, `ReportController` diperbaiki di F5 | `03-DATABASE-BACKEND-DESIGN.md` §Accessor |
| HI-1 | `reserved → maintenance` dilarang di tabel, diizinkan di diagram | Transisi dihapus dari diagram; jalur pengganti dua langkah (`reserved → available → maintenance`) | `02-SYSTEM-DESIGN.md` §Lifecycle |
| HI-2 | `InspectionPolicy::complete` admin di satu dokumen, staff di dokumen lain | `complete` = staff; `create`/`cancel` = admin | `02-SYSTEM-DESIGN.md` §Keamanan |
| HI-3 | `LabelPrintPolicy` tidak ada di dokumen keamanan; reprint pada `applied` merusak LB-03 | Matriks reprint: `pending\|damaged\|printed → printed`, `applied → tetap applied`; policy ditambahkan | `04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker |
| HI-4 | Tahap migrasi memfilter `label_status='applied'` padahal hasil backfill `pending` | Filter menjadi `label_status IN ('pending','applied')` | `03-DATABASE-BACKEND-DESIGN.md` §Migrasi data |
| HI-5 | `copy_inspections` tanpa kolom foto dan tanpa `updated_at` meski di-`upsert` | Tambah `photos JSON NULL` + `updated_at` | `03-DATABASE-BACKEND-DESIGN.md` §Skema |
| HI-6 | FK `borrowings` masih `ON DELETE CASCADE` | Kedua FK diubah ke `RESTRICT`; penonaktifan anggota via `members.is_active = false` | `03-DATABASE-BACKEND-DESIGN.md` §Skema |
| HI-7 | Matriks error tidak lengkap (17 vs 24 kode) | Katalog error kanonik 24 kode | `03-DATABASE-BACKEND-DESIGN.md` §API |
| HI-8 | Feature flag ditulis sebagai `.env` di satu dokumen, `settings` di dokumen lain | Satu sumber: `settings.book_copy_enabled` via `Setting::getBool()`, default `false` | `05-IMPLEMENTATION-ROADMAP.md` §Operasional |
| HI-9 | `pending_label` + kondisi buruk = jalan buntu | T-02b `pending_label → maintenance` + CD-06 | `02-SYSTEM-DESIGN.md` §Lifecycle |
| HI-10 | `not_found` pada eksemplar yang sedang dipinjam bisa menandai hilang | `result = not_found` hanya untuk `available`; status lain → `409 INVALID_INSPECTION_RESULT` | `03-DATABASE-BACKEND-DESIGN.md` §API |
| ME-2 | Jadwal retry deadlock berbeda antar dokumen | Disatukan: 4 percobaan, 50/150/400 ms, hanya untuk 1213/1205 | `03-DATABASE-BACKEND-DESIGN.md` §Error handling |
| ME-3 | Mobile disuruh mengirim `book_copy_id` padahal member tidak boleh tahu identitas unit | Server memilih eksemplar (ADR-009) | `04-APPLICATION-UI-UX-DESIGN.md` §Android |

Tidak ada koreksi yang ditolak. Tidak ada usulan yang menambah tabel baru — review menolak tiga tabel (`return_inspections`, `copy_investigations`, `loan_items`).

---

## 11. GAP / OPEN QUESTION (GAP-01..GAP-10)

| ID | Pertanyaan | Dampak bila tidak dijawab | Status di blueprint |
|---|---|---|---|
| GAP-01 | Apakah `petugas` boleh melakukan retirement eksemplar, atau hanya `admin`? | Menentukan middleware & UI | **Dijawab:** admin saja (`02-SYSTEM-DESIGN.md` §Keamanan). Tetap perlu konfirmasi pemilik. |
| GAP-02 | Berapa format kode yang disetujui: `PIP-EX-XXXX-XXXX` (16 char) atau `PIP-EX-{ULID}` (33 char)? | Mempengaruhi ukuran QR & label | **Dijawab sementara:** 16 char (ADR-001). Perlu persetujuan pustakawan. |
| GAP-03 | Apakah reservasi masuk scope? Saat ini **tidak ada** tabel/endpoint reservasi; FAQ mobile menjanjikan fitur ini | Ekspektasi pengguna tidak terpenuhi | **Dijawab:** tidak ada waitlist; `reserved` hanya kunci 24 jam (ADR-009). |
| GAP-04 | Apakah satu transaksi peminjaman harus multi-item? | Menentukan ADR-003 | **Dijawab:** ya, via `loan_batch_id` (ADR-003). |
| GAP-05 | Apakah perlu denda per-eksemplar (bukan per-peminjaman)? | Struktur `fine_cases` saat ini per borrowing | **Dijawab:** ya, `fine_cases.book_copy_id` (`03-DATABASE-BACKEND-DESIGN.md` §Denda). |
| GAP-06 | Sumber data jumlah eksemplar awal: apakah `books.stock` dianggap benar? | Kualitas data awal | **BLOKIR MIGRASI.** Belum dijawab. **[PERLU KEPUTUSAN PEMILIK]** |
| GAP-07 | Apakah lokasi rak sudah punya skema baku (mis. `A-01-03`)? | Desain `locations` | **Dijawab sementara:** `VARCHAR(20)` bebas; format baku belum. |
| GAP-08 | Retensi foto bukti kondisi: berapa lama? | Storage & privasi | **Dijawab sementara:** 1095 hari (`02-SYSTEM-DESIGN.md` §Integrasi modul). Perlu keputusan kebijakan. |
| GAP-09 | Apakah stiker perlu logo? Requirement menyatakan **tidak** memakai logo | Desain final | **Dijawab:** tanpa logo (`04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker). |
| GAP-10 | Target perangkat cetak: laser A4 atau thermal label? | Ukuran & margin PDF | **Dijawab sementara:** A4 laser, 80×50 mm (`04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker). Perlu verifikasi printer. |

Catatan tambahan dari review:

- ME-7: kolom "Status di blueprint" ditambahkan justru karena pembaca tidak tahu mana GAP yang sudah dijawab.
- GAP-06 adalah satu-satunya pertanyaan bisnis yang **masih memblokir migrasi data**. Bila tidak akurat: backfill tetap jalan, semua eksemplar `label_status = pending`, verifikasi fisik manual — lihat `05-IMPLEMENTATION-ROADMAP.md` §Gate.
- **[ASUMSI]** sampai GAP-02 disetujui pustakawan: `copy_code` 16 karakter dianggap final untuk perhitungan ukuran QR 300×300 px.

---

## 12. Bukti Lingkungan

### 12.1 Repositori

| Item | Nilai | Bukti |
|---|---|---|
| Root workspace | `C:\projekUkom-PinjamInPerpus` | — |
| Project dir | `pinjamin-perpus-app(1)` | — |
| Branch aktif | `feature/perubahan-kompleks-user` | `git branch --show-current` |
| HEAD | `a1b19bd` | `git log -1 --oneline` |
| Perubahan tak ter-commit saat audit | `backend-laravel/storage/backups/` (untracked), `mobileandroid/.kotlin/errors/*.log` (untracked) | `git status --short` |
| Perubahan source oleh pekerjaan ini | **tidak ada** | `git status --short` sebelum & sesudah |

### 12.2 Backend

| Komponen | Versi | Bukti |
|---|---|---|
| PHP | `^8.2` | `backend-laravel/composer.json` |
| Laravel Framework | `^12.0` | `backend-laravel/composer.json` |
| Laravel Sanctum | `^4.3` | `backend-laravel/composer.json` |
| simple-qrcode | `^4.2` | `backend-laravel/composer.json` (`simplesoftwareio/simple-qrcode`) |
| maatwebsite/excel | `^3.1` | `backend-laravel/composer.json` |
| PDF library | **tidak ada** | `backend-laravel/composer.json` tidak memuat dompdf/mpdf/snappy |
| Ekstensi PHP aktif | `gd`, `intl`, `mbstring`, `zip`, `bcmath` | `php -m` |
| Timezone aplikasi | `UTC` | `backend-laravel/config/app.php` |

> **Konsekuensi untuk cetak label:** QR generation tersedia (simple-qrcode → butuh `gd`), Excel export tersedia, **PDF belum**. Keputusan dependensi ada di `02-SYSTEM-DESIGN.md` ADR-006 dan tata letak di `04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker.

Inventaris kode backend:

| Lapisan | Jumlah file | Lokasi |
|---|---|---|
| Controller API | 25 | `backend-laravel/app/Http/Controllers/Api/` |
| Model Eloquent | 26 | `backend-laravel/app/Models/` |
| Service | 12 | `backend-laravel/app/Services/` |
| Repository | 2 | `backend-laravel/app/Repositories/` |
| Observer | 1 | `backend-laravel/app/Observers/BorrowingObserver.php` |
| Middleware kustom | 2 | `EnsureActiveMember.php`, `EnsureStaffOrAdmin.php` |
| Console command | 3 | `backend-laravel/app/Console/Commands/` |
| Migration | 41 | `backend-laravel/database/migrations/` |
| Route definition | ~210 deklarasi | `backend-laravel/routes/api.php` (452 baris) |

### 12.3 Mobile & Web

| Komponen | Versi / nilai | Bukti |
|---|---|---|
| Kotlin file | 61 | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/` |
| UI mobile | Jetpack Compose | `mobileandroid/build.gradle.kts` |
| QR scanner mobile | CameraX + ML Kit `17.3.0` | `mobileandroid/.../ui/components/CameraQrScanner.kt` |
| Endpoint dipakai mobile | 73 | `mobileandroid/.../data/remote/ApiService.kt` |
| Vue / Vite / TS | `^3.5.24` / `rolldown-vite@7.2.5` / `~5.9.3` | `web-staff-vite/package.json` |
| Pinia / Tailwind | `^2.3.0` / `^3.4.17` | `web-staff-vite/package.json` |
| qrcode.vue / xlsx | `^3.6.0` / `^0.18.5` | `web-staff-vite/package.json` |
| jspdf / jspdf-autotable | `^2.5.2` / `^3.8.4` | `web-staff-vite/package.json` |
| lucide-vue-next | `^0.469.0` | `web-staff-vite/package.json` |
| View web | 16 | `web-staff-vite/src/views/` |
| Service web | 16 | `web-staff-vite/src/services/` |

### 12.4 Data lokal

| Tabel | Baris |
|---|---|
| `books` | 15 |
| `borrowings` | 0 |
| `members` | 2 |
| `users` | 4 |
| `membership_types` | 4 |
| `fine_cases` | 0 |
| `book_comments`, `book_ratings` | 0 (**stale** — tanpa migration, tanpa model, jangan dipakai) |

### 12.5 Batasan lingkungan yang mempengaruhi desain

| Batasan | Konsekuensi desain |
|---|---|
| Kontrak API `stock`/`available_stock` dipakai mobile & web | Harus tetap ada sebagai nilai turunan (C-02) |
| QR lama beredar di stiker fisik | Resolver harus dual-format (C-05) |
| Tidak ada queue worker terverifikasi | Jangan bergantung pada job async untuk konsistensi stok |
| Timezone aplikasi `UTC`, operasi WIB | Semua perbandingan tanggal harus eksplisit (A-22, RR-06) |
| Tidak ada PDF library | Cetak label butuh keputusan dependensi (ADR-006) |
| Satu middleware `staff-only` | Perlu `admin-only` sebelum fitur destruktif (SEC-03) |
| `borrowings.book_id` NOT NULL | `book_copy_id` ditambahkan nullable, `book_id` dipertahankan (C-03) |
| `phpunit.xml` memakai sqlite `:memory:` | `lockForUpdate()` no-op → test konkurensi lolos palsu; butuh koneksi test MySQL |

---

## 13. Kesimpulan Audit & Implikasi ke Desain

### 13.1 Kesimpulan

1. Aplikasi **sudah** punya kerangka domain yang matang — jangan dibongkar.
2. Abstraksi fundamental yang hilang hanya satu: **eksemplar fisik**.
3. Semua masalah stok berakar pada `books.stock` sebagai sumber kebenaran.
4. Tipe frontend (`total_copies`, `available_copies`, `shelf_location`) sudah "menunggu" backend.
5. Risiko terbesar implementasi bukan skema, tapi **transisi data & kompatibilitas klien**.
6. Tiga bug penghalang harus diperbaiki sebelum skema disentuh: C-06 (`book_condition_borrow`), C-07 (`returnedTo`), C-10 (`ScanMode.LOGIN`) + SEC-01 (password di QR).
7. Audit tidak menemukan alasan untuk mengganti auth, modul denda, atau notifikasi — semuanya dipertahankan dengan penyesuaian minimal.

### 13.2 Implikasi ke desain (peta dokumen)

| Kebutuhan dari audit | Dokumen tujuan |
|---|---|
| Lifecycle eksemplar, workflow, edge case, ADR, keamanan desain, integrasi modul | `02-SYSTEM-DESIGN.md` |
| Skema, ERD, migrasi, model/service/controller, API, konkurensi, error handling, performa | `03-DATABASE-BACKEND-DESIGN.md` |
| Android, dashboard web, komponen UI, QR & stiker | `04-APPLICATION-UI-UX-DESIGN.md` |
| Testing, operasional, review, fase F0–F11, gate | `05-IMPLEMENTATION-ROADMAP.md` |

### 13.3 Gerbang sebelum implementasi

| # | Gerbang | Blokir apa |
|---|---|---|
| G-1 | **GAP-06 dijawab** — apakah `books.stock` akurat? | Kualitas data hasil backfill. Bila tidak akurat: backfill tetap jalan, semua eksemplar `label_status = pending`, verifikasi fisik manual |
| G-2 | **F0 selesai** — C-06, C-07, C-10, SEC-01 | Bug ini akan menutupi bug baru selama pengujian fitur eksemplar |
| G-3 | **Koneksi test MySQL** untuk I-10..I-14 dan I-27 | `phpunit.xml` memakai sqlite `:memory:`; `lockForUpdate()` no-op → test konkurensi lolos palsu |
| G-4 | **GAP-10 diverifikasi** — printer A4 laser tersedia | Tata letak label belum diuji pada perangkat nyata |
| G-5 | **Persetujuan pemilik** | Implementasi belum dimulai dan tidak akan dimulai tanpa persetujuan eksplisit |

### 13.4 Verdict audit

**READY WITH CONDITIONS.** Temuan audit konsisten dengan kode nyata; tidak ada kontradiksi enum yang tersisa setelah revisi desain; setiap transisi punya guard dan event; setiap error punya kode yang bisa dipetakan klien. Syarat wajib: G-1 (GAP-06), G-2 (F0), G-3 (MySQL test), G-5 (persetujuan pemilik).

---

## Sumber yang diserap

| File asli | Bagian yang diserap |
|---|---|
| `01-REPOSITORY-AUDIT.md` | §1 Identitas Repository; §2.1–2.6 Backend (stack, inventaris, modul, temuan A-01..A-23, skema aktual, enum aktual); §3 Android (stack + M-01..M-07); §4 Web (stack, struktur, W-01..W-08); §5 Ketergantungan lintas lapisan; §6 Hal yang tidak dapat diverifikasi (U-01..U-06); §7 Kesimpulan Audit |
| `02-CURRENT-SYSTEM-ARCHITECTURE.md` | §1 Topologi tiga lapisan (ASCII apa adanya); §2 Model autentikasi (satu tabel identitas, middleware, GAP-01, alur login); §3 Struktur route (ASCII apa adanya); §4.1–4.5 Alur data inti (ASCII apa adanya); §5 Diagram status `borrowings` (ASCII apa adanya); §6 Integrasi denda (ASCII apa adanya); §7 Notifikasi (ASCII apa adanya); §8 Batasan arsitektur |
| `03-BUSINESS-REQUIREMENTS.md` | §1 Problem statement; §2 Goal; §3 Non-goals; §4 Aktor & hak; §5.1–5.6 seluruh BR (BOOK, COPY, CIRC, INSP, MAINT, LABEL, AUDIT); §6 RULE-01..RULE-10; §7 Konflik C-01..C-12; §8 GAP-01..GAP-10 beserta kolom "Status di blueprint" |
| `16-SECURITY-AND-ACCESS-CONTROL.md` | §1 Model otorisasi aktual (predikat `User`); §2 tabel temuan SEC-01..SEC-12; §6.1 race condition (SEC-13); §11 Risiko residual RR-01..RR-06; §12 Di luar cakupan. **Tidak** diserap: §3–§5, §7–§10 (implementasi middleware/policy/QR/validasi/audit trail — milik `02-SYSTEM-DESIGN.md` dan `03-DATABASE-BACKEND-DESIGN.md`) |
| `17-PERFORMANCE-AND-SCALABILITY.md` | §1 Baseline kondisi aktual; §2 Titik rawan P-01..P-08; catatan paginasi klien `DataTable.vue` dari §6. **Tidak** diserap: §3–§11 (strategi cache, query target, index, estimasi beban, optimasi, monitoring — milik `03-DATABASE-BACKEND-DESIGN.md`) |
| `22-DESIGN-REVIEW.md` | §0 Metode; §2 CR-1, CR-2, CR-3; §3 HI-1..HI-10; §4 ME-2, ME-3, ME-7; §6 ringkasan koreksi (status diterapkan, penolakan tiga tabel); §8 Gerbang G-1..G-5; §9 Verdict; §10 Pernyataan batas. **Tidak** diserap: §1 checkpoint detail, §5 Minor, §7 log revisi per dokumen (milik `05-IMPLEMENTATION-ROADMAP.md` §Review) |
