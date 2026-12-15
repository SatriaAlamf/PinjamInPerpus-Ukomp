# 09 — API CONTRACT

Status: **DESIGN ONLY.** Tidak ada route yang dibuat.

Semua endpoint baru mengikuti konvensi yang sudah dipakai `routes/api.php` dan `App\Traits\ApiResponse`.

---

## 1. Konvensi Umum

| Item | Aturan |
|---|---|
| Base URL | `/api` (mobile), `/api/community` (staff) |
| Auth | `Authorization: Bearer <sanctum token>` |
| Content-Type | `application/json`; upload memakai `multipart/form-data` |
| Sukses | `{ "success": true, "message": "...", "data": ... }` |
| Paginasi | `data` = array; `pagination` = `{current_page,last_page,per_page,total,from,to}` (existing `paginatedResponse`) |
| Error | `{ "success": false, "message": "...", "code": "...", "errors": {...}? , "meta": {...}? }` |
| Tanggal | ISO-8601 UTC (`2026-01-31T10:15:00Z`); tampilan lokal dilakukan klien |
| ID | integer untuk entitas internal; **username** untuk profil publik; **slug** untuk reading list publik |
| Enum | string lowercase snake_case (lihat §3) |
| Nullability | Field yang mungkin kosong selalu dikirim sebagai `null`, tidak dihilangkan (kecuali `meta` opsional) |
| `per_page` | default 20, maksimum 50; di atas maksimum → 422 |
| Sort | allowlist per endpoint (`recent`, `top`); nilai lain → 422 |

### 1.1 `code` error (stabil, dipakai klien)

`unauthenticated` (401), `account_inactive`, `membership_required`, `feature_restricted`, `forbidden_visibility` (403), `not_found` (404), `username_taken`, `request_not_pending` (409), `validation_error`, `reply_depth_exceeded`, `parent_deleted`, `list_item_duplicate`, `order_mismatch` (422), `rate_limited`, `username_cooldown` (429), `server_error` (500).

### 1.2 Capability payload (dikirim pada response profil)

```json
"capabilities": {
  "can_follow": true,
  "can_message": false,
  "can_create_list": false,
  "can_rate": false,
  "can_comment": false,
  "can_moderate": false,
  "membership_status": "guest",
  "restricted_until": null
}
```

`can_*` dihitung server (BR-02, restriksi, block) dan hanya untuk **UI hint**; server tetap memeriksa ulang.

---

## 2. Indeks Endpoint

### 2.1 Profil & Privasi (mobile)

| ID | Method | Path | Auth | Gate |
|---|---|---|---|---|
| P-01 | GET | `/api/mobile/social/profile/me` | ya | akun aktif |
| P-02 | PUT | `/api/mobile/social/profile` | ya | akun aktif |
| P-03 | PUT | `/api/mobile/social/profile/username` | ya | akun aktif |
| P-04 | POST | `/api/mobile/social/profile/avatar` | ya | akun aktif |
| P-05 | DELETE | `/api/mobile/social/profile/avatar` | ya | akun aktif |
| P-06 | GET | `/api/mobile/social/profiles/{username}` | opsional | visibility |
| P-07 | GET | `/api/mobile/social/privacy` | ya | owner |
| P-08 | PUT | `/api/mobile/social/privacy` | ya | owner |
| P-09 | GET | `/api/mobile/social/profiles/{username}/books` | opsional | collection visibility |
| P-10 | GET | `/api/mobile/social/profiles/{username}/lists` | opsional | list visibility |
| P-11 | GET | `/api/mobile/social/profiles/{username}/ratings` | opsional | ratings visibility |

### 2.2 Follow

| ID | Method | Path | Auth | Gate |
|---|---|---|---|---|
| F-01 | POST | `/api/mobile/social/profiles/{username}/follow` | ya | akun aktif |
| F-02 | DELETE | `/api/mobile/social/profiles/{username}/follow` | ya | akun aktif |
| F-03 | GET | `/api/mobile/social/profiles/{username}/followers` | opsional | followers visibility |
| F-04 | GET | `/api/mobile/social/profiles/{username}/following` | opsional | following visibility |
| F-05 | DELETE | `/api/mobile/social/profiles/me/followers/{user}` | ya | owner |
| F-06 | GET | `/api/mobile/social/follow-requests` | ya | target |
| F-07 | POST | `/api/mobile/social/follow-requests/{id}/accept` | ya | target |
| F-08 | POST | `/api/mobile/social/follow-requests/{id}/reject` | ya | target |
| F-09 | DELETE | `/api/mobile/social/follow-requests/{id}` | ya | requester |
| F-10 | GET | `/api/mobile/social/profiles/{username}/relationship` | ya | akun aktif |

### 2.3 Block & Mute

| ID | Method | Path |
|---|---|---|
| B-01 | GET | `/api/mobile/social/blocks` |
| B-02 | POST | `/api/mobile/social/blocks` |
| B-03 | DELETE | `/api/mobile/social/blocks/{user}` |
| M-01 | GET | `/api/mobile/social/mutes` |
| M-02 | POST | `/api/mobile/social/mutes` |
| M-03 | DELETE | `/api/mobile/social/mutes/{user}` |

### 2.4 Reading Collection

| ID | Method | Path | Auth | Gate |
|---|---|---|---|---|
| C-01 | GET | `/api/mobile/social/collection` | ya | akun aktif |
| C-02 | GET | `/api/mobile/social/collection/stats` | ya | akun aktif |
| C-03 | PUT | `/api/mobile/social/collection/{book}` | ya | Member |
| C-04 | DELETE | `/api/mobile/social/collection/{book}` | ya | Member |

