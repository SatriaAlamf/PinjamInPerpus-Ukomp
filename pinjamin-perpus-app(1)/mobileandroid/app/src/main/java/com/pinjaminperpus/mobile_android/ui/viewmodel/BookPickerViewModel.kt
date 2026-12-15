package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.repository.CatalogRepository
import com.pinjaminperpus.mobile_android.data.repository.CatalogSearchDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class BookPickerUiState(
    val query: String = "",
    val loading: Boolean = false,
    val searched: Boolean = false,
    val saving: Boolean = false,
    val items: List<BookResponse> = emptyList(),
    val selectedIds: Set<Int> = emptySet(),
    val page: Int = 1,
    val lastPage: Int = 1,
    val error: String? = null,
    val message: String? = null,
    val saved: Boolean = false
)

/**
 * Book picker untuk menambah buku ke reading list (L-07).
 */
class BookPickerViewModel(
    private val catalog: CatalogSearchDataSource,
    private val social: SocialDataSource,
    private val listKey: String
) : ViewModel() {

    private val _state = MutableStateFlow(BookPickerUiState())
    val state: StateFlow<BookPickerUiState> = _state.asStateFlow()

    private var searchJob: Job? = null

    companion object {
        const val MIN_QUERY_LENGTH = 2

        fun factory(listKey: String, application: Application): ViewModelProvider.Factory =
            viewModelFactory {
                initializer {
                    val api = ApiConfig.provideApiService(
                        AuthPreferences(application.applicationContext)
                    )

                    BookPickerViewModel(
                        catalog = CatalogRepository(api),
                        social = SocialRepository(api),
                        listKey = listKey
                    )
                }
            }
    }

    fun onQueryChange(query: String) {
        _state.value = _state.value.copy(query = query)
        searchJob?.cancel()

        val term = query.trim()

        if (term.length < MIN_QUERY_LENGTH) {
            _state.value = _state.value.copy(items = emptyList(), loading = false, searched = false)
            return
        }

        searchJob = viewModelScope.launch {
            delay(350)
            fetch(term, 1)
        }
    }

    fun loadMore() {
        val current = _state.value
        if (current.loading || current.page >= current.lastPage) return
        if (current.query.trim().length < MIN_QUERY_LENGTH) return

        viewModelScope.launch { fetch(current.query.trim(), current.page + 1, append = true) }
    }

    fun toggleSelection(bookId: Int) {
        val selected = _state.value.selectedIds.toMutableSet()
        if (!selected.add(bookId)) {
            selected.remove(bookId)
        }
        _state.value = _state.value.copy(selectedIds = selected)
    }

    fun save() {
        val state = _state.value
        if (state.saving || state.selectedIds.isEmpty()) return

        viewModelScope.launch {
            _state.value = state.copy(saving = true, error = null)

            social.addListBooks(listKey, state.selectedIds.toList())
                .onSuccess {
                    _state.value = _state.value.copy(
                        saving = false,
                        saved = true,
                        message = "Buku ditambahkan ke daftar"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(saving = false, error = it.message)
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }

    private suspend fun fetch(term: String, page: Int, append: Boolean = false) {
        _state.value = _state.value.copy(
            loading = !append,
            searched = true,
            error = null
        )

        catalog.searchBooks(term, page)
            .onSuccess { (items, pagination) ->
                val merged = if (append) {
                    _state.value.items + items.filterNot { new ->
                        _state.value.items.any { it.id == new.id }
                    }
                } else {
                    items
                }

                _state.value = _state.value.copy(
                    loading = false,
                    items = merged,
                    page = page,
                    lastPage = pagination?.lastPage ?: 1
                )
            }
            .onFailure {
                _state.value = _state.value.copy(loading = false, error = it.message)
            }
    }
}
