# 13 — Staging Pre-flight and Data Audit Pack
## Book Copy Management — PinjamIn Perpus

> **Tujuan:** membuktikan bahwa data lama cukup aman untuk di-backfill **sebelum** F2 dijalankan, dan menyiapkan bukti untuk gerbang G-1.
> **Sifat dokumen:** semua perintah di sini **read-only** atau dijalankan di **staging**. Tidak ada perintah yang boleh dijalankan di produksi tanpa persetujuan tertulis.
> **Prasyarat:** `12-OWNER-DECISION-SHEET.md` sudah diisi (minimal D-01 dan D-02).

---

## 1. Aturan Keselamatan

| ID | Aturan |
|---|---|
| PRE-01 | Semua query audit dijalankan pada **salinan** database (staging/restore), bukan produksi langsung. |
| PRE-02 | Sebelum F1: backup penuh + verifikasi checksum + uji restore ke staging. |
| PRE-03 | Tidak ada `UPDATE`/`DELETE`/`ALTER` pada tahap audit. |
| PRE-04 | Hasil audit disimpan sebagai lampiran (CSV/PDF) dan diberi tanggal. |
| PRE-05 | Bila hasil audit berbeda dari asumsi (`12` D-01), hentikan dan kembali ke rapat keputusan. |
| PRE-06 | Backfill pertama **wajib** `--dry-run`. |

---

## 2. Checklist Lingkungan

| Item | Syarat | Cara cek | Hasil |
|---|---|---|---|
| MySQL | 8.0.16+ (generated column + CHECK) | `SELECT VERSION();` | ........ |
| Storage engine | InnoDB | `SHOW TABLE STATUS LIKE 'books';` | ........ |
| PHP | versi yang dipakai produksi | `php -v` | ........ |
| Composer | lockfile sinkron | `composer install --dry-run` | ........ |
| Node/npm | build web lulus | `npm run build` di staging | ........ |
| Zona waktu | selaras dengan perpustakaan | `SELECT @@global.time_zone, @@session.time_zone;` | ........ |
| Storage foto | dapat menulis `storage/app/private` | uji tulis file dummy | ........ |
| Queue | worker berjalan (untuk notifikasi) | `php artisan queue:work --once` | ........ |
| Backup | tersedia + teruji restore | catat tanggal uji | ........ |
| Ukuran DB | cukup untuk salinan staging | `SELECT table_schema, SUM(data_length+index_length)/1024/1024 AS mb FROM information_schema.tables WHERE table_schema = DATABASE() GROUP BY table_schema;` | ........ |

---

## 3. SQL Audit Pack (read-only)

Setiap audit punya: tujuan, query, cara membaca, dan aksi.

### A-01 — Cakupan data dasar

```sql
SELECT
  (SELECT COUNT(*) FROM books)      AS total_books,
  (SELECT COUNT(*) FROM borrowings) AS total_borrowings,
  (SELECT COUNT(*) FROM members)    AS total_members,
  (SELECT SUM(stock) FROM books)    AS claimed_stock;
```

**Baca:** baseline jumlah data.
**Aksi:** catat sebagai angka pembanding V-1.

### A-02 — Peminjaman aktif vs stok

```sql
SELECT b.id, b.title, b.stock,
       SUM(br.status IN ('pending','active','overdue','waiting_return')) AS active_loans
FROM books b
JOIN borrowings br ON br.book_id = b.id
GROUP BY b.id, b.title, b.stock
HAVING active_loans > b.stock
ORDER BY active_loans DESC;
```

**Baca:** baris muncul = stok lebih kecil dari transaksi aktif (mustahil secara fisik) → indikasi stok tidak akurat.
**Aksi:** masukkan ke daftar "wajib verifikasi fisik"; mendukung opsi A pada D-01.

### A-03 — Judul dengan stok 0 tetapi ada pinjaman aktif

```sql
SELECT b.id, b.title, b.stock, COUNT(br.id) AS active
FROM books b
JOIN borrowings br ON br.book_id = b.id
WHERE br.status IN ('pending','active','overdue','waiting_return')
GROUP BY b.id, b.title, b.stock
HAVING b.stock = 0;
```

**Baca:** stok 0 tetapi ada pinjaman = data pasti salah.
**Aksi:** tandai untuk koreksi sebelum T4.

### A-04 — Judul tanpa salinan & tanpa pinjaman

