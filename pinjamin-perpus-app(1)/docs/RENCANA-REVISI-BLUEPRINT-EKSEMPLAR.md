# Audit Kesesuaian & Rencana Revisi — Blueprint Final Manajemen Eksemplar v1.0

> **STATUS KEPUTUSAN (disetujui pemilik):**
> - **A — Roadmap 10 fase: DISETUJUI.**
> - **B — Semua D-Q mengikuti rekomendasi:** D-Q1 terapkan langsung (tanpa grandfathering) · D-Q2 drift = laporan read-only · D-Q3 pertahankan `replacement_price` · D-Q4 hapus `skipped` · D-Q5 implementasikan purge · D-Q6 buat permission + role Petugas Opname · D-Q7 biaya/vendor/PIC kolom tersendiri · D-Q8 Kategori dilebur ke Manajemen Buku · D-Q9 dua ukuran stiker (80×50 + 50×30) · D-Q10 perpanjangan **tidak boleh** saat terlambat · D-Q11 export CSV · D-Q12 tampilkan kolom "QR tercetak" (read-only).
> - Eksekusi dimulai dari Fase 0.

**Proyek:** PinjamIn Perpustakaan — `pinjamin-perpus-app(1)`
**Acuan:** Blueprint Final Manajemen Eksemplar v1.0 (keputusan terkonfirmasi) — **sumber kebenaran utama**
**Objek audit:** Backend Laravel · Database · API · Web Staff (Vue 3) · Android (Kotlin) · Hak akses · Alur bisnis
**Status:** TAHAP 1 — audit & rencana. **Belum ada perubahan kode/database.** Menunggu persetujuan.

---

## 1. Ringkasan Eksekutif

### 1.1 Posisi saat ini

Implementasi yang ada **sudah kuat pada fondasi** yang blueprint butuhkan: identitas eksemplar (`PIP-EX-XXXX-XXXX`), service transisi terpusat, event log append-only, row locking, idempotensi checkout, dan test suite 20 file. Ini berarti revisi bersifat **penataan ulang dan penyederhanaan**, bukan membangun dari nol.

Namun blueprint **mengubah lima hal fundamental** yang saat ini tidak ada atau bahkan bertentangan:

| # | Keputusan blueprint | Kondisi saat ini | Gap |
|---|---|---|---|
| K-1 | QR dicetak **dari daftar eksemplar** | Halaman Label terpisah + langkah "Tandai Tercetak" wajib | ❌ |
| K-2 | Foto kerusakan **opsional** | Backend **mewajibkan** foto untuk check-in rusak (D-07) | ❌ |
| K-3 | Opname **per rak + seluruh koleksi** | 4 cakupan (all/category/location/custom) + auto-flag "hilang 2×" | 🟡 |
| K-4 | Perbaikan **wajib persetujuan Admin** | Tidak ada konsep persetujuan sama sekali; book_manager bisa retire sepihak | ❌ |
| K-5 | `pending_label` **bukan status operasional** | Registrasi selalu `pending_label`; verifikasi label jadi syarat pinjam | ❌ |

### 1.2 Skala pekerjaan

| Area | Kesesuaian | Pekerjaan dominan |
|---|---|---|
| Domain/status/transisi backend | 🟡 60% | perbaiki + perketat guard |
| Database | 🟡 70% | migrasi kondisi 5→3, hapus kolom label, restukturisasi pemeliharaan |
| API | 🟡 65% | hapus 6 endpoint, ubah 8, tambah 6 |
| UI Web Staff | 🔴 40% | konsolidasi 9 tab → 1 halaman + 2 laporan; hapus 4 halaman |
| Android | 🟡 70% | payload ketersediaan, disiplin QR, satukan jalur pengajuan |
| Hak akses | 🟡 55% | tambah approval, pindahkan retire ke Admin, role Opname |
| Audit log | 🟡 65% | tambah event lokasi/approval/opname, perbaiki filter UI |

### 1.3 Prinsip eksekusi

1. **Blueprint menang** setiap konflik, tetapi setiap penghapusan didahului analisis dampak (bab 5).
2. **Tidak ada big-bang**: 10 fase, tiap fase punya rollback dan kriteria lulus.
3. **Data lama tidak boleh rusak**: migrasi kondisi & status dilakukan dengan dry-run dan audit query (bab 13).
4. **Android ikut kontrak baru** sebelum endpoint lama dimatikan (feature flag per endpoint).

---

## 2. Metode Audit

1. Membaca seluruh kode relevan: 11 service Circulation, 7 controller eksemplar, 20 file test, 12 view Vue + 11 komponen, layar/ViewModel Android, migrasi database, seeder role-permission, config, dan command artisan.
2. Membandingkan butir-per-butir dengan blueprint §1–§22.
3. Memakai dua dokumen audit sebelumnya sebagai bukti perilaku UI: `docs/AUDIT-SISTEM-EKSEMPLAR.md` (domain/backend) dan `docs/AUDIT-UI-EKSEMPLAR.md` (UI/flow, 39 temuan U-*).
4. Verifikasi silang titik rawan: kalkulator denda, dependensi `label_status`, payload ketersediaan mobile, jalur perpanjangan ganda.

**Legenda kesesuaian:** ✅ sesuai · 🟡 sebagian/perlu penyesuaian · ❌ tidak sesuai · ➕ fitur baru yang belum ada · ⛔ ada dan harus dihapus

---

## 3. Matriks Kesesuaian per Bab Blueprint

### §1 Keputusan final

| Keputusan | Implementasi saat ini | Status | Rujukan |
|---|---|---|---|
| QR dicetak dari daftar eksemplar | Halaman `/copies/labels` terpisah; pratinjau + cetak + mark-printed = 3 langkah lepas | ❌ | U-8 |
| Foto kerusakan opsional | `CopyStatusService::assertGuards()` mewajibkan ≥1 foto bila check-in rusak; UI tidak memvalidasi → 422 setelah submit | ❌ | F-07 |
| Opname per rak & seluruh koleksi | `scope_type` = all/category/location/**custom**; `custom` diam-diam = all | 🟡 | U-19, F-4 |
| Perbaikan butuh persetujuan Admin | `MaintenanceService` langsung reported→assessed→in_progress; tidak ada approval | ❌ | — |
| Catatan tambahan | — | — | — |

### §2 Tujuan & prinsip

| Prinsip | Status | Catatan |
|---|---|---|
| Satu eksemplar satu identitas permanen | ✅ | `ulid`+`copy_code` imutabel, `CopyCodeGenerator` |
| Satu sumber data utama | ❌ | 4 rumus "tersedia" hidup bersamaan (C-1); flag `COPIES_STOCK_SOURCE` |
| Alur kerja sederhana | ❌ | 9 tab, verifikasi label lintas 3 halaman, 2 jalur koreksi |
| Status ≠ kondisi | ✅ | dua kolom terpisah, `changeCondition` tidak menyentuh status |
| Semua perubahan tercatat | 🟡 | 8 dari 24 event tak pernah ditulis; opname tidak menulis event |
| Validasi di backend | ✅ | guard di service; tetapi UI punya celah (U-13, U-28) |
| Hak akses mengikuti tanggung jawab | 🟡 | kasir memegang `copies.status.update` yang mencakup aksi berbahaya |

### §3 Identitas & QR

| Butir | Status | Catatan |
|---|---|---|
| Format `PIP-EX-{book}-{seq}` | ✅ | identik |
| Kode otomatis, tak duplikat, tak dipakai ulang | ✅ | unique constraint + seq naik |
| QR eksemplar ≠ QR judul ≠ QR anggota, **tanpa menebak** | ❌ | `CopyQrResolver` menebak 5 format (JSON copy, JSON book, kode, ISBN, angka) |
| Stiker: QR + kode + judul + ISBN + identitas + peringatan | 🟡 | QR/kode/judul/ISBN/lokasi ada; **peringatan "jangan dilepas" belum ada** |

### §4 Status & kondisi — **gap terbesar**

| Butir | Blueprint | Saat ini | Status |
|---|---|---|---|
| Jumlah status | 5 (available, on_loan, maintenance, lost, retired) | 6 (+ `pending_label`) | ❌ |
| Registrasi langsung dapat status | good/fair → `available`; damaged → `maintenance` | selalu `pending_label` | ❌ |
| Pencetakan QR bukan syarat pinjam | event administratif saja | `verify_label` = gerbang ke `available` | ❌ |
| Jumlah kondisi | 3 (good, fair, damaged) | 5 (excellent…damaged) | ❌ |
| `damaged` tidak boleh `available` | aturan keras | **bisa** lewat `manual_correction`/override; tidak ada guard | ❌ |
| lost → ditemukan ≠ otomatis available | wajib pemeriksaan kondisi dulu | `resolve_found` → `available` langsung | ❌ |
| Matriks transisi | 11 baris (§4.3) | 13 aksi dengan guard berbeda | 🟡 |

### §5–§6 Navigasi & halaman utama

| Butir | Status | Catatan |
|---|---|---|
| Menu 3 grup (Koleksi/Layanan/Laporan) | ❌ | sekarang: 9 tab hub + Readiness di sidebar |
| Halaman utama tunggal Manajemen Eksemplar | ❌ | hub 9 tab |
| 4 kartu statistik **bisa diklik** untuk filter | 🟡 | kartu ada, tidak clickable; filter via chip terpisah |
| Filter: kode/judul/penulis/ISBN/status/kondisi/rak/**rentang tanggal registrasi** | 🟡 | 6 dari 8 ada; ISBN menyatu di `q`; rentang tanggal tidak ada |
| Tabel: multi-select + **cetak QR massal** + **export** | ❌ | tidak ada keduanya |
| Detail: identitas/fisik/**peminjaman (nama anggota)**/riwayat timeline | 🟡 | `active_borrowing` hanya id+status+tanggal, **tanpa nama anggota** |

### §7 Registrasi

| Butir | Status |
|---|---|
| Wajib: buku, jumlah, **rak**, **kondisi awal**, **tanggal perolehan**, **sumber perolehan** | ❌ — lokasi/tanggal/sumber saat ini opsional |
| Status hasil ditentukan kondisi awal | ❌ |
| Tidak ada halaman verifikasi label | ❌ (ada) |

### §8 Pencetakan QR

| Butir | Status |
|---|---|
| Dari daftar, multi-select, pratinjau, cetak | ❌ (halaman terpisah) |
| Pilihan ukuran stiker & tata letak, margin | ❌ (hanya 80×50 A4 fixed) |
| Riwayat cetak (siapa, kapan, jumlah, cetak ulang) | 🟡 (event `label_printed` ada, tanpa batch/printer terstruktur) |
| Cetak ulang = identitas sama, bukan unit baru | ✅ |
| ⛔ `pending_label`, tombol verifikasi, tahap mark-printed wajib, halaman kesiapan | ⛔ keempatnya ada dan harus dihapus |

### §9 Sirkulasi

