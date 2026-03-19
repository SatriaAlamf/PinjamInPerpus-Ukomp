package com.pinjaminperpus.mobile_android.ui.viewmodel

import android.app.Application
import android.util.Log
import androidx.lifecycle.AndroidViewModel
import androidx.lifecycle.viewModelScope
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse
import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import com.pinjaminperpus.mobile_android.data.repository.NotificationRepository
import com.pinjaminperpus.mobile_android.notification.FcmTokenManager
import com.pinjaminperpus.mobile_android.notification.NotificationHelper
import kotlinx.coroutines.Job
import kotlinx.coroutines.delay
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.isActive
import kotlinx.coroutines.launch

/**
 * NotificationViewModel - manages notification state for NotificationScreen.
 * Integrates with Firebase Cloud Messaging (FCM) for real-time push notifications.
 *
 * Handles:
 * - FCM token registration + topic subscription
 * - Notification list (paginated)
 * - Unread count (for badge)
 * - Mark as read (single + all)
 * - Delete notification
 * - Clear read notifications
 * - Fallback polling for new notifications (every 60s instead of 30s with FCM)
 */
class NotificationViewModel(application: Application) : AndroidViewModel(application) {

    companion object {
        private const val TAG = "NotificationVM"
        // Longer polling interval since FCM handles real-time; this is just a safety net
        private const val POLLING_INTERVAL_MS = 60_000L
        private const val BROADCAST_TOPIC = "all_members"
    }

    private val authPreferences = AuthPreferences(application.applicationContext)
    private val apiService = ApiConfig.provideApiService(authPreferences)
    private val notificationRepository = NotificationRepository(apiService)
    private val notificationHelper = NotificationHelper(application.applicationContext)

    // ==================== NOTIFICATION LIST ====================

    private val _notifications = MutableStateFlow<List<NotificationResponse>>(emptyList())
    val notifications: StateFlow<List<NotificationResponse>> = _notifications.asStateFlow()

    private val _pagination = MutableStateFlow<PaginationInfo?>(null)
    val pagination: StateFlow<PaginationInfo?> = _pagination.asStateFlow()

    private val _isLoading = MutableStateFlow(false)
    val isLoading: StateFlow<Boolean> = _isLoading.asStateFlow()

    private val _isLoadingMore = MutableStateFlow(false)
    val isLoadingMore: StateFlow<Boolean> = _isLoadingMore.asStateFlow()

    // ==================== UNREAD COUNT ====================

    private val _unreadCount = MutableStateFlow(0)
    val unreadCount: StateFlow<Int> = _unreadCount.asStateFlow()

    // ==================== UI STATE ====================

    private val _error = MutableStateFlow<String?>(null)
    val error: StateFlow<String?> = _error.asStateFlow()

    private val _successMessage = MutableStateFlow<String?>(null)
    val successMessage: StateFlow<String?> = _successMessage.asStateFlow()

    private val _isProcessing = MutableStateFlow(false)
    val isProcessing: StateFlow<Boolean> = _isProcessing.asStateFlow()

    // ==================== FILTER STATE ====================

    private val _selectedFilter = MutableStateFlow<String?>(null)
    val selectedFilter: StateFlow<String?> = _selectedFilter.asStateFlow()

    private var currentPage = 1
    private var pollingJob: Job? = null

    // Track IDs of notifications we've already shown as push notifications
    private val shownPushNotificationIds = mutableSetOf<Int>()

    init {
        loadNotifications()
        loadUnreadCount()
        registerFcmToken()
        startPolling()
    }

    // ==================== FCM REGISTRATION ====================

    /**
     * Register FCM token with backend and subscribe to broadcast topic.
     * Called once on ViewModel init.
     */
    private fun registerFcmToken() {
        viewModelScope.launch {
            try {
                // Ensure FCM token is synced with backend
                FcmTokenManager.ensureTokenSynced(getApplication())

                // Subscribe to broadcast topic for all-member announcements
                FcmTokenManager.subscribeToTopic(BROADCAST_TOPIC)

                Log.d(TAG, "FCM token registered and subscribed to '$BROADCAST_TOPIC' topic")
            } catch (e: Exception) {
                Log.e(TAG, "Error registering FCM token", e)
            }
        }
    }

    // ==================== LOAD DATA ====================

