# 14 — IMPLEMENTATION ROADMAP

Status: **DESIGN ONLY — roadmap tidak dijalankan pada tahap ini.**
Estimasi memakai satuan **hari-engineer (DE)** untuk satu developer yang memahami repo. Skala: S (1–3 DE), M (4–8 DE), L (9–16 DE), XL (>16 DE).

---

## 1. Prinsip Eksekusi

1. Satu fase = satu tujuan yang dapat didemokan end-to-end (DB + API + Android + web bila relevan).
2. Fase tidak dimulai sebelum DoD fase sebelumnya terpenuhi; kritikal bug = blocker.
3. Setiap fase mempertahankan backward compatibility (endpoint & tabel lama tetap jalan).
4. Setiap fase menghasilkan: migration, test, dokumentasi perubahan, checklist terbaru.
5. Tidak ada "UI dulu, backend menyusul" untuk fitur yang menyentuh privasi/otorisasi.

---

## 2. Ringkasan Phase

| Phase | Nama | Fokus | Kompleksitas | DE |
|---|---|---|---|---|
| 0 | Existing Project Audit | verifikasi ulang, ADR final, rencana teknis | S | 2–3 |
| 1 | Foundation: Profil, Privasi, Follow, Block, Mute | identitas sosial & relasi | L | 14–18 |
| 2 | Reading Activity: Collection & Reading List | aktivitas baca & kurasi | L | 16–20 |
| 3 | Rating & Comments (+ migrasi legacy) | konten komunitas | XL | 20–26 |
| 4 | Notification System | user-level, kategori, preferensi | L | 10–14 |
| 5 | Staff Dashboard Moderation | antrean, sanksi, banding, riwayat | L | 14–18 |
| 6 | Integration Polish | UI/UX, performa, aksesibilitas, migrasi klien lama | M | 8–12 |
| 7 | Testing & Release Preparation | regresi, keamanan, load, rilis | M | 8–12 |

Total ± 92–123 DE. Paralelisasi backend/android/web dapat memotong kalender 30–40% bila tim ≥3 orang.

---

## Phase 0 — Existing Project Audit (Verifikasi Ulang)

**Tujuan:** memastikan rancangan masih cocok dengan kode saat implementasi dimulai.

**Scope**
- Audit ulang 12 titik: `users`/`members`/`guests`, RBAC seeder, `EnsureActiveMember`, `NotificationOrchestratorService`, `book_reviews`, `book_favorites`, `Book` accessor, routes, Android `ApiService`/`Navigation`, web sidebar/router, `config/notifications.php`, `settings`.
- Bandingkan dengan `01-project-audit.md`; catat drift.
- Finalkan ADR (`17` §5) dan unresolved decisions (`17` §6).
- Siapkan environment test (SQLite + MySQL staging), baseline test suite hijau.

**Dependencies:** tidak ada.

**Deliverable:** audit delta, daftar ADR disetujui, baseline test report.

**DoD:** semua ADR berstatus Accepted/Rejected; tidak ada drift yang membatalkan rancangan; baseline test hijau.

**Risiko:** kode telah berubah sejak blueprint → mitigasi: audit delta wajib, bukan opsional.

---

## Phase 1 — Foundation: Profil, Privasi, Follow, Block, Mute

**Tujuan:** pengguna punya identitas sosial dan relasi dasar; belum ada konten.

**Scope**
- DB: `user_profiles`, `user_privacy_settings`, `user_follows`, `follow_requests`, `user_blocks`, `user_mutes`; backfill profil.
- Backend: `SocialAccessService`, `ProfileService`, `UsernameService`, `FollowService`; policy; middleware `social-member`; rate limiter; 20 endpoint (P-01..P-08, F-01..F-10, B/M-01..03).
- Android: A-SR-01..09 (+ komponen `UserRow`, `FollowButton`, `SocialAvatar`), deep link profil.
- Web: belum ada modul (kecuali tautan profil dari halaman member opsional).

**Dependencies:** Phase 0.

**Urutan pekerjaan**
1. Migration + model + factory + seeder profil (1–2 DE).
2. `SocialAccessService` + policy + test unit (2 DE).
3. Profil & username endpoint (2 DE).
4. Follow/request/remove follower (3 DE).
5. Block/mute + filter listing (2 DE).
6. Rate limiter + audit (1 DE).
7. Android layar profil, followers/following, request, blokir/mute (5–7 DE).

**Testing:** unit `SocialAccessService`, feature P/F/B/M, T-SEC-01/03/16, Android VM tests untuk state follow/block.
**DoD:** Guest bisa follow & atur profil; member/non-follower/owner/blocked mendapat respons sesuai matriks `04`; tidak ada endpoint yang membocorkan data pinjaman; UI Android lengkap dengan state loading/empty/error.
**Risiko:** backfill username bentrok → suffix deterministik + verifikasi hitung; migrasi profil race → `firstOrCreate` + unique retry.

---

## Phase 2 — Reading Activity: Collection & Reading List

**Tujuan:** pengguna dapat mencatat bacaan dan membuat daftar kurasi yang bisa dibagikan.

