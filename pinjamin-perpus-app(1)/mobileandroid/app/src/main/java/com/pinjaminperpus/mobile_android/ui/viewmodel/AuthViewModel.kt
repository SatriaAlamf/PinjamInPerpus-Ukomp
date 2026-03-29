package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.ProfileResponse
import com.pinjaminperpus.mobile_android.data.repository.AuthRepository
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch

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

    // ==================== AUTH ACTIONS ====================

    /**
     * Login
     * Equivalent to web-staff: authStore.login(email, password)
     */
    fun login(email: String, password: String) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            val result = authRepository.login(email, password)

            result.onSuccess {
                _successMessage.value = "Login berhasil"
                // Fetch full profile after login
                fetchProfile()
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _loading.value = false
        }
    }

    /**
     * Register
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

    fun requestMembership(
        phone: String,
        address: String,
        type: String,
        identityCard: String? = null
    ) {
        viewModelScope.launch {
            _loading.value = true
            _error.value = null

            val result = authRepository.requestMembership(
                phone = phone,
                address = address,
                type = type,
                identityCard = identityCard
            )

            result.onSuccess {
                _successMessage.value = "Pengajuan member berhasil dikirim"
                fetchProfile()
            }.onFailure { exception ->
                _error.value = exception.message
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

    /**
     * Initialize auth state on app start
     * Equivalent to web-staff: authStore.initAuth()
     * Checks stored token and fetches profile to verify validity
     */
    fun initAuth() {
        viewModelScope.launch {
            val token = authRepository.getAuthToken().first()
            if (!token.isNullOrEmpty()) {
                // Token exists, verify by fetching profile
                val result = authRepository.fetchProfile()
                result.onSuccess { profileData ->
                    _profile.value = profileData
                }.onFailure {
                    // Token invalid, clear auth data
                    authRepository.logout()
                }
            }
        }
    }
}
