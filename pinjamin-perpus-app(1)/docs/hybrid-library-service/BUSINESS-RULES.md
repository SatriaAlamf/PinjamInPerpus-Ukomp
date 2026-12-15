# BUSINESS RULES — Hybrid Library Service

Status: **READ-ONLY.** Dokumen ini **mendeskripsikan** aturan yang berlaku di kode hari ini dan **mengusulkan** aturan tambahan. Tidak ada kode diubah.

> Catatan: aturan sirkulasi kini dipusatkan di
> `app/Services/Circulation/LoanService.php`. Lihat
> [`STATUS-IMPLEMENTASI.md`](./STATUS-IMPLEMENTASI.md) untuk aturan yang sudah berlaku.

## Cara membaca

Setiap aturan diberi label eksplisit:

| Label | Arti |
|---|---|
| **EXISTING** | Perilaku yang benar-benar terjadi di kode sekarang. Diverifikasi ke file:baris. |
| **PROPOSED** | Usulan desain. Belum ada di kode. Boleh ditolak. |
| **DECISION** | **REQUIRES BUSINESS DECISION.** Tidak bisa diputuskan oleh engineer. Harus dijawab pemilik perpustakaan. |
| **BUG** | Perilaku sekarang bertentangan dengan niat yang jelas dari kode/UI. Bukan keputusan bisnis, tetapi cacat. |

Aturan bertanda **DECISION** **tidak boleh** diisi asumsi. Bila belum dijawab, implementasi harus memblokir atau memakai perilaku EXISTING sebagai default.

---

## 1. Identitas & Keanggotaan

### BR-01 — Dua entitas identitas: `users` dan `members` **EXISTING**

- `users` = identitas autentikasi (login, token, role RBAC).
- `members` = profil keanggotaan perpustakaan.
- Relasi 1:1 lewat `members.user_id` (**UNIQUE** `members_user_id_unique`, nullable).
- Sumber: `2026_09_20_000001_create_membership_types_and_applications_table.php`.
- **Konsekuensi:** `borrowings.member_id` → `members.id`, **bukan** `users.id`. Semua riwayat menempel ke `members`.

### BR-02 — Nomor anggota (`member_id`) **EXISTING + BUG**

- Format: `M` + 3 digit (`M001`, `M002`, …).
- Generator: `Member::generateMemberId()` = `MAX(nomor) + 1` via `CAST(SUBSTRING(member_id,2) AS UNSIGNED)`.
- **BUG:** tidak ada lock, tidak ada retry, dan sintaks `SUBSTRING` bersifat MySQL-only. Dua pendaftaran bersamaan → `duplicate key` → 500.
- Tidak ada kolom nomor urut terpisah; `member_id` adalah satu-satunya penomoran.

### BR-03 — Pendaftaran anggota oleh staf **EXISTING (terbatas) + DECISION**

- `POST /api/members` mewajibkan `name`, `email` (unique di `members` **dan** `users`), `password` (min 6), `phone`, `address`, `type`.
- Sumber: `Api/MemberController.php::store()`.
- Artinya: **setiap anggota harus punya email dan password**. Tidak ada jalur "anggota tanpa akun".
- **DECISION-01:** Apakah perpustakaan mengizinkan anggota **tanpa email**?
  - Opsi A: wajib email (status quo). Pengunjung tanpa email tidak bisa menjadi anggota.
  - Opsi B: email opsional; anggota tanpa email tidak bisa login mobile.
  - Opsi C: email opsional, dan dibuat email placeholder internal (`m001@local.invalid`) agar unique terpenuhi.
  - Dampak teknis: Opsi B/C butuh `members.email` → nullable + audit semua kode yang mengasumsikan email ada (`AuthController`, `EnsureActiveMember`, notifikasi email).

### BR-04 — Nomor identitas (NIK/KTM/NIM/NIP) **DECISION**

