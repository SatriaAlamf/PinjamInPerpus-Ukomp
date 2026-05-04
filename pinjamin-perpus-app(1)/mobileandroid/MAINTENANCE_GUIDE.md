# Maintenance Guide - Mobile Android

Panduan ini dirancang untuk menjaga perubahan tetap aman dan tidak mengubah behavior sistem yang sudah berjalan.

## 1) Prinsip Utama (Safety First)

- Prioritaskan perubahan non-fungsional saat maintenance rutin: dokumentasi, struktur, konsistensi naming, test, dan observability.
- Hindari perubahan mendadak pada flow auth, navigation, dan konfigurasi network tanpa rencana migrasi jelas.
- Setiap perubahan yang menyentuh `ApiConfig`, `AuthPreferences`, `Navigation`, atau `MainActivity` wajib melalui review ekstra.

## 2) Peta Arsitektur Saat Ini

- `data/local` : persistence berbasis DataStore (`AuthPreferences`).
- `data/remote` : Retrofit + OkHttp + API response contract.
- `data/repository` : jembatan data source ke ViewModel.
- `ui/viewmodel` : state holder untuk layar.
- `ui/screens` : composable screen per fitur.
- `ui/components` : reusable UI components.
- `notification` : integrasi FCM dan helper notifikasi.

## 3) Aturan Perubahan Aman

Untuk menghindari error beruntun:

1. Jangan ubah nama key DataStore sembarangan (`auth_token`, member fields) karena berdampak ke sesi login user.
2. Jangan ubah route string di `ui/navigation/Navigation.kt` tanpa cek semua call site `createRoute()`.
3. Jangan ubah format header auth (`Authorization: Bearer`) di interceptor.
4. Jangan ubah permission/metadata penting di `AndroidManifest.xml` tanpa validasi perangkat nyata.
5. Jangan ubah konfigurasi base URL tanpa verifikasi skenario emulator dan device fisik.

## 4) Checklist Sebelum Merge

- Build debug sukses:

```bash
./gradlew :app:assembleDebug
```

- Unit test minimal berjalan:

```bash
./gradlew :app:testDebugUnitTest
```

- Jika perubahan menyentuh UI utama:

```bash
./gradlew :app:connectedDebugAndroidTest
```

- Uji manual minimum:
  - login/logout
  - buka home/catalog/history/profile
  - akses notifikasi
  - alur scanner QR

## 5) Area Risiko Tinggi

- `data/remote/ApiConfig.kt`:
  - Sensitif pada base URL dan konfigurasi interceptor.
- `ui/navigation/Navigation.kt`:
  - Sensitif terhadap route mismatch dan back stack behavior.
- `data/local/AuthPreferences.kt`:
  - Sensitif pada backward compatibility data session.
- `notification/`:
  - Sensitif terhadap payload dan deep-link/open screen flow.

## 6) Rekomendasi Bertahap (Tanpa Ubah Behavior)

1. Tambahkan unit test untuk repository penting (`AuthRepository`, `BorrowingRepository`).
2. Tambahkan smoke test instrumented untuk auth + navigation dasar.
3. Tambahkan dokumentasi endpoint yang dipakai Android agar sinkron dengan backend.
4. Pertimbangkan dependency injection bertahap (misalnya Hilt/Koin) hanya setelah test coverage cukup.

## 7) Anti-Pattern yang Harus Dihindari

- Business logic berat langsung di Composable screen.
- Duplicate request/response mapping di banyak ViewModel.
- Hardcode endpoint atau key di banyak file.
- Perubahan besar lintas layer dalam satu commit tanpa validasi incremental.
