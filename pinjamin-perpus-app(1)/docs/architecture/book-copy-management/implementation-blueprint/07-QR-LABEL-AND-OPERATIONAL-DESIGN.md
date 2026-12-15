# 07 — QR, Label, and Operational Design
## Book Copy Management — PinjamIn Perpus

> Dokumen ini adalah acuan **fisik dan operasional**: apa yang dicetak, bagaimana ditempel, bagaimana diperiksa, dan bagaimana unit keluar dari koleksi.
> Semua ukuran dalam milimeter (mm). Semua keputusan yang masih menunggu pemilik ditandai `[GAP]`.

---

## 1. QR Code

### 1.1 Payload

| Format | Isi | Dipakai |
|---|---|---|
| **Baru (utama)** | `PIP-EX-0007-0003` (teks polos, tanpa URL, tanpa JSON) | semua label baru |
| Lama (judul) | `{"type":"book","id":7,"isbn":"...","title":"..."}` | QR lama yang masih menempel |
| Lama (ISBN) | `978-602-8519-67-7` | input manual / stiker lama |
| Lama (ID) | `7` | fallback terakhir |

**Aturan QR-D01.** Payload **tidak** memuat: password, token, status, kondisi, tanggal, nama anggota, atau harga. ADR-010.
**Aturan QR-D02.** Payload **tidak** berupa URL. URL menambah panjang, bergantung domain, dan dapat berubah saat migrasi.
**Aturan QR-D03.** Kode dicetak **huruf besar**; resolver menormalisasi input (trim, uppercase, buang spasi/titik).
**Aturan QR-D04.** Satu `copy_code` = satu payload byte-identik selamanya. Reprint tidak mengubah isi.

### 1.2 Spesifikasi teknis QR

| Parameter | Nilai | Alasan |
|---|---|---|
| Error correction | **M (15%)** | cukup untuk stiker aus; level H membuat modul lebih rapat sehingga lebih sulit dibaca kamera murah |
| Ukuran cetak | 24 × 24 mm | terbaca pada 20–40 cm dengan kamera ponsel 8 MP |
| Quiet zone | ≥ 4 modul (~4 mm) | wajib agar deteksi stabil |
| Modul | ≥ 0.5 mm | batas aman cetak laser 600 dpi |
| Warna | hitam `#111111` di atas putih `#FFFFFF` | kontras > 7:1 |
| Versi | 2 (25×25 modul) untuk 16 karakter | tetap terbaca saat label 70×40 |

### 1.3 Resolusi (server)

```
normalize(raw):
  trim → uppercase → hapus spasi, tab, newline, karakter non-printable

resolve(raw, context):
  A. ^PIP-EX-\d{4,6}-\d{4}$        → book_copies.copy_code
  B. JSON dengan "type"            → book|copies (legacy)
  C. ISBN (10/13 digit + strip)     → books.isbn
  D. angka                          → books.id
  E. selain itu                     → tidak dikenal
```

| Konteks | Perilaku |
|---|---|
| `borrow` | hanya tipe A/B-copy; tipe C/D ditolak dengan pesan "QR ini adalah QR judul lama, pilih eksemplar fisik" |
| `return` | tipe A; tipe C/D → cari transaksi aktif; jika >1 → `AMBIGUOUS_SCAN` |
| `verify` | tipe A wajib |
| `inspect` | tipe A wajib |
| `find` | semua tipe; tipe C/D menampilkan daftar salinan judul |
| `member` | semua tipe; hasil dibatasi data publik |

**Aturan QR-D05.** Resolusi **bukan** otorisasi. Endpoint tetap memeriksa permission dan state.
**Aturan QR-D06.** Kode tak dikenal tidak boleh membocorkan apakah kode pernah ada (pesan seragam + rate limit).
**Aturan QR-D07.** Rate limit: staff 120 scan/menit; anggota 60/menit; kode tak dikenal 30/menit/IP.

### 1.4 QR rusak / tidak terbaca