- `members` **tidak punya** kolom nomor identitas. `members.identity_card` adalah **path file gambar**, bukan nomor.
- `membership_applications.identity_number` ada tetapi **tidak tersinkron** ke `members`.
- **BUG (frontend):** `MembersView` punya kolom dan field `nim_nip` yang wajib diisi, tetapi backend tidak menyimpannya. Lihat `AUDIT-FRONTEND.md` FE-06.
- **DECISION-02:** Apakah perpustakaan butuh menyimpan nomor identitas untuk pencarian & verifikasi?
  - Opsi A: tidak perlu (cukup nama + HP + nomor anggota).
  - Opsi B: simpan satu kolom `identity_number` (nullable, unik per jenis).
  - Opsi C: simpan `identity_type` + `identity_number` (KTP/KTM/NIM/NIP).
  - **Mengapa penting:** kebutuhan "pencarian anggota cepat & akurat" bergantung pada ini. Tanpa nomor identitas, pencarian hanya bisa lewat nama/HP/nomor anggota — dan nama bisa kembar.

### BR-05 — Status keanggotaan **EXISTING + DECISION**

`members.status` = enum `active | blocked | pending`, default `pending`.

| Nilai | Arti yang berlaku |
|---|---|
| `pending` | Pengajuan keanggotaan belum disetujui staf |
| `active` | Boleh meminjam |
| `blocked` | Tidak boleh meminjam |

- Hanya `active` yang boleh meminjam (`BorrowingController::store()` :122).
- **Konflik:** `syncMemberOutstandingFines()` menulis `status='blocked'` **otomatis** saat ada denda belum dibayar. Jadi `blocked` berarti **dua hal**: diblokir manual oleh staf, atau diblokir sistem karena denda.
- Padahal `members.is_blocked_by_fine` sudah ada dan **itulah** yang dicek `EnsureActiveMember`.
- **DECISION-03:** Apakah blokir karena denda harus mengubah `status`?
  - Opsi A: tidak. `status` murni keanggotaan; blokir denda dibaca dari `is_blocked_by_fine`. (Rekomendasi — sudah didukung middleware.)
  - Opsi B: ya, seperti sekarang.
  - **Dampak Opsi A:** anggota yang sudah terlanjur `blocked` karena denda perlu rekonsiliasi sekali jalan. Butuh jawaban atas "status asalnya apa".

### BR-06 — Dua kosakata status yang berbeda **EXISTING + BUG**

| Tabel | Enum |
|---|---|
| `users.status` | `active`, `suspended`, `blocked` |
| `members.status` | `active`, `blocked`, `pending` |

Tidak ada `suspended` di `members`, tidak ada `pending` di `users`. Setiap laporan yang menggabungkan keduanya rawan salah. **BUG:** frontend `MemberStatus` type hanya `'active' | 'blocked'` — `pending` hilang.

---

## 2. Peminjaman

### BR-07 — Siapa yang boleh meminjam **EXISTING**

Semua syarat wajib lolos (`Api/BorrowingController::store()` :121-153):

| # | Syarat | Pesan gagal |
|---|---|---|
| 1 | `members.status === 'active'` | "Anggota tidak aktif" |
| 2 | Tidak punya denda belum dibayar | "Anggota memiliki denda yang belum dibayar: Rp …" |
| 3 | `active_borrowings < max_books` | "Anggota telah mencapai batas maksimal peminjaman (N buku)" |
| 4 | `book.available_stock > 0` | "Stok buku tidak tersedia" |
| 5 | Belum meminjam buku yang sama (status terbuka) | "Anggota sudah meminjam buku ini dan belum dikembalikan" |

- `active_borrowings` = hitung `borrowings` dengan status `pending`, `active`, `overdue`.
- Sumber: `Member::getActiveBorrowingsCountAttribute()`.

### BR-08 — Batas jumlah pinjaman **EXISTING**

Sumber kebenaran: `membership_types.max_books` (bila `members.membership_type_id` terisi). Bila tidak, fallback hardcode per `members.type`:

| `type` | `max_books` fallback |
|---|---|
| Siswa | 2 |
| Mahasiswa | 3 |
| Dosen | 5 |
| Umum | 2 |

- Sumber: `Member::getMaxBooksAllowed()` :267-280.

### BR-09 — Lama pinjam **EXISTING**

Sumber: `membership_types.loan_duration_days`, fallback:

| `type` | hari |
|---|---|
| Siswa | 7 |
| Mahasiswa | 14 |
| Dosen | 30 |
| Umum | 7 |

