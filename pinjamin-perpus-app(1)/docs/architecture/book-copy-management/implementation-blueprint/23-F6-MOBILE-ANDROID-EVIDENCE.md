# 23 — Bukti F6: Endpoint Mobile & Android (Cek Buku, Ajukan Pinjam)

**Tanggal:** 2026-01-27
**Backend:** `Api\Mobile\CopyController` (eligibility), `BorrowingController` (+`cancel`, +`copy_code`), `CatalogController` (+`copies_availability`)
**Android:** `mobileandroid/app` — scanner 4 mode, Detail Buku, Riwayat
**Test:** `tests/Feature/MobileCopyRequestTest.php` (8 tes, 30 assertion)
**Suite backend:** 276 passed, 1 skipped, 951 assertions · `assembleDebug` sukses

---

## 1. Endpoint mobile

| Method | URL | Akses | Perilaku |
|---|---|---|---|
| POST | `/mobile/copies/eligibility` | member aktif, `throttle:30,1` | resolve `code` (JSON/`copy_code`/ISBN/id), kembalikan `loanable`, `reason_code`, `can_request_*`, `active_borrowing_id`, `quota_left`; **read-only** |
| POST | `/mobile/borrowings/request` | member | `copy_code` opsional → disimpan sebagai `requested_copy_code`; `book_copy_id` tetap NULL (tanpa reservasi) |
| POST | `/mobile/borrowings/{id}/cancel` | pemilik, status `pending` | `cancelled`, preferensi eksemplar dikosongkan |
| GET | `/mobile/catalog/books/{book}` | publik | tambahan `copies_availability{total,available,maintenance,by_location}` + `copies_total/available/maintenance` pada `book`; tetap mengirim `stock` & `available_stock` lama (API-02) |

`reason_code` yang mungkin: `RETIRED`, `LOST`, `MAINTENANCE`, `ON_LOAN`, `LABEL_PENDING`, `NOT_AVAILABLE`, `MEMBER_INACTIVE`, `MEMBER_HAS_FINES`, `ALREADY_BORROWED_TITLE`, `QUOTA_EXCEEDED`.
Kode QR judul/ISBN → 404 `COPY_NOT_FOUND` (anggota diarahkan memakai QR eksemplar).

**API-01 dipatuhi**: respons hanya memuat kode eksemplar yang dipindai, lokasi, dan angka ketersediaan — tanpa kondisi unit, tanpa kode unit lain, tanpa nama peminjam. Diuji dengan `assertStringNotContainsString(copy_code)` pada detail buku.

## 2. Bug lama yang ditemukan & diperbaiki

`EnsureActiveMember` hanya mengganti user resolver ke `Member` pada jalur tester. Token Sanctum diterbitkan untuk `User`, sementara seluruh controller mobile memanggil `$request->user()->borrowings()` / `getMaxBooksAllowed()` — sehingga endpoint mobile member (pinjam, kembali, perpanjang, denda, favorit) berisiko error tipe. Middleware sekarang selalu memakai profil `Member` sebagai user resolver setelah validasi status.

## 3. Android

| Berkas | Perubahan |
|---|---|
| `QRScannerScreen.kt` | `ScanMode { CHECK_BOOK, REQUEST_BORROW, REQUEST_RETURN, REQUEST_EXTENSION }`; `LOGIN`/`EXTEND` dihapus; 4 tab mode; label & tombol aksi per mode; tombol aksi hanya dirender untuk mode transaksi dan `enabled = loanable` |
| `QrScannerViewModel.kt` | `CHECK_BOOK` → `POST /copies/eligibility` lalu tampilkan info buku + alasan; `REQUEST_BORROW` menolak kode judul dan hanya menerima eksemplar `loanable`; permintaan pinjam mengirim `copy_code`; logika login QR dihapus |
| `Navigation.kt` | default `CHECK_BOOK`; fallback `valueOf` → `CHECK_BOOK` untuk `?mode=LOGIN`/`EXTEND` versi lama (AND-NAV01); navigasi `ScanMode.LOGIN` dihapus |
| `BookDetailScreen.kt` | baris "Eksemplar Terdaftar / Tersedia / Dipelihara" dan label stok "X dari Y eksemplar" |
| `HistoryScreen.kt` | menampilkan `Eksemplar: <copy_code>` bila tersedia |
| `CopyEligibilityResponse.kt`, `CopyRepository.kt` | model & pemanggilan eligibility; `BorrowingResponse.copyCode`, `BorrowRequestBody.copyCode` |

Verifikasi: `./gradlew :app:compileDebugKotlin --offline` bersih dan `:app:assembleDebug --offline` menghasilkan `app-debug.apk` (46,5 MB) pada build ini.

## 4. Batasan

1. Android **belum diuji di perangkat/emulator**; hanya kompilasi & packaging. Alur kamera, izin, dan tampilan belum diverifikasi visual.
2. `REQUEST_RETURN` / `REQUEST_EXTENSION` masih memakai alur lama (cari peminjaman aktif berdasarkan `book_id`), belum lewat `active_copy_id`; blueprint menginginkan pencocokan eksemplar. Berfungsi untuk satu pinjaman per judul, tetapi ambigu bila judul sama dipinjam lebih dari sekali.
3. `CHECK_BOOK` pada kode judul menampilkan hasil dengan `loanable=false` + arahan memindai eksemplar, bukan tombol "Lihat Detail Buku" penuh.
4. Foto/berita acara kerusakan pada pengembalian tetap belum diunggah dari Android.
5. Endpoint cancel belum dipakai di UI Riwayat (API siap).
