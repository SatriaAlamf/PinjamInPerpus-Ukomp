# 12 — WEB DASHBOARD SPECIFICATION

Status: **DESIGN ONLY.**
Basis: audit aktual `web-staff-vite/` (Vue 3.5 + TS + Vite rolldown + Pinia + Tailwind 3.4).

---

## 1. Kondisi Aktual yang Relevan

| Temuan | Bukti | Implikasi |
|---|---|---|
| Tipe `Book` sudah punya `total_copies`, `available_copies`, `shelf_location` | `src/types/index.ts:17-19` | Tipe sudah siap; backend belum menyediakan |
| Form buku memakai `stock` sebagai integer | `BooksView.vue:448`, `BookEditorView.vue:240` | Harus diganti konsep |
| `BookCondition` hanya `good\|damaged\|lost` | `src/types/index.ts:168` | Bertentangan dengan UI yang memakai 5 nilai |
| **Tidak ada** library scanning QR | grep `jsQR`, `html5-qrcode`, `BarcodeDetector`, `zxing` → 0 hasil | Scanner harus dibangun atau pakai `WebcamCapture` |
| `WebcamCapture.vue` ada tapi **tidak dipakai** | `components/common/index.ts:12` | **Bisa dipakai ulang** untuk scan |
| `scanBorrow`/`scanReturn` ada di service tapi **tanpa pemanggil** | `services/borrowingService.ts:65,71` | Jalur scan web belum pernah diuji |
| `qrcode.vue` terpasang | `package.json` | Pembuatan QR di klien sudah tersedia |
| `jspdf` + `jspdf-autotable` terpasang | `package.json` | Cetak PDF sisi klien tersedia |
| `xlsx` terpasang | `package.json` | Ekspor Excel tersedia |
| Tidak ada `meta.role` di router | `src/router/index.ts` | Semua role melihat semua menu |
| `FinesView` di luar design system | `FinesView.vue` | Jangan meniru pola ini |

---

## 2. Prinsip

| # | Prinsip |
|---|---|
| W-1 | Pertahankan design system emerald (`primary-*`), `BaseModal`, `DataTable`, `BaseButton` |
| W-2 | Jangan tambah dependency baru bila `WebcamCapture` + `qrcode.vue` + `jspdf` cukup |
| W-3 | Semua halaman baru memakai `MainLayout` + pola `isLoading`/`error`/empty yang konsisten |
| W-4 | Satu sumber kebenaran tipe: `src/types/index.ts`, bukan duplikat di `services/*` |
| W-5 | Menu sidebar difilter berdasarkan `authStore.user.role` |

---

## 3. Halaman Baru

| # | Route | Nama | View | Akses |
|---|---|---|---|---|
| 1 | `/copies` | Daftar Eksemplar | `CopiesView.vue` | staff |
| 2 | `/copies/:id` | Detail Eksemplar | `CopyDetailView.vue` | staff |
| 3 | `/scan` | Scan Center | `ScanCenterView.vue` | staff |
| 4 | `/inspections` | Inspeksi | `InspectionsView.vue` | staff |
| 5 | `/inspections/:id` | Jalankan Inspeksi | `InspectionRunView.vue` | staff |
| 6 | `/maintenance` | Perawatan | `MaintenanceView.vue` | staff |
| 7 | `/labels` | Cetak Label | `LabelPrintView.vue` | staff |
| 8 | `/locations` | Lokasi Rak | `LocationsView.vue` | staff |

### 3.1 Perubahan router

```ts
// src/router/index.ts — tambahan
{ path: 'copies',                name: 'Copies',        component: CopiesView,        meta: { requiresAuth: true, role: 'staff' } },
{ path: 'copies/:id',            name: 'CopyDetail',    component: CopyDetailView,    meta: { requiresAuth: true, role: 'staff' } },
{ path: 'scan',                  name: 'ScanCenter',    component: ScanCenterView,    meta: { requiresAuth: true, role: 'staff' } },
{ path: 'inspections',           name: 'Inspections',   component: InspectionsView,   meta: { requiresAuth: true, role: 'staff' } },
{ path: 'inspections/:id',       name: 'InspectionRun', component: InspectionRunView, meta: { requiresAuth: true, role: 'staff' } },
{ path: 'maintenance',           name: 'Maintenance',   component: MaintenanceView,   meta: { requiresAuth: true, role: 'staff' } },
{ path: 'labels',                name: 'Labels',        component: LabelPrintView,    meta: { requiresAuth: true, role: 'staff' } },
{ path: 'locations',             name: 'Locations',     component: LocationsView,     meta: { requiresAuth: true, role: 'staff' } },
```

