# 02 — Domain and Business Rules
## Book Copy Management — PinjamIn Perpus

> Dokumen ini adalah **acuan tunggal** untuk arti status, kondisi, dan aturan transisi.
> Jika dokumen lain bertentangan dengan dokumen ini dalam hal nilai enum atau guard transisi, dokumen ini yang berlaku (setelah ADR di `11`).

---

## 1. Model Domain

### 1.1 Pemisahan `Book` dan `BookCopy`

| Entitas | Arti | Contoh data | Pemilik data |
|---|---|---|---|
| `Book` | Satu **judul** bibliografis | "Laskar Pelangi", ISBN, penulis, penerbit, kategori, cover, sinopsis | Pustakawan / `book_manager` |
| `BookCopy` | Satu **salinan fisik** yang dimiliki perpustakaan | `PIP-EX-0007-0003`, rak `A-01-03`, kondisi `good`, status `on_loan` | Operasional sirkulasi |
| `Location` | Rak/lokasi penyimpanan | `A-01-03` — "Rak Fiksi Lantai 1" | `book_manager` |
| `Borrowing` | Satu transaksi peminjaman **satu eksemplar** | member 12, copy 3, jatuh tempo 2026-12-01 | `kasir` |
| `BookCopyEvent` | Jejak append-only perubahan eksemplar | `status_changed available→on_loan` | sistem |

**Aturan R-D01.** Data bibliografis **tidak boleh** disimpan di `book_copies`. Kolom yang diizinkan di `book_copies` hanya yang bersifat operasional per unit (lokasi, status, kondisi, label, pengadaan, catatan, flag investigasi).

**Aturan R-D02.** `books.stock` **bukan** sumber kebenaran. Nilainya adalah cache turunan dari `book_copies` (ADR-004). Setiap laporan yang membutuhkan angka akurat wajib menghitung dari `book_copies`.

**Aturan R-D03.** Satu judul boleh memiliki banyak eksemplar; satu eksemplar hanya milik satu judul (`book_id` imutabel). Memindahkan eksemplar ke judul lain = retire + registrasi baru.

### 1.2 Diagram relasi domain

```mermaid
erDiagram
    BOOKS ||--o{ BOOK_COPIES : "memiliki salinan"
    LOCATIONS ||--o{ BOOK_COPIES : "menyimpan"
    BOOK_COPIES ||--o{ BOOK_COPY_EVENTS : "riwayat"
    BOOK_COPIES ||--o{ BORROWINGS : "dipinjam"
    BOOK_COPIES ||--o{ COPY_INSPECTIONS : "diperiksa"
    BOOK_COPIES ||--o{ COPY_MAINTENANCE : "diperbaiki"
    BOOK_COPIES ||--o{ FINE_CASES : "denda"
    INSPECTION_SESSIONS ||--o{ COPY_INSPECTIONS : "sesi"
    MEMBERS ||--o{ BORROWINGS : "meminjam"
```

---

## 2. Identitas Eksemplar

### 2.1 Dua identitas, dua tujuan

| Kolom | Format | Tujuan | Boleh berubah |
|---|---|---|---|
| `ulid` | `01JQ8Z3K4M5N6P7Q8R9S0T1V2W` (26 char) | Referensi internal, URL API, relasi | **Tidak** |
| `copy_code` | `PIP-EX-0007-0003` (16 char) | QR, stiker, input manual, komunikasi staf | **Tidak** |
| `copy_seq` | integer 1..9999 | Counter per judul untuk generator | Tidak |
| `id` | BIGINT auto increment | PK internal DB | Tidak |

### 2.2 Format `copy_code`

```
PIP-EX-0007-0003
│      │    └── urutan salinan dalam judul (0001..9999)
│      └─────── urutan judul (diambil dari books.id, 4 digit)
└────────────── prefix tetap
```

- Panjang tetap 16 karakter → QR version 2–3, tetap terbaca pada label 80×50 mm.
- Regex kanonik: `^PIP-EX-\d{4}-\d{4}$`.
- Normalisasi input manual: `trim` → uppercase → buang spasi/underscore → jika hanya `0007-0003` tambahkan prefix.
- **Tidak memakai ULID di QR** (ADR-001/ADR-010): 33 karakter memaksa modul QR lebih padat dan tidak terbaca manusia saat stiker rusak sebagian.

### 2.3 Pembangkitan kode

```
generate(Book $book):
  ulid        = (string) Str::ulid()
  copy_seq    = (max(copy_seq) for book_id) + 1        # dihitung di dalam lock
  copy_code   = sprintf('PIP-EX-%04d-%04d', book->id, copy_seq)
```

Aturan:

| ID | Aturan |
|---|---|
| R-ID01 | Generator **wajib** berjalan di dalam `DB::transaction` dengan `Book::whereKey()->lockForUpdate()` agar dua registrasi paralel tidak menghasilkan `copy_seq` sama. |
| R-ID02 | Unique index `(book_id, copy_seq)` + `copy_code` unik menjadi jaring pengaman terakhir. Pelanggaran → `COPY_CODE_CONFLICT` (409). |
| R-ID03 | `copy_code` **tidak pernah dipakai ulang**, termasuk setelah `retired`. |
| R-ID04 | Batas maksimum 9999 eksemplar per judul. Lebih dari itu → tolak dengan pesan yang jelas (bukan truncate). |
| R-ID05 | Jika `books.id > 9999`, `copy_code` memakai 5 digit untuk segmen judul dan panjang menjadi 17; regex resolver harus menerima `^PIP-EX-\d{4,6}-\d{4}$`. |

### 2.4 Penanganan QR rusak / hilang

