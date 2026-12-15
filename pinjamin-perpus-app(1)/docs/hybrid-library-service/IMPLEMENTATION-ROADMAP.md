# IMPLEMENTATION ROADMAP — Hybrid Library Service

| Field | Keterangan |
|---|---|
| Jenis dokumen | Rencana implementasi bertahap (belum ada implementasi) |
| Tanggal | 15 November 2026 |
| Ruang lingkup | `backend-laravel`, `web-staff-vite`, skema database, kompatibilitas mobile |
| Metode | Diturunkan dari `AUDIT-BACKEND.md`, `AUDIT-FRONTEND.md`, `AUDIT-DATABASE.md`, `BUSINESS-RULES.md`, `SPESIFIKASI-API.md`, `SPESIFIKASI-HALAMAN.md`, `USER-FLOW.md` |
| Perubahan kode | Tidak ada |
| Perubahan database | Tidak ada |
| Perubahan `.env` / config | Tidak ada |
| Package baru | Tidak ada |
| Commit / push | Tidak ada |

> Dokumen ini **rencana**, bukan implementasi. Tidak ada file source, migration, database, role, atau config yang diubah saat dokumen ini dibuat.
>
> **Status terkini:** Phase 1 dan 2 sudah diimplementasikan. Lihat
> [`STATUS-IMPLEMENTASI.md`](./STATUS-IMPLEMENTASI.md) untuk keadaan kode yang
> sebenarnya. Bila dokumen ini berbeda dengan dokumen tersebut, STATUS-IMPLEMENTASI.md yang berlaku.

Penanda yang dipakai konsisten dengan dokumen lain di folder ini:

| Penanda | Arti |
|---|---|
| **EXISTING** | Sudah ada di repository |
| **PROPOSED** | Usulan, belum diterapkan |
| **REQUIRES BUSINESS DECISION** | Butuh keputusan pemilik produk — jangan diisi asumsi |

---

## 1. Prinsip Urutan Pengerjaan

Roadmap ini **tidak** dimulai dari fitur baru. Ia dimulai dari memperbaiki fondasi yang membuat fitur baru mustahil dibangun dengan benar.

Empat prinsip yang menentukan urutan:

1. **Perbaiki kontrak data dulu, lalu bangun fitur.** Selama `MemberController::store()` mewajibkan `email`+`password`, "pendaftaran anggota tanpa akun" — kebutuhan #1 Hybrid Library Service — tidak bisa dibuat. Menambah UI di atas kontrak yang salah hanya memindahkan kegagalan.
2. **Satu sumber aturan sebelum menambah kanal.** Saat ini aturan sirkulasi terduplikasi (staff `BorrowingController` vs `Mobile/BorrowingController`). Menambah kanal staff baru di atas duplikasi membuat tiga salinan. `LoanService` adalah **prasyarat**, bukan pekerjaan sampingan.
3. **Keselamatan data sebelum kenyamanan.** Tanpa `DB::transaction` + row lock, setiap uji coba peminjaman bersamaan menghasilkan stok negatif. Ini harus ditutup sebelum staf diberi tombol satu-klik.
4. **Jangan menambah halaman bila halaman ada bisa diperluas.** Phase 1–2 menambah **nol route baru** dan **nol permission baru**. Hanya Phase 4 yang mempertimbangkan halaman baru, dan itu pun butuh keputusan.

### 1.1. Gate antar-fase

Setiap fase punya **exit gate** yang harus lulus sebelum fase berikutnya boleh dimulai. Gate bersifat **blocking** — bukan saran.

| Fase | Exit gate (blocking) |
|---|---|
| 1 | Semua uji regresi hijau; tidak ada perubahan bentuk respons `mobile/*` |
| 2 | Uji konkurensi "10 pinjam paralel" lulus; stok tidak pernah negatif |
| 3 | Uji permission matrix lulus untuk 5 role; nol permission baru ditambahkan |
| 4 | Semua alur di `USER-FLOW.md` §14 berstatus hijau atau sengaja ditunda dengan alasan tertulis |
| 5 | Audit log terisi untuk 100% aksi mutasi sirkulasi & denda |

---

## 2. Phase 1 — Perbaikan Fondasi & Baseline

**Tujuan:** menutup bug yang membuat Hybrid Library Service tidak mungkin berjalan, tanpa menyentuh fitur.

**Alasan harus pertama:** bug di fase ini adalah **blocker langsung** terhadap kebutuhan inti (daftar anggota tanpa akun, bantuan reset password, data kondisi buku).

### 2.1. Item pekerjaan

