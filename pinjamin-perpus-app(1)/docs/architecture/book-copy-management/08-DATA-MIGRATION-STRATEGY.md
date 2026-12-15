# 08 — DATA MIGRATION STRATEGY

Status: **DESIGN ONLY — tidak ada migration dijalankan.**
Prinsip: **expand → backfill → dual-write → verify → contract**. Tidak ada langkah yang memutus layanan.

---

## 1. Kondisi Data Awal (hasil audit read-only)

| Tabel | Baris | Catatan |
|---|---|---|
| `books` | 15 | `stock` total = **OPEN QUESTION** (GAP-06) |
| `borrowings` | 0 | tidak ada data historis untuk di-backfill di DB lokal |
| `members` | 2 | |
| `users` | 4 | |
| `fine_cases` | 0 | |

> **Peringatan:** DB lokal kosong untuk `borrowings`. **Produksi bisa berbeda.** Semua backfill harus idempoten dan tahan terhadap `borrowings` kosong maupun besar.

---

## 2. Prasyarat Sebelum Mulai

| # | Prasyarat | Cara verifikasi |
|---|---|---|
| 1 | Backup penuh database | `mysqldump --single-transaction --routines --triggers` |
| 2 | Backup storage (foto, identitas) | rsync/zip |
| 3 | Nama index unique `books.isbn` diketahui | `SHOW INDEX FROM books` |
| 4 | Tidak ada deployment bersamaan | cek jadwal rilis |
| 5 | Staf tahu bahwa eksemplar akan dibuat dari `stock` | briefing + daftar buku yang stoknya diragukan |
| 6 | Keputusan GAP-06 (apakah `stock` dianggap benar) | keputusan tertulis admin |

> **Blocker:** bila GAP-06 dijawab "stok tidak akurat", backfill tetap dijalankan tetapi **semua eksemplar hasil backfill diberi `label_status = pending`** sehingga tidak bisa dipinjam sebelum diverifikasi fisik. Ini mencegah data salah masuk sirkulasi.

---

## 3. Sembilan Tahap Migrasi

### Tahap 0 — Pre-flight Audit (read-only)

Tujuan: mengukur dampak, menemukan anomali sebelum menyentuh skema.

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

### Tahap 1 — Buat Tabel Baru (aditif, tanpa dampak)

Menjalankan migration 1–6 dan 10 dari `06-DATABASE-ARCHITECTURE.md` §9.

| Objek | Dampak ke kode lama |
|---|---|
| `locations` | tidak ada |
| `book_copies` | tidak ada |
| `book_copy_events` | tidak ada |
| `inspection_sessions` | tidak ada |
| `copy_inspections` | tidak ada |
| `copy_maintenance` | tidak ada |
| `audit_logs` | tidak ada |

**Rollback:** `DROP TABLE` ketujuh tabel (aman, belum dipakai).

### Tahap 2 — Tambah Kolom Nullable ke Tabel Existing

```sql
ALTER TABLE books ADD edition VARCHAR(50) NULL, ADD internal_ref VARCHAR(50) NULL;
ALTER TABLE borrowings ADD book_copy_id BIGINT UNSIGNED NULL,
                       ADD loan_batch_id CHAR(26) NULL,
                       ADD condition_out ENUM(...) NULL,
                       ADD condition_in  ENUM(...) NULL;
ALTER TABLE fine_cases ADD book_copy_id BIGINT UNSIGNED NULL;
```

**Kenapa nullable dulu:** kode lama masih berjalan dan tidak tahu kolom ini. Bila langsung `NOT NULL`, deploy lama akan gagal.

**Rollback:** `DROP COLUMN` (aman, belum ada penulisan).

### Tahap 3 — Seed Lokasi

```sql
INSERT INTO locations (code, name, is_active, created_at, updated_at) VALUES
  ('UNASSIGNED', 'Belum Ditentukan', TRUE, NOW(), NOW());
```

Lokasi `UNASSIGNED` dipakai sebagai `location_id` default hasil backfill, sehingga **hasil backfill** tidak pernah `NULL` lokasi. Kolomnya tetap nullable: eksemplar baru boleh dibuat tanpa lokasi (`10` §3.2), dan lokasi bisa dihapus (`ON DELETE SET NULL`). Yang dijamin adalah: setiap eksemplar hasil migrasi punya lokasi, bukan setiap eksemplar selamanya.

> Format kode rak sebenarnya **OPEN QUESTION (GAP-07)**. Jangan mengarang `A-01-03` tanpa konfirmasi pustakawan.

**Rollback:** `DELETE FROM locations WHERE code = 'UNASSIGNED'` (hanya bila belum direferensikan).

### Tahap 4 — Backfill `book_copies` dari `books.stock`

Inti migrasi. Dijalankan sebagai **Artisan command idempoten**, bukan SQL mentah, agar generator kode & ULID konsisten dengan aplikasi.

```
php artisan books:backfill-copies {--dry-run} {--chunk=100} {--limit=}
```

Algoritma:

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

**Rollback:**

```sql
DELETE e FROM book_copy_events e
JOIN book_copies c ON c.id = e.book_copy_id
WHERE c.notes = 'Hasil migrasi otomatis dari books.stock';

DELETE FROM book_copies WHERE notes = 'Hasil migrasi otomatis dari books.stock';
```

**Verifikasi:**

```sql
SELECT b.id, b.title, b.stock, COUNT(c.id) AS copies
FROM books b LEFT JOIN book_copies c ON c.book_id = b.id
GROUP BY b.id
HAVING copies <> b.stock;
-- harapan: 0 baris
```

