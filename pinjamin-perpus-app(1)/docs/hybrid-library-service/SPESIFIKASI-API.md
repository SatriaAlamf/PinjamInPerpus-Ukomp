# SPESIFIKASI API — Hybrid Library Service

Status: **DESAIN. Tidak ada rute, controller, atau kode yang dibuat/diubah.** Semua endpoint di bawah adalah usulan.

Dokumen ini hanya mendefinisikan **tambahan dan perubahan minimal** di atas `backend-laravel/routes/api.php` (489 baris, 130 binding `permission:`). Endpoint yang sudah ada **tidak dihapus, tidak diganti nama, dan tidak diubah bentuk responsnya**.

---

## 1. Prinsip Desain

1. **Mobile tidak boleh rusak.** Semua yang berprefix `mobile/*` dan endpoint publik (`/books`, `/categories`, `/banners/active`, `/settings/public`) **tidak disentuh**. Mobile memakai base URL `https://…ngrok-free.dev/api/` dan 74 deklarasi Retrofit.
2. **Satu sumber aturan.** Validasi sirkulasi dipindah ke `App\Services\Circulation\LoanService`; controller staff dan mobile hanya memanggilnya. Saat ini aturan yang sama ditulis dua kali (`Api\BorrowingController` vs `Api\Mobile\BorrowingController`).
3. **Tidak ada permission baru bila bisa ditumpuk.** Hanya 3 permission baru diusulkan, dan semuanya bisa ditolak tanpa merusak desain.
4. **Perluas endpoint yang ada lebih dulu.** Endpoint baru hanya dibuat bila menumpangkan parameter ke endpoint lama akan membuat semantiknya kabur.
5. **Semua mutasi sirkulasi** dalam `DB::transaction` + `lockForUpdate`, dan menulis `staff_activity_logs`.

### 1.1. Konvensi respons (sudah berlaku)

`App\Traits\ApiResponse`:

```json
// sukses tunggal
{ "success": true, "message": "…", "data": { … } }

// sukses paginasi
{ "success": true, "data": [ … ], "pagination": {
    "current_page": 1, "last_page": 5, "per_page": 15,
    "total": 72, "from": 1, "to": 15 } }

// gagal
{ "success": false, "message": "…", "errors": { … } }
```

Semua endpoint baru **wajib** memakai bentuk ini. Frontend `services/api.ts` sudah memetakannya (`ApiResponse<T>`, `PaginatedResponse<T>`).

### 1.2. Konvensi error baru (diusulkan)

Untuk kegagalan konkurensi, kembalikan `409` dengan `code` mesin, bukan hanya pesan:

```json
{ "success": false, "message": "Buku sedang dipinjam anggota lain.",
  "code": "BOOK_ALREADY_ON_LOAN" }
```

Alasan: frontend butuh membedakan "stok habis" (tampilkan pesan) dari "silakan coba lagi" (retry otomatis). Saat ini semua kegagalan sirkulasi adalah `422` dengan teks Indonesia bebas, sehingga tidak bisa ditangani secara programatis.

---

## 2. Endpoint yang Diubah (bukan baru)

### 2.1. `GET /api/members` — tambah mode lookup ringkas

**Rute:** sudah ada (`routes/api.php:251`, `permission:members.view`).
**Controller:** `Api\MemberController::index`.
**Dipakai:** `MembersView.vue` (tabel), `TransactionsView.vue` (dropdown), `FinesView.vue` (dropdown).

**Masalah sekarang:**

- `search` memakai `LIKE '%…%'` pada `name`, `email`, `member_id`, `phone` — tanpa index untuk `name`/`phone`.
- Tidak ada pembeda antara "cari untuk tabel" dan "cari untuk typeahead".
- `per_page` maksimum tidak dibatasi; frontend memakai `per_page=100` (Transactions) dan `200` (Fines) sebagai kompensasi.

**Perubahan (aditif):**

