# 22 — INDEPENDENT DESIGN REVIEW

Status: **REVIEW ONLY. Tidak ada implementasi.**
Peran reviewer: Principal Architect (independen dari penulis blueprint).
Tanggal: 2026-11-15
Objek review: `01`–`21` + `README.md` di folder ini.

---

## 0. Metode

1. Baca 21 dokumen + README end-to-end tanpa asumsi.
2. Cocokkan setiap klaim teknis dengan kode sumber nyata (bukan ringkasan):
   - `backend-laravel/app/Models/Book.php`, `Borrowing.php`, `User.php`
   - `backend-laravel/app/Http/Controllers/Api/BorrowingController.php`
   - `backend-laravel/database/migrations/2024_01_02_000004_create_borrowings_table.php`, `2026_02_22_000001`, `2026_02_23_000004`
   - `backend-laravel/routes/api.php`, `routes/console.php`, `config/app.php`, `phpunit.xml`
   - `web-staff-vite/src/**`, `mobileandroid/app/src/main/java/**`
3. Uji 15 checkpoint review (lihat §1) satu per satu.
4. Cari kelas masalah: requirement hilang, spesifikasi kontradiktif, tabel redundan, abstraksi berlebih, FK hilang, index hilang, race condition, celah keamanan, UI state hilang, edge case tak tertangani, aturan bisnis kabur, dependency yang rusak.
5. Terapkan revisi **hanya pada dokumen**; catat setiap perubahan (§7).

Tidak ada file kode, migration, konfigurasi, atau dependency yang diubah selama review.

---

## 1. Hasil 15 Checkpoint

| # | Checkpoint | Hasil | Catatan |
|---|---|---|---|
| 1 | ERD mencakup semua tabel & relasi baru | **Lulus setelah revisi** | `07` belum memuat relasi `members→book_copies`, `users→book_copies`, `users→copy_inspections`. Ditambahkan. |
| 2 | Identitas eksemplar permanen | Lulus | `ulid` + `copy_code` imutabel (ADR-001), tidak ada jalur regenerasi. |
| 3 | Pemisahan status / kondisi / label | Lulus setelah revisi | Ortogonal (ADR-002), tetapi ada kebocoran `lost` ke `condition_in` di `05`, `10`, `15`. Ditutup ADR-011. |
| 4 | Transaksi mereferensikan eksemplar | Lulus | `borrowings.book_copy_id` nullable untuk histori; `book_id` dipertahankan sengaja. |
| 5 | Riwayat inspeksi pengembalian | Lulus setelah revisi | Tidak ada tabel khusus, dan itu benar — tetapi dokumen tidak pernah menjelaskan di mana datanya tinggal. Dijelaskan di ADR-011 + `05` T-07. |
| 6 | Kompatibilitas perpanjangan & denda | Lulus | Perpanjangan hanya `due_date` (BR-CIRC-08); denda manual (BR-CIRC-07). |
| 7 | Cetak ulang QR tidak mengubah identitas | Lulus setelah revisi | Matriks status label saat reprint belum ada; tanpa itu `applied → printed` akan melanggar LB-03. |
| 8 | Kelengkapan label | Lulus | 80×50 mm + grid A4, tanpa logo, QR ≥ 300 px. |
| 9 | Inspeksi eksemplar yang sedang dipinjam | Lulus setelah revisi | Aturan "`not_found` hanya untuk `available`" ada di narasi, tapi tidak di API; kini menjadi `409 INVALID_INSPECTION_RESULT`. |
| 10 | Konsistensi API | Lulus setelah revisi | Matriks error tidak lengkap; `outcome` tidak ada di kontrak checkin. |
| 11 | Batas peran | Lulus setelah revisi | `InspectionPolicy::complete` bertentangan antar dokumen. |
| 12 | Keamanan double-loan | **Gagal sebelum revisi** | Hanya mengandalkan `lockForUpdate`. Ditutup ADR-012. |
| 13 | Rekonsiliasi migrasi | Lulus setelah revisi | Tahap 5 memfilter `label_status='applied'` padahal hasil backfill `pending` → semua peminjaman aktif gagal dipetakan. |
| 14 | Akses histori lama | Lulus | `returned`/`cancelled` sengaja `book_copy_id = NULL`; dilayani jalur lama. |
| 15 | Rollout bertahap | Lulus | F0–F11 + feature flag; nama flag sempat tidak konsisten (`env` vs `settings`). |