### 2.5 Reading List

| ID | Method | Path | Auth | Gate |
|---|---|---|---|---|
| L-01 | GET | `/api/mobile/social/lists` | ya | akun aktif |
| L-02 | POST | `/api/mobile/social/lists` | ya | Member |
| L-03 | GET | `/api/mobile/social/lists/{list}` | opsional | visibility |
| L-04 | PUT | `/api/mobile/social/lists/{list}` | ya | owner |
| L-05 | DELETE | `/api/mobile/social/lists/{list}` | ya | owner |
| L-06 | POST | `/api/mobile/social/lists/{list}/cover` | ya | owner |
| L-07 | POST | `/api/mobile/social/lists/{list}/books` | ya | owner |
| L-08 | DELETE | `/api/mobile/social/lists/{list}/books/{book}` | ya | owner |
| L-09 | PUT | `/api/mobile/social/lists/{list}/books/order` | ya | owner |
| L-10 | POST | `/api/mobile/social/lists/{list}/follow` | ya | akun aktif + visibility + `allow_save` |
| L-11 | DELETE | `/api/mobile/social/lists/{list}/follow` | ya | akun aktif |
| L-12 | GET | `/api/mobile/social/lists/{list}/followers` | ya | owner |
| L-13 | POST | `/api/mobile/social/lists/{list}/copy` | ya | Member + `allow_copy` |
| L-14 | GET | `/api/mobile/social/lists/following` | ya | akun aktif |
| L-15 | GET | `/api/mobile/social/lists/discover` | opsional | public |

### 2.6 Rating

| ID | Method | Path | Auth | Gate |
|---|---|---|---|---|
| R-01 | GET | `/api/mobile/catalog/books/{book}/ratings` | opsional | visibility (rating publik) |
| R-02 | PUT | `/api/mobile/ratings/{book}` | ya | Member |
| R-03 | DELETE | `/api/mobile/ratings/{book}` | ya | Member |
| R-04 | GET | `/api/mobile/books/{book}/my-rating-comments` | ya | akun aktif |

### 2.7 Komentar

| ID | Method | Path | Auth | Gate |
|---|---|---|---|---|
| K-01 | GET | `/api/mobile/catalog/books/{book}/comments` | opsional | — |
| K-02 | POST | `/api/mobile/catalog/books/{book}/comments` | ya | Member |
| K-03 | GET | `/api/mobile/comments/{comment}/replies` | opsional | — |
| K-04 | POST | `/api/mobile/comments/{comment}/replies` | ya | Member |
| K-05 | PATCH | `/api/mobile/comments/{comment}` | ya | owner |
| K-06 | DELETE | `/api/mobile/comments/{comment}` | ya | owner |
| K-07 | POST | `/api/mobile/comments/{comment}/like` | ya | Member |
| K-08 | DELETE | `/api/mobile/comments/{comment}/like` | ya | Member |

### 2.8 Laporan, Banding, Restriksi

| ID | Method | Path | Auth |
|---|---|---|---|
| S-01 | POST | `/api/mobile/social/reports` | ya |
| S-02 | GET | `/api/mobile/social/reports/reasons` | opsional |
| S-03 | GET | `/api/mobile/social/restrictions/me` | ya |
| S-04 | GET | `/api/mobile/social/appeals` | ya |
| S-05 | POST | `/api/mobile/social/appeals` | ya |

### 2.9 Notifikasi (perluasan endpoint existing)

| ID | Method | Path | Perubahan |
|---|---|---|---|
| N-01 | GET | `/api/mobile/notifications` | tambah `category`, `group_key` pada item |
| N-02 | GET | `/api/mobile/notifications/unread-count` | tambah agregat per kategori |
| N-03 | POST | `/api/mobile/notifications/{notification}/read` | idempoten |
| N-04 | POST | `/api/mobile/notifications/read-all` | tambah `category` |
| N-05 | GET/PUT | `/api/member/notification-preferences` | tambah `categories` |

### 2.10 Staff — Komunitas

| ID | Method | Path | Permission |
|---|---|---|---|
| A-01 | GET | `/api/community/overview` | `community.view` |
| A-02 | GET | `/api/community/reports` | `community.reports.view` |
| A-03 | GET | `/api/community/reports/{report}` | `community.reports.view` |
| A-04 | POST | `/api/community/reports/{report}/assign` | `community.reports.assign` |
| A-05 | GET | `/api/community/cases` | `community.reports.view` |
| A-06 | GET | `/api/community/cases/{case}` | `community.reports.view` |
| A-07 | POST | `/api/community/cases/{case}/actions` | `community.content.moderate` / `community.users.restrict` |
| A-08 | POST | `/api/community/actions/{action}/reverse` | sesuai permission aksi asal |
| A-09 | GET | `/api/community/users` | `community.reports.view` |
| A-10 | GET | `/api/community/users/{user}` | `community.reports.view` |
| A-11 | POST | `/api/community/users/{user}/restrictions` | `community.users.restrict` |
| A-12 | DELETE | `/api/community/restrictions/{restriction}` | `community.users.restrict` |
| A-13 | POST | `/api/community/users/{user}/suspend` | `community.users.suspend` |
| A-14 | POST | `/api/community/users/{user}/unsuspend` | `community.users.suspend` |
| A-15 | GET | `/api/community/actions` | `community.history.view` |
| A-16 | GET | `/api/community/appeals` | `community.appeals.review` |
| A-17 | POST | `/api/community/appeals/{appeal}/decide` | `community.appeals.review` |
| A-18 | GET/PUT | `/api/community/settings` | `community.settings.manage` |
| A-19 | GET | `/api/community/comments` | `community.reports.view` |
| A-20 | GET | `/api/community/lists` | `community.reports.view` |

