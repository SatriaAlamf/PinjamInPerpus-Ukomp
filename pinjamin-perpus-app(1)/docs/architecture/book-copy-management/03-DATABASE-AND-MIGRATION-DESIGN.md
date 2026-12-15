# 03 — DATABASE & MIGRATION DESIGN

> Bagian dari blueprint konsolidasi. **ANALYSIS & DESIGN ONLY** — tidak ada DDL, migration, atau perubahan DB yang dieksekusi.

Target: MySQL 8 (InnoDB, `utf8mb4_unicode_ci`) — sama dengan database aktual `pinjaminperpus`.

Dokumen ini menggabungkan desain skema, ERD, strategi migrasi, bagian performa yang menyangkut skema, dan temuan review yang mengubah skema (lihat `## Sumber yang Diserap`). Definisi perilaku status/kondisi/label ada di `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md`; kontrak endpoint ada di `04-BACKEND-AND-API-SPECIFICATION.md`; keputusan arsitektur ada di `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md`.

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

Prinsip tambahan yang mengikat seluruh dokumen ini:

| # | Prinsip | Konsekuensi |
|---|---|---|
| P-9 | Uang = `INT UNSIGNED` rupiah tanpa desimal | Konsisten dengan `fine` & `replacement_price` existing |
| P-10 | DB enum hanya untuk nilai stabil; nilai yang berkembang pakai `VARCHAR` | `book_copy_events.event_type` = `VARCHAR(40)` |
| P-11 | Tidak ada soft delete untuk eksemplar | `circulation_status = 'retired'` + `retired_at`/`retired_reason` |
| P-12 | Waktu disimpan UTC (`config/app.php` = `UTC`), ditampilkan WIB | Jangan menyimpan tanggal lokal sebagai `TIMESTAMP` |
| P-13 | Invarian kritis dijaga database bila memungkinkan | `uq_borrowings_active_copy` (§13) |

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

Perubahan tambahan pada `borrowings` yang berasal dari keputusan arsitektur (wajib, satu paket migration):

| Kolom / constraint | Sumber | Alasan |
|---|---|---|
| `outcome ENUM('returned','lost')` | ADR-011 | Jalur "hilang saat dipinjam" tidak bisa diekspresikan lewat `condition_in` |
| `active_copy_id` (generated stored) + `uq_borrowings_active_copy` | ADR-012 | Invarian satu pinjaman aktif per eksemplar di level storage |
| `member_id`, `book_id` FK → `ON DELETE RESTRICT` | HI-6 / P-4 | Menghapus member tidak boleh menghapus riwayat pinjam |

### 2.3 Tabel yang **tidak** disentuh

`users`, `members`, `admins`, `guests`, `membership_types`, `membership_applications`, `categories`, `extension_requests`, `notifications`, `notification_logs`, `device_tokens`, `notification_preferences`, `banners`, `settings`, `fine_charges`, `fine_payments`, `fine_transactions`, `book_reviews`, `review_replies`, `review_likes`, `book_favorites`, `otp_codes`, `personal_access_tokens`, `cache`, `jobs`.

Catatan: `categories` **direferensikan** oleh `inspection_sessions.scope_category_id` (FK baru), tetapi struktur tabelnya tidak berubah. `settings` hanya dipakai membaca flag `book_copy_enabled` (tanpa perubahan skema).

---

## 3. Definisi Tabel

Semua DDL di bawah adalah **usulan desain**, bukan migration yang sudah dibuat. Nama constraint adalah usulan; verifikasi nama aktual sebelum `DROP INDEX`.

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

**Kolom**

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | AUTO_INCREMENT | PK |
| `code` | VARCHAR(20) | tidak | — | Kode lokasi yang dicetak/ditampilkan |
| `name` | VARCHAR(100) | tidak | — | Nama ramah, mis. `Rak Fiksi Lantai 1` |
| `parent_id` | BIGINT UNSIGNED | ya | NULL | Hierarki opsional (lantai → rak) |
| `floor` | VARCHAR(20) | ya | NULL | Lantai |
| `zone` | VARCHAR(20) | ya | NULL | Zona/area |
| `shelf` | VARCHAR(20) | ya | NULL | Rak |
| `description` | VARCHAR(255) | ya | NULL | Catatan bebas |
| `is_active` | BOOLEAN | tidak | TRUE | Lokasi nonaktif tidak ditawarkan di form |
| `created_at` / `updated_at` | TIMESTAMP | ya | NULL | Diisi Eloquent |

**Unique / index / FK**

| Nama | Jenis | Kolom | Catatan |
|---|---|---|---|
| `PRIMARY` | PK | `id` | |
| `uq_locations_code` | UNIQUE | `code` | Kode tidak boleh duplikat |
| `idx_locations_parent` | KEY | `parent_id` | Traversal hierarki |
| `idx_locations_active` | KEY | `is_active` | Filter dropdown lokasi |
| `fk_locations_parent` | FK → `locations(id)` | `parent_id` | `ON DELETE SET NULL` (satu-satunya FK non-`RESTRICT` di tabel ini) |

**Catatan**
- `code` adalah yang dicetak/ditampilkan. Format baku **OPEN QUESTION (GAP-07)**; desain hanya mensyaratkan `VARCHAR(20)` + unique.
- Hierarki dibuat opsional (`parent_id`) supaya tidak memaksa struktur yang belum disepakati.
- Seed minimum migrasi: `('UNASSIGNED', 'Belum Ditentukan')` (§11.3 Tahap 3).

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

**Kolom**

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | AUTO_INCREMENT | PK |
| `ulid` | CHAR(26) | tidak | — | Identitas internal, imutabel |
| `copy_code` | VARCHAR(24) | tidak | — | Identitas QR/manusia, imutabel |
| `book_id` | BIGINT UNSIGNED | tidak | — | FK `books` |
| `location_id` | BIGINT UNSIGNED | ya | NULL | FK `locations` |
| `circulation_status` | ENUM 7 nilai | tidak | `pending_label` | Status sirkulasi |
| `condition` | ENUM 5 nilai | tidak | `good` | Kondisi fisik |
| `label_status` | ENUM 4 nilai | tidak | `pending` | Status stiker |
| `reserved_until` | TIMESTAMP | ya | NULL | Batas reservasi |
| `reserved_for_member_id` | BIGINT UNSIGNED | ya | NULL | FK `members` |
| `acquired_at` | DATE | ya | NULL | Tanggal pengadaan |
| `acquisition_source` | ENUM | ya | NULL | `purchase/donation/transfer/other` |
| `acquisition_price` | INT UNSIGNED | ya | NULL | Harga beli |
| `replacement_price` | INT UNSIGNED | ya | NULL | Override harga ganti |
| `needs_investigation` | BOOLEAN | tidak | FALSE | Flag hasil inspeksi berulang |
| `investigation_opened_at` | TIMESTAMP | ya | NULL | Kapan flag dibuka |
| `lost_reported_at` | TIMESTAMP | ya | NULL | Kapan dinyatakan hilang |
| `retired_at` | TIMESTAMP | ya | NULL | Kapan keluar koleksi |
| `retired_reason` | VARCHAR(255) | ya | NULL | Wajib bila `retired_at` terisi |
| `last_inspected_at` | TIMESTAMP | ya | NULL | Inspeksi terakhir |
| `notes` | TEXT | ya | NULL | Catatan bebas |
| `created_by` | BIGINT UNSIGNED | ya | NULL | FK `users` |
| `created_at` / `updated_at` | TIMESTAMP | ya | NULL | Diisi Eloquent |

**Unique / index / FK**

| Nama | Jenis | Kolom | Query yang dilayani |
|---|---|---|---|
| `PRIMARY` | PK | `id` | |
| `uq_book_copies_code` | UNIQUE | `copy_code` | Scan QR, input manual |
| `uq_book_copies_ulid` | UNIQUE | `ulid` | Lookup API |
| `idx_book_copies_book_status` | KEY | `(book_id, circulation_status)` | Katalog, ketersediaan per judul |
| `idx_book_copies_status` | KEY | `circulation_status` | Laporan per status |
| `idx_book_copies_location` | KEY | `location_id` | Daftar per rak |
| `idx_book_copies_reserved_until` | KEY | `reserved_until` | Scheduler reservasi kedaluwarsa |
| `idx_book_copies_label` | KEY | `label_status` | Daftar belum berlabel |
| `idx_book_copies_investigation` | KEY | `needs_investigation` | Daftar investigasi |
| `fk_book_copies_book` | FK → `books(id)` | `book_id` | `ON DELETE RESTRICT` |
| `fk_book_copies_location` | FK → `locations(id)` | `location_id` | `ON DELETE SET NULL` |
| `fk_book_copies_reserved_member` | FK → `members(id)` | `reserved_for_member_id` | `ON DELETE SET NULL` |
| `fk_book_copies_created_by` | FK → `users(id)` | `created_by` | `ON DELETE SET NULL` |

**Catatan**

**Kenapa dua kolom identitas (`ulid` + `copy_code`)**

| Kolom | Dipakai untuk | Boleh berubah |
|---|---|---|
| `ulid` | referensi internal, relasi antar tabel, API JSON | tidak |
| `copy_code` | QR, stiker, input manual, komunikasi manusia | tidak |

Keduanya imutabel. `ulid` mencegah enumerasi ID sekuensial di endpoint publik; `copy_code` mencegah stiker 33 karakter yang tidak terbaca. Detail: ADR-001 (`09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md`).

**Kenapa `needs_investigation` bukan tabel terpisah**

