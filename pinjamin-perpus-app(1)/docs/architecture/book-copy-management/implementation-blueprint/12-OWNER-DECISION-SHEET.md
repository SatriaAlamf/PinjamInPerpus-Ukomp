# 12 — Owner Decision Record (F0)
## Book Copy Management — PinjamIn Perpus

> **Status:** keputusan sudah diambil pemilik. Dokumen ini menggantikan lembar kosong versi awal.
> **Tanggal keputusan:** sesi keputusan F0 (diisi saat tanda tangan §8).
> **Yang berubah karena keputusan ini:** `02`, `04`, `05`, `06`, `07`, `08`, `09`, `10`, `11`, `13`.

---

## 1. Ringkasan Keputusan

| Kode | Keputusan | Nilai | Dampak utama |
|---|---|---|---|
| D-01 | Akurasi stok → backfill `draft` + verifikasi fisik | **A** | Semua unit awal `pending_label`; cutover menunggu verifikasi |
| D-02 | Printer label | **A** | A4 laser/inkjet, 8 label 80×50 mm per lembar |
| D-03 | Hak retire | **B** | `admin` + `book_manager`, dengan kontrol tambahan |
| D-04 | Format kode rak | **A** | Teks bebas ≤20 char, seed `UNASSIGNED` |
| D-05 | Retensi foto | **A** | 1095 hari + job purge |
| D-06 | ISBN | **A** | Tetap wajib & unik |
| D-07 | Bukti foto kerusakan/hilang | **B′ (revisi konsep)** | Foto **staff** wajib untuk kerusakan; hilang memakai berita acara, bukan foto |
| D-08 | Wewenang lokasi rak | **B** | `book_manager` boleh mengelola lokasi |
| D-09 | Scanner anggota | **B′ (diperluas)** | Anggota dapat mengajukan pinjam/kembali/perpanjang per eksemplar; staff mengonfirmasi |
| D-10 | Pembatalan retire | **A** | Tidak ada undo; koreksi = registrasi unit baru |

**Blocking tersisa: tidak ada.** F1 (migration) boleh dimulai setelah audit `13` §3 dijalankan di staging.
**Perlu konfirmasi ulang:** D-07 dan D-09 adalah revisi konsep (dijelaskan §3 dan §4). Bila Anda setuju, keduanya menjadi final.

---

## 2. Keputusan yang Sudah Final

### D-01 = A — Stok tidak dipercaya, backfill bertahap

- Semua eksemplar hasil migrasi berstatus `pending_label`, `label_status = pending`.
- Unit hanya menjadi `available` setelah stiker ditempel **dan diverifikasi scan**.
- Katalog akan menampilkan lebih sedikit buku tersedia sampai verifikasi fisik selesai.
- `books.stock` menjadi cache turunan; tidak lagi diisi manual.
- Mode final: `copies:backfill --mode=draft` (bukan `verified`).

**Konsekuensi yang diterima pemilik:** cutover bergantung kecepatan verifikasi fisik; angka "tersedia" turun sementara.

### D-02 = A — Cetak A4 laser/inkjet

- 8 label 80×50 mm per lembar A4; potong manual.
- Skala cetak wajib 100%, margin browser dimatikan.
- Thermal roll ditunda; dapat ditambahkan tanpa perubahan data.
- Uji cetak wajib sebelum F10 (`13` §7).

### D-03 = B — Retire oleh admin **dan** `book_manager`

Karena retire permanen, kontrol ditambahkan:

| Kontrol | Aturan |
|---|---|
| Alasan | wajib ≥ 30 karakter (bukan 10) |
| Konfirmasi | ketik ulang `copy_code` |
| Notifikasi | admin menerima notifikasi setiap retire oleh `book_manager` |
| Laporan | ringkasan retire bulanan di `/copies/activity` |
| Prasyarat | tidak ada transaksi aktif, tidak ada kasus pemeliharaan terbuka |
| Audit | `copy.retired` + aktor + alasan + IP |