---

## 3. Enum

| Enum | Nilai |
|---|---|
| `visibility` | `public`, `unlisted`, `followers`, `private` |
| `profile_visibility` | `public`, `private` |
| `reading_status` | `currently_reading`, `want_to_read`, `read`, `paused`, `did_not_finish` |
| `follow_status` | `following`, `requested`, `not_following`, `self`, `blocked` |
| `request_status` | `pending`, `accepted`, `rejected`, `cancelled` |
| `report_status` | `pending`, `triaged`, `resolved`, `rejected` |
| `report_reason` | `spam`, `harassment`, `hate_speech`, `spoiler`, `misinformation`, `other` |
| `priority` | `low`, `normal`, `high`, `urgent` |
| `moderation_action` | `no_violation`, `warning`, `hide_content`, `delete_content`, `restrict_feature`, `suspend_account`, `reverse_action` |
| `restriction_type` | `warning`, `comment`, `social_interaction`, `account_suspend` |
| `notification_category` | `community`, `library`, `system` |

---

## 4. Profil

### P-01 `GET /api/mobile/social/profile/me`

Response `200`:

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "user_id": 42,
    "username": "budi.santoso",
    "display_name": "Budi Santoso",
    "bio": "Pembaca fiksi ilmiah.",
    "avatar_url": null,
    "profile_visibility": "public",
    "stats": { "books_read": 12, "followers": 34, "following": 28, "lists": 3 },
    "counts": { "collection": 41, "ratings": 20, "comments": 15 },
    "capabilities": {
      "can_create_list": true, "can_rate": true, "can_comment": true,
      "membership_status": "active", "restricted_until": null
    },
    "pending_follow_requests": 2,
    "unread_notifications": 5
  }
}
```

Profil & privacy dibuat lazy pada request ini (`ProfileService::ensureFor`).
Error: `401 unauthenticated`, `403 account_inactive`.

### P-02 `PUT /api/mobile/social/profile`

```json
{ "display_name": "Budi S.", "bio": "Pembaca fiksi ilmiah dan sejarah." }
```

| Field | Validasi |
|---|---|
| `display_name` | sometimes, string, 1–60, tidak kosong setelah trim |
| `bio` | sometimes, nullable, string, max 300, strip tag |

Response `200` dengan objek profil. Error `422 validation_error`.

### P-03 `PUT /api/mobile/social/profile/username`

```json
{ "username": "budi_s" }
```

| Aturan | Error |
|---|---|
| Regex BR-07 | `422 validation_error` (`errors.username`) |
| Reserved BR-09 | `422 validation_error` |
| Sudah dipakai | `409 username_taken` |
| Cooldown 30 hari | `429 username_cooldown` + `meta.next_allowed_at` |

Response: `{ "username": "budi_s", "username_changed_at": "..." }`.

### P-04 `POST /api/mobile/social/profile/avatar`

`multipart/form-data` field `avatar` (jpeg/png/webp, ≤2 MB, 128–2048 px). Respon: `{ "avatar_url": "/storage/avatars/ab12...webp" }`. Error `422` (`avatar_invalid`, `avatar_too_large`).

### P-05 `DELETE /api/mobile/social/profile/avatar` → `204`.

### P-06 `GET /api/mobile/social/profiles/{username}`

Auth opsional. Bila token dikirim, response menyertakan `relationship` dan `is_self`.

```json
{
  "data": {
    "username": "sari",
    "display_name": "Sari",
    "bio": "...",
    "avatar_url": "...",
    "is_self": false,
    "profile_visibility": "private",
    "relationship": {
      "status": "requested",
      "mutual": false,
      "followed_by": false,
      "muted": false,
      "blocked": false
    },
    "stats": { "books_read": 8, "followers": 120, "following": 40, "lists": 2, "borrow_count": 27 },
    "tabs": {
      "overview": true, "books": false, "lists": false, "ratings": false
    },
    "capabilities": { "can_follow": false, "can_create_list": false, "can_rate": false, "can_comment": false }
  }
}
```

`tabs.*` = apakah viewer boleh melihat isi tab (menghindari request 403 berulang). `borrow_count` = agregat (BR-27). **Tidak ada** field pinjaman individual.

Error: `404 not_found` (tidak ada **atau** diblokir).

### P-07 / P-08 Privasi

`GET /api/mobile/social/privacy`:

```json
{ "data": {
  "profile_visibility": "public",
  "collection_visibility": "followers",
  "ratings_visibility": "followers",
  "followers_list_visibility": "public",
  "following_list_visibility": "public",
  "lists_default_visibility": "public",
  "allow_mentions": true,
  "hide_from_search": false
}}
```

`PUT` menerima subset field di atas (sometimes). Validasi allowlist enum per field; kombinasi tidak sah → 422. Menaikkan `privacy_epoch` dan menghapus cache.

### P-09/P-10/P-11 Tab Profil

| Endpoint | Query | Response |
|---|---|---|
| `/profiles/{username}/books` | `status`, `favorite=1`, `page` | `data[]` entri koleksi + `book{id,title,author,cover}` + `pagination` |
| `/profiles/{username}/lists` | `page` | `data[]` list ringkas (`slug,title,visibility,items_count,followers_count,cover_urls[]`) |
| `/profiles/{username}/ratings` | `page` | `data[]` `{book, rating, updated_at}` |

Semua tunduk pada visibility + block; `403 forbidden_visibility` bila tab tidak boleh diakses (`404` bila profil privat & bukan follower).

---

## 5. Follow

### F-01 `POST /api/mobile/social/profiles/{username}/follow`

Response `200` (idempoten):

```json
{ "data": { "status": "following", "followers_count": 35, "mutual": false } }
```

Response `202` (profil privat):

```json
{ "data": { "status": "requested", "request_id": 11 } }
```

Error: `404 not_found` (blocked/suspended/tidak ada), `429 rate_limited`.

### F-02 `DELETE .../follow` → `200 { "data": { "status": "not_following", "followers_count": 34 } }`.

### F-03/F-04 Followers & Following

Query: `q` (username/display_name, min 2), `page`, `per_page`, filter `mutual=1`, `not_following_back=1` (khusus following).

```json
{
  "data": [
    { "user_id": 7, "username": "rina", "display_name": "Rina",
      "avatar_url": "...", "mutual": true, "followed_by": true,
      "following": true, "is_self": false }
  ],
  "pagination": { "...": "..." }
}
```

Aturan: hanya menampilkan baris yang bukan blocked; pemilik melihat tombol remove; followers list hanya bila `followers_list_visibility` mengizinkan.

### F-05 `DELETE /api/mobile/social/profiles/me/followers/{user}` → `204`. Error `404` bila bukan follower.

### F-06 `GET /api/mobile/social/follow-requests?page=`

```json
{ "data": [ { "request_id": 11, "username": "dian", "display_name": "Dian",
  "avatar_url": null, "mutual": false, "requested_at": "..." } ], "pagination": {...} }
