# 19 — Bukti F5/F7 Web: Daftar, Registrasi, Detail, Scan, Label, dan Integrasi Transaksi

**Tanggal:** 2026-01-27
**Kode baru:** `src/services/copyService.ts`, `src/views/CopiesView.vue`, `src/views/CopyRegistrationView.vue`, `src/views/CopyDetailView.vue`, `src/views/CopyScanView.vue`, `src/views/CopyLabelView.vue`
**Perubahan aditif:** `src/router/index.ts` (+5 route), `src/components/layout/TheSidebar.vue` (+1 item), `src/services/index.ts` (+export)
**Verifikasi:** `npm run typecheck` bersih, `npm run build` sukses (3,79 s)

---

## 1. Cakupan

| Halaman | Route | Permission | Status |
|---|---|---|---|
| Daftar Eksemplar | `/copies` | `copies.view` | aktif |
| Registrasi Eksemplar | `/copies/new` | `copies.create` | aktif |
| Scan, Label, Pemeriksaan, Pemeliharaan, Rekonsiliasi, Aktivitas | — | — | tampil sebagai tab nonaktif berlabel "segera" |

Sesuai ADR-018: **satu** item sidebar `Eksemplar` (ikon `Library`), 8 tab internal; tahap ini 2 tab aktif, 6 menunggu service F3/F4 lanjutan. Tidak ada menu baru lain.

## 2. `copyService.ts`

Tipe lengkap (`BookCopy`, `CopyEvent`, `CopyStats`, `CopyFilters`, `CopyRegistrationPayload`, `CopyLookupResult`, `CopyQrPayload`, `Location`) + peta label/badge status, kondisi, dan label. Metode: `getCopies`, `getCopy`, `getHistory`, `getQr`, `getStatistics`, `createCopy`, `createCopiesBulk`, `updateCopy`, `changeCondition`, `transition`, `reportLost`, `resolveFound`, `retire`, `lookup`, `lookupBatch`, `getBookCopies`, `getLocations`.

## 3. Halaman Daftar (`CopiesView.vue`)

- Header + 4 kartu ringkas: total, tersedia, dipinjam, perlu perhatian (`lost + maintenance`).
- Filter: pencarian (kode/judul/penulis/ISBN), status, kondisi, lokasi + pagination server-side 15/halaman.
- Tabel: kode eksemplar (+`copy_seq`), judul & penulis, lokasi, badge status, kondisi, status label, aksi Detail.
- Modal detail: QR (`qrcode.vue` dari `copy_code`), metadata unit, badge investigasi, pinjaman aktif (bila `borrowings.view`), dan timeline riwayat 20 event terakhir.
- Tombol "Registrasi Eksemplar" hanya muncul bila pengguna punya `copies.create`.

## 4. Halaman Registrasi (`CopyRegistrationView.vue`)

- Pencarian buku (debounce 350 ms, 20 hasil) + pilihan buku, jumlah 1–100, lokasi rak, kondisi awal, tanggal perolehan, sumber perolehan, harga perolehan/penggantian, catatan.
- `quantity > 1` otomatis memakai `POST /copies/bulk`, selain itu `POST /copies`.
- Sukses: panel hijau berisi daftar `generated_codes` (mono), `batch` id, tombol "Lihat Daftar Eksemplar" dan "Registrasi Lagi".
- Error backend ditampilkan apa adanya, termasuk `errors.code` (mis. `COPY_SEQ_EXHAUSTED`, `INVALID_QUANTITY`).

## 5. Kepatuhan batas UI

| Batas | Status |
|---|---|
| Hanya halaman Book Copy + sentuhan aditif | ya |
| Dashboard/Members/Users/Fines/Reports/Reviews/Notifications/Settings/Roles/StaffManagement/MediaStorage/Categories/Login/Forbidden | tidak disentuh |
| `TheHeader`, `MainLayout`, `common/*`, `tailwind.config.js`, `style.css` | tidak disentuh |
| Sidebar | hanya +1 item |
| `BooksView`/`BookEditorView`/`TransactionsView`/`ConfirmationsView` | belum disentuh (tahap berikut: tautan "Eksemplar per judul") |

