# 08 — IMPLEMENTATION ROADMAP & FILE BLUEPRINT

> Bagian dari blueprint konsolidasi. **ANALYSIS & DESIGN ONLY** — tidak ada file kode yang dibuat, diubah, atau dihapus.

Dokumen ini adalah peta eksekusi: urutan fase F0–F11, file konkret yang disentuh tiap fase, migration, route, command, gerbang keluar, rollback, dan operasional pasca-rilis. Semua path relatif terhadap root repo `pinjamin-perpus-app(1)`. Path yang belum ada ditandai **[BARU]**.

---

## 1. Prinsip Eksekusi

| # | Prinsip | Konsekuensi |
|---|---|---|
| P-1 | **Urutan wajib F0 → F11.** Tidak boleh melompat. | F2 tidak boleh dimulai sebelum F0 lulus; F5 tidak boleh aktif sebelum F4 terverifikasi. |
| P-2 | **F0 mendahului segalanya.** Empat bug penghalang (C-06, C-07, C-10, SEC-01) menutupi bug baru selama pengujian. | Gerbang G-2 di `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §10 belum lulus bila F0 belum selesai. |
| P-3 | **Expand → backfill → dual-write → verify → contract.** | Skema aditif dulu (F1), backfill (F4), fitur (F5), pembersihan terakhir (F11). |
| P-4 | **Tidak ada rilis yang memutus layanan.** | Semua kolom baru nullable; `books.stock` tetap ada sampai F11 selesai. |
| P-5 | **Satu sumber kebenaran status = `book_copies`.** | Semua transisi lewat `BookCopyService`; tidak ada `update(['circulation_status'=>...])` di controller. |
| P-6 | **Kontrak API lama tidak berubah bentuk.** | Hanya penambahan field; `stock`, `available_stock`, `borrowed_count` tetap ada dengan nama sama. |
| P-7 | **Feature flag di `settings`, bukan `.env`.** | `Setting::getBool('book_copy_enabled')`, default `false`, bisa dimatikan tanpa deploy. |
| P-8 | **Setiap fase punya rollback sendiri.** | Rollback cepat selalu langkah pertama: matikan flag. |
| P-9 | **Klien mobile tidak bisa dipaksa rollback.** | Field baru wajib nullable + fallback; mobile tidak boleh bergantung pada field yang bisa hilang. |
| P-10 | **Dilarang menambah dependency tanpa ADR.** | `07-TESTING-AND-QUALITY-ASSURANCE.md` §7 mencatat Vitest sebagai keputusan terpisah (ADR-008). |

**Larangan melompat fase — contoh konkret:**

- Menjalankan F5 sebelum F4 → endpoint eksemplar melayani data yang belum di-backfill; `available_stock` salah; laporan kacau.
- Menjalankan F11 sebelum F5 stabil → `available_stock` kehilangan sumber angka; katalog menampilkan 0.
- Menjalankan F2 tanpa F0 → bug C-07 (500 pada `GET /api/borrowings/{id}`) dan C-06 (tulis kolom hantu) muncul saat pengujian integrasi eksemplar dan disalahartikan sebagai bug fitur baru.

**Feature flag selama fase:**

| Fase | `book_copy_enabled` | Alasan |
|---|---|---|
| F0 | tidak relevan (belum ada) | Perbaikan bug murni |
| F1 | `false` | Tabel ada, belum dipakai |
| F2 | `false` | Accessor sudah baru, tapi belum ada data eksemplar → semua `available_stock = 0`. **Jangan rilis F2 ke produksi sebelum F4.** F2 diuji di staging. |
| F3 | `false` | Service belum diekspos |
| F4 | `false` | Backfill berjalan; perilaku baca masih lama |
| F5 | `true` untuk staff internal | Endpoint baru aktif |
| F6–F9 | `true` | Web memakai fitur |
| F10 | `true` | Mobile hanya membaca field aditif |
| F11 | `true` (menetap) | Logika stok lama dihapus |

> **Penting:** F2 mengubah arti `available_stock`. Bila F2 dirilis ke produksi sebelum F4 selesai, seluruh katalog akan tampak habis. F2 dan F4 harus masuk **satu jendela rilis** (R2), dengan flag masih `false` untuk endpoint baru.

---

## 2. Ringkasan 12 Fase

| Fase | Isi | Dokumen acuan | Dependensi | Gerbang keluar | Estimasi [ASUMSI] |
|---|---|---|---|---|---|
| **F0** | Perbaikan bug penghalang C-06, C-07, C-10, SEC-01 | `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` §7/§8, `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` | tidak ada | Bug hilang, tidak ada fitur baru, regression test C-07 lulus | 0,5–1 hari |
| **F1** | Skema: 7 tabel baru + kolom nullable + seed lokasi + flag | `03-DATABASE-AND-MIGRATION-DESIGN.md` §11 | F0 | `migrate` jalan, `migrate:rollback` teruji, test DB MySQL siap | 0,5–1 hari |
| **F2** | Model, enum, observer, cache stok, **rewrite accessor `Book`** | `04-BACKEND-AND-API-SPECIFICATION.md` §12 | F1 | I-15..I-20 + I-25 lulus | 2–3 hari |
| **F3** | `BookCopyService` + seluruh transisi | `04-BACKEND-AND-API-SPECIFICATION.md` §3, `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` §2 | F2 | I-01..I-09 lulus | 4–5 hari |
| **F4** | Backfill + rekonsiliasi + verifikasi | `03-DATABASE-AND-MIGRATION-DESIGN.md` §11 | F3 | V-1..V-8 lulus, M-01..M-09 lulus | 1 hari + waktu data |
| **F5** | API eksemplar + scan + laporan | `04-BACKEND-AND-API-SPECIFICATION.md` §12 | F4 | F-01..F-24, F-37..F-45 lulus | 5–7 hari |
| **F6** | Web: daftar, detail, scan center | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4 | F5 | UAT-04, UAT-07 lulus | 4–6 hari |
| **F7** | Label & cetak | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4 | F5 | UAT-01..UAT-03 lulus | 2–3 hari |
| **F8** | Inspeksi | `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` | F5 | UAT-06 lulus | 3–4 hari |
| **F9** | Maintenance | `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` | F5 | F-34..F-36 lulus | 2–3 hari |
| **F10** | Mobile | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §4 | F5 | A-01..A-07 lulus | 2–3 hari |
| **F11** | Pembersihan logika stok lama | `03-DATABASE-AND-MIGRATION-DESIGN.md` §11 | F5–F10 stabil 1–2 rilis | Semua test lulus | 1–2 hari |

**Total estimasi:** 27–40 hari kerja developer backend + 8–12 hari frontend + 2–3 hari Android. Lihat §14.

---

## 3. Detail per Fase

### F0 — Perbaikan Bug Penghalang

**Tujuan.** Menghilangkan empat bug yang akan menutupi bug baru selama pengujian fitur eksemplar. Tidak ada fitur baru, tidak ada skema. Rujukan temuan: `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` §7 (C-06, C-07, C-10) dan §8 (SEC-01).

**Prasyarat/Dependensi.** Tidak ada. Gerbang G-2 di `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §10 mensyaratkan fase ini selesai sebelum F1.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php` | **C-06:** hapus key `'book_condition_borrow' => $request->get('book_condition', 'good')` pada `store()` (baris 223). Kolom ini tidak ada di DB dan tidak fillable — penulisan saat ini gagal senyap atau memicu error. **C-07:** hapus `'returnedTo:id,name'` dari eager load `show()` (baris 197); relasi tidak ada sehingga `GET /api/borrowings/{id}` berpotensi 500. |
| `web-staff-vite/src/views/MembersView.vue` | **SEC-01:** hapus `password` dari payload QR kartu anggota dan dari generator PNG (baris 217-226, 536). Payload baru: `{ type: "member", v: 2, id, member_id, name }` — tanpa `email`, tanpa `password`. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/scanner/QRScannerScreen.kt` | **C-10:** hapus nilai `LOGIN` dari `enum class ScanMode` (baris 28-32), hapus `LoginDataContent`, hapus label `"Login QR Code"` (baris 66) dan hint terkait (baris 172). |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/viewmodel/QrScannerViewModel.kt` | **C-10:** hapus `handleLoginScan()` (baris 100-127), `pendingLoginEmail`, `pendingLoginPassword` (baris 57-58), `ScanResultState.LoginData`, `clearLoginSuccess()`. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/profile/ProfileScreen.kt` | Verifikasi saja (baris 494-499 sudah tanpa `password`). Tidak ada perubahan bila sudah benar. |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/tests/Feature/BorrowingDetailTest.php` **[BARU]** | Regression test C-07: `GET /api/borrowings/{id}` mengembalikan 200 dan tidak memuat relasi hantu. |
| `mobileandroid/app/src/test/java/com/pinjaminperpus/mobile_android/ScanModeTest.kt` **[BARU]** | Assert `ScanMode.entries` tidak memuat `LOGIN` (test A-01). |

**Route/migration/command.** Tidak ada route baru, tidak ada migration, tidak ada command. Hanya penghapusan.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| `returnedTo` ternyata dipakai klien web | Kolom hilang dari respons | Cek `web-staff-vite/src/services/borrowingService.ts`; field ini tidak ada di UI |
| Menghapus `book_condition_borrow` mengubah perilaku | Data kondisi tidak tercatat | Kolomnya memang tidak ada; tidak ada data yang hilang |
| QR member lama masih berisi `password` | Kartu lama tetap membawa kredensial | Resolver baru (F5) mengabaikan `password` + peringatan `legacy_member_qr_contains_password`; cetak ulang kartu |
| Pengguna mobile memakai `ScanMode.LOGIN` | Fitur hilang | Fitur ini **sudah tidak berfungsi** (QR mobile tidak memuat password); tidak ada regresi nyata |

**Acceptance criteria.**

1. `grep -r "book_condition_borrow" backend-laravel/app` → 0 hasil.
2. `grep -r "returnedTo" backend-laravel/app` → 0 hasil.
3. `grep -rn "LOGIN" mobileandroid/.../scanner/QRScannerScreen.kt` → 0 hasil.
4. `grep -n "password" web-staff-vite/src/views/MembersView.vue` → 0 hasil pada blok QR.
5. `GET /api/borrowings/{id}` mengembalikan 200 untuk peminjaman yang ada.

**Definition of Done.** Empat bug tertutup, regression test C-07 lulus, tidak ada file migration/config/dependency berubah, `git diff` hanya menyentuh 4 file kode + 2 file test.

**Rollback.** `git revert` commit F0. Tidak ada perubahan data atau skema, sehingga rollback aman kapan pun. Bila QR kartu sudah dicetak ulang tanpa password, rollback kode **tidak** mengembalikan password ke kartu — dan itu memang tujuannya.

---

### F1 — Skema

**Tujuan.** Menambah 7 tabel baru, kolom nullable pada 3 tabel existing, seed lokasi default, dan flag fitur. Belum ada kode yang membacanya.

**Prasyarat/Dependensi.** F0 lulus. Backup penuh database wajib ada (`mysqldump --single-transaction --routines --triggers`). Keputusan GAP-06 boleh belum ada — F1 tidak bergantung padanya.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `backend-laravel/database/seeders/DatabaseSeeder.php` | Tambah pemanggilan `LocationSeeder::class`. |
| `backend-laravel/database/seeders/SettingSeeder.php` | Tambah `book_copy_enabled = false` dan `copy_photo_retention_days = 1095`. |
| `backend-laravel/phpunit.xml` | Tambah koneksi test MySQL untuk suite `Integration` (gerbang G-3). `sqlite :memory:` membuat `lockForUpdate()` no-op sehingga test konkurensi lolos palsu. |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/database/migrations/2026_11_16_000001_create_locations_table.php` **[BARU]** | Tabel `locations` (kode, nama, lantai, zona, `is_active`, parent). |
| `backend-laravel/database/migrations/2026_11_16_000002_create_book_copies_table.php` **[BARU]** | Tabel `book_copies`: `ulid`, `copy_code` unik, 3 dimensi status, `reserved_until`, harga, flag investigasi, `retired_at`, `created_by`. |
| `backend-laravel/database/migrations/2026_11_16_000003_create_book_copy_events_table.php` **[BARU]** | Tabel append-only `book_copy_events` (`event_type VARCHAR(40)`, `from_status`, `to_status`, `reason`, `metadata JSON`, `created_at`). |
| `backend-laravel/database/migrations/2026_11_16_000004_create_inspection_tables.php` **[BARU]** | `inspection_sessions` + `copy_inspections` (termasuk `photos JSON NULL` dan `updated_at` — koreksi HI-5). |
| `backend-laravel/database/migrations/2026_11_16_000005_create_copy_maintenance_table.php` **[BARU]** | `copy_maintenance` dengan status, PIC, biaya, foto sebelum/sesudah. |
| `backend-laravel/database/migrations/2026_11_16_000006_create_audit_logs_table.php` **[BARU]** | `audit_logs` tanpa `updated_at`. |
| `backend-laravel/database/migrations/2026_11_16_000007_alter_books_for_copies.php` **[BARU]** | `isbn` → nullable, drop unique, tambah index; `edition`, `internal_ref`. |
| `backend-laravel/database/migrations/2026_11_16_000008_alter_borrowings_for_copies.php` **[BARU]** | `book_copy_id`, `loan_batch_id`, `condition_out`, `condition_in` (nullable semua). |
| `backend-laravel/database/migrations/2026_11_16_000009_alter_fine_cases_for_copies.php` **[BARU]** | `fine_cases.book_copy_id` nullable. |
| `backend-laravel/database/migrations/2026_11_16_000010_add_active_copy_id_to_borrowings.php` **[BARU]** | Generated column `active_copy_id` + `UNIQUE KEY uq_borrowings_active_copy` (ADR-012, koreksi CR-2). |
| `backend-laravel/database/migrations/2026_11_16_000011_alter_borrowings_fk_restrict.php` **[BARU]** | FK `member_id` dan `book_id` dari `CASCADE` → `RESTRICT` (koreksi HI-6). |
| `backend-laravel/database/seeders/LocationSeeder.php` **[BARU]** | Seed `('UNASSIGNED', 'Belum Ditentukan', TRUE)` — **bukan** kode rak karangan (GAP-07). |

**Route/migration/command.** 11 migration + 1 seeder. Tidak ada route, tidak ada command.

