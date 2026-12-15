# 10 — API SPECIFICATION

Status: **DESIGN ONLY.** Tidak ada route yang ditambahkan.
Kontrak respons mengikuti `app/Traits/ApiResponse.php` yang sudah ada:

```json
{ "success": true,  "message": "...", "data": {...} }
{ "success": false, "message": "...", "errors": {...} }
```

Pagination mengikuti `paginatedResponse()`: `data: []` + `pagination { current_page, last_page, per_page, total, from, to }`.

---

## 1. Prinsip

| # | Prinsip |
|---|---|
| A-1 | Semua endpoint baru ber-prefix `staff/` dan wajib `auth:sanctum` + `staff-only` |
| A-2 | Operasi destruktif (retire, mark lost, bulk delete) wajib `admin-only` |
| A-3 | Tidak ada endpoint lama yang berubah bentuk. Hanya **penambahan field** |
| A-4 | Semua daftar mendukung `page` & `per_page` (default 15, max 100) |
| A-5 | Semua transisi status mengembalikan entitas hasil (bukan `{ok:true}` kosong) |
| A-6 | Error domain menyertakan `errors.code` mesin (lihat `09-BACKEND-ARCHITECTURE.md` §7) |
| A-7 | QR **bukan** otorisasi. Endpoint yang menerima `copy_code` tetap memeriksa token & policy |
| A-8 | Member **tidak** boleh melihat riwayat peminjam sebelumnya (BR-AUDIT-03) |

---

## 2. Ringkasan Endpoint Baru

| # | Method | Path | Akses | Fungsi |
|---|---|---|---|---|
| 1 | GET | `/api/staff/book-copies` | staff | Daftar eksemplar + filter |
| 2 | POST | `/api/staff/book-copies` | staff | Buat satu eksemplar |
| 3 | POST | `/api/staff/book-copies/bulk` | staff | Generate massal dari `book_id` + jumlah |
| 4 | GET | `/api/staff/book-copies/{id}` | staff | Detail + riwayat |
| 5 | PUT | `/api/staff/book-copies/{id}` | staff | Ubah metadata (lokasi, harga, catatan) |
| 6 | PUT | `/api/staff/book-copies/{id}/condition` | staff | Ubah kondisi |
| 7 | PUT | `/api/staff/book-copies/{id}/location` | staff | Pindah rak |
| 8 | PUT | `/api/staff/book-copies/{id}/label` | staff | Ubah status label |
| 9 | POST | `/api/staff/book-copies/{id}/retire` | **admin** | Keluarkan dari koleksi |
| 10 | POST | `/api/staff/book-copies/{id}/mark-lost` | **admin** | Tandai hilang |
| 11 | POST | `/api/staff/book-copies/{id}/mark-found` | **admin** | Tandai ditemukan |
| 12 | DELETE | `/api/staff/book-copies/{id}` | **admin** | Hapus (hanya bila tanpa histori) |
| 13 | GET | `/api/staff/book-copies/{id}/events` | staff | Riwayat eksemplar |
| 14 | GET | `/api/staff/locations` | staff | Daftar lokasi |
| 15 | POST | `/api/staff/locations` | staff | Buat lokasi |
| 16 | PUT | `/api/staff/locations/{id}` | staff | Ubah lokasi |
| 17 | DELETE | `/api/staff/locations/{id}` | **admin** | Nonaktifkan/hapus |
| 18 | GET | `/api/staff/scan/resolve` | staff | Resolusi QR (dual-format) |
| 19 | POST | `/api/staff/scan/checkout` | staff | Pinjam via scan (single/multi) |
| 20 | POST | `/api/staff/scan/checkin` | staff | Kembali via scan + kondisi |
| 21 | GET | `/api/staff/inspections` | staff | Daftar sesi inspeksi |
| 22 | POST | `/api/staff/inspections` | **admin** | Buat sesi |
| 23 | GET | `/api/staff/inspections/{id}` | staff | Detail + progres |
| 24 | POST | `/api/staff/inspections/{id}/start` | staff | Mulai sesi |
| 25 | POST | `/api/staff/inspections/{id}/scan` | staff | Catat hasil scan |
| 26 | POST | `/api/staff/inspections/{id}/complete` | staff | Selesaikan sesi |
| 27 | GET | `/api/staff/inspections/{id}/missing` | staff | Daftar belum ditemukan |
| 28 | GET | `/api/staff/maintenance` | staff | Daftar kasus perawatan |
| 29 | POST | `/api/staff/maintenance` | staff | Buka kasus |
| 30 | PUT | `/api/staff/maintenance/{id}` | staff | Update kasus |
| 31 | POST | `/api/staff/maintenance/{id}/close` | staff | Tutup + kembalikan eksemplar |
| 32 | GET | `/api/staff/labels/batch` | staff | Data batch cetak |
| 33 | POST | `/api/staff/labels/reprint` | staff | Catat cetak ulang |
| 34 | GET | `/api/staff/copy-audit` | **admin** | Audit lintas eksemplar |

