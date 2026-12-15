# 08 — BACKEND ARCHITECTURE (Laravel 12)

Status: **DESIGN ONLY.** Tidak ada file di `backend-laravel/app` yang diubah.

---

## 1. Prinsip Integrasi

| # | Prinsip | Konsekuensi |
|---|---|---|
| B-1 | Ikuti pola aktual: controller tipis untuk CRUD, **service** untuk domain kompleks | `RatingService`, `CommentService`, `FollowService`, dll. |
| B-2 | Otorisasi berlapis: middleware → Gate/Policy → service guard | Tidak ada controller yang hanya mengandalkan UI |
| B-3 | Jangan memakai `active-member` untuk endpoint sosial | Middleware baru `social-member` (tidak mengganti resolver) |
| B-4 | Semua mutasi dalam `DB::transaction`, event setelah commit | Notifikasi via `DB::afterCommit()` |
| B-5 | Response memakai `App\Traits\ApiResponse` | `success/message/data/pagination` konsisten |
| B-6 | Tidak menambah tabel/model duplikat | Legacy review jadi adapter menuju model baru |
| B-7 | Modul komunitas memakai RBAC existing | Permission `community.*` di `RolePermissionSeeder` |
| B-8 | API resource eksplisit (allowlist field) | Tidak pernah `toArray()` model mentah untuk data profil |

---

## 2. Struktur File Baru

```
backend-laravel/app/
├── Http/
│   ├── Controllers/Api/Mobile/Social/
│   │   ├── ProfileController.php
│   │   ├── PrivacySettingsController.php
│   │   ├── FollowController.php
│   │   ├── FollowRequestController.php
│   │   ├── BlockController.php
│   │   ├── MuteController.php
│   │   ├── ReadingCollectionController.php
│   │   ├── ReadingListController.php
│   │   ├── ReportController.php
│   │   └── AppealController.php
│   ├── Controllers/Api/Social/
│   │   ├── BookRatingController.php
│   │   ├── BookCommentController.php
│   │   └── CommentLikeController.php
│   ├── Controllers/Api/Community/
│   │   ├── CommunityOverviewController.php
│   │   ├── ModerationQueueController.php
│   │   ├── ModerationCaseController.php
│   │   ├── ModerationActionController.php
│   │   ├── UserRestrictionController.php
│   │   ├── ModerationHistoryController.php
│   │   ├── CommunitySettingsController.php
│   │   └── ModerationAppealController.php
│   ├── Middleware/EnsureSocialMember.php         (alias: social-member)
│   ├── Middleware/EnsureNotRestricted.php        (alias: social-allowed:comment)
│   ├── Requests/Social/*.php                     (12 FormRequest)
│   ├── Resources/Social/*.php                    (10 API Resource)
│   └── Resources/Community/*.php                 (5 API Resource)
├── Models/
│   ├── UserProfile.php, UserPrivacySettings.php
│   ├── UserFollow.php, FollowRequest.php, UserBlock.php, UserMute.php
│   ├── UserBookEntry.php, ReadingList.php, ReadingListItem.php, ReadingListFollow.php
│   ├── BookRating.php, BookComment.php, CommentLike.php
│   └── ContentReport.php, ModerationCase.php, ModerationAction.php,
│       UserRestriction.php, ModerationAppeal.php
├── Services/Social/
│   ├── SocialAccessService.php        (resolver visibility/block/relationship)
│   ├── ProfileService.php             (ensure profil, username, avatar)
│   ├── UsernameService.php            (validasi, reserved, cooldown)
│   ├── FollowService.php
│   ├── ReadingCollectionService.php
│   ├── ReadingListService.php
│   ├── RatingService.php
│   ├── CommentService.php
│   ├── ModerationService.php
│   └── AvatarStorageService.php
├── Policies/
│   ├── UserProfilePolicy.php, ReadingListPolicy.php, BookCommentPolicy.php,
│   │   ContentReportPolicy.php, ModerationActionPolicy.php
├── Events/Social/*.php                (8 event)
├── Listeners/Social/*.php             (8 listener)
├── Jobs/Social/*.php                  (2 job)
├── Console/Commands/Social/*.php      (5 recount/purge command)
└── Enums/
    ├── SocialVisibility.php, ReadingStatus.php, ReportReason.php,
    ├── ModerationActionType.php, RestrictionType.php
    └── NotificationCategory.php
```

