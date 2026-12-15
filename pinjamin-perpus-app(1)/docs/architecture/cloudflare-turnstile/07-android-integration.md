# 07 — Android Integration (Kotlin + Jetpack Compose)

> **Status: RANCANGAN KODE.** Belum ada file diubah.
>
> ⚠️ **Dokumen ini menjelaskan pekerjaan termahal dalam seluruh blueprint.**
> Baca §1 sebelum menilai apakah integrasi Android layak.

---

## 1. Kenyataan yang harus diterima lebih dulu

### 🔴 Tidak ada SDK Turnstile untuk Android

Turnstile adalah widget **berbasis web**. Tidak ada artefak `com.cloudflare:turnstile`.
Satu-satunya cara menampilkannya di Android adalah **WebView**.

### 🔴 Aplikasi ini belum pernah memakai WebView

**FAKTA-UJI:**
```bash
grep -rn "WebView\|WebViewClient\|JavascriptInterface\|addJavascriptInterface" \
  mobileandroid/app/src --include=*.kt
# hasil: kosong
```

**FAKTA-KODE:** `app/build.gradle.kts` tidak memuat dependensi `androidx.webkit`,
`androidx.webview`, atau apa pun yang terkait WebView.

**Artinya:** integrasi ini menambahkan **komponen WebView pertama** ke aplikasi. Yang
harus dibangun dari nol:

| Komponen | Status |
|---|---|
| `AndroidView` wrapper WebView | ❌ belum ada |
| `WebViewClient` (batasi navigasi) | ❌ belum ada |
| `JavascriptInterface` (jembatan token) | ❌ belum ada |
| Penanganan lifecycle (rotasi, back, proses mati) | ❌ belum ada |
| Penanganan error jaringan di dalam WebView | ❌ belum ada |
| State Compose untuk CAPTCHA | ❌ belum ada |

### ✅ Yang sudah ada dan dapat dipakai

**FAKTA-KODE** — `AuthViewModel.kt` sudah memakai pola `MutableStateFlow` yang konsisten
(`loading`, `error`, `registerSuccess`, `verifyEmailSuccess`, `resetToken`, dst).
State CAPTCHA cukup mengikuti pola itu — **tidak perlu arsitektur baru**.

**FAKTA-KODE** — `ApiService.kt:17` mengirim body login sebagai `Map<String, String>`,
sehingga menambah `cf-turnstile-response` **tidak mengubah tipe**.

---

## 2. Keputusan desain: WebView inline vs layar terpisah

| Pendekatan | Kelebihan | Kekurangan | Rekomendasi |
|---|---|---|---|
| **A. Inline `AndroidView`** di dalam layar form | Token tersedia langsung di ViewModel; tidak ada navigasi | WebView hidup selama form terbuka → konsumsi memori; rotasi layar harus ditangani | ✅ **Pilih ini** |
| B. Layar/Dialog terpisah | Isolasi lifecycle lebih jelas | Perlu membawa token kembali lewat `SavedStateHandle` atau navigation result; lebih banyak state | Alternatif |

**Rekomendasi: A (inline)** dengan tinggi WebView tetap ± 90 dp dan hanya dirender
saat `captchaVisible == true`. WebView dibuang begitu token diperoleh.

Alasan: form registrasi dan login **sudah** berupa scrollable column
(`RegisterScreen.kt`, `LoginScreen.kt`). Menyisipkan satu blok tetap tidak mengubah layout.

---

## 3. Alur lengkap — dari tombol sampai Laravel

```
RegisterScreen.kt:409  Button(onClick = onRegister, enabled = !loading && isFormValid)
  │
  ├─ AuthViewModel.registerUser()                       [AuthViewModel.kt:169]
  │    ├─ _captchaRequired == false ?
  │    │    ├─ ya  → kirim POST tanpa token (percobaan pertama)
  │    │    └─ tidak → tampilkan WebView, tunggu token
  │    │
  │    ├─ Repository.registerUser(..., turnstileToken)  [AuthRepository.kt:133]
  │    │    └─ ApiService.register(RegisterRequest + cf-turnstile-response)  [ApiService.kt:21]
  │    │         └─ POST {base}member/register
  │    │              ├─ 201 → sukses
  │    │              ├─ 422 captcha_required → set _captchaRequired = true → tampilkan WebView
  │    │              ├─ 422 captcha_invalid  → reset widget, minta token baru, retry SEKALI
  │    │              └─ 503 captcha_unavailable → tampilkan error + tombol "Coba lagi"
  │    │
  │    └─ _registerSuccess = true → onRegisterSuccess(email)
  │
  └─ Navigasi → VerifyEmailScreen
```