| # | Item | Temuan terkait | File | Jenis |
|---|---|---|---|---|
| 1.1 | Longgarkan validasi `store()`: `email` & `password` menjadi opsional; simpan `user_id = null` bila akun tidak dibuat | BE-11 | `app/Http/Controllers/Api/MemberController.php` | PROPOSED |
| 1.2 | Perbaiki `resetPassword()` agar menulis `users.password` via `member->user_id`, dan tangani anggota tanpa akun | BE-26 | `app/Http/Controllers/Api/MemberController.php` | PROPOSED |
| 1.3 | Persist kondisi buku saat serah-terima: tambah kolom + fillable, atau hentikan penulisan `book_condition_borrow` | BE-23 | `Http/Controllers/Api/BorrowingController.php`, `app/Models/Borrowing.php`, migration baru | PROPOSED |
| 1.4 | Perbaiki relasi hantu `returnedTo` di `show()` | BE-21 | `app/Http/Controllers/Api/BorrowingController.php` | PROPOSED |
| 1.5 | Kelompokkan `orWhere` di `getHasOverdueAttribute()` | BE-22 | `app/Models/Member.php` | PROPOSED |
| 1.6 | Satukan key `settings` (`extension_days`↔`extension_duration`, `opening_hours`↔`library_open_hours`), seed `damage_fine` | BE-27 | `database/seeders/SettingSeeder.php`, `SettingController.php` | PROPOSED |
| 1.7 | Putuskan nasib key mati `borrow_duration_*` / `max_books_*` | BE-27, BE-10 | `SettingSeeder.php` | **REQUIRES BUSINESS DECISION** |
| 1.8 | Hapus field `nim_nip` dari form (tidak ada di skema/API) | FE-01 | `web-staff-vite/src/views/MembersView.vue` | PROPOSED |
| 1.9 | Perbaiki statistik `FinesView` agar memakai agregat server, bukan per-halaman | FE-xx | `web-staff-vite/src/views/FinesView.vue` | PROPOSED |
| 1.10 | Daftarkan `vue-toastification` di `main.ts` **atau** hapus dependensi | FE-xx | `web-staff-vite/src/main.ts` | **REQUIRES BUSINESS DECISION** |
| 1.11 | Tambah `meta.permission` pada route `/settings` | FE-xx | `web-staff-vite/src/router/index.ts` | PROPOSED |

### 2.2. Yang **tidak** dikerjakan di Phase 1

- Tidak ada endpoint baru.
- Tidak ada permission baru.
- Tidak ada halaman baru.
- Tidak menyentuh `mobile/*` sama sekali (BE-25 sengaja ditunda — lihat §2.4).

### 2.3. Exit gate Phase 1

- [ ] Anggota bisa dibuat **tanpa** email & password lewat API; respons sukses, `members.user_id = null`.
- [ ] Reset password oleh staf benar-benar mengubah kredensial login (diuji: login lama gagal, login baru berhasil).
- [ ] `GET /borrowings/{id}` mengembalikan 200 (bukan 500).
- [ ] `tests/Feature/RbacTest.php` + `AuthTest.php` tetap hijau.
- [ ] `npm run typecheck` di `web-staff-vite` bersih.
- [ ] Diff menyentuh **nol** file di bawah `app/Http/Controllers/Api/Mobile/`.

### 2.4. Catatan penting: BE-25 ditunda secara sadar

BE-25 (ketidakcocokan model auth mobile) adalah temuan **Critical** dan mematikan fitur inti aplikasi anggota. Namun ia **tidak** termasuk Phase 1 karena:

- Perbaikannya menyentuh jalur auth anggota → risiko regresi tinggi, butuh uji manual di perangkat.
- Ia **tidak** memblokir Hybrid Library Service: staf tidak memakai mobile.
- Menyatukannya ke Phase 1 mencampur "perbaikan blocker staf" dengan "perbaikan jalur anggota", membuat rollback sulit.

**Rekomendasi:** jadikan **pekerjaan terpisah berprioritas tertinggi** yang berjalan **paralel** dengan Phase 1, dengan pemilik dan jadwal sendiri. Ini **REQUIRES BUSINESS DECISION** mengenai prioritas, bukan keputusan teknis.

---

## 3. Phase 2 — `LoanService` & Keselamatan Transaksi

**Tujuan:** satu sumber aturan sirkulasi + jaminan tidak ada stok negatif.

**Alasan harus sebelum fitur staf:** setiap endpoint staff baru yang menulis peminjaman **wajib** lewat `LoanService`. Bila layanan ini dibuat setelah endpoint, akan ada endpoint yang bypass dan harus ditulis ulang.

### 3.1. Bentuk `LoanService` (PROPOSED)

Kelas baru `app/Services/LoanService.php` — **bukan** controller baru. Isi:

| Method | Tanggung jawab | Memakai lock? |
|---|---|---|
| `quote(Member $member, Book $book): LoanQuote` | Hitung kelayakan **tanpa menulis**: stok tersedia, sisa kuota, durasi, tanggal jatuh tempo, denda berjalan | tidak (read-only) |
| `createLoan(...)` | Buat `borrowings` status `pending` di dalam transaksi | ya |
| `confirmLoan(...)` | `pending` → `active`, validasi ulang penuh | ya |
| `returnLoan(...)` | `active`/`overdue` → `returned`, hitung denda, buat `fine_transactions` | ya |
| `extendLoan(...)` | Perpanjangan langsung oleh staf (menutup BE-07) | ya |

**Aturan konkurensi (PROPOSED, satu pola untuk semua method menulis):**