| Kondisi | Prosedur |
|---|---|
| Sebagian terbaca | bersihkan stiker, coba lagi; jika gagal → input manual `copy_code` |
| QR hilang/sobek | cari unit via Daftar (filter judul + urutan salinan) → Detail → "Cetak ulang label" → tempel → verifikasi |
| Kode di stiker ≠ DB | hentikan proses, tandai `scan_mismatch` (audit), laporkan ke admin |
| Stiker tertukar antar unit | **tidak** menempel ulang di tempat; catat temuan, cetak dua label baru, verifikasi keduanya |
| QR palsu | tolak, catat, blokir rate limit |

**Aturan QR-D08.** Tidak ada mekanisme "cari unit berdasarkan foto QR". Keputusan selalu dari kode, bukan gambar.

---

## 2. Label Fisik

### 2.1 Keputusan desain

| Aspek | Keputusan | Alasan |
|---|---|---|
| Warna | latar putih, aksen hijau `#059669` (primary), teks hitam | sesuai identitas, tetap minimalis |
| Logo/header aplikasi | **tidak ada** (GAP-09: tanpa logo) | menghemat ruang, fokus informasi |
| Ukuran utama | **80 × 50 mm** | muat judul + ISBN + kode + QR + peringatan |
| Ukuran alternatif | 70 × 40 mm | untuk buku kecil / printer terbatas |
| Orientasi | landscape | QR di kanan, teks di kiri |
| Material | stiker vinyl/paper matte | tidak mudah luntur |
| Posisi tempel | **sampul belakang, pojok kanan bawah, 10 mm dari tepi** | konsisten, mudah dipindai |

### 2.2 Hierarki informasi

1. **QR** (paling besar, mata langsung menemukan)
2. **Kode eksemplar** (dibaca manusia saat QR gagal)
3. **Judul** (identifikasi cepat)
4. **ISBN** (pencocokan katalog)
5. **Kepemilikan** "Milik PinjamIn Perpus"
6. **Peringatan** "Jangan dilepas atau dirusak"

### 2.3 Tata letak 80 × 50 mm

```
┌──────────────────────────────────────────────────────────────┐ 80 mm
│  ┌────────────────────────────────────┐   ┌──────────────┐   │
│  │ LASKAR PELANGI                     │   │              │   │
│  │ Andrea Hirata                      │   │   ▓▓▓▓▓▓▓▓   │   │
│  │                                    │   │   ▓▓ QR  ▓▓  │   │
│  │ PIP-EX-0007-0003                   │   │   ▓▓▓▓▓▓▓▓   │   │
│  │ ISBN 978-602-8519-67-7             │   │              │   │
│  │                                    │   └──────────────┘   │
│  │ Milik PinjamIn Perpus              │      24 × 24 mm      │
│  │ Jangan dilepas atau dirusak        │                      │
│  └────────────────────────────────────┘                      │
│   ← 4 mm margin                                   4 mm →     │
│   ────────── garis aksen hijau 0,6 mm (opsional) ─────────    │
└──────────────────────────────────────────────────────────────┘ 50 mm
```

**Pengukuran**

| Elemen | Ukuran | Catatan |
|---|---|---|
| Label | 80 × 50 mm | + bleed 2 mm untuk cetak potong |
| Margin dalam | 4 mm | minimum untuk printer laser (non-bleed) |
| Kolom teks | 43 mm | `80 − 4 − 26 − 3 − 4` |
| Area QR | 26 × 26 mm | QR 24 mm + quiet zone 1 mm tiap sisi (area putih total 4 mm termasuk margin) |
| Jarak teks–QR | 3 mm | |
| Judul | 8 pt bold, maks 2 baris | ellipsis setelah baris 2 |
| Penulis | 6.5 pt regular | 1 baris, ellipsis |
| Kode eksemplar | 9 pt bold, monospace | prioritas keterbacaan |
| ISBN | 6.5 pt regular | |
| Kepemilikan | 5.5 pt | |
| Peringatan | 5 pt, miring | warna `#6B7280` |
| Aksen hijau | garis 0,6 mm di bawah teks | opsional, tidak mengganggu QR |

### 2.4 Tata letak 70 × 40 mm (alternatif)

