# 04 — Laravel Backend Implementation Design
## Book Copy Management — PinjamIn Perpus

> Basis: pola yang **sudah ada** di repo — Controller tipis + Service, `ApiResponse` trait, `EnsurePermission` middleware, `DB::transaction`, `AuditLogger`.
> Tidak ada `app/Http/Resources` dan `app/Policies` di repo; blueprint **tidak** memaksakan keduanya. Otorisasi tetap RBAC middleware + pengecekan domain di service.

---

## 1. Arsitektur & Pembagian Tanggung Jawab

| Lapisan | Tanggung jawab | Contoh |
|---|---|---|
| Route | grouping `auth:sanctum` + `staff-only` + `permission:*` | `routes/api.php` |
| Controller | validasi request, panggil service, bungkus respons | `CopyController`, `CopyLabelController` |
| Form Request | validasi kompleks (bulk, checkin, inspect) | `StoreBulkCopiesRequest`, `CheckinRequest` |
| Service | aturan bisnis, transaksi, lock, event | `CopyRegistrationService`, `CopyStatusService`, `CopyCheckoutService` |
| Model | relasi, scope baca, accessor | `BookCopy`, `BookCopyEvent` |
| Enum | konstanta status/kondisi/event | `CopyStatus`, `CopyCondition`, `LabelStatus`, `CopyEventType` |
| Job / Command | pekerjaan berkala | pembersihan permintaan kedaluwarsa, deteksi hilang |
| Notification | pesan ke anggota | ketersediaan buku & status permintaan |

**Aturan BE-01.** Controller **tidak** menulis `circulation_status`, `condition`, atau `books.stock` secara langsung.
**Aturan BE-02.** Service mengembalikan model/array; controller memformat. Tidak ada `response()` di service.
**Aturan BE-03.** Setiap service publik yang memutasi data menerima `?User $actor` untuk audit.

---

## 2. Struktur File Backend (baru / diubah)

```
backend-laravel/app/
├── Enums/
│   ├── CopyStatus.php                    (baru)
│   ├── CopyCondition.php                 (baru)
│   ├── LabelStatus.php                   (baru)
│   ├── CopyEventType.php                 (baru)
│   ├── MaintenanceStatus.php             (baru)
│   ├── InspectionResult.php              (baru)
│   └── ReturnOutcome.php                 (baru)
├── Models/
│   ├── BookCopy.php                      (baru)
│   ├── BookCopyEvent.php                 (baru)
│   ├── Location.php                      (baru)
│   ├── InspectionSession.php             (baru)
│   ├── CopyInspection.php                (baru)
│   ├── CopyMaintenance.php               (baru)
│   ├── Book.php                          (ubah: copies(), available_stock)
│   ├── Borrowing.php                     (ubah: bookCopy(), batch scope, outcome)
│   └── FineCase.php                      (ubah: bookCopy())
├── Services/Circulation/
│   ├── CopyCodeGenerator.php             (baru)
│   ├── CopyRegistrationService.php       (baru)
│   ├── CopyStatusService.php             (baru)
│   ├── CopyHistoryWriter.php             (baru)
│   ├── CopyQueryService.php              (baru)
│   ├── CopyQrResolver.php                (baru)
│   ├── CopyCheckoutService.php           (baru)
│   ├── CopyCheckinService.php            (baru)
│   └── LoanService.php                   (ubah: book_copy_id, batch, outcome)
├── Services/Collection/
│   ├── InspectionService.php             (baru)
│   ├── MaintenanceService.php            (baru)
│   ├── LabelService.php                  (baru)
│   └── ReconciliationService.php         (baru)
├── Http/Controllers/Api/
│   ├── BookCopyController.php            (baru)
│   ├── CopyLabelController.php           (baru)
│   ├── CopyInspectionController.php      (baru)
│   ├── CopyMaintenanceController.php     (baru)
│   ├── LocationController.php            (baru)
│   └── BorrowingController.php           (ubah: checkout/checkin/scan)
│   └── Mobile/CatalogController.php      (ubah: eligibility, copies_availability)
│   └── Mobile/BorrowingController.php    (ubah: request +copy_code, cancel, riwayat)
├── Http/Requests/
│   ├── StoreCopyRequest.php              (baru)
│   ├── StoreBulkCopiesRequest.php        (baru)
│   ├── UpdateCopyRequest.php             (baru)
│   ├── ChangeCopyConditionRequest.php    (baru)
│   ├── CheckoutRequest.php               (baru)
│   ├── CheckinRequest.php                (baru)
│   ├── ScanRequest.php                   (baru)
│   ├── StartInspectionRequest.php        (baru)
│   ├── ScanInspectionRequest.php         (baru)
│   ├── CompleteInspectionRequest.php     (baru)
│   └── StoreMaintenanceRequest.php       (baru)
├── Observers/BookCopyObserver.php        (baru)
├── Console/Commands/
│   ├── BackfillBookCopies.php            (baru)
│   ├── ReconcileBookCopies.php           (baru)
│   ├── CancelStaleBorrowRequests.php     (baru)
│   └── DetectMissingCopies.php           (baru)
└── database/
    ├── migrations/ (8 file baru, lihat 03 §5)
    ├── factories/BookCopyFactory.php, LocationFactory.php
    └── seeders/LocationSeeder.php, CopyPermissionSeeder.php
```

---

## 3. Enum (kontrak nilai)

