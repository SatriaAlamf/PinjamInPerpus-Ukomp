package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiService
import com.pinjaminperpus.mobile_android.data.remote.response.*
import kotlinx.coroutines.flow.Flow

/**
 * Custom exception for unverified user attempting login
 */
open class AuthException(message: String) : Exception(message)
class EmailVerificationRequiredException(val email: String, message: String) : AuthException(message)

/**
 * Server meminta / menolak Cloudflare Turnstile.
 *
 * captchaCode: captcha_required | captcha_invalid | captcha_unavailable |
 *              captcha_hostname_mismatch | captcha_action_mismatch
 */
class CaptchaException(val captchaCode: String, message: String?) : AuthException(message ?: "Verifikasi keamanan diperlukan.")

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

    // ==================== AUTH PERSISTENCE HELPER ====================

    private suspend fun saveAuthResponse(loginData: LoginResponse) {
        authPreferences.saveAuthToken(loginData.token)

        val user = loginData.user
        val member = loginData.profile ?: loginData.member

        authPreferences.saveMemberData(
            id = member?.id ?: (user?.id ?: 0),
            memberCode = member?.memberId,
            name = user?.name ?: (member?.name ?: ""),
            email = user?.email ?: (member?.email ?: ""),
            phone = user?.phone ?: member?.phone,
            address = member?.address,
            type = member?.type,
            status = user?.status ?: member?.status,
            accountType = member?.accountType ?: user?.role,
            canUseMemberFeatures = member?.canUseMemberFeatures ?: false,
            photo = user?.photo ?: member?.photo,
            fines = member?.fines ?: 0,
            userId = user?.id ?: member?.userId,
            role = user?.role ?: member?.role
        )
    }

    // ==================== LOGIN ====================

    /**
     * Login central user (Email + Password)
     */
    suspend fun login(
        email: String,
        password: String,
        turnstileToken: String? = null
    ): Result<LoginResponse> {
        return try {
            val body = buildMap {
                put("email", email)
                put("password", password)
                if (!turnstileToken.isNullOrBlank()) {
                    put("cf-turnstile-response", turnstileToken)
                }
            }

            val response = apiService.login(body)

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    val loginData = body.data
                    saveAuthResponse(loginData)
                    Result.success(loginData)
                } else {
                    Result.failure(Exception(body?.message ?: "Login gagal"))
                }
            } else {
                if (response.code() == 403) {
                    val errorBodyStr = response.errorBody()?.string()
                    if (errorBodyStr != null) {
                        try {
                            val json = com.google.gson.JsonParser.parseString(errorBodyStr).asJsonObject
                            val isVerified = if (json.has("email_verified")) json.get("email_verified").asBoolean else true
                            if (!isVerified) {
                                val dataObj = if (json.has("data") && json.get("data").isJsonObject) json.getAsJsonObject("data") else null
                                val targetEmail = dataObj?.get("email")?.asString ?: email
                                val msg = if (json.has("message")) json.get("message").asString else "Email belum diverifikasi"
                                return Result.failure(EmailVerificationRequiredException(targetEmail, msg))
                            }
                        } catch (e: Exception) {
                            if (e is EmailVerificationRequiredException) throw e
                        }
                    }
                }

                val errorMessage = parseErrorMessage(response)
                captchaFailureOrNull(response)?.let { return Result.failure(it) }
                Result.failure(Exception(errorMessage))
            }
        } catch (e: EmailVerificationRequiredException) {
            Result.failure(e)
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    // ==================== REGISTER (CENTRAL) ====================

    /**
     * Register new central user
     */
    suspend fun registerUser(
        name: String,
        email: String,
        password: String,
        passwordConfirmation: String,
        turnstileToken: String? = null
    ): Result<String> {
        return try {
            val request = RegisterUserRequest(
                name = name,
                email = email,
                password = password,
                passwordConfirmation = passwordConfirmation,
                turnstileToken = turnstileToken?.takeIf { it.isNotBlank() }
            )

            val response = apiService.registerUser(request)

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(email)
                } else {
                    Result.failure(Exception(body?.message ?: "Pendaftaran akun gagal"))
                }
            } else {
                captchaFailureOrNull(response)?.let { return Result.failure(it) }
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    // ==================== EMAIL VERIFICATION ====================

    /**
     * Verify email via 6-digit OTP
     */
    suspend fun verifyEmail(email: String, otp: String): Result<LoginResponse> {
        return try {
            val response = apiService.verifyEmail(VerifyEmailRequest(email, otp))

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    val loginData = body.data
                    saveAuthResponse(loginData)
                    Result.success(loginData)
                } else {
                    Result.failure(Exception(body?.message ?: "Verifikasi email gagal"))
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
     * Resend email verification OTP
     */
    suspend fun resendVerificationOtp(email: String): Result<Unit> {
        return try {
            val response = apiService.resendVerificationOtp(ResendOtpRequest(email))

            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    // ==================== PASSWORD RECOVERY ====================

    /**
     * Request OTP for password reset
     */
    suspend fun forgotPassword(email: String): Result<String> {
        return try {
            val response = apiService.forgotPassword(ForgotPasswordRequest(email))

            if (response.isSuccessful) {
                Result.success(email)
            } else {
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    /**
     * Verify password reset OTP to receive reset_token
     */
    suspend fun verifyResetOtp(email: String, otp: String): Result<String> {
        return try {
            val response = apiService.verifyResetOtp(VerifyResetOtpRequest(email, otp))

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data.resetToken)
                } else {
                    Result.failure(Exception(body?.message ?: "Verifikasi OTP reset gagal"))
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
     * Submit new password with reset token
     */
    suspend fun resetPassword(
        email: String,
        resetToken: String,
        password: String,
        passwordConfirmation: String
    ): Result<Unit> {
        return try {
            val request = ResetPasswordRequest(
                email = email,
                resetToken = resetToken,
                password = password,
                passwordConfirmation = passwordConfirmation
            )

            val response = apiService.resetPassword(request)

            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                val errorMessage = parseErrorMessage(response)
                Result.failure(Exception(errorMessage))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    // ==================== LEGACY REGISTER (MEMBERSHIP) ====================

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

    // ==================== GOOGLE AUTH ====================

    suspend fun loginWithGoogle(idToken: String): Result<LoginResponse> {
        return try {
            val response = apiService.googleAuth(GoogleAuthRequest(idToken))

            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    val loginData = body.data
                    saveAuthResponse(loginData)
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
        membershipTypeId: Int,
        fullName: String,
        phone: String,
        address: String,
        nik: String?,
        identityType: String,
        identityNumber: String? = null,
        nisn: String? = null,
        institutionName: String? = null,
        dateOfBirth: String? = null,
        gender: String? = null,
        provinceCode: String? = null,
        provinceName: String? = null,
        cityCode: String? = null,
        cityName: String? = null,
        districtCode: String? = null,
        districtName: String? = null,
        villageCode: String? = null,
        villageName: String? = null,
        postalCode: String? = null
    ): Result<MembershipRequestResponse> {
        return try {
            val response = apiService.requestMembership(
                MembershipRequest(
                    membershipTypeId = membershipTypeId,
                    fullName = fullName,
                    phone = phone,
                    address = address,
                    nik = nik,
                    identityType = identityType,
                    identityNumber = identityNumber,
                    nisn = nisn,
                    institutionName = institutionName,
                    dateOfBirth = dateOfBirth,
                    gender = gender,
                    provinceCode = provinceCode,
                    provinceName = provinceName,
                    cityCode = cityCode,
                    cityName = cityName,
                    districtCode = districtCode,
                    districtName = districtName,
                    villageCode = villageCode,
                    villageName = villageName,
                    postalCode = postalCode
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

    suspend fun getMembershipTypes(): Result<List<MembershipTypeItem>> {
        return try {
            val response = apiService.getMembershipTypes()
            val body = response.body()
            if (response.isSuccessful && body?.success == true && body.data != null) {
                Result.success(body.data)
            } else {
                Result.failure(Exception(body?.message ?: "Gagal memuat tipe keanggotaan"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server. Periksa koneksi internet Anda."))
        }
    }

    /**
     * Status pengajuan keanggotaan terakhir milik akun yang login.
     * `null` berarti belum pernah mengajukan.
     */
    suspend fun getMembershipApplicationStatus(): Result<MembershipApplicationStatus?> {
        return try {
            val response = apiService.getMembershipStatus()
            val body = response.body()
            if (response.isSuccessful && body?.success == true) {
                Result.success(body.data)
            } else {
                Result.failure(Exception(body?.message ?: "Gagal memuat status keanggotaan"))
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

    /**
     * Ambil field `code` dari body error (captcha_required, dsb).
     * Respons error Turnstile memakai bentuk { success:false, code, message }.
     */
    private fun <T> parseErrorCode(response: retrofit2.Response<T>): String? {
        return try {
            val errorBody = response.errorBody()?.string() ?: return null
            val json = com.google.gson.JsonParser.parseString(errorBody).asJsonObject
            json.get("code")?.takeIf { !it.isJsonNull }?.asString
        } catch (e: Exception) {
            null
        }
    }

    /**
     * Bila server meminta/menolak CAPTCHA, kembalikan CaptchaException.
     * null berarti error ini bukan soal CAPTCHA.
     */
    private fun <T> captchaFailureOrNull(response: retrofit2.Response<T>): CaptchaException? {
        val code = parseErrorCode(response) ?: return null
        if (!code.startsWith("captcha_")) return null
        return CaptchaException(code, parseErrorMessage(response))
    }
}
