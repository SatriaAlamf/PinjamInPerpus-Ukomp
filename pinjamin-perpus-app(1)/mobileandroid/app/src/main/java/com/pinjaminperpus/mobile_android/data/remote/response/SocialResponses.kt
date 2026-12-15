package com.pinjaminperpus.mobile_android.data.remote.response

import com.google.gson.annotations.SerializedName

// ==================== SOCIAL PROFILES ====================

data class SocialProfileResponse(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String,
    @SerializedName("display_name") val displayName: String,
    @SerializedName("bio") val bio: String? = null,
    @SerializedName("avatar_url") val avatarUrl: String? = null,
    @SerializedName("is_self") val isSelf: Boolean = false,
    @SerializedName("profile_visibility") val profileVisibility: String = "public",
    @SerializedName("relationship") val relationship: SocialRelationshipResponse? = null,
    @SerializedName("stats") val stats: SocialStatsResponse = SocialStatsResponse(),
    @SerializedName("tabs") val tabs: SocialTabsResponse = SocialTabsResponse(),
    @SerializedName("capabilities") val capabilities: SocialCapabilitiesResponse = SocialCapabilitiesResponse(),
    @SerializedName("counts") val counts: SocialCountsResponse? = null,
    @SerializedName("pending_follow_requests") val pendingFollowRequests: Int = 0,
    @SerializedName("unread_notifications") val unreadNotifications: Int = 0
)

data class SocialRelationshipResponse(
    @SerializedName("status") val status: String = "not_following",
    @SerializedName("mutual") val mutual: Boolean = false,
    @SerializedName("followed_by") val followedBy: Boolean = false,
    @SerializedName("following") val following: Boolean = false,
    @SerializedName("requested") val requested: Boolean = false,
    @SerializedName("muted") val muted: Boolean = false,
    @SerializedName("blocked") val blocked: Boolean = false
)

data class SocialStatsResponse(
    @SerializedName("books_read") val booksRead: Int = 0,
    @SerializedName("followers") val followers: Int = 0,
    @SerializedName("following") val following: Int = 0,
    @SerializedName("lists") val lists: Int = 0,
    @SerializedName("borrow_count") val borrowCount: Int = 0
)

data class SocialTabsResponse(
    @SerializedName("overview") val overview: Boolean = true,
    @SerializedName("books") val books: Boolean = false,
    @SerializedName("lists") val lists: Boolean = false,
    @SerializedName("ratings") val ratings: Boolean = false
)

data class SocialCapabilitiesResponse(
    @SerializedName("can_follow") val canFollow: Boolean = false,
    @SerializedName("can_create_list") val canCreateList: Boolean = false,
    @SerializedName("can_rate") val canRate: Boolean = false,
    @SerializedName("can_comment") val canComment: Boolean = false,
    @SerializedName("can_moderate") val canModerate: Boolean = false,
    @SerializedName("membership_status") val membershipStatus: String = "guest",
    @SerializedName("restricted_until") val restrictedUntil: String? = null
)

data class SocialCountsResponse(
    @SerializedName("collection") val collection: Int = 0,
    @SerializedName("ratings") val ratings: Int = 0,
    @SerializedName("comments") val comments: Int = 0
)

data class SocialUserSummaryResponse(
    @SerializedName("user_id") val userId: Int,
    @SerializedName("username") val username: String? = null,
    @SerializedName("display_name") val displayName: String,
    @SerializedName("avatar_url") val avatarUrl: String? = null,
    @SerializedName("mutual") val mutual: Boolean = false,
    @SerializedName("following") val following: Boolean = false,
    @SerializedName("followed_by") val followedBy: Boolean = false,
    @SerializedName("is_self") val isSelf: Boolean = false,
    @SerializedName("is_muted") val isMuted: Boolean = false,
    @SerializedName("request_id") val requestId: Int? = null,
    @SerializedName("requested_at") val requestedAt: String? = null
)

data class SocialFollowResultResponse(
    @SerializedName("status") val status: String,
    @SerializedName("followers_count") val followersCount: Int = 0,
    @SerializedName("mutual") val mutual: Boolean = false,
    @SerializedName("request_id") val requestId: Int? = null
)

