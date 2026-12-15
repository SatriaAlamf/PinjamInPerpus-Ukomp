# 02 — SYSTEM DESIGN

Status: **DESIGN ONLY.**
Cakupan: prinsip desain, seluruh keputusan arsitektur (ADR-001..ADR-012), model domain eksemplar (tiga dimensi ortogonal + state machine + event), 8 alur bisnis nyata, 28 edge case, matriks otomatis vs manual, integrasi modul existing, model keamanan, taksonomi error, dan aturan prioritas dokumen.

Dokumen ini adalah **rujukan desain tunggal** untuk fitur eksemplar (`book_copies`). Implementasi rinci ada di dokumen lain:

| Dokumen | Isi |
|---|---|
| `01-PROJECT-AUDIT.md` | Kondisi as-is, temuan (C-*, SEC-*), requirement BR-*, GAP |
| `03-DATABASE-BACKEND-DESIGN.md` | DDL, ERD, migrasi, API, konkurensi, error handling implementasi |
| `04-APPLICATION-UI-UX-DESIGN.md` | Layar Android, dashboard web, komponen, QR/stiker |
| `05-IMPLEMENTATION-ROADMAP.md` | Testing, operasional, review, fase |

---

## 1. Prinsip Desain & Ruang Lingkup

### 1.1 Prinsip

| # | Prinsip | Konsekuensi desain | Sumber |
|---|---|---|---|
| P-1 | **Tiga dimensi ortogonal** — status sirkulasi, kondisi fisik, status label adalah tiga fakta berbeda | Tiga kolom terpisah; `lost` bukan kondisi; `overdue` bukan status eksemplar | ADR-002, §3.1 |
| P-2 | **Semua transisi lewat satu pintu** | Setiap perubahan status via `BookCopyService` di dalam `DB::transaction` + `lockForUpdate` pada baris `book_copies` | §3.2, `03-DATABASE-BACKEND-DESIGN.md` §Konkurensi |
| P-3 | **Satu transisi = satu guard = satu event** | `reserved → maintenance` dilarang; harus dua langkah | §3.2.2 |
| P-4 | **Turunan dihitung, bukan disimpan** bila bisa dihitung | `overdue`, `available_stock`, `borrowed_count` adalah turunan | ADR-004, ADR-005, §3.6 |
| P-5 | **Audit append-only** | `book_copy_events` tanpa `UPDATE`/`DELETE`; tidak ada route mutasi | §3.7, §8.5 |
| P-6 | **Identitas imutabel** | `ulid` + `copy_code` tidak pernah berubah; cetak ulang memakai kode sama | ADR-001, ADR-010, LB-01 |
| P-7 | **QR bukan kredensial** | QR hanya `copy_code`; semua endpoint tetap butuh token | §8.4 |
| P-8 | **Admin ≠ petugas** | Operasi destruktif admin-only; policy membandingkan `role` eksplisit | §8.2, §8.3 |
| P-9 | **Gagal = rollback total** | Tidak ada "sebagian tersimpan" pada transaksi multi-item | §9, E-17 |
| P-10 | **Error punya kode mesin** | Setiap penolakan punya `errors.code` stabil, bukan hanya pesan | §9 |
| P-11 | **Idempoten bila sudah tercapai** | Transisi yang sudah tercapai → 200; yang tidak mungkin → 409 | `03-DATABASE-BACKEND-DESIGN.md` §Idempotensi |
| P-12 | **Nol dependency baru bila CSS/native cukup** | Cetak label via `window.print()`, test frontend ditunda | ADR-006, ADR-008 |

### 1.2 Ruang lingkup

**Termasuk:**

| Area | Cakupan |
|---|---|
| Registrasi eksemplar | `copy_code` generator, bulk generate 1..500, kondisi awal |
| Label | `pending → printed → applied`, cetak ulang, stiker rusak |
| Sirkulasi | checkout (mobile request + walk-in), checkin, perpanjangan |
| Inspeksi | `inspection_sessions`, `copy_inspections`, flag investigasi |
| Perawatan | `copy_maintenance` (`reported → completed`/`unrepairable`) |
| Kehilangan | hilang saat dipinjam (`outcome=lost`) vs hilang di rak (2 sesi + verifikasi admin) |
| Retire | `retired` + `retired_reason`, tanpa hard delete bila ada histori |
| Audit | `book_copy_events` + `audit_logs` |
| Integrasi | Denda, notifikasi, laporan, media, setting (§7) |

**Tidak termasuk:**

| Di luar cakupan | Alasan |
|---|---|
| Reservasi/waitlist per judul | ADR-009, GAP-03 di `01-PROJECT-AUDIT.md` |
| Barcode 1D | Menunggu GAP-10 |
| RFID | Tidak diminta |
| PDF server (dompdf/mpdf) | ADR-006 — ditunda sampai ada pemicu |
| Tooling test frontend (Vitest) | ADR-008 — deferred |
| API eksternal (OPAC, SLiMS), akuntansi/aset, prediksi kerusakan ML | Tidak diminta |
| 2FA staff, enkripsi kolom, rotasi token, SSO, WAF | §8, di luar cakupan |

### 1.3 Aktor & konteks fisik

| Aktor | Tempat | Perangkat | Keterbatasan nyata |
|---|---|---|---|
| Visitor | mana saja | Mobile | Tanpa akun |
| Member | mana saja / di perpustakaan | Mobile | Sinyal buruk di rak belakang |
| Staff | meja sirkulasi | Web desktop + scanner USB/kamera | Antrean, waktu proses < 60 detik |
| Staff | rak (stock opname) | Web tablet / mobile | Harus mobile, sering offline |
| Admin | ruang kerja | Web desktop | Butuh laporan & konfigurasi |

---

## 2. Keputusan Arsitektur (ADR-001..ADR-012)

ADR bersifat **mengikat implementasi**. Mengubah ADR = mengubah desain, bukan sekadar detail kode.

### 2.0 Indeks ADR

| ADR | Judul | Status |
|---|---|---|
| 001 | Identitas ganda: ULID internal + `copy_code` manusiawi | Accepted |
| 002 | Tiga dimensi ortogonal: status sirkulasi, kondisi, label | Accepted |
| 003 | `loan_batch_id` menggantikan tabel `loan_items` | Accepted |
| 004 | `books.stock` menjadi cache turunan | Accepted |
| 005 | `overdue` diturunkan dari `due_date`, bukan status tersimpan | Accepted (dengan kompromi) |
| 006 | Cetak label: browser print dulu, PDF server nanti | Accepted |
| 007 | Flag `needs_investigation` menggantikan tabel investigasi | Accepted |
| 008 | Tooling test frontend ditunda | Deferred |
| 009 | Reservasi/waitlist tidak masuk fase ini | Accepted |
| 010 | Payload QR eksemplar: kode polos, bukan JSON | Accepted |
| 011 | Pengembalian memakai `outcome`, bukan `condition_in = 'lost'` | Accepted |
| 012 | Double-loan dicegah di level DB lewat generated column + unique index | Accepted |

