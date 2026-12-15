# SPESIFIKASI HALAMAN — Hybrid Library Service (Web Staff)

Status: **DESAIN. Tidak ada file Vue dibuat/diubah.**

Aturan utama dokumen ini: **memperluas halaman yang ada lebih dulu**. Dari 18 halaman yang sudah ada, hanya **3** yang perlu diubah secara berarti, **2** perlu perbaikan kecil, dan **0 halaman baru** diusulkan untuk Phase 1–2.

---

## 1. Prinsip

1. **Nol halaman baru bila bisa diperluas.** Halaman Transaksi sudah menjadi rumah sirkulasi; menambah halaman "Sirkulasi" akan menduplikasi state, permission, dan tabel.
2. **Wajib ikut design system yang ada** (§2). Tidak ada palet baru, tidak ada radius baru.
3. **Tidak ada toast.** `vue-toastification` terpasang sebagai dependency tetapi **tidak diregistrasi** di `main.ts`. Gunakan blok alert inline seperti `TransactionsView.vue:363-372`.
4. **Setiap halaman wajib punya 3 state**: loading, kosong, error. `api.ts` hanya `console.error` pada 422/5xx — halaman yang lupa menampilkan error akan tampak kosong tanpa penjelasan (`AUDIT-FRONTEND.md` FE-02).
5. **Semua aksi mutasi dijaga `hasPermission()`**, dan server tetap otoritatif.

---

## 2. Design System (acuan wajib)

Sumber: `web-staff-vite/tailwind.config.js` + pola di 17 dari 18 view.

| Token | Nilai |
|---|---|
| Primary | emerald — `50 #ecfdf5`, `100 #d1fae5`, `500 #10b981`, `600 #059669`, `700 #047857`, `900 #064e3b` |
| Font | Inter |
| Radius kartu | `rounded-xl` |
| Radius input/tombol | `rounded-lg` |
| Bayangan | `shadow-sm` |
| Border | `border-gray-200` |

**Pola kelas baku:**

| Elemen | Kelas |
|---|---|
| Shell | `space-y-6` |
| Judul | `text-2xl font-bold text-gray-900` |
| Subjudul | `text-gray-500` |
| Kartu | `bg-white rounded-xl shadow-sm border border-gray-200` |
| Input | `px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500` |
| Header tabel | `px-6 py-3 text-xs font-semibold text-gray-600 uppercase tracking-wider` |
| Footer paginasi | `bg-gray-50 border-t` |
| Alert sukses | `p-4 bg-green-50 border border-green-200 rounded-xl text-green-600` |
| Alert error | `p-4 bg-red-50 border border-red-200 rounded-xl text-red-600` |
| Alert info | `p-4 bg-blue-50 border border-blue-200 rounded-xl text-blue-600` |
| Badge | `<BaseBadge variant="success\|warning\|danger\|info\|default">` |
| Bahasa | Indonesia |

**Dilarang:** `rounded-3xl`, palet slate/cyan, gradient hero, `<table>`/`<button>` native (semua ini adalah pola `FinesView.vue` yang menyimpang — lihat `AUDIT-FRONTEND.md` FE-18).

---

## 3. Ringkasan Perubahan Halaman

| Halaman | Aksi | Skala |
|---|---|---|
| `MembersView.vue` | **Perluas** — panel detail 360°, form "tanpa akun", typeahead | Besar |
| `TransactionsView.vue` | **Perluas** — mode "Meja", pencarian anggota, pinjam 1 langkah | Besar |
| `FinesView.vue` | **Perbaiki** — agregat server, selaraskan design system | Sedang |
| `ConfirmationsView.vue` | **Perbaiki kecil** — badge jumlah per tab, tautan silang | Kecil |
| `DashboardView.vue` | **Perbaiki kecil** — kartu "Perlu Tindakan" | Kecil |
| `SettingsView.vue` | **Perbaiki** — `meta.permission`, simpan ke backend | Sedang |
| `components/common/DataTable.vue` | **Perluas** — dukungan server-side pagination | Kecil (satu file) |
| `components/common/SearchInput.vue` | **Perluas** — prop `debounce` | Kecil (satu file) |

Tidak ada halaman baru.

---

## 4. `MembersView.vue` — perluasan

### 4.1. Tujuan

Menjadi **satu tempat** staf menjawab: *"Siapa orang ini, boleh pinjam atau tidak, sedang memegang apa, punya denda berapa?"* — tanpa berpindah halaman.

