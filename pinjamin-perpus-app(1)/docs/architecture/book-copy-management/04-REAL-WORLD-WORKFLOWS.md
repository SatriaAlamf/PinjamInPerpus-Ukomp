# 04 — REAL-WORLD WORKFLOWS

Status: **DESIGN ONLY.**
Semua alur di bawah memperhitungkan kondisi tidak normal, bukan hanya happy path.

---

## 1. Aktor & Konteks Fisik

| Aktor | Tempat | Perangkat | Keterbatasan nyata |
|---|---|---|---|
| Visitor | mana saja | Mobile | Tanpa akun |
| Member | mana saja / di perpustakaan | Mobile | Sinyal buruk di rak belakang |
| Staff | meja sirkulasi | Web desktop + scanner USB/kamera | Antrean, waktu proses < 60 detik |
| Staff | rak (stock opname) | Web tablet / mobile | Harus mobile, sering offline |
| Admin | ruang kerja | Web desktop | Butuh laporan & konfigurasi |

---

## 2. Workflow: Peminjaman (Member Mengajukan via Mobile)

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

### Titik rawan

| Titik | Risiko | Mitigasi |
|---|---|---|
| Dua member mengajukan judul yang sama, sisa 1 eksemplar | Reservasi ganda | Reservasi memakai `lockForUpdate` pada baris `book_copies`; bila gagal → 409 |
| Member tidak datang | Eksemplar terkunci `reserved` selamanya | Reservasi kedaluwarsa otomatis (`reserved_until`, default +24 jam) via command harian |
| Staff scan eksemplar berbeda dari yang direservasi | Fisik tidak sesuai sistem | Tolak, tampilkan pilihan: "ganti eksemplar" (butuh alasan) |
| Staff salah pilih member | Buku tercatat ke orang lain | Konfirmasi ganda: tampilkan nama + foto + member_id sebelum commit |

---

## 3. Workflow: Peminjaman Langsung di Meja (Walk-in)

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

---

## 4. Workflow: Pengembalian

Pengembalian **wajib** pemeriksaan kondisi. Dua tingkat:

### 4.1 Pemeriksaan Standar (default, < 30 detik)

Dilakukan bila tidak ada indikasi masalah.

| Item | Input | Nilai |
|---|---|---|
| Sampul | radio | baik / lecet / sobek / hilang |
| Halaman | radio | lengkap / ada coretan / ada sobek / ada halaman hilang |
| Kelengkapan | checkbox | lampiran/CD/peta ada |
| Bau/kelembapan | checkbox | normal / apek |
| Hasil | otomatis | `excellent` / `good` / `fair` |

### 4.2 Pemeriksaan Mendalam (eskalasi)

Dipicu bila:
- hasil standar = `poor` atau ada item "hilang"/"sobek",
- kondisi tercatat saat pinjam berbeda tingkat ≥ 2,
- member melaporkan kerusakan,
- eksemplar pernah maintenance dalam 90 hari terakhir.

Wajib: foto minimal 2 (keseluruhan + titik kerusakan), kategori kerusakan, deskripsi, estimasi biaya.

### 4.3 Alur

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

### 4.4 Membedakan kerusakan lama vs baru

Kunci: **kondisi tercatat saat peminjaman diserahkan**.

1. Saat checkout, staff mencatat `condition_out` (default = kondisi eksemplar saat itu).
2. Saat return, `condition_in` dibandingkan.
3. Bila `condition_in` lebih buruk dari `condition_out` **dan** ada bukti foto → usulan denda kerusakan.
4. Bila tidak ada `condition_out` (data lama) → **tidak** boleh menagih denda kerusakan otomatis. Harus keputusan staff dengan catatan alasan.

> Ini menjawab requirement "Jangan otomatis mengenakan denda kerusakan hanya berdasarkan perubahan kondisi".

---

## 5. Workflow: Perpanjangan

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

---

## 6. Workflow: Inspeksi Rutin (Stock Opname)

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

