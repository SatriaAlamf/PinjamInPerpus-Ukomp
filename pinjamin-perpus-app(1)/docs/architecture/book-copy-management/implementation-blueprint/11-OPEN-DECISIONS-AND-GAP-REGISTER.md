# 11 — Open Decisions and Gap Register
## Book Copy Management — PinjamIn Perpus

> **Aturan:** hal yang menjadi kewenangan pemilik proyek **tidak diputuskan** di dokumen ini. Semua keputusan teknis sudah diambil dan diberi alasan; keputusan bisnis ditandai `[OWNER]`.

---

## 1. Ringkasan Status

| Kategori | Jumlah | Status |
|---|---|---|
| GAP terdahulu (GAP-01..GAP-10) | 10 | **semua diputuskan pemilik** |
| GAP baru hasil audit implementasi (GAP-11..GAP-16) | 6 | 5 diputuskan, 1 tetap desain (GAP-16) |
| ADR (keputusan arsitektur) | 20 | 12 lama + 6 baru + **2 hasil keputusan F0** |
| Asumsi | 9 | terdokumentasi |
| Blocking rilis | **0** | D-01=A, D-02=A (lihat `12`) |

**F1 boleh dimulai.** F2 menunggu audit staging `13` §3. F10 menunggu uji cetak label.
**Catatan:** GAP-12 dan GAP-14 diputuskan dalam bentuk **revisi konsep** (D-07=B′, D-09=B′) — lihat `12` §3–§4.

---

## 2. Register GAP

| GAP | Permasalahan | Dampak | Alternatif | Rekomendasi | Keputusan Pemilik | Blocking |
|---|---|---|---|---|---|---|
| **GAP-01** | Siapa boleh `retire` eksemplar? | Bila kasir boleh, risiko kehilangan koleksi tanpa kontrol | (a) admin saja; (b) admin + `book_manager` | (b) dengan kontrol tambahan | **B — admin + `book_manager`**, alasan ≥30 char + notifikasi admin + laporan bulanan | tidak |
| **GAP-02** | Format kode final: 16 char atau ULID di QR? | Ukuran QR & label | (a) `PIP-EX-XXXX-XXXX`; (b) `PIP-EX-{ULID}` | (a) 16 char (ADR-001/010) | **A — 16 char** | tidak |
| **GAP-03** | Reservasi/waitlist masuk scope? | Ekspektasi anggota | (a) tanpa reservasi; (b) waitlist | **(a) tanpa reservasi sama sekali** (ADR-009 revisi) | diputuskan: reservasi dihapus | tidak |
| **GAP-04** | Multi-item per transaksi? | Skema & endpoint | (a) `loan_batch_id`; (b) satu item | **(a)** (ADR-003) | sudah diputuskan desain | tidak |
| **GAP-05** | Denda per eksemplar? | Struktur denda | (a) `fine_cases.book_copy_id`; (b) per peminjaman | **(a)** dengan kolom nullable | sudah diputuskan desain | tidak |
| **GAP-06** | Apakah `books.stock` akurat? | **Kualitas data dasar migrasi** | (a) akurat → backfill langsung; (b) tidak → semua `pending_label` + verifikasi fisik | (b) backfill mode `draft`, unit `pending_label`, verifikasi fisik sebelum `available` | **A — stok tidak dipercaya; mode `draft` final** | tidak |
| **GAP-07** | Format kode rak baku? | Validasi & seed lokasi | (a) `VARCHAR(20)` bebas; (b) skema baku `A-01-03` | (a) bebas; konsistensi dijaga SOP | **A — bebas** | tidak |
| **GAP-08** | Retensi foto bukti kondisi | Storage & privasi | (a) 3 tahun; (b) permanen; (c) 1 tahun | (a) 1095 hari + job purge | **A — 1095 hari** | tidak |
| **GAP-09** | Logo pada stiker? | Tata letak label | (a) tanpa logo; (b) dengan logo | **(a) tanpa logo** | sudah diputuskan desain | tidak |
| **GAP-10** | Printer label: A4 laser atau thermal? | Ukuran, margin, metode cetak | (a) A4 laser 80×50; (b) thermal roll | (a) A4 laser (ADR-006); thermal ditunda | **A — A4 laser/inkjet**, 8 label/lembar | tidak (uji cetak tetap wajib sebelum F10) |
| **GAP-11** | ISBN wajib & unik dipertahankan? (pengaruh C-01) | Registrasi buku tanpa ISBN | (a) tetap wajib unik; (b) nullable & tidak unik | (a) tetap; perubahan ditunda | **A — tetap wajib & unik** | tidak |
| **GAP-12** | Foto wajib untuk klaim kerusakan/hilang? | Sengketa denda | (a) wajib; (b) opsional; (c) wajib hanya > nominal tertentu | revisi konsep: foto **staff** wajib untuk kerusakan; hilang tanpa foto | **B′ — foto staff wajib untuk kerusakan; hilang memakai berita acara** (ADR-020) | tidak |
| **GAP-13** | `book_manager` boleh mengelola lokasi rak & sesi inspeksi? | Operasional harian | (a) admin-only; (b) `book_manager` juga | (b) untuk lokasi; sesi inspeksi tetap admin-only | **B — lokasi oleh `book_manager`** | tidak |
| **GAP-14** | Apakah anggota boleh memakai scanner? | Lingkup Android | (a) read-only; (b) tidak; (c) **permintaan bertingkat** | revisi konsep: cek kelayakan + ajukan pinjam/kembali/perpanjang, staff konfirmasi | **B′ — anggota dapat mengajukan, staff mengonfirmasi** (ADR-019) | tidak |
| **GAP-15** | Apakah `retired` boleh dibatalkan? | Koreksi kesalahan | (a) tidak; (b) admin dapat membatalkan dengan audit | (a) tidak | **A — tidak dapat dibatalkan** | tidak |
| **GAP-16** | Apakah transaksi historis perlu `book_copy_id` hasil tebakan? | Kelengkapan riwayat | (a) tidak (NULL); (b) backfill probabilistik | **(a) tidak** — mencegah riwayat palsu | sudah diputuskan desain | tidak |

