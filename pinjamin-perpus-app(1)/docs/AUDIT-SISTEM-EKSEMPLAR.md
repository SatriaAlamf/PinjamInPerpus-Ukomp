# Audit Sistem Manajemen Eksemplar (Book Copy Management)

**Proyek:** PinjamIn Perpustakaan — `pinjamin-perpus-app(1)`
**Cakupan:** Backend Laravel (`backend-laravel`), Web Staff (`web-staff-vite`), Mobile Android (`mobileandroid`)
**Sifat dokumen:** Deskripsi **implementasi aktual** (bukan desain cita-cita) + analisis kompleksitas + usulan penyederhanaan
**Status:** Draft untuk audit pemilik sistem (belum ada perubahan kode)

---

## 0. Ringkasan Satu Halaman

### 0.1 Apa itu "eksemplar" di sistem ini

Sebelum fitur ini ada, sistem hanya mengenal **buku (judul)** dengan kolom `books.stock` berupa angka. Tidak ada konsep "salinan fisik mana yang saya pegang".

Fitur *Book Copy Management* menambahkan entitas **`book_copies`** = satu baris fisik di rak:

```
Buku "Laskar Pelangi" (book_id = 12, stock = 3)
  ├─ PIP-EX-0012-0001   → rak A-01, kondisi good,    Tersedia
  ├─ PIP-EX-0012-0002   → rak A-01, kondisi fair,    Dipinjam (anggota #88)
  └─ PIP-EX-0012-0003   → rak A-02, kondisi damaged, Pemeliharaan
```

Setiap eksemplar punya **kode unik** (`copy_code`) yang dicetak sebagai QR dan ditempel di fisik buku. Scan QR = identifikasi **unit**, bukan **judul**.

### 0.2 Tiga aktor yang menyentuh eksemplar

| Aktor | Peran | Bisa apa |
|---|---|---|
| **Staf (Web Staff)** | admin, book_manager, kasir | registrasi, cetak label, verifikasi, checkout/checkin, opname, pemeliharaan, rekonsiliasi, retire |
| **Anggota (Mobile Android)** | member | **hanya membaca** kelayakan eksemplar + mengajukan permintaan pinjam/kembali/perpanjang |
| **Sistem** | Observer + Service | sinkronisasi `books.stock`, tulis event log, guard transisi, notifikasi staf |

**Penting:** mobile **tidak pernah** mengubah status eksemplar. Semua mutasi status eksemplar berasal dari Web Staff. Mobile hanya memberi *niat* (request), staf yang mengeksekusi.

### 0.3 Angka kunci (untuk mengukur kompleksitas)

| Dimensi | Jumlah | Catatan |
|---|---|---|
| Status sirkulasi | **6** | `pending_label`, `available`, `on_loan`, `maintenance`, `lost`, `retired` |
| Kondisi fisik | **5** | `excellent`, `good`, `fair`, `poor`, `damaged` |
| Status label | **4** | `pending`, `printed`, `applied`, `damaged` |
| Aksi transisi | **11** | 9 aksi sederhana + `checkin` (3 outcome) + `manual_correction` (bebas) |
| Guard/validasi transisi | **9 jenis** | alasan min-N, konfirmasi kode, kondisi wajib, foto wajib, role khusus, dll |
| Tabel database baru | **5** | `book_copies`, `book_copy_events`, `inspection_sessions`, `copy_inspections`, `copy_maintenance` |
| Nilai enum domain | **±75** | tersebar di 9 enum + 6 tabel |
| Service backend | **10** | lihat §3.1 |
| Endpoint staf | **40** | 27 eksemplar + 4 pemeliharaan + 6 opname + 3 notifikasi (lihat §9) |
| Endpoint mobile | **1** | `POST /mobile/copies/eligibility` |
| Halaman/komponen Web Staff | **12** | 9 tab + detail + opname-run + sirkulasi (lihat §5) |
| Permission `copies.*` | **18** | lihat §8 |
| Feature flag | **2** | `COPIES_STOCK_SOURCE`, `COPIES_ENFORCE_CHECKOUT` |

### 0.4 Kesimpulan audit (singkat)

Kerumitan yang Anda rasakan **bukan ilusi**, dan sumbernya bisa ditunjuk tepat:

1. **Status dipecah jadi 3 dimensi terpisah** (`circulation_status` × `condition` × `label_status`) yang saling mempengaruhi tanpa satu tabel aturan terpusat di UI → staf harus menghafal kombinasi.
2. **Ada dua sumber kebenaran stok** yang hidup bersamaan: `books.stock` (legacy, dipakai peminjaman) dan hitungan `book_copies` (baru, dipakai eksemplar). Ini menghasilkan halaman "Rekonsiliasi" dan "Kesiapan" yang sebenarnya hanya ada untuk menjembatani dua sumber itu.
3. **Aturan bisnis tersebar di 3 tempat**: service (guard), Form Request (validasi bentuk), dan view Vue (aksi mana yang tampil). Ketiganya bisa tidak sinkron (§12.2 memuat 6 contoh nyata).
4. **Dua jalur untuk tujuan yang sama**: `/copies/{id}/override` vs aksi `correct_return` / `manual_correction`; `POST /maintenance` vs aksi `send_to_maintenance`; scan di halaman Scan vs scan di halaman Sirkulasi.
5. **Mobile punya salinan logika kelayakan sendiri** (`Mobile\CopyController::evaluate()`) yang berbeda dari `LoanService::assertCanBorrow()` — dua definisi "boleh dipinjam" di satu sistem.

Paket penyederhanaan konkret ada di **§11**. Yang paling murah dan berdampak besar ada di §11.1 (dampak ±3 file, tanpa migrasi).

---

## 1. Konsep Domain

### 1.1 Entitas inti dan relasinya

```
books (judul)
  └── 1..N book_copies (eksemplar fisik)
          ├── N book_copy_events      (log append-only, semua kejadian)
          ├── N borrowings            (book_copy_id = unit yang dipinjam)
          ├── N copy_inspections      (hasil opname per unit)
          ├── N copy_maintenance      (kasus perbaikan per unit)
          └── N fine_cases            (denda yang menempel ke unit)

locations (rak/lokasi) ──1..N── book_copies

inspection_sessions (sesi opname)
  └── N copy_inspections

users (staf) ── created_by / actor_id / pic_user_id / assigned_to
members (anggota) ──1..N── borrowings
```

### 1.2 Tiga dimensi status yang **terpisah**

Ini inti kerumitan sistem. Satu eksemplar memiliki **tiga** keadaan yang berdiri sendiri:

| Dimensi | Kolom | Nilai | Diubah oleh |
|---|---|---|---|
| **Sirkulasi** (di mana unit ini) | `circulation_status` | 6 nilai | `CopyStatusService` **satu-satunya penulis** |
| **Kondisi** (bagaimana fisiknya) | `condition` | 5 nilai | `CopyStatusService::changeCondition()` atau ikut transisi |
| **Label** (status stiker QR) | `label_status` | 4 nilai | `LabelService` atau `verify_label` |

**Aturan pemisahan (tertanam di kode):**
- Ubah kondisi **tidak** mengubah status sirkulasi (`CD-02`).
- Ubah status **boleh** sekaligus mengubah kondisi bila konteks menyertakan `condition`.
- Opname **tidak** mengubah status sirkulasi, hanya kondisi + `last_inspected_at` (`BE-11`).

Kombinasi yang mungkin = 6 × 5 × 4 = **120 kombinasi**, tapi hanya sebagian yang bermakna. Sistem tidak memvalidasi semua kombinasi; ia hanya memvalidasi **aksi** (transisi). Artinya: secara teori bisa ada data aneh (mis. `available` + `damaged`) bila dibuat lewat `manual_correction`.

### 1.3 Identitas eksemplar

| Field | Format | Imutabel | Keterangan |
|---|---|---|---|
| `id` | integer | ya | primary key internal |
| `ulid` | 26 char | ya | identitas publik |
| `copy_code` | `PIP-EX-{book_id:04d}-{seq:04d}` → `PIP-EX-0012-0003` | ya | dicetak sebagai QR |
| `copy_seq` | 1..9999 | ya | urutan dalam satu judul |

- Generator: `CopyCodeGenerator` — **wajib** dipanggil di dalam `DB::transaction` (melempar `LogicException` bila tidak), mengunci baris `books` lalu `MAX(copy_seq)+1`.
- Normalisasi input scan manual: `PIP-EX-0007-0003`, `pip ex 7 3`, `0007-0003` → semua jadi `PIP-EX-0007-0003`.

### 1.4 Payload QR eksemplar

```json
{
  "type": "copy",
  "copy_code": "PIP-EX-0012-0003",
  "ulid": "01J8Z...",
  "book_id": 12
}
```

**Resolver QR (`CopyQrResolver`) menerima 5 format** — inilah salah satu sumber kerumitan:

| Urutan | Format masuk | Hasil |
|---|---|---|
| 1 | JSON `{"type":"copy",...}` | `type=copy` |
| 2 | JSON `{"type":"book","id":12}` | `type=book` |
| 3 | String `PIP-EX-0012-0003` (setelah normalisasi) | `type=copy` |
| 4 | ISBN 10–17 karakter (`978...`) | `type=book` |
| 5 | Angka ≤ 9 digit (`12`) | `type=book` |
| — | selain itu | `type=unknown` |

Konsekuensi: satu kotak scan bisa menerima **QR eksemplar** *dan* **QR judul lama**. Banyak logika hilir harus menangani dua kasus (`if ($result['copy'] === null)`), dan itulah alasan mobile punya "fallback QR judul lama" (§6.4).

---

## 2. Skema Data

### 2.1 `book_copies`

| Kolom | Tipe | Default | Keterangan |
|---|---|---|---|
| `id` | bigint PK | — | |
| `ulid` | char(26) unique | — | |
| `copy_code` | varchar(24) unique | — | |
| `book_id` | bigint FK → books (restrict) | — | |
| `copy_seq` | smallint | — | unique(`book_id`,`copy_seq`) |
| `location_id` | bigint FK → locations (null) | null | rak |
| `circulation_status` | enum(6) | `pending_label` | |
| `condition` | enum(5) | `good` | |
| `label_status` | enum(4) | `pending` | |
| `acquired_at` | date | null | tidak boleh masa depan |
| `acquisition_source` | enum(purchase/donation/transfer/other) | null | |
| `acquisition_price` | int | null | |
| `replacement_price` | int | null | harga penggantian (untuk denda) |
| `needs_investigation` | bool | false | di-set opname |
| `investigation_opened_at` | timestamp | null | |
| `lost_reported_at` | timestamp | null | |
| `retired_at` | timestamp | null | |
| `retired_reason` | varchar(255) | null | |
| `last_inspected_at` | timestamp | null | di-set opname |
| `notes` | text | null | |
| `created_by` | bigint FK → users | null | |

