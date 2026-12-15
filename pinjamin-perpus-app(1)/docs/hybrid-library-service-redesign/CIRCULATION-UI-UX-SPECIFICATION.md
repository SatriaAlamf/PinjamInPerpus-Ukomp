# CIRCULATION UI/UX SPECIFICATION

Spesifikasi layar **SIRKULASI** untuk Web Staff (Vue 3 + Tailwind + Headless UI).
Mengikuti pola UI existing (`ConfirmationsView`, `TransactionsView`). Ini dokumen
untuk implementasi, bukan dokumentasi post-mortem.

---

## 1. Tujuan & prinsip

| Prinsip | Terjemahan ke UI |
|---|---|
| Satu tempat | Satu halaman, lima mode, tanpa berpindah halaman |
| Anggota dulu | Konteks anggota wajib sebelum transaksi |
| Validasi terlihat | Status per baris + ringkasan, bukan hanya tombol mati |
| Sedikit modal | Kerja utama di panel; modal hanya konfirmasi + alasan tolak |
| Cepat | Pencarian debounce, keyboard, scan HID |
| Konsisten | Pakai komponen existing, tidak memperkenalkan desain baru |

---

## 2. Kerangka halaman

### 2.1 Header

```
Judul:      "Sirkulasi"
Deskripsi:  "Pusat pelayanan peminjaman, pengembalian, perpanjangan, dan
             pengajuan anggota."
Aksi kanan: [Muat ulang]   [Pengajuan (3)]   <- badge; klik pindah ke tab Pengajuan
```

### 2.2 Mode selector (segmented)

Tombol: `Peminjaman`, `Pengembalian`, `Perpanjangan`, `Pengajuan (N)`, `Riwayat`.

- Aktif: `BaseButton variant="primary"`; tidak aktif `variant="ghost"`.
- `N` pada Pengajuan = jumlah pending (dari `GET /circulation/counts`), polling
  30 detik (diwarisi pola `badgeStore`).
- Mode terakhir tersimpan di `localStorage` (kecuali link `?tab=` lebih kuat).

### 2.3 Konteks anggota (MemberContextBar) — hanya untuk 3 mode transaksi

Kartu di bawah selector. Berisi:

```
[avatar] A.md Fauzi · M012 · Siswa · [AKTIF] · 2/3 pinjaman · [terlambat 1] · denda Rp 0
         NIK 3273****0001 · SMA N 1 · tel 08** **** 1234
[Ganti anggota] [Detail] [Kosongkan]
```

- Nilai dari `GET /members/{id}` + `GET /members/{id}/borrowings` (agregat
  server opsional A1).
- Tombol transaksi di workspace **disabled** sampai konteks terisi.
- Data sensitif (NIK, telepon) **disamarkan**; tombol "tampilkan" per field.
- Anggota non-aktif: konteks tetap bisa ditampilkan (untuk melihat alasan),
  semua aksi disabled + badge alasan.

### 2.4 Workspace

| Mode | Layout desktop | Konten |
|---|---|---|
| Peminjaman | 2 kolom (utama 1fr + ringkasan 360px) | BookSearch + Basket | Summary |
| Pengembalian | 2 kolom | Daftar pinjaman aktif + pilih | Summary |
| Perpanjangan | 2 kolom | Daftar pinjaman aktif + durasi | Summary |
| Pengajuan | 2 kolom (list 360px + detail 1fr) | master-detail | |
| Riwayat | 1 kolom | Filter + DataTable | |

---

## 3. Mode Peminjaman

### 3.1 Panel cari/scan buku

```
[ / Cari atau scan ISBN/QR......................]  (fokus otomatis)
[v] Hanya yang tersedia   [Kategori ▾]
Hasil (maks 8):
  Pemrograman Web · Abdul Kadir · ISBN 979-.. · [7 tersedia] [+]
  Basis Data    · ...      · ISBN 978-.. · [0 tersedia · Habis]
```

- Debounce 300ms, minimal 2 karakter, `GET /books?search=&available=&category_id=`.
- Angka ketersediaan dari definisi tunggal (perbaikan F-07).
- `+`/Enter menambah ke keranjang.
- Input scan menerima JSON QR / ISBN / teks (lihat §6).

### 3.2 Keranjang (TransactionBasket)

```
Keranjang (3):
[1] Pemrograman Web   ISBN 979..   [Kondisi serah ▾ good]   [x]
[2] Basis Data        ISBN 978..   [Kondisi serah ▾ good]   [x]   ⚠ Tidak tersedia
[3] Algoritma         ISBN 978..   [Kondisi serah ▾ good]   [x]
```

Per baris: status badge (Valid / Tidak tersedia / Sudah ada / Kuota), kondisi
serah (good/fair/poor) untuk mode 1-langkah.

### 3.3 Ringkasan (panel kanan, sticky)