| Situasi | Tindakan | Data |
|---|---|---|
| Stiker kotor tapi terbaca | Input manual `copy_code` di scanner → verifikasi | tidak berubah |
| Stiker sobek, QR tidak terbaca | Cari eksemplar via judul + `copy_seq` di halaman Detail Buku → "Cetak ulang label" | `label_status` → `printed`, event `label_reprinted` |
| Kode terbaca tetapi milik judul lain | Tolak, tampilkan judul sebenarnya | event `scan_mismatch` (audit) |
| Eksemplar `retired` discan | Tampilkan "eksemplar tidak aktif" + link riwayat | tidak ada mutasi |
| QR palsu / kode tidak ada | `COPY_NOT_FOUND` 404, tanpa membocorkan data | rate limit |

**Aturan R-ID06.** Cetak ulang label **tidak mengubah** `copy_code`. QR identik byte-per-byte untuk kode yang sama.

---

## 3. Tiga Dimensi Ortogonal

```
circulation_status : DI MANA / BAGAIMANA unit berada dalam sirkulasi
condition          : SEBERAPA BAIK fisik unit
label_status       : SEJAUH MANA stiker sudah dipasang
overdue            : TURUNAN dari borrowings.due_date (bukan dimensi unit)
```

**Aturan R-D04.** Ketiga dimensi tidak boleh saling menggantikan. Contoh terlarang: menandai `condition='damaged'` untuk menyatakan buku sedang dipinjam; menandai `circulation_status='maintenance'` untuk menyatakan stiker belum dicetak.

### 3.1 `circulation_status` (6 nilai)

| Nilai | Definisi | Boleh dipinjam | Boleh discan keluar | Tampil di katalog sebagai tersedia |
|---|---|---|---|---|
| `pending_label` | Unit baru terdaftar, belum diverifikasi/berlabel | Tidak | Tidak | Tidak |
| `available` | Ada di rak, siap dipinjam | **Ya** | Ya | **Ya** |
| `on_loan` | Sedang dipinjam; hanya boleh kembali | Tidak | Ya (check-in) | Tidak |
| `maintenance` | Di luar rak: perbaikan/inspeksi/perawatan | Tidak | Tidak (hanya maintenance) | Tidak |
| `lost` | Dinyatakan hilang; masih diinvestigasi/dicari | Tidak | Tidak | Tidak |
| `retired` | **Terminal.** Keluar dari koleksi (rusak berat, hilang permanen, dihapus) | Tidak | Tidak | Tidak |

Catatan:

- `pending_label` ada agar unit hasil registrasi tidak langsung "tersedia" sebelum stiker terpasang dan diverifikasi. Ini menutup risiko buku tanpa identitas beredar.
- **Tidak ada status `reserved`.** Permintaan anggota bukan reservasi dan tidak mengunci eksemplar.
- `lost` bukan terminal: bisa kembali ke `available` (ditemukan) atau lanjut ke `retired`.
- `retired` terminal: seluruh aksi tulis ditolak dengan `COPY_RETIRED` (409).

### 3.2 State transition (diagram)

```mermaid
stateDiagram-v2
    [*] --> pending_label : register
    pending_label --> available : verify_label (label applied)
    pending_label --> maintenance : needs_repair_on_arrival
    pending_label --> retired : reject_on_arrival

    available --> on_loan : checkout
    on_loan --> available : checkin(outcome=returned_good)
    on_loan --> maintenance : checkin(outcome=returned_damaged) / send_to_maintenance
    on_loan --> lost : checkin(outcome=lost)
    on_loan --> lost : report_lost

    maintenance --> available : maintenance_completed_layak
    maintenance --> retired : unrepairable
    maintenance --> lost : not_found_in_workshop

    lost --> available : found
    lost --> retired : declared_lost_permanent

    available --> lost : report_lost
    available --> maintenance : send_to_maintenance
    available --> retired : retire

    retired --> [*]
```

### 3.3 Tabel transisi (otoritatif)

| ID | Dari | Ke | Aksi (service method) | Permission | Alasan/konfirmasi wajib | Event |
|---|---|---|---|---|---|---|
| T-01 | — | `pending_label` | `register` | `copies.create` | — | `registered` |
| T-02 | `pending_label` | `available` | `verifyLabel` | `copies.update` | — | `label_verified` |
| T-03 | `pending_label` | `maintenance` | `sendToMaintenance` | `copies.status.update` | alasan | `maintenance_opened` |
| T-04 | `pending_label` | `retired` | `retire` | `copies.retire` (admin/`book_manager`) | alasan ≥30 char + ketik kode | `retired` |
| T-05 | `available` | `on_loan` | `checkout` (LoanService) | `borrowings.scan` / `borrowings.create` | — | `loaned` |
| T-06 | `on_loan` | `available` | `checkin(outcome=returned_good)` | `borrowings.return` | kondisi wajib | `returned` |
| T-07 | `on_loan` | `maintenance` | `checkin(outcome=returned_damaged)` | `borrowings.return` | kondisi + catatan + foto | `returned` + `maintenance_opened` |
| T-08 | `on_loan` | `lost` | `checkin(outcome=lost)` | `borrowings.return` | catatan + berita acara | `returned` + `marked_lost` |
| T-09 | `available`/`pending_label` | `lost` | `reportLost` | `copies.lost.report` | deklarasi + bukti pencarian | `marked_lost` |
| T-10 | `lost` | `available` | `resolveFound` | `copies.lost.resolve` | kondisi + lokasi | `found` |
| T-11 | `lost` | `retired` | `retire` | `copies.retire` | alasan ≥30 | `retired` |
| T-12 | `available` | `maintenance` | `sendToMaintenance` | `copies.status.update` | alasan | `maintenance_opened` |
| T-13 | `maintenance` | `available` | `completeMaintenance(layak)` | `copies.maintenance.manage` | hasil pemeriksaan | `maintenance_completed` |
| T-14 | `maintenance` | `retired` | `retireFromMaintenance` | `copies.retire` | alasan ≥30 | `retired` |
| T-15 | `available` | `retired` | `retire` | `copies.retire` (admin/`book_manager`) | alasan ≥30 char + konfirmasi ketik kode | `retired` |
| T-16 | `on_loan` | `on_loan` | `renew` (tidak mengubah status) | `borrowings.approve` | — | `loan_extended` |
| T-17 | `on_loan` | `available` | `correctReturn` (admin, 24 jam) | `copies.override` | alasan | `manual_correction` |

