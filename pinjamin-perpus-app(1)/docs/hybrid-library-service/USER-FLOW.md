# USER FLOW — Hybrid Library Service

Status: **DESAIN. Tidak ada kode dibuat/diubah.**

Semua diagram Mermaid di bawah memakai label:

- 🟩 **EXISTING** — alur yang **sudah** berjalan di kode sekarang.
- 🟦 **PROPOSED** — alur baru yang diusulkan.
- 🟥 **GAP** — alur yang **belum bisa** dijalankan sekarang (diblokir bug/keputusan).

---

## 0. Peta Alur

| # | Alur | Status | Halaman |
|---|---|---|---|
| 1 | Pendaftaran anggota di meja (tanpa akun) | 🟥 GAP → 🟦 | Members |
| 2 | Identifikasi & pencarian anggota | 🟩 + 🟦 | Transactions / Members |
| 3 | Peminjaman satu langkah (staff-assisted) | 🟦 | Transactions |
| 4 | Peminjaman dua langkah (mobile → staff) | 🟩 | Confirmations |
| 5 | Pengembalian di meja (dengan denda) | 🟩 + 🟦 | Transactions |
| 6 | Pengembalian via permintaan mobile | 🟩 | Confirmations |
| 7 | Perpanjangan (anggota ajukan → staf setujui) | 🟩 | Confirmations |
| 8 | Perpanjangan langsung oleh staf | 🟥 GAP → 🟦 | Transactions |
| 9 | Pembayaran denda manual (sebagian/penuh) | 🟩 + 🟦 | Fines |
| 10 | Pembayaran denda via gateway | 🟩 | Fines / mobile |
| 11 | Blokir & pemulihan anggota | 🟩 + 🟥 | Members |
| 12 | Migrasi anggota tanpa akun → punya akun | 🟦 | Members |

---

## 1. Pendaftaran Anggota di Meja (tanpa akun) 🟥 → 🟦

### 1.1. Kondisi sekarang — BLOKIR

```mermaid
flowchart TD
    A[Pengunjung datang ke meja] --> B[Staf buka Members → Tambah Member]
    B --> C[Form wajib: NIM/NIP, Nama, Email, Password, HP, Alamat, Tipe]
    C --> D{Staf punya email pengunjung?}
    D -->|Tidak| E[❌ TIDAK BISA LANJUT]
    D -->|Ya| F[Isi password sembarang]
    F --> G[POST /members]
    G --> H{Backend validasi}
    H -->|gagal| I[422: email sudah dipakai / password < 6]
    H -->|lolos| J[Member dibuat, status default]
    J --> K[Staf konfirmasi di halaman Konfirmasi]
    K --> L[Anggota aktif]

    style E fill:#fee2e2,stroke:#dc2626
    style I fill:#fee2e2,stroke:#dc2626
```

**Tiga blokir nyata:**

1. `email` wajib dan unik → pengunjung tanpa email tidak bisa didaftarkan.
2. `password` wajib min 6 → staf harus mengarang password.
3. `nim_nip` wajib di form tetapi **tidak disimpan backend** → staf mengisi field yang hilang.

### 1.2. Alur yang diusulkan

```mermaid
sequenceDiagram
    autonumber
    actor V as Pengunjung
    actor S as Staf
    participant W as Web Staff (Members)
    participant API as POST /api/members
    participant DB as DB (transaction)

    V->>S: Datang tanpa kartu, tanpa aplikasi
    S->>W: Klik "Tambah Member"
    S->>W: Isi Nama, HP, Alamat, Tipe Keanggotaan
    Note over W: Blok "Akun Aplikasi (opsional)" dibiarkan kosong
    S->>W: Pilih status awal: "Aktif langsung"
    W->>API: { name, phone, address, membership_type_id, status: "active" }
    API->>DB: BEGIN
    API->>DB: SELECT MAX(member_id) FOR UPDATE
    DB-->>API: M011
    API->>DB: INSERT members (member_id=M012, user_id=NULL, email=NULL)
    API->>DB: INSERT staff_activity_logs (member.created)
    API->>DB: COMMIT
    API-->>W: 201 { member, has_login_account: false }
    W-->>S: Panel detail terbuka, badge "Tanpa akun aplikasi"
    S-->>V: Kartu anggota bernomor M012
```

