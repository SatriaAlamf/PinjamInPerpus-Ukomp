# 05 — Staff Web UI/UX and Implementation Design
## Book Copy Management — PinjamIn Perpus

> **Batasan yang mengikat:** dokumen ini hanya merancang halaman **Book Copy Management** dan perluasan halaman Buku. Tema global, sidebar keseluruhan, header, font, warna, token, dan komponen global **tidak diubah**. Tidak ada halaman lain yang didesain ulang.

---

## 1. Audit UI Staff Web (as-is)

| Aspek | Kondisi terverifikasi | Dampak ke desain |
|---|---|---|
| Stack | Vue 3.5 + TypeScript + Vite (rolldown) + Pinia + Tailwind 3.4 | tetap |
| Font | Inter (`style.css`) | tetap |
| Warna | `primary` = emerald (#059669–#10b981), abu netral Tailwind | tetap; aksen hijau cocok untuk label |
| Layout | `MainLayout` → `TheSidebar` (w-64 / w-20, mobile drawer) + `TheHeader` + `<main class="p-4 sm:p-6">` | modul baru mengikuti layout ini |
| Komponen tersedia | `BaseButton` (primary/secondary/danger/warning/ghost; sm/md/lg), `BaseCard`, `BaseModal` (sm/md/lg/xl), `BaseInput`, `BaseSelect`, `BaseBadge` (success/warning/danger/info/default), `DataTable` (columns+data+loading+empty+perPage+`#key` slots+rowClick, sort & paginasi **client-side**), `SearchInput`, `ConfirmDialog`, `StatsCard` | **wajib dipakai ulang** |
| Router | `src/router/index.ts`, meta `{requiresAuth, permission}`, guard permission + `LANDING_FALLBACK` | modul menambah route + `meta.permission` |
| Navigasi | `TheSidebar.allMenuItems` (16 item, filter per permission) | **+1 item** "Eksemplar" |
| Service | `src/services/*`, `api.ts` axios + interceptor 401/403 | tambah `copyService.ts`, `locationService.ts`, `inspectionService.ts`, `maintenanceService.ts` |
| QR | `qrcode.vue` (render), tidak ada scanner kamera | scanner baru **tanpa dependency** (ADR-017) |
| Data volume | `DataTable` memuat semua baris ke client | halaman eksemplar memakai `DataTable` untuk ≤ 200 baris; mode "server pagination" opsional bila > 200 |
| Halaman terkait | `BooksView` (tabel + modal detail + modal QR), `BookEditorView` (form), `TransactionsView` (tab aktif/riwayat + modal return) | diperluas secara aditif |

### 1.1 Masalah UI yang harus dihindari (temuan audit)

| Temuan | Konsekuensi | Aturan desain baru |
|---|---|---|
| `DataTable` sort/paginate di client | 5.000 eksemplar akan lambat | batasi filter server-side + `per_page`, tampilkan "hanya 200 pertama" bila melebihi |
| Modal detail buku sudah panjang (cover+info+stok+QR) | menambah daftar eksemplar di modal membuat sesak | daftar eksemplar pindah ke halaman `/copies?book_id=` |
| `BaseModal` tidak punya footer sticky | form panjang scroll | form panjang memakai **halaman**, bukan modal |
| Tidak ada komponen badge status multi-dimensi | staf salah baca | `CopyStatusBadge` + `CopyConditionBadge` terpisah |

---

## 2. Navigasi Modul

### 2.1 Keputusan struktur (ADR-018)

**Satu entri sidebar** + **tab horizontal di dalam modul**. Alasan:

- 9 menu sidebar baru akan mendorong menu lain ke bawah dan melanggar prinsip "tidak terlalu banyak menu".
- Workflow staf berpindah cepat antar Daftar → Scan → Label; tab horizontal lebih dekat daripada submenu bertingkat.
- Tab dapat disembunyikan per permission tanpa mengubah sidebar.

### 2.2 Entri sidebar (satu-satunya perubahan navigasi global)

```ts
// TheSidebar.vue — tambahkan satu baris pada allMenuItems, setelah 'Manajemen Buku'
{ path: '/copies', label: 'Eksemplar', icon: Layers, permission: 'copies.view' }
```

`Layers` dari `lucide-vue-next` (sudah dependency). Tidak ada perubahan style, urutan item lain, atau perilaku collapse.

### 2.3 Tab modul

| # | Tab | Route | Permission | Selalu tampil |
|---|---|---|---|---|
| 1 | Daftar | `/copies` | `copies.view` | ya |
| 2 | Registrasi | `/copies/new` | `copies.create` | tidak |
| 3 | Scan | `/copies/scan` | `copies.view` + minimal satu mode aktif | tidak |
| 4 | Label | `/copies/labels` | `copies.label.print` | tidak |
| 5 | Pemeriksaan | `/copies/inspections` | `copies.inspection.view` | tidak |
| 6 | Pemeliharaan | `/copies/maintenance` | `copies.maintenance.view` | tidak |
| 7 | Rekonsiliasi | `/copies/reconcile` | `copies.reconcile` | tidak (admin) |
| 8 | Aktivitas | `/copies/activity` | `activity.view` + `copies.history.view` | tidak (admin) |

Tab bar = `flex gap-1 overflow-x-auto` berisi `router-link` dengan gaya yang sama seperti tab `TransactionsView` (border-bottom primary pada state aktif). **Tidak memakai komponen global baru**; gaya ditulis lokal di `CopyModuleTabs.vue`.

### 2.4 Peta navigasi

```
Sidebar
└── Eksemplar  /copies
     ├── [tab] Daftar  ──────────────► Detail /copies/:id
     │                                  ├── tab Riwayat
     │                                  ├── tab Pemeriksaan
     │                                  └── tab Pemeliharaan
     ├── [tab] Registrasi /copies/new ─► hasil → Label /copies/labels?codes=...
     ├── [tab] Scan /copies/scan ──────► hasil → Detail / Transaksi
     ├── [tab] Label /copies/labels
     ├── [tab] Pemeriksaan /copies/inspections ─► Jalankan /copies/inspections/:id
     ├── [tab] Pemeliharaan /copies/maintenance
     ├── [tab] Rekonsiliasi /copies/reconcile
     └── [tab] Aktivitas /copies/activity

Existing (diperluas, bukan redesign)
└── Manajemen Buku /books
     ├── aksi baris "Eksemplar" → /copies?book_id=:id
     └── modal detail buku: +1 baris ringkas "Eksemplar: N tersedia / M total" + link
```

---

## 3. Role & Permission (UI)

### 3.1 Role aktual di sistem

| Role (slug) | Nama tampil | Fokus |
|---|---|---|
| `admin` | Administrator | semua |
| `kasir` | Kasir / Petugas Transaksi | sirkulasi, denda, konfirmasi |
| `book_manager` | Manajemen Buku | koleksi, eksemplar, label, inspeksi |
| `member_manager` | Manajemen Member | anggota & pengajuan |
| `moderator` | Moderator | ulasan |

### 3.2 Permission baru (20)

| Slug | Nama | Admin-only | Modul |
|---|---|---|---|
| `copies.view` | Lihat eksemplar | tidak | copies |
| `copies.create` | Registrasi eksemplar | tidak | copies |
| `copies.update` | Ubah data eksemplar | tidak | copies |
| `copies.condition.update` | Ubah kondisi eksemplar | tidak | copies |
| `copies.status.update` | Ubah status sirkulasi | tidak | copies |
| `copies.retire` | Keluarkan eksemplar dari koleksi | tidak (admin + `book_manager`) | copies |
| `copies.lost.report` | Laporkan eksemplar hilang | tidak | copies |
| `copies.lost.resolve` | Tandai eksemplar ditemukan | tidak | copies |
| `copies.label.print` | Cetak label & QR | tidak | copies |
| `copies.qr.view` | Lihat QR eksemplar | tidak | copies |
| `copies.history.view` | Lihat riwayat eksemplar | tidak | copies |
| `copies.inspection.view` | Lihat sesi pemeriksaan | tidak | copies |
| `copies.inspection.run` | Jalankan pemeriksaan | tidak | copies |
| `copies.inspection.manage` | Buat/kelola sesi pemeriksaan | **ya** | copies |
| `copies.maintenance.view` | Lihat pemeliharaan | tidak | copies |
| `copies.maintenance.manage` | Kelola pemeliharaan | tidak | copies |
| `copies.location.manage` | Kelola lokasi rak | tidak | copies |
| `copies.reconcile` | Lihat rekonsiliasi stok | **ya** | copies |
| `copies.reconcile.apply` | Terapkan koreksi stok | **ya** | copies |
| `copies.override` | Koreksi manual status eksemplar | **ya** | copies |

### 3.3 Matriks role

| Kemampuan | admin | book_manager | kasir | member_manager | moderator |
|---|---|---|---|---|---|
| Lihat daftar & detail eksemplar | ✅ | ✅ | ✅ | ✅ | — |
| Lihat QR | ✅ | ✅ | ✅ | — | — |
| Riwayat eksemplar | ✅ | ✅ | ✅ | — | — |
| Registrasi eksemplar | ✅ | ✅ | — | — | — |
| Ubah lokasi/catatan/pengadaan | ✅ | ✅ | — | — | — |
| Ubah kondisi | ✅ | ✅ | ✅ (saat terima) | — | — |
| Kirim ke pemeliharaan | ✅ | ✅ | ✅ | — | — |
| Lapor hilang | ✅ | ✅ | ✅ | — | — |
| Tandai ditemukan | ✅ | ✅ | — | — | — |
| Retire | ✅ (dengan kontrol) | ✅ (alasan ≥30 + notif admin) | — | — | — |
| Koreksi manual (override) | ✅ | — | — | — | — |
| Cetak label | ✅ | ✅ | — | — | — |
| Verifikasi label | ✅ | ✅ | — | — | — |
| Lihat sesi pemeriksaan | ✅ | ✅ | — | — | — |
| Buat sesi pemeriksaan | ✅ | — | — | — | — |
| Jalankan pemeriksaan | ✅ | ✅ | — | — | — |
| Kelola lokasi | ✅ | ✅ | — | — | — |
| Pemeliharaan (lihat/kelola) | ✅ | ✅ | lihat | — | — |
| Rekonsiliasi | ✅ | — | — | — | — |
| Aktivitas & audit | ✅ | — | — | — | — |
| Scan pinjam/kembali | ✅ | — | ✅ | — | — |

**Catatan implementasi.** `copies.override`, `copies.inspection.manage`, `copies.reconcile`, `copies.reconcile.apply` ditandai `is_admin_only=true`. `copies.retire` dimiliki `admin` + `book_manager` dengan kontrol tambahan (D-03): alasan ≥30 karakter, konfirmasi ketik kode, notifikasi admin. Sesuai GAP-13, `copies.location.manage` juga diberikan kepada `book_manager`.

### 3.4 Penetapan slug per role (untuk `RolePermissionSeeder`)

| Role | Slug tambahan |
|---|---|
| `admin` | seluruh 20 slug (`*`) |
| `book_manager` | `copies.view`, `copies.create`, `copies.update`, `copies.condition.update`, `copies.status.update`, `copies.retire`, `copies.label.print`, `copies.qr.view`, `copies.history.view`, `copies.lost.report`, `copies.lost.resolve`, `copies.inspection.view`, `copies.inspection.run`, `copies.maintenance.view`, `copies.maintenance.manage`, `copies.location.manage` |
| `kasir` | `copies.view`, `copies.condition.update`, `copies.status.update`, `copies.qr.view`, `copies.history.view`, `copies.lost.report`, `copies.maintenance.view` |
| `member_manager` | `copies.view` |
| `moderator` | — |

**Aturan SEED-01.** Penambahan slug ke role yang sudah ada hanya aditif; jangan menghapus permission lama.
**Aturan SEED-02.** Endpoint detail eksemplar hanya menyertakan blok transaksi aktif bila pengguna memiliki `borrowings.view` (mis. `book_manager` tidak otomatis mendapat akses ke modul transaksi).

### 3.5 Prinsip tampilan per permission

| Situasi | Perilaku UI |
|---|---|
| Tidak punya permission halaman | tab tidak dirender; route guard → `/forbidden` |
| Tidak punya permission aksi | tombol disembunyikan; aksi tetap ditolak backend 403 |
| Role `moderator` | hanya melihat "Eksemplar tidak tersedia untuk role Anda" bila membuka URL langsung (guard menangani) |

---

## 4. Design System Rules (lokal, tanpa mengubah global)

| Elemen | Aturan |
|---|---|
| Judul halaman | `h1.text-xl.font-semibold.text-gray-900` + deskripsi `text-sm.text-gray-500` |
| Section card | `BaseCard` (padding default), tanpa gradient/animasi |
| Spacing | grid `gap-4`, section `space-y-4`, padding halaman mengikuti `<main>` |
| Tipografi | Inherit Inter. Angka penting `text-2xl.font-bold.text-primary-600`; label `text-xs.text-gray-500` |
| Tombol | Maksimum **1 primary** per area. Sekunder = `secondary`, destruktif = `danger` + `ConfirmDialog` |
| Tabel | `DataTable` existing; kolom aksi sticky kanan, maksimum 2 tombol + 1 menu "..." |
| Status | `CopyStatusBadge` (warna + **teks**) — tidak boleh hanya warna |
| Kondisi | `CopyConditionBadge` — ikon titik + teks |
| Form | Label di atas, bantuan `text-xs.text-gray-500`, error `text-xs.text-red-600` di bawah field |
| Modal | `BaseModal`; hanya untuk aksi ≤ 6 field. Form > 6 field = halaman |
| Drawer | Tidak memakai drawer baru; detail = halaman |
| Breakpoint | `sm 640`, `md 768`, `lg 1024`, `xl 1280` (Tailwind default) |
| Mobile | Tabel → kartu; aksi utama jadi sticky bottom bar |
| Empty state | Ikon + 1 kalimat + 1 aksi |
| Loading | Skeleton baris (bukan spinner penuh layar) untuk tabel; spinner tombol untuk aksi |
| Notifikasi | `vue-toastification` yang sudah ada; sukses/error singkat |
| Konfirmasi | `ConfirmDialog` untuk semua aksi ireversibel; **wajib** menuliskan dampak |

**Aturan UX-01.** Setiap aksi yang mengubah status harus menampilkan hasil (status baru) di tempat aksi, bukan hanya toast.
**Aturan UX-02.** Scanner selalu punya input manual sebagai fallback.
**Aturan UX-03.** Tidak ada animasi selain transisi route yang sudah ada.

---

## 5. Halaman: Daftar Eksemplar (`/copies`)

### 5.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Daftar Eksemplar |
| **2. Tujuan** | Menemukan eksemplar, melihat status/kondisi cepat, masuk ke detail, dan memfilter antrean kerja |
| **3. Pengguna** | `admin`, `book_manager`, `kasir`, `member_manager` (read-only) |
| **4. Permission** | `copies.view`; aksi per baris mengikuti matriks §3.3 |
| **5. Entry point** | Sidebar "Eksemplar"; dari `BooksView` aksi "Eksemplar"; dari Detail (`/copies/:id` → breadcrumb) |
| **6. Layout** | Header (judul + 2 aksi) → strip ringkasan (4 angka) → baris filter → tab cepat → tabel → paginasi |
| **7. Hierarki info** | 1) kode eksemplar, 2) status, 3) judul, 4) kondisi, 5) lokasi, 6) tanggal, 7) aksi |
| **8. Komponen** | `CopyModuleTabs`, `StatsStrip` (lokal), `SearchInput`, `BaseSelect` ×3, `BaseButton`, `DataTable`, `CopyStatusBadge`, `CopyConditionBadge`, `BaseBadge` (label), `BaseModal` (registrasi cepat — opsional) |
| **9. Tombol/aksi** | Primary "Registrasi Eksemplar" (→ `/copies/new`); Secondary "Scan" (→ `/copies/scan`); per baris: "Detail", menu "..." (Periksa kondisi, Cetak label, Kirim pemeliharaan, Lapor hilang, Retire — sesuai permission) |
| **10. Interaksi** | Klik baris → Detail. Filter langsung memuat ulang (debounce 300 ms). Tab cepat men-set `status`. URL menyimpan filter (`?status=&condition=&location_id=&book_id=&q=&page=`). |
| **11. Form field** | Search (kode/judul/ISBN); Status (multi via tab + select); Kondisi; Lokasi; Judul (`book_id` dari query) |
| **12. Validasi** | Filter tidak valid diabaikan + toast halus; `per_page` 20/50/100 |
| **13. Loading** | Skeleton 8 baris; filter berubah → pertahankan tinggi tabel |
| **14. Empty** | "Belum ada eksemplar" + tombol Registrasi; bila filter aktif: "Tidak ada eksemplar yang cocok" + "Reset filter" |
| **15. Error** | Banner inline `BaseCard border-red-200` + "Coba lagi"; 403 → `/forbidden` |
| **16. Success** | Toast singkat setelah aksi; tabel dimuat ulang pada baris terkait (bukan seluruh halaman) |
| **17. Konfirmasi** | Retire & lapor hilang memakai `ConfirmDialog` dengan dampak eksplisit |
| **18. Responsive** | Desktop: tabel 8 kolom. Tablet: 6 kolom (sembunyikan ISBN & tanggal). Mobile: kartu (lihat §13) |
| **19. API** | `GET /api/copies`, `GET /api/copies/statistics`, `GET /api/locations` |
| **20. Navigasi keluar** | Detail, Registrasi, Scan, Label (dengan filter `codes[]`) |

