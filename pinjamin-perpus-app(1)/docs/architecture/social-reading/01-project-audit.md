# 01 — PROJECT AUDIT (Kondisi Aktual Repository)

Status: **READ-ONLY AUDIT.** Tidak ada perubahan file aplikasi, migration, atau database.
Waktu audit: repository pada kondisi `C:/projekUkom-PinjamInPerpus/pinjamin-perpus-app(1)`.

Metode: pembacaan struktur direktori, `composer.json`/`package.json`, seluruh migration, route, model, middleware, service, controller kunci, dan struktur Android/web. Database tidak di-query langsung (tidak ada kredensial yang dibaca); skema disimpulkan dari migration, yang merupakan sumber DDL aktual.

---

## 1. Topologi Repository

```
pinjamin-perpus-app(1)/
├── backend-laravel/        Laravel 12 API + web internal (resources/)
├── mobileandroid/          Android Kotlin + Jetpack Compose
├── web-staff-vite/         Web staff/admin (Vue 3 + Vite)
├── docs/                   Dokumentasi rancangan (termasuk blueprint ini)
├── run-laravel.bat, run-web.bat, run-adb-reverse.bat, db-setup.bat
└── 8000                    file penanda (bukan konfigurasi aplikasi)
```

Tidak ada monorepo tooling, tidak ada Docker Compose. Backend, Android, dan web adalah tiga proyek terpisah yang berkomunikasi via REST.

---

## 2. Backend Laravel

### 2.1 Stack (bukti: `backend-laravel/composer.json`)

| Komponen | Versi/Status |
|---|---|
| PHP | `^8.2` |
| Laravel | `12.41.1` (`php artisan --version`) |
| Auth API | `laravel/sanctum ^4.3` (Bearer token) |
| Excel | `maatwebsite/excel ^3.1` |
| QR | `simplesoftwareio/simple-qrcode ^4.2` |
| Testing | PHPUnit 11.5, SQLite in-memory (`phpunit.xml`) |
| Google | `google/auth ^1.50` (verifikasi Google ID token) |

Tidak ada paket sosial, tidak ada `spatie/laravel-permission` (RBAC ditulis sendiri), tidak ada Laravel Notification channel khusus selain implementasi FCM sendiri.

### 2.2 Struktur `app/`

| Direktori | Isi (jumlah) | Catatan |
|---|---|---|
| `Models/` | 36 model | `User`, `Member`, `Guest`, `Admin`, `Book`, `BookCopy`, `Borrowing`, `BookReview`, `ReviewReply`, `ReviewLike`, `BookFavorite`, `Notification`, `NotificationLog`, `NotificationPreference`, `DeviceToken`, `Role`, `Permission`, `MembershipApplication`, `MembershipType`, `FineCase/Charge/Transaction/Payment`, `TransactionAuditLog`, `StaffActivityLog`, `StaffNotification`, dll. |
| `Http/Controllers/Api/` | 33 controller + 6 controller `Api/Mobile/*` | total 39 controller |
| `Http/Middleware/` | 3 | `EnsureActiveMember`, `EnsurePermission`, `EnsureStaffOrAdmin` |
| `Services/` | 27 file | `Circulation/*` (12), `Fines/*` (4), `Notifications/*` (5), `Audit/AuditLogger`, `FcmService`, `OtpService`, `GoogleTokenVerifier`, `IdentityStorageService`, `StaffAccessService` |
| `Repositories/` | 2 | hanya notifikasi (`DeviceTokenRepository`, `NotificationPreferenceRepository`) |
| `Events/`, `Listeners/`, `Jobs/` | 1 masing-masing | `NotificationTriggered`, `QueueNotificationDispatch`, `DispatchNotificationJob` |
| `Enums/` | 9 | `NotificationChannel`, `NotificationEventType`, `CopyStatus`, `CopyCondition`, `CopyEventType`, `ReturnOutcome`, `InspectionResult`, `LabelStatus`, `MaintenanceStatus` |
| `Http/Requests/` | 12 | hanya untuk copy, role, staff |
| `Observers/` | 2 | `BorrowingObserver`, `BookCopyObserver` |

Pola arsitektur aktual: **Controller tipis → Service untuk domain kompleks (sirkulasi, denda, notifikasi)**. Tidak ada lapisan service untuk domain sederhana (book, member, review) — logika ada di controller. Rancangan baru harus mengikuti pola ini, bukan memaksakan repository pattern untuk semua hal.

### 2.3 Autentikasi & Identitas