**Tidak ada** kolom `reserved`, **tidak ada** tabel reservasi (keputusan `D-09`).

### 2.2 `book_copy_events` (append-only)

`book_copy_id`, `event_type` (24 nilai, lihat §4.6), `from_status`, `to_status`, `from_condition`, `to_condition`, `actor_id`, `actor_role`, `reason`, `metadata` (JSON), `ip_address`, `created_at`.

Ditulis **hanya** lewat `CopyHistoryWriter` (`R-ST03`, `RH-01`). Tidak ada endpoint update/delete.

### 2.3 `inspection_sessions`

`code` (`INS-2026-0001`), `name`, `scope_type` (all/category/location/custom), `scope_category_id`, `scope_location_id`, `scheduled_date`, `started_at`, `completed_at`, `status` (draft/scheduled/in_progress/completed/completed_with_gaps), `assigned_to`, `created_by`, `notes`.

### 2.4 `copy_inspections`

`inspection_session_id`, `book_copy_id`, `result` (found/not_found/skipped/damaged), `condition_observed`, `location_observed_id`, `notes`, `photos` (JSON), `inspected_by`, `inspected_at`. Unique(`inspection_session_id`,`book_copy_id`) → scan ulang = update baris yang sama.

### 2.5 `copy_maintenance`

`book_copy_id`, `source` (inspection/return/report/manual), `inspection_id`, `borrowing_id`, `severity` (minor/moderate/severe), `status` (reported/assessed/in_progress/completed/unrepairable/cancelled), `action` (repair_internal/repair_external/replace/retire), `description`, `estimated_cost`, `actual_cost`, `vendor`, `pic_user_id`, `started_at`, `completed_at`, `photo_before`, `photo_after`, `created_by`.

### 2.6 Perubahan pada tabel lama

- **`borrowings`**: + `book_copy_id`, + `requested_copy_code`, + `loan_batch_id`, + `checkout_key`, + `condition_on_loan`.
- **`fine_cases`**: + `copy_id`.

### 2.7 Sinkronisasi `books.stock` (cache)

`BookCopyObserver` menjadikan `books.stock` **cache absolut** dari jumlah eksemplar dengan status **bukan** `retired`/`lost`:

```php
count(book_copies where book_id=X and status not in ('retired','lost'))
```

- Rekalkulasi **absolut** (bukan increment) → aman terhadap update berulang.
- Bisa ditahan sementara: `BookCopyObserver::suppress()` / `restore()`.
- Rekalkulasi massal: `BookCopyObserver::syncAll()` (dipakai command `copies:sync-stock`).

---

## 3. Peta Kode

### 3.1 Backend — Service (semua aturan bisnis di sini)

| File | Tanggung jawab | Menulis tabel |
|---|---|---|
| `CopyStatusService` | **Satu-satunya** penulis `circulation_status`; matriks transisi; guard | `book_copies`, `book_copy_events` |
| `CopyRegistrationService` | Registrasi single/bulk (maks 100), all-or-nothing | `book_copies` + event |
| `CopyCodeGenerator` | Buat `ulid`/`copy_code`/`copy_seq`; normalisasi kode | — |
| `CopyQrResolver` | Resolusi 5 format QR/kode | — (read-only) |
| `CopyQueryService` | Query baca: paginate, filter, stats | — |
| `CopyHistoryWriter` | Satu-satunya penulis `book_copy_events` | `book_copy_events` |
| `LabelService` | Kandidat label, preview (maks 50), mark-printed, reprint | `book_copies` + event |
| `InspectionService` | Sesi opname, scan, complete, flag investigasi | `inspection_sessions`, `copy_inspections` |
| `MaintenanceService` | Siklus kasus pemeliharaan; delegasi transisi ke `CopyStatusService` | `copy_maintenance` + event |
| `ReconciliationService` | Deteksi drift `stock` vs copies; `sync_cache` / `register_missing` | `books`, `book_copies` |
| `LoanService` | Aturan peminjaman; **memanggil** `CopyStatusService` untuk checkout/checkin/renew | `borrowings` |

### 3.2 Backend — Controller

| File | Endpoint prefix |
|---|---|
| `BookCopyController` | `/copies` (list, CRUD, transition, override, lost, retire, scan, activity, stats) |
| `CopyLabelController` | `/copies/labels`, `/copies/{id}/label/reprint` |
| `CopyInspectionController` | `/inspection-sessions` |
| `CopyMaintenanceController` | `/maintenance` |
| `CopyReconciliationController` | `/copies/reconciliation` |
| `CopyEvidenceController` | `/copies/evidence` |
| `Mobile\CopyController` | `/mobile/copies/eligibility` |

### 3.3 Web Staff — Halaman

| Route | View | Fungsi |
|---|---|---|
| `/copies` | `CopiesView.vue` | daftar + filter + modal detail + notifikasi staf |
| `/copies/new` | `CopyRegistrationView.vue` | registrasi single/bulk |
| `/copies/scan` | `CopyScanView.vue` | scan QR → info + aksi cepat |
| `/copies/labels` | `CopyLabelView.vue` | kandidat label, preview, cetak, mark-printed |
| `/copies/inspections` | `CopiesInspectionsView.vue` | daftar/buat sesi opname |
| `/copies/inspections/:id` | `CopyInspectionRunView.vue` | jalankan opname (scan per unit) |
| `/copies/maintenance` | `CopiesMaintenanceView.vue` | papan kasus pemeliharaan |
| `/copies/reconcile` | `CopiesReconcileView.vue` | drift stok + terapkan koreksi |
| `/copies/activity` | `CopiesActivityView.vue` | log aktivitas semua eksemplar |
| `/copies/readiness` | `CopiesReadinessView.vue` | konsol kesiapan rollout (read-only) |
| `/copies/:id` | `CopyDetailView.vue` | detail + riwayat + aksi transisi |
| `/circulation` | `CirculationView.vue` | checkout/checkin berbasis eksemplar (keranjang) |

Komponen pendukung: `CopySubNav.vue` (tab hub), `CopyScanInput.vue`, `InlineCopyScanner.vue`, `CopyCameraScanner.vue`, `CheckoutBasket.vue`, `CheckoutSummary.vue`, `ReturnPanel.vue`.

Service frontend: `src/services/copyService.ts` (696 baris, ±45 method, satu-satunya gerbang API eksemplar).

### 3.4 Mobile Android — Bagian yang menyentuh eksemplar

| File | Peran |
|---|---|
| `data/remote/ApiService.kt` | `@POST("mobile/copies/eligibility")`, `@POST("mobile/catalog/find-by-qr")` |
| `data/remote/response/CopyEligibilityResponse.kt` | DTO respons |
| `data/repository/CopyRepository.kt` | pemanggilan eligibility |
| `ui/viewmodel/QrScannerViewModel.kt` | 4 mode scan → eligibility → aksi |
| `ui/screens/scanner/QRScannerScreen.kt` | UI kamera |

Tidak ada layar "daftar eksemplar", tidak ada aksi mutasi, tidak ada label/opname/pemeliharaan di mobile.

---

## 4. State Machine (Inti Sistem)

### 4.1 Diagram status sirkulasi

```
                     ┌──────────────────────┐
   registrasi ──────▶│    pending_label     │
                     └──────────┬───────────┘
                                │ verify_label
                                ▼
      ┌──── checkin             ┌──────────────┐   report_lost    ┌────────┐
      │  (returned_good)        │   available  │─────────────────▶│  lost  │
      │                         └──────┬───────┘                  └───┬────┘
      │                                │ checkout                     │ resolve_found
      │                                ▼                              │
      │                     ┌────────────────────┐                    │
      ├─────────────────────│      on_loan       │                    │
      │  checkin(damaged)   └────────────────────┘                    │
      │                              │ renew (tetap on_loan)          │
      ▼                              ▼                               ▼
┌─────────────┐   complete_maintenance   ┌──────────┐          ┌──────────────┐
│ maintenance │─────────────────────────▶│ available│◀─────────│   available  │
└──────┬──────┘                          └──────────┘          └──────────────┘
       │
       │ retire (atau tidak layak diperbaiki)
       ▼
┌──────────┐  ← TERMINAL: semua aksi ditolak
│ retired  │
└──────────┘
```

Catatan: `retire` juga bisa dari `available`, `pending_label`, dan `lost`.

### 4.2 Matriks transisi lengkap (sumber: `CopyStatusService`)

| # | Aksi (kode API) | Dari | Ke | Event | Guard wajib | Permission minimal |
|---|---|---|---|---|---|---|
| T-01 | `verify_label` | `pending_label` | `available` | `label_verified` | `label_status` ∈ {`printed`,`applied`}; otomatis set `applied` | `copies.update` |
| T-02 | `send_to_maintenance` | `available`, `pending_label` | `maintenance` | `maintenance_opened` | alasan ≥ 5 char | `copies.status.update` |
| T-03 | `retire` | `available`, `pending_label`, `lost`, `maintenance` | `retired` | `retired` | alasan ≥ 30 char; **`confirm_code` = `copy_code`** (hanya bila asal `available`/`pending_label`) | `copies.retire` |
| T-04 | `checkout` | `available` | `on_loan` | `loaned` | kondisi ∈ {`excellent`,`good`,`fair`} | `copies.status.update` |
| T-05 | `checkin` + `outcome=returned_good` | `on_loan` | `available` | `returned` | `condition` wajib | `copies.status.update` |
| T-06 | `checkin` + `outcome=returned_damaged` | `on_loan` | `maintenance` | `returned` | `condition` wajib **dan** foto ≥ 1 bila kondisi `poor`/`damaged` | `copies.status.update` |
| T-07 | `checkin` + `outcome=lost` | `on_loan` | `lost` | `returned` | `condition` wajib; **foto tidak wajib** (bukti = berita acara) | `copies.status.update` |
| T-08 | `report_lost` | `available`, `pending_label` | `lost` | `marked_lost` | alasan ≥ 5 char; set `lost_reported_at` | `copies.lost.report` |
| T-09 | `resolve_found` | `lost` | `available` | `found` | `condition` wajib; clear `lost_reported_at` | `copies.lost.resolve` |
| T-10 | `complete_maintenance` | `maintenance` | `available` | `maintenance_completed` | — | `copies.maintenance.manage` |
| T-11 | `renew` | `on_loan` | `on_loan` | `loan_extended` | — | `copies.status.update` |
| T-12 | `correct_return` | `on_loan` | `available` | `manual_correction` | alasan ≥ 10 char | `copies.override` |
| T-13 | `manual_correction` | semua kecuali `retired` | `to_status` bebas | `manual_correction` | alasan ≥ 10 char; `to_status` valid | `copies.override` |
| — | aksi apa pun dari `retired` | `retired` | ditolak | — | `CopyTransitionException::terminal` | — |

