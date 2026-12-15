# AUDIT BACKEND — PinjamIn Perpus

Status: **READ-ONLY AUDIT.** Tidak ada source code, migration, konfigurasi, atau data yang diubah.

> Catatan: status di atas berlaku untuk tanggal audit. Sebagian temuan sudah
> diperbaiki — lihat [`STATUS-IMPLEMENTASI.md`](./STATUS-IMPLEMENTASI.md).
Basis: `backend-laravel/` (Laravel 12, PHP 8.2+, Sanctum, MySQL).
Rujukan silang: `AUDIT-DATABASE.md`, `BUSINESS-RULES.md`, `SPESIFIKASI-API.md`.

> Semua nomor baris merujuk kondisi repository saat audit. Nilai kredensial/`.env` tidak dibaca dan tidak dilaporkan.

---

## 1. Peta Lapisan Backend

| Lapisan | Lokasi | Catatan |
|---|---|---|
| Entry point | `public/index.php`, `bootstrap/app.php` | Middleware alias didaftarkan di `bootstrap/app.php:15-21` |
| Routing | `routes/api.php` (489 baris), `routes/web.php` | Semua API di `api.php`; `web.php` hanya welcome + halaman status pembayaran |
| Controller (staff) | `app/Http/Controllers/Api/*` | 27 controller |
| Controller (mobile) | `app/Http/Controllers/Api/Mobile/*` | 5 controller |
| Service | `app/Services/**` | **Hanya** Fines, Notifications, OTP, FCM, Identity, StaffAccess, Google |
| Repository | `app/Repositories/*` | Hanya `DeviceTokenRepository`, `NotificationPreferenceRepository` |
| Model | `app/Models/*` | 28 model |
| Middleware | `app/Http/Middleware/*` | `EnsureStaffOrAdmin`, `EnsurePermission`, `EnsureActiveMember` |
| Request validation | `app/Http/Requests/*` | Hanya 6 request (staff & role). Mayoritas validasi inline di controller |
| Response serializer | `app/Traits/ApiResponse.php` | Amplop `success/message/data` + `pagination` |
| Observer | `app/Observers/BorrowingObserver.php` | 1 observer |
| Job/Listener/Event | `app/Jobs`, `app/Listeners`, `app/Events` | Notifikasi asinkron |

### 1.1. Pola arsitektur aktual

**Controller-heavy.** Tidak ada service layer untuk domain sirkulasi. Seluruh aturan bisnis peminjaman, pengembalian, dan perpanjangan berada langsung di controller:

- `Api/BorrowingController.php` (staff, 627 baris)
- `Api/Mobile/BorrowingController.php` (mobile, ~380 baris)
- `Api/ExtensionRequestController.php` (240 baris)

Keduanya **menduplikasi** aturan yang sama (lihat §3.4). Hanya domain denda yang sudah terlapis service (`app/Services/Fines/`).

**Implikasi untuk Hybrid Library Service:** rekomendasi utama adalah mengekstrak `LoanService` (satu sumber aturan), bukan menulis controller staff baru yang menyalin logika. Lihat `ANALISIS-DAN-RANCANGAN-HYBRID-LIBRARY-SERVICE.md` §11.

### 1.2. Middleware & alias

`bootstrap/app.php:15-21`:

```php
'active-member' => EnsureActiveMember::class,
'staff-only'    => EnsureStaffOrAdmin::class,
'permission'    => EnsurePermission::class,
```

`EnsurePermission::handle()` (`app/Http/Middleware/EnsurePermission.php:17-70`) melakukan, berurutan:
1. `$request->user()` harus instance `User` → jika bukan, **401**.
2. `$user->isAdmin()` (`role` ∈ `admin|petugas|staff`) → jika bukan, **403**.
3. `status === 'active'` → jika tidak, **403**.
4. `hasRbacRole()` (`role_id` terisi) → jika tidak, **403**.
5. `must_change_password === true` → **403** + `code: must_change_password`.
6. `isSuperAdmin()` (`roles.is_admin = true`) → **lolos tanpa cek permission**.
7. `hasAnyPermission($permissions)` → jika tidak, **403**.

Artinya otorisasi backend sudah benar-by-default: setiap route staff memakai `permission:<slug>`. Ini modal penting — modul baru **wajib** mengikuti pola yang sama, tidak boleh hanya menyembunyikan tombol di frontend.

### 1.3. Identitas terpusat (penting)

Setelah refactor `2026_09_08_000004_migrate_members_and_staff_to_users.php`:

- `users` = identitas autentikasi tunggal (Sanctum token).
- `members` = profil domain member (`user_id` → `users.id`).
- `guests` = profil pengunjung tanpa keanggotaan.
- `admins` = profil staff/admin.

`User::member()` = `hasOne(Member::class, 'user_id')` (`app/Models/User.php:90-93`).

Namun **`members` masih menyimpan `email`, `password`, `google_id` sendiri** (legacy). Ini duplikasi kredensial yang harus disadari saat merancang pendaftaran member (lihat `BUSINESS-RULES.md` §1 dan `ANALISIS-...` §14).

`MemberController::store()` (`app/Http/Controllers/Api/MemberController.php:104-193`) **membuat `User` + `Member` sekaligus** dan **mewajibkan** `email` + `password`:

```php
'email'    => 'required|email|unique:members,email|unique:users,email',
'password' => 'required|string|min:6',
```

➡️ **Gap kritis:** saat ini tidak mungkin mendaftarkan member tanpa kredensial login. Padahal kebutuhan Hybrid Library Service adalah kebalikannya (member tanpa aplikasi). Lihat `BUSINESS-RULES.md` §1.3.

### 1.4. Respons standar

`ApiResponse` menyediakan `successResponse`, `createdResponse`, `errorResponse`, `notFoundResponse`, `paginatedResponse`. Frontend (`web-staff-vite/src/services/api.ts`) mengandalkan bentuk `{ success, message, data, pagination }`.

---

## 2. Domain Buku & Stok

### 2.1. Representasi stok (FAKTA PALING PENTING)

`app/Models/Book.php`:

```php
// :86-91
public function getBorrowedCountAttribute(): int
{
    return $this->borrowings()
        ->whereIn('status', ['active', 'overdue', 'pending'])
        ->count();
}

// :96-99
public function getAvailableStockAttribute(): int
{
    return max(0, $this->stock - $this->borrowed_count);
}
```

**Kesimpulan yang harus dipegang seluruh rancangan:**

| Konsep | Implementasi aktual |
|---|---|
| Total koleksi | `books.stock` (integer, `default 0`) |
| Sedang dipinjam | **dihitung** dari `COUNT(borrowings WHERE status IN ('pending','active','overdue'))` |
| Stok tersedia | **turunan**: `max(0, stock − borrowed_count)` |

Stok **tidak** dikurangi saat peminjaman dan **tidak** ditambah saat pengembalian. Nilai berubah otomatis karena perubahan `status` baris `borrowings`.