`copies.retire` **tidak lagi** `is_admin_only`, tetapi hanya dimiliki `admin` dan `book_manager`.

### D-04 = A — Kode rak bebas

- `locations.code VARCHAR(20)` unik, tanpa validasi pola.
- Seed `UNASSIGNED` untuk unit yang belum ditempatkan.
- Rekomendasi operasional (bukan aturan sistem): tulis konsisten `A-01-03`.

### D-05 = A — Retensi foto 3 tahun

- 1095 hari; job `copies:purge-photos` bulanan.
- Foto untuk denda yang belum selesai **tidak dihapus**.

### D-06 = A — ISBN tetap wajib & unik

- Tidak ada perubahan pada `books.isbn` maupun validasi form.
- Buku tanpa ISBN tidak dapat didaftarkan pada fase ini; perubahan ditunda ke rilis terpisah.

### D-08 = B — `book_manager` mengelola lokasi rak

- `copies.location.manage` diberikan ke `admin` + `book_manager`.
- Pembuatan/penutupan sesi inspeksi tetap `admin` saja.

### D-10 = A — Retire tidak dapat dibatalkan

- `retired` terminal.
- Kesalahan diperbaiki dengan registrasi unit baru (kode baru).
- Riwayat unit lama tetap utuh.

---

## 3. D-07 = B′ — Konsep Bukti Foto (Revisi)

### 3.1 Masalah pada rumusan awal

Rumusan awal "foto wajib untuk kerusakan/hilang" mencampur dua hal berbeda:

1. **Bukti kondisi** — buku ada secara fisik, bisa difoto.
2. **Bukti kehilangan** — buku tidak ada, sehingga **tidak mungkin** difoto.

Selain itu, siapa yang memfoto belum jelas. Bila anggota yang memfoto, bukti menjadi lemah (bisa dari buku lain, bisa diedit) dan anggota tanpa aplikasi tidak dapat memenuhi syarat.

### 3.2 Konsep yang dipakai: bukti milik institusi

| Situasi | Siapa memfoto | Wajib? | Alasan |
|---|---|---|---|
| Pengembalian dengan kondisi rusak | **Staff** (di meja, di depan anggota) | **Wajib** (min. 1 foto) | Bukti institusi; mencegah sengketa "sudah rusak dari awal" |
| Inspeksi menemukan `poor`/`damaged` | **Staff** pemeriksa | Wajib bila kondisi memburuk ke `poor`/`damaged` | Dasar keputusan pemeliharaan |
| Pemeliharaan `moderate`/`severe` | **Staff** | Wajib foto **sebelum** dan **sesudah** | Dokumentasi biaya & hasil |
| Buku hilang | — | **Tidak ada foto buku** | Objek tidak ada; diganti berita acara (§3.3) |
| Buku ditemukan kembali | **Staff** | Disarankan | Kondisi saat ditemukan |
| Anggota mengklaim buku sudah rusak sejak dipinjam | **Anggota** (opsional) | Tidak wajib | Pendukung klaim, bukan bukti utama |

**Aturan PH-01.** Foto kerusakan adalah **bukti internal staff**, bukan kewajiban anggota.
**Aturan PH-02.** Anggota boleh mengunggah foto pendukung saat mengajukan keberatan; tanpa foto, keberatan tetap diproses, tetapi keputusan berdasar bukti staff + riwayat kondisi.
**Aturan PH-03.** Foto tidak pernah ditampilkan ke anggota lain dan tidak menjadi konsumsi publik.
**Aturan PH-04.** Foto wajib disertai `condition` (enum) dan catatan minimal 5 karakter agar bisa dipertanggungjawabkan.

### 3.3 Prosedur kehilangan (tanpa foto buku)

`report_lost` wajib memuat:

| Field | Isi | Wajib |
|---|---|---|
| `declaration` | pernyataan kehilangan (teks ≥ 20 karakter) | ya |
| `search_evidence` | `checked_shelf` / `inspected_two_sessions` / `member_confirmed` | ya |
| `declared_by` | `member` (dilaporkan anggota) / `staff` (ditemukan saat opname) | ya |
| `replacement_receipt` | unggahan bukti penggantian/pembayaran (bila ada) | tidak |
| `photos[]` | **tidak digunakan** | — |

Untuk kehilangan yang dilaporkan anggota lewat aplikasi, staff **tetap** membuat/menyetujui berita acara di web; permintaan anggota hanya memicu tugas verifikasi, bukan langsung mengubah status.

### 3.4 Ringkasan keputusan

**D-07 = B′:** foto wajib **oleh staff** untuk kerusakan (return/inspeksi/pemeliharaan); kehilangan memakai berita acara + bukti pencarian, bukan foto; foto anggota bersifat pendukung dan opsional.

---

## 4. D-09 = B′ — Konsep Keterlibatan Anggota (Revisi)

### 4.1 Masalah pada rumusan awal

Rumusan awal (read-only) terlalu sempit: anggota hanya bisa melihat, sementara kebutuhan nyata adalah **mengajukan** peminjaman, pengembalian, dan perpanjangan, lalu **staff mengonfirmasi**. Ini tetap aman selama:

- anggota tidak dapat mengubah status/kondisi/lokasi,
- semua permintaan berstatus `pending`/`waiting_return` dan butuh konfirmasi staff,
- backend memeriksa kepemilikan dan kelayakan.

### 4.2 Kemampuan anggota (final)

| Kemampuan | Cara | Status hasil | Staff |
|---|---|---|---|
| Cek kelayakan eksemplar | scan stiker / input kode | tidak mengubah apa pun | — |
| Ajukan pinjam **eksemplar tertentu** | scan stiker → "Ajukan Pinjam" | transaksi `pending`; eksemplar dicatat sebagai preferensi, **tidak dikunci** | pilih/mindai eksemplar saat serah terima |
| Ajukan pinjam **judul** (tanpa eksemplar) | tombol "Pinjam Sekarang" di Detail Buku | transaksi `pending`, stok tidak dikunci | pilih eksemplar saat serah terima |
| Ajukan pengembalian | scan eksemplar miliknya → "Ajukan Kembali" | transaksi `waiting_return`, eksemplar tetap `on_loan` | check-in + inspeksi kondisi |
| Ajukan perpanjangan | scan eksemplar miliknya / dari Riwayat | `extension_requests` pending | setujui/tolak |
| Batalkan permintaan | dari aplikasi selama `pending` | `cancelled`; eksemplar tidak berubah | — |

### 4.3 Batasan yang menjaga keamanan

| Aturan | Isi |
|---|---|
| RQ-01 | Anggota hanya dapat bertindak untuk dirinya (`member_id` dari token), bukan data orang lain |
| RQ-02 | Maksimum **3** permintaan pinjam aktif per anggota; total tetap dibatasi kuota membership |
| RQ-03 | Satu judul hanya boleh punya satu permintaan aktif per anggota |
| RQ-04 | Tidak boleh mengajukan bila ada denda/blokir, kuota penuh, atau kondisi eksemplar tidak layak |
| RQ-05 | Konfirmasi staff **wajib**; tidak ada peminjaman otomatis |
| RQ-06 | **Tidak ada reservasi.** Permintaan tidak mengunci stok; eksemplar dipilih staff saat konfirmasi |
| RQ-07 | Pengembalian hanya mengubah status permintaan; kondisi ditentukan staff saat check-in |
| RQ-08 | Anggota tidak dapat melihat kode eksemplar milik orang lain, kondisi detail, atau catatan staff |

### 4.4 Yang tetap dilarang untuk anggota

- mengubah status sirkulasi, kondisi, lokasi, atau label;
- memproses pengembalian orang lain;
- melakukan retire/override;
- melihat riwayat internal (foto, catatan, nama peminjam lain);
- login melalui QR kartu (`ScanMode.LOGIN` tetap dihapus).