```

### F-07/F-08/F-09

| Endpoint | Response | Error |
|---|---|---|
| accept | `{ "status": "accepted", "follow": {...} }` | `409 request_not_pending`, `404` |
| reject | `{ "status": "rejected" }` | `409 request_not_pending` |
| cancel | `204` | `404` (bukan peminta), `409` |

### F-10 `GET .../relationship` → `{ "data": { "status": "following", "mutual": true, "muted": false, "blocked": false, "can_follow": false } }`.

---

## 6. Block & Mute

| Endpoint | Body | Response | Aturan |
|---|---|---|---|
| B-01 `GET /blocks` | — | daftar user diblokir (`user_id, username, display_name, blocked_at`) | paginasi |
| B-02 `POST /blocks` | `{ "username": "rina" }` atau `{ "user_id": 7 }` | `{ "blocked": true, "removed_follow": true }` | tidak boleh self (422), idempoten |
| B-03 `DELETE /blocks/{user}` | — | `204` | tidak memulihkan follow |
| M-01 `GET /mutes` | — | daftar mute | paginasi |
| M-02 `POST /mutes` | `{ "username": "rina" }` | `{ "muted": true }` | idempoten; tidak memberi tahu target |
| M-03 `DELETE /mutes/{user}` | — | `204` | |

Block memicu: hapus `user_follows` dua arah, cancel `follow_requests` dua arah, hapus mute dua arah, invalidasi cache, audit `profile.block.created`.

---

## 7. Reading Collection

### C-01 `GET /api/mobile/social/collection?status=read&favorite=1&page=1`

```json
{
  "data": [
    { "book": { "id": 12, "title": "Bumi Manusia", "author": "Pramoedya",
                "cover_url": "...", "average_rating": 4.6 },
      "status": "read", "is_favorite": true,
      "started_at": "2026-01-02T00:00:00Z", "finished_at": "2026-01-20T00:00:00Z",
      "updated_at": "2026-01-20T09:00:00Z" }
  ],
  "pagination": { "current_page": 1, "last_page": 3, "per_page": 20, "total": 41 },
  "meta": { "status": "read", "favorite": true }
}
```

`status` mengikuti `reading_status`; `favorite=1` memfilter `is_favorite`. Error `422` untuk status tidak dikenal.

### C-02 `GET /api/mobile/social/collection/stats`

```json
{ "data": {
  "currently_reading": 2, "want_to_read": 9, "read": 12,
  "paused": 1, "did_not_finish": 2, "favorites": 6, "total": 26
}}
```

### C-03 `PUT /api/mobile/social/collection/{book}`

Body: `{ "status": "currently_reading", "is_favorite": false }` (`status` required, `is_favorite` sometimes).

| Aturan | Error |
|---|---|
| Member aktif | `403 membership_required` |
| Buku ada | `404 not_found` |
| Status valid | `422 validation_error` |
| Upsert unik | idempoten, `200` |

Response: entri lengkap + `stats` terbaru.

### C-04 `DELETE /api/mobile/social/collection/{book}` → `204` (idempoten: hapus yang tidak ada → `204`).

---

## 8. Reading List

### L-01 `GET /api/mobile/social/lists` — list milik sendiri, termasuk `private`.

### L-02 `POST /api/mobile/social/lists`

```json
{ "title": "Fiksi Indonesia Wajib Baca", "description": "Sepuluh buku...",
  "visibility": "public", "allow_comments": true, "allow_copy": true, "allow_save": true }
