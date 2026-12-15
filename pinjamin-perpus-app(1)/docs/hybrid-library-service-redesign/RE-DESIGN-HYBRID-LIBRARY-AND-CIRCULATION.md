# RE-DESIGN HYBRID LIBRARY SERVICE & UNIFIED CIRCULATION WORKSPACE

> Dokumen ini adalah **acuan resmi rancangan** untuk tahap implementasi
> berikutnya. Isinya adalah hasil audit source code proyek `pinjamin-perpus-app`
> pada kondisi saat dokumen ditulis, bukan rancangan perpustakaan generik.
> **Tidak ada source code, database, migration, konfigurasi, atau data yang
> diubah** dalam penyusunan dokumen ini.

| Field | Nilai |
|---|---|
| Judul | Hybrid Library Service + Unified Circulation Workspace |
| Cakupan | Web Staff (Vue), Backend (Laravel), Database, Mobile (Kotlin), RBAC |
| Model buku | **Stok** (tanpa eksemplar, tanpa barcode wajib per salinan) |
| Halaman baru | **SIRKULASI** — satu workspace, lima mode |
| Nasib halaman Konfirmasi | Fungsi **dipindahkan**, route dikonsolidasikan bertahap |
| Dokumen pendukung | Lihat [README.md](./README.md) |

---

## Daftar Isi

| Bagian | Judul |
|---|---|
| 1–3 | Ringkasan eksekutif, tujuan, kondisi aktual |
| 4–9 | Audit: frontend, backend, database, mobile, RBAC, Hybrid Library Service |
| 10–13 | Flow existing, temuan (F-01…F-25, F-08a), gap analysis |
| 14–15 | Arsitektur baru, Unified Circulation Workspace |
| 16–20 | Rancangan peminjaman, pengembalian, perpanjangan, pengajuan mobile, integrasi konfirmasi |
| 21–24 | Pencarian anggota, pemilihan anggota, pencarian buku, strategi scanner |
| 25–27 | UI/UX, business rules, status & state machine |
| 28–29 | API design, database design |
| 30–34 | Permission, audit log, security, consistency, user flow |
| 35 | Diagram Mermaid (21 diagram) |
| 36–38 | Testing plan, roadmap, acceptance criteria |
| 39–41 | Risiko, keputusan bisnis yang dibutuhkan, rekomendasi final |
| 42 | Laporan final (A–G) + konfirmasi tidak ada perubahan kode |
| Lampiran | Peta istilah, referensi kode |

> **Dokumen pendukung** (detail per topik) ada di folder yang sama dan
> diindeks di [README.md](./README.md).

---

## 1. Executive Summary

### 1.1 Kondisi saat ini (terverifikasi)

1. Ada **satu service aturan sirkulasi** untuk jalur staff:
   `app/Services/Circulation/LoanService.php` — memakai `DB::transaction`,
   `lockForUpdate` berurutan (`books` lalu `members`), dan revalidasi di dalam
   lock. Ini fondasi yang baik dan **harus dipertahankan**.
2. Jalur **mobile tidak memakai service itu**. `Mobile\BorrowingController`
   menduplikasi validasi (status anggota, denda, kuota, stok, duplikat) dengan
   `Borrowing::create` langsung, tanpa transaksi, tanpa lock, tanpa `source`,
   tanpa audit. (F-08, F-09)
3. **Halaman Konfirmasi** (`/confirmations`) adalah halaman navigasi tersendiri
   yang mencampur **persetujuan pendaftaran anggota** dengan **tiga jenis
   pengajuan transaksi** (pinjam, kembali, perpanjang), memakai satu permission
   `confirmations.view`.
4. **Halaman Transaksi** (`/transactions`) adalah daftar pinjaman dengan modal
   "Peminjaman Baru" berisi dua dropdown (maks. 100 anggota, 100 buku), satu
   buku per transaksi, tanpa pemilihan anggota sebagai konteks, tanpa scan,
   tanpa ringkasan multi-buku, tanpa pratinjau denda saat pengembalian.
5. **Model stok** murni: `books.stock` = total salinan, ketersediaan = turunan.
   Satu baris `borrowings` = satu buku (tidak ada `loan_items`). Tidak ada
   eksemplar.
6. Ada **dua definisi stok tersedia** yang berbeda (F-07): `LoanService`
   menghitung `waiting_return`, accessor `Book::available_stock` tidak.
7. Persetujuan perpanjangan mobile **menimpa** `due_date` dan tidak dijaga
   transaksi/lock (F-01, F-02) — risiko kehilangan perpanjangan dan double
   approval.
8. Riwayat sirkulasi bisa **hilang** karena FK cascade (`borrowings` ->
   `members`/`books`) (F-12).

### 1.2 Apa yang diubah oleh rancangan ini (konsep, bukan kode)

| Aspek | Sekarang | Target |
|---|---|---|
| Pusat pelayanan | 3 menu: Transaksi, Konfirmasi, Denda | **1 workspace: Sirkulasi** (5 mode) |
| Konteks transaksi | baris tabel pinjaman | **anggota dipilih lebih dulu** |
| Peminjaman | 1 buku per modal, dropdown 100 | **keranjang multi-buku + pencarian + scan ISBN/QR** |
| Pengembalian | dari daftar pinjaman global | **dari pinjaman aktif anggota terpilih, parsial per buku** |
| Perpanjangan | modal per baris | **daftar pinjaman anggota + pratinjau jatuh tempo baru** |
| Pengajuan mobile | halaman terpisah | **mode "Pengajuan" di dalam Sirkulasi + badge** |
| Aturan bisnis | staff satu jalur, mobile jalur kedua | **satu service, dua kanal, tiga jenis aktor** |
| Stok | dua definisi | **satu konstanta status** |
| Konfirmasi | halaman navigasi | **fungsi dipertahankan, halaman dikonsolidasikan** |

### 1.3 Yang tidak diubah

- Tetap **stok**, tanpa eksemplar, tanpa `book_copies`, tanpa barcode wajib.
- Tidak menambah permission slug baru (menghormati kunci 60 slug pada test).
- Endpoint mobile tetap kompatibel; perilaku mobile tidak dipaksa berubah.
- Data lama tidak dimigrasi ulang secara destruktif.

---

## 2. Tujuan Redesign

1. **Satu tempat** untuk seluruh pelayanan transaksi perpustakaan di Web Staff.
2. **Staff dapat melayani tanpa aplikasi mobile** — pinjam, kembali, perpanjang
   dibuat langsung oleh staff.
3. **Pengajuan mobile tetap ada** dan tetap butuh persetujuan staff sesuai
   kebijakan existing, tetapi **ditemukan dan diproses di Sirkulasi**.
4. **Menghilangkan halaman Konfirmasi sebagai halaman navigasi** tanpa
   menghilangkan satu pun fungsinya.
5. **Konsistensi aturan**: staff direct, mobile request, dan staff approval
   memakai aturan bisnis yang sama.
6. **Validasi terlihat sebelum final**: staff melihat masalah stok/kuota/denda
   sebelum menekan tombol konfirmasi.
7. **Konsistensi data**: tidak ada double borrow/return/renewal/approval, tidak
   ada stok negatif, tidak ada approval atas pengajuan basi.
8. **Audit lengkap**: setiap mutasi punya jejak pelaku, kanal, dan waktu.
9. **Efisiensi meja**: satu pelayanan tidak berpindah halaman.
10. **Bisa diimplementasikan bertahap** tanpa memutus mobile.

---

## 3. Kondisi Aktual Proyek

### 3.1 Stack

| Lapisan | Teknologi | Catatan |
|---|---|---|
| Backend | Laravel (PHP) + Sanctum | API-only, `routes/api.php` 493 baris |
| Web Staff | Vue 3 + TypeScript + Vite rolldown + Pinia + Tailwind + Headless UI + lucide + qrcode.vue + Chart.js | tanpa test runner |
| Mobile | Kotlin + Compose + CameraX | QR scanner sudah ada |
| DB | MySQL (produksi) / SQLite (test) | `lockForUpdate` no-op di SQLite |

### 3.2 Skala kode yang relevan

| Berkas | Baris |
|---|---|
| `BorrowingController.php` | 639 |
| `ConfirmationController.php` | 228 |
| `ExtensionRequestController.php` | 240 |
| `Mobile/BorrowingController.php` | 385 |
| `LoanService.php` | ~440 |
| `TransactionsView.vue` | 1077 |
| `ConfirmationsView.vue` | 973 |

---

## 4. Audit Frontend (ringkas)

Rincian lengkap: [AUDIT-EXISTING-IMPLEMENTATION.md §5](./AUDIT-EXISTING-IMPLEMENTATION.md).

### 4.1 Halaman yang menyentuh sirkulasi

`DashboardView`, `BooksView`, `MembersView`, `TransactionsView`,
`ConfirmationsView`, `FinesView`, `ReportsView`.

### 4.2 Pola UI existing yang harus diikuti

- Header halaman: judul + deskripsi + aksi kanan (contoh di semua view).
- Ringkasan angka: `BaseCard class="!p-4"` + ikon + angka + label.
- Pemilihan mode: **segmented control** berbentuk `BaseButton`
  `variant="primary"` untuk aktif dan `variant="ghost"` untuk non-aktif
  (dipakai di `ConfirmationsView.vue` baris ~483-520).
- Daftar data: `DataTable` dengan slot `#<key>`.
- Aksi berisiko: `ConfirmDialog` atau `BaseModal` + `BaseButton :loading`.
- Notifikasi hasil: banner di dalam halaman (`error` / `successMessage` ref),
  bukan toast, pada dua view sirkulasi yang ada.

**Keputusan**: Sirkulasi memakai pola yang sama. Tidak memperkenalkan sistem
desain baru, tidak memakai tab library tambahan (Headless UI `TabGroup` ada,
tetapi dua halaman sirkulasi existing memakai tombol segmented — konsistensi
menang).

### 4.3 Komponen reusable yang akan dipakai ulang

`BaseCard`, `BaseButton`, `BaseBadge`, `BaseInput`, `BaseSelect`, `BaseModal`,
`ConfirmDialog`, `DataTable`, `SearchInput`, `StatsCard`.

Komponen baru yang diusulkan (dibuat pada fase implementasi): `MemberContextBar`,
`MemberSearchPanel`, `BookSearchPanel`, `TransactionBasket`,
`ValidationSummary`, `MobileRequestList`, `MobileRequestDetail`,
`ScanCaptureInput`, `TransactionReceipt`.

---

## 5. Audit Backend (ringkas)

Rincian: [AUDIT-EXISTING-IMPLEMENTATION.md §3](./AUDIT-EXISTING-IMPLEMENTATION.md).

### 5.1 Yang sudah benar

- `LoanService` sebagai satu sumber aturan untuk jalur staff.
- `DB::transaction` + urutan lock tetap `books -> members -> borrowings`.
- Revalidasi di dalam lock pada `createLoan`, `confirmLoan`, `returnLoan`.
- `returnLoan` menutup pinjaman dan membuat denda dalam satu transaksi.
- `AuditLogger` sebagai penulis tunggal `transaction_audit_logs`.
- `quote()` memungkinkan pratinjau tanpa menulis.

### 5.2 Yang belum benar / belum ada

| Area | Kondisi |
|---|---|
| Mobile borrow | tidak memakai `LoanService`, tanpa lock, tanpa audit, `source` kosong (F-08, F-09) |
| Mobile return request | mengubah status langsung, tanpa audit/lock (F-10) |
| Renewal approval | tanpa transaksi/lock, menimpa `due_date`, tanpa batas ulang (F-01, F-02, F-03) |
| Return approval | alasan menimpa `notes` (F-05) |
| Borrow rejection | alasan menimpa `notes` (F-06) |
| `scanReturn` | ambigu: cari pinjaman per buku tanpa anggota (F-04) |
| Multi-buku | tidak ada endpoint transaksi multi-buku |
| Pratinjau kembali/perpanjang | tidak ada endpoint; denda baru diketahui setelah transaksi |
| Riwayat berbasis kanal | `source` ada, tetapi jalur mobile tidak mengisinya |

---

## 6. Audit Database (ringkas)

Rincian: [CIRCULATION-DATABASE-DESIGN.md](./CIRCULATION-DATABASE-DESIGN.md) dan
[AUDIT-EXISTING-IMPLEMENTATION.md §2](./AUDIT-EXISTING-IMPLEMENTATION.md).

### 6.1 Fakta kunci

- `borrowings` = **satu baris per buku**. Tidak ada tabel item/detail.
  Konsekuensi desain: "transaksi berisi 3 buku" = 3 baris `borrowings`, dan
  **pengembalian parsial sudah alami** (per baris).
- `extension_requests` = tabel pengajuan perpanjangan (sudah ada, lengkap
  dengan `rejection_reason`, `processed_by`, `processed_date`, `source`).
- Pengajuan peminjaman = `borrowings.status='pending'` (tidak ada tabel
  terpisah).
- Pengajuan pengembalian = `borrowings.status='waiting_return'` (status
  pinjaman dipakai sekaligus sebagai status pengajuan).
- Tidak ada kolom alasan penolakan peminjaman/pengembalian.

### 6.2 Konsekuensi yang harus diputuskan

1. `waiting_return` **mencampur** status pinjaman dan status pengajuan.
   Rancangan memilih: tetap memakai `waiting_return` sebagai status pinjaman
   (transient, kompatibel dengan mobile dan laporan lama) **dan** menambah
   tabel `return_requests` untuk riwayat pengajuan/persetujuan/penolakan.
2. Alasan penolakan peminjaman butuh kolom sendiri (`borrowings.rejection_reason`).
3. Riwayat tidak boleh terhapus oleh cascade -> strategi `restrict`/`nullOnDelete`
   untuk `borrowings` (dibahas pada §29).

---

## 7. Audit Mobile (ringkas)

| Alur mobile | Endpoint | Perilaku |
|---|---|---|
| Ajukan pinjam | `POST /mobile/borrowings/request` | `pending`, tanpa `source`, tanpa audit |
| Ajukan kembali | `POST /mobile/borrowings/{id}/request-return` | `waiting_return` langsung |
| Ajukan perpanjang | `POST /mobile/borrowings/{id}/extend` | `extension_requests` pending |
| Scan QR buku | `POST /mobile/catalog/find-by-qr` | JSON `{type:'book', id, isbn}` |
| Lihat status | `GET /mobile/borrowings/active` | `can_extend` dihitung sendiri |

Kesimpulan: mobile **tidak** membutuhkan perubahan untuk redesign ini.
Yang berubah adalah **sisi staff**: pengajuan mobile kini muncul di Sirkulasi,
dan validasi saat approve memakai data terkini (bisa berbeda dari saat
pengajuan dibuat).

---

## 8. Audit RBAC (ringkas)

- 60 permission slug; rancangan **tidak menambah** slug baru.
- `borrowings.view` = izin membuka Sirkulasi dan melihat riwayat.
- `confirmations.view` = izin melihat kotak pengajuan (dipertahankan agar
  `kasir` dan `member_manager` tidak perlu disetel ulang).
- Aksi dibatasi slug yang sudah ada: `borrowings.create`, `borrowings.approve`,
  `borrowings.reject`, `borrowings.return`, `borrowings.return.approve`,
  `borrowings.scan`, `extensions.approve`, `extensions.reject`, `members.view`,
  `books.view`.
- Backend tetap sumber kebenaran; frontend hanya menyembunyikan tombol.

---

## 9. Audit Hybrid Library Service Existing

### 9.1 Yang layak dipertahankan

| Elemen | Alasan |
|---|---|
| `LoanService` sebagai satu pintu aturan | Sudah benar secara arsitektur; menutup TOCTOU stok |
| Model stok turunan (`available_stock` accessor) | Tidak menambah kolom/denormalisasi |
| `transaction_audit_logs` | Append-only, memuat before/after dan kanal |
| `quote()` | Pratinjau tanpa efek samping |
| `extension_requests` sebagai riwayat perpanjangan | Satu tabel untuk pengajuan & perpanjangan langsung |
| Permission `confirmations.view` | Menghormati kunci 60 slug + role existing |

### 9.2 Yang dinilai tidak optimal

| Masalah | Bukti | Mengapa redesign |
|---|---|---|
| Bergantung pada mobile untuk 3 jenis pengajuan | `ConfirmationController` hanya membaca `pending`/`waiting_return`/`extension_requests pending` | Pelayanan meja harus mandiri; pengajuan mobile hanya salah satu kanal |
| Logic duplikat | aturan pinjam muncul di `LoanService`, `Mobile\BorrowingController`, `ExtensionRequestController`, `Mobile` extend | Perubahan kebijakan harus diubah di 4 tempat |
| Halaman terlalu banyak | `/transactions`, `/confirmations`, `/fines` | Satu pelayanan = 2-3 halaman |
| Status membingungkan | `waiting_return` = status pinjaman **dan** pengajuan; `notes` = catatan **dan** alasan penolakan | Sulit membedakan status pengajuan vs status pinjaman |
| API tumpang tindih | `return` vs `confirm-return` (handler sama); `extensions.approve` vs `borrowings.extend` | Dua jalur perpanjangan dengan aturan berbeda |
| Masalah stok | dua definisi ketersediaan (F-07) | Menyebabkan over-booking |
| Masalah validasi | approve perpanjangan tanpa validasi ulang (F-01..F-03) | Approve atas data basi |
| Risiko transaksi ganda | approve perpanjangan tanpa lock (F-02) | Double extension |
| UX | pemilihan anggota bukan prasyarat | Salah anggota = salah transaksi |

### 9.3 Alasan teknis redesign (bukan preferensi)

1. **Satu sumber aturan**: selama mobile punya salinan aturan, setiap perubahan
   kebijakan (kuota, denda, durasi) berpotensi tidak konsisten. Target: staff
   direct, approval, dan mobile request semuanya memanggil service yang sama.
