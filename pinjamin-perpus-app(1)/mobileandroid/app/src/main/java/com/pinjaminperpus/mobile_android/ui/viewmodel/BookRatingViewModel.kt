package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.MyRatingSummaryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.RatingSummaryResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class BookRatingUiState(
    val loading: Boolean = true,
    val submitting: Boolean = false,
    val summary: RatingSummaryResponse = RatingSummaryResponse(),
    val mine: MyRatingSummaryResponse = MyRatingSummaryResponse(),
    val error: String? = null,
    val message: String? = null
)

/**
 * Rating buku 0.5–5 (R-01..R-04).
 */
class BookRatingViewModel(
    private val repository: SocialDataSource,
    private val bookId: Int
) : ViewModel() {

    private val _state = MutableStateFlow(BookRatingUiState())
    val state: StateFlow<BookRatingUiState> = _state.asStateFlow()

    companion object {
        fun factory(bookId: Int, application: Application): ViewModelProvider.Factory =
            viewModelFactory {
                initializer {
                    BookRatingViewModel(
                        SocialRepository(
                            ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                        ),
                        bookId
                    )
                }
            }
    }

    fun load() {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)

            repository.ratingSummary(bookId)
                .onSuccess { summary ->
                    _state.value = _state.value.copy(loading = false, summary = summary)
                }
                .onFailure {
                    _state.value = _state.value.copy(loading = false, error = it.message)
                }

            repository.myRatingSummary(bookId)
                .onSuccess { mine ->
                    _state.value = _state.value.copy(mine = mine)
                }
        }
    }

    fun submit(rating: Double) {
        if (_state.value.submitting) return

        viewModelScope.launch {
            _state.value = _state.value.copy(submitting = true, error = null)

            repository.submitRating(bookId, rating)
                .onSuccess { summary ->
                    _state.value = _state.value.copy(
                        submitting = false,
                        summary = summary,
                        mine = _state.value.mine.copy(myRating = summary.myRating),
                        message = "Rating disimpan"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(
                        submitting = false,
                        error = it.message ?: "Rating hanya untuk anggota aktif"
                    )
                }
        }
    }

    fun remove() {
        if (_state.value.submitting) return

        viewModelScope.launch {
            _state.value = _state.value.copy(submitting = true, error = null)

            repository.deleteRating(bookId)
                .onSuccess { summary ->
                    _state.value = _state.value.copy(
                        submitting = false,
                        summary = summary,
                        mine = _state.value.mine.copy(myRating = null),
                        message = "Rating dihapus"
                    )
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
