# AUDIT DATABASE — PinjamIn Perpus

Status: **READ-ONLY AUDIT.** Tidak ada migration dibuat/diubah/dijalankan. Tidak ada data diubah.

> Catatan: status di atas berlaku untuk tanggal audit. 4 migrasi sudah dibuat
> sejak itu — lihat [`STATUS-IMPLEMENTASI.md`](./STATUS-IMPLEMENTASI.md).
Basis: 46 file di `backend-laravel/database/migrations/` + 28 model di `backend-laravel/app/Models/`.
Skema direkonstruksi dengan **menerapkan alterasi secara berurutan sesuai nama file**.

> Kredensial database tidak dibaca dan tidak dilaporkan.

---

## 1. Peta Migrasi (urut eksekusi)

| # | File | Fungsi |
|---|---|---|
| 1 | `0001_01_01_000000_create_users_table` | `users` (awal) |
| 2-3 | `..._create_cache_table`, `..._create_jobs_table` | infrastruktur |
| 4 | `2024_01_02_000001_create_members_table` | `members` |
| 5 | `..._000002_create_categories_table` | `categories` |
| 6 | `..._000003_create_books_table` | `books` |
| 7 | `..._000004_create_borrowings_table` | `borrowings` |
| 8 | `..._000005_create_extension_requests_table` | `extension_requests` |
| 9 | `..._000006_create_book_reviews_table` | `book_reviews` |
| 10 | `..._000007_create_notifications_table` | `notifications` |
| 11 | `..._000008_create_banners_table` | `banners` |
| 12 | `..._000009_create_settings_table` | `settings` |
| 13 | `2026_02_03_160311_create_personal_access_tokens_table` | Sanctum |
| 14 | `2026_02_22_000001_update_borrowings_status_enum` | +`waiting_return`, +`cancelled` |
| 15 | `2026_02_22_000002_update_extension_requests_table` | kolom perpanjangan |
| 16 | `2026_02_22_104345_make_member_id_nullable_in_members_table` | `members.member_id` nullable |
| 17 | `2026_02_23_000003_update_notification_type_enum` | enum notifikasi |
| 18 | `2026_02_23_000004_update_book_condition_enum` | +`fair`, `poor` |
| 19-21 | `2026_02_25_*` | `book_favorites`, `review_replies`, `review_likes` |
| 22 | `2026_02_28_000001_create_fine_payments_table` | `fine_payments` (legacy) |
| 23 | `2026_03_01_000001_add_fcm_token_to_members_table` | FCM |
| 24 | `2026_03_19_000001_update_members_for_guest_and_google_auth` | `account_type`, `google_id`, nullable phone/address/type |
| 25-28 | `2026_03_29_00010*` | notifikasi lanjutan + `device_tokens`, `notification_preferences` |
| 29-33 | `2026_03_29_10000*` | **subsistem denda**: `fine_cases`, `fine_charges`, `fine_transactions`, kolom blokir member, `books.replacement_price` (5 file) |
| 34 | `2026_09_08_000001_update_users_table_for_central_auth` | users: `role` → string default `guest`, `google_id`, `status` (enum) |
| 35-37 | `2026_09_08_00000{2,3,4}` | `guests`, `admins`, **migrasi members+staff → users** |
| 38 | `2026_09_15_000001_create_otp_codes_table` | OTP |
| 39 | `2026_09_15_000002_make_password_nullable_in_users_table` | password opsional (Google/OTP) |
| 40 | `2026_09_20_000001_create_membership_types_and_applications_table` | `membership_types`, `membership_applications`, `members.membership_type_id`, unique `members.user_id` |
| 41 | `2026_10_25_000000_add_xendit_to_fine_transactions_method` | enum method +`xendit` |
| 42-45 | `2026_11_15_00000{1..4}` | `roles`, `permissions`, `permission_role`, kolom RBAC di `users` |
| 46 | `2026_11_15_000005_create_staff_activity_logs_table` | audit log staf |

---

## 2. Tabel Inti (skema final)