### 5.2 Wireframe (desktop ≥ 1024 px)

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ Eksemplar                                                        [+ Registrasi] [Scan] │
│ Kelola salinan fisik buku · 1.240 eksemplar                                   │
├──────────────────────────────────────────────────────────────────────────────┤
│ Tersedia 892 │ Dipinjam 281 │ Perlu perhatian 51 │ Belum berlabel 16          │
├──────────────────────────────────────────────────────────────────────────────┤
│ [ Daftar ][ Registrasi ][ Scan ][ Label ][ Pemeriksaan ][ Pemeliharaan ]      │
├──────────────────────────────────────────────────────────────────────────────┤
│ [🔍 Cari kode / judul / ISBN        ] [Status ▾] [Kondisi ▾] [Lokasi ▾] [Reset]│
├──────────────────────────────────────────────────────────────────────────────┤
│ Semua (1.240) │ Tersedia │ Dipinjam │ Pemeliharaan │ Hilang │ ...              │
├───────────────┬────────────────────────┬────────┬───────────┬─────────┬────────┤
│ KODE          │ JUDUL                  │ STATUS │ KONDISI   │ LOKASI  │ AKSI   │
├───────────────┼────────────────────────┼────────┼───────────┼─────────┼────────┤
│ PIP-EX-0007-01│ Laskar Pelangi         │ ● Tersedia │ ● Baik │ A-01-03 │ Detail ⋯│
│ PIP-EX-0007-02│ Laskar Pelangi         │ ● Dipinjam │ ● Cukup│ A-01-03 │ Detail ⋯│
│ PIP-EX-0009-01│ Atomic Habits          │ ● Perbaikan│ ● Rusak│ B-02-01 │ Detail ⋯│
├───────────────┴────────────────────────┴────────┴───────────┴─────────┴────────┤
│ Menampilkan 1–20 dari 1.240                        [‹] 1 2 3 … 62 [›]  [20 ▾]   │
└──────────────────────────────────────────────────────────────────────────────┘
```

### 5.3 Kolom

| Kolom | Desktop | Tablet | Mobile (kartu) | Catatan |
|---|---|---|---|---|
| Kode eksemplar | ✅ | ✅ | ✅ (judul kartu) | `font-mono text-xs`, klik = detail |
| Judul + cover thumb | ✅ | ✅ | ✅ | cover 32×44, fallback inisial |
| Status | ✅ | ✅ | ✅ | badge + teks |
| Kondisi | ✅ | ✅ | ✅ | badge |
| Lokasi | ✅ | ✅ | ✅ | kode rak |
| Label | ✅ | — | — | `BaseBadge` (Belum/Tercetak/Terpasang/Rusak) |
| Tanggal registrasi | ✅ | — | ✅ (baris sekunder) | `dd MMM yyyy` |
| ISBN | — | — | — | hanya di detail (mengurangi kepadatan) |
| Aksi | ✅ | ✅ | ✅ (2 tombol + ⋯) | sesuai permission |

### 5.4 Tab cepat (filter)

`Semua` · `Tersedia` · `Dipinjam` · `Pemeliharaan` · `Hilang` · `Belum berlabel` · `Perlu perhatian` (`needs_investigation=true OR condition IN (poor,damaged)`).

Tab = preset filter; **tidak** menambah halaman.

### 5.5 Aksi massal

Hanya saat checkbox diaktifkan (≥ 1 dipilih): "Cetak label (N)", "Kirim ke pemeliharaan (N)", "Ekspor CSV (N)". Batas 50 item per aksi.

---

## 6. Halaman: Detail Eksemplar (`/copies/:id`)

### 6.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Detail Eksemplar |
| **2. Tujuan** | Satu tempat untuk identitas, status, kondisi, QR, dan seluruh riwayat unit |
| **3. Pengguna** | `admin`, `book_manager`, `kasir`; `member_manager` read-only tanpa riwayat |
| **4. Permission** | `copies.view`; tab riwayat `copies.history.view`; aksi per tombol |
| **5. Entry point** | Daftar, hasil scan, hasil registrasi, dari transaksi (`copy_code` link) |
| **6. Layout** | Breadcrumb → header identitas (kode besar + status + aksi) → grid 2 kolom: kiri (info + QR), kanan (kondisi + lokasi + metadata) → tab (Riwayat / Pemeriksaan / Pemeliharaan / Catatan) |
| **7. Hierarki info** | Kode → judul → status → kondisi → lokasi → QR → riwayat |
| **8. Komponen** | `CopyStatusBadge`, `CopyConditionBadge`, `BaseCard`, `BaseButton`, `BaseModal` (kondisi, lokasi, hilang, retire), `TimelineList` (lokal), `QrPreview` (`qrcode.vue`), `BaseBadge` |
| **9. Tombol/aksi** | Primary **kontekstual**: "Verifikasi label" (pending_label) / "Periksa kondisi" / "Selesaikan pemeliharaan". Sekunder: "Cetak label", "Pindah rak", "Kirim pemeliharaan". Danger: "Lapor hilang", "Keluarkan dari koleksi" (admin/`book_manager`, alasan ≥30 + ketik kode) |
| **10. Interaksi** | Aksi membuka modal kecil; setelah sukses, badge status di header berubah tanpa reload penuh; timeline prepend event baru |
| **11. Form field** | Modal kondisi: kondisi baru, catatan (wajib bila memburuk), foto (≤3). Modal lokasi: lokasi (select), catatan. Modal hilang: alasan (wajib). Modal retire: alasan ≥10 char + ketik ulang `copy_code` |
| **12. Validasi** | Sama dengan backend; pesan field-level; tombol submit disabled saat invalid |
| **13. Loading** | Skeleton header + 2 kartu |
| **14. Empty** | Tidak berlaku (detail). Tab riwayat kosong → "Belum ada riwayat" |
| **15. Error** | 404 → kartu "Eksemplar tidak ditemukan" + tombol kembali ke daftar; 403 → `/forbidden` |
| **16. Success** | Badge berubah + toast + event baru muncul paling atas timeline |
| **17. Konfirmasi** | Retire, lapor hilang, override status → `ConfirmDialog` |
| **18. Responsive** | Desktop 2 kolom; tablet 2 kolom sempit; mobile 1 kolom, aksi utama sticky bottom, QR di-collapse |
| **19. API** | `GET /copies/{id}`, `GET /copies/{id}/history`, `GET /copies/{id}/qr`, `POST /copies/{id}/condition`, `POST /copies/{id}/transition`, `POST /copies/{id}/retire` |
| **20. Navigasi keluar** | Judul buku → `/copies?book_id=`; transaksi aktif → `/transactions?...`; pemeliharaan → `/copies/maintenance?copy=` |

### 6.2 Wireframe (desktop)

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ Eksemplar / PIP-EX-0007-0003                                                  │
├──────────────────────────────────────────────────────────────────────────────┤
│ PIP-EX-0007-0003        [● Tersedia]  [● Baik]  [Stiker: Terpasang]           │
│ Laskar Pelangi · Andrea Hirata · ISBN 978-602-8519-67-7                       │
│                                    [Periksa Kondisi] [Cetak Label] [⋯ Aksi]   │
├───────────────────────────────────────────┬──────────────────────────────────┤
│ INFORMASI EKSEMPLAR                       │ KONDISI & LOKASI                 │
│ Judul          Laskar Pelangi             │ Kondisi       ● Baik             │
│ Kategori       Fiksi                      │ Lokasi        A-01-03            │
│ ISBN           978-602-8519-67-7          │               Rak Fiksi Lt.1     │
│ Diperoleh      12 Okt 2026 · Pembelian    │ Inspeksi terakhir 1 Nov 2026     │
│ Harga ganti    Rp 85.000                  │ Investigasi   Tidak              │
│ Dibuat oleh    Siti (Manajemen Buku)      │ [Pindah Rak] [Ubah Kondisi]      │
│                                           │                                  │
│ QR CODE                                   │ CATATAN                          │
│ ┌───────────┐  Scan untuk verifikasi     │ - Halaman 12 sedikit terlipat    │
│ │ ▓▓ QR ▓▓ │  Cetak ulang →            │                                  │
│ └───────────┘                             │                                  │
├───────────────────────────────────────────┴──────────────────────────────────┤
│ [ Riwayat ] [ Pemeriksaan ] [ Pemeliharaan ] [ Catatan ]                      │
├──────────────────────────────────────────────────────────────────────────────┤
│ ● 20 Nov 2026 10:11  Dikembalikan      oleh Budi (Kasir)   → Tersedia         │
│ ● 20 Nov 2026 10:11  Diterima kembali  kondisi: Cukup      catatan "sampul…"  │
│ ● 06 Nov 2026 09:02  Dipinjamkan       member #12 · jatuh tempo 20 Nov        │
│ ● 01 Nov 2026 14:20  Inspeksi          ditemukan di A-01-03                   │
│ ● 12 Okt 2026 11:40  Label diverifikasi → Tersedia                            │
│ ● 12 Okt 2026 11:31  Terdaftar         batch #REG-102                          │
│                                          [Muat lebih banyak]                   │
└──────────────────────────────────────────────────────────────────────────────┘
```