## 6. Verifikasi teknis

| Cek | Hasil |
|---|---|
| `npm run typecheck` (vue-tsc) | lulus, 0 error |
| `npm run build` | sukses (3,79 s), hanya peringatan ukuran chunk lama |
| `route:list` backend terkait | 15 route `copies/*` sudah aktif (F4) |

## 7. Belum diuji / batasan

1. Belum dijalankan di browser terhadap API nyata (tidak ada sesi staff di lingkungan ini); verifikasi baru sebatas typecheck + build + kontrak API dari feature test backend.
2. Modal detail belum punya aksi transisi (verify label, lost, retire) — menyusul bersama tab Pemeriksaan/Pemeliharaan.
3. Tab nonaktif sengaja tanpa route agar tidak ada tautan mati.
4. `books.stock` di halaman Manajemen Buku belum menampilkan jumlah eksemplar; tautan "Eksemplar per judul" menyusul di `BooksView` (aditif).

---

# Bagian II — Halaman Detail & Aksi Transisi (tahap 2)

**Kode:** `src/views/CopyDetailView.vue`, `src/views/CopyScanView.vue`, `src/views/CopyLabelView.vue` · route `/copies/:id` (`copies.view`)
**Verifikasi:** `npm run typecheck` bersih, `npm run build` sukses (2,30 s)

## 8. Isi halaman

- Header `copy_code` + judul buku, tombol kembali dan refresh.
- Kartu informasi: QR (`copy_code`), badge status/kondisi/label/investigasi, urutan salinan, lokasi, tanggal perolehan, inspeksi terakhir, laporan hilang, retire + alasan, catatan, dan pinjaman aktif bila ada.
- Kartu aksi: tombol muncul hanya bila **status memungkinkan** dan **pengguna punya permission**.
- Riwayat: 50 event terakhir dengan aktor, status/kondisi before→after, dan alasan.

## 9. Matriks aksi → API

| Aksi | Syarat status | Permission | API |
|---|---|---|---|
| Verifikasi Label | `pending_label` + label `applied` | `copies.update` | `POST /copies/{id}/transition` (`verify_label`) |
| Kirim ke Pemeliharaan | `available`/`pending_label` | `copies.status.update` | transition (`send_to_maintenance`), alasan ≥5 |
| Laporkan Hilang | `available`/`pending_label` | `copies.lost.report` | `POST /copies/{id}/report-lost`, alasan ≥5 |
| Tandai Ditemukan | `lost` | `copies.lost.resolve` | `POST /copies/{id}/resolve-found`, kondisi wajib |
| Selesai Pemeliharaan | `maintenance` | `copies.maintenance.manage` | transition (`complete_maintenance`) |
| Koreksi Manual | `on_loan` | `copies.override` (admin) | transition (`correct_return`), alasan ≥10 + status tujuan |
| Retire | selain `retired` | `copies.retire` | `POST /copies/{id}/retire`, alasan ≥30 + ketik `copy_code` |
| Ubah Kondisi | semua kecuali `retired` | `copies.condition.update` | `POST /copies/{id}/condition` |
| Ubah Lokasi/Catatan | semua kecuali `retired` | `copies.update` | `PUT /copies/{id}` |

Catatan desain: **check-in tidak** disediakan di halaman ini karena wajib foto bukti staff (D-07) dan merupakan alur modul Transaksi/Konfirmasi; halaman detail hanya menautkan status.

## 10. Umpan balik error

Pesan backend ditampilkan apa adanya beserta `errors.code` (mis. `INVALID_TRANSITION`, `CONFIRMATION_MISMATCH`, `LABEL_NOT_APPLIED`, `EVIDENCE_PHOTO_REQUIRED`), tanpa menelan kode sehingga staf bisa melaporkan penyebabnya.

## 11. Batasan