**Catatan urutan.** `03-DATABASE-AND-MIGRATION-DESIGN.md` §11 menomori migration 1–6 (7 tabel), 7–9 (kolom), 10 (seed opsional). Seed lokasi dieksekusi sebagai seeder pada rilis R1, bukan sebagai migration — isinya sama, tapi lebih mudah di-rollback. [CATATAN] Rujukan lama "migration 1–6 dan 10" pada strategi migrasi Tahap 1 tidak berlaku untuk nomor 10 (seed); yang dijalankan pada Tahap 1 hanya enam migration tabel.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| `ALTER TABLE` mengunci tabel | Downtime | MySQL 8 online DDL; data kecil (< 10.000 baris) |
| `DROP UNIQUE` pada `books.isbn` | Duplikat ISBN masuk | Disengaja (C-01); validasi aplikasi tetap ada |
| Generated column `active_copy_id` tidak didukung versi MySQL lama | Migration gagal | Prasyarat: MySQL ≥ 5.7.6 / 8.x; verifikasi `SELECT VERSION()` |
| FK `RESTRICT` memblokir hapus member | Alur hapus member gagal | Nonaktifkan lewat `members.is_active = false` (sudah ada) |
| `copy_inspections.updated_at` di-upsert | Bila lupa, upsert error | DDL memuat `updated_at` sejak awal |

**Acceptance criteria.** `php artisan migrate` sukses di DB kosong dan DB berisi; `php artisan migrate:rollback --step=11` sukses; `SHOW CREATE TABLE book_copies` memuat `uq_book_copies_code`; `SHOW INDEX FROM borrowings` memuat `uq_borrowings_active_copy`; `SELECT * FROM settings WHERE key='book_copy_enabled'` → `false`.

**Definition of Done.** Migration jalan dua arah, seeder idempoten, test DB MySQL tersedia, tidak ada kode aplikasi yang membaca tabel baru.

**Rollback.** `php artisan migrate:rollback --step=11` — aman karena belum ada penulisan. Bila sudah ada data (tidak mungkin di F1), drop tabel berarti kehilangan data → restore backup.

---

### F2 — Model, Enum, Observer, Cache Stok, Rewrite Accessor `Book`

**Tujuan.** Menyediakan representasi Eloquent + enum + observer, dan **mengubah arti `available_stock`/`borrowed_count` agar membaca `book_copies`** (koreksi CR-3). Ini pekerjaan wajib F2, bukan Tahap 9.

**Prasyarat/Dependensi.** F1 lulus. Test DB MySQL (G-3) aktif.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `backend-laravel/app/Models/Book.php` | Tambah relasi `copies(): hasMany(BookCopy::class)`. **Rewrite** `getBorrowedCountAttribute()`: dari `borrowings()->whereIn('status',['active','overdue','pending'])->count()` menjadi `copies()->whereIn('circulation_status',['on_loan','reserved'])->count()`. **Rewrite** `getAvailableStockAttribute()`: dari `max(0, stock - borrowed_count)` menjadi `copies()->where('circulation_status','available')->count()`. **Rewrite** `scopeAvailable()`: dari `whereRaw('stock > (SELECT COUNT(*) ...)')` menjadi `whereHas('copies', fn ($q) => $q->where('circulation_status','available'))`. Tambah `recalculateStock(): void` yang menulis `stock = COUNT(copies WHERE circulation_status != 'retired')`. |
| `backend-laravel/app/Models/Borrowing.php` | Tambah `bookCopy(): belongsTo(BookCopy::class)`; tambah cast `condition_out`/`condition_in`; tambah `scopeActive()` untuk `pending,active,waiting_return,overdue`. |
| `backend-laravel/app/Models/FineCase.php` | Tambah `bookCopy(): belongsTo(BookCopy::class)`. |
| `backend-laravel/app/Observers/BorrowingObserver.php` | Verifikasi baris 24 (`available_stock > 0`) — setelah accessor berubah, guard otomatis benar. Bila observer juga menulis `stock`, hapus (cache dipelihara `BookCopyObserver`). |
| `backend-laravel/app/Providers/AppServiceProvider.php` | Daftarkan `BookCopy::observe(BookCopyObserver::class)` di `boot()`. |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/app/Models/BookCopy.php` **[BARU]** | Fillable, cast, relasi (`book`, `location`, `reservedForMember`, `events`, `borrowings`, `activeBorrowing`, `inspections`, `maintenances`, `creator`), scope (`available`, `onLoan`, `lendable`, `forBook`, `notRetired`, `needsInvestigation`), accessor (`is_lendable`, `is_terminal`, `effective_replacement_price`). |
| `backend-laravel/app/Models/BookCopyEvent.php` **[BARU]** | `$timestamps = false`; `created_at` diisi manual; tanpa `updated_at`. |
| `backend-laravel/app/Models/Location.php` **[BARU]** | `parent()`, `children()`, `copies()`. |
| `backend-laravel/app/Models/InspectionSession.php` **[BARU]** | `inspections()`, `assignee()`, `creator()`, `scopeCategory()`, `scopeLocation()`. |
| `backend-laravel/app/Models/CopyInspection.php` **[BARU]** | `session()`, `copy()`, `locationObserved()`, `inspector()`; cast `photos` array. |
| `backend-laravel/app/Models/CopyMaintenance.php` **[BARU]** | `copy()`, `inspection()`, `borrowing()`, `pic()`, `creator()`. |
| `backend-laravel/app/Models/AuditLog.php` **[BARU]** | `$timestamps = false`; `AuditLog::record(...)`. |
| `backend-laravel/app/Enums/CopyCirculationStatus.php` **[BARU]** | `PendingLabel, Available, Reserved, OnLoan, Maintenance, Lost, Retired`. |
| `backend-laravel/app/Enums/CopyCondition.php` **[BARU]** | `Excellent, Good, Fair, Poor, Damaged`. |
| `backend-laravel/app/Enums/CopyLabelStatus.php` **[BARU]** | `Pending, Printed, Applied, Damaged`. |
| `backend-laravel/app/Enums/BookCopyEventType.php` **[BARU]** | 20 nilai event (termasuk `label_mismatch`, `location_changed`). |
| `backend-laravel/app/Enums/InspectionResult.php` **[BARU]** | `Found, NotFound, Skipped, Damaged`. |
| `backend-laravel/app/Enums/MaintenanceStatus.php` **[BARU]** | `Reported, Assessed, InProgress, Completed, Unrepairable, Cancelled`. |
| `backend-laravel/app/Exceptions/BookCopyException.php` **[BARU]** | Exception domain dengan kode mesin + HTTP status. |
| `backend-laravel/app/Observers/BookCopyObserver.php` **[BARU]** | Panggil `Book::recalculateStock()` pada `created`/`updated`/`deleted`; tulis event turunan bila perlu. |
| `backend-laravel/tests/Integration/BookStockCacheTest.php` **[BARU]** | I-15..I-20, I-25: cache stok naik/turun, `available_stock` membaca eksemplar, `scopeAvailable` benar. |

**Route/migration/command.** Tidak ada route baru. Tidak ada migration baru. Command rekonsiliasi menyusul di F4.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| **`available_stock` berubah arti** | Sebelum backfill, semua buku tampak habis (`0`) | Rilis F2 hanya bersama F4; flag tetap `false`; staging dulu |
| `scopeAvailable()` jadi `whereHas` | Query lebih lambat pada katalog | Index `idx_book_copies_book_status`; larangan subquery `COUNT(*)` |
| Observer rekursif (`recalculateStock` memicu `updated`) | Loop tak berujung | `saveQuietly()` di `recalculateStock()` |
| `borrowed_count` tidak lagi menghitung `pending` | Angka berubah saat ada pengajuan pinjam | Sesuai definisi resmi; `pending` bukan eksemplar terpinjam |
| Cast enum salah nilai | Exception saat load | Nilai disimpan lowercase; test I-15 |

**Acceptance criteria.** Test I-15..I-20 + I-25 lulus; `available_stock` untuk buku dengan 3 eksemplar `available` + 1 `maintenance` = 3 (bukan `stock - borrowed`); `scopeAvailable()` tidak memakai `whereRaw`.

**Definition of Done.** Model + enum + observer terdaftar; cache stok terpelihara; accessor baru teruji; tidak ada controller yang berubah.

**Rollback.** Revert kode F2 (`git revert`) + `php artisan migrate:rollback --step=11` bila F4 belum jalan. Setelah F4 jalan, rollback F2 saja akan membuat `available_stock` kembali salah → **wajib** ikut mematikan flag dan restore bila perlu.

---

### F3 — `BookCopyService` dan Transisi

**Tujuan.** Satu pintu untuk seluruh transisi status eksemplar, dengan guard, event, lock, dan idempotensi.

**Prasyarat/Dependensi.** F2 lulus.

**File existing diubah.** Tidak ada. F3 murni penambahan (agar tidak mencampur risiko service dengan risiko controller).

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/app/Services/BookCopy/BookCopyService.php` **[BARU]** | `create`, `generateCode`, `reserve`, `releaseReservation`, `checkout`, `checkin`, `changeCondition`, `moveLocation`, `markLost`, `markFound`, `retire`, `markLabel`. Setiap method: `assertTransitionAllowed`, `lockForUpdate`, tulis event dalam transaksi yang sama. |
| `backend-laravel/app/Services/BookCopy/CopyCodeGenerator.php` **[BARU]** | `PIP-EX-{bookSeq}-{copySeq}`, ULID, retry 5× pada tabrakan. |
| `backend-laravel/app/Services/BookCopy/BookStockService.php` **[BARU]** | Rekalkulasi cache `books.stock`; dipakai observer dan command. |
| `backend-laravel/app/Services/BookCopy/AuditLogger.php` **[BARU]** | Tulis `audit_logs`. |
| `backend-laravel/tests/Integration/BookCopyServiceTest.php` **[BARU]** | I-01..I-09: semua transisi legal/ilegal, guard label, guard kondisi, `outcome=lost`, double-loan (I-27). |

**Route/migration/command.** Tidak ada.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Guard transisi tidak lengkap | Status ilegal masuk | Tabel transisi T-01..T-17 (+T-02b) dijadikan satu array konstan; test per transisi |
| Lock tidak efektif di sqlite | Test konkurensi palsu | G-3: test MySQL |
| Event tidak tertulis | Riwayat hilang | `recordEvent()` dipanggil di setiap method; test V-5 |
| Retry deadlock tak terbatas | Request menggantung | Maks 4 percobaan (50/150/400 ms), lalu `503 LOCK_TIMEOUT` |
| `checkin` menerima `condition_in` saat `lost` | Percampuran dimensi | S-4: tolak; ADR-011 |

**Acceptance criteria.** I-01..I-09 lulus; setiap method menulis tepat 1 event; transisi ilegal mengembalikan `INVALID_TRANSITION` 409; `checkout` pada label `pending` → `COPY_LABEL_NOT_APPLIED` 409.

**Definition of Done.** Service lengkap, test integrasi hijau, tidak ada controller yang memanggil service (menyusul F5).

**Rollback.** Hapus file F3 (`git revert`). Tidak ada data yang ditulis karena belum ada pemanggil.

---

### F4 — Backfill & Rekonsiliasi

**Tujuan.** Mengisi `book_copies` dari `books.stock`, memetakan peminjaman aktif, dan merekonsiliasi cache — tanpa memutus layanan.

