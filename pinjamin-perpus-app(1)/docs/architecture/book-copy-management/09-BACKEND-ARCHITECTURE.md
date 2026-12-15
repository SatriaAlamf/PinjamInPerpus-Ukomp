# 09 — BACKEND ARCHITECTURE

Status: **DESIGN ONLY.**
Target: Laravel 12, PHP 8.2, MySQL 8. Tidak mengganti framework, auth, atau modul denda.

---

## 1. Lapisan

```
┌─────────────────────────────────────────────────────────────┐
│ HTTP Layer                                                   │
│  Controller  → validasi request, otorisasi, bentuk respons   │
│  FormRequest → aturan validasi (dipakai ulang)               │
│  Resource    → bentuk JSON (menjaga kontrak API)             │
├─────────────────────────────────────────────────────────────┤
│ Domain Layer                                                 │
│  Service     → aturan bisnis + transaksi + lock              │
│  Policy      → hak akses per entitas                         │
├─────────────────────────────────────────────────────────────┤
│ Persistence Layer                                            │
│  Model       → relasi, cast, scope                           │
│  Observer    → efek samping (cache stok, event)              │
│  Repository  → hanya bila query kompleks (opsional)          │
└─────────────────────────────────────────────────────────────┘
```

Aturan yang mengikat:

| # | Aturan |
|---|---|
| L-1 | Controller **tidak** berisi aturan bisnis. Pindah ke service. |
| L-2 | Semua transisi status eksemplar lewat `BookCopyService`. Tidak ada `$copy->update(['circulation_status'=>...])` di controller. |
| L-3 | Semua transaksi multi-tabel memakai `DB::transaction` di service, bukan di controller. |
| L-4 | Observer hanya untuk **efek turunan** (cache, event), bukan aturan utama. |
| L-5 | Controller tetap memakai `ApiResponse` trait yang sudah ada. |
| L-6 | Jangan mengubah bentuk respons endpoint lama. Tambah field, jangan hapus. |

---

## 2. Model Baru

### 2.1 `App\Models\BookCopy`

```php
class BookCopy extends Model
{
    protected $fillable = [
        'ulid', 'copy_code', 'book_id', 'location_id',
        'circulation_status', 'condition', 'label_status',
        'reserved_until', 'reserved_for_member_id',
        'acquired_at', 'acquisition_source', 'acquisition_price', 'replacement_price',
        'needs_investigation', 'investigation_opened_at',
        'lost_reported_at', 'retired_at', 'retired_reason',
        'last_inspected_at', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'reserved_until'        => 'datetime',
            'investigation_opened_at' => 'datetime',
            'lost_reported_at'      => 'datetime',
            'retired_at'            => 'datetime',
            'last_inspected_at'     => 'datetime',
            'acquired_at'           => 'date',
            'needs_investigation'   => 'boolean',
            'acquisition_price'     => 'integer',
            'replacement_price'     => 'integer',
        ];
    }
}
```

Relasi:

| Method | Tipe | Target |
|---|---|---|
| `book()` | belongsTo | `Book` |
| `location()` | belongsTo | `Location` |
| `reservedForMember()` | belongsTo | `Member`, `reserved_for_member_id` |
| `events()` | hasMany | `BookCopyEvent` (urut `created_at desc`) |
| `borrowings()` | hasMany | `Borrowing`, `book_copy_id` |
| `activeBorrowing()` | hasOne | `Borrowing` where status in aktif |
| `inspections()` | hasMany | `CopyInspection` |
| `maintenances()` | hasMany | `CopyMaintenance` |
| `creator()` | belongsTo | `User`, `created_by` |

Scope:

| Scope | Query |
|---|---|
| `scopeAvailable()` | `circulation_status = 'available'` |
| `scopeOnLoan()` | `circulation_status = 'on_loan'` |
| `scopeLendable()` | `circulation_status = 'available'` AND `label_status = 'applied'` |
| `scopeForBook($id)` | `book_id = $id` |
| `scopeNotRetired()` | `circulation_status != 'retired'` |
| `scopeNeedsInvestigation()` | `needs_investigation = true` |

Accessor:

| Accessor | Nilai |
|---|---|
| `getIsLendableAttribute()` | `circulation_status === 'available' && label_status === 'applied'` |
| `getIsTerminalAttribute()` | `circulation_status === 'retired'` |
| `getEffectiveReplacementPriceAttribute()` | `replacement_price ?? book->replacement_price ?? setting('fine_lost')` |

