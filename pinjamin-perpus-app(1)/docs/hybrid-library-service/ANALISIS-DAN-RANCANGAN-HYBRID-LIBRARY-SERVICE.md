# Analisis dan Rancangan — Hybrid Library Service (Staff Assisted & Member Self-Service)

| Field | Keterangan |
|---|---|
| Jenis dokumen | Analisis + rancangan teknis (belum implementasi) |
| Tanggal | 15 November 2026 |
| Ruang lingkup | `backend-laravel`, `web-staff-vite`, skema database, aplikasi mobile (hanya sebagai pembanding kompatibilitas) |
| Metode | Audit read-only: router, views, stores, services, routes, middleware, controller, model, migration, seeder, dependency, config |
| Perubahan kode | Tidak ada |
| Perubahan database | Tidak ada |
| Perubahan `.env` / config | Tidak ada |
| Package baru | Tidak ada |
| Commit / push | Tidak ada |
| Model buku | **Stok total/terpinjam/tersedia** — tanpa sistem eksemplar (book copy) |

Penanda yang dipakai konsisten di seluruh dokumen ini dan dokumen pendukung:

| Penanda | Arti |
|---|---|
| **EXISTING** | Sudah ada dan berjalan di repository |
| **PROPOSED** | Usulan, belum diterapkan |
| **REQUIRES BUSINESS DECISION** | Butuh keputusan pemilik produk — tidak diisi asumsi |
| **GAP** | Belum bisa dijalankan sekarang, diblokir bug atau keputusan |

> Dokumen ini **tidak mengubah** source code, migration, database, akun, role, konfigurasi, maupun data. Seluruh tabel, kolom, endpoint, dan file baru di bawah adalah **usulan**.

**Dokumen pendukung** (detail ada di sana, dokumen ini tidak menduplikasi):

| Dokumen | Isi |
|---|---|
| `AUDIT-BACKEND.md` | Temuan BE-01..BE-27, logika backend aktual |
| `AUDIT-FRONTEND.md` | Temuan FE-01..FE-22, struktur Web Staff |
| `AUDIT-DATABASE.md` | Skema final, index, usulan DB-A..DB-H |
| `BUSINESS-RULES.md` | BR-01..BR-36, DECISION-01..DECISION-16 |
| `SPESIFIKASI-API.md` | Kontrak endpoint, matriks permission |
| `SPESIFIKASI-HALAMAN.md` | Spesifikasi halaman & design system |
| `USER-FLOW.md` | 12 alur Mermaid + gap per alur |
| `IMPLEMENTATION-ROADMAP.md` | Phase 1–5, gate, test scenario, risk register |

---

## 1. Ringkasan Eksekutif

### 1.1. Masalah inti

Perpustakaan PinjamIn berjalan dengan **dua kanal yang tidak setara**:

- **Mobile (anggota)** — anggota mengajukan pinjam, mengembalikan, memperpanjang, dan membayar denda. Semua inisiatif ada di tangan anggota.
- **Web Staff (petugas)** — petugas **hanya bisa menyetujui** apa yang diajukan anggota. Petugas tidak bisa memulai transaksi.

Akibatnya, **anggota tanpa smartphone, tanpa akun, atau tanpa email tidak bisa dilayani sama sekali.** Padahal perpustakaan fisik justru paling sering melayani orang seperti ini: pengunjung yang datang langsung ke meja.

Hybrid Library Service menuntut sebaliknya: **petugas harus bisa menjalankan seluruh operasi perpustakaan dari dashboard, tanpa bergantung pada mobile anggota.** Mobile tetap ada, tetapi menjadi **opsional**, bukan syarat.

### 1.2. Kondisi aktual (terverifikasi)

| Aspek | Fakta |
|---|---|
| Migrasi | 46 file migrasi |
| Model | 28 model Eloquent |
| Route API | 130 binding `permission:`, 56 slug unik |
| Permission | 60 permission, 5 role |
| Distribusi role | `admin` 60, `kasir` 22, `book_manager` 11, `member_manager` 17, `moderator` 4 |
| `DB::transaction` | 21 pemakaian, **nol** di `BorrowingController` |
| Row lock | **0** `lockForUpdate` / `sharedLock` di seluruh aplikasi |
| Audit trail transaksi | **Tidak ada** — `staff_activity_logs` hanya 8 titik tulis (`StaffAccessService` ×5, `RoleController` ×3), nol di sirkulasi/denda/member CRUD |
| Kolom sumber transaksi | **Tidak ada** (`source`/`channel`) di `borrowings`, `extension_requests`, `fine_transactions` |
| Tabel eksemplar | **Tidak ada** — tidak ada `book_copies` |

### 1.3. Tiga blokir terbesar

1. **Pendaftaran anggota tanpa akun tidak mungkin.** `MemberController::store()` mewajibkan `email` + `password` (BE-11). Ini memblokir kebutuhan #1 Hybrid Library Service.
2. **Sirkulasi tidak aman secara konkurensi.** Tidak ada transaksi DB dan tidak ada row lock (BE-01/02/03). Dua staf meminjamkan buku yang sama secara bersamaan dapat menghasilkan stok negatif.
3. **Tidak ada jejak audit.** Tidak ada catatan siapa meminjamkan, siapa menerima kembali, dan lewat kanal apa (BE-13/14). Untuk layanan yang melibatkan uang (denda) dan barang fisik (buku), ini tidak dapat diterima.

### 1.4. Rekomendasi arsitektur

**Satu sumber aturan, banyak kanal.** Ekstrak `LoanService` yang menjadi satu-satunya tempat aturan sirkulasi ditegakkan, lalu arahkan controller staff **dan** controller mobile ke layanan yang sama.

```
Web Staff ──┐
            ├──► LoanService ──► DB (transaction + row lock)
Mobile ─────┘
```

Ini menghapus duplikasi aturan (BE-04) **dan** menyelesaikan konkurensi (BE-01) dalam satu gerakan, tanpa menambah tabel atau permission.

### 1.5. Skala perubahan

| Fase | Isi | Halaman baru | Permission baru | Route baru |
|---|---|---|---|---|
| 1 | Perbaikan fondasi (blocker) | 0 | 0 | 0 |
| 2 | `LoanService` + lock | 0 | 0 | 0 |
| 3 | Kapabilitas staf | 0 | 0 | 0 |
| 4 | Alur lanjutan (bersyarat) | 1 (`/membership-types`) | 0 | 1 |
| 5 | Audit & pengerasan | 0 | 0 | 0 |

**Phase 1–3 menambah nol halaman, nol permission, nol route.** Semua kapabilitas baru menumpang pada permission yang sudah ada.

### 1.6. Yang paling berisiko

- **BE-25 (Critical):** `$request->user()` di route mobile bertipe `User`, bukan `Member`. Controller mobile memanggil `borrowings()`, `getMaxBooksAllowed()`, `fines` yang hanya ada di `Member` → **fatal error** pada hampir semua endpoint mobile peminjaman/denda. Aplikasi anggota praktis tidak berfungsi di jalur auth normal.
- **BE-26 (High):** `resetPassword()` menulis `members.password`, padahal login memeriksa `users.password` → reset password oleh staf **tidak berefek**.

Keduanya adalah **alasan tambahan** mengapa staf tidak boleh bergantung pada mobile sebagai kanal cadangan.

---

## 2. Tujuan dan Ruang Lingkup

### 2.1. Tujuan

1. Petugas dapat **mendaftarkan** anggota baru tanpa email/password (anggota tanpa akun).
2. Petugas dapat **meminjamkan** buku dalam satu tindakan.
3. Petugas dapat **mengembalikan** buku dan menagih denda di meja.
4. Petugas dapat **memperpanjang** pinjaman tanpa anggota mengajukan lewat mobile.
5. Petugas dapat **memblokir & memulihkan** anggota.
6. Petugas dapat **mencari** anggota dengan cepat dan akurat.
7. Seluruh aksi tercatat dalam **audit trail** dengan aktor dan kanal.
8. **Mobile tetap berfungsi** bagi anggota yang memakainya.

### 2.2. Ruang lingkup

**Termasuk:**

