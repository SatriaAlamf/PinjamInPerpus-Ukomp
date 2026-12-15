# 21 — PHASE 1 BACKEND IMPLEMENTATION REPORT

Status: **BACKEND IMPLEMENTED & MIGRATED (Phase 1), Android pending.**
Tanggal: 29 Nov 2026 · Branch: `fitur-komunitas` · Baseline sebelum: 342 passed.

---

## 1. Yang Diimplementasikan

| Area | Isi |
|---|---|
| Database | 6 tabel baru + 1 migration backfill profil |
| Model | 6 model baru + relasi/metode sosial pada `User` |
| Service | `SocialAccessService`, `ProfileService`, `UsernameService`, `FollowService`, `RelationshipService`, `AvatarStorageService` |
| HTTP | 4 controller, 5 FormRequest, 3 Resource, 2 Policy, 2 middleware |
| Route | 24 endpoint `/api/mobile/social/*` |
| Test | 21 feature test baru (106 assertion), full suite 363 passed |

---

## 2. File Ditambahkan

```
backend-laravel/
├── config/social.php
├── database/migrations/
│   ├── 2026_12_02_100001_create_user_profiles_table.php
│   ├── 2026_12_02_100002_create_user_privacy_settings_table.php
│   ├── 2026_12_02_100003_create_user_follows_table.php
│   ├── 2026_12_02_100004_create_follow_requests_table.php
│   ├── 2026_12_02_100005_create_user_blocks_table.php
│   ├── 2026_12_02_100006_create_user_mutes_table.php
│   └── 2026_12_02_100007_backfill_user_profiles.php
├── app/Models/{UserProfile,UserPrivacySettings,UserFollow,FollowRequest,UserBlock,UserMute}.php
├── app/Http/Middleware/{EnsureSocialMember,EnsureSocialEnabled}.php
├── app/Http/Requests/Social/{UpdateProfile,ChangeUsername,UploadAvatar,UpdatePrivacy,UserTarget}Request.php
├── app/Http/Resources/Social/{Profile,UserSummary,PrivacySettings}Resource.php
├── app/Policies/{UserProfilePolicy,FollowRequestPolicy}.php
├── app/Services/Social/{SocialAccess,Profile,Username,Follow,Relationship,AvatarStorage}Service.php
├── app/Http/Controllers/Api/Mobile/Social/
│   ├── ProfileController.php
│   ├── FollowController.php
│   ├── BlockController.php
│   └── MuteController.php
└── tests/Feature/Social/
    ├── SocialTestHelpers.php
    ├── ProfileApiTest.php
    ├── FollowApiTest.php
    └── RelationshipApiTest.php
```

## 3. File Dimodifikasi (aditif)

| File | Perubahan |
|---|---|
| `app/Models/User.php` | `socialProfile`, `privacySettings`, `following`, `followers`, `hasActiveMembership`, helper block/mute |
| `app/Models/TransactionAuditLog.php` | konstanta `ACTOR_USER` untuk Guest |
| `app/Services/Audit/AuditLogger.php` | Guest tercatat sebagai `user` (bukan `staff`); kanal mobile |
| `app/Providers/AppServiceProvider.php` | limiter `social-follow`, `social-read` |
| `bootstrap/app.php` | alias `social-member`, `social-enabled` |
| `routes/api.php` | grup `mobile/social` (24 route) |

---

## 4. Endpoint (24)

| Grup | Endpoint |
|---|---|
| Profil | `GET /profile/me`, `PUT /profile`, `PUT /profile/username`, `POST/DELETE /profile/avatar`, `GET/PUT /privacy`, `GET /profiles/{username}` (publik) |
| Follow | `POST/DELETE /profiles/{username}/follow`, `GET .../followers`, `GET .../following`, `GET .../relationship`, `DELETE /profiles/me/followers/{user}`, `GET /follow-requests`, `POST /{id}/accept`, `POST /{id}/reject`, `DELETE /{id}` |
| Block | `GET/POST /blocks`, `DELETE /blocks/{user}` |
| Mute | `GET/POST /mutes`, `DELETE /mutes/{user}` |