---

## 3. Middleware

### 3.1 `EnsureSocialMember` (alias `social-member`)

Berbeda dari `EnsureActiveMember` yang ada:

```php
final class EnsureSocialMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user instanceof User) {
            return response()->json(['success' => false, 'code' => 'unauthenticated',
                'message' => 'Unauthenticated.'], 401);
        }
        if ($user->status !== 'active') {
            return response()->json(['success' => false, 'code' => 'account_inactive',
                'message' => 'Akun Anda tidak aktif.'], 403);
        }
        $member = $user->member;
        $isActive = $member
            && $member->status === 'active'
            && ! empty($member->member_id)
            && ! empty($member->membership_type_id);

        if (! $isActive && ! $this->testerBypass($user)) {
            return response()->json(['success' => false, 'code' => 'membership_required',
                'message' => 'Fitur ini hanya untuk anggota perpustakaan aktif.'], 403);
        }
        // PENTING: resolver TIDAK diganti; controller tetap menerima User.
        return $next($request);
    }
}
```

Perbedaan kunci: `EnsureActiveMember` melakukan `$request->setUserResolver(fn () => $member)` (baris 90–92). Middleware baru tidak melakukannya agar `user_id` tetap tersedia untuk relasi sosial dan notifikasi.

### 3.2 `EnsureNotRestricted` (alias `social-allowed:comment`)

Memeriksa `user_restrictions` aktif (`is_active=1`, `starts_at <= now`, `ends_at IS NULL OR ends_at > now`) untuk tipe yang diminta; 403 `feature_restricted` dengan `ends_at` agar klien dapat menampilkan masa berlaku.

### 3.3 Registrasi

`bootstrap/app.php` → tambah alias `social-member`, `social-allowed`. Rate limiter ditambahkan di `AppServiceProvider@boot` (lihat `06` §6).

---

## 4. Model & Relasi

| Model | Relasi utama |
|---|---|
| `UserProfile` | `belongsTo(User)`, scope `visibleTo` |
| `UserPrivacySettings` | `belongsTo(User)` |
| `UserFollow` | `belongsTo(User,'follower_id')`, `belongsTo(User,'following_id')` |
| `FollowRequest` | requester/target + scope `pending()` |
| `UserBlock`/`UserMute` | blocker/blocked, muter/muted |
| `UserBookEntry` | `belongsTo(User)`, `belongsTo(Book)`; scope `forStatus()` |
| `ReadingList` | `belongsTo(User)`, `hasMany(ReadingListItem)`, `hasMany(ReadingListFollow)`, `belongsTo(sourceList)`; `SoftDeletes`; scope `visibleTo` |
| `BookRating` | `belongsTo(Book)`, `belongsTo(User)` |
| `BookComment` | `belongsTo(Book)`, `belongsTo(User)`, `belongsTo(parent)`, `hasMany(replies)`, `hasMany(likes)`; `SoftDeletes`; scope `visibleTo` |
| `ModerationAction` | `belongsTo(case)`, `belongsTo(moderator)`, `belongsTo(reversedAction)`; `$timestamps=false`, hanya `created_at` |
| `UserRestriction` | scope `active()` |
| `ContentReport` | `morphTo` **tidak** dipakai; akses via `reportable_type` eksplisit + resolver map (menghindari morph map global) |

Tambahan pada model existing:

```php
// User.php
public function socialProfile() { return $this->hasOne(UserProfile::class); }
public function privacySettings() { return $this->hasOne(UserPrivacySettings::class); }
public function following() { return $this->belongsToMany(User::class, 'user_follows', 'follower_id', 'following_id'); }
public function followers() { return $this->belongsToMany(User::class, 'user_follows', 'following_id', 'follower_id'); }
public function readingEntries() { return $this->hasMany(UserBookEntry::class); }
public function readingLists() { return $this->hasMany(ReadingList::class); }
public function ratings() { return $this->hasMany(BookRating::class); }
public function comments() { return $this->hasMany(BookComment::class); }
public function hasActiveMembership(): bool { /* BR-02 */ }
public function isBlockedWith(User $other): bool { /* dua arah */ }
public function isMutedBy(User $viewer): bool { ... }
```

Model existing yang **tidak** diubah relasinya: `Borrowing`, `BookCopy`, `FineCase`, `MembershipApplication`.