data class SocialPrivacyResponse(
    @SerializedName("profile_visibility") val profileVisibility: String = "public",
    @SerializedName("collection_visibility") val collectionVisibility: String = "followers",
    @SerializedName("ratings_visibility") val ratingsVisibility: String = "followers",
    @SerializedName("followers_list_visibility") val followersListVisibility: String = "public",
    @SerializedName("following_list_visibility") val followingListVisibility: String = "public",
    @SerializedName("lists_default_visibility") val listsDefaultVisibility: String = "public",
    @SerializedName("allow_mentions") val allowMentions: Boolean = true,
    @SerializedName("hide_from_search") val hideFromSearch: Boolean = false
)

data class SocialUsernameResponse(
    @SerializedName("username") val username: String,
    @SerializedName("username_changed_at") val usernameChangedAt: String? = null
)

// ==================== REQUESTS ====================

data class SocialUpdateProfileRequest(
    @SerializedName("display_name") val displayName: String? = null,
    @SerializedName("bio") val bio: String? = null
)

data class SocialChangeUsernameRequest(
    @SerializedName("username") val username: String
)

data class SocialUpdatePrivacyRequest(
    @SerializedName("collection_visibility") val collectionVisibility: String? = null,
    @SerializedName("ratings_visibility") val ratingsVisibility: String? = null,
    @SerializedName("followers_list_visibility") val followersListVisibility: String? = null,
    @SerializedName("following_list_visibility") val followingListVisibility: String? = null,
    @SerializedName("lists_default_visibility") val listsDefaultVisibility: String? = null,
    @SerializedName("allow_mentions") val allowMentions: Boolean? = null,
    @SerializedName("hide_from_search") val hideFromSearch: Boolean? = null
)

data class SocialUserTargetRequest(
    @SerializedName("username") val username: String? = null,
    @SerializedName("user_id") val userId: Int? = null
)

data class SocialAvatarRequest(
    @SerializedName("avatar_base64") val avatarBase64: String
)

// ==================== PAGINATION WRAPPER ====================

data class SocialPaginatedResponse<T>(
    @SerializedName("success") val success: Boolean = false,
    @SerializedName("message") val message: String = "",
    @SerializedName("data") val data: List<T>? = null,
    @SerializedName("pagination") val pagination: PaginationInfo? = null
)

// ==================== READING COLLECTION (PHASE 2) ====================

data class CollectionBookResponse(
    @SerializedName("id") val id: Int,
    @SerializedName("title") val title: String,
    @SerializedName("author") val author: String = "",
    @SerializedName("cover") val cover: String? = null,
    @SerializedName("cover_url") val coverUrl: String? = null,
    @SerializedName("average_rating") val averageRating: Double = 0.0
)

data class CollectionEntryResponse(
    @SerializedName("book") val book: CollectionBookResponse? = null,
    @SerializedName("status") val status: String = "want_to_read",
    @SerializedName("is_favorite") val isFavorite: Boolean = false,
    @SerializedName("started_at") val startedAt: String? = null,
    @SerializedName("finished_at") val finishedAt: String? = null,
    @SerializedName("updated_at") val updatedAt: String? = null
)

/**
 * Item tab "Rating" profil: buku yang pernah dinilai pengguna,
 * tanpa ulasan teks (konsep Social Reading revisi).
 */
data class ProfileRatingResponse(
    @SerializedName("book") val book: CollectionBookResponse? = null,
    @SerializedName("rating") val rating: Double = 0.0,
    @SerializedName("rated_at") val ratedAt: String? = null
)

// ==================== BERANDA SOCIAL READING ====================

/**
 * Aktor aktivitas beranda (pembaca yang diikuti).
 */
data class SocialActivityActorResponse(
    @SerializedName("id") val id: Int,
    @SerializedName("name") val name: String? = null,
    @SerializedName("username") val username: String? = null,
    @SerializedName("avatar_url") val avatarUrl: String? = null
)

/**
 * Item aktivitas terstruktur beranda (konsep §16.2): rating, komentar,
 * atau perubahan status bacaan dari pembaca yang diikuti.
 */
data class SocialActivityItemResponse(
    @SerializedName("actor") val actor: SocialActivityActorResponse? = null,
    @SerializedName("verb") val verb: String = "",
    @SerializedName("verb_label") val verbLabel: String = "",
    @SerializedName("book") val book: CollectionBookResponse? = null,
    @SerializedName("payload") val payload: Map<String, Any?>? = null,
    @SerializedName("created_at") val createdAt: String? = null
)

