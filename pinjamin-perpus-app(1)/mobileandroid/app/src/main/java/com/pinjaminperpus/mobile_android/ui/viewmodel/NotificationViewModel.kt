package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import android.util.Log
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse
import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import com.pinjaminperpus.mobile_android.data.remote.response.UnreadCountResponse
import com.pinjaminperpus.mobile_android.data.repository.NotificationRepository
import com.pinjaminperpus.mobile_android.notification.FcmTokenManager
import com.pinjaminperpus.mobile_android.notification.NotificationHelper
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext

/**
 * NotificationViewModel — state halaman Notifikasi.
 *
 * Semua operasi memakai endpoint yang sudah ada:
 * - GET    mobile/notifications                (list + filter category/is_read)
 * - GET    mobile/notifications/unread-count   (badge total + per kategori)
 * - POST   mobile/notifications/{id}/read
 * - POST   mobile/notifications/read-all       (opsional kategori)
 * - DELETE mobile/notifications/{id}
 *
 * Aksi massal dijalankan sebagai rangkaian panggilan per-notifikasi karena
 * backend belum punya endpoint bulk delete / bulk read per id.
 */
class NotificationViewModel(application: Application) : AndroidViewModel(application) {

    companion object {
        private const val TAG = "NotificationVM"

        /** Jaring pengaman bila FCM tidak sampai; FCM tetap jalur utama. */
        private const val POLLING_INTERVAL_MS = 60_000L
        private const val BROADCAST_TOPIC = "all_members"
        private const val PAGE_SIZE = 20
    }

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val notificationRepository = NotificationRepository(apiService)
    private val notificationHelper = NotificationHelper(application.applicationContext)

    // ==================== DAFTAR NOTIFIKASI ====================

    private val _notifications = MutableStateFlow<List<NotificationResponse>>(emptyList())
    val notifications: StateFlow<List<NotificationResponse>> = _notifications.asStateFlow()

    private val _pagination = MutableStateFlow<PaginationInfo?>(null)
    val pagination: StateFlow<PaginationInfo?> = _pagination.asStateFlow()

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _isLoadingMore = MutableStateFlow(false)
    val isLoadingMore: StateFlow<Boolean> = _isLoadingMore.asStateFlow()

    private val _loadMoreError = MutableStateFlow<String?>(null)
    val loadMoreError: StateFlow<String?> = _loadMoreError.asStateFlow()

    // ==================== HITUNGAN BELUM DIBACA ====================

    private val _unreadCount = MutableStateFlow(0)
    val unreadCount: StateFlow<Int> = _unreadCount.asStateFlow()

    private val _unreadCounts = MutableStateFlow(UnreadCountResponse())
    val unreadCounts: StateFlow<UnreadCountResponse> = _unreadCounts.asStateFlow()

    // ==================== STATE UI ====================

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _successMessage = MutableStateFlow<String?>(null)
    val successMessage: StateFlow<String?> = _successMessage.asStateFlow()

    private val _isProcessing = MutableStateFlow(false)
    val isProcessing: StateFlow<Boolean> = _isProcessing.asStateFlow()

    // ==================== FILTER ====================

    private val _unreadOnly = MutableStateFlow(false)
    val unreadOnly: StateFlow<Boolean> = _unreadOnly.asStateFlow()

    private val _selectedFilter = MutableStateFlow<String?>(null)
    val selectedFilter: StateFlow<String?> = _selectedFilter.asStateFlow()

    private val _selectedCategory = MutableStateFlow<String?>(null)
    val selectedCategory: StateFlow<String?> = _selectedCategory.asStateFlow()

    // ==================== SOROTAN DARI PUSH ====================

    private val _highlightId = MutableStateFlow<Int?>(null)
    val highlightId: StateFlow<Int?> = _highlightId.asStateFlow()

    private var currentPage = 1
    private var pollingJob: Job? = null

    /** ID yang sudah ditampilkan sebagai notifikasi sistem, agar tidak dobel oleh polling. */
    private val shownPushNotificationIds = mutableSetOf<Int>()

    init {
        loadNotifications()
        loadUnreadCount()
        registerFcmToken()
        startPolling()
    }

    // ==================== FCM ====================

    private fun registerFcmToken() {
        viewModelScope.launch {
            try {
                FcmTokenManager.ensureTokenSynced(getApplication())
                FcmTokenManager.subscribeToTopic(BROADCAST_TOPIC)
                Log.d(TAG, "FCM token registered and subscribed to '$BROADCAST_TOPIC'")
            } catch (e: Exception) {
                Log.e(TAG, "Error registering FCM token", e)
            }
        }
    }

