# 01 — REPOSITORY AUDIT

Status: **DESIGN ONLY — tidak ada kode yang diubah.**
Metode: pembacaan file langsung, `git status`, inspeksi skema MySQL read-only.
Semua klaim di bawah punya bukti path. Yang tidak bisa dibuktikan ditandai **GAP** atau **OPEN QUESTION**.

---

## 1. Identitas Repository

| Item | Nilai | Bukti |
|---|---|---|
| Root workspace | `C:\projekUkom-PinjamInPerpus` | — |
| Project dir | `pinjamin-perpus-app(1)` | — |
| Branch aktif | `feature/perubahan-kompleks-user` | `git branch --show-current` |
| HEAD | `a1b19bd` | `git log -1 --oneline` |
| Perubahan tak ter-commit saat audit | `backend-laravel/storage/backups/` (untracked), `mobileandroid/.kotlin/errors/*.log` (untracked) | `git status --short` |
| Perubahan source oleh pekerjaan ini | **tidak ada** | `git status --short` sebelum & sesudah |

### Struktur tingkat atas

```
pinjamin-perpus-app(1)/
├── backend-laravel/      # Laravel 12 API (PHP 8.2)
├── mobileandroid/        # Android native, Kotlin + Compose
├── web-staff-vite/       # Dashboard staff, Vue 3 + TS + Vite
├── .claude/ .idea/ .kilo/ # tooling, bukan aplikasi
└── docs/                 # DIBUAT oleh pekerjaan ini
```

---

## 2. Backend Laravel

### 2.1 Stack terverifikasi

| Komponen | Versi | Bukti |
|---|---|---|
| PHP | `^8.2` | `backend-laravel/composer.json` |
| Laravel Framework | `^12.0` | `composer.json` |
| Laravel Sanctum | `^4.3` | `composer.json` |
| simple-qrcode | `^4.2` | `composer.json` (`simplesoftwareio/simple-qrcode`) |
| maatwebsite/excel | `^3.1` | `composer.json` |
| PDF library | **tidak ada** | `composer.json` tidak memuat dompdf/mpdf/snappy |
| Ekstensi PHP aktif | `gd`, `intl`, `mbstring`, `zip`, `bcmath` | `php -m` |

> **Konsekuensi untuk cetak label:** QR generation tersedia (simple-qrcode → butuh `gd`), Excel export tersedia, **PDF belum**. Lihat `14-QR-AND-STICKER-SPECIFICATION.md` §8 dan `21-ARCHITECTURE-DECISION-RECORDS.md` ADR-006.

### 2.2 Inventaris kode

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

### 2.3 Modul fungsional yang ada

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

### 2.4 Temuan kritis per file