### 2.2 Model lain

| Model | Tabel | Catatan |
|---|---|---|
| `Location` | `locations` | `parent()`, `children()`, `copies()` |
| `BookCopyEvent` | `book_copy_events` | `$timestamps = false`, `created_at` diisi manual; **tidak** punya `updated_at` |
| `InspectionSession` | `inspection_sessions` | `inspections()`, `assignee()`, `creator()`, `scopeCategory()`, `scopeLocation()` |
| `CopyInspection` | `copy_inspections` | `session()`, `copy()`, `locationObserved()`, `inspector()` |
| `CopyMaintenance` | `copy_maintenance` | `copy()`, `inspection()`, `borrowing()`, `pic()`, `creator()` |
| `AuditLog` | `audit_logs` | `$timestamps = false`; static helper `AuditLog::record(...)` |

### 2.3 Enum PHP

| Enum | Nilai | Dipakai di |
|---|---|---|
| `App\Enums\CopyCirculationStatus` | `PendingLabel, Available, Reserved, OnLoan, Maintenance, Lost, Retired` | model, service, resource |
| `App\Enums\CopyCondition` | `Excellent, Good, Fair, Poor, Damaged` | model, service |
| `App\Enums\CopyLabelStatus` | `Pending, Printed, Applied, Damaged` | model |
| `App\Enums\BookCopyEventType` | 20 nilai dari `05-BOOK-COPY-LIFECYCLE.md` §7 | service |
| `App\Enums\InspectionResult` | `Found, NotFound, Skipped, Damaged` | service |
| `App\Enums\MaintenanceStatus` | `Reported, Assessed, InProgress, Completed, Unrepairable, Cancelled` | service |

Nilai enum disimpan sebagai string (lowercase) di DB, sesuai konvensi Laravel `enum` cast.

---

## 3. Service Baru

### 3.1 `BookCopyService` — inti

```php
class BookCopyService
{
    public function create(array $data, User $actor): BookCopy;
    public function generateCode(Book $book): string;
    public function reserve(BookCopy $copy, Member $member, int $hours = 24): BookCopy;
    public function releaseReservation(BookCopy $copy, string $reason, User $actor): BookCopy;
    public function checkout(BookCopy $copy, Borrowing $borrowing, User $actor): Borrowing;
    public function checkin(BookCopy $copy, array $inspection, string $outcome, User $actor): BookCopy;
    public function changeCondition(BookCopy $copy, string $condition, string $reason, User $actor): BookCopy;
    public function moveLocation(BookCopy $copy, ?int $locationId, string $reason, User $actor): BookCopy;
    public function markLost(BookCopy $copy, string $reason, User $actor): BookCopy;
    public function markFound(BookCopy $copy, string $reason, User $actor): BookCopy;
    public function retire(BookCopy $copy, string $reason, User $actor): BookCopy;
    public function markLabel(BookCopy $copy, string $labelStatus, User $actor): BookCopy;
}
```

Aturan internal yang **wajib** ada di service:

| # | Aturan |
|---|---|
| S-1 | Setiap method transisi memanggil `assertTransitionAllowed($from, $to)` |
| S-2 | Setiap method menulis `book_copy_events` dalam transaksi yang sama |
| S-3 | Method yang mengubah status memakai `lockForUpdate()` |
| S-4 | `checkin()` menolak bila `outcome = returned` dan `condition_in` kosong; menolak bila `outcome = lost` dan `condition_in` **terisi** (ADR-011) |
| S-5 | `retire()` menolak bila `reason` kosong |
| S-6 | `checkout()` menolak bila `label_status !== 'applied'` |
| S-7 | `reserve()` menolak bila `!isLendable()` |
| S-8 | Semua exception domain dilempar sebagai `BookCopyException` dengan kode mesin |
| S-9 | `QueryException` 1062 pada `uq_borrowings_active_copy` dipetakan ke `COPY_ALREADY_ON_LOAN` (ADR-012) |

Contoh kerangka transisi (pola yang dipakai berulang):