### 2.1. `users` — identitas autentikasi tunggal

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned | no | auto | **PK** |
| `name` | varchar(255) | no | | |
| `email` | varchar(255) | no | | **UNIQUE** |
| `email_verified_at` | timestamp | yes | null | |
| `password` | varchar(255) | **yes** | null | nullable sejak `2026_09_15_000002` (Google/OTP) |
| `google_id` | varchar | yes | null | |
| `phone` | varchar(255) | yes | null | |
| `photo` | varchar | yes | null | |
| `role` | varchar(255) | no | `guest` | **legacy domain marker** (`admin`,`petugas`,`staff`,`tester`,`member`,`guest`). Sudah ada sejak migration awal, di-`change()` oleh `2026_09_08_000001` untuk eksplisit default `guest`. **Bukan enum.** |
| `role_id` | bigint unsigned | yes | null | **FK → roles.id** `nullOnDelete` |
| `status` | enum(`active`,`suspended`,`blocked`) | no | `active` | **enum** — perhatikan: kosakata ini BERBEDA dari `members.status` (`active`,`blocked`,`pending`) |
| `must_change_password` | boolean | no | false | |
| `last_login_at` | timestamp | yes | null | |
| `created_by` | bigint unsigned | yes | null | **FK → users.id** `nullOnDelete` |
| `remember_token`, `created_at`, `updated_at` | | | | |

**Relasi:** `hasOne(Member, 'user_id')`, `hasOne(Guest, 'user_id')`, `hasOne(Admin, 'user_id')`, `belongsTo(Role,'role_id')` sebagai `rbacRole()`, `hasMany(OtpCode)`.

> `role()` **sengaja tidak** didefinisikan sebagai relasi karena `users.role` (kolom) akan menutupi relasi Eloquent — lihat komentar `app/Models/User.php:60-65`.

### 2.2. `members` — profil domain member

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned | no | auto | **PK** — **dipakai sebagai `borrowings.member_id`** |
| `user_id` | bigint unsigned | yes | null | **FK → users.id** `cascadeOnDelete`; **UNIQUE** `members_user_id_unique` (sejak `2026_09_20_000001`) → relasi 1:1 dengan `users` |
| `membership_type_id` | bigint unsigned | yes | null | **FK → membership_types.id** |
| `member_id` | varchar | **yes** | null | **UNIQUE** (nullable sejak `2026_02_22_104345`) |
| `account_type` | enum(`guest`,`member`) | no | `member` | |
| `name` | varchar | no | | **diduplikasi dari `users.name`** |
| `email` | varchar | no | | **UNIQUE** — **diduplikasi dari `users.email`** |
| `google_id` | varchar | yes | null | **UNIQUE** — duplikat |
| `password` | varchar | yes | null | **duplikat kredensial** |
| `phone` | varchar | yes | null | |
| `address` | text | yes | null | |
| `type` | enum(`Siswa`,`Mahasiswa`,`Dosen`,`Umum`) | yes | null | |
| `status` | enum(`active`,`blocked`,`pending`) | no | `pending` | |
| `is_blocked_by_fine` | boolean | no | false | |
| `fines` | integer | no | 0 | **cache** total denda belum bayar |
| `photo` | varchar | yes | null | |
| `identity_card` | varchar | yes | null | **path file**, bukan nomor identitas |
| `membership_contact_email` | varchar | yes | null | |
| `membership_requested_at` | timestamp | yes | null | |
| `membership_rejection_reason` | text | yes | null | |
| `fcm_token`, `device_type`, `fcm_token_updated_at` | | yes | | |
| `created_at`, `updated_at` | | | | |

**Index:** `member_id` (unique + index), `email` (unique + index), `status`.

**Temuan kunci:**
- **Tidak ada kolom nomor identitas** (NIK/KTP/NIM/NIP). `identity_card` hanya **path file gambar**. `membership_applications` punya `identity_number` tetapi tidak tersinkron ke `members`.
- Duplikasi `name`/`email`/`password`/`google_id` antara `users` dan `members` → dua sumber kebenaran.
- `borrowings.member_id` → `members.id`, **bukan** `users.id`. Konsekuensi: profil `members` tidak boleh dihapus selama ada riwayat.

### 2.3. `books` — koleksi + stok (TANPA eksemplar)

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned | no | auto | **PK** |
| `title` | varchar | no | | index |
| `author` | varchar | no | | index |
| `publisher` | varchar | no | | |
| `publish_year` | integer | no | | |
| `isbn` | varchar | no | | **UNIQUE** + index |
| `category_id` | bigint unsigned | no | | **FK → categories.id** `cascadeOnDelete` |
| `stock` | integer | no | 0 | **total salinan** |
| `replacement_price` | integer | yes | null | ditambah `2026_03_29_100005` |
| `description` | text | yes | null | |
| `cover` | varchar | yes | null | |
| `pages` | integer | yes | null | |
| `language` | varchar | no | `Indonesia` | |
| `created_at`, `updated_at` | | | | |

**TIDAK ADA** tabel `book_copies` / `book_items` / `exemplars`. **Dikonfirmasi** — sesuai batasan prompt §5.

