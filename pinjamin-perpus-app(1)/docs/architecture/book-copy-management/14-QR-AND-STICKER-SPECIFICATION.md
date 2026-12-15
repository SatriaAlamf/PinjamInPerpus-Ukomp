# 14 — QR & STICKER SPECIFICATION

Status: **DESIGN ONLY.**
Semua angka di dokumen ini adalah **spesifikasi desain**, bukan hasil pengukuran perangkat cetak.

---

## 1. Ringkasan Keputusan

| # | Keputusan | Alasan |
|---|---|---|
| Q-01 | QR eksemplar memuat **kode polos** `PIP-EX-0007-0003`, bukan JSON | Lebih pendek → modul QR lebih besar → lebih mudah dipindai |
| Q-02 | QR lama (`{"type":"book",...}`) tetap dikenali | Stiker lama mungkin masih menempel |
| Q-03 | Satu stiker per **eksemplar fisik**, bukan per judul | Inti perubahan model |
| Q-04 | Ukuran utama **80 × 50 mm** (8 × 5 cm)pada A4 | Diminta requirement; cukup untuk QR 30 mm + 3 baris teks |
| Q-05 | Tanpa logo pada stiker | GAP-09: requirement menyatakan tanpa logo |
| Q-06 | Kode eksemplar **tidak pernah berubah** walau stiker dicetak ulang | BR-LABEL-02 |
| Q-07 | QR dibuat di **backend** (simple-qrcode), bukan klien | Konsistensi + bisa dipakai cetak server-side |

---

## 2. Format Payload QR

### 2.1 Format utama (eksemplar)

```
PIP-EX-0007-0003
```

16 karakter. Level koreksi error **M** (15%) cukup untuk stiker berdebu.

### 2.2 Format alternatif (bila suatu saat butuh tipe eksplisit)

```json
{"t":"copy","v":1,"c":"PIP-EX-0007-0003"}
```

38 karakter. **Hanya dipakai** bila ada kebutuhan membedakan tipe tanpa lookup. Untuk stiker cetak, gunakan §2.1.

### 2.3 Format lama yang tetap harus dikenali

| Payload | Sumber | Perlakuan |
|---|---|---|
| `{"type":"book","id":7,"isbn":"...","title":"..."}` | `BookController::qrCode()` baris 160-165 | Resolve ke `Book`, tampilkan pilihan eksemplar |
| `{"type":"member","id":3,"member_id":"M-003","name":"..."}` | `MembersView.vue:216-226` | Resolve ke `Member` |
| `{"type":"member",...,"password":"..."}` | idem (versi lama) | Resolve ke `Member`, **abaikan** `password`, tandai peringatan |
| `PIP-EX-0007-0003` | **baru** | Resolve ke `BookCopy` |
| `https://<host>/c/PIP-EX-0007-0003` | QR berbasis URL (opsional) | Ambil segmen terakhir |

### 2.4 Aturan normalisasi input manual

```php
function normalizeCopyCode(string $raw): string
{
    $s = strtoupper(trim($raw));
    $s = preg_replace('/\s+/', '', $s);

    // toleransi salah baca
    $s = str_replace(['O', 'Q'], '0', $s);
    $s = str_replace(['I', 'L'], '1', $s);   // hanya pada segmen numerik

    // buang pemisah, lalu susun ulang
    $s = preg_replace('/[^A-Z0-9]/', '', $s);

    // cocokkan ke PIP EX XXXX XXXX
    if (preg_match('/^PIPEX(\d{4})(\d{4})$/', $s, $m)) {
        return "PIP-EX-{$m[1]}-{$m[2]}";
    }

    return $raw;
}
```

Diterapkan di `QrResolverService`. Tidak diterapkan pada payload JSON.

---

## 3. Struktur Kode Eksemplar

```
PIP-EX-0007-0003
│   │   │    └── nomor urut eksemplar dalam judul (4 digit)
│   │   └─────── nomor urut judul (4 digit)
│   └─────────── penanda "EXemplar"
└─────────────── kode perpustakaan
```

