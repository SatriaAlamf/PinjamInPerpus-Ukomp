# Phase 5 — Laporan Implementasi: Moderasi & Dashboard Komunitas

> Status: **backend moderasi + web staff inti + Android pelaporan/banding selesai**; beberapa halaman pendukung web dan notifikasi hasil moderasi belum.
> Verifikasi: backend **108 test sosial lulus** (suite penuh 450 lulus, 1 skipped); Android **60 unit test lulus**; `vue-tsc` bersih; `vite build` sukses; APK debug terbangun (instalasi perangkat gagal: ADB tidak mendeteksi perangkat).

---

## 1. Database (1 migrasi)

`2026_12_02_140001_create_moderation_tables` — dibuat berurutan sesuai dependensi FK:

| Tabel | Catatan |
|---|---|
| `moderation_cases` | `case_code` unik, status `open/in_review/resolved/dismissed`, `reports_count`, index antrean |
| `moderation_actions` | append-only (`created_at` saja), snapshot JSON, `restriction_id`, `reversed_action_id` |
| `user_restrictions` | `type` ∈ warning/comment/social_interaction/account_suspend, `starts_at`/`ends_at`/`revoked_at`/`is_active` |
| `moderation_appeals` | unik `(moderation_action_id, user_id)`, status pending/accepted/rejected |
| `content_reports` | unik `(reporter_id, reportable_type, reportable_id)` — anti duplikat, `case_id` FK |

Migrasi memakai guard `Schema::hasTable`, sehingga aman dijalankan ulang pada lingkungan yang sudah punya sebagian tabel.

## 2. Model & Service

- Model: `ContentReport` (+ `target()`/`targetOwnerId()`), `ModerationCase`, `ModerationAction` (`APPEALABLE`), `UserRestriction`, `ModerationAppeal`.
- **`ReportService`** — 9 `reason_code` berlabel; prioritas otomatis (`violence`/`sexual_content` → urgent, `harassment`/`hate_speech`/`impersonation` → high); deduplikasi mengembalikan laporan lama; satu kasus per target aktif; menolak lapor konten sendiri; `other` wajib teks.
- **`RestrictionService`** — restriksi efektif (`is_active`, belum dicabut, belum kedaluwarsa); `assertAllowed()` melempar 403 + header `X-Restriction-Ends-At`; daftar restriksi untuk pengguna.
- **`ModerationService`** — 6 aksi: `no_violation`, `hide_content`, `delete_content`, `warning`, `restrict_feature`, `suspend_account`; membuat `moderation_actions` + `user_restrictions`, menutup kasus & menyelaraskan status seluruh laporan dalam kasus; `decideAppeal()` mencabut restriksi saat banding diterima.
- **`AppealService`** — validasi kepemilikan aksi, hanya aksi appealable, satu banding per aksi.
- `CommentService` sekarang menolak tulis/ubah komentar bila pengguna punya restriksi `comment`/`social_interaction`/`account_suspend`.

## 3. Endpoint

### Mobile (S-01..S-05)
| Kode | Endpoint |
|---|---|
| S-01 | `POST /api/mobile/social/reports` (member) |
| S-02 | `GET /api/mobile/social/reports/reasons` |
| S-03 | `GET /api/mobile/social/restrictions/me` |
| S-04 | `POST /api/mobile/social/appeals` |
| S-05 | `GET /api/mobile/social/appeals` |

### Staff (subset A-*)
| Endpoint | Izin |
|---|---|
| `GET /api/community/overview` | `community.view` |
| `GET /api/community/reports` (filter status/prioritas/jenis, urut prioritas) | `community.view` |
| `GET /api/community/reports/{id}` | `community.view` |
| `POST /api/community/reports/{id}/resolve` | `community.moderate` |
| `GET /api/community/appeals` | `community.view` |
| `POST /api/community/appeals/{id}/decide` | `community.appeal` |

Pengurutan prioritas memakai `CASE WHEN` (portabel MySQL + SQLite) — `FIELD()` MySQL-only sempat membuat test gagal.

