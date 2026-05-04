package com.pinjaminperpus.mobile_android.data.remote

import android.os.Build
import com.pinjaminperpus.mobile_android.data.local.AuthPreferences
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.runBlocking
import okhttp3.Interceptor
import okhttp3.OkHttpClient
import okhttp3.logging.HttpLoggingInterceptor
import retrofit2.Retrofit
import retrofit2.converter.gson.GsonConverterFactory
import java.util.concurrent.TimeUnit

/**
 * API Configuration - Retrofit setup with auth interceptor
 * Matches web-staff api.ts pattern:
 * - Base URL from config
 * - Request interceptor adds Bearer token from stored auth_token
 * - Logging for debug
 *
 * Untuk HP fisik via WiFi (Wireless Debugging / Pair Device):
 * 1. Pastikan HP dan PC terhubung ke WiFi yang SAMA
 * 2. Pastikan backend Laravel berjalan: php artisan serve --host=0.0.0.0 --port=8000
 * 3. Di HP: Settings > Developer Options > Wireless Debugging > ON
 * 4. Tap "Pair device with pairing code" → catat IP:Port dan Pairing Code
 * 5. Di terminal PC: adb pair <IP:Port> lalu masukkan pairing code
 * 6. Setelah paired: adb connect <IP:Port> (gunakan port dari "Wireless debugging" utama, bukan pair port)
 * 7. Cek: adb devices (harus muncul device)
 * 8. IP PC saat ini: 192.168.1.13 (ganti LOCAL_PC_IP jika berubah)
 */
object ApiConfig {

    // Host untuk HP fisik:
    // - Jika memakai adb reverse, gunakan "127.0.0.1".
    // - Jika tidak memakai adb reverse, set ke IP LAN PC.
    private const val LOCAL_PC_HOST = "127.0.0.1"
    private const val LARAVEL_PORT = "8000"

    // Menggunakan ADB reverse tunnel: adb reverse tcp:8000 tcp:8000
    // HP fisik mengakses localhost:8000 yang di-tunnel ke PC
    // Emulator: 10.0.2.2 maps to host localhost
    private val BASE_URL: String
        get() {
            val host = if (isEmulator()) "10.0.2.2" else LOCAL_PC_HOST
            return "http://$host:$LARAVEL_PORT/api/"
        }

    /**
     * Deteksi apakah app berjalan di emulator atau HP fisik
     */
    private fun isEmulator(): Boolean {
        return (Build.FINGERPRINT.startsWith("generic")
                || Build.FINGERPRINT.startsWith("unknown")
                || Build.MODEL.contains("google_sdk")
                || Build.MODEL.contains("Emulator")
                || Build.MODEL.contains("Android SDK built for x86")
                || Build.MANUFACTURER.contains("Genymotion")
                || Build.BRAND.startsWith("generic")
                || Build.DEVICE.startsWith("generic")
                || "google_sdk" == Build.PRODUCT)
    }

    /**
     * Auth interceptor - reads token from DataStore and adds Authorization header
     * Equivalent to web-staff axios request interceptor that reads localStorage.getItem('auth_token')
     */
    private fun authInterceptor(authPreferences: AuthPreferences): Interceptor {
        return Interceptor { chain ->
            val token = runBlocking {
                authPreferences.getAuthToken().first()
            }

            val request = if (!token.isNullOrEmpty()) {
                chain.request().newBuilder()
                    .addHeader("Authorization", "Bearer $token")
                    .addHeader("Accept", "application/json")
                    .addHeader("Content-Type", "application/json")
                    .build()
            } else {
                chain.request().newBuilder()
                    .addHeader("Accept", "application/json")
                    .addHeader("Content-Type", "application/json")
                    .build()
            }

            chain.proceed(request)
        }
    }

    /**
     * Build OkHttpClient with auth interceptor and logging
     */
    private fun provideOkHttpClient(authPreferences: AuthPreferences): OkHttpClient {
        val loggingInterceptor = HttpLoggingInterceptor().apply {
            level = HttpLoggingInterceptor.Level.BODY
        }

        return OkHttpClient.Builder()
            .addInterceptor(authInterceptor(authPreferences))
            .addInterceptor(loggingInterceptor)
            .connectTimeout(30, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .writeTimeout(30, TimeUnit.SECONDS)
            .build()
    }

    /**
     * Get storage base URL for loading uploaded files (covers, photos, etc.)
     * Menggunakan ADB reverse tunnel untuk HP fisik
     */
    fun getStorageBaseUrl(): String {
        val host = if (isEmulator()) "10.0.2.2" else LOCAL_PC_HOST
        return "http://$host:$LARAVEL_PORT/"
    }

    /**
     * Create Retrofit API service instance
     */
    fun provideApiService(authPreferences: AuthPreferences): ApiService {
        return Retrofit.Builder()
            .baseUrl(BASE_URL)
            .client(provideOkHttpClient(authPreferences))
            .addConverterFactory(GsonConverterFactory.create())
            .build()
            .create(ApiService::class.java)
    }
}