- Alur sirkulasi (pinjam, kembali, perpanjang).
- Keanggotaan (daftar, cari, blokir, pulihkan, migrasi akun).
- Denda (hitung, tagih, bayar manual).
- Audit trail.
- Perluasan halaman Web Staff yang ada.
- Usulan skema & API pendukung.

**Tidak termasuk:**

- Sistem buku-copy/eksemplar (dilarang eksplisit).
- Redesign UI.
- Perubahan pada aplikasi mobile (kecuali perbaikan bug yang dicatat, bukan diimplementasikan di sini).
- Implementasi kode apa pun.

### 2.3. Non-goals yang harus dinyatakan

- Dokumen ini **bukan** rencana migrasi data produksi.
- Dokumen ini **bukan** jaminan bahwa usulan bebas bug — semua usulan butuh uji.
- Dokumen ini **tidak** menjawab keputusan bisnis; ia menandainya.

---

## 3. Definisi dan Istilah

| Istilah | Arti dalam dokumen ini |
|---|---|
| **Anggota tanpa akun** | Baris `members` dengan `user_id = NULL`. Tidak bisa login ke mobile. Dilayani sepenuhnya oleh staf. |
| **Anggota berakun** | Baris `members` dengan `user_id` terisi. Bisa login mobile. |
| **Stok total** | `books.stock` — jumlah salinan yang dimiliki perpustakaan. |
| **Stok tersedia** | Turunan: `max(0, stock − COUNT(borrowings WHERE status IN ('pending','active','overdue')))`. **Bukan** kolom. |
| **Pinjaman aktif** | Baris `borrowings` berstatus `pending`, `active`, atau `overdue`. |
| **Staff-assisted** | Transaksi yang dimulai dan diselesaikan oleh petugas di meja. |
| **Self-service** | Transaksi yang dimulai anggota lewat mobile. |
| **Kanal** | Asal transaksi: `web_staff`, `mobile`, atau `system`. |
| **Satu langkah** | Pinjam + aktifkan dalam satu tindakan staf (bukan create lalu confirm). |
| **Baris = buku** | Model data: satu baris `borrowings` mewakili satu buku. Pinjam 3 buku = 3 baris. |
| **Partial return** | Mengembalikan sebagian baris dari pinjaman multi-buku. Berlaku **per baris**, bukan per kuantitas. |

---

## 4. Metode dan Batasan Audit

### 4.1. Metode

Audit dilakukan dengan **membaca** repository, bukan menjalankan aplikasi:

- Membaca seluruh route (`routes/api.php`), middleware, controller, model, migration, seeder.
- Membaca seluruh view, service, store, router, dan komponen `web-staff-vite`.
- Membaca kode mobile **hanya** untuk memverifikasi kompatibilitas endpoint.
- Membaca dokumen arsitektur sebelumnya (`docs/architecture/book-copy-management/`, `docs/rbac/`).

### 4.2. Batasan (dinyatakan jujur)

- **Tidak menjalankan aplikasi, test, atau query ke database.** Semua kesimpulan berasal dari pembacaan statis.
- **Tidak memverifikasi isi data aktual** — hanya struktur & logika.
- **Tidak membaca `.env` atau kredensial.**
- **BE-25 disimpulkan dari pembacaan statis.** Bila ada `setUserResolver` lain di service provider yang tidak terbaca, prioritasnya bisa berubah.
- **`routes/console.php` belum diperiksa detail** untuk jadwal overdue.
- **`PaymentWebhookController` & `XenditService` diperiksa dangkal** (di luar fokus sirkulasi).
- **Tidak ada test sirkulasi/denda/konkurensi yang ada** untuk dijadikan baseline.

### 4.3. Apa yang **tidak** diklaim

Dokumen ini tidak mengklaim:

- bahwa semua bug sudah ditemukan;
- bahwa usulan sudah diuji;
- bahwa keputusan bisnis sudah final.

---

## 5. Kondisi Aktual Sistem

### 5.1. Arsitektur aktual

```mermaid
flowchart LR
    subgraph Klien
        M[Mobile Android<br/>Kotlin + Retrofit]
        W[Web Staff<br/>Vue 3 + Pinia]
    end

    subgraph API["Laravel API"]
        R[routes/api.php<br/>130 permission binding]
        MW[auth:sanctum<br/>staff-only / permission:*<br/>EnsureActiveMember]
        SC[Staff Controllers<br/>BorrowingController<br/>MemberController<br/>FineController]
        MC[Mobile Controllers<br/>Mobile/BorrowingController<br/>Mobile/FineController]
    end

    DB[(MySQL<br/>46 migrasi / 28 model)]

    M -->|mobile/* + publik| R
    W -->|staff routes| R
    R --> MW
    MW --> SC
    MW --> MC
    SC --> DB
    MC --> DB
```

**Catatan kunci:** kedua kanal menulis ke tabel yang sama, tetapi **tidak** berbagi logika. Aturan sirkulasi ada di dua tempat (BE-04).

### 5.2. Alur autentikasi aktual

- **Staf:** login → `users` (email + password) → token Sanctum → middleware `staff-only` (cek role + status) → `permission:*`.
- **Anggota:** login → `MemberAuthController` memverifikasi `users.password` → token pada `User` → `EnsureActiveMember` mencari `Member` untuk cek blokir.

**Cacat:** pada jalur normal, `$request->user()` tetap `User`, tidak di-rebind ke `Member` (BE-25).

### 5.3. Stack terverifikasi

| Lapisan | Teknologi |
|---|---|
| Backend | Laravel (PHP), Sanctum, MySQL |
| Frontend | Vue 3.5, TypeScript, Pinia, Tailwind 3.4, rolldown-vite |
| UI | lucide-vue-next, Headless UI, Chart.js, jspdf/xlsx |
| Mobile | Kotlin + Retrofit (hanya pembanding) |

---

## 6. Peta Dokumen Pendukung

Lihat tabel di bagian atas. Dokumen ini adalah **puncak** dari delapan dokumen; ia merangkum keputusan dan merujuk detail.

```mermaid
flowchart TD
    A[ANALISIS-DAN-RANCANGAN<br/>dokumen ini] --> B[AUDIT-BACKEND]
    A --> C[AUDIT-FRONTEND]
    A --> D[AUDIT-DATABASE]
    A --> E[BUSINESS-RULES]
    A --> F[SPESIFIKASI-API]
    A --> G[SPESIFIKASI-HALAMAN]
    A --> H[USER-FLOW]
    A --> I[IMPLEMENTATION-ROADMAP]
    E --> F
    E --> G
    F --> I
    G --> I
    H --> I
```

---

## 7. Audit Database — Ringkasan

Detail: `AUDIT-DATABASE.md`.

### 7.1. Fakta skema yang menentukan desain

| Fakta | Implikasi |
|---|---|
| `books.stock` = total salinan | Stok tersedia **harus** diturunkan, bukan disimpan |
| `available_stock`/`borrowed_count` adalah **accessor**, bukan kolom | Tidak boleh diperlakukan sebagai kolom |
| `borrowings` = 1 baris per buku | Tidak ada header/detail, tidak ada kolom quantity |
| `borrowings.member_id` → `members.id` (**bukan** `users.id`) | Semua relasi anggota lewat `members` |
| `members.user_id` UNIQUE + nullable | Anggota tanpa akun **didukung skema** |
| `users.status` enum `active|suspended|blocked` | Berbeda dari `members.status` |
| `members.status` enum `active|blocked|pending` | Dua kosakata status yang berbeda |
| `users.role` varchar default `guest` | Bukan enum — role lama bisa ada |
| `borrowings.status` = `pending|active|returned|overdue|waiting_return|cancelled` | State machine punya 6 status |
| `borrowings.book_condition` = `good|fair|poor|damaged|lost` | **Cocok** dengan UI — bukan bug |
| `fine_transactions.method` = `manual|midtrans|xendit` | Dua gateway + manual |
| `fine_payments` **mati** (tidak ada `FinePayment::create`) | Tabel bisa dihapus/diarsipkan |

### 7.2. Celah integritas

