package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.SocialProfileResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class SocialProfileUiState(
    val loading: Boolean = true,
    val refreshing: Boolean = false,
    val saving: Boolean = false,
    val profile: SocialProfileResponse? = null,
    val error: String? = null,
    val message: String? = null,
    val usernameError: String? = null,
    val avatarUploading: Boolean = false
)

/**
 * Profil sosial milik sendiri (A-SR-01) + edit (A-SR-03).
 */
class SocialProfileViewModel(
    private val repository: SocialDataSource
) : ViewModel() {

    private val _state = MutableStateFlow(SocialProfileUiState())
    val state: StateFlow<SocialProfileUiState> = _state.asStateFlow()

    companion object {
        fun factory(application: Application): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                SocialProfileViewModel(
                    SocialRepository(
                        ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                    )
                )
            }
        }
    }

    fun load(refresh: Boolean = false) {
        viewModelScope.launch {
            _state.value = _state.value.copy(
                loading = !refresh && _state.value.profile == null,
                refreshing = refresh,
                error = null
            )

            repository.getMyProfile()
                .onSuccess { profile ->
                    _state.value = _state.value.copy(
                        loading = false,
                        refreshing = false,
                        profile = profile,
                        error = null
                    )
                    SocialSessionStore.update(profile)
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(
                        loading = false,
                        refreshing = false,
                        error = error.message
                    )
                }
        }
    }

    fun updateProfile(displayName: String, bio: String?) {
        viewModelScope.launch {
            _state.value = _state.value.copy(saving = true, error = null, message = null)

            repository.updateProfile(displayName.trim(), bio?.trim()?.ifBlank { null })
                .onSuccess { profile ->
                    _state.value = _state.value.copy(
                        saving = false,
                        profile = profile,
                        message = "Profil berhasil disimpan"
                    )
                    SocialSessionStore.update(profile)
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(saving = false, error = error.message)
                }
        }
    }

    fun changeUsername(username: String) {
        viewModelScope.launch {
            _state.value = _state.value.copy(saving = true, usernameError = null)

            repository.changeUsername(username.trim())
                .onSuccess {
                    _state.value = _state.value.copy(
                        saving = false,
                        message = "Username berhasil diubah"
                    )
                    load(refresh = true)
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(
                        saving = false,
                        usernameError = error.message
                    )
                }
        }
    }

    fun uploadAvatar(dataUrl: String) {
        viewModelScope.launch {
            _state.value = _state.value.copy(avatarUploading = true, error = null)

            repository.uploadAvatar(dataUrl)
                .onSuccess {
                    _state.value = _state.value.copy(
                        avatarUploading = false,
                        message = "Foto profil diperbarui"
                    )
                    load(refresh = true)
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(
                        avatarUploading = false,
                        error = error.message
                    )
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }
}
