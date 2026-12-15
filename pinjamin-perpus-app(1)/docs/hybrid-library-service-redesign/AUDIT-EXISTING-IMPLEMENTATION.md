# AUDIT IMPLEMENTASI EXISTING — Hybrid Library Service & Sirkulasi

Dokumen ini adalah hasil pembacaan langsung source code repository (bukan
kutipan dokumentasi lama). Setiap klaim menyebut lokasi file. Bila sesuatu
tidak dapat diverifikasi, ditulis sebagai **keterbatasan audit**.

| Field | Nilai |
|---|---|
| Tanggal audit | Audit dijalankan pada kondisi repository saat dokumen ini dibuat |
| Cakupan | `backend-laravel/`, `web-staff-vite/`, `mobileandroid/`, `docs/` |
| Sifat | Read-only. Tidak ada file kode yang diubah |
| Metode | Baca model, migration, route, controller, service, view, store, service frontend, dan struktur Kotlin |

---

## 1. Struktur repository & teknologi

```
pinjamin-perpus-app(1)/
├─ backend-laravel/     Laravel (PHP), API-only, Sanctum token, MySQL/SQLite
├─ web-staff-vite/      Vue 3 + TypeScript + Vite (rolldown-vite) + Pinia + Tailwind 3
├─ mobileandroid/       Kotlin + Jetpack Compose + CameraX (QR scan)
├─ docs/                Dokumentasi lama + dokumentasi rancangan
├─ db-setup.bat, run-*.bat, adbreverse, 8000   skrip lokal (tidak relevan rancangan)
```

### 1.1 Backend

| Aspek | Kondisi aktual |
|---|---|
| Framework | Laravel, API-only (rute di `routes/api.php`, 493 baris) |
| Auth | Laravel Sanctum (`auth:sanctum`), login terpusat di `AuthController` |
| Otorisasi | Middleware `staff-only` + `permission:<slug>` (`app/Http/Middleware/EnsurePermission.php`) |
| Mobile guard | `active-member` (`app/Http/Middleware/EnsureActiveMember.php`) menukar `User` menjadi `Member` lewat `setUserResolver` |
| Service layer | `app/Services/Circulation/LoanService.php`, `app/Services/Fines/*`, `app/Services/Audit/AuditLogger.php`, `app/Services/Notifications/*` |
| Jumlah permission | 60 slug (`database/seeders/RolePermissionSeeder.php`), dijaga test `test_no_new_permission_slugs_were_introduced` |
| Role sistem | `admin`, `kasir`, `book_manager`, `member_manager`, `moderator` |
| Test | 108 test / 394 asersi menurut `docs/hybrid-library-service/STATUS-IMPLEMENTASI.md`; berkas nyata: `tests/Feature/{LoanServiceTest,HybridLibraryEndpointsTest,MemberIdentityTest,RbacTest,AuthTest,...}.php` |

### 1.2 Frontend Web Staff

| Aspek | Kondisi aktual |
|---|---|
| Router | `src/router/index.ts`, 17 route anak `MainLayout`, guard `requiresAuth` + `meta.permission` |
| Sidebar | `src/components/layout/TheSidebar.vue`, 15 item, badge `confirmations.view` + `reviews.view` + notifikasi |
| State | Pinia: `stores/auth.ts` (permission set), `stores/badge.ts` (polling 30 detik), `stores/notification.ts`, `stores/mockData.ts` |
| Service | 17 file di `src/services/`, pola objek literal + axios instance `api.ts` |
| Komponen reusable | `BaseModal`, `BaseButton`, `BaseCard`, `BaseBadge`, `BaseInput`, `BaseSelect`, `DataTable`, `SearchInput`, `ConfirmDialog`, `StatsCard`, `WebcamCapture`, `IdentityCardCapture`, chart (Chart.js) |
| Pola halaman | Header + kartu statistik + segmented control (tombol `variant="primary"/"ghost"`) + `DataTable` + `BaseModal` untuk aksi (lihat `ConfirmationsView.vue`, `TransactionsView.vue`) |
| QR | `qrcode.vue` untuk menampilkan/mengunduh QR buku (`BooksView.vue`) dan QR anggota (`MembersView.vue`) |

### 1.3 Mobile

| Aspek | Kondisi aktual |
|---|---|
| Framework | Kotlin + Compose, Retrofit (`ApiService`), repository per domain |
| Layar sirkulasi | `ui/screens/detail/BookDetailScreen.kt`, `ui/screens/history/HistoryScreen.kt`, `ui/screens/scanner/QRScannerScreen.kt` |
| ViewModel | `BorrowingViewModel.kt` (loadActive, requestReturn, requestExtension, bayar denda), `QrScannerViewModel.kt` (ScanMode LOGIN/BORROW/RETURN/EXTEND) |
| Repository | `BorrowingRepository.kt` → `POST /mobile/borrowings/request`, `/{id}/extend`, `/{id}/request-return` |
| Catatan | Mobile **tidak** punya endpoint approval; seluruh approval ada di sisi staff |

---

## 2. Inventaris database (aktual)

