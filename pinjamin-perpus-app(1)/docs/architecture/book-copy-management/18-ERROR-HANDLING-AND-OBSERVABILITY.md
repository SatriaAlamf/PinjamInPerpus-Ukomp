# 18 — ERROR HANDLING & OBSERVABILITY

Status: **DESIGN ONLY.**
Tujuan: setiap kegagalan dapat **didiagnosis tanpa menebak**, dan setiap kegagalan transaksi **tidak meninggalkan data setengah jadi**.

---

## 1. Prinsip

| # | Prinsip |
|---|---|
| E-1 | Kegagalan transaksi = rollback total. Tidak ada "sebagian tersimpan" |
| E-2 | Setiap error punya **kode mesin** yang stabil, bukan hanya pesan manusia |
| E-3 | Error yang dilihat member berbeda dari error yang dilihat staff (keamanan) |
| E-4 | Semua penolakan transisi dicatat — termasuk yang gagal (untuk investigasi) |
| E-5 | Jangan menelan exception (`catch (\Exception $e) { }`) |
| E-6 | Log tidak boleh memuat token, password, atau data pribadi |

---

## 2. Taksonomi Error

| Kelas | Contoh | HTTP | Retryable | Dicatat di audit |
|---|---|---|---|---|
| **Validasi** | field kosong, format salah | 422 | tidak (kecuali diperbaiki) | tidak |
| **Otorisasi** | bukan admin, bukan pemilik | 403 | tidak | ya (untuk admin-only) |
| **Tidak ditemukan** | `copy_code` tidak ada | 404 | tidak | tidak |
| **Konflik status** | eksemplar sudah dipinjam | 409 | ya (setelah refresh) | ya |
| **Konflik konkurensi** | lock gagal / deadlock | 409 / 503 | ya | ya |
| **Bisnis** | kuota habis, tunggakan | 422 / 403 | tidak | tidak |
| **Sistem** | DB down, disk penuh | 500 | ya | ya |
| **Konfigurasi** | feature flag off | 503 | tidak | tidak |

---

## 3. Hirarki Exception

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

Kode `ADMIN_ONLY`, `FEATURE_DISABLED`, `LOCK_TIMEOUT`, `CONDITION_REQUIRED`, `REASON_REQUIRED`, `PHOTOS_REQUIRED` tidak butuh kelas sendiri: middleware / FormRequest / handler konkurensi. Katalog lengkap ada di `10` §6.

### 3.1 Kelas dasar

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

### 3.2 Render terpusat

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

---

## 4. Konkurensi

### 4.1 Skenario & penanganan

| # | Skenario | Perilaku | Kode |
|---|---|---|---|
| C-1 | Dua staff scan eksemplar sama | Satu sukses, satu 409 | `COPY_NOT_AVAILABLE` |
| C-2 | Reservasi kedaluwarsa saat dikonfirmasi | 409, minta refresh | `INVALID_TRANSITION` |
| C-3 | Deadlock MySQL (1213) | Retry otomatis 4× (50/150/400 ms) | — |
| C-4 | Lock timeout (1205) | 503 + `Retry-After: 1` | `LOCK_TIMEOUT` |
| C-5 | Scheduler mengubah status saat staff memproses | Cek ulang dalam transaksi | `INVALID_TRANSITION` |
| C-6 | Bulk gagal di item ke-7 | Rollback semua | `BATCH_PARTIAL_FAILURE` |
| C-7 | Dua `borrowings` aktif untuk satu eksemplar (jalur di luar service) | Unique `uq_borrowings_active_copy` menolak → 409 | `COPY_ALREADY_ON_LOAN` |

### 4.2 Retry deadlock