Satu-satunya mutasi `books.stock` di seluruh alur sirkulasi adalah saat buku dikembalikan dengan kondisi `lost`:

```php
// Api/BorrowingController.php:307-310 dan :423-426
if ($bookCondition === 'lost') {
    $borrowing->book->decrement('stock');
}
```

➡️ Ini **konsisten** dengan permintaan "tetap pakai stok, tanpa eksemplar". Rancangan **mempertahankan** model turunan ini. Jangan menambah kolom `available_stock` tersimpan — itu akan menduplikasi kebenaran dan berisiko drift.

**Namun** ada konsekuensi performa: accessor menjalankan 1 query `COUNT` per buku. `BookController::index` memanggil `available_stock` untuk setiap baris (`BookController.php:55-58`) → **N+1**. Perlu eager `withCount` atau subquery agregat (lihat `AUDIT-DATABASE.md` §6).

### 2.2. Scope ketersediaan

```php
// Book.php:137-144
public function scopeAvailable($query)
{
    return $query->whereRaw('stock > (
        SELECT COUNT(*) FROM borrowings
        WHERE borrowings.book_id = books.id
        AND borrowings.status IN ("active", "overdue", "pending")
    )');
}
```

Dipakai `BookController::index` (`:35`). Raw SQL MySQL-specific (`"..."` untuk string literal bergantung `ANSI_QUOTES`; default MySQL menerima, mode ketat bisa menolak).

### 2.3. Validasi stok saat peminjaman

`Api/BorrowingController.php:140-143`:

```php
if ($book->available_stock <= 0) {
    return $this->errorResponse('Stok buku tidak tersedia', 422);
}
```

Ini **read-then-insert** (TOCTOU) tanpa lock dan tanpa transaksi. Lihat §5.

### 2.4. CRUD buku

`BookController::store` (`:69-92`) dan `update` (`:114-136`):
- `stock` → `required|integer|min:0` (store), `sometimes|integer|min:0` (update).
- `update` memakai `$book->update($request->all())` (`:130`) — **mass assignment dari seluruh payload**, bukan `$validated`. Risiko field injection di luar `$fillable` (dibatasi `$fillable`, tetapi tetap pola berbahaya).
- Permission `books.stock.update` **tidak dipakai** oleh route mana pun. Route update buku memakai `books.update` (`routes/api.php:232`).

---

## 3. Domain Peminjaman

### 3.1. Siklus status (aktual)

Enum `borrowings.status` setelah `2026_02_22_000001_update_borrowings_status_enum.php:19`:

```
pending | active | returned | overdue | waiting_return | cancelled
```

Transisi yang benar-benar diimplementasikan:

| Dari | Ke | Aksi | Endpoint | Siapa |
|---|---|---|---|---|
| — | `pending` | buat peminjaman | `POST /borrowings` (`borrowings.create`) | staff |
| — | `pending` | request pinjam | `POST /mobile/borrowings/request` | member |
| `pending` | `active` | konfirmasi serah buku | `POST /borrowings/{id}/confirm` (`borrowings.approve`) | staff |
| `pending` | `cancelled` | tolak | `POST /borrowings/{id}/reject` (`borrowings.reject`) | staff |
| `active`/`overdue` | `waiting_return` | ajukan pengembalian | `POST /mobile/borrowings/{id}/request-return` | member |
| `waiting_return`/`active`/`overdue` | `returned` | konfirmasi kembali | `POST /borrowings/{id}/confirm-return` (`borrowings.return.approve`) | staff |
| `active`/`overdue` | `returned` | proses kembali langsung | `POST /borrowings/{id}/return` (`borrowings.return`) | staff |
| `waiting_return` | `active`/`overdue` | tolak pengembalian | `POST /borrowings/{id}/reject-return` | staff |
| `active` | `overdue` | scheduler/bulk | `POST /borrowings/update-overdue` | staff |

➡️ **Temuan penting:** staff **tidak bisa** membuat peminjaman langsung `active` dalam satu langkah. `store()` selalu membuat `pending`, lalu butuh `confirm()`. Ini berarti "peminjaman melalui staff" saat ini = 2 request. Untuk pelayanan di meja sirkulasi, ini menambah gesekan. Rancangan mengusulkan opsi satu-langkah (lihat `BUSINESS-RULES.md` §3.6, label `REQUIRES BUSINESS DECISION`).

### 3.2. `store()` — aturan validasi aktual

`Api/BorrowingController.php:110-185`. Urutan eksekusi:

1. Validasi: `member_id required|exists:members,id`, `book_id required|exists:books,id`, `notes nullable|string`.
2. `$member->status !== 'active'` → **422** "Anggota tidak aktif".
3. `fineManagement->hasOutstandingFines($member)` → **422** "Anggota memiliki denda yang belum dibayar: Rp …" (dan memanggil `syncMemberOutstandingFines`).
4. Hitung pinjaman aktif: `COUNT(status IN active,pending,overdue)`; jika `>= $member->getMaxBooksAllowed()` → **422**.
5. `$book->available_stock <= 0` → **422** "Stok buku tidak tersedia".
6. Cek duplikat: member yang sama sudah meminjam buku yang sama dengan status terbuka → **422**.
7. `due_date = now()->addDays($member->getBorrowDuration())`.
8. `Borrowing::create([... 'status' => 'pending', 'processed_by' => $request->user()->id])`.
9. Publish notifikasi `BOOK_BORROWED` (idempotency key `borrow-created:{id}`).
10. Return `201`.

**Tidak ada** `DB::transaction`. **Tidak ada** `lockForUpdate`. **Tidak ada** pengecekan ulang saat `confirm()`.

### 3.3. Sumber aturan batas & durasi

`app/Models/Member.php`:

```php
getMaxBooksAllowed(): membershipType->max_books ?? match(type) { Siswa:2, Mahasiswa:3, Dosen:5, Umum:2 }
getBorrowDuration():  membershipType->loan_duration_days ?? match(type) { Siswa:7, Mahasiswa:14, Dosen:30, Umum:7 }
getMaxRenewals():     membershipType->max_renewals ?? match(type) { Mahasiswa:2, Dosen:3, default:1 }
getRenewalDuration(): membershipType->renewal_duration_days ?? match(type) { Dosen:14, default:7 }
getFinePerDay():      membershipType->fine_per_day ?? 1000
```

**Inkonsistensi yang ditemukan:**

