# AUDIT WEB STAFF — KONDISI SETELAH BOOK COPIES

Audit ini **membaca kode dan database yang ada sekarang**, bukan asumsi.
Fokus: apa yang sudah bisa dilakukan backend, apa yang sudah ada di web staff,
dan apa yang menghambat operasional harian.

---

## 1. Ringkasan eksekutif

| Aspek | Skor | Catatan |
|---|---|---|
| Kelengkapan backend eksemplar | **9/10** | 10 service, 20+ endpoint, state machine, opname, pemeliharaan, rekonsiliasi, label, notifikasi |
| Kesiapan frontend eksemplar | **6/10** | 9 halaman ada, tetapi tanpa hub & tanpa indikator kesiapan |
| Kesatuan alur pelayanan meja | **3/10** | masih terbelah `/transactions` + `/confirmations` + `/fines` |
| Kejelasan navigasi | **3/10** | 17 menu datar, tanpa pengelompokan |
| Keamanan operasional rollout | **4/10** | flag `stock_source`/`enforce_checkout` ada, tetapi tidak ada UI yang memberi tahu kapan aman diaktifkan |
| Kesesuaian rancangan lama | **2/10** | rancangan lama berbasis model stok, sekarang tidak akurat |

**Kesimpulan**: backend sudah lebih maju daripada UI. Prioritas bukan menambah
fitur backend, melainkan **menyatukan UI** di atas kapasitas yang sudah ada.

---

## 2. Kondisi backend (yang sudah tersedia)

### 2.1 Skema data eksemplar

| Tabel | Kolom kunci | Catatan |
|---|---|---|
| `locations` | id, name, code | 2 baris |
| `book_copies` | `ulid`, **`copy_code`** (unik, 24 char), `book_id`, `copy_seq`, `location_id`, `circulation_status`, `condition`, `label_status`, `acquired_at`, `acquisition_source`, `acquisition_price`, `replacement_price`, `needs_investigation`, `lost_reported_at`, `retired_at`, `last_inspected_at` | **67 baris** |
| `book_copy_events` | riwayat transisi | 69 baris |
| `inspection_sessions`, `copy_inspections` | opname | 0 baris |
| `copy_maintenance` | pemeliharaan | 0 baris |
| `staff_notifications` | notifikasi operasional | 0 baris |
| `borrowings` (tambahan) | **`book_copy_id`**, `loan_batch_id`, `checkout_key`, `requested_copy_code`, `outcome` | unique `(checkout_key, book_copy_id)` |
| `fine_cases` (tambahan) | `book_copy_id` | denda dapat ditelusuri ke eksemplar |

Status eksemplar: `pending_label → available → on_loan → maintenance → lost → retired`
(`CopyStatus`). Kondisi: `excellent, good, fair, poor, damaged` (`CopyCondition`).
Outcome kembali: `returned_good, returned_damaged, lost` (`ReturnOutcome`).

### 2.2 Service yang sudah ada

| Service | Tanggung jawab |
|---|---|
| `CopyCheckoutService` | checkout **batch** keanggotaan berbasis `copy_code`, idempotensi `Idempotency-Key`, batas item |
| `CopyStatusService` | state machine (`verify_label`, `checkout`, `send_to_maintenance`, `report_lost`, `resolve_found`, `complete_maintenance`, `retire`, `renew`, `correct_return`) + guard |
| `CopyQueryService` | daftar/filter eksemplar, `stats()` → `total`, `by_status`, `loanable` |
| `CopyQrResolver` | resolusi payload QR → eksemplar |
| `CopyRegistrationService` | registrasi satuan/bulk + generator kode (`CopyCodeGenerator`) |
| `CopyHistoryWriter` | penulisan `book_copy_events` |
| `LabelService` / `CopyLabelController` | pratinjau & cetak label, reprint |
| `InspectionService` | sesi opname + hasil pemeriksaan |
| `MaintenanceService` | pengiriman ke pemeliharaan & penyelesaian |
| `ReconciliationService` | rekonsiliasi stok judul vs eksemplar |
| `StaffNotifier` | notifikasi staff (antrean operasional) |
| `LoanService` (diperluas) | pinjam/kembali/perpanjang + `preferredCopy`, `loanBatchId`, `checkoutKey` |

### 2.3 Endpoint yang sudah nyata ada

