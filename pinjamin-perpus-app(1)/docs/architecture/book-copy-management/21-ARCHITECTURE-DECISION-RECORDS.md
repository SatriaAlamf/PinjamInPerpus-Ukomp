# 21 — ARCHITECTURE DECISION RECORDS

Status: **DESIGN ONLY.**
Format: **Context → Decision → Consequences → Alternatives rejected.**
ADR bersifat mengikat implementasi. Mengubah ADR = mengubah desain, bukan sekadar detail kode.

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

---

## ADR-001 — Identitas Ganda: ULID Internal + `copy_code` Manusiawi

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `06-DATABASE-ARCHITECTURE.md` §3.2, `14-QR-AND-STICKER-SPECIFICATION.md` §3

### Context

Setiap eksemplar fisik butuh identitas yang:
1. tidak pernah berubah (dicetak di stiker),
2. bisa dibaca manusia dan diketik manual bila QR rusak,
3. tidak mudah ditebak dari endpoint publik,
4. cukup pendek agar QR tetap terbaca pada stiker 80×50 mm.

Kode aktual memakai auto-increment `id` untuk buku (`books.id`) dan QR memuat `{"type":"book","id":7}`.

### Decision

Simpan **dua** identitas pada `book_copies`:

| Kolom | Format | Panjang | Dipakai untuk |
|---|---|---|---|
| `ulid` | ULID | 26 | referensi internal, relasi, JSON API |
| `copy_code` | `PIP-EX-{4digit}-{4digit}` | 16 | QR, stiker, input manual, komunikasi |

Keduanya **imutabel**. `copy_code` tidak pernah di-`UPDATE`.

### Consequences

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

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hanya `id` auto-increment | QR terlalu pendek/mudah ditebak; tidak ada makna visual |
| Hanya ULID | 26 karakter → QR padat → sering gagal di kamera murah |
| UUID v4 | 36 karakter, sama masalahnya dengan ULID tapi lebih panjang |
| Kode acak 8 karakter | Tidak bisa diprediksi artinya, sulit didikte, rawan tabrakan |
| `copy_code` = ISBN + urutan | ISBN tidak unik/tidak selalu ada (C-01) |
| Kode berbasis lokasi rak | Lokasi berubah; kode tidak boleh berubah |

### Catatan implementasi

- `CopyCodeGenerator` bertanggung jawab atas keduanya.
- Bila `GAP-02` memutuskan format lain, hanya generator yang berubah — skema tidak.

---

## ADR-002 — Tiga Dimensi Ortogonal: Status Sirkulasi, Kondisi, Label

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `05-BOOK-COPY-LIFECYCLE.md` §1

### Context

Sistem lama memakai `borrowings.book_condition` dengan enum `good, fair, poor, damaged, lost` (`2026_02_23_000004_update_book_condition_enum.php`). Satu kolom mencampur:

- kondisi fisik (`good`, `poor`),
- status kehilangan (`lost`),
- dan tidak bisa menyatakan "sedang dipinjam".

Akibatnya tidak mungkin menjawab "eksemplar ini sedang dipinjam **dan** kondisinya buruk".

### Decision

Pisahkan menjadi tiga kolom independen pada `book_copies`:

| Kolom | Nilai | Sifat |
|---|---|---|
| `circulation_status` | `pending_label, available, reserved, on_loan, maintenance, lost, retired` | eksklusif |
| `condition` | `excellent, good, fair, poor, damaged` | ortogonal |
| `label_status` | `pending, printed, applied, damaged` | siklus sendiri |

`borrowings.book_condition` **dipertahankan** untuk kompatibilitas, tetapi nilainya diturunkan dari `condition_in`.

### Consequences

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

### Pemetaan data lama

| `book_condition` lama | `condition` baru |
|---|---|
| `good` | `good` |
| `fair` | `fair` |
| `poor` | `poor` |
| `damaged` | `damaged` |
| `lost` | `NULL` (tidak diketahui) |

> **Amandemen (review):** `lost` **tidak pernah** masuk `condition_in` pada alur baru. Saat pengembalian, gunakan `outcome = 'lost'`; `condition_in` harus `NULL`. Lihat ADR-011.

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Satu kolom `status` gabungan | Persis masalah yang sedang diperbaiki |
| Tambah `is_lost` boolean pada `condition` | Tetap mencampur; `lost` bukan kondisi |
| Pisah tabel `copy_conditions` (histori) | Histori sudah ada di `book_copy_events`; kolom terkini cukup |
| Pakai `borrowings.book_condition` saja | Tidak bisa menyatakan status eksemplar di luar peminjaman |