### Mengapa percobaan pertama dikirim **tanpa** token

Dua alasan:

1. **Rollback server-side gratis.** Jika `TURNSTILE_ENFORCE=false` di server, klien
   tidak perlu menampilkan WebView sama sekali — server menerima tanpa token.
   Ini membuat kill switch benar-benar bekerja tanpa rilis APK.
2. Menghindari memuat WebView bila server tidak memerlukannya (mis. IP sudah
   lolos mode kondisional).

**Konsekuensi:** satu round-trip ekstra pada percobaan pertama (yang berakhir `422`
saat CAPTCHA aktif). Dapat diterima: ± 200 ms, dan hanya sekali per registrasi.

> Alternatif: baca `GET /api/config/public` saat startup untuk mengetahui
> `turnstile.enabled`. Ini menghilangkan round-trip ekstra tetapi menambah satu
> request startup. **Rekomendasi: mulai dengan pendekatan `422` (lebih sederhana),
> optimalkan nanti bila perlu.**

---

## 4. Jembatan JavaScript — bagian paling berisiko

### 4.1 Aturan keras

```kotlin
// ✅ HANYA tiga hal yang boleh terekspos:
@JavascriptInterface fun onSuccess(token: String)
@JavascriptInterface fun onError(code: String)
// (opsional) @JavascriptInterface fun onWidgetReady()
```

### 4.2 Yang **DILARANG**

| Pola berbahaya | Mengapa berbahaya |
|---|---|
| `addJavascriptInterface(activity, "Android")` | Mengekspos **seluruh** objek Activity ke JavaScript. Jika halaman dikompromikan, penyerang dapat memanggil method internal. |
| Menambah method yang membaca DataStore/auth token | Token auth bisa dicuri oleh halaman mana pun yang dimuat WebView. |
| `@JavascriptInterface` yang menerima `String` lalu memanggil `eval`/refleksi | Eksekusi kode arbitrer dari JS. |
| Memakai `Activity` sebagai objek bridge | Sama seperti di atas — permukaan terlalu luas. |

### 4.3 Implementasi kelas bridge

**Lokasi:** `ui/components/TurnstileBridge.kt`

```kotlin
package com.pinjaminperpus.mobile_android.ui.components

import android.webkit.JavascriptInterface

/**
 * Jembatan terbatas antara halaman Turnstile dan Compose.
 *
 * Kelas ini SENGAJA tidak memegang Context, Activity, ViewModel, atau
 * penyimpanan apa pun. Ia hanya meneruskan dua string ke callback.
 *
 * Permukaan yang diekspos: TEPAT dua method.
 */
internal class TurnstileBridge(
    private val onToken: (String) -> Unit,
    private val onFailure: (String) -> Unit
) {
    @JavascriptInterface
    fun onSuccess(token: String) {
        // Token Turnstile selalu berupa string non-kosong yang relatif pendek.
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
```

### 4.4 Konfigurasi WebView

**Lokasi:** `ui/components/TurnstileWebView.kt`

