package com.pinjaminperpus.mobile_android.data.remote

import com.pinjaminperpus.mobile_android.data.remote.response.*
import retrofit2.Response
import retrofit2.http.*

/**
 * Retrofit API Service interface
 * Endpoints match backend-laravel routes/api.php
 * Base URL: http://{host}:8000/api/
 */
interface ApiService {

    // ==================== MEMBER AUTH ====================

    @POST("member/login")
    suspend fun login(
        @Body body: Map<String, String>
    ): Response<ApiResponse<LoginResponse>>

    @POST("member/register")
    suspend fun register(
        @Body body: RegisterRequest
    ): Response<ApiResponse<RegisterResponse>>

    @POST("member/google")
    suspend fun googleAuth(
        @Body body: GoogleAuthRequest
    ): Response<ApiResponse<LoginResponse>>

    @POST("member/logout")
    suspend fun logout(): Response<ApiResponse<Nothing>>

    @GET("member/profile")
    suspend fun getProfile(): Response<ApiResponse<ProfileResponse>>

    @PUT("member/profile")
    suspend fun updateProfile(
        @Body body: UpdateProfileRequest
    ): Response<ApiResponse<UpdateProfileResponse>>

    @POST("member/change-password")
    suspend fun changePassword(
        @Body body: ChangePasswordRequest
    ): Response<ApiResponse<Nothing>>

    @POST("member/request-membership")
    suspend fun requestMembership(
        @Body body: MembershipRequest
    ): Response<ApiResponse<MembershipRequestResponse>>

    @GET("member/membership-types")
    suspend fun getMembershipTypes(): Response<ApiResponse<List<MembershipTypeItem>>>

    /** Status pengajuan keanggotaan milik akun yang login. */
    @GET("member/application-status")
    suspend fun getMembershipStatus(): Response<ApiResponse<MembershipApplicationStatus>>

    // ==================== CENTRAL AUTH (MOBILE) ====================

    /**
     * Register new central user
     * POST /api/member/register
     */
    @POST("member/register")
    suspend fun registerUser(
        @Body body: RegisterUserRequest
    ): Response<ApiResponse<Nothing>>

    /**
     * Verify email via 6-digit OTP
     * POST /api/member/verify-email
     */
    @POST("member/verify-email")
    suspend fun verifyEmail(
        @Body body: VerifyEmailRequest
    ): Response<ApiResponse<LoginResponse>>

    /**
     * Resend email verification OTP
     * POST /api/member/resend-verification
     */
    @POST("member/resend-verification")
    suspend fun resendVerificationOtp(
        @Body body: ResendOtpRequest
    ): Response<ApiResponse<Nothing>>

    /**
     * Request OTP for password reset
     * POST /api/member/forgot-password
     */
    @POST("member/forgot-password")
    suspend fun forgotPassword(
        @Body body: ForgotPasswordRequest
    ): Response<ApiResponse<Nothing>>

    /**
     * Verify password reset OTP to receive reset_token
     * POST /api/member/verify-reset-otp
     */
    @POST("member/verify-reset-otp")
    suspend fun verifyResetOtp(
        @Body body: VerifyResetOtpRequest
    ): Response<ApiResponse<VerifyResetOtpResponse>>

    /**
     * Submit new password with reset token
     * POST /api/member/reset-password
     */
    @POST("member/reset-password")
    suspend fun resetPassword(
        @Body body: ResetPasswordRequest
    ): Response<ApiResponse<Nothing>>

    // ==================== CATALOG (PUBLIC) ====================

    /**
     * Get all categories with book counts
     * GET /api/mobile/catalog/categories
     */
    @GET("mobile/catalog/categories")
    suspend fun getCategories(): Response<ApiResponse<List<CategoryResponse>>>

