package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import android.util.Log
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.google.gson.Gson
import com.google.gson.JsonObject
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookDetailResponse
import com.pinjaminperpus.mobile_android.data.remote.response.BorrowingResponse
import com.pinjaminperpus.mobile_android.data.repository.AuthRepository
import com.pinjaminperpus.mobile_android.data.repository.BookRepository
import com.pinjaminperpus.mobile_android.data.repository.BorrowingRepository
import com.pinjaminperpus.mobile_android.ui.screens.scanner.ScanMode
import com.pinjaminperpus.mobile_android.ui.screens.scanner.ScanResultState
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

/**
 * ViewModel for QR Scanner functionality.
 *
 * QR Code Format:
 * - Book QR: {"type":"book","id":1,"isbn":"978-xxx","title":"..."}
 * - Member QR: {"type":"member","id":1,"member_id":"M001","name":"...","email":"...","password":"..."}
 *
 * Flows:
 * - LOGIN: Scan member QR → extract email+password → auto-login
 * - BORROW: Scan book QR → find book by QR → request borrow
 * - RETURN: Scan book QR → find active borrowing → request return
 * - EXTEND: Scan book QR → find active borrowing → request extension
 */
class QrScannerViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val authRepository = AuthRepository(apiService, authPreferences)
    private val bookRepository = BookRepository(apiService)
    private val borrowingRepository = BorrowingRepository(apiService)
    private val gson = Gson()

    private val _isProcessing = MutableStateFlow(false)
    val isProcessing: StateFlow<Boolean> = _isProcessing.asStateFlow()

    private val _scanResult = MutableStateFlow<ScanResultState?>(null)
    val scanResult: StateFlow<ScanResultState?> = _scanResult.asStateFlow()

    private val _loginSuccess = MutableStateFlow(false)
    val loginSuccess: StateFlow<Boolean> = _loginSuccess.asStateFlow()

    // Temporary storage for pending actions
    private var pendingBookDetail: BookDetailResponse? = null
    private var pendingBorrowing: BorrowingResponse? = null
    private var pendingLoginEmail: String? = null
    private var pendingLoginPassword: String? = null
    private var currentMode: ScanMode = ScanMode.BORROW

    /**
     * Process a scanned QR code string based on current mode
     */
    fun processQrCode(qrData: String, mode: ScanMode) {
        currentMode = mode
        viewModelScope.launch {
            _isProcessing.value = true

            try {
                // Try to parse as JSON
                val jsonObject = try {
                    gson.fromJson(qrData, JsonObject::class.java)
                } catch (e: Exception) {
                    null
                }

                val type = jsonObject?.get("type")?.asString

                when (mode) {
                    ScanMode.LOGIN -> handleLoginScan(jsonObject, qrData)
                    ScanMode.BORROW -> handleBorrowScan(jsonObject, qrData, type)
                    ScanMode.RETURN -> handleReturnScan(jsonObject, qrData, type)
                    ScanMode.EXTEND -> handleExtendScan(jsonObject, qrData, type)
                }
            } catch (e: Exception) {
                Log.e("QrScannerVM", "Error processing QR code", e)
                _scanResult.value = ScanResultState.Error(
                    title = "Gagal Memproses",
                    message = e.message ?: "Terjadi kesalahan saat memproses QR code"
                )
            }

            _isProcessing.value = false
        }
    }

    /**
     * Handle LOGIN mode: expect member QR with email+password
     */
    private suspend fun handleLoginScan(jsonObject: JsonObject?, qrData: String) {
        if (jsonObject == null || jsonObject.get("type")?.asString != "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Tidak Valid",
                message = "QR Code ini bukan QR member. Gunakan QR Code dari kartu anggota digital Anda."
            )
            return
        }

        val email = jsonObject.get("email")?.asString
        val password = jsonObject.get("password")?.asString

        if (email.isNullOrEmpty() || password.isNullOrEmpty()) {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Tidak Lengkap",
                message = "QR Code member tidak memiliki data login. Silakan login manual atau minta petugas memperbarui QR Code."
            )
            return
        }

        pendingLoginEmail = email
        pendingLoginPassword = password

        _scanResult.value = ScanResultState.LoginData(
            email = email,
            password = password
        )
    }

    /**
     * Handle BORROW mode: scan book QR → find book → show info → request borrow
     */
    private suspend fun handleBorrowScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code buku."
            )
            return
        }

        val bookDetail = findBookFromQr(jsonObject, qrData)
        if (bookDetail != null) {
            pendingBookDetail = bookDetail
            _scanResult.value = ScanResultState.BookFound(
                book = bookDetail,
                qrData = qrData
            )
        }
    }

    /**
     * Handle RETURN mode: scan book QR → find active borrowing for that book
     */
    private suspend fun handleReturnScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code buku."
            )
            return
        }

        val bookDetail = findBookFromQr(jsonObject, qrData)
        if (bookDetail == null) return

        // Find the user's active borrowing for this book
        val activeBorrowing = findActiveBorrowingForBook(bookDetail.book.id)
        if (activeBorrowing != null) {
            pendingBookDetail = bookDetail
            pendingBorrowing = activeBorrowing
            _scanResult.value = ScanResultState.BorrowingFound(
                borrowing = activeBorrowing,
                book = bookDetail
            )
        } else {
            _scanResult.value = ScanResultState.Error(
                title = "Tidak Ada Peminjaman",
                message = "Anda tidak memiliki peminjaman aktif untuk buku \"${bookDetail.book.title}\". Pastikan Anda memindai buku yang sedang Anda pinjam."
            )
        }
    }

    /**
     * Handle EXTEND mode: scan book QR → find active borrowing → request extension
     */
    private suspend fun handleExtendScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code buku."
            )
            return
        }

        val bookDetail = findBookFromQr(jsonObject, qrData)
        if (bookDetail == null) return

        val activeBorrowing = findActiveBorrowingForBook(bookDetail.book.id)
        if (activeBorrowing != null) {
            if (!activeBorrowing.canExtend) {
                _scanResult.value = ScanResultState.Error(
                    title = "Tidak Dapat Diperpanjang",
                    message = "Peminjaman buku \"${bookDetail.book.title}\" tidak dapat diperpanjang. Mungkin sudah pernah diperpanjang sebelumnya."
                )
                return
            }
            pendingBookDetail = bookDetail
            pendingBorrowing = activeBorrowing
            _scanResult.value = ScanResultState.BorrowingFound(
                borrowing = activeBorrowing,
                book = bookDetail
            )
        } else {
            _scanResult.value = ScanResultState.Error(
                title = "Tidak Ada Peminjaman",
                message = "Anda tidak memiliki peminjaman aktif untuk buku \"${bookDetail.book.title}\"."
            )
        }
    }

    /**
     * Find a book from QR data using the API
     */
    private suspend fun findBookFromQr(jsonObject: JsonObject?, qrData: String): BookDetailResponse? {
        // Try using the findByQr API endpoint first
        val result = bookRepository.findBookByQr(qrData)
        if (result.isSuccess) {
            return result.getOrNull()
        }

        // If QR has a book ID, try fetching directly
        val bookId = jsonObject?.get("id")?.asInt
        if (bookId != null) {
            val detailResult = bookRepository.getBookDetail(bookId)
            if (detailResult.isSuccess) {
                return detailResult.getOrNull()
            }
        }

        _scanResult.value = ScanResultState.Error(
            title = "Buku Tidak Ditemukan",
            message = "QR Code tidak dapat dikenali sebagai buku. Pastikan QR Code benar dan coba lagi."
        )
        return null
    }

    /**
     * Find the user's active borrowing for a specific book
     */
    private suspend fun findActiveBorrowingForBook(bookId: Int): BorrowingResponse? {
        val result = borrowingRepository.getActiveBorrowings()
        if (result.isSuccess) {
            val borrowings = result.getOrNull() ?: emptyList()
            return borrowings.find { it.bookId == bookId && it.isActive }
        }
        return null
    }

    /**
     * Confirm the pending action (borrow/return/extend/login)
     */
    fun confirmAction() {
        viewModelScope.launch {
            _isProcessing.value = true

            try {
                when (currentMode) {
                    ScanMode.LOGIN -> {
                        val email = pendingLoginEmail
                        val password = pendingLoginPassword
                        if (email != null && password != null) {
                            val result = authRepository.login(email, password)
                            result.onSuccess {
                                _scanResult.value = ScanResultState.Success(
                                    title = "Login Berhasil!",
                                    message = "Selamat datang kembali"
                                )
                                _loginSuccess.value = true
                            }.onFailure { e ->
                                _scanResult.value = ScanResultState.Error(
                                    title = "Login Gagal",
                                    message = e.message ?: "Email atau password salah"
                                )
                            }
                        }
                    }
                    ScanMode.BORROW -> {
                        val book = pendingBookDetail
                        if (book != null) {
                            val result = borrowingRepository.requestBorrow(book.book.id)
                            result.onSuccess {
                                _scanResult.value = ScanResultState.Success(
                                    title = "Peminjaman Berhasil!",
                                    message = "Buku \"${book.book.title}\" berhasil diajukan untuk dipinjam. Silakan tunggu konfirmasi petugas."
                                )
                            }.onFailure { e ->
                                val rawMessage = e.message ?: "Gagal mengajukan peminjaman"
                                val isNonMemberFailure = rawMessage.contains("member aktif", ignoreCase = true) ||
                                    rawMessage.contains("ajukan menjadi member", ignoreCase = true)

                                _scanResult.value = ScanResultState.Error(
                                    title = if (isNonMemberFailure) "Belum Menjadi Member" else "Peminjaman Gagal",
                                    message = if (isNonMemberFailure) {
                                        "Akun Anda masih mode pengguna umum. Ajukan menjadi member di halaman profil untuk menggunakan peminjaman via scan QR."
                                    } else {
                                        rawMessage
                                    }
                                )
                            }
                        }
                    }
                    ScanMode.RETURN -> {
                        val borrowing = pendingBorrowing
                        if (borrowing != null) {
                            val result = borrowingRepository.requestReturn(borrowing.id)
                            result.onSuccess {
                                _scanResult.value = ScanResultState.Success(
                                    title = "Pengembalian Berhasil!",
                                    message = "Permintaan pengembalian buku berhasil diajukan. Silakan serahkan buku ke petugas."
                                )
                            }.onFailure { e ->
                                _scanResult.value = ScanResultState.Error(
                                    title = "Pengembalian Gagal",
                                    message = e.message ?: "Gagal mengajukan pengembalian"
                                )
                            }
                        }
                    }
                    ScanMode.EXTEND -> {
                        val borrowing = pendingBorrowing
                        if (borrowing != null) {
                            val result = borrowingRepository.requestExtension(
                                borrowingId = borrowing.id,
                                reason = "Perpanjangan via QR Code scan"
                            )
                            result.onSuccess {
                                _scanResult.value = ScanResultState.Success(
                                    title = "Perpanjangan Berhasil!",
                                    message = "Permintaan perpanjangan berhasil diajukan. Silakan tunggu konfirmasi petugas."
                                )
                            }.onFailure { e ->
                                _scanResult.value = ScanResultState.Error(
                                    title = "Perpanjangan Gagal",
                                    message = e.message ?: "Gagal mengajukan perpanjangan"
                                )
                            }
                        }
                    }
                }
            } catch (e: Exception) {
                Log.e("QrScannerVM", "Error confirming action", e)
                _scanResult.value = ScanResultState.Error(
                    title = "Gagal",
                    message = e.message ?: "Terjadi kesalahan"
                )
            }

            _isProcessing.value = false
        }
    }

    /**
     * Reset scanner state to allow re-scanning
     */
    fun resetScanner() {
        _scanResult.value = null
        _isProcessing.value = false
        pendingBookDetail = null
        pendingBorrowing = null
        pendingLoginEmail = null
        pendingLoginPassword = null
    }

    /**
     * Dismiss the result and go back
     */
    fun dismissResult() {
        _scanResult.value = null
    }

    fun clearLoginSuccess() {
        _loginSuccess.value = false
    }
}