```sql
SELECT b.id, b.title, b.stock
FROM books b
LEFT JOIN borrowings br ON br.book_id = b.id AND br.status IN ('pending','active','overdue','waiting_return')
WHERE b.stock = 0 AND br.id IS NULL
ORDER BY b.title;
```

**Baca:** buku belum punya salinan; bukan error.
**Aksi:** tidak di-backfill (target 0), tetap muncul di katalog dengan 0 tersedia.

### A-05 — Distribusi stok (deteksi angka tidak wajar)

```sql
SELECT stock, COUNT(*) AS books
FROM books
GROUP BY stock
ORDER BY stock;
```

**Baca:** stok sangat besar (> 50) pada banyak judul patut dicurigai.
**Aksi:** masukkan ke daftar verifikasi sampel.

### A-06 — Judul dengan stok > 0 tetapi tidak pernah dipinjam

```sql
SELECT b.id, b.title, b.stock
FROM books b
LEFT JOIN borrowings br ON br.book_id = b.id
WHERE b.stock > 0 AND br.id IS NULL
ORDER BY b.stock DESC;
```

**Baca:** bisa wajar (baru), bisa indikasi stok fiktif.
**Aksi:** verifikasi fisik untuk 10 judul teratas.

### A-07 — Transaksi aktif terlama (potensi data macet)

```sql
SELECT id, book_id, member_id, status, borrow_date, due_date
FROM borrowings
WHERE status IN ('pending','active','overdue','waiting_return')
ORDER BY borrow_date ASC
LIMIT 50;
```

**Baca:** transaksi aktif sangat lama → kemungkinan sudah dikembalikan tetapi status tidak diperbarui.
**Aksi:** verifikasi ke meja sirkulasi sebelum backfill T5.

### A-08 — Anggota yang diblokir denda

```sql
SELECT COUNT(*) AS blocked_members
FROM members
WHERE is_blocked_by_fine = 1 OR fines > 0;
```

**Baca:** memastikan aturan `assertCanBorrow` tetap relevan setelah migrasi.
**Aksi:** tidak ada; hanya konteks.

### A-09 — Denda tanpa peminjaman

```sql
SELECT fc.id, fc.code, fc.member_id, fc.borrowing_id, fc.status
FROM fine_cases fc
LEFT JOIN borrowings br ON br.id = fc.borrowing_id
WHERE fc.borrowing_id IS NOT NULL AND br.id IS NULL;
```

**Baca:** referensi rusak (seharusnya tidak ada karena FK `nullOnDelete`).
**Aksi:** catat; tidak memblokir eksemplar.

### A-10 — Denda yang belum dibayar

```sql
SELECT status, COUNT(*) AS cases, SUM(outstanding_amount) AS outstanding
FROM fine_cases
GROUP BY status;
```

**Baca:** baseline kewajiban; dipakai untuk laporan setelah `book_copy_id` ditambahkan.

### A-11 — Duplikasi ISBN / metadata

```sql
SELECT isbn, COUNT(*) AS n
FROM books
GROUP BY isbn
HAVING n > 1;
```

**Baca:** harus kosong (ada unique index). Jika muncul → index tidak aktif.
**Aksi:** hentikan, periksa skema.

### A-12 — Panjang ISBN di luar batas

```sql
SELECT id, isbn, CHAR_LENGTH(isbn) AS len
FROM books
WHERE CHAR_LENGTH(isbn) > 20;
```

**Baca:** memastikan kolom `VARCHAR(20)` cukup (relevan hanya bila D-06 memilih opsi B).
**Aksi:** catat; tidak memblokir.

### A-13 — Riwayat peminjaman per tahun (estimasi volume event)

```sql
SELECT YEAR(borrow_date) AS year, COUNT(*) AS loans
FROM borrowings
GROUP BY YEAR(borrow_date)
ORDER BY year;
```

**Baca:** dasar estimasi ukuran `book_copy_events` (`03` §7).
**Aksi:** catat untuk perencanaan storage.

### A-14 — Judul paling sering dipinjam (uji beban label)

```sql
SELECT b.id, b.title, b.stock, COUNT(br.id) AS loans
FROM books b
JOIN borrowings br ON br.book_id = b.id
GROUP BY b.id, b.title, b.stock
ORDER BY loans DESC
LIMIT 20;
```

**Baca:** 20 judul ini dipakai untuk uji cetak label & alur end-to-end.
**Aksi:** siapkan salinan fisiknya untuk pilot.

---

## 4. Matriks Keputusan Berdasarkan Hasil Audit

