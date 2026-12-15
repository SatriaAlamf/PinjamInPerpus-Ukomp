# 06 — DATABASE ARCHITECTURE

Status: **DESIGN ONLY — tidak ada migration yang dibuat atau dijalankan.**
Target: MySQL 8 (InnoDB, `utf8mb4_unicode_ci`) — sama dengan database aktual `pinjaminperpus`.

---

## 1. Prinsip Skema

| # | Prinsip | Konsekuensi |
|---|---|---|
| P-1 | `books` tetap = **judul** (bibliografis) | Tidak ada perubahan peran tabel |
| P-2 | `book_copies` = **unit fisik** | Tabel baru, satu baris per buku di rak |
| P-3 | Kode eksemplar **imutabel** | `copy_code` tidak pernah di-`UPDATE` |
| P-4 | Riwayat tidak boleh hilang | `book_copy_events` append-only, `retired` bukan `DELETE` |
| P-5 | Nilai turunan boleh di-cache, tapi tidak boleh jadi sumber kebenaran | `books.stock` = cache |
| P-6 | Semua FK `ON DELETE RESTRICT` kecuali dinyatakan lain | Mencegah kehilangan riwayat |
| P-7 | Semua tabel baru punya `created_at`/`updated_at` kecuali log | Konsisten dengan Eloquent |
| P-8 | Nama kolom snake_case, tabel plural | Konsisten dengan 41 migration yang ada |

---

## 2. Daftar Objek Database

### 2.1 Tabel baru (7)

| Tabel | Peran | Perkiraan volume awal |
|---|---|---|
| `locations` | Master lokasi rak | < 200 baris |
| `book_copies` | Eksemplar fisik | = total `books.stock` (15 saat audit) |
| `book_copy_events` | Audit trail per eksemplar | tumbuh ~5–10× jumlah peminjaman |
| `inspection_sessions` | Sesi stock opname | beberapa per tahun |
| `copy_inspections` | Hasil scan per eksemplar per sesi | `copies × sessions` |
| `copy_maintenance` | Kasus perawatan | kecil |
| `audit_logs` | Audit lintas entitas (termasuk non-eksemplar) | sedang |

### 2.2 Tabel yang diubah (3)

| Tabel | Perubahan |
|---|---|
| `books` | `isbn` → nullable, drop unique, tambah index; tambah `edition`, `internal_ref` |
| `borrowings` | tambah `book_copy_id`, `condition_out`, `condition_in`, `loan_batch_id` + index |
| `fine_cases` | tambah `book_copy_id` + index |

### 2.3 Tabel yang **tidak** disentuh

`users`, `members`, `admins`, `guests`, `membership_types`, `membership_applications`, `categories`, `extension_requests`, `notifications`, `notification_logs`, `device_tokens`, `notification_preferences`, `banners`, `settings`, `fine_charges`, `fine_payments`, `fine_transactions`, `book_reviews`, `review_replies`, `review_likes`, `book_favorites`, `otp_codes`, `personal_access_tokens`, `cache`, `jobs`.

---

## 3. Definisi Tabel

### 3.1 `locations`