---

## 2. Critical

### CR-1 — Jalur "hilang saat dipinjam" tidak bisa dieksekusi (kambuhnya C-04)

**Bukti:** `2026_02_23_000004_update_book_condition_enum.php` menetapkan `borrowings.book_condition ∈ (good,fair,poor,damaged,lost)`. Blueprint mendefinisikan `condition_in` sebagai `ENUM('excellent','good','fair','poor','damaged')` (`06` §4.2) — **tanpa `lost`** — tetapi `05` T-08, `10` §3.11, dan `15` §2.5 menulis `condition_in = 'lost'`.

**Dampak:** request dengan `condition_in=lost` gagal validasi → fitur kehilangan mustahil dipakai. Memaksa menambah `lost` ke enum akan mengulang persis konflik C-04 yang sedang diperbaiki.

**Resolusi:** ADR-011 — field eksplisit `outcome ∈ {returned, lost}`; `condition_in` **wajib NULL** saat `outcome=lost`; `book_condition=lost` (legacy) dipetakan ke `outcome=lost`. Diterapkan di `04`, `05`, `10`, `12`, `13`, `15`, `21`.

### CR-2 — Tidak ada jaminan double-loan di level DB

**Bukti:** `09` §6.1 hanya memakai `DB::transaction` + `lockForUpdate`. Tidak ada constraint.

**Dampak:** seeder, query manual, jalur controller lama (`BorrowingController::store()` masih ada), atau bug di service baru bisa membuat dua baris `borrowings` aktif untuk satu `book_copy_id`. `lockForUpdate` hanya efektif bila **semua** jalur tulis disiplin.

**Resolusi:** ADR-012 — generated column `borrowings.active_copy_id` (`IF(status IN ('pending','active','overdue','waiting_return'), book_copy_id, NULL)`) + `UNIQUE KEY uq_borrowings_active_copy`. Error 1062 dipetakan ke `409 COPY_ALREADY_ON_LOAN`. Diterapkan di `06` §4.2, `07` §5.2, `17` §7, `18`, `19` I-27, `21`.

### CR-3 — `available_stock` / `borrowed_count` berubah makna tanpa perubahan kode

**Bukti:** `Book.php:96-99` — `available_stock = max(0, stock - borrowed_count)`. Setelah ada eksemplar `maintenance`, `lost`, `pending_label`, identitas `stock - borrowed_count = available_stock` **tidak lagi benar**.

**Dampak berantai:**
- `BorrowingController.php:141` dan `Mobile\BorrowingController.php:160` memakai `available_stock <= 0` sebagai guard → bisa menolak pinjaman padahal ada eksemplar tersedia, atau sebaliknya.
- `ReportController.php:179` menghitung `total_borrowed = sum(stock) - sum(available_stock)` → eksemplar rusak/hilang terhitung "dipinjam".
- `BorrowingObserver.php:24` memakai `available_stock > 0`.

**Resolusi:** `06` §5 menetapkan definisi resmi dan menyatakan `borrowed_count`/`available_stock` adalah **accessor yang menghitung `book_copies`**, bukan turunan `stock`. Pekerjaan ini dipindah dari Tahap 9 (pembersihan) ke **F2** — kalau ditunda, seluruh periode dual-write menghasilkan angka salah. `ReportController` diperbaiki di F5. Diterapkan di `06` §5, `08` Tahap 7/9, `10` §4.1, `17` §3.2/§4.3, `README` F2.

---

## 3. High

### HI-1 — `reserved → maintenance` dilarang di tabel, diizinkan di diagram