| Setting key (ada di `SettingSeeder`) | Dipakai kode? |
|---|---|
| `borrow_duration_siswa/mahasiswa/dosen/umum` | ❌ Tidak. Kode memakai `membershipType` atau `match()` hardcoded. |
| `max_books_siswa/mahasiswa/dosen/umum` | ❌ Tidak. Idem. |
| `max_extensions` | ✅ Ya (`ExtensionRequestController:72`) — tetapi **global**, bukan per tipe |
| `extension_duration` | ❌ Tidak dipakai (`store()` default `requested_days = 7`) |
| `fine_per_day` | ✅ Ya (`Borrowing::calculateFine`, `FineCalculatorService`) |
| `fine_grace_days`, `max_fine_per_book`, `fine_damaged`, `fine_lost`, `fine_damage_mode`, `fine_damage_percentage`, `fine_lost_mode` | ✅ Ya |

➡️ `Member::getMaxRenewals()`, `getRenewalDuration()`, `getFinePerDay()` **tidak dipanggil** di alur mana pun. Ada dua sumber kebenaran aturan yang saling bertentangan (`membership_types` vs `settings`). Rancangan harus memilih **satu** sumber (rekomendasi: `membership_types` sebagai sumber utama, `settings` hanya untuk parameter global seperti denda keterlambatan). Lihat `BUSINESS-RULES.md` §7.

### 3.4. Duplikasi logika staff vs mobile

`Api/Mobile/BorrowingController::requestBorrow()` (`:131-190`) menyalin **hampir identik** urutan validasi §3.2:

- status aktif, denda, batas pinjaman, `available_stock <= 0`, duplikat buku, `due_date`, `status => 'pending'`.

Perbedaan hanya: `processed_by` tidak diisi (NULL) dan pesan lebih personal.

➡️ **Risiko:** setiap perubahan aturan harus diedit di dua tempat. Ini akar masalah konsistensi mobile↔staff. Rekomendasi: satu `LoanService::createRequest()`.

### 3.5. `confirm()` — celah validasi

`Api/BorrowingController.php:211-242`:

```php
if ($borrowing->status !== 'pending') return error 422;
$borrowing->update(['status' => 'active', 'book_condition_borrow' => ..., 'processed_by' => ...]);
```

- **Tidak** mengecek ulang stok.
- **Tidak** mengecek ulang batas pinjaman.
- **Tidak** mengecek ulang denda.
- Tidak dalam transaksi.

➡️ Skenario gagal: 1 stok, dua request `pending` masuk saat stok masih 1 (race), keduanya dikonfirmasi → `available_stock` menjadi `max(0, 1-2) = 0` sementara 2 buku tercatat dipinjam. Kerusakan data tersembunyi oleh `max(0, …)`.

### 3.6. `returnBook()` — pengembalian

`Api/BorrowingController.php:283-334`:

1. Guard status ∈ `active|overdue`.
2. Validasi `book_condition ∈ good|fair|poor|damaged|lost`.
3. `update(['status'=>'returned','return_date'=>now(),'book_condition'=>…,'fine'=>0,'processed_by'=>…])`.
4. `fineManagement->generateFromReturn($borrowing->fresh(), $bookCondition, userId)`.
5. Jika `lost` → `decrement('stock')`.
6. Publish `BOOK_RETURNED`.
7. Return `{ borrowing, fine, fine_breakdown, fine_case, member_total_fines }`.

**Catatan:**
- Langkah 3 **di luar** transaksi; langkah 4 punya transaksinya sendiri. Jika langkah 4 gagal, buku sudah `returned` tetapi denda tidak tercatat.
- **Pengembalian sebagian tidak didukung** — karena 1 baris `borrowings` = 1 buku, tidak ada kolom kuantitas. Ini bukan kekurangan; ini konsekuensi model. Lihat `BUSINESS-RULES.md` §4.
- `returnBook` dan `confirmReturn` adalah dua salinan logika yang sama (duplikasi).

### 3.7. `scanReturn()` — ambigu

`Api/BorrowingController.php:553-585` mencari **satu** borrowing aktif berdasarkan `book_id` saja:

```php
$borrowing = Borrowing::where('book_id', $bookId)
    ->whereIn('status', ['active', 'overdue'])
    ->first();
```

Jika satu judul punya 3 salinan dipinjam oleh 3 member berbeda, scan QR buku tidak bisa menentukan member mana. **Cacat desain** yang tidak bisa diperbaiki tanpa identitas salinan (yang sengaja tidak dipakai). Mitigasi: scan harus **selalu** disertai pemilihan member, atau QR dipakai hanya untuk memilih buku setelah member dipilih. Lihat `BUSINESS-RULES.md` §5.4.

### 3.8. `updateOverdueStatus()`

`Api/BorrowingController.php:590-626`: bulk `UPDATE borrowings SET status='overdue' WHERE status='active' AND due_date < now()`. Lalu mengirim notifikasi hanya untuk `due_date = yesterday`.

- Tidak dipanggil scheduler secara otomatis di `routes/console.php` (perlu verifikasi terpisah; lihat `console.php`).
- Status `overdue` **tersimpan**, bukan diturunkan. Padahal accessor `is_overdue` menurunkan dari tanggal. Dua sumber kebenaran → query yang memfilter `status='overdue'` bisa melewatkan pinjaman yang telat tapi belum di-bulk-update.

➡️ Rekomendasi: satu definisi "terlambat" (`due_date < today AND status IN (active,overdue)`), dipakai konsisten di semua query. Lihat `BUSINESS-RULES.md` §5.1.

---

## 4. Domain Perpanjangan

`app/Http/Controllers/Api/ExtensionRequestController.php`.

### 4.1. `store()` — pengajuan (member)

`:49-116`:
- Validasi `borrowing_id required|exists`, `reason required|max:500`, `requested_days sometimes|integer|min:1|max:14`.
- Guard: status harus `active` (bukan `overdue`).
- Guard: `is_overdue` → tolak.
- Batas: `Setting::get('max_extensions', 2)` dibanding `COUNT(extension_requests WHERE status='approved')`.
- Guard: tidak boleh ada request `pending` lain.
- `new_due_date = due_date + requested_days`.

**Cacat keamanan (IDOR):**

```php
// :65-69
if ($request->user() instanceof \App\Models\Member) {
    if ($borrowing->member_id !== $request->user()->id) {
        return $this->errorResponse('Anda tidak memiliki akses ke peminjaman ini', 403);
    }
}
```

Setelah refactor identitas terpusat, `$request->user()` adalah `User`, **bukan** `Member`. Kondisi `instanceof Member` **tidak pernah true** → pengecekan kepemilikan **tidak pernah berjalan**. Endpoint ini berada di grup staff (`routes/api.php:309-316`) dan tidak punya route `POST /extensions`, sehingga saat ini tidak terekspos ke mobile; namun logika mati ini adalah bom waktu bila route ditambahkan.

**Catatan:** mobile memakai `Api/Mobile/BorrowingController::requestExtension()` (`:198-262`) yang **melakukan** cek kepemilikan dengan benar. Jadi ada dua implementasi perpanjangan.

### 4.2. `approve()`

`:135-174`:
- Guard `status === 'pending'`.
- Opsional override `new_due_date` (`date|after:today`).
- Update request → `approved`, `processed_by`, `processed_date`.
- **Update `borrowing.due_date`**.
- Notifikasi.

