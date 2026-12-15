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
import com.pinjaminperpus.mobile_android.data.repository.CopyRepository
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
    private val copyRepository = CopyRepository(apiService)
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
    private var pendingCopyCode: String? = null
    private var currentMode: ScanMode = ScanMode.CHECK_BOOK

    /**
     * Dipakai saat mode pinjam dibuka dari halaman detail buku: hanya QR
     * eksemplar milik buku ini yang diterima, sehingga unit fisik yang
     * dipindai benar-benar buku yang diambil pembaca.
     */
    private var expectedBookId: Int? = null

    private val _expectedBookId = MutableStateFlow<Int?>(null)
    val expectedBookIdState: StateFlow<Int?> = _expectedBookId.asStateFlow()

    fun setExpectedBook(bookId: Int?) {
        expectedBookId = bookId?.takeIf { it > 0 }
        _expectedBookId.value = expectedBookId
    }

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
                    ScanMode.CHECK_BOOK -> handleCheckBookScan(jsonObject, qrData, type)
                    ScanMode.REQUEST_BORROW -> handleBorrowScan(jsonObject, qrData, type)
                    ScanMode.REQUEST_RETURN -> handleReturnScan(jsonObject, qrData, type)
                    ScanMode.REQUEST_EXTENSION -> handleExtendScan(jsonObject, qrData, type)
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
     * CHECK_BOOK: resolve kode → kelayakan + info buku (read-only).
     */
    private suspend fun handleCheckBookScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code eksemplar atau buku."
            )
            return
        }

        val eligibility = copyRepository.checkEligibility(qrData).getOrNull()

        if (eligibility?.copy?.copyCode != null) {
            val bookDetail = eligibility.book?.id?.let { bookRepository.getBookDetail(it).getOrNull() }
            pendingCopyCode = eligibility.copy.copyCode
            pendingBookDetail = bookDetail
            _scanResult.value = ScanResultState.BookFound(
                book = bookDetail ?: emptyBookDetail(eligibility),
                qrData = qrData,
                copyCode = eligibility.copy.copyCode,
                loanable = eligibility.loanable,
                reasonText = eligibility.reasonText
            )
            return
        }

        // Kode judul/ISBN lama: tetap dikenali, tanpa permintaan eksemplar (AND-Q03).
        val bookDetail = findBookFromQr(jsonObject, qrData) ?: return
        pendingCopyCode = null
        pendingBookDetail = bookDetail
        _scanResult.value = ScanResultState.BookFound(
            book = bookDetail,
            qrData = qrData,
            loanable = false,
            reasonText = "Kode judul terdeteksi. Pindai QR eksemplar untuk mengajukan pinjam."
        )
    }

    /**
     * Blueprint Fase 8: pesan error baru — kode alasan dari backend
     * dipetakan ke pesan Indonesia yang menjelaskan apa yang harus
     * dilakukan, bukan sekadar menyatakan kegagalan.
     */
    private fun reasonMessage(code: String?, fallback: String?): String? {
        if (fallback != null && code == null) return fallback

        return when (code) {
            "RETIRED" -> "Eksemplar ini sudah dikeluarkan dari koleksi."
            "LOST" -> "Eksemplar ini dilaporkan hilang. Hubungi petugas untuk informasi lebih lanjut."
            "MAINTENANCE" -> "Eksemplar ini sedang dalam pemeliharaan. Pilih eksemplar lain dari judul yang sama."
            "ON_LOAN" -> "Eksemplar ini sedang dipinjam. Pilih eksemplar lain dari judul yang sama."
            "MEMBER_INACTIVE" -> "Akun Anda tidak aktif. Hubungi petugas perpustakaan."
            "MEMBER_HAS_FINES" -> "Lunasi denda Anda terlebih dahulu sebelum meminjam."
            "ALREADY_BORROWED_TITLE" -> "Anda sedang meminjam judul ini. Kembalikan dulu sebelum meminjam lagi."
            else -> fallback
        }
    }

    private fun emptyBookDetail(eligibility: com.pinjaminperpus.mobile_android.data.remote.response.CopyEligibilityResponse): BookDetailResponse {
        val book = com.pinjaminperpus.mobile_android.data.remote.response.BookResponse(
            id = eligibility.book?.id ?: 0,
            title = eligibility.book?.title ?: "",
            author = eligibility.book?.author ?: "",
            cover = eligibility.book?.cover
        )
        return BookDetailResponse(book = book)
    }

    /**
     * Handle BORROW mode: scan book QR → find book → show info → request borrow.
     *
     * Blueprint Fase 8 (M-1/M-2): dispatch QR tegas — QR yang sama memberi
     * hasil identitas yang sama di semua mode. QR judul pada mode pinjam
     * tetap menampilkan buku dengan pesan penjelasan, bukan error keras.
     */
    private suspend fun handleBorrowScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code eksemplar."
            )
            return
        }

        val eligibility = copyRepository.checkEligibility(qrData).getOrNull()

        if (eligibility?.copy?.copyCode != null) {
            val scannedBookId = eligibility.book?.id
            val requiredBookId = expectedBookId

            if (requiredBookId != null && scannedBookId != null && scannedBookId != requiredBookId) {
                _scanResult.value = ScanResultState.Error(
                    title = "Buku Tidak Sesuai",
                    message = "QR eksemplar ini milik buku lain. Pindai QR pada eksemplar buku yang sedang kamu buka."
                )
                return
            }

            if (!eligibility.loanable) {
                _scanResult.value = ScanResultState.Error(
                    title = "Tidak Bisa Dipinjam",
                    message = reasonMessage(eligibility.reasonCode, eligibility.reasonText)
                        ?: "Eksemplar ini sedang tidak dapat dipinjam."
                )
                return
            }

            val bookDetail = eligibility.book?.id?.let { bookRepository.getBookDetail(it).getOrNull() }
            pendingCopyCode = eligibility.copy.copyCode
            pendingBookDetail = bookDetail
            _scanResult.value = ScanResultState.BookFound(
                book = bookDetail ?: emptyBookDetail(eligibility),
                qrData = qrData,
                copyCode = eligibility.copy.copyCode,
                loanable = true
            )
            return
        }

        // QR judul tidak boleh dipakai untuk meminjam: peminjaman harus terikat
        // ke satu eksemplar fisik (Fase 8: copy_code wajib dari scan eksemplar).
        val bookDetail = findBookFromQr(jsonObject, qrData)
        if (bookDetail == null) {
            _scanResult.value = ScanResultState.Error(
                title = "Kode Tidak Dikenali",
                message = "Kode ini bukan QR eksemplar yang dikenali. Pindai QR pada label eksemplar (PIP-EX-…)."
            )
            return
        }

        val requiredBookId = expectedBookId
        if (requiredBookId != null && bookDetail.book.id != requiredBookId) {
            _scanResult.value = ScanResultState.Error(
                title = "Buku Tidak Sesuai",
                message = "QR ini untuk buku lain. Pindai QR pada eksemplar buku yang sedang kamu buka."
            )
            return
        }

        pendingCopyCode = null
        pendingBookDetail = bookDetail
        _scanResult.value = ScanResultState.BookFound(
            book = bookDetail,
            qrData = qrData,
            loanable = false,
            reasonText = "Kode judul terdeteksi. Untuk mengajukan pinjam, pindai QR pada label eksemplar unit fisik."
        )
    }

    /**
     * Handle RETURN mode: scan eksemplar → eligibility menentukan transaksi aktif.
     * Jika QR berisi kode judul lama, fallback ke pencarian per book_id.
     */
    private suspend fun handleReturnScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code eksemplar."
            )
            return
        }

        val eligibility = copyRepository.checkEligibility(qrData).getOrNull()

        if (eligibility?.copy?.copyCode != null) {
            val borrowingId = eligibility.activeBorrowingId

            if (!eligibility.canRequestReturn || borrowingId == null) {
                _scanResult.value = ScanResultState.Error(
                    title = "Bukan Peminjaman Anda",
                    message = "Eksemplar ini tidak terkait peminjaman aktif Anda."
                )
                return
            }

            val borrowing = findBorrowingById(borrowingId)
            if (borrowing == null) {
                _scanResult.value = ScanResultState.Error(
                    title = "Transaksi Tidak Ditemukan",
                    message = "Data peminjaman untuk eksemplar ini tidak dapat dimuat. Coba muat ulang Riwayat."
                )
                return
            }

            val bookDetail = eligibility.book?.id?.let { bookRepository.getBookDetail(it).getOrNull() }
            pendingCopyCode = eligibility.copy.copyCode
            pendingBorrowing = borrowing
            pendingBookDetail = bookDetail
            _scanResult.value = ScanResultState.BorrowingFound(
                borrowing = borrowing,
                book = bookDetail ?: emptyBookDetail(eligibility)
            )
            return
        }

        // Fallback: QR judul lama tanpa kode eksemplar (AND-Q03).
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
     * Handle EXTEND mode: scan eksemplar → eligibility → pengajuan perpanjangan.
     */
    private suspend fun handleExtendScan(jsonObject: JsonObject?, qrData: String, type: String?) {
        if (type == "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Salah",
                message = "Ini adalah QR Code member, bukan buku. Arahkan kamera ke QR Code eksemplar."
            )
            return
        }

        val eligibility = copyRepository.checkEligibility(qrData).getOrNull()

        if (eligibility?.copy?.copyCode != null) {
            val borrowingId = eligibility.activeBorrowingId

            if (borrowingId == null) {
                _scanResult.value = ScanResultState.Error(
                    title = "Bukan Peminjaman Anda",
                    message = "Eksemplar ini tidak terkait peminjaman aktif Anda."
                )
                return
            }

            if (!eligibility.canRequestExtension) {
                _scanResult.value = ScanResultState.Error(
                    title = "Tidak Dapat Diperpanjang",
                    message = "Peminjaman eksemplar ini tidak memenuhi syarat perpanjangan (mungkin terlambat atau sudah mencapai batas)."
                )
                return
            }

            val borrowing = findBorrowingById(borrowingId)
            if (borrowing == null) {
                _scanResult.value = ScanResultState.Error(
                    title = "Transaksi Tidak Ditemukan",
                    message = "Data peminjaman untuk eksemplar ini tidak dapat dimuat. Coba muat ulang Riwayat."
                )
                return
            }

            val bookDetail = eligibility.book?.id?.let { bookRepository.getBookDetail(it).getOrNull() }
            pendingCopyCode = eligibility.copy.copyCode
            pendingBorrowing = borrowing
            pendingBookDetail = bookDetail
            _scanResult.value = ScanResultState.BorrowingFound(
                borrowing = borrowing,
                book = bookDetail ?: emptyBookDetail(eligibility)
            )
            return
        }

        // Fallback: QR judul lama tanpa kode eksemplar (AND-Q03).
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
     * Ambil transaksi aktif berdasarkan id (dari eligibility.active_borrowing_id).
     */
    private suspend fun findBorrowingById(borrowingId: Int): BorrowingResponse? {
        val result = borrowingRepository.getActiveBorrowings()
        if (result.isSuccess) {
            return result.getOrNull()?.find { it.id == borrowingId }
        }
        return null
    }

    /**
     * Confirm the pending action (borrow/return/extend)
     */
    fun confirmAction() {
        viewModelScope.launch {
            _isProcessing.value = true

            try {
                when (currentMode) {
                    ScanMode.CHECK_BOOK -> {
                        // Mode cek buku bersifat read-only.
                    }
                    ScanMode.REQUEST_BORROW -> {
                        val book = pendingBookDetail
                        if (book == null) {
                            return@launch
                        }

                        // Wajib eksemplar: jangan izinkan pinjam tanpa copy_code.
                        if (pendingCopyCode == null) {
                            _scanResult.value = ScanResultState.Error(
                                title = "Pindai QR Eksemplar",
                                message = "Peminjaman perlu QR pada label eksemplar agar tercatat unit yang kamu ambil. Pindai QR di rak buku, bukan QR judul."
                            )
                            return@launch
                        }

                        val result = borrowingRepository.requestBorrow(book.book.id, pendingCopyCode)
                        result.onSuccess {
                            _scanResult.value = ScanResultState.Success(
                                title = "Peminjaman Berhasil!",
                                message = "Eksemplar buku \"${book.book.title}\" berhasil diajukan untuk dipinjam. Silakan tunggu konfirmasi petugas."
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
                    ScanMode.REQUEST_RETURN -> {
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
                    ScanMode.REQUEST_EXTENSION -> {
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
        pendingCopyCode = null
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