- **Tidak ada index** pada `members.name` dan `members.phone` → pencarian full scan.
- **Index duplikat** pada `members.member_id` dan `members.email` → pemborosan.
- **Tidak ada unique constraint** yang mencegah dua pinjaman aktif untuk (buku, anggota) yang sama.
- **`members` tidak punya kolom nomor identitas** — `identity_card` hanya path file; `membership_applications.identity_number` tidak pernah disinkronkan.

### 7.3. Kesimpulan database

Skema **mampu** menampung transaksi Web Staff tanpa duplikasi, karena:

- `members.user_id` nullable sudah mendukung anggota tanpa akun.
- `borrowings` tidak membedakan kanal, jadi staff dan mobile bisa menulis baris yang sama bentuknya.
- `fine_transactions` sudah menampung pembayaran manual.

Yang **belum** ada hanyalah **kolom kanal** dan **tabel audit** — keduanya aditif.

---

## 8. Audit Backend — Ringkasan

Detail: `AUDIT-BACKEND.md`.

### 8.1. Temuan dengan dampak terbesar

| ID | Temuan | Tingkat |
|---|---|---|
| BE-01/02/03 | Tanpa transaksi, tanpa lock, TOCTOU stok | **Critical** |
| BE-25 | Model auth mobile salah (`User` vs `Member`) | **Critical** |
| BE-04 | Aturan sirkulasi terduplikasi staff vs mobile | High |
| BE-11 | Pendaftaran wajib email+password | High |
| BE-13/14 | Tidak ada audit trail & kolom kanal | High |
| BE-21 | `show()` eager-load relasi `returnedTo` yang tidak ada → 500 | High |
| BE-23 | `book_condition_borrow` dibuang diam-diam | High |
| BE-26 | Reset password tidak berefek | High |
| BE-05 | Cek kepemilikan mati di `ExtensionRequestController` → IDOR laten | High |
| BE-06 | `approve()` perpanjangan tidak cek status pinjaman | High |
| BE-07 | Staf tidak bisa perpanjang langsung | Medium |
| BE-08 | Pinjam staf butuh 2 langkah | Medium |
| BE-27 | Drift key `settings` | Medium |
| BE-20 | Dua endpoint pembayaran denda manual | Medium |
| BE-12 | `generateMemberId` MAX+1 race | Medium |

### 8.2. Pola yang berulang

1. **Validasi hanya di satu titik.** `confirm()` tidak memvalidasi ulang apa pun (stok, kuota, denda) — semua kepercayaan diberikan pada `store()`.
2. **Efek samping dicampur.** `syncMemberOutstandingFines()` menulis `members.status`, mencampur status keanggotaan dengan status blokir denda.
3. **Duplikasi jalur.** `returnBook` vs `confirmReturn`; `payManual` vs `payFines`.

### 8.3. Yang sudah baik dan harus dipertahankan

- **Notification orchestrator** dengan idempotency key — pola yang bisa ditiru untuk audit.
- **Pemisahan permission granular** (60 slug) — cukup untuk membatasi aksi baru tanpa menambah permission.
- **Struktur respons standar** (`successResponse`/`errorResponse`).

---

## 9. Audit Frontend — Ringkasan

Detail: `AUDIT-FRONTEND.md`.

### 9.1. Temuan yang menghalangi

| ID | Temuan | Dampak |
|---|---|---|
| FE-01 | Form `MembersView` menandai `nim_nip` **wajib**, padahal field tidak ada di skema/API | Staf mengisi field yang hilang |
| — | `DataTable` hanya pagination/sort **client-side** | Data besar tidak akurat |
| — | `SearchInput` **tanpa debounce** | Request berlebihan |
| — | `vue-toastification` terpasang tapi **tidak didaftarkan** di `main.ts` | Tidak ada toast |
| — | Statistik `FinesView` dihitung **per halaman** | Total salah |
| — | `/settings` tanpa `meta.permission` padahal backend butuh `settings.view` | Menu bocor |
| — | Settings sistem disimpan ke `localStorage` saja; `PUT /settings/{key}` tidak dipakai | Konfigurasi tidak persist |

### 9.2. Yang bisa dipakai ulang

- `DataTable`, `SearchInput`, modal, form field — semua ada, tinggal diperluas.
- `membershipService.ts` sudah ada (5 method) tetapi **tidak pernah dipanggil** — siap dipakai untuk halaman `/membership-types`.
- Design system jelas: primary emerald `#10b981`, font Inter, `rounded-xl`/`rounded-2xl`.

### 9.3. Outlier desain

`FinesView` memakai `rounded-3xl`, palet slate/cyan, dan gradient hero — **berbeda** dari sisa aplikasi. **Jangan** dipakai sebagai acuan halaman baru. Halaman ini juga perlu diselaraskan (PROPOSED).

---

## 10. Matriks Kapabilitas Staf vs Anggota (As-Is)

### 10.1. Kondisi sekarang

| Kapabilitas | Anggota (mobile) | Staf (web) | Catatan |
|---|---|---|---|
| Daftar anggota baru | — (self-register) | ✅ tapi wajib email+password | BE-11 |
| Cari anggota | — | ✅ dasar | Tanpa index/debounce |
| Ajukan pinjam | ✅ | ❌ | Staf hanya approve |
| Pinjamkan langsung | — | ❌ | Butuh 2 langkah |
| Setujui pinjam | — | ✅ | |
| Kembalikan buku | ✅ (ajukan) | ✅ | |
| Setujui kembali | — | ✅ | |
| Perpanjang | ✅ (ajukan) | ❌ langsung | BE-07 |
| Setujui perpanjangan | — | ✅ | |
| Bayar denda manual | — | ✅ | Dua jalur |
| Bayar via gateway | ✅ | ✅ | |
| Blokir/pulihkan | — | ✅ | `status` bermakna ganda |
| Migrasi akun | — | ❌ | Endpoint tidak ada |
| Lihat audit | — | ❌ | Tidak ada |

### 10.2. Kesimpulan

Staf **tidak bisa** memulai transaksi apa pun. Semua inisiatif harus datang dari anggota. Ini adalah **inversi** dari kebutuhan Hybrid Library Service.

---

## 11. Temuan Kritis Terpadu (P0/P1/P2)

### 11.1. P0 — memblokir kebutuhan inti

| ID | Temuan | Memblokir |
|---|---|---|
| BE-11 | `POST /members` wajib email+password | Pendaftaran tanpa akun |
| BE-01/02/03 | Tanpa transaksi/lock | Keamanan sirkulasi |
| BE-25 | Auth mobile salah model | Kesehatan mobile (kanal cadangan) |
| BE-26 | Reset password tidak berefek | Bantuan akun di meja |

### 11.2. P1 — kualitas & kepercayaan

| ID | Temuan |
|---|---|
| BE-04 | Duplikasi aturan |
| BE-07 | Tidak ada perpanjangan langsung staf |
| BE-08 | Pinjam 2 langkah |
| BE-13/14 | Tanpa audit & kanal |
| BE-21/23 | 500 pada detail; kondisi buku hilang |
| BE-05/06 | IDOR laten; approve tanpa validasi |
| FE-01 | Field `nim_nip` palsu |
| — | Statistik denda salah |

### 11.3. P2 — kerapian

| ID | Temuan |
|---|---|
| BE-12 | Race nomor anggota |
| BE-15 | Angka dashboard tidak konsisten |
| BE-17 | N+1 stok |
| BE-18 | `$request->all()` |
| BE-27 | Drift settings |
| BE-20 | Dua jalur bayar |
| — | Toast tidak terdaftar |
| — | Index duplikat |

---

## 12. Prinsip Desain Hybrid Library Service

### 12.1. Tujuh prinsip

1. **Staf tidak boleh butuh mobile.** Setiap operasi harus bisa diselesaikan dari Web Staff.
2. **Mobile opsional, bukan syarat.** Anggota tanpa akun adalah warga kelas satu.
3. **Satu aturan, banyak kanal.** Aturan sirkulasi hidup di `LoanService`, bukan di controller.
4. **Stok tetap turunan.** Tidak ada kolom `available_stock`; tidak ada sistem eksemplar.
5. **Satu baris = satu buku.** Tidak ada header/detail; multi-buku = N baris.
6. **Uang dan barang butuh jejak.** Setiap mutasi tercatat dengan aktor & kanal.
7. **Perluas, jangan duplikasi.** Halaman dan permission yang ada dipakai lebih dulu.