1. `DB::transaction(...)` membungkus **seluruh** operasi, termasuk pembuatan denda.
2. `Book::whereKey($id)->lockForUpdate()->first()` sebagai **baris pertama** yang dikunci — mengunci kuantitas stok.
3. `Member::whereKey($id)->lockForUpdate()->first()` dikunci **kedua**, selalu dalam urutan `books` → `members` untuk menghindari deadlock.
4. Validasi ulang **di dalam** lock: stok, kuota, denda, status member.
5. `sleep`/retry tidak dipakai; biarkan MySQL menangani lewat row lock.

> **Catatan model stok:** `available_stock` tetap **turunan** — `max(0, books.stock − COUNT(borrowings WHERE status IN ('pending','active','overdue')))`. **Tidak** ada kolom `available_stock` tersimpan. Ini mempertahankan ADR-004 (`docs/architecture/book-copy-management/`) dan tidak memperkenalkan sistem eksemplar. Lihat `AUDIT-DATABASE.md` §7.

### 3.2. Item pekerjaan

| # | Item | Temuan | File |
|---|---|---|---|
| 2.1 | Buat `LoanService` dengan 5 method di atas | BE-01, BE-02, BE-04 | `app/Services/LoanService.php` (baru) |
| 2.2 | Refactor `BorrowingController` agar memanggil `LoanService` (perilaku eksternal tidak berubah) | BE-01, BE-04 | `Http/Controllers/Api/BorrowingController.php` |
| 2.3 | Refactor `Mobile/BorrowingController` agar **membaca** aturan dari `LoanService` (read-only, tanpa ubah bentuk respons) | BE-04 | `Api/Mobile/BorrowingController.php` |
| 2.4 | Hapus duplikasi `returnBook` vs `confirmReturn` menjadi satu jalur | BE-20 (return) | `Http/Controllers/Api/BorrowingController.php` |
| 2.5 | Validasi ulang penuh di `confirm()` (stok, kuota, denda) | BE-01 | `Http/Controllers/Api/BorrowingController.php` |
| 2.6 | Perbaiki `generateMemberId()` agar aman konkurensi (bukan MAX+1) | BE-12 | `app/Models/Member.php` |
| 2.7 | Idempotensi pembayaran denda (`payManual` tidak boleh dobel) | BE-20 | `Http/Controllers/Api/FineController.php` |

### 3.3. Exit gate Phase 2

- [ ] **Uji konkurensi lulus:** 10 request `POST /borrowings` paralel untuk 1 buku berstok 3 → tepat 3 sukses, 7 gagal dengan pesan kuota/stok, `books.stock` tidak negatif, tidak ada baris `borrowings` berlebih.
- [ ] **Uji double return:** 2 request `POST /borrowings/{id}/return` paralel → tepat 1 sukses, 1 gagal; hanya 1 `fine_transactions`.
- [ ] **Uji double pay:** 2 request `POST /fines/{id}/pay-manual` paralel → total `paid_amount` tidak melebihi `fine_amount`.
- [ ] Tidak ada endpoint yang menulis `borrowings` di luar `LoanService` (dibuktikan lewat grep di review).
- [ ] Bentuk respons `mobile/*` **identik** sebelum/sesudah (dibandingkan manual pada 3 endpoint).
- [ ] Tidak ada kolom `book_copies`, tidak ada barcode per-eksemplar, tidak ada `available_stock` tersimpan.

### 3.4. Batasan yang harus diakui

`lockForUpdate` hanya efektif pada **InnoDB** dan hanya bila semua penulis memakai lock yang sama. Bila ada job/command yang menulis `books.stock` tanpa lock, gate ini tidak menjamin apa pun. Karena itu item 2.3 wajib — tetapi BE-25 membuat `Mobile/BorrowingController` saat ini tidak berfungsi; **perbaikan BE-25 harus selesai sebelum item 2.3 bisa diuji secara end-to-end**.

---

## 4. Phase 3 — Kapabilitas Staf (tanpa halaman baru)

**Tujuan:** staf bisa menjalankan **seluruh** operasi perpustakaan dari Web Staff, dengan **nol permission baru** dan **nol route baru**.

### 4.1. Strategi permission: piggyback, bukan tambah

Desain ini **tidak menambah permission**. Kapabilitas baru memakai permission yang sudah ada di `RolePermissionSeeder` (60 permission, 5 role).

| Kapabilitas baru | Permission yang dipakai | Alasan |
|---|---|---|
| Peminjaman satu langkah oleh staf | `borrowings.create` + `borrowings.approve` | `create` membuat `pending`, `approve` mengaktifkan — keduanya sudah ada |
| Pendaftaran anggota tanpa akun | `members.create` (+ `members.approve`) | Sudah ada |
| Perpanjangan langsung oleh staf | `borrowings.approve` | Menyetujui perpanjangan = bentuk `approve` lain |
| Pembayaran denda manual | `fines.pay` / `members.fines.pay` | Sudah ada |
| Blokir/pemulihan anggota | `members.status` | Sudah ada |
| Pencarian anggota lanjutan | `members.view` | Sudah ada |

**Konsekuensi yang harus diterima:** `kasir` (22 permission) **tidak** punya `members.create` — lihat DECISION-16 di `SPESIFIKASI-API.md`. Artinya kasir **tidak bisa** mendaftarkan anggota baru. Ini **REQUIRES BUSINESS DECISION**: apakah menambah `members.create` ke role `kasir`, atau menerima bahwa pendaftaran adalah tugas `member_manager`.

