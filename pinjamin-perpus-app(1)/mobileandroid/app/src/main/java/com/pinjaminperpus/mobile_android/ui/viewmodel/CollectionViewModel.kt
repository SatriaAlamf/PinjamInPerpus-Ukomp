package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionEntryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionStatsResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class CollectionUiState(
    val loading: Boolean = true,
    val refreshing: Boolean = false,
    val loadingMore: Boolean = false,
    val statusFilter: String? = null,
    val favoritesOnly: Boolean = false,
    val items: List<CollectionEntryResponse> = emptyList(),
    val stats: CollectionStatsResponse = CollectionStatsResponse(),
    val page: Int = 1,
    val lastPage: Int = 1,
    val error: String? = null,
    val message: String? = null,
    val busyBookId: Int? = null
)

/**
 * Reading collection (A-SR-10, C-01..C-04).
 */
class CollectionViewModel(
    private val repository: SocialDataSource
) : ViewModel() {

    private val _state = MutableStateFlow(CollectionUiState())
    val state: StateFlow<CollectionUiState> = _state.asStateFlow()

    companion object {
        fun factory(application: Application): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                CollectionViewModel(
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

            repository.collection(current.statusFilter, current.favoritesOnly, 1)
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

            repository.collectionStats()
                .onSuccess { _state.value = _state.value.copy(stats = it) }
        }
    }

    fun setStatusFilter(status: String?) {
        _state.value = _state.value.copy(statusFilter = status, items = emptyList())
        load()
    }

    fun toggleFavoritesOnly() {
        _state.value = _state.value.copy(favoritesOnly = !_state.value.favoritesOnly, items = emptyList())
        load()
    }

    fun loadMore() {
        val current = _state.value
        if (current.loadingMore || current.page >= current.lastPage) return

        viewModelScope.launch {
            _state.value = current.copy(loadingMore = true)

            repository.collection(current.statusFilter, current.favoritesOnly, current.page + 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        loadingMore = false,
                        items = _state.value.items + items.filterNot { new ->
                            _state.value.items.any { it.book?.id == new.book?.id }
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

    fun setBookStatus(bookId: Int, status: String) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyBookId = bookId)

            repository.upsertCollection(bookId, status)
                .onSuccess { result ->
                    _state.value = _state.value.copy(
                        busyBookId = null,
                        stats = result.stats,
                        message = "Status bacaan diperbarui",
                        items = _state.value.items.map { entry ->
                            if (entry.book?.id == bookId) result.entry else entry
                        }.filter { entry ->
                            _state.value.statusFilter == null || entry.status == _state.value.statusFilter
                        }
                    )
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(
                        busyBookId = null,
                        message = membershipAwareMessage(error.message)
                    )
                }
        }
    }

    fun toggleFavorite(bookId: Int, currentFavorite: Boolean) {
        val entry = _state.value.items.firstOrNull { it.book?.id == bookId } ?: return

        viewModelScope.launch {
            _state.value = _state.value.copy(busyBookId = bookId)

            repository.upsertCollection(bookId, entry.status, !currentFavorite)
                .onSuccess { result ->
                    _state.value = _state.value.copy(
                        busyBookId = null,
                        stats = result.stats,
                        message = if (!currentFavorite) "Ditandai favorit" else "Favorit dihapus",
                        items = _state.value.items.map { row ->
                            if (row.book?.id == bookId) result.entry else row
                        }.filter { row ->
                            !_state.value.favoritesOnly || row.isFavorite
                        }
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyBookId = null, message = it.message)
                }
        }
    }

    fun remove(bookId: Int) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyBookId = bookId)

            repository.deleteCollection(bookId)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyBookId = null,
                        items = _state.value.items.filterNot { it.book?.id == bookId },
                        message = "Dihapus dari koleksi"
                    )
                    repository.collectionStats().onSuccess { stats ->
                        _state.value = _state.value.copy(stats = stats)
                    }
                }
                .onFailure {
                    _state.value = _state.value.copy(busyBookId = null, message = it.message)
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }

    private fun membershipAwareMessage(message: String?): String =
        if (message.isNullOrBlank()) {
            "Fitur ini hanya untuk anggota perpustakaan aktif."
        } else {
            message
        }
}
