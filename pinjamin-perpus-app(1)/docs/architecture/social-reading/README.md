# Social Reading — Blueprint Desain & Implementasi (PinjamIn Perpus)

Blueprint untuk menambahkan **Social Reading** ke PinjamIn Perpus: profil publik, follow, reading collection, reading list, rating, komentar, notifikasi komunitas, dan moderasi di web staff — tanpa memisahkan diri dari aturan perpustakaan (keanggotaan, peminjaman, denda, eksemplar fisik).

> **Status keseluruhan: PHASE 1–4 SELESAI; PHASE 5 inti (moderasi backend + web staff) SELESAI.**
> Phase 0/1 telah dieksekusi: 24 endpoint backend + layar profil sosial Android. Lihat `19`, `21`, dan `22` untuk delta nyata terhadap desain. Belum ada commit/push.
>
> Audit dilakukan langsung terhadap repository aktual (`backend-laravel/`, `mobileandroid/`, `web-staff-vite/`, `docs/`). Setiap klaim kondisi "as-is" menyebut path bukti.

---

## 1. Ringkasan Keputusan Inti

| # | Keputusan | Ringkas |
|---|---|---|
| D-1 | Account ≠ Membership | `users` = akun; `members` = keanggotaan perpustakaan. Fitur sosial interaktif mensyaratkan membership aktif, tetapi **follow & profil** boleh untuk Guest. |
| D-2 | Sumber kebenaran otorisasi | Backend (Policy + middleware). Android/web hanya mencerminkan. |
| D-3 | Rating ≠ Komentar | Tabel dan endpoint terpisah. Rating 0.5–5 (step 0.5), komentar berdiri sendiri. |
| D-4 | Collection ≠ List ≠ Peminjaman | `user_book_entries` (status baca), `reading_lists` (kurasi), `borrowings` (transaksi). Tiga domain berbeda. |
| D-5 | Statistik pinjam publik, detail pinjam privat | Hanya **agregat** boleh tampil. Judul/tanggal/denda/eksemplar tidak pernah masuk API sosial. |
| D-6 | Notifikasi user-level | `notifications` diperluas ke `user_id` (expand-contract) agar Guest bisa menerima notifikasi sosial. |
| D-7 | Moderasi menyatu di web staff | Menu **Komunitas**, bukan dashboard terpisah. Role `moderator` yang sudah ada diperluas. |
| D-8 | Rating tanpa syarat pinjam | Mengganti aturan lama `book_reviews` (wajib pernah pinjam & kembali). Ini konflik produk eksplisit: lihat `02-gap-analysis.md` C-03. |
| D-9 | Kompatibilitas data lama | `book_reviews` / `review_replies` / `review_likes` di-backfill, lalu diarsipkan read-only (expand-contract), tidak di-drop. |
| D-10 | Eksemplar tidak pernah dirujuk fitur sosial | Semua relasi sosial menunjuk `books.id` (judul), bukan `book_copies.id`. |
| D-11 | Path endpoint rating mengikuti WIP | `PUT/DELETE /api/mobile/ratings/{book}`; tidak ada jalur ganda (ADR-SR-021). |
| D-12 | Skema final rating/komentar | `user_id`, `DECIMAL(2,1)`, `parent_id`, `is_spoiler`, `status`, soft delete, `comment_likes`. |
| D-13 | Rekonsiliasi schema drift | Baseline guarded + migration reconcile; tidak ada drop diam-diam (ADR-SR-022, `19` §5). |
| D-14 | Satu sumber kode | WIP worktree dikonsolidasikan ke `fitur-komunitas` sebelum Phase 1/3; satu pemilik per area. |
| D-15 | Rating legacy 1–5 dipertahankan | Backfill tidak mengubah nilai; rating baru boleh 0.5–5. |

---

## 2. Daftar Dokumen