### 4.2. Data

| Kebutuhan | Endpoint |
|---|---|
| Daftar | `GET /members?search&status&type&page&per_page` (sudah ada) |
| Panel detail | `GET /members/{id}/overview` (**baru**, lihat `SPESIFIKASI-API.md` §3.1) |
| Daftar tipe keanggotaan | `GET /membership-types` (sudah ada, `permission:membership_types.view`) |
| Buat/ubah | `POST /members`, `PUT /members/{id}` (sudah ada) |
| Blokir | `POST /members/{id}/toggle-status` (sudah ada) |

### 4.3. Perubahan kolom tabel

| Kolom sekarang | Perubahan |
|---|---|
| `photo` | tetap |
| `member_id` | tetap (`font-mono text-sm text-primary-600`) |
| `name` | tetap, sub-baris: `phone` |
| `email` | **ganti** menjadi sub-baris di `name` (menghemat lebar; email sering `null` setelah DECISION-01) |
| `nim_nip` | **HAPUS.** Tidak ada di skema. Ganti dengan **`membership_type.name`**. |
| `type` | tetap |
| `status` | tetap, **tambah** indikator blokir-denda terpisah (lihat 4.5) |
| `fines` | tetap (`total_fines`), tombol "Kelola Denda" → `/fines?search=` |
| `qr` | **ganti perilaku** — lihat 4.6 |
| `actions` | tambah tombol **"Pinjamkan"** (buka Transaksi dengan member terpilih) |

### 4.4. Form tambah/ubah anggota

Field sekarang (`:432-450`): `nim_nip`(wajib), `name`(wajib), `email`(wajib), `password`(wajib saat create), `phone`, `type`(wajib), `address`, `photo`.

**Setelah perubahan** — mengikuti `SPESIFIKASI-API.md` §2.2:

| Field | Wajib | Catatan |
|---|---|---|
| Nama Lengkap | ya | |
| No. HP | ya | jadi kunci pencarian utama untuk anggota tanpa email |
| Tipe Keanggotaan (`membership_type_id`) | ya | **menggantikan** `type` sebagai sumber kebijakan; `type` tetap dikirim untuk kompatibilitas |
| Email | **tidak** | **BERGANTUNG DECISION-01** |
| Password | **tidak** | hanya muncul bila email diisi; `required_with:email` |
| Alamat | ya | |
| Nomor Identitas | tidak | **BERGANTUNG DECISION-02**; sembunyikan bila jawabannya "tidak" |
| Status awal | pilihan | "Aktif langsung" (butuh `members.approve`) / "Menunggu persetujuan" |
| Foto | tidak | |

**UX kunci:** tambahkan pemisah visual di dalam form —

```
┌─ Data Anggota ─────────────────────┐
│ Nama, HP, Alamat, Tipe             │
└────────────────────────────────────┘
┌─ Akun Aplikasi (opsional) ─────────┐
│ Email, Password                    │
│ ⓘ Kosongkan bila anggota tidak     │
│   memakai aplikasi mobile.         │
└────────────────────────────────────┘
```

Tanpa pemisah ini, staf akan terus mengira email wajib — itulah sumber blokir saat ini.

### 4.5. Panel detail (menggantikan modal detail sekarang)

Modal sekarang (`:461-525`) hanya menampilkan 6 field dan **tidak** menampilkan pinjaman aktif, denda per kasus, atau status blokir. Ganti dengan **panel samping 420px** (`fixed right-0 top-0 h-screen`) atau perluas modal ke `size="xl"`.

**Isi, berurutan:**

1. **Header** — foto, nama, `member_id` (mono), badge status, badge blokir-denda bila `is_blocked_by_fine`.
2. **Baris aksi** — `Pinjamkan`, `Kelola Denda`, `Ubah`, `Blokir`/`Aktifkan`. Masing-masing dijaga permission yang sesuai.
3. **Kotak kebijakan** (dari `overview.policy`) — 4 angka: Maks. Buku, Lama Pinjam, Maks. Perpanjangan, Denda/Hari. **Wajib ditampilkan** karena `Member::getMaxBooksAllowed()` punya fallback hardcode; staf harus bisa melihat aturan mana yang berlaku.
4. **Kuota** — `open_loans / max_books` dengan progress bar emerald, atau badge merah "Kuota penuh".
5. **Pinjaman aktif** — tabel ringkas: Judul, Jatuh Tempo, Sisa Waktu (merah bila ≤ 0), tombol `Kembalikan`.
6. **Denda** — total outstanding + daftar kasus (`code`, `status`, `outstanding_amount`), tombol `Bayar`.
7. **Riwayat** — 10 transaksi terakhir: Judul, Pinjam, Kembali, Kondisi, Denda.
8. **Info keanggotaan** — email (atau "—" + label "tanpa akun"), HP, alamat, tanggal daftar.

