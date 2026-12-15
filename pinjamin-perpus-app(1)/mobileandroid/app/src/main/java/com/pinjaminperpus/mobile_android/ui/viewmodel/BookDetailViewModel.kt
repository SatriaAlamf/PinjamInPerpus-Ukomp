package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.*
import com.pinjaminperpus.mobile_android.data.repository.BookRepository
import com.pinjaminperpus.mobile_android.data.repository.BorrowingRepository
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch

/**
 * BookDetailViewModel - mengelola detail buku, rating, komentar, favorit, dan peminjaman.
 *
 * Sistem Social Reading revisi: rating dan komentar TERPISAH.
 * - Rating: bintang tanpa teks (loadRatings/saveRating/deleteRating).
 * - Komentar: ruang diskusi (loadComments/submitComment/updateComment/deleteComment).
 * Tidak ada lagi ulasan tertulis legacy (book_reviews).
 */
class BookDetailViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val bookRepository = BookRepository(apiService)
    private val borrowingRepository = BorrowingRepository(apiService)
    private val socialRepository = SocialRepository(apiService)

    // ==================== BUKU SAYA (COLLECTION) ====================

    private val _collectionStatus = MutableStateFlow<String?>(null)
    val collectionStatus: StateFlow<String?> = _collectionStatus.asStateFlow()

    private val _collectionFavorite = MutableStateFlow(false)
    val collectionFavorite: StateFlow<Boolean> = _collectionFavorite.asStateFlow()

    private val _collectionBusy = MutableStateFlow(false)
    val collectionBusy: StateFlow<Boolean> = _collectionBusy.asStateFlow()

    private val _collectionMessage = MutableStateFlow<String?>(null)
    val collectionMessage: StateFlow<String?> = _collectionMessage.asStateFlow()

    // ==================== BUKU TERKAIT ====================

    private val _relatedBooks = MutableStateFlow<List<BookResponse>>(emptyList())
    val relatedBooks: StateFlow<List<BookResponse>> = _relatedBooks.asStateFlow()

    private val _authorWorks = MutableStateFlow<List<BookResponse>>(emptyList())
    val authorWorks: StateFlow<List<BookResponse>> = _authorWorks.asStateFlow()

    // ==================== PROFIL PEMBACA (PEEK SHEET) ====================

    private val _profilePeek = MutableStateFlow<SocialProfileResponse?>(null)
    val profilePeek: StateFlow<SocialProfileResponse?> = _profilePeek.asStateFlow()

    private val _profilePeekLoading = MutableStateFlow(false)
    val profilePeekLoading: StateFlow<Boolean> = _profilePeekLoading.asStateFlow()

    // Username sosial milik pengguna (untuk label "Komentar sebagai @username")
    private val _myUsername = MutableStateFlow<String?>(null)
    val myUsername: StateFlow<String?> = _myUsername.asStateFlow()

    // Foto profil pengguna — dipakai avatar komentar agar langsung ikut berubah.
    private val _myAvatarUrl = MutableStateFlow<String?>(null)
    val myAvatarUrl: StateFlow<String?> = _myAvatarUrl.asStateFlow()

    private val _myUserId = MutableStateFlow<Int?>(null)
    val myUserId: StateFlow<Int?> = _myUserId.asStateFlow()

    fun loadMyUsername() {
        viewModelScope.launch {
            socialRepository.getMyProfile()
                .onSuccess {
                    _myUsername.value = it.username
                    _myAvatarUrl.value = it.avatarUrl
                    _myUserId.value = it.userId
                }
        }
    }

    fun loadProfilePeek(username: String?) {
        _profilePeek.value = null
        if (username.isNullOrBlank()) return
        viewModelScope.launch {
            _profilePeekLoading.value = true
            socialRepository.getProfile(username)
                .onSuccess { _profilePeek.value = it }
            _profilePeekLoading.value = false
        }
    }

    fun clearProfilePeek() {
        _profilePeek.value = null
    }

    // ==================== BOOK DETAIL ====================

    private val _book = MutableStateFlow<BookResponse?>(null)
    val book: StateFlow<BookResponse?> = _book.asStateFlow()

    /**
     * Rincian eksemplar dari backend: rekap per rak + satu baris per unit
     * (status + lokasi rak) untuk sheet Ketersediaan.
     */
    private val _copiesAvailability = MutableStateFlow<CopyAvailability?>(null)
    val copiesAvailability: StateFlow<CopyAvailability?> = _copiesAvailability.asStateFlow()

    private val _hasActiveBorrowing = MutableStateFlow(false)
    val hasActiveBorrowing: StateFlow<Boolean> = _hasActiveBorrowing.asStateFlow()

    // ==================== FAVORITE ====================

    private val _isFavorited = MutableStateFlow(false)
    val isFavorited: StateFlow<Boolean> = _isFavorited.asStateFlow()

    // ==================== UI STATE ====================

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    // ==================== BORROW STATE ====================

    private val _isBorrowing = MutableStateFlow(false)
    val isBorrowing: StateFlow<Boolean> = _isBorrowing.asStateFlow()

    private val _borrowSuccess = MutableStateFlow<String?>(null)
    val borrowSuccess: StateFlow<String?> = _borrowSuccess.asStateFlow()

    private val _borrowError = MutableStateFlow<String?>(null)
    val borrowError: StateFlow<String?> = _borrowError.asStateFlow()

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _reviewError = MutableStateFlow<String?>(null)
    val reviewError: StateFlow<String?> = _reviewError.asStateFlow()

    private val _reviewSuccess = MutableStateFlow<String?>(null)
    val reviewSuccess: StateFlow<String?> = _reviewSuccess.asStateFlow()

    private var currentBookId: Int = 0

    // ==================== ACTIONS ====================

    /**
     * Load book detail
     */
    fun loadBookDetail(bookId: Int) {
        currentBookId = bookId
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null

            val result = bookRepository.getBookDetail(bookId)
            result.onSuccess { detail ->
                _book.value = detail.book
                _copiesAvailability.value = detail.copiesAvailability
                _hasActiveBorrowing.value = detail.hasActiveBorrowing
                _isFavorited.value = detail.isFavorited
                loadRelated(detail.book)
                loadCollectionEntry(bookId)
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isLoading.value = false
        }
    }

    /**
     * Buku serupa (kategori sama) + karya lain dari penulis yang sama.
     */
    private fun loadRelated(book: BookResponse) {
        viewModelScope.launch {
            val categoryId = book.categoryId ?: book.category?.id
            if (categoryId != null) {
                bookRepository.getBooksByCategory(categoryId, perPage = 12, page = 1)
                    .onSuccess { (items, _) ->
                        _relatedBooks.value = items.filter { it.id != book.id }.take(8)
                    }
            }
            if (book.author.isNotBlank()) {
                bookRepository.searchBooks(query = book.author, perPage = 12, page = 1)
                    .onSuccess { (items, _) ->
                        _authorWorks.value = items
                            .filter { it.id != book.id && it.author.equals(book.author, ignoreCase = true) }
                            .take(8)
                    }
            }
        }
    }

    /**
     * Ambil status "Buku Saya" untuk buku ini dari koleksi member.
     * Backend belum punya endpoint per-buku, jadi kita telusuri beberapa halaman.
     */
    fun loadCollectionEntry(bookId: Int) {
        viewModelScope.launch {
            var page = 1
            var found: CollectionEntryResponse? = null
            while (page <= 5 && found == null) {
                val result = socialRepository.collection(page = page)
                val (items, pagination) = result.getOrNull() ?: break
                found = items.firstOrNull { it.book?.id == bookId }
                val lastPage = pagination?.lastPage ?: 1
                if (page >= lastPage) break
                page += 1
            }
            _collectionStatus.value = found?.status
            _collectionFavorite.value = found?.isFavorite ?: false
        }
    }

    /**
     * Set status bacaan buku ini (upsert koleksi).
     */
    fun setCollectionStatus(status: String) {
        if (currentBookId <= 0 || _collectionBusy.value) return
        viewModelScope.launch {
            _collectionBusy.value = true
            socialRepository.upsertCollection(currentBookId, status, _collectionFavorite.value)
                .onSuccess { response ->
                    _collectionStatus.value = response.entry.status
                    _collectionFavorite.value = response.entry.isFavorite
                    _collectionMessage.value = "Status bacaan diperbarui"
                }
                .onFailure { exception ->
                    _collectionMessage.value = exception.message
                        ?: "Fitur ini hanya untuk anggota perpustakaan aktif."
                }
            _collectionBusy.value = false
        }
    }

    /**
     * Tandai / lepas favorit. Wajib sudah ada status bacaan.
     */
    fun toggleCollectionFavorite() {
        val status = _collectionStatus.value ?: return
        if (currentBookId <= 0 || _collectionBusy.value) return
        val next = !_collectionFavorite.value
        viewModelScope.launch {
            _collectionBusy.value = true
            socialRepository.upsertCollection(currentBookId, status, next)
                .onSuccess { response ->
                    _collectionFavorite.value = response.entry.isFavorite
                    _collectionMessage.value =
                        if (next) "Ditandai sebagai favorit" else "Favorit dihapus"
                }
                .onFailure { exception ->
                    _collectionMessage.value = exception.message
                }
            _collectionBusy.value = false
        }
    }

    /**
     * Hapus buku ini dari koleksi "Buku Saya".
     */
    fun removeFromCollection() {
        if (currentBookId <= 0 || _collectionBusy.value) return
        viewModelScope.launch {
            _collectionBusy.value = true
            socialRepository.deleteCollection(currentBookId)
                .onSuccess {
                    _collectionStatus.value = null
                    _collectionFavorite.value = false
                    _collectionMessage.value = "Dihapus dari Buku Saya"
                }
                .onFailure { exception ->
                    _collectionMessage.value = exception.message
                }
            _collectionBusy.value = false
        }
    }

    fun clearCollectionMessage() {
        _collectionMessage.value = null
    }

    // ==================== FAVORITE ====================

    /**
     * Toggle favorite on current book
     */
    fun toggleFavorite() {
        if (currentBookId <= 0) return
        viewModelScope.launch {
            val result = bookRepository.toggleFavorite(currentBookId)
            result.onSuccess { response ->
                _isFavorited.value = response.isFavorited
                _reviewSuccess.value = if (response.isFavorited)
                    "Buku ditambahkan ke favorit"
                else
                    "Buku dihapus dari favorit"
            }.onFailure { exception ->
                _reviewError.value = exception.message
            }
        }
    }
    // ==================== BORROW ====================

    /**
     * Request to borrow the current book.
     * Creates a pending borrowing that staff must confirm.
     */
    fun requestBorrow() {
        if (currentBookId <= 0) return
        viewModelScope.launch {
            _isBorrowing.value = true
            _borrowError.value = null

            val result = borrowingRepository.requestBorrow(currentBookId)
            result.onSuccess { response ->
                _borrowSuccess.value = response.message
                    ?: "Permintaan peminjaman berhasil diajukan! Silakan tunjukkan ke petugas untuk konfirmasi."
                _hasActiveBorrowing.value = true
                // Refresh book detail to update available stock
                loadBookDetail(currentBookId)
            }.onFailure { exception ->
                _borrowError.value = exception.message
            }

            _isBorrowing.value = false
        }
    }

    fun clearBorrowSuccess() {
        _borrowSuccess.value = null
    }

    /**
     * Muat ulang detail + koleksi setelah aksi yang mengubah data.
     */
    fun reloadAfterMutation() {
        if (currentBookId > 0) loadCollectionEntry(currentBookId)
    }

    fun clearBorrowError() {
        _borrowError.value = null
    }

    fun clearReviewSuccess() {
        _reviewSuccess.value = null
    }

    fun clearReviewError() {
        _reviewError.value = null
    }

    fun clearError() {
        _error.value = null
    }

    /**
     * Refresh book detail
     */
    fun refresh() {
        if (currentBookId > 0) {
            loadBookDetail(currentBookId)
        }
    }
}
