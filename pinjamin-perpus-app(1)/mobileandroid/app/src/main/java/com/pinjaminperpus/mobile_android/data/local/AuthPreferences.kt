package com.pinjaminperpus.mobile_android.data.local

import android.content.Context
import androidx.datastore.core.DataStore
import androidx.datastore.preferences.core.Preferences
import androidx.datastore.preferences.core.booleanPreferencesKey
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.intPreferencesKey
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.datastore.preferences.preferencesDataStore
import kotlinx.coroutines.flow.Flow
import kotlinx.coroutines.flow.map

/**
 * DataStore Preferences for auth data persistence
 * Equivalent to web-staff localStorage usage:
 * - 'auth_token' → AUTH_TOKEN key
 * - 'user' (JSON) → individual member fields
 *
 * Variable naming matches web-staff conventions
 */

// Extension property for DataStore on Context
val Context.authDataStore: DataStore<Preferences> by preferencesDataStore(name = "auth_preferences")

class AuthPreferences(private val context: Context) {

    private val encryptedStorage = EncryptedAuthStorage(context)

    companion object {
        // Keys matching web-staff localStorage keys
        private val AUTH_TOKEN = stringPreferencesKey("auth_token")
        private val USER_ID = intPreferencesKey("user_id")
        private val USER_ROLE = stringPreferencesKey("user_role")
        private val USER_STATUS = stringPreferencesKey("user_status")
        private val MEMBER_ID = intPreferencesKey("member_id")
        private val MEMBER_CODE = stringPreferencesKey("member_code") // member_id string like "M001"
        private val MEMBER_NAME = stringPreferencesKey("member_name")
        private val MEMBER_EMAIL = stringPreferencesKey("member_email")
        private val MEMBER_PHONE = stringPreferencesKey("member_phone")
        private val MEMBER_ADDRESS = stringPreferencesKey("member_address")
        private val MEMBER_TYPE = stringPreferencesKey("member_type")
        private val MEMBER_STATUS = stringPreferencesKey("member_status")
        private val ACCOUNT_TYPE = stringPreferencesKey("account_type")
        private val CAN_USE_MEMBER_FEATURES = booleanPreferencesKey("can_use_member_features")
        private val MEMBER_PHOTO = stringPreferencesKey("member_photo")
        private val MEMBER_FINES = intPreferencesKey("member_fines")
        private val FCM_TOKEN = stringPreferencesKey("fcm_token")
    }

    // ==================== TOKEN ====================

    /**
     * Get auth token flow
     * Prioritizes hardware-backed EncryptedSharedPreferences, fallback to DataStore
     */
    fun getAuthToken(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            encryptedStorage.getToken() ?: preferences[AUTH_TOKEN]
        }
    }

    /**
     * Save auth token
     * Stores securely in EncryptedSharedPreferences and syncs to DataStore
     */
    suspend fun saveAuthToken(token: String) {
        encryptedStorage.saveToken(token)
        context.authDataStore.edit { preferences ->
            preferences[AUTH_TOKEN] = token
        }
    }

    // ==================== MEMBER DATA ====================

    /**
     * Save member data after login
     * Equivalent to web-staff: localStorage.setItem('user', JSON.stringify(user))
     */
    suspend fun saveMemberData(
        id: Int,
        memberCode: String?,
        name: String,
        email: String,
        phone: String?,
        address: String?,
        type: String?,
        status: String?,
        accountType: String?,
        canUseMemberFeatures: Boolean,
        photo: String?,
        fines: Int,
        userId: Int? = null,
        role: String? = null
    ) {
        context.authDataStore.edit { preferences ->
            preferences[MEMBER_ID] = id
            userId?.let { preferences[USER_ID] = it }
            role?.let { preferences[USER_ROLE] = it }
            memberCode?.let { preferences[MEMBER_CODE] = it }
            preferences[MEMBER_NAME] = name
            preferences[MEMBER_EMAIL] = email
            phone?.let { preferences[MEMBER_PHONE] = it }
            address?.let { preferences[MEMBER_ADDRESS] = it }
            type?.let { preferences[MEMBER_TYPE] = it }
            status?.let { preferences[MEMBER_STATUS] = it }
            status?.let { preferences[USER_STATUS] = it }
            accountType?.let { preferences[ACCOUNT_TYPE] = it }
            preferences[CAN_USE_MEMBER_FEATURES] = canUseMemberFeatures
            photo?.let { preferences[MEMBER_PHOTO] = it }
            preferences[MEMBER_FINES] = fines
        }
    }

    /**
     * Get stored central user ID
     */
    fun getUserId(): Flow<Int?> {
        return context.authDataStore.data.map { preferences ->
            preferences[USER_ID]
        }
    }

    /**
     * Get stored user role
     */
    fun getUserRole(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[USER_ROLE]
        }
    }

    /**
     * Get stored member ID (numeric)
     */
    fun getMemberId(): Flow<Int?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_ID]
        }
    }

    /**
     * Get stored member name
     */
    fun getMemberName(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_NAME]
        }
    }

    /**
     * Get stored member email
     */
    fun getMemberEmail(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_EMAIL]
        }
    }

    /**
     * Get stored member code (e.g., "M001")
     */
    fun getMemberCode(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_CODE]
        }
    }

    /**
     * Get stored member photo URL
     */
    fun getMemberPhoto(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_PHOTO]
        }
    }

    /**
     * Get stored member phone
     */
    fun getMemberPhone(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_PHONE]
        }
    }

    /**
     * Get stored member address
     */
    fun getMemberAddress(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_ADDRESS]
        }
    }

    /**
     * Get stored member type
     */
    fun getMemberType(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_TYPE]
        }
    }

    /**
     * Get stored member status
     */
    fun getMemberStatus(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[MEMBER_STATUS]
        }
    }

    fun getAccountType(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[ACCOUNT_TYPE]
        }
    }

    fun canUseMemberFeatures(): Flow<Boolean> {
        return context.authDataStore.data.map { preferences ->
            preferences[CAN_USE_MEMBER_FEATURES] ?: false
        }
    }

    /**
     * Check if user is authenticated (has token)
     * Equivalent to web-staff: authService.isAuthenticated() → !!localStorage.getItem('auth_token')
     */
    fun isAuthenticated(): Flow<Boolean> {
        return context.authDataStore.data.map { preferences ->
            // Sumber yang sama dengan getAuthToken(): penyimpanan terenkripsi
            // lebih dulu, lalu fallback DataStore.
            val token = encryptedStorage.getToken() ?: preferences[AUTH_TOKEN]
            !token.isNullOrEmpty()
        }
    }

    // ==================== CLEAR ====================

    /**
     * Clear all auth data on logout
     * Equivalent to web-staff: localStorage.removeItem('auth_token'); localStorage.removeItem('user')
     */
    suspend fun clearAuthData() {
        encryptedStorage.clearToken()
        context.authDataStore.edit { preferences ->
            preferences.clear()
        }
    }

    // ==================== FCM TOKEN ====================

    /**
     * Save FCM token for push notification registration
     */
    suspend fun saveFcmToken(token: String) {
        context.authDataStore.edit { preferences ->
            preferences[FCM_TOKEN] = token
        }
    }

    /**
     * Get stored FCM token
     */
    fun getFcmToken(): Flow<String?> {
        return context.authDataStore.data.map { preferences ->
            preferences[FCM_TOKEN]
        }
    }

    /**
     * Clear FCM token
     */
    suspend fun clearFcmToken() {
        context.authDataStore.edit { preferences ->
            preferences.remove(FCM_TOKEN)
        }
    }
}