**Prasyarat/Dependensi.** F3 lulus. Backup penuh. GAP-06 dijawab (G-1); bila belum, semua hasil backfill `label_status = pending`.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `backend-laravel/routes/console.php` | Daftarkan 5 command dengan `->timezone('Asia/Jakarta')`, `->withoutOverlapping()`, `->onOneServer()`; perbaiki jadwal existing `SendBorrowingReminderNotifications` (TZ-4). |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/app/Console/Commands/BackfillBookCopies.php` **[BARU]** | `books:backfill-copies {--dry-run} {--chunk=100} {--limit=}`. Idempoten: hitung `sudah` per buku, buat `kurang = MAX(stock, active_loans) - sudah`. Semua hasil `label_status = pending`, `condition = good`, `location_id = UNASSIGNED`, `notes = 'Hasil migrasi otomatis dari books.stock'`. |
| `backend-laravel/app/Console/Commands/RecalculateBookStock.php` **[BARU]** | `books:recalculate-stock {--dry-run}`. Bandingkan cache vs hitung ulang; selisih negatif memblokir. Backup nilai lama ke `_backup_books_stock`. |
| `backend-laravel/app/Console/Commands/ExpireReservations.php` **[BARU]** | `copies:expire-reservations {--dry-run}`; `reserved` → `available` bila `reserved_until < now()`. |
| `backend-laravel/app/Console/Commands/FlagMissingCopies.php` **[BARU]** | `inspections:flag-missing {--dry-run}`; set `needs_investigation` untuk `not_found` 2 sesi berturut. |
| `backend-laravel/app/Console/Commands/MarkOverdueBorrowings.php` **[BARU]** | `borrowings:mark-overdue {--dry-run}`; `status = overdue` bila `due_date < today` (WIB). [CATATAN] Command ini disebut `04-BACKEND-AND-API-SPECIFICATION.md` §12, tetapi tidak ada di daftar file lama — ditambahkan di sini. |
| `backend-laravel/tests/Feature/BackfillBookCopiesCommandTest.php` **[BARU]** | M-01..M-07. |

**Route/migration/command.** 5 command + 1 perbaikan jadwal. Tidak ada route.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| `books.stock` tidak akurat (R-01) | Eksemplar fiktif/hilang | `label_status = pending` + verifikasi fisik wajib |
| Peminjaman aktif > stok (R-02) | Peminjaman yatim | `target = MAX(stock, active_loans)` |
| Backfill diulang | Eksemplar ganda | Idempoten (hitung `sudah`) + unique `copy_code` |
| Rekonsiliasi menimpa stok tanpa persetujuan | Data hilang | `--dry-run` wajib; selisih negatif memblokir; backup `_backup_books_stock` |
| Timezone | `due_date` bergeser | Semua perbandingan eksplisit WIB |

**Acceptance criteria.** V-1..V-8 lulus; `--dry-run` melaporkan 0 selisih; setiap eksemplar hasil backfill punya event `created`; tidak ada `copy_code` duplikat.

**Definition of Done.** Backfill idempoten, rekonsiliasi aman, verifikasi terdokumentasi, data staging siap untuk F5.

**Rollback.** (1) Flag `false`. (2) `DELETE` event + eksemplar dengan `notes = 'Hasil migrasi otomatis dari books.stock'`. (3) `UPDATE borrowings SET book_copy_id = NULL, loan_batch_id = NULL` untuk yang dipetakan Tahap 5. (4) Restore `books.stock` dari `_backup_books_stock`. Urutan lengkap di §10.

---

### F5 — API Eksemplar, Scan, dan Laporan

**Tujuan.** Mengekspos kemampuan eksemplar lewat HTTP, mengganti jalur stok lama di controller, dan memperbaiki laporan.

**Prasyarat/Dependensi.** F4 lulus. Flag `book_copy_enabled` masih `false` sampai gate G-01..G-06 lulus.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `backend-laravel/routes/api.php` | Tambah grup `staff/book-copies`, `staff/locations`, `staff/scan`, `staff/labels`, `staff/inspections`, `staff/maintenance`, `staff/copy-audit`, `health/copy`; pasang `EnsureBookCopyEnabled` + `admin-only`. |
| `backend-laravel/bootstrap/app.php` | Daftarkan alias middleware `admin-only` → `EnsureAdmin`. |
| `backend-laravel/app/Http/Controllers/Api/BookController.php` | `index`/`show`/`popular`/`newArrivals` menambah `total_copies`, `available_copies`, `copies_summary`; `isbn` tidak wajib; `qrCode()` menerima `?copy_id=`; hapus `whereRaw('stock > ...')` pada `index` (baris 35) → pakai scope. |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php` | `store()`/`confirm()`/`returnBook()` memakai `BookCopyService`; hapus guard `available_stock <= 0` (baris 141) dan `decrement('stock')` (baris 309, 425); `scanBorrow`/`scanReturn` memakai `QrResolverService`; `scanReturn` mencocokkan `member_id` + `book_copy_id` (C-11, C-12). |
| `backend-laravel/app/Http/Controllers/Api/ReportController.php` | **`total_borrowed`** (baris 179) dari `sum(stock) - sum(available_stock)` menjadi `sum(borrowed_count)` (ME-10). Wajib di F5, bukan F11. |
| `backend-laravel/app/Http/Controllers/Api/Mobile/CatalogController.php` | `findByQr()` dual-format; respons detail menambah `available_copies` tanpa `copy_code`. |
| `backend-laravel/app/Http/Controllers/Api/Mobile/BorrowingController.php` | `requestBorrow()` memilih eksemplar via service; hapus guard `available_stock <= 0` (baris 160). |
| `backend-laravel/app/Http/Controllers/Api/Mobile/HomeController.php` | `available_stock` tetap nama field; nilainya kini dari accessor baru. Tidak ada perubahan kode bila hanya membaca accessor. |
| `backend-laravel/app/Http/Controllers/Api/Mobile/FavoriteController.php` | idem. |
| `backend-laravel/app/Http/Controllers/Api/DashboardController.php` | Tambah hitungan `needs_maintenance`, `pending_label`. |
| `backend-laravel/app/Services/Fines/FineManagementService.php` | `generateFromReturn()` menerima `condition_in` + `book_copy_id`. |
| `backend-laravel/app/Services/NotificationOrchestratorService.php` | Tambah 4 event baru (label, maintenance, lost, inspection). |
| `backend-laravel/app/Providers/AppServiceProvider.php` | Daftarkan 4 policy baru. |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/app/Http/Middleware/EnsureAdmin.php` **[BARU]** | `$user->role !== 'admin'` → 403 `ADMIN_ONLY`. |
| `backend-laravel/app/Http/Middleware/EnsureBookCopyEnabled.php` **[BARU]** | `Setting::getBool('book_copy_enabled')` false → 503 `FEATURE_DISABLED`. |
| `backend-laravel/app/Support/StaffAccess.php` **[BARU]** | `isStaff()`, `isAdmin()`; `tester` hanya non-produksi. |
| `backend-laravel/app/Http/Controllers/Api/BookCopyController.php` **[BARU]** | 13 endpoint eksemplar. |
| `backend-laravel/app/Http/Controllers/Api/LocationController.php` **[BARU]** | CRUD lokasi. |
| `backend-laravel/app/Http/Controllers/Api/ScanController.php` **[BARU]** | `resolve`, `checkout`, `checkin`. |
| `backend-laravel/app/Http/Controllers/Api/CopyAuditController.php` **[BARU]** | Audit lintas eksemplar (admin). |
| `backend-laravel/app/Http/Requests/BookCopy/StoreBookCopyRequest.php` **[BARU]** | Validasi buat eksemplar. |
| `backend-laravel/app/Http/Requests/BookCopy/UpdateBookCopyRequest.php` **[BARU]** | Validasi ubah metadata. |
| `backend-laravel/app/Http/Requests/BookCopy/CheckinRequest.php` **[BARU]** | `outcome` + `condition_in` (wajib/NULL per ADR-011) + `photos`. |
| `backend-laravel/app/Http/Requests/BookCopy/RetireRequest.php` **[BARU]** | `reason` wajib. |
| `backend-laravel/app/Http/Requests/BookCopy/BulkGenerateRequest.php` **[BARU]** | `book_id` + `count`. |
| `backend-laravel/app/Http/Resources/BookCopyResource.php` **[BARU]** | Bentuk JSON eksemplar; `active_borrowing` hanya staff. |
| `backend-laravel/app/Http/Resources/BookCopyEventResource.php` **[BARU]** | Riwayat eksemplar. |
| `backend-laravel/app/Policies/BookCopyPolicy.php` **[BARU]** | `retire`/`markLost`/`markFound`/`delete` = admin. |
| `backend-laravel/app/Services/BookCopy/QrResolverService.php` **[BARU]** | Dekode QR lama + baru; peringatan `legacy_member_qr_contains_password`. |
| `backend-laravel/app/Http/Controllers/Api/HealthController.php` **[BARU]** | `GET /api/health/copy`: `last_scheduler_run`, `stale` (> 10 menit), cache mismatch. [ASUMSI] endpoint publik read-only tanpa data sensitif. |
| `backend-laravel/tests/Feature/BookCopyApiTest.php` **[BARU]** | F-01..F-12. |
| `backend-laravel/tests/Feature/ScanApiTest.php` **[BARU]** | F-13..F-24. |
| `backend-laravel/tests/Feature/ApiCompatibilityTest.php` **[BARU]** | F-37..F-45. |

**Route/migration/command.** 34 endpoint baru + 7 endpoint lama diperluas. Lihat §5.4.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Controller lama masih menulis `stock` | Cache ganda | Hapus `decrement()` di F5 (bukan F11) untuk jalur yang disentuh |
| `ReportController` masih salah saji | Laporan berbohong selama dual-write | Perbaiki baris 179 di F5 |
| Route baru lupa middleware | Eksposur data | Semua route baru di grup `staff-only` + flag |
| `admin-only` tidak terdaftar | 500 | Test route list |
| Mobile lama tidak mendapat `available_copies` | Fallback | Field aditif; mobile lama tetap pakai `available_stock` |

**Acceptance criteria.** F-01..F-24 + F-37..F-45 lulus; `GET /books` masih memuat `stock`, `available_stock`, `borrowed_count`; `POST /borrowings` tanpa `book_copy_id` memilih eksemplar otomatis; `GET /api/borrowings/{id}` tetap 200.

**Definition of Done.** Semua endpoint terdokumentasi dan ber-middleware; laporan benar; tidak ada jalur tulis stok manual yang tersisa di controller yang disentuh.

**Rollback.** Set `settings.book_copy_enabled = false` → endpoint baru 503, perilaku lama penuh. Deploy build backend sebelumnya bila perlu. Data eksemplar tetap ada.

---

### F6 — Web: Daftar, Detail, Scan Center

**Tujuan.** Staff bisa mengelola eksemplar dan memproses pinjam/kembali lewat scan di dashboard.

**Prasyarat/Dependensi.** F5 lulus (endpoint stabil), flag `true` untuk staff internal.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `web-staff-vite/src/router/index.ts` | Tambah route `/copies`, `/copies/:id`, `/scan`, `/locations`. |
| `web-staff-vite/src/views/index.ts` | Ekspor 4 view baru. |
| `web-staff-vite/src/components/layout/TheSidebar.vue` | Tambah menu Eksemplar, Scan Center, Lokasi; filter role. |
| `web-staff-vite/src/types/index.ts` | Tambah `CopyCondition`, `CirculationStatus`, `BookCopy`, `Location`, `CopiesSummary`; perluas `BookCondition`. |
| `web-staff-vite/src/views/BooksView.vue` | Kolom stok → `available_copies/total_copies`; tombol "Kelola Eksemplar". |
| `web-staff-vite/src/views/BookEditorView.vue` | Hapus field stok; tambah `edition`, `internal_ref`; tab Eksemplar. |
| `web-staff-vite/src/views/TransactionsView.vue` | Kolom `copy_code`; modal kembali memakai `ConditionForm`. |
| `web-staff-vite/src/views/ConfirmationsView.vue` | Tampilkan `copy_code`; scan eksemplar saat approve. |
| `web-staff-vite/src/views/DashboardView.vue` | Kartu "Eksemplar Perlu Perawatan" + "Belum Berlabel". |
| `web-staff-vite/src/views/ReportsView.vue` | `available_copies` menggantikan `stock - borrowed`. |
| `web-staff-vite/src/services/index.ts` | Ekspor service baru. |
| `web-staff-vite/src/App.vue` | `initAuth()` + `fetchProfile()` sekali (T-02). |
| `web-staff-vite/src/services/authService.ts` | Fallback catch-all hanya 404/405 (T-01). |
| `web-staff-vite/tsconfig.json` | `strictNullChecks: true` setelah tipe diperbaiki (T-03). |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `web-staff-vite/src/views/CopiesView.vue` **[BARU]** | Daftar eksemplar + filter + pagination. |
| `web-staff-vite/src/views/CopyDetailView.vue` **[BARU]** | Detail + riwayat + aksi kondisi/lokasi/label. |
| `web-staff-vite/src/views/ScanCenterView.vue` **[BARU]** | Scan pinjam/kembali, keranjang, member lookup. |
| `web-staff-vite/src/views/LocationsView.vue` **[BARU]** | CRUD lokasi. |
| `web-staff-vite/src/services/copyService.ts` **[BARU]** | 13 endpoint eksemplar. |
| `web-staff-vite/src/services/locationService.ts` **[BARU]** | CRUD lokasi. |
| `web-staff-vite/src/services/scanService.ts` **[BARU]** | `resolve`, `checkout`, `checkin`. |
| `web-staff-vite/src/components/copies/CopyStatusBadge.vue` **[BARU]** | 7 status. |
| `web-staff-vite/src/components/copies/CopyConditionBadge.vue` **[BARU]** | 5 kondisi. |
| `web-staff-vite/src/components/copies/CopySearchSelect.vue` **[BARU]** | Pilih eksemplar. |
| `web-staff-vite/src/components/copies/CopyPickerList.vue` **[BARU]** | Keranjang scan. |
| `web-staff-vite/src/components/scanner/QrScannerPanel.vue` **[BARU]** | Kamera + input manual + USB. |
| `web-staff-vite/src/components/scanner/MemberLookup.vue` **[BARU]** | Cari member + kuota/denda. |
| `web-staff-vite/src/components/returns/ConditionForm.vue` **[BARU]** | Form kondisi + `outcome` (Kembali/Hilang). |
| `web-staff-vite/src/composables/useQrScanner.ts` **[BARU]** | Deteksi QR + debounce 1200 ms. |
| `web-staff-vite/src/composables/useScannerInput.ts` **[BARU]** | Keyboard wedge. |

**Route/migration/command.** 4 route web baru. Tidak ada migration/command.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| `strictNullChecks` dinyalakan terlalu dini | Build gagal massal | Nyalakan setelah tipe diperbaiki, di akhir F6 |
| Scan ganda | Double checkout | Debounce 1200 ms + `Idempotency-Key`/`loan_batch_id` |
| `BarcodeDetector` tidak ada di Safari/Firefox | Scan kamera mati | Input manual + USB tetap; `ponytail:` tanpa `jsQR` |
| Perubahan `BooksView` menghapus field stok | Staff kehilangan info | Tampilkan `available_copies/total_copies` |

**Acceptance criteria.** UAT-04 (pinjam 3 buku satu transaksi) dan UAT-07 (dua staff scan bersamaan, tidak double loan) lulus; `W-01..W-07` lulus bila Vitest ditambahkan, atau UAT manual untuk W-03..W-06.

**Definition of Done.** Halaman eksemplar + scan center berfungsi, tipe bersih, tidak ada dependency baru.

**Rollback.** Deploy build web sebelumnya (aset statis Vite). Backend tetap; tidak ada data hilang.

---

### F7 — Label & Cetak

**Tujuan.** Mencetak label 80×50 mm di A4, mencatat status label, dan mencegah buku berlabel `pending` dipinjam.

**Prasyarat/Dependensi.** F5 lulus; F6 minimal (menu + halaman) untuk akses. GAP-10 (printer A4) diverifikasi.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `web-staff-vite/src/router/index.ts` | Tambah `/labels`. |
| `web-staff-vite/src/views/index.ts` | Ekspor `LabelPrintView.vue`. |
| `web-staff-vite/src/components/layout/TheSidebar.vue` | Menu "Cetak Label". |
| `web-staff-vite/src/views/CopiesView.vue` | Aksi "Cetak label" per baris + bulk. |
| `web-staff-vite/src/views/CopyDetailView.vue` | Aksi ubah status label + reprint. |
| `backend-laravel/routes/api.php` | Grup `staff/labels`. |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/app/Http/Controllers/Api/LabelPrintController.php` **[BARU]** | `GET /staff/labels/batch`, `POST /staff/labels/reprint`. Mencatat cetak, **bukan** menghasilkan PDF (ADR-006). |
| `backend-laravel/app/Services/BookCopy/LabelPrintService.php` **[BARU]** | Siapkan data batch (kode, judul, rak). |
| `backend-laravel/app/Policies/LabelPrintPolicy.php` **[BARU]** | `print`, `reprint` = staff. |
| `web-staff-vite/src/views/LabelPrintView.vue` **[BARU]** | Pilih eksemplar, pratinjau grid, cetak. |
| `web-staff-vite/src/components/labels/LabelGrid.vue` **[BARU]** | Grid A4 10 label (8×5 cm default, 7×4 cm alternatif). |
| `web-staff-vite/src/services/labelService.ts` **[BARU]** | Batch + reprint. |
| `backend-laravel/tests/Feature/LabelPrintTest.php` **[BARU]** | F-32..F-33 + matriks reprint (`applied → tetap applied`). |

