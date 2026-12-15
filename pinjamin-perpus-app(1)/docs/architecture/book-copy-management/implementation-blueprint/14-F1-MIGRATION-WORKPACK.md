# 14 — F1 Migration Workpack
## Book Copy Management — PinjamIn Perpus

> **Status:** dokumen kerja untuk fase **F1 (Database Preparation)**.
> **Belum ada file migration yang dibuat.** Dokumen ini menetapkan urutan, isi, verifikasi, dan rollback agar implementer dapat mengeksekusi tanpa menebak.
> **Prasyarat:** `12` (keputusan) selesai; `13` §3 audit staging dijalankan; backup teruji.

---

## 1. Batas F1

| Termasuk F1 | **Tidak** termasuk F1 |
|---|---|
| 6 tabel baru | backfill data (F2) |
| 2 tabel diubah (`borrowings`, `fine_cases`) | endpoint/route (F4) |
| Model + relasi | permission seeder (F4) |
| Factory + `LocationSeeder` | UI (F6–F8) |
| Test skema | test domain/transisi (F3) |
| Verifikasi & rollback | cutover (F10) |

**Aturan F1-01.** F1 tidak boleh mengubah satu baris data lama. Hanya `CREATE TABLE` dan `ADD COLUMN NULL`.
**Aturan F1-02.** Semua migration wajib punya `down()` yang benar dan diuji di staging.
**Aturan F1-03.** F1 harus lulus di MySQL 8 dan SQLite (test suite repo memakai SQLite).

---

## 2. Urutan Migration

| # | File | Membuat/Mengubah | Bergantung pada | Reversibel | Catatan SQLite | Risiko |
|---|---|---|---|---|---|---|
| M1 | `2026_12_01_000001_create_locations_table.php` | `locations` | — | ya | aman | rendah |
| M2 | `2026_12_01_000002_create_book_copies_table.php` | `book_copies` | M1, `books`, `users` | ya | aman | sedang (enum & unique) |
| M3 | `2026_12_01_000003_create_book_copy_events_table.php` | `book_copy_events` | M2, `users` | ya | aman | rendah |
| M4 | `2026_12_01_000004_create_inspection_sessions_table.php` | `inspection_sessions` | `categories`, M1, `users` | ya | aman | rendah |
| M5 | `2026_12_01_000005_create_copy_inspections_table.php` | `copy_inspections` | M2, M4, M1, `users` | ya | aman | rendah |
| M6 | `2026_12_01_000006_create_copy_maintenance_table.php` | `copy_maintenance` | M2, M5, `borrowings`, `users` | ya | aman | rendah |
| M7 | `2026_12_01_000007_add_copy_columns_to_borrowings.php` | alter `borrowings` | M2 | ya | **guard** generated column & FK | **tinggi** |
| M8 | `2026_12_01_000008_add_copy_id_to_fine_cases.php` | alter `fine_cases` | M2 | ya | guard FK | sedang |

**Aturan F1-04.** Urutan tidak boleh diubah. M7 harus setelah M2 karena FK `book_copy_id`.
**Aturan F1-05.** M7 dan M8 memakai `Schema::hasColumn()` guard seperti pola migration repo (`2026_11_16_000001_add_hybrid_service_columns_to_circulation_tables.php`) agar aman dijalankan ulang pada DB parsial.

---

## 3. Spesifikasi per Migration

### M1 — `locations`

| Item | Isi |
|---|---|
| Kolom | `id`, `code` VARCHAR(20) unique, `name` VARCHAR(100), `parent_id` nullable FK self `nullOnDelete`, `floor` VARCHAR(20) null, `zone` VARCHAR(20) null, `shelf` VARCHAR(20) null, `description` VARCHAR(255) null, `is_active` boolean default true, timestamps |
| Index | `uq_locations_code`, `(parent_id)`, `(is_active)` |
| Down | `dropIfExists('locations')` setelah FK parent (otomatis) |
| Verifikasi | `SHOW CREATE TABLE locations` → unique `code`, FK parent |
| Seeder | `LocationSeeder` insert `UNASSIGNED` idempotent (`updateOrCreate`) |

### M2 — `book_copies`

