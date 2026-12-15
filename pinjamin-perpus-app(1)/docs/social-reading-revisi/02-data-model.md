# 02 — RANCANGAN DATA MODEL & MIGRASI

Prinsip: semua migrasi **additive/backward-compatible** kecuali deprekasi yang
sudah di-backfill. Domain transaksi perpustakaan tidak disentuh.

## 1. Peta Domain (stabil)

| Domain | Tabel utama | Sentuhan revisi |
| --- | --- | --- |
| Catalog | `books`, `book_copies`, `categories`, `locations` | Tidak diubah (agregat rating sudah ada) |
| Library Transaction | `borrowings`, `extension_requests`, `fine_*` | Tidak diubah |
| Social Profile | `users`, `user_profiles`, `user_privacy_settings` | Verifikasi cakupan privasi 6 bagian |
| Relationships | `user_follows`, `follow_requests`, `user_blocks`, `user_mutes` | Tidak diubah |
| Reading Collection | `user_book_entries` | Verifikasi 5 status + favorit |
| Reading Lists | `reading_lists`, `reading_list_items` | Drop `reading_list_follows` |
| Book Rating | `book_ratings` | Tidak diubah (sudah 0,5 skala) |
| Book Comments | `book_comments`, `comment_likes` | Tidak diubah skema |
| **Notifications** | `notifications`, `notification_*` | **Diperkaya kolom sosial** |
| **Activity Feed** | `activity_events` | **Tabel baru** |
| Moderation | `content_reports`, `moderation_*`, `user_restrictions` | Tidak diubah |

## 2. Migrasi Baru

### 2.1 `create_activity_events_table` — **DITUNDA (opsional, tahap lanjut)**

> Dengan keputusan tab ke-4 = Riwayat transaksi dan aktivitas sosial tampil
> sebagai section Beranda, tabel ini **tidak dibutuhkan di rilis pertama**.
> Feed Beranda diambil dari query agregat (`/mobile/social/home`). Skema di
> bawah disiapkan bila nanti feed sosial butuh halaman dedikasi.

```php
Schema::create('activity_events', function (Blueprint $table) {
    $table->id();
    $table->foreignId('actor_id')->constrained('users')->cascadeOnDelete();
    $table->string('verb', 40);          // rated, rating_changed, started_reading,
                                         // finished_reading, added_to_shelf,
                                         // added_to_list, commented
    $table->nullableMorphs('subject');   // book | reading_list | comment
    $table->foreignId('book_id')->nullable()->constrained()->cascadeOnDelete();
    $table->json('payload')->nullable(); // rating_value, status, list_title, snippet
    $table->enum('visibility', ['public', 'followers'])->default('followers');
    $table->timestamps();

    $table->index(['visibility', 'created_at'], 'idx_activity_scope_time');
    $table->index(['actor_id', 'created_at'], 'idx_activity_actor_time');
    $table->index(['book_id', 'created_at'], 'idx_activity_book_time');
    $table->index(['verb', 'created_at'], 'idx_activity_verb_time');
});
```

Aturan isi:

| Verb | Subject | Payload | Visibility default |
| --- | --- | --- | --- |
| `rated` / `rating_changed` | book | `rating_value` | ikuti privasi Rating user |
| `started_reading`, `finished_reading`, `paused`, `dnf` | book | `status` | ikuti privasi Aktivitas Bacaan |
| `added_to_shelf` | book | `status`, `is_favorite` | ikuti privasi Buku Saya |
| `added_to_list` | reading_list | `list_title`, `list_id` | ikuti privasi Koleksi (hanya bila list publik) |
| `commented` | comment (book_id ikut) | `snippet` (≤140 char) | ikuti privasi Aktivitas Bacaan |

Event **tidak** dibuat bila: privasi terkait = `private`, akun diblokir-memblokir
relasi relevan, atau user menonaktifkan "Aktivitas Bacaan".

### 2.2 `add_social_columns_to_notifications_table`

```php
Schema::table('notifications', function (Blueprint $table) {
    $table->foreignId('actor_id')->nullable()->after('member_id');
    $table->string('action', 60)->nullable()->after('type');
    //   follow_requested | follow_accepted | commented_on_watched_book | ...
    $table->nullableMorphs('subject');   // book | comment | user | borrowing
    $table->string('thumbnail_url')->nullable();
    $table->index(['category', 'is_read'], 'idx_notif_category_read');
});
```

