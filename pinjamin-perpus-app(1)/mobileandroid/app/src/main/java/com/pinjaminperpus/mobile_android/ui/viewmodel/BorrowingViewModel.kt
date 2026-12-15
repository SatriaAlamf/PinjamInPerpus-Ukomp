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

    data class FinePaymentLink(
        val fineId: Int,
        val fineCode: String,
        val outstandingAmount: Int,
        val redirectUrl: String
    )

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

    // ==================== FINES ====================

    private val _fineCases = MutableStateFlow<List<FineCaseResponse>>(emptyList())
    val fineCases: StateFlow<List<FineCaseResponse>> = _fineCases.asStateFlow()

    private val _isLoadingFines = MutableStateFlow(false)
    val isLoadingFines: StateFlow<Boolean> = _isLoadingFines.asStateFlow()

    private val _bulkPaymentLinks = MutableStateFlow<List<FinePaymentLink>>(emptyList())
    val bulkPaymentLinks: StateFlow<List<FinePaymentLink>> = _bulkPaymentLinks.asStateFlow()

    // ==================== UI STATE ====================

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    /**
     * Galat per sumber data. Layar Aktivitas punya tiga daftar independen
     * (pinjaman, riwayat, denda); satu kegagalan tidak boleh menutupi tab lain
     * dan tidak boleh memicu tombol "Coba Lagi" yang mengulang semua request.
     */
    private val _activeError = MutableStateFlow<String?>(null)
    val activeError: StateFlow<String?> = _activeError.asStateFlow()

    private val _historyError = MutableStateFlow<String?>(null)
    val historyError: StateFlow<String?> = _historyError.asStateFlow()

    private val _finesError = MutableStateFlow<String?>(null)
    val finesError: StateFlow<String?> = _finesError.asStateFlow()

    private val _successMessage = MutableStateFlow<String?>(null)
    val successMessage: StateFlow<String?> = _successMessage.asStateFlow()

    private val _isProcessing = MutableStateFlow(false)
    val isProcessing: StateFlow<Boolean> = _isProcessing.asStateFlow()

    private val _isCreatingFinePayment = MutableStateFlow(false)
    val isCreatingFinePayment: StateFlow<Boolean> = _isCreatingFinePayment.asStateFlow()

    private val _paymentRedirectUrl = MutableStateFlow<String?>(null)
    val paymentRedirectUrl: StateFlow<String?> = _paymentRedirectUrl.asStateFlow()

    private var historyPage = 1

    // ==================== LOAD DATA ====================

    /**
     * Load active borrowings from API.
     * Memakai endpoint indeks (`status=active`) karena hanya endpoint itu yang
     * menyertakan `copy_code` — dipakai layar Aktivitas untuk menampilkan ID eksemplar.
     */
    fun loadActiveBorrowings() {
        viewModelScope.launch {
            _isLoadingActive.value = true
            _activeError.value = null

            val result = borrowingRepository.getBorrowings(
                status = "active",
                perPage = 50,
                page = 1
            )
            result.onSuccess { (borrowings, _) ->
                _activeBorrowings.value = borrowings
            }.onFailure { exception ->
                _activeError.value = exception.message
            }

            _isLoadingActive.value = false
        }
    }

    // ==================== DETAIL PEMINJAMAN (LAYAR AKTIVITAS) ====================

    private val _borrowingDetail = MutableStateFlow<BorrowingResponse?>(null)
    val borrowingDetail: StateFlow<BorrowingResponse?> = _borrowingDetail.asStateFlow()

    private val _isLoadingDetail = MutableStateFlow(false)
    val isLoadingDetail: StateFlow<Boolean> = _isLoadingDetail.asStateFlow()

    /**
     * Muat satu peminjaman lengkap (copy_code, calculated_fine, extension_requests).
     */
    fun loadBorrowingDetail(borrowingId: Int) {
        viewModelScope.launch {
            _isLoadingDetail.value = true
            borrowingRepository.getBorrowingDetail(borrowingId)
                .onSuccess { _borrowingDetail.value = it }
                .onFailure { _error.value = it.message }
            _isLoadingDetail.value = false
        }
    }

    fun clearBorrowingDetail() {
        _borrowingDetail.value = null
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
            _historyError.value = null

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
                _historyError.value = exception.message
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

    fun loadFineCases() {
        viewModelScope.launch {
            _isLoadingFines.value = true
            _finesError.value = null

            val result = borrowingRepository.getFineCases(perPage = 50, page = 1)
            result.onSuccess { (fines, _) ->
                _fineCases.value = fines
            }.onFailure { exception ->
                _finesError.value = exception.message
            }

            _isLoadingFines.value = false
        }
    }

    /**
     * Refresh all data.
     */
    fun refresh() {
        loadActiveBorrowings()
        loadHistory(refresh = true)
        loadStatistics()
        loadFineCases()
    }

    /**
     * Create online payment for the first outstanding fine and return redirect URL.
     */
    fun payOutstandingFineOnline() {
        viewModelScope.launch {
            if (_isCreatingFinePayment.value) return@launch

            _isCreatingFinePayment.value = true
            _error.value = null

            val fineResult = borrowingRepository.getFineCases(perPage = 50, page = 1)
            fineResult.onSuccess { (fines, _) ->
                val targetFine = fines.firstOrNull { it.outstandingAmount > 0 }
                if (targetFine == null) {
                    _error.value = "Tidak ada denda yang bisa dibayar saat ini"
                    _isCreatingFinePayment.value = false
                    return@onSuccess
                }

                val paymentResult = borrowingRepository.createFineMidtransPayment(targetFine.id)
                paymentResult.onSuccess { payment ->
                    val invoiceUrl = payment.invoiceUrl
                    if (invoiceUrl.isNullOrBlank()) {
                        _error.value = "URL pembayaran tidak tersedia"
                    } else {
                        _successMessage.value = "Mengarahkan ke halaman pembayaran..."
                        _paymentRedirectUrl.value = invoiceUrl
                    }
                }.onFailure { exception ->
                    _error.value = exception.message
                }
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isCreatingFinePayment.value = false
        }
    }

    fun payFineOnline(fineId: Int) {
        viewModelScope.launch {
            if (_isCreatingFinePayment.value) return@launch

            _isCreatingFinePayment.value = true
            _error.value = null

            val paymentResult = borrowingRepository.createFineMidtransPayment(fineId)
            paymentResult.onSuccess { payment ->
                val invoiceUrl = payment.invoiceUrl
                if (invoiceUrl.isNullOrBlank()) {
                    _error.value = "URL pembayaran tidak tersedia"
                } else {
                    _successMessage.value = "Mengarahkan ke halaman pembayaran..."
                    _paymentRedirectUrl.value = invoiceUrl
                }
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isCreatingFinePayment.value = false
            loadFineCases()
            loadStatistics()
        }
    }

    fun payMultipleFinesOnline(fineIds: List<Int>) {
        viewModelScope.launch {
            if (_isCreatingFinePayment.value || fineIds.isEmpty()) return@launch

            _isCreatingFinePayment.value = true
            _error.value = null

            val selected = _fineCases.value
                .filter { it.id in fineIds && it.outstandingAmount > 0 }

            if (selected.isEmpty()) {
                _error.value = "Tidak ada denda valid yang dipilih"
                _isCreatingFinePayment.value = false
                return@launch
            }

            val links = mutableListOf<FinePaymentLink>()
            val failedCodes = mutableListOf<String>()

            selected.forEach { fine ->
                val paymentResult = borrowingRepository.createFineMidtransPayment(fine.id)
                paymentResult.onSuccess { payment ->
                    val redirect = payment.invoiceUrl
                    if (!redirect.isNullOrBlank()) {
                        links += FinePaymentLink(
                            fineId = fine.id,
                            fineCode = fine.code,
                            outstandingAmount = fine.outstandingAmount,
                            redirectUrl = redirect
                        )
                    } else {
                        failedCodes += fine.code
                    }
                }.onFailure {
                    failedCodes += fine.code
                }
            }

            if (links.isNotEmpty()) {
                _bulkPaymentLinks.value = links
                _successMessage.value = if (failedCodes.isEmpty()) {
                    "${links.size} transaksi siap dibayar"
                } else {
                    "${links.size} transaksi siap, ${failedCodes.size} gagal dibuat"
                }
            } else {
                _error.value = "Gagal membuat transaksi untuk denda terpilih"
            }

            _isCreatingFinePayment.value = false
            loadFineCases()
            loadStatistics()
        }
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

    fun clearActiveError() {
        _activeError.value = null
    }

    fun clearHistoryError() {
        _historyError.value = null
    }

    fun clearFinesError() {
        _finesError.value = null
    }

    fun clearSuccessMessage() {
        _successMessage.value = null
    }

    fun consumePaymentRedirectUrl() {
        _paymentRedirectUrl.value = null
    }

    fun clearBulkPaymentLinks() {
        _bulkPaymentLinks.value = emptyList()
    }
}