### 12.2. Konsekuensi yang diterima

- **Nol permission baru** di Phase 1–3 → `kasir` tidak bisa mendaftarkan anggota (DECISION-16).
- **Nol halaman baru** di Phase 1–3 → semua fitur masuk ke `MembersView`, `TransactionsView`, `FinesView`.
- **Tidak ada penghapusan transaksi** → koreksi lewat pembatalan.

---

## 13. Keputusan Arsitektur

### 13.1. ADR ringkas

| # | Keputusan | Alternatif yang ditolak | Alasan |
|---|---|---|---|
| A-01 | `LoanService` sebagai satu sumber aturan | Duplikasi di controller staff baru | Menghindari salinan ketiga (BE-04) |
| A-02 | Stok tetap turunan | Kolom `available_stock` tersimpan | Menjaga ADR-004; menghindari drift |
| A-03 | `borrowings` tetap 1 baris/buku | Header+detail+quantity | Perubahan besar, di luar brief |
| A-04 | Nol permission baru (Phase 1–3) | Permission `circulation.*` baru | Piggyback cukup; lebih sedikit migrasi |
| A-05 | Perluas halaman yang ada | Halaman `/circulation` baru | Brief melarang duplikasi halaman |
| A-06 | Audit lewat tabel baru | Memperluas `staff_activity_logs` | Tabel lama hanya untuk aksi staff-account |
| A-07 | `membership_types` otoritatif | `settings` sebagai sumber aturan | `settings` punya key mati (BE-27) |
| A-08 | Blokir denda dipisah dari `members.status` | Memakai `status` untuk dua arti | Menghindari kebingungan semantik |

### 13.2. Yang **tidak** diputuskan di sini

Semua `REQUIRES BUSINESS DECISION` (lihat §23) — terutama apakah anggota tanpa akun boleh meminjam (D-01).

---

## 14. Model Data & Stok

### 14.1. Model stok yang dipertahankan

```
books.stock                = total salinan
active_loans(member)       = COUNT(borrowings WHERE status IN ('pending','active','overdue'))
available_stock(book)      = max(0, books.stock − active_loans(book))
```

**Tidak ada** kolom `available_stock`. **Tidak ada** tabel `book_copies`. **Tidak ada** barcode per-eksemplar.

### 14.2. Mengapa bukan sistem eksemplar

- Brief melarang eksplisit.
- Blueprint 23 dokumen di `docs/architecture/book-copy-management/` adalah **desain saja**, nol kode.
- Menambah eksemplar mengubah `borrowings` (butuh FK ke copy), `returnBook` (butuh status copy), dan laporan — jauh di luar scope.

**Catatan:** ADR-004 (stok sebagai derived cache) dan ADR-012 (generated column + unique index) tetap dihormati sebagai preseden, tetapi **tidak** diimplementasikan.

### 14.3. Satu-satunya mutasi stok di sirkulasi

Saat pengembalian berstatus `lost`: `decrement('stock')`. Tidak ada `increment` di mana pun. Ini berarti:

- Buku hilang mengurangi stok permanen.
- Buku ditemukan kembali **tidak** otomatis menambah stok (perlu tindakan manual).

**REQUIRES BUSINESS DECISION:** apakah buku hilang yang ditemukan kembali menambah stok? (D-11)

---

## 15. Rancangan Identitas & Keanggotaan

### 15.1. Tiga jenis anggota (PROPOSED)

| Jenis | `user_id` | Bisa login | Dilayani |
|---|---|---|---|
| Tanpa akun | `NULL` | Tidak | Staf sepenuhnya |
| Berakun | terisi | Ya | Self-service + staf |
| Staf | — (bukan `members`) | Ya (web) | — |

### 15.2. Perubahan pendaftaran (PROPOSED)

`POST /members` menerima `create_account: false`:

- Bila `false` (default untuk staf): `email` & `password` opsional, `user_id = NULL`.
- Bila `true`: perilaku seperti sekarang (email+password wajib).

**Kompatibilitas:** default perilaku **tidak berubah** untuk pemanggil lama yang tidak mengirim flag ini. Ini penting karena `POST /members` mungkin dipanggil mobile self-register (perlu diverifikasi).

### 15.3. Migrasi akun (PROPOSED — alur 12)

`POST /members/{id}/link-account`:

- Prasyarat: `user_id IS NULL`, email belum dipakai.
- Efek: buat `users`, tautkan `members.user_id`.
- **REQUIRES BUSINESS DECISION:** apakah anggota harus setuju? Apakah password dikirim bagaimana? (D-12)

### 15.4. Nomor identitas

`members` **tidak punya** kolom nomor identitas. `identity_card` hanya path file. **PROPOSED:** tambah `identity_number` (nullable) + sinkron dari `membership_applications.identity_number`.

---

## 16. Rancangan Pencarian Anggota

### 16.1. Kebutuhan

Staf harus bisa menemukan anggota dalam < 1 detik pada 10.000 baris, berdasarkan nama, telepon, atau nomor anggota.

### 16.2. Masalah sekarang

- Tidak ada index pada `members.name` / `members.phone`.
- `SearchInput` tanpa debounce.
- Dropdown maksimal 100 hasil.

### 16.3. Usulan

| Aspek | Usulan |
|---|---|
| Endpoint | `GET /members/search?q=` (PROPOSED) |
| Index | `(name)`, `(phone)`, dan composite `(name, phone)` bila perlu |
| Frontend | Debounce 300ms pada `SearchInput` |
| Hasil | Nama, nomor anggota, telepon, status, jumlah pinjaman aktif |

**REQUIRES BUSINESS DECISION:** apakah pencarian boleh mencocokkan sebagian nomor telepon (risiko privasi)? (D-13)

---

## 17. Rancangan Peminjaman

### 17.1. Tiga jalur (PROPOSED)

| Jalur | Inisiator | Endpoint | Status |
|---|---|---|---|
| A. Staff satu langkah | Staf | `POST /borrowings` + `auto_confirm` | PROPOSED |
| B. Staff dua langkah | Staf | `POST /borrowings` lalu `confirm` | EXISTING |
| C. Mobile | Anggota | `POST mobile/borrowings` | EXISTING |

Semua jalur memakai `LoanService`.

### 17.2. Pratinjau tanpa menulis (PROPOSED)

`GET /borrowings/quote?member_id=&book_id=` mengembalikan:

- stok tersedia,
- sisa kuota,
- durasi & tanggal jatuh tempo,
- denda berjalan yang akan memblokir.

Staf melihat konsekuensi **sebelum** menekan tombol.

### 17.3. Validasi (wajib, di dalam lock)

1. Anggota tidak diblokir.
2. Stok tersedia > 0.
3. Kuota anggota belum penuh.
4. Denda berjalan di bawah ambang blokir.
5. Tidak ada pinjaman aktif duplikat (buku+anggota).

**REQUIRES BUSINESS DECISION:** apakah anggota tanpa akun boleh meminjam? (D-01) — ini memblokir implementasi jalur A untuk anggota tanpa akun.

---

## 18. Rancangan Pengembalian

### 18.1. Masalah sekarang

- `returnBook` dan `confirmReturn` adalah dua implementasi hampir identik.
- Status di-update **sebelum** denda dibuat → bila pembuatan denda gagal, pinjaman sudah `returned` tanpa denda.
- `book_condition` hanya diisi saat kembali; kondisi saat pinjam hilang (BE-23).

### 18.2. Usulan

Satu method `LoanService::returnLoan()`:

1. `DB::transaction` + lock `books` lalu `members`.
2. Validasi status pinjaman (`active`/`overdue`).
3. Hitung denda keterlambatan & kerusakan.
4. Buat `fine_transactions` **di dalam** transaksi.
5. Update status → `returned`, isi `book_condition` (kondisi kembali).
6. Bila `lost`: `decrement('stock')`.
7. Tulis audit log.

**Urutan ini memastikan** status tidak pernah "returned tanpa denda".

### 18.3. Kondisi dua arah (PROPOSED)

| Kolom | Diisi saat | Status |
|---|---|---|
| `book_condition` (ada) | kembali | EXISTING |
| `condition_on_loan` | serah-terima | PROPOSED |