Bukan karangan: nama tabel/kolom diambil dari `database/migrations/` dan model.

### 2.1 Tabel yang relevan dengan sirkulasi

| Tabel | Kolom penting (aktual) | Catatan |
|---|---|---|
| `members` | `id, user_id, membership_type_id, member_id, account_type(guest/member), name, email(nullable, unique), password, phone, address, type(Siswa/Mahasiswa/Dosen/Umum), status(active/blocked/pending), is_blocked_by_fine, photo, identity_card, nik(16, unique nullable), institutional_type, institutional_number, nisn, institution_name, fines, fcm_token…` | `user_id` FK **cascade** ke `users`; `borrowings.member_id` **cascade** ke `members` |
| `books` | `id, title, author, publisher, publish_year, isbn(unique), category_id, stock, replacement_price, description, cover, pages, language` | **Model stok.** Tidak ada `available_stock` tersimpan, tidak ada `book_copies`. `isbn` wajib & unik |
| `borrowings` | `id, member_id, book_id, borrow_date, due_date, return_date, status, fine, book_condition, processed_by, notes, created_at, updated_at, source(default 'unknown'), condition_on_loan, received_by` | Status enum: `pending, active, returned, overdue, waiting_return, cancelled`. `book_condition` enum: `good, fair, poor, damaged, lost` |
| `extension_requests` | `id, borrowing_id, member_id, request_date, current_due_date, requested_due_date, new_due_date, extension_days, requested_days, reason, status(pending/approved/rejected), processed_by, processed_date, rejection_reason, source` | Satu baris = satu pengajuan/perpanjangan |
| `fine_cases` | `id, code, member_id, borrowing_id(nullable), status(unpaid/pending/paid/failed/expired/cancelled/partially_paid), origin(automatic/manual), subtotal_amount, paid_amount, outstanding_amount, currency, issued_at, due_at, paid_at, created_by_user_id, notes, metadata` | |
| `fine_charges`, `fine_transactions`, `fine_payments` | rincian charge, transaksi pembayaran (manual/Xendit), pembayaran legacy | |
| `transaction_audit_logs` | `id, actor_type(staff/member/system), actor_id, channel(web_staff/mobile/system), action, subject_type, subject_id, before(json), after(json), ip, user_agent, notes, created_at` | Append-only, hanya `created_at` |
| `staff_activity_logs` | aktivitas akun staff | Bukan log transaksi |
| `roles`, `permissions`, `permission_role` | RBAC; `permissions.is_admin_only` | |

### 2.2 Tabel yang **tidak** ada (penting untuk rancangan)

- Tidak ada `loan_items` / `loan_details` → **satu baris `borrowings` = satu buku**.
- Tidak ada `returns` → pengembalian dicatat sebagai kolom pada `borrowings`.
- Tidak ada `borrow_requests` → pengajuan peminjaman mobile = `borrowings.status = 'pending'`.
- Tidak ada `renewal_requests` terpisah → perpanjangan memakai `extension_requests`.
- Tidak ada `book_copies` / eksemplar (sesuai `docs/architecture/book-copy-management/` yang tidak diimplementasikan; juga ditegaskan komentar migrasi `2026_11_16_000001`).

### 2.3 Index yang ada (pencarian & sirkulasi)

| Tabel | Index |
|---|---|
| `members` | `member_id` (unique), `email` (unique), `status`, `nik` (unique), `members_name_index`, `members_phone_index` |
| `books` | `isbn` (unique + index), `title`, `author` |
| `borrowings` | `status`, `borrow_date`, `due_date`, `source` |
| `extension_requests` | `status`, `source` |
| `transaction_audit_logs` | `(subject_type,subject_id)`, `(actor_type,actor_id)`, `(channel,created_at)`, `action`, `created_at` |

**Tidak ada** index komposit `(member_id,status)` atau `(book_id,status)` pada
`borrowings`, padahal `LoanService` menanyakan pola itu di setiap validasi
(`Borrowing::where('book_id')->whereIn('status', …)->count()`).

---

## 3. Backend — peta perilaku sirkulasi

### 3.1 `App\Services\Circulation\LoanService`

Satu-satunya sumber aturan sirkulasi **untuk jalur staff**.

| Method | Perilaku aktual | Lock/transaksi |
|---|---|---|
| `quote(Member, Book)` | Mengembalikan `eligible`, `errors[]`, ringkasan member/book/loan tanpa menulis | Tidak perlu |
| `availableStock(Book)` | `max(0, stock - count(borrowings where book_id and status in ACTIVE_STATUSES))` | Baca |
| `countActiveLoans(Member)` | hitung `ACTIVE_STATUSES` | Baca |
| `hasActiveLoanForBook` | cek duplikat judul yang sama | Baca |
| `hasOutstandingFines` | delegasi ke `FineManagementService` | Baca |
| `createLoan(...)` | bikin `pending` atau `active` (`auto_confirm`), set `source`, audit | `DB::transaction`, lock `books` → `members`, revalidasi di dalam lock |
| `confirmLoan(...)` | `pending` → `active`, revalidasi kuota/stok/denda | Lock `books` → `members` → `borrowings` |
| `cancelLoan(...)` | `pending` → `cancelled`, tulis alasan ke `notes` | Lock `borrowings` |
| `returnLoan(...)` | `active/overdue/waiting_return` → `returned`, hitung denda, `lost` mengurangi `books.stock` | Lock `books` → `members` → `borrowings` |
| `extendLoan(...)` | perpanjang langsung, catat baris `extension_requests` berstatus `approved` | Lock `books` → `borrowings` |