### 4.3 Guard tambahan yang berlaku menyeluruh

1. **Row lock**: setiap transisi mengunci baris (`lockForUpdate`) di dalam `DB::transaction`.
2. **Alasan minimum** berbeda per aksi: `retire` 30, `correct_return`/`manual_correction` 10, `send_to_maintenance`/`report_lost` 5.
3. **Konfirmasi kode**: hanya `retire` dari status rak, harus mengetik ulang `copy_code` — dan bandingkan lewat `/override` juga (`confirm_code`).
4. **Efek samping `retire`**: kirim `StaffNotification` ke semua user role `admin` + `book_manager` (`StaffNotifier::copyRetired`).
5. **`checkout`** tidak menulis `loan_batch_id` (itu tugas `LoanService`) dan tidak memvalidasi kuota anggota — kuota adalah urusan `LoanService`.

### 4.4 Aturan kondisi (CD)

Peringkat kondisi: `damaged(0) < poor(1) < fair(2) < good(3) < excellent(4)`.

| Aturan | Implementasi |
|---|---|
| **CD-01** Turun peringkat wajib alasan ≥ 5 char | `changeCondition()` |
| **CD-02** Ubah kondisi tidak mengubah sirkulasi | `changeCondition()` hanya menulis `condition` |
| **CD-03** Naik peringkat hanya `admin` / `book_manager` | cek `actor_role` → 403 `CONDITION_UPGRADE_FORBIDDEN` |
| **CD-06** Hanya `excellent`/`good`/`fair` yang boleh dipinjam | `CopyCondition::isLoanable()` dipakai di `checkout` dan `isLoanable()` |

⚠️ **Temuan:** `InspectionService::scan()` memanggil `changeCondition()` saat `condition_observed` diisi. Artinya **staf kasir tidak bisa menaikkan kondisi lewat opname** — akan kena 403 CD-03. Ini kemungkinan tidak disengaja.

### 4.5 Aturan label (LB)

| Aturan | Implementasi |
|---|---|
| **LB-01** Verifikasi label hanya setelah `printed`/`applied` | guard T-01 |
| **LB-02** `copy_code` tidak boleh berubah saat cetak ulang | `LabelService` tidak menyentuh kolom identitas |
| **LB-03** `verify_label` = stiker terpasang → `label_status = applied` | `statusAttributes()` |
| Maks 50 label per preview/cetak | `LabelService::MAX_PREVIEW = 50` |
| Skip saat mark-printed bila `retired` atau sudah `applied` | `markPrinted()` mengembalikan `skipped[]` dengan alasan |
| Reprint dari `damaged` | event jadi `label_reprinted`, bukan `label_printed` |

Alur label: `pending` → (mark-printed) → `printed` → (verify_label) → `applied` → (rusak) → `damaged` → (reprint) → `printed`.

### 4.6 Tipe event log (24 nilai)

`registered`, `updated`, `location_changed`, `condition_changed`, `label_printed`, `label_reprinted`, `label_verified`, `borrow_requested`, `request_cancelled`, `return_requested`, `extension_requested`, `loaned`, `returned`, `loan_extended`, `renewed`, `inspected`, `maintenance_opened`, `maintenance_updated`, `maintenance_completed`, `marked_lost`, `found`, `retired`, `scan_mismatch`, `manual_correction`.

Dari 24 tipe ini, **8 tipe tidak pernah ditulis oleh kode saat ini**: `location_changed`, `borrow_requested`, `request_cancelled`, `return_requested`, `extension_requested`, `renewed`, `inspected`, `scan_mismatch`. Artinya enum lebih luas dari implementasi — calon kebingungan saat audit log.

---

## 5. Alur Lengkap di Web Staff

Hub eksemplar punya **9 tab** (`CopySubNav.vue`) yang muncul sesuai permission. Di bawah ini alur per halaman, urut sesuai siklus hidup.

### 5.1 Registrasi eksemplar — `/copies/new`

**Tujuan:** mengubah "judul dengan stok 3" menjadi "3 baris fisik dengan kode".

1. Staf pilih **judul** (buku) → isi `location_id` (opsional), `condition` (default `good`), `acquired_at`, `acquisition_source`, `acquisition_price`, `replacement_price`, `notes`.
2. Isi `quantity` (1–100). `POST /copies` (single, quantity boleh >1) atau `POST /copies/bulk` (quantity ≥ 2).
3. Backend (`CopyRegistrationService::register`):
   - validasi quantity 1..100 dan `condition` valid
   - `DB::transaction` → lock baris `books`
   - resolve lokasi (harus `is_active`) dan tanggal (tidak boleh masa depan)
   - buat `batch` ULID
   - **suppress observer** → loop N kali: generate identitas, simpan baris, tulis event `registered` dengan metadata `{batch, quantity, source}`
   - **restore observer** → `BookCopyObserver::syncBook()`
4. Semua eksemplar lahir dengan `pending_label` + label `pending`. **Belum bisa dipinjam.**
5. Response: `copies[]`, `generated_codes[]`, `batch`.

**Sifat:** all-or-nothing. Satu gagal → seluruh batch rollback.

### 5.2 Label & QR — `/copies/labels`

1. `GET /copies/labels` → kandidat default: `label_status` ∈ {`pending`,`printed`}; filter `book_id`/`q`.
2. Staf centang unit → `POST /copies/labels/preview` dengan `codes[]` → mengembalikan `labels[]` (judul, penulis, ISBN, lokasi, `label_status`, `payload` QR) + `missing[]`.
   - maks 50 kode; kode dinormalisasi; duplikat dibuang
   - payload = JSON `{type:copy, copy_code, ulid, book_id}`
3. Cetak di browser (80×50 mm). **Server tidak membuat PDF** (fase 2 belum).
4. Setelah cetak → `POST /copies/labels/mark-printed` dengan `ids[]`:
   - per unit dalam transaksi sendiri
   - skip bila `retired` atau sudah `applied` (dikembalikan di `skipped[]` beserta alasan)
   - set `label_status = printed`, tulis event `label_printed` / `label_reprinted`
5. Tempel stiker di fisik buku → **verifikasi** (lihat §5.4) atau dari halaman scan.
6. Reprint: `POST /copies/{id}/label/reprint`.

**Alternatif QR per unit:** `GET /copies/{id}/qr` mengembalikan SVG data-URI (`copies.qr.view`).

### 5.3 Scan — `/copies/scan`

1. Kamera/manual input (`CopyScanInput`, `CopyCameraScanner`) → kirim kode.
2. `POST /copies/lookup` (`{code}`) → `CopyQrResolver` menebak: copy / book / unknown.
3. Bila `copy`: tampil status, kondisi, label, lokasi, `loanable`; tombol aksi cepat tersedia sesuai status.
4. Bila `book`: hanya info judul + jumlah salinan (tidak ada aksi transisi).
5. Batch: `POST /copies/lookup/batch` (maks 50) — dipakai untuk verifikasi massal / opname cepat.

### 5.4 Detail eksemplar — `/copies/:id`

Menampilkan: identitas, judul, lokasi (bisa diubah lewat `PUT /copies/{id}`), ketiga status, harga, tanggal, `active_borrowing` (bila punya `borrowings.view`), dan riwayat 50 event terakhir.

**Aksi yang muncul bergantung status × permission** (`CopyDetailView.vue`):

| Status saat ini | Aksi yang tampil | Permission UI |
|---|---|---|
| `pending_label` + label `printed`/`applied` | **Verifikasi Label** | `copies.update` |
| `available`, `pending_label` | Kirim ke Pemeliharaan | `copies.status.update` |
| `available`, `pending_label` | Laporkan Hilang | `copies.lost.report` |
| `maintenance` | Selesai Pemeliharaan | `copies.maintenance.manage` |
| `lost` | Tandai Ditemukan (wajib kondisi) | `copies.lost.resolve` |
| `on_loan` | Koreksi Manual (`correct_return`) | `copies.override` |
| ≠ `retired` | Retire Eksemplar (alasan ≥30 + ketik kode) | `copies.retire` |
| selalu (≠ retired) | Ubah Kondisi | `copies.condition.update` |
| selalu (≠ retired) | Cetak ulang label | `copies.label.print` |
| admin | **Override** (modal terpisah → `POST /copies/{id}/override`) | `copies.override` |

**Dua jalur koreksi yang tumpang tindih:**

- Tombol "Koreksi Manual" (status `on_loan`) → `POST /copies/{id}/transition` dengan `action=correct_return` + `to_status` yang **diabaikan backend** (backend hanya mengarahkan `on_loan` → `available`).
- Modal Override → `POST /copies/{id}/override` dengan `to_status` bebas + `confirm_code`.

→ Staf melihat dua tombol yang tampak sama-sama "koreksi manual" dengan perilaku berbeda. Ini **poin revisi #1** (§10.4).

### 5.5 Sirkulasi berbasis eksemplar — `/circulation`

Ini titik temu eksemplar dengan peminjaman.

**Checkout (staf menyerahkan buku):**

1. Cari & pilih anggota (`MemberSearchPanel`).
2. Scan `copy_code` (`CopyScanInput`) → `POST /copies/lookup`.
   - tolak bila `!loanable` / status ≠ `available` / duplikat di keranjang / anggota sudah meminjam unit itu
   - peringatan bila kondisi `poor` ("periksa fisik sebelum diserahkan")
3. Item masuk keranjang (`CheckoutBasket`), satu baris = satu `copy_code`.
4. Submit → `LoanService::createLoan` per item dengan `preferredCopy`.
5. Di dalam transaksi: lock `books` → lock `members` → validasi kuota/denda/duplikat → buat `borrowing` (`status=active`) → `assignCopy()` memilih unit (preferred atau `copy_seq` terkecil yang `available`) → `CopyStatusService::apply('checkout')` → `on_loan` + event `loaned`.