| Item | Isi |
|---|---|
| Kolom wajib | `ulid` CHAR(26) unique, `copy_code` VARCHAR(24) unique, `book_id` FK RESTRICT, `copy_seq` SMALLINT UNSIGNED, `location_id` nullable FK `nullOnDelete`, `created_by` nullable FK `nullOnDelete` |
| Enum status | `pending_label, available, on_loan, maintenance, lost, retired` — **tanpa `reserved`** |
| Enum kondisi | `excellent, good, fair, poor, damaged` |
| Enum label | `pending, printed, applied, damaged` |
| Operasional | `acquired_at` date null, `acquisition_source` enum null, `acquisition_price` int null, `replacement_price` int null, `needs_investigation` bool default false, `investigation_opened_at` ts null, `lost_reported_at` ts null, `retired_at` ts null, `retired_reason` varchar(255) null, `last_inspected_at` ts null, `notes` text null |
| Unique | `(copy_code)`, `(ulid)`, `(book_id, copy_seq)` |
| Index | `(book_id, circulation_status)`, `(circulation_status)`, `(condition)`, `(location_id)`, `(label_status)`, `(needs_investigation)` |
| CHECK | `retired_at IS NULL OR retired_reason IS NOT NULL` (MySQL 8; skip SQLite) |
| Down | `dropIfExists('book_copies')` |

**Aturan F1-06.** Tidak ada kolom `reserved_until`, `reserved_for_member_id`, atau `stock`.
**Aturan F1-07.** `copy_seq` wajib; `copy_code` unik; keduanya tidak boleh diubah aplikasi (dijaga model, bukan DB).

### M3 — `book_copy_events`

| Item | Isi |
|---|---|
| Kolom | `book_copy_id` FK RESTRICT, `event_type` VARCHAR(40), `from_status`/`to_status` VARCHAR(20) null, `from_condition`/`to_condition` VARCHAR(20) null, `actor_id` nullable FK `nullOnDelete`, `actor_role` VARCHAR(20) null, `reason` VARCHAR(255) null, `metadata` JSON null, `ip_address` VARCHAR(45) null, `created_at` timestamp null |
| Index | `(book_copy_id, created_at)`, `(event_type)`, `(actor_id)`, `(created_at)` |
| Tanpa | `updated_at` (append-only) |
| Down | `dropIfExists('book_copy_events')` |

### M4 — `inspection_sessions`

| Item | Isi |
|---|---|
| Kolom | `code` VARCHAR(24) unique, `name` VARCHAR(150), `scope_type` enum, `scope_category_id`/`scope_location_id`/`assigned_to` nullable FK, `scheduled_date` date, `started_at`/`completed_at` ts null, `status` enum 6, `created_by` FK RESTRICT, `notes` text, timestamps |
| Index | `uq_inspection_sessions_code`, `(status)`, `(scheduled_date)`, `(assigned_to)` |
| Down | `dropIfExists('inspection_sessions')` |

### M5 — `copy_inspections`

| Item | Isi |
|---|---|
| Kolom | `inspection_session_id` FK CASCADE, `book_copy_id` FK RESTRICT, `result` enum, `condition_observed` enum null, `location_observed_id` nullable FK, `notes` varchar(255), `photos` JSON, `inspected_by` nullable FK, `inspected_at` ts, timestamps |
| Unique | `(inspection_session_id, book_copy_id)` — idempotensi scan |
| Index | `(book_copy_id, inspected_at)`, `(result)` |
| Down | `dropIfExists('copy_inspections')` |

### M6 — `copy_maintenance`

| Item | Isi |
|---|---|
| Kolom | `book_copy_id` FK RESTRICT, `source` enum, `inspection_id`/`borrowing_id` nullable FK `nullOnDelete`, `severity` enum, `status` enum 6, `action` enum null, `description` text, `estimated_cost`/`actual_cost` int null, `vendor` varchar(150), `pic_user_id` nullable FK, `started_at`/`completed_at` ts null, `photo_before`/`photo_after` varchar(255), `created_by` FK RESTRICT, timestamps |
| Index | `(book_copy_id, status)`, `(status)`, `(pic_user_id)` |
| Down | `dropIfExists('copy_maintenance')` |

### M7 — Alter `borrowings` (paling berisiko)