Guard diperluas (GAP-01):

```ts
const ROLE_MATRIX: Record<string, string[]> = {
  'users':        ['admin'],
  'settings':     ['admin'],
  'locations':    ['admin', 'petugas', 'staff'],
  'copies':       ['admin', 'petugas', 'staff'],
  'scan':         ['admin', 'petugas', 'staff'],
  'inspections':  ['admin', 'petugas', 'staff'],
  'maintenance':  ['admin', 'petugas', 'staff'],
  'labels':       ['admin', 'petugas', 'staff'],
}
```

> Catatan: guard klien **bukan** keamanan. Backend tetap otoritatif (`16-SECURITY-AND-ACCESS-CONTROL.md`).

---

## 4. `CopiesView.vue` — Daftar Eksemplar

### 4.1 Tata letak

```
┌────────────────────────────────────────────────────────────────────┐
│ Eksemplar Buku                            [ + Tambah Eksemplar ]   │
├────────────────────────────────────────────────────────────────────┤
│ [🔍 Cari kode / judul]  [Status ▾] [Kondisi ▾] [Label ▾] [Lokasi ▾]│
├────────────────────────────────────────────────────────────────────┤
│ Kode          │ Judul          │ Lokasi  │ Status    │ Kondisi │ ⋯  │
│ PIP-EX-0007-01│ Laskar Pelangi │ A-01-03 │ Tersedia  │ Baik    │ ⋯  │
│ PIP-EX-0007-02│ Laskar Pelangi │ A-01-03 │ Dipinjam  │ Baik    │ ⋯  │
│ PIP-EX-0007-03│ Laskar Pelangi │ A-01-04 │ Perawatan │ Rusak   │ ⋯  │
├────────────────────────────────────────────────────────────────────┤
│ Menampilkan 1–15 dari 143            [ ‹ ] 1 2 3 … 10 [ › ]        │
└────────────────────────────────────────────────────────────────────┘
```

### 4.2 Kolom `DataTable`

| key | label | sortable | render |
|---|---|---|---|
| `copy_code` | Kode | ya | monospace |
| `book.title` | Judul | ya | link ke `/books` |
| `location.code` | Lokasi | ya | badge abu |
| `circulation_status` | Status | ya | `BaseBadge` |
| `condition` | Kondisi | ya | `BaseBadge` |
| `label_status` | Label | ya | ikon |
| `last_inspected_at` | Inspeksi Terakhir | ya | relatif |
| `actions` | — | tidak | tombol |

### 4.3 Peta warna status

| `circulation_status` | Label | `BaseBadge` variant |
|---|---|---|
| `available` | Tersedia | `success` |
| `reserved` | Direservasi | `info` |
| `on_loan` | Dipinjam | `warning` |
| `maintenance` | Perawatan | `warning` |
| `lost` | Hilang | `danger` |
| `retired` | Dikeluarkan | `default` |
| `pending_label` | Belum Berlabel | `default` |

| `condition` | Label | variant |
|---|---|---|
| `excellent` | Sangat Baik | `success` |
| `good` | Baik | `success` |
| `fair` | Cukup | `info` |
| `poor` | Buruk | `warning` |
| `damaged` | Rusak | `danger` |

> Ini **menggantikan** `BookCondition` lama (`good|damaged|lost`) yang tidak lengkap.

### 4.4 Aksi per baris

| Aksi | Endpoint | Guard |
|---|---|---|
| Lihat detail | `/copies/:id` | staff |
| Ubah kondisi | `PUT .../condition` | staff |
| Pindah lokasi | `PUT .../location` | staff |
| Cetak label | `/labels?copy_ids=` | staff |
| Retire | `POST .../retire` | **admin** (tombol disembunyikan untuk non-admin) |

### 4.5 Modal "Tambah Eksemplar"