---

## 3. Klasifikasi Keputusan

### 3.1 Keputusan teknis (sudah diambil, tidak perlu persetujuan)

| ID | Keputusan | Alasan |
|---|---|---|
| T-01 | Tabel `locations` terpisah, bukan kolom teks | filter, opname per rak, konsistensi |
| T-02 | `copy_seq` disimpan | generator deterministik, audit stabil, reprint aman |
| T-03 | `active_copy_id` generated + unique | anti double-loan di DB, bukan hanya PHP |
| T-04 | Audit memakai `transaction_audit_logs` | tabel sudah ada & dipakai; menghindari duplikasi |
| T-05 | `checkout_key` untuk idempotency | mencegah batch ganda saat retry |
| T-06 | `SKIP LOCKED` untuk alokasi copy | dua kasir paralel tidak saling menunggu |
| T-07 | Resolver menerima 3 format QR | kompatibilitas stiker lama |
| T-08 | Scanner web memakai `BarcodeDetector` | tanpa dependency baru |
| T-09 | `pending_label` sebagai status awal | mencegah unit tanpa identitas beredar |
| T-10 | Satu sidebar + tab internal | menghindari menu bertingkat |
| T-11 | Test mengikuti konvensi `test_*` | konsisten dengan repo |
| T-12 | Respons API aditif (field baru nullable) | APK lama tetap berfungsi |
| T-13 | Permintaan anggota memakai baris `borrowings` + preferensi eksemplar (tanpa reservasi) | tidak ada tabel permintaan baru (ADR-019) |
| T-14 | Foto bukti milik staff; hilang memakai berita acara | (ADR-020) |

### 3.2 Keputusan bisnis (`[OWNER]`)

| ID | Pertanyaan | Mengapa pemilik |
|---|---|---|
| B-01 | GAP-06 akurasi stok | hanya pustakawan yang tahu kondisi rak |
| B-02 | GAP-10 printer | bergantung perangkat & anggaran |
| B-03 | GAP-01 hak retire | kebijakan kewenangan |
| B-04 | GAP-07 format rak | standar internal perpustakaan |
| B-05 | GAP-08 retensi foto | kebijakan privasi |
| B-06 | GAP-11 ISBN | kualitas data katalog |
| B-07 | GAP-12 foto wajib | kebijakan sengketa denda |
| B-08 | GAP-13 wewenang `book_manager` | struktur organisasi |
| B-09 | GAP-14 scanner anggota | kebijakan layanan |
| B-10 | GAP-15 pembatalan retire | kebijakan koleksi |

### 3.3 Asumsi (bila salah, dampak dicatat)