**Stok adalah turunan**, bukan tersimpan:
```
available_stock = max(0, books.stock − COUNT(borrowings WHERE status IN ('pending','active','overdue')))
```

### 2.4. `borrowings` — satu baris = satu buku (BUKAN header-detail)

| Kolom | Tipe | Null | Default | Catatan |
|---|---|---|---|---|
| `id` | bigint unsigned | no | auto | **PK** |
| `member_id` | bigint unsigned | no | | **FK → members.id** `cascadeOnDelete` |
| `book_id` | bigint unsigned | no | | **FK → books.id** `cascadeOnDelete` |
| `borrow_date` | date | no | | index |
| `due_date` | date | no | | index |
| `return_date` | date | yes | null | |
| `status` | enum | no | `pending` | `pending`,`active`,`returned`,`overdue`,`waiting_return`,`cancelled` |
| `fine` | integer | no | 0 | **legacy mirror** `fine_cases.subtotal_amount` |
| `book_condition` | enum | yes | null | `good`,`fair`,`poor`,`damaged`,`lost` |
| `processed_by` | bigint unsigned | yes | null | **FK → users.id** `nullOnDelete` |
| `notes` | text | yes | null | |
| `created_at`, `updated_at` | | | | |

**Index:** `status`, `borrow_date`, `due_date`.

**TIDAK ADA tabel `loan_items` / `borrowing_details`.** Dikonfirmasi dari `2024_01_02_000004_create_borrowings_table.php:14-31`. Satu peminjaman = satu judul, **kuantitas selalu 1**.

**Implikasi untuk rancangan:**
- "Peminjaman beberapa buku dalam satu transaksi" (prompt §8) → **N baris `borrowings`**, bukan 1 header.
- "Pengembalian sebagian" (prompt §9) → **tidak berlaku** pada level judul. Yang mungkin adalah mengembalikan sebagian dari N baris. Ini harus dinyatakan eksplisit di UI agar staff tidak bingung.
- Kolom `fine` di sini duplikat `fine_cases` → risiko drift.

**Tidak ada kolom `source`/`channel`** → tidak bisa membedakan transaksi mobile vs staff.

### 2.5. `extension_requests`

| Kolom | Tipe | Null | Default |
|---|---|---|---|
| `id` | bigint unsigned | no | auto | **PK** |
| `borrowing_id` | bigint unsigned | no | | **FK → borrowings.id** `cascadeOnDelete` |
| `member_id` | bigint unsigned | no | | **FK → members.id** `cascadeOnDelete` |
| `reason` | text | no | | |
| `requested_days` | integer | no | | |
| `new_due_date` | date | yes | null | |
| `status` | enum | no | `pending` | `pending`,`approved`,`rejected` |
| `processed_by` | bigint unsigned | yes | null | **FK → users.id** |
| `processed_date` | timestamp | yes | null | |
| `rejection_reason` | text | yes | null | |
| `created_at`, `updated_at` | | | | |

**Tidak ada unique index** untuk mencegah dua request `pending` pada borrowing yang sama (dicek di aplikasi saja).

### 2.6. Subsistem denda

#### `fine_cases` — tagihan
| Kolom | Tipe | Catatan |
|---|---|---|
| `id` | bigint | PK |
| `code` | varchar | **UNIQUE**, format `FINE-YYYYMMDDHHMMSS-XXXXXX` |
| `member_id` | bigint | FK → members `cascadeOnDelete` |
| `borrowing_id` | bigint | FK → borrowings `nullOnDelete`, **nullable** |
| `status` | enum | `unpaid`,`pending`,`paid`,`failed`,`expired`,`cancelled`,`partially_paid` |
| `origin` | enum | `automatic`,`manual` |
| `currency` | varchar | `IDR` |
| `subtotal_amount` | integer | jumlah `fine_charges` |
| `paid_amount` | integer | jumlah `fine_transactions.status=paid` |
| `outstanding_amount` | integer | `subtotal − paid` |
| `issued_at`, `due_at` | timestamp | |
| `created_by_user_id` | bigint | FK → users |
| `notes`, `metadata` | text/json | |

**Tidak ada unique constraint pada `borrowing_id`** → pengembalian ganda dapat membuat dua `fine_case`.

#### `fine_charges` — komponen
`id`, `fine_case_id` (FK cascade), `type` (`late`,`damage`,`lost`,`additional`), `calculation_mode` (`per_day`,`fixed`,`percentage`,`replacement_cost`,`custom`), `description`, `quantity`, `unit_amount`, `amount`, `reference_value`, `metadata` (json).