```php
enum CopyStatus: string {
    case PENDING_LABEL = 'pending_label';
    case AVAILABLE     = 'available';
    case ON_LOAN       = 'on_loan';
    case MAINTENANCE   = 'maintenance';
    case LOST          = 'lost';
    case RETIRED       = 'retired';

    public function isLoanable(): bool { return $this === self::AVAILABLE; }
    public function isTerminal(): bool { return $this === self::RETIRED; }
    public static function values(): array { /* ... */ }
}

enum CopyCondition: string {
    case EXCELLENT = 'excellent'; case GOOD = 'good'; case FAIR = 'fair';
    case POOR = 'poor'; case DAMAGED = 'damaged';
    public function isLoanable(): bool { return in_array($this, [self::EXCELLENT, self::GOOD, self::FAIR], true); }
}

enum LabelStatus: string { case PENDING='pending'; case PRINTED='printed'; case APPLIED='applied'; case DAMAGED='damaged'; }

enum ReturnOutcome: string { case RETURNED_GOOD='returned_good'; case RETURNED_DAMAGED='returned_damaged'; case LOST='lost'; }

enum InspectionResult: string { case FOUND='found'; case NOT_FOUND='not_found'; case SKIPPED='skipped'; case DAMAGED='damaged'; }

enum MaintenanceStatus: string {
    case REPORTED='reported'; case ASSESSED='assessed'; case IN_PROGRESS='in_progress';
    case COMPLETED='completed'; case UNREPAIRABLE='unrepairable'; case CANCELLED='cancelled';
    public function isOpen(): bool { return in_array($this, [self::REPORTED,self::ASSESSED,self::IN_PROGRESS], true); }
}
```

**Aturan EN-01.** Enum PHP adalah sumber validasi; Form Request memakai `Rule::enum()`.
**Aturan EN-02.** Jangan mengubah nilai string yang sudah dipakai di DB. Penambahan nilai baru = migration + update enum + UI badge + test.

---

## 4. Service: Tanggung Jawab dan Batas

| Service | Tanggung jawab | Tidak boleh |
|---|---|---|
| `CopyCodeGenerator` | buat `ulid`, `copy_seq` (lock), `copy_code` | menyimpan model |
| `CopyRegistrationService` | registrasi single/bulk, event `registered`, update cache | check-in/out |
| `CopyStatusService` | satu-satunya penulis `circulation_status`, validasi transisi T-01..T-17 | akses HTTP |
| `CopyHistoryWriter` | tulis `book_copy_events` (satu pintu) | mengubah status |
| `CopyQueryService` | daftar/detail/filter, agregat ketersediaan | mutasi |
| `CopyQrResolver` | resolusi 3 format QR + normalisasi manual | memberi otorisasi |
| `CopyCheckoutService` | batch checkout, alokasi eksemplar, idempotency | hitung denda |
| `CopyCheckinService` | return + outcome + kondisi + trigger denda + status unit | bayar denda |
| `InspectionService` | sesi, scan, penyelesaian, flag investigasi | mengubah status unit |
| `MaintenanceService` | kasus, transisi, biaya, penyelesaian | retire langsung (delegasi ke StatusService) |
| `LabelService` | payload label, tandai tercetak/terverifikasi | render PDF server (fase 2) |
| `ReconciliationService` | bandingkan stok vs salinan, terapkan koreksi | menebak jumlah salinan |
| `AuditLogger` (existing) | `transaction_audit_logs` | — |

### 4.1 Peta ketergantungan

```
Controller → CopyRegistrationService → CopyCodeGenerator
                                    └→ CopyHistoryWriter → AuditLogger
Controller → CopyStatusService → CopyHistoryWriter
                              └→ CopyMaintenanceService (bila maintenance)
LoanService → CopyStatusService (checkout/checkin)
           → FineManagementService (existing)
           → CopyHistoryWriter
```

**Aturan BE-04.** Tidak ada siklus dependensi. `CopyStatusService` tidak memanggil `LoanService`.

---

## 5. Business Logic per Proses

Format: input · validasi · prasyarat · aturan · transaksi · DB · output · error · event · audit.

### 5.1 Registrasi single

| Aspek | Isi |
|---|---|
| Input | `book_id`, `quantity=1`, `location_id?`, `condition?`, `acquired_at?`, `acquisition_source?`, `notes?` |
| Validasi | exists book/location aktif; quantity 1..100; condition enum |
| Prasyarat | user `copies.create`; buku ada |
| Aturan | R-ID01..05, `pending_label`, `label_status=pending` |
| Transaksi | lock `books` row → hitung `copy_seq` → insert N → event → update cache |
| DB | `book_copies` +N, `book_copy_events` +N, `books.stock` recalc |
| Output | `{copies:[...], generated_codes:[...]}` 201 |
| Error | 404 `BOOK_NOT_FOUND`, 409 `COPY_SEQ_EXHAUSTED`, 422 validasi |
| Event | `registered` per unit |
| Audit | `copy.registered` (batch) |

### 5.2 Registrasi bulk

Sama, dengan `quantity` 2..100. **All-or-nothing**: bila satu kode gagal, tidak ada yang tersimpan (`BATCH_PARTIAL_FAILURE`).

### 5.3 Edit eksemplar (whitelist)

| Aspek | Isi |
|---|---|
| Field yang boleh diubah | `location_id`, `notes`, `acquired_at`, `acquisition_source`, `acquisition_price`, `replacement_price` |
| Field terlarang | `copy_code`, `ulid`, `book_id`, `copy_seq`, `circulation_status`, `condition` (lewat endpoint sendiri) |
| Aturan | ADR-014; setiap perubahan menulis event `updated` dengan `changed` |
| Output | `BookCopy` 200 |
| Error | 422 `IMMUTABLE_FIELD` bila field terlarang dikirim (bukan diabaikan diam-diam) |

### 5.4 Ubah kondisi

| Aspek | Isi |
|---|---|
| Input | `condition`, `reason?`, `photos[]?` |
| Validasi | enum; `reason` wajib bila menurunkan kondisi minimal 5 char; foto ≤ 3 × 2 MB |
| Aturan | CD-01..CD-06 |
| DB | update `condition`, event `condition_changed` |
| Error | 409 `COPY_RETIRED`, 422 `CONDITION_REASON_REQUIRED` |
| Efek | tidak mengubah status; UI menawarkan maintenance |