**REQUIRES BUSINESS DECISION:** apakah perpustakaan butuh pencatatan kondisi dua arah? (D-14)

---

## 19. Rancangan Perpanjangan

### 19.1. Dua jalur

| Jalur | Status | Catatan |
|---|---|---|
| Anggota ajukan → staf setujui | EXISTING | `approve()` tidak cek status pinjaman (BE-06) |
| Staf perpanjang langsung | **GAP** | Endpoint tidak ada (BE-07) |

### 19.2. Usulan

`POST /borrowings/{id}/extend` (PROPOSED):

- Permission: `borrowings.approve` (piggyback).
- Validasi: pinjaman `active`/`overdue`, belum mencapai `max_renewals`, tidak ada denda blokir.
- Efek: `due_date += extension_days`.

### 19.3. Sumber aturan

- `extension_days` — **tetapi** BE-27 membuat key ini tidak ter-seed dengan benar.
- `max_renewals` — dari `membership_types`, dengan fallback hardcode (BE-16).

**REQUIRES BUSINESS DECISION:** apakah perpanjangan langsung butuh persetujuan kedua? (D-10)

---

## 20. Rancangan Denda & Pembayaran

### 20.1. Struktur

- `fine_transactions` menyimpan denda (`fine_amount`, `paid_amount`, `method`).
- Perhitungan: `FineCalculatorService`.
- Pembayaran manual: `FineController::payManual` **dan** `MemberController::payFines` (dua jalur — BE-20).

### 20.2. Usulan

1. **Satu jalur pembayaran manual.** Pilih `payManual`; arahkan `payFines` ke sana atau deprecate.
2. **Idempotensi.** `paid_amount` tidak boleh melebihi `fine_amount` meski request paralel.
3. **Blokir dipisah.** `syncMemberOutstandingFines()` **tidak** menulis `members.status`; cukup `is_blocked_by_fine`.

### 20.3. Alur pembayaran

```mermaid
flowchart TD
    A[Staf buka denda anggota] --> B{Ada denda terbuka?}
    B -->|Tidak| C[Selesai]
    B -->|Ya| D[Pilih denda]
    D --> E[Input nominal]
    E --> F{Lock fine_transactions}
    F --> G[Validasi sisa]
    G --> H[Update paid_amount]
    H --> I{Lunas?}
    I -->|Ya| J[is_blocked_by_fine = false]
    I -->|Tidak| K[Status parsial]
    J --> L[Audit log]
    K --> L
```

**REQUIRES BUSINESS DECISION:** kapan denda dihitung — saat kembali atau saat bayar? (D-03), dan batas maksimal denda per anggota (D-04).

---

## 21. Rancangan Blokir & Pemulihan

### 21.1. Masalah

`members.status` dipakai untuk **dua arti**:

- status keanggotaan (`active`/`blocked`/`pending`),
- status blokir karena denda.

`EnsureActiveMember:58` sebenarnya memeriksa `is_blocked_by_fine`, bukan `status`. Jadi penulisan `status='blocked'` oleh `syncMemberOutstandingFines()` adalah **efek samping yang salah tempat**.

### 21.2. Usulan

| Konsep | Kolom | Arti |
|---|---|---|
| Keanggotaan | `members.status` | `active`/`blocked`/`pending` (manual oleh staf) |
| Blokir denda | `members.is_blocked_by_fine` | Otomatis dari denda |

**REQUIRES BUSINESS DECISION:** apakah blokir denda membekukan peminjaman saja atau seluruh akun? (D-05)

---

## 22. Rancangan Migrasi Anggota ke Akun

Alur 12 di `USER-FLOW.md` — **GAP paling serius kedua** setelah perpanjangan langsung.

### 22.1. Skenario

Anggota terdaftar tanpa akun (datang ke meja). Suatu hari ia ingin memakai mobile.

### 22.2. Usulan

`POST /members/{id}/link-account`:

1. Validasi `user_id IS NULL`.
2. Validasi email belum dipakai `users`.
3. Buat `users` (role `member`), tautkan.
4. Kirim notifikasi kredensial (kanal? **REQUIRES BUSINESS DECISION** D-12).

### 22.3. Risiko

- Duplikasi akun bila email sudah dipakai.
- Kebingungan bila anggota punya dua baris `members` (tidak dicegah skema).

---

## 23. Business Rules — Konsolidasi

Detail lengkap: `BUSINESS-RULES.md` (BR-01..BR-36, DECISION-01..DECISION-16).

### 23.1. Ringkasan kategori

| Kategori | Aturan existing | Aturan proposed |
|---|---|---|
| Identitas | 1 email = 1 akun | Anggota boleh tanpa akun |
| Peminjaman | Kuota per tipe, durasi per tipe | Satu langkah staf |
| Pengembalian | Denda keterlambatan + kerusakan | Denda dalam transaksi |
| Perpanjangan | Maks `max_extensions` | Staf perpanjang langsung |
| Denda | Per hari, batas per buku | Blokir dipisah dari status |
| Notifikasi | Event-based | Tetap |
| Audit | Hanya aksi staff-account | Semua mutasi |

### 23.2. Guardrail — tidak boleh diubah tanpa keputusan

1. Model stok turunan.
2. Satu baris = satu buku.
3. `members.user_id` nullable.
4. `borrowings.member_id` → `members.id`.
5. Permission existing tetap.
6. Mobile compatibility.

### 23.3. Daftar keputusan yang dibutuhkan

Lihat §33 (D-01..D-16). Tidak satu pun diisi asumsi di dokumen ini.

---

## 24. Matriks RBAC

### 24.1. Permission existing yang dipakai ulang

| Kapabilitas baru | Permission |
|---|---|
| Pinjam satu langkah | `borrowings.create` + `borrowings.approve` |
| Perpanjang langsung | `borrowings.approve` |
| Daftar anggota tanpa akun | `members.create` |
| Migrasi akun | `members.create` + `members.reset_password` |
| Cari anggota | `members.view` |
| Bayar denda | `fines.pay` / `members.fines.pay` |
| Blokir/pulihkan | `members.status` |
| Lihat audit | `settings.view` (sementara) |

### 24.2. Matriks role (PROPOSED target)

| Kapabilitas | admin | kasir | book_manager | member_manager | moderator |
|---|---|---|---|---|---|
| Lihat sirkulasi | ✅ | ✅ | ✅ | ✅ | ❌ |
| Pinjam satu langkah | ✅ | ✅ | ❌ | ❌ | ❌ |
| Kembalikan | ✅ | ✅ | ✅ | ❌ | ❌ |
| Perpanjang langsung | ✅ | ✅ | ❌ | ❌ | ❌ |
| Daftar anggota | ✅ | ❌* | ❌ | ✅ | ❌ |
| Cari anggota | ✅ | ✅ | ✅ | ✅ | ❌ |
| Bayar denda | ✅ | ✅ | ❌ | ✅ | ❌ |
| Blokir anggota | ✅ | ❌ | ❌ | ✅ | ❌ |
| Migrasi akun | ✅ | ❌ | ❌ | ✅ | ❌ |
| Lihat audit | ✅ | ❌ | ❌ | ❌ | ❌ |

\* `kasir` **tidak** punya `members.create` — DECISION-16. **REQUIRES BUSINESS DECISION.**

### 24.3. Prinsip

- **Nol permission baru.**
- Setiap baris ✅ harus bisa dibuktikan dengan slug existing di `RolePermissionSeeder.php`.
- Bila ada kapabilitas yang butuh permission yang tidak ada di role mana pun, itu tanda desain perlu ditinjau — bukan alasan menambah permission.

---

## 25. Rancangan API

Detail lengkap: `SPESIFIKASI-API.md`.

### 25.1. Endpoint diubah (aditif)

| Endpoint | Perubahan | Kompatibel? |
|---|---|---|
| `POST /borrowings` | Tambah `auto_confirm` opsional | ✅ ya (default = perilaku lama) |
| `POST /members` | Tambah `create_account` opsional | ✅ ya |
| `POST /fines/{id}/pay-manual` | Idempotensi | ✅ ya (semantik lebih ketat) |
| `POST /borrowings/{id}/return` | Transaksi + audit | ✅ ya |

