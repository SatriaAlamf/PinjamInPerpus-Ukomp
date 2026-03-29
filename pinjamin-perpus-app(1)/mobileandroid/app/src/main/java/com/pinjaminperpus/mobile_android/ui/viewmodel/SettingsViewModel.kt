package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationPreferenceRequest
import com.pinjaminperpus.mobile_android.data.repository.NotificationRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class SettingsUiState(
    val pushEnabled: Boolean = true,
    val emailEnabled: Boolean = true,
    val inAppEnabled: Boolean = true,
    val isLoading: Boolean = false,
    val isSaving: Boolean = false,
    val error: String? = null,
    val success: String? = null
)

class SettingsViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val repository = NotificationRepository(apiService)

    private val _uiState = MutableStateFlow(SettingsUiState(isLoading = true))
    val uiState: StateFlow<SettingsUiState> = _uiState.asStateFlow()

    init {
        loadPreferences()
    }

    fun loadPreferences() {
        viewModelScope.launch {
            _uiState.value = _uiState.value.copy(isLoading = true, error = null)

            val result = repository.getNotificationPreferences()
            result.onSuccess { pref ->
                _uiState.value = _uiState.value.copy(
                    pushEnabled = pref.pushEnabled,
                    emailEnabled = pref.emailEnabled,
                    inAppEnabled = pref.inAppEnabled,
                    isLoading = false
                )
            }.onFailure { e ->
                _uiState.value = _uiState.value.copy(
                    isLoading = false,
                    error = e.message ?: "Gagal memuat preferensi"
                )
            }
        }
    }

    fun setPushEnabled(enabled: Boolean) {
        _uiState.value = _uiState.value.copy(pushEnabled = enabled)
        savePreferences()
    }

    fun setEmailEnabled(enabled: Boolean) {
        _uiState.value = _uiState.value.copy(emailEnabled = enabled)
        savePreferences()
    }

    fun setInAppEnabled(enabled: Boolean) {
        _uiState.value = _uiState.value.copy(inAppEnabled = enabled)
        savePreferences()
    }

    private fun savePreferences() {
        viewModelScope.launch {
            val current = _uiState.value
            _uiState.value = current.copy(isSaving = true, error = null)

            val request = NotificationPreferenceRequest(
                emailEnabled = current.emailEnabled,
                pushEnabled = current.pushEnabled,
                inAppEnabled = current.inAppEnabled
            )

            val result = repository.updateNotificationPreferences(request)
            result.onSuccess {
                _uiState.value = _uiState.value.copy(
                    isSaving = false,
                    success = "Pengaturan notifikasi tersimpan"
                )
            }.onFailure { e ->
                _uiState.value = _uiState.value.copy(
                    isSaving = false,
                    error = e.message ?: "Gagal menyimpan preferensi"
                )
            }
        }
    }

    fun clearMessages() {
        _uiState.value = _uiState.value.copy(error = null, success = null)
    }
}