#### `fine_transactions` — pembayaran
`id`, `fine_case_id` (FK), `member_id` (FK), `payment_code` (**UNIQUE**, `PAY-…`), `gateway_order_id` (nullable), `method` (`manual`,`midtrans`,`xendit` — enum final setelah `2026_10_25_000000`), `status` (`pending`,`paid`,`failed`,`expired`,`cancelled`), `requested_amount`, `paid_amount`, `processed_by_user_id` (FK → users), `paid_at`, `notes`, `gateway_payload` (json).

> Catatan: instrumen pembayaran riil (cash/transfer/QRIS) disimpan di `manual_method` (varchar 60), **bukan** di `method`. `method` hanya menyatakan kanal pencatatan.

**Tidak ada unique/idempotency key** untuk mencegah dua pembayaran `paid` pada `fine_case` yang sama.

#### `fine_payments` — legacy / **DEAD**

Dibuat `2026_02_28`. Model `FinePayment` ada (`app/Models/FinePayment.php`) tetapi **tidak ada satu pun pemanggilan `FinePayment::create()` / query tulis** di seluruh `app/`. Route `/fine-payments/{fineTransaction}/invoice` bahkan me-bind model `FineTransaction`, bukan `FinePayment`. Pembayaran manual hari ini ditulis ke **`fine_transactions`** (`method='manual'`, `manual_method=cash|transfer|qris`).

Kesimpulan: tabel ini adalah sisa arsitektur pembayaran lama. **Jangan dihapus pada tahap ini** (read-only); tandai sebagai kandidat konsolidasi Phase 5 dan pastikan laporan/ekspor tidak membacanya.

### 2.7. RBAC

- `roles`: `id`, `name`, `slug` (**UNIQUE**), `description`, `is_admin` (bool), `is_system` (bool), timestamps.
- `permissions`: `id`, `name`, `slug` (**UNIQUE**), `group`, `is_admin_only` (bool), timestamps.
- `permission_role`: pivot `role_id` + `permission_id`, unique composite.
- `staff_activity_logs`: `id`, `actor_user_id` (FK → users), `action`, `subject_type`, `subject_id` (morph), `description`, `meta` (json), `ip_address`(45), `user_agent`, `created_at` **saja** (append-only).

### 2.8. `membership_types` — sumber kebijakan sirkulasi

`id`, `name`, `code` (**UNIQUE**), `description`, `max_books`, `loan_duration_days`, `max_renewals`, `renewal_duration_days`, `fine_per_day`, `is_active`.

➡️ Tabel ini adalah **sumber aturan yang benar** (per tipe keanggotaan). `settings` hanya untuk parameter global.

### 2.9. `membership_applications`

`id`, `user_id`, `membership_type_id`, `status` (`pending`,`approved`,`rejected`,`revised`), `full_name`, `phone`, `address`, **`identity_type`** (default `KTP`), **`identity_number`** (nullable), `identity_photo_path`, `reason`, `reviewed_by`, `reviewed_at`, `rejection_reason`, timestamps.

➡️ **Satu-satunya tempat nomor identitas disimpan.** Jika Advanced Member Search harus mencari nomor identitas, perlu keputusan bisnis: salin ke `members` atau join.

### 2.10. Tabel pendukung lain

`categories` (`id`,`name`,`slug`,`description`), `book_reviews` (+unique `book_id,member_id`), `review_replies`, `review_likes`, `book_favorites` (+unique `member_id,book_id`), `notifications`, `notification_logs`, `device_tokens`, `notification_preferences`, `banners`, `settings` (`key` unique, `value`), `otp_codes`, `guests`, `admins`, `personal_access_tokens`, `cache`, `jobs`.

---

## 3. ERD — Skema Existing (aktual)