**Check-in (pengembalian):**

1. Cari transaksi / scan unit.
2. Pilih kondisi kembali: `good` / `fair` / `poor` / `damaged` / `lost`.
3. Upload foto bukti bila rusak → `POST /copies/evidence` (maks 2 MB, JPG/PNG/WEBP) → dapat `path`.
4. Submit → `LoanService::returnLoan`:
   - tutup pinjaman (`returned`, `return_date`, `fine=0`)
   - buat denda (`FineManagementService::generateFromReturn`) — komit bersama
   - `releaseCopy()` memetakan kondisi → outcome (`good/fair` → `returned_good`; `poor/damaged` → `returned_damaged`; `lost` → `lost`) lalu `apply('checkin')`
5. Status akhir unit: `available` / `maintenance` / `lost`.

**Penting:** bila `COPIES_ENFORCE_CHECKOUT=false` (default saat ini), checkout **boleh tanpa memilih eksemplar** → `book_copy_id` = NULL → jalur lama `books.stock` yang dipakai. Inilah dual-source-of-truth (§10.2).

### 5.6 Pemeriksaan / Stock Opname — `/copies/inspections`

**Buat sesi:**

1. `POST /inspection-sessions` → `{name, scope_type, scope_category_id|scope_location_id, scheduled_date, assigned_to, notes}`.
2. Kode otomatis `INS-{tahun}-{0001}`.
3. Status: `scheduled` bila tanggal > hari ini, selain itu `draft`.

**Jalankan:**

1. `POST /inspection-sessions/{id}/start` → `in_progress`, isi `started_at`, `assigned_to` fallback ke actor.
2. Per unit yang dipindai: `POST /inspection-sessions/{id}/scan` → `{code, result, condition_observed?, location_observed_id?, notes?, photos?}`
   - tolak bila sesi belum `in_progress`
   - tolak bila unit `retired`
   - tolak bila **di luar cakupan** (`scope_type` category/location) — ⚠️ `custom` diperlakukan sebagai `all`
   - `updateOrCreate` pada (`session`,`copy`) → scan ulang menimpa hasil sebelumnya
   - bila `condition_observed` diisi → delegasi `changeCondition()` (kena aturan CD-01/CD-03)
3. `POST /inspection-sessions/{id}/complete`:
   - hitung `summary` per result
   - status akhir: `completed_with_gaps` bila ada `not_found` atau `damaged`, selain itu `completed`
   - `last_inspected_at = now()` untuk unit `found` + `damaged` saja
   - `flagMissingTwice()`: unit yang `not_found` di sesi ini **dan** di sesi selesai sebelumnya → `needs_investigation = true`
4. Hasil: unit **tidak** otomatis jadi `lost` — hanya ditandai perlu investigasi (keputusan `BE-11`).

### 5.7 Pemeliharaan — `/copies/maintenance`

**Siklus kasus:**

```
reported ──assess──▶ assessed ──start──▶ in_progress ──complete(layak)──▶ completed
    │                                          │
    │                                          └──complete(tidak layak + action=retire)──▶ unrepairable → unit retired
    └──cancel──▶ cancelled  (dari status mana pun yang masih open)
```

1. **Buat kasus** (`POST /maintenance`): `book_copy_id`, `severity`, `description` (≥5), `action`, `estimated_cost`, `pic_user_id`, `source`, `photo_before`.
   - tolak bila unit `retired` atau `on_loan`
   - bila unit `available`/`pending_label` → otomatis `send_to_maintenance` (unit → `maintenance`)
2. **Assess** (`PUT /maintenance/{id}` `action=assess`): isi `severity`, `action_type`, `estimated_cost`, `pic_user_id`.
3. **Start** (`action=start`): isi `started_at`.
4. **Selesai** (`POST /maintenance/{id}/complete`): `layak` (bool), `condition`, `actual_cost`, `notes`, `photo_after`.
   - `layak=true` **wajib** `condition` (kalau tidak → 422 `CONDITION_REQUIRED`)
   - `layak=true` → unit `complete_maintenance` → `available`
   - `layak=false` + `action=retire` → kasus `unrepairable`, unit `retire` (alasan otomatis `"Tidak dapat diperbaiki: ..."`)
   - `layak=false` tanpa `retire` → kasus `completed` tapi unit **tetap** `maintenance` (⚠️ unit menggantung, §12.1)
5. **Batal** (`action=cancel`): alasan ≥5 → `cancelled`. **Unit tetap** `maintenance` (⚠️ tidak dikembalikan ke `available`).

### 5.8 Rekonsiliasi — `/copies/reconcile`

Halaman ini **hanya ada** karena `books.stock` dan hitungan `book_copies` bisa berbeda.

1. `GET /copies/reconciliation` → daftar judul yang `stock ≠ count(copies non-retired/lost)`, dengan `copies_total`, `copies_active`, `copies_retired`, `copies_lost`. Filter `type=over|under`.
2. `GET /copies/reconciliation/summary` → `{books, drifted, over, under, stock_total, copies_active}`.
3. Aksi per judul (`POST /copies/reconciliation/apply`), alasan ≥10 char:
   - **`sync_cache`**: `books.stock` disetel = jumlah copies aktif. Tidak menghapus/membuat unit.
   - **`register_missing`**: bila `stock > copies_active`, buat `stock - copies_active` unit baru (`pending_label`, source `reconciliation`, maks 100).
4. Dicatat ke `AuditLogger` sebagai `book.stock_reconciled`.

### 5.9 Aktivitas — `/copies/activity`

`GET /copies/activity` → semua `book_copy_events` terbaru, filter `event_type` dan `q` (kode/judul). Read-only.

### 5.10 Kesiapan Rollout — `/copies/readiness`

Read-only. Menjawab: *"sudah aman mengaktifkan `stock_source=copies` + `enforce_checkout=true`?"*

Menampilkan statistik status, `drifted`, jumlah `pending_label`, jumlah `lost`, jumlah `needs_investigation`. **Tidak mengubah konfigurasi** — flag tetap diubah manual di `.env`.

| Flag | Default | Efek bila `copies`/`true` |
|---|---|---|
| `COPIES_STOCK_SOURCE` | `legacy` | `Book::getAvailableStockAttribute` menghitung stok dari `count(book_copies where status='available')` — **hanya untuk tampilan**; `LoanService::availableStock()` tetap memakai `books.stock - pinjaman aktif` (⚠️ §12.3) |
| `COPIES_ENFORCE_CHECKOUT` | `false` | Checkout wajib memilih eksemplar |

### 5.11 Notifikasi staf

`StaffNotifier` dipanggil pada `retire` → notifikasi ke role `admin` + `book_manager` (per penerima, tabel `staff_notifications`). Di UI, `CopiesView.vue` menampilkan badge jumlah belum dibaca + modal daftar notifikasi.

---

## 6. Hubungan dengan Mobile Android

### 6.1 Prinsip: mobile hanya membaca

| Kemampuan | Web Staff | Mobile |
|---|---|---|
| Lihat daftar semua eksemplar | ✅ | ❌ |
| Registrasi eksemplar | ✅ | ❌ |
| Cetak / verifikasi label | ✅ | ❌ |
| Ubah status sirkulasi | ✅ | ❌ |
| Ubah kondisi | ✅ | ❌ |
| Retire / lapor hilang | ✅ | ❌ |
| Opname | ✅ | ❌ |
| Pemeliharaan | ✅ | ❌ |
| **Cek kelayakan satu eksemplar** | ✅ (`/copies/lookup`) | ✅ (`/mobile/copies/eligibility`) |
| **Mengajukan pinjam/kembali/perpanjang** | ✅ langsung eksekusi | ✅ hanya *request* |
| Lihat kode eksemplar pada pinjaman | ✅ | ✅ (`copy_code` di respons borrowing) |

### 6.2 Kontrak endpoint mobile

**`POST /api/mobile/copies/eligibility`**
Middleware: `auth:sanctum` + `active-member` + `throttle:30,1`.

Request:

```json
{ "code": "PIP-EX-0012-0003" }
```

(`code` boleh QR JSON, `copy_code`, ISBN, atau id buku — mengikuti `CopyQrResolver`.)

Response (ringkas):

```json
{
  "copy": { "copy_code": "PIP-EX-0012-0003", "location": "A-01" },
  "book": { "id": 12, "title": "…", "author": "…", "cover": "…" },
  "loanable": false,
  "reason_code": "ON_LOAN",
  "reason_text": "Sedang dipinjam",
  "can_request_borrow": false,
  "can_request_return": true,
  "can_request_extension": false,
  "active_borrowing_id": 991,
  "quota_left": 2
}
```

**Yang sengaja TIDAK dikirim** (privasi & keamanan, `API-01`): `condition`, `label_status`, `circulation_status` mentah, dan `copy_code` milik anggota lain.

### 6.3 Urutan evaluasi kelayakan (`Mobile\CopyController::evaluate`)

Berhenti pada alasan pertama yang cocok:

| # | Kondisi | `reason_code` |
|---|---|---|
| 1 | status `retired` | `RETIRED` |
| 2 | status `lost` | `LOST` |
| 3 | status `maintenance` | `MAINTENANCE` |
| 4 | status `on_loan` | `ON_LOAN` |
| 5 | status `pending_label` | `LABEL_PENDING` |
| 6 | status ≠ `available` | `NOT_AVAILABLE` |
| 7 | anggota tidak aktif | `MEMBER_INACTIVE` |
| 8 | punya denda belum bayar | `MEMBER_HAS_FINES` |
| 9 | sudah meminjam judul ini | `ALREADY_BORROWED_TITLE` |
| 10 | kuota habis | `QUOTA_EXCEEDED` |
| — | lolos semua | `loanable = true` |

**Keterbatasan:** fungsi ini **tidak** memeriksa `condition`. Jadi unit `available` + `damaged` (kombinasi yang mungkin muncul lewat override/opname) akan dilaporkan `loanable=true` ke anggota, lalu staf menolak di meja. `LoanService::assertCanBorrow()` juga tidak memeriksa kondisi — kondisi hanya dicek saat `assignCopy()` mencari unit.

### 6.4 Alur scan di Android (`QrScannerViewModel`)

4 mode, semuanya berujung ke `eligibility`:

| Mode | Langkah | Hasil |
|---|---|---|
| `CHECK_BOOK` | scan → `eligibility` | tampil info buku + `loanable` + alasan |
| `REQUEST_BORROW` | scan → `eligibility` → wajib ada `copy.copyCode` → wajib `loanable` → `POST /mobile/borrowings/request` `{book_id, copy_code}` | `borrowing` status `pending` + `requested_copy_code` |
| `REQUEST_RETURN` | scan → `eligibility` → `can_request_return` & `active_borrowing_id` → `POST /mobile/borrowings/{id}/request-return` | status → `waiting_return` |
| `REQUEST_EXTENSION` | scan → `eligibility` → `can_request_extension` → `POST /mobile/borrowings/{id}/extend` | buat `extension_request` status `pending` |

**Penolakan di sisi mobile:**

- QR `type=member` → error "QR Code Salah".
- `REQUEST_BORROW` + QR judul (bukan eksemplar) → error "Butuh QR Eksemplar".
- Mode `CHECK_BOOK` dan `REQUEST_RETURN` punya **fallback** ke QR judul lama (`find-by-qr` + cari pinjaman aktif per `book_id`).

### 6.5 Titik sinkronisasi staf ↔ mobile

Ada **4 titik** di mana data eksemplar menyeberang antar platform:

| Titik | Mobile menulis | Staf melihat | Staf memutuskan |
|---|---|---|---|
| **1. Pengajuan pinjam** | `borrowings.status='pending'`, `requested_copy_code` | antrean permintaan (`RequestInbox`) | checkout → `book_copy_id` diisi (unit bisa **berbeda** dari yang dipindai anggota), unit → `on_loan` |
| **2. Pengajuan kembali** | `borrowings.status='waiting_return'` | antrean pengembalian | check-in → kondisi + foto → unit → `available`/`maintenance`/`lost` |
| **3. Pengajuan perpanjangan** | `extension_requests.status='pending'` | panel persetujuan | approve → `due_date` baru; unit tetap `on_loan` |
| **4. Baca status pinjaman** | — | — | mobile menampilkan `copy_code` hasil `assignCopy()` |

**Rantai lengkap skenario "anggota memindai lalu mengambil di meja":**

```
[Android] scan QR eksemplar
   └─▶ POST /mobile/copies/eligibility   ─────▶ loanable? alasan?
[Android] POST /mobile/borrowings/request {book_id, copy_code}
   └─▶ borrowings(pending, requested_copy_code='PIP-EX-0012-0003')
[Web Staff] RequestInbox: anggota X minta "Laskar Pelangi" (unit 0003)
   └─▶ staf scan unit fisik → CheckoutBasket
       └─▶ LoanService::createLoan(preferredCopy)
             ├─ assertCanBorrow()   (kuota, denda, duplikat, stok)
             ├─ assignCopy()        → book_copy_id = unit terpilih
             └─ CopyStatusService::apply('checkout')  → on_loan
   └─▶ borrowings.status = 'active'
[Android] GET /mobile/borrowings/active → copy_code muncul
```

**Catatan penting:** unit yang dipinjam adalah unit yang **dipilih staf saat checkout**, bukan otomatis unit yang dipindai anggota (`requested_copy_code` hanya preferensi/saran). Ini desain yang wajar (unit fisik di meja bisa berbeda), tetapi tidak dijelaskan di UI mobile sehingga anggota bisa bingung bila kode yang muncul berbeda.

### 6.6 Di mana mobile dan web punya aturan berbeda

| Aturan | Web/`LoanService` | Mobile/`CopyController` |
|---|---|---|
| Definisi "boleh pinjam" | `assertCanBorrow()`: cek stok judul **dan** `is_blocked_by_fine` | `evaluate()`: cek `fines > 0` saja, **tidak** cek `is_blocked_by_fine` |
| Cek kondisi unit | tidak di `assertCanBorrow`, hanya di `assignCopy` | tidak sama sekali |
| Detail yang dikirim | `/copies/lookup` (status + kondisi penuh) | `eligibility` (kondisi disembunyikan) |
| Konsistensi data | langsung DB di dalam lock | pembacaan tanpa lock (bisa *stale* beberapa detik) |

Ini **dua implementasi kebijakan yang sama**. Calon sumber bug yang paling sulit dilacak. Lihat §11.2.

---

## 7. Alur End-to-End (Skenario Bernomor)

### Skenario A — Buku baru masuk koleksi

1. `book_manager` membuat judul: `POST /books`.
2. `POST /copies/bulk` `{book_id, quantity: 5, location_id, acquisition_source: 'purchase', acquisition_price}`.
3. Sistem: 5 baris `pending_label`, kode `PIP-EX-0012-0001..0005`, event `registered` (batch sama).
4. `books.stock` jadi 5 (observer).
5. `GET /copies/labels` → centang 5 → `preview` → cetak → `mark-printed` → `label_status=printed`.
6. Tempel stiker → detail/scan → **Verifikasi Label** per unit → `available`, `label_status=applied`.
7. Unit siap dipinjam; muncul di Kesiapan sebagai "siap".

**Jumlah layar staf: ±6.** (Poin penyederhanaan: verifikasi label per unit bisa dijadikan massal — §11.3.)

### Skenario B — Anggota pinjam lewat mobile di rumah, ambil di meja

1. Android: scan QR unit → `eligibility` → `loanable=true`.
2. Android: `POST /mobile/borrowings/request` → `pending`.
3. Web: `RequestInbox` menampilkan permintaan.
4. Staf ambil unit, scan → keranjang → checkout.
5. `LoanService` → `active`, unit `on_loan`.
6. Anggota lihat di "Peminjaman Aktif" + `copy_code`.

### Skenario C — Anggota pinjam langsung di meja

1. Staf cari anggota → scan 1–5 unit → keranjang.
2. Submit → 5 `borrowing` aktif, 5 unit `on_loan` dalam satu batch (`loan_batch_id`).
3. Anggota langsung melihat semuanya di mobile.

### Skenario D — Pengembalian rusak → pemeliharaan → retire

1. Staf cari transaksi / scan unit → `ReturnPanel`.
2. Pilih kondisi `damaged`, upload foto → `POST /copies/evidence` → `path`.
3. `returnLoan`: pinjaman `returned`, denda dibuat, `releaseCopy` → outcome `returned_damaged` → unit `maintenance`, event `returned`.
4. Kasus pemeliharaan **tidak otomatis dibuat** (⚠️; `copy_maintenance.source='return'` ada di enum tapi tidak dipakai kode — §12.1).
5. Staf buat kasus manual di `/copies/maintenance` → `reported`.
6. `assess` → `start` → selesai `layak=false, action=retire` → kasus `unrepairable`, unit `retired`, notifikasi ke admin + book_manager.
7. `books.stock` turun 1 (observer).

### Skenario E — Stock opname → hilang 2x → investigasi

1. Buat sesi `scope_type=location, scope_location_id=A-01`.
2. `start` → petugas keliling rak memindai tiap unit → `result=found`, isi `location_observed_id` bila salah rak.
3. Unit yang tidak ditemukan → input kode manual → `result=not_found`.
4. `complete` → `completed_with_gaps`; `last_inspected_at` hanya untuk yang terlihat.
5. Bila unit yang sama juga `not_found` pada sesi selesai sebelumnya → `needs_investigation=true`.
6. Tindak lanjut manual: `report_lost` atau `resolve_found`.

---

## 8. Matriks Permission & Peran

18 permission `copies.*`:

| Permission | admin | book_manager | kasir | member_manager |
|---|---|---|---|---|
| `copies.view` | ✅ | ✅ | ✅ | ✅ |
| `copies.create` | ✅ | ✅ | — | — |
| `copies.update` | ✅ | ✅ | — | — |
| `copies.condition.update` | ✅ | ✅ | ✅ | — |
| `copies.status.update` | ✅ | ✅ | ✅ | — |
| `copies.retire` | ✅ | ✅ | — | — |
| `copies.lost.report` | ✅ | ✅ | ✅ | — |
| `copies.lost.resolve` | ✅ | ✅ | — | — |
| `copies.label.print` | ✅ | ✅ | — | — |
| `copies.qr.view` | ✅ | ✅ | ✅ | — |
| `copies.history.view` | ✅ | ✅ | ✅ | — |
| `copies.inspection.view` | ✅ | ✅ | — | — |
| `copies.inspection.run` | ✅ | ✅ | — | — |
| `copies.inspection.manage` | ✅ | — | — | — |
| `copies.maintenance.view` | ✅ | ✅ | — | — |
| `copies.maintenance.manage` | ✅ | ✅ | — | — |
| `copies.location.manage` | ✅ | ✅ | — | — |
| `copies.reconcile` / `.apply` | ✅ | — | — | — |
| `copies.override` | ✅ | — | — | — |

**Ketidaksesuaian yang perlu diaudit:**

1. Kasir punya `copies.status.update` (bisa checkout/checkin/send_to_maintenance) tetapi **tidak** punya `copies.update`, padahal guard backend `verify_label` meminta `copies.update` dan tombol UI memakai `copies.update`. Route-nya sendiri hanya meminta `copies.status.update`. → Kasir tidak bisa memverifikasi label, meski route mengizinkan.
2. `copies.inspection.manage` (buat sesi) hanya admin, sementara `book_manager` bisa **menjalankan** sesi tetapi tidak bisa membuatnya.
3. `copies.reconcile.apply` ada di route tetapi halaman tidak memakainya sebagai guard terpisah (halaman hanya cek `copies.reconcile`).
4. `member_manager` hanya punya `copies.view` — cukup untuk melihat, tidak untuk apa pun yang operasional.

---

## 9. Daftar Endpoint (Implementasi Aktual)

Semua endpoint staf berada di bawah middleware `auth:sanctum`; kolom **Permission** adalah middleware `permission:*` per route.

### 9.1 Eksemplar (`/api/copies`) — 27 endpoint