2. **Kesempatan approve atas data basi**: stok/kuota/status dapat berubah antara
   pengajuan dan approval. Karena itu approval **wajib** memvalidasi ulang di
   dalam lock dan **wajib** menolak (bukan memaksa) bila kondisi berubah.
3. **Riwayat keputusan**: tanpa kolom/tabel khusus, alasan penolakan menimpa
   `notes` dan tidak ada riwayat siapa menolak dan kapan (sebagian tertutup
   audit log, tetapi tidak terbaca dari UI).
4. **Beban kognitif staff**: pelayanan meja butuh konteks anggota tetap,
   keranjang buku, dan ringkasan sebelum konfirmasi.

---

## 10. Existing Transaction Flows

Ringkasan langkah (detail: [CIRCULATION-USER-FLOWS.md](./CIRCULATION-USER-FLOWS.md)):

| Flow | Titik masuk | Titik akhir | Masalah |
|---|---|---|---|
| Pinjam (staff) | Transaksi -> modal | `borrowings active` | 1 buku/modal, dropdown 100 |
| Kembali (staff) | Transaksi -> baris | `returned` + denda | tanpa pratinjau denda, tanpa konteks anggota |
| Perpanjang (staff) | Transaksi -> baris | `due_date += days` | tanpa batas ulang dari server, tanpa pratinjau |
| Pinjam (mobile) | BookDetail | `pending` | aturan duplikat, tanpa audit |
| Kembali (mobile) | History | `waiting_return` | tanpa audit |
| Perpanjang (mobile) | History | `extension_requests pending` | tanpa audit |
| Approve pinjam | Konfirmasi | `active` | revalidasi OK (sudah benar) |
| Approve kembali | Konfirmasi | `returned` | alasan tolak menimpa notes |
| Approve perpanjang | Konfirmasi | `due_date` ditimpa | tanpa lock/validasi ulang |
| Tolak (semua) | Konfirmasi | `cancelled`/`rejected`/`active` | alasan tidak terstruktur |

---

## 11. Existing Confirmation Flow

```
SIDEBAR "Konfirmasi" (badge = 30s polling)
   -> GET /confirmations  (4 kelompok, tanpa paginasi)
        registrations | borrowings | returns | extensions
   -> pilih kartu statistik -> tab
   -> DataTable -> tombol "Setujui"/"Tolak"/detail
   -> BaseModal:
        Setujui  -> POST sesuai jenis
        Tolak    -> POST {reason}
   -> sukses -> refresh GET /confirmations + refresh badge store
```

Ketergantungan halaman Konfirmasi (hasil penelusuran `grep`):

| Referensi | Lokasi |
|---|---|
| Route | `src/router/index.ts` (`confirmations`, meta `confirmations.view`) |
| Sidebar | `src/components/layout/TheSidebar.vue` (item + badge) |
| Dashboard | `src/views/DashboardView.vue` (tombol "Konfirmasi") |
| Service | `src/services/confirmationService.ts` (7 method) |
| Badge store | `src/stores/badge.ts` -> `GET /confirmations/counts` |
| Backend | `ConfirmationController` (6 method, 5 route) |
| Permission | `confirmations.view` (role admin, kasir, member_manager) |

Tidak ada mobile maupun link eksternal yang menunjuk `/confirmations`,
sehingga konsolidasi internal aman. Bookmark pengguna tidak dapat diverifikasi
dari kode (keterbatasan audit).

---

## 12. Temuan

26 temuan ber-ID `F-01`…`F-25` + `F-08a` dengan bukti file/baris dan akibat, lihat
[AUDIT-EXISTING-IMPLEMENTATION.md §8](./AUDIT-EXISTING-IMPLEMENTATION.md).

Ringkasan prioritas:

| Prioritas | Temuan |
|---|---|
| **Kritis** | F-01 (due_date ditimpa), F-02 (double approval perpanjangan) |
| **Tinggi** | F-03, F-04 (salah anggota saat scan return), F-05, F-06, F-07 (stok), F-08 (aturan ganda), F-12 (riwayat terhapus cascade), F-15 (password di QR), **F-25 (`overdue` tidak pernah diperbarui otomatis)**, **F-08a (aturan mobile menyimpang dari `assertCanBorrow`)** |
| **Sedang** | F-09, F-10, F-11, F-13, F-14, F-16, F-17, F-18, F-19, F-20, F-21, F-24 |
| **Rendah** | F-22, F-23 |

---

## 13. Gap Analysis

| Area | Existing | Target | Gap | Rekomendasi |
|---|---|---|---|---|
| Peminjaman | 1 buku/modal, dropdown 100, tanpa scan | keranjang multi-buku + cari + scan | endpoint batch, UI basket, preview multi-buku | `POST /circulation/loans` (batch, atomik) + `POST /circulation/loans/preview` |
| Pengembalian | dari daftar global; denda setelah transaksi | dari pinjaman anggota; pratinjau denda | endpoint preview, UI per-buku | `POST /circulation/returns/preview` + `POST /circulation/returns` |
| Perpanjangan | modal per baris; batas dihitung di service | daftar + pratinjau + validasi approve | preview, batas konsisten, lock | `POST /circulation/renewals/preview` + `POST /circulation/renewals`; perbaiki `approve` |
| Konfirmasi mobile | halaman terpisah | mode di Sirkulasi | UI inbox + endpoint ringkas | `GET /circulation/requests*`, badge `GET /circulation/counts` |
| Member search | ada endpoint `/members/search` | dipakai sebagai prasyarat | UI + debounce + keyboard | pakai endpoint existing |
| Book search | `/books?search=` (judul/penulis/isbn) | + filter ketersediaan + scan | filter stok akurat, scan input | perbaiki definisi stok; scan di frontend |
| Scan barcode | `scan-borrow`/`scan-return` ada tapi ambigu | scan **dalam konteks anggota** | endpoint baru/parameter anggota | `POST /circulation/scan` (konteks: mode + member) |
| Validasi transaksi | quote 1 buku | validasi per buku + ringkasan | preview multi | `loans/preview` |
| Stok | dua definisi | satu konstanta | perbaiki accessor + raw SQL | `LoanService::ACTIVE_STATUSES` jadi satu sumber |
| Backend | staff via service, mobile duplikat | satu service | refactor mobile controller | Phase 1 |
| Database | tanpa alasan tolak pinjam/kembali terstruktur | kolom/tabel | migration baru | §29 |
| Permission | 60 slug | tetap 60 | pemetaan ulang menu | §30 |
| Audit log | ada, tetapi mobile tidak menulis | semua kanal menulis | tambah audit di jalur mobile | Phase 1 |
| UX | 3 halaman | 1 workspace | halaman baru + sidebar | §15, §25 |

---

## 14. Konsep Arsitektur Baru

### 14.1 Prinsip

1. **One desk, one workspace.** Seluruh transaksi ada di Sirkulasi.
2. **Member-first.** Anggota dipilih dan dikunci sebagai konteks sebelum
   transaksi apa pun (kecuali melihat pengajuan/riwayat).
3. **Satu aturan, tiga aktor.** `staff_direct`, `member_request`,
   `staff_approval` memakai service yang sama.
4. **Server validates, client previews.** Pratinjau hanya untuk kenyamanan;
   keputusan akhir tetap di backend di dalam lock.
5. **Stok tetap turunan.** Tidak ada kolom stok tersimpan, tidak ada eksemplar.
6. **Append-only audit.** Setiap mutasi menulis `transaction_audit_logs`.
7. **Backward compatible.** Endpoint lama tetap hidup; mobile tidak rusak.

### 14.2 Lapisan

```
┌─────────────────────────── WEB STAFF (Vue) ───────────────────────────┐
│  SirkulasiView                                                        │
│   ├─ MemberSearchPanel / MemberContextBar                             │
│   ├─ Mode: Peminjaman | Pengembalian | Perpanjangan | Pengajuan | Riwayat
│   ├─ BookSearchPanel + ScanCaptureInput + TransactionBasket           │
│   ├─ ValidationSummary (per item) + ConfirmDialog                     │
│   └─ MobileRequestList / MobileRequestDetail                          │
└───────────────────────────────┬───────────────────────────────────────┘
                                │ HTTPS (Sanctum, permission:<slug>)
┌───────────────────────────────▼───────────────────────────────────────┐
│  CirculationController (thin)                                         │
│   - request validation, permission, response shaping                  │
├───────────────────────────────────────────────────────────────────────┤
│  CirculationService (orkestrasi, idempotency, batch)                  │
│   ├─ LoanService        (pinjam/kembali/perpanjang, lock, audit)      │
│   ├─ ApprovalService    (approve/reject request + validasi ulang)     │
│   └─ AvailabilityService(stok tunggal, ACTIVE_STATUSES)               │
├───────────────────────────────────────────────────────────────────────┤
│  FineManagementService · AuditLogger · NotificationEventPublisher     │
└───────────────────────────────┬───────────────────────────────────────┘
                                │
┌───────────────────────────────▼───────────────────────────────────────┐
│  MySQL: members · books · borrowings · extension_requests ·           │
│         return_requests (baru) · fine_* · transaction_audit_logs      │
└───────────────────────────────────────────────────────────────────────┘

┌──────────────── MOBILE (Kotlin) ────────────────┐
│ BookDetail / History / QRScanner                │
│  → POST /mobile/borrowings/{request,extend,     │
│          request-return}  (kontrak TETAP)       │
└──────────────────┬──────────────────────────────┘
                   │ setelah Phase 1: memanggil service yang sama
                   └────────────► CirculationService / LoanService
```

### 14.3 Perbedaan aktor (harus eksplisit di kode, bukan implisit)

| Aktor | Pemicu | Efek status | Wajib approval? |
|---|---|---|---|
| `staff_direct` | staff menekan konfirmasi di Sirkulasi | langsung final (`active`/`returned`/`due_date` baru) | tidak |
| `member_request` | mobile membuat pengajuan | `pending` / `waiting_return` / `extension_requests.pending` | ya |
| `staff_approval` | staff memproses pengajuan | `active` / `returned` / `approved` | — |
| `system` | scheduler overdue | `overdue` | — |

Ketiganya menulis `source` + `transaction_audit_logs.channel`
(`web_staff` / `mobile` / `system`).

---

## 15. Unified Circulation Workspace

### 15.1 Struktur informasi

```
SIRKULASI (/circulation)
├─ Header
│   ├─ Judul "Sirkulasi"
│   ├─ Deskripsi: "Pusat pelayanan peminjaman, pengembalian, perpanjangan,
│   │   dan pengajuan anggota."
│   └─ Aksi kanan: [Muat ulang] [Badge pengajuan N] (klik -> mode Pengajuan)
├─ Mode selector (segmented, 5 tombol)
│   Peminjaman · Pengembalian · Perpanjangan · Pengajuan (N) · Riwayat
├─ (mode transaksi) MemberContextBar  ← wajib terisi
│   Nama · Nomor anggota · NIK/Institusi · Status · Kuota · Denda · Terlambat
│   [Ganti anggota] [Detail anggota] [Kosongkan]
├─ Workspace (berubah per mode)
│   ├─ Peminjaman:     BookSearch + Basket + Summary
│   ├─ Pengembalian:   Tab "Pinjaman aktif" + Pilih buku + Kondisi + Summary
│   ├─ Perpanjangan:   Tab "Pinjaman aktif" + durasi + Summary
│   ├─ Pengajuan:      Filter + List (master) + Detail (detail) + Aksi
│   └─ Riwayat:        Filter + DataTable + Paginasi
└─ Hasil (setelah konfirmasi): TransactionReceipt (bisa dicetak)
```

### 15.2 Keputusan navigasi internal

| Pilihan | Kandidat | Keputusan | Alasan |
|---|---|---|---|
| Pemilihan mode | tabs, sub-tabs, segmented, side panel | **segmented control di atas workspace** | Sama dengan pola `ConfirmationsView`; lima mode dangkal, tidak butuh hierarki |
| Pengajuan | tab terpisah vs panel kanan di setiap mode | **tab tersendiri** | Pengajuan bersifat lintas-anggota; menaruhnya di samping transaksi akan memaksa staff memilih anggota untuk sesuatu yang tidak butuh anggota |
| Riwayat | tab vs halaman terpisah | **tab** | Requirement: riwayat adalah bagian Sirkulasi |
| Detail pengajuan | modal vs master-detail | **master-detail** (bukan modal) | Detail pengajuan berisi banyak konteks (validasi terkini, riwayat) yang tidak nyaman di modal sempit; modal membuat staff kehilangan daftar |
| Konfirmasi transaksi | halaman baru vs `ConfirmDialog` | **ringkasan di panel + `ConfirmDialog`** | Satu langkah konfirmasi sudah ada polanya di web staff |

### 15.3 URL & state

| State | Tempat |
|---|---|
| Mode aktif | query `?tab=borrow|return|renew|requests|history` (bertahan saat refresh) |
| Anggota terpilih | state komponen + query opsional `?member=<id>` (deep link dari Manajemen Member) |
| Filter daftar | state komponen (tidak di URL) |
| Anggota terakhir dilayani | `localStorage` (maks. 5, fitur "baru saja dilayani") |

---

## 16. Rancangan Peminjaman

### 16.1 Flow (staff direct)

1. Staff membuka **Sirkulasi**, mode `Peminjaman`.
2. Staff mencari anggota (nama/nomor/NIK/NIS-NIM-NIP/telepon/email).
3. Staff memilih anggota -> `MemberContextBar` terisi + sistem memuat ringkasan.
4. Sistem menampilkan status kelayakan anggota (aktif/blokir/kuota/denda).
5. Staff mencari buku (judul/penulis/ISBN) **atau** scan barcode/QR.
6. Buku masuk **keranjang** (satu baris per judul, dengan qty=1).
7. Staff dapat menambah buku lain, menghapus baris, mengubah kondisi serah.
8. Setiap perubahan keranjang memicu **pratinjau validasi** (per buku).
9. Ringkasan: anggota, daftar buku, total, tanggal pinjam, jatuh tempo.
10. Staff menekan **Simpan peminjaman** -> `ConfirmDialog`.
11. Backend membuat N baris `borrowings` `active` dalam satu transaksi.
12. Stok turun (implisit: `available_stock` = stock - active count).
13. `receipt` ditampilkan (nomor pinjaman, jatuh tempo per buku) + tombol cetak.

### 16.2 Aturan keranjang (penting untuk model stok)

| Kejadian | Perilaku |
|---|---|
| Scan/klik buku yang belum ada di keranjang | tambah baris qty 1 |
| Scan/klik buku yang sudah ada di keranjang | **tidak** menambah qty; tampilkan info "sudah ada di daftar" |
| Alasan | Aturan existing melarang anggota meminjam judul yang sama dua kali (`assertCanBorrow` duplikat). Menambah qty akan selalu ditolak server |
| Buku stok 0 | boleh masuk keranjang, tetapi baris berstatus **Tidak tersedia** dan transaksi tidak bisa disimpan |
| Buku dengan stok 2 dan anggota minta 1 | valid |
| Buku dengan stok 2 dan anggota minta 2 | **tidak** didukung pada rancangan ini (karena 1 baris = 1 buku dan duplikat judul dilarang). Dicatat sebagai keputusan bisnis D-06 |

### 16.3 Pratinjau validasi (per buku)

| Buku | Stok total | Terpinjam | Tersedia | Status baris | Pesan |
|---|---:|---:|---:|---|---|
| Pemrograman Web | 10 | 3 | 7 | **Valid** | — |
| Basis Data | 3 | 3 | 0 | **Tidak tersedia** | Stok habis |
| Algoritma | 2 | 0 | 2 | **Valid** | — |
| Algoritma (duplikat) | — | — | — | **Ditolak** | Sudah ada di daftar |

Kelayakan anggota (di luar buku):

| Kondisi | Efek |
|---|---|
| `status != active` | blok total |
| `is_blocked_by_fine` | blok total |
| punya denda belum dibayar | blok total (kebijakan existing `LoanService`) |
| `active_loans + jumlah item > max_books` | blok; pesan menyebut sisa kuota |
| sudah meminjam judul yang sama | baris itu ditolak |

### 16.4 Ringkasan sebelum konfirmasi

Wajib menampilkan: anggota (nama, nomor, status), jumlah judul, durasi pinjam
(dari tipe keanggotaan), tanggal pinjam, tanggal jatuh tempo, status validasi
per baris, dan peringatan (mis. "sisa kuota 1").

### 16.5 Hasil (receipt)

- Nomor pinjaman per baris (`borrowings.id`), judul, jatuh tempo.
- Nama petugas (`processed_by`), waktu.
- Tombol: **Cetak**, **Transaksi baru**, **Lihat di riwayat**.
- Bila terjadi kegagalan di tengah (mis. stok berubah), **tidak ada** baris yang
  tersimpan (atomik) dan pesan menyebut baris yang gagal.

---

## 17. Rancangan Pengembalian

### 17.1 Flow

1. Mode `Pengembalian`.
2. Staff mencari + memilih anggota (konteks wajib).
3. Sistem memuat **pinjaman aktif anggota itu**:
   `GET /members/{id}/borrowings?status=active,overdue,waiting_return`.
4. Staff memilih satu atau beberapa buku (checkbox) **atau** scan buku.
5. Scan divalidasi **terhadap daftar pinjaman anggota tersebut** (bukan global).
6. Staff menetapkan kondisi per buku (`good/fair/poor/damaged/lost`).
7. Sistem menampilkan per baris: tanggal pinjam, jatuh tempo, hari terlambat,
   perkiraan denda.
8. Ringkasan: anggota, buku, total denda perkiraan, catatan bahwa
   **pengembalian tidak menunggu pembayaran denda**.
9. Konfirmasi -> backend memproses per baris dalam satu transaksi.
10. Stok kembali tersedia (otomatis), status `returned`, denda dicatat.
11. Receipt: buku, kondisi, denda per kasus, total denda anggota.