---

## ADR-003 — `loan_batch_id` Menggantikan Tabel `loan_items`

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `03-BUSINESS-REQUIREMENTS.md` BR-CIRC-02, `06-DATABASE-ARCHITECTURE.md` §4.2

### Context

Requirement BR-CIRC-02: satu transaksi peminjaman bisa berisi beberapa eksemplar (staff memindai 3 buku untuk satu member).

Model saat ini: satu baris `borrowings` = satu `book_id`. Untuk multi-item ada dua pilihan: tabel pivot, atau kelompokkan baris yang sudah ada.

### Decision

Tambahkan `borrowings.loan_batch_id CHAR(26) NULL`. Baris yang dibuat dalam satu transaksi berbagi `loan_batch_id` yang sama (ULID).

Tidak ada tabel `loan_items`.

### Consequences

**Positif:**
- Nol tabel baru; nol join baru untuk laporan yang sudah ada.
- Setiap eksemplar tetap punya baris `borrowings` sendiri → denda, jatuh tempo, dan status per eksemplar tetap independen.
- Laporan lama (`ReportController`) tidak perlu diubah.
- Rollback batch = hapus/ batalkan baris dengan `loan_batch_id` sama.

**Negatif:**
- Tidak ada constraint DB yang menjamin konsistensi batch (semua baris harus punya `member_id` sama).
- Butuh validasi aplikasi: `loan_batch_id` hanya dikelompokkan bila `member_id` sama.
- "Satu transaksi" bukan entitas ber-PK; tidak bisa direferensikan FK.

**Netral:**
- `loan_batch_id` nullable → data lama tetap valid.

### Aturan implementasi

| # | Aturan |
|---|---|
| BT-1 | `loan_batch_id` dihasilkan sekali per `POST /staff/scan/checkout` |
| BT-2 | Semua baris dalam batch wajib `member_id` sama |
| BT-3 | Semua baris dibuat dalam satu `DB::transaction` |
| BT-4 | Pembatalan batch memakai `loan_batch_id`, bukan id individual |
| BT-5 | Batch dengan 1 item tetap diberi `loan_batch_id` (konsisten) |

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tabel `loan_items` (header-detail) | Butuh migrasi data `borrowings` → 2 tabel; memecah semua query laporan |
| `parent_borrowing_id` | Semantik ambigu (baris mana yang induk?) |
| JSON array `book_copy_ids` di satu baris | Tidak bisa di-index, tidak bisa di-FK, sulit diquery |
| Satu baris per eksemplar tanpa pengelompokan | Tidak bisa membatalkan satu transaksi sebagai unit |

> Bila kelak dibutuhkan entitas "transaksi" yang bisa direferensikan (mis. untuk struk bernomor), tambahkan tabel `loan_batches` yang hanya menyimpan metadata (id, member_id, processed_by, created_at) dan ubah `loan_batch_id` menjadi FK. Itu migrasi aditif.

---

## ADR-004 — `books.stock` Menjadi Cache Turunan

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `06-DATABASE-ARCHITECTURE.md` §5, `17-PERFORMANCE-AND-SCALABILITY.md` §3

### Context

`books.stock` saat ini adalah **sumber kebenaran** (`Book::getAvailableStockAttribute()` baris 96-99). Setelah ada `book_copies`, kebenaran pindah ke tabel eksemplar.

Namun `stock` dan `available_stock` dipakai oleh:

- `BookController::index/show`
- `Mobile\CatalogController`
- `web-staff-vite` (`BooksView`, `BookEditorView`, `ReportsView`, `TransactionsView`)
- `BorrowingController::store()` baris 141

Menghapus kolom = breaking change di tiga klien.

### Decision

`books.stock` **tetap ada**, tetapi berubah menjadi **cache turunan** yang dipelihara `BookCopyObserver`.

```
stock            = COUNT(book_copies WHERE circulation_status != 'retired')
borrowed_count   = COUNT(book_copies WHERE circulation_status IN ('on_loan','reserved'))
available_stock  = COUNT(book_copies WHERE circulation_status = 'available')
```

