# 02 — GAP ANALYSIS

Status: **DESIGN ONLY.** Semua rekomendasi menyebut komponen aktual yang terdampak.

---

## 1. Ringkasan

Sistem saat ini adalah aplikasi perpustakaan yang matang pada sisi sirkulasi, eksemplar, denda, dan RBAC, tetapi **belum memiliki lapisan sosial**. Gap bukan hanya "fitur belum ada": ada empat struktur eksisting yang **harus diubah** agar fitur sosial konsisten (rating, notifikasi, preferensi, favorit), dan dua **aturan produk** yang berubah sehingga butuh strategi migrasi data dan kompatibilitas klien.

---

## 2. Matriks Gap per Area

| Area | Kondisi saat ini (bukti) | Target | Gap | Rekomendasi |
|---|---|---|---|---|
| **Database — identitas sosial** | `users` tanpa username/bio; `members` domain membership; `guests` 1:1 | Profil publik dengan username unik, bio, avatar, privasi | Belum ada tabel profil & privasi | Buat `user_profiles`, `user_privacy_settings`; backfill dari `users.name` (GAP-01) |
| **Database — relasi sosial** | tidak ada | follow, follow request, block, mute | Seluruhnya kosong | `user_follows`, `follow_requests`, `user_blocks`, `user_mutes` (GAP-02) |
| **Database — aktivitas baca** | `book_favorites` saja; tidak ada status baca | Collection 5 status + favorit | Tidak ada entitas | `user_book_entries`; migrasi `book_favorites` (GAP-03) |
| **Database — reading list** | tidak ada | List + item berurutan + follower list | Tidak ada | `reading_lists`, `reading_list_items`, `reading_list_follows` (GAP-04) |
| **Database — rating** | `book_reviews.rating` int 1–5 menyatu dengan komentar; wajib pernah pinjam | Rating 0.5–5, mandiri, `ANY_MEMBER` | Model data & aturan berbeda | `book_ratings` + backfill + `book_reviews` arsip (GAP-05) |
| **Database — komentar** | `book_reviews.comment` NOT NULL; reply 1 level via `review_replies`; hidden manual | Komentar mandiri, reply 1 level eksplisit, spoiler, like, soft delete, moderasi | Tidak ada `book_comments`/`comment_likes` | Buat tabel baru, backfill, arsip legacy (GAP-06) |
| **Database — moderasi** | `is_reported` boolean pada review; tidak ada sanksi/banding | Laporan generik, kasus, aksi, restriksi, banding, riwayat | Tidak ada | 5 tabel moderasi + reuse `settings` (GAP-07) |
| **Database — notifikasi** | `notifications.member_id` NOT NULL; `notification_preferences.member_id` unique; `device_tokens.member_id` | Notifikasi user-level untuk Guest & Member, per kategori | Blocker Guest & kategori | Expand `user_id`, `category`, `group_key`, `deep_link`; tabel preferensi kategori (GAP-08) |
| **Backend — otorisasi** | `EnsurePermission` (staf) + `EnsureActiveMember` (member, mengganti resolver) | Policy sosial: owner/follower/blocked/visibility/membership | Tidak ada policy/visibility resolver | `SocialAccessService` + Policy + middleware `social-member`; jangan pakai `active-member` untuk endpoint sosial (GAP-09) |
| **Backend — rating/komentar** | `ReviewController` monolitik, aturan lama | Endpoint terpisah + moderasi terintegrasi | Perlu controller/service baru | `BookRatingController`, `BookCommentController`, `CommentService`, `RatingService` (GAP-10) |
| **Backend — profil** | `MemberAuthController@updateProfile` (name/phone/address/photo string) | Profil sosial + username unik + avatar upload tervalidasi | Endpoint & validasi belum ada | `SocialProfileController`, `UsernameService`, `AvatarStorageService` (GAP-11) |
| **Backend — feed/aktivitas** | tidak ada | Overview profil (aktivitas publik) | Tidak ada query agregat | `ProfileOverviewService` dengan query terbatas & terindeks (GAP-12) |
| **Backend — rate limit** | hanya auth & eligibility | Limiter per aksi sosial | Rawan spam | Tambah limiter `social-follow`, `social-comment`, `social-report`, dll. (GAP-13) |
| **Backend — audit** | `AuditLogger`/`transaction_audit_logs`, `staff_activity_logs` | Audit aksi moderasi & perubahan privasi | Belum terhubung | Tulis `moderation_actions` append-only + `AuditLogger` untuk aksi sensitif (GAP-14) |
| **Notifikasi — delivery** | member-only, kategori tidak ada | All/Community/Library/System, grouping, deep link, preferensi | Perlu rekey + payload | Perluas `notifications`, `NotificationOrchestratorService`, `FcmService`, `config/notifications.php` (GAP-15) |
| **Android — profil** | `ProfileScreen` internal (member), `EditProfileScreen` | Profil sendiri & publik, followers/following, request, blokir/mute | Layar tidak ada; profil lama perlu dipecah | Rombak `ProfileScreen` + 9 layar baru (GAP-16) |
| **Android — konten** | `BookDetailScreen` tab Sinopsis/Ulasan; rating menyatu | Rating summary di luar tab; tab Sinopsis/Komentar; rating setengah bintang | Perlu refactor UI + state | Pisah `RatingSummarySection`, `CommentsTab`, `HalfStarRating` (GAP-17) |
| **Android — collection/list** | tidak ada | Collection & Reading List lengkap | Tidak ada | 6 layar + ViewModel + DTO (GAP-18) |
| **Android — notifikasi** | `NotificationScreen` datar | Tab All/Community/Library/System, read/unread, deep link | Perlu kategori & preferensi | Perluas `NotificationViewModel`, `NotificationRepository`, `Navigation` (GAP-19) |
| **Android — kontrak DTO** | `RatingCommentResponse` memakai `Int`, endpoint "anticipated" | 0.5–5 + kontrak final | Tipe data & path berbeda | Ubah ke `Double`, sesuaikan path ke `/api/mobile/social/*` (GAP-20) |
| **Web — komunitas** | `ReviewsView` moderasi ulasan | Modul Komunitas 8 halaman (7 inti + banding) | Tidak ada route/menu/view | Modul baru memakai pola sidebar/table/badge existing (GAP-21) |
| **Web — RBAC** | role `moderator` hanya ulasan | Moderator komunitas + admin | Permission belum ada | Tambah `community.*` permission & role assignment (GAP-22) |
| **Testing** | tidak ada test review/sosial | Matriks test sosial + migrasi | Tidak ada | `15-testing-strategy.md` (GAP-23) |
| **Dokumentasi** | blueprint copy-management ada, sosial belum | Blueprint sosial | Tidak ada | Folder ini (GAP-24) |
| **Schema drift & WIP paralel** | DB dev punya `book_ratings`/`book_comments` (0 baris) tanpa migration tercatat; WIP rating/komentar di 3 worktree | Satu sumber skema via migration + konsolidasi kode | Drift & risiko duplikasi | Baseline + reconcile migration (ADR-SR-022), konsolidasi WIP (ADR-SR-021), detail `19` §5 (GAP-25) |