| ID | Asumsi | Dampak bila salah |
|---|---|---|
| AS-01 | MySQL 8.x produksi | `SKIP LOCKED` / generated column butuh penyesuaian |
| AS-02 | Staff Web diakses desktop/tablet modern (Chrome/Edge) | `BarcodeDetector` tidak tersedia → hanya input manual |
| AS-03 | Jumlah eksemplar < 100.000 | strategi index & paginasi cukup |
| AS-04 | Tidak ada kebutuhan multi-cabang pada fase ini | `locations` tidak perlu `branch_id` |
| AS-05 | Anggota memakai APK versi terbaru setelah rilis | field aditif tetap aman untuk versi lama |
| AS-06 | Satu eksemplar tidak pernah dipindah ke judul lain | retire + registrasi baru |
| AS-07 | Waktu server = zona waktu perpustakaan (Asia/Jakarta) | perhitungan overdue & denda |
| AS-08 | Tidak ada integrasi katalog eksternal (ISBN lookup) | registrasi manual |
| AS-09 | Label dicetak di printer yang dapat mencetak 100% skala | ukuran label meleset bila "fit to page" |

---

## 4. Architecture Decision Records

### ADR-001 — Identitas ganda: ULID internal + `copy_code` manusiawi

**Status:** Accepted
**Konteks:** QR harus terbaca manusia saat stiker rusak; ID sekuensial rentan enumerasi.
**Keputusan:** `book_copies.ulid` (26 char) untuk internal/API; `book_copies.copy_code` (16 char) untuk QR, stiker, komunikasi.
**Konsekuensi:** dua kolom unik; generator harus menjaga keduanya; UI menampilkan `copy_code` saja.

### ADR-002 — Tiga dimensi orthogonal

**Status:** Accepted
**Keputusan:** `circulation_status`, `condition`, `label_status` terpisah; `overdue` turunan dari `due_date`.
**Konsekuensi:** 3 badge di UI; validasi transisi dan kondisi terpisah; laporan dapat memfilter independen.

### ADR-003 — `loan_batch_id`, bukan tabel `loan_items`

**Status:** Accepted
**Keputusan:** satu baris `borrowings` per eksemplar; batch ditandai ULID.
**Konsekuensi:** status per item dapat berbeda; UI mengelompokkan; laporan batch memakai `GROUP BY`.

### ADR-004 — `books.stock` sebagai cache turunan

**Status:** Accepted
**Keputusan:** `stock` dihitung dari `book_copies` (bukan `retired`/`lost`); `available_stock` tetap accessor.
**Konsekuensi:** observer wajib; rekonsiliasi berkala; klien lama tetap mendapat `stock`.

### ADR-005 — `overdue` diturunkan

**Status:** Accepted
**Keputusan:** status eksemplar tidak mengenal `overdue`; keterlambatan dihitung dari `borrowings.due_date`.
**Konsekuensi:** tidak perlu job untuk mengubah status unit; cache `borrowings.status` boleh ada untuk tampilan.

### ADR-006 — Cetak label: browser print dulu

**Status:** Accepted
**Keputusan:** render HTML/CSS mm + `window.print()`; PDF server/thermal menyusul.
**Konsekuensi:** presisi bergantung printer & pengaturan skala; QA cetak nyata wajib.

### ADR-007 — `needs_investigation`, bukan tabel investigasi

**Status:** Accepted
**Keputusan:** flag + timestamp pada `book_copies`, diset setelah 2 sesi `not_found`.
**Konsekuensi:** tidak ada riwayat tindak lanjut multi-langkah; cukup untuk fase ini.

### ADR-008 — Tooling test frontend ditunda

**Status:** Deferred
**Konsekuensi:** QA web manual + UAT wajib; risiko regresi lebih tinggi; dicatat sebagai utang teknis.

### ADR-009 — Tanpa waitlist dan tanpa reservasi

**Status:** Accepted (revisi F0)
**Keputusan:** tidak ada fitur reservasi sama sekali. Anggota hanya mengajukan permintaan; eksemplar ditentukan staff saat serah terima. Tidak ada `reserved`, `reserved_until`, atau job rilis.
**Konsekuensi:** stok tidak pernah terkunci oleh permintaan; risiko eksemplar yang dipindai sudah diambil orang lain diselesaikan staff dengan memilih eksemplar lain atau menolak.

### ADR-010 — Payload QR = `copy_code` polos

**Status:** Accepted
**Konsekuensi:** resolver harus mengenali format lama; QR lebih pendek & tahan lama.

### ADR-011 — Pengembalian memakai `outcome`