**Cacat:**
- **Tidak** memverifikasi bahwa borrowing masih `active`. Bisa menyetujui perpanjangan untuk pinjaman yang sudah `returned`.
- **Tidak** dalam `DB::transaction` (update request + update borrowing bisa parsial).
- **Tidak** mengecek denda belum dibayar.
- `max_extensions` dihitung saat `store()`, bukan saat `approve()` → dua request bisa lolos jika dibuat sebelum ada yang di-approve (sebagian dimitigasi guard `pending`).

### 4.3. Tidak ada perpanjangan langsung oleh staff

Tidak ada endpoint "staff memperpanjang". Staff hanya bisa **menyetujui** pengajuan member. Untuk Hybrid Library Service, staff harus bisa memperpanjang atas permintaan lisan di meja. Rancangan mengusulkan `POST /borrowings/{id}/renew` (staff) yang memakai aturan yang sama. Lihat `SPESIFIKASI-API.md` §5.

---

## 5. Konsistensi Data & Konkurensi (temuan utama)

Hasil pemindaian seluruh `app/`:

| Mekanisme | Jumlah | Lokasi |
|---|---|---|
| `DB::transaction` | 21 | Fines, Member, MembershipApplication, Auth, dll. |
| `lockForUpdate` / `sharedLock` | **0** | — |
| `DB::beginTransaction` manual | 0 | — |
| Transaksi di `BorrowingController` | **0** | — |

**Tidak ada satu pun row lock di seluruh aplikasi.**

### 5.1. Race condition stok (CRITICAL)

Dua request `POST /borrowings` bersamaan untuk buku dengan `available_stock = 1`:

```
T1: SELECT ... available_stock = 1  → lolos
T2: SELECT ... available_stock = 1  → lolos
T1: INSERT borrowings (pending)
T2: INSERT borrowings (pending)
```

Hasil: 2 pinjaman untuk 1 salinan. `available_stock` menjadi `max(0, 1-2) = 0` → **oversell tersembunyi**, tidak ada error, tidak ada jejak.

### 5.2. Race condition pembayaran denda

`FineManagementService::applyManualPayment()` (`:107-145`) memakai `DB::transaction` tetapi **tanpa lock**:

```php
$payAmount = min($amount, $fineCase->outstanding_amount);
```

Dua pembayaran bersamaan membaca `outstanding_amount` yang sama → dua `FineTransaction` `paid` tercatat. Karena `recalculateAmounts()` menjumlahkan transaksi, `outstanding` bisa menjadi negatif atau status `paid` ganda. Tidak ada unique constraint idempotensi.

### 5.3. Race condition nomor anggota

`Member::generateMemberId()` (`:247-262`):

```php
$lastMember = self::whereNotNull('member_id')
    ->orderByRaw("CAST(SUBSTRING(member_id, 2) AS UNSIGNED) DESC")->first();
return 'M' . str_pad($lastNumber + 1, 3, '0', STR_PAD_LEFT);
```

MAX+1 tanpa lock. `members.member_id` **unique**, jadi dua pendaftaran bersamaan → satu gagal dengan `QueryException` (500), bukan pesan ramah. Tidak ada retry.

### 5.4. Race condition pengembalian ganda

`returnBook()` guard membaca `$borrowing->status` lalu update. Dua request bersamaan keduanya melihat `active` → keduanya membuat `FineCase` untuk pengembalian yang sama. `fine_cases` tidak punya unique constraint pada `borrowing_id`.

### 5.5. Rekomendasi konsistensi (ringkas)

1. Bungkus setiap mutasi sirkulasi dalam `DB::transaction`.
2. `SELECT ... FOR UPDATE` pada baris `books` sebelum cek stok (serialize reservasi per judul).
3. `SELECT ... FOR UPDATE` pada `fine_cases` sebelum mencatat pembayaran.
4. Idempotency key pada operasi tulis (`Idempotency-Key` header + tabel kecil atau unique index).
5. Unique index parsial: satu `fine_cases` per `borrowing_id` untuk origin `automatic`; satu `extension_requests` `pending` per `borrowing_id`.
6. Guard transisi status dengan `UPDATE ... WHERE id=? AND status IN (...)` dan periksa `affectedRows`.

Detail: `ANALISIS-DAN-RANCANGAN-HYBRID-LIBRARY-SERVICE.md` §28 dan `AUDIT-DATABASE.md` §8.

---

## 6. Domain Denda & Pembayaran

Sudah relatif matang dan **dapat dipakai ulang** untuk Web Staff.

### 6.1. Struktur

| Tabel | Peran |
|---|---|
| `fine_cases` | "Tagihan" (satu kasus denda). `origin` = `automatic`/`manual`, `status`, `subtotal_amount`, `paid_amount`, `outstanding_amount` |
| `fine_charges` | Rincian komponen denda (late/damage/lost/additional) |
| `fine_transactions` | Pembayaran (manual & gateway). `method`, `status`, `requested_amount`, `paid_amount`, `processed_by_user_id` |
| `fine_payments` | **Legacy / DEAD** (migration `2026_02_28`). Model ada tetapi **tidak pernah ditulis** oleh controller/service mana pun (tidak ada `FinePayment::create`). Jangan dihapus pada tahap ini; tandai konsolidasi Phase 5 |

### 6.2. Perhitungan (`FineCalculatorService`)

`buildLateCharge()` (`:32-74`):

```
lateDays   = due_date → reference_date (return_date atau today), hari penuh
chargedDays = max(0, lateDays − fine_grace_days)
amount      = chargedDays × fine_per_day
amount      = min(amount, max_fine_per_book)   // jika diisi
```

- `fine_per_day` default **1000**.
- `fine_grace_days` default **0**.
- `max_fine_per_book` default **50000** (dari seeder).
- Denda keterlambatan **tidak** memakai `membership_types.fine_per_day` → inkonsisten dengan `Member::getFinePerDay()`.

`buildDamageCharge()`: mode `fixed` (`fine_damaged`, default 50000) atau `percentage` (`fine_damage_percentage`, default 50% dari `books.replacement_price`).

`buildLostCharge()`: mode `replacement_cost` (default, pakai `books.replacement_price`, fallback `fine_lost` 100000) atau `custom` (`fine_lost`).

### 6.3. Pembayaran staff (sudah ada)

`POST /fines/{fineCase}/pay-manual` → `FineController::payManual()` (`:121-145`):

```php
'amount' => 'required|integer|min:1',
'manual_method' => 'required|string|max:60',
'notes' => 'nullable|string|max:255',
```

`applyManualPayment()`:
- `payAmount = min(amount, outstanding)` → **pembayaran sebagian didukung** (kelebihan dipotong diam-diam, bukan error).
- Membuat `fine_transactions` `method=manual`, `status=paid`, `processed_by_user_id`, `paid_at`.
- `recalculateAmounts()` + `syncMemberOutstandingFines()`.
- Notifikasi.