**Aturan R-ST01.** Semua transisi **wajib** lewat `CopyStatusService::transition()`; tidak ada penulisan `circulation_status` langsung dari controller.
**Aturan R-ST02.** Transisi yang tidak ada di tabel di atas → `INVALID_TRANSITION` (409) dengan pesan `status_from → status_to tidak diizinkan`.
**Aturan R-ST03.** Setiap transisi menulis tepat satu `book_copy_events` di transaksi yang sama. Gagal menulis event = rollback.
**Aturan R-ST04.** Transisi `retired` bersifat final; `copy_code` tidak boleh dipakai ulang (R-ID03).

### 3.4 `condition` (5 nilai)

| Nilai | Definisi operasional | Layak dipinjam | Tindakan yang disarankan |
|---|---|---|---|
| `excellent` | Seperti baru; halaman lengkap, sampul utuh, tidak ada coretan | Ya | — |
| `good` | Bekas wajar; halaman lengkap, sampul utuh, sedikit tanda baca | Ya | inspeksi rutin |
| `fair` | Usang; sampul longgar/lecet, halaman lengkap, tidak ada bagian lepas | Ya | jadwalkan perbaikan bila makin buruk |
| `poor` | Rusak ringan–sedang; halaman mungkin lepas, sampul terkelupas, masih terbaca | **Tidak** (default) | `maintenance` |
| `damaged` | Rusak berat; isi tidak lengkap/berjamur parah/tidak terbaca | **Tidak** | `maintenance` atau `retire` |

**Aturan CD-01.** Perubahan kondisi **wajib** mencatat `from_condition`, `to_condition`, `reason` (min 5 karakter untuk penurunan), dan `actor`.
**Aturan CD-02.** `poor`/`damaged` **tidak otomatis** mengubah status. Staff memilih tindakan (`maintenance` / `retire`) — mencegah buku hilang diam-diam dari rak.
**Aturan CD-03.** Menaikkan kondisi (`poor → fair`) hanya boleh oleh `book_manager`/`admin` dengan catatan hasil perbaikan.
**Aturan CD-04.** `condition` tidak pernah menjadi `lost`. Kehilangan adalah `circulation_status`.
**Aturan CD-05.** Kondisi diperiksa pada **check-in** (wajib) dan **inspeksi rutin** (opsional, sampel).
**Aturan CD-06.** Eksemplar `poor`/`damaged` tidak boleh dipilih pada checkout; backend menolak dengan `COPY_NOT_LOANABLE` dan menyarankan eksemplar lain.

### 3.5 `label_status` (4 nilai)

| Nilai | Arti | Aksi berikutnya |
|---|---|---|
| `pending` | Belum pernah dicetak | cetak label |
| `printed` | Sudah dicetak, belum ditempel/diverifikasi | tempel & verifikasi scan |
| `applied` | Sudah ditempel dan diverifikasi | siap `available` (bila `pending_label`) |
| `damaged` | Stiker rusak/tidak terbaca | cetak ulang → `printed` |

**Aturan LB-01.** `label_status='applied'` adalah **syarat** transisi `pending_label → available`.
**Aturan LB-02.** Mencetak ulang tidak mengubah `copy_code`; hanya `label_status` + event `label_reprinted`.
**Aturan LB-03.** Verifikasi label dilakukan dengan **scan ulang** kode yang tercetak (bukan checkbox "sudah ditempel").
**Aturan LB-04.** Verifikasi label oleh staf yang berbeda dari pencetak lebih baik, tetapi bukan syarat keras (keterbatasan SDM).

### 3.6 `overdue` — turunan, bukan status unit

| Fakta | Sumber | Catatan |
|---|---|---|
| Terlambat | `borrowings.due_date < today AND status IN ('active','waiting_return')` | Dihitung saat query |
| Denda | `FineCalculatorService` (setting `fine_per_day`, `fine_grace_days`, `max_fine_per_book`) | Sudah ada |
| Efek ke eksemplar | **Tidak ada** | Eksemplar tetap `on_loan` |

**Aturan OD-01.** Tidak ada `circulation_status='overdue'`. ADR-005.
**Aturan OD-02.** Job harian boleh memperbarui `borrowings.status='overdue'` sebagai cache tampilan, tetapi status eksemplar tidak berubah.

---

---

## 3.7 Permintaan Anggota (RQ-*)

Anggota dapat **mengajukan**, staff tetap **memutuskan**. Semua permintaan berstatus belum final sampai staff mengonfirmasi.

