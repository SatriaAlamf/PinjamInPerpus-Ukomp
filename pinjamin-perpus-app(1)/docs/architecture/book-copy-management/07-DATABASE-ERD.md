# 07 — DATABASE ERD

Status: **DESIGN ONLY.**
ERD lengkap sistem **target**. Definisi kolom detail ada di `06-DATABASE-ARCHITECTURE.md`.

---

## 1. ERD Utama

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

---

## 2. Fokus: Inti Copy Management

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

---

## 3. Kardinalitas & Aturan Relasi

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

---

## 4. Kamus Data Ringkas (tabel baru)

### 4.1 `book_copies`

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

### 4.2 `book_copy_events`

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

### 4.3 `inspection_sessions`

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

### 4.4 `copy_inspections`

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

### 4.5 `copy_maintenance`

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

### 4.6 `audit_logs`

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

---

## 5. Perubahan pada Tabel Existing

### 5.1 `books`

| Kolom | Sebelum | Sesudah | Alasan |
|---|---|---|---|
| `isbn` | `VARCHAR NOT NULL UNIQUE` | `VARCHAR NULL`, index biasa | C-01, BR-BOOK-02 |
| `edition` | tidak ada | `VARCHAR(50) NULL` | BR-BOOK-01 |
| `internal_ref` | tidak ada | `VARCHAR(50) NULL` | Identitas lokal untuk buku tanpa ISBN |
| `stock` | sumber kebenaran | **cache turunan** | C-02 |
| `replacement_price` | ada | tetap | dipakai fallback denda |

### 5.2 `borrowings`

| Kolom | Sebelum | Sesudah | Alasan |
|---|---|---|---|
| `book_copy_id` | tidak ada | `BIGINT NULL` FK | C-03 |
| `loan_batch_id` | tidak ada | `CHAR(26) NULL` | ADR-003 |
| `condition_out` | tidak ada | `ENUM NULL` | Dasar denda kerusakan |
| `condition_in` | tidak ada | `ENUM NULL` | Hasil pemeriksaan kembali |
| `active_copy_id` | tidak ada | `BIGINT GENERATED STORED NULL` + `UNIQUE` | Pengaman double-loan di level DB |
| `book_id` | `NOT NULL` | tetap `NOT NULL` | Denormalisasi sengaja |
| `book_condition` | enum 5 nilai | tetap (legacy) | Kompatibilitas; `lost` → outcome, bukan kondisi |
| `member_id` FK | `ON DELETE CASCADE` | `ON DELETE RESTRICT` | Riwayat pinjam tidak boleh terhapus |
| `book_id` FK | `ON DELETE CASCADE` | `ON DELETE RESTRICT` | Idem |

### 5.3 `fine_cases`

| Kolom | Sebelum | Sesudah |
|---|---|---|
| `book_copy_id` | tidak ada | `BIGINT NULL` FK, `SET NULL` |

---

## 6. Diagram Alur Referensi (bukan FK, tapi penting)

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

---

## 7. Query Patokan (harus didukung skema ini)

### 7.1 Ketersediaan per judul (menggantikan `scopeAvailable`)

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

### 7.2 Riwayat lengkap satu eksemplar

```sql
SELECT e.*, u.name AS actor_name
FROM book_copy_events e
LEFT JOIN users u ON u.id = e.actor_id
WHERE e.book_copy_id = ?
ORDER BY e.created_at DESC;
```

### 7.3 Eksemplar yang harus ada di rak tapi belum discan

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

### 7.4 Deteksi eksemplar hilang (2 sesi berturut)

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

### 7.5 Reservasi kedaluwarsa

```sql
SELECT * FROM book_copies
WHERE circulation_status = 'reserved'
  AND reserved_until IS NOT NULL
  AND reserved_until < NOW();
```

---

## 8. Catatan Konsistensi dengan Dokumen Lain

| Dokumen | Kaitan |
|---|---|
| `05-BOOK-COPY-LIFECYCLE.md` | Nilai enum `circulation_status`/`condition`/`label_status` didefinisikan di sana |
| `08-DATA-MIGRATION-STRATEGY.md` | Cara mengisi `book_copies` dari `books.stock` |
| `09-BACKEND-ARCHITECTURE.md` | Model, observer, service yang memakai tabel ini |
| `21-ARCHITECTURE-DECISION-RECORDS.md` | ADR-001 (ULID+copy_code), ADR-003 (loan_batch_id), ADR-004 (stock cache) |

Semua nilai enum di dokumen ini **harus** identik dengan `05-BOOK-COPY-LIFECYCLE.md` §1. Bila ada perbedaan, dokumen 05 yang menang.
