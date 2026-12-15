# REDESIGN WEB STAFF — BERBASIS EKSEMPLAR

Rancangan ini disusun **di atas kapasitas yang sudah ada** (book copies selesai).
Tidak ada migrasi, tabel, kolom, atau slug permission baru. Semua kebutuhan
dipetakan ke endpoint yang sudah nyata ada.

---

## 1. Prinsip rancangan

| # | Prinsip | Konsekuensi UI |
|---|---|---|
| 1 | **Satu layar untuk satu pelayanan** | `/circulation` menggantikan `/transactions` + `/confirmations` sebagai jalur kerja harian |
| 2 | **Anggota adalah konteks, bukan filter** | panel anggota wajib terisi sebelum transaksi |
| 3 | **Eksemplar adalah unit kerja, judul adalah informasi** | input utama = `copy_code` (scan), bukan dropdown judul |
| 4 | **Mode hibrida harus terlihat** | header menampilkan mode stok aktif (`judul` / `eksemplar`) dan apakah eksemplar wajib |
| 5 | **Navigasi mengikuti pekerjaan, bukan tabel DB** | 17 menu datar → 4 grup kerja |
| 6 | **Kesiapan rollout diukur, bukan ditebak** | Konsol Kesiapan membaca statistik nyata sebelum flag diaktifkan |
| 7 | **Tanpa slug baru** | semua gate memakai 80 slug existing |
| 8 | **Tidak ada solusi sementara** | bila butuh endpoint baru, ditandai dependensi, bukan ditambal di FE |

---

## 2. Arsitektur informasi (navigasi baru)

### 2.1 Sebelum vs sesudah

| Sekarang | Sesudah |
|---|---|
| 17 item datar | **4 grup**, 11 item teratas, sisanya menjadi sub-navigasi |
| Menu "Transaksi" + "Konfirmasi" | **1 menu "Sirkulasi"** (5 mode internal) |
| Menu "Buku" dan "Eksemplar" terpisah tanpa hubungan | **Koleksi** → Buku, Eksemplar (dengan sub-nav 8 halaman), Rak & Lokasi, Kategori |
| Opname/Pemeliharaan/Rekonsiliasi tak terlihat | menjadi sub-nav di Eksemplar + pintasan di dashboard |
| Notifikasi hanya notifikasi anggota | **bell staff** + halaman Notifikasi (tab Anggota / Operasional) |

### 2.2 Struktur menu target

```
LAYANAN
  ├─ Sirkulasi            /circulation            (baru)
  ├─ Denda                /fines
  └─ Member               /members

KOLEKSI
  ├─ Buku                 /books
  ├─ Eksemplar            /copies                 (hub + sub-nav)
  │    ├─ Daftar          /copies
  │    ├─ Registrasi      /copies/new
  │    ├─ Scan            /copies/scan
  │    ├─ Label           /copies/labels
  │    ├─ Opname          /copies/inspections
  │    ├─ Pemeliharaan    /copies/maintenance
  │    ├─ Rekonsiliasi    /copies/reconcile
  │    ├─ Aktivitas       /copies/activity
  │    └─ Kesiapan        /copies/readiness     (baru)
  ├─ Rak & Lokasi         /locations
  └─ Kategori             /categories

WAWASAN
  ├─ Laporan & Statistik  /reports
  └─ Moderasi Ulasan      /reviews

SISTEM
  ├─ Pengguna             /users, /staff-management, /roles
  ├─ Notifikasi           /notifications         (tab Anggota / Operasional)
  ├─ Storage Media        /media-library
  └─ Pengaturan           /settings
```

Aturan: sub-nav Eksemplar tampil sebagai baris tab di bawah judul halaman
(bukan di sidebar), sehingga sidebar tetap pendek.

### 2.3 Peta route

| Route baru | Komponen | Permission |
|---|---|---|
| `/circulation` | `CirculationView.vue` | `borrowings.view` **atau** `confirmations.view` |
| `/copies/readiness` | `CopiesReadinessView.vue` | `copies.view` |
| `/transactions` | **redirect** → `/circulation` | — |
| `/confirmations` | **redirect** → `/circulation?tab=requests` | — |

`/transactions` dan `/confirmations` dipertahankan sebagai route (redirect) agar
bookmark lama tidak mati; komponen lamanya tidak dipakai lagi.

---

## 3. Unified Sirkulasi (inti rancangan)

### 3.1 Kerangka

