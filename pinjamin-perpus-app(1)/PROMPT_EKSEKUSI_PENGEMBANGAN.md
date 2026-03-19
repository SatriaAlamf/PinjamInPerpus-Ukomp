# 🚀 PROMPT EKSEKUSI PENGEMBANGAN SISTEM "PinjamIn Perpus"
## Copy-Paste Prompt untuk AI - Dari Nol Hingga Selesai

---

# 📌 PETUNJUK PENGGUNAAN

1. **Copy-paste setiap prompt** ke AI secara berurutan
2. **Tunggu sampai selesai** sebelum lanjut ke prompt berikutnya  
3. **Verifikasi** setiap tahap sebelum melanjutkan
4. **Jangan skip** urutan prompt

---

# ═══════════════════════════════════════════════════════════════
# FASE 1: BACKEND LARAVEL (DATABASE + API)
# ═══════════════════════════════════════════════════════════════

---

## PROMPT 1.1: SETUP DATABASE & SEMUA MIGRATIONS

```
Kamu adalah developer Laravel expert. Tugasmu adalah membuat SELURUH database migrations untuk sistem perpustakaan "PinjamIn Perpus".

LOKASI PROYEK: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel

LANGKAH YANG HARUS DILAKUKAN:

1. PERTAMA, baca dan pahami file .env untuk konfigurasi database. Update jika perlu:
   - DB_CONNECTION=mysql
   - DB_HOST=127.0.0.1
   - DB_PORT=3306
   - DB_DATABASE=pinjaminperpus
   - DB_USERNAME=root
   - DB_PASSWORD=

2. BUAT SEMUA FILE MIGRATION (dalam urutan ini):

   a) Modifikasi migration users yang sudah ada untuk menambahkan kolom:
      - phone: string, nullable
      - photo: string, nullable  
      - role: enum('admin', 'staff'), default 'staff'

   b) create_members_table:
      - id: bigIncrements
      - member_id: string, unique (format: M001, M002, dst)
      - name: string
      - email: string, unique
      - password: string
      - phone: string
      - address: text
      - type: enum('Siswa', 'Mahasiswa', 'Dosen', 'Umum')
      - status: enum('active', 'blocked', 'pending'), default 'pending'
      - photo: string, nullable
      - identity_card: string, nullable
      - fines: integer, default 0
      - timestamps

   c) create_categories_table:
      - id: bigIncrements
      - name: string, unique
      - description: text, nullable
      - icon: string, default 'BookOpen'
      - color: string, default '#3b82f6'
      - timestamps

   d) create_books_table:
      - id: bigIncrements
      - title: string
      - author: string
      - publisher: string
      - publish_year: integer
      - isbn: string, unique
      - category_id: foreignId -> categories (onDelete cascade)
      - stock: integer, default 0
      - description: text, nullable
      - cover: string, nullable
      - pages: integer, nullable
      - language: string, default 'Indonesia'
      - timestamps

   e) create_borrowings_table:
      - id: bigIncrements
      - member_id: foreignId -> members (onDelete cascade)
      - book_id: foreignId -> books (onDelete cascade)
      - borrow_date: date
      - due_date: date
      - return_date: date, nullable
      - status: enum('pending', 'active', 'returned', 'overdue'), default 'pending'
      - fine: integer, default 0
      - book_condition: enum('good', 'damaged', 'lost'), nullable
      - processed_by: foreignId -> users, nullable
      - notes: text, nullable
      - timestamps

   f) create_extension_requests_table:
      - id: bigIncrements
      - borrowing_id: foreignId -> borrowings (onDelete cascade)
      - member_id: foreignId -> members (onDelete cascade)
      - request_date: datetime
      - current_due_date: date
      - requested_due_date: date
      - extension_days: integer, default 7
      - reason: text, nullable
      - status: enum('pending', 'approved', 'rejected'), default 'pending'
      - processed_by: foreignId -> users, nullable
      - processed_date: datetime, nullable
      - rejection_reason: text, nullable
      - timestamps

   g) create_book_reviews_table:
      - id: bigIncrements
      - book_id: foreignId -> books (onDelete cascade)
      - member_id: foreignId -> members (onDelete cascade)
      - rating: integer (1-5)
      - comment: text
      - is_reported: boolean, default false
      - report_reason: text, nullable
      - reported_at: datetime, nullable
      - timestamps
      - unique constraint: book_id + member_id

   h) create_notifications_table:
      - id: bigIncrements
      - member_id: foreignId -> members (onDelete cascade)
      - title: string
      - message: text
      - type: enum('due_reminder', 'borrow_success', 'return_success', 'new_book', 'promo', 'system', 'extension_approved', 'extension_rejected')
      - is_read: boolean, default false
      - data: json, nullable
      - timestamps

   i) create_banners_table:
      - id: bigIncrements
      - title: string
      - subtitle: string, nullable
      - image: string
      - tag: string
      - tag_color: string, default 'primary'
      - is_active: boolean, default true
      - order: integer, default 0
      - timestamps

   j) create_settings_table:
      - id: bigIncrements
      - key: string, unique
      - value: text
      - timestamps

3. SETELAH MEMBUAT SEMUA MIGRATIONS:
   - Jalankan: php artisan migrate:fresh
   - Pastikan tidak ada error
   - Tampilkan struktur database yang terbentuk

PENTING:
- Buat semua file migrations sekaligus
- Gunakan nama file dengan timestamp yang benar agar urutan migrasi tepat
- Pastikan foreign key constraints benar
- Tambahkan index pada kolom yang sering di-query (email, member_id, isbn, status)

Mulai kerjakan sekarang. Buat semua file migration satu per satu.
```

---

## PROMPT 1.2: BUAT SEMUA ELOQUENT MODELS

```
Lanjutkan pengembangan backend Laravel. Sekarang buat SEMUA Eloquent Models dengan relationships lengkap.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\app\Models

BUAT/UPDATE MODEL BERIKUT:

1. User.php (update existing):
   - $fillable: name, email, password, phone, photo, role
   - $hidden: password, remember_token
   - $casts: email_verified_at => datetime, password => hashed
   - Relations: hasMany(Borrowing, 'processed_by'), hasMany(ExtensionRequest, 'processed_by')

2. Member.php (buat baru):
   - $fillable: member_id, name, email, password, phone, address, type, status, photo, identity_card, fines
   - $hidden: password
   - $casts: password => hashed, fines => integer
   - Relations: 
     - hasMany(Borrowing)
     - hasMany(ExtensionRequest)
     - hasMany(BookReview)
     - hasMany(Notification)
   - Accessors:
     - getActiveBorrowingsCountAttribute(): jumlah pinjaman aktif
     - getHasOverdueAttribute(): boolean ada yang terlambat
   - Scopes:
     - scopeActive($query): status = 'active'
     - scopeBlocked($query): status = 'blocked'
     - scopePending($query): status = 'pending'
   - Method:
     - generateMemberId(): static method untuk generate ID baru (M001, M002, dst)

3. Category.php (buat baru):
   - $fillable: name, description, icon, color
   - Relations: hasMany(Book)
   - Accessor: getBooksCountAttribute()

4. Book.php (buat baru):
   - $fillable: title, author, publisher, publish_year, isbn, category_id, stock, description, cover, pages, language
   - $casts: publish_year => integer, stock => integer, pages => integer
   - Relations:
     - belongsTo(Category)
     - hasMany(Borrowing)
     - hasMany(BookReview)
   - Accessors:
     - getBorrowedCountAttribute(): jumlah sedang dipinjam (status active/overdue)
     - getAvailableStockAttribute(): stock - borrowed_count
     - getAverageRatingAttribute(): rata-rata rating dari reviews
     - getIsAvailableAttribute(): boolean available_stock > 0
   - Scopes:
     - scopeAvailable($query): yang masih ada stok
     - scopeByCategory($query, $categoryId)
     - scopeSearch($query, $keyword): search by title, author, isbn

5. Borrowing.php (buat baru):
   - $fillable: member_id, book_id, borrow_date, due_date, return_date, status, fine, book_condition, processed_by, notes
   - $casts: borrow_date => date, due_date => date, return_date => date, fine => integer
   - Relations:
     - belongsTo(Member)
     - belongsTo(Book)
     - belongsTo(User, 'processed_by')
     - hasMany(ExtensionRequest)
   - Accessors:
     - getDaysRemainingAttribute(): sisa hari (negatif jika terlambat)
     - getIsOverdueAttribute(): boolean sudah lewat due_date
   - Scopes:
     - scopeActive($query): status in ['active', 'pending']
     - scopeOverdue($query): status = 'overdue' OR (status = 'active' AND due_date < today)
     - scopeReturned($query): status = 'returned'
     - scopePending($query): status = 'pending'

6. ExtensionRequest.php (buat baru):
   - $fillable: borrowing_id, member_id, request_date, current_due_date, requested_due_date, extension_days, reason, status, processed_by, processed_date, rejection_reason
   - $casts: request_date => datetime, current_due_date => date, requested_due_date => date, processed_date => datetime
   - Relations:
     - belongsTo(Borrowing)
     - belongsTo(Member)
     - belongsTo(User, 'processed_by')
   - Scopes:
     - scopePending($query)
     - scopeApproved($query)
     - scopeRejected($query)

7. BookReview.php (buat baru):
   - $fillable: book_id, member_id, rating, comment, is_reported, report_reason, reported_at
   - $casts: rating => integer, is_reported => boolean, reported_at => datetime
   - Relations:
     - belongsTo(Book)
     - belongsTo(Member)
   - Scopes:
     - scopeReported($query): is_reported = true
     - scopeNotReported($query): is_reported = false

8. Notification.php (buat baru):
   - $fillable: member_id, title, message, type, is_read, data
   - $casts: is_read => boolean, data => array
   - Relations: belongsTo(Member)
   - Scopes:
     - scopeUnread($query): is_read = false
     - scopeRead($query): is_read = true

9. Banner.php (buat baru):
   - $fillable: title, subtitle, image, tag, tag_color, is_active, order
   - $casts: is_active => boolean, order => integer
   - Scopes:
     - scopeActive($query): is_active = true
     - scopeOrdered($query): orderBy('order')

10. Setting.php (buat baru):
    - $fillable: key, value
    - Static methods:
      - get($key, $default = null): ambil nilai setting
      - set($key, $value): set nilai setting
      - getAll(): ambil semua settings sebagai array

Buat SEMUA model sekarang dengan code lengkap. Jangan skip apapun.
```

---

## PROMPT 1.3: BUAT DATABASE SEEDERS