    /**
     * Get books by category with search, filter, sort, pagination
     * GET /api/mobile/catalog/categories/{id}/books
     */
    @GET("mobile/catalog/categories/{id}/books")
    suspend fun getBooksByCategory(
        @Path("id") categoryId: Int,
        @Query("search") search: String? = null,
        @Query("available") available: Boolean? = null,
        @Query("sort_by") sortBy: String? = null,
        @Query("sort_order") sortOrder: String? = null,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<BookResponse>>

    /**
     * Search books across all categories
     * GET /api/mobile/catalog/search?q=...
     */
    @GET("mobile/catalog/search")
    suspend fun searchBooks(
        @Query("q") query: String,
        @Query("category_id") categoryId: Int? = null,
        @Query("available") available: Boolean? = null,
        @Query("language") language: String? = null,
        @Query("year_from") yearFrom: Int? = null,
        @Query("year_to") yearTo: Int? = null,
        @Query("pages_min") pagesMin: Int? = null,
        @Query("pages_max") pagesMax: Int? = null,
        @Query("author") author: String? = null,
        @Query("publisher") publisher: String? = null,
        @Query("sort_by") sortBy: String? = null,
        @Query("sort_order") sortOrder: String? = null,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<BookResponse>>

    /**
     * Get book detail
     * GET /api/mobile/catalog/books/{id}
     */
    @GET("mobile/catalog/books/{id}")
    suspend fun getBookDetail(
        @Path("id") bookId: Int
    ): Response<ApiResponse<BookDetailResponse>>

    /**
     * Get popular books
     * GET /api/mobile/catalog/popular
     */
    @GET("mobile/catalog/popular")
    suspend fun getPopularBooks(
        @Query("limit") limit: Int? = null
    ): Response<ApiResponse<List<BookResponse>>>

    /**
     * Get new arrivals
     * GET /api/mobile/catalog/new-arrivals
     */
    @GET("mobile/catalog/new-arrivals")
    suspend fun getNewArrivals(
        @Query("limit") limit: Int? = null
    ): Response<ApiResponse<List<BookResponse>>>

    /**
     * Seluruh katalog dengan paginasi — galeri "Jelajahi Buku Lainnya".
     * GET /api/mobile/catalog/books
     */
    @GET("mobile/catalog/books")
    suspend fun getAllBooks(
        @Query("category_id") categoryId: Int? = null,
        @Query("available") available: Boolean? = null,
        @Query("language") language: String? = null,
        @Query("year_from") yearFrom: Int? = null,
        @Query("year_to") yearTo: Int? = null,
        @Query("pages_min") pagesMin: Int? = null,
        @Query("pages_max") pagesMax: Int? = null,
        @Query("author") author: String? = null,
        @Query("publisher") publisher: String? = null,
        @Query("sort_by") sortBy: String? = null,
        @Query("sort_order") sortOrder: String? = null,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<BookResponse>>

    /**
     * Find book by QR code
     * POST /api/mobile/catalog/find-by-qr
     */
    @POST("mobile/catalog/find-by-qr")
    suspend fun findBookByQr(
        @Body body: Map<String, String>
    ): Response<ApiResponse<BookDetailResponse>>

    // ==================== CATALOG (AUTH REQUIRED) ====================

    /**
     * Get recommended books based on borrowing history
     * GET /api/mobile/catalog/recommendations
     */
    @GET("mobile/catalog/recommendations")
    suspend fun getRecommendations(
        @Query("limit") limit: Int? = null
    ): Response<ApiResponse<List<BookResponse>>>


    // ==================== RATINGS (SPLIT, P0) ====================
    // ANTICIPATED endpoints — server not yet implemented. Paths to be reconciled with backend.

    /**
     * Get rating summary + own rating for a book
     * GET /api/mobile/catalog/books/{id}/ratings
     */
    @GET("mobile/catalog/books/{id}/ratings")
    suspend fun getBookRatings(
        @Path("id") bookId: Int
    ): Response<ApiResponse<BookRatingsResponse>>

    /**
     * Save or update member's own rating for a book
     * PUT /api/mobile/ratings/{book}
     */
    @PUT("mobile/ratings/{book}")
    suspend fun saveRating(
        @Path("book") bookId: Int,
        @Body body: SaveRatingRequest
    ): Response<ApiResponse<BookRatingResponse>>

    /**
     * Remove member's own rating for a book
     * DELETE /api/mobile/ratings/{book}
     */
    @DELETE("mobile/ratings/{book}")
    suspend fun deleteRating(
        @Path("book") bookId: Int
    ): Response<ApiResponse<Nothing>>

    // ==================== COMMENTS (SPLIT, P0) ====================
    // ANTICIPATED endpoints — server not yet implemented. Paths to be reconciled with backend.

    /**
     * List comments for a book
     * GET /api/mobile/catalog/books/{id}/comments
     */
    @GET("mobile/catalog/books/{id}/comments")
    suspend fun getBookComments(
        @Path("id") bookId: Int,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<CommentResponse>>

    /**
     * Create a comment on a book
     * POST /api/mobile/catalog/books/{id}/comments
     */
    @POST("mobile/catalog/books/{id}/comments")
    suspend fun createComment(
        @Path("id") bookId: Int,
        @Body body: CreateCommentRequest
    ): Response<ApiResponse<CommentResponse>>

    /**
     * Update own comment
     * PATCH /api/mobile/comments/{id}
     */
    @PATCH("mobile/comments/{id}")
    suspend fun updateComment(
        @Path("id") commentId: Int,
        @Body body: UpdateCommentRequest
    ): Response<ApiResponse<CommentResponse>>

    /**
     * Delete own comment
     * DELETE /api/mobile/comments/{id}
     */
    @DELETE("mobile/comments/{id}")
    suspend fun deleteComment(
        @Path("id") commentId: Int
    ): Response<ApiResponse<Nothing>>


    // ==================== FAVORITES (AUTH REQUIRED) ====================

    /**
     * Get member's favorite books
     * GET /api/mobile/favorites
     */
    @GET("mobile/favorites")
    suspend fun getFavoriteBooks(
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<BookResponse>>

    /**
     * Toggle favorite on a book
     * POST /api/mobile/favorites/{id}/toggle
     */
    @POST("mobile/favorites/{id}/toggle")
    suspend fun toggleFavorite(
        @Path("id") bookId: Int
    ): Response<ApiResponse<FavoriteToggleResponse>>

    /**
     * Check if a book is favorited
     * GET /api/mobile/favorites/{id}/check
     */
    @GET("mobile/favorites/{id}/check")
    suspend fun checkFavorite(
        @Path("id") bookId: Int
    ): Response<ApiResponse<FavoriteCheckResponse>>

    /**
     * Get all favorite book IDs
     * GET /api/mobile/favorites/ids
     */
    @GET("mobile/favorites/ids")
    suspend fun getFavoriteIds(): Response<ApiResponse<FavoriteIdsResponse>>

    // ==================== HOME (PUBLIC) ====================

    /**
     * Get home screen data (banners, popular, new arrivals, categories)
     * GET /api/mobile/home
     */
    @GET("mobile/home")
    suspend fun getHomeData(): Response<ApiResponse<HomeResponse>>

    /**
     * Get home with authenticated recommendations
     * GET /api/mobile/home/authenticated
     */
    @GET("mobile/home/authenticated")
    suspend fun getHomeAuthenticated(): Response<ApiResponse<HomeResponse>>

    // ==================== PUBLIC ====================

    /**
     * Get all categories (public)
     * GET /api/categories
     */
    @GET("categories")
    suspend fun getPublicCategories(): Response<ApiResponse<List<CategoryResponse>>>

    /**
     * Get all books with search/filter (public)
     * GET /api/books
     */
    @GET("books")
    suspend fun getBooks(
        @Query("search") search: String? = null,
        @Query("category_id") categoryId: Int? = null,
        @Query("page") page: Int? = null,
        @Query("per_page") perPage: Int? = null
    ): Response<PaginatedResponse<BookResponse>>

    /**
     * Get banners
     * GET /api/banners/active
     */
    @GET("banners/active")
    suspend fun getActiveBanners(): Response<ApiResponse<List<BannerResponse>>>

    // ==================== BORROWINGS (AUTH REQUIRED) ====================

    /**
     * Get member's borrowings with optional status filter
     * GET /api/mobile/borrowings
     */
    @GET("mobile/borrowings")
    suspend fun getBorrowings(
        @Query("status") status: String? = null,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<BorrowingResponse>>

    /**
     * Get active borrowings (active + pending + overdue)
     * GET /api/mobile/borrowings/active
     */
    @GET("mobile/borrowings/active")
    suspend fun getActiveBorrowings(): Response<ApiResponse<List<BorrowingResponse>>>

    /**
     * Get borrowing history (returned books)
     * GET /api/mobile/borrowings/history
     */
    @GET("mobile/borrowings/history")
    suspend fun getBorrowingHistory(
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<BorrowingResponse>>

    /**
     * Get borrowing statistics
     * GET /api/mobile/borrowings/statistics
     */
    @GET("mobile/borrowings/statistics")
    suspend fun getBorrowingStatistics(): Response<ApiResponse<BorrowingStatisticsResponse>>

    /**
     * Get borrowing detail
     * GET /api/mobile/borrowings/{id}
     */
    @GET("mobile/borrowings/{id}")
    suspend fun getBorrowingDetail(
        @Path("id") borrowingId: Int
    ): Response<ApiResponse<BorrowingResponse>>

    /**
     * Cek kelayakan eksemplar (read-only)
     * POST /api/mobile/copies/eligibility
     */
    @POST("mobile/copies/eligibility")
    suspend fun checkCopyEligibility(
        @Body body: CopyEligibilityRequest
    ): Response<ApiResponse<CopyEligibilityResponse>>

    /**
     * Batalkan permintaan peminjaman yang masih pending
     * POST /api/mobile/borrowings/{id}/cancel
     */
    @POST("mobile/borrowings/{id}/cancel")
    suspend fun cancelBorrowRequest(
        @Path("id") borrowingId: Int
    ): Response<ApiResponse<BorrowingResponse>>

    /**
     * Request to borrow a book
     * POST /api/mobile/borrowings/request
     */
    @POST("mobile/borrowings/request")
    suspend fun requestBorrow(
        @Body body: BorrowRequestBody
    ): Response<ApiResponse<BorrowRequestResponse>>

    /**
     * Request extension for a borrowing
     * POST /api/mobile/borrowings/{id}/extend
     */
    @POST("mobile/borrowings/{id}/extend")
    suspend fun requestExtension(
        @Path("id") borrowingId: Int,
        @Body body: ExtensionRequestBody
    ): Response<ApiResponse<ExtensionResponse>>

    /**
     * Request return for a borrowing
     * POST /api/mobile/borrowings/{id}/request-return
     */
    @POST("mobile/borrowings/{id}/request-return")
    suspend fun requestReturn(
        @Path("id") borrowingId: Int
    ): Response<ApiResponse<ReturnRequestResponse>>

    /**
     * Get extension requests for a borrowing
     * GET /api/mobile/borrowings/{id}/extensions
     */
    @GET("mobile/borrowings/{id}/extensions")
    suspend fun getBorrowingExtensions(
        @Path("id") borrowingId: Int
    ): Response<ApiResponse<List<ExtensionResponse>>>

    // ==================== FINES (AUTH REQUIRED) ====================

    /**
     * Get member fines list
     * GET /api/mobile/fines
     */
    @GET("mobile/fines")
    suspend fun getFineCases(
        @Query("status") status: String? = null,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<FineCaseResponse>>

    /**
     * Get fine case detail
     * GET /api/mobile/fines/{id}
     */
    @GET("mobile/fines/{id}")
    suspend fun getFineCaseDetail(
        @Path("id") fineCaseId: Int
    ): Response<ApiResponse<FineCaseResponse>>

    /**
     * Initiate Midtrans payment for a fine case
     * POST /api/mobile/fines/{id}/pay-midtrans
     */
    @POST("mobile/fines/{id}/pay-midtrans")
    suspend fun createFineMidtransPayment(
        @Path("id") fineCaseId: Int
    ): Response<ApiResponse<FinePaymentInitiationResponse>>

    // ==================== NOTIFICATIONS (AUTH REQUIRED) ====================

    /**
     * Get member's notifications (paginated)
     * GET /api/mobile/notifications
     */
    @GET("mobile/notifications")
    suspend fun getNotifications(
        @Query("is_read") isRead: Boolean? = null,
        @Query("type") type: String? = null,
        @Query("category") category: String? = null,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<NotificationResponse>>

    /**
     * Get unread notification count
     * GET /api/mobile/notifications/unread-count
     */
    @GET("mobile/notifications/unread-count")
    suspend fun getUnreadNotificationCount(): Response<ApiResponse<UnreadCountResponse>>

    /**
     * Mark a notification as read
     * POST /api/mobile/notifications/{id}/read
     */
    @POST("mobile/notifications/{id}/read")
    suspend fun markNotificationAsRead(
        @Path("id") notificationId: Int
    ): Response<ApiResponse<NotificationResponse>>

    /**
     * Mark all notifications as read
     * POST /api/mobile/notifications/read-all
     */
    @POST("mobile/notifications/read-all")
    suspend fun markAllNotificationsAsRead(
        @Query("category") category: String? = null
    ): Response<ApiResponse<Nothing>>

    /**
     * Delete a notification
     * DELETE /api/mobile/notifications/{id}
     */
    @DELETE("mobile/notifications/{id}")
    suspend fun deleteNotification(
        @Path("id") notificationId: Int
    ): Response<ApiResponse<Nothing>>

    /**
     * Delete all read notifications
     * DELETE /api/mobile/notifications/clear-read
     */
    @DELETE("mobile/notifications/clear-read")
    suspend fun clearReadNotifications(): Response<ApiResponse<Nothing>>

    // ==================== FCM TOKEN (AUTH REQUIRED) ====================

    /**
     * Register/update FCM token on backend
     * POST /api/member/fcm-token
     */
    @POST("member/fcm-token")
    suspend fun updateFcmToken(
        @Body body: Map<String, String>
    ): Response<ApiResponse<Nothing>>

    /**
     * Remove FCM token on logout
     * DELETE /api/member/fcm-token
     */
    @DELETE("member/fcm-token")
    suspend fun removeFcmToken(): Response<ApiResponse<Nothing>>

    /**
     * Get current notification preferences
     * GET /api/member/notification-preferences
     */
    @GET("member/notification-preferences")
    suspend fun getNotificationPreferences(): Response<ApiResponse<NotificationPreferenceResponse>>

    /**
     * Update notification preferences
     * PUT /api/member/notification-preferences
     */
    @PUT("member/notification-preferences")
    suspend fun updateNotificationPreferences(
        @Body body: NotificationPreferenceRequest
    ): Response<ApiResponse<NotificationPreferenceResponse>>

    /**
     * Register device token (multi-device)
     * POST /api/member/device-tokens
     */
    @POST("member/device-tokens")
    suspend fun registerDeviceToken(
        @Body body: DeviceTokenRequest
    ): Response<ApiResponse<Nothing>>

    /**
     * Deactivate device token
     * DELETE /api/member/device-tokens
     */
    @HTTP(method = "DELETE", path = "member/device-tokens", hasBody = true)
    suspend fun removeDeviceToken(
        @Body body: Map<String, String>
    ): Response<ApiResponse<Nothing>>

    // ==================== SOCIAL (PHASE 1) ====================

    @GET("mobile/social/profile/me")
    suspend fun getSocialProfile(): Response<ApiResponse<SocialProfileResponse>>

    @PUT("mobile/social/profile")
    suspend fun updateSocialProfile(
        @Body body: SocialUpdateProfileRequest
    ): Response<ApiResponse<SocialProfileResponse>>

    @PUT("mobile/social/profile/username")
    suspend fun changeSocialUsername(
        @Body body: SocialChangeUsernameRequest
    ): Response<ApiResponse<SocialUsernameResponse>>

    @POST("mobile/social/profile/avatar")
    suspend fun uploadSocialAvatar(
        @Body body: SocialAvatarRequest
    ): Response<ApiResponse<Map<String, String>>>

    @GET("mobile/social/profiles/{username}")
    suspend fun getPublicProfile(
        @Path("username") username: String
    ): Response<ApiResponse<SocialProfileResponse>>

    @GET("mobile/social/search/users")
    suspend fun searchSocialUsers(
        @Query("q") query: String,
        @Query("page") page: Int? = null,
        @Query("per_page") perPage: Int? = null
    ): Response<SocialPaginatedResponse<SocialUserSummaryResponse>>

    @GET("mobile/social/profiles/{username}/relationship")
    suspend fun getSocialRelationship(
        @Path("username") username: String
    ): Response<ApiResponse<SocialRelationshipResponse>>

    @POST("mobile/social/profiles/{username}/follow")
    suspend fun followProfile(
        @Path("username") username: String
    ): Response<ApiResponse<SocialFollowResultResponse>>

    @DELETE("mobile/social/profiles/{username}/follow")
    suspend fun unfollowProfile(
        @Path("username") username: String
    ): Response<ApiResponse<SocialFollowResultResponse>>

    @GET("mobile/social/profiles/{username}/followers")
    suspend fun getSocialFollowers(
        @Path("username") username: String,
        @Query("q") query: String? = null,
        @Query("page") page: Int? = null,
        @Query("per_page") perPage: Int? = null
    ): Response<SocialPaginatedResponse<SocialUserSummaryResponse>>

    @GET("mobile/social/profiles/{username}/following")
    suspend fun getSocialFollowing(
        @Path("username") username: String,
        @Query("q") query: String? = null,
        @Query("mutual") mutual: Int? = null,
        @Query("not_following_back") notFollowingBack: Int? = null,
        @Query("page") page: Int? = null,
        @Query("per_page") perPage: Int? = null
    ): Response<SocialPaginatedResponse<SocialUserSummaryResponse>>

    @DELETE("mobile/social/profiles/me/followers/{user}")
    suspend fun removeSocialFollower(
        @Path("user") userId: Int
    ): Response<ApiResponse<Nothing>>

    @GET("mobile/social/follow-requests")
    suspend fun getSocialFollowRequests(
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<SocialUserSummaryResponse>>

    @POST("mobile/social/follow-requests/{id}/accept")
    suspend fun acceptSocialFollowRequest(
        @Path("id") requestId: Int
    ): Response<ApiResponse<Nothing>>

    @POST("mobile/social/follow-requests/{id}/reject")
    suspend fun rejectSocialFollowRequest(
        @Path("id") requestId: Int
    ): Response<ApiResponse<Nothing>>

    @DELETE("mobile/social/follow-requests/{id}")
    suspend fun cancelSocialFollowRequest(
        @Path("id") requestId: Int
    ): Response<ApiResponse<Nothing>>

    @GET("mobile/social/privacy")
    suspend fun getSocialPrivacy(): Response<ApiResponse<SocialPrivacyResponse>>

    @PUT("mobile/social/privacy")
    suspend fun updateSocialPrivacy(
        @Body body: SocialUpdatePrivacyRequest
    ): Response<ApiResponse<SocialPrivacyResponse>>

    @GET("mobile/social/blocks")
    suspend fun getSocialBlocks(
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<SocialUserSummaryResponse>>

    @POST("mobile/social/blocks")
    suspend fun blockUser(
        @Body body: SocialUserTargetRequest
    ): Response<ApiResponse<Nothing>>

    @DELETE("mobile/social/blocks/{user}")
    suspend fun unblockUser(
        @Path("user") userId: Int
    ): Response<ApiResponse<Nothing>>

    @GET("mobile/social/mutes")
    suspend fun getSocialMutes(
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<SocialUserSummaryResponse>>

    @POST("mobile/social/mutes")
    suspend fun muteUser(
        @Body body: SocialUserTargetRequest
    ): Response<ApiResponse<Nothing>>

    @DELETE("mobile/social/mutes/{user}")
    suspend fun unmuteUser(
        @Path("user") userId: Int
    ): Response<ApiResponse<Nothing>>

    // ==================== READING COLLECTION (PHASE 2) ====================

    // Tab profil: Buku Saya & Rating milik pemilik profil (privasi di server).
    @GET("mobile/social/profiles/{username}/collection")
    suspend fun getProfileCollection(
        @Path("username") username: String,
        @Query("status") status: String? = null,
        @Query("favorite") favorite: Int? = null,
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<CollectionEntryResponse>>

    @GET("mobile/social/profiles/{username}/ratings")
    suspend fun getProfileRatings(
        @Path("username") username: String,
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<ProfileRatingResponse>>

    @GET("mobile/social/collection")
    suspend fun getCollection(
        @Query("status") status: String? = null,
        @Query("favorite") favorite: Int? = null,
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<CollectionEntryResponse>>

    @GET("mobile/social/collection/stats")
    suspend fun getCollectionStats(): Response<ApiResponse<CollectionStatsResponse>>

    @PUT("mobile/social/collection/{book}")
    suspend fun upsertCollection(
        @Path("book") bookId: Int,
        @Body body: CollectionUpdateRequest
    ): Response<ApiResponse<CollectionUpsertResponse>>

    @DELETE("mobile/social/collection/{book}")
    suspend fun deleteCollection(
        @Path("book") bookId: Int
    ): Response<ApiResponse<Nothing>>

    // ==================== READING LIST (PHASE 2) ====================

    @GET("mobile/social/lists")
    suspend fun getReadingLists(
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<ReadingListResponse>>

    @GET("mobile/social/lists/discover")
    suspend fun getDiscoverLists(
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<ReadingListResponse>>

    @GET("mobile/social/lists/{list}")
    suspend fun getReadingList(
        @Path("list") key: String,
        @Query("items_page") itemsPage: Int? = null
    ): Response<ApiResponse<ReadingListResponse>>

    @POST("mobile/social/lists")
    suspend fun createReadingList(
        @Body body: ReadingListRequest
    ): Response<ApiResponse<ReadingListResponse>>

    @PUT("mobile/social/lists/{list}")
    suspend fun updateReadingList(
        @Path("list") key: String,
        @Body body: ReadingListRequest
    ): Response<ApiResponse<ReadingListResponse>>

    @DELETE("mobile/social/lists/{list}")
    suspend fun deleteReadingList(
        @Path("list") key: String
    ): Response<ApiResponse<Nothing>>

    @POST("mobile/social/lists/{list}/books")
    suspend fun addListBooks(
        @Path("list") key: String,
        @Body body: ReadingListBooksRequest
    ): Response<ApiResponse<Map<String, Any>>>

    @DELETE("mobile/social/lists/{list}/books/{book}")
    suspend fun removeListBook(
        @Path("list") key: String,
        @Path("book") bookId: Int
    ): Response<ApiResponse<Map<String, Int>>>

    @PUT("mobile/social/lists/{list}/books/order")
    suspend fun reorderListBooks(
        @Path("list") key: String,
        @Body body: ReadingListReorderRequest
    ): Response<ApiResponse<ReadingListResponse>>

    // ==================== RATING & COMMENTS (PHASE 3) ====================

    // Beranda Social Reading (konsep §16)
    @GET("mobile/social/home")
    suspend fun getSocialHome(): Response<ApiResponse<SocialHomeResponse>>

    @GET("mobile/catalog/books/{book}/ratings")
    suspend fun socialRatingSummary(
        @Path("book") bookId: Int
    ): Response<ApiResponse<RatingSummaryResponse>>

    @PUT("mobile/ratings/{book}")
    suspend fun socialSubmitRating(
        @Path("book") bookId: Int,
        @Body body: RatingRequest
    ): Response<ApiResponse<RatingSummaryResponse>>

    @DELETE("mobile/ratings/{book}")
    suspend fun socialDeleteRating(
        @Path("book") bookId: Int
    ): Response<ApiResponse<RatingSummaryResponse>>

    @GET("mobile/books/{book}/my-rating-comments")
    suspend fun socialMyRatingSummary(
        @Path("book") bookId: Int
    ): Response<ApiResponse<MyRatingSummaryResponse>>

    @GET("mobile/catalog/books/{book}/comments")
    suspend fun socialBookComments(
        @Path("book") bookId: Int,
        @Query("sort") sort: String? = null,
        @Query("page") page: Int? = null,
        @Query("per_page") perPage: Int? = null
    ): Response<SocialPaginatedResponse<BookCommentResponse>>

    @POST("mobile/catalog/books/{book}/comments")
    suspend fun socialPostComment(
        @Path("book") bookId: Int,
        @Body body: CommentRequest
    ): Response<ApiResponse<BookCommentResponse>>

    @GET("mobile/comments/{comment}/replies")
    suspend fun socialCommentReplies(
        @Path("comment") commentId: Int,
        @Query("page") page: Int? = null
    ): Response<SocialPaginatedResponse<BookCommentResponse>>

    @POST("mobile/comments/{comment}/replies")
    suspend fun socialPostReply(
        @Path("comment") commentId: Int,
        @Body body: CommentRequest
    ): Response<ApiResponse<BookCommentResponse>>

    @PATCH("mobile/comments/{comment}")
    suspend fun socialUpdateComment(
        @Path("comment") commentId: Int,
        @Body body: CommentRequest
    ): Response<ApiResponse<BookCommentResponse>>

    @DELETE("mobile/comments/{comment}")
    suspend fun socialDeleteComment(
        @Path("comment") commentId: Int
    ): Response<ApiResponse<Nothing>>

    @POST("mobile/comments/{comment}/like")
    suspend fun socialLikeComment(
        @Path("comment") commentId: Int
    ): Response<ApiResponse<CommentLikeResponse>>

    @DELETE("mobile/comments/{comment}/like")
    suspend fun socialUnlikeComment(
        @Path("comment") commentId: Int
    ): Response<ApiResponse<CommentLikeResponse>>

    // ==================== MODERASI (PHASE 5) ====================
    @GET("mobile/social/reports/reasons")
    suspend fun socialReportReasons(): Response<ApiResponse<ReportReasonsResponse>>

    @POST("mobile/social/reports")
    suspend fun socialCreateReport(
        @Body body: CreateReportRequest
    ): Response<ApiResponse<CreateReportResponse>>

    @GET("mobile/social/restrictions/me")
    suspend fun socialMyRestrictions(): Response<ApiResponse<RestrictionListResponse>>

    @GET("mobile/social/appeals")
    suspend fun socialMyAppeals(): Response<ApiResponse<AppealListResponse>>

    @POST("mobile/social/appeals")
    suspend fun socialCreateAppeal(
        @Body body: CreateAppealRequest
    ): Response<ApiResponse<CreateAppealResponse>>
}
