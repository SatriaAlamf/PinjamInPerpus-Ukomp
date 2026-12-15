# 20 — PHASE 1 TECHNICAL IMPLEMENTATION PLAN (File-Level)

Status: **RENCANA — belum ada file yang dibuat/diubah.**
Fokus Phase 1: identitas sosial, privasi, follow, block, mute. **Tidak** termasuk collection, list, rating, komentar, notifikasi sosial, moderasi.

---

## 1. Ruang Lingkup

### Termasuk
- 6 tabel baru + backfill profil.
- 24 endpoint (P-01..P-08, F-01..F-10, B/M-01..03); P-06 dapat diakses tanpa login.
- `SocialAccessService`, `ProfileService`, `UsernameService`, `FollowService`, `AvatarStorageService`.
- Policy profil, middleware `social-member`, rate limiter.
- 9 layar Android (A-SR-01..09) + komponen dasar.
- Test: unit + feature + authorization.

### Tidak termasuk
- `reading_lists`, `user_book_entries`, `book_ratings`, `book_comments`, `content_reports`, `moderation_*`.
- Perubahan `ReviewController`, `Book` accessor, notifikasi, web staff.

---

## 2. Prasyarat (harus selesai sebelum coding)

- [ ] Branch `fitur-komunitas` bersih (hanya dokumen).
- [ ] Backup DB terbaru + tag checkpoint (`checkpoint-pre-komunitas-20261129` sudah ada).
- [ ] Keputusan UD-01..UD-08 & D-11..D-15 (lihat `19` §4) tidak berubah.
- [ ] WIP `BookRating*` di worktree **tidak** di-merge pada Phase 1 (ditunda ke Phase 3); worktree tersebut dibekukan agar tidak menimbulkan konflik.
- [ ] `config/social.php` disetujui (isi di §4.3).

---

## 3. Migration (urutan persis)

| # | Nama file | Isi | Down |
|---|---|---|---|
| 1 | `2026_MM_DD_100001_create_user_profiles_table.php` | sesuai `07` §3 (termasuk 4 kolom counter) | drop |
| 2 | `2026_MM_DD_100002_create_user_privacy_settings_table.php` | `07` §3 | drop |
| 3 | `2026_MM_DD_100003_create_user_follows_table.php` | `07` §4 + CHECK self | drop |
| 4 | `2026_MM_DD_100004_create_follow_requests_table.php` | `07` §4 | drop |
| 5 | `2026_MM_DD_100005_create_user_blocks_table.php` | `07` §4 | drop |
| 6 | `2026_MM_DD_100006_create_user_mutes_table.php` | `07` §4 | drop |
| 7 | `2026_MM_DD_100007_backfill_user_profiles.php` | data-only; chunk 500 | hapus baris hasil |

**Catatan MySQL:** `CHECK` constraint pada `user_follows`/`blocks`/`mutes` dapat diabaikan SQLite; validasi tetap di service.

**Backfill (migration 7):**

```php
User::query()->whereDoesntHave('socialProfile')->chunkById(500, function ($users) {
    foreach ($users as $user) {
        DB::table('user_profiles')->insertOrIgnore([
            'user_id'        => $user->id,
            'username'       => $this->usernames->generateFrom($user->name ?: $user->email),
            'display_name'   => Str::limit(trim($user->name) ?: 'Pembaca', 60),
            'avatar_path'    => $this->normalizeAvatar($user->photo),
            'profile_visibility' => 'public',
            'created_at'     => now(), 'updated_at' => now(),
        ]);
        DB::table('user_privacy_settings')->insertOrIgnore([
            'user_id' => $user->id,
            /* defaults sesuai 07 §3 */
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
});
```

`normalizeAvatar()` hanya menerima path relatif (`avatars/...`, `uploads/...`) atau URL http(s) dari domain aplikasi; selain itu `null`. Ini mencegah URL eksternal lama bocor ke profil publik.

---

## 4. File Backend

### 4.1 Models (7 file baru)

| File | Isi minimum |
|---|---|
| `app/Models/UserProfile.php` | `$fillable`, relasi `user()`, scope `visibleTo`, cast ints |
| `app/Models/UserPrivacySettings.php` | `$fillable`, relasi `user()` |
| `app/Models/UserFollow.php` | `$timestamps=false` (hanya `created_at`), relasi follower/following |
| `app/Models/FollowRequest.php` | status scope `pending()`, relasi requester/target |
| `app/Models/UserBlock.php` | `$timestamps=false`, relasi |
| `app/Models/UserMute.php` | `$timestamps=false`, relasi |
| (tidak ada model baru untuk settings) | — |

