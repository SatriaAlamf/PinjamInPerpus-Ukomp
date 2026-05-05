# 🎨 Logo Integration Guide

## 📸 Menggunakan Logo Pinjamin Perpus yang Sudah Disematkan

Anda telah menyediakan logo Pinjamin Perpus (warna hijau dengan gradient). Berikut cara mengintegrasikannya ke splash screen:

## Step 1: Prepare Logo Image

### Opsi A: Export dari Design Tool (Figma, Adobe XD, dll)
1. Open design file yang berisi logo
2. Export sebagai **PNG dengan transparent background**
3. Ukuran design: **minimal 1200x1200px** (untuk kualitas terbaik)

### Opsi B: Download dari File Attachment
Jika sudah punya file PNG logo:
- Pastikan format adalah **PNG dengan transparent background**
- Rekomendasi ukuran: 800x800px atau lebih besar

## Step 2: Create Multiple Density Versions

Android memerlukan logo dalam berbagai ukuran untuk different screen densities.

Dari master logo, buat:

```
Master Logo (1200x1200) 
    ↓
├── drawable/ (xhdpi) - 192x192 px
├── drawable-mdpi/ - 120x120 px
├── drawable-hdpi/ - 180x180 px
├── drawable-xhdpi/ - 240x240 px
├── drawable-xxhdpi/ - 360x360 px
└── drawable-xxxhdpi/ - 480x480 px
```

### Quick Size Reference
```
Density | DPI | Scale | Size (dari 1200px)
--------|-----|-------|-------------------
ldpi    | 120 | 0.75  | 90x90
mdpi    | 160 | 1.0   | 120x120
hdpi    | 240 | 1.5   | 180x180
xhdpi   | 320 | 2.0   | 240x240
xxhdpi  | 480 | 3.0   | 360x360
xxxhdpi | 640 | 4.0   | 480x480
```

## Step 3: Place Files di Project

### Struktur Folder
```
mobileandroid/app/src/main/res/
│
├── drawable/
│   └── pinjamin_perpus_logo.png (240x240)
│
├── drawable-mdpi/
│   └── pinjamin_perpus_logo.png (120x120)
│
├── drawable-hdpi/
│   └── pinjamin_perpus_logo.png (180x180)
│
├── drawable-xhdpi/
│   └── pinjamin_perpus_logo.png (240x240)
│
├── drawable-xxhdpi/
│   └── pinjamin_perpus_logo.png (360x360)
│
└── drawable-xxxhdpi/
    └── pinjamin_perpus_logo.png (480x480)
```

### Manual Copy (Windows)
```powershell
# Dari terminal PowerShell di project root
$logoPath = "C:\path\ke\logo.png"

# Copy ke drawable (default/xhdpi)
Copy-Item $logoPath -Destination "mobileandroid/app/src/main/res/drawable/pinjamin_perpus_logo.png"

# Create folders jika belum ada
New-Item -ItemType Directory -Path "mobileandroid/app/src/main/res/drawable-mdpi" -Force
New-Item -ItemType Directory -Path "mobileandroid/app/src/main/res/drawable-hdpi" -Force
# dst...

# Copy ke semua folders
Copy-Item $logoPath -Destination "mobileandroid/app/src/main/res/drawable-mdpi/pinjamin_perpus_logo.png"
Copy-Item $logoPath -Destination "mobileandroid/app/src/main/res/drawable-hdpi/pinjamin_perpus_logo.png"
# dst...
```

### Via Android Studio
1. **Res folder → Right click → New → Image Asset**
2. Pilih logo PNG file
3. Nama: `pinjamin_perpus_logo`
4. Android Studio otomatis buat semua density versions
5. Tempat: `mobileandroid/app/src/main/res/`

## Step 4: Update Drawable XML

Edit file: `app/src/main/res/drawable/pinjamin_perpus_logo.xml`

### Opsi A: Gunakan PNG langsung (RECOMMENDED)
```xml
<?xml version="1.0" encoding="utf-8"?>
<layer-list xmlns:android="http://schemas.android.com/apk/res/android">
    <!-- Logo PNG -->
    <item>
        <bitmap
            android:gravity="center"
            android:src="@drawable/pinjamin_perpus_logo" />
    </item>
</layer-list>
```

### Opsi B: Dengan white background
```xml
<?xml version="1.0" encoding="utf-8"?>
<layer-list xmlns:android="http://schemas.android.com/apk/res/android">
    <!-- Background -->
    <item android:drawable="@color/white" />
    
    <!-- Logo PNG centered -->
    <item>
        <bitmap
            android:gravity="center"
            android:src="@drawable/pinjamin_perpus_logo" />
    </item>
</layer-list>
```