**Prasyarat:** DECISION-01 (email opsional), DECISION-02 (nomor identitas), DECISION-16 (kasir boleh daftar).

**Hasil:** anggota bisa langsung meminjam **tanpa** pernah memasang aplikasi. Ini inti Hybrid Library.

---

## 2. Identifikasi & Pencarian Anggota 🟩 + 🟦

### 2.1. Sekarang — tiga jalur terpisah, semuanya terbatas

```mermaid
flowchart LR
    subgraph sekarang[EXISTING]
        A1[Halaman Members<br/>SearchInput] -->|per ketikan| B1[GET /members?search=]
        A2[Transactions<br/>BaseSelect] -->|maks 100 baris| B2[Tidak bisa cari]
        A3[Scan QR anggota] -->|hanya di mobile| B3[Tidak ada di web]
    end

    style B2 fill:#fef3c7,stroke:#d97706
    style B3 fill:#fef3c7,stroke:#d97706
```

**Masalah terukur:**

| Jalur | Batas |
|---|---|
| `MembersView` search | 1 request **per ketikan** (tanpa debounce) |
| `TransactionsView` dropdown | maksimum **100** anggota, tanpa pencarian |
| `FinesView` dropdown | maksimum **200** anggota, tanpa pencarian |
| Pencarian NIM/NIP | `memberService.searchByNimNip` → **rute tidak ada** (404) |
| Pencarian nama/HP | kolom ada, **index tidak ada** (full scan) |
| Scan QR di web | tidak ada |

### 2.2. Alur yang diusulkan

```mermaid
sequenceDiagram
    autonumber
    actor S as Staf
    participant W as Web Staff
    participant API as GET /circulation/lookup
    participant DB as DB

    S->>W: Scan QR / ketik "M012" / ketik "0812…" / ketik ISBN
    W->>W: debounce 400 ms
    W->>API: ?code=…
    API->>DB: deteksi jenis kode (member_id → isbn → book.id → JSON QR lama)
    alt kode = anggota
        DB-->>API: member + policy + kuota + pinjaman aktif + denda
        API-->>W: { kind: "member", eligible_to_borrow, block_reasons[] }
        W-->>S: Kartu anggota + tombol Pinjamkan / Kembalikan
    else kode = buku
        DB-->>API: book + stock + active_loans[]
        API-->>W: { kind: "book", available_stock, active_loans[] }
        W-->>S: Kartu buku + "sedang dipegang siapa"
    else tidak dikenali
        API-->>W: { kind: null }
        W-->>S: "Kode tidak dikenali"
    end
```

**Satu kotak, tiga kemungkinan kode.** Staf di meja tidak perlu memilih mode.

**Batas jujur:** karena tidak ada eksemplar, `active_loans` untuk sebuah judul bisa memuat lebih banyak baris daripada `stock`. Itu bukan bug baru — itu konsekuensi model stok (lihat `BUSINESS-RULES.md` BR-13/BR-14).

---

## 3. Peminjaman Satu Langkah (staff-assisted) 🟦

```mermaid
sequenceDiagram
    autonumber
    actor V as Pengunjung
    actor S as Staf
    participant W as Transactions (tab Meja)
    participant API as POST /api/borrowings
    participant LS as LoanService
    participant DB as DB

    V->>S: Menyerahkan buku + kartu anggota
    S->>W: Scan kartu → kartu anggota
    S->>W: Scan buku → kartu buku
    S->>W: Klik "Pinjamkan"
    W->>API: { member_id, book_id, activate: true, book_condition: "good" }
    API->>API: cek permission borrowings.create DAN borrowings.approve
    API->>LS: createLoan(member, book, activate: true)
    LS->>DB: BEGIN
    LS->>DB: SELECT books FOR UPDATE
    LS->>DB: SELECT members FOR UPDATE
    Note over LS: validasi ulang DI DALAM lock
    LS->>LS: status aktif? denda nol? kuota? stok? duplikat judul?
    alt ada syarat gagal
        LS-->>API: LoanException(code, message)
        API-->>W: 422/409 { code: "BOOK_OUT_OF_STOCK" | … }
        W-->>S: Alert merah, tombol Pinjamkan tetap disabled
    else semua lolos
        LS->>DB: INSERT borrowings (status='active', processed_by, book_condition)
        LS->>DB: INSERT staff_activity_logs (borrowing.activated)
        LS->>DB: COMMIT
        API->>API: publish BOOK_BORROWED (jika anggota punya akun)
        API-->>W: 201 { borrowing }
        W-->>S: Sukses + sisa kuota diperbarui
        S-->>V: Buku diserahkan, jatuh tempo disebut
    end
```