1. Belum diuji di browser terhadap API nyata; verifikasi sebatas typecheck, build, dan kontrak endpoint yang sudah lulus feature test backend.
2. Unggah foto bukti belum ada (dibutuhkan saat check-in / inspeksi).
3. Halaman ini tidak menampilkan label cetak/unduh; masuk tab Label.

---

# Bagian III — Scan Center `/copies/scan` (tahap 3)

**Kode:** `src/views/CopyScanView.vue`, `src/views/CopyLabelView.vue` · route `/copies/scan` (`copies.view`)
**Verifikasi:** `npm run typecheck` bersih, `npm run build` sukses (chunk `CopyScanView` terbentuk)

## 12. Implementasi kamera (ADR-017, tanpa dependency baru)

1. `new BarcodeDetector({formats:['qr_code']})` bila `'BarcodeDetector' in window`.
2. `getUserMedia({video:{facingMode:'environment'}})` → preview `<video>`.
3. Loop deteksi 400 ms; kode sama dalam <3 detik diabaikan (SC debounce).
4. Fallback selalu ada: input manual fokus otomatis, Enter langsung submit (mendukung scanner USB/keyboard-wedge).
5. `navigator.mediaDevices` tidak ada → pesan "browser tidak mendukung", input manual tetap jalan.
6. `NotAllowedError` → panduan izin kamera + input manual.
7. `onBeforeUnmount` menghentikan interval dan seluruh track kamera.

## 13. Mode

| Mode | Status | Permission | Aksi |
|---|---|---|---|
| Cari Eksemplar | aktif | `copies.view` | tampilkan status, kondisi, label, lokasi, `loanable`; tombol "Buka Detail" |
| Verifikasi Label | aktif | `copies.update` | tombol "Verifikasi Label" hanya bila `pending_label` **dan** label `applied` |
| Peminjaman / Pengembalian / Pemeriksaan | **belum ditampilkan** | — | menunggu endpoint checkout batch, scan-return, dan sesi inspeksi (F4 lanjutan) |

Sesuai SC-02, mode yang tidak diizinkan/belum tersedia tidak dirender agar tidak ada tombol mati.

## 14. Perilaku & umpan balik

- Kode tidak dikenal → panel merah + saran cek stiker/cari manual; hasil masuk daftar "Scan terakhir" sebagai gagal.
- Sukses → panel hasil (kode, judul, badge status/kondisi/label/loanable, lokasi) + riwayat sesi (maks 20).
- `pending_label` dengan label belum `applied` → petunjuk kuning, bukan error (sesuai §8.3 mode `verify`).
- Input dikosongkan dan fokus kembali ke kolom kode setelah setiap pencarian (SC-03).
- Semua panggilan memakai `POST /api/copies/lookup` dan `POST /api/copies/{id}/transition`.

## 15. Batasan

1. Kamera memerlukan HTTPS atau `localhost`; di host tanpa TLS tombol kamera akan menampilkan pesan izin/dukungan.
2. Belum diuji dengan kamera fisik di lingkungan ini (tidak ada perangkat) — logika hanya diverifikasi lewat typecheck/build.
3. Mode inspeksi/pinjam/kembali menunggu endpoint backend terkait.

---

# Bagian IV — Halaman Label `/copies/labels` (tahap 4)

**Kode:** `src/views/CopyLabelView.vue` · route `/copies/labels` (`copies.label.print`)

## 16. Isi halaman

- Filter label (`pending` / `printed` / `damaged` / semua) + pencarian kode/judul, pagination 20.
- Tabel dengan checkbox per baris dan "pilih semua"; tombol **Tandai Tercetak** (bulk ≤50) dan **Pratinjau**.
- Pratinjau: grid label **80×50 mm**, 2 kolom (8 per A4), QR dari payload `copy_code`/`ulid`, judul, penulis, lokasi.
- Cetak memakai `window.print()` dengan CSS `@media print` lokal komponen: hanya area label terlihat, `@page A4; margin 0`, skala 100%.
- Hasil bulk menampilkan jumlah tercetak & dilewati (`ALREADY_APPLIED`, `COPY_RETIRED`).

