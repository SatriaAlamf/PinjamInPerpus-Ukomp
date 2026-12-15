package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.SocialUserSummaryResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class SocialSearchUiState(
    val query: String = "",
    val loading: Boolean = false,
    val loadingMore: Boolean = false,
    val searched: Boolean = false,
    val items: List<SocialUserSummaryResponse> = emptyList(),
    val page: Int = 1,
    val lastPage: Int = 1,
    val error: String? = null,
    val message: String? = null,
    val busyUserId: Int? = null,
    /** Total hasil dari server (pagination.total), dipakai pada label jumlah hasil. */
    val total: Int = 0,
    /** Status keanggotaan dari server: "active", "guest", "pending", atau null bila belum dimuat. */
    val membershipStatus: String? = null,
    /** Kapabilitas mengikuti dari server; akun tamu tetap boleh mengikuti pembaca. */
    val canFollow: Boolean = true
) {
    /** Tamu/pending: boleh mencari & mengikuti, tetapi koleksi dan rating terkunci. */
    val limitedAccess: Boolean
        get() = membershipStatus != null && membershipStatus != "active"
}

/**
 * Pencarian pengguna (username / nama tampilan) dengan debounce 350 ms.
 */
class SocialSearchViewModel(
    private val repository: SocialDataSource
) : ViewModel() {

    private val _state = MutableStateFlow(SocialSearchUiState())
    val state: StateFlow<SocialSearchUiState> = _state.asStateFlow()

    private var searchJob: Job? = null

    companion object {
        const val MIN_QUERY_LENGTH = 2

        fun factory(application: Application): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                SocialSearchViewModel(
                    SocialRepository(
                        ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                    )
                )
            }
        }
    }

    init {
        // Kapabilitas akun (guest/member) dipakai untuk banner informasi & tombol ikuti.
        viewModelScope.launch {
            repository.getMyProfile().onSuccess { profile ->
                _state.value = _state.value.copy(
                    membershipStatus = profile.capabilities.membershipStatus,
                    canFollow = profile.capabilities.canFollow
                )
            }
        }
    }

    fun onQueryChange(query: String) {
        _state.value = _state.value.copy(query = query)
        searchJob?.cancel()

        val term = query.trim()

        if (term.length < MIN_QUERY_LENGTH) {
            _state.value = _state.value.copy(
                items = emptyList(),
                loading = false,
                searched = false,
                error = null
            )
            return
        }

        searchJob = viewModelScope.launch {
            delay(350)
            performSearch(term, page = 1)
        }
    }

    fun retry() {
        val term = _state.value.query.trim()
        if (term.length < MIN_QUERY_LENGTH) return

        viewModelScope.launch { performSearch(term, page = 1) }
    }

    fun loadMore() {
        val state = _state.value
        if (state.loadingMore || state.page >= state.lastPage) return

        viewModelScope.launch {
            _state.value = state.copy(loadingMore = true)
            performSearch(state.query.trim(), page = state.page + 1, append = true)
        }
    }

    fun toggleFollow(item: SocialUserSummaryResponse) {
        val username = item.username ?: return

        if (!_state.value.canFollow) {
            _state.value = _state.value.copy(message = "Akun ini belum bisa mengikuti pembaca.")
            return
        }

        viewModelScope.launch {
            _state.value = _state.value.copy(busyUserId = item.userId)

            val result = if (item.following) {
                repository.unfollow(username)
            } else {
                repository.follow(username)
            }

            result
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyUserId = null,
                        message = if (item.following) "Berhenti mengikuti" else "Mengikuti pengguna",
                        items = _state.value.items.map { row ->
                            if (row.userId == item.userId) {
                                row.copy(following = !item.following)
                            } else {
                                row
                            }
                        }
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

    private suspend fun performSearch(term: String, page: Int, append: Boolean = false) {
        _state.value = _state.value.copy(
            loading = !append,
            error = null,
            searched = true
        )

        repository.searchUsers(term, page)
            .onSuccess { (items, pagination) ->
                val merged = if (append) {
                    _state.value.items + items.filterNot { new ->
                        _state.value.items.any { it.userId == new.userId }
                    }
                } else {
                    items
                }

                _state.value = _state.value.copy(
                    loading = false,
                    loadingMore = false,
                    items = merged,
                    page = page,
                    lastPage = pagination?.lastPage ?: 1,
                    total = pagination?.total ?: merged.size
                )
            }
            .onFailure { error ->
                _state.value = _state.value.copy(
                    loading = false,
                    loadingMore = false,
                    error = error.message
                )
            }
    }
}