- **Satu tabel akun pusat: `users`** (`0001_01_01_000000_create_users_table.php`, diperluas `2026_09_08_000001`, `2026_11_15_000004`).
  Kolom relevan: `id, name, email(unique), email_verified_at, password(nullable sejak 2026_09_15), google_id(unique), phone, photo, role, role_id, status(enum active/suspended/blocked), must_change_password, last_login_at, created_by`.
- **`members` = keanggotaan perpustakaan**, bukan akun. `members.user_id` unik (`2026_09_20_000001`), `account_type enum('guest','member')`, `member_id`, `membership_type_id`, `status enum('active','blocked','pending')`, `is_blocked_by_fine`, `nik`, `institutional_*`, `fines`, `fcm_token`.
- **`guests`** (`2026_09_08_000002`): profil domain untuk akun yang belum member (`user_id` unique).
- **`admins`** (`2026_09_08_000003`): profil domain staf.
- Registrasi (`AuthController@register` baris 79) membuat **`User` saja** dengan `role='guest'`; baris `Member` baru dibuat saat pengajuan/approval membership (`MembershipApplicationController` baris 210, 556).
- Approval membership mengubah `users.role` menjadi `member` dan membuat/mengisi `members` (baris 501–558).
- OTP: `otp_codes` (`2026_09_15_000001`), `OtpService`, throttle `auth-otp` (`AppServiceProvider`).
- Token: Sanctum, maksimum 5 token per user (`AuthController@issueToken`).

**Implikasi untuk Social Reading:** sebagian besar klien memakai `auth:sanctum` lalu middleware `active-member` yang **mengganti user resolver menjadi model `Member`** (`EnsureActiveMember` baris 90–92). Setiap endpoint sosial baru harus sadar konteks ini dan mengambil `User` secara eksplisit (`$request->user()->user` atau `Auth::user()` sebelum middleware), atau memakai middleware baru `social-member` yang tidak mengganti resolver.

### 2.4 Otorisasi

- Dua sumbu terpisah:
  1. `users.role` (domain legacy): `guest`, `member`, `admin`, `petugas`, `staff`, `tester`.
  2. RBAC: `roles`, `permissions`, `permission_role`, `users.role_id` (`2026_11_15_000001..4`).
- `EnsurePermission` memeriksa: user adalah `User`, `isAdmin()`, `status='active'`, punya role, `must_change_password=false`, lalu `hasAnyPermission()`; super admin bypass.
- **80 permission** dalam 20 modul (`database/seeders/RolePermissionSeeder.php`).
- **5 role sistem**: `admin` (semua), `kasir`, `book_manager`, `member_manager`, `moderator`. Role `moderator` saat ini **hanya** `dashboard.view`, `reviews.view`, `reviews.moderate`, `reviews.replies.moderate`.
- Middleware alias (`bootstrap/app.php`): `active-member`, `staff-only`, `permission`.

### 2.5 Permukaan API (`routes/api.php`, 600 baris)

| Prefix | Auth | Isi |
|---|---|---|
| `/api/books`, `/categories`, `/banners`, `/library-info`, `/membership-types` | publik | katalog |
| `/api/auth/*` | publik + `auth:sanctum` | login/register/OTP/reset/profile |
| `/api/member/*` | `auth:sanctum` | profil member, membership, FCM token, preferensi notifikasi |
| `/api/membership/*` | `auth:sanctum` | pengajuan membership |
| `/api/mobile/*` | publik + `auth:sanctum` (+`active-member`) | home, katalog, salinan, peminjaman, denda, review, favorit, notifikasi |
| `/api/staff/*`, `/api/roles`, `/api/permissions`, `/api/activity-logs` | `staff-only` | kepegawaian & RBAC |
| `/api/dashboard`, `/api/books` (mutasi), `/api/members`, `/api/borrowings`, `/api/fines`, `/api/reviews`, `/api/notifications`, `/api/reports`, `/api/settings`, `/api/media`, `/api/copies`, `/api/locations` | `staff-only` + `permission:*` | operasional |
| `/api/health` | publik | health check |

**Tidak ada satu pun route** untuk: profil sosial, username, follow, block, mute, reading list, reading collection, rating terpisah, komentar terpisah, laporan konten generik, atau moderasi komunitas. Verifikasi: pencarian `social|follow|reading` pada `routes/api.php` dan `app/` tidak menghasilkan apa pun.

### 2.6 Rating & Komentar yang Ada (penting)

Tabel legacy:

| Tabel | Kolom kunci | Batasan |
|---|---|---|
| `book_reviews` | `book_id`, `member_id`, `rating` (int 1–5), `comment` **NOT NULL**, `is_reported`, `report_reason`, `reported_at` | `unique(book_id, member_id)`; tidak ada soft delete; tidak ada status |
| `review_replies` | `review_id`, `member_id`, `content`, `is_hidden`, `hidden_reason` | hanya 1 tingkat (tidak ada `parent_id`); hidden = moderasi |
| `review_likes` | `review_id`, `member_id` | `unique(review_id, member_id)` |
| `book_favorites` | `member_id`, `book_id` | `unique(member_id, book_id)` — ini "favorit buku", bukan reading list |

Aturan bisnis aktual (`ReviewController@store` baris 75–95):
1. wajib pernah meminjam **dan sudah dikembalikan** (`status='returned'`);
2. satu review per member per buku;
3. rating dan komentar **wajib bersama** (comment NOT NULL, rating required);
4. rating bilangan bulat 1–5 (tidak ada setengah bintang);
5. pelaporan = flag pada baris review (`is_reported`), bukan tabel laporan generik.

Ini bertentangan langsung dengan keputusan produk baru (rating `ANY_MEMBER`, 0.5–5, komentar opsional). Lihat `02-gap-analysis.md` C-03 dan `16` §5 untuk strategi migrasi.

### 2.7 Notifikasi (as-is)

- Tabel `notifications` **berbasis `member_id` NOT NULL**, `type` ENUM 15 nilai, `event_type` varchar(80), `channel`, `delivery_status`, `idempotency_key` UNIQUE, `data` JSON.
- `notification_preferences` **berbasis `member_id` UNIQUE**, hanya 3 channel global (`in_app`, `push`, `email`) + quiet hours + timezone.
- `device_tokens` berbasis `member_id`.
- Alur: `NotificationEventPublisher::publish` → event `NotificationTriggered` → listener `QueueNotificationDispatch` → `DispatchNotificationJob` → `NotificationOrchestratorService::dispatch` → channel (in-app/push/email) → `NotificationLog` + rate limit (`NotificationRateLimiterService`, config `notifications.rate_limit`).
- Pemetaan event → tipe notifikasi: `config/notifications.php` `event_type_map`.
- `StaffNotifier` + `staff_notifications` (berbasis `user_id`) hanya untuk notifikasi staf.

**Konsekuensi:** Guest tidak punya baris `members`, sehingga **tidak bisa menerima notifikasi** dengan skema sekarang. Ini blocker teknis untuk notifikasi sosial (follow request diterima, balasan komentar) yang harus sampai ke Guest/member.

### 2.8 Audit & keamanan yang sudah ada

- `transaction_audit_logs` + `AuditLogger` (actor type/id, action, subject, before/after JSON, IP, UA) — dipakai sirkulasi, denda, keanggotaan.
- `staff_activity_logs` untuk aktivitas staf.
- Rate limiter: `auth-login`, `auth-register`, `auth-otp` (`AppServiceProvider`); `throttle:30,1` pada eligibility.
- Upload: `IdentityStorageService` (disk `local`, folder `identities`, whitelist ekstensi) untuk KTP; `MediaStorageController` untuk media perpustakaan.
- Tidak ada upload avatar profil publik saat ini; `users.photo` diisi sebagai string/path dari klien (`MemberAuthController@updateProfile` hanya memvalidasi `string`).

---

## 3. Database (61 migration)

### 3.1 Peta tabel aktual

| Domain | Tabel | Catatan |
|---|---|---|
| Akun | `users`, `password_reset_tokens`, `sessions`, `personal_access_tokens`, `otp_codes` | pusat |
| Domain | `guests`, `members`, `admins` | 1:1 ke users |
| Keanggotaan | `membership_types`, `membership_applications` | tipe pinjam & pengajuan |
| Koleksi | `categories`, `books`, `book_copies`, `book_copy_events`, `locations` | `books` = judul, `book_copies` = unit fisik |
| Sirkulasi | `borrowings`, `extension_requests` | status `pending/active/returned/overdue/waiting_return/cancelled` |
| Inspeksi | `inspection_sessions`, `copy_inspections`, `copy_maintenance` | |
| Denda | `fine_cases`, `fine_charges`, `fine_transactions`, `fine_payments` | aktif via **Xendit**, `MidtransService` ada tetapi tidak dipakai controller |
| Ulasan | `book_reviews`, `review_replies`, `review_likes`, `book_favorites` | lihat §2.6 |
| Notifikasi | `notifications`, `notification_logs`, `notification_preferences`, `device_tokens`, `staff_notifications` | lihat §2.7 |
| RBAC | `roles`, `permissions`, `permission_role` | 80 permission |
| Audit | `transaction_audit_logs`, `staff_activity_logs` | |
| Lain | `banners`, `settings`, `cache`, `jobs` | `settings` key/value dapat dipakai ulang untuk konfigurasi komunitas |