## 17. Dampak ke halaman lain

- Tab **Label** di `/copies` diaktifkan; seluruh tab kini difilter permission (`copies.view`, `copies.create`, `copies.label.print`, `copies.inspection.view`, `copies.maintenance.view`, `copies.reconcile`, `copies.history.view`) sehingga kasir tidak melihat tab yang akan menghasilkan 403.
- Scan (`/copies/scan`) dan Detail kini menerima label `printed` **atau** `applied` sebagai syarat tombol "Verifikasi Label".
- Detail mendapat aksi **Tandai Cetak Ulang Label** untuk pemegang `copies.label.print`.

## 18. Verifikasi

| Cek | Hasil |
|---|---|
| `npm run typecheck` | 0 error |
| `npm run build` | sukses, chunk `CopyLabelView` terbentuk |
| Perilaku API label di MySQL staging | mark printed → verify → available/applied; preview mengembalikan `missing` |

## 19. Batasan

1. Cetak bergantung pada dialog print browser; belum diuji dengan printer fisik (D-02: A4, skala 100%).
2. Belum ada penanda "printer" otomatis; kolom printer opsional di API.
3. Belum ada PDF server (fase 2 sesuai blueprint).

---

# Bagian V — Integrasi Transaksi (checkout keranjang + check-in)

**Kode:** `src/views/TransactionsView.vue` (aditif), `src/services/borrowingService.ts` (+2 metode), `src/services/copyService.ts` (+`book_id` pada hasil lookup), `BookCopyController` (+`book_id` di payload lookup)
**Verifikasi:** `npm run typecheck` 0 error, `npm run build` sukses, suite backend 241 passed

## 20. Checkout Eksemplar (keranjang scan)

- Tombol **Checkout Eksemplar** muncul hanya bila pengguna punya `borrowings.create` **dan** `borrowings.approve`.
- Pilih anggota, lalu pindai/ketik `copy_code`; tiap kode di-`lookup` dan divalidasi: harus eksemplar, `loanable`, tidak duplikat, maksimal 10 item.
- Scanner USB bekerja karena input memakai form (Enter = tambah).
- Item bisa dihapus dari keranjang; catatan opsional.
- Submit memakai `POST /borrowings/checkout` dengan `Idempotency-Key` yang dibuat saat modal dibuka, sehingga klik ganda tidak membuat dua batch.
- Sukses menampilkan batch + jumlah item + jatuh tempo, lalu menyegarkan daftar dan statistik.

## 21. Check-in Eksemplar

- Tombol ikon check-in pada baris aktif (permission `borrowings.return`).
- Field: `outcome` (kembali baik / kembali rusak / hilang), `condition` (5 nilai), dan **foto bukti** berupa path/URL per baris.
- Validasi klien: `returned_damaged` tanpa foto ditolak sebelum request; backend tetap menegakkan `EVIDENCE_PHOTO_REQUIRED`.
- Unit `lost` diberi catatan bahwa foto tidak dipakai (D-07, berita acara).
- Submit memakai `POST /borrowings/{id}/checkin`, lalu refresh daftar/statistik.

## 22. Catatan kompatibilitas

- Semua elemen lama di `TransactionsView` (peminjaman baru, pengembalian cepat, perpanjangan, detail, tab) tetap utuh; hanya ditambah tombol dan dua modal.
- `borrowingService.returnBook` lama tidak diubah.
- Payload lookup kini menyertakan `book_id` agar keranjang dapat mengirim `{book_id, copy_code}`; field ini aditif dan tidak memecah pemanggil lama.

## 23. Batasan

1. Unggah foto belum tersedia — UI menerima path/URL media yang sudah diunggah.
2. Keranjang belum menyimpan preferensi lokasi rak atau penanda cetak slip.
3. Belum diuji di browser dengan API nyata (tanpa sesi staff di lingkungan ini).
