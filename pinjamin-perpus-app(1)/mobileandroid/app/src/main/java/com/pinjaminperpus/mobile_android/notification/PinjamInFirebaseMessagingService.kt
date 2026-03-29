    package com.pinjaminperpus.mobile_android.notification

import android.util.Log
import com.google.firebase.messaging.FirebaseMessagingService
import com.google.firebase.messaging.RemoteMessage
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import com.pinjaminperpus.mobile_android.data.remote.response.NotificationResponse
import kotlinx.coroutines.CoroutineScope
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.SupervisorJob
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch

/**
 * Firebase Cloud Messaging Service
 *
 * Handles:
 * 1. onNewToken → saves token locally + sends to backend API
 * 2. onMessageReceived → parses data payload and shows system notification via NotificationHelper
 *
 * FCM payload structure expected from backend:
 * {
 *   "data": {
 *     "notification_id": "123",
 *     "title": "Pengingat Pengembalian",
 *     "message": "Buku X jatuh tempo besok",
 *     "type": "due_reminder",
 *     "member_id": "5"
 *   }
 * }
 *
 * We use DATA-only messages (not notification messages) so that
 * onMessageReceived is ALWAYS called — even when app is in background.
 */
class PinjamInFirebaseMessagingService : FirebaseMessagingService() {

    companion object {
        private const val TAG = "FCMService"
    }

    private val serviceScope = CoroutineScope(SupervisorJob() + Dispatchers.IO)

    /**
     * Called when FCM token is generated or refreshed.
     * This happens on:
     * - First app launch after install
     * - App data cleared
     * - Token rotated by Firebase
     */
    override fun onNewToken(token: String) {
        super.onNewToken(token)
        Log.d(TAG, "FCM token refreshed: ${token.take(20)}...")

        val authPreferences = AuthPreferences(applicationContext)

        serviceScope.launch {
            try {
                // Save token locally
                authPreferences.saveFcmToken(token)

                // Send to backend if user is authenticated
                val authToken = authPreferences.getAuthToken().first()
                if (!authToken.isNullOrEmpty()) {
                    sendTokenToBackend(authPreferences, token)
                } else {
                    Log.d(TAG, "User not authenticated, FCM token saved locally for later sync")
                }
            } catch (e: Exception) {
                Log.e(TAG, "Error handling new FCM token", e)
            }
        }
    }

    /**
     * Called when a message is received from FCM.
     * Handles data-only messages to show local notification.
     */
    override fun onMessageReceived(message: RemoteMessage) {
        super.onMessageReceived(message)
        Log.d(TAG, "FCM message received from: ${message.from}")

        val data = message.data
        if (data.isNotEmpty()) {
            Log.d(TAG, "Message data: $data")
            handleDataMessage(data)
        }

        // Also handle notification payload as fallback (when app is in foreground)
        message.notification?.let { notification ->
            Log.d(TAG, "Notification payload: ${notification.title} - ${notification.body}")
            handleNotificationPayload(notification)
        }
    }

    /**
     * Handle data-only FCM message — this is the primary path.
     * Converts the data map into a NotificationResponse and shows a system notification.
     */
    private fun handleDataMessage(data: Map<String, String>) {
        val notificationId = data["notification_id"]?.toIntOrNull() ?: System.currentTimeMillis().toInt()
        val title = data["title"] ?: "PinjamIn Perpus"
        val message = data["message"] ?: data["body"] ?: ""
        val type = data["type"] ?: "general"

        if (title.isBlank() && message.isBlank()) return

        val notificationHelper = NotificationHelper(applicationContext)

        // Build a NotificationResponse to reuse the existing channel/priority mapping logic
        val notificationResponse = NotificationResponse(
            id = notificationId,
            memberId = data["member_id"]?.toIntOrNull() ?: 0,
            title = title,
            message = message,
            type = type,
            isRead = false,
            data = data,
            createdAt = null,
            updatedAt = null
        )

        notificationHelper.showNotification(notificationResponse)
    }

    /**
     * Handle notification payload (fallback for foreground-only display).
     * Called only when the message contains a "notification" field in addition to or instead of "data".
     */
    private fun handleNotificationPayload(notification: RemoteMessage.Notification) {
        val title = notification.title ?: "PinjamIn Perpus"
        val body = notification.body ?: return

        val notificationHelper = NotificationHelper(applicationContext)
        notificationHelper.showSimpleNotification(
            id = System.currentTimeMillis().toInt(),
            title = title,
            message = body,
            channelId = NotificationHelper.CHANNEL_GENERAL
        )
    }

    /**
     * Send FCM token to backend API
     */
    private suspend fun sendTokenToBackend(authPreferences: AuthPreferences, fcmToken: String) {
        try {
            val apiService = ApiConfig.provideApiService(authPreferences)
            val response = apiService.updateFcmToken(
                mapOf(
                    "fcm_token" to fcmToken,
                    "device_type" to "android"
                )
            )
            if (response.isSuccessful) {
                Log.d(TAG, "FCM token sent to backend successfully")
            } else {
                Log.w(TAG, "Failed to send FCM token to backend: ${response.code()}")
            }
        } catch (e: Exception) {
            Log.e(TAG, "Error sending FCM token to backend", e)
        }
    }
}