### 17.2 Validasi

| Pemeriksaan | Penolakan |
|---|---|
| Anggota valid & tidak `pending` | blok |
| Baris milik anggota terpilih | blok baris ("buku ini bukan pinjaman anggota ini") |
| Status baris masih `active/overdue/waiting_return` | blok baris ("sudah dikembalikan") |
| Buku tidak di-scan dua kali dalam satu aksi | blok baris |
| Kondisi termasuk daftar sah | 422 |
| Pinjaman tidak sedang diproses petugas lain | lock + cek status di dalam lock |

### 17.3 Pengembalian parsial

**Didukung secara alami**: setiap buku adalah baris `borrowings` sendiri,
sehingga mengembalikan 1 dari 3 buku cukup memproses 1 baris. Tidak diperlukan
struktur `loan_items`. Yang perlu dijaga: jika keranjang berisi 2 baris dan salah
satu gagal, seluruh aksi dibatalkan (atomik) agar staff tidak bingung tentang
apa yang sudah terjadi.

### 17.4 Pengembalian tanpa pembayaran

Pengembalian dan pembayaran denda adalah dua proses terpisah (sudah begitu di
kode: `returnLoan` membuat `fine_cases`, pembayaran lewat modul Denda). Rancangan
mempertahankan ini dan menambahkan tautan "Bayar denda" ke `/fines?member=<id>`
sebagai tindakan lanjutan, bukan syarat.

---

## 18. Rancangan Perpanjangan

### 18.1 Flow

1. Mode `Perpanjangan`.
2. Pilih anggota (konteks wajib).
3. Sistem memuat pinjaman aktif + `extensionRequests` untuk tiap pinjaman.
4. Staff memilih buku yang akan diperpanjang.
5. Per baris ditampilkan: jatuh tempo sekarang, jumlah perpanjangan terpakai,
   batas perpanjangan, kelayakan + alasan bila tidak layak.
6. Staff memilih durasi (default dari tipe keanggotaan) dan alasan opsional.
7. Ringkasan: jatuh tempo lama -> baru per buku.
8. Konfirmasi -> backend memproses (lock + batas ulang + audit).
9. Receipt: jatuh tempo baru per buku.

### 18.2 Validasi (target, menggantikan perbedaan aturan sekarang)

| Pemeriksaan | Aturan target | Catatan |
|---|---|---|
| Status pinjaman | **hanya `active`** | **D-05 DITETAPKAN (opsi a)**: buku terlambat **tidak boleh** diperpanjang. Sebelumnya staff boleh (`LoanService::extendLoan` menerima `overdue`), mobile tidak. Implementasi Phase 1 **mempersempit** `extendLoan` ke `['active']` agar konsisten (lihat [DECISIONS.md](./DECISIONS.md)) |
| Pinjaman sudah dikembalikan | tolak | |
| Jumlah perpanjangan | `count(extension_requests where status in (approved)) < max_renewals` | Satu definisi (approved saja), dipakai staff & mobile |
| Ada pengajuan pending milik anggota untuk pinjaman ini | tolak perpanjangan langsung; arahkan staff ke mode Pengajuan | mencegah double renewal |
| Denda belum dibayar | **tidak** memblokir (kebijakan existing) | dicatat sebagai D-07 bila ingin diubah |
| Batas hari | 1..90 (`LoanService` existing) | |
| Reservasi buku lain | belum ada sistem reservasi | out of scope |

### 18.3 Ringkasan

Anggota, buku, tanggal pinjam, jatuh tempo lama, jatuh tempo baru, jumlah
perpanjangan (n/batas), status validasi, peringatan.

---

## 19. Rancangan Mobile Requests

### 19.1 Sumber data pengajuan (apa adanya + tambahan)

| Jenis | Sumber status sekarang | Tambahan rancangan |
|---|---|---|
| Peminjaman | `borrowings.status='pending'` | `borrowings.source` wajib `mobile` (perbaiki F-09) |
| Pengembalian | `borrowings.status='waiting_return'` | tabel `return_requests` untuk riwayat keputusan |
| Perpanjangan | `extension_requests.status='pending'` | tidak perlu tabel baru (sudah lengkap) |
| Pendaftaran anggota | `members.status='pending'` | **dipindah** ke Manajemen Member (lihat §20) |

### 19.2 Daftar pengajuan (mode Pengajuan)

Filter:

- Jenis: Semua / Peminjaman / Pengembalian / Perpanjangan.
- Status: Menunggu / Disetujui / Ditolak (riwayat keputusan).
- Pencarian: nama anggota, nomor anggota, judul buku.
- Urutan: terbaru (default), terlama, jatuh tempo terdekat.
- Paginasi (bukan seluruh isi tabel seperti `ConfirmationsView` sekarang).

Kolom daftar:

| Kolom | Peminjaman | Pengembalian | Perpanjangan |
|---|---|---|---|
| Anggota | nama + nomor | nama + nomor | nama + nomor |
| Buku | judul | judul | judul |
| Waktu pengajuan | `borrowings.created_at` | `return_requests.requested_at` | `extension_requests.request_date` |
| Jatuh tempo | `due_date` | `due_date` | `current_due_date` -> `requested_due_date` |
| Kelayakan terkini | badge (stok/kuota/denda) | badge (status pinjaman) | badge (batas perpanjangan/overdue) |
| Aksi | Setujui/Tolak | Setujui/Tolak | Setujui/Tolak |

### 19.3 Detail pengajuan

Wajib memuat:

1. Identitas anggota (nama, nomor, NIK/NIS-NIM-NIP, status, kuota, denda).
2. Buku (judul, ISBN, stok total/terpinjam/tersedia **saat detail dibuka**).
3. Data pengajuan (waktu, sumber `mobile`, catatan anggota).
4. **Validasi terkini** (dihitung server saat detail dibuka, bukan saat
   pengajuan dibuat).
5. Riwayat: pengajuan sebelumnya untuk pinjaman yang sama, keputusan terakhir.
6. Aksi: `Setujui` (dengan kondisi buku untuk pinjam/kembali), `Tolak`
   (kategori alasan + catatan).

### 19.4 Approve peminjaman — urutan wajib

1. Ambil pengajuan (jenis + id).
2. Validasi ulang **di dalam lock**: status anggota, blokir denda, kuota,
   stok, duplikat judul.
3. Bila stok berubah: **tolak dengan 409** + pesan "stok berubah, cek ulang".
   Tidak ada auto-approve.
4. Bila lolos: `pending -> active`, `processed_by`, `condition_on_loan`.
5. Audit `borrowing.approved` (+ snapshot validasi).
6. Notifikasi ke anggota.
7. Respons memuat data pinjaman final untuk ditampilkan di daftar.

### 19.5 Approve pengembalian

1. Ambil pengajuan.
2. Pastikan pinjaman masih `waiting_return` (bukan `active`) **dan** belum
   dikembalikan lewat jalur langsung.
3. Lock pinjaman -> `returned`, hitung denda, audit.
4. Bila staff sudah memproses pengembalian langsung lebih dulu, approval mobile
   untuk pinjaman itu **wajib ditolak** (409 "sudah diproses").
5. Setujui `return_requests` terkait + `processed_by`.

### 19.6 Approve perpanjangan

1. Ambil `extension_requests`.
2. Lock pinjaman.
3. Pastikan pinjaman masih `active/overdue`.
4. Pastikan `current_due_date` pengajuan **sama dengan** `borrowings.due_date`.
   Bila berbeda -> 409 "jatuh tempo sudah berubah" (mencegah F-01).
5. Hitung ulang batas perpanjangan (approved saja).
6. `due_date = due_date + extension_days` (menambah, bukan menimpa) **atau**
   `= new_due_date` bila staf memilih tanggal manual; rancangan merekomendasikan
   **berbasis penambahan** dari `due_date` terkini.
7. Audit `renewal.approved` + notifikasi.

### 19.7 Tolak pengajuan

| Field | Aturan |
|---|---|
| Kategori alasan | wajib salah satu: `stok_tidak_tersedia`, `kuota_penuh`, `denda_belum_dibayar`, `anggota_tidak_aktif`, `terlambat_tidak_boleh_diperpanjang`, `data_tidak_sesuai`, `lainnya` |
| Catatan bebas | wajib bila kategori `lainnya`, opsional untuk lainnya (maks 500) |
| Penyimpanan | `borrowings.rejection_reason` (pinjam), `return_requests.rejection_reason` (kembali), `extension_requests.rejection_reason` (perpanjang) |
| Aktor & waktu | `processed_by`, `processed_at`/`processed_date` + audit log |
| Efek | pinjam -> `cancelled`; kembali -> `active`/`overdue` (sesuai overdue saat itu); perpanjang -> `rejected` |

---

## 20. Rancangan Confirmation Integration

### 20.1 Yang dipindahkan

| Fungsi | Asal | Tujuan |
|---|---|---|
| Setujui/tolak pengajuan pinjam | `/confirmations` tab Peminjaman | Sirkulasi -> Pengajuan |
| Setujui/tolak pengajuan kembali | `/confirmations` tab Pengembalian | Sirkulasi -> Pengembalian (aksi langsung) **dan** Sirkulasi -> Pengajuan |
| Setujui/tolak pengajuan perpanjang | `/confirmations` tab Perpanjangan | Sirkulasi -> Pengajuan |
| Persetujuan pendaftaran anggota | `/confirmations` tab Pendaftaran | **Manajemen Member** -> tab "Pengajuan" |
| Badge jumlah pending | sidebar Konfirmasi | sidebar Sirkulasi + badge mode Pengajuan |
| Riwayat keputusan | tidak ada | Sirkulasi -> Riwayat (filter keputusan) |

Catatan penting: pengajuan pengembalian **muncul di dua tempat** dengan sudut
pandang berbeda — di mode *Pengembalian* staff melihatnya sebagai baris pinjaman
anggota yang menunggu konfirmasi (karena staff sedang melayani anggota itu), dan
di mode *Pengajuan* sebagai antrean lintas-anggota. Keduanya memanggil aksi yang
sama, jadi tidak ada duplikasi aturan.

### 20.2 Nasib route `/confirmations`

| Opsi | Penilaian | Keputusan |
|---|---|---|
| Hapus langsung | Berisiko: dashboard menautkannya; bookmark pengguna tidak terverifikasi | ❌ |
| Redirect permanen 301/`router.replace` ke `/circulation?tab=requests` | Aman, sederhana, tidak ada link mati | ✅ **Rekomendasi** |
| Pertahankan sebagai halaman terpisah | Melanggar tujuan redesign | ❌ |
| Sembunyikan dari sidebar, route tetap hidup | Aman sebagai langkah transisi | ✅ (fase 5 awal) |

### 20.3 Migration plan (konseptual, tanpa eksekusi)

| Langkah | Isi | Dampak |
|---|---|---|
| C1 | Tambah route `/circulation` + item sidebar "Sirkulasi"; item "Transaksi" dan "Konfirmasi" tetap ada | Tidak ada yang rusak |
| C2 | Pindahkan persetujuan pendaftaran ke `MembersView` (tab Pengajuan) | `confirmations.view` tidak lagi diperlukan untuk pendaftaran; gunakan `members.approve` |
| C3 | Sembunyikan item sidebar "Konfirmasi" dan "Transaksi"; badge pindah ke Sirkulasi | Navigasi menyusut |
| C4 | Ubah `/confirmations` dan `/transactions` menjadi redirect ke `/circulation` | Bookmark lama tetap berfungsi |
| C5 | Deprecate `GET /api/confirmations*` (tetap hidup, ditandai deprecated), frontend tidak memakainya lagi | Mobile tidak terpengaruh |
| C6 | Setelah 1 siklus rilis tanpa keluhan: hapus route/controller konfirmasi | Perlu keputusan eksplisit |

Hak akses: `confirmations.view` **tidak dihapus** (dipakai badge & endpoint
lama). Sirkulasi bisa dibuka oleh pemegang `borrowings.view` **atau**
`confirmations.view`.

---

## 21. Advanced Member Search

### 21.1 Endpoint

`GET /api/members/search?q=&limit=` (permission `members.view`) — **sudah ada**
(`MemberController@search`), mencari: `name`, `member_id`, `phone`, `email`,
`nik`, `institutional_number`; hasil: status, tipe, tipe keanggotaan, NIK,
nomor institusi, NISN, nama institusi, `has_account`, blokir denda, denda,
pinjaman aktif, `has_overdue`.

### 21.2 Yang ditambahkan di frontend

| Fitur | Rancangan |
|---|---|
| Debounce | 300 ms, minimal 2 karakter |
| Exact match | hasil dengan `member_id` sama persis **selalu di baris pertama** (backend sudah mengurutkan; frontend mengunci posisi) |
| Case-insensitive | ditangani DB (`LIKE` pada MySQL default collation case-insensitive) |
| Multi-word | dikirim apa adanya; jika hasil kosong, frontend mencoba pecah per kata dan menggabungkan hasil (dedup) — tanpa mengubah backend |
| Ranking | 1) exact `member_id`, 2) exact NIK/NIS-NIM-NIP, 3) prefix nama, 4) substring nama, 5) sisanya; tie-break `name ASC` |
| paginasi hasil | daftar cepat maks 15; tombol "Lihat semua hasil" -> `GET /members?search=` (paginasi penuh) |
| status & filter | chip status (active/blocked/pending) + filter tipe; default hanya `active` ditampilkan di atas tetapi blokir **tidak** disembunyikan (supaya staff tahu alasannya) |
| loading / empty / error | skeleton 3 baris; "Anggota tidak ditemukan" + saran cek NIK/nomor; error jaringan dengan tombol coba lagi |
| keyboard | `↑/↓` pindah hasil, `Enter` pilih, `Esc` tutup, `/` fokus ke kotak cari |
| tipografi hasil | Nama (tebal) · nomor anggota (mono) · NIK/nomor institusi · status chip · "pinjam 2/3" · "denda Rp 5.000" |

### 21.3 Fuzzy search

Rekomendasi: **tidak** pada fase ini. Alasan terukur:

- Dataset anggota perpustakaan sekolah/kampus biasanya ribuan, `LIKE` + index
  `name`/`phone` cukup.
- Fuzzy (mis. Levenshtein/trigram) di MySQL tanpa `FULLTEXT`/extension berarti
  full scan.
- Risiko **salah identitas** lebih mahal daripada satu kali ketik ulang: dua
  anggota dengan nama mirip adalah dua orang berbeda.

Mitigasi salah pilih: tampilkan NIK + nomor institusi + nomor anggota pada setiap
hasil (sudah tersedia di API) dan konfirmasi identitas pada `MemberContextBar`.

Bila kelak dibutuhkan: `WHERE name LIKE '%…%'` diganti `MATCH ... AGAINST`
(MySQL FULLTEXT, `ngram` parser untuk bahasa Indonesia) sebagai perubahan
terisolasi pada `MemberController@search`.

---

## 22. Member Selection

### 22.1 Ringkasan yang ditampilkan (MemberContextBar)

| Field | Sumber | Catatan privasi |
|---|---|---|
| Nama | `members.name` | — |
| Nomor anggota | `members.member_id` | — |
| NIK / NIS-NIM-NIP | `members.nik`, `institutional_type`+`institutional_number` | tampilkan **disamarkan sebagian** (mis. `3273****0001`) dengan tombol "tampilkan" |
| Telepon | `members.phone` | disamarkan `08** **** 1234` |
| Tipe & status | `members.type`, `members.status` | chip |
| Kuota | `active_loans` + `max_books` | "2/3" |
| Terlambat | `has_overdue` | badge merah |
| Denda | `members.fines` + `blocked_by_fine` | badge + tautan ke Denda |

> Catatan: `members.email` dan `phone` adalah data pribadi. `MembersView`
> menampilkannya penuh untuk keperluan administrasi; Sirkulasi cukup menampilkan
> versi tersamar + tombol buka.

### 22.2 Aksi pada konteks anggota

| Aksi | Perilaku |
|---|---|
| Ganti anggota | buka panel pencarian; keranjang **dikosongkan** (dengan konfirmasi bila ada item) |
| Kosongkan | kembali ke state "belum ada anggota"; mode transaksi dinonaktifkan |
| Detail anggota | tautan ke `/members?focus=<id>` (tidak memuat modal baru di Sirkulasi) |
| Layani pinjaman | pintasan dari `MembersView` -> `/circulation?tab=borrow&member=<id>` |

### 22.3 Aturan

- Tidak ada transaksi tanpa anggota terpilih; tombol konfirmasi selalu disabled.
- Anggota non-aktif tetap boleh dipilih untuk **dilihat** (agar staff tahu
  alasannya), tetapi semua tombol transaksi disabled + alasan ditampilkan.
- Bila anggota berubah (mis. diblokir karena denda baru) setelah dipilih,
  validasi ulang dilakukan saat konfirmasi; server yang menentukan.

---

## 23. Book Search

### 23.1 Endpoint

`GET /api/books?search=&category_id=&available=&page=` (publik, dipakai staff).
`search` mencakup `title`, `author`, `isbn` (`Book::scopeSearch`).

### 23.2 Fitur UI

| Fitur | Rancangan |
|---|---|
| Debounce | 300 ms, minimal 2 karakter |
| Hasil | judul, penulis, ISBN, kategori, stok tersedia/total, badge ketersediaan |
| Filter | hanya yang tersedia (default **aktif**), kategori |
| Pilih | klik/Enter menambah ke keranjang |
| ISBN | diketik penuh -> hasil ISBN exact di atas |
| Scan | input khusus (lihat §24) |
| Empty | "Buku tidak ditemukan" + "Coba ISBN atau judul lain" |
| Stok | angka berasal dari **definisi tunggal** (perbaikan F-07) |

### 23.3 Catatan definisi stok

