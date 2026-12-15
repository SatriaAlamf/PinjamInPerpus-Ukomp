package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListItemResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListReorderItem
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class ReadingListDetailUiState(
    val loading: Boolean = true,
    val list: ReadingListResponse? = null,
    val error: String? = null,
    val message: String? = null,
    val busy: Boolean = false,
    val deleted: Boolean = false
)

class ReadingListDetailViewModel(
    private val repository: SocialDataSource,
    private val key: String
) : ViewModel() {

    private val _state = MutableStateFlow(ReadingListDetailUiState())
    val state: StateFlow<ReadingListDetailUiState> = _state.asStateFlow()

    companion object {
        fun factory(key: String, application: Application): ViewModelProvider.Factory =
            viewModelFactory {
                initializer {
                    ReadingListDetailViewModel(
                        SocialRepository(
                            ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                        ),
                        key
                    )
                }
            }
    }

    fun load() {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)

            repository.readingList(key)
                .onSuccess { _state.value = _state.value.copy(loading = false, list = it) }
                .onFailure { _state.value = _state.value.copy(loading = false, error = it.message) }
        }
    }

    fun delete() {
        if (_state.value.busy) return

        viewModelScope.launch {
            _state.value = _state.value.copy(busy = true)

            repository.deleteReadingList(key)
                .onSuccess {
                    _state.value = _state.value.copy(busy = false, deleted = true)
                }
                .onFailure {
                    _state.value = _state.value.copy(busy = false, message = it.message)
                }
        }
    }

    fun removeBook(bookId: Int) {
        if (_state.value.busy) return

        viewModelScope.launch {
            _state.value = _state.value.copy(busy = true)

            repository.removeListBook(key, bookId)
                .onSuccess {
                    _state.value = _state.value.copy(busy = false, message = "Buku dihapus dari daftar")
                    load()
                }
                .onFailure {
                    _state.value = _state.value.copy(busy = false, message = it.message)
                }
        }
    }

    fun reorder(items: List<ReadingListItemResponse>) {
        if (_state.value.busy) return

        val payload = items.mapIndexedNotNull { index, item ->
            item.book?.id?.let { ReadingListReorderItem(bookId = it, position = index) }
        }

        if (payload.isEmpty()) return

        viewModelScope.launch {
            _state.value = _state.value.copy(busy = true)

            repository.reorderListBooks(key, payload)
                .onSuccess { updated ->
                    _state.value = _state.value.copy(
                        busy = false,
                        list = updated,
                        message = "Urutan disimpan"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busy = false, message = it.message)
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }
}
