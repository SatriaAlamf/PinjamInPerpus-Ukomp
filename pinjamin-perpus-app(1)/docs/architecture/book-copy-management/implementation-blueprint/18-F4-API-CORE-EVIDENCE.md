# 18 — Bukti F4 Tahap 1: Permission, Route, dan API Eksemplar

**Tanggal:** 2026-01-27
**Kode:** `app/Http/Controllers/Api/{BookCopyController,LocationController}.php`, 7 Form Request, `RolePermissionSeeder`, `routes/api.php`
**Test:** `BookCopyApiTest` (20), `CopyLabelApiTest` (9), `CopyCirculationTest` (11) + `RbacTest`/`HybridLibraryEndpointsTest` diperbarui
**Seluruh suite backend:** 241 passed, 1 skipped, 803 assertions

---

## 1. Permission (20 slug baru, total 80)

| Modul | Slug |
|---|---|
| Lihat | `copies.view`, `copies.qr.view`, `copies.history.view` |
| Registrasi/edit | `copies.create`, `copies.update`, `copies.condition.update`, `copies.status.update` |
| Siklus hidup | `copies.retire`, `copies.lost.report`, `copies.lost.resolve`, `copies.override`* |
| Label | `copies.label.print` |
| Inspeksi | `copies.inspection.view`, `copies.inspection.run`, `copies.inspection.manage`* |
| Pemeliharaan | `copies.maintenance.view`, `copies.maintenance.manage` |
| Lokasi | `copies.location.manage` |
| Rekonsiliasi | `copies.reconcile`*, `copies.reconcile.apply`* |

`*` = admin-only (total admin-only 16 → 20). Penetapan role sesuai `05` §3.4: `book_manager` +16 slug (11 → 27), `kasir` +7 (22 → 29), `member_manager` +1 (17 → 18), `moderator` tetap.

## 2. Endpoint aktif (`/api`, `auth:sanctum` + `staff-only`)

| Method | URL | Permission |
|---|---|---|
| GET | `/copies` | `copies.view` |
| GET | `/copies/statistics` | `copies.view` |
| POST | `/copies/lookup`, `/copies/lookup/batch` | `copies.view` |
| POST | `/copies`, `/copies/bulk` | `copies.create` |
| GET | `/copies/{copy}` | `copies.view` |
| PUT | `/copies/{copy}` | `copies.update` |
| GET | `/copies/{copy}/history` | `copies.history.view` |
| GET | `/copies/{copy}/qr` | `copies.qr.view` |
| POST | `/copies/{copy}/condition` | `copies.condition.update` |
| POST | `/copies/{copy}/transition` | `copies.status.update` + cek izin per aksi |
| POST | `/copies/{copy}/report-lost` | `copies.lost.report` |
| POST | `/copies/{copy}/resolve-found` | `copies.lost.resolve` |
| POST | `/copies/{copy}/retire` | `copies.retire` |
| GET | `/books/{book}/copies` | `copies.view` |
| GET | `/books/{book}/availability` | `books.view` |
| GET/POST/PUT | `/locations` | `copies.view` / `copies.location.manage` |

15 route `copies/*` terdaftar (diverifikasi `route:list`).

## 3. Perilaku penting

1. **Guard per aksi** di endpoint transisi: `retire` → `copies.retire`, `correct_return`/`manual_correction` → `copies.override`, `report_lost` → `copies.lost.report`, dll. Kasir ditolak 403 saat mencoba `retire`.
2. **Error domain** `CopyTransitionException` dirender otomatis sebagai JSON `{success:false,message,errors:{code,context}}` dengan status 409/422/404 — `INVALID_TRANSITION` terverifikasi 409.
3. **Field imutabel** ditolak 422 (`copy_code`, `ulid`, `book_id`, `copy_seq`, `circulation_status`, `condition`).
4. `show` hanya menyertakan `active_borrowing` bila pengguna punya `borrowings.view` (SEED-02).
5. `update` menulis event `updated` dengan `metadata.changed` (before/after); kondisi dan status tidak bisa diubah dari sini.
6. `lookup` mengembalikan data publik ringkas (tanpa data anggota) dan 404 `COPY_NOT_FOUND` untuk kode tak dikenal (QR-03).

## 4. Hasil uji

| Cek | Hasil |
|---|---|
| `BookCopyApiTest` | 20 passed (registrasi, bulk, filter, show, update, kondisi, transisi, retire 403, lost, history, QR, lookup, statistik, lokasi) |
| `RbacTest` (katalog baru) | lulus dengan 80 permission / 20 admin-only / role 27-29-18 |
| Suite penuh | 220 passed, 1 skipped |
| Seeder di staging replica | 80 permission, 20 slug `copies`, 20 admin-only |
| Pint | bersih (13 file) |

## 5. Belum termasuk F4

1. Endpoint label (`/copies/labels*`), inspeksi, pemeliharaan, rekonsiliasi — menunggu service F3/F5.
2. Checkout/check-in batch berbasis eksemplar (`/borrowings/checkout`, `/checkin`) — `LoanService` existing belum diubah.
3. Endpoint mobile (`/mobile/copies/eligibility`, `copy_code` pada request) — F4 tahap mobile.
4. Feature flag cutover UI (`copies.enabled`) belum dipasang.

---

# Bagian II — API Label (tahap 2)

