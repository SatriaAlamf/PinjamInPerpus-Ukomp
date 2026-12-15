# 10 — Implementation Roadmap and File Mapping
## Book Copy Management — PinjamIn Perpus

> Semua path diverifikasi terhadap repository aktual. Status: **baru**, **ubah**, **tetap** (tidak disentuh), **deprekasi** (tidak dipakai lagi untuk fitur ini).

---

## 1. Prinsip Urutan

1. **Database dulu, API kemudian, UI terakhir.** UI tidak boleh dibangun di atas kontrak yang belum stabil.
2. **Aditif sebelum destruktif.** Tidak ada `DROP`/rename pada fase 1.
3. **Feature flag** untuk cutover; setiap fase dapat dimatikan.
4. **Setiap fase punya test** dan dapat dirilis tanpa fase berikutnya (kecuali F2→F3).
5. **Tidak ada perubahan halaman di luar scope** pada fase UI.

---

## 2. Fase Implementasi

### F0 — Finalisasi Keputusan

| Item | Isi |
|---|---|
| Tujuan | Menutup GAP blocking sebelum menulis kode |
| Scope | Sudah selesai: D-01=A, D-02=A, D-03=B, D-04=A, D-05=A, D-06=A, D-07=B′, D-08=B, D-09=B′, D-10=A; sisa: audit staging + tanda tangan |
| File | `11-OPEN-DECISIONS-AND-GAP-REGISTER.md` (diperbarui), `12-OWNER-DECISION-SHEET.md` (diisi), `13-STAGING-PREFLIGHT-AND-DATA-AUDIT-PACK.md` (dijalankan) |
| Dependensi | — |
| Langkah | rapat keputusan → update register → tandai blocking |
| Risiko | implementasi dimulai dengan asumsi salah |
| Test | — |
| DoD | semua keputusan terisi (`12`) + audit staging dijalankan |

### F1 — Database Preparation

| Item | Isi |
|---|---|
| Tujuan | Skema siap tanpa memengaruhi sistem berjalan |
| Scope | 6 tabel baru, 3 tabel diubah, index, factory, seeder |
| File | `database/migrations/2026_12_01_000001_create_locations_table.php` … `2026_12_01_000008_add_copy_id_to_fine_cases.php`, `app/Models/{BookCopy,BookCopyEvent,Location,InspectionSession,CopyInspection,CopyMaintenance}.php`, `database/factories/*`, `database/seeders/LocationSeeder.php` — rincian di `14` |
| Dependensi | F0 |
| Langkah | tulis migration → `migrate` di lokal → verifikasi index/FK → factory → seeder |
| Risiko | generated column tidak didukung SQLite (guard) |
| Test | `tests/Feature/CopySchemaTest.php` |
| DoD | migration up/down bersih di MySQL & SQLite; model + relasi; seeder idempoten |

### F2 — Backfill & Rekonsiliasi Data

| Item | Isi |
|---|---|
| Tujuan | Data lama tersedia sebagai eksemplar tanpa menebak |
| Scope | command backfill (`draft`), rekonsiliasi, verifikasi |
| File | `app/Console/Commands/BackfillBookCopies.php`, `ReconcileBookCopies.php`, `SyncBookStockCache.php`, `app/Services/Collection/ReconciliationService.php`, `app/Observers/BookCopyObserver.php` |
| Dependensi | F1, GAP-06 terjawab |
| Langkah | backup → T0 audit → T4 draft → T5 active loans → T6 observer → T7 verifikasi fisik |
| Risiko | stok lama tidak akurat → unit palsu |
| Test | `tests/Feature/BackfillCopiesCommandTest.php` |
| DoD | `copies:verify` V-1..V-7 lulus di staging |

### F3 — Backend Domain

| Item | Isi |
|---|---|
| Tujuan | Semua aturan bisnis eksemplar tersedia dan teruji |
| Scope | enum, generator, registration, status, history, query, resolver, cache |
| File | `app/Enums/Copy*.php`, `app/Services/Circulation/CopyCodeGenerator.php`, `CopyRegistrationService.php`, `CopyStatusService.php`, `CopyHistoryWriter.php`, `CopyQueryService.php`, `CopyQrResolver.php`, `app/Models/Book.php` (accessor) |
| Dependensi | F1 |
| Langkah | enum → generator → registration → status/history → query → resolver → cache |
| Risiko | transisi tidak lengkap |
| Test | unit test §09 §3 |
| DoD | semua transisi T-01..T-17 teruji; audit tertulis |

