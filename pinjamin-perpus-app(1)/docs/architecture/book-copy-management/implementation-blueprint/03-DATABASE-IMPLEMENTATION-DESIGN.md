# 03 — Database Implementation Design
## Book Copy Management — PinjamIn Perpus

> Semua DDL adalah **usulan desain**. Nama constraint wajib diverifikasi sebelum `DROP`.
> Target DB: MySQL 8.x (produksi), SQLite (test). Setiap DDL harus tetap aman di SQLite atau diberi guard `DB::getDriverName()` seperti pola migration yang sudah ada.

---

## 1. Audit Database Eksisting

| Objek | Kondisi aktual (diverifikasi) | Relevansi |
|---|---|---|
| `books` | `id, title, author, publisher, publish_year, isbn(unique), category_id, stock, replacement_price, description, cover, pages, language, timestamps` | Judul + cache stok |
| `borrowings` | `id, member_id, book_id, borrow_date, due_date, return_date, status(enum 6), fine, book_condition(enum 5), condition_on_loan, processed_by, received_by, source, notes` | Sirkulasi per judul |
| `extension_requests` | ada, `source` | Perpanjangan |
| `fine_cases` | `id, code, member_id, borrowing_id, status, origin, subtotal/paid/outstanding, currency, issued_at, due_at, paid_at, created_by_user_id, notes, metadata` | Denda per peminjaman |
| `fine_charges`, `fine_transactions`, `fine_payments` | ada | Rincian & pembayaran |
| `members`, `users`, `roles`, `permissions`, `permission_role` | ada | RBAC |
| `transaction_audit_logs` | `actor_type, actor_id, channel, action, subject_type, subject_id, before, after, ip, user_agent, notes, created_at` | **Audit utama (dipakai ulang)** |
| `staff_activity_logs` | ada | Audit akun staff |
| `notifications`, `notification_logs`, `device_tokens`, `notification_preferences` | ada | Notifikasi |
| `locations`, `book_copies`, `book_copy_events`, `inspection_sessions`, `copy_inspections`, `copy_maintenance` | **tidak ada** | Harus dibuat |

**Kesimpulan audit**
1. Tidak ada satu pun objek yang mewakili salinan fisik → tabel baru diperlukan.
2. `books.stock` diinput manual dan tidak dapat diaudit → sumber tunggal masalah GAP-06.
3. `transaction_audit_logs` sudah memenuhi kebutuhan audit eksemplar → **jangan** membuat `audit_logs` (ADR-013).
4. `fine_cases` sudah per peminjaman → cukup tambah `book_copy_id` nullable.
5. Tidak ada tabel `locations` → rak masih teks bebas di header laporan; perlu master data minimal.

---

## 2. Prinsip Skema

| Prinsip | Konsekuensi |
|---|---|
| Aditif dulu, destruktif kemudian | Fase 1 hanya `CREATE TABLE` + `ADD COLUMN NULL` |
| Histori tidak boleh hilang | `borrowings.book_copy_id` nullable; `copy_code` tidak pernah dipakai ulang |
| Immutability identitas | `ulid`, `copy_code`, `book_id`, `copy_seq` tidak dapat diubah aplikasi |
| Enum di aplikasi, bukan DB (untuk nilai yang mungkin tumbuh) | `book_copy_events.event_type` VARCHAR; status/kondisi tetap ENUM karena stabil |
| Delete = retire | `ON DELETE RESTRICT` pada semua FK yang menyentuh eksemplar |
| Append-only | `book_copy_events` tanpa `updated_at`, tanpa UPDATE/DELETE aplikasi |
| Satu sumber cache | Hanya `books.stock` yang di-cache; `available_stock` tetap accessor |

---

## 3. Conceptual ERD

```mermaid
erDiagram
    CATEGORY ||--o{ BOOK : "mengklasifikasi"
    BOOK ||--o{ BOOK_COPY : "1 judul : N salinan"
    LOCATION ||--o{ BOOK_COPY : "menyimpan"
    MEMBER ||--o{ BORROWING : "meminjam"
    BOOK_COPY ||--o{ BORROWING : "dipinjamkan sebagai"
    BOOK_COPY ||--o{ BOOK_COPY_EVENT : "mencatat"
    INSPECTION_SESSION ||--o{ COPY_INSPECTION : "berisi"
    BOOK_COPY ||--o{ COPY_INSPECTION : "diperiksa"
    BOOK_COPY ||--o{ COPY_MAINTENANCE : "diperbaiki"
    BOOK_COPY ||--o{ FINE_CASE : "menyebabkan"
    BORROWING ||--o{ FINE_CASE : "menghasilkan"
    USER ||--o{ BOOK_COPY_EVENT : "melakukan"

    BOOK {
        bigint id PK
        string title
        string isbn
        int stock "cache"
    }
    BOOK_COPY {
        bigint id PK
        char ulid UK
        varchar copy_code UK
        bigint book_id FK
        bigint location_id FK
        enum circulation_status
        enum condition
        enum label_status
    }
    BOOK_COPY_EVENT {
        bigint id PK
        bigint book_copy_id FK
        varchar event_type
        varchar from_status
        varchar to_status
    }
```