**Route/migration/command.** 2 route. Tidak ada migration/command.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Reprint mengubah `applied → printed` | Buku jadi tidak bisa dipinjam (LB-03) | Matriks reprint: `pending\|damaged\|printed → printed`, `applied → tetap applied` |
| QR terlalu kecil | Tidak terbaca | QR ≥ 300 px, uji 3 merek HP (UAT-02) |
| Printer tidak tersedia | Buku tidak berlabel | Cetak ditunda; buku tetap bisa dipinjam **setelah** label ditempel |
| Stiker salah tempel | Identitas tertukar | SOP S-01 + event `label_mismatch` |

**Acceptance criteria.** UAT-01..UAT-03 lulus; cetak ulang tidak mengubah `copy_code`; eksemplar `applied` tetap `applied` setelah reprint; 10 label = 1 halaman A4.

**Definition of Done.** Label tercetak terbaca, status label tercatat, tidak ada dependency PDF baru (`jspdf` sudah ada).

**Rollback.** Sembunyikan menu + route label; data `label_status` tetap. Tidak ada migration.

---

### F8 — Inspeksi

**Tujuan.** Stock opname per lokasi/kategori, dengan aturan bahwa "tidak ditemukan" **tidak** otomatis menandai hilang.

**Prasyarat/Dependensi.** F5 lulus; F7 tidak wajib tetapi membantu (label fisik).

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `backend-laravel/routes/api.php` | Grup `staff/inspections`. |
| `web-staff-vite/src/router/index.ts` | Tambah `/inspections`, `/inspections/:id/run`. |
| `web-staff-vite/src/views/index.ts` | Ekspor 2 view. |
| `web-staff-vite/src/components/layout/TheSidebar.vue` | Menu "Inspeksi". |
| `backend-laravel/app/Providers/AppServiceProvider.php` | Daftarkan `InspectionPolicy`. |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/app/Http/Controllers/Api/InspectionController.php` **[BARU]** | 7 endpoint sesi inspeksi. |
| `backend-laravel/app/Services/BookCopy/InspectionService.php` **[BARU]** | Mulai, scan (upsert), selesaikan, deteksi `not_found` berulang. |
| `backend-laravel/app/Policies/InspectionPolicy.php` **[BARU]** | `create`/`cancel` = admin; `execute`/`complete` = staff. |
| `backend-laravel/app/Http/Resources/InspectionSessionResource.php` **[BARU]** | Detail + progres. |
| `backend-laravel/app/Http/Requests/BookCopy/StoreInspectionRequest.php` **[BARU]** | Validasi sesi. |
| `web-staff-vite/src/views/InspectionsView.vue` **[BARU]** | Daftar sesi + buat sesi. |
| `web-staff-vite/src/views/InspectionRunView.vue` **[BARU]** | Scan per rak + progres + daftar belum ditemukan. |
| `web-staff-vite/src/services/inspectionService.ts` **[BARU]** | 7 endpoint. |
| `backend-laravel/tests/Feature/InspectionApiTest.php` **[BARU]** | F-25..F-31. |

**Route/migration/command.** 7 route. Command `inspections:flag-missing` sudah dibuat di F4.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| `not_found` pada eksemplar `on_loan` | Buku dipinjam dianggap hilang | 409 `INVALID_INSPECTION_RESULT`; hanya `available` boleh `not_found` |
| Scan ganda | Baris ganda | `UNIQUE(session, copy)` + upsert |
| Sesi panjang tanpa penutupan | Data menggantung | `cancel` oleh admin; laporan sesi terbuka |
| Staff menyelesaikan sesi lalu panik | Tindakan salah | Runbook 7.4: jangan tandai lost |

**Acceptance criteria.** UAT-06 lulus (50 eksemplar, progres akurat, eksemplar dipinjam tidak dianggap hilang); `complete` boleh staff; `create` hanya admin.

**Definition of Done.** Sesi inspeksi end-to-end, guard `not_found` aktif, foto tersimpan di `copy_inspections.photos`.

**Rollback.** Sembunyikan menu/route inspeksi. Data sesi tetap; tidak ada migration.

---

### F9 — Maintenance

**Tujuan.** Mencatat kerusakan, perbaikan, biaya, dan mengembalikan eksemplar ke `available` hanya lewat aksi eksplisit.

**Prasyarat/Dependensi.** F5 lulus; F8 opsional (kasus bisa berasal dari inspeksi).

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `backend-laravel/routes/api.php` | Grup `staff/maintenance`. |
| `web-staff-vite/src/router/index.ts` | Tambah `/maintenance`. |
| `web-staff-vite/src/views/index.ts` | Ekspor `MaintenanceView.vue`. |
| `web-staff-vite/src/components/layout/TheSidebar.vue` | Menu "Perawatan". |
| `backend-laravel/app/Providers/AppServiceProvider.php` | Daftarkan `MaintenancePolicy`. |
| `web-staff-vite/src/views/CopyDetailView.vue` | Tautan "Buka kasus perawatan". |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `backend-laravel/app/Http/Controllers/Api/MaintenanceController.php` **[BARU]** | 4 endpoint kasus. |
| `backend-laravel/app/Services/BookCopy/MaintenanceService.php` **[BARU]** | Buka/tutup kasus, sinkron status eksemplar. |
| `backend-laravel/app/Policies/MaintenancePolicy.php` **[BARU]** | `create`/`update`/`close` = staff; `writeOff` = admin. |
| `backend-laravel/app/Http/Resources/MaintenanceResource.php` **[BARU]** | Bentuk JSON kasus. |
| `web-staff-vite/src/views/MaintenanceView.vue` **[BARU]** | Daftar + buka/tutup kasus. |
| `web-staff-vite/src/services/maintenanceService.ts` **[BARU]** | 4 endpoint. |
| `backend-laravel/tests/Feature/MaintenanceApiTest.php` **[BARU]** | F-34..F-36. |

**Route/migration/command.** 4 route. Tidak ada migration/command.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Tutup kasus tidak mengembalikan status | Eksemplar nyangkut `maintenance` | `close` eksplisit → `available` |
| Staff melakukan retire lewat maintenance | Kehilangan data | `writeOff` = admin; test F-36 → 403 |
| Denda kerusakan otomatis | Salah tagih | Tetap manual (BR-CIRC-07) |

**Acceptance criteria.** F-34..F-36 lulus; eksemplar `maintenance` tidak bisa dipinjam; tutup kasus mengembalikan ke `available`.

**Definition of Done.** Alur perawatan lengkap, foto sebelum/sesudah tersimpan, biaya tercatat.

**Rollback.** Sembunyikan menu/route. Data kasus tetap.

---

### F10 — Mobile

**Tujuan.** Mobile kompatibel dengan model eksemplar: QR aman, ketersediaan akurat, status peminjaman lengkap.

**Prasyarat/Dependensi.** F5 lulus. F0 sudah menghapus `ScanMode.LOGIN`; F10 menyelesaikan sisanya.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/model/Book.kt` | Tambah `totalCopies`, `availableCopies`, `copiesSummary` (nullable); `displayAvailable = availableCopies ?: availableStock ?: 0`. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/response/CatalogResponse.kt` | Tambah `available_copies`. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/response/BorrowingResponse.kt` | Status 6 nilai + `UNKNOWN`. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/viewmodel/QrScannerViewModel.kt` | `findActiveBorrowingForBook()` filter `memberId`; tolak `type=copy` di mode member. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/detail/BookDetailScreen.kt` | "3 dari 5 eksemplar tersedia". |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/home/HomeScreen.kt` | Sama untuk kartu buku. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/history/HistoryScreen.kt` | Kondisi saat kembali (bila ada). |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/profile/HelpScreen.kt` | FAQ: reservasi belum tersedia. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/components/CameraQrScanner.kt` | Debounce 1500 ms, `unbindAll()` di dispose, ikat lifecycle. |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiConfig.kt` | Logging `BODY` hanya debug; base URL dari `BuildConfig`. |
| `mobileandroid/app/build.gradle.kts` | `buildConfigField` base URL per `buildType`. |

**File baru.**

| Path | Tanggung jawab |
|---|---|
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/model/CopiesSummary.kt` **[BARU]** | Ringkasan 6 status. |
| `mobileandroid/app/src/test/java/com/pinjaminperpus/mobile_android/BorrowingStatusTest.kt` **[BARU]** | A-04, A-05. |
| `mobileandroid/app/src/test/java/com/pinjaminperpus/mobile_android/QrPayloadTest.kt` **[BARU]** | A-02, A-03, A-06. |

**Route/migration/command.** Tidak ada route baru. `GET /api/mobile/catalog/{id}/availability` ditambahkan di F5 (backend) dan dikonsumsi di F10.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Field baru null | Crash | Nullable + fallback berjenjang |
| Mobile lama di perangkat pengguna | Tidak bisa rollback paksa | Semua field aditif; `available_stock` tetap dikirim |
| `type=copy` dipindai member | Error membingungkan | Pesan "QR ini hanya untuk petugas perpustakaan" |
| Logging BODY di produksi | Token + `copy_code` bocor | `if (BuildConfig.DEBUG) BODY else NONE` |

**Acceptance criteria.** A-01..A-07 lulus; UAT-11 (mobile versi lama tetap jalan) dan UAT-12 (kartu lama berpassword tetap bisa login manual, QR tidak lagi login) lulus.

**Definition of Done.** Mobile menampilkan ketersediaan eksemplar, QR aman, tidak ada dependency baru.

**Rollback.** Tidak bisa rollback paksa; karena itu semua perubahan bersifat aditif. Bila ada bug, rilis patch berikutnya — bukan rollback.

---

### F11 — Pembersihan Logika Stok Lama

**Tujuan.** Menghapus sisa logika berbasis `books.stock` sebagai sumber kebenaran, setelah dual-write stabil 1–2 rilis.

**Prasyarat/Dependensi.** F5–F10 stabil; V-1..V-8 lulus; tidak ada error 500 > 1% selama 2 rilis.

**File existing diubah.**

| Path | Perubahan |
|---|---|
| `backend-laravel/app/Http/Controllers/Api/BookController.php` | Hapus `stock` dari validasi `store()` (baris 78) dan `update()` (baris 123); hapus dari `$fillable` bila tidak dipakai lagi. `stock` menjadi murni cache. |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php` | Hapus sisa `decrement('stock')` (baris 309, 425) dan guard `available_stock <= 0` (baris 141) bila masih ada; hapus cabang stok lama di `store()`/`returnBook()`. |
| `backend-laravel/app/Http/Controllers/Api/ReportController.php` | **`ReportController.php:179`**: pastikan `total_borrowed` sudah `sum(borrowed_count)` (dikerjakan F5). F11 menghapus sisa turunan `stock` lain di file ini (`total_stock` dari `sum(stock)` → `COUNT(book_copies WHERE circulation_status != 'retired')` bila laporan ingin akurat). |
| `backend-laravel/app/Models/Book.php` | Hapus `stock` dari `$fillable`; pertahankan kolom + cast untuk cache. |
| `backend-laravel/app/Observers/BorrowingObserver.php` | Hapus efek samping stok yang tersisa. |
| `backend-laravel/database/seeders/BookSeeder.php` | Sesuaikan: seed buku tidak lagi mengisi `stock` sebagai sumber kebenaran. |
| `web-staff-vite/src/views/BooksView.vue` | Hapus input stok dari form (bila masih ada). |
| `web-staff-vite/src/views/BookEditorView.vue` | idem. |

**File baru.** Tidak ada.

**Route/migration/command.** Tidak ada route baru. Tidak ada migration: **kolom `books.stock` dan `borrowings.book_id` tidak dihapus** — keduanya masih dipakai laporan dan klien lama.

**Risiko perubahan.**

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Ada jalur yang masih menulis `stock` manual | Cache drift | `books:recalculate-stock --dry-run` = 0 sebelum dan sesudah |
| Klien lama masih mengirim `stock` saat create/update | 422 | Terima tapi abaikan selama 1 rilis; catat di log |
| Laporan berubah angka | Staff bingung | Sosialisasi; angka baru lebih benar |
| Rollback setelah penghapusan | Sulit | Tag rilis sebelum F11; rollback = deploy tag sebelumnya |

**Acceptance criteria.** `grep -rn "decrement('stock')" backend-laravel/app` → 0; `grep -rn "sum(stock) - sum(available_stock)" backend-laravel/app` → 0; semua test hijau; `books:recalculate-stock --dry-run` selisih 0 selama 7 hari.

**Definition of Done.** Tidak ada kode yang memperlakukan `stock` sebagai input; cache konsisten; laporan benar.

**Rollback.** Deploy tag rilis sebelum F11. Data tidak berubah, sehingga rollback murni kode. Bila `stock` terlanjur drift, jalankan `books:recalculate-stock`.

---

## 4. Dependensi Antar-Fase

```
F0 (bug)
 │
 ▼
F1 (skema) ──────────────┐
 │                       │
 ▼                       │
F2 (model+accessor)      │
 │                       │
 ▼                       │
F3 (service)             │
 │                       │
 ▼                       │
F4 (backfill) ───────────┘
 │
 ▼
F5 (API)
 ├──────────┬──────────┬──────────┬──────────┐
 ▼          ▼          ▼          ▼          ▼
F6 (web)  F7 (label) F8 (insp) F9 (maint) F10 (mobile)
 └──────────┴──────────┴──────────┴──────────┘
                     │
                     ▼
                F11 (bersih)