```
Judul buku      [ pilih buku ▾ ]   (wajib)
Jumlah          [ 1 ]              (1–50)
Kondisi awal    [ Baik ▾ ]
Lokasi rak      [ Belum Ditentukan ▾ ]
Tanggal beli    [ date ]
Sumber          [ Pembelian ▾ ]
Harga           [ 75000 ]
Catatan         [ textarea ]

Pratinjau kode: PIP-EX-0007-0004, PIP-EX-0007-0005
```

Pratinjau kode bersifat **indikatif**; kode final dari server.

---

## 5. `CopyDetailView.vue`

### 5.1 Struktur

```
┌───────────────────────────────────────────────┬──────────────────┐
│ PIP-EX-0007-0003            [ Tersedia ]      │  [QR 160×160]    │
│ Laskar Pelangi · Andrea Hirata                │  [ Cetak Label ] │
│                                               │                  │
│ Kondisi     Baik                              │  Aksi:           │
│ Lokasi      A-01-03 · Rak Fiksi Lantai 1      │  [Ubah Kondisi]  │
│ Label       Terpasang                         │  [Pindah Rak]    │
│ Diperoleh   01 Mar 2024 · Pembelian · Rp75.000│  [Retire]        │
│ Inspeksi    12 Sep 2026                       │                  │
└───────────────────────────────────────────────┴──────────────────┘
┌──────────────────────────────────────────────────────────────────┐
│ Riwayat                                                          │
│ ● 15 Nov 2026  Dipinjam    → Budi Santoso   (oleh Petugas Ani)   │
│ ● 08 Nov 2026  Kembali     Baik → Cukup                          │
│ ● 12 Sep 2026  Inspeksi    Ditemukan di A-01-03                  │
│ ● 01 Mar 2024  Dibuat      —                                     │
└──────────────────────────────────────────────────────────────────┘
```

### 5.2 Aturan tampilan riwayat

| Aturan | Detail |
|---|---|
| R-1 | Urut `created_at` desc |
| R-2 | Paginasi 20 per halaman (lazy) |
| R-3 | Nama peminjam **hanya** untuk staff |
| R-4 | Alasan (`reason`) ditampilkan bila ada |
| R-5 | Event `qr_unreadable` / `manual_identification` ditandai ikon peringatan |

---

## 6. `ScanCenterView.vue` — Halaman Paling Kritis

### 6.1 Tata letak

```
┌─────────────────────────────────────────────┬──────────────────────────┐
│                                             │  Mode                    │
│           ┌───────────────────┐             │  ( ) Peminjaman          │
│           │                   │             │  ( ) Pengembalian        │
│           │   [KAMERA VIDEO]  │             │                          │
│           │                   │             │  ── Keranjang (2) ──     │
│           └───────────────────┘             │  PIP-EX-0007-0003  ✕     │
│                                             │  PIP-EX-0009-0001  ✕     │
│  Arahkan kamera ke QR eksemplar             │                          │
│                                             │  Anggota                 │
│  [ Input kode manual ]                      │  Budi Santoso (M-003)    │
│                                             │  Kuota 2/3 · Denda Rp0   │
│                                             │                          │
│                                             │  [ Proses Peminjaman ]   │
└─────────────────────────────────────────────┴──────────────────────────┘
```

### 6.2 Implementasi kamera — **tanpa dependency baru**

`WebcamCapture.vue` sudah ada dan memakai `getUserMedia` + canvas. Perluas dengan mode QR:

```ts
// src/composables/useQrScanner.ts  (baru, ~60 baris)
// Memakai BarcodeDetector bila tersedia (Chrome/Edge desktop);
// fallback: minta staff memakai scanner USB (keyboard wedge) atau input manual.
```

| Pendekatan | Dependency | Dukungan |
|---|---|---|
| `BarcodeDetector` API | **nol** | Chrome 83+, Edge 83+, Android Chrome. **Tidak** di Safari/Firefox |
| Scanner USB (keyboard wedge) | **nol** | Universal — bertindak sebagai input teks |
| `jsQR` / `html5-qrcode` | +1 paket (~40 KB) | Universal |

> **Rekomendasi:** mulai dengan `BarcodeDetector` + input manual + dukungan scanner USB. Tambah `jsQR` hanya bila Safari/Firefox wajib.
>
> `ponytail:` native `BarcodeDetector` + keyboard wedge. Tambah `jsQR` bila Safari wajib.