Observer selalu **menghitung ulang absolut**, tidak pernah `increment`/`decrement`.

Command `books:recalculate-stock` untuk rekonsiliasi.

### Consequences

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

### Mitigasi drift

| # | Mitigasi |
|---|---|
| D-1 | Observer selalu hitung ulang absolut |
| D-2 | Command rekonsiliasi harian 02:00 |
| D-3 | Health check melaporkan `cache_mismatch_books` |
| D-4 | Test I-15..I-20 memverifikasi setiap perubahan |
| D-5 | Bulk memakai `withoutEvents` + satu rekalkulasi |

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hapus `books.stock` | Breaking change 3 klien; tidak perlu sekarang |
| Hitung `available_stock` on-the-fly | N+1; `scopeAvailable` sudah jadi masalah |
| Cache di Redis | Infrastruktur baru untuk masalah yang bisa diselesaikan kolom DB |
| View MySQL `book_stock_view` | Tidak bisa di-`UPDATE`, Eloquent jadi rumit |
| Trigger MySQL | Sulit di-debug, tidak terlihat di kode aplikasi |

---

## ADR-005 — `overdue` Diturunkan dari `due_date`, Bukan Status Tersimpan

**Status:** Accepted (dengan kompromi)
**Tanggal:** 2026-11-15
**Konteks dokumen:** `05-BOOK-COPY-LIFECYCLE.md` §5

### Context

`borrowings.status` enum memuat `overdue` (`2026_02_22_000001_update_borrowings_status_enum.php`). Nilai ini harus di-`UPDATE` oleh scheduler. Bila scheduler mati, data menjadi basi.

`Borrowing::getIsOverdueAttribute()` sudah menghitung dari `due_date` (baris 108-115), sehingga ada **dua sumber kebenaran**.

### Decision

- **Sumber kebenaran:** `due_date < today` (dihitung).
- **Nilai enum `overdue` dipertahankan** untuk kompatibilitas klien & laporan, diperbarui oleh `borrowings:mark-overdue`.
- Endpoint baru **tidak** boleh mempercayai `status = 'overdue'`; selalu hitung ulang.
- `BookCopy` **tidak** punya status `overdue`. Overdue adalah properti peminjaman, bukan eksemplar.

### Consequences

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

### Aturan

| # | Aturan |
|---|---|
| O-1 | Endpoint baru menghitung overdue dari `due_date` |
| O-2 | Scheduler tetap berjalan agar laporan konsisten |
| O-3 | `BookCopy` tidak punya nilai `overdue` |
| O-4 | Denda keterlambatan selalu dihitung dari `due_date`, tidak dari `status` |

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hapus nilai `overdue` dari enum | Breaking change; klien mobile memetakan nilai ini |
| Simpan `overdue` sebagai status eksemplar | Menciptakan status yang butuh reset manual |
| Hanya pakai status tersimpan | Basi bila scheduler mati |
| Trigger MySQL untuk update overdue | Sulit di-debug; tetap butuh scheduler |

---

## ADR-006 — Cetak Label: Browser Print Dulu, PDF Server Nanti

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `14-QR-AND-STICKER-SPECIFICATION.md` §8

### Context

Requirement: cetak stiker QR 8×5 cm pada A4.

Dependency aktual:

| Kebutuhan | Tersedia |
|---|---|
| Generate QR | `simplesoftwareio/simple-qrcode ^4.2` (backend), `qrcode.vue ^3.6.0` (web) |
| PDF | `jspdf ^2.5.2` + `jspdf-autotable` (web) — **backend tidak ada** |
| Excel | `maatwebsite/excel ^3.1` (backend), `xlsx` (web) |
| CSS print | `@media print` sudah ada di `src/style.css:152-156` |

### Decision

Implementasikan **dua** jalur, tanpa dependency backend baru:

| Prioritas | Metode | Alasan |
|---|---|---|
| **1 (utama)** | `window.print()` + CSS `@page` | Paling presisi, nol dependency, sudah ada `.no-print` |
| **2 (fallback)** | `jspdf` di klien | Sudah terpasang, bisa diunduh sebagai file |
| **3 (ditunda)** | PDF server (`dompdf`/`mpdf`) | Butuh dependency PHP baru |