### 2.1 ADR-001 — Identitas Ganda: ULID Internal + `copy_code` Manusiawi

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `03-DATABASE-BACKEND-DESIGN.md` §Skema `book_copies`, `04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker

#### Context

Setiap eksemplar fisik butuh identitas yang:

1. tidak pernah berubah (dicetak di stiker),
2. bisa dibaca manusia dan diketik manual bila QR rusak,
3. tidak mudah ditebak dari endpoint publik,
4. cukup pendek agar QR tetap terbaca pada stiker 80×50 mm.

Kode aktual memakai auto-increment `id` untuk buku (`books.id`) dan QR memuat `{"type":"book","id":7}`.

#### Decision

Simpan **dua** identitas pada `book_copies`:

| Kolom | Format | Panjang | Dipakai untuk |
|---|---|---|---|
| `ulid` | ULID | 26 | referensi internal, relasi, JSON API |
| `copy_code` | `PIP-EX-{4digit}-{4digit}` | 16 | QR, stiker, input manual, komunikasi |

Keduanya **imutabel**. `copy_code` tidak pernah di-`UPDATE`.

#### Consequences

**Positif:**

- QR 16 karakter → modul lebih besar → terbaca kamera murah.
- Input manual mungkin (`PIP-EX-0007-0003` bisa didikte lewat telepon).
- `ulid` mencegah enumerasi sekuensial bila `copy_code` suatu saat diekspos.
- `copy_code` punya makna visual (nomor judul vs nomor eksemplar) → membantu staff menemukan rak.

**Negatif:**

- Dua kolom unik = dua index unik.
- Generator harus menjaga keduanya unik (retry 5×).
- `copy_code` membocorkan jumlah eksemplar per judul. Dapat diterima: informasi ini sudah publik di katalog.

**Netral:**

- `copy_code` bukan pengganti `id` untuk foreign key — tetap pakai `id`/`ulid` agar tidak ada cascade string.

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hanya `id` auto-increment | QR terlalu pendek/mudah ditebak; tidak ada makna visual |
| Hanya ULID | 26 karakter → QR padat → sering gagal di kamera murah |
| UUID v4 | 36 karakter, sama masalahnya dengan ULID tapi lebih panjang |
| Kode acak 8 karakter | Tidak bisa diprediksi artinya, sulit didikte, rawan tabrakan |
| `copy_code` = ISBN + urutan | ISBN tidak unik/tidak selalu ada (C-01) |
| Kode berbasis lokasi rak | Lokasi berubah; kode tidak boleh berubah |

#### Catatan implementasi

- `CopyCodeGenerator` bertanggung jawab atas keduanya.
- Bila `GAP-02` memutuskan format lain, hanya generator yang berubah — skema tidak.

### 2.2 ADR-002 — Tiga Dimensi Ortogonal: Status Sirkulasi, Kondisi, Label

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** §3.1 dokumen ini

#### Context

Sistem lama memakai `borrowings.book_condition` dengan enum `good, fair, poor, damaged, lost` (`2026_02_23_000004_update_book_condition_enum.php`). Satu kolom mencampur:

- kondisi fisik (`good`, `poor`),
- status kehilangan (`lost`),
- dan tidak bisa menyatakan "sedang dipinjam".

Akibatnya tidak mungkin menjawab "eksemplar ini sedang dipinjam **dan** kondisinya buruk".

#### Decision

Pisahkan menjadi tiga kolom independen pada `book_copies`:

| Kolom | Nilai | Sifat |
|---|---|---|
| `circulation_status` | `pending_label, available, reserved, on_loan, maintenance, lost, retired` | eksklusif |
| `condition` | `excellent, good, fair, poor, damaged` | ortogonal |
| `label_status` | `pending, printed, applied, damaged` | siklus sendiri |

`borrowings.book_condition` **dipertahankan** untuk kompatibilitas, tetapi nilainya diturunkan dari `condition_in`.

#### Consequences

**Positif:**

- "Dipinjam dan rusak" kini mungkin.
- `lost` bukan lagi kondisi fisik — buku hilang tidak punya kondisi yang diketahui.
- Inspeksi bisa mencatat kondisi tanpa mengubah status sirkulasi.
- Label punya siklus sendiri (cetak ulang ≠ ubah status).

**Negatif:**

- Tiga kolom harus dijaga konsisten (mis. `damaged` ⇒ `maintenance`).
- Perlu aturan aplikasi, tidak bisa murni constraint DB.
- Data lama perlu dipetakan (`book_condition` → `condition_in`).

**Netral:**

- Enum `condition` berbeda dari enum lama (`good/fair/poor/damaged/lost`) — pemetaan wajib eksplisit.

#### Pemetaan data lama

| `book_condition` lama | `condition` baru |
|---|---|
| `good` | `good` |
| `fair` | `fair` |
| `poor` | `poor` |
| `damaged` | `damaged` |
| `lost` | `NULL` (tidak diketahui) |

> **Amandemen (review):** `lost` **tidak pernah** masuk `condition_in` pada alur baru. Saat pengembalian, gunakan `outcome = 'lost'`; `condition_in` harus `NULL`. Lihat ADR-011.

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Satu kolom `status` gabungan | Persis masalah yang sedang diperbaiki |
| Tambah `is_lost` boolean pada `condition` | Tetap mencampur; `lost` bukan kondisi |
| Pisah tabel `copy_conditions` (histori) | Histori sudah ada di `book_copy_events`; kolom terkini cukup |
| Pakai `borrowings.book_condition` saja | Tidak bisa menyatakan status eksemplar di luar peminjaman |

### 2.3 ADR-003 — `loan_batch_id` Menggantikan Tabel `loan_items`

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `01-PROJECT-AUDIT.md` BR-CIRC-02, `03-DATABASE-BACKEND-DESIGN.md` §Skema `borrowings`

#### Context

Requirement BR-CIRC-02: satu transaksi peminjaman bisa berisi beberapa eksemplar (staff memindai 3 buku untuk satu member).

Model saat ini: satu baris `borrowings` = satu `book_id`. Untuk multi-item ada dua pilihan: tabel pivot, atau kelompokkan baris yang sudah ada.

#### Decision

Tambahkan `borrowings.loan_batch_id CHAR(26) NULL`. Baris yang dibuat dalam satu transaksi berbagi `loan_batch_id` yang sama (ULID).

Tidak ada tabel `loan_items`.

#### Consequences

**Positif:**

- Nol tabel baru; nol join baru untuk laporan yang sudah ada.
- Setiap eksemplar tetap punya baris `borrowings` sendiri → denda, jatuh tempo, dan status per eksemplar tetap independen.
- Laporan lama (`ReportController`) tidak perlu diubah.
- Rollback batch = hapus/batalkan baris dengan `loan_batch_id` sama.

**Negatif:**

- Tidak ada constraint DB yang menjamin konsistensi batch (semua baris harus punya `member_id` sama).
- Butuh validasi aplikasi: `loan_batch_id` hanya dikelompokkan bila `member_id` sama.
- "Satu transaksi" bukan entitas ber-PK; tidak bisa direferensikan FK.

**Netral:**

- `loan_batch_id` nullable → data lama tetap valid.

#### Aturan implementasi

| # | Aturan |
|---|---|
| BT-1 | `loan_batch_id` dihasilkan sekali per `POST /staff/scan/checkout` |
| BT-2 | Semua baris dalam batch wajib `member_id` sama |
| BT-3 | Semua baris dibuat dalam satu `DB::transaction` |
| BT-4 | Pembatalan batch memakai `loan_batch_id`, bukan id individual |
| BT-5 | Batch dengan 1 item tetap diberi `loan_batch_id` (konsisten) |

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tabel `loan_items` (header-detail) | Butuh migrasi data `borrowings` → 2 tabel; memecah semua query laporan |
| `parent_borrowing_id` | Semantik ambigu (baris mana yang induk?) |
| JSON array `book_copy_ids` di satu baris | Tidak bisa di-index, tidak bisa di-FK, sulit diquery |
| Satu baris per eksemplar tanpa pengelompokan | Tidak bisa membatalkan satu transaksi sebagai unit |

> Bila kelak dibutuhkan entitas "transaksi" yang bisa direferensikan (mis. untuk struk bernomor), tambahkan tabel `loan_batches` yang hanya menyimpan metadata (id, member_id, processed_by, created_at) dan ubah `loan_batch_id` menjadi FK. Itu migrasi aditif.

### 2.4 ADR-004 — `books.stock` Menjadi Cache Turunan

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `03-DATABASE-BACKEND-DESIGN.md` §Skema `books` + §Performa

#### Context

`books.stock` saat ini adalah **sumber kebenaran** (`Book::getAvailableStockAttribute()` baris 96-99). Setelah ada `book_copies`, kebenaran pindah ke tabel eksemplar.

Namun `stock` dan `available_stock` dipakai oleh:

- `BookController::index/show`
- `Mobile\CatalogController`
- `web-staff-vite` (`BooksView`, `BookEditorView`, `ReportsView`, `TransactionsView`)
- `BorrowingController::store()` baris 141

Menghapus kolom = breaking change di tiga klien.

#### Decision

`books.stock` **tetap ada**, tetapi berubah menjadi **cache turunan** yang dipelihara `BookCopyObserver`.

```
stock            = COUNT(book_copies WHERE circulation_status != 'retired')
borrowed_count   = COUNT(book_copies WHERE circulation_status IN ('on_loan','reserved'))
available_stock  = COUNT(book_copies WHERE circulation_status = 'available')
```

Observer selalu **menghitung ulang absolut**, tidak pernah `increment`/`decrement`.

Command `books:recalculate-stock` untuk rekonsiliasi.

#### Consequences

**Positif:**

- Kontrak API lama utuh → mobile & web versi lama tetap jalan.
- Katalog tidak perlu `COUNT(*)` per request.
- `decrement('stock')` di `returnBook()` (C-08) bisa dihapus tanpa memecah klien.

**Negatif:**

- Dua sumber data untuk hal yang sama → risiko drift.
- Setiap perubahan eksemplar menambah satu `UPDATE books`.
- Bulk insert harus menonaktifkan observer sementara agar tidak N× update.

**Netral:**

- `stock` tidak lagi bisa diisi manual dari form. `BookController::store/update` harus mengabaikan input `stock` saat flag aktif.

#### Mitigasi drift

| # | Mitigasi |
|---|---|
| D-1 | Observer selalu hitung ulang absolut |
| D-2 | Command rekonsiliasi harian 02:00 |
| D-3 | Health check melaporkan `cache_mismatch_books` |
| D-4 | Test I-15..I-20 memverifikasi setiap perubahan |
| D-5 | Bulk memakai `withoutEvents` + satu rekalkulasi |

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hapus `books.stock` | Breaking change 3 klien; tidak perlu sekarang |
| Hitung `available_stock` on-the-fly | N+1; `scopeAvailable` sudah jadi masalah |
| Cache di Redis | Infrastruktur baru untuk masalah yang bisa diselesaikan kolom DB |
| View MySQL `book_stock_view` | Tidak bisa di-`UPDATE`, Eloquent jadi rumit |
| Trigger MySQL | Sulit di-debug, tidak terlihat di kode aplikasi |

### 2.5 ADR-005 — `overdue` Diturunkan dari `due_date`, Bukan Status Tersimpan

**Status:** Accepted (dengan kompromi)
**Tanggal:** 2026-11-15
**Konteks dokumen:** §3.5 dokumen ini

#### Context

`borrowings.status` enum memuat `overdue` (`2026_02_22_000001_update_borrowings_status_enum.php`). Nilai ini harus di-`UPDATE` oleh scheduler. Bila scheduler mati, data menjadi basi.

`Borrowing::getIsOverdueAttribute()` sudah menghitung dari `due_date` (baris 108-115), sehingga ada **dua sumber kebenaran**.

#### Decision

- **Sumber kebenaran:** `due_date < today` (dihitung).
- **Nilai enum `overdue` dipertahankan** untuk kompatibilitas klien & laporan, diperbarui oleh `borrowings:mark-overdue`.
- Endpoint baru **tidak** boleh mempercayai `status = 'overdue'`; selalu hitung ulang.
- `BookCopy` **tidak** punya status `overdue`. Overdue adalah properti peminjaman, bukan eksemplar.

#### Consequences

**Positif:**

- Scheduler mati tidak membuat sistem salah (hanya tampilan/laporan yang tertinggal).
- Eksemplar tetap `on_loan` walau terlambat → tidak ada status eksemplar yang perlu di-reset.
- Perpanjangan tidak perlu mengubah status eksemplar (BR-CIRC-08).

**Negatif:**

- Dua representasi tetap ada (`status` tersimpan vs dihitung).
- Query "semua yang overdue" harus memakai scope `Borrowing::scopeOverdue()` yang menangani keduanya (sudah begitu di baris 197-204).
- Laporan berbasis `status` bisa berbeda dari UI berbasis tanggal bila scheduler mati.

**Netral:**

- Enum `overdue` tidak dihapus (menghapus = breaking change).

#### Aturan

| # | Aturan |
|---|---|
| O-1 | Endpoint baru menghitung overdue dari `due_date` |
| O-2 | Scheduler tetap berjalan agar laporan konsisten |
| O-3 | `BookCopy` tidak punya nilai `overdue` |
| O-4 | Denda keterlambatan selalu dihitung dari `due_date`, tidak dari `status` |

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hapus nilai `overdue` dari enum | Breaking change; klien mobile memetakan nilai ini |
| Simpan `overdue` sebagai status eksemplar | Menciptakan status yang butuh reset manual |
| Hanya pakai status tersimpan | Basi bila scheduler mati |
| Trigger MySQL untuk update overdue | Sulit di-debug; tetap butuh scheduler |

### 2.6 ADR-006 — Cetak Label: Browser Print Dulu, PDF Server Nanti

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker

#### Context

Requirement: cetak stiker QR 8×5 cm pada A4.

Dependency aktual:

| Kebutuhan | Tersedia |
|---|---|
| Generate QR | `simplesoftwareio/simple-qrcode ^4.2` (backend), `qrcode.vue ^3.6.0` (web) |
| PDF | `jspdf ^2.5.2` + `jspdf-autotable` (web) — **backend tidak ada** |
| Excel | `maatwebsite/excel ^3.1` (backend), `xlsx` (web) |
| CSS print | `@media print` sudah ada di `src/style.css:152-156` |

#### Decision

Implementasikan **dua** jalur, tanpa dependency backend baru:

| Prioritas | Metode | Alasan |
|---|---|---|
| **1 (utama)** | `window.print()` + CSS `@page` | Paling presisi, nol dependency, sudah ada `.no-print` |
| **2 (fallback)** | `jspdf` di klien | Sudah terpasang, bisa diunduh sebagai file |
| **3 (ditunda)** | PDF server (`dompdf`/`mpdf`) | Butuh dependency PHP baru |

PDF server hanya ditambahkan bila muncul kebutuhan: cetak massal terjadwal, cetak dari server tanpa browser, atau kirim label via email.

#### Consequences

**Positif:**

- Nol dependency baru.
- Kontrol presisi milimeter lewat CSS `@page`.
- `.no-print` yang sudah ada akhirnya terpakai.

**Negatif:**

- Bergantung dialog print browser (tidak bisa diotomasi penuh).
- Perbedaan driver printer bisa menggeser margin.
- Tidak bisa menghasilkan PDF di server (mis. untuk antrean cetak).

**Netral:**

- `jspdf` sebagai fallback memberi jalur unduhan bila print dialog bermasalah.

#### Kapan ADR ini harus ditinjau

| Pemicu | Tindakan |
|---|---|
| Butuh cetak > 1000 label sekaligus | Pertimbangkan PDF server |
| Butuh cetak tanpa interaksi browser | PDF server wajib |
| Butuh label dikirim ke vendor cetak | PDF server wajib |
| `GAP-10` memutuskan printer thermal | Tinjau ulang seluruh spesifikasi stiker |

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Langsung tambah `barryvdh/laravel-dompdf` | Dependency baru untuk masalah yang bisa diselesaikan CSS |
| `html2canvas` + `jspdf` | Dependency baru; `jspdf` bisa render langsung |
| Library label khusus (mis. `pdf-lib`) | Berlebihan |
| Cetak via Excel | Layout mm tidak presisi |

### 2.7 ADR-007 — Flag `needs_investigation` Menggantikan Tabel Investigasi

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `03-DATABASE-BACKEND-DESIGN.md` §Skema `book_copies`, §4.8 dokumen ini

#### Context

Alur kehilangan di rak menyebut `copy_investigation` sebagai tugas verifikasi ketika eksemplar tidak ditemukan 2 sesi berturut-turut.

Kebutuhan sebenarnya: menandai eksemplar yang perlu diperiksa, dan mengetahui sejak kapan.

#### Decision

Gunakan dua kolom pada `book_copies`:

```
needs_investigation      BOOLEAN DEFAULT FALSE
investigation_opened_at  TIMESTAMP NULL
```

Command `inspections:flag-missing` mengisinya otomatis.

Tidak ada tabel `copy_investigations`.

#### Consequences

**Positif:**

- Nol tabel baru.
- Query "apa yang perlu diperiksa" = satu `WHERE needs_investigation = TRUE` dengan index.
- Flag otomatis hilang saat eksemplar ditemukan.

**Negatif:**

- Tidak ada riwayat tindak lanjut (siapa memeriksa, kapan, hasilnya).
- Tidak bisa punya PIC atau tenggat per investigasi.
- Tidak bisa menyimpan lebih dari satu investigasi bersamaan untuk satu eksemplar.

**Netral:**

- Riwayat lengkap tetap ada di `book_copy_events` + `copy_inspections`.

> `ponytail:` flag + timestamp. Tambah tabel `copy_investigations` bila butuh PIC, tenggat, riwayat tindak lanjut multi-langkah, atau SLA.

#### Kapan harus dinaikkan ke tabel

| Pemicu |
|---|
| Butuh menugaskan PIC investigasi |
| Butuh tenggat & eskalasi |
| Butuh lebih dari satu investigasi terbuka per eksemplar |
| Butuh laporan SLA investigasi |

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tabel `copy_investigations` sekarang | 1 tabel untuk 2 kolom; belum ada kebutuhan PIC/tenggat |
| Status sirkulasi `investigating` | Menambah status yang tidak mengubah hak pinjam; membingungkan |
| Tidak menandai sama sekali | Kehilangan jejak eksemplar yang perlu dicari |

### 2.8 ADR-008 — Tooling Test Frontend Ditunda

**Status:** Deferred
**Tanggal:** 2026-11-15
**Konteks dokumen:** `05-IMPLEMENTATION-ROADMAP.md` §Testing

#### Context

`web-staff-vite/package.json` tidak punya script `test`. Tidak ada Vitest, Jest, atau testing-library.

Logika baru yang paling mudah salah ada di frontend:

- perhitungan kondisi dari kombinasi input (`ConditionForm`)
- pemetaan status → label/warna
- layout grid label (10 per halaman)
- debounce scanner

#### Decision

**Tidak** menambahkan tooling test frontend pada fase implementasi ini.

Mitigasi: UAT manual wajib untuk skenario yang menyentuh logika tersebut (UAT-01..UAT-12).

#### Consequences

**Positif:**

- Nol dependency baru.
- Tidak ada konfigurasi build tambahan.

**Negatif:**

- Regresi logika kondisi tidak terdeteksi otomatis.
- Perubahan layout label harus diverifikasi manual setiap kali.

#### Kapan ditinjau

| Pemicu |
|---|
| Ada bug regresi di `ConditionForm` lebih dari sekali |
| Tim frontend bertambah |
| Layout label berubah lebih dari 2× |
| Muncul kebutuhan CI |

Bila ditinjau: tambahkan `vitest` + `@vue/test-utils` + `happy-dom`, mulai dari test W-01..W-07 di `05-IMPLEMENTATION-ROADMAP.md` §Testing.

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tambah Vitest sekarang | Dependency + konfigurasi untuk 4 komponen; UAT manual cukup |
| Playwright/Cypress | Terlalu berat untuk fase ini |
| Test snapshot saja | Tidak menangkap kesalahan logika |

### 2.9 ADR-009 — Reservasi/Waitlist Tidak Masuk Fase Ini

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `01-PROJECT-AUDIT.md` BR-CIRC-09 + GAP-03

#### Context

Tidak ada tabel, model, endpoint, atau UI reservasi di kode aktual (diverifikasi: tidak ada `reservation*` di `app/`, `database/migrations/`, maupun `routes/api.php`).

Namun FAQ mobile (`HelpScreen.kt`) menyebut fitur reservasi.

Desain ini **memakai** istilah `reserved` sebagai status eksemplar sementara (24 jam) untuk mengunci eksemplar saat member mengajukan pinjam. Itu **bukan** fitur reservasi/waitlist.

#### Decision

| Yang diimplementasikan | Yang **tidak** |
|---|---|
| `reserved` sebagai status eksemplar sementara | Antrean tunggu per judul |
| `reserved_until` + auto-expire 24 jam | Notifikasi "buku tersedia" |
| `reserved_for_member_id` | Prioritas antrean |
| | Estimasi waktu tunggu |
| | Reservasi judul yang stoknya 0 |

#### Consequences

**Positif:**

- Scope terkendali.
- `reserved` menyelesaikan masalah nyata: dua member mengajukan judul yang sama, sisa 1 eksemplar.
- Tidak perlu skema antrean yang kompleks.

**Negatif:**

- FAQ mobile menjanjikan sesuatu yang tidak ada → **harus diperbaiki** (lihat `04-APPLICATION-UI-UX-DESIGN.md` §Layar Android).
- Member tidak bisa "menunggu" buku yang sedang dipinjam.

**Netral:**

- `BOOK_AVAILABLE` (`NotificationEventType`) tetap tidak terpicu.

#### Kapan ditinjau

Bila kebutuhan waitlist muncul, tambahkan tabel `reservations` (member_id, book_id, created_at, status, notified_at, expires_at) + command promosi antrean. Skema `book_copies` **tidak** perlu berubah.

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Implementasikan waitlist sekarang | Tidak diminta sebagai Must; menambah 1 tabel + 1 command + 2 endpoint |
| Pakai `reserved` untuk waitlist | Semantik berbeda: `reserved` mengunci eksemplar fisik, waitlist mengantre judul |
| Hapus istilah `reserved` | Diperlukan untuk mencegah reservasi ganda (E-28) |

### 2.10 ADR-010 — Payload QR Eksemplar: Kode Polos, Bukan JSON

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker

#### Context

QR lama memuat JSON: `{"type":"book","id":7,"isbn":"9789793062792","title":"Laskar Pelangi"}` — 62+ karakter. Pada stiker 80×50 mm dengan QR 30 mm, JSON membuat modul terlalu rapat.

QR eksemplar butuh format yang:

1. pendek,
2. bisa diketik manual,
3. bisa dibedakan dari QR member/buku.

#### Decision

QR eksemplar memuat **kode polos**:

```
PIP-EX-0007-0003
```

16 karakter. Tanpa JSON, tanpa URL, tanpa tipe eksplisit.

Resolver membedakan tipe berdasarkan pola regex, bukan field `type`.

#### Consequences

**Positif:**

- QR lebih jarang → modul lebih besar → terbaca kamera murah dan stiker lecet.
- Bisa diketik manual persis seperti yang tercetak.
- Bisa dibacakan lewat telepon.
- Format JSON tetap didukung sebagai alternatif bila suatu saat butuh tipe eksplisit.

**Negatif:**

- Tipe harus ditebak dari pola → risiko salah klasifikasi bila ada format kode lain di masa depan.
- Tidak ada versi skema di payload.
- Perubahan format kode = perubahan format QR (tapi `copy_code` imutabel, jadi aman).

**Netral:**

- QR lama tetap dikenali lewat resolver dual-format (C-05).

#### Aturan resolver

| Urutan | Cek | Hasil |
|---|---|---|
| 1 | JSON valid dengan `t`/`type` | tipe eksplisit |
| 2 | Cocok `^PIP-EX-\d{4}-\d{4}$` (setelah normalisasi) | `copy` |
| 3 | Cocok pola `member_id` / NIM | `member` |
| 4 | URL | ambil segmen terakhir, ulangi dari 2 |
| 5 | Tidak cocok | `unknown` + 404 |

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| JSON `{"t":"copy","c":"..."}` | 38 karakter → QR lebih padat, tidak bisa didikte |
| URL `https://host/c/PIP-EX-...` | Panjang, bergantung domain, tidak bisa dipakai offline |
| ULID di QR | 26 karakter, tanpa makna visual, sulit didikte |
| Prefix tipe seperti `C:PIP-EX-...` | Menambah 2 karakter tanpa manfaat (pola sudah unik) |

### 2.11 ADR-011 — Pengembalian Memakai `outcome`, Bukan `condition_in = 'lost'`

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** §3.2 (T-07/T-08), `03-DATABASE-BACKEND-DESIGN.md` §API pengembalian + §Integrasi denda

#### Context

