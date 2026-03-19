package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.*
import com.pinjaminperpus.mobile_android.data.repository.BookRepository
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

    // ==================== CATEGORIES ====================

    private val _categories = MutableStateFlow<List<CategoryResponse>>(emptyList())
    val categories: StateFlow<List<CategoryResponse>> = _categories.asStateFlow()

    private val _selectedCategoryId = MutableStateFlow<Int?>(null)
    val selectedCategoryId: StateFlow<Int?> = _selectedCategoryId.asStateFlow()

    // ==================== BOOKS ====================

    private val _books = MutableStateFlow<List<BookResponse>>(emptyList())
    val books: StateFlow<List<BookResponse>> = _books.asStateFlow()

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

    private var searchJob: Job? = null
    private var currentPage = 1

    init {
        loadCategories()
        loadBooks()
        loadFavoriteIds()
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
        }
    }

    /**
     * Set selected category filter
     */
    fun setSelectedCategory(categoryId: Int?) {
        _selectedCategoryId.value = categoryId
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
     * Refresh all data
     */
    fun refresh() {
        currentPage = 1
        loadCategories()
        loadBooks()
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
        val query = _searchQuery.value
        val categoryId = _selectedCategoryId.value
        val filter = _selectedFilter.value
        val sort = _sortBy.value
        val order = _sortOrder.value

        val availableFilter = when (filter) {
            "Tersedia" -> true
            else -> null
        }

        return if (query.isNotBlank() && query.length >= 2) {
            // Search mode
            bookRepository.searchBooks(
                query = query,
                categoryId = categoryId,
                available = availableFilter,
                sortBy = if (sort == "relevance") null else sort,
                sortOrder = order,
                perPage = 20,
                page = page
            )
        } else if (categoryId != null) {
            // Category mode
            bookRepository.getBooksByCategory(
                categoryId = categoryId,
                search = null,
                available = availableFilter,
                sortBy = sort,
                sortOrder = order,
                perPage = 20,
                page = page
            )
        } else {
            // All books - use search with empty-ish query or get all via public endpoint
            bookRepository.searchBooks(
                query = if (query.isBlank()) "  " else query, // backend needs min 2 chars
                categoryId = null,
                available = availableFilter,
                sortBy = sort,
                sortOrder = order,
                perPage = 20,
                page = page
            ).let { result ->
                if (result.isFailure) {
                    // Fallback: use public books endpoint
                    try {
                        val response = apiService.getBooks(
                            search = if (query.isBlank()) null else query,
                            categoryId = null,
                            page = page,
                            perPage = 20
                        )
                        if (response.isSuccessful) {
                            val body = response.body()
                            if (body != null && body.success) {
                                Result.success(Pair(body.data ?: emptyList(), body.pagination))
                            } else {
                                Result.failure(Exception("Gagal memuat buku"))
                            }
                        } else {
                            Result.failure(Exception("Gagal memuat buku"))
                        }
                    } catch (e: Exception) {
                        Result.failure(Exception("Tidak dapat terhubung ke server"))
                    }
                } else {
                    result
                }
            }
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