➡️ **Ini sudah memenuhi kebutuhan "pembayaran denda melalui staff"** pada level backend. Yang kurang adalah **UI khusus** dan **audit trail** (lihat §8).

### 6.4. Jalur pembayaran ganda (duplikasi)

Ada **dua** jalur pembayaran manual:

1. `POST /fines/{fineCase}/pay-manual` → per `fine_case`, permission `fines.pay`.
2. `POST /members/{member}/pay-fines` → `MemberController::payFines()` (`:473-531`), permission `members.fines.pay`, mendistribusikan ke beberapa `fine_case` berurutan.

Frontend hanya memakai jalur (1) (`web-staff-vite/src/services/fineService.ts`). Jalur (2) memakai `Notification::createForMember` sendiri dan memvalidasi `amount > member->fines`.

➡️ Rancangan: pertahankan **satu** jalur (alokasi multi-tagihan menjadi mode di service), bukan dua endpoint berbeda.

### 6.5. Efek samping otomatis: blokir member

`FineManagementService::syncMemberOutstandingFines()` (`:147-168`):

```php
if ($outstanding > 0) {
    if ($member->status === 'active') {
        $member->status = 'blocked';
        $member->is_blocked_by_fine = true;
    }
} elseif ($member->is_blocked_by_fine) {
    $member->status = 'active';
    $member->is_blocked_by_fine = false;
}
```

➡️ **Aturan bisnis besar yang sudah ada:** member dengan denda belum lunas otomatis berstatus `blocked`. Karena `store()` mensyaratkan `status === 'active'` dan `EnsureActiveMember` memblokir fitur mobile, efeknya:
- Tidak bisa meminjam.
- Tidak bisa akses fitur mobile (kecuali daftar denda & riwayat).
- **Masih bisa mengembalikan** buku? Ya — `returnBook` hanya butuh status borrowing `active|overdue`, bukan status member. Ini benar dan sesuai kebutuhan "pengembalian tidak boleh terhalang denda".

Rancangan mempertahankan aturan ini tetapi **memisahkan** `status` keanggotaan dari `is_blocked_by_fine` agar pemblokiran denda tidak menyamar sebagai penonaktifan keanggotaan (lihat `BUSINESS-RULES.md` §1.4).

### 6.6. Gateway

Xendit: `POST /fines/{id}/pay-xendit` (staff) dan `POST /mobile/fines/{id}/pay-xendit` (member). Webhook `POST /payments/xendit/webhook` → `PaymentWebhookController::xendit()`.

`syncPendingGatewayTransactions()` melakukan polling status saat index/show denda dibuka — pola sinkronisasi "best effort", bukan idempoten kuat.

---

## 7. Autentikasi

### 7.1. Jalur login

| Endpoint | Controller | Untuk |
|---|---|---|
| `POST /auth/login` | `AuthController::login` | umum |
| `POST /staff/login` | `AuthController::login` (alias) | staff web |
| `POST /member/login` | `AuthController::login` (alias) | mobile |
| `POST /auth/google`, `/member/google` | `googleAuth` | mobile |
| `POST /auth/register`, `/member/register` | `register` | pendaftaran mandiri |
| OTP: `verify-email`, `forgot-password`, `verify-reset-otp`, `reset-password` | `AuthController` | verifikasi & reset |

Sanctum personal access token. Rate limit: `throttle:auth-login`, `throttle:auth-otp`, `throttle:auth-register`.

### 7.2. Otorisasi staff

Sudah kuat (§1.2). Frontend memakai `GET /staff/access` → `StaffAccessController::show()` → daftar permission + role + `is_super_admin` + `must_change_password`.

### 7.3. Otorisasi member

`EnsureActiveMember` (`:16-80`):
- Resolusi `User` → `Member` via `user_id`.
- Jika `is_blocked_by_fine` → **403**, kecuali path `api/mobile/fines*` dan `api/mobile/borrowings/history`.
- `canUseMemberFeatures()` = role `member` + `status active` + `member_id` terisi + `type` terisi.

---

## 8. Audit Trail

### 8.1. Yang ada

`staff_activity_logs` + `StaffActivityLog::record()` (`:52-69`): `actor_user_id`, `action`, `subject_type/subject_id` (morph), `description`, `meta` (JSON), `ip_address`, `user_agent`. Hanya **append** (`UPDATED_AT = null`).

Controller read-only: `GET /activity-logs`, `GET /activity-logs/{log}`, `GET /staff/{user}/activities`.

### 8.2. Yang belum ada (gap)

`StaffActivityLog::record()` hanya dipanggil di:
- `RoleController` (3 titik)
- `StaffAccessService` (5 titik)

➡️ **Tidak ada** pencatatan untuk: peminjaman, pengembalian, perpanjangan, pembayaran denda, pembuatan/ubah member, perubahan stok, koreksi transaksi.

`borrowings.processed_by` mencatat staff terakhir yang memproses, tetapi:
- **Ditimpa** setiap aksi (tidak ada riwayat siapa melakukan apa).
- NULL untuk transaksi yang dibuat mobile.
- Tidak membedakan "dibuat oleh" vs "dikonfirmasi oleh" vs "dikembalikan oleh".

**Tidak ada kolom sumber transaksi** (`source`/`channel`) di `borrowings`, `extension_requests`, maupun `fine_transactions`.

### 8.3. Rekomendasi

1. Tabel `transaction_audit_logs` (append-only) dengan `actor_type` (`staff|member|system`), `actor_id`, `channel` (`web_staff|mobile|system`), `action`, `subject_type/subject_id`, `before`/`after` (JSON), `ip`, `user_agent`, `created_at`.
2. Kolom `source` pada `borrowings` dan `extension_requests` (dan `fine_transactions` bila belum).
3. Larangan `DELETE` di level aplikasi + tidak ada route hapus. Koreksi lewat **pembatalan** (status `cancelled` + alasan + log), bukan penghapusan.
4. Index `(subject_type, subject_id)`, `(actor_type, actor_id)`, `(created_at)`.

Detail: `ANALISIS-...` §27.

---

## 9. Dashboard

`DashboardController::index()` (`:24-90`) mengembalikan:
- `statistics`: `total_books`, `total_members` (hanya `active`), `total_borrowings`, `active_borrowings`.
- `period_statistics`: `new_borrowings`, `returned_books`, `new_members`, `total_fines_collected`.
- `borrowings_by_status`, `pending_items`, `today_activity`, `date_range`.

