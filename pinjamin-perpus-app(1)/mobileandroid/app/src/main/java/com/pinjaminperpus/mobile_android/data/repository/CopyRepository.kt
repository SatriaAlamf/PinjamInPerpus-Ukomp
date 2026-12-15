package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.remote.ApiService
import com.pinjaminperpus.mobile_android.data.remote.response.CopyEligibilityRequest
import com.pinjaminperpus.mobile_android.data.remote.response.CopyEligibilityResponse

/**
 * Cek kelayakan eksemplar untuk anggota (read-only, tanpa mutasi).
 */
class CopyRepository(
    private val apiService: ApiService
) {
    suspend fun checkEligibility(code: String): Result<CopyEligibilityResponse> {
        return try {
            val response = apiService.checkCopyEligibility(CopyEligibilityRequest(code = code))
            val body = response.body()

            if (response.isSuccessful && body != null && body.success && body.data != null) {
                Result.success(body.data)
            } else {
                Result.failure(Exception(body?.message ?: "Eksemplar tidak ditemukan"))
            }
        } catch (e: Exception) {
            Result.failure(e)
        }
    }
}