| Param | Tipe | Default | Keterangan |
|---|---|---|---|
| `search` | string | — | **Sudah ada.** Ditambah: `member_id` dicocokkan **prefix** lebih dulu (memakai unique index), lalu fallback infix. |
| `mode` | `full` \| `lookup` | `full` | **Baru.** `lookup` mengembalikan objek ringkas untuk typeahead. |
| `has_overdue` | bool | — | **Baru.** Filter anggota dengan pinjaman terlambat. |
| `is_blocked_by_fine` | bool | — | **Baru.** Filter blokir denda (memakai `is_blocked_by_fine`, bukan `status`). |
| `membership_type_id` | int | — | **Baru.** Filter per tipe keanggotaan. |

**Respons `mode=lookup`** (maksimum 20 baris, diurutkan relevansi):

```json
{ "success": true, "data": [
  { "id": 12, "member_id": "M012", "name": "Budi Santoso",
    "phone": "0812…", "type": "Mahasiswa", "status": "active",
    "is_blocked_by_fine": false,
    "open_loans": 2, "outstanding_fines": 0,
    "label": "M012 · Budi Santoso · 0812…" }
] }
```

**Mengapa `label`:** frontend saat ini menyusun label sendiri (`TransactionsView.vue:169`), dan salah karena memakai `nim_nip` yang tidak ada. Menyediakan `label` dari server menghilangkan duplikasi dan bug itu.

**Batas:** bila `search` kosong pada `mode=lookup`, kembalikan `[]` — jangan pernah mengirim seluruh daftar anggota ke typeahead.

---

### 2.2. `POST /api/members` — email & password menjadi opsional

**Rute:** sudah ada (`:252`, `permission:members.create`).
**Controller:** `Api\MemberController::store`.

**Masalah sekarang:** `email` dan `password` **wajib** (`unique:members,email|unique:users,email`, `min:6`). Ini memblokir pendaftaran pengunjung tanpa akun (lihat `BUSINESS-RULES.md` BR-03 / DECISION-01).

**Perubahan (aditif):**

| Field | Sebelum | Sesudah | Catatan |
|---|---|---|---|
| `name` | required | required | tetap |
| `email` | **required, unique** | `nullable`, unique bila ada | **BERGANTUNG DECISION-01** |
| `password` | **required, min 6** | `nullable`, min 6, `required_with:email` | **BERGANTUNG DECISION-01** |
| `phone` | required | required | tetap |
| `address` | required | required | tetap |
| `type` | required, in 4 nilai | required | tetap |
| `membership_type_id` | — | `nullable\|exists:membership_types,id` | **baru**, agar kebijakan pinjam tidak jatuh ke fallback hardcode |
| `identity_number` | — | `nullable\|string\|max:32` | **BERGANTUNG DECISION-02** |
| `status` | — | `nullable\|in:active,pending` | staf boleh langsung `active` untuk pendaftaran di meja |

**Aturan turunan (wajib, bukan opsional):**

1. Bila `email` kosong → **jangan** buat baris `users`. `members.user_id = NULL`.
2. Bila `email` ada → buat `users` dengan `role='member'`, `password` = input, `status='active'`, lalu `members.user_id = user.id`.
3. `member_id` digenerate **di dalam transaksi dengan lock** (memperbaiki `generateMemberId()` MAX+1 tanpa lock).
4. Bila `status` tidak dikirim → `pending` (perilaku sekarang untuk jalur mobile), tetapi untuk staf default `active` **hanya bila** `status` eksplisit dikirim. Jangan mengubah default diam-diam.
5. Tulis `staff_activity_logs` (`action = 'member.created'`, `meta` berisi apakah akun login dibuat).

**Respons:** `201` dengan objek `Member` + `has_login_account: bool`.

**Kompatibilitas mobile:** jalur mobile (`POST /member/register`) tetap mewajibkan email+password; hanya endpoint staf yang dilonggarkan.

---

### 2.3. `POST /api/borrowings` — tambah `activate`

**Rute:** sudah ada (`:292`, `permission:borrowings.create`).
**Controller:** `Api\BorrowingController::store`.

**Masalah sekarang:** selalu membuat `status='pending'`, sehingga staf harus pindah halaman untuk mengonfirmasi (dua langkah, dua halaman). Lihat `BUSINESS-RULES.md` BR-10 / DECISION-04.

**Perubahan (aditif):**