**Ketidakakuratan:**
- `total_fines_collected` menjumlah `borrowings.fine` (kolom legacy) — bukan `fine_transactions.paid_amount`. Berbeda dengan `finesSummary()` (`:212-233`) yang benar memakai `fine_transactions`. Dua angka denda yang tidak akan cocok.
- `total_members` hanya `status=active`, sehingga member yang diblokir karena denda **hilang dari hitungan** (padahal masih member).
- Tidak ada metrik "buku tersedia", "terlambat", "denda belum dibayar" di `index()` (sebagian ada di endpoint terpisah).

Endpoint pendukung: `borrowingChart`, `popularBooks`, `activeMembers`, `categoryDistribution`, `memberTypeDistribution`, `upcomingDue`, `finesSummary`.

➡️ Untuk dashboard operasional (kebutuhan §6.1 prompt), endpoint yang ada **cukup** sebagai basis, tetapi perlu: satu endpoint ringkas operasional (`GET /dashboard/operational`) yang mengembalikan angka harian + antrean tindakan, agar tidak perlu 6 request dari frontend.

---

## 10. Laporan

`ReportController`: `borrowings`, `members`, `books`, `fines`, `overdue` (semua `permission:reports.view`, yang `is_admin_only = true`).

Semua mengembalikan data untuk ekspor. Permission `reports.export` ada di seeder tetapi **tidak dipakai** route mana pun.

---

## 11. Notifikasi

Arsitektur terpisah: `NotificationEventPublisher` → `NotificationTriggered` event → `QueueNotificationDispatch` listener → `DispatchNotificationJob` → `NotificationOrchestratorService` (+ rate limiter, content builder, FCM, device tokens, preferences).

Event type: `BOOK_BORROWED`, `BORROWING_APPROVED`, `BORROWING_REJECTED`, `BOOK_RETURNED`, `BOOK_OVERDUE`, dll (`app/Enums/NotificationEventType.php`).

Idempotency key dipakai per publish (mis. `borrow-created:{id}`) — praktik baik yang bisa ditiru untuk audit.

---

## 12. Ringkasan Temuan Backend

| ID | Temuan | Tingkat | Dampak |
|---|---|---|---|
| BE-01 | `BorrowingController` tanpa `DB::transaction` & tanpa lock | **Critical** | Oversell, double return, data korup |
| BE-02 | Cek stok read-then-insert (TOCTOU) | **Critical** | Stok negatif tersembunyi oleh `max(0,…)` |
| BE-03 | Tidak ada row lock di seluruh aplikasi | **Critical** | Semua transaksi rawan konkurensi |
| BE-04 | Aturan sirkulasi terduplikasi staff vs mobile | **High** | Divergensi aturan, bug ganda |
| BE-05 | `ExtensionRequestController::store` cek kepemilikan mati (`instanceof Member`) | **High** | IDOR laten |
| BE-06 | `approve()` perpanjangan tidak cek status borrowing | **High** | Perpanjangan pinjaman yang sudah kembali |
| BE-07 | Staff tidak bisa perpanjang langsung | Medium | Gesekan operasional |
| BE-08 | Staff borrow butuh 2 langkah (create+confirm) | Medium | Gesekan operasional |
| BE-09 | `scanReturn` ambigu tanpa member | Medium | Salah pengembalian |
| BE-10 | Dua sumber aturan (membership_types vs settings) | Medium | Perilaku tak terduga |
| BE-11 | `MemberController::store` wajib email+password | **High** | Tidak bisa daftar member tanpa akun |
| BE-12 | `generateMemberId` MAX+1 tanpa lock/retry | Medium | 500 saat pendaftaran bersamaan |
| BE-13 | Audit trail transaksi tidak ada | **High** | Tidak bisa menelusuri siapa melakukan apa |
| BE-14 | Tidak ada kolom sumber transaksi | **High** | Tidak bisa membedakan mobile vs staff |
| BE-15 | `total_fines_collected` pakai kolom legacy | Low | Angka dashboard salah |
| BE-16 | `max_extensions` global, abaikan tipe | Medium | Aturan perpanjangan tidak fleksibel |
| BE-17 | `available_stock` N+1 | Medium | Performa list buku |
| BE-18 | `BookController::update` pakai `$request->all()` | Low | Pola tidak aman |
| BE-19 | `reports.export`, `books.stock.update` tidak dipakai | Low | Permission mati |
| BE-20 | Dua endpoint pembayaran denda manual | Medium | Duplikasi & inkonsistensi |
| BE-21 | `BorrowingController::show()` eager-load relasi `returnedTo` yang **tidak ada** di model `Borrowing` | **High** | `RelationNotFoundException` → **HTTP 500** pada endpoint detail peminjaman |
| BE-22 | `Member::getHasOverdueAttribute()` memakai `orWhere` tanpa grup di query `borrowings()` | Medium | Klause OR "bocor" ke query luar → hasil salah saat accessor dipakai di dalam scope/filter |
| BE-23 | `confirm()` menulis `book_condition_borrow` yang **bukan kolom & bukan fillable** → dibuang diam-diam | **High** | Kondisi buku saat diserahkan tidak pernah tercatat; sengketa kerusakan tanpa baseline |
| BE-24 | Mobile mendeklarasikan `mobile/fines/{id}/pay-midtrans` yang tidak ada di `routes/api.php` | Low | 404 bila dipakai |
| BE-25 | **Ketidakcocokan model auth mobile**: `$request->user()` bertipe `User`, bukan `Member`; controller mobile memanggil `borrowings()`, `getMaxBooksAllowed()`, `fines` yang hanya ada di `Member` | **Critical** | Fatal error (`BadMethodCallException`) pada hampir semua endpoint mobile peminjaman/denda — jalur utama aplikasi anggota |
| BE-26 | `MemberController::resetPassword()` menulis `members.password`, padahal login memverifikasi `users.password` | **High** | Reset password oleh staf **tidak berefek** — anggota tetap tidak bisa login dengan password baru |
| BE-27 | Drift key `settings`: kode membaca `extension_days`/`opening_hours`/`damage_fine`, seeder menulis `extension_duration`/`library_open_hours` (dan tidak menulis `damage_fine`) | Medium | Nilai hasil seeding tidak terbaca; jam buka kosong di mobile; durasi perpanjangan memakai fallback hardcode |

### 12.1. Detail BE-21 — relasi hantu `returnedTo`

`app/Http/Controllers/Api/BorrowingController.php:190-199`:

```php
$borrowing->load([
    'member:id,member_id,name,email,phone,type',
    'book:id,title,author,cover,isbn,category_id',
    'book.category:id,name',
    'processedBy:id,name',
    'returnedTo:id,name',   // <-- relasi TIDAK ADA di App\Models\Borrowing
    'extensionRequests',
]);
```

Relasi yang benar-benar didefinisikan di `app/Models/Borrowing.php` hanya: `member()`, `book()`, `processedBy()`, `extensionRequests()`, `fineCases()`. Tidak ada `returnedTo()`.