```mermaid
erDiagram
    USERS ||--o| MEMBERS : "user_id (profil domain)"
    USERS ||--o| GUESTS : "user_id"
    USERS ||--o| ADMINS : "user_id"
    ROLES ||--o{ USERS : "role_id (RBAC)"
    PERMISSIONS }o--o{ ROLES : "permission_role"

    MEMBERSHIP_TYPES ||--o{ MEMBERS : "membership_type_id"
    MEMBERSHIP_TYPES ||--o{ MEMBERSHIP_APPLICATIONS : "membership_type_id"
    USERS ||--o{ MEMBERSHIP_APPLICATIONS : "user_id"

    CATEGORIES ||--o{ BOOKS : "category_id"

    MEMBERS ||--o{ BORROWINGS : "member_id"
    BOOKS ||--o{ BORROWINGS : "book_id"
    USERS ||--o{ BORROWINGS : "processed_by"

    BORROWINGS ||--o{ EXTENSION_REQUESTS : "borrowing_id"
    MEMBERS ||--o{ EXTENSION_REQUESTS : "member_id"
    USERS ||--o{ EXTENSION_REQUESTS : "processed_by"

    BORROWINGS ||--o{ FINE_CASES : "borrowing_id"
    MEMBERS ||--o{ FINE_CASES : "member_id"
    FINE_CASES ||--o{ FINE_CHARGES : "fine_case_id"
    FINE_CASES ||--o{ FINE_TRANSACTIONS : "fine_case_id"
    MEMBERS ||--o{ FINE_TRANSACTIONS : "member_id"
    USERS ||--o{ FINE_TRANSACTIONS : "processed_by_user_id"

    BOOKS ||--o{ BOOK_REVIEWS : "book_id"
    MEMBERS ||--o{ BOOK_REVIEWS : "member_id"
    BOOK_REVIEWS ||--o{ REVIEW_REPLIES : "review_id"
    REVIEW_REPLIES ||--o{ REVIEW_LIKES : ""
    BOOKS ||--o{ BOOK_FAVORITES : "book_id"
    MEMBERS ||--o{ BOOK_FAVORITES : "member_id"

    MEMBERS ||--o{ NOTIFICATIONS : "member_id"
    USERS ||--o{ DEVICE_TOKENS : "user_id"
    USERS ||--o{ STAFF_ACTIVITY_LOGS : "actor_user_id"

    USERS {
        bigint id PK
        string email UK
        string role "legacy domain"
        bigint role_id FK
        enum status
        bool must_change_password
    }
    MEMBERS {
        bigint id PK
        bigint user_id FK
        string member_id UK "nullable"
        enum account_type
        string name
        string email UK
        string phone
        enum type
        enum status
        bool is_blocked_by_fine
        int fines "cache"
        string identity_card "path file"
    }
    BOOKS {
        bigint id PK
        string title
        string isbn UK
        bigint category_id FK
        int stock "TOTAL salinan"
        int replacement_price
    }
    BORROWINGS {
        bigint id PK
        bigint member_id FK
        bigint book_id FK
        date borrow_date
        date due_date
        date return_date
        enum status
        int fine "legacy mirror"
        bigint processed_by FK
    }
    FINE_CASES {
        bigint id PK
        string code UK
        bigint member_id FK
        bigint borrowing_id FK
        enum status
        enum origin
        int subtotal_amount
        int paid_amount
        int outstanding_amount
    }
    FINE_TRANSACTIONS {
        bigint id PK
        string payment_code UK
        bigint fine_case_id FK
        string method
        string status
        int paid_amount
        bigint processed_by_user_id FK
    }
```

**Catatan penting ERD:** `borrowings`, `extension_requests`, `fine_cases`, `notifications`, `book_reviews`, `book_favorites` semuanya ber-FK ke **`members.id`** — bukan `users.id`. Ini harus dipegang saat mendesain alur "member mendaftar tanpa aplikasi lalu kelak memakai mobile": baris `members` harus tetap ada dan **tidak** dibuat ulang.

---

## 4. Answer: Apakah DB mampu menampung transaksi Web Staff tanpa duplikasi?

**Ya, tanpa perubahan struktur pun transaksi Web Staff bisa jalan** — karena endpoint staff untuk peminjaman/pengembalian/denda **sudah ada** dan menulis ke tabel yang sama dengan mobile.

Yang **belum** mampu tanpa perubahan:

| Kebutuhan | Status | Alasan |
|---|---|---|
| Member tanpa akun login | ❌ | `MemberController::store` wajib `email`+`password`; `users.password` nullable tetapi validasi controller memaksa |
| Membedakan sumber transaksi | ❌ | Tidak ada kolom `source` |
| Audit trail per transaksi | ❌ | `staff_activity_logs` tidak dipanggil untuk sirkulasi |
| Mencegah pengembalian ganda di level DB | ❌ | Tidak ada unique constraint |
| Mencegah pembayaran ganda di level DB | ❌ | Tidak ada idempotency key |
| Mencegah dua request perpanjangan pending | ❌ | Tidak ada unique constraint |
| Pencarian nomor identitas | ❌ | Tidak disimpan di `members` |
| Pencarian cepat nama/HP | ⚠️ | Kolom ada, **index tidak ada** |
| Mencegah oversell stok | ❌ | Butuh lock/constraint, bukan kolom baru |

---

## 5. Constraint, Index, dan Celah Integritas

### 5.1. Unique constraint yang ada