```
Anggota: A.md Fauzi · M012 · kuota 2/3
3 buku · 2 valid · 1 tidak valid
Durasi: 7 hari · Pinjam: 05 Jan · Jatuh tempo: 12 Jan
────────────────────
[ Simpan peminjaman ]   <- disabled bila ada invalid / tanpa anggota
```

- `POST /circulation/loans/preview` saat keranjang berubah (debounce).
- `aria-live="polite"` pada ringkasan.

### 3.4 Hasil

Panel ringkasan berubah menjadi **receipt**:

```
Peminjaman selesai ✓
  M012 · A.md Fauzi · oleh Petugas A · 05 Jan 10:12
  #501 Pemrograman Web   jatuh tempo 12 Jan
  #502 Algoritma         jatuh tempo 12 Jan
[Cetak] [Transaksi baru] [Lihat di riwayat]
```

---

## 4. Mode Pengembalian

### 4.1 Daftar pinjaman aktif anggota

Data: `GET /members/{id}/borrowings?status=active,overdue,waiting_return`.

```
Pinjaman aktif A.md Fauzi (3):
[x] Pemrograman Web    pinjam 20 Des · tempo 27 Des · [TERLAMBAT 9 h]  [Kondisi ▾ good]
[ ] Basis Data         pinjam 22 Des · tempo 05 Jan · sisa 3 h          [Kondisi ▾ good]
[ ] Algoritma          pinjam 28 Des · tempo 04 Jan · sisa 1 h          [Kondisi ▾ good]
```

- Checkbox memilih; kondisi per baris; scan buku memeriksa baris ini.
- Per baris menampilkan estimasi denda ketika dipilih (`/returns/preview`).

### 4.2 Ringkasan

```
Kembalikan 2 buku
  Pemrograman Web   denda estimasi Rp 8.000 (terlambat)
  Basis Data        denda Rp 0
Total denda perkiraan Rp 8.000
Catatan: pengembalian tidak menunggu pembayaran denda.
[Terima pengembalian]
```

### 4.3 Hasil

Receipt berisi `returned`, kondisi, `fine_case`, total denda anggota, dan tautan
[Bayar denda] -> `/fines?member=<id>`.

---

## 5. Mode Perpanjangan

### 5.1 Daftar + kelayakan

Data pinjaman aktif + `extensionRequests` (untuk jumlah terpakai).

```
[ ] Pemrograman Web   tempo 27 Des · perpanjangan 1/2 · +7 hari -> 03 Jan   ✔ layak
[ ] Basis Data        tempo 05 Jan · perpanjangan 2/2 · [BATAS TERCAPAI]    ✖
[ ] Algoritma         tempo 04 Jan · perpanjangan 0/2 · +7 hari -> 11 Jan   ✔ layak
    (opsional) alasan: [_______________]
```

- Kalau ada `extension_requests.pending` untuk pinjaman itu -> tombol diganti
  "Lihat di Pengajuan".
- Overdue -> **selalu disabled** + alasan "Terlambat — kembalikan dahulu" (D-05a)
  dan tautan langsung ke mode Pengembalian.
- Maksimum 10 baris keranjang (D-03c); item ke-11 memunculkan pesan batas.

### 5.2 Ringkasan

```
Perpanjang 1 buku
  Algoritma: tempo 04 Jan -> 11 Jan (+7 hari)
[Simpan perpanjangan]
```

---

## 6. Scan input (ScanCaptureInput)

| Aspek | Spesifikasi |
|---|---|
| Posisi | di panel cari buku (Peminjaman) dan daftar kembali (Pengembalian); juga bisa di kotak cari anggota |
| Fokus | otomatis saat mode transaksi terbuka; `Esc` melepas |
| Buffer | karakter dengan jeda < 50ms + `Enter` = satu scan |
| Payload | JSON `{type:'book',id,isbn}` -> id; JSON `{type:'member',id}` -> anggota; 10/13 digit -> ISBN; teks -> pencarian |
| Ditemukan + tersedia | tambah/centang baris |
| Ditemukan + habis | baris TIDAK TERSEDIA |
| Tidak ditemukan | banner error, input tetap |
| Duplikat | info "sudah ada", qty tidak bertambah |
| Scan kembali (mode kembali) | hanya mencocokkan pinjaman anggota terpilih |

Scanner HID = perangkat USB/Bluetooth yang mengetik karakter. Tidak ada
dependency JS untuk scan (keputusan D-04).

---

## 7. Mode Pengajuan (inbox)

### 7.1 Toolbar filter

```
[Jenis ▾: Semua|Peminjaman|Pengembalian|Perpanjangan]
[Status ▾: Menunggu|Disetujui|Ditolak]
[Cari anggota/buku..............]
[Urut ▾: Terbaru|Terlama|Jatuh tempo terdekat]
```

### 7.2 List (master)

Kartu per item (daftar kartu di mobile, kolom di desktop):

