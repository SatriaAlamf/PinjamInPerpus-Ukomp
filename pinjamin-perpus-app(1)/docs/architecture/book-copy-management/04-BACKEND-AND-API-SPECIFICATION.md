# 04 — BACKEND & API SPECIFICATION

> Bagian dari blueprint konsolidasi. **ANALYSIS & DESIGN ONLY** — tidak ada kode yang diubah.

Target: Laravel 12, PHP 8.2, MySQL 8. Tidak mengganti framework, auth, atau modul denda.
Kontrak respons mengikuti `app/Traits/ApiResponse.php` yang sudah ada.

---

## 1. Lapisan & Prinsip Backend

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

Kontrak dasar (`ApiResponse`, kondisi aktual):

```json
{ "success": true,  "message": "...", "data": {...} }
{ "success": false, "message": "...", "errors": {...} }
```

Pagination mengikuti `paginatedResponse()`: `data: []` + `pagination { current_page, last_page, per_page, total, from, to }`.

Prinsip API:

| # | Prinsip |
|---|---|
| A-1 | Semua endpoint baru ber-prefix `staff/` dan wajib `auth:sanctum` + `staff-only` |
| A-2 | Operasi destruktif (retire, mark lost, bulk delete) wajib `admin-only` |
| A-3 | Tidak ada endpoint lama yang berubah bentuk. Hanya **penambahan field** |
| A-4 | Semua daftar mendukung `page` & `per_page` (default 15, max 100) |
| A-5 | Semua transisi status mengembalikan entitas hasil (bukan `{ok:true}` kosong) |
| A-6 | Error domain menyertakan `errors.code` mesin (katalog kanonik §7.6) |
| A-7 | QR **bukan** otorisasi. Endpoint yang menerima `copy_code` tetap memeriksa token & policy |
| A-8 | Member **tidak** boleh melihat riwayat peminjam sebelumnya (BR-AUDIT-03) |

Feature flag: `settings.book_copy_enabled` (default `false`), dibaca `Setting::getBool('book_copy_enabled')` — **bukan** `.env`. Middleware `EnsureBookCopyEnabled` mengembalikan `503 FEATURE_DISABLED` untuk semua route baru bila `false`. Alasan & rollback: `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §10, `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §5.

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

DDL & index: `03-DATABASE-AND-MIGRATION-DESIGN.md` §3. Imutabilitas `ulid`/`copy_code`: ADR-001 di `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md`.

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
| `App\Enums\BookCopyEventType` | 20 nilai dari `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.7 (tabel event) | service |
| `App\Enums\InspectionResult` | `Found, NotFound, Skipped, Damaged` | service |
| `App\Enums\MaintenanceStatus` | `Reported, Assessed, InProgress, Completed, Unrepairable, Cancelled` | service |

Nilai enum disimpan sebagai string (lowercase) di DB, sesuai konvensi Laravel `enum` cast.

Daftar `BookCopyEventType` yang dipakai service (append-only, tanpa `UPDATE`/`DELETE`):

| `event_type` | Kapan | `from_status` → `to_status` |
|---|---|---|
| `created` | registrasi | `NULL` → `pending_label` |
| `label_printed` | batch cetak | — |
| `label_applied` | stiker ditempel | — |
| `label_reprinted` | cetak ulang | — |
| `status_changed` | transisi status tanpa event khusus | mis. `pending_label` → `available` |
| `reserved` | reservasi | `available` → `reserved` |
| `reservation_expired` | scheduler | `reserved` → `available` |
| `reservation_cancelled` | staff | `reserved` → `available` |
| `checked_out` | konfirmasi pinjam | `reserved` → `on_loan` |
| `returned` | pengembalian | `on_loan` → `available` |
| `condition_changed` | ubah kondisi | — |
| `location_changed` | pindah rak | — |
| `maintenance_opened` | mulai perbaikan | → `maintenance` |
| `maintenance_closed` | selesai perbaikan | `maintenance` → `available` |
| `lost_reported` | lapor hilang | → `lost` |
| `lost_confirmed` | verifikasi admin | `available` → `lost` |
| `found` | ditemukan | `lost` → `available` |
| `retired` | keluar koleksi | `*` → `retired` |
| `qr_unreadable` | QR tidak terbaca | — (tidak ubah status) |
| `manual_identification` | input kode manual | — |
| `label_mismatch` | QR tertukar | — |

**[GAP]** Tabel sumber memuat **21** baris, sedangkan blueprint sumber menyebut "20 nilai". Perlu keputusan: `qr_unreadable` masuk enum atau hanya metadata `manual_identification`. **[PERLU KEPUTUSAN PEMILIK]** — rekomendasi: pertahankan 21 baris, enum 21 nilai.

**[GAP]** `lost_reported` dan `lost_confirmed` dua-duanya mengarah ke `lost`. `lost_reported` dipakai untuk hilang saat dipinjam (`outcome=lost`), `lost_confirmed` untuk hilang di rak setelah 2 sesi inspeksi. Perbedaan ini harus ditegaskan di service, bukan di enum.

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

Tanggung jawab per method:

| Method | Tanggung jawab | Event | Efek samping |
|---|---|---|---|
| `create()` | insert `book_copies` + `copy_code` + `ulid`, `label_status=pending` | `created` | `BookStockService::recalculate()` |
| `generateCode()` | `PIP-EX-{book:04}-{seq:04}` via `CopyCodeGenerator` | — | — |
| `reserve()` | `available → reserved`, isi `reserved_until`, `reserved_for_member_id` | `reserved` | — |
| `releaseReservation()` | `reserved → available`, kosongkan reservasi | `reservation_cancelled` | — |
| `checkout()` | `reserved/available → on_loan`, isi `borrowings.book_copy_id` + `condition_out` | `checked_out` | notifikasi `BOOK_BORROWED` |
| `checkin()` | `on_loan → available/maintenance/lost` sesuai `outcome` + kondisi | `returned` / `lost_reported` | denda, notifikasi `BOOK_RETURNED`, stok |
| `changeCondition()` | ubah `condition`; `damaged` → `maintenance` (CD-03) | `condition_changed` | audit bila turun ≥ 2 |
| `moveLocation()` | ubah `location_id` | `location_changed` | — |
| `markLost()` | `available|maintenance → lost` (hilang di rak) | `lost_confirmed` | stok, audit |
| `markFound()` | `lost → available` (guard kondisi) | `found` | stok, audit |
| `retire()` | `* → retired`, isi `retired_at`/`retired_reason` | `retired` | stok, audit, notifikasi `COPY_RETIRED` |
| `markLabel()` | ubah `label_status` sesuai matriks LB-01..LB-04 | `label_applied`/`label_printed` | — |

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

Transisi yang diizinkan (sumber: `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.2 state machine status sirkulasi, §5 edge cases):

| Dari | Ke | Guard |
|---|---|---|
| `pending_label` | `available` | `label_status = applied` (LB-03) |
| `pending_label` | `maintenance` | T-02b, kondisi `poor`/`damaged` (CD-06) |
| `available` | `reserved` | `isLendable()` |
| `available` | `maintenance` | — |
| `available` | `lost` | 2 sesi `not_found` + verifikasi admin |
| `available` | `retired` | admin, tanpa peminjaman aktif |
| `reserved` | `available` | release/expired/cancelled |
| `reserved` | `on_loan` | `reserved_for_member_id` cocok |
| `on_loan` | `available` | `outcome=returned`, kondisi `excellent/good/fair` |
| `on_loan` | `maintenance` | `outcome=returned`, kondisi `poor/damaged` |
| `on_loan` | `lost` | `outcome=lost`, `condition_in` NULL |
| `maintenance` | `available` | kasus perawatan `completed` + aksi eksplisit |
| `maintenance` | `retired` | admin (`writeOff`) |
| `lost` | `available` | `markFound()` |
| `lost` | `retired` | admin |
| `retired` | — | terminal; semua transisi → `COPY_TERMINAL` |

Dilarang eksplisit: `reserved → maintenance` (jalur pengganti dua langkah: `reserved → available` lalu `available → maintenance`), `on_loan → retired`, `lost → on_loan`, `retired → *`.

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

Signature yang disarankan:

```php
class CopyCodeGenerator
{
    public function next(Book $book): string;          // retry 5× pada tabrakan
    public function ulid(): string;
}

class QrResolverService
{
    public function resolve(string $raw): ResolvedPayload;   // copy|book|member|url|unknown
    public function normalizeCopyCode(string $raw): string;
}

class InspectionService
{
    public function start(InspectionSession $session, User $actor): InspectionSession;
    public function scan(InspectionSession $session, array $data, User $actor): CopyInspection;
    public function complete(InspectionSession $session, User $actor): InspectionSession;
    public function detectRepeatedMissing(InspectionSession $session): int;
}

class MaintenanceService
{
    public function open(array $data, User $actor): CopyMaintenance;
    public function update(CopyMaintenance $case, array $data, User $actor): CopyMaintenance;
    public function close(CopyMaintenance $case, array $data, User $actor): CopyMaintenance;
}

class LabelPrintService
{
    public function batch(array $filters): array;                 // data, bukan PDF
    public function markPrinted(array $copyIds, ?string $reason, User $actor): array;
}

class BookStockService
{
    public function recalculate(int $bookId): void;               // absolut, bukan increment
}

class AuditLogger
{
    public function record(string $action, string $entityType, int $entityId, array $context): void;
}
```

### 3.3 Interaksi dengan service lama

| Service lama | Perubahan |
|---|---|
| `FineManagementService` | `generateFromReturn()` menerima `condition_in` dan `book_copy_id` |
| `FineCalculatorService` | tidak berubah |
| `NotificationOrchestratorService` | tambah 4 event baru |
| `BorrowingObserver` | tetap; ditambah pemanggilan `BookStockService` bila perlu |

Catatan: dokumen integrasi mendaftar **6** konstanta event baru (`COPY_MAINTENANCE_STARTED`, `COPY_MAINTENANCE_COMPLETED`, `COPY_RETIRED`, `COPY_LOST_CONFIRMED`, `INSPECTION_ASSIGNED`, `LABEL_REPRINT_NEEDED`), sedangkan blueprint backend menyebut "4 event baru". **[GAP]** — yang berlaku: **6** (§10.2).

---

## 4. Controller Baru + Pembagian Tanggung Jawab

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

Pembagian tanggung jawab per controller:

| Controller | Method | Memanggil | Tidak boleh |
|---|---|---|---|
| `BookCopyController` | `index`, `show`, `store`, `bulk`, `update`, `destroy` | `BookCopyService::create()` | menulis `book_copies` langsung |
| | `changeCondition`, `moveLocation`, `markLabel` | service method terkait | menghitung event sendiri |
| | `retire`, `markLost`, `markFound` | service + `admin-only` | melewati policy |
| `LocationController` | `index`, `store`, `update`, `destroy` | `Location` model | menghapus lokasi yang punya eksemplar |
| `ScanController` | `resolve` | `QrResolverService` | menulis status |
| | `checkout`, `checkin` | `BookCopyService` | memilih eksemplar tanpa lock |
| `InspectionController` | `index`, `show`, `store`, `start`, `scan`, `complete`, `missing` | `InspectionService` | mengubah `circulation_status` saat `complete` |
| `MaintenanceController` | `index`, `store`, `update`, `close` | `MaintenanceService` | menutup kasus tanpa aksi eksplisit |
| `LabelPrintController` | `batch`, `reprint` | `LabelPrintService` | membuat `copy_code` baru |
| `CopyAuditController` | `index` | `AuditLog` query | menyediakan mutasi audit |

Semua controller memakai `ApiResponse` (`successResponse`, `paginatedResponse`, `errorResponse`) dan `FormRequest`; tidak ada `$request->all()`.

---

## 5. Otorisasi

### 5.1 Model otorisasi aktual + kenapa `isAdmin()` tidak dipakai

```
users.role ∈ { admin, petugas, staff, member, guest, tester }

User::isAdmin()      -> role ∈ (admin, petugas, staff, tester)     [User.php:121-124]
User::isMember()     -> role ∈ (member, tester)                    [User.php:137-140]
User::isGuest()      -> role == guest                              [User.php:145-148]
User::isTester()     -> role == tester                             [User.php:129-132]
```

Kode aktual (`backend-laravel/app/Models/User.php:121-124`):

```php
public function isAdmin(): bool
{
    return in_array($this->role, ['admin', 'petugas', 'staff', 'tester'], true);
}
```

Middleware (registrasi di `bootstrap/app.php`):

| Alias | Kelas | Logika |
|---|---|---|
| `staff-only` | `EnsureStaffOrAdmin` | `!$user \|\| !$user->isAdmin()` → 403 |
| `active-member` | `EnsureActiveMember` | punya `members` aktif & tidak terblokir |

**Tidak ada** `admin-only`. **Tidak ada** Policy. **Tidak ada** Gate.

`isAdmin()` mengembalikan `true` untuk `petugas`, `staff`, **dan** `tester`. Memakainya untuk operasi destruktif akan mempertahankan **SEC-03** (petugas bisa hapus buku/ubah setting) dan **SEC-04** (akun `tester` bocor = akses total). Karena itu policy & middleware baru **membandingkan `role` secara eksplisit** (`$user->role === 'admin'`), bukan memanggil `isAdmin()`.

### 5.2 Middleware `admin-only` (kode verbatim)

```php
// app/Http/Middleware/EnsureAdmin.php
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Aksi ini hanya dapat dilakukan oleh admin.',
                'errors'  => ['code' => 'ADMIN_ONLY'],
            ], 403);
        }

        return $next($request);
    }
}
```

Registrasi:

```php
// bootstrap/app.php
$middleware->alias([
    // ...yang sudah ada
    'admin-only' => \App\Http\Middleware\EnsureAdmin::class,
]);
```

Catatan: middleware ini **tidak** meloloskan `tester`, sesuai aturan otorisasi §5.1. Untuk `tester` di environment lokal, pengecualian harus eksplisit (`app()->environment('local')`), bukan implisit.

### 5.3 Policy (kode verbatim per policy)

`app/Policies/BookCopyPolicy.php`:

```php
class BookCopyPolicy
{
    public function viewAny(User $user): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function view(User $user, BookCopy $copy): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, BookCopy $copy): bool
    {
        return $this->viewAny($user) && $copy->circulation_status !== 'retired';
    }

    public function retire(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function markLost(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function markFound(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function delete(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }
}
```

Registrasi di `AppServiceProvider::boot()` (file sudah ada). Policy lain wajib ada dengan aturan berikut:

| Policy | Method | Aturan |
|---|---|---|
| `InspectionPolicy` | `create` | `role === 'admin'` |
| | `execute`, `complete` | staff (ditugaskan atau staff mana pun) |
| | `cancel` | `role === 'admin'` |
| `MaintenancePolicy` | `create`, `update` | staff |
| | `close` | staff |
| | `writeOff` | `role === 'admin'` |
| `LabelPrintPolicy` | `print`, `reprint` | staff |

`InspectionPolicy` (target, pola sama dengan `BookCopyPolicy`):

```php
class InspectionPolicy
{
    public function create(User $user): bool
    {
        return StaffAccess::isAdmin($user);
    }

    public function execute(User $user, InspectionSession $session): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function complete(User $user, InspectionSession $session): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function cancel(User $user, InspectionSession $session): bool
    {
        return StaffAccess::isAdmin($user);
    }
}
```

`MaintenancePolicy`:

```php
class MaintenancePolicy
{
    public function create(User $user): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function update(User $user, CopyMaintenance $case): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function close(User $user, CopyMaintenance $case): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function writeOff(User $user, CopyMaintenance $case): bool
    {
        return StaffAccess::isAdmin($user);
    }
}
```

`LabelPrintPolicy`:

```php
class LabelPrintPolicy
{
    public function print(User $user): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function reprint(User $user): bool
    {
        return StaffAccess::isStaff($user);
    }
}
```

