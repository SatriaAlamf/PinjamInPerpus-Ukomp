package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.remote.ApiService
import com.pinjaminperpus.mobile_android.data.remote.response.*
import org.json.JSONObject
import retrofit2.Response

/**
 * Social Reading (Phase 1) repository.
 *
 * Semua panggilan mengembalikan Result; pesan & kode error dari backend
 * diteruskan agar UI dapat membedakan membership/visibility/rate limit.
 */
class SocialRepository(private val api: ApiService) : SocialDataSource {

    data class SocialFailure(
        override val message: String,
        val code: String? = null,
        val status: Int = 0
    ) : Exception(message)

    // ==================== PROFILE ====================

    override suspend fun getMyProfile(): Result<SocialProfileResponse> = call {
        api.getSocialProfile()
    }

    override suspend fun getProfile(username: String): Result<SocialProfileResponse> = call {
        api.getPublicProfile(username)
    }

    override suspend fun updateProfile(displayName: String, bio: String?): Result<SocialProfileResponse> = call {
        api.updateSocialProfile(SocialUpdateProfileRequest(displayName = displayName, bio = bio))
    }

    override suspend fun changeUsername(username: String): Result<SocialUsernameResponse> = call {
        api.changeSocialUsername(SocialChangeUsernameRequest(username))
    }

    override suspend fun uploadAvatar(dataUrl: String): Result<String> {
        return call { api.uploadSocialAvatar(SocialAvatarRequest(dataUrl)) }.fold(
            onSuccess = { Result.success(it["avatar_url"] ?: "") },
            onFailure = { Result.failure(it) }
        )
    }

    // ==================== PRIVACY ====================

    override suspend fun getPrivacy(): Result<SocialPrivacyResponse> = call { api.getSocialPrivacy() }

    override suspend fun updatePrivacy(request: SocialUpdatePrivacyRequest): Result<SocialPrivacyResponse> =
        call { api.updateSocialPrivacy(request) }

    // ==================== FOLLOW ====================

    override suspend fun follow(username: String): Result<SocialFollowResultResponse> = call {
        api.followProfile(username)
    }

    override suspend fun unfollow(username: String): Result<SocialFollowResultResponse> = call {
        api.unfollowProfile(username)
    }

    override suspend fun relationship(username: String): Result<SocialRelationshipResponse> = call {
        api.getSocialRelationship(username)
    }