```

| Field | Validasi |
|---|---|
| `title` | required, 3–120 |
| `description` | nullable, max 1000 |
| `visibility` | required, enum; default dari `lists_default_visibility` bila tidak dikirim |
| `allow_*` | boolean, default true |

Response `201`:

```json
{ "data": { "id": 5, "slug": "k3m9x2ab7q", "title": "...", "visibility": "public",
  "items_count": 0, "followers_count": 0, "cover_urls": [], "is_owner": true } }
```

### L-03 `GET /api/mobile/social/lists/{list}`

Path menerima `id` atau `slug`. Response:

```json
{ "data": {
  "id": 5, "slug": "k3m9x2ab7q", "title": "...", "description": "...",
  "visibility": "public", "allow_comments": true, "allow_copy": true, "allow_save": true,
  "owner": { "username": "budi", "display_name": "Budi", "avatar_url": null },
  "items_count": 10, "followers_count": 4,
  "is_owner": false, "is_following": true, "can_copy": true,
  "cover_urls": ["...", "..."],
  "items": [ { "position": 0, "note": null,
               "book": { "id": 12, "title": "Bumi Manusia", "author": "Pramoedya", "cover_url": "..." } } ]
}}
```

`items` dibatasi 50 per halaman bila > 50 (`?items_page=`).
Error: `403 forbidden_visibility`, `404 not_found` (privat/blocked/soft-deleted).

### L-04/L-05/L-06

| Endpoint | Body | Response |
|---|---|---|
| L-04 `PUT /lists/{list}` | title, description, visibility, allow_* | objek list |
| L-05 `DELETE` | — | `204` (soft delete + hapus follow) |
| L-06 `POST /cover` | multipart `cover` | `{ "cover_url": "...", "cover_mode": "custom" }` |

Mengubah `visibility` ke `private` tidak menghapus follower list, tetapi semua akses berikutnya 403.

### L-07 `POST /api/mobile/social/lists/{list}/books`

```json
{ "book_ids": [12, 19, 27] }
```

```json
{ "data": { "added": 2, "skipped": [19], "items_count": 12,
  "items": [ { "position": 10, "book": { "...": "..." } } ] } }
```

Aturan: hanya owner; duplikat di-skip (bukan error); buku harus ada (`404` bila salah satu tidak ada dan `strict=true` dikirim); `position` melanjutkan urutan.

### L-08 `DELETE /lists/{list}/books/{book}` → `200 { "items_count": 11 }` (reindex).

### L-09 `PUT /lists/{list}/books/order`

```json
{ "items": [ { "book_id": 27, "position": 0 }, { "book_id": 12, "position": 1 } ] }
```

Validasi: himpunan `book_id` = isi list saat ini (tanpa duplikat), `position` 0..n-1. Error `422 order_mismatch` bila tidak sama.

### L-10/L-11 Follow List

| Endpoint | Prasyarat | Response |
|---|---|---|
| L-10 | visibility mengizinkan; `allow_save=true`; bukan owner | `{ "following": true, "followers_count": 5 }` |
| L-11 | — | `204` |

Guest boleh L-10 untuk list `public`/`unlisted`; `followers` mensyaratkan follower pemilik. Error `403 forbidden_visibility`, `403 membership_required` (bila `followers` dan Guest), `404`.

### L-12 `GET /lists/{list}/followers` — owner only; `403 forbidden_visibility` untuk non-owner.

### L-13 `POST /lists/{list}/copy`

```json
{ "data": { "id": 9, "slug": "a1b2c3d4e5", "title": "Fiksi Indonesia Wajib Baca (salinan)",
  "visibility": "private", "items_count": 10, "source_list_id": 5 } }
