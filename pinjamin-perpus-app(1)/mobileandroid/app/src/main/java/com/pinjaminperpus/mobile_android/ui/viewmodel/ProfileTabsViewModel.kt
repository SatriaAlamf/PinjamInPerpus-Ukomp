package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelProvider
import androidx.lifecycle.viewModelScope
import androidx.lifecycle.viewmodel.initializer
import androidx.lifecycle.viewmodel.viewModelFactory
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.CollectionEntryResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ProfileRatingResponse
import com.pinjaminperpus.mobile_android.data.remote.response.ReadingListResponse
import com.pinjaminperpus.mobile_android.data.repository.SocialDataSource
import com.pinjaminperpus.mobile_android.data.repository.SocialRepository
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.launch

/**
 * State tab profil: Buku Saya + Rating milik pemilik profil.
 * `username = null` berarti profil sendiri (endpoint `me`).
 */
data class ProfileTabsUiState(
    val collectionLoading: Boolean = true,
    val collectionItems: List<CollectionEntryResponse> = emptyList(),
    val collectionPage: Int = 1,
    val collectionLastPage: Int = 1,
    val collectionError: String? = null,
    val collectionLocked: Boolean = false,
    val ratingsLoading: Boolean = true,
    val ratingsItems: List<ProfileRatingResponse> = emptyList(),
    val ratingsPage: Int = 1,
    val ratingsLastPage: Int = 1,
    val ratingsError: String? = null,
    val ratingsLocked: Boolean = false,
    val listsLoading: Boolean = true,
    val listsItems: List<ReadingListResponse> = emptyList(),
    val listsPage: Int = 1,
    val listsLastPage: Int = 1,
    val listsError: String? = null,
    val listsLocked: Boolean = false
)

class ProfileTabsViewModel(
    private val repository: SocialDataSource,
    private val username: String?
) : ViewModel() {

    private val _state = MutableStateFlow(ProfileTabsUiState())
    val state: StateFlow<ProfileTabsUiState> = _state.asStateFlow()

    private val effectiveUsername: String get() = username ?: "me"

    companion object {
        fun factory(username: String?, application: Application): ViewModelProvider.Factory =
            viewModelFactory {
                initializer {
                    ProfileTabsViewModel(
                        SocialRepository(
                            ApiConfig.provideApiService(AuthPreferences(application.applicationContext))
                        ),
                        username
                    )
                }
            }
    }

    fun load() {
        loadCollection()
        loadRatings()
        loadLists()
    }

    /**
     * Koleksi tematik (reading list). Profil sendiri memakai `GET mobile/social/lists`;
     * profil orang lain memakai `GET mobile/social/lists/discover` lalu disaring pemiliknya.
     */
    fun loadLists() {
        viewModelScope.launch {
            _state.value = _state.value.copy(listsLoading = true, listsError = null)

            val result = if (username == null) {
                repository.readingLists(page = 1)
            } else {
                repository.discoverLists(page = 1)
            }

            result
                .onSuccess { (items, pagination) ->
                    val filtered = if (username == null) {
                        items
                    } else {
                        items.filter { it.owner?.username.equals(username, ignoreCase = true) }
                    }
                    _state.value = _state.value.copy(
                        listsLoading = false,
                        listsItems = filtered,
                        listsPage = 1,
                        listsLastPage = pagination?.lastPage ?: 1,
                        listsLocked = false
                    )
                }
                .onFailure { error ->
                    val locked = error.message?.contains("privat", ignoreCase = true) == true
                    _state.value = _state.value.copy(
                        listsLoading = false,
                        listsError = error.message,
                        listsLocked = locked
                    )
                }
        }
    }

    fun loadMoreLists() {
        val current = _state.value
        if (current.listsPage >= current.listsLastPage || current.listsLoading) return

        viewModelScope.launch {
            repository.readingLists(page = current.listsPage + 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        listsItems = _state.value.listsItems + items,
                        listsPage = current.listsPage + 1,
                        listsLastPage = pagination?.lastPage ?: 1
                    )
                }
        }
    }

    fun loadCollection() {
        viewModelScope.launch {
            _state.value = _state.value.copy(collectionLoading = true, collectionError = null)

            repository.profileCollection(effectiveUsername, page = 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        collectionLoading = false,
                        collectionItems = items,
                        collectionPage = 1,
                        collectionLastPage = pagination?.lastPage ?: 1,
                        collectionLocked = false
                    )
                }
                .onFailure { error ->
                    val locked = error.message?.contains("privat", ignoreCase = true) == true
                    _state.value = _state.value.copy(
                        collectionLoading = false,
                        collectionError = error.message,
                        collectionLocked = locked
                    )
                }
        }
    }

    fun loadMoreCollection() {
        val current = _state.value
        if (current.collectionPage >= current.collectionLastPage || current.collectionLoading) return

        viewModelScope.launch {
            repository.profileCollection(effectiveUsername, page = current.collectionPage + 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        collectionItems = _state.value.collectionItems + items,
                        collectionPage = current.collectionPage + 1,
                        collectionLastPage = pagination?.lastPage ?: 1
                    )
                }
        }
    }

    fun loadRatings() {
        viewModelScope.launch {
            _state.value = _state.value.copy(ratingsLoading = true, ratingsError = null)

            repository.profileRatings(effectiveUsername, page = 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        ratingsLoading = false,
                        ratingsItems = items,
                        ratingsPage = 1,
                        ratingsLastPage = pagination?.lastPage ?: 1,
                        ratingsLocked = false
                    )
                }
                .onFailure { error ->
                    val locked = error.message?.contains("privat", ignoreCase = true) == true
                    _state.value = _state.value.copy(
                        ratingsLoading = false,
                        ratingsError = error.message,
                        ratingsLocked = locked
                    )
                }
        }
    }

    fun loadMoreRatings() {
        val current = _state.value
        if (current.ratingsPage >= current.ratingsLastPage || current.ratingsLoading) return

        viewModelScope.launch {
            repository.profileRatings(effectiveUsername, page = current.ratingsPage + 1)
                .onSuccess { (items, pagination) ->
                    _state.value = _state.value.copy(
                        ratingsItems = _state.value.ratingsItems + items,
                        ratingsPage = current.ratingsPage + 1,
                        ratingsLastPage = pagination?.lastPage ?: 1
                    )
                }
        }
    }
}