Modifikasi `app/Models/User.php` (aditif):
```php
socialProfile(), privacySettings(), following(), followers(),
isActiveMember(): bool, hasBlocked(User $other): bool, isBlockedBy(User $other): bool,
isBlockedWith(User $other): bool, isMutedBy(User $viewer): bool
```

### 4.2 Services (5 file)

| File | Method publik |
|---|---|
| `app/Services/Social/SocialAccessService.php` | `relationship`, `isBlocked`, `canViewProfile`, `canViewContent`, `assertCanView`, `blockedUserIds`, `clearFor` |
| `app/Services/Social/ProfileService.php` | `ensureFor`, `update`, `overview`, `pageFor` |
| `app/Services/Social/UsernameService.php` | `normalize`, `validate`, `generateFrom`, `change` |
| `app/Services/Social/FollowService.php` | `follow`, `unfollow`, `removeFollower`, `accept`, `reject`, `cancel` |
| `app/Services/Social/AvatarStorageService.php` | `store(UploadedFile|string, User): string`, `delete(?string): void` |

`SocialAccessService` **satu-satunya** tempat logika block/visibility. Semua controller dan scope model memakainya.

### 4.3 Config & Middleware

**Baru:** `config/social.php`
```php
return [
    'username' => [
        'min' => 3, 'max' => 30,
        'change_cooldown_days' => 30,
        'reserved' => ['admin','administrator','staff','petugas','pinjamin',
                       'perpustakaan','support','official','moderator','system',
                       'root','api','www'],
    ],
    'avatar' => ['max_kb' => 2048, 'min_px' => 128, 'max_px' => 2048,
                 'mimes' => ['image/jpeg','image/png','image/webp']],
    'pagination' => ['per_page' => 20, 'max' => 50],
];
```

**Baru:** `app/Http/Middleware/EnsureSocialMember.php` (alias `social-member`) — tidak mengganti resolver (ADR-SR-018).

**Modifikasi:**
- `bootstrap/app.php`: alias `social-member`.
- `app/Providers/AppServiceProvider.php`: limiter `social-follow`, `social-read`.

### 4.4 Form Request (6 file)

```
app/Http/Requests/Social/UpdateProfileRequest.php      display_name?, bio?
app/Http/Requests/Social/ChangeUsernameRequest.php     username
app/Http/Requests/Social/UploadAvatarRequest.php       avatar (file)
app/Http/Requests/Social/UpdatePrivacyRequest.php      8 field opsional + enum
app/Http/Requests/Social/FollowActionRequest.php       username (route param alternatif)
app/Http/Requests/Social/BlockUserRequest.php          username|user_id
```

### 4.5 API Resource (4 file)

```
app/Http/Resources/Social/ProfileResource.php        allowlist field publik
app/Http/Resources/Social/UserSummaryResource.php    user ringkas untuk listing
app/Http/Resources/Social/RelationshipResource.php    status/mutual/muted/blocked
app/Http/Resources/Social/PrivacySettingsResource.php
```

Serializer **wajib allowlist** (`only()`), bukan `toArray()`, agar tidak ada field `email/phone/fines/borrowings` yang ikut.

### 4.6 Policy (2 file)

```
app/Policies/UserProfilePolicy.php     view, update
app/Policies/FollowRequestPolicy.php   respond, cancel
```

### 4.7 Controller (4 file + 1 modifikasi)

```
app/Http/Controllers/Api/Mobile/Social/ProfileController.php
  me, update, changeUsername, uploadAvatar, deleteAvatar, show, privacy, updatePrivacy,
  books (stub 403 sampai Phase 2), lists (stub), ratings (stub)
app/Http/Controllers/Api/Mobile/Social/FollowController.php
  follow, unfollow, followers, following, removeFollower, requests, accept, reject, cancel, relationship
app/Http/Controllers/Api/Mobile/Social/BlockController.php
  index, store, destroy
app/Http/Controllers/Api/Mobile/Social/MuteController.php
  index, store, destroy
```