### 5.5 Transisi status (generic endpoint)

`POST /api/copies/{copy}/transition` body `{action, reason?, location_id?, member_id?}`.

| `action` | Transisi | Permission |
|---|---|---|
| `verify_label` | pending_label → available | `copies.update` |
| `send_to_maintenance` | available/pending_label → maintenance | `copies.status.update` |
| `report_lost` | available/pending_label → lost | `copies.lost.report` |
| `resolve_found` | lost → available | `copies.lost.resolve` |
| `retire` | available/lost/maintenance/pending_label → retired | `copies.retire` (admin + `book_manager`) — alasan ≥30 char + notifikasi admin |
| `manual_correction` | any → any (admin) | `copies.override` |

**Aturan BE-05.** `action` divalidasi terhadap matriks T-01..T-17; transisi tidak sah → 409 `INVALID_TRANSITION` dengan `{from,to,allowed[]}`.
**Aturan BE-06.** `retire` dan `manual_correction` wajib `reason` ≥ 10 karakter + menulis `transaction_audit_logs`.

### 5.6 Resolusi QR

```
resolve(raw, mode, actor):
  1. normalize: trim, uppercase, strip spaces
  2. if matches ^PIP-EX-\d{4,6}-\d{4}$       -> lookup copy_code
  3. if contains '{' -> json_decode; if type=book|copy -> lookup (legacy)
  4. if matches ^[\d-]{10,17}$              -> lookup books.isbn (legacy)
  5. if numeric                             -> lookup books.id (legacy)
  return {type: 'copy'|'book'|'unknown', copy?, book?, context}
```

**Aturan QR-01.** QR bukan autentikasi. Setiap endpoint setelah resolve **wajib** memeriksa permission & state.
**Aturan QR-02.** Payload QR tidak memuat token, password, status, atau data pribadi.
**Aturan QR-03.** Resolver tidak membocorkan data anggota. Untuk mode anggota, respons hanya `copy_code`, judul, status ketersediaan ringkas.
**Aturan QR-04.** Rate limit scan: 120/menit/staff, 60/menit/anggota; kode tak dikenal 30/menit.

### 5.7 Checkout (batch)

| Aspek | Isi |
|---|---|
| Input | `member_id`, `items[{book_id, copy_code?}]` **atau** `{member_id, copy_codes[]}`, `hand_over` bool, `condition_on_loan?`, `notes?`, `Idempotency-Key` header |
| Validasi | member aktif; items 1..10; copy_code unik dalam request; setiap copy milik `book_id` yang dikirim |
| Prasyarat | permission `borrowings.create`; `borrowings.approve` untuk auto-confirm |
| Aturan | BL-01..BL-07, BL-12, BL-13, TX-02 |
| Transaksi | lock member → lock books (urut) → pilih/lock copies → validasi kuota & denda → insert borrowings → update copies → events → cache |
| Output | `{loan_batch_id, borrowings:[...], summary:{due_date, total_items}}` 201 |
| Error | 409 `COPY_ALREADY_ON_LOAN` / `IDEMPOTENCY_MISMATCH`, 422 `BATCH_PARTIAL_INVALID` / `MEMBER_LIMIT_REACHED` / `COPY_NOT_LOANABLE` / `MEMBER_HAS_FINES`, 404 `COPY_NOT_FOUND` |
| Event | `loaned` per unit |
| Audit | `borrowing.batch_created` |

**Aturan BE-07.** Bila `copy_code` tidak dikirim, service memilih otomatis (§03 §8.2) dan mengembalikan `copy_code` yang dipilih agar staf dapat menempelkan slip.
**Aturan BE-08.** Bila `hand_over=false`, transaksi dibuat `pending` dan tidak ada eksemplar yang dialokasikan. Eksemplar baru diikat saat staff mengonfirmasi (checkout).
**Aturan BE-08b.** **Tidak ada reservasi.** Permintaan anggota berstatus `pending` tidak mengubah `circulation_status` dan tidak mengunci stok; `active_copy_id` tetap `NULL` sampai konfirmasi.

### 5.8 Check-in (return)

| Aspek | Isi |
|---|---|
| Input | `copy_code` **atau** `borrowing_id`, `outcome`, `condition`, `notes?`, `photos[]?` |
| Validasi | outcome enum; kondisi enum; foto wajib bila `returned_damaged`/`lost`? (keputusan: opsional tetapi disarankan; lihat GAP-12) |
| Prasyarat | ownership transaksi = anggota yang meminjam; transaksi `active/overdue/waiting_return` |
| Aturan | BL-07..BL-10, ADR-011 |
| Transaksi | lock borrowing → lock copy → update borrowings (`returned`, `outcome`, `return_date`, `received_by`) → `FineManagementService::generateFromReturn` → update copy status → event |
| Output | `{borrowing, fine_case, fine_total, copy_status}` 200 |
| Error | 409 `COPY_NOT_ON_LOAN` / `DOUBLE_RETURN`, 422 `RETURN_CONDITION_REQUIRED` |
| Efek status | `returned_good` → `available`; `returned_damaged` → `maintenance` + kasus; `lost` → `lost` |

**Aturan BE-09.** Bila `copy_code` tidak diketahui (transaksi lama tanpa copy), check-in tetap berjalan dan **tidak** mengubah eksemplar apa pun.
**Aturan BE-09b.** Foto **wajib** (minimal 1) bila `outcome=returned_damaged` atau kondisi hasil `poor`/`damaged`; foto diambil **staff**, bukan anggota (ADR-020). Tanpa foto → `EVIDENCE_PHOTO_REQUIRED` (422).
**Aturan BE-10.** Denda tidak pernah dihitung di frontend; angka final dari backend.

### 5.9 Perpanjangan

