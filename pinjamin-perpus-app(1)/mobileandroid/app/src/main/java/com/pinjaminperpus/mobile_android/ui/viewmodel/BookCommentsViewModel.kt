package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookCommentResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReportReasonResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

data class BookCommentsUiState(
    val loading: Boolean = true,
    val loadingMore: Boolean = false,
    val sort: String = "recent",
    val items: List<BookCommentResponse> = emptyList(),
    val page: Int = 1,
    val lastPage: Int = 1,
    val posting: Boolean = false,
    val busyCommentId: Int? = null,
    val replyingTo: Int? = null,
    val error: String? = null,
    val message: String? = null,
    val reportTargetId: Int? = null,
    val reportReasons: List<ReportReasonResponse> = emptyList(),
    val reporting: Boolean = false
)

/**
 * Komentar buku (K-01..K-08).
 */
class BookCommentsViewModel(
    private val repository: SocialDataSource,
    private val bookId: Int
) : ViewModel() {

    private val _state = MutableStateFlow(BookCommentsUiState())
    val state: StateFlow<BookCommentsUiState> = _state.asStateFlow()

    companion object {
        fun factory(bookId: Int, application: Application): ViewModelProvider.Factory =
            viewModelFactory {
                initializer {
                    BookCommentsViewModel(
                        SocialRepository(
                            ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                        ),
                        bookId
                    )
                }
            }
    }

    /**
     * Buka dialog laporan untuk satu komentar (S-01).
     */
    fun openReport(commentId: Int) {
        _state.value = _state.value.copy(reportTargetId = commentId, error = null, message = null)

        if (_state.value.reportReasons.isEmpty()) {
            viewModelScope.launch {
                repository.reportReasons()
                    .onSuccess { reasons ->
                        _state.value = _state.value.copy(reportReasons = reasons)
                    }
                    .onFailure {
                        _state.value = _state.value.copy(
                            reportTargetId = null,
                            error = it.message ?: "Gagal memuat alasan laporan."
                        )
                    }
            }
        }
    }

    fun dismissReport() {
        _state.value = _state.value.copy(reportTargetId = null, reporting = false)
    }

    fun submitReport(reasonCode: String, reasonText: String?) {
        val commentId = _state.value.reportTargetId ?: return

        viewModelScope.launch {
            _state.value = _state.value.copy(reporting = true, error = null)

            repository.createReport("comment", commentId, reasonCode, reasonText)
                .onSuccess { result ->
                    _state.value = _state.value.copy(
                        reporting = false,
                        reportTargetId = null,
                        message = if (result.duplicate) {
                            "Laporan ini sudah pernah dikirim."
                        } else {
                            "Laporan terkirim. Terima kasih."
                        }
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(
                        reporting = false,
                        reportTargetId = null,
                        error = it.message ?: "Gagal mengirim laporan."
                    )
                }
        }
    }

    fun load(refresh: Boolean = false) {
        viewModelScope.launch {
            val current = _state.value
            _state.value = current.copy(
                loading = !refresh && current.items.isEmpty(),
                error = null
            )

            repository.comments(bookId, current.sort, 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        loading = false,
                        items = items,
                        page = 1,
                        lastPage = pagination?.lastPage ?: 1
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(loading = false, error = it.message)
                }
        }
    }

    fun setSort(sort: String) {
        if (_state.value.sort == sort) return
        _state.value = _state.value.copy(sort = sort, items = emptyList())
        load()
    }

    fun loadMore() {
        val current = _state.value
        if (current.loadingMore || current.page >= current.lastPage) return

        viewModelScope.launch {
            _state.value = current.copy(loadingMore = true)

            repository.comments(bookId, current.sort, current.page + 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        loadingMore = false,
                        items = _state.value.items + items.filterNot { new ->
                            _state.value.items.any { it.id == new.id }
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

    fun post(body: String, isSpoiler: Boolean) {
        val text = body.trim()
        if (_state.value.posting || text.isEmpty()) return

        viewModelScope.launch {
            _state.value = _state.value.copy(posting = true, error = null)

            repository.postComment(bookId, text, isSpoiler)
                .onSuccess {
                    _state.value = _state.value.copy(
                        posting = false,
                        message = "Komentar dikirim"
                    )
                    load(refresh = true)
                }
                .onFailure {
                    _state.value = _state.value.copy(posting = false, error = it.message)
                }
        }
    }

    fun startReply(commentId: Int) {
        _state.value = _state.value.copy(replyingTo = commentId)
    }

    fun cancelReply() {
        _state.value = _state.value.copy(replyingTo = null)
    }

    fun reply(commentId: Int, body: String, isSpoiler: Boolean) {
        val text = body.trim()
        if (text.isEmpty()) return

        viewModelScope.launch {
            _state.value = _state.value.copy(busyCommentId = commentId, error = null)

            repository.postReply(commentId, text, isSpoiler)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyCommentId = null,
                        replyingTo = null,
                        message = "Balasan dikirim"
                    )
                    load(refresh = true)
                }
                .onFailure {
                    _state.value = _state.value.copy(busyCommentId = null, error = it.message)
                }
        }
    }

    fun toggleLike(comment: BookCommentResponse) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyCommentId = comment.id)

            val result = if (comment.likedByMe) {
                repository.unlikeComment(comment.id)
            } else {
                repository.likeComment(comment.id)
            }

            result
                .onSuccess { like ->
                    _state.value = _state.value.copy(
                        busyCommentId = null,
                        items = _state.value.items.map { row ->
                            if (row.id == comment.id) {
                                row.copy(likedByMe = like.liked, likedCount = like.likedCount)
                            } else {
                                row
                            }
                        }
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyCommentId = null, message = it.message)
                }
        }
    }

    /**
     * Simpan perubahan teks komentar milik sendiri.
     */
    fun update(commentId: Int, body: String) {
        val text = body.trim()
        if (text.isEmpty() || _state.value.busyCommentId != null) return

        viewModelScope.launch {
            _state.value = _state.value.copy(busyCommentId = commentId, error = null)

            repository.updateComment(commentId, text, false)
                .onSuccess { updated ->
                    _state.value = _state.value.copy(
                        busyCommentId = null,
                        items = _state.value.items.map { row ->
                            if (row.id == commentId) updated
                            else row.copy(
                                repliesPreview = row.repliesPreview.map { reply ->
                                    if (reply.id == commentId) updated else reply
                                }
                            )
                        },
                        message = "Komentar diperbarui"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(
                        busyCommentId = null,
                        error = it.message ?: "Gagal memperbarui komentar"
                    )
                }
        }
    }

    fun delete(commentId: Int) {
        viewModelScope.launch {
            _state.value = _state.value.copy(busyCommentId = commentId)

            repository.deleteComment(commentId)
                .onSuccess {
                    _state.value = _state.value.copy(
                        busyCommentId = null,
                        items = _state.value.items.filterNot { it.id == commentId },
                        message = "Komentar dihapus"
                    )
                }
                .onFailure {
                    _state.value = _state.value.copy(busyCommentId = null, message = it.message)
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null, error = null)
    }
}