### F4 — Backend API

| Item | Isi |
|---|---|
| Tujuan | Endpoint eksemplar, sirkulasi, inspeksi, pemeliharaan, label |
| Scope | 5 controller, 11 request, ±38 endpoint baru, permission seeder, endpoint mobile eligibility/request/cancel |
| File | `app/Http/Controllers/Api/{BookCopyController,CopyLabelController,CopyInspectionController,CopyMaintenanceController,LocationController}.php`, `app/Http/Requests/*`, `database/seeders/RolePermissionSeeder.php` (+20 permission), `routes/api.php` |
| Dependensi | F3 |
| Langkah | routes+permission → CRUD → dialog transisi → checkout/checkin → inspection/maintenance → label → reconciliation → statistics |
| Risiko | regresi endpoint lama (`scan-borrow/scan-return`) |
| Test | feature test §09 §4 |
| DoD | semua endpoint + otorisasi lulus; endpoint lama tetap kompatibel |

### F5 — Integrasi Sirkulasi

| Item | Isi |
|---|---|
| Tujuan | Checkout/checkin berbasis eksemplar, multi-item, anti double-loan |
| Scope | `LoanService` diperluas, `CopyCheckoutService`, `CopyCheckinService`, idempotency |
| File | `app/Services/Circulation/LoanService.php`, `CopyCheckoutService.php`, `CopyCheckinService.php`, `BorrowingController.php`, `app/Models/Borrowing.php`, `app/Services/Fines/FineManagementService.php` |
| Dependensi | F4 |
| Langkah | schema columns → checkout → checkin → scan legacy → fine link → concurrency test |
| Risiko | double-loan, double-return, transaksi lama |
| Test | §09 §4.3 + §5 |
| DoD | unique `active_copy_id` aktif; 2 test konkurensi lulus; transaksi lama tetap bisa kembali |

### F6 — Staff Web (P0)

| Item | Isi |
|---|---|
| Tujuan | Operasional harian dapat berjalan |
| Scope | route, sidebar, services, types, Daftar, Detail, Registrasi, Scan, badge, tabs |
| File | lihat §4 tabel UI (P0) |
| Dependensi | F4 |
| Langkah | types → services → tabs/sidebar/route → Daftar → Detail → Registrasi → Scan |
| Risiko | regresi halaman lain (dilarang) |
| Test | checklist web §09 §7 (P0) |
| DoD | staf dapat registrasi → verifikasi label → pinjam → kembali tanpa SQL |

### F7 — Staff Web (P1)

| Item | Isi |
|---|---|
| Tujuan | Label, inspeksi, pemeliharaan, integrasi Buku/Transaksi |
| Scope | 3 halaman + perluasan 2 halaman |
| File | lihat §4 (P1) |
| Dependensi | F6 |
| Langkah | Label → Pemeriksaan → Pemeliharaan → BooksView/TransactionsView |
| Risiko | print tidak presisi |
| Test | print test nyata + checklist |
| DoD | 8 label/A4 presisi; inspeksi 400 unit selesai < 20 menit oleh 1 staf |

### F8 — Staff Web (P2) & Android

| Item | Isi |
|---|---|
| Tujuan | Rekonsiliasi/aktivitas + integrasi Android |
| Scope | 2 halaman web + 6 file Android |
| File | lihat §4 |
| Dependensi | F7, backend mobile aditif |
| Langkah | mobile endpoint → DTO → repository → ViewModel → UI → hapus LOGIN |
| Risiko | APK lama rusak (tidak boleh) |
| Test | Android unit + UI + regresi |
| DoD | detail menampilkan ketersediaan; riwayat menampilkan kode; scanner tanpa LOGIN |

### F9 — Integration & Performance Test

| Item | Isi |
|---|---|
| Tujuan | Membuktikan sistem konsisten & cepat |
| Scope | 12 E2E, 30 negatif, 6 query patokan, rate limit |
| File | test + `docs` laporan hasil |
| Dependensi | F6–F8 |
| Langkah | jalankan E2E di staging dengan data 20k salinan |
| Risiko | query lambat |
| Test | §09 §9, `EXPLAIN ANALYZE` |
| DoD | p95 sesuai §08 §7.1 atau ada rencana perbaikan tertulis |