`ACTIVE_STATUSES = ['pending','active','overdue','waiting_return']`.

### 3.2 Definisi "stok tersedia" yang **berbeda** di dua tempat

| Lokasi | Status yang dihitung "terpinjam" | Efek |
|---|---|---|
| `LoanService::availableStock()` / `assertCanBorrow()` | `pending, active, overdue, waiting_return` | Benar |
| `Book::getBorrowedCountAttribute()` → `available_stock` (dipakai katalog, mobile, `BookController`) | `active, overdue, pending` — **`waiting_return` tidak dihitung** | Stok tampak lebih besar 1 untuk setiap buku yang sedang menunggu konfirmasi pengembalian |
| `BookController::index` filter `?available=1` | raw SQL `IN ("active","pending","overdue")` | Sama: mengabaikan `waiting_return` |

Karena `Mobile\BorrowingController::requestBorrow()` memakai
`$book->available_stock`, jalur mobile **bisa menerima pengajuan ketika stok
sebenarnya sudah habis** (satu salinan sedang `waiting_return`). Lihat `F-07`.

### 3.3 Pemetaan endpoint sirkulasi (staff)

| Method | Path | Permission | Handler | Perilaku |
|---|---|---|---|---|
| GET | `/api/members` | `members.view` | `MemberController@index` | daftar + filter |
| GET | `/api/members/search` | `members.view` | `MemberController@search` | cari nama/nomor/phone/email/nik/nomor institusi, exact `member_id` diprioritaskan, `limit` ≤ 50 |
| GET | `/api/members/{id}` | `members.view` | `MemberController@show` | detail |
| GET | `/api/members/{id}/borrowings` | `members.view` | `MemberController@borrowings` | riwayat pinjaman anggota, filter `status` |
| GET | `/api/books` | publik | `BookController@index` | `search` (judul/penulis/isbn), `available` filter (raw SQL), paginasi |
| GET | `/api/books/{id}` | publik | `BookController@show` | detail + `available_stock` |
| POST | `/api/books/find-by-qr` | publik | `BookController@findByQr` | parse JSON `{id}` atau ISBN mentah |
| GET | `/api/books/{id}/qr-code` | `books.qr` | `BookController@qrCode` | PNG base64 atau `qr_data` JSON |
| GET | `/api/borrowings` | `borrowings.view` | `BorrowingController@index` | filter `search,status(multi),member_id,book_id,from_date,to_date,overdue` |
| GET | `/api/borrowings/quote` | `borrowings.view` | `BorrowingController@quote` | pratinjau 1 buku |
| POST | `/api/borrowings` | `borrowings.create` (+`borrowings.approve` untuk `auto_confirm`) | `BorrowingController@store` | 1 buku / request |
| GET | `/api/borrowings/{id}` | `borrowings.view` | `show` | detail + `extensionRequests` |
| POST | `/api/borrowings/{id}/confirm` | `borrowings.approve` | `confirm` | `pending` → `active` |
| POST | `/api/borrowings/{id}/reject` | `borrowings.reject` | `reject` | `pending` → `cancelled` |
| POST | `/api/borrowings/{id}/extend` | `borrowings.approve` | `extend` | perpanjangan langsung |
| POST | `/api/borrowings/{id}/return` | `borrowings.return` | `returnBook` | pengembalian langsung |
| POST | `/api/borrowings/{id}/confirm-return` | `borrowings.return.approve` | `confirmReturn` | konfirmasi pengembalian mobile (handler sama) |
| POST | `/api/borrowings/{id}/reject-return` | `borrowings.return.approve` | `rejectReturn` | tolak pengembalian |
| POST | `/api/borrowings/scan-borrow` | `borrowings.scan` | `scanBorrow` | QR/ISBN → `store()` |
| POST | `/api/borrowings/scan-return` | `borrowings.scan` | `scanReturn` | QR/ISBN → cari pinjaman aktif buku itu |
| GET | `/api/borrowings/{active,pending,waiting-return,overdue}` | `borrowings.view` | — | daftar terfilter |
| POST | `/api/borrowings/update-overdue` | `borrowings.overdue.update` | `updateOverdueStatus` | job manual |
| GET | `/api/extensions` | `borrowings.view` | `ExtensionRequestController@index` | filter `status` |
| GET | `/api/extensions/pending` | `borrowings.view` | `pending` | |
| POST | `/api/extensions/{id}/approve` | `extensions.approve` | `approve` | ubah `borrowings.due_date` |
| POST | `/api/extensions/{id}/reject` | `extensions.reject` | `reject` | simpan `rejection_reason` |
| GET | `/api/confirmations` | `confirmations.view` | `ConfirmationController@index` | 4 kelompok pending sekaligus (tanpa paginasi) |
| GET | `/api/confirmations/counts` | `confirmations.view` | `counts` | badge |