PDF server hanya ditambahkan bila muncul kebutuhan: cetak massal terjadwal, cetak dari server tanpa browser, atau kirim label via email.

### Consequences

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

### Kapan ADR ini harus ditinjau

| Pemicu | Tindakan |
|---|---|
| Butuh cetak > 1000 label sekaligus | Pertimbangkan PDF server |
| Butuh cetak tanpa interaksi browser | PDF server wajib |
| Butuh label dikirim ke vendor cetak | PDF server wajib |
| `GAP-10` memutuskan printer thermal | Tinjau ulang seluruh §8 |

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Langsung tambah `barryvdh/laravel-dompdf` | Dependency baru untuk masalah yang bisa diselesaikan CSS |
| `html2canvas` + `jspdf` | Dependency baru; `jspdf` bisa render langsung |
| Library label khusus (mis. `pdf-lib`) | Berlebihan |
| Cetak via Excel | Layout mm tidak presisi |

---

## ADR-007 — Flag `needs_investigation` Menggantikan Tabel Investigasi

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `06-DATABASE-ARCHITECTURE.md` §3.2, `04-REAL-WORLD-WORKFLOWS.md` §8.2

### Context

Doc 04 §8.2 menyebut `copy_investigation` sebagai tugas verifikasi ketika eksemplar tidak ditemukan 2 sesi berturut-turut.

Kebutuhan sebenarnya: menandai eksemplar yang perlu diperiksa, dan mengetahui sejak kapan.

### Decision

Gunakan dua kolom pada `book_copies`:

```
needs_investigation      BOOLEAN DEFAULT FALSE
investigation_opened_at  TIMESTAMP NULL
```

Command `inspections:flag-missing` mengisinya otomatis.

Tidak ada tabel `copy_investigations`.

### Consequences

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

### Kapan harus dinaikkan ke tabel

| Pemicu |
|---|
| Butuh menugaskan PIC investigasi |
| Butuh tenggat & eskalasi |
| Butuh lebih dari satu investigasi terbuka per eksemplar |
| Butuh laporan SLA investigasi |

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tabel `copy_investigations` sekarang | 1 tabel untuk 2 kolom; belum ada kebutuhan PIC/tenggat |
| Status sirkulasi `investigating` | Menambah status yang tidak mengubah hak pinjam; membingungkan |
| Tidak menandai sama sekali | Kehilangan jejak eksemplar yang perlu dicari |

---

## ADR-008 — Tooling Test Frontend Ditunda

**Status:** Deferred
**Tanggal:** 2026-11-15
**Konteks dokumen:** `19-TESTING-STRATEGY.md` §7

### Context

`web-staff-vite/package.json` tidak punya script `test`. Tidak ada Vitest, Jest, atau testing-library.

Logika baru yang paling mudah salah ada di frontend:

- perhitungan kondisi dari kombinasi input (`ConditionForm`)
- pemetaan status → label/warna
- layout grid label (10 per halaman)
- debounce scanner

### Decision

**Tidak** menambahkan tooling test frontend pada fase implementasi ini.

Mitigasi: UAT manual wajib untuk skenario yang menyentuh logika tersebut (UAT-01..UAT-12).

### Consequences

**Positif:**
- Nol dependency baru.
- Tidak ada konfigurasi build tambahan.

**Negatif:**
- Regresi logika kondisi tidak terdeteksi otomatis.
- Perubahan layout label harus diverifikasi manual setiap kali.

### Kapan ditinjau

| Pemicu |
|---|
| Ada bug regresi di `ConditionForm` lebih dari sekali |
| Tim frontend bertambah |
| Layout label berubah lebih dari 2× |
| Muncul kebutuhan CI |

Bila ditinjau: tambahkan `vitest` + `@vue/test-utils` + `happy-dom`, mulai dari test W-01..W-07 di `19-TESTING-STRATEGY.md`.

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tambah Vitest sekarang | Dependency + konfigurasi untuk 4 komponen; UAT manual cukup |
| Playwright/Cypress | Terlalu berat untuk fase ini |
| Test snapshot saja | Tidak menangkap kesalahan logika |

---

## ADR-009 — Reservasi/Waitlist Tidak Masuk Fase Ini

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `03-BUSINESS-REQUIREMENTS.md` BR-CIRC-09, GAP-03