```json
POST /api/borrowings
{
  "member_id": 12,
  "book_id": 34,
  "notes": "Pinjam di meja",
  "activate": true,                    // BARU, opsional, default false
  "book_condition": "good",            // BARU, opsional, hanya bila activate
  "due_date": "2026-12-01"             // BARU, opsional, override
}
```

**Aturan:**

| `activate` | Perilaku |
|---|---|
| `false` / tidak ada | **Persis seperti sekarang** — buat `pending`, kirim notifikasi `BOOK_BORROWED`. Tidak ada perubahan. |
| `true` | Validasi penuh dijalankan **ulang di dalam transaksi**, lalu baris dibuat langsung `status='active'`, `processed_by` terisi, `book_condition` (kondisi serah) tercatat. |

**Gerbang permission ganda:** `activate=true` memerlukan **`borrowings.create` DAN `borrowings.approve`**. Ini mencegah pelebaran hak: `kasir` sudah punya keduanya, `member_manager` (yang punya `borrowings.view` saja) tidak bisa memakainya. Tidak perlu permission baru.

**`due_date` override** dijaga `borrowings.approve`. Bila kosong → `now() + getBorrowDuration()`.

**Mengapa bukan endpoint baru `POST /borrowings/direct`:** satu rute, satu permission surface, satu service frontend. Menambah rute berarti menambah titik yang harus diaudit, dan `activate` bersifat aditif murni — klien lama yang tidak mengirimnya mendapat perilaku identik.

**Error baru:**

| Kondisi | HTTP | `code` |
|---|---|---|
| Stok habis | 422 | `BOOK_OUT_OF_STOCK` |
| Kuota anggota penuh | 422 | `MEMBER_LOAN_LIMIT_REACHED` |
| Denda belum lunas | 422 | `MEMBER_HAS_OUTSTANDING_FINE` |
| Anggota diblokir | 422 | `MEMBER_BLOCKED` |
| Sudah meminjam judul sama | 409 | `BOOK_ALREADY_ON_LOAN` |
| Konkurensi gagal setelah retry | 409 | `CONCURRENCY_CONFLICT` |

---

### 2.4. `POST /api/borrowings/{id}/return` — tambah `received_by` & idempotensi

**Rute:** sudah ada (`:300`, `permission:borrowings.return`).

**Masalah sekarang:** update `borrowings` terjadi di luar transaksi yang membuat `fine_case`; pengembalian ganda mungkin; staf penerima tidak tercatat.

**Perubahan:**

1. Seluruh isi method dibungkus `DB::transaction` + `lockForUpdate` pada baris `borrowing`.
2. Kolom baru `received_by_user_id` (nullable) diisi dari `auth()->id()`.
3. Bila `status` sudah `returned` → `409 { code: "ALREADY_RETURNED" }` (sekarang hanya `422` teks).
4. `book_condition` wajib dikirim (sekarang `sometimes`, default `good` — berbahaya: pengembalian tanpa menyebut kondisi diam-diam dianggap baik).

**Respons** (bentuk lama dipertahankan, ditambah field):

```json
{ "success": true, "message": "…", "data": {
    "borrowing": { … },
    "fine": 4500,
    "member_total_fines": 4500,
    "fine_case": { "id": 7, "code": "FINE-…", "status": "unpaid" }   // BARU
} }
```

---

### 2.5. `POST /api/extensions/{id}/approve` — validasi + transaksi

**Rute:** sudah ada (`:313`, `permission:extensions.approve`).

**Masalah sekarang:** tidak mengecek `borrowing.status`, tidak dibungkus transaksi, sehingga bisa menyetujui perpanjangan untuk pinjaman yang sudah kembali (`BUSINESS-RULES.md` BR-24).

**Perubahan:**

1. Tolak bila `borrowing.status` bukan `active`/`overdue` → `409 { code: "BORROWING_NOT_ACTIVE" }`.
2. Tolak bila sudah ada perpanjangan `approved` melebihi batas → `422 { code: "EXTENSION_LIMIT_REACHED" }`.
3. Batas dibaca dari `membership_types.max_renewals` bila ada, fallback `settings.max_extensions` (**BERGANTUNG DECISION-09**).
4. `DB::transaction` + `lockForUpdate` pada `borrowing`.
5. Audit log `extension.approved` dengan `meta = { old_due_date, new_due_date, days }`.