Draf awal memakai `condition_in = 'lost'` untuk menandai buku yang tidak kembali. Ini mustahil: enum `borrowings.condition_in` hanya `excellent,good,fair,poor,damaged`, dan ADR-002 menetapkan `lost` sebagai status sirkulasi, bukan kondisi. Akibatnya jalur "hilang saat dipinjam" tidak bisa dieksekusi lewat API. Warisan sistem lama memperburuk: `borrowings.book_condition` **memang** punya nilai `lost` (`2026_02_23_000004_update_book_condition_enum.php`), sehingga klien lama mengirim `book_condition=lost`.

#### Decision

Payload pengembalian memakai field eksplisit `outcome`:

| `outcome` | `condition_in` | Efek |
|---|---|---|
| `returned` (default) | wajib, 5 nilai kondisi | kembali normal, denda kerusakan manual |
| `lost` | **harus null** | `book_copies.circulation_status = lost`, `fine_case` type `lost` otomatis |

Kompatibilitas lama: `book_condition=lost` dipetakan ke `outcome=lost`; `good|fair|poor|damaged` dipetakan ke `condition_in`.

Pemeriksaan kembali **tidak** memakai tabel baru. Datanya tinggal di `borrowings.condition_out`/`condition_in`, `book_copy_events.metadata.inspection` + `.photos[]`, dan `copy_maintenance` bila perlu perbaikan.

#### Consequences

**Positif:**

- Tiga dimensi tetap ortogonal; C-04 tidak terulang.
- Jalur kehilangan bisa dieksekusi dan diuji.
- Klien lama tetap jalan.

**Negatif:**

- Satu field baru di kontrak request; UI wajib menampilkan radio `outcome`.
- Pemetaan legacy harus diuji eksplisit (test I-26).

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tambah `lost` ke enum `condition_in` | Mengulang C-04; merusak ADR-002 |
| Tabel `return_inspections` | Satu pengembalian = satu pemeriksaan; tabel baru tanpa manfaat |
| Simpan checklist di kolom JSON `borrowings` | Menambah kolom untuk data yang sudah punya rumah di event metadata |

### 2.12 ADR-012 — Double-Loan Dicegah di Level DB

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `03-DATABASE-BACKEND-DESIGN.md` §Skema `borrowings` + §Konkurensi, `05-IMPLEMENTATION-ROADMAP.md` §Testing (I-11)

#### Context

Desain awal hanya mengandalkan `DB::transaction` + `lockForUpdate` pada `book_copies`. Itu benar **bila** setiap jalur tulis memakai service. Tidak ada jaminan di level storage: dua baris `borrowings` aktif untuk `book_copy_id` yang sama tetap bisa masuk lewat query manual, seeder, atau bug di jalur baru. MySQL tidak punya partial unique index.

#### Decision

Tambahkan generated column + unique index:

```sql
ALTER TABLE borrowings
    ADD COLUMN active_copy_id BIGINT UNSIGNED
        GENERATED ALWAYS AS (
            IF(status IN ('pending','active','overdue','waiting_return'), book_copy_id, NULL)
        ) STORED,
    ADD UNIQUE KEY uq_borrowings_active_copy (active_copy_id);
```

`pending` ikut karena BL-01 menyatakan `pending` mereservasi eksemplar. Status `returned`/`cancelled` menghasilkan `NULL`; MySQL mengizinkan banyak `NULL`, jadi riwayat tetap utuh.

#### Consequences

**Positif:**

- Invarian "satu eksemplar = maksimal satu pinjaman aktif" dijamin database.
- Row lock tetap dipakai untuk pesan error yang ramah; unique index adalah jaring terakhir.

**Negatif:**

- Satu kolom turunan tambahan; `INSERT`/`UPDATE` yang melanggar akan gagal dengan error 1062 dan harus dipetakan ke `409 COPY_ALREADY_ON_LOAN`.

#### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hanya row lock | Tidak melindungi jalur tulis di luar service |
| Trigger | Lebih sulit di-debug dan tidak terlihat di skema |
| Tabel `loan_items` dengan unique | Mengulang ADR-003 |

### 2.13 Ringkasan Dampak ADR

| ADR | Memengaruhi |
|---|---|
| 001 | `03-DATABASE-BACKEND-DESIGN.md` §Skema `book_copies`, `04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker, §3.1 dokumen ini |
| 002 | §3.1 dokumen ini, `03-DATABASE-BACKEND-DESIGN.md` §Skema `book_copies`, `04-APPLICATION-UI-UX-DESIGN.md` §Komponen UI |
| 003 | `03-DATABASE-BACKEND-DESIGN.md` §Skema `borrowings` + §API scan, §4.2 dokumen ini |
| 004 | `03-DATABASE-BACKEND-DESIGN.md` §Skema `books` + §Performa, `05-IMPLEMENTATION-ROADMAP.md` §Operasional |
| 005 | §3.5 dokumen ini, `05-IMPLEMENTATION-ROADMAP.md` §Operasional |
| 006 | `04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker + §Dashboard web |
| 007 | `03-DATABASE-BACKEND-DESIGN.md` §Skema `book_copies`, §4.8 dokumen ini |
| 008 | `05-IMPLEMENTATION-ROADMAP.md` §Testing |
| 009 | `01-PROJECT-AUDIT.md` BR-CIRC-09, `04-APPLICATION-UI-UX-DESIGN.md` §Layar Android |
| 010 | `04-APPLICATION-UI-UX-DESIGN.md` §QR & stiker + §Layar Android |
| 011 | §3.2 T-07 dokumen ini, `03-DATABASE-BACKEND-DESIGN.md` §API pengembalian, §7.2 dokumen ini |
| 012 | `03-DATABASE-BACKEND-DESIGN.md` §Skema `borrowings` + §Konkurensi, `05-IMPLEMENTATION-ROADMAP.md` §Testing (I-11) |

---

## 3. Model Domain Eksemplar

### 3.1 Tiga Dimensi Ortogonal

Kesalahan utama sistem lama: satu kolom (`borrowings.book_condition`) mencampur tiga hal berbeda (C-04). Desain baru memisahkannya secara eksplisit.

| Dimensi | Kolom | Nilai | Sifat |
|---|---|---|---|
| **Status sirkulasi** | `book_copies.circulation_status` | `pending_label, available, reserved, on_loan, maintenance, lost, retired` | Eksklusif — satu nilai saja |
| **Kondisi fisik** | `book_copies.condition` | `excellent, good, fair, poor, damaged` | Ortogonal — bisa `poor` sambil `on_loan` |
| **Status label** | `book_copies.label_status` | `pending, printed, applied, damaged` | Siklus sendiri |

Konsekuensi penting:

- Eksemplar bisa `on_loan` + `condition = poor`. Dua fakta berbeda, dua kolom berbeda.
- `lost` **bukan** kondisi fisik. Buku hilang bisa dalam kondisi apa pun (tidak diketahui).
- `overdue` **bukan** status eksemplar. Overdue adalah properti `borrowings`, dihitung dari `due_date` (BR-CIRC-05).

**Tabel nilai enum lengkap:**

| Kolom | Nilai | Arti | Catatan |
|---|---|---|---|
| `circulation_status` | `pending_label` | eksemplar terdaftar, stiker belum ditempel | tidak boleh masuk sirkulasi (LB-03) |
| | `available` | siap dipinjam | satu-satunya status yang dihitung `available_stock` |
| | `reserved` | dikunci untuk satu member sementara | `reserved_until`, `reserved_for_member_id` |
| | `on_loan` | sedang dipinjam | pemilik: `borrowings` aktif |
| | `maintenance` | sedang diperbaiki | wajib ada `copy_maintenance` terbuka |
| | `lost` | dinyatakan hilang | `lost_reported_at` |
| | `retired` | keluar dari koleksi | terminal, kode tidak dipakai ulang |
| `condition` | `excellent` | seperti baru | |
| | `good` | aus wajar | |
| | `fair` | lecet / coretan ringan | minimum untuk boleh `available` |
| | `poor` | sobek / halaman hilang sebagian | memaksa `maintenance` (CD-03/CD-06) |
| | `damaged` | tidak layak dipinjam | memaksa `maintenance` |
| `label_status` | `pending` | belum dicetak | |
| | `printed` | sudah dicetak, belum ditempel | |
| | `applied` | ditempel & diverifikasi | syarat `available` (T-02) |
| | `damaged` | stiker sobek/tidak terbaca | memicu task cetak ulang (LB-04) |
| `borrowings.outcome` | `returned` | kembali normal | `condition_in` wajib |
| | `lost` | tidak kembali | `condition_in` wajib `NULL` |

> **Catatan konsistensi:** ADR-002 menetapkan 7 nilai `circulation_status` (termasuk `pending_label`), dan state machine §3.2 memakai `pending_label`. Daftar 6 nilai tanpa `pending_label` adalah daftar parsial, bukan definisi berbeda. Nilai kanonik = 7.

### 3.2 State Machine — Status Sirkulasi

```mermaid
stateDiagram-v2
    [*] --> pending_label: registrasi eksemplar
    pending_label --> available: label ditempel (label_status=applied)
    pending_label --> maintenance: kondisi awal poor/damaged
    pending_label --> retired: batal sebelum dipakai

    available --> reserved: member mengajukan / staff pilih
    reserved --> available: reservasi kedaluwarsa (scheduler)
    reserved --> available: staff batalkan
    reserved --> on_loan: staff konfirmasi + scan fisik

    on_loan --> available: pengembalian, kondisi layak
    on_loan --> maintenance: pengembalian, perlu perbaikan
    on_loan --> lost: hilang saat dipinjam (denda replacement)

    available --> maintenance: kerusakan ditemukan (inspeksi/laporan)
    maintenance --> available: selesai diperbaiki (aksi eksplisit)
    maintenance --> retired: tidak dapat diperbaiki

    available --> lost: hilang di rak, setelah verifikasi admin
    lost --> available: ditemukan kembali
    lost --> maintenance: ditemukan dalam kondisi buruk
    lost --> retired: dinyatakan hilang permanen

    available --> retired: dikeluarkan dari koleksi
    maintenance --> retired: dikeluarkan dari koleksi

    retired --> [*]
```

#### 3.2.1 Aturan gerbang (guard) per transisi

| # | Dari → Ke | Guard | Aktor | Efek samping |
|---|---|---|---|---|
| T-01 | `[*]` → `pending_label` | `book_id` valid, `copy_code` unik | staff | event `created` |
| T-02 | `pending_label` → `available` | `label_status = applied` **dan** `condition ∈ (excellent, good, fair)` | staff | event `status_changed` |
| T-02b | `pending_label` → `maintenance` | `condition ∈ (poor, damaged)`; wajib buka `copy_maintenance` | staff | event `maintenance_opened` |
| T-03 | `pending_label` → `retired` | tidak ada `borrowing` | admin | event `retired` |
| T-04 | `available` → `reserved` | `reserved_until` diisi, `reserved_for_member_id` diisi | sistem (member request) / staff | event `reserved` |
| T-05 | `reserved` → `available` | `now() > reserved_until` **atau** pembatalan eksplisit | scheduler / staff | event `reservation_expired` / `reservation_cancelled` |
| T-06 | `reserved` → `on_loan` | scan fisik cocok **dan** `reserved_for_member_id` = peminjam | staff | event `checked_out` |
| T-07 | `on_loan` → `available` | `condition ∈ (excellent, good, fair)` **dan** payload pemeriksaan kembali lengkap (`inspection` + foto bila turun ≥ 2 tingkat) | staff | event `returned` + `condition_changed` |
| T-08 | `on_loan` → `maintenance` | `condition ∈ (poor, damaged)` atau staff pilih | staff | event `returned` + `maintenance_opened` |
| T-09 | `on_loan` → `lost` | lewat `POST /staff/scan/checkin` dengan `outcome = lost` + alasan; `condition_in` wajib NULL | staff | event `lost_reported`, buka `fine_case` type lost |
| T-10 | `available` → `maintenance` | alasan wajib | staff | event `maintenance_opened` |
| T-11 | `maintenance` → `available` | `copy_maintenance.status = completed` **dan** `condition ∈ (excellent, good, fair)` | staff | event `maintenance_closed` |
| T-12 | `maintenance` → `retired` | `copy_maintenance.status = unrepairable` | admin | event `retired` |
| T-13 | `available` → `lost` | **2 sesi inspeksi berturut** `not_found` + verifikasi admin | admin | event `lost_confirmed` |
| T-14 | `lost` → `available` | aksi "ditemukan", kondisi layak | admin | event `found` |
| T-15 | `lost` → `maintenance` | aksi "ditemukan", kondisi buruk | admin | event `found` + `maintenance_opened` |
| T-16 | `lost` → `retired` | keputusan admin | admin | event `retired` |
| T-17 | `any` → `retired` | `retired_reason` wajib | admin | event `retired` |

> **Catatan penting soal "inspeksi kembali" (T-07).** Pemeriksaan saat pengembalian adalah **payload pada `POST /staff/scan/checkin`**, bukan sesi `inspection_sessions`. Bukti persistensinya: `borrowings.condition_out` / `condition_in`, `book_copy_events.metadata.inspection` + `.photos[]`, dan `copy_maintenance` bila perlu perbaikan. Tidak ada tabel `return_inspections` — sengaja, karena satu pengembalian = satu pemeriksaan dan datanya sudah punya rumah. `inspection_sessions` hanya untuk stock opname. Lihat ADR-011.

#### 3.2.2 Transisi yang DILARANG

| Dari → Ke | Alasan |
|---|---|
| `on_loan` → `reserved` | Tidak boleh mengunci ulang eksemplar yang belum kembali |
| `retired` → apa pun | Terminal. Kode tidak pernah dipakai ulang (BR-COPY-08) |
| `lost` → `on_loan` | Harus lewat `available` dulu |
| `maintenance` → `on_loan` | Harus lewat `available` |
| `reserved` → `maintenance` | **Dilarang langsung.** Batalkan reservasi dulu (`reserved` → `available`, T-05), lalu `available` → `maintenance` (T-10). Satu transisi = satu guard, satu event. |
| `available` → `lost` tanpa verifikasi | Melanggar BR-INSP-03/04 |

### 3.3 State Machine — Kondisi Fisik

```mermaid
stateDiagram-v2
    [*] --> excellent: registrasi baru
    [*] --> good: registrasi hibah
    [*] --> poor: registrasi buku lama

    excellent --> good: aus wajar
    good --> fair: lecet / coretan ringan
    fair --> poor: sobek / halaman hilang sebagian
    poor --> damaged: tidak layak dipinjam
    damaged --> fair: setelah perbaikan
    fair --> good: setelah perbaikan ringan
    good --> excellent: [tidak lazim] penilaian ulang

    damaged --> [*]: retired
```

#### 3.3.1 Aturan

| # | Aturan | Alasan |
|---|---|---|
| CD-01 | Kondisi **hanya** berubah lewat aksi eksplisit dengan aktor + alasan | BR-AUDIT-01 |
| CD-02 | Penurunan kondisi ≥ 2 tingkat **wajib** foto bukti | Mencegah sengketa denda |
| CD-03 | `condition = damaged` memaksa `circulation_status = maintenance` | Fisik tidak layak edar |
| CD-06 | Eksemplar baru dengan kondisi `poor`/`damaged` **tidak** boleh langsung `available`; arahkan ke `maintenance` (T-02b) | Mencegah buku rusak masuk sirkulasi |
| CD-04 | `condition` tidak pernah diubah otomatis oleh scheduler | Hindari data fiktif |
| CD-05 | Kondisi saat keluar dicatat di `borrowings.condition_out`; saat kembali di `borrowings.condition_in` | Dasar penentuan denda kerusakan |

#### 3.3.2 Perbandingan kondisi saat pinjam vs kembali

```
condition_out = good, condition_in = good    → tidak ada denda
condition_out = good, condition_in = fair    → usul denda ringan (staff putuskan)
condition_out = good, condition_in = poor    → usul denda sedang (wajib foto)
condition_out = good, condition_in = damaged → usul denda berat + maintenance
condition_out = NULL (data lama)             → TIDAK ada usul otomatis (E-27 rule)
```

