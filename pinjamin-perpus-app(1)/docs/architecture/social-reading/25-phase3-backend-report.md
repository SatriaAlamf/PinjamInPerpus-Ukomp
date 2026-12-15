# Phase 3 — Laporan Implementasi: Rating & Komentar

> Status: **backend dan Android selesai** (lihat §7).
> Verifikasi: suite backend **422 lulus, 1 skipped, 1.600 assertion**.

---

## 1. Migrasi (4)

| Migration | Isi |
|---|---|
| `2026_12_02_120012_reconcile_book_ratings_and_comments_schema` | Rekonsiliasi schema drift WIP (ADR-SR-022) |
| `120013_add_rating_aggregates_to_books` | `books.rating_avg`, `books.rating_count` + index |
| `120014_add_migration_trace_to_book_reviews` | `migrated_rating_id`, `migrated_comment_id` |
| `120015_backfill_legacy_reviews_into_ratings_and_comments` | Backfill review/reply/like lama + recount agregat |

### Rekonsiliasi (ADR-SR-022)

Kondisi dev: `book_ratings` dan `book_comments` sudah ada dengan skema WIP (`member_id`, `book_rating_id`), 0 baris, tanpa record migration.

Alur migration:
1. Tabel komentar WIP dilepas lebih dulu (FK `book_rating_id` → `book_ratings`).
2. `book_ratings`: bila belum ada → buat final; bila sudah final → lewati; bila skema lama dan **kosong** → drop & buat ulang; bila **berisi data** → **exception** dengan instruksi jalur alter manual.
3. `book_comments` dan `comment_likes` dibuat final bila belum ada.

Berhasil dijalankan di MySQL dev; skema akhir: `book_comments(id, book_id, user_id, parent_id, body, is_spoiler, status, liked_count, replies_count, edited_at, deleted_at, ...)`.

## 2. Model

`BookRating`, `BookComment` (SoftDeletes, relasi book/user/parent/replies/likes), `CommentLike`.

## 3. Service

- **`RatingService`** — `summary` (rata-rata, jumlah, distribusi 0.5–5, `my_rating`, `can_rate`), `upsert` (updateOrCreate + recount), `remove`, `mySummary` (my_rating, can_rate, my_comment_count, rating_eligible), `recount` ke `books.rating_avg/count`.
- **`CommentService`** — `paginateThreads` (hanya induk, `sort=recent|top`, sembunyikan `hidden` kecuali penulis, sembunyikan komentar pengguna terblokir), `presentMany`/`presentOne` dengan batch badge rating (tanpa N+1) dan `replies_preview` maks 3, `store`, `storeReply` (maks 1 level, induk terhapus → 422), `update` (owner, isi `edited_at`), `delete` (tombstone bila ada balasan), `like`/`unlike` idempoten, `paginateReplies`.

## 4. Endpoint (12 baru)

| Kode | Path |
|---|---|
| R-01 | `GET /api/mobile/catalog/books/{book}/ratings` (publik, `my_rating` bila token) |
| R-02 | `PUT /api/mobile/ratings/{book}` (Member) |
| R-03 | `DELETE /api/mobile/ratings/{book}` (Member, idempoten) |
| R-04 | `GET /api/mobile/books/{book}/my-rating-comments` |
| K-01 | `GET /api/mobile/catalog/books/{book}/comments?sort=recent|top` |
| K-02 | `POST /api/mobile/catalog/books/{book}/comments` (Member) |
| K-03 | `GET /api/mobile/comments/{comment}/replies` (publik) |
| K-04 | `POST /api/mobile/comments/{comment}/replies` (Member) |
| K-05 | `PATCH /api/mobile/comments/{comment}` (owner) |
| K-06 | `DELETE /api/mobile/comments/{comment}` (owner) |
| K-07/K-08 | `POST/DELETE /api/mobile/comments/{comment}/like` (Member) |

Rate limit `social-follow` untuk tulis, `social-read` untuk baca; penulisan memakai `social-member` (bukan `active-member`) agar `$request->user()` tetap `User`.

## 5. Test

- `RatingApiTest` — 6 test: ringkasan publik default 0, guest 403 `membership_required`, upsert + agregat `books.rating_avg`, validasi kelipatan 0.5/rentang, delete idempoten + reset agregat, ringkasan `my-rating-comments`.
- `CommentApiTest` — 9 test: daftar publik + preview balasan, guest 403, sanitasi HTML (`strip_tags`), komentar pengguna terblokir tidak tampil, batas kedalaman balasan, edit hanya owner + `edited_at`, tombstone saat ada balasan, like/unlike idempoten, komentar `hidden` hanya untuk penulis, `sort=top`.
- `AuthorizationMatrixTest` diperluas: 9 endpoint tulis baru → 401 tanpa token; 3 endpoint baca publik (ratings, comments, replies) → 200 tanpa token.

## 6. Catatan Teknis

1. **Distribusi rating** dibangun dari hasil query objek (bukan `pluck`) karena PHP mengubah kunci `"4.5"` menjadi integer `4`.
2. **Route publik** `/comments/{comment}/replies` sengaja diletakkan di luar prefix `catalog` agar path sesuai kontrak; percobaan pertama salah menempel dan menghasilkan 405 (terdeteksi oleh matriks otorisasi).
3. **Throttle** pada test dinonaktifkan lewat `withoutMiddleware(ThrottleRequests::class)` agar pengujian banyak permintaan tidak kena 429 palsu.

## 7. Android Phase 3 (selesai pada lanjutan)

- DTO: `RatingSummaryResponse`, `MyRatingSummaryResponse`, `CommentAuthorResponse`, `BookCommentResponse`, `CommentRequest`, `CommentLikeResponse`.
- API + repository: 12 operasi (ringkasan rating, submit/delete rating, ringkasan personal, daftar komentar, kirim komentar, balasan, edit, hapus, like/unlike). Nama method diberi prefiks `social*` untuk menghindari bentrok dengan endpoint review WIP yang sudah ada di `ApiService`.
- `BookRatingViewModel` (ringkasan, submit 0.5–5, hapus) dan `BookCommentsViewModel` (urut recent/top, kirim, balas, like optimistis, hapus).
- `BookSocialScreen`: tab **Rating** (rata-rata besar, pemilih setengah bintang lewat ketuk kiri/kanan, distribusi 5.0→0.5, catatan keanggotaan) dan tab **Komentar** (composer + switch spoiler, chip urutan, baris komentar dengan badge rating penulis, spoiler tersembunyi, balasan, like, hapus).
- Entry point: chip **"Rating & Komentar"** di `BookDetailScreen`; route `book/{bookId}/social`.
- **11 unit test baru** (`BookRatingViewModelTest` 4, `BookCommentsViewModelTest` 7) → total Android **54 test lulus**.

## 8. Yang Belum Dikerjakan

1. **`ReportSheet`** (AN-35) menunggu endpoint laporan S-01 (fase 5).
2. UI test spoiler & rating 0.5 (AN-38) dan uji manual perangkat.
3. **`BookCommentPolicy`** dan **`content_reports`** (BE-34/BE-36/BE-37) — fase 5.
4. Keputusan laporan komentar legacy (DB-39) — tidak dimigrasi, mengikuti dokumen 16 §2.

## 9. Langkah Berikutnya

1. Uji manual: buka detail buku → chip "Rating & Komentar" → beri rating, kirim komentar, balas, like.
2. Phase 4: notifikasi user-level (`notifications.user_id`, kategori, preferensi, FCM).