### 4.2. Item pekerjaan — Backend

| # | Item | Perubahan | File |
|---|---|---|---|
| 3.1 | `POST /borrowings` menerima mode `auto_confirm` | Bila `true` & aktor punya `borrowings.approve`, langsung `active` | `Http/Controllers/Api/BorrowingController.php` |
| 3.2 | `GET /borrowings/quote` | Pratinjau **tanpa menulis** (stok, kuota, jatuh tempo, denda) | `BorrowingController.php` |
| 3.3 | `POST /borrowings/{id}/extend` | Perpanjangan langsung staf (menutup BE-07) | `BorrowingController.php` |
| 3.4 | `GET /members/search` | Cari by nama/telepon/`member_id`; index ditambahkan di DB | `MemberController.php` |
| 3.5 | `POST /members` dukung `create_account: false` | Bila `true`, `user_id = null`, tanpa email/password | `MemberController.php` |
| 3.6 | `POST /members/{id}/link-account` | Migrasi anggota tanpa akun → punya akun | `MemberController.php` |
| 3.7 | Tambah `source`/`channel` pada `borrowings`, `extension_requests`, `fine_transactions` | Pembedaan mobile vs web_staff | migration baru + model |
| 3.8 | Pisahkan `is_blocked_by_fine` dari `members.status` | Hentikan `syncMemberOutstandingFines()` menulis `status` | `app/Models/Member.php` |

**Catatan 3.1:** endpoint `POST /borrowings` **sudah ada** dan **sudah** dipakai staff. Perubahannya bersifat **aditif** — klien lama yang tidak mengirim `auto_confirm` berperilaku persis seperti sekarang. Ini menjaga kompatibilitas.

**Catatan 3.7:** penambahan kolom `source` **tidak** mengubah respons `mobile/*` selama kolom tidak diekspos di serializer mobile. Harus diverifikasi per-endpoint.

### 4.3. Item pekerjaan — Frontend (perluas halaman, bukan buat halaman)

| # | Item | Perubahan | File |
|---|---|---|---|
| 3.9 | Modal "Daftarkan Anggota" tanpa email/password | Tambah opsi "tanpa akun" pada modal yang ada | `src/views/MembersView.vue` |
| 3.10 | Panel pencarian anggota lanjutan | Pakai `SearchInput` yang ada; **wajib** tambah debounce (saat ini tidak ada) | `MembersView.vue`, `SearchInput.vue` |
| 3.11 | Wizard peminjaman 1 langkah | Perluas form peminjaman yang ada; panggil `quote` sebelum submit | `src/views/TransactionsView.vue` |
| 3.12 | Tombol "Perpanjang" di detail pinjaman | Aksi baru di modal detail yang ada | `TransactionsView.vue` |
| 3.13 | Tombol "Reset Password" & "Migrasi Akun" | Aksi di detail anggota | `MembersView.vue` |
| 3.14 | Tampilkan `source` sebagai badge kanal | Kolom baru di tabel yang ada | `TransactionsView.vue`, `FinesView.vue` |

**Design system:** semua elemen baru **wajib** memakai token dari `SPESIFIKASI-HALAMAN.md` §1 — primary emerald (`primary.500 #10b981`), font Inter, `rounded-xl`/`rounded-2xl` (bukan `rounded-3xl`), bahasa Indonesia. `FinesView` saat ini adalah **outlier desain** (`rounded-3xl`, palet slate/cyan, gradient hero) dan **tidak** boleh dipakai sebagai acuan.

### 4.4. Exit gate Phase 3

- [ ] Staf dapat: daftarkan anggota tanpa akun → pinjam 1 langkah → kembalikan dengan denda → terima pembayaran → blokir → pulihkan. **Tanpa membuka mobile.**
- [ ] `git diff` pada `RolePermissionSeeder.php` kosong (nol permission baru).
- [ ] `git diff` pada `web-staff-vite/src/router/index.ts` hanya berisi perubahan `meta.permission`, **nol route baru**.
- [ ] Matriks permission diuji untuk 5 role: `admin`/`kasir`/`book_manager`/`member_manager`/`moderator` — akses ditolak sesuai `SPESIFIKASI-API.md` §5.
- [ ] Anggota yang sudah ada **tidak** kehilangan akses; login lama tetap berjalan.

---

## 5. Phase 4 — Alur Lanjutan & Halaman Baru (bersyarat)

**Tujuan:** menutup alur yang **tidak mungkin** diselesaikan tanpa UI baru.

**Prasyarat:** Phase 1–3 lulus gate **dan** keputusan bisnis di §5.2 sudah diambil.

### 5.1. Alur yang butuh halaman baru

Hanya ada **satu** kandidat kuat, dan satu kandidat lemah:

| Kandidat | Alasan butuh halaman | Rekomendasi |
|---|---|---|
| **Manajemen `membership_types`** | Ada 5 endpoint backend, `membershipService.ts` tidak pernah dipanggil, **tidak ada view**. Saat ini aturan per-tipe (max_books, durasi, denda/hari, max_renewals) hanya bisa diubah lewat DB langsung. `Member::getMaxBooksAllowed()` punya **fallback hardcode** yang menyamarkan ketiadaan data. | **PROPOSED — buat halaman `/membership-types`.** Tanpa ini, "aturan perpustakaan" tidak bisa dikelola staf. |
| Dashboard operasional | `DashboardController::index()` mengembalikan 6 kelompok data; frontend melakukan 6 request terpisah. Endpoint `GET /dashboard/operational` diusulkan di `AUDIT-BACKEND.md` §9. | **Perluas `DashboardView` yang ada**, jangan buat halaman baru. |

### 5.2. Keputusan bisnis yang memblokir Phase 4

Semua item berikut **tidak boleh** diisi asumsi. Rujukan: `BUSINESS-RULES.md` §8 (DECISION-01..DECISION-15).

| # | Keputusan | Memblokir |
|---|---|---|
| D-01 | Apakah anggota tanpa akun boleh meminjam? | Phase 3 item 3.5 |
| D-02 | Bagaimana anggota tanpa akun diberi tahu jatuh tempo? (tanpa kanal digital) | Phase 4 |
| D-03 | Apakah denda dihitung saat pengembalian atau saat pembayaran? | Phase 3 item 3.7 |
| D-04 | Batas maksimal denda per anggota? (saat ini per buku) | Phase 3 |
| D-05 | Apakah blokir karena denda membekukan peminjaman saja atau seluruh akun? | Phase 3 item 3.8 |
| D-06 | Siapa berwenang menghapus denda (write-off)? | Phase 4 |
| D-07 | Apakah `membership_types` menggantikan `settings` sebagai sumber aturan? (rekomendasi: **ya**) | Phase 4 |
| D-08 | Apakah kasir boleh mendaftarkan anggota? (DECISION-16) | Phase 3 |
| D-09 | Retensi audit log berapa lama? | Phase 5 |
| D-10 | Apakah perpanjangan langsung staf butuh persetujuan kedua? | Phase 3 item 3.3 |

### 5.3. Item pekerjaan Phase 4

| # | Item | Jenis |
|---|---|---|
| 4.1 | Halaman `/membership-types` (list + edit) memakai `membershipService.ts` yang sudah ada | PROPOSED — **halaman baru** |
| 4.2 | Hapus fallback hardcode di `Member::getMaxBooksAllowed()` dkk setelah data tipe lengkap | PROPOSED |
| 4.3 | Dashboard operasional: satu endpoint ringkas + panel antrean tindakan | PROPOSED |
| 4.4 | Modal "write-off denda" dengan alasan wajib | **REQUIRES BUSINESS DECISION** (D-06) |
| 4.5 | Notifikasi jatuh tempo untuk anggota tanpa akun | **REQUIRES BUSINESS DECISION** (D-02) |

---

## 6. Phase 5 — Audit Trail, Keamanan & Pengerasan

**Tujuan:** membuat semua aksi staf dapat ditelusuri, dan menutup celah keamanan yang ditemukan.

### 6.1. Item pekerjaan

| # | Item | Temuan | File |
|---|---|---|---|
| 5.1 | Tabel `transaction_audit_logs` (append-only): `actor_type`, `actor_id`, `channel`, `action`, `subject_type/id`, `before`/`after`, `ip`, `user_agent` | BE-13 | migration baru + model |
| 5.2 | Tulis log pada **semua** mutasi sirkulasi/denda/anggota (saat ini hanya 8 titik di `StaffAccessService` ×5 + `RoleController` ×3) | BE-13 | `LoanService`, `FineController`, `MemberController` |
| 5.3 | Larang `DELETE` pada entitas transaksi; koreksi lewat `cancelled` + alasan | BE-13 | routes + controller |
| 5.4 | Index pendukung: `(subject_type, subject_id)`, `(actor_type, actor_id)`, `(created_at)` | BE-13 | migration baru |
| 5.5 | Index `members.name`, `members.phone` (saat ini **tidak ada**) untuk pencarian | `AUDIT-DATABASE.md` §6 | migration baru |
| 5.6 | Hapus index duplikat pada `members.member_id` & `members.email` | `AUDIT-DATABASE.md` §5 | migration baru |
| 5.7 | Hentikan pemakaian `$request->all()` di `BookController::update` | BE-18 | `BookController.php` |
| 5.8 | Perbaiki `total_fines_collected` agar konsisten dengan `finesSummary()` | BE-15 | `DashboardController.php` |
| 5.9 | Bersihkan tabel mati `fine_payments` | `AUDIT-DATABASE.md` | **REQUIRES BUSINESS DECISION** (D-09) |
| 5.10 | Perbaiki BE-25 (auth mobile) bila belum selesai di jalur paralel | BE-25 | `EnsureActiveMember.php` / controller mobile |

### 6.2. Exit gate Phase 5

- [ ] Setiap aksi mutasi menghasilkan tepat 1 baris audit log dengan aktor & kanal yang benar.
- [ ] Uji: staf A meminjamkan buku → log mencatat `actor_type=staff`, `actor_id=A`, `channel=web_staff`.
- [ ] Uji: anggota mengajukan pinjam via mobile → log mencatat `channel=mobile`.
- [ ] `EXPLAIN` pada query pencarian anggota memakai index (bukan full scan).
- [ ] Tidak ada route `DELETE` pada `borrowings`, `extension_requests`, `fine_transactions`.