| Item | Isi | MySQL | SQLite |
|---|---|---|---|
| `book_copy_id` | BIGINT UNSIGNED null, FK `RESTRICT`, index | ya | kolom + index; **FK di-skip** |
| `loan_batch_id` | CHAR(26) null, index | ya | ya |
| `checkout_key` | VARCHAR(64) null | ya | ya |
| `requested_copy_code` | VARCHAR(24) null (preferensi, **bukan** reservasi) | ya | ya |
| `outcome` | enum `returned_good, returned_damaged, lost, cancelled` null | ya | ya |
| `active_copy_id` | generated STORED: `CASE WHEN status IN ('pending','active','overdue','waiting_return') THEN book_copy_id ELSE NULL END` | ya | **skip** |
| Unique | `uq_borrowings_active_copy (active_copy_id)` | ya | **skip** |
| Unique | `uq_borrowings_checkout_item (checkout_key, book_copy_id)` | ya | ya (komposit nullable aman) |
| Index | `idx_borrowings_batch`, `idx_borrowings_copy` | ya | ya |
| Down | drop FK → unique → index → columns (urut) | ya | drop columns; generated tidak ada |

**Aturan F1-08.** `active_copy_id` **tidak** boleh dibuat sebagai kolom biasa; harus generated agar tidak bisa diisi manual.
**Aturan F1-09.** Baris `pending` sekarang tidak menahan slot karena `book_copy_id` NULL. `overdue`/`waiting_return` tetap menahan slot.
**Aturan F1-10.** Di SQLite, anti double-loan diuji di level service (bukan DB) — dicatat di `09` §5.
**Aturan F1-11.** `requested_copy_code` tidak punya FK/unique; ia hanya preferensi dan tidak boleh dipakai untuk mengambil keputusan ketersediaan.

**Contoh guard yang diharapkan (pola repo, bukan file final):**

```php
if (DB::getDriverName() !== 'sqlite' && !Schema::hasColumn('borrowings', 'active_copy_id')) {
    DB::statement("ALTER TABLE borrowings ADD COLUMN active_copy_id BIGINT UNSIGNED
        GENERATED ALWAYS AS (CASE WHEN status IN ('pending','active','overdue','waiting_return')
        THEN book_copy_id ELSE NULL END) STORED");
    DB::statement("ALTER TABLE borrowings ADD UNIQUE KEY uq_borrowings_active_copy (active_copy_id)");
}
```

### M8 — Alter `fine_cases`

| Item | Isi |
|---|---|
| Kolom | `book_copy_id` BIGINT UNSIGNED null |
| FK | `fk_fine_cases_copy` → `book_copies.id` `nullOnDelete` (guard SQLite) |
| Index | `(book_copy_id)` |
| Down | drop FK → index → column |

---

## 4. Model, Factory, Seeder (F1)

| File | Isi | Catatan |
|---|---|---|
| `app/Models/Location.php` | fillable, `hasMany(BookCopy)` | |
| `app/Models/BookCopy.php` | guarded identitas (`id, ulid, copy_code, copy_seq, book_id`), relasi lengkap, scope `available()`, accessor `isLoanable` | **tanpa** relasi reservasi |
| `app/Models/BookCopyEvent.php` | `$timestamps = false`, `created_at` saja, cast `metadata => array` | append-only |
| `app/Models/InspectionSession.php` | relasi `inspections()`, `assignedTo()` | |
| `app/Models/CopyInspection.php` | cast `photos => array` | |
| `app/Models/CopyMaintenance.php` | relasi `bookCopy()`, `inspection()`, `borrowing()` | |
| `app/Models/Book.php` | +`copies()`; `available_stock` dihitung dari copies (fallback ke rumus lama bila belum ada copies) | kompatibilitas |
| `app/Models/Borrowing.php` | +`bookCopy()`, `requested_copy_code` fillable, `outcome` cast | |
| `app/Models/FineCase.php` | +`bookCopy()` | |
| `database/factories/BookCopyFactory.php` | state default `pending_label` | test |
| `database/factories/LocationFactory.php` | kode unik | test |
| `database/seeders/LocationSeeder.php` | `UNASSIGNED` idempotent | wajib |

**Aturan F1-12.** Tidak ada perubahan pada `AuditLogger`, `LoanService`, `FineManagementService` di F1. Perubahan itu milik F3–F5.
**Aturan F1-13.** Accessor `Book::available_stock` wajib mempertahankan hasil lama bila `book_copies` kosong (agar katalog tidak berubah selama F1).

---

## 5. Runbook Eksekusi

