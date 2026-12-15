# 25 — Bukti Gate Operasional: Uji Paralel MySQL & Perangkat Cutover

**Tanggal:** 2026-01-27
**Lingkungan:** MySQL 8.4.3, database `pinjaminperpus_staging` (replika data dev)
**Alat baru:** `scripts/parallel_probe.php`, `scripts/parallel_worker.php`, `copies:reconcile`, `copies:opname`, `copies:labels`
**Test baru:** `CopyToolingCommandTest` (3 tes, 16 assertion)

---

## 1. Uji konkurensi paralel nyata (MySQL)

Dua proses PHP terpisah (`proc_open`) menjalankan service yang sama pada baris database yang sama, sehingga `lockForUpdate` dan unique index benar-benar diuji.

| Uji | Hasil |
|---|---|
| Dua checkout paralel unit yang sama | 1 sukses, 1 gagal; unit `on_loan` sekali; 1 baris borrowing |
| Dua check-in paralel transaksi sama | 1 sukses, 1 gagal; unit `available`; transaksi `returned` |
| Dua registrasi paralel 3+3 | keduanya sukses; 7 salinan; `copy_code` unik; `copy_seq` unik |

Keluaran aktual:

```
Fixture: book=17 copy=PIP-EX-0017-0001 members=12,13
PASS  dua checkout paralel unit sama → tepat 1 sukses (sukses=1)
PASS  unit tercatat on_loan satu kali
PASS  hanya satu baris borrowings untuk unit
PASS  dua check-in paralel transaksi sama → tepat 1 sukses (sukses=1)
PASS  unit kembali available
PASS  status transaksi returned
PASS  dua registrasi paralel 3+3 sukses (sukses=2)
PASS  total salinan = 7 (1 awal + 6)
PASS  tidak ada copy_code duplikat
PASS  copy_seq unik per judul

HASIL: 10 pass, 0 fail
```

Catatan: percobaan pertama gagal karena `proc_open` hanya mewariskan `DB_DATABASE` dan membuang variabel lingkungan lain sehingga child memakai database dev; diperbaiki dengan `array_merge(getenv(), [...])`. Tanpa perbaikan itu hasil "0 sukses" akan menyesatkan.

Perintah: `DB_DATABASE=pinjaminperpus_staging php scripts/parallel_probe.php`.

Baris uji dibiarkan di staging sebagai penanda (`Probe Paralel PAR-*`), bukan data produksi.

## 2. Alat gate cutover

| Command | Kegunaan |
|---|---|
| `php artisan copies:reconcile` | ringkasan drift + daftar judul; exit 1 bila masih ada drift |
| `php artisan copies:reconcile --apply --actor=admin@...` | samakan cache stok dengan jumlah salinan aktif, tulis audit `book.stock_reconciled` |
| `php artisan copies:opname [--location=] [--status=] [--sample=]` | CSV lembar kerja opname: satu baris per eksemplar + kolom kosong `hitung_fisik`/`catatan` |
| `php artisan copies:labels [--codes=|--book=|--limit=] [--mark-printed]` | lembar A4 8 label 80×50 mm, QR EC M 24 mm, `@page A4 margin 0` |

Keluaran di staging:

```
copies:reconcile  → 17 judul, drift 0, stok 371 vs salinan aktif 75 (konsisten)
copies:opname     → 75 baris CSV
copies:labels --limit=8 → 1 halaman, 8 label
```

Lokasi berkas (Laravel 12 memakai `storage/app/private`):

```
backend-laravel/storage/app/private/opname/opname-*.csv
backend-laravel/storage/app/private/labels/label-sheet-*.html
```

## 3. Gate yang masih harus dijalankan manusia

| Gate | Status | Kenapa belum |
|---|---|---|
| Cetak label fisik (D-02) | **belum** | butuh printer A4 + kertas label; hanya HTML yang sudah dibuat dan diperiksa strukturnya (8 label, 3 SVG QR, `@page A4`) |
| Stock opname fisik | **belum** | butuh penghitungan rak; CSV kerja sudah tersedia |
| Preflight API staging nyata | **belum** | `staging-api.pinjaminperpus.id` tidak dapat diakses dari lingkungan ini |
| Monitoring 2 minggu | **belum** | menunggu cutover |

## 4. Urutan cutover yang disarankan

1. `php artisan migrate --force` di staging (8 migrasi F1) → `copies:backfill --mode=draft` → `copies:verify`.
2. Cetak label (`copies:labels --mark-printed`) → verifikasi label di rak (`verify_label` per unit atau halaman label web).
3. `php artisan copies:opname` → hitung fisik → `copies:reconcile --apply` untuk setiap drift yang disetujui.
4. Nyalakan `COPIES_STOCK_SOURCE=copies` dan pantau `copies:reconcile` harian.
5. Setelah 2 minggu tanpa drift dan tanpa keluhan checkout, nyalakan `COPIES_ENFORCE_CHECKOUT=true`.
6. Rollback: matikan kedua flag; cache tetap benar karena observer berjalan, dan `copies:reconcile` tidak pernah menghapus salinan (BE-14).

## 5. Risiko tersisa

1. Uji paralel memakai service langsung, bukan HTTP; middleware/otorisasi tidak ikut teruji di jalur paralel.
2. Label HTML belum pernah keluar dari printer sungguhan: skala 100%, margin 0, dan kesesuaian kertas label harus dicek manual sebelum cetak massal.
3. `copies:reconcile --apply` hanya menjalankan `sync_cache`; `register_missing` tetap manual lewat web/API agar tidak membuat salinan tanpa keputusan manusia.