- `category` (`library|community|system`) sudah ada pada respons Android; pastikan
  kolom fisik konsisten (jika masih derivasi dari `type`, tambahkan kolom +
  backfill sekali).
- Baris legacy tetap valid: kolom baru nullable, konten lama tampil tanpa avatar.

### 2.3 `archive_and_drop_review_tables`

Urutan wajib (FK):

```
1. Buat tabel arsip review_reviews_archive / review_replies_archive / review_likes_archive
   (schema identik + kolom archived_at) — ATAU export JSON ke storage jika arsip
   tabel dianggap berlebihan (data sudah di-backfill).
2. Drop review_likes  (FK → review_replies, book_reviews)
3. Drop review_replies (FK → book_reviews)
4. Drop book_reviews
5. Hapus dari routes/api.php:
   - GET  /books/{book}/reviews
   - prefix staff reviews/* dan review-replies/*
6. Hapus ReviewController + referensi di BookController::reviews
```

Moderasi konten ulasan legacy berpindah penuh ke pipeline
`ContentReport` → `ModerationCase` atas `book_comments`.

### 2.4 `drop_reading_list_follows`

```
1. Drop tabel reading_list_follows
2. Hapus model ReadingListFollow + relasi di ReadingList/User
3. Hapus route follow/unfollow koleksi (bila terdaftar di api.php)
4. Hapus respons field followers_count pada ReadingListResource
```

## 3. Skema `notifications` Final (referensi implementasi)

| Kolom | Tipe | Fungsi |
| --- | --- | --- |
| id | bigint | — |
| member_id / user_id | FK | Penerima (sudah user-level) |
| **actor_id** | FK users, nullable | Avatar & nama aktor di kartu |
| category | enum library/community/system | Tab filter & preferensi |
| type | enum | Sub-type spesifik |
| **action** | string(60) | Verb mesin: `follow_requested`, `comment_replied`, … |
| title / message | string/text | Teks tampil |
| **subject_type/subject_id** | morph | Target deep link kanonik |
| **thumbnail_url** | string nullable | Cover buku / avatar |
| deep_link | string | Sudah ada |
| group_key | string | Agregasi "3 orang menyukai komentar kamu" |
| data | json | Konteks tambahan |
| is_read / read_at | bool/timestamp | Status baca |

## 4. Taksonomi Tipe Notifikasi (enum final)

**library** (sumber: BorrowingObserver, ExtensionRequest, FineCase, scheduler):
`borrow_success`, `due_reminder`, `overdue`, `return_success`,
`extension_approved`, `extension_rejected`, `fine_created`, `fine_paid`,
`reservation_available`, `loan` (generik legacy).

**community** (sumber: FollowController, CommentController, CommentLike):
`follow_new`, `follow_request`, `follow_accepted`, `comment_reply`,
`comment_liked`, `comment_reported_update`.

**system**: `system`, `announcement`, `registration_approved`,
`registration_rejected`, `warning`, `promo`, `new_book`, `general`.

Aturan routing event (di `NotificationOrchestratorService`):

```
Event domain
 ├── transaksi/keanggotaan/denda  → NOTIFIKASI (category=library)
 ├── interaksi tertuju ke user    → NOTIFIKASI (category=community)
 ├── aksi aktor pada buku/koleksi → (TAHAP LANJUT: activity_events; untuk
 │                                   sekarang feed Beranda via query agregat)
 └── sistem/keamanan              → NOTIFIKASI (category=system)
```

Contoh pemilahan: *Rina memberi rating 4,5 pada Buku X* → **aktivitas** untuk
follower Rina; *Rina membalas komentar kamu* → **notifikasi** untuk kamu.

## 5. Retensi & Performa

- `activity_events` (bila dibangun nanti): retensi 180 hari (scheduler purge
  harian); feed dibatasi cursor pagination 20–30 item.
- `notifications`: retensi mengikuti kebijakan existing; `clearRead` tetap.
- Agregasi trending (buku ramai dikomentari / rating menarik): hitung via query
  `book_id` pada `activity_events` + `book_comments` 7 hari terakhir, cache 15
  menit (cache repository), bukan per-request agregasi penuh.
