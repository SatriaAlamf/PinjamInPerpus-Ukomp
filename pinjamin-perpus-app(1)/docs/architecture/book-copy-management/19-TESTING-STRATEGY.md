# 19 — TESTING STRATEGY

Status: **DESIGN ONLY.** Tidak ada test yang ditulis.

---

## 1. Kondisi Test Aktual

| Item | Nilai | Bukti |
|---|---|---|
| Framework | PHPUnit (via `phpunit.xml`) | `backend-laravel/phpunit.xml` |
| Feature test | 4 | `tests/Feature/` |
| Unit test | 1 | `tests/Unit/ExampleTest.php` |
| **Database test** | **sqlite `:memory:`** | `phpunit.xml`: `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:` |
| Test untuk sirkulasi | **tidak ada** | — |
| Test untuk denda | **tidak ada** | — |
| Web test | tidak ada | `web-staff-vite/package.json` tanpa script `test` |
| Android test | tidak ada file test terdeteksi | `mobileandroid/app/src/test` tidak ada |

### 1.1 Konsekuensi kritis

> **`sqlite :memory:` tidak cocok untuk menguji fitur ini.**

| Fitur yang diuji | Perilaku SQLite | Akibat |
|---|---|---|
| `lockForUpdate()` | No-op (diabaikan) | Test konkurensi **selalu lolos** padahal bug nyata |
| `ENUM` kolom | Jadi `varchar` + CHECK | Tidak menguji enum asli MySQL |
| `SUM(bool)` | Berbeda tipe hasil | Query agregat bisa beda |
| Deadlock (1213) | Tidak ada | Retry tidak teruji |
| `JSON` kolom | TEXT | Cast JSON tidak teruji |
| `TIMESTAMP` presisi | Beda | Perbandingan waktu bisa meleset |

**Rekomendasi:** tambahkan koneksi test MySQL terpisah.

```xml
<!-- phpunit.xml -->
<env name="DB_CONNECTION" value="mysql_test"/>
<env name="DB_DATABASE" value="pinjaminperpus_test"/>
```

Dan pertahankan sqlite hanya untuk test yang tidak menyentuh DB.

---

## 2. Piramida Test

```
        ┌──────────────────────┐
        │   Manual / UAT (12)  │  QR cetak, kamera, alur fisik
        ├──────────────────────┤
        │  Feature / API (45)  │  endpoint + DB nyata
        ├──────────────────────┤
        │  Integration (30)    │  service + transaksi + lock
        ├──────────────────────┤
        │      Unit (55)       │  generator, normalisasi, enum, form
        └──────────────────────┘
```

| Level | Jumlah target | Waktu jalan |
|---|---|---|
| Unit | 55 | < 3 detik |
| Integration | 30 | < 25 detik |
| Feature | 45 | < 60 detik |
| Manual | 12 | 1 hari |

---

## 3. Test Unit (tanpa DB)

### 3.1 `CopyCodeGenerator`

| # | Test | Harapan |
|---|---|---|
| U-01 | Generate untuk book 7, eksemplar ke-3 | `PIP-EX-0007-0003` |
| U-02 | Book id > 9999 | tidak crash, format tetap 4 digit (atau error eksplisit) |
| U-03 | Eksemplar ke-10000 | error eksplisit, bukan `PIP-EX-0007-10000` |
| U-04 | Padding nol | `0001` bukan `1` |
| U-05 | Tabrakan kode → retry | 5 percobaan lalu exception |
| U-06 | ULID dihasilkan terpisah & unik | 26 karakter |

### 3.2 `normalizeCopyCode`

| # | Input | Harapan |
|---|---|---|
| U-07 | `pip ex 0007 0003` | `PIP-EX-0007-0003` |
| U-08 | `PIPEX00070003` | `PIP-EX-0007-0003` |
| U-09 | `PIP-EX-0007-OOO3` | `PIP-EX-0007-0003` |
| U-10 | `  PIP-EX-0007-0003  ` | trim benar |
| U-11 | `ABC` | dikembalikan apa adanya |
| U-12 | string kosong | dikembalikan apa adanya |
| U-13 | `PIP-EX-0007-0003-EXTRA` | tidak cocok → apa adanya |