| # | File / baris | Temuan | Dampak |
|---|---|---|---|
| A-01 | `app/Models/Book.php:96-99` | `available_stock = max(0, stock - borrowed_count)` — turunan aritmetika | Ketersediaan tidak merepresentasikan unit fisik |
| A-02 | `app/Models/Book.php:137-147` | `scopeAvailable()` pakai subquery `COUNT(*)` ke `borrowings` | N+1 dan tidak bisa dipakai untuk pemilihan eksemplar |
| A-03 | `app/Models/Book.php:86-91` | `borrowed_count` menghitung status `pending` juga | Pending dihitung "dipinjam" padahal belum diserahkan |
| A-04 | `app/Http/Controllers/Api/BorrowingController.php:110-208` | `store()` tanpa `DB::transaction`, tanpa `lockForUpdate` | Double-borrow mungkin pada konkurensi |
| A-05 | `.../BorrowingController.php:141` | Validasi hanya `available_stock <= 0` | Tidak ada pemilihan eksemplar |
| A-06 | `.../BorrowingController.php:146-153` | Cek duplikat judul per member | Aturan bagus — **dipertahankan** sebagai RULE-05 |
| A-07 | `.../BorrowingController.php:197` | `with([... 'returnedTo'])` untuk relasi yang tidak ada | `GET /api/borrowings/{id}` berisiko 500 |
| A-08 | `.../BorrowingController.php:223` | Menulis `book_condition_borrow` yang tidak ada di skema & tidak `fillable` | Nilai hilang diam-diam |
| A-09 | `.../BorrowingController.php:283-334` | `returnBook()` tidak memeriksa kondisi fisik, tanpa transaksi | Tidak ada bukti kondisi; rawan drift |
| A-10 | `.../BorrowingController.php:308-310` | `if ($bookCondition === 'lost') $book->decrement('stock')` | Stok dimutasi manual; sumber drift |
| A-11 | `.../BorrowingController.php:521-552` | `scanBorrow()` menerima `book_id` dari QR judul | 5 eksemplar → QR identik |
| A-12 | `.../BorrowingController.php:553-600` | `scanReturn()` mencari pinjaman aktif **hanya** dari `book_id` | Bisa mengembalikan pinjaman milik member lain |
| A-13 | `app/Http/Controllers/Api/BookController.php:158-200` | `qrCode()` menghasilkan payload `{"type":"book","id":..,"isbn":..,"title":..}` | QR mengidentifikasi judul, bukan unit |
| A-14 | `.../BookController.php:271-300` | `findByQr()` hanya paham format `book`/`member` | Tidak extensible |
| A-15 | `.../BookController.php` (`store`/`update`) | `isbn` wajib + unik | Buku tanpa ISBN tidak bisa didaftarkan |
| A-16 | `app/Http/Controllers/Api/Mobile/BorrowingController.php` | `requestBorrow()`, `requestReturn()`, `canExtend()` | Alur member ada; perlu penyesuaian `book_copy_id` |
| A-17 | `app/Services/Fines/FineCalculatorService.php` | `buildLateCharge()` membaca `settings.fine_per_day` | **Dipertahankan** sebagai RULE-03 |
| A-18 | `app/Services/Fines/FineManagementService.php` | `syncMemberOutstandingFines()` memblokir member | **Dipertahankan** sebagai RULE-04 |
| A-19 | `app/Models/User.php:110-113` | `isAdmin()` menganggap `petugas`, `staff`, `tester` = admin | Tidak ada pemisahan hak — GAP-01 |
| A-20 | `app/Http/Middleware/EnsureStaffOrAdmin.php` | Satu middleware untuk ±100 route staff | Operasi destruktif tidak dibatasi |
| A-21 | `app/Observers/BorrowingObserver.php` | Satu-satunya observer yang ada | Preseden baik untuk observer `BookCopy` |
| A-22 | `config/app.php` | `timezone => 'UTC'` | Operasi perpustakaan WIB; risiko batas hari untuk `due_date` |
| A-23 | `routes/api.php` | Tidak ada route `book-copies`, `inspections`, `maintenance`, `locations` | Semua endpoint baru |

### 2.5 Skema database aktual (hasil inspeksi read-only)

Database: `pinjaminperpus` (MySQL).

| Tabel | Baris | Catatan |
|---|---|---|
| `books` | 15 | `isbn` NOT NULL UNIQUE, `stock` int, `replacement_price` (dari migration `2026_03_29_100005`) |
| `borrowings` | 0 | `book_id` NOT NULL, `book_condition` enum `good,fair,poor,damaged,lost` |
| `members` | 2 | `is_blocked_by_fine`, `fcm_token` |
| `users` | 4 | role: `admin`, `petugas`, `member`, `guest` |
| `membership_types` | 4 | `max_books`, `loan_duration_days`, `max_renewals` |
| `fine_cases` | 0 | per `borrowing_id` |
| `book_comments`, `book_ratings` | 0 | **tabel basi tanpa migration** — jangan dipakai |

> `book_comments` dan `book_ratings` ada di DB tapi tidak ada file migration yang membuatnya dan tidak ada model yang memakainya. **Jangan dijadikan dasar desain.**

### 2.6 Enum aktual yang harus dihormati

