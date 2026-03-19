package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.*
import com.pinjaminperpus.mobile_android.data.repository.BorrowingRepository
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch

/**
 * BorrowingViewModel - manages borrowing state for HistoryScreen.
 * Equivalent to web-staff TransactionsView + ConfirmationsView logic.
 *
 * Handles:
 * - Active borrowings list (active + pending + overdue + waiting_return)
 * - History list (returned borrowings)
 * - Borrowing statistics
 * - Request return action
 * - Request extension action
 * - Borrowing detail
 */
class BorrowingViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val borrowingRepository = BorrowingRepository(apiService)

    // ==================== ACTIVE BORROWINGS ====================

    private val _activeBorrowings = MutableStateFlow<List<BorrowingResponse>>(emptyList())
    val activeBorrowings: StateFlow<List<BorrowingResponse>> = _activeBorrowings.asStateFlow()

    private val _isLoadingActive = MutableStateFlow(false)
    val isLoadingActive: StateFlow<Boolean> = _isLoadingActive.asStateFlow()

    // ==================== HISTORY ====================

    private val _historyBorrowings = MutableStateFlow<List<BorrowingResponse>>(emptyList())
    val historyBorrowings: StateFlow<List<BorrowingResponse>> = _historyBorrowings.asStateFlow()

    private val _historyPagination = MutableStateFlow<PaginationInfo?>(null)
    val historyPagination: StateFlow<PaginationInfo?> = _historyPagination.asStateFlow()

    private val _isLoadingHistory = MutableStateFlow(false)
    val isLoadingHistory: StateFlow<Boolean> = _isLoadingHistory.asStateFlow()

    // ==================== STATISTICS ====================

    private val _statistics = MutableStateFlow<BorrowingStatisticsResponse?>(null)
    val statistics: StateFlow<BorrowingStatisticsResponse?> = _statistics.asStateFlow()

    // ==================== UI STATE ====================

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _successMessage = MutableStateFlow<String?>(null)
    val successMessage: StateFlow<String?> = _successMessage.asStateFlow()

    private val _isProcessing = MutableStateFlow(false)
    val isProcessing: StateFlow<Boolean> = _isProcessing.asStateFlow()

    private var historyPage = 1

    // ==================== LOAD DATA ====================

    /**
     * Load active borrowings from API.
     * Called when HistoryScreen "Dipinjam" tab is shown.
     */
    fun loadActiveBorrowings() {
        viewModelScope.launch {
            _isLoadingActive.value = true
            _error.value = null

            val result = borrowingRepository.getActiveBorrowings()
            result.onSuccess { borrowings ->
                _activeBorrowings.value = borrowings
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isLoadingActive.value = false
        }
    }

    /**
     * Load borrowing history from API.
     * Called when HistoryScreen "Selesai" tab is shown.
     */
    fun loadHistory(refresh: Boolean = false) {
        if (refresh) {
            historyPage = 1
            _historyBorrowings.value = emptyList()
        }

        viewModelScope.launch {
            _isLoadingHistory.value = true
            _error.value = null

            val result = borrowingRepository.getBorrowingHistory(
                perPage = 15,
                page = historyPage
            )
            result.onSuccess { (borrowings, pagination) ->
                if (refresh || historyPage == 1) {
                    _historyBorrowings.value = borrowings
                } else {
                    _historyBorrowings.value = _historyBorrowings.value + borrowings
                }
                _historyPagination.value = pagination
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isLoadingHistory.value = false
        }
    }

    /**
     * Load more history (pagination).
     */
    fun loadMoreHistory() {
        val pagination = _historyPagination.value ?: return
        if (historyPage >= pagination.lastPage) return
        if (_isLoadingHistory.value) return

        historyPage++
        loadHistory()
    }

    /**
     * Load borrowing statistics.
     */
    fun loadStatistics() {
        viewModelScope.launch {
            val result = borrowingRepository.getStatistics()
            result.onSuccess { stats ->
                _statistics.value = stats
            }
        }
    }

    /**
     * Refresh all data.
     */
    fun refresh() {
        loadActiveBorrowings()
        loadHistory(refresh = true)
        loadStatistics()
    }

    // ==================== ACTIONS ====================

    /**
     * Request return for a borrowing.
     * Changes status from active/overdue to waiting_return.
     * Staff will confirm/reject the return.
     */
    fun requestReturn(borrowingId: Int) {
        viewModelScope.launch {
            _isProcessing.value = true
            _error.value = null

            val result = borrowingRepository.requestReturn(borrowingId)
            result.onSuccess { returnResponse ->
                _successMessage.value = returnResponse.message
                    ?: "Permintaan pengembalian berhasil diajukan. Silakan serahkan buku ke petugas."

                // Update the borrowing in active list
                _activeBorrowings.value = _activeBorrowings.value.map { borrowing ->
                    if (borrowing.id == borrowingId) {
                        returnResponse.borrowing
                    } else borrowing
                }
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isProcessing.value = false
        }
    }

    /**
     * Request extension for a borrowing.
     * Creates a pending extension request for staff to approve.
     */
    fun requestExtension(borrowingId: Int, reason: String) {
        viewModelScope.launch {
            _isProcessing.value = true
            _error.value = null

            val result = borrowingRepository.requestExtension(
                borrowingId = borrowingId,
                reason = reason
            )
            result.onSuccess { extensionResponse ->
                _successMessage.value = "Permintaan perpanjangan berhasil diajukan. Silakan tunggu konfirmasi petugas."

                // Refresh active borrowings to reflect updated state
                loadActiveBorrowings()
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isProcessing.value = false
        }
    }

    // ==================== UI HELPERS ====================

    fun clearError() {
        _error.value = null
    }

    fun clearSuccessMessage() {
        _successMessage.value = null
    }
}