| Butir | Status |
|---|---|
| Peminjaman: scan unit, keranjang, validasi atomik, idempoten | ✅ (`CopyCheckoutService`, `Idempotency-Key`) |
| Error per baris unit yang gagal | ❌ (hanya error pertama sebagai banner) |
| QR judul tidak bisa menggantikan QR eksemplar saat checkout | ✅ (`enforce_checkout`; flag default off → 🟡) |
| Pengembalian: kondisi **wajib** diperiksa | ✅ |
| Pengembalian rusak → **otomatis** buat kasus pemeliharaan | ❌ (`source='return'` tak pernah dipakai — F-2) |
| Foto opsional | ❌ (wajib di backend) |
| Petugas tidak keluar dari Sirkulasi untuk kasus | ❌ |
| Perpanjangan: **aturan sama** untuk anggota & petugas | ❌ (anggota: aktif & tidak telat; petugas: boleh `overdue`) |
| Perpanjangan simpan due lama & baru | ✅ (`extension_requests`) |
| Inbox satu untuk 3 jenis pengajuan | ✅ (`RequestInbox`) |

### §10 Pemeliharaan — **gap terbesar kedua**

| Butir | Status |
|---|---|
| Sumber: pengembalian rusak + temuan petugas | ❌ (hanya manual) |
| Alur: reported → **pending_approval** → approved/rejected → in_progress → completed / **pending_retirement** | ❌ (reported→assessed→in_progress→completed/unrepairable/cancelled) |
| Admin memutuskan (setujui/tolak/minta info) dengan aktor+waktu+alasan | ❌ |
| Perbaikan tidak bisa mulai sebelum approval | ❌ |
| Pengeluaran koleksi butuh approval Admin | ❌ (`copies.retire` dipegang book_manager; retire langsung) |
| Status kasus terpisah dari status unit | ✅ (sudah terpisah) |
| Unit menggantung saat cancel/complete-tanpa-retire | ⛔ bug harus hilang (F-1) |

### §11 Stock opname