### 3.4 State Machine — Label

```mermaid
stateDiagram-v2
    [*] --> pending
    pending --> printed: batch cetak
    printed --> applied: stiker ditempel & diverifikasi
    printed --> damaged: rusak sebelum ditempel
    applied --> damaged: stiker sobek / tidak terbaca
    damaged --> printed: cetak ulang (kode SAMA)
    applied --> [*]: retired
```

| Aturan | Detail |
|---|---|
| LB-01 | `copy_code` **tidak berubah** saat cetak ulang (BR-LABEL-02, E-24) |
| LB-02 | Setiap cetak ulang mencatat event `label_reprinted` (jumlah, aktor, alasan) |
| LB-03 | Eksemplar tidak boleh `available` bila `label_status ≠ applied` (E-11) |
| LB-04 | `label_status = damaged` memicu task "cetak ulang label" untuk admin |

### 3.5 Siklus Hidup Peminjaman (target)

```mermaid
stateDiagram-v2
    [*] --> pending: member ajukan / staff buat
    pending --> active: staff konfirmasi (scan eksemplar)
    pending --> cancelled: member batal / reservasi kedaluwarsa
    active --> waiting_return: member ajukan kembali
    active --> returned: staff proses kembali langsung
    waiting_return --> returned: staff proses kembali
    active --> overdue: due_date lewat (derived)
    waiting_return --> overdue: due_date lewat (derived)
    overdue --> returned: staff proses kembali
    active --> lost: dilaporkan hilang
    overdue --> lost: dilaporkan hilang
```

| Aturan | Detail |
|---|---|
| BL-01 | `pending` mengunci eksemplar sebagai `reserved` |
| BL-02 | `cancelled` melepas eksemplar ke `available` |
| BL-03 | `overdue` **diturunkan** dari `due_date`, bukan disimpan permanen (BR-CIRC-05) |
| BL-04 | `returned` wajib punya `return_date` **dan** `condition_in` |
| BL-05 | `lost` wajib punya `fine_case` type `lost` |

> Catatan implementasi: sistem lama menyimpan `overdue` sebagai nilai enum `status`. Desain target tetap menyimpan nilai itu untuk kompatibilitas, tetapi **sumber kebenaran** adalah perbandingan `due_date`. Lihat ADR-005.

### 3.6 Kapan Nilai Dihitung vs Disimpan

| Nilai | Disimpan? | Sumber |
|---|---|---|
| `circulation_status` | **Ya** | `book_copies` |
| `condition` | **Ya** | `book_copies` |
| `label_status` | **Ya** | `book_copies` |
| `overdue` | Tidak (turunan) | `borrowings.due_date < today` |
| `available_stock` | Accessor (turunan) | `COUNT(book_copies WHERE circulation_status='available')` |
| `borrowed_count` | Accessor (turunan) | `COUNT(book_copies WHERE circulation_status IN ('on_loan','reserved'))` |

> Yang benar-benar disimpan sebagai kolom hanya `books.stock`. `available_stock` dan `borrowed_count` adalah accessor yang menghitung `book_copies`; jangan menurunkannya dari `stock - borrowed_count` karena `stock` mencakup eksemplar `maintenance`/`lost`/`pending_label`. Lihat `03-DATABASE-BACKEND-DESIGN.md` §Skema `books` + §Performa.

### 3.7 Tabel Event `book_copy_events` + Timeline

`book_copy_events` adalah append-only. Tidak ada `UPDATE`/`DELETE`.

| `event_type` | Kapan | `from_status` → `to_status` |
|---|---|---|
| `created` | registrasi | `NULL` → `pending_label` |
| `label_printed` | batch cetak | — |
| `label_applied` | stiker ditempel | — |
| `label_reprinted` | cetak ulang | — |
| `status_changed` | transisi status tanpa event khusus | mis. `pending_label` → `available` |
| `reserved` | reservasi | `available` → `reserved` |
| `reservation_expired` | scheduler | `reserved` → `available` |
| `reservation_cancelled` | staff | `reserved` → `available` |
| `checked_out` | konfirmasi pinjam | `reserved` → `on_loan` |
| `returned` | pengembalian | `on_loan` → `available` |
| `condition_changed` | ubah kondisi | — |
| `location_changed` | pindah rak | — |
| `maintenance_opened` | mulai perbaikan | → `maintenance` |
| `maintenance_closed` | selesai perbaikan | `maintenance` → `available` |
| `lost_reported` | lapor hilang | → `lost` |
| `lost_confirmed` | verifikasi admin | `available` → `lost` |
| `found` | ditemukan | `lost` → `available` |
| `retired` | keluar koleksi | `*` → `retired` |
| `qr_unreadable` | QR tidak terbaca | — (tidak ubah status) |
| `manual_identification` | input kode manual | — |
| `label_mismatch` | QR tertukar | — |

Kolom wajib: `book_copy_id`, `event_type`, `from_status`, `to_status`, `from_condition`, `to_condition`, `actor_id`, `reason`, `metadata` (JSON), `created_at`.

**Contoh timeline satu eksemplar (pengadaan → retire):**

```
Hari 0    Registrasi       copy_code=PIP-EX-0001-0001, condition=excellent,
                           circulation=available, label=pending
Hari 0    Cetak label      label=printed
Hari 1    Tempel label     label=applied → circulation=available (final)
Hari 30   Dipinjam         circulation=on_loan, borrowing=active
Hari 37   Kembali          condition_in=fair, circulation=available
Hari 120  Inspeksi         ditemukan, condition=fair, lokasi=A-01-03
Hari 200  Dipinjam lagi    circulation=on_loan
Hari 207  Kembali rusak    condition_in=poor, circulation=maintenance
Hari 210  Perbaikan        copy_maintenance status=completed, condition=fair
Hari 210  Kembali edar     circulation=available (aksi eksplisit)
Hari 500  Inspeksi gagal 2× → investigasi → hilang
Hari 515  Verifikasi admin circulation=lost, lost_reported_at
Hari 700  Ditemukan        circulation=available
Hari 900  Retire           circulation=retired, retired_reason="rusak berat"
```

Setiap baris di atas menghasilkan **satu baris `book_copy_events`**. Tidak ada perubahan status tanpa event.

**Titik konsistensi yang wajib diuji:**

| # | Skenario | Harapan |
|---|---|---|
| 1 | Dua request `reserved` pada eksemplar terakhir | Satu sukses, satu 409 |
| 2 | `on_loan` → `retired` langsung | Ditolak |
| 3 | Retire lalu scan ulang | Ditolak, pesan jelas (E-22) |
| 4 | Label `pending` lalu `available` | Ditolak (LB-03) |
| 5 | Inspeksi 1× `not_found` | Status **tidak** berubah |
| 6 | `lost` → `on_loan` | Ditolak |
| 7 | Rollback transaksi multi-item | Tidak ada eksemplar berubah |
| 8 | Scheduler kedaluwarsa reservasi bersamaan dengan konfirmasi | Satu menang, satu 409 |
| 9 | Dua `INSERT borrowings` aktif untuk satu eksemplar | Unique `active_copy_id` menolak (1062) |
| 10 | `book_condition=lost` (legacy) saat return | `outcome=lost`, `condition_in` NULL |
| 11 | `POST /labels/reprint` pada eksemplar `applied` | `label_status` tetap `applied` |
| 12 | Eksemplar `poor` saat registrasi | Tidak bisa `available` tanpa perbaikan |

---

## 4. Alur Bisnis Nyata

Semua alur di bawah memperhitungkan kondisi tidak normal, bukan hanya happy path.

### 4.1 Workflow: Peminjaman (Member Mengajukan via Mobile)

```
[Member] buka detail judul
   -> melihat "3 dari 5 eksemplar tersedia"
   -> tekan "Pinjam"
   -> POST /api/mobile/borrowings/request {book_id}
        validasi: akun aktif, tidak ada tunggakan, kuota, tidak dobel judul, ada eksemplar available
        aksi    : pilih 1 eksemplar available (deterministik: urut copy_code)
                  status eksemplar -> reserved
                  buat borrowing status=pending + book_copy_id
   -> notifikasi "Peminjaman sedang diproses"

[Staff] buka Confirmations > Peminjaman
   -> melihat antrean pending (member, judul, copy_code yang direservasi)
   -> scan QR kartu member / cari nama
   -> scan QR eksemplar fisik
        validasi: copy_code == book_copy_id yang direservasi
                  status eksemplar == reserved
        aksi    : status eksemplar -> on_loan
                  borrowing -> active, borrow_date=hari ini, due_date=+durasi
   -> serahkan buku
   -> notifikasi "Peminjaman disetujui, jatuh tempo ..."
```

**Titik rawan:**

| Titik | Risiko | Mitigasi |
|---|---|---|
| Dua member mengajukan judul yang sama, sisa 1 eksemplar | Reservasi ganda | Reservasi memakai `lockForUpdate` pada baris `book_copies`; bila gagal → 409 |
| Member tidak datang | Eksemplar terkunci `reserved` selamanya | Reservasi kedaluwarsa otomatis (`reserved_until`, default +24 jam) via command harian |
| Staff scan eksemplar berbeda dari yang direservasi | Fisik tidak sesuai sistem | Tolak, tampilkan pilihan: "ganti eksemplar" (butuh alasan) |
| Staff salah pilih member | Buku tercatat ke orang lain | Konfirmasi ganda: tampilkan nama + foto + member_id sebelum commit |

### 4.2 Workflow: Peminjaman Langsung di Meja (Walk-in)

```
[Staff] Scan Center > mode "Peminjaman"
   1. Scan QR kartu member  -> tampil profil + kuota + tunggakan
   2. Scan QR eksemplar #1  -> masuk keranjang
   3. Scan QR eksemplar #2  -> masuk keranjang (opsional)
   4. Tekan "Proses Peminjaman"
        satu DB transaction:
          untuk setiap eksemplar: validasi + status -> on_loan
          buat N baris borrowings dengan loan_batch_id sama
        rollback seluruhnya bila satu gagal
   5. Cetak/lihat bukti
```

Aturan: **semua atau tidak sama sekali**. Tidak boleh 2 dari 3 buku tersimpan lalu gagal.

### 4.3 Workflow: Pengembalian

Pengembalian **wajib** pemeriksaan kondisi. Dua tingkat.

#### 4.3.1 Pemeriksaan Standar (default, < 30 detik)

Dilakukan bila tidak ada indikasi masalah.

| Item | Input | Nilai |
|---|---|---|
| Sampul | radio | baik / lecet / sobek / hilang |
| Halaman | radio | lengkap / ada coretan / ada sobek / ada halaman hilang |
| Kelengkapan | checkbox | lampiran/CD/peta ada |
| Bau/kelembapan | checkbox | normal / apek |
| Hasil | otomatis | `excellent` / `good` / `fair` |

#### 4.3.2 Pemeriksaan Mendalam (eskalasi)

Dipicu bila:

- hasil standar = `poor` atau ada item "hilang"/"sobek",
- kondisi tercatat saat pinjam berbeda tingkat ≥ 2,
- member melaporkan kerusakan,
- eksemplar pernah maintenance dalam 90 hari terakhir.

Wajib: foto minimal 2 (keseluruhan + titik kerusakan), kategori kerusakan, deskripsi, estimasi biaya.

#### 4.3.3 Alur

```
[Staff] Scan Center > mode "Pengembalian"
   scan QR eksemplar
     -> cari borrowing aktif untuk copy_code ini
     -> jika tidak ada: "Eksemplar ini tidak sedang dipinjam"
   tampilkan: member, judul, jatuh tempo, hari terlambat, kondisi saat pinjam (foto/record)
   pilih hasil: "Kembali" (default) atau "Hilang"
   bila "Kembali": isi form pemeriksaan kondisi
   bila "Hilang": form kondisi dinonaktifkan, tampil nominal denda penggantian
   sistem hitung: denda keterlambatan (otomatis) + usulan denda kerusakan (perlu konfirmasi)
   staff konfirmasi
   DB transaction:
      borrowing -> returned, return_date
      eksemplar -> available | maintenance (bila "Kembali") atau lost (bila "Hilang")
      catat book_copy_events (return + condition_change; metadata.inspection + photos)
      bila denda: buat fine_case (existing service)
   notifikasi member
```

> "Hilang" bukan nilai kondisi. Payload memakai `outcome: "lost"` dengan `condition_in = null` (ADR-011).

#### 4.3.4 Membedakan kerusakan lama vs baru

Kunci: **kondisi tercatat saat peminjaman diserahkan**.

1. Saat checkout, staff mencatat `condition_out` (default = kondisi eksemplar saat itu).
2. Saat return, `condition_in` dibandingkan.
3. Bila `condition_in` lebih buruk dari `condition_out` **dan** ada bukti foto → usulan denda kerusakan.
4. Bila tidak ada `condition_out` (data lama) → **tidak** boleh menagih denda kerusakan otomatis. Harus keputusan staff dengan catatan alasan.

> Ini menjawab requirement "Jangan otomatis mengenakan denda kerusakan hanya berdasarkan perubahan kondisi".

### 4.4 Workflow: Perpanjangan

```
[Member] History > "Perpanjang"
   syarat: status active, tidak overdue, belum ada request pending, approved < max_extensions
   -> POST /api/mobile/borrowings/{id}/extend {reason}
   -> ExtensionRequest status=pending

[Staff] Confirmations > Perpanjangan
   approve  -> borrowing.due_date = new_due_date, request.status=approved
   reject   -> request.status=rejected + alasan wajib
```

Aturan tambahan yang **belum ada** di kode dan harus ditambahkan:

| Aturan | Alasan |
|---|---|
| Tolak perpanjangan bila ada member lain di waitlist judul yang sama | Keadilan antrean — **hanya relevan bila reservasi diimplementasikan (GAP-03)** |
| Tolak bila eksemplar sedang ditandai `damaged` oleh inspeksi | Fisik tidak layak diperpanjang |
| Simpan histori perubahan `due_date` | Saat ini hanya tersimpan di `extension_requests.new_due_date`; borrowing tidak punya histori |

### 4.5 Workflow: Pembayaran Denda

Denda **tidak** dibuat modul baru. Alur memakai `FineManagementService` + `FineTransaction` + gateway `XenditService` yang sudah ada (§7.1).

```
[Staff] checkin / konfirmasi return
   -> fine_case dibuat (origin='automatic' untuk keterlambatan/kehilangan,
      origin manual untuk kerusakan via createManualFine())
   -> fine_charges: late | damage | lost
   -> syncMemberOutstandingFines() -> members.is_blocked_by_fine = true

[Member] buka menu Denda
   -> melihat fine_case + outstanding
   -> tekan "Bayar"
   -> POST pembayaran -> fine_transaction status=pending
   -> member TETAP diblokir selama pending (is_blocked_by_fine)

[Gateway] webhook Xendit
   -> PaymentWebhookController::xendit
   -> fine_transaction status=paid
   -> fine_case.recalculateAmounts()
   -> syncMemberOutstandingFines()
   -> is_blocked_by_fine = false bila outstanding = 0

[Member] harus refresh manual
   -> mobile belum punya polling status pembayaran  [GAP]
```

| Aturan | Detail |
|---|---|
| P-1 | Rumus denda existing **tidak diubah** (RULE-03, §7.1) |
| P-2 | Denda kerusakan **hanya** manual (`createManualFine()`), tidak pernah auto-hitung (BR-CIRC-07) |
| P-3 | Denda kehilangan **otomatis** saat `outcome=lost` (`buildLostCharge()`) |
| P-4 | `fine_cases.book_copy_id` ditambahkan (nullable, FK `SET NULL`) |
| P-5 | Member diblokir selama `pending`, bukan hanya setelah `paid` |

> **[GAP]** Mobile tidak punya polling status pembayaran; member harus refresh manual (E-16). Perbaikan: polling atau push notification — perlu keputusan di `05-IMPLEMENTATION-ROADMAP.md` §Fase implementasi.