---

## 7. Matriks Ketergantungan Fase

```
Phase 1 (fondasi)
   │
   ├──► BE-25 (paralel, jalur terpisah, prioritas tertinggi)
   │
   ▼
Phase 2 (LoanService + lock)
   │
   ▼
Phase 3 (kapabilitas staf, 0 permission / 0 route baru)
   │
   ├──► Phase 4 (butuh D-01..D-10)
   │
   ▼
Phase 5 (audit & pengerasan)
```

**Dependensi keras:**

- Phase 3 **tidak boleh** mulai sebelum gate Phase 2 lulus — endpoint staff baru wajib lewat `LoanService`.
- Phase 4 **tidak boleh** mulai sebelum keputusan D-01..D-10 diambil.
- Phase 5 item 5.2 bergantung pada Phase 2 (log ditulis di dalam `LoanService`).
- Phase 5 item 5.10 boleh selesai kapan saja, tidak memblokir fase lain.

---

## 8. Skenario Pengujian

Semua skenario di bawah **belum dijalankan** — ini rencana uji. Tidak ada test yang dieksekusi saat audit.

**Infrastruktur uji yang ada (EXISTING):** `backend-laravel/tests/Feature/` berisi `AuthTest`, `RbacTest`, `NotificationPreferencesTest`, `StaffPerRoleSeederTest`, `SendBorrowingReminderNotificationsTest`. **Tidak ada** test untuk sirkulasi, stok, denda, atau konkurensi. Frontend **tidak punya** test runner (hanya `typecheck` + `build`).

### 8.1. Uji konkurensi (Phase 2)

| ID | Skenario | Langkah | Ekspektasi |
|---|---|---|---|
| TC-01 | Oversell stok | Buku stok=3; 10 request `POST /borrowings` paralel | 3 sukses, 7 gagal; `stock` tidak < 0 |
| TC-02 | Kuota anggota | Anggota max 2 buku, sudah pinjam 1; 5 request paralel | 1 sukses, 4 gagal |
| TC-03 | Double return | 1 pinjaman `active`; 2 `POST /return` paralel | 1 sukses; 1 `fine_transactions` |
| TC-04 | Double pay | Denda 10.000; 2 `POST /pay-manual` @10.000 paralel | 1 sukses; `paid_amount` ≤ 10.000 |
| TC-05 | Nomor anggota | 10 `POST /members` paralel | 10 `member_id` unik, tanpa 500 |
| TC-06 | Confirm vs return | `confirm()` dan `return()` paralel pada 1 baris | Salah satu menang; status konsisten |

### 8.2. Uji permission (Phase 3)

| ID | Role | Aksi | Ekspektasi |
|---|---|---|---|
| TC-07 | `kasir` | `POST /members` | **403** (tidak punya `members.create`) — sesuai DECISION-16 |
| TC-08 | `kasir` | `POST /borrowings` + `auto_confirm` | 200 (punya create+approve) |
| TC-09 | `book_manager` | `POST /borrowings/{id}/return` | 200 (punya `borrowings.return`) |
| TC-10 | `moderator` | `POST /borrowings` | 403 (hanya 4 permission) |
| TC-11 | `member` (mobile token) | `GET /members` | 403 (bukan staff route) |
| TC-12 | tanpa token | `GET /borrowings` | 401 |

### 8.3. Uji stok & aturan (Phase 2–3)

| ID | Skenario | Ekspektasi |
|---|---|---|
| TC-13 | `available_stock` = stok − pinjaman aktif | Cocok dengan hitung manual; tidak ada kolom tersimpan |
| TC-14 | Anggota tipe `Dosen` pinjam | Durasi 30 hari (dari `membership_types`, bukan hardcode) |
| TC-15 | Anggota tanpa `membership_type` | **Perlu keputusan** — fallback hardcode atau tolak? (D-07) |
| TC-16 | Perpanjangan langsung staf | `due_date` bertambah; `extension_days` terbaca benar (BE-27) |

### 8.4. Uji denda (Phase 3)

| ID | Skenario | Ekspektasi |
|---|---|---|
| TC-17 | Terlambat 5 hari, denda/hari 1.000 | Denda 5.000 |
| TC-18 | Denda melebihi `max_fine_per_book` | Dibuat sebesar batas |
| TC-19 | Bayar sebagian → sisa | `paid_amount` parsial; status bukan `paid` |
| TC-20 | Denda lunas | `is_blocked_by_fine` = false; `members.status` **tidak** berubah (item 3.8) |
| TC-21 | Buku `lost` | `stock` berkurang 1 (satu-satunya mutasi stok di sirkulasi) |

### 8.5. Uji regresi mobile (SEMUA fase)

Gate ini berlaku di **setiap** fase, bukan hanya Phase 5.