```

| Dari | Ke | Sifat | Alasan |
|---|---|---|---|
| F0 | F1 | wajib | Bug menutupi hasil pengujian |
| F1 | F2 | wajib | Tabel harus ada sebelum model |
| F2 | F3 | wajib | Service memakai model + accessor |
| F3 | F4 | wajib | Backfill memakai generator kode + service event |
| F4 | F5 | wajib | Endpoint butuh data eksemplar |
| F5 | F6 | wajib | Web butuh endpoint |
| F5 | F7 | wajib | Label butuh endpoint eksemplar |
| F5 | F8 | wajib | Inspeksi butuh endpoint scan |
| F5 | F9 | wajib | Maintenance butuh endpoint eksemplar |
| F5 | F10 | wajib | Mobile butuh field aditif |
| F6, F7 | F8 | lunak | Inspeksi lebih mudah bila label sudah ada |
| F8 | F9 | lunak | Kasus perawatan bisa berasal dari inspeksi |
| F5–F10 | F11 | wajib | Pembersihan hanya setelah stabil |
| F0 | F10 | sebagian | C-10 dihapus di F0; sisa mobile di F10 |

**Paralelisasi yang diizinkan:** F6, F7, F8, F9, F10 boleh dikerjakan paralel setelah F5 stabil, dengan syarat F7 selesai sebelum uji UAT penuh (buku tanpa label tidak bisa dipinjam).

---

## 5. File Change Blueprint — Backend

### 5.1 File diubah

| Path | Jenis perubahan | Alasan | Fase | Risiko |
|---|---|---|---|---|
| `backend-laravel/app/Models/Book.php` | Rewrite accessor + scope + relasi + `recalculateStock()` | CR-3: `available_stock` harus dari `book_copies` | F2 | tinggi |
| `backend-laravel/app/Models/Borrowing.php` | Aditif: `bookCopy()`, cast kondisi, `scopeActive()` | Relasi eksemplar | F2 | rendah |
| `backend-laravel/app/Models/FineCase.php` | Aditif: `bookCopy()` | Denda per eksemplar | F2 | rendah |
| `backend-laravel/app/Observers/BorrowingObserver.php` | Kurangi efek stok | Cache dipelihara `BookCopyObserver` | F2, F11 | sedang |
| `backend-laravel/app/Providers/AppServiceProvider.php` | Daftar observer + 4 policy | Registrasi | F2, F5, F8, F9 | rendah |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php` | Hapus C-06/C-07; service; hapus stok | Transisi + kompatibilitas | F0, F5, F11 | tinggi |
| `backend-laravel/app/Http/Controllers/Api/BookController.php` | Field aditif; `copy_id`; hapus input stok | Kontrak lama + eksemplar | F5, F11 | tinggi |
| `backend-laravel/app/Http/Controllers/Api/ReportController.php` | `total_borrowed = sum(borrowed_count)` | ME-10 | F5, F11 | sedang |
| `backend-laravel/app/Http/Controllers/Api/Mobile/CatalogController.php` | Dual-format QR + `available_copies` | Kompatibilitas | F5 | sedang |
| `backend-laravel/app/Http/Controllers/Api/Mobile/BorrowingController.php` | Pilih eksemplar via service | BR-CIRC-01 | F5 | tinggi |
| `backend-laravel/app/Http/Controllers/Api/Mobile/HomeController.php` | Verifikasi accessor | Tidak ada perubahan kode bila hanya baca | F5 | rendah |
| `backend-laravel/app/Http/Controllers/Api/Mobile/FavoriteController.php` | idem | idem | F5 | rendah |
| `backend-laravel/app/Http/Controllers/Api/DashboardController.php` | Tambah hitungan | Kartu dashboard | F5 | rendah |
| `backend-laravel/app/Http/Controllers/Api/ConfirmationController.php` | Tampilkan `copy_code` | Antrean konfirmasi | F5 | rendah |
| `backend-laravel/app/Services/Fines/FineManagementService.php` | Terima `condition_in` + `book_copy_id` | Denda per eksemplar | F5 | sedang |
| `backend-laravel/app/Services/NotificationOrchestratorService.php` | 4 event baru | Notifikasi | F5 | rendah |
| `backend-laravel/routes/api.php` | Grup route baru | Endpoint | F5, F7, F8, F9 | sedang |
| `backend-laravel/routes/console.php` | 5 command + timezone | Scheduler | F4 | rendah |
| `backend-laravel/bootstrap/app.php` | Alias `admin-only` | Otorisasi | F5 | sedang |
| `backend-laravel/database/seeders/DatabaseSeeder.php` | Panggil `LocationSeeder` | Seed lokasi | F1 | rendah |
| `backend-laravel/database/seeders/SettingSeeder.php` | Flag + retensi | Feature flag | F1 | rendah |
| `backend-laravel/database/seeders/BookSeeder.php` | Hapus `stock` sebagai input | Pembersihan | F11 | rendah |
| `backend-laravel/phpunit.xml` | Koneksi MySQL test | G-3 | F1 | rendah |

> `backend-laravel/config/app.php` **tidak diubah** pada fase mana pun: rekomendasi B mempertahankan `UTC` dan mengeksplisitkan WIB di domain (§11.1). Mengubahnya akan menggeser seluruh timestamp historis 7 jam.

### 5.2 File baru

| Path | Class/function | Tanggung jawab | Fase |
|---|---|---|---|
| `backend-laravel/app/Models/BookCopy.php` | `BookCopy` | Entitas eksemplar | F2 |
| `backend-laravel/app/Models/BookCopyEvent.php` | `BookCopyEvent` | Riwayat append-only | F2 |
| `backend-laravel/app/Models/Location.php` | `Location` | Lokasi rak | F2 |
| `backend-laravel/app/Models/InspectionSession.php` | `InspectionSession` | Sesi opname | F2 |
| `backend-laravel/app/Models/CopyInspection.php` | `CopyInspection` | Hasil scan | F2 |
| `backend-laravel/app/Models/CopyMaintenance.php` | `CopyMaintenance` | Kasus perawatan | F2 |
| `backend-laravel/app/Models/AuditLog.php` | `AuditLog::record()` | Audit | F2 |
| `backend-laravel/app/Enums/CopyCirculationStatus.php` | enum | 7 status | F2 |
| `backend-laravel/app/Enums/CopyCondition.php` | enum | 5 kondisi | F2 |
| `backend-laravel/app/Enums/CopyLabelStatus.php` | enum | 4 status label | F2 |
| `backend-laravel/app/Enums/BookCopyEventType.php` | enum | 20 event | F2 |
| `backend-laravel/app/Enums/InspectionResult.php` | enum | 4 hasil | F2 |
| `backend-laravel/app/Enums/MaintenanceStatus.php` | enum | 6 status | F2 |
| `backend-laravel/app/Exceptions/BookCopyException.php` | `BookCopyException` | Error domain | F2 |
| `backend-laravel/app/Observers/BookCopyObserver.php` | `created/updated/deleted` | Cache stok | F2 |
| `backend-laravel/app/Services/BookCopy/BookCopyService.php` | 12 method | Transisi | F3 |
| `backend-laravel/app/Services/BookCopy/CopyCodeGenerator.php` | `generate()` | Kode unik | F3 |
| `backend-laravel/app/Services/BookCopy/BookStockService.php` | `recalculate()` | Cache stok | F3 |
| `backend-laravel/app/Services/BookCopy/AuditLogger.php` | `record()` | Audit | F3 |
| `backend-laravel/app/Services/BookCopy/QrResolverService.php` | `resolve()` | QR dual-format | F5 |
| `backend-laravel/app/Services/BookCopy/LabelPrintService.php` | `batch()` | Data cetak | F7 |
| `backend-laravel/app/Services/BookCopy/InspectionService.php` | `start/scan/complete` | Opname | F8 |
| `backend-laravel/app/Services/BookCopy/MaintenanceService.php` | `open/close` | Perawatan | F9 |
| `backend-laravel/app/Http/Middleware/EnsureAdmin.php` | `handle()` | Admin-only | F5 |
| `backend-laravel/app/Http/Middleware/EnsureBookCopyEnabled.php` | `handle()` | Feature flag | F5 |
| `backend-laravel/app/Support/StaffAccess.php` | `isStaff/isAdmin` | Helper role | F5 |
| `backend-laravel/app/Http/Controllers/Api/BookCopyController.php` | 13 action | Eksemplar | F5 |
| `backend-laravel/app/Http/Controllers/Api/LocationController.php` | 4 action | Lokasi | F5 |
| `backend-laravel/app/Http/Controllers/Api/ScanController.php` | 3 action | Scan | F5 |
| `backend-laravel/app/Http/Controllers/Api/CopyAuditController.php` | 1 action | Audit | F5 |
| `backend-laravel/app/Http/Controllers/Api/HealthController.php` | `copy()` | Health check | F5 |
| `backend-laravel/app/Http/Controllers/Api/LabelPrintController.php` | 2 action | Label | F7 |
| `backend-laravel/app/Http/Controllers/Api/InspectionController.php` | 7 action | Inspeksi | F8 |
| `backend-laravel/app/Http/Controllers/Api/MaintenanceController.php` | 4 action | Perawatan | F9 |
| `backend-laravel/app/Http/Requests/BookCopy/StoreBookCopyRequest.php` | rules | Validasi | F5 |
| `backend-laravel/app/Http/Requests/BookCopy/UpdateBookCopyRequest.php` | rules | Validasi | F5 |
| `backend-laravel/app/Http/Requests/BookCopy/CheckinRequest.php` | rules | `outcome`/`condition_in` | F5 |
| `backend-laravel/app/Http/Requests/BookCopy/RetireRequest.php` | rules | `reason` | F5 |
| `backend-laravel/app/Http/Requests/BookCopy/BulkGenerateRequest.php` | rules | Bulk | F5 |
| `backend-laravel/app/Http/Requests/BookCopy/StoreInspectionRequest.php` | rules | Sesi | F8 |
| `backend-laravel/app/Http/Resources/BookCopyResource.php` | `toArray()` | JSON eksemplar | F5 |
| `backend-laravel/app/Http/Resources/BookCopyEventResource.php` | `toArray()` | JSON event | F5 |
| `backend-laravel/app/Http/Resources/InspectionSessionResource.php` | `toArray()` | JSON sesi | F8 |
| `backend-laravel/app/Http/Resources/MaintenanceResource.php` | `toArray()` | JSON kasus | F9 |
| `backend-laravel/app/Policies/BookCopyPolicy.php` | 7 method | Otorisasi | F5 |
| `backend-laravel/app/Policies/LabelPrintPolicy.php` | 2 method | Otorisasi | F7 |
| `backend-laravel/app/Policies/InspectionPolicy.php` | 4 method | Otorisasi | F8 |
| `backend-laravel/app/Policies/MaintenancePolicy.php` | 4 method | Otorisasi | F9 |
| `backend-laravel/app/Console/Commands/BackfillBookCopies.php` | `handle()` | Backfill | F4 |
| `backend-laravel/app/Console/Commands/RecalculateBookStock.php` | `handle()` | Rekonsiliasi | F4 |
| `backend-laravel/app/Console/Commands/ExpireReservations.php` | `handle()` | Reservasi | F4 |
| `backend-laravel/app/Console/Commands/FlagMissingCopies.php` | `handle()` | Investigasi | F4 |
| `backend-laravel/app/Console/Commands/MarkOverdueBorrowings.php` | `handle()` | Overdue | F4 |

### 5.3 Migration & seeder

**Urutan eksekusi (F1):**

| # | File | Isi | Reversibel |
|---|---|---|---|
| 1 | `2026_11_16_000001_create_locations_table.php` | `locations` | ya |
| 2 | `2026_11_16_000002_create_book_copies_table.php` | `book_copies` + `uq_book_copies_code` + 3 index status | ya |
| 3 | `2026_11_16_000003_create_book_copy_events_table.php` | `book_copy_events` + `idx_copy_events_copy_time` | ya |
| 4 | `2026_11_16_000004_create_inspection_tables.php` | `inspection_sessions`, `copy_inspections` + `photos`, `updated_at` | ya |
| 5 | `2026_11_16_000005_create_copy_maintenance_table.php` | `copy_maintenance` | ya |
| 6 | `2026_11_16_000006_create_audit_logs_table.php` | `audit_logs` | ya |
| 7 | `2026_11_16_000007_alter_books_for_copies.php` | `isbn` nullable + drop unique + index; `edition`, `internal_ref` | ya |
| 8 | `2026_11_16_000008_alter_borrowings_for_copies.php` | `book_copy_id`, `loan_batch_id`, `condition_out`, `condition_in` | ya |
| 9 | `2026_11_16_000009_alter_fine_cases_for_copies.php` | `fine_cases.book_copy_id` | ya |
| 10 | `2026_11_16_000010_add_active_copy_id_to_borrowings.php` | Generated `active_copy_id` + `uq_borrowings_active_copy` | ya |
| 11 | `2026_11_16_000011_alter_borrowings_fk_restrict.php` | FK `CASCADE` → `RESTRICT` | ya (kembali cascade) |

**Seeder:**

| File | Isi | Fase |
|---|---|---|
| `backend-laravel/database/seeders/LocationSeeder.php` **[BARU]** | `UNASSIGNED / Belum Ditentukan / is_active=true` | F1 |
| `backend-laravel/database/seeders/SettingSeeder.php` (diubah) | `book_copy_enabled=false`, `copy_photo_retention_days=1095` | F1 |

**Catatan:** migration 10 dan 11 adalah koreksi review (CR-2, HI-6) dan tidak ada di daftar struktur direktori aplikasi pada `04-BACKEND-AND-API-SPECIFICATION.md` §12, karena daftar itu hanya memuat file aplikasi, bukan file migration.

### 5.4 Route yang ditambah/diubah

**Ditambah (34, prefix `/api`):**

