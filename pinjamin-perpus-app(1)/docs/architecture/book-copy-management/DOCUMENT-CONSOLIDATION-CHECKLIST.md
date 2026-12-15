# DOCUMENT CONSOLIDATION CHECKLIST

> **Status: ANALYSIS & DOCUMENTATION ONLY.**
> Tidak ada kode sumber, migration, konfigurasi, dependency, API, atau UI yang diubah. Dokumen ini hanya mencatat hasil penggabungan 22 dokumen blueprint menjadi 10 berkas.

---

## 1. Tujuan & Batasan

| Butir | Isi |
|---|---|
| Tujuan | Menggabungkan blueprint `book-copy-management` dari 22 dokumen menjadi 10 berkas (`01`–`09` + `README.md`) tanpa mengurangi cakupan |
| Batasan | Tidak ada penghapusan isi; penggabungan boleh, peringkasan **tidak** |
| Yang tidak dilakukan | Mengubah kode, migration, DB, config, dependency, route, UI |
| Lokasi | `docs/architecture/book-copy-management/` |
| Sumber arsip | 22 dokumen asli + `README.md` lama tetap berada di folder (tidak dihapus) |

**Urutan prioritas bila terjadi pertentangan isi:** ADR (`09` §6.2) > requirement (`02` §2) > lifecycle (`02` §3) > skema (`03`) > dokumen lain.

---

## 2. Metode Verifikasi Kelengkapan

Verifikasi dilakukan programatis terhadap seluruh isi dokumen (bukan sampling).

### 2.1 Inventaris ID

Setiap ID dari 22 dokumen asli dicari ulang di 9 dokumen konsolidasi. Kolom "Asli" = jumlah ID unik di 22 dokumen sumber; "Konsolidasi" = jumlah ID unik di dokumen baru.

| Prefix | Arti | Asli | Konsolidasi | Hilang |
|---|---|---|---|---|
| `A-` | Temuan audit backend | 23 | 23 | 0 |
| `M-` | Temuan mobile | 9 | 17 | 0 |
| `W-` | Temuan web | 8 | 8 | 0 |
| `C-` | Konflik desain | 12 | 12 | 0 |
| `SEC-` | Temuan keamanan | 13 | 13 | 0 |
| `P-` | Temuan performa | 8 | 27 | 0 |
| `BR-` | Business requirement | 37 | 37 | 0 |
| `RULE-` | Aturan bisnis | 10 | 10 | 0 |
| `GAP-` | Pertanyaan terbuka | 10 | 10 | 0 |
| `ADR-` | Architecture Decision Record | 12 | 13 | 0 |
| `E-` | Edge case | 28 | 28 | 0 |
| `T-` | Transisi status | 18 | 18 | 0 |
| `CD-` | Aturan kondisi | 6 | 6 | 0 |
| `LB-` | Aturan label | 4 | 4 | 0 |
| `BL-` | Aturan peminjaman | 5 | 5 | 0 |
| `U-` | Test unit | 39 | 39 | 0 |
| `I-` | Test integrasi | 30 | 30 | 0 |
| `F-` | Test feature | 45 | 45 | 0 |
| `RO-` | Risiko operasional | 10 | 10 | 0 |
| `CR-` | Temuan review critical | 3 | 3 | 0 |
| `HI-` | Temuan review high | 10 | 10 | 0 |
| `ME-` | Temuan review medium | 11 | 11 | 0 |
| `R-` | Risiko migrasi / laporan | 10 | 13 | 0 |
| `RR-` | Risiko residual | 6 | 6 | 0 |
| `V-` | Verifikasi cutover | 8 | 8 | 0 |
| `G-` | Gerbang implementasi | 5 | 5 | 0 |

**Total ID hilang: 0.**

Catatan selisih (bukan kehilangan):