```

Error: `403 membership_required`, `403 forbidden_visibility` (`allow_copy=false`), `404`.

### L-14 `GET /api/mobile/social/lists/following` — daftar list yang saya ikuti; list yang kini private tetap muncul dengan status `access_revoked=true` (klien menampilkan "tidak lagi tersedia").

### L-15 `GET /api/mobile/social/lists/discover?page=` — hanya `public`, kecuali list dari profil `private` (tidak pernah muncul).

---

## 9. Rating

### R-01 `GET /api/mobile/catalog/books/{book}/ratings`

```json
{ "data": {
  "average_rating": 4.3, "ratings_count": 57,
  "distribution": { "0.5": 1, "1.0": 2, "2.0": 3, "2.5": 4, "3.0": 8,
                    "3.5": 9, "4.0": 14, "4.5": 10, "5.0": 6 },
  "my_rating": 3.5,
  "can_rate": true
}}
```

Tidak memuat daftar pemberi rating (privasi). Error `404` bila buku tidak ada.

### R-02 `PUT /api/mobile/ratings/{book}`

> **Canonical path** (ADR-SR-021): mengikuti kontrak yang sudah dipakai Android WIP. Endpoint alternatif `/api/mobile/catalog/books/{book}/rating` **tidak** didaftarkan agar tidak ada dua jalur.

Body `{ "rating": 4.5 }` — required, numeric, 0.5–5, kelipatan 0.5.

Response `200` (sama dengan R-01, dengan `my_rating` terbaru).
Error: `403 membership_required`, `422 validation_error`, `429 rate_limited`.

### R-03 `DELETE /api/mobile/ratings/{book}` → `200` dengan summary (`my_rating = null`), idempoten.

### R-04 `GET /api/mobile/books/{book}/my-rating-comments`

Ringkasan milik sendiri untuk satu buku (dipakai Android saat membuka detail):

```json
{ "data": {
  "my_rating": 3.5,
  "can_rate": true,
  "my_comment_count": 1,
  "rating_eligible": true
}}
```

`rating_eligible` dihitung dari BR-02 (membership) — **bukan** dari riwayat pinjam (BR-32).

---

## 10. Komentar

### K-01 `GET /api/mobile/catalog/books/{book}/comments?sort=recent|top&page=1`

```json
{ "data": [
  { "id": 91, "body": "Buku ini mengubah cara saya...", "is_spoiler": false,
    "status": "visible", "liked_count": 4, "replies_count": 2,
    "liked_by_me": false, "is_mine": false, "edited_at": null,
    "created_at": "2026-02-01T08:00:00Z",
    "author": { "user_id": 7, "username": "rina", "display_name": "Rina",
                "avatar_url": "...", "badge_rating": 4.5 },
    "replies_preview": [ { "id": 95, "body": "Setuju!", "author": { "...": "..." } } ] }
], "pagination": {...}, "meta": { "total_comments": 33, "sort": "recent" } }
```

Aturan: hanya komentar induk (`parent_id IS NULL`) + maksimum 3 balasan; `replies_count` untuk sisanya. Komentar `hidden` hanya tampil bagi penulis (dengan `status: "hidden"`) dan moderator (endpoint staff).

### K-02 `POST /api/mobile/catalog/books/{book}/comments`

```json
{ "body": "Komentar...", "is_spoiler": false }
```

| Field | Validasi |
|---|---|
| `body` | required, string, 1–2000 setelah trim, tanpa HTML |
| `is_spoiler` | boolean, default false |

Response `201` objek komentar (termasuk `author.badge_rating`).
Error: `403 membership_required`, `403 feature_restricted` (dengan `meta.ends_at`), `422 validation_error`, `429`.

### K-03 `GET /api/mobile/comments/{comment}/replies?page=1` — balasan (urut `created_at asc`), `404` bila induk bukan induk / dihapus.

### K-04 `POST /api/mobile/comments/{comment}/replies` — body sama; `422 reply_depth_exceeded` bila induk adalah balasan; `422 parent_deleted` bila induk terhapus.

### K-05 `PATCH /api/mobile/comments/{comment}`

`{ "body": "...", "is_spoiler": true }` — owner only. `403` bila bukan owner; `409/403` bila komentar `hidden`/`removed` (tidak dapat diedit). Mengisi `edited_at`.

### K-06 `DELETE /api/mobile/comments/{comment}`

Owner only → soft delete. Bila punya balasan: `200 { "tombstone": true }`; bila tidak: `204`.

### K-07/K-08 Like

| Endpoint | Response |
|---|---|
| K-07 `POST .../like` | `{ "liked": true, "liked_count": 5 }` (idempoten) |
| K-08 `DELETE .../like` | `{ "liked": false, "liked_count": 4 }` |

Error: `403 membership_required`, `404` (hidden/removed/blocked), `429`.

---

## 11. Laporan, Banding, Restriksi

### S-01 `POST /api/mobile/social/reports`

```json
{ "reportable_type": "comment", "reportable_id": 91,
  "reason_code": "harassment", "reason_text": "Komentar menyerang penulis." }
```

| Field | Validasi |
|---|---|
| `reportable_type` | required, in `comment,reading_list,user` |
| `reportable_id` | required, integer, objek harus ada & bukan milik sendiri |
| `reason_code` | required, enum `report_reason` |
| `reason_text` | nullable, max 500 (wajib bila `other`) |

Response `201`: `{ "report_id": 21, "status": "pending" }`. Duplikat → `200` dengan `report_id` sama.
Error: `403 membership_required`, `422 validation_error`, `429 rate_limited`.

### S-02 `GET /api/mobile/social/reports/reasons` — daftar alasan (label bahasa Indonesia) agar klien tidak hardcode.

### S-03 `GET /api/mobile/social/restrictions/me`

```json
{ "data": [ { "type": "comment", "reason_code": "spam",
  "starts_at": "...", "ends_at": "...", "is_active": true,
  "appealable": true } ] }
```

### S-04 `GET /api/mobile/social/appeals` — riwayat banding milik sendiri + status.

### S-05 `POST /api/mobile/social/appeals`

```json
{ "moderation_action_id": 33, "message": "Saya tidak melakukan spam; ini kutipan." }
```

Aturan: hanya untuk aksi `warning`/`restrict_feature`/`suspend_account`; maksimum 1 banding aktif per aksi (`409 appeal_exists`); `403` bila aksi bukan milik pengguna.
Response `201`: `{ "appeal_id": 4, "status": "pending" }`.

---

## 12. Notifikasi (Perluasan)

### N-01 `GET /api/mobile/notifications?category=community&page=1`

Item:

```json
{ "id": 301, "title": "Follower baru", "message": "rina mulai mengikuti Anda.",
  "type": "community_follow", "category": "community",
  "is_read": false, "created_at": "...",
  "deep_link": "pinjamin://profiles/rina",
  "group_key": "follow:42",
  "data": { "actor_username": "rina" } }