### Tahap 5 — Backfill `borrowings.book_copy_id` (historis)

Untuk peminjaman yang **sudah ada** sebelum migrasi.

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

**Rollback:** `UPDATE borrowings SET book_copy_id = NULL, loan_batch_id = NULL;` lalu kembalikan status eksemplar ke `available` untuk yang diubah tahap ini (dikenali dari `book_copy_events.reason = 'migrasi peminjaman aktif'`).

### Tahap 6 — Rekonsiliasi Cache `books.stock`

```
php artisan books:recalculate-stock {--dry-run}
```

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

**Rollback:** nilai `stock` lama disimpan di tabel sementara `_backup_books_stock` sebelum ditimpa.

### Tahap 7 — Dual-Write & Backfill Klien

Kode baru menulis **kedua** jalur selama satu rilis penuh:

| Operasi | Tulis baru | Tulis lama |
|---|---|---|
| Pinjam | `book_copies.circulation_status` | `borrowings.status` |
| Kembali | `book_copies.circulation_status` | `borrowings.status` |
| Stok | cache via observer | — |

Klien lama (mobile versi sebelumnya, web lama) tetap mendapat `stock`, `borrowed_count`, dan `available_stock` dengan **nama field yang sama** → tidak ada breaking change pada bentuk respons. Syaratnya accessor `Book::getAvailableStockAttribute()` dan `getBorrowedCountAttribute()` sudah diubah ke `book_copies` (pekerjaan F2), bukan setelah cutover.

**Rollback:** matikan feature flag `book_copy_enabled=false`. Aplikasi kembali memakai logika `stock` lama. Data baru tetap ada tetapi tidak dipakai.

### Tahap 8 — Verifikasi & Cutover

Checklist verifikasi wajib lulus sebelum menganggap migrasi selesai:

| # | Cek | Query / aksi | Harapan |
|---|---|---|---|
| V-1 | Jumlah eksemplar = stok | §4 verifikasi Tahap 4 | 0 selisih |
| V-2 | Setiap peminjaman aktif punya eksemplar | `SELECT COUNT(*) FROM borrowings WHERE status IN ('pending','active','waiting_return','overdue') AND book_copy_id IS NULL` | 0 |
| V-3 | Tidak ada eksemplar ganda untuk satu peminjaman aktif | `SELECT book_copy_id, COUNT(*) FROM borrowings WHERE status IN ('pending','active','waiting_return','overdue') GROUP BY book_copy_id HAVING COUNT(*)>1` | 0 |
| V-4 | Cache stok konsisten | `books:recalculate-stock --dry-run` | 0 selisih |
| V-5 | Semua eksemplar punya event `created` | `SELECT COUNT(*) FROM book_copies c LEFT JOIN book_copy_events e ON e.book_copy_id=c.id AND e.event_type='created' WHERE e.id IS NULL` | 0 |
| V-6 | Tidak ada `copy_code` duplikat | `SELECT copy_code, COUNT(*) FROM book_copies GROUP BY copy_code HAVING COUNT(*)>1` | 0 |
| V-7 | Tidak ada eksemplar `available` dengan label `pending` yang bisa dipinjam | uji fungsional | ditolak |
| V-8 | Pinjam + kembali satu siklus penuh | uji manual | status & event benar |

### Tahap 9 — Pembersihan (setelah 1–2 rilis stabil)

| Item | Tindakan | Syarat |
|---|---|---|
| `Book::getAvailableStockAttribute()` / `getBorrowedCountAttribute()` | ubah agar menghitung `book_copies` (§`06` §5) | **F2**, bukan Tahap 9 — kalau ditunda, `available_stock` salah selama dual-write |
| `Book::scopeAvailable()` | ganti `whereRaw` menjadi `whereHas('copies', ...)` | **F2** |
| `ReportController::total_borrowed` | ganti `sum(stock) - sum(available_stock)` menjadi `sum(borrowed_count)` | **F5** |
| `books.stock` sebagai input manual | hapus dari `BookController::store/update` | setelah V-1..V-8 lulus |
| `BorrowingController::store()` logika stok | hapus `available_stock <= 0` | setelah dual-write stabil |
| `$book->decrement('stock')` | hapus | setelah V-4 lulus |
| `book_condition_borrow` | hapus penulisan (C-06) | segera, ini bug |
| `returnedTo` eager-load | hapus atau buat relasi (C-07) | segera, ini bug |
| `ScanMode.LOGIN` di mobile | hapus (C-10) | rilis mobile berikutnya |

**Jangan** menghapus kolom `books.stock` atau `borrowings.book_id` pada fase ini. Keduanya masih dipakai laporan.

---

## 4. Matriks Risiko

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

---

## 5. Estimasi Waktu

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

---

## 6. Rencana Rollback Menyeluruh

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

---

## 7. Yang Sengaja Tidak Dilakukan

| Tidak dilakukan | Alasan |
|---|---|
| Membuat eksemplar untuk peminjaman `returned` historis | Akan menciptakan riwayat palsu |
| Menebak kondisi fisik dari data lama | Tidak ada datanya; `good` adalah asumsi eksplisit |
| Menghapus `books.stock` | Masih dipakai laporan & klien lama |
| Mengisi `location_id` dengan kode rak karangan | GAP-07 belum dijawab |
| Migrasi `book_comments` / `book_ratings` | Tabel basi tanpa migration, tidak dipakai kode |