```
Lanjutkan pengembangan. Sekarang buat Database Seeders dengan data dummy yang realistis.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\database\seeders

BUAT SEEDERS BERIKUT:

1. UserSeeder.php:
   - 1 Admin: admin@perpus.com / password123
   - 2 Staff: staff1@perpus.com, staff2@perpus.com / password123

2. CategorySeeder.php (8 kategori):
   - Fiksi (icon: BookOpen, color: #3b82f6)
   - Non-Fiksi (icon: FileText, color: #10b981)
   - Referensi (icon: BookMarked, color: #8b5cf6)
   - Sains (icon: Atom, color: #f59e0b)
   - Sejarah (icon: Clock, color: #ef4444)
   - Teknologi (icon: Cpu, color: #06b6d4)
   - Sastra (icon: Feather, color: #ec4899)
   - Pendidikan (icon: GraduationCap, color: #84cc16)

3. MemberSeeder.php (30 members):
   - Variasi tipe: Siswa, Mahasiswa, Dosen, Umum
   - Variasi status: mostly 'active', beberapa 'blocked', beberapa 'pending'
   - Beberapa dengan fines > 0
   - member_id: M001 - M030
   - Gunakan Faker untuk data realistis (nama Indonesia)
   - Password semua: password123

4. BookSeeder.php (20 buku):
   - Gunakan data buku Indonesia yang realistis:
     - Laskar Pelangi, Bumi Manusia, Pulang (Tere Liye), Filosofi Teras, Sapiens, Atomic Habits, dll
   - Cover URL gunakan placeholder atau unsplash
   - Variasi kategori
   - Stock: 3-10 per buku

5. BorrowingSeeder.php (25 transaksi):
   - 10 transaksi aktif (status: 'active')
   - 3 transaksi terlambat (status: 'overdue', due_date < today)
   - 12 transaksi selesai (status: 'returned')
   - Beberapa dengan fine > 0
   - Gunakan tanggal realistis (dalam 2 bulan terakhir)

6. ExtensionRequestSeeder.php (5 permintaan):
   - 3 pending
   - 1 approved
   - 1 rejected

7. BookReviewSeeder.php (20 reviews):
   - Variasi rating 1-5
   - Komentar dalam Bahasa Indonesia
   - 4 reviews dengan is_reported = true (komentar kasar/spam)

8. NotificationSeeder.php (15 notifikasi):
   - Variasi tipe notifikasi
   - Beberapa is_read = true, beberapa false
   - Untuk beberapa member berbeda

9. BannerSeeder.php (3 banners aktif):
   - Banner jam buka perpustakaan
   - Banner koleksi buku baru
   - Banner promo/event

10. SettingSeeder.php:
    - borrow_duration_siswa: 7
    - borrow_duration_mahasiswa: 14
    - borrow_duration_dosen: 30
    - borrow_duration_umum: 7
    - fine_per_day: 1000
    - max_books_siswa: 2
    - max_books_mahasiswa: 3
    - max_books_dosen: 5
    - max_books_umum: 2
    - max_extension_days: 7
    - library_name: Perpustakaan PinjamIn
    - library_address: Jl. Pendidikan No. 123
    - library_phone: 021-12345678

11. Update DatabaseSeeder.php untuk memanggil semua seeder dalam urutan yang benar.

SETELAH SELESAI:
- Jalankan: php artisan db:seed
- Verifikasi data masuk dengan benar

Buat semua seeder sekarang dengan data lengkap.
```

---

## PROMPT 1.4: INSTALL SANCTUM & BUAT AUTH CONTROLLERS

```
Lanjutkan pengembangan. Sekarang setup Laravel Sanctum dan buat Authentication Controllers.

LANGKAH:

1. INSTALL & CONFIGURE SANCTUM:
   - Jalankan: composer require laravel/sanctum
   - Jalankan: php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
   - Update config/sanctum.php jika perlu
   - Pastikan middleware sanctum terdaftar di bootstrap/app.php atau Kernel

2. BUAT FOLDER STRUKTUR CONTROLLER:
   app/Http/Controllers/
   ├── Api/
   │   ├── AuthController.php          (untuk staff)
   │   ├── MemberAuthController.php    (untuk member mobile)
   │   ├── DashboardController.php
   │   ├── BookController.php
   │   ├── CategoryController.php
   │   ├── MemberController.php
   │   ├── BorrowingController.php
   │   ├── ExtensionRequestController.php
   │   ├── ReviewController.php
   │   ├── NotificationController.php
   │   ├── BannerController.php
   │   ├── SettingController.php
   │   └── ReportController.php
   └── Api/Mobile/
       ├── BookController.php
       ├── BorrowingController.php
       ├── ReviewController.php
       └── NotificationController.php

3. BUAT AuthController.php (Staff Authentication):
   
   Methods:
   - login(Request $request):
     * Validate: email (required|email), password (required)
     * Attempt login dengan User model
     * Return token + user data jika sukses
     * Return error 401 jika gagal
   
   - logout(Request $request):
     * Revoke current token
     * Return success message
   
   - profile(Request $request):
     * Return authenticated user data

   Response Format:
   {
     "success": true/false,
     "message": "...",
     "data": {...}
   }

4. BUAT MemberAuthController.php (Member Mobile Authentication):

   Methods:
   - register(Request $request):
     * Validate: name, email (unique:members), password, phone, address, type
     * Create member dengan status 'pending'
     * Generate member_id otomatis
     * Return success message (menunggu approval)
   
   - login(Request $request):
     * Validate: email, password
     * Check status member (harus 'active')
     * Return token + member data
     * Return error jika blocked/pending
   
   - logout(Request $request):
     * Revoke token
   
   - profile(Request $request):
     * Return member data dengan statistik
   
   - updateProfile(Request $request):
     * Update: name, phone, address, photo
     * Validate data
   
   - changePassword(Request $request):
     * Validate: current_password, new_password, new_password_confirmation
     * Verify current password
     * Update password

5. BUAT BASE API RESPONSE TRAIT:
   
   File: app/Traits/ApiResponse.php
   
   Methods:
   - successResponse($data, $message = 'Success', $code = 200)
   - errorResponse($message, $code = 400, $errors = null)
   - paginatedResponse($paginator, $message = 'Success')

Buat semua file sekarang dengan code lengkap.
```

---

## PROMPT 1.5: BUAT CONTROLLERS - BOOKS & CATEGORIES

```
Lanjutkan pengembangan. Buat Controllers untuk Books dan Categories.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\app\Http\Controllers\Api

1. BUAT CategoryController.php:

   Methods:
   
   - index(Request $request):
     * Return semua categories dengan books_count
     * Optional: ?with_books=true untuk include books
   
   - store(Request $request):
     * Validate: name (required|unique:categories), description, icon, color
     * Create category
     * Return created category
   
   - show($id):
     * Return category dengan books
   
   - update(Request $request, $id):
     * Validate data
     * Update category
   
   - destroy($id):
     * Check jika category punya books
     * Jika ada books, return error "Kategori tidak bisa dihapus karena masih memiliki X buku"
     * Jika kosong, delete category

2. BUAT BookController.php:

   Methods:
   
   - index(Request $request):
     * Pagination (default 10 per page)
     * Filter: ?search=, ?category_id=, ?available=true/false
     * Sort: ?sort_by=title|author|publish_year|created_at, ?sort_dir=asc|desc
     * Include: category, borrowed_count, available_stock, average_rating
   
   - store(Request $request):
     * Validate:
       - title: required|string|max:255
       - author: required|string|max:255
       - publisher: required|string|max:255
       - publish_year: required|integer|min:1900|max:current_year
       - isbn: required|string|unique:books
       - category_id: required|exists:categories,id
       - stock: required|integer|min:0
       - description: nullable|string
       - cover: nullable|string
       - pages: nullable|integer|min:1
       - language: nullable|string
     * Create book
     * Return created book dengan category
   
   - show($id):
     * Return book dengan:
       - category
       - reviews (with member name)
       - borrowed_count
       - available_stock
       - average_rating
   
   - update(Request $request, $id):
     * Validate data (isbn unique except current)
     * Update book
   
   - destroy($id):
     * Check jika book sedang dipinjam (ada active borrowing)
     * Jika ya, return error
     * Jika tidak, delete book
   
   - generateQrCode($id):
     * Generate QR code data untuk buku
     * Return: { type: 'book', id: X, isbn: 'XXX', title: 'XXX' }

3. BUAT Mobile/BookController.php (untuk mobile app):

   Methods:
   
   - index(Request $request):
     * Sama seperti BookController@index tapi optimized untuk mobile
     * Default per_page: 20
   
   - show($id):
     * Return book detail dengan reviews
   
   - popular():
     * Return 10 buku dengan rating tertinggi dan review count terbanyak
   
   - recommended(Request $request):
     * Return 10 buku rekomendasi
     * Bisa based on kategori favorit member (jika authenticated)
   
   - search(Request $request):
     * ?q= search query
     * Search by: title, author, isbn
     * Return max 20 hasil
   
   - byCategory($categoryId):
     * Return buku berdasarkan category
     * Dengan pagination

   - categories():
     * Return semua categories dengan book count

Buat semua controller dengan code lengkap sekarang.
```

---

## PROMPT 1.6: BUAT CONTROLLERS - MEMBERS

```
Lanjutkan pengembangan. Buat Controllers untuk Members Management.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\app\Http\Controllers\Api

BUAT MemberController.php:

Methods:

1. index(Request $request):
   * Pagination (default 10)
   * Filter:
     - ?search= (name, email, member_id)
     - ?type= (Siswa, Mahasiswa, Dosen, Umum)
     - ?status= (active, blocked, pending)
     - ?has_fines= (true/false)
   * Include: active_borrowings_count, has_overdue
   * Sort: ?sort_by=name|member_id|created_at, ?sort_dir=asc|desc

2. store(Request $request):
   * Validate:
     - name: required|string|max:255
     - email: required|email|unique:members
     - password: required|string|min:6
     - phone: required|string
     - address: required|string
     - type: required|in:Siswa,Mahasiswa,Dosen,Umum
     - photo: nullable|string
     - identity_card: nullable|string
   * Generate member_id otomatis
   * Status default: 'active' (karena dibuat manual oleh staff)
   * Return created member

3. show($id):
   * Return member dengan:
     - Statistik: total_borrowed, current_borrowing, total_fines_paid
     - Active borrowings
     - Recent borrowing history (10 terakhir)

4. update(Request $request, $id):
   * Validate (email unique except current)
   * Update member
   * TIDAK bisa update password di sini (gunakan separate endpoint)

5. destroy($id):
   * Check jika member punya active borrowings
   * Jika ada, return error "Member tidak bisa dihapus karena masih memiliki X peminjaman aktif"
   * Jika tidak ada, delete member

6. toggleStatus($id):
   * Toggle status: active <-> blocked
   * Jika member punya active borrowing, tidak bisa di-block
   * Return updated member

7. borrowingHistory($id):
   * Return semua borrowings untuk member ini
   * Pagination
   * Include: book data

8. payFine(Request $request, $id):
   * Validate: amount (required|integer|min:1)
   * Kurangi fines member
   * Jika amount > fines, set fines = 0
   * Return updated member

9. pendingRegistrations():
   * Return semua member dengan status 'pending'
   * Untuk approval dari staff

10. approveRegistration($id):
    * Find member dengan status 'pending'
    * Update status ke 'active'
    * Create notification untuk member
    * Return updated member

11. rejectRegistration(Request $request, $id):
    * Validate: reason (required|string)
    * Find member dengan status 'pending'
    * Delete member (atau bisa soft delete)
    * Optional: kirim email dengan alasan penolakan

Buat controller dengan code lengkap sekarang.
```

---

## PROMPT 1.7: BUAT CONTROLLERS - BORROWINGS & TRANSACTIONS

