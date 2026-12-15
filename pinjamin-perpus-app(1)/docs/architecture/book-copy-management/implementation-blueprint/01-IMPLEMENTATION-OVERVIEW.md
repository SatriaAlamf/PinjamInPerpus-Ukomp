# 01 — Implementation Overview
## Book Copy Management — PinjamIn Perpus

> **Status dokumen: ANALYSIS & DESIGN ONLY.**
> Tidak ada source code, migration, database, route, API, konfigurasi, dependency, atau UI aktual yang diubah.
> Semua isi folder `docs/architecture/book-copy-management/implementation-blueprint/` adalah dokumen desain.

| Item | Nilai |
|---|---|
| Repository | `C:/projekUkom-PinjamInPerpus/pinjamin-perpus-app(1)` |
| Branch saat audit | `feature/perubahan-kompleks-user` |
| Tanggal audit | audit read-only, dijalankan sebelum dokumen ini ditulis |
| Basis keputusan | `docs/architecture/book-copy-management/` (10 dokumen konsolidasi + 22 dokumen asli) |
| Status blueprint | **READY FOR OWNER REVIEW** (blocking: GAP-06, GAP-10) |
| Bahasa acuan | Indonesia untuk narasi, Inggris untuk identifier kode |

---

## 1. Executive Summary

Sistem saat ini mengelola **judul buku dengan angka stok** (`books.stock`). Tidak ada entitas yang mewakili salinan fisik, sehingga:

- satu buku tidak dapat dilacak sebagai unit;
- QR yang dicetak adalah QR **judul** (`{"type":"book","id":..,"isbn":..}`), bukan QR eksemplar;
- kondisi buku hanya dicatat per transaksi (`borrowings.book_condition`), bukan per unit;
- kerusakan, kehilangan, dan perbaikan tidak dapat ditelusuri per eksemplar;
- pengembalian selalu mengasumsikan "buku kembali = stok kembali", kecuali `lost` yang menurunkan stok.

Blueprint ini menambahkan **`book_copies`** sebagai unit fisik dengan:

1. identitas imutabel ganda: `ulid` (internal) + `copy_code` manusiawi `PIP-EX-{bookSeq:04}-{copySeq:04}`;
2. tiga dimensi orthogonal: `circulation_status` (6 nilai), `condition` (5 nilai), `label_status` (4 nilai);
3. riwayat append-only `book_copy_events` + audit keamanan memakai tabel **yang sudah ada** (`transaction_audit_logs`);
4. integrasi sirkulasi: `borrowings.book_copy_id` + `loan_batch_id` + unique index `active_copy_id` (anti double-loan di level DB);
5. UI Staff Web baru khusus eksemplar (Daftar, Detail, Registrasi, Scanner, Pemeriksaan, Pemeliharaan, Label, Riwayat, Rekonsiliasi);
6. perluasan Android: ketersediaan eksemplar di Detail Buku, `copy_code` di Riwayat, serta **permintaan** pinjam/kembali/perpanjang oleh anggota (staff tetap mengonfirmasi) + penutupan celah keamanan `ScanMode.LOGIN`.

**Prinsip implementasi: incremental, bukan rewrite.** Semua endpoint lama tetap berjalan; `books.stock` dipertahankan sebagai cache turunan agar klien lama (Android versi terpasang, laporan, dashboard) tidak rusak.

---

## 2. Scope

### 2.1 In scope

| Area | Isi |
|---|---|
| Database | 6 tabel baru (`locations`, `book_copies`, `book_copy_events`, `inspection_sessions`, `copy_inspections`, `copy_maintenance`), 3 tabel diubah (`books`, `borrowings`, `fine_cases`) |
| Backend | Domain copy, registrasi, QR resolution, sirkulasi berbasis copy, inspeksi, pemeliharaan, lost/found, retirement, label, laporan |
| Staff Web | Modul Eksemplar (10 halaman + komponen terisolasi), perluasan halaman Buku |
| Android | Perluasan Detail Buku, Riwayat, scanner permintaan (pinjam/kembali/perpanjang), penghapusan `ScanMode.LOGIN` |
| QR & Label | Payload `copy_code` polos, label 80×50 mm, cetak A4, reprint stabil |
| Operasional | SOP registrasi, inspeksi, pemeliharaan, kehilangan, retirement, rekonsiliasi |
| QA | Unit, feature, API, authorization, konkurensi, E2E, acceptance criteria |

### 2.2 Out of scope (fase ini)