---

## 3. Konflik Eksplisit Antara Kebutuhan Baru dan Implementasi Lama

| ID | Konflik | Detail | Dampak jika tidak diselesaikan | Rekomendasi |
|---|---|---|---|---|
| **C-01** | Account vs membership | Registrasi membuat `users` saja (`role=guest`), `members` baru ada setelah approval | Endpoint sosial yang memakai `active-member` akan menolak Guest yang seharusnya boleh follow | Pisahkan gate: `auth:sanctum` untuk profil/follow; gate membership untuk list/collection/rating/komentar |
| **C-02** | Resolver user tertukar | `EnsureActiveMember` mengganti `$request->user()` menjadi `Member` | Bug otorisasi: kode yang mengharapkan `User` mendapat `Member`; notifikasi sosial butuh `user_id` | Middleware baru `social-member` yang **tidak** mengganti resolver; akses `Member` via relasi eksplisit |
| **C-03** | Aturan rating berubah total | Lama: wajib pernah pinjam+kembali, rating & komentar wajib bersama, int 1–5. Baru: `ANY_MEMBER`, 0.5–5, komentar opsional | Data & UI lama tidak kompatibel; kehilangan riwayat jika tabel dihapus | Backfill ke `book_ratings`/`book_comments`; legacy read-only; UI baru memakai tabel baru (lihat `16` §5) |
| **C-04** | Komentar wajib rating | `book_reviews.comment` NOT NULL | Data backfill komentar selalu punya rating; komentar baru tanpa rating tidak mungkin di skema lama | Tabel komentar baru; backfill komentar legacy dengan `rating_snapshot` tidak disimpan (badge dihitung live) |
| **C-05** | Notifikasi member-keyed | Guest tidak punya `members` | Guest tidak menerima notifikasi sosial & tidak bisa atur preferensi | Expand `notifications.user_id`, preferensi user-level (`16` §6) |
| **C-06** | Favorit ganda | `book_favorites` vs status `Favorites` di koleksi | Dua sumber kebenaran "favorit" | Satukan ke `user_book_entries.is_favorite`, migrasi `book_favorites`, pertahankan endpoint favorit sebagai adapter (ADR-SR-006) |
| **C-07** | Rating summary dihitung dari review legacy | `Book::getAverageRatingAttribute` menghitung `reviews` | Angka salah setelah rating baru berjalan | Ganti accessor ke `book_ratings` + cache kolom `books.rating_avg/rating_count` (ADR-SR-007) |
| **C-08** | Moderasi ulasan spesifik | `ReviewsView` + `/api/reviews` khusus `book_reviews` | Dua sistem moderasi paralel | Modul Komunitas menjadi atap; review legacy dimigrasi ke komentar sehingga masuk antrean yang sama; `/api/reviews` dipertahankan sampai Fase 3 selesai |
| **C-09** | Tidak ada username | Profil publik butuh identifier stabil | ID numerik dipakai di URL (IDOR-prone & tidak ramah) | `user_profiles.username` unique (case-insensitive), backfill deterministik, endpoint memakai username |
| **C-10** | Statistik baca vs transaksi | `borrowings` = transaksi; tidak ada "selesai baca" | Statistik bisa menyesatkan (pinjam ≠ baca) | Books Read dari `user_book_entries.status='read'`; Borrow Count dari `borrowings` agregat; dua metrik terpisah (BR-26/BR-27) |
| **C-11** | Provider pembayaran | Prompt menyebut Midtrans Sandbox; kode memakai Xendit | Rancangan bisa salah menyebut integrasi | Tidak mengubah denda; dokumentasi mengikuti kode (Xendit). Midtrans tetap tidak dipakai (UD-05) |
| **C-12** | `users.role` + RBAC ganda | Dua sumbu otorisasi | Risiko cek izin tidak konsisten | Sosial memakai membership+status akun (bukan RBAC); moderasi memakai RBAC `community.*` |
| **C-13** | Foto profil sebagai string bebas | `updateProfile` menerima string | Potensi URL eksternal/XXE-ish & pelanggaran privasi | `AvatarStorageService` dengan validasi MIME/dimensi/ukuran, path tersimpan internal (ADR-SR-012) |
| **C-14** | Tidak ada soft delete konten | Delete review = `DELETE` | Kehilangan bukti moderasi | Soft delete pada `book_comments`, `reading_lists`; snapshot di `moderation_actions` |