| Kemampuan anggota | Efek pada transaksi | Efek pada eksemplar | Konfirmasi staff |
|---|---|---|---|
| Cek kelayakan eksemplar | tidak ada | tidak ada | — |
| Ajukan pinjam **eksemplar tertentu** (scan) | `borrowings` `pending` + `requested_copy_code` (preferensi) | **tidak berubah** | staff memilih/memindai eksemplar saat serah terima |
| Ajukan pinjam **judul** (tombol Detail Buku) | `borrowings` `pending`, tanpa preferensi | tidak berubah | staff memilih eksemplar |
| Ajukan kembali (scan eksemplar miliknya) | status `waiting_return` | tetap `on_loan` | check-in + inspeksi → `available`/`maintenance`/`lost` |
| Ajukan perpanjangan | `extension_requests` pending | tetap `on_loan` | setujui/tolak |
| Batalkan permintaan pinjam | `cancelled` | tidak berubah | — |

| ID | Aturan |
|---|---|
| RQ-01 | Anggota hanya dapat bertindak untuk dirinya sendiri (`member_id` dari token), bukan data anggota lain. |
| RQ-02 | Maksimum **3** permintaan pinjam aktif per anggota; total transaksi aktif tetap dibatasi kuota membership (`getMaxBooksAllowed()`). |
| RQ-03 | Satu judul hanya boleh punya **satu** permintaan aktif per anggota. |
| RQ-04 | Tidak boleh mengajukan bila anggota non-aktif, diblokir denda, atau memiliki denda belum dibayar (aturan `assertCanBorrow` yang sudah ada). |
| RQ-05 | Konfirmasi staff **wajib**; tidak ada peminjaman otomatis dari aplikasi. |
| RQ-06 | **Tidak ada reservasi.** Permintaan anggota tidak mengubah status eksemplar dan tidak mengunci stok. |
| RQ-07 | Pengembalian yang diajukan anggota **tidak** mengubah kondisi atau status eksemplar; hanya staff saat check-in. |
| RQ-08 | Preferensi eksemplar bersifat saran. Bila eksemplar itu sudah dipinjam saat konfirmasi, staff memilih eksemplar lain yang tersedia atau menolak permintaan. |
| RQ-09 | Anggota tidak dapat meminta eksemplar `pending_label`, `maintenance`, `lost`, `retired`, atau kondisi `poor`/`damaged`. |
| RQ-10 | Respons kelayakan hanya memuat data publik (kode, judul, penulis, cover, lokasi, boolean layak + alasan singkat). |

**Aturan RQ-11.** Permintaan `pending` lebih dari **7 hari** dibatalkan otomatis oleh job `CancelStaleBorrowRequests` (hanya membersihkan antrean; stok tidak terpengaruh).
**Aturan RQ-12.** Saat staff mengonfirmasi, sistem memeriksa ulang kuota, denda, dan ketersediaan eksemplar di dalam lock.

---

## 4. Riwayat Eksemplar

### 4.1 Prinsip penyimpanan

| Prinsip | Konsekuensi |
|---|---|
| Append-only | Tidak ada `UPDATE`/`DELETE` pada `book_copy_events` |
| Satu transisi = satu event | Tidak ada event gabungan yang menyembunyikan transisi |
| Snapshot nilai | `from_status`, `to_status`, `from_condition`, `to_condition` disimpan agar tidak bergantung state sekarang |
| Metadata fleksibel | JSON untuk lokasi, foto, hasil inspeksi, `borrowing_id` |
| Tidak menggandakan tabel lain | Peminjaman tetap di `borrowings`; event hanya **referensi** (`metadata.borrowing_id`) |

### 4.2 Daftar `event_type` kanonik

| `event_type` | Kapan | `metadata` wajib |
|---|---|---|
| `registered` | Registrasi unit | `batch`, `quantity`, `source` |
| `updated` | Edit field whitelist | `changed` (map before/after) |
| `location_changed` | Pindah rak | `from_location_id`, `to_location_id` |
| `condition_changed` | Perubahan kondisi | `reason`, `inspection_id?` |
| `label_printed` | Cetak pertama | `label_format`, `printer` |
| `label_reprinted` | Cetak ulang | `reason` |
| `label_verified` | Verifikasi tempel | `verified_by` |
| `borrow_requested` | Anggota mengajukan pinjam | `borrowing_id`, `preferred_copy_code?` |
| `request_cancelled` | Permintaan dibatalkan/kedaluwarsa | `borrowing_id`, `cause` |
| `return_requested` | Anggota mengajukan kembali | `borrowing_id` |
| `extension_requested` | Anggota mengajukan perpanjangan | `borrowing_id`, `extension_request_id` |
| `loaned` | Checkout | `borrowing_id`, `loan_batch_id`, `member_id` |
| `returned` | Check-in | `borrowing_id`, `outcome`, `condition_observed`, `photos[]` |
| `loan_extended` | Perpanjangan | `borrowing_id`, `days`, `new_due_date` |
| `renewed` | Perpanjangan via approval | `extension_request_id` |
| `inspected` | Hasil inspeksi | `inspection_session_id`, `result`, `condition_observed` |
| `maintenance_opened` | Masuk perbaikan | `maintenance_id`, `reason` |
| `maintenance_updated` | Progres perbaikan | `maintenance_id`, `status` |
| `maintenance_completed` | Selesai perbaikan | `maintenance_id`, `action`, `layak` |
| `marked_lost` | Hilang | `cause`, `borrowing_id?` |
| `found` | Ditemukan | `found_at`, `condition_observed` |
| `retired` | Keluar koleksi | `reason`, `approved_by` |
| `scan_mismatch` | QR tidak cocok konteks | `expected`, `scanned`, `mode` |
| `manual_correction` | Koreksi admin | `before`, `after`, `reason` |