Rancangan mewajibkan **satu definisi**: `LoanService::availableStock()`
(status `pending, active, overdue, waiting_return`). Implementasi boleh
memindahkan konstanta itu ke satu kelas (`AvailabilityService`) yang juga dipakai
`Book` accessor dan filter `BookController@index`, sehingga katalog, mobile, dan
meja menampilkan angka yang sama.

---

## 24. Scanner Strategy

### 24.1 Kondisi existing (fakta)

| Elemen | Kondisi |
|---|---|
| Barcode fisik per buku | **tidak ada** di database; `books` tidak punya kolom barcode |
| ISBN | **wajib dan unik** per judul (`books.isbn`) — EAN-13 pada sampul buku adalah ISBN |
| QR label | ada, dibuat frontend (`BooksView`) dan backend (`/books/{id}/qr-code`), isinya JSON `{type:'book', id, isbn, title}` |
| QR anggota | ada, JSON `{type:'member', id, member_id, name, email, password?}` — **F-15** |
| Scanner di web staff | **tidak ada** (hanya kamera untuk foto KTP) |
| Scanner di mobile | ada (`QRScannerScreen`, CameraX) |

### 24.2 Keputusan: keyboard-wedge sebagai jalur utama

| Opsi | Kelebihan | Kekurangan | Keputusan |
|---|---|---|---|
| **Barcode scanner USB/Bluetooth (HID keyboard-wedge)** | Tidak perlu dependency; perilaku sama seperti mengetik; cepat; tahan lama; banyak dipakai perpustakaan | Butuh perangkat | ✅ **Utama** |
| Kamera + library JS (mis. `@zxing/browser`) | Tanpa perangkat tambahan; bisa pakai webcam | Dependency baru, izin kamera, akurasi rendah untuk barcode 1D, menambah bundle | ⏸ Opsional (D-04) |
| Input manual ISBN/judul | Selalu ada | Lambat | ✅ **Fallback wajib** |

### 24.3 Perilaku `ScanCaptureInput`

1. Input selalu ada di mode Peminjaman/Pengembalian (dan Pengajuan untuk cari).
2. Buffer karakter dengan jeda < 50 ms dianggap satu scan (deteksi
   keyboard-wedge), diakhiri `Enter`.
3. Payload diurai berurutan:
   - JSON `{type:'book', id}` -> `id` buku
   - JSON `{type:'member', member_id|id}` -> anggota (dipakai di kotak cari anggota)
   - 10/13 digit angka -> ISBN (`GET /books?search=<isbn>` lalu cocokkan persis)
   - selain itu -> pencarian judul biasa
4. Hasil scan:
   - ditemukan & tersedia -> masuk keranjang / terpilih
   - ditemukan & stok 0 -> baris masuk dengan status **Tidak tersedia**
   - tidak ditemukan -> banner error "Kode tidak dikenali" + tetap di input
5. Scan berulang buku yang sama -> tidak menambah qty; banner info.
6. Fokus: input scan mengambil fokus otomatis saat mode dibuka; `Esc` melepas
   fokus agar staff bisa mengklik elemen lain.

### 24.4 Scan dalam konteks anggota (perbaikan F-04)

Scan pengembalian **wajib** disaring oleh anggota terpilih:

- Frontend: mencocokkan hasil scan ke daftar pinjaman aktif anggota.
- Backend: `POST /circulation/scan` menerima `member_id` + `mode` + `code`
  sehingga pencarian pinjaman selalu `where member_id = ?`.

Dengan begitu tidak mungkin lagi mengembalikan buku anggota lain hanya karena
judulnya sama.

### 24.5 Bila barcode tidak tersedia

Tidak ada book yang "wajib" punya barcode pada rancangan ini. Jalur manual
(pencarian judul/ISBN) adalah jalur setara, bukan jalur kelas dua. Label QR buku
yang sudah ada tetap bisa dipakai sebagai stiker opsional per judul.

---

## 25. UI/UX Specification (ringkasan)

Spesifikasi lengkap: [CIRCULATION-UI-UX-SPECIFICATION.md](./CIRCULATION-UI-UX-SPECIFICATION.md).

### 25.1 Layout desktop (>= 1024 px)

```
┌───────────────────────────────────────────────────────────────────────────┐
│ Sirkulasi                                    [Muat ulang] [Pengajuan (3)] │
│ Pusat pelayanan peminjaman, pengembalian, perpanjangan, pengajuan.        │
├───────────────────────────────────────────────────────────────────────────┤
│ [Peminjaman] [Pengembalian] [Perpanjangan] [Pengajuan 3] [Riwayat]        │
├───────────────────────────────────────────────────────────────────────────┤
│ ┌─ Konteks anggota ─────────────────────────────────────────────────────┐ │
│ │ A.md Fauzi · M012 · NIK 3273****0001 · Siswa · AKTIF · 2/3 · denda 0 │ │
│ │ [Ganti] [Detail] [Kosongkan]                                          │ │
│ └───────────────────────────────────────────────────────────────────────┘ │
│ ┌─ Kolom utama (flex-1) ──────────────────────┐ ┌─ Ringkasan (360px) ───┐ │
│ │ [Cari/scan buku..........................]  │ │ Anggota               │ │
│ │ Hasil: 3 buku                               │ │ 3 buku                │ │
│ │ ┌─────────────────────────────────────────┐ │ │ Jatuh tempo 12 Des    │ │
│ │ │ Pemrograman Web · stok 7 · [+ Tambah]   │ │ │ ─────────────────     │ │
│ │ └─────────────────────────────────────────┘ │ │ Buku 1 ✔              │ │
│ │ Keranjang                                   │ │ Buku 2 ✖ stok habis   │ │
│ │ 1. Pemrograman Web  [kondisi ▾] [x]         │ │ ─────────────────     │ │
│ │ 2. Basis Data       [kondisi ▾] [x]         │ │ [Simpan peminjaman]   │ │
│ └─────────────────────────────────────────────┘ └───────────────────────┘ │
└───────────────────────────────────────────────────────────────────────────┘
```

### 25.2 Layout mobile/tablet (< 1024 px)

- Kolom ringkasan turun menjadi panel **sticky bawah** yang bisa dibuka-tutup
  (judul ringkas: "3 buku · 1 tidak valid · Simpan").
- Tabel pengajuan berubah menjadi daftar kartu.
- Master-detail pengajuan menjadi dua "layar" di dalam tab yang sama (daftar ->
  detail) dengan tombol **Kembali**.

### 25.3 State wajib per panel

| Panel | Loading | Empty | Error | Sukses |
|---|---|---|---|---|
| Pencarian anggota | skeleton 3 baris | "Anggota tidak ditemukan" + saran | banner + coba lagi | hasil |
| Konteks anggota | skeleton | "Belum ada anggota dipilih" | — | ringkasan |
| Pencarian buku | spinner inline | "Buku tidak ditemukan" | banner | hasil |
| Keranjang | — | "Belum ada buku" + ilustrasi | baris error | baris valid |
| Pengajuan | skeleton daftar | "Tidak ada pengajuan menunggu" | banner | daftar |
| Riwayat | skeleton tabel | "Belum ada transaksi" | banner | tabel |

### 25.4 Interaksi kunci

| Interaksi | Aturan |
|---|---|
| Konfirmasi transaksi | `ConfirmDialog` berisi ringkasan singkat + tombol `Simpan`/`Batal` |
| Tombol simpan | disabled bila tidak ada anggota, keranjang kosong, atau ada baris invalid |
| Setelah sukses | panel ringkasan berubah menjadi **receipt**; keranjang dikosongkan; konteks anggota **dipertahankan** |
| Setelah gagal | keranjang dan konteks anggota **dipertahankan**, baris yang bermasalah ditandai |
| Ganti mode | konteks anggota dipertahankan; keranjang dikosongkan (dengan konfirmasi bila ada isi) |
| Tolak pengajuan | dialog dengan kategori wajib + catatan |
| Anggota diblokir | tombol transaksi disabled + alasan + tautan ke Denda |

### 25.5 Aksesibilitas & keyboard

- Setiap input punya `<label>` (atau `aria-label`).
- Hasil pencarian berupa `role="listbox"` + `aria-activedescendant`.
- Ringkasan validasi memakai `aria-live="polite"` agar pembaca layar
  mengumumkan perubahan.
- `Enter` = aksi utama pada baris terpilih; `Esc` menutup dialog/dropdown.
- Kontras minimal 4.5:1; status tidak hanya dibedakan warna (ada teks/ikon).

---

## 26. Business Rules

Rincian: [CIRCULATION-BUSINESS-RULES.md](./CIRCULATION-BUSINESS-RULES.md).

### 26.1 Aturan existing yang **dipertahankan** (sumber: `LoanService`, `Member`, `Setting`)

| Kode | Aturan | Sumber |
|---|---|---|
| BR-01 | Anggota harus `status = active` untuk meminjam | `LoanService::assertCanBorrow` |
| BR-02 | Anggota `is_blocked_by_fine = true` tidak boleh meminjam | idem |
| BR-03 | Anggota dengan denda belum dibayar tidak boleh meminjam | `FineManagementService::hasOutstandingFines` |
| BR-04 | Kuota = `membership_types.max_books`, fallback per `members.type` (Siswa 2, Mahasiswa 3, Dosen 5, Umum 2) | `Member::getMaxBooksAllowed` |
| BR-05 | Durasi = `membership_types.loan_duration_days`, fallback 7/14/30/7 | `Member::getBorrowDuration` |
| BR-06 | Maks perpanjangan = `membership_types.max_renewals`, fallback 1/2/3 | `Member::getMaxRenewals` |
| BR-07 | Durasi perpanjangan = `membership_types.renewal_duration_days`, fallback 7 (Dosen 14) | `Member::getRenewalDuration` |
| BR-08 | Anggota tidak boleh meminjam judul yang sama saat masih aktif | `assertCanBorrow` |
| BR-09 | `pending` **mengikat stok** (sudah dihitung sebagai terpinjam) | `ACTIVE_STATUSES` |
| BR-10 | Denda keterlambatan = `hari terlambat - grace) × fine_per_day`, dibatasi `max_fine_per_book` | `FineCalculatorService` |
| BR-11 | Kerusakan = `fine_damaged` atau `%` dari harga pengganti (setting `fine_damage_mode`) | `FineCalculatorService` |
| BR-12 | Kehilangan = harga pengganti / `fine_lost` | `FineCalculatorService` |
| BR-13 | Buku hilang mengurangi `books.stock` permanen | `LoanService::returnLoan` |
| BR-14 | Pengembalian tidak menunggu pembayaran denda | perilaku existing |
| BR-15 | `overdue` ditandai scheduler (`updateOverdueStatus`) dari `active` yang melewati `due_date` | `BorrowingController` |

### 26.2 Aturan yang **ditambahkan/diperjelas** oleh rancangan

| Kode | Aturan baru | Alasan |
|---|---|---|
| BR-16 | Satu definisi status "terpinjam": `pending, active, overdue, waiting_return` | F-07 |
| BR-17 | Approval peminjaman **wajib** menolak (409) bila stok/kuota berubah sehingga tidak layak | mencegah auto-approve atas data basi |
| BR-18 | Approval perpanjangan **wajib** menolak bila `borrowings.due_date != extension_requests.current_due_date` | F-01 |
| BR-19 | Jumlah perpanjangan dihitung dari `extension_requests` berstatus **approved** saja (staff & mobile sama) | F-03 |
| BR-20 | Perpanjangan langsung oleh staff **ditolak** bila ada pengajuan perpanjangan pending untuk pinjaman itu | mencegah double renewal |
| BR-21 | Pengembalian langsung mengalahkan approval mobile: bila pinjaman sudah `returned`, approval mobile ditolak 409 | F-05/§19.5 |
| BR-22 | Scan pengembalian selalu dalam konteks anggota | F-04 |
| BR-23 | Alasan penolakan disimpan terstruktur (kategori + catatan), tidak menimpa `notes` | F-05, F-06 |
| BR-24 | Transaksi multi-buku bersifat **atomik**: semua tersimpan atau tidak sama sekali | konsistensi |
| BR-25 | `books.stock` tidak boleh lebih kecil dari jumlah pinjaman aktif saat diubah | F-11 |
| BR-26 | Anggota tanpa akun (`user_id = null`) tetap boleh dilayani di meja | sudah berlaku, ditegaskan |
| BR-27 | `overdue` tidak boleh diperpanjang — **ditetapkan D-05(a)** | paritas staff/mobile; **wajib diperiksa berdasarkan `due_date < today`, bukan hanya `status`** (F-25) |

### 26.3 Perhitungan yang dipakai bersama

```
available_stock(book) = max(0, books.stock - count(borrowings
                          where book_id = book.id
                            and status in ('pending','active','overdue','waiting_return')))

sisa_kuota(member)    = max(0, max_books(member) - count(borrowings
                          where member_id = member.id
                            and status in ('pending','active','overdue','waiting_return')))

jatuh_tempo_baru      = due_date + extension_days         (perpanjangan)
estimasi_denda        = max(0, (hari_terlambat - grace)) * fine_per_day,
                        dibatasi max_fine_per_book
```

---

## 27. Status dan State Machine

### 27.1 Status pinjaman (`borrowings.status`)

| Status | Arti | Siapa yang mengubah | Efek stok | Efek mobile |
|---|---|---|---|---|
| `pending` | pengajuan peminjaman (mobile) atau pinjaman menunggu aktivasi | sistem (mobile request), staff (approve/reject) | **mengikat** (dianggap terpinjam) | tampil "menunggu konfirmasi" |
| `active` | buku di tangan anggota | staff saat serah terima | mengikat | tampil aktif |
| `overdue` | melewati `due_date` | scheduler / query `updateOverdueStatus` | mengikat | tampil terlambat + denda |
| `waiting_return` | anggota mengajukan pengembalian, buku belum diterima staff | mobile request / staff reject | mengikat | tampil "menunggu konfirmasi petugas" |
| `returned` | buku sudah diterima kembali | staff (langsung / approve) | **melepas** | riwayat |
| `cancelled` | pengajuan ditolak/dibatalkan sebelum aktif | staff reject | **melepas** | tampil ditolak + alasan |

Diagram:

```mermaid
stateDiagram-v2
    [*] --> pending: mobile request / staff (mode 2 langkah)
    [*] --> active: staff direct (auto_confirm)
    pending --> active: staff approve (revalidasi stok/kuota/denda)
    pending --> cancelled: staff reject (+rejection_reason)
    active --> overdue: scheduler (due_date < today)
    active --> waiting_return: mobile request-return
    overdue --> waiting_return: mobile request-return
    waiting_return --> active: staff reject-return (belum overdue)
    waiting_return --> overdue: staff reject-return (sudah overdue)
    active --> returned: staff return (langsung)
    overdue --> returned: staff return
    waiting_return --> returned: staff approve-return
    returned --> [*]
    cancelled --> [*]
```

Catatan: `waiting_return` **adalah status pinjaman** yang menandakan
"pengajuan pengembalian menunggu". Riwayat pengajuan/persetujuan pengembalian
disimpan terpisah di `return_requests` (§29) supaya status pinjaman dan status
pengajuan tidak tercampur lagi pada data baru.

### 27.2 Status pengajuan perpanjangan (`extension_requests.status`)

| Status | Arti | Efek |
|---|---|---|
| `pending` | menunggu keputusan | tidak mengubah `due_date` |
| `approved` | disetujui (atau perpanjangan langsung oleh staff) | `due_date` diperbarui, dihitung sebagai perpanjangan terpakai |
| `rejected` | ditolak | `due_date` tidak berubah, `rejection_reason` disimpan |

```mermaid
stateDiagram-v2
    [*] --> pending: mobile request
    pending --> approved: staff approve (cek due_date terkini + batas)
    pending --> rejected: staff reject (+reason)
    [*] --> approved: staff direct extension (mode Perpanjangan)
    approved --> [*]
    rejected --> [*]
```

### 27.3 Status pengajuan pengembalian (`return_requests.status`, tabel baru)

| Status | Arti | Efek pada pinjaman |
|---|---|---|
| `pending` | anggota mengajukan pengembalian | `borrowings.status = waiting_return` |
| `approved` | staff menerima buku | `borrowings.status = returned` |
| `rejected` | staff menolak (buku belum diterima) | `borrowings.status = active/overdue` |
| `cancelled` | pengajuan ditarik / digantikan proses langsung | status pinjaman tidak berubah |

```mermaid
stateDiagram-v2
    [*] --> pending: mobile request-return
    pending --> approved: staff approve-return
    pending --> rejected: staff reject-return (+reason)
    pending --> cancelled: staff memproses pengembalian langsung
    approved --> [*]
    rejected --> [*]
    cancelled --> [*]
```

### 27.4 Pemisahan status pengajuan vs status transaksi (aturan tegas)

| Entitas | Status pengajuan | Status transaksi |
|---|---|---|
| Peminjaman | `borrowings.status = pending` (dianggap pengajuan selama `source = mobile`) | `active/overdue/waiting_return/returned/cancelled` |
| Pengembalian | `return_requests.status` | `borrowings.status` |
| Perpanjangan | `extension_requests.status` | `borrowings.due_date` (bukan status) |

Keputusan: `pending` pada `borrowings` **tetap** dipakai sebagai status
pengajuan untuk kompatibilitas mobile dan laporan yang sudah ada. Hal ini
didokumentasikan sebagai pengecualian yang disengaja, bukan pencampuran baru.

---

## 28. API Design

Kontrak lengkap (request/response/error): [CIRCULATION-API-DESIGN.md](./CIRCULATION-API-DESIGN.md).

### 28.1 Prinsip

1. **Gunakan endpoint existing bila aman.** Tidak membuat duplikat.
2. Endpoint baru hanya untuk operasi yang **belum ada**: batch, preview,
   inbox pengajuan terpadu, scan berkonteks.