```
┌ Sirkulasi ────────────────────────────────────────────────┐
│ [Peminjaman][Pengembalian][Perpanjangan][Pengajuan 3][Riwayat]  │  ← segmented
│ Mode stok: *judul*  ·  Eksemplar wajib: *tidak*              │  ← status flag (WG-05)
├───────────────────────────────────────────────────────────┤
│ Anggota: [🔍 cari nama/nomor/NIK]                           │
│ ▸ A.md Fauzi · M012 · Siswa · aktif · 2/3 · denda 0         │  ← MemberContextBar
├───────────────────────────────────────────────────────────┤
│ Workspace (berubah per mode)                                │
└───────────────────────────────────────────────────────────┘
```

- Mode terakhir disimpan di `localStorage`; `?tab=` menang atas preferensi.
- Badge pengajuan diambil dari `GET /confirmations/counts`.
- Baris "Mode stok / Eksemplar wajib" **hanya tampil** bila nilainya bukan default
  (`copies` atau `true`), agar tidak menambah kebisingan.

### 3.2 Mode Peminjaman (eksemplar-first)

| Langkah | Aksi UI | Endpoint yang dipakai |
|---|---|---|
| 1 | pilih anggota | `GET /members/search`, `GET /members/{id}/borrowings` |
| 2 | scan `copy_code` / QR eksemplar (input utama, autofocus) | `POST /copies/lookup` |
| 3 | eksemplar valid → tampil judul, lokasi, kondisi; masuk keranjang | — |
| 4 | (fallback) cari judul bila `enforce_checkout=false` | `GET /books?search=` |
| 5 | ringkasan: anggota, daftar eksemplar, jatuh tempo | — |
| 6 | submit (idempoten) | `POST /borrowings/checkout` + `Idempotency-Key` |
| 7 | receipt: kode eksemplar, jatuh tempo, tombol cetak | — |

**Aturan keranjang**

- Satu `copy_code` hanya boleh muncul sekali (backend juga menolak).
- Eksemplar `circulation_status != available` → baris merah + alasan dari lookup.
- Eksemplar `condition` poor/damaged → peringatan, tetap boleh jika kebijakan mengizinkan.
- Batas item mengikuti `CopyCheckoutService::MAX_ITEMS` (server menolak lebih).
- Bila `enforce_checkout=true`: input judul **disembunyikan**, diganti pesan
  "Scan label eksemplar" + tautan ke `/copies/labels` bila label belum ada.
- Submit membutuhkan `borrowings.create` **dan** `borrowings.approve`
  (backend menolak aktivasi langsung tanpa `borrowings.approve`).

**Fallback mode judul** (hibrida): hanya aktif bila `enforce_checkout=false`;
tetap memakai `POST /borrowings` lama. UI memberi label jelas "tanpa eksemplar".

### 3.3 Mode Pengembalian

| Langkah | Aksi UI | Endpoint |
|---|---|---|
| 1 | pilih anggota → daftar pinjaman aktif dengan `copy_code` | `GET /members/{id}/borrowings` |
| 2 | pilih 1..n pinjaman / scan `copy_code` | `POST /copies/lookup` |
| 3 | per baris: **outcome** (kembali baik / kembali rusak / hilang) | — |
| 4 | per baris: kondisi akhir (`excellent…damaged`) | — |
| 5 | foto bukti (maks 5, untuk rusak/hilang) | `POST /copies/evidence` (multipart `photo`) → path dikirim ke `checkin.photos[]` |
| 6 | submit | `POST /borrowings/{id}/checkin` |
| 7 | receipt: denda per kasus + tautan `/fines?member=` | — |

Aturan:
- `outcome` wajib; `lost` memaksa kondisi `lost` dan memicu alur kehilangan eksemplar.
- Jalur lama `POST /borrowings/{id}/return` **tidak dipakai** UI baru (R-04).
- Denda tampil **setelah** check-in berhasil (belum ada endpoint pratinjau denda
  per eksemplar — dicatat sebagai dependensi opsional, bukan penghalang).

### 3.4 Mode Perpanjangan

- Daftar pinjaman aktif + `copy_code` + jumlah perpanjangan terpakai.
- Tombol aktif hanya bila pinjaman `active` **dan** `due_date >= hari ini`
  (mengikuti keputusan **D-05a**; sekaligus menutup **G-01** yang belum diperbaiki
  di backend — UI memberi peringatan, backend tetap sumber kebenaran).
- Submit: `POST /borrowings/{id}/extend`.
- Bila ada pengajuan pending untuk pinjaman yang sama: tombol diganti "Lihat di
  Pengajuan" (mencegah double renewal).

### 3.5 Mode Pengajuan (inbox terpadu)