- `due_date = now() + loan_duration_days`. Sumber: `Member::getBorrowDuration()` :285-298.

### BR-10 — Alur peminjaman dua langkah **EXISTING + PROPOSED**

**EXISTING:** `POST /borrowings` membuat baris `status='pending'`. Baris baru menjadi `active` hanya setelah `POST /borrowings/{id}/confirm`. Baik mobile maupun staf memakai alur yang sama.

- Mobile: `POST /mobile/borrowings/request` → `pending` → staf konfirmasi. UI mobile berkata *"Tunggu konfirmasi dari petugas"*.
- Staf: `POST /borrowings` → `pending` → pindah ke halaman Konfirmasi → `confirm`.

**PROPOSED (staff-assisted):** tambahkan satu jalur "pinjam langsung" untuk staf yang membuat baris **langsung `active`** dalam satu transaksi, dengan syarat:

- permission baru `borrowings.create.direct` (bukan memakai `borrowings.create` yang ada),
- seluruh validasi BR-07 dijalankan ulang di dalam transaksi yang sama,
- `processed_by` terisi,
- audit log tercatat,
- **tidak mengubah** endpoint `POST /mobile/borrowings/request` (mobile tetap dua langkah).

**DECISION-04:** Apakah staf boleh membuat pinjaman langsung `active` tanpa langkah konfirmasi?
- Opsi A: ya, hanya untuk anggota yang sudah diverifikasi & denda bersih (rekomendasi — inilah inti "layanan di meja").
- Opsi B: tidak, semua pinjaman harus `pending` lalu dikonfirmasi (status quo, dua langkah).
- **Mengapa penting:** ini menentukan apakah satu halaman bisa menyelesaikan transaksi di depan pengunjung, atau selalu butuh dua halaman.

### BR-11 — Konfirmasi pinjaman tidak memvalidasi ulang **BUG**

`confirm()` (`:211-242`) hanya mengecek `status === 'pending'`, lalu langsung menulis `active`. Tidak ada pengecekan ulang:

- stok masih tersedia,
- kuota anggota belum terlampaui,
- denda belum muncul,
- anggota belum diblokir sejak pengajuan.

**Akibat:** pengajuan `pending` bisa dikonfirmasi berbulan-bulan kemudian meski buku sudah habis atau anggota sudah diblokir. **Ini harus diperbaiki di `LoanService` apa pun keputusan BR-10.**

### BR-12 — Satu baris per buku **EXISTING (struktural)**

- Tabel `borrowings` **tidak punya** tabel item dan **tidak punya** kolom `quantity`.
- "Pinjam 3 buku" = 3 baris `borrowings`.
- "Kembalikan sebagian" = kembalikan sebagian baris; tidak ada konsep "kembalikan 1 dari 3 eksemplar judul yang sama".

### BR-13 — Stok buku tanpa eksemplar **EXISTING (batasan yang harus dipertahankan)**

- `books.stock` = total eksemplar.
- `borrowed_count` = `COUNT(borrowings WHERE status IN ('pending','active','overdue'))` — **accessor, bukan kolom**.
- `available_stock` = `max(0, stock − borrowed_count)` — **accessor, bukan kolom**.
- Tidak ada tabel `book_copies`, tidak ada barcode per eksemplar.
- **Konsekuensi yang harus diterima:** sistem **tidak tahu** eksemplar mana yang dipegang siapa. Bila satu judul punya 3 eksemplar dan ketiganya rusak berbeda, tidak bisa dibedakan.
- `books.stock` hanya berubah di dua tempat: (a) CRUD buku oleh staf, (b) `decrement('stock')` saat pengembalian dengan kondisi `lost`.
- **Tidak ada `increment`** — stok tidak pernah naik otomatis.

### BR-14 — Stok negatif mungkin terjadi **BUG + DECISION**

