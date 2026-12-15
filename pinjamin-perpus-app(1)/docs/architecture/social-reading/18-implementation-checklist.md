# 18 — IMPLEMENTATION CHECKLIST

Status: **semua item belum dikerjakan (design-only).** Tandai `[x]` hanya setelah diverifikasi.
Kolom "Ref" menunjuk dokumen/ID sumber.

---

## 1. Phase 0 — Audit Ulang & Keputusan

**Status: selesai sebagian (29 Nov 2026) — hasil di `19`.** Item yang belum dicentang bergantung pada eksekusi teknis, bukan keputusan.

- [x] PO-01 Verifikasi ulang 12 titik audit (`01` §2–§6) — ref: `19` §1–§2
- [x] PO-02 Catat drift kode vs blueprint — ref: `19` §2 (DB & worktree)
- [x] PO-03 Putuskan UD-01 (favorit) — `19` §4: flag `is_favorite`
- [x] PO-04 Putuskan UD-02 (komentar list) — `19` §4: flag saja
- [x] PO-05 Putuskan UD-03 (reservasi username) — `19` §4: **deferred**
- [x] PO-06 Putuskan UD-06 (halaman web publik) — `19` §4: **deferred**
- [x] PO-07 Putuskan UD-08 (batas buku per list) — `19` §4: 200
- [x] PO-07b Putuskan UD-04/05/07 — `19` §4
- [x] PO-08 Baseline test suite hijau — 342 passed, 1 skipped (MySQL-only generated column), 0 failed, 1.159 assertions, 25,29 s (`php artisan test`, 29 Nov 2026)
- [ ] PO-09 Siapkan staging MySQL + salinan data
- [x] PO-10 Setujui ADR-SR-001..022 — `17` §4
- [x] PO-11 Bekukan worktree WIP rating/komentar & rencanakan konsolidasi — `19` §2.3, ADR-SR-021
- [x] PO-12 Dokumentasikan rekonsiliasi schema drift `book_ratings`/`book_comments` — `19` §5, ADR-SR-022
- [ ] PO-13 Eksekusi konsolidasi WIP ke `fitur-komunitas` (sebelum Phase 3, bukan Phase 1)
- [ ] PO-14 Hapus/arsipkan skrip liar di worktree `agent-ab801887` (di luar aplikasi)

**Acceptance:** tidak ada keputusan terbuka yang memblokir skema; baseline hijau (PO-08) sebelum menulis migration.

---

## 2. Phase 1 — Profil, Privasi, Follow, Block, Mute

**Status backend: SELESAI (29 Nov 2026) — 24 endpoint, 21 test baru, full suite 363 passed.** Android belum dimulai. Bukti: `21-phase1-backend-report.md`.

### Database
- [x] DB-01 Migration `user_profiles` (termasuk counter) — ref: `07` §3
- [x] DB-02 Migration `user_privacy_settings`
- [x] DB-03 Migration `user_follows` (+ CHECK self)
- [x] DB-04 Migration `follow_requests`
- [x] DB-05 Migration `user_blocks`
- [x] DB-06 Migration `user_mutes`
- [x] DB-07 Backfill profil & privacy — migration dibuat & dijalankan di MySQL dev; `users=8, profiles=8, privacy=8`
- [x] DB-08 Uji migrasi SQLite & MySQL — SQLite (test suite) ✓, MySQL dev ✓

### Backend
- [x] BE-01 Model + relasi — scope `visibleTo` diganti resolver `SocialAccessService` (ADR-SR-002)
- [x] BE-02 `SocialAccessService` — unit test terpisah menyusul; perilaku tercakup feature test
- [x] BE-03 `UsernameService` + test (T-U-03) — 3 feature test username
- [x] BE-04 `ProfileService` (ensure/update/stats/privacy)
- [x] BE-05 Middleware `social-member` (tanpa ganti resolver) + `social-enabled`
- [x] BE-06 Policy `UserProfilePolicy` + `FollowRequestPolicy`
- [x] BE-07 Endpoint P-01..P-08
- [x] BE-08 Endpoint F-01..F-10
- [x] BE-09 Endpoint B-01..B-03, M-01..M-03
- [x] BE-10 Rate limiter follow/read
- [x] BE-11 Audit `profile.block.*`, `profile.username.changed`
- [x] BE-12 `AvatarStorageService` + validasi upload
- [x] BE-13 Matriks otorisasi 24 endpoint (`AuthorizationMatrixTest`, 14 test: guest 401, owner-only, block 404, privacy 403)
- [ ] BE-14 T-PRIV-01..07 — 01/02/03/04/05/07 ✓ (403 visibility, private profile, block); 06 menyusul bersama Phase 2/3