| # | Berkas | Isi | Audiens |
|---|---|---|---|
| — | `README.md` | Ringkasan, prinsip, daftar dokumen, urutan baca | Semua |
| 01 | `01-project-audit.md` | Kondisi nyata repo: Laravel 12, skema DB, Android, web, notifikasi, bukti path | Semua |
| 02 | `02-gap-analysis.md` | Matriks area × kondisi × target × gap × rekomendasi, konflik C-01..C-12 | Produk, arsitek |
| 03 | `03-product-requirements.md` | FR/NFR, business rules, acceptance criteria | Produk, QA |
| 04 | `04-user-roles-and-permissions.md` | Anonymous/Guest/Member/Staff/Moderator/Admin + matriks izin lengkap | Backend, Android, web |
| 05 | `05-social-reading-workflows.md` | 14 alur utama + edge case | Semua engineer |
| 06 | `06-privacy-and-security.md` | Visibility, block/mute/remove follower, threat model, rate limit | Backend, security, QA |
| 07 | `07-database-design.md` | 18 tabel baru + 6 tabel diubah, DDL, ERD Mermaid, index, integritas | Backend, DBA |
| 08 | `08-backend-architecture.md` | Model, service, policy, event/listener/job, cache, error handling | Backend |
| 09 | `09-api-contract.md` | Endpoint lengkap: request, response, validasi, error, otorisasi | Backend, Android, web |
| 10 | `10-android-ui-ux.md` | 23 layar, navigasi, komponen, state, design system | Android, desain |
| 11 | `11-android-architecture.md` | ViewModel, repository, DTO, navigasi, DI manual, pagination | Android |
| 12 | `12-staff-dashboard.md` | 8 halaman Komunitas (7 inti + banding), role, permission, workflow moderasi | Web, operasional |
| 13 | `13-notification-system.md` | Kategori, event, user-level delivery, FCM, preferensi, idempotensi | Backend, Android |
| 14 | `14-implementation-roadmap.md` | Phase 0–7, task, dependency, DoD, risiko, estimasi | Semua |
| 15 | `15-testing-strategy.md` | Unit/feature/authorization/privacy/concurrency/E2E, 22 skenario | QA |
| 16 | `16-migration-and-backward-compatibility.md` | Expand-contract, backfill, validasi, rollback, urutan deploy | Backend, DBA, DevOps |
| 17 | `17-risk-and-decision-log.md` | Register risiko, ADR-SR-001..022, keputusan UD-01..08 | Semua |
| 18 | `18-implementation-checklist.md` | Checklist per phase dengan acceptance | Semua |
| 19 | `19-phase0-audit-delta-and-decision-record.md` | Delta audit, schema drift, WIP paralel, keputusan dikunci | Semua |
| 20 | `20-phase1-technical-plan.md` | Rencana file-level Phase 1 (migration, model, service, route, test, Android) | Backend, Android |
| 21 | `21-phase1-backend-report.md` | Hasil implementasi backend Phase 1: 24 endpoint, 21 test, penyimpangan, sisa kerja | Semua |
| 22 | `22-phase1-android-report.md` | Hasil implementasi Android Phase 1: 12 berkas baru, 3 diubah, kontrak JSON, penyimpangan | Semua |
| 23 | `23-gate1-verification-report.md` | Hasil verifikasi Gate G-1: 21 unit test VM, 14 test matriks otorisasi, avatar E2E, keterbatasan | QA, backend, Android |
| 24 | `24-phase2-implementation-report.md` | Hasil Phase 2: 4 tabel baru, 19 endpoint koleksi & daftar, 21 test backend, 11 unit test Android, sisa UI | Semua |
| 25 | `25-phase3-backend-report.md` | Hasil Phase 3 backend: rekonsiliasi schema drift, rating 0.5–5, komentar 1-level, 15 test baru | Semua |
| 26 | `26-phase4-notification-report.md` | Hasil Phase 4: notifikasi user-level, preferensi kategori, deep link Android, 11 test baru | Semua |
| 27 | `27-phase5-moderation-report.md` | Hasil Phase 5: laporan konten, restriksi, banding, web moderasi komunitas, 17 test baru | Semua |

---

## 3. Cara Membaca

| Waktu | Baca |
|---|---|
| 10 menit | Dokumen ini + `02-gap-analysis.md` §2–§4 |
| 30 menit | + `01-project-audit.md` §3–§6, `04-user-roles-and-permissions.md` §5 |
| 1 jam | + `03`, `07` §3–§9, `09` §2 |
| Sebelum menulis kode | `19` (delta & keputusan), `20` (rencana Phase 1), `17` §4–§5 (ADR) — **wajib** |
| Sebelum menyentuh data | `16` §3–§8 dan `07` §12 |

---

## 4. Aturan Konsistensi Bila Dokumen Bertentangan

1. **ADR** — `17-risk-and-decision-log.md` §4 (mengikat implementasi)
2. **Business rule** — `03-product-requirements.md` §4 (BR-*)
3. **Matriks izin** — `04-user-roles-and-permissions.md` §5
4. **Skema & API** — `07` §3–§9, `09` §2–§10
5. **Dokumen lain** (UI, roadmap, testing) mengikuti di atas

Jika ada pertentangan yang tidak tercakup, keputusan baru **wajib** dicatat sebagai ADR baru sebelum implementasi.

---

## 5. Peta Arsitektur Target (Ringkas)

```
┌────────────────────────┐        ┌───────────────────────────┐
│ Android (Compose)      │        │ Web Staff (Vue 3 + Vite)  │
│ - Profil & sosial      │        │ - Modul Komunitas         │
│ - Collection/List      │        │ - Moderasi & sanksi       │
│ - Rating & Komentar    │        │ - Riwayat moderasi        │
│ - Notifikasi           │        │                           │
└──────────┬─────────────┘        └─────────────┬─────────────┘
           │ Bearer Sanctum                     │ Bearer Sanctum
           ▼                                    ▼
┌──────────────────────────────────────────────────────────────┐
│ Laravel 12 API (/api/mobile/social/*, /api/community/*)      │
│ Policy & Gate · Form Request · Service · Event · Listener    │
│                             │                                │
│                    Queue (notifications)                     │
│                             ▼                                │
│                 FCM + Email + In-app (notifications)         │
└──────────────────────────────┬───────────────────────────────┘
                               ▼
┌──────────────────────────────────────────────────────────────┐
│ MySQL: users · members · books · book_copies · borrowings    │
│   + social: profiles, follows, blocks, mutes, entries,       │
│     reading_lists(+items,+follows), ratings, comments,       │
│     likes, reports, cases, actions, restrictions, appeals    │
└──────────────────────────────────────────────────────────────┘
```

---

## 6. Batasan yang Dipegang

- Tidak mengganti framework/bahasa/arsitektur utama (Laravel 12, MySQL, Compose, Vue 3).
- Tidak menduplikasi tabel/fungsi yang sudah ada; semua penggabungan dijelaskan di `07` §2 dan `16`.
- Tidak mendesain ulang seluruh aplikasi: perubahan Android terbatas pada layar terdampak + layar baru; web staff hanya penambahan modul.
- Tidak mengubah sumber kebenaran transaksi perpustakaan (`borrowings`, `book_copies`, `fine_*`).