```php
function withDeadlockRetry(callable $fn): mixed
{
    $delays = [0, 50_000, 150_000, 400_000];   // µs; selaras `09` §6.4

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

Setelah percobaan terakhir gagal → `503 LOCK_TIMEOUT` dengan header `Retry-After: 1`.

Dipakai hanya pada operasi yang **idempoten secara desain** (re-check status di awal transaksi).

### 4.3 Lock timeout

Set eksplisit agar tidak menunggu 50 detik (default `innodb_lock_wait_timeout`):

```sql
SET SESSION innodb_lock_wait_timeout = 5;
```

---

## 5. Idempotensi

| Endpoint | Kunci | Perilaku bila diulang |
|---|---|---|
| `POST /staff/scan/checkin` | `copy_code` + status | Sudah `available` → 200 idempoten dengan data yang sama |
| `POST /staff/scan/checkout` | `copy_code` + `member_id` | Sudah `on_loan` untuk member sama → 200 |
| `POST /staff/inspections/{id}/scan` | `UNIQUE(session, copy)` | Update baris yang sama |
| `POST /staff/book-copies` | `copy_code` unik | Retry 5× bila tabrakan generator |
| `POST /staff/labels/reprint` | `copy_ids[]` | Menaikkan `print_count` (bukan idempoten, tapi aman) |

### 5.1 Prinsip

> Transisi status yang **sudah tercapai** mengembalikan 200, bukan 409. Transisi yang **tidak mungkin** mengembalikan 409.

Contoh:
- `checkin` pada eksemplar yang sudah `available` dan borrowing sudah `returned` → **200** (idempoten).
- `checkin` pada eksemplar `maintenance` → **409** (`INVALID_TRANSITION`).

---

## 6. Logging

### 6.1 Kanal

| Kanal | Isi | Retensi |
|---|---|---|
| `stack` (default) | Error aplikasi | 14 hari |
| `copy` (baru) | Transisi eksemplar | 30 hari |
| `audit` (baru) | Aksi sensitif | 90 hari |

Konfigurasi di `config/logging.php`.

### 6.2 Format log transisi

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

### 6.3 Yang **tidak boleh** masuk log

| Data | Alasan |
|---|---|
| `password`, `token`, `Authorization` header | Kredensial |
| `members.identity_number` | Data pribadi |
| Isi foto | Biner besar |
| Payload QR member lengkap | Bisa memuat data pribadi |

### 6.4 Request ID

Tambahkan middleware yang membuat `request_id` (ULID) per request dan menyertakannya di semua log + header respons `X-Request-Id`. Memudahkan korelasi error dengan laporan pengguna.

---

## 7. Audit Log Aplikatif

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
| `label.reprinted` | `book_copy_events` | ya |
| `label.mismatch` | keduanya | ya |
| `inspection.completed` | `audit_logs` | tidak |
| `maintenance.closed` | `audit_logs` | tidak |
| `settings.changed` | `audit_logs` | tidak |
| `isbn.changed` | `audit_logs` | ya |

---

## 8. Health Check

| Endpoint | Isi | Akses |
|---|---|---|
| `GET /api/health` | `{ status, db, cache, queue }` | publik (tanpa detail sensitif) |
| `GET /api/health/copy` | Konsistensi cache stok | admin |

### 8.1 Pemeriksaan konsistensi

```
GET /api/health/copy
{
  "cache_mismatch_books": 0,
  "copies_without_events": 0,
  "duplicate_codes": 0,
  "expired_reservations": 2,
  "stale_investigations": 1,
  "status": "warning"
}
```

Query:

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

Dijalankan oleh `books:recalculate-stock --dry-run` harian dan oleh health check.

---

## 9. Alert

| Kondisi | Tingkat | Tindakan |
|---|---|---|
| Deadlock > 10/menit | kritis | Periksa urutan lock |
| Lock timeout > 5/menit | tinggi | Periksa transaksi panjang |
| Cache mismatch > 0 | tinggi | Jalankan rekonsiliasi |
| `expired_reservations` > 50 | sedang | Periksa scheduler |
| Error 500 > 1% request | kritis | — |
| `book_copy_events` gagal tulis | kritis | Transaksi harus rollback |

---

## 10. Pesan Error untuk Pengguna

### 10.1 Untuk staff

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

### 10.2 Untuk member

| Kode | Pesan |
|---|---|
| `MEMBER_HAS_FINES` | "Anda memiliki tunggakan. Silakan selesaikan di menu Denda." |
| `MEMBER_LIMIT_REACHED` | "Anda sudah meminjam jumlah maksimal buku." |
| `COPY_NOT_AVAILABLE` | "Buku ini baru saja dipinjam orang lain. Coba lagi nanti." |
| `DUPLICATE_TITLE` | "Anda masih meminjam buku ini." |

> Member **tidak** menerima `copy_code`, nama peminjam lain, atau detail internal.

---

## 11. Observability yang Tidak Dipakai

| Alat | Alasan |
|---|---|
| Sentry / Bugsnag | Tidak terpasang; bisa ditambah nanti |
| Prometheus | Infrastruktur, di luar cakupan |
| Distributed tracing | Monolit tunggal, tidak perlu |
| APM komersial | Tidak diminta |

Cukup: log terstruktur + `X-Request-Id` + health check.

---

## 12. Checklist Implementasi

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
