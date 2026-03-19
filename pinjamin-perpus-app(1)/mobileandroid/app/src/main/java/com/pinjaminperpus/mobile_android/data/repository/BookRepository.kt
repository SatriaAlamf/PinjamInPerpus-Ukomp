package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.remote.ApiService
import com.pinjaminperpus.mobile_android.data.remote.response.*

/**
 * Book Repository - handles catalog, book detail, and review operations
 * Equivalent to web-staff bookService.ts + categoryService.ts + reviewService.ts
 */
class BookRepository(
    private val apiService: ApiService
) {

    // ==================== CATEGORIES ====================

    /**
     * Get all categories with book counts
     * Equivalent to web-staff: categoryService.getCategories()
     */
    suspend fun getCategories(): Result<List<CategoryResponse>> {
        return try {
            val response = apiService.getCategories()
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat kategori"))
                }
            } else {
                Result.failure(Exception("Gagal memuat kategori: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== BOOKS ====================

    /**
     * Search books across all categories
     * Equivalent to web-staff: bookService.getBooks(filters)
     */
    suspend fun searchBooks(
        query: String,
        categoryId: Int? = null,
        available: Boolean? = null,
        sortBy: String? = null,
        sortOrder: String? = null,
        perPage: Int? = 20,
        page: Int? = 1
    ): Result<Pair<List<BookResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.searchBooks(
                query = query,
                categoryId = categoryId,
                available = available,
                sortBy = sortBy,
                sortOrder = sortOrder,
                perPage = perPage,
                page = page
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mencari buku"))
                }
            } else {
                Result.failure(Exception("Gagal mencari buku: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get books by category
     * Equivalent to web-staff: bookService.getBooks({category_id})
     */
    suspend fun getBooksByCategory(
        categoryId: Int,
        search: String? = null,
        available: Boolean? = null,
        sortBy: String? = null,
        sortOrder: String? = null,
        perPage: Int? = 20,
        page: Int? = 1
    ): Result<Pair<List<BookResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getBooksByCategory(
                categoryId = categoryId,
                search = search,
                available = available,
                sortBy = sortBy,
                sortOrder = sortOrder,
                perPage = perPage,
                page = page
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat buku"))
                }
            } else {
                Result.failure(Exception("Gagal memuat buku: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get popular books
     */
    suspend fun getPopularBooks(limit: Int = 10): Result<List<BookResponse>> {
        return try {
            val response = apiService.getPopularBooks(limit)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat buku populer"))
                }
            } else {
                Result.failure(Exception("Gagal memuat buku populer: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get new arrivals
     */
    suspend fun getNewArrivals(limit: Int = 10): Result<List<BookResponse>> {
        return try {
            val response = apiService.getNewArrivals(limit)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat buku terbaru"))
                }
            } else {
                Result.failure(Exception("Gagal memuat buku terbaru: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get recommended books
     */
    suspend fun getRecommendations(limit: Int = 10): Result<List<BookResponse>> {
        return try {
            val response = apiService.getRecommendations(limit)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    // Fallback to popular books
                    getPopularBooks(limit)
                }
            } else {
                // Fallback to popular books if auth required
                getPopularBooks(limit)
            }
        } catch (e: Exception) {
            getPopularBooks(limit)
        }
    }

    // ==================== BOOK DETAIL ====================

    /**
     * Get book detail with reviews summary
     * Equivalent to web-staff: bookService.getBook(id)
     */
    suspend fun getBookDetail(bookId: Int): Result<BookDetailResponse> {
        return try {
            val response = apiService.getBookDetail(bookId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat detail buku"))
                }
            } else {
                Result.failure(Exception("Buku tidak ditemukan"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Find a book by QR code data string
     * Uses POST /mobile/catalog/find-by-qr endpoint
     */
    suspend fun findBookByQr(qrData: String): Result<BookDetailResponse> {
        return try {
            val response = apiService.findBookByQr(mapOf("qr_data" to qrData))
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Buku tidak ditemukan"))
                }
            } else {
                Result.failure(Exception("Buku tidak ditemukan dari QR code"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get all reviews for a book (paginated)
     * Equivalent to web-staff: reviewService.getReviews({book_id})
     */
    suspend fun getBookReviews(
        bookId: Int,
        rating: Int? = null,
        sortBy: String? = null,
        sortOrder: String? = null,
        perPage: Int? = 10,
        page: Int? = 1
    ): Result<Pair<List<ReviewResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getBookReviews(
                bookId = bookId,
                rating = rating,
                sortBy = sortBy,
                sortOrder = sortOrder,
                perPage = perPage,
                page = page
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat ulasan"))
                }
            } else {
                Result.failure(Exception("Gagal memuat ulasan: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== REVIEWS ====================

    /**
     * Submit a new review
     * Equivalent to web-staff: reviewService (POST)
     */
    suspend fun submitReview(
        bookId: Int,
        rating: Int,
        comment: String
    ): Result<ReviewResponse> {
        return try {
            val response = apiService.submitReview(
                ReviewRequest(bookId = bookId, rating = rating, comment = comment)
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengirim ulasan"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    422 -> "Anda sudah memberikan ulasan atau belum meminjam buku ini"
                    401 -> "Silakan login terlebih dahulu"
                    else -> "Gagal mengirim ulasan"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Update existing review
     */
    suspend fun updateReview(
        reviewId: Int,
        rating: Int? = null,
        comment: String? = null
    ): Result<ReviewResponse> {
        return try {
            val response = apiService.updateReview(
                reviewId = reviewId,
                body = ReviewUpdateRequest(rating = rating, comment = comment)
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengubah ulasan"))
                }
            } else {
                Result.failure(Exception("Gagal mengubah ulasan"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Delete a review
     */
    suspend fun deleteReview(reviewId: Int): Result<Unit> {
        return try {
            val response = apiService.deleteReview(reviewId)
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal menghapus ulasan"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Report a review
     */
    suspend fun reportReview(reviewId: Int, reason: String): Result<ReviewResponse> {
        return try {
            val response = apiService.reportReview(
                reviewId = reviewId,
                body = ReportReviewRequest(reason = reason)
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal melaporkan ulasan"))
                }
            } else {
                Result.failure(Exception("Gagal melaporkan ulasan"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== REVIEW LIKES ====================

    /**
     * Toggle like on a review
     */
    suspend fun toggleReviewLike(reviewId: Int): Result<LikeToggleResponse> {
        return try {
            val response = apiService.toggleReviewLike(reviewId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengubah like"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    else -> "Gagal mengubah like"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== REVIEW REPLIES ====================

    /**
     * Get replies for a review
     */
    suspend fun getReviewReplies(reviewId: Int): Result<List<ReviewReplyResponse>> {
        return try {
            val response = apiService.getReviewReplies(reviewId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.success(emptyList())
                }
            } else {
                Result.success(emptyList())
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Submit reply to a review
     */
    suspend fun submitReviewReply(reviewId: Int, content: String): Result<ReviewReplyResponse> {
        return try {
            val response = apiService.submitReviewReply(
                reviewId = reviewId,
                body = ReviewReplyRequest(content = content)
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengirim balasan"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    else -> "Gagal mengirim balasan"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Delete own reply
     */
    suspend fun deleteReviewReply(replyId: Int): Result<Unit> {
        return try {
            val response = apiService.deleteReviewReply(replyId)
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal menghapus balasan"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== FAVORITES ====================

    /**
     * Get member's favorite books
     */
    suspend fun getFavoriteBooks(
        perPage: Int? = 20,
        page: Int? = 1
    ): Result<Pair<List<BookResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getFavoriteBooks(perPage = perPage, page = page)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.success(Pair(emptyList(), null))
                }
            } else {
                Result.success(Pair(emptyList(), null))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Toggle favorite on a book
     */
    suspend fun toggleFavorite(bookId: Int): Result<FavoriteToggleResponse> {
        return try {
            val response = apiService.toggleFavorite(bookId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengubah favorit"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    else -> "Gagal mengubah favorit"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get all favorite book IDs (for batch checking in catalog)
     */
    suspend fun getFavoriteIds(): Result<List<Int>> {
        return try {
            val response = apiService.getFavoriteIds()
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data.bookIds)
                } else {
                    Result.success(emptyList())
                }
            } else {
                Result.success(emptyList())
            }
        } catch (e: Exception) {
            Result.success(emptyList())
        }
    }

    // ==================== HOME ====================

    /**
     * Get home screen data
     */
    suspend fun getHomeData(): Result<HomeResponse> {
        return try {
            val response = apiService.getHomeData()
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat halaman utama"))
                }
            } else {
                Result.failure(Exception("Gagal memuat halaman utama"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get banners
     */
    suspend fun getBanners(): Result<List<BannerResponse>> {
        return try {
            val response = apiService.getActiveBanners()
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.success(emptyList())
                }
            } else {
                Result.success(emptyList())
            }
        } catch (e: Exception) {
            Result.success(emptyList())
        }
    }
}