- Tidak ada `CHECK (stock >= 0)`.
- `available_stock` memakai `max(0, …)` sehingga **menyembunyikan** angka negatif.
- Bila `stock` = 1 tetapi ada 3 pinjaman terbuka (mungkin karena race condition BR-16), UI menampilkan `available_stock = 0` — terlihat wajar, padahal datanya tidak konsisten.
- **DECISION-05:** Bila `available_stock` dihitung 0 padahal ada pinjaman terbuka > stok, apa yang harus dilakukan?
  - Opsi A: tampilkan peringatan ke staf di halaman buku ("stok tidak konsisten: 3 pinjaman vs 1 eksemplar") dan blokir pinjaman baru.
  - Opsi B: diamkan (status quo).
  - Rekomendasi: A — ini satu-satunya cara staf tahu ada masalah tanpa query manual.

### BR-15 — Anggota tidak boleh meminjam judul yang sama dua kali **EXISTING**

Dicek di aplikasi (`:146-153`), **tidak** dijamin DB. Lihat BR-16.

### BR-16 — Semua jalur sirkulasi rawan race condition **BUG (critical)**

- **Nol** `lockForUpdate`/`sharedLock` di seluruh aplikasi.
- **Nol** `DB::transaction` di `BorrowingController`.
- Pola yang terjadi: baca stok → (jeda) → insert. Dua staf menekan "Pinjam" bersamaan pada buku stok 1 → dua baris `pending` tercipta.
- Hal yang sama untuk: pengembalian ganda, pembayaran denda ganda, pembuatan `member_id` (BR-02), persetujuan perpanjangan ganda.

**PROPOSED:** semua mutasi sirkulasi lewat satu `LoanService` dengan `DB::transaction` + `lockForUpdate` pada `books` dan `members`, ditambah constraint DB (lihat `AUDIT-DATABASE.md` DB-D).

**DECISION-06:** Apakah boleh menambah **constraint DB** yang menolak pinjaman ganda pada level database (generated column + unique index)?
- Opsi A: ya (rekomendasi). Menutup celah secara permanen, termasuk dari proses lain/skrip.
- Opsi B: tidak, cukup di aplikasi (status quo — celah tetap ada).
- Catatan: teknik ini sudah dipakai di ADR-012 dokumen `book-copies`, jadi bukan hal baru bagi proyek.

---

## 3. Pengembalian

### BR-17 — Siapa yang boleh mengembalikan **EXISTING**

- `returnBook()` menerima `status IN ('active','overdue')`.
- `confirmReturn()` menerima `status = 'waiting_return'` (permintaan kembali dari mobile).
- Kondisi buku: `good | fair | poor | damaged | lost` — **lima nilai, sesuai enum DB final**.

### BR-18 — Kondisi buku saat diserahkan **BUG**

- `confirm()` mencoba menulis `book_condition_borrow` — **kolom ini tidak ada** dan tidak `fillable`, jadi dibuang diam-diam.
- Kolom `book_condition` hanya diisi saat **kembali**.
- **Akibat:** tidak ada baseline kondisi. Denda kerusakan tidak bisa dibantah/dibuktikan.
- **DECISION-07:** Apakah perlu mencatat kondisi saat pinjam **dan** saat kembali?
  - Opsi A: hanya kondisi kembali (status quo) — sederhana, tapi rawan sengketa.
  - Opsi B: catat keduanya (`condition_out`, `condition_in`) — butuh 1 kolom baru + perubahan form.
  - Rekomendasi: B untuk layanan berbasis meja, karena staf dan anggota bertemu langsung.

### BR-19 — Dua implementasi pengembalian **BUG**

`returnBook()` dan `confirmReturn()` adalah implementasi kembar dengan perbedaan halus. Pada `returnBook()`, update `borrowings` terjadi **di luar** transaksi yang membuat `fine_case` — bila pembuatan denda gagal, pinjaman sudah `returned` tetapi denda tidak ada.

### BR-20 — Pengembalian ganda **BUG**

Tidak ada unique constraint pada `fine_cases.borrowing_id`. Dua permintaan kembali bersamaan bisa membuat dua kasus denda untuk satu pinjaman.

### BR-21 — Stok saat buku hilang **EXISTING + DECISION**

