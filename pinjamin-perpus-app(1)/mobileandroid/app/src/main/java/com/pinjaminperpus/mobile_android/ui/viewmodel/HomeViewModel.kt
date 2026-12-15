package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.*
import com.pinjaminperpus.mobile_android.data.repository.BookRepository
import kotlinx.coroutines.flow.*
import kotlinx.coroutines.launch

/**
 * HomeViewModel - manages home screen state with real API data
 * Equivalent to web-staff home page data fetching
 *
 * Handles:
 * - Banners
 * - Categories
 * - Popular books
 * - New arrivals
 * - Recommendations
 */
class HomeViewModel(application: Application) : AndroidViewModel(application) {

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val bookRepository = BookRepository(apiService)

    // ==================== DATA ====================

    private val _banners = MutableStateFlow<List<BannerResponse>>(emptyList())
    val banners: StateFlow<List<BannerResponse>> = _banners.asStateFlow()

    private val _categories = MutableStateFlow<List<CategoryResponse>>(emptyList())
    val categories: StateFlow<List<CategoryResponse>> = _categories.asStateFlow()

    private val _popularBooks = MutableStateFlow<List<BookResponse>>(emptyList())
    val popularBooks: StateFlow<List<BookResponse>> = _popularBooks.asStateFlow()

    private val _newArrivals = MutableStateFlow<List<BookResponse>>(emptyList())
    val newArrivals: StateFlow<List<BookResponse>> = _newArrivals.asStateFlow()

    private val _recommendations = MutableStateFlow<List<BookResponse>>(emptyList())
    val recommendations: StateFlow<List<BookResponse>> = _recommendations.asStateFlow()

    private val _memberStats = MutableStateFlow<MemberStatsResponse?>(null)
    val memberStats: StateFlow<MemberStatsResponse?> = _memberStats.asStateFlow()

    // ==================== BERANDA SOCIAL READING ====================

    private val _socialHome = MutableStateFlow<SocialHomeResponse?>(null)
    val socialHome: StateFlow<SocialHomeResponse?> = _socialHome.asStateFlow()

    // ==================== UI STATE ====================

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private var isInitialized = false

    // ==================== INIT ====================

    fun initIfNeeded() {
        if (!isInitialized) {
            isInitialized = true
            loadHomeData()
        }
    }

    // ==================== ACTIONS ====================

    /**
     * Load all home screen data from API
     * Equivalent to web-staff: homeService.getHomeData()
     */
    fun loadHomeData() {
        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null

            // Load home data (banners, categories, popular, new arrivals)
            val homeResult = bookRepository.getHomeData()
            homeResult.onSuccess { homeData ->
                _banners.value = homeData.banners
                _categories.value = homeData.categories
                _popularBooks.value = homeData.popularBooks
                _newArrivals.value = homeData.newArrivals
                _memberStats.value = homeData.memberStats
            }.onFailure { exception ->
                _error.value = exception.message
                // Try loading individual sections as fallback
                loadFallbackData()
            }

            // Load recommendations separately (may need auth)
            val recsResult = bookRepository.getRecommendations(10)
            recsResult.onSuccess { recs ->
                _recommendations.value = recs
            }

            // Beranda sosial (opsional; gagal dengan tenang untuk guest)
            bookRepository.getSocialHome().onSuccess { social ->
                _socialHome.value = social
            }

            _isLoading.value = false
        }
    }

    /**
     * Fallback: load individual sections if home endpoint fails
     */
    private suspend fun loadFallbackData() {
        // Try categories
        bookRepository.getCategories().onSuccess { cats ->
            _categories.value = cats
        }

        // Try popular books
        bookRepository.getPopularBooks(6).onSuccess { books ->
            _popularBooks.value = books
        }

        // Try new arrivals
        bookRepository.getNewArrivals(6).onSuccess { books ->
            _newArrivals.value = books
        }

        // Try banners
        bookRepository.getBanners().onSuccess { bannerList ->
            _banners.value = bannerList
        }

        // Clear error if we got some data
        if (_popularBooks.value.isNotEmpty() || _categories.value.isNotEmpty()) {
            _error.value = null
        }
    }

    /**
     * Refresh all home data
     */
    fun refresh() {
        loadHomeData()
    }

    fun clearError() {
        _error.value = null
    }
}