**Aturan RH-01.** Riwayat yang ditampilkan ke staf = `book_copy_events` + data transaksi terkait (`borrowings`, `fine_cases`, `copy_maintenance`). Tidak ada duplikasi isi transaksi ke dalam event.
**Aturan RH-02.** Riwayat yang ditampilkan ke anggota **hanya** transaksi miliknya (judul, tanggal, status, `copy_code` bila ada). Tidak ada nama peminjam lain, catatan internal, foto inspeksi.
**Aturan RH-03.** Retensi event = permanen (selama data eksemplar ada). Foto bukti mengikuti kebijakan retensi terpisah (GAP-08).

---

## 5. Aturan Peminjaman (BL-*)

| ID | Aturan |
|---|---|
| BL-01 | Satu baris `borrowings` = satu eksemplar (`book_copy_id`). Multi-item = beberapa baris dengan `loan_batch_id` sama, dibuat dalam satu transaksi all-or-nothing. |
| BL-02 | Eksemplar harus `available` dan `condition IN (excellent, good, fair)` saat checkout. |
| BL-03 | Unique `active_copy_id` menjamin satu eksemplar hanya punya satu transaksi aktif. Pelanggaran → `COPY_ALREADY_ON_LOAN` (409). |
| BL-04 | Batas jumlah pinjaman anggota memakai logika yang sudah ada (`Member::getMaxBooksAllowed()`), dihitung di dalam lock. |
| BL-05 | Anggota dengan denda belum dibayar / `is_blocked_by_fine` tidak boleh checkout (sudah ada di `LoanService::assertCanBorrow`). |
| BL-06 | Anggota tidak boleh meminjam **dua salinan judul yang sama** dalam satu batch (aturan lama dipertahankan, dicek per `book_id`). |
| BL-07 | Check-in wajib memilih `outcome`: `returned_good`, `returned_damaged`, `lost`. |
| BL-08 | `returned_damaged` **tidak** otomatis membuat denda nominal; staff memutuskan (konsisten dengan `FineCalculatorService` saat ini). |
| BL-09 | Perpanjangan tidak mengubah `book_copy_id` dan tidak mengubah status eksemplar. |
| BL-10 | Transaksi lama (tanpa `book_copy_id`) tetap dapat dikembalikan; check-in mencatat `copy_code=null` dan tidak mengubah eksemplar. |
| BL-11 | Pembatalan (`cancelled`) transaksi yang belum aktif tidak mengubah eksemplar (belum ada eksemplar yang dialokasikan). |
| BL-12 | Permintaan pinjam anggota membuat transaksi `pending`; `requested_copy_code` hanya **preferensi**, bukan alokasi (RQ-06, ADR-019). |
| BL-13 | `book_copy_id` diisi **hanya** saat staff mengonfirmasi (checkout), bukan saat anggota mengajukan. |
| BL-14 | Saat konfirmasi, eksemplar yang dipilih harus `available`, milik `book_id` yang diminta, dan lolos aturan kondisi. |
| BL-15 | Konfirmasi staff memakai lock dan memeriksa ulang kuota, denda, dan ketersediaan eksemplar (RQ-12). |
| BL-16 | Bila eksemplar preferensi tidak tersedia, staff memilih eksemplar lain atau menolak; **tidak ada reservasi** dan tidak ada antrean otomatis. |
| BL-17 | Permintaan kembali (`waiting_return`) tidak mengubah status eksemplar; hanya check-in staff yang mengubahnya. |
| BL-18 | Perpanjangan yang diajukan anggota mengikuti `extension_requests`; tidak mengubah `book_copy_id` maupun status eksemplar. |
| BL-19 | Anggota tidak dapat mengonfirmasi, menolak, atau mengubah kondisi; seluruh aksi tersebut milik staff. |

### 5.1 Alokasi eksemplar pada checkout

```
checkout(batch):
  begin transaction
  lock member (1 query)
  for each requested book_id (urut naik untuk hindari deadlock):
     candidate = book_copies
                 where book_id = ?
                   and circulation_status = 'available'
                   and condition in ('excellent','good','fair')
                 order by copy_seq asc
                 limit 1
                 for update skip locked     # MySQL 8
     if none -> request copy_code manual dari staf, atau tolak batch
     set candidate = 'on_loan'
  insert borrowings rows (loan_batch_id sama)
  write events 'loaned'
  update books.stock cache
  commit
```

**Aturan BL-12.** `SKIP LOCKED` dipakai agar dua kasir paralel mengambil eksemplar berbeda, bukan menunggu. Bila MySQL < 8, gunakan `lockForUpdate` biasa (lebih lambat, tetap benar).
**Aturan BL-13.** Staf **selalu bisa** memilih `copy_code` spesifik (scan) untuk menggantikan auto-pick.

---

## 6. Workflow Operasional

Format tiap workflow: aktor · prasyarat · langkah · aturan · DB · API · permission · audit · error · acceptance.

### WF-01 Registrasi Eksemplar

| Aspek | Isi |
|---|---|
| Aktor | `book_manager`, `admin` |
| Prasyarat | `books` ada; `locations` minimal `UNASSIGNED` |
| Langkah | 1) Buka Detail Buku → "Tambah Eksemplar". 2) Pilih jumlah (1–20 per aksi UI; API maks 100). 3) Set lokasi, kondisi awal, sumber pengadaan (opsional). 4) Submit. 5) Sistem membuat N unit + `copy_code`. 6) Tampilkan hasil + tombol "Cetak label". |
| Aturan | R-ID01..R-ID05; unit baru selalu `pending_label`; `label_status='pending'` |
| DB | INSERT `book_copies` (N baris) + event `registered` per unit; update cache `books.stock` |
| API | `POST /api/copies` (single), `POST /api/copies/bulk` (quantity), `GET /api/books/{book}/copies` |
| Permission | `copies.create` |
| Audit | `transaction_audit_logs`: `copy.registered` (batch: satu log + `metadata.codes[]`) |
| Error | `BOOK_NOT_FOUND` 404, `COPY_SEQ_EXHAUSTED` 409, `COPY_CODE_CONFLICT` 409, validasi 422 |
| Acceptance | N unit muncul di daftar dengan kode berurutan tanpa duplikat; `books.stock` bertambah N; QR dapat diunduh |

