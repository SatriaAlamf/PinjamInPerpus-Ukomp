# 17 — Bukti F3 Inti Domain (Enum, Generator, Status, Riwayat)

**Kode:** `app/Enums/*`, `app/Services/Circulation/{CopyCodeGenerator,CopyHistoryWriter,CopyStatusService}.php`, `app/Exceptions/CopyTransitionException.php`
**Test:** 6 file (generator, status, registration, query, resolver) — 50 tes
**Seluruh suite backend:** 200 passed, 1 skipped, 679 assertions

---

## 1. Enum yang tersedia

| Enum | Nilai |
|---|---|
| `CopyStatus` | `pending_label`, `available`, `on_loan`, `maintenance`, `lost`, `retired` |
| `CopyCondition` | `excellent`, `good`, `fair`, `poor`, `damaged` (+`isLoanable()`) |
| `LabelStatus` | `pending`, `printed`, `applied`, `damaged` |
| `ReturnOutcome` | `returned_good`, `returned_damaged`, `lost` (+`targetStatus()`) |
| `InspectionResult` | `found`, `not_found`, `skipped`, `damaged` |
| `MaintenanceStatus` | `reported`, `assessed`, `in_progress`, `completed`, `unrepairable`, `cancelled` |
| `CopyEventType` | 24 tipe kanonik `02` §4.2 |

Model **tidak** di-cast ke enum (dibiarkan string) agar kode lama yang membandingkan string tetap aman; enum dipakai untuk validasi/penulisan.

## 2. `CopyCodeGenerator`

- Wajib dipanggil di dalam `DB::transaction`; melanggar → `LogicException`.
- Lock baris `books`, `copy_seq = max + 1`, format `PIP-EX-{book_id:04}-{seq:04}`.
- Batas 9999 → `COPY_SEQ_EXHAUSTED`.
- `normalize()` menerima `pip-ex-0007-0003`, `0007-0003`, `PIP_EX_0007_0003`.
- Tidak menyimpan model, tidak menulis event (tanggung jawab registration service).

## 3. `CopyStatusService::apply()` — T-01..T-17

| Aksi | Dari | Ke | Event | Guard yang ditegakkan |
|---|---|---|---|---|
| `verify_label` | `pending_label` | `available` | `label_verified` | `label_status = applied` |
| `send_to_maintenance` | `available`/`pending_label` | `maintenance` | `maintenance_opened` | alasan ≥5 |
| `retire` | `available`/`pending_label`/`lost`/`maintenance` | `retired` | `retired` | alasan ≥30; `confirm_code` wajib bila dari `available`/`pending_label` |
| `checkout` | `available` | `on_loan` | `loaned` | kondisi `excellent/good/fair` |
| `checkin` | `on_loan` | per outcome | `returned` | outcome + kondisi wajib; foto staff wajib bila rusak (D-07) |
| `report_lost` | `available`/`pending_label` | `lost` | `marked_lost` | alasan ≥5; set `lost_reported_at` |
| `resolve_found` | `lost` | `available` | `found` | kondisi wajib; clear `lost_reported_at` |
| `complete_maintenance` | `maintenance` | `available` | `maintenance_completed` | — |
| `renew` | `on_loan` | `on_loan` | `loan_extended` | — |
| `correct_return` | `on_loan` | `available` | `manual_correction` | alasan ≥10 |
| `manual_correction` | selain `retired` | `to_status` | `manual_correction` | alasan ≥10, target valid |

Aturan lain: `retired` terminal (`COPY_RETIRED`), transisi tak sah → `INVALID_TRANSITION`, aksi tak dikenal → `UNKNOWN_ACTION`, setiap panggilan menulis **tepat satu** event di transaksi yang sama (R-ST03).

`changeCondition()`: penurunan kondisi wajib alasan ≥5; kenaikan hanya `admin`/`book_manager` (CD-03); tidak mengubah `circulation_status` (CD-02).

## 4. `CopyHistoryWriter`

Satu pintu penulisan `book_copy_events`: snapshot `from/to` status & kondisi, aktor (`Auth` atau konteks), role, reason, metadata JSON, IP (null di CLI). Append-only.

## 5. Uji di MySQL (staging replica)

```
copy PIP-EX-0001-0001: pending_label → verify_label → available
  → checkout → on_loan → checkin(returned_good, good) → available
events = 4 (registered, label_verified, loaned, returned)
```

## 6. Catatan

1. `book_copy_events` tetap menjadi satu-satunya riwayat; `borrowings` tidak diduplikasi (RH-01).
2. Cast enum pada model ditunda sampai F4 agar tidak memecah perbandingan string di kode lama.
3. Pint dijalankan pada semua file baru (7 file diperbaiki otomatis); `LoanService.php` lama masih punya pelanggaran gaya, tidak disentuh.
4. Belum termasuk F3: `CopyCheckoutService`, `CopyCheckinService`, `ReconciliationService` (menunggu F4/F5).

---

# Bagian II — Registrasi, Query, dan Resolusi QR

**Kode:** `app/Services/Circulation/{CopyRegistrationService,CopyQueryService,CopyQrResolver}.php`
**Test:** `CopyRegistrationServiceTest` (10), `CopyQueryServiceTest` (7), `CopyQrResolverTest` (9)

## 7. `CopyRegistrationService`

| Aspek | Perilaku |
|---|---|
| Input | `book_id` + `quantity` (1..100), `location_id?`, `condition?`, `acquired_at?`, `acquisition_source?`, `acquisition_price?`, `replacement_price?`, `notes?` |
| Lock | `books` row `lockForUpdate` + `CopyCodeGenerator` di transaksi yang sama |
| Hasil | unit `pending_label`, label `pending`, event `registered` per unit dengan `metadata{batch, quantity, source}` |
| Cache stok | observer ditahan selama batch lalu disinkronkan sekali (absolut) |
| All-or-nothing | `COPY_SEQ_EXHAUSTED` membatalkan seluruh batch (0 salinan, 0 event) |
| Error | `INVALID_QUANTITY`, `BOOK_NOT_FOUND` (404), `LOCATION_NOT_FOUND`, `INVALID_DATE` |

## 8. `CopyQueryService`

- `paginate(filters, perPage)` — filter `q` (kode/ULID/judul/penulis/ISBN), `book_id`, `location_id`, `status[]`, `condition[]`, `label_status[]`, `needs_investigation`, `sort`, `dir`; eager load `book` + `location`.
- `query(filters)` untuk kebutuhan ekspor/agregat lanjutan.
- `find(id|copy_code|ulid)` — normalisasi kode manual.
- `byBook(bookId)` urut `copy_seq`.
- `stats(bookId?)` — total, hitungan semua 6 status, dan `loanable` (available + kondisi layak).

## 9. `CopyQrResolver`

Urutan resolusi (04 §5.6): JSON (`copy_code`/`code`/`ulid` → copy; `book_id`/`id`/`isbn` → book) → `copy_code` ternormalisasi → ISBN 10–17 digit (dengan/tanpa tanda hubung) → `book id` numerik ≤9 digit.

Mengembalikan `['type' => copy|book|unknown, 'copy', 'book', 'code', 'raw']`; **tidak** memberi otorisasi (QR-01) dan tetap mengembalikan eksemplar `retired` agar UI bisa menampilkan "tidak aktif".

## 10. Uji di MySQL (staging replica)

```
register(book 2) → id 65, code PIP-EX-0002-0005, status pending_label
resolve(' pip-ex-0002-0005 ') → type=copy, copy=65
stats(book 2) → total=5, pending=5, loanable=0
copies:verify → V-1 & V-4 PASS, G-1 lulus
```