```kotlin
@SuppressLint("SetJavaScriptEnabled")
@Composable
fun TurnstileWebView(
    pageUrl: String,
    modifier: Modifier = Modifier,
    onToken: (String) -> Unit,
    onFailure: (String) -> Unit,
) {
    val context = LocalContext.current
    val webView = remember {
        WebView(context).apply {
            // ---- Pengaturan yang DIPERLUKAN ----
            settings.javaScriptEnabled = true   // wajib untuk Turnstile
            settings.domStorageEnabled = true   // Turnstile memakai localStorage
            settings.mediaPlaybackRequiresUserGesture = true
            settings.cacheMode = WebSettings.LOAD_DEFAULT

            // ---- Pengaturan yang HARUS tetap mati ----
            settings.allowFileAccess = false
            settings.allowContentAccess = false
            settings.allowFileAccessFromFileURLs = false
            settings.allowUniversalAccessFromFileURLs = false
            settings.javaScriptCanOpenWindowsAutomatically = false
            settings.setSupportMultipleWindows(false)

            // Data pengguna tidak boleh tersimpan.
            settings.saveFormData = false
            settings.savePassword = false

            // Debugging hanya di build debug.
            WebView.setWebContentsDebuggingEnabled(BuildConfig.DEBUG)

            isVerticalScrollBarEnabled = false
            isHorizontalScrollBarEnabled = false
            setBackgroundColor(android.graphics.Color.TRANSPARENT)

            addJavascriptInterface(TurnstileBridge(onToken, onFailure), "TurnstileAndroid")

            webViewClient = object : WebViewClient() {
                override fun shouldOverrideUrlLoading(
                    view: WebView,
                    request: WebResourceRequest
                ): Boolean {
                    // Hanya host halaman CAPTCHA yang diizinkan.
                    val allowed = Uri.parse(pageUrl).host
                    return request.url.host != allowed
                }

                override fun onReceivedError(
                    view: WebView,
                    request: WebResourceRequest,
                    error: WebResourceError
                ) {
                    // Hanya error pada frame utama yang relevan.
                    if (request.isForMainFrame) onFailure("network_error")
                }
            }

            webChromeClient = WebChromeClient()

            loadUrl(pageUrl)
        }
    }

    // Buang WebView saat composable keluar dari komposisi.
    DisposableEffect(Unit) {
        onDispose {
            webView.apply {
                stopLoading()
                loadUrl("about:blank")
                removeJavascriptInterface("TurnstileAndroid")
                destroy()
            }
        }
    }

    AndroidView(
        factory = { webView },
        modifier = modifier
            .fillMaxWidth()
            .height(96.dp),          // cukup untuk widget Managed
    )
}
```

### 4.5 Mengapa setiap pengaturan penting

| Pengaturan | Nilai | Alasan |
|---|---|---|
| `javaScriptEnabled` | `true` | **Wajib** — Turnstile adalah JavaScript |
| `domStorageEnabled` | `true` | Turnstile menyimpan state di `localStorage`; tanpa ini widget gagal |
| `allowFileAccess` | `false` | Mencegah halaman membaca file lokal |
| `allowUniversalAccessFromFileURLs` | `false` | Mencegah `file://` mengakses jaringan sembarang |
| `allowContentAccess` | `false` | Mencegah akses `content://` (kontak, media) |
| `setSupportMultipleWindows` | `false` | Mencegah popup/redirect baru |
| `saveFormData` / `savePassword` | `false` | Jangan pernah menyimpan input ke disk |
| `shouldOverrideUrlLoading` | batasi host | Mencegah halaman CAPTCHA menavigasi ke tempat lain |
| `setWebContentsDebuggingEnabled` | `BuildConfig.DEBUG` | Jangan izinkan `chrome://inspect` pada build rilis |
| `destroy()` di `onDispose` | wajib | Mencegah kebocoran memori WebView |

> ⚠️ **Catatan tentang `android:usesCleartextTraffic="true"`**
> (`AndroidManifest.xml`) dan `network_security_config.xml` `base-config
> cleartextTrafficPermitted="true"`:
> halaman `/captcha` **wajib** `https://`. Kode ini tidak mengubah konfigurasi
> tersebut (di luar lingkup), tetapi URL halaman CAPTCHA **harus** HTTPS dan akan
> divalidasi dengan `startsWith("https://")` sebelum dimuat.

---

## 5. Pembatasan navigasi — tiga lapisan

| Lapisan | Mekanisme | Mencegah |
|---|---|---|
| 1. URL validasi di Kotlin | `require(pageUrl.startsWith("https://"))` | Memuat halaman HTTP |
| 2. `shouldOverrideUrlLoading` | host harus sama dengan host halaman awal | Navigasi ke domain lain |
| 3. `javaScriptCanOpenWindowsAutomatically = false` | — | `window.open`, popup |

**Kode lapisan 1** (di ViewModel sebelum menampilkan WebView):

```kotlin
private fun buildCaptchaUrl(action: String): String {
    val base = ApiConfig.getBaseUrl()          // https://... /api/
        .removeSuffix("api/")
    require(base.startsWith("https://")) {
        "Halaman CAPTCHA harus HTTPS"
    }
    return "${base}captcha?action=$action"
}
```