`POST /borrowings/{id}/extend` → memakai `LoanService::extendLoan` yang sudah ada + event `loan_extended`. Tidak ada perubahan status unit.

### 5.10 Inspeksi

| Aksi | Aturan |
|---|---|
| Buat sesi | scope `all/category/location/custom`; `code` otomatis `INS-YYYY-NNNN` |
| Mulai | status `scheduled → in_progress`, `started_at` |
| Scan | resolve kode; unit harus dalam scope; `upsert` pada `(session, copy)`; hasil `found` default; opsi `damaged` mengubah `condition` **hanya jika** staf mengisi form kondisi (bukan otomatis) |
| Selesai | hitung `found/not_found/skipped/damaged`; `completed` atau `completed_with_gaps`; update `last_inspected_at`; jalankan deteksi 2 sesi |
| Error | 409 `SESSION_ALREADY_COMPLETED`, 422 `COPY_OUT_OF_SCOPE` |

**Aturan BE-11.** Inspeksi **tidak** mengubah `circulation_status`. Unit `on_loan` yang tidak discan tidak dianggap hilang (dikecualikan dari perhitungan).

### 5.11 Pemeliharaan

| Transisi | Syarat |
|---|---|
| `reported → assessed` | minimal `severity` + `description` |
| `assessed → in_progress` | `action` dipilih, `pic_user_id` |
| `in_progress → completed` | `completed_at`, hasil pemeriksaan akhir, `layak` boolean |
| `→ unrepairable` | wajib arahkan ke retire (satu transaksi) |
| `→ cancelled` | alasan |

**Aturan BE-12.** Kasus terbuka memblokir checkout (unit sudah `maintenance`), bukan lewat pengecekan terpisah.
**Aturan BE-13.** `MaintenanceService::complete(layak=true)` memanggil `CopyStatusService::transition(maintenance→available)`; `layak=false` → tetap `maintenance` atau `retired` bila `action=retire`.

### 5.12 Rekonsiliasi

`GET /copies/reconciliation` (admin) → daftar drift. `POST /copies/reconciliation/apply` dengan `{book_id, action:'sync_cache'|'register_missing', reason}`.
**Aturan BE-14.** `sync_cache` hanya mengubah `books.stock`; tidak pernah menghapus `book_copies`.
**Aturan BE-15.** `register_missing` membuat unit `pending_label` — bukan langsung `available`.

### 5.13 Alokasi Eksemplar saat Konfirmasi (tanpa reservasi)

| Aspek | Isi |
|---|---|
| Input | `borrowing_id` (permintaan anggota) atau `member_id` + `copy_code` (staff checkout) |
| Prasyarat | `borrowings.approve`; member aktif; eksemplar `available` dan kondisi layak |
| Aturan | staff memilih eksemplar saat serah terima; preferensi anggota (`requested_copy_code`) hanya saran; **tidak ada status `reserved` dan tidak ada `reserved_until`** |
| Transaksi | lock borrowing → lock copy → validasi kuota/denda/kondisi → set `book_copy_id` + status `active` → `on_loan` → event `loaned` |
| Bila preferensi tidak tersedia | staff memilih eksemplar lain (kode berbeda) atau menolak permintaan; tidak ada antrean otomatis |
| Error | `COPY_NOT_AVAILABLE` (422), `COPY_NOT_LOANABLE` (422), `BORROWING_NOT_PENDING` (409) |
| Batas anggota | maks 3 permintaan aktif; satu per judul; kuota membership tetap berlaku |
| Batasan | **tanpa waitlist dan tanpa reservasi** (ADR-009 revisi) |

### 5.14 Perpanjangan (tidak ada endpoint baru)

Perpanjangan **memakai endpoint yang sudah ada** (`POST /borrowings/{id}/extend`, `POST /extensions/{id}/approve`) melalui `LoanService::extendLoan`. Yang ditambahkan hanya event `loan_extended` pada `book_copy_events` di transaksi yang sama. Status eksemplar tidak berubah (tetap `on_loan`).

### 5.15 Permintaan Anggota (mobile)

| Aksi | Endpoint | Prasyarat | Efek |
|---|---|---|---|
| Cek kelayakan eksemplar | `POST /mobile/copies/eligibility` | member login | read-only; tidak mengubah data |
| Ajukan pinjam per eksemplar | `POST /mobile/borrowings/request` + `copy_code` | RQ-01..RQ-09 | `borrowings` `pending` + `requested_copy_code` (preferensi, **bukan** reservasi) |
| Ajukan pinjam per judul | `POST /mobile/borrowings/request` (tanpa `copy_code`) | RQ-01..RQ-09 | `borrowings` `pending`, copy tidak berubah |
| Batalkan permintaan | `POST /mobile/borrowings/{id}/cancel` | status `pending` + milik sendiri | `cancelled` + copy `available` |
| Ajukan kembali | `POST /mobile/borrowings/{id}/request-return` | status `active`/`overdue` + milik sendiri | `waiting_return` |
| Ajukan perpanjangan | `POST /mobile/borrowings/{id}/extend` | aturan existing | `extension_requests` pending |

**Aturan BE-16b.** Semua aksi mobile memakai `member_id` dari token (bukan input) dan menolak 403 bila `borrowing.member_id` berbeda.
**Aturan BE-16c.** Eligibility hanya mengembalikan data publik: `copy_code`, judul, penulis, cover, lokasi, `loanable` (boolean), `reason_code`, serta `can_request_borrow/return/extension` + `active_borrowing_id` milik sendiri.
**Aturan BE-16d.** Nama kondisi (`poor`/`damaged`) **tidak** dikirim ke anggota; cukup `loanable=false` + alasan "kondisi perlu perbaikan".
**Aturan BE-16e.** Rate limit permintaan: 10/menit/anggota; 30/menit untuk eligibility.

---