    // ==================== MUAT DATA ====================

    /** Muat halaman pertama (default) atau segarkan daftar. */
    fun loadNotifications(refresh: Boolean = true) {
        if (refresh) {
            currentPage = 1
        }

        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null
            _loadMoreError.value = null

            val result = notificationRepository.getNotifications(
                isRead = if (_unreadOnly.value) false else null,
                type = _selectedFilter.value,
                category = _selectedCategory.value,
                perPage = PAGE_SIZE,
                page = currentPage
            )

            result.onSuccess { (items, pagination) ->
                if (refresh || currentPage == 1) {
                    items.forEach { shownPushNotificationIds.add(it.id) }
                    _notifications.value = items
                } else {
                    _notifications.value = _notifications.value + items
                }
                _pagination.value = pagination
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isLoading.value = false
        }
    }

    /** Muat halaman berikutnya; kegagalan ditampilkan di footer, bukan layar penuh. */
    fun loadMore() {
        val pag = _pagination.value ?: return
        if (currentPage >= pag.lastPage) return
        if (_isLoadingMore.value || _isLoading.value) return

        val nextPage = currentPage + 1
        viewModelScope.launch {
            _isLoadingMore.value = true
            _loadMoreError.value = null

            val result = notificationRepository.getNotifications(
                isRead = if (_unreadOnly.value) false else null,
                type = _selectedFilter.value,
                category = _selectedCategory.value,
                perPage = PAGE_SIZE,
                page = nextPage
            )

            result.onSuccess { (items, pagination) ->
                currentPage = nextPage
                _notifications.value = _notifications.value + items
                _pagination.value = pagination
            }.onFailure { exception ->
                _loadMoreError.value = exception.message ?: "Gagal memuat notifikasi berikutnya"
            }

            _isLoadingMore.value = false
        }
    }

    /** Segarkan daftar + hitungan badge sekaligus (pull-to-refresh). */
    fun refresh() {
        loadNotifications(refresh = true)
        loadUnreadCount()
    }

    fun loadUnreadCount() {
        viewModelScope.launch {
            val result = notificationRepository.getUnreadCounts()
            result.onSuccess { counts ->
                _unreadCounts.value = counts
                _unreadCount.value = counts.unreadCount
            }
        }
    }

    // ==================== AKSI ====================

    fun markAsRead(notificationId: Int) {
        viewModelScope.launch {
            val result = notificationRepository.markAsRead(notificationId)
            result.onSuccess {
                _notifications.value = _notifications.value.map { notif ->
                    if (notif.id == notificationId) notif.copy(isRead = true) else notif
                }
                loadUnreadCount()
                // Pada filter "Belum dibaca" item ini tidak boleh tersisa di daftar.
                if (_unreadOnly.value) loadNotifications(refresh = true)
            }.onFailure { exception ->
                _error.value = exception.message
            }
        }
    }

