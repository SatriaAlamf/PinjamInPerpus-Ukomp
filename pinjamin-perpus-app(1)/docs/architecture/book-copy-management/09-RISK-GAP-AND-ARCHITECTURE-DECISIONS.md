# 09 — RISK, GAP & ARCHITECTURE DECISIONS

> Bagian dari blueprint konsolidasi. **ANALYSIS & DESIGN ONLY.**
> ADR-011 dan ADR-012 sudah diterima sebagai keputusan desain; ADR lain masih **REQUIRES OWNER DECISION** bila disebut di §5.

---

## 1. Cara Membaca Dokumen Ini

Dokumen ini menyatukan tiga lapisan yang saling mengunci:

| Lapisan | Pertanyaan yang dijawab | Isi |
|---|---|---|
| **Risiko** | Apa yang bisa salah, seberapa sering, seberapa parah, siapa yang menanggung? | §2 (RT-*, RO-*, R-*, RR-*, batas performa) |
| **Konflik & temuan** | Di mana dokumen/desain saling bertabrakan atau menyimpang dari kode nyata? | §3 (C-01..C-12), §4 (CR-*, HI-*, ME-*, MI-*) |
| **Keputusan** | Aturan mana yang mengikat implementasi? | §6 (ADR-001..ADR-012), §8 (prioritas + prosedur ADR baru) |

