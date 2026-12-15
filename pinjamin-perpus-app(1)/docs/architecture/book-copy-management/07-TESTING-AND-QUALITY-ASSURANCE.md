# 07 — TESTING & QUALITY ASSURANCE

> Bagian dari blueprint konsolidasi. **ANALYSIS & DESIGN ONLY** — tidak ada test yang ditulis atau dijalankan.

Dokumen ini adalah **satu-satunya acuan test** untuk fitur manajemen eksemplar. Semua ID test (`U-*`, `I-*`, `F-*`, `M-*`, `W-*`, `A-*`, `UAT-*`, `S-*`, `K-*`, `E2E-*`) didefinisikan di sini dan dirujuk oleh dokumen lain — bukan sebaliknya.

---

## 1. Kondisi Test Aktual + Konsekuensi Kritis

### 1.1 Inventaris aktual (diverifikasi langsung, bukan asumsi)

| Item | Nilai | Bukti |
|---|---|---|
| Framework backend | PHPUnit via `phpunit.xml` | `backend-laravel/phpunit.xml` |
| Test suite terdaftar | **2** — `Unit`, `Feature` | `phpunit.xml` `<testsuites>` |
| Feature test | **4 file** | `tests/Feature/AuthTest.php`, `ExampleTest.php`, `NotificationPreferencesTest.php`, `SendBorrowingReminderNotificationsCommandTest.php` |
| Unit test | **1 file** | `tests/Unit/ExampleTest.php` |
| Database test | **sqlite `:memory:`** | `phpunit.xml`: `<env name="DB_CONNECTION" value="sqlite"/>`, `<env name="DB_DATABASE" value=":memory:"/>` |
| Test sirkulasi (pinjam/kembali) | **tidak ada** | — |
| Test denda | **tidak ada** | — |
| Test frontend web | **tidak ada** | `web-staff-vite/package.json` hanya punya script `dev`, `typecheck`, `check`, `build`, `preview` — tanpa `test` |
| Test Android | **hanya template** | `app/src/test/.../ExampleUnitTest.kt`, `app/src/androidTest/.../ExampleInstrumentedTest.kt` |
| Test migrasi/backfill | **tidak ada** | — |
| Test konkurensi | **tidak ada** | — |

**[GAP] Koreksi terhadap sumber (arsip `19-TESTING-STRATEGY.md` §1):** sumber menyatakan "Android test: tidak ada file test terdeteksi; `mobileandroid/app/src/test` tidak ada". Kenyataan repo: direktori `test/` dan `androidTest/` **ada**, tetapi hanya berisi dua file template bawaan Android Studio. Kesimpulan praktisnya sama (tidak ada test bermakna), tetapi klaim "direktori tidak ada" salah dan tidak boleh dipakai sebagai dasar.

### 1.2 Konsekuensi kritis: `sqlite :memory:` membuat test fitur ini tidak sah

> **`sqlite :memory:` tidak cocok untuk menguji fitur ini.** Ini bukan preferensi; ini membuat sebagian test **selalu lolos palsu**.

| Fitur yang diuji | Perilaku SQLite | Akibat pada test |
|---|---|---|
| `lockForUpdate()` | **No-op** (diabaikan diam-diam) | Test konkurensi (I-10..I-14, I-27) **selalu lolos** padahal bug double-loan nyata |
| `ENUM` kolom | Menjadi `varchar` + `CHECK` | U-20/U-21 tidak menguji enum MySQL asli; nilai liar bisa masuk |
| `SUM(bool)` | Tipe hasil berbeda | Query agregat cache stok (I-15..I-20) bisa beda hasil |
| Deadlock `1213` / lock timeout `1205` | Tidak pernah terjadi | Retry `withDeadlockRetry()` (I-14) tidak teruji |
| `JSON` kolom | Disimpan sebagai `TEXT` | Cast `metadata`/`photos` tidak teruji |
| `TIMESTAMP` presisi | Beda | Perbandingan `reserved_until`/`due_date` bisa meleset |
| Generated column `active_copy_id` + `UNIQUE` | Perlu emulasi berbeda | Invarian ADR-012 (I-27) tidak terbukti |
| `ALTER TABLE ... ADD COLUMN ... GENERATED` | Tidak representatif | M-* tidak membuktikan migration MySQL |