---

## 3. Spesifikasi Detail

### 3.1 `GET /api/staff/book-copies`

Query:

| Param | Tipe | Default | Keterangan |
|---|---|---|---|
| `book_id` | int | — | Filter judul |
| `circulation_status` | string | — | `available,reserved,on_loan,maintenance,lost,retired` (boleh CSV) |
| `condition` | string | — | CSV |
| `label_status` | string | — | CSV |
| `location_id` | int | — | |
| `search` | string | — | `copy_code`, `ulid`, judul buku |
| `needs_investigation` | bool | — | |
| `sort_by` | string | `copy_code` | `copy_code,created_at,last_inspected_at` |
| `sort_order` | string | `asc` | |
| `page` / `per_page` | int | 1 / 15 | |

Respons `data[]`:

```json
{
  "id": 12,
  "ulid": "01JCV3X8K9QW4M2N7P5R6T8YAB",
  "copy_code": "PIP-EX-0007-0003",
  "book_id": 7,
  "book": { "id": 7, "title": "Laskar Pelangi", "author": "Andrea Hirata", "isbn": "9789793062792" },
  "location": { "id": 3, "code": "A-01-03", "name": "Rak Fiksi Lantai 1" },
  "circulation_status": "available",
  "condition": "good",
  "label_status": "applied",
  "is_lendable": true,
  "reserved_until": null,
  "reserved_for": null,
  "acquired_at": "2024-03-01",
  "acquisition_source": "purchase",
  "replacement_price": 85000,
  "needs_investigation": false,
  "last_inspected_at": "2026-09-12T08:30:00Z",
  "active_borrowing": null,
  "created_at": "2024-03-01T02:10:00Z"
}
```

Catatan: `active_borrowing` diisi hanya untuk staff (nama peminjam + `due_date`). **Jangan** sertakan di endpoint publik.

### 3.2 `POST /api/staff/book-copies`

Request:

```json
{
  "book_id": 7,
  "quantity": 1,
  "condition": "good",
  "location_id": 3,
  "acquired_at": "2026-11-15",
  "acquisition_source": "purchase",
  "acquisition_price": 75000,
  "notes": "Hibah dari donatur"
}
```

Validasi: `book_id` required exists; `quantity` int 1..50; `condition` in enum; `location_id` nullable exists; `acquisition_source` in enum.

Respons `201`: array eksemplar yang dibuat + `generated_codes`.

### 3.3 `POST /api/staff/book-copies/bulk`

Sama dengan §3.2 dengan `quantity` 1..500. Dijalankan dalam satu transaksi. Bila satu `copy_code` gagal setelah 5 retry → seluruh batch rollback (`BATCH_PARTIAL_FAILURE`, 409).

### 3.4 `PUT /api/staff/book-copies/{id}/condition`

```json
{ "condition": "poor", "reason": "Sampul sobek ditemukan saat inspeksi", "photos": ["storage/copies/12/before.jpg"] }
```

Validasi:
- `condition` required in enum
- `reason` required, min 10 karakter
- Penurunan ≥ 2 tingkat → `photos` wajib min 1 (CD-02)