| Segmen | Panjang | Rentang | Catatan |
|---|---|---|---|
| `PIP` | 3 | tetap | Singkatan PinjamIn Perpus |
| `EX` | 2 | tetap | Membedakan dari kode lain |
| urut judul | 4 | `0001`–`9999` | Berdasarkan `books.id` yang dipetakan sekali saat migrasi |
| urut eksemplar | 4 | `0001`–`9999` | Per judul |

| Sifat | Nilai |
|---|---|
| Panjang total | 16 karakter (termasuk 2 tanda hubung) |
| Alfabet | digit + huruf kapital tetap |
| Pemisah | `-` (boleh dihilangkan saat input manual) |
| Panjang maksimum kolom DB | `VARCHAR(24)` (ruang untuk format alternatif) |

### 3.1 Kenapa bukan ULID di QR

| Format | Panjang | Modul QR 30 mm | Pemindaian |
|---|---|---|---|
| `PIP-EX-0007-0003` | 16 | ≈ 0.6 mm/modul | sangat mudah |
| `01JCV3X8K9QW4M2N7P5R6T8YAB` | 26 | ≈ 0.4 mm/modul | perlu kamera lebih dekat |
| `PIP-EX-01JCV3X8K9QW4M2N7P5R6T8` | 33 | ≈ 0.3 mm/modul | sering gagal di kamera HP murah |

`ulid` tetap ada di DB sebagai identitas internal (ADR-001), tapi tidak masuk QR.

> **OPEN QUESTION GAP-02:** bila pustakawan menginginkan format lain (mis. memuat tahun atau kode kategori), ganti `CopyCodeGenerator` saja — tidak ada perubahan skema.

---

## 4. Tata Letak Stiker 80 × 50 mm

### 4.1 Wireframe (skala 1 karakter ≈ 1.25 mm)

```
┌────────────────────────────────────────────────────────────────────┐
│ 80 mm × 50 mm                                                      │
│                                                                    │
│   ┌─────────────────────┐   LASKAR PELANGI                         │
│   │                     │   Andrea Hirata                          │
│   │                     │                                          │
│   │        [ QR ]       │   ──────────────────────────             │
│   │      30 × 30 mm     │                                          │
│   │                     │   PIP-EX-0007-0003                       │
│   │                     │                                          │
│   └─────────────────────┘   A-01-03                                │
│                                                                    │
│  ← 4 mm → ← 30 mm →← 3 →←──────── 39 mm ────────→← 4 mm →          │
└────────────────────────────────────────────────────────────────────┘
```

### 4.2 Pengukuran

| Elemen | Nilai | Keterangan |
|---|---|---|
| Lebar stiker | 80 mm | |
| Tinggi stiker | 50 mm | |
| Margin dalam | 4 mm semua sisi | |
| Area konten | 72 × 42 mm | |
| QR | 30 × 30 mm | Posisi kiri, vertikal center |
| Jarak QR–teks | 3 mm | |
| Area teks | 39 × 42 mm | |
| Judul | 9 pt bold, maks 2 baris, ellipsis | |
| Pengarang | 7.5 pt regular, 1 baris, ellipsis | |
| `copy_code` | 10 pt bold monospace | **elemen terpenting** |
| Kode lokasi | 8 pt regular | Opsional |
| Garis pemisah | 0.3 pt, 1 mm di atas `copy_code` | |

### 4.3 Zona aman

| Zona | Isi |
|---|---|
| Wajib terbaca | `copy_code` (10 pt bold) |
| Sebaiknya terbaca | Judul, pengarang |
| Opsional | Lokasi rak, nomor panggil |

Bila ruang tidak cukup (judul sangat panjang), **potong judul**, jangan perkecil `copy_code`.

### 4.4 Contoh isi

```
┌───────────────────────────────────────┐
│ ┌─────────┐  BUMI MANUSIA             │
│ │         │  Pramoedya A. Toer        │
│ │  [QR]   │  ─────────────────        │
│ │         │  PIP-EX-0009-0001         │
│ └─────────┘  A-02-01                  │
└───────────────────────────────────────┘
```