| Temuan | Interpretasi | Mode backfill | Tindakan |
|---|---|---|---|
| A-02/A-03 kosong, A-05 wajar, A-06 sedikit | stok relatif konsisten | `verified` boleh dipertimbangkan | verifikasi sampel 10% |
| A-02/A-03 ada | stok pasti salah | **`draft` wajib** | verifikasi fisik penuh sebelum `available` |
| A-05 menunjukkan banyak stok > 50 | kemungkinan angka administratif | **`draft`** | verifikasi prioritas judul besar |
| A-07 banyak transaksi lama | data sirkulasi macet | `draft` | bersihkan transaksi sebelum T5 |
| A-09/A-10 anomali | data denda tidak konsisten | tidak memblokir | catat; perbaiki terpisah |
| A-11/A-12 gagal | skema tidak sesuai | **hentikan** | perbaiki skema dulu |

**Aturan PRE-07.** Bila A-02 atau A-03 menghasilkan baris, D-01 **wajib** opsi A (`draft`), terlepas dari keputusan awal.

---

## 5. Protokol Backfill Dry-run

### 5.1 Perintah (setelah F1 selesai)

```bash
php artisan copies:backfill --mode=draft --dry-run --chunk=200
```

### 5.2 Output yang harus muncul

| Baris output | Arti | Diharapkan |
|---|---|---|
| `books scanned` | jumlah judul | = A-01 `total_books` |
| `copies to create` | Σ stok | = A-01 `claimed_stock` |
| `active loans to link` | jumlah transaksi aktif | = A-07 total |
| `conflicts` | tabrakan `copy_seq`/kode | 0 |
| `skipped (stock=0)` | judul tanpa salinan | = A-04 |
| `estimated duration` | perkiraan waktu | < 2 menit (20k baris) |

### 5.3 Yang harus diperiksa setelah dry-run (staging)

```sql
-- tidak boleh ada duplikat
SELECT copy_code, COUNT(*) c FROM book_copies GROUP BY copy_code HAVING c > 1;
SELECT book_id, copy_seq, COUNT(*) c FROM book_copies GROUP BY book_id, copy_seq HAVING c > 1;

-- jumlah per judul harus sama dengan target
SELECT b.id, b.stock, COUNT(c.id) AS created
FROM books b LEFT JOIN book_copies c ON c.book_id = b.id
GROUP BY b.id, b.stock
HAVING created <> b.stock;

-- semua unit berstatus awal yang benar
SELECT circulation_status, label_status, COUNT(*)
FROM book_copies GROUP BY circulation_status, label_status;
-- harapan: pending_label / pending = 100%

-- setiap unit punya event registrasi
SELECT COUNT(*) FROM book_copies c
LEFT JOIN book_copy_events e ON e.book_copy_id = c.id AND e.event_type = 'registered'
WHERE e.id IS NULL;
-- harapan: 0
```

### 5.4 Eksekusi nyata (staging, setelah dry-run bersih)

```bash
php artisan copies:backfill --mode=draft --chunk=200
php artisan copies:backfill --mode=draft --link-active-loans
```

**Aturan PRE-08.** Jalankan pada jam sepi; pantau `SHOW PROCESSLIST` untuk lock.
**Aturan PRE-09.** Bila jumlah transaksi aktif > jumlah unit tersedia, **hentikan** dan laporkan (lihat `03` §11.5).

---

## 6. Verifikasi V-1..V-8 (Bukti G-1)

| ID | Query | Lulus bila |
|---|---|---|
| V-1 | `SELECT b.id, b.stock, COUNT(c.id) created FROM books b LEFT JOIN book_copies c ON c.book_id=b.id GROUP BY b.id,b.stock HAVING created <> b.stock;` | kosong |
| V-2 | `SELECT COUNT(*) FROM borrowings WHERE status IN ('pending','active','overdue','waiting_return') AND book_copy_id IS NULL;` | 0 |
| V-3 | `SELECT active_copy_id, COUNT(*) c FROM borrowings WHERE active_copy_id IS NOT NULL GROUP BY active_copy_id HAVING c>1;` | kosong |
| V-4 | `SELECT b.id, b.stock, COUNT(c.id) copies FROM books b JOIN book_copies c ON c.book_id=b.id AND c.circulation_status NOT IN ('retired','lost') GROUP BY b.id,b.stock HAVING b.stock <> copies;` | kosong (setelah observer aktif) |
| V-5 | `SELECT COUNT(*) FROM book_copies c LEFT JOIN book_copy_events e ON e.book_copy_id=c.id AND e.event_type='registered' WHERE e.id IS NULL;` | 0 |
| V-6 | Sampel 30 unit: bandingkan `copy_code` di DB dengan hasil scan QR cetak | 30/30 sama |
| V-7 | Bandingkan `copies_available` API vs query DB untuk 20 judul | sama |
| V-8 | Rollback drill di staging | berhasil, data lama utuh |