| Hal | Alasan |
|---|---|
| Waitlist/reservasi | ADR-009 revisi — **tidak ada reservasi sama sekali**; anggota hanya mengajukan, staff menentukan eksemplar saat serah terima |
| Tabel `loan_items` terpisah | ADR-003 — `loan_batch_id` + baris `borrowings` per eksemplar |
| Aplikasi staff Android / mobile staff | Staff operasional memakai Staff Web + scanner |
| Redesign dashboard, member, kasir, pembayaran, pengaturan | Batasan UI §7.2 master prompt |
| Fitur denda baru (skema denda tetap) | Hanya menambah `fine_cases.book_copy_id` |
| Migrasi ISBN nullable penuh (C-01) | Dapat ditunda; tidak memblokir eksemplar (lihat GAP-11) |
| Thermal printer | Menunggu keputusan pemilik (GAP-10) |

---

## 3. Audit Repository — Metode dan Bukti

Audit dilakukan read-only dengan membaca berkas aktual. Tidak ada `artisan migrate`, tidak ada penulisan.

| Pemeriksaan | Perintah/berkas yang dibaca | Hasil |
|---|---|---|
| Struktur repo | `ls` root | 3 aplikasi: `backend-laravel`, `web-staff-vite`, `mobileandroid` + `docs` |
| Migrasi | `ls backend-laravel/database/migrations` | **52 migration**, terakhir `2026_11_23_000006_add_school_fields_and_retire_dosen` |
| Model | `ls backend-laravel/app/Models` | 31 model; tidak ada `BookCopy`, `Location` |
| Route API | `routes/api.php` | **272 deklarasi `Route::`**; grup `staff-only` + `permission:*` |
| Permission | `database/seeders/RolePermissionSeeder.php` | **60 permission**, 5 role sistem (`admin`, `kasir`, `book_manager`, `member_manager`, `moderator`) |
| Service | `app/Services` | `Circulation/LoanService`, `Fines/*`, `Notifications/*`, `Audit/AuditLogger` |
| Audit | `transaction_audit_logs`, `staff_activity_logs` | sudah ada dan dipakai |
| Web | `src/{views,services,components}` | 19 view, 19 service, 12 komponen common |
| Android | 62 file `.kt` | Compose + Hilt-less ViewModel + Retrofit + CameraX/ML Kit |
| Test | `tests/Feature`, `tests/Unit` | 9 file, penamaan `public function test_*` (PHPUnit, bukan prefix `U-`/`F-`) |
| Dokumen lama | 10 dokumen konsolidasi (24.819 baris) | dipakai sebagai basis; divergensi dicatat §5 |

---

## 4. Current Architecture (as-is)

### 4.1 Lapisan sistem

```
┌────────────────────────┐   ┌────────────────────────┐
│  Android (anggota)     │   │  Staff Web (Vue/Vite)  │
│  Kotlin + Compose      │   │  Vue 3 + Pinia + TW    │
│  Retrofit + CameraX    │   │  Axios + qrcode.vue    │
└───────────┬────────────┘   └───────────┬────────────┘
            │  HTTPS + Bearer Sanctum   │
            └──────────────┬────────────┘
                           ▼
              ┌────────────────────────────┐
              │ Laravel API (routes/api.php)│
              │  middleware: auth:sanctum,  │
              │  staff-only, permission:*   │
              └──────────────┬─────────────┘
                             ▼
   ┌──────────────────────────────────────────────────┐
   │ Controller → Service → Model (Eloquent) → MySQL   │
   │ LoanService · FineManagementService · AuditLogger │
   │ NotificationOrchestratorService · OtpService      │
   └──────────────────────────────────────────────────┘
```

### 4.2 Fakta kunci yang diverifikasi di kode