### 3.4 Endpoint mobile (jalur pengajuan)

| Method | Path | Handler | Perilaku |
|---|---|---|---|
| POST | `/api/mobile/borrowings/request` | `Mobile\BorrowingController@requestBorrow` | validasi **sendiri** (bukan `LoanService`), `Borrowing::create` langsung, `status=pending`, `source` tidak diisi → `'unknown'` |
| POST | `/api/mobile/borrowings/{id}/extend` | `requestExtension` | validasi sendiri: harus `active`, tidak overdue, batas `approved`, tidak ada pending |
| POST | `/api/mobile/borrowings/{id}/request-return` | `requestReturn` | `active/overdue` → `waiting_return`, tanpa audit, tanpa lock |
| GET | `/api/mobile/borrowings/{id}/extensions` | `extensionRequests` | riwayat |


---

## 4. Rekonstruksi flow yang benar-benar berjalan

Urutan langkah di bawah dibaca dari controller/service, bukan dari dokumen lama.

### 4.1 Peminjaman staff (satu buku)

```
TransactionsView.vue (modal "Peminjaman Baru")
  -> pilih member (dropdown GET /members?status=active&per_page=100)
  -> pilih buku (dropdown GET /books?per_page=100)
  -> debounce watcher -> GET /borrowings/quote?member_id&book_id
  -> tombol simpan aktif hanya bila quote.eligible
  -> POST /borrowings {member_id, book_id, auto_confirm:true, book_condition}
      -> BorrowingController@store -> LoanService::createLoan (DB::transaction + lock)
      -> status 'active', processed_by = staff, source 'web_staff'
      -> notifikasi BORROWING_APPROVED
  -> modal ditutup, tabel di-refresh
```

Keterbatasan nyata: dropdown memuat **maksimal 100** anggota dan **100** buku
sekali di `onMounted`; tidak ada pencarian di dalam form, tidak ada scan,
tidak bisa lebih dari satu buku, dan tidak ada ringkasan transaksi
multi-buku. Lihat `F-13`.

### 4.2 Pengembalian staff

```
TransactionsView.vue -> tombol "Kembalikan" pada baris pinjaman aktif
  -> modal kondisi buku (good/fair/poor/damaged/lost)
  -> POST /borrowings/{id}/return {book_condition}
      -> LoanService::returnLoan (lock books -> members -> borrowings)
      -> status 'returned', return_date hari ini, received_by = staff
      -> FineManagementService::generateFromReturn -> fine_cases + charges
         (denda keterlambatan / kerusakan / hilang)
      -> bila 'lost': books.stock-- (satu-satunya mutasi stok)
      -> audit borrowing.returned
```

Tidak ada pencarian anggota lebih dulu, tidak ada daftar pinjaman anggota
terpilih, dan tidak ada pratinjau denda sebelum konfirmasi (denda baru
terlihat setelah transaksi selesai).

### 4.3 Perpanjangan staff

```
TransactionsView.vue -> tombol "Perpanjang" pada baris pinjaman
  -> modal isi hari (default 7) + alasan
  -> POST /borrowings/{id}/extend {days, reason}
      -> LoanService::extendLoan
        - status harus active/overdue
        - days 1..90
        - maxRenewals = jumlah SEMUA baris extension_requests borrowing ini
        - due_date += days
        - buat extension_requests (status approved, source web_staff)
      -> audit borrowing.extended
```

### 4.4 Pengajuan peminjaman mobile -> konfirmasi staff

```
Mobile BookDetail -> POST /mobile/borrowings/request {book_id}
  -> Mobile\BorrowingController@requestBorrow
    - status member active, tidak punya denda, kuota, stok accessor, duplikat
    - Borrowing::create(status pending, borrow_date=now, due_date=now+durasi)
    - TIDAK menulis source, TIDAK menulis audit log, TIDAK memakai lock
  -> (pending ini mengikat stok karena ACTIVE_STATUSES memuat 'pending')

Staff buka /confirmations -> tab "Peminjaman"
  -> GET /confirmations (semua pending sekaligus)
  -> modal setuju (pilih kondisi buku) -> POST /borrowings/{id}/confirm
      -> LoanService::confirmLoan (revalidasi stok/kuota/denda di dalam lock)
  -> atau modal tolak + alasan -> POST /borrowings/{id}/reject {reason}
      -> status 'cancelled', alasan ditulis ke kolom notes
```

### 4.5 Pengajuan pengembalian mobile -> konfirmasi staff

```
Mobile History -> POST /mobile/borrowings/{id}/request-return
  -> status 'waiting_return' (tanpa audit, tanpa lock)

Staff /confirmations -> tab "Pengembalian"
  -> modal setuju (kondisi buku) -> POST /borrowings/{id}/confirm-return
      -> handler sama dengan returnBook -> LoanService::returnLoan
  -> atau tolak -> POST /borrowings/{id}/reject-return {reason}
      -> status kembali ke active/overdue, alasan ditulis ke notes (menimpa notes lama)
```

