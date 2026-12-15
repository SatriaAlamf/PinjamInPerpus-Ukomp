# 29 — Bukti: Feature Flag Cutover (`COPIES_STOCK_SOURCE`, `COPIES_ENFORCE_CHECKOUT`)

**Tanggal:** 2026-01-27
**Test:** `CopyFeatureFlagsTest` (5 tes, 7 assertion)
**Suite backend:** 338 passed, 1 skipped, 1145 assertions

---

## 1. Konfigurasi

`config/copies.php` (dibaca dari `.env`, contoh ditambahkan ke `.env.example`):

| Key | Default | Arti |
|---|---|---|
| `COPIES_STOCK_SOURCE` | `legacy` | `legacy` = stok judul − transaksi aktif; `copies` = hitung eksemplar `available` |
| `COPIES_ENFORCE_CHECKOUT` | `false` | `true` = checkout judul yang punya salinan wajib memilih `copy_code` |
| `COPIES_REQUEST_RETENTION_DAYS` | `7` | dasar auto-cancel permintaan |
| `COPIES_EVIDENCE_RETENTION_DAYS` | `1095` | dasar retensi foto |

## 2. Perilaku saat flag aktif

**`stock_source = copies`** — `Book::getAvailableStockAttribute()` menghitung
`book_copies.circulation_status = 'available'`. Diuji: stok judul 50 dengan 2 salinan
tersedia + 1 dipinjam → legacy 50, copies 2.

**`enforce_checkout = true`** — dua pintu masuk checkout:

| Pintu | Perilaku |
|---|---|
| `POST /borrowings/checkout` (batch) | item tanpa `copy_code` pada judul yang punya salinan → `422 COPY_REQUIRED`; dengan `copy_code` → `201` |
| `LoanService::createLoan()` (jalur lama/manual) | `ValidationException` "Checkout wajib memilih eksemplar" bila salinan ada |

Judul **tanpa salinan** tetap boleh checkout berbasis judul agar data pra-backfill tidak
terkunci. Default `legacy`/`false` tidak mengubah perilaku lama — seluruh 338 tes lulus
tanpa penyesuaian.

## 3. Urutan cutover yang sudah dapat dijalankan

1. `COPIES_STOCK_SOURCE=legacy` + `COPIES_ENFORCE_CHECKOUT=false` — kondisi sekarang.
2. Backfill + verifikasi + label + opname selesai → set `COPIES_STOCK_SOURCE=copies`.
3. Pantau 2 minggu (`copies:reconcile`, keluhan checkout).
4. Set `COPIES_ENFORCE_CHECKOUT=true`.
5. Rollback kapan saja: kembalikan kedua nilai ke default; cache `books.stock` tetap benar
   karena observer berjalan di kedua mode.

## 4. Batasan

1. `stock_source=copies` menambah satu query hitungan per akses `available_stock`
   (belum di-cache); pantau pada katalog mobile yang ramai.
2. `enforce_checkout` tidak memaksa pemilihan eksemplar pada konfirmasi permintaan
   anggota (`pending` → `active`); copy tetap dialokasikan staff saat konfirmasi.
3. Flag belum dibaca oleh laporan/statistik lain yang masih memakai `books.stock`.
4. Belum ada endpoint/UI untuk melihat status flag aktif; verifikasi lewat `config()`/env.
