# 12 — STAFF DASHBOARD (Modul Komunitas)

Status: **DESIGN ONLY.** Mengikuti pola web staff existing (Vue 3 + TypeScript + Tailwind + Pinia + Headless UI + lucide icons).

---

## 1. Prinsip

| # | Prinsip |
|---|---|
| W-1 | **Modul**, bukan aplikasi baru: satu grup sidebar "Komunitas" |
| W-2 | Reuse komponen existing: tabel, filter bar, pagination, modal konfirmasi, toast |
| W-3 | Permission via `meta.permission` (router) + `hasPermission` (sidebar) + backend `permission:*` |
| W-4 | Tidak menampilkan data sensitif member (NIK, alamat, denda, pinjaman) |
| W-5 | Setiap aksi destruktif memerlukan konfirmasi + alasan tertulis |
| W-6 | Semua angka di dashboard memiliki sumber query nyata; tidak ada placeholder |

---

## 2. Navigasi & Route

Grup baru setelah **Wawasan**:

```
Komunitas
  ├── Ringkasan Komunitas      /community                 community.view
  ├── Antrean Moderasi         /community/reports         community.reports.view
  ├── Konten & Komentar        /community/content         community.reports.view
  ├── Pengguna & Sanksi        /community/users           community.reports.view
  ├── Riwayat Moderasi         /community/history         community.history.view
  ├── Banding                  /community/appeals         community.appeals.review
  └── Pengaturan Komunitas     /community/settings        community.settings.manage
```

Route detail: `/community/reports/:id`, `/community/cases/:id`, `/community/users/:id`.
Guard: `meta.permission`; badge pada item "Antrean Moderasi" memakai `badgeStore` (pola `reviewBadge` yang sudah ada, endpoint `/api/community/overview`).

Moderasi ulasan lama (`/reviews`) tetap ada sampai Fase 6; sidebar menampilkan keduanya dengan label berbeda ("Moderasi Ulasan (lama)" dan "Komunitas"). Setelah migrasi, `/reviews` diarahkan ke `/community/content?type=comment`.

---

## 3. Halaman

### W-SR-01 Ringkasan Komunitas — `/community`

```
┌ Kartu metrik (4) ────────────────────────────────────────────┐
│ Laporan Baru 7   Menunggu 12   Kasus Aktif 9   Aksi Hari Ini 11│
└──────────────────────────────────────────────────────────────┘
┌ Antrean prioritas tinggi (tabel 5 baris) ────────────────────┐
│ Jenis | Cuplikan | Alasan | Prioritas | Waktu | Aksi          │
└──────────────────────────────────────────────────────────────┘
┌ Dua kolom ────────────────────────┬──────────────────────────┐
│ Konten tersembunyi (7 hari)       │ Sanksi aktif (5)         │
│ - 6 komentar, 1 list              │ - 3 restriksi komentar   │
│                                    │ - 1 suspend              │
└───────────────────────────────────┴──────────────────────────┘
```

- Semua kartu menautkan ke halaman terfilter.
- Data dari `A-01`; tidak ada grafik dekoratif kecuali tren aksi 7 hari (line chart existing Chart.js).
- States: loading skeleton kartu, error banner dengan retry, empty state "Tidak ada laporan menunggu".

### W-SR-02 Antrean Moderasi — `/community/reports`

Filter bar: `status` (default pending), `priority`, `jenis` (comment/list/user), `assignee` (me/unassigned), `q` (ID/cuplikan/username), rentang tanggal. Tombol `Terapkan`/`Reset`.

Tabel kolom: `ID`, `Jenis`, `Cuplikan` (120 char, truncate + tooltip), `Pelapor`, `Alasan`, `Prioritas` (chip warna), `Waktu`, `Status`, `Moderator`, `Aksi`.

Aksi baris: `Buka` → detail; `Ambil` (assign ke saya, `A-04`).

