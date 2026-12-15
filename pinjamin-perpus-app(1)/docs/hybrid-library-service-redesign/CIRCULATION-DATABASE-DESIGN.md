# CIRCULATION DATABASE DESIGN

Status dokumen: **rancangan saja**. Tidak ada migrasi yang dibuat atau
dijalankan. Semua perubahan bersifat *additive* (tidak ada `DROP COLUMN`, tidak
ada perubahan tipe yang merusak).

---

## 1. Prinsip

1. Model stok dipertahankan: `books.stock` per judul, tanpa tabel eksemplar.
2. `borrowings` tetap **satu baris per buku**. Tidak ada `loan_items`.
3. Riwayat tidak boleh hilang: FK ke `books`/`members` dari tabel riwayat
   memakai `restrict` (bukan `cascade`).
4. Ketersediaan tetap **turunan**, tidak disimpan.
5. Kolom baru harus punya default/NULL agar data lama valid.

---

## 2. Kondisi existing (relevan)

| Tabel | Kolom penting | Catatan |
|---|---|---|
| `books` | `id, title, isbn (required, unique), stock, ...` | `available_stock` = accessor; **tidak** menghitung `waiting_return` (F-07) |
| `borrowings` | `id, member_id, book_id, borrow_date, due_date, return_date, status, fine, book_condition, condition_on_loan, source, processed_by, received_by, notes` | FK `cascade` -> riwayat bisa hilang (F-12) |
| `extension_requests` | `id, borrowing_id, member_id, request_date, current_due_date, requested_due_date, new_due_date, extension_days, requested_days, reason, status, processed_by, processed_date, rejection_reason, source` | status `pending/approved/rejected` |
| `fine_cases` | `id, member_id, borrowing_id, case_number, type, status, total_amount, paid_amount, outstanding_amount, ...` | dibuat saat kembali |
| `fine_charges` | `id, fine_case_id, charge_type, description, days_late, rate, amount` | rincian |
| `fine_transactions` | `id, fine_case_id, amount, payment_method, ...` | pembayaran |
| `transaction_audit_logs` | `actor_type, actor_id, channel, action, subject_type, subject_id, before, after, ip, user_agent, notes` | append-only |

Tabel yang **tidak** ada: `return_requests`, `loan_items`, `book_copies`,
`reservations`.

---

## 3. Perubahan yang diusulkan (M-series)

### M1. `borrowings.rejection_reason`

| Aspek | Isi |
|---|---|
| Tujuan | menyimpan alasan penolakan tanpa menimpa `notes` (F-05/F-06) |
| Kolom | `rejection_reason VARCHAR(500) NULL`, `rejection_notes TEXT NULL` |
| Index | tidak perlu |
| Rollback | `dropColumn` keduanya |
| Risiko | rendah (nullable) |
| Status | disetujui (bagian dari rancangan) |

Catatan: `notes` tetap dipakai untuk catatan operasional; alasan penolakan
terpisah agar bisa dilaporkan.

### M2. `return_requests` (tabel baru)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint PK | |
| `borrowing_id` | bigint FK -> `borrowings.id` | `cascade` (request ikut hilang bersama pinjaman) |
| `member_id` | bigint FK -> `members.id` | denormalisasi untuk query |
| `request_date` | datetime | kapan anggota mengajukan |
| `status` | enum(`pending`,`approved`,`rejected`,`cancelled`) | default `pending` |
| `approved_by` | bigint FK -> `users.id` NULL | |
| `approved_at` | datetime NULL | |
| `rejected_by` | bigint FK -> `users.id` NULL | |
| `rejected_at` | datetime NULL | |
| `rejection_reason` | varchar(50) NULL | kategori |
| `rejection_notes` | text NULL | catatan |
| `condition_on_return` | enum(`good`,`fair`,`poor`,`lost`) NULL | diisi saat approve |
| `source` | varchar(20) default `mobile` | |
| `notes` | text NULL | |
| timestamps | | |

Index: `(borrowing_id, status)`, `(status, created_at)`.

### M3. Index komposit (kinerja)

| Tabel | Index | Alasan |
|---|---|---|
| `borrowings` | `(book_id, status)` | hitung stok tersedia (query terpanas) |
| `borrowings` | `(member_id, status)` | kuota & daftar pinjaman aktif |
| `borrowings` | `(status, due_date)` | daftar terlambat |
| `extension_requests` | `(borrowing_id, status)` | cek batas & pending |
| `extension_requests` | `(status, created_at)` | inbox |
| `return_requests` | `(borrowing_id, status)` | cek pending |
| `fine_cases` | `(member_id, status)` | outstanding fines |

### M4. `borrowings.source` NOT NULL dengan default

| Aspek | Isi |
|---|---|
| Tujuan | menghapus `unknown` untuk data baru (F-09) |
| Perubahan | kolom sudah ada; set `default('web_staff')` + backfill opsional data lama |
| Risiko | sedang bila backfill salah; backfill **tidak** wajib untuk perilaku |

### M5. Kebijakan FK `restrict` untuk riwayat

**Status: DISETUJUI — D-08(a).**

| Tabel | Kolom | Sekarang | Usulan |
|---|---|---|---|
| `borrowings` | `book_id` | cascade | **restrict** |
| `borrowings` | `member_id` | cascade | **restrict** |
| `extension_requests` | `member_id` | cascade | **restrict** |
| `fine_cases` | `member_id` | cascade | **restrict** |