```php
public function checkout(BookCopy $copy, Borrowing $borrowing, User $actor): Borrowing
{
    return DB::transaction(function () use ($copy, $borrowing, $actor) {
        $locked = BookCopy::whereKey($copy->id)->lockForUpdate()->firstOrFail();

        $this->assertTransitionAllowed(
            $locked->circulation_status,
            CopyCirculationStatus::OnLoan->value
        );

        if ($locked->label_status !== CopyLabelStatus::Applied->value) {
            throw new BookCopyException('COPY_LABEL_NOT_APPLIED', 409);
        }

        if ($locked->circulation_status === 'reserved'
            && $locked->reserved_for_member_id !== $borrowing->member_id) {
            throw new BookCopyException('COPY_RESERVED_FOR_OTHER_MEMBER', 409);
        }

        $from = $locked->circulation_status;

        $locked->update([
            'circulation_status'    => 'on_loan',
            'reserved_until'        => null,
            'reserved_for_member_id'=> null,
        ]);

        $borrowing->update([
            'book_copy_id'  => $locked->id,
            'status'        => 'active',
            'condition_out' => $locked->condition,
        ]);

        $this->recordEvent($locked, BookCopyEventType::CheckedOut, $from, 'on_loan', $actor);

        return $borrowing->fresh(['book', 'member']);
    });
}
```

### 3.2 Service lain

| Service | Tanggung jawab |
|---|---|
| `CopyCodeGenerator` | Membuat `copy_code` unik + ULID, retry 5× |
| `QrResolverService` | Dekode payload QR lama **dan** baru, kembalikan entitas |
| `InspectionService` | Sesi inspeksi: mulai, scan, selesaikan, deteksi `not_found` berulang |
| `MaintenanceService` | Buka/tutup kasus perawatan, sinkron status eksemplar |
| `LabelPrintService` | Siapkan data batch cetak (belum PDF — lihat ADR-006) |
| `BookStockService` | Rekalkulasi cache `books.stock` |
| `AuditLogger` | Tulis `audit_logs` |

### 3.3 Interaksi dengan service lama

| Service lama | Perubahan |
|---|---|
| `FineManagementService` | `generateFromReturn()` menerima `condition_in` dan `book_copy_id` |
| `FineCalculatorService` | tidak berubah |
| `NotificationOrchestratorService` | tambah 4 event baru |
| `BorrowingObserver` | tetap; ditambah pemanggilan `BookStockService` bila perlu |

---

## 4. Controller Baru

| Controller | Prefix | Middleware |
|---|---|---|
| `BookCopyController` | `staff/book-copies` | `auth:sanctum`, `staff-only` |
| `LocationController` | `staff/locations` | `auth:sanctum`, `staff-only` |
| `InspectionController` | `staff/inspections` | `auth:sanctum`, `staff-only` |
| `MaintenanceController` | `staff/maintenance` | `auth:sanctum`, `staff-only` |
| `LabelPrintController` | `staff/labels` | `auth:sanctum`, `staff-only` |
| `ScanController` | `staff/scan` | `auth:sanctum`, `staff-only` |
| `CopyAuditController` | `staff/copy-audit` | `auth:sanctum`, `admin-only` (baru) |

Controller lama yang diubah (aditif):

| Controller | Perubahan |
|---|---|
| `BookController` | `index/show` mengembalikan `total_copies`, `available_copies`; `isbn` opsional; `qrCode()` menerima parameter `copy_id` |
| `BorrowingController` | `store/confirm/returnBook` memakai service; `scanBorrow/scanReturn` memakai `QrResolverService` |
| `Mobile\CatalogController` | `findByQr()` dual-format |
| `Mobile\BorrowingController` | `requestBorrow()` memilih eksemplar via service |

---

## 5. Otorisasi

### 5.1 Policy

| Policy | Method | Aturan |
|---|---|---|
| `BookCopyPolicy` | `viewAny`, `view` | staff |
| | `create`, `update` | staff |
| | `retire`, `markLost`, `markFound` | **admin** |
| | `changeCondition`, `moveLocation` | staff |
| `InspectionPolicy` | `create` | **admin** |
| | `execute`, `complete` | staff (yang ditugaskan atau staff mana pun) |
| | `cancel` | **admin** |
| `MaintenancePolicy` | `create`, `update` | staff |
| | `close`, `writeOff` | staff / admin |
| `LabelPrintPolicy` | `print`, `reprint` | staff |

### 5.2 Middleware baru

```
'admin-only' => \App\Http\Middleware\EnsureAdmin::class
```

Guard: `$user->role === 'admin'` (bukan `isAdmin()`). `tester` **tidak** otomatis lolos; bila perlu, tambahkan pengecualian eksplisit dengan `app()->environment('local')`.

Lihat `16-SECURITY-AND-ACCESS-CONTROL.md`.

---

## 6. Konkurensi & Transaksi

### 6.1 Pola wajib