/**
 * Respons GET /mobile/social/home.
 */
data class SocialHomeResponse(
    @SerializedName("recommended") val recommended: List<CollectionBookResponse> = emptyList(),
    @SerializedName("followed_activity") val followedActivity: List<SocialActivityItemResponse> = emptyList(),
    @SerializedName("most_commented") val mostCommented: List<CollectionBookResponse> = emptyList(),
    @SerializedName("top_rated") val topRated: List<CollectionBookResponse> = emptyList(),
    @SerializedName("continue") val continueReading: List<CollectionBookResponse> = emptyList()
)

data class CollectionStatsResponse(
    @SerializedName("currently_reading") val currentlyReading: Int = 0,
    @SerializedName("want_to_read") val wantToRead: Int = 0,
    @SerializedName("read") val read: Int = 0,
    @SerializedName("paused") val paused: Int = 0,
    @SerializedName("did_not_finish") val didNotFinish: Int = 0,
    @SerializedName("favorites") val favorites: Int = 0,
    @SerializedName("total") val total: Int = 0
)

data class CollectionUpsertResponse(
    @SerializedName("entry") val entry: CollectionEntryResponse = CollectionEntryResponse(),
    @SerializedName("stats") val stats: CollectionStatsResponse = CollectionStatsResponse()
)

data class CollectionUpdateRequest(
    @SerializedName("status") val status: String,
    @SerializedName("is_favorite") val isFavorite: Boolean? = null
)

// ==================== READING LIST (PHASE 2) ====================

data class ListOwnerResponse(
    @SerializedName("username") val username: String? = null,
    @SerializedName("display_name") val displayName: String = "",
    @SerializedName("avatar_url") val avatarUrl: String? = null
)

data class ReadingListItemResponse(
    @SerializedName("position") val position: Int = 0,
    @SerializedName("note") val note: String? = null,
    @SerializedName("book") val book: CollectionBookResponse? = null
)

data class ReadingListResponse(
    @SerializedName("id") val id: Int,
    @SerializedName("slug") val slug: String,
    @SerializedName("title") val title: String,
    @SerializedName("description") val description: String? = null,
    @SerializedName("visibility") val visibility: String = "public",
    @SerializedName("allow_comments") val allowComments: Boolean = true,
    @SerializedName("items_count") val itemsCount: Int = 0,
    @SerializedName("cover_urls") val coverUrls: List<String> = emptyList(),
    @SerializedName("owner") val owner: ListOwnerResponse? = null,
    @SerializedName("is_owner") val isOwner: Boolean = false,
    @SerializedName("items") val items: List<ReadingListItemResponse> = emptyList(),
    @SerializedName("items_page") val itemsPage: Int = 1,
    @SerializedName("items_last_page") val itemsLastPage: Int = 1,
    @SerializedName("access_revoked") val accessRevoked: Boolean = false,
    @SerializedName("updated_at") val updatedAt: String? = null
)

data class ReadingListRequest(
    @SerializedName("title") val title: String,
    @SerializedName("description") val description: String? = null,
    @SerializedName("visibility") val visibility: String? = null,
    @SerializedName("allow_comments") val allowComments: Boolean? = null
)

data class ReadingListBooksRequest(
    @SerializedName("book_ids") val bookIds: List<Int>
)

data class ReadingListReorderRequest(
    @SerializedName("items") val items: List<ReadingListReorderItem>
)

data class ReadingListReorderItem(
    @SerializedName("book_id") val bookId: Int,
    @SerializedName("position") val position: Int
)

// ==================== RATING & COMMENTS (PHASE 3) ====================

data class RatingSummaryResponse(
    @SerializedName("average_rating") val averageRating: Double = 0.0,
    @SerializedName("ratings_count") val ratingsCount: Int = 0,
    @SerializedName("distribution") val distribution: Map<String, Int> = emptyMap(),
    @SerializedName("my_rating") val myRating: Double? = null,
    @SerializedName("can_rate") val canRate: Boolean = false
)