3. Semua endpoint baru: prefix `/api/circulation`, middleware
   `auth:sanctum` + `staff-only` + `permission:<slug existing>`.
4. Semua mutasi menerima `Idempotency-Key` (header) dan mengembalikan
   `409` bila pengajuan sudah diproses.
5. Semua respons mengikuti `ApiResponse` trait (`success`, `message`, `data`,
   `meta`).

### 28.2 Peta endpoint existing yang dipakai Sirkulasi

| Kebutuhan | Endpoint | Status |
|---|---|---|
| Cari anggota | `GET /members/search` | pakai apa adanya |
| Ringkasan anggota | `GET /members/{id}` + `GET /members/{id}/borrowings` | pakai apa adanya |
| Cari buku | `GET /books?search=` | pakai + perbaiki filter stok |
| Detail buku/scan | `GET /books/{id}`, `POST /books/find-by-qr` | pakai apa adanya |
| Pratinjau pinjam (1 buku) | `GET /borrowings/quote` | tetap ada (kompatibilitas) |
| Pinjam 1 buku | `POST /borrowings` | tetap ada |
| Kembalikan | `POST /borrowings/{id}/return` | tetap ada |
| Approve pinjam | `POST /borrowings/{id}/confirm` | tetap ada |
| Tolak pinjam | `POST /borrowings/{id}/reject` | tetap ada (tambah `reason_code`) |
| Approve/tolak kembali | `POST /borrowings/{id}/confirm-return`, `/reject-return` | tetap ada |
| Perpanjang langsung | `POST /borrowings/{id}/extend` | tetap ada |
| Approve/tolak perpanjangan | `POST /extensions/{id}/approve`, `/reject` | tetap ada, **diperbaiki** |
| Riwayat | `GET /borrowings`, `GET /extensions` | tetap ada, ditambah filter `source` |
| Badge | `GET /confirmations/counts` | tetap ada; ditambah `GET /circulation/counts` |

### 28.3 Endpoint proposed

| # | Method | URL | Tujuan | Permission | Menulis? |
|---|---|---|---|---|---|
| A1 | GET | `/api/circulation/members/{member}/overview` | ringkasan anggota untuk konteks bar (kuota, pinjaman, denda, terlambat, blokir) | `members.view` | tidak |
| A2 | POST | `/api/circulation/loans/preview` | validasi per buku untuk keranjang | `borrowings.view` | tidak |
| A3 | POST | `/api/circulation/loans` | peminjaman multi-buku atomik (staff direct) | `borrowings.create` + `borrowings.approve` (karena langsung `active`) | ya |
| A4 | POST | `/api/circulation/returns/preview` | pratinjau pengembalian + estimasi denda | `borrowings.view` | tidak |
| A5 | POST | `/api/circulation/returns` | pengembalian multi-buku atomik | `borrowings.return` | ya |
| A6 | POST | `/api/circulation/renewals/preview` | pratinjau perpanjangan (jatuh tempo baru, sisa batas) | `borrowings.view` | tidak |
| A7 | POST | `/api/circulation/renewals` | perpanjangan multi-buku atomik | `borrowings.approve` | ya |
| A8 | GET | `/api/circulation/requests` | inbox pengajuan terpadu (jenis, status, q, urut, paginasi) | `confirmations.view` | tidak |
| A9 | GET | `/api/circulation/requests/{type}/{id}` | detail pengajuan + **validasi terkini** | `confirmations.view` | tidak |
| A10 | POST | `/api/circulation/requests/{type}/{id}/approve` | approval seragam (borrow/return/renewal) | sesuai jenis | ya |
| A11 | POST | `/api/circulation/requests/{type}/{id}/reject` | penolakan seragam + kategori alasan | sesuai jenis | ya |
| A12 | POST | `/api/circulation/scan` | scan berkonteks (buku/anggota, mode) | `borrowings.scan` | tidak |
| A13 | GET | `/api/circulation/counts` | angka badge (pending per jenis) | `confirmations.view` | tidak |
| A14 | GET | `/api/circulation/history` | riwayat terpadu lintas jenis + filter `source` | `borrowings.view` | tidak |

`type` ∈ `borrow` | `return` | `renewal`.

### 28.4 Contoh kontrak ringkas

**A2 — `POST /api/circulation/loans/preview`**

```json
// request
{ "member_id": 12, "book_ids": [101, 102, 103] }

// 200
{
  "success": true,
  "data": {
    "member": { "id": 12, "member_id": "M012", "name": "A.md Fauzi",
                "status": "active", "blocked_by_fine": false,
                "outstanding_fines": 0, "max_books": 3,
                "active_loans": 2, "remaining_quota": 1 },
    "items": [
      { "book_id": 101, "title": "Pemrograman Web", "stock": 10,
        "borrowed": 3, "available": 7, "valid": true, "errors": [] },
      { "book_id": 102, "title": "Basis Data", "stock": 3,
        "borrowed": 3, "available": 0, "valid": false,
        "errors": ["Stok buku tidak tersedia."] }
    ],
    "summary": { "total_items": 3, "valid_items": 2, "invalid_items": 1,
                 "quota_after": 1, "duration_days": 7,
                 "borrow_date": "2026-01-05", "due_date": "2026-01-12" },
    "eligible": false
  }
}
```

**A3 — `POST /api/circulation/loans`**

```json
// request (header Idempotency-Key: uuid)
{ "member_id": 12,
  "items": [ { "book_id": 101, "condition_on_loan": "good" } ],
  "notes": "diserahkan di meja" }

// 201
{ "success": true, "message": "2 peminjaman berhasil dibuat",
  "data": { "borrowings": [ { "id": 501, "book_id": 101, "title": "…",
              "due_date": "2026-01-12", "status": "active" } ],
            "receipt": { "processed_by": "Petugas A", "at": "2026-01-05T10:12:00Z" } } }

// 409 (stok berubah)
{ "success": false, "code": "stock_changed",
  "message": "Stok buku berubah sejak pratinjau. Periksa ulang daftar.",
  "data": { "items": [ { "book_id": 101, "errors": ["Stok buku tidak tersedia."] } ] } }
```

### 28.5 Validasi ganda (prinsip)

| Lapisan | Peran |
|---|---|
| Frontend preview (A2/A4/A6) | Menampilkan konsekuensi + menonaktifkan tombol |
| Backend mutasi (A3/A5/A7/A10) | Validasi ulang **di dalam lock**; sumber kebenaran |

Frontend **tidak boleh** menjadi satu-satunya penjaga aturan.

---

## 29. Database Design

Detail + ERD: [CIRCULATION-DATABASE-DESIGN.md](./CIRCULATION-DATABASE-DESIGN.md).

### 29.1 Prinsip

- **Tidak ada tabel eksemplar**, **tidak ada barcode wajib**.
- Perubahan dibuat seminimal mungkin; kolom baru bersifat **nullable** atau
  berdefault agar data lama tetap sah.
- Tidak ada perubahan destruktif pada kolom yang dipakai mobile.

### 29.2 Perubahan yang diusulkan (belum dieksekusi)

| # | Objek | Perubahan | Alasan | Kompatibilitas |
|---|---|---|---|---|
| M1 | `borrowings` | `+ rejection_reason` VARCHAR(500) NULL, `+ rejection_notes` TEXT NULL | alasan tolak pengajuan pinjam tidak lagi menimpa `notes` (F-06) | additive, mobile tidak membaca kolom ini |
| M2 | tabel baru `return_requests` | id, borrowing_id, member_id, requested_at, status(pending/approved/rejected/cancelled), source, book_condition, processed_by, processed_at, rejection_reason, notes, timestamps | riwayat pengajuan/persetujuan/penolakan pengembalian (F-05) | additive |
| M3 | `borrowings` | index `(member_id,status)`, `(book_id,status)` | `LoanService` menanyakan pola ini di setiap validasi | additive |
| M4 | `borrowings.source` | `default('web_staff')` + backfill opsional | hapus `unknown` untuk data baru (F-09) | additive |
| M5 | `borrowings` FK | `member_id`/`book_id` dari `cascade` -> **`restrict`** | riwayat tidak boleh terhapus (F-12) | **DISETUJUI — D-08(a)**; mengubah perilaku hapus |
| M7 | tabel baru `member_qr_tokens` | `token_hash`, `member_id`, `expires_at`, `used_at` | login QR tanpa password (F-15) | **DISETUJUI — D-09(b)**; additive |

Opsional (tidak direkomendasikan sekarang):

| # | Objek | Catatan |
|---|---|---|
| M6 | `transaction_audit_logs.idempotency_key` | + unique `(action, idempotency_key)`; hanya bila idempotensi ingin dijamin DB |
| M8 | `members` FULLTEXT index | hanya bila fuzzy/partial search melampaui kapasitas `LIKE` |
| M9 | `books.barcode` | tidak perlu: ISBN sudah unik dan EAN-13 = ISBN |

### 29.3 Dampak ke data lama

| Perubahan | Dampak |
|---|---|
| `borrowings.rejection_reason` | NULL untuk baris lama; nilai lama tetap di `notes` (tidak dimigrasikan agar tidak menebak) |
| `return_requests` | kosong untuk data lama; riwayat pengembalian lama tetap terbaca dari `borrowings` (`return_date`, `status`) |
| Index baru | waktu pembuatan singkat; tidak mengubah data |
| FK `restrict` | operasi hapus buku/anggota dengan pinjaman akan gagal — perlu pesan UI yang jelas; keputusan bisnis |

### 29.4 ERD ringkas (proposed)

```mermaid
erDiagram
    users ||--o| members : "user_id (arsip)"
    membership_types ||--o{ members : "membership_type_id"
    members ||--o{ borrowings : "member_id"
    books ||--o{ borrowings : "book_id"
    borrowings ||--o{ extension_requests : "borrowing_id"
    borrowings ||--o{ return_requests : "borrowing_id"
    borrowings ||--o{ fine_cases : "borrowing_id"
    members ||--o{ fine_cases : "member_id"
    fine_cases ||--o{ fine_charges : "fine_case_id"
    fine_cases ||--o{ fine_transactions : "fine_case_id"
    users ||--o{ borrowings : "processed_by / received_by"
    borrowings ||--o{ transaction_audit_logs : "subject (polimorfik, tanpa FK)"

    borrowings {
        bigint id PK
        bigint member_id FK
        bigint book_id FK
        date borrow_date
        date due_date
        date return_date
        enum status "pending|active|returned|overdue|waiting_return|cancelled"
        int fine
        enum book_condition "good|fair|poor|damaged|lost"
        string condition_on_loan
        string source "web_staff|mobile|system"
        bigint processed_by FK
        bigint received_by FK
        text notes
        string rejection_reason "BARU"
        timestamps
    }
    return_requests {
        bigint id PK
        bigint borrowing_id FK
        bigint member_id FK
        timestamp requested_at
        enum status "pending|approved|rejected|cancelled"
        string source
        string book_condition
        bigint processed_by FK
        timestamp processed_at
        string rejection_reason
        text notes
        timestamps
    }
    extension_requests {
        bigint id PK
        bigint borrowing_id FK
        bigint member_id FK
        datetime request_date
        date current_due_date
        date requested_due_date
        date new_due_date
        int extension_days
        int requested_days
        text reason
        enum status "pending|approved|rejected"
        bigint processed_by FK
        datetime processed_date
        text rejection_reason
        string source
        timestamps
    }
```

### 29.5 Strategi migrasi (konseptual, tidak dieksekusi)

1. **M1, M3, M4 dulu** (additive, aman, bisa dirilis sendiri).
2. **M2** tabel baru: rilis bersama Phase 4; selama transisi, `requestReturn`
   menulis baris `return_requests` **dan** tetap mengubah status pinjaman.
3. **Backfill ringan** (opsional): untuk `borrowings` berstatus `waiting_return`
   saat migrasi, buat satu `return_requests` sintetis berstatus `pending` dengan
   `requested_at = borrowings.updated_at`. Ditandai jelas sebagai hasil backfill.
4. **M5 disetujui (D-08a)**, tetapi tetap dirilis sebagai migrasi tersendiri
   karena mengubah perilaku hapus: `BookController@destroy` dan
   `MemberController@destroy` harus menangani galat FK (kode 1451) dan
   menawarkan non-aktifkan.
5. **M7 (D-09b)** hanya menyentuh autentikasi QR: wajib dirilis bersamaan dengan
   penonaktifan login QR lama dan pencetakan ulang kartu anggota.
6. Semua migrasi harus dapat di-rollback (`down()` lengkap) dan idempoten
   (`Schema::hasColumn` guard), mengikuti gaya migrasi repo ini.

---

## 30. Permission

### 30.1 Matriks akses Sirkulasi (tanpa slug baru)

| Aksi | Permission | admin | kasir | member_manager | book_manager |
|---|---|---|---|---|---|
| Buka halaman Sirkulasi | `borrowings.view` **atau** `confirmations.view` | ✅ | ✅ | ✅ (lihat saja) | ❌ |
| Cari anggota (`/members/search`) | `members.view` | ✅ | ✅ | ✅ | ✅ |
| Cari buku | publik (`/books`) | ✅ | ✅ | ✅ | ✅ |
| Pratinjau pinjam/kembali/perpanjang | `borrowings.view` | ✅ | ✅ | ✅ | ❌ |
| Simpan peminjaman (staff direct) | `borrowings.create` + `borrowings.approve` | ✅ | ✅ | ❌ | ❌ |
| Proses pengembalian | `borrowings.return` | ✅ | ✅ | ❌ | ❌ |
| Perpanjangan langsung | `borrowings.approve` | ✅ | ✅ | ❌ | ❌ |
| Lihat inbox pengajuan | `confirmations.view` | ✅ | ✅ | ✅ | ❌ |
| Approve/tolak pengajuan pinjam | `borrowings.approve` / `borrowings.reject` | ✅ | ✅ | ❌ | ❌ |
| Approve/tolak pengajuan kembali | `borrowings.return.approve` | ✅ | ✅ | ❌ | ❌ |
| Approve/tolak pengajuan perpanjang | `extensions.approve` / `extensions.reject` | ✅ | ✅ | ❌ | ❌ |
| Scan | `borrowings.scan` | ✅ | ✅ | ❌ | ❌ |
| Riwayat | `borrowings.view` | ✅ | ✅ | ✅ | ❌ |
| Buka detail denda anggota | `members.fines.view` | ✅ | ✅ | ✅ | ❌ |
| Bayar denda | `fines.pay` / `members.fines.pay` | ✅ | ✅ | ❌ | ❌ |
| Persetujuan pendaftaran (dipindah ke Manajemen Member) | `members.approve` / `members.reject` | ✅ | ❌ | ✅ | ❌ |

### 30.2 Aturan implementasi

1. **Backend wajib** memeriksa permission di setiap endpoint (middleware
   `permission:`). Frontend hanya kosmetik.
2. Router guard Sirkulasi memakai aturan "salah satu":
   `meta.permission = 'borrowings.view'` **dan** `meta.anyPermission =
   ['borrowings.view','confirmations.view']` (perlu penyesuaian guard — satu
   perubahan kecil di `router/index.ts` pada fase implementasi).
3. Tombol yang tidak diizinkan **disembunyikan**, bukan sekadar dinonaktifkan.
4. Bila pengguna punya akses lihat tetapi tidak bisa memproses (mis.
   `member_manager`), tombol approve/reject disabled dengan tooltip
   "Butuh izin `borrowings.approve`".
5. Badge pengajuan menghitung **semua** pending (transparan), tetapi daftar
   menandai mana yang tidak bisa diproses pengguna ini.
6. `confirmations.view` tetap dipertahankan untuk badge & endpoint lama.

---

## 31. Audit Log

### 31.1 Struktur existing (dipakai apa adanya)

`transaction_audit_logs`: `actor_type`, `actor_id`, `channel`, `action`,
`subject_type`, `subject_id`, `before` (json), `after` (json), `ip`,
`user_agent`, `notes`, `created_at` — append-only, ditulis oleh `AuditLogger`.

### 31.2 Katalog aksi yang wajib ada

| Action | Kapan | before/after |
|---|---|---|
| `borrowing.created` | staff membuat `pending` | — / snapshot |
| `borrowing.created_confirmed` | staff membuat langsung `active` | — / snapshot |
| `borrowing.requested` | **mobile** mengajukan (belum ada — F-09) | — / snapshot |
| `borrowing.confirmed` | approve pinjam | snapshot / snapshot |
| `borrowing.rejected` | tolak pinjam | snapshot / snapshot + `notes` = alasan |
| `borrowing.returned` | pengembalian (langsung/approve) | snapshot / snapshot |
| `borrowing.extended` | perpanjangan langsung | snapshot / snapshot |
| `borrowing.return_requested` | mobile mengajukan kembali (belum ada — F-10) | snapshot / snapshot |
| `borrowing.return_rejected` | tolak pengembalian (belum ada — F-05) | snapshot / snapshot |
| `renewal.requested` | mobile mengajukan perpanjangan (belum ada) | — / snapshot |
| `renewal.approved` | approve perpanjangan (belum ada — F-02) | snapshot / snapshot |
| `renewal.rejected` | tolak perpanjangan (belum ada) | snapshot / snapshot |
| `membership.approved/rejected` | persetujuan pendaftaran | snapshot / snapshot |
| `fine.issued`, `fine.paid` | denda | snapshot / snapshot |

### 31.3 Isi minimal sebuah entri sirkulasi

- `actor_type` + `actor_id` (staff/member/system)
- `channel` (`web_staff`/`mobile`/`system`)
- `action` (format `domain.verb`)
- `subject` (`Borrowing`, `ExtensionRequest`, `ReturnRequest`, `FineCase`)
- `before`/`after` memuat: `status`, `due_date`, `return_date`,
  `book_condition`, `fine`, `source`
