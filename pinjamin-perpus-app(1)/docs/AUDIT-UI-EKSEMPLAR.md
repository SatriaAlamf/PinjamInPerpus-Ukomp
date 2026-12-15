# Peta UI & Flow Manajemen Eksemplar
## Web Staff (Vue 3) + Mobile Android (Compose) — Analisis Halaman, Sub-halaman, Tab, Bagian, dan Alur

**Proyek:** PinjamIn Perpustakaan — `pinjamin-perpus-app(1)`
**Pasangan dokumen:** `docs/AUDIT-SISTEM-EKSEMPLAR.md` (backend/domain) — dokumen ini fokus **UI dan alur pengguna**
**Metode:** membaca seluruh view/komponen Vue dan screen/ViewModel Kotlin, bukan menebak dari desain
**Status:** deskripsi implementasi aktual + temuan UI (belum ada perubahan kode)

---

## 0. Cara Membaca Dokumen Ini

### 0.1 Legenda

| Simbol | Arti |
|---|---|
| **PAGE** | satu route Vue (`/copies/...`) atau satu screen Compose |
| **SUB** | halaman turunan yang dibuka dari halaman induk (mis. `/copies/inspections/:id`) |
| **TAB** | pemilih tampilan di dalam satu halaman (mode, sub-nav, filter chip) |
| **SEC** | bagian/kartu visual di dalam halaman (zona layout) |
| **MOD** | modal/dialog |
| **API** | endpoint yang dipanggil bagian tersebut |
| **W** | state yang ditulis (tidak ada pada read-only) |
| ⚠️ | temuan/kejanggalan yang perlu keputusan Anda |

### 0.2 Prinsip struktur UI eksemplar

Web Staff memakai **hub + sub-nav**, bukan menu sidebar terpisah per fitur:

```
Sidebar "Koleksi"
  ├── Manajemen Buku      → /books
  ├── Eksemplar           → /copies   ← HUB (9 tab)
  ├── Kesiapan Eksemplar  → /copies/readiness  (shortcut, halaman yang sama dengan tab)
  └── Rak & Lokasi        → /locations

Sidebar "Layanan"
  └── Sirkulasi → /circulation (5 mode) ← transaksi eksemplar terjadi di sini
```

Artinya: **daftar, registrasi, label, scan, opname, pemeliharaan, rekonsiliasi, aktivitas, kesiapan** semuanya berada di bawah satu entri sidebar, disambungkan oleh `CopySubNav.vue`.

Mobile **tidak punya** hub eksemplar sama sekali. Akses eksemplar hanya lewat kamera (`QRScannerScreen`) dan satu badge ketersediaan di detail buku.

---

## 1. Arsitektur Informasi

### 1.1 Sidebar Web Staff (grup `Koleksi` dan `Layanan`)

| Grup | Item | Route | Permission | Badge |
|---|---|---|---|---|
| Layanan | Sirkulasi | `/circulation` | `borrowings.view` **atau** `confirmations.view` | jumlah pengajuan |
| Layanan | Manajemen Denda | `/fines` | `fines.view` | — |
| Layanan | Manajemen Member | `/members` | `members.view` | — |
| Koleksi | Manajemen Buku | `/books` | `books.view` | — |
| Koleksi | **Eksemplar** | `/copies` | `copies.view` | — |
| Koleksi | **Kesiapan Eksemplar** | `/copies/readiness` | `copies.view` | — |
| Koleksi | Rak & Lokasi | `/locations` | `copies.view` | — |
| Koleksi | Kategori Buku | `/categories` | `categories.view` | — |

Sidebar menyembunyikan item tanpa permission (`filteredGroups`). `Kesiapan Eksemplar` muncul sebagai menu terpisah **sekaligus** sebagai tab ke-9 di hub — duplikasi navigasi.

### 1.2 Peta route lengkap

| Route | Nama | Komponen | Permission route |
|---|---|---|---|
| `/copies` | Copies | `CopiesView.vue` | `copies.view` |
| `/copies/new` | CopyRegistration | `CopyRegistrationView.vue` | `copies.create` |
| `/copies/scan` | CopyScan | `CopyScanView.vue` | `copies.view` |
| `/copies/labels` | CopyLabels | `CopyLabelView.vue` | `copies.label.print` |
| `/copies/inspections` | CopiesInspections | `CopiesInspectionsView.vue` | `copies.inspection.view` |
| `/copies/inspections/:id` | CopyInspectionRun | `CopyInspectionRunView.vue` | `copies.inspection.view` |
| `/copies/maintenance` | CopiesMaintenance | `CopiesMaintenanceView.vue` | `copies.maintenance.view` |
| `/copies/reconcile` | CopiesReconcile | `CopiesReconcileView.vue` | `copies.reconcile` |
| `/copies/activity` | CopiesActivity | `CopiesActivityView.vue` | `copies.history.view` |
| `/copies/readiness` | CopiesReadiness | `CopiesReadinessView.vue` | `copies.view` |
| `/copies/:id(\d+)` | CopyDetail | `CopyDetailView.vue` | `copies.view` |
| `/circulation` | Circulation | `CirculationView.vue` | `borrowings.view`/`confirmations.view` |
| `/books` | Books | `BooksView.vue` | `books.view` |
| `/locations` | Locations | `LocationsView.vue` | `copies.view` |
| `/dashboard` | Dashboard | `DashboardView.vue` | `dashboard.view` |

### 1.3 Hub `/copies` — 9 tab (`CopySubNav.vue`)

| Urutan | Tab | Route | Permission | Isi |
|---|---|---|---|---|
| 1 | Daftar | `/copies` | `copies.view` | tabel semua eksemplar + filter |
| 2 | Registrasi | `/copies/new` | `copies.create` | form unit baru |
| 3 | Scan | `/copies/scan` | `copies.view` | kamera/manual + verifikasi label |
| 4 | Label | `/copies/labels` | `copies.label.print` | pilih unit, pratinjau, cetak |
| 5 | Opname | `/copies/inspections` | `copies.inspection.view` | daftar sesi pemeriksaan |
| 6 | Pemeliharaan | `/copies/maintenance` | `copies.maintenance.view` | papan kasus perbaikan |
| 7 | Rekonsiliasi | `/copies/reconcile` | `copies.reconcile` | drift stok judul vs salinan |
| 8 | Aktivitas | `/copies/activity` | `copies.history.view` | log event global |
| 9 | Kesiapan | `/copies/readiness` | `copies.view` | konsol rollout (read-only) |

⚠️ **Temuan U-1:** `CopiesView.vue` **juga** merender bar tab sendiri (`TABS` lokal) di atas tabel, dengan 8 tab dan tab "Aktivitas" ditandai `enabled: false` + label "segera". Jadi di halaman Daftar ada **dua bar tab bersamaan** yang isinya berbeda (satu bilang Aktivitas belum tersedia, satu menyediakannya).

### 1.4 Matriks halaman × hak tulis

| Halaman | Menulis | Tabel/kolom yang berubah | Bisa dibatalkan? |
|---|---|---|---|
| Daftar + modal detail | tidak | — | — |
| Registrasi | ya | `book_copies` (+N), `books.stock` | tidak (tidak ada delete) |
| Scan | ya (mode Verify) | `circulation_status`, `label_status` | tidak |
| Label | ya | `label_status` | tidak |
| Detail | ya (7 aksi) | status/kondisi/lokasi/catatan | sebagian |
| Opname | ya | `copy_inspections`, `condition`, `last_inspected_at`, `needs_investigation` | tidak |
| Pemeliharaan | ya | `copy_maintenance`, `circulation_status` | tidak |
| Rekonsiliasi | ya | `books.stock` **atau** `book_copies` (+N) | tidak |
| Aktivitas | tidak | — | — |
| Kesiapan | tidak | — | — |
| Sirkulasi (mode borrow) | ya | `borrowings`, unit → `on_loan` | tidak (hanya via koreksi) |
| Sirkulasi (mode return) | ya | `borrowings`, `fine_cases`, unit → `available`/`maintenance`/`lost` | tidak |
| Sirkulasi (mode renew) | ya | `borrowings.due_date`, `extension_requests` | tidak |
| Sirkulasi (mode requests) | ya | `borrowings`, `extension_requests`, unit | tidak |

**Kesimpulan IA:** 12 permukaan tulis untuk 1 entitas. Tidak ada satu pun halaman yang bisa "membatalkan" aksi sebelumnya; semua koreksi harus lewat aksi baru (yang meninggalkan jejak event).

---

## 2. Halaman Web Staff — Detail per Halaman

Format tiap halaman: **tujuan → data → struktur visual (SEC) → aksi & guard → state → kelemahan**.

### 2.1 PAGE `/copies` — Daftar Eksemplar

**Tujuan:** mencari satu unit, melihat status tiga dimensi sekaligus, masuk ke detail.
**Permission:** `copies.view` (tombol Registrasi butuh `copies.create`).
**API:** `GET /copies`, `GET /copies/statistics`, `GET /locations`, `GET /staff-notifications` (+mark-read), `GET /copies/{id}`, `GET /copies/{id}/history`.

**Struktur:**

| SEC | Isi | Catatan |
|---|---|---|
| A | `CopySubNav` (9 tab) | muncul bila >1 tab yang diizinkan |
| B | Header: judul + "N eksemplar" + tombol **Bell** (notifikasi staf), **Refresh**, **Scan**, **Registrasi Eksemplar** | Bell hanya ada di halaman ini |
| C | Panel notifikasi staf (collapsible) | daftar `title`, `message`, waktu, titik merah bila `read_at=null`; klik = tandai dibaca; "Tandai semua dibaca" |
| D | Bar tab **lokal** (duplikat CopySubNav) | ⚠️ U-1 |
| E | 4 kartu statistik: Total, Tersedia (`available`), Dipinjam (`on_loan`), **Perlu perhatian** = `lost + maintenance` | "Perlu perhatian" tidak memuat `pending_label`/investigasi |
| F | Banner filter judul (bila `?book_id=`) | tombol "Tampilkan semua" menghapus query |
| G | Chip pintasan: **Semua / Belum berlabel / Perlu investigasi / Hilang / Pemeliharaan** | masing-masing memetakan ke satu `status` **atau** flag `needs_investigation` |
| H | Filter: cari (kode/judul/penulis/ISBN), status, kondisi, lokasi | semua memicu refetch + reset halaman 1 |
| I | Tabel: Kode (+`copy_seq`), Judul+penulis, Lokasi (kode+nama), Status (badge warna), Kondisi (teks), Label (teks), Aksi → **Detail** | tidak ada aksi cepat di tabel |
| J | Paginasi 15/halaman | "Halaman X dari Y (N eksemplar)" |
| K | MOD Detail Eksemplar (dibuka dari tabel) | lihat 2.2 |

**Guard & perilaku filter:**
- Chip pintasan ↔ select status saling menimpa: memilih chip mengisi `statusFilter`; mengubah select status manual akan mengosongkan chip (`attention='all'`).
- Chip "Perlu investigasi" mengirim `needs_investigation=true` **tanpa** status.
- `onMounted` membaca query `?attention=...` sehingga Dashboard bisa deep-link ke "perlu tindakan".

**State:** `loading` (spinner tombol), `error` (banner merah yang bisa ditutup), empty state ("Belum ada eksemplar yang cocok" + teks "Hasil backfill akan muncul…" ⚠️ teks sisa masa migrasi).

**Deep-link masuk:** `/copies?book_id=…` (dari `/books`), `/copies?attention=investigation` (dari `/dashboard`).

### 2.2 MOD Detail Eksemplar (di `/copies`)

