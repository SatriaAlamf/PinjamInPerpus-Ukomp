# 07 — DATABASE DESIGN

Status: **DESIGN ONLY — tidak ada migration yang dibuat/dijalankan.**
Target: MySQL 8 (InnoDB, `utf8mb4_unicode_ci`) sesuai database aktual; DDL juga harus lolos SQLite (test suite) — hindari fitur khusus MySQL pada jalur test.

Konvensi mengikuti 61 migration yang ada: snake_case, tabel plural, `id` BIGINT UNSIGNED auto-increment, `timestamps()`, FK `foreignId()->constrained()`, enum untuk status domain.

---

## 1. Prinsip Skema Sosial

| # | Prinsip | Konsekuensi |
|---|---|---|
| P-1 | **Akun** (`users`) dan **keanggotaan** (`members`) tetap terpisah | Semua tabel sosial ber-FK ke `users`, bukan `members` |
| P-2 | Aktivitas membaca menunjuk **judul** (`books.id`), bukan eksemplar | Tidak ada `book_copies.id` di tabel sosial |
| P-3 | Transaksi perpustakaan tidak digandakan | Statistik sosial = agregat, dihitung/di-cache, bukan view ke `borrowings` |
| P-4 | Unique constraint menjaga idempotensi sosial | follow, like, rating, list item, follow list, report |
| P-5 | Konten pengguna memakai **soft delete** untuk jejak moderasi | `book_comments.deleted_at`, `reading_lists.deleted_at` |
| P-6 | Riwayat moderasi **append-only** | `moderation_actions` tanpa update/delete dari aplikasi |
| P-7 | Counter boleh di-cache, tetapi selalu diperbarui dalam transaksi yang sama | `followers_count`, `liked_count`, `items_count`, `books.rating_*` |
| P-8 | FK `cascadeOnDelete` untuk data turunan murni; `nullOnDelete` untuk pelaku/staf | Mencegah kehilangan audit |
| P-9 | Tidak ada denormalisasi tanpa alasan terukur | Setiap cache kolom dicatat pada §10 beserta reconcile-nya |
| P-10 | Semua kolom visibility memakai enum eksplisit, bukan boolean ganda | Menghindari kombinasi tidak sah |

---

## 2. Tabel Baru & Tabel yang Diubah

### 2.1 Tabel baru (18)

| # | Tabel | Peran | Estimasi volume awal |
|---|---|---|---|
| 1 | `user_profiles` | Identitas sosial 1:1 dengan user | = jumlah users |
| 2 | `user_privacy_settings` | Pengaturan visibilitas 1:1 | = jumlah users |
| 3 | `user_follows` | Relasi follow aktif | 5–20× users |
| 4 | `follow_requests` | Permintaan follow profil privat | kecil |
| 5 | `user_blocks` | Blokir dua arah | sangat kecil |
| 6 | `user_mutes` | Mute satu arah | kecil |
| 7 | `user_book_entries` | Reading collection | 3–10× users |
| 8 | `reading_lists` | Daftar kurasi | 1–3× member aktif |
| 9 | `reading_list_items` | Isi list berurutan | 5–30× list |
| 10 | `reading_list_follows` | Follow list | sedang |
| 11 | `book_ratings` | Rating 0.5–5 | 5–20× users |
| 12 | `book_comments` | Komentar & balasan | 2–10× users |
| 13 | `comment_likes` | Like komentar | besar |
| 14 | `content_reports` | Laporan generik | kecil |
| 15 | `moderation_cases` | Kasus moderasi | lebih kecil dari laporan |
| 16 | `moderation_actions` | Aksi moderasi append-only | tumbuh lambat, permanen |
| 17 | `user_restrictions` | Sanksi/restriksi efektif | kecil |
| 18 | `moderation_appeals` | Banding pengguna | sangat kecil |

### 2.2 Tabel diubah (6)

| Tabel | Perubahan | Fase |
|---|---|---|
| `books` | `rating_avg DECIMAL(3,2)`, `rating_count UNSIGNED INT`, index `rating_avg` | 3 |
| `notifications` | `user_id` nullable FK, `category`, `group_key`, `deep_link`; `member_id` → nullable | 4 |
| `notification_preferences` | `user_id` nullable unique + backfill | 4 |
| `device_tokens` | `user_id` nullable + backfill | 4 |
| `book_reviews` | `migrated_rating_id`, `migrated_comment_id` nullable (traceability) | 3 |
| `settings` | baris baru prefix `community.*` (tanpa perubahan skema) | 5 |