### 6.3 Aturan tampilan riwayat

| Aturan | Detail |
|---|---|
| Urutan | terbaru di atas; `created_at` + `id` desc |
| Grup | per hari (header tanggal) |
| Isi item | ikon jenis event, judul manusiawi, aktor, waktu, perubahan (`from → to`), catatan, foto (thumbnail) |
| Data sensitif | nama peminjam hanya untuk staff dengan `borrowings.view`; lainnya tampil "anggota" |
| Paginasi | 20 per halaman, tombol "Muat lebih banyak" |
| Event yang disembunyikan | `scan_mismatch` hanya untuk admin (`activity.view`) |

---

## 7. Halaman: Registrasi Eksemplar (`/copies/new`)

### 7.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Registrasi Eksemplar |
| **2. Tujuan** | Mendaftarkan 1..N salinan fisik untuk satu judul dengan langkah minimum |
| **3. Pengguna** | `admin`, `book_manager` |
| **4. Permission** | `copies.create` |
| **5. Entry point** | Tombol "Registrasi" di Daftar; dari Detail Buku (`?book_id=`); dari Rekonsiliasi ("Registrasi kekurangan") |
| **6. Layout** | Halaman 2 kolom: kiri form (3 kelompok), kanan ringkasan judul + hasil |
| **7. Hierarki info** | Judul yang dipilih → jumlah → atribut opsional → hasil kode |
| **8. Komponen** | `CopyBookPicker`, `BaseInput`, `BaseSelect`, `BaseButton`, `BaseCard`, `CopyResultList` |
| **9. Tombol/aksi** | Primary "Daftarkan N eksemplar"; Secondary "Batal"; setelah sukses: "Cetak Label" + "Lihat Daftar" |
| **10. Interaksi** | Pilih judul → panel kanan menampilkan cover, ISBN, stok saat ini, jumlah salinan. Quantity stepper (1–20 UI). Submit → daftar kode muncul + tombol lanjut. Judul terisi otomatis dari `?book_id=`. |
| **11. Form field** | **1 — Buku:** judul (search select, wajib). **2 — Jumlah & lokasi:** quantity (1–20), lokasi (default `UNASSIGNED`), kondisi awal (default `good`). **3 — Opsional (collapsible):** tanggal perolehan, sumber (purchase/donation/transfer/other), harga, catatan |
| **12. Validasi** | Judul wajib; quantity 1–20 (UI) / 100 (API); lokasi harus aktif; tanggal ≤ hari ini; harga ≥ 0 |
| **13. Loading** | Tombol submit spinner; hasil muncul setelah 201 |
| **14. Empty** | Pencarian judul kosong → "Judul tidak ditemukan" + tombol ke `/books` (halaman itu tidak diubah) |
| **15. Error** | Inline per field; 409 `COPY_SEQ_EXHAUSTED` → banner merah (batas 9999); 403 → `/forbidden` |
| **16. Success** | Kartu hasil berisi daftar kode + status `pending_label` + tombol "Cetak label" |
| **17. Konfirmasi** | Tidak perlu; bila quantity > 10 → dialog konfirmasi jumlah |
| **18. Responsive** | Desktop 2 kolom (form 2/3, ringkasan 1/3); mobile 1 kolom, ringkasan di atas form |
| **19. API** | `GET /api/books?search=`, `GET /api/locations`, `POST /api/copies/bulk` |
| **20. Navigasi keluar** | Label (`/copies/labels?codes=...`), Daftar (`/copies?book_id=`), Detail unit pertama |

