# Maintenance Audit - Mobile Android & Web Staff Vite

Tanggal audit: 2026-04-16

Dokumen ini merangkum evaluasi maintainability lintas dua frontend: Android mobile dan web staff.

## Ringkasan Eksekutif

Kondisi saat ini sudah cukup baik untuk berjalan operasional, namun ada gap pada standardisasi maintenance profesional:

- Dokumentasi operasional dan arsitektur per proyek belum memadai.
- Quality gate belum dibakukan sebagai ritual merge.
- Test coverage masih sangat minimal, terutama di Android.
- Konvensi perubahan aman belum terdokumentasi secara eksplisit.

## Temuan Mendalam - Mobile Android

### Kekuatan

- Struktur layer sudah relatif rapi (`data`, `ui`, `notification`, `utils`).
- Sudah menggunakan Compose + ViewModel pattern.
- Data persistence auth sudah dipusatkan di DataStore (`AuthPreferences`).
- API client sudah dipusatkan di `ApiConfig`.

### Risiko Maintenance

1. Risiko regresi tinggi di file sentral:
   - `data/remote/ApiConfig.kt`
   - `ui/navigation/Navigation.kt`
   - `data/local/AuthPreferences.kt`

2. Test coverage belum representatif:
   - Hanya file contoh bawaan (`ExampleUnitTest`, `ExampleInstrumentedTest`).

3. Coupling inisialisasi dependency masih manual di ViewModel:
   - Potensi sulit saat scale fitur dan testing.

4. Konfigurasi lingkungan koneksi backend sensitif terhadap setup emulator/device fisik.

### Implikasi Jika Tidak Diperbaiki

- Waktu debugging meningkat saat ada perubahan auth/network/navigation.
- Sulit melakukan refactor besar karena tidak ada safety net test.
- Risiko error berantai saat ada perubahan kecil di file sentral.

## Temuan Mendalam - Web Staff Vite

### Kekuatan

- Struktur domain cukup jelas (`services`, `stores`, `views`, `components`).
- Service layer sudah dipisahkan per domain.
- Router guard sudah tersedia untuk otorisasi akses.
- TypeScript sudah aktif dengan mode strict (meski ada relaksasi parsial).

### Risiko Maintenance

1. README awal belum mendeskripsikan arsitektur proyek nyata.
2. Quality gate belum eksplisit (script standar untuk check sebelum merge minim).
3. Potensi drift antara kontrak API dan tipe frontend jika tidak disiplin update berpasangan.
4. Belum ada standard test strategy untuk service/store kritikal.

### Implikasi Jika Tidak Diperbaiki

- Onboarding dev baru lambat.
- Bug regresi mudah lolos saat perubahan endpoint dan state flow.
- Konsistensi kualitas antar-kontributor menurun.

## Perubahan Yang Diterapkan Dalam Audit Ini

1. Web README dirombak menjadi dokumentasi operasional proyek.
2. Menambahkan script quality gate web:
   - `npm run typecheck`
   - `npm run check`
3. Menambahkan panduan maintenance khusus web:
   - `web-staff-vite/MAINTENANCE_GUIDE.md`
4. Menambahkan panduan maintenance khusus Android (non-invasive):
   - `mobileandroid/MAINTENANCE_GUIDE.md`

Semua perubahan dirancang non-breaking dan tidak mengubah behavior runtime Android.

## Roadmap Prioritas

### Prioritas 1 (Langsung)

- Terapkan quality gate sebagai syarat PR:
  - Web: `npm run typecheck` + `npm run check`
  - Android: `:app:assembleDebug` + `:app:testDebugUnitTest`

### Prioritas 2 (1-2 Sprint)

- Tambahkan unit test untuk alur kritikal:
  - Android: auth repository, borrowing repository.
  - Web: auth store, service kritikal (borrowing/fine).

### Prioritas 3 (Bertahap)

- Tingkatkan strictness TypeScript bertahap setelah perbaikan warning.
- Standarkan error mapping API lintas domain.
- Evaluasi DI framework Android setelah safety net test terbentuk.

## Definisi Sukses Maintenance

Dalam 4-6 minggu, target indikator:

- Waktu onboarding dev baru turun (dengan dokumen operasional baru).
- Regresi auth/navigation berkurang karena checklist merge disiplin.
- Perubahan endpoint backend lebih cepat disesuaikan karena kontrak tipe lebih tertib.
- Kepercayaan refactor meningkat karena test mulai menutup area kritikal.