Efek: `book_copies.condition`, event `condition_changed`. Bila `damaged` → `circulation_status` menjadi `maintenance` (CD-03).

### 3.5 `PUT /api/staff/book-copies/{id}/location`

```json
{ "location_id": 5, "reason": "Relokasi rak fiksi" }
```

Efek: event `location_changed` dengan `metadata: {"from_location_id":3,"to_location_id":5}`.

### 3.6 `POST /api/staff/book-copies/{id}/retire`

**Admin only.**

```json
{ "reason": "Rusak berat, tidak ekonomis diperbaiki" }
```

Validasi: `reason` required min 10 karakter. Ditolak bila `circulation_status IN ('on_loan','reserved')` → `INVALID_TRANSITION` 409 (harus diselesaikan dulu).

Efek: `circulation_status = retired`, `retired_at`, `retired_reason`; `books.stock` dikurangi 1 via observer; event + audit log.

### 3.7 `POST /api/staff/book-copies/{id}/mark-lost`

**Admin only.**

```json
{ "reason": "Tidak ditemukan pada 2 sesi inspeksi berturut-turut", "confirmed_by_inspection_ids": [4, 7] }
```

Validasi: `reason` required; bila status `on_loan` → gunakan endpoint pengembalian dengan `outcome=lost` + denda, bukan endpoint ini.

### 3.8 `DELETE /api/staff/book-copies/{id}`

**Admin only.** Hanya diizinkan bila:
- `borrowings` count = 0 **dan**
- `book_copy_events` hanya berisi `created` (≤ 1) **dan**
- dibuat < 24 jam lalu

Selain itu → `409 COPY_HAS_HISTORY`, arahkan ke retire.

### 3.9 `GET /api/staff/scan/resolve`

Query: `?code=PIP-EX-0007-0003` atau `?payload=<urlencoded JSON>`.

Resolver menerima:

| Format | Contoh | Hasil |
|---|---|---|
| **Baru** | `PIP-EX-0007-0003` | `BookCopy` |
| **Baru (JSON)** | `{"t":"copy","c":"PIP-EX-0007-0003","v":1}` | `BookCopy` |
| **Lama (JSON)** | `{"type":"book","id":7,"isbn":"...","title":"..."}` | `Book` + daftar eksemplar `available` |
| **Lama (member)** | `{"type":"member","id":3,"member_id":"M-003"}` | `Member` |
| **URL** | `https://.../c/PIP-EX-0007-0003` | `BookCopy` |

Normalisasi input manual: uppercase, buang spasi & `-` untuk pencocokan, `O→0`, `I/L→1`.

Respons:

```json
{
  "resolved_type": "copy",
  "copy": { "...": "..." },
  "book": { "id": 7, "title": "Laskar Pelangi" },
  "warnings": ["legacy_qr_format"],
  "suggested_actions": ["checkout", "checkin", "view_history"]
}
```

### 3.10 `POST /api/staff/scan/checkout`

```json
{
  "member_id": 3,
  "copy_codes": ["PIP-EX-0007-0003", "PIP-EX-0009-0001"],
  "condition_out": "good",
  "notes": null,
  "override_reason": null
}
```

Validasi (semua dalam satu transaksi, lock urut `id ASC`):

1. member aktif & tidak terblokir denda
2. kuota `getMaxBooksAllowed()` tidak terlampaui oleh `count(copy_codes)`
3. tidak ada duplikat judul dengan pinjaman aktif (RULE-05)
4. setiap eksemplar `is_lendable` **atau** `reserved` untuk member ini
5. tidak ada `copy_code` duplikat dalam request

Respons `201`:

```json
{
  "loan_batch_id": "01JCV4A2B3C4D5E6F7G8H9J0KM",
  "borrowings": [ { "id": 91, "book_copy_id": 12, "copy_code": "PIP-EX-0007-0003", "due_date": "2026-11-29" } ],
  "member": { "id": 3, "name": "Budi" }
}
```