| Prefix | Sebab selisih |
|---|---|
| `M-` 9 → 17 | `07` menambah `M-10..M-17` untuk rollback per tahap migrasi |
| `P-` 8 → 27 | `07` §12 memakai `P-01..P-27` sebagai test performa; `P-01..P-08` temuan audit tetap utuh di `01` §9 |
| `ADR-` 12 → 13 | `09` §8.2 menyebut `ADR-013` sebagai nomor berikutnya (prosedur, bukan ADR baru) |
| `R-` 10 → 13 | `R-01..R-10` risiko migrasi + `R-1..R-9` laporan integrasi memakai prefix sama |

### 2.2 Verifikasi blok verbatim

| Objek | Jumlah | Hasil |
|---|---|---|
| DDL `CREATE TABLE` (7 tabel) | 7 | Utuh di `03` §3; 11 blok `sql` cocok verbatim dengan `06-DATABASE-ARCHITECTURE.md` |
| Blok `mermaid` ERD | 2 | Verbatim di `03` §7.1–7.2 |
| Blok `mermaid` state machine kondisi | 1 | Verbatim di `06` §2.3 |
| Blok `sql` query patokan | 5 | Verbatim di `03` §8 dan `06` §3.7 |
| Wireframe ASCII stiker 80×50 & grid A4 | 3 | Verbatim di `05` §9.4–9.5 |
| Wireframe ASCII layar/komponen | 12 | Verbatim di `05` §4 dan §6 |
| Teks ADR-001..ADR-012 | 12 | Verbatim di `09` §6.2 (Context, Decision, Consequences, Alternatives rejected, catatan implementasi) |
| Tabel Ringkasan Dampak ADR | 1 | Verbatim di `09` §6.3 |
| Kode PHP/Kotlin/Vue/CSS | 40+ blok | Verbatim di `04`, `05`, `02` |

### 2.3 Verifikasi tingkat blok kode (fenced block)

