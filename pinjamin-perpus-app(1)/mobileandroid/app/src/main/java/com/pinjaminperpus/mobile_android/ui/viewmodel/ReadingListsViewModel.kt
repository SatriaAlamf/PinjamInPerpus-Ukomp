package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListRequest
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

enum class ListsTab { MINE, DISCOVER }

data class ReadingListsUiState(
    val tab: ListsTab = ListsTab.MINE,
    val loading: Boolean = true,
    val refreshing: Boolean = false,
    val creating: Boolean = false,
    val items: List<ReadingListResponse> = emptyList(),
    val page: Int = 1,
    val lastPage: Int = 1,
    val error: String? = null,
    val message: String? = null,
    val busyListId: Int? = null
)

class ReadingListsViewModel(
    private val repository: SocialDataSource
) : ViewModel() {

    private val _state = MutableStateFlow(ReadingListsUiState())
    val state: StateFlow<ReadingListsUiState> = _state.asStateFlow()

    companion object {
        fun factory(application: Application): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                ReadingListsViewModel(
                    SocialRepository(
                        ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                    )
                )
            }
        }
    }

    fun load(refresh: Boolean = false) {
        viewModelScope.launch {
            val current = _state.value
            _state.value = current.copy(
                loading = !refresh && current.items.isEmpty(),
                refreshing = refresh,
                error = null
            )

            fetch(current.tab, 1)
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
                        error = error.message
                    )
                }
        }
    }

    fun selectTab(tab: ListsTab) {
        if (_state.value.tab == tab) return
        _state.value = _state.value.copy(tab = tab, items = emptyList())
        load()
    }

    fun create(title: String, description: String?, visibility: String) {
        if (_state.value.creating) return

        viewModelScope.launch {
            _state.value = _state.value.copy(creating = true, error = null)

            repository.createReadingList(
                ReadingListRequest(
                    title = title.trim(),
                    description = description?.trim()?.ifBlank { null },
                    visibility = visibility
                )
            )
                .onSuccess {
                    _state.value = _state.value.copy(
                        creating = false,
                        message = "Daftar dibuat",
                        tab = ListsTab.MINE
                    )
                    load(refresh = true)
                }
                .onFailure {
                    _state.value = _state.value.copy(creating = false, error = it.message)
                }
        }
    }

    fun delete(list: ReadingListResponse) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyListId = list.id)

            repository.deleteReadingList(list.slug)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyListId = null,
                        items = _state.value.items.filterNot { it.id == list.id },
                        message = "Daftar dihapus"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyListId = null, message = it.message)
                }
        }
    }

    fun loadMore() {
        val current = _state.value
        if (current.page >= current.lastPage || current.loading) return

        viewModelScope.launch {
            fetch(current.tab, current.page + 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        items = _state.value.items + items.filterNot { new ->
                            _state.value.items.any { it.id == new.id }
                        },
                        page = _state.value.page + 1,
                        lastPage = pagination?.lastPage ?: _state.value.lastPage
                    )
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }

    private suspend fun fetch(
        tab: ListsTab,
        page: Int
    ): Result<Pair<List<ReadingListResponse>, com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo?>> =
        when (tab) {
            ListsTab.MINE -> repository.readingLists(page)
            ListsTab.DISCOVER -> repository.discoverLists(page)
        }
}