```
Lanjutkan pengembangan. Buat Controllers untuk Borrowings/Transactions - ini adalah CORE feature.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\app\Http\Controllers\Api

BUSINESS RULES PENTING:

Durasi Pinjam berdasarkan tipe member:
- Siswa: 7 hari
- Mahasiswa: 14 hari
- Dosen: 30 hari
- Umum: 7 hari

Maksimal Buku Dipinjam:
- Siswa: 2 buku
- Mahasiswa: 3 buku
- Dosen: 5 buku
- Umum: 2 buku

Denda:
- Rp 1.000 per hari keterlambatan
- Kondisi rusak: Rp 50.000
- Kondisi hilang: Rp 100.000 (atau harga buku)

---

BUAT BorrowingController.php:

Methods:

1. index(Request $request):
   * Pagination
   * Filter:
     - ?status= (pending, active, returned, overdue)
     - ?member_id=
     - ?book_id=
     - ?start_date=, ?end_date= (filter by borrow_date)
   * Include: member (name, member_id), book (title, author, cover)
   * Auto-update status 'overdue' untuk yang sudah lewat due_date

2. active():
   * Return hanya borrowings dengan status 'active' atau 'pending'
   * Include member dan book

3. overdue():
   * Return borrowings yang sudah lewat due_date
   * Include member, book, days_overdue, current_fine

4. show($id):
   * Return borrowing detail dengan:
     - member full data
     - book full data
     - extension_requests history
     - processed_by user data

5. store(Request $request):
   * Validate:
     - member_id: required|exists:members,id
     - book_id: required|exists:books,id
   * VALIDASI BISNIS:
     a) Member harus status 'active'
     b) Member tidak boleh punya fines > 0
     c) Member belum mencapai max_books sesuai tipe
     d) Buku harus available (available_stock > 0)
     e) Member belum meminjam buku yang sama (active borrowing)
   * Hitung due_date berdasarkan tipe member
   * Status: 'active' (langsung aktif karena dibuat manual oleh staff)
   * Update book borrowed count
   * Create notification untuk member
   * Return created borrowing

6. returnBook(Request $request, $id):
   * Validate:
     - book_condition: required|in:good,damaged,lost
     - notes: nullable|string
   * Find borrowing dengan status active/overdue
   * Hitung fine:
     a) Fine keterlambatan: (today - due_date) * fine_per_day (jika terlambat)
     b) Fine kondisi: tambahan jika damaged/lost
   * Update borrowing:
     - return_date: today
     - status: 'returned'
     - fine: total fine
     - book_condition
     - processed_by: current staff
   * Update member fines
   * Update book borrowed count
   * Create notification untuk member
   * Return updated borrowing

7. calculateFine($id):
   * Hitung estimasi fine tanpa proses return
   * Return: { days_overdue, fine_late, fine_condition: 0, total_fine }

8. pendingLoans():
   * Return borrowings dengan status 'pending' (dari request mobile)
   * Include member dan book

9. confirmLoan(Request $request, $id):
   * Find borrowing dengan status 'pending'
   * Update status ke 'active'
   * Update processed_by
   * Create notification untuk member
   * Return updated borrowing

10. rejectLoan(Request $request, $id):
    * Validate: reason (required|string)
    * Find borrowing dengan status 'pending'
    * Delete borrowing
    * Update book available (jika sudah di-reserve)
    * Create notification untuk member dengan alasan
    * Return success message

---

BUAT Mobile/BorrowingController.php:

Methods:

1. index(Request $request):
   * Return semua borrowings untuk authenticated member
   * Filter: ?status= (active, returned)
   * Include: book data

2. active():
   * Return hanya active borrowings untuk member
   * Include: days_remaining, is_overdue

3. requestBorrow(Request $request):
   * Validate: book_id (required|exists:books,id)
   * VALIDASI BISNIS sama seperti di atas
   * Create borrowing dengan status 'pending'
   * Return success message "Permintaan peminjaman berhasil. Menunggu konfirmasi staff."

4. requestReturn(Request $request, $id):
   * Find active borrowing milik member
   * Update status atau create return request (tergantung flow)
   * Return success message "Silakan serahkan buku ke petugas perpustakaan."

5. requestExtension(Request $request, $id):
   * Validate:
     - extension_days: required|integer|min:1|max:7
     - reason: nullable|string
   * Find active borrowing milik member
   * VALIDASI:
     a) Belum pernah diperpanjang sebelumnya (check extension_requests)
     b) Belum overdue
   * Create ExtensionRequest dengan status 'pending'
   * Return success message "Permintaan perpanjangan berhasil. Menunggu persetujuan."

Buat semua controller dengan code lengkap sekarang.
```

---

## PROMPT 1.8: BUAT CONTROLLERS - EXTENSION REQUESTS

```
Lanjutkan pengembangan. Buat Controller untuk Extension Requests.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\app\Http\Controllers\Api

BUAT ExtensionRequestController.php:

Methods:

1. index(Request $request):
   * Return semua extension requests
   * Filter: ?status= (pending, approved, rejected)
   * Include: borrowing (dengan book dan member), member

2. pending():
   * Return hanya yang status 'pending'
   * Include semua relasi yang diperlukan untuk approval

3. show($id):
   * Return detail extension request dengan semua relasi

4. approve(Request $request, $id):
   * Find extension request dengan status 'pending'
   * Update extension request:
     - status: 'approved'
     - processed_by: current staff id
     - processed_date: now
   * Update borrowing:
     - due_date: requested_due_date
   * Create notification untuk member: "Perpanjangan disetujui. Jatuh tempo baru: {date}"
   * Return updated extension request

5. reject(Request $request, $id):
   * Validate: reason (required|string)
   * Find extension request dengan status 'pending'
   * Update extension request:
     - status: 'rejected'
     - processed_by: current staff id
     - processed_date: now
     - rejection_reason: reason
   * Create notification untuk member: "Perpanjangan ditolak. Alasan: {reason}"
   * Return updated extension request

Buat controller dengan code lengkap sekarang.
```

---

## PROMPT 1.9: BUAT CONTROLLERS - REVIEWS & NOTIFICATIONS

```
Lanjutkan pengembangan. Buat Controllers untuk Reviews dan Notifications.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\app\Http\Controllers\Api

1. BUAT ReviewController.php (untuk staff):

   Methods:

   - index(Request $request):
     * Return semua reviews
     * Filter: ?status= (all, reported, normal), ?book_id=
     * Include: book (title), member (name)
     * Order by: created_at desc

   - reported():
     * Return hanya reviews dengan is_reported = true
     * Include: book, member, report_reason, reported_at

   - destroy($id):
     * Delete review
     * Return success message

   - dismissReport($id):
     * Find review
     * Update: is_reported = false, report_reason = null, reported_at = null
     * Return updated review

2. BUAT Mobile/ReviewController.php (untuk member):

   Methods:

   - index($bookId):
     * Return semua reviews untuk buku tertentu
     * Include: member (name saja, bukan data sensitif)
     * Order by: created_at desc

   - store(Request $request, $bookId):
     * Validate:
       - rating: required|integer|min:1|max:5
       - comment: required|string|min:10|max:1000
     * VALIDASI: Member harus pernah meminjam buku ini (ada borrowing dengan status 'returned')
     * VALIDASI: Member belum pernah review buku ini
     * Create review
     * Return created review

   - update(Request $request, $id):
     * Find review milik authenticated member
     * Validate rating dan comment
     * Update review
     * Reset is_reported jika ada

   - destroy($id):
     * Find review milik authenticated member
     * Delete review

   - report(Request $request, $id):
     * Validate: reason (required|string)
     * Find review (bukan milik sendiri)
     * Update:
       - is_reported: true
       - report_reason: reason
       - reported_at: now
     * Return success message

3. BUAT Mobile/NotificationController.php:

   Methods:

   - index(Request $request):
     * Return semua notifications untuk authenticated member
     * Order by: created_at desc
     * Pagination optional

   - unreadCount():
     * Return: { count: X }

   - markAsRead($id):
     * Find notification milik member
     * Update is_read = true
     * Return updated notification

   - markAllAsRead():
     * Update semua notifications member: is_read = true
     * Return success message

   - destroy($id):
     * Find notification milik member
     * Delete notification

Buat semua controller dengan code lengkap sekarang.
```

---

## PROMPT 1.10: BUAT CONTROLLERS - DASHBOARD & REPORTS

```
Lanjutkan pengembangan. Buat Controllers untuk Dashboard dan Reports.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\app\Http\Controllers\Api

1. BUAT DashboardController.php:

   Methods:

   - stats():
     Return:
     {
       "total_books": jumlah total buku,
       "total_stock": jumlah total stok,
       "active_members": jumlah member status active,
       "borrowed_books": jumlah buku sedang dipinjam,
       "total_fines": total denda belum lunas dari semua member,
       "pending_confirmations": jumlah loan requests + extension requests + member registrations pending,
       "overdue_count": jumlah peminjaman terlambat,
       
       // Perubahan dari bulan lalu (dalam persen)
       "books_change": "+5%",
       "members_change": "+12%",
       "borrowed_change": "-3%",
       "fines_change": "+8%"
     }

   - borrowingTrend(Request $request):
     * ?days= (default 7)
     * Return array data per hari:
     [
       { "date": "2026-01-28", "borrowed": 5, "returned": 3 },
       { "date": "2026-01-29", "borrowed": 8, "returned": 4 },
       ...
     ]

   - categoryDistribution():
     * Return jumlah buku per kategori:
     [
       { "category": "Fiksi", "count": 25, "color": "#3b82f6" },
       { "category": "Non-Fiksi", "count": 18, "color": "#10b981" },
       ...
     ]

   - popularBooks():
     * Return 5 buku terpopuler (berdasarkan total borrowed + rating)
     * Include: title, author, cover, borrow_count, rating

   - recentTransactions():
     * Return 10 transaksi terakhir
     * Include: member (name, member_id), book (title), status, borrow_date

2. BUAT ReportController.php:

   Methods:

   - borrowingReport(Request $request):
     * Filter: ?start_date=, ?end_date=, ?status=, ?member_type=
     * Return aggregated data:
       - total_borrowings
       - total_returned
       - total_overdue
       - total_fines_collected
       - borrowings_by_category (array)
       - borrowings_by_member_type (array)
       - detail list borrowings

   - memberReport(Request $request):
     * Filter: ?type=, ?status=
     * Return:
       - total_members by status
       - total_members by type
       - new_members_this_month
       - most_active_members (top 10 by borrow count)

   - bookReport(Request $request):
     * Filter: ?category_id=
     * Return:
       - total_books
       - total_stock
       - books_by_category
       - most_borrowed_books (top 10)
       - least_borrowed_books (bottom 10)
       - books_never_borrowed

   - fineReport(Request $request):
     * Filter: ?start_date=, ?end_date=
     * Return:
       - total_fines_collected
       - total_fines_outstanding
       - fines_by_month (untuk chart)
       - members_with_highest_fines (top 10)

   - exportBorrowingPdf(Request $request):
     * Generate PDF report untuk borrowings
     * Gunakan library barryvdh/laravel-dompdf
     * Filter sama seperti borrowingReport

Buat semua controller dengan code lengkap sekarang. Untuk PDF export, jika library belum ada, skip dulu dan buat note untuk install nanti.
```

---

## PROMPT 1.11: BUAT CONTROLLERS - SETTINGS & BANNERS

```
Lanjutkan pengembangan. Buat Controllers untuk Settings dan Banners.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\app\Http\Controllers\Api

1. BUAT SettingController.php:

   Methods:

   - index():
     * Return semua settings sebagai key-value object
     {
       "borrow_duration_siswa": "7",
       "borrow_duration_mahasiswa": "14",
       "fine_per_day": "1000",
       ...
     }

   - show($key):
     * Return nilai setting tertentu
     * 404 jika tidak ditemukan

   - update(Request $request):
     * Validate: settings (required|array)
     * Update multiple settings sekaligus
     * Request body:
       {
         "settings": {
           "fine_per_day": "2000",
           "max_books_siswa": "3"
         }
       }
     * Return updated settings

   - updateSingle(Request $request, $key):
     * Validate: value (required)
     * Update single setting
     * Return updated setting

2. BUAT BannerController.php (untuk staff):

   Methods:

   - index(Request $request):
     * Return semua banners
     * Filter: ?active= (true/false)
     * Order by: order asc

   - store(Request $request):
     * Validate:
       - title: required|string|max:255
       - subtitle: nullable|string|max:255
       - image: required|string
       - tag: required|string|max:50
       - tag_color: nullable|string
       - is_active: boolean
       - order: integer
     * Create banner
     * Return created banner

   - show($id):
     * Return banner detail

   - update(Request $request, $id):
     * Validate data
     * Update banner

   - destroy($id):
     * Delete banner

   - toggleActive($id):
     * Toggle is_active status
     * Return updated banner

   - reorder(Request $request):
     * Validate: orders (required|array)
     * Request body:
       {
         "orders": [
           { "id": 1, "order": 0 },
           { "id": 2, "order": 1 },
           { "id": 3, "order": 2 }
         ]
       }
     * Update order semua banners
     * Return success message

3. BUAT Mobile/BannerController.php:

   Methods:

   - index():
     * Return hanya banners yang is_active = true
     * Order by: order asc

Buat semua controller dengan code lengkap sekarang.
```

---

## PROMPT 1.12: BUAT API ROUTES