**State wajib:**

- Loading → skeleton 3 blok (`animate-pulse`), bukan spinner penuh.
- Error → alert merah + tombol "Coba lagi".
- `has_login_account === false` → badge info "Tanpa akun aplikasi" di header.

### 4.6. QR — ganti perilaku

**Sekarang:** staf mengetik password anggota, password disematkan plaintext ke QR (`:219-241`).

**Setelah:** QR hanya berisi `{ "type": "member", "member_id": "M012" }` — tanpa kredensial. Alasan keamanan: `AUDIT-FRONTEND.md` FE-08.

Bila alur login-via-QR masih dibutuhkan, gunakan token berumur pendek dari endpoint terpisah — **tetapi itu di luar lingkup dokumen ini** dan butuh keputusan keamanan sendiri. Untuk Phase 1–2, cukup: QR = identitas, bukan kredensial.

**Catatan kompatibilitas:** mobile `ScanMode.LOGIN` masih ada di `QRScannerScreen.kt:29` dan mengharapkan field `password` di QR. Menghapusnya **memutus** alur login-QR. Karena itu perubahan ini **REQUIRES BUSINESS DECISION** — lihat DECISION-17.

### 4.7. Kriteria penerimaan

- [ ] Staf bisa membuat anggota **tanpa** email/password dan anggota langsung bisa dipinjamkan buku.
- [ ] Anggota tanpa akun tampil dengan badge "Tanpa akun aplikasi".
- [ ] Kolom `nim_nip` hilang dari tabel, form, dan detail.
- [ ] Panel detail menampilkan pinjaman aktif, denda, dan kebijakan dalam satu kali buka.
- [ ] Kebijakan yang tampil cocok dengan yang dipakai backend (uji: anggota tanpa `membership_type_id` → fallback per `type`).
- [ ] Pencarian tidak mengirim lebih dari 1 request per 400 ms.
- [ ] Semua aksi mutasi tersembunyi bila permission tidak ada.

---

## 5. `TransactionsView.vue` — perluasan

### 5.1. Tujuan

Menjadi **meja sirkulasi**: staf memindai/mengetik satu kode, melihat konteks, lalu menyelesaikan pinjam **atau** kembali **tanpa berpindah halaman**.

### 5.2. Struktur baru

Tab sekarang: `Peminjaman Aktif` | `Riwayat Pengembalian`.

**Tambah satu tab di depan: `Meja`** (`activeTab: 'counter'`). Tab lama tidak diubah.

```
[ Meja ] [ Peminjaman Aktif ] [ Riwayat Pengembalian ]
```

### 5.3. Isi tab "Meja"

**Baris 1 — pencarian/scan universal**

```
┌────────────────────────────────────────────────────────────┐
│ 🔍  Scan QR atau ketik nomor anggota / ISBN…      [Cari]   │
└────────────────────────────────────────────────────────────┘
```

- Input `text` dengan `autofocus`, memanggil `GET /circulation/lookup?code=` (`SPESIFIKASI-API.md` §3.2) setelah **debounce 400 ms** atau Enter.
- Bila hasil `kind === "member"` → tampilkan kartu anggota (5.4).
- Bila `kind === "book"` → tampilkan kartu buku (5.5).
- Bila tidak dikenali → alert info "Kode tidak dikenali. Coba nomor anggota, ISBN, atau pindai QR."

**Mengapa satu kotak:** staf di meja tidak tahu (dan tidak perlu tahu) apakah yang dipindai adalah kartu anggota atau QR buku. Satu kotak, dua kemungkinan, satu endpoint.

### 5.4. Kartu anggota (hasil lookup)