### 4.6 Pengajuan perpanjangan mobile -> persetujuan staff

```
Mobile History -> POST /mobile/borrowings/{id}/extend {reason}
  -> ExtensionRequest::create(status pending,
       requested_due_date = due_date + setting extension_days)

Staff /confirmations -> tab "Perpanjangan"
  -> POST /extensions/{id}/approve {new_due_date?}
      - cek status harus 'pending'
      - new_due_date = payload atau kolom new_due_date
      - extension_requests.status = approved, processed_by = staff
      - borrowings.due_date = new_due_date        <- MENIMPA, bukan menambah
      - notifikasi in-app
  -> POST /extensions/{id}/reject {reason}
```

### 4.7 Persetujuan pendaftaran anggota (bercampur di halaman Konfirmasi)

```
/confirmations -> tab "Pendaftaran"
  -> GET /confirmations/registrations (members.status = pending, account_type = member)
  -> POST /members/{id}/approve  |  POST /members/{id}/reject {reason}
```

Inilah alasan halaman Konfirmasi tidak bisa dihapus begitu saja: satu halaman
melayani **dua domain** (keanggotaan dan sirkulasi) dengan satu permission
`confirmations.view`.

---

## 5. Audit halaman Web Staff (yang menyentuh sirkulasi)

| Halaman | File | Fungsi | UI/UX aktual | Aksi | Permission | Kekurangan |
|---|---|---|---|---|---|---|
| Transaksi | `views/TransactionsView.vue` (1077 baris) | daftar pinjaman aktif + riwayat | 2 kartu statistik, segmented `active/history`, `DataTable`, 5 modal (return, detail, new, extend, confirm-dialog) | kembali, perpanjang, detail, pinjam baru | `borrowings.view` + masing-masing aksi | tanpa konteks anggota; modal per buku; pencarian global saja; tanpa scan; tanpa ringkasan multi-buku; tanpa tab pengajuan |
| Konfirmasi | `views/ConfirmationsView.vue` (973 baris) | 4 kelompok pending | 4 kartu statistik, 4 tab, `DataTable` per tab, 3 modal (approve/reject/detail) | setujui/tolak pendaftaran, pinjam, kembali, perpanjang | `confirmations.view` + `members.approve/reject`, `borrowings.approve/reject`, `borrowings.return.approve`, `extensions.approve/reject` | memuat SEMUA pending tanpa paginasi; tidak ada validasi ulang yang terlihat staff; pengajuan perpanjangan hanya menampilkan tanggal; tidak ada riwayat keputusan; route terpisah dari sirkulasi |
| Manajemen Member | `views/MembersView.vue` (912 baris) | CRUD anggota + QR + daftar tanpa akun + tautkan akun + reset password | tabel + modal form panjang | daftar, ubah, status, QR, tautkan akun, reset | `members.*` | tidak ada aksi "layani di meja" yang mengarah ke sirkulasi dengan anggota terpilih |
| Manajemen Buku | `views/BooksView.vue` (603 baris) | CRUD buku + QR | tabel + modal form + modal QR | tambah/ubah/hapus/QR | `books.*` | tidak ada pencarian ISBN khusus/scan; kolom stok tersedia diambil dari accessor yang mengabaikan `waiting_return` |
| Denda | `views/FinesView.vue` | daftar fine case, bayar manual/gateway | tabel + kartu agregat server | bayar | `fines.*` | tidak tertaut ke konteks sirkulasi (anggota yang sama harus dicari ulang) |
| Dashboard | `views/DashboardView.vue` | statistik + tautan ke `/confirmations` | kartu + chart | navigasi | `dashboard.view` | menautkan ke halaman Konfirmasi yang akan dikonsolidasikan |

### 5.1 Navigasi saat ini (urutan sidebar)

`Dashboard -> Manajemen Buku -> Storage Media -> Kategori Buku -> Manajemen User ->
Manajemen Member -> Transaksi -> Manajemen Denda -> Konfirmasi -> Laporan ->
Moderasi Ulasan -> Notifikasi -> Manajemen Staff -> Role & Permission -> Pengaturan`

Tiga entri menu bersinggungan langsung dengan pelayanan meja: **Transaksi**,
**Denda**, **Konfirmasi**. Staff harus berpindah halaman untuk satu pelayanan
lengkap (mis. pinjam -> periksa denda -> konfirmasi pengembalian mobile).

### 5.2 Dead / salah-kontrak pada frontend (temuan sampingan)

| Lokasi | Masalah |
|---|---|
| `services/extensionService.ts` -> `getStatistics()` | memanggil `GET /extension-requests/statistics` yang **tidak ada** di `routes/api.php` -> 404 (method tidak dipakai halaman mana pun) |
| `services/extensionService.ts` -> `rejectExtension()` | mengirim `{rejection_reason}`, backend `ExtensionRequestController@reject` memvalidasi `reason` -> 422 bila dipakai |
| `services/bookService.ts` -> `updateStock`, `searchByIsbn`, `getStatistics` | memanggil `/books/{id}/stock`, `/books/isbn/{isbn}`, `/books/statistics` — ketiganya **tidak ada** -> 404 |
| `types/index.ts` -> `BorrowingStatus` | hanya `active/returned/overdue/borrowed`; tidak memuat `pending`, `waiting_return`, `cancelled` yang benar-benar dipakai API |