```

`category` opsional (`community|library|system`; tanpa parameter = semua). Item dengan `group_key` sama di-collapse di klien.

### N-02 `GET /api/mobile/notifications/unread-count`

```json
{ "data": { "total": 5, "community": 3, "library": 2, "system": 0 } }
```

### N-03/N-04

`POST /{notification}/read` → `200 { "is_read": true }` (idempoten; hanya milik sendiri, selain itu 404).
`POST /read-all?category=` → `{ "updated": 5 }`.

### N-05 `GET/PUT /api/member/notification-preferences`

```json
{ "data": {
  "channels": { "in_app": true, "push": true, "email": false },
  "categories": {
    "community": { "in_app": true, "push": true, "email": false },
    "library":   { "in_app": true, "push": true, "email": true },
    "system":    { "in_app": true, "push": false, "email": true }
  },
  "quiet_hours": { "start": "22:00", "end": "06:00" },
  "time_zone": "Asia/Jakarta"
}}
```

`PUT` menerima subset; nilai `email` untuk `community` default false (tidak membanjiri email).

---

## 13. Staff — Komunitas

### A-01 `GET /api/community/overview`

```json
{ "data": {
  "reports": { "new": 7, "pending": 12, "in_review": 3, "resolved_today": 5 },
  "cases": { "open": 9, "resolved_today": 4 },
  "content": { "hidden_comments": 6, "removed_comments": 2, "hidden_lists": 1 },
  "users": { "restricted_active": 3, "suspended": 1 },
  "moderation": { "actions_today": 11, "actions_7d": 54, "avg_resolution_hours": 6.4 }
}}
```

Semua angka berasal dari query tabel moderasi (tidak ada metrik karangan).

### A-02 `GET /api/community/reports?status=pending&priority=high&type=comment&q=&page=1`

Item: `report_id, reportable_type, preview (120 char), reporter{username,display_name}, reason_code, priority, status, created_at, case_id`.
**Catatan:** `reporter` dikirim ke staf (bukan ke publik/terlapor).

### A-03 `GET /api/community/reports/{report}`

```json
{ "data": {
  "report": { "id": 21, "reason_code": "harassment", "reason_text": "...",
              "status": "pending", "priority": "high", "created_at": "..." },
  "reporter": { "username": "rina", "display_name": "Rina" },
  "target": { "type": "comment", "id": 91,
              "snapshot": { "body": "...", "status": "visible" },
              "author": { "username": "budi", "display_name": "Budi", "account_status": "active" } },
  "history": [ { "action": "hide_content", "by": "mod1", "at": "..." } ],
  "stats": { "reports_same_target": 3, "author_prior_actions": 1 }
}}
```

Tidak memuat `nik`, alamat, denda, pinjaman.

### A-04 `POST /api/community/reports/{report}/assign` — body `{ "assignee_id": 12 }` → `{ "assigned_to": 12 }`.

### A-05 `GET /api/community/cases?status=open&assigned_to=me`

### A-06 `GET /api/community/cases/{case}` — ringkasan kasus + daftar laporan + aksi sebelumnya.

### A-07 `POST /api/community/cases/{case}/actions`

```json
{ "action": "hide_content", "reason_code": "harassment",
  "reason_text": "Komentar menyerang penulis lain.",
  "notify_owner": true }