---

## 5. Service Layer

### 5.1 `SocialAccessService` (inti)

```php
final class SocialAccessService
{
    public function relationship(User $viewer, User $owner): array; // following, followed_by, mutual, requested, muted
    public function isBlocked(User $a, User $b): bool;               // dua arah, cached 60s
    public function canViewProfile(User $viewer, User $owner): bool;  // private/block/status
    public function canViewContent(?User $viewer, SocialVisibility $v, User $owner): bool;
    public function assertCanViewContent(...): void;                  // throw SocialAccessException
    public function blockedUserIds(User $viewer): array;              // cache 60s, untuk listing
    public function clearFor(User $user): void;                       // invalidasi cache + privacy_epoch++
}
```

Aturan evaluasi tunggal (urutan `04` §4). Semua listing memakai `SocialAccessService`; tidak ada controller yang menulis ulang logika blok.

### 5.2 `ProfileService`

- `ensureFor(User $user): UserProfile` — buat profil + privacy default secara idempotent (`firstOrCreate`), gunakan transaksi + tangani race (unique violation → baca ulang).
- `update(User $user, array $data)` — display_name, bio.
- `overview(User $owner, ?User $viewer)` — statistik + tab yang boleh dilihat (tanpa query `borrowings` detail; hanya `COUNT`).

### 5.3 `UsernameService`

- `normalize(string): string` (lowercase, trim, transliterasi sederhana).
- `validate(string, ?User $except): void` (regex BR-07, reserved BR-09, unique).
- `generateFrom(string $name): string` (slug + suffix numeric, loop maksimum 20).
- `change(User $user, string $username)` (cooldown BR-11 + audit).

### 5.4 `FollowService`

```php
follow(User $actor, User $target): FollowResult   // direct | requested | already
unfollow(User $actor, User $target): void
removeFollower(User $owner, User $follower): void
accept(User $owner, int $requestId): void          // transaksi: lock request, insert follow, update counter
reject(User $owner, int $requestId): void
cancel(User $requester, int $requestId): void
```

Transaksi `accept`: `lockForUpdate` pada `follow_requests`, validasi `status='pending'`, `insertOrIgnore('user_follows')`, update counter profil **hanya bila insert benar-benar terjadi**, lalu event `FollowAccepted` setelah commit.

### 5.5 `ReadingCollectionService`

- `upsert(User, Book, ReadingStatus, bool $isFavorite)` dengan aturan transisi waktu (§`05` 7.1).
- `remove(User, Book)`.
- `stats(User): array` dari agregasi `GROUP BY status` + `COUNT(is_favorite)`.
- Counter `books_read_count` diupdate hanya saat transisi masuk/keluar `read` (bandingkan status lama).

### 5.6 `ReadingListService`

- `create/update/delete` (soft), `syncCover`, `addBooks`, `removeBook`, `reorder`.
- `reorder` wajib memvalidasi: himpunan `book_id` sama persis dengan isi list sekarang, tidak ada duplikat, seluruh `position` 0..n-1.
- `copy(User $actor, ReadingList $source)`: transaksi, validasi `allow_copy`, salin item, atribusi `source_list_id`.
- `visibleListsFor(User $owner, ?User $viewer)`.

### 5.7 `RatingService`

```php
set(User $user, Book $book, float $value): RatingSummary;
remove(User $user, Book $book): RatingSummary;
summary(Book $book, ?User $viewer): array;
```

`set/remove` dalam transaksi: `lockForUpdate()` baris `books`, upsert/delete rating, `recountForBook()` (`UPDATE books SET rating_avg=?, rating_count=?`), invalidasi cache. **Tidak** memakai accessor `Book::average_rating`.

### 5.8 `CommentService`

```php
create(User $author, Book $book, string $body, bool $spoiler, ?int $parentId): BookComment;
update(User $author, BookComment $c, string $body, bool $spoiler): BookComment;
deleteByAuthor(User $author, BookComment $c): void;      // soft delete / tombstone
hide/removeByModerator(ModerationAction $action): void;
like/unlike(User $user, BookComment $c): array;
paginateFor(Book $book, ?User $viewer, string $sort): LengthAwarePaginator;
```