Alur penalaran: **risiko** (apa yang bisa gagal) → **konflik** (mengapa desain bisa gagal) → **gap** (siapa yang harus memutuskan) → **ADR** (keputusan yang mengikat) → **fase** (kapan dikerjakan, lihat `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §13).

Penanda yang dipakai:

- **[GAP]** — pertanyaan terbuka yang belum punya jawaban final.
- **[ASUMSI]** — asumsi desain yang dipakai sementara; wajib diverifikasi.
- **[PERLU KEPUTUSAN PEMILIK]** — hanya pemilik produk/organisasi yang boleh menjawab.

### 1.1 Aturan pembacaan

1. Bila dokumen lain bertentangan dengan dokumen ini, urutan prioritas di §8 menang.
2. ADR tidak boleh "disesuaikan diam-diam" saat implementasi; perubahan ADR = ADR baru (supersede).
3. Angka probabilitas/dampak di §2 adalah **penilaian desain**, bukan hasil pengukuran produksi.
4. Setiap risiko yang tidak punya mitigasi teknis harus punya mitigasi operasional (SOP/backup/pelatihan).

### 1.2 Pemetaan dokumen sumber

Dokumen ini disusun dari blueprint 21 dokumen + README. Rujukan silang memakai nama file konsolidasi:

| Dokumen sumber | File konsolidasi |
|---|---|
| audit repositori + arsitektur aktual | `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` §7 |
| requirement, workflow, lifecycle | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §2–§4 |
| skema, ERD, migrasi | `03-DATABASE-AND-MIGRATION-DESIGN.md` §4 |
| backend, API, error | `04-BACKEND-AND-API-SPECIFICATION.md` §5 |
| inspeksi, maintenance, audit | `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` |
| strategi test & QA | `07-TESTING-AND-QUALITY-ASSURANCE.md` |
| roadmap fase & blueprint file | `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §13 |
| ADR + design review | dokumen ini (§4, §6) |

> **[ASUMSI]** Tabel di atas adalah pemetaan konseptual. Log historis di §4.5 masih memakai penomoran dokumen sumber (mis. `03`, `06`) karena itu catatan audit apa adanya; nomor tersebut **bukan** instruksi rujukan bagi pembaca dokumen konsolidasi.

---

## 2. Register Risiko

### 2.1 Risiko teknis

| ID | Deskripsi | Dampak | Probabilitas | Mitigasi | Fase | Pemilik |
|---|---|---|---|---|---|---|
| RT-01 | `books.stock` (cache turunan) drift dari `book_copies` | Katalog & guard pinjam memakai angka salah; pinjaman ditolak/diterima keliru | sedang | Observer hitung ulang absolut (bukan increment); `books:recalculate-stock` harian; health `cache_mismatch_books`; test I-15..I-20 | F2, F4 | Backend |
| RT-02 | Double-loan lewat jalur tulis di luar service (seeder, query manual, controller lama) | Dua baris `borrowings` aktif untuk satu eksemplar | rendah setelah ADR-012 | Generated column `active_copy_id` + `UNIQUE uq_borrowings_active_copy`; error 1062 → `409 COPY_ALREADY_ON_LOAN` | F1, F3 | Backend/DBA |
| RT-03 | Tabrakan `copy_code` saat generate massal | Insert gagal; bulk berhenti di tengah | rendah | Unique index + retry 5× di `CopyCodeGenerator`; generator satu jalur | F1, F2 | Backend |
| RT-04 | Nilai enum `overdue` basi bila scheduler mati | Laporan berbasis `status` berbeda dari UI berbasis `due_date` | sedang | Sumber kebenaran `due_date` (O-1..O-4); health `last_scheduler_run` | F5 | Backend/Ops |
| RT-05 | Reprint label menimpa `label_status='applied'` | LB-03 dilanggar; eksemplar berlabel dianggap belum berlabel | sedang | Matriks reprint (`applied` tetap `applied`); `LabelPrintPolicy`; endpoint "catat cetak" bukan "hasilkan PDF" | F7 | Backend/Frontend |
| RT-06 | `result=not_found` diterima untuk eksemplar `on_loan` | Eksemplar yang sedang dipinjam ditandai hilang | sedang | Guard `409 INVALID_INSPECTION_RESULT`; gunakan `skipped` | F8 | Backend |
| RT-07 | Timezone aplikasi `UTC` vs operasi WIB | `reserved_until`, `due_date`, sesi inspeksi, denda bergeser 7 jam/1 hari | **tinggi** | TZ-1..TZ-5 (simpan UTC, `DATE` untuk kalender, `startOfDay` eksplisit WIB, `->timezone('Asia/Jakarta')`) | F0, F5 | Ops/Backend |
| RT-08 | `pending_label` + kondisi `poor`/`damaged` tanpa jalan keluar | Eksemplar hibah rusak tidak bisa masuk koleksi | sedang | Transisi T-02b `pending_label → maintenance` + CD-06 | F3 | Backend |
| RT-09 | Perubahan kontrak API memecah klien lama | Mobile/web versi lama error | sedang | `stock` tetap ada (ADR-004); field baru nullable + fallback; `available_copies` aditif | F5, F10 | Backend/Frontend |
| RT-10 | Bulk insert memicu N× `UPDATE books` lewat observer | Backfill lambat/timeout | sedang | `withoutEvents` + satu rekalkulasi (D-5) | F4 | Backend |
| RT-11 | Logika frontend (kondisi, badge, layout label, debounce) tanpa test otomatis | Regresi lolos ke produksi | **tinggi** | UAT-01..UAT-12 wajib (ADR-008); review manual setiap perubahan layout | F6–F8 | Frontend/QA |
| RT-12 | Salah klasifikasi tipe QR (member vs copy vs buku) | Scan ditolak / salah entitas | rendah | Urutan resolver ADR-010; validasi regex sebelum query | F2, F10 | Backend |
| RT-13 | Test konkurensi lolos palsu di sqlite `:memory:` (`lockForUpdate` no-op) | Jaminan anti-double-loan tidak terbukti | **tinggi** | Koneksi MySQL untuk I-10..I-14 & I-27 (gerbang G-3) | F1–F3 | QA/DevOps |
| RT-14 | Generated column `STORED` gagal pada MySQL versi lama | Migrasi F1 gagal | rendah | Verifikasi versi MySQL 8 di staging sebelum rilis | F1 | DBA |
| RT-15 | Inspeksi massal menutupi kehilangan (semua `skipped`) | Kehilangan tidak terdeteksi | sedang | Flag 2 sesi berturut + verifikasi admin + audit | F8 | Backend/Admin |

### 2.2 Risiko bisnis/operasional (RO-01..RO-10)

| # | Risiko | Kemungkinan | Dampak | Mitigasi |
|---|---|---|---|---|
| RO-01 | Scheduler mati | sedang | tinggi | Health check + alert |
| RO-02 | Staf lupa menandai label applied | **tinggi** | sedang | Laporan "belum berlabel" + pengingat |
| RO-03 | Timezone UTC menggeser tanggal | **tinggi** | sedang | §1 (timezone) |
| RO-04 | Stiker salah tempel | sedang | tinggi | SOP + event `label_mismatch` |
| RO-05 | Disk penuh | rendah | sedang | Monitoring + retensi |
| RO-06 | Backup tidak teruji | sedang | tinggi | Uji restore bulanan |
| RO-07 | Staff menandai lost terlalu cepat | sedang | tinggi | Guard 2 sesi + verifikasi admin |
| RO-08 | Printer tidak tersedia | sedang | rendah | Cetak ditunda; buku tetap bisa dipinjam setelah label ditempel |
| RO-09 | Rollback setelah data manual masuk | rendah | tinggi | Feature flag + backup |
| RO-10 | Pelatihan tidak dilakukan | sedang | tinggi | SOP + sesi wajib |

Catatan RO-03 (timezone) — opsi yang dipertimbangkan:

| Opsi | Perubahan | Risiko |
|---|---|---|
| **A. Ubah `app.timezone` ke `Asia/Jakarta`** | 1 baris config | Data lama (tersimpan UTC) dibaca sebagai WIB → pergeseran 7 jam pada seluruh timestamp historis |
| **B. Pertahankan UTC, eksplisitkan WIB di domain** | Helper `wib()` + cast tanggal | Lebih aman, lebih verbose |
| **C. Ubah timezone + migrasi data** | Config + `UPDATE` semua timestamp | Paling benar, paling berisiko |

> Rekomendasi blueprint: **B untuk fase ini**.
> **[GAP]** Apakah data produksi sudah signifikan? Bila `borrowings` masih kosong (seperti DB lokal), opsi **A** lebih murah dan sebaiknya diambil **sebelum** fitur ini rilis. Status: **[PERLU KEPUTUSAN PEMILIK]**.

### 2.3 Risiko migrasi data

| # | Risiko | Kemungkinan | Dampak | Mitigasi |
|---|---|---|---|---|
| R-01 | `books.stock` tidak akurat | **tinggi** | Eksemplar fiktif/hilang | `label_status=pending` + verifikasi fisik wajib |
| R-02 | Peminjaman aktif > stok | sedang | Backfill gagal memetakan | `target = MAX(stock, active_loans)` |
| R-03 | Migration lama saat tabel besar | rendah (data kecil) | Downtime | `ALTER` aditif; MySQL 8 online DDL |
| R-04 | Generator `copy_code` tabrakan | rendah | Insert gagal | Unique index + retry 5× |
| R-05 | Klien lama pecah | sedang | App error | Cache `stock` dipertahankan |
| R-06 | Staf memakai eksemplar `pending` label | **tinggi** | Buku tanpa identitas beredar | Guard LB-03 di service + UI |
| R-07 | Scheduler reservasi belum jalan | sedang | Eksemplar terkunci | Command harian + alert |
| R-08 | Timezone `UTC` menggeser `due_date` | sedang | Denda salah | Semua perbandingan tanggal eksplisit WIB |
| R-09 | Rollback sebagian meninggalkan data campur | rendah | Inkonsistensi | Feature flag + command rollback per tahap |
| R-10 | Foto kondisi memenuhi storage | sedang | Biaya | Batas ukuran + kompresi + retensi (GAP-08) |

Risiko R-01 adalah **satu-satunya yang memblokir migrasi** (GAP-06). Bila stok tidak akurat: backfill tetap dijalankan, seluruh eksemplar hasil backfill diberi `label_status = pending`, dan verifikasi fisik dilakukan sebelum eksemplar dapat dipinjam.

### 2.4 Risiko keamanan residual

| # | Risiko | Tingkat | Catatan |
|---|---|---|---|
| RR-01 | Petugas memakai akun admin bersama | tinggi | Kebijakan organisasi, bukan teknis |
| RR-02 | QR difotokopi & ditempel di buku lain | sedang | Mitigasi: `label_mismatch` event + verifikasi fisik |
| RR-03 | `copy_code` ditebak berurutan | rendah | Tidak memberi akses; hanya informasi |
| RR-04 | Inspeksi massal menyembunyikan kehilangan | sedang | Deteksi 2 sesi berturut + audit |
| RR-05 | Backup database tidak teruji | sedang | Di luar cakupan dokumen keamanan |
| RR-06 | Timezone `UTC` menggeser batas hari | sedang | Lihat §2.2 (RO-03) |

Temuan keamanan aktual yang mendasari risiko di atas (wajib ditutup di F0):

| # | Tingkat | Temuan | Bukti | Dampak |
|---|---|---|---|---|
| SEC-01 | **Kritis** | Password plaintext ditanamkan ke QR member & dapat diunduh PNG | `web-staff-vite/src/views/MembersView.vue:217-226, 536` | Kredensial tercetak di kartu anggota |
| SEC-02 | **Kritis** | `ScanMode.LOGIN` membaca `password` dari QR lalu login otomatis | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/ui/viewmodel/QrScannerViewModel.kt:100-127` | Kredensial berpindah antar perangkat tanpa enkripsi |
| SEC-03 | **Tinggi** | Tidak ada pemisahan admin vs petugas | `backend-laravel/app/Models/User.php:121-124`, `backend-laravel/app/Http/Middleware/EnsureStaffOrAdmin.php` | Petugas bisa hapus buku, ubah setting, kelola user |
| SEC-04 | **Tinggi** | `tester` mendapat akses penuh | `backend-laravel/app/Models/User.php:121-124` | Bila akun tester bocor → akses total |
| SEC-05 | **Tinggi** | `HttpLoggingInterceptor(BODY)` selalu aktif di Android | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiConfig.kt` | Token & data pribadi di logcat |
| SEC-06 | **Tinggi** | Demo credential tercetak di halaman login | `web-staff-vite/src/views/LoginView.vue:11-12, 114-123` | Kredensial default diketahui publik |
| SEC-07 | **Sedang** | `scanReturn()` mencari pinjaman aktif hanya dari `book_id` | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:576-578` | Mengembalikan pinjaman milik member lain |
| SEC-08 | **Sedang** | Tidak ada rate limit pada endpoint scan/borrow | `backend-laravel/routes/api.php` | Enumerasi & penyalahgunaan |
| SEC-09 | **Sedang** | Base URL ngrok hardcoded | `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/data/remote/ApiConfig.kt` | Trafik berpotensi ke host pihak ketiga |
| SEC-10 | **Sedang** | Role hanya dicek saat login di klien | `web-staff-vite/src/stores/auth.ts:22` | `localStorage.user` dimanipulasi = bypass UI |
| SEC-11 | **Sedang** | Tidak ada audit log | tidak ada tabel | Tidak bisa investigasi kehilangan |
| SEC-12 | **Rendah** | `isbn` unik memaksa staff memakai ISBN palsu | `backend-laravel/database/migrations/2024_01_02_000003_create_books_table.php` | Data kotor |

Temuan terkait yang dicatat terpisah sebagai **SEC-13 — race condition** (tidak ada transaksi):

| File | Baris | Risiko |
|---|---|---|
| `BorrowingController::store()` | 110-208 | Dua member bisa meminjam eksemplar terakhir |
| `BorrowingController::confirm()` | 211-281 | Konfirmasi ganda |
| `BorrowingController::returnBook()` | 283-334 | Pengembalian ganda |
| `Mobile\BorrowingController::requestBorrow()` | — | Sama |

### 2.5 Risiko performa & batas skalabilitas

Batas praktis desain ini:

| Dimensi | Nyaman sampai | Bottleneck pertama |
|---|---|---|
| Eksemplar | 100.000 | Query agregat katalog |
| Peminjaman/tahun | 100.000 | Ukuran `book_copy_events` |
| Pengguna bersamaan | 50 | Koneksi MySQL |
| Inspeksi/sesi | 5.000 eksemplar | Waktu scan manusia, bukan sistem |

Yang **tidak perlu** dilakukan sekarang:

| Item | Alasan |
|---|---|
| Redis untuk cache stok | Kolom `books.stock` sudah cukup |
| Queue untuk transisi status | Transisi harus sinkron agar konsisten |
| Partisi tabel | Data masih kecil |
| CDN untuk cover | Di luar cakupan |
| Denormalisasi lebih jauh | `book_id` di `borrowings` sudah cukup |

Bila batas terlampaui: cache `available_copies` di kolom (bukan subquery), partisi/arsip `book_copy_events` per tahun, materialized summary `daily_stats`, connection pooling (ProxySQL). **Tidak disarankan** untuk fase ini: read replica, sharding, Redis cluster, microservice.

> **[ASUMSI]** Seluruh angka performa adalah estimasi desain, bukan benchmark. Ambang monitoring: checkout p95 > 500 ms, daftar eksemplar p95 > 300 ms, deadlock > 0, selisih cache > 0.

---

## 3. Konflik Desain C-01..C-12

| ID | Konflik | Sumber bukti path:line | Keputusan | Status |
|---|---|---|---|---|
| C-01 | `books.isbn` NOT NULL UNIQUE vs kebutuhan buku tanpa ISBN | `backend-laravel/database/migrations/2024_01_02_000003_create_books_table.php` | `isbn` → nullable, drop unique, tambah index (lihat `03-DATABASE-AND-MIGRATION-DESIGN.md` §4) | SELESAI (desain) |
| C-02 | `books.stock` sebagai sumber kebenaran vs copy-based | `backend-laravel/app/Models/Book.php:96` | `stock` menjadi **cache turunan** yang dipelihara observer; kontrak API tidak berubah (ADR-004) | SELESAI (ADR-004) |
| C-03 | `borrowings.book_id` NOT NULL | `backend-laravel/database/migrations/2024_01_02_000004_create_borrowings_table.php` | Tambah `book_copy_id` nullable; `book_id` tetap (denormalisasi sengaja) | SELESAI (desain) |
| C-04 | `borrowings.book_condition` mencampur kondisi & status hilang | `backend-laravel/database/migrations/2026_02_23_000004_update_book_condition_enum.php` | `lost` dipindah ke `circulation_status`; enum kondisi jadi `excellent,good,fair,poor,damaged` (ADR-002, ADR-011) | SELESAI (ADR-002/011) |
| C-05 | QR lama berisi `{"type":"book","id":..,"isbn":..,"title":..}` | `backend-laravel/app/Http/Controllers/Api/BookController.php` (`qrCode()`), `Mobile\CatalogController::findByQr()` | Resolver QR menerima **format lama dan baru** (ADR-010) | SELESAI (ADR-010) |
| C-06 | `book_condition_borrow` ditulis tapi tidak ada di DB & tidak fillable | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:223` | Bug laten; hapus penulisan field (tanpa kolom baru) di F0 | SELESAI SEBAGIAN — **[ASUMSI]** pilihan hapus vs kolom baru ditetapkan saat F0 |
| C-07 | `returnedTo` di-eager-load tapi relasi tidak ada | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:197` | `GET /api/borrowings/{id}` berpotensi 500 — perbaiki sebelum integrasi (F0) | SELESAI (rencana F0) |
| C-08 | `stock` di-`decrement` saat lost | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:309` | Ganti dengan transisi status eksemplar; `decrement` dihapus (ADR-004) | SELESAI (desain) |
| C-09 | Tidak ada transaksi DB pada alur pinjam/kembali | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php` (`store()`, `returnBook()`) | Semua transisi wajib `DB::transaction` + `lockForUpdate`, diperkuat unique index (ADR-012) | SELESAI (ADR-012) |
| C-10 | Mobile `ScanMode.LOGIN` membaca `password` dari QR member | `mobileandroid/.../ui/viewmodel/QrScannerViewModel.kt:100-127`, `.../ui/screens/ProfileScreen.kt:494-499` | **Hapus mode ini.** QR member saat ini tidak memuat password, jadi mode mati + berbahaya bila dihidupkan (SEC-01, SEC-02) | SELESAI (rencana F0) |
| C-11 | Alur `waiting_return` tidak konsisten: `scanReturn()` hanya mencari `active`/`overdue` | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:576-578` vs `:401` | `book_copy_id` menjadi kunci pencarian; `waiting_return` diperlakukan sama dengan `active` untuk checkin | SELESAI (desain) |
| C-12 | `scanReturn()` mengambil pinjaman aktif **pertama** untuk sebuah `book_id`, bukan milik member yang discan | `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:576-578` (SEC-07) | Wajib cocokkan `member_id` + `book_copy_id`; tanpa itu buku member lain bisa ditutup | SELESAI (desain) |

> C-06 masih menyisakan pilihan teknis (hapus vs kolom baru). Ini **tidak** memblokir skema eksemplar, tetapi wajib diputuskan sebelum F0 ditutup (gerbang G-2).

---

## 4. Temuan Review Independen

Objek review: seluruh blueprint. Peran: Principal Architect independen. Tidak ada kode/migration/config/dependency yang diubah selama review.

Hasil 15 checkpoint:

| # | Checkpoint | Hasil | Catatan |
|---|---|---|---|
| 1 | ERD mencakup semua tabel & relasi baru | **Lulus setelah revisi** | ERD belum memuat relasi `members→book_copies`, `users→book_copies`, `users→copy_inspections`. Ditambahkan. |
| 2 | Identitas eksemplar permanen | Lulus | `ulid` + `copy_code` imutabel (ADR-001), tidak ada jalur regenerasi. |
| 3 | Pemisahan status / kondisi / label | Lulus setelah revisi | Ortogonal (ADR-002), tetapi ada kebocoran `lost` ke `condition_in` di lifecycle, API, dan integrasi. Ditutup ADR-011. |
| 4 | Transaksi mereferensikan eksemplar | Lulus | `borrowings.book_copy_id` nullable untuk histori; `book_id` dipertahankan sengaja. |
| 5 | Riwayat inspeksi pengembalian | Lulus setelah revisi | Tidak ada tabel khusus, dan itu benar — tetapi dokumen tidak pernah menjelaskan di mana datanya tinggal. Dijelaskan di ADR-011 + transisi T-07. |
| 6 | Kompatibilitas perpanjangan & denda | Lulus | Perpanjangan hanya `due_date` (BR-CIRC-08); denda manual (BR-CIRC-07). |
| 7 | Cetak ulang QR tidak mengubah identitas | Lulus setelah revisi | Matriks status label saat reprint belum ada; tanpa itu `applied → printed` akan melanggar LB-03. |
| 8 | Kelengkapan label | Lulus | 80×50 mm + grid A4, tanpa logo, QR ≥ 300 px. |
| 9 | Inspeksi eksemplar yang sedang dipinjam | Lulus setelah revisi | Aturan "`not_found` hanya untuk `available`" ada di narasi, tapi tidak di API; kini menjadi `409 INVALID_INSPECTION_RESULT`. |
| 10 | Konsistensi API | Lulus setelah revisi | Matriks error tidak lengkap; `outcome` tidak ada di kontrak checkin. |
| 11 | Batas peran | Lulus setelah revisi | `InspectionPolicy::complete` bertentangan antar dokumen. |
| 12 | Keamanan double-loan | **Gagal sebelum revisi** | Hanya mengandalkan `lockForUpdate`. Ditutup ADR-012. |
| 13 | Rekonsiliasi migrasi | Lulus setelah revisi | Tahap 5 memfilter `label_status='applied'` padahal hasil backfill `pending` → semua peminjaman aktif gagal dipetakan. |
| 14 | Akses histori lama | Lulus | `returned`/`cancelled` sengaja `book_copy_id = NULL`; dilayani jalur lama. |
| 15 | Rollout bertahap | Lulus | F0–F11 + feature flag; nama flag sempat tidak konsisten (`env` vs `settings`). |

### 4.1 Critical

#### CR-1 — Jalur "hilang saat dipinjam" tidak bisa dieksekusi (kambuhnya C-04)

**Masalah:** `2026_02_23_000004_update_book_condition_enum.php` menetapkan `borrowings.book_condition ∈ (good,fair,poor,damaged,lost)`. Blueprint mendefinisikan `condition_in` sebagai `ENUM('excellent','good','fair','poor','damaged')` — **tanpa `lost`** — tetapi dokumen lifecycle, API, dan integrasi menulis `condition_in = 'lost'`.

**Bukti:** `2026_02_23_000004_update_book_condition_enum.php`; DDL `condition_in` di `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` (transisi T-08); `04-BACKEND-AND-API-SPECIFICATION.md` §5.

**Dampak:** request dengan `condition_in=lost` gagal validasi → fitur kehilangan mustahil dipakai. Memaksa menambah `lost` ke enum akan mengulang persis konflik C-04 yang sedang diperbaiki.

**Resolusi:** ADR-011 — field eksplisit `outcome ∈ {returned, lost}`; `condition_in` **wajib NULL** saat `outcome=lost`; `book_condition=lost` (legacy) dipetakan ke `outcome=lost`. Diterapkan di dokumen workflow, lifecycle, API, web, UI, integrasi, dan ADR.

#### CR-2 — Tidak ada jaminan double-loan di level DB

**Masalah:** desain konkurensi hanya memakai `DB::transaction` + `lockForUpdate`. Tidak ada constraint.

**Bukti:** `04-BACKEND-AND-API-SPECIFICATION.md` §5 (konkurensi); tidak ada unique index pada `borrowings.book_copy_id`.

**Dampak:** seeder, query manual, jalur controller lama (`BorrowingController::store()` masih ada), atau bug di service baru bisa membuat dua baris `borrowings` aktif untuk satu `book_copy_id`. `lockForUpdate` hanya efektif bila **semua** jalur tulis disiplin.

**Resolusi:** ADR-012 — generated column `borrowings.active_copy_id` (`IF(status IN ('pending','active','overdue','waiting_return'), book_copy_id, NULL)`) + `UNIQUE KEY uq_borrowings_active_copy`. Error 1062 dipetakan ke `409 COPY_ALREADY_ON_LOAN`. Diterapkan di skema, ERD, performa, error handling, test I-27, dan ADR.

#### CR-3 — `available_stock` / `borrowed_count` berubah makna tanpa perubahan kode

**Masalah:** `Book.php:96-99` — `available_stock = max(0, stock - borrowed_count)`. Setelah ada eksemplar `maintenance`, `lost`, `pending_label`, identitas `stock - borrowed_count = available_stock` **tidak lagi benar**.

**Bukti:** `backend-laravel/app/Models/Book.php:96-99`, `:137-147`; `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:141`; `Mobile\BorrowingController.php:160`; `ReportController.php:179`; `BorrowingObserver.php:24`.

**Dampak berantai:**

- `BorrowingController.php:141` dan `Mobile\BorrowingController.php:160` memakai `available_stock <= 0` sebagai guard → bisa menolak pinjaman padahal ada eksemplar tersedia, atau sebaliknya.
- `ReportController.php:179` menghitung `total_borrowed = sum(stock) - sum(available_stock)` → eksemplar rusak/hilang terhitung "dipinjam".
- `BorrowingObserver.php:24` memakai `available_stock > 0`.

**Resolusi:** definisi resmi di `03-DATABASE-AND-MIGRATION-DESIGN.md` §4: `borrowed_count`/`available_stock` adalah **accessor yang menghitung `book_copies`**, bukan turunan `stock`. Pekerjaan ini dipindah dari tahap pembersihan ke **F2** — kalau ditunda, seluruh periode dual-write menghasilkan angka salah. `ReportController` diperbaiki di F5.

### 4.2 High

#### HI-1 — `reserved → maintenance` dilarang di tabel, diizinkan di diagram

Diagram lifecycle punya `reserved --> maintenance`; narasi menyatakannya dilarang. Dua pembaca akan menulis dua implementasi berbeda.

**Resolusi:** transisi dihapus dari diagram; dilarang eksplisit dengan jalur pengganti dua langkah (`reserved → available` lalu `available → maintenance`) agar satu transisi = satu guard = satu event.

#### HI-2 — `InspectionPolicy::complete` admin di backend, staff di security

Backend menulis `complete, cancel` = admin; security & API menulis staff. Menyelesaikan sesi inspeksi tidak mengubah status eksemplar, jadi staff aman.

**Resolusi:** `complete` = staff; `create`/`cancel` = admin. Ditulis ulang di backend §otorisasi dan security §policy.

#### HI-3 — `LabelPrintPolicy` tidak ada di security, dan reprint pada `applied` merusak LB-03

Backend mendefinisikan policy-nya; security tidak. Lebih serius: API menulis "reprint → `label_status = printed`" tanpa syarat. Untuk eksemplar yang sudah `applied` dan `available`, itu melanggar LB-03.

**Resolusi:** matriks status reprint ditambahkan: `pending|damaged|printed → printed`, `applied → tetap applied`. Policy + matriks hak akses ditambahkan ke security; endpoint diperjelas sebagai "catat cetak", bukan "hasilkan PDF".

#### HI-4 — Tahap 5 migrasi tidak bisa memetakan peminjaman aktif

Tahap 4 memberi semua eksemplar hasil backfill `label_status = pending`. Tahap 5 mencari kandidat dengan `label_status = 'applied'`. Hasil: **nol kandidat** untuk seluruh peminjaman aktif, semua jatuh ke cabang "eksemplar tidak ditemukan".

**Resolusi:** filter menjadi `label_status IN ('pending','applied')`, dengan penjelasan bahwa ini satu-satunya pengecualian LB-03 dan hanya berlaku sampai buku kembali.

#### HI-5 — `copy_inspections` tidak punya tempat untuk foto, dan tidak punya `updated_at` meski di-upsert

API dan integrasi menyebut foto inspeksi, tetapi DDL tidak punya kolomnya. Scan ulang memakai `upsert` pada `UNIQUE(session, copy)`, tetapi tabel tidak punya `updated_at`.

**Resolusi:** tambah `photos JSON NULL` dan `updated_at`; sinkronkan ERD dan integrasi.

#### HI-6 — FK `borrowings` masih `ON DELETE CASCADE`

Migration `2024_01_02_000004` memakai `cascadeOnDelete()` untuk `member_id` dan `book_id`. Prinsip P-4 menyatakan riwayat tidak boleh hilang. Menghapus satu member akan menghapus seluruh riwayat pinjamnya, dan `book_copy_events` menjadi yatim tanpa konteks peminjam.

**Resolusi:** kedua FK diubah ke `RESTRICT` pada migration yang sama; penonaktifan anggota memakai `members.is_active = false`. Dicatat di skema dan ERD.

#### HI-7 — Matriks error tidak lengkap, klien tidak bisa memetakan respons

Katalog error hanya memuat 17 kode; backend dan observability memakai kode lain (`COPY_ALREADY_ON_LOAN`, `INVALID_INSPECTION_RESULT`, `ADMIN_ONLY`, `LOCK_TIMEOUT`, `DUPLICATE_TITLE`, `MAINTENANCE_INVALID_STATE`).

**Resolusi:** katalog API dijadikan **kanonik** (24 kode) dengan HTTP + endpoint asal; backend dan observability merujuk ke sana. Kelas exception baru ditambahkan ke hierarki exception.

#### HI-8 — Feature flag ditulis sebagai variabel `.env` di satu dokumen dan `settings` di dokumen lain

Backend dan README memakai `BOOK_COPY_ENABLED`; operasional menyatakan dibaca dari tabel `settings` agar bisa dimatikan tanpa deploy. Dua instruksi operasional yang bertentangan.

**Resolusi:** satu sumber — `settings.book_copy_enabled` via `Setting::getBool()`, default `false`, middleware `EnsureBookCopyEnabled` → 503 `FEATURE_DISABLED`. Nama lama dihapus dari roadmap, backend, API, operasional, dan README.

#### HI-9 — `pending_label` + kondisi buruk = jalan buntu

T-02 mensyaratkan `condition ∈ (excellent, good, fair)` untuk menjadi `available`, tetapi tidak ada transisi keluar dari `pending_label` bila kondisi `poor`/`damaged`. E-26 justru menciptakan kasus itu (hibah buku rusak).

**Resolusi:** T-02b baru `pending_label → maintenance` + CD-06 (eksemplar baru berkondisi `poor`/`damaged` tidak boleh langsung `available`).

#### HI-10 — `not_found` pada eksemplar yang sedang dipinjam bisa menandai hilang

API mengizinkan `result = not_found` untuk `copy_code` apa pun. Workflow menyatakan aturan keras bahwa eksemplar `on_loan` tidak boleh dianggap hilang. Aturan itu tidak punya penegakan di API.

**Resolusi:** `result = not_found` hanya untuk `available`; status lain → `409 INVALID_INSPECTION_RESULT`, gunakan `skipped`. Kode ditambahkan ke katalog error dan pesan pengguna.

### 4.3 Medium

| # | Isu | Resolusi |
|---|---|---|
| ME-1 | Migrasi Tahap 3 mengklaim eksemplar "tidak pernah NULL lokasi", padahal kolomnya nullable dan FK `ON DELETE SET NULL` | Klaim dipersempit: hanya hasil backfill yang dijamin punya lokasi |
| ME-2 | Jadwal retry deadlock berbeda: backend (4 percobaan, 50/150/400 ms) vs observability (3 percobaan, acak 20–80 ms) | Disatukan ke 4 percobaan, 50/150/400 ms, hanya untuk 1213/1205 |
| ME-3 | Mobile disuruh mengirim `book_copy_id`, padahal M-1 menyatakan member tidak boleh tahu identitas unit | Dihapus: server memilih eksemplar (ADR-009) |
| ME-4 | E-26 menyebut aksi `available_with_note` yang tidak ada di mana pun | Diganti alur T-02b → T-11 |
| ME-5 | E-18 menulis hard delete "< 5 menit"; API menulis "< 24 jam" | Diseragamkan ke API (≤ 1 event `created`, < 24 jam) |
| ME-6 | Nama event tidak konsisten: `location_change` (E-19) vs `location_changed` (API) | `location_changed` |
| ME-7 | Tabel GAP tidak menunjukkan mana yang sudah dijawab | Kolom "Status di blueprint" ditambahkan |
| ME-8 | Pemetaan `book_condition = lost` ke kolom baru tidak dijelaskan di skema | Ditambahkan: `lost` → `outcome`, bukan `condition_in` |
| ME-9 | Komponen `ConditionForm` tidak punya field `outcome` → jalur hilang tak bisa dipilih di UI | Prop + emit `outcome` ditambahkan; `lost` menonaktifkan form kondisi |
| ME-10 | `ReportController` diperlakukan sebagai pekerjaan tahap pembersihan padahal salah saji terjadi selama dual-write | Dipindah ke F5 dan ditandai wajib |
| ME-11 | `C-12` dipakai di dokumen workflow dan API tetapi tidak ada di tabel konflik requirement | C-11 (alur `waiting_return` tidak konsisten) dan C-12 (`scanReturn` salah member) ditambahkan |

### 4.4 Minor

| # | Isu | Resolusi |
|---|---|---|
| MI-1 | API #2 berbunyi "Daftar satu eksemplar" padahal `POST` = buat | "Buat satu eksemplar" |
| MI-2 | README menyebut "10 ADR"; sebenarnya 12 | Diperbarui |
| MI-3 | Tabel prop UI punya baris rusak (baris `disabled` menempel di dalam blok kutipan) | Dirapikan |
| MI-4 | Integrasi §2.6 memakai judul "per kondisi" padahal kuncinya `outcome` | Judul + tabel diubah |
| MI-5 | Glosarium README tidak mencantumkan `T-02b`, `CD-06` | Diperbarui |
| MI-6 | Backend memakai heading `###` untuk section level-2 | Diperbaiki |

### 4.5 Log revisi yang sudah diterapkan

> Log historis. Kolom "Dokumen" memakai penomoran dokumen sumber (lihat §1.2).

| Dokumen | Bagian | Perubahan | Alasan |
|---|---|---|---|
| `03` | §7 | Tambah C-11, C-12 | Rujukan tanpa definisi |
| `03` | §8 | Kolom "Status di blueprint" | Pembaca tidak tahu mana GAP yang sudah dijawab |
| `03` | §5.3 | BR-CIRC-09 diperjelas (`reserved` = kunci 24 jam, bukan waitlist) | Kabur |
| `04` | §4.3 | Alur kembali dengan pilihan Kembali/Hilang | CR-1 |
| `04` | §8.1, E-07 | `outcome=lost`, `condition_in=NULL` | CR-1 |
| `04` | E-18 | Ambang hard delete diselaraskan | ME-5 |
| `04` | E-19 | `location_change` → `location_changed` | ME-6 |
| `04` | E-26 | Hapus `available_with_note`, arahkan ke T-02b | HI-9 |
| `04` | §10 | Baris matriks `on_loan → lost` memakai `outcome` | CR-1 |
| `05` | §2 diagram | Hapus `reserved → maintenance`; tambah `pending_label → maintenance` | HI-1, HI-9 |
| `05` | §2.1 | T-02 guard kondisi; T-02b baru; T-07/T-08/T-11 guard kondisi | HI-9, CR-1 |
| `05` | §2.2 | Larangan `reserved → maintenance` eksplisit + jalur pengganti | HI-1 |
| `05` | §3.1 | CD-06 | HI-9 |
| `05` | §8 | Hanya `stock` berupa kolom; sisanya accessor | CR-3 |
| `05` | §9 | Skenario 9–12 (double-loan DB, legacy lost, reprint, kondisi awal buruk) | Cakupan test |
| `06` | §3.5 | `photos` + `updated_at` | HI-5 |
| `06` | §4.2 | `active_copy_id` + unique; FK `RESTRICT`; pemetaan `book_condition` | CR-2, HI-6, ME-8 |
| `06` | §5 | Tabel accessor + daftar 11 file terdampak + catatan `ReportController` | CR-3 |
| `07` | §2 ERD | Relasi `members→book_copies`, `users→book_copies`, `users→copy_inspections` | Checkpoint 1 |
| `07` | §4.4 | `photos`, `updated_at` | HI-5 |
| `07` | §5.2 | `active_copy_id`, FK `RESTRICT`, pemetaan legacy | CR-2, HI-6 |
| `08` | Tahap 3 | Klaim lokasi dipersempit | ME-1 |
| `08` | Tahap 5 | Filter label `IN ('pending','applied')` + penjelasan pengecualian | HI-4 |
| `08` | Tahap 7 | Klien lama mendapat field sama; accessor harus sudah diubah di F2 | CR-3 |
| `08` | Tahap 8 | V-2/V-3 memakai daftar status eksplisit | Query ambigu |
| `08` | Tahap 9 | Accessor pindah ke F2/F5 | CR-3 |
| `08` | §7 rollback | `setting book_copy_enabled` | HI-8 |
| `09` | §5.1 | `InspectionPolicy::complete` = staff | HI-2 |
| `09` | §6.4 | Jadwal retry 4 percobaan | ME-2 |
| `09` | §7.1 | Kode error dilengkapi + rujukan katalog | HI-7 |
| `09` | §9 | Flag = `settings`, bukan env | HI-8 |
| `10` | §2 #2 | "Buat satu eksemplar" | MI-1 |
| `10` | §3.6 | Rujukan `outcome=lost` | CR-1 |
| `10` | §3.9 | Efek reprint mengikuti matriks reprint | HI-3 |
| `10` | §3.11 | Kontrak `outcome` + validasi `condition_in` | CR-1 |
| `10` | §3.12 | `photos`, guard `not_found`, `INVALID_INSPECTION_RESULT` | HI-5, HI-10 |
| `10` | §4.1 | Semantik `stock`/`borrowed_count`/`available_stock` | CR-3 |
| `10` | §4.4 | Pemilihan eksemplar di dalam transaksi + lock | Race condition |
| `10` | §4.5 | Pemetaan legacy `lost` | CR-1 |
| `10` | §6 | Katalog error kanonik 24 kode | HI-7 |
| `11` | §9 | Mobile tidak mengirim `book_copy_id` | ME-3 |
| `12` | §6.4 | Langkah pilih Kembali/Hilang | CR-1 |
| `13` | §6.3 | Prop/emit `outcome` | ME-9 |
| `14` | §7 | Catatan status setelah cetak | HI-3 |
| `14` | §7.2 | Matriks status reprint | HI-3 |
| `15` | §2.5/2.6 | Kunci `outcome`, `condition_in` NULL saat lost | CR-1 |
| `15` | §5.2 | Foto inspeksi → `copy_inspections.photos` | HI-5 |
| `16` | §3.2 | Catatan cakupan cetak ulang | HI-3 |
| `16` | §4.2 | Tabel policy lengkap + helper `StaffAccess` | HI-2, HI-3 |
| `17` | §3.2 | Accessor, bukan cache | CR-3 |
| `17` | §3.3 | Observer hanya menulis `stock` | CR-3 |
| `17` | §4.3 | Rekomendasi dibalik: jangan baca cache turunan | CR-3 |
| `17` | §7 | Baris index `uq_borrowings_active_copy` | CR-2 |
| `18` | §3 | `CopyAlreadyOnLoanException`, `InvalidInspectionResultException` | HI-7 |
| `18` | §4.1/4.2 | C-7 + jadwal retry selaras | CR-2, ME-2 |
| `18` | §10.1 | Pesan untuk kode baru | HI-7 |
| `19` | §4.2/§4.4 | I-25..I-29 baru; I-14 diselaraskan; I-25 duplikat → I-30 | Cakupan regresi + ID unik |
| `20` | §5.1/5.2/§8 | Flag `settings` | HI-8 |
| `21` | index + §Ringkasan | ADR-011, ADR-012 | CR-1, CR-2 |
| `21` | ADR-002 | Amandemen: `lost` tidak pernah masuk `condition_in` | CR-1 |
| `README` | §2, §4, §6 | Jumlah ADR, glosarium, F2, nama flag | MI-2, MI-5, CR-3 |

Proposed corrections ringkas — semuanya **Diterapkan**, tidak ada yang ditolak:

| Prioritas | Koreksi | Status |
|---|---|---|
| P0 | Ganti `condition_in='lost'` dengan `outcome` di seluruh dokumen (ADR-011) | **Diterapkan** |
| P0 | Tambah `active_copy_id` + unique index (ADR-012) | **Diterapkan** |
| P0 | Definisikan ulang `available_stock`/`borrowed_count` sebagai accessor dari `book_copies`; pindahkan ke F2 | **Diterapkan** |
| P1 | Larang `reserved → maintenance` langsung; tambah T-02b/CD-06 | **Diterapkan** |
| P1 | Seragamkan policy inspeksi (complete = staff) | **Diterapkan** |
| P1 | Matriks reprint label + `LabelPrintPolicy` di security | **Diterapkan** |
| P1 | Perbaiki filter label Tahap 5 | **Diterapkan** |
| P1 | `copy_inspections.photos` + `updated_at` | **Diterapkan** |
| P1 | FK `borrowings` CASCADE → RESTRICT | **Diterapkan** |
| P1 | Katalog error kanonik 24 kode | **Diterapkan** |
| P1 | Guard `not_found` untuk eksemplar non-`available` | **Diterapkan** |
| P2 | Satu sumber feature flag (`settings`) | **Diterapkan** |
| P2 | Sinkronisasi retry, nama event, ambang hard delete, klaim lokasi | **Diterapkan** |
| P2 | C-11, C-12, status GAP, glosarium, judul tabel | **Diterapkan** |

Tidak ada koreksi yang ditolak. Tidak ada usulan yang menambah tabel baru — review justru menolak tiga tabel (`return_inspections`, `copy_investigations`, `loan_items`) dan mempertahankan keputusan awal.

### 4.6 Verdict & pernyataan batas

**READY WITH CONDITIONS**

Blueprint koheren secara internal: tidak ada lagi kontradiksi enum, tidak ada jalur status yang buntu, setiap transisi punya guard dan event, setiap tabel punya alasan keberadaan, dan setiap error punya kode yang bisa dipetakan klien. Tiga temuan Critical ditutup dengan keputusan arsitektur yang mengikat (ADR-011, ADR-012, dan definisi ulang accessor `Book`).

Syarat yang harus dipenuhi lebih dulu:

1. **G-1 (GAP-06)** — satu-satunya pertanyaan bisnis yang masih memblokir migrasi data.
2. **G-2 (F0)** — empat bug penghalang diperbaiki sebelum skema disentuh.
3. **G-3 (MySQL test)** — tanpa ini, jaminan anti-double-loan tidak bisa dibuktikan.
4. **G-5 (persetujuan pemilik)** — tidak ada implementasi sebelum ini.

Bila G-1..G-3 terpenuhi, blueprint layak dijadikan acuan implementasi langsung (F1 → F11).

Pernyataan batas:

- Review tidak mengeksekusi DDL, tidak membuat migration, tidak mengubah kode, konfigurasi, atau dependency.
- Seluruh perubahan review hanya file Markdown di folder dokumen ini.
- Angka performa, ukuran stiker, dan estimasi beban tetap **estimasi desain**, bukan hasil benchmark.
- Data produksi tidak diakses. Verifikasi terhadap DB hanya pada instance lokal (`books`=15, `borrowings`=0, `members`=2, `users`=4).

---

## 5. GAP / Pertanyaan Terbuka

### 5.1 GAP-01..GAP-10

| ID | Pertanyaan | Opsi jawaban | Dampak bila tidak dijawab | Status | Dijawab di mana |
|---|---|---|---|---|---|
| GAP-01 | Apakah `petugas` boleh melakukan retirement eksemplar, atau hanya `admin`? | (a) admin saja; (b) admin + petugas dengan audit wajib | Middleware & UI tidak bisa difinalkan; risiko penyalahgunaan retire | **TERJAWAB** — desain: admin saja; **[PERLU KEPUTUSAN PEMILIK]** untuk konfirmasi | `04-BACKEND-AND-API-SPECIFICATION.md` §5, security §3.2 |
| GAP-02 | Format kode final: `PIP-EX-XXXX-XXXX` (16 char) atau `PIP-EX-{ULID}` (33 char)? | (a) 16 char; (b) 33 char | Ukuran QR & tata letak label berubah; generator berubah | **TERJAWAB sementara** — 16 char (ADR-001); **[PERLU KEPUTUSAN PEMILIK]** persetujuan pustakawan | ADR-001; `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §2 |
| GAP-03 | Apakah reservasi/waitlist masuk scope? | (a) tidak (hanya `reserved` 24 jam); (b) waitlist fase berikut | Ekspektasi pengguna (FAQ mobile) tidak terpenuhi | **TERJAWAB** — tidak ada waitlist (ADR-009) | ADR-009; mobile §7 |
| GAP-04 | Apakah satu transaksi peminjaman harus multi-item? | (a) ya, `loan_batch_id`; (b) satu item per transaksi | Skema & endpoint checkout berubah | **TERJAWAB** — ya, via `loan_batch_id` (ADR-003) | ADR-003 |
| GAP-05 | Apakah perlu denda per-eksemplar (bukan per-peminjaman)? | (a) per eksemplar (`fine_cases.book_copy_id`); (b) per peminjaman | Struktur denda & laporan | **TERJAWAB** — ya, per eksemplar | integrasi denda; `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` |
| GAP-06 | Sumber data jumlah eksemplar awal: apakah `books.stock` dianggap benar? | (a) akurat → backfill langsung; (b) tidak akurat → semua `label_status=pending` + verifikasi fisik | **BLOKIR MIGRASI.** Kualitas data awal & kepercayaan katalog | **REQUIRES OWNER DECISION** — **[GAP]** | belum dijawab; gerbang G-1 |
| GAP-07 | Apakah lokasi rak sudah punya skema baku (mis. `A-01-03`)? | (a) `VARCHAR(20)` bebas; (b) skema baku terstruktur | Seed `locations` & validasi input | **TERJAWAB sementara** — bebas; **[PERLU KEPUTUSAN PEMILIK]** bila butuh baku | `03-DATABASE-AND-MIGRATION-DESIGN.md` §4 |
| GAP-08 | Retensi foto bukti kondisi: berapa lama? | (a) 1095 hari (3 tahun); (b) lebih lama/permanen | Storage, biaya, kepatuhan privasi | **TERJAWAB sementara** — 1095 hari; **[PERLU KEPUTUSAN PEMILIK]** kebijakan | operasional §4.2 |
| GAP-09 | Apakah stiker perlu logo? | (a) tanpa logo; (b) dengan logo | Tata letak label final | **TERJAWAB** — tanpa logo | label spec Q-05 |
| GAP-10 | Target perangkat cetak: laser A4 atau thermal label? | (a) A4 laser 80×50 mm; (b) thermal label | Ukuran, margin, metode cetak (ADR-006) | **TERJAWAB sementara** — A4 laser; **[PERLU KEPUTUSAN PEMILIK]** verifikasi printer | ADR-006; label spec §8; gerbang G-4 |

Catatan status:

- **[GAP]** hanya GAP-06 yang benar-benar belum dijawab.
- GAP-01, GAP-02, GAP-07, GAP-08, GAP-10 sudah punya jawaban desain, tetapi masih membutuhkan konfirmasi/kebijakan pemilik sebelum produksi.

### 5.2 Daftar keputusan yang masih memblokir implementasi

| # | Keputusan | Memblokir | Pemilik | Gerbang |
|---|---|---|---|---|
| 1 | Apakah `books.stock` akurat? (GAP-06) | Kualitas backfill & strategi verifikasi fisik | Pemilik produk / pustakawan | **G-1** |
| 2 | Perbaikan F0: C-06, C-07, C-10, SEC-01 | Semua pengujian fitur baru (bug lama menutupi bug baru) | Backend + mobile + web | **G-2** |
| 3 | Koneksi test MySQL untuk I-10..I-14 & I-27 | Bukti anti-double-loan | QA/DevOps | **G-3** |
| 4 | Verifikasi printer A4 laser tersedia (GAP-10) | UAT tata letak label | Operasional | **G-4** |
| 5 | Persetujuan pemilik untuk mulai implementasi | Seluruh F1–F11 | Pemilik | **G-5** |
| 6 | Konfirmasi retire = admin saja (GAP-01) | Middleware `admin-only` & UI | Pemilik | sebelum F5 |
| 7 | Format kode final (GAP-02) | `CopyCodeGenerator` + ukuran QR | Pustakawan | sebelum F2 |
| 8 | Retensi foto (GAP-08) | Job pembersihan storage | Pemilik/kebijakan | sebelum produksi |
| 9 | Timezone: opsi A/B/C | `reserved_until`, `due_date`, denda | Ops/Pemilik | sebelum F0/F5 |

---

## 6. Architecture Decision Records

ADR bersifat mengikat implementasi. Mengubah ADR = mengubah desain, bukan sekadar detail kode.

### 6.1 Tabel indeks ADR

| ADR | Judul | Status | Dampak |
|---|---|---|---|
| ADR-001 | Identitas ganda: ULID internal + `copy_code` manusiawi | Accepted | Skema `book_copies`, generator kode, format QR, label |
| ADR-002 | Tiga dimensi ortogonal: status sirkulasi, kondisi, label | Accepted | Lifecycle, skema, badge UI, validasi |
| ADR-003 | `loan_batch_id` menggantikan tabel `loan_items` | Accepted | Skema `borrowings`, endpoint checkout, laporan |
| ADR-004 | `books.stock` menjadi cache turunan | Accepted | Observer, katalog, accessor `Book`, rekonsiliasi |
| ADR-005 | `overdue` diturunkan dari `due_date`, bukan status tersimpan | Accepted (dengan kompromi) | Laporan, denda, scheduler, mobile |
| ADR-006 | Cetak label: browser print dulu, PDF server nanti | Accepted | Halaman label, dependency, SOP cetak |
| ADR-007 | Flag `needs_investigation` menggantikan tabel investigasi | Accepted | Skema, command inspeksi, laporan |
| ADR-008 | Tooling test frontend ditunda | **Deferred** | QA web, UAT wajib |
| ADR-009 | Reservasi/waitlist tidak masuk fase ini | Accepted | Scope, FAQ mobile, status `reserved` |
| ADR-010 | Payload QR eksemplar: kode polos, bukan JSON | Accepted | Format QR, resolver, mobile |
| ADR-011 | Pengembalian memakai `outcome`, bukan `condition_in = 'lost'` | Accepted | API checkin, UI form, test legacy |
| ADR-012 | Double-loan dicegah di level DB lewat generated column + unique index | Accepted | Skema `borrowings`, error 409, test konkurensi |

### 6.2 ADR-001..ADR-012 (verbatim)

#### ADR-001 — Identitas Ganda: ULID Internal + `copy_code` Manusiawi

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `06-DATABASE-ARCHITECTURE.md` §3.2, `14-QR-AND-STICKER-SPECIFICATION.md` §3
**Rujukan konsolidasi:** `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; label spec §3

##### Context

Setiap eksemplar fisik butuh identitas yang:
1. tidak pernah berubah (dicetak di stiker),
2. bisa dibaca manusia dan diketik manual bila QR rusak,
3. tidak mudah ditebak dari endpoint publik,
4. cukup pendek agar QR tetap terbaca pada stiker 80×50 mm.

Kode aktual memakai auto-increment `id` untuk buku (`books.id`) dan QR memuat `{"type":"book","id":7}`.

##### Decision

Simpan **dua** identitas pada `book_copies`:

| Kolom | Format | Panjang | Dipakai untuk |
|---|---|---|---|
| `ulid` | ULID | 26 | referensi internal, relasi, JSON API |
| `copy_code` | `PIP-EX-{4digit}-{4digit}` | 16 | QR, stiker, input manual, komunikasi |

Keduanya **imutabel**. `copy_code` tidak pernah di-`UPDATE`.

##### Consequences

**Positif:**
- QR 16 karakter → modul lebih besar → terbaca kamera murah.
- Input manual mungkin (`PIP-EX-0007-0003` bisa didikte lewat telepon).
- `ulid` mencegah enumerasi sekuensial bila `copy_code` suatu saat diekspos.
- `copy_code` punya makna visual (nomor judul vs nomor eksemplar) → membantu staff menemukan rak.

**Negatif:**
- Dua kolom unik = dua index unik.
- Generator harus menjaga keduanya unik (retry 5×).
- `copy_code` membocorkan jumlah eksemplar per judul. Dapat diterima: informasi ini sudah publik di katalog.

**Netral:**
- `copy_code` bukan pengganti `id` untuk foreign key — tetap pakai `id`/`ulid` agar tidak ada cascade string.

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hanya `id` auto-increment | QR terlalu pendek/mudah ditebak; tidak ada makna visual |
| Hanya ULID | 26 karakter → QR padat → sering gagal di kamera murah |
| UUID v4 | 36 karakter, sama masalahnya dengan ULID tapi lebih panjang |
| Kode acak 8 karakter | Tidak bisa diprediksi artinya, sulit didikte, rawan tabrakan |
| `copy_code` = ISBN + urutan | ISBN tidak unik/tidak selalu ada (C-01) |
| Kode berbasis lokasi rak | Lokasi berubah; kode tidak boleh berubah |

##### Catatan implementasi

- `CopyCodeGenerator` bertanggung jawab atas keduanya.
- Bila `GAP-02` memutuskan format lain, hanya generator yang berubah — skema tidak.

---

#### ADR-002 — Tiga Dimensi Ortogonal: Status Sirkulasi, Kondisi, Label

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `05-BOOK-COPY-LIFECYCLE.md` §1
**Rujukan konsolidasi:** `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.1

##### Context

Sistem lama memakai `borrowings.book_condition` dengan enum `good, fair, poor, damaged, lost` (`2026_02_23_000004_update_book_condition_enum.php`). Satu kolom mencampur:

- kondisi fisik (`good`, `poor`),
- status kehilangan (`lost`),
- dan tidak bisa menyatakan "sedang dipinjam".

Akibatnya tidak mungkin menjawab "eksemplar ini sedang dipinjam **dan** kondisinya buruk".

##### Decision

Pisahkan menjadi tiga kolom independen pada `book_copies`:

| Kolom | Nilai | Sifat |
|---|---|---|
| `circulation_status` | `pending_label, available, reserved, on_loan, maintenance, lost, retired` | eksklusif |
| `condition` | `excellent, good, fair, poor, damaged` | ortogonal |
| `label_status` | `pending, printed, applied, damaged` | siklus sendiri |

`borrowings.book_condition` **dipertahankan** untuk kompatibilitas, tetapi nilainya diturunkan dari `condition_in`.

##### Consequences

**Positif:**
- "Dipinjam dan rusak" kini mungkin.
- `lost` bukan lagi kondisi fisik — buku hilang tidak punya kondisi yang diketahui.
- Inspeksi bisa mencatat kondisi tanpa mengubah status sirkulasi.
- Label punya siklus sendiri (cetak ulang ≠ ubah status).

**Negatif:**
- Tiga kolom harus dijaga konsisten (mis. `damaged` ⇒ `maintenance`).
- Perlu aturan aplikasi, tidak bisa murni constraint DB.
- Data lama perlu dipetakan (`book_condition` → `condition_in`).

**Netral:**
- Enum `condition` berbeda dari enum lama (`good/fair/poor/damaged/lost`) — pemetaan wajib eksplisit.

##### Pemetaan data lama

| `book_condition` lama | `condition` baru |
|---|---|
| `good` | `good` |
| `fair` | `fair` |
| `poor` | `poor` |
| `damaged` | `damaged` |
| `lost` | `NULL` (tidak diketahui) |

> **Amandemen (review):** `lost` **tidak pernah** masuk `condition_in` pada alur baru. Saat pengembalian, gunakan `outcome = 'lost'`; `condition_in` harus `NULL`. Lihat ADR-011.

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Satu kolom `status` gabungan | Persis masalah yang sedang diperbaiki |
| Tambah `is_lost` boolean pada `condition` | Tetap mencampur; `lost` bukan kondisi |
| Pisah tabel `copy_conditions` (histori) | Histori sudah ada di `book_copy_events`; kolom terkini cukup |
| Pakai `borrowings.book_condition` saja | Tidak bisa menyatakan status eksemplar di luar peminjaman |

---

#### ADR-003 — `loan_batch_id` Menggantikan Tabel `loan_items`

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `03-BUSINESS-REQUIREMENTS.md` BR-CIRC-02, `06-DATABASE-ARCHITECTURE.md` §4.2
**Rujukan konsolidasi:** `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §2; `03-DATABASE-AND-MIGRATION-DESIGN.md` §4

##### Context

Requirement BR-CIRC-02: satu transaksi peminjaman bisa berisi beberapa eksemplar (staff memindai 3 buku untuk satu member).

Model saat ini: satu baris `borrowings` = satu `book_id`. Untuk multi-item ada dua pilihan: tabel pivot, atau kelompokkan baris yang sudah ada.

##### Decision

Tambahkan `borrowings.loan_batch_id CHAR(26) NULL`. Baris yang dibuat dalam satu transaksi berbagi `loan_batch_id` yang sama (ULID).

Tidak ada tabel `loan_items`.

##### Consequences

**Positif:**
- Nol tabel baru; nol join baru untuk laporan yang sudah ada.
- Setiap eksemplar tetap punya baris `borrowings` sendiri → denda, jatuh tempo, dan status per eksemplar tetap independen.
- Laporan lama (`ReportController`) tidak perlu diubah.
- Rollback batch = hapus/ batalkan baris dengan `loan_batch_id` sama.

**Negatif:**
- Tidak ada constraint DB yang menjamin konsistensi batch (semua baris harus punya `member_id` sama).
- Butuh validasi aplikasi: `loan_batch_id` hanya dikelompokkan bila `member_id` sama.
- "Satu transaksi" bukan entitas ber-PK; tidak bisa direferensikan FK.

**Netral:**
- `loan_batch_id` nullable → data lama tetap valid.

##### Aturan implementasi

| # | Aturan |
|---|---|
| BT-1 | `loan_batch_id` dihasilkan sekali per `POST /staff/scan/checkout` |
| BT-2 | Semua baris dalam batch wajib `member_id` sama |
| BT-3 | Semua baris dibuat dalam satu `DB::transaction` |
| BT-4 | Pembatalan batch memakai `loan_batch_id`, bukan id individual |
| BT-5 | Batch dengan 1 item tetap diberi `loan_batch_id` (konsisten) |

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tabel `loan_items` (header-detail) | Butuh migrasi data `borrowings` → 2 tabel; memecah semua query laporan |
| `parent_borrowing_id` | Semantik ambigu (baris mana yang induk?) |
| JSON array `book_copy_ids` di satu baris | Tidak bisa di-index, tidak bisa di-FK, sulit diquery |
| Satu baris per eksemplar tanpa pengelompokan | Tidak bisa membatalkan satu transaksi sebagai unit |

> Bila kelak dibutuhkan entitas "transaksi" yang bisa direferensikan (mis. untuk struk bernomor), tambahkan tabel `loan_batches` yang hanya menyimpan metadata (id, member_id, processed_by, created_at) dan ubah `loan_batch_id` menjadi FK. Itu migrasi aditif.

---

#### ADR-004 — `books.stock` Menjadi Cache Turunan

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `06-DATABASE-ARCHITECTURE.md` §5, `17-PERFORMANCE-AND-SCALABILITY.md` §3
**Rujukan konsolidasi:** `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; performance §3

##### Context

`books.stock` saat ini adalah **sumber kebenaran** (`Book::getAvailableStockAttribute()` baris 96-99). Setelah ada `book_copies`, kebenaran pindah ke tabel eksemplar.

Namun `stock` dan `available_stock` dipakai oleh:

- `BookController::index/show`
- `Mobile\CatalogController`
- `web-staff-vite` (`BooksView`, `BookEditorView`, `ReportsView`, `TransactionsView`)
- `BorrowingController::store()` baris 141

Menghapus kolom = breaking change di tiga klien.

##### Decision

`books.stock` **tetap ada**, tetapi berubah menjadi **cache turunan** yang dipelihara `BookCopyObserver`.

```
stock            = COUNT(book_copies WHERE circulation_status != 'retired')
borrowed_count   = COUNT(book_copies WHERE circulation_status IN ('on_loan','reserved'))
available_stock  = COUNT(book_copies WHERE circulation_status = 'available')
```

Observer selalu **menghitung ulang absolut**, tidak pernah `increment`/`decrement`.

Command `books:recalculate-stock` untuk rekonsiliasi.

##### Consequences

**Positif:**
- Kontrak API lama utuh → mobile & web versi lama tetap jalan.
- Katalog tidak perlu `COUNT(*)` per request.
- `decrement('stock')` di `returnBook()` (C-08) bisa dihapus tanpa memecah klien.

**Negatif:**
- Dua sumber data untuk hal yang sama → risiko drift.
- Setiap perubahan eksemplar menambah satu `UPDATE books`.
- Bulk insert harus menonaktifkan observer sementara agar tidak N× update.

**Netral:**
- `stock` tidak lagi bisa diisi manual dari form. `BookController::store/update` harus mengabaikan input `stock` saat flag aktif.

##### Mitigasi drift

| # | Mitigasi |
|---|---|
| D-1 | Observer selalu hitung ulang absolut |
| D-2 | Command rekonsiliasi harian 02:00 |
| D-3 | Health check melaporkan `cache_mismatch_books` |
| D-4 | Test I-15..I-20 memverifikasi setiap perubahan |
| D-5 | Bulk memakai `withoutEvents` + satu rekalkulasi |

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hapus `books.stock` | Breaking change 3 klien; tidak perlu sekarang |
| Hitung `available_stock` on-the-fly | N+1; `scopeAvailable` sudah jadi masalah |
| Cache di Redis | Infrastruktur baru untuk masalah yang bisa diselesaikan kolom DB |
| View MySQL `book_stock_view` | Tidak bisa di-`UPDATE`, Eloquent jadi rumit |
| Trigger MySQL | Sulit di-debug, tidak terlihat di kode aplikasi |

---

#### ADR-005 — `overdue` Diturunkan dari `due_date`, Bukan Status Tersimpan

**Status:** Accepted (dengan kompromi)
**Tanggal:** 2026-11-15
**Konteks dokumen:** `05-BOOK-COPY-LIFECYCLE.md` §5
**Rujukan konsolidasi:** `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.5

##### Context

`borrowings.status` enum memuat `overdue` (`2026_02_22_000001_update_borrowings_status_enum.php`). Nilai ini harus di-`UPDATE` oleh scheduler. Bila scheduler mati, data menjadi basi.

`Borrowing::getIsOverdueAttribute()` sudah menghitung dari `due_date` (baris 108-115), sehingga ada **dua sumber kebenaran**.

##### Decision

- **Sumber kebenaran:** `due_date < today` (dihitung).
- **Nilai enum `overdue` dipertahankan** untuk kompatibilitas klien & laporan, diperbarui oleh `borrowings:mark-overdue`.
- Endpoint baru **tidak** boleh mempercayai `status = 'overdue'`; selalu hitung ulang.
- `BookCopy` **tidak** punya status `overdue`. Overdue adalah properti peminjaman, bukan eksemplar.

##### Consequences

**Positif:**
- Scheduler mati tidak membuat sistem salah (hanya tampilan/laporan yang tertinggal).
- Eksemplar tetap `on_loan` walau terlambat → tidak ada status eksemplar yang perlu di-reset.
- Perpanjangan tidak perlu mengubah status eksemplar (BR-CIRC-08).

**Negatif:**
- Dua representasi tetap ada (`status` tersimpan vs dihitung).
- Query "semua yang overdue" harus memakai scope `Borrowing::scopeOverdue()` yang menangani keduanya (sudah begitu di baris 197-204).
- Laporan berbasis `status` bisa berbeda dari UI berbasis tanggal bila scheduler mati.

**Netral:**
- Enum `overdue` tidak dihapus (menghapus = breaking change).

##### Aturan

| # | Aturan |
|---|---|
| O-1 | Endpoint baru menghitung overdue dari `due_date` |
| O-2 | Scheduler tetap berjalan agar laporan konsisten |
| O-3 | `BookCopy` tidak punya nilai `overdue` |
| O-4 | Denda keterlambatan selalu dihitung dari `due_date`, tidak dari `status` |

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hapus nilai `overdue` dari enum | Breaking change; klien mobile memetakan nilai ini |
| Simpan `overdue` sebagai status eksemplar | Menciptakan status yang butuh reset manual |
| Hanya pakai status tersimpan | Basi bila scheduler mati |
| Trigger MySQL untuk update overdue | Sulit di-debug; tetap butuh scheduler |

---

#### ADR-006 — Cetak Label: Browser Print Dulu, PDF Server Nanti

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `14-QR-AND-STICKER-SPECIFICATION.md` §8
**Rujukan konsolidasi:** label spec §8

##### Context

Requirement: cetak stiker QR 8×5 cm pada A4.

Dependency aktual:

| Kebutuhan | Tersedia |
|---|---|
| Generate QR | `simplesoftwareio/simple-qrcode ^4.2` (backend), `qrcode.vue ^3.6.0` (web) |
| PDF | `jspdf ^2.5.2` + `jspdf-autotable` (web) — **backend tidak ada** |
| Excel | `maatwebsite/excel ^3.1` (backend), `xlsx` (web) |
| CSS print | `@media print` sudah ada di `src/style.css:152-156` |

##### Decision

Implementasikan **dua** jalur, tanpa dependency backend baru:

| Prioritas | Metode | Alasan |
|---|---|---|
| **1 (utama)** | `window.print()` + CSS `@page` | Paling presisi, nol dependency, sudah ada `.no-print` |
| **2 (fallback)** | `jspdf` di klien | Sudah terpasang, bisa diunduh sebagai file |
| **3 (ditunda)** | PDF server (`dompdf`/`mpdf`) | Butuh dependency PHP baru |

PDF server hanya ditambahkan bila muncul kebutuhan: cetak massal terjadwal, cetak dari server tanpa browser, atau kirim label via email.

##### Consequences

**Positif:**
- Nol dependency baru.
- Kontrol presisi milimeter lewat CSS `@page`.
- `.no-print` yang sudah ada akhirnya terpakai.

**Negatif:**
- Bergantung dialog print browser (tidak bisa diotomasi penuh).
- Perbedaan driver printer bisa menggeser margin.
- Tidak bisa menghasilkan PDF di server (mis. untuk antrean cetak).

**Netral:**
- `jspdf` sebagai fallback memberi jalur unduhan bila print dialog bermasalah.

##### Kapan ADR ini harus ditinjau

| Pemicu | Tindakan |
|---|---|
| Butuh cetak > 1000 label sekaligus | Pertimbangkan PDF server |
| Butuh cetak tanpa interaksi browser | PDF server wajib |
| Butuh label dikirim ke vendor cetak | PDF server wajib |
| `GAP-10` memutuskan printer thermal | Tinjau ulang seluruh §8 |

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Langsung tambah `barryvdh/laravel-dompdf` | Dependency baru untuk masalah yang bisa diselesaikan CSS |
| `html2canvas` + `jspdf` | Dependency baru; `jspdf` bisa render langsung |
| Library label khusus (mis. `pdf-lib`) | Berlebihan |
| Cetak via Excel | Layout mm tidak presisi |

---

#### ADR-007 — Flag `needs_investigation` Menggantikan Tabel Investigasi

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `06-DATABASE-ARCHITECTURE.md` §3.2, `04-REAL-WORLD-WORKFLOWS.md` §8.2
**Rujukan konsolidasi:** `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §4.6

##### Context

Doc 04 §8.2 menyebut `copy_investigation` sebagai tugas verifikasi ketika eksemplar tidak ditemukan 2 sesi berturut-turut.

Kebutuhan sebenarnya: menandai eksemplar yang perlu diperiksa, dan mengetahui sejak kapan.

##### Decision

Gunakan dua kolom pada `book_copies`:

```
needs_investigation      BOOLEAN DEFAULT FALSE
investigation_opened_at  TIMESTAMP NULL
```

Command `inspections:flag-missing` mengisinya otomatis.

Tidak ada tabel `copy_investigations`.

##### Consequences

**Positif:**
- Nol tabel baru.
- Query "apa yang perlu diperiksa" = satu `WHERE needs_investigation = TRUE` dengan index.
- Flag otomatis hilang saat eksemplar ditemukan.

**Negatif:**
- Tidak ada riwayat tindak lanjut (siapa memeriksa, kapan, hasilnya).
- Tidak bisa punya PIC atau tenggat per investigasi.
- Tidak bisa menyimpan lebih dari satu investigasi bersamaan untuk satu eksemplar.

**Netral:**
- Riwayat lengkap tetap ada di `book_copy_events` + `copy_inspections`.

> `ponytail:` flag + timestamp. Tambah tabel `copy_investigations` bila butuh PIC, tenggat, riwayat tindak lanjut multi-langkah, atau SLA.

##### Kapan harus dinaikkan ke tabel

| Pemicu |
|---|
| Butuh menugaskan PIC investigasi |
| Butuh tenggat & eskalasi |
| Butuh lebih dari satu investigasi terbuka per eksemplar |
| Butuh laporan SLA investigasi |

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tabel `copy_investigations` sekarang | 1 tabel untuk 2 kolom; belum ada kebutuhan PIC/tenggat |
| Status sirkulasi `investigating` | Menambah status yang tidak mengubah hak pinjam; membingungkan |
| Tidak menandai sama sekali | Kehilangan jejak eksemplar yang perlu dicari |

---

#### ADR-008 — Tooling Test Frontend Ditunda

**Status:** Deferred
**Tanggal:** 2026-11-15
**Konteks dokumen:** `19-TESTING-STRATEGY.md` §7
**Rujukan konsolidasi:** `07-TESTING-AND-QUALITY-ASSURANCE.md`

##### Context

`web-staff-vite/package.json` tidak punya script `test`. Tidak ada Vitest, Jest, atau testing-library.

Logika baru yang paling mudah salah ada di frontend:

- perhitungan kondisi dari kombinasi input (`ConditionForm`)
- pemetaan status → label/warna
- layout grid label (10 per halaman)
- debounce scanner

##### Decision

**Tidak** menambahkan tooling test frontend pada fase implementasi ini.

Mitigasi: UAT manual wajib untuk skenario yang menyentuh logika tersebut (UAT-01..UAT-12).

##### Consequences

**Positif:**
- Nol dependency baru.
- Tidak ada konfigurasi build tambahan.

**Negatif:**
- Regresi logika kondisi tidak terdeteksi otomatis.
- Perubahan layout label harus diverifikasi manual setiap kali.

##### Kapan ditinjau

| Pemicu |
|---|
| Ada bug regresi di `ConditionForm` lebih dari sekali |
| Tim frontend bertambah |
| Layout label berubah lebih dari 2× |
| Muncul kebutuhan CI |

Bila ditinjau: tambahkan `vitest` + `@vue/test-utils` + `happy-dom`, mulai dari test W-01..W-07 di `19-TESTING-STRATEGY.md`.

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tambah Vitest sekarang | Dependency + konfigurasi untuk 4 komponen; UAT manual cukup |
| Playwright/Cypress | Terlalu berat untuk fase ini |
| Test snapshot saja | Tidak menangkap kesalahan logika |

---

#### ADR-009 — Reservasi/Waitlist Tidak Masuk Fase Ini

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `03-BUSINESS-REQUIREMENTS.md` BR-CIRC-09, GAP-03
**Rujukan konsolidasi:** `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §2 (BR-CIRC-09), GAP-03

##### Context

Tidak ada tabel, model, endpoint, atau UI reservasi di kode aktual (diverifikasi: tidak ada `reservation*` di `app/`, `database/migrations/`, maupun `routes/api.php`).

Namun FAQ mobile (`HelpScreen.kt`) menyebut fitur reservasi.

Desain ini **memakai** istilah `reserved` sebagai status eksemplar sementara (24 jam) untuk mengunci eksemplar saat member mengajukan pinjam. Itu **bukan** fitur reservasi/waitlist.

##### Decision

| Yang diimplementasikan | Yang **tidak** |
|---|---|
| `reserved` sebagai status eksemplar sementara | Antrean tunggu per judul |
| `reserved_until` + auto-expire 24 jam | Notifikasi "buku tersedia" |
| `reserved_for_member_id` | Prioritas antrean |
| | Estimasi waktu tunggu |
| | Reservasi judul yang stoknya 0 |

##### Consequences

**Positif:**
- Scope terkendali.
- `reserved` menyelesaikan masalah nyata: dua member mengajukan judul yang sama, sisa 1 eksemplar.
- Tidak perlu skema antrean yang kompleks.

**Negatif:**
- FAQ mobile menjanjikan sesuatu yang tidak ada → **harus diperbaiki** (lihat `11-ANDROID-MOBILE-SPECIFICATION.md` §7).
- Member tidak bisa "menunggu" buku yang sedang dipinjam.

**Netral:**
- `BOOK_AVAILABLE` (`NotificationEventType`) tetap tidak terpicu.

##### Kapan ditinjau

Bila kebutuhan waitlist muncul, tambahkan tabel `reservations` (member_id, book_id, created_at, status, notified_at, expires_at) + command promosi antrean. Skema `book_copies` **tidak** perlu berubah.

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Implementasikan waitlist sekarang | Tidak diminta sebagai Must; menambah 1 tabel + 1 command + 2 endpoint |
| Pakai `reserved` untuk waitlist | Semantik berbeda: `reserved` mengunci eksemplar fisik, waitlist mengantre judul |
| Hapus istilah `reserved` | Diperlukan untuk mencegah reservasi ganda (E-28) |

---

#### ADR-010 — Payload QR Eksemplar: Kode Polos, Bukan JSON

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `14-QR-AND-STICKER-SPECIFICATION.md` §2
**Rujukan konsolidasi:** label spec §2

##### Context

QR lama memuat JSON: `{"type":"book","id":7,"isbn":"9789793062792","title":"Laskar Pelangi"}` — 62+ karakter. Pada stiker 80×50 mm dengan QR 30 mm, JSON membuat modul terlalu rapat.

QR eksemplar butuh format yang:
1. pendek,
2. bisa diketik manual,
3. bisa dibedakan dari QR member/buku.

##### Decision

QR eksemplar memuat **kode polos**:

```
PIP-EX-0007-0003
```

16 karakter. Tanpa JSON, tanpa URL, tanpa tipe eksplisit.

Resolver membedakan tipe berdasarkan pola regex, bukan field `type`.

##### Consequences

**Positif:**
- QR lebih jarang → modul lebih besar → terbaca kamera murah dan stiker lecet.
- Bisa diketik manual persis seperti yang tercetak.
- Bisa dibacakan lewat telepon.
- Format JSON tetap didukung sebagai alternatif bila suatu saat butuh tipe eksplisit.

**Negatif:**
- Tipe harus ditebak dari pola → risiko salah klasifikasi bila ada format kode lain di masa depan.
- Tidak ada versi skema di payload.
- Perubahan format kode = perubahan format QR (tapi `copy_code` imutabel, jadi aman).

**Netral:**
- QR lama tetap dikenali lewat resolver dual-format (C-05).

##### Aturan resolver

| Urutan | Cek | Hasil |
|---|---|---|
| 1 | JSON valid dengan `t`/`type` | tipe eksplisit |
| 2 | Cocok `^PIP-EX-\d{4}-\d{4}$` (setelah normalisasi) | `copy` |
| 3 | Cocok pola `member_id` / NIM | `member` |
| 4 | URL | ambil segmen terakhir, ulangi dari 2 |
| 5 | Tidak cocok | `unknown` + 404 |

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| JSON `{"t":"copy","c":"..."}` | 38 karakter → QR lebih padat, tidak bisa didikte |
| URL `https://host/c/PIP-EX-...` | Panjang, bergantung domain, tidak bisa dipakai offline |
| ULID di QR | 26 karakter, tanpa makna visual, sulit didikte |
| Prefix tipe seperti `C:PIP-EX-...` | Menambah 2 karakter tanpa manfaat (pola sudah unik) |

---

#### ADR-011 — Pengembalian Memakai `outcome`, Bukan `condition_in = 'lost'`

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `05` §2.1 (T-07/T-08), `10` §3.11/§4.5, `15` §2.5-2.6
**Rujukan konsolidasi:** `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.2 (T-07/T-08) + §4.3; `04-BACKEND-AND-API-SPECIFICATION.md` §5; integration §2.5-2.6

##### Context

Draf awal memakai `condition_in = 'lost'` untuk menandai buku yang tidak kembali. Ini mustahil: enum `borrowings.condition_in` hanya `excellent,good,fair,poor,damaged`, dan ADR-002 menetapkan `lost` sebagai status sirkulasi, bukan kondisi. Akibatnya jalur "hilang saat dipinjam" tidak bisa dieksekusi lewat API. Warisan sistem lama memperburuk: `borrowings.book_condition` **memang** punya nilai `lost` (`2026_02_23_000004_update_book_condition_enum.php`), sehingga klien lama mengirim `book_condition=lost`.

##### Decision

Payload pengembalian memakai field eksplisit `outcome`:

| `outcome` | `condition_in` | Efek |
|---|---|---|
| `returned` (default) | wajib, 5 nilai kondisi | kembali normal, denda kerusakan manual |
| `lost` | **harus null** | `book_copies.circulation_status = lost`, `fine_case` type `lost` otomatis |

Kompatibilitas lama: `book_condition=lost` dipetakan ke `outcome=lost`; `good|fair|poor|damaged` dipetakan ke `condition_in`.

Pemeriksaan kembali **tidak** memakai tabel baru. Datanya tinggal di `borrowings.condition_out`/`condition_in`, `book_copy_events.metadata.inspection` + `.photos[]`, dan `copy_maintenance` bila perlu perbaikan.

##### Consequences

**Positif:**
- Tiga dimensi tetap ortogonal; C-04 tidak terulang.
- Jalur kehilangan bisa dieksekusi dan diuji.
- Klien lama tetap jalan.

**Negatif:**
- Satu field baru di kontrak request; UI wajib menampilkan radio `outcome`.
- Pemetaan legacy harus diuji eksplisit (test I-26).

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tambah `lost` ke enum `condition_in` | Mengulang C-04; merusak ADR-002 |
| Tabel `return_inspections` | Satu pengembalian = satu pemeriksaan; tabel baru tanpa manfaat |
| Simpan checklist di kolom JSON `borrowings` | Menambah kolom untuk data yang sudah punya rumah di event metadata |

---

#### ADR-012 — Double-Loan Dicegah di Level DB

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `06` §4.2, `07` §5.2, `19` I-11
**Rujukan konsolidasi:** `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; `07-TESTING-AND-QUALITY-ASSURANCE.md` (I-11)

##### Context

Desain awal hanya mengandalkan `DB::transaction` + `lockForUpdate` pada `book_copies`. Itu benar **bila** setiap jalur tulis memakai service. Tidak ada jaminan di level storage: dua baris `borrowings` aktif untuk `book_copy_id` yang sama tetap bisa masuk lewat query manual, seeder, atau bug di jalur baru. MySQL tidak punya partial unique index.

##### Decision

Tambahkan generated column + unique index:

```sql
ALTER TABLE borrowings
    ADD COLUMN active_copy_id BIGINT UNSIGNED
        GENERATED ALWAYS AS (
            IF(status IN ('pending','active','overdue','waiting_return'), book_copy_id, NULL)
        ) STORED,
    ADD UNIQUE KEY uq_borrowings_active_copy (active_copy_id);
```

`pending` ikut karena BL-01 menyatakan `pending` mereservasi eksemplar. Status `returned`/`cancelled` menghasilkan `NULL`; MySQL mengizinkan banyak `NULL`, jadi riwayat tetap utuh.

##### Consequences

**Positif:**
- Invarian "satu eksemplar = maksimal satu pinjaman aktif" dijamin database.
- Row lock tetap dipakai untuk pesan error yang ramah; unique index adalah jaring terakhir.

**Negatif:**
- Satu kolom turunan tambahan; `INSERT`/`UPDATE` yang melanggar akan gagal dengan error 1062 dan harus dipetakan ke `409 COPY_ALREADY_ON_LOAN`.

##### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hanya row lock | Tidak melindungi jalur tulis di luar service |
| Trigger | Lebih sulit di-debug dan tidak terlihat di skema |
| Tabel `loan_items` dengan unique | Mengulang ADR-003 |

### 6.3 Ringkasan Dampak ADR

> Rujukan bernomor di tabel ini (`06` §3.2, `14` §3, dst.) adalah **nomor dokumen sumber asli** yang dipertahankan verbatim dari `21-ARCHITECTURE-DECISION-RECORDS.md`. Pemetaan ke nama file konsolidasi ada di tabel berikutnya.

| ADR | Memengaruhi |
|---|---|
| 001 | `06` §3.2, `14` §3, `09` §2.2 |
| 002 | `05` §1, `06` §3.2, `13` §3 |
| 003 | `06` §4.2, `10` §3.10, `09` §11 |
| 004 | `06` §5, `17` §3, `08` §6 |
| 005 | `05` §5, `20` §1 |
| 006 | `14` §8, `12` §10 |
| 007 | `06` §3.2, `04` §8.2 |
| 008 | `19` §7 |
| 009 | `03` BR-CIRC-09, `11` §7 |
| 010 | `14` §2, `11` §5 |
| 011 | `05` T-07, `10` §3.11, `15` §2.5-2.6 |
| 012 | `06` §4.2, `07` §5.2, `19` I-11 |

Pemetaan ke dokumen konsolidasi:

| ADR | File konsolidasi terdampak |
|---|---|
| 001 | `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; label spec; `04-BACKEND-AND-API-SPECIFICATION.md` §5 |
| 002 | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.1; `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; UI spec |
| 003 | `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; `04-BACKEND-AND-API-SPECIFICATION.md` §5; `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §13 |
| 004 | `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; performance; `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` §13 |
| 005 | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.5; operasional §1 |
| 006 | label spec §8; web dashboard §10 |
| 007 | `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; workflow §8.2 |
| 008 | `07-TESTING-AND-QUALITY-ASSURANCE.md` |
| 009 | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §2; mobile spec §7 |
| 010 | label spec §2; mobile spec §5 |
| 011 | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.2 (T-07) + §4.3; `04-BACKEND-AND-API-SPECIFICATION.md` §5; integration §2.5-2.6 |
| 012 | `03-DATABASE-AND-MIGRATION-DESIGN.md` §4; ERD §5.2; `07-TESTING-AND-QUALITY-ASSURANCE.md` (I-11) |

### 6.4 Keputusan yang ditunda & kapan harus ditinjau ulang

| ADR | Keputusan ditunda | Pemicu tinjau ulang | Tindakan |
|---|---|---|---|
| ADR-003 | Tabel `loan_batches` (entitas transaksi ber-PK) | Butuh struk bernomor / referensi FK transaksi | Migrasi aditif: tabel metadata + `loan_batch_id` jadi FK |
| ADR-004 | Cache Redis / view / trigger untuk stok | Drift berulang atau katalog lambat di luar batas §2.5 | Evaluasi ulang setelah 100.000 eksemplar |
| ADR-006 | PDF server (`dompdf`/`mpdf`) | Cetak > 1000 label, tanpa browser, atau ke vendor cetak | Tambah dependency backend; tinjau seluruh §8 |
| ADR-006 | Dukungan printer thermal | `GAP-10` berubah ke thermal | Tinjau ulang tata letak & metode cetak |
| ADR-007 | Tabel `copy_investigations` | Butuh PIC, tenggat, eskalasi, >1 investigasi terbuka, laporan SLA | Tabel baru + migrasi data flag |
| ADR-008 | Tooling test frontend (Vitest) | Bug regresi `ConditionForm` >1×, tim bertambah, layout berubah >2×, butuh CI | Tambah `vitest` + `@vue/test-utils` + `happy-dom`; mulai W-01..W-07 |
| ADR-009 | Reservasi/waitlist | Kebutuhan antrean judul muncul | Tabel `reservations` + command promosi; skema `book_copies` tidak berubah |
| ADR-005 | Representasi `overdue` tunggal | Klien lama tidak lagi dipakai | Hapus nilai enum `overdue` + migrasi laporan |

---

## 7. Yang Sengaja Tidak Dibuat / Tidak Diintegrasikan / Di Luar Cakupan

| Kategori | Tidak dibuat / tidak diintegrasikan | Alasan |
|---|---|---|
| Backend | Repository untuk setiap model | Eloquent cukup; hanya query kompleks yang butuh repository |
| Backend | Event/Listener untuk setiap transisi | Observer + service lebih sederhana; event Laravel hanya untuk notifikasi |
| Backend | Tabel `loan_items` | `loan_batch_id` cukup (ADR-003) |
| Backend | Tabel `copy_investigations` | Flag + timestamp cukup (ADR-007) |
| Backend | Microservice inventaris | Satu aplikasi, satu DB |
| Backend | Soft delete pada `book_copies` | `retired` sudah menjadi status terminal |
| Backend | Generic `Transitionable` trait | Enam model tidak cukup banyak untuk abstraksi |
| Backend | Tabel `return_inspections` | Satu pengembalian = satu pemeriksaan (ADR-011) |
| Web | Library scanner QR baru | `BarcodeDetector` + USB + manual cukup |
| Web | Library PDF baru | `jspdf` sudah ada |
| Web | State management baru | Pinia sudah ada |
| Web | Komponen tabel baru | `DataTable` sudah ada |
| Web | Dark mode | Tidak diminta |
| Web | Offline-first (IndexedDB) | Kompleks; scan offline cukup buffer di memori |
| Web | Halaman eksemplar untuk member | Bukan domain member |
| Web/UI | Design system baru | Primitif `Base*` sudah ada; token tidak diubah |
| Web/UI | Dependency UI baru | 0 dependency; total ~800 baris komponen |
| Web/UI | `jsQR` | `BarcodeDetector` cukup; tambah bila Safari/Firefox jadi target wajib |
| Mobile | Manajemen eksemplar | Domain web staff |
| Mobile | Inspeksi / stock opname | Butuh kamera terus-menerus + tabel lebar → web tablet |
| Mobile | Maintenance | Web staff |
| Mobile | Cetak label | Web staff |
| Mobile | Endpoint staff di `ApiService` | Menjaga permukaan serangan tetap kecil |
| Integrasi | Reservasi / waitlist | GAP-03, di luar fase ini (ADR-009) |
| Integrasi | Barcode 1D | Menunggu GAP-10 |
| Integrasi | RFID | Tidak diminta |
| Integrasi | API eksternal (OPAC, SLiMS) | Tidak diminta |
| Integrasi | Akuntansi/aset | Tidak diminta |
| Integrasi | Prediksi kerusakan (ML) | Berlebihan |
| Migrasi | Eksemplar untuk peminjaman `returned` historis | Akan menciptakan riwayat palsu |
| Migrasi | Menebak kondisi fisik dari data lama | Tidak ada datanya; `good` adalah asumsi eksplisit |
| Migrasi | Menghapus `books.stock` | Masih dipakai laporan & klien lama |
| Migrasi | Mengisi `location_id` dengan kode rak karangan | GAP-07 belum dijawab |
| Migrasi | Migrasi `book_comments` / `book_ratings` | Tabel basi tanpa migration, tidak dipakai kode |
| Keamanan | 2FA untuk staff | Tidak diminta; catat sebagai rekomendasi |
| Keamanan | Enkripsi kolom DB | Tidak diminta |
| Keamanan | Rotasi token otomatis | Mengubah auth yang sudah ada |
| Keamanan | SSO | Tidak diminta |
| Keamanan | WAF / DDoS | Infrastruktur, bukan aplikasi |
| Performa | Redis untuk cache stok | Kolom `books.stock` sudah cukup |
| Performa | Queue untuk transisi status | Transisi harus sinkron agar konsisten |
| Performa | Partisi tabel | Data masih kecil |
| Performa | CDN untuk cover | Di luar cakupan |
| Performa | Denormalisasi lebih jauh | `book_id` di `borrowings` sudah cukup |
| Performa | Read replica, sharding, Redis cluster, microservice | Belum diperlukan pada skala ini |
| Observability | Sentry / Bugsnag | Tidak terpasang; bisa ditambah nanti |
| Observability | Prometheus | Infrastruktur, di luar cakupan |
| Observability | Distributed tracing | Monolit tunggal, tidak perlu |
| Observability | APM komersial | Tidak diminta |
| Operasional | Redis / memcached | Cache stok di kolom DB cukup |
| Operasional | Queue worker tambahan | Notifikasi sudah punya pola; transisi harus sinkron |
| Operasional | Read replica | Skala kecil |
| Operasional | Container orchestration | Deployment tunggal |
| Operasional | Monitoring berbayar | Health check + log cukup |

---

## 8. Aturan Prioritas Bila Dokumen Bertentangan

### 8.1 Urutan prioritas

| Peringkat | Sumber | Keterangan |
|---|---|---|
| 1 | **ADR** (§6 dokumen ini) | Mengikat implementasi. Menang atas semua dokumen lain |
| 2 | **Requirement** (`02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §2, BR-*) | Menang atas detail desain |
| 3 | **Lifecycle** (`02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §3.2, state machine + guard) | Menang atas skema |
| 4 | **Skema/API** (`03-DATABASE-AND-MIGRATION-DESIGN.md` §4, `04-BACKEND-AND-API-SPECIFICATION.md` §5) | Detail teknis; menang atas dokumen UI/operasional |
| 5 | **Lain-lain** (UI, mobile, operasional, roadmap) | Turunan; tidak boleh membantah 1–4 |

Aturan penerapan:

1. Bila dua dokumen bertentangan, dokumen berperingkat lebih tinggi menang **tanpa** perlu mengubah dokumen lain — cukup catat koreksinya.
2. Bila bertentangan dengan ADR, ADR menang; mengubah perilaku berarti membuat ADR baru (atau supersede).
3. Bila requirement bertentangan dengan lifecycle, requirement menang; lifecycle diperbaiki.
4. Bila skema bertentangan dengan lifecycle, lifecycle menang; DDL diperbaiki.
5. **[PERLU KEPUTUSAN PEMILIK]** hanya dipakai bila konflik tidak bisa diselesaikan oleh urutan di atas (mis. dua requirement saling bertentangan).

### 8.2 Prosedur mencatat ADR baru

1. **Deteksi konflik** — catat di §3 (C-*) bila menyangkut sistem lama, atau di §5 (GAP-*) bila menyangkut keputusan bisnis.
2. **Tentukan apakah ADR diperlukan** — ADR hanya untuk keputusan yang mengikat lintas dokumen (skema, kontrak API, alur status). Keputusan satu file tidak perlu ADR.
3. **Nomor berikutnya** — ADR-013 dan seterusnya; nomor tidak pernah dipakai ulang.
4. **Isi wajib** — Context (masalah + bukti path:line), Decision (aturan yang bisa diuji), Consequences (positif/negatif/netral), Alternatives rejected (minimal 2), Catatan implementasi (file/command yang berubah), Pemicu tinjau ulang.
5. **Status** — `Proposed` → `Accepted` / `Deferred` / `Rejected`. Hanya pemilik yang boleh mengubah `Proposed` → `Accepted` bila keputusan menyentuh bisnis.
6. **Supersede** — bila ADR baru menggantikan ADR lama, tulis "Supersedes ADR-XXX" di Context dan ubah status ADR lama menjadi `Superseded by ADR-YYY`; isi ADR lama **tidak dihapus**.
7. **Sinkronkan** — perbarui §6.1 (indeks), §6.3 (dampak), dan dokumen yang disebut di Consequences. Implementasi yang sudah berjalan wajib punya test regresi untuk perilaku baru.

> Larangan: jangan mengubah isi ADR `Accepted` secara diam-diam. Perubahan sekecil apa pun = ADR baru.

---

## 9. Batasan Analisis yang Diakui

| # | Batasan |
|---|---|
| 1 | Angka performa adalah estimasi desain, bukan benchmark |
| 2 | Ukuran stiker & grid adalah spesifikasi, belum diuji pada printer nyata |
| 3 | Data produksi tidak diakses; hanya DB lokal (15 buku, 0 peminjaman, 2 member, 4 user) |
| 4 | Tidak ada test yang ditulis; hanya strategi test |
| 5 | Keputusan bisnis (GAP-*) menunggu pemilik produk |
| 6 | Timezone `UTC` belum diperbaiki; rekomendasi ada di §2.2 |
| 7 | Probabilitas/dampak risiko adalah penilaian kualitatif, bukan statistik insiden |
| 8 | Review independen tidak mengeksekusi DDL, tidak membuat migration, tidak mengubah kode/config/dependency |
| 9 | Pemetaan dokumen sumber → file konsolidasi (§1.2) bersifat konseptual dan ditandai **[ASUMSI]** |
| 10 | Efektivitas SOP & pelatihan tidak diukur; hanya diidentifikasi sebagai kebutuhan |

---

## 10. Ringkasan Status Kesiapan

**Status: READY WITH CONDITIONS**

| Area | Status | Syarat |
|---|---|---|
| Skema & migrasi | Siap setelah G-1 | Jawaban GAP-06 menentukan strategi verifikasi fisik |
| Backend & API | Siap setelah G-2 | F0 menutup C-06, C-07, C-10, SEC-01 |
| Konkurensi & double-loan | Siap setelah G-3 | Test MySQL nyata (bukan sqlite) |
| Web dashboard & UI | Siap dengan catatan | UAT manual wajib (ADR-008) |
| Mobile | Siap dengan catatan | Kompatibel mundur; FAQ reservasi diperbaiki |
| Label & cetak | Siap setelah G-4 | Verifikasi printer A4 laser |
| Inspeksi & maintenance | Siap | Guard `not_found` + T-02b/CD-06 wajib ada di F3/F8 |
| Operasional | Siap dengan catatan | Cron, backup teruji, timezone diputuskan |
| Test & QA | Siap setelah G-3 | Koneksi MySQL + UAT-01..UAT-12 |
| Implementasi | **Diblokir sampai G-5** | Persetujuan pemilik eksplisit |

Syarat yang harus dipenuhi lebih dulu:

1. **G-1 (GAP-06)** — satu-satunya pertanyaan bisnis yang masih memblokir migrasi data.
2. **G-2 (F0)** — empat bug penghalang diperbaiki sebelum skema disentuh.
3. **G-3 (MySQL test)** — tanpa ini, jaminan anti-double-loan tidak bisa dibuktikan.
4. **G-4 (GAP-10)** — printer A4 laser diverifikasi sebelum UAT label.
5. **G-5 (persetujuan pemilik)** — tidak ada implementasi sebelum ini.

Bila G-1..G-3 terpenuhi, blueprint layak dijadikan acuan implementasi langsung (F1 → F11) oleh developer atau AI CLI.

---

## Sumber yang Diserap

- `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` §8 (SEC-01..SEC-13, RR-01..RR-06)
- `03-BUSINESS-REQUIREMENTS.md` §7 (C-01..C-12), §8 (GAP-01..GAP-10)
- `08-DATA-MIGRATION-STRATEGY.md` §4 (R-01..R-10), §7
- `09-BACKEND-ARCHITECTURE.md` §11
- `11-ANDROID-MOBILE-SPECIFICATION.md` §8
- `12-WEB-DASHBOARD-SPECIFICATION.md` §15
- `13-UI-COMPONENT-SPECIFICATION.md`
- `15-INTEGRATION-SPECIFICATION.md` §10
- `16-SECURITY-AND-ACCESS-CONTROL.md` §11, §12
- `17-PERFORMANCE-AND-SCALABILITY.md` §9.1, §9.3
- `18-ERROR-HANDLING-AND-OBSERVABILITY.md` §11
- `20-OPERATIONAL-CONCERNS.md` §1, §12 (RO-01..RO-10), §13
- `21-ARCHITECTURE-DECISION-RECORDS.md` (seluruh ADR-001..ADR-012 + Ringkasan Dampak ADR)
- `22-DESIGN-REVIEW.md` (15 checkpoint, CR-1..CR-3, HI-1..HI-10, ME-1..ME-11, MI-1..MI-6, log revisi, gerbang G-1..G-5, verdict, pernyataan batas)
- `README.md` §7, §9
- `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §10 (aturan prioritas)