| Method | Path | Permission | Fungsi |
|---|---|---|---|
| GET | `/copies` | `copies.view` | daftar + filter `q, book_id, location_id, status, condition, label_status, needs_investigation, sort, dir, per_page` |
| GET | `/copies/statistics` | `copies.view` | agregat per status + `loanable` |
| POST | `/copies/lookup` | `copies.view` | resolusi satu kode |
| POST | `/copies/lookup/batch` | `copies.view` | resolusi maks 50 kode |
| POST | `/copies/evidence` | `copies.status.update` | unggah foto bukti (maks 2 MB) |
| GET | `/copies/reconciliation` | `copies.reconcile` | daftar drift stok |
| GET | `/copies/reconciliation/summary` | `copies.reconcile` | ringkasan drift |
| POST | `/copies/reconciliation/apply` | `copies.reconcile.apply` | `sync_cache` / `register_missing` |
| GET | `/copies/activity` | `copies.history.view` | log event global |
| GET | `/copies/labels` | `copies.label.print` | kandidat label |
| POST | `/copies/labels/preview` | `copies.label.print` | preview payload QR (maks 50) |
| POST | `/copies/labels/mark-printed` | `copies.label.print` | tandai sudah dicetak |
| POST | `/copies` | `copies.create` | registrasi (quantity 1..100) |
| POST | `/copies/bulk` | `copies.create` | registrasi massal (quantity 2..100) |
| GET | `/copies/{copy}` | `copies.view` | detail + `active_borrowing` |
| PUT | `/copies/{copy}` | `copies.update` | ubah `location_id`, `condition`, `notes`, dst. |
| GET | `/copies/{copy}/history` | `copies.history.view` | event per unit |
| GET | `/copies/{copy}/qr` | `copies.qr.view` | payload + SVG QR |
| POST | `/copies/{copy}/condition` | `copies.condition.update` | ubah kondisi (CD-01/CD-03) |
| POST | `/copies/{copy}/transition` | `copies.status.update` | 11 aksi transisi |
| POST | `/copies/{copy}/override` | `copies.override` | koreksi manual admin |
| POST | `/copies/{copy}/report-lost` | `copies.lost.report` | laporkan hilang |
| POST | `/copies/{copy}/resolve-found` | `copies.lost.resolve` | tandai ditemukan |
| POST | `/copies/{copy}/retire` | `copies.retire` | keluarkan dari koleksi |
| POST | `/copies/{copy}/label/reprint` | `copies.label.print` | cetak ulang label |
| GET | `/books/{book}/copies` | `copies.view` | semua unit per judul + stats |
| GET | `/books/{book}/availability` | `books.view` | `{total, available, loanable}` |

### 9.2 Pemeliharaan (`/api/maintenance`) — 4 endpoint

| Method | Path | Permission |
|---|---|---|
| GET | `/maintenance` | `copies.maintenance.view` |
| POST | `/maintenance` | `copies.maintenance.manage` |
| PUT | `/maintenance/{id}` (`action=assess\|start\|cancel`) | `copies.maintenance.manage` |
| POST | `/maintenance/{id}/complete` | `copies.maintenance.manage` |

### 9.3 Opname (`/api/inspection-sessions`) — 6 endpoint

| Method | Path | Permission |
|---|---|---|
| GET | `/inspection-sessions` | `copies.inspection.view` |
| POST | `/inspection-sessions` | `copies.inspection.manage` |
| GET | `/inspection-sessions/{id}` | `copies.inspection.view` |
| POST | `/inspection-sessions/{id}/start` | `copies.inspection.run` |
| POST | `/inspection-sessions/{id}/scan` | `copies.inspection.run` |
| POST | `/inspection-sessions/{id}/complete` | `copies.inspection.run` |

### 9.4 Pendukung — 3 endpoint

| Method | Path | Permission | Fungsi |
|---|---|---|---|
| GET | `/staff-notifications` | `copies.view` | notifikasi staf (retire) |
| POST | `/staff-notifications/read-all` | `copies.view` | tandai semua dibaca |
| POST | `/staff-notifications/{id}/read` | `copies.view` | tandai satu dibaca |

### 9.5 Mobile — 1 endpoint

| Method | Path | Middleware | Fungsi |
|---|---|---|---|
| POST | `/mobile/copies/eligibility` | `auth:sanctum` + `active-member` + `throttle:30,1` | cek kelayakan satu eksemplar (read-only) |

### 9.6 Endpoint terkait (bukan bagian modul, tetapi menyentuh eksemplar)

| Method | Path | Fungsi |
|---|---|---|
| POST | `/borrowings/checkout` | checkout batch (`CopyCheckoutService`, maks 10 item, idempoten lewat `Idempotency-Key`) |
| POST | `/borrowings/{id}/checkin` | check-in berbasis eksemplar (`outcome`, `condition`, `photos[]`) |
| POST | `/mobile/borrowings/request` | pengajuan pinjam anggota (+ `copy_code` opsional) |
| POST | `/mobile/borrowings/{id}/request-return` | pengajuan kembali |
| POST | `/mobile/borrowings/{id}/extend` | pengajuan perpanjangan |
| POST | `/mobile/catalog/find-by-qr` | resolusi QR judul (fallback) |

---

## 10. Analisis: Dari Mana Kerumitan Berasal

Sepuluh sumber kerumitan, diurutkan dari yang paling berdampak ke pengalaman audit Anda.

### 10.1 Tiga dimensi status tanpa satu tampilan aturan

Staf harus memahami 3 kolom × 15 nilai sekaligus. UI menampilkannya sebagai 3 badge terpisah di tabel daftar, dengan aksi yang berubah menurut status. Tidak ada satu halaman "aturan" yang menjelaskan matriks §4.2; pengetahuan ini hanya ada di kode (`CopyStatusService::SIMPLE_ACTIONS`) dan di dokumen desain 22 file di `docs/architecture/book-copy-management/`.

**Dampak:** melatih staf baru = melatih 13 transisi + 9 guard. Setiap salah paham berujung data tidak konsisten (mis. unit `maintenance` yang dilaporkan hilang).

### 10.2 Dua sumber kebenaran stok

| Definisi | Rumus | Dipakai oleh |
|---|---|---|
| `books.stock` (cache) | count copies non-retired/lost, disinkron observer | basis `LoanService::availableStock()`; halaman buku |
| `books.available_stock` (legacy) | `stock - jumlah pinjaman aktif` | katalog web + mobile |
| `books.available_stock` (flag `copies`) | `count(copies where status='available')` | katalog web + mobile |
| `CopyQueryService::stats()['loanable']` | `count(available ∧ kondisi loanable)` | halaman eksemplar, eligibility |

Empat definisi "tersedia" hidup berdampingan. Dengan flag default `legacy`:

- unit `maintenance` **tetap terhitung tersedia** di katalog/warna hijau (karena `stock` mencakup unit maintenance, dan maintenance bukan pinjaman aktif)
- unit `lost` tidak terhitung (observer mengecualikannya)

Itu sebabnya halaman **Rekonsiliasi** dan **Kesiapan** ada — keduanya alat bantu untuk menjaga dua sumber ini tetap dekat.

**Dampak:** setiap laporan stok punya potensi angka berbeda; audit stok menuntut penjelasan 4 rumus.

### 10.3 Aturan tersebar di 3 lapisan yang bisa tidak sinkron

| Lapisan | Contoh |
|---|---|
| Service (kebenaran) | `CopyStatusService::assertGuards()` — alasan ≥30 untuk retire |
| Form Request (bentuk) | `TransitionCopyRequest::ACTIONS` (11 aksi), max panjang string |
| Vue (tampilan) | `CopyDetailView.vue` `SPECS[]` + `availableActions` — aksi & permission |

Contoh nyata ketidaksinkronan: **§12.2** (6 butir). Yang paling mahal: staf melihat tombol, menekan, lalu mendapat 403/422 dari guard yang tidak tercermin di UI.

### 10.4 Dua jalur untuk tujuan yang sama

| Tujuan | Jalur A | Jalur B |
|---|---|---|
| Koreksi status | `POST /copies/{id}/transition` `action=correct_return` (hanya `on_loan`→`available`) | `POST /copies/{id}/override` (`to_status` bebas) |
| Kirim ke pemeliharaan | `POST /copies/{id}/transition` `action=send_to_maintenance` | `POST /maintenance` (otomatis memicu transisi yang sama) |
| Tandai kondisi | `POST /copies/{id}/condition` | `PUT /copies/{id}` dengan `condition` |
| Scan eksemplar | `/copies/scan` (lookup) | `/circulation` (`CopyScanInput` → lookup juga) |
| Tombol "Koreksi Manual" di UI | mengirim `correct_return` + `to_status` yang diabaikan backend | modal Override mengirim endpoint berbeda |

**Dampak:** dokumentasi harus mendokumentasikan keduanya; staf tidak tahu mana yang "resmi".

### 10.5 QR resolver yang menerima 5 format

Karena harus kompatibel dengan QR judul lama, satu fungsi resolusi menerima JSON-copy, JSON-book, `copy_code`, ISBN, dan id buku. Efek berantai:

- `BookCopyController::lookup` harus mem-presentasikan dua bentuk hasil (`type=copy` / `type=book`)
- mobile butuh `if (copy == null) fallback`, plus pesan khusus "Butuh QR Eksemplar"
- opname & label harus menolak kode judul secara manual

**Dampak:** setiap fitur baru di jalur scan harus memikirkan 5 kasus.

### 10.6 Dua keluarga status untuk hal yang mirip

`inspection_sessions.status` (5 nilai) dan `copy_maintenance.status` (6 nilai) adalah state machine kedua dan ketiga yang terpisah dari `circulation_status`. Ditambah `inspection result` (4 nilai), `return outcome` (3), `maintenance action` (4), `acquisition source` (4), `severity` (3), `event type` (24).

Total nilai enum di modul ini: **±75**. Tidak ada satu diagram yang memuat semuanya.

### 10.7 Guard yang tidak dapat ditebak dari UI

| Aksi | Syarat tersembunyi |
|---|---|
| `verify_label` | `label_status` harus `printed`/`applied` **dan** user harus punya `copies.update` |
| `retire` | alasan ≥ 30 char **dan** mengetik ulang kode **dan** (bila dari maintenance) tanpa konfirmasi |
| `checkin` rusak | wajib ≥1 foto bukti |
| `resolve_found` | wajib `condition` |
| `complete_maintenance` | `layak=true` wajib `condition` |
| naik kondisi | hanya `admin`/`book_manager` |
| opname + `condition_observed` | terkena aturan naik kondisi di atas |
| sesi opname | hanya `in_progress` yang bisa discan |
| cakupan sesi | `scope_type=custom` diperlakukan `all` |

### 10.8 Mobile dan web punya definisi kelayakan masing-masing

Lihat §6.6. Dua implementasi, dua hasil potensial berbeda. Tidak ada satu fungsi `canBorrow(member, bookOrCopy)` bersama.