Bulk: tidak ada bulk action (mencegah salah tindak massal). Pagination server-side.

### W-SR-03 Detail Laporan — `/community/reports/:id`

Layout dua kolom (kiri 2/3, kanan 1/3):

```
KIRI                                          KANAN
┌ Konteks konten ───────────────────┐        ┌ Keputusan ─────────────────┐
│ Komentar oleh @budi (aktif)       │        │ [No Violation]             │
│ "isi komentar ..."                │        │ [Peringatan]               │
│ status: visible | spoiler: tidak  │        │ [Sembunyikan Konten]       │
└───────────────────────────────────┘        │ [Hapus Konten]             │
┌ Laporan (3) ──────────────────────┐        │ [Batasi Fitur]             │
│ Pelapor @rina — harassm...        │        │ [Suspend Akun]             │
│ Pelapor @dian — spam ...          │        │ Durasi [7 ▾] hari          │
└───────────────────────────────────┘        │ Alasan* (textarea 1000)    │
┌ Riwayat objek ────────────────────┐        │ Kode alasan [spam ▾]       │
│ 2026-01-02 hide oleh mod1 ...     │        │ [ ] Beri tahu pemilik      │
└───────────────────────────────────┘        │ [Terapkan Tindakan]        │
                                             └────────────────────────────┘
```

- Tombol tindakan difilter berdasarkan permission; yang tidak berhak **disembunyikan** (bukan disabled) dan backend tetap menolak.
- Klik `Terapkan` → modal konfirmasi merangkum aksi + durasi + alasan → submit `A-07`.
- Setelah sukses: toast, status laporan diperbarui, panel keputusan terkunci.
- `alasan` wajib; tombol disabled sampai terisi.
- Tidak menampilkan identitas pelapor ke pihak mana pun di luar staff.

### W-SR-04 Konten & Komentar — `/community/content`

Tab: `Komentar` | `Reading List`.

Tabel komentar: `ID`, `Buku`, `Penulis`, `Cuplikan`, `Status` (visible/hidden/removed), `Laporan`, `Dibuat`, aksi `Lihat`/`Sembunyikan`/`Hapus`.
Tabel list: `Judul`, `Pemilik`, `Visibilitas`, `Buku`, `Status`, `Laporan`, aksi serupa.

Filter: status, ada laporan, rentang tanggal, pencarian.
Aksi langsung dari tabel memakai modal alasan (tetap tercatat sebagai `moderation_actions` dengan kasus otomatis bila belum ada).

### W-SR-05 Pengguna & Sanksi — `/community/users`

Daftar pengguna dengan kolom: `Username`, `Nama`, `Status akun`, `Keanggotaan`, `Sanksi aktif`, `Aksi moderasi (total)`, `Bergabung`, aksi `Detail`.

Detail `/community/users/:id`:
- Ringkasan akun (username, nama, status, keanggotaan aktif/tidak, tanggal bergabung).
- Sanksi aktif + riwayat (aksi, moderator, alasan, masa berlaku).
- Form: `Batasi Fitur` (tipe + durasi), `Suspend` (durasi), `Cabut restriksi`.
- **Tidak ada** tab pinjaman/denda.

### W-SR-06 Riwayat Moderasi — `/community/history`

Tabel append-only: `Waktu`, `Moderator`, `Aksi`, `Target`, `Alasan`, `Status` (aktif/dibatalkan). Filter moderator/aksi/tanggal. Tombol `Batalkan` membuka modal alasan → `A-08`.
Tidak ada tombol edit/hapus. Ekspor CSV/PDF memakai util existing (opsional, fase 6).

### W-SR-07 Banding — `/community/appeals`

Tabel: `ID`, `Pengguna`, `Sanksi`, `Aksi asal`, `Pesan`, `Diajukan`, aksi `Tinjau`.
Modal/panel: pesan banding, konteks sanksi, `Setujui`/`Tolak` + catatan keputusan (`A-17`). Setujui → konfirmasi bahwa sanksi dibalik.