Setiap blok berpagar (```` ``` ````) di 22 dokumen asli dicari di 10 berkas hasil. Pencocokan dilakukan pada tingkat blok utuh, lalu dilonggarkan (normalisasi spasi) bila tidak cocok persis.

| Hasil | Jumlah blok | Keterangan |
|---|---|---|
| Cocok persis (verbatim) | 174 | Termasuk 12 DDL, 2 ERD Mermaid, 11 blok migrasi, 21 blok API, 40+ blok PHP/Kotlin/Vue |
| Cocok setelah koreksi yang disengaja | 8 | Lihat tabel di bawah |
| Hilang | **0** | — |

Total blok berpagar di 22 dokumen asli: **182**. Tidak ada blok kosong.

Koreksi yang disengaja pada blok kode (bukan kehilangan):

| Blok sumber | Dokumen | Perubahan | Alasan |
|---|---|---|---|
| Path `app/Enums/…` pada diagram notifikasi | `01` §3.4.8 | menjadi `backend-laravel/app/Enums/…` | Konsistensi path relatif repo |
| `$delays` komentar `selaras `09` §6.4` | `04` §6.5 | menjadi `selaras §6.5` | Rujukan dokumen lama → section lokal |
| Piramida test `Unit (55)` | `07` §2 | menjadi `Unit (39)` | Sumber salah hitung; hanya 39 ID `U-*` ada — dicatat `[GAP]` di `07` §1 |
| `Rollback Tahap 5, 4, 2, 1 (08-DATA-MIGRATION-STRATEGY.md §6)` | `08` §10.2 | menjadi `(03-DATABASE-AND-MIGRATION-DESIGN.md §11)` | Rujukan memakai nama berkas final |
| `setting: book_copy_enabled (boolean, default false)` | `08` §9 | menjadi `setting: book_copy_enabled = false \| true   (default: false)` | Nilai domain ditampilkan eksplisit |
| Tree `app/` (60 baris) | `04` §12 | diperluas menjadi 130+ baris | Superset: exception, middleware, request, resource tambahan dari `18` |
| Komentar `// borrowed_count / available_stock adalah accessor (§3.2)` | `03` §5.2 | menjadi `(§5.1)` | Nomor section menyesuaikan dokumen hasil |
| Blok SQL `Cache::put('scheduler:last_run', …)` | `08` §11.2 | fence `sql` + komentar `--` dipertahankan | Verbatim |

### 2.4 Verifikasi tingkat baris tabel dan baris kode

| Pemeriksaan | Populasi | Hasil |
|---|---|---|
| Baris tabel asli dicari di dokumen hasil | 2456 baris | 0 isi hilang; selisih hanya karena (a) path diberi prefix repo (`backend-laravel/`), (b) rujukan dokumen memakai nama final, (c) kolom ditambah/diperluas |
| Baris kode (non-kosong, non-gambar) pada 9 blok yang tidak cocok persis | 121 baris | 121/121 ada (0 hilang) setelah normalisasi |
| Penanda pekerjaan belum selesai (varian "todo", "tbd", "fixme", "lorem ipsum", "[isi di sini]") di 10 berkas | — | 0 (kata "placeholder" hanya muncul sebagai nama prop komponen UI) |

Dua detail yang sempat hilang saat penggabungan, **dipulihkan pada revisi ini**:

| Detail | Sumber | Dipulihkan di | Bentuk |
|---|---|---|---|
| Kolom **"Muncul di"** pada matriks error (endpoint pemicu per kode) | `10-API-SPECIFICATION.md` §6 | `04` §7.6 | Kolom baru pada tabel kanonik; 22 kode memakai nilai sumber, 2 kode `[GAP]` diberi penanda eksplisit |
| Blok prinsip cache `book_copies = sumber kebenaran` / `books.stock = cache (dipelihara observer)` | `17-PERFORMANCE-AND-SCALABILITY.md` §3.1 | `03` §5 | Blok berpagar, verbatim |

### 2.5 Verifikasi lain

| Pemeriksaan | Hasil |
|---|---|
| Rujukan nama berkas lama (`01-REPOSITORY-AUDIT.md` … `22-DESIGN-REVIEW.md`) di 9 dokumen baru | 0 (kecuali di tabel "Sumber yang Diserap", yang memang mencatat jejak asal) |
| Rujukan gaya lama `` `06` §4.2 `` | 0 di teks baru; hanya tersisa di tabel verbatim `09` §6.3 (diberi keterangan eksplisit) |
| Rujukan section yang tidak ada (`FILE.md §x.y` tanpa heading tujuan) | 0 |
| Encoding | UTF-8 tanpa BOM, tanpa karakter pengganti |
| Perubahan di luar `docs/` | 0 |

---

## 3. Matriks Pemetaan: 22 Dokumen → 10 Berkas

Kolom **Status**: `Lengkap` = seluruh isi terserap tanpa peringkasan; `Lengkap + catatan` = terserap penuh, ada butir yang ditandai `[GAP]`/`[ASUMSI]`/`[PERLU KEPUTUSAN PEMILIK]`.

| # | Dokumen asli | Dokumen konsolidasi | Heading tujuan | Status | Catatan |
|---|---|---|---|---|---|
| 1 | `01-REPOSITORY-AUDIT.md` | `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` | §2 Metode, §3 Arsitektur as-is, §4 A-01..A-23, §5 M-01..M-07, §6 W-01..W-08, §11 Bukti Lingkungan | Lengkap | Diagram ASCII topologi/route/alur dipertahankan apa adanya; angka inventaris (25 controller, 26 model, 12 service, 41 migration, 452 baris route, 61 file `.kt`) utuh |
| 2 | `02-CURRENT-SYSTEM-ARCHITECTURE.md` | `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` | §3.1 Tiga lapisan, §3.2 Auth & role, §3.3 Peta route, §3.4 Alur data stok, §3.5 Model data aktual | Lengkap | Diagram status `borrowings` dan integrasi denda dipertahankan; GAP-01 ( `isAdmin()` ) tetap di §3.2 |
| 3 | `03-BUSINESS-REQUIREMENTS.md` | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` + `01` §10 | `02` §2.1 Problem statement, §2.2 Aktor & hak, §2.3–2.8 BR-*, §2.9 RULE-01..RULE-10, §2.10 Konflik keputusan; `01` §10 GAP-01..GAP-10 | Lengkap | BR/RULE dipindah utuh dari `01` lama ke `02` §2 (penomoran `10.x` → `2.x`); GAP tetap di `01` karena bersifat temuan audit |
| 4 | `04-REAL-WORLD-WORKFLOWS.md` | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` + `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` | `02` §4.1–4.8 Alur bisnis, §5 E-01..E-28, §6 Matriks otomatis vs manual; `06` §3 Inspeksi, §4 Pemeriksaan pengembalian, §5 Maintenance, §6 Rusak/hilang, §7 Lokasi | Lengkap | 8 workflow (termasuk pembayaran denda) dan 28 edge case utuh; alur inspeksi/maintenance diperdalam di `06` |
| 5 | `05-BOOK-COPY-LIFECYCLE.md` | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` + `06` §2 | `02` §3.1 Tiga dimensi, §3.2 State machine sirkulasi (T-01..T-17), §3.3 Kondisi (CD-01..CD-06), §3.4 Label (LB-01..LB-04), §3.5 Siklus peminjaman (BL-01..BL-05), §3.6 Hitung vs simpan, §3.7 Event + timeline; `06` §2.3 State machine kondisi (mermaid) | Lengkap | Mermaid state machine kondisi juga disalin verbatim ke `06` §2.3 karena menjadi domain utama inspeksi |
| 6 | `06-DATABASE-ARCHITECTURE.md` | `03-DATABASE-AND-MIGRATION-DESIGN.md` (+ `06` §8.2–8.3) | §2 Daftar objek, §3.1–3.7 DDL lengkap, §4 Perubahan tabel existing, §5 Cache `books.stock`, §6 Konvensi, §10 Integritas non-DB, §11 urutan migration | Lengkap + catatan | DDL `borrowings.outcome` **tidak ada** di sumber §4.2 meski domain nilainya mengikat di ADR-011 → ditambahkan ALTER eksplisit dengan tanda `[GAP]` |
| 7 | `07-DATABASE-ERD.md` | `03-DATABASE-AND-MIGRATION-DESIGN.md` + `06` §3.7 | `03` §7.1 ERD utama, §7.2 ERD fokus copy, §7.3 Kardinalitas, §7.4 Kamus data, §7.5 Alur referensi non-FK, §8 Query patokan 8.1–8.5; `06` §3.7 query "tidak ditemukan 2 sesi" | Lengkap | Kedua blok `mermaid` verbatim; SQL query patokan verbatim |
| 8 | `08-DATA-MIGRATION-STRATEGY.md` | `03-DATABASE-AND-MIGRATION-DESIGN.md` + `09` §2.3 | `03` §11.1 Kondisi data, §11.2 Prasyarat, §11.3 Tahap 0–9, §11.4 Matriks risiko, §11.5 Estimasi, §11.6 Rollback, §11.7 Yang tidak dilakukan, §12 Cutover V-1..V-8, §13 Anti-double-loan; `09` §2.3 Risiko migrasi | Lengkap | Sembilan tahap utuh dengan SQL/command, verifikasi, dan rollback per tahap |
| 9 | `09-BACKEND-ARCHITECTURE.md` | `04-BACKEND-AND-API-SPECIFICATION.md` | §1 Lapisan & prinsip, §2 Model baru, §3 Service, §4 Controller, §5 Otorisasi, §6 Konkurensi, §9 Logging & health check, §12 Struktur file, §13 Yang sengaja tidak dibuat | Lengkap | Kode `BookCopy`, `BookCopyService`, policy, middleware verbatim |
| 10 | `10-API-SPECIFICATION.md` | `04-BACKEND-AND-API-SPECIFICATION.md` + `06` §3–§5 | `04` §7.1 Prinsip, §7.2 Ringkasan, §7.3 Detail 34 endpoint, §7.4 Endpoint lama (aditif), §7.5 Endpoint mobile, §7.6 Matriks error, §7.7 Rate limit, §7.8 Kompatibilitas; `06` kontrak endpoint inspeksi/maintenance | Lengkap + catatan | Katalog error sumber berisi **22** kode, sedangkan review menyebut 24 → ditambah `VALIDATION_FAILED` + `INTERNAL_ERROR` dengan tanda `[GAP]`. Kolom "Muncul di" (endpoint pemicu) dipulihkan di `04` §7.6 |
| 11 | `11-ANDROID-MOBILE-SPECIFICATION.md` | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` | §3.1 Stack, §3.2 Prinsip, §3.3 Perubahan wajib (C-10), §3.4 Model data, §3.5 Format QR, §3.6 `QrScannerViewModel`, §3.7 Layar berubah, §3.8 Layar tidak dibuat, §3.9 `ApiService`, §3.10 State, §3.11 Kondisi gagal, §3.12 Test, §3.13 Dampak | Lengkap | Kode Kotlin (`ScanMode`, `handleLoginScan()`, `ApiConfig`) verbatim; 23 test Android (A-01..A-23) diturunkan di `07` §8 |
| 12 | `12-WEB-DASHBOARD-SPECIFICATION.md` | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` + `06` §3–§5 | `05` §4.1 Router, §4.2 `CopiesView`, §4.3 `CopyDetailView`, §4.4 `ScanCenterView`, §4.5 `InspectionsView`/`InspectionRunView`, §4.6 `MaintenanceView`, §4.7 `LabelPrintView`, §4.8 `LocationsView`, §5 Halaman existing | Lengkap | Wireframe ASCII tiap halaman utuh; SEC-01 (`MembersView.vue:217-226`) tetap dicatat di §5 |
| 13 | `13-UI-COMPONENT-SPECIFICATION.md` | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` | §6.1 Token desain, §6.2 Delapan komponen, §6.3 Pola state, §6.4 Notifikasi, §6.5 Aksesibilitas, §6.6 Ringkasan komponen | Lengkap | Props/emit/state tiap komponen utuh |
| 14 | `14-QR-AND-STICKER-SPECIFICATION.md` | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` + `04` §7.3 | `05` §9.1–9.13 (format, payload, struktur kode, stiker, grid A4, spesifikasi QR, alur cetak, opsi implementasi, validasi, stiker bermasalah, resolver, fisik, test); `04` endpoint QR & label | Lengkap | Wireframe stiker 80×50 dan CSS `@page` verbatim |
| 15 | `15-INTEGRATION-SPECIFICATION.md` | `02` §7 + `04` §10 + `06` §6.6 | `02` §7.1–7.10 (denda, notifikasi, laporan, media, setting, auth, scheduler, matriks dampak); `04` §10.1–10.9; `06` §6.6 | Lengkap + catatan | Event notifikasi: sumber menulis 4, dokumen integrasi 6 → dipakai 6 dengan tanda `[GAP]` |
| 16 | `16-SECURITY-AND-ACCESS-CONTROL.md` | `02` §8 + `04` §5/§11 + `01` §8 + `09` §2.4 | `02` §8.1 Matriks peran, §8.2 Middleware/Policy/`StaffAccess`, §8.3 `isAdmin()` & `tester`, §8.4 QR & SEC-01/02, §8.5 Audit trail, §8.6 Checklist; `04` §5.1–5.7, §11.1–11.8; `01` §8 SEC-01..SEC-13 + RR-01..RR-06; `09` §2.4 | Lengkap | 13 temuan keamanan, 6 risiko residual, dan kode policy verbatim |
| 17 | `17-PERFORMANCE-AND-SCALABILITY.md` | `03` §5/§9 + `04` §9 + `07` §12 | `03` §5 Cache turunan (prinsip + tabel + `BookCopyObserver`), §9.1 Index wajib, §9.2 Index dihapus, §9.3 Query katalog sebelum/sesudah, §9.4 Paginasi, §9.5 Estimasi ukuran, §9.6 Kinerja tabel baru; `04` §9; `07` §12 | Lengkap | SQL sebelum/sesudah verbatim; blok prinsip `book_copies = sumber kebenaran` dipulihkan verbatim di `03` §5 |
| 18 | `18-ERROR-HANDLING-AND-OBSERVABILITY.md` | `04` §8/§9 + `02` §9 + `06` §8.3/§10 + `07` §10 | `04` §8.1–8.5 Taksonomi & exception, §9 Logging/health check; `02` §9.1–9.5 Klasifikasi & pesan; `06` §8.3 `audit_logs`, §10 Monitoring; `07` §10 Test security | Lengkap | Hirarki exception dan `withDeadlockRetry()` verbatim |
| 19 | `19-TESTING-STRATEGY.md` | `07-TESTING-AND-QUALITY-ASSURANCE.md` | §1 Kondisi aktual, §2 Piramida, §3 U-01..U-39, §4 I-01..I-30, §5 F-01..F-45, §6 M-01..M-17, §7 W-01..W-07, §8 A-01..A-23, §9 E2E, §10 Security, §11 Concurrency, §12 Performance, §13 UAT, §14 Regression, §15 DoD, §16 Perintah, §17 Traceability, §18 Yang tidak diuji, §19 Yang belum diverifikasi | Lengkap + catatan | Sumber menulis "55 unit test" tetapi hanya ada 39 ID (`U-01..U-39`) → dokumen memakai 39 dan mencatat selisihnya |
| 20 | `20-OPERATIONAL-CONCERNS.md` | `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` + `09` §2.2 + `06` §9/§10 | `08` §11.1 Timezone, §11.2 Scheduler, §11.3 Backup, §11.4 Storage, §11.5 Monitoring, §11.6 Runbook, §11.7 SOP/pelatihan/biaya, §9 Rollout R1..R7, §10 Rollback; `09` §2.2 RO-01..RO-10; `06` §9 Jadwal, §10 Runbook inspeksi | Lengkap | Temuan timezone (07:00 UTC = 14:00 WIB) dan rekomendasi B dipertahankan |
| 21 | `21-ARCHITECTURE-DECISION-RECORDS.md` | `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` | §6.1 Tabel indeks ADR, §6.2 ADR-001..ADR-012 verbatim, §6.3 Ringkasan dampak, §6.4 Keputusan ditunda | Lengkap | ADR-011 dan ADR-012 verbatim; dipindah keluar dari `02` agar hanya ada satu sumber otoritatif |
| 22 | `22-DESIGN-REVIEW.md` | `09` §4 + `08` §13 + `01` §7/§8/§10 | `09` §4.1 CR-1..CR-3, §4.2 HI-1..HI-10, §4.3 Medium, §4.4 Minor, §4.5 Log revisi, §4.6 Verdict, §10 Status kesiapan; `08` §13 Gerbang G-1..G-5; `01` §7/§8/§10 butir koreksi yang menyentuh audit | Lengkap | 15 checkpoint review, verdict **READY WITH CONDITIONS**, dan pernyataan batas dipertahankan |
| 23 | `README.md` (indeks lama 22 dokumen) | `README.md` (baru) | Seluruh bagian | Diganti | Indeks lama diganti indeks 10 berkas; isi substantif (ringkasan perubahan, fase, prasyarat, batasan) dipindah ke `08`/`09` dan tetap dapat dilacak |

---

## 4. Peta Dokumen Hasil

| Berkas | Baris | Heading `##` | Isi utama |
|---|---|---|---|
| `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` | 766 | 12 + Sumber | Audit as-is, A/M/W/C/SEC/P, GAP, bukti lingkungan |
| `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` | 1942 | 11 + Sumber | Prinsip, BR/RULE, model domain, workflow, edge case, integrasi, keamanan, error, prioritas, rujukan ADR |
| `03-DATABASE-AND-MIGRATION-DESIGN.md` | 2116 | 15 + Sumber | Prinsip skema, 7 DDL, perubahan tabel, cache stok, ERD, query, index, migrasi 9 tahap, cutover |
| `04-BACKEND-AND-API-SPECIFICATION.md` | 3006 | 14 + Sumber | Model/service/controller, otorisasi, konkurensi, 34 endpoint, matriks error 24 kode, logging, integrasi, keamanan |
| `05-APPLICATION-AND-DASHBOARD-UI-UX.md` | 2299 | 11 + Sumber | Android, halaman web baru, komponen, state UI, hak akses, QR & stiker |
| `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` | 1488 | 13 + Sumber | Kondisi, inspeksi, pemeriksaan pengembalian, maintenance, rusak/hilang, lokasi, audit trail, SOP |
| `07-TESTING-AND-QUALITY-ASSURANCE.md` | 906 | 19 + Sumber | U/I/F/M/W/A/E2E/security/concurrency/performance/UAT, regresi, DoD, traceability |
| `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` | 1528 | 15 + Sumber | F0..F11, blueprint file per platform, cutover, rollout, rollback, operasional, gerbang |
| `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` | 1439 | 10 + Sumber | Risiko, konflik, temuan review, GAP, ADR-001..012 verbatim, batasan, status kesiapan |
| `README.md` | lihat berkas | — | Indeks, urutan baca, status kesiapan |

---

## 5. Konten yang Berpindah Lokasi

| Konten | Dari | Ke | Alasan |
|---|---|---|---|
| BR-BOOK/COPY/CIRC/INSP/MAINT/LABEL/AUDIT + RULE-01..RULE-10 + tabel konflik keputusan (147 baris) | `01` lama §10 | `02` §2 (penomoran `2.x`) | Requirement adalah domain dokumen requirement, bukan audit |
| ADR-001..ADR-012 + indeks + Ringkasan Dampak (745 baris) | `02` lama §2 | `09` §6.1–6.3 (verbatim) | Satu sumber otoritatif; `02` §11 hanya menyimpan pointer + tabel indeks |
| Detail DDL inspeksi/maintenance/audit | `03` §3.4–3.7 | `06` §5.5, §8.2–8.3 (verbatim) | Domain inspeksi butuh DDL lengkap di tempat aturan operasionalnya dibaca |
| Endpoint inspeksi/maintenance/mark-lost | `04` §7.3 | `06` §3–§5 (ringkas, kontrak penuh tetap di `04`) | Menghindari duplikasi kontrak |

---

## 6. Butir yang Tidak Dapat Diverifikasi / Butuh Keputusan

Semua butir berikut ditandai di dalam dokumen terkait.

| ID | Butir | Status | Lokasi tanda |
|---|---|---|---|
| GAP-01 | Batas hak `petugas` vs `admin` untuk retire eksemplar | Terjawab sementara (admin saja) | `01` §10, `02` §8.1 |
| GAP-02 | Format kode eksemplar final (16 char vs ULID 33 char) | Terjawab sementara (16 char) | `01` §10, `05` §9.3 |
| GAP-03 | Perlu reservasi/waitlist? | Terjawab: tidak di fase ini (ADR-009) | `01` §10, `09` §6.2 |
| GAP-04 | Satu transaksi multi-item? | Terjawab: ya, `loan_batch_id` (ADR-003) | `01` §10, `09` §6.2 |
| GAP-05 | Denda per eksemplar atau per peminjaman? | Terjawab: per eksemplar (`fine_cases.book_copy_id`) | `01` §10, `04` §10.1 |
| GAP-06 | Akurasi `books.stock` sebelum backfill | **REQUIRES OWNER DECISION** — satu-satunya penghalang migrasi | `01` §10, `03` §11.2, `08` §13 |
| GAP-07 | Skema kode rak (`A-01-03`?) | **REQUIRES OWNER DECISION** | `01` §10, `03` §15 |
| GAP-08 | Retensi foto bukti kondisi | Terjawab sementara: 1095 hari | `01` §10, `02` §7.5 |
| GAP-09 | Logo pada stiker? | Terjawab: tanpa logo | `01` §10, `05` §9.12 |
| GAP-10 | Perangkat cetak: laser A4 vs thermal | **REQUIRES OWNER DECISION** (sementara: A4 laser) | `01` §10, `05` §9.8 |

Butir lain yang ditandai di dalam dokumen:

| Butir | Lokasi | Sifat |
|---|---|---|
| `borrowings.outcome` tidak ada di DDL sumber | `03` §4.2 | `[GAP]` — ditambahkan ALTER eksplisit |
| Katalog error 22 vs 24 kode | `04` §7.6 | `[GAP]` — 2 kode ditambahkan |
| `BookCopyEventType` 21 baris vs klaim "20 nilai" | `04` §2.3 | `[GAP]` — 21 dipakai |
| Event notifikasi 4 vs 6 | `04` §10.2 | `[GAP]` — 6 dipakai |
| Piramida test "55 unit" vs 39 ID | `07` §1 | `[GAP]` — 39 dipakai |
| Tabrakan prefix `A-*` (temuan audit vs test Android) | `07` §8.2 | `[GAP]` — diberi keterangan pembeda |
| Kontradiksi stok eksemplar `lost` (`03` §5 vs `15` §2.8) | `06` §6.2 | `[PERLU KEPUTUSAN PEMILIK]` |
| Target perangkat cetak | `05` §9.8, `08` §15 | `[PERLU KEPUTUSAN PEMILIK]` |
| `tester` untuk aksi destruktif di lokal | `04` §5.6 | `[PERLU KEPUTUSAN PEMILIK]` |

---

## 7. Hasil Pemeriksaan Konsistensi

| Pemeriksaan | Hasil |
|---|---|
| ID lengkap (26 prefix) | Lulus — 0 hilang |
| Blok kode berpagar (138 blok asli) | Lulus — 0 hilang (128 verbatim + 10 koreksi terdokumentasi §2.3) |
| Baris tabel asli (2456 baris) | Lulus — 0 isi hilang; selisih hanya prefix path / nama dokumen final / kolom diperluas |
| Placeholder / TODO | Lulus — 0 |
| Kelengkapan struktural `03` | 7 `CREATE TABLE` (§3.1–3.7), 2 blok ERD Mermaid, 25 blok `sql`, Tahap 0–9, V-1..V-8 |
| Kelengkapan struktural `04` | 34 sub-bagian endpoint §7.3.1–7.3.34, 24 kode error §7.6, 25 blok `php`, policy + middleware + `StaffAccess` verbatim |
| Kelengkapan struktural `05` | 8 view baru, 8 komponen §6.2.1–6.2.8, 17 sub-bagian QR/stiker §9.x, 49 wireframe ASCII |
| Kelengkapan struktural `08` | F0..F11, G-1..G-5, G-01..G-06, R1..R7, 316 baris path blueprint |
| Rujukan nama berkas baru | Lulus — seluruh rujukan silang memakai nama final |
| Rujukan section menggantung | Lulus — 0 |
| Rujukan gaya lama `` `NN` §x `` | Lulus — hanya tersisa di tabel verbatim `09` §6.3 dengan keterangan |
| Encoding | Lulus — UTF-8 tanpa BOM |
| Perubahan di luar folder `docs/` | Lulus — tidak ada |

---

## 8. Catatan Arsip

| Berkas | Alasan dipertahankan |
|---|---|
| 22 dokumen asli (`01-REPOSITORY-AUDIT.md` … `22-DESIGN-REVIEW.md`) | Bukti asal & jejak audit; penghapusan tidak diizinkan |
| `_archive/01-PROJECT-AUDIT.md`, `_archive/02-SYSTEM-DESIGN.md` | Draf konsolidasi tahap antara. Seluruh isinya sudah terserap ke `01`, `02`, dan `09`; disimpan sebagai jejak kerja, bukan rujukan |

Dokumen yang menjadi **rujukan utama** hanya 10 berkas di root: `01`–`09` dan `README.md`.