**Dampak:** setiap `GET /api/borrowings/{id}` (dan `GET /api/mobile/borrowings/{id}` bila memakai controller yang sama) akan gagal saat `load()` mencoba me-resolve relasi. Laravel melempar `Illuminate\Database\Eloquent\RelationNotFoundException` → 500.

**Catatan penting untuk desain:** `borrowings` memang **tidak punya** kolom `returned_to`/`received_by`. Jadi bukan hanya relasinya yang hilang — **datanya juga tidak pernah ada**. Siapa staf yang menerima pengembalian **tidak tercatat** (lihat BE-13). Ini salah satu bukti kuat bahwa audit trail sirkulasi memang tidak ada.

**Rekomendasi (Proposed):** tambahkan kolom `received_by_user_id` (nullable, FK → `users.id`, `nullOnDelete`) + relasi `receivedBy()`, lalu perbaiki `show()`. Alternatif tanpa skema: hapus entri `returnedTo` dari `load()` (perbaikan minimal). Keputusan pencatatan serah-terima fisik = **REQUIRES BUSINESS DECISION**.

### 12.2. Detail BE-22 — `orWhere` tanpa grup

`app/Models/Member.php:191-200`:

```php
return $this->borrowings()
    ->where('status', 'overdue')
    ->orWhere(function ($query) {
        $query->where('status', 'active')
              ->where('due_date', '<', now()->toDateString());
    })
    ->exists();
```

`$this->borrowings()` sudah menambahkan constraint `borrowings.member_id = ?`. SQL yang dihasilkan:

```sql
... WHERE borrowings.member_id = ? AND status = 'overdue'
    OR  (status = 'active' AND due_date < ?)
```

Karena `AND` mengikat lebih kuat daripada `OR`, kondisi kedua **tidak** dibatasi `member_id`. Selama query ini diakhiri `->exists()` hasilnya masih "benar secara kebetulan" (hanya salah jika member lain punya pinjaman overdue → member tanpa overdue bisa ikut `true`). Jika accessor dipakai sebagai subquery/filter (mis. `whereHas`, atau ditambahkan ke query builder lebih lanjut), OR bocor makin luas.

**Rekomendasi:** bungkus kondisi awal dalam grup:

```php
return $this->borrowings()
    ->where(function ($q) {
        $q->where('status', 'overdue')
          ->orWhere(fn ($qq) => $qq->where('status', 'active')
                                    ->where('due_date', '<', now()->toDateString()));
    })
    ->exists();
```

### 12.3. Detail BE-23 — kondisi buku saat pinjam hilang tanpa jejak

`app/Http/Controllers/Api/BorrowingController.php:217-225`:

```php
$request->validate([
    'book_condition' => 'sometimes|in:good,fair,poor',
]);

$borrowing->update([
    'status' => 'active',
    'book_condition_borrow' => $request->get('book_condition', 'good'),  // <-- bukan kolom, bukan fillable
    'processed_by' => $request->user()->id,
]);
```

`book_condition_borrow` **bukan** kolom di tabel `borrowings` (lihat `2024_01_02_000004_create_borrowings_table` dan `2026_02_23_000004_update_book_condition_enum`) dan **tidak ada** di `Borrowing::$fillable` (`app/Models/Borrowing.php:26-37`). Karena mass-assignment guard aktif, atribut ini **dibuang diam-diam** — tidak error, tidak tersimpan.

**Dampak:** kondisi fisik buku **saat diserahkan** tidak pernah tercatat. Kolom `book_condition` yang ada hanya diisi saat **pengembalian** (`returnBook()` :299). Akibatnya:

- Tidak bisa membuktikan buku sudah rusak sebelum dipinjam atau rusak selama dipinjam.
- Sengketa denda kerusakan tidak punya baseline.
- Untuk alur staff-assisted (buku diserahkan di meja), ini kehilangan bukti paling penting.

**Catatan desain:** ini juga bukti bahwa tidak ada kolom `condition_out` / `condition_in`. Usulan (Proposed): tambahkan `condition_out` (nullable enum) + `condition_in`, atau lebih ringkas: satu kolom `book_condition` untuk kondisi kembali (sudah ada) + `condition_on_loan`. Keputusan apakah perpustakaan butuh pencatatan kondisi dua arah = **REQUIRES BUSINESS DECISION**.

### 12.4. Detail BE-24 — endpoint mobile menunjuk rute yang tidak ada

`mobileandroid/.../ApiService.kt:565` mendeklarasikan:

```kotlin
@POST("mobile/fines/{id}/pay-midtrans")
```

Tidak ada rute `mobile/fines/{id}/pay-midtrans` di `routes/api.php` (yang ada hanya `POST mobile/fines/{fineCase}/pay-xendit`, baris 439). Endpoint ini akan 404. Saat ini tidak terpanggil karena `BorrowingViewModel` hanya memakai `createFineXenditPayment`, tetapi deklarasinya adalah jebakan untuk pengembangan berikutnya.

Temuan serupa: `mobile/ratings/{book}` dan `mobile/catalog/books/{id}/comments` ditandai di source sebagai *"ANTICIPATED endpoints — server not yet implemented"*. Bukan bug aktif, tetapi harus dicatat agar tidak dianggap fitur yang sudah jalan.

**Konsekuensi untuk desain Hybrid Library:** mobile hanya memakai `mobile/*` prefix. Semua endpoint staff (`/borrowings/*`, `/members/*`, `/fines/*`) **tidak** dipanggil mobile. Jadi menambah endpoint staff **aman** untuk kompatibilitas mobile selama tidak mengubah bentuk respons endpoint `mobile/*` atau endpoint publik (`/books`, `/categories`).

### 12.5. Detail BE-25 — ketidakcocokan model auth mobile (CRITICAL)

Ini temuan **paling berat** dari audit backend karena menyentuh jalur utama aplikasi anggota (mobile), bukan hanya sisi staf.

**Mekanisme:** guard `auth:sanctum` mengembalikan model `App\Models\User` (karena token diterbitkan untuk `User`, lihat `MemberAuthController::login` yang memverifikasi `users.password` lalu membuat token pada `User`). Di `EnsureActiveMember`:

- **Jalur bypass tester** (`EnsureActiveMember.php:45-47`) melakukan rebind eksplisit:
  ```php
  $request->setUserResolver(function () use ($member) { return $member; });
  ```
  sehingga di jalur **ini saja** `$request->user()` menjadi `Member`.
- **Jalur normal** (`:50-56`) hanya melakukan lookup `$member = $authUser->member ?: Member::where(...)` untuk pengecekan blokir, lalu memanggil `$next($request)` **tanpa** me-rebind user resolver. Akibatnya `$request->user()` tetap `User`.

**Bukti pemakaian yang salah** (semua memanggil method milik `Member`, bukan `User`):