### WF-02 Pembuatan Identitas & QR

| Aspek | Isi |
|---|---|
| Aktor | sistem |
| Prasyarat | unit terdaftar |
| Langkah | `ulid` + `copy_code` dibuat saat insert; QR digenerate on-demand dari `copy_code` |
| Aturan | QR **tidak** menyimpan status/kondisi/token (ADR-010); QR dirender server atau client dari string yang sama |
| DB | tidak ada tabel QR; `label_status` saja |
| API | `GET /api/copies/{copy}/qr` → `{payload, svg?}` |
| Error | `COPY_NOT_FOUND` 404 |
| Acceptance | QR yang dirender server dan client identik secara isi; scan menghasilkan `copy_code` yang sama |

### WF-03 Pencetakan Label

Lihat `07-QR-LABEL-AND-OPERATIONAL-DESIGN.md` (layout, ukuran, batch, reprint).

| Aspek | Isi |
|---|---|
| Aktor | `book_manager`, `admin` |
| Prasyarat | unit ada, `label_status IN (pending, damaged)` ATAU pilih paksa reprint |
| Langkah | Pilih unit → preview → print (browser) → tandai `printed` |
| API | `GET /api/copies/labels?codes[]=`, `POST /api/copies/labels/mark-printed` |
| Permission | `copies.label.print` |
| Audit | `copy.label_printed` / `copy.label_reprinted` |
| Acceptance | 8 label/A4 presisi 80×50 mm; setelah print status berubah dan muncul filter "Belum ditempel" |

### WF-04 Verifikasi Label

| Aspek | Isi |
|---|---|
| Aktor | `book_manager`, `admin` |
| Langkah | Scanner mode "Verifikasi Label" → scan → tampil unit + tombol "Stiker terpasang" → `label_status=applied` → jika `pending_label` maka `available` |
| Error | QR tidak dikenal; kode milik judul lain; sudah `applied` (idempotent, tampil "sudah diverifikasi") |
| Acceptance | Unit tanpa verifikasi tidak bisa dipinjam (`COPY_NOT_LOANABLE`) |

### WF-05 Peminjaman (Checkout) — multi-item

| Aspek | Isi |
|---|---|
| Aktor | `kasir` |
| Prasyarat | anggota aktif, tidak diblokir denda, kuota tersedia |
| Langkah | 1) Cari anggota (scan kartu/nomor). 2) Scan eksemplar berulang → keranjang. 3) Review keranjang. 4) Konfirmasi → satu batch. 5) Cetak/salin bukti pinjam. |
| Aturan | BL-01..BL-07, BL-12, BL-13; semua item harus valid atau seluruh batch ditolak |
| DB | `borrowings` N baris (`loan_batch_id`), `book_copies` → `on_loan`, event `loaned`, cache stok |
| API | `POST /api/borrowings/checkout`, `POST /api/borrowings/scan-borrow` (legacy, diperluas) |
| Permission | `borrowings.create` + (`borrowings.approve` untuk auto-confirm) |
| Audit | `borrowing.batch_created` (satu) + event per unit |
| Error | `COPY_ALREADY_ON_LOAN` 409, `COPY_NOT_LOANABLE` 422, `MEMBER_LIMIT_REACHED` 422, `BATCH_PARTIAL_INVALID` 422 (tidak ada yang tersimpan) |
| Acceptance | 3 buku berbeda → 1 batch, 3 baris, 3 eksemplar `on_loan`; scan ganda eksemplar sama tidak menambah item |

### WF-05b Permintaan Peminjaman oleh Anggota

| Aspek | Isi |
|---|---|
| Aktor | anggota (mobile) |
| Prasyarat | anggota aktif, tidak diblokir denda, kuota tersedia, eksemplar layak |
| Langkah | 1) Scan stiker atau buka Detail Buku. 2) Sistem menampilkan kelayakan. 3) Tekan "Ajukan Pinjam" (per eksemplar) atau "Pinjam Sekarang" (per judul). 4) Transaksi dibuat `pending`; eksemplar **tidak berubah** (preferensi dicatat pada `requested_copy_code`). 5) Anggota datang ke meja; staff memindai eksemplar dan mengonfirmasi. |
| Aturan | RQ-01..RQ-12, BL-12..BL-16 |
| DB | `borrowings` (`pending`, `requested_copy_code?`, `source='mobile'`), event `borrow_requested` |
| API | `POST /api/mobile/copies/eligibility`, `POST /api/mobile/borrowings/request` |
| Permission | `active-member` (mobile) |
| Audit | channel `mobile`, `borrowing.requested` |
| Error | `REQUEST_LIMIT_REACHED` 422, `COPY_NOT_LOANABLE` 422, `MEMBER_HAS_FINES` 422, `ALREADY_REQUESTED_TITLE` 409 |
| Acceptance | Permintaan tidak pernah menjadi `active` tanpa aksi staff; tidak ada eksemplar yang terkunci oleh permintaan; eksemplar dipilih staff saat serah terima |

### WF-06 Pengembalian (Check-in) + inspeksi wajib