- Bila `book_condition = 'lost'`, `books.stock` di-`decrement`.
- **Tidak ada** penggantian stok bila buku yang hilang kemudian ditemukan/diganti.
- **DECISION-08:** Bila buku hilang lalu diganti anggota (bayar ganti rugi), apakah `books.stock` dinaikkan kembali otomatis, atau staf menaikkan manual lewat edit buku?
  - Opsi A: manual oleh staf (status quo — aman, tapi mudah terlupa).
  - Opsi B: otomatis saat denda `lost` lunas.
  - **Mengapa penting:** menentukan apakah stok bisa "menyusut permanen" tanpa jejak.

---

## 4. Perpanjangan

### BR-22 — Hanya anggota yang boleh mengajukan **EXISTING**

- `POST /extensions` (mobile) membuat `extension_requests` dengan status `pending`.
- Staf hanya bisa **approve/reject**; **tidak bisa** membuat perpanjangan langsung.

### BR-23 — Batas perpanjangan **EXISTING (tidak konsisten)**

- `ExtensionRequestController::store()` memakai `Setting::get('max_extensions', 2)` — **global**.
- `Member::getMaxRenewals()` membaca `membership_types.max_renewals` — **per tipe** — tetapi **tidak pernah dipanggil** di mana pun.
- `Member::getRenewalDuration()` juga **tidak pernah dipanggil**.
- **Akibat:** kolom `max_renewals` dan `renewal_duration_days` di `membership_types` adalah data mati. UI pengaturan tipe keanggotaan menampilkannya, tetapi mengubahnya tidak berefek.
- **DECISION-09:** Aturan perpanjangan mana yang berlaku?
  - Opsi A: per tipe keanggotaan (`membership_types`) — konsisten dengan batas pinjam & lama pinjam.
  - Opsi B: global (`settings`) — status quo.
  - Rekomendasi: A. Alasannya, batas pinjam dan lama pinjam sudah per tipe; membuat perpanjangan global adalah satu-satunya pengecualian dan itulah sumber kebingungan.

### BR-24 — Approve perpanjangan tidak memvalidasi **BUG**

`approve()` tidak mengecek apakah `borrowing` masih `active`, dan tidak dibungkus transaksi. Bisa menyetujui perpanjangan untuk pinjaman yang sudah kembali.

### BR-25 — Staf tidak bisa memperpanjang langsung **GAP**

**DECISION-10:** Apakah staf boleh memperpanjang langsung di meja (tanpa pengajuan mobile)?
- Opsi A: ya — anggota datang membawa buku, staf perpanjang, selesai.
- Opsi B: tidak — anggota harus mengajukan lewat aplikasi.
- **Mengapa penting:** Opsi B berarti anggota tanpa aplikasi **tidak bisa** memperpanjang sama sekali. Ini bertentangan langsung dengan tujuan Hybrid Library.

---

## 5. Denda

### BR-26 — Struktur denda **EXISTING**

Tiga tabel berlapis:

| Tabel | Peran |
|---|---|
| `fine_cases` | Tagihan. `origin` = `automatic` (dari pengembalian) / `manual` (dibuat staf). |
| `fine_charges` | Komponen: `late`, `damage`, `lost`, `additional`. |
| `fine_transactions` | Pembayaran. `method` = `manual | midtrans | xendit`. |

`fine_payments` = **tabel mati** (tidak pernah ditulis).

### BR-27 — Denda keterlambatan **EXISTING**

- `lateDays = due_date → reference_date` (tanggal kembali, atau hari ini bila belum kembali).
- `graceDays` = `settings.fine_grace_days` (default 0).
- `finePerDay` = `settings.fine_per_day` (default 1000).
- Cap = `settings.max_fine_per_book` (default 50000).
- **Penting:** `fine_per_day` **global**, meski `membership_types.fine_per_day` ada dan `Member::getFinePerDay()` mendefinisikannya — fungsi itu **tidak pernah dipanggil**.
- **DECISION-11:** Tarif denda per hari: global atau per tipe keanggotaan?
  - Opsi A: global (`settings`) — status quo.
  - Opsi B: per tipe (`membership_types.fine_per_day`) — konsisten dengan BR-23.
  - **Wajib diputuskan bersama BR-23**, karena keduanya adalah pertanyaan yang sama: apakah `membership_types` adalah sumber kebijakan sirkulasi, atau hanya metadata?