```
┌──────────────────────────────────────────────────┐ 70 mm
│ ┌──────────────────────────┐  ┌───────────────┐  │
│ │ LASKAR PELANGI           │  │               │  │
│ │ PIP-EX-0007-0003         │  │    ▓▓ QR ▓▓   │  │
│ │ ISBN 978-602-8519-67-7   │  │               │  │
│ │ Milik PinjamIn Perpus    │  └───────────────┘  │
│ └──────────────────────────┘    20 × 20 mm       │
└──────────────────────────────────────────────────┘ 40 mm
```

- QR 20 × 20 mm (versi 2, error M) — tetap terbaca pada 20 cm.
- Penulis dihapus; judul maks 1 baris.
- Peringatan disingkat "Jangan dilepas".

### 2.5 Cetak pada A4

| Mode | Grid | Ukuran | Jumlah/A4 | Margin | Gutter |
|---|---|---|---|---|---|
| **Standar** | 2 kolom × 4 baris | 80 × 50 | **8** | kiri/kanan 23 mm, atas 15 mm | 4 mm |
| **Padat** | 2 kolom × 5 baris | 80 × 50 | **10** | kiri/kanan 23 mm, atas 18 mm | 2 mm |
| Alternatif | 2 kolom × 6 baris | 70 × 40 | **12** | kiri/kanan 33 mm, atas 18 mm | 4 mm |

**Aturan LB-01.** CSS memakai satuan `mm`; `@page { size: A4; margin: 0 }`; setiap label `page-break-inside: avoid`.
**Aturan LB-02.** Tidak ada header/footer browser pada hasil cetak; petunjuk "matikan header & footer" ditampilkan di halaman label.
**Aturan LB-03.** Cetak **100% scale**, bukan "fit to page".
**Aturan LB-04.** Setelah cetak, staf menekan "Tandai tercetak" → `label_status = printed`.

### 2.6 Printer

| Opsi | Kelebihan | Kekurangan | Status |
|---|---|---|---|
| Laser A4 + stiker A4 (8/sheet) | tersedia umum, murah, presisi cukup | perlu potong manual, sisa kertas | **default (ADR-006)** |
| Inkjet A4 | warna lebih baik | tinta luntur, perlu waktu kering | alternatif |
| Thermal label 80×50 roll | cepat, tanpa potong | perlu perangkat khusus, QR bisa pudar karena panas | **[GAP-10] menunggu keputusan pemilik** |

**Aturan LB-05.** Implementasi fase 1 hanya browser print A4. PDF server dan thermal ditunda sampai printer tersedia.

### 2.7 Prosedur tempel (SOP)

1. Pastikan unit sudah diverifikasi secara fisik (judul & kondisi).
2. Bersihkan permukaan sampul belakang.
3. Tempel di **pojok kanan bawah, 10 mm dari tepi**.
4. Tekan 5 detik; jangan menutupi barcode/ISBN penerbit.
5. Scan ulang → "Stiker terpasang" → unit menjadi `available`.
6. Jika stiker gagal tempel, gunakan label baru (reprint) dan buang yang rusak.

**Aturan LB-06.** Unit tidak boleh masuk rak sebelum `label_status = applied`.

---

## 3. Alur Cetak & Verifikasi

```
Registrasi (pending_label, label=pending)
        │
        ├─[Cetak]→ label=printed
        │            │
        │            ├─[Tempel + scan]→ label=applied → status=available
        │            │
        │            └─[Rusak]→ label=damaged → [Reprint]→ printed
        │
        └─[Tidak jadi dipakai]→ retired (alasan)
```

| Langkah | Sistem | Fisik |
|---|---|---|
| Pilih unit | filter `label_status IN (pending,damaged)` | — |
| Preview | render 80×50 mm | — |
| Cetak | browser print | stiker keluar |
| Tandai | `POST /copies/labels/mark-printed` | — |
| Tempel | — | stiker di sampul |
| Verifikasi | scan → `label_status=applied` + `available` | — |