- **tambahan rancangan**: `after.validation` = ringkasan hasil validasi saat
  approve (`available_stock`, `remaining_quota`, `checked_at`) → menjawab F-18
- `notes` untuk alasan manusia; `ip`/`user_agent` dari request

### 31.4 Retensi & akses

- Append-only: tidak ada endpoint update/delete.
- Dibaca lewat `StaffActivityLogController`? **Tidak** — itu log akun staff.
  Rancangan menambahkan pembacaan audit transaksi pada **Riwayat -> tab
  "Jejak"** (permission `activity.view`, admin-only) atau Query DB manual pada
  fase pertama.
- Retensi: minimal 2 tahun; arsip ke tabel terpisah bila volume besar (di luar
  lingkup fase ini).

---

## 32. Security

### 32.1 Risiko & mitigasi

| # | Risiko | Skenario | Mitigasi |
|---|---|---|---|
| S1 | **Double borrowing** (satu salinan dipinjam dua orang) | dua pengajuan bersamaan ketika stok 1 | validasi stok di dalam `DB::transaction` + `lockForUpdate` pada `books`; `pending` mengikat stok; approval wajib revalidasi (BR-17) |
| S2 | **Double return** | staff klik dua kali / dua staff | `returnLoan` menolak status non-aktif; tombol disabled saat proses; `Idempotency-Key` |
| S3 | **Double renewal** | approve perpanjangan + perpanjangan langsung | `current_due_date` vs `due_date` (BR-18), larangan perpanjangan langsung saat ada pending (BR-20), lock pinjaman |
| S4 | **Double approval** | dua staff approve pengajuan yang sama | cek status **di dalam lock** + conditional update `where status='pending'`; kembalikan 409 bila sudah diproses |
| S5 | **Duplicate request** (mobile menekan kirim berkali-kali) | jaringan lambat | backend menolak bila sudah ada `pending` untuk (member,book) atau (borrowing) yang sama; respons idempoten |
| S6 | **Race condition stok** | pinjam & kembali bersamaan | urutan lock tetap (`books` -> `members` -> `borrowings`), hitung ulang di dalam lock |
| S7 | **Stok negatif** | `available_stock` accessor dipakai untuk keputusan | keputusan stok **hanya** dari `LoanService`/`AvailabilityService`; `books.stock` tidak boleh < pinjaman aktif (BR-25) |
| S8 | **Approval atas pengajuan basi** | stok habis/kuota penuh setelah pengajuan | approve memvalidasi ulang; gagal -> 409 + alasan |
| S9 | **Member mismatch** | scan buku anggota lain | scan selalu berkonteks `member_id` (BR-22); backend memvalidasi `borrowings.member_id = member_id` |
| S10 | **Salah pilih buku** | buku mirip judul | tampilkan ISBN + penulis + stok pada hasil; konfirmasi pada ringkasan |
| S11 | **Transaksi tidak valid lolos** | frontend dimanipulasi | semua aturan di backend; frontend hanya preview |
| S12 | **Staff tidak berwenang** | role custom | middleware `permission:` di setiap endpoint; test RBAC |
| S13 | **IDOR** | mengubah `id` di URL | controller memvalidasi kepemilikan/relasi: pengembalian & perpanjangan selalu lewat `member_id` konteks; `MemberController@borrowings` sudah dibatasi `$member` |
| S14 | **Manipulasi status** | mengirim `status` dari klien | endpoint tidak menerima `status` sebagai input; status ditentukan server |
| S15 | **Duplicate payment denda** | approve kembali bersamaan dengan pembayaran | `fine_cases` dibuat di dalam transaksi pengembalian; pembayaran memakai `outstanding_amount` (sudah ada) |
| S16 | **Riwayat terhapus** | hapus buku/anggota | M5 (`restrict`) + larangan hapus buku yang punya pinjaman aktif (F-12) |
| S17 | **Kebocoran password via QR anggota** | kartu difoto | **D-09(b) ditetapkan**: hapus password dari payload QR, ganti **token sekali pakai** (60 detik, disimpan sebagai hash, `member_qr_tokens` = M7); kartu lama harus dicetak ulang (F-15) |
| S18 | **Observability** | transaksi gagal tanpa jejak | audit + `notes` + log aplikasi; setiap 409 menyebut kode alasan yang bisa dicari |

### 32.2 Prinsip otorisasi

1. Setiap endpoint sirkulasi: `auth:sanctum` + `staff-only` + `permission:`.
2. Aktor dicatat eksplisit (`processed_by`, `received_by`, audit `actor_id`) —
   tidak mengandalkan guard implisit.
3. `member_id` **selalu** berasal dari konteks yang dipilih staff, bukan dari
   hasil scan yang tidak tervalidasi.
4. Staff tidak dapat mengubah transaksi `returned`/`cancelled`; koreksi
   dilakukan lewat prosedur baru (di luar lingkup ini) yang menulis audit.

---

## 33. Consistency

### 33.1 Invarian yang harus selalu benar

| # | Invarian | Cara dijaga |
|---|---|---|
| I1 | `count(borrowings aktif per book) <= books.stock` | validasi + lock pada `books` |
| I2 | Satu anggota tidak punya dua pinjaman aktif untuk judul sama | `assertCanBorrow` duplikat |
| I3 | `count(borrowings aktif per member) <= max_books` | validasi kuota |
| I4 | `borrowings.status='returned'` selalu punya `return_date` | `returnLoan` menulis keduanya |
| I5 | `fine_cases` untuk sebuah pinjaman dibuat pada saat pengembalian | transaksi tunggal |
| I6 | Tidak ada `return_requests.pending` untuk pinjaman yang sudah `returned` | approve/reject memeriksa status pinjaman |
| I7 | Tidak ada `extension_requests.pending` ganda per pinjaman | validasi mobile + approval |
| I8 | Setiap mutasi punya audit | `AuditLogger` di semua jalur (termasuk mobile setelah Phase 1) |
| I9 | `source` tidak pernah `unknown` untuk transaksi baru | setiap jalur mengisi `source`; default hanya untuk data lama |

### 33.2 Urutan lock (wajib, untuk mencegah deadlock)

```
1. books           (baris buku yang disentuh, urut id ascending untuk batch)
2. members
3. borrowings
4. extension_requests / return_requests
5. fine_cases (+ charges)
```

Batch multi-buku: lock semua `books` **diurutkan** `id ASC` sebelum lock
`members`, agar dua transaksi berbeda urutan tidak saling menunggu.

### 33.3 Idempotensi

- Client mengirim `Idempotency-Key` (UUID) untuk setiap mutasi batch.
- Tabel/kolom idempotensi: disimpan di `transaction_audit_logs.notes` atau
  kolom `idempotency_key` baru pada audit (rekomendasi: kolom
  `transaction_audit_logs.idempotency_key` VARCHAR(64) NULL + unique parsial
  per kanal) — termasuk dalam M-series bila disetujui.
- Permintaan dengan key sama: kembalikan hasil pertama, bukan memproses ulang.

### 33.4 Perilaku saat gagal sebagian (batch)

| Skenario | Perilaku |
|---|---|
| 1 dari 3 buku gagal pada preview | tombol simpan disabled; baris ditandai |
| 1 dari 3 buku gagal saat simpan (stok berubah) | **rollback seluruh transaksi**; respons 409 memuat baris gagal |
| Notifikasi gagal terkirim | transaksi **tetap** commit (notifikasi di luar transaksi), dicatat di log |

### 33.5 Konsistensi dengan mobile

| Aspek | Aturan |
|---|---|
| Kontrak endpoint mobile | tidak berubah pada Phase 1–4 |
| Aturan yang dipakai mobile setelah Phase 1 | `LoanService` (satu sumber) |
| Status yang dilihat mobile | tetap `pending`, `waiting_return`, `extension_requests.status` |
| Bila staff memproses lebih dulu | mobile melihat status berubah; approve mobile berikutnya ditolak 409 |

---

## 34. User Flow

Flow lengkap dengan jalur gagal: [CIRCULATION-USER-FLOWS.md](./CIRCULATION-USER-FLOWS.md).

### 34.1 Ringkasan flow target

| Kode | Flow | Aktor | Hasil |
|---|---|---|---|
| UF-01 | Pelayanan pinjam di meja | staff | `borrowings active` (1..n) |
| UF-02 | Pelayanan kembali di meja | staff | `returned` + denda |
| UF-03 | Pelayanan perpanjang di meja | staff | `due_date` baru |
| UF-04 | Konfirmasi pengajuan pinjam | staff | `active` atau `cancelled` |
| UF-05 | Konfirmasi pengajuan kembali | staff | `returned` atau kembali aktif |
| UF-06 | Konfirmasi pengajuan perpanjang | staff | `due_date` baru atau `rejected` |
| UF-07 | Anggota mengajukan dari mobile | member | `pending`/`waiting_return`/`pending` |
| UF-08 | Staff menelusuri riwayat | staff | daftar terfilter |
| UF-09 | Staff menangani konflik (stok berubah) | staff | pesan 409 + tindakan ulang |
| UF-10 | Staff melayani anggota tanpa akun | staff | transaksi normal |

### 34.2 Titik keputusan penting

1. **Tidak ada anggota terpilih** -> mode transaksi tidak bisa dipakai.
2. **Anggota tidak aktif / diblokir** -> tombol simpan disabled + alasan.
3. **Stok 0** -> baris invalid, simpan disabled.
4. **Kuota habis** -> simpan disabled, pesan sisa kuota.
5. **Pengajuan sudah diproses staf lain** -> 409 + daftar di-refresh.
6. **Perpanjangan sudah dilakukan** -> 409 "jatuh tempo sudah berubah".

---

## 35. Mermaid Diagrams

Semua diagram menggambarkan perilaku yang benar-benar ada (existing) atau
rancangan target yang eksplisit ditandai.

### 35.1 Existing Architecture

```mermaid
flowchart LR
    subgraph WS["Web Staff (Vue)"]
        TV["TransactionsView"]
        CV["ConfirmationsView"]
        FV["FinesView"]
        MV["MembersView"]
    end
    subgraph API["Laravel API"]
        BC["BorrowingController"]
        CC["ConfirmationController"]
        EC["ExtensionRequestController"]
        LS["LoanService"]
        FM["FineManagementService"]
        AL["AuditLogger"]
    end
    subgraph MOB["Mobile (Kotlin)"]
        MB["Mobile/BorrowingController<br/>(aturan sendiri)"]
    end
    DB[("MySQL<br/>borrowings · extension_requests<br/>fine_* · audit_logs")]

    TV -->|POST /borrowings, /return, /extend| BC
    CV -->|confirm, reject, approve| BC
    CV -->|approve/reject| EC
    FV --> BC
    MV --> BC
    BC --> LS
    BC --> FM
    LS --> AL
    EC -.->|tanpa LoanService<br/>tanpa audit| DB
    MB -.->|duplikasi aturan<br/>tanpa lock/audit| DB
    LS --> DB
    FM --> DB
```

### 35.2 Proposed Hybrid Library Architecture

```mermaid
flowchart TB
    subgraph CLIENT["Kanal"]
        WS["Web Staff: Sirkulasi"]
        MB["Mobile: pengajuan"]
    end
    subgraph API["API Layer"]
        CTRL["CirculationController<br/>(thin)"]
        LEG["Legacy endpoints<br/>(tetap hidup)"]
    end
    subgraph DOMAIN["Domain Services"]
        CS["CirculationService<br/>batch · idempotency · orkestrasi"]
        LS["LoanService<br/>pinjam/kembali/perpanjang"]
        APS["ApprovalService<br/>approve/reject + validasi ulang"]
        AVS["AvailabilityService<br/>satu definisi stok"]
    end
    subgraph SUPPORT["Support"]
        FM["FineManagementService"]
        AL["AuditLogger"]
        NP["NotificationPublisher"]
    end
    DB[("MySQL")]

    WS --> CTRL
    WS --> LEG
    MB -->|kontrak tetap| LEG
    LEG --> LS
    CTRL --> CS
    CS --> LS
    CS --> APS
    CS --> AVS
    LS --> AVS
    LS --> FM
    LS --> AL
    APS --> LS
    APS --> AL
    LS --> NP
    FM --> DB
    AL --> DB
    LS --> DB
```

### 35.3 Unified Circulation Workspace

```mermaid
flowchart TB
    S["SIRKULASI"]
    S --> H["Header + badge pengajuan"]
    S --> T["Mode selector"]
    T --> P["Peminjaman"]
    T --> R["Pengembalian"]
    T --> X["Perpanjangan"]
    T --> Q["Pengajuan (badge)"]
    T --> Y["Riwayat"]
    P --> MC["MemberContextBar (wajib)"]
    R --> MC
    X --> MC
    MC --> BS["BookSearch + ScanCapture"]
    MC --> AL2["Daftar pinjaman aktif anggota"]
    BS --> BK["TransactionBasket"]
    AL2 --> SEL["Pilih buku + kondisi"]
    BK --> VS["ValidationSummary"]
    SEL --> VS
    VS --> CD["ConfirmDialog"]
    CD --> RC["Receipt (cetak)"]
    Q --> RL["Request list (master)"]
    RL --> RD["Request detail + validasi terkini"]
    RD --> AP["Approve / Reject"]
    Y --> HT["Filter + DataTable riwayat"]
```

### 35.4 Staff Borrowing Flow

```mermaid
flowchart TD
    A["Buka Sirkulasi"] --> B["Mode Peminjaman"]
    B --> C["Cari anggota (nama/nomor/NIK)"]
    C --> D{"Ditemukan?"}
    D -- tidak --> C
    D -- ya --> E["Pilih anggota"]
    E --> F["Muat ringkasan + kelayakan"]
    F --> G{"Layak?"}
    G -- tidak --> G1["Tampilkan alasan<br/>(blokir denda/kuota/status)"]
    G1 --> C
    G -- ya --> H["Cari / scan buku"]
    H --> I["Tambah ke keranjang"]
    I --> J["Preview validasi per buku"]
    J --> K{"Semua valid?"}
    K -- tidak --> K1["Baris invalid ditandai<br/>simpan disabled"]
    K1 --> H
    K -- ya --> L["Ringkasan: anggota, buku, jatuh tempo"]
    L --> M["ConfirmDialog"]
    M --> N["POST /circulation/loans"]
    N --> O{"Atomik berhasil?"}
    O -- tidak 409 --> P["Rollback + pesan stok berubah"]
    P --> J
    O -- ya --> Q["Receipt + audit + notifikasi"]
```

### 35.5 Staff Return Flow

```mermaid
flowchart TD
    A["Mode Pengembalian"] --> B["Cari + pilih anggota"]
    B --> C["GET /members/{id}/borrowings<br/>(active,overdue,waiting_return)"]
    C --> D["Pilih buku (checkbox) atau scan"]
    D --> E{"Scan cocok dengan<br/>pinjaman anggota ini?"}
    E -- tidak --> E1["Tolak: bukan pinjaman anggota"]
    E1 --> D
    E -- ya --> F["Set kondisi per buku"]
    F --> G["Preview denda (terlambat/rusak/hilang)"]
    G --> H["Ringkasan + catatan<br/>'tidak menunggu pembayaran'"]
    H --> I["Konfirmasi"]
    I --> J["POST /circulation/returns"]
    J --> K{"Status masih aktif?"}
    K -- tidak --> K1["409 sudah diproses"]
    K1 --> C
    K -- ya --> L["returned + fine_cases + stok lepas<br/>+ audit + notifikasi"]
    L --> M["Receipt + tautan Bayar Denda"]
```

### 35.6 Staff Renewal Flow

```mermaid
flowchart TD
    A["Mode Perpanjangan"] --> B["Pilih anggota"]
    B --> C["Daftar pinjaman aktif + riwayat perpanjangan"]
    C --> D["Pilih buku"]
    D --> E{"Layak?"}
    E -- "ada pending pengajuan" --> E1["Arahkan ke mode Pengajuan"]
    E -- "batas tercapai" --> E2["Tampilkan jumlah/batas"]
    E -- "overdue (BR-27)" --> E3["Tolak / butuh pengecualian"]
    E -- ya --> F["Isi durasi (default tipe anggota) + alasan"]
    F --> G["Preview: due_date lama -> baru"]
    G --> H["Konfirmasi"]
    H --> I["POST /circulation/renewals"]
    I --> J{"due_date berubah?"}
    J -- ya --> J1["409 jatuh tempo berubah"]
    J1 --> C
    J -- tidak --> K["due_date += days<br/>+ extension_requests approved<br/>+ audit + notifikasi"]
    K --> L["Receipt"]
```

### 35.7 Mobile Borrow Approval Flow

```mermaid
flowchart TD
    A["Anggota: scan/klik buku di mobile"] --> B["POST /mobile/borrowings/request"]
    B --> C["LoanService: buat/validasi<br/>status pending, source mobile, audit"]
    C --> D["Muncul di Sirkulasi > Pengajuan<br/>+ badge"]
    D --> E["Staff buka detail"]
    E --> F["GET /circulation/requests/borrow/{id}<br/>validasi terkini"]
    F --> G{"Layak sekarang?"}
    G -- tidak --> H["Approve ditolak (409)<br/>+ alasan stok/kuota/denda"]
    H --> I["Staff: Tolak + kategori alasan"]
    G -- ya --> J["Approve (+ kondisi buku)"]
    J --> K["pending -> active<br/>processed_by, condition_on_loan"]
    K --> L["Audit borrowing.confirmed + notifikasi"]
    L --> M["Daftar refresh; item hilang dari antrean"]
```

### 35.8 Mobile Return Approval Flow