`05` §2 diagram punya `reserved --> maintenance`; §2.2 menyatakannya dilarang. Dua pembaca akan menulis dua implementasi berbeda.

**Resolusi:** transisi dihapus dari diagram; dilarang eksplisit dengan jalur pengganti dua langkah (`reserved → available` lalu `available → maintenance`) agar satu transisi = satu guard = satu event.

### HI-2 — `InspectionPolicy::complete` admin di `09`, staff di `16`

`09` §5.1 menulis `complete, cancel` = admin; `16` §3.2 dan `10` #26 menulis staff. Menyelesaikan sesi inspeksi tidak mengubah status eksemplar (`10` §3.12), jadi staff aman.

**Resolusi:** `complete` = staff; `create`/`cancel` = admin. Ditulis ulang di `09` §5.1 dan `16` §4.2.1.

### HI-3 — `LabelPrintPolicy` tidak ada di `16`, dan reprint pada `applied` merusak LB-03

`09` mendefinisikan policy-nya; `16` tidak. Lebih serius: `10` §3.9 menulis "reprint → `label_status = printed`" tanpa syarat. Untuk eksemplar yang sudah `applied` dan `available`, itu melanggar LB-03.

**Resolusi:** matriks status reprint ditambahkan (`14` §7.2): `pending|damaged|printed → printed`, `applied → tetap applied`. Policy + matriks hak akses ditambahkan ke `16`; endpoint diperjelas sebagai "catat cetak", bukan "hasilkan PDF".

### HI-4 — Tahap 5 migrasi tidak bisa memetakan peminjaman aktif

Tahap 4 memberi semua eksemplar hasil backfill `label_status = pending`. Tahap 5 mencari kandidat dengan `label_status = 'applied'`. Hasil: **nol kandidat** untuk seluruh peminjaman aktif, semua jatuh ke cabang "eksemplar tidak ditemukan".

**Resolusi:** filter menjadi `label_status IN ('pending','applied')`, dengan penjelasan bahwa ini satu-satunya pengecualian LB-03 dan hanya berlaku sampai buku kembali. Diterapkan di `08` Tahap 5.

### HI-5 — `copy_inspections` tidak punya tempat untuk foto, dan tidak punya `updated_at` meski di-upsert

`10` §3.12 dan `15` §5.2 menyebut foto inspeksi, tetapi DDL di `06` §3.5 tidak punya kolomnya. Scan ulang memakai `upsert` pada `UNIQUE(session, copy)`, tetapi tabel tidak punya `updated_at`.

**Resolusi:** tambah `photos JSON NULL` dan `updated_at`; sinkronkan `07` §4.4 dan `15` §5.2.

### HI-6 — FK `borrowings` masih `ON DELETE CASCADE`

Migration `2024_01_02_000004` memakai `cascadeOnDelete()` untuk `member_id` dan `book_id`. Prinsip P-4 menyatakan riwayat tidak boleh hilang. Menghapus satu member akan menghapus seluruh riwayat pinjamnya, dan `book_copy_events` menjadi yatim tanpa konteks peminjam.

**Resolusi:** kedua FK diubah ke `RESTRICT` pada migration yang sama; penonaktifan anggota memakai `members.is_active = false`. Dicatat di `06` §4.2 dan `07` §5.2.

### HI-7 — Matriks error tidak lengkap, klien tidak bisa memetakan respons

`10` §6 hanya memuat 17 kode; `09` §7.1 dan `18` §3 memakai kode lain (`COPY_ALREADY_ON_LOAN`, `INVALID_INSPECTION_RESULT`, `ADMIN_ONLY`, `LOCK_TIMEOUT`, `DUPLICATE_TITLE`, `MAINTENANCE_INVALID_STATE`).

**Resolusi:** `10` §6 dijadikan **katalog kanonik** (24 kode) dengan HTTP + endpoint asal; `09` dan `18` merujuk ke sana. Kelas exception baru ditambahkan ke hierarki `18` §3.