**Perbedaan kunci dari alur sekarang:** satu transaksi, satu halaman, satu klik. Alur dua langkah (alur 4) **tetap ada** dan tetap dipakai mobile.

**Pagar permission:** `activate=true` butuh **dua** permission (`borrowings.create` + `borrowings.approve`). Tidak ada permission baru.

---

## 4. Peminjaman Dua Langkah (mobile → staf) 🟩 EXISTING

```mermaid
sequenceDiagram
    autonumber
    actor M as Anggota (mobile)
    actor S as Staf
    participant MA as Mobile API
    participant WA as Web Staff (Confirmations)
    participant DB as DB

    M->>MA: POST /mobile/borrowings/request { book_id }
    MA->>DB: validasi (aktif, denda, kuota, stok, duplikat)
    MA->>DB: INSERT borrowings (status='pending')
    MA-->>M: "Permintaan berhasil. Tunggu konfirmasi petugas."
    Note over M: Anggota datang ke perpustakaan

    S->>WA: Buka tab "Peminjaman"
    WA->>DB: GET /confirmations → pendingBorrowings[]
    S->>WA: Klik Setujui
    WA->>DB: POST /borrowings/{id}/confirm
    Note over DB: ⚠️ confirm() TIDAK memvalidasi ulang<br/>stok/kuota/denda (BUG BE-05)
    DB->>DB: UPDATE status='pending' → 'active'
    DB-->>M: Notifikasi BORROWING_APPROVED
```

**Masalah yang harus diperbaiki tanpa mengubah alur mobile:** `confirm()` harus memanggil `LoanService::activate()` yang memvalidasi ulang di dalam lock. Bila syarat tidak lagi terpenuhi (buku sudah habis, anggota sudah diblokir), kembalikan `409` dengan alasan yang jelas dan **jangan** aktifkan.

**Batas:** pengajuan `pending` yang menggantung berhari-hari akan gagal saat dikonfirmasi. Staf harus bisa menolak dengan alasan, bukan hanya "tidak bisa".

---

## 5. Pengembalian di Meja (dengan denda) 🟩 + 🟦

```mermaid
sequenceDiagram
    autonumber
    actor V as Pengunjung
    actor S as Staf
    participant W as Transactions (tab Meja)
    participant API as POST /borrowings/{id}/return
    participant LS as LoanService
    participant FS as FineManagementService
    participant DB as DB

    V->>S: Mengembalikan buku
    S->>W: Scan buku atau kartu anggota
    W->>W: Kartu menampilkan pinjaman aktif + sisa waktu
    S->>W: Klik "Kembalikan" pada baris yang tepat
    S->>W: Pilih kondisi buku (wajib)
    W->>API: { book_condition: "good"|"fair"|"poor"|"damaged"|"lost" }
    API->>LS: returnLoan(borrowing, condition)
    LS->>DB: BEGIN
    LS->>DB: SELECT borrowings FOR UPDATE
    alt status sudah 'returned'
        LS-->>API: 409 ALREADY_RETURNED
        API-->>W: Alert "Buku ini sudah dikembalikan"
    else status active/overdue
        LS->>DB: UPDATE status='returned', return_date, book_condition, received_by_user_id
        LS->>FS: generateFromReturn(borrowing, condition, actor)
        FS->>DB: INSERT fine_cases + fine_charges (late / damage / lost)
        alt condition = 'lost'
            LS->>DB: UPDATE books SET stock = stock - 1
        end
        LS->>DB: INSERT staff_activity_logs (borrowing.returned)
        LS->>DB: COMMIT
        API->>API: publish BOOK_RETURNED
        API-->>W: { borrowing, fine, fine_case }
        W-->>S: "Denda Rp 4.500" + tombol "Bayar sekarang"
        S-->>V: Buku diterima, denda diinformasikan
    end
```