| Aspek | Isi |
|---|---|
| Aktor | `kasir` |
| Prasyarat | transaksi aktif/overdue/waiting_return |
| Langkah | 1) Scan eksemplar. 2) Sistem tampilkan transaksi + jatuh tempo + denda berjalan. 3) **Form kondisi wajib**: hasil (`returned_good/returned_damaged/lost`), kondisi fisik, catatan, foto (bila rusak/hilang). 4) Konfirmasi. 5) Sistem hitung denda, tutup transaksi, tentukan status eksemplar. |
| Aturan | BL-07..BL-10; `returned_good` → `available`; `returned_damaged` → `maintenance` + kasus pemeliharaan; `lost` → `lost` + denda kehilangan |
| DB | `borrowings` (status, return_date, outcome, book_condition, received_by), `fine_cases` (+`book_copy_id`), `book_copies`, event `returned`, cache stok |
| API | `POST /api/borrowings/{id}/checkin`, `POST /api/borrowings/scan-return` (diperluas) |
| Permission | `borrowings.return` |
| Audit | `borrowing.returned` + event per unit |
| Error | `COPY_NOT_ON_LOAN` 409, `RETURN_CONDITION_REQUIRED` 422, `DOUBLE_RETURN` 409 (idempotent bila `Idempotency-Key` sama) |
| Acceptance | Tidak ada satu pun jalur pengembalian yang menghasilkan `available` tanpa `outcome=returned_good` |

### WF-06b Permintaan Pengembalian oleh Anggota

| Aspek | Isi |
|---|---|
| Aktor | anggota (mobile) → staff (check-in) |
| Langkah | 1) Anggota scan eksemplar miliknya. 2) Tekan "Ajukan Kembali". 3) Transaksi menjadi `waiting_return`; eksemplar tetap `on_loan`. 4) Anggota menyerahkan buku; staff check-in + inspeksi kondisi. |
| Aturan | RQ-07, BL-17; hanya transaksi milik anggota |
| API | `POST /api/mobile/borrowings/{borrowing}/request-return` |
| Error | `BORROWING_NOT_FOUND` 404, `NOT_YOUR_BORROWING` 403, `INVALID_STATE` 409 |
| Acceptance | Status eksemplar tidak berubah sebelum check-in; staff melihat permintaan di antrean konfirmasi |

### WF-07 Pemeriksaan Kondisi (ad-hoc per unit)

| Aspek | Isi |
|---|---|
| Aktor | `book_manager`, `admin`, `kasir` (untuk unit di meja) |
| Langkah | Dari Detail Eksemplar → "Periksa Kondisi" → form singkat → simpan |
| Aturan | Jika kondisi berubah, event `condition_changed`; bila makin buruk ≥ `poor`, tawarkan "Kirim ke pemeliharaan" |
| API | `POST /api/copies/{copy}/condition` |
| Permission | `copies.condition.update` |
| Error | `COPY_RETIRED` 409, `CONDITION_REASON_REQUIRED` 422 |
| Acceptance | Kondisi dan alasan tersimpan; riwayat menampilkan perubahan + aktor |

### WF-08 Perpanjangan

| Aspek | Isi |
|---|---|
| Aktor | anggota mengajukan; `kasir` menyetujui |
| Aturan | tidak mengubah status eksemplar; batas perpanjangan mengikuti `extension_requests` yang ada |
| API | `POST /api/borrowings/{id}/extend`, `POST /api/extensions/{id}/approve`, mobile `POST /mobile/borrowings/{id}/extend` |
| Acceptance | `due_date` berubah, `copy_code` tetap, status eksemplar tetap `on_loan` |

### WF-08b Permintaan Perpanjangan oleh Anggota

| Aspek | Isi |
|---|---|
| Aktor | anggota (mobile) → staff |
| Langkah | Dari Riwayat atau hasil scan eksemplar miliknya → "Ajukan Perpanjangan" → isi alasan → `extension_requests` pending → staff setujui/tolak. |
| Aturan | batas perpanjangan mengikuti konfigurasi yang ada; eksemplar tetap `on_loan`; `copy_code` tampil agar anggota yakin buku mana yang diperpanjang |
| API | `POST /api/mobile/borrowings/{borrowing}/extend` (existing) |
| Acceptance | `due_date` berubah setelah disetujui; status eksemplar tidak berubah; riwayat menampilkan permintaan |

### WF-09 Inspeksi Rutin (stock opname)

| Aspek | Isi |
|---|---|
| Aktor | `admin` membuat sesi; `book_manager` menjalankan |
| Langkah | 1) Buat sesi (scope: semua/kategori/lokasi). 2) Mulai. 3) Scan eksemplar berurutan. 4) Sistem catat `found/not_found` + kondisi + lokasi aktual. 5) Selesaikan sesi → ringkasan. 6) Unit `not_found` 2 sesi berturut → `needs_investigation=true`. |
| Aturan | Satu scan satu unit per sesi (unique `(session, copy)`); scan ganda = update, bukan baris baru |
| DB | `inspection_sessions`, `copy_inspections`, event `inspected`, `last_inspected_at` |
| API | `POST /api/inspection-sessions`, `POST /{id}/start`, `POST /{id}/scan`, `POST /{id}/complete` |
| Permission | `copies.inspection.manage` (buat), `copies.inspection.run` (jalankan) |
| Error | `SESSION_ALREADY_COMPLETED` 409, `COPY_OUT_OF_SCOPE` 422, `SCAN_DUPLICATE` 200 idempotent |
| Acceptance | Tidak ada perubahan status eksemplar otomatis dari inspeksi (kecuali flag investigasi) |

### WF-10 Pemeliharaan