- Sanitasi: `strip_tags`, normalisasi newline, batas 2.000 karakter (validasi ganda di FormRequest + service).
- `parent_id` divalidasi buku sama dan induk bukan balasan.
- Like idempoten memakai `insertOrIgnore`; counter diupdate hanya bila `affected > 0`.
- Serializer menyertakan `author_badge_rating` dengan query `book_ratings` yang di-*batch* (satu query untuk seluruh halaman, bukan per komentar).

### 5.9 `ModerationService`

```php
openOrAttachCase(ContentReport $report): ModerationCase;
act(User $moderator, ModerationCase $case, ModerationActionType $action, array $payload): ModerationAction;
reverse(User $moderator, ModerationAction $action, string $reason): ModerationAction;
restrict(User $target, RestrictionType $type, ?Carbon $until, array $meta): UserRestriction;
suspend(User $target, Carbon $until, string $reason): void;
```

Setiap `act` dalam transaksi tunggal: validasi transisi, simpan snapshot (`target_snapshot`), ubah objek target, tulis `moderation_actions`, `AuditLogger::log('community.action.*')`, dan event notifikasi setelah commit.

### 5.10 `NotificationService` (ekstensi, bukan duplikasi)

`NotificationOrchestratorService` diperluas, bukan diganti:

```php
public function dispatchForUser(
    int $userId, string $eventType, array $payload = [],
    ?array $channels = null, ?string $idempotencyKey = null
): void;
```

- Resolusi member: bila `user.member` ada → delegate perilaku lama (kompatibel); jika tidak → jalur user-level (in-app + push, email opsional).
- `NotificationCategory` dipetakan dari `event_type` (config `notifications.category_map`).
- Sumber channel: `NotificationPreferenceRepository::resolveChannelsForUser()` (baru) dengan fallback `resolveChannels()` lama.

---

## 6. Policy & Gate

| Policy | Method | Aturan |
|---|---|---|
| `UserProfilePolicy` | `view` | block → false; private → owner/follower; `hide_from_search` hanya untuk listing |
| | `update` | hanya owner |
| `ReadingListPolicy` | `view` | `SocialAccessService::canViewContent` + status list |
| | `update`/`delete`/`manageBooks` | owner |
| | `follow` | visibility + `allow_save` + bukan owner |
| | `copy` | visibility + `allow_copy` + active member |
| `BookCommentPolicy` | `view` | status visible, bukan blocked, parent visible |
| | `update`/`delete` | owner + belum dihapus moderator |
| | `like` | visible + member + bukan blocked + belum like? (idempoten) |
| `ContentReportPolicy` | `create` | member; bukan objek sendiri |
| `ModerationActionPolicy` | `act` | permission `community.content.moderate`/`community.users.*` sesuai aksi |

Policy didaftarkan otomatis (Laravel 12 discovery) atau eksplisit di `AppServiceProvider` bila diperlukan.

---

## 7. Event → Listener → Job

| Event | Payload | Listener | Efek |
|---|---|---|---|
| `FollowCreated` | actor, target | `NotifyFollowCreated` | notifikasi `COMMUNITY_FOLLOW` |
| `FollowRequested` | requester, target | `NotifyFollowRequested` | notifikasi `COMMUNITY_FOLLOW_REQUEST` |
| `FollowAccepted` | owner, requester | `NotifyFollowAccepted` | notifikasi `COMMUNITY_FOLLOW_ACCEPTED` |
| `CommentCreated` | comment, book | `NotifyCommentActivity` | `COMMENT_REPLY` ke induk, mention |
| `CommentLiked` | comment, actor | `NotifyCommentLiked` | debounce 60 detik |
| `ReadingListFollowed` | list, actor | `NotifyListFollowed` | notifikasi pemilik |
| `ModerationActionTaken` | action | `NotifyModerationAction` | notifikasi ke pemilik konten |
| `AppealDecided` | appeal | `NotifyAppealDecided` | notifikasi ke pemohon |

Semua listener implement `ShouldQueue`, memakai koneksi `notifications` (existing), dan memanggil `dispatchForUser` setelah commit. Event di-dispatch **di dalam** `DB::afterCommit()` pada service.

---

## 8. Error Handling & Taksonomi

Gunakan `ApiResponse::errorResponse` dengan `code` stabil:

| HTTP | `code` | Kapan |
|---|---|---|
| 401 | `unauthenticated` | Tanpa/expired token |
| 403 | `account_inactive` | `users.status != active` |
| 403 | `membership_required` | Guest pada endpoint interaktif |
| 403 | `feature_restricted` | Sanksi aktif (`ends_at` disertakan) |
| 403 | `forbidden_visibility` | Konten followers/private |
| 404 | `not_found` | Objek tidak ada **atau** diblokir/tidak berhak |
| 409 | `username_taken` | Username sudah dipakai |
| 409 | `request_not_pending` | Accept/reject request yang sudah selesai |
| 422 | `validation_error` | FormRequest gagal |
| 422 | `reply_depth_exceeded` | Balasan pada balasan |
| 422 | `parent_deleted` | Balasan pada induk terhapus |
| 422 | `list_item_duplicate` | Buku duplikat dalam list (single add) |
| 422 | `order_mismatch` | Reorder tidak cocok dengan isi list |
| 429 | `rate_limited` | Limiter sosial |
| 429 | `username_cooldown` | Ganti username terlalu cepat |

`Handler` global tidak diubah; controller mengembalikan `errorResponse` secara eksplisit agar konsisten dengan controller existing.

---

## 9. Cache & Konsistensi

| Cache | Key | TTL | Invalidasi |
|---|---|---|---|
| Profil publik | `profile:{username}:{viewerTier}` | 60 s | update profil/privacy/block/follow |
| Relationship | `rel:{viewer}:{owner}` | 60 s | follow/unfollow/block |
| Rating summary buku | `book:{id}:rating` | 120 s | rating set/remove |
| Daftar blocked viewer | `blocked:{viewer}` | 60 s | block/unblock |
| Statistik profil | `profile:stats:{user}:{tier}` | 120 s | entry/list/rating mutation |

`privacy_epoch` (naik pada perubahan privasi/blok) disertakan pada key sehingga perubahan langsung berlaku meski cache belum dihapus manual (defense in depth).

---

## 10. Penyesuaian Komponen Existing (tanpa merusak)

| Komponen | Perubahan | Kompatibilitas |
|---|---|---|
| `routes/api.php` | tambah grup `mobile/social`, `community`, perluas `mobile/notifications` | Route lama tidak diubah |
| `ReviewController` | tetap ada; pada Fase 3 menjadi adapter: `GET` ulasan lama membaca `book_comments`/`book_ratings` bila query `?source=legacy` (default tetap legacy sampai Fase 6) | Klien Android lama tidak rusak |
| `Book` | `getAverageRatingAttribute` dialihkan ke `rating_avg` (dengan fallback hitung legacy bila kolom 0 dan review ada) | Kontrak JSON lama tetap `average_rating` |
| `BookFavoriteController` | menulis `user_book_entries.is_favorite` + tetap menulis `book_favorites` selama transisi | Endpoint `/favorites/*` tetap |
| `NotificationOrchestratorService` | tambah `dispatchForUser`, `category`, user-level | `dispatch(memberId)` tetap |
| `NotificationPreferenceRepository` | tambah `resolveChannelsForUser`, `getOrCreateForUser` | method lama tetap |
| `RolePermissionSeeder` | tambah 9 permission + pemetaan role | Idempoten (`updateOrCreate`) |
| `EnsureActiveMember` | **tidak diubah** | Endpoint mobile lama tetap memakai resolver Member |
| `settings` | key `community.*` | Tidak mengubah key existing |

---

## 11. Observability

- Log terstruktur: `social.follow`, `social.comment.create`, `community.action`, `community.appeal.decide` (actor, target, ip, ua).
- Metrik query lambat: log `QueryExecuted > 200 ms` untuk endpoint sosial.
- Command reconcile menulis ringkasan selisih (lihat `07` §10.1).
- Semua exception domain (`SocialAccessException`, `ModerationException`) memiliki `code` untuk pemetaan respon.

---

## 12. Backward Compatibility Checklist (Backend)

- [ ] Route lama tidak berubah path/method.
- [ ] `active-member` tidak diubah.
- [ ] Response notifikasi lama tetap memuat `type` dan `is_read`.
- [ ] `book_favorites` tetap ditulis sampai Fase 6.
- [ ] `Book::average_rating` tetap ada dan tipenya sama.
- [ ] Tabel legacy tidak di-drop.
- [ ] Test regresi sirkulasi/denda tetap dijalankan setiap fase.