---

## 4. Logical ERD (kardinalitas & aturan)

| Relasi | Kardinalitas | Wajib? | Aturan |
|---|---|---|---|
| `books` → `book_copies` | 1 : 0..N | tidak (buku boleh belum punya salinan) | `ON DELETE RESTRICT` — judul tidak boleh dihapus selama ada salinan |
| `locations` → `book_copies` | 1 : 0..N | lokasi salinan nullable | `ON DELETE SET NULL` |
| `book_copies` → `borrowings` | 1 : 0..N | `book_copy_id` nullable (histori lama) | Satu salinan maksimal satu transaksi aktif (unique generated) |
| `book_copies` → `book_copy_events` | 1 : 0..N | event wajib untuk setiap transisi | `ON DELETE RESTRICT`, append-only |
| `inspection_sessions` → `copy_inspections` | 1 : 0..N | — | `ON DELETE CASCADE` |
| `book_copies` → `copy_inspections` | 1 : 0..N | — | unik per sesi |
| `book_copies` → `copy_maintenance` | 1 : 0..N | — | maksimum satu kasus terbuka (aturan service) |
| `book_copies` → `fine_cases` | 1 : 0..N | nullable | Denda tetap milik member |

---

## 5. Physical DDL

### 5.1 `locations`

```sql
CREATE TABLE locations (
    id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code        VARCHAR(20)  NOT NULL,
    name        VARCHAR(100) NOT NULL,
    parent_id   BIGINT UNSIGNED NULL,
    floor       VARCHAR(20)  NULL,
    zone        VARCHAR(20)  NULL,
    shelf       VARCHAR(20)  NULL,
    description VARCHAR(255) NULL,
    is_active   BOOLEAN      NOT NULL DEFAULT TRUE,
    created_at  TIMESTAMP    NULL,
    updated_at  TIMESTAMP    NULL,
    UNIQUE KEY uq_locations_code (code),
    KEY idx_locations_parent (parent_id),
    KEY idx_locations_active (is_active),
    CONSTRAINT fk_locations_parent FOREIGN KEY (parent_id)
        REFERENCES locations (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Seed minimum: `('UNASSIGNED','Belum Ditentukan')`. Format kode baku menunggu GAP-07; kolom dibatasi `VARCHAR(20)` + unique.

### 5.2 `book_copies`

```sql
CREATE TABLE book_copies (
    id                     BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ulid                   CHAR(26)        NOT NULL,
    copy_code              VARCHAR(24)     NOT NULL,
    book_id                BIGINT UNSIGNED NOT NULL,
    copy_seq               SMALLINT UNSIGNED NOT NULL,      -- ADR-015
    location_id            BIGINT UNSIGNED NULL,

    circulation_status     ENUM('pending_label','available','on_loan',
                                'maintenance','lost','retired')
                           NOT NULL DEFAULT 'pending_label',
    condition              ENUM('excellent','good','fair','poor','damaged')
                           NOT NULL DEFAULT 'good',
    label_status           ENUM('pending','printed','applied','damaged')
                           NOT NULL DEFAULT 'pending',

    acquired_at            DATE            NULL,
    acquisition_source     ENUM('purchase','donation','transfer','other') NULL,
    acquisition_price      INT UNSIGNED    NULL,
    replacement_price      INT UNSIGNED    NULL,

    needs_investigation    BOOLEAN         NOT NULL DEFAULT FALSE,
    investigation_opened_at TIMESTAMP      NULL,

    lost_reported_at       TIMESTAMP       NULL,
    retired_at             TIMESTAMP       NULL,
    retired_reason         VARCHAR(255)    NULL,
    last_inspected_at      TIMESTAMP       NULL,
    notes                  TEXT            NULL,

    created_by             BIGINT UNSIGNED NULL,
    created_at             TIMESTAMP       NULL,
    updated_at             TIMESTAMP       NULL,

    UNIQUE KEY uq_book_copies_code (copy_code),
    UNIQUE KEY uq_book_copies_ulid (ulid),
    UNIQUE KEY uq_book_copies_book_seq (book_id, copy_seq),
    KEY idx_book_copies_book_status (book_id, circulation_status),
    KEY idx_book_copies_status (circulation_status),
    KEY idx_book_copies_condition (condition),
    KEY idx_book_copies_location (location_id),
    KEY idx_book_copies_label (label_status),
    KEY idx_book_copies_investigation (needs_investigation),

    CONSTRAINT fk_book_copies_book FOREIGN KEY (book_id)
        REFERENCES books (id) ON DELETE RESTRICT,
    CONSTRAINT fk_book_copies_location FOREIGN KEY (location_id)
        REFERENCES locations (id) ON DELETE SET NULL,
    CONSTRAINT fk_book_copies_created_by FOREIGN KEY (created_by)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

**Check constraint (MySQL 8.0.16+):**

```sql
ALTER TABLE book_copies
    ADD CONSTRAINT chk_book_copies_retired
    CHECK (retired_at IS NULL OR retired_reason IS NOT NULL);
```

**Catatan kolom kunci**

| Kolom | Alasan keberadaan | Alternatif yang ditolak |
|---|---|---|
| `ulid` | ID non-sekuensial untuk API publik & relasi | expose `id` → enumerable |
| `copy_code` | Identitas manusia/QR | ULID 26 char di QR → sulit dibaca |
| `copy_seq` | Generator deterministik + audit "salinan ke-N" | hitung `COUNT(*)` → rawan race & tidak stabil saat unit retired |
| `label_status` | Memisahkan kesiapan stiker dari kesiapan pinjam | murni turunan `pending_label` → kehilangan info stiker rusak |
| `replacement_price` | Override harga per unit | selalu ambil dari `books` → tidak fleksibel untuk donasi/edisi berbeda |

### 5.3 `book_copy_events`

```sql
CREATE TABLE book_copy_events (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_copy_id   BIGINT UNSIGNED NOT NULL,
    event_type     VARCHAR(40)  NOT NULL,
    from_status    VARCHAR(20)  NULL,
    to_status      VARCHAR(20)  NULL,
    from_condition VARCHAR(20)  NULL,
    to_condition   VARCHAR(20)  NULL,
    actor_id       BIGINT UNSIGNED NULL,
    actor_role     VARCHAR(20)  NULL,
    reason         VARCHAR(255) NULL,
    metadata       JSON         NULL,
    ip_address     VARCHAR(45)  NULL,
    created_at     TIMESTAMP    NULL,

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

### 5.4 `inspection_sessions`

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

### 5.5 `copy_inspections`

```sql
CREATE TABLE copy_inspections (
    id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    inspection_session_id BIGINT UNSIGNED NOT NULL,
    book_copy_id          BIGINT UNSIGNED NOT NULL,
    result                ENUM('found','not_found','skipped','damaged') NOT NULL,
    condition_observed    ENUM('excellent','good','fair','poor','damaged') NULL,
    location_observed_id  BIGINT UNSIGNED NULL,
    notes                 VARCHAR(255) NULL,
    photos                JSON         NULL,
    inspected_by          BIGINT UNSIGNED NULL,
    inspected_at          TIMESTAMP    NOT NULL,
    created_at            TIMESTAMP    NULL,
    updated_at            TIMESTAMP    NULL,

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

### 5.6 `copy_maintenance`

```sql
CREATE TABLE copy_maintenance (
    id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_copy_id   BIGINT UNSIGNED NOT NULL,
    source         ENUM('inspection','return','report','manual') NOT NULL DEFAULT 'manual',
    inspection_id  BIGINT UNSIGNED NULL,
    borrowing_id   BIGINT UNSIGNED NULL,
    severity       ENUM('minor','moderate','severe') NOT NULL DEFAULT 'minor',
    status         ENUM('reported','assessed','in_progress','completed',
                        'unrepairable','cancelled') NOT NULL DEFAULT 'reported',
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

### 5.7 Perubahan `borrowings`

```sql
ALTER TABLE borrowings
    ADD COLUMN book_copy_id      BIGINT UNSIGNED NULL AFTER book_id,
    ADD COLUMN loan_batch_id     CHAR(26)        NULL AFTER book_copy_id,
    ADD COLUMN checkout_key      VARCHAR(64)     NULL AFTER loan_batch_id,
    ADD COLUMN requested_copy_code VARCHAR(24)   NULL AFTER checkout_key,
    ADD COLUMN outcome           ENUM('returned_good','returned_damaged','lost','cancelled')
                                 NULL AFTER book_condition,
    ADD COLUMN active_copy_id    BIGINT UNSIGNED
        GENERATED ALWAYS AS (
            CASE WHEN status IN ('pending','active','overdue','waiting_return')
                 THEN book_copy_id ELSE NULL END
        ) STORED,
    ADD KEY idx_borrowings_batch (loan_batch_id),
    ADD KEY idx_borrowings_copy (book_copy_id),
    ADD UNIQUE KEY uq_borrowings_active_copy (active_copy_id),
    ADD UNIQUE KEY uq_borrowings_checkout_item (checkout_key, book_copy_id),
    ADD CONSTRAINT fk_borrowings_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE RESTRICT;
```

**Catatan**
- `active_copy_id` = mekanisme anti double-loan di level DB (ADR-012). `status` disertakan agar `overdue`/`waiting_return` tetap menahan slot. Baris `pending` **tidak** menahan slot karena `book_copy_id` masih NULL (tidak ada reservasi).
- `checkout_key` = idempotency batas checkout. `UNIQUE (checkout_key, book_copy_id)` mencegah dua baris untuk eksemplar yang sama pada satu request; baris berbeda dalam batch tetap boleh (NULL `checkout_key` diperbolehkan berulang di MySQL).
- `requested_copy_code` = **preferensi** eksemplar dari anggota saat mengajukan pinjam. Tidak ada FK/unique dan tidak mengunci stok; staff dapat memilih kode lain saat konfirmasi. **Tidak ada reservasi.**
- `outcome` (ADR-011) memisahkan hasil dari `book_condition` legacy.
- SQLite tidak mendukung `GENERATED ... STORED` pada versi lama: di test, gunakan guard `DB::getDriverName() !== 'sqlite'` dan uji anti-double-loan lewat service test.

### 5.8 Perubahan `fine_cases`

```sql
ALTER TABLE fine_cases
    ADD COLUMN book_copy_id BIGINT UNSIGNED NULL AFTER borrowing_id,
    ADD KEY idx_fine_cases_copy (book_copy_id),
    ADD CONSTRAINT fk_fine_cases_copy FOREIGN KEY (book_copy_id)
        REFERENCES book_copies (id) ON DELETE SET NULL;
```

### 5.9 Perubahan `books` (minimal)

```sql
-- Tidak ada kolom baru. ISBN (C-01) ditunda: lihat GAP-11.
-- Index pencarian yang sudah ada dipertahankan.
```

**Keputusan:** blueprint ini **tidak** mengubah `books` selain relasi Eloquent. `stock` tetap ada sebagai cache (ADR-004). Ini menjaga migration tetap aditif dan rollback murah.

### 5.10 `transaction_audit_logs` (dipakai ulang)

Tidak ada DDL. Nilai yang dipakai:

| Kolom | Nilai untuk eksemplar |
|---|---|
| `subject_type` | `BookCopy` |
| `subject_id` | `book_copies.id` |
| `action` | `copy.registered`, `copy.retired`, `copy.lost`, `copy.found`, `copy.condition_changed`, `copy.override` |
| `metadata` (di `before`/`after`) | snapshot field yang berubah |

---

## 6. Relational Mapping (Eloquent)

| Tabel | Model | Relasi |
|---|---|---|
| `locations` | `Location` | `hasMany(BookCopy)` |
| `book_copies` | `BookCopy` | `belongsTo(Book)`, `belongsTo(Location)`, `hasMany(BookCopyEvent)`, `hasMany(Borrowing)`, `hasMany(CopyInspection)`, `hasMany(CopyMaintenance)`, `hasMany(FineCase)` |
| `book_copy_events` | `BookCopyEvent` | `belongsTo(BookCopy)`, `belongsTo(User,'actor_id')` |
| `inspection_sessions` | `InspectionSession` | `hasMany(CopyInspection)`, `belongsTo(User,'assigned_to')` |
| `copy_inspections` | `CopyInspection` | `belongsTo(InspectionSession)`, `belongsTo(BookCopy)` |
| `copy_maintenance` | `CopyMaintenance` | `belongsTo(BookCopy)`, `belongsTo(CopyInspection)`, `belongsTo(Borrowing)` |
| `books` | `Book` | + `hasMany(BookCopy)` , `copies()` |
| `borrowings` | `Borrowing` | + `belongsTo(BookCopy,'book_copy_id')` |
| `fine_cases` | `FineCase` | + `belongsTo(BookCopy,'book_copy_id')` |

**Aturan RM-01.** Model `Book` **tidak** mendapat kolom `copies_count` tersimpan; gunakan `withCount('copies')` atau query agregat.
**Aturan RM-02.** `BookCopy` memakai `$timestamps = true`; `BookCopyEvent` memakai `public $timestamps = false` dan hanya `created_at`.
**Aturan RM-03.** `BookCopy` memakai `protected $guarded = ['id','ulid','copy_code','copy_seq','book_id']` untuk mencegah mass assignment identitas (ADR-014).

---

## 7. Index Strategy

| Tabel | Index | Query yang dilayani | Estimasi selectivity |
|---|---|---|---|
| `book_copies` | `uq_book_copies_code` | resolve QR, input manual | 1 baris (unique) |
| `book_copies` | `(book_id, circulation_status)` | daftar salinan per judul, hitung tersedia | tinggi |
| `book_copies` | `(circulation_status)` | dashboard "berapa tersedia/hilang" | rendah–sedang |
| `book_copies` | `(condition)` | daftar rusak | rendah |
| `book_copies` | `(location_id)` | pindah rak / opname per rak | sedang |
| `book_copies` | `(label_status)` | antrean cetak label | sedang |
| `book_copies` | `(needs_investigation)` | daftar investigasi | tinggi (jarang TRUE) |
| `book_copy_events` | `(book_copy_id, created_at)` | timeline detail | tinggi |
| `book_copy_events` | `(event_type)`, `(created_at)` | laporan event, retensi | rendah/sedang |
| `copy_inspections` | `(inspection_session_id, book_copy_id)` unique | idempotensi scan | unique |
| `copy_inspections` | `(book_copy_id, inspected_at)` | riwayat inspeksi unit | tinggi |
| `copy_maintenance` | `(book_copy_id, status)` | kasus terbuka | tinggi |
| `borrowings` | `uq_borrowings_active_copy` | anti double-loan | unique |
| `borrowings` | `(loan_batch_id)` | tampilan batch | sedang |
| `borrowings` | `(book_copy_id)` | riwayat unit | sedang |
| `fine_cases` | `(book_copy_id)` | denda per unit | sedang |

**Index yang tidak dibuat (sengaja):** index gabungan `(book_id, condition, circulation_status)`. Query pemilihan eksemplar sudah difilter `(book_id, circulation_status)` lalu `condition` dievaluasi di 1–3 baris; index tambahan hanya menambah biaya tulis.

**Estimasi ukuran (3 tahun, asumsi 20.000 eksemplar, 60.000 event, 1.500 sesi inspeksi):**

| Tabel | Baris | Ukuran perkiraan |
|---|---|---|
| `book_copies` | 20.000 | ~8 MB data + ~6 MB index |
| `book_copy_events` | 60.000–150.000 | ~40 MB + 25 MB index |
| `copy_inspections` | 100.000 | ~20 MB + 12 MB index |
| `copy_maintenance` | 2.000 | < 1 MB |
| `borrowings` (tambahan kolom) | 50.000 | +~3 MB |

**Pemisahan target vs aktual:** angka di atas adalah **estimasi desain**, bukan hasil pengukuran. Pengukuran wajib dilakukan pada fase F9 (`10` §7) dengan `EXPLAIN ANALYZE` pada 6 query patokan di §8.

---

## 8. Query Patokan

### 8.1 Ketersediaan per judul (pengganti `scopeAvailable`)

```sql
SELECT b.id, b.title,
       COUNT(c.id) AS copies_total,
       SUM(c.circulation_status = 'available') AS copies_available
FROM books b
LEFT JOIN book_copies c
       ON c.book_id = b.id
      AND c.circulation_status IN ('available','on_loan','maintenance','pending_label')
GROUP BY b.id, b.title;
```

### 8.2 Pemilihan eksemplar untuk checkout

```sql
SELECT id, copy_code
FROM book_copies
WHERE book_id = :book_id
  AND circulation_status = 'available'
  AND condition IN ('excellent','good','fair')
ORDER BY copy_seq ASC
LIMIT 1
FOR UPDATE SKIP LOCKED;
```

### 8.3 Timeline satu eksemplar (1 query, tanpa N+1)

```sql
SELECT e.*, u.name AS actor_name
FROM book_copy_events e
LEFT JOIN users u ON u.id = e.actor_id
WHERE e.book_copy_id = :copy_id
ORDER BY e.created_at DESC, e.id DESC
LIMIT 50 OFFSET :offset;
```

### 8.4 Eksemplar yang seharusnya ada di rak tetapi tidak discan

```sql
SELECT c.id, c.copy_code, b.title
FROM book_copies c
JOIN books b ON b.id = c.book_id
LEFT JOIN copy_inspections i
       ON i.book_copy_id = c.id AND i.inspection_session_id = :session_id
WHERE c.circulation_status IN ('available','pending_label')
  AND i.id IS NULL
ORDER BY c.copy_code;
```

### 8.5 Deteksi hilang: dua sesi berturut `not_found`

```sql
WITH last_two AS (
    SELECT ci.book_copy_id, ci.result,
           ROW_NUMBER() OVER (PARTITION BY ci.book_copy_id ORDER BY ci.inspected_at DESC) rn
    FROM copy_inspections ci
    WHERE ci.result IN ('found','not_found')
)
SELECT book_copy_id
FROM last_two
WHERE rn <= 2
GROUP BY book_copy_id
HAVING COUNT(*) = 2 AND SUM(result = 'not_found') = 2;
```

### 8.6 Rekonsiliasi stok

```sql
SELECT b.id, b.title, b.stock,
       COUNT(c.id) AS copies_total,
       SUM(c.circulation_status = 'available') AS copies_available,
       SUM(c.circulation_status = 'lost') AS copies_lost,
       b.stock - COUNT(c.id) AS drift
FROM books b
LEFT JOIN book_copies c ON c.book_id = b.id
GROUP BY b.id, b.title, b.stock
HAVING drift <> 0;
```

---

## 9. Konsistensi Transaksi & Konkurensi

### 9.1 Aturan

| ID | Aturan |
|---|---|
| TX-01 | Setiap mutasi status eksemplar berada dalam satu `DB::transaction`. |
| TX-02 | Urutan lock global: `members → books → book_copies → borrowings`. Urutan ini mencegah deadlock antar dua kasir. |
| TX-03 | Validasi ulang dilakukan **di dalam** lock (pola `LoanService::assertCanBorrow` yang sudah ada). |
| TX-04 | Penulisan event berada di transaksi yang sama; gagal event = rollback. |
| TX-05 | `books.stock` dihitung ulang absolut (`COUNT`), bukan increment/decrement, untuk mencegah drift. |
| TX-06 | Retry otomatis (`deadlock` / `lock wait timeout`) maksimal 2x di layer service, bukan controller. |
| TX-07 | Operasi baca-lalu-tulis pada eksemplar wajib memakai `lockForUpdate` pada baris `book_copies`. |

### 9.2 Skenario yang dijamin

| Skenario | Jaminan |
|---|---|
| Dua anggota checkout eksemplar sama | Satu sukses, satu gagal `COPY_ALREADY_ON_LOAN` (unique `active_copy_id`) |
| Dua kasir checkout judul sama (copy berbeda) | Keduanya sukses via `SKIP LOCKED` |
| Scan kembali 2x (double return) | Return kedua `DOUBLE_RETURN`/idempotent dengan `Idempotency-Key` sama |
| Scan ganda saat registrasi massal | Satu request, `copy_seq` unik |
| Checkout request dikirim ulang (retry jaringan) | `checkout_key` sama → mengembalikan batch yang sudah ada (200), bukan 201 baru |
| Inspeksi scan unit sama 2x | `upsert` pada unique `(session, copy)` |
| Permintaan anggota bersamaan dengan checkout | Permintaan tidak mengunci stok; checkout tetap memakai lock pada baris `book_copies` |

### 9.3 Idempotency

| Endpoint | Kunci | Perilaku |
|---|---|---|
| `POST /borrowings/checkout` | `Idempotency-Key` header → `checkout_key` | Key sama + payload sama → 200 batch lama; payload beda → 409 `IDEMPOTENCY_MISMATCH` |
| `POST /borrowings/{id}/checkin` | status transaksi | Return kedua → 409 `DOUBLE_RETURN` |
| `POST /copies/bulk` | `Idempotency-Key` (opsional) | Mencegah duplikasi saat double-click |
| `POST /inspection-sessions/{id}/scan` | unique (session, copy) | Upsert |

---

## 10. Integritas yang Tidak Dijamin Database (dan penjaganya)

| Aturan | Mengapa bukan DB | Penjaga |
|---|---|---|
| Satu kasus maintenance terbuka per unit | Partial unique index tidak portabel | `CopyMaintenanceService` (cek + lock baris copy) |
| `retired_reason` wajib saat retire | CHECK didukung, tapi aplikasi perlu pesan jelas | CHECK + Form Request |
| `condition` layak pinjam | Aturan bisnis dapat berubah | `CopyStatusService` |
| Satu anggota tidak meminjam 2 salinan judul sama | Butuh query lintas baris | `LoanService` (sudah ada) |
| `active_copy_id` di SQLite | Tidak mendukung generated stored pada versi lama | Service test + validasi PHP |

---

## 11. Strategi Migrasi Data Lama

### 11.1 Prinsip

1. **Jangan mengarang eksemplar.** Jumlah salinan tidak boleh diasumsikan dari `books.stock` tanpa verifikasi (GAP-06).
2. **Aditif dulu.** Tabel & kolom baru dibuat tanpa menyentuh data lama.
3. **Dua mode backfill**: `draft` (default, aman) dan `verified` (setelah verifikasi fisik).
4. **Histori tidak dihapus.** Tidak ada `DELETE`/`TRUNCATE` pada data lama.
5. **Rollback tanpa kehilangan data lama.**

### 11.2 Tahapan

| Tahap | Aksi | Reversibel | Downtime |
|---|---|---|---|
| T0 | Pre-flight audit read-only (§11.3) | ya | tidak ada |
| T1 | Buat 6 tabel baru | ya (`DROP TABLE`) | tidak ada |
| T2 | Tambah kolom nullable + index + FK | ya (`DROP COLUMN`) | tidak ada |
| T3 | Seed `locations` (`UNASSIGNED`) | ya | tidak ada |
| T4 | Backfill `book_copies` mode `draft` | ya | tidak ada |
| T5 | Backfill `borrowings.book_copy_id` untuk transaksi **aktif** | ya | tidak ada |
| T6 | Aktifkan observer cache `books.stock` | ya (config flag) | tidak ada |
| T7 | Rekonsiliasi + verifikasi fisik + mode `verified` | ya | tidak ada |
| T8 | Cutover API & UI (feature flag) | ya | tidak ada |
| T9 | Bersihkan kolom/flag sementara (setelah 1–2 rilis) | tidak perlu | tidak ada |

### 11.3 T0 — Pre-flight audit (read-only)

```sql
-- 1. Judul dengan stok 0 tetapi ada peminjaman aktif
SELECT b.id, b.title, b.stock, COUNT(br.id) AS active
FROM books b JOIN borrowings br ON br.book_id = b.id
WHERE br.status IN ('pending','active','overdue','waiting_return')
GROUP BY b.id HAVING b.stock = 0;

-- 2. Judul dengan stok jauh melebihi peminjaman (kandidat stok fiktif)
SELECT id, title, stock FROM books WHERE stock > 50 ORDER BY stock DESC;

-- 3. Total stok yang diklaim vs peminjaman aktif
SELECT SUM(stock) AS claimed, COUNT(*) AS active_loans FROM books, borrowings
WHERE borrowings.status IN ('pending','active','overdue','waiting_return');

-- 4. Judul tanpa ISBN valid (blocker bila ISBN ingin dijadikan nullable)
SELECT id, title, isbn FROM books WHERE isbn IS NULL OR isbn = '';
```

Hasil audit **wajib** dilampirkan sebelum T4 dijalankan.

### 11.4 T4 — Backfill `book_copies`

```
for each book (order by id):
   target = mode == 'verified' ? verified_count[book] : books.stock
   if target == 0: skip
   for seq in 1..target:
       insert book_copies(
          ulid=ULID(), copy_code=PIP-EX-{book.id:04}-{seq:04}, copy_seq=seq,
          book_id=book.id, location_id=UNASSIGNED,
          circulation_status='pending_label',      -- TIDAK langsung available
          condition='good',                        -- default, wajib diverifikasi
          label_status='pending',
          notes='backfill migration T4'
       )
   insert event 'registered' metadata {batch:'bf-t4', source:'migration'}
```

**Mengapa `pending_label`:** unit hasil tebakan tidak boleh langsung dipinjam. Tim menandai `applied` setelah stiker fisik terpasang. Ini juga membuat GAP-06 dapat diselesaikan bertahap tanpa memblokir rilis kode.

### 11.5 T5 — Backfill transaksi aktif

```
for each borrowing where status in ('pending','active','overdue','waiting_return')
    and book_copy_id is null:
   pick first book_copy of same book with circulation_status in ('pending_label','available')
        order by copy_seq, excluding copies already used in this backfill
   set borrowing.book_copy_id = picked.id
   set picked.circulation_status = 'on_loan'
   write event 'loaned' (reason='backfill-active-loan')
```

Bila jumlah transaksi aktif > jumlah salinan tersedia → **berhenti** dan laporkan (indikasi stok kurang, bukan data rusak).

**Transaksi historis** (`returned`, `cancelled`) **tidak** di-backfill: `book_copy_id` tetap `NULL` dan UI menandainya "pra-eksemplar". Menebak eksemplar historis akan menciptakan riwayat palsu.

### 11.6 T6 — Cache `books.stock`

```
stock        = COUNT(book_copies WHERE status NOT IN ('retired','lost'))
available    = COUNT(book_copies WHERE status = 'available')   -- accessor, tidak disimpan
```

Observer dipasang di `BookCopy` (`saved`/`deleted`) dan dipanggil dalam transaksi yang sama. Rekalkulasi absolut, bukan increment (TX-05).

### 11.7 T7 — Rekonsiliasi

Halaman `/copies/reconcile` (admin) menampilkan query §8.6. Aksi:

1. **Cocok** → tidak ada aksi.
2. **Stok > salinan** → tombol "Registrasi kekurangan" (membuat `pending_label`) atau "Koreksi cache" (menetapkan `stock = copies_total`).
3. **Stok < salinan** → tombol "Koreksi cache" (naikkan) + alasan.
4. **Salinan > 0, stok 0** → kemungkinan unit hilang; arahkan ke inspeksi.

Setiap koreksi menulis `transaction_audit_logs` dengan `action='book.stock_reconciled'`.

### 11.8 T8 — Cutover (feature flag)

| Flag | Default | Fungsi |
|---|---|---|
| `FEATURE_BOOK_COPIES` | `false` | Menampilkan menu Eksemplar & endpoint baru |
| `COPIES_ENFORCE_CHECKOUT` | `false` | Checkout wajib memilih eksemplar; false = fallback perilaku lama |
| `COPIES_STOCK_SOURCE` | `books` | `books` \| `copies` — sumber angka katalog |

Urutan cutover: aktifkan menu di staging → uji UAT → aktifkan `COPIES_STOCK_SOURCE=copies` → aktifkan `COPIES_ENFORCE_CHECKOUT=true`.

### 11.9 Rollback

| Tahap | Perintah | Catatan |
|---|---|---|
| T8 | set flag ke nilai lama | tidak menyentuh data |
| T7 | hentikan penggunaan UI | data rekonsiliasi tetap ada |
| T6 | matikan observer (`COPIES_STOCK_SOURCE=books`) | `books.stock` kembali manual |
| T5 | `UPDATE borrowings SET book_copy_id=NULL WHERE ...` | hanya untuk baris hasil backfill |
| T4 | `TRUNCATE book_copies` + event | **hanya di staging**; produksi: biarkan data, nonaktifkan UI |
| T1 | `DROP TABLE` (urutan: events → inspections → maintenance → sessions → copies → locations) | setelah backup |
| T2 | `DROP COLUMN` + `DROP INDEX` | perlu drop FK dahulu |

**Aturan RB-01.** Rollback produksi **tidak** menghapus `book_copy_events` yang sudah berisi hasil verifikasi fisik nyata. Lebih baik mematikan fitur daripada menghapus riwayat.

### 11.10 Verifikasi (V-1..V-8)

| ID | Verifikasi | Lulus bila |
|---|---|---|
| V-1 | Jumlah salinan vs verified count | selisih 0 untuk semua judul terverifikasi |
| V-2 | Transaksi aktif punya `book_copy_id` | 100% |
| V-3 | Tidak ada double active copy | `SELECT COUNT(*) FROM borrowings WHERE active_copy_id IS NOT NULL GROUP BY active_copy_id HAVING COUNT(*)>1` kosong |
| V-4 | `books.stock` = jumlah salinan non-retired/lost | selisih 0 |
| V-5 | Setiap salinan punya event `registered` | 100% |
| V-6 | QR cetak = `copy_code` di DB | 100% sampel 30 |
| V-7 | Katalog mobile `available` = DB | sama untuk 20 judul sampel |
| V-8 | Rollback drill di staging | berhasil tanpa kehilangan data lama |

---

## 12. Contoh Data

### 12.1 `book_copies`

| id | ulid | copy_code | book_id | copy_seq | location_id | circulation_status | condition | label_status |
|---|---|---|---|---|---|---|---|---|
| 1 | 01JQ8Z… | PIP-EX-0007-0001 | 7 | 1 | 3 | on_loan | good | applied |
| 2 | 01JQ8Z… | PIP-EX-0007-0002 | 7 | 2 | 3 | available | fair | applied |
| 3 | 01JQ8Z… | PIP-EX-0007-0003 | 7 | 3 | 3 | maintenance | poor | applied |
| 4 | 01JQ8Z… | PIP-EX-0009-0001 | 9 | 1 | 1 | pending_label | good | pending |
| 5 | 01JQ8Z… | PIP-EX-0009-0002 | 9 | 2 | 1 | lost | good | applied |

### 12.2 `borrowings` (tambahan kolom)

| id | book_id | book_copy_id | loan_batch_id | checkout_key | status | outcome | active_copy_id |
|---|---|---|---|---|---|---|---|
| 91 | 7 | 1 | 01JQ9A… | 3f2c… | active | NULL | 1 |
| 92 | 9 | NULL | NULL | NULL | returned | returned_good | NULL |
| 93 | 7 | 2 | 01JQ9A… | 3f2c… | returned | returned_damaged | NULL |

### 12.3 `book_copy_events`

| id | book_copy_id | event_type | from_status | to_status | from_cond | to_cond | actor_id | metadata |
|---|---|---|---|---|---|---|---|---|
| 1 | 1 | registered | NULL | pending_label | NULL | good | 4 | `{"batch":"reg-1","quantity":3}` |
| 2 | 1 | label_verified | pending_label | available | good | good | 4 | `{"verified_by":4}` |
| 3 | 1 | loaned | available | on_loan | good | good | 2 | `{"borrowing_id":91,"loan_batch_id":"01JQ9A…"}` |
| 4 | 3 | maintenance_opened | available | maintenance | fair | poor | 4 | `{"maintenance_id":8,"reason":"sampul lepas"}` |

---

## 13. Checklist Implementasi Database

- [ ] 6 migration `create_*` + 2 migration `alter_*` dengan `down()` lengkap
- [ ] Guard SQLite untuk generated column
- [ ] Model + relasi + `$guarded` (RM-03)
- [ ] Factory `BookCopyFactory`, `LocationFactory`
- [ ] Seeder `LocationSeeder` (`UNASSIGNED`)
- [ ] Observer cache `books.stock`
- [ ] Command `copies:backfill {--mode=draft|verified}` + `--dry-run`
- [ ] Command `copies:reconcile`
- [ ] Command `copies:verify {V-1..V-8}`
- [ ] Index sesuai §7 (verifikasi `SHOW INDEX`)
- [ ] Query patokan §8 diuji dengan `EXPLAIN`