Tidak ada tabel lama yang di-drop pada fase mana pun (lihat `16`).

---

## 3. DDL — Profil & Privasi

```sql
CREATE TABLE user_profiles (
  id                 BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id            BIGINT UNSIGNED NOT NULL,
  username           VARCHAR(30) NOT NULL,
  display_name       VARCHAR(60) NOT NULL,
  bio                VARCHAR(300) NULL,
  avatar_path        VARCHAR(255) NULL,
  avatar_updated_at  TIMESTAMP NULL,
  profile_visibility ENUM('public','private') NOT NULL DEFAULT 'public',
  username_changed_at TIMESTAMP NULL,
  last_active_at     TIMESTAMP NULL,
  followers_count    INT UNSIGNED NOT NULL DEFAULT 0,
  following_count    INT UNSIGNED NOT NULL DEFAULT 0,
  books_read_count   INT UNSIGNED NOT NULL DEFAULT 0,
  lists_count        INT UNSIGNED NOT NULL DEFAULT 0,
  created_at         TIMESTAMP NULL,
  updated_at         TIMESTAMP NULL,
  UNIQUE KEY uq_user_profiles_user (user_id),
  UNIQUE KEY uq_user_profiles_username (username),
  KEY idx_user_profiles_visibility (profile_visibility, created_at),
  CONSTRAINT fk_user_profiles_user FOREIGN KEY (user_id)
    REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Catatan:
- `username` unik **case-insensitive** karena collation `utf8mb4_unicode_ci`; tetap dinormalisasi lowercase di aplikasi (BR-08). Bila tabel existing memakai `utf8mb4_0900_ai_ci`, perilaku tetap CI.
- `display_name` disalin dari `users.name` saat pembuatan; **bukan** sumber otorisasi.
- `last_active_at` diperbarui maksimum 1×/10 menit (menghindari write amplification).

```sql
CREATE TABLE user_privacy_settings (
  id                          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id                     BIGINT UNSIGNED NOT NULL,
  collection_visibility       ENUM('public','followers','private') NOT NULL DEFAULT 'followers',
  ratings_visibility          ENUM('public','followers','private') NOT NULL DEFAULT 'followers',
  followers_list_visibility   ENUM('public','followers','private') NOT NULL DEFAULT 'public',
  following_list_visibility   ENUM('public','followers','private') NOT NULL DEFAULT 'public',
  lists_default_visibility    ENUM('public','unlisted','followers','private') NOT NULL DEFAULT 'public',
  allow_mentions              BOOLEAN NOT NULL DEFAULT TRUE,
  hide_from_search            BOOLEAN NOT NULL DEFAULT FALSE,
  privacy_epoch               INT UNSIGNED NOT NULL DEFAULT 0,
  created_at                  TIMESTAMP NULL,
  updated_at                  TIMESTAMP NULL,
  UNIQUE KEY uq_privacy_user (user_id),
  CONSTRAINT fk_privacy_user FOREIGN KEY (user_id)
    REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

- `privacy_epoch` naik setiap perubahan visibilitas/blok → bagian dari cache key (§10).
- **Tidak ada** kolom visibilitas statistik pinjam: keputusan produk adalah selalu publik agregat (BR-24). Bila kelak perlu disembunyikan, tambah kolom baru — bukan mengubah semantik.

---

## 4. DDL — Relasi Sosial

```sql
CREATE TABLE user_follows (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  follower_id  BIGINT UNSIGNED NOT NULL,
  following_id BIGINT UNSIGNED NOT NULL,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_follows_pair (follower_id, following_id),
  KEY idx_follows_following (following_id, created_at),
  CONSTRAINT fk_follows_follower  FOREIGN KEY (follower_id)  REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_follows_following FOREIGN KEY (following_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_follows_self CHECK (follower_id <> following_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

```sql
CREATE TABLE follow_requests (
  id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  requester_id BIGINT UNSIGNED NOT NULL,
  target_id    BIGINT UNSIGNED NOT NULL,
  status       ENUM('pending','accepted','rejected','cancelled') NOT NULL DEFAULT 'pending',
  acted_at     TIMESTAMP NULL,
  created_at   TIMESTAMP NULL,
  updated_at   TIMESTAMP NULL,
  UNIQUE KEY uq_follow_requests_pair (requester_id, target_id),
  KEY idx_follow_requests_target (target_id, status, created_at),
  CONSTRAINT fk_follow_requests_requester FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_follow_requests_target    FOREIGN KEY (target_id)    REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_follow_requests_self CHECK (requester_id <> target_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

`uq_follow_requests_pair` berlaku untuk semua status. Karena itu, **request yang ditolak/dibatalkan harus diperbarui (reuse baris)**, bukan di-insert ulang; service melakukan `firstOrCreate` + reset status ke `pending` bila status lama bukan `pending` dan cooldown terpenuhi. Alternatif (tidak dipilih): unique parsial yang tidak didukung MySQL.

```sql
CREATE TABLE user_blocks (
  id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  blocker_id  BIGINT UNSIGNED NOT NULL,
  blocked_id  BIGINT UNSIGNED NOT NULL,
  reason      VARCHAR(200) NULL,
  created_at  TIMESTAMP NULL,
  UNIQUE KEY uq_blocks_pair (blocker_id, blocked_id),
  KEY idx_blocks_blocked (blocked_id),
  CONSTRAINT fk_blocks_blocker FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_blocks_blocked FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_blocks_self CHECK (blocker_id <> blocked_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE user_mutes (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  muter_id   BIGINT UNSIGNED NOT NULL,
  muted_id   BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NULL,
  UNIQUE KEY uq_mutes_pair (muter_id, muted_id),
  KEY idx_mutes_muted (muted_id),
  CONSTRAINT fk_mutes_muter FOREIGN KEY (muter_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_mutes_muted FOREIGN KEY (muted_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_mutes_self CHECK (muter_id <> muted_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 5. DDL — Reading Collection & Reading List

```sql
CREATE TABLE user_book_entries (
  id                    BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id               BIGINT UNSIGNED NOT NULL,
  book_id               BIGINT UNSIGNED NOT NULL,
  status                ENUM('currently_reading','want_to_read','read','paused','did_not_finish')
                        NOT NULL DEFAULT 'want_to_read',
  is_favorite           BOOLEAN NOT NULL DEFAULT FALSE,
  started_at            TIMESTAMP NULL,
  finished_at           TIMESTAMP NULL,
  last_status_changed_at TIMESTAMP NULL,
  created_at            TIMESTAMP NULL,
  updated_at            TIMESTAMP NULL,
  UNIQUE KEY uq_entries_user_book (user_id, book_id),
  KEY idx_entries_user_status (user_id, status, updated_at),
  KEY idx_entries_user_fav (user_id, is_favorite, updated_at),
  KEY idx_entries_book (book_id),
  CONSTRAINT fk_entries_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_entries_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Catatan desain:
- **Tidak ada** status `favorite` di enum. Favorit = `is_favorite` (ADR-SR-006, UD-01).
- `is_favorite` dapat berdiri tanpa status bermakna (default `want_to_read`), sehingga favorit lama dari `book_favorites` dapat dimigrasi tanpa kehilangan informasi.
- `finished_at` bukan sumber statistik utama; statistik menghitung `status='read'`.

```sql
CREATE TABLE reading_lists (
  id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id        BIGINT UNSIGNED NOT NULL,
  title          VARCHAR(120) NOT NULL,
  slug           VARCHAR(16) NOT NULL,
  description    VARCHAR(1000) NULL,
  cover_path     VARCHAR(255) NULL,
  cover_mode     ENUM('auto','custom') NOT NULL DEFAULT 'auto',
  visibility     ENUM('public','unlisted','followers','private') NOT NULL DEFAULT 'public',
  allow_comments BOOLEAN NOT NULL DEFAULT TRUE,
  allow_copy     BOOLEAN NOT NULL DEFAULT TRUE,
  allow_save     BOOLEAN NOT NULL DEFAULT TRUE,
  items_count    INT UNSIGNED NOT NULL DEFAULT 0,
  followers_count INT UNSIGNED NOT NULL DEFAULT 0,
  source_list_id BIGINT UNSIGNED NULL,
  deleted_at     TIMESTAMP NULL,
  created_at     TIMESTAMP NULL,
  updated_at     TIMESTAMP NULL,
  UNIQUE KEY uq_lists_slug (slug),
  KEY idx_lists_owner (user_id, updated_at),
  KEY idx_lists_discover (visibility, created_at),
  CONSTRAINT fk_lists_owner FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_lists_source FOREIGN KEY (source_list_id) REFERENCES reading_lists(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

```sql
CREATE TABLE reading_list_items (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reading_list_id BIGINT UNSIGNED NOT NULL,
  book_id         BIGINT UNSIGNED NOT NULL,
  position        INT UNSIGNED NOT NULL,
  note            VARCHAR(300) NULL,
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  UNIQUE KEY uq_list_items_book (reading_list_id, book_id),
  KEY idx_list_items_order (reading_list_id, position),
  KEY idx_list_items_book (book_id),
  CONSTRAINT fk_list_items_list FOREIGN KEY (reading_list_id) REFERENCES reading_lists(id) ON DELETE CASCADE,
  CONSTRAINT fk_list_items_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE reading_list_follows (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reading_list_id BIGINT UNSIGNED NOT NULL,
  user_id         BIGINT UNSIGNED NOT NULL,
  created_at      TIMESTAMP NULL,
  UNIQUE KEY uq_list_follows_pair (reading_list_id, user_id),
  KEY idx_list_follows_user (user_id, created_at),
  CONSTRAINT fk_list_follows_list FOREIGN KEY (reading_list_id) REFERENCES reading_lists(id) ON DELETE CASCADE,
  CONSTRAINT fk_list_follows_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 6. DDL — Rating & Komentar

```sql
CREATE TABLE book_ratings (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_id    BIGINT UNSIGNED NOT NULL,
  user_id    BIGINT UNSIGNED NOT NULL,
  rating     DECIMAL(2,1) NOT NULL,
  created_at TIMESTAMP NULL,
  updated_at TIMESTAMP NULL,
  UNIQUE KEY uq_ratings_book_user (book_id, user_id),
  KEY idx_ratings_book_value (book_id, rating),
  KEY idx_ratings_user (user_id, updated_at),
  CONSTRAINT fk_ratings_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
  CONSTRAINT fk_ratings_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT chk_ratings_range CHECK (rating >= 0.5 AND rating <= 5.0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Validasi kelipatan 0.5 **tidak** dapat dijamin murni oleh CHECK portable; dilakukan di `RatingService` (`(rating*2) == floor(rating*2)`) dan diuji.

```sql
CREATE TABLE book_comments (
  id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  book_id       BIGINT UNSIGNED NOT NULL,
  user_id       BIGINT UNSIGNED NOT NULL,
  parent_id     BIGINT UNSIGNED NULL,
  body          TEXT NOT NULL,
  is_spoiler    BOOLEAN NOT NULL DEFAULT FALSE,
  status        ENUM('visible','hidden','removed') NOT NULL DEFAULT 'visible',
  liked_count   INT UNSIGNED NOT NULL DEFAULT 0,
  replies_count INT UNSIGNED NOT NULL DEFAULT 0,
  edited_at     TIMESTAMP NULL,
  deleted_at    TIMESTAMP NULL,
  created_at    TIMESTAMP NULL,
  updated_at    TIMESTAMP NULL,
  KEY idx_comments_book (book_id, parent_id, status, created_at),
  KEY idx_comments_parent (parent_id, created_at),
  KEY idx_comments_user (user_id, created_at),
  CONSTRAINT fk_comments_book FOREIGN KEY (book_id) REFERENCES books(id) ON DELETE CASCADE,
  CONSTRAINT fk_comments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_comments_parent FOREIGN KEY (parent_id) REFERENCES book_comments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE comment_likes (
  id         BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  comment_id BIGINT UNSIGNED NOT NULL,
  user_id    BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NULL,
  UNIQUE KEY uq_comment_likes_pair (comment_id, user_id),
  KEY idx_comment_likes_user (user_id, created_at),
  CONSTRAINT fk_comment_likes_comment FOREIGN KEY (comment_id) REFERENCES book_comments(id) ON DELETE CASCADE,
  CONSTRAINT fk_comment_likes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Aturan struktur balasan (BR-38) dijaga aplikasi:
1. `parent_id` harus komentar pada `book_id` yang sama;
2. `parent.parent_id` harus `NULL`;
3. `deleted_at` induk tidak memblokir balasan baru? **Ya diblokir** (422 `parent_deleted`) untuk menjaga thread.

---

## 7. DDL — Laporan & Moderasi

```sql
CREATE TABLE content_reports (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_id     BIGINT UNSIGNED NOT NULL,
  reportable_type VARCHAR(32) NOT NULL,
  reportable_id   BIGINT UNSIGNED NOT NULL,
  reason_code     VARCHAR(32) NOT NULL,
  reason_text     VARCHAR(500) NULL,
  status          ENUM('pending','triaged','resolved','rejected') NOT NULL DEFAULT 'pending',
  priority        ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  case_id         BIGINT UNSIGNED NULL,
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  UNIQUE KEY uq_reports_once (reporter_id, reportable_type, reportable_id),
  KEY idx_reports_queue (status, priority, created_at),
  KEY idx_reports_target (reportable_type, reportable_id),
  CONSTRAINT fk_reports_reporter FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_reports_case FOREIGN KEY (case_id) REFERENCES moderation_cases(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

`reportable_type` memakai diskriminator aplikasi (bukan morph map Laravel default panjang): `comment`, `reading_list`, `user`.

```sql
CREATE TABLE moderation_cases (
  id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  case_code       VARCHAR(20) NOT NULL,
  subject_type    VARCHAR(32) NOT NULL,
  subject_id      BIGINT UNSIGNED NOT NULL,
  subject_owner_id BIGINT UNSIGNED NULL,
  status          ENUM('open','in_review','resolved','dismissed') NOT NULL DEFAULT 'open',
  priority        ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  assigned_to     BIGINT UNSIGNED NULL,
  reports_count   INT UNSIGNED NOT NULL DEFAULT 0,
  opened_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  closed_at       TIMESTAMP NULL,
  created_at      TIMESTAMP NULL,
  updated_at      TIMESTAMP NULL,
  UNIQUE KEY uq_cases_code (case_code),
  KEY idx_cases_active_target (subject_type, subject_id, status),
  KEY idx_cases_queue (status, priority, opened_at),
  KEY idx_cases_assignee (assigned_to, status),
  CONSTRAINT fk_cases_owner FOREIGN KEY (subject_owner_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_cases_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE moderation_actions (
  id                BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  case_id           BIGINT UNSIGNED NULL,
  moderator_id      BIGINT UNSIGNED NULL,
  action            ENUM('no_violation','warning','hide_content','delete_content',
                         'restrict_feature','suspend_account','reverse_action') NOT NULL,
  target_type       VARCHAR(32) NOT NULL,
  target_id         BIGINT UNSIGNED NOT NULL,
  target_owner_id   BIGINT UNSIGNED NULL,
  reason_code       VARCHAR(32) NOT NULL,
  reason_text       VARCHAR(1000) NOT NULL,
  target_snapshot   JSON NULL,
  previous_state    JSON NULL,
  new_state         JSON NULL,
  reversed_action_id BIGINT UNSIGNED NULL,
  restriction_id    BIGINT UNSIGNED NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_actions_case (case_id, created_at),
  KEY idx_actions_target (target_type, target_id, created_at),
  KEY idx_actions_moderator (moderator_id, created_at),
  CONSTRAINT fk_actions_case FOREIGN KEY (case_id) REFERENCES moderation_cases(id) ON DELETE SET NULL,
  CONSTRAINT fk_actions_moderator FOREIGN KEY (moderator_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_actions_reverse FOREIGN KEY (reversed_action_id) REFERENCES moderation_actions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Append-only ditegakkan di aplikasi: tidak ada endpoint update/delete; model memakai `$timestamps=false` (hanya `created_at`).

```sql
CREATE TABLE user_restrictions (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id             BIGINT UNSIGNED NOT NULL,
  type                ENUM('warning','comment','social_interaction','account_suspend') NOT NULL,
  reason_code         VARCHAR(32) NOT NULL,
  reason_text         VARCHAR(500) NULL,
  moderation_action_id BIGINT UNSIGNED NULL,
  imposed_by          BIGINT UNSIGNED NULL,
  starts_at           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ends_at             TIMESTAMP NULL,
  revoked_at          TIMESTAMP NULL,
  is_active           BOOLEAN NOT NULL DEFAULT TRUE,
  created_at          TIMESTAMP NULL,
  updated_at          TIMESTAMP NULL,
  KEY idx_restrictions_effective (user_id, is_active, ends_at),
  KEY idx_restrictions_type (type, is_active),
  CONSTRAINT fk_restrictions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_restrictions_action FOREIGN KEY (moderation_action_id) REFERENCES moderation_actions(id) ON DELETE SET NULL,
  CONSTRAINT fk_restrictions_imposer FOREIGN KEY (imposed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE moderation_appeals (
  id                  BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  moderation_action_id BIGINT UNSIGNED NOT NULL,
  user_id             BIGINT UNSIGNED NOT NULL,
  message             TEXT NOT NULL,
  status              ENUM('pending','accepted','rejected') NOT NULL DEFAULT 'pending',
  reviewed_by         BIGINT UNSIGNED NULL,
  reviewed_at         TIMESTAMP NULL,
  decision_note       VARCHAR(1000) NULL,
  created_at          TIMESTAMP NULL,
  updated_at          TIMESTAMP NULL,
  UNIQUE KEY uq_appeals_action_user (moderation_action_id, user_id),
  KEY idx_appeals_queue (status, created_at),
  CONSTRAINT fk_appeals_action FOREIGN KEY (moderation_action_id) REFERENCES moderation_actions(id) ON DELETE CASCADE,
  CONSTRAINT fk_appeals_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_appeals_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

---

## 8. DDL — Perubahan Tabel Existing

```sql
-- books: cache agregat rating (Fase 3)
ALTER TABLE books
  ADD COLUMN rating_avg DECIMAL(3,2) NOT NULL DEFAULT 0.00 AFTER stock,
  ADD COLUMN rating_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER rating_avg,
  ADD KEY idx_books_rating (rating_avg);

-- notifications: user-level + kategori + grouping + deep link (Fase 4)
ALTER TABLE notifications
  ADD COLUMN user_id BIGINT UNSIGNED NULL AFTER id,
  ADD COLUMN category VARCHAR(20) NOT NULL DEFAULT 'system' AFTER type,
  ADD COLUMN group_key VARCHAR(64) NULL AFTER category,
  ADD COLUMN deep_link VARCHAR(255) NULL AFTER data,
  ADD KEY idx_notifications_user_feed (user_id, category, is_read, created_at),
  ADD KEY idx_notifications_group (user_id, group_key),
  ADD CONSTRAINT fk_notifications_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

-- Tahap 4b (setelah backfill & kode dual-read):
ALTER TABLE notifications MODIFY member_id BIGINT UNSIGNED NULL;

-- notification_preferences: rekey ke user (expand)
ALTER TABLE notification_preferences
  ADD COLUMN user_id BIGINT UNSIGNED NULL AFTER member_id,
  ADD UNIQUE KEY uq_notif_pref_user (user_id),
  ADD CONSTRAINT fk_notif_pref_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

-- device_tokens: rekey ke user (expand)
ALTER TABLE device_tokens
  ADD COLUMN user_id BIGINT UNSIGNED NULL AFTER member_id,
  ADD KEY idx_device_tokens_user (user_id, is_active),
  ADD CONSTRAINT fk_device_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;

-- book_reviews: jejak migrasi (tanpa mengubah perilaku legacy)
ALTER TABLE book_reviews
  ADD COLUMN migrated_rating_id BIGINT UNSIGNED NULL,
  ADD COLUMN migrated_comment_id BIGINT UNSIGNED NULL;
```

Catatan MySQL: `MODIFY member_id ... NULL` memicu rebuild tabel pada versi tertentu. Untuk tabel notifikasi besar, lakukan pada jendela pemeliharaan (lihat `16` §8). Alternatif aman: **tidak** membuat `member_id` nullable, cukup isi `member_id` dengan member default (tidak disarankan) — ditolak karena Guest tidak punya member.

---

## 9. ERD

```mermaid
erDiagram
    users ||--|| user_profiles : "1:1 identitas sosial"
    users ||--|| user_privacy_settings : "1:1 privasi"
    users ||--o| members : "1:1 keanggotaan"
    users ||--o{ membership_applications : "mengajukan"
    users ||--o{ user_follows : "follower"
    users ||--o{ user_follows : "following"
    users ||--o{ follow_requests : "requester"
    users ||--o{ follow_requests : "target"
    users ||--o{ user_blocks : "blocker"
    users ||--o{ user_blocks : "blocked"
    users ||--o{ user_mutes : "muter"
    users ||--o{ user_mutes : "muted"
    users ||--o{ user_book_entries : "koleksi"
    users ||--o{ reading_lists : "membuat"
    users ||--o{ reading_list_follows : "mengikuti"
    users ||--o{ book_ratings : "memberi"
    users ||--o{ book_comments : "menulis"
    users ||--o{ comment_likes : "menyukai"
    users ||--o{ content_reports : "melaporkan"
    users ||--o{ user_restrictions : "dikenai"
    users ||--o{ moderation_appeals : "mengajukan"
    users ||--o{ notifications : "menerima"

    books ||--o{ user_book_entries : "dibaca"
    books ||--o{ reading_list_items : "dimasukkan"
    books ||--o{ book_ratings : "dinilai"
    books ||--o{ book_comments : "dikomentari"
    books ||--o{ book_copies : "memiliki eksemplar"

    reading_lists ||--o{ reading_list_items : "berisi"
    reading_lists ||--o{ reading_list_follows : "diikuti"

    book_comments ||--o{ book_comments : "balasan (1 tingkat)"
    book_comments ||--o{ comment_likes : "disukai"

    content_reports }o--|| moderation_cases : "dikelompokkan"
    moderation_cases ||--o{ moderation_actions : "menghasilkan"
    moderation_actions ||--o{ user_restrictions : "menetapkan"
    moderation_actions ||--o{ moderation_appeals : "dibanding"
    moderation_actions ||--o| moderation_actions : "reverse"

    members }o--|| membership_types : "tipe"
    members ||--o{ borrowings : "transaksi"
    borrowings }o--|| books : "judul"
    borrowings }o--o| book_copies : "eksemplar"
```

Cardinality penting:
- `users 1—1 user_profiles`, `1—1 user_privacy_settings` (dibuat lazy saat pertama dibutuhkan).
- `users 1—0..1 members` (guest belum punya).
- `user_follows` self-referencing many-to-many via dua FK.
- `book_comments.parent_id` self-referencing, kedalaman dijaga aplikasi = 1.
- `reading_lists.source_list_id` self-referencing untuk atribusi copy.

---

## 10. Integritas Data & Counter

| Aturan | Mekanisme | Catatan |
|---|---|---|
| Satu follow per pasangan | `UNIQUE(follower_id, following_id)` | Insert idempoten |
| Satu request per pasangan | `UNIQUE(requester_id, target_id)` | Reuse baris |
| Tidak follow diri sendiri | `CHECK` + validasi | |
| Tidak like ganda | `UNIQUE(comment_id, user_id)` | |
| Satu rating aktif per user/buku | `UNIQUE(book_id, user_id)` | `PUT` = upsert |
| Tidak ada buku ganda dalam list | `UNIQUE(reading_list_id, book_id)` | Batch menolak duplikat |
| Tidak ada laporan ganda | `UNIQUE(reporter_id, type, id)` | Idempoten |
| Satu banding per sanksi per user | `UNIQUE(moderation_action_id, user_id)` | |
| Rating valid | `CHECK` + service | kelipatan 0.5 |
| Balasan 1 tingkat | Service | `parent.parent_id IS NULL` |
| Integritas setelah user dihapus | `CASCADE` untuk data sosial; `SET NULL` untuk audit | Konten dianonimkan sebelum cascade bila kebijakan retensi berlaku |

### 10.1 Counter yang Di-cache

| Counter | Lokasi | Diperbarui | Reconcile |
|---|---|---|---|
| `user_follows` counts | `user_profiles.followers_count/following_count` (kolom tambahan) | transaksi follow/unfollow/block | command `social:recount-follows` harian |
| `reading_lists.items_count` | tabel list | add/remove item | `social:recount-lists` |
| `reading_lists.followers_count` | tabel list | follow/unfollow list | sama |
| `book_comments.liked_count` | komentar | like/unlike | `social:recount-likes` |
| `book_comments.replies_count` | komentar induk | tambah/hapus balasan | sama |
| `books.rating_avg/rating_count` | `books` | rating upsert/delete | `social:recount-ratings` |
| `user_profiles.books_read_count` | profil | transisi status `read` | `social:recount-reading` |

`user_profiles` menyimpan `followers_count`, `following_count`, `books_read_count`, dan `lists_count` (lihat DDL §3) agar statistik profil tidak perlu agregasi setiap request.

Setiap command reconcile bersifat idempoten dan mencatat selisih ke log; dijalankan terjadwal, bukan on-request.

---

## 11. Performa & Indeks

### 11.1 Query Patokan

| Query | Indeks yang dipakai | Target |
|---|---|---|
| Feed komentar buku (induk, terbaru) | `idx_comments_book (book_id, parent_id, status, created_at)` | < 120 ms (20 baris) |
| Balasan komentar | `idx_comments_parent` | < 60 ms |
| Profil publik by username | `uq_user_profiles_username` | < 10 ms |
| Followers paginasi | `idx_follows_following` | < 80 ms |
| Cek follow (viewer→owner) | `uq_follows_pair` | < 5 ms |
| Cek block dua arah | `uq_blocks_pair` + `idx_blocks_blocked` | < 5 ms |
| Koleksi user per status | `idx_entries_user_status` | < 100 ms |
| Item list berurutan | `idx_list_items_order` | < 50 ms |
| Antrean laporan | `idx_reports_queue` | < 100 ms |
| Distribusi rating | `idx_ratings_book_value` | < 80 ms |

### 11.2 Strategi

- **Pagination**: `page/per_page` (konsisten dengan `ApiResponse::paginatedResponse`); `per_page` maksimum 50. Untuk komentar sangat besar, sediakan `?cursor=` opsional pada fase 6.
- **Eager loading** wajib: `with(['user.profile:id,user_id,username,display_name,avatar_path'])`, `withCount` untuk counter turunan; **tidak** memanggil accessor per baris (N+1).
- **Counter transaksional** dengan `lockForUpdate()` pada baris induk saat update counter (mencegah lost update).
- **Cache** (Redis/file): summary profil dan rating per buku, TTL 60 detik, key memuat `privacy_epoch`; dihapus saat mutasi.
- **Tanpa denormalisasi teks**: `display_name`/`avatar` pada komentar tidak disalin; join ke profil. Alasan: perubahan profil harus konsisten (BR-39 analog).
- **Block filter** di query: `whereNotExists` pada `user_blocks` dua arah; untuk listing besar gunakan cache daftar blocked ID per viewer (TTL 60 detik).

---

## 12. Data Lifecycle

| Objek | Create | Update | Delete | Retensi |
|---|---|---|---|---|
| `user_profiles` | lazy saat profil dibuka | edit/username | cascade saat user dihapus | selama akun |
| `reading_lists` | member | meta/cover/visibilitas | soft delete | 90 hari setelah soft delete → purge job (opsional) |
| `reading_list_items` | pemilik | posisi/note | hard delete saat dihapus | selama list ada |
| `user_book_entries` | member | status/favorit | hard delete | selama akun |
| `book_ratings` | member | upsert | hard delete | selama akun |
| `book_comments` | member | edit | soft delete (penulis) / status removed (moderator) | konten moderasi disimpan via snapshot |
| `comment_likes` | member | — | hard delete | selama akun |
| `content_reports` | member | status | tidak dihapus | 365 hari |
| `moderation_cases` | sistem | status/assign | tidak dihapus | permanen |
| `moderation_actions` | moderator | — | tidak dihapus | permanen |
| `user_restrictions` | moderator | revoke | tidak dihapus | permanen (audit) |
| `moderation_appeals` | pengguna | review | tidak dihapus | permanen |
| `notifications` | sistem | read | hard delete | 180 hari |

---

## 13. Migrasi Data Legacy (ringkas — detail di `16`)

| Sumber | Tujuan | Aturan |
|---|---|---|
| `users.name` | `user_profiles.username`, `display_name` | slug unik + suffix |
| `users.photo` | `user_profiles.avatar_path` | hanya path relatif/lokal |
| `book_reviews.rating` | `book_ratings.rating` | int → decimal, `4 → 4.0` |
| `book_reviews.comment` | `book_comments.body` | status `visible`; spoiler false; `created_at` dipertahankan |
| `review_replies` | `book_comments` dengan `parent_id` | kedalaman 1 |
| `review_likes` | `comment_likes` | lewat pemetaan review→comment |
| `book_favorites` | `user_book_entries.is_favorite` | status default `want_to_read` |
| `book_reviews.is_reported` | `content_reports` | reporter = `member→user`; reason dari `report_reason` |
| `notifications` | `user_id` diisi dari `members.user_id`; `category='library'` | |
| `notification_preferences` | `user_id` diisi; `member_id` tetap | |
| `device_tokens` | `user_id` diisi | |

Semua backfill memakai batch `chunkById(500)` dalam transaksi per batch, idempoten (`insertOrIgnore`/`updateOrInsert`), dengan dry-run dan verifikasi hitung.
