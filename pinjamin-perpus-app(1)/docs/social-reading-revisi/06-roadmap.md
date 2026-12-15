# 06 — ROADMAP IMPLEMENTASI

> **STATUS: Tahap 0 SELESAI** (backend + Android + web-staff dibersihkan;
> migrasi `2026_12_05_000001` sudah dijalankan; 447 test backend lulus;
> `compileDebugKotlin` dan `vite build` sukses). Lanjut ke Tahap 1. **Tahap 1 SELESAI** (migrasi `2026_12_05_000002`, orkestrator + publisher komunitas mengisi aktor/aksi/subject/thumbnail, endpoint counts per kategori, navbar 5 tab + badge, revamp NotificationScreen; 447 test backend lulus, compile Android sukses). Lanjut ke Tahap 2. **Tahap 2 SELESAI** (unifikasi Detail Buku ke sistem rating/komentar baru: RatingSummaryBar + RatingBottomSheet setengah bintang 0,5-5 tanpa teks, CommentsTab dengan badge rating di samping nama komentator, route BookSocial & state legacy dihapus; compile Android sukses). Lanjut ke Tahap 3. **Tahap 3 SELESAI** (endpoint tab profil `profiles/{username}/collection|ratings` dengan privasi server + 3 test baru; tab profil Android: Buku Saya - Rating - Koleksi dengan konten nyata dan placeholder privat). Lanjut ke Tahap 4. **Tahap 3 SELESAI** (endpoint tab profil `profiles/{username}/collection` & `/ratings` dengan pemeriksaan privasi di server + test `ProfileTabsApiTest`; tab profil Android: Buku Saya · Rating · Koleksi untuk profil sendiri & publik dengan placeholder privat; 108 test sosial lulus, compile Android sukses). Lanjut ke Tahap 4.

Urutan teknis memperhitungkan dependensi dan kondisi kode saat ini (Fase 1
sosial: profil, privasi, follow, block, mute — sudah selesai; rating & komentar
API sudah ada). Setiap tahap punya kriteria selesai yang terukur.

**Keputusan navbar final:** Beranda · Jelajah · Notifikasi · **Riwayat** ·
Profil. Tidak ada tab Aktivitas sosial; feed sosial masuk section Beranda.
Tabel `activity_events` ditunda ke tahap lanjut (opsional).

## Tahap 0 — Deprekasi Legacy (0,5–1 hari)

| Kerja | Berkas |
| --- | --- |
| Arsip & drop `book_reviews`, `review_replies`, `review_likes`; hapus route & `ReviewController` | migrasi baru, `routes/api.php` |
| Drop `reading_list_follows` + model + route | migrasi baru |
| Bersihkan respons/UI yang masih menyebut review | `BookController`, Android `BookSocialScreen` |

**Selesai bila:** `php artisan migrate` bersih; grep "review" di route kosong;
aplikasi kompilasi tanpa referensi review.

## Tahap 1 — Notifikasi Diperkaya + Navbar 5 Tab (2–3 hari)

| Kerja | Berkas |
| --- | --- |
| Migrasi kolom sosial notifikasi (`actor_id`, `action`, subject morph, `thumbnail_url`, `category` fisik + backfill) | migrasi baru |
| Publisher mengisi actor/subject/deep_link untuk event community & library | `NotificationEventPublisher`, `NotificationContentBuilder` |
| Endpoint `?category=`, `counts` per kategori | `NotificationController` |
| Android: `BottomNavItem` 5 entri (Beranda, Jelajah, Notifikasi, Riwayat, Profil), badge, revamp `NotificationScreen` (chip kategori, kartu actor, swipe, mark-all) | daftar di 04 §6 |
| Hapus ikon bel top-bar Home; tab Riwayat tetap dipertahankan | `Navigation.kt` |

**Selesai bila:** notifikasi pinjam/kembali/perpanjang/denda lama tetap tampil
dengan tampilan baru; follow baru dari akun lain muncul dengan avatar; badge
navbar akurat; deep link membuka layar benar; tab Riwayat berfungsi seperti
sebelumnya.

## Tahap 2 — Detail Buku: Rating Popup & Komentar (2–3 hari)

| Kerja | Berkas |
| --- | --- |
| `RatingBottomSheet` (setengah bintang, simpan/ubah/hapus) + state | baru + `BookSocialScreen` |
| Baris "Rating Saya" + agregat komunitas | `BookDetailScreen` |
| `author_rating` pada list komentar (backend) + badge chip (Android) | `CommentController`, `RatingCommentResponse.kt` |
| Tab Sinopsis/Komentar; form komentar bawah; balasan 1 tingkat; like; report | `BookSocialScreen` |

**Selesai bila:** member dapat memberi/ubah/hapus rating tanpa meninggalkan
Detail Buku; badge rating tampil hanya untuk komentator yang menilai; komentar
bisa dikirim tanpa rating.