**Isi:** QR (`copy_code`), judul/penulis/ISBN, badge status + kondisi + label (+ "Perlu investigasi"), daftar: **Lokasi**, **Diperoleh**, **Terakhir diperiksa**, **Pinjaman aktif** (`#id · status`), alasan retire bila ada, lalu **Riwayat** = 20 event pertama (`event_type`, `from → to`, alasan, waktu).

**Aksi:** Tutup, **Buka Halaman Detail**.

**Catatan:**
- Modal ini **read-only total** — semua perubahan harus lewat halaman detail.
- "Diperoleh" menampilkan `created_at` (tanggal input sistem), **bukan** `acquired_at` (tanggal perolehan fisik). ⚠️ U-2
- Riwayat hanya 20 baris pertama tanpa "lihat semua".

### 2.3 PAGE `/copies/new` — Registrasi Eksemplar

**Tujuan:** membuat N unit fisik baru untuk satu judul.
**Permission:** `copies.create`. **API:** `GET /books?search=`, `GET /locations`, `POST /copies` atau `POST /copies/bulk`.

**Struktur:**

| SEC | Isi |
|---|---|
| A | `CopySubNav` |
| B | Header + tombol back ke `/copies` |
| C | Banner error / **Banner hasil** (setelah sukses) |
| D | Form: **Cari buku** (input debounce 350 ms) + **Select buku** + hint "Stok judul saat ini: X · ISBN …" |
| E | Form parameter: Jumlah eksemplar (1–100), Lokasi rak, Kondisi awal, Tanggal perolehan, Sumber perolehan, Harga perolehan, Harga penggantian, Catatan |
| F | Footer: catatan format kode + **Batal** + **Simpan** |

**Banner hasil (state sukses menggantikan form):** jumlah unit, daftar `generated_codes` sebagai chip mono, `batch`, dan CTA **Lihat Daftar Eksemplar** / **Registrasi Lagi**.

**Perilaku penting:**
- `quantity > 1` → `POST /copies/bulk`; `quantity = 1` → `POST /copies`.
- Semua unit lahir `pending_label` — **tidak bisa dipinjam** sampai label diverifikasi.
- Setelah sukses, form diganti banner; "Registrasi Lagi" mengosongkan form.

**Kelemahan:**
- ⚠️ U-3: banner hasil menulis "cetak label dari tab **Label** setelah modul label aktif" — modul label **sudah** aktif; teks menyesatkan.
- ⚠️ U-4: `resetForm()` tidak mengosongkan kolom pencarian buku (`bookSearchTerm`), sehingga daftar buku tetap terfilter setelah reset.
- ⚠️ U-5: "Kondisi awal" punya opsi kosong "Pilih kondisi" padahal default sudah `good`; memilih opsi kosong akan mengirim string kosong → 422 (validasi enum). Tidak dicegah di klien.

### 2.4 PAGE `/copies/scan` — Scan & Verifikasi Label

**Tujuan:** satu tempat untuk mengubah kode (QR/manual/USB) menjadi informasi unit; satu-satunya tempat verifikasi label tanpa membuka detail.
**Permission:** `copies.view`; mode **Verifikasi Label** hanya muncul bila `copies.update`.

**Struktur (2 kolom):**

| SEC | Kolom | Isi |
|---|---|---|
| A | — | `CopySubNav` |
| B | — | TAB mode: **Cari Eksemplar** / **Verifikasi Label** (tab kedua kondisional) |
| C | Kiri | Kartu **Kamera**: preview video 4:3, kotak bidik, status "Kamera nonaktif/aktif", pesan error kamera, tombol Aktifkan/Matikan, hint scanner USB |
| D | Kanan | Kartu **Kode Eksemplar**: input mono + tombol Cari (form submit; Enter jalan) |
| E | Kanan | Banner error / success |
| F | Kanan | Kartu **Hasil Scan**: kode, judul·penulis, badge status+kondisi+label+**Boleh/Tidak boleh dipinjam**, lokasi, tombol **Buka Detail** dan **Verifikasi Label** (kondisional), hint "stiker belum dicetak", hint "kode judul bukan eksemplar" |
| G | Kanan | Kartu **Scan Terakhir (sesi ini)**: maks 20 baris (kode, jam, label status, OK/Gagal) |

**Kondisi teknis kamera:**
- Memakai `BarcodeDetector` bawaan browser. Bila tidak ada → pesan "Browser tidak mendukung pemindaian QR native… Gunakan input manual atau scanner USB" (tombol Aktifkan disabled).
- Izin ditolak → pesan khusus `NotAllowedError`.
- Deteksi berjalan tiap 400 ms; kode sama dalam **3 detik** diabaikan (anti dobel).
- Kamera dimatikan otomatis saat komponen unmount.
- Setelah setiap lookup, fokus otomatis kembali ke input manual → siap untuk scanner USB berikutnya.

**Mode Verifikasi Label — prasyarat yang tidak terlihat:**
`canVerify` hanya benar bila `mode=verify` **dan** `copies.update` **dan** status `pending_label` **dan** `label_status ∈ {printed, applied}`. Bila label masih `pending`, tombol tidak muncul dan diganti hint amber.

**Kelemahan:**
- ⚠️ U-6: riwayat scan hanya di memori — hilang saat reload, tidak bisa diekspor (padahal berguna untuk opname cepat).
- ⚠️ U-7: tidak ada aksi lain (kirim pemeliharaan, lapor hilang) di halaman ini, meski ini halaman yang paling sering dibuka staf.

### 2.5 PAGE `/copies/labels` — Label & QR

**Tujuan:** memilih unit, mempratinjau stiker 80×50 mm, mencetak, lalu menandai tercetak.
**Permission:** `copies.label.print`. **API:** `GET /copies/labels`, `POST /copies/labels/preview`, `POST /copies/labels/mark-printed`.

**Struktur:**

| SEC | Isi |
|---|---|
| A | `CopySubNav` |
| B | Header + **Refresh**, **Pratinjau (n)**, **Tandai Tercetak** (keduanya disabled bila 0 dipilih) |
| C | Banner error/notifikasi ("n label ditandai tercetak, m dilewati") |
| D | Filter: cari (kode/judul) + select label: **Belum dicetak / Sudah dicetak / Stiker rusak / Semua** |
| E | Tabel: checkbox, Kode, Judul+penulis, Status sirkulasi, Label (badge), Ditambahkan, **Detail** |
| F | Paginasi 20 |
| G | MOD **Pratinjau Label** (xl): teks instruksi (skala 100%, A4, 8/lembar), daftar `missing`, grid label 2 kolom berisi QR 96 px + kode + judul + penulis + lokasi + "Perpustakaan PinjamIn", tombol **Tutup** / **Cetak** |

**Perilaku cetak:** `window.print()` + CSS `@media print` yang menyembunyikan seluruh `body *` kecuali `#label-print-area`; `@page { size: A4; margin: 0 }`, `page-break-inside: avoid` per label. Tidak ada PDF server.

**Kelemahan:**
- ⚠️ U-8: dua langkah terpisah (Cetak → Tandai Tercetak) tanpa pengikatan. Staf bisa menandai tercetak tanpa mencetak, atau mencetak tanpa menandai → status label melenceng dari fisik.
- ⚠️ U-9: "Pilih semua" hanya memilih **halaman aktif** (20), bukan seluruh hasil filter. Mencetak 60 label = 3 kali pilih-semua + 3 kali pratinjau.
- ⚠️ U-10: unit `retired` dengan `label_status` belum `applied` masih bisa muncul sebagai kandidat (backend `candidates()` hanya memfilter `label_status`); baru dilewati saat `mark-printed`.
- ⚠️ U-11: tidak ada tombol verifikasi di halaman ini, padahal alur alami setelah menempel stiker adalah verifikasi. Harus pindah ke Scan atau Detail.

### 2.6 PAGE `/copies/:id` — Detail Eksemplar (pusat aksi)

**Tujuan:** satu-satunya halaman yang memuat **seluruh** aksi transisi untuk satu unit.
**Permission:** `copies.view` (aksi di dalamnya kondisional per izin). **API:** `GET /copies/{id}`, `GET /copies/{id}/history?per_page=50`, `GET /locations`, lalu endpoint aksi.

**Struktur:**

| SEC | Kolom | Isi |
|---|---|---|
| A | Header | back, `copy_code` (mono), judul, tombol Refresh |
| B | Notice | banner error / banner sukses (pesan per aksi) |
| C | Kiri (2/3) | Kartu **Informasi Eksemplar**: QR 140 px + caption "QR memakai copy_code (imutabel)"; badge status/kondisi/label/investigasi; definisi: urutan salinan (`#seq dari judul #id`), lokasi, diperoleh, terakhir diperiksa, hilang dilaporkan, retire; alasan retire; catatan; **banner biru pinjaman aktif** (id, status, jatuh tempo) |
| D | Kanan (1/3) | Kartu **Aksi**: daftar tombol dinamis (tabel di bawah) + **Ubah Kondisi** + **Ubah Lokasi / Catatan** + **Tandai Cetak Ulang Label** + **Koreksi Manual (Admin)** |
| E | Bawah | Kartu **Riwayat Eksemplar**: `event_type`, `from→to` status, `from→to` kondisi, alasan, aktor + role, waktu |
| F | — | 5 MOD: aksi generik, ubah kondisi, override admin, ubah lokasi/catatan, (reprint langsung tanpa modal) |

**Tabel aksi (kondisi muncul):**

| Tombol | Syarat status | Permission UI | MOD berisi | API |
|---|---|---|---|---|
| Verifikasi Label | `pending_label` ∧ label ∈ {printed, applied} | `copies.update` | tanpa input | `POST /transition {verify_label}` |
| Kirim ke Pemeliharaan | `available`, `pending_label` | `copies.status.update` | alasan ≥5 | `POST /transition {send_to_maintenance}` |
| Laporkan Hilang | `available`, `pending_label` | `copies.lost.report` | alasan ≥5 | `POST /report-lost` |
| Tandai Ditemukan | `lost` | `copies.lost.resolve` | **kondisi** wajib | `POST /resolve-found` |
| Selesai Pemeliharaan | `maintenance` | `copies.maintenance.manage` | tanpa input | `POST /transition {complete_maintenance}` |
| Koreksi Manual (`correct_return`) | `on_loan` | `copies.override` | alasan ≥10 + **status tujuan** | `POST /transition {correct_return, to_status}` |
| Retire Eksemplar | ≠ `retired` | `copies.retire` | alasan ≥30 + **ketik kode** | `POST /retire` |
| Ubah Kondisi | selalu (≠ retired) | `copies.condition.update` | kondisi baru + alasan | `POST /condition` |
| Ubah Lokasi/Catatan | selalu | `copies.update` | lokasi + catatan | `PUT /copies/{id}` |
| Tandai Cetak Ulang Label | ≠ `retired` | `copies.label.print` | langsung | `POST /label/reprint` |
| Koreksi Manual (Admin) | selalu | `copies.override` | status tujuan + kondisi + alasan ≥10 + ketik kode | `POST /override` |

**Kelemahan penting:**

