# Splash Screen Setup Guide - PinjamIn Perpus

Splash screen telah berhasil diimplementasikan pada aplikasi Android. Berikut panduan lengkapnya:

## 📋 Komponen yang Telah Dibuat

### 1. **SplashScreenActivity** (`SplashScreenActivity.kt`)
   - Activity utama untuk splash screen
   - Durasi tampilan: 3 detik
   - Menampilkan animasi pada logo, nama app, dan tagline
   - Secara otomatis navigate ke MainActivity setelah delay

### 2. **Layout XML** (`activity_splash_screen.xml`)
   - Gradient background (hijau muda ke putih)
   - Logo (200dp x 200dp)
   - Nama aplikasi dengan typography bold
   - Tagline: "Perpustakaan Digital Terpercaya"
   - Loading indicator dengan circular progress bar

### 3. **Animasi**
   - **splash_scale.xml**: Scale animation untuk logo (0.5 → 1.0)
   - **splash_slide_up.xml**: Slide up animation untuk nama app
   - **splash_fade_in.xml**: Fade in animation untuk tagline

### 4. **Drawable Resources**
   - **splash_gradient_background.xml**: Gradient dari #E8F5E9 ke putih dengan angle 135°
   - **splash_progress_drawable.xml**: Custom circular loading indicator dengan gradien hijau

### 5. **Color Resources** (Ditambahkan ke colors.xml)
   ```
   - splash_background: #FFFFFF (Putih)
   - splash_text_primary: #1B5E20 (Hijau tua)
   - splash_text_secondary: #558B2F (Hijau sedang)
   - splash_accent: #4CAF50 (Hijau terang)
   ```

### 6. **String Resources** (Ditambahkan ke strings.xml)
   ```
   - app_logo: "App Logo"
   - splash_tagline: "Perpustakaan Digital Terpercaya"
   ```

### 7. **Theme** (Ditambahkan ke themes.xml)
   - **Theme.SplashScreen**: Fullscreen theme tanpa action bar

## 🎨 Mengintegrasikan Logo

### Opsi 1: Menggunakan PNG Logo (RECOMMENDED)

1. **Konversi dan Export Logo Anda** (dari file yang disematkan)
   - Export logo ke format PNG dengan background transparan
   - Ukuran yang disarankan: 
     - mdpi: 200x200 px
     - hdpi: 300x300 px
     - xhdpi: 400x400 px
     - xxhdpi: 600x600 px
     - xxxhdpi: 800x800 px

2. **Tempatkan Logo di Folder Resources**
   ```
   mobileandroid/app/src/main/res/
   ├── drawable/
   │   └── pinjamin_perpus_logo.png
   └── drawable-hdpi/
       └── pinjamin_perpus_logo.png
   └── drawable-xhdpi/
       └── pinjamin_perpus_logo.png
   (dan seterusnya untuk setiap density)
   ```

3. **Update drawable/pinjamin_perpus_logo.xml**
   ```xml
   <?xml version="1.0" encoding="utf-8"?>
   <layer-list xmlns:android="http://schemas.android.com/apk/res/android">
       <item android:drawable="@drawable/logo_png" />
   </layer-list>
   ```

### Opsi 2: Menggunakan Vector Drawable

1. Jika ingin menggunakan vector drawable, convert logo ke SVG terlebih dahulu
2. Ubah di `drawable/pinjamin_perpus_logo.xml` dengan konten vector drawable

## 📲 Testing

Untuk test splash screen:

```bash
# Build dan run aplikasi
./gradlew installDebug
adb shell am start -n com.pinjaminperpus.mobile_android/.SplashScreenActivity
```

Atau langsung jalankan dari Android Studio dan perhatikan splash screen muncul selama 3 detik.

## ⚙️ Konfigurasi

### Mengubah Durasi Splash Screen

Edit `SplashScreenActivity.kt` pada line 12:
```kotlin
private val SPLASH_SCREEN_DELAY = 3000L // Ubah nilai (dalam millisecond)
```

### Mengubah Warna Theme

Edit nilai di `colors.xml`:
- `splash_background`: Background utama
- `splash_text_primary`: Warna judul
- `splash_text_secondary`: Warna tagline
- `splash_accent`: Warna loading indicator

### Mengubah Animasi

Edit file di `anim/`:
- Ubah `android:duration` untuk kecepatan animasi
- Ubah `android:fromAlpha` dan `android:toAlpha` untuk intensity fade

## 📦 File yang Termodifikasi

1. ✅ `AndroidManifest.xml` - SplashScreenActivity set sebagai launcher
2. ✅ `colors.xml` - Tambahan warna splash screen
3. ✅ `strings.xml` - Tambahan string splash screen
4. ✅ `themes.xml` - Tambahan theme splash screen
5. ✅ `SplashScreenActivity.kt` - Activity baru
6. ✅ `activity_splash_screen.xml` - Layout baru
7. ✅ `splash_fade_in.xml`, `splash_slide_up.xml`, `splash_scale.xml` - Animasi baru
8. ✅ `splash_gradient_background.xml`, `splash_progress_drawable.xml` - Drawable baru
9. ✅ `pinjamin_perpus_logo.xml` - Placeholder untuk logo

## 🎯 Fitur

✨ **Smooth Animations**
- Logo scale from 0.5 to 1.0
- Slide up title animation
- Fade in tagline

🎨 **Brand Colors**
- Menggunakan gradasi hijau sesuai brand PinjamIn Perpus
- Clean dan modern design

⏱️ **Timing**
- 3 detik sebelum auto-navigate ke main app
- Smooth transition dengan fade animation

🔒 **User Friendly**
- Back button disabled selama splash screen
- Prevent double tap behavior

## 📝 Next Steps

1. **Export dan tempatkan logo PNG** ke folder resources dengan multiple densities
2. **Test di berbagai device** (emulator dan real device)
3. **Sesuaikan warna dan timing** sesuai preferensi design
4. **Optional**: Tambahkan sound effect pada splash screen jika diinginkan

## 💡 Tips

- Jika ingin menambah sound/music pada splash screen, tambahkan di `SplashScreenActivity.onCreate()`:
  ```kotlin
  val mediaPlayer = MediaPlayer.create(this, R.raw.splash_sound)
  mediaPlayer.start()
  Handler(Looper.getMainLooper()).postDelayed({
      mediaPlayer.stop()
      navigateToMainActivity()
  }, SPLASH_SCREEN_DELAY)
  ```

- Jika ingin menambah fade transition yang lebih smooth, gunakan Shared Element Transition

---

**Last Updated**: May 4, 2026
**Version**: 1.0