data class MyRatingSummaryResponse(
    @SerializedName("my_rating") val myRating: Double? = null,
    @SerializedName("can_rate") val canRate: Boolean = false,
    @SerializedName("my_comment_count") val myCommentCount: Int = 0,
    @SerializedName("rating_eligible") val ratingEligible: Boolean = false
)

data class RatingRequest(
    @SerializedName("rating") val rating: Double
)

data class CommentAuthorResponse(
    @SerializedName("user_id") val userId: Int? = null,
    @SerializedName("username") val username: String? = null,
    @SerializedName("display_name") val displayName: String = "",
    @SerializedName("avatar_url") val avatarUrl: String? = null,
    @SerializedName("badge_rating") val badgeRating: Double? = null
)

data class BookCommentResponse(
    @SerializedName("id") val id: Int,
    @SerializedName("body") val body: String,
    @SerializedName("is_spoiler") val isSpoiler: Boolean = false,
    @SerializedName("status") val status: String = "visible",
    @SerializedName("liked_count") val likedCount: Int = 0,
    @SerializedName("replies_count") val repliesCount: Int = 0,
    @SerializedName("liked_by_me") val likedByMe: Boolean = false,
    @SerializedName("is_mine") val isMine: Boolean = false,
    @SerializedName("edited_at") val editedAt: String? = null,
    @SerializedName("created_at") val createdAt: String? = null,
    @SerializedName("author") val author: CommentAuthorResponse = CommentAuthorResponse(),
    @SerializedName("replies_preview") val repliesPreview: List<BookCommentResponse> = emptyList()
)

data class CommentRequest(
    @SerializedName("body") val body: String,
    @SerializedName("is_spoiler") val isSpoiler: Boolean = false
)

data class CommentLikeResponse(
    @SerializedName("liked") val liked: Boolean = false,
    @SerializedName("liked_count") val likedCount: Int = 0
)

// ==================== MODERASI (PHASE 5) ====================

data class ReportReasonResponse(
    @SerializedName("code") val code: String = "",
    @SerializedName("label") val label: String = "",
    @SerializedName("requires_text") val requiresText: Boolean = false
)

data class ReportReasonsResponse(
    @SerializedName("reasons") val reasons: List<ReportReasonResponse> = emptyList()
)

data class CreateReportRequest(
    @SerializedName("reportable_type") val reportableType: String,
    @SerializedName("reportable_id") val reportableId: Int,
    @SerializedName("reason_code") val reasonCode: String,
    @SerializedName("reason_text") val reasonText: String? = null
)

data class CreateReportResponse(
    @SerializedName("report_id") val reportId: Int = 0,
    @SerializedName("status") val status: String = "pending",
    @SerializedName("duplicate") val duplicate: Boolean = false
)

data class RestrictionItemResponse(
    @SerializedName("type") val type: String = "",
    @SerializedName("reason_code") val reasonCode: String? = null,
    @SerializedName("moderation_action_id") val moderationActionId: Int? = null,
    @SerializedName("starts_at") val startsAt: String? = null,
    @SerializedName("ends_at") val endsAt: String? = null,
    @SerializedName("is_active") val isActive: Boolean = false,
    @SerializedName("appealable") val appealable: Boolean = false
)

data class RestrictionListResponse(
    @SerializedName("restrictions") val restrictions: List<RestrictionItemResponse> = emptyList()
)

data class CreateAppealRequest(
    @SerializedName("moderation_action_id") val moderationActionId: Int,
    @SerializedName("message") val message: String
)

data class CreateAppealResponse(
    @SerializedName("appeal_id") val appealId: Int = 0,
    @SerializedName("status") val status: String = "pending"
)

data class AppealItemResponse(
    @SerializedName("appeal_id") val appealId: Int = 0,
    @SerializedName("moderation_action_id") val moderationActionId: Int = 0,
    @SerializedName("action") val action: String? = null,
    @SerializedName("message") val message: String = "",
    @SerializedName("status") val status: String = "pending",
    @SerializedName("decision_note") val decisionNote: String? = null,
    @SerializedName("created_at") val createdAt: String? = null,
    @SerializedName("reviewed_at") val reviewedAt: String? = null
)

data class AppealListResponse(
    @SerializedName("appeals") val appeals: List<AppealItemResponse> = emptyList()
)