Empat jenis, **satu daftar**, filter jenis/status/pencarian:

| Jenis | Sumber data | Aksi |
|---|---|---|
| Peminjaman | `GET /confirmations/borrowings` | `POST /borrowings/{id}/confirm` \| `/reject` |
| Pengembalian | `GET /confirmations/returns` | `POST /borrowings/{id}/confirm-return` \| `/reject-return` |
| Perpanjangan | `GET /confirmations/extensions` | `POST /extensions/{id}/approve` \| `/reject` |
| Pendaftaran anggota | `GET /confirmations/registrations` | **dipindah** ke `/members?tab=requests` (D-01) |

Detail pengajuan menampilkan:
- anggota + kelayakan terkini (kuota, denda, blokir)
- buku **dan** `requested_copy_code` (bila anggota memilih eksemplar)
- status terkini pinjaman/eksemplar (bila sudah berubah → tombol nonaktif + alasan)

Konflik: backend membalas `409`/`422`; UI menyegarkan daftar dan menampilkan
alasan apa adanya (tidak menyembunyikan).

### 3.6 Mode Riwayat

`GET /borrowings` dengan filter: jenis, status, `source` (meja/mobile), petugas,
rentang tanggal, dan kolom `copy_code`. Kartu detail memuat jejak eksemplar
(`GET /copies/{id}/history` bila `copies.history.view`).

---

## 4. Kontrak endpoint per mode (reuse, tanpa endpoint baru)

| Kebutuhan | Endpoint | Permission |
|---|---|---|
| cari anggota | `GET /members/search` | `members.view` |
| ringkasan anggota | `GET /members/{id}`, `/members/{id}/borrowings`, `/members/{id}/fines` | `members.view`, `members.fines.view` |
| cari judul (fallback) | `GET /books` | publik |
| lookup eksemplar | `POST /copies/lookup`, `/copies/lookup/batch` | `copies.view` |
| checkout | `POST /borrowings/checkout` | `borrowings.create` + `borrowings.approve` |
| pinjam tanpa eksemplar (hibrida) | `POST /borrowings` | `borrowings.create` |
| check-in | `POST /borrowings/{id}/checkin` | `borrowings.return` |
| perpanjangan | `POST /borrowings/{id}/extend` | `borrowings.approve` |
| objek pengajuan | `GET /confirmations`, `/borrowings`, `/returns`, `/extensions`, `/counts` | `confirmations.view` |
| aksi pengajuan | `confirm`, `reject`, `confirm-return`, `reject-return`, `extensions/{id}/approve`, `/reject` | `borrowings.approve/reject`, `borrowings.return.approve`, `extensions.approve/reject` |
| riwayat | `GET /borrowings` | `borrowings.view` |
| upload bukti | `POST /copies/evidence` (multipart `photo`, maks ukuran dari server) | `copies.status.update` |
| denda anggota | `GET /members/{id}/fine-details`, `POST /members/{id}/pay-fines` | `members.fines.view` / `members.fines.pay` |

Tidak ada endpoint baru pada rancangan inti. Satu **opsional** (tidak menghalangi):
`POST /borrowings/return-preview` untuk estimasi denda sebelum simpan.

---

## 5. Hub Eksemplar & sub-navigasi

`/copies` menjadi hub dengan sub-nav seragam di semua halaman eksemplar:

```
[Daftar] [Registrasi] [Scan] [Label] [Opname] [Pemeliharaan] [Rekonsiliasi] [Aktivitas] [Kesiapan]
```

Perbaikan yang diminta (semua memakai endpoint existing):

| # | Perbaikan | Endpoint |
|---|---|---|
| 1 | Filter cepat **"Perlu tindakan"**: `pending_label` menua, `needs_investigation`, `lost` | `GET /copies?status[]=...&sort=created_at&dir=asc` |
| 2 | Kolom ringkas: kode, judul, status, kondisi, lokasi, terakhir diperiksa | `GET /copies` |
| 3 | Aksi baris kontekstual (transisi, kondisi, QR, riwayat) sesuai permission | `POST /copies/{id}/transition`, `/condition`, `/qr` |
| 4 | Tautan silang: dari detail buku → eksemplar judul itu | `GET /books/{book}/copies` |
| 5 | Indikator jumlah per status di header hub | `GET /copies/statistics` |

---

## 6. Konsol Kesiapan Rollout (`/copies/readiness`)

Halaman **hanya-baca** yang menjawab satu pertanyaan: *"sudah aman
mengaktifkan mode eksemplar?"*