```sql
CREATE TABLE locations (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code          VARCHAR(20)  NOT NULL,           -- 'A-01-03'
    name          VARCHAR(100) NOT NULL,           -- 'Rak Fiksi Lantai 1'
    parent_id     BIGINT UNSIGNED NULL,            -- hierarki opsional (lantai → rak)
    floor         VARCHAR(20)  NULL,
    zone          VARCHAR(20)  NULL,
    shelf         VARCHAR(20)  NULL,
    description   VARCHAR(255) NULL,
    is_active     BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at    TIMESTAMP    NULL,
    updated_at    TIMESTAMP    NULL,
    UNIQUE KEY uq_locations_code (code),
    KEY idx_locations_parent (parent_id),
    KEY idx_locations_active (is_active),
    CONSTRAINT fk_locations_parent FOREIGN KEY (parent_id)
        REFERENCES locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Catatan:
- `code` adalah yang dicetak/ditampilkan. Format baku **OPEN QUESTION (GAP-07)**; desain hanya mensyaratkan `VARCHAR(20)` + unique.
- Hierarki dibuat opsional (`parent_id`) supaya tidak memaksa struktur yang belum disepakati.

### 3.2 `book_copies`

```sql
CREATE TABLE book_copies (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ulid                  CHAR(26)     NOT NULL,       -- identitas internal stabil
    copy_code             VARCHAR(24)  NOT NULL,       -- identitas manusia & QR
    book_id               BIGINT UNSIGNED NOT NULL,
    location_id           BIGINT UNSIGNED NULL,

    circulation_status    ENUM('pending_label','available','reserved','on_loan',
                               'maintenance','lost','retired')
                          NOT NULL DEFAULT 'pending_label',
    condition             ENUM('excellent','good','fair','poor','damaged')
                          NOT NULL DEFAULT 'good',
    label_status          ENUM('pending','printed','applied','damaged')
                          NOT NULL DEFAULT 'pending',

    reserved_until        TIMESTAMP    NULL,
    reserved_for_member_id BIGINT UNSIGNED NULL,

    acquired_at           DATE         NULL,
    acquisition_source    ENUM('purchase','donation','transfer','other') NULL,
    acquisition_price     INT UNSIGNED NULL,
    replacement_price     INT UNSIGNED NULL,           -- override books.replacement_price

    needs_investigation   BOOLEAN      NOT NULL DEFAULT FALSE,
    investigation_opened_at TIMESTAMP  NULL,

    lost_reported_at      TIMESTAMP    NULL,
    retired_at            TIMESTAMP    NULL,
    retired_reason        VARCHAR(255) NULL,
    last_inspected_at     TIMESTAMP    NULL,
    notes                 TEXT         NULL,

    created_by            BIGINT UNSIGNED NULL,
    created_at            TIMESTAMP    NULL,
    updated_at            TIMESTAMP    NULL,

    UNIQUE KEY uq_book_copies_code (copy_code),
    UNIQUE KEY uq_book_copies_ulid (ulid),
    KEY idx_book_copies_book_status (book_id, circulation_status),
    KEY idx_book_copies_status (circulation_status),
    KEY idx_book_copies_location (location_id),
    KEY idx_book_copies_reserved_until (reserved_until),
    KEY idx_book_copies_label (label_status),
    KEY idx_book_copies_investigation (needs_investigation),

    CONSTRAINT fk_book_copies_book FOREIGN KEY (book_id)
        REFERENCES books (id) ON DELETE RESTRICT,
    CONSTRAINT fk_book_copies_location FOREIGN KEY (location_id)
        REFERENCES locations (id) ON DELETE SET NULL,
    CONSTRAINT fk_book_copies_reserved_member FOREIGN KEY (reserved_for_member_id)
        REFERENCES members (id) ON DELETE SET NULL,
    CONSTRAINT fk_book_copies_created_by FOREIGN KEY (created_by)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Kenapa dua kolom identitas (`ulid` + `copy_code`)**

| Kolom | Dipakai untuk | Boleh berubah |
|---|---|---|
| `ulid` | referensi internal, relasi antar tabel, API JSON | tidak |
| `copy_code` | QR, stiker, input manual, komunikasi manusia | tidak |

Keduanya imutabel. `ulid` mencegah enumerasi ID sekuensial di endpoint publik; `copy_code` mencegah stiker 33 karakter yang tidak terbaca. Detail: ADR-001.

**Kenapa `needs_investigation` bukan tabel terpisah**

Doc 04 §8.2 menyebut "copy_investigation". Implementasi termurah: dua kolom boolean/timestamp yang di-set otomatis saat 2 sesi inspeksi berturut menghasilkan `not_found`. Ini menghindari tabel baru untuk sebuah flag + timestamp.

> `ponytail:` flag + timestamp, bukan tabel investigasi. Tambah tabel bila butuh riwayat tindak lanjut multi-langkah dengan PIC dan tenggat.

### 3.3 `book_copy_events`

```sql
CREATE TABLE book_copy_events (
    id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_copy_id  BIGINT UNSIGNED NOT NULL,
    event_type    VARCHAR(40)  NOT NULL,
    from_status   VARCHAR(20)  NULL,
    to_status     VARCHAR(20)  NULL,
    from_condition VARCHAR(20) NULL,
    to_condition  VARCHAR(20)  NULL,
    actor_id      BIGINT UNSIGNED NULL,
    actor_role    VARCHAR(20)  NULL,
    reason        VARCHAR(255) NULL,
    metadata      JSON         NULL,
    ip_address    VARCHAR(45)  NULL,
    created_at    TIMESTAMP    NULL,                   -- sengaja tanpa updated_at

    KEY idx_copy_events_copy_time (book_copy_id, created_at),
    KEY idx_copy_events_type (event_type),
    KEY idx_copy_events_actor (actor_id),
    KEY idx_copy_events_created (created_at),

    CONSTRAINT fk_copy_events_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE RESTRICT,
    CONSTRAINT fk_copy_events_actor FOREIGN KEY (actor_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Aturan:
- **Append-only.** Tidak ada `UPDATE`/`DELETE` dari aplikasi.
- `event_type` divalidasi di level aplikasi (PHP enum `BookCopyEventType`), bukan DB enum — supaya penambahan tipe tidak butuh migration.
- `metadata` menyimpan detail spesifik: `{"from_location_id":3,"to_location_id":7}`.

### 3.4 `inspection_sessions`

```sql
CREATE TABLE inspection_sessions (
    id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code              VARCHAR(24)  NOT NULL,
    name              VARCHAR(150) NOT NULL,
    scope_type        ENUM('all','category','location','custom') NOT NULL DEFAULT 'all',
    scope_category_id BIGINT UNSIGNED NULL,
    scope_location_id BIGINT UNSIGNED NULL,
    scheduled_date    DATE         NOT NULL,
    started_at        TIMESTAMP    NULL,
    completed_at      TIMESTAMP    NULL,
    status            ENUM('draft','scheduled','in_progress','completed',
                           'completed_with_gaps','cancelled')
                      NOT NULL DEFAULT 'draft',
    assigned_to       BIGINT UNSIGNED NULL,
    created_by        BIGINT UNSIGNED NOT NULL,
    notes             TEXT         NULL,
    created_at        TIMESTAMP    NULL,
    updated_at        TIMESTAMP    NULL,

    UNIQUE KEY uq_inspection_sessions_code (code),
    KEY idx_inspection_sessions_status (status),
    KEY idx_inspection_sessions_date (scheduled_date),
    KEY idx_inspection_sessions_assignee (assigned_to),

    CONSTRAINT fk_inspection_sessions_category FOREIGN KEY (scope_category_id)
        REFERENCES categories (id) ON DELETE SET NULL,
    CONSTRAINT fk_inspection_sessions_location FOREIGN KEY (scope_location_id)
        REFERENCES locations (id) ON DELETE SET NULL,
    CONSTRAINT fk_inspection_sessions_assignee FOREIGN KEY (assigned_to)
        REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_inspection_sessions_creator FOREIGN KEY (created_by)
        REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 3.5 `copy_inspections`

```sql
CREATE TABLE copy_inspections (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inspection_session_id BIGINT UNSIGNED NOT NULL,
    book_copy_id          BIGINT UNSIGNED NOT NULL,
    result                ENUM('found','not_found','skipped','damaged') NOT NULL,
    condition_observed    ENUM('excellent','good','fair','poor','damaged') NULL,
    location_observed_id  BIGINT UNSIGNED NULL,
    notes                 VARCHAR(255) NULL,
    photos                JSON         NULL,   -- path relatif, mis. ["copies/12/inspection-*.jpg"]
    inspected_by          BIGINT UNSIGNED NULL,
    inspected_at          TIMESTAMP    NOT NULL,
    created_at            TIMESTAMP    NULL,
    updated_at            TIMESTAMP    NULL,   -- diisi saat upsert scan ulang

    UNIQUE KEY uq_copy_inspections_session_copy (inspection_session_id, book_copy_id),
    KEY idx_copy_inspections_copy (book_copy_id, inspected_at),
    KEY idx_copy_inspections_result (result),

    CONSTRAINT fk_copy_inspections_session FOREIGN KEY (inspection_session_id)
        REFERENCES inspection_sessions (id) ON DELETE CASCADE,
    CONSTRAINT fk_copy_inspections_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE RESTRICT,
    CONSTRAINT fk_copy_inspections_location FOREIGN KEY (location_observed_id)
        REFERENCES locations (id) ON DELETE SET NULL,
    CONSTRAINT fk_copy_inspections_inspector FOREIGN KEY (inspected_by)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

`UNIQUE (session, copy)` menjamin idempotensi scan: scan ganda tidak menghasilkan dua baris (mendukung E-14).

### 3.6 `copy_maintenance`

```sql
CREATE TABLE copy_maintenance (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_copy_id   BIGINT UNSIGNED NOT NULL,
    source         ENUM('inspection','return','report','manual') NOT NULL DEFAULT 'manual',
    inspection_id  BIGINT UNSIGNED NULL,
    borrowing_id   BIGINT UNSIGNED NULL,
    severity       ENUM('minor','moderate','severe') NOT NULL DEFAULT 'minor',
    status         ENUM('reported','assessed','in_progress','completed',
                        'unrepairable','cancelled')
                   NOT NULL DEFAULT 'reported',
    action         ENUM('repair_internal','repair_external','replace','retire') NULL,
    description    TEXT         NULL,
    estimated_cost INT UNSIGNED NULL,
    actual_cost    INT UNSIGNED NULL,
    vendor         VARCHAR(150) NULL,
    pic_user_id    BIGINT UNSIGNED NULL,
    started_at     TIMESTAMP    NULL,
    completed_at   TIMESTAMP    NULL,
    photo_before   VARCHAR(255) NULL,
    photo_after    VARCHAR(255) NULL,
    created_by     BIGINT UNSIGNED NOT NULL,
    created_at     TIMESTAMP    NULL,
    updated_at     TIMESTAMP    NULL,

    KEY idx_copy_maintenance_copy (book_copy_id, status),
    KEY idx_copy_maintenance_status (status),
    KEY idx_copy_maintenance_pic (pic_user_id),

    CONSTRAINT fk_copy_maintenance_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE RESTRICT,
    CONSTRAINT fk_copy_maintenance_inspection FOREIGN KEY (inspection_id)
        REFERENCES copy_inspections (id) ON DELETE SET NULL,
    CONSTRAINT fk_copy_maintenance_borrowing FOREIGN KEY (borrowing_id)
        REFERENCES borrowings (id) ON DELETE SET NULL,
    CONSTRAINT fk_copy_maintenance_pic FOREIGN KEY (pic_user_id)
        REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_copy_maintenance_creator FOREIGN KEY (created_by)
        REFERENCES users (id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

### 3.7 `audit_logs`

```sql
CREATE TABLE audit_logs (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_id    BIGINT UNSIGNED NULL,
    actor_role  VARCHAR(20)  NULL,
    action      VARCHAR(60)  NOT NULL,          -- 'copy.retired', 'book.isbn_changed'
    entity_type VARCHAR(60)  NOT NULL,          -- 'book_copy', 'book', 'borrowing'
    entity_id   BIGINT UNSIGNED NOT NULL,
    before      JSON         NULL,
    after       JSON         NULL,
    reason      VARCHAR(255) NULL,
    ip_address  VARCHAR(45)  NULL,
    user_agent  VARCHAR(255) NULL,
    created_at  TIMESTAMP    NULL,

    KEY idx_audit_logs_entity (entity_type, entity_id),
    KEY idx_audit_logs_actor (actor_id),
    KEY idx_audit_logs_action (action),
    KEY idx_audit_logs_created (created_at),

    CONSTRAINT fk_audit_logs_actor FOREIGN KEY (actor_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Pembagian tanggung jawab audit:**

| Tabel | Isi | Kapan dipakai |
|---|---|---|
| `book_copy_events` | Domain event eksemplar | Riwayat yang **dilihat staff** di UI |
| `audit_logs` | Jejak keamanan & perubahan data sensitif | Investigasi, kepatuhan |

Keduanya ditulis untuk transisi besar (retire, lost, override). Untuk perubahan rutin (pinjam/kembali), cukup `book_copy_events`.

---

## 4. Perubahan Tabel Existing

### 4.1 `books`

```sql
-- 1) ISBN opsional & tidak unik (C-01)
ALTER TABLE books MODIFY isbn VARCHAR(20) NULL;
ALTER TABLE books DROP INDEX books_isbn_unique;   -- nama aktual diverifikasi saat implementasi
ALTER TABLE books ADD KEY idx_books_isbn (isbn);

-- 2) Kolom bibliografis tambahan
ALTER TABLE books ADD COLUMN edition VARCHAR(50) NULL AFTER publish_year;
ALTER TABLE books ADD COLUMN internal_ref VARCHAR(50) NULL AFTER isbn;
ALTER TABLE books ADD KEY idx_books_internal_ref (internal_ref);

-- 3) stock TETAP ADA sebagai cache (lihat §5)
```

> **Peringatan:** nama index unique aktual harus diverifikasi lewat `SHOW INDEX FROM books` sebelum migration ditulis. Jangan menebak nama constraint.

### 4.2 `borrowings`

```sql
ALTER TABLE borrowings
    ADD COLUMN book_copy_id   BIGINT UNSIGNED NULL AFTER book_id,
    ADD COLUMN loan_batch_id  CHAR(26) NULL AFTER book_copy_id,
    ADD COLUMN condition_out  ENUM('excellent','good','fair','poor','damaged') NULL,
    ADD COLUMN condition_in   ENUM('excellent','good','fair','poor','damaged') NULL;

ALTER TABLE borrowings
    ADD KEY idx_borrowings_copy_status (book_copy_id, status),
    ADD KEY idx_borrowings_batch (loan_batch_id),
    ADD KEY idx_borrowings_member_status (member_id, status),
    ADD CONSTRAINT fk_borrowings_book_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE RESTRICT;
```

- `book_copy_id` **nullable** agar data historis (0 baris saat audit, tapi produksi mungkin berbeda) tetap valid.
- `book_id` **dipertahankan** NOT NULL — denormalisasi sengaja supaya query laporan lama tidak pecah.
- `book_condition` **dipertahankan** untuk kompatibilitas. Pemetaan: `good|fair|poor|damaged` → `condition_in`; `lost` → `outcome = 'lost'` (bukan `condition_in`, lihat ADR-002).
- `condition_in` **tidak pernah** bernilai `lost`. Kehilangan adalah `book_copies.circulation_status = 'lost'`, bukan kondisi fisik.

**Pengaman double-loan di level DB (wajib).** Row lock saja bergantung pada setiap jalur kode memakai service. Tambahkan kolom turunan + unique index agar dua pinjaman aktif pada satu eksemplar mustahil di level storage:

```sql
ALTER TABLE borrowings
    ADD COLUMN active_copy_id BIGINT UNSIGNED
        GENERATED ALWAYS AS (
            IF(status IN ('pending','active','overdue','waiting_return'), book_copy_id, NULL)
        ) STORED,
    ADD UNIQUE KEY uq_borrowings_active_copy (active_copy_id);
```

`pending` ikut dikunci karena BL-01 menyatakan `pending` mereservasi eksemplar. Baris `returned`/`cancelled` menghasilkan `NULL`, sehingga banyak baris historis untuk eksemplar yang sama tetap sah (MySQL mengizinkan banyak `NULL` pada unique index).

- **Utang skema lama:** `borrowings.member_id` dan `borrowings.book_id` masih `ON DELETE CASCADE` (migration `2024_01_02_000004`). Menghapus member menghapus riwayat pinjam — bertentangan dengan P-4. Ubah keduanya menjadi `RESTRICT` pada migration yang sama, dan gunakan `members.is_active = false` untuk menonaktifkan anggota. Tanpa ini, `book_copy_events` tetap ada tetapi relasi peminjamnya hilang.

### 4.3 `fine_cases`

```sql
ALTER TABLE fine_cases
    ADD COLUMN book_copy_id BIGINT UNSIGNED NULL AFTER borrowing_id,
    ADD KEY idx_fine_cases_copy (book_copy_id),
    ADD CONSTRAINT fk_fine_cases_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE SET NULL;
```

Nullable + `SET NULL` karena denda harus tetap valid meski eksemplar kemudian di-retire.

---

## 5. Strategi `books.stock` (Cache Turunan)

`stock` **tidak dihapus**. Nilainya dipelihara otomatis.

| Kejadian | Efek pada `books.stock` |
|---|---|
| Eksemplar dibuat | `+1` |
| Eksemplar di-retire | `-1` |
| Eksemplar `lost` | tidak berubah (masih dihitung sebagai unit koleksi yang tidak tersedia) |
| Peminjaman | tidak berubah |

Definisi resmi:

```
stock            = COUNT(book_copies WHERE book_id = ? AND circulation_status != 'retired')
borrowed_count   = COUNT(book_copies WHERE book_id = ? AND circulation_status IN ('on_loan','reserved'))
available_stock  = COUNT(book_copies WHERE book_id = ? AND circulation_status = 'available')
```

**Hanya `stock` yang berupa kolom.** `borrowed_count` dan `available_stock` tetap **accessor**, tetapi isinya wajib diubah agar membaca `book_copies` — bukan `borrowings`. Ini bagian dari pekerjaan, bukan detail opsional: `available_stock` dipakai di 11 file backend (termasuk `BorrowingObserver.php:24`, `ReportController.php:166-179,412`, `Mobile\HomeController.php:41,53`, `Mobile\CatalogController.php`, `Mobile\FavoriteController.php`, dan guard `available_stock <= 0` di `BorrowingController.php:141` + `Mobile\BorrowingController.php:160`).

| Anggota `App\Models\Book` | Sebelum | Sesudah |
|---|---|---|
| `getBorrowedCountAttribute()` | `borrowings()->whereIn('status',[...])->count()` | `book_copies()->whereIn('circulation_status',['on_loan','reserved'])->count()` |
| `getAvailableStockAttribute()` | `max(0, stock - borrowed_count)` | `book_copies()->where('circulation_status','available')->count()` |
| `scopeAvailable()` | `whereRaw('stock > (SELECT COUNT(*) ...)')` | `whereHas('copies', fn($q) => $q->where('circulation_status','available'))` |

> **Perubahan perilaku yang disengaja:** `stock - borrowed_count` **tidak lagi sama dengan** `available_stock` ketika ada eksemplar `maintenance`, `lost`, atau `pending_label`. Karena itu `ReportController.php:179` (`total_borrowed = sum(stock) - sum(available_stock)`) harus diubah menjadi `sum(borrowed_count)`. Tanpa ini, laporan menghitung eksemplar rusak/hilang sebagai "dipinjam".

Implementasi: `BookCopyObserver` memanggil `Book::recalculateStock()` di `created`/`updated`/`deleted`. Plus command rekonsiliasi `books:recalculate-stock` untuk pemeliharaan.

> Ini mempertahankan kontrak API lama (C-02) sekaligus menghilangkan `decrement()` manual (C-08).

---

## 6. Konvensi & Konsistensi

| Aspek | Keputusan |
|---|---|
| Engine | InnoDB (perlu transaksi + row lock) |
| Charset | `utf8mb4` / `utf8mb4_unicode_ci` |
| PK | `BIGINT UNSIGNED AUTO_INCREMENT` (konsisten dengan tabel existing) |
| Timestamp | `TIMESTAMP NULL`, diisi Eloquent |
| Boolean | `BOOLEAN` (tinyint(1)) |
| Uang | `INT UNSIGNED` (rupiah, tanpa desimal) — konsisten dengan `fine` & `replacement_price` |
| Enum | DB enum hanya untuk nilai yang stabil; nilai yang mungkin berkembang pakai `VARCHAR` |
| Soft delete | **Tidak dipakai** untuk `book_copies` — pakai `retired` |
| Nama FK | `fk_<tabel>_<relasi>` |
| Nama index | `idx_<tabel>_<kolom>` / `uq_<tabel>_<kolom>` |

### 6.1 Kenapa `VARCHAR` untuk `book_copy_events.event_type`

Menambah tipe event baru adalah perubahan rutin. DB enum memaksa `ALTER TABLE` (lock tabel). `VARCHAR(40)` + validasi PHP enum memberi keamanan tipe tanpa biaya migration.

---

## 7. Ukuran & Kinerja

| Tabel | Baris (est. 3 tahun) | Catatan |
|---|---|---|
| `book_copies` | 5.000–20.000 | kecil, aman di-index penuh |
| `book_copy_events` | 100.000–500.000 | terbesar; index `(book_copy_id, created_at)` cukup |
| `copy_inspections` | 50.000–200.000 | `UNIQUE(session, copy)` menjaga ukuran |
| `audit_logs` | 50.000–300.000 | pertimbangkan arsip tahunan |

**Query yang harus tetap cepat:**

| Query | Index yang dipakai |
|---|---|
| Katalog: hitung tersedia per judul | `idx_book_copies_book_status` |
| Scan QR | `uq_book_copies_code` |
| Daftar pinjaman aktif per eksemplar | `idx_borrowings_copy_status` |
| Reservasi kedaluwarsa | `idx_book_copies_reserved_until` |
| Riwayat eksemplar | `idx_copy_events_copy_time` |

**Larangan:** jangan menambahkan `COUNT(*)` subquery ke query katalog (seperti `Book::scopeAvailable()` sekarang). Gunakan cache `stock`/`borrowed_count`.

---

## 8. Integritas yang Tidak Bisa Dijamin Database

Beberapa aturan harus ditegakkan di aplikasi (tidak bisa constraint murni):

| Aturan | Alasan tidak bisa di DB |
|---|---|
| Satu eksemplar tidak boleh punya 2 borrowing aktif | Butuh partial unique index; MySQL tidak mendukung |
| `condition = damaged` ⇒ `circulation_status = maintenance` | CHECK constraint dengan kolom lain rapuh; lebih jelas di service |
| `retired_reason` wajib saat `retired_at` terisi | CHECK bisa, tapi pesan error buruk |
| Reservasi hanya untuk satu member | Butuh logika waktu (`reserved_until`) |

Penegakan: `BookCopyService` + `BookCopyObserver`. Diuji lewat test yang dijelaskan di `19-TESTING-STRATEGY.md`.

---

## 9. Urutan Migration yang Disarankan

| # | Migration | Isi |
|---|---|---|
| 1 | `create_locations_table` | tabel `locations` |
| 2 | `create_book_copies_table` | tabel `book_copies` |
| 3 | `create_book_copy_events_table` | tabel event |
| 4 | `create_inspection_tables` | `inspection_sessions` + `copy_inspections` |
| 5 | `create_copy_maintenance_table` | tabel maintenance |
| 6 | `create_audit_logs_table` | tabel audit |
| 7 | `alter_books_for_copies` | ISBN nullable, `edition`, `internal_ref` |
| 8 | `alter_borrowings_for_copies` | `book_copy_id`, `condition_out/in`, `loan_batch_id` |
| 9 | `alter_fine_cases_for_copies` | `book_copy_id` |
| 10 | `seed_locations_default` (opsional) | lokasi default |

Detail backfill & rollback: `08-DATA-MIGRATION-STRATEGY.md`.

---

## 10. Catatan untuk Implementer

1. **Jangan** menambahkan kolom `book_copies.stock`. Stok bukan properti eksemplar.
2. **Jangan** memakai `books.stock` sebagai input. Hanya output cache.
3. **Jangan** menghapus `borrowings.book_id`. Banyak query laporan bergantung padanya.
4. Semua nama constraint di dokumen ini adalah **usulan**. Verifikasi nama aktual sebelum `DROP INDEX`.
5. Timezone: `config/app.php` = `UTC`. Simpan `TIMESTAMP` dalam UTC, tampilkan dalam WIB. Jangan menyimpan tanggal lokal sebagai `TIMESTAMP`.