`users.email`, `members.member_id`, `members.email`, `members.google_id`, `books.isbn`, `roles.slug`, `permissions.slug`, `permission_role(role_id,permission_id)`, `fine_cases.code`, `fine_transactions.payment_code`, `settings.key`, `book_reviews(book_id,member_id)`, `book_favorites(member_id,book_id)`.

### 5.2. Celah integritas (tidak ada penjaga di DB)

| # | Celah | Dampak |
|---|---|---|
| DB-01 | `borrowings` tanpa constraint "satu pinjaman terbuka per (member,book)" | Duplikasi pinjaman |
| DB-02 | `fine_cases` tanpa unique `borrowing_id` (origin automatic) | Denda ganda |
| DB-03 | `fine_transactions` tanpa idempotency key | Pembayaran ganda |
| DB-04 | `extension_requests` tanpa unique `(borrowing_id)` untuk status `pending` | Perpanjangan ganda |
| DB-05 | `books.stock` tanpa `CHECK (stock >= 0)` | Stok negatif |
| DB-06 | Tidak ada index pada `members.name`, `members.phone` | Search full scan |
| DB-07 | Tidak ada index pada `members.created_at` (dipakai sort default) | Sort lambat |
| DB-08 | `borrowings` tanpa index komposit `(book_id,status)` | Subquery `available_stock` lambat |
| DB-09 | `borrowings` tanpa index komposit `(member_id,status)` | Cek batas pinjaman lambat |
| DB-10 | `borrowings.fine` menduplikasi `fine_cases.subtotal_amount` | Drift angka denda |
| DB-11 | `members.name/email/password/google_id` menduplikasi `users` | Drift identitas |
| DB-12 | `members.status` dipakai ganda: keanggotaan **dan** blokir denda | Tidak bisa membedakan "dinonaktifkan" vs "diblokir karena denda" |
| DB-13 | `members.fines` cache tanpa mekanisme rekonsiliasi terjadwal | Angka usang |
| DB-14 | `borrowings.status='overdue'` tersimpan, padahal juga diturunkan dari `due_date` | Dua sumber kebenaran |

---

## 6. Kebutuhan Index untuk Advanced Member Search

Query aktual (`MemberController::index:44-53`) memakai `LIKE '%…%'` pada `name`, `email`, `member_id`, `phone`.

| Kolom | Operator | Index saat ini | Catatan |
|---|---|---|---|
| `member_id` | `LIKE '%x%'` | UNIQUE | Prefix search (`M001%`) memakai index; infix tidak |
| `name` | `LIKE '%x%'` | **tidak ada** | Full scan |
| `email` | `LIKE '%x%'` | UNIQUE | idem |
| `phone` | `LIKE '%x%'` | **tidak ada** | Full scan |

**Catatan teknis:** B-tree index **tidak** membantu `LIKE '%x%'` (leading wildcard). Untuk skala perpustakaan (ribuan member) full scan masih dapat diterima. Bila perlu:

1. **Rekomendasi utama (tanpa perubahan skema):** normalisasi input (trim, lowercase, hapus spasi ganda) + index B-tree pada `name`, `phone`, `member_id` + **prefix-first strategy** (jika keyword diawali huruf/digit dan panjang ≥ 2, jalankan `member_id LIKE 'x%' OR name LIKE 'x%'` lebih dulu, lalu fallback infix). Hindari `LIKE '%…%'` pada kolom tak ber-index saat data besar.
2. **Opsi lanjutan (butuh persetujuan):** MySQL `FULLTEXT` pada `(name, email)` dengan `MATCH … AGAINST`; atau kolom turunan `search_blob` yang di-`LOWER()` + index.
3. **Tidak direkomendasikan:** fuzzy/typo tolerance (Levenshtein/SOUNDEX). Prompt §7.2 meminta kehati-hatian; risiko salah identitas lebih besar daripada manfaatnya.

Index yang diusulkan (aditif, aman):
```
INDEX members_name_idx      (name)
INDEX members_phone_idx     (phone)
INDEX members_status_type_idx (status, type)
INDEX members_created_at_idx (created_at)
INDEX members_account_status_idx (account_type, status)
```

---

## 7. Usulan Perubahan Skema (konseptual — TIDAK dibuatkan migration)

Setiap usulan: kondisi → masalah → usulan → alasan → dampak data lama → dampak mobile → risiko.

### DB-A. Kolom `source` pada transaksi