- ⚠️ U-12: **dua jalur koreksi** tampil berdampingan ("Koreksi Manual" untuk `on_loan` vs "Koreksi Manual (Admin)"). Yang pertama mengirim `to_status` yang **diabaikan backend** — staf memilih tujuan `lost`, sistem menghasilkan `available`.
- ⚠️ U-13: "Selesai Pemeliharaan" di sini memakai aksi generik, **melewati** validasi `layak` + `condition` yang dimiliki `POST /maintenance/{id}/complete`. Kasus pemeliharaannya tetap `in_progress` sementara unit sudah `available` → data tidak sinkron.
- ⚠️ U-14: "Ubah Kondisi" tidak memberi petunjuk bahwa **menaikkan** kondisi hanya boleh admin/book_manager; kasir akan menerima 403 `CONDITION_UPGRADE_FORBIDDEN` setelah submit.
- ⚠️ U-15: "Retire" selalu meminta ketik kode, meski backend hanya mewajibkannya bila asal `available`/`pending_label` (dari `lost`/`maintenance` konfirmasi diabaikan) → gesekan tak perlu.
- ⚠️ U-16: tidak ada tombol "batalkan"/undo. Salah aksi = harus aksi koreksi lain.
- ⚠️ U-17: riwayat menampilkan `event_type` **mentah** (`label_verified`, `maintenance_opened`) tanpa label Indonesia, berbeda dari halaman Aktivitas yang punya pemetaan (dan pemetaannya pun sebagian salah, lihat 2.11).

### 2.7 PAGE `/copies/inspections` — Daftar Sesi Opname

**Tujuan:** mengelola sesi pemeriksaan koleksi (stock opname) per cakupan.
**Permission:** `copies.inspection.view`; tombol **Buat Sesi** butuh `copies.inspection.manage`. **API:** `GET /inspection-sessions`, `GET /locations`, `GET /categories`, `POST /inspection-sessions`.

**Struktur:**