### HI-8 — Feature flag ditulis sebagai variabel `.env` di satu dokumen dan `settings` di dokumen lain

`09` §9 dan `README` memakai `BOOK_COPY_ENABLED`; `20` §5.2 menyatakan dibaca dari tabel `settings` agar bisa dimatikan tanpa deploy. Dua instruksi operasional yang bertentangan.

**Resolusi:** satu sumber — `settings.book_copy_enabled` via `Setting::getBool()`, default `false`, middleware `EnsureBookCopyEnabled` → 503 `FEATURE_DISABLED`. Nama lama dihapus dari `08`, `09`, `10`, `20`, `README`.

### HI-9 — `pending_label` + kondisi buruk = jalan buntu

T-02 mensyaratkan `condition ∈ (excellent, good, fair)` untuk menjadi `available`, tetapi tidak ada transisi keluar dari `pending_label` bila kondisi `poor`/`damaged`. E-26 justru menciptakan kasus itu (hibah buku rusak).

**Resolusi:** T-02b baru `pending_label → maintenance` + CD-06 (eksemplar baru berkondisi `poor`/`damaged` tidak boleh langsung `available`).

### HI-10 — `not_found` pada eksemplar yang sedang dipinjam bisa menandai hilang

`10` §3.12 mengizinkan `result = not_found` untuk `copy_code` apa pun. `04` §6 menyatakan aturan keras bahwa eksemplar `on_loan` tidak boleh dianggap hilang. Aturan itu tidak punya penegakan di API.

**Resolusi:** `result = not_found` hanya untuk `available`; status lain → `409 INVALID_INSPECTION_RESULT`, gunakan `skipped`. Kode ditambahkan ke katalog error dan pesan pengguna.

---

## 4. Medium

| # | Isu | Resolusi |
|---|---|---|
| ME-1 | `08` Tahap 3 mengklaim eksemplar "tidak pernah NULL lokasi", padahal kolomnya nullable dan FK `ON DELETE SET NULL` | Klaim dipersempit: hanya hasil backfill yang dijamin punya lokasi |
| ME-2 | Jadwal retry deadlock berbeda: `09` §6.4 (4 percobaan, 50/150/400 ms) vs `18` §4.2 (3 percobaan, acak 20–80 ms) | Disatukan ke 4 percobaan, 50/150/400 ms, hanya untuk 1213/1205 |
| ME-3 | `11` §9 menyuruh mobile mengirim `book_copy_id`, padahal M-1 menyatakan member tidak boleh tahu identitas unit | Dihapus: server memilih eksemplar (ADR-009) |
| ME-4 | E-26 menyebut aksi `available_with_note` yang tidak ada di mana pun | Diganti alur T-02b → T-11 |
| ME-5 | E-18 menulis hard delete "< 5 menit"; `10` §3.8 menulis "< 24 jam" | Diseragamkan ke `10` §3.8 (≤ 1 event `created`, < 24 jam) |
| ME-6 | Nama event tidak konsisten: `location_change` (E-19) vs `location_changed` (`10` §3.5) | `location_changed` |
| ME-7 | Tabel GAP tidak menunjukkan mana yang sudah dijawab | Kolom "Status di blueprint" ditambahkan |
| ME-8 | Pemetaan `book_condition = lost` ke kolom baru tidak dijelaskan di `06` | Ditambahkan: `lost` → `outcome`, bukan `condition_in` |
| ME-9 | Komponen `ConditionForm` tidak punya field `outcome` → jalur hilang tak bisa dipilih di UI | Prop + emit `outcome` ditambahkan; `lost` menonaktifkan form kondisi |
| ME-10 | `ReportController` diperlakukan sebagai pekerjaan Tahap 9 padahal salah saji terjadi selama dual-write | Dipindah ke F5 dan ditandai wajib |
| ME-11 | `C-12` dipakai di `02` dan `10` tetapi tidak ada di tabel konflik `03` §7 | C-11 (alur `waiting_return` tidak konsisten) dan C-12 (`scanReturn` salah member) ditambahkan |