```
Lanjutkan pengembangan. Sekarang buat semua API Routes.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel\routes\api.php

BUAT ROUTES LENGKAP:

<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MemberAuthController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\BookController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\BorrowingController;
use App\Http\Controllers\Api\ExtensionRequestController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\SettingController;
use App\Http\Controllers\Api\BannerController;
use App\Http\Controllers\Api\ReportController;

// Mobile Controllers
use App\Http\Controllers\Api\Mobile\BookController as MobileBookController;
use App\Http\Controllers\Api\Mobile\BorrowingController as MobileBorrowingController;
use App\Http\Controllers\Api\Mobile\ReviewController as MobileReviewController;
use App\Http\Controllers\Api\Mobile\NotificationController as MobileNotificationController;
use App\Http\Controllers\Api\Mobile\BannerController as MobileBannerController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES (No Authentication)
|--------------------------------------------------------------------------
*/

// Staff Authentication
Route::post('/staff/login', [AuthController::class, 'login']);

// Member Authentication
Route::post('/member/register', [MemberAuthController::class, 'register']);
Route::post('/member/login', [MemberAuthController::class, 'login']);

/*
|--------------------------------------------------------------------------
| STAFF ROUTES (Authenticated)
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->prefix('staff')->group(function () {
    
    // Auth
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/profile', [AuthController::class, 'profile']);
    
    // Dashboard
    Route::prefix('dashboard')->group(function () {
        Route::get('/stats', [DashboardController::class, 'stats']);
        Route::get('/borrowing-trend', [DashboardController::class, 'borrowingTrend']);
        Route::get('/category-distribution', [DashboardController::class, 'categoryDistribution']);
        Route::get('/popular-books', [DashboardController::class, 'popularBooks']);
        Route::get('/recent-transactions', [DashboardController::class, 'recentTransactions']);
    });
    
    // Categories
    Route::apiResource('categories', CategoryController::class);
    
    // Books
    Route::get('/books/{id}/qr', [BookController::class, 'generateQrCode']);
    Route::apiResource('books', BookController::class);
    
    // Members
    Route::get('/members/pending', [MemberController::class, 'pendingRegistrations']);
    Route::post('/members/{id}/approve', [MemberController::class, 'approveRegistration']);
    Route::post('/members/{id}/reject', [MemberController::class, 'rejectRegistration']);
    Route::patch('/members/{id}/toggle-status', [MemberController::class, 'toggleStatus']);
    Route::get('/members/{id}/borrowings', [MemberController::class, 'borrowingHistory']);
    Route::post('/members/{id}/pay-fine', [MemberController::class, 'payFine']);
    Route::apiResource('members', MemberController::class);
    
    // Borrowings
    Route::get('/borrowings/active', [BorrowingController::class, 'active']);
    Route::get('/borrowings/overdue', [BorrowingController::class, 'overdue']);
    Route::get('/borrowings/pending', [BorrowingController::class, 'pendingLoans']);
    Route::post('/borrowings/{id}/confirm', [BorrowingController::class, 'confirmLoan']);
    Route::post('/borrowings/{id}/reject', [BorrowingController::class, 'rejectLoan']);
    Route::post('/borrowings/{id}/return', [BorrowingController::class, 'returnBook']);
    Route::get('/borrowings/{id}/calculate-fine', [BorrowingController::class, 'calculateFine']);
    Route::apiResource('borrowings', BorrowingController::class)->except(['update', 'destroy']);
    
    // Extension Requests
    Route::get('/extension-requests/pending', [ExtensionRequestController::class, 'pending']);
    Route::post('/extension-requests/{id}/approve', [ExtensionRequestController::class, 'approve']);
    Route::post('/extension-requests/{id}/reject', [ExtensionRequestController::class, 'reject']);
    Route::apiResource('extension-requests', ExtensionRequestController::class)->only(['index', 'show']);
    
    // Reviews
    Route::get('/reviews/reported', [ReviewController::class, 'reported']);
    Route::patch('/reviews/{id}/dismiss-report', [ReviewController::class, 'dismissReport']);
    Route::apiResource('reviews', ReviewController::class)->only(['index', 'destroy']);
    
    // Settings
    Route::get('/settings', [SettingController::class, 'index']);
    Route::get('/settings/{key}', [SettingController::class, 'show']);
    Route::put('/settings', [SettingController::class, 'update']);
    Route::put('/settings/{key}', [SettingController::class, 'updateSingle']);
    
    // Banners
    Route::patch('/banners/{id}/toggle', [BannerController::class, 'toggleActive']);
    Route::post('/banners/reorder', [BannerController::class, 'reorder']);
    Route::apiResource('banners', BannerController::class);
    
    // Reports
    Route::prefix('reports')->group(function () {
        Route::get('/borrowing', [ReportController::class, 'borrowingReport']);
        Route::get('/member', [ReportController::class, 'memberReport']);
        Route::get('/book', [ReportController::class, 'bookReport']);
        Route::get('/fine', [ReportController::class, 'fineReport']);
        Route::get('/borrowing/export/pdf', [ReportController::class, 'exportBorrowingPdf']);
    });
});

/*
|--------------------------------------------------------------------------
| MOBILE ROUTES (Member Authenticated)
|--------------------------------------------------------------------------
*/

Route::middleware('auth:sanctum')->prefix('mobile')->group(function () {
    
    // Auth
    Route::post('/logout', [MemberAuthController::class, 'logout']);
    Route::get('/profile', [MemberAuthController::class, 'profile']);
    Route::put('/profile', [MemberAuthController::class, 'updateProfile']);
    Route::post('/change-password', [MemberAuthController::class, 'changePassword']);
    
    // Books
    Route::get('/books', [MobileBookController::class, 'index']);
    Route::get('/books/popular', [MobileBookController::class, 'popular']);
    Route::get('/books/recommended', [MobileBookController::class, 'recommended']);
    Route::get('/books/search', [MobileBookController::class, 'search']);
    Route::get('/books/category/{categoryId}', [MobileBookController::class, 'byCategory']);
    Route::get('/books/{id}', [MobileBookController::class, 'show']);
    Route::get('/categories', [MobileBookController::class, 'categories']);
    
    // Borrowings
    Route::get('/borrowings', [MobileBorrowingController::class, 'index']);
    Route::get('/borrowings/active', [MobileBorrowingController::class, 'active']);
    Route::post('/borrowings/request', [MobileBorrowingController::class, 'requestBorrow']);
    Route::post('/borrowings/{id}/return', [MobileBorrowingController::class, 'requestReturn']);
    Route::post('/borrowings/{id}/extend', [MobileBorrowingController::class, 'requestExtension']);
    
    // Reviews
    Route::get('/books/{bookId}/reviews', [MobileReviewController::class, 'index']);
    Route::post('/books/{bookId}/reviews', [MobileReviewController::class, 'store']);
    Route::put('/reviews/{id}', [MobileReviewController::class, 'update']);
    Route::delete('/reviews/{id}', [MobileReviewController::class, 'destroy']);
    Route::post('/reviews/{id}/report', [MobileReviewController::class, 'report']);
    
    // Notifications
    Route::get('/notifications', [MobileNotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [MobileNotificationController::class, 'unreadCount']);
    Route::patch('/notifications/{id}/read', [MobileNotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [MobileNotificationController::class, 'markAllAsRead']);
    Route::delete('/notifications/{id}', [MobileNotificationController::class, 'destroy']);
    
    // Banners
    Route::get('/banners', [MobileBannerController::class, 'index']);
});

JUGA UPDATE CORS dan Middleware:

1. Pastikan CORS sudah dikonfigurasi untuk menerima request dari:
   - http://localhost:5173 (Vite dev server)
   - http://localhost:3000
   - Android emulator

2. Update bootstrap/app.php atau config jika diperlukan.

Buat semua routes dan konfigurasi sekarang.
```

---

## PROMPT 1.13: TESTING API DENGAN TERMINAL

```
Backend Laravel sudah selesai. Sekarang test semua API endpoints menggunakan terminal/curl atau Postman.

JALANKAN SERVER LARAVEL:
cd c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\backend-laravel
php artisan serve

TESTING CHECKLIST (jalankan satu per satu):

1. TEST AUTHENTICATION:

# Staff Login (harus sukses)
curl -X POST http://localhost:8000/api/staff/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@perpus.com","password":"password123"}'

# Simpan token dari response untuk test selanjutnya

# Staff Profile (dengan token)
curl http://localhost:8000/api/staff/profile \
  -H "Authorization: Bearer {TOKEN}"

# Member Register
curl -X POST http://localhost:8000/api/member/register \
  -H "Content-Type: application/json" \
  -d '{"name":"Test User","email":"test@email.com","password":"password123","phone":"08123456789","address":"Jl Test","type":"Mahasiswa"}'

# Member Login
curl -X POST http://localhost:8000/api/member/login \
  -H "Content-Type: application/json" \
  -d '{"email":"[email dari member yang sudah active]","password":"password123"}'

2. TEST CATEGORIES:

# List Categories
curl http://localhost:8000/api/staff/categories \
  -H "Authorization: Bearer {STAFF_TOKEN}"

# Create Category
curl -X POST http://localhost:8000/api/staff/categories \
  -H "Authorization: Bearer {STAFF_TOKEN}" \
  -H "Content-Type: application/json" \
  -d '{"name":"Test Category","description":"Test","icon":"Book","color":"#ff0000"}'

3. TEST BOOKS:

# List Books
curl "http://localhost:8000/api/staff/books?page=1&per_page=5" \
  -H "Authorization: Bearer {STAFF_TOKEN}"

# Search Books
curl "http://localhost:8000/api/staff/books?search=laskar" \
  -H "Authorization: Bearer {STAFF_TOKEN}"

# Book Detail
curl http://localhost:8000/api/staff/books/1 \
  -H "Authorization: Bearer {STAFF_TOKEN}"

4. TEST MEMBERS:

# List Members
curl http://localhost:8000/api/staff/members \
  -H "Authorization: Bearer {STAFF_TOKEN}"

# Pending Registrations
curl http://localhost:8000/api/staff/members/pending \
  -H "Authorization: Bearer {STAFF_TOKEN}"

5. TEST BORROWINGS:

# List Borrowings
curl http://localhost:8000/api/staff/borrowings \
  -H "Authorization: Bearer {STAFF_TOKEN}"

# Active Borrowings
curl http://localhost:8000/api/staff/borrowings/active \
  -H "Authorization: Bearer {STAFF_TOKEN}"

# Create Borrowing
curl -X POST http://localhost:8000/api/staff/borrowings \
  -H "Authorization: Bearer {STAFF_TOKEN}" \
  -H "Content-Type: application/json" \
  -d '{"member_id":1,"book_id":1}'

6. TEST DASHBOARD:

# Dashboard Stats
curl http://localhost:8000/api/staff/dashboard/stats \
  -H "Authorization: Bearer {STAFF_TOKEN}"

# Borrowing Trend
curl http://localhost:8000/api/staff/dashboard/borrowing-trend \
  -H "Authorization: Bearer {STAFF_TOKEN}"

7. TEST MOBILE ENDPOINTS:

# Mobile Books
curl http://localhost:8000/api/mobile/books \
  -H "Authorization: Bearer {MEMBER_TOKEN}"

# Popular Books
curl http://localhost:8000/api/mobile/books/popular \
  -H "Authorization: Bearer {MEMBER_TOKEN}"

# Request Borrow
curl -X POST http://localhost:8000/api/mobile/borrowings/request \
  -H "Authorization: Bearer {MEMBER_TOKEN}" \
  -H "Content-Type: application/json" \
  -d '{"book_id":5}'

# Notifications
curl http://localhost:8000/api/mobile/notifications \
  -H "Authorization: Bearer {MEMBER_TOKEN}"

JIKA ADA ERROR:
- Tampilkan error message
- Perbaiki code yang bermasalah
- Test ulang

Jalankan semua test dan perbaiki jika ada masalah.
```

---

# ═══════════════════════════════════════════════════════════════
# FASE 2: IMPLEMENTASI KE WEB STAFF (Vue 3)
# ═══════════════════════════════════════════════════════════════

---

## PROMPT 2.1: SETUP API SERVICE LAYER