**Scope**
- DB: `user_book_entries`, `reading_lists`, `reading_list_items`, `reading_list_follows`; migrasi `book_favorites` → entries (dual-write dimulai).
- Backend: `ReadingCollectionService`, `ReadingListService`; 19 endpoint (C-01..04, L-01..15); policy visibility list; upload cover.
- Android: A-SR-10..15 + `BookPicker` + reorder.
- Web: belum.

**Urutan**
1. Migration + model (1–2 DE).
2. Collection service + endpoint + migrasi favorit (3 DE).
3. List CRUD + item + reorder + validasi urutan (4 DE).
4. Follow list/copy + akses visibility (3 DE).
5. Android collection + editor + detail (6–8 DE).

**Dependencies:** Phase 1 (`SocialAccessService`, profil).

**Testing:** feature C/L, test reorder (`order_mismatch`), visibility change setelah follow (AC-08), migrasi favorit (T-MIG-02), Android VM tests.
**DoD:** list dapat dibuat, diurutkan, dibagikan; perubahan private langsung berlaku; Guest bisa follow list publik; koleksi hanya untuk member; favorit lama muncul sebagai koleksi.
**Risiko:** reorder konkuren → transaksi + validasi himpunan; cover upload abuse → validasi MIME (T-13).

---

## Phase 3 — Rating & Comments (+ migrasi legacy)

**Tujuan:** rating 0.5–5 dan komentar mandiri berjalan, dengan moderasi terintegrasi dan data legacy dimigrasi.

**Scope**
- DB: `book_ratings`, `book_comments`, `comment_likes`; `books.rating_avg/rating_count`; kolom jejak pada `book_reviews`; backfill review→rating/comment; **rekonsiliasi schema drift dev** (`19` §5).
- Backend: `RatingService`, `CommentService`; R-01..04, K-01..08; konsolidasi WIP `BookRatingCommentController` (ADR-SR-021); perluasan `BookController`; adapter legacy.
- Android: A-SR-16..20 (rating summary di luar tab, tab komentar, composer, report sheet).
- Web: halaman konten komunitas **belum** (fase 5), tetapi endpoint report tersedia.

**Urutan**
1. Migration + backfill dry-run + verifikasi (3 DE).
2. Rating service + cache + endpoint (3 DE).
3. Comment service (create/reply/like/edit/delete) (5 DE).
4. Sanitasi, spoiler, badge rating batch (2 DE).
5. Report endpoint + alasan (2 DE).
6. Android detail buku & komentar (6–8 DE).

**Dependencies:** Phase 1 (gate, block), Phase 2 (koleksi opsional untuk UI tapi tidak wajib).

**Testing:** T-RATING-01..08, T-COM-01..10, T-SEC-10/11, T-MIG-01/03, concurrency like/rating, Android compose tests untuk spoiler & rating.
**DoD:** member dapat memberi rating tanpa meminjam; komentar mandiri berfungsi; balasan 1 tingkat; badge live; review legacy dapat dibaca; angka rating konsisten antara endpoint & halaman detail.
**Risiko:** backfill ganda → idempoten `insertOrIgnore` + pemetaan disimpan; perbedaan aturan lama/baru membingungkan pengguna → UI baru hanya memakai rating/komentar, legacy disembunyikan setelah migrasi.

---

## Phase 4 — Notification System

**Tujuan:** notifikasi sosial sampai ke Guest & Member dengan kategori dan preferensi.

**Scope**
- DB: `notifications.user_id/category/group_key/deep_link`, `notification_category_preferences`, backfill preferensi & device token.
- Backend: 8 event/listener, `dispatchForUser`, category map, rate limit, FCM token invalid handling.
- Android: A-SR-21/22 (kategori, settings), deep link handler.
- Web: tidak ada perubahan wajib (broadcast staf tetap).

**Urutan**
1. Migration expand + dual-write (2 DE).
2. `dispatchForUser` + preferensi kategori (3 DE).
3. Event/listener komunitas + idempotency (3 DE).
4. FCM user-level + quiet hours (2 DE).
5. Android kategori & settings (3–4 DE).

**Dependencies:** Phase 1–3 (event sumber).

**Testing:** T-NOT-01..12, queue failure, preferensi.
**DoD:** Guest menerima notifikasi follow request; push tidak dikirim saat preferensi off; tidak ada duplikat; deep link membuka objek yang benar; notifikasi lama tetap tampil di klien lama.
**Risiko:** rekey preferensi merusak data lama → backfill + fallback; FCM token ganda → unique + deaktivasi.

---

## Phase 5 — Staff Dashboard Moderation

**Tujuan:** moderator dapat menangani laporan end-to-end.

**Scope**
- DB: `content_reports`, `moderation_cases`, `moderation_actions`, `user_restrictions`, `moderation_appeals`; 9 permission `community.*`.
- Backend: `ModerationService`, 20 endpoint A-01..A-20, audit.
- Web: W-SR-01..08 + sidebar/route/badge.
- Android: A-SR-23 (notice & banding) + penanganan status restricted.