**HI-2 (ditutup):** `POST /staff/inspections/{id}/complete` = **staff**. Yang admin-only adalah **membuat** dan **membatalkan** sesi. Menyelesaikan sesi tidak mengubah status eksemplar (§7.3.26), jadi aman untuk staff.

**HI-3 (ditutup):** `LabelPrintPolicy` wajib ada; cetak ulang **bukan** admin-only karena tidak mengubah identitas eksemplar (BR-LABEL-02). Matriks status label saat cetak ulang: §7.3.33.

### 5.4 Helper `StaffAccess`

Agar `tester` konsisten di semua policy, jangan duplikasi `in_array()` di tiap policy:

```php
// app/Support/StaffAccess.php
final class StaffAccess
{
    public static function isStaff(User $user): bool
    {
        if ($user->role === 'tester') {
            return ! app()->environment('production');
        }

        return in_array($user->role, ['admin', 'petugas', 'staff'], true);
    }

    public static function isAdmin(User $user): bool
    {
        return $user->role === 'admin'
            || ($user->role === 'tester' && ! app()->environment('production'));
    }
}
```

Semua policy memakai helper ini. `tester` **tidak** otomatis admin di produksi.

### 5.5 Matriks hak akses target

Definisi role:

| Role | Deskripsi | Boleh |
|---|---|---|
| `admin` | Kepala perpustakaan / admin sistem | Semua |
| `petugas` | Staff sirkulasi | Operasional harian, **tanpa** operasi destruktif |
| `staff` | Sinonim `petugas` (dipertahankan untuk kompatibilitas) | Sama dengan `petugas` |
| `member` | Anggota | Katalog, pinjam, kembali, perpanjang, denda, ulasan |
| `guest` | Pengunjung tanpa akun | Katalog saja |
| `tester` | Akun uji | **Hanya di environment non-produksi** |

Matriks operasi eksemplar:

| Operasi | admin | petugas/staff | member | guest |
|---|---|---|---|---|
| Lihat daftar eksemplar | ✅ | ✅ | ❌ | ❌ |
| Lihat detail eksemplar | ✅ | ✅ | ❌ | ❌ |
| Buat eksemplar | ✅ | ✅ | ❌ | ❌ |
| Bulk generate | ✅ | ✅ | ❌ | ❌ |
| Ubah kondisi | ✅ | ✅ | ❌ | ❌ |
| Pindah lokasi | ✅ | ✅ | ❌ | ❌ |
| Ubah status label | ✅ | ✅ | ❌ | ❌ |
| Cetak label | ✅ | ✅ | ❌ | ❌ |
| Scan pinjam/kembali | ✅ | ✅ | ❌ | ❌ |
| Jalankan inspeksi | ✅ | ✅ | ❌ | ❌ |
| Buat sesi inspeksi | ✅ | ❌ | ❌ | ❌ |
| Selesaikan inspeksi | ✅ | ✅ | ❌ | ❌ |
| Buka kasus perawatan | ✅ | ✅ | ❌ | ❌ |
| Tutup kasus perawatan | ✅ | ✅ | ❌ | ❌ |
| **Retire eksemplar** | ✅ | ❌ | ❌ | ❌ |
| **Tandai hilang** | ✅ | ❌ | ❌ | ❌ |
| **Tandai ditemukan** | ✅ | ❌ | ❌ | ❌ |
| **Hapus eksemplar** | ✅ | ❌ | ❌ | ❌ |
| **Lihat audit log** | ✅ | ❌ | ❌ | ❌ |
| **Ubah setting** | ✅ | ❌ | ❌ | ❌ |
| **Kelola user** | ✅ | ❌ | ❌ | ❌ |
| Lihat ketersediaan agregat | ✅ | ✅ | ✅ | ✅ |
| Pinjam | ❌ | ❌ | ✅ | ❌ |

> Baris "Cetak label" mencakup cetak pertama dan **cetak ulang** (`LabelPrintPolicy::print`, `::reprint`) — keduanya staff, bukan admin. Alasan: cetak ulang tidak mengubah identitas eksemplar (BR-LABEL-02).

> Perbedaan kunci dari kondisi aktual: **petugas tidak lagi bisa** melakukan operasi destruktif. Ini menutup SEC-03.

Rujukan silang: `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §8 (model keamanan & hak akses) dan `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §8.3 (matriks operasi eksemplar per role). Ketiganya harus identik; bila berbeda, matriks di sini yang mengikat untuk backend.

Matriks operasi per endpoint (tambahan, **[ASUMSI]** diturunkan dari matriks di atas):

| Endpoint | admin | petugas/staff | member | guest |
|---|---|---|---|---|
| `GET /staff/book-copies*` | ✅ | ✅ | ❌ | ❌ |
| `POST /staff/book-copies*` | ✅ | ✅ | ❌ | ❌ |
| `POST /staff/book-copies/{id}/retire\|mark-lost\|mark-found` | ✅ | ❌ | ❌ | ❌ |
| `DELETE /staff/book-copies/{id}` | ✅ | ❌ | ❌ | ❌ |
| `GET/POST/PUT /staff/locations` | ✅ | ✅ | ❌ | ❌ |
| `DELETE /staff/locations/{id}` | ✅ | ❌ | ❌ | ❌ |
| `GET /staff/scan/resolve` | ✅ | ✅ | ❌ | ❌ |
| `POST /staff/scan/checkout\|checkin` | ✅ | ✅ | ❌ | ❌ |
| `POST /staff/inspections` | ✅ | ❌ | ❌ | ❌ |
| `GET/POST(start,scan,complete)/staff/inspections/*` | ✅ | ✅ | ❌ | ❌ |
| `GET/POST/PUT /staff/maintenance*` | ✅ | ✅ | ❌ | ❌ |
| `POST /staff/maintenance/{id}/close` dengan `action=retire` | ✅ | ❌ | ❌ | ❌ |
| `GET /staff/labels/batch`, `POST /staff/labels/reprint` | ✅ | ✅ | ❌ | ❌ |
| `GET /staff/copy-audit` | ✅ | ❌ | ❌ | ❌ |
| `GET /api/health/copy` | ✅ | ❌ | ❌ | ❌ |
| `GET /mobile/catalog/{id}/availability` | ✅ | ✅ | ✅ | ✅ |

### 5.6 Perlakuan `tester` per environment

| Environment | Perilaku |
|---|---|
| `local`, `testing` | `tester` diperlakukan sebagai `admin` |
| `production` | `tester` **ditolak** di semua route `staff-only` |

Implementasi: tambahkan pemeriksaan `app()->environment('production')` di `EnsureStaffOrAdmin`.

```php
if ($user->role === 'tester' && app()->environment('production')) {
    return response()->json([
        'success' => false,
        'message' => 'Akun tester tidak diizinkan di lingkungan produksi.',
    ], 403);
}
```

Konsekuensi: `admin-only` tetap menolak `tester` di semua environment (guard `role === 'admin'`). Di `local`/`testing`, `tester` yang butuh aksi destruktif harus memakai akun `admin` — bukan pengecualian tersembunyi. **[PERLU KEPUTUSAN PEMILIK]** bila QA butuh `tester` melakukan retire/hapus di lokal: pilihan termurah adalah menambah baris `role === 'tester' && !app()->environment('production')` di `EnsureAdmin`, dengan konsekuensi `tester` = admin penuh di lokal.

### 5.7 QR bukan kredensial + perbaikan SEC-01/SEC-02 + migrasi QR kartu member

Aturan:

| # | Aturan |
|---|---|
| QR-1 | QR eksemplar **hanya** berisi `copy_code`. Tidak ada data pribadi (RULE-09) |
| QR-2 | QR member **tidak** berisi `password`, `email`, atau token |
| QR-3 | QR bukan pengganti autentikasi — semua endpoint tetap memerlukan token |
| QR-4 | Memindai QR orang lain tidak memberi akses apa pun tanpa token staff |
| QR-5 | `copy_code` boleh diketahui publik tanpa risiko (tidak dapat ditebak untuk akses) |

Perbaikan SEC-01 & SEC-02:

| Langkah | File | Aksi |
|---|---|---|
| 1 | `web-staff-vite/src/views/MembersView.vue` | Hapus `data.password = qrPassword.value`; hapus input `qrPassword`; hapus peringatan baris 536 |
| 2 | `mobileandroid/.../QrScannerViewModel.kt` | Hapus `ScanMode.LOGIN`, `handleLoginScan()`, `pendingLoginPassword` |
| 3 | `mobileandroid/.../QRScannerScreen.kt` | Hapus `LoginDataContent`, ubah label mode |
| 4 | Backend `QrResolverService` | Abaikan field `password` bila ada di payload lama; kembalikan `warning: legacy_member_qr_contains_password` |

Migrasi QR kartu member (kartu lama masih memuat password):

| Waktu | Aksi |
|---|---|
| Rilis | Backend menolak login via QR (fitur dihapus) |
| Hari 0 | Pengumuman ke member: cetak ulang kartu |
| Hari 0–30 | Staff dapat mencetak ulang QR baru dari `MembersView` |
| Hari 30+ | Password lama sebaiknya direset untuk member yang kartunya beredar |

> **OPEN QUESTION:** apakah perlu memaksa reset password massal. Bergantung pada seberapa banyak kartu berpassword sudah dicetak. **[PERLU KEPUTUSAN PEMILIK]**

---

## 6. Konkurensi, Transaksi & Idempotensi

### 6.1 Pola wajib

```php
DB::transaction(function () {
    $row = Model::whereKey($id)->lockForUpdate()->firstOrFail();
    // validasi status
    // update
    // tulis event
});
```

Kondisi aktual: alur pinjam **tidak** memakai transaksi — `BorrowingController::store()` 110-208, `confirm()` 211-281, `returnBook()` 283-334, `Mobile\BorrowingController::requestBorrow()` (SEC-13). Semua harus dipindah ke service.

### 6.2 Matriks operasi (lock, urutan, retry)

| Operasi | Transaksi | Lock | Tabel terkunci | Urutan lock | Retry |
|---|---|---|---|---|---|
| Reservasi eksemplar | ya | `book_copies` | 1 baris | `book_copies.id` | 4× (1213/1205) |
| Konfirmasi pinjam | ya | `book_copies` + `borrowings` | 1–2 baris | `book_copies` → `borrowings` | 4× |
| Pengembalian | ya | `book_copies` + `borrowings` | 1–2 baris | `book_copies` → `borrowings` | 4× |
| Pinjam multi-item | ya | semua `book_copies` (urut `id`) | N baris | `book_copies.id ASC` → `borrowings` | 4× |
| Selesaikan inspeksi | ya | `inspection_sessions` | 1 baris + agregasi | `inspection_sessions.id` | 4× |
| Scan inspeksi (upsert) | ya (implisit) | `copy_inspections` unique | 1 baris | `uq_copy_inspections_session_copy` | tidak perlu |
| Retire | ya | `book_copies` | 1 baris | `book_copies.id` | 4× |
| Mark lost / found | ya | `book_copies` | 1 baris | `book_copies.id` | 4× |
| Rekalkulasi stok | ya | `books` | 1 baris | `books.id` | 4× |
| Bulk generate | ya (satu transaksi) | `books` + `book_copies` | 1 + N baris | `books.id` → `book_copies.id ASC` | 4× (per batch, bukan per baris) |

**Aturan penguncian multi-baris:** selalu lock dalam urutan `id ASC` untuk mencegah deadlock.

### 6.3 Lock ordering

```
1. Lock baris members (opsional, untuk kuota)
2. Lock semua book_copies dalam urutan id ASC
3. Lock borrowings
4. Update
```

**Jangan** lock `borrowings` sebelum `book_copies`. Pelanggaran urutan ini adalah penyebab deadlock paling umum pada operasi multi-item.

### 6.4 Idempotensi

| Endpoint | Mekanisme |
|---|---|
| `POST /staff/book-copies` | unique `copy_code` |
| `POST /staff/inspections/{id}/scan` | `UNIQUE(session, copy)` — upsert |
| `POST /staff/borrowings` (multi) | `Idempotency-Key` header opsional → tabel `idempotency_keys` **belum ada**; alternatif: `loan_batch_id` yang dikirim klien |
| Semua transisi status | cek status saat ini; bila sudah target → 200 idempoten, bukan error |

Perilaku bila diulang:

| Endpoint | Kunci | Perilaku bila diulang |
|---|---|---|
| `POST /staff/scan/checkin` | `copy_code` + status | Sudah `available` → 200 idempoten dengan data yang sama |
| `POST /staff/scan/checkout` | `copy_code` + `member_id` | Sudah `on_loan` untuk member sama → 200 |
| `POST /staff/inspections/{id}/scan` | `UNIQUE(session, copy)` | Update baris yang sama |
| `POST /staff/book-copies` | `copy_code` unik | Retry 5× bila tabrakan generator |
| `POST /staff/labels/reprint` | `copy_ids[]` | Menaikkan `print_count` (bukan idempoten, tapi aman) |

Prinsip: transisi status yang **sudah tercapai** mengembalikan 200, bukan 409. Transisi yang **tidak mungkin** mengembalikan 409.

Contoh:
- `checkin` pada eksemplar yang sudah `available` dan borrowing sudah `returned` → **200** (idempoten).
- `checkin` pada eksemplar `maintenance` → **409** (`INVALID_TRANSITION`).

### 6.5 Retry deadlock / lock timeout

MySQL mengembalikan error 1213 (deadlock) atau 1205 (lock wait timeout). Jangan retry tanpa batas.

| Percobaan | Jeda | Catatan |
|---|---|---|
| 1 | — | percobaan awal |
| 2 | 50 ms | hanya untuk 1213/1205 |
| 3 | 150 ms | |
| 4 | 400 ms | setelah ini → `503 LOCK_TIMEOUT` |

```php
function withDeadlockRetry(callable $fn): mixed
{
    $delays = [0, 50_000, 150_000, 400_000];   // µs; selaras §6.5

    foreach ($delays as $i => $delay) {
        if ($delay) {
            usleep($delay);
        }

        try {
            return $fn();
        } catch (QueryException $e) {
            $code = (int) ($e->errorInfo[1] ?? 0);

            if (! in_array($code, [1213, 1205], true) || $i === count($delays) - 1) {
                throw $e;
            }
        }
    }
}
```

Retry **hanya** membungkus `DB::transaction`, bukan seluruh request. Idempotensi tetap dijaga oleh status check + unique `active_copy_id`.

Set eksplisit agar tidak menunggu 50 detik (default `innodb_lock_wait_timeout`):

```sql
SET SESSION innodb_lock_wait_timeout = 5;
```

Setelah percobaan terakhir gagal → `503 LOCK_TIMEOUT` dengan header `Retry-After: 1`. Retry hanya dipakai pada operasi yang **idempoten secara desain** (re-check status di awal transaksi).

Invarian DB (ADR-012, `03-DATABASE-AND-MIGRATION-DESIGN.md` §13):

```sql
active_copy_id BIGINT UNSIGNED
  GENERATED ALWAYS AS (IF(status IN ('pending','active','overdue','waiting_return'), book_copy_id, NULL)) STORED,
UNIQUE KEY uq_borrowings_active_copy (active_copy_id)
```

Error 1062 pada index ini dipetakan ke `409 COPY_ALREADY_ON_LOAN`. Ini menutup celah jalur tulis di luar service (seeder, query manual, controller lama).

---

## 7. Spesifikasi API

### 7.1 Prinsip API

Mengikuti A-1..A-8 (§1). Tambahan operasional:

| # | Prinsip |
|---|---|
| B-1 | Base path `/api`; semua route baru didaftarkan di `routes/api.php` dalam grup `['auth:sanctum', 'staff-only']` |
| B-2 | Setiap route baru juga memakai middleware `book-copy-enabled` (503 `FEATURE_DISABLED` bila flag off) |
| B-3 | Semua response sukses memakai `successResponse`/`createdResponse`/`paginatedResponse` |
| B-4 | Semua error domain memakai render terpusat (§8.3) sehingga bentuknya identik dengan `errorResponse` + `errors.code` |
| B-5 | `X-Request-Id` selalu dikembalikan di header respons |
| B-6 | Operasi destruktif tidak boleh berupa `GET` |

### 7.2 Ringkasan endpoint baru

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

Konvensi notasi di §7.3: `Auth` = middleware; `Otorisasi` = policy/method; `Transaksi` = butuh `DB::transaction` + `lockForUpdate`; `Idempoten` = perilaku bila diulang.

### 7.3 Detail 34 endpoint

#### 7.3.1 `GET /api/staff/book-copies`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::viewAny` |
| Transaksi | tidak (read-only) |
| Rate limit | default |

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
| `page` / `per_page` | int | 1 / 15 | maks 100 |

Validasi: `sort_by` in whitelist; `per_page` 1..100; CSV dipecah dan tiap nilai divalidasi enum; `book_id`/`location_id` exists.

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

Error: `ADMIN_ONLY` tidak muncul (staff), `FEATURE_DISABLED` 503, `LOCK_TIMEOUT` tidak relevan (read-only).

Transaksi/idempotensi: eager-load `book:id,title,author,isbn`, `location:id,code,name`, `activeBorrowing`; paginasi server-side (bukan paginasi klien `DataTable.vue`).

#### 7.3.2 `POST /api/staff/book-copies`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::create` |
| Transaksi | ya — `book_copies` insert + event + rekalkulasi `books.stock` |
| Idempoten | tidak; unique `copy_code` mencegah duplikat |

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

```json
{
  "success": true,
  "message": "Eksemplar berhasil dibuat",
  "data": {
    "copies": [ { "id": 12, "copy_code": "PIP-EX-0007-0003", "circulation_status": "pending_label", "label_status": "pending", "condition": "good" } ],
    "generated_codes": ["PIP-EX-0007-0003"],
    "stock": 6
  }
}
```

Error: `422` validasi; `404` book tidak ada; `409 BATCH_PARTIAL_FAILURE` bila pembuatan sebagian gagal (rollback); `503 FEATURE_DISABLED`; `503 LOCK_TIMEOUT`.

Catatan: kondisi `poor`/`damaged` tidak boleh langsung `available` (CD-06, T-02b) — eksemplar dibuat `pending_label` lalu `maintenance`.

#### 7.3.3 `POST /api/staff/book-copies/bulk`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::create` |
| Transaksi | ya — satu transaksi untuk seluruh batch; `BookCopy::withoutEvents()` + 1 rekalkulasi |
| Idempoten | tidak; retry aman karena seluruh batch rollback |

Sama dengan §7.3.2 dengan `quantity` 1..500. Dijalankan dalam satu transaksi. Bila satu `copy_code` gagal setelah 5 retry → seluruh batch rollback (`BATCH_PARTIAL_FAILURE`, 409).

Rate limit: 10/menit.

Error: `409 BATCH_PARTIAL_FAILURE` dengan `errors.failed_index` + `errors.reason`; `422` validasi; `503 FEATURE_DISABLED`.

Catatan kinerja: 500 insert + 1 `UPDATE books`, bukan 500 update (target desain §9.8; batch dihitung sekali di akhir).

#### 7.3.4 `GET /api/staff/book-copies/{id}`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::view` |
| Transaksi | tidak |
| Idempoten | ya (read) |

Path: `{id}` boleh `id` numerik, `ulid`, atau `copy_code` — **[ASUMSI]** resolusi dilakukan `Route::bind` pada `BookCopy`; `copy_code` dinormalisasi lewat `QrResolverService::normalizeCopyCode()`.

Query: `include=events,borrowings,maintenances` (opsional, default hanya `events` 10 terakhir).

Respons: objek eksemplar (sama dengan §7.3.1) + `open_maintenance` + `recent_events` (10) + `counters { times_borrowed, times_inspected, print_count }`.

Error: `404 COPY_NOT_FOUND`; `403` policy; `503 FEATURE_DISABLED`.

#### 7.3.5 `PUT /api/staff/book-copies/{id}`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::update` (menolak bila `retired`) |
| Transaksi | ya — update + `audit_logs` bila harga berubah |
| Idempoten | ya (update absolut, bukan increment) |

Request (semua opsional, minimal satu):

```json
{
  "acquired_at": "2024-03-01",
  "acquisition_source": "donation",
  "acquisition_price": 75000,
  "replacement_price": 85000,
  "notes": "Eksemplar edisi hardcover"
}
```

Validasi: `acquisition_source` in enum; `acquisition_price`/`replacement_price` int ≥ 0; `acquired_at` date ≤ today; `notes` max 1000. **Tidak** menerima `circulation_status`, `condition`, `label_status`, `book_id`, `copy_code`, `ulid` (ada endpoint/guard sendiri; mass assignment diblokir `$fillable`).

Error: `409 COPY_TERMINAL` bila `retired`; `422`; `404 COPY_NOT_FOUND`.

Catatan: perubahan `replacement_price` dicatat di `audit_logs` (`copy.price_changed`) karena memengaruhi denda. **[ASUMSI]**

#### 7.3.6 `PUT /api/staff/book-copies/{id}/condition`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::update` |
| Transaksi | ya — `lockForUpdate`, update + event (+ audit bila turun ≥ 2) |
| Idempoten | ya bila kondisi target sama (200, tanpa event baru) |

```json
{ "condition": "poor", "reason": "Sampul sobek ditemukan saat inspeksi", "photos": ["storage/copies/12/before.jpg"] }
```

Validasi:
- `condition` required in enum
- `reason` required, min 10 karakter
- Penurunan ≥ 2 tingkat → `photos` wajib min 1 (CD-02)

Efek: `book_copies.condition`, event `condition_changed`. Bila `damaged` → `circulation_status` menjadi `maintenance` (CD-03).

Error: `422 CONDITION_REQUIRED` (kosong), `422 REASON_REQUIRED`, `422 PHOTOS_REQUIRED`, `409 INVALID_TRANSITION` (`retired`), `409 COPY_TERMINAL`, `503 LOCK_TIMEOUT`.

Catatan: `photos[]` maks 5, ≤ 2 MB, mime `image/jpeg,image/png`.

#### 7.3.7 `PUT /api/staff/book-copies/{id}/location`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::update` |
| Transaksi | ya — `lockForUpdate` + event |
| Idempoten | ya bila `location_id` sama (200) |

```json
{ "location_id": 5, "reason": "Relokasi rak fiksi" }
```

Validasi: `location_id` nullable + exists + `is_active = true`; `reason` required min 10, max 255.

Efek: event `location_changed` dengan `metadata: {"from_location_id":3,"to_location_id":5}`.

Error: `422 REASON_REQUIRED`; `422` bila lokasi nonaktif; `409 COPY_TERMINAL`.

#### 7.3.8 `PUT /api/staff/book-copies/{id}/label`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::update` |
| Transaksi | ya — `lockForUpdate` + event |
| Idempoten | ya bila status sama |

```json
{ "label_status": "applied" }
```

Validasi: `label_status` in enum; transisi label mengikuti LB-01..LB-04:

| Dari | Ke | Boleh |
|---|---|---|
| `pending` | `printed` | ya |
| `printed` | `applied` | ya |
| `applied` | `damaged` | ya |
| `damaged` | `printed` | ya |
| `applied` | `printed` | **tidak** (melanggar LB-03) |
| `pending` | `applied` | **tidak** (harus lewat `printed`) |

Efek: event `label_applied` (ke `applied`) atau `label_printed` (ke `printed`); bila `applied` pada eksemplar `pending_label` dengan kondisi baik → `available` (T-02).

Error: `409 INVALID_TRANSITION`; `409 COPY_TERMINAL`.

#### 7.3.9 `POST /api/staff/book-copies/{id}/retire`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `admin-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::retire` **dan** middleware `admin-only` |
| Transaksi | ya — `lockForUpdate` + event + audit + rekalkulasi stok |
| Idempoten | ya bila sudah `retired` → 200 dengan data sama |

**Admin only.**

```json
{ "reason": "Rusak berat, tidak ekonomis diperbaiki" }
```

Validasi: `reason` required min 10 karakter. Ditolak bila `circulation_status IN ('on_loan','reserved')` → `INVALID_TRANSITION` 409 (harus diselesaikan dulu).

Efek: `circulation_status = retired`, `retired_at`, `retired_reason`; `books.stock` dikurangi 1 via observer; event + audit log.

Error: `403 ADMIN_ONLY`; `422 REASON_REQUIRED`; `409 INVALID_TRANSITION`; `409 COPY_TERMINAL`; `503 LOCK_TIMEOUT`.

#### 7.3.10 `POST /api/staff/book-copies/{id}/mark-lost`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `admin-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::markLost` |
| Transaksi | ya — `lockForUpdate` + event + audit + stok |
| Idempoten | ya bila sudah `lost` → 200 |

**Admin only.**

```json
{ "reason": "Tidak ditemukan pada 2 sesi inspeksi berturut-turut", "confirmed_by_inspection_ids": [4, 7] }
```

Validasi: `reason` required; bila status `on_loan` → gunakan endpoint pengembalian dengan `outcome=lost` + denda, bukan endpoint ini. `confirmed_by_inspection_ids[]` opsional, tiap id exists di `copy_inspections` milik eksemplar ini.

Efek: `circulation_status = lost`, `lost_reported_at`, event `lost_confirmed`, stok, audit. **Tidak** membuat `fine_cases` (tidak ada member bertanggung jawab).

Error: `403 ADMIN_ONLY`; `409 INVALID_TRANSITION` (`on_loan`, `retired`); `422 REASON_REQUIRED`; `409 COPY_TERMINAL`.

#### 7.3.11 `POST /api/staff/book-copies/{id}/mark-found`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `admin-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::markFound` |
| Transaksi | ya — `lockForUpdate` + event + audit + stok |
| Idempoten | ya bila bukan `lost` (409) / sudah `available` (200) |

**Admin only.**

```json
{ "reason": "Ditemukan di rak lantai 2", "condition": "fair", "location_id": 5 }
```

Validasi: `reason` required; hanya berlaku bila `circulation_status = lost`; `condition` opsional (bila kondisi `poor`/`damaged` → hasil `maintenance`, bukan `available`).

Efek: event `found`, `lost_reported_at = null`, stok naik.

Error: `409 INVALID_TRANSITION`; `422 REASON_REQUIRED`; `403 ADMIN_ONLY`.

#### 7.3.12 `DELETE /api/staff/book-copies/{id}`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `admin-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::delete` |
| Transaksi | ya — cek histori + delete + audit |
| Idempoten | tidak (hapus kedua → 404) |

**Admin only.** Hanya diizinkan bila:
- `borrowings` count = 0 **dan**
- `book_copy_events` hanya berisi `created` (≤ 1) **dan**
- dibuat < 24 jam lalu

Selain itu → `409 COPY_HAS_HISTORY`, arahkan ke retire.

Error: `403 ADMIN_ONLY`; `409 COPY_HAS_HISTORY`; `404 COPY_NOT_FOUND`.

Catatan: hard delete hanya untuk salah input. Histori tidak boleh hilang (P-4), karena itu syaratnya ketat dan bukan soft delete.

#### 7.3.13 `GET /api/staff/book-copies/{id}/events`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `BookCopyPolicy::view` |
| Transaksi | tidak |
| Idempoten | ya |

Query: `event_type` (CSV), `from`/`to` (tanggal), `page` (default 1), `per_page` (default 20, maks 100).

Respons `data[]`:

```json
{
  "id": 901,
  "event_type": "returned",
  "from_status": "on_loan",
  "to_status": "available",
  "from_condition": "good",
  "to_condition": "fair",
  "actor_id": 2,
  "actor_role": "petugas",
  "reason": null,
  "metadata": { "inspection": { "completeness": true }, "photos": ["copies/12/return-20261115143022-a7f3c1.jpg"] },
  "created_at": "2026-11-15T14:30:22Z"
}
```

Error: `404 COPY_NOT_FOUND`; `422` filter tidak valid.

Catatan DP-2: `actor_id` dikembalikan, **bukan** nama; nama di-resolve terpisah oleh UI (khusus staff). Tidak ada endpoint mutasi event (append-only).

#### 7.3.14 `GET /api/staff/locations`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `StaffAccess::isStaff` (tidak ada `LocationPolicy` — **[ASUMSI]**) |
| Transaksi | tidak |

Query: `is_active` (bool), `parent_id`, `search`, `page`/`per_page` (default 50, maks 100).

Respons:

```json
{ "id": 3, "code": "A-01-03", "name": "Rak Fiksi Lantai 1", "parent_id": 1, "is_active": true, "copies_count": 24 }
```

Error: `503 FEATURE_DISABLED`.

#### 7.3.15 `POST /api/staff/locations`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | staff |
| Transaksi | ya (single insert) |
| Idempoten | tidak; unique `code` |

```json
{ "code": "A-01-04", "name": "Rak Fiksi Lantai 1 (lanjutan)", "parent_id": 1, "description": null }
```

Validasi: `code` required max 20 unique; `name` required max 100; `parent_id` nullable exists; `description` max 500.

Error: `422` (duplikat `code`); `503 FEATURE_DISABLED`.

#### 7.3.16 `PUT /api/staff/locations/{id}`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | staff |
| Transaksi | ya |
| Idempoten | ya |

Body sama dengan §7.3.15 (semua opsional). Validasi tambahan: `parent_id` tidak boleh dirinya sendiri atau turunannya (cegah siklus).

Error: `422`; `404`; `409` bila siklus parent.

#### 7.3.17 `DELETE /api/staff/locations/{id}`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `admin-only`, `book-copy-enabled` |
| Otorisasi | `admin-only` |
| Transaksi | ya |
| Idempoten | ya bila sudah nonaktif (200) |

Perilaku: bila lokasi masih punya eksemplar → `is_active = false` (200, bukan hapus). Bila tidak punya eksemplar dan tidak punya child → hard delete. Selain itu → `409`.

Error: `403 ADMIN_ONLY`; `409` (punya child/eksemplar dan tidak bisa dinonaktifkan — **[ASUMSI]**).

#### 7.3.18 `GET /api/staff/scan/resolve`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | staff |
| Transaksi | tidak |
| Idempoten | ya |

Query: `?code=PIP-EX-0007-0003` atau `?payload=<urlencoded JSON>` (salah satu wajib).

Resolver menerima:

| Format | Contoh | Hasil |
|---|---|---|
| **Baru** | `PIP-EX-0007-0003` | `BookCopy` |
| **Baru (JSON)** | `{"t":"copy","c":"PIP-EX-0007-0003","v":1}` | `BookCopy` |
| **Lama (JSON)** | `{"type":"book","id":7,"isbn":"...","title":"..."}` | `Book` + daftar eksemplar `available` |
| **Lama (member)** | `{"type":"member","id":3,"member_id":"M-003"}` | `Member` |
| **URL** | `https://.../c/PIP-EX-0007-0003` | `BookCopy` |

Normalisasi input manual: uppercase, buang spasi & `-` untuk pencocokan, `O→0`, `I/L→1`.

```php
function normalizeCopyCode(string $raw): string
{
    $s = strtoupper(trim($raw));
    $s = preg_replace('/\s+/', '', $s);

    // toleransi salah baca
    $s = str_replace(['O', 'Q'], '0', $s);
    $s = str_replace(['I', 'L'], '1', $s);   // hanya pada segmen numerik

    // buang pemisah, lalu susun ulang
    $s = preg_replace('/[^A-Z0-9]/', '', $s);

    // cocokkan ke PIP EX XXXX XXXX
    if (preg_match('/^PIPEX(\d{4})(\d{4})$/', $s, $m)) {
        return "PIP-EX-{$m[1]}-{$m[2]}";
    }

    return $raw;
}
```

