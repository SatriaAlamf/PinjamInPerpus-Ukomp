# CIRCULATION BUSINESS RULES

Katalog aturan bisnis sirkulasi. Dibedakan: aturan yang **sudah ada di kode**
(apa adanya, dengan lokasi), dan aturan yang **diusulkan** rancangan.

Sumber aturan existing (satu-satunya yang sah untuk jalur staff):
`app/Services/Circulation/LoanService.php`, `app/Models/Member.php`,
`app/Services/Fines/FineCalculatorService.php`.

---

## Bagian A — Aturan existing (diverifikasi)

### A1. Kelayakan anggota meminjam

| Kode | Aturan | Implementasi |
|---|---|---|
| BR-01 | `member.status === 'active'` | `LoanService::assertCanBorrow` |
| BR-02 | `member.is_blocked_by_fine === false` | idem |
| BR-03 | tidak punya denda belum dibayar | `FineManagementService::hasOutstandingFines` |
| BR-04 | `active_loans < max_books` | `Member::getMaxBooksAllowed` |
| BR-08 | tidak sedang meminjam judul yang sama | `hasActiveLoanForBook` |
| BR-26 | anggota tanpa akun tetap sah dilayani | `Member` dengan `user_id=null` |

`active_loans` = `count(borrowings where member_id and status in
['pending','active','overdue','waiting_return'])`.

### A2. Kuota & durasi (per tipe)

| Tipe | max_books | durasi | max_renewals | renewal_durasi |
|---|---|---|---|---|
| Siswa | 2 | 7 | 1 | 7 |
| Mahasiswa | 3 | 14 | 2 | 7 |
| Dosen | 5 | 30 | 3 | 14 |
| Umum | 2 | 7 | 1 | 7 |

Nilai override dari `membership_types.*` bila terisi (`Member::getMaxBooksAllowed`
dst). Fallback ke tabel di atas bila `membership_type_id` null.

### A3. Stok

| Kode | Aturan | Implementasi |
|---|---|---|
| BR-09 | `pending` mengikat stok | `ACTIVE_STATUSES` memuat `pending` |
| BR-13 | `book_condition='lost'` saat kembali mengurangi `books.stock` permanen | `LoanService::returnLoan` |
| BR-25 | (usulan) `books.stock` tidak boleh < pinjaman aktif | belum ada — F-11 |

Definisi stok tersedia (target tunggal):

```
available_stock = max(0, books.stock
                     - count(borrowings where book_id and
                             status in ('pending','active','overdue','waiting_return')))
```

Saat ini definisi ini **bocor** di `Book::available_stock` (tanpa
`waiting_return`) — F-07.

### A4. Denda

| Jenis | Rumus | Sumber |
|---|---|---|
| Terlambat | `max(0, (hari_terlambat - grace)) * fine_per_day`, cap `max_fine_per_book` | `FineCalculatorService::buildLateCharge` |
| Rusak | `fine_damaged` (mode fixed) atau `%` dari `replacement_price` (mode percentage) | `buildDamageCharge` |
| Hilang | harga pengganti / `fine_lost` (sesuai mode) | `buildLostCharge` |
| Keterangan | denda dibuat pada pengembalian, sebagai `fine_cases` | `FineManagementService::generateFromReturn` |

### A5. Perpanjangan

| Kode | Aturan (existing, tidak seragam) | Implementasi |
|---|---|---|
| — | staff: status boleh `active` **atau** `overdue` (**akan dipersempit** oleh D-05a) | `LoanService::extendLoan` |
| — | mobile: hanya `active`, tidak boleh `overdue` | `Mobile\BorrowingController::requestExtension` |
| — | jumlah terpakai (staff) = `count(semua status extension_requests)` | `LoanService::extendLoan` |
| — | jumlah terpakai (mobile/approve) = `count(status=approved)` | `Mobile` + `ExtensionRequestController::store` |
| BR-07 | durasi default perpanjangan = tipe keanggotaan | `Member::getRenewalDuration` |
| — | batas = `membership_types.max_renewals` (fallback per tipe) | `Member::getMaxRenewals` |

> **Ketidakseragaman F-03**: staff menghitung semua status, mobile/approve hanya
> `approved`. Rancangan BR-19 menetapkan `approved` saja untuk semua.

---

## Bagian B — Aturan baru yang diusulkan (target)

