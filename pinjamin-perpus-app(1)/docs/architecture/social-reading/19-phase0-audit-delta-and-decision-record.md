# 19 — PHASE 0: AUDIT DELTA & DECISION RECORD

Status: **READ-ONLY.** Tidak ada kode, migration, database, atau konfigurasi yang diubah.
Tujuan: memverifikasi ulang kondisi repository sebelum implementasi, mencatat drift, dan mengunci keputusan yang tertunda.

---

## 1. Ringkasan Delta

| Item | Kondisi saat blueprint disusun | Kondisi terverifikasi sekarang | Dampak |
|---|---|---|---|
| Branch aktif | (tidak dicatat) | `fitur-komunitas` @ `3f8d41e` | Bekerja di branch yang benar |
| Commit terakhir | (tidak dicatat) | `docs(backup): checkpoint pre-komunitas + skrip restore teruji` | Titik pulih tersedia |
| Perubahan belum di-commit | tidak ada | hanya folder dokumen blueprint | Tidak ada kode menggantung di working tree utama |
| File kode lebih baru dari dokumen | — | tidak ada | Audit `01` masih valid |
| Tabel `book_ratings` / `book_comments` | "belum ada" | **sudah ada di DB dev**, 0 baris, skema berbeda dari blueprint | Perlu rekonsiliasi (R-19) |
| Migration untuk tabel tersebut | tidak ada | **tidak ada di repo dan tidak tercatat di tabel `migrations`** | Schema drift; fresh install tidak punya tabel |
| Pekerjaan WIP rating/komentar | tidak diketahui | ada di 3 worktree (backend + Android), belum di-commit | Perlu konsolidasi (ADR-SR-021) |
| Jumlah route API | 600 baris / ±324 route | 324 `Route::` | Sesuai |
| Permission | 80 | 80 (DB: 80) | Sesuai |
| Sidebar web | 5 grup | 5 grup (Utama, Layanan, Koleksi, Wawasan, Sistem) | Sesuai |
| Router web | 32 view | 34 `path:` | Sesuai (beberapa route redirect) |
| `settings` | key/value | `id, key, value, timestamps` | Bisa dipakai `community.*` |
| Android `ApiService` | 75 deklarasi | 75 | Sesuai |
| `book_reviews` isi | (tidak diketahui) | 0 baris di DB dev | Backfill legacy tidak relevan di dev, tetap wajib untuk produksi |

---

## 2. Bukti Verifikasi (read-only)

### 2.1 Repository

```
git branch --show-current        → fitur-komunitas
git log -1                       → 3f8d41e (2026-11-29) docs(backup): checkpoint pre-komunitas
git status --porcelain           → ?? pinjamin-perpus-app(1)/docs/architecture/social-reading/
find ... -newer README.md        → (kosong: tidak ada file kode berubah setelah blueprint)
git ls-files | grep -i social    → (kosong: tidak ada kode komunitas yang di-commit)
```

### 2.2 Database (query read-only)

```
users            = 8
members          = 2
book_reviews     = 0
book_ratings     = 0   ← tabel ada, kosong
book_comments    = 0   ← tabel ada, kosong
```

Struktur aktual (drift):

| Tabel | Kolom aktual di DB | Berbeda dari |
|---|---|---|
| `book_ratings` | `id, book_id, member_id, rating(int), is_reported, report_reason, reported_at, created_at, updated_at` | Migration WIP (tanpa kolom report) **dan** blueprint (tanpa `user_id`, `decimal`) |
| `book_comments` | `id, book_id, member_id, book_rating_id, comment, is_reported, report_reason, reported_at, created_at, updated_at` | Migration WIP (tanpa `book_rating_id`) dan blueprint (tanpa `user_id`, `parent_id`, `status`, soft delete) |

`migrations` **tidak** memuat baris `%book_ratings%` → tabel dibuat di luar alur migration yang tercatat.

### 2.3 Worktree paralel