### Opsi C: Dengan rounded corners
```xml
<?xml version="1.0" encoding="utf-8"?>
<layer-list xmlns:android="http://schemas.android.com/apk/res/android">
    <!-- Background -->
    <item>
        <shape android:shape="rectangle">
            <solid android:color="@color/white" />
            <corners android:radius="24dp" />
        </shape>
    </item>
    
    <!-- Logo -->
    <item android:top="12dp" android:bottom="12dp" android:left="12dp" android:right="12dp">
        <bitmap
            android:gravity="center"
            android:src="@drawable/pinjamin_perpus_logo" />
    </item>
</layer-list>
```

## Step 5: Verify Layout References

Layout file (`activity_splash_screen.xml`) sudah mereference logo dengan benar:
```xml
<ImageView
    android:id="@+id/logoImageView"
    android:layout_width="200dp"
    android:layout_height="200dp"
    android:src="@drawable/pinjamin_perpus_logo"
    ... />
```

Tidak perlu modifikasi - sudah siap!

## Step 6: Test

```bash
# Build aplikasi
cd mobileandroid
./gradlew assembleDebug

# Install di emulator/device
adb install -r app/build/outputs/apk/debug/app-debug.apk

# Buka aplikasi dan lihat splash screen
```

## 🎯 Testing Checklist

- [ ] Logo muncul di splash screen
- [ ] Logo centered dan proper size
- [ ] Tidak ada distorsi atau blur
- [ ] Animasi scale smooth
- [ ] Test di berbagai screen sizes:
  - [ ] Phone small (4.5")
  - [ ] Phone medium (5.5")
  - [ ] Phone large (6.5"+)
  - [ ] Tablet 7"
  - [ ] Tablet 10"

## 💡 Advanced Options

### Option 1: Add Logo Reflection/Shadow
```xml
<layer-list xmlns:android="http://schemas.android.com/apk/res/android">
    <!-- Shadow -->
    <item>
        <shape android:shape="oval">
            <solid android:color="#22000000" />
        </shape>
    </item>
    
    <!-- Logo with padding -->
    <item android:top="20dp" android:bottom="0dp" android:left="0dp" android:right="0dp">
        <bitmap
            android:gravity="center"
            android:src="@drawable/pinjamin_perpus_logo" />
    </item>
</layer-list>
```

### Option 2: Add Background Circle
```xml
<layer-list xmlns:android="http://schemas.android.com/apk/res/android">
    <!-- Green circle background -->
    <item>
        <shape android:shape="oval">
            <solid android:color="#E8F5E9" />
        </shape>
    </item>
    
    <!-- Logo centered -->
    <item android:top="20dp" android:bottom="20dp" android:left="20dp" android:right="20dp">
        <bitmap
            android:gravity="center"
            android:src="@drawable/pinjamin_perpus_logo" />
    </item>
</layer-list>
```

## 🔧 Troubleshooting

### Issue: Logo appears pixelated/blurry
**Solution**: 
- Ensure PNG files are high resolution
- Check you're using correct drawable folder for device density
- Use scaleType="centerInside" atau "fitCenter" pada ImageView

### Issue: Logo has wrong aspect ratio
**Solution**:
- Adjust layout width/height di `activity_splash_screen.xml`
- Current: 200dp x 200dp
- Change ke: 240dp x 120dp (jika logo rectangular)
- Atau gunakan scaleType="fitCenter"

### Issue: Transparent background becomes white
**Solution**:
- Ensure PNG memiliki transparent background
- Check drawable/pinjamin_perpus_logo.xml tidak menambahkan solid background
- Verify di image editor PNG memang transparent

### Issue: Logo tidak muncul sama sekali
**Solution**:
- Check file path: `drawable/pinjamin_perpus_logo.png` exists
- Clean build: `./gradlew clean assembleDebug`
- Verify drawable reference di XML: `@drawable/pinjamin_perpus_logo`
- Check AndroidStudio Logcat untuk error messages

## 📊 File Size Recommendations

| Density | Size (px) | File Size | Rekomendasi |
|---------|-----------|-----------|------------|
| mdpi | 120x120 | ~3-8 KB | PNG, 8-bit |
| hdpi | 180x180 | ~8-12 KB | PNG, 8-bit |
| xhdpi | 240x240 | ~12-20 KB | PNG, 8-bit |
| xxhdpi | 360x360 | ~25-35 KB | PNG, 8-bit |
| xxxhdpi | 480x480 | ~40-50 KB | PNG, 8-bit |

**Total estimasi**: ~100-125 KB untuk semua densities (acceptable)

## 📚 Resources

- Android Density Support: https://developer.android.com/guide/practices/screens_support
- Image Asset Studio: https://developer.android.com/studio/write/image-asset-studio
- PNG Optimization: TinyPNG (https://tinypng.com) atau ImageMagick

---

**Ready to integrate?** 
Next: Place your logo files dan run `./gradlew assembleDebug` untuk test!
