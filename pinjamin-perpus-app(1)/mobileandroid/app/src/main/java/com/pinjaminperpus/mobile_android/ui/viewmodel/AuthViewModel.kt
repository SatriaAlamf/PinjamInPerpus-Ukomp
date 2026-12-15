package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.MembershipTypeItem
import com.pinjaminperpus.mobile_android.data.remote.response.ProfileResponse
import com.pinjaminperpus.mobile_android.data.repository.AuthRepository
import com.pinjaminperpus.mobile_android.data.repository.CaptchaException
import com.pinjaminperpus.mobile_android.data.repository.EmailVerificationRequiredException
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch
import kotlinx.coroutines.withTimeoutOrNull

/**
 * Gerbang sesi saat aplikasi dibuka.
 *
 * CHECKING        : token lokal sedang diverifikasi ke server (belum boleh masuk aplikasi)
 * AUTHENTICATED   : sesi sah → Beranda
 * UNAUTHENTICATED : tidak ada sesi sah → Login
 */
enum class AuthGate { CHECKING, AUTHENTICATED, UNAUTHENTICATED }

/**
 * Auth ViewModel - manages auth state for the entire app
 * Equivalent to web-staff useAuthStore (Pinia store)
 *
 * State variables match web-staff naming conventions:
 * - isAuthenticated (same as web-staff)
 * - member (equivalent to web-staff 'staff')
 * - loading (same as web-staff)
 * - error (same as web-staff)
 */
class AuthViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val authRepository = AuthRepository(apiService, authPreferences)

    // ==================== AUTH STATE ====================

    /**
     * isAuthenticated - reactive auth state
     * Equivalent to web-staff: authStore.isAuthenticated
     */
    val isAuthenticated: StateFlow<Boolean> = authRepository.isAuthenticated()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), false)

    /**
     * authGate - status gerbang sesi untuk menentukan layar pertama aplikasi.
     *
     * `isAuthenticated` saja tidak cukup: nilainya baru terbaca asinkron dari
     * DataStore, sehingga kalau dipakai langsung sebagai penentu start
     * destination, aplikasi bisa membuka Beranda tanpa sesi yang sah.
     */
    private val _authGate = MutableStateFlow(AuthGate.CHECKING)
    val authGate: StateFlow<AuthGate> = _authGate.asStateFlow()

    // ==================== MEMBER DATA ====================

    /**
     * Member data flows - reactive member info
     * Equivalent to web-staff: authStore.staff?.name, authStore.staff?.email, etc.
     */
    val memberName: StateFlow<String?> = authRepository.getMemberName()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val memberEmail: StateFlow<String?> = authRepository.getMemberEmail()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val memberCode: StateFlow<String?> = authRepository.getMemberCode()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val memberPhoto: StateFlow<String?> = authRepository.getMemberPhoto()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val memberPhone: StateFlow<String?> = authRepository.getMemberPhone()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val memberAddress: StateFlow<String?> = authRepository.getMemberAddress()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val memberType: StateFlow<String?> = authRepository.getMemberType()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val memberStatus: StateFlow<String?> = authRepository.getMemberStatus()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val accountType: StateFlow<String?> = authRepository.getAccountType()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), null)

    val canUseMemberFeatures: StateFlow<Boolean> = authRepository.canUseMemberFeatures()
        .stateIn(viewModelScope, SharingStarted.WhileSubscribed(5000), false)

    // ==================== UI STATE ====================

    /**
     * loading - tracks async operation progress
     * Equivalent to web-staff: authStore.loading
     */
    private val _loading = MutableStateFlow(false)
    val loading: StateFlow<Boolean> = _loading.asStateFlow()

    /**
     * error - holds error message
     * Equivalent to web-staff: authStore.error
     */
    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _membershipTypes = MutableStateFlow<List<MembershipTypeItem>>(emptyList())
    val membershipTypes: StateFlow<List<MembershipTypeItem>> = _membershipTypes.asStateFlow()

    /**
     * Success message for operations
     */
    private val _successMessage = MutableStateFlow<String?>(null)
    val successMessage: StateFlow<String?> = _successMessage.asStateFlow()

    /**
     * Profile data with statistics
     */
    private val _profile = MutableStateFlow<ProfileResponse?>(null)
    val profile: StateFlow<ProfileResponse?> = _profile.asStateFlow()

    /**
     * Registration success flag
     */
    private val _registerSuccess = MutableStateFlow(false)
    val registerSuccess: StateFlow<Boolean> = _registerSuccess.asStateFlow()

    /**
     * State for unverified email waiting for OTP
     */
    private val _verificationRequiredEmail = MutableStateFlow<String?>(null)
    val verificationRequiredEmail: StateFlow<String?> = _verificationRequiredEmail.asStateFlow()

    /**
     * Email verification success event
     */
    private val _verifyEmailSuccess = MutableStateFlow(false)
    val verifyEmailSuccess: StateFlow<Boolean> = _verifyEmailSuccess.asStateFlow()

    /**
     * Password reset recovery states
     */
    private val _resetOtpRequiredEmail = MutableStateFlow<String?>(null)
    val resetOtpRequiredEmail: StateFlow<String?> = _resetOtpRequiredEmail.asStateFlow()

    private val _resetToken = MutableStateFlow<String?>(null)
    val resetToken: StateFlow<String?> = _resetToken.asStateFlow()

    private val _resetPasswordSuccess = MutableStateFlow(false)
    val resetPasswordSuccess: StateFlow<Boolean> = _resetPasswordSuccess.asStateFlow()

    // ==================== CLOUDFLARE TURNSTILE ====================
    //
    // Widget hanya ditampilkan bila server memintanya (respons captcha_required)
    // atau bila backend mengaktifkan enforcement lewat /api/config/public.
    // Pengguna normal dengan enforcement off tidak pernah melihat WebView.

    private val _captchaVisible = MutableStateFlow(false)
    val captchaVisible: StateFlow<Boolean> = _captchaVisible.asStateFlow()

    private val _captchaAction = MutableStateFlow("register")
    val captchaAction: StateFlow<String> = _captchaAction.asStateFlow()

    private val _captchaError = MutableStateFlow<String?>(null)
    val captchaError: StateFlow<String?> = _captchaError.asStateFlow()

    private var captchaToken: String? = null
    private var captchaRetried = false
    private var pendingRequest: (() -> Unit)? = null

    /** Dipanggil oleh TurnstileWebView saat widget memberi token. */
    fun onCaptchaToken(token: String) {
        captchaToken = token
        captchaRetried = false
        _captchaVisible.value = false
        _captchaError.value = null

        val retry = pendingRequest
        pendingRequest = null
        retry?.invoke()
    }

    /** Dipanggil oleh TurnstileWebView saat widget gagal. */
    fun onCaptchaFailure(code: String) {
        captchaToken = null
        _captchaError.value = when (code) {
            "network_error", "turnstile_script_failed",
            "render_failed", "widget_error" ->
                "Verifikasi keamanan tidak dapat dimuat. Periksa koneksi internet Anda."

            "expired", "timeout" ->
                "Verifikasi kedaluwarsa. Silakan ulangi."

            else -> "Verifikasi keamanan gagal. Silakan coba lagi."
        }
    }

    /** Pengguna menekan "Coba lagi" pada state error. */
    fun retryCaptcha() {
        captchaToken = null
        captchaRetried = false
        _captchaError.value = null
        _captchaVisible.value = true
    }

    /**
     * Terapkan hasil CaptchaException dari repository.
     *
     * @param retry aksi yang dijalankan ulang setelah token baru diperoleh
     * @return true bila sudah ditangani (jangan tampilkan error biasa)
     */
    private fun handleCaptchaException(e: CaptchaException, action: String, retry: () -> Unit): Boolean {
        when {
            // Token belum ada: ini alur normal, tampilkan widget.
            e.captchaCode == "captcha_required" -> {
                captchaToken = null
                _captchaAction.value = action
                _captchaVisible.value = true
                _captchaError.value = null
                pendingRequest = retry
                return true
            }

            // Backend menolak token: coba sekali dengan token baru.
            e.captchaCode == "captcha_invalid" && !captchaRetried -> {
                captchaRetried = true
                captchaToken = null
                _captchaAction.value = action
                _captchaVisible.value = true
                _captchaError.value = "Verifikasi kedaluwarsa. Silakan ulangi."
                pendingRequest = retry
                return true
            }

            e.captchaCode == "captcha_unavailable" -> {
                captchaToken = null
                _captchaVisible.value = false
                _error.value = "Layanan verifikasi keamanan sedang sibuk. Silakan coba beberapa saat lagi."
                return true
            }

            e.captchaCode == "captcha_hostname_mismatch" ||
            e.captchaCode == "captcha_action_mismatch" -> {
                captchaToken = null
                _captchaVisible.value = false
                _error.value = "Verifikasi keamanan tidak valid. Silakan hubungi petugas."
                return true
            }
        }
        // captcha_invalid pada percobaan kedua: jatuh ke error biasa.
        captchaToken = null
        captchaRetried = false
        return false
    }

    // ==================== AUTH ACTIONS ====================

    /**
     * Login
     * Equivalent to web-staff: authStore.login(email, password)
     */
    fun login(email: String, password: String) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            val result = authRepository.login(email, password, captchaToken)

            result.onSuccess {
                captchaToken = null
                captchaRetried = false
                _captchaVisible.value = false
                _successMessage.value = "Login berhasil"
                _verificationRequiredEmail.value = null
                _authGate.value = AuthGate.AUTHENTICATED
                // Fetch full profile after login
                fetchProfile()
            }.onFailure { exception ->
                if (exception is CaptchaException &&
                    handleCaptchaException(exception, "login") { login(email, password) }
                ) {
                    // sudah ditangani (widget ditampilkan / pesan diset)
                } else {
                    if (exception is EmailVerificationRequiredException) {
                        _verificationRequiredEmail.value = exception.email
                    }
                    _error.value = exception.message
                }
            }

            _loading.value = false
        }
    }

    /**
     * Register central user (Name, Email, Password, Password Confirmation)
     */
    fun registerUser(
        name: String,
        email: String,
        password: String,
        passwordConfirmation: String
    ) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null
            _registerSuccess.value = false

            val result = authRepository.registerUser(
                name = name,
                email = email,
                password = password,
                passwordConfirmation = passwordConfirmation,
                turnstileToken = captchaToken
            )

            result.onSuccess { targetEmail ->
                captchaToken = null
                captchaRetried = false
                _captchaVisible.value = false
                _successMessage.value = "Kode verifikasi telah dikirim ke email Anda"
                _verificationRequiredEmail.value = targetEmail
                _registerSuccess.value = true
            }.onFailure { exception ->
                if (exception is CaptchaException &&
                    handleCaptchaException(exception, "register") {
                        registerUser(name, email, password, passwordConfirmation)
                    }
                ) {
                    // sudah ditangani (widget ditampilkan / pesan diset)
                } else {
                    _error.value = exception.message
                }
            }

            _loading.value = false
        }
    }

    /**
     * Verify email with 6-digit OTP
     */
    fun verifyEmail(email: String, otp: String) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null
            _verifyEmailSuccess.value = false

            val result = authRepository.verifyEmail(email, otp)

            result.onSuccess {
                _successMessage.value = "Verifikasi email berhasil!"
                _verificationRequiredEmail.value = null
                _verifyEmailSuccess.value = true
                _authGate.value = AuthGate.AUTHENTICATED
                fetchProfile()
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Resend OTP verification
     */
    fun resendVerificationOtp(email: String) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            val result = authRepository.resendVerificationOtp(email)

            result.onSuccess {
                _successMessage.value = "Kode verifikasi baru telah dikirim ke email Anda"
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Request Password Reset OTP
     */
    fun forgotPassword(email: String) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null
            _resetOtpRequiredEmail.value = null

            val result = authRepository.forgotPassword(email)

            result.onSuccess { targetEmail ->
                _successMessage.value = "Kode OTP untuk reset password telah dikirim"
                _resetOtpRequiredEmail.value = targetEmail
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Verify Password Reset OTP
     */
    fun verifyResetOtp(email: String, otp: String) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null
            _resetToken.value = null

            val result = authRepository.verifyResetOtp(email, otp)

            result.onSuccess { token ->
                _successMessage.value = "OTP berhasil diverifikasi"
                _resetToken.value = token
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Reset Password with token
     */
    fun resetPassword(
        email: String,
        resetToken: String,
        password: String,
        passwordConfirmation: String
    ) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null
            _resetPasswordSuccess.value = false

            val result = authRepository.resetPassword(
                email = email,
                resetToken = resetToken,
                password = password,
                passwordConfirmation = passwordConfirmation
            )

            result.onSuccess {
                _successMessage.value = "Kata sandi berhasil diperbarui. Silakan login kembali."
                _resetPasswordSuccess.value = true
                _resetOtpRequiredEmail.value = null
                _resetToken.value = null
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Register (legacy member profile)
     * Equivalent to web-staff - registration flow
     */
    fun register(
        name: String,
        email: String,
        password: String,
        phone: String? = null,
        address: String? = null,
        type: String? = null
    ) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null
            _registerSuccess.value = false

            val result = authRepository.register(
                name = name,
                email = email,
                password = password,
                phone = phone,
                address = address,
                type = type
            )

            result.onSuccess {
                _successMessage.value = "Registrasi berhasil! Akun Anda sedang menunggu persetujuan admin."
                _registerSuccess.value = true
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    fun loginWithGoogle(idToken: String) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            val result = authRepository.loginWithGoogle(idToken)

            result.onSuccess {
                _successMessage.value = "Login Google berhasil"
                _authGate.value = AuthGate.AUTHENTICATED
                fetchProfile()
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Logout
     * Equivalent to web-staff: authStore.logout()
     */
    fun logout() {
        viewModelScope.launch {
            _loading.value = true
            authRepository.logout()
            _profile.value = null
            _authGate.value = AuthGate.UNAUTHENTICATED
            com.pinjaminperpus.mobile_android.ui.viewmodel.SocialSessionStore.clear()
            _loading.value = false
        }
    }

    /**
     * Fetch profile
     * Equivalent to web-staff: authStore.fetchProfile()
     */
    fun fetchProfile() {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            val result = authRepository.fetchProfile()

            result.onSuccess { profileData ->
                _profile.value = profileData
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Update profile
     * Equivalent to web-staff: authStore.updateProfile(data)
     */
    fun updateProfile(
        name: String? = null,
        phone: String? = null,
        address: String? = null,
        photo: String? = null
    ) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            val result = authRepository.updateProfile(
                name = name,
                phone = phone,
                address = address,
                photo = photo
            )

            result.onSuccess {
                _successMessage.value = "Profil berhasil diperbarui"
                // Refresh profile data
                fetchProfile()
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Change password
     * Equivalent to web-staff: authStore.changePassword(data)
     */
    fun changePassword(
        currentPassword: String,
        newPassword: String,
        confirmPassword: String
    ) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            if (newPassword != confirmPassword) {
                _error.value = "Password baru dan konfirmasi tidak cocok"
                _loading.value = false
                return@launch
            }

            if (newPassword.length < 6) {
                _error.value = "Password baru minimal 6 karakter"
                _loading.value = false
                return@launch
            }

            val result = authRepository.changePassword(
                currentPassword = currentPassword,
                newPassword = newPassword,
                newPasswordConfirmation = confirmPassword
            )

            result.onSuccess {
                _successMessage.value = "Password berhasil diubah"
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    fun loadMembershipTypes() {
        viewModelScope.launch {
            authRepository.getMembershipTypes().onSuccess { _membershipTypes.value = it }
        }
    }

    fun requestMembership(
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
        postalCode: String? = null,
        onMessage: (String) -> Unit
    ) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            val result = authRepository.requestMembership(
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

            result.onSuccess {
                _successMessage.value = "Pengajuan member berhasil dikirim"
                onMessage("Pengajuan member berhasil dikirim. Menunggu verifikasi staf.")
                fetchProfile()
            }.onFailure { exception ->
                _error.value = exception.message
                onMessage(exception.message ?: "Gagal mengirim pengajuan member")
            }

            _loading.value = false
        }
    }

    // ==================== UTILITY ====================

    /**
     * Clear error
     * Equivalent to web-staff: authStore.clearError()
     */
    fun clearError() {
        _error.value = null
    }

    fun setError(message: String) {
        _error.value = message
    }

    /**
     * Clear success message
     */
    fun clearSuccessMessage() {
        _successMessage.value = null
    }

    /**
     * Clear register success flag
     */
    fun clearRegisterSuccess() {
        _registerSuccess.value = false
    }

    fun clearVerificationRequired() {
        _verificationRequiredEmail.value = null
    }

    fun clearVerifyEmailSuccess() {
        _verifyEmailSuccess.value = false
    }

    fun clearResetState() {
        _resetOtpRequiredEmail.value = null
        _resetToken.value = null
        _resetPasswordSuccess.value = false
    }

    fun clearResetPasswordSuccess() {
        _resetPasswordSuccess.value = false
    }

    /**
     * Initialize auth state on app start
     * Equivalent to web-staff: authStore.initAuth()
     * Checks stored token and fetches profile to verify validity
     */
    fun initAuth() = checkSession()

    /**
     * Verifikasi sesi tersimpan sebelum aplikasi dibuka.
     *
     * Alur:
     * 1. Tidak ada token → UNAUTHENTICATED (layar Login).
     * 2. Ada token → panggil GET profile untuk memastikan token masih sah.
     * 3. Token ditolak server (401) → token lokal dihapus → UNAUTHENTICATED.
     * 4. Gagal karena jaringan (token masih ada) → sesi dipertahankan agar
     *    pengguna tidak dipaksa login ulang saat offline.
     */
    fun checkSession() {
        viewModelScope.launch {
            _authGate.value = AuthGate.CHECKING

            try {
                val token = authRepository.getAuthToken().first()
                if (token.isNullOrBlank()) {
                    _authGate.value = AuthGate.UNAUTHENTICATED
                    return@launch
                }

                val result = withTimeoutOrNull(10_000L) { authRepository.fetchProfile() }
                val profileData = result?.getOrNull()

                if (profileData != null) {
                    _profile.value = profileData
                    _authGate.value = AuthGate.AUTHENTICATED
                    return@launch
                }

                // Gagal verifikasi: bedakan token dicabut server vs masalah jaringan.
                val remainingToken = authRepository.getAuthToken().first()
                if (remainingToken.isNullOrBlank()) {
                    _profile.value = null
                    _authGate.value = AuthGate.UNAUTHENTICATED
                } else {
                    _authGate.value = AuthGate.AUTHENTICATED
                }
            } catch (e: Exception) {
                // Penyimpanan tidak terbaca / error tak terduga: jangan pernah
                // membiarkan aplikasi menggantung di layar "Memeriksa sesi…".
                _authGate.value = AuthGate.UNAUTHENTICATED
            }
        }
    }

    init {
        // Wajib: verifikasi token tersimpan sebelum aplikasi boleh masuk Beranda.
        checkSession()
    }
}