### 4.6 Workflow: Inspeksi Rutin (Stock Opname)

```
[Admin] buat sesi inspeksi
   nama, jadwal (tanggal), cakupan (semua / kategori / lokasi rak), assign ke staff
   -> inspection_sessions status=scheduled

[Staff] buka sesi -> status in_progress
   daftar target = eksemplar yang seharusnya ada di cakupan
   scan QR satu per satu
      ditemukan  -> copy_inspections result=found, kondisi dicatat
      tidak ada  -> tidak diubah otomatis; staff tandai "tidak ditemukan di rak"
   sistem memisahkan otomatis:
      - sedang dipinjam (on_loan)      -> "Tidak di rak (dipinjam)" — BUKAN hilang
      - reserved                        -> "Tidak di rak (direservasi)"
      - maintenance                     -> "Tidak di rak (perawatan)"
      - available tapi tidak discan     -> "Belum diperiksa"
   staff menyelesaikan sesi
   sistem menghasilkan laporan + daftar tindak lanjut
```

**Aturan keras:** eksemplar `on_loan` yang tidak ditemukan di rak **tidak boleh** diubah menjadi `lost`. Hanya bisa `lost` setelah proses verifikasi terpisah (E-08).

### 4.7 Workflow: Maintenance (Kerusakan/Perbaikan)

```
[Staff] temukan kerusakan (saat return / inspeksi / laporan member)
   -> buat copy_maintenance
        severity: minor | moderate | severe
        status: reported
   -> eksemplar status -> maintenance
   -> penentuan tindakan: repair_internal | repair_external | replace | retire
   -> biaya, PIC, estimasi selesai
   -> selesai: status completed, foto sesudah, eksemplar -> available (aksi eksplisit)
   -> gagal: status unrepairable -> eksemplar -> retired atau lost
```

### 4.8 Workflow: Kehilangan

Dua jalur berbeda, jangan dicampur.

#### 4.8.1 Hilang saat dipinjam

```
Member lapor / staff temukan saat return
  -> staff pilih outcome = "Hilang" pada layar pengembalian
  -> borrowing -> returned (condition_in = NULL)
  -> eksemplar -> lost
  -> fine_case type=lost (replacement_price)
  -> member diblokir sampai lunas
```

#### 4.8.2 Hilang di rak (tidak ditemukan saat inspeksi)

```
Inspeksi: not_found (2 sesi berturut-turut)
  -> sistem membuat "copy_investigation" (tugas verifikasi), BUKAN status lost
  -> staff cek: salah rak? sedang dipinjam? di meja? di lemari?
  -> jika terkonfirmasi hilang -> aksi admin: mark lost + alasan + tanggal
  -> jika ditemukan -> clear flag, catat event
```

> Implementasi `copy_investigation` = flag `needs_investigation` + `investigation_opened_at` pada `book_copies`, bukan tabel terpisah (ADR-007).

---

## 5. Edge Cases (E-01..E-28)

Format: **Kondisi awal → Pemicu → Validasi → Tindakan sistem → Tindakan manusia → Perubahan data → Notifikasi → Audit**

### E-01 QR rusak / tidak terbaca

- **Awal:** eksemplar `available`, stiker sobek.
- **Pemicu:** scan gagal berulang.
- **Validasi:** staff memilih "input kode manual".
- **Sistem:** lookup `copy_code` (normalisasi: uppercase, buang spasi/dash, `O→0`, `I/L→1`).
- **Manusia:** verifikasi visual judul cocok.
- **Data:** tidak berubah; catat event `qr_unreadable` dengan alasan.
- **Notifikasi:** task ke admin "cetak ulang label".
- **Audit:** `book_copy_events` + `audit_logs`.

### E-02 QR hilang total (stiker lepas)

- **Awal:** eksemplar tanpa identitas terbaca.
- **Pemicu:** lookup `copy_code` gagal.
- **Validasi:** staff cari via judul + daftar eksemplar, pilih manual.
- **Sistem:** wajib menampilkan peringatan "identifikasi manual, pastikan fisik cocok".
- **Manusia:** verifikasi fisik (judul, edisi, tanda khusus).
- **Data:** tidak berubah; event `manual_identification`.
- **Notifikasi:** task ke admin "cetak ulang label".
- **Audit:** `book_copy_events` + `audit_logs`.

### E-03 QR tertukar antar eksemplar

- **Awal:** dua eksemplar kondisi berbeda.
- **Pemicu:** staff menyadari setelah scan.
- **Validasi:** sistem menolak transisi bila `copy_code` menunjuk eksemplar berstatus tidak sesuai.
- **Sistem:** tampilkan identitas eksemplar hasil scan untuk konfirmasi.
- **Manusia:** hentikan transaksi, laporkan.
- **Data:** **tidak ada perubahan otomatis**; dibuat tiket `label_mismatch`; admin melakukan "rebind label" (cetak ulang + catat).
- **Notifikasi:** task ke admin.
- **Audit:** wajib, karena integritas identitas dipertanyakan.

### E-04 Eksemplar sudah dipinjam, dipinjam lagi

- **Awal:** eksemplar `on_loan`.
- **Pemicu:** staff/member mencoba checkout.
- **Validasi:** `circulation_status != on_loan` (dengan row lock).
- **Sistem:** 409 `COPY_NOT_AVAILABLE`, sertakan peminjam saat ini **hanya untuk staff**.
- **Manusia:** pilih eksemplar lain.
- **Data:** tidak berubah.
- **Notifikasi:** tidak ada.
- **Audit:** percobaan gagal dicatat sebagai `rejected_conflict`.

### E-05 Eksemplar sedang `reserved`

- **Awal:** `reserved` untuk member A.
- **Pemicu:** member B / staff mencoba meminjam.
- **Validasi:** hanya bisa dipinjam oleh member yang memegang reservasi (`reserved_for_member_id`).
- **Sistem:** tolak 409; bila staff memaksa butuh `override_reason` + role admin.
- **Manusia:** admin memberi override dengan alasan.
- **Data:** bila override: `reserved_for_member_id` diganti + event.
- **Notifikasi:** member A (opsional, internal).
- **Audit:** `audit_logs` wajib untuk override.

### E-06 Buku rusak saat pengembalian

- **Awal:** `condition_out = good`, hasil inspeksi `poor`.
- **Pemicu:** checkin dengan kondisi turun.
- **Validasi:** foto wajib bila turun ≥ 2 tingkat (CD-02).
- **Sistem:** usul denda kerusakan (tidak auto-commit).
- **Manusia:** konfirmasi nominal.
- **Data:** `condition = poor`, `circulation_status = maintenance`, `fine_case` (damage).
- **Notifikasi:** member (denda + alasan), staff (tugas perawatan).
- **Audit:** `book_copy_events` (`returned` + `condition_changed`) + `audit_logs`.

### E-07 Buku hilang saat dipinjam

- **Awal:** `on_loan`, member melaporkan hilang.
- **Pemicu:** checkin `outcome=lost`.
- **Validasi:** `condition_in` wajib `NULL`.
- **Sistem:** hitung `buildLostCharge()` otomatis.
- **Manusia:** staff konfirmasi.
- **Data:** `borrowing.status=returned`, `outcome=lost`, `condition_in=NULL`, eksemplar `lost`, denda replacement. Stok tersedia turun **karena eksemplar keluar dari hitungan**, bukan karena `decrement`.
- **Notifikasi:** member (denda).
- **Audit:** `book_copy_events` (`lost_reported`) + `audit_logs`.

### E-08 Buku hilang di rak

- **Awal:** `available`, tidak ditemukan saat inspeksi.
- **Pemicu:** `not_found` pada sesi inspeksi.
- **Validasi:** butuh 2 sesi berturut-turut + verifikasi admin.
- **Sistem:** set `needs_investigation`; **tidak** ubah status pada inspeksi pertama.
- **Manusia:** staff mencari; admin memutuskan.
- **Data:** setelah 2 sesi + verifikasi admin: `circulation_status = lost`, `lost_reported_at`, alasan.
- **Notifikasi:** admin (`COPY_LOST_CONFIRMED`).
- **Audit:** `book_copy_events` (`lost_confirmed`) + `audit_logs`.

### E-09 Buku ditemukan kembali

- **Awal:** `lost`.
- **Pemicu:** eksemplar ditemukan.
- **Validasi:** aksi admin.
- **Sistem:** transisi `found`.
- **Manusia:** admin verifikasi kondisi.
- **Data:** `available` (atau `maintenance` bila kondisi buruk); event `found`; denda kehilangan yang sudah dibayar **tidak** otomatis direfund (keputusan manual).
- **Notifikasi:** member terkait (opsional).
- **Audit:** `book_copy_events` + `audit_logs`.

### E-10 Buku tanpa ISBN

- **Awal:** judul tidak punya ISBN.
- **Pemicu:** registrasi buku.
- **Validasi:** `isbn` nullable (setelah migrasi). Duplikat ISBN diizinkan (multi-edisi).
- **Sistem:** terima tanpa ISBN.
- **Manusia:** isi `internal_ref` bila perlu.
- **Data:** `isbn = NULL`, `internal_ref` opsional.
- **Notifikasi:** tidak ada.
- **Audit:** `audit_logs` bila `isbn` diubah.

### E-11 Buku baru belum punya QR

- **Awal:** `book_copies` dibuat via bulk generate, `label_status = pending`.
- **Pemicu:** staff mencoba menjadikan `available`.
- **Validasi:** LB-03 — `label_status` harus `applied`.
- **Sistem:** tolak dengan `COPY_LABEL_NOT_APPLIED`.
- **Manusia:** cetak & tempel label.
- **Data:** `label_status = printed → applied`, lalu `circulation_status = available`.
- **Notifikasi:** tidak ada.
- **Audit:** `label_printed`, `label_applied`.

### E-12 Staff salah scan (buku lain)

- **Awal:** target eksemplar A, ter-scan eksemplar B.
- **Pemicu:** kesalahan operator.
- **Validasi:** tampilkan judul + copy_code + konfirmasi; jika tidak sesuai target → tombol "Batal scan".
- **Sistem:** tidak melakukan transisi.
- **Manusia:** batalkan scan.
- **Data:** `scan_attempts` tidak disimpan sebagai event (noise), kecuali jika menyebabkan transisi.
- **Notifikasi:** tidak ada.
- **Audit:** tidak ada (kecuali menimbulkan transisi).

### E-13 Staff salah pilih member

- **Awal:** transaksi belum commit.
- **Pemicu:** salah pilih member.
- **Validasi:** langkah konfirmasi wajib menampilkan nama + member_id + foto.
- **Sistem:** blok commit sampai konfirmasi.
- **Manusia:** koreksi sebelum commit.
- **Data:** bila sudah commit: hanya bisa dibatalkan lewat koreksi transaksi oleh admin (audit wajib), bukan delete.
- **Notifikasi:** member terkait.
- **Audit:** `audit_logs` wajib.

### E-14 Dua staff scan eksemplar sama bersamaan

- **Awal:** eksemplar `available`.
- **Pemicu:** dua checkout paralel.
- **Validasi:** `SELECT ... FOR UPDATE` pada `book_copies` + cek status.
- **Sistem:** satu berhasil, satu dapat 409.
- **Manusia:** yang kalah refresh data.
- **Data:** hanya satu transisi.
- **Notifikasi:** tidak ada.
- **Audit:** kedua percobaan dicatat (yang gagal sebagai `rejected_conflict`).

### E-15 Internet terputus saat scan

- **Awal:** koneksi hilang saat scan.
- **Pemicu:** jaringan putus.
- **Validasi:** tidak ada transisi tanpa respons server.
- **Sistem:** mobile — scanner tetap jalan (ML Kit on-device), lookup gagal → state `Offline`. Dashboard — antrean scan lokal (in-memory), kirim ulang saat pulih; **jangan** auto-retry transisi tanpa idempotency key.
- **Manusia:** tunggu pulih, kirim ulang.
- **Data:** tidak ada partial write karena semua transisi server-side atomic.
- **Notifikasi:** indikator `Offline` di UI.
- **Audit:** hanya transisi yang berhasil.

### E-16 Pembayaran denda pending

- **Awal:** `fine_transaction.status = pending`.
- **Pemicu:** member mencoba meminjam lagi.
- **Validasi:** member tetap diblokir dari peminjaman (`is_blocked_by_fine`).
- **Sistem:** webhook Xendit memperbarui status (`PaymentWebhookController::xendit`).
- **Manusia:** member menyelesaikan pembayaran, refresh manual.
- **Data:** `fine_case.recalculateAmounts()`.
- **Notifikasi:** tidak ada push status pembayaran.
- **Audit:** `audit_logs` untuk perubahan status pembayaran.
- **Catatan:** mobile tidak punya polling status → member harus refresh manual. **GAP.**

### E-17 Transaksi gagal di tengah (multi-item)

- **Awal:** checkout 3 eksemplar, item ke-2 gagal.
- **Pemicu:** validasi gagal di tengah batch.
- **Validasi:** seluruh operasi dalam satu `DB::transaction`.
- **Sistem:** rollback total, tidak ada eksemplar yang berubah; 409 `BATCH_PARTIAL_FAILURE` dengan nama eksemplar gagal.
- **Manusia:** perbaiki penyebab, ulangi.
- **Data:** tidak ada baris tersimpan.
- **Notifikasi:** tidak ada.
- **Audit:** percobaan gagal dicatat.

### E-18 Eksemplar dihapus

- **Awal:** admin menekan hapus.
- **Pemicu:** permintaan delete.
- **Validasi:** `book_copies` **tidak boleh** hard delete bila punya histori.
- **Sistem:** tolak dengan `COPY_HAS_HISTORY`; tawarkan retire.
- **Manusia:** admin memilih retire.
- **Data:** `retired` + `retired_at`, `retired_reason`. Hard delete hanya bila 0 borrowing, ≤ 1 event (`created`), dan dibuat < 24 jam lalu (`03-DATABASE-BACKEND-DESIGN.md` §Aturan hapus).
- **Notifikasi:** tidak ada.
- **Audit:** `audit_logs` wajib.

### E-19 Buku dipindahkan rak

- **Awal:** `location_id` lama.
- **Pemicu:** staff memindahkan fisik.
- **Validasi:** `location_id` exists + `is_active = true`; alasan wajib.
- **Sistem:** update lokasi.
- **Manusia:** staff input lokasi baru.
- **Data:** event `location_changed`; histori lokasi lengkap (`from`/`to`).
- **Notifikasi:** tidak ada.
- **Audit:** `book_copy_events`.

### E-20 Inspeksi belum selesai saat sesi ditutup

- **Awal:** sesi `in_progress`, sebagian eksemplar belum discan.
- **Pemicu:** staff menutup sesi.
- **Validasi:** tidak boleh menghasilkan status `lost`.
- **Sistem:** status sesi `completed_with_gaps`, daftar `not_inspected` disimpan.
- **Manusia:** jadwalkan sesi lanjutan.
- **Data:** `inspection_sessions.status = completed_with_gaps`.
- **Notifikasi:** admin (laporan gap).
- **Audit:** `audit_logs` (`inspection.completed`).

### E-21 Member mengembalikan buku orang lain

- **Awal:** buku milik member A diserahkan member B.
- **Pemicu:** checkin oleh pihak lain.
- **Validasi:** `borrowing.member_id` harus cocok dengan member yang menyerahkan, atau staff override dengan alasan.
- **Sistem:** tolak tanpa override.
- **Manusia:** staff override + alasan.
- **Data:** event mencatat siapa yang menyerahkan.
- **Notifikasi:** member A (opsional).
- **Audit:** `book_copy_events` + `audit_logs` bila override.

### E-22 Eksemplar `retired` di-scan

- **Awal:** `retired`.
- **Pemicu:** scan QR lama.
- **Validasi:** `retired` terminal.
- **Sistem:** tampilkan "Eksemplar sudah dikeluarkan dari koleksi" + tanggal + alasan; tidak ada transisi.
- **Manusia:** tidak ada aksi.
- **Data:** tidak berubah.
- **Notifikasi:** tidak ada.
- **Audit:** percobaan dicatat.