Rate limit: follow/unfollow/request 5/menit & 30/jam; listing 120/menit. Feature flag `SOCIAL_ENABLED`.

---

## 5. Perilaku yang Diverifikasi Test

- Profil dibuat lazy saat `GET /profile/me`; response **tanpa** email/phone/borrowings.
- Username: reserved ditolak, bentrok case-insensitive → 409, cooldown 30 hari → 429.
- Profil privat → 404 untuk non-follower; follower dapat melihat setelah accept.
- Follow publik langsung; privat → 202 + request; accept/reject/cancel konsisten.
- Counter `followers_count`/`following_count` naik/turun tepat 1.
- Remove follower hanya oleh pemilik; non-pemilik 404.
- Visibilitas daftar followers dihormati (`403 forbidden_visibility`).
- Block: memutus follow, membatalkan request, menyembunyikan profil dua arah, menolak follow ulang (404), menghapus mute.
- Mute: tidak memutus follow; dapat dibatalkan.
- Filter `mutual` dan `not_following_back` akurat.
- Avatar: JPG/PNG/WebP ≤2 MB & 128–2048 px diterima, disimpan acak; PDF ditolak 422.

---

## 6. Penyimpangan / Keputusan Implementasi

| # | Keputusan | Alasan |
|---|---|---|
| I-1 | Follower/following list **wajib login** pada Phase 1 | Menyederhanakan evaluasi block + privasi; akses publik ditinjau Phase 6 (UD-06) |
| I-2 | Event/notifikasi follow **belum** dipancarkan | Notifikasi user-level baru ada di Phase 4; menghindari dead code |
| I-3 | Tab Books/Lists/Ratings tidak didaftarkan | Datanya baru ada Phase 2/3; `tabs.*` tetap dikirim untuk UI |
| I-4 | `GET /profiles/{username}` melakukan `ensureFor` | Menjamin user lama tanpa profil tetap dapat dibuka; idempoten |
| I-5 | `actor_type='user'` untuk Guest | Audit sebelumnya salah mengklasifikasikan Guest sebagai staff |
| I-6 | Avatar disimpan di disk `public` | Perlu `php artisan storage:link` di server; path acak & tervalidasi |
| I-7 | Header `code` error ditambahkan manual pada middleware/visibility | `ApiResponse` global tidak diubah agar tidak memengaruhi 300+ test lama |
| I-8 | Tidak ada route yang memakai `social-member` | Seluruh endpoint Phase 1 memang boleh untuk Guest (produk); middleware siap untuk Phase 2 |

---

## 7. Hasil Test

| Suite | Hasil |
|---|---|
| `--filter=Social` | **21 passed** (106 assertions), 0 failed |
| Full suite | **363 passed, 1 skipped, 0 failed** (1.265 assertions), 73,86 s |
| `route:list --path=api/mobile/social` | 24 route |
| `migrate --pretend` (MySQL) | DDL sesuai, termasuk CHECK self-follow |
| `php artisan migrate` (MySQL dev) | 7 migration **DONE**; `users=8, user_profiles=8, user_privacy_settings=8` |
| Smoke test internal (`GET /profile/me`) | 200, username terisi, tidak ada key `email` |

Tidak ada regresi pada 342 test lama.

---

## 8. Belum Dikerjakan

1. **Android Phase 1** (9 layar) — belum dimulai.
2. **Unit test** `SocialAccessService`/`UsernameService` terpisah — perilaku sudah tercakup feature test, unit test menyusul.
3. **storage:link** untuk URL avatar di server.
4. **Commit** — belum dilakukan.

---

## 9. Langkah Berikutnya

1. Smoke test endpoint dengan token nyata di perangkat/emulator (opsional).
2. Lanjut Android A-SR-01..09 (profil, follow, followers, privasi, block/mute).
3. `php artisan storage:link` bila avatar ingin tampil via URL publik.
4. Commit Phase 1 backend setelah gate G-1.