| Worktree | Isi | Status |
|---|---|---|
| `agent-ad6d36cb...` (backend) | `BookRatingCommentController.php`, `BookRating.php`, `BookComment.php`, migration `2026_10_25_000001_*`, test `BookRatingCommentTest.php`; modifikasi `Book.php`, `routes/api.php` | uncommitted |
| `agent-a2d82073...` (Android) | `ApiService` + `BookRepository` + `BookDetailScreen` + `BookDetailViewModel` dimodifikasi; `RatingCommentResponse.kt` | uncommitted (DTO-nya sudah ada di HEAD) |
| `agent-a4a790d3...` | bersih | — |
| `agent-ab801887...` | skrip bantu (`fix_routes*.php/.sh`, `BookRatingCommentController.php` di root) | uncommitted, **bukan bagian aplikasi** |
| `.kilo/worktrees/*` | bersih / detached | — |

Karakteristik WIP backend:
- Endpoint: `GET /mobile/catalog/books/{book}/ratings`, `PUT/DELETE /mobile/ratings/{book}`, `GET/POST /mobile/catalog/books/{book}/comments`, `PATCH/DELETE /mobile/comments/{comment}`, `POST /mobile/comments/{comment}/report`, `GET /mobile/books/{book}/my-rating-comments`; staff `GET /api/rating-comments/reported`, `POST /comments/{comment}/unreport`, `DELETE /comments/{comment}`.
- Identitas: `member_id`, middleware `active-member` (resolver diganti ke `Member`).
- Rating: `integer 1–5`, **masih mensyaratkan pernah meminjam & kembali** (`storeRating` baris 154–161).
- Komentar: satu kolom `comment`, tanpa `parent_id`, `is_spoiler`, soft delete, like, status moderasi.

---

## 3. Kesesuaian dengan Keputusan Produk

| Keputusan produk | WIP | Blueprint | Aksi |
|---|---|---|---|
| Rating `ANY_MEMBER` tanpa syarat pinjam | ✗ (masih wajib pinjam) | ✓ | Ubah WIP saat konsolidasi |
| Rating 0.5–5 step 0.5 | ✗ (integer 1–5) | ✓ | Ubah tipe + validasi + cache |
| Comment `MEMBER` mandiri | ✓ | ✓ | Pertahankan |
| Balasan 1 tingkat | ✗ | ✓ | Tambah `parent_id` + validasi |
| Spoiler | ✗ | ✓ | Tambah `is_spoiler` |
| Like komentar | ✗ | ✓ | Tambah `comment_likes` |
| Laporan generik + moderasi | ✗ (flag) | ✓ | Ganti ke `content_reports` |
| Semua FK sosial ke `users` | ✗ (`member_id`) | ✓ | Migrasi ke `user_id` |
| Statistik pinjam agregat | — | ✓ | Tidak bersinggungan |

---

## 4. Keputusan yang Dikunci (Decision Record)

> Label **Accepted (provisional)** berarti berlaku untuk implementasi dan akan menjadi final bila tidak ada keberatan sebelum Phase 1 dimulai. Ini melanjutkan mandat Phase 0 yang Anda pilih ("putuskan UD").

| ID | Keputusan | Status | Konsekuensi |
|---|---|---|---|
| **UD-01** | Favorites = `is_favorite` (bukan status ke-6) | Accepted (provisional) | `user_book_entries.is_favorite`; tab Favorit = filter |
| **UD-02** | Komentar pada reading list: hanya flag `allow_comments` di Phase 2 | Accepted (provisional) | Tanpa tabel komentar list sampai ditinjau setelah Phase 5 |
| **UD-03** | Reservasi username lama 90 hari: **ditunda** | Deferred | Phase 1 hanya cooldown 30 hari + audit; tabel `username_history` opsional di Phase 6 |
| **UD-04** | List `unlisted` yang di-follow muncul di "List yang saya ikuti" | Accepted | Filter `reading_list_follows` tanpa cek discover |
| **UD-05** | Provider denda tetap **Xendit** | Accepted (sesuai kode) | Di luar lingkup sosial |
| **UD-06** | Halaman web publik profil/list: **ditunda** ke Phase 6 | Deferred | Share memakai `pinjamin://` + slug; tanpa URL web publik pada Phase 1–2 |
| **UD-07** | Tidak ada preferensi global sembunyikan spoiler | Accepted | Spoiler per komentar saja |
| **UD-08** | Maksimum 200 buku per reading list | Accepted | Validasi `book_ids` batch + pesan error |
| **D-11** | Jalur endpoint rating mengikuti WIP: `/api/mobile/ratings/{book}` | Accepted | Blueprint `09` disesuaikan; tidak ada dua jalur |
| **D-12** | Skema final rating/komentar memakai `user_id`, `DECIMAL(2,1)`, `parent_id`, `is_spoiler`, `status`, soft delete, `comment_likes` | Accepted | WIP di-*evolve*, bukan diduplikasi |
| **D-13** | Tabel WIP di DB dev direkonsiliasi lewat migration *baseline + evolve* yang dijaga (hanya bila kosong) | Accepted | Tidak ada drop diam-diam; fresh install memakai skema final |
| **D-14** | Semua kode WIP dikonsolidasikan ke branch `fitur-komunitas` sebelum Phase 1 coding | Accepted | Satu sumber kebenaran; worktree lain dihentikan untuk area ini |
| **D-15** | Rating legacy 1–5 tetap valid saat backfill; tidak ada normalisasi ke setengah bintang | Accepted | Data lama tidak diubah nilainya |