---

### 2.6. `GET /api/fines` — tambah agregat server

**Rute:** sudah ada (`:359`, `permission:fines.view`).

**Masalah sekarang:** `FinesView.vue:61-67` menghitung total dengan `reduce` atas **halaman yang tampil**, jadi total outstanding salah di halaman > 1 (`AUDIT-FRONTEND.md` FE-17).

**Perubahan (aditif):** sertakan blok `summary` di root respons, dihitung dari **seluruh hasil filter**, bukan halaman:

```json
{ "success": true,
  "data": [ … ],
  "pagination": { … },
  "summary": {                        // BARU
    "total_outstanding": 275000,
    "total_issued": 900000,
    "unpaid_count": 14,
    "partially_paid_count": 3,
    "paid_count": 41
  } }
```

Satu query agregat tambahan (`SUM`, `COUNT` dengan `GROUP BY status`) — tidak menambah round-trip. Frontend cukup berhenti menghitung sendiri.

---

## 3. Endpoint Baru (minimal)

Hanya **dua** yang diusulkan. Sisanya bisa ditumpangkan ke endpoint yang ada.

### 3.1. `GET /api/members/{member}/overview`

**Permission:** `members.view` (permission yang sudah ada).
**Tujuan:** satu panggilan untuk seluruh panel detail anggota, menggantikan rangkaian panggilan terpisah di modal detail.

**Mengapa perlu endpoint baru:** panel detail anggota membutuhkan 4 domain (keanggotaan, pinjaman, denda, kebijakan) yang saat ini tersebar di `GET /members/{id}`, `GET /members/{id}/borrowings`, `GET /members/{id}/fine-details`, dan `GET /membership-types/{id}`. Menggabungkannya di klien berarti 4 round-trip dan 4 penanganan error — persis pola yang membuat `MembersView` sekarang tidak menampilkan riwayat pinjaman sama sekali.

**Respons:**

```json
{ "success": true, "data": {
  "member": {
    "id": 12, "member_id": "M012", "name": "Budi Santoso",
    "email": null, "phone": "0812…", "type": "Mahasiswa",
    "status": "active", "is_blocked_by_fine": false,
    "has_login_account": false, "created_at": "2026-01-04T…"
  },
  "policy": {
    "membership_type": { "id": 2, "name": "Mahasiswa", "code": "MHS" },
    "max_books": 3, "loan_duration_days": 14,
    "max_renewals": 2, "fine_per_day": 1000
  },
  "quota": { "open_loans": 2, "remaining": 1 },
  "open_loans": [
    { "id": 88, "book": { "id": 34, "title": "…", "author": "…" },
      "borrow_date": "2026-11-01", "due_date": "2026-11-15",
      "days_remaining": 0, "is_overdue": true, "status": "overdue" }
  ],
  "fines": {
    "total_outstanding": 4500,
    "cases": [ { "id": 7, "code": "FINE-…", "status": "unpaid",
                 "subtotal_amount": 4500, "outstanding_amount": 4500 } ]
  },
  "recent_history": [
    { "id": 71, "book_title": "…", "borrow_date": "2026-09-01",
      "return_date": "2026-09-14", "book_condition": "good", "fine": 0 }
  ]
} }
```

**Batas:** `open_loans` maksimum 20, `recent_history` maksimum 10 (parameter `history_limit`, default 10, maks 50). Riwayat lengkap tetap lewat `GET /members/{id}/borrowings` yang sudah ada.

**Catatan:** `policy` dikembalikan eksplisit karena `Member::getMaxBooksAllowed()` dan kawan-kawan punya fallback hardcode yang tidak terlihat dari luar. Menampilkan angkanya membuat staf tahu **aturan mana yang sedang berlaku** — penting ketika `membership_type_id` kosong.

---

### 3.2. `GET /api/circulation/lookup`

**Permission:** `borrowings.view` (sudah ada).
**Tujuan:** satu titik masuk untuk meja sirkulasi — memindai/mengetik kode apa pun (QR anggota, nomor anggota, atau ISBN) dan mendapat konteks lengkap untuk memutuskan pinjam/kembali.