### 3.2 Relasi inti

```
users 1─1 guests
      1─1 members ──1 membership_types
      1─1 admins
      1─N membership_applications
      1─N borrowings (via members)
      1─N book_reviews (via members)   ← legacy, akan dipisah
books 1─N book_copies ──1 locations
books 1─N borrowings
books 1─N book_reviews
```

**Tidak ada** tabel: profil sosial, username, follow, block, mute, reading list/collection, rating terpisah, komentar terpisah, laporan konten, moderasi, sanksi, banding.

### 3.3 Integritas & indeks yang sudah baik

- `members.user_id` unique; `books.isbn` unique; `book_copies.ulid`/`copy_code` unique; `borrowings` indeks status/tanggal; `notifications.idempotency_key` unique; `transaction_audit_logs` append-only.
- FK mayoritas `cascadeOnDelete` untuk data anak domain, `nullOnDelete` untuk pelaku (`processed_by`, `reviewed_by`).
- `books.stock` adalah cache; ketersediaan nyata dapat dihitung dari `book_copies` (`config/copies.php` `stock_source`).

---

## 4. Android

### 4.1 Stack (bukti: `mobileandroid/app/build.gradle.kts`)

| Komponen | Status |
|---|---|
| Kotlin + Compose (BOM), Material 3, Material Icons Extended | ada |
| Navigation Compose | ada (single `NavHost` di `ui/navigation/Navigation.kt`) |
| Retrofit 2 + Gson + OkHttp logging | ada |
| DataStore Preferences + `EncryptedSharedPreferences` (`EncryptedAuthStorage`) | ada |
| Coil | ada |
| Firebase Messaging + Google Play Services Auth | ada |
| ZXing + ML Kit barcode + CameraX | ada |
| Hilt/Koin | **tidak ada** — DI manual: `ApiConfig.provideApiService(authPreferences)` per ViewModel |
| Paging 3 / Room | **tidak ada** — pagination manual (`PaginationInfo`) |
| Testing | hanya `ExampleUnitTest`, `ExampleInstrumentedTest` |

### 4.2 Struktur

66 file Kotlin. Paket: `data/{local,model,remote,remote/response,repository}`, `notification/`, `ui/{components,navigation,screens,theme,viewmodel}`, `utils/`.

- ViewModel: 8 (`Auth`, `Home`, `Catalog`, `BookDetail`, `Borrowing`, `Notification`, `QrScanner`, `Settings`) — semuanya `AndroidViewModel` dengan `StateFlow`.
- Layar: auth (5), catalog, detail, fine (2), history, home, login, notification, profile (4: Profile/EditProfile/Settings/Help/About), register, scanner.
- Navigasi: bottom nav 4 item (`Beranda`, `Jelajah`, `Riwayat`, `Profil`); detail buku = route turunan.
- Theme: `Primary = #307E32` (hijau), `Secondary = #C9A961` (emas), background cream `#F7FAF0`, dark mode lengkap, typography Roboto dengan display besar (editorial).

### 4.3 Rating/komentar di Android (as-is)

`BookDetailScreen` memiliki 2 tab: **Sinopsis** dan **Ulasan (n)** — rating summary + distribusi + daftar ulasan berada **di dalam tab Ulasan**.

`BookDetailViewModel` sudah menyiapkan state terpisah untuk rating (`myRating: Int`, `isSavingRating`, dll.), dan file `data/remote/response/RatingCommentResponse.kt` memuat komentar eksplisit:

> `ANTICIPATED ENDPOINTS (server not yet implemented — main will reconcile)` — daftar endpoint rating/komentar yang belum ada di backend.

Artinya Android sudah "menunggu" kontrak split rating/komentar. Namun DTO memakai `rating: Int`, sedangkan produk baru membutuhkan **0.5–5 (setengah bintang)** → perlu perubahan tipe ke `Float/Double` di seluruh rantai.

### 4.4 Kesiapan sosial