---

## 5. Tata Letak Halaman A4

### 5.1 Grid 80 × 50 mm

A4 portrait: **210 × 297 mm**.

| Parameter | Nilai |
|---|---|
| Margin halaman | 10 mm semua sisi |
| Area cetak | 190 × 277 mm |
| Kolom | **2** |
| Baris | **5** |
| Ukuran grid | 160 × 250 mm |
| Sisa horizontal | 30 mm → jarak antar kolom 30 mm (atau 15 mm kiri-kanan) |
| Sisa vertikal | 27 mm → jarak antar baris 5.4 mm |
| Label per halaman | **10** |

```
┌───────────────────────────── A4 210 × 297 ─────────────────────────────┐
│ ←10→                                                              ←10→ │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │ 80×50                │            │ 80×50                │          │
│  └──────────────────────┘            └──────────────────────┘          │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │                      │            │                      │          │
│  └──────────────────────┘            └──────────────────────┘          │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │                      │            │                      │          │
│  └──────────────────────┘            └──────────────────────┘          │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │                      │            │                      │          │
│  └──────────────────────┘            └──────────────────────┘          │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │                      │            │                      │          │
│  └──────────────────────┘            └──────────────────────┘          │
│                                                                        │
│                        ← 10 label / halaman →                          │
└────────────────────────────────────────────────────────────────────────┘
```

### 5.2 Grid 70 × 40 mm (alternatif)

| Parameter | Nilai |
|---|---|
| Kolom × baris | 2 × 6 |
| Ukuran grid | 140 × 240 mm |
| Label per halaman | **12** |
| QR | 25 × 25 mm |
| `copy_code` | 9 pt |

### 5.3 Garis potong

| Opsi | Keterangan |
|---|---|
| `showCutLines: true` (default) | Garis 0.2 pt abu 50% pada batas stiker |
| `showCutLines: false` | Untuk kertas stiker pre-cut (label sheet) |

Garis potong **tidak** boleh menyentuh area konten (margin 4 mm melindungi).

---

## 6. Spesifikasi QR Teknis

| Parameter | Nilai |
|---|---|
| Library backend | `simplesoftwareio/simple-qrcode ^4.2` (**sudah terpasang**) |
| Format | PNG |
| Ukuran generate | 300 × 300 px |
| Ukuran cetak | 30 × 30 mm (≈ 254 dpi efektif) |
| Error correction | `M` (15%) |
| Margin (quiet zone) | 4 modul |
| Warna | Hitam `#000000` di putih `#FFFFFF` |
| Inversi | **dilarang** (putih di hitam sering gagal) |

### 6.1 Pemanggilan

```php
$png = QrCode::format('png')
    ->size(300)
    ->errorCorrection('M')
    ->margin(1)
    ->generate($copy->copy_code);
```

Pola ini konsisten dengan `BookController::qrCode()` baris 170.

### 6.2 Uji keterbacaan minimum

| Skenario | Syarat |
|---|---|
| Kamera HP 8 MP, jarak 15 cm | Terbaca < 1 detik |
| Cetak laser 600 dpi | Terbaca |
| Cetak inkjet 300 dpi | Terbaca |
| Setelah 100× pemindaian | Masih terbaca (uji ketahanan) |
| Sudut miring 30° | Terbaca |

Bila gagal: perbesar QR ke 35 mm dan kurangi area teks.

---

## 7. Alur Cetak

```
1. Staff buka /labels
2. Pilih sumber:
   - Semua eksemplar label_status = 'pending'
   - Per judul
   - Pilih manual
3. Sistem ambil data:
   GET /api/staff/labels/batch?book_id=&copy_ids=
4. Pratinjau grid (LabelGrid.vue)
5. Pilih metode:
   (a) PDF klien  → jspdf (SUDAH ADA)
   (b) Cetak langsung → window.print() + @page
   (c) PDF server → BUTUH DEPENDENSI BARU (ADR-006)
6. Setelah tercetak:
   POST /api/staff/labels/reprint  → label_status = 'printed' (kecuali sudah 'applied', lihat §7.2)
7. Staff tempel stiker, lalu:
   PUT /api/staff/book-copies/{id}/label { label_status: 'applied' }
```

