# 📚 PinjamIn Perpus - Panduan Prompt Pengembangan Backend & API

> **Dokumen ini berisi kumpulan prompt yang terstruktur untuk pengembangan backend Laravel dan integrasi API dengan aplikasi Mobile Android dan Web Staff.**

---

## 📋 Daftar Isi

1. [Analisis Proyek](#analisis-proyek)
2. [Fase 1: Setup Database & Models](#fase-1-setup-database--models)
3. [Fase 2: Authentication System](#fase-2-authentication-system)
4. [Fase 3: API Backend - Books Management](#fase-3-api-backend---books-management)
5. [Fase 4: API Backend - Members Management](#fase-4-api-backend---members-management)
6. [Fase 5: API Backend - Borrowing System](#fase-5-api-backend---borrowing-system)
7. [Fase 6: API Backend - Confirmations & Approvals](#fase-6-api-backend---confirmations--approvals)
8. [Fase 7: API Backend - Notifications](#fase-7-api-backend---notifications)
9. [Fase 8: API Backend - Reports & Statistics](#fase-8-api-backend---reports--statistics)
10. [Fase 9: Integrasi Web Staff (Vue.js)](#fase-9-integrasi-web-staff-vuejs)
11. [Fase 10: Integrasi Mobile Android](#fase-10-integrasi-mobile-android)
12. [Fase 11: QR Code System](#fase-11-qr-code-system)
13. [Fase 12: Testing & Finalisasi](#fase-12-testing--finalisasi)

---

## Analisis Proyek

### Ringkasan Sistem
**PinjamIn Perpus** adalah sistem manajemen perpustakaan yang terdiri dari:

1. **Backend Laravel** - API RESTful untuk semua operasi
2. **Web Staff (Vue.js + Vite)** - Dashboard admin untuk staff perpustakaan
3. **Mobile Android (Kotlin + Jetpack Compose)** - Aplikasi untuk anggota perpustakaan

### Fitur Utama yang Perlu Diimplementasikan

#### Web Staff:
- Dashboard dengan statistik (total buku, member aktif, buku dipinjam, total denda)
- Manajemen Buku (CRUD, QR Code generation)
- Manajemen Member (CRUD, blokir/aktifkan, QR Code)
- Transaksi Peminjaman & Pengembalian
- Konfirmasi (request peminjaman via mobile, perpanjangan, pendaftaran member baru)
- Laporan & Export (Excel, PDF)
- Pengaturan Sistem

#### Mobile Android:
- Login & Register
- Home (Banner, kategori, buku populer, rekomendasi)
- Katalog Buku (pencarian, filter kategori)
- Detail Buku (deskripsi, review, ketersediaan)
- QR Scanner (peminjaman & pengembalian)
- Riwayat Peminjaman
- Notifikasi
- Profil User

---

## Fase 1: Setup Database & Models

### Prompt 1.1: Membuat Migration Database

```
Buatkan migration database Laravel untuk sistem perpustakaan "PinjamIn Perpus" dengan struktur berikut:

1. **Table `categories`**
   - id (primary key)
   - name (string, unique) - Contoh: Fiksi, Non-Fiksi, Sains, Sejarah, Teknologi, dll
   - icon (string, nullable) - nama icon material
   - description (text, nullable)
   - timestamps

2. **Table `books`**
   - id (primary key)
   - title (string)
   - author (string)
   - publisher (string)
   - publish_year (integer)
   - isbn (string, unique)
   - category_id (foreign key ke categories)
   - total_stock (integer, default 1)
   - available_stock (integer, default 1)
   - description (text, nullable)
   - cover_url (string, nullable)
   - pages (integer, nullable)
   - language (string, default 'Indonesia')
   - rating (decimal 2,1, default 0)
   - review_count (integer, default 0)
   - qr_code (string, nullable) - path ke file QR code
   - timestamps

3. **Table `member_types`**
   - id (primary key)
   - name (string) - Siswa, Mahasiswa, Dosen, Umum
   - max_books (integer) - maksimal buku yang bisa dipinjam
   - borrow_duration_days (integer) - durasi peminjaman dalam hari
   - timestamps

4. **Table `members`**
   - id (primary key)
   - user_id (foreign key ke users, nullable)
   - member_id_code (string, unique) - Format: M001, M002, dll
   - name (string)
   - email (string, unique)
   - phone (string)
   - address (text)
   - member_type_id (foreign key ke member_types)
   - status (enum: active, blocked, pending) default 'pending'
   - photo_url (string, nullable)
   - identity_card_url (string, nullable) - foto KTP/KTM
   - total_borrowed (integer, default 0)
   - current_borrowed (integer, default 0)
   - total_fines (decimal 10,2, default 0)
   - reading_points (integer, default 0)
   - timestamps

5. **Table `staff`**
   - id (primary key)
   - user_id (foreign key ke users)
   - name (string)
   - phone (string, nullable)
   - photo_url (string, nullable)
   - role (enum: admin, staff) default 'staff'
   - timestamps

6. **Table `borrowings`**
   - id (primary key)
   - member_id (foreign key ke members)
   - book_id (foreign key ke books)
   - borrow_date (date)
   - due_date (date)
   - return_date (date, nullable)
   - status (enum: active, returned, overdue) default 'active'
   - book_condition (enum: good, damaged, lost) default 'good'
   - fine_amount (decimal 10,2, default 0)
   - notes (text, nullable)
   - processed_by (foreign key ke staff, nullable)
   - timestamps

7. **Table `pending_loan_requests`** (Request peminjaman via QR scan di mobile)
   - id (primary key)
   - member_id (foreign key ke members)
   - book_id (foreign key ke books)
   - request_date (datetime)
   - status (enum: pending, confirmed, rejected) default 'pending'
   - notes (text, nullable)
   - processed_by (foreign key ke staff, nullable)
   - processed_at (datetime, nullable)
   - rejection_reason (text, nullable)
   - timestamps

8. **Table `extension_requests`** (Request perpanjangan peminjaman)
   - id (primary key)
   - borrowing_id (foreign key ke borrowings)
   - member_id (foreign key ke members)
   - book_id (foreign key ke books)
   - request_date (datetime)
   - current_due_date (date)
   - requested_due_date (date)
   - extension_days (integer)
   - reason (text, nullable)
   - status (enum: pending, approved, rejected) default 'pending'
   - processed_by (foreign key ke staff, nullable)
   - processed_at (datetime, nullable)
   - rejection_reason (text, nullable)
   - timestamps

9. **Table `pending_member_registrations`** (Pendaftaran member via mobile app)
   - id (primary key)
   - name (string)
   - email (string)
   - phone (string)
   - address (text)
   - member_type_id (foreign key ke member_types)
   - photo_url (string, nullable)
   - identity_card_url (string, nullable)
   - registration_date (datetime)
   - status (enum: pending, approved, rejected) default 'pending'
   - processed_by (foreign key ke staff, nullable)
   - processed_at (datetime, nullable)
   - rejection_reason (text, nullable)
   - timestamps

10. **Table `reviews`**
    - id (primary key)
    - book_id (foreign key ke books)
    - member_id (foreign key ke members)
    - rating (integer, 1-5)
    - comment (text, nullable)
    - likes (integer, default 0)
    - timestamps

11. **Table `notifications`**
    - id (primary key)
    - member_id (foreign key ke members, nullable)
    - staff_id (foreign key ke staff, nullable)
    - title (string)
    - message (text)
    - type (enum: due_reminder, borrow_success, return_success, new_book, promo, system, loan_request, extension_request, registration)
    - is_read (boolean, default false)
    - related_book_id (foreign key ke books, nullable)
    - related_borrowing_id (foreign key ke borrowings, nullable)
    - action_url (string, nullable)
    - timestamps

12. **Table `system_settings`**
    - id (primary key)
    - key (string, unique)
    - value (text)
    - description (text, nullable)
    - timestamps

13. **Table `banners`** (Untuk carousel di mobile app)
    - id (primary key)
    - title (string)
    - subtitle (string, nullable)
    - image_url (string)
    - tag (string, nullable)
    - tag_color (string, default 'primary')
    - is_active (boolean, default true)
    - order (integer, default 0)
    - link_url (string, nullable)
    - timestamps

Pastikan semua foreign key menggunakan `onDelete('cascade')` atau `onDelete('set null')` sesuai kebutuhan.
Gunakan best practice Laravel untuk penamaan dan struktur migration.
```

### Prompt 1.2: Membuat Eloquent Models

```
Buatkan Eloquent Models Laravel untuk semua table yang telah dibuat dengan ketentuan:

1. **Category Model** (`app/Models/Category.php`)
   - Relasi: hasMany ke Book
   - Fillable: name, icon, description

2. **Book Model** (`app/Models/Book.php`)
   - Relasi: belongsTo Category, hasMany Review, hasMany Borrowing
   - Fillable: semua kolom kecuali id dan timestamps
   - Accessor: getIsAvailableAttribute() - return available_stock > 0
   - Scope: scopeAvailable(), scopeByCategory(), scopeSearch()

3. **MemberType Model** (`app/Models/MemberType.php`)
   - Relasi: hasMany ke Member
   - Fillable: name, max_books, borrow_duration_days

4. **Member Model** (`app/Models/Member.php`)
   - Relasi: belongsTo User, belongsTo MemberType, hasMany Borrowing, hasMany Review, hasMany Notification
   - Fillable: semua kolom kecuali id dan timestamps
   - Scope: scopeActive(), scopeBlocked(), scopePending()
   - Method: canBorrow() - cek apakah member bisa meminjam (tidak blocked, tidak melebihi kuota)
   - Auto-generate member_id_code saat create

5. **Staff Model** (`app/Models/Staff.php`)
   - Relasi: belongsTo User, hasMany processed borrowings
   - Fillable: user_id, name, phone, photo_url, role

6. **Borrowing Model** (`app/Models/Borrowing.php`)
   - Relasi: belongsTo Member, belongsTo Book, belongsTo Staff (processedBy)
   - Fillable: semua kolom kecuali id dan timestamps
   - Accessor: getDaysRemainingAttribute(), getIsOverdueAttribute()
   - Scope: scopeActive(), scopeOverdue(), scopeReturned()

7. **PendingLoanRequest Model** (`app/Models/PendingLoanRequest.php`)
   - Relasi: belongsTo Member, belongsTo Book, belongsTo Staff (processedBy)
   - Fillable: semua kolom kecuali id dan timestamps
   - Scope: scopePending()

8. **ExtensionRequest Model** (`app/Models/ExtensionRequest.php`)
   - Relasi: belongsTo Borrowing, belongsTo Member, belongsTo Book, belongsTo Staff
   - Fillable: semua kolom kecuali id dan timestamps
   - Scope: scopePending()

9. **PendingMemberRegistration Model** (`app/Models/PendingMemberRegistration.php`)
   - Relasi: belongsTo MemberType, belongsTo Staff (processedBy)
   - Fillable: semua kolom kecuali id dan timestamps
   - Scope: scopePending()

10. **Review Model** (`app/Models/Review.php`)
    - Relasi: belongsTo Book, belongsTo Member
    - Fillable: book_id, member_id, rating, comment, likes

11. **Notification Model** (`app/Models/Notification.php`)
    - Relasi: belongsTo Member, belongsTo Staff, belongsTo Book, belongsTo Borrowing
    - Fillable: semua kolom kecuali id dan timestamps
    - Scope: scopeUnread(), scopeForMember(), scopeForStaff()

12. **SystemSetting Model** (`app/Models/SystemSetting.php`)
    - Fillable: key, value, description
    - Static method: get(key), set(key, value)

13. **Banner Model** (`app/Models/Banner.php`)
    - Fillable: semua kolom kecuali id dan timestamps
    - Scope: scopeActive()

Gunakan type hints, PHPDoc comments, dan best practice Laravel.
```

### Prompt 1.3: Membuat Database Seeder

```
Buatkan Database Seeder untuk sistem perpustakaan dengan data awal yang realistis:

1. **CategorySeeder** - Buat 10 kategori:
   - Fiksi, Non-Fiksi, Sains, Sejarah, Teknologi, Sastra, Pendidikan, Biografi, Bisnis, Self-Help

2. **MemberTypeSeeder** - Buat 4 tipe member:
   - Siswa: max 2 buku, durasi 7 hari
   - Mahasiswa: max 3 buku, durasi 14 hari
   - Dosen: max 5 buku, durasi 30 hari
   - Umum: max 2 buku, durasi 7 hari

3. **BookSeeder** - Buat 20 buku dengan data realistis (contoh buku Indonesia):
   - Laskar Pelangi, Bumi Manusia, Filosofi Teras, Atomic Habits, Sapiens, dll
   - Include cover URL dari Unsplash atau placeholder

4. **UserSeeder** - Buat user untuk testing:
   - 1 Admin staff
   - 2 Staff biasa
   - 30 Member dengan berbagai tipe

5. **StaffSeeder** - Link ke user staff

6. **MemberSeeder** - Buat 30 member dengan data realistis (nama Indonesia)

7. **BorrowingSeeder** - Buat sample peminjaman:
   - 10 peminjaman aktif
   - 15 peminjaman yang sudah dikembalikan
   - 5 peminjaman overdue

8. **ReviewSeeder** - Buat 20 review untuk berbagai buku

9. **NotificationSeeder** - Buat sample notifikasi

10. **BannerSeeder** - Buat 3-5 banner untuk carousel

11. **SystemSettingSeeder** - Buat pengaturan default:
    - borrow_duration: 7
    - fine_per_day: 1000
    - max_extension_days: 7
    - email_notifications: true

Buat DatabaseSeeder yang memanggil semua seeder dalam urutan yang benar.
```

---

## Fase 2: Authentication System

### Prompt 2.1: Setup Laravel Sanctum untuk API Authentication

```
Buatkan sistem autentikasi API menggunakan Laravel Sanctum dengan ketentuan:

1. **Install & Konfigurasi Sanctum**
   - Setup untuk SPA (web staff) dan Mobile Token authentication

2. **AuthController** (`app/Http/Controllers/Api/AuthController.php`)
   Endpoints yang diperlukan:

   a. **POST /api/auth/login** (untuk member mobile)
      - Request: email, password
      - Response: user data + token + member data
      - Validasi status member (active/blocked/pending)

   b. **POST /api/auth/register** (untuk member mobile - pending approval)
      - Request: name, email, password, phone, address, member_type_id, photo (file), identity_card (file)
      - Buat PendingMemberRegistration record
      - Response: success message + pending status

   c. **POST /api/auth/staff/login** (untuk staff web)
      - Request: email, password
      - Response: user data + token + staff data
      - Validasi role staff

   d. **POST /api/auth/logout**
      - Revoke current token
      - Response: success message

   e. **GET /api/auth/me**
      - Response: current authenticated user data dengan relasi (member/staff)

   f. **POST /api/auth/refresh**
      - Refresh token
      - Response: new token

   g. **POST /api/auth/change-password**
      - Request: current_password, new_password, new_password_confirmation
      - Response: success message

3. **Middleware**
   - Buat middleware untuk cek role staff (admin/staff)
   - Buat middleware untuk cek status member

4. **Form Requests**
   - LoginRequest
   - RegisterRequest
   - ChangePasswordRequest

Pastikan semua response menggunakan format JSON yang konsisten dengan struktur:
{
  "success": true/false,
  "message": "...",
  "data": {...}
}
```

---

## Fase 3: API Backend - Books Management

### Prompt 3.1: Books API Endpoints

```
Buatkan BookController dengan API endpoints lengkap untuk manajemen buku:

**Controller:** `app/Http/Controllers/Api/BookController.php`

1. **GET /api/books** - List semua buku
   - Query params: 
     - search (judul/author/isbn)
     - category_id
     - available_only (boolean)
     - sort_by (title, author, rating, created_at)
     - sort_order (asc/desc)
     - per_page (pagination)
   - Response: paginated books dengan relasi category

2. **GET /api/books/{id}** - Detail buku
   - Response: book dengan relasi category, reviews (latest 5), statistics
   - Include: is_available, average_rating, total_borrowed

3. **POST /api/books** - Tambah buku baru (staff only)
   - Request: title, author, publisher, publish_year, isbn, category_id, total_stock, description, cover (file), pages, language
   - Auto-generate QR Code saat create
   - Response: created book

4. **PUT /api/books/{id}** - Update buku (staff only)
   - Request: same as create (optional fields)
   - Response: updated book

5. **DELETE /api/books/{id}** - Hapus buku (admin only)
   - Validasi: tidak bisa hapus jika ada peminjaman aktif
   - Response: success message

6. **GET /api/books/{id}/qr-code** - Generate/Get QR Code
   - Response: QR code image atau URL

7. **GET /api/books/popular** - Buku terpopuler
   - Berdasarkan review_count dan rating
   - Limit: 10 buku

8. **GET /api/books/recommended** - Buku rekomendasi
   - Berdasarkan rating tertinggi dan ketersediaan
   - Limit: 10 buku

9. **GET /api/books/new-arrivals** - Buku terbaru
   - Berdasarkan created_at
   - Limit: 10 buku

10. **GET /api/books/by-isbn/{isbn}** - Cari buku by ISBN
    - Untuk QR scan di mobile
    - Response: book detail

**Resource:** `app/Http/Resources/BookResource.php`
- Transform book data dengan format konsisten
- Include computed fields: is_available, category_name

**Form Requests:**
- StoreBookRequest
- UpdateBookRequest

Gunakan Repository Pattern jika memungkinkan.
```

### Prompt 3.2: Categories API

```
Buatkan CategoryController dengan endpoints:

**Controller:** `app/Http/Controllers/Api/CategoryController.php`

1. **GET /api/categories** - List semua kategori
   - Response: categories dengan book_count

2. **GET /api/categories/{id}** - Detail kategori
   - Response: category dengan books (paginated)

3. **POST /api/categories** - Tambah kategori (admin only)
   - Request: name, icon, description

4. **PUT /api/categories/{id}** - Update kategori (admin only)

5. **DELETE /api/categories/{id}** - Hapus kategori (admin only)
   - Validasi: tidak bisa hapus jika ada buku dalam kategori

**Resource:** `app/Http/Resources/CategoryResource.php`
```

---

## Fase 4: API Backend - Members Management

### Prompt 4.1: Members API Endpoints

```
Buatkan MemberController dengan API endpoints lengkap:

**Controller:** `app/Http/Controllers/Api/MemberController.php`

1. **GET /api/members** - List semua member (staff only)
   - Query params:
     - search (name/email/member_id_code)
     - status (active/blocked/pending)
     - member_type_id
     - has_fines (boolean)
     - per_page
   - Response: paginated members

2. **GET /api/members/{id}** - Detail member
   - Response: member dengan:
     - member_type
     - active_borrowings
     - borrowing_history (latest 10)
     - total_fines
     - statistics (total_borrowed, etc)

3. **POST /api/members** - Tambah member baru (staff only)
   - Request: name, email, phone, address, member_type_id, photo (file)
   - Auto-generate member_id_code
   - Auto-create user account
   - Response: created member

4. **PUT /api/members/{id}** - Update member (staff only)
   - Request: updateable fields
   - Response: updated member

5. **DELETE /api/members/{id}** - Hapus member (admin only)
   - Validasi: tidak bisa hapus jika ada peminjaman aktif
   - Soft delete atau hard delete dengan konfirmasi

6. **POST /api/members/{id}/toggle-status** - Block/Unblock member (staff only)
   - Toggle antara 'active' dan 'blocked'
   - Response: updated status

7. **GET /api/members/{id}/qr-code** - Generate/Get QR Code member
   - Response: QR code dengan data member_id_code

8. **GET /api/members/{id}/borrowings** - Riwayat peminjaman member
   - Query params: status, per_page
   - Response: paginated borrowings

9. **POST /api/members/{id}/pay-fines** - Bayar denda (staff only)
   - Request: amount
   - Response: updated fines

10. **GET /api/members/by-code/{code}** - Cari member by member_id_code
    - Untuk QR scan di staff web
    - Response: member detail

**Resources:**
- MemberResource
- MemberDetailResource (with relations)

**Form Requests:**
- StoreMemberRequest
- UpdateMemberRequest
```

### Prompt 4.2: Member Types API

```
Buatkan MemberTypeController dengan endpoints:

1. **GET /api/member-types** - List semua tipe member
2. **GET /api/member-types/{id}** - Detail tipe member
3. **POST /api/member-types** - Tambah tipe (admin only)
4. **PUT /api/member-types/{id}** - Update tipe (admin only)
5. **DELETE /api/member-types/{id}** - Hapus tipe (admin only)

Include: max_books, borrow_duration_days, member_count
```

---

## Fase 5: API Backend - Borrowing System

### Prompt 5.1: Borrowing API Endpoints

```
Buatkan BorrowingController dengan API endpoints untuk sistem peminjaman:

**Controller:** `app/Http/Controllers/Api/BorrowingController.php`

1. **GET /api/borrowings** - List peminjaman (staff only)
   - Query params:
     - status (active/returned/overdue)
     - member_id
     - book_id
     - date_from, date_to
     - overdue_only (boolean)
     - per_page
   - Response: paginated borrowings dengan member & book info

2. **GET /api/borrowings/{id}** - Detail peminjaman
   - Response: borrowing dengan semua relasi

3. **POST /api/borrowings** - Buat peminjaman baru (staff only)
   - Request: member_id, book_id, notes (optional)
   - Validasi:
     - Member status active
     - Member belum melebihi kuota pinjam
     - Buku tersedia
   - Auto-calculate due_date berdasarkan member_type
   - Update book available_stock
   - Response: created borrowing

4. **POST /api/borrowings/{id}/return** - Proses pengembalian (staff only)
   - Request: book_condition (good/damaged/lost), return_date (optional, default today)
   - Auto-calculate fine jika overdue atau kondisi buku buruk
   - Update book available_stock
   - Update member statistics
   - Create notification untuk member
   - Response: updated borrowing dengan fine info

5. **POST /api/borrowings/{id}/extend** - Perpanjangan oleh staff
   - Request: extension_days
   - Validasi: buku tidak sedang direservasi orang lain
   - Response: updated borrowing

6. **GET /api/borrowings/active** - List peminjaman aktif
   - Response: active borrowings dengan sorting by due_date

7. **GET /api/borrowings/overdue** - List peminjaman overdue
   - Response: overdue borrowings

8. **GET /api/borrowings/statistics** - Statistik peminjaman
   - Response: total_active, total_overdue, total_returned_today, total_fines_today

**Business Logic - BorrowingService:**
- calculateDueDate(member)
- calculateFine(borrowing, returnDate, bookCondition)
- checkMemberCanBorrow(member)
- checkBookAvailable(book)
- processReturn(borrowing, condition, returnDate)
- updateBookStock(book, operation)
- updateMemberStatistics(member, operation)

**Observer - BorrowingObserver:**
- created: update book stock, send notification
- updated: handle status changes

Fine calculation rules:
- Overdue: Rp 1.000 per hari (configurable via system_settings)
- Damaged: Rp 10.000 tambahan
- Lost: Rp 50.000 tambahan

**Resources:**
- BorrowingResource
- BorrowingDetailResource
```

### Prompt 5.2: Member Borrowing API (untuk Mobile App)

```
Buatkan MemberBorrowingController untuk akses member di mobile app:

**Controller:** `app/Http/Controllers/Api/Member/BorrowingController.php`

1. **GET /api/member/borrowings** - Riwayat peminjaman member yang login
   - Query params: status, per_page
   - Response: borrowings milik member yang login

2. **GET /api/member/borrowings/active** - Peminjaman aktif member
   - Response: active borrowings dengan days_remaining, is_overdue

3. **GET /api/member/borrowings/{id}** - Detail peminjaman
   - Validasi: hanya bisa lihat milik sendiri

4. **POST /api/member/borrowings/request** - Request peminjaman via QR scan
   - Request: book_id (dari QR scan)
   - Validasi:
     - Member dapat meminjam
     - Buku tersedia
   - Buat PendingLoanRequest
   - Response: request created, waiting for staff confirmation

5. **POST /api/member/borrowings/{id}/request-extension** - Request perpanjangan
   - Request: extension_days, reason (optional)
   - Buat ExtensionRequest
   - Response: request created

6. **GET /api/member/borrowings/can-borrow** - Cek apakah bisa meminjam
   - Response: 
     - can_borrow: boolean
     - current_borrowed: int
     - max_books: int
     - reason: string (jika tidak bisa)

Routes harus menggunakan middleware auth:sanctum dan verified member.
```

---

## Fase 6: API Backend - Confirmations & Approvals

### Prompt 6.1: Pending Loan Requests API

```
Buatkan PendingLoanRequestController untuk staff mengelola request peminjaman:

**Controller:** `app/Http/Controllers/Api/PendingLoanRequestController.php`

1. **GET /api/pending-loans** - List semua pending loan requests
   - Query params: status, member_id, book_id, per_page
   - Response: paginated requests dengan member & book info

2. **GET /api/pending-loans/{id}** - Detail request
   - Response: request dengan semua relasi

3. **POST /api/pending-loans/{id}/confirm** - Konfirmasi/approve request
   - Validasi:
     - Status masih pending
     - Member masih bisa meminjam
     - Buku masih tersedia
   - Buat Borrowing baru
   - Update request status = confirmed
   - Send notification ke member
   - Response: created borrowing

4. **POST /api/pending-loans/{id}/reject** - Tolak request
   - Request: rejection_reason
   - Update request status = rejected
   - Send notification ke member
   - Response: updated request

5. **GET /api/pending-loans/count** - Jumlah pending requests
   - Response: count untuk badge notification di sidebar

Include timestamps processed_at dan processed_by untuk audit trail.
```

### Prompt 6.2: Extension Requests API

```
Buatkan ExtensionRequestController untuk staff mengelola request perpanjangan:

**Controller:** `app/Http/Controllers/Api/ExtensionRequestController.php`

1. **GET /api/extension-requests** - List semua extension requests
   - Query params: status, member_id, per_page
   - Response: paginated requests

2. **GET /api/extension-requests/{id}** - Detail request

3. **POST /api/extension-requests/{id}/approve** - Approve perpanjangan
   - Validasi: borrowing masih aktif
   - Update borrowing due_date
   - Update request status = approved
   - Send notification ke member
   - Response: updated borrowing

4. **POST /api/extension-requests/{id}/reject** - Tolak perpanjangan
   - Request: rejection_reason
   - Update request status = rejected
   - Send notification ke member

5. **GET /api/extension-requests/count** - Jumlah pending requests
```

### Prompt 6.3: Pending Member Registrations API

```
Buatkan PendingRegistrationController untuk staff mengelola pendaftaran member:

**Controller:** `app/Http/Controllers/Api/PendingRegistrationController.php`

1. **GET /api/pending-registrations** - List semua pending registrations
   - Query params: status, member_type_id, per_page
   - Response: paginated registrations

2. **GET /api/pending-registrations/{id}** - Detail registration
   - Include: photo_url, identity_card_url untuk verifikasi

3. **POST /api/pending-registrations/{id}/approve** - Approve registration
   - Buat User baru
   - Buat Member baru dengan status active
   - Update registration status = approved
   - Send welcome notification/email ke member
   - Response: created member

4. **POST /api/pending-registrations/{id}/reject** - Tolak registration
   - Request: rejection_reason
   - Update registration status = rejected
   - Send notification ke email pendaftar
   - Response: updated registration

5. **GET /api/pending-registrations/count** - Jumlah pending

**Service - RegistrationApprovalService:**
- createUserFromRegistration(registration)
- createMemberFromRegistration(registration, user)
- sendWelcomeNotification(member)
- sendRejectionNotification(registration, reason)
```

---

## Fase 7: API Backend - Notifications

### Prompt 7.1: Notifications API

```
Buatkan NotificationController untuk sistem notifikasi:

**Controller:** `app/Http/Controllers/Api/NotificationController.php`

**Untuk Member (Mobile App):**

1. **GET /api/member/notifications** - List notifikasi member
   - Query params: is_read (boolean), type, per_page
   - Response: paginated notifications

2. **GET /api/member/notifications/unread-count** - Jumlah unread
   - Response: { count: number }

3. **POST /api/member/notifications/{id}/read** - Tandai sudah dibaca
   - Response: updated notification

4. **POST /api/member/notifications/read-all** - Tandai semua sudah dibaca

5. **DELETE /api/member/notifications/{id}** - Hapus notifikasi

**Untuk Staff (Web):**

6. **GET /api/staff/notifications** - List notifikasi staff
   - Include: new loan requests, extension requests, new registrations
   - Query params: type, per_page

7. **GET /api/staff/notifications/summary** - Summary untuk dashboard
   - Response: {
       pending_loans: number,
       pending_extensions: number,
       pending_registrations: number,
       overdue_borrowings: number
     }

**Notification Service:**
Buat NotificationService untuk mengirim notifikasi:

- sendBorrowingSuccessNotification(member, borrowing)
- sendReturnSuccessNotification(member, borrowing)
- sendDueReminderNotification(member, borrowing)
- sendOverdueNotification(member, borrowing)
- sendLoanRequestNotification(staff, request)
- sendExtensionRequestNotification(staff, request)
- sendRegistrationApprovedNotification(member)
- sendRegistrationRejectedNotification(email, reason)
- sendNewBookNotification(members, book) - untuk semua member aktif

**Scheduler:**
Buat scheduled task untuk:
- Kirim due reminder H-1 jatuh tempo (daily)
- Update status overdue untuk borrowings yang lewat jatuh tempo (daily)
- Kirim reminder overdue setiap 3 hari
```

---

## Fase 8: API Backend - Reports & Statistics

### Prompt 8.1: Dashboard & Statistics API

```
Buatkan DashboardController untuk statistik dan laporan:

**Controller:** `app/Http/Controllers/Api/DashboardController.php`

1. **GET /api/dashboard/stats** - Statistik utama
   - Response: {
       total_books: number,
       total_members: number,
       active_members: number,
       total_borrowings: number,
       active_borrowings: number,
       overdue_borrowings: number,
       total_fines: number,
       total_fines_today: number,
       books_change: percentage (vs last month),
       members_change: percentage,
       borrowings_change: percentage
     }

2. **GET /api/dashboard/borrowing-trends** - Tren peminjaman
   - Query params: period (7days, 30days, 90days, 365days)
   - Response: array of { date, borrowed, returned }

3. **GET /api/dashboard/category-distribution** - Distribusi kategori
   - Response: array of { category, count, percentage }

4. **GET /api/dashboard/top-books** - Buku terpopuler
   - Query params: limit (default 10)
   - Response: array of { book, borrow_count }

5. **GET /api/dashboard/top-members** - Member paling aktif
   - Query params: limit (default 10)
   - Response: array of { member, borrow_count }

6. **GET /api/dashboard/recent-activities** - Aktivitas terbaru
   - Query params: limit (default 10)
   - Response: array of recent borrowings/returns

**Reports Controller:**

7. **GET /api/reports/borrowings** - Data untuk export peminjaman
   - Query params: date_from, date_to, status
   - Response: detailed borrowings data

8. **GET /api/reports/books** - Data untuk export buku
   - Response: all books data

9. **GET /api/reports/members** - Data untuk export member
   - Response: all members data

10. **GET /api/reports/fines** - Data untuk laporan denda
    - Query params: date_from, date_to, paid_only
    - Response: fines data grouped by member

11. **GET /api/reports/export/{type}** - Export ke Excel/PDF
    - type: borrowings, books, members, fines
    - Query params: format (excel/pdf), filters
    - Response: file download

**Use Cache untuk statistik yang sering diakses:**
- Cache stats selama 5 menit
- Clear cache saat ada perubahan data
```

---

## Fase 9: Integrasi Web Staff (Vue.js)

### Prompt 9.1: Setup API Service & Axios

```
Buatkan setup integrasi API untuk web staff Vue.js:

1. **Konfigurasi Axios** (`src/services/api.ts`)
   - Base URL ke backend Laravel
   - Interceptors untuk:
     - Attach authorization token
     - Handle 401 errors (redirect ke login)
     - Handle errors secara global
   - Response transform

2. **API Services:**

   a. **AuthService** (`src/services/authService.ts`)
      - login(email, password)
      - logout()
      - getCurrentUser()
      - refreshToken()
      - changePassword()

   b. **BookService** (`src/services/bookService.ts`)
      - getBooks(params)
      - getBook(id)
      - createBook(data)
      - updateBook(id, data)
      - deleteBook(id)
      - getPopularBooks()
      - getBookQRCode(id)

   c. **MemberService** (`src/services/memberService.ts`)
      - getMembers(params)
      - getMember(id)
      - createMember(data)
      - updateMember(id, data)
      - deleteMember(id)
      - toggleStatus(id)
      - getMemberQRCode(id)
      - payFines(id, amount)

   d. **BorrowingService** (`src/services/borrowingService.ts`)
      - getBorrowings(params)
      - getBorrowing(id)
      - createBorrowing(data)
      - processReturn(id, data)
      - getActiveBorrowings()
      - getOverdueBorrowings()

   e. **ConfirmationService** (`src/services/confirmationService.ts`)
      - getPendingLoans()
      - confirmLoan(id)
      - rejectLoan(id, reason)
      - getExtensionRequests()
      - approveExtension(id)
      - rejectExtension(id, reason)
      - getPendingRegistrations()
      - approveRegistration(id)
      - rejectRegistration(id, reason)

   f. **DashboardService** (`src/services/dashboardService.ts`)
      - getStats()
      - getBorrowingTrends(period)
      - getCategoryDistribution()
      - getTopBooks()
      - getRecentActivities()

   g. **ReportService** (`src/services/reportService.ts`)
      - exportBorrowings(format, filters)
      - exportBooks(format)
      - exportMembers(format)
      - exportFines(format, filters)

   h. **SettingsService** (`src/services/settingsService.ts`)
      - getSettings()
      - updateSettings(data)

   i. **NotificationService** (`src/services/notificationService.ts`)
      - getNotifications()
      - getNotificationSummary()
      - markAsRead(id)

3. **Pinia Stores Update:**
   Modifikasi stores yang ada untuk menggunakan API services:
   - authStore: gunakan AuthService
   - mockDataStore: ganti jadi real data dari API

Gunakan TypeScript dengan proper typing untuk semua services.
```

### Prompt 9.2: Update Pinia Stores untuk API Integration

```
Update semua Pinia stores di web staff untuk menggunakan real API:

1. **Auth Store** (`src/stores/auth.ts`)
   - Replace mock login dengan API call
   - Handle token storage di localStorage
   - Implement auto-refresh token
   - Handle unauthorized redirects

2. **Books Store** (`src/stores/books.ts`) - BARU
   - State: books, selectedBook, loading, error
   - Actions: fetchBooks, fetchBook, createBook, updateBook, deleteBook
   - Getters: booksByCategory, availableBooks

3. **Members Store** (`src/stores/members.ts`) - BARU
   - State: members, selectedMember, loading, error
   - Actions: fetchMembers, fetchMember, createMember, updateMember, deleteMember, toggleStatus
   - Getters: activeMembers, blockedMembers

4. **Borrowings Store** (`src/stores/borrowings.ts`) - BARU
   - State: borrowings, activeBorrowings, overdueBorrowings, loading, error
   - Actions: fetchBorrowings, createBorrowing, processReturn
   - Getters: computed lists

5. **Confirmations Store** (`src/stores/confirmations.ts`) - BARU
   - State: pendingLoans, extensionRequests, pendingRegistrations, loading
   - Actions: fetch all, confirm/reject actions
   - Getters: counts for badges

6. **Dashboard Store** (`src/stores/dashboard.ts`) - BARU
   - State: stats, borrowingTrends, categoryDistribution, topBooks, recentActivities
   - Actions: fetchDashboardData, refreshStats
   - Auto-refresh setiap 5 menit

7. **Settings Store** - Update
   - Replace localStorage dengan API

Semua stores harus:
- Handle loading states
- Handle errors dengan proper error messages
- Use try-catch dengan error handling
- Implement optimistic updates jika sesuai
```

### Prompt 9.3: Update Vue Components untuk API

```
Update semua Vue components di web staff untuk menggunakan real API data:

1. **DashboardView.vue**
   - Fetch data dari dashboard store
   - Show loading skeleton saat fetch
   - Implement auto-refresh
   - Error handling dengan retry

2. **BooksView.vue**
   - Fetch books dari books store
   - Implement search & filter yang memanggil API
   - Handle pagination
   - Loading states untuk CRUD operations

3. **MembersView.vue**
   - Fetch members dari members store
   - Implement search & filter
   - Handle pagination
   - QR Code generation dari API

4. **TransactionsView.vue**
   - Fetch borrowings dari borrowings store
   - Create borrowing via API
   - Process return via API
   - Real-time update after operations

5. **ConfirmationsView.vue**
   - Fetch pending requests dari confirmations store
   - Confirm/Reject via API
   - Real-time badge updates
   - Handle approval workflows

6. **ReportsView.vue**
   - Fetch data dari reports API
   - Export ke Excel/PDF via API endpoint
   - Download file dari response

7. **LoginView.vue**
   - Login via auth store
   - Handle login errors
   - Redirect setelah sukses

8. **MainLayout.vue / TheSidebar.vue**
   - Show notification badges dari API
   - Real-time updates untuk pending counts

Implementasi Error Boundary component untuk handle errors secara graceful.
Implementasi Toast notifications untuk feedback user.
```

---

## Fase 10: Integrasi Mobile Android

### Prompt 10.1: Setup Retrofit & API Layer

```
Buatkan setup integrasi API untuk mobile Android dengan Kotlin:

1. **Dependencies** - Update `build.gradle.kts`
   - Retrofit 2
   - OkHttp3 dengan logging interceptor
   - Moshi/Gson untuk JSON parsing
   - Coroutines adapter

2. **API Configuration** (`data/remote/ApiConfig.kt`)
   - Base URL configuration
   - OkHttp client dengan:
     - Auth interceptor (attach token)
     - Logging interceptor
     - Timeout configuration
   - Retrofit instance

3. **API Service Interfaces:**

   a. **AuthApiService** (`data/remote/api/AuthApiService.kt`)
      - login(email, password): Response<LoginResponse>
      - register(RegisterRequest): Response<RegisterResponse>
      - logout(): Response<Unit>
      - getCurrentUser(): Response<UserResponse>

   b. **BookApiService** (`data/remote/api/BookApiService.kt`)
      - getBooks(search, category, page): Response<PaginatedResponse<Book>>
      - getBook(id): Response<Book>
      - getBookByIsbn(isbn): Response<Book>
      - getPopularBooks(): Response<List<Book>>
      - getRecommendedBooks(): Response<List<Book>>
      - getCategories(): Response<List<Category>>

   c. **BorrowingApiService** (`data/remote/api/BorrowingApiService.kt`)
      - getMyBorrowings(status): Response<List<Borrowing>>
      - getActiveBorrowings(): Response<List<Borrowing>>
      - requestBorrow(bookId): Response<PendingLoanRequest>
      - requestExtension(borrowingId, days, reason): Response<ExtensionRequest>
      - canBorrow(): Response<CanBorrowResponse>

   d. **NotificationApiService** (`data/remote/api/NotificationApiService.kt`)
      - getNotifications(): Response<List<Notification>>
      - getUnreadCount(): Response<CountResponse>
      - markAsRead(id): Response<Unit>
      - markAllAsRead(): Response<Unit>

   e. **UserApiService** (`data/remote/api/UserApiService.kt`)
      - getProfile(): Response<UserProfile>
      - updateProfile(data): Response<UserProfile>
      - changePassword(data): Response<Unit>

   f. **ReviewApiService** (`data/remote/api/ReviewApiService.kt`)
      - getBookReviews(bookId): Response<List<Review>>
      - createReview(bookId, rating, comment): Response<Review>

   g. **BannerApiService** (`data/remote/api/BannerApiService.kt`)
      - getBanners(): Response<List<Banner>>

4. **Data Models** (`data/remote/model/`)
   - Update semua model untuk match API response
   - Buat Request/Response classes

5. **Token Manager** (`data/local/TokenManager.kt`)
   - Store token di SharedPreferences/DataStore
   - Get/Set/Clear token methods
   - Encrypted storage

Gunakan Kotlin Coroutines dan Flow untuk async operations.
```

### Prompt 10.2: Repository Pattern Implementation

```
Implementasikan Repository Pattern untuk Android app:

1. **Base Repository** (`data/repository/BaseRepository.kt`)
   - Handle API responses
   - Convert to Result<T> sealed class
   - Error handling

2. **AuthRepository** (`data/repository/AuthRepository.kt`)
   - login(email, password): Flow<Result<User>>
   - register(data): Flow<Result<PendingRegistration>>
   - logout(): Flow<Result<Unit>>
   - isLoggedIn(): Boolean
   - getCurrentUser(): Flow<Result<User>>

3. **BookRepository** (`data/repository/BookRepository.kt`)
   - getBooks(params): Flow<PagingData<Book>>
   - getBook(id): Flow<Result<Book>>
   - getBookByIsbn(isbn): Flow<Result<Book>>
   - getPopularBooks(): Flow<Result<List<Book>>>
   - getRecommendedBooks(): Flow<Result<List<Book>>>
   - getCategories(): Flow<Result<List<Category>>>
   - searchBooks(query): Flow<Result<List<Book>>>

4. **BorrowingRepository** (`data/repository/BorrowingRepository.kt`)
   - getActiveBorrowings(): Flow<Result<List<Borrowing>>>
   - getBorrowingHistory(): Flow<Result<List<Borrowing>>>
   - requestBorrow(bookId): Flow<Result<PendingLoanRequest>>
   - requestExtension(borrowingId, days, reason): Flow<Result<ExtensionRequest>>
   - canBorrow(): Flow<Result<CanBorrowStatus>>

5. **NotificationRepository** (`data/repository/NotificationRepository.kt`)
   - getNotifications(): Flow<Result<List<Notification>>>
   - getUnreadCount(): Flow<Result<Int>>
   - markAsRead(id): Flow<Result<Unit>>
   - markAllAsRead(): Flow<Result<Unit>>

6. **UserRepository** (`data/repository/UserRepository.kt`)
   - getProfile(): Flow<Result<UserProfile>>
   - updateProfile(data): Flow<Result<UserProfile>>
   - changePassword(data): Flow<Result<Unit>>

7. **ReviewRepository** (`data/repository/ReviewRepository.kt`)
   - getBookReviews(bookId): Flow<Result<List<Review>>>
   - createReview(bookId, rating, comment): Flow<Result<Review>>

Implementasi:
- Offline-first dengan Room Database (optional)
- Caching strategy
- Error handling dengan proper error messages
```

### Prompt 10.3: ViewModel Implementation

```
Buatkan ViewModels untuk semua screens di mobile app:

1. **AuthViewModel** (`ui/screens/login/AuthViewModel.kt`)
   - States: isLoading, error, isLoggedIn
   - Events: login, register, checkAuthStatus
   - Handle navigation after login/register

2. **HomeViewModel** (`ui/screens/home/HomeViewModel.kt`)
   - States: banners, popularBooks, recommendedBooks, categories, currentUser, isLoading
   - Events: refresh, navigateToDetail, navigateToCatalog
   - Auto-refresh data

3. **CatalogViewModel** (`ui/screens/catalog/CatalogViewModel.kt`)
   - States: books (paging), categories, selectedCategory, searchQuery, isLoading
   - Events: search, filterByCategory, loadMore
   - Implement Paging 3 untuk infinite scroll

4. **BookDetailViewModel** (`ui/screens/detail/BookDetailViewModel.kt`)
   - States: book, reviews, isLoading, canBorrow, borrowRequestStatus
   - Events: loadBook, requestBorrow, submitReview
   - Handle borrow request flow

5. **HistoryViewModel** (`ui/screens/history/HistoryViewModel.kt`)
   - States: activeBorrowings, completedBorrowings, isLoading
   - Events: refresh, requestExtension
   - Tab switching (active/completed)

6. **NotificationViewModel** (`ui/screens/notification/NotificationViewModel.kt`)
   - States: notifications, unreadCount, isLoading
   - Events: markAsRead, markAllAsRead, refresh

7. **ProfileViewModel** (`ui/screens/profile/ProfileViewModel.kt`)
   - States: userProfile, isLoading
   - Events: logout, updateProfile, changePassword

8. **QRScannerViewModel** (`ui/screens/scanner/QRScannerViewModel.kt`)
   - States: scanResult, bookInfo, requestStatus, isLoading
   - Events: onQRScanned, requestBorrow, confirmRequest
   - Handle scan modes (borrow/return)

Semua ViewModels harus:
- Extend ViewModel()
- Use StateFlow/MutableStateFlow untuk reactive states
- Handle lifecycle properly
- Implement proper error handling
- Use sealed class untuk UI States
```

### Prompt 10.4: Update UI Screens untuk API

```
Update semua Compose screens untuk menggunakan real API data:

1. **LoginScreen & RegisterScreen**
   - Connect ke AuthViewModel
   - Show loading indicator
   - Handle errors dengan Snackbar
   - Navigate setelah sukses

2. **HomeScreen**
   - Fetch data via HomeViewModel
   - Loading skeletons untuk semua sections
   - Pull-to-refresh
   - Error states dengan retry

3. **CatalogScreen**
   - Implement lazy loading dengan Paging 3
   - Search dengan debounce
   - Category filter
   - Empty state

4. **BookDetailScreen**
   - Fetch book detail
   - Show reviews
   - Borrow button dengan status
   - Handle borrow request flow

5. **HistoryScreen**
   - Tabs: Active & Completed
   - Show days remaining untuk active
   - Extension request button
   - Pull-to-refresh

6. **NotificationScreen**
   - Fetch notifications
   - Mark as read on tap
   - Mark all as read button
   - Empty state

7. **ProfileScreen**
   - Show user data
   - Logout functionality
   - Statistics display

8. **QRScannerScreen**
   - Integrate real camera dengan ML Kit/ZXing
   - Parse QR code (book ISBN)
   - Fetch book info dari API
   - Submit borrow request

Implementasi:
- Loading states untuk semua screens
- Error handling dengan user-friendly messages
- Pull-to-refresh dimana applicable
- Proper empty states
- Offline handling (tampilkan pesan)
```

---

## Fase 11: QR Code System

### Prompt 11.1: QR Code Generation (Backend)

```
Buatkan sistem QR Code generation di backend Laravel:

1. **Install Package**
   - simplesoftwareio/simple-qrcode atau bacon/bacon-qr-code

2. **QRCodeService** (`app/Services/QRCodeService.php`)
   
   Methods:
   - generateBookQR(Book $book): string
     - Data: { type: 'book', isbn: 'xxx', id: 123 }
     - Return: base64 encoded image atau URL

   - generateMemberQR(Member $member): string
     - Data: { type: 'member', member_id: 'M001', id: 123 }
     - Return: base64 encoded image atau URL

   - saveQRCode(string $data, string $filename): string
     - Save ke storage/app/public/qrcodes/
     - Return: public URL

   - decodeQR(string $data): array
     - Parse QR data
     - Return: decoded array

3. **QR Code Endpoints:**
   
   a. GET /api/books/{id}/qr-code
      - Response: { qr_code_url: string, qr_code_base64: string }

   b. GET /api/members/{id}/qr-code
      - Response: { qr_code_url: string, qr_code_base64: string }

   c. POST /api/qr/decode
      - Request: { qr_data: string }
      - Response: decoded data dengan entity info

   d. GET /api/books/{id}/qr-code/download
      - Response: PNG file download

   e. GET /api/members/{id}/qr-code/download
      - Response: PNG file download

4. **Auto-generate QR Code:**
   - Observer pada Book model: generate QR saat create
   - Observer pada Member model: generate QR saat create

5. **QR Code Format:**
   Book: `PINJAMIN:BOOK:{ISBN}`
   Member: `PINJAMIN:MEMBER:{MEMBER_ID_CODE}`

Pastikan QR code readable oleh scanner di mobile app.
```

### Prompt 11.2: QR Code Scanner (Mobile)

```
Implementasikan QR Code Scanner di mobile Android:

1. **Dependencies:**
   - ML Kit Barcode Scanning atau ZXing
   - CameraX untuk camera preview

2. **QRScannerService** (`data/scanner/QRScannerService.kt`)
   - Start camera preview
   - Process frames untuk QR detection
   - Parse QR data
   - Return decoded result

3. **QRScannerScreen Updates:**
   
   a. Camera Integration:
      - Request camera permission
      - Show camera preview
      - Overlay scan frame
      - Flash toggle

   b. Scan Processing:
      - Detect QR code
      - Parse format: PINJAMIN:BOOK:{ISBN} atau PINJAMIN:MEMBER:{ID}
      - Fetch entity dari API berdasarkan hasil scan
      - Show bottom sheet dengan info

   c. Borrow Flow:
      - Mode: BORROW
      - Scan book QR → fetch book info → confirm → request borrow
      - Show success/error dialog

   d. Return Flow:
      - Mode: RETURN  
      - Scan book QR → show return confirmation
      - Note: Return harus diproses di counter staff

4. **Permission Handling:**
   - Request CAMERA permission
   - Handle permission denied
   - Navigate to settings if needed

5. **Error Handling:**
   - Invalid QR format
   - Book not found
   - Network error
   - Camera error

6. **UI States:**
   - Scanning
   - Processing
   - Success
   - Error
   - BookFound (show bottom sheet)

Implementasi harus smooth dan responsive.
```

---

## Fase 12: Testing & Finalisasi

### Prompt 12.1: Backend API Testing

```
Buatkan test suite untuk backend Laravel API:

1. **Feature Tests:**

   a. **AuthTest**
      - test_member_can_login
      - test_member_cannot_login_with_wrong_credentials
      - test_blocked_member_cannot_login
      - test_member_can_register
      - test_staff_can_login
      - test_logout_revokes_token

   b. **BookTest**
      - test_can_list_books
      - test_can_filter_books_by_category
      - test_can_search_books
      - test_can_view_book_detail
      - test_staff_can_create_book
      - test_staff_can_update_book
      - test_admin_can_delete_book
      - test_cannot_delete_book_with_active_borrowing

   c. **MemberTest**
      - test_staff_can_list_members
      - test_staff_can_create_member
      - test_staff_can_update_member
      - test_staff_can_toggle_member_status
      - test_cannot_delete_member_with_active_borrowing

   d. **BorrowingTest**
      - test_staff_can_create_borrowing
      - test_cannot_borrow_unavailable_book
      - test_cannot_exceed_borrow_limit
      - test_blocked_member_cannot_borrow
      - test_can_process_return
      - test_fine_calculated_correctly_for_overdue
      - test_fine_calculated_for_damaged_book

   e. **PendingLoanRequestTest**
      - test_member_can_request_loan
      - test_staff_can_confirm_loan
      - test_staff_can_reject_loan

   f. **ExtensionRequestTest**
      - test_member_can_request_extension
      - test_staff_can_approve_extension
      - test_staff_can_reject_extension

   g. **PendingRegistrationTest**
      - test_can_submit_registration
      - test_staff_can_approve_registration
      - test_staff_can_reject_registration

2. **Unit Tests:**
   - FineCalculationTest
   - MemberCanBorrowTest
   - QRCodeGenerationTest

3. **Database Factories:**
   - BookFactory
   - MemberFactory
   - BorrowingFactory
   - etc.

Gunakan RefreshDatabase trait dan proper assertions.
```

### Prompt 12.2: API Documentation

```
Buatkan dokumentasi API menggunakan Swagger/OpenAPI atau Scribe:

1. **Install & Configure Scribe:**
   - composer require knuckleswtf/scribe
   - Publish config
   - Configure untuk Laravel Sanctum

2. **Document All Endpoints:**
   Untuk setiap endpoint, dokumentasikan:
   - Method & URL
   - Description
   - Authentication requirement
   - Request parameters/body
   - Response format dengan contoh
   - Error responses

3. **Group Endpoints:**
   - Authentication
   - Books
   - Categories
   - Members
   - Member Types
   - Borrowings
   - Pending Loan Requests
   - Extension Requests
   - Pending Registrations
   - Notifications
   - Dashboard & Reports
   - Settings
   - QR Code

4. **Generate Documentation:**
   - php artisan scribe:generate
   - Host di /docs endpoint

5. **Postman Collection:**
   - Export ke Postman collection
   - Include environment variables
   - Include example requests
```

### Prompt 12.3: Final Integration & Deployment Checklist

```
Buatkan checklist untuk final integration dan deployment:

**Backend Laravel:**
- [ ] Semua migrations sudah dijalankan
- [ ] Seeders sudah dijalankan untuk data awal
- [ ] Environment variables sudah dikonfigurasi (.env)
- [ ] Storage link sudah dibuat (php artisan storage:link)
- [ ] Queue worker sudah berjalan (untuk notifications)
- [ ] Scheduler sudah dikonfigurasi (untuk due reminders)
- [ ] CORS sudah dikonfigurasi untuk web & mobile
- [ ] API rate limiting sudah dikonfigurasi
- [ ] Error logging sudah dikonfigurasi
- [ ] SSL certificate sudah terpasang (production)

**Web Staff Vue.js:**
- [ ] Environment variables sudah dikonfigurasi
- [ ] API base URL sudah benar
- [ ] Build production berhasil
- [ ] Routing sudah berfungsi
- [ ] Authentication flow berfungsi
- [ ] Semua CRUD operations berfungsi
- [ ] Export reports berfungsi
- [ ] Real-time notifications berfungsi

**Mobile Android:**
- [ ] API base URL sudah dikonfigurasi
- [ ] ProGuard rules sudah ditambahkan
- [ ] Permissions sudah dideclare di manifest
- [ ] Camera/QR scanner berfungsi
- [ ] Push notifications sudah dikonfigurasi (optional)
- [ ] App signing sudah dikonfigurasi
- [ ] Build release APK berhasil

**Testing:**
- [ ] Semua unit tests passing
- [ ] Semua feature tests passing
- [ ] Manual testing semua flows
- [ ] Test di berbagai ukuran layar (web responsive)
- [ ] Test di berbagai versi Android

**Security:**
- [ ] SQL injection prevention (Eloquent)
- [ ] XSS prevention
- [ ] CSRF protection
- [ ] Rate limiting
- [ ] Input validation
- [ ] Proper authorization checks
- [ ] Sensitive data tidak di-log

**Documentation:**
- [ ] API documentation tersedia
- [ ] README sudah diupdate
- [ ] Deployment guide tersedia
- [ ] User manual tersedia (optional)
```

---

## Urutan Penerapan yang Direkomendasikan

```
FASE 1: Database & Models (Hari 1-2)
├── 1.1 Migrations
├── 1.2 Models
└── 1.3 Seeders

FASE 2: Authentication (Hari 3)
└── 2.1 Sanctum Setup & Auth Endpoints

FASE 3-4: Core APIs (Hari 4-6)
├── 3.1 Books API
├── 3.2 Categories API
├── 4.1 Members API
└── 4.2 Member Types API

FASE 5: Borrowing System (Hari 7-8)
├── 5.1 Borrowing API (Staff)
└── 5.2 Member Borrowing API (Mobile)

FASE 6: Confirmations (Hari 9-10)
├── 6.1 Pending Loans API
├── 6.2 Extension Requests API
└── 6.3 Pending Registrations API

FASE 7: Notifications (Hari 11)
└── 7.1 Notifications API & Service

FASE 8: Reports (Hari 12)
└── 8.1 Dashboard & Statistics API

FASE 9: Web Staff Integration (Hari 13-16)
├── 9.1 API Services Setup
├── 9.2 Pinia Stores Update
└── 9.3 Components Update

FASE 10: Mobile Integration (Hari 17-22)
├── 10.1 Retrofit Setup
├── 10.2 Repositories
├── 10.3 ViewModels
└── 10.4 UI Updates

FASE 11: QR Code System (Hari 23-24)
├── 11.1 Backend QR Generation
└── 11.2 Mobile QR Scanner

FASE 12: Testing & Finalisasi (Hari 25-28)
├── 12.1 Backend Testing
├── 12.2 API Documentation
└── 12.3 Final Checklist
```

---

## Tips Penggunaan Prompt

1. **Berikan konteks yang cukup** - Selalu sebutkan bahwa ini adalah bagian dari sistem PinjamIn Perpus
2. **Minta code yang lengkap** - Jangan ragu untuk meminta full implementation
3. **Iterasi** - Jika hasil kurang sesuai, minta revisi dengan feedback spesifik
4. **Testing** - Selalu minta untuk include error handling dan edge cases
5. **Konsistensi** - Gunakan naming convention yang sama di seluruh project

---

*Dokumen ini dibuat sebagai panduan pengembangan sistem PinjamIn Perpus. Update sesuai kebutuhan project.*
