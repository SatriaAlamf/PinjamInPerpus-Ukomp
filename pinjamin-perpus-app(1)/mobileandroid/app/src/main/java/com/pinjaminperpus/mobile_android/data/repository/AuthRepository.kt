package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiService
import com.pinjaminperpus.mobile_android.data.remote.response.*
import kotlinx.coroutines.flow.Flow

/**
 * Auth Repository - handles auth business logic
 * Equivalent to web-staff authService.ts + auth.ts store combined
 * Mediates between API service and local storage
 */
class AuthRepository(
    private val apiService: ApiService,
    private val authPreferences: AuthPreferences
) {

    // ==================== AUTH STATE ====================

    /**
     * Check if user is authenticated
     * Equivalent to web-staff: authService.isAuthenticated()
     */
    fun isAuthenticated(): Flow<Boolean> = authPreferences.isAuthenticated()

    /**
     * Get auth token flow
     */
    fun getAuthToken(): Flow<String?> = authPreferences.getAuthToken()

    // ==================== MEMBER DATA FLOWS ====================

    fun getMemberId(): Flow<Int?> = authPreferences.getMemberId()
    fun getUserId(): Flow<Int?> = authPreferences.getUserId()
    fun getUserRole(): Flow<String?> = authPreferences.getUserRole()
    fun getMemberName(): Flow<String?> = authPreferences.getMemberName()
    fun getMemberEmail(): Flow<String?> = authPreferences.getMemberEmail()
    fun getMemberCode(): Flow<String?> = authPreferences.getMemberCode()
    fun getMemberPhoto(): Flow<String?> = authPreferences.getMemberPhoto()
    fun getMemberPhone(): Flow<String?> = authPreferences.getMemberPhone()
    fun getMemberAddress(): Flow<String?> = authPreferences.getMemberAddress()
    fun getMemberType(): Flow<String?> = authPreferences.getMemberType()
    fun getMemberStatus(): Flow<String?> = authPreferences.getMemberStatus()
    fun getAccountType(): Flow<String?> = authPreferences.getAccountType()
    fun canUseMemberFeatures(): Flow<Boolean> = authPreferences.canUseMemberFeatures()

    // ==================== LOGIN ====================

    /**
     * Login member
     * Equivalent to web-staff authService.login(credentials)
     * 1. Calls POST /api/member/login
     * 2. Stores token as auth_token
     * 3. Stores member data
     */
    suspend fun login(email: String, password: String): Result<LoginResponse> {
        return try {
            val response = apiService.login(
                mapOf("email" to email, "password" to password)
            )

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    val loginData = body.data

                    // Save token - equivalent to localStorage.setItem('auth_token', token)
                    authPreferences.saveAuthToken(loginData.token)

                    // Save member data - equivalent to localStorage.setItem('user', JSON.stringify(user))
                    val member = loginData.member
                    authPreferences.saveMemberData(
                        id = member.id,
                        memberCode = member.memberId,
                        name = member.name,
                        email = member.email,
                        phone = member.phone,
                        address = member.address,
                        type = member.type,
                        status = member.status,
                        accountType = member.accountType,
                        canUseMemberFeatures = member.canUseMemberFeatures,
                        photo = member.photo,
                        fines = member.fines,
                        userId = member.userId,
                        role = member.role
                    )

                    Result.success(loginData)
                } else {
                    Result.failure(Exception(body?.message ?: "Login gagal"))
                }
            } else {
                // Parse error body for message
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    // ==================== REGISTER ====================

    /**
     * Register new member
     * Equivalent to web-staff - POST /api/member/register
     */
    suspend fun register(
        name: String,
        email: String,
        password: String,
        phone: String? = null,
        address: String? = null,
        type: String? = null
    ): Result<RegisterResponse> {
        return try {
            val request = RegisterRequest(
                name = name,
                email = email,
                password = password,
                phone = phone,
                address = address,
                type = type
            )

            val response = apiService.register(request)

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Registrasi gagal"))
                }
            } else {
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    suspend fun loginWithGoogle(idToken: String): Result<LoginResponse> {
        return try {
            val response = apiService.googleAuth(GoogleAuthRequest(idToken))

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    val loginData = body.data

                    authPreferences.saveAuthToken(loginData.token)

                    val member = loginData.member
                    authPreferences.saveMemberData(
                        id = member.id,
                        memberCode = member.memberId,
                        name = member.name,
                        email = member.email,
                        phone = member.phone,
                        address = member.address,
                        type = member.type,
                        status = member.status,
                        accountType = member.accountType,
                        canUseMemberFeatures = member.canUseMemberFeatures,
                        photo = member.photo,
                        fines = member.fines,
                        userId = member.userId,
                        role = member.role
                    )

                    Result.success(loginData)
                } else {
                    Result.failure(Exception(body?.message ?: "Login Google gagal"))
                }
            } else {
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    // ==================== LOGOUT ====================

    /**
     * Logout member
     * Equivalent to web-staff authService.logout()
     * 1. Calls POST /api/member/logout
     * 2. Removes auth_token and user from storage
     */
    suspend fun logout(): Result<Unit> {
        return try {
            apiService.logout()
            // Always clear local data regardless of API response
            authPreferences.clearAuthData()
            Result.success(Unit)
        } catch (e: Exception) {
            // Still clear local data on network error
            authPreferences.clearAuthData()
            Result.success(Unit)
        }
    }

    // ==================== PROFILE ====================

    /**
     * Fetch member profile from server
     * Equivalent to web-staff authService.getProfile()
     * Also updates local stored data
     */
    suspend fun fetchProfile(): Result<ProfileResponse> {
        return try {
            val response = apiService.getProfile()

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    val profile = body.data

                    // Update stored member data
                    authPreferences.saveMemberData(
                        id = profile.id,
                        memberCode = profile.memberId,
                        name = profile.name,
                        email = profile.email,
                        phone = profile.phone,
                        address = profile.address,
                        type = profile.type,
                        status = profile.status,
                        accountType = profile.accountType,
                        canUseMemberFeatures = profile.canUseMemberFeatures,
                        photo = profile.photo,
                        fines = profile.fines
                    )

                    Result.success(profile)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat profil"))
                }
            } else {
                if (response.code() == 401) {
                    // Token invalid - clear auth data
                    authPreferences.clearAuthData()
                    Result.failure(Exception("Sesi telah berakhir. Silakan login kembali."))
                } else {
                    val errorMessage = parseErrorMessage(response)
                    Result.failure(Exception(errorMessage))
                }
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    /**
     * Update member profile
     * Equivalent to web-staff authService.updateProfile(data)
     */
    suspend fun updateProfile(
        name: String? = null,
        phone: String? = null,
        address: String? = null,
        photo: String? = null
    ): Result<UpdateProfileResponse> {
        return try {
            val request = UpdateProfileRequest(
                name = name,
                phone = phone,
                address = address,
                photo = photo
            )

            val response = apiService.updateProfile(request)

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    val updated = body.data

                    // Update stored member data with new values
                    authPreferences.saveMemberData(
                        id = updated.id,
                        memberCode = updated.memberId,
                        name = updated.name,
                        email = updated.email,
                        phone = updated.phone,
                        address = updated.address,
                        type = null,
                        status = null,
                        accountType = updated.accountType,
                        canUseMemberFeatures = false,
                        photo = updated.photo,
                        fines = 0
                    )

                    Result.success(updated)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memperbarui profil"))
                }
            } else {
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    /**
     * Change member password
     * Equivalent to web-staff authService.changePassword(data)
     */
    suspend fun changePassword(
        currentPassword: String,
        newPassword: String,
        newPasswordConfirmation: String
    ): Result<Unit> {
        return try {
            val request = ChangePasswordRequest(
                currentPassword = currentPassword,
                newPassword = newPassword,
                newPasswordConfirmation = newPasswordConfirmation
            )

            val response = apiService.changePassword(request)

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Unit)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengubah password"))
                }
            } else {
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    suspend fun requestMembership(
        phone: String,
        address: String,
        type: String,
        identityCard: String? = null
    ): Result<MembershipRequestResponse> {
        return try {
            val response = apiService.requestMembership(
                MembershipRequest(
                    phone = phone,
                    address = address,
                    type = type,
                    identityCard = identityCard
                )
            )

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    fetchProfile()
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal mengirim pengajuan member"))
                }
            } else {
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    // ==================== HELPERS ====================

    /**
     * Parse error message from error response body
     */
    private fun <T> parseErrorMessage(response: retrofit2.Response<T>): String {
        return try {
            val errorBody = response.errorBody()?.string()
            if (errorBody != null) {
                val gson = com.google.gson.Gson()
                val errorResponse = gson.fromJson(errorBody, ApiResponse::class.java)
                errorResponse.message
            } else {
                "Terjadi kesalahan (${response.code()})"
            }
        } catch (e: Exception) {
            "Terjadi kesalahan (${response.code()})"
        }
    }
}