Diterapkan di `QrResolverService`. Tidak diterapkan pada payload JSON.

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

Error: `404 COPY_NOT_FOUND`; `422` bila `code`/`payload` kosong atau format tidak dikenali; `503 FEATURE_DISABLED`.

Catatan: `warnings` dapat memuat `legacy_qr_format` dan `legacy_member_qr_contains_password` (SEC-01/SEC-02). Payload member dengan `password` **tidak** mengembalikan password.

#### 7.3.19 `POST /api/staff/scan/checkout`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | staff |
| Transaksi | ya — satu transaksi, lock `book_copies` urut `id ASC`, lalu `borrowings` |
| Idempoten | ya bila semua `copy_code` sudah `on_loan` untuk `member_id` sama → 200 |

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

Tambahan validasi input: `copy_codes[]` maks 10, tiap kode cocok `^PIP-EX-\d{4}-\d{4}$` setelah normalisasi; `condition_out` in enum; `override_reason` max 255 (wajib bila melanggar aturan 3).

Respons `201`:

```json
{
  "loan_batch_id": "01JCV4A2B3C4D5E6F7G8H9J0KM",
  "borrowings": [ { "id": 91, "book_copy_id": 12, "copy_code": "PIP-EX-0007-0003", "due_date": "2026-11-29" } ],
  "member": { "id": 3, "name": "Budi" }
}
```

Error: `BATCH_PARTIAL_FAILURE` (409) dengan `errors.failed_index` dan `errors.reason`; `403 MEMBER_HAS_FINES`; `422 MEMBER_LIMIT_REACHED`; `409 DUPLICATE_TITLE`; `409 COPY_NOT_AVAILABLE`; `409 COPY_LABEL_NOT_APPLIED`; `409 COPY_RESERVED_FOR_OTHER_MEMBER`; `409 COPY_ALREADY_ON_LOAN`; `404 COPY_NOT_FOUND`; `503 LOCK_TIMEOUT`.

Catatan: semua atau tidak sama sekali. `loan_batch_id` (ULID) dibuat server dan dikembalikan agar klien bisa merujuk batch tanpa `idempotency_keys`.

#### 7.3.20 `POST /api/staff/scan/checkin`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | staff |
| Transaksi | ya — `book_copies` + `borrowings` + `fine_cases` + event |
| Idempoten | ya bila borrowing sudah `returned` → 200 dengan data sama |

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

Error: `422 CONDITION_REQUIRED`; `422 PHOTOS_REQUIRED`; `409 INVALID_TRANSITION` (mis. eksemplar `maintenance`); `404 COPY_NOT_FOUND`; `409 COPY_TERMINAL`; `503 LOCK_TIMEOUT`.

Catatan: `condition_in = damaged` → eksemplar menjadi `maintenance`, bukan `available`.

#### 7.3.21 `GET /api/staff/inspections`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `InspectionPolicy::execute` (staff) |
| Transaksi | tidak |

Query: `status` (`draft,in_progress,completed,completed_with_gaps,cancelled`), `scope_type`, `assigned_to`, `from`/`to` (`scheduled_date`), `page`/`per_page` (default 15, maks 50).

Respons `data[]`: `id`, `code`, `name`, `scope_type`, `status`, `scheduled_date`, `assigned_to`, `progress { target_total, scanned, pending }`.

Error: `503 FEATURE_DISABLED`.

#### 7.3.22 `POST /api/staff/inspections`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `admin-only`, `book-copy-enabled` |
| Otorisasi | `InspectionPolicy::create` (admin) |
| Transaksi | ya — hitung `target_total` sekali di awal |
| Idempoten | tidak |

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

Validasi: `name` required max 150; `scope_type` in (`all`,`location`,`category`); `scope_location_id` required bila `scope_type=location`; `assigned_to` exists di `users` dengan role staff; `scheduled_date` date.

Efek: `code = INS-{YYYY}-{seq:04}`; `status = draft`; `metadata.target_total` diisi hasil hitung (bukan dihitung ulang saat progress).

Error: `403 ADMIN_ONLY`; `422`; `503 FEATURE_DISABLED`.

#### 7.3.23 `GET /api/staff/inspections/{id}`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `InspectionPolicy::execute` |
| Transaksi | tidak |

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

Error: `404`; `503 FEATURE_DISABLED`.

Catatan: progres dihitung dari `COUNT` berkondisi, bukan load semua baris.

#### 7.3.24 `POST /api/staff/inspections/{id}/start`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `InspectionPolicy::execute` |
| Transaksi | ya — `lockForUpdate` pada `inspection_sessions` |
| Idempoten | ya bila sudah `in_progress` → 200 |

Body: kosong.

Validasi: hanya `draft → in_progress`; `scheduled_date` tidak menghalangi (boleh mulai lebih awal).

Efek: `status = in_progress`, `started_at = now()`.

Error: `409 INSPECTION_ALREADY_COMPLETED`; `409` bila `cancelled`; `503 LOCK_TIMEOUT`.

#### 7.3.25 `POST /api/staff/inspections/{id}/scan`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `InspectionPolicy::execute` |
| Transaksi | ya (upsert satu baris) |
| Idempoten | ya — `UNIQUE(session, copy)` → upsert |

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
- `location_observed_id` opsional, exists + aktif.

Error: `409 INSPECTION_NOT_IN_PROGRESS`; `409 INSPECTION_ALREADY_COMPLETED`; `409 INVALID_INSPECTION_RESULT`; `404 COPY_NOT_FOUND`; `422`.

Catatan: scan **tidak** mengubah `circulation_status` eksemplar. `last_inspected_at` diperbarui pada eksemplar.

#### 7.3.26 `POST /api/staff/inspections/{id}/complete`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `InspectionPolicy::complete` (**staff**, HI-2) |
| Transaksi | ya — `lockForUpdate` pada sesi + agregasi |
| Idempoten | ya bila sudah `completed*` → 200 |

Bila `pending > 0` → status `completed_with_gaps` (bukan `completed`), dan daftar `not_inspected` disimpan. **Tidak** mengubah status eksemplar apa pun (E-20, BR-INSP-03).

Respons:

```json
{
  "id": 4, "status": "completed_with_gaps",
  "progress": { "target_total": 120, "scanned": 87, "pending": 33 },
  "not_inspected_count": 33
}
```

Error: `409 INSPECTION_NOT_IN_PROGRESS`; `409 INSPECTION_ALREADY_COMPLETED`; `503 LOCK_TIMEOUT`.

Catatan: penandaan `needs_investigation` dilakukan command `inspections:flag-missing` (2 sesi berturut), bukan endpoint ini.

#### 7.3.27 `GET /api/staff/inspections/{id}/missing`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `InspectionPolicy::execute` |
| Transaksi | tidak |

Query: `include=never_scanned` (bool), `page`/`per_page` (default 20, maks 100).

Respons `data[]`: eksemplar dengan `result=not_found` (dan opsional yang belum pernah discan), masing-masing `copy_code`, `book.title`, `location.code`, `last_inspected_at`, `needs_investigation`.

Error: `404`; `503 FEATURE_DISABLED`.

Catatan: proses inspeksi (target, hasil, penutupan sesi, SOP) di `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` §3; pemeriksaan saat pengembalian di §4.

#### 7.3.28 `GET /api/staff/maintenance`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `MaintenancePolicy::update` (staff) |
| Transaksi | tidak |

Query: `status` (CSV), `severity`, `book_copy_id`, `from`/`to`, `page`/`per_page` (default 15, maks 50).

Respons `data[]`: `id`, `book_copy_id`, `copy_code`, `source`, `severity`, `status`, `action`, `estimated_cost`, `actual_cost`, `opened_at`, `completed_at`.

Error: `503 FEATURE_DISABLED`.

#### 7.3.29 `POST /api/staff/maintenance`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `MaintenancePolicy::create` |
| Transaksi | ya — insert kasus + ubah status eksemplar + event |
| Idempoten | tidak; kasus duplikat untuk eksemplar sama sebaiknya ditolak |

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

Validasi: `book_copy_id` exists; `source` in (`inspection`,`return`,`report`,`manual`); `severity` in (`minor`,`moderate`,`severe`); `description` max 1000; `estimated_cost` int ≥ 0; `photo_before` path relatif.

Efek: eksemplar → `maintenance` (bila belum), event `maintenance_opened`.

Error: `409 MAINTENANCE_INVALID_STATE` (sudah ada kasus terbuka); `409 INVALID_TRANSITION` (eksemplar `on_loan`/`reserved`/`retired`); `422`.

#### 7.3.30 `PUT /api/staff/maintenance/{id}`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `MaintenancePolicy::update` |
| Transaksi | ya |
| Idempoten | ya |

Body: subset `severity`, `description`, `estimated_cost`, `vendor`, `pic_user_id`, `status` (`assessed`, `in_progress`).

Validasi: transisi status hanya `reported → assessed → in_progress`; `in_progress` wajib `pic_user_id`; tidak boleh melompat ke `completed` (gunakan `close`).

Error: `409 MAINTENANCE_INVALID_STATE`; `422`; `404`.

#### 7.3.31 `POST /api/staff/maintenance/{id}/close`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` (+ `admin-only` bila `action=retire`) |
| Otorisasi | `MaintenancePolicy::close`; `writeOff` untuk `action=retire` |
| Transaksi | ya — kasus + eksemplar + event |
| Idempoten | ya bila kasus sudah `completed` dan aksi sama → 200 |

```json
{ "action": "repair_internal", "actual_cost": 20000, "photo_after": "...", "restore_to_available": true }
```

Bila `restore_to_available = true` → eksemplar → `available`. Bila `action = retire` → **admin only**.

Validasi: `action` in (`repair_internal`,`repair_external`,`replace`,`retire`); `actual_cost` int ≥ 0; `photo_after` opsional; `restore_to_available` hanya boleh `true` bila `condition` ∈ (`excellent`,`good`,`fair`) — bila `poor`/`damaged`, eksemplar tetap `maintenance`.

Error: `409 MAINTENANCE_INVALID_STATE`; `403 ADMIN_ONLY` (`action=retire`); `409 INVALID_TRANSITION`; `422`.

Catatan: `action=retire` menulis event `retired` + audit, bukan `maintenance_closed` saja. Alur perawatan lengkap: `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` §5; buku rusak/hilang/tidak layak pakai: §6.

#### 7.3.32 `GET /api/staff/labels/batch`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `LabelPrintPolicy::print` |
| Transaksi | tidak |
| Idempoten | ya (read) |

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

Validasi: `book_id` **atau** `copy_ids` wajib salah satu; `copy_ids` maks 100 **[ASUMSI]**; `size` in (`8x5`,`7x4`); eksemplar `retired` tidak dicetak.

Error: `422`; `503 FEATURE_DISABLED`.

Catatan: endpoint mengembalikan **data**, bukan PDF (ADR-006). Tata letak: `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §9.4 (stiker) dan §9.7 (alur cetak).

#### 7.3.33 `POST /api/staff/labels/reprint`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `book-copy-enabled` |
| Otorisasi | `LabelPrintPolicy::reprint` |
| Transaksi | ya — update `label_status` + `print_count` + event |
| Idempoten | tidak (menaikkan `print_count`), tapi aman diulang |

```json
{ "copy_ids": [12, 13], "reason": "stiker rusak" }
```

Validasi: `copy_ids` required array maks 100; `reason` wajib bila minimal satu eksemplar sudah pernah dicetak (max 255).

Efek: `label_status` mengikuti matriks status cetak ulang (`pending`/`damaged`/`printed` → `printed`; `applied` **tetap** `applied`), event `label_reprinted`, `print_count++`. **Tidak** membuat kode baru (BR-LABEL-02). `print_count > 3` → tulis `audit_logs`.

Error: `422 REASON_REQUIRED`; `422`; `404`; `503 FEATURE_DISABLED`.

Catatan: nama endpoint dipertahankan demi kompatibilitas dokumen, maknanya "catat cetak". Nama yang lebih jelas: `POST /staff/labels/mark-printed` — tidak diambil sekarang untuk menghindari dua route dengan perilaku sama.

#### 7.3.34 `GET /api/staff/copy-audit`

| | |
|---|---|
| Auth | `auth:sanctum`, `staff-only`, `admin-only`, `book-copy-enabled` |
| Otorisasi | `admin-only` |
| Transaksi | tidak |
| Idempoten | ya |

Query: `action` (CSV), `entity_type`, `entity_id`, `actor_id`, `from`/`to`, `page`/`per_page` (default 20, maks 100).

Respons `data[]`: `id`, `actor_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `before`, `after`, `reason`, `ip_address`, `user_agent`, `created_at`.

Error: `403 ADMIN_ONLY`; `422`; `503 FEATURE_DISABLED`.

Catatan: read-only. Tidak ada endpoint untuk mengubah/menghapus `audit_logs` (append-only, §11.4).

### 7.4 Endpoint lama yang diubah (aditif)

#### 7.4.1 `GET /api/books` dan `GET /api/books/{id}`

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

`stock`, `borrowed_count`, `available_stock` **tetap ada** dengan nama field yang sama → mobile & web lama tidak pecah. Semantiknya: `stock` = kolom cache (`03-DATABASE-AND-MIGRATION-DESIGN.md` §5), `borrowed_count` = `COUNT(circulation_status IN ('on_loan','reserved'))`, `available_stock` = `COUNT(circulation_status = 'available')`. Ketiganya dihitung dari `book_copies`, jadi `available_stock ≠ stock - borrowed_count` ketika ada eksemplar `maintenance`/`lost`/`pending_label`. Itu disengaja.

**[CR-3]** Kondisi aktual `Book.php:98` menghitung `available_stock = max(0, stock - borrowed_count)`. Setelah ada eksemplar `maintenance`/`lost`/`pending_label`, identitas itu **tidak lagi benar**. Accessor harus diubah di F2, bukan Tahap 9; bila ditunda, seluruh periode dual-write menghasilkan angka salah. Dampak berantai: `BorrowingController.php:141`, `Mobile\BorrowingController.php:160`, `ReportController.php:179`, `BorrowingObserver.php:24`.

#### 7.4.2 `POST /api/books` dan `PUT /api/books/{id}`

- `isbn` → `nullable|string|max:20` (tidak lagi `required|unique`)
- `stock` → **diabaikan** bila `book_copy_enabled = true`; bila dikirim, hanya dipakai sebagai `quantity` awal untuk membuat eksemplar
- Tambah `edition`, `internal_ref`

Error baru: `422` bila `stock` negatif; tidak ada kode mesin baru. Perubahan `isbn` dicatat `audit_logs` (`isbn.changed`, wajib `reason`).

#### 7.4.3 `GET /api/books/{id}/qr-code`

Tambah query opsional `?copy_id=12`:
- tanpa `copy_id` → payload lama (backward-compatible)
- dengan `copy_id` → payload eksemplar

Payload lama (dari `BookController::qrCode()` 160-165) tetap: `{"type":"book","id":7,"isbn":"...","title":"..."}`. Payload eksemplar: `PIP-EX-0007-0003`.

#### 7.4.4 `POST /api/borrowings`

- `book_id` tetap diterima (kompatibel)
- tambah `book_copy_id` opsional
- bila `book_copy_id` tidak dikirim → service memilih eksemplar `available` deterministik (urut `copy_code`)
- pemilihan berjalan **di dalam transaksi** dengan `lockForUpdate` pada baris `book_copies`; eksemplar langsung menjadi `reserved` + `reserved_until` (BL-01). Tanpa ini dua request bersamaan bisa memilih eksemplar yang sama.

