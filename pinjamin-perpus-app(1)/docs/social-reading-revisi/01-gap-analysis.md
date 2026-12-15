# 01 — GAP ANALYSIS: Kode Saat Ini vs Konsep Revisi

Audit terhadap `backend-laravel/` dan `mobileandroid/` per tanggal rancangan ini
disusun. Status: ✅ sudah sesuai · 🔧 perlu diubah · ❌ harus dihapus · ➕ baru.

## 1. Backend — Model & Data

| Item | Status | Catatan |
| --- | --- | --- |
| `Book` + `rating_average`/`rating_count` agregat | ✅ | Migrasi `2026_12_02_120013` sudah menambah agregat |
| `BookRating` (`decimal(2,1)`, unique book+user) | ✅ | Skala 0,5–5 sudah didukung; tidak ada kolom teks |
| `BookComment` (+ `parent_id` 1 tingkat) | ✅ | Sudah sesuai: komentar terpisah dari rating |
| `CommentLike` | ✅ | Like unik per user per komentar |
| `BookReview`, `ReviewReply`, `ReviewLike` | ❌ | Legacy ulasan tertulis. Data sudah di-backfill (`2026_12_02_120015`). Deprekasi: arsip → drop |
| `UserFollow`, `FollowRequest`, `UserBlock`, `UserMute` | ✅ | Domain relationship lengkap |
| `UserBookEntry` (Buku Saya) | ✅ | Perlu verifikasi kolom status = 5 status + flag favorit |
| `ReadingList`, `ReadingListItem` | ✅ | Koleksi Saya |
| `ReadingListFollow` | ❌ | Konsep melarang follow koleksi. Hapus model + route + UI |
| `UserProfile`, `UserPrivacySettings` | ✅ | Privasi per-bagian (profil/buku/rating/koleksi) |
| `Notification` (category, deepLink, groupKey, delivery columns) | 🔧 | Sudah punya `category`, `deep_link`, `group_key`. Perlu kolom `actor_id`, `subject_type/subject_id`, `action`, `thumbnail_url` untuk kartu ber-avatar |
| `NotificationPreference` + `NotificationCategoryPreference` | ✅ | Preferensi per kategori sudah ada |
| `NotificationLog`, `DeviceToken` | ✅ | Audit & FCM multi-device siap |
| `activity_events` | ➕ | **Belum ada.** Tabel inti untuk halaman Aktivitas |
| `ContentReport`, `ModerationCase/Action/Appeal`, `UserRestriction` | ✅ | Moderasi lengkap, dipertahankan |
| Model Postingan | ✅ (tidak ada) | Tidak pernah dibuat — konsep "hapus postingan" otomatis terpenuhi; pastikan tidak ditambahkan |

## 2. Backend — Route & Controller

| Item | Status | Catatan |
| --- | --- | --- |
| `GET /catalog/books/{book}/ratings` (summary) | ✅ | Dipertahankan |
| `PUT/DELETE /ratings/{book}` (middleware `social-member`) | ✅ | Upsert + hapus rating |
| `GET/POST/PATCH/DELETE /comments...` + like/unlike | ✅ | Lengkap; tambah `author_rating` di respons list |
| `mobile/social/profiles/*` (profil, follow, followers, requests) | ✅ | Fase 1 selesai |
| Block/Mute/Report/Restriction/Appeal controllers | ✅ | Moderasi siap |
| `ReadingCollectionController` | ✅ | Buku Saya |
| `ReadingListController` | 🔧 | Buang aksi follow koleksi bila ada |
| `GET /books/{book}/reviews` (publik) | ❌ | Hapus |
| `ReviewController` + route staff `reviews/*`, `review-replies/*` | ❌ | Hapus; moderasi komentar memakai `ContentReport` + `ModerationCase` |
| `NotificationController` (index, unreadCount, markAsRead, markAllAsRead, clearRead, destroy, FCM token) | 🔧 | Tambah filter `category`, respons `actor`, counts per kategori |
| Activity feed endpoints | ➕ | `GET /mobile/social/activity/feed`, `/activity/trending` |
| Home aggregate endpoint | ➕ | `GET /mobile/social/home` (rekomendasi, aktivitas ringkas, trending) |
| Jelajah unified search | 🔧 | Perlu hasil terpisah Buku + Pembaca dalam satu respons |

## 3. Android — Struktur UI

| Item | Status | Catatan |
| --- | --- | --- |
| `PinjamInBottomNavBar` (Home, Catalog, History, Profile) | 🔧 | Jadi 5 tab: Beranda, Jelajah, **Notifikasi**, **Riwayat**, Profil. Catalog → Jelajah; History dipertahankan sebagai tab Riwayat |
| `NotificationScreen` (akses dari top-bar Home) | 🔧 | Promosi jadi tab; revamp kategori chip + avatar aktor + deep link + badge |
| Feed aktivitas sosial sebagai tab sendiri | ➖ | **Tidak dibuat.** Aktivitas pembaca yang diikuti menjadi section Beranda (konsep §16.1); tabel `activity_events` ditunda ke tahap lanjut |
| `HomeScreen` | 🔧 | Hilangkan pola "feed"; isi: rekomendasi, **aktivitas pembaca yang diikuti (section)**, buku ramai dibicarakan, rating menarik |
| `CatalogScreen` → `ExploreScreen` | 🔧 | Jelajah: search buku+pembaca, tab hasil, eksplorasi kategori/penulis/pembaca |
| `BookDetailScreen` + `BookSocialScreen` | 🔧 | Rating popup (bottom sheet, setengah bintang), tab Sinopsis/Komentar, badge rating di samping nama komentator, hapus UI review |
| `SocialProfileScreen` / `PublicProfileScreen` | 🔧 | Tab **Buku Saya · Rating · Koleksi Saya**; tanpa tab postingan/ulasan; statistik Books/Followers/Following |
| `ReadingListsScreen`, `ReadingListDetailScreen`, `CollectionScreen` | 🔧 | Sederhanakan; hapus follow/copy koleksi; tambah buat/edit/urutkan/privasi |
| `SocialUserListScreen` (followers/following) | ✅ | Tambah Remove Follower, Block, Report |
| Kelola Hubungan (requests masuk/kirim, blocked, muted) | ➕/🔧 | Satukan dalam satu layar bertab |
| `PrivacySettingsScreen` | ✅ | Verifikasi cakupan: profil, buku saya, rating, koleksi, followers/following, aktivitas bacaan |
| `HistoryScreen` (Riwayat) | 🔧 | Tetap di navbar sebagai tab ke-4 "Riwayat"; revamp ringan (ringkasan, filter status) |
| `RatingCommentResponse.kt`, `SocialResponses.kt` | 🔧 | Tambah field `author_rating`, `activity`, `actor` |
| `PinjamInFirebaseMessagingService` | 🔧 | Parse `actor`/`deep_link` baru; update badge per kategori |

## 4. Hal yang Tidak Dibuat (Eksplisit)

Agar tidak tergelincir saat implementasi, hal berikut **tidak masuk scope**:

- Postingan, story, caption, feed tulisan bebas.
- Ulasan tertulis / review panjang / judul review.
- Follow, copy, save Buku Saya atau Koleksi milik orang lain.
- Followers per koleksi, statistik interaksi koleksi.
- Rating berbasis aspek (cerita, bahasa, dst.) atau rating penulis/penerbit.
- Nested reply lebih dari satu tingkat.
- Rekomendasi otomatis kompleks di dalam tab profil.
- Publikasi otomatis data transaksi peminjaman ke feed sosial.