**Urutan**
1. Permission + seeder role update (1 DE).
2. Migration + model (2 DE).
3. Report→case pipeline + aksi + reverse (4 DE).
4. Restriksi/suspend + banding (3 DE).
5. Web views + services + guard (5–7 DE).
6. Android notice/appeal (2 DE).

**Dependencies:** Phase 3 (objek yang dimoderasi), Phase 4 (notifikasi).

**Testing:** A-01..20 feature tests, permission matrix, moderation workflow E2E, audit immutability.
**DoD:** laporan dari Android muncul di antrean; aksi tercatat dan berefek; identitas pelapor tidak bocor; banding dapat diputuskan; riwayat tidak dapat diedit.
**Risiko:** moderator tanpa permission mencoba aksi → 403; aksi ganda → `409`; suspend salah akun → konfirmasi + audit.

---

## Phase 6 — Integration Polish & Client Migration

**Tujuan:** menyatukan pengalaman, mempensiunkan jalur legacy secara aman.

**Scope**
- Migrasi Android dari `/reviews` & `/favorites` ke endpoint baru; hapus kode mati setelah stabil.
- Web: tautan silang, responsif, empty/error state konsisten.
- Backend: `ReviewController` menjadi adapter final; deprecation header; command reconcile.
- Performa: index review, query tuning, cache TTL.
- Aksesibilitas: audit TalkBack, font scale, kontras.

**Dependencies:** Phase 1–5.

**DoD:** tidak ada layar yang masih memanggil endpoint deprecated; semua test regresi hijau; audit aksesibilitas lulus; p95 memenuhi NFR-01/02.
**Risiko:** klien versi lama masih memakai API lama → pertahankan endpoint minimal 2 rilis.

---

## Phase 7 — Testing & Release Preparation

**Tujuan:** siap rilis produksi.

**Scope**
- Regresi penuh (sirkulasi, denda, eksemplar, auth, notifikasi).
- Security test (threat model `06` §5), authorization matrix otomatis.
- Load test: 200 req/s baca, 30 req/s tulis (komentar/rating), queue throughput.
- Migrasi di salinan produksi + verifikasi hitung + waktu eksekusi.
- Release checklist, rollback plan, monitoring dashboard.

**DoD:** semua test hijau; tidak ada temuan kritis; rollback teruji; dokumentasi & checklist diperbarui; product sign-off pada UAT (`15` §7).
**Risiko:** data produksi berbeda → uji migrasi pada snapshot; downtime → expand-contract tanpa downtime untuk fase 1–2.

---

## 3. Peta Dependency

```
Phase 0
   │
   ▼
Phase 1 (profil, privat, follow, block, mute)
   │            │
   ▼            ▼
Phase 2      Phase 4 (butuh event dari 1 & 3)
(collection,     ▲
 list)           │
   │             │
   ▼             │
Phase 3 (rating & komentar) ──► Phase 5 (moderasi web)
                                    │
                                    ▼
                          Phase 6 (polish & migrasi klien)
                                    │
                                    ▼
                          Phase 7 (testing & rilis)
```

Phase 2 dan 3 dapat dikerjakan paralel oleh dua backend engineer setelah Phase 1 selesai, dengan syarat kontrak API dibekukan lebih dulu.

---

## 4. Definition of Done Global (berlaku semua fase)

1. Migration reversible (kecuali backfill data yang didokumentasikan), diuji di SQLite & MySQL.
2. Seluruh endpoint baru memiliki: FormRequest, Policy/guard, test feature, dokumentasi di `09`.
3. Android: setiap layar punya state loading/empty/error/unauthorized; tidak ada crash saat rotasi.
4. Web: guard permission, state loading/empty/error, konfirmasi aksi destruktif.
5. Tidak ada data sensitif pada response sosial (kontrak test).
6. Audit log untuk aksi sensitif.
7. Dokumentasi diperbarui (`09`, `16`, `18`) dan checklist fase ditandai.
8. Review code oleh minimal satu engineer lain.

---

## 5. Estimasi Per Platform (DE)

| Phase | Backend | Android | Web | QA/Docs |
|---|---|---|---|---|
| 0 | 2 | 0.5 | 0.5 | 0.5 |
| 1 | 7 | 6 | 0 | 2 |
| 2 | 8 | 7 | 0 | 2 |
| 3 | 10 | 8 | 0 | 3 |
| 4 | 6 | 4 | 0 | 2 |
| 5 | 7 | 2 | 6 | 2 |
| 6 | 3 | 4 | 2 | 2 |
| 7 | 2 | 2 | 1 | 5 |

---

## 6. Gerbang Kualitas (Gate)

| Gate | Setelah Phase | Syarat lulus |
|---|---|---|
| G-1 | 1 | authorization matrix lulus 100%; tidak ada kebocoran pinjaman |
| G-2 | 2 | visibility test lulus; reorder & copy akurat |
| G-3 | 3 | rating/komentar konsisten; backfill terverifikasi 100% |
| G-4 | 4 | notifikasi idempoten; tidak ada push ke self/blocked |
| G-5 | 5 | setiap aksi moderasi punya audit; tidak ada akses tanpa permission |
| G-6 | 6 | tidak ada endpoint deprecated dipakai klien |
| G-7 | 7 | security & load test lulus; rollback teruji |