Error: `BATCH_PARTIAL_FAILURE` (409) dengan `errors.failed_index` dan `errors.reason`.

### 3.11 `POST /api/staff/scan/checkin`

```json
{
  "copy_code": "PIP-EX-0007-0003",
  "outcome": "returned",
  "condition_in": "fair",
  "inspection": {
    "cover": "lecet",
    "pages": "lengkap",
    "completeness": true,
    "damp": false
  },
  "photos": ["storage/copies/12/return-1.jpg"],
  "damage_fine_amount": null,
  "notes": null
}
```

Validasi:
- `outcome` ∈ `returned` | `lost`, default `returned`
- `condition_in` **wajib** bila `outcome = returned` (S-4); **harus `null`** bila `outcome = lost`
- `outcome = lost` → `borrowing.status = returned`, `book_copies.circulation_status = lost`, `fine_case` type `lost` otomatis (`replacement_price`). `condition_in` tidak diisi karena kehilangan bukan kondisi fisik (ADR-002).
- `inspection` wajib bila `outcome = returned`; disimpan ke `book_copy_events.metadata.inspection` pada event `returned` (tidak ada tabel terpisah)
- `photos` disimpan ke `book_copy_events.metadata.photos[]`; wajib bila `condition_in` lebih buruk ≥ 2 tingkat dari `condition_out`
- `damage_fine_amount` diisi hanya bila staff mengonfirmasi (BR-CIRC-07); tidak pernah dihitung otomatis

Respons `200`:

```json
{
  "borrowing": { "id": 91, "status": "returned", "return_date": "2026-11-15", "condition_in": "fair" },
  "copy": { "copy_code": "PIP-EX-0007-0003", "circulation_status": "available", "condition": "fair" },
  "fine": { "overdue": 0, "damage": 0, "total": 0 },
  "fine_case": null
}
```

Bila `outcome = lost`, `copy.circulation_status = "lost"` dan `fine_case` berisi denda penggantian.

### 3.12 Inspeksi

`POST /api/staff/inspections`

```json
{
  "name": "Stock Opname Q4 2026",
  "scope_type": "location",
  "scope_location_id": 3,
  "scheduled_date": "2026-11-20",
  "assigned_to": 2,
  "notes": null
}
```

`POST /api/staff/inspections/{id}/scan`

```json
{
  "copy_code": "PIP-EX-0007-0003",
  "result": "found",
  "condition_observed": "fair",
  "location_observed_id": 3,
  "photos": ["storage/copies/12/inspection-20261120-101500-a1b2c3.jpg"],
  "notes": null
}
```

Idempoten: `UNIQUE(session, copy)` → upsert. Scan ulang memperbarui baris yang sama (termasuk `photos` dan `updated_at`).

Validasi:
- `result = not_found` **hanya** untuk eksemplar `available`. Bila eksemplar `on_loan`, `reserved`, `maintenance`, `lost`, atau `retired` → `409 INVALID_INSPECTION_RESULT`; gunakan `result = skipped` atau biarkan sistem mengelompokkannya sebagai "tidak di rak (status lain)".
- `photos` opsional; disimpan di `copy_inspections.photos` (JSON array path relatif).
- `condition_observed` wajib bila `result ∈ (found, damaged)`.

`GET /api/staff/inspections/{id}` respons:

```json
{
  "id": 4, "code": "INS-2026-0004", "status": "in_progress",
  "progress": {
    "target_total": 120,
    "scanned": 87,
    "found": 84,
    "not_found": 3,
    "pending": 33
  },
  "by_status": {
    "on_loan": 12, "reserved": 2, "maintenance": 1, "available_not_scanned": 33
  }
}
```

`POST /api/staff/inspections/{id}/complete`

Bila `pending > 0` → status `completed_with_gaps` (bukan `completed`), dan daftar `not_inspected` disimpan. **Tidak** mengubah status eksemplar apa pun (E-20, BR-INSP-03).

### 3.13 Maintenance

`POST /api/staff/maintenance`