### F10 — Rekonsiliasi & Cutover

| Item | Isi |
|---|---|
| Tujuan | Pindah sumber stok ke eksemplar |
| Scope | verifikasi fisik, `COPIES_STOCK_SOURCE=copies`, `COPIES_ENFORCE_CHECKOUT=true` |
| File | config/env, ops checklist |
| Dependensi | F2, F9 |
| Langkah | stock opname penuh → V-1..V-8 → aktifkan flag bertahap |
| Risiko | stok salah mengganggu katalog |
| Test | UAT 12 skenario |
| DoD | drift 0 untuk judul terverifikasi; rollback drill berhasil |

### F11 — Stabilisasi & Pembersihan

| Item | Isi |
|---|---|
| Tujuan | Menghapus jalur sementara |
| Scope | matikan kode fallback lama setelah 1–2 rilis stabil; dokumentasi operasional |
| File | `routes/api.php` (deprekasi scan legacy bila perlu), dokumentasi SOP |
| Dependensi | F10 |
| Langkah | monitoring 2 minggu → hapus flag → arsipkan command backfill |
| Risiko | klien lama masih memakai QR judul |
| Test | regresi penuh |
| DoD | tidak ada error 500 baru selama 14 hari; SOP diserahkan |

---

## 3. Dependency Graph

```
F0 ──► F1 ──► F3 ──► F4 ──► F5 ──► F9 ──► F10 ──► F11
        │            │      │
        └──► F2 ─────┘      └──► F6 ──► F7 ──► F8 ──► F9
```

Milestone:

| Milestone | Setelah | Bukti |
|---|---|---|
| M1 Skema siap | F1 | `migrate` bersih |
| M2 Domain siap | F3 | unit test hijau |
| M3 API siap | F4 | feature test hijau |
| M4 Operasional dasar | F6 | registrasi + pinjam + kembali tanpa SQL |
| M5 Operasional lengkap | F7 | label + inspeksi + pemeliharaan |
| M6 Anggota melihat eksemplar | F8 | APK uji |
| M7 Siap cutover | F9 + F10 | E2E + V-1..V-8 |

---

## 4. File Mapping Lengkap

### 4.1 Backend — baru

