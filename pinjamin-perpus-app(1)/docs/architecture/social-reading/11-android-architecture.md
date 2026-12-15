# 11 — ANDROID ARCHITECTURE

Status: **DESIGN ONLY.**

Mengikuti arsitektur aktual: **satu modul**, `AndroidViewModel` + `StateFlow`, repository tipis di atas Retrofit, DI manual (`ApiConfig.provideApiService(authPreferences)`), tanpa Hilt/Room/Paging.

---

## 1. Lapisan

```
UI (Composable)  ──collectAsState / event lambda──►  ViewModel (AndroidViewModel)
                                                        │
                                                        ▼
                                                  Repository (suspend + Flow)
                                                        │
                                                        ▼
                                            ApiService (Retrofit, Response<T>)
                                                        │
                                                        ▼
                                            ApiResponse<T> / PaginationInfo
```

| Lapisan | Aturan | Contoh existing |
|---|---|---|
| Screen | `@Composable` stateful + stateless `*Content` | `BookDetailScreen` |
| ViewModel | Satu per layar/flow; `StateFlow` untuk state, `Channel`/`SharedFlow` untuk one-shot event | `BookDetailViewModel` |
| Repository | Tanpa logika UI; mengubah `Response` → hasil domain (sealed) | `BookRepository` |
| DTO | `@SerializedName`, semua nullable bila server bisa null | `RatingCommentResponse.kt` |
| Auth | Token dari `AuthPreferences` via interceptor | `ApiConfig` |

**Tidak** memperkenalkan Hilt, UseCase layer, atau MVI framework baru. Bila sebuah fitur membutuhkan logika lintas-VM (mis. sinkronisasi status follow), tempatkan di `SocialSessionState` (object dengan `MutableStateFlow`), bukan di ViewModel bersama.

---

## 2. Struktur File Baru

```
app/src/main/java/com/pinjaminperpus/mobile_android/
├── data/
│   ├── remote/response/
│   │   ├── SocialProfileResponse.kt
│   │   ├── PrivacySettingsResponse.kt
│   │   ├── FollowResponse.kt          (FollowResult, FollowUser, FollowRequestItem)
│   │   ├── ReadingCollectionResponse.kt
│   │   ├── ReadingListResponse.kt
│   │   ├── CommentResponse.kt         (CommentItem, CommentAuthor, LikeResult)
│   │   └── ModerationResponse.kt      (RestrictionItem, AppealItem, ReportReason)
│   └── repository/
│       ├── SocialProfileRepository.kt
│       ├── FollowRepository.kt
│       ├── ReadingCollectionRepository.kt
│       ├── ReadingListRepository.kt
│       ├── CommentRepository.kt
│       └── ModerationRepository.kt
├── ui/viewmodel/
│   ├── OwnProfileViewModel.kt
│   ├── PublicProfileViewModel.kt
│   ├── PrivacySettingsViewModel.kt
│   ├── FollowListViewModel.kt        (dipakai 4 layar, mode parameter)
│   ├── ReadingCollectionViewModel.kt
│   ├── ReadingListEditorViewModel.kt
│   ├── ReadingListDetailViewModel.kt
│   ├── CommentSectionViewModel.kt
│   ├── NotificationPreferencesViewModel.kt
│   └── ModerationNoticeViewModel.kt
├── ui/screens/social/                (layar A-SR-01..23)
└── ui/components/social/             (komponen §10-8)
```

`ApiService.kt` diperluas (bukan diganti): tambahkan deklarasi endpoint sosial ke interface yang sama agar satu instance Retrofit dipakai.

---

## 3. Auth & Capability State

### 3.1 Masalah yang Harus Diselesaikan

Saat ini `AuthPreferences` menyimpan `member_id`, `user_id`, `role`, `account_type`, `can_use_member_features`. Untuk sosial dibutuhkan `username`, `display_name`, `is_member`, `restricted_until`.

### 3.2 Rancangan

```kotlin
data class SocialCapabilities(
    val isAuthenticated: Boolean,
    val isActiveMember: Boolean,
    val username: String?,
    val displayName: String?,
    val avatarUrl: String?,
    val restrictedUntil: String? = null,
    val pendingFollowRequests: Int = 0
)

object SocialSessionState {
    private val _state = MutableStateFlow(SocialCapabilities(false, false, null, null, null))
    val state: StateFlow<SocialCapabilities> = _state.asStateFlow()
    fun update(caps: SocialCapabilities) { _state.value = caps }
    fun clear() { _state.value = SocialCapabilities(false, false, null, null, null) }
}
```

- Diisi dari `GET /api/mobile/social/profile/me` setelah login sukses dan saat app resume (maks 1×/5 menit).
- `AuthViewModel` memanggil `loadSocialCapabilities()`; logout → `clear()`.
- UI memakai `state` hanya untuk menyembunyikan kontrol; server tetap sumber kebenaran.