```
┌──────────────────────────────────────────────────────────────┐
│ 👤 Budi Santoso            M012 · Mahasiswa    [Aktif]      │
│ 0812… · 2/3 buku · Denda Rp 0                                │
│                                                              │
│ Pinjaman aktif:                                              │
│  • Laskar Pelangi       jatuh tempo 15 Nov (hari ini)  [Kembalikan] │
│  • Bumi Manusia         jatuh tempo 22 Nov (7 hari)    [Kembalikan] │
│                                                              │
│ [ + Pinjamkan Buku ]                                         │
└──────────────────────────────────────────────────────────────┘
```

- Bila `eligible_to_borrow === false` → tombol `Pinjamkan` **disabled** + alert kuning berisi `block_reasons` (mis. "Punya denda belum lunas", "Kuota penuh", "Anggota diblokir").
- Tombol `Kembalikan` per baris membuka modal pengembalian yang sudah ada (`:626-698`), hanya dengan `selectedBorrowing` terisi.

### 5.5. Kartu buku (hasil lookup)

```
┌──────────────────────────────────────────────────────────────┐
│ 📕 Laskar Pelangi — Andrea Hirata      ISBN 978…             │
│ Stok 3 · Dipinjam 2 · Tersedia 1                             │
│                                                              │
│ Sedang dipegang:                                             │
│  • M012 Budi Santoso — jatuh tempo 15 Nov (terlambat)        │
│  • M045 Sari Dewi   — jatuh tempo 20 Nov                     │
│                                                              │
│ [ + Pinjamkan ke anggota… ]                                  │
└──────────────────────────────────────────────────────────────┘
```

- `[ + Pinjamkan ke anggota… ]` membuka typeahead anggota (5.6) lalu memanggil `POST /borrowings` dengan `activate: true`.
- Bila `available_stock === 0` → tombol disabled + teks "Stok habis".
- **Batas jujur:** daftar "sedang dipegang" bisa memuat lebih dari `stock` baris bila data tidak konsisten (lihat `BUSINESS-RULES.md` BR-14). Bila itu terjadi, tampilkan badge peringatan: "Data stok tidak konsisten".

### 5.6. Pemilih anggota (menggantikan `<select>`)

**Sekarang:** `BaseSelect` berisi maksimum 100 anggota (`fetchOptions` → `per_page: 100`). Anggota ke-101 tidak bisa dipilih.

**Setelah:** komponen typeahead memakai `GET /members?mode=lookup&search=`:

- Input teks + dropdown hasil (maks 20).
- Setiap baris: `label` dari server (`M012 · Budi Santoso · 0812…`).
- Baris menampilkan badge kuota (`2/3`) dan titik merah bila punya denda.
- Navigasi keyboard: ↑ ↓ Enter Esc.
- Bila tidak ada hasil → "Tidak ada anggota cocok. [Daftarkan anggota baru]" → membuka form anggota.

**Ini satu-satunya perubahan yang benar-benar menutup kebutuhan "pencarian anggota cepat & akurat".** Tanpa ini, meja sirkulasi tidak bisa melayani anggota ke-101.

### 5.7. Tombol "Pinjam Langsung"

Modal "Peminjaman Baru" (`:768-821`) sekarang menampilkan info:

> "Peminjaman akan dibuat dengan status **pending** dan perlu dikonfirmasi di halaman Konfirmasi."

**Setelah:** tambah **satu checkbox** di modal yang sama:

```
[ ] Selesaikan sekarang (langsung aktif)
    ⓘ Memerlukan izin menyetujui peminjaman.
```

- Centang → `POST /borrowings` dengan `activate: true` + `book_condition`.
- Tidak dicentang → perilaku sekarang (`pending`).
- Checkbox **hanya tampil** bila `hasPermission('borrowings.approve')`.
- Default: **tidak dicentang** (jangan mengubah perilaku diam-diam).

**Mengapa satu checkbox, bukan halaman baru:** alur lama tetap utuh untuk role yang tidak boleh mengaktifkan langsung, dan tidak ada rute/permission/service baru.

### 5.8. Perbaikan kecil lain

- `fetchCounts()` sekarang memakai **4 request probe** (`:91-107`). Ganti dengan satu panggilan `GET /confirmations/counts` yang sudah ada (dipakai `badgeStore`), atau `GET /borrowings?per_page=1` sekali dengan filter status gabungan. Hemat 3 request per muat halaman.
- `SearchInput` diberi `debounce: 400` (lihat §9).

### 5.9. Kriteria penerimaan