| File/Path | Status | Perubahan | Tujuan | Dependensi | Prioritas |
|---|---|---|---|---|---|
| `backend-laravel/database/migrations/2026_12_01_000001_create_locations_table.php` | baru | tabel `locations` | master rak | — | P0 |
| `backend-laravel/database/migrations/2026_12_01_000002_create_book_copies_table.php` | baru | tabel `book_copies` | unit fisik | locations | P0 |
| `backend-laravel/database/migrations/2026_12_01_000003_create_book_copy_events_table.php` | baru | tabel event | riwayat | book_copies | P0 |
| `backend-laravel/database/migrations/2026_12_01_000004_create_inspection_sessions_table.php` | baru | sesi opname | inspeksi | locations | P1 |
| `backend-laravel/database/migrations/2026_12_01_000005_create_copy_inspections_table.php` | baru | hasil inspeksi | inspeksi | sessions | P1 |
| `backend-laravel/database/migrations/2026_12_01_000006_create_copy_maintenance_table.php` | baru | kasus perbaikan | pemeliharaan | book_copies | P1 |
| `backend-laravel/database/migrations/2026_12_01_000007_add_copy_columns_to_borrowings.php` | baru | `book_copy_id`, `loan_batch_id`, `checkout_key`, `outcome`, `active_copy_id` | sirkulasi | book_copies | P0 |
| `backend-laravel/database/migrations/2026_12_01_000008_add_copy_id_to_fine_cases.php` | baru | `fine_cases.book_copy_id` | denda per unit | book_copies | P1 |
| `backend-laravel/app/Enums/CopyStatus.php` | baru | enum status | domain | — | P0 |
| `backend-laravel/app/Enums/CopyCondition.php` | baru | enum kondisi | domain | — | P0 |
| `backend-laravel/app/Enums/LabelStatus.php` | baru | enum label | domain | — | P0 |
| `backend-laravel/app/Enums/CopyEventType.php` | baru | enum event | riwayat | — | P0 |
| `backend-laravel/app/Enums/ReturnOutcome.php` | baru | outcome check-in | sirkulasi | — | P0 |
| `backend-laravel/app/Enums/InspectionResult.php` | baru | hasil inspeksi | inspeksi | — | P1 |
| `backend-laravel/app/Enums/MaintenanceStatus.php` | baru | status kasus | pemeliharaan | — | P1 |
| `backend-laravel/app/Models/BookCopy.php` | baru | model + relasi | domain | migrations | P0 |
| `backend-laravel/app/Models/BookCopyEvent.php` | baru | model append-only | riwayat | — | P0 |
| `backend-laravel/app/Models/Location.php` | baru | model lokasi | master | — | P0 |
| `backend-laravel/app/Models/InspectionSession.php` | baru | model sesi | inspeksi | — | P1 |
| `backend-laravel/app/Models/CopyInspection.php` | baru | model hasil | inspeksi | — | P1 |
| `backend-laravel/app/Models/CopyMaintenance.php` | baru | model kasus | pemeliharaan | — | P1 |
| `backend-laravel/app/Services/Circulation/CopyCodeGenerator.php` | baru | generator kode | registrasi | BookCopy | P0 |
| `backend-laravel/app/Services/Circulation/CopyRegistrationService.php` | baru | registrasi single/bulk | registrasi | generator, history | P0 |
| `backend-laravel/app/Services/Circulation/CopyStatusService.php` | baru | transisi status | domain | history | P0 |
| `backend-laravel/app/Services/Circulation/CopyHistoryWriter.php` | baru | tulis event | riwayat | — | P0 |
| `backend-laravel/app/Services/Circulation/CopyQueryService.php` | baru | query & agregat | daftar/katalog | — | P0 |
| `backend-laravel/app/Services/Circulation/CopyQrResolver.php` | baru | resolver QR | scan | — | P0 |
| `backend-laravel/app/Services/Circulation/CopyCheckoutService.php` | baru | checkout batch | sirkulasi | status | P0 |
| `backend-laravel/app/Services/Circulation/CopyCheckinService.php` | baru | check-in | sirkulasi | status, fines | P0 |
| `backend-laravel/app/Services/Collection/InspectionService.php` | baru | sesi & scan | inspeksi | — | P1 |
| `backend-laravel/app/Services/Collection/MaintenanceService.php` | baru | kasus | pemeliharaan | status | P1 |
| `backend-laravel/app/Services/Collection/LabelService.php` | baru | payload label | label | — | P1 |
| `backend-laravel/app/Services/Collection/ReconciliationService.php` | baru | drift & koreksi | rekonsiliasi | — | P2 |
| `backend-laravel/app/Observers/BookCopyObserver.php` | baru | cache `books.stock` | konsistensi | — | P0 |
| `backend-laravel/app/Http/Controllers/Api/BookCopyController.php` | baru | CRUD + transisi | API | services | P0 |
| `backend-laravel/app/Http/Controllers/Api/CopyLabelController.php` | baru | label | API | label service | P1 |
| `backend-laravel/app/Http/Controllers/Api/CopyInspectionController.php` | baru | inspeksi | API | inspection | P1 |
| `backend-laravel/app/Http/Controllers/Api/CopyMaintenanceController.php` | baru | pemeliharaan | API | maintenance | P1 |
| `backend-laravel/app/Http/Controllers/Api/LocationController.php` | baru | lokasi | API | — | P1 |
| `backend-laravel/app/Http/Requests/StoreCopyRequest.php` | baru | validasi | API | — | P0 |
| `backend-laravel/app/Http/Requests/StoreBulkCopiesRequest.php` | baru | validasi bulk | API | — | P0 |
| `backend-laravel/app/Http/Requests/UpdateCopyRequest.php` | baru | whitelist | API | — | P0 |
| `backend-laravel/app/Http/Requests/ChangeCopyConditionRequest.php` | baru | kondisi | API | — | P0 |
| `backend-laravel/app/Http/Requests/CheckoutRequest.php` | baru | checkout | API | — | P0 |
| `backend-laravel/app/Http/Requests/CheckinRequest.php` | baru | check-in | API | — | P0 |
| `backend-laravel/app/Http/Requests/ScanRequest.php` | baru | scan | API | — | P0 |
| `backend-laravel/app/Http/Requests/StartInspectionRequest.php` | baru | sesi | API | — | P1 |
| `backend-laravel/app/Http/Requests/ScanInspectionRequest.php` | baru | scan sesi | API | — | P1 |
| `backend-laravel/app/Http/Requests/CompleteInspectionRequest.php` | baru | selesai sesi | API | — | P1 |
| `backend-laravel/app/Http/Requests/StoreMaintenanceRequest.php` | baru | kasus | API | — | P1 |
| `backend-laravel/app/Console/Commands/BackfillBookCopies.php` | baru | backfill | migrasi | generator | P0 |
| `backend-laravel/app/Console/Commands/ReconcileBookCopies.php` | baru | laporan drift | migrasi | — | P1 |
| `backend-laravel/app/Console/Commands/CancelStaleBorrowRequests.php` | baru | bersihkan permintaan `pending` > 7 hari | operasional | — | P1 |
| `backend-laravel/app/Console/Commands/DetectMissingCopies.php` | baru | flag investigasi | operasional | inspeksi | P1 |
| `backend-laravel/database/factories/BookCopyFactory.php` | baru | test data | test | model | P0 |
| `backend-laravel/database/factories/LocationFactory.php` | baru | test data | test | model | P0 |
| `backend-laravel/database/seeders/LocationSeeder.php` | baru | `UNASSIGNED` | migrasi | — | P0 |