```
[P] A.md Fauzi · M012   Pemrograman Web     12:04 · [badge: stok OK]
[K] Sari · M088         Basis Data          11:52 · [badge: terlambat 4 h]
[X] Budi · M031         Algoritma           11:20 · [badge: tempo berubah]
```

### 7.3 Detail (detail)

```
Pengajuan PINJAMAN #501
  Anggota: A.md Fauzi (M012) · Siswa · kuota 2/3 · denda 0 · aktif
  Buku: Pemrograman Web · ISBN 979.. · stok 10 · terpinjam 3 · tersedia 7
  Diajukan: 05 Jan 12:04 (mobile) · catatan: -
  Validasi terkini: LAYAK  (diperiksa 05 Jan 12:06)
  Riwayat pinjaman anggota utk judul ini: #477 returned (2025-12-30)
[Setujui (kondisi buku ▾ good)]   [Tolak]
```

- Validasi terkini dihitung server saat detail dibuka (`GET
  /circulation/requests/{type}/{id}`), bukan saat pengajuan dibuat.
- Bila tidak layak: tombol Setujui disabled + alasan di bawah badge.

### 7.4 Dialog tolak

```
Tolak pengajuan
Kategori: [ (wajib) ▾ stok_tidak_tersedia | kuota_penuh | denda_belum_dibayar |
            anggota_tidak_aktif | terlambat_tidak_boleh_diperpanjang |
            data_tidak_sesuai | lainnya ]
Catatan: [____________________]  (wajib bila 'lainnya')
[Batalkan] [Tolak pengajuan]
```

---

## 8. Mode Riwayat

```
Filter: [Jenis ▾][Status ▾][Sumber ▾: Semua|Meja|Mobile][Petugas ▾][Dari ▾][Sampai ▾]
DataTable:
  Tanggal | Jenis | Anggota | Buku | Sumber | Petugas | Status | Keterangan
```

- Sumber dari `borrowings.source` (`web_staff`/`mobile`) — setelah F-09
  diperbaiki, data baru akurat.
- Paginasi + sort, mengikuti `DataTable` existing.
- Tab sekunder opsional: "Keputusan" (approve/reject) dan "Jejak audit"
  (permission `activity.view`, admin-only).

---

## 9. State, empty, error, loading

| Panel | Loading | Empty | Error |
|---|---|---|---|
| cari anggota | 3 skeleton | "Anggota tidak ditemukan. Cek NIK atau nomor anggota." + tombol "Daftar anggota baru" | banner + coba lagi |
| konteks anggota | skeleton | "Belum ada anggota. Cari anggota untuk mulai melayani." | banner |
| cari buku | spinner inline | "Buku tidak ditemukan. Coba ISBN atau judul lain." | banner |
| keranjang | — | "Belum ada buku. Cari atau scan buku." | baris error |
| pengajuan | skeleton list | "Tidak ada pengajuan menunggu." | banner |
| riwayat | skeleton | "Belum ada transaksi." | banner |

Pesan error network: "Tidak dapat terhubung ke server. Periksa koneksi." +
tombol "Coba lagi".

---

## 10. Responsif

| Breakpoint | Perilaku |
|---|---|
| `< 1024px` | 2 kolom menjadi 1; ringkasan jadi panel sticky bawah yang dapat dibuka; master-detail pengajuan jadi dua tampilan |
| `md` | tabel pengajuan jadi kartu |
| Aksesibilitas | label semua input; fokus ring terlihat; kontras >= 4.5:1; status tidak hanya warna |

---

## 11. Keyboard shortcuts

| Tombol | Aksi |
|---|---|
| `/` | fokus kotak cari anggota/buku sesuai mode |
| `↑`/`↓` | navigasi hasil pencarian |
| `Enter` | pilih / aksi utama |
| `Esc` | tutup dropdown/dialog, lepas fokus scan |
| `g` `p` `k` `x` `h` | pintasan pindah mode (Peminjaman/Pengembalian/PerPanjangan/Pengajuan/HiRiwayat) — opsional, label di tooltip |

Pintasan `g/p/k/x/h` bersifat opsional; jangan sampai menabrak tombol yang
sudah dipakai browser. Jika ragu, hanya aktifkan `Esc` dan `/`.

---

## 12. Komponen yang dibuat

`src/components/circulation/`:

| Komponen | Peran |
|---|---|
| `MemberSearchPanel.vue` | pencarian + listbox + keyboard |
| `MemberContextBar.vue` | konteks anggota + mask data |
| `BookSearchPanel.vue` | cari buku + scan input |
| `ScanCaptureInput.vue` | buffer scanner HID + parser payload |
| `TransactionBasket.vue` | daftar item + kondisi + hapus |
| `ValidationSummary.vue` | ringkasan validasi + receit |
| `MobileRequestList.vue` | master |
| `MobileRequestDetail.vue` | detail + aksi |
| `CirculationHistory.vue` | filter + tabel |

Halaman induk: `src/views/CirculationView.vue`.
Service: `src/services/circulationService.ts`.