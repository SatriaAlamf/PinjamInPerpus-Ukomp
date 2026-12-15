# 15 — INTEGRATION SPECIFICATION

Status: **DESIGN ONLY.**
Cakupan: bagaimana fitur eksemplar berinteraksi dengan modul yang **sudah ada** — denda, notifikasi, laporan, media, pengaturan. Modul tersebut **tidak diganti**, hanya diperluas.

---

## 1. Prinsip Integrasi

| # | Prinsip |
|---|---|
| I-1 | Modul denda tidak diubah strukturnya. Hanya ditambah `fine_cases.book_copy_id` |
| I-2 | Rumus denda yang ada **tidak** diubah (RULE-03) |
| I-3 | Notifikasi memakai `NotificationEventPublisher` yang sudah ada |
| I-4 | Laporan tetap memakai `ReportController`; hanya menambah sumber data |
| I-5 | Media/foto memakai `MediaStorageController` yang sudah ada |
| I-6 | Semua setting baru masuk ke tabel `settings` yang sudah ada |

---

## 2. Integrasi Denda

### 2.1 Kondisi aktual

| Komponen | File | Perilaku |
|---|---|---|
| Kalkulator | `app/Services/Fines/FineCalculatorService.php` | `buildLateCharge()`, `buildDamageCharge()`, `buildLostCharge()` |
| Manajemen | `app/Services/Fines/FineManagementService.php` | `generateFromReturn()`, `createManualFine()`, `applyManualPayment()`, `syncMemberOutstandingFines()` |
| Model | `FineCase`, `FineCharge`, `FinePayment`, `FineTransaction` | |
| Gateway | `XenditService` (aktif), `MidtransService` (deprecated) | |

`FineCase::create()` di `generateFromReturn()` memakai `origin = 'automatic'`.

### 2.2 Setting denda yang sudah ada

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

### 2.3 Perubahan yang dibutuhkan

| # | Perubahan | Sifat |
|---|---|---|
| F-1 | `fine_cases.book_copy_id` (nullable, FK `SET NULL`) | Migration |
| F-2 | `FineManagementService::generateFromReturn()` menerima `?BookCopy` | Signature opsional (backward-compatible) |
| F-3 | `FineCalculatorService` menerima `replacement_price` dari eksemplar bila ada | Prioritas: `book_copies.replacement_price` → `books.replacement_price` → setting |
| F-4 | Denda kerusakan **manual** memakai `createManualFine()` | Tidak ada perubahan service |

### 2.4 Prioritas harga penggantian

```
1. book_copies.replacement_price     (jika diisi — buku langka/berbeda per unit)
2. books.replacement_price           (nilai judul)
3. settings.fine_lost                (fallback global)
```

Alasan: satu judul bisa punya eksemplar edisi berbeda dengan harga berbeda.

### 2.5 Alur denda saat pengembalian (target)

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

### 2.6 Matriks denda per hasil pengembalian

| `outcome` | `condition_in` | Denda keterlambatan | Denda kerusakan | Denda kehilangan |
|---|---|---|---|---|
| `returned` | `excellent` / `good` / `fair` | otomatis | tidak | tidak |
| `returned` | `poor` | otomatis | **manual** (staff isi) | tidak |
| `returned` | `damaged` | otomatis | **manual** (staff isi) | tidak |
| `lost` | **NULL** (wajib kosong) | otomatis | tidak | **otomatis** (`replacement_price`) |

> `lost` **bukan** nilai `condition_in`. Memasukkannya ke enum kondisi akan mengulang C-04 (satu kolom mencampur kondisi fisik dan status). Lihat ADR-002.

> Perbedaan penting dari sistem lama: `damaged` **tidak lagi** otomatis menagih `fine_damaged`. Staff memutuskan nominal berdasarkan pemeriksaan. Ini memenuhi BR-CIRC-07 dan menghindari sengketa.

### 2.7 Pemblokiran member

`syncMemberOutstandingFines()` tetap dipanggil setelah `fine_cases` dibuat. Efeknya `members.is_blocked_by_fine = true`.

Endpoint `POST /staff/scan/checkout` memeriksa `hasOutstandingFines()` sebelum memproses — perilaku sama dengan `BorrowingController::store()` baris 126-129.