### 7.1 Kenapa dua langkah (`printed` → `applied`)

| Alasan | Detail |
|---|---|
| Fisik | Mencetak belum berarti menempel |
| Kesalahan | Stiker bisa tertukar saat menempel |
| Guard | LB-03 mencegah eksemplar `available` dengan label `pending` |

Bila `PRINT_MARKS_APPLIED=false`, pencetakan hanya menghasilkan `printed`.

### 7.2 Cetak ulang

| Aturan | Detail |
|---|---|
| Kode **tidak berubah** | BR-LABEL-02 |
| Alasan wajib | `stiker rusak`, `hilang`, `salah tempel` |
| Event | `label_reprinted` dengan `metadata.print_count` |
| Stiker lama | Wajib dimusnahkan; UI menampilkan peringatan |
| Batas | Tidak ada batas, tapi > 3× per eksemplar memicu laporan |

**Aturan status label saat cetak ulang (wajib):**

| `label_status` sebelum | Sesudah cetak ulang | Alasan |
|---|---|---|
| `pending` | `printed` | cetak pertama |
| `damaged` | `printed` | stiker lama rusak, sudah dilepas |
| `printed` | `printed` | cetak ulang sebelum ditempel |
| `applied` | **tetap `applied`** | stiker lama masih menempel dan valid sampai diganti; menurunkan ke `printed` akan melanggar LB-03 (`available` wajib `applied`) |

Endpoint `POST /staff/labels/reprint` menangani **pencatatan cetak** (pertama maupun ulang), bukan menghasilkan PDF. Payload: `{ "copy_ids": [12, 13], "reason": "stiker rusak" }`. `reason` wajib hanya bila minimal satu eksemplar sudah pernah dicetak.

> Nama endpoint dipertahankan demi kompatibilitas dokumen lain, tetapi maknanya "catat cetak". Alternatif yang lebih jelas: `POST /staff/labels/mark-printed`.

---

## 8. Implementasi Cetak: Tiga Opsi

| Opsi | Kebutuhan | Kelebihan | Kekurangan |
|---|---|---|---|
| **A. jspdf (klien)** | Sudah ada | Nol dependency, sudah dipakai `ReportsView` | Kontrol presisi terbatas; QR harus di-render klien (`qrcode.vue`) |
| **B. window.print()** | Sudah ada | Paling presisi (CSS `@page`), dukungan font penuh | Bergantung dialog print browser; sulit diotomasi |
| **C. PDF server** | **Butuh library baru** (`barryvdh/laravel-dompdf` atau `mpdf`) | Konsisten, bisa dijadwalkan, bisa di-email | Menambah dependensi PHP |

> **Rekomendasi:** mulai dengan **B** (paling murah dan paling presisi), sediakan **A** sebagai fallback. **C** ditunda sampai ada kebutuhan cetak massal terjadwal.
>
> Lihat ADR-006 di `21-ARCHITECTURE-DECISION-RECORDS.md`.

### 8.1 CSS `@page` untuk opsi B

```css
@page {
  size: A4 portrait;
  margin: 10mm;
}

@media print {
  .no-print { display: none !important; }   /* sudah ada di style.css:152-156 */
  .label-sheet { display: grid; grid-template-columns: repeat(2, 80mm); gap: 5.4mm 30mm; }
  .label { width: 80mm; height: 50mm; break-inside: avoid; }
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
```

> `.no-print` sudah ada di `src/style.css` tetapi belum dipakai template mana pun — sekarang dipakai.

---

## 9. Validasi Sebelum Cetak

| # | Cek | Pesan bila gagal |
|---|---|---|
| V-1 | `copy_code` tidak kosong | "Eksemplar belum punya kode" |
| V-2 | `copy_code` unik dalam batch | "Kode ganda terdeteksi" |
| V-3 | `circulation_status !== 'retired'` | "Eksemplar dikeluarkan tidak dapat dicetak" |
| V-4 | `label_status ∈ (pending, damaged)` atau `reprint=true` | "Gunakan menu cetak ulang" |
| V-5 | Jumlah ≤ 500 per batch | "Maksimal 500 label per cetak" |
| V-6 | Judul tidak kosong | "Data buku tidak lengkap" |

