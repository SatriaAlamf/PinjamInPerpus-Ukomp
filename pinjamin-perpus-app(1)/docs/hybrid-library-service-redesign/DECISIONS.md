# DECISIONS — Catatan Keputusan Bisnis

Berkas ini adalah **catatan resmi keputusan** atas 14 pertanyaan di
[§40 Business Decisions Required](./RE-DESIGN-HYBRID-LIBRARY-AND-CIRCULATION.md#40-business-decisions-required).
Selama sebuah keputusan masih `TERBUKA`, rancangan memakai **rekomendasi teknis**
dan implementasi untuk area itu belum boleh dimulai.

| Field | Nilai |
|---|---|
| Tanggal pencatatan terakhir | 2026-11-22 |
| Diputuskan oleh | Pemilik produk (dikonfirmasi lewat sesi ini) |
| Dokumen acuan | `RE-DESIGN-HYBRID-LIBRARY-AND-CIRCULATION.md` |
| Status | 6 ditetapkan, 8 terbuka |

---

## 1. Rekapitulasi keputusan

| ID | Keputusan | Status | Tanggal |
|---|---|---|---|
| **D-01** | **Persetujuan pendaftaran anggota → Manajemen Member tab "Pengajuan" (opsi b)** | ✅ **DITETAPKAN** | 2026-11-22 |
| D-02 | Staff boleh melayani anggota tanpa akun aplikasi (opsi a) | **TERBUKA** | — |
| **D-03** | **Maksimum 10 buku per satu aksi peminjaman (opsi c)** | ✅ **DITETAPKAN** | 2026-11-22 |
| D-04 | Scan web staff cukup barcode HID (opsi a) | **TERBUKA** | — |
| **D-05** | **Buku terlambat TIDAK boleh diperpanjang (opsi a)** | ✅ **DITETAPKAN** | 2026-11-22 |
| **D-06** | **Satu anggota tidak boleh meminjam 2 salinan judul sama (opsi a)** | ✅ **DITETAPKAN** | 2026-11-22 |
| D-07 | Denda belum dibayar tidak memblokir perpanjangan (opsi b) | **TERBUKA** | — |
| **D-08** | **Riwayat dilindungi FK `restrict` (opsi a)** | ✅ **DITETAPKAN** | 2026-11-22 |
| **D-09** | **Login QR memakai token sekali pakai (opsi b)** | ✅ **DITETAPKAN** | 2026-11-22 |
| D-10 | Jejak audit hanya untuk admin (opsi a) | **TERBUKA** | — |
| D-11 | Approval tidak dapat membatalkan keputusan staff lain (opsi a) | **TERBUKA** | — |
| D-12 | Retensi audit 2 tahun lalu arsip (opsi b) | **TERBUKA** | — |
| D-13 | Status pinjaman `lost` khusus (opsi b) | **TERBUKA** | — |
| D-14 | Koreksi transaksi selesai lewat prosedur audit (opsi b) | **TERBUKA** | — |

---

## 2. Rincian keputusan yang ditetapkan

### D-01 = (b) Persetujuan pendaftaran anggota pindah ke **Manajemen Member**

**Keputusan**: persetujuan/tolak **pendaftaran anggota** tidak masuk Sirkulasi,
melainkan menjadi tab **"Pengajuan"** di halaman Manajemen Member (`/members`).

**Konsekuensi implementasi**

| Area | Dampak |
|---|---|
| Sirkulasi | tetap **5 mode murni transaksi** (Peminjaman, Pengembalian, Perpanjangan, Pengajuan, Riwayat) — Pengajuan hanya memuat 3 jenis transaksi |
| `MembersView.vue` | tambah segmented tab: `Anggota` / `Pengajuan` (badge jumlah pendaftar menunggu) |
| Permission | tombol setujui/tolak memakai `members.approve` / `members.reject`; **tidak** memerlukan `confirmations.view` |
| Badge | badge pendaftaran dihitung di halaman Member; badge Sirkulasi **hanya** transaksi (memperbaiki F-13) |
| Route | `/confirmations` -> redirect `/circulation?tab=requests` (Phase 5); tidak ada redirect khusus pendaftaran |
| Data | sumber `GET /confirmations?type=registration` (atau setara) dipakai halaman Member pada fase transisi |
| Test | pendaftaran disetujui dari `/members` -> status anggota berubah; Sirkulasi tidak menampilkan item pendaftaran |
| Risiko | petugas harus membuka 2 halaman; dimitigasi dengan deep-link dari dashboard (kartu "Pendaftar menunggu") |

Ini juga menghapus percampuran domain yang menjadi salah satu masalah halaman
Konfirmasi lama (satu permission `confirmations.view` untuk dua urusan berbeda).

---
### D-03 = (c) Maksimum **10 buku** per satu aksi peminjaman

**Keputusan**: satu aksi peminjaman di meja dapat memuat maksimal **10 buku**.
Batas ini berlaku di **UI dan server** (bukan hanya UI).

**Konsekuensi implementasi**

| Area | Perubahan |
|---|---|
| Backend | validasi `items` maks 10 di `POST /circulation/loans` dan `.../loans/preview` (`max:10`) |
| Frontend | tombol tambah ke keranjang disabled pada item ke-11 + pesan "Maksimal 10 buku per transaksi" |
| Error | HTTP `422` dengan kode `batch_limit_exceeded` |
| Test | TC-BOR baru: `TC-BOR-11` kirim 11 item → `422` |
| Konstanta | `CirculationService::MAX_BATCH_ITEMS = 10` (satu sumber) |

Catatan: batas 10 **tidak** mengubah kuota anggota (2/3/5/7 buku) — kuota tetap
lebih kecil, sehingga batas 10 hanya relevan untuk staf dengan anggota berkuota
besar (Dosen = 5) ditambah kasus khusus.

---

### D-05 = (a) Buku **terlambat tidak boleh diperpanjang**

**Keputusan**: `status = overdue` **tidak** dapat diperpanjang, baik oleh staff
maupun oleh anggota lewat mobile. Tidak ada pengecualian otomatis.

**Konsekuensi implementasi**

| Area | Dampak |
|---|---|
| `LoanService::extendLoan` | **perilaku berubah**: sebelumnya menerima `['active','overdue']`, sekarang hanya `['active']` |
| `Mobile\BorrowingController::requestExtension` | sudah menolak overdue — **tidak berubah**, sekarang konsisten |
| Aturan bisnis | BR-27 naik dari "rekomendasi" menjadi **aturan tetap** |
| Preview perpanjangan | baris overdue tampil disabled + alasan "Terlambat — tidak dapat diperpanjang. Kembalikan buku terlebih dahulu." |
| Approval perpanjangan | `409 code: loan_overdue` bila pinjaman sudah overdue saat approve |
| Test | `TC-REN-04` ekspektasi menjadi **ditolak** (bukan "sesuai D-05") |
| UI | tombol Perpanjang pada baris overdue disabled, dengan tautan langsung ke mode Pengembalian |
| Risiko | anggota yang terlambat kehilangan opsi perpanjangan; kasus luar biasa perlu jalur pengecualian manual (belum dirancang, di luar lingkup) |

**Perlu dicatat**: ini satu-satunya keputusan yang **mengubah aturan existing
yang lebih longgar** (staff boleh memperpanjang buku terlambat). Regression test
`tests/Feature/` yang memanfaatkan perilaku lama harus diperiksa pada Phase 1.

---

### D-06 = (a) **Tidak boleh** 2 salinan judul yang sama

**Keputusan**: satu anggota tidak dapat meminjam dua salinan **judul yang sama**
pada saat bersamaan, meskipun kuota masih tersedia.

**Konsekuensi implementasi**

| Area | Dampak |
|---|---|
| Aturan | `BR-08` tetap berlaku; `assertCanBorrow` / `hasActiveLoanForBook` **tidak berubah** |
| Keranjang | duplikat judul ditolak saat menambah (`code: duplicate_in_batch`), bukan hanya diperingatkan |
| DB | **tidak perlu** kolom `qty` atau `loan_items`; model stok tetap 1 baris per buku |
| Scan | scan judul yang sudah ada di keranjang → info "sudah ada di keranjang", qty tidak bertambah |
| API | `POST /circulation/loans/preview` menandai `valid: false, reason: duplicate_in_batch` |
| Test | `TC-BOR-06` + `TC-BOR-07` seperti sudah dirancang |

Ini mengonfirmasi model "satu baris = satu buku" dan menghindari perubahan
skema; **tidak ada** penambahan `qty`.

---

### D-08 = (a) Riwayat dilindungi FK `restrict`

**Keputusan**: penghapusan buku/anggota **tidak** boleh menghapus riwayat
transaksi. FK diubah dari `cascade` menjadi `restrict`.

**Konsekuensi implementasi**

| Area | Dampak |
|---|---|
| Migrasi | **M5 disetujui** — `borrowings.book_id`, `borrowings.member_id`, `extension_requests.member_id`, `fine_cases.member_id` → `restrict` |
| `BookController@destroy` | harus menangkap `QueryException` (kode 1451) → `409` "Buku memiliki riwayat transaksi; nonaktifkan sebagai ganti menghapus" |
| `MemberController@destroy` | idem untuk anggota |
| UI | dialog hapus menjelaskan konsekuensi; tombol "Nonaktifkan" sebagai alternatif utama |
| Operasi administratif | bila benar-benar perlu hapus, harus lewat prosedur DBA manual (arsip + hapus eksplisit), bukan UI |
| Test | `TC-REG-04`: hapus buku dengan riwayat → `409`, baris `borrowings` tetap ada |
| Catatan | `return_requests.borrowing_id` tetap `cascade` (request adalah anak pinjaman, bukan riwayat independen) |

Risiko R5 (operasi hapus bisa gagal) kini **diterima secara sadar**.

---

### D-09 = (b) Login QR memakai **token sekali pakai**

**Keputusan**: QR kartu anggota **tidak lagi memuat password**. QR memuat token
sekali pakai (single-use, berumur pendek) yang ditukar menjadi sesi.

**Konsekuensi implementasi**

| Area | Dampak |
|---|---|
| Payload QR anggota | dari `{member_number, password}` → `{type:'member', id, token}` dengan `token` = opaque string 32+ byte |
| Tabel | perlu tabel/kolom token (mis. `member_qr_tokens`: `token_hash`, `member_id`, `expires_at`, `used_at`) — **migrasi baru M7** |
| Masa berlaku | rekomendasi 60 detik, sekali pakai, hash disimpan (bukan plaintext) |
| Endpoint | `POST /auth/qr-login` menukar token → Sanctum token; token QR langsung dihanguskan |
| Kartu lama | kartu yang sudah dicetak dengan password **harus dicetak ulang**; sampai itu terjadi, login QR lama harus dinonaktifkan (bukan dibiarkan) |
| Mobile | layar QR anggota (`/mobile/members/{id}/qr`) menghasilkan token dinamis, bukan payload statis |
| Keamanan | S17 (F-15) tertutup: foto kartu tidak lagi memberi akses permanen |
| Test | QR dipakai dua kali → yang kedua `401`; token kedaluwarsa → `401` |
| Catatan | ini **menambah** 1 migrasi (M7) di luar M1–M6; keputusan arsitektur: token disimpan sebagai hash |

---

## 3. Dampak gabungan pada dokumen lain

| Dokumen | Bagian yang terpengaruh | Status |
|---|---|---|
| `RE-DESIGN-...md` §18 | kelayakan perpanjangan (overdue ditolak) | ✅ disesuaikan (D-05) |
| `RE-DESIGN-...md` §20 | lokasi persetujuan pendaftaran | ✅ sudah sesuai (D-01b) |
| `RE-DESIGN-...md` §26 | BR-27 | ✅ naik jadi aturan tetap |
| `RE-DESIGN-...md` §29 | M1 (+`rejection_notes`), M4, M5 disetujui, M7 baru | ✅ disesuaikan |
| `RE-DESIGN-...md` §32 | S17 mitigasi = token sekali pakai | ✅ tetap (D-09) |
| `RE-DESIGN-...md` §40.1 | ringkasan keputusan ditetapkan | ✅ ditambahkan |
| `CIRCULATION-BUSINESS-RULES.md` | BR-27 tetap, BR-28…BR-31 baru, C1/C3 | ✅ disesuaikan |
| `CIRCULATION-TESTING-PLAN.md` | TC-REN-04 diubah, TC-BOR-11/12, TC-REG-04/05, TC-QR-01…05 (57 → 68) | ✅ disesuaikan |
| `CIRCULATION-API-DESIGN.md` | `max:10`, `batch_limit_exceeded`, `duplicate_in_batch`, `loan_overdue` | ✅ disesuaikan |
| `CIRCULATION-DATABASE-DESIGN.md` | M1 tipe, M5 disetujui, M7 baru, rollback | ✅ disesuaikan |
| `CIRCULATION-UI-UX-SPECIFICATION.md` | baris overdue disabled, batas 10 | ✅ disesuaikan |
| `CIRCULATION-IMPLEMENTATION-ROADMAP.md` | Phase 1 (D-05), Phase 3 (batas 10), Phase 5 (D-01), Phase 6 (M5/M7) | ✅ disesuaikan |

Seluruh penyesuaian di atas **sudah diterapkan** pada dokumen masing-masing
(2026-11-22). Bila ada keputusan baru, baris di tabel ini yang menjadi daftar
periksa agar tidak ada aturan yang saling bertentangan.

---

## 4. Keputusan yang masih memblokir

| Blokir apa | ID | Catatan |
|---|---|---|
| ~~Phase 4 (inbox terpadu)~~ | ~~D-01~~ | ✅ **selesai** — (b) Manajemen Member |
| Phase 2–3 | D-02 | walk-in tanpa akun (default: boleh) |
| Phase 2–3 | D-04 | HID saja (default sudah dipakai) |
| Phase 3 | D-07 | perpanjangan vs denda |
| Phase 4–6 | D-10…D-14 | audit, re-approve, retensi, `lost`, koreksi |

**Tidak ada lagi keputusan yang menghambat Phase 1–4.** Phase 1–3 dapat dimulai
sekarang dengan default yang tertulis; D-02, D-04, D-07 tetap sebisa mungkin
dijawab sebelum Phase 2/3 dimulai karena menyentuh perilaku UI.

Jika tidak dijawab, rancangan memakai rekomendasi teknis yang tertulis di §40 —
tetapi keputusan tetap harus dicatat sebelum fase terkait dimulai.