| Kelompok | Endpoint | Permission |
|---|---|---|
| Checkout | `POST /borrowings/checkout` (batch, `items[].copy_code`) | `borrowings.create` + `borrowings.approve` |
| Check-in | `POST /borrowings/{id}/checkin` (`outcome`, `condition`, `photos[]`) | `borrowings.return` |
| Cek in/out lama | `/borrowings`, `/quote`, `/scan-borrow`, `/scan-return`, `/return`, `/extend` | `borrowings.*` |
| Eksemplar | `GET /copies`, `/copies/statistics`, `POST /copies/lookup`, `/lookup/batch`, `POST /copies`, `/bulk`, `GET/PUT /copies/{id}`, `POST /copies/{id}/transition`, `/condition`, `/override`, `/lost`, `/found`, `/retire`, `/qr` | `copies.*` |
| Label | `GET /copies/labels`, `POST /copies/labels/preview`, `/mark-printed`, `/copies/{id}/label/reprint` | `copies.label.print` |
| Opname | `/inspections/*` | `copies.inspection.*` |
| Pemeliharaan | `/maintenance/*` | `copies.maintenance.*` |
| Rekonsiliasi | `/copies/reconciliation`, `/summary`, `/apply` | `copies.reconcile*` |
| Lokasi | `/locations` | `copies.location.manage` |
| Notifikasi staff | `/staff-notifications`, `/read-all`, `/{id}/read` | `copies.view` |
| Per judul | `GET /books/{book}/copies` | `copies.view` |

### 2.4 Feature flag (penting untuk UI)

| Flag | Default | Efek |
|---|---|---|
| `COPIES_STOCK_SOURCE` | `legacy` | `Book::available_stock` dihitung dari transaksi aktif; bila `copies` → dari eksemplar `available` |
| `COPIES_ENFORCE_CHECKOUT` | `false` | bila `true`, checkout **wajib** `copy_code` dan ditolak bila hanya memilih judul |
| `COPIES_EVIDENCE_RETENTION_DAYS` | `1095` | retensi foto bukti |

Kondisi lokal sekarang: **keduanya default** (`.env` tidak menyetel), padahal
sudah ada 67 eksemplar. Artinya: sistem berjalan **hibrida** — eksemplar dicatat,
tetapi stok masih dihitung cara lama dan checkout boleh tanpa eksemplar.

### 2.5 RBAC

- **80 slug** (`copies.*` bertambah 20), dikunci test `assertSame(80, Permission::count())`.
- Role: admin, kasir, member_manager, book_manager (+ super admin).
- Rancangan web staff **tidak boleh menambah slug**; semua kebutuhan sudah tercakup.

---

## 3. Kondisi frontend web staff

### 3.1 Permukaan aplikasi

| Kelompok | Jumlah | Halaman |
|---|---|---|
| Total view | 30 | — |
| Eksemplar (baru) | **10** | `CopiesView`, `CopyRegistrationView`, `CopyScanView`, `CopyLabelView`, `CopyDetailView`, `CopiesInspectionsView`, `CopyInspectionRunView`, `CopiesMaintenanceView`, `CopiesReconcileView`, `CopiesActivityView` |
| Lokasi | 1 | `LocationsView` |
| Sirkulasi lama | 3 | `TransactionsView` (1.442 baris), `ConfirmationsView` (973 baris), `FinesView` |
| Pendukung | 17 | Books, BookEditor, Categories, Members, Users, Staff, Roles, Reports, Reviews, Notifications, Settings, Media, Dashboard, Login, Forbidden |

### 3.2 Yang **sudah** dikerjakan frontend

- `CopiesView` sudah berbentuk hub bertab (list + tautan ke label/opname/pemeliharaan/rekonsiliasi/aktivitas) dengan filter status/kondisi/lokasi.
- `CopyScanView` untuk scan QR eksemplar.
- `TransactionsView` sudah memakai `checkoutBatch` dan `checkin` (outcome + kondisi + foto bukti).
- `borrowingService.ts` sudah memuat `checkoutBatch()` dan `checkin()`.
- `copyService.ts` sudah memuat label, transisi, opname, pemeliharaan, rekonsiliasi, lookup, notifikasi staff.

### 3.3 Yang **belum** ada / belum tersambung

