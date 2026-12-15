# Book Copy Management — Implementation Blueprint
## PinjamIn Perpus

> **Status: ANALYSIS & DESIGN ONLY.**
> Tidak ada source code, migration, database, route, API, konfigurasi, dependency, atau UI aktual yang diubah.
> Seluruh isi folder ini adalah dokumen Markdown.

| Item | Nilai |
|---|---|
| Repository | `C:/projekUkom-PinjamInPerpus/pinjamin-perpus-app(1)` |
| Branch saat audit | `feature/perubahan-kompleks-user` |
| Basis keputusan | `docs/architecture/book-copy-management/` (10 dokumen konsolidasi) |
| Dokumen ini | 15 berkas, acuan implementasi |
| Status keputusan | **D-01..D-10 final** (lihat `12`) |
| Blocking | tidak ada; F2 menunggu audit `13` §3 |

---

## 1. Daftar Berkas

| # | Berkas | Isi | Audiens |
|---|---|---|---|
| 01 | `01-IMPLEMENTATION-OVERVIEW.md` | Executive summary, scope, audit repo (bukti path), arsitektur as-is & to-be, tabel audit, divergensi dokumen lama vs kode, ADR ringkas | semua |
| 02 | `02-DOMAIN-AND-BUSINESS-RULES.md` | Book vs BookCopy, identitas, 3 dimensi, state machine T-01..T-17, aturan CD/LB/BL/OD, riwayat, 15 workflow, multi-item | produk, backend, QA |
| 03 | `03-DATABASE-IMPLEMENTATION-DESIGN.md` | Audit DB, conceptual/logical/physical ERD, DDL 6 tabel + 3 alter, index, query patokan, konkurensi, idempotency, migrasi 10 tahap, cutover, rollback, verifikasi V-1..V-8 | backend, DBA |
| 04 | `04-LARAVEL-BACKEND-IMPLEMENTATION-DESIGN.md` | Struktur file, enum, service, business logic per proses, API contract 24+2 endpoint, validasi, otorisasi, event/job, taksonomi error, efisiensi query | backend, frontend |
| 05 | `05-STAFF-WEB-UI-UX-AND-IMPLEMENTATION-DESIGN.md` | Audit UI, navigasi (1 menu + tab), permission 19 baru + matriks role, 10 spesifikasi halaman (20 poin), wireframe, 9 komponen, state, responsive, file mapping | frontend, desain, QA |
| 06 | `06-ANDROID-UI-UX-AND-IMPLEMENTATION-DESIGN.md` | Audit Android, batas perubahan, Detail Buku, ketersediaan, riwayat, scanner (hapus LOGIN), DTO/VM/repository/navigation, wireframe, file mapping | Android, QA |
| 07 | `07-QR-LABEL-AND-OPERATIONAL-DESIGN.md` | QR payload & resolusi, label 80×50 / 70×40, cetak A4, reprint, inspeksi, pemeliharaan, lost/found, retire, rekonsiliasi, SOP | operasional, frontend |
| 08 | `08-SECURITY-INTEGRATION-AND-RELIABILITY.md` | Model ancaman, matriks aksi berisiko, validasi, rate limit, privasi, kontrak integrasi, performa, logging, backup, deployment | security, backend, ops |
| 09 | `09-TESTING-AND-ACCEPTANCE-CRITERIA.md` | Unit/feature/API/authz/DB/concurrency/Android/web/E2E, 30 negatif, 15 acceptance, traceability, CI | QA, semua |
| 10 | `10-IMPLEMENTATION-ROADMAP-AND-FILE-MAPPING.md` | Fase F0..F11, dependency, milestone, file mapping aktual, estimasi, gerbang, rollback | PM, semua |
| 11 | `11-OPEN-DECISIONS-AND-GAP-REGISTER.md` | GAP-01..GAP-16, keputusan teknis vs bisnis, asumsi, ADR-001..ADR-018, risiko | pemilik, arsitek |
| 12 | `12-OWNER-DECISION-SHEET.md` | **Decision record**: D-01..D-10 final, konsep bukti foto (D-07), permintaan anggota (D-09), tanda tangan G-1 | pemilik, PM |
| 13 | `13-STAGING-PREFLIGHT-AND-DATA-AUDIT-PACK.md` | Checklist lingkungan, 14 query audit read-only, matriks mode backfill, dry-run, V-1..V-8, uji cetak label, rollback drill | DBA, backend, ops, QA |
| 14 | `14-F1-MIGRATION-WORKPACK.md` | Urutan 8 migration, spesifikasi kolom/index/FK, guard SQLite, runbook lokal/staging, verifikasi, rollback, test skema, DoD F1 | backend, DBA |
| 15 | `15-F1-STAGING-VERIFICATION-EVIDENCE.md` | Bukti eksekusi + verifikasi 8 migration F1 di staging replica lokal (35 pass, rollback drill) | backend, DBA, QA |
| 16 | `16-F2-BACKFILL-EVIDENCE.md` | Bukti F2: backfill (dry-run vs A-01, 64 salinan, V-1..V-5, idempotensi) + observer cache stok T6 & `copies:sync-stock` | backend, DBA, QA |
| 17 | `17-F3-DOMAIN-CORE-EVIDENCE.md` | Bukti F3 inti: enum, `CopyCodeGenerator`, `CopyStatusService` (T-01..T-17), `CopyHistoryWriter`, 25 tes | backend, QA |
| 18 | `18-F4-API-CORE-EVIDENCE.md` | Bukti F4 tahap 1: 20 permission `copies.*`, 15 route, `BookCopyController` + `LocationController`, guard per aksi | backend, QA |
| 19 | `19-F5-WEB-DAFTAR-REGISTRASI-EVIDENCE.md` | Bukti F5 tahap 1: `copyService`, halaman Daftar `/copies` & Registrasi `/copies/new`, 1 item sidebar, typecheck + build | frontend, QA |
| 20 | `20-F4-INSPECTION-EVIDENCE.md` | Bukti F4/F7 pemeriksaan: `InspectionService` (INS code, scope, deteksi 2 sesi), 6 endpoint, 2 halaman web, 11 tes | backend, frontend, QA |
| 21 | `21-F4-MAINTENANCE-EVIDENCE.md` | Bukti F4/F7 pemeliharaan: `MaintenanceService` (reported→assessed→in_progress→completed), 4 endpoint, halaman `/copies/maintenance`, 10 tes | backend, frontend, QA |
| 22 | `22-T7-RECONCILIATION-EVIDENCE.md` | Bukti T7 rekonsiliasi: deteksi drift stok vs salinan aktif, `sync_cache`/`register_missing` + audit, halaman `/copies/reconcile` & `/copies/activity`, 6 tes | backend, frontend, QA |
| 23 | `23-F6-MOBILE-ANDROID-EVIDENCE.md` | Bukti F6 mobile/Android: eligibility, request `copy_code`, cancel, `copies_availability`, scanner 4 mode, Detail Buku & Riwayat, 8 tes | backend, android, QA |
| 24 | `24-F8-CONCURRENCY-E2E-EVIDENCE.md` | Bukti F8: 6 uji konkurensi, 12 E2E, 20 skenario negatif, 5 bug nyata (pending mengunci stok, factory unique, retired inspection, kondisi pemeliharaan) | backend, QA |
| 25 | `25-CUTOVER-OPERATIONAL-GATES-EVIDENCE.md` | Bukti uji paralel MySQL (10 pass), command `copies:reconcile/opname/labels`, urutan cutover & rollback, gate manual yang tersisa | backend, DevOps, operasional |
| 26 | `26-STALE-REQUEST-AND-ANDROID-SCANNER-EVIDENCE.md` | Auto-cancel permintaan pending >7 hari (terjadwal), scanner Android Kembali/Perpanjang via eligibility + `active_borrowing_id`, alat QA dipindah ke `scripts/` | backend, android |
| 27 | `27-EVIDENCE-UPLOAD-AND-OVERRIDE-EVIDENCE.md` | Unggah foto bukti (`/copies/evidence`, 2 MB, JPG/PNG/WEBP), override admin dengan konfirmasi kode, keputusan `DOUBLE_RETURN` 409, UI check-in & detail | backend, frontend |
| 28 | `28-EVIDENCE-RETENTION-AND-BOOK-LINK-EVIDENCE.md` | Job retensi foto 1095 hari (bulanan), tautan "Eksemplar per judul" dari `BooksView` ke `/copies?book_id=`, 4 tes | backend, frontend |
| 29 | `29-FEATURE-FLAGS-EVIDENCE.md` | Feature flag cutover `COPIES_STOCK_SOURCE`/`COPIES_ENFORCE_CHECKOUT`, perilaku `available_stock` & checkout, urutan cutover/rollback, 5 tes | backend, DevOps |
| 30 | `30-STAFF-NOTIFICATIONS-AND-SCHEDULED-VERIFY-EVIDENCE.md` | Notifikasi staf `staff_notifications` untuk retire (admin + book_manager, bell di CopiesView), jadwal harian `copies:verify` 02:00, 4 tes | backend, frontend |
| — | `README.md` | Panduan, urutan baca, validasi lintas dokumen | semua |