### 10.9 Fitur "setengah jadi" yang menambah permukaan

Beberapa kolom/enum/nilai ada tetapi belum berfungsi penuh:

| Item | Status |
|---|---|
| `book_copy_events.event_type` 24 nilai | 8 nilai tidak pernah ditulis kode (`location_changed`, `borrow_requested`, `request_cancelled`, `return_requested`, `extension_requested`, `renewed`, `inspected`, `scan_mismatch`) |
| `copy_maintenance.source='inspection'` | tidak pernah diisi otomatis saat opname |
| `copy_maintenance.source='return'` | tidak pernah diisi otomatis saat check-in rusak |
| `copy_maintenance.vendor` | tidak ada di validasi controller |
| `book_copies.replacement_price` | disimpan tetapi belum dipakai perhitungan denda |
| `inspection_sessions.scope_type='custom'` | tidak ada UI/logika khusus |
| `config/copies.request_retention_days` & `evidence_retention_days` | tidak ada command pembersihh yang membacanya |
| `COPY_STATUS_RENEWED` (event `renewed`) | hanya `loan_extended` yang dipakai |
| `Borrowing::checkout_key` | ada idempotensi checkout, tetapi tidak ada untuk transisi eksemplar |

### 10.10 Jumlah permukaan UI: 12 halaman/komponen untuk satu entitas

9 tab hub + 2 halaman turunan detail/run + halaman sirkulasi + 7 komponen scan/keranjang. Untuk staf kasir, yang relevan hanya 2 (scan + sirkulasi), tetapi menu menampilkan semua yang diizinkan tanpa pemilahan peran.

**Usulan:** menu eksemplar dipecah menjadi "Operasional" (scan, sirkulasi) dan "Pengelolaan Koleksi" (registrasi, label, opname, pemeliharaan, rekonsiliasi, aktivitas, kesiapan) — 0 perubahan backend.

---

## 11. Usulan Penyederhanaan (Bahan Revisi)

Disusun sebagai **paket** agar bisa dipilih sesuai selera risiko. Tidak ada yang sudah dikerjakan.

### 11.1 Paket A — "Rapikan tanpa migrasi" (risiko rendah, ±4 file)

| # | Usulan | File | Efek |
|---|---|---|---|
| A1 | Hapus tombol "Koreksi Manual" dari `SPECS[]`; sisakan satu modal Override (atau sebaliknya) | `CopyDetailView.vue` | menghilangkan satu jalur ambigu (§10.4) |
| A2 | Satukan guard permission: ubah `verify_label` → `copies.status.update` di backend **atau** beri kasir `copies.update` | `BookCopyController::ACTION_PERMISSIONS`, `RolePermissionSeeder` | kasir bisa verifikasi label sesuai route |
| A3 | Tambahkan `condition` ke `Mobile\CopyController::evaluate()` (alasan `COPY_DAMAGED`) | `Mobile/CopyController` | mobile tidak lagi menjanjikan unit rusak |
| A4 | Halaman bantuan singkat di `/copies` yang menampilkan tabel §4.2 (statis, dari konstanta TS) | `CopiesView.vue` | staf tidak perlu membaca kode |
| A5 | Perbaiki `scope_type=custom` → tolak dengan pesan jelas | `InspectionService::assertInScope` | hilangkan perilaku diam-diam |

**Estimasi:** 1 hari. **Tidak mengubah data.**

### 11.2 Paket B — "Satu sumber aturan" (risiko sedang, ±6 file + test)

| # | Usulan | Efek |
|---|---|---|
| B1 | Buat `CopyEligibilityService` tunggal; `LoanService::assertCanBorrow()` dan `Mobile\CopyController::evaluate()` memanggilnya (parameter: `member`, `book`, `?copy`) | satu definisi "boleh pinjam", pesan & kode alasan seragam |
| B2 | Satukan definisi ketersediaan: hapus `config('copies.stock_source')`, selalu pakai `count(copies available)`; `books.stock` tetap sebagai cache untuk tampilan katalog saja | menghilangkan 4 rumus (§10.2) |
| B3 | `checkout` wajib eksemplar (`enforce_checkout=true` permanen) → jalur `book_copy_id = NULL` hanya untuk data pra-backfill | tidak ada lagi cabang ganda di `LoanService` |
| B4 | Otomatiskan pembuatan kasus pemeliharaan dari check-in rusak (`source='return'`) | menghilangkan langkah manual §7 D.4 |
| B5 | Saat `cancel` pemeliharaan atau `complete` tidak layak tanpa `retire`, kembalikan unit ke status asal (simpan `previous_status` di kasus) | menghilangkan unit menggantung §12.1 |
| B6 | Verifikasi label massal: satu endpoint `POST /copies/labels/verify` (maks 50) | 5 unit = 1 klik, bukan 5 |

**Estimasi:** 3–5 hari + test regresi. **Butuh migrasi kecil** (B5: kolom `previous_status`).

### 11.3 Paket C — "Kurangi konsep" (risiko tinggi, refactor)

| # | Usulan | Konsekuensi |
|---|---|---|
| C1 | Hapus dimensi `label_status`; jadikan label hanya `circulation_status=pending_label` + event cetak | kehilangan kemampuan tracking stiker rusak/cetak ulang |
| C2 | Gabungkan `inspection_sessions.status` dan `copy_inspections.result` menjadi satu tabel kejadian | laporan opname jadi query, bukan state |
| C3 | Hapus `manual_correction` & `correct_return`; hanya sisakan `override` dengan alasan + konfirmasi | 13 transisi → 11; audit lebih sederhana |
| C4 | Hapus halaman "Kesiapan"; jadikan panel di `CopiesView` | 1 halaman lebih sedikit |
| C5 | Hapus kompatibilitas QR judul lama setelah backfill selesai | `CopyQrResolver` 5 format → 2 |

**Tidak disarankan** sebelum Paket A+B selesai dan data stabil.

### 11.4 Ringkasan dampak

| Paket | File disentuh | Migrasi | Menghilangkan | Risiko |
|---|---|---|---|---|
| A | 4–5 | tidak | 5 sumber kebingungan | rendah |
| B | 6–8 + test | 1 kolom | 4 rumus stok, 1 jalur ganda, 2 langkah manual | sedang |
| C | 15+ | ya | 3 konsep domain | tinggi |

**Rekomendasi:** kerjakan **A dulu** (murah, langsung mengurangi kebingungan staf), lalu **B1 + B3** (paling berdampak pada konsistensi), tunda C.

---

## 12. Temuan, Gap, dan Risiko

Semua butir di bawah ditemukan dengan membaca kode (`file:line` disertakan pada butir penting). **Belum ada yang diperbaiki.**

### 12.1 Temuan fungsional

| # | Temuan | Bukti | Dampak | Saran |
|---|---|---|---|---|
| F-1 | **Unit menggantung di `maintenance`**: kasus `cancel` atau `complete(layak=false)` tanpa `action=retire` tidak mengubah status unit | `MaintenanceService::cancel()`, `::complete()` | unit tidak pernah bisa dipinjam lagi tanpa override; stok tampak "tersedia" di katalog | simpan `previous_status`, kembalikan saat kasus ditutup (B5) |
| F-2 | Kasus pemeliharaan tidak otomatis dibuat dari check-in rusak | `LoanService::releaseCopy()` hanya transisi; `source='return'` tak pernah dipakai | staf bisa lupa membuat kasus → unit `maintenance` tanpa penanggung jawab | buat kasus otomatis (B4) |
| F-3 | `InspectionService::scan()` dengan `condition_observed` lebih baik → 403 CD-03 | `InspectionService::scan()` → `changeCondition()` | petugas opname non-admin tidak bisa mencatat kondisi membaik | tawarkan dua jalur: catat observasi saja, atau naikkan dengan approval |
| F-4 | `scope_type='custom'` diperlakukan sebagai `all` | `assertInScope()` default `=> true` | sesi "custom" memindai seluruh koleksi tanpa peringatan | tolak `custom` atau implementasikan daftar unit |
| F-5 | `label_status` tidak ikut berubah saat unit `retired` | `retire` tidak menyentuh `label_status` | unit retired masih muncul sebagai kandidat label bila filter tidak tepat | filter `circulation_status != retired` di `LabelService::candidates()` (sudah ada di `markPrinted` saja) |
| F-6 | `PUT /copies/{id}` bisa mengubah `condition` tanpa guard CD-01/CD-03 | `BookCopyController::update()` hanya mencatat `changed` | jalur pintas untuk menaikkan kondisi tanpa izin role | arahkan perubahan kondisi ke `changeCondition()` |
| F-7 | `checkout` via `/copies/{id}/transition` tidak membuat `borrowing` | `CopyStatusService` tidak memanggil `LoanService` (memang disengaja, `BE-04`) | staf bisa membuat unit `on_loan` tanpa transaksi → data mustahil direkonsiliasi | larang aksi `checkout`/`checkin`/`renew` di endpoint generik |
| F-8 | `replacement_price` tidak dipakai perhitungan denda | kolom ada, tidak ada pembaca | harga penggantian hanya catatan | hubungkan ke `FineManagementService` atau hapus kolom |

### 12.2 Ketidaksinkronan UI ↔ backend (6 butir)

| # | UI | Backend | Akibat |
|---|---|---|---|
| M-1 | Tombol Verifikasi Label butuh `copies.update` | route `copies.status.update` **dan** guard internal `copies.update` | kasir (punya `status.update`, tidak punya `update`) tidak melihat tombol; bila memanggil API langsung → 403 |
| M-2 | "Koreksi Manual" mengirim `action=correct_return` + `to_status` | `correct_return` adalah aksi sederhana `on_loan → available`; `to_status` diabaikan | staf memilih status tujuan, sistem mengabaikannya → hasil tak terduga |
| M-3 | Modal Override terpisah untuk hal yang sama | `ACTION_PERMISSIONS['manual_correction'] = copies.override`; route `/transition` butuh `copies.status.update` | dua permission berbeda untuk satu tujuan |
| M-4 | Retire selalu meminta ketik kode | guard hanya berlaku bila asal `available`/`pending_label` | gesekan ekstra saat retire unit `lost`/`maintenance` |
| M-5 | Foto bukti opsional (tidak memblokir submit) | wajib ≥1 foto bila `outcome=returned_damaged` dan kondisi `poor`/`damaged` | 422 baru muncul setelah submit; staf sudah terlanjur memproses |
| M-6 | Tombol "Selesai Pemeliharaan" di detail eksemplar mengirim `complete_maintenance` | `POST /maintenance/{id}/complete` punya guard yang jauh lebih lengkap (`layak`, `condition`, `action`) | menyelesaikan pemeliharaan lewat detail **melewati** validasi kondisi akhir |

