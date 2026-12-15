package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUserSummaryResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

enum class SocialListKind {
    FOLLOWERS,
    FOLLOWING,
    REQUESTS,
    BLOCKS,
    MUTES
}

data class SocialListUiState(
    val loading: Boolean = true,
    val refreshing: Boolean = false,
    val loadingMore: Boolean = false,
    val items: List<SocialUserSummaryResponse> = emptyList(),
    val page: Int = 1,
    val lastPage: Int = 1,
    val query: String = "",
    val mutualOnly: Boolean = false,
    val notFollowingBack: Boolean = false,
    val error: String? = null,
    val message: String? = null,
    val busyUserId: Int? = null,
    val busyRequestId: Int? = null,
    val accessRevoked: Boolean = false
)

class SocialListViewModel(
    private val repository: SocialDataSource,
    private val kind: SocialListKind,
    private val username: String
) : ViewModel() {

    private val _state = MutableStateFlow(SocialListUiState())
    val state: StateFlow<SocialListUiState> = _state.asStateFlow()

    companion object {
        fun factory(
            kind: SocialListKind,
            username: String,
            application: Application
        ): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                SocialListViewModel(
                    SocialRepository(
                        ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                    ),
                    kind,
                    username
                )
            }
        }
    }

    fun load(refresh: Boolean = false) {
        viewModelScope.launch {
            _state.value = _state.value.copy(
                loading = !refresh && _state.value.items.isEmpty(),
                refreshing = refresh,
                error = null,
                accessRevoked = false
            )

            val result = fetchPage(1)

            result
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        loading = false,
                        refreshing = false,
                        items = items,
                        page = 1,
                        lastPage = pagination?.lastPage ?: 1
                    )
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(
                        loading = false,
                        refreshing = false,
                        error = error.message,
                        accessRevoked = (error as? SocialRepository.SocialFailure)?.status == 403
                    )
                }
        }
    }

    fun loadMore() {
        val state = _state.value
        if (state.loadingMore || state.page >= state.lastPage) return

        viewModelScope.launch {
            _state.value = state.copy(loadingMore = true)

            fetchPage(state.page + 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        loadingMore = false,
                        items = _state.value.items + items.filterNot { new ->
                            _state.value.items.any { it.userId == new.userId }
                        },
                        page = _state.value.page + 1,
                        lastPage = pagination?.lastPage ?: _state.value.lastPage
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(loadingMore = false, message = it.message)
                }
        }
    }

    fun setQuery(query: String) {
        _state.value = _state.value.copy(query = query)
        load(refresh = true)
    }

    fun setMutualOnly(enabled: Boolean) {
        _state.value = _state.value.copy(mutualOnly = enabled, notFollowingBack = false)
        load(refresh = true)
    }

    fun setNotFollowingBack(enabled: Boolean) {
        _state.value = _state.value.copy(notFollowingBack = enabled, mutualOnly = false)
        load(refresh = true)
    }

    fun toggleFollow(item: SocialUserSummaryResponse) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyUserId = item.userId)

            val result = if (item.following) {
                repository.unfollow(item.username ?: "")
            } else {
                repository.follow(item.username ?: "")
            }

            result
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyUserId = null,
                        message = if (item.following) "Berhenti mengikuti" else "Mengikuti pengguna"
                    )
                    load(refresh = true)
                }
                .onFailure {
                    _state.value = _state.value.copy(busyUserId = null, message = it.message)
                }
        }
    }

    fun removeFollower(item: SocialUserSummaryResponse) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyUserId = item.userId)

            repository.removeFollower(item.userId)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyUserId = null,
                        items = _state.value.items.filterNot { it.userId == item.userId },
                        message = "Pengikut dihapus"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyUserId = null, message = it.message)
                }
        }
    }

    fun acceptRequest(item: SocialUserSummaryResponse) {
        val requestId = item.requestId ?: return

        viewModelScope.launch {
            _state.value = _state.value.copy(busyRequestId = requestId)

            repository.acceptRequest(requestId)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyRequestId = null,
                        items = _state.value.items.filterNot { it.requestId == requestId },
                        message = "Permintaan diterima"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyRequestId = null, message = it.message)
                }
        }
    }

    fun rejectRequest(item: SocialUserSummaryResponse) {
        val requestId = item.requestId ?: return

        viewModelScope.launch {
            _state.value = _state.value.copy(busyRequestId = requestId)

            repository.rejectRequest(requestId)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyRequestId = null,
                        items = _state.value.items.filterNot { it.requestId == requestId },
                        message = "Permintaan ditolak"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyRequestId = null, message = it.message)
                }
        }
    }

    fun unblock(item: SocialUserSummaryResponse) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyUserId = item.userId)

            repository.unblock(item.userId)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyUserId = null,
                        items = _state.value.items.filterNot { it.userId == item.userId },
                        message = "Blokir dibuka"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyUserId = null, message = it.message)
                }
        }
    }

    fun unmute(item: SocialUserSummaryResponse) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyUserId = item.userId)

            repository.unmute(item.userId)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyUserId = null,
                        items = _state.value.items.filterNot { it.userId == item.userId },
                        message = "Mute dibatalkan"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyUserId = null, message = it.message)
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }

    private suspend fun fetchPage(
        page: Int
    ): Result<Pair<List<SocialUserSummaryResponse>, PaginationInfo?>> {
        val query = _state.value.query.ifBlank { null }

        return when (kind) {
            SocialListKind.FOLLOWERS -> repository.followers(username, page, query)
            SocialListKind.FOLLOWING -> repository.following(
                username = username,
                page = page,
                query = query,
                mutual = _state.value.mutualOnly,
                notFollowingBack = _state.value.notFollowingBack
            )
            SocialListKind.REQUESTS -> repository.followRequests(page)
            SocialListKind.BLOCKS -> repository.blocks(page)
            SocialListKind.MUTES -> repository.mutes(page)
        }
    }
}