### 2.8 Denda dan eksemplar `lost` di rak

Eksemplar yang hilang **di rak** (bukan saat dipinjam) **tidak** menghasilkan denda apa pun. Tidak ada member yang bertanggung jawab. Yang terjadi hanya:

- `circulation_status = lost`
- `books.stock` berkurang (via cache)
- kerugian dicatat sebagai laporan internal, bukan `fine_cases`

---

## 3. Integrasi Notifikasi

### 3.1 Kondisi aktual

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

### 3.2 Event baru yang dibutuhkan

| Konstanta baru | Pemicu | Penerima |
|---|---|---|
| `COPY_MAINTENANCE_STARTED` | eksemplar masuk `maintenance` | staff (in-app) |
| `COPY_MAINTENANCE_COMPLETED` | maintenance selesai | staff |
| `COPY_RETIRED` | eksemplar di-retire | admin |
| `COPY_LOST_CONFIRMED` | eksemplar dinyatakan hilang di rak | admin |
| `INSPECTION_ASSIGNED` | sesi inspeksi ditugaskan | staff yang ditugaskan |
| `LABEL_REPRINT_NEEDED` | `label_status = damaged` | admin |

> Semua event di atas bersifat **internal staff**. Tidak ada notifikasi push ke member untuk perubahan eksemplar — member hanya peduli pada status peminjamannya sendiri.

### 3.3 Event lama yang tetap dipakai

| Event | Pemicu di alur baru |
|---|---|
| `BOOK_BORROWED` | `checkout()` berhasil |
| `BORROWING_APPROVED` | konfirmasi peminjaman |
| `BORROWING_REJECTED` | penolakan |
| `BOOK_RETURNED` | `checkin()` berhasil |
| `BOOK_DUE_REMINDER` | command pengingat (tidak berubah) |
| `BOOK_OVERDUE` | command overdue (tidak berubah) |
| `BOOK_AVAILABLE` | **tidak dipicu** — reservasi belum diimplementasikan (GAP-03) |

### 3.4 Perubahan payload

Tambahkan `copy_code` pada payload `BOOK_BORROWED` dan `BOOK_RETURNED`:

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

### 3.5 Idempotency

Pola yang sudah ada: `idempotencyKey: "borrow-created:{$borrowing->id}"`. Pertahankan pola:

| Event | Key |
|---|---|
| checkout | `borrow-approved:{borrowing_id}` |
| checkin | `borrow-returned:{borrowing_id}` |
| maintenance | `maint-started:{maintenance_id}` |
| retire | `copy-retired:{copy_id}` |

---

## 4. Integrasi Laporan

### 4.1 Kondisi aktual

`ReportController` menyediakan:

| Endpoint | Isi |
|---|---|
| `GET /reports/borrowings` | Peminjaman per rentang tanggal |
| `GET /reports/members` | Anggota |
| `GET /reports/books` | Buku |
| `GET /reports/{type}/export` | PDF/XLSX (blob) |

Web memakai `dashboardService` + ekspor klien (`xlsx`, `jspdf`) di `ReportsView.vue`. `reportService` (server-side) **tidak dipakai**.

### 4.2 Laporan baru yang dibutuhkan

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

### 4.3 Perubahan laporan existing

| Laporan | Perubahan |
|---|---|
| Buku | Tambah kolom `total_copies`, `available_copies`; `stock` tetap ada |
| Peminjaman | Tambah kolom `copy_code`, `condition_out`, `condition_in` |
| Anggota | Tidak berubah |

### 4.4 Query patokan laporan R-4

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

### 4.5 Ekspor

| Format | Implementasi | Dependency |
|---|---|---|
| XLSX | `maatwebsite/excel` (sudah ada) atau `xlsx` di klien (sudah ada) | tidak ada |
| PDF | `jspdf` di klien (sudah ada) atau **PDF server (butuh library baru)** | ADR-006 |
| CSV | `fputcsv` PHP native | tidak ada |

---

## 5. Integrasi Media / Foto

### 5.1 Kondisi aktual

`MediaStorageController` + `IdentityStorageService` + `MediaStorageView.vue`. Penyimpanan: disk Laravel (`storage/app/...`), diakses via `resolveMediaUrl()`.