Belum ada: layar profil publik, follow, followers/following, reading list, reading collection, pengaturan privasi, blokir/mute, laporan konten, notifikasi berkategori, komponen composer komentar, komponen rating setengah bintang (material3 `Rating` tidak tersedia; harus digambar manual).

---

## 5. Web Staff

### 5.1 Stack (`web-staff-vite/package.json`)

Vue 3.5 + Vue Router 4 + Pinia 2 + Tailwind 3 + Headless UI + axios + Chart.js + vue-chartjs + XLSX + jsPDF + lucide-vue-next. Build: Vite (rolldown) + `vue-tsc`.

### 5.2 Struktur

32 view, 20 service (`src/services/*.ts`), 5 store (`auth`, `badge`, `notification`, `mockData`), komponen `layout/{MainLayout,TheSidebar,TheHeader,StaffNotificationBell}`.

### 5.3 Otorisasi & navigasi (as-is)

- Router guard: `meta.permission` / `meta.anyPermission`, fallback landing jika tanpa `dashboard.view`, redirect `must_change_password` ke `/forbidden`.
- Sidebar bergrup: **Utama, Layanan, Koleksi, Wawasan, Sistem** (`TheSidebar.vue` baris 60–140); item difilter `hasPermission`.
- Moderasi ulasan **sudah ada**: `ReviewsView.vue` + route `/reviews` (`reviews.view`), badge laporan (`badgeStore.fetchReportedReviewCount`, polling 60 detik), aksi hapus/unreport/hide reply via `/api/reviews/*`.

### 5.4 Kesiapan komunitas

Belum ada menu/route/view untuk komunitas, laporan konten generik, sanksi pengguna, riwayat moderasi, atau pengaturan komunitas. Pola yang bisa ditiru sudah tersedia (tabel, filter, badge, modal konfirmasi, toast).

---

## 6. Kondisi Notifikasi End-to-End

| Lapisan | Kondisi |
|---|---|
| DB | `member_id` NOT NULL, enum `type`, `event_type`, `idempotency_key` unique |
| Backend | service + event + queued job + retry via job tries; rate limit per event |
| FCM | `FcmService` (HTTP v1), token per member (`device_tokens` + `members.fcm_token`) |
| Email | `LibraryEventNotificationMail` |
| Android | `PinjamInFirebaseMessagingService`, `NotificationHelper`, deep link membuka `NotificationScreen` (`openNotificationsOnStart`, `pendingNotificationId`) |
| Web | `NotificationsView` untuk broadcast staf |

Belum ada: kategori (All/Community/Library/System), preferensi per kategori, grouping, deep link terstruktur ke objek sosial, notifikasi untuk Guest, notifikasi moderasi ke pengguna.

---

## 7. Testing (as-is)

35 file `tests/Feature` (auth, RBAC, copy, sirkulasi, denda, notifikasi, dsb.), 1 unit test. SQLite in-memory, queue sync, mail array. Tidak ada test untuk review, profil, sosial (belum ada fitur).

---

## 8. Temuan Kunci (F-01..F-20)