### Android
- [x] AN-01 `SocialSessionStore` (cache profil + capabilities, dibersihkan saat logout)
- [x] AN-02 DTO profil/follow/privacy (`SocialResponses.kt`)
- [x] AN-03 Repository + pemetaan error terpusat (`SocialRepository.kt`)
- [x] AN-04 A-SR-01 `SocialProfileScreen` (tab Ringkasan/Buku/Daftar/Rating)
- [x] AN-05 A-SR-02 `PublicProfileScreen` (locked, follow, block, mute)
- [x] AN-06 A-SR-03 `SocialEditProfileScreen` (avatar, bio, username)
- [x] AN-07 A-SR-04 `PrivacySettingsScreen`
- [x] AN-08 A-SR-05/06 Followers/Following (`SocialUserListScreen`)
- [x] AN-09 A-SR-07 FollowRequests
- [x] AN-10 A-SR-08/09 Blocked/Muted
- [x] AN-11 9 route navigasi (deep link menyusul Phase 6)
- [x] AN-12 VM test T-AVM-01/02/03/08 — 21 unit test JVM (`testDebugUnitTest`)
- [x] AN-13 UI state loading/empty/error/terkunci
- [x] AN-14 (tambahan G-1) `SocialSearchScreen` + `SocialSearchViewModel` (debounce 350 ms, 5 unit test)
- [x] BE-15 (tambahan G-1) `GET /api/mobile/social/search/users` + `UserSearchTest` (8 test)

**Gate G-1:** authorization matrix lulus; tidak ada kebocoran pinjaman.

---

## 3. Phase 2 — Collection & Reading List

### Database
- [x] DB-20 Migration `user_book_entries`
- [x] DB-21 Migration `reading_lists` (+ slug unique)
- [x] DB-22 Migration `reading_list_items`
- [x] DB-23 Migration `reading_list_follows`
- [x] DB-24 Backfill `book_favorites` → entries (T-MIG-02)
- [x] DB-25 Verifikasi selisih 0 (dev DB: favorites=0, entries=0)

### Backend
- [x] BE-20 `ReadingCollectionService` + test transisi (T-U-09)
- [x] BE-21 Endpoint C-01..C-04
- [x] BE-22 `ReadingListService` + reorder validation (T-U-08)
- [x] BE-23 Endpoint L-01..L-15
- [ ] BE-24 `ReadingListPolicy` — akses ditegakkan di service (`assertViewable`/`assertOwner`), bukan Policy class
- [x] BE-25 Upload cover + validasi
- [x] BE-26 Dual-write favorit (`FavoriteController`)
- [x] BE-27 Feature test visibility + AC-07/AC-08
- [x] BE-28 Test T-CON-05 (reorder)

### Android
- [x] AN-20 A-SR-10 `CollectionScreen` + filter status/favorit
- [ ] AN-21 `CollectionStatusSheet` — diganti dropdown status per baris
- [x] AN-22 List editor + reorder UI (tombol naik/turun + simpan urutan)
- [x] AN-23 Book picker (`BookPickerScreen`, cari katalog + pilih banyak)
- [x] AN-24 List detail + follow/copy (share belum)
- [ ] AN-25 UI daftar pengikut list (API L-12 sudah ada)
- [x] AN-26 VM test T-AVM-04..05 (11 test baru)
- [ ] AN-27 UI test tambah/hapus/reorder

**Gate G-2:** visibility & privasi list lulus; reorder & copy akurat.

---

## 4. Phase 3 — Rating & Comments

### Database
- [x] DB-30 Migration `book_ratings`
- [x] DB-31 Migration `book_comments`
- [x] DB-32 Migration `comment_likes`
- [x] DB-33 Kolom agregat `books`
- [x] DB-34 Kolom jejak `book_reviews`
- [x] DB-35 Backfill rating (T-MIG-01)
- [x] DB-36 Backfill komentar & balasan
- [x] DB-37 Backfill like
- [x] DB-38 Recount agregat + verifikasi
- [ ] DB-39 Keputusan laporan legacy (tidak dimigrasi; ref `16` §2)