### 4.2 Backend — diubah

| File/Path | Status | Perubahan | Tujuan | Dependensi | Prioritas |
|---|---|---|---|---|---|
| `backend-laravel/routes/api.php` | ubah | +24 route kopi/inspeksi/pemeliharaan/label/lokasi; +2 endpoint perluasan mobile | API | controller | P0 |
| `backend-laravel/database/seeders/RolePermissionSeeder.php` | ubah | +20 permission + assignment role | otorisasi | — | P0 |
| `backend-laravel/app/Models/Book.php` | ubah | +`copies()`, `available_stock` dari copies (fallback), scope | katalog | observer | P0 |
| `backend-laravel/app/Models/Borrowing.php` | ubah | +`bookCopy()`, `scopeBatch`, `outcome`, `copy_code` accessor | sirkulasi | migration | P0 |
| `backend-laravel/app/Models/FineCase.php` | ubah | +`bookCopy()` | denda | migration | P1 |
| `backend-laravel/app/Services/Circulation/LoanService.php` | ubah | checkout/checkin copy-aware, batch, outcome, tanpa memutus API lama | sirkulasi | checkout/checkin services | P0 |
| `backend-laravel/app/Services/Fines/FineManagementService.php` | ubah | isi `fine_cases.book_copy_id` | denda | — | P1 |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php` | ubah | +`checkout`, `checkin`; perbaiki `scanBorrow/scanReturn`; +filter copy_code | sirkulasi | service | P0 |
| `backend-laravel/app/Http/Controllers/Api/BookController.php` | ubah | +`availability`/`copies` endpoint; `show` menyertakan `copies_availability` | katalog | query | P0 |
| `backend-laravel/app/Http/Controllers/Api/Mobile/CatalogController.php` | ubah | `bookDetail` + `copies_availability`; `findByQr` + copy publik; **eligibility eksemplar** | mobile | resolver | P0 |
| `backend-laravel/app/Http/Controllers/Api/Mobile/BorrowingController.php` | ubah | respons + `copy_code`; request pinjam dengan `copy_code`; cancel; request-return | mobile | LoanService | P0 |
| `backend-laravel/app/Services/Audit/AuditLogger.php` | **tetap** | dipakai ulang (tidak diubah) | audit | — | — |
| `backend-laravel/app/Services/Fines/*.php` (selain di atas) | **tetap** | — | — | — | — |
| `backend-laravel/routes/web.php`, `console.php` | **tetap** | — | — | — | — |

### 4.3 Staff Web

| File/Path | Status | Perubahan | Tujuan | Dependensi | Prioritas |
|---|---|---|---|---|---|
| `web-staff-vite/src/services/copyService.ts` | baru | API client eksemplar | data | api.ts | P0 |
| `web-staff-vite/src/services/locationService.ts` | baru | API lokasi | data | api.ts | P1 |
| `web-staff-vite/src/services/inspectionService.ts` | baru | API inspeksi | data | api.ts | P1 |
| `web-staff-vite/src/services/maintenanceService.ts` | baru | API pemeliharaan | data | api.ts | P1 |
| `web-staff-vite/src/types/index.ts` | ubah | +tipe eksemplar | tipe | — | P0 |
| `web-staff-vite/src/router/index.ts` | ubah | +10 route | navigasi | views | P0 |
| `web-staff-vite/src/components/layout/TheSidebar.vue` | ubah | +1 menu | navigasi | — | P0 |
| `web-staff-vite/src/services/bookService.ts` | ubah | +2 fungsi | perluasan | — | P1 |
| `web-staff-vite/src/views/copies/CopiesView.vue` | baru | halaman daftar | UI | copyService | P0 |
| `web-staff-vite/src/views/copies/CopyDetailView.vue` | baru | halaman detail | UI | copyService | P0 |
| `web-staff-vite/src/views/copies/CopyRegisterView.vue` | baru | registrasi | UI | copyService | P0 |
| `web-staff-vite/src/views/copies/CopyScanView.vue` | baru | scan center | UI | copyService | P0 |
| `web-staff-vite/src/views/copies/InspectionsView.vue` | baru | daftar sesi | UI | inspectionService | P1 |
| `web-staff-vite/src/views/copies/InspectionRunView.vue` | baru | jalankan sesi | UI | inspectionService | P1 |
| `web-staff-vite/src/views/copies/MaintenanceView.vue` | baru | pemeliharaan | UI | maintenanceService | P1 |
| `web-staff-vite/src/views/copies/CopyLabelsView.vue` | baru | label | UI | copyService | P1 |
| `web-staff-vite/src/views/copies/CopyReconcileView.vue` | baru | rekonsiliasi | UI | copyService | P2 |
| `web-staff-vite/src/views/copies/CopyActivityView.vue` | baru | aktivitas | UI | copyService | P2 |
| `web-staff-vite/src/components/copies/*.vue` (10 komponen) | baru | badge, tabs, scanner, cart, form, label, picker, card, stats | UI | — | P0/P1 |
| `web-staff-vite/src/views/BooksView.vue` | ubah | +aksi & baris ringkas | perluasan | — | P1 |
| `web-staff-vite/src/views/BookEditorView.vue` | ubah (opsional) | +teks bantuan | konsistensi | — | P2 |
| `web-staff-vite/src/views/TransactionsView.vue` | ubah | +kolom/filter/form/scan | integrasi | — | P1 |
| `web-staff-vite/src/components/common/*` | **tetap** | — | regresi | — | — |
| `web-staff-vite/src/views/{Dashboard,Members,Users,Fines,Reports,Reviews,Notifications,Settings,Roles,StaffManagement,MediaStorage,Categories}View.vue` | **tetap** | — | batasan scope | — | — |
| `web-staff-vite/src/components/layout/{TheHeader,MainLayout}.vue` | **tetap** | — | batasan scope | — | — |
| `web-staff-vite/tailwind.config.js`, `src/style.css`, `package.json` | **tetap** | — | design system | — | — |

### 4.4 Android

| File/Path | Status | Perubahan | Tujuan | Dependensi | Prioritas |
|---|---|---|---|---|---|
| `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/response/CatalogResponse.kt` | ubah | +DTO ketersediaan | DTO | — | P0 |
| `.../data/remote/response/CopyEligibilityResponse.kt` | baru | DTO eligibility + hasil permintaan | DTO | — | P0 |
| `.../data/remote/response/BorrowingResponse.kt` | ubah | +`copyCode`, `conditionOnLoan`, `outcome` | DTO | — | P0 |
| `.../data/model/Book.kt` | ubah | +field ketersediaan | domain | — | P0 |
| `.../data/repository/BookRepository.kt` | ubah | mapping + `resolveQr` | data | — | P0 |
| `.../ui/viewmodel/BookDetailViewModel.kt` | ubah | +availability/canBorrow | state | — | P0 |
| `.../ui/screens/detail/BookDetailScreen.kt` | ubah | +section & label | UI | — | P0 |
| `.../ui/components/CopyAvailabilitySection.kt` | baru | section | UI | — | P1 |
| `.../ui/viewmodel/QrScannerViewModel.kt` | ubah | 4 mode, eligibility, submit permintaan, state hasil | scanner | — | P0 |
| `.../ui/screens/scanner/QRScannerScreen.kt` | ubah | mode baru, hapus LOGIN | scanner | — | P0 |
| `.../ui/navigation/Navigation.kt` | ubah | hapus LOGIN, default mode | navigasi | — | P0 |
| `.../ui/screens/history/HistoryScreen.kt` | ubah | +baris kode | UI | — | P1 |
| `.../data/remote/ApiService.kt` | **tetap** (kecuali perlu) | respons aditif | API | — | — |
| `.../ui/components/{BottomNavBar,CameraQrScanner,QrCodeDisplay,BookCard,CommonComponents}.kt` | **tetap** | — | batasan | — | — |
| `.../ui/theme/*`, `ui/screens/{home,catalog,profile,fine,notification,auth}/**` | **tetap** | — | batasan | — | — |

### 4.5 Dokumentasi

| File/Path | Status | Perubahan |
|---|---|---|
| `docs/architecture/book-copy-management/implementation-blueprint/*` | baru | 12 dokumen ini |
| `docs/architecture/book-copy-management/README.md` | ubah (opsional) | +tautan ke blueprint implementasi |
| Dokumen lama `docs/architecture/book-copy-management/*.md` | **tetap** | arsip; bila ada perubahan keputusan hanya ditambahkan di `11` |

---

## 5. Ringkasan Jumlah File

| Area | Baru | Ubah | Tetap |
|---|---|---|---|
| Backend | 57 | 11 | seluruh sisanya |
| Staff Web | 24 | 7 | 13 view + 12 komponen common |
| Android | 1 | 10 | 51 file |
| Dokumentasi | 12 | 0–1 | dokumen lama |

---

## 6. Estimasi (indikatif, 1 developer)

| Fase | Estimasi | Catatan |
|---|---|---|
| F0 | 2–3 hari | rapat keputusan |
| F1 | 3–4 hari | migration + model |
| F2 | 4–6 hari | command + verifikasi data |
| F3 | 6–8 hari | domain + unit test |
| F4 | 8–10 hari | ±36 endpoint + permission |
| F5 | 5–6 hari | sirkulasi + konkurensi |
| F6 | 8–10 hari | 4 halaman P0 |
| F7 | 8–10 hari | 3 halaman + 2 perluasan |
| F8 | 7–10 hari | termasuk Android + alur permintaan anggota |
| F9 | 4–5 hari | E2E + performa |
| F10 | 5–10 hari | tergantung opname fisik |
| F11 | 3 hari | stabilisasi |
| **Total** | **± 61–82 hari kerja** | tanpa buffer, tanpa cuti |

**Catatan.** Estimasi adalah perkiraan perencanaan, **bukan** hasil pengukuran. Wajib direvisi setelah F1 selesai.

---

## 7. Gerbang Rilis

| Gerbang | Syarat |
|---|---|
| G-1 sebelum F2 | GAP-06 terjawab + backup teruji |
| G-2 sebelum F6 | F4 feature test hijau + permission terpasang |
| G-3 sebelum F9 | F5 konkurensi hijau |
| G-4 sebelum F10 | GAP-10 (printer) dikonfirmasi + label diuji cetak nyata |
| G-5 sebelum F11 | V-1..V-8 lulus + rollback drill berhasil |

---

## 8. Rollback per Fase

| Fase | Rollback |
|---|---|
| F1 | `migrate:rollback` (drop tabel baru) |
| F2 | nonaktifkan command; data backfill dibiarkan |
| F3 | revert kode (tidak ada data baru) |
| F4 | matikan route via feature flag |
| F5 | `COPIES_ENFORCE_CHECKOUT=false` |
| F6–F8 | sembunyikan menu (flag) |
| F9 | — |
| F10 | `COPIES_STOCK_SOURCE=books` |
| F11 | pulihkan route legacy dari tag rilis |

---

## 9. Checklist Roadmap

- [ ] F0 keputusan ditandatangani
- [ ] Setiap fase punya test yang lulus sebelum lanjut
- [ ] Tidak ada fase yang mengubah halaman di luar scope
- [ ] Feature flag tersedia untuk semua cutover
- [ ] File mapping diverifikasi ulang sebelum implementasi (path bisa berubah)
- [ ] Estimasi direvisi setelah F1
- [ ] Rollback drill dilakukan sebelum F10