    /**
     * Load notifications from API (first page / refresh)
     */
    fun loadNotifications(refresh: Boolean = true) {
        if (refresh) {
            currentPage = 1
        }

        viewModelScope.launch {
            _isLoading.value = true
            _error.value = null

            val result = notificationRepository.getNotifications(
                type = _selectedFilter.value,
                perPage = 20,
                page = currentPage
            )

            result.onSuccess { (notifications, pagination) ->
                if (refresh || currentPage == 1) {
                    // Mark existing notification IDs to avoid showing them as push
                    notifications.forEach { shownPushNotificationIds.add(it.id) }
                    _notifications.value = notifications
                } else {
                    _notifications.value = _notifications.value + notifications
                }
                _pagination.value = pagination
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isLoading.value = false
        }
    }

    /**
     * Load more notifications (next page)
     */
    fun loadMore() {
        val pag = _pagination.value ?: return
        if (currentPage >= pag.lastPage) return
        if (_isLoadingMore.value) return

        currentPage++
        viewModelScope.launch {
            _isLoadingMore.value = true

            val result = notificationRepository.getNotifications(
                type = _selectedFilter.value,
                perPage = 20,
                page = currentPage
            )

            result.onSuccess { (notifications, pagination) ->
                _notifications.value = _notifications.value + notifications
                _pagination.value = pagination
            }.onFailure {
                currentPage-- // Reset page on failure
            }

            _isLoadingMore.value = false
        }
    }

    /**
     * Load unread count for badge
     */
    fun loadUnreadCount() {
        viewModelScope.launch {
            val result = notificationRepository.getUnreadCount()
            result.onSuccess { count ->
                _unreadCount.value = count
            }
        }
    }

    // ==================== ACTIONS ====================

    /**
     * Mark a single notification as read
     */
    fun markAsRead(notificationId: Int) {
        viewModelScope.launch {
            val result = notificationRepository.markAsRead(notificationId)
            result.onSuccess { updatedNotification ->
                // Update the notification in the local list
                _notifications.value = _notifications.value.map { notif ->
                    if (notif.id == notificationId) notif.copy(isRead = true) else notif
                }
                // Decrease unread count
                if (_unreadCount.value > 0) {
                    _unreadCount.value -= 1
                }
            }.onFailure { exception ->
                _error.value = exception.message
            }
        }
    }

    /**
     * Mark all notifications as read
     */
    fun markAllAsRead() {
        viewModelScope.launch {
            _isProcessing.value = true

            val result = notificationRepository.markAllAsRead()
            result.onSuccess {
                // Update all local notifications to read
                _notifications.value = _notifications.value.map { it.copy(isRead = true) }
                _unreadCount.value = 0
                _successMessage.value = "Semua notifikasi ditandai sudah dibaca"
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isProcessing.value = false
        }
    }

    /**
     * Delete a notification
     */
    fun deleteNotification(notificationId: Int) {
        viewModelScope.launch {
            val wasUnread = _notifications.value.find { it.id == notificationId }?.isRead == false

            val result = notificationRepository.deleteNotification(notificationId)
            result.onSuccess {
                _notifications.value = _notifications.value.filter { it.id != notificationId }
                if (wasUnread && _unreadCount.value > 0) {
                    _unreadCount.value -= 1
                }
                _successMessage.value = "Notifikasi berhasil dihapus"
            }.onFailure { exception ->
                _error.value = exception.message
            }
        }
    }

    /**
     * Clear all read notifications
     */
    fun clearReadNotifications() {
        viewModelScope.launch {
            _isProcessing.value = true

            val result = notificationRepository.clearReadNotifications()
            result.onSuccess {
                _notifications.value = _notifications.value.filter { !it.isRead }
                _successMessage.value = "Notifikasi yang sudah dibaca berhasil dihapus"
            }.onFailure { exception ->
                _error.value = exception.message
            }

            _isProcessing.value = false
        }
    }

    /**
     * Set filter and reload
     */
    fun setFilter(type: String?) {
        _selectedFilter.value = type
        loadNotifications(refresh = true)
    }

    /**
     * Clear error message
     */
    fun clearError() {
        _error.value = null
    }

    /**
     * Clear success message
     */
    fun clearSuccessMessage() {
        _successMessage.value = null
    }

    // ==================== POLLING ====================

    /**
     * Start fallback polling for new notifications.
     * With FCM active, polling serves as a safety net (every 60s).
     * Without FCM, this ensures notifications still appear (graceful degradation).
     */
    private fun startPolling() {
        pollingJob?.cancel()
        pollingJob = viewModelScope.launch {
            // Initial delay
            delay(POLLING_INTERVAL_MS)

            while (isActive) {
                pollForNewNotifications()
                delay(POLLING_INTERVAL_MS)
            }
        }
    }

    /**
     * Poll for new notifications and trigger system push for new ones
     */
    private suspend fun pollForNewNotifications() {
        val previousUnread = _unreadCount.value

        // Fetch latest unread count
        val countResult = notificationRepository.getUnreadCount()
        countResult.onSuccess { newCount ->
            _unreadCount.value = newCount

            // If there are new unread notifications, fetch the latest ones
            if (newCount > previousUnread) {
                val result = notificationRepository.getNotifications(
                    isRead = false,
                    perPage = 5,
                    page = 1
                )
                result.onSuccess { (newNotifications, _) ->
                    newNotifications.forEach { notification ->
                        if (notification.id !in shownPushNotificationIds) {
                            shownPushNotificationIds.add(notification.id)
                            // Show system push notification
                            notificationHelper.showNotification(notification)
                        }
                    }

                    // Also refresh the main list if user is viewing notifications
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