**Mengapa perlu endpoint baru:** `POST /borrowings/scan-borrow` dan `scan-return` sudah ada, tetapi keduanya **langsung melakukan mutasi**. Staf butuh langkah "lihat dulu" sebelum "lakukan" — terutama karena QR buku berisi kode buku, bukan ID pinjaman, dan `scanReturn` ambigu tanpa anggota (`AUDIT-BACKEND.md` BE-09).

**Request:** `GET /api/circulation/lookup?code=<isi QR atau ketikan>`

**Perilaku:** deteksi jenis kode berurutan — `member_id` → `books.isbn` → `books.id` → JSON QR lama (`{"type":"member"|"book"}`).

**Respons (kode = anggota):**

```json
{ "success": true, "data": {
  "kind": "member",
  "member": { … sama seperti overview.member … },
  "policy": { … },
  "quota": { "open_loans": 2, "remaining": 1 },
  "open_loans": [ … ],
  "fines": { "total_outstanding": 0 },
  "eligible_to_borrow": true,
  "block_reasons": []
} }
```

**Respons (kode = buku):**

```json
{ "success": true, "data": {
  "kind": "book",
  "book": { "id": 34, "title": "…", "author": "…", "isbn": "978…",
            "stock": 3, "borrowed_count": 2, "available_stock": 1 },
  "active_loans": [
    { "borrowing_id": 88, "member": { "id": 12, "member_id": "M012",
      "name": "Budi Santoso" }, "due_date": "2026-11-15",
      "is_overdue": true }
  ]
} }
```

**Mengapa `active_loans` penting:** inilah jawaban untuk "buku ini sedang dipegang siapa". Tanpa tabel eksemplar, satu-satunya cara adalah mencari pinjaman terbuka per `book_id`. Tanpa endpoint ini, staf harus membuka halaman Transaksi dan mencari manual.

**Batas jujur:** karena tidak ada eksemplar, `active_loans` bisa berisi lebih dari satu anggota untuk judul yang sama — dan sistem **tidak bisa** mengatakan eksemplar mana milik siapa. Itu konsekuensi model stok yang dipertahankan.

---

## 4. Endpoint yang **TIDAK** Diubah

Daftar ini adalah pagar. Menyentuhnya berisiko merusak mobile atau frontend yang sudah jalan.

| Endpoint | Alasan tidak diubah |
|---|---|
| `POST /api/mobile/borrowings/request` | Mobile bergantung pada `status='pending'` + copy "tunggu konfirmasi petugas". |
| `POST /api/mobile/borrowings/{id}/request-return` | Menghasilkan `waiting_return`; alur mobile. |
| `POST /api/mobile/borrowings/{id}/extend` | Pengajuan perpanjangan mobile. |
| `POST /api/mobile/fines/{id}/pay-xendit` | Satu-satunya jalur gateway yang benar-benar dipakai mobile. |
| `GET /api/mobile/*` | 74 deklarasi Retrofit; bentuk respons dikunci. |
| `GET /api/books`, `/books/{id}`, `/categories` | Publik + dipakai mobile + `web-staff-vite`. |
| `POST /api/staff/login`, `/staff/access` | Autentikasi staf; `stores/auth.ts` bergantung pada bentuk `permissions[]`. |
| `GET /api/confirmations` | `ConfirmationsView` memakai 4 array + `counts` sekaligus. |
| `GET /api/settings/public` | Dipakai `HomeController` mobile. |
| `POST /api/member/login`, `/member/register` | Autentikasi mobile. |

**Endpoint mati yang jangan "diperbaiki" tanpa keputusan:**

| Endpoint | Status |
|---|---|
| `POST /api/members/{id}/pay-fines` | Jalur pembayaran kedua, tidak dipakai frontend. Kandidat konsolidasi, **bukan** penghapusan. |
| `GET /api/fine-payments/{fineTransaction}/invoice` | Me-bind `FineTransaction`, bukan `FinePayment`. Nama menyesatkan, tetapi berfungsi. |
| `GET /api/extensions` + `GET /api/extension-requests/statistics` | Prefix ganda. `extensionService.getStatistics()` memakai yang kedua dan tidak ada rutenya. |