## Tahap 3 — Profil & Koleksi Sederhana (2–3 hari)

| Kerja | Berkas |
| --- | --- |
| Tab profil: Buku Saya · Rating · Koleksi Saya (sendiri & publik) | `SocialProfileScreen`, `PublicProfileScreen` |
| Statistik Books/Followers/Following | header profil |
| Buku Saya: search, filter status, favorit, ubah status, hapus | `ReadingCollectionController` + UI |
| Koleksi: buat/edit/urutkan/privasi/hapus; BookPicker reuse | `ReadingListsScreen`, `ReadingListDetailScreen` |
| Kelola Hubungan (6 tab) | `RelationshipHubScreen` baru |

**Selesai bila:** tidak ada jejak postingan/review/follow-koleksi di UI;
privasi per bagian diuji dengan akun kedua (publik/followers/private + blocked).

## Tahap 4 — Beranda & Jelajah (2 hari)

| Kerja | Berkas |
| --- | --- |
| Endpoint `GET /mobile/social/home` (recommended, followed_activity, most_commented, top_rated, continue) | `SocialHomeController` |
| Revamp `HomeScreen`: section aktivitas pembaca yang diikuti + trending | — |
| Revamp `ExploreScreen`: search buku+pembaca, eksplorasi | `SocialSearchScreen` merge |
| Search Buku Saya & koleksi sendiri | lokal filter |

**Selesai bila:** Beranda tanpa feed bebas; aktivitas pembaca yang diikuti
tampil sesuai privasi; search "sejarah" mengembalikan dua kelompok hasil; back
dari buku ke asal konsisten.

## Tahap 5 — QA Integrasi (2 hari) — **SELESAI**

**Hasil QA (audit nyata, bukan hanya lulus test):**
- **Deep link notifikasi perpustakaan** — sebelumnya tidak ada; kini orchestrator
  menulis `deep_link` = `pinjamin://borrowing/{id}` (prioritas) atau
  `pinjamin://book/{id}` dari payload, sehingga tap notifikasi pinjam/jatuh tempo/
  kembali membuka detail transaksi di tab Riwayat.
- **Badge rating komentator diperbaiki** — sebelumnya rata-rata SELURUH rating
  penulis (`AVG(rating)` global); kini mengacu pada buku yang dikomentari
  (konsep §7.3). `CommentService::presentMany` menerima `$bookId`, controller
  mengirim `$book->id`/`book_id`, dan store/storeReply/update menghitung badge
  penulis untuk buku tsb. Test regresi: penulis menilai buku A 5,0 dan buku B
  2,0 → badge masing-masing 5,0 dan 2,0 (bukan 3,5).
- **N+1 feed beranda diperbaiki** — `actorSummary()` melakukan `User::find()` +
  lazy `socialProfile` per item (±30 query per load); kini aktor di-preload satu
  query dengan `with('socialProfile')`. Tab profil sudah aman (`with('book')`).
- **Blocked-pair tab profil** — test baru: owner memblokir viewer →
  `collection`/`ratings` via URL langsung tetap 404.

- Privacy testing matrix (anonymous/guest/member × publik/followers/private ×
  blocked) — akses via URL langsung juga.
- Role testing: aksi tulis ditolak untuk guest (HTTP + UI).
- Notifikasi: setiap tipe → deep link benar; badge konsisten; preferensi
  kategori menghentikan pengiriman.
- Moderasi: report komentar → queue staff → tindakan; appeal flow.
- Performance: pagination, cache trending, N+1 audit (`author_rating`).
- Regression transaksi: pinjam/kembali/perpanjang/denda tidak berubah —
  termasuk tab Riwayat yang kembali ke navbar.

## Tahap Lanjut (opsional, pasca rilis pertama)

- Tabel `activity_events` + endpoint feed dedikasi bila section Beranda tidak
  cukup (skema siap di 02 §2.1, kontrak di 03 §1.1).
- Unlisted visibility untuk Koleksi (bila dibutuhkan).

## Ringkasan Estimasi

± 9–12 hari kerja efektif untuk 1 dev full-stack; dapat diparalelkan
(backend Tahap 2 ∥ Android Tahap 1).

## Risiko & Mitigasi

| Risiko | Mitigasi |
| --- | --- |
| Enum MySQL `notifications.type` perlu nilai baru | Ikuti pola migrasi `130002` (ALTER enum, skip di sqlite) |
| Backfill kolom notifikasi untuk baris lama | Kolom nullable; kartu lama tampil tanpa avatar |
| Feed Beranda bocor privasi | Unit test policy visibility untuk `followed_activity` + blocked pair |
| Badge tidak sinkron | Sumber kebenaran = `counts` endpoint; FCM hanya trigger refresh |
| Pengguna kebingungan tab Catalog berubah jadi Jelajah | Ikon search familiar + empty-state onboarding ringan |