## 6. API Contract — Ringkasan

Base: `/api`. Envelope: `{success, message, data, pagination?}` (existing `ApiResponse`).
Auth: `auth:sanctum` + `staff-only` kecuali ditandai *mobile*.

### 6.1 Eksemplar

| Method | URL | Permission | Ringkas |
|---|---|---|---|
| GET | `/copies` | `copies.view` | daftar + filter |
| GET | `/copies/{copy}` | `copies.view` | detail + relasi |
| GET | `/copies/{copy}/history` | `copies.history.view` | timeline paginasi |
| GET | `/copies/{copy}/qr` | `copies.qr.view` | payload + SVG |
| POST | `/copies` | `copies.create` | registrasi 1 |
| POST | `/copies/bulk` | `copies.create` | registrasi N |
| PUT | `/copies/{copy}` | `copies.update` | edit whitelist |
| POST | `/copies/{copy}/condition` | `copies.condition.update` | ubah kondisi |
| POST | `/copies/{copy}/transition` | per aksi | transisi status |
| POST | `/copies/{copy}/report-lost` | `copies.lost.report` | hilang |
| POST | `/copies/{copy}/resolve-found` | `copies.lost.resolve` | ditemukan |
| POST | `/copies/{copy}/retire` | `copies.retire` | retire |
| POST | `/copies/lookup` | `copies.view` | resolusi 1 kode |
| POST | `/copies/lookup/batch` | `copies.view` | resolusi ≤ 50 kode |
| GET | `/copies/statistics` | `copies.view` | agregat dashboard |
| GET | `/copies/reconciliation` | `copies.reconcile` | drift |
| POST | `/copies/reconciliation/apply` | `copies.reconcile.apply` | koreksi |
| GET | `/books/{book}/copies` | `copies.view` | salinan per judul |
| GET | `/books/{book}/availability` | `books.view` | total/available |

### 6.2 Label

| Method | URL | Permission | Ringkas |
|---|---|---|---|
| GET | `/copies/labels` | `copies.label.print` | daftar kandidat cetak |
| POST | `/copies/labels/preview` | `copies.label.print` | payload label (≤ 50) |
| POST | `/copies/labels/mark-printed` | `copies.label.print` | tandai tercetak |
| POST | `/copies/{copy}/label/reprint` | `copies.label.print` | cetak ulang |

### 6.3 Sirkulasi

| Method | URL | Permission | Ringkas |
|---|---|---|---|
| POST | `/borrowings/checkout` | `borrowings.create` | batch checkout |
| POST | `/borrowings/{borrowing}/checkin` | `borrowings.return` | check-in |
| POST | `/borrowings/scan-borrow` | `borrowings.scan` | legacy, diperluas |
| POST | `/borrowings/scan-return` | `borrowings.scan` | legacy, **diperbaiki** |
| GET | `/borrowings/{borrowing}` | `borrowings.view` | + `copy_code` |
| GET | `/borrowings` | `borrowings.view` | + filter `copy_code` |

### 6.4 Inspeksi & pemeliharaan

| Method | URL | Permission |
|---|---|---|
| GET | `/inspection-sessions` | `copies.inspection.view` |
| POST | `/inspection-sessions` | `copies.inspection.manage` |
| GET | `/inspection-sessions/{session}` | `copies.inspection.view` |
| POST | `/inspection-sessions/{session}/start` | `copies.inspection.run` |
| POST | `/inspection-sessions/{session}/scan` | `copies.inspection.run` |
| POST | `/inspection-sessions/{session}/complete` | `copies.inspection.run` |
| GET | `/maintenance` | `copies.maintenance.view` |
| POST | `/maintenance` | `copies.maintenance.manage` |
| PUT | `/maintenance/{case}` | `copies.maintenance.manage` |
| POST | `/maintenance/{case}/complete` | `copies.maintenance.manage` |
| GET | `/locations` | `copies.view` | daftar lokasi aktif (filter & form) |
| POST/PUT | `/locations` | `copies.location.manage` | kelola master rak |

### 6.5 Mobile (anggota)

| Method | URL | Auth | Ringkas |
|---|---|---|---|
| GET | `/mobile/catalog/books/{book}` | publik | + `copies_availability` |
| POST | `/mobile/catalog/find-by-qr` | publik | resolusi copy → info publik |
| POST | `/mobile/copies/eligibility` | member | cek kelayakan 1 eksemplar (read-only) |
| POST | `/mobile/borrowings/request` | member | ajukan pinjam; `copy_code?` untuk eksemplar tertentu |
| POST | `/mobile/borrowings/{id}/cancel` | member | batalkan permintaan `pending` |
| POST | `/mobile/borrowings/{id}/request-return` | member | ajukan pengembalian (`waiting_return`) |
| POST | `/mobile/borrowings/{id}/extend` | member | ajukan perpanjangan |
| GET | `/mobile/borrowings` | member | + `copy_code` |
| GET | `/mobile/borrowings/{id}` | member | + `copy_code`, kondisi saat pinjam |

---

## 7. Detail Endpoint Kritis

### 7.1 `GET /api/copies`

**Query**

| Param | Tipe | Default | Catatan |
|---|---|---|---|
| `search` | string | — | `copy_code`, judul, ISBN (LIKE) |
| `book_id` | int | — | filter judul |
| `status` | csv enum | — | `available,on_loan,...` |
| `condition` | csv enum | — | |
| `location_id` | int | — | |
| `label_status` | csv | — | |
| `investigation` | bool | — | `needs_investigation` |
| `sort` | string | `copy_code` | `copy_code,created_at,last_inspected_at` |
| `direction` | asc/desc | asc | |
| `per_page` | int | 20 | maks 100 |
| `page` | int | 1 | |

**Respons 200**

