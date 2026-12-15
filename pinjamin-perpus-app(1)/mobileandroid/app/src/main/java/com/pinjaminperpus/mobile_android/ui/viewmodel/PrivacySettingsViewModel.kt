package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.SocialPrivacyResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUpdatePrivacyRequest
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class PrivacyUiState(
    val loading: Boolean = true,
    val saving: Boolean = false,
    val settings: SocialPrivacyResponse? = null,
    val error: String? = null,
    val message: String? = null
)

class PrivacySettingsViewModel(
    private val repository: SocialDataSource
) : ViewModel() {

    private val _state = MutableStateFlow(PrivacyUiState())
    val state: StateFlow<PrivacyUiState> = _state.asStateFlow()

    companion object {
        fun factory(application: Application): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                PrivacySettingsViewModel(
                    SocialRepository(
                        ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                    )
                )
            }
        }
    }

    fun load() {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)

            repository.getPrivacy()
                .onSuccess { _state.value = PrivacyUiState(loading = false, settings = it) }
                .onFailure { _state.value = PrivacyUiState(loading = false, error = it.message) }
        }
    }

    fun update(request: SocialUpdatePrivacyRequest) {
        if (_state.value.saving) return

        viewModelScope.launch {
            _state.value = _state.value.copy(saving = true, error = null)

            repository.updatePrivacy(request)
                .onSuccess {
                    _state.value = _state.value.copy(
                        saving = false,
                        settings = it,
                        message = "Pengaturan privasi disimpan"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(
                        saving = false,
                        error = it.message
                    )
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }
}