---

## 6. Audit RBAC

| Slug | Dipakai endpoint sirkulasi | Role yang memegang |
|---|---|---|
| `borrowings.view` | daftar, detail, quote, extensions, member borrowings | admin, kasir, member_manager |
| `borrowings.create` | `POST /borrowings` | admin, kasir |
| `borrowings.approve` | confirm, extend | admin, kasir |
| `borrowings.reject` | reject peminjaman | admin, kasir |
| `borrowings.return` | `POST /borrowings/{id}/return` | admin, kasir |
| `borrowings.return.approve` | confirm-return, reject-return | admin, kasir |
| `borrowings.scan` | scan-borrow, scan-return | admin, kasir |
| `borrowings.overdue.update` | update-overdue | admin, kasir |
| `extensions.approve` / `.reject` | approve/reject perpanjangan | admin, kasir |
| `confirmations.view` | `/confirmations*` | admin, kasir, member_manager |
| `members.view` | pencarian anggota | admin, kasir, member_manager, book_manager |
| `members.approve` / `.reject` | persetujuan pendaftaran | admin, member_manager |
| `fines.view` / `.pay` / `.gateway` / `.create` | denda | admin, kasir |
| `books.view` | pencarian buku | semua role kecuali moderator |

Catatan penting untuk rancangan:

1. Test `HybridLibraryEndpointsTest::test_no_new_permission_slugs_were_introduced`
   **mengunci jumlah permission = 60**. Menambah slug baru akan menggagalkan
   test itu kecuali test diperbarui secara sadar. Rancangan ini karena itu
   **tidak menambah slug baru**.
2. `permissions.is_admin_only` membuat sebagian slug tidak bisa diberikan ke
   custom role. Semua slug sirkulasi saat ini **bukan** admin-only.
3. Validasi permission dilakukan backend via middleware `permission:`. Frontend
   hanya menyembunyikan tombol (`authStore.hasPermission`). Ini sudah benar dan
   harus dipertahankan.
4. Celah: `POST /borrowings/scan-borrow` dijaga `borrowings.scan` tetapi
   memanggil `store()` yang izin normalnya `borrowings.create`. Role yang hanya
   punya `borrowings.scan` bisa membuat pinjaman. Lihat `F-16`.
5. `member_manager` memegang `borrowings.view` + `confirmations.view` tetapi
   **tidak** memegang `borrowings.approve`. Artinya role ini bisa melihat
   pengajuan tetapi tidak bisa memprosesnya — relevan saat badge Sirkulasi
   dipasang: badge harus menghitung hanya yang boleh diproses, atau tetap
   menghitung semua tetapi aksi dinonaktifkan dengan alasan yang jelas.

---

## 7. Audit dokumentasi lama

| Dokumen lama | Status terhadap kode |
|---|---|
| `docs/hybrid-library-service/STATUS-IMPLEMENTASI.md` | **Paling akurat**. Menyatakan Phase 1-2 selesai, `Mobile/BorrowingController` belum memakai `LoanService`, dan "pending mengikat stok" — ketiganya terverifikasi di kode |
| `ANALISIS-DAN-RANCANGAN-HYBRID-LIBRARY-SERVICE.md` (1407 baris) | Rancangan pra-implementasi. Bagian besar sudah jadi; yang belum: penyatuan aturan mobile dan penyatuan halaman konfirmasi |
| `AUDIT-FRONTEND.md`, `AUDIT-BACKEND.md`, `AUDIT-DATABASE.md` | Audit lama; temuan `BE-xx` masih relevan sebagai jejak, tetapi kondisi halaman sudah berubah (mis. `TransactionsView` kini punya `auto_confirm` dan `quote`) |
| `BUSINESS-RULES.md`, `SPESIFIKASI-API.md`, `SPESIFIKASI-HALAMAN.md`, `USER-FLOW.md`, `IMPLEMENTATION-ROADMAP.md` | Rencana. Tidak memuat konsep **halaman Sirkulasi terpadu** dan tidak memutuskan nasib pemisahan Konfirmasi |
| `docs/architecture/book-copy-management/*` (23 dokumen) | Rancangan sistem **eksemplar** yang **tidak diimplementasikan** dan **tidak dipakai** pada redesign ini (batasan: tetap model stok) |

Kesimpulan: rancangan lama tidak salah, tetapi berhenti pada "aturan terpusat
untuk staff" dan belum menyatukan pengajuan mobile ke satu workspace, belum
menetapkan pemilihan anggota sebagai prasyarat, dan belum memutuskan nasib
halaman Konfirmasi.

---

## 8. Daftar temuan (F-xx)