- [ ] Satu kotak pencarian menerima nomor anggota, ISBN, dan QR anggota/buku.
- [ ] Anggota ke-500 bisa dipilih lewat typeahead.
- [ ] Pinjam langsung selesai dalam satu modal, tanpa pindah halaman, untuk role yang berhak.
- [ ] Checkbox "Selesaikan sekarang" tidak terlihat bagi role tanpa `borrowings.approve`.
- [ ] Pengembalian dari kartu anggota langsung mengisi modal pengembalian.
- [ ] Data stok tidak konsisten memunculkan peringatan, bukan angka menyesatkan.

---

## 6. `FinesView.vue` — perbaikan

### 6.1. Dua masalah

1. **Angka salah:** `stats` dihitung `reduce` atas halaman yang tampil (`:61-67`). Total outstanding berubah setiap pindah halaman.
2. **Desain menyimpang:** `rounded-3xl`, palet slate/cyan, gradient hero, `<table>`/`<button>` native, eyebrow "Financial Control".

### 6.2. Perbaikan

1. Ganti `stats` computed dengan `summary` dari respons server (`SPESIFIKASI-API.md` §2.6).
2. Selaraskan visual: `rounded-xl`, `BaseCard`, `BaseButton`, `BaseBadge`, `DataTable`, header tabel baku, judul `text-2xl font-bold text-gray-900`, subjudul "Kelola denda dan pembayaran".
3. Hapus eyebrow "Financial Control" dan gradient hero. Bila tetap ingin ada ringkasan di atas, pakai 3 `StatsCard` seperti `DashboardView`.

**Catatan:** perbaikan #2 murni kosmetik dan tidak mengubah logika. Bila ada alasan bisnis untuk tema "finance" yang berbeda, itu **REQUIRES BUSINESS DECISION** — tetapi belum ada dokumentasi yang menyebutkannya, jadi default-nya adalah menyelaraskan.

### 6.3. Kriteria penerimaan

- [ ] Total outstanding sama di halaman 1 dan halaman 3.
- [ ] Palet emerald, radius `rounded-xl`, komponen base dipakai.
- [ ] Pembayaran sebagian tetap berfungsi dan menampilkan `partially_paid`.

---

## 7. `ConfirmationsView.vue` — perbaikan kecil

Halaman ini sudah baik: 4 tab, permission per tab, aksi approve/reject lengkap. Cukup:

1. **Tambah tautan silang** — dari tab `borrowings` ke kartu anggota (panel detail), dari tab `returns` ke detail pinjaman. Tujuan: staf bisa memeriksa konteks sebelum menyetujui.
2. **Badge jumlah per tab** sudah ada di kartu statistik; pastikan ikut ter-refresh setelah aksi (sekarang memanggil `badgeStore.fetchConfirmationCount()`, sudah benar).
3. **Pencarian client-side** (`:97`) tetap untuk sekarang; catat sebagai batas skalabilitas — bila data pending melewati ~500 baris, pindah ke `GET /confirmations/{tab}?search=`.

Tidak ada perubahan struktur.

---

## 8. `SettingsView.vue` — perbaikan

1. **Tambah `meta.permission: 'settings.view'`** di `router/index.ts:107-110`. Sekarang rute tanpa guard, padahal backend mewajibkan `settings.view`.
2. **Ganti penyimpanan `localStorage` dengan API.** Sekarang `auth.ts:221-243` menyimpan pengaturan hanya di browser. Backend sudah menyediakan `PUT /settings/{key}`, `POST /settings/bulk`, `POST /settings/reset` (`routes/api.php:372-374`) dan **tidak dipakai UI sama sekali**.

**Mengapa penting untuk Hybrid Library:** nilai `fine_per_day`, `fine_grace_days`, `max_fine_per_book`, `max_extensions`, `extension_days` dibaca langsung oleh `FineCalculatorService`, `Borrowing::calculateFine()`, dan `ExtensionRequestController`. Bila staf mengubahnya di UI dan hanya tersimpan di `localStorage`, **aturan denda tidak berubah** — staf akan mengira sudah mengubah kebijakan padahal tidak. Ini bug diam-diam yang berdampak uang.

**Batas:** menampilkan/menyunting `fine_per_day` global bertabrakan dengan DECISION-11 (per tipe vs global). Sampai keputusan diambil, tampilkan catatan: "Tarif ini berlaku global. Tarif per tipe keanggotaan diatur di halaman Tipe Keanggotaan." — tetapi halaman Tipe Keanggotaan **belum ada di sidebar** (`membership_types` punya endpoint, tidak punya view).