### E-23 Kode eksemplar duplikat (tabrakan generator)

- **Awal:** generator menghasilkan `copy_code` yang sudah ada.
- **Pemicu:** tabrakan acak.
- **Validasi:** unique index pada `copy_code`.
- **Sistem:** retry generate maksimum 5×; bila tetap gagal → 500 dengan log.
- **Manusia:** laporkan ke admin bila berulang.
- **Data:** tidak ada baris tersimpan.
- **Notifikasi:** alert (error 500).
- **Audit:** log error.

### E-24 Stiker dicetak dua kali (reprint)

- **Awal:** `label_status = applied`.
- **Pemicu:** stiker lama rusak / kebutuhan salinan.
- **Validasi:** `copy_code` sama; tidak membuat kode baru.
- **Sistem:** naikkan `print_count`.
- **Manusia:** staff mencetak.
- **Data:** event `label_reprinted` dengan jumlah & aktor.
- **Notifikasi:** `audit_logs` bila cetak ulang > 3×.
- **Audit:** `book_copy_events` (+ `audit_logs` bila > 3×).

### E-25 Member dengan tunggakan mencoba pinjam via scan

- **Awal:** `members.is_blocked_by_fine = true`.
- **Pemicu:** checkout.
- **Validasi:** `hasOutstandingFines` → 403 dengan pesan nominal.
- **Sistem:** tolak sebelum menyentuh eksemplar.
- **Manusia:** member menyelesaikan denda.
- **Data:** tidak berubah.
- **Notifikasi:** member (pesan tunggakan).
- **Audit:** tidak ada.

### E-26 Buku rusak berat sejak awal (hibah)

- **Awal:** registrasi eksemplar baru dengan kondisi `poor` atau `damaged`.
- **Pemicu:** registrasi koleksi hibah.
- **Validasi:** CD-06 — tidak boleh langsung `available`.
- **Sistem:** arahkan ke `maintenance` (T-02b).
- **Manusia:** buat `copy_maintenance`, perbaiki.
- **Data:** eksemplar masuk `maintenance` lebih dulu. Setelah diperbaiki dan kondisi minimal `fair`, baru boleh `available` (T-11).
- **Notifikasi:** staff (tugas perawatan).
- **Audit:** `maintenance_opened`, lalu `maintenance_closed`.

### E-27 Perpanjangan disetujui saat buku sudah dikembalikan

- **Awal:** `extension_request.status = pending`, buku sudah `returned`.
- **Pemicu:** staff approve terlambat.
- **Validasi:** `extension_request.status = pending` **dan** `borrowing.status = active`.
- **Sistem:** 409, minta refresh.
- **Manusia:** staff refresh, tolak request.
- **Data:** tidak berubah.
- **Notifikasi:** member (penolakan, bila diputuskan).
- **Audit:** percobaan approve dicatat.

### E-28 Dua transaksi menyentuh judul yang sama, sisa 1 eksemplar

- **Awal:** 1 eksemplar `available`.
- **Pemicu:** dua reservasi paralel.
- **Validasi:** reservasi eksemplar pakai `lockForUpdate`; yang kalah mendapat 409.
- **Sistem:** hanya satu reservasi dibuat.
- **Manusia:** yang kalah mencoba lagi nanti.
- **Data:** hanya satu reservasi.
- **Notifikasi:** tidak ada.
- **Audit:** percobaan gagal dicatat.

---

## 6. Matriks Otomatis vs Manual

| Transisi | Otomatis | Manual (staff/admin) |
|---|---|---|
| available → reserved | ✅ | — |
| reserved → available (kedaluwarsa) | ✅ (scheduler) | ✅ (batal) |
| reserved → on_loan | — | ✅ |
| on_loan → available | — | ✅ (setelah pemeriksaan kembali) |
| on_loan → maintenance | — | ✅ |
| on_loan → lost (outcome=lost) | — | ✅ |
| available → maintenance | — | ✅ |
| maintenance → available | — | ✅ |
| maintenance → retired | — | ✅ admin |
| available → lost (di rak) | — | ✅ admin, setelah verifikasi |
| lost → available | — | ✅ admin |
| any → retired | — | ✅ admin |
| overdue (derived) | ✅ | — |

Prinsip: **tidak ada transisi destruktif yang otomatis**. Otomatisasi hanya untuk hal yang tidak mengubah hak pinjam atau bersifat mekanis (kedaluwarsa reservasi, penandaan overdue, penandaan `needs_investigation`).

---

## 7. Integrasi Modul Existing

Modul denda, notifikasi, laporan, media, dan pengaturan **tidak diganti**, hanya diperluas.

### 7.1 Prinsip integrasi

| # | Prinsip |
|---|---|
| I-1 | Modul denda tidak diubah strukturnya. Hanya ditambah `fine_cases.book_copy_id` |
| I-2 | Rumus denda yang ada **tidak** diubah (RULE-03) |
| I-3 | Notifikasi memakai `NotificationEventPublisher` yang sudah ada |
| I-4 | Laporan tetap memakai `ReportController`; hanya menambah sumber data |
| I-5 | Media/foto memakai `MediaStorageController` yang sudah ada |
| I-6 | Semua setting baru masuk ke tabel `settings` yang sudah ada |

### 7.2 Integrasi denda

#### 7.2.1 Kondisi aktual

| Komponen | File | Perilaku |
|---|---|---|
| Kalkulator | `app/Services/Fines/FineCalculatorService.php` | `buildLateCharge()`, `buildDamageCharge()`, `buildLostCharge()` |
| Manajemen | `app/Services/Fines/FineManagementService.php` | `generateFromReturn()`, `createManualFine()`, `applyManualPayment()`, `syncMemberOutstandingFines()` |
| Model | `FineCase`, `FineCharge`, `FinePayment`, `FineTransaction` | |
| Gateway | `XenditService` (aktif), `MidtransService` (deprecated) | |

`FineCase::create()` di `generateFromReturn()` memakai `origin = 'automatic'`.

#### 7.2.2 Setting denda yang sudah ada

| Key | Default | Dipakai |
|---|---|---|
| `fine_per_day` | 1000 | `buildLateCharge()` |
| `fine_grace_days` | 0 | idem |
| `max_fine_per_book` | (null = tanpa cap) | idem |
| `fine_damage_mode` | `fixed` | `buildDamageCharge()` |
| `fine_damage_percentage` | 50 | idem (mode `percentage`) |
| `fine_damaged` | 50000 | idem (mode `fixed`) |
| `fine_lost_mode` | `replacement_cost` | `buildLostCharge()` |
| `fine_lost` | 100000 | idem (mode `custom` / fallback) |
| `books.replacement_price` | per judul | basis damage & lost |

**Tidak ada setting baru yang wajib.** Semua nilai di atas tetap berlaku.

#### 7.2.3 Perubahan yang dibutuhkan

| # | Perubahan | Sifat |
|---|---|---|
| F-1 | `fine_cases.book_copy_id` (nullable, FK `SET NULL`) | Migration |
| F-2 | `FineManagementService::generateFromReturn()` menerima `?BookCopy` | Signature opsional (backward-compatible) |
| F-3 | `FineCalculatorService` menerima `replacement_price` dari eksemplar bila ada | Prioritas: `book_copies.replacement_price` → `books.replacement_price` → setting |
| F-4 | Denda kerusakan **manual** memakai `createManualFine()` | Tidak ada perubahan service |

#### 7.2.4 Prioritas harga penggantian

```
1. book_copies.replacement_price     (jika diisi — buku langka/berbeda per unit)
2. books.replacement_price           (nilai judul)
3. settings.fine_lost                (fallback global)
```

Alasan: satu judul bisa punya eksemplar edisi berbeda dengan harga berbeda.

#### 7.2.5 Alur denda saat pengembalian (target)

```
POST /staff/scan/checkin
  │
  ├─ hitung denda keterlambatan  → FineCalculatorService::buildLateCharge()
  │     (otomatis, tidak bisa diedit staff)
  │
  ├─ denda kerusakan             → HANYA bila staff mengisi nominal
  │     (BR-CIRC-07: tidak pernah dihitung otomatis)
  │
  ├─ bila outcome = 'lost'      → buildLostCharge() otomatis
  │     (kehilangan adalah fakta, bukan penilaian; condition_in tidak diisi)
  │
  └─ DB::transaction
        borrowings → returned
        book_copies → available | maintenance | lost
        fine_cases (bila ada charge)
        fine_charges
        book_copy_events
```

#### 7.2.6 Matriks denda per `outcome`

| `outcome` | `condition_in` | Denda keterlambatan | Denda kerusakan | Denda kehilangan |
|---|---|---|---|---|
| `returned` | `excellent` / `good` / `fair` | otomatis | tidak | tidak |
| `returned` | `poor` | otomatis | **manual** (staff isi) | tidak |
| `returned` | `damaged` | otomatis | **manual** (staff isi) | tidak |
| `lost` | **NULL** (wajib kosong) | otomatis | tidak | **otomatis** (`replacement_price`) |

> `lost` **bukan** nilai `condition_in`. Memasukkannya ke enum kondisi akan mengulang C-04 (satu kolom mencampur kondisi fisik dan status). Lihat ADR-002.

> Perbedaan penting dari sistem lama: `damaged` **tidak lagi** otomatis menagih `fine_damaged`. Staff memutuskan nominal berdasarkan pemeriksaan. Ini memenuhi BR-CIRC-07 dan menghindari sengketa.

#### 7.2.7 Pemblokiran member

`syncMemberOutstandingFines()` tetap dipanggil setelah `fine_cases` dibuat. Efeknya `members.is_blocked_by_fine = true`.

Endpoint `POST /staff/scan/checkout` memeriksa `hasOutstandingFines()` sebelum memproses — perilaku sama dengan `BorrowingController::store()` baris 126-129.

#### 7.2.8 Denda dan eksemplar `lost` di rak

Eksemplar yang hilang **di rak** (bukan saat dipinjam) **tidak** menghasilkan denda apa pun. Tidak ada member yang bertanggung jawab. Yang terjadi hanya:

- `circulation_status = lost`
- `books.stock` berkurang (via cache)
- kerugian dicatat sebagai laporan internal, bukan `fine_cases`

### 7.3 Integrasi notifikasi

#### 7.3.1 Kondisi aktual

```
NotificationEventPublisher (app/Services/Notifications/)
  → NotificationOrchestratorService
     → NotificationContentBuilder
     → NotificationRateLimiterService
     → DispatchNotificationJob → FcmService / LibraryEventNotificationMail
```

`NotificationEventType` (class konstanta, bukan enum):

```php
BOOK_BORROWED, BOOK_DUE_REMINDER, BOOK_OVERDUE, BOOK_RETURNED,
BOOK_AVAILABLE, BORROWING_APPROVED, BORROWING_REJECTED, ACCOUNT_ACTIVITY
```

#### 7.3.2 Event baru yang dibutuhkan

| Konstanta baru | Pemicu | Penerima |
|---|---|---|
| `COPY_MAINTENANCE_STARTED` | eksemplar masuk `maintenance` | staff (in-app) |
| `COPY_MAINTENANCE_COMPLETED` | maintenance selesai | staff |
| `COPY_RETIRED` | eksemplar di-retire | admin |
| `COPY_LOST_CONFIRMED` | eksemplar dinyatakan hilang di rak | admin |
| `INSPECTION_ASSIGNED` | sesi inspeksi ditugaskan | staff yang ditugaskan |
| `LABEL_REPRINT_NEEDED` | `label_status = damaged` | admin |

> Semua event di atas bersifat **internal staff**. Tidak ada notifikasi push ke member untuk perubahan eksemplar — member hanya peduli pada status peminjamannya sendiri.

#### 7.3.3 Event lama yang tetap dipakai

| Event | Pemicu di alur baru |
|---|---|
| `BOOK_BORROWED` | `checkout()` berhasil |
| `BORROWING_APPROVED` | konfirmasi peminjaman |
| `BORROWING_REJECTED` | penolakan |
| `BOOK_RETURNED` | `checkin()` berhasil |
| `BOOK_DUE_REMINDER` | command pengingat (tidak berubah) |
| `BOOK_OVERDUE` | command overdue (tidak berubah) |
| `BOOK_AVAILABLE` | **tidak dipicu** — reservasi belum diimplementasikan (GAP-03) |

#### 7.3.4 Perubahan payload

Tambahkan `copy_code` pada payload `BOOK_BORROWED` dan `BOOK_RETURNED`:

```php
payload: [
    'borrowing_id' => $borrowing->id,
    'book_id'      => $borrowing->book_id,
    'book_title'   => $book->title,
    'copy_code'    => $copy->copy_code,   // BARU
    'due_date'     => ...,
]
```

`NotificationContentBuilder` harus mengabaikan field yang tidak dikenal agar template lama tidak pecah.

#### 7.3.5 Idempotency key

Pola yang sudah ada: `idempotencyKey: "borrow-created:{$borrowing->id}"`. Pertahankan pola:

| Event | Key |
|---|---|
| checkout | `borrow-approved:{borrowing_id}` |
| checkin | `borrow-returned:{borrowing_id}` |
| maintenance | `maint-started:{maintenance_id}` |
| retire | `copy-retired:{copy_id}` |

### 7.4 Integrasi laporan

#### 7.4.1 Kondisi aktual

`ReportController` menyediakan:

| Endpoint | Isi |
|---|---|
| `GET /reports/borrowings` | Peminjaman per rentang tanggal |
| `GET /reports/members` | Anggota |
| `GET /reports/books` | Buku |
| `GET /reports/{type}/export` | PDF/XLSX (blob) |

Web memakai `dashboardService` + ekspor klien (`xlsx`, `jspdf`) di `ReportsView.vue`. `reportService` (server-side) **tidak dipakai**.

#### 7.4.2 Laporan baru yang dibutuhkan

| # | Laporan | Sumber | Prioritas |
|---|---|---|---|
| R-1 | Daftar eksemplar per status | `book_copies` | Must |
| R-2 | Daftar eksemplar per kondisi | `book_copies` | Must |
| R-3 | Eksemplar belum berlabel | `book_copies.label_status` | Must |
| R-4 | Hasil inspeksi per sesi | `copy_inspections` | Must |
| R-5 | Eksemplar tidak ditemukan (kumulatif) | `copy_inspections` + `needs_investigation` | Must |
| R-6 | Riwayat perawatan + biaya | `copy_maintenance` | Should |
| R-7 | Umur koleksi (dari `acquired_at`) | `book_copies` | Should |
| R-8 | Utilisasi per eksemplar (jumlah pinjam) | `borrowings` group by `book_copy_id` | Should |
| R-9 | Eksemplar hilang & nilai kerugian | `book_copies` + `replacement_price` | Should |

#### 7.4.3 Perubahan laporan existing

| Laporan | Perubahan |
|---|---|
| Buku | Tambah kolom `total_copies`, `available_copies`; `stock` tetap ada |
| Peminjaman | Tambah kolom `copy_code`, `condition_out`, `condition_in` |
| Anggota | Tidak berubah |

#### 7.4.4 Query patokan laporan R-4

```sql
SELECT
    s.code AS session_code,
    s.name AS session_name,
    s.status,
    COUNT(i.id)                                    AS inspected,
    SUM(i.result = 'found')                        AS found,
    SUM(i.result = 'not_found')                    AS not_found,
    SUM(i.result = 'damaged')                      AS damaged,
    SUM(i.result = 'skipped')                      AS skipped
FROM inspection_sessions s
LEFT JOIN copy_inspections i ON i.inspection_session_id = s.id
WHERE s.id = ?
GROUP BY s.id;
```

#### 7.4.5 Ekspor

| Format | Implementasi | Dependency |
|---|---|---|
| XLSX | `maatwebsite/excel` (sudah ada) atau `xlsx` di klien (sudah ada) | tidak ada |
| PDF | `jspdf` di klien (sudah ada) atau **PDF server (butuh library baru)** | ADR-006 |
| CSV | `fputcsv` PHP native | tidak ada |