| Blok | Isi | Sumber |
|---|---|---|
| Status flag aktif | `stock_source`, `enforce_checkout` (dari mode yang tampak di UI/behavior) | konfigurasi terpasang, ditampilkan apa adanya |
| Distribusi eksemplar | total, per status, `loanable` | `GET /copies/statistics` |
| Kesiapan label | jumlah `pending_label`, eksemplar tanpa lokasi | `GET /copies?status[]=pending_label` |
| Keselarasan stok | `stock_total` vs `copies_active`, `drifted`, `over`, `under` | `GET /copies/reconciliation/summary` |
| Daftar judul bermasalah | judul dengan `drifted/over/under` | `GET /copies/reconciliation` |
| Rekomendasi | **Tahan** / **Siap dengan catatan** / **Siap** berdasarkan aturan di §6.1 | dihitung di UI |
| Langkah berikutnya | tautan ke Label, Opname, Rekonsiliasi | — |

### 6.1 Aturan rekomendasi (dihitung di klien, ambang eksplisit)

| Kondisi | Rekomendasi |
|---|---|
| `pending_label > 0` | **Tahan** — label belum lengkap |
| `drifted > 0` | **Tahan** — stok judul dan eksemplar belum selaras |
| `loanable = 0` padahal ada pinjaman aktif | **Tahan** — data eksemplar tidak realistis |
| `pending_label = 0`, `drifted = 0`, `loanable > 0` | **Siap** (dengan catatan jumlah eksemplar per judul) |

Halaman **tidak** mengubah `.env` dan tidak menulis apa pun. Ia hanya memberi
bukti; pengaktifan flag tetap operasi manual yang terdokumentasi.

---

## 7. Notifikasi staff & dashboard

### 7.1 Bell staff

- Sumber: `GET /staff-notifications?limit=…` (unread count), `POST /read-all`, `POST /{id}/read`.
- Ditempatkan di topbar (sebelah profil), polling 60 detik.
- Klik item → deep-link: eksemplar bermasalah → `/copies/{id}`; opname → `/copies/inspections/{id}`.
- Halaman `/notifications` mendapat tab **Operasional** (staff) di samping tab Anggota.

### 7.2 Dashboard

Tambahan kartu (memakai endpoint existing):

| Kartu | Isi | Sumber |
|---|---|---|
| Antrean Pengajuan | jumlah pinjam/kembali/perpanjang menunggu | `GET /confirmations/counts` |
| Eksemplar Perlu Tindakan | `pending_label` + `needs_investigation` + `lost` | `GET /copies/statistics` |
| Kesiapan Rollout | 1 baris status + tautan | `/copies/readiness` (ringkasan) |
| Terlambat (dengan kode eksemplar) | daftar 5 teratas | `GET /borrowings/overdue` |

---

## 8. RBAC rancangan (tanpa slug baru)

| Halaman/aksi | Gate |
|---|---|
| Buka `/circulation` | `borrowings.view` **atau** `confirmations.view` |
| Checkout eksemplar | `borrowings.create` + `borrowings.approve` |
| Pinjam tanpa eksemplar (hibrida) | `borrowings.create` |
| Check-in / kembali | `borrowings.return` |
| Setujui/tolak kembali | `borrowings.return.approve` |
| Perpanjangan | `borrowings.approve` |
| Approve/tolak pinjam | `borrowings.approve` / `borrowings.reject` |
| Approve/tolak perpanjangan | `extensions.approve` / `extensions.reject` |
| Inbox pengajuan | `confirmations.view` |
| Hub & halaman eksemplar | `copies.view` (+ `copies.*` per aksi) |
| Konsol kesiapan | `copies.view` |
| Notifikasi staff | `copies.view` |
| Riwayat eksemplar | `copies.history.view` |
| Unggah bukti foto | `copies.status.update` — bila tidak ada, tombol unggah **disembunyikan** dan check-in tetap bisa tanpa foto |
| Bell notifikasi staff | `copies.view` — bila tidak ada, bell tidak ditampilkan |

Perilaku: tombol tanpa izin **disembunyikan**; aksi tanpa izin dari backend
diterjemahkan menjadi pesan "Butuh izin X" (bukan error mentah).

---

## 9. State & pesan yang wajib ada