---

## 5. Minor

| # | Isu | Resolusi |
|---|---|---|
| MI-1 | `10` #2 berbunyi "Daftar satu eksemplar" padahal `POST` = buat | "Buat satu eksemplar" |
| MI-2 | `README` §2 menyebut "10 ADR"; sebenarnya 12 | Diperbarui |
| MI-3 | Tabel prop `13` §6.3 punya baris rusak (baris `disabled` menempel di dalam blok kutipan) | Dirapikan |
| MI-4 | `15` §2.6 memakai judul "per kondisi" padahal kuncinya `outcome` | Judul + tabel diubah |
| MI-5 | Glosarium `README` tidak mencantumkan `T-02b`, `CD-06` | Diperbarui |
| MI-6 | `09` §9 memakai heading `###` untuk section level-2 | Diperbaiki |

---

## 6. Proposed Corrections (ringkas)

| Prioritas | Koreksi | Status |
|---|---|---|
| P0 | Ganti `condition_in='lost'` dengan `outcome` di seluruh dokumen (ADR-011) | **Diterapkan** |
| P0 | Tambah `active_copy_id` + unique index (ADR-012) | **Diterapkan** |
| P0 | Definisikan ulang `available_stock`/`borrowed_count` sebagai accessor dari `book_copies`; pindahkan ke F2 | **Diterapkan** |
| P1 | Larang `reserved → maintenance` langsung; tambah T-02b/CD-06 | **Diterapkan** |
| P1 | Seragamkan policy inspeksi (complete = staff) | **Diterapkan** |
| P1 | Matriks reprint label + `LabelPrintPolicy` di `16` | **Diterapkan** |
| P1 | Perbaiki filter label Tahap 5 | **Diterapkan** |
| P1 | `copy_inspections.photos` + `updated_at` | **Diterapkan** |
| P1 | FK `borrowings` CASCADE → RESTRICT | **Diterapkan** |
| P1 | Katalog error kanonik 24 kode | **Diterapkan** |
| P1 | Guard `not_found` untuk eksemplar non-`available` | **Diterapkan** |
| P2 | Satu sumber feature flag (`settings`) | **Diterapkan** |
| P2 | Sinkronisasi retry, nama event, ambang hard delete, klaim lokasi | **Diterapkan** |
| P2 | C-11, C-12, status GAP, glosarium, judul tabel | **Diterapkan** |

Tidak ada koreksi yang ditolak. Tidak ada usulan yang menambah tabel baru — review justru menolak tiga tabel (`return_inspections`, `copy_investigations`, `loan_items`) dan mempertahankan keputusan awal.

---

## 7. Revisi yang Diterapkan (log perubahan)