**[GAP]** Idempotensi `POST /borrowings` (lama) belum ada — tambah `Idempotency-Key` opsional (`09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §5). Tanpa itu, retry klien bisa membuat dua baris `pending`; unique `active_copy_id` membatasi pada satu eksemplar, tetapi tidak mencegah dua request untuk dua eksemplar berbeda.

#### 7.4.5 `POST /api/borrowings/{id}/return`

- `book_condition` tetap diterima. `good|fair|poor|damaged` dipetakan ke `condition_in`; `lost` dipetakan ke `outcome=lost` (bukan `condition_in`)
- tambah `outcome`, `inspection` opsional & `photos`
- `decrement('stock')` dihapus

Pemetaan legacy (ADR-011):

| `book_condition` (lama) | Baru |
|---|---|
| `good` / `fair` / `poor` / `damaged` | `condition_in` = nilai yang sama |
| `lost` | `outcome = 'lost'`, `condition_in = null` |

#### 7.4.6 `POST /api/borrowings/scan-borrow` dan `scan-return`

- `qr_data` kini melalui `QrResolverService`
- tetap menerima payload lama
- `scan-return` **wajib** mencocokkan `member_id` (memperbaiki C-12)

Kondisi aktual: `BorrowingController::scanReturn()` 576-578 mencari pinjaman aktif hanya dari `book_id` → bisa mengembalikan pinjaman milik member lain (SEC-07). Guard baru: `book_copy_id` dari QR + `member_id` dari request harus cocok dengan `borrowings` aktif; bila tidak → `409 INVALID_TRANSITION`.

#### 7.4.7 `GET /api/mobile/catalog/{id}`

Tambah `available_copies` dan `copies_summary`. **Tidak** mengekspos `copy_code`, `location`, atau histori.

### 7.5 Endpoint mobile baru

| Method | Path | Fungsi |
|---|---|---|
| GET | `/api/mobile/catalog/{id}/availability` | Jumlah tersedia (tanpa detail eksemplar) |

```json
{ "book_id": 7, "total_copies": 5, "available_copies": 3, "is_available": true }
```

Tidak ada endpoint mobile yang mengembalikan `copy_code` — member tidak perlu tahu identitas unit.

Auth: publik (sama dengan katalog), rate limit 60/menit. Error: `404` bila buku tidak ada; tidak ada `FEATURE_DISABLED` (endpoint ini harus tetap jalan saat flag off — **[ASUMSI]**, fallback ke `stock`).

### 7.6 Matriks error kanonik

| Kode | HTTP | Arti | Muncul di | Retryable | Aksi klien |
|---|---|---|---|---|---|
| `COPY_NOT_FOUND` | 404 | `copy_code` tidak dikenal | resolve, checkin, inspection scan | tidak | Periksa kode, ulangi scan / input manual |
| `COPY_NOT_AVAILABLE` | 409 | Status bukan `available` | checkout, reserve | ya (setelah refresh) | Muat ulang data, pilih eksemplar lain |
| `COPY_ALREADY_ON_LOAN` | 409 | Sedang dipinjam (dari error 1062 `uq_borrowings_active_copy`) | checkout | ya (setelah refresh) | Muat ulang data |
| `COPY_RESERVED_FOR_OTHER_MEMBER` | 409 | Reservasi milik member lain | checkout | tidak | Pilih eksemplar lain |
| `COPY_LABEL_NOT_APPLIED` | 409 | Stiker belum ditempel | checkout | tidak | Tempel stiker, ulangi |
| `COPY_TERMINAL` | 409 | Sudah `retired` | semua transisi | tidak | Tidak ada aksi; eksemplar keluar koleksi |
| `COPY_HAS_HISTORY` | 409 | Hapus ditolak karena ada histori | delete | tidak | Gunakan `retire` |
| `INVALID_TRANSITION` | 409 | Transisi tidak diizinkan | semua transisi | ya (setelah refresh) | Muat ulang, ikuti status saat ini |
| `INVALID_INSPECTION_RESULT` | 409 | Hasil inspeksi tidak sah untuk status eksemplar | inspection scan | tidak | Gunakan `skipped` |
| `CONDITION_REQUIRED` | 422 | `condition_in` kosong | checkin | tidak | Isi kondisi |
| `REASON_REQUIRED` | 422 | Alasan wajib | retire, mark-lost, condition, location | tidak | Isi alasan ≥ 10 karakter |
| `PHOTOS_REQUIRED` | 422 | Foto bukti wajib | condition (turun ≥2), checkin | tidak | Unggah minimal 1 foto |
| `MEMBER_LIMIT_REACHED` | 422 | Kuota pinjam | checkout | tidak | Kembalikan buku lain |
| `MEMBER_HAS_FINES` | 403 | Tunggakan | checkout | tidak | Selesaikan denda |
| `DUPLICATE_TITLE` | 409 | Judul sama sudah dipinjam | checkout, mobile request | tidak | Kembalikan dulu |
| `BATCH_PARTIAL_FAILURE` | 409 | Satu item gagal → rollback | bulk, checkout multi | tidak (perbaiki item) | Baca `errors.failed_index` |
| `INSPECTION_NOT_IN_PROGRESS` | 409 | Sesi belum dimulai | inspection scan/complete | tidak | Panggil `start` |
| `INSPECTION_ALREADY_COMPLETED` | 409 | Sesi sudah selesai | inspection scan | tidak | Buat sesi baru |
| `MAINTENANCE_INVALID_STATE` | 409 | Status kasus tidak mendukung aksi | maintenance update/close | tidak | Muat ulang kasus |
| `ADMIN_ONLY` | 403 | Route `admin-only` | semua endpoint `admin-only` | tidak | Minta admin |
| `LOCK_TIMEOUT` | 503 | Lock/deadlock | semua transaksi (retry setelah `Retry-After`) | ya | Retry setelah `Retry-After` (1 detik) |
| `FEATURE_DISABLED` | 503 | `book_copy_enabled = false` | semua endpoint baru bila flag off | tidak | Hubungi admin |
| `VALIDATION_FAILED` | 422 | Validasi `FormRequest` gagal (kode mesin untuk kelas "Validasi") | *(kode tambahan \[GAP\], belum ada di sumber)* | tidak | Perbaiki field sesuai `errors` |
| `INTERNAL_ERROR` | 500 | Kegagalan sistem tak terduga | *(kode tambahan \[GAP\], belum ada di sumber)* | ya | Laporkan `X-Request-Id` |

> **[GAP] HI-7:** temuan HI-7 (`09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §4.2) menyatakan katalog kanonik berisi **24** kode, tetapi tabel API sumber hanya memuat **22** baris. Dua baris terakhir (`VALIDATION_FAILED`, `INTERNAL_ERROR`) ditambahkan di sini untuk menutup kelas error "Validasi" dan "Sistem" di §8.1 yang sebelumnya tidak punya kode mesin. **[PERLU KEPUTUSAN PEMILIK]**: terima dua kode ini sebagai bagian katalog, atau kurangi klaim HI-7 menjadi 22.

> Tabel ini adalah **katalog kanonik**. Dokumen backend, integrasi, dan observability merujuk ke sini; jangan menambah kode baru di dokumen lain tanpa menambahkannya di sini.

### 7.7 Rate limiting

| Grup | Limit | Alasan |
|---|---|---|
| `staff/scan/*` | 120/menit per user | Scan cepat, tapi cegah loop |
| `staff/book-copies/bulk` | 10/menit | Berat |
| `staff/labels/*` | 30/menit | |
| `mobile/catalog/*/availability` | 60/menit | |

Implementasi: `RateLimiter::for()` di `AppServiceProvider` (sudah ada file-nya). Kondisi aktual: hanya `auth-login`, `auth-register`, `auth-otp` yang terdaftar — tidak ada rate limit pada endpoint scan/borrow (SEC-08).

Tambahan yang disarankan **[ASUMSI]**:

| Grup | Limit | Alasan |
|---|---|---|
| `staff/book-copies` (write) | 60/menit | Cegah input massal tak sengaja |
| `staff/inspections/*/scan` | 300/menit | Inspeksi 120 target dalam < 30 menit |
| `staff/copy-audit` | 30/menit | Query berat |

Respons saat limit: `429` dengan header `Retry-After`. **[GAP]** `429` tidak ada di katalog kode mesin karena bukan error domain; bentuknya mengikuti `errorResponse` tanpa `errors.code`.

### 7.8 Kompatibilitas klien

| Klien | Dampak |
|---|---|
| Mobile versi lama | Tidak terpengaruh — `stock`/`available_stock` tetap ada |
| Mobile versi baru | Bisa memakai `available_copies`; tidak butuh endpoint eksemplar |
| Web lama | Tidak terpengaruh |
| Web baru | Memakai endpoint `staff/*` baru |

Tidak ada endpoint yang dihapus. Tidak ada perubahan nama field. Satu-satunya perubahan perilaku: `isbn` tidak lagi wajib.