| # | Method | Path | Akses | Fase |
|---|---|---|---|---|
| 1 | GET | `/api/staff/book-copies` | staff | F5 |
| 2 | POST | `/api/staff/book-copies` | staff | F5 |
| 3 | POST | `/api/staff/book-copies/bulk` | staff | F5 |
| 4 | GET | `/api/staff/book-copies/{id}` | staff | F5 |
| 5 | PUT | `/api/staff/book-copies/{id}` | staff | F5 |
| 6 | PUT | `/api/staff/book-copies/{id}/condition` | staff | F5 |
| 7 | PUT | `/api/staff/book-copies/{id}/location` | staff | F5 |
| 8 | PUT | `/api/staff/book-copies/{id}/label` | staff | F5 |
| 9 | POST | `/api/staff/book-copies/{id}/retire` | admin | F5 |
| 10 | POST | `/api/staff/book-copies/{id}/mark-lost` | admin | F5 |
| 11 | POST | `/api/staff/book-copies/{id}/mark-found` | admin | F5 |
| 12 | DELETE | `/api/staff/book-copies/{id}` | admin | F5 |
| 13 | GET | `/api/staff/book-copies/{id}/events` | staff | F5 |
| 14 | GET | `/api/staff/locations` | staff | F5 |
| 15 | POST | `/api/staff/locations` | staff | F5 |
| 16 | PUT | `/api/staff/locations/{id}` | staff | F5 |
| 17 | DELETE | `/api/staff/locations/{id}` | admin | F5 |
| 18 | GET | `/api/staff/scan/resolve` | staff | F5 |
| 19 | POST | `/api/staff/scan/checkout` | staff | F5 |
| 20 | POST | `/api/staff/scan/checkin` | staff | F5 |
| 21 | GET | `/api/staff/inspections` | staff | F8 |
| 22 | POST | `/api/staff/inspections` | admin | F8 |
| 23 | GET | `/api/staff/inspections/{id}` | staff | F8 |
| 24 | POST | `/api/staff/inspections/{id}/start` | staff | F8 |
| 25 | POST | `/api/staff/inspections/{id}/scan` | staff | F8 |
| 26 | POST | `/api/staff/inspections/{id}/complete` | staff | F8 |
| 27 | GET | `/api/staff/inspections/{id}/missing` | staff | F8 |
| 28 | GET | `/api/staff/maintenance` | staff | F9 |
| 29 | POST | `/api/staff/maintenance` | staff | F9 |
| 30 | PUT | `/api/staff/maintenance/{id}` | staff | F9 |
| 31 | POST | `/api/staff/maintenance/{id}/close` | staff | F9 |
| 32 | GET | `/api/staff/labels/batch` | staff | F7 |
| 33 | POST | `/api/staff/labels/reprint` | staff | F7 |
| 34 | GET | `/api/staff/copy-audit` | admin | F5 |

**Ditambah non-CRUD:** `GET /api/health/copy` (F5), `GET /api/mobile/catalog/{id}/availability` (F5).

**Diubah (aditif saja):**

| Path lama | Perubahan | Fase |
|---|---|---|
| `GET /api/books` | Tambah `total_copies`, `available_copies`, `copies_summary` | F5 |
| `GET /api/books/{id}` | idem | F5 |
| `GET /api/books/popular`, `/new-arrivals` | idem | F5 |
| `GET /api/books/{id}/qr-code` | Terima `?copy_id=`; tanpa parameter → payload lama | F5 |
| `POST /api/books` | `isbn` tidak wajib; `stock` diabaikan setelah F11 | F5, F11 |
| `PUT /api/books/{id}` | idem | F5, F11 |
| `POST /api/borrowings` | Pilih eksemplar otomatis; respons tambah `book_copy` | F5 |
| `POST /api/borrowings/{id}/return` | Terima `outcome` + `condition_in`; hapus `decrement` | F5 |
| `POST /api/borrowings/scan-borrow` | Pakai `QrResolverService` | F5 |
| `POST /api/borrowings/scan-return` | Cocokkan `member_id` + `book_copy_id` | F5 |
| `GET /api/mobile/catalog/{id}` | Tambah `available_copies`; **tanpa** `copy_code` | F5 |
| `POST /api/mobile/borrowings/request` | Server memilih eksemplar; tidak menerima `book_copy_id` | F5 |
| `GET /api/reports` | `total_borrowed` dari `borrowed_count` | F5 |

### 5.5 Command & scheduler

| Command | Signature | Jadwal (WIB) | `--dry-run` | Fase |
|---|---|---|---|---|
| `books:backfill-copies` | `{--dry-run} {--chunk=100} {--limit=}` | manual | ya | F4 |
| `books:recalculate-stock` | `{--dry-run}` | 02:00 harian | ya | F4 |
| `copies:expire-reservations` | `{--dry-run}` | tiap 15 menit | ya | F4 |
| `inspections:flag-missing` | `{--dry-run}` | 03:00 harian | ya | F4 |
| `borrowings:mark-overdue` | `{--dry-run}` | 00:05 harian | ya | F4 |

Semua wajib `->withoutOverlapping()`, `->onOneServer()`, `->timezone('Asia/Jakarta')`, dan menulis `Cache::put('scheduler:last_run', ...)`.

**Perbaikan jadwal existing** di `backend-laravel/routes/console.php`:

```php
Schedule::command(SendBorrowingReminderNotifications::class)
    ->dailyAt('07:00')
    ->timezone('Asia/Jakarta')      // BARU
    ->withoutOverlapping()
    ->onOneServer();
```

---

## 6. File Change Blueprint — Web Dashboard

**Diubah:**

| Path | Perubahan | Fase |
|---|---|---|
| `web-staff-vite/src/router/index.ts` | Route `/copies`, `/copies/:id`, `/scan`, `/locations`, `/labels`, `/inspections`, `/inspections/:id/run`, `/maintenance` | F6–F9 |
| `web-staff-vite/src/views/index.ts` | Ekspor 8 view baru | F6–F9 |
| `web-staff-vite/src/components/layout/TheSidebar.vue` | 6 menu baru + filter role | F6–F9 |
| `web-staff-vite/src/types/index.ts` | Tipe `BookCopy`, `Location`, `CirculationStatus`, `CopyCondition`, `CopiesSummary`, `InspectionSession`, `CopyMaintenance` | F6 |
| `web-staff-vite/src/services/index.ts` | Ekspor 6 service baru | F6–F9 |
| `web-staff-vite/src/views/BooksView.vue` | Kolom eksemplar, hapus input stok | F6, F11 |
| `web-staff-vite/src/views/BookEditorView.vue` | Tab Eksemplar, `edition`, `internal_ref` | F6 |
| `web-staff-vite/src/views/TransactionsView.vue` | `copy_code` + form kondisi baru | F6 |
| `web-staff-vite/src/views/ConfirmationsView.vue` | `copy_code` + scan approve | F6 |
| `web-staff-vite/src/views/DashboardView.vue` | 2 kartu baru | F6 |
| `web-staff-vite/src/views/ReportsView.vue` | `available_copies` | F6 |
| `web-staff-vite/src/views/MembersView.vue` | Hapus password dari QR | F0 |
| `web-staff-vite/src/App.vue` | `initAuth()` sekali | F6 |
| `web-staff-vite/src/services/authService.ts` | Fallback 404/405 saja | F6 |
| `web-staff-vite/tsconfig.json` | `strictNullChecks: true` | F6 |
| `web-staff-vite/src/views/LoginView.vue` | Hapus demo credential (T-06) | F6 |

**Baru:**

| Path | Komponen/fungsi | Fase |
|---|---|---|
| `web-staff-vite/src/views/CopiesView.vue` | Daftar eksemplar | F6 |
| `web-staff-vite/src/views/CopyDetailView.vue` | Detail + riwayat | F6 |
| `web-staff-vite/src/views/ScanCenterView.vue` | Scan pinjam/kembali | F6 |
| `web-staff-vite/src/views/LocationsView.vue` | CRUD lokasi | F6 |
| `web-staff-vite/src/views/LabelPrintView.vue` | Cetak label | F7 |
| `web-staff-vite/src/views/InspectionsView.vue` | Daftar sesi | F8 |
| `web-staff-vite/src/views/InspectionRunView.vue` | Jalankan sesi | F8 |
| `web-staff-vite/src/views/MaintenanceView.vue` | Kasus perawatan | F9 |
| `web-staff-vite/src/components/copies/CopyStatusBadge.vue` | Badge status | F6 |
| `web-staff-vite/src/components/copies/CopyConditionBadge.vue` | Badge kondisi | F6 |
| `web-staff-vite/src/components/copies/CopySearchSelect.vue` | Pilih eksemplar | F6 |
| `web-staff-vite/src/components/copies/CopyPickerList.vue` | Keranjang scan | F6 |
| `web-staff-vite/src/components/scanner/QrScannerPanel.vue` | Kamera + manual + USB | F6 |
| `web-staff-vite/src/components/scanner/MemberLookup.vue` | Cari member | F6 |
| `web-staff-vite/src/components/returns/ConditionForm.vue` | Kondisi + `outcome` | F6 |
| `web-staff-vite/src/components/labels/LabelGrid.vue` | Grid A4 | F7 |
| `web-staff-vite/src/composables/useQrScanner.ts` | Debounce 1200 ms | F6 |
| `web-staff-vite/src/composables/useScannerInput.ts` | Keyboard wedge | F6 |
| `web-staff-vite/src/services/copyService.ts` | 13 endpoint | F6 |
| `web-staff-vite/src/services/locationService.ts` | CRUD lokasi | F6 |
| `web-staff-vite/src/services/scanService.ts` | 3 endpoint scan | F6 |
| `web-staff-vite/src/services/labelService.ts` | 2 endpoint label | F7 |
| `web-staff-vite/src/services/inspectionService.ts` | 7 endpoint inspeksi | F8 |
| `web-staff-vite/src/services/maintenanceService.ts` | 4 endpoint perawatan | F9 |

**Store/service:** tidak ada store Pinia baru. State scan cukup lokal di `ScanCenterView.vue`; `stores/auth.ts` tidak diubah selain pemakaian. `stores/mockData.ts` (735 baris) dihapus pada F6 (T-08).

**Router guard:** route baru memakai guard `auth` yang sudah ada; menu difilter per role di `TheSidebar.vue`. W-07 (guard menolak `petugas` ke `/users`) tetap berlaku.

---

## 7. File Change Blueprint — Android

**Diubah:**

| Path | Perubahan | Fase |
|---|---|---|
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/scanner/QRScannerScreen.kt` | Hapus `ScanMode.LOGIN` + `LoginDataContent` | F0 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/viewmodel/QrScannerViewModel.kt` | Hapus login scan; filter `memberId`; tolak `type=copy` | F0, F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/profile/ProfileScreen.kt` | Verifikasi QR tanpa password | F0 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/model/Book.kt` | `totalCopies`, `availableCopies`, `copiesSummary`, `displayAvailable` | F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/response/CatalogResponse.kt` | `available_copies` | F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/response/BorrowingResponse.kt` | 6 status + `UNKNOWN` | F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/detail/BookDetailScreen.kt` | Indikator ketersediaan | F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/home/HomeScreen.kt` | idem (kartu) | F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/history/HistoryScreen.kt` | Kondisi kembali | F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/screens/profile/HelpScreen.kt` | FAQ reservasi | F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/components/CameraQrScanner.kt` | Debounce + lifecycle | F10 |
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiConfig.kt` | Logging debug-only, base URL | F10 |
| `mobileandroid/app/build.gradle.kts` | `buildConfigField` | F10 |

**Baru:**