| Fakta | Bukti |
|---|---|
| `books` = judul + `stock` int, `isbn` **required + unique** | `2024_01_02_000003_create_books_table.php`, `BookController::store()` |
| `available_stock` **tidak** disimpan | accessor `Book::getAvailableStockAttribute()` (stock − borrowed_count) |
| `borrowings` per judul, bukan per eksemplar | `2024_01_02_000004_create_borrowings_table.php` |
| Status pinjam: `pending, active, returned, overdue, waiting_return, cancelled` | `2026_02_22_000001_update_borrowings_status_enum.php` |
| Kondisi kembali: `good, fair, poor, damaged, lost` | `2026_02_23_000004_update_book_condition_enum.php` |
| Lock & transaksi sudah benar di sirkulasi | `LoanService` memakai `DB::transaction` + `lockForUpdate()` urutan `books → members → borrowings` |
| Anti double-loan hanya di PHP (TOCTOU ditutup lock, bukan constraint) | `LoanService::assertCanBorrow()` |
| QR buku = JSON judul | `BookController::qrCode()`, `BooksView.vue::getQRData()` |
| Scan pinjam/kembali memakai QR **judul/ISBN** | `BorrowingController::scanBorrow()/scanReturn()` |
| Belum ada UI scanner kamera di Staff Web | grep `scan` di `web-staff-vite/src` hanya menemukan service, bukan komponen |
| Android punya `ScanMode.LOGIN` yang memindai QR kartu berisi password | `QRScannerScreen.kt:28`, `Navigation.kt:213` — temuan keamanan C-10 |
| Audit trail terstruktur sudah ada | `transaction_audit_logs` + `AuditLogger` |
| Denda berbasis case + charge | `fine_cases`, `fine_charges`, `fine_transactions`; `fine_cases` belum punya `book_copy_id` |
| `types/index.ts` web sudah menyiapkan `total_copies`, `available_copies`, `shelf_location` (belum dikirim backend) | `web-staff-vite/src/types/index.ts` |

### 4.3 Alur sirkulasi aktual (ringkas)

```
Mobile: POST /mobile/borrowings/request  → Borrowing(status=pending, book_id)
Staff : POST /borrowings/{id}/confirm    → LoanService::confirmLoan (lock) → status=active
Staff : POST /borrowings/{id}/return     → LoanService::returnLoan → fine case + status=returned
Staff : POST /borrowings/scan-borrow     → resolve qr JSON/ISBN → store()
Staff : POST /borrowings/scan-return     → cari borrowing aktif pertama untuk book_id → return
```

Konsekuensi yang harus diperbaiki oleh Book Copy: `scan-return` **memilih peminjaman aktif pertama** untuk sebuah judul. Jika 3 eksemplar judul sama sedang dipinjam, eksemplar yang dikembalikan bisa salah. Integrasi copy wajib mengikat scan ke `book_copy_id`.

---

## 5. Audit Table (kondisi → kebutuhan → gap → rekomendasi)

| Area | Kondisi sekarang | Kebutuhan baru | Gap | Rekomendasi |
|---|---|---|---|---|
| Model domain | 1 baris `books` = judul + stok | Judul dan salinan fisik terpisah | Tidak ada entitas salinan | Tambah `book_copies`, `books` tetap bibliografi |
| Identitas | ID numerik buku; QR berisi JSON judul | ID eksemplar unik, imutabel, terbaca manusia | Belum ada | `copy_code` `PIP-EX-0007-0003` + `ulid` internal |
| QR | `{"type":"book",...}` | QR per eksemplar, payload polos | Format & resolver belum ada; label belum ada | Payload `copy_code` polos (ADR-010), resolver 3 format (baru/JSON/ISBN) |
| Stok | `books.stock` diinput manual | Stok = turunan eksemplar | `stock` tidak akurat (GAP-06) | Cache turunan + observer + rekonsiliasi admin |
| Sirkulasi | `borrowings.book_id` | `borrowings.book_copy_id`, multi-item | Tidak bisa lacak unit; scan-return ambigu | `book_copy_id` + `loan_batch_id` + `active_copy_id` unique |
| Double loan | Dicegah lock PHP | Dijamin DB | Race tetap mungkin bila kode lain menulis langsung | Generated column + unique index (ADR-012) |
| Kondisi | Per transaksi (`book_condition`, `condition_on_loan`) | Per eksemplar, dengan riwayat | Tidak ada riwayat kondisi | `book_copies.condition` + event `condition_changed` |
| Inspeksi | Tidak ada | Sesi stock opname + hasil per eksemplar | Modul baru | `inspection_sessions`, `copy_inspections` |
| Pemeliharaan | Tidak ada | Kasus perbaikan per eksemplar | Modul baru | `copy_maintenance` |
| Hilang/retire | `book_condition='lost'` menurunkan stok | Status eksemplar + investigasi + retirement | Tidak ada | `circulation_status=lost/retired` + `needs_investigation` |
| Audit | `transaction_audit_logs` ada | Audit perubahan eksemplar | Dokumen lama mengusulkan tabel `audit_logs` baru | **Pakai `transaction_audit_logs`** (ADR-013) |
| Denda | Per peminjaman (`fine_cases.borrowing_id`) | Per eksemplar | `fine_cases` tanpa `book_copy_id` | Tambah kolom nullable + relasi |
| RBAC | 60 permission, 5 role | Permission eksemplar | 0 permission eksemplar | Tambah 20 permission modul `copies` (§05) |
| Staff Web | 19 view, DataTable/BaseModal/BaseButton/BaseBadge | Menu + 10 halaman eksemplar | Tidak ada halaman eksemplar; tidak ada scanner kamera | Modul `/copies` terisolasi + `QrScannerPanel` |
| Android | Detail Buku menampilkan `stock`; Riwayat tanpa kode eksemplar | Ketersediaan eksemplar; kode di riwayat | Kontrak API belum ada | Tambah field + section, tanpa redesign |
| Android QR | `ScanMode.LOGIN` ada | Anggota dapat mengajukan pinjam/kembali/perpanjang per eksemplar; staff mengonfirmasi | Risiko keamanan; belum ada alur permintaan | Hapus `LOGIN`; 4 mode permintaan tanpa reservasi |
| Test | 9 file `test_*` | Test eksemplar + konkurensi | Prefix dokumen lama (`U-`,`F-`) tidak dipakai | Ikuti konvensi repo: `test_*` + nama deskriptif |
| Dokumen | 10 dokumen konsolidasi | Blueprint implementasi + UI/UX detail | Beberapa DDL ≠ kode (lihat §5.1) | Dokumen ini menjadi acuan implementasi |