**Aturan keras:** eksemplar `on_loan` yang tidak ditemukan di rak **tidak boleh** diubah menjadi `lost`. Hanya bisa `lost` setelah proses verifikasi terpisah (lihat 4.10 edge case #8).

---

## 7. Workflow: Maintenance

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

---

## 8. Workflow: Kehilangan

Dua jalur berbeda, jangan dicampur:

### 8.1 Hilang saat dipinjam

```
Member lapor / staff temukan saat return
  -> staff pilih outcome = "Hilang" pada layar pengembalian
  -> borrowing -> returned (condition_in = NULL)
  -> eksemplar -> lost
  -> fine_case type=lost (replacement_price)
  -> member diblokir sampai lunas
```

### 8.2 Hilang di rak (tidak ditemukan saat inspeksi)

```
Inspeksi: not_found (2 sesi berturut-turut)
  -> sistem membuat "copy_investigation" (tugas verifikasi), BUKAN status lost
  -> staff cek: salah rak? sedang dipinjam? di meja? di lemari?
  -> jika terkonfirmasi hilang -> aksi admin: mark lost + alasan + tanggal
  -> jika ditemukan -> clear flag, catat event
```

---

## 9. Edge Cases (28 skenario)

Format: **Kondisi awal → Pemicu → Validasi → Tindakan sistem → Tindakan manusia → Perubahan data → Notifikasi → Audit**

### E-01 QR rusak / tidak terbaca
- Awal: eksemplar `available`, stiker sobek.
- Pemicu: scan gagal berulang.
- Validasi: staff memilih "input kode manual".
- Sistem: lookup `copy_code` (normalisasi: uppercase, buang spasi/dash, `O→0`, `I/L→1`).
- Manusia: verifikasi visual judul cocok.
- Data: tidak berubah; catat event `qr_unreadable` dengan alasan.
- Notifikasi: task ke admin "cetak ulang label".
- Audit: `book_copy_events` + `audit_logs`.

### E-02 QR hilang total (stiker lepas)
- Sama dengan E-01, tetapi lookup gagal → staff cari via judul + daftar eksemplar, pilih manual.
- Sistem wajib menampilkan peringatan "identifikasi manual, pastikan fisik cocok".
- Data: event `manual_identification`.

### E-03 QR tertukar antar eksemplar
- Awal: dua eksemplar kondisi berbeda.
- Pemicu: staff menyadari setelah scan.
- Validasi: sistem menolak transisi bila `copy_code` menunjuk eksemplar berstatus tidak sesuai.
- Manusia: hentikan transaksi, laporkan.
- Data: **tidak ada perubahan otomatis**; dibuat tiket `label_mismatch`; admin melakukan "rebind label" (cetak ulang + catat).
- Audit: wajib, karena integritas identitas dipertanyakan.

### E-04 Eksemplar sudah dipinjam, dipinjam lagi
- Validasi: `circulation_status != on_loan` (dengan row lock).
- Sistem: 409 `COPY_NOT_AVAILABLE`, sertakan peminjam saat ini **hanya untuk staff**.
- Data: tidak berubah.

### E-05 Eksemplar sedang `reserved`
- Validasi: hanya bisa dipinjam oleh member yang memegang reservasi (`reserved_for_member_id`).
- Bila staff memaksa: butuh `override_reason` + role admin.

### E-06 Buku rusak saat pengembalian
- Awal: `condition_out = good`, hasil inspeksi `poor`.
- Sistem: usul denda kerusakan (tidak auto-commit).
- Manusia: konfirmasi nominal.
- Data: `condition= poor`, `circulation_status = maintenance`, `fine_case` (damage).
- Notifikasi: member (denda + alasan), staff (tugas perawatan).

### E-07 Buku hilang saat dipinjam
- Data: `borrowing.status=returned`, `outcome=lost`, `condition_in=NULL`, eksemplar `lost`, denda replacement.
- Stok tersedia turun **karena eksemplar keluar dari hitungan**, bukan karena `decrement`.

### E-08 Buku hilang di rak
- Data: **tidak ada perubahan status** pada inspeksi pertama.
- Setelah 2 sesi + verifikasi admin: `circulation_status = lost`, `lost_reported_at`, alasan.

### E-09 Buku ditemukan kembali
- Awal: `lost`.
- Aksi: admin "found" → `available` (atau `maintenance` bila kondisi buruk).
- Data: event `found`; denda kehilangan yang sudah dibayar **tidak** otomatis direfund (keputusan manual).
- Notifikasi: member terkait (opsional).

### E-10 Buku tanpa ISBN
- Validasi: `isbn` nullable (setelah migrasi). Duplikat ISBN diizinkan (multi-edisi).
- Data: `isbn = NULL`, `internal_ref` opsional.

### E-11 Buku baru belum punya QR
- Awal: `book_copies` dibuat via bulk generate, `label_status = pending`.
- Sistem: eksemplar **tidak** boleh masuk status `available` sampai label dicetak & ditempel (`label_status = applied`).
- Alasan: mencegah eksemplar tak teridentifikasi beredar.

### E-12 Staff salah scan (buku lain)
- Sistem: tampilkan judul + copy_code + konfirmasi; jika tidak sesuai target → tombol "Batal scan".
- Data: `scan_attempts` tidak disimpan sebagai event (noise), kecuali jika menyebabkan transisi.

### E-13 Staff salah pilih member
- Sistem: langkah konfirmasi wajib menampilkan nama + member_id + foto.
- Bila sudah commit: hanya bisa dibatalkan lewat koreksi transaksi oleh admin (audit wajib), bukan delete.

### E-14 Dua staff scan eksemplar sama bersamaan
- Validasi: `SELECT ... FOR UPDATE` pada `book_copies` + cek status.
- Sistem: satu berhasil, satu dapat 409.
- Data: hanya satu transisi.
- Audit: kedua percobaan dicatat (yang gagal sebagai `rejected_conflict`).

### E-15 Internet terputus saat scan
- Mobile: scanner tetap jalan (ML Kit on-device), lookup gagal → state `Offline`.
- Dashboard: antrean scan lokal (in-memory), kirim ulang saat pulih; **jangan** auto-retry transisi tanpa idempotency key.
- Data: tidak ada partial write karena semua transisi server-side atomic.

### E-16 Pembayaran denda pending
- Awal: `fine_transaction.status = pending`.
- Validasi: member tetap diblokir dari peminjaman (`is_blocked_by_fine`).
- Sistem: webhook Xendit memperbarui status (`PaymentWebhookController::xendit`).
- Data: `fine_case.recalculateAmounts()`.
- Catatan: mobile tidak punya polling status → member harus refresh manual. **GAP.**

### E-17 Transaksi gagal di tengah (multi-item)
- Validasi: seluruh operasi dalam satu `DB::transaction`.
- Sistem: rollback total, tidak ada eksemplar yang berubah.

### E-18 Eksemplar dihapus
- Aturan: `book_copies` **tidak boleh** hard delete bila punya histori.
- Implementasi: `retired` + `retired_at`, `retired_reason`. Hard delete hanya bila 0 borrowing, ≤ 1 event (`created`), dan dibuat < 24 jam lalu (`10` §3.8).

### E-19 Buku dipindahkan rak
- Aksi: staff ubah `location_id`; wajib catat `from`/`to`.
- Data: event `location_changed`; histori lokasi lengkap.

### E-20 Inspeksi belum selesai saat sesi ditutup
- Sistem: status sesi `completed_with_gaps`, daftar `not_inspected` disimpan.
- Larangan: tidak boleh menghasilkan status `lost`.

### E-21 Member mengembalikan buku orang lain
- Validasi: `borrowing.member_id` harus cocok dengan member yang menyerahkan, atau staff override dengan alasan.
- Data: event mencatat siapa yang menyerahkan.

### E-22 Eksemplar `retired` di-scan
- Sistem: tampilkan "Eksemplar sudah dikeluarkan dari koleksi" + tanggal + alasan.
- Aksi: tidak ada transisi.

### E-23 Kode eksemplar duplikat (tabrakan generator)
- Validasi: unique index pada `copy_code`.
- Sistem: retry generate maksimum 5×; bila tetap gagal → 500 dengan log.
- Data: tidak ada baris tersimpan.

### E-24 Stiker dicetak dua kali (reprint)
- Sistem: `copy_code` sama; catat event `label_reprinted` dengan jumlah & aktor.
- Larangan: tidak membuat kode baru.

### E-25 Member dengan tunggakan mencoba pinjam via scan
- Validasi: `hasOutstandingFines` → 403 dengan pesan nominal.
- Data: tidak berubah.

### E-26 Buku rusak berat sejak awal (hibah)
- Awal: registrasi eksemplar baru dengan kondisi `poor` atau `damaged`.
- Aturan: tidak boleh langsung `available`. Eksemplar masuk `maintenance` lebih dulu (T-02b, CD-06). Setelah diperbaiki dan kondisi minimal `fair`, baru boleh `available` (T-11).

### E-27 Perpanjangan disetujui saat buku sudah dikembalikan
- Validasi: `extension_request.status = pending` **dan** `borrowing.status = active`.
- Sistem: 409, minta refresh.

### E-28 Dua transaksi menyentuh judul yang sama, sisa 1 eksemplar
- Validasi: reservasi eksemplar pakai `lockForUpdate`; yang kalah mendapat 409.
- Data: hanya satu reservasi.

---

## 10. Matriks Otomatis vs Manual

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