**Perbaikan kunci:** seluruh mutasi (status, denda, stok) dalam **satu** transaksi. Sekarang update status terjadi di luar transaksi denda (`AUDIT-BACKEND.md` BE-19).

**Jujur soal denda:** denda kerusakan dihitung otomatis dari `settings` (`fine_damaged`, `fine_lost_mode`). Bila kebijakan perpustakaan adalah "staf memutuskan nominal", itu **DECISION-12** dan belum diimplementasikan.

---

## 6. Pengembalian via Permintaan Mobile 🟩 EXISTING

```mermaid
sequenceDiagram
    autonumber
    actor M as Anggota (mobile)
    actor S as Staf
    participant MA as Mobile API
    participant WA as Web Staff (Confirmations)
    participant DB as DB

    M->>MA: POST /mobile/borrowings/{id}/request-return
    MA->>DB: UPDATE status='active' → 'waiting_return'
    Note over M: Anggota menyerahkan buku fisik ke petugas
    S->>WA: Buka tab "Pengembalian"
    WA->>DB: GET /confirmations → pendingReturns[]
    S->>WA: Pilih kondisi buku, klik Setujui
    WA->>DB: POST /borrowings/{id}/confirm-return { book_condition }
    DB->>DB: UPDATE status='waiting_return' → 'returned'
    DB->>DB: buat fine_case bila terlambat/rusak
    DB-->>M: Notifikasi BOOK_RETURNED
```

**Catatan:** `confirmReturn()` adalah implementasi **kembar** dengan `returnBook()` (`AUDIT-BACKEND.md` BE-19). Keduanya harus memanggil `LoanService::returnLoan()` yang sama, agar aturan denda tidak menyimpang.

---

## 7. Perpanjangan (anggota ajukan → staf setujui) 🟩 EXISTING

```mermaid
sequenceDiagram
    autonumber
    actor M as Anggota (mobile)
    actor S as Staf
    participant MA as Mobile API
    participant WA as Web Staff (Confirmations)
    participant DB as DB

    M->>MA: POST /mobile/borrowings/{id}/extend { reason }
    MA->>MA: cek Setting('max_extensions', 2) ← GLOBAL, abaikan tipe
    MA->>DB: INSERT extension_requests (status='pending')
    S->>WA: Buka tab "Perpanjangan"
    S->>WA: Klik Setujui
    WA->>DB: POST /extensions/{id}/approve
    Note over DB: ⚠️ approve() TIDAK cek borrowing masih active<br/>dan TIDAK dalam transaksi (BUG BE-06)
    DB->>DB: UPDATE borrowings.due_date = +extension_days
    DB->>DB: UPDATE extension_requests.status='approved'
    DB-->>M: Notifikasi EXTENSION_APPROVED
```

**Dua bug yang harus ditutup:** (a) validasi `borrowing.status`, (b) `DB::transaction` + lock. Tanpa itu, perpanjangan bisa disetujui untuk pinjaman yang sudah kembali.

**Inkonsistensi kebijakan:** batas perpanjangan dibaca dari `settings` (global), padahal `membership_types.max_renewals` ada dan `Member::getMaxRenewals()` **tidak pernah dipanggil**. Lihat DECISION-09.

---

## 8. Perpanjangan Langsung oleh Staf 🟥 GAP → 🟦

### 8.1. Sekarang — tidak mungkin

```mermaid
flowchart LR
    A[Anggota datang membawa buku<br/>minta perpanjangan] --> B{Anggota punya aplikasi?}
    B -->|Ya| C[Anggota ajukan sendiri via mobile<br/>staf setujui]
    B -->|Tidak| D[❌ TIDAK BISA DIPERPANJANG]
    style D fill:#fee2e2,stroke:#dc2626
```

Ini **kontradiksi langsung** dengan tujuan Hybrid Library: anggota yang dilayani tanpa aplikasi tidak bisa memperpanjang sama sekali.

