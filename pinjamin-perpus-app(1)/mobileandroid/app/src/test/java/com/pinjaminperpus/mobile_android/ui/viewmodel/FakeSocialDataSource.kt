package com.pinjaminperpus.mobile_android.ui.viewmodel

import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import com.pinjaminperpus.mobile_android.data.remote.response.SocialFollowResultResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialPrivacyResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialProfileResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialRelationshipResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUpdatePrivacyRequest
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUserSummaryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUsernameResponse
import com.pinjaminperpus.mobile_android.data.remote.response.BookCommentResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionEntryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CommentLikeResponse
import com.pinjaminperpus.mobile_android.data.remote.response.AppealItemResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CreateAppealResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CreateReportResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReportReasonResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RestrictionItemResponse
import com.pinjaminperpus.mobile_android.data.remote.response.MyRatingSummaryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RatingSummaryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionStatsResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionUpsertResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListFollowResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListReorderItem
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListRequest
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository

/**
 * Fake repository untuk unit test ViewModel sosial.
 * Semua method dapat dioverride per test.
 */
open class FakeSocialDataSource : SocialDataSource {

    var myProfile: Result<SocialProfileResponse> = Result.success(sampleProfile())
    var publicProfile: Result<SocialProfileResponse>? = null
    var privacy: Result<SocialPrivacyResponse> = Result.success(SocialPrivacyResponse())
    var followResult: Result<SocialFollowResultResponse> =
        Result.success(SocialFollowResultResponse(status = "following", followersCount = 1))
    var updateProfileResult: Result<SocialProfileResponse> = Result.success(sampleProfile())
    var changeUsernameResult: Result<SocialUsernameResponse> =
        Result.success(SocialUsernameResponse(username = "satria"))
    var updatePrivacyResult: Result<SocialPrivacyResponse> = Result.success(SocialPrivacyResponse())

    var followingPages: MutableMap<Int, List<SocialUserSummaryResponse>> = mutableMapOf()
    var lastPage: Int = 1
    var followCalls: MutableList<String> = mutableListOf()
    var unfollowCalls: MutableList<String> = mutableListOf()
    var blockCalls: Int = 0

    override suspend fun getMyProfile(): Result<SocialProfileResponse> = myProfile

    override suspend fun getProfile(username: String): Result<SocialProfileResponse> =
        publicProfile ?: Result.success(sampleProfile(username = username))

    override suspend fun updateProfile(
        displayName: String,
        bio: String?
    ): Result<SocialProfileResponse> = updateProfileResult

    override suspend fun changeUsername(username: String): Result<SocialUsernameResponse> =
        changeUsernameResult

    override suspend fun uploadAvatar(dataUrl: String): Result<String> = Result.success("url")

    override suspend fun getPrivacy(): Result<SocialPrivacyResponse> = privacy

    override suspend fun updatePrivacy(request: SocialUpdatePrivacyRequest): Result<SocialPrivacyResponse> =
        updatePrivacyResult

    override suspend fun follow(username: String): Result<SocialFollowResultResponse> {
        followCalls += username
        return followResult
    }

    override suspend fun unfollow(username: String): Result<SocialFollowResultResponse> {
        unfollowCalls += username
        return Result.success(SocialFollowResultResponse(status = "not_following"))
    }

    override suspend fun relationship(username: String): Result<SocialRelationshipResponse> =
        Result.success(SocialRelationshipResponse())

    var searchTerms: MutableList<String> = mutableListOf()
    var searchResult: Pair<List<SocialUserSummaryResponse>, PaginationInfo?> =
        emptyList<SocialUserSummaryResponse>() to null