- **Kondisi:** `borrowings`, `extension_requests`, `fine_transactions` tidak punya penanda asal.
- **Masalah:** tidak bisa membedakan transaksi mobile vs staff; audit & laporan tidak akurat.
- **Usulan:** `borrowings.source` enum(`mobile`,`web_staff`,`system`) default `web_staff`; `extension_requests.source` enum(`mobile`,`web_staff`) default `mobile`; `fine_transactions.source` enum(`mobile`,`web_staff`,`system`) default `web_staff`.
- **Alasan:** memenuhi prompt §13 tanpa tabel baru.
- **Dampak data lama:** perlu backfill. Aturan: `borrowings.processed_by IS NULL` → `mobile`; selain itu `web_staff`. Aman karena `processed_by` hanya diisi jalur staff.
- **Dampak mobile:** tidak ada (kolom tambahan di response tidak merusak klien).
- **Risiko:** **Low.** Aditif, nullable/default.

### DB-B. `members` boleh tanpa email/password (pendaftaran tanpa aplikasi)

- **Kondisi:** `members.email` NOT NULL UNIQUE, `members.password` NOT NULL (awal), `users.email` NOT NULL UNIQUE.
- **Masalah:** staff tidak bisa mendaftarkan pengunjung tanpa email/kredensial.
- **Usulan:**
  - `members.email` → **nullable**, unique tetap (MySQL mengizinkan banyak NULL pada unique).
  - Kolom baru `members.member_no_seq` **tidak perlu** — `member_id` sudah ada.
  - **Tidak** membuat `users` bila tidak ada kredensial.
- **Alasan:** memisahkan identitas keanggotaan dari kredensial login (prompt §6.2B).
- **Dampak data lama:** tidak ada (hanya melonggarkan NOT NULL).
- **Dampak mobile:** `AuthController` harus menangani member tanpa `user_id`. Perlu audit `EnsureActiveMember` (sudah menangani `$member` null → 403 dengan pesan jelas).
- **Risiko:** **Medium.** Banyak kode mengasumsikan `member->user` ada. Perlu audit `Member::canUseMemberFeatures()` dan `MemberAuthController`.
- **Catatan:** `users` juga harus bisa tidak dibuat. Jika kelak member mau pakai mobile, buat `users` baru + isi `members.user_id` (Skenario B, prompt §12).

### DB-C. Pisahkan `status` keanggotaan dari blokir denda

- **Kondisi:** `FineManagementService::syncMemberOutstandingFines()` menulis `members.status='blocked'` saat ada denda.
- **Masalah:** `status` berarti dua hal; laporan keanggotaan salah; member yang dinonaktifkan manual tidak bisa dibedakan.
- **Usulan:** **tidak menambah kolom** — `is_blocked_by_fine` sudah ada dan sudah menjadi penanda. Ubah **logika** agar tidak menimpa `status`; blokir denda dievaluasi dari `is_blocked_by_fine` (sudah dipakai `EnsureActiveMember:58`).
- **Alasan:** perubahan perilaku, bukan skema → risiko migrasi nol.
- **Dampak data lama:** member yang sudah `blocked` karena denda perlu **rekonsiliasi sekali jalan** (set `is_blocked_by_fine=1`, kembalikan `status` ke nilai sebenarnya). Perlu `REQUIRES BUSINESS DECISION` untuk menentukan status asal.
- **Dampak mobile:** `EnsureActiveMember` sudah memblokir via `is_blocked_by_fine` → perilaku mobile **tetap sama**.
- **Risiko:** **Medium** (data lama ambigu).

### DB-D. Idempotency & anti-duplikasi (constraint)

| Constraint | Tabel | Definisi | Catatan |
|---|---|---|---|
| `uq_open_loan` | `borrowings` | unique `(member_id, book_id, status)` **terbatas** untuk status terbuka | MySQL tidak punya partial index → pakai **generated column** `open_key` = `IF(status IN ('pending','active','overdue'), CONCAT(member_id,'-',book_id), NULL)` + unique index. Preseden: ADR-012 dokumen `book-copy-management` memakai teknik yang sama. |
| `uq_fine_per_borrowing` | `fine_cases` | unique `borrowing_id` untuk origin `automatic` | generated column serupa |
| `uq_pending_extension` | `extension_requests` | unique `borrowing_id` saat `status='pending'` | generated column |
| `idempotency_key` | `fine_transactions` | varchar(64) nullable, **UNIQUE** | diisi dari header `Idempotency-Key` |
| `idempotency_key` | `borrowings` | varchar(64) nullable, UNIQUE | mencegah double submit form |

- **Risiko:** **Medium** untuk generated column (butuh MySQL 5.7+/8; proyek sudah pakai `CAST(... AS UNSIGNED)` dan `ALTER TABLE ... MODIFY ENUM` → MySQL dikonfirmasi). Untuk SQLite (test) perlu penanganan khusus — migration yang ada sudah punya pola `if (DB::getDriverName() === 'sqlite') return;`.
- **Dampak mobile:** positif (mencegah request ganda saat jaringan buruk).

