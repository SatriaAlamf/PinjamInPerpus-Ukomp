# Phase 4 — Laporan Implementasi: Notifikasi User-Level

> Status: **backend inti + Android dasar selesai**; push FCM user-level belum.
> Verifikasi: suite backend **433 lulus, 1 skipped, 1.649 assertion**; Android **54 unit test lulus**; `assembleDebug` sukses & APK terpasang.

---

## 1. Migrasi (4)

| Migration | Isi |
|---|---|
| `2026_12_02_130001_expand_notifications_for_user_level` | `user_id` (FK nullable), `category`, `group_key`, `deep_link`, `member_id` → nullable, index `(user_id, category, is_read, created_at)` & `(user_id, group_key)`, backfill `user_id` dari `members` |
| `130002_extend_notification_type_enum_for_community` | Enum `type` + `community`, `moderation` (MySQL; SQLite dilewati) |
| `130003_add_user_level_notification_preferences` | `notification_preferences.user_id` + unique + backfill; tabel `notification_category_preferences` |
| `130004_add_user_id_to_device_tokens` | `device_tokens.user_id` + index + backfill |

Semua sudah dijalankan di MySQL dev.

## 2. Model & Service

- `Notification` — fillable `user_id/category/group_key/deep_link` + relasi `user()`.
- `NotificationCategoryPreference` — default per kategori: `community {in_app:true,push:true,email:false}`, `library {true,true,true}`, `system {true,false,true}`; `system.in_app` dipaksa `true` (informasi keamanan akun).
- **`CommunityNotificationService`**
  - Event: `COMMUNITY_FOLLOW`, `COMMUNITY_FOLLOW_REQUEST`, `COMMUNITY_FOLLOW_ACCEPTED`, `COMMENT_REPLY`, `COMMENT_LIKE`, `LIST_FOLLOW`.
  - Aturan: tidak mengirim ke diri sendiri, menghormati blokir dua arah dan mute penerima→aktor, menghormati preferensi kategori + channel global (`in_app`), idempoten via `idempotency_key`, mengisi `member_id` bila ada (kompatibilitas klien lama), `deep_link` & `group_key` sesuai kontrak.
  - Preferensi: `categoryPreferences()` (lazy default), `updateCategoryPreferences()`.
- Hook dipasang di `FollowService` (follow/pending request/accept), `CommentService` (balasan & like pertama), `ReadingListService` (follow daftar).

## 3. Endpoint

| Kode | Endpoint | Perubahan |
|---|---|---|
| N-01 | `GET /api/mobile/notifications?category=` | Filter kategori, item memuat `category/group_key/deep_link` |
| N-02 | `GET /api/mobile/notifications/unread-count` | `{unread_count,total,community,library,system}` (kunci lama dipertahankan) |
| N-03 | `POST .../{notification}/read` | Kepemilikan user-level, selain itu **404**, mengisi `read_at` |
| N-04 | `POST .../read-all?category=` | `{updated:n}` |
| N-05 | `GET/PUT /api/mobile/social/notification-preferences` | `{channels:{...}, categories:{...}}` user-level |

> Catatan: N-05 ditempatkan di grup sosial (bukan `/api/member/...`) agar tidak bertabrakan dengan endpoint preferensi legacy yang memakai `member_id`. Endpoint legacy tetap utuh dan teruji.

## 4. Test

`CommunityNotificationTest` — 11 test:
follow membuat notifikasi user-level (Guest!), duplikat tidak menggandakan, mute menahan notifikasi, preferensi kategori mematikan komunitas, balasan menotifikasi penulis induk, like hanya pada like pertama, follow daftar menotifikasi pemilik, agregat unread per kategori, filter kategori, kepemilikan mark-read (404), default preferensi.

Matriks otorisasi diperluas: 4 endpoint notifikasi/preferensi → 401 tanpa token.

## 5. Android

- `NotificationResponse`: + `category`, `group_key`, `deep_link`, `user_id`; `member_id` menjadi nullable; `UnreadCountResponse` + agregat per kategori.
- `getNotifications(category=)` & `markAllNotificationsAsRead(category=)`.
- `NotificationViewModel.setCategory()`.
- `NotificationScreen`: chip kategori **Semua/Komunitas/Perpustakaan/Sistem** + klik item membuka **deep link**.
- `Navigation`: handler `pinjamin://profiles/{username}` → profil publik, `pinjamin://books/{id}/comments/...` → detail buku, `pinjamin://lists/{slug}` → detail daftar.

## 6. Yang Belum Dikerjakan

1. **Push FCM user-level** (`sendToUser`, penanganan token invalid, retry/backoff) — notifikasi saat ini in-app.
2. **Quiet hours** per kategori — masih memakai tabel preferensi lama.
3. **AN-41** layar pengaturan kategori, **AN-43** badge per kategori, **AN-44** unit test VM notifikasi.
4. **DB-46** audit data produksi: pastikan tidak ada baris notifikasi tanpa `user_id` setelah backfill.
5. Grouping visual (collapse `group_key` sama) di Android.

## 7. Langkah Berikutnya

1. Uji manual: follow antar akun → notifikasi muncul di penerima; filter Komunitas; klik notifikasi membuka profil.
2. Phase 5 — dashboard moderasi web staff (antrean laporan, sanksi, banding) + `content_reports`.