> ⚠️ **Blocker pengembangan:** dengan `USE_NGROK=true` (`ApiConfig.kt:36`), base URL
> **adalah** HTTPS (`https://...ngrok-free.dev`), tetapi halaman akan menampilkan
> peringatan ngrok karena WebView tidak mengirim header `ngrok-skip-browser-warning`
> (header itu hanya dipasang di OkHttp, `ApiConfig.kt:75`).
> **Untuk pengembangan Android, gunakan emulator + `adb reverse`** sehingga base URL
> menjadi `http://10.0.2.2:8000` — tetapi itu HTTP, dan `require(https)` akan gagal.
>
> **Keputusan yang dibutuhkan dari Anda:** izinkan `http://10.0.2.2` / `http://127.0.0.1`
> khusus `BuildConfig.DEBUG` (longgar di debug, ketat di rilis), **atau** sediakan
> tunnel HTTPS untuk pengembangan. Lihat
> [14-decision-checklist.md](./14-decision-checklist.md) §D-6.

---

## 6. State Compose

**Lokasi:** tambahan di `ui/viewmodel/AuthViewModel.kt`

```kotlin
// --- State CAPTCHA (3 tambahan, mengikuti pola StateFlow yang sudah ada) ---
private val _captchaRequired = MutableStateFlow(false)
val captchaRequired: StateFlow<Boolean> = _captchaRequired.asStateFlow()

private val _captchaVisible = MutableStateFlow(false)
val captchaVisible: StateFlow<Boolean> = _captchaVisible.asStateFlow()

private val _captchaError = MutableStateFlow<String?>(null)
val captchaError: StateFlow<String?> = _captchaError.asStateFlow()

private var captchaToken: String? = null
private var captchaAction: String = "register"
private var captchaRetried = false
```

### Handler

```kotlin
fun onCaptchaToken(token: String) {
    captchaToken = token
    _captchaVisible.value = false
    _captchaError.value = null
    // Kirim ulang permintaan yang tertunda dengan token.
    resumePendingRequest()
}

fun onCaptchaFailure(code: String) {
    _captchaError.value = when (code) {
        "network_error" -> "Tidak dapat memuat verifikasi. Periksa koneksi internet Anda."
        "expired"       -> "Verifikasi kedaluwarsa. Silakan ulangi."
        else            -> "Verifikasi keamanan gagal. Silakan coba lagi."
    }
}

fun retryCaptcha() {
    captchaToken = null
    _captchaError.value = null
    _captchaVisible.value = true
}
```

### Penanganan `captcha_invalid` — **hanya retry sekali**

```kotlin
// Di dalam repository / viewmodel saat menerima 422
if (code == "captcha_invalid" && !captchaRetried) {
    captchaRetried = true
    captchaToken = null
    _captchaVisible.value = true        // minta token baru
    return
}
// Percobaan kedua juga gagal → tampilkan error, jangan loop.
```

**Mengapa hanya sekali:** mencegah loop tak terbatas antara "widget memberi token" dan
"server menolak token", yang akan menghabiskan baterai dan kuota pengguna.

---

## 7. UI/UX Android

### 7.1 Di mana widget diletakkan

```
RegisterScreen (Column scrollable)
├── Judul "Daftar Akun"
├── BaseTextField Nama
├── BaseTextField Email
├── BaseTextField Password
├── BaseTextField Konfirmasi Password
├── [BARU] Cek keamanan widget   ← horizontal rule + satu baris teks kecil
├── Button "Daftar" (enabled = !loading && isFormValid && captchaReady)
└── TextButton "Sudah punya akun? Masuk"
```

Widget **inilah** yang harus terjangkau tanpa scroll berlebihan — letaknya tepat di atas
tombol submit, bukan di halaman terpisah.

### 7.2 State visual

| State | Yang terlihat |
|---|---|
| Memuat | Baris abu-abu setinggi 96 dp + `CircularProgressIndicator` kecil + "Memuat verifikasi…" |
| Siap | Widget Turnstile (managed: seringkali hanya lolos tanpa terlihat) |
| Error | Ikon peringatan + `captchaError` + tombol **"Coba lagi"** |
| Sukses | Baris ringkas "✓ Verifikasi selesai" — atau tidak ditampilkan sama sekali |

### 7.3 Teks yang direkomendasikan (Bahasa Indonesia, konsisten dengan aplikasi)

