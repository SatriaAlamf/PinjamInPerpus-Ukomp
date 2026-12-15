package com.pinjaminperpus.mobile_android.ui.components

import android.webkit.JavascriptInterface

/**
 * Jembatan terbatas antara halaman Turnstile dan Compose.
 *
 * Kelas ini SENGAJA tidak memegang Context, Activity, ViewModel, atau
 * penyimpanan apa pun. Permukaan yang diekspos ke JavaScript TEPAT dua method:
 * onSuccess(String) dan onError(String).
 *
 * Jangan menambahkan method yang membaca preferensi, token auth, atau memanggil
 * refleksi — halaman web tidak boleh punya jalan masuk ke data aplikasi.
 */
internal class TurnstileBridge(
    private val onToken: (String) -> Unit,
    private val onFailure: (String) -> Unit
) {
    @JavascriptInterface
    fun onSuccess(token: String) {
        // Token Turnstile selalu string pendek non-kosong.
        if (token.isBlank() || token.length > 4096) {
            onFailure("invalid_token")
            return
        }
        onToken(token)
    }

    @JavascriptInterface
    fun onError(code: String) {
        onFailure(code.take(64))
    }
}