Konsekuensi: `BookController@destroy` / `MemberController@destroy` harus
mengembalikan pesan yang jelas ("tidak dapat dihapus, ada riwayat transaksi")
dan menawarkan non-aktifkan sebagai alternatif. Butuh D-08.

### M6 (opsional). `transaction_audit_logs.idempotency_key`

`VARCHAR(64) NULL` + unique index `(action, idempotency_key)`. Hanya jika
idempotensi ingin benar-benar dijamin DB (rekomendasi).

### M7. `member_qr_tokens` (tabel baru)

**Status: DISETUJUI — D-09(b).** Menghapus password dari QR anggota (F-15).

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint PK | |
| `member_id` | bigint FK -> `members.id` | `cascade` |
| `token_hash` | varchar(64) | SHA-256 dari token mentah; token mentah tidak disimpan |
| `expires_at` | datetime | rekomendasi 60 detik |
| `used_at` | datetime NULL | sekali pakai; diisi saat ditukar |
| `created_by` | bigint NULL | staff/mobile yang membuat |
| timestamps | | |

Index: unique `token_hash`, `(member_id, expires_at)`.

Konsekuensi: `GET /mobile/members/{id}/qr` tidak lagi mengembalikan password;
kartu lama harus dicetak ulang; login QR lama dinonaktifkan pada rilis yang sama.

---

## 4. ERD ringkas (proposed delta)

```mermaid
erDiagram
    members ||--o{ borrowings : restrict
    books   ||--o{ borrowings : restrict
    borrowings ||--o{ extension_requests : cascade
    borrowings ||--o{ return_requests : cascade
    members ||--o{ return_requests : restrict
    borrowings ||--o{ fine_cases : "null on delete"
    members ||--o{ fine_cases : restrict

    borrowings {
        bigint id PK
        bigint member_id FK
        bigint book_id FK
        date due_date
        date return_date
        enum status
        string source "web_staff|mobile"
        string rejection_reason "NEW"
        text rejection_notes "NEW"
    }
    return_requests {
        bigint id PK
        bigint borrowing_id FK
        bigint member_id FK
        datetime request_date
        enum status "pending|approved|rejected|cancelled"
        bigint approved_by
        datetime approved_at
        string rejection_reason
        enum condition_on_return
        string source
    }
```

---

## 5. Query kunci (target)

### Ketersediaan (satu definisi)

```sql
SELECT b.id, b.title, b.stock,
       GREATEST(0, b.stock - COALESCE(l.cnt,0)) AS available_stock
FROM books b
LEFT JOIN (
  SELECT book_id, COUNT(*) cnt FROM borrowings
  WHERE status IN ('pending','active','overdue','waiting_return')
  GROUP BY book_id
) l ON l.book_id = b.id
WHERE b.id IN (:ids);
```

### Pinjaman aktif anggota

```sql
SELECT * FROM borrowings
WHERE member_id = :id
  AND status IN ('active','overdue','waiting_return')
ORDER BY due_date;
```

### Jumlah perpanjangan terpakai

```sql
SELECT COUNT(*) FROM extension_requests
WHERE borrowing_id = :id AND status = 'approved';
```

### Inbox terpadu (union)

```sql
SELECT 'borrow' AS type, id, member_id, created_at, status FROM borrowings WHERE status='pending'
UNION ALL
SELECT 'return', id, member_id, request_date, status FROM return_requests WHERE status='pending'
UNION ALL
SELECT 'renewal', id, member_id, request_date, status FROM extension_requests WHERE status='pending'
ORDER BY created_at DESC;
```

(Pada implementasi, pisahkan query per jenis agar index terpakai optimal;
`UNION ALL` dipakai untuk hitungan badge.)

---

## 6. Data lama & migrasi aman

| Situasi | Perlakuan |
|---|---|
| `borrowings` lama tanpa `source` akurat | biarkan; riwayat menampilkan "Tidak diketahui" |
| `borrowings.waiting_return` tanpa `return_requests` | UI pengajuan menampilkan entri virtual dari status pinjaman (fallback) |
| `extension_requests` lama dengan `new_due_date` | tetap dibaca untuk riwayat |
| `notes` yang sudah berisi alasan penolakan | tidak dimigrasikan otomatis; hanya data baru memakai kolom baru |
| `books.stock` < pinjaman aktif | laporkan sebagai anomali (skrip audit read-only), jangan auto-ubah |

Backfill **tidak wajib** untuk go-live karena semua fitur baru bekerja dengan
data baru; backfill hanya untuk laporan historis.

---

## 7. Perkiraan dampak ukuran

| Perubahan | Dampak |
|---|---|
| 2 kolom nullable di `borrowings` | sangat kecil |
| `return_requests` | 1 baris per pengembalian mobile |
| 7 index | tulis lebih lambat sedikit, baca jauh lebih cepat |
| `restrict` FK | tidak menambah ukuran |

---

## 8. Rollback plan

| Migrasi | Rollback |
|---|---|
| M1 | drop 2 kolom (data alasan baru hilang, transaksi tetap valid) |
| M2 | drop tabel `return_requests` (status pinjaman `waiting_return` tetap ada) |
| M3 | drop index |
| M4 | kembalikan default lama |
| M5 | kembalikan ke `cascade` |
| M6 | drop kolom + index |
| M7 | drop tabel `member_qr_tokens`; login QR kembali ke perilaku lama (tidak disarankan) |

Semua migrasi M1–M6 dapat dibalik tanpa kehilangan data transaksi inti
(kecuali data yang memang baru dibuat oleh fitur baru).