### 25.2. Endpoint baru

| Endpoint | Permission | Fungsi |
|---|---|---|
| `GET /borrowings/quote` | `borrowings.view` | Pratinjau tanpa menulis |
| `POST /borrowings/{id}/extend` | `borrowings.approve` | Perpanjangan langsung |
| `GET /members/search` | `members.view` | Pencarian lanjutan |
| `POST /members/{id}/link-account` | `members.create` | Migrasi akun |
| `GET /dashboard/operational` | `dashboard.view` | Ringkasan harian |

### 25.3. Kontrak konkurensi

Semua endpoint mutasi **wajib**:

1. `DB::transaction`.
2. Lock `books` lalu `members` (urutan tetap).
3. Validasi ulang di dalam lock.
4. Audit log di dalam transaksi.

### 25.4. Kompatibilitas mobile

- Mobile hanya memakai `mobile/*` + publik (`/books`, `/categories`).
- Semua endpoint di atas berada di prefix staff → **tidak** dipanggil mobile.
- Gate: bentuk respons `mobile/*` harus **identik** (TC-22..TC-27).

---

## 26. Rancangan Database

Detail lengkap: `AUDIT-DATABASE.md` §7.

### 26.1. Perubahan usulan (semua aditif, belum dibuat)

| # | Perubahan | Alasan |
|---|---|---|
| DB-A | Kolom `source` pada `borrowings`, `extension_requests`, `fine_transactions` | Pembedaan kanal (BE-14) |
| DB-B | Tabel `transaction_audit_logs` | Audit trail (BE-13) |
| DB-C | Kolom `received_by_user_id` pada `borrowings` | Siapa menerima kembali (BE-21) |
| DB-D | Kolom `condition_on_loan` pada `borrowings` | Kondisi saat serah-terima (BE-23) |
| DB-E | Index `members.name`, `members.phone` | Pencarian |
| DB-F | Hapus index duplikat `members.member_id`, `members.email` | Kerapian |
| DB-G | Kolom `identity_number` pada `members` | Nomor identitas |
| DB-H | Unique index pencegahan pinjaman aktif duplikat | Integritas |

### 26.2. Yang **tidak** dibuat

- ❌ Tabel `book_copies`.
- ❌ Kolom `available_stock`.
- ❌ Kolom `quantity` di `borrowings`.
- ❌ Header/detail peminjaman.

### 26.3. Catatan migrasi

Semua usulan di atas adalah **rencana**. **Tidak ada migration yang dibuat** dalam audit ini. Bila diimplementasikan, `source` perlu backfill (`mobile` untuk baris lama yang dibuat dari mobile — **sulit** karena tidak ada jejak; mungkin perlu default `unknown`).

---

## 27. Rancangan Halaman Web Staff

Detail lengkap: `SPESIFIKASI-HALAMAN.md`.

### 27.1. Prinsip

**Nol halaman baru di Phase 1–3.** Perluas:

| Halaman | Perluasan |
|---|---|
| `MembersView.vue` | Daftar tanpa akun, cari lanjutan, migrasi akun, reset password, blokir/pulihkan |
| `TransactionsView.vue` | Pinjam satu langkah, quote, perpanjang, badge kanal |
| `FinesView.vue` | Perbaiki statistik, selaraskan desain, badge kanal |
| `ConfirmationsView.vue` | Perbaikan kecil |
| `SettingsView.vue` | Persist ke backend, permission |

### 27.2. Design system (wajib)

| Token | Nilai |
|---|---|
| Primary | emerald `#10b981` (`primary.500`) |
| Font | Inter |
| Radius | `rounded-xl` / `rounded-2xl` (bukan `rounded-3xl`) |
| Bahasa | Indonesia |
| Komponen | `DataTable`, `SearchInput`, modal, form field existing |

### 27.3. Halaman baru (Phase 4, bersyarat)

`/membership-types` — satu-satunya halaman baru yang diusulkan. Alasan: 5 endpoint backend ada, `membershipService.ts` ada, **tidak ada UI**. Tanpa ini, aturan per-tipe tidak bisa dikelola staf.

### 27.4. Perbaikan komponen bersama

- `SearchInput`: tambah debounce.
- `DataTable`: pertimbangkan server-side pagination (bila data besar).
- `main.ts`: daftarkan `vue-toastification` **atau** hapus dependensi.

---

## 28. Rancangan Audit Log

### 28.1. Tabel `transaction_audit_logs` (PROPOSED)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `id` | bigint | PK |
| `actor_type` | enum `staff|member|system` | Siapa |
| `actor_id` | bigint | FK polimorfik (tanpa constraint ketat) |
| `channel` | enum `web_staff|mobile|system` | Kanal |
| `action` | string | Mis. `borrowing.created`, `fine.paid` |
| `subject_type` | string | Mis. `Borrowing`, `FineTransaction` |
| `subject_id` | bigint | |
| `before` | json nullable | Snapshot sebelum |
| `after` | json nullable | Snapshot sesudah |
| `ip` | string nullable | |
| `user_agent` | string nullable | |
| `created_at` | timestamp | Append-only |

### 28.2. Index

- `(subject_type, subject_id)`
- `(actor_type, actor_id)`
- `(created_at)`
- `(channel, created_at)`

### 28.3. Aturan

- **Append-only.** Tidak ada `UPDATE`/`DELETE`.
- Ditulis **di dalam** transaksi bisnis.
- Wajib untuk: create/confirm/return/extend pinjaman, buat/bayar denda, create/update/blokir/migrasi anggota.

### 28.4. Hubungan dengan `staff_activity_logs`

`staff_activity_logs` tetap untuk aksi akun staff (`staff.created`, `role.updated`, dst.). Tabel baru untuk **transaksi bisnis**. Keduanya tidak digabung karena semantik berbeda.

---

## 29. Analisis Keamanan

### 29.1. Risiko yang ditemukan

| Risiko | Temuan | Dampak |
|---|---|---|
| IDOR laten | BE-05: cek kepemilikan mati (`instanceof Member`) | Anggota bisa akses data anggota lain (bila jalur aktif) |
| Privilege bocor | `/settings` tanpa `meta.permission` | Menu tampil tanpa hak |
| Password tidak efektif | BE-26 | Reset password palsu |
| Tidak ada audit | BE-13 | Tidak bisa investigasi penyalahgunaan |
| Mass assignment | BE-18 | Kolom tak diinginkan bisa ditulis |
| Tanpa lock | BE-01 | Manipulasi stok bersamaan |

### 29.2. Rekomendasi

1. Perbaiki BE-05 dengan cek `$borrowing->member_id !== $member->id` eksplisit.
2. Tambah `meta.permission` pada semua route.
3. Perbaiki BE-26 sebelum fitur reset password dipakai luas.
4. Terapkan audit log (Phase 5).
5. Ganti `$request->all()` dengan `$request->validated()`.
6. Terapkan lock di `LoanService`.

### 29.3. Yang **tidak** dianalisis

- Keamanan infrastruktur (server, TLS, WAF).
- Keamanan payment gateway (diperiksa dangkal).
- Keamanan aplikasi mobile (hanya kompatibilitas).

---

## 30. Analisis Konkurensi & Konsistensi

### 30.1. Kondisi sekarang

- **0** `lockForUpdate` / `sharedLock`.
- **21** `DB::transaction`, **nol** di `BorrowingController`.
- Pola baca-lalu-tulis (TOCTOU) pada stok.

### 30.2. Skenario gagal

| Skenario | Hasil sekarang |
|---|---|
| 2 staf pinjamkan buku stok=1 bersamaan | Keduanya lolos cek, 2 baris `borrowings`, stok tersedia = `max(0, -1)` = 0 → **oversell tersembunyi** |
| 2 request return bersamaan | Dua `fine_transactions` untuk satu pinjaman |
| 2 pembayaran bersamaan | `paid_amount` melebihi `fine_amount` |
| 2 pendaftaran bersamaan | `generateMemberId` MAX+1 → duplikat/500 |

### 30.3. Solusi (PROPOSED)