    fun markAllAsRead() {
        viewModelScope.launch {
            _isProcessing.value = true

            val result = notificationRepository.markAllAsRead(category = _selectedCategory.value)
            result.onSuccess {
                _notifications.value = _notifications.value.map { it.copy(isRead = true) }
                _unreadCount.value = 0
                _unreadCounts.value = _unreadCounts.value.copy(
                    unreadCount = 0,
                    total = 0,
                    community = if (_selectedCategory.value == null || _selectedCategory.value == "community") 0 else _unreadCounts.value.community,
                    library = if (_selectedCategory.value == null || _selectedCategory.value == "library") 0 else _unreadCounts.value.library,
                    system = if (_selectedCategory.value == null || _selectedCategory.value == "system") 0 else _unreadCounts.value.system
                )
                _successMessage.value = "Semua notifikasi ditandai sudah dibaca"
                if (_unreadOnly.value) loadNotifications(refresh = true)
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isProcessing.value = false
        }
    }

    /** Tandai beberapa notifikasi terpilih sebagai dibaca (satu panggilan per id). */
    fun markSelectedAsRead(ids: Collection<Int>) {
        val targets = _notifications.value.filter { it.id in ids && !it.isRead }.map { it.id }
        if (targets.isEmpty()) {
            _successMessage.value = "Notifikasi terpilih sudah dibaca"
            return
        }

        viewModelScope.launch {
            _isProcessing.value = true

            var done = 0
            var failed = 0
            for (id in targets) {
                notificationRepository.markAsRead(id)
                    .onSuccess {
                        done++
                        _notifications.value = _notifications.value.map { notif ->
                            if (notif.id == id) notif.copy(isRead = true) else notif
                        }
                    }
                    .onFailure { failed++ }
            }

            loadUnreadCount()
            _isProcessing.value = false
            if (_unreadOnly.value) loadNotifications(refresh = true)

            _successMessage.value = when {
                failed == 0 -> "$done notifikasi ditandai sudah dibaca"
                done == 0 -> "Gagal menandai notifikasi. Periksa koneksi lalu coba lagi."
                else -> "$done notifikasi ditandai, $failed gagal"
            }
        }
    }

    fun deleteNotification(notificationId: Int) {
        viewModelScope.launch {
            val result = notificationRepository.deleteNotification(notificationId)
            result.onSuccess {
                _notifications.value = _notifications.value.filter { it.id != notificationId }
                loadUnreadCount()
                _successMessage.value = "Notifikasi dihapus"
            }.onFailure { exception ->
                _error.value = exception.message
            }
        }
    }

    /** Hapus beberapa notifikasi terpilih (satu panggilan per id). */
    fun deleteSelected(ids: Collection<Int>) {
        if (ids.isEmpty()) return

        viewModelScope.launch {
            _isProcessing.value = true

            var done = 0
            val removed = mutableSetOf<Int>()
            for (id in ids) {
                notificationRepository.deleteNotification(id).onSuccess {
                    done++
                    removed.add(id)
                }
            }

            if (removed.isNotEmpty()) {
                _notifications.value = _notifications.value.filter { it.id !in removed }
            }
            loadUnreadCount()
            _isProcessing.value = false

            _successMessage.value = if (done == ids.size) {
                "$done notifikasi dihapus"
            } else {
                "$done dari ${ids.size} notifikasi dihapus"
            }
        }
    }

    // ==================== FILTER ====================

    fun setUnreadOnly(enabled: Boolean) {
        if (_unreadOnly.value == enabled) return
        _unreadOnly.value = enabled
        loadNotifications(refresh = true)
    }

    fun setFilter(type: String?) {
        _selectedFilter.value = type
        loadNotifications(refresh = true)
    }

    fun setCategory(category: String?) {
        if (_selectedCategory.value == category) return
        _selectedCategory.value = category
        loadNotifications(refresh = true)
    }

    fun clearFilters() {
        _unreadOnly.value = false
        _selectedCategory.value = null
        loadNotifications(refresh = true)
    }

    // ==================== SOROTAN NOTIFIKASI DARI PUSH ====================

    /**
     * Dipanggil saat halaman dibuka dari notifikasi sistem: sorot kartu terkait
     * dan tandai sudah dibaca (bila belum).
     */
    fun focusNotification(notificationId: Int) {
        _highlightId.value = notificationId
        val target = _notifications.value.firstOrNull { it.id == notificationId }
        if (target != null && !target.isRead) {
            markAsRead(notificationId)
        }
    }

    fun clearHighlight() {
        _highlightId.value = null
    }

    // ==================== PESAN ====================

    fun clearError() {
        _error.value = null
    }

    fun clearSuccessMessage() {
        _successMessage.value = null
    }

    // ==================== POLLING ====================

    private fun startPolling() {
        pollingJob?.cancel()
        pollingJob = viewModelScope.launch {
            delay(POLLING_INTERVAL_MS)

            while (isActive) {
                pollForNewNotifications()
                delay(POLLING_INTERVAL_MS)
            }
        }
    }

    private suspend fun pollForNewNotifications() {
        val previousUnread = _unreadCount.value

        notificationRepository.getUnreadCount().onSuccess { newCount ->
            _unreadCount.value = newCount

            if (newCount > previousUnread) {
                notificationRepository.getNotifications(isRead = false, perPage = 5, page = 1)
                    .onSuccess { (newNotifications, _) ->
                        newNotifications.forEach { notification ->
                            if (notification.id !in shownPushNotificationIds) {
                                shownPushNotificationIds.add(notification.id)
                                // Tampilan tray memuat ikon dari jaringan: jangan di main thread.
                                withContext(Dispatchers.IO) {
                                    notificationHelper.showNotification(notification)
                                }
                            }
                        }

                        if (_notifications.value.isNotEmpty()) {
                            loadNotifications(refresh = true)
                        }
                    }
            }
        }
    }

    override fun onCleared() {
        super.onCleared()
        pollingJob?.cancel()
    }
}
