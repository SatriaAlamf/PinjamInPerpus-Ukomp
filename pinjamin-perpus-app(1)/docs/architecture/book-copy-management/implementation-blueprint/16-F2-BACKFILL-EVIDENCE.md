# 16 — Bukti F2: Backfill + Cache Stok (Staging Replica Lokal)

**Tanggal:** 2026-01-27
**Lingkungan:** `pinjaminperpus_staging` (clone data dev, MySQL 8.4.3), hasil F1 sudah terpasang.
**Perintah:** `php artisan copies:backfill --mode=draft [--dry-run] [--link-active-loans]`
**Kode:** `backend-laravel/app/Console/Commands/BackfillBookCopies.php`
**Test:** `backend-laravel/tests/Feature/BackfillCopiesCommandTest.php` (10 tes, 63 assertion)

---

## 1. Perilaku command

| Opsi | Arti |
|---|---|
| `--mode=draft` | Satu-satunya mode aktif. Unit dibuat `pending_label` / label `pending` / condition `good`. |
| `--mode=verified` | Ditolak (exit 1) sampai verifikasi fisik T7 tersedia. |
| `--dry-run` | Hanya menghitung; tidak menulis baris apa pun (kecuali lokasi `UNASSIGNED` bila belum ada). |
| `--chunk=200` | Jumlah judul per batch baca. |
| `--link-active-loans` | T5: tautkan `borrowings` aktif ber-`book_copy_id` NULL ke eksemplar, set `on_loan`, tulis event `loaned`. |

Aturan yang diterapkan:
1. `copy_seq` yang sudah ada dilewati → **idempoten**; menjalankan ulang tidak menduplikasi.
2. `copy_code` = `PIP-EX-{book_id:04}-{seq:04}`; kode yang sudah dipakai dianggap **konflik** dan membuat exit code 1.
3. `books.stock = 0` dilewati; bila judul itu punya pinjaman aktif, muncul peringatan (audit A-02/A-03).
4. Bila pinjaman aktif > eksemplar tersedia saat `--link-active-loans`, proses **berhenti** dengan pesan PRE-09 dan exit 1.
5. Setiap unit baru menulis satu event `registered` (`metadata.batch = bf-t4`).

## 2. Dry-run di staging replica

Baseline: `total_books=15`, `claimed_stock=64`, `stock_zero=0`, `active_loans=0`, `copies=0`.

```
books scanned: 15
copies to create: 64
active loans to link: 0
conflicts: 0
skipped (stock=0): 0
estimated duration: 0.11s (estimasi dry-run)
dry-run: tidak ada data yang ditulis.
```

Sesuai `13` §5.2: `books scanned` = A-01 total judul (15), `copies to create` = Σ stok (64), `conflicts` = 0, `skipped` = 0.
Bukti tidak menulis: `SELECT COUNT(*) FROM book_copies` = **0** setelah dry-run.

## 3. Eksekusi nyata di staging replica

```
books scanned: 15
copies to create: 64
active loans to link: 0
conflicts: 0
skipped (stock=0): 0
estimated duration: 0.52s
copies created: 64
active loans linked: 0
```

Jalankan ulang (idempotensi): `copies to create: 0`, `copies created: 0`, total tetap 64.

## 4. Verifikasi `13` §5.3 + V-1..V-5

| Cek | Hasil |
|---|---|
| Duplikat `copy_code` | 0 |
| Duplikat `(book_id, copy_seq)` | 0 |
| V-1 judul dengan `created <> stock` | 0 |
| V-2 pinjaman aktif tanpa `book_copy_id` | 0 |
| V-3 duplikat `active_copy_id` | 0 |
| V-4 `stock` vs salinan non-retired/lost | 0 selisih |
| V-5 unit tanpa event `registered` | 0 |
| Distribusi status | `pending_label/pending = 64` (100%) |
| Total | 64 salinan, 64 event `registered` |

V-6 (scan label fisik), V-7 (API vs DB), V-8 (rollback drill F1) belum dapat dijalankan di replica karena butuh label cetak dan API F4.

## 5. Test otomatis

`php artisan test --filter=BackfillCopiesCommandTest` → **10 passed (63 assertions)**: dry-run tanpa tulis, draft + event, idempoten, skip stok 0, isi seq yang bolong, link pinjaman aktif, kurang salinan → gagal, mode `verified` ditolak, mode tak dikenal ditolak, konflik kode → gagal.

Seluruh suite backend: **135 passed, 1 skipped (515 assertions)**.

## 6. Batasan