### 8.2. Alur yang diusulkan

```mermaid
sequenceDiagram
    autonumber
    actor V as Pengunjung
    actor S as Staf
    participant W as Transactions
    participant API as POST /borrowings/{id}/extend
    participant DB as DB

    V->>S: Minta perpanjangan 7 hari
    S->>W: Buka kartu anggota → pinjaman aktif
    S->>W: Klik "Perpanjang" pada baris
    S->>W: Pilih jumlah hari + alasan
    W->>API: { days: 7, reason: "…" }
    API->>DB: BEGIN + SELECT borrowings FOR UPDATE
    API->>API: cek status active/overdue
    API->>API: cek jumlah perpanjangan < batas (tipe atau global)
    API->>API: cek tidak ada denda / reservasi (bila diputuskan)
    API->>DB: UPDATE due_date = due_date + days
    API->>DB: INSERT staff_activity_logs (extension.approved)
    API->>DB: COMMIT
    API-->>W: { borrowing, new_due_date }
    W-->>S: Jatuh tempo baru tampil
    S-->>V: "Diperpanjang sampai 29 Nov"
```

**Prasyarat:** DECISION-10. Bila jawabannya "tidak", alur ini tidak dibuat dan anggota tanpa aplikasi tetap tidak bisa memperpanjang — konsekuensi yang harus diterima secara sadar.

**Pertanyaan turunan yang harus dijawab bersamaan:** apakah perpanjangan langsung membuat baris `extension_requests` (jejak) atau hanya memperbarui `due_date`? Rekomendasi: **buat baris** dengan `status='approved'` dan `processed_by` terisi, agar riwayat perpanjangan lengkap dan bisa diaudit.

---

## 9. Pembayaran Denda Manual (sebagian/penuh) 🟩 + 🟦

```mermaid
sequenceDiagram
    autonumber
    actor V as Pengunjung
    actor S as Staf
    participant W as Fines
    participant API as POST /fines/{id}/pay-manual
    participant FS as FineManagementService
    participant DB as DB

    S->>W: Cari anggota / klik "Kelola Denda" dari kartu anggota
    W->>W: Tampilkan kasus denda + outstanding (dari summary server)
    S->>W: Klik "Bayar"
    S->>W: Isi nominal (boleh sebagian) + instrumen (cash/transfer/debit/qris)
    W->>API: { amount, manual_method, notes }
    API->>FS: applyManualPayment(fineCase, amount, method, actor)
    FS->>DB: BEGIN
    FS->>DB: SELECT fine_cases FOR UPDATE
    alt amount > outstanding
        FS-->>API: 422 "Nominal melebihi sisa tagihan"
    else valid
        FS->>DB: INSERT fine_transactions (method='manual', manual_method, status='paid')
        FS->>DB: UPDATE fine_cases.paid_amount, outstanding_amount, status
        FS->>DB: UPDATE members.fines (cache)
        FS->>DB: INSERT staff_activity_logs (fine.paid, meta: before/after)
        FS->>DB: COMMIT
        alt outstanding = 0
            FS->>DB: is_blocked_by_fine = false
        end
        API-->>W: { fine_case, receipt }
        W-->>S: "Lunas" atau "Sisa Rp 600"
        S-->>V: Bukti bayar
    end
```

**Perbaikan wajib:** `lockForUpdate` pada `fine_cases` + idempotency. Sekarang dua klik "Bayar" bisa membuat dua transaksi `paid` (`AUDIT-BACKEND.md` BE-18).

**Dua jalur pembayaran yang harus dikonsolidasi:** `POST /fines/{id}/pay-manual` (dipakai UI) dan `POST /members/{id}/pay-fines` (tidak dipakai UI). Pilih satu sebagai jalur resmi, jadikan yang lain delegasi ke service yang sama — **jangan hapus** pada tahap ini.

---

## 10. Pembayaran Denda via Gateway 🟩 EXISTING