### 7.5 Integrasi media / foto

#### 7.5.1 Kondisi aktual

`MediaStorageController` + `IdentityStorageService` + `MediaStorageView.vue`. Penyimpanan: disk Laravel (`storage/app/...`), diakses via `resolveMediaUrl()`.

#### 7.5.2 Penggunaan baru

| Foto | Disimpan di | Kolom |
|---|---|---|
| Foto kondisi sebelum perbaikan | `storage/copies/{copy_id}/before-*.jpg` | `copy_maintenance.photo_before` |
| Foto kondisi sesudah perbaikan | `storage/copies/{copy_id}/after-*.jpg` | `copy_maintenance.photo_after` |
| Foto bukti kerusakan saat kembali | `storage/copies/{copy_id}/return-*.jpg` | `book_copy_events.metadata.photos[]` |
| Foto inspeksi | `storage/copies/{copy_id}/inspection-*.jpg` | `copy_inspections.photos` (JSON) |

#### 7.5.3 Aturan foto

| # | Aturan |
|---|---|
| M-1 | Path disimpan relatif, bukan URL absolut |
| M-2 | Format: JPEG, maks 2 MB per foto |
| M-3 | Resize maks 1600 px sisi terpanjang |
| M-4 | Foto **tidak** dihapus saat eksemplar di-retire (bukti audit) |
| M-5 | Retensi: **OPEN QUESTION (GAP-08)** — desain awal: simpan 3 tahun |
| M-6 | Foto tidak pernah dikirim ke mobile member |

#### 7.5.4 Penamaan file

```
copies/{book_copy_id}/{context}-{YYYYMMDDHHMMSS}-{random6}.jpg
```

Contoh: `copies/12/return-20261115143022-a7f3c1.jpg`

### 7.6 Integrasi pengaturan

#### 7.6.1 Setting baru

| Key | Tipe | Default | Fungsi |
|---|---|---|---|
| `copy_reservation_ttl_hours` | int | 24 | Batas reservasi |
| `copy_label_required` | bool | true | Bila true, LB-03 diberlakukan |
| `copy_print_marks_applied` | bool | false | Cetak langsung menandai `applied` |
| `copy_photo_retention_days` | int | 1095 | Retensi foto |
| `copy_inspection_missing_threshold` | int | 2 | Jumlah sesi sebelum investigasi |
| `book_copy_enabled` | bool | false | Feature flag |

Semua memakai `Setting::get()` / `Setting::getInt()` yang sudah ada. Tidak ada tabel baru.

#### 7.6.2 Setting yang tidak berubah

`fine_per_day`, `fine_grace_days`, `max_fine_per_book`, `fine_damaged`, `fine_lost`, `max_extensions`, `borrow_duration_days`.

### 7.7 Integrasi autentikasi & identitas

| Aspek | Perilaku |
|---|---|
| Token | Sanctum personal access token — tidak berubah |
| `processed_by` | `borrowings.processed_by` → `users.id` (sudah ada) |
| `book_copy_events.actor_id` | `users.id`, nullable untuk aksi sistem |
| `actor_role` | snapshot `users.role` saat aksi (agar histori tidak berubah bila role berubah) |
| Identitas member | `members.id`, bukan `users.id` — konsisten dengan `borrowings.member_id` |

> **Jangan** memakai `users.id` untuk merujuk member di tabel baru. Gunakan `members.id`.

### 7.8 Integrasi scheduler

| Command | Frekuensi | Modul terdampak |
|---|---|---|
| `copies:expire-reservations` | 15 menit | `book_copies`, notifikasi |
| `books:recalculate-stock` | harian 02:00 | `books.stock` |
| `inspections:flag-missing` | harian 03:00 | `book_copies.needs_investigation` |
| `borrowings:mark-overdue` | harian 00:05 | `borrowings.status` (sudah ada pola) |
| `SendBorrowingReminderNotifications` | harian | **sudah ada** — jangan diubah |

`routes/console.php` sudah ada; daftarkan command di sana.

### 7.9 Matriks dampak per modul

| Modul | Perubahan kode | Perubahan DB | Risiko |
|---|---|---|---|
| Denda | kecil (signature opsional) | 1 kolom | rendah |
| Notifikasi | +6 konstanta event | tidak | rendah |
| Laporan | +9 laporan, 2 laporan diubah | tidak | rendah |
| Media | tidak ada (dipakai ulang) | tidak | rendah |
| Pengaturan | +6 key | tidak | rendah |
| Auth | tidak ada | tidak | **nol** |
| Keanggotaan | tidak ada | tidak | **nol** |
| Ulasan | tidak ada | tidak | **nol** |
| Favorit | tidak ada | tidak | **nol** |

### 7.10 Yang sengaja tidak diintegrasikan

| Tidak diintegrasikan | Alasan |
|---|---|
| Reservasi / waitlist | GAP-03, di luar fase ini |
| Barcode 1D | Menunggu GAP-10 |
| RFID | Tidak diminta |
| API eksternal (OPAC, SLiMS) | Tidak diminta |
| Akuntansi/aset | Tidak diminta |
| Prediksi kerusakan (ML) | Berlebihan |

---

## 8. Model Keamanan & Hak Akses

### 8.1 Matriks peran × operasi

#### 8.1.1 Definisi role

| Role | Deskripsi | Boleh |
|---|---|---|
| `admin` | Kepala perpustakaan / admin sistem | Semua |
| `petugas` | Staff sirkulasi | Operasional harian, **tanpa** operasi destruktif |
| `staff` | Sinonim `petugas` (dipertahankan untuk kompatibilitas) | Sama dengan `petugas` |
| `member` | Anggota | Katalog, pinjam, kembali, perpanjang, denda, ulasan |
| `guest` | Pengunjung tanpa akun | Katalog saja |
| `tester` | Akun uji | **Hanya di environment non-produksi** |

#### 8.1.2 Matriks operasi eksemplar

| Operasi | admin | petugas/staff | member | guest |
|---|---|---|---|---|
| Lihat daftar eksemplar | ✅ | ✅ | ❌ | ❌ |
| Lihat detail eksemplar | ✅ | ✅ | ❌ | ❌ |
| Buat eksemplar | ✅ | ✅ | ❌ | ❌ |
| Bulk generate | ✅ | ✅ | ❌ | ❌ |
| Ubah kondisi | ✅ | ✅ | ❌ | ❌ |
| Pindah lokasi | ✅ | ✅ | ❌ | ❌ |
| Ubah status label | ✅ | ✅ | ❌ | ❌ |
| Cetak label | ✅ | ✅ | ❌ | ❌ |
| Scan pinjam/kembali | ✅ | ✅ | ❌ | ❌ |
| Jalankan inspeksi | ✅ | ✅ | ❌ | ❌ |
| Buat sesi inspeksi | ✅ | ❌ | ❌ | ❌ |
| Selesaikan inspeksi | ✅ | ✅ | ❌ | ❌ |
| Buka kasus perawatan | ✅ | ✅ | ❌ | ❌ |
| Tutup kasus perawatan | ✅ | ✅ | ❌ | ❌ |
| **Retire eksemplar** | ✅ | ❌ | ❌ | ❌ |
| **Tandai hilang** | ✅ | ❌ | ❌ | ❌ |
| **Tandai ditemukan** | ✅ | ❌ | ❌ | ❌ |
| **Hapus eksemplar** | ✅ | ❌ | ❌ | ❌ |
| **Lihat audit log** | ✅ | ❌ | ❌ | ❌ |
| **Ubah setting** | ✅ | ❌ | ❌ | ❌ |
| **Kelola user** | ✅ | ❌ | ❌ | ❌ |
| Lihat ketersediaan agregat | ✅ | ✅ | ✅ | ✅ |
| Pinjam | ❌ | ❌ | ✅ | ❌ |

> Baris "Cetak label" mencakup cetak pertama dan **cetak ulang** (`LabelPrintPolicy::print`, `::reprint`) — keduanya staff, bukan admin. Alasan: cetak ulang tidak mengubah identitas eksemplar (BR-LABEL-02).

> Perbedaan kunci dari kondisi aktual: **petugas tidak lagi bisa** melakukan operasi destruktif. Ini menutup SEC-03.

### 8.2 Middleware `admin-only` + Policy + helper `StaffAccess`

#### 8.2.1 Middleware `admin-only`

```php
// app/Http/Middleware/EnsureAdmin.php
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Aksi ini hanya dapat dilakukan oleh admin.',
                'errors'  => ['code' => 'ADMIN_ONLY'],
            ], 403);
        }

        return $next($request);
    }
}
```

Registrasi:

```php
// bootstrap/app.php
$middleware->alias([
    // ...yang sudah ada
    'admin-only' => \App\Http\Middleware\EnsureAdmin::class,
]);
```

#### 8.2.2 Policy

```php
// app/Policies/BookCopyPolicy.php
class BookCopyPolicy
{
    public function viewAny(User $user): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function view(User $user, BookCopy $copy): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, BookCopy $copy): bool
    {
        return $this->viewAny($user) && $copy->circulation_status !== 'retired';
    }

    public function retire(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function markLost(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function markFound(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function delete(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }
}
```

Registrasi di `AppServiceProvider::boot()` (file sudah ada).

Policy lain wajib ada dengan aturan yang sama seperti `03-DATABASE-BACKEND-DESIGN.md` §Policy & otorisasi:

| Policy | Method | Aturan |
|---|---|---|
| `InspectionPolicy` | `create` | `role === 'admin'` |
| | `execute`, `complete` | staff (ditugaskan atau staff mana pun) |
| | `cancel` | `role === 'admin'` |
| `MaintenancePolicy` | `create`, `update` | staff |
| | `close` | staff |
| | `writeOff` | `role === 'admin'` |
| `LabelPrintPolicy` | `print`, `reprint` | staff |

> **Catatan konsistensi:** `POST /staff/inspections/{id}/complete` = **staff** (`03-DATABASE-BACKEND-DESIGN.md` §API inspeksi, §8.1.2 dokumen ini). Yang admin-only adalah **membuat** dan **membatalkan** sesi. Menyelesaikan sesi tidak mengubah status eksemplar, jadi aman untuk staff.

#### 8.2.3 Helper role bersama

Agar `tester` konsisten di semua policy, jangan duplikasi `in_array()` di tiap policy:

```php
// app/Support/StaffAccess.php
final class StaffAccess
{
    public static function isStaff(User $user): bool
    {
        if ($user->role === 'tester') {
            return ! app()->environment('production');
        }

        return in_array($user->role, ['admin', 'petugas', 'staff'], true);
    }

    public static function isAdmin(User $user): bool
    {
        return $user->role === 'admin'
            || ($user->role === 'tester' && ! app()->environment('production'));
    }
}
```

Semua policy memakai helper ini. `tester` **tidak** otomatis admin di produksi.

### 8.3 Kenapa bukan `isAdmin()`; perlakuan `tester`

`User::isAdmin()` mengembalikan `true` untuk `petugas`, `staff`, **dan** `tester`:

```
User::isAdmin()      -> role ∈ (admin, petugas, staff, tester)     [User.php:121-124]
User::isMember()     -> role ∈ (member, tester)                    [User.php:137-140]
User::isGuest()      -> role == guest                              [User.php:145-148]
User::isTester()     -> role == tester                             [User.php:129-132]
```

Memakainya untuk operasi destruktif akan mempertahankan SEC-03 dan SEC-04. Policy harus membandingkan `role` secara eksplisit (`$user->role === 'admin'`).

Middleware yang sudah ada:

| Alias | Kelas | Logika |
|---|---|---|
| `staff-only` | `EnsureStaffOrAdmin` | `!$user \|\| !$user->isAdmin()` → 403 |
| `active-member` | `EnsureActiveMember` | punya `members` aktif & tidak terblokir |

**Tidak ada** `admin-only`, Policy, atau Gate di kode aktual — ketiganya ditambahkan oleh desain ini.

Perlakuan `tester`:

| Environment | Perilaku |
|---|---|
| `local`, `testing` | `tester` diperlakukan sebagai `admin` |
| `production` | `tester` **ditolak** di semua route `staff-only` |

Implementasi: tambahkan pemeriksaan `app()->environment('production')` di `EnsureStaffOrAdmin`.

```php
if ($user->role === 'tester' && app()->environment('production')) {
    return response()->json([
        'success' => false,
        'message' => 'Akun tester tidak diizinkan di lingkungan produksi.',
    ], 403);
}
```

### 8.4 QR bukan kredensial; perbaikan SEC-01/SEC-02

#### 8.4.1 Aturan

| # | Aturan |
|---|---|
| QR-1 | QR eksemplar **hanya** berisi `copy_code`. Tidak ada data pribadi (RULE-09) |
| QR-2 | QR member **tidak** berisi `password`, `email`, atau token |
| QR-3 | QR bukan pengganti autentikasi — semua endpoint tetap memerlukan token |
| QR-4 | Memindai QR orang lain tidak memberi akses apa pun tanpa token staff |
| QR-5 | `copy_code` boleh diketahui publik tanpa risiko (tidak dapat ditebak untuk akses) |

#### 8.4.2 Perbaikan SEC-01 & SEC-02

| Langkah | File | Aksi |
|---|---|---|
| 1 | `web-staff-vite/src/views/MembersView.vue` | Hapus `data.password = qrPassword.value`; hapus input `qrPassword`; hapus peringatan baris 536 |
| 2 | `mobileandroid/.../QrScannerViewModel.kt` | Hapus `ScanMode.LOGIN`, `handleLoginScan()`, `pendingLoginPassword` |
| 3 | `mobileandroid/.../QRScannerScreen.kt` | Hapus `LoginDataContent`, ubah label mode |
| 4 | Backend `QrResolverService` | Abaikan field `password` bila ada di payload lama; kembalikan `warning: legacy_member_qr_contains_password` |

#### 8.4.3 Migrasi QR kartu member

Kartu yang sudah tercetak masih memuat password. Tindakan:

| Waktu | Aksi |
|---|---|
| Rilis | Backend menolak login via QR (fitur dihapus) |
| Hari 0 | Pengumuman ke member: cetak ulang kartu |
| Hari 0–30 | Staff dapat mencetak ulang QR baru dari `MembersView` |
| Hari 30+ | Password lama sebaiknya direset untuk member yang kartunya beredar |

> **OPEN QUESTION:** apakah perlu memaksa reset password massal. Bergantung pada seberapa banyak kartu berpassword sudah dicetak.

#### 8.4.4 Perlindungan transaksi (ringkas)

| Aspek | Aturan |
|---|---|
| Transaksi | Semua transisi status eksemplar melalui `BookCopyService` dengan `DB::transaction` + `lockForUpdate` |
| Lock ordering | 1) `members` (opsional, kuota) → 2) semua `book_copies` urutan `id ASC` → 3) `borrowings` → 4) update. **Jangan** lock `borrowings` sebelum `book_copies` |
| Validasi input | `copy_code` regex `^PIP-EX-\d{4}-\d{4}$`; `reason` 10..255; `photos[]` maks 5 × ≤ 2 MB `image/jpeg,image/png`; `quantity` 1..500; `copy_codes[]` maks 10 unik; `location_id` exists + `is_active`; `notes` max 1000 |
| Mass assignment | Semua input via `FormRequest`; `BookCopy` memakai `$fillable` eksplisit — **jangan** `$guarded = []` |
| SQL injection | `whereRaw` dengan interpolasi **dilarang**; gunakan `whereIn`/`whereColumn` |

### 8.5 Audit trail

#### 8.5.1 Apa yang dicatat

| Aksi | Tabel | Wajib |
|---|---|---|
| Semua transisi status eksemplar | `book_copy_events` | ya |
| Retire | `book_copy_events` + `audit_logs` | ya |
| Tandai hilang/ditemukan | keduanya | ya |
| Hapus eksemplar | `audit_logs` | ya |
| Ubah kondisi | `book_copy_events` | ya |
| Penurunan kondisi ≥ 2 tingkat | + `audit_logs` | ya |
| Ubah `books.isbn` | `audit_logs` | ya |
| Cetak ulang label > 3× | `audit_logs` | ya |
| Ubah setting sensitif | `audit_logs` | ya |