---

## 5. Rencana Rekonsiliasi Skema WIP (Phase 3, disiapkan sekarang)

Karena tabel kosong dan tidak tercatat, dua langkah berikut disiapkan (belum dibuat):

1. **Baseline final (guarded)** — `2026_10_25_000001_create_book_ratings_and_book_comments_tables.php` diadopsi ke repo dengan skema final (`07` §6) dan guard `Schema::hasTable()`. Disarankan **rename** ke `2026_MM_DD_120001_create_book_ratings_table` (dan `120002` untuk komentar) agar urutan migration konsisten; karena tabel sudah ada di dev tanpa baris `migrations`, guard mencegah `Schema::create` gagal saat migration ini pertama kali tercatat.
2. **Reconcile guard** — `2026_MM_DD_120012_reconcile_book_ratings_comments_schema.php`:
   - Deteksi skema lama (ada `member_id`, tidak ada `user_id`).
   - Bila `COUNT(*)=0` pada kedua tabel → drop & create ulang sesuai final, lalu backfill dari `book_reviews` (yang juga kosong di dev).
   - Bila ada data → jalankan jalur alter: tambah kolom, backfill `user_id` dari `members.user_id`, ubah tipe `rating`, pertahankan `member_id` nullable sebagai jejak.
   - Menolak berjalan (exception dengan pesan jelas) bila tidak dapat menentukan jalur aman.

Alasan tidak mengedit migration WIP: file itu tidak tercatat di `migrations`, sehingga mengubahnya tidak menjamin konsistensi; guard eksplisit lebih aman dan dapat diaudit.

---

## 6. Dampak ke Dokumen Lain

| Dokumen | Perubahan yang sudah dilakukan |
|---|---|
| `09-api-contract.md` | R-02/R-03 memakai `/api/mobile/ratings/{book}`; catatan alias & endpoint `my-rating-comments` |
| `11-android-architecture.md` | Catatan path final (bukan `/catalog/books/{book}/rating`) |
| `10-android-ui-ux.md` | Tidak berubah (layar sama) |
| `17-risk-and-decision-log.md` | R-19/R-20, ADR-SR-021/022, status UD |
| `18-implementation-checklist.md` | Phase 0 ditandai; item drift & konsolidasi ditambahkan |
| `README.md` | Indeks 19/20 + urutan baca |

---

## 7. Yang Tidak Diverifikasi

1. Isi database produksi (tidak ada akses; hanya DB dev lokal yang dibaca read-only).
2. Apakah worktree WIP memiliki perubahan yang belum terlihat (hanya status & file utama yang diperiksa).
3. Perilaku runtime WIP (tidak dijalankan; hanya kode dibaca).
4. Kesesuaian data `book_reviews` produksi (dev = 0 baris; produksi belum diketahui).

---

## 8. Baseline Test (Eksekusi Phase 0)

Dijalankan: `php artisan test --without-tty` di `backend-laravel/` (SQLite in-memory, queue sync, mail array).

| Metrik | Hasil |
|---|---|
| Passed | **342** |
| Failed | 0 |
| Skipped | 1 (`CopySchemaTest`: generated column hanya MySQL) |
| Assertions | 1.159 |
| Durasi | 25,29 s |
| Waktu | 29 Nov 2026 |

Baseline **hijau** → Phase 1 boleh dimulai setelah konsolidasi WIP (PO-13) selesai untuk area rating/komentar. Baseline tidak menyentuh kode sosial karena belum ada.