| Kode | Aturan | Alasan |
|---|---|---|
| BR-16 | Satu konstanta status "terpinjam": `pending, active, overdue, waiting_return` | F-07 |
| BR-17 | Approval pinjam wajib menolak (409) bila stok/kuota berubah | data basi |
| BR-18 | Approval perpanjang wajib menolak bila `due_date != current_due_date` | F-01 |
| BR-19 | Jumlah perpanjangan dihitung dari `approved` saja (staff = mobile) | F-03 |
| BR-20 | Perpanjangan langsung ditolak bila ada pengajuan pending utk pinjaman itu | double renewal |
| BR-21 | Pengembalian langsung mengalahkan approval mobile (approved -> 409) | konsistensi |
| BR-22 | Scan kembali selalu dalam konteks anggota | F-04 |
| BR-23 | Alasan penolakan tersimpan terstruktur, tidak menimpa `notes` | F-05/F-06 |
| BR-24 | Transaksi multi-buku atomik | konsistensi |
| BR-25 | `books.stock` tidak boleh < pinjaman aktif | F-11 |
| BR-27 | Overdue **tidak boleh** diperpanjang — **DITETAPKAN D-05(a)** | paritas staff/mobile; wajib di Phase 1 |
| BR-28 | Maksimum **10 buku** per satu aksi peminjaman — **DITETAPKAN D-03(c)** | UI + server (`MAX_BATCH_ITEMS = 10`) |
| BR-29 | Tidak boleh 2 salinan judul sama — **DITETAPKAN D-06(a)** | tanpa kolom `qty`; model 1 baris per buku tetap |
| BR-30 | Riwayat dilindungi FK `restrict` — **DITETAPKAN D-08(a)** | hapus buku/anggota dengan riwayat ditolak |
| BR-31 | QR anggota hanya berisi token sekali pakai — **DITETAPKAN D-09(b)** | tanpa password di payload |

---

## Bagian C — Validasi per operasi

### C1. Peminjaman (staff direct & approve)

```
before: member? book? quota(stock)?
  member.status == active
  !member.is_blocked_by_fine
  !has_outstanding_fines
  jumlah item keranjang <= 10                       (BR-28 / D-03)
  (active_loans + jumlah_item_keranjang) <= max_books
  untuk tiap buku:
     available_stock(book) > 0
     !member_has_active_loan_for(book)               (BR-08 / D-06)
     book in keranjang tidak duplikat                 (BR-29 / D-06)
on failure:
  member-level -> blok seluruh transaksi
  book-level   -> hanya baris buku itu invalid
final (staff direct):
  DB::transaction:
    lock books (id asc) -> lock member
    re-validate
    insert N borrowings status='active', source='web_staff', processed_by
    audit each
```

### C2. Pengembalian

```
for tiap borrowing_id di aksi:
  borrowings.member_id == selected member
  status in ['active','overdue','waiting_return']
  book_condition in enum
preview: estimasi denda = buildChargesForReturn(borrowing, condition)
final:
  DB::transaction:
    lock books -> lock member -> lock borrowings (ordered)
    re-check status (bukan returned/cancelled)
    status='returned', return_date=today, received_by=staff
    fine_cases = generateFromReturn(...)   (commit bersama)
    if lost: books.stock--
    audit
```

### C3. Perpanjangan

```
per borrowing:
  status == 'active'                                  (BR-27 / D-05: overdue ditolak)
  !returned
  count(extension_requests approved) < max_renewals
  !exists(extension_requests pending)
  days in [1,90]
final:
  DB::transaction:
    lock books -> lock borrowings
    re-check status & batas
    due_date += days (dari due_date TERKINI, bukan dari pengajuan)
    extension_requests approved row (source sesuai)
    audit
```

### C4. Approval (seragam)

| Langkah | Semua jenis |
|---|---|
| Ambil request + jenis | `GET /circulation/requests/{type}/{id}` |
| Validasi status request | masih `pending` |
| Validasi ulang domain | sesuai C1/C2/C3 dengan data **terkini** |
| Bila tidak layak | **409** + alasan (tidak auto-approve) |
| Bila layak | proses, update request ke `approved`, `processed_by`, `processed_at`, audit |

### C5. Rejection

- Kategori wajib (enumerasi) + catatan bebas (wajib bila `lainnya`).
- Simpan ke kolom alasan milik jenis itu; `notes` tidak digunakan untuk alasan.
- Aktor + waktu dicatat; audit.

---

## Bagian D — Aturan yang dilarang diabaikan

1. Tidak pernah memutuskan stok dari accessor `available_stock` pada jalur
   **mutasi** — hanya `LoanService`/`AvailabilityService`.
2. Tidak pernah menulis `status` dari input klien.
3. Tidak pernah approve tanpa validasi ulang di dalam lock.
4. Tidak pernah menghapus riwayat (FK `restrict`, bukan `cascade`).
5. Tidak pernah mengirim password di QR.