    override suspend fun searchUsers(
        term: String,
        page: Int
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> = callPaged {
        api.searchSocialUsers(term, page)
    }

    override suspend fun followers(
        username: String,
        page: Int,
        query: String?
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> = callPaged {
        api.getSocialFollowers(username, query, page)
    }

    override suspend fun following(
        username: String,
        page: Int,
        query: String?,
        mutual: Boolean,
        notFollowingBack: Boolean
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> = callPaged {
        api.getSocialFollowing(
            username = username,
            query = query,
            mutual = if (mutual) 1 else null,
            notFollowingBack = if (notFollowingBack) 1 else null,
            page = page
        )
    }

    override suspend fun removeFollower(userId: Int): Result<Unit> = unit {
        api.removeSocialFollower(userId)
    }

    override suspend fun followRequests(page: Int): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> =
        callPaged { api.getSocialFollowRequests(page) }

    override suspend fun acceptRequest(requestId: Int): Result<Unit> = unit {
        api.acceptSocialFollowRequest(requestId)
    }

    override suspend fun rejectRequest(requestId: Int): Result<Unit> = unit {
        api.rejectSocialFollowRequest(requestId)
    }

    override suspend fun cancelRequest(requestId: Int): Result<Unit> = unit {
        api.cancelSocialFollowRequest(requestId)
    }

    // ==================== BLOCK & MUTE ====================

    override suspend fun blocks(page: Int): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> =
        callPaged { api.getSocialBlocks(page) }

    override suspend fun block(username: String?, userId: Int?): Result<Unit> = unit {
        api.blockUser(SocialUserTargetRequest(username = username, userId = userId))
    }

    override suspend fun unblock(userId: Int): Result<Unit> = unit { api.unblockUser(userId) }

    override suspend fun mutes(page: Int): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> =
        callPaged { api.getSocialMutes(page) }

    override suspend fun mute(username: String?, userId: Int?): Result<Unit> = unit {
        api.muteUser(SocialUserTargetRequest(username = username, userId = userId))
    }

    override suspend fun unmute(userId: Int): Result<Unit> = unit { api.unmuteUser(userId) }

    // ==================== READING COLLECTION (PHASE 2) ====================

    override suspend fun collection(
        status: String?,
        favorite: Boolean,
        page: Int
    ): Result<Pair<List<CollectionEntryResponse>, PaginationInfo?>> = callPaged {
        api.getCollection(status, if (favorite) 1 else null, page)
    }

    override suspend fun collectionStats(): Result<CollectionStatsResponse> = call {
        api.getCollectionStats()
    }

    override suspend fun profileCollection(
        username: String,
        status: String?,
        favorite: Boolean,
        page: Int
    ): Result<Pair<List<CollectionEntryResponse>, PaginationInfo?>> = callPaged {
        api.getProfileCollection(username, status, if (favorite) 1 else null, page)
    }

    override suspend fun profileRatings(
        username: String,
        page: Int
    ): Result<Pair<List<ProfileRatingResponse>, PaginationInfo?>> = callPaged {
        api.getProfileRatings(username, page)
    }

    override suspend fun upsertCollection(
        bookId: Int,
        status: String,
        isFavorite: Boolean?
    ): Result<CollectionUpsertResponse> = call {
        api.upsertCollection(bookId, CollectionUpdateRequest(status, isFavorite))
    }

    override suspend fun deleteCollection(bookId: Int): Result<Unit> = unit {
        api.deleteCollection(bookId)
    }

    // ==================== READING LIST (PHASE 2) ====================

    override suspend fun readingLists(page: Int): Result<Pair<List<ReadingListResponse>, PaginationInfo?>> =
        callPaged { api.getReadingLists(page) }


    override suspend fun discoverLists(page: Int): Result<Pair<List<ReadingListResponse>, PaginationInfo?>> =
        callPaged { api.getDiscoverLists(page) }

    override suspend fun readingList(key: String, itemsPage: Int): Result<ReadingListResponse> = call {
        api.getReadingList(key, itemsPage)
    }

    override suspend fun createReadingList(request: ReadingListRequest): Result<ReadingListResponse> = call {
        api.createReadingList(request)
    }

    override suspend fun updateReadingList(
        key: String,
        request: ReadingListRequest
    ): Result<ReadingListResponse> = call {
        api.updateReadingList(key, request)
    }

    override suspend fun deleteReadingList(key: String): Result<Unit> = unit {
        api.deleteReadingList(key)
    }

    override suspend fun addListBooks(key: String, bookIds: List<Int>): Result<Map<String, Any>> = call {
        api.addListBooks(key, ReadingListBooksRequest(bookIds))
    }

    override suspend fun removeListBook(key: String, bookId: Int): Result<Map<String, Int>> = call {
        api.removeListBook(key, bookId)
    }

    override suspend fun reorderListBooks(
        key: String,
        items: List<ReadingListReorderItem>
    ): Result<ReadingListResponse> = call {
        api.reorderListBooks(key, ReadingListReorderRequest(items))
    }

    // ==================== RATING & COMMENTS (PHASE 3) ====================

    override suspend fun ratingSummary(bookId: Int): Result<RatingSummaryResponse> = call {
        api.socialRatingSummary(bookId)
    }

    override suspend fun myRatingSummary(bookId: Int): Result<MyRatingSummaryResponse> = call {
        api.socialMyRatingSummary(bookId)
    }

    override suspend fun submitRating(bookId: Int, rating: Double): Result<RatingSummaryResponse> = call {
        api.socialSubmitRating(bookId, RatingRequest(rating))
    }

    override suspend fun deleteRating(bookId: Int): Result<RatingSummaryResponse> = call {
        api.socialDeleteRating(bookId)
    }

    override suspend fun comments(
        bookId: Int,
        sort: String,
        page: Int
    ): Result<Pair<List<BookCommentResponse>, PaginationInfo?>> = callPaged {
        api.socialBookComments(bookId, sort, page)
    }

    override suspend fun postComment(
        bookId: Int,
        body: String,
        isSpoiler: Boolean
    ): Result<BookCommentResponse> = call {
        api.socialPostComment(bookId, CommentRequest(body, isSpoiler))
    }

    override suspend fun replies(
        commentId: Int,
        page: Int
    ): Result<Pair<List<BookCommentResponse>, PaginationInfo?>> = callPaged {
        api.socialCommentReplies(commentId, page)
    }

    override suspend fun postReply(
        commentId: Int,
        body: String,
        isSpoiler: Boolean
    ): Result<BookCommentResponse> = call {
        api.socialPostReply(commentId, CommentRequest(body, isSpoiler))
    }

    override suspend fun updateComment(
        commentId: Int,
        body: String,
        isSpoiler: Boolean
    ): Result<BookCommentResponse> = call {
        api.socialUpdateComment(commentId, CommentRequest(body, isSpoiler))
    }

    override suspend fun deleteComment(commentId: Int): Result<Unit> = unit {
        api.socialDeleteComment(commentId)
    }

    override suspend fun likeComment(commentId: Int): Result<CommentLikeResponse> = call {
        api.socialLikeComment(commentId)
    }

    override suspend fun reportReasons(): Result<List<ReportReasonResponse>> =
        call { api.socialReportReasons() }.map { it.reasons }

    override suspend fun createReport(
        reportableType: String,
        reportableId: Int,
        reasonCode: String,
        reasonText: String?
    ): Result<CreateReportResponse> = call {
        api.socialCreateReport(
            CreateReportRequest(
                reportableType = reportableType,
                reportableId = reportableId,
                reasonCode = reasonCode,
                reasonText = reasonText
            )
        )
    }

    override suspend fun myRestrictions(): Result<List<RestrictionItemResponse>> =
        call { api.socialMyRestrictions() }.map { it.restrictions }

    override suspend fun myAppeals(): Result<List<AppealItemResponse>> =
        call { api.socialMyAppeals() }.map { it.appeals }

    override suspend fun createAppeal(
        moderationActionId: Int,
        message: String
    ): Result<CreateAppealResponse> = call {
        api.socialCreateAppeal(
            CreateAppealRequest(moderationActionId = moderationActionId, message = message)
        )
    }

    override suspend fun unlikeComment(commentId: Int): Result<CommentLikeResponse> = call {
        api.socialUnlikeComment(commentId)
    }

    // ==================== HELPERS ====================

    private inline fun <T> call(block: () -> Response<ApiResponse<T>>): Result<T> {
        return try {
            val response = block()
            if (response.isSuccessful) {
                val body = response.body()
                val data = body?.data
                if (body?.success == true && data != null) {
                    Result.success(data)
                } else {
                    Result.failure(
                        SocialFailure(body?.message ?: "Respons server tidak valid")
                    )
                }
            } else {
                failure(response)
            }
        } catch (e: Exception) {
            Result.failure(SocialFailure("Tidak dapat terhubung ke server"))
        }
    }

    private inline fun unit(block: () -> Response<ApiResponse<Nothing>>): Result<Unit> {
        return try {
            val response = block()
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                failure(response)
            }
        } catch (e: Exception) {
            Result.failure(SocialFailure("Tidak dapat terhubung ke server"))
        }
    }

    private inline fun <T> callPaged(
        block: () -> Response<SocialPaginatedResponse<T>>
    ): Result<Pair<List<T>, PaginationInfo?>> {
        return try {
            val response = block()
            val body = response.body()
            if (response.isSuccessful && body?.success == true) {
                Result.success((body.data ?: emptyList()) to body.pagination)
            } else {
                failure(response)
            }
        } catch (e: Exception) {
            Result.failure(SocialFailure("Tidak dapat terhubung ke server"))
        }
    }

    private fun <T> failure(response: Response<*>): Result<T> {
        var message = "Terjadi kesalahan (${response.code()})"
        var code: String? = null

        try {
            val raw = response.errorBody()?.string()
            if (!raw.isNullOrBlank()) {
                val json = JSONObject(raw)
                message = json.optString("message", message)
                code = if (json.has("code")) json.optString("code") else null
                val errors = json.optJSONObject("errors")
                if (errors != null && errors.keys().hasNext()) {
                    val key = errors.keys().next()
                    val list = errors.optJSONArray(key)
                    if (list != null && list.length() > 0) {
                        message = list.optString(0, message)
                    }
                }
            }
        } catch (_: Exception) {
            // Biarkan pesan default.
        }

        return Result.failure(SocialFailure(message, code, response.code()))
    }
}