```
Sekarang implementasikan backend ke Web Staff Vue.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite

PASTIKAN BACKEND LARAVEL SUDAH RUNNING di http://localhost:8000

LANGKAH:

1. INSTALL AXIOS:
   cd c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite
   npm install axios

2. BUAT FOLDER STRUKTUR:
   src/services/
   ├── api.ts              # Axios instance
   ├── authService.ts
   ├── bookService.ts
   ├── categoryService.ts
   ├── memberService.ts
   ├── borrowingService.ts
   ├── reviewService.ts
   ├── dashboardService.ts
   ├── reportService.ts
   ├── settingService.ts
   ├── bannerService.ts
   └── index.ts

3. BUAT src/services/api.ts:

import axios from 'axios'
import { useAuthStore } from '@/stores/auth'
import router from '@/router'

const api = axios.create({
  baseURL: import.meta.env.VITE_API_URL || 'http://localhost:8000/api',
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json'
  }
})

// Request interceptor - add token
api.interceptors.request.use(
  (config) => {
    const token = localStorage.getItem('staff_token')
    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }
    return config
  },
  (error) => Promise.reject(error)
)

// Response interceptor - handle errors
api.interceptors.response.use(
  (response) => response,
  (error) => {
    if (error.response?.status === 401) {
      // Token expired or invalid
      localStorage.removeItem('staff_token')
      localStorage.removeItem('staff_user')
      router.push('/login')
    }
    return Promise.reject(error)
  }
)

export default api

4. BUAT .env di root web-staff-vite:
   VITE_API_URL=http://localhost:8000/api/staff

5. BUAT SEMUA SERVICE FILES:

Contoh struktur untuk authService.ts:

import api from './api'

export interface LoginCredentials {
  email: string
  password: string
}

export interface LoginResponse {
  success: boolean
  message: string
  data: {
    token: string
    user: {
      id: number
      name: string
      email: string
      role: string
    }
  }
}

export const authService = {
  async login(credentials: LoginCredentials): Promise<LoginResponse> {
    // Note: login endpoint tidak pakai prefix /staff
    const response = await api.post('/login', credentials, {
      baseURL: 'http://localhost:8000/api/staff'
    })
    return response.data
  },

  async logout(): Promise<void> {
    await api.post('/logout')
  },

  async getProfile() {
    const response = await api.get('/profile')
    return response.data
  }
}

Buat semua service files dengan pattern yang sama. Setiap service harus mencakup semua methods yang diperlukan untuk CRUD dan operasi khusus.

Buat semua file service sekarang.
```

---

## PROMPT 2.2: UPDATE AUTH STORE & LOGIN VIEW

```
Lanjutkan implementasi Web Staff. Update Auth Store dan Login View untuk menggunakan API real.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite

1. UPDATE src/stores/auth.ts:

- Hapus semua mock data dan logic
- Implementasi dengan authService:
  - login(): call API, simpan token & user di localStorage
  - logout(): call API, hapus token & user
  - checkAuth(): cek token di localStorage, validate dengan API
  - isAuthenticated: computed dari state

2. UPDATE src/views/LoginView.vue:

- Connect ke auth store
- Handle loading state
- Handle error messages dari API
- Redirect ke dashboard setelah login sukses

3. UPDATE src/router/index.ts:

- Tambahkan navigation guard
- Redirect ke login jika belum authenticated
- Redirect ke dashboard jika sudah authenticated dan akses /login

4. TEST:
- Buka http://localhost:5173
- Login dengan: admin@perpus.com / password123
- Pastikan redirect ke dashboard
- Refresh page, pastikan tetap login
- Logout, pastikan redirect ke login

Implementasikan sekarang dan test hasilnya.
```

---

## PROMPT 2.3: UPDATE DASHBOARD VIEW

```
Lanjutkan implementasi Web Staff. Update Dashboard View untuk menggunakan API real.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\DashboardView.vue

PERUBAHAN:

1. Hapus import dari mockData store

2. Import dashboardService

3. Buat reactive state untuk:
   - stats (dari API)
   - borrowingTrend (untuk line chart)
   - categoryDistribution (untuk doughnut chart)
   - popularBooks (untuk bar chart)
   - recentTransactions (untuk tabel)
   - loading states
   - error state

4. Fetch data on mounted:
   - dashboardService.getStats()
   - dashboardService.getBorrowingTrend()
   - dashboardService.getCategoryDistribution()
   - dashboardService.getPopularBooks()
   - dashboardService.getRecentTransactions()

5. Handle loading state dengan skeleton/spinner

6. Handle error state dengan pesan error

7. Update chart data binding sesuai response API

8. Tampilkan pending confirmations badge

TEST:
- Login ke dashboard
- Pastikan semua stats card menampilkan data
- Pastikan charts render dengan benar
- Pastikan recent transactions menampilkan data

Implementasikan sekarang.
```

---

## PROMPT 2.4: UPDATE BOOKS VIEW

```
Lanjutkan implementasi Web Staff. Update Books View untuk CRUD dengan API real.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\BooksView.vue

PERUBAHAN:

1. Hapus mock data, gunakan bookService dan categoryService

2. Implementasi state:
   - books: Book[]
   - categories: Category[] (untuk dropdown)
   - pagination: { page, perPage, total }
   - filters: { search, categoryId }
   - loading: boolean
   - selectedBook: Book | null (untuk edit)
   - showModal: boolean
   - formData: BookFormData

3. Fetch functions:
   - fetchBooks(page, filters): dengan pagination
   - fetchCategories(): untuk dropdown form

4. CRUD operations:
   - handleCreate(): validate, call API, refresh list
   - handleEdit(book): set selectedBook, open modal
   - handleUpdate(): validate, call API, refresh list
   - handleDelete(id): confirm dialog, call API, refresh list

5. Search & Filter:
   - Debounce search input (300ms)
   - Filter by category
   - Reset pagination on filter change

6. Table columns:
   - Cover (image)
   - Judul
   - Penulis
   - ISBN
   - Kategori
   - Stok (total / dipinjam)
   - Aksi (Edit, Hapus, QR)

7. Modal form fields:
   - title, author, publisher, publish_year
   - isbn, category_id, stock
   - description, cover, pages, language

8. QR Code:
   - Button untuk generate/view QR
   - Display QR code modal

TEST:
- List buku dengan pagination
- Search buku
- Filter by category
- Tambah buku baru
- Edit buku
- Hapus buku

Implementasikan sekarang.
```

---

## PROMPT 2.5: UPDATE CATEGORIES VIEW

```
Lanjutkan implementasi Web Staff. Update Categories View.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\CategoriesView.vue

PERUBAHAN:

1. Gunakan categoryService

2. Implementasi CRUD lengkap:
   - List categories dengan books_count
   - Create category
   - Edit category
   - Delete category (validasi jika ada buku)

3. Table columns:
   - Icon (dengan preview)
   - Nama
   - Deskripsi
   - Warna (color badge)
   - Jumlah Buku
   - Aksi

4. Form fields:
   - name
   - description
   - icon (dropdown atau input)
   - color (color picker)

5. Delete validation:
   - Jika kategori punya buku, tampilkan error
   - Jika kosong, confirm dialog lalu delete

TEST:
- List categories
- Tambah category
- Edit category
- Delete category kosong
- Coba delete category yang punya buku

Implementasikan sekarang.
```

---

## PROMPT 2.6: UPDATE MEMBERS VIEW

```
Lanjutkan implementasi Web Staff. Update Members View.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\MembersView.vue

PERUBAHAN:

1. Gunakan memberService

2. State:
   - members: Member[]
   - pagination
   - filters: { search, type, status, hasFines }
   - selectedMember
   - showModal, showDetailModal

3. Fetch dengan filter dan pagination

4. CRUD & Actions:
   - List members
   - Create member
   - Edit member
   - Delete member (validasi borrowing aktif)
   - Toggle status (block/unblock)
   - View detail (dengan riwayat peminjaman)
   - Pay fine

5. Table columns:
   - Foto
   - Member ID
   - Nama
   - Tipe
   - Email
   - Status (badge)
   - Denda
   - Aksi

6. Filter options:
   - Search (nama, email, member_id)
   - Tipe (dropdown)
   - Status (dropdown)
   - Has fines (checkbox)

7. Detail modal:
   - Info lengkap member
   - Statistik
   - Riwayat peminjaman

8. Pay fine modal:
   - Input jumlah
   - Current fines display
   - Submit button

TEST:
- List members
- Filter dan search
- Create member
- Edit member
- Block/unblock
- Pay fine
- View detail

Implementasikan sekarang.
```

---

## PROMPT 2.7: UPDATE TRANSACTIONS VIEW

```
Lanjutkan implementasi Web Staff. Update Transactions View.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\TransactionsView.vue

PERUBAHAN:

1. Gunakan borrowingService

2. Tabs:
   - Aktif (status: active, pending)
   - Terlambat (status: overdue)
   - Riwayat (status: returned)

3. State per tab:
   - borrowings
   - pagination
   - loading

4. Table columns (Aktif & Terlambat):
   - Member (nama, member_id)
   - Buku (judul, cover)
   - Tgl Pinjam
   - Jatuh Tempo
   - Status (badge: active/overdue/pending)
   - Sisa Hari (atau hari terlambat)
   - Aksi (Proses Pengembalian)

5. Table columns (Riwayat):
   - Member
   - Buku
   - Tgl Pinjam
   - Tgl Kembali
   - Denda
   - Kondisi Buku

6. Create Borrowing:
   - Modal form
   - Select member (search)
   - Select book (search, hanya yang available)
   - Validasi otomatis dari API

7. Process Return:
   - Modal form
   - Select kondisi buku (good/damaged/lost)
   - Display calculated fine
   - Notes field
   - Submit

8. Visual indicators:
   - Badge merah untuk overdue
   - Badge kuning untuk hampir jatuh tempo (< 3 hari)

TEST:
- List transaksi per tab
- Create peminjaman baru
- Proses pengembalian
- Lihat kalkulasi denda

Implementasikan sekarang.
```

---

## PROMPT 2.8: UPDATE CONFIRMATIONS VIEW

```
Lanjutkan implementasi Web Staff. Update Confirmations View.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\ConfirmationsView.vue

PERUBAHAN:

1. Gunakan borrowingService, memberService

2. Tiga tabs:
   a) Permintaan Peminjaman (loan requests dengan status 'pending')
   b) Permintaan Perpanjangan (extension requests dengan status 'pending')
   c) Registrasi Member (members dengan status 'pending')

3. Tab Permintaan Peminjaman:
   - Table: Member, Buku, Tanggal Request, Notes, Aksi
   - Actions: Confirm, Reject
   - Reject memerlukan reason

4. Tab Permintaan Perpanjangan:
   - Table: Member, Buku, Due Date Saat Ini, Requested Due Date, Alasan, Aksi
   - Actions: Approve, Reject
   - Reject memerlukan reason

5. Tab Registrasi Member:
   - Table: Nama, Email, Tipe, Tanggal Daftar, Aksi
   - View detail (foto, identity card, dll)
   - Actions: Approve, Reject
   - Reject memerlukan reason

6. Badge counts:
   - Di sidebar atau tab header
   - Total pending per tab

7. Refresh otomatis atau manual

TEST:
- List pending di setiap tab
- Approve loan request
- Reject loan request
- Approve/reject extension
- Approve/reject registration

Implementasikan sekarang.
```

---

## PROMPT 2.9: UPDATE REVIEWS VIEW

```
Lanjutkan implementasi Web Staff. Update Reviews View.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\ReviewsView.vue

PERUBAHAN:

1. Gunakan reviewService

2. Filter tabs:
   - Semua
   - Dilaporkan (reported)
   - Normal

3. Table columns:
   - Buku (judul)
   - Member (nama)
   - Rating (stars)
   - Komentar
   - Tanggal
   - Status (reported badge jika is_reported)
   - Report Reason (jika reported)
   - Aksi

4. Actions:
   - Delete review
   - Dismiss report (untuk yang reported)

5. Confirm dialogs untuk actions

TEST:
- List reviews
- Filter reported
- Delete review
- Dismiss report

Implementasikan sekarang.
```