---

## 2. Urutan Membaca

| Waktu | Baca |
|---|---|
| 10 menit | `01` §1–§6 |
| 30 menit | + `02` §1–§6 |
| 1 jam | + `03` §5–§7 dan `04` §6–§7 |
| Sebelum menulis UI | `05` §2–§18 dan `06` §2–§13 |
| Sebelum menyentuh data produksi | `03` §11–§12 dan `10` §7 |
| Sebelum rapat keputusan | `12` D-01..D-10 dan `11` §2 |
| Sebelum backfill | `13` §3–§5 dan `14` §5–§7 |
| Sebelum coding | `10` §2 dan `11` §4 |

---

## 3. Hubungan Dokumen

```
01 OVERVIEW (kondisi & keputusan)
   │
   ├──► 02 DOMAIN (status, kondisi, aturan, workflow)
   │        │
   │        ├──► 03 DATABASE (skema, migrasi, konkurensi)
   │        │        │
   │        │        └──► 04 BACKEND (service, API, error)
   │        │                 │
   │        │        ┌────────┴─────────┐
   │        │        ▼                  ▼
   │        │   05 STAFF WEB        06 ANDROID
   │        │        │                  │
   │        │        └────────┬─────────┘
   │        │                 ▼
   │        │            07 QR & OPERASIONAL
   │        │                 │
   │        └─────────────────┼──────────────┐
   │                          ▼              ▼
   │                    08 SECURITY      09 TESTING
   │                          │              │
   │                          └──────┬───────┘
   │                                 ▼
   │                        10 ROADMAP & FILE MAP
   │                                 │
   └────────────────────────────────►11 GAP & ADR (mengikat)
```