## 4. Test

- `ReportApiTest` — **11 test**: daftar alasan, lapor komentar, Guest ditolak, tidak boleh lapor diri sendiri, duplikat idempoten, satu kasus untuk target sama, `other` wajib teks, daftar restriksi, komentar diblokir saat restriksi, banding sendiri diterima, banding orang lain ditolak.
- `ModerationApiTest` — **6 test**: overview+antrean, member tanpa izin 403, `hide_content` menyembunyikan komentar + menutup kasus, `no_violation` tanpa sanksi, `restrict_feature` memblokir komentar lalu **banding diterima memulihkan** akses, `reason_text` wajib.
- Matriks otorisasi +9 endpoint (total 15 test, 106 assertion).
- `RbacTest`/`HybridLibraryEndpointsTest` diperbarui: 83 permission, role `moderator` kini 7 izin.

## 5. Web Staff

- `src/services/communityService.ts` — overview, antrean, detail, resolve, banding, putusan.
- `src/views/CommunityModerationView.vue` — tab **Antrean Laporan** (filter status/prioritas/jenis, badge prioritas, penanda "target berulang", kode kasus) + tab **Banding** (putusan terima/tolak dengan catatan), modal aksi 6 pilihan dengan durasi & catatan, state loading/empty/error, paginasi.
- Route `/community` (guard `community.view`) + entri sidebar grup **Wawasan** → **Moderasi Komunitas**.

## 6. Android (lanjutan Phase 5)

- **Pelaporan komentar (S-01)**: `ReportDialog` (chip alasan dari `/social/reports/reasons`, keterangan wajib untuk `other`), ikon `Flag` pada komentar orang lain di tab Komentar `BookSocialScreen`, state `openReport`/`submitReport` di `BookCommentsViewModel` dengan pesan duplikat.
- **`ModerationStatusScreen`** (`social/moderation`): daftar restriksi aktif (label jenis, alasan, tanggal berakhir), tombol **Ajukan Banding** (dialog, min. 10 karakter), dan riwayat banding beserta catatan moderator.
- **`ModerationStatusViewModel`** — memuat restriksi + banding, validasi lokal panjang pesan, kirim banding lalu memuat ulang.
- DTO baru: `ReportReasonResponse`, `CreateReportRequest/Response`, `RestrictionItemResponse`, `CreateAppealRequest/Response`, `AppealItemResponse`; 5 endpoint baru di `ApiService`/`SocialDataSource`/`SocialRepository`.
- `RestrictionService::listFor` sekarang menyertakan `moderation_action_id` agar banding bisa dipetakan.
- Menu Profil → **Status & Banding**.
- Test baru: 4 `ModerationStatusViewModelTest` + 2 `BookCommentsViewModelTest` (laporan & duplikat) → total **60 unit test**.

## 7. Yang Belum Dikerjakan

1. **Notifikasi hasil moderasi & banding** ke pemilik konten (BE-54).
2. **Audit log ganda** — saat ini hanya `moderation_actions` (BE-53).
3. **`reverse_action`** (pembatalan aksi) dan endpoint riwayat aksi/kasus.
4. Halaman web lanjutan: konten (WB-07), pengguna & sanksi (WB-08), riwayat (WB-09), pengaturan (WB-11), badge angka sidebar (WB-03).
5. **Android**: pelaporan baru untuk komentar; tombol lapor untuk daftar bacaan & profil pengguna belum (AN-48).
6. Seeder dokumen menyebut 9 permission `community.*`; implementasi memakai **3** (`view`, `moderate`, `appeal`) — perlu keputusan apakah sisanya diperlukan.

## 8. Langkah Berikutnya

1. Uji di perangkat: laporkan komentar → tangani di web staff → pengguna dibatasi → ajukan banding dari Android → moderator menerima → akses komentar pulih.
2. Notifikasi hasil moderasi/banding (BE-54) dan tombol lapor untuk daftar bacaan/pengguna (AN-48).
