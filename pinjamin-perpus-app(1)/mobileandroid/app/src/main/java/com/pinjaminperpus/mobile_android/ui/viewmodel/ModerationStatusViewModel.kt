package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.AppealItemResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RestrictionItemResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class ModerationStatusUiState(
    val loading: Boolean = true,
    val restrictions: List<RestrictionItemResponse> = emptyList(),
    val appeals: List<AppealItemResponse> = emptyList(),
    val submitting: Boolean = false,
    val error: String? = null,
    val message: String? = null
) {
    val activeRestrictions: List<RestrictionItemResponse>
        get() = restrictions.filter { it.isActive }

    val appealable: List<RestrictionItemResponse>
        get() = activeRestrictions.filter { it.appealable && it.moderationActionId != null }
}

/**
 * Status restriksi & banding pengguna (S-03..S-05).
 */
class ModerationStatusViewModel(
    private val repository: SocialDataSource
) : ViewModel() {

    private val _state = MutableStateFlow(ModerationStatusUiState())
    val state: StateFlow<ModerationStatusUiState> = _state.asStateFlow()

    companion object {
        fun factory(application: Application): ViewModelProvider.Factory =
            viewModelFactory {
                initializer {
                    ModerationStatusViewModel(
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

            val restrictions = repository.myRestrictions()
            val appeals = repository.myAppeals()

            val failure = restrictions.exceptionOrNull() ?: appeals.exceptionOrNull()

            _state.value = _state.value.copy(
                loading = false,
                restrictions = restrictions.getOrDefault(emptyList()),
                appeals = appeals.getOrDefault(emptyList()),
                error = failure?.message
            )
        }
    }

    fun appeal(moderationActionId: Int, message: String) {
        if (message.trim().length < 10) {
            _state.value = _state.value.copy(error = "Banding minimal 10 karakter.")
            return
        }

        viewModelScope.launch {
            _state.value = _state.value.copy(submitting = true, error = null, message = null)

            repository.createAppeal(moderationActionId, message.trim())
                .onSuccess {
                    _state.value = _state.value.copy(
                        submitting = false,
                        message = "Banding terkirim. Tunggu keputusan moderator."
                    )
                    load()
                }
                .onFailure {
                    _state.value = _state.value.copy(submitting = false, error = it.message)
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }
}