| File | Baris | Panggilan | Ada di `User`? |
|---|---|---|---|
| `Api/Mobile/BorrowingController.php` | 30, 67, 90, 151, 353, 356, 359, 362, 368 | `$request->user()->borrowings()` | ❌ tidak ada |
| `Api/Mobile/BorrowingController.php` | 155-156, 381-382 | `->getMaxBooksAllowed()` | ❌ tidak ada |
| `Api/Mobile/BorrowingController.php` | 175 | `->getBorrowDuration()` | ❌ tidak ada |
| `Api/Mobile/FineController.php` | 25, 47, 69 | `$request->user()` dibandingkan/dipakai sebagai `Member` (`member_id !== $request->user()->id`) | ⚠️ ID `User` ≠ ID `Member` |

`app/Models/User.php` hanya mendefinisikan `member()` dan `membershipApplications()` (baris 90, 114). Tidak ada `borrowings()`, `fines`, `getMaxBooksAllowed()`, `getBorrowDuration()`.

**Dampak:** pada jalur auth normal, endpoint `GET mobile/borrowings`, `POST mobile/borrowings` (pengajuan), `GET mobile/borrowings/history`, `GET mobile/borrowings/stats`, dan endpoint denda akan melempar `BadMethodCallException` → **HTTP 500**. Aplikasi anggota praktis tidak bisa memakai fitur inti.

**Catatan penting:** ini berarti klaim di ringkasan awal ("mobile request-only, aman") hanya benar soal **tidak adanya penulisan sirkulasi oleh mobile**, bukan soal **kesehatan fungsional** mobile. Untuk desain Hybrid Library, ini justru memperkuat argumen: **staf tidak boleh bergantung pada mobile sebagai kanal cadangan** sampai bug auth ini diperbaiki.

**Rekomendasi (Proposed, di luar scope implementasi dokumen ini):** pindahkan rebind resolver ke jalur normal (bukan hanya bypass tester) sehingga `$request->user()` konsisten mengembalikan `Member` pada route `mobile/*`. Alternatif: ubah controller mobile agar selalu resolve `Member` via `$request->user()->member`. Keduanya **bukan** perubahan yang boleh dilakukan dalam audit ini — hanya dicatat.

### 12.6. Detail BE-26 — reset password tidak berefek

`app/Http/Controllers/Api/MemberController.php` (`resetPassword`):

```php
$member->update([
    'password' => Hash::make($request->new_password),
]);
```

Namun login anggota (`Api/MemberAuthController.php:219`) memverifikasi kredensial terhadap tabel `users`:

```php
if (!Hash::check($password, $user->password)) { ... }
```

`members.password` **tidak pernah dibaca** oleh jalur login mana pun (grep `Hash::check` hanya menemukan `users.password`). Jadi staf dapat menerima pesan sukses "Password anggota berhasil direset" sementara password login **tidak berubah**.

**Dampak:** alur dukungan "anggota lupa password, datang ke meja" — yang justru merupakan salah satu kebutuhan inti Hybrid Library Service — **gagal secara diam-diam**. Ini blocker untuk fitur bantuan akun di meja.

**Rekomendasi (Proposed):** `resetPassword` harus menulis ke `users.password` milik `member->user_id` (bila `user_id` tidak null), dan menangani kasus anggota tanpa akun (`user_id` null) secara eksplisit — apakah ditolak, atau memicu pembuatan akun. Perilaku untuk anggota tanpa akun = **REQUIRES BUSINESS DECISION** (lihat `BUSINESS-RULES.md`).

### 12.7. Detail BE-27 — drift key `settings`

`SettingSeeder` dan `SettingController` **tidak memakai key yang sama**. Kode runtime membaca key yang tidak pernah di-seed; seeder menulis key yang tidak pernah dibaca.

| Key dibaca kode | Lokasi baca | Key di-seed | Kondisi aktual |
|---|---|---|---|
| `extension_days` | `ExtensionRequestController:107`, `Mobile/HomeController:108`, `Mobile/BorrowingController:240`, `SettingController:113,165` | `extension_duration` | ❌ Tidak cocok. Seed tidak berpengaruh; runtime selalu fallback `7` (atau nilai dari `resetToDefault`) |
| `opening_hours` | `Mobile/HomeController:92`, `SettingController:87,166` | `library_open_hours` | ❌ Tidak cocok. Setelah seed bersih, jam buka di mobile = `null` |
| `damage_fine` | `Mobile/HomeController:109` (fallback `50000`) | — (tidak ada) | ❌ Tidak pernah ditulis seeder maupun `resetToDefault`; selalu fallback hardcode |
| `borrow_duration_*` | — (tidak ada pembaca) | `borrow_duration_siswa/mahasiswa/dosen/umum` | ⚠️ Di-seed tapi **mati**. `SettingController::borrowingRules()` mengembalikan `memberTypeRules` **hardcode**, bukan membaca key ini |
| `max_books_*` | — (tidak ada pembaca) | `max_books_siswa/mahasiswa/dosen/umum` | ⚠️ Di-seed tapi **mati**; nilai sebenarnya berasal dari `membership_types` via `Member::getMaxBooksAllowed()` |

**Dampak:** konfigurasi perpustakaan tidak deterministik — nilai yang terlihat di UI settings (yang disimpan ke `localStorage`, lihat `AUDIT-FRONTEND.md`) bisa berbeda dari nilai yang benar-benar dipakai backend. Ini memperkuat rekomendasi: **`membership_types` adalah sumber otoritatif** untuk aturan per-tipe, dan `settings` hanya untuk parameter global (lihat `BUSINESS-RULES.md` §2 & BE-10).

**Rekomendasi (Proposed):** satukan nama key (`extension_days` vs `extension_duration`; `opening_hours` vs `library_open_hours`), seed key yang benar-benar dibaca, dan hapus atau hubungkan key mati (`borrow_duration_*`, `max_books_*`, `damage_fine`). Penentuan key mana yang "benar" untuk tiap parameter = **REQUIRES BUSINESS DECISION** (jangan mengubah nama key tanpa migrasi data `settings`).

---

## 13. Batasan Audit Backend

- Tidak menjalankan aplikasi, test, atau query ke database produksi.
- Tidak memverifikasi isi data aktual (hanya struktur & logika).
- `routes/console.php` belum diperiksa detail untuk jadwal overdue; perlu konfirmasi terpisah.
- Tidak membaca `.env`/kredensial.
- `PaymentWebhookController` dan `XenditService` diperiksa dangkal (di luar fokus sirkulasi).
- BE-25 (ketidakcocokan model auth mobile) disimpulkan dari **pembacaan statis** model + middleware, bukan dari menjalankan request. Untuk memastikan apakah ada `setUserResolver` lain di service provider / guard kustom yang tidak terbaca, perlu uji runtime terpisah. Namun tidak ditemukan rebind selain di jalur bypass tester (`EnsureActiveMember.php:45-47`).
- BE-26/BE-27 disimpulkan dari pembacaan kode; tidak ada eksekusi `resetPassword` atau seeding yang dijalankan.