| Path | Isi | Fase |
|---|---|---|
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/model/CopiesSummary.kt` | 6 field ringkasan | F10 |
| `mobileandroid/app/src/test/java/com/pinjaminperpus/mobile_android/ScanModeTest.kt` | A-01 | F0 |
| `mobileandroid/app/src/test/java/com/pinjaminperpus/mobile_android/BorrowingStatusTest.kt` | A-04, A-05 | F10 |
| `mobileandroid/app/src/test/java/com/pinjaminperpus/mobile_android/QrPayloadTest.kt` | A-02, A-03, A-06 | F10 |

**Layar:** tidak ada layar baru. `BookDetailScreen`, `HomeScreen`, `HistoryScreen`, `QRScannerScreen`, `ProfileScreen`, `HelpScreen` diubah. Manajemen eksemplar, inspeksi, maintenance, cetak label **tidak** dibuat di mobile.

**ViewModel:** hanya `QrScannerViewModel`, `BookDetailViewModel` (field ketersediaan), `HomeViewModel` (idem), `BorrowingViewModel` (status baru) yang tersentuh.

**ApiService:** `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiService.kt` — tambah 1 fungsi (`getBookAvailability`). **Tidak** ada endpoint staff yang ditambahkan. `requestBorrow` tetap tanpa `book_copy_id` (M-1, ADR-009).

---

## 8. Migration & Data Cutover Plan

Ringkasan; detail di `03-DATABASE-AND-MIGRATION-DESIGN.md` §11.

| Tahap | Nama | Fase | Gerbang masuk | Gerbang keluar | Estimasi |
|---|---|---|---|---|---|
| 0 | Pre-flight audit (read-only) | sebelum F1 | backup ada | anomali 0.6 diketahui | 15 menit |
| 1 | Buat 7 tabel baru | F1 | F0 lulus | `migrate` sukses | < 1 menit |
| 2 | Kolom nullable | F1 | tahap 1 | `migrate` sukses | < 1 menit |
| 3 | Seed lokasi `UNASSIGNED` | F1 | tahap 2 | 1 baris lokasi | < 1 menit |
| 4 | Backfill `book_copies` | F4 | F3 lulus | V-1 = 0 selisih | < 1 menit (15 buku) / ~5 menit per 10.000 eksemplar |
| 5 | Backfill `borrowings.book_copy_id` | F4 | tahap 4 | V-2, V-3 = 0 | bergantung jumlah aktif |
| 6 | Rekonsiliasi `books.stock` | F4 | tahap 5 | V-4 = 0 | < 1 menit |
| 7 | Dual-write | F5 | V-1..V-8 | 1 rilis penuh tanpa error | 1 rilis |
| 8 | Verifikasi & cutover | F5 | flag siap | G-01..G-06 lulus | 1–2 jam manual |
| 9 | Pembersihan | F11 | 1–2 rilis stabil | semua test hijau | 1 rilis |

**Prasyarat (wajib):** backup penuh DB + storage; tidak ada deployment bersamaan; staf diberi briefing; GAP-06 dijawab atau diterima risikonya (`label_status = pending`).

**Rollback per tahap:** Tahap 1 → `DROP TABLE` 7 tabel. Tahap 2 → `DROP COLUMN`. Tahap 3 → `DELETE FROM locations WHERE code='UNASSIGNED'` bila belum direferensikan. Tahap 4 → hapus eksemplar + event dengan `notes = 'Hasil migrasi otomatis dari books.stock'`. Tahap 5 → `book_copy_id = NULL` + kembalikan status eksemplar. Tahap 6 → restore dari `_backup_books_stock`. Tahap 7 → flag `false`. Tahap 8 → ulangi verifikasi. Tahap 9 → deploy tag sebelumnya.

**Waktu:** tidak ada tahap yang memerlukan downtime bila dijalankan sesuai urutan.

**Cutover:** flag `book_copy_enabled` diubah ke `true` **hanya setelah** G-01..G-06 lulus, dan hanya untuk staff internal pada rilis pertama (R3).

---

## 9. Rollout & Feature Flag

| # | Rilis | Isi | Fase | Flag | Gerbang |
|---|---|---|---|---|---|
| R1 | Backend skema | 7 tabel, kolom nullable, seed lokasi | F1 | `false` | `migrate` + rollback teruji |
| R2 | Backend backfill | backfill + rekonsiliasi + accessor baru | F2–F4 | `false` | V-1..V-8 |
| R3 | Backend fitur | service, controller, endpoint | F5 | `true` untuk staff internal | G-01..G-06 |
| R4 | Web | halaman eksemplar, scan center | F6 | `true` | UAT-04, UAT-07 |
| R5 | Web label | cetak label | F7 | `true` | UAT-01..UAT-03 |
| R6 | Mobile | perbaikan QR, ketersediaan | F10 | `true` | A-01..A-07, UAT-11 |
| R7 | Pembersihan | hapus logika stok lama | F11 | `true` | semua test |

**Jangan** merilis R1+R3 bersamaan. Backfill harus selesai dan terverifikasi sebelum fitur aktif.

**Feature flag:**

```
setting: book_copy_enabled = false | true   (default: false)
```

| Nilai | Perilaku |
|---|---|
| `false` | Endpoint baru → 503 `FEATURE_DISABLED`. Perilaku lama penuh |
| `true` | Perilaku baru |

Dibaca via `Setting::getBool('book_copy_enabled')` — **bukan** `.env`. Tidak ada variabel `BOOK_COPY_ENABLED` di `.env`.

**Gerbang aktivasi (G-01..G-06):**

| # | Syarat | Verifikasi |
|---|---|---|
| G-01 | Backfill selesai | `books:backfill-copies --dry-run` melaporkan 0 |
| G-02 | Cache konsisten | `books:recalculate-stock --dry-run` selisih 0 |
| G-03 | Semua peminjaman aktif punya `book_copy_id` | query V-2 = 0 |
| G-04 | Scheduler berjalan | `last_scheduler_run` < 10 menit |
| G-05 | UAT-04, UAT-05, UAT-07 lulus | manual |
| G-06 | Backup terbaru < 24 jam | timestamp backup |

**Pemantauan pasca-aktivasi:** 24 jam pertama pantau error 500, `book_copy_events` bertambah, cache mismatch. Bila ada anomali → matikan flag.

---

## 10. Rollback

### 10.1 Rollback cepat (< 1 menit)

```
1. Set `setting book_copy_enabled = false`
2. Verifikasi katalog & peminjaman masih berfungsi
```

Data eksemplar tetap ada, tidak dipakai. Ini **selalu** langkah pertama, untuk semua fase F5–F11.

### 10.2 Rollback skema

Hanya bila belum ada data eksemplar manual:

```
1. Rollback Tahap 5, 4, 2, 1 (03-DATABASE-AND-MIGRATION-DESIGN.md §11)
2. Restore backup bila ragu
```

**Setelah** staff mulai mendaftarkan eksemplar baru, rollback skema berarti **kehilangan data**. Saat itu, restore dari backup adalah satu-satunya jalan.

### 10.3 Rollback klien

| Klien | Cara |
|---|---|
| Web | Deploy build sebelumnya (Vite menghasilkan aset statis) |
| Mobile | Tidak bisa rollback paksa; harus kompatibel mundur |

Karena itu mobile **tidak boleh** bergantung pada field yang bisa hilang. Semua field baru nullable dengan fallback.

### 10.4 Matriks rollback per fase

| Fase | Rollback | Batas aman |
|---|---|---|
| F0 | `git revert` | kapan pun |
| F1 | `migrate:rollback --step=11` | sebelum ada data eksemplar |
| F2 | `git revert` + flag `false` | sebelum F4; sesudahnya butuh restore |
| F3 | `git revert` | belum ada pemanggil |
| F4 | hapus hasil backfill + restore `stock` | sebelum staff input manual |
| F5 | flag `false` | kapan pun |
| F6–F9 | deploy build web lama + flag `false` | kapan pun |
| F10 | rilis patch (tidak bisa rollback paksa) | permanen |
| F11 | deploy tag sebelum F11 | kapan pun (data tidak berubah) |

---

## 11. Operasional Setelah Rilis

### 11.1 Timezone

**Temuan.**

| Item | Nilai | Bukti |
|---|---|---|
| `config/app.php` timezone | **`UTC`** | `'timezone' => 'UTC'` |
| Operasi perpustakaan | WIB (UTC+7) | konteks domain |
| Jadwal pengingat | `dailyAt('07:00')` | `backend-laravel/routes/console.php` |

Akibat nyata: `Schedule::command(SendBorrowingReminderNotifications::class)->dailyAt('07:00')` berjalan pukul **07:00 UTC = 14:00 WIB**, bukan 07:00 WIB. Ini bug **yang sudah ada di produksi**, bukan akibat desain baru.

**Dampak pada fitur eksemplar:**

| Fitur | Dampak bila timezone salah |
|---|---|
| `reserved_until` | Reservasi kedaluwarsa 7 jam lebih lambat/cepat |
| `due_date` | Jatuh tempo bergeser 1 hari untuk peminjaman sore hari |
| `lost_reported_at`, `retired_at` | Timestamp audit tidak cocok dengan kejadian nyata |
| `inspection_sessions.scheduled_date` | Sesi "hari ini" bisa tampil sebagai kemarin |
| Denda keterlambatan | `FineCalculatorService::buildLateCharge()` memakai `now()->startOfDay()` → selisih 1 hari |

**Rekomendasi: B — pertahankan UTC, eksplisitkan WIB di domain.** Mengubah `app.timezone` pada sistem berjalan akan menggeser semua timestamp historis 7 jam. [PERLU KEPUTUSAN PEMILIK] Bila data produksi `borrowings` masih kosong (seperti DB lokal: 15 buku, 0 peminjaman), opsi **A** (ubah ke `Asia/Jakarta`) jauh lebih murah dan sebaiknya diambil **sebelum** fitur rilis.

**Aturan implementasi:**

| # | Aturan |
|---|---|
| TZ-1 | Simpan semua timestamp dalam UTC |
| TZ-2 | Jangan menyimpan tanggal lokal sebagai `TIMESTAMP` — gunakan `DATE` untuk tanggal kalender |
| TZ-3 | Perbandingan "hari ini" wajib eksplisit: `now()->setTimezone('Asia/Jakarta')->startOfDay()` |
| TZ-4 | `Schedule` memakai `->timezone('Asia/Jakarta')` pada setiap command |
| TZ-5 | Tampilan klien mengonversi sendiri (web: `date-fns`; Android: `LocalDateTime`) |

**Perbaikan jadwal existing:**

```php
Schedule::command(SendBorrowingReminderNotifications::class)
    ->dailyAt('07:00')
    ->timezone('Asia/Jakarta')      // BARU
    ->withoutOverlapping()
    ->onOneServer();
```

### 11.2 Scheduler & deteksi mati

| Command | Jadwal (WIB) | Durasi est. | Idempoten | `--dry-run` |
|---|---|---|---|---|
| `copies:expire-reservations` | tiap 15 menit | < 1 s | ya | ya |
| `books:recalculate-stock` | 02:00 harian | < 5 s | ya | ya |
| `inspections:flag-missing` | 03:00 harian | < 5 s | ya | ya |
| `borrowings:mark-overdue` | 00:05 harian | < 5 s | ya | ya |

Prasyarat operasional: cron `* * * * * php artisan schedule:run` **harus** aktif.

Bila scheduler mati:

| Fitur | Akibat |
|---|---|
| Reservasi | Eksemplar terkunci `reserved` selamanya |
| Overdue | Status tidak pernah menjadi `overdue` |
| Investigasi | Eksemplar hilang tidak pernah ditandai |
| Cache stok | Drift tidak terdeteksi |

Mitigasi: `GET /api/health/copy` mengembalikan `last_scheduler_run` dan menandai `stale` bila > 10 menit.

Deteksi:

```sql
-- command terakhir menulis cache key
Cache::put('scheduler:last_run', now()->toIso8601String(), now()->addDay());
```

Health check membandingkan dengan `now()`.

### 11.3 Backup & uji pemulihan

| Item | Frekuensi | Retensi |
|---|---|---|
| Database | harian penuh + binlog | 30 hari |
| Storage foto kondisi | harian inkremental | 90 hari |
| Storage identitas (KTP/KTM) | harian inkremental | sesuai kebijakan |
| Konfigurasi (`.env`) | setiap perubahan | versi terkontrol |

Sebelum migrasi:

```
mysqldump --single-transaction --routines --triggers pinjaminperpus > backup_pre_migration.sql
```

| # | Test | Frekuensi |
|---|---|---|
| B-01 | Restore backup ke DB staging | bulanan |
| B-02 | Verifikasi jumlah baris `book_copies` setelah restore | bulanan |
| B-03 | Verifikasi file foto dapat diakses | bulanan |

Backup yang tidak pernah diuji **bukan** backup.

### 11.4 Storage, retensi, kompresi, disk penuh

| Jenis | Per unit | Volume/tahun (1.500 pinjam) |
|---|---|---|
| Foto bukti pengembalian | ~300 KB | ~450 MB |
| Foto maintenance | ~400 KB × 2 | ~10 MB |
| Foto inspeksi | ~250 KB | ~100 MB |
| **Total** | | **~560 MB/tahun** |

| Data | Retensi default | Setting |
|---|---|---|
| Foto kondisi | 3 tahun | `copy_photo_retention_days = 1095` |
| Foto maintenance | 3 tahun | idem |
| `book_copy_events` | permanen | — |
| `audit_logs` | 2 tahun | — |
| Log aplikasi | 30 hari | `config/logging.php` |

[PERLU KEPUTUSAN PEMILIK] GAP-08: retensi foto belum disepakati; angka di atas usulan.

| Aturan kompresi | Nilai |
|---|---|
| Format | JPEG kualitas 80 |
| Sisi terpanjang maks | 1600 px |
| Ukuran maks per file | 2 MB |
| Thumbnail | 200 px (opsional) |

Bila disk penuh saat upload foto:

| Perilaku | Detail |
|---|---|
| Upload foto kondisi | Transaksi **tetap** boleh jalan tanpa foto **hanya bila** foto tidak wajib |
| Foto wajib (turun ≥ 2 tingkat) | Transaksi ditolak 422 `PHOTOS_REQUIRED` |
| Transisi status tanpa foto | Tetap berjalan |

Kegagalan storage tidak boleh membuat perpustakaan berhenti melayani.

### 11.5 Monitoring harian

| Metrik | Ambang | Aksi |
|---|---|---|
| `last_scheduler_run` | > 10 menit | Periksa cron |
| Cache mismatch | > 0 | Rekonsiliasi |
| Reservasi kedaluwarsa belum diproses | > 10 | Jalankan command |
| Error 500 | > 1% | Investigasi |
| `book_copy_events` tidak bertambah saat ada pinjaman | 0 | **Kritis** — observer/service rusak |
| Disk usage | > 80% | Bersihkan/expand |
| Backup terakhir | > 24 jam | Periksa job backup |

### 11.6 Runbook insiden

**7.1 Eksemplar tidak bisa dipinjam padahal ada di rak**

```
1. Cek status: GET /staff/book-copies?search=<kode>
2. Bila circulation_status = reserved:
   - cek reserved_until; bila lewat → jalankan copies:expire-reservations
   - bila belum lewat → batalkan reservasi (staff)
3. Bila label_status = pending:
   - cetak & tempel label, lalu PUT .../label { applied }
4. Bila circulation_status = maintenance:
   - cek copy_maintenance terakhir; tutup bila sudah selesai
5. Bila circulation_status = lost:
   - verifikasi fisik, lalu mark-found (admin)
6. Bila ada borrowing aktif untuk eksemplar ini tapi buku ada di rak:
   - kemungkinan salah scan; cek riwayat
