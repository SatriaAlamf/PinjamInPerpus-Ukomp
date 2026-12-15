# 03 — KONTRAK API

Basis prefix: `/api` (Sanctum). Middleware sosial existing dipertahankan:
`social-enabled`, `social-member`, `throttle:social-read`, `throttle:social-follow`.
Semua respons membungkus format `ApiResponse` yang sudah dipakai proyek.

## 1. Endpoint Baru

### 1.1 Activity Feed (sosial) — **DITUNDA**

> Tidak ada tab Aktivitas sosial di rilis pertama. Aktivitas pembaca yang
> diikuti tampil sebagai section Beranda via `GET /mobile/social/home`
> (§1.2). Endpoint di bawah disiapkan bila nanti dibutuhkan halaman feed
> dedikasi bersama tabel `activity_events` (lihat 02 §2.1).

```
GET /mobile/social/activity/feed
  ?scope=following|community     (default: following; community = fallback publik)
  &verb=rated|reading|list|comment   (opsional, multi via koma)
  &cursor=...&limit=20
Auth: guest boleh scope=community (hanya visibility=public);
      login dapat scope=following (public + followers milik yang dia ikuti).

Response item:
{
  "id": 901,
  "actor": { "id": 12, "username": "alam", "name": "Alam", "avatar_url": "..." },
  "verb": "rated",
  "verb_label": "memberikan rating",
  "book": { "id": 55, "title": "...", "cover_url": "...", "author": "..." },
  "payload": { "rating_value": 4.5 },
  "created_at": "2026-12-05T10:00:00Z"
}

GET /mobile/social/activity/trending
  → { "most_commented": [BookCard...], "top_rated": [BookCard...],
      "newly_rated": [BookCard...] }   (cache 15 menit)
```

### 1.2 Home Aggregate (Beranda)

```
GET /mobile/social/home
Auth: opsional (anonymous dapat konten publik saja)

Response:
{
  "recommended":   [BookCard...],          // berdasar kategori favorit/rating sendiri
  "followed_activity": [ActivityItem...],  // 5 terbaru, kosong untuk anonymous
  "most_commented": [BookCard...],
  "top_rated":     [BookCard...],
  "continue":      [BookCard...]           // Currently Reading milik user (member)
}
```

### 1.3 Notifikasi (perluasan endpoint existing)

```
GET /mobile/notifications
  ?category=library|community|system
  &unread_only=1
  &cursor=...&limit=20

GET /mobile/notifications/counts
  → { "unread_count": 7,
      "library": 3, "community": 4, "system": 0 }   // untuk badge per tab

POST /mobile/notifications/{id}/read          (existing)
POST /mobile/notifications/read-all           (existing markAllAsRead)
DELETE /mobile/notifications/{id}             (existing)
DELETE /mobile/notifications/read             (existing clearRead)
```

Perubahan isi item notifikasi (server):

```json
{
  "id": 77,
  "category": "library",
  "type": "due_reminder",
  "action": "due_soon",
  "actor": null,
  "subject": { "type": "borrowing", "id": 331 },
  "thumbnail_url": null,
  "title": "Buku jatuh tempo 2 hari lagi",
  "message": "“Laskar Pelangi” jatuh tempo 7 Desember.",
  "deep_link": "pinjaminperpus://borrowing/331",
  "is_read": false,
  "created_at": "..."
}
```

### 1.4 Komentar + Badge Rating Penulis

```
GET /catalog/books/{book}/comments      (existing; respons DIPERKAYA)
  → tiap item komentar/balasan mendapat:
    "author_rating": { "value": 4.5 } | null
    // rating PENULIS KOMENTAR terhadap buku ini; null = belum menilai
```

Implementasi: eager-load rating penulis komentar untuk `book_id` terkait
(`BookRating::whereIn('user_id', $authorIds)->where('book_id', $bookId)`).
Tidak ada endpoint tambahan; badge digambar dari field ini.

## 2. Endpoint yang Dihapus

| Endpoint | Pengganti |
| --- | --- |
| `GET /books/{book}/reviews` | `GET /catalog/books/{book}/ratings` + `/comments` |
| Staff `GET /reviews`, `/reviews/reported`, `/reviews/{id}`, `DELETE /reviews/{id}`, `POST /reviews/{id}/unreport`, `/reviews/{id}/replies` | Moderasi via `content-reports` + `moderation-cases` existing |
| Staff `review-replies/*` (hide/unhide/destroy) | Moderasi komentar (`comment` moderation actions) |
| Route follow/unfollow ReadingList (bila ada) | — (fitur dihapus per konsep) |

## 3. Endpoint yang Diubah

| Endpoint | Perubahan |
| --- | --- |
| `GET /mobile/social/profiles/{username}` | Respons tab tetap `books, ratings, lists`; hapus field postingan/review bila tersisa; `lists` tanpa `is_followed` |
| `GET /mobile/social/search` | Respons terstruktur `{ books: [...], readers: [...] }` untuk Jelajah |
| `POST/PUT /ratings/{book}` | Tetap; pastikan validasi kelipatan 0,5 dan rentang 0,5–5 |
| `GET /mobile/notification-preferences` | Tetap; UI Android memetakan 4 grup (Community, Reading Activity, Library, System) |

## 4. Aturan Non-Fungsional API

1. **Privasi di server.** Semua endpoint profil/buku saya/rating/koleksi/aktivitas
   memakai `ResolvesSocialViewer` + `UserPrivacySettings`; blocked user melihat
   404-setara (bukan 403) agar profil tidak terkonfirmasi ada.
2. **Throttle.** Tulis sosial tetap `throttle:social-follow`; feed read
   `throttle:social-read`.
3. **Idempoten.** Like/unlike, follow/unfollow aman dipanggil ulang.
4. **Deep link kanonik** (dipakai notifikasi & aktivitas):
   - `pinjaminperpus://book/{id}`
   - `pinjaminperpus://book/{id}/comments`
   - `pinjaminperpus://book/{id}/rating` (buka popup rating)
   - `pinjaminperpus://profile/{username}`
   - `pinjaminperpus://relationships/requests`
   - `pinjaminperpus://borrowing/{id}`
   - `pinjaminperpus://list/{id}`
5. **Push FCM** payload menambah `actor`, `category`, `deep_link` agar badge dan
   kartu notifikasi sistem bisa dibangun tanpa round-trip tambahan.