### Backend
- [x] BE-30 `RatingService` + test (T-U-04/05)
- [x] BE-31 Endpoint R-01..R-04
- [x] BE-32 `CommentService` + test (T-U-06/07)
- [x] BE-33 Endpoint K-01..K-08
- [ ] BE-34 `BookCommentPolicy` — aturan owner/hidden ditegakkan di `CommentService`
- [x] BE-35 Badge rating batch query (tanpa N+1)
- [x] BE-36 Endpoint S-01..S-05 (laporan, restriksi, banding)
- [x] BE-37 `content_reports` + `moderation_cases/actions/restrictions/appeals`
- [x] BE-38 Sanitasi + spoiler + soft delete
- [x] BE-39 Feature test T-CON-02/03, T-DB-02/04/06
- [ ] BE-40 Adapter `ReviewController` (legacy read-only)

### Android
- [x] AN-30 `BookSocialScreen` (tab Rating + Komentar) dibuka dari detail buku via chip "Rating & Komentar" (detail tidak dirombak)
- [x] AN-31 `RatingStars` mendukung setengah bintang (ketuk kiri/kanan)
- [x] AN-32 Ringkasan rata-rata + `DistributionBars` 5.0→0.5
- [x] AN-33 `CommentsTab` + balasan + spoiler + badge rating penulis
- [x] AN-34 Composer komentar + switch spoiler (draft belum dipulihkan antar proses)
- [x] AN-35 `ReportDialog` — lapor komentar via S-01 (chip alasan + keterangan wajib untuk `other`)
- [x] AN-36 DTO `RatingSummaryResponse`, `BookCommentResponse`, `CommentRequest`
- [x] AN-37 VM test T-AVM-06/07 (11 test baru: rating 4, komentar 7)
- [ ] AN-38 UI test spoiler & rating 0.5 — belum

**Gate G-3:** rating/komentar konsisten; backfill 100% terverifikasi.

---

## 5. Phase 4 — Notifikasi

### Database
- [x] DB-40 `notifications`: `user_id`, `category`, `group_key`, `deep_link`
- [x] DB-41 `notification_category_preferences`
- [x] DB-42 `notification_preferences.user_id`
- [x] DB-43 `device_tokens.user_id`
- [x] DB-44 Backfill user_id (notifikasi/preferensi/token)
- [x] DB-45 `member_id` nullable (migration dijalankan pada migrasi 130001)
- [ ] DB-46 Verifikasi 0 baris tanpa user_id — dev DB kosong, perlu audit data produksi

### Backend
- [x] BE-40 `dispatchForUser` + kategori (via `CommunityNotificationService`)
- [x] BE-41 6 event type aktif: FOLLOW, FOLLOW_REQUEST, FOLLOW_ACCEPTED, COMMENT_REPLY, COMMENT_LIKE, LIST_FOLLOW
- [x] BE-42 Hook langsung di service + `idempotency_key` unik
- [ ] BE-43 Push FCM user-level — belum (in-app dulu)
- [x] BE-44 Preferensi kategori (quiet hours tetap di tabel lama)
- [x] BE-45 N-01..N-04 + preferensi kategori user-level
- [ ] BE-46 Retry/backoff job — belum
- [x] BE-47 11 test `CommunityNotificationTest`

### Android
- [x] AN-40 Chip kategori (Semua/Komunitas/Perpustakaan/Sistem); grouping visual belum
- [ ] AN-41 Layar pengaturan kategori — belum (endpoint siap)
- [x] AN-42 Handler `pinjamin://profiles|books|lists`
- [ ] AN-43 Badge per kategori — belum
- [ ] AN-44 VM test T-AVM-09 — `NotificationViewModel` masih AndroidViewModel + API langsung

### Phase 5 (lanjutan)
- [x] AN-45 `ModerationStatusScreen` — restriksi aktif + riwayat banding + ajukan banding
- [x] AN-46 `ModerationStatusViewModel` + 4 unit test
- [x] AN-47 Menu Profil "Status & Banding" → `social/moderation`
- [ ] AN-48 Laporan untuk daftar bacaan & pengguna dari UI (endpoint S-01 sudah menerima `reading_list`/`user`)

**Gate G-4:** idempoten; tidak ada push ke self/blocked; Guest menerima.

---

## 6. Phase 5 — Moderasi & Web Komunitas

### Database
- [x] DB-50 `content_reports` final (FK case)
- [x] DB-51 `moderation_cases`
- [x] DB-52 `moderation_actions`
- [x] DB-53 `user_restrictions`
- [x] DB-54 `moderation_appeals`
- [x] DB-55 Seeder 3 permission komunitas (`community.view/moderate/appeal`) ke role `moderator` (idempoten)