| ID | Temuan | Bukti | Dampak pada rancangan |
|---|---|---|---|
| F-01 | Tidak ada username/display name/bio | tidak ada kolom di `users`/`members` | perlu `user_profiles` |
| F-02 | Tidak ada tabel/route sosial apa pun | grep `social/follow/reading` kosong | seluruh domain sosial baru |
| F-03 | Rating & komentar menyatu, wajib pinjam | `book_reviews`, `ReviewController@store` | split tabel + perubahan aturan (C-03) |
| F-04 | Rating integer 1–5 | `book_reviews.rating` int | perlu decimal(2,1) |
| F-05 | Komentar wajib punya rating | `comment` NOT NULL + validasi required | komentar mandiri di tabel baru |
| F-06 | Balasan hanya 1 tingkat, tanpa parent_id | `review_replies.review_id` | struktur parent-child eksplisit (`book_comments.parent_id`) |
| F-07 | Laporan = flag boolean pada review | `is_reported`, `report_reason` | perlu `content_reports` generik |
| F-08 | Tidak ada sanksi/restriksi pengguna | — | `user_restrictions` + moderasi |
| F-09 | Notifikasi terkunci ke `member_id` | migration `notifications`, preferensi, device token | perlu `user_id` (expand-contract) |
| F-10 | Preferensi notifikasi hanya 3 channel global | `notification_preferences` | perlu preferensi per kategori |
| F-11 | Tidak ada device token untuk Guest | `device_tokens.member_id` | sama dengan F-09 |
| F-12 | `active-member` mengganti user resolver ke `Member` | `EnsureActiveMember` baris 90 | endpoint sosial butuh resolver eksplisit |
| F-13 | Favorit buku terpisah dari koleksi baca | `book_favorites` | digabung ke `user_book_entries.is_favorite` |
| F-14 | Role `moderator` hanya untuk ulasan | `RolePermissionSeeder::ROLES` | perluas permission komunitas |
| F-15 | Tidak ada pembatasan rate untuk aksi sosial | hanya auth + eligibility | perlu limiter per aksi |
| F-16 | `users.photo` menerima string bebas | `MemberAuthController@updateProfile` | validasi upload avatar ketat |
| F-17 | Tidak ada soft delete di konten | `book_reviews` hard delete | `book_comments`/`reading_lists` soft delete |
| F-18 | Rekap rating dihitung on-the-fly dari `book_reviews` | `Book::getAverageRatingAttribute` | perlu cache kolom + reconcile |
| F-19 | Web belum punya modul komunitas | `TheSidebar.vue`, `router/index.ts` | modul baru, pakai pola existing |
| F-20 | `MidtransService` tidak dipakai; pembayaran aktif Xendit | `FineController` inject `XenditService` | dokumen memakai Xendit, bukan Midtrans |
| F-21 | Schema drift: tabel `book_ratings`/`book_comments` ada di DB dev tanpa migration tercatat; WIP rating/komentar tersebar di 3 worktree | `SHOW COLUMNS`, `migrations` kosong untuk `%book_ratings%`, worktree `agent-ad6d*`/`agent-a2d8*` | rekonsiliasi wajib (`19` §5, ADR-SR-021/022) |

---

## 9. Inventaris Fitur (as-is vs kebutuhan sosial)

| Fitur | Status | Lokasi |
|---|---|---|
| Auth email/password + OTP | ada | `AuthController` |
| Google Sign-In | ada | `AuthController@googleAuth`, `GoogleTokenVerifier` |
| Membership application/approval | ada | `MembershipApplicationController` |
| Katalog/detail buku | ada | `BookController`, `Mobile\CatalogController` |
| Peminjaman/pengembalian/perpanjangan | ada | `BorrowingController`, `LoanService` |
| Denda + gateway | ada (Xendit) | `FineController`, `FineManagementService` |
| Eksemplar fisik + QR + inspeksi | ada | `Services/Circulation/*` |
| Favorit buku | ada | `Mobile\FavoriteController` |
| Ulasan + like + reply + report | ada (legacy) | `ReviewController` |
| Moderasi ulasan (web) | ada | `ReviewsView.vue` |
| Notifikasi in-app/push/email | ada (member-only) | `Services/Notifications/*` |
| Profil sosial | **tidak ada** | — |
| Follow/follower/block/mute | **tidak ada** | — |
| Reading collection/list | **tidak ada** | — |
| Rating terpisah | **tidak ada** (diantisipasi Android) | — |
| Komentar mandiri | **tidak ada** | — |
| Moderasi komunitas | **tidak ada** (baru untuk ulasan) | — |
| Statistik baca publik | **tidak ada** | — |

---

## 10. Kesimpulan Audit

1. Fondasi identitas sudah benar arahnya: **akun pusat + domain membership terpisah**. Ini memungkinkan aturan Guest vs Member diterapkan tanpa mengubah skema inti.
2. Domain sosial **belum ada sama sekali**, sehingga rancangan harus membangun 18 tabel baru (lihat `07`), tetapi dapat menumpang pada `users`, `books`, `members`, `settings`, dan pola notifikasi/audit yang sudah matang.
3. Tiga konflik teknis wajib diselesaikan sebelum coding: (a) rating legacy vs rating baru, (b) notifikasi member-keyed vs user-keyed, (c) `active-member` yang mengganti resolver. Semua sudah punya strategi migrasi di `16`.
4. Android sudah menyiapkan kontrak rating/komentar terpisah (belum diimplementasi), sehingga arah desain selaras dengan niat tim sebelumnya.
5. Web staff memiliki pola moderasi ulasan yang dapat diperluas menjadi modul Komunitas tanpa redesign.
6. Ada **schema drift & pekerjaan WIP paralel** untuk rating/komentar (F-21). Ini tidak membatalkan rancangan, tetapi wajib dikonsolidasikan sebelum Phase 3 dan direkonsiliasi melalui migration, bukan penyesuaian manual (`19` §5).