**Aturan LB-07.** Bila satu lembar berisi 8 label dan hanya 3 yang ditempel, 5 sisanya tetap `printed` dan muncul di antrean "Belum ditempel".
**Aturan LB-08.** Reprint label `applied` membutuhkan alasan (`damaged`, `lost`, `illegible`, `manual_request`) dan tercatat.

---

## 4. Pemeriksaan Kondisi (Inspeksi)

### 4.1 Jenis pemeriksaan

| Jenis | Pemicu | Cakupan | Mengubah status? |
|---|---|---|---|
| Inspeksi pengembalian | check-in | 1 unit | ya (sesuai outcome) |
| Inspeksi ad-hoc | kecurigaan/kerusakan | 1 unit | tidak (hanya kondisi) |
| Stock opname | jadwal (3–6 bulan) | semua/kategori/lokasi | tidak (hanya flag investigasi) |

### 4.2 Form inspeksi (6 field)

| Field | Wajib | Nilai |
|---|---|---|
| Kode eksemplar | ya | dari scan/manual |
| Kondisi hasil | ya (bila ditemukan) | 5 enum |
| Kelengkapan halaman | ya | `lengkap` / `tidak lengkap` |
| Kondisi sampul | ya | `utuh` / `lepas` / `sobek` (3 pilihan) |
| Catatan | bila kondisi memburuk | teks ≤255 |
| Foto | bila rusak/hilang | ≤3 × 2 MB |

**Aturan IN-01.** Jangan meminta 10+ field. Kelengkapan halaman & sampul cukup untuk menentukan tindakan.
**Aturan IN-02.** `condition` hasil inspeksi mengubah `book_copies.condition` **hanya** jika staf menekan "Simpan kondisi"; inspeksi massal tidak mengubah kondisi otomatis.
**Aturan IN-03.** Hasil inspeksi tidak pernah mengubah `circulation_status` menjadi `lost`.

### 4.3 Penutupan sesi

| Ringkasan | Aksi |
|---|---|
| Ditemukan semua | status `completed` |
| Ada `not_found` | `completed_with_gaps` + daftar unit untuk dicari |
| Unit `not_found` pada 2 sesi berturut | `needs_investigation = true` + tugas admin |
| Unit `found` di lokasi berbeda | tampilkan "salah rak" + tombol pindahkan |

**Aturan IN-04.** Unit berstatus `on_loan` dikecualikan dari perhitungan "tidak ditemukan".
**Aturan IN-05.** Investigasi tidak otomatis `lost`; keputusan hilang hanya oleh staff (`report-lost`).

### 4.4 Jadwal yang disarankan

| Frekuensi | Kegiatan |
|---|---|
| Harian | rekonsiliasi transaksi (otomatis) |
| Mingguan | daftar `pending_label`, `printed`, `needs_investigation` |
| Bulanan | pemeriksaan rak per zona (sampel 10%) |
| 3–6 bulan | stock opname penuh |

---

## 5. Pemeliharaan

### 5.1 Tingkat kerusakan

| Tingkat | Contoh | SLA saran | Aksi default |
|---|---|---|---|
| `minor` | lecet, label kotor | 14 hari | repair_internal |
| `moderate` | sampul lepas, halaman longgar | 7 hari | repair_internal / external |
| `severe` | isi hilang, berjamur, basah | 3 hari | repair_external / replace / retire |

### 5.2 Matriks keputusan akhir

| Kondisi akhir | Layak pinjam | Aksi | Status unit |
|---|---|---|---|
| Baik setelah perbaikan | ya | `complete(layak=true, condition=good)` | `available` |
| Masih `fair` tetapi terbaca | ya (kebijakan) | `complete(layak=true, condition=fair)` | `available` |
| Masih `poor` | tidak | `complete(layak=false)` | tetap `maintenance` |
| Tidak dapat diperbaiki | tidak | `complete(layak=false, action=retire)` → retire | `retired` |
| Diganti unit baru | — | retire + registrasi baru | `retired` + unit baru |

**Aturan MT-01.** Biaya perbaikan dicatat; bila `actual_cost > replacement_price × 0.6`, sistem menyarankan `replace` (bukan memutuskan).
**Aturan MT-02.** Unit `maintenance` tidak dapat dipinjam atau masuk katalog tersedia.
**Aturan MT-03.** Satu unit hanya boleh punya satu kasus terbuka.

