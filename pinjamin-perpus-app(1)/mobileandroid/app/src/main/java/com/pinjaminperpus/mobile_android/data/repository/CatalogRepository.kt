package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.remote.ApiService
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import org.json.JSONObject
import retrofit2.Response

/**
 * Pencarian buku untuk book picker (Phase 2).
 * Memakai endpoint katalog yang sudah ada; tidak menambah jalur baru.
 */
interface CatalogSearchDataSource {
    suspend fun searchBooks(
        query: String,
        page: Int = 1
    ): Result<Pair<List<BookResponse>, PaginationInfo?>>
}

class CatalogRepository(private val api: ApiService) : CatalogSearchDataSource {

    /** Kategori (dengan `cover_url`, `icon`, `color`, dan `sort_order` dari web-staff). */
    suspend fun getCategories(): Result<List<CategoryResponse>> = try {
        val response = api.getCategories()
        val body = response.body()
        if (response.isSuccessful && body?.success == true) {
            Result.success(body.data ?: emptyList())
        } else {
            Result.failure(
                SocialRepository.SocialFailure(errorMessage(response), response.code().toString())
            )
        }
    } catch (e: Exception) {
        Result.failure(SocialRepository.SocialFailure("Tidak dapat terhubung ke server"))
    }

    /** Buku dengan jumlah peminjaman terbanyak (`borrowings_this_month` ikut dikirim). */
    suspend fun getPopular(limit: Int = 5): Result<List<BookResponse>> = try {
        val response = api.getPopularBooks(limit)
        val body = response.body()
        if (response.isSuccessful && body?.success == true) {
            Result.success(body.data ?: emptyList())
        } else {
            Result.failure(SocialRepository.SocialFailure(errorMessage(response), response.code().toString()))
        }
    } catch (e: Exception) {
        Result.failure(SocialRepository.SocialFailure("Tidak dapat terhubung ke server"))
    }

    /** Koleksi terbaru (urut `created_at` menurun). */
    suspend fun getNewArrivals(limit: Int = 6): Result<List<BookResponse>> = try {
        val response = api.getNewArrivals(limit)
        val body = response.body()
        if (response.isSuccessful && body?.success == true) {
            Result.success(body.data ?: emptyList())
        } else {
            Result.failure(SocialRepository.SocialFailure(errorMessage(response), response.code().toString()))
        }
    } catch (e: Exception) {
        Result.failure(SocialRepository.SocialFailure("Tidak dapat terhubung ke server"))
    }

    /** Rekomendasi berbasis riwayat pinjam (fallback ke populer di server bila kosong). */
    suspend fun getRecommendations(limit: Int = 8): Result<List<BookResponse>> = try {
        val response = api.getRecommendations(limit)
        val body = response.body()
        if (response.isSuccessful && body?.success == true) {
            Result.success(body.data ?: emptyList())
        } else {
            Result.failure(SocialRepository.SocialFailure(errorMessage(response), response.code().toString()))
        }
    } catch (e: Exception) {
        Result.failure(SocialRepository.SocialFailure("Tidak dapat terhubung ke server"))
    }

    /** Galeri "Jelajahi Buku Lainnya": seluruh katalog dengan paginasi. */
    suspend fun getAllBooks(
        page: Int = 1,
        perPage: Int = 12
    ): Result<Pair<List<BookResponse>, PaginationInfo?>> = try {
        val response = api.getAllBooks(perPage = perPage, page = page)
        val body = response.body()
        if (response.isSuccessful && body?.success == true) {
            Result.success((body.data ?: emptyList()) to body.pagination)
        } else {
            Result.failure(SocialRepository.SocialFailure(errorMessage(response), response.code().toString()))
        }
    } catch (e: Exception) {
        Result.failure(SocialRepository.SocialFailure("Tidak dapat terhubung ke server"))
    }

    override suspend fun searchBooks(
        query: String,
        page: Int
    ): Result<Pair<List<BookResponse>, PaginationInfo?>> {
        return try {
            val response = api.searchBooks(
                query = query,
                perPage = 20,
                page = page,
            )

            val body = response.body()

            if (response.isSuccessful && body?.success == true) {
                Result.success((body.data ?: emptyList()) to body.pagination)
            } else {
                Result.failure(
                    SocialRepository.SocialFailure(
                        message = errorMessage(response),
                        status = response.code()
                    )
                )
            }
        } catch (e: Exception) {
            Result.failure(SocialRepository.SocialFailure("Tidak dapat terhubung ke server"))
        }
    }

    private fun errorMessage(response: Response<*>): String {
        val fallback = "Gagal memuat buku (${response.code()})"

        return try {
            val raw = response.errorBody()?.string()
            if (raw.isNullOrBlank()) fallback else {
                JSONObject(raw).optString("message", fallback)
            }
        } catch (_: Exception) {
            fallback
        }
    }
}