### 5.1 Divergensi dokumentasi lama vs kode aktual

| No | Klaim dokumen lama | Kondisi kode | Keputusan di blueprint ini |
|---|---|---|---|
| D-01 | Usul tabel baru `audit_logs` | `transaction_audit_logs` sudah ada + `AuditLogger` | **Tidak membuat `audit_logs`**. Pakai `transaction_audit_logs` dengan `subject_type='BookCopy'` (ADR-013) |
| D-02 | ISBN nullable & unique dihapus (C-01) | `isbn` NOT NULL + unique, validasi `required|unique` | Ditunda; `book_copies` tidak bergantung ISBN. Dicatat GAP-11 |
| D-03 | `book_copies` hanya `ulid` + `copy_code` | generator `PIP-EX-{bookSeq}-{copySeq}` butuh counter | Tambah `copy_seq` + unique `(book_id, copy_seq)` (ADR-015) |
| D-04 | Test diberi prefix `U-01`, `F-01` | Semua test `public function test_*` | Test baru memakai `test_*` + docstring ID requirement (ADR-016) |
| D-05 | Format QR eksemplar sudah disepakati `copy_code` polos | Implementasi sekarang JSON judul | Resolver wajib menerima 3 format; QR baru hanya `copy_code` |
| D-06 | `books.available_stock` dianggap kolom | accessor turunan | Cache tetap turunan; tidak membuat kolom |
| D-07 | Role disebut `petugas` | Role aktual: `kasir`, `book_manager`, `member_manager`, `moderator`, `admin` | Matriks permission memakai nama role aktual |
| D-08 | Halaman `CopiesView`, `CopyDetailView`, `ScanCenterView`, dll. | Belum ada | Nama & route difinalkan di §05 (route `/copies/*`) |

---

## 6. Klasifikasi Fitur

| Kelas | Fitur |
|---|---|
| **Sudah tersedia (tidak diubah)** | Auth Sanctum, RBAC 60 permission, sirkulasi + lock, `LoanService`, denda (`fine_cases/charges/transactions`), notifikasi FCM, `transaction_audit_logs`, katalog mobile, ulasan, membership, laporan, dashboard |
| **Diperluas** | `books` (cache + relasi `copies`), `borrowings` (copy + batch + outcome), `fine_cases` (copy), `BorrowingController::scanBorrow/scanReturn`, `BookController` (availability), `BooksView` (aksi Eksemplar), Detail Buku Android, Riwayat Android, `ApiService` mobile |
| **Ditambahkan** | 6 tabel, 20 permission, modul service copy, ±36 endpoint staff baru + 4 diperluas + 4 endpoint mobile aditif, 10 halaman Staff Web, `QrScannerPanel`, `CopyStatusBadge`, `CopyConditionBadge`, label print, inspeksi, pemeliharaan, rekonsiliasi |
| **Diperbaiki** | `scan-return` salah memilih transaksi; `ScanMode.LOGIN` (Android) dihapus; `stock` tidak akurat direkonsiliasi |
| **Tidak perlu diubah** | Dashboard umum, Members, Transactions (kecuali tambah kolom Eksemplar + filter), Fines, Reports (kecuali tambah laporan eksemplar), Settings, Users, Roles, Media, Reviews, Notifications, Profile, Home, Catalog, bottom navigation Android, tema global |

