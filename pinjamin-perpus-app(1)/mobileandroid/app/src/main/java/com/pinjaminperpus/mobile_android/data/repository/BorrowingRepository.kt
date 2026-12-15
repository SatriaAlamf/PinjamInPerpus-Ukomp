package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.remote.ApiService
import com.pinjaminperpus.mobile_android.data.remote.response.*

/**
 * Borrowing Repository - handles all borrowing operations for mobile member.
 * Equivalent to web-staff borrowingService.ts
 *
 * Covers:
 * - Get active borrowings
 * - Get borrowing history
 * - Get borrowing detail
 * - Get borrowing statistics
 * - Request borrow (from book detail)
 * - Request return
 * - Request extension
 */
class BorrowingRepository(
    private val apiService: ApiService
) {

    /**
     * Ambil pesan `message` dari body galat backend (trait ApiResponse).
     *
     * Tanpa ini layar hanya bisa menulis "Gagal memuat …: 403", padahal backend
     * memberi alasan yang menentukan tindakan pengguna, mis.
     * "Fitur ini hanya untuk member aktif…" atau "Akun Anda diblokir otomatis
     * karena denda belum dibayar…".
     */
    private fun errorMessage(response: retrofit2.Response<*>, fallback: String): String {
        val raw = try {
            response.errorBody()?.string()
        } catch (_: Exception) {
            null
        }

        if (!raw.isNullOrBlank()) {
            try {
                val message = org.json.JSONObject(raw).optString("message")
                if (message.isNotBlank()) return message
            } catch (_: Exception) {
                // Body bukan JSON — pakai pesan cadangan.
            }
        }

        return if (response.code() == 401) "Silakan login terlebih dahulu" else fallback
    }

    // ==================== FINE CASES ====================

    suspend fun getFineCases(
        status: String? = null,
        perPage: Int? = 10,
        page: Int? = 1
    ): Result<Pair<List<FineCaseResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getFineCases(status = status, perPage = perPage, page = page)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat data denda"))
                }
            } else {
                Result.failure(
                    Exception(errorMessage(response, "Gagal memuat data denda: ${response.code()}"))
                )
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Siapkan transaksi Midtrans Snap (sandbox/production mengikuti server).
     * Balasan memuat `redirect_url` halaman pembayaran Midtrans.
     */
    suspend fun createFineMidtransPayment(fineCaseId: Int): Result<FinePaymentInitiationResponse> {
        return try {
            val response = apiService.createFineMidtransPayment(fineCaseId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal membuat transaksi pembayaran"))
                }
            } else {
                Result.failure(
                    Exception(
                        errorMessage(
                            response,
                            "Gagal menyiapkan pembayaran denda: ${response.code()}"
                        )
                    )
                )
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== BORROWING LIST ====================

    /**
     * Get member's active borrowings (active + pending + overdue)
     * Equivalent to web-staff: borrowingService.getActiveBorrowings()
     */
    suspend fun getActiveBorrowings(): Result<List<BorrowingResponse>> {
        return try {
            val response = apiService.getActiveBorrowings()
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat peminjaman aktif"))
                }
            } else {
                val errorMsg = errorMessage(response, "Gagal memuat peminjaman aktif: ${response.code()}")
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get member's borrowing history (returned books)
     * Equivalent to web-staff: borrowingService.getBorrowings({status: 'returned'})
     */
    suspend fun getBorrowingHistory(
        perPage: Int? = 10,
        page: Int? = 1
    ): Result<Pair<List<BorrowingResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getBorrowingHistory(perPage = perPage, page = page)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat riwayat peminjaman"))
                }
            } else {
                val errorMsg = errorMessage(response, "Gagal memuat riwayat: ${response.code()}")
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get all borrowings with optional status filter
     */
    suspend fun getBorrowings(
        status: String? = null,
        perPage: Int? = 10,
        page: Int? = 1
    ): Result<Pair<List<BorrowingResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getBorrowings(
                status = status,
                perPage = perPage,
                page = page
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat peminjaman"))
                }
            } else {
                Result.failure(
                    Exception(errorMessage(response, "Gagal memuat peminjaman: ${response.code()}"))
                )
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== BORROWING DETAIL ====================

    /**
     * Get borrowing detail by ID
     * Equivalent to web-staff: borrowingService.getBorrowing(id)
     */
    suspend fun getBorrowingDetail(borrowingId: Int): Result<BorrowingResponse> {
        return try {
            val response = apiService.getBorrowingDetail(borrowingId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat detail peminjaman"))
                }
            } else {
                Result.failure(Exception("Peminjaman tidak ditemukan"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== STATISTICS ====================

    /**
     * Get borrowing statistics for the member
     */
    suspend fun getStatistics(): Result<BorrowingStatisticsResponse> {
        return try {
            val response = apiService.getBorrowingStatistics()
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat statistik"))
                }
            } else {
                Result.failure(
                    Exception(errorMessage(response, "Gagal memuat statistik: ${response.code()}"))
                )
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== BORROW REQUEST ====================

    /**
     * Request to borrow a book.
     * Sent from book detail screen after member taps "Pinjam" button.
     * Creates a pending borrowing that staff must confirm.
     *
     * Equivalent to web-staff: borrowingService.createBorrowing() but for mobile member
     */
    suspend fun requestBorrow(bookId: Int, copyCode: String? = null): Result<BorrowRequestResponse> {
        return try {
            val response = apiService.requestBorrow(BorrowRequestBody(bookId = bookId, copyCode = copyCode))
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengajukan peminjaman"))
                }
            } else {
                // Parse error body for validation messages
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    403 -> {
                        try {
                            val errorBody = response.errorBody()?.string()
                            val messageRegex = """"message"\s*:\s*"([^"]+)"""".toRegex()
                            messageRegex.find(errorBody ?: "")?.groupValues?.get(1)
                                ?: "Akses ditolak untuk fitur ini"
                        } catch (e: Exception) {
                            "Akses ditolak untuk fitur ini"
                        }
                    }
                    422 -> {
                        try {
                            val errorBody = response.errorBody()?.string()
                            val messageRegex = """"message"\s*:\s*"([^"]+)"""".toRegex()
                            messageRegex.find(errorBody ?: "")?.groupValues?.get(1)
                                ?: "Validasi gagal, periksa kembali"
                        } catch (e: Exception) {
                            "Permintaan tidak valid"
                        }
                    }
                    else -> "Gagal mengajukan peminjaman: ${response.code()}"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== RETURN REQUEST ====================

    /**
     * Request to return a borrowed book.
     * Changes borrowing status to 'waiting_return'.
     * Staff must confirm the return.
     */
    suspend fun requestReturn(borrowingId: Int): Result<ReturnRequestResponse> {
        return try {
            val response = apiService.requestReturn(borrowingId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengajukan pengembalian"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    422 -> {
                        try {
                            val errorBody = response.errorBody()?.string()
                            val messageRegex = """"message"\s*:\s*"([^"]+)"""".toRegex()
                            messageRegex.find(errorBody ?: "")?.groupValues?.get(1)
                                ?: "Status peminjaman tidak valid untuk pengembalian"
                        } catch (e: Exception) {
                            "Permintaan tidak valid"
                        }
                    }
                    else -> "Gagal mengajukan pengembalian: ${response.code()}"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== EXTENSION REQUEST ====================

    /**
     * Request extension for a borrowing.
     * Creates a pending extension request that staff must approve.
     */
    suspend fun requestExtension(
        borrowingId: Int,
        reason: String
    ): Result<ExtensionResponse> {
        return try {
            val response = apiService.requestExtension(
                borrowingId = borrowingId,
                body = ExtensionRequestBody(reason = reason)
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengajukan perpanjangan"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    422 -> {
                        try {
                            val errorBody = response.errorBody()?.string()
                            val messageRegex = """"message"\s*:\s*"([^"]+)"""".toRegex()
                            messageRegex.find(errorBody ?: "")?.groupValues?.get(1)
                                ?: "Tidak dapat memperpanjang peminjaman ini"
                        } catch (e: Exception) {
                            "Permintaan tidak valid"
                        }
                    }
                    else -> "Gagal mengajukan perpanjangan: ${response.code()}"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Get extension requests for a specific borrowing
     */
    suspend fun getExtensionRequests(borrowingId: Int): Result<List<ExtensionResponse>> {
        return try {
            val response = apiService.getBorrowingExtensions(borrowingId)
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
}