---

## 4. Ketidakpastian (Uncertainty Log)

| ID | Ketidakpastian | Mengapa penting | Pilihan | Rekomendasi |
|---|---|---|---|---|
| U-01 | Arti "Favorites" sebagai status koleksi (status ke-6) | Menentukan enum vs flag | (a) status `favorite`; (b) flag `is_favorite` | (b), karena favorit dapat berdampingan dengan `read`/`paused`; UI tetap menampilkan tab Favorit. **Perlu konfirmasi produk (UD-01)** |
| U-02 | Apakah profil publik Guest boleh muncul di pencarian | Privasi & spam | (a) ya; (b) hanya member | (b) untuk pencarian, (a) untuk akses langsung via username |
| U-03 | Unlisted: butuh token? | Keamanan link | (a) publik via link; (b) butuh login | (a) untuk list unlisted, tanpa indexing; (b) untuk profil private |
| U-04 | Komentar pada reading list | Produk menyebut "allow comments" | (a) fase 2; (b) fase 3 | (a) hanya flag tersimpan, UI komentar list menyusul (UD-02) |
| U-05 | Apakah statistik pinjam menghitung `pending`/`cancelled` | Angka membingungkan | (a) semua transaksi; (b) hanya `returned`+`active`+`overdue` | (b), definisi eksplisit BR-27 |
| U-06 | Batas panjang komentar | UX & abuse | 2.000 karakter | 2.000, dapat dikonfigurasi `community.comment_max_length` |
| U-07 | Apakah Guest boleh melihat followers list publik | Privasi | Mengikuti setting pemilik | Ya bila `followers_list_visibility=public` |

---

## 5. Rekomendasi Urutan Perbaikan (Bukan Implementasi)

1. **Selesaikan keputusan U-01, U-04, UD-01..UD-03** (`17` §6) sebelum migration pertama.
2. Fase 1: identitas sosial + follow + privasi + block/mute (tanpa menyentuh rating/komentar).
3. Fase 2: collection + reading list + penyatuan favorit.
4. Fase 3: rating/komentar baru + backfill + moderasi konten.
5. Fase 4: notifikasi user-level + kategori + preferensi.
6. Fase 5: modul Komunitas web lengkap (queue, sanksi, banding, riwayat).
7. Fase 6–7: polish, aksesibilitas, performa, regresi, rilis.

Detail dependency ada di `14-implementation-roadmap.md`.