**Aturan PRE-10.** Semua hasil V disimpan sebagai lampiran bertanggal; G-1 tidak lulus tanpa V-1..V-5.

---

## 7. Protokol Uji Cetak Label (D-02 / G-4)

### 7.1 Persiapan

| Item | Nilai |
|---|---|
| Unit uji | 8 eksemplar dari 3 judul (gunakan A-14) |
| Ukuran | 80 × 50 mm |
| Printer | .................... (isi setelah D-02) |
| Skala cetak | 100% (bukan "fit to page") |
| Media | stiker A4 |

### 7.2 Langkah

1. Buka `/copies/labels`, pilih 8 unit.
2. Cetak → pastikan dialog print: A4, margin none, scale 100%.
3. Ukur dengan penggaris; isi tabel di bawah.
4. Scan setiap label dengan 2 perangkat berbeda.
5. Tempel satu label di buku uji, scan ulang setelah 24 jam.
6. Simpan lembar hasil sebagai lampiran.

### 7.3 Lembar pengukuran

| Item | Target | Hasil | Lulus |
|---|---|---|---|
| Lebar label | 80 mm | ...... | ☐ |
| Tinggi label | 50 mm | ...... | ☐ |
| QR | 24 × 24 mm | ...... | ☐ |
| Quiet zone | ≥ 4 mm | ...... | ☐ |
| Kode terbaca manusia pada 40 cm | ya | ...... | ☐ |
| Pindai perangkat A | berhasil | ...... | ☐ |
| Pindai perangkat B | berhasil | ...... | ☐ |
| Pindai setelah 24 jam | berhasil | ...... | ☐ |
| Jumlah label per A4 | 8 | ...... | ☐ |
| Label tidak terpotong | ya | ...... | ☐ |

**Aturan PRE-11.** Bila salah satu baris gagal, jangan aktifkan F10; perbaiki layout/printer lalu ulangi.

---

## 8. Rollback Drill (sebelum F10)

| Langkah | Aksi | Bukti |
|---|---|---|
| 1 | Catat jumlah baris semua tabel baru | screenshot |
| 2 | Matikan flag `FEATURE_BOOK_COPIES` | UI kembali seperti semula |
| 3 | Set `COPIES_ENFORCE_CHECKOUT=false` | checkout lama berfungsi |
| 4 | Jalankan `php artisan migrate:rollback --step=8` di staging | tabel baru hilang, tabel lama utuh |
| 5 | Bandingkan jumlah baris `books`/`borrowings` dengan langkah 1 | sama |
| 6 | Restore backup ke DB staging baru | aplikasi berjalan |
| 7 | Catat waktu pemulihan | < RTO 4 jam |

---

## 9. Arsip Bukti

| Dokumen | Disimpan di | Tanggal |
|---|---|---|
| Hasil A-01..A-14 (CSV) | ........ | ........ |
| Output backfill dry-run | ........ | ........ |
| Hasil V-1..V-8 | ........ | ........ |
| Lembar ukur label + foto | ........ | ........ |
| Log rollback drill | ........ | ........ |
| `12` yang sudah ditandatangani | ........ | ........ |

---

## 10. Checklist G-1

**Keputusan (sudah selesai):** D-01=A, D-02=A, D-03=B, D-04=A, D-05=A, D-06=A, D-07=B′, D-08=B, D-09=B′, D-10=A — lihat `12`.

- [x] D-01 dan D-02 terisi
- [x] D-03..D-10 terisi
- [ ] Backup + uji restore selesai
- [ ] A-01..A-14 dijalankan di staging
- [ ] Matriks §4 diputuskan (mode final: `draft`)
- [ ] Dry-run bersih (tidak ada duplikat, jumlah cocok)
- [ ] V-1..V-5 lulus
- [ ] Rollback drill lulus
- [ ] Label diuji cetak (bila F10 direncanakan) — G-4
- [ ] Tanda tangan `12` §8
- [ ] F1 boleh dimulai