---

## PROMPT 2.10: UPDATE REPORTS VIEW

```
Lanjutkan implementasi Web Staff. Update Reports View.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\ReportsView.vue

PERUBAHAN:

1. Gunakan reportService

2. Report types (tabs atau cards):
   - Laporan Peminjaman
   - Laporan Member
   - Laporan Buku
   - Laporan Denda

3. Filters:
   - Date range (start_date, end_date)
   - Additional filters per report type

4. Display:
   - Summary stats cards
   - Charts jika applicable
   - Detail table

5. Export:
   - Export to PDF button
   - Export to Excel/CSV (optional)

6. Laporan Peminjaman:
   - Total peminjaman
   - Total pengembalian
   - Total keterlambatan
   - Total denda terkumpul
   - Chart trend
   - Table detail

7. Laporan Member:
   - Total per status
   - Total per tipe
   - New members
   - Most active members

8. Laporan Buku:
   - Total buku
   - By category chart
   - Most/least borrowed

9. Laporan Denda:
   - Total terkumpul
   - Total outstanding
   - By month chart

TEST:
- Generate setiap report
- Filter by date
- Export PDF (jika implemented)

Implementasikan sekarang.
```

---

## PROMPT 2.11: UPDATE SETTINGS VIEW

```
Lanjutkan implementasi Web Staff. Update Settings View.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\web-staff-vite\src\views\SettingsView.vue

PERUBAHAN:

1. Gunakan settingService

2. Load settings on mount

3. Grouped settings:

   a) Durasi Peminjaman:
      - borrow_duration_siswa
      - borrow_duration_mahasiswa
      - borrow_duration_dosen
      - borrow_duration_umum

   b) Batas Peminjaman:
      - max_books_siswa
      - max_books_mahasiswa
      - max_books_dosen
      - max_books_umum

   c) Denda:
      - fine_per_day
      - max_extension_days

   d) Informasi Perpustakaan:
      - library_name
      - library_address
      - library_phone

4. Form dengan validation:
   - Numbers harus positif
   - Required fields

5. Save button:
   - Save all settings
   - Show success/error message

6. Reset to default (optional)

TEST:
- Load settings
- Edit settings
- Save settings
- Reload dan verify persisted

Implementasikan sekarang.
```

---

## PROMPT 2.12: FINAL TEST WEB STAFF

```
Lakukan testing menyeluruh untuk Web Staff Vue.

TESTING CHECKLIST:

1. AUTHENTICATION:
   [ ] Login dengan kredensial valid
   [ ] Login dengan kredensial invalid (tampil error)
   [ ] Logout
   [ ] Session persist setelah refresh
   [ ] Redirect ke login jika tidak authenticated

2. DASHBOARD:
   [ ] Stats cards menampilkan data benar
   [ ] Charts render dengan data
   [ ] Recent transactions menampilkan
   [ ] Loading states bekerja

3. BOOKS:
   [ ] List dengan pagination
   [ ] Search bekerja
   [ ] Filter category bekerja
   [ ] Create book
   [ ] Edit book
   [ ] Delete book (validasi)

4. CATEGORIES:
   [ ] List categories
   [ ] Create category
   [ ] Edit category
   [ ] Delete empty category
   [ ] Cannot delete category with books

5. MEMBERS:
   [ ] List dengan filter
   [ ] Create member
   [ ] Edit member
   [ ] Block/unblock
   [ ] Pay fine
   [ ] View detail & history

6. TRANSACTIONS:
   [ ] List aktif, terlambat, riwayat
   [ ] Create peminjaman
   [ ] Process pengembalian
   [ ] Fine calculation

7. CONFIRMATIONS:
   [ ] Pending loans
   [ ] Pending extensions
   [ ] Pending registrations
   [ ] Approve/reject actions

8. REVIEWS:
   [ ] List reviews
   [ ] Filter reported
   [ ] Delete review
   [ ] Dismiss report

9. REPORTS:
   [ ] Generate reports
   [ ] Filter by date

10. SETTINGS:
    [ ] Load settings
    [ ] Save settings

JIKA ADA BUG:
- List bug yang ditemukan
- Perbaiki
- Test ulang

Jalankan semua test dan perbaiki masalah yang ditemukan.
```

---

# ═══════════════════════════════════════════════════════════════
# FASE 3: IMPLEMENTASI KE MOBILE ANDROID (Kotlin)
# ═══════════════════════════════════════════════════════════════

---

## PROMPT 3.1: SETUP NETWORKING LAYER (RETROFIT)

```
Sekarang implementasikan backend ke Mobile Android.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid

PENTING: 
- VS Code tidak mendeteksi error Kotlin dengan baik
- Setiap perubahan, jalankan: ./gradlew assembleDebug untuk cek compile errors
- Buat kode dengan hati-hati, perhatikan syntax Kotlin

LANGKAH:

1. UPDATE app/build.gradle.kts - tambah dependencies:

dependencies {
    // Existing dependencies...
    
    // Networking
    implementation("com.squareup.retrofit2:retrofit:2.9.0")
    implementation("com.squareup.retrofit2:converter-gson:2.9.0")
    implementation("com.squareup.okhttp3:okhttp:4.12.0")
    implementation("com.squareup.okhttp3:logging-interceptor:4.12.0")
    
    // Coroutines
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-android:1.7.3")
    implementation("org.jetbrains.kotlinx:kotlinx-coroutines-core:1.7.3")
    
    // ViewModel
    implementation("androidx.lifecycle:lifecycle-viewmodel-compose:2.7.0")
    implementation("androidx.lifecycle:lifecycle-runtime-compose:2.7.0")
    
    // DataStore for token storage
    implementation("androidx.datastore:datastore-preferences:1.0.0")
}

2. SYNC GRADLE dan pastikan tidak ada error

3. BUAT FOLDER STRUKTUR:
   app/src/main/java/com/pinjaminperpus/mobile_android/
   ├── data/
   │   ├── local/
   │   │   └── TokenManager.kt
   │   ├── remote/
   │   │   ├── api/
   │   │   │   ├── AuthApi.kt
   │   │   │   ├── BookApi.kt
   │   │   │   ├── BorrowingApi.kt
   │   │   │   ├── ReviewApi.kt
   │   │   │   ├── NotificationApi.kt
   │   │   │   └── BannerApi.kt
   │   │   ├── dto/
   │   │   │   ├── request/
   │   │   │   └── response/
   │   │   └── RetrofitClient.kt
   │   ├── repository/
   │   │   ├── AuthRepository.kt
   │   │   ├── BookRepository.kt
   │   │   ├── BorrowingRepository.kt
   │   │   ├── ReviewRepository.kt
   │   │   ├── NotificationRepository.kt
   │   │   └── BannerRepository.kt
   │   └── model/
   │       └── (existing models, akan di-update)

4. BUAT TokenManager.kt:

package com.pinjaminperpus.mobile_android.data.local

import android.content.Context
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.map

private val Context.dataStore by preferencesDataStore(name = "auth_prefs")

class TokenManager(private val context: Context) {
    
    companion object {
        private val TOKEN_KEY = stringPreferencesKey("auth_token")
        private val MEMBER_ID_KEY = stringPreferencesKey("member_id")
    }
    
    val token: Flow<String?> = context.dataStore.data.map { preferences ->
        preferences[TOKEN_KEY]
    }
    
    suspend fun saveToken(token: String) {
        context.dataStore.edit { preferences ->
            preferences[TOKEN_KEY] = token
        }
    }
    
    suspend fun clearToken() {
        context.dataStore.edit { preferences ->
            preferences.remove(TOKEN_KEY)
            preferences.remove(MEMBER_ID_KEY)
        }
    }
    
    fun getTokenSync(): String? {
        // For synchronous access in interceptor
        return null // Will implement with runBlocking or different approach
    }
}

5. BUAT RetrofitClient.kt:

package com.pinjaminperpus.mobile_android.data.remote

import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

object RetrofitClient {
    
    // Ganti dengan IP address komputer jika test di device fisik
    // Untuk emulator Android: 10.0.2.2 adalah localhost komputer host
    private const val BASE_URL = "http://10.0.2.2:8000/api/mobile/"
    
    private var authToken: String? = null
    
    fun setToken(token: String?) {
        authToken = token
    }
    
    private val loggingInterceptor = HttpLoggingInterceptor().apply {
        level = HttpLoggingInterceptor.Level.BODY
    }
    
    private val okHttpClient = OkHttpClient.Builder()
        .addInterceptor(loggingInterceptor)
        .addInterceptor { chain ->
            val request = chain.request().newBuilder()
            authToken?.let { token ->
                request.addHeader("Authorization", "Bearer $token")
            }
            request.addHeader("Accept", "application/json")
            request.addHeader("Content-Type", "application/json")
            chain.proceed(request.build())
        }
        .connectTimeout(30, TimeUnit.SECONDS)
        .readTimeout(30, TimeUnit.SECONDS)
        .writeTimeout(30, TimeUnit.SECONDS)
        .build()
    
    private val retrofit = Retrofit.Builder()
        .baseURL(BASE_URL)
        .client(okHttpClient)
        .addConverterFactory(GsonConverterFactory.create())
        .build()
    
    // API instances
    val authApi: AuthApi by lazy { retrofit.create(AuthApi::class.java) }
    val bookApi: BookApi by lazy { retrofit.create(BookApi::class.java) }
    val borrowingApi: BorrowingApi by lazy { retrofit.create(BorrowingApi::class.java) }
    val reviewApi: ReviewApi by lazy { retrofit.create(ReviewApi::class.java) }
    val notificationApi: NotificationApi by lazy { retrofit.create(NotificationApi::class.java) }
    val bannerApi: BannerApi by lazy { retrofit.create(BannerApi::class.java) }
}

6. JALANKAN: ./gradlew assembleDebug
   Pastikan compile sukses

Buat semua file dengan code lengkap. Setelah selesai, jalankan gradle build untuk verifikasi.
```

---

## PROMPT 3.2: BUAT API INTERFACES & DTOs

