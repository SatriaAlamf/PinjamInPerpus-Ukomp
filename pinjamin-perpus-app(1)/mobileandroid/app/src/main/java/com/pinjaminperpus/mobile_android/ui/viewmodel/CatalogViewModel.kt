package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.*
import com.pinjaminperpus.mobile_android.data.repository.BookRepository
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatalogFilters
import com.pinjaminperpus.mobile_android.ui.screens.catalog.catalogtheme.CatalogSort
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch

/**
 * CatalogViewModel - manages catalog screen state
 * Equivalent to web-staff catalog page logic with bookService + categoryService
 *
 * Handles:
 * - Category list and filtering
 * - Book search with debounce
 * - Book list with pagination
 * - Sort and filter options
 * - Favorite books filter
 */
class CatalogViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val bookRepository = BookRepository(apiService)
    private val socialRepository = com.pinjaminperpus.mobile_android.data.repository.SocialRepository(apiService)
    private val catalogRepository =
        com.pinjaminperpus.mobile_android.data.repository.CatalogRepository(apiService)

    // ==================== CATEGORIES ====================

    private val _categories = MutableStateFlow<List<CategoryResponse>>(emptyList())
    val categories: StateFlow<List<CategoryResponse>> = _categories.asStateFlow()

    private val _selectedCategoryId = MutableStateFlow<Int?>(null)
    val selectedCategoryId: StateFlow<Int?> = _selectedCategoryId.asStateFlow()

    // ==================== BOOKS ====================

    private val _books = MutableStateFlow<List<BookResponse>>(emptyList())
    val books: StateFlow<List<BookResponse>> = _books.asStateFlow()

    // Jelajah: hasil pembaca untuk query aktif
    private val _readers = MutableStateFlow<List<com.pinjaminperpus.mobile_android.data.remote.response.SocialUserSummaryResponse>>(emptyList())
    val readers: StateFlow<List<com.pinjaminperpus.mobile_android.data.remote.response.SocialUserSummaryResponse>> = _readers.asStateFlow()

    private val _pagination = MutableStateFlow<PaginationInfo?>(null)
    val pagination: StateFlow<PaginationInfo?> = _pagination.asStateFlow()

    // ==================== SEARCH & FILTER ====================

    private val _searchQuery = MutableStateFlow("")
    val searchQuery: StateFlow<String> = _searchQuery.asStateFlow()

    private val _selectedFilter = MutableStateFlow("Semua")
    val selectedFilter: StateFlow<String> = _selectedFilter.asStateFlow()

    private val _sortBy = MutableStateFlow("title")
    val sortBy: StateFlow<String> = _sortBy.asStateFlow()

    private val _sortOrder = MutableStateFlow("asc")
    val sortOrder: StateFlow<String> = _sortOrder.asStateFlow()

    // ==================== FAVORITES ====================

    private val _favoriteIds = MutableStateFlow<Set<Int>>(emptySet())
    val favoriteIds: StateFlow<Set<Int>> = _favoriteIds.asStateFlow()

    // ==================== UI STATE ====================

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _isLoadingMore = MutableStateFlow(false)
    val isLoadingMore: StateFlow<Boolean> = _isLoadingMore.asStateFlow()

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _totalBooks = MutableStateFlow(0)
    val totalBooks: StateFlow<Int> = _totalBooks.asStateFlow()

    // ==================== STATE KATALOG BARU ====================

    /** Filter lanjutan (kategori, ketersediaan, bahasa, tahun, halaman, penulis, penerbit). */
    private val _filters = MutableStateFlow(CatalogFilters())
    val filters: StateFlow<CatalogFilters> = _filters.asStateFlow()

    /** Urutan aktif — setiap opsi memetakan ke `sort_by`/`sort_order` backend. */
    private val _sort = MutableStateFlow(CatalogSort.RELEVANCE)
    val sort: StateFlow<CatalogSort> = _sort.asStateFlow()

    /** true = tampilan grid, false = tampilan list. */
    private val _gridView = MutableStateFlow(true)
    val gridView: StateFlow<Boolean> = _gridView.asStateFlow()

    /** Pilihan bahasa diambil dari data nyata yang sedang dimuat. */
    private val _languages = MutableStateFlow<List<String>>(emptyList())
    val languages: StateFlow<List<String>> = _languages.asStateFlow()

    // Rak Discovery (frame "Katalog — Discovery")
    private val _newArrivals = MutableStateFlow<List<BookResponse>>(emptyList())
    val newArrivals: StateFlow<List<BookResponse>> = _newArrivals.asStateFlow()

    private val _topRated = MutableStateFlow<List<BookResponse>>(emptyList())
    val topRated: StateFlow<List<BookResponse>> = _topRated.asStateFlow()

    private val _collections = MutableStateFlow<List<ReadingListResponse>>(emptyList())
    val collections: StateFlow<List<ReadingListResponse>> = _collections.asStateFlow()

    private val _discoveryLoading = MutableStateFlow(true)
    val discoveryLoading: StateFlow<Boolean> = _discoveryLoading.asStateFlow()

    /**
     * Rak khusus yang dibuka dari Beranda. `null` = katalog biasa.
     * `for-you` memakai endpoint rekomendasi nyata (`mobile/catalog/recommendations`),
     * bukan sortir biasa, karena isinya sudah dipilihkan backend.
     */
    private val _feedMode = MutableStateFlow<String?>(null)
    val feedMode: StateFlow<String?> = _feedMode.asStateFlow()

    private var searchJob: Job? = null
    private var currentPage = 1

    init {
        loadCategories()
        loadBooks()
        loadFavoriteIds()
        loadDiscovery()
    }

    /**
     * Rak Discovery: buku terbaru, rating tertinggi, dan koleksi tematik publik.
     * Semua memakai endpoint yang sudah ada.
     */
    fun loadDiscovery() {
        viewModelScope.launch {
            _discoveryLoading.value = true

            bookRepository.getAllBooks(sortBy = "created_at", sortOrder = "desc", perPage = 8, page = 1)
                .onSuccess { (items, _) -> _newArrivals.value = items }

            bookRepository.getAllBooks(sortBy = "rating", sortOrder = "desc", perPage = 8, page = 1)
                .onSuccess { (items, _) ->
                    _topRated.value = items.filter { it.effectiveRating > 0f }.ifEmpty { items }
                }

            socialRepository.discoverLists(page = 1)
                .onSuccess { (lists, _) -> _collections.value = lists }

            _discoveryLoading.value = false
        }
    }

    fun setFilters(newFilters: CatalogFilters) {
        _filters.value = newFilters
        _selectedCategoryId.value = newFilters.categoryId
        currentPage = 1
        loadBooks()
    }

    fun clearFilters() {
        setFilters(CatalogFilters())
    }

    fun setSortOption(option: CatalogSort) {
        _sort.value = option
        _sortBy.value = option.sortBy ?: "relevance"
        _sortOrder.value = option.sortOrder
        currentPage = 1
        loadBooks()
    }

    fun setGridView(grid: Boolean) {
        _gridView.value = grid
    }

    // ==================== ACTIONS ====================

    /**
     * Load categories from API
     */
    fun loadCategories() {
        viewModelScope.launch {
            val result = bookRepository.getCategories()
            result.onSuccess { categoryList ->
                _categories.value = categoryList
            }
        }
    }

    /**
     * Set search query with debounce
     */
    fun setSearchQuery(query: String) {
        _searchQuery.value = query
        searchJob?.cancel()
        searchJob = viewModelScope.launch {
            delay(400) // debounce 400ms
            currentPage = 1
            loadBooks()
            loadReaders(query)
        }
    }

    /**
     * Jelajah: hasil pembaca untuk query aktif (profil publik).
     */
    private fun loadReaders(query: String) {
        if (query.isBlank() || query.length < 2) {
            _readers.value = emptyList()
            return
        }

        viewModelScope.launch {
            socialRepository.searchUsers(query, page = 1)
                .onSuccess { (readers, _) ->
                    _readers.value = readers
                }
                .onFailure {
                    _readers.value = emptyList()
                }
        }
    }

    /**
     * Set selected category filter. Nama kategori ikut disimpan supaya chip filter aktif bisa
     * menampilkan label yang benar.
     */
    fun setSelectedCategory(categoryId: Int?, categoryName: String? = null) {
        _selectedCategoryId.value = categoryId
        _filters.value = _filters.value.copy(categoryId = categoryId, categoryName = categoryName)
        currentPage = 1
        loadBooks()
    }

    /**
     * Set availability filter
     */
    fun setFilter(filter: String) {
        _selectedFilter.value = filter
        currentPage = 1
        if (filter == "Favorit") {
            loadFavoriteBooks()
        } else {
            loadBooks()
        }
    }

    /**
     * Set sort option
     */
    fun setSortBy(sortBy: String, sortOrder: String = "asc") {
        _sortBy.value = sortBy
        _sortOrder.value = sortOrder
        currentPage = 1
        loadBooks()
    }

    /**
     * Load next page of books
     */
    fun loadMore() {
        // Rak rekomendasi dikirim sekaligus oleh backend, tidak berhalaman.
        if (_feedMode.value == "for-you") return
        val paginationInfo = _pagination.value ?: return
        if (currentPage >= paginationInfo.lastPage) return
        if (_isLoadingMore.value) return

        currentPage++
        viewModelScope.launch {
            _isLoadingMore.value = true
            if (_selectedFilter.value == "Favorit") {
                val result = bookRepository.getFavoriteBooks(perPage = 20, page = currentPage)
                result.onSuccess { (newBooks, newPagination) ->
                    _books.value = _books.value + newBooks
                    _pagination.value = newPagination
                }
            } else {
                val result = fetchBooks(page = currentPage)
                result.onSuccess { (newBooks, newPagination) ->
                    _books.value = _books.value + newBooks
                    _pagination.value = newPagination
                }
            }
            _isLoadingMore.value = false
        }
    }

    /**
     * Buka rak "Pilihan Untukmu": memakai rekomendasi backend apa adanya.
     */
    fun openForYou(limit: Int = 30) {
        _feedMode.value = "for-you"
        currentPage = 1
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null
            catalogRepository.getRecommendations(limit = limit)
                .onSuccess { items ->
                    _books.value = items
                    _pagination.value = null
                    _totalBooks.value = items.size
                    _languages.value = items.mapNotNull { it.language?.takeIf { l -> l.isNotBlank() } }
                        .distinct()
                        .sorted()
                }
                .onFailure { exception ->
                    _error.value = exception.message
                    _books.value = emptyList()
                    _totalBooks.value = 0
                }
            _isLoading.value = false
        }
    }

    /** Keluar dari rak khusus dan kembali ke katalog biasa. */
    fun closeFeedMode() {
        if (_feedMode.value == null) return
        _feedMode.value = null
        currentPage = 1
        loadBooks()
    }

    /**
     * Refresh all data
     */
    fun refresh() {
        currentPage = 1
        loadCategories()
        loadDiscovery()
        if (_feedMode.value == "for-you") openForYou() else loadBooks()
    }

    /**
     * Main book loading function
     */
    private fun loadBooks() {
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null

            val result = fetchBooks(page = 1)
            result.onSuccess { (bookList, paginationInfo) ->
                _books.value = bookList
                _pagination.value = paginationInfo
                _totalBooks.value = paginationInfo?.total ?: bookList.size
                // Pilihan bahasa mengikuti data nyata
                _languages.value = bookList.mapNotNull { it.language?.takeIf { l -> l.isNotBlank() } }
                    .distinct()
                    .sorted()
            }.onFailure { exception ->
                _error.value = exception.message
                _books.value = emptyList()
                _totalBooks.value = 0
            }

            _isLoading.value = false
        }
    }

    /**
     * Fetch books from API based on current filters
     */
    private suspend fun fetchBooks(page: Int): Result<Pair<List<BookResponse>, PaginationInfo?>> {
        val query = _searchQuery.value.trim()
        val filters = _filters.value
        val sort = _sort.value

        val sortBy = sort.sortBy
        val sortOrder = sort.sortOrder

        if (_selectedFilter.value == "Favorit") {
            return bookRepository.getFavoriteBooks(perPage = 20, page = page)
        }

        return if (query.length >= 2) {
            bookRepository.searchBooks(
                query = query,
                categoryId = filters.categoryId,
                available = filters.availableOnly.takeIf { it },
                language = filters.language,
                yearFrom = filters.yearFrom,
                yearTo = filters.yearTo,
                pagesMin = filters.pagesMin,
                pagesMax = filters.pagesMax,
                author = filters.author,
                publisher = filters.publisher,
                sortBy = sortBy,
                sortOrder = sortOrder,
                perPage = 20,
                page = page
            )
        } else {
            bookRepository.getAllBooks(
                categoryId = filters.categoryId,
                available = filters.availableOnly.takeIf { it },
                language = filters.language,
                yearFrom = filters.yearFrom,
                yearTo = filters.yearTo,
                pagesMin = filters.pagesMin,
                pagesMax = filters.pagesMax,
                author = filters.author,
                publisher = filters.publisher,
                sortBy = sortBy,
                sortOrder = sortOrder,
                perPage = 20,
                page = page
            )
        }
    }

    fun clearError() {
        _error.value = null
    }

    // ==================== FAVORITES ====================

    /**
     * Load all favorite book IDs for the current user
     */
    fun loadFavoriteIds() {
        viewModelScope.launch {
            val result = bookRepository.getFavoriteIds()
            result.onSuccess { ids ->
                _favoriteIds.value = ids.toSet()
            }
        }
    }

    /**
     * Load favorite books (when "Favorit" filter is selected)
     */
    private fun loadFavoriteBooks() {
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null

            val result = bookRepository.getFavoriteBooks(perPage = 20, page = 1)
            result.onSuccess { (bookList, paginationInfo) ->
                _books.value = bookList
                _pagination.value = paginationInfo
                _totalBooks.value = paginationInfo?.total ?: bookList.size
            }.onFailure { exception ->
                _error.value = exception.message
                _books.value = emptyList()
                _totalBooks.value = 0
            }

            _isLoading.value = false
        }
    }

    /**
     * Toggle favorite from catalog (optimistic update)
     */
    fun toggleFavorite(bookId: Int) {
        // Optimistic update
        val currentIds = _favoriteIds.value.toMutableSet()
        val wasFavorited = currentIds.contains(bookId)
        if (wasFavorited) currentIds.remove(bookId) else currentIds.add(bookId)
        _favoriteIds.value = currentIds

        viewModelScope.launch {
            val result = bookRepository.toggleFavorite(bookId)
            result.onSuccess { response ->
                val updatedIds = _favoriteIds.value.toMutableSet()
                if (response.isFavorited) updatedIds.add(bookId) else updatedIds.remove(bookId)
                _favoriteIds.value = updatedIds
                // If we're in Favorit filter and unfavorited, remove from list
                if (_selectedFilter.value == "Favorit" && !response.isFavorited) {
                    _books.value = _books.value.filter { it.id != bookId }
                    _totalBooks.value = (_totalBooks.value - 1).coerceAtLeast(0)
                }
            }.onFailure {
                // Revert optimistic update
                val revertIds = _favoriteIds.value.toMutableSet()
                if (wasFavorited) revertIds.add(bookId) else revertIds.remove(bookId)
                _favoriteIds.value = revertIds
            }
        }
    }
}