**Rekomendasi (gerbang G-3, `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §13):** tambahkan koneksi test MySQL terpisah dan suite `Integration`.

```xml
<!-- phpunit.xml -->
<env name="DB_CONNECTION" value="mysql_test"/>
<env name="DB_DATABASE" value="pinjaminperpus_test"/>
```

**[GAP] `phpunit.xml` saat ini tidak punya `<testsuite name="Integration">`.** Perintah `php artisan test --testsuite=Integration` akan gagal dengan "Test suite not found" sampai suite itu ditambahkan. Menambahkannya adalah perubahan konfigurasi → **di luar wewenang dokumen ini** (dilarang mengubah config). Catat sebagai prasyarat F1 di `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §3.

### 1.3 Selisih hitungan terhadap sumber

| Kelompok | Angka di sumber (arsip `19-TESTING-STRATEGY.md`) | ID aktual | Selisih & tindakan |
|---|---|---|---|
| Unit | Piramida menulis **55** | `U-01..U-39` = **39** | Selisih **16**. Tabel yang dipakai adalah tabelnya, jadi angka resmi = **39**. Piramida salah hitung. |
| Integration | 30 | `I-01..I-30` = **30** | Cocok. |
| Feature | 45 | `F-01..F-45` = **45** | Cocok. |
| Migrasi | (tidak disebut di piramida) | `M-01..M-09` = **9** | Cocok dengan §6. |
| Web | (tidak disebut) | `W-01..W-07` = **7** | Cocok dengan §7. |
| Android | §8 hanya menulis **7** (`A-01..A-07`) | Dokumen ini menetapkan **23** (`A-01..A-23`) | **[GAP]** 16 ID baru (`A-08..A-23`) diturunkan dari `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §3.12. Lihat §8.2. |
| UAT | 12 | `UAT-01..UAT-12` = **12** | Cocok. |

**[GAP] Tabrakan prefix `A-*`.** `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` §4 memakai `A-01..A-23` untuk **temuan audit backend**, sedangkan dokumen ini memakai `A-*` untuk **test Android**. Selalu tulis konteksnya ("test A-07" vs "temuan A-07"). **[PERLU KEPUTUSAN PEMILIK]**: ganti prefix test Android menjadi `AN-*` pada revisi berikutnya, atau biarkan dengan catatan ini.

---

## 2. Strategi & Piramida Test

```
        ┌──────────────────────────────┐
        │  Manual / UAT (12)           │  QR cetak, kamera, alur fisik
        ├──────────────────────────────┤
        │  Feature / API (45)          │  endpoint + DB nyata (MySQL)
        ├──────────────────────────────┤
        │  Integration (30)            │  service + transaksi + lock + migrasi
        ├──────────────────────────────┤
        │  Unit (39)                   │  generator, normalisasi, enum, form, layout
        └──────────────────────────────┘
```

| Level | Jumlah | Waktu jalan target | Butuh DB | Butuh MySQL |
|---|---|---|---|---|
| Unit | 39 | < 3 detik | tidak | tidak |
| Integration | 30 | < 25 detik | ya | **wajib** untuk I-10..I-14, I-27 |
| Feature | 45 | < 60 detik | ya | dianjurkan |
| Migrasi | 9 | < 5 menit | ya | **wajib** |
| Web | 7 | < 10 detik | tidak | tidak |
| Android | 23 | < 60 detik | tidak | tidak |
| UAT | 12 | 1 hari kerja | — | — |

### 2.1 Aturan strategi

| # | Aturan |
|---|---|
| ST-1 | Unit test **tidak boleh** menyentuh DB. Bila butuh DB, itu Integration. |
| ST-2 | Test yang membuktikan invarian (double-loan, stok, transisi) **wajib** MySQL. Test yang lolos di sqlite tidak dihitung bukti. |
| ST-3 | Satu test = satu perilaku yang bisa gagal sendiri. Tidak ada "test semua endpoint" sekali jalan. |
| ST-4 | Setiap test memakai factory + state eksplisit; tidak bergantung pada data seeder produksi. |
| ST-5 | Test konkurensi memakai dua koneksi/proses nyata, bukan dua panggilan sekuensial. |
| ST-6 | Kegagalan test harus menyebut ID test (`U-12`, `I-27`, dst.) agar bisa dilacak ke dokumen ini. |
| ST-7 | Feature flag `settings.book_copy_enabled` di-`true` di setUp test fitur baru, `false` untuk test `FEATURE_DISABLED`. |

### 2.2 Prasyarat lingkungan test

| # | Prasyarat | Alasan |
|---|---|---|
| ENV-1 | MySQL 8.x (bukan MariaDB < 10.2) | Generated column + `ALTER` online |
| ENV-2 | Database test terpisah, di-`migrate:fresh` per run | Isolasi |
| ENV-3 | `innodb_lock_wait_timeout = 5` | Sama dengan produksi (`04-BACKEND-AND-API-SPECIFICATION.md` §6.5) |
| ENV-4 | Dua koneksi DB tersedia untuk test konkurensi | `lockForUpdate()` butuh transaksi terpisah |
| ENV-5 | Printer A4 laser + 3 merek HP untuk UAT | Tata letak label belum diuji perangkat nyata |
| ENV-6 | `QUEUE_CONNECTION=sync`, `CACHE_STORE=array` | Menghindari flakiness |

---

## 3. Test Unit (tanpa DB)

Semua test di bawah ini murni PHP/Kotlin, tanpa koneksi database, tanpa HTTP.

### 3.1 `CopyCodeGenerator`

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| U-01 | `CopyCodeGenerator::generate()` | Book id 7, eksemplar ke-3 | `PIP-EX-0007-0003` |
| U-02 | `CopyCodeGenerator::generate()` | Book id > 9999 | Tidak crash; format tetap 4 digit **atau** error eksplisit (pilih satu, dokumentasikan) |
| U-03 | `CopyCodeGenerator::generate()` | Eksemplar ke-10000 | Error eksplisit, **bukan** `PIP-EX-0007-10000` (format rusak) |
| U-04 | Padding | Eksemplar ke-1 | `0001`, bukan `1` |
| U-05 | Retry tabrakan | Generator mengembalikan kode yang sudah ada 5× | 5 percobaan lalu exception; tidak ada loop tak berujung |
| U-06 | ULID | Eksemplar dibuat | ULID dihasilkan terpisah dari `copy_code`, 26 karakter, unik antar 10.000 pembangkitan |

### 3.2 `normalizeCopyCode`

| ID | Area | Skenario (input) | Harapan |
|---|---|---|---|
| U-07 | `normalizeCopyCode()` | `pip ex 0007 0003` | `PIP-EX-0007-0003` |
| U-08 | `normalizeCopyCode()` | `PIPEX00070003` | `PIP-EX-0007-0003` |
| U-09 | `normalizeCopyCode()` | `PIP-EX-0007-OOO3` | `PIP-EX-0007-0003` (`O`→`0`) |
| U-10 | `normalizeCopyCode()` | `  PIP-EX-0007-0003  ` | Trim benar → `PIP-EX-0007-0003` |
| U-11 | `normalizeCopyCode()` | `ABC` | Dikembalikan apa adanya (tidak memaksa format) |
| U-12 | `normalizeCopyCode()` | String kosong | Dikembalikan apa adanya |
| U-13 | `normalizeCopyCode()` | `PIP-EX-0007-0003-EXTRA` | Tidak cocok pola → dikembalikan apa adanya |

### 3.3 `QrResolverService` (parsing saja, tanpa lookup DB)

| ID | Area | Skenario (input) | Harapan |
|---|---|---|---|
| U-14 | `QrResolverService::parse()` | `{"t":"copy","v":1,"c":"PIP-EX-0007-0003"}` | Tipe `copy`, `copy_code` benar |
| U-15 | `QrResolverService::parse()` | `{"type":"book","id":7,...}` | Tipe `book` + warning `legacy_qr_format` |
| U-16 | `QrResolverService::parse()` | `{"type":"member","id":3,"password":"x"}` | Tipe `member` + warning `legacy_member_qr_contains_password`; **password dibuang** dari hasil |
| U-17 | `QrResolverService::parse()` | `https://host/c/PIP-EX-0007-0003` | Tipe `copy` |
| U-18 | `QrResolverService::parse()` | JSON rusak `{oops` | Tipe `unknown`, tidak exception |
| U-19 | `QrResolverService::parse()` | `PIP-EX-0007-0003` (kode polos) | Tipe `copy` |

### 3.4 Enum & status

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| U-20 | `CopyCirculationStatus` | Bandingkan semua nilai enum dengan DDL MySQL `book_copies.circulation_status` | Setiap nilai PHP ada di DB dan sebaliknya |
| U-21 | `CopyCondition` | Bandingkan semua nilai enum dengan DDL MySQL `book_copies.condition` | Konsisten 5 nilai; `lost` **tidak** ada |
| U-22 | `InvalidTransitionException` | Transisi `on_loan → reserved` | Exception `INVALID_TRANSITION` |
| U-23 | `InvalidTransitionException` | Transisi `retired → *` (semua target) | Exception untuk setiap target |
| U-24 | Android `BorrowingStatus.from()` | `"waiting_return"` | `WAITING_RETURN` |
| U-25 | Android `BorrowingStatus.from()` | `"xyz"` | `UNKNOWN`, tidak crash |

### 3.5 Perhitungan kondisi (`ConditionForm` / service penilaian)

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| U-26 | `calculateCondition()` | sampul=baik, halaman=lengkap, lengkap, normal | `excellent` |
| U-27 | `calculateCondition()` | sampul=lecet, halaman=lengkap | `good` |
| U-28 | `calculateCondition()` | sampul=sobek | `poor` |
| U-29 | `calculateCondition()` | halaman=hilang | `poor` |
| U-30 | `calculateCondition()` | sampul=hilang | `damaged` |
| U-31 | `calculateCondition()` | Dua item buruk (mis. sampul=sobek + halaman=hilang) | Hasil terburuk menang (`poor`), bukan rata-rata |

### 3.6 Layout label

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| U-32 | `LabelLayoutCalculator` | 10 label | 1 halaman A4 |
| U-33 | `LabelLayoutCalculator` | 11 label | 2 halaman |
| U-34 | `LabelLayoutCalculator` | 0 label | 0 halaman (tidak crash) |
| U-35 | `LabelLayoutCalculator` | Grid 8×5 cm | 2 kolom × 5 baris |
| U-36 | `LabelLayoutCalculator` | Grid 7×4 cm | 2 kolom × 6 baris |

### 3.7 Prioritas harga penggantian

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| U-37 | `resolveReplacementPrice()` | `copy.replacement_price = 90000`, `book.replacement_price = 85000` | 90000 (copy menang) |
| U-38 | `resolveReplacementPrice()` | `copy = null`, `book = 85000` | 85000 |
| U-39 | `resolveReplacementPrice()` | keduanya null, `settings.fine_lost = 100000` | 100000 |

---

## 4. Test Integration (MySQL Nyata)

Semua test di §4 memakai database MySQL, `DB::transaction`, dan factory. **Tidak satu pun sah di sqlite.**

### 4.1 Transisi status

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| I-01 | `BookCopyService::reserve()` | `available → reserved` | Status berubah; tepat 1 event `reserved` |
| I-02 | `BookCopyService::checkout()` | `reserved → on_loan` | Status berubah; event `checked_out` |
| I-03 | `BookCopyService::returnCopy()` | `on_loan → available` | Event `returned` |
| I-04 | `BookCopyService::returnCopy()` | `on_loan → maintenance` | Event `returned` + `maintenance_opened` (2 event, urutan benar) |
| I-05 | `BookCopyService::retire()` | `available → retired` oleh admin | Event `retired`; `books.stock` −1 |
| I-06 | `BookCopyService` | `retired → available` | **Exception** `INVALID_TRANSITION`; status tidak berubah |
| I-07 | `BookCopyService` | `on_loan → retired` | **Exception** `INVALID_TRANSITION` |
| I-08 | `BookCopyService` | `pending_label → available` | **Exception** `COPY_LABEL_NOT_APPLIED` (label belum `applied`) |
| I-09 | `BookCopyService` | `lost → on_loan` | **Exception** `INVALID_TRANSITION` |

### 4.2 Konkurensi & invarian DB (butuh MySQL + transaksi/proses paralel)

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| I-10 | `reserve()` paralel | Dua proses reserve eksemplar terakhir | Satu sukses, satu `COPY_NOT_AVAILABLE`; total `reserved` = 1 |
| I-11 | `checkout()` paralel | Dua proses checkout eksemplar sama | Satu sukses, satu **409** |
| I-12 | Checkout multi-item | Item ke-2 gagal di tengah batch | **Nol** perubahan di DB (semua item, semua tabel) |
| I-13 | Scheduler vs checkout | `copies:expire-reservations` berjalan bersamaan dengan konfirmasi | Satu menang; tidak ada state ganda; tidak ada event ganda |
| I-14 | `withDeadlockRetry()` | Deadlock disimulasikan (dua transaksi lock urutan terbalik) | Retry berhasil; maksimum 4 percobaan: langsung, 50 ms, 150 ms, 400 ms; setelah itu `LOCK_TIMEOUT` 503 + `Retry-After: 1` |
| I-25 | `Book::available_stock` | Ada eksemplar `maintenance`/`lost`/`pending_label` | Accessor hanya menghitung `circulation_status = 'available'`; **tidak** sama dengan `stock - borrowed_count` |
| I-26 | `POST /api/borrowings/{id}/return` | `book_condition = lost` (payload legacy) | `outcome = lost`, `condition_in = NULL`, copy `lost`, `fine_case` tipe `lost` |
| I-27 | `INSERT` langsung | Dua `borrowings` aktif untuk `book_copy_id` sama (jalur luar service) | Gagal **1062** → dipetakan **409 `COPY_ALREADY_ON_LOAN`** |
| I-28 | `BookCopyService` | `reserved → maintenance` langsung | **Exception** `INVALID_TRANSITION`; jalur sah = `reserved → available` lalu `available → maintenance` |
| I-29 | `POST /labels/reprint` | Eksemplar berstatus `label_status = applied` | `label_status` **tetap** `applied`; event `label_reprinted` tercatat |

> I-10..I-14 dan I-27 **wajib** MySQL. Di sqlite semuanya lolos palsu (lihat §1.2).

### 4.3 Cache stok

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| I-15 | `BookCopyObserver::created` | Buat 1 eksemplar | `books.stock` +1 |
| I-16 | `BookCopyObserver::updated` | Retire eksemplar | `books.stock` −1 |
| I-17 | `BookCopyObserver` | Eksemplar menjadi `lost` | `books.stock` **tidak berubah** (lost masih dihitung stok) |
| I-18 | Bulk create | 10 eksemplar sekaligus | `stock` +10; **1** `UPDATE books`, bukan 10 |
| I-19 | Hard delete | Hapus eksemplar tanpa histori | `stock` −1 |
| I-20 | `books:recalculate-stock` | Manipulasi `books.stock` manual lalu rekonsiliasi | Selisih 0 setelah command |

### 4.4 Event & audit

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| I-21 | `book_copy_events` | Setiap transisi status dijalankan | Tepat **1** event per transisi (tidak ada dobel, tidak ada yang hilang) |
| I-22 | `book_copy_events` | Percobaan update/delete baris event | Tidak ada route mutasi; model `$timestamps = false`; percobaan langsung gagal/tidak tersedia |
| I-23 | `BookCopyService::changeCondition()` | Turun 2 tingkat tanpa foto | `PHOTOS_REQUIRED` (422) |
| I-24 | `BookCopyService::retire()` | Retire tanpa `reason` | `REASON_REQUIRED` (422) |
| I-30 | `audit_logs` | Retire eksemplar | Tepat 1 baris audit dengan `actor_id`, `actor_role`, `reason`, `before`, `after` |

---

## 5. Test Feature (API)

Semua test memakai HTTP nyata ke aplikasi (bukan mock controller), dengan token Sanctum per peran. Format respons mengikuti `ApiResponse` (`success`, `message`, `data`/`errors`).

### 5.1 Eksemplar

| ID | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-01 | `GET /staff/book-copies` | Tanpa token | 401 |
| F-02 | `GET /staff/book-copies` | Token `member` | 403 |
| F-03 | `GET /staff/book-copies` | Token `staff` | 200 + struktur `pagination` lengkap |
| F-04 | `GET /staff/book-copies?circulation_status=available` | Filter status | Hanya baris `available` |
| F-05 | `POST /staff/book-copies` | `quantity = 3` | 3 baris dibuat, 3 `copy_code` berbeda, `generated_codes` berisi 3 |
| F-06 | `POST /staff/book-copies` | `book_id` tidak ada | 422 |
| F-07 | `POST /staff/book-copies/bulk` | `quantity = 501` | 422 (batas 500) |
| F-08 | `PUT .../condition` | Turun 1 tingkat tanpa foto | 200 |
| F-09 | `PUT .../condition` | Turun 2 tingkat tanpa foto | 422 `PHOTOS_REQUIRED` |
| F-10 | `POST .../retire` | Token `petugas` | 403 `ADMIN_ONLY` |
| F-11 | `POST .../retire` | Token `admin` | 200; status `retired` |
| F-12 | `DELETE .../{id}` | Eksemplar punya histori | 409 `COPY_HAS_HISTORY` |

### 5.2 Sirkulasi (scan center)

| ID | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-13 | `POST /staff/scan/checkout` | 1 eksemplar valid | 201; borrowing aktif; `loan_batch_id` terisi |
| F-14 | `POST /staff/scan/checkout` | Eksemplar sudah `on_loan` | 409 |
| F-15 | `POST /staff/scan/checkout` | 3 eksemplar, item ke-2 gagal | 409 `BATCH_PARTIAL_FAILURE`; **nol** tersimpan |
| F-16 | `POST /staff/scan/checkout` | Member punya tunggakan | 403 `MEMBER_HAS_FINES` |
| F-17 | `POST /staff/scan/checkout` | Kuota pinjam habis | 422 `MEMBER_LIMIT_REACHED` |
| F-18 | `POST /staff/scan/checkout` | Judul sudah dipinjam member | 422/409 `DUPLICATE_TITLE` sesuai katalog `04-BACKEND-AND-API-SPECIFICATION.md` §7.6 |
| F-19 | `POST /staff/scan/checkin` | Tanpa `condition_in` (dan `outcome=returned`) | 422 `CONDITION_REQUIRED` |
| F-20 | `POST /staff/scan/checkin` | `condition_in = damaged` | Eksemplar → `maintenance`; **tidak ada** denda otomatis |
| F-21 | `POST /staff/scan/checkin` | `outcome = lost` | Eksemplar → `lost`; `fine_case` tipe `lost`; `condition_in` NULL |
| F-22 | `POST /staff/scan/checkin` | Request diulang 2× | Kedua 200 (idempoten); tidak ada denda ganda |
| F-23 | `GET /staff/scan/resolve?code=...` | Payload lama `type=book` | `resolved_type = book` + `warnings[]` memuat `legacy_qr_format` |
| F-24 | `GET /staff/scan/resolve?code=...` | Kode tidak ada | 404 `COPY_NOT_FOUND` |

### 5.3 Inspeksi

| ID | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-25 | `POST /staff/inspections` | Token `petugas` | 403 `ADMIN_ONLY` |
| F-26 | `POST /staff/inspections` | Token `admin` | 201 |
| F-27 | `POST .../scan` | Scan eksemplar sama 2× | 1 baris (`upsert`), `updated_at` berubah |
| F-28 | `POST .../scan` | Sesi belum `in_progress` | 409 `INSPECTION_NOT_IN_PROGRESS` |
| F-29 | `POST .../complete` | Ada target belum discan | Status `completed_with_gaps` |
| F-30 | `POST .../complete` | Semua target discan | Status `completed` |
| F-31 | `POST .../complete` | Eksemplar `on_loan` tidak ditemukan di rak | Status eksemplar **tidak** berubah; masuk kelompok "tidak di rak (status lain)" |

### 5.4 Label & maintenance

| ID | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-32 | `GET /staff/labels/batch` | 10 eksemplar | 10 label, `page.columns = 2`, `page.rows = 5`, 1 halaman |
| F-33 | `POST /staff/labels/reprint` | Cetak ulang | `copy_code` **sama**; `print_count` naik; event `label_reprinted` |
| F-34 | `POST /staff/maintenance` | Buka kasus | Eksemplar → `maintenance`; event `maintenance_opened` |
| F-35 | `POST /staff/maintenance/{id}/close` | `restore_to_available = true` | Eksemplar → `available` |
| F-36 | `POST /staff/maintenance/{id}/close` | `action = retire` oleh `petugas` | 403 `ADMIN_ONLY` |

### 5.5 Kompatibilitas klien lama

| ID | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-37 | `GET /books` | Klien lama | `stock`, `available_stock`, `borrowed_count` **masih ada** dengan nama sama |
| F-38 | `POST /books` | Tanpa ISBN | 201 |
| F-39 | `POST /books` | ISBN duplikat | 201 (ISBN tidak lagi unik) |
| F-40 | `GET /books/{id}/qr-code` | Tanpa `copy_id` | Payload lama (`type=book`) |
| F-41 | `GET /books/{id}/qr-code?copy_id=12` | Dengan `copy_id` | Payload eksemplar (`t=copy`) |
| F-42 | `GET /mobile/catalog/{id}` | Token member | Ada `available_copies`; **tanpa** `copy_code`, `location`, histori |
| F-43 | `POST /borrowings` | Tanpa `book_copy_id` | Server memilih eksemplar otomatis (deterministik, urut `copy_code`); eksemplar → `reserved` |
| F-44 | `POST /borrowings/{id}/return` | `book_condition = lost` | Eksemplar → `lost`; **tidak ada** `decrement('stock')` manual |
| F-45 | `POST /borrowings/scan-return` | QR milik member lain | 409 (bukan menutup pinjaman orang lain) |

---

## 6. Test Migrasi

Rujukan: `03-DATABASE-AND-MIGRATION-DESIGN.md` §11 (Tahap 0–9) dan §12 (V-1..V-8).

### 6.1 Tahap yang diuji

| Tahap | Yang diuji | Test ID |
|---|---|---|
| 0 Pre-flight | Query anomali berjalan tanpa error; baseline dicatat | prasyarat ENV-*, tanpa ID test |
| 1 Tabel baru | `migrate` dua arah | MG-01 |
| 2 Kolom nullable | `ALTER` aditif, kode lama tetap jalan | MG-02 |
| 3 Seed lokasi | `UNASSIGNED` ada, idempoten | MG-03 |
| 4 Backfill eksemplar | Idempoten, jumlah benar | M-01..M-07 |
| 5 Backfill peminjaman | `book_copy_id` terisi, `returned` NULL | M-08..M-09 |
| 6 Rekonsiliasi stok | Selisih 0 / dilaporkan | M-06 |
| 7 Dual-write | Field lama tetap benar | F-37..F-45 |
| 8 Verifikasi & cutover | V-1..V-8 | V-1..V-8 (§6.4) |
| 9 Pembersihan | Tidak ada penulisan stok manual | MG-04 |

### 6.2 Data uji wajib

| Set | Isi | Dipakai oleh |
|---|---|---|
| D-1 | 1 buku `stock = 5`, 0 peminjaman | M-01, M-02, M-05 |
| D-2 | 1 buku `stock = 0` | M-03 |
| D-3 | 1 buku `stock = 1`, 2 peminjaman aktif | M-04 (target = `MAX(stock, active_loans)` = 2) |
| D-4 | 3 peminjaman: `active`, `waiting_return`, `returned` | M-08, M-09 |
| D-5 | 1 buku dengan `stock` sudah tidak akurat (disengaja) | M-06, R-01 |
| D-6 | 100 buku × 5 eksemplar = 500 baris (uji chunk 100) | M-02, performa backfill |

### 6.3 Test migrasi

| ID | Area | Skenario | Harapan |
|---|---|---|---|
| M-01 | `books:backfill-copies` | Backfill dari `stock = 5` | 5 eksemplar dibuat, semua `label_status = pending` |
| M-02 | `books:backfill-copies` | Backfill dijalankan 2× | Tetap 5 (idempoten; menghitung `sudah` dulu) |
| M-03 | `books:backfill-copies` | `stock = 0` | 0 eksemplar, tidak error |
| M-04 | `books:backfill-copies` | 2 pinjaman aktif, `stock = 1` | 2 eksemplar (`MAX(stock, active_loans)`) |
| M-05 | `books:backfill-copies` | Periksa seluruh hasil backfill | Semua `label_status = pending`; `condition = good`; `location_id = UNASSIGNED`; `created_by = NULL` |
| M-06 | `books:recalculate-stock` | Setelah backfill | Selisih 0; bila selisih < 0 → command **memblokir** dan melaporkan |
| M-07 | Rollback backfill | Jalankan SQL rollback Tahap 4 | `book_copies` hasil backfill kosong; `book_copy_events` ikut terhapus; `books.stock` utuh |
| M-08 | Tahap 5 | Peminjaman `pending`/`active`/`waiting_return`/`overdue` | Semua dapat `book_copy_id` **tidak null**; status eksemplar benar (`reserved`/`on_loan`) |
| M-09 | Tahap 5 | Peminjaman `returned`/`cancelled` | `book_copy_id` tetap **NULL**, `loan_batch_id` NULL |
| M-10 | Migration Tahap 1 | `php artisan migrate` lalu `migrate:rollback` | 7 tabel dibuat dan dihapus bersih; tidak menyentuh tabel lama |
| M-11 | Migration Tahap 2 | `ALTER` kolom nullable | Kode lama (tanpa pengetahuan kolom baru) tetap lolos test F-37..F-45 |
| M-12 | Seeder lokasi | Seeder dijalankan 2× | 1 baris `UNASSIGNED`; tidak duplikat |
| M-13 | Tahap 9 | Pembersihan logika stok lama | Tidak ada `decrement('stock')`/`book_condition_borrow` tersisa; test F-37..F-45 masih lulus |

### 6.4 Verifikasi cutover V-1..V-8

| ID | Cek | Query / aksi | Harapan |
|---|---|---|---|
| V-1 | Jumlah eksemplar = stok | Query verifikasi Tahap 4 (`HAVING copies <> b.stock`) | 0 baris |
| V-2 | Setiap peminjaman aktif punya eksemplar | `SELECT COUNT(*) FROM borrowings WHERE status IN ('pending','active','waiting_return','overdue') AND book_copy_id IS NULL` | 0 |
| V-3 | Tidak ada eksemplar ganda untuk satu peminjaman aktif | `SELECT book_copy_id, COUNT(*) FROM borrowings WHERE status IN ('pending','active','waiting_return','overdue') GROUP BY book_copy_id HAVING COUNT(*)>1` | 0 |
| V-4 | Cache stok konsisten | `books:recalculate-stock --dry-run` | 0 selisih |
| V-5 | Semua eksemplar punya event `created` | `SELECT COUNT(*) FROM book_copies c LEFT JOIN book_copy_events e ON e.book_copy_id=c.id AND e.event_type='created' WHERE e.id IS NULL` | 0 |
| V-6 | Tidak ada `copy_code` duplikat | `SELECT copy_code, COUNT(*) FROM book_copies GROUP BY copy_code HAVING COUNT(*)>1` | 0 |
| V-7 | Eksemplar `available` + label `pending` tidak bisa dipinjam | Uji fungsional via `POST /staff/scan/checkout` | Ditolak `COPY_LABEL_NOT_APPLIED` |
| V-8 | Siklus pinjam + kembali penuh | Uji manual di staging | Status & event benar sepanjang siklus |

### 6.5 Rollback

| ID | Skenario | Harapan |
|---|---|---|
| M-14 | Rollback Tahap 5 (`book_copy_id = NULL`) | Semua `borrowings.book_copy_id` NULL; status eksemplar yang diubah Tahap 5 kembali `available` |
| M-15 | Rollback Tahap 6 (restore `stock`) | `books.stock` kembali ke nilai `_backup_books_stock` |
| M-16 | Rollback Tahap 2 & 1 | Kolom dan 7 tabel hilang; aplikasi versi lama tetap jalan |
| M-17 | Rollback setelah ada data manual | Rollback skema **dilarang**; wajib restore backup penuh |

Rollback Tahap 4 (hapus eksemplar hasil backfill) sudah diuji oleh **M-07** di §6.3.

---

## 7. Test Frontend Web

Tidak ada framework test terpasang (lihat §1.1). Rekomendasi **minimum** di bawah membutuhkan Vitest + `@vue/test-utils` + `happy-dom` — **dependency baru**, keputusan terpisah di ADR-008 (status: *Deferred*). Bila ditolak, W-03..W-06 wajib diganti UAT manual karena itu logika paling mudah salah.

| ID | Area | Skenario | Harapan | Alat |
|---|---|---|---|---|
| W-01 | `CopyStatusBadge.vue` | Render 7 nilai status (`pending_label`, `available`, `reserved`, `on_loan`, `maintenance`, `lost`, `retired`) | Setiap status punya label + warna; tidak ada fallback kosong | Vitest + @vue/test-utils |
| W-02 | `CopyConditionBadge.vue` | Render 5 kondisi (`excellent`, `good`, `fair`, `poor`, `damaged`) | Label + warna benar; nilai tak dikenal → badge netral, bukan crash | idem |
| W-03 | `ConditionForm.vue` | Kombinasi input sampul/halaman/kelengkapan/kelembapan | Menghasilkan `condition` yang sama dengan U-26..U-31 | idem |
| W-04 | `ConditionForm.vue` | Pilih `poor`/`damaged` | Memicu event `escalate` + field foto wajib muncul | idem |
| W-05 | `useQrScanner.ts` | Dua deteksi kode sama < 1200 ms | Deteksi kedua ditolak (debounce) | idem |
| W-06 | `LabelGrid.vue` | 10 label | 1 halaman A4 (2 kolom × 5 baris) | idem |
| W-07 | Router guard | Token `petugas` membuka `/users` | Ditolak / dialihkan; menu admin tidak tampil | idem |

**[GAP]** W-07 hanya menguji UI guard. Otorisasi sebenarnya tetap di backend (`04-BACKEND-AND-API-SPECIFICATION.md` §5) — guard klien **bukan** kontrol keamanan (SEC-10).

---

## 8. Test Android

### 8.1 Test dari sumber (`A-01..A-07`)

| ID | Area | Skenario | Harapan | Jenis |
|---|---|---|---|---|
| A-01 | `ScanMode` | Enumerasi nilai | **Tidak ada** `LOGIN` | unit |
| A-02 | `QrScannerViewModel.processQrCode()` | `type=copy` pada mode `BORROW` | Error state "QR ini hanya untuk petugas", bukan crash | unit |
| A-03 | `QrScannerViewModel.processQrCode()` | Payload lama `type=book` | Sukses (kompatibilitas) | unit |
| A-04 | `BorrowingStatus.from()` | Semua nilai backend (`pending`, `active`, `waiting_return`, `returned`, `overdue`, `cancelled`) | Dipetakan benar; tidak ada nilai yang jatuh ke `else` secara tak sengaja | unit |
| A-05 | `Book.displayAvailable` | `availableCopies = null`, `availableStock = 3` | 3 (fallback berjenjang) | unit |
| A-06 | QR kartu member | Payload yang dihasilkan | Tidak memuat `password`; memuat `type`, `v`, `id`, `member_id`, `name` | unit (string assertion) |
| A-07 | `CameraQrScanner` | Scan QR sama 2× < 1500 ms | Deteksi kedua diabaikan | instrumented |

### 8.2 Test tambahan (`A-08..A-23`) — **[GAP] di luar cakupan arsip `19-TESTING-STRATEGY.md` §8**

Sumber hanya mendefinisikan 7 test Android. Dokumen ini menetapkan 23 sesuai cakupan wajib. `A-08..A-15` diambil dari `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §3.12 (tambahan wajib 9–12) ; `A-16..A-23` diturunkan dari `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §3.3.2, §3.3.3, §3.5, §3.6, dan §3.11. Tandai **[ASUMSI]** bila implementasi belum memutuskan detail.

| ID | Area | Skenario | Harapan | Jenis |
|---|---|---|---|---|
| A-08 | `QrScannerViewModel.findActiveBorrowingForBook()` | Peminjaman aktif untuk judul itu milik member lain | `null` (difilter `memberId == currentUserId`) | unit |
| A-09 | `BookDetailScreen` | `availableCopies == 0` | Tombol `Pinjam` disabled, label `Stok Habis` | UI test |
| A-10 | Repository lookup | `IOException` saat lookup | State `Offline` + tombol "Coba Lagi"; scanner tetap aktif | unit |
| A-11 | `BookDetailScreen` | `copiesSummary == null` | Baris ketersediaan tidak dirender (tidak crash) | UI test |
| A-12 | QR kartu member v2 | Assertion field | Memuat `v = 2`; **tidak** memuat `email` | unit |
| A-13 | `CameraQrScanner` | `DisposableEffect` dilepas | `unbindAll()` dipanggil; analyzer berhenti | instrumented |
| A-14 | `CameraQrScanner` | Lifecycle tidak aktif | Analisis gambar tidak berjalan | instrumented |
| A-15 | `ApiConfig` | Build `release` | `HttpLoggingInterceptor.level = NONE`; base URL dari `BuildConfig`, bukan ngrok hardcoded | unit |
| A-16 | `data/model/Book.kt` | Deserialisasi respons lama | `stock`/`availableStock` tetap ada; field baru nullable; tidak ada `MissingFieldException` | unit |
| A-17 | `ApiService` | `GET /api/mobile/catalog/{id}/availability` | Parsing `total_copies`/`available_copies`/`is_available` benar | unit (MockWebServer) |
| A-18 | Penanganan error | Server 409 `COPY_NOT_AVAILABLE` | Dialog "Eksemplar baru saja dipinjam orang lain. Coba judul lain." | unit |
| A-19 | Penanganan error | Server 403 `MEMBER_HAS_FINES` | Dialog memuat nominal tunggakan + tombol "Bayar Denda" | unit |
| A-20 | `POST /api/mobile/borrowings/request` | Payload request | **Tidak** mengirim `book_copy_id` (M-1, ADR-009) | unit |
| A-21 | `HistoryScreen` | Render riwayat | Tidak menampilkan `copy_code`; hanya judul + status | UI test |
| A-22 | Format tanggal | Perangkat di timezone non-WIB | Tanggal tetap ditampilkan WIB (M-5) | unit |
| A-23 | Scanner | QR tidak dikenali | Pesan "QR tidak dikenali. Pastikan Anda memindai QR resmi perpustakaan."; tidak crash | unit |

> Catatan: `A-15`/`A-22` menyentuh konfigurasi & tampilan yang **di luar** scope fitur eksemplar tetapi wajib (`05-APPLICATION-AND-DASHBOARD-UI-UX.md` §3.3.3), karena log `BODY` akan memuat token dan `copy_code` (SEC-05).

---

## 9. Test End-to-End (Alur Lintas Platform)

E2E dijalankan di staging dengan backend + web + Android nyata. Tujuannya membuktikan kontrak antar-lapisan, bukan menggantikan test di atas.

| ID | Alur | Aktor & langkah | Harapan |
|---|---|---|---|
| E2E-01 | Registrasi → label → pinjam | Admin buat buku → staff `POST /staff/book-copies` (qty 3) → web `LabelPrintView` cetak → `PUT .../label {applied}` → web `ScanCenterView` pinjam 1 | 3 eksemplar `pending_label`; setelah `applied` bisa dipinjam; borrowing aktif dengan `book_copy_id` |
| E2E-02 | Pinjam via Android (member) | Member scan QR judul di app → `POST /api/mobile/borrowings/request` → staff konfirmasi di web | Server memilih eksemplar `available`; member **tidak** melihat `copy_code`; status `reserved` lalu `on_loan` |
| E2E-03 | Kembali dengan kerusakan | Member ajukan kembali → staff scan di web → `ConditionForm` turun 2 tingkat → unggah foto → konfirmasi | Eksemplar → `maintenance`; foto tersimpan; denda manual (tidak otomatis) |
| E2E-04 | Hilang saat dipinjam | Staff `checkin` dengan `outcome=lost` → cek denda → cek katalog | Eksemplar `lost`; `fine_case` tipe `lost`; katalog `available_copies` turun; `stock` tidak berubah |
| E2E-05 | Stock opname | Admin buat sesi → staff scan 50 eksemplar (sebagian `on_loan`) → complete | `completed_with_gaps` bila ada yang belum; eksemplar `on_loan` **tidak** menjadi `lost` |
| E2E-06 | Cetak ulang label | Staff reprint eksemplar `applied` → scan QR lama | `copy_code` sama; QR lama tetap valid; `label_status` tetap `applied` |
| E2E-07 | Retire | Admin retire → staff coba pinjam | Ditolak `COPY_TERMINAL`; katalog `total_copies` turun; histori tetap ada |
| E2E-08 | Rollback flag | Set `book_copy_enabled = false` → ulangi pinjam/kembali lewat klien lama | 503 `FEATURE_DISABLED` untuk endpoint baru; alur lama berfungsi penuh |
| E2E-09 | QR lama | Scan payload `type=book` di web dan Android | Keduanya berfungsi; web menampilkan warning legacy; Android sukses |
| E2E-10 | QR member berpassword | Scan kartu lama di web | Member terbuka; warning `legacy_member_qr_contains_password`; password **tidak** dipakai login |

---

## 10. Test Security

Turunan dari `04-BACKEND-AND-API-SPECIFICATION.md` §11.1 (SEC-01..SEC-12), §11.2 (SEC-13), dan `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §8.6 (checklist 15 item).

### 10.1 Matriks vektor serangan

| ID | Vektor / temuan | Langkah uji | Harapan |
|---|---|---|---|
| S-01 | SEC-01 — password plaintext di QR member (web) | Unduh PNG QR dari `MembersView`; decode payload | Payload **tidak** memuat `password`/`email`; hanya `type`, `v`, `id`, `member_id`, `name` |
| S-02 | SEC-02 — `ScanMode.LOGIN` | Inspeksi enum + cari `handleLoginScan` di sumber | `LOGIN` tidak ada; tidak ada pembacaan `password` dari QR; test A-01 lulus |
| S-03 | SEC-03 — petugas bisa operasi destruktif | Token `petugas` → `retire`, `mark-lost`, `mark-found`, `DELETE`, ubah setting, kelola user | Semua 403 `ADMIN_ONLY` |
| S-04 | SEC-04 — `tester` akses penuh | Token `tester` di environment `production` (simulasi `APP_ENV`) | 403 di semua route `staff-only`; di `local/testing` diperlakukan sebagai admin |
| S-05 | SEC-05 — `HttpLoggingInterceptor(BODY)` | Build release, jalankan scan, periksa logcat | Tidak ada token/`copy_code`/data pribadi di log (A-15) |
| S-06 | SEC-06 — demo credential di halaman login | Buka `LoginView` | Tidak ada kredensial contoh yang tercetak |
| S-07 | SEC-07 — `scanReturn` menutup pinjaman member lain | Member A scan QR member B | 409; pinjaman B tidak berubah (F-45) |
| S-08 | SEC-08 — tanpa rate limit pada scan | Kirim 200 request/menit ke `staff/scan/*` | Setelah 120/menit → 429 + `Retry-After` (`04-BACKEND-AND-API-SPECIFICATION.md` §7.7) |
| S-09 | SEC-09 — base URL ngrok hardcoded | Inspeksi `ApiConfig` + build release | URL dari `BuildConfig`/`local.properties`; tidak ada host pihak ketiga |
| S-10 | SEC-10 — role hanya dicek di klien | Manipulasi `localStorage.user` menjadi admin, lalu panggil endpoint destruktif | 403 dari backend; UI bypass tidak memberi akses |
| S-11 | SEC-11 — tidak ada audit log | Retire + mark-lost + ubah setting | Setiap aksi tercatat di `audit_logs` dengan aktor & alasan (I-30) |
| S-12 | SEC-12 — ISBN unik memaksa ISBN palsu | Daftarkan 2 buku tanpa ISBN / ISBN sama | Keduanya 201; tidak ada data kotor (F-38, F-39) |
| S-13 | SEC-13 — race condition tanpa transaksi | Dua request paralel pada eksemplar terakhir (MySQL) | Satu sukses, satu 409; tidak ada double-loan (I-10, I-11, I-27) |
| S-14 | QR sebagai kredensial (QR-1..QR-5) | Scan QR eksemplar tanpa token, lalu panggil endpoint | 401; QR tidak memberi akses apa pun |
| S-15 | IDOR eksemplar | Member/staff A mengakses `GET /staff/book-copies/{id}` milik data lain | `member` → 403; `staff` → 200 hanya untuk data yang diizinkan policy |
| S-16 | Mass assignment | Kirim `circulation_status`, `copy_code`, `retired_at` di body `PUT` | Field diabaikan/ditolak; hanya `$fillable` yang tersimpan |
| S-17 | SQL injection via `search` | `search=' OR 1=1 --` pada `GET /staff/book-copies` | Tidak ada error SQL; hasil tidak membocorkan seluruh tabel |
| S-18 | Path traversal pada `photos[]` | Kirim `../../.env` sebagai path foto | Ditolak validasi; file tidak terbaca |
| S-19 | Unggah file berbahaya | `photos[]` dengan `.php`/`.exe`, > 2 MB, mime salah | 422; tidak ada file tersimpan |
| S-20 | Append-only event | Panggil route mutasi `book_copy_events`/`audit_logs` (bila ada) | 404/405; tidak ada cara mengubah histori (I-22) |
| S-21 | Data pribadi di respons | `GET /mobile/catalog/{id}` dan `GET /staff/book-copies/{id}/events` sebagai member | Tidak ada nama peminjam lain, `copy_code`, atau `identity_number` (DP-1, DP-2) |
| S-22 | Foto tanpa token | Akses URL foto kondisi tanpa token | 401/403 (DP-4) |

### 10.2 Pemetaan checklist §10 `16` → test

| # | Item checklist | Test pembuktian |
|---|---|---|
| 1 | `admin-only` terdaftar di `bootstrap/app.php` | S-03, F-10 |
| 2 | `BookCopyPolicy` terdaftar di `AppServiceProvider` | S-03, S-15 |
| 3 | Operasi destruktif pakai `admin-only` **dan** policy | S-03, F-10, F-36 |
| 4 | Semua transisi pakai `DB::transaction` + `lockForUpdate` | I-10..I-13, S-13 |
| 5 | `ScanMode.LOGIN` dihapus | S-02, A-01 |
| 6 | Password dihapus dari QR (web & mobile) | S-01, A-06, A-12 |
| 7 | `HttpLoggingInterceptor` hanya debug | S-05, A-15 |
| 8 | Demo credential dihapus | S-06 |
| 9 | Rate limit endpoint scan | S-08 |
| 10 | `book_copy_events` append-only | S-20, I-22 |
| 11 | `tester` ditolak di produksi | S-04 |
| 12 | `copy_code` divalidasi regex sebelum query | U-07..U-13, S-17 |
| 13 | Semua `FormRequest` (tidak ada `$request->all()`) | S-16 |
| 14 | Foto divalidasi mime & ukuran | S-19 |
| 15 | `whereRaw` dengan interpolasi dihapus | S-17 |

---

## 11. Test Concurrency

Konkurensi **tidak bisa** diuji dengan dua panggilan berurutan. Setiap test memakai dua koneksi/transaksi terbuka atau dua proses terpisah.

### 11.1 Cara menjalankan di MySQL

| Pendekatan | Kapan dipakai | Catatan |
|---|---|---|
| Dua koneksi dalam satu test (`DB::connection('mysql_a')` / `'mysql_b'`) | I-10, I-11, I-27 | Buka transaksi A, `SELECT ... FOR UPDATE`, lalu transaksi B dengan timeout pendek → amati blokir/409 |
| Dua proses `php artisan test --filter=...` bersamaan | I-13, K-01, K-02 | Paling mendekati nyata; pakai DB test yang sama |
| Simulasi deadlock manual (lock urutan terbalik) | I-14 | Transaksi A lock baris 1→2, transaksi B lock 2→1 |
| `pcntl_fork` / `parallel` | Alternatif | **[GAP]** `pcntl` tidak tersedia di Windows; jalankan di CI Linux |

```bash
# Contoh: dua proses checkout paralel ke eksemplar yang sama (MySQL)
php artisan test --filter=I_11_checkout_paralel &
php artisan test --filter=I_11_checkout_paralel &
wait
```

### 11.2 Skenario

| ID | Skenario paralel | Harapan | Butuh |
|---|---|---|---|
| K-01 | Dua staff scan eksemplar sama (C-1) | Satu sukses, satu 409 `COPY_NOT_AVAILABLE`; 1 borrowing aktif | MySQL, 2 koneksi |
| K-02 | Reservasi kedaluwarsa saat dikonfirmasi (C-2) | 409 `INVALID_TRANSITION`; minta refresh; tidak ada state ganda | MySQL |
| K-03 | Scheduler expire vs checkout (C-5) | Satu menang; event tidak dobel; `reserved_until` konsisten | MySQL + 2 proses |
| K-04 | Deadlock 1213 (C-3) | Retry otomatis 4× (0, 50, 150, 400 ms); sukses pada percobaan berikut | MySQL |
| K-05 | Lock timeout 1205 (C-4) | 503 `LOCK_TIMEOUT` + `Retry-After: 1` setelah 4 percobaan gagal | MySQL |
| K-06 | Bulk gagal di item ke-7 (C-6) | Rollback total; `BATCH_PARTIAL_FAILURE` dengan `failed_index` | MySQL |
| K-07 | Dua `borrowings` aktif satu eksemplar via jalur luar service (C-7) | 1062 → 409 `COPY_ALREADY_ON_LOAN` | MySQL |
| K-08 | Dua request `POST /borrowings` tanpa `book_copy_id` (pemilihan otomatis) | Kedua memilih eksemplar **berbeda** atau satu gagal; tidak ada eksemplar dipakai dua kali | MySQL |
| K-09 | Dua update kondisi eksemplar sama | Satu menang; tidak ada event `condition_changed` ganda untuk perubahan yang sama | MySQL |
| K-10 | Dua `POST /staff/book-copies` untuk `book_id` sama bersamaan | Keduanya sukses dengan `copy_code` berbeda; tidak ada tabrakan kode | MySQL |

### 11.3 Lock ordering yang diuji

```
1. Lock baris members (opsional, untuk kuota)
2. Lock semua book_copies dalam urutan id ASC
3. Lock borrowings
4. Update
```

**Jangan** lock `borrowings` sebelum `book_copies` (`04-BACKEND-AND-API-SPECIFICATION.md` §6.3). K-04 memvalidasi urutan ini.

---

## 12. Test Performance / Non-Functional

Semua angka adalah **target desain**, bukan hasil benchmark (`03-DATABASE-AND-MIGRATION-DESIGN.md` §9). Test hanya membandingkan terhadap ambang, bukan membuktikan kapasitas produksi.

### 12.1 Query & latensi

| ID | Area | Skenario | Ambang lulus |
|---|---|---|---|
| P-01 | `GET /books` (katalog) | 10.000 eksemplar, 3.000 judul, 20/halaman | < 60 ms; jumlah query konstan (tidak N+1) |
| P-02 | `GET /staff/book-copies` | 10.000 eksemplar, filter status, 15/halaman | p95 < 300 ms; query ≤ 5 |
| P-03 | `GET /staff/scan/resolve` | Lookup `copy_code` | < 20 ms; 1–2 query |
| P-04 | `POST /staff/scan/checkout` | 1 eksemplar | < 80 ms |
| P-05 | `POST /staff/scan/checkout` | 3 eksemplar | < 150 ms |
| P-06 | `POST /staff/scan/checkin` | 1 eksemplar + kondisi + foto | < 100 ms |
| P-07 | `GET /staff/book-copies/{id}` | Detail + 20 event | < 50 ms |
| P-08 | `POST /staff/inspections/{id}/complete` | 120 target | < 300 ms |
| P-09 | `GET /staff/book-copies/{id}/events` | 20/halaman, `simplePaginate` bila > 1000 | < 50 ms |
| P-10 | `POST /staff/book-copies/bulk` | 500 eksemplar | 1 `UPDATE books`; tidak ada observer per baris |

### 12.2 Paginasi

| ID | Endpoint | Uji | Harapan |
|---|---|---|---|
| P-11 | `GET /staff/book-copies` | `per_page = 1000` | Dibatasi 100; `pagination.last_page` benar |
| P-12 | `GET /staff/book-copies` | Tanpa `page` | Default 15 |
| P-13 | `GET /staff/inspections`, `/staff/maintenance` | Default & maks | 15 / 50 |
| P-14 | `GET /books` | Default & maks | 20 / 50 |
| P-15 | Semua daftar | Dataset 10.000 | Tidak ada endpoint mengembalikan seluruh koleksi |

### 12.3 Beban

| ID | Skenario | Ambang lulus |
|---|---|---|
| P-16 | 10 request/detik selama 5 menit (puncak asumsi) | Tidak ada 5xx; p95 checkout < 500 ms |
| P-17 | 5 staff scan bersamaan | Tidak ada deadlock tak tertangani; tidak ada double-loan |
| P-18 | Inspeksi 5.000 eksemplar satu sesi | Progres akurat; `target_total` dihitung sekali di awal sesi |
| P-19 | Pertumbuhan `book_copy_events` 300.000 baris (3 tahun) | Riwayat eksemplar tetap < 50 ms per halaman |

### 12.4 Monitoring sebagai test non-fungsional

Rujukan: `04-BACKEND-AND-API-SPECIFICATION.md` §9.8.

| ID | Metrik | Ambang peringatan | Cara uji |
|---|---|---|---|
| P-20 | p95 `POST /staff/scan/checkout` | > 500 ms | Log durasi |
| P-21 | p95 `GET /staff/book-copies` | > 300 ms | Log durasi |
| P-22 | Query > 100 ms | > 5 per menit | Query log |
| P-23 | Deadlock MySQL | > 0 | `SHOW ENGINE INNODB STATUS` / log |
| P-24 | Selisih cache `books.stock` | > 0 | `books:recalculate-stock --dry-run` harian |
| P-25 | Pertumbuhan `book_copy_events` | > 50.000/bulan | Query agregat |
| P-26 | `last_scheduler_run` | > 10 menit | `GET /api/health/copy` |
| P-27 | `GET /api/health/copy` | `cache_mismatch_books = 0` | Endpoint health |

**Tidak diuji:** load test 10.000 request/detik — skala nyata jauh lebih kecil (§18).

---

## 13. Test Manual / UAT

Wajib karena menyentuh objek fisik, kamera, dan printer. Dijalankan di staging dengan data mirip produksi.

| ID | Skenario | Aktor | Langkah | Kriteria lulus |
|---|---|---|---|---|
| UAT-01 | Cetak 10 label di A4 | Staff koleksi | Pilih 10 eksemplar → `LabelPrintView` → cetak | Semua QR terbaca; 1 halaman; tidak ada label terpotong; grid 2×5 |
| UAT-02 | Tempel stiker, scan dengan 3 merek HP | Staff sirkulasi | Tempel di 3 buku → scan dengan 3 HP berbeda | Terbaca < 2 detik per scan di ketiga perangkat |
| UAT-03 | Scan dengan stiker lecet 30% | Staff sirkulasi | Rusak sebagian stiker → scan | Masih terbaca; bila gagal, input manual tetap berfungsi |
| UAT-04 | Pinjam 3 buku sekaligus di meja | Staff sirkulasi | Scan kartu → scan 3 buku → proses | Satu transaksi; 3 borrowing tercatat; `loan_batch_id` sama; 1 struk |
| UAT-05 | Kembalikan buku kondisi buruk | Staff sirkulasi | Scan → isi form kondisi → unggah foto → konfirmasi | Form eskalasi muncul; foto tersimpan; denda diisi manual; eksemplar → `maintenance` |
| UAT-06 | Stock opname 50 eksemplar | Admin + staff | Buat sesi → scan 50 (sebagian dipinjam) → complete | Progres akurat; eksemplar `on_loan` **tidak** dianggap hilang; status `completed_with_gaps` bila perlu |
| UAT-07 | Dua staff scan bersamaan | 2 staff | Scan eksemplar sama hampir bersamaan | Tidak ada double loan; satu mendapat pesan jelas |
| UAT-08 | Matikan jaringan saat scan | Staff sirkulasi | Putus jaringan di tengah checkout | Error jelas; tidak ada data setengah; setelah pulih bisa diulang |
| UAT-09 | Cetak ulang label | Staff koleksi | Reprint 1 eksemplar `applied` → scan | Kode sama; riwayat `label_reprinted` tercatat; QR lama tetap valid |
| UAT-10 | Retire eksemplar | Admin | Retire dengan alasan → coba pinjam | Tidak bisa dipinjam lagi; katalog turun; histori tetap terlihat |
| UAT-11 | Mobile versi lama tetap jalan | Member | Buka app versi lama → katalog → pinjam | Katalog & pinjam normal; tidak ada crash |
| UAT-12 | Member lama dengan kartu berpassword | Member + staff | Scan kartu lama di web; login manual di app | Login manual tetap bisa; QR **tidak** lagi login; warning legacy muncul |

**Gerbang UAT** (`08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §9): UAT-04, UAT-05, UAT-07 **wajib** lulus sebelum `book_copy_enabled = true`.

---

## 14. Regression Testing

### 14.1 Checklist regresi per fase (F0..F11)

Rujukan fase: `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §2–§3.

| Fase | Regresi wajib | Bukti lulus |
|---|---|---|
| **F0** | `GET /api/borrowings/{id}` 200 (C-07); `grep book_condition_borrow` = 0 (C-06); `grep LOGIN` = 0 (C-10); QR member tanpa `password` (SEC-01) | A-01, S-01, S-02 + test `BorrowingDetailTest` |
| **F1** | `migrate` dua arah; aplikasi lama tetap jalan tanpa membaca tabel baru | M-10, M-11, F-37..F-45 |
| **F2** | `available_stock`/`borrowed_count` = hitung `book_copies`; katalog tidak N+1 | I-15..I-20, I-25, P-01 |
| **F3** | Semua transisi + guard + event | I-01..I-09, I-21, I-28 |
| **F4** | Backfill idempoten; V-1..V-8 | M-01..M-09, V-1..V-8 |
| **F5** | Seluruh endpoint eksemplar/scan; kompatibilitas klien | F-01..F-24, F-37..F-45 |
| **F6** | Web daftar/detail/scan center; `ReportController` tidak salah saji | UAT-04, UAT-07, F-37, regresi laporan |
| **F7** | Label & cetak; reprint tidak mengubah kode | U-32..U-36, F-32, F-33, UAT-01..UAT-03 |
| **F8** | Inspeksi; tidak ada `not_found` otomatis jadi `lost` | F-25..F-31, UAT-06 |
| **F9** | Maintenance; tutup kasus mengembalikan ke `available` | F-34..F-36 |
| **F10** | Mobile; klien lama tidak pecah | A-01..A-23, UAT-11, UAT-12 |
| **F11** | Pembersihan logika stok lama tidak memecah apa pun | Semua F/I/M + UAT penuh |

### 14.2 Area rawan yang wajib diregresi setiap rilis

| Area | Mengapa rawan | Test penjaga |
|---|---|---|
| `Book::available_stock` | Dulu `stock - borrowed_count`; kini accessor dari `book_copies` (CR-3) | I-25, P-01, F-37 |
| `ReportController::total_borrowed` | Dulu `sum(stock) - sum(available_stock)` → salah saji selama dual-write (ME-10) | Regresi laporan + F-37 |
| `BorrowingObserver` | Masih memakai `available_stock > 0`; harus selaras accessor baru | I-15..I-20 |
| QR lama (`type=book`, `type=member` berpassword) | Klien & kartu lama beredar | U-15, U-16, F-23, F-40, E2E-09, E2E-10 |
| Klien lama (mobile & web versi sebelumnya) | Tidak bisa dipaksa update | F-37, F-40, F-42, A-16, UAT-11 |
| `borrowings.book_condition = lost` (legacy) | Tidak boleh masuk `condition_in` (ADR-011) | I-26, F-44 |
| `reserved → maintenance` | Dulu ada di diagram, kini dilarang (HI-1) | I-28 |
| Reprint pada `applied` | Dulu menurunkan ke `printed` → melanggar LB-03 (HI-3) | I-29, F-33 |
| Filter `label_status` Tahap 5 | Dulu hanya `applied` → nol kandidat (HI-4) | M-08, M-09 |
| `active_copy_id` + unique | Invarian anti-double-loan (ADR-012) | I-27, K-07 |
| Timezone UTC vs WIB | `due_date`/`reserved_until` bergeser | A-22 + uji batas hari |
| Feature flag `settings.book_copy_enabled` | Salah nama/env → perilaku campur (HI-8) | E2E-08, F-01..F-45 dengan flag off |

---

## 15. Definition of Done per Fitur

| Fitur | Test wajib | Bukti tambahan |
|---|---|---|
| Model + migration | U-20, U-21 + I-15..I-20 + M-10..M-12 | `migrate` dua arah |
| `BookCopyService` | I-01..I-14, I-21..I-30 | Semua transisi punya guard & event |
| Endpoint eksemplar | F-01..F-12 | Policy + `admin-only` (S-03) |
| Scan center | F-13..F-24 + UAT-01..UAT-08 | K-01..K-07 |
| Inspeksi | F-25..F-31 + UAT-06 | I-22 |
| Maintenance | F-34..F-36 | I-21 |
| Label | U-32..U-36 + F-32..F-33 + UAT-01..UAT-03 | I-29, W-06 |
| Migrasi | M-01..M-09 + V-1..V-8 | M-14..M-17 rollback |
| Kompatibilitas | F-37..F-45 + UAT-11..UAT-12 | A-16, E2E-09, E2E-10 |
| Android | A-01..A-23 | UAT-11 |
| Web | W-01..W-07 (atau UAT pengganti) | UAT-04..UAT-07 |
| Keamanan | S-01..S-22 | Checklist §10 `16` semua lulus |

**Aturan DoD global:**

1. Tidak ada test yang gagal, tidak ada test yang di-skip tanpa alasan tertulis.
2. Test konkurensi dijalankan di MySQL (bukan sqlite).
3. Setiap bug yang ditemukan selama UAT mendapat test regresi sebelum ditutup.
4. `php artisan test` + `npm run check` + `./gradlew test` hijau di CI.
5. Untuk fitur yang menyentuh uang/hilang: I-26, F-21, F-44, S-11 wajib lulus.

---

## 16. Perintah yang Diharapkan

```bash
# backend
php artisan test --testsuite=Unit
php artisan test --testsuite=Integration
php artisan test --testsuite=Feature
php artisan test --filter=BookCopy

# web (bila Vitest ditambahkan)
npm run test

# android
./gradlew test
./gradlew connectedAndroidTest
```

Tambahan yang dibutuhkan agar perintah di atas benar-benar berjalan (**[GAP]**, di luar wewenang dokumen ini):

```bash
# backend — suite Integration belum terdaftar di phpunit.xml (lihat §1.2)
php artisan test --filter=I_27 --env=testing

# backend — migrasi & rekonsiliasi
php artisan migrate:fresh --database=mysql_test
php artisan books:backfill-copies --dry-run
php artisan books:recalculate-stock --dry-run

# web — verifikasi yang tersedia hari ini (tanpa test runner)
npm run typecheck
npm run check

# android — hanya unit test yang tersedia tanpa perangkat
./gradlew :app:testDebugUnitTest
```

---

## 17. Matriks Traceability

### 17.1 Requirement → test

| Requirement | Test penjaga |
|---|---|
| BR-BOOK-01..05 | F-38, F-39, M-10 |
| BR-COPY-01, BR-COPY-02 | U-01..U-06, U-14, U-17, U-19, F-41 |
| BR-COPY-03, BR-COPY-04 | U-20, U-21, I-23, F-08, F-09, F-04 |
| BR-COPY-05 | F-05, M-05 |
| BR-COPY-06, BR-COPY-07 | I-21, I-22, I-30, F-12, E2E-07 |
| BR-COPY-08 | I-06, I-07, F-33 |
| BR-COPY-09 | U-07..U-13, U-17..U-19, F-23, F-24 |
| BR-CIRC-01 | I-01..I-03, F-13, F-43 |
| BR-CIRC-02 | F-15, I-12, K-06 |
| BR-CIRC-03 | I-10, I-11, I-27, K-01, K-07 |
| BR-CIRC-04 | I-07, I-08, I-09, F-14 |
| BR-CIRC-05 | A-04, regresi `due_date` |
| BR-CIRC-06 | F-19, F-20, U-26..U-31 |
| BR-CIRC-07 | F-20, F-21, UAT-05 |
| BR-CIRC-08 | Regresi perpanjangan (di luar §5) |
| BR-CIRC-09 | I-01, K-03 |
| BR-INSP-01..04 | F-25..F-31, UAT-06 |
| BR-MAINT-01..03 | F-34..F-36, I-21 |
| BR-LABEL-01..04 | U-32..U-36, F-32, F-33, W-06, UAT-01..UAT-03 |
| BR-AUDIT-01..03 | I-21, I-22, I-30, S-21 |
| RULE-01, RULE-02 | F-17 |
| RULE-03, RULE-04 | F-16, F-21 |
| RULE-05 | F-18 |
| RULE-08 | I-17, F-44 |
| RULE-09, RULE-10 | S-01, S-14, A-06 |
| C-01 | F-38, F-39 |
| C-02 | I-15..I-20, I-25, F-37 |
| C-03 | I-26, F-43, F-44 |
| C-04 | I-26, F-21, F-44 |
| C-05 | U-15, U-16, F-23, F-40, E2E-09 |
| C-06, C-07 | F0 regression (§14.1) |
| C-08 | F-44 |
| C-09 | I-10..I-13, K-01..K-08 |
| C-10 | A-01, S-02 |
| C-11, C-12 | F-45, S-07, A-08 |
| T-01..T-17 | I-01..I-09, I-28, I-29 |
| T-02b / CD-06 | F-05, I-08, UAT registrasi kondisi buruk |
| CD-02, CD-03 | I-23, F-09, F-20 |
| CD-05 | F-19, F-20, U-26..U-31 |
| LB-01..LB-04 | I-08, I-29, F-32, F-33, V-7 |
| BL-01..BL-05 | I-01, I-02, I-03, F-13, F-21 |
| E-01..E-28 | F-23, F-24, F-31, UAT-03, UAT-08, E2E-03..E2E-05 |
| SEC-01..SEC-13 | S-01..S-13 |
| ADR-011 (outcome) | I-26, F-21, F-44 |
| ADR-012 (anti-double-loan) | I-27, K-07, M-10 |
| ADR-008 (Vitest deferred) | W-01..W-07 atau UAT pengganti |
| GAP-06 | M-01..M-06, V-1 |
| GAP-10 | UAT-01, UAT-02 |

### 17.2 Test → dokumen sumber

| Test | Rujukan |
|---|---|
| U-01..U-39 | `04-BACKEND-AND-API-SPECIFICATION.md` §7, `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` §12 |
| I-01..I-30 | `03-DATABASE-AND-MIGRATION-DESIGN.md` §12–§13, `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` §12 |
| F-01..F-45 | `04-BACKEND-AND-API-SPECIFICATION.md` §7 |
| M-01..M-17, V-1..V-8 | `03-DATABASE-AND-MIGRATION-DESIGN.md` §11–§12 |
| W-01..W-07 | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4–§6 |
| A-01..A-23 | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §3.12 |
| S-01..S-22 | `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §2.4, `04-BACKEND-AND-API-SPECIFICATION.md` §11 |
| P-01..P-27 | `03-DATABASE-AND-MIGRATION-DESIGN.md` §9 |
| UAT-01..UAT-12 | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §4, `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` §12 |

---

## 18. Yang Tidak Diuji dan Alasannya

| Tidak diuji | Alasan |
|---|---|
| Load test 10.000 request/detik | Skala nyata jauh lebih kecil (puncak 10 req/detik, `03-DATABASE-AND-MIGRATION-DESIGN.md` §9.5) |
| Fuzz testing QR | Input dinormalisasi ketat (U-07..U-13); permukaan kecil |
| Property-based testing | Kompleksitas tidak sepadan untuk 6 status × 5 kondisi |
| Visual regression | Tidak ada tooling; ADR-008 menunda tooling frontend |
| E2E browser otomatis (Playwright/Cypress) | Dependency baru; UAT manual dianggap cukup |
| Test beban printer / tata letak cetak otomatis | Perlu perangkat fisik; diganti UAT-01..UAT-03 |
| Test kamera otomatis | Perlu perangkat fisik; A-07/A-13/A-14 hanya menguji logika debounce & lifecycle |
| Penetration test penuh | Di luar cakupan; S-01..S-22 menutup vektor yang diketahui |
| 2FA, enkripsi kolom, rotasi token, SSO, WAF | Tidak diminta (`04-BACKEND-AND-API-SPECIFICATION.md` §11.8) |
| Multi-tenant / sharding / read replica | Tidak ada dalam desain (`09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §7) |
| Backup restore penuh otomatis | Dilakukan bulanan manual (B-01..B-03, `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §11.3) |
| Data produksi | Tidak diakses; verifikasi hanya DB lokal (15 buku, 0 peminjaman) |

---

## 19. Yang Belum Diverifikasi

| # | Item | Status | Dampak |
|---|---|---|---|
| 1 | Suite `Integration` belum ada di `phpunit.xml` | **[GAP]** | `php artisan test --testsuite=Integration` gagal; seluruh I-* tidak bisa dijalankan |
| 2 | Koneksi `mysql_test` belum dikonfigurasi | **[GAP]** — gerbang G-3 | Test konkurensi tidak sah |
| 3 | Angka "Unit 55" di piramida sumber (arsip `19-TESTING-STRATEGY.md`) vs 39 ID aktual | **[GAP]** | Ambigu target cakupan; dokumen ini memakai 39 |
| 4 | 16 test Android (`A-08..A-23`) tidak ada di sumber | **[GAP]** | Perlu persetujuan cakupan |
| 5 | Tabrakan prefix `A-*` (temuan audit vs test Android) | **[PERLU KEPUTUSAN PEMILIK]** | Risiko salah rujuk |
| 6 | Apakah `Vitest` ditambahkan | **[PERLU KEPUTUSAN PEMILIK]** — ADR-008 *Deferred* | W-01..W-07 tidak bisa dijalankan; harus diganti UAT |
| 7 | Ketersediaan printer A4 laser + 3 merek HP | **[PERLU KEPUTUSAN PEMILIK]** — GAP-10, gerbang G-4 | UAT-01..UAT-03 tidak bisa dieksekusi |
| 8 | Akurasi `books.stock` produksi | **[PERLU KEPUTUSAN PEMILIK]** — GAP-06, gerbang G-1 | M-01..M-06 hasilnya tidak bisa dipercaya |
| 9 | Ambang "stabil" untuk cutover (jumlah hari, error rate) | **[PERLU KEPUTUSAN PEMILIK]** | C-2/C-3 `03-DATABASE-AND-MIGRATION-DESIGN.md` §12.3 belum angka final |
| 10 | Apakah `pcntl`/proses paralel tersedia di lingkungan test | **[GAP]** | K-01..K-10 butuh runner Linux/CI |
| 11 | Retensi foto (GAP-08) mempengaruhi uji storage | **[PERLU KEPUTUSAN PEMILIK]** | P-* storage & M-* foto belum bisa divalidasi |
| 12 | Perilaku `429` (rate limit) belum punya kode mesin di katalog | **[GAP]** | S-08 hanya memeriksa status + header |
| 13 | Apakah `VALIDATION_FAILED`/`INTERNAL_ERROR` masuk katalog 24 kode | **[PERLU KEPUTUSAN PEMILIK]** | F-06, F-07, F-19 memakai kode mana belum final |
| 14 | Semua angka performa | Estimasi desain, **bukan benchmark** | P-01..P-19 harus dikalibrasi ulang di hardware nyata |
| 15 | Tidak ada test yang benar-benar dijalankan | **ANALYSIS & DESIGN ONLY** | Seluruh dokumen ini adalah rencana, bukan bukti |

---

## Sumber yang Diserap

| Sumber | Bagian yang diserap |
|---|---|
| `19-TESTING-STRATEGY.md` | §1 kondisi aktual + konsekuensi sqlite; §2 piramida; §3 U-01..U-39; §4 I-01..I-30; §5 F-01..F-45; §6 M-01..M-09; §7 W-01..W-07; §8 A-01..A-07; §9 UAT-01..UAT-12; §10 DoD; §11 yang tidak diuji; §12 perintah |
| `22-DESIGN-REVIEW.md` | §1 15 checkpoint (dipakai sebagai peta area regresi); §8 gerbang G-1..G-5 (dipakai di §1.2, §13, §19) |
| `18-ERROR-HANDLING-AND-OBSERVABILITY.md` | §12 checklist implementasi → basis regression checklist §14; §4 konkurensi (C-1..C-7, retry 4×) → §11; §5 idempotensi → F-22; §7 audit → I-30 |
| `16-SECURITY-AND-ACCESS-CONTROL.md` | §2 SEC-01..SEC-12; §6.1 SEC-13; §10 checklist 15 item → §10.2; §5 QR bukan kredensial; §9 data pribadi |
| `20-OPERATIONAL-CONCERNS.md` | §3.3 uji pemulihan backup (B-01..B-03) → §18; §5.3 gerbang sebelum flag (G-01..G-06) → §13, §19 |
| `08-DATA-MIGRATION-STRATEGY.md` | §3 Tahap 8 (V-1..V-8) → §6.4; §4 matriks risiko → §6.2 data uji; §6 rollback → §6.5 |
| `17-PERFORMANCE-AND-SCALABILITY.md` | §10 monitoring → §12.4; §7.3 query per operasi → §12.1; §6 paginasi → §12.2; §7.1 beban → §12.3 |
| `03-DATABASE-AND-MIGRATION-DESIGN.md` | §11 tahap migrasi; §12 cutover & gerbang; §9 index & kinerja → P-* |
| `04-BACKEND-AND-API-SPECIFICATION.md` | §7.6 matriks error kanonik → harapan F-*; §7.7 rate limit → S-08; §12 struktur file → perintah |
| `05-APPLICATION-AND-DASHBOARD-UI-UX.md` | §3 Android (termasuk §3.12 test 1–12) → §8; §4–§6 web → §7 |
| `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` | §12 test yang harus ada → §5.3, §5.4, §3.5; §2 kondisi → U-26..U-31 |
| `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` | §2–§3 fase F0..F11 → §14.1; gerbang keluar per fase → DoD |
| `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` | §2.4 risiko keamanan residual → §10; §5 GAP-01..GAP-10 → §19; §6 ADR-001..ADR-012 → traceability |
| `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` | §2 requirement, §4 alur bisnis, §5 edge case → §13 UAT, §17 traceability |
| `05-BOOK-COPY-LIFECYCLE.md` | §2 transisi T-01..T-17; §3 kondisi CD-01..CD-06; §4 label LB-01..LB-04; §5 BL-01..BL-05; §9 titik konsistensi → §4 |
| `14-QR-AND-STICKER-SPECIFICATION.md` | §7.2 matriks reprint → I-29, F-33; §14 test → U-32..U-36 |
| `11-ANDROID-MOBILE-SPECIFICATION.md` | §11 test → A-01..A-07; §3.2/§3.3/§5/§6/§10 → A-08..A-23 |
| `21-ARCHITECTURE-DECISION-RECORDS.md` | ADR-008 (tooling test ditunda) → §7, §19; ADR-011 → I-26; ADR-012 → I-27 |
| Kode & konfigurasi aktual | `backend-laravel/phpunit.xml`; `tests/Feature` (4 file); `tests/Unit` (1 file); `web-staff-vite/package.json` (tanpa script `test`); `mobileandroid/app/src/test` & `androidTest` (2 file template) → §1.1 |