### 3.3 `QrResolverService` (parsing)

| # | Input | Harapan |
|---|---|---|
| U-14 | `{"t":"copy","v":1,"c":"PIP-EX-0007-0003"}` | tipe `copy` |
| U-15 | `{"type":"book","id":7,...}` | tipe `book` + warning `legacy_qr_format` |
| U-16 | `{"type":"member","id":3,"password":"x"}` | tipe `member` + warning `legacy_member_qr_contains_password` |
| U-17 | `https://host/c/PIP-EX-0007-0003` | tipe `copy` |
| U-18 | JSON rusak `{oops` | tipe `unknown` |
| U-19 | `PIP-EX-0007-0003` | tipe `copy` |

### 3.4 Enum & status

| # | Test | Harapan |
|---|---|---|
| U-20 | Semua nilai `CopyCirculationStatus` ada di DB enum | konsisten |
| U-21 | Semua nilai `CopyCondition` ada di DB enum | konsisten |
| U-22 | `InvalidTransition` untuk `on_loan → reserved` | exception |
| U-23 | `InvalidTransition` untuk `retired → *` | exception |
| U-24 | `BorrowingStatus.from("waiting_return")` (Android) | `WAITING_RETURN` |
| U-25 | `BorrowingStatus.from("xyz")` (Android) | `UNKNOWN` |

### 3.5 Perhitungan kondisi

| # | Input | Harapan |
|---|---|---|
| U-26 | sampul=baik, halaman=lengkap, lengkap, normal | `excellent` |
| U-27 | sampul=lecet, halaman=lengkap | `good` |
| U-28 | sampul=sobek | `poor` |
| U-29 | halaman=hilang | `poor` |
| U-30 | sampul=hilang | `damaged` |
| U-31 | hasil terburuk menang (2 item buruk) | yang terburuk |

### 3.6 Layout label

| # | Test | Harapan |
|---|---|---|
| U-32 | 10 label | 1 halaman |
| U-33 | 11 label | 2 halaman |
| U-34 | 0 label | 0 halaman |
| U-35 | Grid 8×5 = 2 kolom × 5 baris | benar |
| U-36 | Grid 7×4 = 2 kolom × 6 baris | benar |

### 3.7 Prioritas harga

| # | Kondisi | Harapan |
|---|---|---|
| U-37 | `copy.replacement_price = 90000`, `book = 85000` | 90000 |
| U-38 | `copy = null`, `book = 85000` | 85000 |
| U-39 | keduanya null, setting `fine_lost = 100000` | 100000 |

---

## 4. Test Integration (DB nyata, MySQL)

### 4.1 Transisi status

| # | Test | Harapan |
|---|---|---|
| I-01 | `available → reserved` | status berubah, 1 event `reserved` |
| I-02 | `reserved → on_loan` | status berubah, event `checked_out` |
| I-03 | `on_loan → available` | event `returned` |
| I-04 | `on_loan → maintenance` | event `returned` + `maintenance_opened` |
| I-05 | `available → retired` (admin) | event `retired` + `books.stock` −1 |
| I-06 | `retired → available` | **exception** `INVALID_TRANSITION` |
| I-07 | `on_loan → retired` | **exception** |
| I-08 | `pending_label → available` | **exception** (label belum applied) |
| I-09 | `lost → on_loan` | **exception** |

### 4.2 Konkurensi (butuh MySQL + proses paralel)