```json
{
  "book_copy_id": 12,
  "source": "return",
  "borrowing_id": 91,
  "severity": "moderate",
  "description": "Sampul belakang sobek 5 cm",
  "estimated_cost": 25000,
  "photo_before": "storage/copies/12/before.jpg"
}
```

Efek: eksemplar → `maintenance` (bila belum), event `maintenance_opened`.

`POST /api/staff/maintenance/{id}/close`

```json
{ "action": "repair_internal", "actual_cost": 20000, "photo_after": "...", "restore_to_available": true }
```

Bila `restore_to_available = true` → eksemplar → `available`. Bila `action = retire` → **admin only**.

### 3.14 Label

`GET /api/staff/labels/batch?book_id=7&copy_ids=12,13&size=8x5`

```json
{
  "size": "8x5",
  "page": { "format": "A4", "orientation": "portrait", "columns": 2, "rows": 5 },
  "labels": [
    {
      "copy_code": "PIP-EX-0007-0003",
      "book_title": "Laskar Pelangi",
      "author": "Andrea Hirata",
      "location_code": "A-01-03",
      "call_number": "813 HIR l",
      "qr_payload": "PIP-EX-0007-0003"
    }
  ]
}
```

`POST /api/staff/labels/reprint`

```json
{ "copy_ids": [12, 13], "reason": "stiker rusak" }
```

Efek: `label_status` mengikuti matriks `14` §7.2 (`pending`/`damaged`/`printed` → `printed`; `applied` **tetap** `applied`), event `label_reprinted`. **Tidak** membuat kode baru (BR-LABEL-02).

---

## 4. Endpoint Lama yang Diubah (aditif)

### 4.1 `GET /api/books` dan `GET /api/books/{id}`

Tambah field:

```json
{
  "stock": 5,
  "borrowed_count": 2,
  "available_stock": 3,
  "total_copies": 5,
  "available_copies": 3,
  "copies_summary": {
    "available": 3, "on_loan": 2, "reserved": 0,
    "maintenance": 0, "lost": 0, "retired": 0
  }
}
```

`stock`, `borrowed_count`, `available_stock` **tetap ada** dengan nama field yang sama → mobile & web lama tidak pecah. Semantiknya: `stock` = kolom cache (`06` §5), `borrowed_count` = `COUNT(circulation_status IN ('on_loan','reserved'))`, `available_stock` = `COUNT(circulation_status = 'available')`. Ketiganya dihitung dari `book_copies`, jadi `available_stock ≠ stock - borrowed_count` ketika ada eksemplar `maintenance`/`lost`/`pending_label`. Itu disengaja.

### 4.2 `POST /api/books` dan `PUT /api/books/{id}`

- `isbn` → `nullable|string|max:20` (tidak lagi `required|unique`)
- `stock` → **diabaikan** bila `book_copy_enabled = true`; bila dikirim, hanya dipakai sebagai `quantity` awal untuk membuat eksemplar
- Tambah `edition`, `internal_ref`

### 4.3 `GET /api/books/{id}/qr-code`

Tambah query opsional `?copy_id=12`:
- tanpa `copy_id` → payload lama (backward-compatible)
- dengan `copy_id` → payload eksemplar

### 4.4 `POST /api/borrowings`

- `book_id` tetap diterima (kompatibel)
- tambah `book_copy_id` opsional
- bila `book_copy_id` tidak dikirim → service memilih eksemplar `available` deterministik (urut `copy_code`)
- pemilihan berjalan **di dalam transaksi** dengan `lockForUpdate` pada baris `book_copies`; eksemplar langsung menjadi `reserved` + `reserved_until` (BL-01). Tanpa ini dua request bersamaan bisa memilih eksemplar yang sama.

### 4.5 `POST /api/borrowings/{id}/return`

- `book_condition` tetap diterima. `good|fair|poor|damaged` dipetakan ke `condition_in`; `lost` dipetakan ke `outcome=lost` (bukan `condition_in`)
- tambah `outcome`, `inspection` opsional & `photos`
- `decrement('stock')` dihapus