```json
{
  "success": true, "message": "Success",
  "data": [{
    "id": 12, "ulid": "01JQ8Z3K...", "copy_code": "PIP-EX-0007-0003",
    "book": {"id": 7, "title": "Laskar Pelangi", "isbn": "978-602-8519-67-7", "cover": "..."},
    "location": {"id": 3, "code": "A-01-03", "name": "Rak Fiksi Lantai 1"},
    "circulation_status": "available", "condition": "good", "label_status": "applied",
    "needs_investigation": false, "last_inspected_at": "2026-11-01T09:00:00Z",
    "created_at": "2026-10-01T08:00:00Z"
  }],
  "pagination": {"current_page":1,"last_page":3,"per_page":20,"total":57,"from":1,"to":20}
}
```

**Error**: 401, 403, 422 (filter tidak valid).

### 7.2 `POST /api/copies/bulk`

**Request**

```json
{ "book_id": 7, "quantity": 5, "location_id": 3, "condition": "good",
  "acquired_at": "2026-11-20", "acquisition_source": "purchase", "notes": null }
```

**Validasi**: `quantity` 1..100, `book_id` exists, `location_id` exists && `is_active`, `condition` enum.

**Respons 201**

```json
{ "success": true, "message": "5 eksemplar berhasil didaftarkan",
  "data": { "generated_codes": ["PIP-EX-0007-0004","PIP-EX-0007-0005"],
            "copies": [ { "id": 13, "copy_code": "PIP-EX-0007-0004", "circulation_status": "pending_label" } ],
            "book": { "id": 7, "stock": 9 } } }
```

**Error**: 409 `COPY_SEQ_EXHAUSTED` (`"Batas 9999 eksemplar per judul tercapai"`), 422 validasi.

### 7.3 `POST /api/copies/lookup`

**Request** `{ "code": "pip-ex-0007-0003" }`
**Respons 200** (mode staff): `{type:"copy", copy:{...}, book:{...}, active_borrowing:{id,member_name,due_date}|null}`
**Error**: 404 `COPY_NOT_FOUND` (tanpa membocorkan apakah kode pernah ada), 429 `SCAN_RATE_LIMITED`.

### 7.4 `POST /api/borrowings/checkout`

**Headers**: `Idempotency-Key: <uuid>` (opsional tetapi disarankan).

**Request**

```json
{ "member_id": 12,
  "items": [ {"book_id": 7}, {"book_id": 9, "copy_code": "PIP-EX-0009-0002"} ],
  "hand_over": true, "condition_on_loan": "good", "notes": null }
```

**Validasi**: `items` 1..10; `copy_code` unik; `hand_over` boolean; `member_id` exists.

**Respons 201**

```json
{ "success": true, "message": "3 eksemplar berhasil dipinjamkan",
  "data": { "loan_batch_id": "01JQ9A...",
            "due_date": "2026-12-04",
            "borrowings": [ {"id": 91, "book_copy_id": 1, "copy_code": "PIP-EX-0007-0001",
                             "book_title": "Laskar Pelangi", "status": "active"} ] } }
```

**Error**

| Kode | HTTP | `message` | `errors` |
|---|---|---|---|
| `MEMBER_NOT_ACTIVE` | 422 | Anggota tidak aktif. | `{member_id:[...]}` |
| `MEMBER_HAS_FINES` | 422 | Anggota memiliki denda yang belum dibayar. | — |
| `MEMBER_LIMIT_REACHED` | 422 | Anggota telah mencapai batas maksimal peminjaman (N buku). | — |
| `COPY_ALREADY_ON_LOAN` | 409 | Eksemplar PIP-EX-0007-0003 sedang dipinjam. | `{items:[...]}` |
| `COPY_NOT_LOANABLE` | 422 | Eksemplar PIP-EX-0007-0003 tidak dapat dipinjam (kondisi poor). | — |
| `COPY_NOT_FOUND` | 404 | Eksemplar tidak ditemukan. | — |
| `BATCH_PARTIAL_FAILURE` | 422 | Satu eksemplar gagal diproses: ... Tidak ada yang tersimpan. | `{failed:[...]}` |
| `IDEMPOTENCY_MISMATCH` | 409 | Permintaan dengan kunci yang sama memiliki isi berbeda. | — |

### 7.5 `POST /api/borrowings/{borrowing}/checkin`

**Request**

```json
{ "outcome": "returned_damaged", "condition": "poor",
  "notes": "Sampul belakang lepas", "photos": ["copies/12/ret-01.jpg"] }
```

**Respons 200**

```json
{ "success": true, "message": "Pengembalian diproses",
  "data": { "borrowing": {"id": 91, "status": "returned", "outcome": "returned_damaged"},
            "copy": {"id": 1, "copy_code": "PIP-EX-0007-0001", "circulation_status": "maintenance"},
            "fine_case": {"id": 40, "outstanding_amount": 25000},
            "fine_total": 25000 } }
```

**Error**: 409 `DOUBLE_RETURN` (`"Eksemplar sudah dikembalikan pada 2026-11-20 10:11"`), 409 `COPY_NOT_ON_LOAN`, 422 `RETURN_CONDITION_REQUIRED`.

### 7.6 `POST /api/borrowings/scan-return` (perbaikan perilaku lama)

```
Sebelum: qr → book_id → ambil borrowing aktif PERTAMA untuk buku itu  ❌ ambigu
Sesudah: qr → copy_code (prioritas) → borrowing aktif untuk copy itu  ✅ deterministik
         fallback: qr judul/ISBN → bila tepat 1 borrowing aktif, proses; bila >1 → 409 AMBIGUOUS_SCAN
                   dengan daftar pilihan {borrowing_id, member_name, due_date, copy_code}
```

**Aturan BE-16.** Fallback ambigu **tidak** boleh memilih otomatis. Staf memilih dari daftar.

### 7.7 `POST /api/inspection-sessions/{session}/scan`