### Context

Tidak ada tabel, model, endpoint, atau UI reservasi di kode aktual (diverifikasi: tidak ada `reservation*` di `app/`, `database/migrations/`, maupun `routes/api.php`).

Namun FAQ mobile (`HelpScreen.kt`) menyebut fitur reservasi.

Desain ini **memakai** istilah `reserved` sebagai status eksemplar sementara (24 jam) untuk mengunci eksemplar saat member mengajukan pinjam. Itu **bukan** fitur reservasi/waitlist.

### Decision

| Yang diimplementasikan | Yang **tidak** |
|---|---|
| `reserved` sebagai status eksemplar sementara | Antrean tunggu per judul |
| `reserved_until` + auto-expire 24 jam | Notifikasi "buku tersedia" |
| `reserved_for_member_id` | Prioritas antrean |
| | Estimasi waktu tunggu |
| | Reservasi judul yang stoknya 0 |

### Consequences

**Positif:**
- Scope terkendali.
- `reserved` menyelesaikan masalah nyata: dua member mengajukan judul yang sama, sisa 1 eksemplar.
- Tidak perlu skema antrean yang kompleks.

**Negatif:**
- FAQ mobile menjanjikan sesuatu yang tidak ada → **harus diperbaiki** (lihat `11-ANDROID-MOBILE-SPECIFICATION.md` §7).
- Member tidak bisa "menunggu" buku yang sedang dipinjam.

**Netral:**
- `BOOK_AVAILABLE` (`NotificationEventType`) tetap tidak terpicu.

### Kapan ditinjau

Bila kebutuhan waitlist muncul, tambahkan tabel `reservations` (member_id, book_id, created_at, status, notified_at, expires_at) + command promosi antrean. Skema `book_copies` **tidak** perlu berubah.

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Implementasikan waitlist sekarang | Tidak diminta sebagai Must; menambah 1 tabel + 1 command + 2 endpoint |
| Pakai `reserved` untuk waitlist | Semantik berbeda: `reserved` mengunci eksemplar fisik, waitlist mengantre judul |
| Hapus istilah `reserved` | Diperlukan untuk mencegah reservasi ganda (E-28) |

---

## ADR-010 — Payload QR Eksemplar: Kode Polos, Bukan JSON

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `14-QR-AND-STICKER-SPECIFICATION.md` §2

### Context

QR lama memuat JSON: `{"type":"book","id":7,"isbn":"9789793062792","title":"Laskar Pelangi"}` — 62+ karakter. Pada stiker 80×50 mm dengan QR 30 mm, JSON membuat modul terlalu rapat.

QR eksemplar butuh format yang:
1. pendek,
2. bisa diketik manual,
3. bisa dibedakan dari QR member/buku.

### Decision

QR eksemplar memuat **kode polos**:

```
PIP-EX-0007-0003
```

16 karakter. Tanpa JSON, tanpa URL, tanpa tipe eksplisit.

Resolver membedakan tipe berdasarkan pola regex, bukan field `type`.

### Consequences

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

### Aturan resolver

| Urutan | Cek | Hasil |
|---|---|---|
| 1 | JSON valid dengan `t`/`type` | tipe eksplisit |
| 2 | Cocok `^PIP-EX-\d{4}-\d{4}$` (setelah normalisasi) | `copy` |
| 3 | Cocok pola `member_id` / NIM | `member` |
| 4 | URL | ambil segmen terakhir, ulangi dari 2 |
| 5 | Tidak cocok | `unknown` + 404 |

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| JSON `{"t":"copy","c":"..."}` | 38 karakter → QR lebih padat, tidak bisa didikte |
| URL `https://host/c/PIP-EX-...` | Panjang, bergantung domain, tidak bisa dipakai offline |
| ULID di QR | 26 karakter, tanpa makna visual, sulit didikte |
| Prefix tipe seperti `C:PIP-EX-...` | Menambah 2 karakter tanpa manfaat (pola sudah unik) |

---

## Ringkasan Dampak ADR