1. `DB::transaction` membungkus seluruh operasi.
2. `lockForUpdate` pada `books` lalu `members` (urutan tetap).
3. Validasi ulang di dalam lock.
4. Idempotency key untuk pembayaran (meniru pola `NotificationEventPublisher`).
5. Unique index untuk mencegah pinjaman aktif duplikat (DB-H).

### 30.4. Batasan solusi

- `lockForUpdate` hanya efektif bila **semua** penulis memakai lock yang sama. Penulis di luar `LoanService` harus dihilangkan.
- Lock menahan koneksi; transaksi panjang dapat menurunkan throughput. Karena itu denda dihitung cepat dan tidak memanggil gateway di dalam transaksi.

---

## 31. Diagram Alur

Ringkasan 12 alur (detail + diagram penuh di `USER-FLOW.md`).

### 31.1. Peta status

```mermaid
stateDiagram-v2
    [*] --> pending: staff/mobile buat
    pending --> active: confirm
    pending --> cancelled: reject
    active --> returned: return
    active --> overdue: lewat jatuh tempo
    active --> waiting_return: anggota ajukan kembali
    waiting_return --> returned: staff setujui
    waiting_return --> active: staff tolak
    overdue --> returned: return
    returned --> [*]
    cancelled --> [*]
```

### 31.2. Alur 1 — Pendaftaran anggota di meja

```mermaid
flowchart TD
    A[Pengunjung ke meja] --> B[Staf buka Members]
    B --> C{Ada email?}
    C -->|Tidak| D[create_account=false]
    C -->|Ya| E[create_account=true]
    D --> F[POST /members tanpa email/password]
    E --> F
    F --> G{Validasi}
    G -->|gagal| H[422]
    G -->|lolos| I[Member dibuat]
    I --> J{Perlu approve?}
    J -->|Ya| K[Staf approve]
    J -->|Tidak| L[Aktif]
    K --> L
```

### 31.3. Alur 2 — Identifikasi & pencarian

```mermaid
flowchart TD
    A[Staf buka Transaksi] --> B[Input nama/telepon/ID]
    B --> C[GET /members/search debounce 300ms]
    C --> D{Hasil?}
    D -->|0| E[Tawarkan daftar baru]
    D -->|1+| F[Pilih anggota]
    F --> G[Tampilkan kuota, denda, status]
```

### 31.4. Alur 3 — Peminjaman satu langkah

```mermaid
flowchart TD
    A[Pilih anggota] --> B[Scan/pilih buku]
    B --> C[GET /borrowings/quote]
    C --> D{Kelayakan?}
    D -->|Tidak| E[Tampilkan alasan]
    D -->|Ya| F[POST /borrowings auto_confirm=true]
    F --> G[LoanService: lock + validasi + insert active]
    G --> H[Audit log]
    H --> I[Selesai]
```

### 31.5. Alur 4 — Peminjaman dua langkah (mobile → staff)

```mermaid
flowchart TD
    A[Anggota ajukan mobile] --> B[borrowings status=pending]
    B --> C[Staf buka Konfirmasi]
    C --> D{Setujui?}
    D -->|Ya| E[POST /borrowings/id/confirm]
    D -->|Tidak| F[POST /borrowings/id/reject]
    E --> G[LoanService validasi ulang]
    G --> H[status=active]
```

### 31.6. Alur 5 — Pengembalian di meja

```mermaid
flowchart TD
    A[Anggota bawa buku] --> B[Staf scan/cari pinjaman]
    B --> C[Cek kondisi fisik]
    C --> D[POST /borrowings/id/return]
    D --> E[LoanService: lock]
    E --> F[Hitung denda]
    F --> G[Buat fine_transactions]
    G --> H[status=returned]
    H --> I{Kondisi lost?}
    I -->|Ya| J[decrement stock]
    I -->|Tidak| K[Selesai]
    J --> K
```

### 31.7. Alur 6 — Pengembalian via mobile

```mermaid
flowchart TD
    A[Anggota ajukan kembali mobile] --> B[status=waiting_return]
    B --> C[Staf buka Konfirmasi]
    C --> D[POST /borrowings/id/confirm-return]
    D --> E[LoanService returnLoan]
```

### 31.8. Alur 7 — Perpanjangan (ajukan → setujui)

```mermaid
flowchart TD
    A[Anggota ajukan perpanjangan] --> B[extension_requests pending]
    B --> C[Staf buka Konfirmasi]
    C --> D{Valid?}
    D -->|Tidak| E[Tolak]
    D -->|Ya| F[approve]
    F --> G[due_date += extension_days]
```

### 31.9. Alur 8 — Perpanjangan langsung staf

```mermaid
flowchart TD
    A[Staf buka pinjaman] --> B{Perpanjang?}
    B -->|Ya| C[POST /borrowings/id/extend]
    C --> D[LoanService validasi]
    D --> E{due_date + extension_days}
    E --> F[Audit log]
```

### 31.10. Alur 9 — Pembayaran denda manual

```mermaid
flowchart TD
    A[Staf buka denda] --> B[Pilih denda]
    B --> C[Input nominal]
    C --> D[POST /fines/id/pay-manual]
    D --> E[Lock + validasi sisa]
    E --> F[Update paid_amount]
    F --> G{Lunas?}
    G -->|Ya| H[is_blocked_by_fine=false]
    G -->|Tidak| I[Parsial]
```

### 31.11. Alur 10 — Pembayaran via gateway

```mermaid
flowchart TD
    A[Anggota/Staf pilih gateway] --> B[POST pay-xendit]
    B --> C[Gateway invoice]
    C --> D[Webhook]
    D --> E[Update paid_amount]
```

### 31.12. Alur 11 — Blokir & pemulihan

```mermaid
flowchart TD
    A[Staf buka anggota] --> B{Blokir?}
    B -->|Ya| C[POST /members/id/toggle-status]
    B -->|Tidak| D[Pulihkan]
    C --> E[status=blocked]
    D --> F[status=active]
    E --> G[Audit log]
    F --> G
```

### 31.13. Alur 12 — Migrasi anggota ke akun

```mermaid
flowchart TD
    A[Anggota minta akun] --> B{user_id null?}
    B -->|Tidak| C[Sudah punya akun]
    B -->|Ya| D[POST /members/id/link-account]
    D --> E[Validasi email]
    E --> F[Buat users]
    F --> G[Tautkan members.user_id]
    G --> H[Kirim kredensial]
```

---

## 32. Skenario Pengujian

Detail: `IMPLEMENTATION-ROADMAP.md` §8 (TC-01..TC-31). Ringkasan kategori:

| Kategori | Jumlah | Fokus |
|---|---|---|
| Konkurensi | 6 | Oversell, double return, double pay, race nomor |
| Permission | 6 | 5 role + token mobile |
| Stok & aturan | 4 | Stok turunan, durasi, perpanjangan |
| Denda | 5 | Perhitungan, batas, parsial, blokir |
| Regresi mobile | 6 | Respons identik |
| Audit log | 4 | Aktor & kanal |

**Catatan:** tidak ada test sirkulasi/denda/konkurensi yang ada saat ini. Test ini harus **dibuat** sebagai bagian Phase 2, bukan setelahnya (R-11).

---

## 33. Roadmap Implementasi

Detail: `IMPLEMENTATION-ROADMAP.md`.

### 33.1. Ringkasan fase

| Fase | Fokus | Gate |
|---|---|---|
| 1 | Perbaikan fondasi (BE-11, BE-26, BE-21, BE-23, FE-01) | Regresi hijau, nol perubahan mobile |
| 2 | `LoanService` + lock | Uji konkurensi lulus |
| 3 | Kapabilitas staf | Nol permission/route baru |
| 4 | Alur lanjutan (bersyarat) | D-01..D-10 dijawab |
| 5 | Audit & pengerasan | 100% cakupan audit |

### 33.2. BE-25 berjalan paralel

BE-25 (Critical) **tidak** masuk Phase 1 karena menyentuh jalur auth anggota. Ia dijadwalkan sebagai pekerjaan terpisah berprioritas tertinggi, berjalan paralel.

### 33.3. Dependensi

- Phase 3 tidak boleh mulai sebelum gate Phase 2.
- Phase 4 tidak boleh mulai sebelum keputusan bisnis.