### 7.2 Wireframe

```
┌───────────────────────────────────────────────────────────┬────────────────────┐
│ Registrasi Eksemplar                                      │ RINGKASAN JUDUL    │
│ Daftarkan salinan fisik untuk satu judul.                 │ ┌────────────────┐ │
│                                                           │ │ [cover]        │ │
│ 1 · PILIH BUKU                                            │ │ Laskar Pelangi │ │
│ [🔍 Cari judul / ISBN / penulis                     ]     │ │ Andrea Hirata  │ │
│ ┌───────────────────────────────────────────────────────┐ │ │ Fiksi          │ │
│ │ Laskar Pelangi · Andrea Hirata · 978-602-8519-67-7  ✓ │ │ │ Salinan: 5     │ │
│ └───────────────────────────────────────────────────────┘ │ └────────────────┘ │
│                                                           │                    │
│ 2 · JUMLAH & LOKASI                                       │ HASIL              │
│ Jumlah eksemplar   [－] [ 5 ] [＋]   (1–20)               │ Belum ada hasil.   │
│ Lokasi rak         [ A-01-03 — Rak Fiksi Lantai 1  ▾ ]    │                    │
│ Kondisi awal       [ Baik ▾ ]                             │                    │
│                                                           │                    │
│ 3 · DETAIL PENGADAAN (opsional)                    [▾]    │                    │
│ Diperoleh  [2026-11-20]   Sumber [Pembelian ▾]            │                    │
│ Harga      [Rp        ]   Catatan [...............]       │                    │
│                                                           │                    │
│ [Daftarkan 5 Eksemplar]  [Batal]                          │                    │
└───────────────────────────────────────────────────────────┴────────────────────┘

Setelah sukses:
│ HASIL ────────────────────────────────┐
│ PIP-EX-0007-0006  PIP-EX-0007-0007 …  │
│ 5 eksemplar dibuat · status Belum      │
│ berlabel                              │
│ [Cetak Label] [Lihat Daftar]          │
└───────────────────────────────────────┘
```

### 7.3 Aturan UX

- **UX-R01.** Registrasi **tidak** meminta kode eksemplar manual; kode selalu dibuat sistem (mencegah duplikat & salah ketik).
- **UX-R02.** Setelah registrasi, unit berstatus `pending_label`. UI **wajib** menjelaskan bahwa unit belum dapat dipinjam sebelum label diverifikasi.
- **UX-R03.** Jangan menampilkan form panjang sekaligus; kelompok 3 dilipat.
- **UX-R04.** Jika datang dari Detail Buku, judul terkunci (read-only) dengan tombol "Ganti judul".

---

## 8. Halaman: QR Scanner (`/copies/scan`)

### 8.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Scan Center |
| **2. Tujuan** | Satu tempat untuk semua pekerjaan berbasis scan dengan mode eksplisit |
| **3. Pengguna** | `admin`, `book_manager` (label/inspeksi/verifikasi), `kasir` (pinjam/kembali/cari) |
| **4. Permission** | `copies.view` + mode: `borrowings.scan` (pinjam/kembali), `copies.update` (verifikasi label), `copies.inspection.run` (inspeksi), `copies.view` (cari) |
| **5. Entry point** | Tab "Scan"; tombol "Scan" di Daftar; dari Detail; dari Transaksi (`?mode=return`) |
| **6. Layout** | Mode selector (segmented) → panel kamera (kiri) + panel hasil (kanan) → input manual → riwayat scan sesi ini |
| **7. Hierarki info** | Mode aktif → hasil terakhir (paling besar) → aksi kontekstual → antrean/keranjang |
| **8. Komponen** | `CopyModeSelector` (lokal), `QrScannerPanel`, `BaseInput`, `CopyStatusBadge`, `CopyConditionBadge`, `CopyCartList`, `ConfirmDialog` |
| **9. Tombol/aksi** | Per mode (lihat §8.3); "Aktifkan kamera" / "Matikan kamera"; input manual selalu tampil |
| **10. Interaksi** | Pilih mode → kamera aktif (atau input manual langsung fokus) → scan → debounce 1,5 detik per kode → hasil → aksi. Kode sama 2× dalam 3 detik diabaikan. |
| **11. Form field** | Input manual kode; mode kembali: outcome + kondisi + catatan + foto; mode pinjam: member lookup + keranjang |
| **12. Validasi** | Kode wajib; outcome/kondisi wajib untuk check-in; keranjang maks 10 item |
| **13. Loading** | Indikator "mencari…" di panel hasil; tombol aksi disabled selama request |
| **14. Empty** | "Arahkan kamera ke QR atau ketik kode" |
| **15. Error** | Panel merah: kode tidak dikenal, kode milik judul lain, eksemplar dipinjam, eksemplar retired, kamera tidak tersedia, izin kamera ditolak |
| **16. Success** | Panel hijau + status baru; unit masuk riwayat scan |
| **17. Konfirmasi** | Pinjam/kembali/inspeksi → konfirmasi ringkas; retire/override → `ConfirmDialog` |
| **18. Responsive** | Desktop 2 kolom; tablet 2 kolom; mobile 1 kolom (kamera 55vh + panel bawah) |
| **19. API** | `POST /api/copies/lookup`, `POST /api/borrowings/scan-borrow`, `POST /api/borrowings/scan-return`, `POST /api/inspection-sessions/{id}/scan`, `POST /api/copies/{id}/transition` |
| **20. Navigasi keluar** | Detail eksemplar, Transaksi, Pemeriksaan (sesi aktif) |

### 8.2 Mode scanner

| Mode | Label UI | Permission | Tujuan |
|---|---|---|---|
| `borrow` | Peminjaman | `borrowings.scan` + `borrowings.create` | Keranjang item + member → checkout batch |
| `return` | Pengembalian | `borrowings.scan` + `borrowings.return` | Temukan transaksi aktif + form kondisi → check-in |
| `inspect` | Pemeriksaan | `copies.inspection.run` | Scan ke sesi aktif → hasil ditemukan/catatan |
| `find` | Cari Eksemplar | `copies.view` | Tampilkan detail tanpa mutasi |
| `verify` | Verifikasi Label | `copies.update` | Tandai `applied` + `available` bila `pending_label` |

