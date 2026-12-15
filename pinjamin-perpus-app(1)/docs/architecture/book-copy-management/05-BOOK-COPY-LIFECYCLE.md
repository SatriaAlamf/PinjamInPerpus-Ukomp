# 05 — BOOK COPY LIFECYCLE

Status: **DESIGN ONLY.**
Sumber transisi: `04-REAL-WORLD-WORKFLOWS.md` §10 dan `03-BUSINESS-REQUIREMENTS.md` §6.
Semua transisi di bawah **wajib** berjalan di dalam `DB::transaction` + `lockForUpdate` pada baris `book_copies`.

---

## 1. Tiga Dimensi yang Harus Dipisah

Kesalahan utama sistem lama: satu kolom (`borrowings.book_condition`) mencampur tiga hal berbeda (C-04). Desain baru memisahkannya secara eksplisit.

| Dimensi | Kolom | Nilai | Sifat |
|---|---|---|---|
| **Status sirkulasi** | `book_copies.circulation_status` | `available, reserved, on_loan, maintenance, lost, retired` | Eksklusif — satu nilai saja |
| **Kondisi fisik** | `book_copies.condition` | `excellent, good, fair, poor, damaged` | Ortogonal — bisa `poor` sambil `on_loan` |
| **Status label** | `book_copies.label_status` | `pending, printed, applied, damaged` | Siklus sendiri |

Konsekuensi penting:

- Eksemplar bisa `on_loan` + `condition = poor`. Dua fakta berbeda, dua kolom berbeda.
- `lost` **bukan** kondisi fisik. Buku hilang bisa dalam kondisi apa pun (tidak diketahui).
- `overdue` **bukan** status eksemplar. Overdue adalah properti `borrowings`, dihitung dari `due_date` (BR-CIRC-05).

---

## 2. State Machine — Status Sirkulasi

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

### 2.1 Aturan gerbang (guard) per transisi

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

### 2.2 Transisi yang DILARANG

| Dari → Ke | Alasan |
|---|---|
| `on_loan` → `reserved` | Tidak boleh mengunci ulang eksemplar yang belum kembali |
| `retired` → apa pun | Terminal. Kode tidak pernah dipakai ulang (BR-COPY-08) |
| `lost` → `on_loan` | Harus lewat `available` dulu |
| `maintenance` → `on_loan` | Harus lewat `available` |
| `reserved` → `maintenance` | **Dilarang langsung.** Batalkan reservasi dulu (`reserved` → `available`, T-05), lalu `available` → `maintenance` (T-10). Satu transisi = satu guard, satu event. |
| `available` → `lost` tanpa verifikasi | Melanggar BR-INSP-03/04 |

---

## 3. State Machine — Kondisi Fisik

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

### 3.1 Aturan

| # | Aturan | Alasan |
|---|---|---|
| CD-01 | Kondisi **hanya** berubah lewat aksi eksplisit dengan aktor + alasan | BR-AUDIT-01 |
| CD-02 | Penurunan kondisi ≥ 2 tingkat **wajib** foto bukti | Mencegah sengketa denda |
| CD-03 | `condition = damaged` memaksa `circulation_status = maintenance` | Fisik tidak layak edar |
| CD-06 | Eksemplar baru dengan kondisi `poor`/`damaged` **tidak** boleh langsung `available`; arahkan ke `maintenance` (T-02b) | Mencegah buku rusak masuk sirkulasi |
| CD-04 | `condition` tidak pernah diubah otomatis oleh scheduler | Hindari data fiktif |
| CD-05 | Kondisi saat keluar dicatat di `borrowings.condition_out`; saat kembali di `borrowings.condition_in` | Dasar penentuan denda kerusakan |

### 3.2 Perbandingan kondisi saat pinjam vs kembali

```
condition_out = good, condition_in = good    → tidak ada denda
condition_out = good, condition_in = fair    → usul denda ringan (staff putuskan)
condition_out = good, condition_in = poor    → usul denda sedang (wajib foto)
condition_out = good, condition_in = damaged → usul denda berat + maintenance
condition_out = NULL (data lama)             → TIDAK ada usul otomatis (E-27 rule)
```

---

## 4. State Machine — Label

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

---

## 5. Siklus Hidup Peminjaman (target)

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

---

## 6. Diagram Waktu: Satu Eksemplar dari Pengadaan sampai Retire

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

---

## 7. Tabel Event (sumber audit)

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

---

## 8. Kapan Status Dihitung vs Disimpan

| Nilai | Disimpan? | Sumber |
|---|---|---|
| `circulation_status` | **Ya** | `book_copies` |
| `condition` | **Ya** | `book_copies` |
| `label_status` | **Ya** | `book_copies` |
| `overdue` | Tidak (turunan) | `borrowings.due_date < today` |
| `available_stock` | Accessor (turunan) | `COUNT(book_copies WHERE circulation_status='available')` |
| `borrowed_count` | Accessor (turunan) | `COUNT(book_copies WHERE circulation_status IN ('on_loan','reserved'))` |

> Yang benar-benar disimpan sebagai kolom hanya `books.stock`. `available_stock` dan `borrowed_count` adalah accessor yang menghitung `book_copies`; jangan menurunkannya dari `stock - borrowed_count` karena `stock` mencakup eksemplar `maintenance`/`lost`/`pending_label`. Lihat `06` §5 dan `17` §3.2.

---

## 9. Titik Konsistensi yang Wajib Diuji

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