**Status:** Accepted
**Keputusan:** `borrowings.outcome` (`returned_good|returned_damaged|lost|cancelled`); `book_condition` tetap untuk kompatibilitas.
**Konsekuensi:** UI form kondisi; test legacy; laporan memakai `outcome`.

### ADR-012 — Double-loan dicegah di DB

**Status:** Accepted
**Keputusan:** `active_copy_id` generated + unique index.
**Konsekuensi:** `status` harus disertakan agar `overdue`/`pending` tetap menahan slot; SQLite test memakai pendekatan service.

### ADR-013 — Audit memakai `transaction_audit_logs`

**Status:** Accepted (baru)
**Konteks:** kode sudah memiliki `transaction_audit_logs` + `AuditLogger`; dokumen lama mengusulkan tabel `audit_logs` baru.
**Keputusan:** tidak membuat tabel audit baru. `subject_type='BookCopy'`, aksi `copy.*`.
**Konsekuensi:** satu jalur audit; `book_copy_events` tetap untuk riwayat yang dilihat staf.

### ADR-014 — Edit eksemplar dibatasi whitelist

**Status:** Accepted (baru)
**Keputusan:** `copy_code`, `ulid`, `book_id`, `copy_seq` imutabel; field terlarang ditolak `422 IMMUTABLE_FIELD`.
**Konsekuensi:** UI tidak menampilkan field tersebut pada form edit; koreksi identitas = retire + registrasi.

### ADR-015 — `copy_seq` disimpan

**Status:** Accepted (baru)
**Konteks:** generator berbasis `MAX(copy_seq)` membutuhkan kolom stabil; `COUNT(*)` tidak stabil saat retire.
**Keputusan:** `copy_seq SMALLINT UNSIGNED` + unique `(book_id, copy_seq)`.
**Konsekuensi:** audit "salinan ke-N" akurat; batas 9999 per judul.

### ADR-016 — Konvensi test repo

**Status:** Accepted (baru)
**Keputusan:** `public function test_*`; ID requirement di docblock bila perlu.
**Konsekuensi:** traceability dilakukan lewat tabel di `09` §12, bukan prefix nama.

### ADR-017 — Scanner web tanpa dependency

**Status:** Accepted (baru)
**Keputusan:** `BarcodeDetector` + `getUserMedia`; fallback input manual; tidak menambah library.
**Konsekuensi:** dukungan browser terbatas pada Chromium modern; Firefox/Safari memakai input manual; scanner USB tetap berfungsi.

### ADR-018 — Menu Eksemplar tunggal + tab

**Status:** Accepted (baru)
**Keputusan:** satu entri sidebar `/copies` + 8 tab internal.
**Konsekuensi:** sidebar tetap ringkas; tab bar harus responsif (scroll horizontal di mobile).

### ADR-019 — Permintaan anggota per eksemplar tanpa reservasi

**Status:** Accepted (baru, hasil D-09=B′; direvisi: reservasi dihapus)
**Konteks:** anggota perlu mengajukan peminjaman/pengembalian/perpanjangan, tetapi staff tetap pemegang keputusan. Reservasi mengunci stok dan menimbulkan antrean/expiry yang tidak diinginkan, sehingga dihapus dari fase ini.
**Keputusan:**
1. Permintaan pinjam memakai baris `borrowings` berstatus `pending`; `book_copy_id` **NULL** sampai staff mengonfirmasi.
2. Bila anggota memindai eksemplar, kode disimpan sebagai `requested_copy_code` (preferensi, bukan alokasi).
3. Konfirmasi staff memilih eksemplar `available`, memeriksa ulang kuota/denda/kondisi, lalu set `book_copy_id` dan `on_loan`.
4. Bila preferensi tidak tersedia, staff memilih eksemplar lain atau menolak.
5. Pengembalian memakai `waiting_return` (eksemplar tetap `on_loan`); perpanjangan memakai `extension_requests`.
6. Permintaan `pending` > 7 hari dibatalkan otomatis (job), tanpa efek stok.
**Konsekuensi:** tidak ada `reserved`/`reserved_until`; `active_copy_id` hanya terisi saat transaksi aktif; batas 3 permintaan aktif; tidak ada auto-approve.

### ADR-020 — Bukti foto adalah milik institusi, bukan kewajiban anggota