Stub tab Phase 2/3 mengembalikan `200` dengan `data: []` + `meta.coming_phase=2`? **Tidak** — lebih aman `404`/tidak mendaftarkan route sampai fase siap. Keputusan: tab Books/Lists/Ratings **tidak** didaftarkan pada Phase 1; Android menampilkan tab hanya bila `tabs.*` true (server Phase 1 mengirim `false`).

### 4.8 Route yang Ditambahkan (grup baru di `routes/api.php`)

```php
Route::prefix('mobile/social')->group(function () {
    // Publik (opsional auth untuk relationship)
    Route::get('/profiles/{username}', [SocialProfileController::class, 'show']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('/profile/me', [SocialProfileController::class, 'me']);
        Route::put('/profile', [SocialProfileController::class, 'update']);
        Route::put('/profile/username', [SocialProfileController::class, 'changeUsername']);
        Route::post('/profile/avatar', [SocialProfileController::class, 'uploadAvatar']);
        Route::delete('/profile/avatar', [SocialProfileController::class, 'deleteAvatar']);
        Route::get('/privacy', [SocialProfileController::class, 'privacy']);
        Route::put('/privacy', [SocialProfileController::class, 'updatePrivacy']);

        Route::get('/profiles/{username}/relationship', [SocialFollowController::class, 'relationship']);
        Route::post('/profiles/{username}/follow', [SocialFollowController::class, 'follow']);
        Route::delete('/profiles/{username}/follow', [SocialFollowController::class, 'unfollow']);
        Route::get('/profiles/{username}/followers', [SocialFollowController::class, 'followers']);
        Route::get('/profiles/{username}/following', [SocialFollowController::class, 'following']);
        Route::delete('/profiles/me/followers/{user}', [SocialFollowController::class, 'removeFollower']);

        Route::get('/follow-requests', [SocialFollowController::class, 'requests']);
        Route::post('/follow-requests/{followRequest}/accept', [SocialFollowController::class, 'accept']);
        Route::post('/follow-requests/{followRequest}/reject', [SocialFollowController::class, 'reject']);
        Route::delete('/follow-requests/{followRequest}', [SocialFollowController::class, 'cancel']);

        Route::get('/blocks', [SocialBlockController::class, 'index']);
        Route::post('/blocks', [SocialBlockController::class, 'store']);
        Route::delete('/blocks/{user}', [SocialBlockController::class, 'destroy']);

        Route::get('/mutes', [SocialMuteController::class, 'index']);
        Route::post('/mutes', [SocialMuteController::class, 'store']);
        Route::delete('/mutes/{user}', [SocialMuteController::class, 'destroy']);
    });
});
```

Catatan:
- Follower/following **wajib auth** (bukan publik) pada Phase 1 untuk menyederhanakan evaluasi visibility + filter block. Akses publik dapat ditambahkan di Phase 6 bila UD-06 disetujui.
- Route di luar prefix `mobile` yang sudah ada tidak diubah.
- Nama parameter route `{user}` untuk block/mute/remove-follower menggunakan **ID user**; `{username}` untuk profil. Konsisten dengan `09`.

### 4.9 Service Provider / Binding

Tidak perlu binding baru (Laravel auto-resolve). `SocialAccessService` singleton **tidak** diperlukan karena cache memakai Cache store; biarkan default.

---

## 5. Test (file & cakupan)

```
tests/Feature/Social/ProfileApiTest.php          P-01..P-08 (+ avatar upload)
tests/Feature/Social/FollowApiTest.php           F-01..F-10
tests/Feature/Social/BlockMuteApiTest.php        B-01..B-03, M-01..M-03
tests/Feature/Social/SocialAuthorizationTest.php matriks 04 §3 + T-PRIV-01/03/05
tests/Feature/Social/UsernameTest.php            BR-07..BR-11
tests/Feature/Social/ProfileBackfillTest.php     T-MIG-03
tests/Unit/Social/SocialAccessServiceTest.php    T-U-01/T-U-02
tests/Unit/Social/UsernameServiceTest.php        T-U-03
```

Perintah verifikasi:
```bash
php artisan test --filter=Social
php artisan route:list --path=api/mobile/social
php artisan migrate:fresh --seed --env=testing
```

Kriteria lulus minimum: seluruh test hijau, `route:list` memuat 24 endpoint, dan pengujian manual 5 skenario (`15` E2E-01..E2E-05).