### W-SR-08 Pengaturan Komunitas — `/community/settings`

Form: panjang maksimum komentar, ambang prioritas otomatis, durasi default sanksi, jumlah tautan maksimum, kata terlarang (tag input), aktif/nonaktif banding. Validasi angka; simpan `A-18`. Setiap perubahan dicatat audit (`settings.updated`).

---

## 4. Matriks Akses Halaman

| Halaman | admin | moderator | member_manager | kasir | book_manager |
|---|---|---|---|---|---|
| Ringkasan | ✓ | ✓ | ✓ | ✗ | ✗ |
| Antrean | ✓ | ✓ | ✓ | ✗ | ✗ |
| Detail laporan | ✓ | ✓ | ✓ | ✗ | ✗ |
| Konten | ✓ | ✓ | ✗ | ✗ | ✗ |
| Pengguna & sanksi | ✓ | ✓ (restrict) | ✓ (restrict) | ✗ | ✗ |
| Suspend | ✓ | ✗ | ✗ | ✗ | ✗ |
| Riwayat | ✓ | ✓ | ✗ | ✗ | ✗ |
| Banding | ✓ | ✓ | ✗ | ✗ | ✗ |
| Pengaturan | ✓ | ✗ | ✗ | ✗ | ✗ |

---

## 5. Komponen Reusable Baru

| Komponen | Fungsi |
|---|---|
| `CommunityStatCard.vue` | kartu metrik + link |
| `ReportQueueTable.vue` | tabel antrean + filter |
| `ContentPreview.vue` | render konten aman (plain text, truncate, spoiler) |
| `ModerationActionPanel.vue` | panel aksi + validasi alasan |
| `RestrictionBadge.vue` | status sanksi (aktif/kedaluwarsa) |
| `ModerationTimeline.vue` | riwayat aksi per objek |
| `ReasonSelect.vue` | pilihan alasan standar |
| `ConfirmActionModal.vue` | konfirmasi generik (jika belum ada) |

Gunakan komponen existing (`AppTable`/`Pagination`/`Toast`) bila tersedia di `src/components/common`; jangan membuat tabel kedua.

---

## 6. State & Error

| State | Perilaku |
|---|---|
| Loading | Skeleton tabel 8 baris |
| Empty | Ilustrasi teks + penjelasan + link ke modul terkait |
| Error 403 | Halaman `ForbiddenView` (pola router existing) |
| Error 404 | "Laporan tidak ditemukan" + kembali ke antrean |
| Error 409 | Toast "Aksi sudah pernah diterapkan/dibalik" |
| Error jaringan | Banner dengan retry |
| Sukses aksi | Toast + refresh data + badge diperbarui |

Tidak ada optimistic update untuk aksi moderasi: selalu tunggu respons server (audit harus pasti).

---

## 7. Responsif

- ≥1280 px: layout dua kolom pada detail.
- 768–1279 px: satu kolom, panel keputusan menjadi sticky di bawah konten.
- <768 px: tabel berubah menjadi kartu ringkas (pola existing `MembersView` bila ada), filter di drawer.
- Aksi tetap dapat dijangkau tanpa hover (mobile tidak punya hover).

---

## 8. Integrasi & Perubahan Existing

| File existing | Perubahan |
|---|---|
| `src/components/layout/TheSidebar.vue` | tambah grup "Komunitas" + filter permission + badge |
| `src/router/index.ts` | tambah 8 route + guard `meta.permission` |
| `src/stores/badge.ts` | tambah `pendingCommunityReports` (polling 60 detik, hanya bila permission) |
| `src/services/index.ts` | ekspor `communityService` |
| `src/views/ReviewsView.vue` | tetap; tambah tautan ke `/community/content` |
| `src/components/common/*` | reuse; tambah komponen §5 |

Tidak ada perubahan pada `api.ts` (interceptor existing sudah menangani 401/403).