---

## 9. Perubahan Komponen Bersama

### 9.1. `SearchInput.vue` — tambah `debounce`

```ts
// props
modelValue: string
placeholder?: string
debounce?: number   // BARU, default 0 (perilaku lama)
```

Default `0` menjaga semua pemakaian lama tidak berubah. Halaman yang butuh: `Members`, `Transactions`, `Fines`, `Books`, `Users`, `Staff` → set `:debounce="400"`.

**Lazier alternative:** debounce di setiap view dengan `watch` + `setTimeout`. Lebih banyak kode, lebih mudah lupa. Ubah komponennya — satu tempat.

### 9.2. `DataTable.vue` — tambah server-side pagination

```ts
// props baru, semuanya opsional
serverSide?: boolean        // default false → perilaku lama
total?: number              // total baris dari server
page?: number               // halaman aktif (v-model:page)
perPage?: number            // sudah ada

// emit baru
'update:page': [page: number]
```

Bila `serverSide === true`:

- Jangan `slice()` data (server sudah memotong).
- Jangan sort internal (server yang mengurutkan).
- Footer memakai `total` untuk menghitung `totalPages`.
- Klik halaman → emit `update:page`, bukan mengubah state internal.

**Mengapa:** 6 halaman sekarang menulis footer paginasi sendiri (`Members`, `Users`, `Books`, `Transactions`, `Staff`, `Fines`), masing-masing ±25 baris. Menambah satu halaman server-paginated berarti menulis ulang 25 baris lagi.

**Risiko:** `DataTable` dipakai 12 tempat. Perubahan harus **aditif murni** — semua prop baru opsional dengan default yang mempertahankan perilaku. Tidak ada halaman yang perlu diubah agar tetap bekerja.

---

## 10. Yang **TIDAK** Dibuat

| Tidak dibuat | Alasan |
|---|---|
| Halaman `/circulation` baru | `TransactionsView` sudah menjadi rumah sirkulasi; tab "Meja" cukup |
| Halaman detail anggota `/members/:id` | Panel samping cukup; rute baru berarti guard, breadcrumb, dan state baru |
| Halaman tipe keanggotaan | Sudah ada endpoint, tapi **belum ada view**. **GAP nyata** — lihat §11 |
| Halaman audit log | `StaffManagementView` sudah punya modal aktivitas; perluas nanti |
| Halaman antrean/reservasi | Di luar lingkup (ADR-009 menyatakan reservasi out of scope) |
| Halaman manajemen eksemplar | Dilarang oleh batasan tugas (model stok dipertahankan) |

---

## 11. Gap yang Jujur Harus Disebut

**Tipe keanggotaan tidak punya UI.** `membership_types` adalah sumber kebijakan pinjam (`max_books`, `loan_duration_days`, `max_renewals`, `fine_per_day`) dan punya 5 endpoint (`GET/POST/PUT/DELETE /membership-types`), tetapi **tidak ada satu pun view** yang memakainya — `membershipService.ts` lengkap dan **tidak pernah dipanggil**.

Konsekuensi untuk Hybrid Library: staf tidak bisa mengubah kebijakan pinjam dari UI. Selama ini hanya bisa lewat seeder/DB.

**Rekomendasi:** ini satu-satunya halaman baru yang benar-benar dibutuhkan, tetapi **bukan** untuk Phase 1. Phase 1 cukup memakai tipe yang sudah ada; halaman pengelolaan tipe masuk Phase 3 (lihat `IMPLEMENTATION-ROADMAP.md`). Menambahkannya lebih awal akan menunda fitur inti (pendaftaran tanpa akun + pinjam satu langkah).

**Batas lain yang harus disebut:**

- `MemberController::borrowings` (`GET /members/{id}/borrowings`) ada dan berfungsi, tetapi panel detail memakai `overview` yang membatasi 10 baris. Riwayat panjang butuh halaman atau "muat lebih banyak".
- `DataTable` tidak mendukung kolom dinamis/resize; panel detail memakai tabel ringkas custom.
- Tidak ada dukungan cetak (slip pinjam, bukti kembali). Dokumen arsitektur `book-copies` menyebut ADR-006 "browser print first" — bisa dipakai nanti, tetapi di luar lingkup.
