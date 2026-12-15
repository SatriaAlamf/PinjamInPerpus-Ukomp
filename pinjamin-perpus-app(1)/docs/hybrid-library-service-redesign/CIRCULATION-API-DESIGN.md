# CIRCULATION API DESIGN

Dokumen ini memisahkan **endpoint existing** (yang tetap hidup) dan **endpoint
usulan** untuk Sirkulasi. Semua endpoint usulan berada di bawah prefix
`/api` dan memakai middleware yang sama dengan endpoint staff existing:
`auth:sanctum`, `staff-only`, `permission:<slug>`.

---

## 1. Konvensi

| Aspek | Aturan |
|---|---|
| Format | JSON, envelope existing (`{success, message, data}` bila controller memakai helper yang ada) |
| Autentikasi | Sanctum token (staff) |
| Otorisasi | middleware `permission:` per route |
| Idempotensi | header `Idempotency-Key` (UUID) untuk semua `POST` mutasi |
| Konflik data basi | HTTP **409** + `code` |
| Validasi input | HTTP **422** dengan `errors` per field |
| Tidak berwenang | **403** |
| Tidak ada konteks anggota | **422** `member_required` |

### Format error konflik

```json
{
  "success": false,
  "message": "Stok berubah sejak pratinjau.",
  "code": "stock_changed",
  "data": {
    "items": [
      { "book_id": 12, "reason": "insufficient_stock", "available_stock": 0 }
    ]
  }
}
```

`code` yang dipakai: `stock_changed`, `quota_exceeded`, `already_processed`,
`due_date_changed`, `member_not_eligible`, `pending_request_exists`,
`loan_not_active`, `member_mismatch`, `renewal_limit_reached`,
`batch_limit_exceeded` (D-03), `duplicate_in_batch` (D-06), `loan_overdue` (D-05).

---

## 2. Endpoint yang dipakai ulang (existing, tidak diubah)

| Method | Path | Permission | Dipakai untuk |
|---|---|---|---|
| GET | `/members/search?q=` | `members.view` | cari anggota di konteks |
| GET | `/members/{id}` | `members.view` | konteks anggota |
| GET | `/members/{id}/borrowings` | `members.view` | pinjaman aktif anggota |
| GET | `/members/{id}/fines` | `members.fines.view` | ringkasan denda |
| GET | `/books?search=&available=` | publik/staff | cari buku |
| GET | `/books/{id}` | publik/staff | detail buku |
| GET | `/borrowings/quote` | `borrowings.view` | pratinjau 1 buku (legacy, dipertahankan) |
| GET | `/borrowings?status=` | `borrowings.view` | riwayat/daftar |
| POST | `/borrowings` | `borrowings.create` | peminjaman 1 buku (legacy) |
| POST | `/borrowings/{id}/return` | `borrowings.return` | pengembalian 1 buku (legacy) |
| POST | `/borrowings/{id}/extend` | `borrowings.approve` | perpanjangan 1 buku (legacy) |
| GET | `/confirmations` | `confirmations.view` | inbox legacy (dipertahankan, deprecated) |

Alasan mempertahankan: mobile memakai kontrak ini; menghapus = breaking change.

---

## 3. Endpoint usulan (A-series)

### A1. Ringkasan sirkulasi anggota (konteks)

```
GET /api/circulation/members/{member}/overview
permission: borrowings.view
```

```json
{
  "data": {
    "member": { "id": 12, "member_number": "M012", "full_name": "...", "status": "active",
                "membership_type": "Siswa", "is_blocked_by_fine": false },
    "eligibility": { "can_borrow": true, "reasons": [],
                     "active_loans": 2, "max_books": 3,
                     "outstanding_fine_total": 0 },
    "active_loans": [
      { "id": 501, "book_id": 12, "title": "...", "isbn": "...", "due_date": "2026-01-12",
        "status": "active", "days_late": 0, "renewals_used": 1, "max_renewals": 2,
        "has_pending_request": false }
    ],
    "pending_requests": { "borrow": 1, "return": 0, "renewal": 1 }
  }
}
```

Tujuan: satu round-trip untuk mengisi `MemberContextBar` + daftar pinjaman
(menggantikan 3 panggilan terpisah).

### A2. Pencarian buku dengan ketersediaan

```
GET /api/circulation/books?search=&available=1&category_id=&limit=8
permission: borrowings.view
```

Mengembalikan id, judul, penulis, isbn, `stock`, `available_stock`
(**definisi tunggal**), `in_member_cart_conflicts` (opsional bila `member_id`
dikirim).

### A3. Scan resolve

```
POST /api/circulation/scan
{ "payload": "{\"type\":\"book\",\"id\":12}", "member_id": 12, "context": "borrow|return" }
permission: borrowings.scan
```