### 3.3 Penyimpanan Tambahan

Tambahkan key ke `AuthPreferences`: `social_username`, `social_display_name`, `social_avatar`, `is_active_member`. Tetap memakai DataStore + `EncryptedAuthStorage` untuk token.

---

## 4. Pola ViewModel

Contoh standar (dipakai di semua layar baru):

```kotlin
class PublicProfileViewModel(app: Application, private val usernameArg: String)
    : AndroidViewModel(app) {

    private val repo = FollowRepository(
        ApiConfig.provideApiService(AuthPreferences(app))
    )

    private val _state = MutableStateFlow(PublicProfileUiState())
    val state: StateFlow<PublicProfileUiState> = _state.asStateFlow()

    private val _events = Channel<UiEvent>(Channel.BUFFERED)
    val events: Flow<UiEvent> = _events.receiveAsFlow()

    fun load() = viewModelScope.launch {
        _state.update { it.copy(loading = true, error = null) }
        repo.profile(usernameArg).fold(
            onSuccess = { _state.update { s -> s.copy(loading = false, profile = it) } },
            onFailure = { _state.update { s -> s.copy(loading = false, error = mapError(it)) } }
        )
    }

    fun toggleFollow() { /* optimistic + rollback + event snackbar */ }
}
```

```kotlin
data class PublicProfileUiState(
    val loading: Boolean = true,
    val refreshing: Boolean = false,
    val profile: SocialProfileResponse? = null,
    val error: UiError? = null,
    val followBusy: Boolean = false
)

sealed interface UiEvent {
    data class Snackbar(val message: String) : UiEvent
    data class Navigate(val route: String) : UiEvent
    data object MembershipRequired : UiEvent
}
```

Aturan:
- Tidak ada `Context` di ViewModel selain `Application` (pola existing).
- Satu `UiState` per layar; gunakan `copy` (immutable).
- Optimistic update wajib menyimpan state lama untuk rollback.
- Error dipetakan ke `UiError` (sealed) agar UI dapat membedakan jaringan/403/404/422/429.

---

## 5. Repository & Error Mapping

```kotlin
sealed interface ApiResult<out T> {
    data class Success<T>(val data: T) : ApiResult<T>
    data class HttpError(val code: Int, val message: String, val errorCode: String?) : ApiResult<Nothing>
    data class NetworkError(val cause: Throwable) : ApiResult<Nothing>
}

suspend fun <T> safeCall(block: suspend () -> Response<ApiResponse<T>>): ApiResult<T>
```

- `HttpError.code` dari `response.code()`; `errorCode` dari body `code`.
- 401 → `AuthPreferences.clear()` + event logout (pola `api.ts` web).
- 403 `membership_required` → event `MembershipRequired`.
- 403 `feature_restricted` → event dengan `ends_at`.
- 404 → state "konten tidak tersedia" (tanpa retry otomatis).
- 429 → Snackbar dengan `Retry-After` bila tersedia.

`safeCall` ditempatkan di `data/remote/SafeCall.kt` dan dipakai repository baru; repository lama tidak diubah agar regresi terkendali.

---

## 6. DTO & Pemetaan

### 6.1 DTO baru (ringkas)

```kotlin
data class SocialProfileResponse(
    @SerializedName("username") val username: String,
    @SerializedName("display_name") val displayName: String,
    @SerializedName("bio") val bio: String? = null,
    @SerializedName("avatar_url") val avatarUrl: String? = null,
    @SerializedName("is_self") val isSelf: Boolean = false,
    @SerializedName("profile_visibility") val profileVisibility: String = "public",
    @SerializedName("relationship") val relationship: RelationshipResponse? = null,
    @SerializedName("stats") val stats: ProfileStats = ProfileStats(),
    @SerializedName("tabs") val tabs: ProfileTabs = ProfileTabs(),
    @SerializedName("capabilities") val capabilities: CapabilitiesResponse = CapabilitiesResponse()
)

data class CommentAuthor(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("display_name") val displayName: String,
    @SerializedName("avatar_url") val avatarUrl: String? = null,
    @SerializedName("badge_rating") val badgeRating: Double? = null
)

data class CommentItem(
    @SerializedName("id") val id: Int,
    @SerializedName("body") val body: String,
    @SerializedName("is_spoiler") val isSpoiler: Boolean = false,
    @SerializedName("status") val status: String = "visible",
    @SerializedName("liked_count") val likedCount: Int = 0,
    @SerializedName("replies_count") val repliesCount: Int = 0,
    @SerializedName("liked_by_me") val likedByMe: Boolean = false,
    @SerializedName("is_mine") val isMine: Boolean = false,
    @SerializedName("author") val author: CommentAuthor,
    @SerializedName("replies_preview") val repliesPreview: List<CommentItem> = emptyList(),
    @SerializedName("created_at") val createdAt: String? = null
)
```