| Aspek | Isi |
|---|---|
| Aktor | `book_manager` |
| Langkah | 1) Dari check-in/inspeksi/detail → "Buat kasus pemeliharaan". 2) Unit → `maintenance`. 3) Catat tindakan/vendor/biaya. 4) Selesai → pemeriksaan akhir → `available` atau `retired`. |
| Aturan | Hanya satu kasus terbuka per unit (dijaga service); `action=retire` wajib dalam satu transaksi dengan `retired` |
| DB | `copy_maintenance`, event `maintenance_*` |
| API | `GET/POST /api/maintenance`, `PUT /api/maintenance/{id}`, `POST /{id}/complete` |
| Permission | `copies.maintenance.view`, `copies.maintenance.manage` |
| Acceptance | Unit tidak dapat dipinjam selama kasus terbuka; biaya tercatat di laporan |

### WF-11 Kehilangan (Lost)

| Aspek | Isi |
|---|---|
| Aktor | `kasir` (dari check-in), `book_manager` (dari rak) |
| Langkah | Lapor hilang: isi `declaration` (≥20 char) + `search_evidence` + `declared_by` → unit `lost`, `lost_reported_at`, event `marked_lost`. Bila ada transaksi aktif → denda kehilangan. |
| Aturan | **Tidak ada foto buku** untuk kehilangan (ADR-020); bukti = berita acara + hasil pencarian/inspeksi + bukti penggantian (opsional). Tidak otomatis retire. |
| API | `POST /api/copies/{copy}/report-lost` |
| Acceptance | `books.stock` turun (cache); katalog menghitung ulang; berita acara tersimpan dan dapat ditelusuri admin |

### WF-12 Penemuan Kembali (Found)

| Aspek | Isi |
|---|---|
| Aktor | `book_manager`, `admin` |
| Langkah | Dari daftar `lost` → "Ditemukan" → isi kondisi & lokasi → `available` atau `maintenance` |
| Aturan | Wajib verifikasi `copy_code` fisik = kode sistem |
| API | `POST /api/copies/{copy}/resolve-found` |
| Acceptance | Event `found` + kondisi tercatat; tidak menghapus riwayat hilang |

### WF-13 Retirement

| Aspek | Isi |
|---|---|
| Aktor | `admin`, `book_manager` (keputusan D-03) |
| Langkah | Detail eksemplar → "Keluarkan dari koleksi" → alasan ≥30 karakter + konfirmasi ketik `copy_code` |
| Aturan | Terminal; tidak ada transaksi aktif; `copy_code` tidak dipakai ulang; admin menerima notifikasi bila dilakukan `book_manager` |
| API | `POST /api/copies/{copy}/retire` |
| Permission | `copies.retire` (admin + `book_manager`) |
| Audit | event `retired` + `transaction_audit_logs` `copy.retired` |
| Acceptance | Unit hilang dari pilihan pintar/pinjam, tetap terlihat di riwayat & laporan; stok turun |

### WF-14 Cetak Ulang Label

| Aspek | Isi |
|---|---|
| Aktor | `book_manager` |
| Langkah | Dari detail/label → "Cetak ulang" → pilih alasan (rusak/hilang/permintaan) → print → verifikasi |
| Aturan | QR sama; `label_status` `printed` (dari `damaged`) |
| API | `POST /api/copies/{copy}/label/reprint`, `POST /api/copies/labels/mark-printed` |
| Acceptance | Dua cetakan menghasilkan payload identik; tidak ada `copy_code` baru |

### WF-15 Rekonsiliasi Stok

Lihat `07` §9 dan `03` §11. Aktor admin; membandingkan `books.stock` dengan jumlah `book_copies`, menampilkan selisih, dan menerapkan koreksi **hanya setelah** verifikasi fisik.

---

## 7. Multi-item Borrowing

**Aturan LB-14.** `loan_batch_id` = ULID, dibuat sekali per checkout, disimpan di setiap baris `borrowings`.
**Aturan LB-15.** Status baris dapat berbeda (satu dikembalikan, satu masih aktif). Batch **tidak** punya status sendiri.
**Aturan LB-16.** UI menampilkan batch sebagai satu grup di halaman transaksi, dengan kemampuan check-in per item.
**Aturan LB-17.** Pembatalan batch hanya untuk baris yang belum `active` (`pending`); jika satu baris sudah `active`, pembatalan harus per item.

---

## 8. Matriks Konflik Aturan (penyelesaian)

| Konflik | Penyelesaian |
|---|---|
| `stock` vs jumlah eksemplar | Eksemplar menang; `stock` cache |
| `book_condition` (transaksi) vs `condition` (unit) | Keduanya disimpan: transaksi = snapshot saat itu, unit = kondisi terkini |
| Permintaan vs stok | Permintaan tidak mengunci stok; konfirmasi staff selalu memeriksa ketersediaan terkini |
| `lost` vs `retired` | `lost` dapat kembali; `retired` final |
| QR judul lama vs QR eksemplar | Resolver menerima keduanya; QR baru selalu eksemplar |
| Cek stok mobile vs stok backend | Mobile hanya menampilkan `copies_availability.available` dari backend |
| Denda per transaksi vs per eksemplar | `fine_cases.book_copy_id` nullable; denda lama tetap valid |

---

## 9. Ringkasan Aturan yang Harus Diuji

| Kelompok | Aturan wajib diuji |
|---|---|
| Identitas | R-ID01, R-ID03, R-ID05 |
| Status | R-ST01..R-ST04, T-01..T-17 |
| Kondisi | CD-01..CD-06 |
| Label | LB-01..LB-04 |
| Sirkulasi | BL-01..BL-19 |
| Permintaan anggota | RQ-01..RQ-12 |
| Riwayat | RH-01..RH-03 |
| Overdue | OD-01..OD-02 |

Daftar test konkret: `09-TESTING-AND-ACCEPTANCE-CRITERIA.md`.