| ID | Skenario | Ekspektasi |
|---|---|---|
| TC-22 | `GET mobile/borrowings` sebelum vs sesudah | Bentuk JSON **identik** (dibandingkan field-by-field) |
| TC-23 | `GET mobile/borrowings/history` | Identik |
| TC-24 | `GET mobile/fines` | Identik |
| TC-25 | `GET /books`, `GET /categories` (publik) | Identik |
| TC-26 | `POST mobile/borrowings` (pengajuan) | Identik |
| TC-27 | Diff `Api/Mobile/**` pada fase tanpa item mobile | **Kosong** |

### 8.6. Uji audit log (Phase 5)

| ID | Skenario | Ekspektasi |
|---|---|---|
| TC-28 | Staf pinjamkan buku | 1 log, `channel=web_staff`, `actor_type=staff` |
| TC-29 | Anggota ajukan via mobile | 1 log, `channel=mobile` |
| TC-30 | Perubahan status member | Log mencatat `before`/`after` |
| TC-31 | Percobaan `DELETE` transaksi | 404/405; tidak ada baris terhapus |

---

## 9. Kriteria Penerimaan (Acceptance Criteria)

### 9.1. Kriteria produk — Hybrid Library Service dinyatakan **selesai** bila:

1. Staf dapat mendaftarkan anggota **tanpa** meminta email/password.
2. Staf dapat meminjamkan buku dalam **satu** tindakan (bukan create+confirm terpisah).
3. Staf dapat mengembalikan buku, melihat denda yang terbentuk, dan menerima pembayaran — seluruhnya di Web Staff.
4. Staf dapat memperpanjang pinjaman **tanpa** anggota mengajukan lewat mobile.
5. Staf dapat memblokir & memulihkan anggota.
6. Staf dapat mencari anggota berdasarkan nama/telepon/nomor anggota dengan hasil < 1 detik pada 10.000 anggota.
7. **Tidak ada** operasi perpustakaan yang **wajib** memakai mobile.
8. Seluruh aksi mutasi tercatat di audit log dengan aktor & kanal.
9. Aplikasi mobile **tetap berfungsi** untuk anggota yang memakainya (subject to BE-25).
10. Model stok **tetap** total/terpinjam/tersedia — **tidak** ada sistem eksemplar.

### 9.2. Kriteria teknis

| Kriteria | Ambang |
|---|---|
| Stok negatif | 0 kejadian pada 1.000 transaksi uji paralel |
| Duplikasi pinjaman aktif (buku+anggota sama) | 0 |
| Respons `mobile/*` berubah | 0 field |
| Permission baru ditambahkan | **0** (Phase 1–3) |
| Route baru di frontend | **0** (Phase 1–3) |
| Audit log terisi untuk mutasi | 100% |
| `typecheck` frontend | 0 error |
| Test backend | Semua hijau |

### 9.3. Kriteria "tidak boleh terjadi"

- ❌ Tabel `book_copies` atau kolom barcode per-eksemplar.
- ❌ Kolom `available_stock` tersimpan.
- ❌ Header/detail peminjaman (model tetap 1 baris = 1 buku).
- ❌ Permission baru tanpa keputusan eksplisit.
- ❌ Perubahan pada `.env`, config, atau kredensial.
- ❌ Penghapusan data transaksi (hanya pembatalan).

---

## 10. Estimasi & Urutan Relatif

Estimasi diberikan sebagai **urutan relatif**, bukan tanggal — audit tidak punya data velocity tim.

| Fase | Kompleksitas | Ketergantungan | Risiko |
|---|---|---|---|
| 1 — Fondasi | Rendah–Sedang | tidak ada | Rendah |
| BE-25 (paralel) | Sedang | tidak ada | **Tinggi** (jalur auth) |
| 2 — `LoanService` | **Tinggi** | Phase 1 | Sedang |
| 3 — Kapabilitas staf | **Tinggi** | Phase 2 + D-08 | Sedang |
| 4 — Halaman baru | Sedang | Phase 3 + D-01..D-10 | Sedang |
| 5 — Audit & pengerasan | Sedang | Phase 2 | Rendah |

**Titik kritis:** Phase 2 adalah fase dengan risiko teknis tertinggi karena menyentuh **semua** jalur sirkulasi sekaligus. Phase 3 adalah fase dengan risiko **produk** tertinggi karena mengubah kebiasaan kerja staf.

---

## 11. Risk Register