---

## 7. Target Architecture (to-be)

```
        ┌─────────────────────────────────────────────────────────┐
        │                    Laravel API (single source)          │
        │  CopyService · CopyCodeGenerator · CopyStatusService    │
        │  CopyHistoryWriter · InspectionService · MaintService   │
        │  LabelService · CopyQrResolver · LoanService (extended) │
        └───────────┬──────────────────────────┬──────────────────┘
                    │                          │
     ┌──────────────▼───────────┐   ┌──────────▼─────────────────┐
     │  BookCopy (unit fisik)   │   │  Circulation               │
     │  status/condition/label  │   │  borrowings.book_copy_id   │
     │  events (append-only)    │   │  loan_batch_id             │
     └──────────────┬───────────┘   │  active_copy_id (unique)   │
                    │               └──────────┬─────────────────┘
                    │                          │
     ┌──────────────▼───────────┐   ┌──────────▼─────────────────┐
     │  Inspection & Maintenance│   │  Books (judul)             │
     │  sessions · inspections  │   │  stock = cache turunan     │
     │  maintenance cases       │   │  available_stock accessor  │
     └──────────────────────────┘   └────────────────────────────┘
                    ▲                          ▲
        ┌───────────┴───────────┐   ┌──────────┴───────────────┐
        │ Staff Web /copies/*   │   │ Android (info + ajukan)  │
        │ scanner + labels      │   │ staff tetap konfirmasi    │
        └───────────────────────┘   └──────────────────────────┘
```

### 7.1 Aturan arsitektur yang mengikat

1. **Backend adalah satu-satunya sumber kebenaran** status, kondisi, dan ketersediaan. Staff Web dan Android hanya menampilkan nilai dari API.
2. **Semua mutasi status eksemplar lewat satu pintu** (`CopyStatusService`) di dalam `DB::transaction`; tidak ada `update()` langsung dari controller.
3. **Riwayat = append-only.** Tidak ada update/delete `book_copy_events`.
4. **Eksemplar tidak pernah dihapus fisik**; keluar koleksi = `retired`.
5. **Histori lama tetap terbaca**: `borrowings` lama tanpa `book_copy_id` tetap valid (`nullable`) dan ditandai di UI sebagai "transaksi lama (pra-eksemplar)".
6. **Tidak ada perubahan global**: tema, sidebar total, header, komponen global, bottom nav Android tetap.

---

## 8. Ikhtisar Keputusan (mengikat)

| ID | Keputusan | Status |
|---|---|---|
| ADR-001 | Identitas ganda: `ulid` internal + `copy_code` manusiawi 16 char | Accepted |
| ADR-002 | Tiga dimensi orthogonal: status sirkulasi, kondisi, status label | Accepted |
| ADR-003 | Multi-item memakai `loan_batch_id`, bukan tabel `loan_items` | Accepted |
| ADR-004 | `books.stock` = cache turunan (observer), API lama tetap | Accepted |
| ADR-005 | `overdue` diturunkan dari `due_date`, bukan status eksemplar | Accepted |
| ADR-006 | Cetak label: browser print sekarang, PDF server nanti | Accepted |
| ADR-007 | Flag `needs_investigation` (2 sesi not_found) bukan tabel investigasi | Accepted |
| ADR-008 | Tooling test frontend ditunda; UAT manual wajib | Deferred |
| ADR-009 | Tanpa waitlist dan **tanpa reservasi** | Accepted (revisi) |
| ADR-010 | Payload QR eksemplar = `copy_code` polos | Accepted |
| ADR-011 | Pengembalian memakai `outcome`, bukan `condition_in='lost'` | Accepted |
| ADR-012 | Anti double-loan via generated `active_copy_id` + unique index | Accepted |
| **ADR-013** | **Audit memakai `transaction_audit_logs`, bukan tabel `audit_logs` baru** | Accepted (baru) |
| **ADR-014** | **Edit eksemplar dibatasi whitelist field; `copy_code`/`ulid`/`book_id` imutabel** | Accepted (baru) |
| **ADR-015** | **`copy_seq` disimpan untuk generator deterministik + reprint stabil** | Accepted (baru) |
| **ADR-016** | **Konvensi test mengikuti repo (`test_*`), tanpa prefix baru** | Accepted (baru) |
| **ADR-017** | **Scanner Staff Web memakai `BarcodeDetector` native; tanpa dependency baru** | Accepted (baru) |
| **ADR-018** | **Menu Eksemplar = satu entri sidebar + tab internal (bukan 9 menu)** | Accepted (baru) |
| **ADR-019** | **Permintaan anggota per eksemplar tanpa reservasi; staff memilih eksemplar saat konfirmasi** | Accepted (baru, D-09) |
| **ADR-020** | **Foto bukti milik staff; kehilangan memakai berita acara, bukan foto** | Accepted (baru, D-07) |