```mermaid
sequenceDiagram
    autonumber
    actor M as Anggota (mobile) / Staf
    participant C as Klien
    participant API as POST /fines/{id}/pay-xendit
    participant X as Xendit
    participant WH as Webhook

    C->>API: { amount? }
    API->>API: buat fine_transactions (method='xendit', status='pending')
    API->>X: create invoice
    X-->>API: invoice_url
    API-->>C: { invoice_url }
    C->>X: Buka invoice_url, bayar
    X->>WH: callback
    WH->>WH: verifikasi signature
    WH->>WH: UPDATE fine_transactions.status='paid'
    WH->>WH: UPDATE fine_cases.paid_amount, status
    WH->>WH: sync is_blocked_by_fine
```

**Catatan:** mobile hanya memakai `pay-xendit` (`mobile/fines/{id}/pay-xendit`). Deklarasi `mobile/fines/{id}/pay-midtrans` di `ApiService.kt:565` **tidak punya rute backend** dan akan 404.

**Untuk Hybrid Library:** gateway bukan jalur utama meja (pembayaran di meja = tunai/transfer/QRIS lewat `pay-manual`). Gateway berguna untuk anggota yang memakai aplikasi. Jangan bangun alur gateway baru untuk staf.

---

## 11. Blokir & Pemulihan Anggota 🟩 + 🟥

```mermaid
stateDiagram-v2
    [*] --> pending: registrasi mobile
    [*] --> active: registrasi staf (PROPOSED)
    pending --> active: staf approve
    pending --> blocked: staf reject

    active --> blocked: staf blokir manual
    active --> blocked: denda muncul (otomatis) 🟥
    blocked --> active: staf aktifkan manual
    blocked --> active: denda lunas (otomatis) 🟩

    note right of blocked
        DUA MAKNA dalam satu status:
        1. diblokir staf (keanggotaan)
        2. diblokir sistem (denda)
        is_blocked_by_fine menandai #2,
        tetapi status juga ditimpa.
        → DECISION-03
    end note
```

**Masalah:** `syncMemberOutstandingFines()` menulis `members.status='blocked'` saat ada denda. Ketika denda lunas, status dikembalikan — tetapi **tidak diketahui** apakah sebelumnya `active` atau memang sengaja diblokir staf. Setelah satu siklus denda, riwayat "diblokir manual" hilang.

**Perbaikan (PROPOSED):** `status` hanya diubah oleh aksi staf. Blokir denda dibaca dari `is_blocked_by_fine` — yang **sudah** dicek `EnsureActiveMember:58`. Perubahan ini murni logika, tanpa migration (lihat `AUDIT-DATABASE.md` DB-C).

**Risiko:** anggota yang sudah terlanjur `blocked` karena denda perlu rekonsiliasi sekali jalan, dan butuh jawaban "status asalnya apa" (**DECISION-03**).

---

## 12. Migrasi Anggota Tanpa Akun → Punya Akun 🟦

Ini alur yang **membedakan** Hybrid Library dari sekadar "web staff biasa": anggota yang didaftarkan tanpa aplikasi harus bisa **kelak** memakai aplikasi **tanpa kehilangan riwayat**.

```mermaid
sequenceDiagram
    autonumber
    actor V as Anggota
    actor S as Staf
    participant W as Web Staff (Members)
    participant API as POST /members/{id}/link-account
    participant DB as DB

    Note over V,DB: Anggota sudah punya members.id = 12, user_id = NULL,<br/>dengan 8 riwayat pinjaman
    V->>S: "Saya mau pakai aplikasi"
    S->>W: Buka panel detail anggota → "Aktifkan akun aplikasi"
    S->>W: Isi email + password awal
    W->>API: { email, password }
    API->>DB: BEGIN
    API->>DB: SELECT members FOR UPDATE
    alt members.user_id sudah terisi
        API-->>W: 409 ALREADY_HAS_ACCOUNT
    else email sudah dipakai user lain
        API-->>W: 422 EMAIL_TAKEN
    else valid
        API->>DB: INSERT users (role='member', email, password, status='active')
        API->>DB: UPDATE members SET user_id = new_user.id
        API->>DB: INSERT staff_activity_logs (member.account_linked)
        API->>DB: COMMIT
        API-->>W: 200 { member, has_login_account: true }
        W-->>S: Badge "Tanpa akun" hilang
    end
    V->>V: Login di aplikasi
    V->>V: Riwayat 8 pinjaman lama langsung terlihat
```