```mermaid
flowchart TD
    A["Anggota: ajukan kembali"] --> B["POST /mobile/borrowings/{id}/request-return"]
    B --> C["return_requests pending<br/>borrowings.status = waiting_return<br/>+ audit (target)"]
    C --> D["Sirkulasi > Pengajuan (filter Pengembalian)"]
    D --> E["Staff buka detail + cek kondisi fisik buku"]
    E --> F{"Pinjaman masih waiting_return?"}
    F -- "sudah returned" --> F1["409: sudah diproses (BR-21)"]
    F -- "direject staff lain" --> F2["409: sudah diproses"]
    F -- ya --> G{"Buku diterima?"}
    G -- tidak --> H["Reject + alasan<br/>status kembali active/overdue"]
    G -- ya --> I["Approve (+ kondisi)"]
    I --> J["returnLoan: returned + denda + audit"]
    J --> K["return_requests approved<br/>+ notifikasi"]
```

### 35.9 Mobile Renewal Approval Flow

```mermaid
flowchart TD
    A["Anggota ajukan perpanjangan"] --> B["extension_requests pending<br/>current_due_date = due_date saat itu"]
    B --> C["Sirkulasi > Pengajuan (filter Perpanjangan)"]
    C --> D["Detail + validasi terkini"]
    D --> E{"due_date pinjaman ==<br/>current_due_date pengajuan?"}
    E -- tidak --> E1["409 jatuh tempo berubah<br/>arahkan staff perpanjang manual"]
    E -- ya --> F{"Pinjaman active/overdue<br/>dan batas belum tercapai?"}
    F -- tidak --> F1["Approve ditolak + alasan"]
    F -- ya --> G["Approve"]
    G --> H["due_date += extension_days<br/>status approved + processed_by"]
    H --> I["Audit renewal.approved + notifikasi"]
```

### 35.10 Member Search Flow

```mermaid
flowchart TD
    A["Fokus kotak cari anggota"] --> B{"Panjang >= 2?"}
    B -- tidak --> B1["Tampilkan 'baru saja dilayani'"]
    B -- ya --> C["Debounce 300ms"]
    C --> D["GET /members/search?q=&limit=15"]
    D --> E{"Ada hasil?"}
    E -- tidak --> E1["Empty state + saran cek NIK/nomor"]
    E -- error --> E2["Banner + coba lagi"]
    E -- ya --> F["Ranking: exact member_id,<br/>exact NIK, prefix nama, substring"]
    F --> G["Tampilkan nama · nomor · NIK · status · kuota · denda"]
    G --> H{"Pilih (klik/Enter)"}
    H --> I["MemberContextBar terisi"]
    I --> J["Muat overview + pinjaman aktif"]
```

### 35.11 Book Search and Scanner Flow

```mermaid
flowchart TD
    A["Input scan/cari buku"] --> B{"Payload?"}
    B -- "JSON type=book" --> C["Ambil id buku"]
    B -- "10/13 digit" --> D["Cari ISBN exact"]
    B -- "teks" --> E["GET /books?search="]
    C --> F{"Ditemukan?"}
    D --> F
    E --> F
    F -- tidak --> G["Error: kode tidak dikenali<br/>tetap di input"]
    F -- ya --> H["Hitung ketersediaan<br/>(definisi tunggal)"]
    H --> I{"Sudah ada di keranjang?"}
    I -- ya --> J["Info: sudah ada, qty tidak ditambah"]
    I -- tidak --> K{"Stok > 0?"}
    K -- tidak --> L["Tambah baris status TIDAK TERSEDIA"]
    K -- ya --> M["Tambah baris VALID"]
    L --> N["Simpan disabled sampai semua valid"]
    M --> N
```

### 35.12 Transaction State Machine