| Kondisi | Tampilan |
|---|---|
| Belum pilih anggota | workspace disabled + "Cari anggota untuk mulai" |
| Eksemplar tidak ditemukan | error inline di input scan, fokus tetap |
| Eksemplar tidak `available` | baris merah + status + saran (mis. "sedang dipinjam") |
| `enforce_checkout=true` & judul dipilih | blok + arahkan scan |
| Checkout ditolak (stok/kondisi/kuota) | tampilkan `errors` backend apa adanya |
| `409`/`422` karena data berubah | banner + muat ulang data |
| Anggota diblokir/denda | banner + tautan `/fines?member=` |
| Pinjaman terlambat (D-05a) | tombol perpanjangan nonaktif + alasan |

---

## 10. Diagram alur

### 10.1 Checkout eksemplar

```mermaid
flowchart TD
    A[Pilih anggota] --> B[Scan copy_code]
    B --> C{lookup}
    C -->|tidak ada| B1[Error + fokus ulang]
    C -->|tidak available| B2[Baris merah + alasan]
    C -->|available| D[Masuk keranjang]
    D --> E{Batch valid?}
    E -->|tidak| D
    E -->|ya| F[POST /borrowings/checkout + Idempotency-Key]
    F -->|201| G[Receipt: kode eksemplar + jatuh tempo]
    F -->|409/422| H[Banner + saran tindakan]
    F -->|tanpa borrowings.approve| I[Pesan izin]
```

### 10.2 Check-in

```mermaid
flowchart TD
    A[Pilih anggota] --> B[Pinjaman aktif + copy_code]
    B --> C[Pilih / scan]
    C --> D[Outcome + kondisi]
    D --> E{rusak/hilang?}
    E -->|ya| F[Upload foto bukti maks 5]
    E -->|tidak| G[POST checkin]
    F --> G
    G -->|200| H[Receipt + denda + tautan bayar]
    G -->|409| I[Data berubah, muat ulang]
```

### 10.3 Rollout flag

```mermaid
flowchart LR
    A[Konsol Kesiapan] --> B{pending_label = 0?}
    B -->|tidak| C[Tahan: selesaikan label]
    B -->|ya| D{drifted = 0?}
    D -->|tidak| E[Tahan: rekonsiliasi]
    D -->|ya| F[Ubah env manual + restart]
    F --> G[Verifikasi: statistik & checkout]
```

---

## 11. Kriteria penerimaan rancangan

| ID | Kriteria |
|---|---|
| WA-01 | Staff dapat melayani pinjam **hanya** dengan scan label eksemplar |
| WA-02 | Satu aksi dapat meminjamkan beberapa eksemplar (batch, idempoten) |
| WA-03 | Staff dapat mengembalikan eksemplar dengan outcome + kondisi + foto |
| WA-04 | Setiap baris transaksi menampilkan `copy_code` yang dapat dicari |
| WA-05 | Perpanjangan terlambat diblokir (D-05a) dan alasannya terlihat |
| WA-06 | Pengajuan mobile (3 jenis) diproses dari satu inbox |
| WA-07 | Pendaftaran anggota diproses dari Manajemen Member (D-01) |
| WA-08 | `/transactions` & `/confirmations` menjadi redirect, tidak ada link mati |
| WA-09 | Sidebar ≤ 11 item teratas, eksemplar punya sub-nav tetap |
| WA-10 | Konsol Kesiapan memberi rekomendasi Tahan/Siap sesuai §6.1 |
| WA-11 | Notifikasi staff terlihat (bell + halaman) dan dapat ditandai dibaca |
| WA-12 | Tidak ada slug permission baru (tetap 80) |
| WA-13 | Tidak ada migrasi/tabel/kolom baru |
| WA-14 | Mode hibrida selalu terlihat (flag tampil di header bila bukan default) |

---

## 12. Risiko rancangan

| # | Risiko | Mitigasi |
|---|---|---|
| WR-01 | Label belum lengkap → checkout gagal massal | Konsol Kesiapan + gate flag |
| WR-02 | Dua jalur kembali (lama vs checkin) | UI hanya memakai `checkin`; jalur lama ditandai legacy |
| WR-03 | Eksemplar hilang tanpa tindak lanjut | kartu dashboard + filter "Perlu tindakan" |
| WR-04 | Data eksemplar hasil backfill tidak akurat | konsol rekonsiliasi sebelum flag |
| WR-05 | `available_stock` berubah saat flag `copies` aktif | komunikasi + uji di dev lebih dulu |
| WR-06 | Staff bingung dua mode | label mode di header + panduan singkat di halaman |

---

## 13. Di luar lingkup

- Migrasi/penambahan tabel, kolom, atau slug permission.
- Perubahan `books.stock` menjadi kolom turunan.
- Reservasi/antrean buku.
- Pratinjau denda sebelum check-in (butuh endpoint baru).
- Redesign mobile.
