package com.pinjaminperpus.mobile_android.data.repository

import com.pinjaminperpus.mobile_android.data.remote.ApiService
import com.pinjaminperpus.mobile_android.data.remote.response.DeviceTokenRequest
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationPreferenceRequest
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationPreferenceResponse
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse
import com.pinjaminperpus.mobile_android.data.remote.response.PaginationInfo
import com.pinjaminperpus.mobile_android.data.remote.response.UnreadCountResponse

/**
 * Notification Repository - handles all notification operations for mobile member.
 * Equivalent to web-staff notificationService.ts
 *
 * Covers:
 * - Get paginated notifications
 * - Get unread count
 * - Mark as read (single + all)
 * - Delete notifications
 * - Clear read notifications
 * - FCM token management
 */
class NotificationRepository(
    private val apiService: ApiService
) {

    /**
     * Get member's notifications with optional filters
     * GET /api/mobile/notifications
     */
    suspend fun getNotifications(
        isRead: Boolean? = null,
        type: String? = null,
        category: String? = null,
        perPage: Int? = 20,
        page: Int? = 1
    ): Result<Pair<List<NotificationResponse>, PaginationInfo?>> {
        return try {
            val response = apiService.getNotifications(
                isRead = isRead,
                type = type,
                category = category,
                perPage = perPage,
                page = page
            )
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success) {
                    Result.success(Pair(body.data ?: emptyList(), body.pagination))
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat notifikasi"))
                }
            } else {
                val errorMsg = when (response.code()) {
                    401 -> "Silakan login terlebih dahulu"
                    else -> "Gagal memuat notifikasi: ${response.code()}"
                }
                Result.failure(Exception(errorMsg))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server: ${e.message}"))
        }
    }

    /**
     * Get unread notification count
     * GET /api/mobile/notifications/unread-count
     */
    suspend fun getUnreadCount(): Result<Int> {
        return getUnreadCounts().map { it.unreadCount }
    }

    /**
     * Jumlah belum dibaca per kategori (untuk badge navbar + chip).
     * GET /api/mobile/notifications/unread-count
     */
    suspend fun getUnreadCounts(): Result<UnreadCountResponse> {
        return try {
            val response = apiService.getUnreadNotificationCount()
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.success(UnreadCountResponse())
                }
            } else {
                Result.success(UnreadCountResponse())
            }
        } catch (e: Exception) {
            Result.success(UnreadCountResponse())
        }
    }

    /**
     * Mark a single notification as read
     * POST /api/mobile/notifications/{id}/read
     */
    suspend fun markAsRead(notificationId: Int): Result<NotificationResponse> {
        return try {
            val response = apiService.markNotificationAsRead(notificationId)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal menandai notifikasi"))
                }
            } else {
                Result.failure(Exception("Gagal menandai notifikasi: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Mark all notifications as read
     * POST /api/mobile/notifications/read-all
     */
    suspend fun markAllAsRead(category: String? = null): Result<Unit> {
        return try {
            val response = apiService.markAllNotificationsAsRead(category = category)
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal menandai semua notifikasi: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Delete a single notification
     * DELETE /api/mobile/notifications/{id}
     */
    suspend fun deleteNotification(notificationId: Int): Result<Unit> {
        return try {
            val response = apiService.deleteNotification(notificationId)
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal menghapus notifikasi: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Delete all read notifications
     * DELETE /api/mobile/notifications/clear-read
     */
    suspend fun clearReadNotifications(): Result<Unit> {
        return try {
            val response = apiService.clearReadNotifications()
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal membersihkan notifikasi: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== FCM TOKEN ====================

    /**
     * Register/update FCM token on backend
     * POST /api/member/fcm-token
     */
    suspend fun updateFcmToken(token: String): Result<Unit> {
        return try {
            val response = apiService.updateFcmToken(
                mapOf(
                    "fcm_token" to token,
                    "device_type" to "android"
                )
            )
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal memperbarui token FCM: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    /**
     * Remove FCM token from backend (on logout)
     * DELETE /api/member/fcm-token
     */
    suspend fun removeFcmToken(): Result<Unit> {
        return try {
            val response = apiService.removeFcmToken()
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal menghapus token FCM: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    // ==================== NOTIFICATION PREFERENCES ====================

    suspend fun getNotificationPreferences(): Result<NotificationPreferenceResponse> {
        return try {
            val response = apiService.getNotificationPreferences()
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memuat preferensi notifikasi"))
                }
            } else {
                Result.failure(Exception("Gagal memuat preferensi: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    suspend fun updateNotificationPreferences(request: NotificationPreferenceRequest): Result<NotificationPreferenceResponse> {
        return try {
            val response = apiService.updateNotificationPreferences(request)
            if (response.isSuccessful) {
                val body = response.body()
                if (body != null && body.success && body.data != null) {
                    Result.success(body.data)
                } else {
                    Result.failure(Exception(body?.message ?: "Gagal memperbarui preferensi"))
                }
            } else {
                Result.failure(Exception("Gagal memperbarui preferensi: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }

    suspend fun registerDeviceToken(token: String, deviceName: String? = null, appVersion: String? = null): Result<Unit> {
        return try {
            val response = apiService.registerDeviceToken(
                DeviceTokenRequest(
                    token = token,
                    platform = "android",
                    deviceName = deviceName,
                    appVersion = appVersion
                )
            )
            if (response.isSuccessful) {
                Result.success(Unit)
            } else {
                Result.failure(Exception("Gagal registrasi device token: ${response.code()}"))
            }
        } catch (e: Exception) {
            Result.failure(Exception("Tidak dapat terhubung ke server"))
        }
    }
}