---

## 10. Penanganan Stiker Bermasalah

| Masalah | Alur |
|---|---|
| QR tidak terbaca | Staff ketik `copy_code` manual → event `manual_identification` |
| QR terbaca tapi salah eksemplar | `label_mismatch` event + koreksi `book_id` oleh admin |
| Stiker hilang | `label_status = 'damaged'` → cetak ulang |
| Dua stiker sama | Tandai satu `damaged`, investigasi; `copy_code` tidak berubah |
| Stiker menempel di buku salah | Pindahkan stiker **atau** cetak ulang untuk keduanya; catat `label_mismatch` |

---

## 11. Integrasi dengan `QrResolverService`

```
masukan mentah
   │
   ├─ JSON?  → parse, cek "type"/"t"
   │            ├─ "copy"   → BookCopy by copy_code
   │            ├─ "book"   → Book by id  (+ daftar eksemplar available)
   │            └─ "member" → Member by id (abaikan password)
   │
   ├─ URL?   → ambil segmen terakhir → lanjut ke kode polos
   │
   └─ kode polos → normalizeCopyCode() → BookCopy by copy_code
                    └─ gagal? → coba interpretasi sebagai member_id / NIM
```

Keluaran selalu `{ resolved_type, entity, warnings[], suggested_actions[] }`.

---

## 12. Spesifikasi Fisik Stiker

| Aspek | Rekomendasi | Catatan |
|---|---|---|
| Bahan | Stiker vinyl / polyester | Kertas biasa cepat rusak |
| Perekat | Permanent, tahan lembap | |
| Laminasi | Opsional (glossy) | Melindungi dari gesekan |
| Warna | Putih, cetak hitam | |
| Posisi tempel | Sampul belakang dalam, atau halaman belakang | **OPEN QUESTION** |
| Alternatif | Sampul depan bawah kanan | Lebih cepat dipindai |

**OPEN QUESTION:** posisi tempel baku belum ditentukan. Ini memengaruhi waktu scan (halaman dalam = harus buka buku).

---

## 13. Kebutuhan yang Belum Terverifikasi

| # | Item | Status |
|---|---|---|
| GAP-02 | Format kode final (`PIP-EX-XXXX-XXXX` vs lain) | **OPEN** |
| GAP-09 | Logo pada stiker | Requirement: **tidak** |
| GAP-10 | Perangkat cetak (laser A4 vs thermal) | **OPEN** — memengaruhi §8 |
| — | Posisi tempel baku | **OPEN** |
| — | Kertas stiker yang tersedia di pasaran lokal | **GAP** |
| — | Apakah perlu barcode 1D selain QR | **OPEN** — scanner USB lama hanya membaca 1D |

> Bila scanner USB yang dipakai hanya mendukung barcode 1D (Code 128), tambahkan barcode horizontal di bawah QR yang memuat `copy_code` yang sama. Keputusan ini menunggu GAP-10.

---

## 14. Test yang Harus Ada

| # | Test | Jenis |
|---|---|---|
| 1 | QR 16 karakter, error correction M | unit |
| 2 | `normalizeCopyCode("pip ex 0007 0003")` → `PIP-EX-0007-0003` | unit |
| 3 | `normalizeCopyCode` menolak input tidak valid | unit |
| 4 | Resolver menerima payload lama `type=book` | unit |
| 5 | Resolver mengabaikan `password` pada QR member lama | unit |
| 6 | Batch 10 label menghasilkan 1 halaman A4 | unit |
| 7 | Batch 11 label menghasilkan 2 halaman | unit |
| 8 | Cetak ulang tidak mengubah `copy_code` | unit |
| 9 | Label `pending` tidak bisa dipinjam | integrasi |
| 10 | QR terbaca dari cetakan nyata | **manual** |