Detail ADR dan GAP: `11-OPEN-DECISIONS-AND-GAP-REGISTER.md`.

---

## 9. Risiko Utama (ringkas)

| ID | Risiko | Dampak | Mitigasi |
|---|---|---|---|
| R-01 | `books.stock` tidak akurat (GAP-06) | Katalog salah, migrasi salah jumlah | Backfill semua `label_status=pending`, verifikasi fisik, rekonsiliasi admin |
| R-02 | Double-loan tetap terjadi | Dua anggota satu eksemplar | Unique `active_copy_id` + test konkurensi |
| R-03 | Scanner ganda membuat dua transaksi | Data ganda | Idempotency key + unique index + debounce UI |
| R-04 | Label salah tempel | Riwayat tidak dapat dipercaya | Label `applied` hanya setelah verifikasi scan; reprint tidak mengubah QR |
| R-05 | Regresi klien lama | Android crash / stok tampak 0 | `stock` tetap dikirim; field baru aditif; feature flag cutover |
| R-06 | Scope creep UI | Halaman lain berubah | Batasan §7.2 master prompt + checklist review |
| R-07 | Printer tidak sesuai | Label tidak presisi | Browser print A4 dulu; thermal menunggu keputusan (GAP-10) |
| R-08 | Data historis tanpa copy | Riwayat terputus | `book_copy_id` nullable, label "pra-eksemplar" |

---

## 10. Definition of Done (blueprint)

- [x] Repository dan dokumentasi lama diaudit, divergensi dicatat (§5.1)
- [x] Arsitektur target + aturan mengikat
- [x] Domain, status, kondisi, state machine (`02`)
- [x] ERD conceptual/logical/physical + DDL + index + migrasi (`03`)
- [x] Service, API contract, validasi, otorisasi, event (`04`)
- [x] UI/UX Staff Web lengkap + wireframe + komponen (`05`)
- [x] UI/UX Android terbatas pada halaman terkait (`06`)
- [x] QR, label, inspeksi, pemeliharaan, lost/found, retirement (`07`)
- [x] Keamanan, integrasi, performa, observability (`08`)
- [x] Testing + acceptance criteria (`09`)
- [x] Roadmap, file mapping, DoD per fase (`10`)
- [x] GAP + ADR + keputusan pemilik (`11`)
- [x] Lembar keputusan pemilik + tanda tangan G-1 (`12`)
- [x] Paket audit pre-flight & uji cetak label (`13`)
- [x] Tidak ada perubahan source code (diverifikasi `git status` di laporan akhir)

---

## 11. Cara Membaca

| Kebutuhan | Dokumen |
|---|---|
| Paham domain & aturan status | `02-DOMAIN-AND-BUSINESS-RULES.md` |
| Menulis migration | `03-DATABASE-IMPLEMENTATION-DESIGN.md` |
| Menulis service/endpoint | `04-LARAVEL-BACKEND-IMPLEMENTATION-DESIGN.md` |
| Menulis halaman Staff Web | `05-STAFF-WEB-UI-UX-AND-IMPLEMENTATION-DESIGN.md` |
| Mengubah Android | `06-ANDROID-UI-UX-AND-IMPLEMENTATION-DESIGN.md` |
| Mencetak label / SOP gudang | `07-QR-LABEL-AND-OPERATIONAL-DESIGN.md` |
| Review keamanan & performa | `08-SECURITY-INTEGRATION-AND-RELIABILITY.md` |
| Menulis test & UAT | `09-TESTING-AND-ACCEPTANCE-CRITERIA.md` |
| Eksekusi & mapping file | `10-IMPLEMENTATION-ROADMAP-AND-FILE-MAPPING.md` |
| Sebelum rapat keputusan | `11-OPEN-DECISIONS-AND-GAP-REGISTER.md` + `12-OWNER-DECISION-SHEET.md` |
| Sebelum backfill / uji cetak | `13-STAGING-PREFLIGHT-AND-DATA-AUDIT-PACK.md` |