### 6.3 Penanganan input scanner USB

```ts
// Scanner USB mengirim karakter cepat + Enter di akhir.
// Deteksi: interval antar karakter < 30 ms dan panjang >= 8.
```

Ini membuat implementasi kamera **opsional** — banyak perpustakaan memakai scanner USB.

### 6.4 Alur Peminjaman

```
1. Pilih mode "Peminjaman"
2. Scan QR kartu member (atau cari nama)
   → tampil profil + kuota + tunggakan
   → bila ada tunggakan: banner merah, tombol proses disabled
3. Scan QR eksemplar → masuk keranjang
   → validasi klien: belum ada di keranjang, bukan judul duplikat
   → tampilkan judul + kode + kondisi
4. Tekan "Proses Peminjaman"
   → POST /api/staff/scan/checkout
   → sukses: tampil bukti + tombol "Cetak Bukti"
   → gagal: tampil error per item, keranjang tetap
```

### 6.5 Alur Pengembalian

```
1. Pilih mode "Pengembalian"
2. Scan QR eksemplar
   → GET /api/staff/scan/resolve
   → bila bukan on_loan: "Eksemplar ini tidak sedang dipinjam"
3. Tampil: member, judul, jatuh tempo, hari terlambat, kondisi saat pinjam
4. Pilih hasil: (•) Kembali  ( ) Hilang
   → "Hilang" menonaktifkan form kondisi & menampilkan denda penggantian
5. Bila "Kembali": form pemeriksaan (lihat 13-UI-COMPONENT-SPECIFICATION.md §6)
6. Sistem tampilkan denda keterlambatan (read-only) + field denda kerusakan (manual)
7. Konfirmasi → POST /api/staff/scan/checkin { outcome, condition_in, inspection, photos }
```

### 6.6 State yang wajib ditangani

| State | Tampilan |
|---|---|
| Kamera ditolak | Panel instruksi + tombol input manual |
| `BarcodeDetector` tidak ada | Fallback otomatis ke input manual, banner info |
| Scan ganda | Debounce 1200 ms, abaikan duplikat |
| Jaringan putus | Banner "Offline — transaksi tidak dapat diproses", keranjang tetap |
| Eksemplar tidak ditemukan | Modal dengan opsi cari manual |
| Eksemplar `pending_label` | Tolak: "Stiker belum ditempel" |

---

## 7. `InspectionsView.vue`

### 7.1 Daftar sesi

| Kolom | Isi |
|---|---|
| Kode | `INS-2026-0004` |
| Nama | Stock Opname Q4 2026 |
| Cakupan | Semua / Kategori X / Lokasi Y |
| Jadwal | 20 Nov 2026 |
| Status | badge |
| Progres | `87 / 120` + progress bar |
| Petugas | nama |

### 7.2 Modal buat sesi (admin)

```
Nama sesi    [                    ]
Cakupan      [ Semua ▾ | Kategori ▾ | Lokasi ▾ ]
  (bila kategori) [ pilih kategori ▾ ]
  (bila lokasi)   [ pilih lokasi ▾ ]
Jadwal       [ date ]
Tugaskan ke  [ pilih staff ▾ ]
Catatan      [ textarea ]
```

---

## 8. `InspectionRunView.vue`

### 8.1 Tata letak (dioptimalkan untuk tablet)

```
┌───────────────────────────────────────────────────────────────┐
│ INS-2026-0004 · Stock Opname Q4 2026        [ Selesaikan ]    │
│ Progres: 87 / 120  ████████████░░░░░  73%                     │
├──────────────────────────────┬────────────────────────────────┤
│  [ AREA SCAN ]               │  Hasil terakhir                │
│  ┌────────────────────────┐  │  ✓ PIP-EX-0007-0003           │
│  │                        │  │    Ditemukan · Baik            │
│  │      [KAMERA]          │  │    Lokasi: A-01-03 (sesuai)    │
│  └────────────────────────┘  │                                │
│                              │  ✗ PIP-EX-0009-0004           │
│  [ Input kode manual ]       │    Tidak ditemukan di rak      │
│                              │                                │
│                              │  ⚠ 12 eksemplar dipinjam       │
│                              │    (tidak perlu discan)        │
├──────────────────────────────┴────────────────────────────────┤
│  Belum discan (33)                                           │
│  PIP-EX-0007-0005 · Laskar Pelangi · A-01-03                 │
│  PIP-EX-0007-0006 · Laskar Pelangi · A-01-04                 │
└──────────────────────────────────────────────────────────────┘
```