### BR-28 — Denda kerusakan & kehilangan **EXISTING + DECISION**

- Rusak: `settings.fine_damage_mode` (`fixed` | `percentage`), `fine_damage_percentage`, `fine_damaged` (default 50000).
- Hilang: `settings.fine_lost_mode` (`replacement_cost` | `fixed`), `fine_lost` (default 100000), atau `books.replacement_price` bila ada.
- **DECISION-12:** Apakah nominal denda rusak/hilang boleh dinegosiasikan staf di meja?
  - Opsi A: tidak, selalu hitungan sistem (status quo).
  - Opsi B: staf boleh menimpa, wajib mengisi alasan, tercatat di audit.
  - Dokumen arsitektur `book-copies` menyatakan prinsip *"Denda kerusakan tidak dihitung otomatis; staff memutuskan nominalnya"* — **bertentangan** dengan status quo. Perlu keputusan eksplisit.

### BR-29 — Anggota dengan denda tidak boleh meminjam **EXISTING**

- `hasOutstandingFines()` → tolak pinjaman.
- Efek samping: `syncMemberOutstandingFines()` juga menulis `members.status='blocked'` (lihat BR-05).

### BR-30 — Pembayaran manual **EXISTING**

- `POST /fines/{id}/pay-manual` — dipakai frontend. Menerima `amount` (boleh sebagian), `manual_method` (`cash|transfer|debit|qris`), `notes`.
- `POST /members/{id}/pay-fines` — jalur kedua, **tidak dipakai frontend**.
- `fine_transactions.method` hanya `manual|midtrans|xendit`; instrumen riil ada di `manual_method`.
- Tidak ada idempotency key → dua klik "Bayar" bisa membuat dua transaksi `paid`.

### BR-31 — Denda boleh dibayar sebagian **EXISTING**

- `partially_paid` adalah status sah.
- **DECISION-13:** Apakah anggota dengan denda **sebagian** masih diblokir?
  - Opsi A: ya, selama `outstanding_amount > 0`.
  - Opsi B: tidak, blokir hanya bila menunggak lebih dari N hari.
  - **Mengapa penting:** Opsi A berarti anggota yang membayar Rp 1.000 dari Rp 1.100 tetap tidak bisa meminjam.

---

## 6. Notifikasi

### BR-32 — Notifikasi dikirim otomatis **EXISTING**

- `NotificationEventPublisher` dipanggil pada: pembuatan pinjaman, konfirmasi, penolakan, pengembalian, perpanjangan disetujui/ditolak, pendaftaran disetujui/ditolak.
- Idempotency key per event (`borrow-created:{id}` dst.) — praktik baik yang layak ditiru untuk audit.

### BR-33 — Anggota tanpa aplikasi tidak menerima notifikasi **GAP**

- Notifikasi masuk ke tabel `notifications` (dibaca lewat aplikasi mobile) + FCM.
- Anggota tanpa akun login **tidak bisa** menerima notifikasi apa pun.
- **DECISION-14:** Bagaimana anggota tanpa aplikasi diberi tahu jatuh tempo / denda?
  - Opsi A: tidak diberi tahu (status quo implisit).
  - Opsi B: SMS/WhatsApp (butuh gateway, biaya).
  - Opsi C: cetak slip jatuh tempo saat pinjam (nol biaya infrastruktur).
  - Rekomendasi: C untuk Phase 1, B sebagai Phase 5.

---

## 7. Audit & Pencatatan

### BR-34 — Audit trail hanya untuk aksi staf/RBAC **EXISTING (gap besar)**

`StaffActivityLog::record()` hanya dipanggil di **8 tempat**:

| Aksi | Lokasi |
|---|---|
| `staff.created` | `StaffAccessService:62` |
| `staff.updated` | `:95` |
| `staff.role_assigned` | `:122` |
| `staff.status_changed` | `:153` |
| `staff.password_reset` | `:179` |
| `role.created` | `RoleController:86` |
| `role.updated` | `:125` |
| `role.deleted` | `:150` |

**Nol** pencatatan untuk: buku, kategori, anggota, peminjaman, pengembalian, perpanjangan, denda, ulasan, notifikasi, pengaturan.

