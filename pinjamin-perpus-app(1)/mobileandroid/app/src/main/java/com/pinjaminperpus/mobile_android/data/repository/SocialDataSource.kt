package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.remote.response.BookCommentResponse
import com.pinjaminperpus.mobile_android.data.remote.response.AppealItemResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CreateAppealResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CreateReportResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReportReasonResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RestrictionItemResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionEntryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionStatsResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionUpsertResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CommentLikeResponse
import com.pinjaminperpus.mobile_android.data.remote.response.MyRatingSummaryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import com.pinjaminperpus.mobile_android.data.remote.response.ProfileRatingResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RatingSummaryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListReorderItem
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListRequest
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialFollowResultResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialPrivacyResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialProfileResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialRelationshipResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUpdatePrivacyRequest
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUserSummaryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUsernameResponse

/**
 * Kontrak data sosial — memungkinkan ViewModel diuji dengan fake
 * tanpa jaringan/Android framework.
 */
interface SocialDataSource {
    suspend fun getMyProfile(): Result<SocialProfileResponse>
    suspend fun getProfile(username: String): Result<SocialProfileResponse>
    suspend fun updateProfile(displayName: String, bio: String?): Result<SocialProfileResponse>
    suspend fun changeUsername(username: String): Result<SocialUsernameResponse>
    suspend fun uploadAvatar(dataUrl: String): Result<String>

    suspend fun getPrivacy(): Result<SocialPrivacyResponse>
    suspend fun updatePrivacy(request: SocialUpdatePrivacyRequest): Result<SocialPrivacyResponse>

    suspend fun follow(username: String): Result<SocialFollowResultResponse>
    suspend fun unfollow(username: String): Result<SocialFollowResultResponse>
    suspend fun relationship(username: String): Result<SocialRelationshipResponse>

    suspend fun searchUsers(
        term: String,
        page: Int = 1
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>>
    suspend fun followers(
        username: String,
        page: Int = 1,
        query: String? = null
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>>

    suspend fun following(
        username: String,
        page: Int = 1,
        query: String? = null,
        mutual: Boolean = false,
        notFollowingBack: Boolean = false
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>>

    suspend fun removeFollower(userId: Int): Result<Unit>
    suspend fun followRequests(page: Int = 1): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>>
    suspend fun acceptRequest(requestId: Int): Result<Unit>
    suspend fun rejectRequest(requestId: Int): Result<Unit>
    suspend fun cancelRequest(requestId: Int): Result<Unit>

    suspend fun blocks(page: Int = 1): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>>
    suspend fun block(username: String? = null, userId: Int? = null): Result<Unit>
    suspend fun unblock(userId: Int): Result<Unit>

    suspend fun mutes(page: Int = 1): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>>
    suspend fun mute(username: String? = null, userId: Int? = null): Result<Unit>
    suspend fun unmute(userId: Int): Result<Unit>

    // Reading collection
    suspend fun collection(
        status: String? = null,
        favorite: Boolean = false,
        page: Int = 1
    ): Result<Pair<List<CollectionEntryResponse>, PaginationInfo?>>

    suspend fun collectionStats(): Result<CollectionStatsResponse>
    suspend fun upsertCollection(bookId: Int, status: String, isFavorite: Boolean? = null): Result<CollectionUpsertResponse>
    suspend fun deleteCollection(bookId: Int): Result<Unit>

    // Tab profil (Buku Saya & Rating milik pemilik; `me` untuk profil sendiri)
    suspend fun profileCollection(
        username: String,
        status: String? = null,
        favorite: Boolean = false,
        page: Int = 1
    ): Result<Pair<List<CollectionEntryResponse>, PaginationInfo?>>

    suspend fun profileRatings(
        username: String,
        page: Int = 1
    ): Result<Pair<List<ProfileRatingResponse>, PaginationInfo?>>

    // Reading list
    suspend fun readingLists(page: Int = 1): Result<Pair<List<ReadingListResponse>, PaginationInfo?>>
    suspend fun discoverLists(page: Int = 1): Result<Pair<List<ReadingListResponse>, PaginationInfo?>>
    suspend fun readingList(key: String, itemsPage: Int = 1): Result<ReadingListResponse>
    suspend fun createReadingList(request: ReadingListRequest): Result<ReadingListResponse>
    suspend fun updateReadingList(key: String, request: ReadingListRequest): Result<ReadingListResponse>
    suspend fun deleteReadingList(key: String): Result<Unit>
    suspend fun addListBooks(key: String, bookIds: List<Int>): Result<Map<String, Any>>
    suspend fun removeListBook(key: String, bookId: Int): Result<Map<String, Int>>
    suspend fun reorderListBooks(key: String, items: List<ReadingListReorderItem>): Result<ReadingListResponse>

    // Rating & komentar (Phase 3)
    suspend fun ratingSummary(bookId: Int): Result<RatingSummaryResponse>
    suspend fun myRatingSummary(bookId: Int): Result<MyRatingSummaryResponse>
    suspend fun submitRating(bookId: Int, rating: Double): Result<RatingSummaryResponse>
    suspend fun deleteRating(bookId: Int): Result<RatingSummaryResponse>

    suspend fun comments(
        bookId: Int,
        sort: String = "recent",
        page: Int = 1
    ): Result<Pair<List<BookCommentResponse>, PaginationInfo?>>

    suspend fun postComment(bookId: Int, body: String, isSpoiler: Boolean): Result<BookCommentResponse>
    suspend fun replies(commentId: Int, page: Int = 1): Result<Pair<List<BookCommentResponse>, PaginationInfo?>>
    suspend fun postReply(commentId: Int, body: String, isSpoiler: Boolean): Result<BookCommentResponse>
    suspend fun updateComment(commentId: Int, body: String, isSpoiler: Boolean): Result<BookCommentResponse>
    suspend fun deleteComment(commentId: Int): Result<Unit>
    suspend fun likeComment(commentId: Int): Result<CommentLikeResponse>
    suspend fun unlikeComment(commentId: Int): Result<CommentLikeResponse>

    // Moderasi (Phase 5)
    suspend fun reportReasons(): Result<List<ReportReasonResponse>>
    suspend fun createReport(
        reportableType: String,
        reportableId: Int,
        reasonCode: String,
        reasonText: String? = null
    ): Result<CreateReportResponse>

    suspend fun myRestrictions(): Result<List<RestrictionItemResponse>>
    suspend fun myAppeals(): Result<List<AppealItemResponse>>
    suspend fun createAppeal(moderationActionId: Int, message: String): Result<CreateAppealResponse>
}