---

## 6. Kehilangan & Penemuan

### 6.1 Alur

```
[Lapor hilang] → berita acara (declaration + search_evidence + declared_by)
      → status=lost, lost_reported_at
      ├── ada transaksi aktif → check-in outcome=lost + denda kehilangan
      ├── tidak ada transaksi → denda manual (opsional, keputusan admin)
      └── [Ditemukan] → resolve_found (kondisi + lokasi + foto) → available/maintenance
                 └── [Tidak ditemukan ≥ 30 hari] → usul retire (admin/`book_manager`)
```

| Aturan | Isi |
|---|---|
| LF-01 | `lost` tidak menghapus riwayat peminjaman |
| LF-02 | Unit `lost` tidak tampil sebagai tersedia; `books.stock` turun |
| LF-03 | Penemuan kembali wajib verifikasi kode fisik (bukan hanya judul) |
| LF-04 | Denda kehilangan mengikuti setting `fine_lost`/`replacement_price`; nominal dapat disesuaikan admin dengan alasan |
| LF-05 | Unit yang ditemukan setelah denda dibayar tidak otomatis refund; refund manual |
| **LF-06** | **Kehilangan tidak memakai foto buku** (objek tidak ada). Bukti = berita acara + `search_evidence` + bukti penggantian (opsional). |
| **LF-07** | `report-lost` wajib: `declaration` ≥20 karakter, `search_evidence ∈ (checked_shelf, inspected_two_sessions, member_confirmed)`, `declared_by ∈ (member, staff)` |
| **LF-08** | Laporan hilang dari anggota hanya membuat tugas verifikasi; staff yang mengubah status menjadi `lost`. |

### 6.2 Batas waktu

| Tahap | Durasi | Aksi |
|---|---|---|
| Baru hilang | 0–7 hari | cari di rak, tanya petugas |
| Investigasi | 7–30 hari | flag `needs_investigation`, cek transaksi |
| Usul retire | > 30 hari | admin memutuskan |
| Retire | setelah keputusan | terminal |

---

## 7. Retirement

| Aspek | Aturan |
|---|---|
| Aktor | `admin` + `book_manager` (D-03) |
| Prasyarat | tidak ada transaksi aktif; tidak ada kasus pemeliharaan terbuka |
| Input | alasan ≥30 karakter + konfirmasi ketik `copy_code` |
| Notifikasi | admin menerima notifikasi bila retire dilakukan `book_manager` |
| Efek | `circulation_status=retired`, `retired_at`, `retired_reason`; `books.stock` turun |
| Riwayat | tetap; unit muncul di laporan "keluar koleksi" |
| Kode | tidak dipakai ulang |
| Pembatalan | **tidak ada**; kesalahan = registrasi unit baru |

**Alasan retire yang distandarkan:** `damaged_unrepairable`, `lost_permanent`, `outdated_content`, `replaced`, `withdrawn_by_library`, `data_cleanup`.

**Aturan RT-01.** Retire tidak menghapus baris. Hard delete dilarang.
**Aturan RT-02.** Retire massal (mis. buku kadaluarsa) dilakukan per unit dengan alasan sama; tidak ada bulk retire di UI fase 1.

---

## 8. Rekonsiliasi Stok (SOP)

| Langkah | Aksi | Aktor |
|---|---|---|
| 1 | Buka `/copies/reconcile`, lihat drift | admin |
| 2 | Untuk drift positif (stok > salinan): cari unit yang belum terdaftar | admin + book_manager |
| 3 | Verifikasi fisik (apakah ada salinan tanpa kode?) | book_manager |
| 4 | Jika ada salinan tanpa kode → registrasi unit + tempel label | book_manager |
| 5 | Jika stok memang salah → "Sinkronkan cache" + alasan | admin |
| 6 | Untuk drift negatif (stok < salinan): kemungkinan unit hilang → cek inspeksi | admin |
| 7 | Ulangi sampai drift 0 | admin |