| # | Test | Harapan |
|---|---|---|
| I-10 | Dua proses reserve eksemplar terakhir | satu sukses, satu `COPY_NOT_AVAILABLE` |
| I-11 | Dua proses checkout eksemplar sama | satu sukses, satu 409 |
| I-12 | Checkout multi-item, item ke-2 gagal | **nol** perubahan di DB |
| I-13 | Scheduler expire bersamaan dengan checkout | satu menang, tidak ada double state |
| I-14 | Deadlock disimulasikan | retry berhasil (maks 4 percobaan: langsung, 50, 150, 400 ms) |
| I-25 | `Book::available_stock` setelah ada eksemplar `maintenance`/`lost`/`pending_label` | hanya menghitung `circulation_status = available` |
| I-26 | `book_condition = lost` (legacy) pada `POST /api/borrowings/{id}/return` | `outcome = lost`, `condition_in = NULL`, copy `lost`, fine `lost` |
| I-27 | `INSERT` dua `borrowings` aktif untuk `book_copy_id` sama | gagal 1062 → `409 COPY_ALREADY_ON_LOAN` |
| I-28 | `reserved → maintenance` langsung | **exception** (harus lewat `available`) |
| I-29 | `POST /labels/reprint` pada eksemplar `applied` | `label_status` tetap `applied`, event `label_reprinted` |

> I-10..I-13 **wajib** MySQL. Di sqlite semuanya akan lolos palsu.

### 4.3 Cache stok

| # | Test | Harapan |
|---|---|---|
| I-15 | Buat eksemplar | `books.stock` +1 |
| I-16 | Retire eksemplar | `books.stock` −1 |
| I-17 | Eksemplar `lost` | `books.stock` tidak berubah |
| I-18 | Bulk 10 eksemplar | `stock` +10, 1 update |
| I-19 | Hapus eksemplar tanpa histori | `stock` −1 |
| I-20 | Rekonsiliasi setelah manipulasi manual | selisih 0 |

### 4.4 Event & audit

| # | Test | Harapan |
|---|---|---|
| I-21 | Setiap transisi menghasilkan tepat 1 event | count benar |
| I-22 | Event tidak bisa di-update | tidak ada route; model `$timestamps = false` |
| I-23 | Turun 2 tingkat tanpa foto | `PHOTOS_REQUIRED` |
| I-24 | Retire tanpa alasan | `REASON_REQUIRED` |
| I-30 | Audit log tercatat untuk retire | 1 baris |

---

## 5. Test Feature (API)

### 5.1 Eksemplar

| # | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-01 | `GET /staff/book-copies` | tanpa token | 401 |
| F-02 | `GET /staff/book-copies` | token member | 403 |
| F-03 | `GET /staff/book-copies` | token staff | 200 + paginasi |
| F-04 | `GET /staff/book-copies?circulation_status=available` | filter | hanya available |
| F-05 | `POST /staff/book-copies` | quantity 3 | 3 baris, 3 kode |
| F-06 | `POST /staff/book-copies` | book tidak ada | 422 |
| F-07 | `POST /staff/book-copies/bulk` | quantity 501 | 422 |
| F-08 | `PUT .../condition` | turun 1 tingkat tanpa foto | 200 |
| F-09 | `PUT .../condition` | turun 2 tingkat tanpa foto | 422 |
| F-10 | `POST .../retire` | token petugas | 403 |
| F-11 | `POST .../retire` | token admin | 200 |
| F-12 | `DELETE .../{id}` | punya histori | 409 `COPY_HAS_HISTORY` |

### 5.2 Sirkulasi

| # | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-13 | `POST /staff/scan/checkout` | 1 eksemplar valid | 201, borrowing aktif |
| F-14 | `POST /staff/scan/checkout` | eksemplar on_loan | 409 |
| F-15 | `POST /staff/scan/checkout` | 3 eksemplar, 1 gagal | 409, nol tersimpan |
| F-16 | `POST /staff/scan/checkout` | member ada tunggakan | 403 |
| F-17 | `POST /staff/scan/checkout` | kuota habis | 422 |
| F-18 | `POST /staff/scan/checkout` | judul duplikat | 422 `DUPLICATE_TITLE` |
| F-19 | `POST /staff/scan/checkin` | tanpa `condition_in` | 422 |
| F-20 | `POST /staff/scan/checkin` | kondisi `damaged` | eksemplar `maintenance`, tidak ada denda otomatis |
| F-21 | `POST /staff/scan/checkin` | kondisi `lost` | eksemplar `lost`, `fine_case` tipe lost |
| F-22 | `POST /staff/scan/checkin` | diulang 2× | 200 idempoten, tidak ada denda ganda |
| F-23 | `GET /staff/scan/resolve?code=...` | payload lama `type=book` | resolved `book` + warning |
| F-24 | `GET /staff/scan/resolve?code=...` | kode tidak ada | 404 |

### 5.3 Inspeksi

| # | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-25 | `POST /staff/inspections` | token petugas | 403 |
| F-26 | `POST /staff/inspections` | token admin | 201 |
| F-27 | `POST .../scan` | scan ganda | 1 baris (upsert) |
| F-28 | `POST .../scan` | sesi belum dimulai | 409 |
| F-29 | `POST .../complete` | ada yang belum discan | status `completed_with_gaps` |
| F-30 | `POST .../complete` | semua discan | status `completed` |
| F-31 | `POST .../complete` | eksemplar `on_loan` tidak ditemukan | status eksemplar **tidak** berubah |

### 5.4 Label & maintenance

| # | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-32 | `GET /staff/labels/batch` | 10 eksemplar | 10 label, 1 halaman |
| F-33 | `POST /staff/labels/reprint` | cetak ulang | `copy_code` sama |
| F-34 | `POST /staff/maintenance` | buka kasus | eksemplar → `maintenance` |
| F-35 | `POST /staff/maintenance/{id}/close` | selesai | eksemplar → `available` |
| F-36 | `POST /staff/maintenance/{id}/close` | action retire oleh petugas | 403 |

### 5.5 Kompatibilitas

| # | Endpoint | Skenario | Harapan |
|---|---|---|---|
| F-37 | `GET /books` | klien lama | `stock`, `available_stock`, `borrowed_count` masih ada |
| F-38 | `POST /books` | tanpa ISBN | 201 |
| F-39 | `POST /books` | ISBN duplikat | 201 (tidak lagi unik) |
| F-40 | `GET /books/{id}/qr-code` | tanpa `copy_id` | payload lama |
| F-41 | `GET /books/{id}/qr-code?copy_id=12` | dengan `copy_id` | payload eksemplar |
| F-42 | `GET /mobile/catalog/{id}` | member | ada `available_copies`, **tanpa** `copy_code` |
| F-43 | `POST /borrowings` | tanpa `book_copy_id` | memilih eksemplar otomatis |
| F-44 | `POST /borrowings/{id}/return` | `book_condition=lost` | eksemplar `lost`, **tidak** ada `decrement` manual |
| F-45 | `POST /borrowings/scan-return` | QR milik member lain | 409 |

---

## 6. Test Migrasi

| # | Test | Harapan |
|---|---|---|
| M-01 | Backfill dari `stock = 5` | 5 eksemplar dibuat |
| M-02 | Backfill diulang | tetap 5 (idempoten) |
| M-03 | Backfill dengan `stock = 0` | 0 eksemplar |
| M-04 | Backfill dengan 2 pinjaman aktif, `stock = 1` | 2 eksemplar |
| M-05 | Semua hasil backfill `label_status = pending` | benar |
| M-06 | Rekonsiliasi stok setelah backfill | selisih 0 |
| M-07 | Rollback backfill | tabel kosong, `books.stock` utuh |
| M-08 | Peminjaman aktif mendapat `book_copy_id` | tidak null |
| M-09 | Peminjaman `returned` tetap `book_copy_id = NULL` | benar |

---

## 7. Test Frontend (Web)

Tidak ada framework test terpasang. Rekomendasi **minimum**:

| # | Test | Alat |
|---|---|---|
| W-01 | `CopyStatusBadge` memetakan 7 status | Vitest + @vue/test-utils |
| W-02 | `CopyConditionBadge` memetakan 5 kondisi | idem |
| W-03 | `ConditionForm` menghasilkan `condition` dari kombinasi | idem |
| W-04 | `ConditionForm` memicu `escalate` saat `poor`/`damaged` | idem |
| W-05 | `useQrScanner` debounce menolak duplikat < 1200 ms | idem |
| W-06 | `LabelGrid` 10 label = 1 halaman | idem |
| W-07 | Router guard menolak `petugas` ke `/users` | idem |

> Menambah Vitest = **dependency baru** (`vitest`, `@vue/test-utils`, `happy-dom`). Ini keputusan terpisah (ADR-008). Bila ditolak, minimal lakukan **UAT manual** untuk W-03..W-06 karena itu logika yang paling mudah salah.

---

## 8. Test Android

| # | Test | Jenis |
|---|---|---|
| A-01 | `ScanMode` tidak punya `LOGIN` | unit |
| A-02 | `processQrCode` dengan `type=copy` di mode BORROW → error | unit |
| A-03 | `processQrCode` dengan payload lama → sukses | unit |
| A-04 | `BorrowingStatus.from()` semua nilai | unit |
| A-05 | `displayAvailable` fallback | unit |
| A-06 | QR kartu member tanpa `password` | unit |
| A-07 | Scan ganda diabaikan | instrumented |

---

## 9. Test Manual / UAT

Wajib karena menyentuh fisik dan perangkat.

| # | Skenario | Kriteria lulus |
|---|---|---|
| UAT-01 | Cetak 10 label di A4 | Semua QR terbaca |
| UAT-02 | Tempel stiker, scan dengan 3 merek HP | Terbaca < 2 detik |
| UAT-03 | Scan dengan stiker lecet 30% | Masih terbaca |
| UAT-04 | Pinjam 3 buku sekaligus di meja | Satu transaksi, semua tercatat |
| UAT-05 | Kembalikan buku dengan kondisi buruk | Form eskalasi muncul, denda manual |
| UAT-06 | Stock opname 50 eksemplar | Progres akurat, eksemplar dipinjam tidak dianggap hilang |
| UAT-07 | Dua staff scan bersamaan | Tidak ada double loan |
| UAT-08 | Matikan jaringan saat scan | Error jelas, tidak ada data setengah |
| UAT-09 | Cetak ulang label | Kode sama, riwayat tercatat |
| UAT-10 | Retire eksemplar | Tidak bisa dipinjam lagi |
| UAT-11 | Mobile versi lama tetap jalan | Katalog & pinjam normal |
| UAT-12 | Member lama dengan kartu berpassword | Login manual tetap bisa; QR tidak lagi login |

---

## 10. Definition of Done per Fitur

| Fitur | Test wajib |
|---|---|
| Model + migration | unit enum + integrasi cache |
| `BookCopyService` | integrasi semua transisi + konkurensi |
| Endpoint eksemplar | feature F-01..F-12 |
| Scan center | feature F-13..F-24 + UAT-01..UAT-08 |
| Inspeksi | feature F-25..F-31 + UAT-06 |
| Maintenance | feature F-34..F-36 |
| Label | unit U-32..U-36 + feature F-32..F-33 + UAT-01..UAT-03 |
| Migrasi | M-01..M-09 |
| Kompatibilitas | F-37..F-45 + UAT-11..UAT-12 |

---

## 11. Yang Tidak Diuji (dan alasannya)

| Tidak diuji | Alasan |
|---|---|
| Load test 10.000 request/detik | Skala nyata jauh lebih kecil |
| Fuzz testing QR | Input dinormalisasi ketat |
| Property-based testing | Kompleksitas tidak sepadan |
| Visual regression | Tidak ada tooling |
| E2E browser (Playwright/Cypress) | Dependency baru; UAT manual cukup |

---

## 12. Perintah yang Diharapkan

```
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