```

**7.2 Cache stok tidak cocok**

```
1. Jalankan: php artisan books:recalculate-stock --dry-run
2. Catat buku yang selisih
3. Periksa book_copies untuk buku tersebut
4. Jalankan tanpa --dry-run
5. Investigasi penyebab (observer tidak terpanggil? update manual di DB?)
```

**7.3 Reservasi menumpuk**

```
1. Cek: SELECT COUNT(*) FROM book_copies WHERE circulation_status='reserved' AND reserved_until < NOW();
2. Bila besar → scheduler mati
3. Jalankan manual: php artisan copies:expire-reservations
4. Periksa cron schedule:run
```

**7.4 Inspeksi menghasilkan banyak "tidak ditemukan"**

```
1. JANGAN langsung menandai lost
2. Periksa: berapa banyak yang statusnya on_loan? (normal, tidak di rak)
3. Periksa: apakah cakupan lokasi benar?
4. Periksa: apakah staf salah scan lokasi?
5. Verifikasi fisik sebelum tindakan apa pun
```

**7.5 QR massal tidak terbaca**

```
1. Cek kualitas cetak (dpi, ukuran QR)
2. Cek apakah stiker memakai laminasi yang memantulkan
3. Uji dengan 3 merek HP
4. Bila tetap gagal → perbesar QR ke 35 mm, cetak ulang
5. Sementara: input kode manual tetap berfungsi
```

### 11.7 SOP, pelatihan, biaya, risiko operasional

**Kebutuhan operasional baru:**

| # | Kebutuhan | Alasan |
|---|---|---|
| O-01 | Cron `schedule:run` aktif | 4 command baru |
| O-02 | Akses ke printer A4 untuk staff | Cetak label |
| O-03 | Stok kertas stiker | Operasional fisik |
| O-04 | Scanner USB (opsional) | Mempercepat scan di meja |
| O-05 | SOP penempelan stiker | Mencegah label tertukar |
| O-06 | SOP stock opname | Mencegah panik saat banyak "tidak ditemukan" |
| O-07 | SOP retire eksemplar | Mencegah penghapusan data nyata |

**SOP minimum (non-teknis):**

| # | SOP | Isi |
|---|---|---|
| S-01 | Registrasi eksemplar baru | Terima buku → input → cetak label → tempel → tandai applied |
| S-02 | Peminjaman di meja | Scan kartu → scan buku → proses → serahkan |
| S-03 | Pengembalian | Scan buku → periksa kondisi → konfirmasi → taruh di rak |
| S-04 | Stock opname | Buka sesi → scan rak per rak → selesaikan → tindak lanjut |
| S-05 | Kerusakan | Buka kasus → perbaiki → tutup → kembalikan ke rak |
| S-06 | Kehilangan | Verifikasi 2 sesi → lapor admin → admin tandai lost |

**Pelatihan:**

| Peran | Materi | Durasi |
|---|---|---|
| Staff sirkulasi | S-02, S-03, scan center | 1 jam |
| Staff koleksi | S-01, S-04, S-05 | 2 jam |
| Admin | S-06, retire, laporan, audit | 1 jam |

Titik paling rawan kesalahan manusia:

1. Lupa menandai `label_status = applied` → buku tidak bisa dipinjam.
2. Menandai `lost` saat inspeksi karena tidak menemukan buku yang sedang dipinjam.
3. Mengisi denda kerusakan tanpa bukti.
4. Retire eksemplar yang sebenarnya hanya salah rak.

**Biaya operasional tambahan:**

| Item | Perkiraan | Catatan |
|---|---|---|
| Kertas stiker A4 (10 label/lembar) | Rp 5.000–15.000/lembar | 10.000 eksemplar = 1.000 lembar |
| Tinta printer | Rp 300.000–600.000 | Tergantung printer |
| Scanner USB | Rp 250.000–600.000 | Opsional |
| Storage tambahan | ~1 GB/tahun | Kecil |
| Waktu penempelan stiker | ~30 detik/buku | 10.000 buku ≈ 83 jam kerja |

Penempelan stiker adalah **biaya terbesar** dan bersifat satu kali. Anggarkan sebagai proyek, bukan operasional rutin.

**Risiko operasional:**

| # | Risiko | Kemungkinan | Dampak | Mitigasi |
|---|---|---|---|---|
| RO-01 | Scheduler mati | sedang | tinggi | Health check + alert |
| RO-02 | Staf lupa menandai label applied | **tinggi** | sedang | Laporan "belum berlabel" + pengingat |
| RO-03 | Timezone UTC menggeser tanggal | **tinggi** | sedang | §11.1 |
| RO-04 | Stiker salah tempel | sedang | tinggi | SOP + event `label_mismatch` |
| RO-05 | Disk penuh | rendah | sedang | Monitoring + retensi |
| RO-06 | Backup tidak teruji | sedang | tinggi | Uji restore bulanan |
| RO-07 | Staff menandai lost terlalu cepat | sedang | tinggi | Guard 2 sesi + verifikasi admin |
| RO-08 | Printer tidak tersedia | sedang | rendah | Cetak ditunda; buku tetap bisa dipinjam setelah label ditempel |
| RO-09 | Rollback setelah data manual masuk | rendah | tinggi | Feature flag + backup |
| RO-10 | Pelatihan tidak dilakukan | sedang | tinggi | SOP + sesi wajib |

**Yang tidak dibutuhkan:** Redis/memcached (cache stok di kolom DB cukup), queue worker tambahan (transisi harus sinkron), read replica (skala kecil), container orchestration (deployment tunggal), monitoring berbayar (health check + log cukup).

---

## 12. Prioritas Implementasi

| Prioritas | Item | Alasan |
|---|---|---|
| **Must** | F0, F1, F2, F3, F4, F5 | Tanpa ini tidak ada model eksemplar |
| **Must** | F6 (daftar, detail, scan center) | Staff butuh antarmuka untuk memakai API |
| **Must** | F7 (label) | Tanpa label `applied`, eksemplar tidak bisa dipinjam (LB-03) |
| **Must** | F10 minimal (hapus QR login, ketersediaan) | Keamanan + akurasi katalog |
| **Should** | F8 (inspeksi) | Stock opname mencegah kehilangan tak terdeteksi |
| **Should** | F9 (maintenance) | Perawatan tanpa alur = status eksemplar nyangkut |
| **Should** | F11 (pembersihan) | Menghilangkan logika ganda; bisa ditunda 1–2 rilis |
| **Could** | `CopyAuditController` (audit lintas eksemplar) | Berguna, bukan penghalang |
| **Could** | `useScannerInput` (keyboard wedge) | Mempercepat, opsional |
| **Could** | Vitest (W-01..W-07) | Test frontend; butuh dependency baru (ADR-008) |
| **Won't (fase ini)** | Reservasi/waitlist judul | ADR-009: `reserved` hanya kunci 24 jam |
| **Won't** | Halaman eksemplar untuk member | Bukan domain member |
| **Won't** | Layar inspeksi/maintenance di mobile | Butuh tabel lebar + kamera terus-menerus |
| **Won't** | Library PDF baru | `jspdf` sudah ada |
| **Won't** | Dark mode, offline-first | Tidak diminta |

**Urutan nilai:** keamanan (F0) → data benar (F1–F4) → kemampuan staff (F5–F7) → akurasi koleksi (F8–F9) → pengalaman member (F10) → kebersihan kode (F11).

---

## 13. Gerbang Sebelum Implementasi

| # | Gerbang | Blokir apa |
|---|---|---|
| G-1 | **GAP-06 dijawab** — apakah `books.stock` akurat? | Kualitas data hasil backfill. Bila tidak akurat: backfill tetap jalan, semua eksemplar `label_status = pending`, verifikasi fisik manual |
| G-2 | **F0 selesai** — C-06, C-07, C-10, SEC-01 | Bug ini akan menutupi bug baru selama pengujian fitur eksemplar |
| G-3 | **Koneksi test MySQL** untuk I-10..I-14 dan I-27 | `phpunit.xml` memakai sqlite `:memory:`; `lockForUpdate()` no-op → test konkurensi lolos palsu |
| G-4 | **GAP-10 diverifikasi** — printer A4 laser tersedia | Tata letak label belum diuji pada perangkat nyata |
| G-5 | **Persetujuan pemilik** | Implementasi belum dimulai dan tidak akan dimulai tanpa persetujuan eksplisit |

**Verdict review: READY WITH CONDITIONS.**

Blueprint koheren secara internal: tidak ada kontradiksi enum, tidak ada jalur status buntu, setiap transisi punya guard dan event, setiap tabel punya alasan keberadaan, setiap error punya kode yang bisa dipetakan klien. Tiga temuan Critical ditutup dengan keputusan mengikat (ADR-011 `outcome`, ADR-012 `active_copy_id`, definisi ulang accessor `Book`).

Syarat yang harus dipenuhi lebih dulu:

1. **G-1 (GAP-06)** — satu-satunya pertanyaan bisnis yang masih memblokir migrasi data.
2. **G-2 (F0)** — empat bug penghalang diperbaiki sebelum skema disentuh.
3. **G-3 (MySQL test)** — tanpa ini, jaminan anti-double-loan tidak bisa dibuktikan.
4. **G-5 (persetujuan pemilik)** — tidak ada implementasi sebelum ini.

Bila G-1..G-3 terpenuhi, blueprint layak dijadikan acuan implementasi langsung (F1 → F11) oleh developer atau AI CLI.

**Pernyataan batas review:** review tidak mengeksekusi DDL, tidak membuat migration, tidak mengubah kode/konfigurasi/dependency. Seluruh perubahan hanya file Markdown. Angka performa, ukuran stiker, dan estimasi beban adalah **estimasi desain**, bukan benchmark. Data produksi tidak diakses; verifikasi hanya pada instance lokal (`books`=15, `borrowings`=0, `members`=2, `users`=4).

---

## 14. Estimasi Total & Asumsi

| Kelompok | Fase | Estimasi [ASUMSI] |
|---|---|---|
| Backend fondasi | F0–F4 | 8–11 hari |
| Backend fitur | F5 | 5–7 hari |
| Web | F6–F9 | 11–16 hari |
| Android | F10 | 2–3 hari |
| Pembersihan | F11 | 1–2 hari |
| **Total** | | **27–39 hari kerja** |

**Asumsi:**

1. Satu developer backend + satu frontend, full-time.
2. Volume data seperti audit: 15 buku, 0 peminjaman. Produksi harus dikalibrasi ulang.
3. Tidak ada perubahan requirement selama pengerjaan.
4. G-1..G-5 lulus sebelum F1 dimulai.
5. `jspdf` dan `BarcodeDetector` tersedia sesuai kondisi saat ini.
6. Tidak ada dependency baru (Vitest dan library PDF adalah keputusan terpisah).
7. Tidak ada downtime yang direncanakan.
8. Waktu UAT manual (1–2 jam per siklus) dihitung di dalam fase terkait.
9. Belum termasuk waktu penempelan stiker fisik (~83 jam kerja untuk 10.000 eksemplar).
10. Belum termasuk pelatihan staff (4 jam total per gelombang).

---

## 15. Yang Belum Diverifikasi

| # | Item | Status |
|---|---|---|
| 1 | Apakah `books.stock` di produksi akurat (GAP-06) | **[GAP]** belum dijawab |
| 2 | Format kode final `PIP-EX-XXXX-XXXX` vs `PIP-EX-{ULID}` (GAP-02) | **[PERLU KEPUTUSAN PEMILIK]** |
| 3 | Bolehkah `petugas` melakukan retire (GAP-01) | **[PERLU KEPUTUSAN PEMILIK]**; blueprint memilih admin |
| 4 | Format kode rak (GAP-07) | **[GAP]**; hanya `UNASSIGNED` yang di-seed |
| 5 | Retensi foto (GAP-08) | **[PERLU KEPUTUSAN PEMILIK]**; usulan 1095 hari |
| 6 | Ketersediaan printer A4 laser (GAP-10) | **[GAP]**; gerbang G-4 |
| 7 | Ukuran stiker & grid pada printer nyata | belum diuji; hanya spesifikasi |
| 8 | Perilaku `lockForUpdate()` di lingkungan test | belum diuji; gerbang G-3 |
| 9 | Apakah data produksi `borrowings` kosong | **[GAP]**; menentukan opsi timezone A vs B |
| 10 | Angka performa | estimasi desain, bukan benchmark |
| 11 | Nominal denda kerusakan | keputusan staff per kasus, bukan sistem |
| 12 | Kebutuhan Vitest | **[PERLU KEPUTUSAN PEMILIK]**; ADR-008 |
| 13 | Status `tester` di produksi | desain: ditolak; perlu verifikasi konfigurasi environment |
| 14 | Kesiapan staf mengikuti SOP baru | belum ada pelatihan |
| 15 | Kapasitas storage aktual | estimasi ~560 MB/tahun; belum diukur |

---

## Sumber yang Diserap

> Nama dokumen acuan mengikuti penomoran konsolidasi. Berkas lama yang setara dicantumkan dalam tanda kurung sebagai jejak asal, bukan sebagai rujukan utama.

- `README.md` — §5 (inti perubahan), §6 (F0..F11), §10 (setelah dokumen ini)
- `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` — §3 (arsitektur as-is), §4 (A-01..A-23), §5 (M-*), §6 (W-*), §7 (C-01..C-12), §8 (SEC-01..SEC-13), §9 (P-*), §10 (GAP-01..GAP-10) — konsolidasi `01-REPOSITORY-AUDIT.md`, `02-CURRENT-SYSTEM-ARCHITECTURE.md`, `16-SECURITY-AND-ACCESS-CONTROL.md` §2/§6.1, `17-PERFORMANCE-AND-SCALABILITY.md` §1/§2
- `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` — §2 (BR-*, RULE-*, konflik keputusan), §3 (model domain & state machine), §4 (alur bisnis), §5 (edge case E-01..E-28), §10 (aturan prioritas) — konsolidasi `03-BUSINESS-REQUIREMENTS.md` dan `04-REAL-WORLD-WORKFLOWS.md`, `05-BOOK-COPY-LIFECYCLE.md`
- `03-DATABASE-AND-MIGRATION-DESIGN.md` — §5 (strategi cache stok), §9 (index & kinerja), §11 (strategi migrasi data lama: prasyarat, tahap, rollback, estimasi), §12 (cutover & verifikasi V-1..V-8), §13 (anti-double-loan) — konsolidasi `06-DATABASE-ARCHITECTURE.md`, `07-DATABASE-ERD.md`, `08-DATA-MIGRATION-STRATEGY.md`
- `04-BACKEND-AND-API-SPECIFICATION.md` — §2 (model), §3 (service), §4 (controller), §5 (otorisasi), §6 (konkurensi & idempotensi), §7 (spesifikasi API), §8 (taksonomi error), §9 (logging & health check), §10 (integrasi modul existing), §11 (keamanan), §12 (struktur file backend), §13 (yang sengaja tidak dibuat) — konsolidasi `09-BACKEND-ARCHITECTURE.md` dan `10-API-SPECIFICATION.md`
- `05-APPLICATION-AND-DASHBOARD-UI-UX.md` — §3 (aplikasi Android), §4 (halaman web baru), §5 (perubahan halaman existing + perbaikan teknis wajib), §6 (komponen UI baru), §9 (QR & stiker), §10 (yang sengaja tidak dibuat) — konsolidasi `11-ANDROID-MOBILE-SPECIFICATION.md`, `12-WEB-DASHBOARD-SPECIFICATION.md`, `13-UI-COMPONENT-SPECIFICATION.md`
- `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` — §2 (kondisi fisik), §3 (inspeksi), §4 (pemeriksaan pengembalian), §5 (maintenance), §6 (rusak/hilang/tidak layak), §7 (perpindahan lokasi), §8 (audit trail), §11 (SOP non-teknis) — konsolidasi `05-BOOK-COPY-LIFECYCLE.md`, `14-QR-AND-STICKER-SPECIFICATION.md`, `15-INTEGRATION-SPECIFICATION.md`
- `07-TESTING-AND-QUALITY-ASSURANCE.md` — §5 (test feature/F-*), §6 (test migrasi/M-*), §7 (test frontend/W-*), §8 (test Android/A-*), §13 (test manual/UAT-*), §15 (Definition of Done), §16 (perintah) — konsolidasi `19-TESTING-STRATEGY.md`
- `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` — §2 (register risiko), §3 (C-01..C-12), §4 (temuan review), §5 (GAP), §6 (ADR-001..012), §9 (batasan), §10 (status kesiapan + G-1..G-5 + verdict) — konsolidasi `16-SECURITY-AND-ACCESS-CONTROL.md`, `20-OPERATIONAL-CONCERNS.md` §12, `21-ARCHITECTURE-DECISION-RECORDS.md`, `22-DESIGN-REVIEW.md`
- Verifikasi path aktual: `backend-laravel/app/**`, `backend-laravel/routes/api.php`, `backend-laravel/routes/console.php`, `backend-laravel/database/migrations/**`, `backend-laravel/database/seeders/**`, `web-staff-vite/src/**`, `mobileandroid/app/src/main/java/**`
