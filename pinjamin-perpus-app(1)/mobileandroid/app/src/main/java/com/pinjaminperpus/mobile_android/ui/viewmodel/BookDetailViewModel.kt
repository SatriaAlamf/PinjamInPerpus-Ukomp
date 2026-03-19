package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.*
import com.pinjaminperpus.mobile_android.data.repository.BookRepository
import com.pinjaminperpus.mobile_android.data.repository.BorrowingRepository
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch

/**
 * BookDetailViewModel - manages book detail, review, favorite, like, and reply state
 * Equivalent to web-staff book detail page + review management
 *
 * Handles:
 * - Book detail with full information
 * - Reviews list with pagination and filters
 * - Rating distribution
 * - Submit/Edit/Delete reviews
 * - Report reviews
 * - Like/Unlike reviews
 * - Reply to reviews
 * - Favorite/Unfavorite books
 */
class BookDetailViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val bookRepository = BookRepository(apiService)
    private val borrowingRepository = BorrowingRepository(apiService)

    // ==================== BOOK DETAIL ====================

    private val _book = MutableStateFlow<BookResponse?>(null)
    val book: StateFlow<BookResponse?> = _book.asStateFlow()

    private val _reviewsSummary = MutableStateFlow<ReviewsSummary?>(null)
    val reviewsSummary: StateFlow<ReviewsSummary?> = _reviewsSummary.asStateFlow()

    private val _canReview = MutableStateFlow(false)
    val canReview: StateFlow<Boolean> = _canReview.asStateFlow()

    private val _hasActiveBorrowing = MutableStateFlow(false)
    val hasActiveBorrowing: StateFlow<Boolean> = _hasActiveBorrowing.asStateFlow()

    private val _memberReview = MutableStateFlow<ReviewResponse?>(null)
    val memberReview: StateFlow<ReviewResponse?> = _memberReview.asStateFlow()

    // ==================== FAVORITE ====================

    private val _isFavorited = MutableStateFlow(false)
    val isFavorited: StateFlow<Boolean> = _isFavorited.asStateFlow()

    // ==================== REVIEWS LIST ====================

    private val _reviews = MutableStateFlow<List<ReviewResponse>>(emptyList())
    val reviews: StateFlow<List<ReviewResponse>> = _reviews.asStateFlow()

    private val _reviewPagination = MutableStateFlow<PaginationInfo?>(null)
    val reviewPagination: StateFlow<PaginationInfo?> = _reviewPagination.asStateFlow()

    private val _ratingDistribution = MutableStateFlow<Map<String, Int>>(emptyMap())
    val ratingDistribution: StateFlow<Map<String, Int>> = _ratingDistribution.asStateFlow()

    private val _filterRating = MutableStateFlow<Int?>(null)
    val filterRating: StateFlow<Int?> = _filterRating.asStateFlow()

    // ==================== REPLIES ====================

    private val _reviewReplies = MutableStateFlow<Map<Int, List<ReviewReplyResponse>>>(emptyMap())
    val reviewReplies: StateFlow<Map<Int, List<ReviewReplyResponse>>> = _reviewReplies.asStateFlow()

    // ==================== UI STATE ====================

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _isLoadingReviews = MutableStateFlow(false)
    val isLoadingReviews: StateFlow<Boolean> = _isLoadingReviews.asStateFlow()

    private val _isSubmittingReview = MutableStateFlow(false)
    val isSubmittingReview: StateFlow<Boolean> = _isSubmittingReview.asStateFlow()

    // ==================== BORROW STATE ====================

    private val _isBorrowing = MutableStateFlow(false)
    val isBorrowing: StateFlow<Boolean> = _isBorrowing.asStateFlow()

    private val _borrowSuccess = MutableStateFlow<String?>(null)
    val borrowSuccess: StateFlow<String?> = _borrowSuccess.asStateFlow()

    private val _borrowError = MutableStateFlow<String?>(null)
    val borrowError: StateFlow<String?> = _borrowError.asStateFlow()

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _reviewError = MutableStateFlow<String?>(null)
    val reviewError: StateFlow<String?> = _reviewError.asStateFlow()

    private val _reviewSuccess = MutableStateFlow<String?>(null)
    val reviewSuccess: StateFlow<String?> = _reviewSuccess.asStateFlow()

    private var currentBookId: Int = 0
    private var reviewPage = 1

    // ==================== ACTIONS ====================

    /**
     * Load book detail
     */
    fun loadBookDetail(bookId: Int) {
        currentBookId = bookId
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null

            val result = bookRepository.getBookDetail(bookId)
            result.onSuccess { detail ->
                _book.value = detail.book
                _reviewsSummary.value = detail.reviews
                _canReview.value = detail.canReview
                _hasActiveBorrowing.value = detail.hasActiveBorrowing
                _memberReview.value = detail.memberReview
                _ratingDistribution.value = detail.reviews?.ratingDistribution ?: emptyMap()
                _reviews.value = detail.reviews?.recent ?: emptyList()
                _isFavorited.value = detail.isFavorited
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isLoading.value = false
        }
    }

    /**
     * Load all reviews for the book (paginated)
     */
    fun loadAllReviews(rating: Int? = null) {
        _filterRating.value = rating
        reviewPage = 1
        viewModelScope.launch {
            _isLoadingReviews.value = true

            val result = bookRepository.getBookReviews(
                bookId = currentBookId,
                rating = rating,
                sortBy = "likes_count",
                sortOrder = "desc",
                perPage = 10,
                page = 1
            )
            result.onSuccess { (reviewList, pagination) ->
                _reviews.value = reviewList
                _reviewPagination.value = pagination
            }

            _isLoadingReviews.value = false
        }
    }

    /**
     * Load more reviews
     */
    fun loadMoreReviews() {
        val pagination = _reviewPagination.value ?: return
        if (reviewPage >= pagination.lastPage) return
        if (_isLoadingReviews.value) return

        reviewPage++
        viewModelScope.launch {
            _isLoadingReviews.value = true

            val result = bookRepository.getBookReviews(
                bookId = currentBookId,
                rating = _filterRating.value,
                sortBy = "likes_count",
                sortOrder = "desc",
                perPage = 10,
                page = reviewPage
            )
            result.onSuccess { (newReviews, newPagination) ->
                _reviews.value = _reviews.value + newReviews
                _reviewPagination.value = newPagination
            }

            _isLoadingReviews.value = false
        }
    }

    /**
     * Submit a new review
     */
    fun submitReview(rating: Int, comment: String) {
        viewModelScope.launch {
            _isSubmittingReview.value = true
            _reviewError.value = null

            val result = bookRepository.submitReview(
                bookId = currentBookId,
                rating = rating,
                comment = comment
            )
            result.onSuccess { review ->
                _reviewSuccess.value = "Ulasan berhasil dikirim!"
                _canReview.value = false
                _memberReview.value = review
                // Reload book detail to refresh ratings
                loadBookDetail(currentBookId)
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }

            _isSubmittingReview.value = false
        }
    }

    /**
     * Update existing review
     */
    fun updateReview(reviewId: Int, rating: Int, comment: String) {
        viewModelScope.launch {
            _isSubmittingReview.value = true
            _reviewError.value = null

            val result = bookRepository.updateReview(
                reviewId = reviewId,
                rating = rating,
                comment = comment
            )
            result.onSuccess { review ->
                _reviewSuccess.value = "Ulasan berhasil diperbarui!"
                _memberReview.value = review
                // Reload
                loadBookDetail(currentBookId)
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }

            _isSubmittingReview.value = false
        }
    }

    /**
     * Delete review
     */
    fun deleteReview(reviewId: Int) {
        viewModelScope.launch {
            _isSubmittingReview.value = true

            val result = bookRepository.deleteReview(reviewId)
            result.onSuccess {
                _reviewSuccess.value = "Ulasan berhasil dihapus"
                _memberReview.value = null
                _canReview.value = true
                loadBookDetail(currentBookId)
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }

            _isSubmittingReview.value = false
        }
    }

    /**
     * Report review
     */
    fun reportReview(reviewId: Int, reason: String) {
        viewModelScope.launch {
            val result = bookRepository.reportReview(reviewId, reason)
            result.onSuccess {
                _reviewSuccess.value = "Ulasan berhasil dilaporkan"
                // Remove reported review from list
                _reviews.value = _reviews.value.filter { it.id != reviewId }
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }
        }
    }

    // ==================== FAVORITE ====================

    /**
     * Toggle favorite on current book
     */
    fun toggleFavorite() {
        if (currentBookId <= 0) return
        viewModelScope.launch {
            val result = bookRepository.toggleFavorite(currentBookId)
            result.onSuccess { response ->
                _isFavorited.value = response.isFavorited
                _reviewSuccess.value = if (response.isFavorited)
                    "Buku ditambahkan ke favorit"
                else
                    "Buku dihapus dari favorit"
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }
        }
    }

    // ==================== LIKES ====================

    /**
     * Toggle like on a review
     */
    fun toggleLike(reviewId: Int) {
        viewModelScope.launch {
            val result = bookRepository.toggleReviewLike(reviewId)
            result.onSuccess { response ->
                // Update the review in the list
                _reviews.value = _reviews.value.map { review ->
                    if (review.id == reviewId) {
                        review.copy(
                            isLiked = response.isLiked,
                            likesCount = response.likesCount
                        )
                    } else review
                }
                // Also update memberReview if it was liked
                val currentMemberReview = _memberReview.value
                if (currentMemberReview != null && currentMemberReview.id == reviewId) {
                    _memberReview.value = currentMemberReview.copy(
                        isLiked = response.isLiked,
                        likesCount = response.likesCount
                    )
                }
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }
        }
    }

    // ==================== REPLIES ====================

    /**
     * Load replies for a specific review
     */
    fun loadReplies(reviewId: Int) {
        viewModelScope.launch {
            val result = bookRepository.getReviewReplies(reviewId)
            result.onSuccess { replies ->
                _reviewReplies.value = _reviewReplies.value + (reviewId to replies)
            }
        }
    }

    /**
     * Submit reply to a review
     */
    fun submitReply(reviewId: Int, content: String) {
        viewModelScope.launch {
            val result = bookRepository.submitReviewReply(reviewId, content)
            result.onSuccess { reply ->
                // Add to local replies list
                val currentReplies = _reviewReplies.value[reviewId] ?: emptyList()
                _reviewReplies.value = _reviewReplies.value + (reviewId to (currentReplies + reply))
                // Update replies count in review
                _reviews.value = _reviews.value.map { review ->
                    if (review.id == reviewId) {
                        review.copy(repliesCount = review.repliesCount + 1)
                    } else review
                }
                _reviewSuccess.value = "Balasan berhasil dikirim"
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }
        }
    }

    /**
     * Delete own reply
     */
    fun deleteReply(reviewId: Int, replyId: Int) {
        viewModelScope.launch {
            val result = bookRepository.deleteReviewReply(replyId)
            result.onSuccess {
                // Remove from local replies
                val currentReplies = _reviewReplies.value[reviewId] ?: emptyList()
                _reviewReplies.value = _reviewReplies.value + (reviewId to currentReplies.filter { it.id != replyId })
                // Update replies count
                _reviews.value = _reviews.value.map { review ->
                    if (review.id == reviewId) {
                        review.copy(repliesCount = (review.repliesCount - 1).coerceAtLeast(0))
                    } else review
                }
                _reviewSuccess.value = "Balasan berhasil dihapus"
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }
        }
    }

    // ==================== BORROW ====================

    /**
     * Request to borrow the current book.
     * Creates a pending borrowing that staff must confirm.
     */
    fun requestBorrow() {
        if (currentBookId <= 0) return
        viewModelScope.launch {
            _isBorrowing.value = true
            _borrowError.value = null

            val result = borrowingRepository.requestBorrow(currentBookId)
            result.onSuccess { response ->
                _borrowSuccess.value = response.message
                    ?: "Permintaan peminjaman berhasil diajukan! Silakan tunjukkan ke petugas untuk konfirmasi."
                _hasActiveBorrowing.value = true
                // Refresh book detail to update available stock
                loadBookDetail(currentBookId)
            }.onFailure { exception ->
                _borrowError.value = exception.message
            }

            _isBorrowing.value = false
        }
    }

    fun clearBorrowSuccess() {
        _borrowSuccess.value = null
    }

    fun clearBorrowError() {
        _borrowError.value = null
    }

    fun clearReviewSuccess() {
        _reviewSuccess.value = null
    }

    fun clearReviewError() {
        _reviewError.value = null
    }

    fun clearError() {
        _error.value = null
    }

    /**
     * Refresh book detail
     */
    fun refresh() {
        if (currentBookId > 0) {
            loadBookDetail(currentBookId)
        }
    }
}