1. Ini replica lokal; eksekusi di staging asli tetap perlu persetujuan + backup (`13` §2).
2. `--link-active-loans` belum diuji dengan data nyata karena clone tidak punya pinjaman aktif (0); hanya teruji unit/feature test.
3. Observer cache `books.stock` (T6) dan rekonsiliasi (T7) belum dibuat — jadwal F2 lanjutan/F3.
4. `copies.created_by` masih NULL untuk hasil backfill (aktor sistem); keputusan atribusi dicatat di `07`.

---

# Bagian II — Cache `books.stock` (T6)

**Kode:** `app/Observers/BookCopyObserver.php`, `app/Console/Commands/SyncBookStockCache.php`
**Registrasi:** `AppServiceProvider::boot()` → `BookCopy::observe(BookCopyObserver::class)`
**Test:** `tests/Feature/BookStockCacheTest.php` (9 tes, 27 assertion)

## 7. Aturan yang diterapkan

1. `books.stock` = **cache absolut**: `COUNT(book_copies)` per judul, mengecualikan status `retired` dan `lost` (sesuai `03` §11.6).
2. Rekalkulasi lewat `saved`/`deleted` pada model `BookCopy` — bukan increment, sehingga aman terhadap update berulang (TX-05).
3. **Penting:** update massal (`BookCopy::where(...)->update(...)`) **tidak** memicu observer. Semua perubahan status wajib lewat model/service (rencana F3 `CopyStatusService`).
4. Command `copies:sync-stock [--dry-run] [--book=]` merekalkulasi massal untuk memperbaiki drift.
5. `copies:backfill` menahan observer selama penulisan (masih memakai `books.stock` lama sebagai target), lalu menyinkronkan cache untuk judul yang tersentuh.

## 8. Hasil di staging replica

| Cek | Hasil |
|---|---|
| `copies:sync-stock --dry-run` awal | `books checked: 15`, `books changed: 0` |
| Uji drift (`book 1` stock dipaksa 999) | dry-run mendeteksi `999 → 5`, tanpa menulis |
| `copies:sync-stock` (nyata) | `book 1` menjadi 5 |
| Observer di MySQL: copy → `lost` | stock `5 → 4` |
| Observer di MySQL: copy dikembalikan | stock `4 → 5` |
| V-4 (stock vs salinan non-retired/lost) | 0 selisih; `sum_stock = 64 = copies` |

Catatan: `BookCopy::factory()` dan `BookCopy::create()` memicu observer, sehingga buku dengan stok awal 5 menjadi 1 setelah satu salinan dibuat — ini perilaku yang diinginkan setelah T6 (stok adalah jumlah salinan, bukan angka judul).

## 9. Status F2

- [x] `copies:backfill` (draft, dry-run, idempoten, link pinjaman aktif)
- [x] Backfill dijalankan di staging replica + V-1..V-5
- [x] Observer cache `books.stock` + `copies:sync-stock`
- [x] `copies:verify` (V-1..V-5 + duplikat, otomatis)
- [ ] `ReconcileBookCopies` + `ReconciliationService` (T7, halaman `/copies/reconcile`)
- [ ] Preflight + eksekusi di staging asli

---

# Bagian III — Gerbang G-1 otomatis (`copies:verify`)

**Kode:** `app/Console/Commands/VerifyBookCopies.php`
**Test:** `tests/Feature/CopyVerificationCommandTest.php` (5 tes, 10 assertion)

Perintah menjalankan 8 cek dan keluar dengan kode 1 bila ada temuan:

| Cek | Aturan |
|---|---|
| V-1 | `books.stock` = jumlah salinan |
| V-2 | pinjaman aktif (`pending/active/overdue/waiting_return`) punya `book_copy_id` |
| V-3 | tidak ada `active_copy_id` ganda (di-skip di SQLite) |
| V-4 | cache stok = salinan non-`retired`/`lost` |
| V-5 | setiap salinan punya event `registered` |
| D-1 | `copy_code` unik |
| D-2 | `(book_id, copy_seq)` unik |
| D-3 | tidak ada `circulation_status` di luar enum 6 nilai |

## 10. Hasil

| Lingkungan | Hasil |
|---|---|
| Staging replica (MySQL 8.4.3) | 8/8 PASS → `G-1 lulus untuk V-1..V-5 dan pemeriksaan duplikat` |
| Test SQLite | 5 tes lulus (termasuk V-3 skip note) |
| Seluruh suite backend | **149 passed, 1 skipped, 552 assertions** |

Catatan: V-6 (scan label fisik) dan V-7 (API vs DB) tetap manual dan baru bisa setelah F4/F7; V-8 sudah dilakukan pada drill rollback F1 (`15` §5).
