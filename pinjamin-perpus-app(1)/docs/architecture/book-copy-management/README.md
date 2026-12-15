# Book Copy Management — Blueprint Desain (Konsolidasi)

Blueprint untuk mengubah **PinjamIn Perpus** dari model berbasis stok (`books.stock`) menjadi model berbasis **eksemplar fisik** (`book_copies`), tanpa memecah aplikasi dan tanpa merusak klien yang sudah ada.

> **Status keseluruhan: ANALYSIS & DESIGN ONLY.**
> Tidak ada kode sumber, migration, konfigurasi, dependency, API, atau UI yang diubah. Seluruh isi folder ini adalah dokumen.
>
> Blueprint ini adalah hasil konsolidasi 22 dokumen menjadi **10 berkas**. Lihat `DOCUMENT-CONSOLIDATION-CHECKLIST.md` untuk matriks pemetaan dan bukti kelengkapan.

---

## 1. Daftar Berkas

| # | Berkas | Isi | Audiens |
|---|---|---|---|
| 01 | `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` | Kondisi as-is dengan bukti path: arsitektur 3 lapisan, auth, route, alur data, 23 temuan backend, 7 mobile, 8 web, 12 konflik, 13 temuan keamanan, 8 temuan performa, 10 GAP | Semua |
| 02 | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` | Prinsip desain, BR-* + RULE-*, model domain (3 dimensi + state machine + event), 8 alur bisnis, 28 edge case, integrasi modul, model keamanan, taksonomi error, aturan prioritas | Produk, analis, backend |
| 03 | `03-DATABASE-AND-MIGRATION-DESIGN.md` | 7 tabel baru + 3 tabel diubah, DDL, ERD Mermaid, kamus data, query patokan, index, strategi cache stok, migrasi 9 tahap, cutover V-1..V-8 | Backend, DBA |
| 04 | `04-BACKEND-AND-API-SPECIFICATION.md` | Model, service, controller, otorisasi (policy + `admin-only`), konkurensi & idempotensi, 34 endpoint baru + endpoint lama diperluas, matriks error, logging, integrasi, keamanan | Backend, frontend |
| 05 | `05-APPLICATION-AND-DASHBOARD-UI-UX.md` | Perbaikan Android (termasuk hapus `ScanMode.LOGIN`), 8 halaman web baru, perubahan halaman existing, 8 komponen baru, state UI, hak akses per role, QR & stiker 80×50 mm | Android, frontend, operasional |
| 06 | `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` | Kondisi fisik, inspeksi rutin (stock opname), pemeriksaan pengembalian, maintenance, buku rusak/hilang/tidak layak, perpindahan lokasi, audit trail, jadwal, SOP | Operasional, backend |
| 07 | `07-TESTING-AND-QUALITY-ASSURANCE.md` | 39 unit, 30 integrasi, 45 feature, 17 migrasi, 7 web, 23 Android, E2E, security, concurrency, performance, 12 UAT, regresi, DoD, traceability | QA, semua |
| 08 | `08-IMPLEMENTATION-ROADMAP-AND-FILE-BLUEPRINT.md` | Fase F0..F11, blueprint file per platform (path lengkap), migration & cutover, rollout R1..R7, rollback, operasional, gerbang G-1..G-5 | Semua |
| 09 | `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` | Register risiko (teknis, operasional, migrasi, keamanan, performa), konflik C-01..C-12, temuan review CR/HI/ME/MI, GAP-01..GAP-10, **ADR-001..ADR-012 verbatim**, batasan, status kesiapan | Semua |
| — | `DOCUMENT-CONSOLIDATION-CHECKLIST.md` | Matriks 22 → 10 dokumen, bukti kelengkapan ID, daftar butir `[GAP]`, hasil pemeriksaan konsistensi | Auditor, semua |

Berkas pendukung (bukan rujukan utama):

| Lokasi | Isi |
|---|---|
| `docs/architecture/book-copy-management/*.md` bernomor `01-REPOSITORY-AUDIT.md` … `22-DESIGN-REVIEW.md` | 22 dokumen asli, dipertahankan sebagai arsip dan bukti asal |
| `_archive/` | Dua draf konsolidasi tahap antara; isinya sudah terserap penuh ke `01`, `02`, `09` |

---

## 2. Cara Membaca

Dokumen dirancang berurutan. Jika waktu terbatas:

| Waktu | Baca |
|---|---|
| 10 menit | `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §2–§4 |
| 30 menit | + `01` §3, §7, §8 dan `03` §3, §7 |
| 1 jam | + `04` §7, `05` §4, `06` §3 |
| Sebelum menulis kode | `09` §6.2 (ADR-001..012) dan `08` §13 (gerbang) — **wajib** |
| Sebelum menyentuh data produksi | `03` §11–§12 dan `08` §8–§10 |

---

## 3. Hubungan Antar Dokumen

```
01 PROJECT AUDIT & CURRENT ARCHITECTURE   (kondisi as-is)
        │
        ▼
02 BUSINESS REQUIREMENTS & WORKFLOWS      (apa yang harus benar)
        │
   ┌────┴─────────────┬───────────────┬──────────────┐
   ▼                  ▼               ▼              ▼
03 DATABASE      04 BACKEND      05 UI/UX       06 INSPECTION
 & MIGRATION       & API          (Android,       (kondisi,
   │                  │            web, QR)        audit)
   └────────┬─────────┴───────────────┴──────────────┘
            ▼
07 TESTING & QA  ◄──── 08 ROADMAP & FILE BLUEPRINT
            │                  │
            └──────────┬───────┘
                       ▼
        09 RISK, GAP & ARCHITECTURE DECISIONS
        (ADR-001..012 mengikat seluruh dokumen di atas)
```

**Aturan konsistensi bila terjadi pertentangan:**

1. **ADR** — `09` §6.2 (mengikat implementasi)
2. **Requirement** — `02` §2 (BR-*, RULE-*)
3. **Lifecycle** — `02` §3 (nilai enum, state machine, guard)
4. **Skema/API** — `03` §3–§4, `04` §7
5. **Dokumen lain** — UI, operasional, roadmap

---

## 4. Glosarium ID

| Prefix | Arti | Didefinisikan di |
|---|---|---|
| `BR-*` | Business requirement | `02` §2.3–2.8 |
| `RULE-*` | Aturan bisnis yang mengikat | `02` §2.9 |
| `C-01..C-12` | Konflik dengan sistem lama | `01` §7, `09` §3 |
| `GAP-01..GAP-10` | Pertanyaan terbuka | `01` §10, `09` §5 |
| `E-01..E-28` | Edge case | `02` §5 |
| `T-01..T-17` (+ `T-02b`) | Transisi status eksemplar | `02` §3.2 |
| `CD-01..CD-06` | Aturan kondisi fisik | `02` §3.3, `06` §2.3 |
| `LB-01..LB-04` | Aturan label | `02` §3.4 |
| `BL-01..BL-05` | Aturan peminjaman | `02` §3.5 |
| `A-01..A-23` | Temuan audit backend **atau** test Android | `01` §4 / `07` §8 |
| `M-01..M-07` | Temuan mobile | `01` §5 |
| `W-01..W-08` | Temuan web | `01` §6 |
| `SEC-01..SEC-13` | Temuan keamanan | `01` §8, `04` §11.1 |
| `P-01..P-08` | Temuan performa | `01` §9 |
| `U-` / `I-` / `F-` | Test unit / integrasi / feature | `07` §3 / §4 / §5 |
| `UAT-01..UAT-12` | Skenario uji terima | `07` §13 |
| `ADR-001..ADR-012` | Keputusan arsitektur | `09` §6.2 |
| `CR-` / `HI-` / `ME-` / `MI-` | Temuan review independen | `09` §4 |
| `RO-01..RO-10` | Risiko operasional | `09` §2.2 |
| `G-1..G-5` | Gerbang sebelum implementasi | `08` §13, `09` §10 |

---

## 5. Inti Perubahan dalam 10 Baris

1. `books` tetap = **judul**; `book_copies` baru = **unit fisik**.
2. Setiap eksemplar punya `copy_code` imutabel (`PIP-EX-0007-0003`) yang dicetak sebagai QR.
3. Tiga dimensi terpisah: `circulation_status`, `condition`, `label_status`.
4. `borrowings.book_copy_id` mengikat peminjaman ke unit, bukan judul; `active_copy_id` (generated) mencegah double-loan di level DB.
5. `books.stock` jadi **cache turunan** yang dipelihara observer — kontrak API lama utuh.
6. Semua transisi status lewat satu service, dalam `DB::transaction` + `lockForUpdate`.
7. `book_copy_events` append-only = riwayat lengkap tiap eksemplar.
8. Inspeksi **tidak pernah** otomatis menandai hilang; butuh 2 sesi + verifikasi admin.
9. Denda kerusakan **tidak** dihitung otomatis; staff memutuskan nominalnya.
10. QR lama tetap dikenali; klien lama tetap berfungsi.

---

## 6. Urutan Implementasi

Ringkas; detail lengkap per fase ada di `08` §3.

| Fase | Isi | Dokumen acuan | Gerbang keluar |
|---|---|---|---|
| **F0** | Perbaikan bug penghalang (C-06, C-07, C-10, SEC-01) | `01` §7/§8, `05` §5 | Bug hilang, tidak ada fitur baru |
| **F1** | Skema: 7 tabel + kolom nullable + seed lokasi + flag | `03` §3, §11 | Migration jalan, rollback teruji |
| **F2** | Model, enum, observer, cache stok, **rewrite accessor `Book`** | `04` §2–§3, `03` §5 | I-15..I-20 + I-25 lulus |
| **F3** | `BookCopyService` + seluruh transisi | `02` §3, `04` §3 | I-01..I-09 lulus |
| **F4** | Backfill + rekonsiliasi + verifikasi | `03` §11–§12 | V-1..V-8 lulus |
| **F5** | API eksemplar + scan + laporan | `04` §7 | F-01..F-24, F-37..F-45 lulus |
| **F6** | Web: daftar, detail, scan center | `05` §4 | UAT-04, UAT-07 lulus |
| **F7** | Label & cetak | `05` §9 | UAT-01..UAT-03 lulus |
| **F8** | Inspeksi | `06` §3, `05` §4.5 | UAT-06 lulus |
| **F9** | Maintenance | `06` §5 | F-34..F-36 lulus |
| **F10** | Mobile | `05` §3 | A-01..A-07 lulus |
| **F11** | Pembersihan logika stok lama | `03` §11, `04` §12 | Semua test lulus |

Feature flag `settings.book_copy_enabled` (default `false`) sampai F4 selesai. Lihat `08` §9.

---

## 7. Yang Harus Diputuskan Sebelum Implementasi

| ID | Pertanyaan | Status | Blokir apa |
|---|---|---|---|
| GAP-01 | Bolehkah `petugas` melakukan retire? | Terjawab sementara: admin saja | Middleware & UI `02` §8.1 |
| GAP-02 | Format kode final? | Terjawab sementara: 16 char | `CopyCodeGenerator`, ukuran QR |
| GAP-03 | Reservasi masuk scope? | Terjawab: **tidak** (ADR-009) | — |
| GAP-04 | Peminjaman multi-item? | Terjawab: **ya** (ADR-003) | — |
| GAP-05 | Denda per eksemplar? | Terjawab: **ya** (`fine_cases.book_copy_id`) | — |
| GAP-06 | Apakah `books.stock` akurat? | **REQUIRES OWNER DECISION** | Kualitas data migrasi `03` §11 |
| GAP-07 | Format kode rak? | **REQUIRES OWNER DECISION** | Seed `locations` |
| GAP-08 | Retensi foto? | Terjawab sementara: 1095 hari | Storage `02` §7.5 |
| GAP-09 | Logo pada stiker? | Terjawab: **tidak** | — |
| GAP-10 | Perangkat cetak? | **REQUIRES OWNER DECISION** (sementara A4 laser) | `05` §9.8 |

> Tanpa jawaban GAP-06, migrasi tetap bisa jalan tetapi semua eksemplar hasil backfill diberi `label_status = pending` sehingga tidak bisa dipinjam sebelum diverifikasi fisik.

---

## 8. Verifikasi Kepatuhan Pekerjaan Ini

| # | Batasan | Status |
|---|---|---|
| 1 | Tidak mengubah kode sumber | ✅ `git status` hanya menampilkan `docs/` |
| 2 | Tidak membuat/menjalankan migration | ✅ tidak ada file migration baru |
| 3 | Tidak mengubah struktur DB | ✅ tidak ada DDL dieksekusi |
| 4 | Tidak mengubah konfigurasi | ✅ `.env`, `config/` tidak disentuh |
| 5 | Tidak mengubah dependency | ✅ `composer.json`, `package.json`, `build.gradle.kts` tidak disentuh |
| 6 | Tidak menginstal paket | ✅ tidak ada `composer require` / `npm install` |
| 7 | Tidak mengubah API/UI | ✅ hanya spesifikasi |
| 8 | Tidak refactor / hapus fitur | ✅ hanya rekomendasi |
| 9 | Hanya Markdown di folder dokumen | ✅ 9 dokumen + `README.md` + checklist |
| 10 | Tidak ada isi dokumen asli yang hilang | ✅ 0 ID hilang dari 26 prefix; lihat `DOCUMENT-CONSOLIDATION-CHECKLIST.md` §2 |
| 11 | Item tak terverifikasi ditandai | ✅ `[GAP]`, `[ASUMSI]`, `[PERLU KEPUTUSAN PEMILIK]` |
| 12 | Ditinjau ulang secara independen | ✅ `09` §4, verdict **READY WITH CONDITIONS** |

Perintah verifikasi:

```
git -C "<repo>" status --short
```

Harapan: hanya `docs/` (untuk pekerjaan ini) plus artefak yang sudah ada sebelumnya.

---

## 9. Batasan yang Diakui

| # | Batasan |
|---|---|
| 1 | Angka performa adalah estimasi desain, bukan benchmark |
| 2 | Ukuran stiker & grid adalah spesifikasi, belum diuji pada printer nyata |
| 3 | Data produksi tidak diakses; hanya DB lokal (15 buku, 0 peminjaman) |
| 4 | Tidak ada test yang ditulis; hanya strategi test |
| 5 | Keputusan bisnis (GAP-06, GAP-07, GAP-10) menunggu pemilik produk |
| 6 | Timezone `UTC` belum diperbaiki; rekomendasi ada di `08` §11.1 |

---

## 10. Setelah Dokumen Ini

Blueprint dirancang agar bisa dieksekusi langsung oleh developer atau AI CLI:

1. Baca `09` §6.2 (ADR) lebih dulu — keputusan tidak bisa dinegosiasikan saat implementasi.
2. Ikuti fase F0→F11 di `08` §3, jangan melompat.
3. Gunakan `07` sebagai definition of done.
4. Bila menemukan pertentangan antar dokumen, gunakan urutan prioritas §3 dan catat sebagai ADR baru (`09` §8.2).
5. Baca `08` §13 dan `09` §10 sebelum mulai: lima gerbang (G-1..G-5) harus lulus lebih dulu.