### 4.6 `POST /api/borrowings/scan-borrow` dan `scan-return`

- `qr_data` kini melalui `QrResolverService`
- tetap menerima payload lama
- `scan-return` **wajib** mencocokkan `member_id` (memperbaiki C-12)

### 4.7 `GET /api/mobile/catalog/{id}`

Tambah `available_copies` dan `copies_summary`. **Tidak** mengekspos `copy_code`, `location`, atau histori.

---

## 5. Endpoint Mobile Baru

| Method | Path | Fungsi |
|---|---|---|
| GET | `/api/mobile/catalog/{id}/availability` | Jumlah tersedia (tanpa detail eksemplar) |

```json
{ "book_id": 7, "total_copies": 5, "available_copies": 3, "is_available": true }
```

Tidak ada endpoint mobile yang mengembalikan `copy_code` — member tidak perlu tahu identitas unit.

---

## 6. Matriks Error

| Kode | HTTP | Muncul di |
|---|---|---|
| `COPY_NOT_FOUND` | 404 | resolve, checkin, inspection scan |
| `COPY_NOT_AVAILABLE` | 409 | checkout, reserve |
| `COPY_ALREADY_ON_LOAN` | 409 | checkout (alias spesifik dari `COPY_NOT_AVAILABLE`) |
| `COPY_RESERVED_FOR_OTHER_MEMBER` | 409 | checkout |
| `COPY_LABEL_NOT_APPLIED` | 409 | checkout |
| `COPY_TERMINAL` | 409 | semua transisi |
| `COPY_HAS_HISTORY` | 409 | delete |
| `INVALID_TRANSITION` | 409 | semua transisi |
| `INVALID_INSPECTION_RESULT` | 409 | inspection scan (`not_found` pada eksemplar tidak `available`) |
| `CONDITION_REQUIRED` | 422 | checkin |
| `REASON_REQUIRED` | 422 | retire, mark-lost, condition, location |
| `PHOTOS_REQUIRED` | 422 | condition (turun ≥2), checkin |
| `MEMBER_LIMIT_REACHED` | 422 | checkout |
| `MEMBER_HAS_FINES` | 403 | checkout |
| `DUPLICATE_TITLE` | 409 | checkout, mobile request |
| `BATCH_PARTIAL_FAILURE` | 409 | bulk, checkout multi |
| `INSPECTION_NOT_IN_PROGRESS` | 409 | inspection scan/complete |
| `INSPECTION_ALREADY_COMPLETED` | 409 | inspection scan |
| `MAINTENANCE_INVALID_STATE` | 409 | maintenance update/close |
| `ADMIN_ONLY` | 403 | semua endpoint `admin-only` |
| `LOCK_TIMEOUT` | 503 | semua transaksi (retry setelah `Retry-After`) |
| `FEATURE_DISABLED` | 503 | semua endpoint baru bila flag off |

> Tabel ini adalah **katalog kanonik**. `09` §7.1 dan `18` §3 merujuk ke sini; jangan menambah kode baru di dokumen lain tanpa menambahkannya di sini.

---

## 7. Rate Limiting

| Grup | Limit | Alasan |
|---|---|---|
| `staff/scan/*` | 120/menit per user | Scan cepat, tapi cegah loop |
| `staff/book-copies/bulk` | 10/menit | Berat |
| `staff/labels/*` | 30/menit | |
| `mobile/catalog/*/availability` | 60/menit | |

Implementasi: `RateLimiter::for()` di `AppServiceProvider` (sudah ada file-nya).

---

## 8. Kompatibilitas Klien

| Klien | Dampak |
|---|---|
| Mobile versi lama | Tidak terpengaruh — `stock`/`available_stock` tetap ada |
| Mobile versi baru | Bisa memakai `available_copies`; tidak butuh endpoint eksemplar |
| Web lama | Tidak terpengaruh |
| Web baru | Memakai endpoint `staff/*` baru |

Tidak ada endpoint yang dihapus. Tidak ada perubahan nama field. Satu-satunya perubahan perilaku: `isbn` tidak lagi wajib.