| SEC | Isi |
|---|---|
| A | `CopySubNav` |
| B | Header + Refresh + **Buat Sesi** |
| C | Banner error / sukses (`Sesi INS-2026-0001 dibuat.`) |
| D | Kotak cari kode/nama sesi |
| E | Tabel: Kode, Nama, **Cakupan** (Lokasi X / Kategori Y / Manual / Seluruh koleksi), Jadwal, Status (badge 6 warna), **Unit** (`inspections_count`), tombol **Jalankan**/Detail |
| F | Paginasi 20 |
| G | MOD **Buat Sesi**: Nama, Cakupan (all/category/location/**custom**), Kategori *atau* Lokasi (kondisional), Tanggal rencana (default hari ini), Catatan |

**Kelemahan:**
- ⚠️ U-18: pencarian dilakukan **di sisi klien hanya pada halaman aktif** (`filteredSessions`), bukan query server; sesi di halaman 2 tidak akan ditemukan.
- ⚠️ U-19: opsi cakupan **"Manual / bebas"** ditawarkan, tetapi backend memperlakukan `custom` sebagai **seluruh koleksi**. UI tidak memberi peringatan.
- ⚠️ U-20: tidak ada aksi batal/hapus sesi; sesi `draft` yang salah dibuat akan menumpuk selamanya.
- ⚠️ U-21: belum ada kolom progress (mis. "120/350 unit") — staf harus membuka sesi untuk tahu kemajuannya.

### 2.8 SUB `/copies/inspections/:id` — Jalankan Opname

**Tujuan:** mencatat hasil per unit selama sesi berjalan.
**Permission:** `copies.inspection.view` + `copies.inspection.run` untuk aksi. **API:** `GET /inspection-sessions/{id}?per_page=100`, `POST .../start`, `POST .../scan`, `POST .../complete`.

**Struktur:**

| SEC | Isi |
|---|---|
| A | Header: back, nama sesi, kode (mono), Refresh, **Mulai Sesi** (draft/scheduled), **Selesaikan** (in_progress) |
| B | Banner error / notice (`X dicatat sebagai Y`, atau hasil penutupan + jumlah unit ditandai investigasi) |
| C | 5 kartu KPI: Ditemukan, Tidak ditemukan, Rusak, Dilewati, **Total discan** |
| D | Kiri: Kartu **Scan Eksemplar** — **hanya input teks** (kode) + select Hasil (4 opsi) + select Kondisi (6 opsi termasuk "Tidak diubah") + Catatan + tombol **Catat**; footer hint "Scanner USB/Enter langsung mencatat. Scan ulang kode yang sama akan memperbarui baris." |
| E | Kanan (2/3): Kartu **Hasil Pemeriksaan** — tabel Kode, Judul(+notes), Hasil (badge), Waktu |
| F | MOD **Selesaikan Sesi**: penjelasan konsekuensi + Catatan penutup |

**Mode tampilan:**
- `draft`/`scheduled` → form scan tersembunyi, muncul penjelasan "Sesi belum berjalan".
- `in_progress` → form aktif.
- `completed`/`completed_with_gaps` → hanya baca.

**Kelemahan:**
- ⚠️ U-22: **tidak ada kamera** di sini (beda dengan `/copies/scan` dan `/circulation`). Opname realistis butuh bluetooth/USB scanner; hint menyebutkannya, tetapi pengguna web di tablet tidak punya opsi kamera.
- ⚠️ U-23: form selalu memakai nilai "Hasil" & "Kondisi" yang terakhir dipilih — risiko salah catat massal bila staf lupa mengembalikan ke `found`.
- ⚠️ U-24: pilihan "Kondisi" memicu `changeCondition()` di backend; bila kondisi lebih baik, kasir mendapat **403** tanpa penjelasan di UI (CD-03).
- ⚠️ U-25: tabel hasil tidak menampilkan `condition_observed` maupun `location_observed_id`, padahal keduanya tersimpan — staf tidak bisa memverifikasi apa yang tadi dicatat.
- ⚠️ U-26: daftar hasil dibatasi `per_page=100`; sesi >100 unit akan tampak terpotong tanpa indikator.
- ⚠️ U-27: tidak ada "batalkan scan terakhir" / hapus baris.

### 2.9 PAGE `/copies/maintenance` — Papan Kasus Pemeliharaan

**Tujuan:** melacak perbaikan unit: dari laporan kerusakan sampai keputusan akhir.
**Permission:** `copies.maintenance.view`; aksi tulis butuh `copies.maintenance.manage`. **API:** `GET /maintenance`, `POST /copies/lookup`, `POST /maintenance`, `PUT /maintenance/{id}` (assess/start/cancel), `POST /maintenance/{id}/complete`.

**Struktur:**

| SEC | Isi |
|---|---|
| A | `CopySubNav` |
| B | Header + Refresh + **Kasus Baru** |
| C | Banner error / sukses |
| D | Filter: cari (kode/judul — **klien, halaman aktif saja**), Status (7 opsi), Tingkat (3 opsi) |
| E | Tabel: Eksemplar (kode + judul), Masalah (deskripsi + "Biaya: Rp X" bila ada), Tingkat, Status (badge), Dibuat, **Aksi per status** |
| F | Paginasi 20 |
| G | MOD **Kasus Pemeliharaan Baru**: input kode + tombol Cari (lookup **hanya menerima kode eksemplar**; kode judul → pesan "Kode menunjuk ke judul, bukan eksemplar"), ringkasan unit terpilih, Deskripsi (≥5), Tingkat kerusakan, Rencana tindakan (4 opsi), Estimasi biaya |
| H | MOD **Aksi Kasus** (satu modal, 4 mode): |
| H1 | mode `assess` → Tingkat, Tindakan, Estimasi biaya |
| H2 | mode `start` → hanya catatan |
| H3 | mode `complete` → checkbox **Layak dipinjam kembali**; bila ✔ → select Kondisi akhir; bila ✘ → select Tindakan akhir (4 opsi); Biaya aktual |
| H4 | mode `cancel` → hanya Catatan (hint "wajib min. 5 karakter") |
| I | Footer modal: Batal / **Konfirmasi** |

**Aksi per status kasus:** `reported` → Nilai; `assessed` → Mulai; `in_progress` → Selesaikan; open → Batal.

**Kelemahan:**
- ⚠️ U-28: setelah `complete` dengan **layak=false tanpa action=retire**, banner selalu bilang *"Kasus ditutup sebagai tidak dapat diperbaiki"* — padahal backend menutup kasus sebagai `completed` dan **unit tetap `maintenance`**. Pesan UI bohong.
- ⚠️ U-29: `cancel` tidak memvalidasi panjang catatan di klien (hanya hint) → 422 `REASON_REQUIRED` setelah submit.
- ⚠️ U-30: tidak ada tautan dari baris kasus ke detail eksemplar; staf harus mencari manual.
- ⚠️ U-31: `photo_before`/`photo_after` tidak ada di form (kolom tersedia di backend) — bukti pemeliharaan tidak tercatat.
- ⚠️ U-32: tidak ada penanda "unit sedang dipinjam" saat membuat kasus; backend menolak `on_loan` dengan 409 — staf mengetahui setelah submit.

### 2.10 PAGE `/copies/reconcile` — Rekonsiliasi Stok

**Tujuan:** menemukan dan menutup selisih antara `books.stock` (cache) dan jumlah `book_copies` aktif.
**Permission:** `copies.reconcile` (apply butuh `copies.reconcile.apply`). **API:** `GET /copies/reconciliation`, `GET /copies/reconciliation/summary`, `POST /copies/reconciliation/apply`.

**Struktur:**

| SEC | Isi |
|---|---|
| A | `CopySubNav` |
| B | Header + Refresh; subjudul dinamis "N judul drift dari M judul" |
| C | 4 KPI: Judul drift, Stok > salinan (over), Stok < salinan (under), Total stok / salinan aktif |
| D | Filter: cari judul/ISBN + select **Semua drift / Stok > salinan / Stok < salinan** |
| E | Tabel: Judul (+ISBN), Stok cache, Salinan aktif, **Selisih** (merah +n / biru −n), Status badge ("Stok berlebih"/"Cache terlalu rendah"), **Koreksi** |
| F | Paginasi 30 |
| G | MOD **Koreksi Rekonsiliasi**: ringkasan (stok, salinan, selisih), select Tindakan — default **otomatis**: `register_missing` bila selisih > 0, `sync_cache` bila ≤ 0; textarea Alasan (min 10, diberi tanda audit log) |

**Kelemahan:**
- ⚠️ U-33: default tindakan hanya memandang **tanda selisih**, bukan makna bisnis: `stock < copies` memaksa `sync_cache`, padahal bisa juga berarti unit hilang perlu `retire` — UI tidak menyediakan opsi itu di sini.
- ⚠️ U-34: tidak ada pratinjau "apa yang akan terjadi" (mis. "akan membuat 3 unit baru PIP-EX-0012-0004..0006") sebelum konfirmasi.
- ⚠️ U-35: `register_missing` dibatasi 100 per kali; UI tidak memberi tahu bila kekurangan > 100.

### 2.11 PAGE `/copies/activity` — Aktivitas Eksemplar

**Tujuan:** log global semua event semua unit (untuk audit/pertanyaan "siapa yang mengubah apa").
**Permission:** `copies.history.view`. **API:** `GET /copies/activity`.

**Struktur:** `CopySubNav` → header + Refresh → filter (cari + select **Semua event** + 10 opsi) → tabel daftar event → paginasi 30.

**⚠️ Temuan U-36 (bug nyata):** opsi filter event memakai nilai yang **tidak ada** di backend:

| Opsi di UI | Nilai dikirim | Nilai sebenarnya di DB | Efek |
|---|---|---|---|
| Dibuat | `created` | `registered` | **0 hasil selamanya** |
| Checkout | `checkout` | `loaned` | 0 hasil |
| Check-in | `checkin` | `returned` | 0 hasil |
| Dilaporkan hilang | `reported_lost` | `marked_lost` | 0 hasil |
| Ditemukan kembali | `found_resolved` | `found` | 0 hasil |
| Label diverifikasi | `label_verified` | ✓ | bekerja |
| Label dicetak | `label_printed` | ✓ | bekerja |
| Kondisi berubah | `condition_changed` | ✓ | bekerja |
| Pemeliharaan dibuka/selesai | ✓ | ✓ | bekerja |
| Retire | `retired` | ✓ | bekerja |

Fungsi `labelFor()` di file yang sama juga memetakan `created/checkout/checkin/...` — sehingga baris riwayat nyata (`registered`, `loaned`, `returned`, `marked_lost`, `found`) ditampilkan sebagai **teks mentah**, bukan label Indonesia.

### 2.12 PAGE `/copies/readiness` — Kesiapan Rollout

**Tujuan:** menjawab "bolehkah menyalakan `stock_source=copies` dan `enforce_checkout`?" berdasarkan data nyata.
**Permission:** `copies.view`. **API (paralel, `Promise.allSettled`):** statistics, reconciliation summary, counts `pending_label`/`lost`/`needs_investigation`.

**Struktur:**

| SEC | Isi |
|---|---|
| A | `CopySubNav` |
| B | Header + **Muat ulang** |
| C | **Banner vonis** 3 tingkat: 🔴 **Tahan — belum siap** (≥2 alasan ATAU ada `pending_label` ATAU ada drift), 🟡 **Siap dengan catatan** (ada investigasi), 🟢 **Siap diaktifkan** |
| D | 4 KPI: Total eksemplar, Dapat dipinjam (`loanable`), Belum berlabel (merah bila >0), Judul belum selaras |
| E | Kartu **Distribusi status** (daftar status dengan jumlah >0) + link "Buka daftar" + Hilang & Perlu investigasi |
| F | Kartu **Keselarasan stok** (judul, total stok, eksemplar aktif, over, under) + link "Buka rekonsiliasi →" |
| G | Kartu **Langkah tindak lanjut**: 4 langkah bernomor dengan link ke Label → Rekonsiliasi → Opname → "aktifkan flag lewat konfigurasi server" + badge "Halaman ini hanya-baca" / "Tidak mengubah konfigurasi" |

**Catatan:** vonis **tidak** mempertimbangkan `COPIES_ENFORCE_CHECKOUT` atau berapa unit `available` per judul — hanya agregat global.

### 2.13 PAGE `/circulation` — Ruang Kerja Sirkulasi (5 mode)

**Tujuan:** meja layanan harian: pinjam, terima kembali, perpanjang, proses pengajuan anggota, riwayat.
**Permission per mode:** borrow `borrowings.view`, return `borrowings.return`, renew `borrowings.approve`, requests `confirmations.view`, history `borrowings.view`.
**Persistensi:** mode aktif disimpan di `localStorage('circulation.mode')` **dan** query `?tab=`; shortcut global `/` memfokuskan input scan atau pencarian anggota.

**Struktur umum:**

| SEC | Isi |
|---|---|
| A | Header "Sirkulasi" + label mode aktif |
| B | **Mode selector** — 5 tombol chip; mode Pengajuan membawa badge merah jumlah antrean |
| C | **Konteks anggota**: `MemberSearchPanel` (bila belum ada) atau `MemberContextBar` (avatar, nama, badge status aktif/nonaktif, kuota `x/y pinjaman`, peringatan denda/blokir, tombol ×) |
| D | Konten sesuai mode |

**Mode 1 — Peminjaman (borrow):**

| SEC | Isi |
|---|---|
| D1 | Kartu "Scan & tambahkan eksemplar" → `CopyScanInput` (3 tab: Ketik / Kamera / Perangkat scanner) |
| D2 | `CheckoutBasket`: daftar unit (judul, `copy_code` mono, kondisi, lokasi, **peringatan amber bila kondisi `poor`**), tombol hapus per baris, "Satu eksemplar hanya boleh sekali" |
| D3 | `CheckoutSummary`: Ringkasan (jumlah item, anggota, kuota) → tombol submit (disabled dengan `blockedReason` eksplisit) → setelah sukses jadi **Receipt** (batch, jatuh tempo, daftar unit, tombol "Transaksi baru") |
| D4 | Banner `submitError` |

**Mode 2 — Pengembalian (return): `ReturnPanel`**

| SEC | Isi |
|---|---|
| D1 | Kartu scan (`CopyScanInput`, hanya bila `copies.view`): scan → **mencentang otomatis** pinjaman yang cocok; kode milik anggota lain → pesan penolakan |
| D2 | Daftar pinjaman aktif anggota (checkbox, judul, `copy_code`, jatuh tempo, badge "terlambat"/"menunggu konfirmasi") |
| D3 | Per baris tercentang: select **Hasil pengembalian** (Kembali baik / Kembali rusak / Hilang) + select **Kondisi akhir** (5; terkunci saat outcome=lost → otomatis `damaged`) + tombol unggah **bukti foto** (maks 5, `copies.status.update`) |
| D4 | Tombol "Terima pengembalian (n)" → submit **berurutan per baris**, berhenti di error pertama |
| D5 | Receipt hijau: per unit (kode, judul, denda Rp) + **Total denda** |

**Mode 3 — Perpanjangan (renew): `RenewPanel`** — daftar pinjaman aktif/terlambat, input **jumlah hari (1–90, default 7)** dengan pratinjau tanggal baru, alasan, submit per transaksi.

**Mode 4 — Pengajuan (requests): `RequestInbox`**

| SEC | Isi |
|---|---|
| D1 | TAB filter: Semua (n) / Peminjaman (n) / Pengembalian (n) / Perpanjangan (n) + kotak cari + Refresh |
| D2 | Daftar gabungan 3 jenis: anggota (nama+nomor), judul, **`copy_code`** (dari `book_copy` atau `requested_copy_code`), jatuh tempo |
| D3 | Aksi: **Setujui** (borrow → pilih kondisi default `good`; return → kondisi; renewal → langsung) dan **Tolak** (modal alasan ≥3) |
| D4 | Catatan kecil: "Pengajuan anggota dari aplikasi mobile akan muncul di sini." |

⚠️ U-37: menyetujui peminjaman lewat RequestInbox memakai jalur `confirmations` (kondisi saja, **tanpa memilih unit**), sedangkan mode Peminjaman memakai checkout berbasis eksemplar. Dua jalur berbeda untuk satu keputusan; hasil `book_copy_id` ditentukan otomatis (`copy_seq` terkecil yang tersedia).

**Mode 5 — Riwayat (history): `HistoryPanel`** — riwayat transaksi anggota terpilih; menampilkan `copy_code` per baris.

### 2.14 Komponen pendukung (inventaris)

| Komponen | Dipakai di | Tanggung jawab | Event keluar |
|---|---|---|---|
| `CopySubNav.vue` | semua halaman hub | bar tab 9 item, difilter permission | — |
| `CopyScanInput.vue` | `/circulation` borrow & return | **3 cara input**: ketik, kamera inline (`InlineCopyScanner`), scanner USB (enter-wedge); semua → event `scan` | `scan(code)` |
| `InlineCopyScanner.vue` | dalam CopyScanInput | kamera auto-capture | hasil kode |
| `CopyCameraScanner.vue` | (tersedia) | kamera BarcodeDetector ala `/copies/scan` | hasil kode |
| `CheckoutBasket.vue` | borrow | daftar keranjang + hapus | `remove(code)` |
| `CheckoutSummary.vue` | borrow | ringkasan → submit → receipt | `submit`, `reset` |
| `ReturnPanel.vue` | return | daftar + centang + outcome/kondisi/foto + submit berurutan | `done` |
| `RenewPanel.vue` | renew | daftar + hari + alasan | `done` |
| `RequestInbox.vue` | requests | inbox 3 jenis + setujui/tolak | — |
| `HistoryPanel.vue` | history | riwayat anggota | — |
| `MemberSearchPanel.vue` | sebelum anggota dipilih | cari anggota | `select` |
| `MemberContextBar.vue` | setelah dipilih | identitas + kuota + peringatan | `clear` |

### 2.15 Halaman lain yang menyentuh eksemplar

| Halaman | Bagian | Kaitan eksemplar |
|---|---|---|
| `/dashboard` | Kartu operasional "Eksemplar perlu tindakan" → `/copies?attention=investigation`; kartu "Kesiapan rollout eksemplar" → `/copies/readiness` | deep-link |
| `/books` | tombol ikon **"Eksemplar per judul"** per baris (butuh `copies.view`) → `/copies?book_id=X` | filter terpasang |
| `/locations` | kolom **Eksemplar** (`copies_count`) per rak, KPI "Eksemplar Ditempatkan", peringatan "rak nonaktif tidak muncul di dropdown registrasi eksemplar", konfirmasi toggle aktif | master lokasi yang dipakai registrasi |
| `/members` | (tidak langsung) | sumber anggota untuk sirkulasi |

---

## 3. Mobile Android — Peta Layar

### 3.1 Struktur navigasi

`Navigation.kt` — satu `NavHost` + `Scaffold` bottom nav 5 tujuan:

| Bottom nav | Route | Layar |
|---|---|---|
| Home | `home` | `HomeScreen` |
| Jelajah | `catalog` | `CatalogScreen` |
| Notifikasi | `notification` | `NotificationScreen` (badge unread) |
| Riwayat | `history` | `HistoryScreen` |
| Profil | `profile` | `ProfileScreen` |

Layar non-tab yang relevan: `book_detail/{bookId}`, `qr_scanner?mode={mode}`, `fine_payment?borrowingId=`, `fine_payment_history`, + seluruh layar Social Reading (di luar cakupan eksemplar).

**Titik masuk ke scanner (semua memanggil `Screen.QRScanner.createRoute(mode)`):**

| Asal | Mode yang dikirim |
|---|---|
| `HomeScreen` tombol QR | `CHECK_BOOK` |
| `CatalogScreen` tombol QR | `CHECK_BOOK` |
| `HistoryScreen` tombol QR + tombol "Kembalikan" per pinjaman | `CHECK_BOOK` / `REQUEST_RETURN` |
| `ProfileScreen` | tidak ada |

### 3.2 PAGE `QRScannerScreen` — pusat interaksi eksemplar di mobile

**Header judul berganti sesuai mode:** "Cek Buku" / "Ajukan Pinjam" / "Ajukan Kembali" / "Ajukan Perpanjangan".

**Bagian:**

| SEC | Isi |
|---|---|
| A | TopAppBar: judul mode + tombol back + toggle lampu (flashlight) |
| B | **Pemilih mode** (chip) — pengguna boleh berganti mode tanpa keluar |
| C | `CameraQrScanner` (kamera + overlay bidik) |
| D | Overlay hasil (`ScanResultOverlay`) — 5 varian `ScanResultState` |
| E | Aksi: **Konfirmasi**, **Buka Riwayat**, **Tutup (dismiss)**, **Scan lagi (reset)** |

**Enum `ScanMode` (4):**

| Mode | Perilaku setelah scan |
|---|---|
| `CHECK_BOOK` | read-only: eligibility → tampil buku + `loanable` + alasan; **tanpa aksi tulis** |
| `REQUEST_BORROW` | wajib QR **eksemplar** (`copy.copyCode != null`); bila QR judul → error "Butuh QR Eksemplar… Kode judul hanya untuk melihat detail"; bila `!loanable` → error dengan `reasonText` |
| `REQUEST_RETURN` | eligibility → `can_request_return` + `active_borrowing_id` → cari pinjaman → overlay konfirmasi; **fallback QR judul lama** (cari buku via `find-by-qr` lalu pinjaman aktif per `book_id`) |
| `REQUEST_EXTENSION` | eligibility → `can_request_extension` → konfirmasi; fallback QR judul juga (dengan cek `canExtend`) |

**5 varian `ScanResultState` dan yang ditampilkan:**

| Varian | Dipakai mode | Tampilan | Tombol |
|---|---|---|---|
| `BookFound(book, qrData, copyCode?, loanable, reasonText?)` | CHECK_BOOK, REQUEST_BORROW | kartu buku + badge loanable + alasan | Konfirmasi (borrow) / Buka Riwayat / Scan lagi |
| `BorrowingFound(borrowing, book)` | REQUEST_RETURN, REQUEST_EXTENSION | kartu pinjaman (judul, jatuh tempo) | Konfirmasi / Scan lagi |
| `Success(title, message)` | setelah aksi | pesan sukses | Buka Riwayat / Scan lagi |
| `Error(title, message)` | semua | pesan gagal | Tutup / Scan lagi |
| `LoginData(email, password)` | — | **sisa fitur QR-login yang sudah dihapus (A-01)** — mati | — |

**⚠️ Temuan M-1:** mode `REQUEST_BORROW` menuntut QR eksemplar, tetapi `CHECK_BOOK` menerima QR judul. Pengguna yang memindai buku tanpa label eksemplar di mode pinjam mendapat error, sementara di mode cek berhasil — dua hasil untuk QR yang sama.

**⚠️ Temuan M-2:** fallback QR judul hanya ada di mode RETURN & EXTENSION, tidak di BORROW (dengan alasan desain, tetapi pesan errornya tidak menjelaskan mengapa).

### 3.3 `QrScannerViewModel` — alur internal

```
processQrCode(qrData, mode)
  ├─ parse JSON → deteksi type=member → error "QR Code Salah"
  ├─ CHECK_BOOK   → eligibility → BookFound
  ├─ REQUEST_BORROW → eligibility → wajib copyCode & loanable → BookFound
  ├─ REQUEST_RETURN → eligibility → canRequestReturn → findBorrowingById
  │                   └─ fallback: findBookFromQr → findActiveBorrowingForBook
  └─ REQUEST_EXTENSION → sama, cek canExtend

confirmAction()  (tombol Konfirmasi di overlay)
  ├─ REQUEST_BORROW  → borrowingRepository.requestBorrow(bookId, pendingCopyCode)
  │                    ├─ sukses → Success("Peminjaman Berhasil!… tunggu konfirmasi petugas")
  │                    └─ gagal  → deteksi pesan "member aktif" → dialog "Belum Menjadi Member"
  ├─ REQUEST_RETURN  → requestReturn(borrowingId) → Success
  └─ REQUEST_EXTENSION → requestExtension(borrowingId, reason?) → Success
```

**Kondisi anggota:** semua mode menolak bila bukan member aktif (dialog khusus + ajukan member di profil).

### 3.4 PAGE `BookDetailScreen` — ketersediaan & pinjam tanpa scan

**Bagian yang menyentuh eksemplar:**

| SEC | Isi | Sumber |
|---|---|---|
| Availability badge | pill hijau/merah: **"Tersedia • X dari Y eksemplar"** (bila `copiesTotal > 0`) atau "Tersedia • X Stok" (legacy), atau "Tidak Tersedia" | `copies_availability` dari `GET /mobile/catalog/books/{id}` (agregat `total`, `available`, `maintenance`, `by_location`) |
| Tombol **Pinjam Buku** | disabled + abu-abu bila `!isAvailable`; teks berubah "Tidak Tersedia" | `effectiveAvailable` |
| Dialog konfirmasi pinjam | durasi pinjaman + tanggal jatuh tempo | member service |
| Dialog "Perlu Menjadi Member" | bila bukan member aktif | — |

⚠️ M-3: pinjam dari sini **tanpa `copy_code`** → `requested_copy_code = null` → staf bebas memilih unit. Berbeda dengan pinjam via scan (unit disarankan). Tidak ada penjelasan ke pengguna.

⚠️ M-4: badge memakai **dua rumus berbeda** tergantung keberadaan data eksemplar (`X dari Y` vs `X Stok`) — pengguna bisa melihat angka yang tidak konsisten antar buku.

### 3.5 PAGE `HistoryScreen` — pinjaman anggota & eksemplar yang dipegang

| SEC | Isi |
|---|---|
| TAB | Daftar aktif / Riwayat selesai |
| Baris pinjaman | judul, status, jatuh tempo, `copy_code` (dari `bookCopy`), `can_extend` |
| Aksi per baris | **Ajukan Pengembalian** (dialog konfirmasi "Serahkan buku ke petugas") → `REQUEST_RETURN` scan **atau** langsung `requestReturn`; **Perpanjang** (dialog: buku, jatuh tempo, "+7 hari", alasan wajib) |
| Aksi lain | Buka pembayaran denda (`fine_payment?borrowingId`) |

⚠️ M-5: tombol "Kembalikan" di baris langsung mengajukan `requestReturn` **tanpa** eksemplar; tombol scan (QR) mengajukan **dengan** eksemplar. Dua jalur ke status `waiting_return` yang sama.

### 3.6 Apa yang TIDAK ada di mobile (penting untuk ekspektasi)

| Fitur | Status |
|---|---|
| Daftar semua eksemplar / cari per kode | ❌ |
| Detail satu eksemplar (kondisi, label, riwayat) | ❌ |
| Laporkan unit hilang/rusak dari sisi anggota | ❌ |
| Melihat lokasi rak unit | ❌ (hanya kode lokasi di eligibility) |
| Melihat kondisi unit sebelum meminjam | ❌ (disembunyikan sengaja) |
| Notifikasi "unit Anda siap diambil" | ⚠️ lewat notifikasi umum, bukan khusus eksemplar |

---

## 4. Alur Lengkap & Kompleks (Lintas UI, Semua Kondisi)

Format tiap flow: **Pemicu → langkah bernomor (Aktor · UI · API · efek) → tabel cabang kondisi → state akhir**.

---

### F-01 — Buku baru datang: dari judul ke "siap dipinjam"

**Pemicu:** pengadaan buku baru (5 salinan).

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | book_manager | `/books` → buat judul | `POST /books` | `books` baru, `stock` awal |
| 2 | book_manager | `/copies/new` → cari judul → isi jumlah 5, lokasi, kondisi `good`, sumber `purchase` | `POST /copies/bulk` | 5× `book_copies` (`pending_label`, label `pending`), event `registered` ×5, `books.stock`=5 |
| 3 | book_manager | banner hasil: 5 chip kode | — | — |
| 4 | book_manager | `/copies/labels` → filter "Belum dicetak" → pilih 5 → Pratinjau | `POST /copies/labels/preview` | modal 5 stiker 80×50 |
| 5 | book_manager | **Cetak** (window.print) | — | fisik dicetak |
| 6 | book_manager | **Tandai Tercetak** | `POST /copies/labels/mark-printed` | `label_status=printed`, event `label_printed` ×5 |
| 7 | staf | tempel stiker di 5 buku | — | — |
| 8 | staf | `/copies/scan` mode **Verifikasi Label** → scan unit 1 → tombol Verifikasi | `POST /copies/{id}/transition {verify_label}` | unit → `available`, label → `applied` |
| 9 | staf | ulangi langkah 8 untuk 4 unit | ×4 | semua `available` |

**Cabang kondisi:**

| Kondisi | Terjadi apa | Di UI mana terlihat |
|---|---|---|
| Stiker belum dicetak tapi sudah diverifikasi | tombol Verifikasi tidak muncul; hint amber "Stiker belum dicetak. Buka tab Label…" | `/copies/scan` |
| Unit lupa diverifikasi | tetap `pending_label` → tidak muncul di katalog (`available_stock` legacy menghitungnya); muncul di chip "Belum berlabel" & halaman Kesiapan | `/copies`, `/copies/readiness` |
| Cetak gagal (printer mati) tapi "Tandai Tercetak" sudah ditekan | label `printed` tapi fisik kosong → saat scan, mode verify tetap bisa jalan (stiker dianggap terpasang) → **data melenceng dari fisik** | tidak ada penanda; hanya ketahuan saat opname |
| Judul sudah punya 9999 unit | 422 `COPY_SEQ_EXHAUSTED` setelah submit | banner error di `/copies/new` |
| Lokasi dinonaktifkan saat form terbuka | 422 `LOCATION_NOT_FOUND` | banner error |
| Kegagalan di tengah batch (mis. duplikat seq) | seluruh batch rollback (all-or-nothing) | banner error; tidak ada unit setengah jadi |

**State akhir normal:** 5 unit `available` + `applied`, `books.stock`=5, siap dipinjam.

---

### F-02 — Stiker rusak / salah tempel → cetak ulang

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | staf | `/copies/labels` → filter "Stiker rusak" | `GET /copies/labels` | unit `damaged` muncul |
| 2 | staf | pilih → Pratinjau → Cetak → Tandai Tercetak | `mark-printed` | `label_status=printed`, event **`label_reprinted`** |
| 3 | staf | tempel ulang → `/copies/scan` verify | `verify_label` | label → `applied` |

**Cabang:**
- Stiker rusak pada unit `on_loan` → label masih bisa dicetak ulang (tidak ada guard status) ✔.
- Stiker rusak pada unit `retired` → `mark-printed` melewatinya (`skipped[]`, alasan `COPY_RETIRED`) — UI menampilkan jumlah dilewati tanpa rincian ⚠️.
- Salah tempel ke buku lain → tidak ada mekanisme "rebind"; harus `retire` + registrasi baru.

---

### F-03 — Anggota meminjam lewat scan (mobile) → staf menyerahkan buku

**Pemicu:** anggota di depan rak, memindai unit.

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | anggota | `QRScannerScreen` mode **Ajukan Pinjam** → scan | `POST /mobile/copies/eligibility` | overlay `BookFound` + badge loanable |
| 2 | anggota | tekan **Konfirmasi** | `POST /mobile/borrowings/request {book_id, copy_code}` | `borrowings` `pending` + `requested_copy_code` |
| 3 | anggota | overlay `Success` "…tunggu konfirmasi petugas" → **Buka Riwayat** | — | `HistoryScreen` menampilkan status pending |
| 4 | kasir | `/circulation` mode **Pengajuan** → badge merah → baris peminjaman anggota tsb. | `GET /confirmations` | baris dengan `copy_code` yang dipindai anggota |
| 5 | kasir | ambil unit fisik, pindah mode **Peminjaman** → pilih anggota → scan unit | `POST /copies/lookup` | masuk keranjang |
| 6 | kasir | **Submit** (idempotency key) | `POST /borrowings/checkout` | `borrowings` `active`, `book_copy_id` terisi, unit → `on_loan` |
| 7 | anggota | `HistoryScreen` → status aktif + `copy_code` | `GET /mobile/borrowings/active` | — |

**Cabang kondisi:**

| Kondisi | Hasil | Pesan UI |
|---|---|---|
| Unit `on_loan` saat discan | eligibility `loanable=false` | "Tidak Bisa Dipinjam — Sedang dipinjam" |
| Anggota punya denda | `MEMBER_HAS_FINES` | "Anda memiliki denda yang belum dibayar" |
| Kuota habis | `QUOTA_EXCEEDED` | "Batas peminjaman Anda sudah tercapai" |
| Sudah meminjam judul yang sama | `ALREADY_BORROWED_TITLE` | — |
| Bukan member aktif | dialog "Perlu Menjadi Member" + ajukan member | — |
| Staf menyerahkan unit **berbeda** dari yang dipindai | checkout tetap sukses; `requested_copy_code` diabaikan; anggota melihat kode berbeda di riwayat ⚠️ | tidak ada peringatan di kedua sisi |
| Dua staf memproses anggota sama bersamaan | lock `books`→`members` + validasi ulang dalam lock; yang kedua gagal kuota/stok | banner error di summary |
| Anggota membatalkan (mode Pengajuan → Tolak, alasan ≥3) | `borrowings` `cancelled` | — |

---

### F-04 — Anggota meminjam lewat detail buku (tanpa scan)

| # | Aktor | UI | API |
|---|---|---|---|
| 1 | anggota | `BookDetailScreen` → badge "Tersedia • 2 dari 5 eksemplar" | `GET /mobile/catalog/books/{id}` |
| 2 | anggota | **Pinjam Buku** → dialog (durasi, jatuh tempo) → **Ya, Pinjam** | `POST /mobile/borrowings/request {book_id}` |
| 3 | kasir | `/circulation` → Pengajuan → Setujui (pilih kondisi `good`) | `POST /confirmations/{id}/approve` |

**Bedanya dengan F-03:** `requested_copy_code = null`; `confirmLoan()` memilih unit otomatis (`copy_seq` terkecil yang `available`+loanable) **di dalam lock**. Anggota tidak pernah tahu unit mana yang akan diterima.

**Cabang:** stok habis di antara langkah 1→2 → tombol sudah disabled; stok habis di antara 2→3 → `confirmLoan` gagal validasi ulang → 422 di RequestInbox.

---

### F-05 — Pinjam langsung di meja (multi unit, tanpa pengajuan)

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | kasir | `/circulation` mode Peminjaman → cari anggota | `GET /members?search`, `GET /members/{id}`, riwayat pinjaman | MemberContextBar: kuota x/y |
| 2 | kasir | scan unit A, B, C (3×) | `POST /copies/lookup` ×3 | 3 baris keranjang |
| 3 | kasir | **Kirim** | `POST /borrowings/checkout` (1 panggilan, maks 10 item, `Idempotency-Key`) | 3 `borrowings` `active` + `loan_batch_id`, 3 unit → `on_loan` |
| 4 | kasir | Receipt: batch, jatuh tempo, 3 unit | — | keranjang dikosongkan |

**Cabang kondisi scan (matriks lengkap):**

| Kondisi saat scan | Pesan di UI | Keranjang? |
|---|---|---|
| anggota belum dipilih | "Pilih anggota terlebih dahulu." | ❌ |
| kode tak dikenal (404) | "Kode eksemplar tidak dikenali. Periksa label atau ketik ulang." | ❌ |
| kode = QR **judul** | "Kode eksemplar tidak dikenali…" (hasil `type=book` → `copy=null`) | ❌ |
| unit sudah di keranjang | "Eksemplar X sudah ada di keranjang." | ❌ |
| status `on_loan`/`maintenance`/`pending_label`/`lost`/`retired` | "Eksemplar X tidak dapat dipinjam (sedang dipinjam/dalam pemeliharaan/label belum diverifikasi/dilaporkan hilang/sudah dikeluarkan dari koleksi)." | ❌ |
| unit sedang dipinjam **anggota yang sama** | "Eksemplar X sedang dipinjam anggota ini." | ❌ |
| kondisi `poor` | masuk keranjang **dengan peringatan amber** "Kondisi kurang — periksa fisik sebelum diserahkan." | ✔ |
| anggota nonaktif / diblokir denda / kuota penuh | scan lolos, tapi tombol Kirim disabled dengan `blockedReason` | ✔ (terjebak) |
| `ENFORCE_CHECKOUT=true` dan item tanpa `copy_code` | 422 (tidak terjadi lewat UI ini) | — |

**Cabang submit:**
- Item berisi kode yang di antara scan & submit sudah dipinjam orang lain → backend menolak item itu; **respons per item tidak ditampilkan per baris** — hanya error pertama sebagai banner ⚠️.
- Klik Kirim dua kali → idempotency key sama → backend mengembalikan `replay=true`, UI menampilkan receipt "Checkout sebelumnya dikembalikan (idempotent)".
- Jaringan putus saat submit → banner error; keranjang **tidak hilang** → staf bisa ulang (idempoten).

---

### F-06 — Pengembalian normal (kembali baik)

**Pemicu:** anggota datang ke meja membawa buku (atau sudah menekan "Ajukan Pengembalian" di mobile).

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | kasir | `/circulation` mode **Pengembalian** → cari anggota | member + riwayat | daftar pinjaman aktif |
| 2a | kasir | **scan unit** yang dikembalikan | `POST /copies/lookup` | baris tercentang otomatis; jika status `waiting_return`, outcome otomatis `returned_good` |
| 2b | kasir | (alternatif) centang manual baris | — | — |
| 3 | kasir | biarkan "Kembali baik" + kondisi `good` | — | — |
| 4 | kasir | **Terima pengembalian (1)** | `POST /borrowings/{id}/checkin {outcome, condition, photos[]}` | `borrowings` → `returned`; denda keterlambatan dibuat bila telat; unit → `available` (event `returned`) |
| 5 | kasir | receipt hijau: kode, judul, **denda Rp** (bila ada), total | — | — |

**Cabang kondisi:**

| Kondisi | Perilaku UI | Hasil backend |
|---|---|---|
| Scan unit milik **anggota lain** (sedang `on_loan`) | "Eksemplar X tidak sedang dipinjam anggota ini." | tidak ada perubahan |
| Scan unit yang **tidak sedang dipinjam** | "Eksemplar X bukan pinjaman aktif anggota ini." | — |
| Scan unit yang tidak tercatat `book_copy_id`-nya (pinjaman legacy) | tidak cocok dengan daftar → pesan "bukan pinjaman aktif" ⚠️ | staf harus centang manual |
| Pengembalian ganda (unit sudah `returned`) | banner error per baris; **loop berhenti** di error pertama, sisa baris tak diproses ⚠️ | 409 `DOUBLE_RETURN` |
| Ada denda keterlambatan | muncul di receipt, bukan pemblokiran | `fine_cases` baru |
| Kondisi `fair` | masih dihitung `returned_good` → unit `available` | — |

---

### F-07 — Pengembalian rusak → otomatis pemeliharaan + foto bukti

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | kasir | mode Pengembalian → centang/scan unit | — | — |
| 2 | kasir | Hasil = **Kembali rusak**, Kondisi = `poor` atau `damaged` | — | — |
| 3 | kasir | **Tambah bukti foto** (1–5, JPG/PNG/WEBP ≤2 MB) | `POST /copies/evidence` | `path` disimpan di baris |
| 4 | kasir | Terima pengembalian | `POST /borrowings/{id}/checkin` | pinjaman `returned`; denda kerusakan (bila aturan ada); unit → **`maintenance`** (event `returned`) |
| 5 | kasir | (manual) `/copies/maintenance` → **Kasus Baru** → scan kode → deskripsi ≥5 → severity → Simpan | `POST /maintenance` | kasus `reported`; unit otomatis `send_to_maintenance` (sudah `maintenance` → transisi dilewati karena status tidak cocok ⚠️) |
| 6 | book_manager | **Nilai** → severity + tindakan + estimasi | `PUT /maintenance/{id} {assess}` | `assessed` |
| 7 | pic | **Mulai** | `{start}` | `in_progress`, `started_at` |
| 8 | book_manager | **Selesaikan** → ✔ Layak + kondisi akhir `good` + biaya aktual | `POST /maintenance/{id}/complete` | kasus `completed`; unit → `available` (event `maintenance_completed`) |

**Cabang kondisi:**

| Kondisi | Hasil |
|---|---|
| outcome `returned_damaged` tapi **tidak ada foto** | 422 `EVIDENCE_PHOTO_REQUIRED` — UI tidak memblokir sebelumnya ⚠️ (error baru muncul setelah submit, dan **sisa baris tercentang tidak diproses**) |
| foto diunggah tapi `copies.status.update` tidak dimiliki | input foto disembunyikan → submit pasti gagal bila rusak ⚠️ |
| unit `available`+`damaged` (via override) dipinjam lalu kembali `good` | unit kembali `available` normal |
| kasus pemeliharaan **tidak dibuat** (staf lupa) | unit tertahan `maintenance` tanpa kasus; hanya terlihat di detail/daftar unit |
| staf menekan "Selesai Pemeliharaan" di `/copies/:id` alih-alih di papan kasus | unit → `available` **tanpa** menutup kasus; kasus tetap `in_progress` ⚠️ (U-13) |

---

### F-08 — Pengembalian dinyatakan HILANG

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | kasir | mode Pengembalian → centang unit | — | — |
| 2 | kasir | Hasil = **Hilang** → kondisi otomatis terkunci `damaged` | — | — |
| 3 | kasir | Terima pengembalian | `POST /borrowings/{id}/checkin {outcome:'lost', condition:'damaged'}` | pinjaman `returned`; **denda penggantian** dibuat; unit → **`lost`** (`lost_reported_at` diisi) |
| 4 | kasir | receipt menampilkan denda besar | — | — |

**Cabang:**
- Foto **tidak diminta** untuk kehilangan (keputusan D-07: bukti = berita acara) — UI konsisten.
- `books.stock` turun otomatis (observer mengecualikan `lost`).
- Anggota membayar denda via mobile (`fine_payment`) → webhook → denda lunas; unit **tetap `lost`** sampai ditemukan fisik.
- Unit ternyata ketemu minggu depan → `/copies/:id` → **Tandai Ditemukan** (wajib kondisi) → `available`; `lost_reported_at` dikosongkan (event `found`). Denda yang sudah dibayar **tidak otomatis dikembalikan** ⚠️.
- Atau unit tidak pernah ketemu → **Retire Eksemplar** (alasan ≥30 + ketik kode) → `retired` + notifikasi ke admin & book_manager.

---

### F-09 — Perpanjangan: dua jalur

**Jalur A — anggota mengajukan (mobile):**

| # | Aktor | UI | API |
|---|---|---|---|
| 1 | anggota | `HistoryScreen` → baris pinjaman → **Perpanjang** → dialog (jatuh tempo sekarang, "+7 hari", alasan wajib) → Ajukan | `POST /mobile/borrowings/{id}/extend` |
| 2 | kasir | `/circulation` → **Pengajuan** → tab Perpanjangan → **Setujui** | `POST /extensions/{id}/approve` |
| 3 | sistem | — | `due_date` +7; `extension_requests` → `approved` |

**Jalur B — staf memperpanjang langsung:**

| # | Aktor | UI | API |
|---|---|---|---|
| 1 | kasir | mode **Perpanjangan** → pilih pinjaman → hari (1–90) + alasan → submit | `POST /borrowings/{id}/extend` |
| 2 | sistem | — | `due_date` +N; `extension_requests` dibuat **sudah `approved`** ("Perpanjangan langsung oleh petugas"); unit → event `loan_extended` |

**Cabang:**
- Sudah terlambat → mobile menolak ("Buku yang sudah terlambat tidak dapat diperpanjang"); staf jalur B **boleh** memperpanjang pinjaman `overdue` ⚠️ (aturan beda).
- Batas perpanjangan tercapai (default 2) → 422 di kedua jalur.
- Ada pengajuan pending lain → mobile menolak; jalur B tidak memeriksanya (menimpa? tidak — jalur B membuat record baru `approved`) ⚠️.
- Unit tetap `on_loan` di semua jalur ✔.

---

### F-10 — Stock opname rak A-01 (alur penuh + semua kondisi)

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | admin | `/copies/inspections` → **Buat Sesi** → nama "Opname Rak A — Jan", cakupan **Per lokasi rak** = A-01, tanggal hari ini | `POST /inspection-sessions` | sesi `draft` (tanggal hari ini) |
| 2 | admin | buka sesi → **Mulai Sesi** | `POST .../start` | `in_progress`, `started_at` |
| 3 | petugas | keliling rak; untuk tiap unit: ketik/scan kode → Hasil **Ditemukan** → **Catat** | `POST .../scan` | baris `copy_inspections` dibuat/diperbarui; `last_inspected_at` belum diisi |
| 4 | petugas | unit tidak ada di rak → ketik kode → Hasil **Tidak ditemukan** → Catat | idem | baris `not_found` |
| 5 | petugas | unit rusak → Hasil **Rusak** + Kondisi `poor` | idem | baris `damaged` + `changeCondition` (turun → OK) |
| 6 | petugas | unit kondisinya membaik → Kondisi `good` | idem | **403** `CONDITION_UPGRADE_FORBIDDEN` (kasir) ⚠️ |
| 7 | petugas | scan ulang unit yang tadi salah catat | idem | `updateOrCreate` → baris **ditimpa** ✔ |
| 8 | admin | **Selesaikan** → catatan penutup | `POST .../complete` | status `completed_with_gaps`; `last_inspected_at` diisi untuk found+damaged; unit `not_found` di sesi ini **dan** sesi sebelumnya → `needs_investigation=true` |

**Cabang kondisi:**

| Kondisi | Hasil |
|---|---|
| Scan saat sesi belum `in_progress` | form disembunyikan (UI) + 409 backend |
| Scan unit `retired` | 422 `COPY_RETIRED` |
| Scan unit di rak lain (di luar cakupan) | 422 `COPY_OUT_OF_SCOPE` |
| Cakupan `custom` | **diterima untuk semua unit** (backend = all) ⚠️ |
| Sesi ditinggal semalam | tetap `in_progress` — bisa dilanjutkan kapan pun |
| Unit `on_loan` discan | **diterima** sebagai `found` ✔ (unit ada, hanya sedang dipinjam) |
| Dua petugas memindai bersamaan | aman: lock sesi per scan, baris per (session, copy) unique |
| Sesi >100 unit | tabel hasil terpotong (per_page=100) ⚠️ |
| Petugas lupa mengembalikan pilihan Hasil ke `found` | baris berikutnya salah tercatat `not_found` ⚠️ (U-23) |
| Sesi dibatalkan? | **tidak ada mekanisme** — hanya selesai |

---

### F-11 — Unit hilang dua opname → investigasi → keputusan

| # | Aktor | UI | API | Efek |
|---|---|---|---|---|
| 1 | sistem | saat `complete` sesi ke-2 | — | `needs_investigation=true`, `investigation_opened_at=now()` |
| 2 | admin | `/dashboard` kartu "Eksemplar perlu tindakan" → klik | — | `/copies?attention=investigation` |
| 3 | admin | buka detail unit → cek riwayat (dua `not_found`? sebenarnya event `inspected` tidak pernah ditulis ⚠️) | `GET /copies/{id}/history` | riwayat hanya memuat perubahan kondisi, bukan hasil opname |
| 4a | admin | **Laporkan Hilang** (alasan ≥5) | `POST /report-lost` | unit → `lost` |
| 4b | admin | atau **Retire** (alasan ≥30 + kode) | `POST /retire` | unit → `retired` + notifikasi |
| 5 | staf | unit ketemu → **Tandai Ditemukan** + kondisi | `POST /resolve-found` | unit → `available` |

⚠️ **U-38:** hasil opname (`not_found`) tidak menghasilkan event `inspected` pada riwayat unit; penyebab investigasi tidak bisa ditelusuri dari detail unit — hanya dari daftar sesi.

---

### F-12 — Rekonsiliasi: dua arah koreksi

**Kasus over (stok > salinan):** `stock`=5, salinan aktif=3.
1. `/copies/reconcile` → baris judul, selisih **+2**, badge "Stok berlebih".
2. Koreksi → tindakan default **"Daftarkan salinan kekurangan"** → alasan ≥10 → Terapkan.
3. Backend: buat **2 unit baru** `pending_label` (source `reconciliation`, maks 100) → `books.stock` kembali 5 via observer.
4. Notice: "2 salinan baru didaftarkan (pending label)." → lanjut ke alur label (F-01 langkah 4+).

**Kasus under (stok < salinan):** `stock`=3, salinan aktif=5.
1. Baris judul, selisih **−2**, badge "Cache terlalu rendah".
2. Koreksi → default **"Koreksi cache stok ke jumlah salinan"** → alasan → Terapkan.
3. Backend: `books.stock` 3 → 5. Tidak ada unit dibuat/dihapus.
4. Notice: "Cache stok dikoreksi 3 → 5."

**Cabang:**
- Alasan <10 → diblokir di klien ✔.
- Tidak ada drift lagi saat submit → 422 `NO_DRIFT` / `NO_MISSING_UNITS`.
- Kekurangan >100 → hanya 100 dibuat; sisa tetap drift ⚠️ (UI tidak menjelaskan).
- ⚠️ **U-39:** kasus "under" sebenarnya bisa berarti **2 unit fisik hilang**; satu-satunya tindakan yang ditawarkan UI adalah menaikkan angka cache — tidak ada pintasan ke `report_lost`/retire dari sini.

---

### F-13 — Retire manual & koreksi admin (jalur darurat)

**Retire dari detail:**
1. `/copies/:id` → **Retire Eksemplar** → alasan ≥30 → ketik `copy_code` → Konfirmasi.
2. `POST /retire` → `retired` + `retired_at` + `retired_reason`; event `retired`; **notifikasi staf** ke admin & book_manager; `books.stock` turun.
3. Setelahnya: semua aksi ditolak (`CopyTransitionException::terminal`); tombol aksi hilang dari UI; unit masih tampil di daftar dengan badge abu-abu.

**Koreksi admin (override):**
1. `/copies/:id` → **Koreksi Manual (Admin)** → status tujuan (apa pun kecuali pilihan yang sama) + kondisi opsional + alasan ≥10 + ketik kode.
2. `POST /override` → event `manual_correction`.
3. ⚠️ Tidak ada batasan matriks: admin bisa memindahkan unit `on_loan` → `available` **tanpa menutup pinjaman** → data pinjaman menggantung (pinjaman tetap `active` dengan unit yang "tersedia").

---

### F-14 — Kondisi darurat: data tidak sinkron & cara merapikannya

| Gejala | Penyebab umum | Obat di UI | Sisa risiko |
|---|---|---|---|
| Katalog bilang tersedia, rak kosong | checkout legacy tanpa unit / unit hilang tak dicatat | opname → `not_found` ×2 → investigasi → `report_lost` | butuh 2 siklus opname |
| Katalog bilang habis, rak penuh | `books.stock` terlalu rendah (backfill kurang) | `/copies/reconcile` → `sync_cache` | — |
| Unit `available` tapi ada pinjaman aktif | override admin (F-13) / `correct_return` ganda | koreksi manual balik ke `on_loan` + tutup pinjaman manual | tidak ada alat khusus |
| Kasus pemeliharaan selesai, unit masih `maintenance` | complete `layak=false` tanpa retire / cancel | "Selesai Pemeliharaan" di detail (U-13) — tanpa validasi | kasus & unit tidak saling tahu |
| Label `printed` tapi fisik kosong | mark-printed tanpa cetak (U-8) | reprint + tempel | — |
| Anggota melihat `copy_code` berbeda dari buku yang dibawa | staf menyerahkan unit lain (F-03) | tidak ada; jelaskan manual | kepercayaan anggota |

---

### F-15 — Mobile: semua jalur gagal (matriks pesan)

| Kondisi | Overlay | Judul | Pesan |
|---|---|---|---|
| QR member dipindai | Error | QR Code Salah | "Ini adalah QR Code member, bukan buku…" |
| QR judul di mode Pinjam | Error | Butuh QR Eksemplar | "…pindai QR pada label eksemplar. Kode judul hanya untuk melihat detail." |
| Unit `on_loan` | Error | Tidak Bisa Dipinjam | reasonText ("Sedang dipinjam") |
| Unit `maintenance` | Error | Tidak Bisa Dipinjam | "Eksemplar sedang diperbaiki" |
| Unit `pending_label` | Error | Tidak Bisa Dipinjam | "Eksemplar belum siap dipinjam" |
| Unit `lost`/`retired` | Error | Tidak Bisa Dipinjam | "dinyatakan hilang" / "sudah tidak digunakan" |
| Bukan member aktif | Error | Belum Menjadi Member | "Akun Anda masih mode pengguna umum…" |
| Pinjam sukses | Success | Peminjaman Berhasil! | "…tunggu konfirmasi petugas" |
| Return: bukan pinjaman anggota | Error | Bukan Peminjaman Anda | "Eksemplar ini tidak terkait peminjaman aktif Anda." |
| Return: data pinjaman gagal dimuat | Error | Transaksi Tidak Ditemukan | "…Coba muat ulang Riwayat." |
| Extend: tidak memenuhi syarat | Error | Tidak Dapat Diperpanjang | "…mungkin terlambat atau sudah mencapai batas." |
| Extend fallback QR judul, tidak `canExtend` | Error | Tidak Dapat Diperpanjang | versi judul |
| Tidak ada pinjaman aktif untuk judul | Error | Tidak Ada Peminjaman | "Anda tidak memiliki peminjaman aktif untuk buku…" |
| Kode tak dikenal (404) | Error | (pesan API) | "Eksemplar tidak ditemukan" |
| Token kedaluwarsa / offline | Error | Gagal Memproses | pesan exception |

---

### F-16 — Satu hari kerja kasir (urutan nyata, gabungan semua flow)

```
09:00  /circulation → Pengajuan (badge 3) → setujui 2 pinjaman, tolak 1
09:20  mode Peminjaman → anggota A: scan 3 unit → kirim → receipt
09:35  mode Pengembalian → anggota B: scan 2 unit → 1 baik, 1 rusak+foto → terima (denda telat muncul)
10:00  mode Pengembalian → anggota C: 1 unit dinyatakan HILANG → denda penggantian
10:15  /copies/maintenance → Kasus Baru (unit rusak tadi) → Nilai → Mulai
11:00  mode Perpanjangan → anggota D: +7 hari
11:30  /copies/scan → verifikasi label 4 unit baru (dari registrasi pagi)
12:00  /copies/labels → cetak 4 stiker → tandai tercetak
13:00  /copies/inspections → sesi rak B → 40 unit → selesai (1 not_found)
14:00  /copies?attention=investigation → 1 unit → Laporkan Hilang
14:30  /copies/reconcile → 1 judul under → sync_cache
15:00  /copies/readiness → masih "Tahan" (3 unit belum berlabel)
```

**Total layar berbeda yang disentuh: 8. Total tab/bagian: ±20.** Inilah ukuran nyata beban operasional harian per staf — dasar untuk menilai apakah penyederhanaan (dokumen backend §11) perlu diprioritaskan.

---

## 5. Temuan UI Terkonsolidasi

Semua butir ⚠️ dari bagian 2–4, dikelompokkan menurut tingkat dampak.

### 5.1 Dampak tinggi (data bisa melenceng dari fisik)

| ID | Halaman | Masalah | Efek |
|---|---|---|---|
| U-8 | `/copies/labels` | Cetak dan "Tandai Tercetak" tidak terikat | label `printed` tanpa stiker fisik |
| U-13 | `/copies/:id` | "Selesai Pemeliharaan" memakai aksi generik, melewati validasi `layak`/`condition` | unit `available` sementara kasus masih `in_progress` |
| U-28 | `/copies/maintenance` | pesan sukses salah untuk `layak=false` non-retire; unit tetap `maintenance` | staf percaya unit sudah beres |
| U-12 | `/copies/:id` | dua tombol "Koreksi Manual" dengan perilaku berbeda; `to_status` diabaikan backend | hasil aksi ≠ yang dipilih staf |
| U-36 | `/copies/activity` | 5 dari 11 filter event memakai nilai yang salah → **0 hasil selamanya** | audit log tidak bisa dipakai |
| U-39 | `/copies/reconcile` | kasus "under" hanya menawarkan menaikkan cache, tidak ada pintasan ke `report_lost` | unit hilang tak pernah ditindak |
| M-4 | BookDetail | dua rumus badge ketersediaan (`X dari Y` vs `X Stok`) | angka tidak konsisten antar buku |
| U-19 | `/copies/inspections` | cakupan "Manual / bebas" sebenarnya = seluruh koleksi | sesi salah cakupan tanpa peringatan |

### 5.2 Dampak sedang (gesekan / error yang muncul belakangan)

| ID | Halaman | Masalah |
|---|---|---|
| U-1 | `/copies` | dua bar tab bersamaan, salah satu bilang "Aktivitas — segera" padahal tersedia |
| U-5 | `/copies/new` | opsi kondisi kosong bisa dikirim → 422 |
| U-9 | `/copies/labels` | pilih semua hanya 20 baris/halaman |
| U-11 | `/copies/labels` | tidak ada verifikasi setelah menempel stiker (harus pindah halaman) |
| U-14 | `/copies/:id` | naik kondisi tanpa peringatan role → 403 setelah submit |
| U-22 | opname run | tidak ada kamera (hanya teks) |
| U-23 | opname run | pilihan Hasil/Kondisi "menempel" antar scan → salah catat massal |
| U-25 | opname run | kondisi & lokasi yang dicatat tidak ditampilkan di tabel hasil |
| U-29 | `/copies/maintenance` | cancel tanpa validasi min 5 karakter di klien |
| M-5 | History | dua jalur pengembalian (tombol vs scan) tanpa penjelasan |
| F-05 | sirkulasi submit | error per item tidak ditampilkan per baris; loop berhenti di error pertama |
| F-07 | sirkulasi return | foto wajib backend tapi tidak divalidasi klien → 422 setelah submit |

### 5.3 Dampak rendah (kosmetik / teks)

| ID | Masalah |
|---|---|
| U-2 | modal detail menampilkan `created_at` sebagai "Diperoleh" |
| U-3 | teks "setelah modul label aktif" sudah usang |
| U-4 | reset form tidak mengosongkan pencarian buku |
| U-6 | riwayat scan sesi hilang saat reload |
| U-17 | riwayat detail menampilkan `event_type` mentah |
| U-18/U-30 | pencarian klien hanya pada halaman aktif (inspections & maintenance) |
| U-20 | sesi opname tidak bisa dibatalkan |
| U-24/U-26/U-27 | opname: 403 kondisi naik, tabel >100 terpotong, tak ada undo |
| U-31 | foto before/after pemeliharaan tidak ada di form |
| U-32 | tidak ada tanda unit sedang dipinjam saat membuat kasus |
| U-33/U-34/U-35 | rekonsiliasi: default tindakan otomatis, tanpa pratinjau dampak, batas 100 tak dijelaskan |
| U-37 | dua jalur persetujuan pinjaman (RequestInbox vs checkout) |
| U-38 | hasil opname tidak meninggalkan event di riwayat unit |
| M-1/M-2 | hasil scan berbeda per mode untuk QR yang sama; fallback hanya 2 mode |
| M-3 | pinjam via detail tanpa unit disarankan |

---

## 6. Analisis Friksi: Langkah Nyata per Tugas

| Tugas | Layar | Klik/ketikan | Bisa idealnya |
|---|---|---|---|
| Registrasi 5 unit | 1 | ±10 | 1 layar (sudah optimal) |
| Cetak + tandai + verifikasi 5 label | 3 | 5×(pilih+pratinjau+cetak+tandai) + 5×(scan+verifikasi) ≈ **25 aksi** | 1 halaman "batch": cetak→tandai→verifikasi massal |
| Pinjam 3 unit di meja | 1 | 1 cari anggota + 3 scan + 1 kirim = **5** | sudah optimal |
| Terima kembali 2 unit (1 rusak) | 1 | 2 scan + 2×(outcome+kondisi+foto) + 1 kirim ≈ **9** | ok, tapi foto wajib sebaiknya dicegah di klien |
| Buat kasus pemeliharaan dari unit rusak | 2 (sirkulasi → maintenance) | scan + 4 field + 3 tahap aksi ≈ **10** | otomatis dari check-in (usulan B4 backend) |
| Opname 40 unit | 1 | 40×(ketik+catat) ≈ **80** | kamera + hasil default "found" + auto-next |
| Menelusuri "kenapa unit ini hilang" | 3 (detail → activity → inspections) | banyak | event `inspected` + link dari unit ke sesi |

**Kesimpulan friksi:** tugas **operasional harian** (pinjam/kembali) sudah ramping; yang berat adalah **persiapan koleksi** (label) dan **audit** (opname/aktivitas) — persis area yang juga bermasalah secara data (U-8, U-36, U-38).

---

## 7. Cheat Sheet — "Siapa Meng-handle Apa" (satu tabel)

| Bagian UI | Meng-handle | Menulis kolom | Tidak meng-handle |
|---|---|---|---|
| `/copies` SEC G (chip) | pemfilteran cepat unit bermasalah | — | apa pun |
| `/copies` MOD detail | lihat ringkasan + 20 event | — | semua aksi |
| `/copies/new` | kelahiran unit | `book_copies` (+stock) | label, status selain lahir |
| `/copies/scan` TAB verify | kelahiran status `available` | `circulation_status`, `label_status` | pinjaman |
| `/copies/labels` | keberadaan stiker | `label_status` | kondisi, sirkulasi |
| `/copies/:id` SEC D | **semua** transisi satuan | status, kondisi, lokasi, catatan | checkout/checkin (harus lewat sirkulasi) |
| `/copies/inspections` | pembuatan sesi | `inspection_sessions` | isi sesi |
| opname run | pencatatan fisik | `copy_inspections`, kondisi, `last_inspected_at`, investigasi | status sirkulasi |
| `/copies/maintenance` | siklus perbaikan | `copy_maintenance`, status unit (delegasi) | label |
| `/copies/reconcile` | keselarasan angka | `books.stock` **atau** `book_copies` | kondisi unit |
| `/copies/activity` | keterlacakan | — | — |
| `/copies/readiness` | keputusan rollout | — | flag konfigurasi |
| `/circulation` borrow | peminjaman aktif | `borrowings`, unit → `on_loan` | label, kondisi (hanya membaca) |
| `/circulation` return | pengembalian + denda | `borrowings`, `fine_cases`, unit akhir | kasus pemeliharaan (tidak dibuat otomatis) |
| `/circulation` renew | perpanjangan | `borrowings.due_date`, `extension_requests` | status unit (tetap `on_loan`) |
| `/circulation` requests | keputusan atas pengajuan mobile | `borrowings`, `extension_requests`, unit | pemilihan unit eksplisit |
| mobile `QRScanner` | niat anggota (read + request) | `borrowings` (request saja) | **tidak ada** mutasi eksemplar |
| mobile `BookDetail` | ketersediaan judul | — | — |
| mobile `History` | status pinjaman + ajuan | request saja | — |

---

## 8. Rekomendasi UI (urutan kerja)

1. **Perbaiki 5 filter salah di `/copies/activity`** (U-36) — perubahan konstanta TS, 30 menit, dampak langsung ke audit.
2. **Ikat cetak↔tandai** (U-8): tombol "Tandai Tercetak" hanya aktif setelah pratinjau dibuka (flag sesi), atau gabungkan jadi satu aksi "Cetak & tandai".
3. **Satukan dua tombol koreksi** (U-12) — sisakan Override saja.
4. **Arahkan "Selesai Pemeliharaan" di detail ke endpoint `complete`** (U-13) atau sembunyikan bila ada kasus terbuka.
5. **Validasi klien untuk foto wajib & alasan minimum** (F-07, U-29) — cegah 422 setelah submit.
6. **Kamera di opname + default hasil `found` + auto-focus next** (U-22, U-23).
7. **Pratinjau dampak di rekonsiliasi** (U-34) + pintasan "laporkan hilang" untuk kasus under (U-39).
8. **Satu bar tab saja** (U-1) — hapus TAB lokal di `CopiesView`.
9. **Badge ketersediaan mobile satu rumus** (M-4) — selalu "X dari Y" bila data eksemplar ada.
10. Setelah itu, pertimbangkan usulan Paket A/B di dokumen backend — kebutuhan UI-nya sudah terpetakan di sini.

---

## 9. Lampiran

### 9.1 Peta file UI

```
web-staff-vite/src/
  router/index.ts                     ← 12 route eksemplar + sirkulasi
  components/layout/TheSidebar.vue    ← grup Koleksi/Layanan
  components/copies/CopySubNav.vue    ← 9 tab hub
  views/
    CopiesView.vue            (545)   Daftar + modal detail + notifikasi staf
    CopyRegistrationView.vue  (254)   Registrasi
    CopyScanView.vue          (410)   Scan + verifikasi label
    CopyLabelView.vue         (312)   Label + pratinjau cetak
    CopyDetailView.vue        (680)   Detail + 7 aksi + 5 modal
    CopiesInspectionsView.vue (323)   Daftar sesi opname
    CopyInspectionRunView.vue (316)   Jalankan opname
    CopiesMaintenanceView.vue (495)   Papan kasus + 2 modal
    CopiesReconcileView.vue   (270)   Drift + koreksi
    CopiesActivityView.vue    (162)   Log global (filter bug)
    CopiesReadinessView.vue   (251)   Konsol rollout
    CirculationView.vue       (508)   5 mode meja layanan
  components/circulation/
    CopyScanInput.vue (189) InlineCopyScanner.vue (84) CopyCameraScanner.vue (127)
    CheckoutBasket.vue (74) CheckoutSummary.vue (106) ReturnPanel.vue (362)
    RenewPanel.vue (200) RequestInbox.vue (333) HistoryPanel.vue (290)
    MemberSearchPanel.vue (136) MemberContextBar.vue (103)
  services/copyService.ts (696) borrowingService.ts memberService.ts

mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/
  ui/navigation/Navigation.kt                 ← bottom nav + semua route
  ui/screens/scanner/QRScannerScreen.kt       ← 4 mode + overlay hasil
  ui/viewmodel/QrScannerViewModel.kt          ← eligibility + confirmAction
  ui/screens/detail/BookDetailScreen.kt       ← badge ketersediaan + pinjam
  ui/screens/history/HistoryScreen.kt         ← ajuan kembali/perpanjang
  data/remote/ApiService.kt                   ← eligibility, find-by-qr
  data/remote/response/CopyEligibilityResponse.kt
```

### 9.2 Jumlah baris UI yang menyentuh eksemplar

| Area | Baris |
|---|---|
| 12 view eksemplar + sirkulasi | 4.655 |
| 11 komponen sirkulasi/copies | 1.984 |
| copyService.ts | 696 |
| Layar & VM mobile terkait | ±1.200 |
| **Total** | **±8.500 baris UI** untuk satu entitas domain |

### 9.3 Kaitan dengan dokumen lain

- Aturan bisnis di balik setiap guard: `docs/AUDIT-SISTEM-EKSEMPLAR.md` §4.
- Usulan penyederhanaan backend: dokumen yang sama §11 (Paket A/B/C).
- Desain cita-cita (22 dokumen): `docs/architecture/book-copy-management/`.

---

*Riwayat: v0.1 — peta UI webstaff (12 halaman, 11 komponen), mobile (6 layar), 16 flow lengkap dengan cabang kondisi, 39 temuan UI, analisis friksi, cheat sheet.*
