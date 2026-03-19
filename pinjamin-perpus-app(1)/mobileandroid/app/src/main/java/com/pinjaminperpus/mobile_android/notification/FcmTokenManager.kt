package com.pinjaminperpus.mobile_android.notification

import android.content.Context
import android.util.Log
import com.google.firebase.messaging.FirebaseMessaging
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.tasks.await

/**
 * FCM Token Manager
 *
 * Centralized manager for Firebase Cloud Messaging token lifecycle:
 * - Retrieve current token from Firebase SDK
 * - Save locally in DataStore via AuthPreferences
 * - Sync with backend API (register/unregister)
 * - Handle token refresh scenarios
 *
 * Usage:
 * - After login: FcmTokenManager.registerToken(context)
 * - Before logout: FcmTokenManager.unregisterToken(context)
 * - When app starts: FcmTokenManager.ensureTokenSynced(context)
 */
object FcmTokenManager {

    private const val TAG = "FcmTokenManager"

    /**
     * Get the current FCM token from Firebase SDK.
     * Returns null if unavailable.
     */
    suspend fun getCurrentToken(): String? {
        return try {
            FirebaseMessaging.getInstance().token.await()
        } catch (e: Exception) {
            Log.e(TAG, "Failed to get FCM token", e)
            null
        }
    }

    /**
     * Register FCM token: get from Firebase SDK, save locally, send to backend.
     * Call this after login or when you want to ensure the token is synced.
     */
    suspend fun registerToken(context: Context) {
        val authPreferences = AuthPreferences(context)

        try {
            val token = getCurrentToken()
            if (token == null) {
                Log.w(TAG, "FCM token is null, cannot register")
                return
            }

            // Save locally
            authPreferences.saveFcmToken(token)
            Log.d(TAG, "FCM token saved locally: ${token.take(20)}...")

            // Send to backend
            val authToken = authPreferences.getAuthToken().first()
            if (!authToken.isNullOrEmpty()) {
                sendTokenToBackend(authPreferences, token)
            } else {
                Log.d(TAG, "Not authenticated, will sync token after login")
            }
        } catch (e: Exception) {
            Log.e(TAG, "Error registering FCM token", e)
        }
    }

    /**
     * Unregister FCM token from backend (call on logout).
     * Removes the token from backend so push notifications are no longer sent.
     */
    suspend fun unregisterToken(context: Context) {
        val authPreferences = AuthPreferences(context)

        try {
            val authToken = authPreferences.getAuthToken().first()
            if (!authToken.isNullOrEmpty()) {
                val apiService = ApiConfig.provideApiService(authPreferences)
                try {
                    val response = apiService.removeFcmToken()
                    if (response.isSuccessful) {
                        Log.d(TAG, "FCM token removed from backend")
                    } else {
                        Log.w(TAG, "Failed to remove FCM token from backend: ${response.code()}")
                    }
                } catch (e: Exception) {
                    Log.e(TAG, "Error removing FCM token from backend", e)
                }
            }
        } catch (e: Exception) {
            Log.e(TAG, "Error unregistering FCM token", e)
        }
    }

    /**
     * Ensure the FCM token is synced with the backend.
     * Call this when the app starts or resumes, to handle token rotations.
     */
    suspend fun ensureTokenSynced(context: Context) {
        val authPreferences = AuthPreferences(context)

        try {
            val authToken = authPreferences.getAuthToken().first()
            if (authToken.isNullOrEmpty()) {
                Log.d(TAG, "Not authenticated, skipping token sync")
                return
            }

            val currentToken = getCurrentToken()
            val savedToken = authPreferences.getFcmToken().first()

            if (currentToken != null && currentToken != savedToken) {
                Log.d(TAG, "FCM token changed, re-syncing...")
                authPreferences.saveFcmToken(currentToken)
                sendTokenToBackend(authPreferences, currentToken)
            } else if (currentToken != null && savedToken != null) {
                // Token hasn't changed, but ensure backend has it
                // This handles cases where the previous sync failed
                sendTokenToBackend(authPreferences, currentToken)
            }
        } catch (e: Exception) {
            Log.e(TAG, "Error ensuring token sync", e)
        }
    }

    /**
     * Subscribe to a topic for broadcast notifications
     */
    fun subscribeToTopic(topic: String) {
        FirebaseMessaging.getInstance().subscribeToTopic(topic)
            .addOnCompleteListener { task ->
                if (task.isSuccessful) {
                    Log.d(TAG, "Subscribed to topic: $topic")
                } else {
                    Log.e(TAG, "Failed to subscribe to topic: $topic", task.exception)
                }
            }
    }

    /**
     * Unsubscribe from a topic
     */
    fun unsubscribeFromTopic(topic: String) {
        FirebaseMessaging.getInstance().unsubscribeFromTopic(topic)
            .addOnCompleteListener { task ->
                if (task.isSuccessful) {
                    Log.d(TAG, "Unsubscribed from topic: $topic")
                } else {
                    Log.e(TAG, "Failed to unsubscribe from topic: $topic", task.exception)
                }
            }
    }

    /**
     * Send FCM token to the backend API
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
                Log.d(TAG, "FCM token synced with backend")
            } else {
                Log.w(TAG, "Backend rejected FCM token: ${response.code()}")
            }
        } catch (e: Exception) {
            Log.e(TAG, "Network error syncing FCM token", e)
        }
    }
}
