# 26 — Bukti: Auto-cancel Permintaan Pending & Scanner Android per Eksemplar

**Tanggal:** 2026-01-27
**Item:** N-28 (permintaan `pending` > 7 hari) dan perbaikan mode Kembali/Perpanjang Android
**Test:** `StaleRequestCancellationTest` (3 tes, 13 assertion) · Android `assembleDebug` sukses

---

## 1. Auto-cancel permintaan pending (N-28)

`app/Console/Commands/CancelStaleBorrowingRequests.php`

| Aspek | Isi |
|---|---|
| Signature | `requests:cancel-stale {--days=7} {--dry-run} {--limit=500}` |
| Seleksi | `status = pending` dan `created_at <= now() - days` |
| Aksi | `status = cancelled`, `requested_copy_code = null`, audit `borrowing.request_expired` (channel `system`) |
| Aman | transaksi + `lockForUpdate` per baris, hanya memproses baris yang masih `pending` |
| Stok | tidak ada yang dikembalikan karena `pending` memang tidak menahan stok (D-09) |
| Jadwal | `Schedule::command(...)->dailyAt('01:30')->withoutOverlapping()->onOneServer()` di `routes/console.php` |

Bukti `php artisan schedule:list`:

```
30 1 * * *  php artisan requests:cancel-stale  Next Due: 23 hours from now
```

Test: dry-run tidak mengubah data; hanya `pending` tua yang dibatalkan; `pending` baru dan `active` tua tidak tersentuh; `requested_copy_code` dikosongkan; menjalankan dua kali tidak menggandakan audit.

## 2. Android: mode Kembali & Perpanjang memakai eksemplar

`QrScannerViewModel.kt`

1. Scan → `POST /mobile/copies/eligibility`; `copy.copy_code` harus ada.
2. `active_borrowing_id` menentukan transaksi; tidak lagi menebak lewat `book_id`.
3. Tombol aksi hanya muncul bila `can_request_return` / `can_request_extension` benar.
4. Eksemplar milik anggota lain → pesan "Eksemplar ini tidak terkait peminjaman aktif Anda" (AND-Q02).
5. QR judul lama/ISBN tetap jatuh ke alur lama (AND-Q03).

Kompilasi & packaging: `:app:compileDebugKotlin --offline --no-daemon` bersih; `:app:assembleDebug` menghasilkan `app-debug.apk` (46,7 MB) pada sesi ini.

## 3. Kerapian alat QA

`parallel_probe.php` dan `parallel_worker.php` dipindah ke `backend-laravel/scripts/` dan path bootstrap disesuaikan. Perintah baru:

```
DB_DATABASE=pinjaminperpus_staging php scripts/parallel_probe.php
```

Dijalankan ulang setelah pemindahan: **10 pass, 0 fail**.

## 4. Batasan

1. Auto-cancel belum mengirim notifikasi ke anggota (hanya audit log). Notifikasi butuh template pesan baru.
2. Android tetap belum diuji di perangkat; perubahan hanya terbukti kompilasi.
3. `--days` masih 7 sesuai N-28, belum dapat diubah lewat setting aplikasi.