**Aturan SC-01.** Mode **wajib** dipilih eksplisit; tidak ada mode otomatis berdasarkan isi QR (mencegah aksi salah).
**Aturan SC-02.** Mode yang tidak diizinkan tidak dirender.
**Aturan SC-03.** Setelah aksi sukses, fokus kembali ke input agar scan berikutnya cepat.

### 8.3 Perilaku per mode

| Mode | Hasil scan | Panel aksi | Error khusus |
|---|---|---|---|
| `borrow` | copy + judul + status | "Tambah ke keranjang" (disabled bila tidak loanable) | `COPY_NOT_LOANABLE`, `COPY_ALREADY_ON_LOAN` |
| `return` | copy + transaksi aktif + denda berjalan | Form kondisi + "Proses Pengembalian" | `COPY_NOT_ON_LOAN`, `DOUBLE_RETURN` |
| `inspect` | copy + judul + lokasi tercatat | "Ditemukan" / "Tidak ditemukan" / "Rusak" | `COPY_OUT_OF_SCOPE`, `SESSION_NOT_ACTIVE` |
| `find` | copy + detail ringkas | "Buka Detail" | `COPY_NOT_FOUND` |
| `verify` | copy + label status | "Stiker terpasang" | sudah `applied` → info, bukan error |

### 8.4 Wireframe

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ Scan                                                          [Kamera: ON]   │
│ [ Peminjaman ][ Pengembalian ][ Pemeriksaan ][ Cari ][ Verifikasi Label ]     │
├───────────────────────────────────────┬──────────────────────────────────────┤
│ ┌───────────────────────────────────┐ │ HASIL SCAN                           │
│ │                                   │ │ PIP-EX-0007-0003                     │
│ │        [ preview kamera ]         │ │ ● Tersedia  ● Baik  Stiker Terpasang │
│ │                                   │ │ Laskar Pelangi · A-01-03             │
│ │      ┌───────────────┐            │ │                                      │
│ │      │  target box   │            │ │ [ Buka Detail ]                      │
│ │      └───────────────┘            │ │                                      │
│ └───────────────────────────────────┘ │ KERANJANG (mode Peminjaman)          │
│                                       │ ● PIP-EX-0007-0003 Laskar Pelangi    │
│ Kode eksemplar                        │ ● PIP-EX-0009-0002 Atomic Habits     │
│ [ PIP-EX-_______________ ] [Cari]     │ [Kosongkan]  [Lanjut ke Checkout]    │
│                                       │                                      │
│ Scan terakhir (sesi ini)              │                                      │
│ 10:11 PIP-EX-0007-0003 ✓              │                                      │
│ 10:10 PIP-EX-0009-0002 ✓              │                                      │
└───────────────────────────────────────┴──────────────────────────────────────┘
```

### 8.5 Implementasi kamera tanpa dependency baru (ADR-017)

```
1. if ('BarcodeDetector' in window) → new BarcodeDetector({formats:['qr_code']})
2. getUserMedia({video:{facingMode:'environment'}})
3. loop tiap ~300ms → detector.detect(video)
4. kode sama dalam < 3000ms diabaikan
5. fallback: input manual selalu terlihat
6. if (!navigator.mediaDevices) → "Kamera tidak didukung" + input manual
7. if (permission denied) → pesan + panduan izin browser + input manual
```

**Aturan SC-04.** Tidak ada library kamera baru (menjaga bundle & dependency). `qrcode.vue` hanya untuk render.
**Aturan SC-05.** Scanner USB/keyboard-wedge didukung otomatis karena input manual menerima Enter dan langsung submit.

---

## 9. Halaman: Daftar Sesi Pemeriksaan (`/copies/inspections`)

### 9.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Pemeriksaan Koleksi |
| **2. Tujuan** | Melihat sesi stock opname, progres, dan selisih |
| **3. Pengguna** | `admin` (buat), `book_manager` (jalankan) |
| **4. Permission** | `copies.inspection.view`; buat `copies.inspection.manage`; jalankan `copies.inspection.run` |
| **5. Entry point** | Tab Pemeriksaan |
| **6. Layout** | Header + tombol buat (admin) → strip ringkasan → tabel sesi |
| **7. Hierarki info** | Status sesi → progres → selisih → aksi |
| **8. Komponen** | `BaseCard`, `DataTable`, `BaseButton`, `BaseModal` (buat sesi), `BaseBadge`, `ProgressBar` (lokal) |
| **9. Tombol/aksi** | Primary "Buat Sesi" (admin); per baris: "Mulai"/"Lanjutkan"/"Lihat Ringkasan" |
| **10. Interaksi** | Klik baris → halaman jalankan (bila `in_progress`) atau ringkasan (bila selesai) |
| **11. Form field** | Buat sesi: nama, scope (semua/kategori/lokasi), tanggal, petugas, catatan |
| **12. Validasi** | Nama wajib ≤150; scope wajib bila bukan `all`; tanggal wajib |
| **13. Loading** | Skeleton tabel |
| **14. Empty** | "Belum ada sesi pemeriksaan" + tombol buat (admin) |
| **15. Error** | Banner + retry |
| **16. Success** | Toast + sesi baru muncul |
| **17. Konfirmasi** | Selesaikan sesi → dialog ringkasan dampak ("2 unit akan ditandai perlu investigasi") |
| **18. Responsive** | Tabel → kartu (nama, progres bar, status) |
| **19. API** | `GET/POST /api/inspection-sessions` |
| **20. Navigasi keluar** | `/copies/inspections/:id` |

### 9.2 Wireframe

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ Pemeriksaan Koleksi                                          [+ Buat Sesi]    │
│ Stock opname berbasis scan eksemplar                                         │
├──────────────────────────────────────────────────────────────────────────────┤
│ Sesi aktif 1 │ Unit diperiksa 412 │ Tidak ditemukan 7 │ Selesai bulan ini 2   │
├──────────────────────────────────────────────────────────────────────────────┤
│ SESI                 │ SCOPE        │ TANGGAL    │ PROGRES      │ STATUS     │
│ INS-2026-0004 Opname │ Semua        │ 20 Nov 26  │ ▓▓▓▓▓░░ 61%  │ Berjalan ▸ │
│ INS-2026-0003 Rak A  │ Lokasi A-*   │ 10 Nov 26  │ ▓▓▓▓▓▓▓ 100% │ Selesai ▸  │
└──────────────────────────────────────────────────────────────────────────────┘
```

---

## 10. Halaman: Jalankan Pemeriksaan (`/copies/inspections/:id`)

### 10.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Jalankan Pemeriksaan |
| **2. Tujuan** | Scan massal cepat di rak, dengan progres dan selisih real-time |
| **3. Pengguna** | `book_manager`, `admin` |
| **4. Permission** | `copies.inspection.run` |
| **5. Entry point** | Daftar sesi |
| **6. Layout** | Header sesi + progres besar → panel scan (kiri 55%) → daftar terakhir discan / tidak ditemukan (kanan 45%) |
| **7. Hierarki info** | Progres → hasil scan terakhir → daftar selisih |
| **8. Komponen** | `QrScannerPanel`, `ProgressBar`, `BaseInput` manual, `InspectionResultList`, `BaseButton`, `ConfirmDialog` |
| **9. Tombol/aksi** | "Selesaikan Sesi" (primary, kanan atas); per unit "Tandai tidak ditemukan" |
| **10. Interaksi** | Scan → baris masuk daftar; scroll otomatis; scan ulang memperbarui baris |
| **11. Form field** | Input manual; catatan per unit (opsional); kondisi (opsional) |
| **12. Validasi** | Kode harus dalam scope; kode retired tidak dihitung |
| **13. Loading** | Bar progres indeterminate saat memuat |
| **14. Empty** | "Belum ada unit discan" |
| **15. Error** | `COPY_OUT_OF_SCOPE` → toast + kode tidak masuk daftar |
| **16. Success** | Baris hijau + counter bertambah |
| **17. Konfirmasi** | Selesaikan sesi → ringkasan (ditemukan X, tidak ditemukan Y, dilewati Z, investigasi N) |
| **18. Responsive** | Tablet 2 kolom; mobile 1 kolom, daftar di bawah scanner |
| **19. API** | `GET /api/inspection-sessions/{id}`, `POST /{id}/scan`, `POST /{id}/complete` |
| **20. Navigasi keluar** | Kembali ke daftar sesi |