### 12.3 Konfigurasi & sumber kebenaran

| # | Temuan | Bukti |
|---|---|---|
| C-1 | Empat definisi "tersedia" (§10.2) | `Book::getAvailableStockAttribute()`, `LoanService::availableStock()`, `CopyQueryService::stats()`, `Mobile\CopyController::availability()` |
| C-2 | `COPIES_STOCK_SOURCE=copies` hanya mengubah tampilan, tidak mengubah aturan peminjaman | `LoanService::availableStock()` selalu `stock - borrowed` |
| C-3 | `COPIES_ENFORCE_CHECKOUT=false` membuat `book_copy_id` boleh NULL; tidak ada peringatan di UI bahwa jalur lama aktif | `LoanService::createLoan()` + `config/copies.php` |
| C-4 | `request_retention_days` & `evidence_retention_days` tidak dibaca kode mana pun | tidak ada command/scheduler yang memakainya |
| C-5 | `Book::getAvailableStockAttribute()` dengan flag `legacy`: unit `maintenance` terhitung tersedia | rumus `stock - pinjaman aktif` |

### 12.4 Keamanan & audit

| Aspek | Kondisi saat ini | Catatan |
|---|---|---|
| Otorisasi per aksi | ✅ dua lapis (route middleware + `ACTION_PERMISSIONS`) | tetapi bisa berbeda (§M-1, M-3) |
| Row locking | ✅ `lockForUpdate` di semua transisi | konsisten |
| Idempotensi | ⚠️ hanya checkout batch (`Idempotency-Key`) | transisi eksemplar tidak idempoten; double-submit = exception, bukan replay |
| Log audit | ✅ `book_copy_events` append-only + `AuditLogger` untuk perubahan stok | 8 dari 24 tipe event tidak terpakai |
| Privasi data | ✅ eligibility menyembunyikan kondisi & kode unit orang lain | baik |
| Bukti foto | ✅ disimpan `public/evidence/copies/YYYY/MM` dengan nama ULID | **tanpa pembatasan akses** — siapa pun yang tahu URL bisa membuka |
| Rate limiting | ✅ eligibility 30/menit | lookup staf tanpa throttle eksplisit |
| Penghapusan data | ✅ tidak ada hard delete; `retire` = terminal | sesuai prinsip arsip |

### 12.5 Yang sudah baik (agar audit seimbang)

1. **Pemisahan service tegas**: hanya `CopyStatusService` yang menulis `circulation_status`, hanya `CopyHistoryWriter` yang menulis event. Memudahkan audit karena satu titik.
2. **Semua transisi bertransaksi + terkunci** → tidak ada race condition antar staf.
3. **Absolute cache sync** (`syncBook` menghitung ulang, bukan increment) → tahan rollback dan backfill.
4. **Mobile read-only** → permukaan serangan kecil, tidak ada jalur mutasi dari perangkat anggota.
5. **Kode error stabil** (`COPY_NOT_FOUND`, `CONDITION_REQUIRED`, `DOUBLE_RETURN`, …) → memudahkan integrasi dan pesan UI.
6. **Dokumentasi desain lengkap** di `docs/architecture/book-copy-management/` (22 dokumen) — jarang dimiliki proyek sebesar ini.

### 12.6 Checklist audit manual (yang perlu Anda putuskan)

Uji ini di staging untuk memverifikasi temuan:

| # | Uji | Hasil yang diharapkan saat ini |
|---|---|---|
| 1 | Login sebagai **kasir** → buka detail unit `pending_label` berlabel `printed` | tombol "Verifikasi Label" **tidak muncul** (M-1) |
| 2 | Unit `on_loan` → "Koreksi Manual" → pilih tujuan `lost` → submit | unit menjadi `available`, bukan `lost` (M-2) |
| 3 | Unit `available` → buat kasus pemeliharaan → `cancel` | unit **tetap** `maintenance` (F-1) |
| 4 | Unit `on_loan` kondisi `good` → check-in `outcome=damaged` tanpa foto | 422 `EVIDENCE_PHOTO_REQUIRED` (M-5) |
| 5 | Cetak label, tempel stempel "rusak" → `label_status=damaged` → reprint | event `label_reprinted`, status kembali `printed` |
| 6 | Dua sesi opname berturut-turut, unit sama `not_found` di keduanya | `needs_investigation=true` setelah sesi kedua |
| 7 | Sesi `scope_type=custom` → scan unit apa pun | **diterima** (F-4) |
| 8 | Checkout tanpa `copy_code` saat `ENFORCE_CHECKOUT=false` | berhasil, `book_copy_id = NULL` (C-3) |
| 9 | Mobile: unit `available` + kondisi `damaged` (via override) | `loanable=true` (A3) |
| 10 | Mobile: ajukan pinjam lalu staf checkout unit berbeda | anggota melihat `copy_code` berbeda dari yang dipindai (§6.5) |

---

## 13. Lampiran

### 13.1 Glosarium

| Istilah | Arti di sistem ini |
|---|---|
| **Eksemplar / copy** | satu baris fisik buku dengan `copy_code` unik |
| **Judul / book** | entri katalog; punya `stock` (cache jumlah eksemplar) |
| **Sirkulasi** | status keberadaan unit: `pending_label` → `available` → `on_loan` → … |
| **Kondisi** | keadaan fisik: `excellent` … `damaged` |
| **Label** | status stiker QR: `pending` → `printed` → `applied` (atau `damaged`) |
| **Opname / inspeksi** | pemeriksaan fisik berkala per sesi, hasil per unit |
| **Guard** | syarat tambahan yang harus lolos sebelum transisi diizinkan |
| **Transition** | perubahan status sirkulasi lewat `CopyStatusService::apply()` |
| **Drift** | selisih `books.stock` vs jumlah `book_copies` aktif |
| **Terminal** | status `retired`; semua transisi ditolak |
| **Kesiapan** | konsol read-only untuk memutuskan kapan flag rollout dinyalakan |

### 13.2 Peta file kunci

```
backend-laravel/
  app/Enums/
    CopyStatus.php  CopyCondition.php  LabelStatus.php  InspectionResult.php
    MaintenanceStatus.php  ReturnOutcome.php  CopyEventType.php
  app/Models/
    BookCopy.php  BookCopyEvent.php  CopyInspection.php  CopyMaintenance.php
    InspectionSession.php  Borrowing.php  Book.php
  app/Observers/BookCopyObserver.php
  app/Services/Circulation/
    CopyStatusService.php        ← pusat aturan transisi
    CopyRegistrationService.php  CopyCodeGenerator.php  CopyQrResolver.php
    CopyQueryService.php         CopyHistoryWriter.php  LabelService.php
    InspectionService.php        MaintenanceService.php ReconciliationService.php
    LoanService.php              CopyCheckoutService.php
  app/Services/Notifications/StaffNotifier.php
  app/Http/Controllers/Api/
    BookCopyController.php  CopyLabelController.php  CopyInspectionController.php
    CopyMaintenanceController.php  CopyReconciliationController.php
    CopyEvidenceController.php  Mobile/CopyController.php
  app/Http/Requests/
    StoreCopyRequest.php  StoreBulkCopiesRequest.php  TransitionCopyRequest.php
    ChangeCopyConditionRequest.php  ScanCopyRequest.php
  config/copies.php
  routes/api.php  (baris ±256–340 untuk eksemplar, ±554 untuk mobile)
  database/migrations/2026_12_01_00000*.php

web-staff-vite/src/
  services/copyService.ts
  components/copies/CopySubNav.vue
  components/circulation/{CopyScanInput,CopyCameraScanner,InlineCopyScanner,
                         CheckoutBasket,CheckoutSummary,ReturnPanel,RequestInbox}.vue
  views/{CopiesView,CopyDetailView,CopyRegistrationView,CopyLabelView,
        CopyScanView,CopiesInspectionsView,CopyInspectionRunView,
        CopiesMaintenanceView,CopiesReconcileView,CopiesActivityView,
        CopiesReadinessView,CirculationView}.vue

mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/
  data/remote/ApiService.kt              (eligibility, find-by-qr)
  data/remote/response/CopyEligibilityResponse.kt
  data/repository/CopyRepository.kt
  ui/viewmodel/QrScannerViewModel.kt     (4 mode scan)
  ui/screens/scanner/QRScannerScreen.kt

docs/architecture/book-copy-management/  (22 dokumen desain — acuan cita-cita)
```

### 13.3 Ringkasan angka final

| Metrik | Nilai |
|---|---|
| Tabel baru | 5 |
| Kolom baru di tabel lama | 5 (`borrowings`) + 1 (`fine_cases`) |
| Nilai enum domain | ±75 |
| Aksi transisi | 11 (13 varian termasuk outcome checkin) |
| Guard berbeda | 9 |
| Service backend | 10 (+1 checkout) |
| Endpoint staf | 40 (27 eksemplar, 4 pemeliharaan, 6 opname, 3 notifikasi) |
| Endpoint mobile terkait | 1 (+5 endpoint borrowing terkait) |
| Halaman/komponen Web Staff | 12 |
| Permission | 18 |
| Feature flag | 2 (1 belum berdampak penuh) |
| Temuan fungsional | 8 |
| Ketidaksinkronan UI↔backend | 6 |

### 13.4 Cara membaca dokumen ini untuk keputusan revisi

1. Baca **§0.4** untuk ringkasan penyebab kerumitan.
2. Pilih paket di **§11** (A / B / C).
3. Verifikasi asumsi dengan **checklist §12.6** di staging sebelum memutuskan.
4. Tandai butir **§12.1–12.3** yang ingin diperbaiki; setiap butir menyebut file yang perlu disentuh.

---

## 14. Riwayat Dokumen

| Versi | Tanggal | Isi |
|---|---|---|
| 0.1 | — | Draft audit awal: konsep, state machine, alur webstaff, hubungan mobile, analisis kompleksitas, usulan penyederhanaan, temuan |

*Dokumen ini ditulis dengan membaca kode sumber, bukan hanya dokumen desain. Bila kode berubah, angka pada §0.3 dan §13.3 perlu dihitung ulang.*
