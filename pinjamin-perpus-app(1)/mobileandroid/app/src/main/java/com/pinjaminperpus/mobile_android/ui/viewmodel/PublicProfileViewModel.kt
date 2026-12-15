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

data class PublicProfileUiState(
    val loading: Boolean = true,
    val profile: SocialProfileResponse? = null,
    val error: String? = null,
    val actionBusy: Boolean = false,
    val message: String? = null,
    val blocked: Boolean = false
)

/**
 * Profil pengguna lain (A-SR-02) + aksi follow/block/mute.
 */
class PublicProfileViewModel(
    private val repository: SocialDataSource,
    private val username: String
) : ViewModel() {

    private val _state = MutableStateFlow(PublicProfileUiState())
    val state: StateFlow<PublicProfileUiState> = _state.asStateFlow()

    companion object {
        fun factory(username: String, application: Application): ViewModelProvider.Factory =
            viewModelFactory {
                initializer {
                    PublicProfileViewModel(
                        SocialRepository(
                            ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                        ),
                        username
                    )
                }
            }
    }

    fun load() {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)

            repository.getProfile(username)
                .onSuccess { profile ->
                    _state.value = _state.value.copy(
                        loading = false,
                        profile = profile,
                        error = null
                    )
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(loading = false, error = error.message)
                }
        }
    }

    fun toggleFollow() {
        val profile = _state.value.profile ?: return
        val relationship = profile.relationship
        if (_state.value.actionBusy) return

        viewModelScope.launch {
            _state.value = _state.value.copy(actionBusy = true)

            val result = if (relationship?.following == true) {
                repository.unfollow(username)
            } else {
                repository.follow(username)
            }

            result
                .onSuccess {
                    _state.value = _state.value.copy(
                        actionBusy = false,
                        message = if (relationship?.following == true) {
                            "Berhenti mengikuti"
                        } else if (it.status == "requested") {
                            "Permintaan mengikuti dikirim"
                        } else {
                            "Mengikuti pengguna"
                        }
                    )
                    load()
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(
                        actionBusy = false,
                        message = error.message
                    )
                }
        }
    }

    fun block() {
        if (_state.value.actionBusy) return

        viewModelScope.launch {
            _state.value = _state.value.copy(actionBusy = true)

            repository.block(username = username)
                .onSuccess {
                    _state.value = _state.value.copy(actionBusy = false, blocked = true)
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(actionBusy = false, message = error.message)
                }
        }
    }

    fun toggleMute() {
        val profile = _state.value.profile ?: return
        if (_state.value.actionBusy) return
        val isMuted = profile.relationship?.muted == true

        viewModelScope.launch {
            _state.value = _state.value.copy(actionBusy = true)

            val result = if (isMuted) {
                repository.unmute(profile.userId)
            } else {
                repository.mute(username = username)
            }

            result
                .onSuccess {
                    _state.value = _state.value.copy(
                        actionBusy = false,
                        message = if (isMuted) "Mute dibatalkan" else "Pengguna di-mute"
                    )
                    load()
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(actionBusy = false, message = error.message)
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null)
    }
}