**Status:** Accepted (baru, hasil D-07=B′)
**Konteks:** foto kondisi hanya mungkin bila buku ada; kehilangan tidak dapat difoto. Bukti dari anggota lemah untuk sengketa.
**Keputusan:**
1. Foto kerusakan diambil **staff** pada check-in/inspeksi/pemeliharaan dan **wajib** untuk `returned_damaged`, kondisi `poor`/`damaged`, serta pemeliharaan `moderate`/`severe`.
2. Kehilangan memakai **berita acara** (`declaration`, `search_evidence`, `declared_by`) + bukti penggantian; **tanpa** foto buku.
3. Foto dari anggota bersifat pendukung dan opsional.
**Konsekuensi:** field `photos[]` wajib divalidasi server saat kondisi rusak; `report-lost` memerlukan field deklarasi; foto tetap privat (retensi D-05).

---

## 5. Risiko yang Dapat Diterima

| ID | Risiko | Mengapa diterima | Mitigasi |
|---|---|---|---|
| RA-01 | Tidak ada unit test frontend | ADR-008, sumber daya | UAT wajib + checklist |
| RA-02 | `BarcodeDetector` tidak universal | mayoritas staf memakai Chromium | input manual selalu ada |
| RA-03 | Cetak label bergantung printer | GAP-10 belum diputuskan | uji cetak sebelum G-4 |
| RA-04 | Riwayat historis tanpa eksemplar | mencegah data palsu | label "pra-eksemplar" |
| RA-05 | `books.stock` bisa drift sementara | observer + rekonsiliasi | monitoring drift harian |
| RA-06 | ISBN tetap wajib | GAP-11 ditunda | input ISBN dummy tidak disarankan; dokumentasikan |
| RA-07 | Satu kasus maintenance terbuka dijaga aplikasi | partial index tidak portabel | lock baris + test |
| RA-08 | Foto opsional untuk kerusakan | GAP-12 | UI mendorong unggah |

---

## 6. Risiko Teknis (daftar pantau)

| ID | Risiko | Dampak | Probabilitas | Mitigasi |
|---|---|---|---|---|
| RT-01 | Generated column tidak tersedia di MySQL lama | anti double-loan gagal | rendah (asumsi MySQL 8) | cek versi sebelum F1; fallback lock + test |
| RT-02 | Deadlock dua checkout | 500 | sedang | urutan lock tetap + retry 2x |
| RT-03 | Backfill membuat unit berlebih | stok salah | tinggi bila GAP-06 tidak dijawab | mode draft + verifikasi fisik |
| RT-04 | Label salah tempel | riwayat tidak dipercaya | sedang | verifikasi scan wajib |
| RT-05 | Regresi endpoint `scan-return` | salah pengembalian | sedang | test ambiguitas |
| RT-06 | N+1 saat daftar | lambat | sedang | eager load + paginasi |
| RT-07 | APK lama tidak kompatibel | anggota gagal pinjam | rendah | kontrak aditif |
| RT-08 | Scope creep UI | halaman lain berubah | sedang | checklist review |

---

## 7. Log Keputusan yang Sudah Ditutup

| Tanggal | Keputusan | Alasan |
|---|---|---|
| audit | Audit pakai `transaction_audit_logs` | tabel sudah tersedia dan dipakai |
| audit | `copy_seq` ditambahkan | generator deterministik |
| audit | ISBN tetap wajib (GAP-11) | menghindari perubahan katalog di luar scope |
| audit | Hanya 1 menu sidebar | prinsip navigasi sederhana |
| audit | Test memakai `test_*` | konsistensi repo |

---

## 8. Tindak Lanjut Rapat Keputusan

**Sudah selesai (F0):**

| Keputusan | Nilai |
|---|---|
| GAP-01 | B — admin + `book_manager`, dengan kontrol |
| GAP-02 | A — 16 karakter |
| GAP-06 | A — stok tidak dipercaya, mode `draft` |
| GAP-07 | A — kode rak bebas |
| GAP-08 | A — retensi 1095 hari |
| GAP-10 | A — A4 laser/inkjet |
| GAP-11 | A — ISBN tetap wajib |
| GAP-12 | B′ — foto staff untuk kerusakan; hilang via berita acara |
| GAP-13 | B — lokasi oleh `book_manager` |
| GAP-14 | B′ — anggota dapat mengajukan, staff konfirmasi |
| GAP-15 | A — retire tidak dapat dibatalkan |

**Langkah berikutnya (bukan keputusan):**

1. Jalankan audit `13` §3 di staging (read-only).
2. Mulai F1 (migration) — tidak lagi terblokir.
3. Backfill `draft` + verifikasi V-1..V-5.
4. Uji cetak label (`13` §7) sebelum F10.
5. Konfirmasi akhir D-07/D-09 cukup dengan tanda tangan `12` §8.