Respons: `{ type:'book', book:{...}, available_stock, warnings:[] }` atau
`{ type:'member', member:{...} }` atau `422 unrecognized_code`.

`context='return'` + `member_id` -> backend memeriksa apakah buku benar-benar
dipinjam anggota tersebut (perbaikan F-04).

### A4. Pratinjau peminjaman (batch)

```
POST /api/circulation/loans/preview
{ "member_id": 12, "items": [{ "book_id": 12, "condition_on_loan": "good" }] }
permission: borrowings.view
```

```json
{
  "data": {
    "member": { "id": 12, "active_loans": 2, "max_books": 3 },
    "items": [
      { "book_id": 12, "title": "...", "valid": true, "available_stock": 7,
        "due_date": "2026-01-12" },
      { "book_id": 99, "title": "...", "valid": false,
        "reason": "insufficient_stock", "available_stock": 0 }
    ],
    "summary": { "total": 2, "valid": 1, "invalid": 1, "can_submit": false,
                 "due_date": "2026-01-12" }
  }
}
```

### A5. Simpan peminjaman (batch, staff direct)

```
POST /api/circulation/loans
Idempotency-Key: <uuid>
{ "member_id": 12,
  "items": [{ "book_id": 12, "condition_on_loan": "good" }],
  "due_date": null, "notes": null }
permission: borrowings.create  (dan approve bila auto-confirm)
```

- `201` -> `{ data: { borrowings: [...], receipt_id } }`
- `409` -> konflik (rollback total)
- `422` -> validasi
- `items` dibatasi **maksimum 10** (D-03) -> `422 batch_limit_exceeded` bila lebih
- judul duplikat di `items` -> `422 duplicate_in_batch` (D-06)

### A6. Pratinjau pengembalian

```
POST /api/circulation/returns/preview
{ "member_id": 12, "items": [{ "borrowing_id": 501, "book_condition": "good" }] }
permission: borrowings.return
```

Mengembalikan per item: `valid`, `days_late`, `estimated_fine`,
`charge_breakdown`, dan `summary.total_fine`.

### A7. Simpan pengembalian (batch)

```
POST /api/circulation/returns
Idempotency-Key: <uuid>
{ "member_id": 12,
  "items": [{ "borrowing_id": 501, "book_condition": "good", "notes": null }],
  "notes": null }
permission: borrowings.return
```

`200` -> `{ data: { returned: [...], fine_cases: [...], total_fine } }`.

### A8. Pratinjau perpanjangan

```
POST /api/circulation/renewals/preview
{ "member_id": 12, "items": [{ "borrowing_id": 501, "days": 7 }] }
permission: borrowings.approve
```

Per item: `valid`, `reason`, `current_due_date`, `new_due_date`,
`renewals_used`, `max_renewals`, `has_pending_request`.

Pinjaman `overdue` **selalu** `valid: false, reason: loan_overdue` (D-05).

### A9. Simpan perpanjangan (batch)

```
POST /api/circulation/renewals
Idempotency-Key: <uuid>
{ "member_id": 12, "items": [{ "borrowing_id": 501, "days": 7 }], "reason": null }
permission: borrowings.approve
```

`409 due_date_changed` bila `due_date` berbeda dari yang dilihat staff
(tambahkan `expected_due_date` per item agar deteksi tepat).

### A10. Daftar pengajuan (inbox terpadu)

```
GET /api/circulation/requests?type=&status=pending&search=&sort=desc&page=1
permission: confirmations.view
```

```json
{
  "data": [
    { "type": "borrow", "id": 501, "member": {"id":12,"member_number":"M012"},
      "book": {"id":12,"title":"..."}, "requested_at": "2026-01-05T12:04:00Z",
      "state": "pending", "live_status": "ok",
      "actionable": true }
  ],
  "meta": { "total": 3, "counts": { "borrow": 1, "return": 1, "renewal": 1 },
            "can_process": true }
}
```

`live_status`: `ok` | `late` | `stock_gone` | `quota_full` | `due_date_changed` |
`already_processed`.

### A11. Detail pengajuan

```
GET /api/circulation/requests/{type}/{id}
permission: confirmations.view
```

Memuat `validation` (dihitung saat diminta), riwayat pinjaman anggota untuk judul
yang sama, dan `can_approve`.

### A12. Approve pengajuan

```
POST /api/circulation/requests/{type}/{id}/approve
Idempotency-Key: <uuid>
borrow : { "condition_on_loan": "good" }
return : { "book_condition": "good", "notes": null }
renewal: { "days": 7 }
permission: borrowings.approve | borrowings.return.approve | extensions.approve
```

Respons `200` dengan data hasil; `409 already_processed` bila sudah diproses;
`409` domain-specific bila validasi gagal.

### A13. Reject pengajuan