| ID | Risiko | Dampak | Kemungkinan | Mitigasi |
|---|---|---|---|---|
| R-01 | Refactor `LoanService` memutus jalur mobile | **Tinggi** | Sedang | Gate TC-22..TC-27 setiap fase; diff `Api/Mobile/**` wajib kosong kecuali item eksplisit |
| R-02 | `lockForUpdate` tidak efektif karena ada penulis di luar `LoanService` | Tinggi | Sedang | Audit grep di review; gate "nol penulis di luar `LoanService`" |
| R-03 | Deadlock akibat urutan lock tidak konsisten | Sedang | Sedang | Urutan wajib `books` → `members`; dokumentasikan di `LoanService` |
| R-04 | `kasir` tidak bisa mendaftarkan anggota (DECISION-16) | Sedang | **Tinggi** | Angkat sebagai keputusan bisnis **sebelum** Phase 3, bukan setelah |
| R-05 | Fallback hardcode di `Member` menyamarkan data `membership_types` yang kosong | Sedang | **Tinggi** | Item 4.2 setelah data tipe terisi; sampai itu, jangan andalkan aturan per-tipe |
| R-06 | BE-25 tidak diperbaiki → mobile tetap rusak, staf tetap satu-satunya kanal | **Tinggi** | Tinggi (bila ditunda) | Jalur paralel berprioritas tertinggi; jangan anggap mobile sebagai cadangan |
| R-07 | Audit log ditambahkan tapi tidak lengkap | Sedang | Sedang | Gate 100% cakupan; uji TC-28..TC-31 |
| R-08 | Staf bingung dengan dua jalur peminjaman (1 langkah vs 2 langkah) | Sedang | Sedang | Defaultkan ke 1 langkah; 2 langkah dipertahankan untuk kompatibilitas mobile |
| R-09 | Perubahan `settings` key memutus konfigurasi yang sudah berjalan | Sedang | Rendah | Migrasi data `settings`, bukan rename langsung; **REQUIRES BUSINESS DECISION** |
| R-10 | `members.status='blocked'` dipakai untuk dua arti (keanggotaan vs denda) | Sedang | **Tinggi** | Item 3.8 **sebelum** fitur blokir dipakai luas |
| R-11 | Tidak ada test otomatis sirkulasi → regresi tidak terdeteksi | **Tinggi** | **Tinggi** | Tulis test Feature untuk TC-01..TC-21 **sebagai bagian Phase 2**, bukan setelahnya |
| R-12 | `available_stock` dihitung N+1 → halaman lambat | Rendah | Tinggi | Sudah tercatat BE-17; optimasi di Phase 5, bukan blocker |

---

## 12. Yang Tidak Dikerjakan (dan Alasannya)

| Tidak dikerjakan | Alasan |
|---|---|
| Sistem buku-copy / eksemplar / barcode per-copy | Dilarang eksplisit oleh brief. Model stok tetap total/terpinjam/tersedia. Blueprint ADR-001..012 di `docs/architecture/book-copy-management/` **tidak** diimplementasikan. |
| Kolom `available_stock` tersimpan | Melanggar ADR-004 (stok sebagai turunan). Lihat `AUDIT-DATABASE.md` §7. |
| Header/detail peminjaman + kolom quantity | `borrowings` = 1 baris per buku. Multi-buku = N baris. "Partial return" berlaku per-baris. |
| Redesign UI | Brief melarang. Halaman yang ada diperluas, mengikuti design system yang ada. |
| Halaman baru di Phase 1–3 | Brief: jangan buat halaman bila yang ada bisa diperluas. |
| Permission baru | Desain memilih piggyback pada permission eksisting. |
| Perbaikan BE-25 di dalam Phase 1 | Alasan di §2.4 — jalur terpisah, prioritas tertinggi. |
| Migrasi/seed dijalankan | Audit read-only. Semua perubahan skema adalah **usulan**. |

---

## 13. Batasan Roadmap Ini

- **Belum ada estimasi waktu.** Tidak ada data velocity tim di repository, dan audit tidak mengamati proses pengembangan. Estimasi tanggal akan menyesatkan.
- **Belum ada verifikasi runtime.** Semua gate dirumuskan sebagai uji yang **harus** dijalankan nanti; tidak satu pun dieksekusi saat audit. Aplikasi tidak dijalankan.
- **BE-25 disimpulkan dari pembacaan statis.** Bila ternyata ada `setUserResolver` tambahan di service provider, prioritas BE-25 bisa turun. Lihat `AUDIT-BACKEND.md` §13.
- **DECISION-01..DECISION-16 belum dijawab.** Roadmap menandai titik blokirnya, tidak mengisinya.
- **`routes/console.php` belum diperiksa detail** untuk jadwal overdue; jadwal `updateOverdueStatus` mempengaruhi kapan denda mulai berjalan (TC-17).
- **Tidak ada test sirkulasi yang ada** untuk dijadikan baseline — R-11 menutup ini sebagai bagian Phase 2.
- **Rekomendasi `LoanService` adalah usulan arsitektur**, bukan satu-satunya jalan. Alternatif (Service + Action classes, atau trait) tidak dievaluasi mendalam karena di luar fokus audit.

---

## 14. Rujukan Silang

| Topik | Dokumen |
|---|---|
| Temuan backend BE-01..BE-27 | `AUDIT-BACKEND.md` |
| Temuan frontend FE-01..FE-22 | `AUDIT-FRONTEND.md` |
| Skema, index, usulan DB-A..DB-H | `AUDIT-DATABASE.md` |
| Aturan bisnis BR-01..BR-36 & DECISION-01..16 | `BUSINESS-RULES.md` |
| Kontrak endpoint & matriks permission | `SPESIFIKASI-API.md` |
| Spesifikasi halaman & design system | `SPESIFIKASI-HALAMAN.md` |
| 12 alur Mermaid & gap per alur | `USER-FLOW.md` |
| Analisis & rancangan lengkap 36 bagian | `ANALISIS-DAN-RANCANGAN-HYBRID-LIBRARY-SERVICE.md` |