**Aturan RC-01.** Rekonsiliasi tidak pernah membuat unit baru tanpa verifikasi fisik.
**Aturan RC-02.** Setiap koreksi tercatat di `transaction_audit_logs` (`book.stock_reconciled`).

---

## 9. Bukti Foto

### 9.1 Siapa yang memfoto

| Situasi | Pemfoto | Wajib |
|---|---|---|
| Pengembalian `returned_damaged` | **staff** | **ya** (min. 1) |
| Inspeksi kondisi `poor`/`damaged` | **staff** | **ya** |
| Pemeliharaan `moderate`/`severe` | **staff** | **ya** (sebelum & sesudah) |
| Buku ditemukan kembali | **staff** | disarankan |
| Buku hilang | — | **tidak ada foto buku** |
| Anggota mengklaim buku sudah rusak | anggota | tidak wajib (pendukung) |

### 9.2 Aturan teknis

| Aspek | Aturan |
|---|---|
| Format | JPEG/PNG, maks 2 MB/foto, maks 3 foto/aksi |
| Lokasi simpan | `storage/app/private/copies/{copy_id}/{type}-{timestamp}.jpg` |
| Akses | hanya staff dengan `copies.view` (signed URL / streaming seperti `IdentityStorageService`) |
| Metadata | `copy_inspections.photos` atau `book_copy_events.metadata.photos` |
| Retensi | 1095 hari (D-05) |
| Penghapusan | job `copies:purge-photos`; denda belum selesai dikecualikan |
| Privasi | tidak memuat wajah anggota; blur bila terpaksa |

**Aturan PH-01.** Foto adalah bukti internal staff; bukan kewajiban anggota.
**Aturan PH-02.** Foto wajib disertai `condition` dan catatan ≥5 karakter.
**Aturan PH-03.** Foto tidak pernah dikirim ke endpoint mobile anggota.
**Aturan PH-04.** Untuk kehilangan, bukti yang disimpan adalah berita acara (`declaration`, `search_evidence`, `declared_by`) + bukti penggantian; bukan foto buku.

---

## 10. SOP Ringkas Harian

| Waktu | Kegiatan | Halaman |
|---|---|---|
| Pagi | Cek antrean `pending_label` & `printed` | `/copies/labels` |
| Pagi | Cek `needs_investigation` | `/copies?tab=perlu-perhatian` |
| Sepanjang hari | Checkout/check-in dengan scan | `/copies/scan` |
| Sepanjang hari | Unit rusak → pemeliharaan | `/copies/maintenance` |
| Sore | Cek kasus pemeliharaan melewati SLA | `/copies/maintenance` |
| Bulanan | Rekonsiliasi + laporan | `/copies/reconcile` |
| 3–6 bulan | Stock opname | `/copies/inspections` |

---

## 11. Ukuran & Bahan (pengadaan)

| Item | Spesifikasi | Estimasi kebutuhan |
|---|---|---|
| Stiker A4 | paper/vinyl matte, 8 label per lembar (80×50) | 1 lembar per 8 eksemplar baru + 10% reprint |
| Tinta printer | laser monokrom cukup (QR hitam) | — |
| Pelindung stiker | laminasi bening (opsional) | untuk buku sering dipinjam |

**Aturan SUP-01.** Pengadaan stiker mengikuti ukuran yang disepakati; perubahan ukuran = perubahan spesifikasi cetak (bukan perubahan kode QR).

---

## 12. Checklist Operasional

- [ ] Label 80×50 mm diuji cetak pada printer aktual (bukan hanya PDF)
- [ ] QR terbaca pada 4 merek ponsel berbeda
- [ ] Kode eksemplar terbaca manusia pada jarak 40 cm
- [ ] SOP tempel dipasang di ruang kerja
- [ ] Antrean label (belum cetak / belum tempel) dicek harian
- [ ] Reprint tercatat dengan alasan
- [ ] Stock opname pertama dijadwalkan sebelum cutover penuh
- [ ] Printer target dikonfirmasi pemilik (GAP-10)
- [ ] Kebijakan retensi foto dikonfirmasi pemilik (GAP-08)