| # | Gap | Bukti |
|---|---|---|
| WG-01 | Tidak ada halaman **Sirkulasi** terpadu; layanan meja tetap di `/transactions` + `/confirmations` | `router/index.ts`, `TheSidebar.vue` |
| WG-02 | Sidebar **17 menu datar** tanpa grup; 10 halaman eksemplar tidak muncul di sidebar (hanya lewat tab) | `TheSidebar.vue:47-63` |
| WG-03 | `/confirmations` masih halaman navigasi terpisah (campur pendaftaran + 3 jenis pengajuan) | `ConfirmationsView.vue:32` |
| WG-04 | Checkout eksemplar ada di **modal** `TransactionsView`, bukan alur berkonteks anggota + keranjang yang jelas | `TransactionsView.vue:357-462` |
| WG-05 | Tidak ada indikator **kesiapan rollout** (`stock_source`, `enforce_checkout`) di UI | tidak ada referensi flag di `src/` |
| WG-06 | `staff_notifications` punya service FE tetapi **tidak ada bell/badge/halaman** | `copyService.ts:595-606`, sidebar tanpa entri |
| WG-07 | Dashboard tidak menampilkan antrean pengajuan, eksemplar bermasalah, atau kesiapan rollout | `DashboardView.vue` (271 baris) |
| WG-08 | Tidak ada tampilan "eksemplar bermasalah" (`needs_investigation`, `lost`, `pending_label` menua) | `CopiesView` hanya filter status |
| WG-09 | Pengembalian tidak menonjolkan `copy_code` & outcome; risiko salah eksemplar saat banyak salinan | `openReturnModal` |
| WG-10 | Tidak ada panduan singkat di UI untuk **apa yang harus dilakukan** saat checkout ditolak karena flag aktif | tidak ada |
| WG-11 | Badge konfirmasi hanya dihitung dari `confirmations.view`; pemegang `borrowings.view` tidak melihat antrean | `stores/badge.ts`, `ConfirmationController@counts` |
| WG-12 | 3 dokumen `docs/rbac/*` dan `docs/laporan-analisis-web-staff.md` terhapus di working tree (masih ada di commit `0fab3a4`) | `git status` |
| WG-13 | Unggah bukti foto memakai `POST /copies/evidence` yang dijaga **`copies.status.update`**, sedangkan check-in hanya butuh `borrowings.return` → staff pengembalian bisa mendapat 403 saat mengunggah bukti | `routes/api.php:257-258`, `BorrowingController@checkin` |
| WG-14 | Notifikasi staff dijaga `copies.view`; petugas yang hanya punya izin sirkulasi tidak melihat bell | `routes/api.php:244-249` |

---

## 4. Asumsi dokumen lama yang **tidak valid** lagi

| Asumsi lama | Kenyataan sekarang |
|---|---|
| "Tidak ada `book_copies`; stok = `books.stock`" | `book_copies` ada, 67 baris, `stock_source` dapat dialihkan |
| "Borrowing 1 baris per **judul**" | Borrowing punya `book_copy_id` (1 baris per **eksemplar**), plus `loan_batch_id` untuk batch |
| "Tidak ada barcode/QR per salinan" | `copy_code` unik + QR eksemplar (`/copies/{id}/qr`, `CopyQrResolver`) |
| "Checkout hanya judul" | `POST /borrowings/checkout` menerima `copy_code` per item |
| "Pengembalian hanya kondisi buku" | `checkin` menerima `outcome` + `condition` + `photos[]` |
| "60 permission slug" | **80 slug**, 20 di antaranya `copies.*` |
| "Perlu migrasi M1–M9 untuk sirkulasi" | Migrasi eksemplar sudah dijalankan; rancangan baru **tanpa migrasi** |

---

## 5. Risiko yang terlihat sekarang

| # | Risiko | Dampak | Mitigasi |
|---|---|---|---|
| R-01 | Implementasi book copies **belum di-commit** (109 M + 139 ??) | kehilangan pekerjaan besar bila terjadi kesalahan git | commit terstruktur sebelum redesign (lihat §6) |
| R-02 | Mode hibrida tanpa penanda di UI | staff tidak tahu apakah stok dihitung dari judul atau eksemplar | Konsol Kesiapan + label mode di header |
| R-03 | `enforce_checkout` dinyalakan sebelum semua eksemplar berlabel | checkout gagal massal di meja | gate: hanya aktif bila `pending_label = 0` & mismatch = 0 |
| R-04 | Dua jalur pengembalian (`/return` lama & `/checkin` baru) | data kondisi/outcome tidak konsisten | UI hanya memakai `checkin`; jalur lama ditandai legacy |
| R-05 | `staff_notifications` menumpuk tanpa UI | notifikasi operasional terlewat | bell + halaman notifikasi staff (W3) |
| R-06 | Eksemplar `needs_investigation` tak terpantau | koleksi hilang tanpa tindak lanjut | kartu dashboard + filter cepat |
| R-07 | 3 dokumen terhapus belum diputuskan | riwayat keputusan RBAC hilang dari tree | pulihkan dari `0fab3a4` atau biarkan (arsip git) |

---

## 6. Prasyarat sebelum implementasi web staff

| # | Prasyarat | Alasan |
|---|---|---|
| 1 | Commit pekerjaan book copies ke branch | agar redesign tidak menimpa/mencampur |
| 2 | Tag/checkpoint baru setelah commit | titik pulih sebelum redesign |
| 3 | Putuskan 3 dokumen terhapus | kebersihan riwayat |
| 4 | Pastikan `npm run build` web staff hijau | baseline sebelum perubahan |

Rancangan di `02-REDESIGN-WEB-STAFF.md` **tidak** memerlukan migrasi database,
sehingga prasyarat 2 cukup berupa tag Git (tanpa dump baru), meski dump tetap
disarankan bila data eksemplar bertambah.
