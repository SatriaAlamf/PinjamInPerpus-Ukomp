# Phase 2 — Laporan Implementasi: Reading Collection & Reading List

> Status: **backend selesai + Android inti selesai; beberapa UI lanjutan belum** (lihat §6).
> Verifikasi: suite backend **406 lulus / 1 skipped**; unit test Android **37 lulus**; `assembleDebug` sukses dan APK terpasang.

---

## 1. Database (5 migration)

| Migration | Isi |
|---|---|
| `2026_12_02_100008_create_user_book_entries_table` | `user_book_entries` + unique (user,book), index status/favorit |
| `2026_12_02_100009_create_reading_lists_table` | `reading_lists` + slug unik, soft delete, `source_list_id` |
| `2026_12_02_100010_create_reading_list_items_and_follows_tables` | `reading_list_items` (unique list+book, position), `reading_list_follows` |
| `2026_12_02_100011_backfill_book_favorites_into_entries` | Backfill favorit lama → entri `want_to_read` + `is_favorite` |

Sudah dijalankan di MySQL dev. Verifikasi selisih: `book_favorites=0`, `user_book_entries=0` (dev belum punya favorit) — konsisten.

## 2. Model

`UserBookEntry` (konstanta status), `ReadingList` (slug otomatis, soft delete, relasi owner/items/follows/source), `ReadingListItem`, `ReadingListFollow`.

## 3. Service

- **`ReadingCollectionService`** — `paginate` (filter status/favorit), `stats`, `upsert` (transisi status mengatur `started_at`/`finished_at`), `remove` (idempoten), `markFavoriteFromLegacy` + `syncLegacyFavorite` (dual-write `book_favorites`), `refreshBooksRead` (counter `user_profiles.books_read_count`).
- **`ReadingListService`** — `find` (id/slug), `canView`/`assertViewable` (blokir + visibility via `SocialAccessService`), CRUD, `addBooks` (skip duplikat), `removeBook` (reindex), `reorder` (validasi himpunan + posisi 0..n-1), `follow`/`unfollow` (counter), `paginateFollowers`, `copy` (private + `source_list_id`), `paginateFollowing`, `paginateDiscover` (hanya publik, profil publik, bukan blokir, bukan diri sendiri), `storeCover`.
- **`BookPresenter`** — bentuk ringkas buku (`id,title,author,cover,cover_url,average_rating`), tanpa stok/eksemplar.
- `FavoriteController` diubah untuk dual-write ke entri koleksi (BE-26).

## 4. Endpoint (19 baru, total 43 di `/api/mobile/social/*`)

C-01..C-04 (`collection`, `collection/stats`, `PUT/DELETE collection/{book}`) dan L-01..L-15 (lists CRUD, cover, books add/remove/order, follow/unfollow, followers, copy, following, discover). `L-03` dapat diakses tanpa token bila visibility mengizinkan; endpoint tulis memakai middleware `social-member`.

## 5. Test

- `CollectionApiTest` — 8 test (guest 403, upsert+stats, transisi `read` → `finished_at` + counter, idempotensi, filter status/favorit, stats per status, delete idempoten, isolasi antar user).
- `ReadingListApiTest` — 13 test (guest 403, default visibility dari privasi, validasi judul, owner-only, add/remove buku, reorder validasi, publik tanpa token, private 404, followers-visibility, follow counter + tolak self, copy + `allow_copy=false`, discover, soft delete, cover upload).
- `AuthorizationMatrixTest` diperluas: 24 endpoint baru ikut diuji → 401 tanpa token.
- Android: `CollectionViewModelTest` (6) + `ReadingListsViewModelTest` (5) → **37 unit test** total.

## 6. Android

Ditambahkan:
- DTO `CollectionBookResponse`, `CollectionEntryResponse`, `CollectionStatsResponse`, `CollectionUpsertResponse`, `ReadingListResponse`, `ReadingListItemResponse`, `ReadingListRequest/Follow/Books/Reorder`.
- `SocialDataSource` + `SocialRepository` + `ApiService`: 19 operasi baru.
- `CollectionViewModel`, `ReadingListsViewModel`, `ReadingListDetailViewModel` (semua menerima repository, siap diuji).
- `CollectionScreen` (statistik, filter status + favorit, ubah status, toggle favorit, hapus), `ReadingListsScreen` (tab Saya/Diikuti/Temukan, buat daftar, ikuti, salin, hapus), `ReadingListDetailScreen` (detail + item, ikuti, salin, hapus buku).
- Navigasi: `social/collection`, `social/lists`, `social/lists/{key}`; tab "Buku" dan "Daftar" di Profil Sosial kini membuka layar tersebut.

## 7. Yang Belum Dikerjakan

1. **UI pengikut daftar** (L-12) dan **share daftar** (bagikan tautan) — belum.
4. **`ReadingListPolicy`** sebagai kelas Policy terpisah; saat ini otorisasi ditegakkan di service (`assertViewable`, `assertOwner`) dan middleware.
5. **`CollectionStatusSheet`** diganti dropdown per baris; belum ada sheet tersendiri.
5. UI test tambah/hapus/reorder (AN-27) dan uji manual di perangkat belum dilakukan.

### 6.1 Tambahan setelah laporan awal

- **Book picker** (`BookPickerScreen` + `BookPickerViewModel`): cari katalog (debounce 350 ms, paginasi), pilih banyak buku, simpan ke daftar via `POST /lists/{list}/books`. Diuji dengan 6 unit test (`FakeCatalogDataSource`).
- **Reorder UI**: tombol "Atur Urutan" di detail daftar (owner) menampilkan panah naik/turun per baris, lalu "Simpan Urutan" memanggil `PUT /lists/{list}/books/order`. Detail daftar juga memuat ulang saat kembali dari book picker (lifecycle ON_RESUME).
- Penambahan `CatalogRepository` + interface `CatalogSearchDataSource` agar book picker dapat diuji tanpa jaringan.
- Total unit test Android: **43 lulus, 0 gagal**; `assembleDebug` sukses, APK terpasang.

## 8. Langkah Berikutnya

1. Book picker + reorder UI (menutup AN-22/AN-23).
2. UI pengikut daftar + share (AN-25).
3. Uji manual: Koleksi (ubah status), buat daftar, tambah buku, salin daftar.
4. Lanjut Phase 3 (rating & komentar) termasuk migration reconcile `120012`.