**PROPOSED:** semua mutasi sirkulasi & denda menulis audit log dengan `actor_user_id`, `action`, `subject`, `meta` (before/after untuk nilai uang), `ip_address`, `user_agent`.

### BR-35 — Siapa menerima pengembalian tidak tercatat **BUG**

- `borrowings` tidak punya kolom `received_by`/`returned_to`.
- `BorrowingController::show()` bahkan mencoba eager-load relasi `returnedTo` yang **tidak ada** → 500.
- **DECISION-15:** Apakah perlu mencatat staf yang menerima pengembalian fisik?
  - Opsi A: ya (rekomendasi) — 1 kolom `received_by_user_id`, memungkinkan penelusuran bila buku bermasalah.
  - Opsi B: tidak — cukup `processed_by` yang sudah ada.

### BR-36 — Tidak ada penanda asal transaksi **BUG (gap desain)**

Tidak ada kolom `source` di `borrowings`, `extension_requests`, `fine_transactions`. Tidak bisa menjawab "berapa persen transaksi lewat aplikasi vs lewat meja". Ini juga membuat laporan Hybrid Library tidak mungkin dibuat.

---

## 8. Ringkasan Keputusan yang Dibutuhkan

| ID | Pertanyaan | Blokir apa |
|---|---|---|
| DECISION-01 | Anggota boleh tanpa email? | Pendaftaran tanpa aplikasi (inti fitur) |
| DECISION-02 | Simpan nomor identitas? | Pencarian akurat |
| DECISION-03 | Blokir denda mengubah `status`? | Integritas laporan keanggotaan |
| DECISION-04 | Staf boleh pinjam langsung `active`? | Alur satu langkah di meja |
| DECISION-05 | Tampilkan peringatan stok tidak konsisten? | Deteksi data korup |
| DECISION-06 | Constraint DB anti pinjaman ganda? | Penutupan race condition permanen |
| DECISION-07 | Catat kondisi buku dua arah? | Sengketa denda kerusakan |
| DECISION-08 | Stok naik otomatis saat ganti rugi? | Akurasi stok |
| DECISION-09 | Perpanjangan per tipe atau global? | Konsistensi kebijakan |
| DECISION-10 | Staf boleh perpanjang langsung? | Anggota tanpa aplikasi tidak bisa perpanjang |
| DECISION-11 | Tarif denda per tipe atau global? | Sama dengan DECISION-09 |
| DECISION-12 | Staf boleh menimpa nominal denda? | Fleksibilitas meja vs otomasi |
| DECISION-13 | Denda sebagian tetap memblokir? | Keadilan vs kepastian |
| DECISION-14 | Notifikasi untuk anggota tanpa aplikasi? | Keterjangkauan layanan |
| DECISION-15 | Catat staf penerima pengembalian? | Akuntabilitas |

**Rekomendasi urutan menjawab:** DECISION-01 → DECISION-04 → DECISION-10 → DECISION-09/11 (satu paket) → sisanya. Empat yang pertama menentukan bentuk arsitektur; sisanya menentukan parameter.

---

## 9. Aturan yang **tidak** boleh diubah tanpa keputusan eksplisit

Ini bukan usulan — ini pagar agar desain baru tidak merusak yang sudah jalan:

1. **Model stok berbasis `books.stock`** — tanpa tabel eksemplar. (Batasan tugas.)
2. **`borrowings` satu baris per buku** — tanpa tabel item, tanpa kolom `quantity`.
3. **`borrowings.member_id` → `members.id`** — bukan `users.id`.
4. **Endpoint `mobile/*` tidak diubah bentuknya** — mobile sudah rilis dan memakai `https://…ngrok-free.dev/api/`.
5. **`available_stock` dan `borrowed_count` tetap accessor**, bukan kolom tersimpan.
6. **`POST /mobile/borrowings/request` tetap menghasilkan `pending`** — mobile bergantung pada copy "tunggu konfirmasi petugas".
7. **`fine_transactions.method` tetap `manual|midtrans|xendit`** — instrumen di `manual_method`.
8. **Nama permission yang sudah dipakai frontend tidak diganti** — 56 slug sudah terikat di 130 titik rute.