| Kolom | Nilai | Bukti |
|---|---|---|
| `borrowings.status` | `pending, active, waiting_return, returned, overdue, cancelled` | `2026_02_22_000001_update_borrowings_status_enum.php` |
| `borrowings.book_condition` | `good, fair, poor, damaged, lost` | `2026_02_23_000004_update_book_condition_enum.php` |
| `extension_requests.status` | `pending, approved, rejected` | `2024_01_02_000005` + `2026_02_22_000002` |
| `fine_cases.status` | `unpaid, pending, paid, failed, expired, cancelled, partially_paid` | `2026_03_29_100001_create_fine_cases_table.php` |
| `fine_cases.origin` | `automatic, manual` | idem |
| `fine_transactions.method` | `manual, midtrans, xendit` | `2026_10_25_000000` |
| `users.role` | `admin, petugas, member, guest, tester` (+ `staff` di kode) | `2026_09_08_000001` + `User.php` |

**Catatan konflik C-04:** `book_condition` mencampur kondisi fisik dan status kehilangan. Desain baru memisahkan `condition` (`excellent,good,fair,poor,damaged`) dari `circulation_status` (termasuk `lost`).

---

## 3. Android Mobile

### 3.1 Stack terverifikasi

| Komponen | Versi / nilai | Bukti |
|---|---|---|
| Bahasa | Kotlin | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/` |
| UI | Jetpack Compose | `build.gradle.kts` |
| Kamera QR | CameraX + ML Kit barcode scanning `17.3.0` | `ui/components/CameraQrScanner.kt` |
| Jumlah file Kotlin | 61 | hitung `*.kt` |
| Endpoint dipakai | 73 | `data/remote/ApiService.kt` |
| Base URL | hardcoded ngrok | `data/remote/ApiConfig.kt` |

### 3.2 Temuan

| # | File | Temuan | Dampak |
|---|---|---|---|
| M-01 | `ui/viewmodel/QrScannerViewModel.kt` | `ScanMode.LOGIN` membaca field `password` dari QR | **Berbahaya** — C-10. Hapus. |
| M-02 | `ui/viewmodel/QrScannerViewModel.kt` | `findBookFromQr()` mengasumsikan payload `type=book` | Tidak siap untuk payload eksemplar |
| M-03 | `ui/components/CameraQrScanner.kt` | Tidak ada debounce scan; `unbindAll()` tidak dipanggil | Scan ganda & resource leak |
| M-04 | `data/remote/ApiConfig.kt` | `HttpLoggingInterceptor(BODY)` selalu aktif | Log berisi token di build release |
| M-05 | `ui/screen/ProfileScreen.kt:494-499` | QR kartu member tidak memuat password | Konfirmasi M-01 = mode mati |
| M-06 | Enum status lokal | Mengasumsikan `active/returned/overdue/borrowed` | Perlu dipetakan ke enum backend penuh |
| M-07 | — | Tidak ada UI inspeksi/maintenance | Butuh penambahan (doc 11) |

Detail lengkap: `11-ANDROID-MOBILE-SPECIFICATION.md`.

---

## 4. Web Staff Dashboard

### 4.1 Stack terverifikasi

| Komponen | Versi | Bukti |
|---|---|---|
| Vue | `^3.5.24` | `web-staff-vite/package.json` |
| Vite | `rolldown-vite@7.2.5` (override) | `package.json` |
| TypeScript | `~5.9.3` | `package.json` |
| Pinia | `^2.3.0` | `package.json` |
| Tailwind | `^3.4.17` | `package.json` |
| qrcode.vue | `^3.6.0` | `package.json` |
| jspdf + jspdf-autotable | `^2.5.2` / `^3.8.4` | `package.json` |
| xlsx | `^0.18.5` | `package.json` |
| lucide-vue-next | `^0.469.0` | ikon |

### 4.2 Struktur

| Folder | Isi |
|---|---|
| `src/views/` | 16 view: Books, BookEditor, Categories, Confirmations, Dashboard, Fines, Login, MediaStorage, Members, Notifications, Reports, Reviews, Settings, Transactions, Users |
| `src/components/common/` | `BaseBadge`, `BaseButton`, `BaseCard`, `BaseInput`, `BaseModal`, `BaseSelect`, `ConfirmDialog`, `DataTable`, `SearchInput`, `StatsCard`, `WebcamCapture` |
| `src/components/charts/` | `BarChart`, `DoughnutChart`, `LineChart` |
| `src/services/` | 16 service, satu per domain |
| `src/stores/` | `auth`, `badge`, `notification`, `mockData` |

### 4.3 Temuan

| # | File | Temuan | Dampak |
|---|---|---|---|
| W-01 | `src/types/index.ts:2-22` | `Book` sudah punya field `total_copies`, `available_copies`, `shelf_location` | **Tipe sudah mengantisipasi copy-based** tapi backend tidak menyediakannya |
| W-02 | `src/types/index.ts:249-253` | `QRData.type` hanya `'book' \| 'member'` | Perlu tambah `'copy'` |
| W-03 | `src/types/index.ts:168` | `BookCondition = 'good' \| 'damaged' \| 'lost'` | Tidak cocok dengan enum backend 5 nilai |
| W-04 | `src/views/BookEditorView.vue` | Form buku berbasis `stock` | Perlu tab "Eksemplar" |
| W-05 | `src/views/BooksView.vue` | Tabel menampilkan `stock` | Perlu kolom "Eksemplar tersedia" |
| W-06 | `src/views/TransactionsView.vue` | Menampilkan transaksi per judul | Perlu `copy_code` |
| W-07 | `src/components/common/WebcamCapture.vue` | Ada webcam capture | **Bisa dipakai ulang untuk scan QR** — tidak perlu lib scanner baru |
| W-08 | `src/stores/mockData.ts` | Masih ada mock data | Risiko bocor ke produksi |

Detail: `12-WEB-DASHBOARD-SPECIFICATION.md`, `13-UI-COMPONENT-SPECIFICATION.md`.

---

## 5. Ketergantungan Lintas Lapisan

| Alur | Backend | Mobile | Web |
|---|---|---|---|
| Katalog | `BookController::index`, `Mobile\CatalogController::index` | `CatalogScreen` | `BooksView` |
| Pinjam | `Mobile\BorrowingController::requestBorrow` → `BorrowingController::confirm` | `BookDetailScreen` | `ConfirmationsView` |
| Kembali | `Mobile\BorrowingController::requestReturn` → `BorrowingController::returnBook` | `HistoryScreen` | `TransactionsView` |
| Perpanjang | `ExtensionRequestController` | `HistoryScreen` | `ConfirmationsView` |
| Denda | `FineController`, `Mobile\FineController` | `FinesScreen` | `FinesView` |
| QR buku | `BookController::qrCode` | `QrScannerViewModel` | `qrcode.vue` |

**Kesimpulan:** perubahan model buku menyentuh **ketiga lapisan sekaligus**. Karena itu kontrak API lama (`stock`, `available_stock`, `borrowed_count`) dipertahankan sebagai nilai turunan (C-02).

---

## 6. Hal yang Tidak Dapat Diverifikasi

| # | Item | Status |
|---|---|---|
| U-01 | Apakah data `books.stock` saat ini akurat secara fisik | **OPEN QUESTION** (GAP-06) |
| U-02 | Format kode lokasi rak yang dipakai di lapangan | **OPEN QUESTION** (GAP-07) |
| U-03 | Perangkat cetak label (laser A4 vs thermal) | **OPEN QUESTION** (GAP-10) |
| U-04 | Apakah `petugas` boleh retire eksemplar | **OPEN QUESTION** (GAP-01) |
| U-05 | Volume data produksi selain DB lokal (15 buku) | **GAP** — tidak ada akses |
| U-06 | Kebijakan retensi foto kondisi | **OPEN QUESTION** (GAP-08) |

---

## 7. Kesimpulan Audit

1. Aplikasi **sudah** punya kerangka domain yang matang (sirkulasi, denda, notifikasi, keanggotaan) — jangan dibongkar.
2. Satu-satunya abstraksi yang hilang dan bersifat fundamental adalah **eksemplar fisik**.
3. Semua masalah stok berakar pada `books.stock` sebagai sumber kebenaran.
4. Tipe frontend (`total_copies`, `available_copies`, `shelf_location`) sudah "menunggu" backend — indikasi arah desain ini memang sudah diantisipasi.
5. Risiko terbesar implementasi bukan skema, tapi **transisi data & kompatibilitas klien** → ditangani `08-DATA-MIGRATION-STRATEGY.md` dan `21-ARCHITECTURE-DECISION-RECORDS.md`.