| Butir | Status |
|---|---|
| Cakupan: **rack / all** saja | 🟡 (4 cakupan; category & custom dihapus) |
| Sistem membuat **daftar eksemplar yang seharusnya diperiksa** | ❌ (sesi scan-driven, tak ada expected list) |
| Hasil: found / not_found / damaged / **wrong_location** | 🟡 (ada found/not_found/skipped/damaged; wrong_location baru; `skipped` ⛔ dipertanyakan) |
| Unit `on_loan` dihitung "diketahui via transaksi", bukan fisik di rak | ❌ (saat ini bisa discan `found`) |
| `not_found` **tidak** otomatis = hilang (hapus auto-flag 2×) | ⛔ `flagMissingTwice()` ada → hapus |
| Kamera + USB + manual di sesi | ❌ (hanya teks — U-22) |
| Fokus otomatis & **hasil tidak terbawa ke scan berikutnya** | 🟡 (fokus ada; nilai select menempel — U-23) |
| Koreksi hasil sebelum sesi selesai | ✅ (`updateOrCreate`) |
| Pencarian/filter hasil + pagination | 🟡 |
| Lanjutkan sesi yang belum selesai | ✅ |
| **Pembatalan sesi dengan alasan** | ❌ |
| Ringkasan: seharusnya/ditemukan/rusak/salah lokasi/tidak ditemukan/**belum diperiksa** | 🟡 (5 dari 6; "belum diperiksa" butuh expected list) |
| Hasil opname masuk riwayat eksemplar | ❌ (event `inspected` tak pernah ditulis — U-38) |

### §12 Scanner terpadu

| Butir | Status |
|---|---|
| Komponen reusable di 6 lokasi | 🟡 (`CopyScanInput` di sirkulasi; `/copies/scan` & opname & maintenance & label punya implementasi sendiri) |
| Kamera + USB + manual | 🟡 (kamera tergantung `BarcodeDetector`; opname tanpa kamera) |
| Respons identik antar halaman, beda hanya aksi lanjutan | ❌ (3 bentuk respons berbeda) |

### §13 Android

| Butir | Status |
|---|---|
| Ketersediaan dari data eksemplar | ✅ (`copies_availability`) |
| Format "3 dari 5 tersedia · 2 dipinjam · 0 perawatan" | 🟡 (payload tak memuat `on_loan`) |
| **Satu rumus** di semua halaman | ❌ (2 rumus badge — M-4) |
| QR eksemplar/judul/anggota dibedakan tegas | ❌ (resolver menebak; mobile menangani `type=member` manual) |
| Anggota hanya mengajukan, tak mengubah inventaris | ✅ |
| Scan-QR & Riwayat mengarah ke **transaksi yang sama** | 🟡 (dua jalur dengan perilaku beda — M-5) |

### §14 Audit log

| Butir | Status |
|---|---|
| 17 jenis event blueprint | 🟡 (15 punya padanan; `maintenance_approved`/`rejected` & `qr_printed`/`qr_reprinted` baru; 8 event lama ⛔ mati) |
| Event memuat old/new **lokasi** | ❌ (kolom & penulisan tidak ada; `location_changed` mati) |
| Event dalam transaksi yang sama | ✅ |
| Riwayat terlihat dari detail + halaman Aktivitas | ✅ (tapi filter Aktivitas rusak — U-36) |

### §15 Hak akses

| Butir | Status |
|---|---|
| Role: Admin / Manajemen Buku / Kasir / (Petugas Opname) | 🟡 (ada admin, book_manager, kasir; **Petugas Opname belum ada**; member_manager & moderator di luar cakupan) |
| Retire = keputusan Admin | ❌ |
| Permission approval perbaikan | ❌ |
| Kasir hanya sirkulasi | 🟡 (kasir punya `copies.status.update` → bisa kirim unit ke maintenance dari detail) |
| Validasi backend, bukan cuma UI | ✅ |

### §16 Database

| Butir | Status |
|---|---|
| 8 tabel utama | ✅ (semua ada) |
| `book_copies` tanpa `label_status` | ⛔ (ada, dipakai 9 file) |
| Kondisi 3 nilai | ❌ (5 nilai) |
| `book_copy_events` + old/new `location_id` | ❌ |
| `copy_maintenance` struktur approval (20 kolom) | ❌ (struktur lama 20 kolom berbeda fungsi) |
| `inspection_sessions.scope_type` = rack/all + started_by/completed_by | 🟡 |
| `copy_inspections` + unique (sesi, eksemplar) | ✅ |
| `books.stock` = cache murni | 🟡 (observer sudah; 4 rumus tersisa) |

### §17 Aturan backend (15 butir)

✅ terpenuhi: #1 transisi terpusat, #2 transaction, #3 row lock, #4 cegah pinjam ganda, #5 cegah kembali ganda (`DOUBLE_RETURN`), #7 retired terminal, #8 `on_loan` terikat transaksi (sebagian — lihat ⚠️), #12 aktor+alasan, #13 validasi+pesan spesifik, #15 event dalam transaksi.

❌ belum: **#6** `damaged`≠`available` (tidak ada guard), **#9** perbaikan butuh approval, **#10** retire butuh approval, **#14** idempoten hanya checkout (check-in & transisi belum), **#8 sebagian** — koreksi manual Admin bisa membuat unit `available` padahal pinjaman aktif menggantung (F-13), persis yang blueprint larang di penutup §17.

### §18 Penghapusan UI lama

Blueprint §18.2 **mengadopsi temuan audit UI kami** (U-8, U-12, U-13, U-36, U-38, M-1, C-3, dst.) sebagai wajib perbaikan — seluruhnya sudah terpetakan di bab 5 dokumen ini.

### §19–§20 Tahapan & kriteria penerimaan

Dipetakan ke roadmap bab 12 dan matriks uji bab 14. Blueprint 10 tahap → kami menambahkan **Fase 0 (baseline & pengaman regresi)** karena kode lama belum punya jaring pengaman untuk perubahan enum kondisi.

---

## 4. Dampak Konkret Lima Keputusan Final

### K-1 — QR dicetak dari daftar eksemplar

**Yang berubah:**
- Halaman `/copies/labels` dihapus; tombol **Cetak QR** masuk ke halaman utama dengan multi-select.
- `label_status` **hilang** dari `book_copies` dan seluruh kode (9 file backend, 3 view).
- `pending_label` hilang; `verify_label` hilang; mark-printed hilang.
- Event baru: `qr_printed`, `qr_reprinted` (menggantikan `label_printed`, `label_reprinted`, `label_verified`).
- Pratinjau cetak mendapat pilihan ukuran/layout; event cetak menyimpan batch, petugas, jumlah, printer.

**Dampak ke alur existing:** F-01 (buku baru) memotong 3 langkah → registrasi langsung `available`. Halaman Kesiapan kehilangan alasan utama existensinya.

**Risiko:** staf terbiasa "unit belum berlabel = belum bisa dipinjam". Perlu komunikasi prosedur: fisik belum ditempel stiker tetap bisa terpinjam — mitigasi dengan kolom "QR tercetak: ya/tidak (read-only dari event)" di tabel agar staf tetap tahu mana yang belum ditempeli, **tanpa** menjadikannya gerbang.

### K-2 — Foto kerusakan opsional

**Yang berubah:**
- Hapus guard `EVIDENCE_PHOTO_REQUIRED` di `CopyStatusService`.
- `ReturnPanel.vue` tetap menyediakan unggah foto (maks 5), tidak memblokir submit.
- `CopyEvidenceController` dan penyimpanan `evidence/copies/` tetap dipakai (juga untuk pemeliharaan).

**Dampak:** check-in rusak tidak pernah 422 karena foto; kasus pemeliharaan otomatis tetap terbentuk (K-4 + §9.2) dengan foto "bila ada".

### K-3 — Opname per rak + seluruh koleksi

**Yang berubah:**
- `scope_type` → enum `rack|all`; `scope_category_id` dihapus; `custom` dihapus.
- Hasil baru `wrong_location` (ditemukan di rak salah; sistem menawarkan koreksi lokasi).
- **Hapus** `flagMissingTwice()` dan kolom `needs_investigation` — keputusan hilang = aksi petugas dengan alasan, bukan otomatis.
- Unit `on_loan` masuk expected list dengan kategori "diketahui via transaksi" (tidak wajib discan; kalau discan tidak dihitung `found` di rak).
- Sesi bisa **dibatalkan** dengan alasan (status `cancelled`).
- Kamera + USB + manual di layar sesi; hasil tidak terbawa ke scan berikutnya.

**Dampak ke Dashboard:** kartu "Eksemplar perlu tindakan" (`?attention=investigation`) kehilangan sumber data → diganti "hasil opname menunggu tindak lanjut" (unit `not_found` pada sesi terakhir yang masih open follow-up).

### K-4 — Perbaikan wajib persetujuan Admin

**Yang berubah (terbesar):**
- Status kasus baru: `reported → pending_approval → approved|rejected → in_progress → completed|pending_retirement → (retired)`.
- Permission baru `copies.maintenance.approve` (Admin saja).
- `copies.retire` **dipindahkan** dari book_manager ke Admin; book_manager/petugas hanya bisa **mengajukan** (`pending_retirement`).
- Kasus dibuat **otomatis** dari pengembalian rusak (`source='return'`) dan dari opname `damaged` (`source='inspection'`).
- Hapus status `assessed` (digabung ke konten `pending_approval`), `unrepairable` (diganti `pending_retirement`), `cancelled` (diganti `rejected`).

**Dampak ke UI:** halaman Pemeliharaan menjadi daftar penanganan kerusakan dengan 2 panel: tindakan petugas dan keputusan Admin. Tombol "Selesai Pemeliharaan" di detail eksemplar **dihapus** (U-13 tertutup).

### K-5 — `pending_label` bukan status operasional

**Yang berubah:**
- Registrasi: `condition ∈ {good, fair}` → `available`; `damaged` → `maintenance` (+ kasus pemeliharaan `reported` bila kondisi rusak saat terima barang — konsisten §10.1 sumber ke-2).
- `CopyStatusService::SIMPLE_ACTIONS` kehilangan `verify_label`; matriks transisi disederhanakan (bab 6).
- Guard `LABEL_NOT_APPLIED` hilang.

**Dampak data:** seluruh unit `pending_label` existing harus dievaluasi satu per satu (bukan mass-mapping) — lihat bab 13.

---

## 5. Disposisi Fitur (Pertahankan / Perbaiki / Sederhanakan / Gabung / Hapus / Bangun)

### 5.1 Backend — Service

| Komponen | Disposisi | Alasan & tindakan |
|---|---|---|
| `CopyCodeGenerator` | **Pertahankan** | sudah sesuai §3 |
| `CopyQrResolver` | **Perbaiki besar** | berhenti menebak: dispatch tegas berdasarkan bentuk kode (`PIP-EX-` → copy; QR JSON dengan `type` eksplisit; ISBN hanya di endpoint katalog). QR anggota dilarang masuk resolver eksemplar |
| `CopyStatusService` | **Perbaiki besar** | matriks baru §4.3, guard `damaged≠available`, `resolve_found` wajib kondisi→branch, hapus `verify_label`, guard koreksi-manual anti pinjaman menggantung |
| `CopyRegistrationService` | **Perbaiki** | field wajib, status awal dari kondisi, tulis event lokasi awal |
| `CopyHistoryWriter` | **Perbaiki** | tambah old/new `location_id`; jenis event baru |
| `CopyQueryService` | **Perbaiki** | filter ISBN terpisah + rentang tanggal; satu rumus `loanable` (good/fair) |
| `LabelService` | **Bangun ulang → `CopyPrintService`** | pratinjau multi-ukuran, catat batch cetak (tabel `copy_print_batches` atau metadata event — keputusan D-Q), tanpa label_status |
| `InspectionService` | **Bangun ulang** | expected list, 4 hasil, wrong_location, cancel sesi, tanpa auto-flag, event `inspected` per unit |
| `MaintenanceService` | **Bangun ulang** | alur approval K-4, sumber otomatis return/inspection, tanpa unit menggantung |
| `ReconciliationService` | **Sederhanakan → laporan** | UI reconcile dihapus; deteksi drift tetap sebagai endpoint laporan inventaris (keputusan D-Q2) |
| `LoanService` | **Perbaiki** | kondisi loanable good/fair; **unifikasi aturan perpanjangan**; idempotensi check-in; auto-create kasus saat rusak |
| `CopyCheckoutService` | **Pertahankan** + error per baris dalam respons |
| `CopyEvidenceController` | **Pertahankan** | foto tetap tersedia (opsional) |
| `BookCopyObserver` | **Pertahankan** | cache `books.stock` — nyalakan `stock_source=copies` permanen, hapus flag |
| `StaffNotifier` | **Perbaiki** | notifikasi: kasus menunggu approval (→Admin), keputusan approval (→pelapor), pengajuan retire (→Admin) |
| Command `copies:backfill/verify/sync-stock/reconcile` | **Pertahankan** untuk migrasi; `copies:reconcile-book-stock` jadi alat audit |
| Command `GenerateLabelSheet`, `ExportOpnameSheet` | **Perbaiki** | label sheet ikut format cetak baru; opname sheet ikut hasil baru |

### 5.2 API — Endpoint

| Endpoint | Disposisi |
|---|---|
| `GET/POST /copies`, `/copies/bulk`, `/{id}`, `PUT /{id}`, `/statistics`, `/lookup(/batch)`, `/{id}/history`, `/{id}/qr`, `/activity` | **Pertahankan** (lookup diperketat) |
| `POST /copies/{id}/condition`, `/report-lost`, `/resolve-found`, `/transition` | **Perbaiki** (matriks & guard baru; `transition` tanpa `verify_label`) |
| `POST /copies/{id}/override` | **Perbaiki** (guard anti pinjaman menggantung; tetap Admin) |
| `POST /copies/{id}/retire` | **Ubah → `POST /copies/{id}/retirement-request`** (mengajukan; Admin yang memutuskan) |
| `GET/POST /copies/labels*`, `/{id}/label/reprint` | **Hapus →** `POST /copies/print/preview`, `POST /copies/print`, `POST /copies/{id}/print/reprint` |
| `GET/POST /maintenance*`, `/{id}/complete` | **Bangun ulang**: `POST /maintenance` (lapor), `POST /maintenance/{id}/approve|reject|start|complete|request-retirement`, `GET /maintenance/pending-approvals` |
| `GET/POST /inspection-sessions*` | **Perbaiki**: scope rack/all, expected list (`GET .../expected`), hasil wrong_location, `POST .../cancel`, auto event |
| `GET /copies/reconciliation*` | **Pindah** ke grup laporan (`GET /reports/inventory-drift`) — tanpa aksi apply dari UI |
| `GET /copies/readiness` (jika ada) & flag config | **Hapus** |
| `POST /mobile/copies/eligibility` | **Perbaiki**: tambah `on_loan` count, kondisi unit, disiplin tipe QR |
| `GET /mobile/catalog/books/{id}` | **Perbaiki**: `copies_availability` + `on_loan` |
| `POST /mobile/borrowings/request` | **Perbaiki**: `copy_code` tetap opsional tapi respons menjelaskan unit dipilih staf |
| `POST /borrowings/{id}/checkin` | **Perbaiki**: foto opsional, idempotensi, auto kasus |

### 5.3 Database

| Objek | Disposisi |
|---|---|
| `book_copies.condition` | **Migrasi** 5→3: `excellent→good`, `poor→damaged` |
| `book_copies.circulation_status` | **Migrasi** `pending_label` per-kasus; enum 6→5 |
| `book_copies.label_status` | **Drop** (setelah print service jalan) |
| `book_copies.needs_investigation`, `investigation_opened_at` | **Drop** (diganti tindak lanjut opname) |
| `book_copies.replacement_price` | **Keputusan D-Q3** — kalkulator denda memakai `books.replacement_price`; kolom per-unit hanya informasi |
| `book_copies.last_inspected_at` | **Pertahankan** (berguna; blueprint tak melarang) |
| `book_copies.lost_reported_at`, `retired_at`, `retired_reason` | **Pertahankan** (kebutuhan §14/§10.5 "alasan & riwayat keputusan") |
| `book_copy_events` | **Tambah** `old_location_id`, `new_location_id`; **remap** event types |
| `copy_maintenance` | **Restukturisasi** ke 20 kolom blueprint (approval_status, approved_by/at/note, repair_status/notes, final_condition, dst.) |
| `inspection_sessions` | **Ubah**: `scope_type rack|all`, + `started_by/completed_by`, + status `cancelled`, hapus `scope_category_id` |
| `copy_inspections.result` | **Tambah** nilai `wrong_location`; **hapus** `skipped` (D-Q4) |
| `books.stock` | Tetap cache; **hapus** `config/copies.php` `stock_source` & `enforce_checkout` (menjadi perilaku tetap) |
| `request_retention_days`, `evidence_retention_days` | **Hapus atau implementasikan** purge (D-Q5) |

### 5.4 UI Web Staff

| Halaman/Komponen | Disposisi |
|---|---|
| Hub 9 tab (`CopySubNav`) | **Hapus** — diganti 1 halaman utama |
| `CopiesView.vue` | **Bangun ulang** jadi Manajemen Eksemplar (stat clickable, filter lengkap, multi-select, cetak QR, export, panel detail) |
| `CopyRegistrationView.vue` | **Perbaiki** (field wajib, status hasil kondisi) |
| `CopyLabelView.vue` | **Hapus** — tergabung |
| `CopyScanView.vue` | **Hapus** — scanner terpadu di halaman utama |
| `CopyDetailView.vue` | **Sederhanakan** — aksi mengikuti matriks baru; hapus 2 tombol koreksi (U-12), hapus "Selesai Pemeliharaan" (U-13) |
| `CopiesInspectionsView.vue` + `RunView` | **Bangun ulang** sebagai Stock Opname (2 cakupan, expected list, kamera, wrong_location, cancel) |
| `CopiesMaintenanceView.vue` | **Bangun ulang** sebagai daftar penanganan kerusakan + panel approval Admin |
| `CopiesReconcileView.vue` | **Hapus** — jadi laporan inventaris read-only |
| `CopiesReadinessView.vue` | **Hapus** |
| `CopiesActivityView.vue` | **Pertahankan + perbaiki filter** (U-36) — jadi menu LAPORAN |
| `CirculationView.vue` + panel | **Perbaiki** (return: foto opsional + auto kasus; renew: aturan sama; error per baris) |
| Sidebar | **Restukturisasi** 3 grup sesuai §5 |

### 5.5 Android

| Bagian | Disposisi |
|---|---|
| `CopyEligibilityResponse` + layar scan | **Perbaiki** (payload + on_loan + kondisi; pesan konsisten) |
| Badge ketersediaan BookDetail | **Perbaiki** (satu rumus: "X dari Y tersedia · Z dipinjam · W perawatan") |
| `QrScannerViewModel` | **Perbaiki** (dispatch QR tegas; fallback QR judul dihapus setelah semua unit berlabel) |
| Jalur request Riwayat vs Scan | **Satukan** (sama-sama kirim `copy_code` bila ada) |
| Sisanya (katalog, social, denda) | **Tidak disentuh** |

### 5.6 Hak akses

| Permission | Disposisi |
|---|---|
| `copies.view/create/update/history.view/qr.view/condition.update` | Pertahankan |
| `copies.status.update` | **Dipersempit** — hanya checkout/checkin/renew (kasir); kirim-maintenance pindah ke book_manager |
| `copies.label.print` | **Ubah nama → `copies.qr.print`** (fungsi sama, konteks baru) |
| `copies.retire` | **Pindah ke Admin** sebagai `copies.retire.approve`; book_manager dapat `copies.retire.request` |
| `copies.lost.report/resolve` | Pertahankan (resolve wajib kondisi) |
| `copies.inspection.*` | Pertahankan + role baru **Petugas Opname** (D-Q6) |
| `copies.maintenance.manage` | **Pecah**: `copies.maintenance.report` (book_manager/kasir), `copies.maintenance.work` (book_manager), `copies.maintenance.approve` (Admin) |
| `copies.reconcile(.apply)` | **Hapus** (jadi laporan read-only `reports.inventory.view`) |
| `copies.override` | Pertahankan (Admin) + guard baru |

---

## 6. Model Target: Status, Kondisi, Transisi

### 6.1 Status operasional (5)

`available` · `on_loan` · `maintenance` · `lost` · `retired` — `retired` terminal.

### 6.2 Kondisi (3)

`good` (baik) · `fair` (cukup) · `damaged` (rusak).
Loanable = `good` | `fair`. `requiresMaintenance` = `damaged` saja.

### 6.3 Matriks transisi target

| # | Dari | Aksi | Ke | Guard | Permission |
|---|---|---|---|---|---|
| T-01 | registrasi | kondisi good/fair | `available` | field wajib lengkap | `copies.create` |
| T-02 | registrasi | kondisi damaged | `maintenance` | + kasus `reported` otomatis | `copies.create` |
| T-03 | `available` | checkout | `on_loan` | kondisi ≠ damaged; transaksi dibuat atomik | `copies.status.update` |
| T-04 | `on_loan` | check-in baik/cukup | `available` | kondisi wajib; foto opsional | `copies.status.update` |
| T-05 | `on_loan` | check-in rusak | `maintenance` | kondisi wajib; **auto kasus** `reported`→`pending_approval` | `copies.status.update` |
| T-06 | `on_loan` | check-in hilang | `lost` | kondisi tercatat; denda penggantian | `copies.status.update` |
| T-07 | `available` | ditemukan rusak (temuan petugas) | `maintenance` | deskripsi ≥5; auto kasus | `copies.maintenance.report` |
| T-08 | `available` | laporkan hilang | `lost` | alasan ≥5 | `copies.lost.report` |
| T-09 | `lost` | ditemukan kembali | **pemeriksaan kondisi** | kondisi wajib: good/fair → `available`; damaged → `maintenance` + kasus | `copies.lost.resolve` |
| T-10 | `lost` | tidak dapat dipulihkan | `retired` | **approval Admin** | `copies.retire.approve` |
| T-11 | `maintenance` | perbaikan selesai, layak | `available` | kasus `in_progress` + `final_condition` ≠ damaged | `copies.maintenance.work` |
| T-12 | `maintenance` | tidak layak → pengajuan | tetap `maintenance` + kasus `pending_retirement` | rekomendasi + alasan | `copies.maintenance.work` |
| T-13 | kasus `pending_retirement` | Admin setujui | `retired` | alasan + notifikasi | `copies.retire.approve` |
| T-14 | apa pun (Admin) | koreksi manual | status lain | **baru: ditolak bila unit `on_loan` dengan transaksi aktif** — harus lewat check-in; alasan ≥10 + ketik kode | `copies.override` |
| — | `retired` | apa pun | ditolak | terminal | — |

**Guard global baru:** tidak ada jalur yang boleh menghasilkan `available` dari `condition = damaged` (T-11 memvalidasi `final_condition`).

### 6.4 Event log target (17 jenis, dipetakan)

| Blueprint | Implementasi saat ini | Aksi |
|---|---|---|
| `registered` | `registered` ✅ | pertahankan |
| `qr_printed` / `qr_reprinted` | `label_printed` / `label_reprinted` | **rename** + metadata batch/printer/jumlah |
| `loaned` / `returned` / `loan_extended` | ✅ | pertahankan |
| `condition_changed` | ✅ | pertahankan |
| `maintenance_opened` | ✅ | pertahankan |
| `maintenance_approved` / `maintenance_rejected` | — | **baru** |
| `maintenance_completed` | ✅ | pertahankan |
| `inspected` | ⛔ tak pernah ditulis | **wajib ditulis** per scan opname |
| `lost` | `marked_lost` | **rename** |
| `found` | ✅ | pertahankan |
| `retired` | ✅ | pertahankan |
| `location_changed` | ⛔ tak pernah ditulis | **wajib** saat `PUT /copies/{id}` ubah lokasi |
| `manual_correction` | ✅ | pertahankan + guard baru |
| — | `updated`, `borrow_requested`, `request_cancelled`, `return_requested`, `extension_requested`, `renewed`, `scan_mismatch`, `label_verified` | **hapus/dipetakan** (data lama tetap terbaca; enum lama dipertahankan sebagai nilai historis) |

---

## 7. Rancangan Database Target & Pemetaan Migrasi

### 7.1 Migrasi kondisi (data)

```
excellent → good      (naik 1 tingkat; tidak ada informasi yang hilang secara operasional)
good      → good
fair      → fair
poor      → damaged   (poor = "perlu penanganan" → masuk damaged)
damaged   → damaged
```

**Dampak yang harus dianalisis sebelum eksekusi:**
1. **Denda**: `FineCalculatorService` hanya memicu denda kerusakan bila `book_condition === 'damaged'` — kasir memilih `poor` saat ini **tidak** memicu denda. Setelah merger, `poor`→`damaged` **akan** memicu denda untuk kasus yang dulu luput. Ini perubahan kebijakan yang harus disadari (ke arah yang benar sesuai blueprint, tapi perlu komunikasi).
2. **Laporan historis**: agregasi per kondisi lama berubah; simpan nilai lama di metadata event migrasi.
3. **Loanable**: `excellent/good/fair` → `good/fair` — tidak ada unit yang kehilangan kemampuan dipinjam.

### 7.2 Migrasi status `pending_label` (per kasus, bukan massal)

| Kondisi data | Target | Alasan |
|---|---|---|
| `label_status = applied` | `available` (kondisi good/fair) / `maintenance` (damaged) | sudah terverifikasi fisik |
| `label_status = printed` | `available` / `maintenance` + event `qr_printed` (asumsi ditempel; diverifikasi opname pertama) | label tercetak berarti dalam proses penempelan |
| `label_status = pending` **dan** dibuat sebelum sistem label | `available` / `maintenance` | unit lama pra-modul |
| `label_status = pending` **dan** dibuat setelah modul label aktif | evaluasi manual: `available`/`maintenance` bila fisik ada; `retired` bila unit fiktif | blueprint melarang mass-mapping |

Setiap baris migrasi menulis event `manual_correction` (atau event khusus `migrated`) dengan `metadata.source_status`.

### 7.3 Restukturisasi `copy_maintenance`

Pemetaan kolom lama → baru:

| Lama | Baru (blueprint §16.4) |
|---|---|
| `book_copy_id`, `created_by` | `book_copy_id`, `reported_by` (+ `reported_at` = `created_at`) |
| `description` | `damage_description` |
| `severity` | `severity` ✅ |
| `photo_before` (+ foto evidence) | `evidence_photos` (JSON array) |
| `action` (rencana) | `recommended_action` |
| — | `approval_status` (`pending_approval` default) |
| — | `approved_by`, `approved_at`, `approval_note` |
| `status` (reported/assessed/in_progress/…) | `repair_status` (`pending_approval/approved/rejected/in_progress/completed/pending_retirement`) |
| `actual_cost`, `vendor`, `pic_user_id` | masuk `repair_notes` metadata / kolom opsional (D-Q7) |
| `photo_after` | masuk `evidence_photos` (tanda akhir) |
| — | `final_condition`, `completed_by`, `completed_at` |
| `source`, `inspection_id`, `borrowing_id` | **pertahankan** (jejak sumber) |

Migrasi status lama→baru: `reported|assessed → pending_approval`; `in_progress → in_progress` (dianggap sudah disetujui — beri `approved_by = actor terakhir` + catatan migrasi); `completed → completed`; `unrepairable → pending_retirement` **dan** unit tetap `maintenance` sampai Admin memutuskan (menutup bug F-1); `cancelled → rejected`.

### 7.4 `inspection_sessions` & `copy_inspections`

- `scope_type`: `all|category|location|custom` → `all|rack` (`location→rack`; sesi `category|custom` lama **dibaca-saja** sebagai data historis, tak bisa dilanjutkan).
- Tambah `started_by`, `completed_by`; status + `cancelled`.
- `copy_inspections.result`: + `wrong_location`; nilai `skipped` → dipetakan `found` dengan notes (D-Q4) atau dipertahankan historis.
- Unique `(inspection_session_id, book_copy_id)` ✅ sudah ada.

### 7.5 `book_copy_events`

- + `old_location_id`, `new_location_id` (nullable FK).
- Enum event: tambah nilai baru, pertahankan nilai lama sebagai historis (jangan repurpose).
- Backfill: `location_changed` untuk unit yang lokasinya berubah (dari `metadata.changed` pada event `updated` lama bila ada).

### 7.6 Urutan migrasi (aman)

```
1. Tambah kolom baru (nullable)           → tidak merusak apa pun
2. Deploy kode yang menulis kolom baru    → dual-write
3. Backfill data (dry-run → eksekusi)     → laporan sebelum/sesudah
4. Deploy kode yang membaca kolom baru    → feature flag per modul
5. Hapus kolom/endpoint lama              → setelah regresi + Android pindah
```

---

## 8. Rancangan API Target (ringkas)

### 8.1 Perubahan kontrak yang menyentuh Android

| Endpoint | Perubahan | Versi |
|---|---|---|
| `GET /mobile/catalog/books/{id}` | `copies_availability` + `on_loan` + `by_condition` | additive — aman |
| `POST /mobile/copies/eligibility` | + `condition`, `on_loan_count`, penolakan QR ambigu dengan kode `QR_TYPE_AMBIGUOUS` | additive |
| `POST /mobile/borrowings/request` | perilaku `copy_code` dijelaskan di respons (`assigned_note`) | additive |
| `POST /borrowings/{id}/checkin` | foto tidak lagi 422; + `maintenance_case_id` di respons | **breaking-positive** |

### 8.2 Endpoint baru

```
POST   /copies/print/preview        {copy_ids[], layout, size} → label payloads
POST   /copies/print                {copy_ids[], layout, size, printer?} → batch + events
POST   /copies/{id}/print/reprint   {reason}
POST   /copies/{id}/retirement-request  {reason}              (book_manager)
POST   /maintenance/{id}/approve|reject {note}                 (Admin)
POST   /maintenance/{id}/request-retirement {reason}          (book_manager)
POST   /maintenance/{id}/start|complete {…}                    (setelah approved)
GET    /maintenance/pending-approvals                                (Admin)
GET    /inspection-sessions/{id}/expected    ?page=                  (daftar wajib periksa)
POST   /inspection-sessions/{id}/cancel      {reason}
GET    /reports/inventory-drift              (read-only, tanpa apply)
```

### 8.3 Endpoint dihapus (setelah fase penuh)

```
GET/POST /copies/labels, /copies/labels/preview, /copies/labels/mark-printed
POST /copies/{id}/label/reprint        → diganti print/reprint
POST /copies/{id}/transition (verify_label)  → aksi dihapus dari daftar
GET  /copies/reconciliation, /summary, /apply → dipindah/dihapus
POST /copies/{id}/retire               → diganti retirement-request + approve
PUT  /maintenance/{id} (action=assess) → diganti alur approval
```

---

## 9. Rancangan UI Web Target

### 9.1 Sidebar baru

```
KOLEKSI   Manajemen Buku · Manajemen Eksemplar · Rak & Lokasi
LAYANAN   Sirkulasi · Manajemen Member · Manajemen Denda
LAPORAN   Aktivitas Eksemplar · Laporan Stock Opname
```

(Kategori Buku tetap ada sebagai bagian Manajemen Buku, bukan menu terpisah — D-Q8.)

### 9.2 Halaman Manajemen Eksemplar (satu halaman, 5 zona)

| Zona | Isi |
|---|---|
| Header | Judul + deskripsi + **Registrasi Eksemplar** (modal/route) + **Scan QR** (panel scanner inline) |
| Statistik | 4 kartu **clickable**: Total · Tersedia · Dipinjam · Perlu Perhatian (maintenance+lost) — klik = set filter tabel |
| Filter | pencarian (kode/judul/penulis/**ISBN terpisah**) + status + kondisi + rak + **rentang tanggal registrasi** |
| Tabel | checkbox multi-select · identitas · buku (cover+judul) · lokasi · kondisi · status · **QR tercetak (ya/tidak, dari event)** · aksi; sort; pagination; **Cetak QR (n)** · **Export** |
| Detail | panel samping atau route `/copies/:id`: A identitas+QR · B informasi fisik · C peminjaman (**nama anggota**, tanggal, jatuh tempo, status) · D **timeline riwayat** (event berlabel Indonesia, aktor, waktu, alasan) |

Aksi pada detail mengikuti matriks §6.3 — satu tombol per aksi yang tersedia, tanpa duplikasi koreksi.

### 9.3 Alur yang berubah di UI

- **Registrasi**: semua field wajib kecuali harga & catatan; hasil = daftar unit + status masing-masing + tombol "Cetak QR sekarang".
- **Cetak QR**: modal pratinjau dengan pilihan ukuran (80×50, 50×30 — D-Q9) & kolom per lembar; satu tombol "Cetak & catat".
- **Sirkulasi**: mode Pengembalian — foto tetap tersedia tapi tanpa validasi wajib; setelah check-in rusak muncul banner "Kasus pemeliharaan #M-0012 dibuat, menunggu persetujuan Admin"; mode Perpanjangan memakai aturan yang sama dengan mobile.
- **Pemeliharaan**: tabel kasus dengan kolom status baru; Admin melihat tombol Setujui/Tolak/Minta info; petugas melihat status menunggu.
- **Stock Opname**: wizard 2 cakupan; layar jalankan dengan **kamera + USB + manual**, expected list dengan progress "128/350", hasil 4 jenis, koreksi hasil, tombol Akhiri & **Batalkan (alasan)**.
- **Laporan**: Aktivitas (filter diperbaiki ke nilai event nyata) + Laporan Opname (daftar sesi + ringkasan 6 angka + daftar tindak lanjut `not_found`).

---

## 10. Rancangan Android Target

1. **Payload ketersediaan** (satu rumus, semua halaman): `available`, `on_loan`, `maintenance`, `total_aktif` (non-retired) → BookDetail menampilkan "3 dari 5 eksemplar tersedia · 2 sedang dipinjam · 0 dalam perawatan".
2. **Disiplin QR**: QR eksemplar ber-`type:copy`, QR judul `type:book`, QR anggota `type:member`. Mobile **tidak lagi** menebak; kode tanpa tipe yang dikenal → error `QR_TYPE_AMBIGUOUS` dengan pesan ramah.
3. **Jalur pengajuan tunggal**: scan dan tombol Riwayat memakai fungsi repository yang sama (`requestBorrow(bookId, copyCode?)`), sehingga hasil & pesan identik.
4. **Riwayat**: tetap menampilkan `copy_code`; tambah status pengembalian & tombol kontekstual.
5. **Tidak ada** akses tulis inventaris — tetap.

Urutan Android: ikut kontrak additive dulu (fase 8), endpoint lama dimatikan belakangan (fase 10).

---

## 11. Hak Akses Target

| Role | copies.* yang dipegang |
|---|---|
| **Admin** | semua + `copies.maintenance.approve` + `copies.retire.approve` + `copies.override` |
| **Manajemen Buku** | view, create, update, condition.update, qr.print, qr.view, history, lost.report/resolve, maintenance.report/work, retire.**request**, location.manage, inspection.view/run |
| **Kasir** | view, qr.view, history, condition.update, **status.update** (checkout/checkin/renew saja), lost.report, maintenance.**report** |
| **Petugas Opname** (baru, D-Q6) | view, qr.view, history, inspection.view/run, maintenance.report |
| **Member Manager / Moderator** | tidak berubah (di luar cakupan eksemplar) |

Semua dicek di middleware route **dan** di service (dua lapis, sesuai §15 blueprint).

---

## 12. Roadmap Implementasi Bertahap

Setiap fase: **cakupan → file → kriteria lulus → rollback**. Tidak ada fase yang mengubah data produksi sebelum Fase 3.

### Fase 0 — Baseline & jaring pengaman (1–2 hari)

| | |
|---|---|
| Cakupan | Jalankan seluruh 20 test copy existing; perbaiki test yang merah; tambahkan test karakterisasi untuk perilaku yang akan berubah (kondisi 5 nilai, pending_label, foto wajib, flagMissingTwice) agar migrasi terdeteksi |
| File | `tests/Feature/Copy*.php`, `tests/Unit/*` |
| Kriteria | Suite hijau penuh; snapshot jumlah data per status/kondisi tercatat |
| Rollback | — (tanpa perubahan produksi) |

### Fase 1 — Fondasi domain (3–5 hari)

| | |
|---|---|
| Cakupan | Enum kondisi 3 nilai + alias baca; matriks transisi baru (T-01..T-14); guard `damaged≠available`; `resolve_found` wajib kondisi + branch; hapus `verify_label` dari daftar aksi; guard koreksi-manual anti pinjaman menggantung; foto opsional (hapus `EVIDENCE_PHOTO_REQUIRED`); unifikasi aturan perpanjangan; idempotensi check-in; event lokasi |
| File | `CopyStatusService`, `CopyCondition`, `LoanService`, `CopyHistoryWriter`, `CopyEventType`, `BookCopyController`, `TransitionCopyRequest`, `Mobile/BorrowingController` |
| Kriteria | Test matriks baru hijau; test lama yang memverifikasi perilaku lama dipensiunkan dengan catatan |
| Rollback | Feature flag `copies_domain_v2` (default off) — service baru vs lama |

### Fase 2 — Migrasi database (2–3 hari)

| | |
|---|---|
| Cakupan | Migrasi §7: kolom baru nullable, dual-write, backfill kondisi & status & maintenance & opname, event lokasi backfill |
| File | `database/migrations/*`, command `copies:migrate-blueprint` (baru, dengan `--dry-run`) |
| Kriteria | Dry-run report: 0 baris tanpa target; jumlah sebelum=sesudah; test schema hijau |
| Rollback | Migrasi down + restore snapshot; data lama dipertahankan di metadata event |

### Fase 3 — Manajemen Eksemplar (halaman utama) (5–7 hari)

| | |
|---|---|
| Cakupan | Halaman tunggal §9.2: stat clickable, filter lengkap, multi-select, **Cetak QR** (service print baru), export CSV, panel detail + nama anggota + timeline; registrasi field wajib + status kondisi |
| File | `CopiesView.vue` (tulis ulang), `CopyRegistrationView.vue`, `CopyPrintService` (baru), `CopyPrintController`, `copyService.ts`, hapus `CopyLabelView` |
| Kriteria | Kriteria penerimaan blueprint §20.A & §20.B lulus; label lama masih berfungsi bila flag on |
| Rollback | Route lama `/copies/labels` tetap terdaftar sampai fase 10 |

### Fase 4 — Sirkulasi (3–4 hari)

| | |
|---|---|
| Cakupan | Check-in: foto opsional, **auto kasus pemeliharaan** (butuh Fase 5 service), error per baris checkout, idempotensi check-in, perpanjangan aturan tunggal |
| File | `ReturnPanel.vue`, `CirculationView.vue`, `LoanService`, `CopyCheckoutService`, `borrowingService.ts` |
| Kriteria | §20.C lulus |
| Rollback | Flag per endpoint |

### Fase 5 — Pemeliharaan + approval Admin (4–5 hari)

| | |
|---|---|
| Cakupan | Service approval (approve/reject/request-retirement), status kasus baru, notifikasi StaffNotifier, halaman daftar kerusakan + panel Admin, retire jadi pengajuan |
| File | `MaintenanceService` (tulis ulang), `CopyMaintenanceController`, `CopiesMaintenanceView.vue`, `CopyDetailView.vue`, `RolePermissionSeeder`, `StaffNotifier` |
| Kriteria | §20.D lulus; book_manager tidak bisa retire langsung (test negatif) |
| Rollback | Endpoint lama `/maintenance` dipertahankan di belakang flag |

### Fase 6 — Stock Opname (5–6 hari)

| | |
|---|---|
| Cakupan | Expected list, scope rack/all, hasil wrong_location, cancel sesi, event `inspected`, hapus `flagMissingTwice` & `needs_investigation`, kamera di layar sesi, hasil tidak terbawa, ringkasan 6 angka, laporan opname |
| File | `InspectionService` (tulis ulang), `CopyInspectionController`, `CopyInspectionRunView.vue`, `CopiesInspectionsView.vue`, view Laporan baru |
| Kriteria | §20.E lulus |
| Rollback | Scope lama tetap terbaca (read-only historis) |

### Fase 7 — Scanner terpadu (2–3 hari)

| | |
|---|---|
| Cakupan | Satu komponen `CopyScanner` (kamera+USB+manual) dengan satu bentuk hasil; dipakai di Manajemen Eksemplar, Sirkulasi, Opname, Pemeliharaan; resolver diperketat |
| File | `CopyScanner.vue` (baru), hapus `CopyScanInput/InlineCopyScanner/CopyCameraScanner` terduplikasi, `CopyQrResolver` |
| Kriteria | Satu QR → identitas sama di semua halaman (test UI + API) |
| Rollback | Komponen lama masih ada sampai fase 10 |

### Fase 8 — Android (3–4 hari)

| | |
|---|---|
| Cakupan | Payload ketersediaan baru, satu rumus badge, dispatch QR tegas, satukan jalur pengajuan, pesan error baru |
| File | `ApiService.kt`, `CopyEligibilityResponse.kt`, `QrScannerViewModel.kt`, `BookDetailScreen.kt`, `HistoryScreen.kt` |
| Kriteria | §20.G lulus; build lama tetap jalan (kontrak additive) |
| Rollback | Backend melayani payload lama + baru selama 1 rilis |

### Fase 9 — Konsolidasi laporan & pembersihan UI (2–3 hari)

| | |
|---|---|
| Cakupan | Sidebar 3 grup, halaman Aktivitas (filter diperbaiki), Laporan Opname, hapus Reconcile/Readiness/Scan/Labels dari UI, hapus dual nav (U-1) |
| File | `TheSidebar.vue`, `CopiesActivityView.vue`, router, hapus 4 view |
| Kriteria | Tidak ada rute mati; semua deep-link lama dialihkan |
| Rollback | — |

### Fase 10 — Pemanggasan backend & regresi final (2–3 hari)

| | |
|---|---|
| Cakupan | Hapus endpoint lama (§8.3), hapus `label_status`/`needs_investigation` kolom, hapus config flag, hapus event mati dari enum tampilan, jalankan seluruh regresi + kriteria §20.A–G |
| File | migrasi drop, routes, controller lama |
| Kriteria | Seluruh §20 hijau; Android produksi memakai kontrak baru |
| Rollback | Tag rilis sebelum drop; kolom dapat dikembalikan dari backup |

**Total estimasi: 30–40 hari kerja efektif** (asumsi 1 dev fullstack; bisa dipotong paralel UI/Android).

---

## 13. Strategi Migrasi Data (rincian eksekusi)

### 13.1 Audit query pra-migrasi (wajib dijalankan & dilaporkan)

```sql
-- 1. Populasi per status & kondisi (baseline)
SELECT circulation_status, condition, label_status, COUNT(*) FROM book_copies
GROUP BY 1,2,3;

-- 2. Unit pending_label yang punya pinjaman aktif (tidak boleh ada, tapi harus dibuktikan)
SELECT bc.* FROM book_copies bc JOIN borrowings b ON b.book_copy_id = bc.id
WHERE bc.circulation_status = 'pending_label'
  AND b.status IN ('active','overdue','waiting_return');

-- 3. Unit available + damaged (melanggar aturan blueprint — akan dipertahankan? diperbaiki?)
SELECT * FROM book_copies WHERE circulation_status='available' AND condition='damaged';

-- 4. Unit on_loan tanpa transaksi aktif (menggantung)
SELECT bc.* FROM book_copies bc
LEFT JOIN borrowings b ON b.book_copy_id = bc.id AND b.status IN ('active','overdue','waiting_return')
WHERE bc.circulation_status='on_loan' AND b.id IS NULL;

-- 5. Kasus pemeliharaan open yang akan dimigrasi
SELECT status, COUNT(*) FROM copy_maintenance GROUP BY 1;

-- 6. Sesi opname non-rack yang akan jadi historis
SELECT scope_type, status, COUNT(*) FROM inspection_sessions GROUP BY 1,2;

-- 7. Drift stok saat ini (baseline rekonsiliasi)
-- (pakai query ReconciliationService::drift)
```

### 13.2 Prosedur

1. **Snapshot** database + tag rilis.
2. **Dry-run** command migrasi baru → laporan CSV: setiap baris `book_copies` dengan `old_status/condition → new_status/condition` + alasan.
3. Review laporan bersama pemilik (khususnya daftar #3 dan kasus `pending_label` kelompok 4).
4. Eksekusi dalam transaksi per-chunk (1.000 baris) + tulis event `manual_correction` ber-metadata `{migration: 'blueprint-v1', from: …, to: …}`.
5. Jalankan `copies:sync-stock` (rekalkulasi absolut) + `copies:verify`.
6. Bandingkan angka baseline vs akhir; selisih harus nol kecuali yang tercatat di laporan keputusan.
7. Simpan laporan sebagai artefak audit.

### 13.3 Aturan penghapusan (blueprint §19.2)

Kolom/endpoint lama hanya dihapus setelah: data termigrasi ✔, endpoint pengganti lulus ✔, UI baru terintegrasi ✔, Android memakai kontrak baru ✔, riwayat lama terbaca ✔, regresi lulus ✔ — dan **riwayat lama tidak pernah ditimpa** (nilai enum lama dipertahankan sebagai historis).

---

## 14. Strategi Pengujian Regresi

### 14.1 Suite existing (20 file) — status per fase

| Test file | Dampak fase | Tindakan |
|---|---|---|
| `CopyStatusServiceTest` | F1 | tulis ulang matriks baru |
| `CopyRegistrationServiceTest` | F1, F3 | field wajib + status kondisi |
| `CopyCirculationTest`, `CopyConcurrencyTest` | F1, F4 | kondisi loanable baru; tetap hijau |
| `CopyLabelApiTest` | F3 | diganti `CopyPrintApiTest` |
| `CopyMaintenanceApiTest` | F5 | tulis ulang alur approval |
| `CopyInspectionApiTest` | F6 | scope baru, wrong_location, cancel |
| `CopyReconciliationTest` | F9 | jadi laporan read-only |
| `CopyOverrideTest` | F1 | guard pinjaman menggantung |
| `CopyQrResolverTest` | F7 | dispatch tegas |
| `CopyFeatureFlagsTest`, `CopySchemaTest`, `CopyE2EWorkflowTest`, `CopyNegativeCaseTest`, `CopyEvidenceUploadTest`, `CopyVerificationCommandTest`, `CopyToolingCommandTest`, `CopyQueryServiceTest`, `CopyCodeGeneratorTest`, `BookCopyApiTest` | menyertai | adaptasi |

### 14.2 Matriks uji penerimaan (dari blueprint §20)

Setiap butir §20.A–G dipetakan ke test otomatis + skenario manual:

| Kriteria | Otomatis | Manual |
|---|---|---|
| A. Identitas (kode unik, QR tepat, reprint sama, batch terpisah) | `CopyCodeGeneratorTest`, `CopyPrintApiTest` baru | scan stiker fisik |
| B. Manajemen (filter, detail, konsistensi status-kondisi, aksi sesuai izin) | `BookCopyApiTest`, test guard baru | cek 4 role |
| C. Sirkulasi (anti dobel, cocok transaksi, kondisi wajib, foto opsional, auto kasus, tanpa menggantung) | `CopyCirculationTest` + test baru | uji klik-ganda & jaringan putus |
| D. Pemeliharaan (approval gate, penolakan tercatat, kondisi akhir, tidak-layak tak otomatis available, retire via Admin) | `CopyMaintenanceApiTest` baru | uji 3 pilihan Admin |
| E. Opname (rack & all, kamera, koreksi hasil, event riwayat, not_found ≠ hilang) | `CopyInspectionApiTest` baru | uji perangkat USB & kamera |
| F. Audit & akses (event lengkap, aktor+waktu, izin backend, alasan koreksi) | test event + test permission negatif | review log |
| G. Android (sumber eksemplar, QR dibedakan, anggota hanya mengajukan) | kontrak API test | uji perangkat |

### 14.3 Skenario regresi lintas fitur yang mudah rusak (wajib diuji)

1. Denda keterlambatan & kerusakan & kehilangan tetap benar setelah kondisi 5→3.
2. Pembayaran denda Xendit + webhook tidak tersentuh.
3. Notifikasi anggota (denda, status pinjaman) tetap jalan.
4. Social Reading / katalog tidak terpengaruh perubahan `books.stock`.
5. Laporan & dashboard tidak error akibat hilangnya `needs_investigation`.
6. Login/permission kasir lama tidak membuka aksi baru yang tidak seharusnya.

---

## 15. Register Risiko

| # | Risiko | Dampak | Likelihood | Mitigasi |
|---|---|---|---|---|
| R-1 | Migrasi `pending_label` memasangkan unit fiktif jadi `available` | stok fiktif terpinjam | sedang | evaluasi per kasus + opname verifikasi; kelompok 4 §7.2 butuh keputusan |
| R-2 | Merger `poor→damaged` mengubah perilaku denda (kasus yang dulu luput kini kena) | kekecewaan anggota | tinggi | komunikasi kebijakan; opsi grandfathering via setting (D-Q1) |
| R-3 | Android lama di perangkat pengguna saat endpoint berubah | fitur mobile rusak | sedang | kontrak additive, dual payload 1 rilis, matikan lama di fase 10 |
| R-4 | `label_status` dipakai 9 file backend + 3 view — penghapusan menyebar | regresi luas | tinggi | hapus paling akhir (fase 10), dual-write sebelumnya |
| R-5 | Dual source stok saat transisi (flag legacy vs copies) | angka tidak konsisten sementara | tinggi | nyalakan `copies` permanen di fase 1 + sync-stock harian |
| R-6 | Expected list opname berat untuk koleksi besar (ratusan ribu) | sesi lambat | sedang | paginate + index `(location_id, circulation_status)`; chunk |
| R-7 | Guard koreksi-manual baru memblokir alur admin yang selama ini dipakai | keluhan staf | rendah | pesan menjelaskan "selesaikan transaksi dulu"; jalur darurat tetap ada lewat penyelesaian transaksi |
| R-8 | Role Petugas Opname baru mengubah matriks izin existing | akses tak sengaja terbuka/tertutup | sedang | seeder + test permission negatif per role |
| R-9 | Dua jalur perpanjangan disatukan menimpa kebijakan "boleh telat" | kebijakan berubah diam-diam | tinggi | **keputusan eksplisit** (D-Q10) sebelum Fase 1 |
| R-10 | Ruang lingkup melebar (scope creep) saat eksekusi | delay | tinggi | blueprint = sumber kebenaran; perubahan baru lewat amendemen dokumen |

---

## 16. Dependensi & Urutan Kritis

```
F0 ──▶ F1 (domain) ──▶ F2 (DB) ──▶ F3 (Manajemen Eksemplar) ──▶ F9 ──▶ F10
                        │                │
                        ├──▶ F5 (approval) ──▶ F4 (sirkulasi auto-kasus)
                        ├──▶ F6 (opname)
                        └──▶ F7 (scanner) ──▶ F3/F6 memakainya
F8 (Android) ── butuh F2 selesai (payload) dan bisa paralel dengan F3–F7
```

- **Kritis:** F1→F2→F3. F4 bergantung F5 (auto kasus) — bisa dibalik dengan stub kasus manual sementara.
- **Eksternal:** keputusan D-Q1…Q10 (bab 17) harus sebelum fase terkait.
- **Tidak disentuh:** modul denda (kecuali kondisi), keanggotaan, komunitas/social, banner, media.

---

## 17. Keputusan Terbuka yang Perlu Persetujuan Anda

| # | Pertanyaan | Rekomendasi saya | Menyangkut fase |
|---|---|---|---|
| D-Q1 | `poor`→`damaged` membuat kasus lama yang tak kena denda jadi kena. Terapkan langsung atau grandfathering? | Terapkan langsung (satu aturan, sederhana) | F1–F2 |
| D-Q2 | Deteksi drift stok: pertahankan sebagai **laporan read-only** atau hapus total? | Pertahankan sebagai laporan (butuh audit §2.1 butir 1) | F9 |
| D-Q3 | Kolom `book_copies.replacement_price`: pertahankan (informasi per unit) atau hapus (cukup di `books`)? | Pertahankan, tidak dipakai kalkulator | F2 |
| D-Q4 | Hasil opname `skipped`: hapus atau pertahankan? | Hapus (cukup tidak discan = "belum diperiksa") | F6 |
| D-Q5 | `evidence_retention_days` & `request_retention_days`: implementasikan purge atau hapus config? | Implementasikan purge sederhana (sudah ada `PurgeCopyEvidence`) | F10 |
| D-Q6 | Role **Petugas Opname** dibuat sebagai role baru? | Ya, opsional — buat permission-nya, role bisa menyusul | F5/F6 |
| D-Q7 | Biaya/vendor/PIC pemeliharaan: kolom tersendiri atau metadata? | Kolom tersendiri (laporan biaya perbaikan berguna) | F5 |
| D-Q8 | Menu "Kategori Buku" tetap terpisah atau masuk Manajemen Buku? | Masuk Manajemen Buku (sesuai semangat §5) | F9 |
| D-Q9 | Ukuran stiker cetak yang didukung? | 80×50 (existing) + 50×30; lainnya menyusul | F3 |
| D-Q10 | Perpanjangan saat **terlambat**: boleh atau tidak (satu aturan untuk semua)? | Tidak boleh (konservatif, sama seperti mobile sekarang) | F1 |
| D-Q11 | Export daftar eksemplar: format? | CSV (cepat, tanpa dependensi) | F3 |
| D-Q12 | Kolom "QR tercetak ya/tidak" di tabel: dari event terakhir — cukup? | Ya; status detail = tanggal cetak terakhir + jumlah | F3 |

---

## 18. Ringkasan Temuan (satu halaman untuk persetujuan)

1. **Fondasi sudah benar** (identitas, transaksi, event, test) — revisi = penataan, bukan bangun ulang total.
2. **Lima keputusan final** menuntut perubahan besar pada: registrasi (status otomatis), pencetakan (dari daftar), pengembalian (foto opsional + auto kasus), pemeliharaan (approval Admin), opname (2 cakupan + expected list + tanpa auto-hilang).
3. **Harus dihapus**: `pending_label` & verifikasi label, `label_status`, halaman Label/Scan/Readiness/Reconcile, auto-flag "hilang 2×", dual rumus stok, dual tombol koreksi, dual aturan perpanjangan, resolver QR yang menebak.
4. **Harus dibangun**: alur approval perbaikan (5 status kasus baru), pengajuan retire, expected list opname, hasil `wrong_location`, pembatalan sesi, event lokasi & `inspected`, cetak QR massal + riwayat cetak, export, role Petugas Opname.
5. **Risiko terbesar**: migrasi `pending_label` (R-1), perubahan perilaku denda (R-2), timing Android (R-3), sebaran `label_status` (R-4).
6. **Urutan aman**: 10 fase dengan dual-write dan penghapusan di akhir; data lama tidak pernah ditimpa tanpa jejak event.
7. **Menunggu persetujuan**: 12 keputusan terbuka (D-Q1…Q12) + keseluruhan roadmap sebelum satu baris kode diubah.

---

## 19. Log Eksekusi

### Fase 0 — Baseline & jaring pengaman ✅ SELESAI

| Hasil | Detail |
|---|---|
| Suite baseline | Awalnya **122 gagal** — penyebab: syntax error di `RolePermissionSeeder.php` (karakter liar `x` baris 206). Diperbaiki → hijau |
| Suite akhir Fase 0 | 216 passed, 0 failed (termasuk 12 test karakterisasi baru) |
| Snapshot data | `backend-laravel/phase0_baseline.sql.txt` — 67 eksemplar (semua `good`), 15 judul, 0 anomali, 0 drift |
| Test karakterisasi | `tests/Feature/CopyBlueprintCharacterizationTest.php` — 12 perilaku lama terkunci dengan anotasi `[BLUEPRINT:...]` |

### Fase 1 — Fondasi domain ✅ SELESAI

| Perubahan | File | Flag |
|---|---|---|
| Flag `blueprint_v2` (default **false**) | `config/copies.php` | — |
| Kondisi 3 nilai: `toBlueprint()`, `loanableValues()`, `acceptableValues()`, `blueprintValues()` | `app/Enums/CopyCondition.php` | ya |
| Matriks baru: `verify_label` dihapus, `resolve_found` wajib kondisi + bercabang, guard `CONDITION_STATUS_CONFLICT` (damaged≠available untuk semua jalur ke available), guard `ACTIVE_BORROWING_BLOCK` (koreksi manual vs transaksi aktif), foto opsional | `CopyStatusService.php` | ya |
| Registrasi: field wajib (lokasi/tanggal/sumber) + status awal dari kondisi (good/fair→available, damaged→maintenance) + normalisasi nilai lama | `CopyRegistrationService.php`, `StoreCopyRequest.php` | ya |
| Perpanjangan ditolak saat overdue (D-Q10) | `LoanService.php` | ya |
| Loanable = good/fair di semua titik | `LoanService`, `CopyQueryService`, `CopyCondition` | ya |
| Validasi input kondisi dibatasi 3 nilai di 5 titik | `BorrowingController`, `BookCopyController`, `CopyInspectionController`, `CopyMaintenanceController`, `TransitionCopyRequest`, `ChangeCopyConditionRequest` | ya |
| Event `location_changed` + kolom `old/new_location_id` | `BookCopyController`, `CopyHistoryWriter`, `BookCopyEvent`, migrasi `2026_12_02_000001` | ya (butuh kolom) |
| Enum event baru: `qr_printed`, `qr_reprinted`, `maintenance_approved`, `maintenance_rejected` | `CopyEventType.php` | — (aditif) |
| Test perilaku baru | `tests/Feature/CopyBlueprintV2DomainTest.php` — **20/20 hijau** | flag on |
| Test perilaku lama | seluruh suite **238 passed, 0 failed** | flag off |

**Status produksi:** migrasi baru masih *Pending* (belum dijalankan) — produksi 100% berperilaku lama.

**Deviasi terdokumentasi:** idempotensi penuh check-in (replay) ditunda ke Fase 2 karena butuh kolom penyimpan kunci; proteksi `DOUBLE_RETURN` 409 sudah mencegah kerusakan data. Kasus pemeliharaan otomatis (registrasi damaged / check-in rusak) dibangun di Fase 5 bersama alur approval.

### Fase 2 — Migrasi database ✅ SELESAI

| Hasil | Detail |
|---|---|
| Migrasi skema | `2026_12_02_000002` — kolom approval `copy_maintenance` (approval_status/approved_by/at/note, repair_status, final_condition, evidence_photos), `inspection_sessions` +started_by/completed_by + scope `rack`, `copy_inspections` +`wrong_location`, `borrowings.return_idempotency_key`. Nilai enum lama dipertahankan untuk data historis; alter enum hanya di MySQL |
| Migrasi data | `2026_12_02_000003` via `BlueprintDataMigrator` — **65 unit `pending_label` → `available`** (20 kelompok printed + jejak `qr_printed`, 45 kelompok pra-modul), 0 unit butuh keputusan pemilik, 85 event jejak `migration=blueprint-v1` |
| Verifikasi produksi | pending_label_left=0 · legacy_condition=0 · on_loan tanpa transaksi=0 · available+damaged=0 · **drift stok=0** · distribusi akhir: 66 available + 1 on_loan (semua good) |
| Command baru | `copies:migrate-blueprint {--dry-run} {--verify}` |
| Idempotensi check-in | `return_idempotency_key` + replay di `LoanService::returnLoan` (kunci sama = hasil pertama; kunci dipakai di transaksi lain = validasi normal); header `Idempotency-Key` diterima endpoint check-in |
| Penyesuaian pendamping | `BackfillBookCopies` blueprint-aware; `ReconciliationService::register_missing` ditolak saat blueprint (`COPY_REGISTRATION_REQUIRED` — sesuai §18, unit nyata wajib diregistrasi manual); `sync_cache` tetap jalan |
| Flag | `COPIES_BLUEPRINT_V2=true` di `.env` produksi + 3 file contoh; **phpunit.xml mem-pin `false`** agar suite tidak bergantung .env deployment |
| Suite akhir Fase 2 | **251 passed, 0 failed** (termasuk 13 test migrator + idempotensi) |

**Insiden selama eksekusi (teratasi):** migrasi data pertama gagal karena migrasi kolom lokasi (`000001`, dibuat di Fase 1) belum diterapkan — dieksekusi dulu, lalu migrasi data sukses. Transaksi per-baris memastikan tidak ada data setengah jadi.

### Fase 3 — Manajemen Eksemplar (halaman utama) ✅ SELESAI

| Hasil | Detail |
|---|---|
| Backend cetak QR | `CopyPrintService` + `CopyPrintController` — pratinjau (`POST /copies/print/preview`), catat tercetak (`POST /copies/print`, event `qr_printed`/`qr_reprinted` + batch/printer/layout), cetak ulang satu unit (`POST /copies/{id}/print/reprint`); maks 50/batch; 2 ukuran stiker 80×50 & 50×30 (D-Q9); retired dilewati; status operasional TIDAK berubah |
| Export CSV | `GET /copies/export` (D-Q11) — stream CSV + BOM UTF-8, filter sama dengan halaman, kolom `qr_tercetak` |
| Kolom QR tercetak (D-Q12) | `has_printed_qr` + `qr_last_printed_at` dari event (termasuk nilai label lama) di seluruh query daftar |
| Detail §6.5-C | `active_borrowing` kini memuat `member_name`/`member_id` |
| Filter §6.3 | `created_from`/`created_until` + pencarian ISBN terpisah (normalisasi tanda hubung) |
| Frontend | `CopiesView.vue` ditulis ulang sebagai halaman tunggal §9.2 (statistik dapat diklik, filter lengkap, multi-select + cetak QR massal, export, modal detail + nama anggota); tanpa sub-nav ganda (U-1 tertutup) |
| Registrasi | Field wajib divalidasi klien (§7.3), opsi kondisi 3 nilai dengan deskripsi status hasil, banner hasil memuat ringkasan status (teks usang U-3 hilang), reset menyeluruh (U-4) |
| Pembersihan | Tab Label dihapus dari `CopySubNav`; route `/copies/labels` dialihkan ke `/copies`; `CopyLabelView.vue` dihapus |
| Verifikasi | `vue-tsc` + `vite build` bersih; backend **264 passed, 0 failed** (13 test baru: cetak/export/flag/nama anggota/rentang tanggal) |

### Fase 4 — Sirkulasi ✅ SELESAI

| Hasil | Detail |
|---|---|
| Error per baris checkout (§9.1) | `CopyCheckoutService::validateItems()` — validasi awal per unit sebelum transaksi (eksemplar tidak ada/salah judul/tidak tersedia/kondisi tidak boleh dipinjam/sedang dipinjam anggota/dikirim ganda); error dikunci `items.{i}.copy_code` agar UI menampilkan pada baris unit; transaksi tetap all-or-nothing; **flag-aware** — legacy tetap `COPY_REQUIRED` |
| Kasus pemeliharaan otomatis (§9.2) | `MaintenanceService::createFromReturn()` dipanggil dari `LoanService::returnLoan` saat eksemplar berakhir `maintenance`: kasus `source=return`, `borrowing_id`, `repair_status=reported`, foto bukti dari check-in; tidak menduplikasi kasus open; event `maintenance_opened`; respons check-in kini memuat `maintenance_case` |
| Foto opsional (K-2) | Backend sudah (Fase 1); UI ReturnPanel kini berlabel "opsional" |
| Idempotensi check-in (§9.3) | Backend sudah (Fase 2); UI ReturnPanel kini mengirim header `Idempotency-Key` (UUID per baris) |
| Perpanjangan aturan tunggal | RenewPanel sudah benar (terlambat dinonaktifkan + pesan "kembalikan dulu") — diverifikasi, tanpa perubahan |
| Error per baris UI | `CheckoutBasket.vue` menerima `itemErrors` (kunci copy_code) + tampil di baris; `CirculationView` memetakan `items.{i}.copy_code` dari respons 422; error terhapus saat item dibuang/transaksi baru |
| Verifikasi | Suite penuh **521 passed, 0 failed** (6 test baru `CirculationBlueprintTest`: error per baris, sukses multi-item, kasus otomatis, tidak duplikasi kasus, tanpa foto, tidak buat kasus saat kembali baik); `vue-tsc` + build bersih |

### Fase 5 — Pemeliharaan + approval Admin ✅ SELESAI

| Hasil | Detail |
|---|---|
| Status kasus baru (K-4) | `MaintenanceStatus` + `pending_approval`, `approved`, `rejected`, `pending_retirement`; nilai legacy (`assessed`/`unrepairable`/`cancelled`) tetap terbaca untuk data historis; migrasi `000004` ALTER enum MySQL + enum migrasi create diperluas untuk skema test |
| Alur blueprint | `submitForApproval` (reported→pending_approval, menggantikan assessed) → `approve`/`reject` (Admin) → `start` (approved→in_progress) → `complete` (layak: completed + kondisi akhir) atau `requestRetirement` (tidak layak: pending_retirement, T-12) → `approveRetirement` (retired + notifikasi, T-13) / `rejectRetirement` (kembali in_progress) |
| Permission §11 | Baru: `copies.maintenance.report/work/approve`, `copies.retire.request/approve`; kasir +report; book_manager −`copies.retire` +report/work/retire.request; admin otomatis semua; produksi di-seed (25 slug copies, book_manager terverifikasi kehilangan retire) |
| Dua lapis (§15) | Route middleware **dan** `assertPermission()` di service (`PERMISSION_DENIED` 403) |
| Kasus otomatis | `openAutoCase()` — return rusak (Fase 4) + opname `damaged` (`source=inspection`, terhubung `inspection_id`); tidak menduplikasi kasus open |
| Proteksi | `complete` layak=false saat blueprint → `RETIREMENT_APPROVAL_REQUIRED` 409 (tidak ada retire langsung); `cancel` blueprint hanya untuk kasus `reported` (salah lapor) → rejected |
| Frontend | `CopiesMaintenanceView.vue` ditulis ulang: 2 panel (tindakan petugas / keputusan Admin) sesuai status kasus; `CopyDetailView.vue`: tombol "Selesai Pemeliharaan" dihapus (U-13), retire langsung dihapus, "Kirim ke Pemeliharaan" kini membuka kasus (bukan transisi telanjang) |
| Verifikasi | Suite penuh **530 passed, 0 failed** (9 test baru `MaintenanceApprovalTest` termasuk negatif book_manager); guard jumlah permission diperbarui (80→85, copies 20→25); `vue-tsc` + build bersih; migrasi + seeder produksi diterapkan |

### Fase 6 — Stock Opname ✅ SELESAI

| Hasil | Detail |
|---|---|
| Scope rack\|all (§11.1) | Blueprint: hanya `rack` (wajib pilih rak — `SCOPE_LOCATION_REQUIRED`) atau `all`; `category`/`custom` ditolak (`INVALID_SCOPE`); nilai lama tetap terbaca untuk sesi historis (read-only) |
| Expected list (§11.2) | `expectedList()` — unit dalam cakupan dengan kategori `on_shelf` / `known_via_transaction` (on_loan, tidak wajib discan); endpoint `GET /inspection-sessions/{id}/expected` |
| Hasil wrong_location (§11.3) | Hasil baru + wajib `location_observed_id` (`LOCATION_OBSERVED_REQUIRED`); koreksi lokasi ditawarkan via laporan/detail; enum migrasi create diperluas untuk skema test |
| Hasil tidak terbawa | UI mereset seluruh form scan setelah tiap catat (§11.3) |
| Unit on_loan | Scan ditolak `COPY_ON_TRANSACTION` — diketahui via transaksi, tidak dihitung found di rak |
| `skipped` dihapus (D-Q4) | Ditolak saat blueprint; legacy tetap |
| Tanpa flag otomatis (K-3) | `flagMissingTwice` hanya berjalan di legacy (flag off); blueprint: keputusan hilang = tindak lanjut lewat laporan |
| Cancel sesi (§11.2) | `POST .../cancel` + alasan wajib (min 5) → status `cancelled`; sesi batal tidak bisa discan |
| Ringkasan 6 angka (§11.4) | expected, found, wrong_location, not_found, damaged, on_loan; `completed_by` tercatat |
| Laporan opname (§11.5, D-Q2) | `GET .../report` read-only: ringkasan + daftar not_found/wrong_location/damaged; view baru `CopyInspectionReportView.vue` (rute `/copies/inspections/:id/report`, bisa dicetak) |
| Event `inspected` | Setiap hasil scan menulis event `inspected` (flag-aware — legacy tanpa event, sesi karakterisasi tetap valid) |
| Frontend | `CopiesInspectionsView.vue`: form scope rack\|all + pilih rak; `CopyInspectionRunView.vue` ditulis ulang: 6 kartu ringkasan, hasil wrong_location dengan pilihan rak, tab daftar ekspektasi, tombol batalkan & laporan |
| Verifikasi | Suite penuh **543 passed, 0 failed** (13 test baru `InspectionBlueprintTest`); `vue-tsc` + build bersih |

### Fase 7 — Scanner terpadu ✅ SELESAI

| Hasil | Detail |
|---|---|
| Satu komponen (§12) | `components/copies/CopyScanner.vue` — 3 cara (ketik/kamera/perangkat USB) dengan SATU bentuk hasil (event `scan` berisi kode); menyerap logika `CopyScanInput` + `InlineCopyScanner`; kamera dari composable bersama `useQrCamera` |
| Dipakai di semua halaman | Sirkulasi (checkout), ReturnPanel (check-in), layar sesi opname (kini punya kamera — melengkapi §11.3), halaman Scan |
| Duplikasi dihapus | `CopyScanInput.vue`, `InlineCopyScanner.vue`, `CopyCameraScanner.vue` dihapus (yang terakhir ternyata tak terpakai) |
| Resolver diperketat | `CopyQrResolver` flag-aware: blueprint menolak tebakan (ID numerik polos → `unknown`); format tegas tetap dikenali (copy_code, JSON copy/ulid, ISBN di payload JSON); legacy dipertahankan |
| Verifikasi | Suite penuh **546 passed, 0 failed** (3 test baru: tebakan ditolak, format tegas dikenali, satu QR → identitas sama di lookup API dan resolver); `vue-tsc` + build bersih |

### Fase 8 — Android ✅ SELESAI

| Hasil | Detail |
|---|---|
| Payload ketersediaan +on_loan | `Mobile\CopyController::availability()` + detail katalog kini mengirim `copies_on_loan` (aditif — aplikasi lama tetap jalan); test baru |
| Satu rumus badge (M-4) | `BookResponse.availabilityLabel()` — selalu "X dari Y" bila data eksemplar ada; `AvailabilityBadge` & `StockBadge` memakai rumus yang sama (parameter opsional `copiesAvailable/copiesTotal`); BookDetailScreen memakai rumus yang sama; kartu lokal tanpa data eksemplar tetap perilaku lama |
| Dispatch QR tegas (M-1/M-2) | `handleBorrowScan`: QR judul pada mode pinjam kini menampilkan buku dengan pesan penjelasan yang SAMA dengan mode cek — bukan error keras; satu QR → satu identitas di semua mode |
| Satukan jalur pengajuan (M-5) | Dialog pengembalian di HistoryScreen menjelaskan bahwa tombol dan scan QR memanggil API yang sama dan unit fisik tetap diserahkan ke petugas |
| Pesan error baru | `reasonMessage()` — kode alasan eligibility (RETIRED/LOST/MAINTENANCE/ON_LOAN/MEMBER_*) dipetakan ke pesan Indonesia yang menjelaskan tindakan |
| Verifikasi | Kotlin `:app:compileDebugKotlin` **BUILD SUCCESSFUL**; suite penuh **547 passed, 0 failed** (1 test baru payload on_loan) |

### Fase 9 — Konsolidasi laporan & pembersihan UI ✅ SELESAI

| Hasil | Detail |
|---|---|
| Sidebar 3 grup (§9.1) | KOLEKSI (Manajemen Buku · Manajemen Eksemplar · Rak & Lokasi) · LAYANAN (Sirkulasi · Member · Denda) · LAPORAN (Aktivitas Eksemplar · Laporan Stock Opname); Kategori Buku dilebur ke Manajemen Buku (D-Q8 — route tetap hidup) |
| U-36 | Filter Aktivitas kini memakai nilai event_type sebenarnya (registered/loaned/returned/marked_lost/found/…) — 5 opsi lama yang selamanya 0 hasil diganti; tambah opsi event baru (inspected, qr_printed, maintenance_approved/rejected) |
| Halaman dihapus | `CopiesReconcileView.vue`, `CopiesReadinessView.vue`, `CopyScanView.vue` dihapus; route `/copies/scan`, `/copies/reconcile`, `/copies/readiness` dialihkan ke `/copies` (deep-link tetap hidup); tab sub-nav Scan/Rekonsiliasi/Kesiapan dihapus |
| Scan pindah (§9.2) | Tombol Scan QR di halaman utama kini membuka scanner inline (`CopyScanner`) — hasil scan membuka detail eksemplar |
| Tautan lama | Dashboard & bell notifikasi diarahkan ke halaman baru |
| Verifikasi | `vue-tsc` + build bersih; tidak ada rute mati (semua deep-link dialihkan); backend 291 passed (filter Copy/Blueprint) |

### Fase 10 — Pemanggasan backend & regresi final ✅ SELESAI

| Hasil | Detail |
|---|---|
| Endpoint lama dihapus (§8.3) | `/copies/labels*`, `/copies/{id}/label/reprint`, `/copies/{id}/retire`, `POST /copies/reconciliation/apply`, `verify_label` & `retire` dari transisi; `CopyLabelController`, `LabelService`, command `copies:labels` dihapus; `copies:reconcile` jadi read-only (D-Q2) |
| Config flag dihapus | `copies.blueprint_v2` + `COPIES_BLUEPRINT_V2` dihapus dari config/.env/phpunit — perilaku blueprint kini PERMANEN; ~35 titik flag di 12 file dirapikan |
| Kolom dihapus | `label_status`, `needs_investigation`, `investigation_opened_at` (migrasi `000005` + drop index `idx_book_copies_label`/`idx_book_copies_investigation` — SQLite & MySQL aman); model/factory/query filter dibersihkan |
| Notifikasi dobel diperbaiki | `copyRetired` kini hanya dari jalur approval (`via_approval` metadata) — tidak lagi dobel dari CopyStatusService + approveRetirement |
| Test dipangkas | Test karakterisasi legacy dihapus/diperbarui ke perilaku blueprint (CopyLabelApiTest, CopyBlueprintCharacterizationTest, BlueprintDataMigratorTest dihapus; 14 file lain diperbarui); test schema kini MENEGAKKAN absennya kolom label |
| Verifikasi final | Suite penuh **506 passed, 0 failed**; produksi: kolom terverifikasi terhapus, route retire 404, data utuh (67 eksemplar, 15 buku); `vue-tsc` + build bersih |

---

*Dokumen disusun dari pembacaan kode aktual. **Seluruh Fase 0–10 SELESAI dieksekusi** dan terdokumentasi di §19 — Blueprint Eksemplar v1.0 kini menjadi perilaku permanen sistem.*
