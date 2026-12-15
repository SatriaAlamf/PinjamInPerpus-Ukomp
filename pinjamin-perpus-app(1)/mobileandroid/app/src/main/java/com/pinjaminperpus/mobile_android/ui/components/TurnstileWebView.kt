package com.pinjaminperpus.mobile_android.ui.components

import android.annotation.SuppressLint
import android.net.Uri
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.Modifier
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import com.pinjaminperpus.mobile_android.BuildConfig
import com.pinjaminperpus.mobile_android.data.remote.ApiConfig

/**
 * WebView yang menampilkan widget Cloudflare Turnstile.
 *
 * Alasan WebView: Turnstile tidak punya SDK Android native. Widget adalah
 * JavaScript yang harus dijalankan di origin HTTPS milik domain backend.
 *
 * Pengamanan:
 * - file/content access dimatikan
 * - navigasi keluar dari host halaman dibatasi
 * - popup/multi-window dimatikan
 * - jembatan JS hanya 2 method (TurnstileBridge)
 * - WebView di-destroy saat keluar komposisi
 * - remote debugging hanya pada build debug
 */
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun TurnstileWebView(
    action: String,
    modifier: Modifier = Modifier,
    onToken: (String) -> Unit,
    onFailure: (String) -> Unit,
) {
    val context = LocalContext.current
    val pageUrl = remember(action) { ApiConfig.getCaptchaUrl(action) }
    val allowedHost = remember(pageUrl) {
        runCatching { Uri.parse(pageUrl).host.orEmpty() }.getOrDefault("")
    }

    val webView = remember(action) {
        WebView(context).apply {
            // ---- Diperlukan oleh Turnstile ----
            settings.javaScriptEnabled = true
            settings.domStorageEnabled = true // Turnstile memakai localStorage
            settings.cacheMode = WebSettings.LOAD_DEFAULT
            settings.mediaPlaybackRequiresUserGesture = true

            // ---- Harus tetap mati ----
            settings.allowFileAccess = false
            settings.allowContentAccess = false
            settings.allowFileAccessFromFileURLs = false
            settings.allowUniversalAccessFromFileURLs = false
            settings.javaScriptCanOpenWindowsAutomatically = false
            settings.setSupportMultipleWindows(false)
            settings.saveFormData = false
            settings.savePassword = false

            // Debugging WebView hanya di build debug.
            WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG)

            isVerticalScrollBarEnabled = false
            isHorizontalScrollBarEnabled = false
            setBackgroundColor(android.graphics.Color.TRANSPARENT)

            addJavascriptInterface(
                TurnstileBridge(onToken = onToken, onFailure = onFailure),
                "TurnstileAndroid"
            )

            webViewClient = object : WebViewClient() {
                override fun shouldOverrideUrlLoading(
                    view: WebView,
                    request: WebResourceRequest
                ): Boolean {
                    // Hanya host halaman CAPTCHA yang boleh dimuat.
                    return request.url.host != allowedHost
                }

                override fun onReceivedError(
                    view: WebView,
                    request: WebResourceRequest,
                    error: WebResourceError
                ) {
                    if (request.isForMainFrame) {
                        onFailure("network_error")
                    }
                }
            }

            webChromeClient = WebChromeClient()

            // ngrok free tier menampilkan halaman peringatan untuk browser.
            // WebView adalah browser, jadi header bypass wajib ikut pada request
            // dokumen — kalau tidak, yang tampil adalah halaman ngrok, bukan widget.
            if (ApiConfig.isNgrokHost(pageUrl)) {
                loadUrl(
                    pageUrl,
                    mapOf("ngrok-skip-browser-warning" to "true")
                )
            } else {
                loadUrl(pageUrl)
            }
        }
    }

    DisposableEffect(webView) {
        onDispose {
            runCatching {
                webView.stopLoading()
                webView.loadUrl("about:blank")
                webView.removeJavascriptInterface("TurnstileAndroid")
                webView.destroy()
            }
        }
    }

    AndroidView(
        factory = { webView },
        modifier = modifier
            .fillMaxWidth()
            .height(96.dp)
    )
}