---

## 34. Kriteria Penerimaan

### 34.1. Produk

1. Staf bisa daftarkan anggota **tanpa** email/password.
2. Staf bisa pinjamkan buku dalam **satu** tindakan.
3. Staf bisa kembalikan + tagih denda di Web Staff.
4. Staf bisa perpanjang **tanpa** pengajuan mobile.
5. Staf bisa blokir & pulihkan.
6. Pencarian anggota < 1 detik pada 10.000 baris.
7. **Tidak ada** operasi yang wajib mobile.
8. Semua mutasi tercatat dengan aktor & kanal.
9. Mobile tetap berfungsi (subject to BE-25).
10. Model stok tetap total/terpinjam/tersedia.

### 34.2. Teknis

| Kriteria | Ambang |
|---|---|
| Stok negatif | 0 pada 1.000 transaksi paralel |
| Pinjaman aktif duplikat | 0 |
| Field respons `mobile/*` berubah | 0 |
| Permission baru (Phase 1–3) | 0 |
| Route frontend baru (Phase 1–3) | 0 |
| Cakupan audit log | 100% |
| `typecheck` | 0 error |

### 34.3. Larangan

- ❌ `book_copies` / barcode per-eksemplar.
- ❌ Kolom `available_stock` tersimpan.
- ❌ Header/detail peminjaman.
- ❌ Permission baru tanpa keputusan.
- ❌ Perubahan `.env`/config.
- ❌ Penghapusan data transaksi.

---

## 35. Analisis Risiko

Detail: `IMPLEMENTATION-ROADMAP.md` §11.

### 35.1. Lima risiko teratas

| ID | Risiko | Dampak | Mitigasi |
|---|---|---|---|
| R-01 | Refactor `LoanService` memutus mobile | Tinggi | Gate TC-22..TC-27; diff mobile kosong |
| R-06 | BE-25 tidak diperbaiki | Tinggi | Jalur paralel prioritas tertinggi |
| R-11 | Tidak ada test otomatis sirkulasi | Tinggi | Tulis test sebagai bagian Phase 2 |
| R-04 | `kasir` tidak bisa daftar anggota | Sedang | Keputusan bisnis sebelum Phase 3 |
| R-10 | `members.status` bermakna ganda | Sedang | Pisahkan sebelum fitur blokir luas |

### 35.2. Risiko yang **tidak** bisa dimitigasi dokumen ini

- Data produksi yang sudah tidak konsisten (mis. `member_id` duplikat) — butuh audit data terpisah.
- Perilaku pengguna yang tidak terduga.
- Perubahan requirement di tengah implementasi.

---

## 36. Kesimpulan

### 36.1. Jawaban atas pertanyaan inti

**Apakah petugas bisa menjalankan seluruh operasi perpustakaan dari Web Staff tanpa bergantung pada mobile?**

**Belum — dan tidak bisa dengan kondisi kode sekarang.** Tiga blokir keras:

1. **Pendaftaran tanpa akun mustahil** (BE-11) — kebutuhan #1.
2. **Sirkulasi tidak aman** (BE-01/02/03) — stok bisa negatif.
3. **Tidak ada audit trail** (BE-13/14) — tidak bisa dipertanggungjawabkan.

Namun, **skema database dan permission yang ada sudah cukup** untuk mendukung target ini. Yang dibutuhkan bukan tabel baru yang besar, melainkan:

- satu `LoanService` (satu sumber aturan),
- transaksi + row lock,
- kolom `source` + tabel audit,
- pelonggaran validasi pendaftaran.

### 36.2. Rekomendasi akhir

1. **Jalankan Phase 1 sekarang** — memperbaiki blocker dengan risiko rendah.
2. **Perbaiki BE-25 secara paralel** — mobile adalah kanal cadangan yang saat ini rusak.
3. **Bangun `LoanService` sebelum menambah fitur staf** — jangan menambah kanal di atas duplikasi.
4. **Jangan tambah halaman/permission di Phase 1–3** — piggyback cukup.
5. **Jawab DECISION-01..D-16 sebelum Phase 4** — jangan isi asumsi.
6. **Pertahankan model stok turunan** — jangan perkenalkan eksemplar.

### 36.3. Yang harus diputuskan manusia

| # | Keputusan | Memblokir |
|---|---|---|
| D-01 | Anggota tanpa akun boleh meminjam? | Phase 3 |
| D-02 | Notifikasi jatuh tempo untuk anggota tanpa akun? | Phase 4 |
| D-03 | Denda dihitung kapan? | Phase 3 |
| D-04 | Batas denda per anggota? | Phase 3 |
| D-05 | Blokir denda membekukan apa? | Phase 3 |
| D-06 | Siapa boleh write-off denda? | Phase 4 |
| D-07 | `membership_types` menggantikan `settings`? | Phase 4 |
| D-08 | `kasir` boleh daftar anggota? | Phase 3 |
| D-09 | Retensi audit log? | Phase 5 |
| D-10 | Perpanjangan langsung butuh approval kedua? | Phase 3 |
| D-11 | Buku hilang ditemukan → stok naik? | Phase 2 |
| D-12 | Migrasi akun: persetujuan & kredensial? | Phase 4 |
| D-13 | Pencarian boleh cocok sebagian telepon? | Phase 3 |
| D-14 | Kondisi buku dua arah? | Phase 2 |
| D-15 | Penghapusan `fine_payments`? | Phase 5 |
| D-16 | `kasir` + `members.create`? | Phase 3 |

### 36.4. Yang belum terverifikasi

- Apakah BE-25 benar-benar menyebabkan 500 di runtime (disimpulkan statis).
- Isi data produksi (duplikat, orphan, denda tak konsisten).
- Jadwal overdue di `routes/console.php`.
- Perilaku gateway pembayaran secara detail.
- Apakah `POST /members` dipanggil mobile self-register (mempengaruhi desain default `create_account`).

### 36.5. Penutup

Hybrid Library Service **bukan** proyek fitur besar. Ia adalah **koreksi arah**: memindahkan inisiatif dari anggota ke petugas, dengan satu sumber aturan dan jejak audit. Sebagian besar komponen sudah ada — yang hilang adalah **izin** (validasi pendaftaran), **keamanan** (lock), dan **ingatan** (audit).

Dokumen ini, beserta tujuh dokumen pendukungnya, memberikan peta jalan itu tanpa mengubah satu baris kode pun.

---

## Lampiran A — Peta Rujukan Cepat

| Ingin tahu | Lihat |
|---|---|
| Detail temuan backend | `AUDIT-BACKEND.md` §12 |
| Detail temuan frontend | `AUDIT-FRONTEND.md` §12 |
| Skema & usulan DB | `AUDIT-DATABASE.md` §2, §7 |
| Aturan bisnis lengkap | `BUSINESS-RULES.md` |
| Kontrak API | `SPESIFIKASI-API.md` |
| Spesifikasi halaman | `SPESIFIKASI-HALAMAN.md` |
| Diagram alur penuh | `USER-FLOW.md` |
| Rencana & test | `IMPLEMENTATION-ROADMAP.md` |

## Lampiran B — Pernyataan Read-Only

Selama penyusunan seluruh dokumen di folder `docs/hybrid-library-service/`:

- **Tidak ada** file source code yang dibuat atau diubah.
- **Tidak ada** migration yang dibuat atau diubah.
- **Tidak ada** migration/seeder yang dijalankan.
- **Tidak ada** perubahan skema database.
- **Tidak ada** perubahan `.env` atau config.
- **Tidak ada** perubahan role/permission.
- **Tidak ada** perubahan API.
- **Tidak ada** file yang dihapus atau dipindah.
- **Tidak ada** commit atau push.

Seluruh perubahan bersifat **aditif dokumentasi** di dalam `docs/hybrid-library-service/`.

> **Catatan status:** pernyataan di atas benar untuk periode penyusunan dokumen
> ini. Setelah itu, Phase 1 dan 2 **sudah diimplementasikan**, termasuk 4
> migrasi dan perubahan API. Lihat
> [`STATUS-IMPLEMENTASI.md`](./STATUS-IMPLEMENTASI.md) untuk keadaan kode
> sekarang.