**Request** `{ "code": "PIP-EX-0007-0003", "result": "found", "condition": "fair", "location_id": 5, "notes": null }`

**Respons 200** `{ "data": { "result":"found", "progress": {"scanned": 120, "total": 400, "found":118, "not_found":2}, "duplicate": false } }`

**Idempotensi**: scan ulang unit yang sama → `duplicate: true`, update baris yang ada.

### 7.8 `POST /api/maintenance/{case}/complete`

**Request** `{ "layak": true, "condition": "good", "actual_cost": 15000, "action": "repair_internal", "notes": "..." }`

**Efek**: kasus `completed`; bila `layak` → unit `available` + status `good`; bila `!layak` → tetap `maintenance` dan ditawarkan retire.

### 7.9 `GET /api/mobile/catalog/books/{book}` (tambahan)

```json
{ "data": { "book": { "...": "...", "stock": 5, "available_stock": 2,
                      "copies_total": 5, "copies_available": 2, "copies_maintenance": 1 },
            "copies_availability": { "total": 5, "available": 2, "maintenance": 1,
                                     "by_location": [ {"code":"A-01-03","name":"Rak Fiksi","available":2} ] } } }
```

**Aturan API-01.** Hanya `total` dan `available` yang dikirim ke anggota. Tidak ada `copy_code` unit lain, tidak ada kondisi, tidak ada nama peminjam.
**Aturan API-02.** `stock` & `available_stock` lama **tetap dikirim** untuk kompatibilitas aplikasi terpasang.

### 7.10 `POST /api/mobile/copies/eligibility`

**Request** `{ "code": "PIP-EX-0007-0003" }`

**Respons 200**

```json
{ "success": true, "message": "Success", "data": {
  "copy": { "copy_code": "PIP-EX-0007-0003", "location": "A-01-03" },
  "book": { "id": 7, "title": "Laskar Pelangi", "author": "Andrea Hirata", "cover": "..." },
  "loanable": true,
  "reason_code": null,
  "reason_text": null,
  "can_request_borrow": true,
  "can_request_return": false,
  "can_request_extension": false,
  "active_borrowing_id": null,
  "quota_left": 2
} }
```

**Contoh tidak layak:** `{ "loanable": false, "reason_code": "ON_LOAN", "reason_text": "Sedang dipinjam" }`.
**Aturan:** tidak mengirim enum kondisi, tidak mengirim data anggota lain, tidak mengubah apa pun. 404 `COPY_NOT_FOUND`; 429 bila melebihi rate limit.

### 7.11 `POST /api/mobile/borrowings/request` (diperluas)

**Request** `{ "book_id": 7, "copy_code": "PIP-EX-0007-0003", "notes": null }`

| Field | Wajib | Aturan |
|---|---|---|
| `book_id` | ya | exists |
| `copy_code` | tidak | bila diisi: harus milik `book_id` dan layak; dicatat sebagai **preferensi**, tidak mengunci eksemplar |

**Respons 201** `{ "data": { "id": 120, "status": "pending", "requested_copy_code": "PIP-EX-0007-0003", "book_copy_id": null, "due_date": null } }`

**Error:** `REQUEST_LIMIT_REACHED` 422, `COPY_NOT_LOANABLE` 422, `MEMBER_HAS_FINES` 422, `ALREADY_REQUESTED_TITLE` 409.
**Aturan:** staff tetap harus mengonfirmasi; tidak ada `active` otomatis; **tidak ada reservasi** — eksemplar dipilih staff saat serah terima.

---

## 8. Validasi (Form Request)

| Request | Aturan kunci |
|---|---|
| `StoreCopyRequest` | `book_id required exists`, `location_id nullable exists:locations,id,is_active,1`, `condition Rule::enum`, `acquired_at date <= today` |
| `StoreBulkCopiesRequest` | `quantity required integer min:1 max:100`, sisanya seperti di atas |
| `UpdateCopyRequest` | hanya field whitelist; field terlarang → `prohibited` |
| `ChangeCopyConditionRequest` | `condition required Rule::enum`, `reason required_if menurunkan min:5 max:255`, `photos array max:3`, `photos.* image mimes:jpg,png max:2048` |
| `CheckoutRequest` | `member_id required exists:members,id`, `items required array min:1 max:10`, `items.*.book_id required exists:books,id`, `items.*.copy_code nullable regex` |
| `CheckinRequest` | `outcome required Rule::enum(ReturnOutcome)`, `condition required Rule::enum`, `photos.* image max:2048` |
| `ScanRequest` | `code required string max:64` |
| `StoreMaintenanceRequest` | `book_copy_id required exists`, `severity enum`, `description required min:5` |
| `CompleteInspectionRequest` | `notes nullable max:1000` |

**Aturan VAL-01.** Semua pesan error berbahasa Indonesia agar konsisten dengan UI.
**Aturan VAL-02.** Validasi bentuk (format kode) di Form Request; validasi state (status/kondisi) di service.

---

## 9. Authorization

| Lapis | Mekanisme |
|---|---|
| Route | `middleware('permission:copies.create')` |
| Service | cek tambahan yang tidak bisa diekspresikan permission (mis. transisi sah) |
| Mobile | `auth:sanctum` + cek `borrowing.member_id === user.member_id` |
| Admin-only | permission dengan `is_admin_only = true` (`copies.override`, `copies.inspection.manage`, `copies.reconcile`, `copies.reconcile.apply`) |
| Retire | `copies.retire` dimiliki `admin` + `book_manager`; wajib alasan ≥30 char, konfirmasi kode, notifikasi admin (D-03) |
| Mobile request | `member_id` dari token; kepemilikan transaksi diperiksa; maks 3 permintaan aktif; staff tetap mengonfirmasi |