    override suspend fun searchUsers(
        term: String,
        page: Int
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> {
        searchTerms += term
        return Result.success(searchResult)
    }

    override suspend fun followers(
        username: String,
        page: Int,
        query: String?
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> =
        Result.success(
            (followingPages[page] ?: emptyList()) to PaginationInfo(
                currentPage = page,
                lastPage = lastPage,
                total = followingPages.values.sumOf { it.size }
            )
        )

    override suspend fun following(
        username: String,
        page: Int,
        query: String?,
        mutual: Boolean,
        notFollowingBack: Boolean
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> =
        Result.success(
            (followingPages[page] ?: emptyList()) to PaginationInfo(
                currentPage = page,
                lastPage = lastPage,
                total = followingPages.values.sumOf { it.size }
            )
        )

    override suspend fun removeFollower(userId: Int): Result<Unit> = Result.success(Unit)

    override suspend fun followRequests(
        page: Int
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> =
        Result.success(emptyList<SocialUserSummaryResponse>() to null)

    override suspend fun acceptRequest(requestId: Int): Result<Unit> = Result.success(Unit)

    override suspend fun rejectRequest(requestId: Int): Result<Unit> = Result.success(Unit)

    override suspend fun cancelRequest(requestId: Int): Result<Unit> = Result.success(Unit)

    override suspend fun blocks(
        page: Int
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> =
        Result.success(emptyList<SocialUserSummaryResponse>() to null)

    override suspend fun block(username: String?, userId: Int?): Result<Unit> {
        blockCalls++
        return Result.success(Unit)
    }

    override suspend fun unblock(userId: Int): Result<Unit> = Result.success(Unit)

    override suspend fun mutes(
        page: Int
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> =
        Result.success(emptyList<SocialUserSummaryResponse>() to null)

    override suspend fun mute(username: String?, userId: Int?): Result<Unit> = Result.success(Unit)

    override suspend fun unmute(userId: Int): Result<Unit> = Result.success(Unit)

    // ==================== PHASE 2 FAKES ====================

    var collectionItems: List<CollectionEntryResponse> = emptyList()
    var collectionStatsValue: CollectionStatsResponse = CollectionStatsResponse()
    var collectionCalls: MutableList<String?> = mutableListOf()
    var deletedCollectionBooks: MutableList<Int> = mutableListOf()
    var upsertCalls: MutableList<Pair<Int, String>> = mutableListOf()

    var mineLists: List<ReadingListResponse> = emptyList()
    var followingListsValue: List<ReadingListResponse> = emptyList()
    var discoverListsValue: List<ReadingListResponse> = emptyList()
    var createdListRequests: MutableList<ReadingListRequest> = mutableListOf()
    var followListCalls: MutableList<String> = mutableListOf()
    var copyListCalls: MutableList<String> = mutableListOf()
    var addedBooks: MutableList<Pair<String, List<Int>>> = mutableListOf()

    override suspend fun collection(
        status: String?,
        favorite: Boolean,
        page: Int
    ): Result<Pair<List<CollectionEntryResponse>, PaginationInfo?>> {
        collectionCalls += status
        return Result.success(collectionItems to null)
    }

    override suspend fun collectionStats(): Result<CollectionStatsResponse> =
        Result.success(collectionStatsValue)

    override suspend fun upsertCollection(
        bookId: Int,
        status: String,
        isFavorite: Boolean?
    ): Result<CollectionUpsertResponse> {
        upsertCalls += bookId to status
        val entry = collectionItems.firstOrNull { it.book?.id == bookId }
            ?: CollectionEntryResponse(book = collectionBook(bookId), status = status)
        return Result.success(
            CollectionUpsertResponse(
                entry = entry.copy(status = status, isFavorite = isFavorite ?: entry.isFavorite),
                stats = collectionStatsValue
            )
        )
    }

    override suspend fun deleteCollection(bookId: Int): Result<Unit> {
        deletedCollectionBooks += bookId
        return Result.success(Unit)
    }

    override suspend fun readingLists(page: Int): Result<Pair<List<ReadingListResponse>, PaginationInfo?>> =
        Result.success(mineLists to null)

    override suspend fun followingLists(page: Int): Result<Pair<List<ReadingListResponse>, PaginationInfo?>> =
        Result.success(followingListsValue to null)

    override suspend fun discoverLists(page: Int): Result<Pair<List<ReadingListResponse>, PaginationInfo?>> =
        Result.success(discoverListsValue to null)

    override suspend fun readingList(key: String, itemsPage: Int): Result<ReadingListResponse> =
        Result.success(mineLists.firstOrNull { it.slug == key } ?: sampleList())

    override suspend fun createReadingList(request: ReadingListRequest): Result<ReadingListResponse> {
        createdListRequests += request
        return Result.success(sampleList().copy(title = request.title))
    }

    override suspend fun updateReadingList(
        key: String,
        request: ReadingListRequest
    ): Result<ReadingListResponse> = Result.success(sampleList().copy(title = request.title))

    override suspend fun deleteReadingList(key: String): Result<Unit> = Result.success(Unit)

    override suspend fun addListBooks(key: String, bookIds: List<Int>): Result<Map<String, Any>> {
        addedBooks += key to bookIds
        return Result.success(mapOf("added" to bookIds.size))
    }

    override suspend fun removeListBook(key: String, bookId: Int): Result<Map<String, Int>> =
        Result.success(mapOf("items_count" to 0))

    override suspend fun reorderListBooks(
        key: String,
        items: List<ReadingListReorderItem>
    ): Result<ReadingListResponse> = Result.success(sampleList())

    override suspend fun followReadingList(key: String): Result<ReadingListFollowResponse> {
        followListCalls += key
        return Result.success(ReadingListFollowResponse(true, 1))
    }

    override suspend fun unfollowReadingList(key: String): Result<Unit> {
        followListCalls += key
        return Result.success(Unit)
    }

    override suspend fun copyReadingList(key: String): Result<ReadingListResponse> {
        copyListCalls += key
        return Result.success(sampleList().copy(sourceListId = 1))
    }

    // ==================== PHASE 3 FAKES ====================

    var ratingSummaryValue: RatingSummaryResponse = RatingSummaryResponse()
    var myRatingSummaryValue: MyRatingSummaryResponse = MyRatingSummaryResponse()
    var submittedRatings: MutableList<Double> = mutableListOf()
    var commentItems: List<BookCommentResponse> = emptyList()
    var postedComments: MutableList<String> = mutableListOf()
    var postedReplies: MutableList<Pair<Int, String>> = mutableListOf()
    var likedCommentIds: MutableList<Int> = mutableListOf()
    var deletedCommentIds: MutableList<Int> = mutableListOf()
    var commentsSort: MutableList<String> = mutableListOf()

    override suspend fun ratingSummary(bookId: Int): Result<RatingSummaryResponse> =
        Result.success(ratingSummaryValue)

    override suspend fun myRatingSummary(bookId: Int): Result<MyRatingSummaryResponse> =
        Result.success(myRatingSummaryValue)

    override suspend fun submitRating(bookId: Int, rating: Double): Result<RatingSummaryResponse> {
        submittedRatings += rating
        return Result.success(ratingSummaryValue.copy(myRating = rating))
    }

    override suspend fun deleteRating(bookId: Int): Result<RatingSummaryResponse> =
        Result.success(ratingSummaryValue.copy(myRating = null))

    override suspend fun comments(
        bookId: Int,
        sort: String,
        page: Int
    ): Result<Pair<List<BookCommentResponse>, PaginationInfo?>> {
        commentsSort += sort
        return Result.success(commentItems to null)
    }

    override suspend fun postComment(
        bookId: Int,
        body: String,
        isSpoiler: Boolean
    ): Result<BookCommentResponse> {
        postedComments += body
        return Result.success(comment(1, body, isMine = true))
    }

    override suspend fun replies(
        commentId: Int,
        page: Int
    ): Result<Pair<List<BookCommentResponse>, PaginationInfo?>> =
        Result.success(emptyList<BookCommentResponse>() to null)

    override suspend fun postReply(
        commentId: Int,
        body: String,
        isSpoiler: Boolean
    ): Result<BookCommentResponse> {
        postedReplies += commentId to body
        return Result.success(comment(99, body, isMine = true))
    }

    override suspend fun updateComment(
        commentId: Int,
        body: String,
        isSpoiler: Boolean
    ): Result<BookCommentResponse> = Result.success(comment(commentId, body))

    override suspend fun deleteComment(commentId: Int): Result<Unit> {
        deletedCommentIds += commentId
        return Result.success(Unit)
    }

    override suspend fun likeComment(commentId: Int): Result<CommentLikeResponse> {
        likedCommentIds += commentId
        return Result.success(CommentLikeResponse(liked = true, likedCount = 2))
    }

    override suspend fun unlikeComment(commentId: Int): Result<CommentLikeResponse> =
        Result.success(CommentLikeResponse(liked = false, likedCount = 1))

    // ==================== MODERASI (PHASE 5) ====================
    var reportReasonsResult: Result<List<ReportReasonResponse>> = Result.success(
        listOf(
            ReportReasonResponse(code = "harassment", label = "Pelecekan atau intimidasi"),
            ReportReasonResponse(code = "spam", label = "Spam atau promosi"),
            ReportReasonResponse(code = "other", label = "Lainnya", requiresText = true)
        )
    )
    var createReportResult: Result<CreateReportResponse> =
        Result.success(CreateReportResponse(reportId = 1, status = "pending", duplicate = false))
    var restrictionsResult: Result<List<RestrictionItemResponse>> = Result.success(emptyList())
    var appealsResult: Result<List<AppealItemResponse>> = Result.success(emptyList())
    var createAppealResult: Result<CreateAppealResponse> =
        Result.success(CreateAppealResponse(appealId = 1, status = "pending"))

    val reportCalls: MutableList<Triple<String, Int, String>> = mutableListOf()
    val appealCalls: MutableList<Pair<Int, String>> = mutableListOf()

    override suspend fun reportReasons(): Result<List<ReportReasonResponse>> = reportReasonsResult

    override suspend fun createReport(
        reportableType: String,
        reportableId: Int,
        reasonCode: String,
        reasonText: String?
    ): Result<CreateReportResponse> {
        reportCalls += Triple(reportableType, reportableId, reasonCode)
        return createReportResult
    }

    override suspend fun myRestrictions(): Result<List<RestrictionItemResponse>> = restrictionsResult

    override suspend fun myAppeals(): Result<List<AppealItemResponse>> = appealsResult

    override suspend fun createAppeal(
        moderationActionId: Int,
        message: String
    ): Result<CreateAppealResponse> {
        appealCalls += moderationActionId to message
        return createAppealResult
    }

    companion object {
        fun sampleProfile(
            userId: Int = 11,
            username: String = "ndoggorakarik",
            displayName: String = "NdoggOrakArik"
        ) = SocialProfileResponse(
            userId = userId,
            username = username,
            displayName = displayName,
            isSelf = true
        )

        fun sampleList(
            id: Int = 5,
            slug: String = "abc123",
            title: String = "Fiksi Indonesia"
        ) = ReadingListResponse(id = id, slug = slug, title = title)

        fun comment(
            id: Int,
            body: String,
            isMine: Boolean = false,
            likedByMe: Boolean = false
        ) = BookCommentResponse(
            id = id,
            body = body,
            isMine = isMine,
            likedByMe = likedByMe,
            author = com.pinjaminperpus.mobile_android.data.remote.response.CommentAuthorResponse(
                displayName = "Pembaca",
                username = "pembaca"
            )
        )

        fun collectionBook(id: Int) = com.pinjaminperpus.mobile_android.data.remote.response.CollectionBookResponse(
            id = id,
            title = "Buku $id",
            author = "Penulis"
        )

        fun user(
            userId: Int,
            username: String,
            following: Boolean = false
        ) = SocialUserSummaryResponse(
            userId = userId,
            username = username,
            displayName = username.replaceFirstChar { it.uppercase() },
            following = following
        )

        fun failure(message: String, status: Int = 500) =
            SocialRepository.SocialFailure(message, null, status)
    }
}