Workflow menyebut "copy_investigation" (lihat `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §4). Implementasi termurah: dua kolom boolean/timestamp yang di-set otomatis saat 2 sesi inspeksi berturut menghasilkan `not_found`. Ini menghindari tabel baru untuk sebuah flag + timestamp.

> `ponytail:` flag + timestamp, bukan tabel investigasi. Tambah tabel bila butuh riwayat tindak lanjut multi-langkah dengan PIC dan tenggat.

**Catatan lain**
- Tidak ada kolom `stock`. Stok bukan properti eksemplar.
- `circulation_status` = 7 nilai kanonik (termasuk `pending_label`). Daftar 6 nilai di dokumen lain adalah daftar parsial, bukan definisi berbeda.
- `retired` bersifat terminal; `copy_code` tidak pernah dipakai ulang.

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

**Kolom**

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | AUTO_INCREMENT | PK |
| `book_copy_id` | BIGINT UNSIGNED | tidak | — | FK |
| `event_type` | VARCHAR(40) | tidak | — | Divalidasi PHP enum, bukan DB enum |
| `from_status` | VARCHAR(20) | ya | NULL | Snapshot status sebelum |
| `to_status` | VARCHAR(20) | ya | NULL | Snapshot status sesudah |
| `from_condition` | VARCHAR(20) | ya | NULL | Snapshot kondisi sebelum |
| `to_condition` | VARCHAR(20) | ya | NULL | Snapshot kondisi sesudah |
| `actor_id` | BIGINT UNSIGNED | ya | NULL | NULL = sistem |
| `actor_role` | VARCHAR(20) | ya | NULL | Snapshot role saat aksi |
| `reason` | VARCHAR(255) | ya | NULL | Wajib untuk transisi manual tertentu |
| `metadata` | JSON | ya | NULL | Detail tambahan |
| `ip_address` | VARCHAR(45) | ya | NULL | IPv4/IPv6 |
| `created_at` | TIMESTAMP | ya | NULL | Tanpa `updated_at` |

**Unique / index / FK**

| Nama | Jenis | Kolom | Catatan |
|---|---|---|---|
| `PRIMARY` | PK | `id` | |
| `idx_copy_events_copy_time` | KEY | `(book_copy_id, created_at)` | Riwayat per eksemplar (range scan) |
| `idx_copy_events_type` | KEY | `event_type` | Filter laporan event |
| `idx_copy_events_actor` | KEY | `actor_id` | Audit per aktor |
| `idx_copy_events_created` | KEY | `created_at` | Retensi/arsip |
| `fk_copy_events_copy` | FK → `book_copies(id)` | `book_copy_id` | `ON DELETE RESTRICT` |
| `fk_copy_events_actor` | FK → `users(id)` | `actor_id` | `ON DELETE SET NULL` |

**Catatan (aturan tabel)**
- **Append-only.** Tidak ada `UPDATE`/`DELETE` dari aplikasi.
- `event_type` divalidasi di level aplikasi (PHP enum `BookCopyEventType`), bukan DB enum — supaya penambahan tipe tidak butuh migration.
- `metadata` menyimpan detail spesifik: `{"from_location_id":3,"to_location_id":7}`.
- Inspeksi pengembalian disimpan di `metadata.inspection` + `metadata.photos[]` pada event `returned` — tidak ada tabel `return_inspections`.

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

**Kolom**

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | AUTO_INCREMENT | PK |
| `code` | VARCHAR(24) | tidak | — | Unique, mis. `INS-2026-0001` |
| `name` | VARCHAR(150) | tidak | — | Nama sesi |
| `scope_type` | ENUM | tidak | `all` | `all/category/location/custom` |
| `scope_category_id` | BIGINT UNSIGNED | ya | NULL | FK `categories` |
| `scope_location_id` | BIGINT UNSIGNED | ya | NULL | FK `locations` |
| `scheduled_date` | DATE | tidak | — | Tanggal rencana |
| `started_at` | TIMESTAMP | ya | NULL | Mulai aktual |
| `completed_at` | TIMESTAMP | ya | NULL | Selesai aktual |
| `status` | ENUM 6 nilai | tidak | `draft` | `draft/scheduled/in_progress/completed/completed_with_gaps/cancelled` |
| `assigned_to` | BIGINT UNSIGNED | ya | NULL | FK `users` |
| `created_by` | BIGINT UNSIGNED | tidak | — | FK `users` |
| `notes` | TEXT | ya | NULL | Catatan sesi |
| `created_at` / `updated_at` | TIMESTAMP | ya | NULL | Diisi Eloquent |

**Unique / index / FK**

| Nama | Jenis | Kolom | Catatan |
|---|---|---|---|
| `PRIMARY` | PK | `id` | |
| `uq_inspection_sessions_code` | UNIQUE | `code` | |
| `idx_inspection_sessions_status` | KEY | `status` | Daftar sesi aktif |
| `idx_inspection_sessions_date` | KEY | `scheduled_date` | Kalender |
| `idx_inspection_sessions_assignee` | KEY | `assigned_to` | Tugas per staff |
| `fk_inspection_sessions_category` | FK → `categories(id)` | `scope_category_id` | `ON DELETE SET NULL` |
| `fk_inspection_sessions_location` | FK → `locations(id)` | `scope_location_id` | `ON DELETE SET NULL` |
| `fk_inspection_sessions_assignee` | FK → `users(id)` | `assigned_to` | `ON DELETE SET NULL` |
| `fk_inspection_sessions_creator` | FK → `users(id)` | `created_by` | `ON DELETE RESTRICT` |

**Catatan**
- `scope_type = custom` tidak memakai tabel target terpisah; daftar target dihitung saat sesi dimulai (lihat `04-BACKEND-AND-API-SPECIFICATION.md`).
- Progres sesi dihitung dari `COUNT` berkondisi, bukan menyimpan daftar target sebagai baris.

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

**Kolom**

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | AUTO_INCREMENT | PK |
| `inspection_session_id` | BIGINT UNSIGNED | tidak | — | FK, unique bersama `book_copy_id` |
| `book_copy_id` | BIGINT UNSIGNED | tidak | — | FK |
| `result` | ENUM | tidak | — | `found/not_found/skipped/damaged` |
| `condition_observed` | ENUM | ya | NULL | Kondisi saat diperiksa |
| `location_observed_id` | BIGINT UNSIGNED | ya | NULL | Lokasi aktual (deteksi salah rak) |
| `notes` | VARCHAR(255) | ya | NULL | Catatan pemeriksa |
| `photos` | JSON | ya | NULL | Path relatif, mis. `["copies/12/inspection-*.jpg"]` |
| `inspected_by` | BIGINT UNSIGNED | ya | NULL | FK `users` |
| `inspected_at` | TIMESTAMP | tidak | — | Waktu scan |
| `created_at` / `updated_at` | TIMESTAMP | ya | NULL | `updated_at` diisi saat scan ulang (upsert) |

**Unique / index / FK**

| Nama | Jenis | Kolom | Catatan |
|---|---|---|---|
| `PRIMARY` | PK | `id` | |
| `uq_copy_inspections_session_copy` | UNIQUE | `(inspection_session_id, book_copy_id)` | Idempotensi scan ganda |
| `idx_copy_inspections_copy` | KEY | `(book_copy_id, inspected_at)` | Riwayat inspeksi per eksemplar |
| `idx_copy_inspections_result` | KEY | `result` | Deteksi `not_found` 2 sesi |
| `fk_copy_inspections_session` | FK → `inspection_sessions(id)` | `inspection_session_id` | `ON DELETE CASCADE` (satu-satunya `CASCADE` di tabel baru) |
| `fk_copy_inspections_copy` | FK → `book_copies(id)` | `book_copy_id` | `ON DELETE RESTRICT` |
| `fk_copy_inspections_location` | FK → `locations(id)` | `location_observed_id` | `ON DELETE SET NULL` |
| `fk_copy_inspections_inspector` | FK → `users(id)` | `inspected_by` | `ON DELETE SET NULL` |

**Catatan**
- `UNIQUE (session, copy)` menjamin idempotensi scan: scan ganda tidak menghasilkan dua baris (mendukung edge case E-14).
- `photos` + `updated_at` ditambahkan setelah review (HI-5): DDL awal tidak punya tempat foto dan tidak punya `updated_at` meski dipakai `upsert`.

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

**Kolom**

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | AUTO_INCREMENT | PK |
| `book_copy_id` | BIGINT UNSIGNED | tidak | — | FK |
| `source` | ENUM | tidak | `manual` | `inspection/return/report/manual` |
| `inspection_id` | BIGINT UNSIGNED | ya | NULL | FK `copy_inspections` |
| `borrowing_id` | BIGINT UNSIGNED | ya | NULL | FK `borrowings` |
| `severity` | ENUM | tidak | `minor` | `minor/moderate/severe` |
| `status` | ENUM | tidak | `reported` | `reported/assessed/in_progress/completed/unrepairable/cancelled` |
| `action` | ENUM | ya | NULL | `repair_internal/repair_external/replace/retire` |
| `description` | TEXT | ya | NULL | Uraian kerusakan |
| `estimated_cost` | INT UNSIGNED | ya | NULL | Rupiah |
| `actual_cost` | INT UNSIGNED | ya | NULL | Rupiah |
| `vendor` | VARCHAR(150) | ya | NULL | Vendor perbaikan |
| `pic_user_id` | BIGINT UNSIGNED | ya | NULL | FK `users` |
| `started_at` | TIMESTAMP | ya | NULL | Mulai perbaikan |
| `completed_at` | TIMESTAMP | ya | NULL | Selesai perbaikan |
| `photo_before` | VARCHAR(255) | ya | NULL | Path storage |
| `photo_after` | VARCHAR(255) | ya | NULL | Path storage |
| `created_by` | BIGINT UNSIGNED | tidak | — | FK `users` |
| `created_at` / `updated_at` | TIMESTAMP | ya | NULL | Diisi Eloquent |

**Unique / index / FK**

| Nama | Jenis | Kolom | Catatan |
|---|---|---|---|
| `PRIMARY` | PK | `id` | |
| `idx_copy_maintenance_copy` | KEY | `(book_copy_id, status)` | Kasus terbuka per eksemplar |
| `idx_copy_maintenance_status` | KEY | `status` | Daftar kerja bengkel |
| `idx_copy_maintenance_pic` | KEY | `pic_user_id` | Beban per PIC |
| `fk_copy_maintenance_copy` | FK → `book_copies(id)` | `book_copy_id` | `ON DELETE RESTRICT` |
| `fk_copy_maintenance_inspection` | FK → `copy_inspections(id)` | `inspection_id` | `ON DELETE SET NULL` |
| `fk_copy_maintenance_borrowing` | FK → `borrowings(id)` | `borrowing_id` | `ON DELETE SET NULL` |
| `fk_copy_maintenance_pic` | FK → `users(id)` | `pic_user_id` | `ON DELETE SET NULL` |
| `fk_copy_maintenance_creator` | FK → `users(id)` | `created_by` | `ON DELETE RESTRICT` |

**Catatan**
- Tidak ada unique parsial "satu kasus terbuka per eksemplar". Dijaga di service (lihat §10).
- `action = retire` harus disertai perubahan `book_copies.circulation_status = 'retired'` + `retired_reason` dalam transaksi yang sama.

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

**Kolom**

| Kolom | Tipe | Null | Default | Keterangan |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | AUTO_INCREMENT | PK |
| `actor_id` | BIGINT UNSIGNED | ya | NULL | FK `users` |
| `actor_role` | VARCHAR(20) | ya | NULL | Snapshot role |
| `action` | VARCHAR(60) | tidak | — | `copy.retired`, `book.isbn_changed` |
| `entity_type` | VARCHAR(60) | tidak | — | `book_copy`, `book`, `borrowing` |
| `entity_id` | BIGINT UNSIGNED | tidak | — | ID entitas (tanpa FK, polimorfik) |
| `before` | JSON | ya | NULL | Snapshot sebelum |
| `after` | JSON | ya | NULL | Snapshot sesudah |
| `reason` | VARCHAR(255) | ya | NULL | Alasan perubahan |
| `ip_address` | VARCHAR(45) | ya | NULL | IPv4/IPv6 |
| `user_agent` | VARCHAR(255) | ya | NULL | Klien |
| `created_at` | TIMESTAMP | ya | NULL | Tanpa `updated_at` |

**Unique / index / FK**

| Nama | Jenis | Kolom | Catatan |
|---|---|---|---|
| `PRIMARY` | PK | `id` | |
| `idx_audit_logs_entity` | KEY | `(entity_type, entity_id)` | Riwayat satu entitas |
| `idx_audit_logs_actor` | KEY | `actor_id` | Audit per aktor |
| `idx_audit_logs_action` | KEY | `action` | Filter aksi |
| `idx_audit_logs_created` | KEY | `created_at` | Retensi/arsip |
| `fk_audit_logs_actor` | FK → `users(id)` | `actor_id` | `ON DELETE SET NULL` |

**Catatan — pembagian tanggung jawab audit**

| Tabel | Isi | Kapan dipakai |
|---|---|---|
| `book_copy_events` | Domain event eksemplar | Riwayat yang **dilihat staff** di UI |
| `audit_logs` | Jejak keamanan & perubahan data sensitif | Investigasi, kepatuhan |

Keduanya ditulis untuk transisi besar (retire, lost, override). Untuk perubahan rutin (pinjam/kembali), cukup `book_copy_events`.

`entity_id` sengaja **tanpa FK** (polimorfik lintas tabel) — integritasnya dijaga aplikasi.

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

| Kolom | Sebelum | Sesudah | Alasan |
|---|---|---|---|
| `isbn` | `VARCHAR NOT NULL UNIQUE` | `VARCHAR NULL`, index biasa | C-01, BR-BOOK-02 |
| `edition` | tidak ada | `VARCHAR(50) NULL` | BR-BOOK-01 |
| `internal_ref` | tidak ada | `VARCHAR(50) NULL` | Identitas lokal untuk buku tanpa ISBN |
| `stock` | sumber kebenaran | **cache turunan** | C-02 |
| `replacement_price` | ada | tetap | dipakai fallback denda |

Catatan:
- `DROP INDEX` harus memakai nama hasil `SHOW INDEX FROM books`; nama `books_isbn_unique` adalah **asumsi** (Laravel default `books_isbn_unique` untuk `->unique()`), bukan hasil verifikasi.
- `stock` tidak dihapus dan tidak boleh diisi manual dari form setelah flag aktif.
- Tidak ada perubahan pada `title`, `author`, `publisher`, `category_id`, `cover`, `synopsis`.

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
- `book_condition` **dipertahankan** untuk kompatibilitas. Pemetaan: `good|fair|poor|damaged` → `condition_in`; `lost` → `outcome = 'lost'` (bukan `condition_in`, lihat ADR-002/ADR-011).
- `condition_in` **tidak pernah** bernilai `lost`. Kehilangan adalah `book_copies.circulation_status = 'lost'`, bukan kondisi fisik.

**Kolom `outcome` (ADR-011) — belum ada di DDL sumber**

```sql
ALTER TABLE borrowings
    ADD COLUMN outcome ENUM('returned','lost') NULL AFTER condition_in;
```

| Nilai | `condition_in` | Efek |
|---|---|---|
| `returned` (default) | wajib, 5 nilai kondisi | kembali normal, denda kerusakan manual |
| `lost` | **harus NULL** | `book_copies.circulation_status = lost`, `fine_case` type `lost` otomatis |

**[GAP]** DDL `outcome` tidak tertulis di `06-DATABASE-ARCHITECTURE.md` §4.2, padahal domain nilainya sudah mengikat di ADR-011 dan `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §4. Kolom wajib masuk migration `alter_borrowings_for_copies`; nullable karena baris lama tidak punya nilai. Semantik `returned`/`lost` tidak boleh disimpan hanya di `condition_in`.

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

```sql
-- Perbaikan FK legacy (HI-6)
ALTER TABLE borrowings DROP FOREIGN KEY borrowings_member_id_foreign;
ALTER TABLE borrowings ADD CONSTRAINT fk_borrowings_member
    FOREIGN KEY (member_id) REFERENCES members (id) ON DELETE RESTRICT;

ALTER TABLE borrowings DROP FOREIGN KEY borrowings_book_id_foreign;
ALTER TABLE borrowings ADD CONSTRAINT fk_borrowings_book
    FOREIGN KEY (book_id) REFERENCES books (id) ON DELETE RESTRICT;
```

> Nama constraint legacy (`borrowings_member_id_foreign`, `borrowings_book_id_foreign`) adalah pola Laravel, **wajib diverifikasi** dengan `SHOW CREATE TABLE borrowings`.

| Kolom | Sebelum | Sesudah | Alasan |
|---|---|---|---|
| `book_copy_id` | tidak ada | `BIGINT NULL` FK | C-03 |
| `loan_batch_id` | tidak ada | `CHAR(26) NULL` | ADR-003 |
| `condition_out` | tidak ada | `ENUM NULL` | Dasar denda kerusakan |
| `condition_in` | tidak ada | `ENUM NULL` | Hasil pemeriksaan kembali |
| `outcome` | tidak ada | `ENUM('returned','lost') NULL` | ADR-011 |
| `active_copy_id` | tidak ada | `BIGINT GENERATED STORED NULL` + `UNIQUE` | Pengaman double-loan di level DB |
| `book_id` | `NOT NULL` | tetap `NOT NULL` | Denormalisasi sengaja |
| `book_condition` | enum 5 nilai | tetap (legacy) | Kompatibilitas; `lost` → outcome, bukan kondisi |
| `member_id` FK | `ON DELETE CASCADE` | `ON DELETE RESTRICT` | Riwayat pinjam tidak boleh terhapus |
| `book_id` FK | `ON DELETE CASCADE` | `ON DELETE RESTRICT` | Idem |

### 4.3 `fine_cases`

```sql
ALTER TABLE fine_cases
    ADD COLUMN book_copy_id BIGINT UNSIGNED NULL AFTER borrowing_id,
    ADD KEY idx_fine_cases_copy (book_copy_id),
    ADD CONSTRAINT fk_fine_cases_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE SET NULL;
```

| Kolom | Sebelum | Sesudah |
|---|---|---|
| `book_copy_id` | tidak ada | `BIGINT NULL` FK, `SET NULL` |

Nullable + `SET NULL` karena denda harus tetap valid meski eksemplar kemudian di-retire.

---

## 5. Strategi `books.stock` sebagai Cache Turunan (ADR-004)

Prinsip (ADR-004; rincian kinerja di §9):

```
book_copies  = sumber kebenaran
books.stock  = cache (dipelihara observer)
```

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

### 5.1 Yang di-cache dan yang tidak

| Nilai | Kolom | Pemelihara |
|---|---|---|
| `stock` | `books.stock` | `BookCopyObserver` |
| `borrowed_count` | **bukan cache** — accessor menghitung `book_copies` | accessor `Book::getBorrowedCountAttribute()` |
| `available_stock` | **bukan cache** — accessor menghitung `book_copies` | accessor `Book::getAvailableStockAttribute()` |

> Catatan koreksi: `borrowed_count` **tidak** dihitung sebagai `stock - available` karena `stock` mencakup `maintenance`/`lost`/`pending_label`. Keduanya dihitung langsung dari `circulation_status`. Bila profiling menunjukkan biaya terlalu tinggi, tambahkan kolom cache `available_copies` di `books` pada iterasi berikutnya (bukan sekarang).

### 5.2 Rekalkulasi (hitung absolut, bukan increment)

```php
class BookCopyObserver
{
    public function created(BookCopy $copy): void
    {
        $this->refresh($copy->book_id);
    }

    public function updated(BookCopy $copy): void
    {
        if ($copy->wasChanged(['circulation_status', 'book_id'])) {
            $this->refresh($copy->book_id);
            if ($copy->wasChanged('book_id')) {
                $this->refresh($copy->getOriginal('book_id'));
            }
        }
    }

    public function deleted(BookCopy $copy): void
    {
        $this->refresh($copy->book_id);
    }

    private function refresh(int $bookId): void
    {
        $stats = BookCopy::where('book_id', $bookId)
            ->selectRaw("
                COUNT(*) AS total,
                SUM(circulation_status != 'retired') AS stock,
                SUM(circulation_status = 'available') AS available,
                SUM(circulation_status IN ('on_loan','reserved')) AS borrowed
            ")
            ->first();

        Book::whereKey($bookId)->update([
            'stock' => (int) $stats->stock,
        ]);

        // borrowed_count / available_stock adalah accessor (§5.1), tidak ditulis ke DB.
    }
}
```

> **Jangan** memakai `$copy->book->increment('stock')`. Increment relatif akan drift bila ada operasi yang terlewat. Selalu **hitung ulang absolut**.

### 5.3 Biaya observer

| Operasi | Tambahan query |
|---|---|
| Buat 1 eksemplar | +1 `UPDATE books` |
| Pinjam | +1 `UPDATE books` |
| Kembali | +1 `UPDATE books` |
| Bulk 500 eksemplar | +1 `UPDATE books` (batch di akhir, bukan per baris) |

Untuk bulk: matikan observer sementara, hitung sekali di akhir.

```php
BookCopy::withoutEvents(function () use ($copies) {
    // insert massal
});
app(BookStockService::class)->recalculate($bookId);
```

### 5.4 Mitigasi drift

| # | Mitigasi |
|---|---|
| D-1 | Observer selalu hitung ulang absolut |
| D-2 | Command rekonsiliasi harian 02:00 |
| D-3 | Health check melaporkan `cache_mismatch_books` |
| D-4 | Test I-15..I-20 memverifikasi setiap perubahan |
| D-5 | Bulk memakai `withoutEvents` + satu rekalkulasi |

Alternatif yang ditolak: hapus `books.stock` (breaking change 3 klien), hitung `available_stock` on-the-fly (N+1), cache Redis (infrastruktur baru untuk masalah kolom DB), view MySQL (tidak bisa `UPDATE`), trigger MySQL (sulit di-debug).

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

Konsekuensi yang diterima:
- Nilai tidak valid bisa masuk lewat SQL manual/seeder. Mitigasi: satu-satunya jalur tulis adalah service + event dispatch; test memverifikasi tipe yang dikenal.
- Laporan harus memakai daftar tipe dari enum PHP, bukan `SHOW COLUMNS`.

### 6.2 Konsistensi enum

Semua nilai enum `circulation_status`/`condition`/`label_status` **harus** identik dengan `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §4. Bila ada perbedaan, definisi perilaku di dokumen itu yang menang; DDL di dokumen ini yang menyesuaikan.

### 6.3 Zona waktu

`config/app.php` = `UTC`. Simpan `TIMESTAMP` dalam UTC, tampilkan dalam WIB. Jangan menyimpan tanggal lokal sebagai `TIMESTAMP`. `scheduled_date` bertipe `DATE` (tanggal kalender, tanpa zona).

---

## 7. ERD

### 7.1 ERD Utama

```mermaid
erDiagram
    users ||--o| members : "punya profil"
    users ||--o| admins : "punya profil"
    users ||--o| guests : "punya profil"

    categories ||--o{ books : "mengelompokkan"
    categories ||--o{ inspection_sessions : "cakupan"

    books ||--o{ book_copies : "memiliki eksemplar"
    locations ||--o{ book_copies : "menyimpan"
    locations ||--o{ locations : "parent"
    members ||--o{ book_copies : "direservasi untuk"
    users ||--o{ book_copies : "membuat"

    members ||--o{ borrowings : "meminjam"
    books ||--o{ borrowings : "judul yang dipinjam"
    book_copies ||--o{ borrowings : "unit yang dipinjam"
    users ||--o{ borrowings : "diproses oleh"

    borrowings ||--o{ extension_requests : "perpanjangan"
    borrowings ||--o{ fine_cases : "menghasilkan denda"
    book_copies ||--o{ fine_cases : "unit terkena denda"

    fine_cases ||--o{ fine_charges : "rincian"
    fine_cases ||--o{ fine_transactions : "pembayaran"
    fine_transactions ||--o{ fine_payments : "cicilan"

    book_copies ||--o{ book_copy_events : "riwayat"
    book_copies ||--o{ copy_inspections : "diperiksa"
    inspection_sessions ||--o{ copy_inspections : "berisi"
    users ||--o{ inspection_sessions : "ditugaskan"
    users ||--o{ copy_inspections : "memeriksa"

    book_copies ||--o{ copy_maintenance : "dirawat"
    copy_inspections ||--o{ copy_maintenance : "memicu"
    borrowings ||--o{ copy_maintenance : "memicu"

    users ||--o{ audit_logs : "aktor"
    users ||--o{ book_copy_events : "aktor"

    books ||--o{ book_reviews : "diulas"
    members ||--o{ book_reviews : "menulis"
    books ||--o{ book_favorites : "difavoritkan"
    members ||--o{ book_favorites : "menyimpan"

    members ||--o{ notifications : "menerima"
    members ||--o{ device_tokens : "perangkat"
    membership_types ||--o{ members : "jenis"
```

### 7.2 Fokus Inti Copy Management

```mermaid
erDiagram
    books {
        bigint id PK
        varchar title
        varchar author
        varchar isbn "NULLABLE, non-unique"
        varchar edition "BARU"
        varchar internal_ref "BARU"
        int stock "CACHE turunan"
        int replacement_price
    }

    locations {
        bigint id PK
        varchar code UK
        varchar name
        bigint parent_id FK
        boolean is_active
    }

    book_copies {
        bigint id PK
        char ulid UK
        varchar copy_code UK
        bigint book_id FK
        bigint location_id FK
        enum circulation_status
        enum condition
        enum label_status
        timestamp reserved_until
        bigint reserved_for_member_id FK
        boolean needs_investigation
        timestamp lost_reported_at
        timestamp retired_at
        varchar retired_reason
    }

    book_copy_events {
        bigint id PK
        bigint book_copy_id FK
        varchar event_type
        varchar from_status
        varchar to_status
        bigint actor_id FK
        varchar reason
        json metadata
        timestamp created_at
    }

    inspection_sessions {
        bigint id PK
        varchar code UK
        enum scope_type
        date scheduled_date
        enum status
        bigint assigned_to FK
        bigint created_by FK
    }

    copy_inspections {
        bigint id PK
        bigint inspection_session_id FK
        bigint book_copy_id FK
        enum result
        enum condition_observed
        bigint location_observed_id FK
        timestamp inspected_at
    }

    copy_maintenance {
        bigint id PK
        bigint book_copy_id FK
        enum source
        enum severity
        enum status
        enum action
        int estimated_cost
        int actual_cost
        bigint pic_user_id FK
    }

    books ||--o{ book_copies : ""
    locations ||--o{ book_copies : ""
    book_copies ||--o{ book_copy_events : ""
    inspection_sessions ||--o{ copy_inspections : ""
    book_copies ||--o{ copy_inspections : ""
    book_copies ||--o{ copy_maintenance : ""
```

### 7.3 Kardinalitas & Aturan Relasi

| Relasi | Kardinalitas | Nullable | `ON DELETE` | Catatan |
|---|---|---|---|---|
| `books` → `book_copies` | 1 : N | tidak | `RESTRICT` | Judul tidak boleh dihapus bila punya eksemplar |
| `locations` → `book_copies` | 1 : N | ya | `SET NULL` | Eksemplar boleh belum punya lokasi |
| `locations` → `locations` | 1 : N | ya | `SET NULL` | Hierarki opsional |
| `book_copies` → `borrowings` | 1 : N | ya | `RESTRICT` | Data lama boleh `NULL` |
| `book_copies` → `book_copy_events` | 1 : N | tidak | `RESTRICT` | Riwayat tidak boleh hilang |
| `inspection_sessions` → `copy_inspections` | 1 : N | tidak | `CASCADE` | Hasil sesi ikut sesi |
| `book_copies` → `copy_inspections` | 1 : N | tidak | `RESTRICT` | |
| `book_copies` → `copy_maintenance` | 1 : N | tidak | `RESTRICT` | |
| `copy_inspections` → `copy_maintenance` | 1 : N | ya | `SET NULL` | |
| `borrowings` → `copy_maintenance` | 1 : N | ya | `SET NULL` | |
| `book_copies` → `fine_cases` | 1 : N | ya | `SET NULL` | Denda tetap valid meski eksemplar di-retire |
| `members` → `book_copies` (reserved) | 1 : N | ya | `SET NULL` | Reservasi batal bila member hilang |
| `users` → `audit_logs` | 1 : N | ya | `SET NULL` | Jejak tetap ada walau user dihapus |
| `members` → `borrowings` | 1 : N | tidak | `RESTRICT` (target) | **Ubah dari `CASCADE`**; riwayat pinjam tidak boleh ikut terhapus (P-4) |

### 7.4 Kamus Data Ringkas per Tabel Baru

#### 7.4.0 `locations`

| Kolom | Tipe | Null | Default | Deskripsi |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | auto | PK |
| `code` | VARCHAR(20) | tidak | — | Unique, kode yang dicetak |
| `name` | VARCHAR(100) | tidak | — | Nama lokasi |
| `parent_id` | BIGINT UNSIGNED | ya | NULL | FK `locations` (hierarki opsional) |
| `floor` | VARCHAR(20) | ya | NULL | Lantai |
| `zone` | VARCHAR(20) | ya | NULL | Zona |
| `shelf` | VARCHAR(20) | ya | NULL | Rak |
| `description` | VARCHAR(255) | ya | NULL | Catatan |
| `is_active` | BOOLEAN | tidak | TRUE | Status aktif |
| `created_at` / `updated_at` | TIMESTAMP | ya | NULL | |

#### 7.4.1 `book_copies`

| Kolom | Tipe | Null | Default | Deskripsi |
|---|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | auto | PK |
| `ulid` | CHAR(26) | tidak | — | Identitas internal, imutabel |
| `copy_code` | VARCHAR(24) | tidak | — | Identitas QR/manusia, imutabel |
| `book_id` | BIGINT UNSIGNED | tidak | — | FK `books` |
| `location_id` | BIGINT UNSIGNED | ya | NULL | FK `locations` |
| `circulation_status` | ENUM | tidak | `pending_label` | Status sirkulasi |
| `condition` | ENUM | tidak | `good` | Kondisi fisik |
| `label_status` | ENUM | tidak | `pending` | Status stiker |
| `reserved_until` | TIMESTAMP | ya | NULL | Batas reservasi |
| `reserved_for_member_id` | BIGINT UNSIGNED | ya | NULL | FK `members` |
| `acquired_at` | DATE | ya | NULL | Tanggal pengadaan |
| `acquisition_source` | ENUM | ya | NULL | `purchase/donation/transfer/other` |
| `acquisition_price` | INT UNSIGNED | ya | NULL | Harga beli |
| `replacement_price` | INT UNSIGNED | ya | NULL | Override harga ganti |
| `needs_investigation` | BOOLEAN | tidak | FALSE | Flag hasil inspeksi berulang |
| `investigation_opened_at` | TIMESTAMP | ya | NULL | |
| `lost_reported_at` | TIMESTAMP | ya | NULL | |
| `retired_at` | TIMESTAMP | ya | NULL | |
| `retired_reason` | VARCHAR(255) | ya | NULL | Wajib bila `retired_at` terisi |
| `last_inspected_at` | TIMESTAMP | ya | NULL | |
| `notes` | TEXT | ya | NULL | |
| `created_by` | BIGINT UNSIGNED | ya | NULL | FK `users` |
| `created_at` / `updated_at` | TIMESTAMP | ya | NULL | |

#### 7.4.2 `book_copy_events`

| Kolom | Tipe | Null | Deskripsi |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | PK |
| `book_copy_id` | BIGINT UNSIGNED | tidak | FK |
| `event_type` | VARCHAR(40) | tidak | Divalidasi PHP enum |
| `from_status` / `to_status` | VARCHAR(20) | ya | Snapshot status |
| `from_condition` / `to_condition` | VARCHAR(20) | ya | Snapshot kondisi |
| `actor_id` | BIGINT UNSIGNED | ya | NULL = sistem |
| `actor_role` | VARCHAR(20) | ya | Snapshot role saat aksi |
| `reason` | VARCHAR(255) | ya | Wajib untuk transisi manual tertentu |
| `metadata` | JSON | ya | Detail tambahan |
| `ip_address` | VARCHAR(45) | ya | IPv4/IPv6 |
| `created_at` | TIMESTAMP | ya | Tanpa `updated_at` |

#### 7.4.3 `inspection_sessions`

| Kolom | Tipe | Null | Deskripsi |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | PK |
| `code` | VARCHAR(24) | tidak | Unique, mis. `INS-2026-0001` |
| `name` | VARCHAR(150) | tidak | |
| `scope_type` | ENUM | tidak | `all/category/location/custom` |
| `scope_category_id` | BIGINT UNSIGNED | ya | FK `categories` |
| `scope_location_id` | BIGINT UNSIGNED | ya | FK `locations` |
| `scheduled_date` | DATE | tidak | |
| `started_at` / `completed_at` | TIMESTAMP | ya | |
| `status` | ENUM | tidak | `draft/scheduled/in_progress/completed/completed_with_gaps/cancelled` |
| `assigned_to` | BIGINT UNSIGNED | ya | FK `users` |
| `created_by` | BIGINT UNSIGNED | tidak | FK `users` |
| `notes` | TEXT | ya | |

#### 7.4.4 `copy_inspections`

| Kolom | Tipe | Null | Deskripsi |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | PK |
| `inspection_session_id` | BIGINT UNSIGNED | tidak | FK, unique bersama `book_copy_id` |
| `book_copy_id` | BIGINT UNSIGNED | tidak | FK |
| `result` | ENUM | tidak | `found/not_found/skipped/damaged` |
| `condition_observed` | ENUM | ya | Kondisi saat diperiksa |
| `location_observed_id` | BIGINT UNSIGNED | ya | Lokasi aktual (deteksi salah rak) |
| `notes` | VARCHAR(255) | ya | |
| `photos` | JSON | ya | Path relatif, mis. `["copies/12/inspection-*.jpg"]` |
| `inspected_by` | BIGINT UNSIGNED | ya | FK `users` |
| `inspected_at` | TIMESTAMP | tidak | |
| `created_at` / `updated_at` | TIMESTAMP | ya | `updated_at` diisi saat scan ulang (upsert) |

#### 7.4.5 `copy_maintenance`

| Kolom | Tipe | Null | Deskripsi |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | PK |
| `book_copy_id` | BIGINT UNSIGNED | tidak | FK |
| `source` | ENUM | tidak | `inspection/return/report/manual` |
| `inspection_id` | BIGINT UNSIGNED | ya | FK `copy_inspections` |
| `borrowing_id` | BIGINT UNSIGNED | ya | FK `borrowings` |
| `severity` | ENUM | tidak | `minor/moderate/severe` |
| `status` | ENUM | tidak | `reported/assessed/in_progress/completed/unrepairable/cancelled` |
| `action` | ENUM | ya | `repair_internal/repair_external/replace/retire` |
| `description` | TEXT | ya | |
| `estimated_cost` / `actual_cost` | INT UNSIGNED | ya | Rupiah |
| `vendor` | VARCHAR(150) | ya | |
| `pic_user_id` | BIGINT UNSIGNED | ya | FK `users` |
| `started_at` / `completed_at` | TIMESTAMP | ya | |
| `photo_before` / `photo_after` | VARCHAR(255) | ya | Path storage |
| `created_by` | BIGINT UNSIGNED | tidak | FK `users` |

#### 7.4.6 `audit_logs`

| Kolom | Tipe | Null | Deskripsi |
|---|---|---|---|
| `id` | BIGINT UNSIGNED | tidak | PK |
| `actor_id` | BIGINT UNSIGNED | ya | FK `users` |
| `actor_role` | VARCHAR(20) | ya | |
| `action` | VARCHAR(60) | tidak | `copy.retired`, dst. |
| `entity_type` | VARCHAR(60) | tidak | `book_copy`, `book`, `borrowing` |
| `entity_id` | BIGINT UNSIGNED | tidak | |
| `before` / `after` | JSON | ya | Diff |
| `reason` | VARCHAR(255) | ya | |
| `ip_address` / `user_agent` | VARCHAR | ya | |
| `created_at` | TIMESTAMP | ya | |

### 7.5 Diagram Alur Referensi (non-FK)

```
books.id
  ├── book_copies.book_id
  │     ├── borrowings.book_copy_id
  │     ├── book_copy_events.book_copy_id
  │     ├── copy_inspections.book_copy_id
  │     ├── copy_maintenance.book_copy_id
  │     └── fine_cases.book_copy_id
  └── borrowings.book_id  (jalur lama, tetap dipakai)

borrowings.id
  ├── extension_requests.borrowing_id
  ├── fine_cases.borrowing_id
  └── copy_maintenance.borrowing_id

inspection_sessions.id
  └── copy_inspections.inspection_session_id
        └── copy_maintenance.inspection_id
```

Jalur `borrowings.book_id` **wajib dipertahankan**: laporan lama dan klien lama membaca jalur ini. Menghapusnya akan memutus query yang tidak tahu `book_copy_id`.

---

## 8. Query Patokan

Semua query di bawah adalah target skema — harus didukung index yang ada di §9.

### 8.1 Ketersediaan per judul (menggantikan `scopeAvailable`)

```sql
SELECT b.*,
       COUNT(c.id) AS total_copies,
       SUM(c.circulation_status = 'available') AS available_copies,
       SUM(c.circulation_status IN ('on_loan','reserved')) AS borrowed_copies
FROM books b
LEFT JOIN book_copies c
       ON c.book_id = b.id
      AND c.circulation_status != 'retired'
GROUP BY b.id;
```

### 8.2 Riwayat lengkap satu eksemplar

```sql
SELECT e.*, u.name AS actor_name
FROM book_copy_events e
LEFT JOIN users u ON u.id = e.actor_id
WHERE e.book_copy_id = ?
ORDER BY e.created_at DESC;
```

### 8.3 Eksemplar yang harus ada di rak tapi belum discan

```sql
SELECT c.*
FROM book_copies c
LEFT JOIN copy_inspections i
       ON i.book_copy_id = c.id
      AND i.inspection_session_id = ?
WHERE c.circulation_status = 'available'
  AND c.label_status = 'applied'
  AND i.id IS NULL;
```

### 8.4 Deteksi eksemplar hilang (2 sesi berturut)

```sql
SELECT c.id, c.copy_code
FROM book_copies c
WHERE c.circulation_status = 'available'
  AND (
    SELECT COUNT(*) FROM copy_inspections i
    WHERE i.book_copy_id = c.id
      AND i.result = 'not_found'
      AND i.inspection_session_id IN (
        SELECT id FROM inspection_sessions
        WHERE status IN ('completed','completed_with_gaps')
        ORDER BY completed_at DESC LIMIT 2
      )
  ) = 2;
```

### 8.5 Reservasi kedaluwarsa

```sql
SELECT * FROM book_copies
WHERE circulation_status = 'reserved'
  AND reserved_until IS NOT NULL
  AND reserved_until < NOW();
```

Catatan query:
- §8.1 menghasilkan agregat; untuk paginasi katalog gunakan versi `selectSub` (§9.3) agar `GROUP BY` tidak memaksa full scan + temporary table pada 3.000 judul.
- §8.4 memakai subquery `IN (LIMIT 2)`; alternatif yang lebih cepat adalah mengambil 2 `inspection_session_id` terakhir di aplikasi lalu `COUNT(... IN (id1,id2))`. **[ASUMSI]** MySQL 8 mengizinkan `ORDER BY ... LIMIT` di dalam `IN`; bila optimizer menolak, pecah jadi dua query.

---

## 9. Index & Kinerja

### 9.1 Index yang wajib ada

| Tabel | Index | Query yang dilayani |
|---|---|---|
| `book_copies` | `uq_book_copies_code` | Scan QR |
| `book_copies` | `uq_book_copies_ulid` | Lookup API |
| `book_copies` | `idx_book_copies_book_status (book_id, circulation_status)` | Katalog, ketersediaan |
| `book_copies` | `idx_book_copies_status` | Laporan per status |
| `book_copies` | `idx_book_copies_reserved_until` | Scheduler kedaluwarsa |
| `book_copies` | `idx_book_copies_label` | Daftar belum berlabel |
| `book_copies` | `idx_book_copies_investigation` | Daftar investigasi |
| `borrowings` | `idx_borrowings_copy_status (book_copy_id, status)` | Cari pinjaman aktif per eksemplar |
| `borrowings` | `uq_borrowings_active_copy (active_copy_id)` | Invarian double-loan (ADR-012) |
| `borrowings` | `idx_borrowings_member_status (member_id, status)` | Kuota member |
| `borrowings` | `idx_borrowings_batch (loan_batch_id)` | Multi-item |
| `book_copy_events` | `idx_copy_events_copy_time (book_copy_id, created_at)` | Riwayat |
| `copy_inspections` | `uq_copy_inspections_session_copy` | Idempotensi scan |
| `fine_cases` | `idx_fine_cases_copy (book_copy_id)` | Denda per eksemplar |

Index tambahan yang ikut dibuat (bukan opsional, tetapi bukan jalur kritis): `uq_locations_code`, `idx_locations_parent`, `idx_locations_active`, `idx_books_isbn`, `idx_books_internal_ref`, `idx_book_copies_location`, `idx_copy_events_type`, `idx_copy_events_actor`, `idx_copy_events_created`, `idx_inspection_sessions_status`, `idx_inspection_sessions_date`, `idx_inspection_sessions_assignee`, `idx_copy_inspections_copy`, `idx_copy_inspections_result`, `idx_copy_maintenance_copy`, `idx_copy_maintenance_status`, `idx_copy_maintenance_pic`, `idx_audit_logs_entity`, `idx_audit_logs_actor`, `idx_audit_logs_action`, `idx_audit_logs_created`.

### 9.2 Index yang dihapus

| Index | Alasan |
|---|---|
| `books_isbn_unique` | ISBN tidak lagi unik (C-01) |
| — | Tidak ada lain |

### 9.3 Query katalog: sebelum vs sesudah

**Sebelum (bermasalah)**

```php
// Book::scopeAvailable()
$query->whereRaw('stock > (
    SELECT COUNT(*) FROM borrowings
    WHERE borrowings.book_id = books.id
    AND borrowings.status IN ("active","overdue","pending")
)');
```

**Sesudah (satu query agregat)**

```php
$books = Book::query()
    ->select('books.*')
    ->selectSub(
        BookCopy::selectRaw("COUNT(*)")
            ->whereColumn('book_copies.book_id', 'books.id')
            ->where('circulation_status', 'available'),
        'available_copies'
    )
    ->selectSub(
        BookCopy::selectRaw("COUNT(*)")
            ->whereColumn('book_copies.book_id', 'books.id')
            ->where('circulation_status', '!=', 'retired'),
        'total_copies'
    )
    ->paginate(20);
```

Tetap subquery, tapi **hanya 2** dan memakai index `idx_book_copies_book_status`.

**Alternatif: baca cache**

```php
$books = Book::query()
    ->select('books.*')
    ->paginate(20);
```

dengan `available_stock` dari accessor. **Tidak disarankan** karena accessor memicu query per baris (P-01). Gunakan versi agregat.

Bila nanti dibutuhkan, tambahkan kolom cache `books.available_copies` yang dipelihara observer yang sama, lalu baca kolom itu. Jangan mengandalkan `stock - borrowed_count`.

**Rekomendasi:** versi agregat untuk semua halaman. Versi cache hanya setelah ada kolom cache nyata dan hasil profiling membuktikan perlu.

Larangan: jangan menambahkan `COUNT(*)` subquery ke query katalog (seperti `Book::scopeAvailable()` sekarang). Gunakan cache `stock`/`borrowed_count`.

### 9.4 Paginasi

| Endpoint | Default | Maks | Jenis |
|---|---|---|---|
| `GET /staff/book-copies` | 15 | 100 | server-side |
| `GET /staff/inspections` | 15 | 50 | server-side |
| `GET /staff/maintenance` | 15 | 50 | server-side |
| `GET /staff/book-copies/{id}/events` | 20 | 100 | server-side |
| `GET /books` (katalog) | 20 | 50 | server-side |

**Aturan:** jangan mengembalikan seluruh koleksi tanpa paginasi. `DataTable` di web sudah mendukung paginasi klien, tapi untuk dataset besar harus server-side.

> Kondisi aktual: `DataTable.vue` melakukan paginasi **klien** atas `data`. Untuk `/staff/book-copies` yang bisa 10.000 baris, ini tidak layak. Halaman baru harus memakai paginasi server (kirim `page` & `per_page`, baca `pagination.last_page`).

Riwayat eksemplar: paginasi wajib 20/halaman; jangan `COUNT(*)` untuk total bila > 1000 baris — pakai `simplePaginate`.

### 9.5 Estimasi ukuran tabel 3 tahun + asumsi

**Asumsi**

| Parameter | Nilai |
|---|---|
| Koleksi | 10.000 eksemplar |
| Judul | 3.000 |
| Anggota aktif | 2.000 |
| Peminjaman/bulan | 1.500 |
| Staff aktif | 5 |
| Puncak bersamaan | 10 request/detik |

**Perkiraan ukuran tabel (3 tahun)**

| Tabel | Baris | Ukuran est. |
|---|---|---|
| `book_copies` | 10.000 | ~5 MB |
| `book_copy_events` | 300.000 | ~60 MB |
| `borrowings` | 54.000 | ~20 MB |
| `copy_inspections` | 100.000 | ~15 MB |
| `copy_maintenance` | 2.000 | < 1 MB |
| `audit_logs` | 100.000 | ~40 MB |
| **Total tambahan** | | **~140 MB** |

Masih kecil untuk MySQL. Tidak perlu sharding, partisi, atau arsip dalam 3 tahun pertama.

**Estimasi alternatif (koleksi lebih kecil)**

| Tabel | Baris (est. 3 tahun) | Catatan |
|---|---|---|
| `book_copies` | 5.000–20.000 | kecil, aman di-index penuh |
| `book_copy_events` | 100.000–500.000 | terbesar; index `(book_copy_id, created_at)` cukup |
| `copy_inspections` | 50.000–200.000 | `UNIQUE(session, copy)` menjaga ukuran |
| `audit_logs` | 50.000–300.000 | pertimbangkan arsip tahunan |

**[ASUMSI]** Kedua rentang adalah estimasi desain, bukan benchmark. Kalibrasi ulang setelah data produksi tersedia.

### 9.6 Ukuran & kinerja tabel baru

**Query yang harus tetap cepat**

| Query | Index yang dipakai |
|---|---|
| Katalog: hitung tersedia per judul | `idx_book_copies_book_status` |
| Scan QR | `uq_book_copies_code` |
| Daftar pinjaman aktif per eksemplar | `idx_borrowings_copy_status` |
| Reservasi kedaluwarsa | `idx_book_copies_reserved_until` |
| Riwayat eksemplar | `idx_copy_events_copy_time` |

**Query per operasi (target)**

| Operasi | Query | Target |
|---|---|---|
| Scan QR (resolve) | 1–2 | < 20 ms |
| Checkout 1 eksemplar | 6–8 | < 80 ms |
| Checkout 3 eksemplar | 12–16 | < 150 ms |
| Checkin | 8–10 | < 100 ms |
| Daftar eksemplar (15) | 3 | < 60 ms |
| Detail eksemplar + 20 event | 3 | < 50 ms |
| Selesaikan inspeksi (120 target) | 5–8 | < 300 ms |

**Batas praktis desain**

| Dimensi | Nyaman sampai | Bottleneck pertama |
|---|---|---|
| Eksemplar | 100.000 | Query agregat katalog |
| Peminjaman/tahun | 100.000 | Ukuran `book_copy_events` |
| Pengguna bersamaan | 50 | Koneksi MySQL |
| Inspeksi/sesi | 5.000 eksemplar | Waktu scan manusia, bukan sistem |

**Bila melewati batas**

| Gejala | Solusi |
|---|---|
| Katalog lambat | Cache `available_copies` di kolom, bukan subquery |
| `book_copy_events` besar | Partisi per tahun / arsip ke tabel `_archive` |
| Dashboard lambat | Materialized summary harian di tabel `daily_stats` |
| Koneksi habis | Connection pooling (ProxySQL) |
| Banyak scan bersamaan | Tetap aman — lock hanya per baris eksemplar |

**Tidak disarankan** untuk fase ini: read replica, sharding, Redis cluster, microservice, partisi tabel, Redis untuk cache stok.

**Monitoring skema yang relevan**

| Metrik | Ambang peringatan |
|---|---|
| Waktu respons `POST /staff/scan/checkout` p95 | > 500 ms |
| Waktu respons `GET /staff/book-copies` p95 | > 300 ms |
| Query > 100 ms per request | > 5 per menit |
| Deadlock MySQL | > 0 |
| Selisih cache `books.stock` vs hitung ulang | > 0 |
| Pertumbuhan `book_copy_events` | > 50.000/bulan |

---

## 10. Integritas yang Tidak Bisa Dijamin Database

Beberapa aturan harus ditegakkan di aplikasi (tidak bisa constraint murni):

| Aturan | Alasan tidak bisa di DB |
|---|---|
| Satu eksemplar tidak boleh punya 2 borrowing aktif | Butuh partial unique index; MySQL tidak mendukung |
| `condition = damaged` ⇒ `circulation_status = maintenance` | CHECK constraint dengan kolom lain rapuh; lebih jelas di service |
| `retired_reason` wajib saat `retired_at` terisi | CHECK bisa, tapi pesan error buruk |
| Reservasi hanya untuk satu member | Butuh logika waktu (`reserved_until`) |

**Koreksi setelah ADR-012:** baris pertama tabel di atas **sudah tidak berlaku**. MySQL 8 tidak punya partial unique index, tetapi generated column `active_copy_id` + `UNIQUE` memberi efek yang sama (§13). Invarian "satu eksemplar = maksimal satu pinjaman aktif" kini dijaga database, bukan aplikasi.

Sisa aturan yang tetap di aplikasi:

| Aturan | Penegak |
|---|---|
| Transisi status hanya yang sah (state machine) | `BookCopyService` |
| `condition = damaged` memaksa `maintenance` | `BookCopyService` |
| `retired_reason` wajib saat `retired_at` | `BookCopyService` + FormRequest |
| Reservasi satu member + `reserved_until` 24 jam | `BookCopyService` + scheduler |
| `label_status = applied` sebelum `available` (LB-03) | `BookCopyService` |
| `result = not_found` hanya untuk `available` | `BookCopyService` (`409 INVALID_INSPECTION_RESULT`) |
| `outcome = lost` ⇒ `condition_in` NULL | `BookCopyService` (`409` validasi) |
| Satu kasus `copy_maintenance` terbuka per eksemplar | `CopyMaintenanceService` |
| `audit_logs.entity_id` menunjuk entitas nyata | `AuditLogger` |

Penegakan: `BookCopyService` + `BookCopyObserver`. Diuji lewat test yang dijelaskan di `07-TESTING-AND-QUALITY-ASSURANCE.md` §6.

---

## 11. Strategi Migrasi Data Lama

Prinsip: **expand → backfill → dual-write → verify → contract**. Tidak ada langkah yang memutus layanan.

### 11.1 Kondisi data awal

Hasil audit read-only terhadap DB lokal `pinjaminperpus` (instance lokal, bukan produksi):

| Tabel | Baris | Catatan |
|---|---|---|
| `books` | 15 | `stock` total = **OPEN QUESTION** (GAP-06) |
| `borrowings` | 0 | tidak ada data historis untuk di-backfill di DB lokal |
| `members` | 2 | |
| `users` | 4 | |
| `fine_cases` | 0 | |

> **Peringatan:** DB lokal kosong untuk `borrowings`. **Produksi bisa berbeda.** Semua backfill harus idempoten dan tahan terhadap `borrowings` kosong maupun besar.

Sumber angka: audit read-only DB lokal (`books`=15, `borrowings`=0, `members`=2, `users`=4, `fine_cases`=0). Data produksi tidak diakses.

### 11.2 Prasyarat sebelum mulai

| # | Prasyarat | Cara verifikasi |
|---|---|---|
| 1 | Backup penuh database | `mysqldump --single-transaction --routines --triggers` |
| 2 | Backup storage (foto, identitas) | rsync/zip |
| 3 | Nama index unique `books.isbn` diketahui | `SHOW INDEX FROM books` |
| 4 | Tidak ada deployment bersamaan | cek jadwal rilis |
| 5 | Staf tahu bahwa eksemplar akan dibuat dari `stock` | briefing + daftar buku yang stoknya diragukan |
| 6 | Keputusan GAP-06 (apakah `stock` dianggap benar) | keputusan tertulis admin |

> **Blocker:** bila GAP-06 dijawab "stok tidak akurat", backfill tetap dijalankan tetapi **semua eksemplar hasil backfill diberi `label_status = pending`** sehingga tidak bisa dipinjam sebelum diverifikasi fisik. Ini mencegah data salah masuk sirkulasi.

Prasyarat tambahan yang bersifat teknis:

| # | Prasyarat | Alasan |
|---|---|---|
| 7 | MySQL 8 (bukan MariaDB < 10.2 / MySQL 5.6) | Generated column + online DDL |
| 8 | Koneksi test MySQL tersedia (bukan sqlite `:memory:`) | `lockForUpdate()` no-op di sqlite; test konkurensi lolos palsu |
| 9 | Bug F0 sudah diperbaiki (C-06, C-07, C-10, SEC-01) | Bug lama akan menutupi bug baru |
| 10 | Flag `settings.book_copy_enabled` = `false` saat mulai | Jalur lama tetap aktif selama backfill |

### 11.3 Sembilan tahap (Tahap 0 .. Tahap 9)

#### Tahap 0 — Pre-flight Audit (read-only)

**Tujuan:** mengukur dampak, menemukan anomali sebelum menyentuh skema.

**Langkah:** jalankan 6 query di bawah pada salinan/DB produksi; catat hasilnya sebagai baseline.

**SQL:**

```sql
-- 0.1 Buku dengan stok 0
SELECT id, title, stock FROM books WHERE stock <= 0;

-- 0.2 Buku tanpa ISBN (setelah C-01 ini jadi legal)
SELECT id, title FROM books WHERE isbn IS NULL OR isbn = '';

-- 0.3 ISBN duplikat (saat ini tidak mungkin karena UNIQUE)
SELECT isbn, COUNT(*) FROM books GROUP BY isbn HAVING COUNT(*) > 1;

-- 0.4 Total eksemplar yang akan dibuat
SELECT SUM(stock) AS total_copies_to_create FROM books;

-- 0.5 Peminjaman aktif yang perlu dipetakan ke eksemplar
SELECT COUNT(*) FROM borrowings WHERE status IN ('pending','active','waiting_return','overdue');

-- 0.6 Peminjaman aktif melebihi stok (anomali)
SELECT b.id, b.title, b.stock, COUNT(br.id) AS active_loans
FROM books b
LEFT JOIN borrowings br ON br.book_id = b.id
     AND br.status IN ('pending','active','waiting_return','overdue')
GROUP BY b.id
HAVING active_loans > b.stock;
```

**Keputusan yang harus diambil dari hasil 0.6:** bila ada buku dengan pinjaman aktif > stok, backfill harus membuat eksemplar sebanyak `MAX(stock, active_loans)` agar tidak ada peminjaman yatim.

**Verifikasi:** semua query selesai tanpa error; hasil 0.4 dan 0.5 dicatat sebagai angka pembanding untuk V-1/V-2.

**Rollback:** tidak perlu — read-only.

#### Tahap 1 — Buat Tabel Baru (aditif, tanpa dampak)

**Tujuan:** menyediakan semua tabel baru tanpa menyentuh kode lama.

**Langkah:** menjalankan migration 1–6 dan 10 dari urutan migration (§14.1).

| Objek | Dampak ke kode lama |
|---|---|
| `locations` | tidak ada |
| `book_copies` | tidak ada |
| `book_copy_events` | tidak ada |
| `inspection_sessions` | tidak ada |
| `copy_inspections` | tidak ada |
| `copy_maintenance` | tidak ada |
| `audit_logs` | tidak ada |

**SQL/command:**

```bash
php artisan migrate --path=database/migrations/xxxx_create_locations_table.php
php artisan migrate --path=database/migrations/xxxx_create_book_copies_table.php
php artisan migrate --path=database/migrations/xxxx_create_book_copy_events_table.php
php artisan migrate --path=database/migrations/xxxx_create_inspection_tables.php
php artisan migrate --path=database/migrations/xxxx_create_copy_maintenance_table.php
php artisan migrate --path=database/migrations/xxxx_create_audit_logs_table.php
```

**Verifikasi:** `SHOW TABLES LIKE '%copies%'` mengembalikan 7 tabel; `SHOW CREATE TABLE book_copies` memuat 8 index + 4 FK sesuai §3.2.

**Rollback:** `DROP TABLE` ketujuh tabel (aman, belum dipakai).

#### Tahap 2 — Tambah Kolom Nullable ke Tabel Existing

**Tujuan:** menyiapkan kolom baru tanpa memecah kode lama.

**Langkah:** jalankan `ALTER` aditif; semua kolom nullable agar deploy lama tetap jalan.

**SQL:**

```sql
ALTER TABLE books ADD edition VARCHAR(50) NULL, ADD internal_ref VARCHAR(50) NULL;
ALTER TABLE borrowings ADD book_copy_id BIGINT UNSIGNED NULL,
                       ADD loan_batch_id CHAR(26) NULL,
                       ADD condition_out ENUM(...) NULL,
                       ADD condition_in  ENUM(...) NULL;
ALTER TABLE fine_cases ADD book_copy_id BIGINT UNSIGNED NULL;
```

**Kenapa nullable dulu:** kode lama masih berjalan dan tidak tahu kolom ini. Bila langsung `NOT NULL`, deploy lama akan gagal.

Catatan: `outcome`, `active_copy_id`, dan perubahan FK `RESTRICT` boleh masuk tahap ini atau tahap 7 — keduanya aditif kecuali FK (yang bisa gagal bila ada data yatim). **[PERLU KEPUTUSAN PEMILIK]** urutan FK `RESTRICT` vs cutover: mengubah FK ke `RESTRICT` sebelum cutover aman selama tidak ada proses yang menghapus member/book.

**Verifikasi:** `SHOW COLUMNS FROM borrowings LIKE 'book_copy_id'` → `YES` nullable; tidak ada baris gagal.

**Rollback:** `DROP COLUMN` (aman, belum ada penulisan).

#### Tahap 3 — Seed Lokasi

**Tujuan:** menyediakan lokasi default agar hasil backfill tidak pernah `NULL` lokasi.

**SQL:**

```sql
INSERT INTO locations (code, name, is_active, created_at, updated_at) VALUES
  ('UNASSIGNED', 'Belum Ditentukan', TRUE, NOW(), NOW());
```

Lokasi `UNASSIGNED` dipakai sebagai `location_id` default hasil backfill, sehingga **hasil backfill** tidak pernah `NULL` lokasi. Kolomnya tetap nullable: eksemplar baru boleh dibuat tanpa lokasi (lihat `04-BACKEND-AND-API-SPECIFICATION.md`), dan lokasi bisa dihapus (`ON DELETE SET NULL`). Yang dijamin adalah: setiap eksemplar hasil migrasi punya lokasi, bukan setiap eksemplar selamanya.

> Format kode rak sebenarnya **OPEN QUESTION (GAP-07)**. Jangan mengarang `A-01-03` tanpa konfirmasi pustakawan.

**Verifikasi:** `SELECT id, code, name FROM locations WHERE code = 'UNASSIGNED';` → 1 baris.

**Rollback:** `DELETE FROM locations WHERE code = 'UNASSIGNED'` (hanya bila belum direferensikan).

#### Tahap 4 — Backfill `book_copies` dari `books.stock`

**Tujuan:** membuat satu baris `book_copies` untuk setiap unit yang diasumsikan ada.

Inti migrasi. Dijalankan sebagai **Artisan command idempoten**, bukan SQL mentah, agar generator kode & ULID konsisten dengan aplikasi.

**Command:**

```
php artisan books:backfill-copies {--dry-run} {--chunk=100} {--limit=}
```

**Algoritma:**

```
untuk setiap book (chunk 100):
    target = MAX(books.stock, jumlah_peminjaman_aktif)
    sudah  = COUNT(book_copies WHERE book_id = book.id)
    kurang = target - sudah
    jika kurang <= 0: lewati

    ulangi kurang kali:
        copy_code = generateCopyCode(book)      # PIP-EX-{bookSeq}-{copySeq}
        INSERT book_copies (
            ulid, copy_code, book_id,
            location_id        = UNASSIGNED,
            circulation_status = 'available',
            condition          = 'good',
            label_status       = 'pending',      # WAJIB: belum ada stiker fisik
            acquired_at        = NULL,
            created_by         = NULL,
            notes              = 'Hasil migrasi otomatis dari books.stock'
        )
        INSERT book_copy_events (book_copy_id, event_type='created',
            to_status='available', reason='migrasi dari books.stock',
            metadata='{"source":"backfill","book_stock":N}')
```

**Aturan penting:**

| # | Aturan | Alasan |
|---|---|---|
| B-1 | `label_status = 'pending'` untuk semua hasil backfill | Tidak ada stiker fisik; LB-03 mencegah dipinjam sebelum ditempel |
| B-2 | `condition = 'good'` sebagai asumsi konservatif | Tidak ada data kondisi historis |
| B-3 | Idempoten: hitung `sudah` dulu, jangan pakai counter global | Command bisa dijalankan ulang setelah gagal |
| B-4 | `--dry-run` wajib ada | Verifikasi sebelum menulis |
| B-5 | Jangan mengubah `books.stock` di tahap ini | Cache baru dihitung di Tahap 6 |

**Verifikasi:**

```sql
SELECT b.id, b.title, b.stock, COUNT(c.id) AS copies
FROM books b LEFT JOIN book_copies c ON c.book_id = b.id
GROUP BY b.id
HAVING copies <> b.stock;
-- harapan: 0 baris
```

**Rollback:**

```sql
DELETE e FROM book_copy_events e
JOIN book_copies c ON c.id = e.book_copy_id
WHERE c.notes = 'Hasil migrasi otomatis dari books.stock';

DELETE FROM book_copies WHERE notes = 'Hasil migrasi otomatis dari books.stock';
```

#### Tahap 5 — Backfill `borrowings.book_copy_id` (historis)

**Tujuan:** memetakan peminjaman yang **sudah ada** sebelum migrasi ke eksemplar nyata.

**Algoritma:**

```
untuk setiap borrowing (urut created_at ASC):
    jika status IN ('pending','active','waiting_return','overdue'):
        cari book_copy dengan book_id sama, circulation_status='available',
             label_status IN ('pending','applied')
        jika ada: set book_copy_id, ubah status eksemplar:
             pending        -> reserved
             active/overdue -> on_loan
             waiting_return -> on_loan
        jika tidak ada: tandai borrowing.notes += '[MIGRASI] eksemplar tidak ditemukan'
    jika status IN ('returned','cancelled'):
        book_copy_id = NULL   # histori tidak dipaksakan
        loan_batch_id = NULL
```

**Kenapa `label_status IN ('pending','applied')`:** seluruh eksemplar hasil backfill Tahap 4 berstatus `pending` (B-1), sehingga filter `applied` saja akan gagal memetakan semua peminjaman aktif. Ini **satu-satunya pengecualian** LB-03: peminjaman yang sudah berjalan sebelum migrasi diizinkan memakai eksemplar berlabel `pending` karena buku fisiknya memang sudah di tangan member. Pengecualian berlaku sampai buku dikembalikan; setelah itu eksemplar wajib `applied` untuk bisa dipinjam lagi.

**Kenapa `returned` dibiarkan NULL:** memaksakan pemetaan ke eksemplar acak akan menciptakan riwayat palsu. Lebih baik jujur: data lama tidak punya eksemplar.

**Verifikasi:**

```sql
SELECT COUNT(*) FROM borrowings
WHERE status IN ('pending','active','waiting_return','overdue')
  AND book_copy_id IS NULL;
-- harapan: 0
```

**Rollback:** `UPDATE borrowings SET book_copy_id = NULL, loan_batch_id = NULL;` lalu kembalikan status eksemplar ke `available` untuk yang diubah tahap ini (dikenali dari `book_copy_events.reason = 'migrasi peminjaman aktif'`).

#### Tahap 6 — Rekonsiliasi Cache `books.stock`

**Tujuan:** menyelaraskan cache `stock` dengan isi `book_copies`.

**Command:**

```
php artisan books:recalculate-stock {--dry-run}
```

**Rumus:**

```
stock           = COUNT(copies WHERE circulation_status != 'retired')
borrowed_count  = COUNT(copies WHERE circulation_status IN ('on_loan','reserved'))
```

Bandingkan dengan nilai lama dan **laporkan selisih**, jangan langsung timpa bila selisih > 0 dan belum disetujui.

| Kondisi | Tindakan |
|---|---|
| Selisih 0 | lanjut |
| Selisih > 0 (stok baru lebih besar) | laporkan; minta persetujuan admin |
| Selisih < 0 (stok baru lebih kecil) | **blokir** — kemungkinan ada eksemplar hilang tanpa catatan |

**Verifikasi:** `books:recalculate-stock --dry-run` → 0 selisih.

**Rollback:** nilai `stock` lama disimpan di tabel sementara `_backup_books_stock` sebelum ditimpa.

#### Tahap 7 — Dual-Write & Backfill Klien

**Tujuan:** kode baru menulis kedua jalur selama satu rilis penuh, tanpa memutus klien lama.

| Operasi | Tulis baru | Tulis lama |
|---|---|---|
| Pinjam | `book_copies.circulation_status` | `borrowings.status` |
| Kembali | `book_copies.circulation_status` | `borrowings.status` |
| Stok | cache via observer | — |

Klien lama (mobile versi sebelumnya, web lama) tetap mendapat `stock`, `borrowed_count`, dan `available_stock` dengan **nama field yang sama** → tidak ada breaking change pada bentuk respons. Syaratnya accessor `Book::getAvailableStockAttribute()` dan `getBorrowedCountAttribute()` sudah diubah ke `book_copies` (pekerjaan F2), bukan setelah cutover.

**Verifikasi:** satu siklus pinjam+kembali menghasilkan baris `book_copies` yang benar, event `borrowed`/`returned`, dan `books.stock` konsisten.

**Rollback:** matikan feature flag `book_copy_enabled=false`. Aplikasi kembali memakai logika `stock` lama. Data baru tetap ada tetapi tidak dipakai.

#### Tahap 8 — Verifikasi & Cutover

**Tujuan:** membuktikan migrasi selesai sebelum flag dinyalakan.

Checklist verifikasi wajib lulus sebelum menganggap migrasi selesai — lihat §12 (V-1..V-8).

**Rollback:** jangan cutover bila ada satu cek gagal; kembali ke Tahap 7 (dual-write) dengan flag `false`.

#### Tahap 9 — Pembersihan (setelah 1–2 rilis stabil)

| Item | Tindakan | Syarat |
|---|---|---|
| `Book::getAvailableStockAttribute()` / `getBorrowedCountAttribute()` | ubah agar menghitung `book_copies` (§5) | **F2**, bukan Tahap 9 — kalau ditunda, `available_stock` salah selama dual-write |
| `Book::scopeAvailable()` | ganti `whereRaw` menjadi `whereHas('copies', ...)` | **F2** |
| `ReportController::total_borrowed` | ganti `sum(stock) - sum(available_stock)` menjadi `sum(borrowed_count)` | **F5** |
| `books.stock` sebagai input manual | hapus dari `BookController::store/update` | setelah V-1..V-8 lulus |
| `BorrowingController::store()` logika stok | hapus `available_stock <= 0` | setelah dual-write stabil |
| `$book->decrement('stock')` | hapus | setelah V-4 lulus |
| `book_condition_borrow` | hapus penulisan (C-06) | segera, ini bug |
| `returnedTo` eager-load | hapus atau buat relasi (C-07) | segera, ini bug |
| `ScanMode.LOGIN` di mobile | hapus (C-10) | rilis mobile berikutnya |

**Jangan** menghapus kolom `books.stock` atau `borrowings.book_id` pada fase ini. Keduanya masih dipakai laporan.

**Rollback:** tidak ada rollback skema di tahap ini; perubahan bersifat kode. Bila perlu, kembalikan lewat deploy sebelumnya (kolom tetap ada, jadi kompatibel).

### 11.4 Matriks risiko migrasi

| # | Risiko | Kemungkinan | Dampak | Mitigasi |
|---|---|---|---|---|
| R-01 | `books.stock` tidak akurat | **tinggi** | Eksemplar fiktif/hilang | `label_status=pending` + verifikasi fisik wajib |
| R-02 | Peminjaman aktif > stok | sedang | Backfill gagal memetakan | `target = MAX(stock, active_loans)` |
| R-03 | Migration lama saat tabel besar | rendah (data kecil) | Downtime | `ALTER` aditif; MySQL 8 online DDL |
| R-04 | Generator `copy_code` tabrakan | rendah | Insert gagal | Unique index + retry 5× |
| R-05 | Klien lama pecah | sedang | App error | Cache `stock` dipertahankan |
| R-06 | Staf memakai eksemplar `pending` label | **tinggi** | Buku tanpa identitas beredar | Guard LB-03 di service + UI |
| R-07 | Scheduler reservasi belum jalan | sedang | Eksemplar terkunci | Command harian + alert |
| R-08 | Timezone `UTC` menggeser `due_date` | sedang | Denda salah | Semua perbandingan tanggal eksplisit WIB |
| R-09 | Rollback sebagian meninggalkan data campur | rendah | Inkonsistensi | Feature flag + command rollback per tahap |
| R-10 | Foto kondisi memenuhi storage | sedang | Biaya | Batas ukuran + kompresi + retensi (GAP-08) |

Risiko tambahan yang muncul dari keputusan ADR-012:

| # | Risiko | Kemungkinan | Dampak | Mitigasi |
|---|---|---|---|---|
| R-11 | `uq_borrowings_active_copy` menolak data historis ganda yang sudah ada di produksi | sedang | `ALTER` gagal | Tahap 0 query 0.6 + cek duplikat `book_copy_id` aktif sebelum `ADD UNIQUE` |
| R-12 | FK `RESTRICT` gagal dipasang karena ada baris yatim | rendah | `ALTER` gagal | Cek `LEFT JOIN ... IS NULL` sebelum mengubah FK |
| R-13 | Generated column `STORED` menambah biaya tulis `borrowings` | rendah | Insert lebih lambat | Hanya satu ekspresi `IF`; terukur pada volume ini |

### 11.5 Estimasi waktu

Berdasarkan volume saat audit (15 buku, 0 peminjaman). Produksi harus dikalibrasi ulang.

| Tahap | Estimasi | Downtime |
|---|---|---|
| 0 Pre-flight | 15 menit | tidak |
| 1 Tabel baru | < 1 menit | tidak |
| 2 Kolom nullable | < 1 menit | tidak |
| 3 Seed lokasi | < 1 menit | tidak |
| 4 Backfill eksemplar | < 1 menit (15 buku) / ~5 menit per 10.000 eksemplar | tidak |
| 5 Backfill peminjaman | bergantung jumlah aktif | tidak |
| 6 Rekonsiliasi stok | < 1 menit | tidak |
| 7 Dual-write | 1 rilis | tidak |
| 8 Verifikasi | 1–2 jam manual | tidak |
| 9 Pembersihan | 1 rilis | tidak |

**Tidak ada tahap yang memerlukan downtime** bila dijalankan sesuai urutan.

### 11.6 Rencana rollback menyeluruh

Urutan terbalik, berhenti begitu sistem stabil.

```
1. Set `setting book_copy_enabled = false`   → aplikasi kembali ke logika stok lama
2. Rollback Tahap 5 (book_copy_id NULL)
3. Rollback Tahap 6 (restore stock dari _backup_books_stock)
4. Rollback Tahap 4 (hapus eksemplar hasil backfill)
5. Rollback Tahap 2 (drop kolom baru)
6. Rollback Tahap 1 (drop 7 tabel baru)
7. Restore backup database penuh bila langkah 1–6 tidak cukup
```

**Syarat rollback aman:** belum ada data eksemplar yang dibuat **manual** oleh staff. Begitu staff mulai mendaftarkan eksemplar baru, rollback Tahap 1 akan menghapus data nyata → **wajib restore dari backup**, bukan drop tabel.

### 11.7 Yang sengaja tidak dilakukan

| Tidak dilakukan | Alasan |
|---|---|
| Membuat eksemplar untuk peminjaman `returned` historis | Akan menciptakan riwayat palsu |
| Menebak kondisi fisik dari data lama | Tidak ada datanya; `good` adalah asumsi eksplisit |
| Menghapus `books.stock` | Masih dipakai laporan & klien lama |
| Mengisi `location_id` dengan kode rak karangan | GAP-07 belum dijawab |
| Migrasi `book_comments` / `book_ratings` | Tabel basi tanpa migration, tidak dipakai kode |
| Menambah tabel `return_inspections` / `copy_investigations` / `loan_items` | Ditolak review: tidak ada kebutuhan yang tidak bisa dipenuhi kolom/flag yang ada |

---

## 12. Cutover & Verifikasi (V-1..V-8, gerbang)

### 12.1 Checklist verifikasi wajib

| # | Cek | Query / aksi | Harapan |
|---|---|---|---|
| V-1 | Jumlah eksemplar = stok | §11.3 verifikasi Tahap 4 | 0 selisih |
| V-2 | Setiap peminjaman aktif punya eksemplar | `SELECT COUNT(*) FROM borrowings WHERE status IN ('pending','active','waiting_return','overdue') AND book_copy_id IS NULL` | 0 |
| V-3 | Tidak ada eksemplar ganda untuk satu peminjaman aktif | `SELECT book_copy_id, COUNT(*) FROM borrowings WHERE status IN ('pending','active','waiting_return','overdue') GROUP BY book_copy_id HAVING COUNT(*)>1` | 0 |
| V-4 | Cache stok konsisten | `books:recalculate-stock --dry-run` | 0 selisih |
| V-5 | Semua eksemplar punya event `created` | `SELECT COUNT(*) FROM book_copies c LEFT JOIN book_copy_events e ON e.book_copy_id=c.id AND e.event_type='created' WHERE e.id IS NULL` | 0 |
| V-6 | Tidak ada `copy_code` duplikat | `SELECT copy_code, COUNT(*) FROM book_copies GROUP BY copy_code HAVING COUNT(*)>1` | 0 |
| V-7 | Tidak ada eksemplar `available` dengan label `pending` yang bisa dipinjam | uji fungsional | ditolak |
| V-8 | Pinjam + kembali satu siklus penuh | uji manual | status & event benar |

### 12.2 Gerbang sebelum implementasi

| # | Gerbang | Blokir apa |
|---|---|---|
| G-1 | **GAP-06 dijawab** — apakah `books.stock` akurat? | Kualitas data hasil backfill. Bila tidak akurat: backfill tetap jalan, semua eksemplar `label_status = pending`, verifikasi fisik manual |
| G-2 | **F0 selesai** — C-06 (`book_condition_borrow` ditulis ke kolom yang tidak ada), C-07 (`returnedTo` tidak ada), C-10 (`ScanMode.LOGIN`), SEC-01 (password plaintext di QR) | Bug ini akan menutupi bug baru selama pengujian fitur eksemplar |
| G-3 | **Koneksi test MySQL** untuk I-10..I-14 dan I-27 | `phpunit.xml` memakai sqlite `:memory:`; `lockForUpdate()` no-op → test konkurensi lolos palsu |
| G-4 | **GAP-10 diverifikasi** — printer A4 laser tersedia | Tata letak label belum diuji pada perangkat nyata |
| G-5 | **Persetujuan pemilik** | Implementasi belum dimulai dan tidak akan dimulai tanpa persetujuan eksplisit |

### 12.3 Gerbang cutover (setelah V lulus)

| # | Gerbang | Syarat |
|---|---|---|
| C-1 | Flag `settings.book_copy_enabled` dinyalakan | V-1..V-8 lulus + G-1..G-5 terpenuhi |
| C-2 | Dual-write sudah berjalan ≥ 1 rilis penuh | Tidak ada error 1062 tak terpetakan di log |
| C-3 | Rekonsiliasi harian hijau 3 hari berturut | `cache_mismatch_books = 0` |
| C-4 | Rollback drill dilakukan | Minimal Tahap 5 + Tahap 6 terbukti bisa dibalik |

**[PERLU KEPUTUSAN PEMILIK]** Definisi "stabil" untuk C-2/C-3 (jumlah hari, ambang error) belum ditetapkan angka final di sumber.

---

## 13. Pencegahan Peminjaman Ganda di Level DB (ADR-012)

### 13.1 DDL

```sql
ALTER TABLE borrowings
    ADD COLUMN active_copy_id BIGINT UNSIGNED
        GENERATED ALWAYS AS (
            IF(status IN ('pending','active','overdue','waiting_return'), book_copy_id, NULL)
        ) STORED,
    ADD UNIQUE KEY uq_borrowings_active_copy (active_copy_id);
```

### 13.2 Mekanisme

| Aspek | Penjelasan |
|---|---|
| Kolom | `active_copy_id` = `book_copy_id` bila status aktif, `NULL` bila `returned`/`cancelled` |
| Status yang dikunci | `pending`, `active`, `overdue`, `waiting_return` |
| Alasan `pending` ikut | BL-01: `pending` mereservasi eksemplar |
| Tipe | `GENERATED ALWAYS ... STORED` — dihitung saat tulis, bisa di-index |
| Unique | `uq_borrowings_active_copy`; banyak `NULL` tetap sah di MySQL |
| Efek | Dua baris aktif untuk `book_copy_id` sama mustahil |

Kenapa bukan partial unique index: MySQL tidak mendukung `WHERE` pada `CREATE UNIQUE INDEX`. Generated column adalah pengganti yang setara dan terlihat di skema.

### 13.3 Pemetaan error

| Kondisi | Respons |
|---|---|
| `INSERT`/`UPDATE` melanggar `uq_borrowings_active_copy` | MySQL error **1062** (`Duplicate entry`) |
| Pemetaan aplikasi | `CopyAlreadyOnLoanException` → HTTP **409** `COPY_ALREADY_ON_LOAN` |
| Kapan dipakai | Setelah `lockForUpdate` gagal menemukan konflik tetapi insert tetap bertabrakan (jalur tulis di luar service, retry, atau race) |

Katalog kode error kanonik: `04-BACKEND-AND-API-SPECIFICATION.md` §6. Kelas exception: `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md`.

### 13.4 Hubungan dengan row lock

Row lock tetap dipakai untuk **pesan error yang ramah** dan urutan operasi yang deterministik. Unique index adalah **jaring terakhir**. Keduanya bukan alternatif:

| Lapisan | Menangkap |
|---|---|
| `DB::transaction` + `lockForUpdate` pada `book_copies` | Dua request bersamaan lewat service |
| `uq_borrowings_active_copy` | Jalur tulis di luar service: seeder, query manual, controller lama, bug |

### 13.5 Konsekuensi operasional

- Retry deadlock (1213/1205) tetap 4 percobaan, 50/150/400 ms. Error 1062 **tidak** di-retry — langsung 409.
- `status` yang berubah dari aktif ke `returned` otomatis melepas kunci (kolom jadi `NULL`).
- Menghapus baris `borrowings` tidak diperlukan dan tidak diizinkan (P-4).
- Perpanjangan (`due_date` saja) tidak menyentuh `active_copy_id`.
- Test wajib: I-27 di `07-TESTING-AND-QUALITY-ASSURANCE.md` §6, dan harus berjalan di MySQL (bukan sqlite).

---

## 14. Catatan untuk Implementer

### 14.1 Urutan migration yang disarankan

| # | Migration | Isi |
|---|---|---|
| 1 | `create_locations_table` | tabel `locations` |
| 2 | `create_book_copies_table` | tabel `book_copies` |
| 3 | `create_book_copy_events_table` | tabel event |
| 4 | `create_inspection_tables` | `inspection_sessions` + `copy_inspections` |
| 5 | `create_copy_maintenance_table` | tabel maintenance |
| 6 | `create_audit_logs_table` | tabel audit |
| 7 | `alter_books_for_copies` | ISBN nullable, `edition`, `internal_ref` |
| 8 | `alter_borrowings_for_copies` | `book_copy_id`, `condition_out/in`, `loan_batch_id`, `outcome`, `active_copy_id` + unique, FK `RESTRICT` |
| 9 | `alter_fine_cases_for_copies` | `book_copy_id` |
| 10 | `seed_locations_default` (opsional) | lokasi default |

Detail backfill & rollback: §11.

### 14.2 Aturan implementasi

1. **Jangan** menambahkan kolom `book_copies.stock`. Stok bukan properti eksemplar.
2. **Jangan** memakai `books.stock` sebagai input. Hanya output cache.
3. **Jangan** menghapus `borrowings.book_id`. Banyak query laporan bergantung padanya.
4. Semua nama constraint di dokumen ini adalah **usulan**. Verifikasi nama aktual sebelum `DROP INDEX`.
5. Timezone: `config/app.php` = `UTC`. Simpan `TIMESTAMP` dalam UTC, tampilkan dalam WIB. Jangan menyimpan tanggal lokal sebagai `TIMESTAMP`.
6. Jangan menambah `NOT NULL` pada kolom baru sebelum semua penulis terbarui.
7. Jangan memakai `increment`/`decrement` untuk `books.stock`.
8. Jangan menambahkan `COUNT(*)` subquery ke query katalog.
9. Jangan membuat tabel baru untuk investigasi, pemeriksaan pengembalian, atau item pinjaman — sudah diputuskan tidak perlu.
10. Jangan memakai `condition_in = 'lost'`; gunakan `outcome = 'lost'` (ADR-011).

---

## 15. Yang Belum Diverifikasi / Butuh Keputusan

### 15.1 GAP-06 — akurasi `books.stock`

| Aspek | Status |
|---|---|
| Pertanyaan | Apakah jumlah `books.stock` saat ini mencerminkan jumlah fisik di rak? |
| Dampak | Seluruh kualitas data hasil backfill Tahap 4 |
| Status | **OPEN — BLOKIR MIGRASI** |
| Keputusan | **[PERLU KEPUTUSAN PEMILIK]** |
| Bila "akurat" | Backfill langsung; verifikasi fisik sampling |
| Bila "tidak akurat" | Backfill tetap jalan, semua eksemplar `label_status = pending`, verifikasi fisik wajib sebelum dipinjam |
| Catatan | Total `stock` aktual belum diketahui (audit hanya mencatat 15 baris `books`, bukan `SUM(stock)`) |

### 15.2 GAP-07 — format kode rak

| Aspek | Status |
|---|---|
| Pertanyaan | Apakah lokasi rak sudah punya skema baku (mis. `A-01-03`)? |
| Dampak | Seed `locations`, tampilan label, input manual |
| Status | **Dijawab sementara:** `VARCHAR(20)` bebas; format baku belum |
| Keputusan | **[PERLU KEPUTUSAN PEMILIK]** |
| Mitigasi | Hanya seed `UNASSIGNED`; jangan mengarang kode |

### 15.3 Butir lain yang belum tertutup

| # | Item | Status | Dampak |
|---|---|---|---|
| U-1 | Nama index unique `books.isbn` aktual | **[GAP]** belum diverifikasi `SHOW INDEX` | `DROP INDEX` bisa gagal |
| U-2 | Nama FK legacy `borrowings_member_id_foreign` / `borrowings_book_id_foreign` | **[GAP]** belum diverifikasi `SHOW CREATE TABLE` | `DROP FOREIGN KEY` bisa gagal |
| U-3 | DDL kolom `outcome` tidak ada di sumber `06-DATABASE-ARCHITECTURE.md` §4.2 | **[GAP]** dokumen | Migration bisa melewatkan kolom → jalur `lost` mati |
| U-4 | Duplikat `book_copy_id` aktif di produksi | **[ASUMSI]** tidak ada (0 baris di lokal) | `ADD UNIQUE` gagal bila ada |
| U-5 | Total `SUM(books.stock)` produksi | **[ASUMSI]** ~15 unit | Ukuran backfill & waktu |
| U-6 | Retensi foto kondisi (GAP-08) | **[PERLU KEPUTUSAN PEMILIK]** | Pertumbuhan storage; tidak memblokir skema |
| U-7 | Definisi angka "stabil" untuk cutover (C-2/C-3) | **[PERLU KEPUTUSAN PEMILIK]** | Kapan flag dinyalakan |
| U-8 | Perilaku `books.stock` untuk eksemplar `lost` | **[ASUMSI]** tetap dihitung (tidak berkurang) | Laporan stok koleksi vs stok tersedia |
| U-9 | Ambang retry `copy_code` 5× | **[ASUMSI]** cukup untuk tabrakan acak | Kegagalan insert berulang |
| U-10 | Kebijakan arsip `book_copy_events` / `audit_logs` | **[PERLU KEPUTUSAN PEMILIK]** | Ukuran jangka panjang; belum perlu 3 tahun pertama |

### 15.4 Yang tidak diverifikasi karena di luar cakupan

- Data produksi tidak diakses; semua angka berasal dari instance lokal.
- Tidak ada benchmark; semua target ms adalah estimasi desain.
- Perilaku `generated column STORED` pada MySQL 8 sudah benar secara dokumentasi, tetapi belum diuji pada instance proyek.
- Tidak ada DDL yang dieksekusi; tidak ada migration yang dibuat.

---

## Sumber yang Diserap

| File asli | Bagian yang diserap |
|---|---|
| `06-DATABASE-ARCHITECTURE.md` | §1 prinsip skema (P-1..P-8), §2 daftar objek (2.1–2.3), §3 DDL lengkap 7 tabel (3.1–3.7) + catatan identitas `ulid`/`copy_code` + `needs_investigation`, §4 perubahan `books`/`borrowings`/`fine_cases` termasuk `active_copy_id` + `uq_borrowings_active_copy` + FK `RESTRICT`, §5 strategi `books.stock` (tabel kejadian, definisi resmi, tabel accessor, 11 file terdampak, catatan `ReportController`), §6 konvensi + 6.1 alasan `VARCHAR`, §7 ukuran & query yang harus cepat + larangan subquery, §8 integritas non-DB, §9 urutan migration, §10 catatan implementer |
| `07-DATABASE-ERD.md` | §1 ERD utama (mermaid verbatim), §2 ERD fokus copy management (mermaid verbatim), §3 kardinalitas & aturan relasi, §4 kamus data ringkas `book_copies`/`book_copy_events`/`inspection_sessions`/`copy_inspections`/`copy_maintenance`/`audit_logs`, §5 perubahan tabel existing, §6 diagram alur referensi non-FK, §7 query patokan 7.1–7.5 (SQL verbatim), §8 catatan konsistensi |
| `08-DATA-MIGRATION-STRATEGY.md` | §1 kondisi data awal, §2 prasyarat (termasuk blocker GAP-06), §3 Tahap 0–9 lengkap (tujuan, SQL/command, algoritma, aturan B-1..B-5, verifikasi, rollback), §4 matriks risiko R-01..R-10, §5 estimasi waktu, §6 rollback menyeluruh, §7 yang sengaja tidak dilakukan |
| `17-PERFORMANCE-AND-SCALABILITY.md` | §3 cache turunan (3.1–3.4: prinsip, yang di-cache, observer, biaya), §4 query katalog (4.1 sebelum, 4.2 sesudah, 4.3 alternatif cache), §5 index wajib + 5.1 index dihapus, §6 paginasi, §7 estimasi beban (7.1 asumsi, 7.2 ukuran 3 tahun, 7.3 query per operasi), §8.3 riwayat, §9.1–9.3 batas & solusi, §10 monitoring |
| `22-DESIGN-REVIEW.md` | HI-4 (filter `label_status IN ('pending','applied')` Tahap 5), HI-5 (`copy_inspections.photos` + `updated_at`), HI-6 (FK `borrowings` CASCADE → RESTRICT), HI-8 (satu sumber feature flag `settings.book_copy_enabled`), butir Medium ME-1 (klaim lokasi dipersempit), ME-8 (pemetaan `book_condition = lost` → `outcome`), ME-10 (`ReportController` di F5), butir Minor yang menyangkut skema; §8 gerbang G-1..G-5 |
| `21-ARCHITECTURE-DECISION-RECORDS.md` (rujukan silang) | ADR-004 (stock cache: consequences + mitigasi drift D-1..D-5 + alternatif ditolak), ADR-011 (domain `outcome`), ADR-012 (DDL, alasan `pending`, error 1062 → `409 COPY_ALREADY_ON_LOAN`, alternatif ditolak) |