**Kode:** `app/Services/Circulation/LabelService.php`, `app/Http/Controllers/Api/CopyLabelController.php`
**Test:** `tests/Feature/CopyLabelApiTest.php` (9 tes)

## 6. Endpoint

| Method | URL | Permission | Ringkas |
|---|---|---|---|
| GET | `/copies/labels` | `copies.label.print` | kandidat label (`pending`/`printed`/`damaged`), filter `q`/`book_id`/`label_status` |
| POST | `/copies/labels/preview` | `copies.label.print` | payload ≤50 kode; kode hilang dikembalikan di `missing`, bukan error |
| POST | `/copies/labels/mark-printed` | `copies.label.print` | tandai `printed`; `skipped[]` berisi alasan `ALREADY_APPLIED` / `COPY_RETIRED` / `COPY_NOT_FOUND` |
| POST | `/copies/{copy}/label/reprint` | `copies.label.print` | cetak ulang → `printed` + event `label_reprinted` |

Aturan yang dipegang: `copy_code` tidak berubah saat cetak ulang (LB-02); stiker `damaged` yang dicetak ulang menulis `label_reprinted`; `applied` tidak boleh dikembalikan ke `printed` lewat bulk (harus reprint eksplisit).

## 7. Perbaikan alur verifikasi (penting)

`CopyStatusService::apply('verify_label')` kini:
- menerima label `printed` **atau** `applied` (sebelumnya hanya `applied`, sehingga tidak ada jalan dari cetak ke verifikasi);
- menulis `label_status = 'applied'` **dalam transisi yang sama**, jadi tetap satu aksi = satu event (`label_verified`) dan LB-01 tetap terpenuhi sebelum `available`.

Test status service bertambah 1 (verifikasi dari `printed`), dan test prasyarat diubah memakai label `pending`.

## 8. Bukti MySQL (staging replica)

```
markPrinted([2 copy]) → printed=PIP-EX-0001-0002,PIP-EX-0001-0003 skipped=0
verify_label(PIP-EX-0001-0002) → status=available label=applied
preview([1 valid, 1 asing]) → labels=1 missing=1
```

---

# Bagian III — Sirkulasi Berbasis Eksemplar (tahap 3)

**Kode:** `app/Services/Circulation/CopyCheckoutService.php`, perubahan aditif `LoanService`, `BorrowingController`
**Test:** `tests/Feature/CopyCirculationTest.php` (11 tes, 44 assertion)

## 9. Endpoint baru

| Method | URL | Permission | Ringkas |
|---|---|---|---|
| POST | `/borrowings/checkout` | `borrowings.create` + `borrowings.approve` | batch ≤10 item, `items[{book_id, copy_code?}]`, header `Idempotency-Key` |
| POST | `/borrowings/{borrowing}/checkin` | `borrowings.return` | `outcome` + `condition` + `photos[]?` |

Endpoint lama diperluas secara aditif:
- `POST /borrowings` menerima `copy_code` opsional (preferensi eksemplar).
- `POST /borrowings/scan-borrow` & `/scan-return` kini memahami QR eksemplar (`PIP-EX-…`), bukan hanya JSON buku/ISBN. `scan-return` memilih transaksi berdasarkan `book_copy_id` lebih dulu — memperbaiki bug lama yang mengambil transaksi pertama untuk judul yang sama.

## 10. Perubahan `LoanService` (aditif, legacy tetap jalan)

| Titik | Perubahan |
|---|---|
| `createLoan(..., $preferredCopy, $loanBatchId, $checkoutKey)` | saat `autoConfirm`, pilih eksemplar `available` + kondisi layak, set `book_copy_id`/`loan_batch_id`/`checkout_key`, transisi `checkout` |
| `confirmLoan()` | bila `book_copy_id` masih NULL, ikat eksemplar saat konfirmasi |
| `returnLoan(..., array $photos)` | bila ada eksemplar: `checkin` dengan outcome `returned_good`/`returned_damaged`/`lost`; foto staff wajib untuk kerusakan |
| `extendLoan()` | menulis event `loan_extended` pada eksemplar |
| Buku hilang | `decrement(stock)` **hanya** untuk transaksi tanpa eksemplar; dengan eksemplar, cache stok dihitung ulang observer (mencegah double-decrement) |
| Judul tanpa eksemplar | tetap berjalan seperti semula (`book_copy_id` NULL) — APK/legacy aman |

## 11. Bukti MySQL (staging replica)

```
checkout batch=01M8AA… borrowing=8 copy=1 → copy_status=on_loan
checkin(good) → borrowing=returned, copy=available, fine=0
replay dengan Idempotency-Key sama → replay=true, batch sama
copies:verify → V-1..V-4 PASS, G-1 lulus
```

Catatan: staging replica sempat gagal karena 7 migration Hybrid Library masih pending; setelah `migrate` dijalankan (kolom `condition_on_loan` dll.), alur berjalan. Ini juga menegaskan urutan deploy: migration lama **harus** selesai sebelum F4 diuji di staging asli.

## 12. Batasan

1. Checkout batch belum dipakai UI Transaksi (penambahan `TransactionsView` menyusul).
2. `checkout_key` unik per (key, eksemplar); replay mengembalikan batch lama tanpa memvalidasi ulang isi item.
3. Foto masih berupa path/URL string; unggahan file belum diimplementasikan.