### 5.1 Lokal (developer)

```bash
cd backend-laravel

# 1. pastikan DB lokal bersih / sinkron
php artisan migrate:status

# 2. review SQL tanpa mengeksekusi
php artisan migrate --pretend

# 3. eksekusi
php artisan migrate

# 4. seeder lokasi
php artisan db:seed --class=LocationSeeder

# 5. smoke test skema
php artisan test --filter=CopySchemaTest
```

**Output yang diharapkan:** 8 migration `DONE`, tidak ada error `duplicate column`/`foreign key`.

### 5.2 Staging

```bash
# 0. WAJIB: backup + checksum + uji restore (lihat 13 §2)
# 1. review
php artisan migrate --pretend
# 2. eksekusi tanpa interaktif
php artisan migrate --force
# 3. seeder
php artisan db:seed --class=LocationSeeder --force
# 4. verifikasi skema (bagian 6)
```

**Aturan F1-14.** Jangan jalankan `migrate:fresh` di staging/produksi.
**Aturan F1-15.** Bila satu migration gagal, **jangan** lanjut. Rollback step terakhir, perbaiki, ulangi.

### 5.3 Bukti yang disimpan

| Bukti | Cara |
|---|---|
| Daftar migration | `php artisan migrate:status` (screenshot) |
| Struktur tabel | `SHOW CREATE TABLE ...` untuk 6 tabel + 2 alter |
| Index | `SHOW INDEX FROM ...` |
| Waktu eksekusi | catat mulai/selesai |
| Log error | kosong |

---

## 6. Verifikasi Pasca-Migration

### 6.1 Tabel & kolom

```sql
SHOW TABLES LIKE 'book_copies';
SHOW TABLES LIKE 'book_copy_events';
SHOW TABLES LIKE 'inspection_sessions';
SHOW TABLES LIKE 'copy_inspections';
SHOW TABLES LIKE 'copy_maintenance';
SHOW TABLES LIKE 'locations';
```

```sql
SHOW COLUMNS FROM book_copies;
-- harapan: circulation_status = enum 6 nilai, TANPA 'reserved'
-- harapan: TIDAK ADA reserved_until / reserved_for_member_id
```

```sql
SHOW COLUMNS FROM borrowings LIKE 'book_copy_id';
SHOW COLUMNS FROM borrowings LIKE 'loan_batch_id';
SHOW COLUMNS FROM borrowings LIKE 'requested_copy_code';
SHOW COLUMNS FROM borrowings LIKE 'outcome';
SHOW COLUMNS FROM borrowings LIKE 'active_copy_id';
SHOW COLUMNS FROM fine_cases LIKE 'book_copy_id';
```

### 6.2 Generated column & unique

```sql
SELECT column_name, extra, generation_expression
FROM information_schema.columns
WHERE table_schema = DATABASE() AND table_name = 'borrowings'
  AND column_name = 'active_copy_id';
-- harapan: extra mengandung 'STORED GENERATED'
```

```sql
SHOW INDEX FROM borrowings WHERE Key_name IN
  ('uq_borrowings_active_copy','uq_borrowings_checkout_item');
SHOW INDEX FROM book_copies WHERE Key_name IN
  ('uq_book_copies_code','uq_book_copies_ulid','uq_book_copies_book_seq');
```

### 6.3 Foreign key

```sql
SELECT constraint_name, referenced_table_name, delete_rule
FROM information_schema.referential_constraints
WHERE constraint_schema = DATABASE()
  AND table_name IN ('book_copies','borrowings','fine_cases','copy_inspections','copy_maintenance');
```

### 6.4 Bukti tidak ada perubahan data

```sql
SELECT COUNT(*) FROM books;
SELECT COUNT(*) FROM borrowings;
SELECT COUNT(*) FROM members;
```

Angka harus sama dengan sebelum migration (catat di awal).

---

## 7. Rollback

### 7.1 Urutan

```
M8 → M7 → M6 → M5 → M4 → M3 → M2 → M1
```

```bash
php artisan migrate:rollback --step=8
```

**Aturan F1-16.** Bila F2 sudah berjalan, rollback F1 **tidak** boleh menghapus `book_copy_events` yang berisi hasil verifikasi fisik (lihat `03` §11.9). Hentikan fitur, jangan hapus riwayat.

### 7.2 Verifikasi rollback