### 10.2 Wireframe (tablet landscape)

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ ← INS-2026-0004 · Opname Koleksi November     61% ▓▓▓▓▓▓░░░░  412/675       │
│                                              [ Selesaikan Sesi ]             │
├─────────────────────────────────────────────┬────────────────────────────────┤
│ ┌─────────────────────────────────────────┐ │ TERAKHIR DISCAN                │
│ │          [ preview kamera ]             │ │ 10:41 PIP-EX-0007-0003 ✓       │
│ │       ┌──────────────┐                  │ │ 10:41 PIP-EX-0009-0002 ✓       │
│ │       │ target box   │                  │ │ 10:40 PIP-EX-0011-0004 ✓       │
│ └───────┴──────────────┴──────────────────┘ │                                │
│ [ PIP-EX-__________________ ] [Catat]       │ BELUM DITEMUKAN (7)            │
│                                             │ PIP-EX-0004-0002  [Tandai]     │
│                                             │ PIP-EX-0008-0001  [Tandai]     │
└─────────────────────────────────────────────┴────────────────────────────────┘
```

---

## 11. Halaman: Pemeliharaan (`/copies/maintenance`)

### 11.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Pemeliharaan Eksemplar |
| **2. Tujuan** | Mengelola unit rusak dari laporan sampai layak kembali |
| **3. Pengguna** | `admin`, `book_manager`; `kasir` read-only |
| **4. Permission** | `copies.maintenance.view` / `copies.maintenance.manage` |
| **5. Entry point** | Tab Pemeliharaan; dari Detail/Check-in ("Kirim ke pemeliharaan") |
| **6. Layout** | Header + strip (kasus terbuka, dikerjakan, selesai bulan ini, biaya bulan ini) → filter → tabel kasus → modal detail |
| **7. Hierarki info** | Kode + judul → tingkat kerusakan → status → PIC → biaya |
| **8. Komponen** | `DataTable`, `BaseModal`, `BaseBadge`, `BaseButton`, `CopyStatusBadge`, `BaseSelect` |
| **9. Tombol/aksi** | Per baris "Buka Kasus"; di modal: "Mulai Perbaikan", "Selesai & Kembalikan", "Tidak Dapat Diperbaiki", "Batalkan" |
| **10. Interaksi** | Modal menampilkan timeline kasus + form tindakan sesuai status; setelah update, baris berubah |
| **11. Form field** | Tingkat (minor/moderate/severe), tindakan (repair_internal/repair_external/replace/retire), deskripsi, vendor, estimasi/aktual biaya, PIC, foto sebelum/sesudah, hasil akhir (layak + kondisi) |
| **12. Validasi** | Deskripsi wajib; biaya ≥ 0; selesai wajib `layak` + kondisi; unrepairable wajib alasan |
| **13. Loading** | Skeleton tabel |
| **14. Empty** | "Tidak ada kasus pemeliharaan" |
| **15. Error** | 409 `MAINTENANCE_ALREADY_OPEN` → arahkan ke kasus yang ada |
| **16. Success** | Status kasus + status eksemplar berubah konsisten |
| **17. Konfirmasi** | "Tidak dapat diperbaiki" → dialog yang menjelaskan unit akan `retired` (butuh admin) |
| **18. Responsive** | Tabel → kartu; modal menjadi halaman penuh di mobile |
| **19. API** | `GET/POST /api/maintenance`, `PUT /api/maintenance/{id}`, `POST /{id}/complete` |
| **20. Navigasi keluar** | Detail eksemplar |

### 11.2 Wireframe

```
┌──────────────────────────────────────────────────────────────────────────────┐
│ Pemeliharaan Eksemplar                                                       │
│ Terbuka 6 │ Dikerjakan 2 │ Selesai bulan ini 11 │ Biaya Rp 480.000           │
├──────────────────────────────────────────────────────────────────────────────┤
│ [Status ▾] [Tingkat ▾] [🔍 Cari kode/judul]                                  │
├───────────────┬────────────────────┬────────────┬───────────┬────────┬───────┤
│ KODE          │ JUDUL              │ TINGKAT    │ STATUS    │ PIC    │ AKSI  │
│ PIP-EX-0009-01│ Atomic Habits      │ ● Berat    │ Dikerjakan│ Siti   │ Buka  │
│ PIP-EX-0011-04│ Bumi Manusia       │ ● Ringan   │ Dilaporkan│ —      │ Buka  │
└───────────────┴────────────────────┴────────────┴───────────┴────────┴───────┘
```

---

## 12. Halaman: QR & Label (`/copies/labels`)

### 12.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Label Eksemplar |
| **2. Tujuan** | Memilih unit, mempratinjau, mencetak, dan menandai label tercetak |
| **3. Pengguna** | `admin`, `book_manager` |
| **4. Permission** | `copies.label.print` |
| **5. Entry point** | Tab Label; hasil registrasi (`?codes=`); aksi massal di Daftar |
| **6. Layout** | Kiri: pemilih unit (tab: Belum dicetak / Belum ditempel / Rusak / manual) + tombol; Kanan: preview grid label + kontrol cetak |
| **7. Hierarki info** | Jumlah dipilih → preview → tombol cetak |
| **8. Komponen** | `BaseButton`, `BaseBadge`, `LabelGrid`, `LabelPreview`, checkbox list, `BaseSelect` (80×50 / 70×40) |
| **9. Tombol/aksi** | "Pilih semua (maks 50)", "Cetak", "Tandai tercetak", "Cetak ulang terpilih" |
| **10. Interaksi** | Centang unit → preview bertambah (maks 50). "Cetak" → `window.print()` pada area cetak. Setelah dialog print ditutup, "Tandai tercetak" aktif. |
| **11. Form field** | Ukuran label, jumlah salinan per unit (1), filter status label |
| **12. Validasi** | Maksimum 50 label per cetak; unit `retired` tidak boleh dipilih |
| **13. Loading** | Preview placeholder saat memuat payload |
| **14. Empty** | "Tidak ada eksemplar yang menunggu label" |
| **15. Error** | Gagal memuat QR → tombol "Coba lagi" per label |
| **16. Success** | `label_status` berubah; daftar menyusut; toast "N label ditandai tercetak" |
| **17. Konfirmasi** | Cetak ulang label `applied` → dialog "QR tidak berubah; gunakan stiker yang sama" |
| **18. Responsive** | Desktop 2 kolom; mobile preview di bawah, cetak 1 label per halaman |
| **19. API** | `GET /api/copies/labels`, `POST /api/copies/labels/preview`, `POST /api/copies/labels/mark-printed`, `POST /api/copies/{id}/label/reprint` |
| **20. Navigasi keluar** | Daftar, Detail |

### 12.2 Wireframe

```
┌───────────────────────────────────────────────────────────────┬──────────────┐
│ Label Eksemplar                                               │ PREVIEW (8)  │
│ [ Belum dicetak (16) ][ Belum ditempel (4) ][ Rusak (1) ]     │ ┌──────────┐ │
│                                                               │ │ PinjamIn │ │
│ ☑ PIP-EX-0007-0006  Laskar Pelangi                            │ │ Perpus   │ │
│ ☑ PIP-EX-0007-0007  Laskar Pelangi                            │ │▓▓ QR ▓▓│ │
│ ☐ PIP-EX-0009-0003  Atomic Habits                             │ │PIP-EX-..│ │
│                                                               │ └──────────┘ │
│ Ukuran [ 80 × 50 mm ▾ ]      [ Pilih semua ]                  │ ┌──────────┐ │
│                                                               │ │  ...     │ │
│ [ Cetak 2 Label ]  [ Tandai Tercetak ]                        │ └──────────┘ │
└───────────────────────────────────────────────────────────────┴──────────────┘
```

**Aturan LB-UI01.** Preview menampilkan label **seukuran asli** (80×50 mm) memakai unit `mm` di CSS.
**Aturan LB-UI02.** Area cetak memakai `@media print` terisolasi di `LabelGrid`; sidebar/header disembunyikan hanya saat print.
**Aturan LB-UI03.** "Tandai tercetak" tidak otomatis dipanggil saat dialog print dibuka (browser tidak memberi event selesai yang andal).

---

## 13. Halaman: Rekonsiliasi Stok (`/copies/reconcile`)

### 13.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Rekonsiliasi Stok |
| **2. Tujuan** | Menemukan dan memperbaiki selisih `books.stock` vs jumlah salinan fisik |
| **3. Pengguna** | `admin` |
| **4. Permission** | `copies.reconcile`; terapkan `copies.reconcile.apply` |
| **5. Entry point** | Tab Rekonsiliasi |
| **6. Layout** | Header + penjelasan singkat → strip angka → tabel drift |
| **7. Hierarki info** | Selisih → judul → stok klaim vs salinan nyata → aksi |
| **8. Komponen** | `DataTable`, `BaseButton`, `BaseModal`, `BaseBadge`, `ConfirmDialog` |
| **9. Tombol/aksi** | "Hitung ulang"; per baris "Sinkronkan cache" / "Registrasi kekurangan" (membuka Registrasi dengan `book_id`) |
| **10. Interaksi** | Klik aksi → modal penjelasan + alasan wajib → terapkan → baris hilang |
| **11. Form field** | Alasan koreksi (wajib ≥10 char) |
| **12. Validasi** | Alasan wajib; hanya admin |
| **13. Loading** | Skeleton + label "menghitung…" |
| **14. Empty** | "Tidak ada selisih. Stok konsisten." |
| **15. Error** | Banner + retry |
| **16. Success** | Baris hilang + toast + log audit |
| **17. Konfirmasi** | Selalu (`ConfirmDialog`) karena mengubah angka katalog |
| **18. Responsive** | Tabel → kartu |
| **19. API** | `GET /api/copies/reconciliation`, `POST /api/copies/reconciliation/apply` |
| **20. Navigasi keluar** | `/copies/new?book_id=`, `/copies?book_id=` |

### 13.2 Wireframe

```
┌────────────────────────────────────────────────────────────────────────┐
│ Rekonsiliasi Stok                                      [Hitung ulang]  │
│ Angka "stok" pada judul harus sama dengan jumlah salinan terdaftar.    │
├────────────────────────────────────────────────────────────────────────┤
│ Judul diperiksa 214 │ Selisih 3 │ Stok klaim 1.180 │ Salinan nyata 1.163│
├──────────────────────┬──────────┬────────────┬──────────────┬──────────┤
│ JUDUL                │ STOK     │ SALINAN    │ SELISIH      │ AKSI     │
│ Laskar Pelangi       │ 12       │ 9          │ +3 (klaim)   │Sinkronkan│
│ Bumi Manusia         │ 4        │ 6          │ -2 (kurang)  │Sinkronkan│
└──────────────────────┴──────────┴────────────┴──────────────┴──────────┘
```

---

## 14. Halaman: Aktivitas & Audit (`/copies/activity`)

### 14.1 Spesifikasi

| Poin | Isi |
|---|---|
| **1. Nama** | Aktivitas Eksemplar |
| **2. Tujuan** | Menelusuri aksi sensitif lintas eksemplar (retire, override, hilang, mismatch, perubahan kondisi besar) |
| **3. Pengguna** | `admin` |
| **4. Permission** | `copies.history.view` + `activity.view` |
| **5. Entry point** | Tab Aktivitas |
| **6. Layout** | Filter (tanggal, aksi, aktor, kode) → tabel log → modal detail `before/after` |
| **7. Hierarki info** | Waktu → aksi → aktor → subjek → perubahan |
| **8. Komponen** | `DataTable`, `BaseInput` (date range), `BaseSelect`, `BaseModal` |
| **9. Tombol/aksi** | Ekspor CSV (maks 5.000 baris); "Lihat" detail |
| **10. Interaksi** | Filter langsung; detail menampilkan diff terformat (bukan JSON mentah) |
| **11. Form field** | Dari/sampai tanggal, aksi, aktor, kode eksemplar |
| **12. Validasi** | Rentang maksimum 90 hari |
| **13. Loading** | Skeleton |
| **14. Empty** | "Tidak ada aktivitas pada rentang ini" |
| **15. Error** | Banner + retry |
| **16. Success** | — |
| **17. Konfirmasi** | — |
| **18. Responsive** | Tabel → kartu (waktu + aksi + kode + aktor) |
| **19. API** | `GET /api/copies/activity` (membaca `transaction_audit_logs`) |
| **20. Navigasi keluar** | Detail eksemplar |

**Catatan.** Halaman ini **tidak** menampilkan `staff_activity_logs` (milik Manajemen Staff, tidak diubah).

---

## 15. Perluasan Halaman Buku (aditif, tanpa redesign)

### 15.1 `BooksView.vue`

| Perubahan | Detail |
|---|---|
| Kolom stok | tetap `tersedia / total` (sudah ada). Tooltip "Salinan terdaftar: N" bila `copies_count` tersedia |
| Aksi baris | tambah tombol ikon `Layers` "Eksemplar" (`copies.view`) → `/copies?book_id=:id` |
| Modal detail | tambah **satu baris** ringkas: "Eksemplar: 2 tersedia / 5 total · 1 perlu perhatian" + link "Kelola eksemplar". Tidak menambah tabel di modal |
| Tombol QR lama | tetap; label diubah menjadi "QR Judul (lama)" agar staf memahami itu bukan QR eksemplar |

**Tidak diubah:** layout, filter, form tambah/edit, preview mobile, modal QR, warna, tabel.

### 15.2 `BookEditorView.vue`

Tidak diubah kecuali satu catatan bantuan di bawah field Stok (hanya bila `COPIES_STOCK_SOURCE=copies`):

> "Stok kini dihitung dari jumlah eksemplar. Perubahan manual hanya untuk koreksi darurat dan tercatat di audit."

### 15.3 `TransactionsView.vue` (hanya integrasi)

| Perubahan | Detail |
|---|---|
| Kolom tabel | tambah "Eksemplar" (`copy_code`, `font-mono text-xs`); transaksi lama menampilkan "—" + tooltip "transaksi pra-eksemplar" |
| Modal pengembalian | pilihan kondisi sederhana → `ConditionForm` (outcome + kondisi + catatan + foto) |
| Filter | tambah filter `copy_code` |
| Tombol | tambah "Scan" (`borrowings.scan`) → `/copies/scan?mode=return` |

**Tidak diubah:** tab, kartu statistik, modal tambah peminjaman, perpanjangan, layout.

---

## 16. Spesifikasi Komponen

### 16.1 `CopyStatusBadge.vue`

| Item | Isi |
|---|---|
| Props | `status: CopyStatus`, `size?: 'sm'|'md'` |
| Render | `BaseBadge` variant + teks Indonesia |
| Peta | `available`→success/"Tersedia"; `on_loan`→info/"Dipinjam"; `maintenance`→warning/"Perbaikan"; `lost`→danger/"Hilang"; `retired`→default/"Keluar koleksi"; `pending_label`→warning/"Belum berlabel" |
| Perilaku | selalu menampilkan teks; `title` berisi definisi singkat; tidak pernah hanya warna |

### 16.2 `CopyConditionBadge.vue`

| Item | Isi |
|---|---|
| Props | `condition` |
| Render | titik berwarna + teks |
| Peta | excellent/"Sangat baik" (green), good/"Baik" (emerald), fair/"Cukup" (amber), poor/"Buruk" (orange), damaged/"Rusak" (red) |
| Perilaku | `title` menjelaskan kelayakan pinjam |

### 16.3 `QrScannerPanel.vue`

| Item | Isi |
|---|---|
| Props | `active: boolean`, `busy?: boolean`, `hint?: string` |
| Emits | `detected(code)`, `error(kind: 'unsupported'|'permission'|'camera'|'decode')` |
| State | `stream`, `detector`, `lastCode`, `lastAt`, `cameraError` |
| Perilaku | start/stop kamera pada `watch(active)`; debounce kode sama 3 detik; cleanup `getTracks().stop()` pada unmount |
| Fallback | tidak merender apa pun bila `BarcodeDetector` absen (parent menampilkan input manual) |
| Aksesibilitas | `aria-label="Pemindai QR"`, tombol stop dapat dijangkau keyboard |

### 16.4 `CopyCartList.vue`

| Item | Isi |
|---|---|
| Props | `items: {copy_code,title,status}[]`, `max?: number` |
| Emits | `remove(code)`, `clear` |
| Perilaku | item tidak loanable ditandai merah dan tidak dapat di-checkout; counter "3/10" |

### 16.5 `ConditionForm.vue`

| Item | Isi |
|---|---|
| Props | `modelValue: {outcome, condition, notes, photos}`, `mode?: 'return'|'inspect'` |
| Emits | `update:modelValue` |
| Field | outcome (segmented 3 pilihan), kondisi (select), catatan (textarea), foto (≤3) |
| Perilaku | `returned_damaged` mewajibkan catatan; `lost` menyembunyikan pilihan kondisi dan menampilkan info denda |
| Validasi | pesan di bawah field; tidak submit bila invalid |

### 16.6 `LabelGrid.vue`

| Item | Isi |
|---|---|
| Props | `labels: {copy_code,title,isbn}[]`, `size: '80x50'|'70x40'` |
| Render | grid A4 dengan CSS `mm`; 2 kolom × 4 baris (80×50); `page-break-inside: avoid` |
| Perilaku | hanya area ini tercetak (`@media print`); QR dari `qrcode.vue` 90×90 px |
| Aksesibilitas | setiap label punya teks alternatif |

### 16.7 `CopyBookPicker.vue`

| Item | Isi |
|---|---|
| Props | `modelValue?: number` |
| Emits | `update:modelValue`, `selected(book)` |
| Perilaku | search debounce 300 ms ke `GET /api/books?search=`; 10 hasil; keyboard navigable; menampilkan stok saat ini |

### 16.8 `CopyModuleTabs.vue`

| Item | Isi |
|---|---|
| Props | — |
| Perilaku | membaca `authStore.hasPermission`; menyembunyikan tab tanpa izin; menandai tab aktif dari `route.path` |
| Gaya | border-bottom primary, identik dengan tab di `TransactionsView` |

### 16.9 Komponen yang **tidak** diubah

`BaseButton`, `BaseCard`, `BaseInput`, `BaseSelect`, `BaseBadge`, `BaseModal`, `DataTable`, `ConfirmDialog`, `SearchInput`, `StatsCard`, `MainLayout`, `TheHeader`, `TheSidebar` (hanya 1 item menu baru).

---

## 17. State Standar

| State | Pola |
|---|---|
| Loading awal | Skeleton baris/kartu; jangan spinner layar penuh |
| Loading aksi | Tombol `disabled` + spinner kecil; teks tetap |
| Empty | Ikon + kalimat + aksi utama |
| Error | Banner inline `border-red-200 bg-red-50` + "Coba lagi"; error field-level untuk form |
| Success | Toast + perubahan visual di tempat (badge/baris) |
| Offline | Toast "Koneksi terputus" + retry; isian form tidak hilang |
| Partial | Tabel tetap tampil; baris gagal ditandai |

---

## 18. Responsive Behavior

| Halaman | Desktop ≥1024 | Tablet 768–1023 | Mobile <768 |
|---|---|---|---|
| Daftar | tabel 8 kolom + filter 1 baris | tabel 6 kolom + filter 2 baris | kartu, filter scroll horizontal, aksi sticky bawah |
| Detail | 2 kolom | 2 kolom sempit | 1 kolom, QR collapse, aksi sticky bawah |
| Registrasi | 2 kolom | 2 kolom | 1 kolom |
| Scan | 2 kolom | 2 kolom | kamera 55vh + panel bawah |
| Jalankan pemeriksaan | 2 kolom | 2 kolom | 1 kolom |
| Pemeliharaan | tabel + modal | tabel + modal | kartu + halaman detail |
| Label | 2 kolom | 2 kolom | 1 kolom; cetak 1 label/halaman |
| Rekonsiliasi | tabel | tabel | kartu |
| Aktivitas | tabel | tabel | kartu |

**Aturan RS-01.** Tidak ada tabel desktop yang dipaksa pada layar < 768 px; gunakan `CopyCard`.
**Aturan RS-02.** Aksi utama di mobile = `sticky bottom` di dalam container halaman (bukan mengubah header global).
**Aturan RS-03.** Target sentuh minimum 44×44 px.

---

## 19. Pemetaan API → Halaman

| Halaman | Endpoint | Catatan |
|---|---|---|
| Daftar | `GET /copies`, `GET /copies/statistics`, `GET /locations` | filter di query |
| Detail | `GET /copies/{id}`, `GET /copies/{id}/history`, `GET /copies/{id}/qr` | parallel load |
| Registrasi | `GET /books`, `GET /locations`, `POST /copies/bulk` | debounce search |
| Scan | `POST /copies/lookup`, `POST /borrowings/scan-borrow`, `POST /borrowings/scan-return`, `POST /inspection-sessions/{id}/scan` | mode-dependent |
| Pemeriksaan | `GET/POST /inspection-sessions` | |
| Jalankan | `GET /inspection-sessions/{id}`, `POST /{id}/scan`, `POST /{id}/complete` | |
| Pemeliharaan | `GET/POST /maintenance`, `PUT /maintenance/{id}`, `POST /{id}/complete` | |
| Label | `GET /copies/labels`, `POST /copies/labels/preview`, `POST /copies/labels/mark-printed` | |
| Rekonsiliasi | `GET /copies/reconciliation`, `POST /copies/reconciliation/apply` | |
| Aktivitas | `GET /copies/activity` | |
| Buku (perluasan) | `GET /books/{book}/availability` | 1 request ringan di modal |

---

## 20. File Mapping UI

| File | Status | Perubahan | Tujuan | Dependensi | Prioritas |
|---|---|---|---|---|---|
| `src/router/index.ts` | ubah | +10 route `/copies/*` dengan `meta.permission` | akses modul | views baru | P0 |
| `src/components/layout/TheSidebar.vue` | ubah | +1 item menu "Eksemplar" | entry point | permission | P0 |
| `src/services/copyService.ts` | baru | 14 fungsi API eksemplar | data layer | `api.ts` | P0 |
| `src/services/locationService.ts` | baru | CRUD lokasi | form & filter | `api.ts` | P1 |
| `src/services/inspectionService.ts` | baru | sesi & scan | pemeriksaan | `api.ts` | P1 |
| `src/services/maintenanceService.ts` | baru | kasus pemeliharaan | pemeliharaan | `api.ts` | P1 |
| `src/services/bookService.ts` | ubah | +`getBookCopies`, `getAvailability` | perluasan buku | — | P1 |
| `src/types/index.ts` | ubah | +`BookCopy`, `CopyStatus`, `CopyCondition`, `LabelStatus`, `CopyEvent`, `InspectionSession`, `CopyMaintenance`, `Location` | tipe | — | P0 |
| `src/views/copies/CopiesView.vue` | baru | Daftar | §5 | copyService | P0 |
| `src/views/copies/CopyDetailView.vue` | baru | Detail | §6 | copyService | P0 |
| `src/views/copies/CopyRegisterView.vue` | baru | Registrasi | §7 | copyService, locationService | P0 |
| `src/views/copies/CopyScanView.vue` | baru | Scan Center | §8 | copyService, QrScannerPanel | P0 |
| `src/views/copies/InspectionsView.vue` | baru | Daftar sesi | §9 | inspectionService | P1 |
| `src/views/copies/InspectionRunView.vue` | baru | Jalankan sesi | §10 | inspectionService | P1 |
| `src/views/copies/MaintenanceView.vue` | baru | Pemeliharaan | §11 | maintenanceService | P1 |
| `src/views/copies/CopyLabelsView.vue` | baru | Label | §12 | copyService, qrcode.vue | P1 |
| `src/views/copies/CopyReconcileView.vue` | baru | Rekonsiliasi | §13 | copyService | P2 |
| `src/views/copies/CopyActivityView.vue` | baru | Aktivitas | §14 | copyService | P2 |
| `src/components/copies/CopyStatusBadge.vue` | baru | badge status | semua halaman | BaseBadge | P0 |
| `src/components/copies/CopyConditionBadge.vue` | baru | badge kondisi | semua halaman | BaseBadge | P0 |
| `src/components/copies/CopyModuleTabs.vue` | baru | tab modul | semua halaman | router | P0 |
| `src/components/copies/QrScannerPanel.vue` | baru | kamera | Scan, Pemeriksaan | BarcodeDetector | P0 |
| `src/components/copies/CopyCartList.vue` | baru | keranjang | Scan | — | P1 |
| `src/components/copies/ConditionForm.vue` | baru | form kondisi | Scan, Transaksi | — | P1 |
| `src/components/copies/LabelGrid.vue` | baru | grid cetak | Label | qrcode.vue | P1 |
| `src/components/copies/CopyBookPicker.vue` | baru | pilih judul | Registrasi | bookService | P1 |
| `src/components/copies/CopyCard.vue` | baru | kartu mobile | Daftar, Rekonsiliasi | badge | P1 |
| `src/components/copies/StatsStrip.vue` | baru | 4 angka ringkas | Daftar, Pemeliharaan | — | P2 |
| `src/views/BooksView.vue` | ubah | +aksi Eksemplar, +1 baris modal, label QR lama | perluasan | copyService | P1 |
| `src/views/BookEditorView.vue` | ubah (opsional) | +teks bantuan stok | konsistensi | — | P2 |
| `src/views/TransactionsView.vue` | ubah | +kolom Eksemplar, +ConditionForm, +filter, +tombol Scan | integrasi | ConditionForm | P1 |
| `src/components/common/*` | **tidak diubah** | — | hindari regresi | — | — |
| `src/views/DashboardView.vue` | **tidak diubah** | — | batasan scope | — | — |
| `src/views/ConfirmationsView.vue` | ubah (aditif) | +kolom `copy_code` pada daftar peminjaman menunggu; tombol konfirmasi memakai endpoint yang sama | Permintaan anggota (pinjam/kembali) harus terlihat eksemplarnya sebelum dikonfirmasi | copyService | P1 |
| `src/views/{Members,Users,Fines,Reports,Reviews,Notifications,Settings,Roles,StaffManagement,MediaStorage,Categories,Login,Forbidden}View.vue` | **tidak diubah** | — | batasan scope | — | — |
| `src/components/layout/TheHeader.vue`, `MainLayout.vue` | **tidak diubah** | — | batasan scope | — | — |
| `tailwind.config.js`, `src/style.css` | **tidak diubah** | — | design system global | — | — |

---

## 21. Urutan Prioritas UI

1. **P0** — Daftar, Detail, Registrasi, Scan, badge, tabs, services, route, sidebar.
2. **P1** — Label, Pemeriksaan (list + run), Pemeliharaan, perluasan Buku & Transaksi, `ConditionForm`, `LabelGrid`.
3. **P2** — Rekonsiliasi, Aktivitas, `StatsStrip`, `CopyCard` mobile, ekspor CSV.

**Aturan PRI-01.** P0 harus dapat dipakai tanpa P1: registrasi → daftar → detail → verifikasi label manual sudah cukup untuk cutover terbatas.
**Aturan PRI-02.** P2 tidak boleh menunda P0; rekonsiliasi boleh manual (SQL) sementara.

---

## 22. Checklist UI/UX

- [ ] Hanya 1 item menu sidebar baru
- [ ] Tidak ada perubahan pada 14 halaman lain, header, sidebar layout, token, font
- [ ] Semua badge menampilkan teks, bukan hanya warna
- [ ] Semua aksi ireversibel memakai `ConfirmDialog` dengan dampak
- [ ] Scan selalu punya input manual
- [ ] Semua tabel punya empty/loading/error state
- [ ] Mobile tidak memakai tabel desktop
- [ ] Form > 6 field memakai halaman, bukan modal
- [ ] Tidak ada dependency baru
- [ ] Print label hanya mencetak `LabelGrid`