Lihat [§27.1](#271-status-pinjaman-borrowingsstatus). Status: `pending`,
`active`, `overdue`, `waiting_return`, `returned`, `cancelled`.

### 35.13 Approval State Machine

Lihat [§27.2](#272-status-pengajuan-perpanjangan-extension_requestsstatus) dan
[§27.3](#273-status-pengajuan-pengembalian-return_requestsstatus-tabel-baru).

### 35.14 Database ERD Existing

```mermaid
erDiagram
    members ||--o{ borrowings : "member_id (CASCADE)"
    books ||--o{ borrowings : "book_id (CASCADE)"
    borrowings ||--o{ extension_requests : "borrowing_id (CASCADE)"
    members ||--o{ extension_requests : "member_id (CASCADE)"
    borrowings ||--o{ fine_cases : "borrowing_id (NULL ON DELETE)"
    members ||--o{ fine_cases : "member_id (CASCADE)"
    fine_cases ||--o{ fine_charges : "fine_case_id"
    fine_cases ||--o{ fine_transactions : "fine_case_id"
    users ||--o{ members : "user_id (CASCADE)"

    borrowings {
        bigint id PK
        bigint member_id FK
        bigint book_id FK
        date borrow_date
        date due_date
        date return_date
        enum status
        int fine
        enum book_condition
        string condition_on_loan
        string source
        bigint processed_by
        bigint received_by
        text notes
    }
    extension_requests {
        bigint id PK
        bigint borrowing_id FK
        bigint member_id FK
        datetime request_date
        date current_due_date
        date requested_due_date
        date new_due_date
        int extension_days
        int requested_days
        text reason
        enum status
        bigint processed_by
        datetime processed_date
        text rejection_reason
        string source
    }
```

Catatan: tidak ada `loan_items`, tidak ada `returns`, tidak ada `book_copies`.

### 35.15 Database ERD Proposed

Lihat [§29.4](#294-erd-ringkas-proposed). Tambahan: `return_requests` dan
kolom `borrowings.rejection_reason`.

### 35.16 RBAC Flow

```mermaid
flowchart TD
    A["Request /api/circulation/*"] --> B["auth:sanctum"]
    B -->|401| B1["Tidak terautentikasi"]
    B --> C["staff-only: User? status active? punya role?"]
    C -->|403| C1["Bukan staf / non-aktif / tanpa role"]
    C --> D["must_change_password?"]
    D -->|ya| D1["403 must_change_password"]
    D --> E["permission:slug"]
    E -->|"super admin"| F["Lanjut"]
    E -->|"punya slug"| F
    E -->|"tidak punya"| G["403 izin tidak cukup"]
    F --> H["Controller: validasi konteks<br/>(member_id, kepemilikan pinjaman)"]
    H --> I["Service: transaksi + lock + audit"]
```

### 35.17 Transaction Consistency Flow

```mermaid
sequenceDiagram
    participant S1 as Staff A (meja)
    participant S2 as Staff B (pengajuan)
    participant API as CirculationService
    participant DB as MySQL

    S1->>API: POST /circulation/loans (book 101)
    S2->>API: POST /requests/borrow/77/approve (book 101)
    API->>DB: BEGIN
    API->>DB: SELECT book 101 FOR UPDATE
    Note over API,DB: Staff A mendapat lock lebih dulu
    API->>DB: hitung pinjaman aktif = stok-1
    API->>DB: INSERT borrowing (active)
    API->>DB: UPDATE audit
    API->>DB: COMMIT
    S1-->>S1: 201 created
    API->>DB: BEGIN (Staff B)
    API->>DB: SELECT book 101 FOR UPDATE
    API->>DB: revalidasi: stok habis
    API->>DB: ROLLBACK
    API-->>S2: 409 stock_changed
    Note over S2: Antrean di-refresh, staff memutuskan tolak
```

### 35.18 Unified Circulation Sitemap

```mermaid
flowchart LR
    L["/login"] --> D["/dashboard"]
    D --> S["/circulation"]
    S --> S1["?tab=borrow"]
    S --> S2["?tab=return"]
    S --> S3["?tab=renew"]
    S --> S4["?tab=requests"]
    S --> S5["?tab=history"]
    D --> M["/members"]
    M -->|"Layani di meja"| S1
    M --> MA["tab Pengajuan pendaftaran<br/>(pindahan dari Konfirmasi)"]
    S --> F["/fines?member=id"]
    D --> B["/books"]
    OLD1["/confirmations<br/>(redirect)"] -.-> S4
    OLD2["/transactions<br/>(redirect)"] -.-> S
    D --> R["/reports"]
    D --> RV["/reviews"]
    D --> N["/notifications"]
    D --> ST["/settings"]
```

### 35.19 Sitemap existing (untuk perbandingan)

```mermaid
flowchart LR
    D["/dashboard"] --> B["/books"]
    D --> MM["/members"]
    D --> T["/transactions"]
    D --> C["/confirmations"]
    D --> F["/fines"]
    D --> R["/reports"]
    D --> RV["/reviews"]
    D --> N["/notifications"]
    D --> SM["/staff-management"]
    D --> RO["/roles"]
    D --> SE["/settings"]
    D --> ML["/media-library"]
    D --> CA["/categories"]
    D --> U["/users"]
```

---

## 36. Testing Plan (ringkasan)

Skenario lengkap: [CIRCULATION-TESTING-PLAN.md](./CIRCULATION-TESTING-PLAN.md).

### 36.1 Matriks cakupan

| Kelompok | Jumlah skenario | Prioritas |
|---|---|---|
| Member search | 8 | T |
| Staff borrowing | 10 | K |
| Staff return | 8 | K |
| Staff renewal | 6 | K |
| Mobile approval | 10 | K |
| UI/UX & state | 9 | S |
| Regression & RBAC | 6 | T |
| **Total** | **68** | |

### 36.2 Contoh format (dipakai di dokumen pendukung)

| Field | Isi |
|---|---|
| ID | TC-BOR-05 |
| Skenario | Quantity melebihi stok |
| Preconditions | Anggota aktif kuota 3; buku stok 2, terpinjam 2 |
| Steps | pilih anggota -> cari buku -> tambah ke keranjang -> periksa ringkasan -> tekan simpan |
| Expected | baris status "Tidak tersedia"; tombol simpan disabled; tidak ada `borrowings` baru |

### 36.3 Yang harus diuji khusus karena bug existing

| Bug | Test wajib |
|---|---|
| F-01 | approve perpanjangan setelah due_date berubah -> 409, due_date tidak mundur |
| F-02 | dua approve bersamaan (parallel) -> hanya satu berhasil |
| F-03 | approve ke-(max+1) -> ditolak |
| F-04 | scan buku yang dipinjam anggota lain -> ditolak |
| F-05 | tolak pengembalian -> `notes` asli tidak hilang |
| F-07 | buku `waiting_return` -> tidak bisa dipinjam orang lain |
| F-08 | dua request mobile bersamaan pada stok 1 -> satu `pending` |
| F-12 | hapus buku dengan pinjaman -> ditolak (setelah M5) |
| F-15 | QR anggota tidak lagi memuat password (setelah perbaikan) |

---

## 37. Implementation Roadmap

Rincian per phase (scope, file, risiko, acceptance, kompleksitas):
[CIRCULATION-IMPLEMENTATION-ROADMAP.md](./CIRCULATION-IMPLEMENTATION-ROADMAP.md).

**Tiket siap kerja untuk Phase 1** (8 tiket + 10 kendala pre-flight G-01…G-10):
[PHASE-1-IMPLEMENTATION-TICKETS.md](./PHASE-1-IMPLEMENTATION-TICKETS.md).

### 37.1 Ringkasan phase & dependency

```mermaid
flowchart LR
    P0["Phase 0<br/>Audit & final design"] --> P1["Phase 1<br/>Circulation foundation"]
    P1 --> P2["Phase 2<br/>Workspace Sirkulasi"]
    P2 --> P3["Phase 3<br/>Staff direct transactions"]
    P3 --> P4["Phase 4<br/>Mobile request integration"]
    P4 --> P5["Phase 5<br/>Consolidation (Konfirmasi)"]
    P5 --> P6["Phase 6<br/>Validation & release"]
    P1 -.->|"paralel mungkin"| P3
```

| Phase | Tujuan | Kompleksitas | Risiko utama |
|---|---|---|---|
| 0 | Audit + finalisasi rancangan + keputusan bisnis | Rendah | keputusan menumpuk |
| 1 | Satu sumber aturan: mobile lewat `LoanService`, `AvailabilityService`, audit lengkap, perbaikan approve perpanjangan | Tinggi | regresi mobile |
| 2 | Halaman Sirkulasi (kerangka + pencarian anggota + keranjang) | Tinggi | ruang lingkup UI melebar |
| 3 | Transaksi staff: pinjam, kembali, perpanjang (batch + preview) | Tinggi | atomisitas batch |
| 4 | Integrasi pengajuan mobile ke Sirkulasi + `return_requests` | Tinggi | migrasi + data lama |
| 5 | Konsolidasi Konfirmasi (redirect, sidebar, badge) | Sedang | bookmark/link |
| 6 | Validasi, regresi, RBAC, UAT | Sedang | waktu UAT |

### 37.2 Dependency teknis

1. **Phase 1 sebelum Phase 4**: approval harus memakai `ApprovalService` sebelum
   inbox terpadu dibangun.
2. **`AvailabilityService` sebelum Phase 3**: pratinjau batch butuh satu definisi
   stok.
3. **M1/M3/M4 sebelum Phase 3**: validasi batch butuh index dan kolom alasan.
4. **M2 sebelum Phase 4**: riwayat keputusan pengembalian.
5. **Phase 5 setelah Phase 4 stabil** minimal 1 siklus rilis.

### 37.3 File existing yang akan tersentuh (daftar awal)

| Lapisan | File |
|---|---|
| Backend | `routes/api.php`, `app/Http/Controllers/Api/BorrowingController.php`, `ExtensionRequestController.php`, `ConfirmationController.php`, `Mobile/BorrowingController.php`, `app/Services/Circulation/LoanService.php`, baru: `Circulation/{CirculationService,ApprovalService,AvailabilityService}.php`, `app/Http/Controllers/Api/CirculationController.php`, `app/Models/ReturnRequest.php` |
| Frontend | `src/router/index.ts`, `src/components/layout/TheSidebar.vue`, baru: `src/views/CirculationView.vue` + komponen `src/components/circulation/*`, `src/services/circulationService.ts`; ubah: `DashboardView.vue`, `MembersView.vue`, `stores/badge.ts`, `types/index.ts` |
| Database | migrasi baru: `add_rejection_reason_to_borrowings`, `create_return_requests_table`, `add_status_composite_indexes_to_circulation_tables` |
| Test | baru: `tests/Feature/CirculationWorkspaceTest.php`, `tests/Feature/ApprovalServiceTest.php`, `tests/Feature/ReturnRequestTest.php` |

---

## 38. Acceptance Criteria

### 38.1 Acceptance criteria rancangan (dokumen ini)

- [x] Audit frontend Web Staff selesai
- [x] Audit backend selesai
- [x] Audit database selesai
- [x] Audit mobile selesai
- [x] Audit Hybrid Library Service existing selesai
- [x] Existing flow terdokumentasi
- [x] Gap analysis tersedia
- [x] Rancangan baru dibuat dari hasil analisis
- [x] Sirkulasi menjadi pusat transaksi staff
- [x] Peminjaman, pengembalian, perpanjangan staff berada di Sirkulasi
- [x] Pengajuan mobile (pinjam, kembali, perpanjang) berada di Sirkulasi
- [x] Halaman Konfirmasi terpisah dievaluasi untuk konsolidasi
- [x] Member search & selection dirancang
- [x] Book search & scanner strategy dirancang
- [x] Validasi pinjam/kembali/perpanjang/approval dirancang
- [x] Status transaksi dianalisis + state machine
- [x] Business logic konsisten dirancang
- [x] Sistem stok dipertahankan, tanpa eksemplar
- [x] RBAC dirancang (tanpa slug baru)
- [x] API dirancang (existing vs proposed)
- [x] Database changes dianalisis (belum dieksekusi)
- [x] User flow, diagram Mermaid, testing plan, roadmap dirancang
- [x] Risiko & business decisions terdokumentasi

### 38.2 Acceptance criteria implementasi (untuk phase berikutnya)

| ID | Kriteria | Bukti |
|---|---|---|
| AC-01 | Staff dapat melayani pinjam tanpa membuka aplikasi mobile | transaksi `source=web_staff` terbentuk |
| AC-02 | Satu aksi dapat meminjamkan 2+ buku secara atomik | test batch: sukses semua atau tidak sama sekali |
| AC-03 | Staff dapat mengembalikan 1 dari 3 buku (parsial) | hanya 1 baris `returned` |
| AC-04 | Staff dapat memperpanjang tanpa pengajuan anggota | `extension_requests` approved + `due_date` naik |
| AC-05 | Pengajuan mobile tampil di Sirkulasi dengan badge | daftar + hitungan sesuai DB |
| AC-06 | Approve ditolak 409 bila stok/kuota berubah | test stale approval |
| AC-07 | Approve perpanjangan tidak pernah memundurkan `due_date` | test F-01 |
| AC-08 | Tidak ada double return/renewal/approval | test paralel |
| AC-09 | Scan pengembalian selalu berkonteks anggota | test F-04 |
| AC-10 | Stok tidak pernah negatif & satu definisi ketersediaan | test invariant I1 |
| AC-11 | Alasan penolakan tersimpan terstruktur (tidak menimpa `notes`) | test F-05/F-06 |
| AC-12 | Setiap mutasi menulis audit dengan `channel` benar | test audit |
| AC-13 | `/confirmations` tidak lagi di sidebar; redirect berfungsi | test navigasi manual |
| AC-14 | Permission backend menolak aksi tanpa slug | test RBAC |
| AC-15 | Mobile tetap berfungsi (request/return/extend) | regresi mobile |
| AC-16 | Tidak ada permission slug baru (tetap 60) | test `test_no_new_permission_slugs_were_introduced` |
| AC-17 | Semua 68 skenario testing plan lulus | laporan QA |

---

## 39. Risks

| # | Risiko | Dampak | Kemungkinan | Mitigasi |
|---|---|---|---|---|
| R1 | Perubahan service memutus alur mobile | T | S | Phase 1 mempertahankan kontrak & respons; test regresi mobile; rilis bertahap |
| R2 | Migrasi `return_requests` pada data besar | S | R | additive + index; tanpa backfill wajib |
| R3 | Batch transaksi memperlambat meja | S | S | batasi maksimum item per aksi (rekomendasi 10); preview di-cache per anggota |
| R4 | Staff bingung dengan 5 mode | S | S | label jelas, badge, onboarding singkat, "mode terakhir" diingat |
| R5 | `restrict` FK mengubah perilaku hapus buku | T | S | komunikasi + pesan UI; keputusan D-08 |
| R6 | Badge menampilkan angka yang tidak bisa diproses role tertentu | R | T | tandai item, tooltip izin |
| R7 | Duplikasi UI: Transaksi & Konfirmasi masih ada saat transisi | R | T | sembunyikan dari sidebar pada fase 5, redirect |
| R8 | Pengajuan lama (`waiting_return`) tanpa `return_requests` | R | T | backfill opsional + fallback baca status pinjaman |
| R9 | Beban query bertambah (overview per anggota) | S | S | endpoint agregat + index komposit |
| R10 | UAT tidak realistis (data uji sedikit) | S | S | seed data dengan stok 1, denda, dan antrean pengajuan |
| R11 | Scope creep ke sistem eksemplar/barcode | T | S | batasan tertulis di dokumen ini |
| R12 | Password di QR anggota tetap beredar | T | T | D-09 + regenerasi kartu |
| R13 | Implementasi D-05 hanya memeriksa `status`, sehingga buku terlambat tetap bisa diperpanjang (F-25) | T | T | periksa berbasis tanggal + test `due_date < today` |

---

## 40. Business Decisions Required

Keputusan yang **tidak** bisa diambil dari kode dan harus diputuskan pemilik
produk. Rekomendasi teknis disertakan, tetapi keputusan tetap milik manusia.

| ID | Pertanyaan | Opsi | Rekomendasi | Dampak bila salah |
|---|---|---|---|---|
| **D-01** | Apakah persetujuan **pendaftaran anggota** ikut pindah ke Sirkulasi atau ke Manajemen Member? | (a) Sirkulasi sub-tab ke-4 (b) Manajemen Member tab "Pengajuan" | **(b)**, dengan sub-tab sementara saat transisi | Alur kerja petugas pendaftaran berubah |
| **D-02** | Apakah staff boleh meminjamkan buku kepada anggota **tanpa akun aplikasi**? | (a) boleh (b) tidak | **(a)** — sudah berjalan teknis, dukung walk-in | Kebijakan perpustakaan |
| **D-03** | Maksimum buku per satu aksi peminjaman di meja | (a) 1 (b) 5 (c) 10 (d) tanpa batas | **(c) 10** (batas UI + server) | Beban transaksi & salah input |
| **D-04** | Apakah perlu scan **kamera** di web staff, atau cukup barcode scanner HID? | (a) HID saja (b) HID + kamera | **(a)** untuk Phase 2–3; evaluasi (b) setelahnya | Dependency baru, bundle, izin browser |
| **D-05** | Apakah buku **terlambat** boleh diperpanjang? | (a) tidak (b) ya tanpa syarat (c) ya bila denda lunas | **(a)** — samakan staff & mobile | Perbedaan aturan staff vs mobile |
| **D-06** | Bolehkah satu anggota meminjam **2 salinan judul yang sama**? | (a) tidak (b) ya, sampai kuota | **(a)** — sesuai `assertCanBorrow` sekarang | Perlu kolom qty + ubah aturan duplikat |
| **D-07** | Apakah denda belum dibayar **memblokir perpanjangan**? | (a) ya (b) tidak | **(b)** pertahankan existing; blokir hanya peminjaman baru | Kebijakan penagihan |
| **D-08** | Apakah riwayat harus dilindungi dari penghapusan buku/anggota (`restrict`)? | (a) ya (b) tidak | **(a)** | Operasi hapus bisa gagal, perlu prosedur arsip |
| **D-09** | Bagaimana login QR anggota tanpa menyimpan password di QR? | (a) hapus fitur (b) token sekali pakai (c) OTP saat scan | **(b) token sekali pakai** | Risiko pengambilalihan akun (F-15) |
| **D-10** | Siapa yang boleh melihat **jejak audit** transaksi? | (a) admin saja (b) semua staff | **(a)** (`activity.view`) | Privasi & akuntabilitas |
| **D-11** | Apakah approval dapat membatalkan keputusan staff lain (re-approve)? | (a) tidak (b) ya dengan audit | **(a)** | Sengketa keputusan |
| **D-12** | Retensi `transaction_audit_logs` | (a) 1 tahun (b) 2 tahun (c) permanen | **(b) 2 tahun** lalu arsip | Kepatuhan & ukuran DB |
| **D-13** | Apakah buku `lost` perlu status pinjaman khusus (`lost`) selain pengurangan stok? | (a) tidak (b) ya | **(b) dipertimbangkan**, karena laporan kehilangan saat ini hanya terlihat dari `book_condition` | Akurasi laporan koleksi |
| **D-14** | Apakah staf boleh mengoreksi transaksi yang sudah selesai (mis. salah kondisi buku)? | (a) tidak (b) ya dengan prosedur audit | **(b)** prosedur terpisah, bukan edit bebas | Integritas riwayat |

### 40.1 Keputusan yang sudah ditetapkan (2026-11-22)

Enam keputusan telah diambil pemilik produk. Catatan lengkap beserta konsekuensi
teknis per keputusan: [DECISIONS.md](./DECISIONS.md).

| ID | Keputusan final | Efek langsung pada rancangan |
|---|---|---|
| **D-01** | **(b) persetujuan pendaftaran di Manajemen Member** | Sirkulasi tetap 5 mode transaksi; tab "Pengajuan" di `/members`; tombol pakai `members.approve`/`members.reject` |
| **D-03** | **(c) maksimum 10 buku per aksi** | `MAX_BATCH_ITEMS = 10` di UI + server; `422 batch_limit_exceeded` |
| **D-05** | **(a) buku terlambat tidak boleh diperpanjang** | `extendLoan` dipersempit ke `active`; BR-27 menjadi aturan tetap; baris overdue disabled + `409 loan_overdue` |
| **D-06** | **(a) tidak boleh 2 salinan judul sama** | BR-08 tetap; keranjang menolak duplikat; **tanpa** kolom `qty` |
| **D-08** | **(a) riwayat dilindungi `restrict`** | **M5 disetujui**; `Book/MemberController@destroy` wajib menangani galat FK |
| **D-09** | **(b) token sekali pakai untuk login QR** | migrasi baru **M7** `member_qr_tokens`; kartu lama dicetak ulang |

Delapan keputusan lain (D-02, D-04, D-07, D-10…D-14) masih **TERBUKA**;
selama terbuka, rekomendasi teknis di tabel di atas dipakai sebagai default.

Rekomendasi untuk keputusan yang masih terbuka adalah **usulan teknis**, bukan
keputusan final.

---

## 41. Final Recommendations

### 41.1 Tiga hal yang harus dikerjakan lebih dulu (jika hanya boleh tiga)

1. **Selesaikan F-01/F-02/F-03** (approval perpanjangan) — ini bug yang
   merusak data, bukan sekadar UX.
2. **Satukan definisi stok (F-07) dan jalur mobile lewat `LoanService` (F-08)**
   — fondasi kepercayaan pada angka stok.
3. **Bangun Sirkulasi Phase 2–3** (anggota sebagai konteks, keranjang,
   pengembalian/perpanjangan dari pinjaman anggota) — nilai operasional
   terbesar per unit usaha.

### 41.2 Yang sebaiknya **tidak** dikerjakan sekarang

| Gagasan | Alasan menunda |
|---|---|
| Sistem eksemplar / `book_copies` | Bertentangan dengan batasan; manfaatnya baru terasa bila inventaris fisik dikelola |
| Barcode unik per buku | ISBN + QR per judul cukup untuk model stok |
| Fuzzy search anggota | Risiko salah identitas > manfaat; data + index cukup |
| Scan kamera di web | Barcode HID lebih murah dan akurat |
| Reservasi/antrean buku | Tidak ada tabel, tidak ada kebijakan; di luar lingkup |
| Menghapus endpoint konfirmasi | Berisiko; cukup redirect + deprecated |

### 41.3 Indikator keberhasilan (6 minggu setelah rilis Phase 3–4)

| Metrik | Baseline | Target |
|---|---|---|
| Langkah layanan pinjam (klik) | ~9 (buka Transaksi, modal, dropdown anggota, dropdown buku, simpan) | ≤ 5 |
| Waktu layanan pinjam rata-rata | diukur | turun ≥ 30% |
| Perpindahan halaman per pelayanan | 1–3 | 1 |
| Transaksi staff vs mobile | mobile dominan | staff ≥ 40% |
| Insiden stok tidak konsisten | ada (F-07) | 0 |
| Approval atas pengajuan basi | mungkin | 0 (409 terukur) |
| Transaksi tanpa audit | ada (mobile) | 0 |

### 41.4 Aturan penjagaan agar rancangan tidak menyimpang

1. Aturan sirkulasi **hanya** di `App\Services\Circulation\*`. Controller tipis.
2. Stok **hanya** dari satu service/konstanta.
3. Setiap mutasi **wajib** `DB::transaction` + urutan lock tetap + audit.
4. Tidak menambah permission slug tanpa memperbarui test secara sadar.
5. Tidak ada perubahan kontrak mobile tanpa versi baru.

---

## 42. Laporan Final (A–G)

### A. Audit

**Berhasil diperiksa:**

- Struktur repository, stack, router, sidebar, state management, 17 service
  frontend, 17 halaman view.
- Backend: 33 controller, 29 model, 45+ migration, `LoanService`,
  `FineManagementService`, `AuditLogger`, middleware auth/permission.
- 60 permission slug + 5 role sistem + matriks role.
- Database: tabel/kolom/index untuk seluruh entitas sirkulasi (dari migration
  dan model, bukan asumsi).
- Mobile: repository, viewmodel, dan layar yang menyentuh sirkulasi.
- Dokumentasi lama: dibandingkan dengan kode (bagian "sudah/belum" diverifikasi).

**Belum dapat diperiksa:**

- Database produksi langsung (kemungkinan drift manual).
- Perilaku runtime UI (tidak ada test runner frontend).
- Build mobile (tidak di-build pada audit ini).
- Scheduler/queue/notification workers secara menyeluruh.
- Kebijakan bisnis yang belum terdokumentasi di kode (lihat §40).

**Temuan utama:** 2 kritis, 7 tinggi, 12 sedang, 3 rendah — rincian `F-01`…`F-24`
di [AUDIT-EXISTING-IMPLEMENTATION.md §8](./AUDIT-EXISTING-IMPLEMENTATION.md).

### B. Evaluasi Existing

| Kategori | Isi |
|---|---|
| **Dipertahankan** | Model stok, `LoanService` sebagai satu pintu aturan, `DB::transaction` + lock, accessor `available_stock`, `transaction_audit_logs`/`AuditLogger`, `extension_requests` sebagai riwayat perpanjangan, permission slug existing (60), `quote()` |
| **Dikembangkan** | `LoanService` (batch, preview, validasi ulang terstruktur), `quote` -> preview multi-buku, audit (tambah aksi mobile & approval), filter `source` pada riwayat |
| **Diintegrasikan** | Pengajuan mobile (pinjam/kembali/perpanjang) ke dalam mode Pengajuan di Sirkulasi; badge pending ke sidebar Sirkulasi; persetujuan pendaftaran ke Manajemen Member |
| **Perlu dirancang ulang** | Approval perpanjangan (F-01/F-02/F-03), scan pengembalian berkonteks (F-04), penyimpanan alasan penolakan (F-05/F-06), definisi stok (F-07), jalur mobile (F-08) |
| **Direkomendasikan dikonsolidasikan** | `/transactions` dan `/confirmations` -> `/circulation` (redirect + sidebar menyusut dari 15 menjadi 14 item) |

### C. Rancangan Baru

- **Arsitektur**: `CirculationController` (tipis) -> `CirculationService` ->
  `LoanService` + `ApprovalService` + `AvailabilityService` -> DB; mobile tetap
  memakai kontrak lama tetapi service yang sama.
- **Sirkulasi**: satu route `/circulation`, lima mode (Peminjaman, Pengembalian,
  Perpanjangan, Pengajuan, Riwayat), anggota sebagai konteks wajib, panel
  ringkasan, master-detail untuk pengajuan.
- **Flow pinjam**: cari anggota -> pilih -> cari/scan buku -> keranjang ->
  preview per buku -> ringkasan -> konfirmasi -> N baris atomik -> receipt.
- **Flow kembali**: pilih anggota -> pinjaman aktif -> pilih buku/scan (dalam
  konteks anggota) -> kondisi -> preview denda -> konfirmasi -> `returned` +
  denda -> receipt + tautan bayar.
- **Flow perpanjang**: pilih anggota -> pinjaman aktif -> pilih buku -> cek
  kelayakan/batas -> durasi -> preview jatuh tempo baru -> konfirmasi.
- **Flow konfirmasi mobile**: inbox terpadu (filter jenis/status/cari) ->
  detail dengan **validasi terkini** -> approve/reject dengan kategori alasan.
- **UI/UX**: pola existing (segmented control, `BaseCard`, `DataTable`,
  `ConfirmDialog`), responsif, keyboard-first untuk pencarian, tanpa banyak
  modal.

### D. Technical Design

- **Backend**: satu service domain; approval menulis audit + validasi ulang di
  dalam lock; `AvailabilityService` sebagai satu definisi stok.
- **API**: 14 endpoint proposed (`/api/circulation/*`) + endpoint existing
  dipertahankan; `Idempotency-Key`; error `409` untuk data basi.
- **Database**: 5 perubahan (1 kolom, 1 tabel, 2 index, 1 FK policy) dengan
  migrasi additive dan rollback.
- **RBAC**: tanpa slug baru; matriks akses per aksi; backend sumber kebenaran.
- **Business logic**: aturan existing dipertahankan (BR-01..BR-15) + 12 aturan
  baru (BR-16..BR-27) dengan sumber tunggal.
- **Security**: 18 risiko dengan mitigasi; termasuk perbaikan QR password.
- **Consistency**: 9 invarian, urutan lock tetap, idempotensi, perilaku batch
  atomik.

### E. Implementation Roadmap

7 phase (0–6) dengan dependency, file terdampak, risiko, acceptance criteria, dan
kompleksitas — lihat §37 dan
[CIRCULATION-IMPLEMENTATION-ROADMAP.md](./CIRCULATION-IMPLEMENTATION-ROADMAP.md).

### F. Dokumentasi

Seluruh dokumen berada di `docs/hybrid-library-service-redesign/`:

1. `README.md`
2. `RE-DESIGN-HYBRID-LIBRARY-AND-CIRCULATION.md` (dokumen ini)
3. `AUDIT-EXISTING-IMPLEMENTATION.md`
4. `CIRCULATION-USER-FLOWS.md`
5. `CIRCULATION-UI-UX-SPECIFICATION.md`
6. `CIRCULATION-BUSINESS-RULES.md`
7. `CIRCULATION-API-DESIGN.md`
8. `CIRCULATION-DATABASE-DESIGN.md`
9. `CIRCULATION-TESTING-PLAN.md`
10. `CIRCULATION-IMPLEMENTATION-ROADMAP.md`

### G. Confirmation (tidak ada perubahan kode)

Pada pekerjaan ini:

- **Tidak ada** source code frontend/backend/mobile yang diubah.
- **Tidak ada** migration dibuat atau dijalankan.
- **Tidak ada** perubahan database atau data.
- **Tidak ada** perubahan konfigurasi, `.env`, role, atau permission.
- **Tidak ada** route, halaman, atau fitur yang dihapus.
- **Tidak ada** refactoring atau implementasi.

Satu-satunya perubahan pada filesystem adalah **penambahan berkas dokumentasi**
di `docs/hybrid-library-service-redesign/`.

---

## Lampiran A. Peta istilah

| Istilah | Arti di proyek ini |
|---|---|
| Sirkulasi | Modul/workspace pelayanan transaksi perpustakaan (pinjam, kembali, perpanjang, pengajuan, riwayat) |
| Pengajuan | Permintaan anggota dari mobile yang menunggu keputusan staff |
| Transaksi langsung | Transaksi yang dilakukan staff di meja tanpa pengajuan |
| Stok | Jumlah salinan per judul (`books.stock`); tanpa identitas fisik |
| Ketersediaan | `stock - jumlah pinjaman aktif` (turunan, tidak disimpan) |
| Kanal | `web_staff`, `mobile`, `system` |
| Basi (stale) | Pengajuan yang kondisi validasinya berubah sebelum diproses |

## Lampiran B. Referensi kode utama

| Kebutuhan | Berkas |
|---|---|
| Aturan sirkulasi | `backend-laravel/app/Services/Circulation/LoanService.php` |
| Controller staff | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php` |
| Controller konfirmasi | `backend-laravel/app/Http/Controllers/Api/ConfirmationController.php` |
| Controller perpanjangan | `backend-laravel/app/Http/Controllers/Api/ExtensionRequestController.php` |
| Controller mobile | `backend-laravel/app/Http/Controllers/Api/Mobile/BorrowingController.php` |
| Audit | `backend-laravel/app/Services/Audit/AuditLogger.php` |
| Denda | `backend-laravel/app/Services/Fines/FineCalculatorService.php`, `FineManagementService.php` |
| Permission | `backend-laravel/database/seeders/RolePermissionSeeder.php` |
| Route | `backend-laravel/routes/api.php` |
| Halaman transaksi | `web-staff-vite/src/views/TransactionsView.vue` |
| Halaman konfirmasi | `web-staff-vite/src/views/ConfirmationsView.vue` |
| Navigasi | `web-staff-vite/src/router/index.ts`, `src/components/layout/TheSidebar.vue` |
| Badge | `web-staff-vite/src/stores/badge.ts` |