### 8.2 Aturan UI

| Aturan | Detail |
|---|---|
| I-1 | Eksemplar `on_loan`/`reserved`/`maintenance` **tidak** muncul di daftar "belum discan" |
| I-2 | Tombol "Selesaikan" memunculkan konfirmasi berisi jumlah belum discan |
| I-3 | Tidak ada tombol yang mengubah status eksemplar menjadi `lost` |
| I-4 | Eksemplar dengan lokasi berbeda ditandai ⚠ "Salah rak" |
| I-5 | Scan ulang eksemplar yang sama → update baris, bukan duplikat |

### 8.3 Ringkasan penutupan sesi

```
┌─────────────────────────────────────────┐
│ Selesaikan Sesi Inspeksi                │
│                                         │
│ Diperiksa       84 dari 120             │
│ Tidak ditemukan  3                      │
│ Belum diperiksa 33                      │
│                                         │
│ ⚠ 33 eksemplar belum diperiksa.         │
│   Sesi akan ditandai "Selesai dengan    │
│   celah", bukan "Selesai".              │
│                                         │
│         [ Batal ]  [ Selesaikan ]       │
└─────────────────────────────────────────┘
```

---

## 9. `MaintenanceView.vue`

| Kolom | Isi |
|---|---|
| Kode eksemplar | link ke detail |
| Judul | |
| Sumber | Inspeksi / Pengembalian / Laporan / Manual |
| Tingkat | Ringan / Sedang / Berat |
| Status | badge |
| PIC | nama |
| Estimasi biaya | Rp |
| Dibuka | tanggal |

Modal buka kasus: pilih eksemplar (search), sumber, tingkat, deskripsi, estimasi biaya, foto sebelum (upload).

Modal tutup kasus: tindakan (`repair_internal|repair_external|replace|retire`), biaya aktual, foto sesudah, checkbox "kembalikan ke rak".

---

## 10. `LabelPrintView.vue`

### 10.1 Alur

```
1. Pilih sumber label:
   ( ) Semua eksemplar label_status=pending
   ( ) Per judul   [ pilih buku ▾ ]
   ( ) Pilih manual [ daftar checkbox ]
2. Pilih ukuran: (•) 8×5 cm   ( ) 7×4 cm
3. Pratinjau grid A4 (lihat 14-QR-AND-STICKER-SPECIFICATION.md)
4. [ Cetak PDF ]  atau  [ Cetak Langsung ]
```

### 10.2 Implementasi

`jspdf` sudah terpasang. **Tidak** perlu library baru.

| Langkah | Detail |
|---|---|
| Render QR | `qrcode.vue` → dataURL → `doc.addImage()` |
| Grid | 2 kolom × 5 baris untuk 8×5 cm pada A4 portrait |
| Margin | 10 mm semua sisi |
| Teks | `copy_code` (12 pt bold), judul (9 pt), lokasi (8 pt) |

> Cetak langsung via `window.print()` dengan CSS `@page` adalah alternatif lebih murah. Lihat ADR-006.

### 10.3 Penandaan setelah cetak

Setelah PDF dibuat, tombol "Tandai Sudah Dicetak" memanggil `POST /api/staff/labels/reprint` atau bulk update `label_status=printed`.

**Jangan** otomatis mengubah `label_status=applied` — stiker belum tentu ditempel (LB-03).

---

## 11. `LocationsView.vue`

| Kolom | Isi |
|---|---|
| Kode | `A-01-03` |
| Nama | Rak Fiksi Lantai 1 |
| Lantai | 1 |
| Zona | Fiksi |
| Jumlah eksemplar | 42 |
| Status | Aktif / Nonaktif |

CRUD sederhana memakai `BaseModal` + `DataTable`. Hapus hanya bila 0 eksemplar (selain itu nonaktifkan).

---

## 12. Perubahan Halaman Existing