| Dokumen | Bagian | Perubahan | Alasan |
|---|---|---|---|
| `03` | §7 | Tambah C-11, C-12 | Rujukan tanpa definisi |
| `03` | §8 | Kolom "Status di blueprint" | Pembaca tidak tahu mana GAP yang sudah dijawab |
| `03` | §5.3 | BR-CIRC-09 diperjelas (`reserved` = kunci 24 jam, bukan waitlist) | Kabur |
| `04` | §4.3 | Alur kembali dengan pilihan Kembali/Hilang | CR-1 |
| `04` | §8.1, E-07 | `outcome=lost`, `condition_in=NULL` | CR-1 |
| `04` | E-18 | Ambang hard delete diselaraskan | ME-5 |
| `04` | E-19 | `location_change` → `location_changed` | ME-6 |
| `04` | E-26 | Hapus `available_with_note`, arahkan ke T-02b | HI-9 |
| `04` | §10 | Baris matriks `on_loan → lost` memakai `outcome` | CR-1 |
| `05` | §2 diagram | Hapus `reserved → maintenance`; tambah `pending_label → maintenance` | HI-1, HI-9 |
| `05` | §2.1 | T-02 guard kondisi; T-02b baru; T-07/T-08/T-11 guard kondisi | HI-9, CR-1 |
| `05` | §2.2 | Larangan `reserved → maintenance` eksplisit + jalur pengganti | HI-1 |
| `05` | §3.1 | CD-06 | HI-9 |
| `05` | §8 | Hanya `stock` berupa kolom; sisanya accessor | CR-3 |
| `05` | §9 | Skenario 9–12 (double-loan DB, legacy lost, reprint, kondisi awal buruk) | Cakupan test |
| `06` | §3.5 | `photos` + `updated_at` | HI-5 |
| `06` | §4.2 | `active_copy_id` + unique; FK `RESTRICT`; pemetaan `book_condition` | CR-2, HI-6, ME-8 |
| `06` | §5 | Tabel accessor + daftar 11 file terdampak + catatan `ReportController` | CR-3 |
| `07` | §2 ERD | Relasi `members→book_copies`, `users→book_copies`, `users→copy_inspections` | Checkpoint 1 |
| `07` | §4.4 | `photos`, `updated_at` | HI-5 |
| `07` | §5.2 | `active_copy_id`, FK `RESTRICT`, pemetaan legacy | CR-2, HI-6 |
| `08` | Tahap 3 | Klaim lokasi dipersempit | ME-1 |
| `08` | Tahap 5 | Filter label `IN ('pending','applied')` + penjelasan pengecualian | HI-4 |
| `08` | Tahap 7 | Klien lama mendapat field sama; accessor harus sudah diubah di F2 | CR-3 |
| `08` | Tahap 8 | V-2/V-3 memakai daftar status eksplisit | Query ambigu |
| `08` | Tahap 9 | Accessor pindah ke F2/F5 | CR-3 |
| `08` | §7 rollback | `setting book_copy_enabled` | HI-8 |
| `09` | §5.1 | `InspectionPolicy::complete` = staff | HI-2 |
| `09` | §6.4 | Jadwal retry 4 percobaan | ME-2 |
| `09` | §7.1 | Kode error dilengkapi + rujukan katalog | HI-7 |
| `09` | §9 | Flag = `settings`, bukan env | HI-8 |
| `10` | §2 #2 | "Buat satu eksemplar" | MI-1 |
| `10` | §3.6 | Rujukan `outcome=lost` | CR-1 |
| `10` | §3.9 | Efek reprint mengikuti matriks `14` §7.2 | HI-3 |
| `10` | §3.11 | Kontrak `outcome` + validasi `condition_in` | CR-1 |
| `10` | §3.12 | `photos`, guard `not_found`, `INVALID_INSPECTION_RESULT` | HI-5, HI-10 |
| `10` | §4.1 | Semantik `stock`/`borrowed_count`/`available_stock` | CR-3 |
| `10` | §4.4 | Pemilihan eksemplar di dalam transaksi + lock | Race condition |
| `10` | §4.5 | Pemetaan legacy `lost` | CR-1 |
| `10` | §6 | Katalog error kanonik 24 kode | HI-7 |
| `11` | §9 | Mobile tidak mengirim `book_copy_id` | ME-3 |
| `12` | §6.4 | Langkah pilih Kembali/Hilang | CR-1 |
| `13` | §6.3 | Prop/emit `outcome` | ME-9 |
| `14` | §7 | Catatan status setelah cetak | HI-3 |
| `14` | §7.2 | Matriks status reprint | HI-3 |
| `15` | §2.5/2.6 | Kunci `outcome`, `condition_in` NULL saat lost | CR-1 |
| `15` | §5.2 | Foto inspeksi → `copy_inspections.photos` | HI-5 |
| `16` | §3.2 | Catatan cakupan cetak ulang | HI-3 |
| `16` | §4.2 | Tabel policy lengkap + helper `StaffAccess` | HI-2, HI-3 |
| `17` | §3.2 | Accessor, bukan cache | CR-3 |
| `17` | §3.3 | Observer hanya menulis `stock` | CR-3 |
| `17` | §4.3 | Rekomendasi dibalik: jangan baca cache turunan | CR-3 |
| `17` | §7 | Baris index `uq_borrowings_active_copy` | CR-2 |
| `18` | §3 | `CopyAlreadyOnLoanException`, `InvalidInspectionResultException` | HI-7 |
| `18` | §4.1/4.2 | C-7 + jadwal retry selaras | CR-2, ME-2 |
| `18` | §10.1 | Pesan untuk kode baru | HI-7 |
| `19` | §4.2/§4.4 | I-25..I-29 baru; I-14 diselaraskan; I-25 duplikat → I-30 | Cakupan regresi + ID unik |
| `20` | §5.1/5.2/§8 | Flag `settings` | HI-8 |
| `21` | index + §Ringkasan | ADR-011, ADR-012 | CR-1, CR-2 |
| `21` | ADR-002 | Amandemen: `lost` tidak pernah masuk `condition_in` | CR-1 |
| `README` | §2, §4, §6 | Jumlah ADR, glosarium, F2, nama flag | MI-2, MI-5, CR-3 |