```php
DB::transaction(function () {
    $row = Model::whereKey($id)->lockForUpdate()->firstOrFail();
    // validasi status
    // update
    // tulis event
});
```

### 6.2 Matriks operasi

| Operasi | Transaksi | Lock | Tabel terkunci |
|---|---|---|---|
| Reservasi eksemplar | ya | `book_copies` | 1 baris |
| Konfirmasi pinjam | ya | `book_copies` + `borrowings` | 1–2 baris |
| Pengembalian | ya | `book_copies` + `borrowings` | 1–2 baris |
| Pinjam multi-item | ya | semua `book_copies` (urut `id`) | N baris |
| Selesaikan inspeksi | ya | `inspection_sessions` | 1 baris + agregasi |
| Retire | ya | `book_copies` | 1 baris |
| Rekalkulasi stok | ya | `books` | 1 baris |

**Aturan penguncian multi-baris:** selalu lock dalam urutan `id ASC` untuk mencegah deadlock.

### 6.3 Idempotensi

| Endpoint | Mekanisme |
|---|---|
| `POST /staff/book-copies` | unique `copy_code` |
| `POST /staff/inspections/{id}/scan` | `UNIQUE(session, copy)` — upsert |
| `POST /staff/borrowings` (multi) | `Idempotency-Key` header opsional → tabel `idempotency_keys` **belum ada**; alternatif: `loan_batch_id` yang dikirim klien |
| Semua transisi status | cek status saat ini; bila sudah target → 200 idempoten, bukan error |

### 6.4 Retry pada deadlock / lock timeout

MySQL mengembalikan error 1213 (deadlock) atau 1205 (lock wait timeout). Jangan retry tanpa batas.

| Percobaan | Jeda | Catatan |
|---|---|---|
| 1 | — | percobaan awal |
| 2 | 50 ms | hanya untuk 1213/1205 |
| 3 | 150 ms | |
| 4 | 400 ms | setelah ini → `503 LOCK_TIMEOUT` |

Retry **hanya** membungkus `DB::transaction`, bukan seluruh request. Idempotensi tetap dijaga oleh status check + unique `active_copy_id`.

---

## 7. Penanganan Error

### 7.1 Kode mesin

| Kode | HTTP | Arti |
|---|---|---|
| `COPY_NOT_FOUND` | 404 | `copy_code` tidak dikenal |
| `COPY_NOT_AVAILABLE` | 409 | Status bukan `available` |
| `COPY_RESERVED_FOR_OTHER_MEMBER` | 409 | Reservasi milik member lain |
| `COPY_LABEL_NOT_APPLIED` | 409 | Stiker belum ditempel |
| `COPY_TERMINAL` | 409 | Sudah `retired` |
| `COPY_ALREADY_ON_LOAN` | 409 | Sedang dipinjam |
| `INVALID_TRANSITION` | 409 | Transisi tidak diizinkan |
| `INVALID_INSPECTION_RESULT` | 409 | `not_found` pada eksemplar tidak `available` |
| `CONDITION_REQUIRED` | 422 | `condition_in` kosong |
| `REASON_REQUIRED` | 422 | Alasan wajib |
| `PHOTOS_REQUIRED` | 422 | Foto bukti wajib |
| `MEMBER_LIMIT_REACHED` | 422 | Kuota pinjam |
| `MEMBER_HAS_FINES` | 403 | Tunggakan |
| `DUPLICATE_TITLE` | 409 | Judul sama sudah dipinjam |
| `MAINTENANCE_INVALID_STATE` | 409 | Status kasus perawatan tidak mendukung aksi |
| `ADMIN_ONLY` | 403 | Route `admin-only` |
| `LOCK_TIMEOUT` | 503 | Lock/deadlock |
| `BATCH_PARTIAL_FAILURE` | 409 | Satu item gagal → rollback |

> Katalog kanonik: `10-API-SPECIFICATION.md` §6. Tabel ini adalah salinan untuk pemakaian backend; bila berbeda, `10` yang berlaku.

### 7.2 Bentuk respons

Mengikuti `ApiResponse` yang sudah ada:

```json
{
  "success": false,
  "message": "Eksemplar sedang dipinjam anggota lain",
  "errors": { "code": "COPY_NOT_AVAILABLE", "copy_code": "PIP-EX-0001-0003" }
}
```

`errors.code` adalah **tambahan**, bukan pengganti `message`. Klien lama tetap aman.

---

## 8. Scheduled Commands