---

## 5. Matriks Permission per Endpoint Baru/Diubah

| Endpoint | Permission | Perubahan hak |
|---|---|---|
| `GET /members?mode=lookup` | `members.view` | tidak ada |
| `POST /members` (email opsional) | `members.create` | tidak ada |
| `POST /members` dengan `status=active` | `members.create` **+** `members.approve` | **BARU**: mencegah staf biasa mengaktifkan anggota sendiri |
| `POST /borrowings` (biasa) | `borrowings.create` | tidak ada |
| `POST /borrowings` (`activate=true`) | `borrowings.create` **+** `borrowings.approve` | **BARU**: menumpang permission yang sudah ada |
| `POST /borrowings` (`due_date` override) | + `borrowings.approve` | **BARU** |
| `POST /borrowings/{id}/return` | `borrowings.return` | tidak ada |
| `POST /extensions/{id}/approve` | `extensions.approve` | tidak ada |
| `GET /fines` (+`summary`) | `fines.view` | tidak ada |
| `GET /members/{id}/overview` | `members.view` | tidak ada |
| `GET /circulation/lookup` | `borrowings.view` | tidak ada |

**Tidak ada permission baru.** Ketiga baris "BARU" adalah **penumpukan** permission yang sudah ada di seeder, sehingga `RolePermissionSeeder` tidak perlu diubah dan 5 role yang ada tetap berperilaku sama.

**Dampak per role:**

| Role | Bisa `activate=true`? | Bisa daftar anggota langsung aktif? |
|---|---|---|
| `admin` | ya (super admin) | ya |
| `kasir` | **ya** (`create` + `approve`) | tidak (`members.create` & `members.approve` tidak dimiliki) |
| `book_manager` | tidak | tidak |
| `member_manager` | tidak (tidak punya `borrowings.create`) | **ya** (`members.create` + `members.approve`) |
| `moderator` | tidak | tidak |

**Catatan penting:** `kasir` saat ini **tidak punya** `members.create`. Artinya kasir tidak bisa mendaftarkan pengunjung baru — padahal kasir adalah orang di meja. Ini keputusan bisnis, bukan bug. Lihat `DECISION-16` di bawah.

---

## 6. Kontrak Konkurensi (wajib untuk semua endpoint mutasi)

Pola yang **harus** dipakai `LoanService`:

```
DB::transaction(function () {
    $book   = Book::whereKey($bookId)->lockForUpdate()->firstOrFail();
    $member = Member::whereKey($memberId)->lockForUpdate()->firstOrFail();

    // hitung ulang SEMUA syarat di dalam lock:
    //   status anggota, denda, kuota, stok, duplikasi judul

    // mutasi
});
```

**Mengapa `lockForUpdate` pada `books`:** `available_stock` adalah accessor yang menghitung `COUNT(borrowings)`. Tanpa lock pada baris `books`, dua transaksi bisa menghitung `available_stock = 1` secara bersamaan. Lock pada `books` memberi serialisasi per judul — granularitas yang tepat, karena konflik hanya terjadi antar-peminjam judul yang sama.

**Retry:** pada `deadlock` / `lock wait timeout`, ulangi maksimal 2 kali, lalu `409 CONCURRENCY_CONFLICT`.

**Idempotensi pengembalian:** kunci baris `borrowing` lalu cek `status` di dalam transaksi. Ini menutup pengembalian ganda tanpa constraint DB baru.

**Idempotensi pembayaran:** butuh kunci unik. Opsi termurah tanpa tabel baru: unique index pada `fine_transactions (fine_case_id, payment_code)` — sudah unik lewat `payment_code`. Yang belum ada adalah jaminan **satu** transaksi `paid` per `fine_case`. Lihat `AUDIT-DATABASE.md` DB-D.

---

## 7. Kontrak Audit Log

Setiap endpoint mutasi di atas menulis satu baris `staff_activity_logs`:

| `action` | `subject_type` | `meta` wajib |
|---|---|---|
| `member.created` | `Member` | `has_login_account`, `status`, `membership_type_id` |
| `member.updated` | `Member` | `changed` (array nama kolom) |
| `member.status_changed` | `Member` | `from`, `to`, `reason` |
| `borrowing.created` | `Borrowing` | `activate`, `book_id`, `member_id`, `due_date` |
| `borrowing.activated` | `Borrowing` | `book_condition`, `due_date` |
| `borrowing.returned` | `Borrowing` | `book_condition`, `fine_amount`, `fine_case_id` |
| `extension.approved` | `ExtensionRequest` | `old_due_date`, `new_due_date`, `days` |
| `fine.paid` | `FineCase` | `amount`, `manual_method`, `outstanding_before`, `outstanding_after` |

**Aturan:** `meta` untuk mutasi uang **wajib** memuat nilai sebelum dan sesudah. Tanpa itu, sengketa pembayaran tidak bisa diselesaikan.

`StaffActivityLog::record()` sudah ada (`app/Models/StaffActivityLog.php:52-69`) dan `staff_activity_logs` sudah punya index `(actor_user_id, created_at)`, `(subject_type, subject_id)`, `action`, `created_at`. **Tidak perlu migration baru** untuk audit log.

---

## 8. Kompatibilitas Mobile — Verifikasi

| Klaim | Bukti |
|---|---|
| Mobile tidak memanggil endpoint staff | `ApiService.kt` (74 anotasi) hanya memakai prefix `member/*`, `mobile/*`, `books`, `categories`, `banners/active`. Nol referensi ke `/borrowings`, `/members`, `/fines` staff. |
| Mobile tidak memakai `available_stock` dari endpoint staff | Mobile memakai `mobile/catalog/*` dan `books/{id}`. Keduanya tidak disentuh. |
| Perubahan `POST /borrowings` tidak terlihat mobile | Mobile tidak punya method untuk endpoint itu. |
| Perubahan `GET /members` tidak terlihat mobile | Mobile tidak memanggilnya. |
| Kolom baru (`received_by_user_id`, `identity_number`, `source`) | Aditif & nullable → tidak mengubah bentuk respons yang sudah ada. |
| `book_condition` wajib di `return` | Hanya endpoint staff. Mobile memakai `request-return` yang berbeda. |

**Satu risiko yang harus diterima:** bila kelak kolom `source` ditambahkan ke `borrowings` dan di-*append* ke serialisasi model, mobile akan menerima field tak dikenal. Retrofit + Gson **mengabaikan** field tak dikenal secara default (tidak ada `FAIL_ON_UNKNOWN_PROPERTIES` di `ApiConfig`), jadi aman. Tetap disarankan menambahkannya hanya di response staff, bukan di model global.

---

## 9. Pertanyaan Bisnis yang Memblokir Implementasi

| ID | Pertanyaan | Endpoint terdampak |
|---|---|---|
| DECISION-01 | Email wajib atau opsional? | `POST /members` |
| DECISION-02 | Simpan nomor identitas? | `POST /members`, `GET /members` |
| DECISION-04 | Staf boleh pinjam langsung `active`? | `POST /borrowings` (`activate`) |
| DECISION-09 | Perpanjangan per tipe atau global? | `POST /extensions/{id}/approve` |
| DECISION-10 | Staf boleh perpanjang langsung? | **belum ada endpoint** — butuh `POST /borrowings/{id}/extend` bila ya |
| DECISION-15 | Catat staf penerima pengembalian? | `POST /borrowings/{id}/return` |
| DECISION-16 | `kasir` boleh mendaftarkan anggota? | `POST /members` (role matrix) |

**DECISION-10 konsekuensinya besar:** bila jawabannya "ya", perlu satu endpoint baru:

```
POST /api/borrowings/{borrowing}/extend
Permission: extensions.approve
Body: { "days": 7, "reason": "…" }
```
yang memperpanjang langsung tanpa `extension_requests` perantara. Bila jawabannya "tidak", endpoint itu tidak dibuat dan anggota tanpa aplikasi tidak bisa memperpanjang.

**DECISION-16:** menambahkan `members.create` ke role `kasir` adalah satu baris di `RolePermissionSeeder`. Tetapi mengubah seeder berarti mengubah data produksi saat dijalankan ulang — perlu keputusan eksplisit, bukan asumsi.