### Backend
- [x] BE-50 `ModerationService` 6 aksi; `reverse_action` belum
- [x] BE-51 Endpoint inti A: overview, antrean, detail, resolve, banding list/decide (S-01..S-05 juga)
- [x] BE-52 `community.view` (baca) / `community.moderate` (aksi) / `community.appeal` (banding)
- [ ] BE-53 `moderation_actions` tercatat; audit log ganda belum
- [ ] BE-54 Notifikasi hasil moderasi/banding — belum
- [x] BE-55 `ModerationApiTest` 6 test termasuk permission negative
- [ ] BE-56 Sebagian: laporan ganda & restriksi teruji, sisanya belum

### Web
- [x] WB-01 `communityService.ts`
- [x] WB-02 Route `/community` + guard `community.view` (1 halaman bertab, bukan 8)
- [x] WB-03 Sidebar grup "Wawasan" → Moderasi Komunitas (badge angka belum)
- [x] WB-04 Ringkasan 4 kartu metrik
- [x] WB-05 Antrean laporan + filter status/prioritas/jenis
- [x] WB-06 Modal aksi moderasi (6 aksi, alasan, durasi, catatan)
- [ ] WB-07 Halaman konten per-target — belum
- [ ] WB-08 Halaman pengguna & sanksi — belum
- [ ] WB-09 Riwayat aksi — belum
- [x] WB-10 Tab Banding + putusan diterima/ditolak
- [ ] WB-11 Pengaturan komunitas — belum
- [ ] WB-12 Komponen reusable khusus komunitas — belum
- [x] WB-13 Empty/loading/error state + tabel responsif (uji visual manual belum)

### Android
- [x] AN-50 `ModerationStatusScreen` (restriksi + riwayat banding + ajukan banding)
- [ ] AN-51 Banner restricted pada composer — belum (hanya pesan error 403 dari server)

**Gate G-5:** setiap aksi punya audit; tidak ada akses tanpa permission.

---

## 7. Phase 6 — Polish & Migrasi Klien

- [ ] PL-01 Android berhenti memakai `/reviews` & `/favorites`
- [ ] PL-02 `/reviews` menjadi adapter tabel baru
- [ ] PL-03 Hapus kode mati setelah stabil (bukan tabel)
- [ ] PL-04 Query tuning + index review
- [ ] PL-05 Audit aksesibilitas (TalkBack, font 200%)
- [ ] PL-06 Konsistensi empty/error state web & Android
- [ ] PL-07 Command reconcile (`social:recount-*`) terjadwal
- [ ] PL-08 Monitoring & dashboard metrik

**Gate G-6:** tidak ada endpoint deprecated dipakai klien.

---

## 8. Phase 7 — Rilis

- [ ] RL-01 Regresi penuh (ref: `15` §11)
- [ ] RL-02 Security sweep T-SEC-01..20
- [ ] RL-03 Load test (ref: `15` §9)
- [ ] RL-04 Migrasi pada salinan produksi + waktu terukur
- [ ] RL-05 Rollback teruji + feature flag
- [ ] RL-06 UAT 10 kriteria (ref: `15` §7)
- [ ] RL-07 Runbook operasional & monitoring
- [ ] RL-08 Update `09`, `16`, `18` + laporan fase

**Gate G-7:** security & load lulus; rollback teruji; sign-off produk.

---

## 9. Checklist Dokumen (Blueprint Ini)

- [x] `README.md` — ringkasan & indeks
- [x] `01-project-audit.md`
- [x] `02-gap-analysis.md`
- [x] `03-product-requirements.md`
- [x] `04-user-roles-and-permissions.md`
- [x] `05-social-reading-workflows.md`
- [x] `06-privacy-and-security.md`
- [x] `07-database-design.md`
- [x] `08-backend-architecture.md`
- [x] `09-api-contract.md`
- [x] `10-android-ui-ux.md`
- [x] `11-android-architecture.md`
- [x] `12-staff-dashboard.md`
- [x] `13-notification-system.md`
- [x] `14-implementation-roadmap.md`
- [x] `15-testing-strategy.md`
- [x] `16-migration-and-backward-compatibility.md`
- [x] `17-risk-and-decision-log.md`
- [x] `18-implementation-checklist.md`
- [x] `19-phase0-audit-delta-and-decision-record.md`
- [x] `20-phase1-technical-plan.md`
- [x] `21-phase1-backend-report.md`

---

## 10. Aturan Pembaruan Checklist

1. Satu item hanya dicentang setelah test terkait lulus.
2. Item gagal dicatat dengan ID + penyebab, tidak dihapus.
3. Penambahan item baru wajib merujuk dokumen sumber.
4. Checklist diperbarui pada setiap akhir fase dan dilampirkan pada laporan.