Matriks verifikasi kompatibilitas (jalankan di `07-TESTING-AND-QUALITY-ASSURANCE.md` §5 dan `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §9):

| Cek | Harapan |
|---|---|
| `GET /api/books` versi lama | Field lama lengkap, tipe sama |
| `POST /api/borrowings` tanpa `book_copy_id` | Sukses, eksemplar dipilih server |
| `POST /api/borrowings/{id}/return` dengan `book_condition=lost` | `outcome=lost`, `condition_in=null` |
| `POST /api/borrowings/scan-return` payload lama | Resolve via `QrResolverService` |
| `GET /api/mobile/catalog/{id}` | Tidak ada `copy_code` |

---

## 8. Taksonomi Error & Exception

### 8.1 Level error, klasifikasi, retryable, alert

| Kelas | Contoh | HTTP | Retryable | Dicatat di audit | Alert |
|---|---|---|---|---|---|
| **Validasi** | field kosong, format salah | 422 | tidak (kecuali diperbaiki) | tidak | tidak |
| **Otorisasi** | bukan admin, bukan pemilik | 403 | tidak | ya (untuk admin-only) | tidak |
| **Tidak ditemukan** | `copy_code` tidak ada | 404 | tidak | tidak | tidak |
| **Konflik status** | eksemplar sudah dipinjam | 409 | ya (setelah refresh) | ya | tidak |
| **Konflik konkurensi** | lock gagal / deadlock | 409 / 503 | ya | ya | ya (deadlock > 10/menit) |
| **Bisnis** | kuota habis, tunggakan | 422 / 403 | tidak | tidak | tidak |
| **Sistem** | DB down, disk penuh | 500 | ya | ya | ya (500 > 1% request) |
| **Konfigurasi** | feature flag off | 503 | tidak | tidak | tidak |

Rujukan silang: `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §9 (klasifikasi & taksonomi error). Bila berbeda, kode di §7.6 yang mengikat klien.

Prinsip:

| # | Prinsip |
|---|---|
| E-1 | Kegagalan transaksi = rollback total. Tidak ada "sebagian tersimpan" |
| E-2 | Setiap error punya **kode mesin** yang stabil, bukan hanya pesan manusia |
| E-3 | Error yang dilihat member berbeda dari error yang dilihat staff (keamanan) |
| E-4 | Semua penolakan transisi dicatat — termasuk yang gagal (untuk investigasi) |
| E-5 | Jangan menelan exception (`catch (\Exception $e) { }`) |
| E-6 | Log tidak boleh memuat token, password, atau data pribadi |

Skenario konkurensi:

| # | Skenario | Perilaku | Kode |
|---|---|---|---|
| C-1 | Dua staff scan eksemplar sama | Satu sukses, satu 409 | `COPY_NOT_AVAILABLE` |
| C-2 | Reservasi kedaluwarsa saat dikonfirmasi | 409, minta refresh | `INVALID_TRANSITION` |
| C-3 | Deadlock MySQL (1213) | Retry otomatis 4× (50/150/400 ms) | — |
| C-4 | Lock timeout (1205) | 503 + `Retry-After: 1` | `LOCK_TIMEOUT` |
| C-5 | Scheduler mengubah status saat staff memproses | Cek ulang dalam transaksi | `INVALID_TRANSITION` |
| C-6 | Bulk gagal di item ke-7 | Rollback semua | `BATCH_PARTIAL_FAILURE` |
| C-7 | Dua `borrowings` aktif untuk satu eksemplar (jalur di luar service) | Unique `uq_borrowings_active_copy` menolak → 409 | `COPY_ALREADY_ON_LOAN` |

### 8.2 Hirarki exception

```
App\Exceptions\DomainException              (abstract, punya $errorCode)
├── BookCopyException
│     ├── CopyNotFoundException             COPY_NOT_FOUND
│     ├── CopyNotAvailableException         COPY_NOT_AVAILABLE
│     ├── CopyAlreadyOnLoanException        COPY_ALREADY_ON_LOAN   (dipetakan dari error 1062 `uq_borrowings_active_copy`)
│     ├── CopyTerminalException             COPY_TERMINAL
│     ├── CopyLabelNotAppliedException      COPY_LABEL_NOT_APPLIED
│     ├── InvalidTransitionException        INVALID_TRANSITION
│     └── CopyHasHistoryException           COPY_HAS_HISTORY
├── CirculationException
│     ├── MemberLimitReachedException       MEMBER_LIMIT_REACHED
│     ├── MemberHasFinesException           MEMBER_HAS_FINES
│     ├── DuplicateTitleException           DUPLICATE_TITLE
│     └── BatchFailedException              BATCH_PARTIAL_FAILURE
├── InspectionException
│     ├── InspectionNotInProgressException  INSPECTION_NOT_IN_PROGRESS
│     ├── InspectionCompletedException      INSPECTION_ALREADY_COMPLETED
│     └── InvalidInspectionResultException  INVALID_INSPECTION_RESULT
└── MaintenanceException
      └── MaintenanceStateException         MAINTENANCE_INVALID_STATE
```

Kode `ADMIN_ONLY`, `FEATURE_DISABLED`, `LOCK_TIMEOUT`, `CONDITION_REQUIRED`, `REASON_REQUIRED`, `PHOTOS_REQUIRED` tidak butuh kelas sendiri: middleware / FormRequest / handler konkurensi. Katalog lengkap ada di §7.6.

Kelas dasar:

```php
abstract class DomainException extends \Exception
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 409,
        public readonly array $context = [],
    ) {
        parent::__construct($message);
    }
}
```

`BookCopyException` konkret (dipakai contoh `checkout()`):

```php
class BookCopyException extends DomainException
{
    public function __construct(string $errorCode, int $status = 409, string $message = null, array $context = [])
    {
        parent::__construct($errorCode, $message ?? __('errors.' . $errorCode), $status, $context);
    }
}
```

**[ASUMSI]** Pesan diambil dari file terjemahan `lang/{locale}/errors.php` agar pesan staff/member bisa berbeda tanpa mengubah kode (§8.5). Bila tidak ingin file baru, pesan hardcoded di exception juga sah — asal satu sumber.

### 8.3 Render terpusat

```php
// bootstrap/app.php -> withExceptions
$exceptions->render(function (DomainException $e, Request $request) {
    if (! $request->expectsJson()) {
        return null;
    }

    return response()->json([
        'success' => false,
        'message' => $e->getMessage(),
        'errors'  => array_merge(
            ['code' => $e->errorCode],
            $e->context
        ),
    ], $e->status);
});
```

Bentuk respons **identik** dengan `ApiResponse::errorResponse()`, hanya menambah `errors.code`.

`ValidationException` juga perlu render seragam (kondisi aktual `withExceptions` masih kosong):

```php
$exceptions->render(function (ValidationException $e, Request $request) {
    return response()->json([
        'success' => false,
        'message' => 'Data yang dikirim tidak valid.',
        'errors'  => array_merge(['code' => 'VALIDATION_FAILED'], $e->errors()),
    ], 422);
});
```

### 8.4 Bentuk respons error

```json
{
  "success": false,
  "message": "Eksemplar sedang dipinjam anggota lain",
  "errors": { "code": "COPY_NOT_AVAILABLE", "copy_code": "PIP-EX-0001-0003" }
}
```

`errors.code` adalah **tambahan**, bukan pengganti `message`. Klien lama tetap aman.

Kunci `errors` yang dipakai (bukan `code`):

| Kunci | Muncul di |
|---|---|
| `copy_code` | `COPY_*` |
| `failed_index` | `BATCH_PARTIAL_FAILURE` |
| `reason` | `BATCH_PARTIAL_FAILURE`, `MAINTENANCE_INVALID_STATE` |
| `field => [pesan]` | `VALIDATION_FAILED`, `*_REQUIRED` |
| `retry_after` | `LOCK_TIMEOUT` (duplikat header `Retry-After`) |

### 8.5 Pesan untuk staff & member

Untuk staff:

| Kode | Pesan |
|---|---|
| `COPY_NOT_AVAILABLE` | "Eksemplar ini sedang dipinjam. Pilih eksemplar lain." |
| `COPY_ALREADY_ON_LOAN` | "Eksemplar ini sudah punya peminjaman aktif. Muat ulang data." |
| `COPY_LABEL_NOT_APPLIED` | "Stiker eksemplar belum ditempel. Tempel stiker terlebih dahulu." |
| `COPY_TERMINAL` | "Eksemplar ini sudah dikeluarkan dari koleksi." |
| `INVALID_TRANSITION` | "Status eksemplar tidak memungkinkan aksi ini. Muat ulang data." |
| `INVALID_INSPECTION_RESULT` | "Eksemplar ini sedang dipinjam/direservasi, jadi tidak bisa ditandai 'tidak ditemukan'. Gunakan 'dilewati'." |
| `MEMBER_LIMIT_REACHED` | "Anggota sudah mencapai batas peminjaman (3 buku)." |
| `MEMBER_HAS_FINES` | "Anggota memiliki tunggakan Rp 15.000. Selesaikan sebelum meminjamkan." |
| `BATCH_PARTIAL_FAILURE` | "Satu eksemplar gagal diproses: PIP-EX-0009-0001 sedang dipinjam. Tidak ada yang tersimpan." |
| `CONDITION_REQUIRED` | "Kondisi buku saat dikembalikan wajib diisi." |
| `PHOTOS_REQUIRED` | "Turun 2 tingkat atau lebih — unggah minimal 1 foto bukti." |
| `REASON_REQUIRED` | "Alasan wajib diisi untuk tindakan ini." |
| `ADMIN_ONLY` | "Aksi ini hanya dapat dilakukan oleh admin." |
| `LOCK_TIMEOUT` | "Sistem sedang sibuk. Coba lagi dalam beberapa detik." |
| `FEATURE_DISABLED` | "Fitur eksemplar belum diaktifkan. Hubungi admin." |

Untuk member:

| Kode | Pesan |
|---|---|
| `MEMBER_HAS_FINES` | "Anda memiliki tunggakan. Silakan selesaikan di menu Denda." |
| `MEMBER_LIMIT_REACHED` | "Anda sudah meminjam jumlah maksimal buku." |
| `COPY_NOT_AVAILABLE` | "Buku ini baru saja dipinjam orang lain. Coba lagi nanti." |
| `DUPLICATE_TITLE` | "Anda masih meminjam buku ini." |

> Member **tidak** menerima `copy_code`, nama peminjam lain, atau detail internal.

---

## 9. Logging, Observability & Health Check

### 9.1 Kanal

| Kanal | Isi | Retensi |
|---|---|---|
| `stack` (default) | Error aplikasi | 14 hari |
| `copy` (baru) | Transisi eksemplar | 30 hari |
| `audit` (baru) | Aksi sensitif | 90 hari |

Konfigurasi di `config/logging.php`.

### 9.2 Format log transisi

```json
{
  "level": "info",
  "channel": "copy",
  "message": "copy.status_changed",
  "context": {
    "copy_id": 12,
    "copy_code": "PIP-EX-0007-0003",
    "from": "reserved",
    "to": "on_loan",
    "actor_id": 2,
    "actor_role": "petugas",
    "borrowing_id": 91,
    "request_id": "req_01JCV...",
    "duration_ms": 43
  }
}
```

### 9.3 Yang tidak boleh masuk log

| Data | Alasan |
|---|---|
| `password`, `token`, `Authorization` header | Kredensial |
| `members.identity_number` | Data pribadi |
| Isi foto | Biner besar |
| Payload QR member lengkap | Bisa memuat data pribadi |

### 9.4 Request ID

Tambahkan middleware yang membuat `request_id` (ULID) per request dan menyertakannya di semua log + header respons `X-Request-Id`. Memudahkan korelasi error dengan laporan pengguna.

```php
class RequestId
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = $request->header('X-Request-Id') ?: (string) Str::ulid();
        $request->attributes->set('request_id', $id);
        Log::shareContext(['request_id' => $id]);

        $response = $next($request);
        $response->headers->set('X-Request-Id', $id);

        return $response;
    }
}
```

**[ASUMSI]** Nama kelas & isi middleware; tidak ada di kode saat ini.

### 9.5 Audit log aplikatif

| Aksi | Ditulis ke | Wajib `reason` |
|---|---|---|
| `copy.created` | `book_copy_events` | tidak |
| `copy.status_changed` | `book_copy_events` | tidak (kecuali manual) |
| `copy.condition_changed` | keduanya bila turun ≥ 2 | ya |
| `copy.location_changed` | `book_copy_events` | ya |
| `copy.retired` | keduanya | ya |
| `copy.lost_confirmed` | keduanya | ya |
| `copy.found` | keduanya | ya |
| `copy.deleted` | `audit_logs` | ya |
| `copy.price_changed` | `audit_logs` | tidak |
| `label.reprinted` | `book_copy_events` | ya |
| `label.mismatch` | keduanya | ya |
| `inspection.completed` | `audit_logs` | tidak |
| `maintenance.closed` | `audit_logs` | tidak |
| `settings.changed` | `audit_logs` | tidak |
| `isbn.changed` | `audit_logs` | ya |

### 9.6 Health check `GET /api/health/copy`

| Endpoint | Isi | Akses |
|---|---|---|
| `GET /api/health` | `{ status, db, cache, queue }` | publik (tanpa detail sensitif) |
| `GET /api/health/copy` | Konsistensi cache stok | admin |

Kondisi aktual: `routes/api.php` hanya punya `GET /api/health` yang mengembalikan `{status, timestamp, version}` — **belum** memeriksa DB/cache/queue. **[GAP]**

```json
{
  "cache_mismatch_books": 0,
  "copies_without_events": 0,
  "duplicate_codes": 0,
  "expired_reservations": 2,
  "stale_investigations": 1,
  "status": "warning"
}
```

Query cache mismatch:

```sql
-- cache mismatch
SELECT b.id
FROM books b
LEFT JOIN (
    SELECT book_id, SUM(circulation_status != 'retired') AS calc
    FROM book_copies GROUP BY book_id
) c ON c.book_id = b.id
WHERE b.stock <> COALESCE(c.calc, 0);
```

Dijalankan oleh `books:recalculate-stock --dry-run` harian dan oleh health check. `status` = `ok` bila semua hitungan 0, `warning` bila ada `expired_reservations`/`stale_investigations`, `error` bila `cache_mismatch_books > 0` atau `duplicate_codes > 0`.

### 9.7 Alert

| Kondisi | Tingkat | Tindakan |
|---|---|---|
| Deadlock > 10/menit | kritis | Periksa urutan lock |
| Lock timeout > 5/menit | tinggi | Periksa transaksi panjang |
| Cache mismatch > 0 | tinggi | Jalankan rekonsiliasi |
| `expired_reservations` > 50 | sedang | Periksa scheduler |
| Error 500 > 1% request | kritis | — |
| `book_copy_events` gagal tulis | kritis | Transaksi harus rollback |

### 9.8 Metrik yang dipantau

| Metrik | Ambang peringatan |
|---|---|
| Waktu respons `POST /staff/scan/checkout` p95 | > 500 ms |
| Waktu respons `GET /staff/book-copies` p95 | > 300 ms |
| Query > 100 ms per request | > 5 per menit |
| Deadlock MySQL | > 0 |
| Selisih cache `books.stock` vs hitung ulang | > 0 |
| Pertumbuhan `book_copy_events` | > 50.000/bulan |

Rekonsiliasi cache dijalankan harian; selisih > 0 memicu peringatan.

### 9.9 Observability yang tidak dipakai

| Alat | Alasan |
|---|---|
| Sentry / Bugsnag | Tidak terpasang; bisa ditambah nanti |
| Prometheus | Infrastruktur, di luar cakupan |
| Distributed tracing | Monolit tunggal, tidak perlu |
| APM komersial | Tidak diminta |

Cukup: log terstruktur + `X-Request-Id` + health check.

### 9.10 Checklist

| # | Item |
|---|---|
| 1 | `DomainException` + subkelas dibuat |
| 2 | Render terpusat di `bootstrap/app.php` |
| 3 | `withDeadlockRetry()` pada operasi transaksional |
| 4 | `innodb_lock_wait_timeout = 5` |
| 5 | Middleware `RequestId` |
| 6 | Kanal log `copy` dan `audit` |
| 7 | `AuditLogger` service |
| 8 | Health check `GET /api/health/copy` |
| 9 | Command rekonsiliasi harian + alert |
| 10 | Tidak ada `catch (\Exception $e) {}` kosong di kode baru |

---

## 10. Integrasi Modul Existing

Prinsip: modul denda, notifikasi, laporan, media, pengaturan **tidak diganti**, hanya diperluas.

| # | Prinsip |
|---|---|
| I-1 | Modul denda tidak diubah strukturnya. Hanya ditambah `fine_cases.book_copy_id` |
| I-2 | Rumus denda yang ada **tidak** diubah (RULE-03) |
| I-3 | Notifikasi memakai `NotificationEventPublisher` yang sudah ada |
| I-4 | Laporan tetap memakai `ReportController`; hanya menambah sumber data |
| I-5 | Media/foto memakai `MediaStorageController` yang sudah ada |
| I-6 | Semua setting baru masuk ke tabel `settings` yang sudah ada |

### 10.1 Denda

**Kondisi aktual:**

| Komponen | File | Perilaku |
|---|---|---|
| Kalkulator | `app/Services/Fines/FineCalculatorService.php` | `buildLateCharge()`, `buildDamageCharge()`, `buildLostCharge()` |
| Manajemen | `app/Services/Fines/FineManagementService.php` | `generateFromReturn()`, `createManualFine()`, `applyManualPayment()`, `syncMemberOutstandingFines()` |
| Model | `FineCase`, `FineCharge`, `FinePayment`, `FineTransaction` | |
| Gateway | `XenditService` (aktif), `MidtransService` (deprecated) | |

`FineCase::create()` di `generateFromReturn()` memakai `origin = 'automatic'`.

**Setting denda yang sudah ada:**

| Key | Default | Dipakai |
|---|---|---|
| `fine_per_day` | 1000 | `buildLateCharge()` |
| `fine_grace_days` | 0 | idem |
| `max_fine_per_book` | (null = tanpa cap) | idem |
| `fine_damage_mode` | `fixed` | `buildDamageCharge()` |
| `fine_damage_percentage` | 50 | idem (mode `percentage`) |
| `fine_damaged` | 50000 | idem (mode `fixed`) |
| `fine_lost_mode` | `replacement_cost` | `buildLostCharge()` |
| `fine_lost` | 100000 | idem (mode `custom` / fallback) |
| `books.replacement_price` | per judul | basis damage & lost |

**Tidak ada setting baru yang wajib.** Semua nilai di atas tetap berlaku.

**Perubahan yang dibutuhkan:**

| # | Perubahan | Sifat |
|---|---|---|
| F-1 | `fine_cases.book_copy_id` (nullable, FK `SET NULL`) | Migration |
| F-2 | `FineManagementService::generateFromReturn()` menerima `?BookCopy` | Signature opsional (backward-compatible) |
| F-3 | `FineCalculatorService` menerima `replacement_price` dari eksemplar bila ada | Prioritas: `book_copies.replacement_price` → `books.replacement_price` → setting |
| F-4 | Denda kerusakan **manual** memakai `createManualFine()` | Tidak ada perubahan service |

**Prioritas harga penggantian:**

```
1. book_copies.replacement_price     (jika diisi — buku langka/berbeda per unit)
2. books.replacement_price           (nilai judul)
3. settings.fine_lost                (fallback global)
```

Alasan: satu judul bisa punya eksemplar edisi berbeda dengan harga berbeda. Accessor `getEffectiveReplacementPriceAttribute()` mengimplementasikan urutan ini.

**Alur denda saat pengembalian (target):**

```
POST /staff/scan/checkin
  │
  ├─ hitung denda keterlambatan  → FineCalculatorService::buildLateCharge()
  │     (otomatis, tidak bisa diedit staff)
  │
  ├─ denda kerusakan             → HANYA bila staff mengisi nominal
  │     (BR-CIRC-07: tidak pernah dihitung otomatis)
  │
  ├─ bila outcome = 'lost'      → buildLostCharge() otomatis
  │     (kehilangan adalah fakta, bukan penilaian; condition_in tidak diisi)
  │
  └─ DB::transaction
        borrowings → returned
        book_copies → available | maintenance | lost
        fine_cases (bila ada charge)
        fine_charges
        book_copy_events
```

**Matriks denda per `outcome`:**

| `outcome` | `condition_in` | Denda keterlambatan | Denda kerusakan | Denda kehilangan |
|---|---|---|---|---|
| `returned` | `excellent` / `good` / `fair` | otomatis | tidak | tidak |
| `returned` | `poor` | otomatis | **manual** (staff isi) | tidak |
| `returned` | `damaged` | otomatis | **manual** (staff isi) | tidak |
| `lost` | **NULL** (wajib kosong) | otomatis | tidak | **otomatis** (`replacement_price`) |

> `lost` **bukan** nilai `condition_in`. Memasukkannya ke enum kondisi akan mengulang C-04 (satu kolom mencampur kondisi fisik dan status). Lihat ADR-002 + ADR-011 di `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md`.

> Perbedaan penting dari sistem lama: `damaged` **tidak lagi** otomatis menagih `fine_damaged`. Staff memutuskan nominal berdasarkan pemeriksaan. Ini memenuhi BR-CIRC-07 dan menghindari sengketa.

**Pemblokiran member:** `syncMemberOutstandingFines()` tetap dipanggil setelah `fine_cases` dibuat. Efeknya `members.is_blocked_by_fine = true`. Endpoint `POST /staff/scan/checkout` memeriksa `hasOutstandingFines()` sebelum memproses — perilaku sama dengan `BorrowingController::store()` baris 126-129.

**Denda dan eksemplar `lost` di rak:** eksemplar yang hilang **di rak** (bukan saat dipinjam) **tidak** menghasilkan denda apa pun. Tidak ada member yang bertanggung jawab. Yang terjadi hanya:
- `circulation_status = lost`
- `books.stock` berkurang (via cache)
- kerugian dicatat sebagai laporan internal (R-9), bukan `fine_cases`

### 10.2 Notifikasi

**Kondisi aktual:**

```
NotificationEventPublisher (app/Services/Notifications/)
  → NotificationOrchestratorService
     → NotificationContentBuilder
     → NotificationRateLimiterService
     → DispatchNotificationJob → FcmService / LibraryEventNotificationMail
```

`NotificationEventType` (class konstanta, bukan enum):

```php
BOOK_BORROWED, BOOK_DUE_REMINDER, BOOK_OVERDUE, BOOK_RETURNED,
BOOK_AVAILABLE, BORROWING_APPROVED, BORROWING_REJECTED, ACCOUNT_ACTIVITY
```

**Event baru yang dibutuhkan:**

| Konstanta baru | Pemicu | Penerima |
|---|---|---|
| `COPY_MAINTENANCE_STARTED` | eksemplar masuk `maintenance` | staff (in-app) |
| `COPY_MAINTENANCE_COMPLETED` | maintenance selesai | staff |
| `COPY_RETIRED` | eksemplar di-retire | admin |
| `COPY_LOST_CONFIRMED` | eksemplar dinyatakan hilang di rak | admin |
| `INSPECTION_ASSIGNED` | sesi inspeksi ditugaskan | staff yang ditugaskan |
| `LABEL_REPRINT_NEEDED` | `label_status = damaged` | admin |

> Semua event di atas bersifat **internal staff**. Tidak ada notifikasi push ke member untuk perubahan eksemplar — member hanya peduli pada status peminjamannya sendiri.

**Event lama yang tetap dipakai:**

| Event | Pemicu di alur baru |
|---|---|
| `BOOK_BORROWED` | `checkout()` berhasil |
| `BORROWING_APPROVED` | konfirmasi peminjaman |
| `BORROWING_REJECTED` | penolakan |
| `BOOK_RETURNED` | `checkin()` berhasil |
| `BOOK_DUE_REMINDER` | command pengingat (tidak berubah) |
| `BOOK_OVERDUE` | command overdue (tidak berubah) |
| `BOOK_AVAILABLE` | **tidak dipicu** — reservasi belum diimplementasikan (GAP-03) |

**Perubahan payload:**

```php
payload: [
    'borrowing_id' => $borrowing->id,
    'book_id'      => $borrowing->book_id,
    'book_title'   => $book->title,
    'copy_code'    => $copy->copy_code,   // BARU
    'due_date'     => ...,
]
```

`NotificationContentBuilder` harus mengabaikan field yang tidak dikenal agar template lama tidak pecah.

**Idempotency:** pola yang sudah ada `idempotencyKey: "borrow-created:{$borrowing->id}"`. Pertahankan pola:

| Event | Key |
|---|---|
| checkout | `borrow-approved:{borrowing_id}` |
| checkin | `borrow-returned:{borrowing_id}` |
| maintenance | `maint-started:{maintenance_id}` |
| retire | `copy-retired:{copy_id}` |

### 10.3 Laporan

**Kondisi aktual:** `ReportController` menyediakan:

| Endpoint | Isi |
|---|---|
| `GET /reports/borrowings` | Peminjaman per rentang tanggal |
| `GET /reports/members` | Anggota |
| `GET /reports/books` | Buku |
| `GET /reports/{type}/export` | PDF/XLSX (blob) |

Web memakai `dashboardService` + ekspor klien (`xlsx`, `jspdf`) di `ReportsView.vue`. `reportService` (server-side) **tidak dipakai**.

**Laporan baru yang dibutuhkan:**

| # | Laporan | Sumber | Prioritas |
|---|---|---|---|
| R-1 | Daftar eksemplar per status | `book_copies` | Must |
| R-2 | Daftar eksemplar per kondisi | `book_copies` | Must |
| R-3 | Eksemplar belum berlabel | `book_copies.label_status` | Must |
| R-4 | Hasil inspeksi per sesi | `copy_inspections` | Must |
| R-5 | Eksemplar tidak ditemukan (kumulatif) | `copy_inspections` + `needs_investigation` | Must |
| R-6 | Riwayat perawatan + biaya | `copy_maintenance` | Should |
| R-7 | Umur koleksi (dari `acquired_at`) | `book_copies` | Should |
| R-8 | Utilisasi per eksemplar (jumlah pinjam) | `borrowings` group by `book_copy_id` | Should |
| R-9 | Eksemplar hilang & nilai kerugian | `book_copies` + `replacement_price` | Should |

**Perubahan laporan existing:**

| Laporan | Perubahan |
|---|---|
| Buku | Tambah kolom `total_copies`, `available_copies`; `stock` tetap ada |
| Peminjaman | Tambah kolom `copy_code`, `condition_out`, `condition_in` |
| Anggota | Tidak berubah |

**Query patokan laporan R-4:**

```sql
SELECT
    s.code AS session_code,
    s.name AS session_name,
    s.status,
    COUNT(i.id)                                    AS inspected,
    SUM(i.result = 'found')                        AS found,
    SUM(i.result = 'not_found')                    AS not_found,
    SUM(i.result = 'damaged')                      AS damaged,
    SUM(i.result = 'skipped')                      AS skipped
FROM inspection_sessions s
LEFT JOIN copy_inspections i ON i.inspection_session_id = s.id
WHERE s.id = ?
GROUP BY s.id;
```

**Perbaikan wajib `ReportController.php:179`:**

```php
'total_borrowed' => $books->sum('stock') - $books->sum('available_stock'),
```

salah setelah ada `maintenance`/`lost`/`pending_label` — eksemplar rusak/hilang terhitung "dipinjam". Diganti:

```php
'total_borrowed' => $books->sum('borrowed_count'),
```

dengan `borrowed_count` = accessor dari `book_copies` (`COUNT(circulation_status IN ('on_loan','reserved'))`). Perbaikan ini masuk **F5**, bukan Tahap 9 (ME-10).

**Ekspor:**

| Format | Implementasi | Dependency |
|---|---|---|
| XLSX | `maatwebsite/excel` (sudah ada) atau `xlsx` di klien (sudah ada) | tidak ada |
| PDF | `jspdf` di klien (sudah ada) atau **PDF server (butuh library baru)** | ADR-006 |
| CSV | `fputcsv` PHP native | tidak ada |

Ekspor yang memuat nama member wajib tercatat `audit_logs` (DP-3).

### 10.4 Media/foto

**Kondisi aktual:** `MediaStorageController` + `IdentityStorageService` + `MediaStorageView.vue`. Penyimpanan: disk Laravel (`storage/app/...`), diakses via `resolveMediaUrl()`.

**Penggunaan baru:**

| Foto | Disimpan di | Kolom |
|---|---|---|
| Foto kondisi sebelum perbaikan | `storage/copies/{copy_id}/before-*.jpg` | `copy_maintenance.photo_before` |
| Foto kondisi sesudah perbaikan | `storage/copies/{copy_id}/after-*.jpg` | `copy_maintenance.photo_after` |
| Foto bukti kerusakan saat kembali | `storage/copies/{copy_id}/return-*.jpg` | `book_copy_events.metadata.photos[]` |
| Foto inspeksi | `storage/copies/{copy_id}/inspection-*.jpg` | `copy_inspections.photos` (JSON) |

**Aturan:**

| # | Aturan |
|---|---|
| M-1 | Path disimpan relatif, bukan URL absolut |
| M-2 | Format: JPEG, maks 2 MB per foto |
| M-3 | Resize maks 1600 px sisi terpanjang |
| M-4 | Foto **tidak** dihapus saat eksemplar di-retire (bukti audit) |
| M-5 | Retensi: **OPEN QUESTION (GAP-08)** — desain awal: simpan 3 tahun |
| M-6 | Foto tidak pernah dikirim ke mobile member |

**Penamaan file:**

```
copies/{book_copy_id}/{context}-{YYYYMMDDHHMMSS}-{random6}.jpg
```

Contoh: `copies/12/return-20261115143022-a7f3c1.jpg`

### 10.5 Pengaturan

**Setting baru:**

| Key | Tipe | Default | Fungsi |
|---|---|---|---|
| `copy_reservation_ttl_hours` | int | 24 | Batas reservasi |
| `copy_label_required` | bool | true | Bila true, LB-03 diberlakukan |
| `copy_print_marks_applied` | bool | false | Cetak langsung menandai `applied` |
| `copy_photo_retention_days` | int | 1095 | Retensi foto |
| `copy_inspection_missing_threshold` | int | 2 | Jumlah sesi sebelum investigasi |
| `book_copy_enabled` | bool | false | Feature flag |

Semua memakai `Setting::get()` / `Setting::getInt()` / `Setting::getBool()` yang sudah ada (`Setting.php:23,51,59`). Tidak ada tabel baru.

**HI-8 (ditutup):** feature flag **hanya** `settings.book_copy_enabled`, dibaca `Setting::getBool()`. Nama `BOOK_COPY_ENABLED` sebagai variabel `.env` **dihapus** dari semua dokumen dan tidak boleh dipakai. Alasan: bisa dimatikan tanpa deploy.

| Nilai | Perilaku |
|---|---|
| `false` | Perilaku lama (stock-based). Endpoint baru tetap ada tapi menolak dengan 503 |
| `true` | Perilaku copy-based |

**Setting yang tidak berubah:** `fine_per_day`, `fine_grace_days`, `max_fine_per_book`, `fine_damaged`, `fine_lost`, `max_extensions`, `borrow_duration_days`.

### 10.6 Autentikasi & identitas

| Aspek | Perilaku |
|---|---|
| Token | Sanctum personal access token — tidak berubah |
| `processed_by` | `borrowings.processed_by` → `users.id` (sudah ada) |
| `book_copy_events.actor_id` | `users.id`, nullable untuk aksi sistem |
| `actor_role` | snapshot `users.role` saat aksi (agar histori tidak berubah bila role berubah) |
| Identitas member | `members.id`, bukan `users.id` — konsisten dengan `borrowings.member_id` |

> **Jangan** memakai `users.id` untuk merujuk member di tabel baru. Gunakan `members.id`.

### 10.7 Scheduler

| Command | Frekuensi | Modul terdampak |
|---|---|---|
| `copies:expire-reservations` | 15 menit | `book_copies`, notifikasi |
| `books:recalculate-stock` | harian 02:00 | `books.stock` |
| `inspections:flag-missing` | harian 03:00 | `book_copies.needs_investigation` |
| `borrowings:mark-overdue` | harian 00:05 | `borrowings.status` (sudah ada pola) |
| `SendBorrowingReminderNotifications` | harian | **sudah ada** — jangan diubah |

`routes/console.php` sudah ada; daftarkan command di sana. Semua command baru wajib punya `--dry-run`, menulis log jumlah baris terpengaruh, dan **tidak** melakukan perubahan status eksemplar selain yang terdaftar.

### 10.8 Matriks dampak per modul

| Modul | Perubahan kode | Perubahan DB | Risiko |
|---|---|---|---|
| Denda | kecil (signature opsional) | 1 kolom | rendah |
| Notifikasi | +6 konstanta event | tidak | rendah |
| Laporan | +9 laporan, 2 laporan diubah | tidak | rendah |
| Media | tidak ada (dipakai ulang) | tidak | rendah |
| Pengaturan | +6 key | tidak | rendah |
| Auth | tidak ada | tidak | **nol** |
| Keanggotaan | tidak ada | tidak | **nol** |
| Ulasan | tidak ada | tidak | **nol** |
| Favorit | tidak ada | tidak | **nol** |

### 10.9 Yang sengaja tidak diintegrasikan

| Tidak diintegrasikan | Alasan |
|---|---|
| Reservasi / waitlist | GAP-03, di luar fase ini |
| Barcode 1D | Menunggu GAP-10 |
| RFID | Tidak diminta |
| API eksternal (OPAC, SLiMS) | Tidak diminta |
| Akuntansi/aset | Tidak diminta |
| Prediksi kerusakan (ML) | Berlebihan |

---

## 11. Keamanan

### 11.1 12 temuan keamanan

| ID | Tingkat | Temuan | Bukti | Dampak | Perbaikan |
|---|---|---|---|---|---|
| SEC-01 | **Kritis** | Password plaintext ditanamkan ke QR member & dapat diunduh PNG | `web-staff-vite/src/views/MembersView.vue:217-226, 536` | Kredensial tercetak di kartu anggota | Hapus `data.password = qrPassword.value`; QR hanya `member_id` (§5.7) |
| SEC-02 | **Kritis** | `ScanMode.LOGIN` membaca `password` dari QR lalu login otomatis | `ui/viewmodel/QrScannerViewModel.kt:100-127` | Kredensial berpindah antar perangkat tanpa enkripsi | Hapus `ScanMode.LOGIN`, `handleLoginScan()`, `pendingLoginPassword`; backend menolak login via QR |
| SEC-03 | **Tinggi** | Tidak ada pemisahan admin vs petugas | `User.php:121-124`, `EnsureStaffOrAdmin.php` | Petugas bisa hapus buku, ubah setting, kelola user | Middleware `admin-only` + policy `role === 'admin'` (§5.2, §5.3) |
| SEC-04 | **Tinggi** | `tester` mendapat akses penuh | `User::isAdmin()` mencakup `tester` | Bila akun tester bocor → akses total | `StaffAccess` + tolak `tester` di produksi (§5.4, §5.6) |
| SEC-05 | **Tinggi** | `HttpLoggingInterceptor(BODY)` selalu aktif di Android | `data/remote/ApiConfig.kt` | Token & data pribadi di logcat | Aktifkan hanya saat debug |
| SEC-06 | **Tinggi** | Demo credential tercetak di halaman login | `web-staff-vite/src/views/LoginView.vue:11-12, 114-123` | Kredensial default diketahui publik | Hapus blok demo dari view |
| SEC-07 | **Sedang** | `scanReturn()` mencari pinjaman aktif hanya dari `book_id` | `BorrowingController.php:576-578` | Mengembalikan pinjaman milik member lain | Wajib cocok `book_copy_id` + `member_id` (§7.4.6) |
| SEC-08 | **Sedang** | Tidak ada rate limit pada endpoint scan/borrow | `routes/api.php` | Enumerasi & penyalahgunaan | Rate limit §7.7 |
| SEC-09 | **Sedang** | Base URL ngrok hardcoded | `ApiConfig.kt` | Trafik berpotensi ke host pihak ketiga | Pindah ke build config per environment |
| SEC-10 | **Sedang** | Role hanya dicek saat login di klien | `web-staff-vite/src/stores/auth.ts:22` | `localStorage.user` dimanipulasi = bypass UI | Otorisasi tetap di server (policy) — klien tidak dipercaya |
| SEC-11 | **Sedang** | Tidak ada audit log | tidak ada tabel | Tidak bisa investigasi kehilangan | `audit_logs` + `AuditLogger` (§11.4) |
| SEC-12 | **Rendah** | `isbn` unik memaksa staff memakai ISBN palsu | `create_books_table` | Data kotor | `isbn` nullable, hapus unique (`03-DATABASE-AND-MIGRATION-DESIGN.md` §4) |

### 11.2 Perlindungan transaksi (SEC-13)

Kode aktual **tidak** memakai transaksi:

| File | Baris | Risiko |
|---|---|---|
| `BorrowingController::store()` | 110-208 | Dua member bisa meminjam eksemplar terakhir |
| `BorrowingController::confirm()` | 211-281 | Konfirmasi ganda |
| `BorrowingController::returnBook()` | 283-334 | Pengembalian ganda |
| `Mobile\BorrowingController::requestBorrow()` | — | Sama |

**Mitigasi wajib:** semua transisi status eksemplar melalui `BookCopyService` dengan `DB::transaction` + `lockForUpdate` (§6), ditambah invarian DB `uq_borrowings_active_copy` (ADR-012) sebagai jaring pengaman terakhir. Lock saja tidak cukup karena jalur tulis di luar service (seeder, query manual, controller lama) tidak menghormati lock.

### 11.3 Validasi input, mass assignment, SQL injection

| Endpoint | Aturan |
|---|---|
| `copy_code` | regex `^PIP-EX-\d{4}-\d{4}$` setelah normalisasi |
| `reason` | min 10 karakter, max 255, wajib untuk retire/mark-lost/condition/location |
| `photos[]` | maks 5, masing-masing ≤ 2 MB, mime `image/jpeg,image/png` |
| `quantity` (bulk) | 1..500 |
| `copy_codes[]` (checkout) | maks 10, unik |
| `location_id` | exists + `is_active = true` |
| `notes` | max 1000 |

**Mencegah mass assignment:** semua input melalui `FormRequest`, bukan `$request->all()`. Model `BookCopy` memakai `$fillable` eksplisit — **jangan** `$guarded = []`.

**Mencegah SQL injection:** `Book::scopeAvailable()` saat ini memakai `whereRaw()` dengan string literal (aman karena tidak ada input), tetapi desain baru **melarang** `whereRaw` dengan interpolasi. Gunakan `whereIn`/`whereColumn`.

### 11.4 Audit trail

**Apa yang dicatat:**

| Aksi | Tabel | Wajib |
|---|---|---|
| Semua transisi status eksemplar | `book_copy_events` | ya |
| Retire | `book_copy_events` + `audit_logs` | ya |
| Tandai hilang/ditemukan | keduanya | ya |
| Hapus eksemplar | `audit_logs` | ya |
| Ubah kondisi | `book_copy_events` | ya |
| Penurunan kondisi ≥ 2 tingkat | + `audit_logs` | ya |
| Ubah `books.isbn` | `audit_logs` | ya |
| Cetak ulang label > 3× | `audit_logs` | ya |
| Ubah setting sensitif | `audit_logs` | ya |

**Isi minimal:** `actor_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `before`, `after`, `reason`, `ip_address`, `user_agent`, `created_at`.

**Append-only:** tidak ada endpoint untuk mengubah/menghapus `book_copy_events` atau `audit_logs`. Bahkan admin tidak bisa. Pembersihan hanya lewat retensi terjadwal (bila diperlukan).

### 11.5 Perlindungan data pribadi

| Data | Disimpan di | Akses |
|---|---|---|
| Nama peminjam | `members.name` | staff; ditampilkan di `book_copy_events` hanya untuk staff |
| Riwayat pinjam per eksemplar | `borrowings` | staff |
| Foto kondisi | storage | staff |
| Foto KTP/KTM | `IdentityStorageService` | sudah ada, **tidak berubah** |
| Password | `users.password` (hashed) | tidak pernah diekspos |
| Token | `personal_access_tokens` | tidak pernah diekspos |

Aturan tampilan:

| Aturan | Detail |
|---|---|
| DP-1 | Riwayat peminjam **tidak** ditampilkan di endpoint mobile |
| DP-2 | `book_copy_events` mengembalikan `actor_id` (bukan nama) untuk non-admin; nama di-resolve terpisah |
| DP-3 | Ekspor laporan yang memuat nama member harus tercatat di `audit_logs` |
| DP-4 | Foto tidak pernah disajikan tanpa token |

### 11.6 Checklist keamanan implementasi

| # | Item | Wajib |
|---|---|---|
| 1 | `admin-only` terdaftar di `bootstrap/app.php` | ya |
| 2 | `BookCopyPolicy` terdaftar di `AppServiceProvider` | ya |
| 3 | Semua operasi destruktif memakai `admin-only` **dan** policy | ya |
| 4 | Semua transisi memakai `DB::transaction` + `lockForUpdate` | ya |
| 5 | `ScanMode.LOGIN` dihapus | ya |
| 6 | Password dihapus dari QR member (web & mobile) | ya |
| 7 | `HttpLoggingInterceptor` hanya di debug | ya |
| 8 | Demo credential dihapus dari `LoginView` | ya |
| 9 | Rate limit pada endpoint scan | ya |
| 10 | `book_copy_events` append-only (tidak ada route mutasi) | ya |
| 11 | `tester` ditolak di produksi | ya |
| 12 | `copy_code` divalidasi regex sebelum query | ya |
| 13 | Semua `FormRequest` (tidak ada `$request->all()`) | ya |
| 14 | Foto divalidasi mime & ukuran | ya |
| 15 | `whereRaw` dengan interpolasi dihapus | ya |

### 11.7 Risiko residual

| # | Risiko | Tingkat | Catatan |
|---|---|---|---|
| RR-01 | Petugas memakai akun admin bersama | tinggi | Kebijakan organisasi, bukan teknis |
| RR-02 | QR difotokopi & ditempel di buku lain | sedang | Mitigasi: `label_mismatch` event + verifikasi fisik |
| RR-03 | `copy_code` ditebak berurutan | rendah | Tidak memberi akses; hanya informasi |
| RR-04 | Inspeksi massal menyembunyikan kehilangan | sedang | Deteksi 2 sesi berturut + audit |
| RR-05 | Backup database tidak teruji | sedang | Di luar cakupan dokumen ini |
| RR-06 | Timezone `UTC` menggeser batas hari | sedang | Lihat `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` (risiko operasional) |

### 11.8 Di luar cakupan

| Item | Alasan |
|---|---|
| 2FA untuk staff | Tidak diminta; catat sebagai rekomendasi |
| Enkripsi kolom DB | Tidak diminta |
| Rotasi token otomatis | Mengubah auth yang sudah ada |
| SSO | Tidak diminta |
| WAF / DDoS | Infrastruktur, bukan aplikasi |

---

## 12. Struktur File Backend yang Disarankan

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
│   ├── DomainException.php
│   ├── BookCopyException.php
│   ├── CopyNotFoundException.php
│   ├── CopyNotAvailableException.php
│   ├── CopyAlreadyOnLoanException.php
│   ├── CopyTerminalException.php
│   ├── CopyLabelNotAppliedException.php
│   ├── InvalidTransitionException.php
│   ├── CopyHasHistoryException.php
│   ├── CirculationException.php
│   ├── InspectionException.php
│   └── MaintenanceException.php
├── Http/
│   ├── Controllers/Api/
│   │   ├── BookCopyController.php
│   │   ├── LocationController.php
│   │   ├── InspectionController.php
│   │   ├── MaintenanceController.php
│   │   ├── LabelPrintController.php
│   │   ├── ScanController.php
│   │   ├── CopyAuditController.php
│   │   └── HealthController.php
│   ├── Middleware/
│   │   ├── EnsureAdmin.php
│   │   ├── EnsureBookCopyEnabled.php
│   │   └── RequestId.php
│   ├── Requests/BookCopy/
│   │   ├── StoreBookCopyRequest.php
│   │   ├── UpdateBookCopyRequest.php
│   │   ├── BulkGenerateRequest.php
│   │   ├── ChangeConditionRequest.php
│   │   ├── MoveLocationRequest.php
│   │   ├── MarkLabelRequest.php
│   │   ├── RetireRequest.php
│   │   ├── MarkLostRequest.php
│   │   ├── CheckinRequest.php
│   │   ├── CheckoutRequest.php
│   │   ├── ScanRequest.php
│   │   ├── StoreInspectionRequest.php
│   │   ├── StoreMaintenanceRequest.php
│   │   └── ReprintLabelsRequest.php
│   └── Resources/
│       ├── BookCopyResource.php
│       ├── BookCopyEventResource.php
│       ├── InspectionSessionResource.php
│       ├── CopyInspectionResource.php
│       ├── MaintenanceResource.php
│       ├── LocationResource.php
│       └── AuditLogResource.php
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
├── Support/
│   └── StaffAccess.php
└── Console/Commands/
    ├── BackfillBookCopies.php
    ├── RecalculateBookStock.php
    ├── ExpireReservations.php
    └── FlagMissingCopies.php
```

Tambahan dari desain ini (tidak ada di struktur lama): `DomainException` + subkelas, `EnsureBookCopyEnabled`, `RequestId`, `HealthController`, `StaffAccess`, `LocationResource`, `AuditLogResource`, `CopyInspectionResource`, dan FormRequest per aksi.

Rujukan silang: `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §5 (file change blueprint backend) — struktur di atas harus konsisten dengan fase F1–F11 di sana.

`ponytail:` service konkret, bukan state machine generik. Ganti bila transisi bertambah > 30 dan berulang di banyak model.

---

## 13. Yang Sengaja Tidak Dibuat

| Tidak dibuat | Alasan |
|---|---|
| Repository untuk setiap model | Eloquent cukup; hanya query kompleks yang butuh repository |
| Event/Listener untuk setiap transisi | Observer + service lebih sederhana; event Laravel hanya untuk notifikasi |
| `loan_items` table | `loan_batch_id` cukup (ADR-003) |
| Tabel `copy_investigations` | Flag + timestamp cukup (ADR-007) |
| Microservice inventaris | Satu aplikasi, satu DB |
| Soft delete pada `book_copies` | `retired` sudah menjadi status terminal |
| Generic `Transitionable` trait | Enam model tidak cukup banyak untuk abstraksi |
| Tabel `idempotency_keys` | `loan_batch_id` + unique `active_copy_id` cukup; tambah bila ada bukti retry ganda di produksi |
| Reservasi/waitlist | GAP-03 |
| Barcode 1D / RFID | GAP-10 / tidak diminta |
| PDF server | ADR-006; cetak via browser (`window.print()`) atau `jspdf` klien |
| Sentry / Prometheus / tracing | Monolit; log + `X-Request-Id` + health check cukup |
| Redis untuk cache stok | Kolom `books.stock` sudah cukup |
| Queue untuk transisi status | Transisi harus sinkron agar konsisten |
| Partisi tabel / read replica / sharding | Data masih kecil (estimasi 3 tahun ≈ 140 MB; lihat §9.8) |
| Endpoint mutasi `book_copy_events` / `audit_logs` | Append-only; admin pun tidak boleh |
| `POST /staff/labels/mark-printed` sebagai route kedua | Duplikat perilaku dengan `reprint`; nama lama dipertahankan |

---

## 14. Yang Belum Diverifikasi

| # | Belum diverifikasi | Dampak | Cara verifikasi |
|---|---|---|---|
| V-01 | **GAP-06** — apakah `books.stock` akurat saat ini | Kualitas data hasil backfill; bila tidak akurat semua eksemplar `pending_label` + verifikasi fisik | Bandingkan `stock` dengan hitung manual per judul |
| V-02 | **GAP-10** — printer A4 laser tersedia | Tata letak label 80×50 mm belum diuji di perangkat nyata | Cetak satu halaman uji |
| V-03 | **GAP-02** — format `copy_code` final (tahun/kategori?) | Mengubah `CopyCodeGenerator` saja, tanpa skema | Konfirmasi pustakawan |
| V-04 | **GAP-08** — retensi foto | Penyimpanan membengkak / bukti hilang | Kebijakan organisasi |
| V-05 | **GAP-03** — reservasi/waitlist | `BOOK_AVAILABLE` tidak pernah dipicu | Keputusan fase berikutnya |
| V-06 | Koneksi MySQL untuk test konkurensi | `phpunit.xml` memakai sqlite `:memory:` → `lockForUpdate()` no-op, test konkurensi lolos palsu | Sediakan DB `pinjaminperpus_test` (G-3) |
| V-07 | Jumlah kode error kanonik (22 vs 24) | Klien tidak bisa memetakan dua kode yang hilang | Putuskan §7.6 (`VALIDATION_FAILED`, `INTERNAL_ERROR`) |
| V-08 | Jumlah nilai `BookCopyEventType` (20 vs 21 baris) | Enum bisa kehilangan satu tipe event | Putuskan `qr_unreadable` |
| V-09 | Jumlah event notifikasi baru (4 vs 6) | Event bisa tidak terkirim | Pakai 6 (§10.2) |
| V-10 | Perilaku `tester` untuk aksi destruktif di lokal | QA tidak bisa menguji retire/hapus | Putuskan §5.6 |
| V-11 | Apakah `GET /api/mobile/catalog/{id}/availability` tetap jalan saat flag off | Bila tidak, katalog mobile pecah saat rollback | Uji dengan `book_copy_enabled=false` |
| V-12 | Kapasitas `copy_ids` pada `labels/batch` & `reprint` (100) | Batch besar bisa timeout | Uji 100 eksemplar |
| V-13 | Retensi & rotasi log kanal `copy`/`audit` | Disk penuh | Konfigurasi `daily` channel |
| V-14 | Apakah perlu reset password massal member (kartu lama) | Kredensial lama tetap berlaku | Keputusan pemilik (§5.7) |
| V-15 | Angka performa (p95, query/operasi) | Semua masih estimasi desain, bukan benchmark | Ukur setelah F6 |

Gerbang sebelum implementasi: G-1..G-5 di `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §13 dan `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §10. Tidak ada implementasi sebelum persetujuan pemilik.

---

## Sumber yang Diserap

- `09-BACKEND-ARCHITECTURE.md` — lapisan & aturan L-1..L-6, model `BookCopy` + relasi/scope/accessor, model lain, enum, `BookCopyService` + aturan S-1..S-9 + contoh `checkout()`, service lain, interaksi service lama, controller, policy, middleware, konkurensi, retry, kode error, scheduled command, feature flag, struktur file, "yang sengaja tidak dibuat".
- `10-API-SPECIFICATION.md` — prinsip A-1..A-8, ringkasan 34 endpoint, detail §3.1–§3.14, endpoint lama §4.1–§4.7, endpoint mobile §5, matriks error §6, rate limiting §7, kompatibilitas §8.
- `15-INTEGRATION-SPECIFICATION.md` — prinsip integrasi, denda (kondisi, setting, F-1..F-4, prioritas harga, alur, matriks per `outcome`, pemblokiran, `lost` di rak), notifikasi (event baru/lama, payload, idempotency), laporan (R-1..R-9, perubahan, query R-4, ekspor), media, pengaturan, auth/identitas, scheduler, matriks dampak, yang tidak diintegrasikan.
- `16-SECURITY-AND-ACCESS-CONTROL.md` — model otorisasi aktual, SEC-01..SEC-12, matriks role, `EnsureAdmin`, semua policy, `StaffAccess`, alasan bukan `isAdmin()`, perlakuan `tester`, QR bukan kredensial, perbaikan SEC-01/SEC-02, migrasi QR member, SEC-13, idempotensi, lock ordering, validasi input, mass assignment, SQL injection, audit trail, data pribadi, checklist, risiko residual, di luar cakupan.
- `18-ERROR-HANDLING-AND-OBSERVABILITY.md` — prinsip E-1..E-6, taksonomi, hirarki exception + `DomainException` + render terpusat, skenario konkurensi C-1..C-7, `withDeadlockRetry()`, `innodb_lock_wait_timeout`, idempotensi, kanal & format log, larangan log, request ID, audit log aplikatif, health check + query, alert, pesan staff/member, observability yang tidak dipakai, checklist.
- `17-PERFORMANCE-AND-SCALABILITY.md` — §8.1 scan (index unik, eager-load minimal, tanpa events, cache opsional), §8.2 inspeksi (target sekali, COUNT, upsert), §8.4 laporan (agregat DB, rentang wajib, cache 1 jam), §9 skalabilitas (batas 100.000 eksemplar, solusi bila lewat), §10 monitoring (ambang p95, deadlock, cache, pertumbuhan event).
- `22-DESIGN-REVIEW.md` — HI-2 (`complete` = staff), HI-3 (`LabelPrintPolicy` + matriks reprint), HI-7 (katalog error kanonik), HI-8 (flag `settings`), CR-1/CR-2/CR-3 yang menyentuh API & otorisasi, ME-2 (retry seragam), ME-3 (mobile tanpa `book_copy_id`), ME-5 (ambang hard delete), ME-6 (`location_changed`), ME-9 (`outcome` di form), ME-10 (`ReportController`), MI-1, MI-4.
- `05-BOOK-COPY-LIFECYCLE.md` — tabel event (21 baris), transisi & guard, kapan status dihitung vs disimpan.
- `06-DATABASE-ARCHITECTURE.md` — `copy_inspections` (`photos`, `updated_at`, unique), `copy_maintenance` (enum & kolom), `active_copy_id`, definisi accessor.
- `14-QR-AND-STICKER-SPECIFICATION.md` — format payload QR (baru/lama/URL), normalisasi `copyCode`, struktur kode, matriks status cetak ulang §7.2.
- Kode sumber aktual (baca, tidak diubah): `backend-laravel/app/Traits/ApiResponse.php`, `backend-laravel/bootstrap/app.php`, `backend-laravel/routes/api.php`, `backend-laravel/app/Models/User.php`, `backend-laravel/app/Models/Book.php`, `backend-laravel/app/Models/Setting.php`, `backend-laravel/app/Http/Controllers/Api/ReportController.php`.