```
Lanjutkan implementasi Mobile. Buat semua API interfaces dan DTOs.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\data\remote

PENTING: Jalankan ./gradlew assembleDebug setelah setiap file untuk cek error!

1. BUAT response DTOs di dto/response/:

ApiResponse.kt:
package com.pinjaminperpus.mobile_android.data.remote.dto.response

import com.google.gson.annotations.SerializedName

data class ApiResponse<T>(
    @SerializedName("success") val success: Boolean,
    @SerializedName("message") val message: String,
    @SerializedName("data") val data: T?
)

data class PaginatedResponse<T>(
    @SerializedName("data") val data: List<T>,
    @SerializedName("current_page") val currentPage: Int,
    @SerializedName("last_page") val lastPage: Int,
    @SerializedName("per_page") val perPage: Int,
    @SerializedName("total") val total: Int
)

LoginResponse.kt:
data class LoginResponse(
    @SerializedName("token") val token: String,
    @SerializedName("member") val member: MemberResponse
)

data class MemberResponse(
    @SerializedName("id") val id: Int,
    @SerializedName("member_id") val memberId: String,
    @SerializedName("name") val name: String,
    @SerializedName("email") val email: String,
    @SerializedName("phone") val phone: String,
    @SerializedName("address") val address: String,
    @SerializedName("type") val type: String,
    @SerializedName("status") val status: String,
    @SerializedName("photo") val photo: String?,
    @SerializedName("fines") val fines: Int,
    @SerializedName("active_borrowings_count") val activeBorrowingsCount: Int = 0,
    @SerializedName("total_borrowed") val totalBorrowed: Int = 0
)

BookResponse.kt, BorrowingResponse.kt, ReviewResponse.kt, NotificationResponse.kt, CategoryResponse.kt, BannerResponse.kt
(Buat semua sesuai dengan response dari API Laravel)

2. BUAT request DTOs di dto/request/:

LoginRequest.kt:
data class LoginRequest(
    @SerializedName("email") val email: String,
    @SerializedName("password") val password: String
)

RegisterRequest.kt:
data class RegisterRequest(
    @SerializedName("name") val name: String,
    @SerializedName("email") val email: String,
    @SerializedName("password") val password: String,
    @SerializedName("phone") val phone: String,
    @SerializedName("address") val address: String,
    @SerializedName("type") val type: String
)

BorrowRequest.kt, ReviewRequest.kt, ExtensionRequest.kt
(Buat sesuai kebutuhan)

3. BUAT API interfaces di api/:

AuthApi.kt:
package com.pinjaminperpus.mobile_android.data.remote.api

import com.pinjaminperpus.mobile_android.data.remote.dto.request.*
import com.pinjaminperpus.mobile_android.data.remote.dto.response.*
import retrofit2.http.*

interface AuthApi {
    @POST("../member/register")
    suspend fun register(@Body request: RegisterRequest): ApiResponse<MemberResponse>
    
    @POST("../member/login")
    suspend fun login(@Body request: LoginRequest): ApiResponse<LoginResponse>
    
    @POST("logout")
    suspend fun logout(): ApiResponse<Unit>
    
    @GET("profile")
    suspend fun getProfile(): ApiResponse<MemberResponse>
    
    @PUT("profile")
    suspend fun updateProfile(@Body request: UpdateProfileRequest): ApiResponse<MemberResponse>
    
    @POST("change-password")
    suspend fun changePassword(@Body request: ChangePasswordRequest): ApiResponse<Unit>
}

BookApi.kt:
interface BookApi {
    @GET("books")
    suspend fun getBooks(
        @Query("page") page: Int = 1,
        @Query("per_page") perPage: Int = 20,
        @Query("search") search: String? = null,
        @Query("category_id") categoryId: Int? = null
    ): ApiResponse<PaginatedResponse<BookResponse>>
    
    @GET("books/{id}")
    suspend fun getBookById(@Path("id") id: Int): ApiResponse<BookResponse>
    
    @GET("books/popular")
    suspend fun getPopularBooks(): ApiResponse<List<BookResponse>>
    
    @GET("books/recommended")
    suspend fun getRecommendedBooks(): ApiResponse<List<BookResponse>>
    
    @GET("books/search")
    suspend fun searchBooks(@Query("q") query: String): ApiResponse<List<BookResponse>>
    
    @GET("categories")
    suspend fun getCategories(): ApiResponse<List<CategoryResponse>>
}

BorrowingApi.kt, ReviewApi.kt, NotificationApi.kt, BannerApi.kt
(Buat semua sesuai dengan endpoints API)

4. JALANKAN: ./gradlew assembleDebug
   Fix semua error sebelum lanjut

Buat semua file DTOs dan API interfaces sekarang. Pastikan compile sukses.
```

---

## PROMPT 3.3: BUAT REPOSITORIES

```
Lanjutkan implementasi Mobile. Buat Repository layer.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\data\repository

PENTING: Jalankan ./gradlew assembleDebug setelah setiap file!

1. BUAT AuthRepository.kt:

package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.remote.RetrofitClient
import com.pinjaminperpus.mobile_android.data.remote.dto.request.*
import com.pinjaminperpus.mobile_android.data.remote.dto.response.*

class AuthRepository {
    private val api = RetrofitClient.authApi
    
    suspend fun login(email: String, password: String): Result<LoginResponse> {
        return try {
            val response = api.login(LoginRequest(email, password))
            if (response.success && response.data != null) {
                RetrofitClient.setToken(response.data.token)
                Result.success(response.data)
            } else {
                Result.failure(Exception(response.message))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
    
    suspend fun register(
        name: String,
        email: String,
        password: String,
        phone: String,
        address: String,
        type: String
    ): Result<MemberResponse> {
        return try {
            val response = api.register(
                RegisterRequest(name, email, password, phone, address, type)
            )
            if (response.success && response.data != null) {
                Result.success(response.data)
            } else {
                Result.failure(Exception(response.message))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
    
    suspend fun logout(): Result<Unit> {
        return try {
            api.logout()
            RetrofitClient.setToken(null)
            Result.success(Unit)
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
    
    suspend fun getProfile(): Result<MemberResponse> {
        return try {
            val response = api.getProfile()
            if (response.success && response.data != null) {
                Result.success(response.data)
            } else {
                Result.failure(Exception(response.message))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
}

2. BUAT BookRepository.kt:

class BookRepository {
    private val api = RetrofitClient.bookApi
    
    suspend fun getBooks(
        page: Int = 1,
        perPage: Int = 20,
        search: String? = null,
        categoryId: Int? = null
    ): Result<PaginatedResponse<BookResponse>> {
        return try {
            val response = api.getBooks(page, perPage, search, categoryId)
            if (response.success && response.data != null) {
                Result.success(response.data)
            } else {
                Result.failure(Exception(response.message))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
    
    suspend fun getBookById(id: Int): Result<BookResponse> { ... }
    suspend fun getPopularBooks(): Result<List<BookResponse>> { ... }
    suspend fun getRecommendedBooks(): Result<List<BookResponse>> { ... }
    suspend fun searchBooks(query: String): Result<List<BookResponse>> { ... }
    suspend fun getCategories(): Result<List<CategoryResponse>> { ... }
}

3. BUAT BorrowingRepository.kt:

class BorrowingRepository {
    private val api = RetrofitClient.borrowingApi
    
    suspend fun getBorrowings(): Result<List<BorrowingResponse>> { ... }
    suspend fun getActiveBorrowings(): Result<List<BorrowingResponse>> { ... }
    suspend fun requestBorrow(bookId: Int): Result<BorrowingResponse> { ... }
    suspend fun requestReturn(borrowingId: Int): Result<Unit> { ... }
    suspend fun requestExtension(
        borrowingId: Int,
        days: Int,
        reason: String?
    ): Result<Unit> { ... }
}

4. BUAT ReviewRepository.kt, NotificationRepository.kt, BannerRepository.kt
   (Dengan pattern yang sama)

5. JALANKAN: ./gradlew assembleDebug
   Fix semua error

Buat semua repository dengan code lengkap.
```

---

## PROMPT 3.4: BUAT VIEWMODELS

```
Lanjutkan implementasi Mobile. Buat ViewModels untuk setiap screen.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\ui\screens

PENTING: Jalankan ./gradlew assembleDebug setelah setiap ViewModel!

BUAT VIEWMODELS:

1. login/LoginViewModel.kt:

package com.pinjaminperpus.mobile_android.ui.screens.login

import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.repository.AuthRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class LoginUiState(
    val isLoading: Boolean = false,
    val isSuccess: Boolean = false,
    val error: String? = null
)

class LoginViewModel : ViewModel() {
    private val repository = AuthRepository()
    
    private val _uiState = MutableStateFlow(LoginUiState())
    val uiState: StateFlow<LoginUiState> = _uiState.asStateFlow()
    
    fun login(email: String, password: String) {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoading = true, error = null)
            
            repository.login(email, password)
                .onSuccess {
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        isSuccess = true
                    )
                }
                .onFailure { e ->
                    _uiState.value = _uiState.value.copy(
                        isLoading = false,
                        error = e.message ?: "Login gagal"
                    )
                }
        }
    }
    
    fun clearError() {
        _uiState.value = _uiState.value.copy(error = null)
    }
}

2. register/RegisterViewModel.kt (similar pattern)

3. home/HomeViewModel.kt:

data class HomeUiState(
    val isLoading: Boolean = false,
    val banners: List<BannerResponse> = emptyList(),
    val categories: List<CategoryResponse> = emptyList(),
    val popularBooks: List<BookResponse> = emptyList(),
    val recommendedBooks: List<BookResponse> = emptyList(),
    val error: String? = null
)

class HomeViewModel : ViewModel() {
    private val bookRepository = BookRepository()
    private val bannerRepository = BannerRepository()
    
    private val _uiState = MutableStateFlow(HomeUiState())
    val uiState: StateFlow<HomeUiState> = _uiState.asStateFlow()
    
    init {
        loadData()
    }
    
    fun loadData() {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoading = true)
            
            // Load data in parallel
            val bannersResult = bannerRepository.getBanners()
            val categoriesResult = bookRepository.getCategories()
            val popularResult = bookRepository.getPopularBooks()
            val recommendedResult = bookRepository.getRecommendedBooks()
            
            _uiState.value = _uiState.value.copy(
                isLoading = false,
                banners = bannersResult.getOrDefault(emptyList()),
                categories = categoriesResult.getOrDefault(emptyList()),
                popularBooks = popularResult.getOrDefault(emptyList()),
                recommendedBooks = recommendedResult.getOrDefault(emptyList()),
                error = bannersResult.exceptionOrNull()?.message
            )
        }
    }
    
    fun refresh() = loadData()
}

4. catalog/CatalogViewModel.kt:

data class CatalogUiState(
    val isLoading: Boolean = false,
    val isLoadingMore: Boolean = false,
    val books: List<BookResponse> = emptyList(),
    val categories: List<CategoryResponse> = emptyList(),
    val selectedCategoryId: Int? = null,
    val searchQuery: String = "",
    val currentPage: Int = 1,
    val hasMorePages: Boolean = true,
    val error: String? = null
)

class CatalogViewModel : ViewModel() {
    // Implement search, filter, pagination
}

5. detail/BookDetailViewModel.kt
6. history/HistoryViewModel.kt
7. scanner/QRScannerViewModel.kt
8. notification/NotificationViewModel.kt
9. profile/ProfileViewModel.kt

Buat semua ViewModels dengan code lengkap. Jalankan gradle build setelah selesai.
```

---

## PROMPT 3.5: UPDATE SCREENS - LOGIN & REGISTER

```
Lanjutkan implementasi Mobile. Update Login dan Register screens untuk menggunakan ViewModel dan API.

LOKASI: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\ui\screens

PENTING: 
- Baca file existing terlebih dahulu sebelum edit
- Perhatikan syntax Kotlin dengan hati-hati
- Jalankan ./gradlew assembleDebug setelah edit

1. UPDATE login/LoginScreen.kt:

PERUBAHAN:
- Import ViewModel
- Gunakan viewModel() untuk mendapatkan LoginViewModel
- Collect uiState dengan collectAsState()
- Update button click untuk call viewModel.login()
- Handle loading state (disable button, show progress)
- Handle error state (show snackbar/dialog)
- Handle success -> navigate to home

Contoh pattern:
@Composable
fun LoginScreen(
    onNavigateToRegister: () -> Unit,
    onNavigateToHome: () -> Unit,
    viewModel: LoginViewModel = viewModel()
) {
    val uiState by viewModel.uiState.collectAsState()
    
    // Handle success navigation
    LaunchedEffect(uiState.isSuccess) {
        if (uiState.isSuccess) {
            onNavigateToHome()
        }
    }
    
    // UI dengan state handling
    // ...
}

2. UPDATE register/RegisterScreen.kt:

PERUBAHAN:
- Inject RegisterViewModel
- Form state untuk semua fields
- Validation
- Submit -> call viewModel.register()
- Handle loading, error, success states
- Success -> show message & navigate back to login

3. JALANKAN: ./gradlew assembleDebug

4. TEST di emulator:
   - Pastikan backend Laravel running
   - Buka app, coba login
   - Coba register
   - Cek error handling

Update kedua screens sekarang dengan code lengkap.
```

---

## PROMPT 3.6: UPDATE SCREENS - HOME