Setiap temuan diverifikasi dari source code. Tingkat dampak: **K**ritis /
**T**inggi / **S**edang / **R**endah.

### 8.1 Kebenaran transaksi & konsistensi data

| ID | Dampak | Temuan | Bukti | Akibat |
|---|---|---|---|---|
| **F-01** | K | Persetujuan perpanjangan mobile **menimpa** `borrowings.due_date` dengan `new_due_date` yang dihitung saat pengajuan dibuat | `ExtensionRequestController@approve` (`$borrowing->update(['due_date' => $newDueDate])`) | Bila staf sudah memperpanjang langsung (atau menyetujui perpanjangan lain) sesudah pengajuan masuk, jatuh tempo **mundur** dan perpanjangan hilang |
| **F-02** | K | Persetujuan perpanjangan tidak memakai `DB::transaction`/lock dan tidak memeriksa status pinjaman terkini (dikembalikan? sudah diperpanjang?) | `ExtensionRequestController@approve` — hanya `if status !== 'pending'` sebelum update | Dua staf klik bersamaan -> dua kali `due_date` berubah; pinjaman yang sudah `returned`/`waiting_return` masih bisa "diperpanjang" |
| **F-03** | T | Tidak ada validasi ulang batas perpanjangan saat approve; batas hanya dicek di sisi pengaju | `LoanService::extendLoan` menghitung `extensionRequests()->count()` (semua status); mobile & `ExtensionRequestController@store` menghitung `status='approved'`; `getMaxRenewals()` dari tipe keanggotaan vs `Setting::max_extensions` | Dua definisi "jumlah perpanjangan"; pengajuan yang menumpuk bisa melewati batas |
| **F-04** | T | `scanReturn` mencari pinjaman aktif **berdasarkan buku saja**, tanpa konteks anggota | `BorrowingController@scanReturn` -> `Borrowing::where('book_id')->whereIn('status',[active,overdue])->first()` | Dengan stok > 1, ada beberapa pinjaman aktif untuk judul yang sama; staf bisa mengembalikan **pinjaman anggota lain** |
| **F-05** | T | Alasan penolakan pengembalian **menimpa** kolom `notes` pinjaman | `BorrowingController@rejectReturn` -> `'notes' => 'Pengembalian ditolak: '…` | Catatan petugas saat serah terima hilang; tidak ada riwayat penolakan |
| **F-06** | T | Penolakan peminjaman juga menulis alasan ke `notes`; tidak ada kolom alasan tersendiri | `LoanService::cancelLoan` -> `'notes' => $reason` | Riwayat alasan penolakan tercampur catatan operasional |
| **F-07** | T | Definisi stok tersedia berbeda: accessor `Book::available_stock` mengabaikan `waiting_return`, `LoanService` menghitungnya | `Book::getBorrowedCountAttribute` vs `LoanService::ACTIVE_STATUSES`; `BookController@index` raw SQL juga mengabaikan `waiting_return` | Mobile bisa mengajukan pinjaman saat stok sebenarnya habis; katalog menampilkan stok berlebih |
| **F-08** | T | Jalur mobile **tidak** memakai `LoanService` dan tidak berada dalam transaksi/lock | `Mobile\BorrowingController@requestBorrow` memakai `Borrowing::create` langsung | Aturan ganda; dua pengajuan bersamaan dapat melampaui stok (TOCTOU). Dinyatakan juga di `STATUS-IMPLEMENTASI.md`
| **F-08a** | T | Aturan mobile berbeda dari `assertCanBorrow`: **tidak** memeriksa `is_blocked_by_fine`, kuota/duplikat memakai `['active','pending','overdue']` (tanpa `waiting_return`), stok memakai accessor `available_stock` | `Mobile/BorrowingController.php:141-170`, `Book.php:86` | Anggota yang diblokir tetap dapat mengajukan; kuota dan stok dapat terlampaui; keputusan stok memakai definisi yang salah (lihat F-07) |
| **F-09** | S | Pengajuan mobile tidak mengisi `borrowings.source` dan tidak menulis audit | `requestBorrow`/`requestReturn` tanpa `source`, tanpa `AuditLogger` | Riwayat tidak bisa dibedakan mobile vs meja; `source` berisi `'unknown'` |
| **F-10** | S | `requestReturn` mengubah status langsung tanpa lock/audit | `Mobile\BorrowingController@requestReturn` | Tidak ada jejak siapa/kapan mengajukan; rawan ditimpa proses lain |

### 8.2 Stok, kode, dan integritas

