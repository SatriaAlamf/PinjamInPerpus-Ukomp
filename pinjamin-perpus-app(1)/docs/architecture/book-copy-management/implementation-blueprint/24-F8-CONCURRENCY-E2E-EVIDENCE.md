# 24 — Bukti F8: Konkurensi, E2E, dan Skenario Negatif

**Tanggal:** 2026-01-27
**Test baru:** `CopyConcurrencyTest` (6), `CopyE2EWorkflowTest` (12), `CopyNegativeCaseTest` (20)
**Suite backend:** **314 passed, 1 skipped, 1080 assertions** · Pint bersih

---

## 1. Konkurensi (SQLite, pengulangan deterministik)

| Uji | Hasil |
|---|---|
| Dua checkout unit yang sama | satu `201`, satu `422`; hanya 1 unit `on_loan` |
| Dua checkout unit berbeda, judul sama | keduanya `201` |
| Registrasi massal berurutan | 6 salinan, `copy_code` unik |
| Check-in ganda | check-in kedua `422` (bukan 409) |
| Replay `Idempotency-Key` sama | `201` + `data.replay = true`, batch identik, 1 baris transaksi |
| Permintaan anggota + checkout staff | keduanya sah; unit tetap dipinjam staff |

**Batasan:** uji ini mengandalkan unique index + lock di dalam satu proses. Uji paralel sungguhan (dua koneksi / `pcntl_fork`) belum dijalankan; dijadwalkan di MySQL staging bersama beban nyata.

## 2. Bug nyata yang ditemukan uji ini

1. **Permintaan `pending` mengunci stok (melanggar D-09 "tanpa reservasi").**
   `Book::getBorrowedCountAttribute()` dan `LoanService::ACTIVE_STATUSES` menghitung `pending`, sehingga satu permintaan anggota membuat `available_stock = 0` dan staff tidak bisa menyerahkan unit. Perbaikan:
   - `Book::getBorrowedCountAttribute()` → `active`, `overdue`, `waiting_return`.
   - `LoanService::availableStock()` + pengecekan stok di dalam lock → `ON_LOAN_STATUSES` baru.
   - `LoanService::ACTIVE_STATUSES` tetap dipakai untuk batas pinjaman anggota, cek judul ganda, dan validasi permintaan.
   - Test legacy `test_pending_loan_already_reserves_stock` diubah menjadi `test_pending_request_does_not_reserve_stock` (permintaan tidak menahan stok; setelah unit diserahkan stok baru turun).
2. **`BookCopyFactory` memakai `faker->unique()`** untuk `copy_seq`, sehingga generator unik bersama habis setelah ratusan test dan melempar `OverflowException` (10.000 retry). Diganti `random_int`.
3. **Sesi inspeksi menerima unit `retired`** (N-08). Kini `422 COPY_RETIRED`.
4. **Pemeliharaan `layak=true` tanpa kondisi akhir** diterima. Kini `422 CONDITION_REQUIRED`.
5. **Check-in kedua** dahulu `422`; sudah diputuskan menjadi `409 DOUBLE_RETURN` di sesi berikutnya (lihat bukti 27).

## 3. E2E (12 skenario §9)

`E2E-01` registrasi → cetak label → verifikasi → checkout · `E2E-02` checkout 3 judul satu batch · `E2E-03` check-in baik · `E2E-04` check-in rusak + kasus pemeliharaan · `E2E-05` check-in hilang + stok turun · `E2E-06` perpanjangan mengubah `due_date` · `E2E-07` inspeksi `completed_with_gaps` · `E2E-08` pemeliharaan selesai layak → `available` · `E2E-09` hilang → ditemukan · `E2E-10` retire menurunkan stok · `E2E-11` rekonsiliasi drift 0 · `E2E-12` detail buku & riwayat mobile menampilkan eksemplar.

`E2E-12` hanya mencakup sisi API; verifikasi di perangkat Android tetap manual.

## 4. Skenario negatif (§10)

Tercakup otomatis (20): N-01, N-04, N-05, N-08, N-09, N-10, N-11, N-12, N-16, N-17, N-20, N-21, N-22, N-23, N-27, N-29, N-30, N-32/33, N-38, N-39, N-40.

Belum dapat diotomasi dan alasannya:

| ID | Alasan |
|---|---|
| N-02, N-19 | Perilaku UI (debounce scanner, izin kamera) |
| N-03 | Ditutup oleh uji replay idempotency + keranjang web |
| N-06 | FK judul–salinan sudah diuji di `CopySchemaTest` |
| N-07 | Sudah diuji unit di `CopyCodeGeneratorTest` |
| N-13 | Rate limit diuji manual (butuh banyak request) |
| N-14, N-15, N-36 | API masih menerima path string, bukan unggahan berkas |
| N-18 | Butuh uji instrumentasi Android |
| N-24 | Endpoint `copies.override` belum dibuat |
| N-25 | Butuh data dua pinjaman judul sama; alur return masih per `book_id` |
| N-26 | Default scope `all` sudah diuji di `CopyInspectionApiTest` |
| N-28 | Job pembatalan otomatis permintaan belum ada |
| N-31, N-34, N-35, N-37 | Butuh aturan/endpoint tambahan yang belum diimplementasikan |

## 5. Rekomendasi sebelum cutover

1. Jalankan uji paralel nyata di MySQL staging (dua koneksi) untuk checkout/check-in/registrasi.
2. Putuskan apakah `DOUBLE_RETURN` perlu `409` (kontrak baru) atau tetap `422` (kontrak lama).
3. Tambahkan job pembatalan permintaan `pending` > 7 hari (N-28) sebelum mengaktifkan `COPIES_ENFORCE_CHECKOUT`.