```
POST /api/circulation/requests/{type}/{id}/reject
{ "reason_code": "stock_unavailable", "notes": "..." }
permission: borrowings.reject | borrowings.return.reject | extensions.reject
```

Catatan: `borrowings.return.reject` tidak ada dalam 60 slug — gunakan
`borrowings.reject` untuk pengembalian, **atau** (lebih tepat) `borrowings.return.approve`
mencakup approve & reject pengembalian. Keputusan: **reject pengembalian
memakai `borrowings.return.approve`** agar tidak menambah slug.

### A14. Riwayat & hitungan

```
GET  /api/circulation/history?type=&status=&source=&staff_id=&from=&to=&page=
     permission: borrowings.view
GET  /api/circulation/counts
     permission: confirmations.view
```

`counts` -> `{ "borrow": 1, "return": 1, "renewal": 1, "total": 3 }` (untuk badge).

---

## 4. Ringkasan route (implementasi)

```php
Route::prefix('circulation')->middleware(['auth:sanctum','staff-only'])->group(function () {
    Route::get('members/{member}/overview', [CirculationController::class,'memberOverview'])
        ->middleware('permission:borrowings.view');
    Route::get('books', [CirculationController::class,'books'])
        ->middleware('permission:borrowings.view');
    Route::post('scan', [CirculationController::class,'scan'])
        ->middleware('permission:borrowings.scan');

    Route::post('loans/preview',  ...)->middleware('permission:borrowings.view');
    Route::post('loans',          ...)->middleware('permission:borrowings.create');
    Route::post('returns/preview',...)->middleware('permission:borrowings.return');
    Route::post('returns',        ...)->middleware('permission:borrowings.return');
    Route::post('renewals/preview',...)->middleware('permission:borrowings.approve');
    Route::post('renewals',       ...)->middleware('permission:borrowings.approve');

    Route::get('requests',          ...)->middleware('permission:confirmations.view');
    Route::get('requests/{type}/{id}',...)->middleware('permission:confirmations.view');
    Route::post('requests/{type}/{id}/approve', ...);   // permission per type di controller
    Route::post('requests/{type}/{id}/reject',  ...);

    Route::get('history', ...)->middleware('permission:borrowings.view');
    Route::get('counts',  ...)->middleware('permission:confirmations.view');
});
```

`{type}` divalidasi di controller: `borrow|return|renewal`.

---

## 5. Peta endpoint lama -> baru

| Operasi | Lama | Baru |
|---|---|---|
| Pratinjau pinjam | `GET /borrowings/quote` | `POST /circulation/loans/preview` |
| Pinjam staff | `POST /borrowings` | `POST /circulation/loans` |
| Kembali | `POST /borrowings/{id}/return` | `POST /circulation/returns` |
| Perpanjang | `POST /borrowings/{id}/extend` | `POST /circulation/renewals` |
| Inbox | `GET /confirmations` | `GET /circulation/requests` |
| Approve pinjam | `POST /borrowings/{id}/confirm` | `POST /circulation/requests/borrow/{id}/approve` |
| Reject pinjam | `POST /borrowings/{id}/reject` | `.../borrow/{id}/reject` |
| Approve kembali | `POST /borrowings/{id}/confirm-return` | `.../return/{id}/approve` |
| Reject kembali | `POST /borrowings/{id}/reject-return` | `.../return/{id}/reject` |
| Approve perpanjang | `POST /extensions/{id}/approve` | `.../renewal/{id}/approve` |
| Reject perpanjang | `POST /extensions/{id}/reject` | `.../renewal/{id}/reject` |

Endpoint lama tetap ada minimal 2 siklus rilis (mobile masih memakainya).

---

## 6. Kontrak mobile (tidak berubah)

| Method | Path | Keterangan |
|---|---|---|
| GET | `/mobile/borrowings` | daftar pinjaman anggota |
| POST | `/mobile/borrowings/request` | ajukan pinjam |
| POST | `/mobile/borrowings/{id}/request-return` | ajukan kembali |
| POST | `/mobile/borrowings/{id}/extend` | ajukan perpanjangan |
| GET | `/mobile/extension-requests` | daftar pengajuan perpanjangan |
| GET | `/mobile/borrowings/{id}/qr` | QR peminjaman |

Perubahan internal (mobile memakai `LoanService` + audit) **tidak** mengubah
bentuk respons.

---

## 7. Catatan keamanan API

1. `member_id` divalidasi ada & sesuai untuk setiap operasi.
2. `borrowing_id` divalidasi milik `member_id` (mencegah IDOR).
3. Tidak ada endpoint yang menerima `status` sebagai input.
4. `Idempotency-Key` disimpan pada audit; key sama -> respons pertama.
5. Rate limit mengikuti konfigurasi existing; scan diberi limit lebih longgar
   (banyak scan per menit) tetapi tetap terautentikasi.