```

| Action | Efek | Permission |
|---|---|---|
| `no_violation` | case `dismissed`, laporan `rejected` | `community.content.moderate` |
| `warning` | `user_restrictions(type=warning)` + notifikasi | `community.users.restrict` |
| `hide_content` | `book_comments.status=hidden` / `reading_lists.visibility=private` | `community.content.moderate` |
| `delete_content` | soft delete/`removed` + snapshot | `community.content.moderate` |
| `restrict_feature` | `user_restrictions(type=comment|social_interaction, ends_at)` | `community.users.restrict` |
| `suspend_account` | `users.status=suspended` + `restriction(account_suspend)` | `community.users.suspend` |
| `reverse_action` | lihat A-08 | sesuai aksi asal |

Body tambahan: `duration_days` (untuk warning/restrict/suspend; 1–365; default 7/30).
Response `201`: objek `moderation_action`.

Error: `403` (permission), `409 case_closed`, `422 validation_error`.

### A-08 `POST /api/community/actions/{action}/reverse`

Body `{ "reason_text": "..." }` → aksi baru `reverse_action` yang merujuk asal, mengembalikan state (`previous_state`), mencabut restriksi terkait (`revoked_at`), dan mengaktifkan kembali akun bila suspend. Error `409 already_reversed`.

### A-09 `GET /api/community/users?q=&status=` — pencarian pengguna (username/display name). Field: `user_id, username, display_name, account_status, membership_status, restrictions_active, moderation_actions_count, joined_at`.

### A-10 `GET /api/community/users/{user}` — profil ringkas + riwayat aksi + laporan terkait. Tanpa data sensitif.

### A-11 `POST /api/community/users/{user}/restrictions`

```json
{ "type": "comment", "duration_days": 7, "reason_code": "spam", "reason_text": "..." }
```

### A-12 `DELETE /api/community/restrictions/{restriction}` — revoke (bukan hapus); `revoked_at` diisi + audit.

### A-13 `POST /api/community/users/{user}/suspend`

```json
{ "duration_days": 30, "reason_code": "harassment", "reason_text": "..." }
```

Menyetel `users.status='suspended'`, membuat `user_restrictions(type=account_suspend)`. Token tidak dicabut — middleware menolak, sehingga mudah dipulihkan. Error `403` tanpa `community.users.suspend`, `409 already_suspended`.

### A-14 `POST /api/community/users/{user}/unsuspend` → `users.status='active'`, `revoked_at` restriksi suspend.

### A-15 `GET /api/community/actions?moderator_id=&target_type=&from=&to=&page=1` — riwayat append-only.

### A-16 `GET /api/community/appeals?status=pending`

### A-17 `POST /api/community/appeals/{appeal}/decide`

```json
{ "decision": "accepted", "decision_note": "Kutipan, bukan serangan." }
```

`accepted` → buat `reverse_action` + cabut restriksi + notifikasi; `rejected` → notifikasi penolakan. Error `409 already_decided`.

### A-18 `GET/PUT /api/community/settings`

Key yang dipakai (tabel `settings`, prefix `community.`): `community.comment_max_length`, `community.auto_priority_threshold`, `community.default_restriction_days`, `community.max_links_in_comment`, `community.blocked_words` (JSON), `community.appeals_enabled`.

### A-19 `GET /api/community/comments?status=hidden&q=&page=1` — daftar konten untuk audit manual.
### A-20 `GET /api/community/lists?visibility=&status=&page=1` — daftar reading list untuk audit.

---

## 14. Perubahan pada Endpoint Existing

| Endpoint existing | Perubahan | Kompatibilitas |
|---|---|---|
| `GET /api/mobile/catalog/books/{book}` | tambah `rating_summary` (dari `book_ratings` setelah Fase 3) | field lama tetap |
| `GET /api/mobile/catalog/books/{book}/reviews` | tetap; menambahkan `deprecated: true` pada respons setelah Fase 3 | tidak merusak klien |
| `POST/GET/DELETE /api/mobile/reviews/*` | tetap sampai Fase 6; setelahnya memetakan ke komentar/rating baru | jadwal di `14` |
| `GET /api/mobile/favorites/*` | tetap; menulis juga `user_book_entries` | dual-write |
| `GET /api/mobile/notifications*` | tambah field `category`, `group_key`, `deep_link` | field lama tetap |
| `GET/PUT /api/member/notification-preferences` | tambah `categories`; field lama tetap | |
| `GET /api/mobile/profile` (member) | tetap; **tidak** memuat data sosial | Android beralih ke P-01 |

---

## 15. Deep Link Contract

Format: `pinjamin://<resource>/<identifier>[?params]`

| Resource | Contoh | Screen Android |
|---|---|---|
| profile | `pinjamin://profiles/rina` | `PublicProfileScreen` |
| followers | `pinjamin://profiles/me/followers` | `FollowersScreen` |
| book comment | `pinjamin://books/12/comments/91` | `BookDetailScreen(12, tab=komentar, highlight=91)` |
| reading list | `pinjamin://lists/k3m9x2ab7q` | `ReadingListDetailScreen` |
| notification center | `pinjamin://notifications?category=community` | `NotificationScreen` |
| moderation notice | `pinjamin://moderation/notice/33` | `ModerationNoticeScreen` |

Aturan: link **tidak** memuat data sensitif; setiap pembukaan memicu fetch endpoint objek dan dapat gagal 404 secara aman.

---

## 16. Pemetaan ke Klien

### 16.1 Android

| DTO (Kotlin) | Endpoint | Catatan |
|---|---|---|
| `SocialProfileResponse` | P-01/P-06 | `badge_rating` memakai `Double?` |
| `FollowResultResponse` | F-01/F-02 | `status` string enum |
| `FollowUserItem` | F-03/F-04/F-06 | `mutual`, `following`, `is_self` |
| `CollectionEntry` | C-01 | nested `book` |
| `ReadingListSummary/Detail` | L-01..L-15 | `items` list |
| `BookRatingSummary` | R-01..R-04 | `distribution` map string→int |
| `CommentItem` | K-01..K-08 | `author.badge_rating: Double?` |
| `NotificationItem` | N-01 | + `category`, `deep_link`, `group_key` |

### 16.2 Web

| Service (`src/services/*.ts`) | Endpoint |
|---|---|
| `communityService.ts` (baru) | A-01..A-20 |
| `notificationService.ts` (perluas) | N-01..N-04 |

Web memakai `axios` existing dengan `Authorization` dari `localStorage`; error 403/404 ditampilkan sebagai state halaman, bukan redirect (pola `api.ts` dipertahankan).

---

## 17. Pencarian Pengguna (ADR-SR-023)

Ditambahkan setelah Gate G-1 karena tanpa pencarian, fitur follow tidak dapat dipakai dari UI (daftar pengikut kosong pada akun baru).

| Kode | Method | Path | Auth | Rate limit |
|---|---|---|---|---|
| U-01 | GET | `/api/mobile/social/search/users?q={term}&page={n}` | Bearer (Guest/Member) | `social-read` |

**Aturan:**
- `q` wajib, 2–50 karakter; selain itu 422.
- Mencocokkan `username` atau `display_name` (case-insensitive, substring).
- Dikecualikan: diri sendiri, akun `status != active`, pengguna dengan `hide_from_search = true`, dan blokir dua arah.
- Urutan: username yang sama persis lebih dulu, lalu `followers_count` desc, lalu username.
- Respons memakai bentuk paginasi standar + `UserSummaryResource` (`user_id`, `username`, `display_name`, `avatar_url`, `mutual`, `following`, `followed_by`, `is_self`, `is_muted`).
- Profil privat **tetap muncul** di hasil (username bukan rahasia); isi profilnya tetap 404 sampai diikuti.
