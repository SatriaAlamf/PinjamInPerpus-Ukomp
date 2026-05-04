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
        @Query("sort_by") sortBy: String? = null,
        @Query("sort_order") sortOrder: String? = null,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<BookResponse>>

    /**
     * Get book detail with reviews summary
     * GET /api/mobile/catalog/books/{id}
     */
    @GET("mobile/catalog/books/{id}")
    suspend fun getBookDetail(
        @Path("id") bookId: Int
    ): Response<ApiResponse<BookDetailResponse>>

    /**
     * Get all reviews for a book (paginated)
     * GET /api/mobile/catalog/books/{id}/reviews
     */
    @GET("mobile/catalog/books/{id}/reviews")
    suspend fun getBookReviews(
        @Path("id") bookId: Int,
        @Query("rating") rating: Int? = null,
        @Query("sort_by") sortBy: String? = null,
        @Query("sort_order") sortOrder: String? = null,
        @Query("per_page") perPage: Int? = null,
        @Query("page") page: Int? = null
    ): Response<PaginatedResponse<ReviewResponse>>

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

    // ==================== REVIEWS (AUTH REQUIRED) ====================

    /**
     * Submit a new review
     * POST /api/mobile/reviews
     */
    @POST("mobile/reviews")
    suspend fun submitReview(
        @Body body: ReviewRequest
    ): Response<ApiResponse<ReviewResponse>>

    /**
     * Update existing review
     * PUT /api/mobile/reviews/{id}
     */
    @PUT("mobile/reviews/{id}")
    suspend fun updateReview(
        @Path("id") reviewId: Int,
        @Body body: ReviewUpdateRequest
    ): Response<ApiResponse<ReviewResponse>>

    /**
     * Delete a review
     * DELETE /api/mobile/reviews/{id}
     */
    @DELETE("mobile/reviews/{id}")
    suspend fun deleteReview(
        @Path("id") reviewId: Int
    ): Response<ApiResponse<Nothing>>

    /**
     * Report a review
     * POST /api/mobile/reviews/{id}/report
     */
    @POST("mobile/reviews/{id}/report")
    suspend fun reportReview(
        @Path("id") reviewId: Int,
        @Body body: ReportReviewRequest
    ): Response<ApiResponse<ReviewResponse>>

    /**
     * Get member's own review for a book
     * GET /api/mobile/reviews/book/{id}/my-review
     */
    @GET("mobile/reviews/book/{id}/my-review")
    suspend fun getMyReview(
        @Path("id") bookId: Int
    ): Response<ApiResponse<MyReviewResponse>>

    // ==================== REVIEW LIKES (AUTH REQUIRED) ====================

    /**
     * Toggle like on a review
     * POST /api/mobile/reviews/{id}/like
     */
    @POST("mobile/reviews/{id}/like")
    suspend fun toggleReviewLike(
        @Path("id") reviewId: Int
    ): Response<ApiResponse<LikeToggleResponse>>

    // ==================== REVIEW REPLIES (AUTH REQUIRED) ====================

    /**
     * Get replies for a review
     * GET /api/mobile/reviews/{id}/replies
     */
    @GET("mobile/reviews/{id}/replies")
    suspend fun getReviewReplies(
        @Path("id") reviewId: Int
    ): Response<ApiResponse<List<ReviewReplyResponse>>>

    /**
     * Submit reply to a review
     * POST /api/mobile/reviews/{id}/replies
     */
    @POST("mobile/reviews/{id}/replies")
    suspend fun submitReviewReply(
        @Path("id") reviewId: Int,
        @Body body: ReviewReplyRequest
    ): Response<ApiResponse<ReviewReplyResponse>>

    /**
     * Delete own reply
     * DELETE /api/mobile/reviews/replies/{id}
     */
    @DELETE("mobile/reviews/replies/{id}")
    suspend fun deleteReviewReply(
        @Path("id") replyId: Int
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
    suspend fun markAllNotificationsAsRead(): Response<ApiResponse<Nothing>>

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
}