**Mengapa ini bekerja tanpa migrasi data:** `borrowings.member_id` → `members.id` (**bukan** `users.id`). Menambahkan `user_id` tidak menyentuh satu pun baris transaksi. Inilah keuntungan terbesar dari pemisahan `users`/`members` yang sudah ada.

**Mengapa ini penting secara bisnis:** tanpa alur ini, anggota yang didaftarkan di meja menjadi "warga kelas dua" — tidak bisa melihat riwayat, tidak bisa membayar denda online, tidak bisa mengajukan perpanjangan.

**Prasyarat:** DECISION-01 (karena `members.email` menjadi nullable, alur ini harus bisa mengisi email yang tadinya kosong). Endpoint `POST /members/{id}/link-account` **belum ada** dan belum masuk `SPESIFIKASI-API.md` §3 — perlu ditambahkan bila alur ini disetujui.

---

## 13. Mesin Status Peminjaman

```mermaid
stateDiagram-v2
    [*] --> pending: mobile request / staff create
    [*] --> active: staff create + activate=true (PROPOSED)

    pending --> active: staff confirm
    pending --> cancelled: staff reject

    active --> waiting_return: anggota minta kembali (mobile)
    waiting_return --> returned: staff confirm-return
    waiting_return --> active: staff reject-return

    active --> returned: staff return (di meja)
    active --> overdue: lewat jatuh tempo
    overdue --> returned: staff return

    cancelled --> [*]
    returned --> [*]

    note right of overdue
        overdue juga DITURUNKAN dari due_date
        (Borrowing::getIsOverdueAttribute)
        → dua sumber kebenaran
    end note
```

**Catatan penting:** `overdue` **tersimpan** di kolom sekaligus **dihitung** dari `due_date`. Accessor `getIsOverdueAttribute()` dan kolom `status='overdue'` bisa berbeda. Kolom hanya diperbarui oleh `POST /borrowings/update-overdue` (permission `borrowings.overdue.update`) atau command terjadwal. Bila job tidak berjalan, kolom `status` tetap `active` padahal sudah lewat jatuh tempo.

**Konsekuensi untuk UI:** semua tampilan "terlambat" harus memakai `is_overdue` (accessor), **bukan** `status === 'overdue'`. `TransactionsView.vue:503` sudah benar (`row.is_overdue || row.status === 'overdue'`); halaman lain harus mengikuti.

---

## 14. Ringkasan Gap per Alur

| Alur | Status | Blokir utama |
|---|---|---|
| 1. Pendaftaran tanpa akun | 🟥 | `POST /members` wajib email+password; form wajib `nim_nip` |
| 2. Pencarian anggota | 🟨 | Tanpa debounce, tanpa index, dropdown maks 100, tanpa scan di web |
| 3. Pinjam satu langkah | 🟦 | Butuh `activate` di `POST /borrowings` + DECISION-04 |
| 4. Pinjam dua langkah | 🟩 | Berjalan, tetapi `confirm()` tidak validasi ulang |
| 5. Kembali di meja | 🟨 | Berjalan, tetapi denda di luar transaksi |
| 6. Kembali via mobile | 🟩 | Berjalan; duplikasi logika dengan #5 |
| 7. Perpanjangan via mobile | 🟩 | Berjalan; `approve()` tidak validasi status |
| 8. Perpanjangan langsung staf | 🟥 | **Endpoint tidak ada**; butuh DECISION-10 |
| 9. Bayar denda manual | 🟨 | Berjalan; tanpa lock, dua jalur endpoint |
| 10. Bayar via gateway | 🟩 | Berjalan untuk mobile |
| 11. Blokir/pemulihan | 🟨 | `status` bermakna ganda |
| 12. Migrasi ke akun | 🟥 | **Endpoint tidak ada** |

**Dua alur merah (8 dan 12) adalah kesenjangan paling serius** terhadap tujuan Hybrid Library: keduanya adalah hal yang **hanya** bisa dilakukan staf untuk anggota tanpa aplikasi, dan keduanya belum ada.