---

## 6. File Android (Phase 1)

### 6.1 Data
```
data/remote/response/SocialProfileResponse.kt
data/remote/response/PrivacySettingsResponse.kt
data/remote/response/FollowResponse.kt
data/repository/SocialProfileRepository.kt
data/repository/FollowRepository.kt
data/remote/SafeCall.kt
```

Modifikasi:
- `ApiService.kt`: tambah deklarasi endpoint (blok `SOCIAL`).
- `AuthPreferences.kt`: tambah key sesi sosial.
- `MainActivity.kt`: panggil pemuatan capability setelah login.

### 6.2 UI
```
ui/viewmodel/OwnProfileViewModel.kt
ui/viewmodel/PublicProfileViewModel.kt
ui/viewmodel/PrivacySettingsViewModel.kt
ui/viewmodel/FollowListViewModel.kt
ui/screens/social/ProfileScreen.kt            (rombak)
ui/screens/social/PublicProfileScreen.kt
ui/screens/social/EditProfileScreen.kt        (perluas existing)
ui/screens/social/PrivacySettingsScreen.kt
ui/screens/social/FollowersScreen.kt
ui/screens/social/FollowingScreen.kt
ui/screens/social/FollowRequestsScreen.kt
ui/screens/social/BlockedUsersScreen.kt
ui/screens/social/MutedUsersScreen.kt
ui/components/social/SocialAvatar.kt
ui/components/social/FollowButton.kt
ui/components/social/UserRow.kt
ui/components/social/EmptyState.kt
ui/components/social/MembershipRequiredSheet.kt
```

Modifikasi `ui/navigation/Navigation.kt`: 9 route baru + deep link profil.

### 6.3 Test Android
```
test/.../OwnProfileViewModelTest.kt
test/.../PublicProfileViewModelTest.kt
test/.../FollowListViewModelTest.kt
androidTest/.../PublicProfileScreenTest.kt
```

---

## 7. Urutan Pengerjaan (Task List)

| # | Task | Est. | Prasyarat | Verifikasi |
|---|---|---|---|---|
| 1 | Migration 1–6 + model + relasi | 2 DE | — | `migrate` di SQLite & MySQL |
| 2 | `UsernameService` + config + unit test | 1 DE | 1 | U-03 |
| 3 | `SocialAccessService` + unit test | 2 DE | 1 | U-01/U-02 |
| 4 | `ProfileService` + `AvatarStorageService` + endpoint P | 2 DE | 2,3 | ProfileApiTest |
| 5 | Middleware + limiter + policy | 1 DE | 3 | authorization test |
| 6 | `FollowService` + endpoint F | 3 DE | 4,5 | FollowApiTest |
| 7 | Block/mute + filter listing | 2 DE | 6 | BlockMuteApiTest |
| 8 | Backfill migration + dry-run | 1 DE | 1 | T-MIG-03 |
| 9 | Android data layer + repos | 2 DE | 4–7 | compile + VM test |
| 10 | Android profil & follow UI | 5 DE | 9 | UI test |
| 11 | Regression + gate G-1 | 1 DE | 10 | suite penuh |

Total ± 22 DE (sesuai `14` Phase 1: 14–18 DE backend+android; sisa buffer untuk review).

---

## 8. Verifikasi Akhir Phase 1 (Gate G-1)

1. `php artisan test` hijau (termasuk 35 test existing).
2. `route:list` memuat tepat 24 endpoint sosial; tidak ada route lama berubah.
3. Matriks `04` §3 diuji per aktor; 0 kegagalan.
4. Kontrak response profil tidak memuat `email`, `phone`, `fines`, `borrowings`, `member_id`.
5. Block terbukti menutup profil, follow, follower list, dan relationship.
6. Android: 9 layar berjalan dengan state loading/empty/error/unauthorized.
7. Dokumentasi: `18` diperbarui, checklist Phase 1 ditandai.

---

## 9. Rollback Phase 1

- Migration: `php artisan migrate:rollback --step=7` (drop 6 tabel + hapus backfill).
- Kode: revert commit Phase 1 pada branch `fitur-komunitas`.
- Tidak ada tabel/route existing yang berubah → rollback tidak memengaruhi perpustakaan.
- Feature flag opsional: `SOCIAL_ENABLED=false` untuk mematikan route grup.