### 4.5 Ringkasan keputusan

**D-09 = B′:** anggota dapat mengecek kelayakan, mengajukan pinjam (per eksemplar atau per judul), mengajukan kembali, dan mengajukan perpanjangan; **semua** dieksekusi staff. Mode read-only hanya untuk pencarian biasa.

---

## 5. Perubahan Dokumen yang Menyusul

| Dokumen | Perubahan |
|---|---|
| `02` | aturan RQ-01..RQ-12, alur permintaan anggota, transisi tanpa reservasi, bukti kehilangan |
| `03` | tidak ada `reserved`/`reserved_until`; hanya `waiting_return`/`pending` yang dipakai ulang |
| `04` | endpoint kelayakan + permintaan pinjam per eksemplar; foto wajib staff; retire 2 role |
| `05` | tombol retire untuk `book_manager` + kontrol; `copy_code` di daftar konfirmasi |
| `06` | 4 mode scanner anggota + alur permintaan + state + DTO |
| `07` | konsep bukti foto (§9) dan prosedur kehilangan (§6) diperbarui |
| `08` | matriks aksi berisiko; keamanan permintaan anggota |
| `09` | test permintaan anggota, preferensi eksemplar, foto, retire |
| `10` | scope F4/F8 bertambah; estimasi disesuaikan |
| `11` | GAP-01/06/07/08/10/12/13/14/15 ditutup; ADR-019/020 ditambah |
| `13` | mode backfill final `draft`; checklist G-1 diperbarui |

---

## 6. Konsekuensi Operasional yang Harus Diterima

| Konsekuensi | Penjelasan | Mitigasi |
|---|---|---|
| Katalog sementara lebih sedikit tersedia | unit baru `pending_label` | percepat verifikasi; tampilkan "sedang disiapkan" |
| Staff harus memfoto kerusakan | tambah ±30–60 detik per kasus rusak | kamera ponsel + upload dari web |
| Permintaan anggota menambah antrean konfirmasi | beban staff di meja | tampilkan di menu Konfirmasi yang sudah ada |
| Retire oleh `book_manager` permanen | risiko salah | alasan 30 char + notifikasi admin + laporan bulanan |

---

## 7. Risiko yang Diambil

| ID | Risiko | Mitigasi |
|---|---|---|
| RK-01 | Unit hasil backfill dianggap nyata padahal belum diverifikasi | status `pending_label` + verifikasi scan |
| RK-02 | Anggota menyalahgunakan permintaan | batas 3, auto-cancel 7 hari, staff dapat menolak |
| RK-03 | Foto kerusakan tidak konsisten | panduan sudut foto + wajib catatan |
| RK-04 | Retire oleh non-admin | kontrol tambahan + audit + laporan |
| RK-05 | Label tidak presisi pada printer berbeda | uji cetak wajib (`13` §7) |

---

## 8. Tanda Tangan

| Peran | Nama | Tanggal |
|---|---|---|
| Pemilik proyek / Kepala Perpustakaan | ........................ | ............ |
| Arsitek sistem | ........................ | ............ |
| Perwakilan operasional | ........................ | ............ |
| QA lead | ........................ | ............ |

**Gerbang G-1:** D-01..D-10 terisi, audit `13` §3 dijalankan, tidak ada blocking.
**Status saat ini:** keputusan terisi; menunggu audit staging + tanda tangan.

---

## 9. Langkah Setelah Ini

1. Jalankan audit `13` §3 (read-only) di staging.
2. Mulai F1: migration 6 tabel + 2 alter.
3. F2: `copies:backfill --mode=draft --dry-run`, lalu eksekusi di staging.
4. Verifikasi V-1..V-5; uji cetak label `13` §7.
5. F3–F5 backend, lalu F6 web, F8 Android dengan mode permintaan anggota.