| Halaman | Perubahan |
|---|---|
| `BooksView.vue` | Kolom `stock` → "Eksemplar" `{{ available_copies }}/{{ total_copies }}`; tombol "Kelola Eksemplar" → `/copies?book_id=`; form hapus field stok, tambah `edition`, `internal_ref`, ISBN tidak wajib |
| `BookEditorView.vue` | Sama; tambah tab "Eksemplar" berisi daftar ringkas + tautan |
| `TransactionsView.vue` | Tambah kolom `copy_code`; filter `available_copies ?? stock` → `available_copies`; modal kembali pakai form pemeriksaan baru |
| `ConfirmationsView.vue` | Antrean peminjaman tampilkan `copy_code` yang direservasi; modal approve menampilkan scan eksemplar |
| `DashboardView.vue` | Tambah kartu "Eksemplar Perlu Perawatan" dan "Belum Berlabel" |
| `ReportsView.vue` | `'Tersedia': (b.stock||0)-(b.borrowed||0)` → `b.available_copies` |
| `TheSidebar.vue` | Tambah 4 menu baru, filter role |
| `MembersView.vue` | **Hapus field password pada QR** (C-10) |
| `src/types/index.ts` | Perluas `BookCondition`, tambah `CopyCondition`, `CirculationStatus`, `BookCopy`, `Location`, `InspectionSession`, `CopyMaintenance` |

---

## 13. Perbaikan Teknis Wajib (di luar fitur, tapi menghalangi)

| # | Masalah | Perbaikan |
|---|---|---|
| T-01 | `authService.login` fallback catch-all menyamarkan 401 | Fallback hanya pada 404/405 |
| T-02 | `initAuth()` + `fetchProfile()` dipanggil setiap navigasi | Panggil sekali di `App.vue` |
| T-03 | `strictNullChecks: false` menyembunyikan field yang tidak ada | Nyalakan setelah tipe diperbaiki |
| T-04 | Tipe duplikat (`BookFormData` × 2, `CategoryFormData` × 2, `MemberFormData` × 2) | Satukan di `types/index.ts` |
| T-05 | `extensionService` memakai `/extension-requests/statistics` | Samakan prefix |
| T-06 | Demo credentials tercetak di `LoginView.vue` | Hapus sebelum produksi |
| T-07 | `reportService` dan `membershipService` tidak dipakai | Hapus atau pakai |
| T-08 | `stores/mockData.ts` 735 baris, hanya 1 field dipakai | Hapus |
| T-09 | 3 poller independen (sidebar 30 s, header on mount, notifikasi 30 s) | Satukan |

---

## 14. Komponen Baru

| Komponen | Fungsi | Baris (est.) |
|---|---|---|
| `components/copies/CopyStatusBadge.vue` | Badge status sirkulasi | 30 |
| `components/copies/CopyConditionBadge.vue` | Badge kondisi | 30 |
| `components/copies/CopySearchSelect.vue` | Pilih eksemplar via kode/judul | 90 |
| `components/copies/CopyPickerList.vue` | Keranjang scan | 80 |
| `components/scanner/QrScannerPanel.vue` | Kamera + input manual + USB | 120 |
| `components/scanner/MemberLookup.vue` | Cari member + tampil kuota/denda | 90 |
| `components/returns/ConditionForm.vue` | Form pemeriksaan kondisi | 150 |
| `components/labels/LabelGrid.vue` | Pratinjau grid A4 | 110 |
| `composables/useQrScanner.ts` | Deteksi QR + debounce | 60 |
| `composables/useScannerInput.ts` | Deteksi keyboard wedge | 40 |

Semua memakai `BaseButton`, `BaseBadge`, `BaseModal` yang sudah ada.

---

## 15. Yang Sengaja Tidak Dibuat

| Tidak dibuat | Alasan |
|---|---|
| Library scanner QR baru | `BarcodeDetector` + USB + manual cukup |
| Library PDF baru | `jspdf` sudah ada |
| State management baru | Pinia sudah ada |
| Komponen tabel baru | `DataTable` sudah ada |
| Dark mode | Tidak diminta |
| Offline-first (IndexedDB) | Kompleks; scan offline cukup buffer di memori |
| Halaman eksemplar untuk member | Bukan domain member |

> `ponytail:` tanpa `jsQR`. Tambah bila Safari/Firefox jadi target wajib.
