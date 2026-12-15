# 03 — BUSINESS REQUIREMENTS

Status: **DESIGN ONLY — no code implemented.**
Basis: audit repository aktual (lihat `01-REPOSITORY-AUDIT.md`).

---

## 1. Problem Statement (dari kode aktual)

Sistem saat ini memodelkan koleksi sebagai **satu baris `books` dengan kolom `stock` integer**.

Bukti:

| Lokasi | Isi | Konsekuensi |
|---|---|---|
| `backend-laravel/database/migrations/2024_01_02_000003_create_books_table.php` | `$table->integer('stock')->default(0);` | Tidak ada entitas eksemplar |
| `backend-laravel/app/Models/Book.php:96-99` | `available_stock = max(0, stock - borrowed_count)` | Ketersediaan = aritmetika, bukan fakta fisik |
| `backend-laravel/app/Models/Book.php:137-147` | `scopeAvailable()` pakai `whereRaw('stock > (SELECT COUNT(*) ...)')` | Logika ketersediaan tersebar & tidak bisa dilacak per eksemplar |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:141` | `if ($book->available_stock <= 0)` | Peminjaman tidak pernah menyebut eksemplar mana |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:308-310` | `if ($bookCondition === 'lost') $book->decrement('stock')` | Stok dimutasi manual; rawan drift |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:283-334` | `returnBook()` tidak memeriksa kondisi fisik per item | Tidak ada bukti kondisi |
| `backend-laravel/app/Http/Controllers/Api/BorrowingController.php:576-578` | `scanReturn()` cari peminjaman aktif **berdasarkan book_id saja** | Bisa mengembalikan pinjaman milik member lain |

Akibat operasional:

1. Tidak bisa menjawab "eksemplar nomor berapa yang dipinjam Budi?".
2. Tidak bisa membedakan 3 eksemplar Laskar Pelangi: 1 rusak berat, 2 baik.
3. Tidak bisa audit kehilangan/kerusakan per unit.
4. QR yang ada mengidentifikasi **judul** (`{"type":"book","id":1}`), bukan unit fisik — 5 eksemplar memakai QR identik.
5. Inspeksi koleksi, perawatan, dan penelusuran lokasi rak tidak mungkin dilakukan.

## 2. Goal

Ubah model koleksi dari **stock-based** menjadi **copy-based**, tanpa memecah aplikasi menjadi dua sistem.

## 3. Non-Goals (fase ini)

- Tidak membuat aplikasi inventaris terpisah.
- Tidak mengganti framework, arsitektur auth, atau modul denda yang sudah ada.
- Tidak menghapus data historis.
- Tidak mewajibkan migrasi data master massal di luar cakupan yang bisa diverifikasi.

---

## 4. Aktor & Hak (kondisi aktual + target)

| Aktor | Identitas aktual di kode | Platform | Kemampuan saat ini | Target |
|---|---|---|---|---|
| Visitor | Tanpa token | Mobile | Lihat katalog, cari, lihat ketersediaan | Sama + lihat jumlah eksemplar tersedia |
| Registered member | `users.role = 'member'` + baris `members` aktif | Mobile | Pinjam, perpanjang, ajukan kembali, denda, ulasan | Sama; **tidak** melihat data eksemplar internal |
| Staff / Petugas | `users.role IN ('petugas','staff')` | Web | Semua CRUD buku, konfirmasi, denda, laporan | + scan eksemplar, inspeksi, maintenance |
| Admin | `users.role = 'admin'` | Web | Sama dengan staff (tidak dibedakan) | + konfigurasi, bulk generate, retirement, audit |
| Tester | `users.role = 'tester'` | Mobile+Web | Bypass semua guard | Dipertahankan; **tidak** boleh dipakai di produksi |

Bukti role: `backend-laravel/app/Models/User.php:110-113` (`isAdmin()` mencakup `admin`, `petugas`, `staff`, `tester`), `backend-laravel/app/Http/Middleware/EnsureStaffOrAdmin.php`.

> **GAP-01**: Tidak ada pemisahan tegas staff vs admin di backend. Satu middleware `staff-only` memberi akses penuh ke 100+ route. Target desain memperkenalkan `admin-only` untuk operasi destruktif/konfigurasi. Lihat `16-SECURITY-AND-ACCESS-CONTROL.md`.

---

## 5. Functional Requirements

### 5.1 Katalog Judul (BOOK)

| ID | Requirement | Prioritas | Status awal |
|---|---|---|---|
| BR-BOOK-01 | Sistem menyimpan identitas bibliografis judul: title, author, publisher, publish_year, edition, category, synopsis, cover, pages, language | Must | Sebagian ada (`books`), **edition belum ada** |
| BR-BOOK-02 | ISBN **opsional** dan **tidak unik** | Must | **BLOKIR**: `isbn` NOT NULL + UNIQUE (`2024_01_02_000003`) |
| BR-BOOK-03 | Satu judul boleh punya banyak eksemplar | Must | Tidak ada |
| BR-BOOK-04 | Judul tidak boleh dihapus jika masih ada eksemplar aktif | Must | Hanya cek `borrowings` aktif |
| BR-BOOK-05 | Judul tanpa ISBN harus bisa didaftarkan dan dicari | Must | Tidak mungkin saat ini |

### 5.2 Eksemplar Fisik (BOOK COPY)

| ID | Requirement | Prioritas |
|---|---|---|
| BR-COPY-01 | Setiap eksemplar punya identitas unik permanen yang tidak pernah berubah | Must |
| BR-COPY-02 | Identitas tercetak sebagai QR pada stiker fisik | Must |
| BR-COPY-03 | Eksemplar menyimpan kondisi fisik terpisah dari status sirkulasi | Must |
| BR-COPY-04 | Eksemplar menyimpan lokasi rak | Must |
| BR-COPY-05 | Eksemplar menyimpan info pengadaan (tanggal, sumber, harga) | Should |
| BR-COPY-06 | Eksemplar punya histori lengkap (status, kondisi, lokasi, peminjaman, inspeksi, maintenance) | Must |
| BR-COPY-07 | Eksemplar yang di-retire tetap menyimpan histori dan kode | Must |
| BR-COPY-08 | Kode eksemplar tidak pernah dipakai ulang | Must |
| BR-COPY-09 | Eksemplar bisa dicari lewat scan QR atau input kode manual | Must |

### 5.3 Sirkulasi

| ID | Requirement | Prioritas | Catatan |
|---|---|---|---|
| BR-CIRC-01 | Peminjaman mengikat eksemplar spesifik, bukan judul | Must | Perubahan inti |
| BR-CIRC-02 | Satu transaksi peminjaman dapat berisi beberapa eksemplar | Should | Lihat ADR-003 (batch, bukan tabel `loan_items`) |
| BR-CIRC-03 | Eksemplar yang sama tidak bisa dipinjam dua kali bersamaan | Must | Butuh row lock |
| BR-CIRC-04 | Eksemplar `maintenance`, `lost`, `retired` tidak bisa dipinjam | Must |
| BR-CIRC-05 | Status `overdue` dihitung dari `due_date`, bukan status eksemplar | Must | Menghindari status basi |
| BR-CIRC-06 | Pengembalian wajib mencatat kondisi fisik hasil pemeriksaan | Must |
| BR-CIRC-07 | Denda kerusakan/kehilangan hanya terbit setelah verifikasi staff | Must | Jangan otomatis dari selisih kondisi |
| BR-CIRC-08 | Perpanjangan tidak mengubah eksemplar | Must | Hanya `due_date` |
| BR-CIRC-09 | Reservasi/waitlist (antrean judul) **tidak diimplementasikan**; status `reserved` hanya kunci 24 jam pada satu eksemplar | Won't (fase ini) | Lihat ADR-009. Berbeda dari `reserved` sebagai kunci pinjaman. |

### 5.4 Inspeksi & Perawatan

| ID | Requirement | Prioritas |
|---|---|---|
| BR-INSP-01 | Admin dapat membuat sesi inspeksi dengan jadwal dan penugasan staff | Must |
| BR-INSP-02 | Staff memindai eksemplar satu per satu; sistem mencatat progres | Must |
| BR-INSP-03 | Eksemplar yang sedang dipinjam **tidak** otomatis dianggap hilang saat tidak ditemukan di rak | Must |
| BR-INSP-04 | Eksemplar tidak ditemukan menghasilkan temuan `not_found`, bukan perubahan status otomatis | Must |
| BR-MAINT-01 | Staff dapat membuat kasus maintenance dari inspeksi atau pengembalian | Must |
| BR-MAINT-02 | Maintenance punya status, penanggung jawab, biaya, dan foto sebelum/sesudah | Should |
| BR-MAINT-03 | Eksemplar selesai maintenance kembali ke `available` hanya lewat aksi eksplisit | Must |

### 5.5 Label & Cetak

| ID | Requirement | Prioritas |
|---|---|---|
| BR-LABEL-01 | Cetak stiker satuan dan massal | Must |
| BR-LABEL-02 | Cetak ulang tidak membuat kode baru | Must |
| BR-LABEL-03 | Layout A4 dengan grid label 8×5 cm (default) dan 7×4 cm (alternatif) | Must |
| BR-LABEL-04 | QR minimal 300×300 px agar terbaca scanner ponsel | Must |

### 5.6 Audit

| ID | Requirement | Prioritas |
|---|---|---|
| BR-AUDIT-01 | Setiap perubahan status/kondisi/lokasi eksemplar tercatat dengan aktor dan alasan | Must |
| BR-AUDIT-02 | Histori tidak boleh berupa kolom status terakhir saja | Must |
| BR-AUDIT-03 | Member tidak boleh melihat histori peminjam sebelumnya | Must |

---

## 6. Business Rules (aturan yang mengikat implementasi)

| ID | Aturan | Sumber / alasan |
|---|---|---|
| RULE-01 | Batas pinjam per member diambil dari `membership_types.max_books` (fallback `members.type`) | `Member::getMaxBooksAllowed()` sudah begitu |
| RULE-02 | Durasi pinjam dari `membership_types.loan_duration_days` | `Member::getBorrowDuration()` |
| RULE-03 | Denda keterlambatan per hari dari `settings.fine_per_day` | `FineCalculatorService::buildLateCharge()` |
| RULE-04 | Member dengan tunggakan denda diblokir otomatis | `FineManagementService::syncMemberOutstandingFines()` |
| RULE-05 | Satu member tidak boleh meminjam **judul** yang sama dua kali bersamaan | `BorrowingController.php:146-153` — **dipertahankan** |
| RULE-06 | Maks perpanjangan dari `settings.max_extensions` (default 2) | `Mobile\BorrowingController::canExtend()` |
| RULE-07 | Buku terlambat tidak dapat diperpanjang | idem |
| RULE-08 | Eksemplar `lost` tetap dihitung sebagai "tidak tersedia" | pengganti `decrement('stock')` |
| RULE-09 | Kode eksemplar tidak boleh mengandung data pribadi | requirement QR |
| RULE-10 | QR bukan alat otorisasi; setiap endpoint tetap memeriksa token & policy | security |

---

## 7. Konflik dengan Sistem Lama (harus diselesaikan, bukan diabaikan)

| # | Konflik | Bukti | Rekomendasi |
|---|---|---|---|
| C-01 | `books.isbn` NOT NULL UNIQUE vs kebutuhan buku tanpa ISBN | `2024_01_02_000003_create_books_table.php` | Migration: `isbn` → nullable, drop unique, tambah index. Lihat `08-DATA-MIGRATION-STRATEGY.md` |
| C-02 | `books.stock` sebagai sumber kebenaran vs copy-based | `Book.php:96` | `stock` diubah menjadi **cache turunan** yang dipelihara observer. Kontrak API tidak berubah |
| C-03 | `borrowings.book_id` NOT NULL | `2024_01_02_000004` | Tambah `book_copy_id` nullable; `book_id` tetap (denormalisasi sengaja) |
| C-04 | `borrowings.book_condition` mencampur kondisi & status hilang | enum `good,fair,poor,damaged,lost` | `lost` dipindah ke `circulation_status`; enum kondisi jadi `excellent,good,fair,poor,damaged` |
| C-05 | QR lama berisi `{"type":"book","id":..,"isbn":..,"title":..}` | `BookController::qrCode()`, `Mobile\CatalogController::findByQr()` | Resolver QR harus menerima **format lama dan baru** |
| C-06 | `book_condition_borrow` ditulis tapi tidak ada di DB & tidak fillable | `BorrowingController.php:223` | Bug laten; hapus atau tambahkan kolom eksplisit di fase berikutnya |
| C-07 | `returnedTo` di-eager-load tapi relasi tidak ada | `BorrowingController.php:197` | `GET /api/borrowings/{id}` berpotensi 500 — perbaiki sebelum integrasi |
| C-08 | `stock` di-`decrement` saat lost | `BorrowingController.php:309` | Ganti dengan transisi status eksemplar |
| C-09 | Tidak ada transaksi DB pada alur pinjam/kembali | `store()`, `returnBook()` | Semua transisi wajib `DB::transaction` + `lockForUpdate` |
| C-10 | Mobile `ScanMode.LOGIN` membaca `password` dari QR member | `QrScannerViewModel.handleLoginScan()` | **Hapus mode ini.** QR member saat ini tidak memuat password (`ProfileScreen.kt:494-499`), jadi mode mati + berbahaya bila dihidupkan |
| C-11 | Alur `waiting_return` tidak konsisten: `scanReturn()` hanya mencari `active`/`overdue`, sehingga anggota yang sudah mengajukan kembali lewat mobile tidak bisa diproses lewat scan | `BorrowingController.php:576-578` vs `:401` | Target: `book_copy_id` menjadi kunci pencarian; `waiting_return` diperlakukan sama dengan `active` untuk checkin |
| C-12 | `scanReturn()` mengambil pinjaman aktif **pertama** untuk sebuah `book_id`, bukan milik member yang discan | `BorrowingController.php:576-578` (SEC-07) | Wajib cocokkan `member_id` + `book_copy_id`; tanpa itu buku member lain bisa ditutup |

---

## 8. GAP / OPEN QUESTION

| ID | Pertanyaan | Dampak bila tidak dijawab | Status di blueprint |
|---|---|---|---|
| GAP-01 | Apakah `petugas` boleh melakukan retirement eksemplar, atau hanya `admin`? | Menentukan middleware & UI | **Dijawab:** admin saja (`10` #9, `16` §3.2). Tetap perlu konfirmasi pemilik. |
| GAP-02 | Berapa format kode yang disetujui: `PIP-EX-XXXX-XXXX` (16 char) atau `PIP-EX-{ULID}` (33 char)? | Mempengaruhi ukuran QR & label | **Dijawab sementara:** 16 char (ADR-001). Perlu persetujuan pustakawan. |
| GAP-03 | Apakah reservasi masuk scope? Saat ini **tidak ada** tabel/endpoint reservasi; FAQ mobile menjanjikan fitur ini | Ekspektasi pengguna tidak terpenuhi | **Dijawab:** tidak ada waitlist; `reserved` hanya kunci 24 jam (ADR-009). |
| GAP-04 | Apakah satu transaksi peminjaman harus multi-item? | Menentukan ADR-003 | **Dijawab:** ya, via `loan_batch_id` (ADR-003). |
| GAP-05 | Apakah perlu denda per-eksemplar (bukan per-peminjaman)? | Struktur `fine_cases` saat ini per borrowing | **Dijawab:** ya, `fine_cases.book_copy_id` (ADR/`15` §2). |
| GAP-06 | Sumber data jumlah eksemplar awal: apakah `books.stock` dianggap benar? | Kualitas data awal | **BLOKIR MIGRASI.** Belum dijawab. |
| GAP-07 | Apakah lokasi rak sudah punya skema baku (mis. `A-01-03`)? | Desain `locations` | **Dijawab sementara:** `VARCHAR(20)` bebas; format baku belum. |
| GAP-08 | Retensi foto bukti kondisi: berapa lama? | Storage & privasi | **Dijawab sementara:** 1095 hari (`15` §6.1). Perlu keputusan kebijakan. |
| GAP-09 | Apakah stiker perlu logo? Requirement menyatakan **tidak** memakai logo | Desain final | **Dijawab:** tanpa logo (`14` Q-05). |
| GAP-10 | Target perangkat cetak: laser A4 atau thermal label? | Ukuran & margin PDF | **Dijawab sementara:** A4 laser, 80×50 mm (`14`). Perlu verifikasi printer. |