| Command | Jadwal | Tugas |
|---|---|---|
| `copies:expire-reservations` | tiap 15 menit | `reserved` → `available` bila `reserved_until < now()` |
| `books:recalculate-stock` | harian 02:00 | Rekonsiliasi cache `books.stock` |
| `inspections:flag-missing` | harian 03:00 | Set `needs_investigation` untuk `not_found` 2 sesi berturut |
| `borrowings:mark-overdue` | harian 00:05 | Set `status = overdue` untuk `due_date < today` |

Semua command wajib:
- punya `--dry-run`,
- menulis log jumlah baris terpengaruh,
- **tidak** melakukan perubahan status eksemplar selain yang terdaftar di atas.

---

## 9. Feature Flag

```
setting: book_copy_enabled (boolean, default false)
```

Dibaca lewat `Setting::getBool('book_copy_enabled')` — **bukan** `.env`, agar bisa dimatikan tanpa deploy (lihat `20` §5.2). Middleware `EnsureBookCopyEnabled` mengembalikan 503 `FEATURE_DISABLED` untuk semua route baru bila false.

| Nilai | Perilaku |
|---|---|
| `false` | Perilaku lama (stock-based). Endpoint baru tetap ada tapi menolak dengan 503 |
| `true` | Perilaku copy-based |

Dipakai untuk rollback cepat (Tahap 7 `08-DATA-MIGRATION-STRATEGY.md`).

---

## 10. Struktur File yang Disarankan

```
app/
├── Enums/
│   ├── CopyCirculationStatus.php
│   ├── CopyCondition.php
│   ├── CopyLabelStatus.php
│   ├── BookCopyEventType.php
│   ├── InspectionResult.php
│   └── MaintenanceStatus.php
├── Exceptions/
│   └── BookCopyException.php
├── Http/
│   ├── Controllers/Api/
│   │   ├── BookCopyController.php
│   │   ├── LocationController.php
│   │   ├── InspectionController.php
│   │   ├── MaintenanceController.php
│   │   ├── LabelPrintController.php
│   │   ├── ScanController.php
│   │   └── CopyAuditController.php
│   ├── Middleware/EnsureAdmin.php
│   ├── Requests/BookCopy/
│   │   ├── StoreBookCopyRequest.php
│   │   ├── UpdateBookCopyRequest.php
│   │   ├── CheckinRequest.php
│   │   ├── RetireRequest.php
│   │   └── BulkGenerateRequest.php
│   └── Resources/
│       ├── BookCopyResource.php
│       ├── BookCopyEventResource.php
│       ├── InspectionSessionResource.php
│       └── MaintenanceResource.php
├── Models/
│   ├── BookCopy.php
│   ├── BookCopyEvent.php
│   ├── Location.php
│   ├── InspectionSession.php
│   ├── CopyInspection.php
│   ├── CopyMaintenance.php
│   └── AuditLog.php
├── Observers/
│   └── BookCopyObserver.php
├── Policies/
│   ├── BookCopyPolicy.php
│   ├── InspectionPolicy.php
│   ├── MaintenancePolicy.php
│   └── LabelPrintPolicy.php
├── Services/BookCopy/
│   ├── BookCopyService.php
│   ├── CopyCodeGenerator.php
│   ├── QrResolverService.php
│   ├── InspectionService.php
│   ├── MaintenanceService.php
│   ├── LabelPrintService.php
│   ├── BookStockService.php
│   └── AuditLogger.php
└── Console/Commands/
    ├── BackfillBookCopies.php
    ├── RecalculateBookStock.php
    ├── ExpireReservations.php
    └── FlagMissingCopies.php
```

---

## 11. Yang Sengaja Tidak Dibuat

| Tidak dibuat | Alasan |
|---|---|
| Repository untuk setiap model | Eloquent cukup; hanya query kompleks yang butuh repository |
| Event/Listener untuk setiap transisi | Observer + service lebih sederhana; event Laravel hanya untuk notifikasi |
| `loan_items` table | `loan_batch_id` cukup (ADR-003) |
| Tabel `copy_investigations` | Flag + timestamp cukup (ADR-007) |
| Microservice inventaris | Satu aplikasi, satu DB |
| Soft delete pada `book_copies` | `retired` sudah menjadi status terminal |
| Generic `Transitionable` trait | Enam model tidak cukup banyak untuk abstraksi |

> `ponytail:` service konkret, bukan state machine generik. Ganti bila transisi bertambah > 30 dan berulang di banyak model.