#### 8.5.2 Isi minimal

`actor_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `before`, `after`, `reason`, `ip_address`, `user_agent`, `created_at`.

#### 8.5.3 Append-only & retensi

Tidak ada endpoint untuk mengubah/menghapus `book_copy_events` atau `audit_logs`. Bahkan admin tidak bisa. Pembersihan hanya lewat retensi terjadwal (bila diperlukan).

| Kanal log | Isi | Retensi |
|---|---|---|
| `stack` (default) | Error aplikasi | 14 hari |
| `copy` (baru) | Transisi eksemplar | 30 hari |
| `audit` (baru) | Aksi sensitif | 90 hari |

Retensi foto: `copy_photo_retention_days` default 1095 hari (3 tahun) — **[PERLU KEPUTUSAN PEMILIK]** (GAP-08).

#### 8.5.4 Perlindungan data pribadi

| Data | Disimpan di | Akses |
|---|---|---|
| Nama peminjam | `members.name` | staff; ditampilkan di `book_copy_events` hanya untuk staff |
| Riwayat pinjam per eksemplar | `borrowings` | staff |
| Foto kondisi | storage | staff |
| Foto KTP/KTM | `IdentityStorageService` | sudah ada, **tidak berubah** |
| Password | `users.password` (hashed) | tidak pernah diekspos |
| Token | `personal_access_tokens` | tidak pernah diekspos |

| Aturan tampilan | Detail |
|---|---|
| DP-1 | Riwayat peminjam **tidak** ditampilkan di endpoint mobile |
| DP-2 | `book_copy_events` mengembalikan `actor_id` (bukan nama) untuk non-admin; nama di-resolve terpisah |
| DP-3 | Ekspor laporan yang memuat nama member harus tercatat di `audit_logs` |
| DP-4 | Foto tidak pernah disajikan tanpa token |

### 8.6 Checklist keamanan

| # | Item | Wajib |
|---|---|---|
| 1 | `admin-only` terdaftar di `bootstrap/app.php` | ya |
| 2 | `BookCopyPolicy` terdaftar di `AppServiceProvider` | ya |
| 3 | Semua operasi destruktif memakai `admin-only` **dan** policy | ya |
| 4 | Semua transisi memakai `DB::transaction` + `lockForUpdate` | ya |
| 5 | `ScanMode.LOGIN` dihapus | ya |
| 6 | Password dihapus dari QR member (web & mobile) | ya |
| 7 | `HttpLoggingInterceptor` hanya di debug | ya |
| 8 | Demo credential dihapus dari `LoginView` | ya |
| 9 | Rate limit pada endpoint scan | ya |
| 10 | `book_copy_events` append-only (tidak ada route mutasi) | ya |
| 11 | `tester` ditolak di produksi | ya |
| 12 | `copy_code` divalidasi regex sebelum query | ya |
| 13 | Semua `FormRequest` (tidak ada `$request->all()`) | ya |
| 14 | Foto divalidasi mime & ukuran | ya |
| 15 | `whereRaw` dengan interpolasi dihapus | ya |

**Risiko residual** (diterima, bukan dimitigasi teknis):

| # | Risiko | Tingkat | Catatan |
|---|---|---|---|
| RR-01 | Petugas memakai akun admin bersama | tinggi | Kebijakan organisasi, bukan teknis |
| RR-02 | QR difotokopi & ditempel di buku lain | sedang | Mitigasi: `label_mismatch` event + verifikasi fisik |
| RR-03 | `copy_code` ditebak berurutan | rendah | Tidak memberi akses; hanya informasi |
| RR-04 | Inspeksi massal menyembunyikan kehilangan | sedang | Deteksi 2 sesi berturut + audit |
| RR-05 | Backup database tidak teruji | sedang | Di luar cakupan dokumen ini |
| RR-06 | Timezone `UTC` menggeser batas hari | sedang | Lihat `05-IMPLEMENTATION-ROADMAP.md` §Operasional |

---

## 9. Klasifikasi & Taksonomi Error

Implementasi kode (hierarki exception, render terpusat, retry deadlock, health check) ada di `03-DATABASE-BACKEND-DESIGN.md` §Error handling implementasi. Bagian ini menetapkan **klasifikasi** dan **pesan pengguna**.

### 9.1 Prinsip

| # | Prinsip |
|---|---|
| E-1 | Kegagalan transaksi = rollback total. Tidak ada "sebagian tersimpan" |
| E-2 | Setiap error punya **kode mesin** yang stabil, bukan hanya pesan manusia |
| E-3 | Error yang dilihat member berbeda dari error yang dilihat staff (keamanan) |
| E-4 | Semua penolakan transisi dicatat — termasuk yang gagal (untuk investigasi) |
| E-5 | Jangan menelan exception (`catch (\Exception $e) { }`) |
| E-6 | Log tidak boleh memuat token, password, atau data pribadi |

### 9.2 Taksonomi

| Kelas | Contoh | HTTP | Retryable | Dicatat di audit |
|---|---|---|---|---|
| **Validasi** | field kosong, format salah | 422 | tidak (kecuali diperbaiki) | tidak |
| **Otorisasi** | bukan admin, bukan pemilik | 403 | tidak | ya (untuk admin-only) |
| **Tidak ditemukan** | `copy_code` tidak ada | 404 | tidak | tidak |
| **Konflik status** | eksemplar sudah dipinjam | 409 | ya (setelah refresh) | ya |
| **Konflik konkurensi** | lock gagal / deadlock | 409 / 503 | ya | ya |
| **Bisnis** | kuota habis, tunggakan | 422 / 403 | tidak | tidak |
| **Sistem** | DB down, disk penuh | 500 | ya | ya |
| **Konfigurasi** | feature flag off | 503 | tidak | tidak |

### 9.3 Pemetaan kelas error → alert

| Kelas / kode | Tingkat alert | Ambang | Tindakan |
|---|---|---|---|
| Deadlock (1213) | kritis | > 10/menit | Periksa urutan lock |
| Lock timeout (1205) / `LOCK_TIMEOUT` | tinggi | > 5/menit | Periksa transaksi panjang |
| Cache mismatch (`cache_mismatch_books`) | tinggi | > 0 | Jalankan rekonsiliasi |
| `expired_reservations` | sedang | > 50 | Periksa scheduler |
| Error 500 (kelas Sistem) | kritis | > 1% request | — |
| Gagal tulis `book_copy_events` | kritis | setiap kejadian | Transaksi harus rollback |

> Kode yang tidak butuh kelas exception sendiri: `ADMIN_ONLY`, `FEATURE_DISABLED`, `LOCK_TIMEOUT`, `CONDITION_REQUIRED`, `REASON_REQUIRED`, `PHOTOS_REQUIRED` — ditangani middleware / `FormRequest` / handler konkurensi. Katalog lengkap di `03-DATABASE-BACKEND-DESIGN.md` §Katalog kode error.

### 9.4 Pesan untuk staff

| Kode | Pesan |
|---|---|
| `COPY_NOT_AVAILABLE` | "Eksemplar ini sedang dipinjam. Pilih eksemplar lain." |
| `COPY_ALREADY_ON_LOAN` | "Eksemplar ini sudah punya peminjaman aktif. Muat ulang data." |
| `COPY_LABEL_NOT_APPLIED` | "Stiker eksemplar belum ditempel. Tempel stiker terlebih dahulu." |
| `COPY_TERMINAL` | "Eksemplar ini sudah dikeluarkan dari koleksi." |
| `INVALID_TRANSITION` | "Status eksemplar tidak memungkinkan aksi ini. Muat ulang data." |
| `INVALID_INSPECTION_RESULT` | "Eksemplar ini sedang dipinjam/direservasi, jadi tidak bisa ditandai 'tidak ditemukan'. Gunakan 'dilewati'." |
| `MEMBER_LIMIT_REACHED` | "Anggota sudah mencapai batas peminjaman (3 buku)." |
| `MEMBER_HAS_FINES` | "Anggota memiliki tunggakan Rp 15.000. Selesaikan sebelum meminjamkan." |
| `BATCH_PARTIAL_FAILURE` | "Satu eksemplar gagal diproses: PIP-EX-0009-0001 sedang dipinjam. Tidak ada yang tersimpan." |
| `CONDITION_REQUIRED` | "Kondisi buku saat dikembalikan wajib diisi." |
| `PHOTOS_REQUIRED` | "Turun 2 tingkat atau lebih — unggah minimal 1 foto bukti." |
| `REASON_REQUIRED` | "Alasan wajib diisi untuk tindakan ini." |
| `ADMIN_ONLY` | "Aksi ini hanya dapat dilakukan oleh admin." |
| `LOCK_TIMEOUT` | "Sistem sedang sibuk. Coba lagi dalam beberapa detik." |
| `FEATURE_DISABLED` | "Fitur eksemplar belum diaktifkan. Hubungi admin." |

### 9.5 Pesan untuk member

| Kode | Pesan |
|---|---|
| `MEMBER_HAS_FINES` | "Anda memiliki tunggakan. Silakan selesaikan di menu Denda." |
| `MEMBER_LIMIT_REACHED` | "Anda sudah meminjam jumlah maksimal buku." |
| `COPY_NOT_AVAILABLE` | "Buku ini baru saja dipinjam orang lain. Coba lagi nanti." |
| `DUPLICATE_TITLE` | "Anda masih meminjam buku ini." |

> Member **tidak** menerima `copy_code`, nama peminjam lain, atau detail internal.

---

## 10. Aturan Prioritas Bila Dokumen Bertentangan

### 10.1 Urutan prioritas

| Peringkat | Sumber | Keterangan |
|---|---|---|
| 1 | **ADR** (§2 dokumen ini) | Mengikat implementasi. Menang atas semua dokumen lain |
| 2 | **Requirement** (`01-PROJECT-AUDIT.md` BR-*) | Menang atas detail desain |
| 3 | **Lifecycle** (§3 dokumen ini) | State machine + guard; menang atas skema |
| 4 | **Skema/API** (`03-DATABASE-BACKEND-DESIGN.md`) | Detail teknis; menang atas dokumen UI/operasional |
| 5 | **Lain-lain** (`04-APPLICATION-UI-UX-DESIGN.md`, `05-IMPLEMENTATION-ROADMAP.md`) | Turunan; tidak boleh membantah 1–4 |

Aturan penerapan:

1. Bila dua dokumen bertentangan, dokumen berperingkat lebih tinggi menang **tanpa** perlu mengubah dokumen lain — cukup catat koreksinya.
2. Bila bertentangan dengan ADR, ADR menang; mengubah perilaku berarti membuat ADR baru (atau supersede).
3. Bila requirement bertentangan dengan lifecycle, requirement menang; lifecycle diperbaiki.
4. Bila skema bertentangan dengan lifecycle, lifecycle menang; DDL diperbaiki.
5. **[PERLU KEPUTUSAN PEMILIK]** hanya dipakai bila konflik tidak bisa diselesaikan oleh urutan di atas (mis. dua requirement saling bertentangan).

### 10.2 Daftar istilah kanonik

| Istilah | Arti | Jangan dipakai untuk |
|---|---|---|
| `book` | judul/katalog (`books`) | eksemplar fisik |
| `book_copy` / **eksemplar** | satu unit fisik (`book_copies`) | judul |
| `copy_code` | `PIP-EX-{4digit}-{4digit}`, 16 karakter, imutabel | ULID / `id` |
| `ulid` | identitas internal 26 karakter, imutabel | QR / komunikasi manusia |
| `circulation_status` | status sirkulasi eksemplar (7 nilai) | kondisi fisik |
| `condition` | kondisi fisik (5 nilai) | status hilang |
| `label_status` | status stiker (4 nilai) | status sirkulasi |
| `outcome` | hasil pengembalian (`returned` / `lost`) | kondisi |
| `condition_out` | kondisi saat diserahkan | kondisi saat kembali |
| `condition_in` | kondisi saat kembali (`NULL` bila `outcome=lost`) | `lost` |
| `reserved` | eksemplar dikunci sementara untuk satu member | waitlist judul |
| `reserved_until` | batas waktu reservasi eksemplar | `due_date` |
| `reserved_for_member_id` | member pemegang reservasi | `processed_by` |
| `needs_investigation` | flag eksemplar perlu diverifikasi | status `lost` |
| `investigation_opened_at` | waktu flag dibuka | `lost_reported_at` |
| `loan_batch_id` | pengelompokan baris `borrowings` satu transaksi | PK transaksi |
| `active_copy_id` | generated column penjaga double-loan | kolom input |
| `book_copy_events` | audit transisi eksemplar, append-only | `audit_logs` |
| `audit_logs` | audit aksi sensitif (retire, delete, setting, isbn) | event transisi |
| `inspection_session` | sesi stock opname | pemeriksaan pengembalian |
| `copy_inspection` | satu hasil scan dalam sesi inspeksi | `return_inspections` (tidak ada) |
| `copy_maintenance` | kasus perawatan | `inspection_session` |
| `fine_case` / `fine_charge` / `fine_transaction` | modul denda existing | tabel baru |
| `replacement_price` | harga pengganti (`book_copies` > `books` > setting) | `fine_lost` langsung |
| `available_stock` | turunan `COUNT(available)` | `books.stock` |
| `borrowed_count` | turunan `COUNT(on_loan + reserved)` | `stock - available` |
| `staff` / `petugas` | peran operasional (sinonim) | `admin` |
| `member` | anggota; identitas = `members.id` | `users.id` |
| `overdue` | properti peminjaman (turunan `due_date`) | status eksemplar |

---

## Sumber yang diserap

| Sumber | Bagian yang diserap |
|---|---|
| `04-REAL-WORLD-WORKFLOWS.md` | §1 aktor, §2 peminjaman mobile, §3 walk-in, §4 pengembalian (4.1–4.4), §5 perpanjangan, §6 inspeksi, §7 maintenance, §8 kehilangan, §9 E-01..E-28, §10 matriks otomatis vs manual |
| `05-BOOK-COPY-LIFECYCLE.md` | §1 tiga dimensi, §2 state machine + T-01..T-17 + transisi dilarang, §3 kondisi + CD-01..CD-06, §4 label + LB-01..LB-04, §5 peminjaman + BL-01..BL-05, §6 timeline, §7 tabel event, §8 hitung vs simpan, §9 titik konsistensi |
| `21-ARCHITECTURE-DECISION-RECORDS.md` | Seluruh ADR-001..ADR-012 (Context, Decision, Consequences, Alternatives rejected) + indeks + Ringkasan Dampak ADR |
| `16-SECURITY-AND-ACCESS-CONTROL.md` | §1 model otorisasi aktual, §3 matriks peran, §4 middleware `admin-only` + Policy + `StaffAccess`, §4.3 kenapa bukan `isAdmin()`, §4.4 `tester`, §5 QR bukan kredensial + SEC-01/SEC-02, §6 perlindungan transaksi (ringkas), §7 validasi input, §8 audit trail, §9 data pribadi, §10 checklist, §11 risiko residual. **Bukan** §2 tabel temuan |
| `15-INTEGRATION-SPECIFICATION.md` | §1 prinsip, §2 denda (2.1–2.8) termasuk matriks `outcome` + prioritas `replacement_price`, §3 notifikasi (event baru, payload, idempotency key), §4 laporan (R-1..R-9, query R-4, ekspor), §5 media/foto + aturan M-1..M-6, §6 setting, §7 auth/identitas, §8 scheduler, §9 dampak per modul, §10 tidak diintegrasikan |
| `18-ERROR-HANDLING-AND-OBSERVABILITY.md` | §1 prinsip E-1..E-6, §2 taksonomi error, §9 ambang alert (dipetakan ke kelas error), §10 pesan staff & member. Implementasi exception class ada di `03-DATABASE-BACKEND-DESIGN.md` |