| ID | Dampak | Temuan | Bukti | Akibat |
|---|---|---|---|---|
| **F-11** | S | `books.stock` bisa berubah lewat `BookController@update` tanpa memeriksa pinjaman aktif | `BookController@update` menerima `stock` bebas | Staf bisa menurunkan stok di bawah jumlah pinjaman aktif -> `available_stock` jadi 0 paksa, data tidak konsisten |
| **F-12** | T | Riwayat sirkulasi bisa **hilang** karena FK cascade | `borrowings.member_id` cascade ke `members`; `borrowings.book_id` cascade ke `books`; `members.user_id` cascade ke `users` | Menghapus buku/anggota/akun menghapus riwayat pinjaman dan audit terkait |
| **F-13** | S | Form peminjaman memuat maksimal 100 anggota + 100 buku sekali, tanpa pencarian/scan | `TransactionsView.vue` `fetchOptions()` (`per_page: 100`) | Anggota/buku ke-101 tidak bisa dipilih sama sekali di form itu |
| **F-14** | S | `ConfirmationController@index` mengembalikan seluruh pending tanpa paginasi | `ConfirmationController@index` | Halaman melambat saat antrean besar; badge menghitung ulang setiap 30 detik |

### 8.3 Keamanan & otorisasi

| ID | Dampak | Temuan | Bukti | Akibat |
|---|---|---|---|---|
| **F-15** | T | QR anggota berisi **password plaintext** agar bisa login via scan | `MembersView.vue` `getQRData()` menyertakan `data.password`; catatan UI di file yang sama | Siapa pun yang memfoto kartu anggota bisa mengambil alih akun |
| **F-16** | S | `scan-borrow` dijaga `borrowings.scan` tetapi menjalankan alur `store()` yang butuh `borrowings.create` | `BorrowingController@scanBorrow` memanggil `$this->store($request)` | Bypass izin secara tidak langsung bila suatu saat ada role scan-only |
| **F-17** | S | `POST /api/books/find-by-qr` publik, menerima JSON `{id}`/ISBN dan mengembalikan data buku + stok | `BookController@findByQr`, route publik | Bukan kebocoran data sensitif, tetapi endpoint publik dipakai untuk alur meja; perlu dicatat sebagai permukaan serangan enumerasi |
| **F-18** | S | Persetujuan tidak menyimpan sidik validasi (stok/kuota saat approve) ke audit | `LoanService::confirmLoan` mencatat snapshot pinjaman, bukan hasil validasi | Sulit membuktikan mengapa approve ditolak/diterima di kemudian hari |

### 8.4 UX & operasional

| ID | Dampak | Temuan | Bukti |
|---|---|---|---|
| **F-19** | S | Pelayanan meja tersebar di 3 menu (Transaksi, Konfirmasi, Denda); satu pelayanan = 2-3 perpindahan halaman | Sidebar `TheSidebar.vue` |
| **F-20** | S | Tidak ada pemilihan anggota sebagai konteks transaksi; pengembalian/perpanjangan dimulai dari baris tabel pinjaman | `TransactionsView.vue` |
| **F-21** | S | Tidak ada ringkasan transaksi sebelum konfirmasi untuk pengembalian (denda baru tampil setelah transaksi) | `openReturnModal` |
| **F-22** | R | Tidak ada state kosong/loading yang konsisten antar panel; pesan error dominan `console.error` | `api.ts` interceptor + tiap view |
| **F-23** | R | Tipe `Borrowing` di frontend tidak memuat status nyata (`pending`, `waiting_return`, `cancelled`) | `types/index.ts` |
| **F-24** | S | Badge `confirmations.view` menghitung pendaftaran + 3 transaksi; `member_manager` melihat badge tetapi tidak bisa memproses transaksi | `badge.ts`, `ConfirmationController@counts`, RBAC |

### 8.5 Konsistensi status & penjadwalan

| ID | Dampak | Temuan | Bukti |
|---|---|---|---|
| **F-25** | T | Status `overdue` **tidak pernah** diperbarui otomatis. Satu-satunya pengubah adalah `POST /borrowings/update-overdue` (manual) dan `Borrowing::updateOverdueStatus()` yang tidak dipanggil siapa pun. Tidak ada jadwal di `app/Console/Kernel.php` maupun `routes/console.php` | `Borrowing.php:252`, `BorrowingController.php:606`, `routes/api.php:309` | Pinjaman lewat jatuh tempo tetap `status='active'`; laporan "terlambat" dan aturan berbasis status menjadi **tidak akurat**; aturan "overdue tidak boleh diperpanjang" (D-05) **gagal** bila hanya memeriksa status. Wajib memakai perbandingan tanggal (`due_date < today`) |

---

## 9. Keterbatasan audit

1. **Database produksi tidak diperiksa langsung.** Struktur dibaca dari
   migration + model. Bila ada drift manual di server, hal itu tidak terdeteksi.
2. **`lockForUpdate` adalah no-op di SQLite** (dinyatakan pada
   `STATUS-IMPLEMENTASI.md`). Jaminan penguncian baris hanya berlaku di MySQL.
3. **Tidak ada test runner frontend**, hanya `npm run typecheck` dan
   `npm run build`. Perilaku UI tidak bisa diverifikasi otomatis.
4. **Mobile tidak di-build pada audit ini**; perilaku dibaca dari source Kotlin
   (`BorrowingRepository`, `BorrowingViewModel`, `QrScannerViewModel`).
5. Antrean `Jobs`, `Events`, `Listeners`, dan scheduler tidak ditelusuri
   menyeluruh; hanya bagian yang memengaruhi status pinjaman
   (`updateOverdueStatus`) yang diperiksa.