### DB-E. Audit log transaksi

- **Usulan tabel baru** `transaction_audit_logs`:
  `id`, `actor_type` enum(`staff`,`member`,`system`), `actor_id` nullable, `actor_name` (snapshot), `channel` enum(`web_staff`,`mobile`,`system`), `action` varchar(60), `subject_type`, `subject_id`, `before` json null, `after` json null, `context` json null, `ip_address` varchar(45), `user_agent` varchar(255), `created_at` (**tanpa** `updated_at`).
- **Index:** `(subject_type, subject_id)`, `(actor_type, actor_id)`, `(action)`, `(created_at)`, `(channel)`.
- **Alasan:** prompt §13. `staff_activity_logs` yang ada khusus admin/RBAC, tidak cocok untuk volume transaksi.
- **Dampak:** **Low** (tabel baru, tanpa mengubah yang lama).
- **Risiko:** pertumbuhan data → siapkan retensi/arsip.

### DB-F. Index performa sirkulasi

```
borrowings (book_id, status)      -- percepat available_stock & scopeAvailable
borrowings (member_id, status)    -- percepat cek batas pinjaman
borrowings (status, due_date)     -- percepat daftar terlambat
fine_cases (member_id, status)
fine_cases (status, issued_at)
```
- **Risiko:** **Low.** Penambahan index pada tabel yang sudah hidup; perlu jadwal (online DDL MySQL 8 mendukung `ALGORITHM=INPLACE`).

### DB-G. Nomor identitas untuk pencarian

- **Kondisi:** tidak ada di `members`; hanya `membership_applications.identity_number`.
- **Usulan (opsional, `REQUIRES BUSINESS DECISION`):** `members.identity_type` varchar(20) default `KTP`, `members.identity_number` varchar(50) nullable, index non-unique (karena bisa ada NIK yang sama untuk orang berbeda? → justru sebaiknya **unique parsial**).
- **Risiko:** **Medium** — data pribadi sensitif (perlu masking di UI + pembatasan permission).

### DB-H. Konsolidasi kolom legacy (JANGAN pada tahap ini)

`borrowings.fine`, `members.fines`, `fine_payments`. Tandai sebagai *deprecated*; jangan hapus sampai semua pembaca dimigrasikan dan diverifikasi.

---

## 8. Strategi Konsistensi Data yang Direkomendasikan (MySQL/Laravel)

| Mekanisme | Dipakai untuk |
|---|---|
| `DB::transaction(...)` | Semua mutasi multi-tabel (pinjam, kembali, bayar, perpanjang) |
| `->lockForUpdate()` pada `books` | Serialisasi reservasi stok per judul |
| `->lockForUpdate()` pada `fine_cases` | Mencegah double payment |
| `UPDATE ... WHERE status IN (...)` + cek `affectedRows` | Guard transisi status (anti double return/confirm) |
| Generated column + unique index | Anti duplikasi di level DB (DB-D) |
| `Idempotency-Key` header | Anti double submit dari browser |
| `CHECK (stock >= 0)` (MySQL 8.0.16+) | Jaring terakhir stok negatif |

**Pola yang direkomendasikan untuk peminjaman:**

```php
DB::transaction(function () use ($member, $books) {
    // Kunci baris buku secara berurutan id ASC untuk menghindari deadlock
    $locked = Book::whereIn('id', $bookIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    foreach ($books as $line) {
        $b = $locked[$line->book_id];
        $borrowed = Borrowing::where('book_id', $b->id)
            ->whereIn('status', ['pending','active','overdue'])->count();
        if ($b->stock - $borrowed < 1) throw new StockUnavailable($b->id);
    }
    // ... insert borrowings
});
```

> Catatan: karena stok bersifat **turunan**, `lockForUpdate` pada `books` berfungsi sebagai **mutex per judul**, bukan sebagai pengubah nilai. Ini pola yang tepat untuk model stok saat ini dan tidak memerlukan skema eksemplar.

---

## 9. Batasan Audit Database

- Skema direkonstruksi **statis** dari file migration; tidak diverifikasi terhadap `SHOW CREATE TABLE` database hidup.
- Tidak menjalankan `migrate:status`, seeder, atau query apa pun.
- Apakah `fine_payments` masih ditulis: **belum terverifikasi** dari sisi data.
- Tipe kolom yang diubah via `->change()` bergantung driver; pada SQLite beberapa alterasi di-*skip* (lihat migration `2026_02_22_000001`).
- Tidak membaca `.env`/kredensial.
