package com.pinjaminperpus.mobile_android.data.remote

import android.os.Build
import android.util.Log
import com.pinjaminperpus.mobile_android.BuildConfig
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

    // Ngrok URL (akses langsung dari HP tanpa adb reverse / satu WiFi)
    private const val NGROK_BASE_URL = "https://survival-unscathed-luridness.ngrok-free.dev"
    private const val USE_NGROK = true

    // Host untuk HP fisik via lokal/adb reverse:
    private const val LOCAL_PC_HOST = "127.0.0.1"
    private const val LARAVEL_PORT = "8000"

    private val BASE_URL: String
        get() {
            if (USE_NGROK) return "$NGROK_BASE_URL/api/"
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

            val builder = chain.request().newBuilder()
                .addHeader("Accept", "application/json")
                .addHeader("Content-Type", "application/json")
                .addHeader("ngrok-skip-browser-warning", "true")

            if (!token.isNullOrEmpty()) {
                builder.addHeader("Authorization", "Bearer $token")
            }

            chain.proceed(builder.build())
        }
    }

    /**
     * Logging HTTP.
     *
     * K-07: sebelumnya `Level.BODY` dipasang TANPA kondisi BuildConfig.DEBUG,
     * sehingga pada build rilis body request/response (token Sanctum, kode OTP,
     * dan nanti token Turnstile) dapat tercetak di logcat.
     *
     * Sekarang: hanya aktif di debug, dan nilainya disaring sebelum dicetak.
     */
    private fun provideLoggingInterceptor(): HttpLoggingInterceptor {
        return if (!BuildConfig.DEBUG) {
            HttpLoggingInterceptor().apply {
                level = HttpLoggingInterceptor.Level.NONE
            }
        } else {
            HttpLoggingInterceptor { message ->
                Log.d("PinjamInHTTP", sanitizeLogMessage(message))
            }.apply {
                level = HttpLoggingInterceptor.Level.BODY
            }
        }
    }

    /** Menyamarkan nilai sensitif sebelum masuk logcat. */
    private fun sanitizeLogMessage(message: String): String {
        return message
            .replace(
                Regex("\"?cf-turnstile-response\"?\\s*[:=]\\s*\"?[^\"\\s,}]+"),
                "cf-turnstile-response: ***"
            )
            .replace(
                Regex("\"?(token|access_token|reset_token)\"?\\s*[:=]\\s*\"?[^\"\\s,}]+"),
                "$1: ***"
            )
            .replace(
                Regex("\"?(password|password_confirmation|otp)\"?\\s*[:=]\\s*\"?[^\"\\s,}]+"),
                "$1: ***"
            )
    }

    /**
     * Build OkHttpClient with auth interceptor and logging
     */
    private fun provideOkHttpClient(authPreferences: AuthPreferences): OkHttpClient {
        return OkHttpClient.Builder()
            .addInterceptor(authInterceptor(authPreferences))
            .addInterceptor(provideLoggingInterceptor())
            .connectTimeout(30, TimeUnit.SECONDS)
            .readTimeout(30, TimeUnit.SECONDS)
            .writeTimeout(30, TimeUnit.SECONDS)
            .build()
    }

    /**
     * Get storage base URL for loading uploaded files (covers, photos, etc.)
     * Menggunakan ADB reverse tunnel atau Ngrok
     */
    fun getStorageBaseUrl(): String {
        if (USE_NGROK) return "$NGROK_BASE_URL/"
        val host = if (isEmulator()) "10.0.2.2" else LOCAL_PC_HOST
        return "http://$host:$LARAVEL_PORT/"
    }

    /**
     * Base URL halaman WEB (bukan /api) — dipakai halaman host Turnstile.
     *
     * Cloudflare Turnstile tidak punya SDK Android native, sehingga widget
     * dijalankan di WebView yang memuat halaman HTTPS dari domain backend
     * (GET /captcha). `file://` dan loadDataWithBaseURL TIDAK berfungsi karena
     * keduanya tidak punya origin yang dapat divalidasi Cloudflare.
     */
    fun getWebBaseUrl(): String = getStorageBaseUrl()

    /**
     * URL halaman CAPTCHA.
     *
     * @param action register | login | password_reset | otp_resend
     */
    fun getCaptchaUrl(action: String): String {
        val base = getWebBaseUrl()
        return "${base}captcha?action=$action"
    }

    /**
     * Apakah host memerlukan header bypass ngrok.
     *
     * ngrok free tier menampilkan halaman peringatan untuk user-agent browser.
     * WebView adalah browser, jadi tanpa header ini yang tampil adalah halaman
     * peringatan ngrok — BUKAN widget Turnstile.
     * Header ini sudah dipakai OkHttp (ngrok-skip-browser-warning) dan kini
     * juga untuk request dokumen di WebView.
     */
    fun isNgrokHost(url: String): Boolean {
        val host = runCatching { java.net.URI(url).host.orEmpty() }.getOrDefault("")
        return host.contains("ngrok-free.dev") ||
            host.contains("ngrok.io") ||
            host.contains("ngrok.app") ||
            host.contains("ngrok-free.app")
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