| ADR | Memengaruhi |
|---|---|
| 001 | `06` §3.2, `14` §3, `09` §2.2 |
| 002 | `05` §1, `06` §3.2, `13` §3 |
| 003 | `06` §4.2, `10` §3.10, `09` §11 |
| 004 | `06` §5, `17` §3, `08` §6 |
| 005 | `05` §5, `20` §1 |
| 006 | `14` §8, `12` §10 |
| 007 | `06` §3.2, `04` §8.2 |
| 008 | `19` §7 |
| 009 | `03` BR-CIRC-09, `11` §7 |
| 010 | `14` §2, `11` §5 |
| 011 | `05` T-07, `10` §3.11, `15` §2.5-2.6 |
| 012 | `06` §4.2, `07` §5.2, `19` I-11 |

---

## ADR-011 — Pengembalian Memakai `outcome`, Bukan `condition_in = 'lost'`

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `05` §2.1 (T-07/T-08), `10` §3.11/§4.5, `15` §2.5-2.6

### Context

Draf awal memakai `condition_in = 'lost'` untuk menandai buku yang tidak kembali. Ini mustahil: enum `borrowings.condition_in` hanya `excellent,good,fair,poor,damaged`, dan ADR-002 menetapkan `lost` sebagai status sirkulasi, bukan kondisi. Akibatnya jalur "hilang saat dipinjam" tidak bisa dieksekusi lewat API. Warisan sistem lama memperburuk: `borrowings.book_condition` **memang** punya nilai `lost` (`2026_02_23_000004_update_book_condition_enum.php`), sehingga klien lama mengirim `book_condition=lost`.

### Decision

Payload pengembalian memakai field eksplisit `outcome`:

| `outcome` | `condition_in` | Efek |
|---|---|---|
| `returned` (default) | wajib, 5 nilai kondisi | kembali normal, denda kerusakan manual |
| `lost` | **harus null** | `book_copies.circulation_status = lost`, `fine_case` type `lost` otomatis |

Kompatibilitas lama: `book_condition=lost` dipetakan ke `outcome=lost`; `good|fair|poor|damaged` dipetakan ke `condition_in`.

Pemeriksaan kembali **tidak** memakai tabel baru. Datanya tinggal di `borrowings.condition_out`/`condition_in`, `book_copy_events.metadata.inspection` + `.photos[]`, dan `copy_maintenance` bila perlu perbaikan.

### Consequences

**Positif:**
- Tiga dimensi tetap ortogonal; C-04 tidak terulang.
- Jalur kehilangan bisa dieksekusi dan diuji.
- Klien lama tetap jalan.

**Negatif:**
- Satu field baru di kontrak request; UI wajib menampilkan radio `outcome`.
- Pemetaan legacy harus diuji eksplisit (test I-26).

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Tambah `lost` ke enum `condition_in` | Mengulang C-04; merusak ADR-002 |
| Tabel `return_inspections` | Satu pengembalian = satu pemeriksaan; tabel baru tanpa manfaat |
| Simpan checklist di kolom JSON `borrowings` | Menambah kolom untuk data yang sudah punya rumah di event metadata |

---

## ADR-012 — Double-Loan Dicegah di Level DB

**Status:** Accepted
**Tanggal:** 2026-11-15
**Konteks dokumen:** `06` §4.2, `07` §5.2, `19` I-11

### Context

Desain awal hanya mengandalkan `DB::transaction` + `lockForUpdate` pada `book_copies`. Itu benar **bila** setiap jalur tulis memakai service. Tidak ada jaminan di level storage: dua baris `borrowings` aktif untuk `book_copy_id` yang sama tetap bisa masuk lewat query manual, seeder, atau bug di jalur baru. MySQL tidak punya partial unique index.

### Decision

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

### Consequences

**Positif:**
- Invarian "satu eksemplar = maksimal satu pinjaman aktif" dijamin database.
- Row lock tetap dipakai untuk pesan error yang ramah; unique index adalah jaring terakhir.

**Negatif:**
- Satu kolom turunan tambahan; `INSERT`/`UPDATE` yang melanggar akan gagal dengan error 1062 dan harus dipetakan ke `409 COPY_ALREADY_ON_LOAN`.

### Alternatives rejected

| Alternatif | Alasan ditolak |
|---|---|
| Hanya row lock | Tidak melindungi jalur tulis di luar service |
| Trigger | Lebih sulit di-debug dan tidak terlihat di skema |
| Tabel `loan_items` dengan unique | Mengulang ADR-003 |
