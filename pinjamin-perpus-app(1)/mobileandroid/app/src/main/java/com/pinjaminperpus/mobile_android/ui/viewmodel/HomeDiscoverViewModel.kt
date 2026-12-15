package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.BookResponse
import com.pinjaminperpus.mobile_android.data.remote.response.CategoryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.SocialProfileResponse
import com.pinjaminperpus.mobile_android.data.repository.CatalogRepository
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

/**
 * Data Beranda. Semua bagian memakai endpoint yang sudah ada:
 *
 * - grid kategori  → `GET mobile/catalog/categories` (cover/icon/color/sort_order dari web-staff)
 * - Pilihan Untukmu → `GET mobile/catalog/recommendations`
 * - Baru Hadir di Rak → `GET mobile/catalog/new-arrivals`
 * - Sedang Banyak Diminati → `GET mobile/catalog/popular` (+ `borrowings_this_month`)
 * - Jelajahi Buku Lainnya → `GET mobile/catalog/books` (paginasi)
 * - header (avatar, notifikasi) → `GET mobile/social/profile/me`
 */
data class HomeDiscoverUiState(
    val loading: Boolean = true,
    val error: String? = null,
    val categories: List<CategoryResponse> = emptyList(),
    val forYou: List<BookResponse> = emptyList(),
    val newArrivals: List<BookResponse> = emptyList(),
    val popular: List<BookResponse> = emptyList(),
    val gallery: List<BookResponse> = emptyList(),
    val galleryPage: Int = 1,
    val galleryLastPage: Int = 1,
    val galleryLoading: Boolean = false,
    val galleryError: String? = null,
    val profile: SocialProfileResponse? = null,
    val message: String? = null
)

class HomeDiscoverViewModel(
    private val catalog: CatalogRepository,
    private val social: SocialRepository
) : ViewModel() {

    private val _state = MutableStateFlow(HomeDiscoverUiState())
    val state: StateFlow<HomeDiscoverUiState> = _state.asStateFlow()

    companion object {
        fun factory(application: Application): ViewModelProvider.Factory = viewModelFactory {
            initializer {
                val api = ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                HomeDiscoverViewModel(CatalogRepository(api), SocialRepository(api))
            }
        }
    }

    fun load() {
        viewModelScope.launch {
            _state.value = _state.value.copy(loading = true, error = null)

            val categoriesResult = catalog.getCategories()
            val forYouResult = catalog.getRecommendations(limit = 8)
            val newArrivalsResult = catalog.getNewArrivals(limit = 6)
            val popularResult = catalog.getPopular(limit = 5)
            val galleryResult = catalog.getAllBooks(page = 1, perPage = 12)
            val profileResult = social.getMyProfile()

            val failure = categoriesResult.exceptionOrNull()
                ?: forYouResult.exceptionOrNull()
                ?: newArrivalsResult.exceptionOrNull()
                ?: popularResult.exceptionOrNull()

            val gallery = galleryResult.getOrNull()

            _state.value = _state.value.copy(
                loading = false,
                error = failure?.message,
                categories = categoriesResult.getOrDefault(emptyList()),
                forYou = forYouResult.getOrDefault(emptyList()),
                newArrivals = newArrivalsResult.getOrDefault(emptyList()),
                popular = popularResult.getOrDefault(emptyList()),
                gallery = gallery?.first ?: emptyList(),
                galleryPage = 1,
                galleryLastPage = gallery?.second?.lastPage ?: 1,
                galleryError = galleryResult.exceptionOrNull()?.message,
                profile = profileResult.getOrNull() ?: _state.value.profile
            )
        }
    }

    fun loadMoreGallery() {
        val current = _state.value
        if (current.galleryLoading || current.galleryPage >= current.galleryLastPage) return

        viewModelScope.launch {
            _state.value = current.copy(galleryLoading = true)

            catalog.getAllBooks(page = current.galleryPage + 1, perPage = 12)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        galleryLoading = false,
                        gallery = _state.value.gallery + items,
                        galleryPage = current.galleryPage + 1,
                        galleryLastPage = pagination?.lastPage ?: current.galleryLastPage
                    )
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(
                        galleryLoading = false,
                        galleryError = error.message
                    )
                }
        }
    }

    /** Simpan buku ke Buku Saya dengan status nyata `want_to_read`. */
    fun saveToCollection(bookId: Int) {
        viewModelScope.launch {
            social.upsertCollection(bookId, "want_to_read", null)
                .onSuccess {
                    _state.value = _state.value.copy(message = "Buku disimpan ke Buku Saya")
                }
                .onFailure { error ->
                    _state.value = _state.value.copy(message = error.message)
                }
        }
    }

    fun clearMessage() {
        _state.value = _state.value.copy(message = null)
    }
}