---

## 8. Gerbang Sebelum Implementasi

| # | Gerbang | Blokir apa |
|---|---|---|
| G-1 | **GAP-06 dijawab** — apakah `books.stock` akurat? | Kualitas data hasil backfill. Bila tidak akurat: backfill tetap jalan, semua eksemplar `label_status = pending`, verifikasi fisik manual |
| G-2 | **F0 selesai** — C-06 (`book_condition_borrow` ditulis ke kolom yang tidak ada), C-07 (`returnedTo` tidak ada), C-10 (`ScanMode.LOGIN`), SEC-01 (password plaintext di QR) | Bug ini akan menutupi bug baru selama pengujian fitur eksemplar |
| G-3 | **Koneksi test MySQL** untuk I-10..I-14 dan I-27 | `phpunit.xml` memakai sqlite `:memory:`; `lockForUpdate()` no-op → test konkurensi lolos palsu |
| G-4 | **GAP-10 diverifikasi** — printer A4 laser tersedia | Tata letak label `14` belum diuji pada perangkat nyata |
| G-5 | **Persetujuan pemilik** | Implementasi belum dimulai dan tidak akan dimulai tanpa persetujuan eksplisit |

---

## 9. Verdict

**READY WITH CONDITIONS**

Blueprint sekarang koheren secara internal: tidak ada lagi kontradiksi enum, tidak ada jalur status yang buntu, setiap transisi punya guard dan event, setiap tabel punya alasan keberadaan, dan setiap error punya kode yang bisa dipetakan klien. Tiga temuan Critical sudah ditutup dengan keputusan arsitektur yang mengikat (ADR-011, ADR-012, dan definisi ulang accessor `Book`).

Syarat yang harus dipenuhi lebih dulu:

1. **G-1 (GAP-06)** — satu-satunya pertanyaan bisnis yang masih memblokir migrasi data.
2. **G-2 (F0)** — empat bug penghalang diperbaiki sebelum skema disentuh.
3. **G-3 (MySQL test)** — tanpa ini, jaminan anti-double-loan tidak bisa dibuktikan.
4. **G-5 (persetujuan pemilik)** — tidak ada implementasi sebelum ini.

Bila G-1..G-3 terpenuhi, blueprint layak dijadikan acuan implementasi langsung (F1 → F11) oleh developer atau AI CLI.

---

## 10. Pernyataan Batas

- Review ini tidak mengeksekusi DDL, tidak membuat migration, tidak mengubah kode, konfigurasi, atau dependency.
- Seluruh perubahan pada review ini hanya file Markdown di folder `docs/architecture/book-copy-management/`.
- Angka performa, ukuran stiker, dan estimasi beban tetap **estimasi desain**, bukan hasil benchmark.
- Data produksi tidak diakses. Verifikasi terhadap DB hanya pada instance lokal (`books`=15, `borrowings`=0, `members`=2, `users`=4).