**Aturan konsistensi bila ada pertentangan:**

1. `11` ADR (mengikat)
2. `02` aturan domain (R-*, CD-*, LB-*, BL-*, T-*)
3. `03` skema & migrasi
4. `04` kontrak API
5. `05`/`06` UI
6. `09` test
7. `10` urutan & path

---

## 4. Ringkasan Perubahan dalam 12 Baris

1. `books` tetap judul; `book_copies` baru = salinan fisik.
2. `copy_code` `PIP-EX-0007-0003` (16 char) = identitas QR, imutabel.
3. `ulid` = identitas internal API.
4. Tiga dimensi: `circulation_status` (7), `condition` (5), `label_status` (4).
5. `book_copy_events` append-only = riwayat unit.
6. Audit memakai `transaction_audit_logs` yang sudah ada.
7. `borrowings.book_copy_id` + `loan_batch_id` + `active_copy_id` unique.
8. `outcome` menggantikan `condition_in='lost'`; `book_condition` tetap.
9. `books.stock` = cache turunan; `available_stock` accessor.
10. Staff Web: 1 menu + 8 tab, 10 halaman, 9 komponen baru, tanpa dependency baru.
11. Android: Detail Buku, Riwayat, dan 4 mode scanner permintaan (pinjam/kembali/perpanjang); staff mengonfirmasi.
12. Cutover dengan feature flag + rekonsiliasi; rollback tanpa kehilangan data.

---

## 5. Urutan Implementasi Ringkas

```
F0 keputusan ─► F1 skema ─► F3 domain ─► F4 API ─► F5 sirkulasi
                   │                          │
                   └► F2 backfill             └► F6 web P0 ─► F7 web P1 ─► F8 android
                                                                   │
                                              F9 E2E ◄─────────────┘
                                                 │
                                            F10 cutover ─► F11 stabilisasi
```

Gerbang: G-1 (sebelum F2), G-2 (sebelum F6), G-3 (sebelum F9), G-4 (sebelum F10), G-5 (sebelum F11).

---

## 6. Validasi Lintas Dokumen

| # | Pemeriksaan | Hasil |
|---|---|---|
| 1 | Kelengkapan dokumen (01–14 + README) | ✅ 15 berkas |
| 2 | Konsistensi nama tabel | ✅ `book_copies`, `book_copy_events`, `locations`, `inspection_sessions`, `copy_inspections`, `copy_maintenance`, `borrowings`, `fine_cases` |
| 3 | Konsistensi status | ✅ 7 `circulation_status`, 5 `condition`, 4 `label_status`, 4 `outcome` |
| 4 | Konsistensi API | ✅ endpoint di `04` = yang dipakai `05`/`06`/`10` |
| 5 | Konsistensi permission | ✅ 20 slug sama di `05` §3.2, `04` §9, `10` §4.2 |
| 6 | Konsistensi UI ↔ business logic | ✅ tidak ada `available` tanpa `label_status=applied`; tombol sesuai permission |
| 7 | Konsistensi Android ↔ backend | ✅ field aditif nullable; tidak ada perhitungan status di klien |
| 8 | Konsistensi Staff Web ↔ backend | ✅ semua angka dari API; form sesuai validasi |
| 9 | Validitas file mapping | ✅ path diverifikasi dari repo aktual |
| 10 | Tidak ada scope creep UI | ✅ 14 halaman web & 6 layar Android dinyatakan tetap |
| 11 | Tidak ada perubahan kode | ✅ lihat §9 |
| 12 | GAP & keputusan tercatat | ✅ GAP-01..GAP-16 ditutup/diputuskan + ADR-001..020 + D-01..D-10 |

