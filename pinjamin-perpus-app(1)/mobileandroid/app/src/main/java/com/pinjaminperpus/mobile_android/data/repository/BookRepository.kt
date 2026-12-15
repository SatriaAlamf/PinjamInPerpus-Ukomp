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
        language: String? = null,
        yearFrom: Int? = null,
        yearTo: Int? = null,
        pagesMin: Int? = null,
        pagesMax: Int? = null,
        author: String? = null,
        publisher: String? = null,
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
                language = language,
                yearFrom = yearFrom,
                yearTo = yearTo,
                pagesMin = pagesMin,
                pagesMax = pagesMax,
                author = author,
                publisher = publisher,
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
     * Seluruh katalog dengan filter + paginasi (`GET mobile/catalog/books`).
     * Dipakai mode hasil Katalog dan rak Discovery.
     */
    suspend fun getAllBooks(
        categoryId: Int? = null,
        available: Boolean? = null,
        language: String? = null,
        yearFrom: Int? = null,
        yearTo: Int? = null,
        pagesMin: Int? = null,
        pagesMax: Int? = null,
        author: String? = null,
        publisher: String? = null,
        sortBy: String? = null,
        sortOrder: String? = null,
        perPage: Int? = 20,
        page: Int? = 1
    ): Result<Pair<List<BookResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getAllBooks(
                categoryId = categoryId,
                available = available,
                language = language,
                yearFrom = yearFrom,
                yearTo = yearTo,
                pagesMin = pagesMin,
                pagesMax = pagesMax,
                author = author,
                publisher = publisher,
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

    // ==================== RATINGS (SPLIT, P0) ====================
    // ANTICIPATED endpoints — server not yet implemented; failures surface as plain errors.

    /**
     * Get rating summary + own rating
     */
    suspend fun getBookRatings(bookId: Int): Result<BookRatingsResponse> {
        return try {
            val response = apiService.getBookRatings(bookId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat rating"))
                }
            } else {
                Result.failure(Exception("Gagal memuat rating: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Save or update own rating (1-5)
     */
    suspend fun saveRating(bookId: Int, rating: Int): Result<BookRatingResponse> {
        return try {
            val response = apiService.saveRating(bookId, SaveRatingRequest(rating = rating))
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal menyimpan rating"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    403 -> "Hanya member aktif yang dapat memberi rating"
                    404 -> "Fitur rating belum tersedia di server"
                    else -> "Gagal menyimpan rating"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Delete own rating
     */
    suspend fun deleteRating(bookId: Int): Result<Unit> {
        return try {
            val response = apiService.deleteRating(bookId)
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                val errorMsg = when (response.code()) {
                    404 -> "Fitur rating belum tersedia di server"
                    else -> "Gagal menghapus rating"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== COMMENTS (SPLIT, P0) ====================
    // ANTICIPATED endpoints — server not yet implemented; failures surface as plain errors.

    /**
     * List comments for a book (paginated)
     */
    suspend fun getBookComments(
        bookId: Int,
        perPage: Int? = 10,
        page: Int? = 1
    ): Result<Pair<List<CommentResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getBookComments(bookId, perPage = perPage, page = page)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat komentar"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    404 -> "Fitur komentar belum tersedia di server"
                    else -> "Gagal memuat komentar: ${response.code()}"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Create a comment on a book
     */
    suspend fun createComment(bookId: Int, comment: String): Result<CommentResponse> {
        return try {
            val response = apiService.createComment(bookId, CreateCommentRequest(comment = comment))
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengirim komentar"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    403 -> "Hanya member aktif yang dapat berkomentar"
                    404 -> "Fitur komentar belum tersedia di server"
                    else -> "Gagal mengirim komentar"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Update own comment
     */
    suspend fun updateComment(commentId: Int, comment: String): Result<CommentResponse> {
        return try {
            val response = apiService.updateComment(commentId, UpdateCommentRequest(comment = comment))
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengubah komentar"))
                }
            } else {
                Result.failure(Exception("Gagal mengubah komentar"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Delete own comment
     */
    suspend fun deleteComment(commentId: Int): Result<Unit> {
        return try {
            val response = apiService.deleteComment(commentId)
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal menghapus komentar"))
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
    /**
     * Beranda Social Reading: aktivitas terstruktur + penemuan buku.
     * Gagal dengan tenang (guest-safe) — bagian sosial bersifat opsional.
     */
    suspend fun getSocialHome(): Result<SocialHomeResponse> {
        return try {
            val response = apiService.getSocialHome()
            val body = response.body()
            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.success(body.data)
            } else {
                Result.failure(Exception("Gagal memuat beranda sosial"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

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