### 6.2 Perubahan DTO existing

| DTO | Perubahan | Alasan |
|---|---|---|
| `BookRatingResponse.rating` | `Int` → `Double` (atau `Float`) | 0.5–5 |
| `BookRatingsResponse` | `averageRating: Double?`, `myRating: Double?` | idem |
| `BookDetailResponse` | tambah `ratingSummary: BookRatingsResponse?` | ringkasan di luar tab |
| `ReviewResponse` (legacy) | tetap dipertahankan selama masa transisi | kompatibilitas |
| `NotificationResponse` | tambah `category`, `deepLink`, `groupKey` | kategori & grouping |

**Catatan:** `RatingCommentResponse.kt` memiliki komentar "anticipated endpoints". Kontrak final ada di `09`: rating summary `GET /api/mobile/catalog/books/{book}/ratings`, simpan/hapus `PUT/DELETE /api/mobile/ratings/{book}`, komentar `GET/POST /api/mobile/catalog/books/{book}/comments`, edit/hapus `PATCH/DELETE /api/mobile/comments/{comment}` (ADR-SR-021). Komentar TODO diganti setelah backend tersedia.

---

## 7. Navigasi

`Navigation.kt` diperluas dengan route di `10` §2. Pola argumen mengikuti yang ada:

```kotlin
data object PublicProfile : Screen("public_profile/{username}") {
    fun createRoute(username: String) = "public_profile/${Uri.encode(username)}"
}
data object ReadingListDetail : Screen("reading_list/{listId}") {
    fun createRoute(listId: Int) = "reading_list/$listId"
}
data object CommentsDeepLink : Screen("book_detail/{bookId}?commentId={commentId}&tab={tab}") {
    fun createRoute(bookId: Int, commentId: Int? = null) = ...
}
```

- Bottom nav tetap tampil hanya pada 4 route utama; layar sosial adalah turunan (tanpa bottom nav, kecuali Profil).
- Deep link FCM: `MainActivity` → `PinjamInNavigation(openNotificationsOnStart, pendingNotificationId)` sudah menangani notifikasi; tambahkan `pendingDeepLink: String?` dan parsing di `NavHost` start.
- Back dari profil publik kembali ke komentar dengan mempertahankan state (navigation `saveState/restoreState` untuk route detail buku).

---

## 8. Pagination

Tidak memakai Paging 3. Pola konsisten:

```kotlin
data class PagingState<T>(
    val items: List<T> = emptyList(),
    val page: Int = 1,
    val lastPage: Int = 1,
    val loadingMore: Boolean = false,
    val endReached: Boolean = false
)

fun loadMore() {
    if (state.value.paging.loadingMore || state.value.paging.endReached) return
    viewModelScope.launch { /* page+1 → append + dedupe by id */ }
}
```

- Dedupe berdasarkan `id` (mencegah duplikat saat refresh bersamaan).
- Trigger: `LazyListState` — `derivedStateOf { lastVisibleIndex >= total - 3 }`.
- Saat refresh (`pull-to-refresh`), reset ke halaman 1 dan ganti list.

---

## 9. Sinkronisasi Lintas Layar

| Perubahan | Dampak | Mekanisme |
|---|---|---|
| Follow/unfollow di profil publik | Followers list & profil sendiri | `SocialSessionState` + reload saat layar resume (`LifecycleResumeEffect`) |
| Rating di detail buku | Badge rating pada komentar | Reload komentar saat kembali dari sheet rating |
| Tambah buku ke koleksi | Tab Buku profil | Invalidate flag `collectionDirty` di `SocialSessionState` |
| Edit profil | Header profil di semua layar | `SocialSessionState.update` |
| Notifikasi dibaca | Badge AppBar | `NotificationRepository` unread flow |

Tidak ada event bus global baru selain `SocialSessionState` (StateFlow), cukup untuk kebutuhan ini.

---

## 10. Testing Hook (Android)

- ViewModel diuji dengan fake repository (interface). Karena tidak ada DI framework, buat repository sebagai `interface` + `Default...Repository` agar bisa di-fake tanpa menambah dependency.
- Composable diuji dengan `createComposeRule` (dependency sudah ada: `ui-test-junit4`).
- Skenario minimum ada di `15-testing-strategy.md` §4.

---

## 11. Prinsip yang Tidak Dilanggar

1. Tidak menambah dependency Gradle untuk fitur ini (reorder, rating, paging dibuat manual).
2. Tidak mengubah `MainActivity`, `ApiConfig` base URL, atau mekanisme token.
3. Tidak mengganti `AndroidViewModel` menjadi `ViewModel` murni untuk layar baru (konsistensi).
4. Tidak memindahkan logika otorisasi ke klien.
5. Tidak menyimpan data sosial sensitif di DataStore selain field sesi minimal.