**Aturan AUTH-01.** UI menyembunyikan tombol tanpa permission, **tetapi** backend tetap menolak (defense in depth).
**Aturan AUTH-02.** `EnsurePermission` sudah menolak akun non-aktif dan `must_change_password`; tidak perlu duplikasi.

---

## 10. Event, Listener, Job, Notification

| Nama | Jenis | Isi |
|---|---|---|
| `CopyStatusChanged` | Event | `bookCopyId, from, to, actorId`; listener menulis cache |
| `CopyMarkedLost` | Event | trigger notifikasi ke `book_manager` |
| `CopyReturned` | Event | trigger `NotificationEventType::BOOK_RETURNED` (sudah ada) |
| `CopyBecameAvailable` | Event | notifikasi `BOOK_AVAILABLE` ke anggota yang memfavoritkan (bukan reservasi) |
| `CancelStaleBorrowRequests` | Command (harian) | batalkan permintaan `pending` > 7 hari; stok tidak terpengaruh |
| `DetectMissingCopies` | Command (harian) | set `needs_investigation` untuk 2 sesi `not_found` |
| `SyncBookStockCache` | Command | rekalkulasi semua cache (manual/korektif) |
| `DispatchNotificationJob` | Job (existing) | dipakai ulang |

**Aturan EV-01.** Listener tidak boleh memutasi status eksemplar (hanya cache/notifikasi). Mutasi tetap di service.

---

## 11. Penanganan Error

### 11.1 Taksonomi kode

| Kode | HTTP | Arti |
|---|---|---|
| `COPY_NOT_FOUND` | 404 | kode/ID tidak ada |
| `COPY_RETIRED` | 409 | unit terminal |
| `COPY_ALREADY_ON_LOAN` | 409 | double-loan |
| `COPY_NOT_ON_LOAN` | 409 | check-in tanpa pinjaman |
| `COPY_NOT_LOANABLE` | 422 | kondisi/status tidak layak |
| `COPY_CODE_CONFLICT` | 409 | unique race |
| `COPY_SEQ_EXHAUSTED` | 409 | > 9999 salinan |
| `INVALID_TRANSITION` | 409 | transisi tidak sah |
| `IMMUTABLE_FIELD` | 422 | mencoba ubah identitas |
| `RETURN_CONDITION_REQUIRED` | 422 | outcome/kondisi kosong |
| `DOUBLE_RETURN` | 409 | sudah dikembalikan |
| `BATCH_PARTIAL_FAILURE` | 422 | satu item gagal, semua batal |
| `MEMBER_LIMIT_REACHED` / `MEMBER_HAS_FINES` / `MEMBER_NOT_ACTIVE` | 422 | aturan anggota |
| `REQUEST_LIMIT_REACHED` | 422 | lebih dari 3 permintaan aktif |

| `ALREADY_REQUESTED_TITLE` | 409 | sudah ada permintaan aktif untuk judul yang sama |
| `REQUEST_STALE` | 409 | permintaan melewati 7 hari dan dibatalkan otomatis |
| `NOT_YOUR_BORROWING` | 403 | transaksi milik anggota lain |
| `EVIDENCE_PHOTO_REQUIRED` | 422 | kerusakan tanpa foto staff |
| `LOST_DECLARATION_REQUIRED` | 422 | laporan hilang tanpa berita acara |
| `SESSION_ALREADY_COMPLETED` | 409 | inspeksi selesai |
| `COPY_OUT_OF_SCOPE` | 422 | unit di luar scope sesi |
| `MAINTENANCE_ALREADY_OPEN` | 409 | kasus ganda |
| `IDEMPOTENCY_MISMATCH` | 409 | key dipakai payload berbeda |
| `AMBIGUOUS_SCAN` | 409 | scan judul dengan >1 pinjaman aktif |
| `SCAN_RATE_LIMITED` | 429 | terlalu banyak scan |

### 11.2 Prinsip

1. Pesan error **spesifik dan actionable** (sebut `copy_code`).
2. `errors` berisi field-level untuk 422.
3. 403 tidak membocorkan keberadaan data.
4. Semua 500 dicatat ke log dengan `trace_id`; respons generik.
5. Tidak ada stack trace di produksi (`APP_DEBUG=false`).

---

## 12. Efisiensi Query

| Risiko | Mitigasi |
|---|---|
| N+1 daftar eksemplar | `with(['book:id,title,isbn,cover','location:id,code,name'])` |
| N+1 detail | satu query + `withCount` |
| `books.stock` compute mahal saat list katalog | subquery agregat ± 1 query; cache 60 detik bila perlu |
| Riwayat besar | paginasi 50, index `(book_copy_id, created_at)` |
| Statistik dashboard | satu query agregat `GROUP BY circulation_status` |
| Scan berulang | lookup by unique `copy_code` (single row) |
| Bulk registrasi 100 | insert chunk 100 + event insert chunk |

**Aturan Q-01.** `Book::scopeAvailable` tidak dipakai lagi untuk katalog baru; gunakan agregat `book_copies`.
**Aturan Q-02.** Semua endpoint list memakai paginasi server-side (bukan filter di frontend).

---

## 13. Checklist Backend

- [ ] 7 enum, 6 model, 9 service, 5 controller, 11 Form Request
- [ ] 8 migration + factory + seeder permission & lokasi
- [ ] ±36 endpoint staff baru + 4 endpoint diperluas + 4 endpoint mobile aditif
- [ ] 20 permission baru terdaftar & terpasang ke role
- [ ] Endpoint mobile: eligibility + request dengan `copy_code` + cancel
- [ ] Foto staff wajib untuk `returned_damaged`; berita acara untuk hilang
- [ ] Retire oleh `book_manager` memicu notifikasi admin + audit
- [ ] `LoanService` diperluas tanpa memutus perilaku lama
- [ ] Observer cache + 4 command
- [ ] Rate limit scan
- [ ] Test feature per endpoint (lihat `09`)