```sql
SHOW TABLES LIKE 'book_copies';         -- kosong
SHOW COLUMNS FROM borrowings LIKE 'book_copy_id';  -- kosong
SELECT COUNT(*) FROM borrowings;        -- sama seperti sebelum F1
```

### 7.3 Uji rollback wajib

- [ ] Rollback penuh di staging
- [ ] Migrasi ulang setelah rollback (idempoten)
- [ ] Tidak ada error FK saat rollback M7

---

## 8. Test Skema (F1)

| Test | Harapan |
|---|---|
| `test_locations_table_exists` | tabel + unique code |
| `test_book_copies_columns_match_spec` | kolom wajib ada; `reserved_*` **tidak** ada |
| `test_book_copies_status_enum_has_six_values` | enum tanpa `reserved` |
| `test_book_copies_unique_copy_code` | duplikat ditolak |
| `test_book_copies_unique_book_seq` | duplikat ditolak |
| `test_book_copy_events_table_append_only_shape` | tanpa `updated_at` |
| `test_inspection_sessions_and_inspections_exist` | tabel + unique (session, copy) |
| `test_copy_maintenance_fk_to_copy` | FK ada |
| `test_borrowings_has_copy_columns` | `book_copy_id`, `loan_batch_id`, `checkout_key`, `requested_copy_code`, `outcome` |
| `test_borrowings_active_copy_unique_mysql_only` | MySQL: unique; SQLite: skip |
| `test_fine_cases_has_book_copy_id` | kolom ada |
| `test_book_available_stock_falls_back_when_no_copies` | sama dengan rumus lama |
| `test_migrations_rollback_cleanly` | `migrate:rollback` lalu `migrate` sukses |

**Aturan F1-17.** Test skema memakai `Schema::hasColumn`/`hasTable`/`getColumnType`, bukan asumsi.

---

## 9. Definition of Done F1

- [ ] 8 migration dibuat dengan `down()` lengkap
- [ ] `migrate --pretend` direview
- [ ] `migrate` sukses di MySQL 8 lokal
- [ ] `php artisan test` sukses (SQLite) — minimal test skema
- [ ] `LocationSeeder` idempoten
- [ ] 6 model + relasi + guard identitas
- [ ] 2 factory + test skema
- [ ] `Book::available_stock` kompatibel (fallback)
- [ ] Verifikasi §6 lulus di staging
- [ ] Rollback drill §7 lulus
- [ ] Jumlah baris `books`/`borrowings`/`members` tidak berubah
- [ ] Tidak ada route/controller/service/UI yang berubah
- [ ] Bukti §5.3 tersimpan

---

## 10. Estimasi & Risiko

| Item | Estimasi |
|---|---|
| 8 migration | 1,5 hari |
| model + relasi | 1 hari |
| factory + seeder | 0,5 hari |
| test skema | 0,5 hari |
| verifikasi staging + rollback drill | 0,5 hari |
| **Total F1** | **≈ 4 hari kerja** |

| Risiko | Mitigasi |
|---|---|
| Generated column gagal di MySQL < 8.0.16 | cek versi di `13` §2 sebelum mulai |
| FK `book_copy_id` gagal karena data lama | kolom nullable, tanpa default; F1 tidak menyentuh data |
| `active_copy_id` unik bentrok dengan data lama | data lama `book_copy_id` NULL → tidak bentrok |
| SQLite tidak mendukung | guard driver + test service di F5 |
| Rollback M7 gagal karena urutan FK | drop FK sebelum kolom; uji drill |
| `available_stock` berubah saat F1 | fallback ke rumus lama selama `book_copies` kosong |

---

## 11. Yang Tidak Boleh Dilakukan di F1

- mengisi `book_copies` dari `books.stock` (itu **F2**, dan wajib `draft`)
- menambah permission/route (F4)
- mengubah `LoanService`/`FineManagementService` (F3–F5)
- mengubah UI apa pun (F6–F8)
- menghapus/merename kolom lama
- menjalankan `migrate:fresh` di staging/produksi
- membuat kolom `reserved_until` (sudah dihapus dari rancangan)

---

## 12. Setelah F1

1. Jalankan F2: `copies:backfill --mode=draft --dry-run` → review output (`13` §5).
2. Verifikasi V-1..V-5 (`13` §6).
3. Baru lanjut F3 (domain service + unit test).