| State | Teks |
|---|---|
| Memuat | `Memuat verifikasi keamanan…` |
| Gagal | `Verifikasi keamanan tidak dapat dimuat. Periksa koneksi internet Anda.` |
| Expired | `Verifikasi kedaluwarsa. Silakan ulangi.` |
| Tombol retry | `Coba lagi` |
| Server down | `Layanan verifikasi sedang sibuk. Silakan coba beberapa saat lagi.` |

### 7.4 Siklus hidup — kasus yang harus ditangani

| Kasus | Perilaku yang benar |
|---|---|
| **Rotasi layar** | WebView adalah `remember` di dalam composable → **dibuat ulang** saat Activity recreate. `captchaToken` disimpan di ViewModel → **token tidak hilang** bila sudah diperoleh. Jika belum diperoleh, widget di-render ulang (aman). |
| **Pengguna menekan back** | WebView `canGoBack()` selalu `false` karena kita memblokir navigasi. `BackHandler` hanya menutup keyboard / layar. |
| **Aplikasi ke background** | WebView di-`onPause`; challenge di dalamnya mungkin kedaluwarsa. Saat kembali, token di widget otomatis `expired-callback` → minta retry. |
| **WebView ditutup sebelum callback** | `DisposableEffect` memanggil `removeJavascriptInterface` + `destroy()`. Pattern callback diabaikan karena `captchaVisible = false`. |
| **Proses aplikasi mati** | ViewModel hilang. Pengguna mengisi ulang form. Ini dapat diterima untuk registrasi (bukan alur panjang). |
| **System WebView tidak tersedia / usang** | `onReceivedError` → `network_error`. Tidak ada crash. |
| **Layar kecil (5")** | Tinggi tetap 96 dp; widget managed ± 65 dp — muat. |

### 7.5 Yang **tidak** boleh muncul

- ❌ Dialog modal penuh layar untuk CAPTCHA — akan terasa seperti iklan.
- ❌ CAPTCHA pada setiap kali membuka layar login.
- ❌ CAPTCHA pada verifikasi OTP (sudah dijelaskan di [03](./03-architecture.md) §6).
- ❌ CAPTCHA dua kali berturut-turut tanpa penjelasan bila token kedaluwarsa.

---

## 8. Perubahan `ApiService` dan `AuthRepository`

### 8.1 `ApiService.kt`

`login` sudah memakai `Map<String, String>` (baris 17) → tambahkan entri saja.

`register` memakai `RegisterRequest` → perlu field baru:

```kotlin
data class RegisterRequest(
    val name: String,
    val email: String,
    val password: String,
    @SerializedName("password_confirmation") val passwordConfirmation: String,
    @SerializedName("cf-turnstile-response") val turnstileToken: String? = null,
)
```

### 8.2 `AuthRepository.kt`

Tambah parameter `turnstileToken: String? = null` pada fungsi yang relevan:

| Fungsi | Baris | Parameter baru |
|---|---|---|
| `registerUser` | 133 | `turnstileToken` |
| `login` | 84 | `turnstileToken` |
| `forgotPassword` | 215 | `turnstileToken` |
| `resendVerificationOtp` | 195 | `turnstileToken` |

**Default `null`** agar pemanggil lama tetap kompilasi (kompatibilitas sumber).

### 8.3 Parsing kode error

`AuthRepository.parseErrorMessage()` (baris 567) sudah menangani parsing error.
Perlu tambahan agar `code` dari respons diteruskan ke ViewModel:

```kotlin
// Respons error Laravel: { success:false, code:"captcha_required", message:"..." }
// parseErrorMessage sudah mengambil message; tambahkan pembacaan code.
```

---

## 9. 🔴 Perbaikan yang harus mendahului integrasi: logging

**FAKTA-KODE** — `ApiConfig.kt:90-93`:
```kotlin
val loggingInterceptor = HttpLoggingInterceptor().apply {
    level = HttpLoggingInterceptor.Level.BODY     // ⚠️ tanpa BuildConfig.DEBUG
}
```

**Dampak:** pada build rilis, body request/response — termasuk token Sanctum,
kode OTP, dan nanti token Turnstile — masuk logcat.

**Perbaikan (WAJIB, sebelum Turnstile):**

```kotlin
val loggingInterceptor = HttpLoggingInterceptor { message ->
    // Saring nilai sensitif sebelum dicetak.
    Log.d("PinjamInHTTP", message
        .replace(Regex("\"cf-turnstile-response\"\\s*:\\s*\"[^\"]*\""), "\"cf-turnstile-response\":\"***\"")
        .replace(Regex("\"token\"\\s*:\\s*\"[^\"]*\""), "\"token\":\"***\"")
        .replace(Regex("\"otp\"\\s*:\\s*\"[^\"]*\""), "\"otp\":\"***\"")
    )
}.apply {
    level = if (BuildConfig.DEBUG) HttpLoggingInterceptor.Level.BODY
            else HttpLoggingInterceptor.Level.NONE
}
```

Sesuatu yang perlu Anda ketahui: `ApiConfig.kt` saat ini **tidak mengimpor
`BuildConfig`**. Menambahkannya adalah perubahan kecil, tetapi menyentuh file inti
jaringan — jadi ini pekerjaan terpisah yang harus disetujui.

---

## 10. Ringkasan file Android

| File | Aksi | Baris terdampak |
|---|---|---|
| `data/remote/ApiService.kt` | Ubah — field token | ~20, ~70 |
| `data/remote/ApiConfig.kt` | Ubah — saring log + `BuildConfig` | ~85-105 |
| `data/model/RegisterRequest.kt` (atau sejenis) | Ubah — field token | — |
| `data/repository/AuthRepository.kt` | Ubah — 4 fungsi + parsing code | 84,133,195,215,567 |
| `ui/viewmodel/AuthViewModel.kt` | Ubah — 3 state + 3 handler | +append |
| `ui/components/TurnstileBridge.kt` | **Baru** | — |
| `ui/components/TurnstileWebView.kt` | **Baru** | — |
| `ui/screens/register/RegisterScreen.kt` | Ubah — sisipkan widget | ~400 |
| `ui/screens/login/LoginScreen.kt` | Ubah — sisipkan widget (kondisional) | ~320 |
| `ui/screens/auth/ForgotPasswordScreen.kt` | Ubah — sisipkan widget (kondisional) | — |

**Tidak ada dependency Gradle baru.** WebView adalah bagian dari Android framework
(`android.webkit`), tidak perlu `implementation(...)`.

---

## 11. Risiko yang tetap ada setelah integrasi

| Risiko | Kemungkinan | Dampak | Mitigasi |
|---|---|---|---|
| WebView crash pada perangkat tertentu | Rendah | Pengguna tidak bisa registrasi | Fallback: jalur registrasi via web; pantau crash report |
| WebView terlalu usang (< Chrome 80) | Rendah (minSdk 26, WebView ter-update via Play) | Widget gagal | `onReceivedError` → pesan jelas + saran minta staf mendaftarkan akun |
| Pengguna menonaktifkan WebView | Sangat rendah | Alur registrasi mati | Deteksi `PackageManager` sebelum menampilkan, tampilkan pesan |
| Kebocoran memori WebView | Sedang bila `destroy()` terlewat | ANR setelah banyak percobaan | `DisposableEffect` wajib (lihat §4.4) |
| Token bocor lewat logcat | **Tinggi** saat ini (K-07) | Token bisa dipakai ulang | Perbaiki §9 **sebelum** integrasi |
| ngrok free tier memblokir halaman | **Tinggi di dev** | Tidak bisa uji di perangkat fisik | `adb reverse` atau tunnel berbayar |

---

## 12. Rekomendasi jujur tentang prioritas Android

**Turnstile di Android adalah pekerjaan termahal dalam blueprint ini** — kira-kira
**60% dari total usaha** — karena harus memperkenalkan WebView, jembatan JavaScript,
dan lifecycle baru ke aplikasi yang belum pernah memilikinya.

**Sementara itu**, dua perbaikan non-CAPTCHA memiliki dampak lebih besar pada
Android saja:

| Perbaikan | Usaha | Dampak |
|---|---|---|
| Throttle `/api/member/*` (K-01) | ~2 jam | **Sangat tinggi** — menutup bypass utama |
| Perbaiki logging BODY (K-07) | ~30 menit | **Tinggi** — mencegah kebocoran token |
| Kuota harian email OTP (K-03) | ~3 jam | **Tinggi** — menghentikan email bombing |

**Rekomendasi saya:** kerjakan ketiganya **sebelum** Fase 6 (Android).
Alasannya: ketiganya lebih murah, lebih pasti berdampak, dan tidak menambah kerumitan
klien. Turnstile di Android tetap berharga, tetapi ia adalah **lapisan ketiga**, bukan
fondasi.