---

## 7. Halaman/Modul yang Dirancang vs Tidak Diubah

### 7.1 Dirancang (dalam scope)

| Platform | Item |
|---|---|
| Staff Web (baru) | Daftar Eksemplar, Detail Eksemplar, Registrasi, Scan Center, Pemeriksaan, Jalankan Pemeriksaan, Pemeliharaan, Label, Rekonsiliasi, Aktivitas |
| Staff Web (diperluas) | Manajemen Buku (aksi & ringkasan eksemplar), Transaksi (kolom/filter/form/scan), Konfirmasi (kolom `copy_code`), Book Editor (teks bantuan opsional) |
| Android (diperluas) | Detail Buku, Riwayat, Scanner anggota |

### 7.2 Sengaja tidak diubah

| Platform | Item |
|---|---|
| Staff Web | Dashboard, Manajemen Member, Manajemen User, Denda, Laporan, Moderasi Ulasan, Notifikasi, Pengaturan, Role & Permission, Manajemen Staff, Storage Media, Kategori, Login, Forbidden; `TheHeader`, `MainLayout`, seluruh komponen `common/*`, `tailwind.config.js`, `style.css` |
| Android | Beranda, Katalog, Profil, Edit Profil, Pengaturan, Bantuan, Tentang, Notifikasi, Denda, Pembayaran, Auth screens, `BottomNavBar`, tema, `BookCard`, `CommonComponents` |
| Backend | Endpoint & halaman modul lain; `AuditLogger`; `FineCalculatorService`; notifikasi; RBAC existing |

---

## 8. Glosarium

| Istilah | Arti |
|---|---|
| Eksemplar / copy | Satu salinan fisik buku |
| `copy_code` | Kode identitas eksemplar yang dicetak sebagai QR |
| `ulid` | ID internal 26 karakter |
| `circulation_status` | Status sirkulasi unit |
| `condition` | Kondisi fisik unit |
| `label_status` | Status stiker |
| `outcome` | Hasil pengembalian |
| `loan_batch` | Grup transaksi satu checkout |
| `active_copy_id` | Kolom generated penjaga double-loan |
| `needs_investigation` | Flag unit yang tidak ditemukan 2 sesi |
| `pending_label` | Unit terdaftar, belum berlabel |
| ADR | Architecture Decision Record |
| GAP | Pertanyaan/keputusan terbuka |
| BL/CD/LB/R-ID | Prefix aturan di `02` |

---

## 9. Konfirmasi Tidak Ada Perubahan Kode

Dokumen ini dibuat tanpa:

- menulis/mengubah file selain `docs/architecture/book-copy-management/implementation-blueprint/**`;
- menjalankan migration, seeder, atau query tulis;
- mengubah route, controller, service, model, view, komponen, DTO, atau tema;
- menginstal/menghapus dependency;
- membuat commit atau berpindah branch.

Bukti diberikan pada laporan akhir (hasil `git status --short` dan `git diff --stat`).

---

## 10. Cara Memperbarui Dokumen

1. Perubahan keputusan → update `11` (GAP/ADR) **lebih dulu**.
2. Perubahan skema → `03`, lalu `04`, lalu `05`/`06` bila memengaruhi API/UI.
3. Perubahan aturan domain → `02`, lalu `09` (test) dan `10` (dampak).
4. Jangan mengubah dokumen lama di folder induk; cukup catat divergensi di `01` §5.1.
5. Setiap perubahan harus lolos 12 pemeriksaan §6.

---

## 11. Langkah Berikutnya

**Keputusan pemilik sudah selesai:** D-01=A, D-02=A, D-03=B, D-04=A, D-05=A, D-06=A, D-07=B′, D-08=B, D-09=B′, D-10=A (lihat `12`).

1. Jalankan paket audit `13` §3 di staging (read-only).
2. Mulai F1 (migration) — tidak terblokir lagi.
3. Backfill `draft` + verifikasi V-1..V-5.
4. Cetak satu lembar label 80×50 mm untuk menutup G-4 sebelum F10.