```
Lanjutkan implementasi Mobile. Update Home Screen.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\ui\screens\home\HomeScreen.kt

PENTING: Baca file existing dulu, lalu update secara hati-hati!

PERUBAHAN:

1. Import ViewModel dan collect state

2. Ganti MockData dengan data dari viewModel.uiState:
   - Banners dari uiState.banners
   - Categories dari uiState.categories
   - Popular books dari uiState.popularBooks
   - Recommended books dari uiState.recommendedBooks

3. Handle loading state:
   - Tampilkan shimmer/skeleton saat loading
   - Atau CircularProgressIndicator

4. Handle error state:
   - Tampilkan error message
   - Button retry

5. Pull-to-refresh:
   - Wrap dengan SwipeRefresh
   - onRefresh = { viewModel.refresh() }

6. Navigation:
   - Tap book -> onNavigateToBookDetail(bookId)
   - Tap notification -> onNavigateToNotifications()
   - Tap profile -> onNavigateToProfile()
   - Tap category -> onNavigateToCatalog(categoryId)

7. PASTIKAN mapping data dari API response ke UI:
   - Cover URL dari API
   - Rating, review count
   - Stock info

JALANKAN: ./gradlew assembleDebug

TEST:
- Home screen loads data dari API
- Banners carousel
- Categories
- Book sections
- Pull to refresh

Update HomeScreen sekarang.
```

---

## PROMPT 3.7: UPDATE SCREENS - CATALOG

```
Lanjutkan implementasi Mobile. Update Catalog Screen.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\ui\screens\catalog\CatalogScreen.kt

PERUBAHAN:

1. Inject CatalogViewModel

2. State dari ViewModel:
   - books list
   - categories
   - search query
   - selected category
   - loading states

3. Search dengan debounce:
   - 300ms delay
   - Trigger search saat user berhenti typing

4. Category filter:
   - Horizontal chips
   - Tap untuk filter
   - "Semua" untuk clear filter

5. Pagination:
   - Load more saat scroll ke bawah
   - Detect dengan LazyColumn/LazyGrid onReachEnd
   - Loading indicator di bottom

6. Book card:
   - Cover image (Coil/AsyncImage)
   - Title, author
   - Rating
   - Availability badge

7. Tap book -> navigate to detail

JALANKAN: ./gradlew assembleDebug

TEST:
- Books load dengan pagination
- Search bekerja
- Filter category bekerja
- Load more on scroll

Update CatalogScreen sekarang.
```

---

## PROMPT 3.8: UPDATE SCREENS - BOOK DETAIL

```
Lanjutkan implementasi Mobile. Update Book Detail Screen.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\ui\screens\detail\BookDetailScreen.kt

PERUBAHAN:

1. Inject BookDetailViewModel

2. Load book detail by ID dari navigation argument

3. Tabs: Deskripsi | Ulasan
   - Deskripsi: full description, info buku
   - Ulasan: list reviews, average rating

4. Button "Pinjam Buku":
   - Validasi availability
   - Confirmation dialog
   - Call viewModel.requestBorrow()
   - Handle loading, success, error

5. Reviews:
   - Load dari API
   - Display rating, comment, user name, date
   - Button "Tulis Ulasan" (jika sudah pernah pinjam)

6. Write Review Dialog:
   - Rating picker (stars)
   - Comment text field
   - Submit button

JALANKAN: ./gradlew assembleDebug

TEST:
- Book detail loads
- Tabs work
- Request borrow
- View reviews
- Add review (jika applicable)

Update BookDetailScreen sekarang.
```

---

## PROMPT 3.9: UPDATE SCREENS - HISTORY

```
Lanjutkan implementasi Mobile. Update History Screen.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\ui\screens\history\HistoryScreen.kt

PERUBAHAN:

1. Inject HistoryViewModel

2. Tabs: Dipinjam | Selesai

3. Tab Dipinjam:
   - List active borrowings
   - Card: cover, title, borrow date, due date, days remaining
   - Status badge: normal / hampir tempo / terlambat
   - Button "Perpanjang"
   - Button "Kembalikan"

4. Tab Selesai:
   - List returned borrowings
   - Card: cover, title, dates, return date
   - Fine info (jika ada)
   - Button "Tulis Ulasan"

5. Perpanjang action:
   - Dialog: pilih durasi, reason
   - Submit -> viewModel.requestExtension()
   - Success message

6. Kembalikan action:
   - Navigate to QR Scanner dengan mode RETURN

JALANKAN: ./gradlew assembleDebug

TEST:
- Active borrowings load
- Completed borrowings load
- Status indicators correct
- Extension request
- Navigate to scanner for return

Update HistoryScreen sekarang.
```

---

## PROMPT 3.10: UPDATE SCREENS - QR SCANNER

```
Lanjutkan implementasi Mobile. Update QR Scanner Screen.

FILE: c:\projekUkom-PinjamInPerpus\pinjamin-perpus-tampilan\mobileandroid\app\src\main\java\com\pinjaminperpus\mobile_android\ui\screens\scanner\QRScannerScreen.kt

PERUBAHAN:

1. Inject QRScannerViewModel

2. Mode toggle: BORROW | RETURN

3. Camera permission handling:
   - Request permission
   - Handle granted/denied

4. QR scan result:
   - Parse JSON: { type: "book", id: X, isbn: "XXX" }
   - Validate format

5. Mode BORROW:
   - Parse book ID dari QR
   - Call viewModel.requestBorrow(bookId)
   - Show success/error dialog

6. Mode RETURN:
   - Parse book ID dari QR
   - Find active borrowing untuk book tersebut
   - Call viewModel.requestReturn()
   - Show success dialog

7. Error handling:
   - Invalid QR format
   - Book not found
   - No active borrowing (untuk return)
   - Network error

JALANKAN: ./gradlew assembleDebug

TEST:
- Camera opens
- Mode switch works
- QR scan triggers action
- Success/error feedback

Update QRScannerScreen sekarang.
```

---

## PROMPT 3.11: UPDATE SCREENS - NOTIFICATIONS & PROFILE

```
Lanjutkan implementasi Mobile. Update Notification dan Profile screens.

1. NOTIFICATION SCREEN:

FILE: .../ui/screens/notification/NotificationScreen.kt

PERUBAHAN:
- Inject NotificationViewModel
- Load notifications dari API
- Display dengan icon berdasarkan type
- Visual: read vs unread
- Tap -> mark as read
- Pull to refresh

2. PROFILE SCREEN:

FILE: .../ui/screens/profile/ProfileScreen.kt

PERUBAHAN:
- Inject ProfileViewModel
- Load profile dari API
- Display: photo, name, member_id, stats
- Menu items:
  - Edit Profile -> EditProfileScreen
  - Settings -> SettingsScreen (local settings)
  - Help -> HelpScreen (static content)
  - About -> AboutScreen (static content)
  - Logout -> confirm dialog, clear token, navigate to login

3. EDIT PROFILE (jika ada):
- Form: name, phone, address
- Save -> call API
- Success feedback

JALANKAN: ./gradlew assembleDebug

TEST:
- Notifications load
- Mark as read
- Profile loads
- Menu navigation
- Logout clears session

Update kedua screens sekarang.
```

---

## PROMPT 3.12: SETUP NAVIGATION & DEPENDENCY INJECTION

```
Lanjutkan implementasi Mobile. Setup navigation dengan auth state dan simple DI.

1. UPDATE Navigation dengan Auth State:

FILE: .../ui/navigation/PinjamInNavigation.kt

PERUBAHAN:
- Check auth state (token exists)
- Start destination: Login atau Home based on auth
- Pass callbacks untuk navigation between screens
- Handle logout -> clear backstack, go to login

2. BUAT Simple ServiceLocator untuk DI:

FILE: .../di/ServiceLocator.kt

object ServiceLocator {
    private var tokenManager: TokenManager? = null
    
    fun init(context: Context) {
        tokenManager = TokenManager(context)
    }
    
    fun provideTokenManager(): TokenManager {
        return tokenManager ?: throw IllegalStateException("ServiceLocator not initialized")
    }
    
    // Repositories
    fun provideAuthRepository() = AuthRepository()
    fun provideBookRepository() = BookRepository()
    fun provideBorrowingRepository() = BorrowingRepository()
    // ... etc
}

3. UPDATE MainActivity:

- Initialize ServiceLocator
- Load saved token
- Set token to RetrofitClient

4. JALANKAN: ./gradlew assembleDebug

TEST:
- App starts correctly
- Login flow -> Home
- Logout -> Login
- Session persists after app restart

Implementasikan sekarang.
```

---

## PROMPT 3.13: FINAL TEST MOBILE

```
Lakukan testing menyeluruh untuk Mobile Android.

PASTIKAN:
1. Backend Laravel running di localhost:8000
2. Emulator running atau device connected
3. Build sukses: ./gradlew assembleDebug

TESTING CHECKLIST:

1. AUTHENTICATION:
   [ ] Register member baru
   [ ] Login dengan kredensial valid
   [ ] Login dengan kredensial invalid (error message)
   [ ] Session persist setelah app restart
   [ ] Logout clears session

2. HOME SCREEN:
   [ ] Banners load
   [ ] Categories load
   [ ] Popular books load
   [ ] Recommended books load
   [ ] Pull to refresh
   [ ] Navigate to book detail

3. CATALOG:
   [ ] Books load dengan pagination
   [ ] Search works
   [ ] Filter by category works
   [ ] Load more on scroll
   [ ] Navigate to detail

4. BOOK DETAIL:
   [ ] Detail loads
   [ ] Tabs work (Deskripsi/Ulasan)
   [ ] Reviews load
   [ ] Request borrow (jika eligible)
   [ ] Add review (jika pernah pinjam)

5. HISTORY:
   [ ] Active borrowings load
   [ ] Completed borrowings load
   [ ] Status indicators correct
   [ ] Request extension
   [ ] Navigate to scanner

6. QR SCANNER:
   [ ] Camera permission
   [ ] Mode switch
   [ ] Scan QR borrow
   [ ] Scan QR return

7. NOTIFICATIONS:
   [ ] Load notifications
   [ ] Mark as read
   [ ] Pull to refresh

8. PROFILE:
   [ ] Profile loads
   [ ] Menu navigation
   [ ] Logout works

JIKA ADA ERROR:
- Cek Logcat untuk error messages
- Fix dan rebuild
- Test ulang

Jalankan semua test. List bug yang ditemukan dan perbaiki.
```

---

# ═══════════════════════════════════════════════════════════════
# CHECKLIST PROGRESS
# ═══════════════════════════════════════════════════════════════

## FASE 1: Backend Laravel
- [ ] 1.1: Database Migrations
- [ ] 1.2: Eloquent Models
- [ ] 1.3: Database Seeders
- [ ] 1.4: Auth Controllers
- [ ] 1.5: Book & Category Controllers
- [ ] 1.6: Member Controllers
- [ ] 1.7: Borrowing Controllers
- [ ] 1.8: Extension Request Controllers
- [ ] 1.9: Review & Notification Controllers
- [ ] 1.10: Dashboard & Report Controllers
- [ ] 1.11: Settings & Banner Controllers
- [ ] 1.12: API Routes
- [ ] 1.13: API Testing

## FASE 2: Web Staff Vue
- [ ] 2.1: API Service Layer
- [ ] 2.2: Auth Store & Login
- [ ] 2.3: Dashboard View
- [ ] 2.4: Books View
- [ ] 2.5: Categories View
- [ ] 2.6: Members View
- [ ] 2.7: Transactions View
- [ ] 2.8: Confirmations View
- [ ] 2.9: Reviews View
- [ ] 2.10: Reports View
- [ ] 2.11: Settings View
- [ ] 2.12: Final Test

## FASE 3: Mobile Android
- [ ] 3.1: Retrofit Setup
- [ ] 3.2: API Interfaces & DTOs
- [ ] 3.3: Repositories
- [ ] 3.4: ViewModels
- [ ] 3.5: Login & Register Screens
- [ ] 3.6: Home Screen
- [ ] 3.7: Catalog Screen
- [ ] 3.8: Book Detail Screen
- [ ] 3.9: History Screen
- [ ] 3.10: QR Scanner Screen
- [ ] 3.11: Notifications & Profile
- [ ] 3.12: Navigation & DI
- [ ] 3.13: Final Test

---

*Copy-paste setiap prompt secara berurutan untuk pengembangan lengkap sistem PinjamIn Perpus.*