### 5.2 Penggunaan baru

| Foto | Disimpan di | Kolom |
|---|---|---|
| Foto kondisi sebelum perbaikan | `storage/copies/{copy_id}/before-*.jpg` | `copy_maintenance.photo_before` |
| Foto kondisi sesudah perbaikan | `storage/copies/{copy_id}/after-*.jpg` | `copy_maintenance.photo_after` |
| Foto bukti kerusakan saat kembali | `storage/copies/{copy_id}/return-*.jpg` | `book_copy_events.metadata.photos[]` |
| Foto inspeksi | `storage/copies/{copy_id}/inspection-*.jpg` | `copy_inspections.photos` (JSON) |

### 5.3 Aturan

| # | Aturan |
|---|---|
| M-1 | Path disimpan relatif, bukan URL absolut |
| M-2 | Format: JPEG, maks 2 MB per foto |
| M-3 | Resize maks 1600 px sisi terpanjang |
| M-4 | Foto **tidak** dihapus saat eksemplar di-retire (bukti audit) |
| M-5 | Retensi: **OPEN QUESTION (GAP-08)** — desain awal: simpan 3 tahun |
| M-6 | Foto tidak pernah dikirim ke mobile member |

### 5.4 Penamaan file

```
copies/{book_copy_id}/{context}-{YYYYMMDDHHMMSS}-{random6}.jpg
```

Contoh: `copies/12/return-20261115143022-a7f3c1.jpg`

---

## 6. Integrasi Pengaturan

### 6.1 Setting baru

| Key | Tipe | Default | Fungsi |
|---|---|---|---|
| `copy_reservation_ttl_hours` | int | 24 | Batas reservasi |
| `copy_label_required` | bool | true | Bila true, LB-03 diberlakukan |
| `copy_print_marks_applied` | bool | false | Cetak langsung menandai `applied` |
| `copy_photo_retention_days` | int | 1095 | Retensi foto |
| `copy_inspection_missing_threshold` | int | 2 | Jumlah sesi sebelum investigasi |
| `book_copy_enabled` | bool | false | Feature flag |

Semua memakai `Setting::get()` / `Setting::getInt()` yang sudah ada. Tidak ada tabel baru.

### 6.2 Setting yang tidak berubah

`fine_per_day`, `fine_grace_days`, `max_fine_per_book`, `fine_damaged`, `fine_lost`, `max_extensions`, `borrow_duration_days`.

---

## 7. Integrasi Autentikasi & Identitas

| Aspek | Perilaku |
|---|---|
| Token | Sanctum personal access token — tidak berubah |
| `processed_by` | `borrowings.processed_by` → `users.id` (sudah ada) |
| `book_copy_events.actor_id` | `users.id`, nullable untuk aksi sistem |
| `actor_role` | snapshot `users.role` saat aksi (agar histori tidak berubah bila role berubah) |
| Identitas member | `members.id`, bukan `users.id` — konsisten dengan `borrowings.member_id` |

> **Jangan** memakai `users.id` untuk merujuk member di tabel baru. Gunakan `members.id`.

---

## 8. Integrasi Scheduler

| Command | Frekuensi | Modul terdampak |
|---|---|---|
| `copies:expire-reservations` | 15 menit | `book_copies`, notifikasi |
| `books:recalculate-stock` | harian 02:00 | `books.stock` |
| `inspections:flag-missing` | harian 03:00 | `book_copies.needs_investigation` |
| `borrowings:mark-overdue` | harian 00:05 | `borrowings.status` (sudah ada pola) |
| `SendBorrowingReminderNotifications` | harian | **sudah ada** — jangan diubah |

`routes/console.php` sudah ada; daftarkan command di sana.

---

## 9. Matriks Dampak per Modul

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

---

## 10. Yang Sengaja Tidak Diintegrasikan

| Tidak diintegrasikan | Alasan |
|---|---|
| Reservasi / waitlist | GAP-03, di luar fase ini |
| Barcode 1D | Menunggu GAP-10 |
| RFID | Tidak diminta |
| API eksternal (OPAC, SLiMS) | Tidak diminta |
| Akuntansi/aset | Tidak diminta |
| Prediksi kerusakan (ML) | Berlebihan |
