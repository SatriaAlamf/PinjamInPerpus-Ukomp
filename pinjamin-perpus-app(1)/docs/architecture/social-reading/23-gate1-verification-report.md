# Phase 1 — Laporan Verifikasi Gate G-1

> Status: **LULUS dengan satu catatan** (uji UI di perangkat setelah refactor belum diulang karena layar perangkat terkunci).
> Tanggal: 29 November 2026.

---

## 1. Hasil Ringkas

| Pemeriksaan | Alat | Hasil |
|---|---|---|
| Unit test ViewModel Android | `./gradlew :app:testDebugUnitTest` (JDK 21) | **21 test lulus** |
| Matriks otorisasi backend | `php artisan test tests/Feature/Social/AuthorizationMatrixTest.php` | **14 test, 61 assertion lulus** |
| Suite backend penuh | `php artisan test` | **377 lulus, 1 skipped, 1.326 assertion** |
| Upload avatar end-to-end | HTTP + storage nyata | 200 → file `webp` tersaji 200 → hapus 204 |
| UI di perangkat | ADB + screenshot | Menu & layar Profil Sosial tampil, data backend termuat |
| UI setelah refactor VM | ADB (proses app) | Proses hidup (pid aktif), tidak ada `FATAL EXCEPTION`; layar perangkat terkunci saat pengecekan |

## 2. Unit Test ViewModel (AN-12)

21 test di `app/src/test/java/.../ui/viewmodel/`:

- `SocialProfileViewModelTest` (7): load sukses + `SocialSessionStore`, load gagal, update profil sukses/gagal, username error terpisah, capabilities membership tersimpan, `clearMessage`.
- `SocialListViewModelTest` (4): pagination append + dedupe, halaman terakhir tidak memicu request, toggle follow, hapus pengikut.
- `PublicProfileViewModelTest` (5): follow, unfollow saat sudah mengikuti, status `requested`, blokir sukses/gagal.
- `PrivacySettingsViewModelTest` (4): load sukses/gagal, simpan sukses, simpan gagal.

Perubahan pendukung:
- `SocialDataSource` (interface) + `SocialRepository : SocialDataSource`.
- Keempat ViewModel kini `ViewModel` biasa dengan repository disuntikkan (bukan `AndroidViewModel`), sehingga dapat diuji di JVM tanpa Android framework.
- `SocialSessionStore` (AN-01) menyimpan profil terakhir + capabilities; dibersihkan di `AuthViewModel.logout()`.
- Dependensi `kotlinx-coroutines-test` + `MainDispatcherRule`.

> Catatan lingkungan: task `testDebugUnitTest` gagal dibuat pada JDK 24 (AGP 8.11). Test dijalankan dengan JDK 21 (`-Dorg.gradle.java.home="C:/Program Files/Android/Android Studio/jbr"`). Ini masalah toolchain lokal, bukan kode.

## 3. Matriks Otorisasi (BE-13)

`AuthorizationMatrixTest` memeriksa:

1. **23 endpoint terproteksi** menolak permintaan tanpa token → 401.
2. Profil publik tetap dapat dibaca tanpa token → 200.
3. Guest **tanpa baris member** tetap bisa follow (account ≠ membership).
4. Guest tidak mendapat `can_create_list` / `can_rate`.
5. `removeFollower` hanya untuk pemilik; aktor lain → 404.
6. Accept/reject hanya oleh target; cancel hanya oleh requester → 404.
7. Blokir menutup profil, relationship, dan daftar (dua arah) → 404.
8. Blokir diri sendiri → 422.
9. Daftar pengikut `private` → 403 `forbidden_visibility`.
10. Daftar mengikuti `followers` → 403 untuk stranger, 200 untuk pengikut.
11. Profil `private` → 404 untuk stranger, 200 untuk pengikut.
12. Mute tidak menyembunyikan konten (`relationship.muted = true`).

## 4. Avatar End-to-End

- `POST /api/mobile/social/profile/avatar` dengan data URI PNG 128×128 → **200**, `avatar_url` menunjuk `storage/avatars/u11_*.webp` (re-encode WebP oleh `AvatarStorageService`).
- URL lokal `http://127.0.0.1:8000/storage/avatars/...` → **200** (symlink `public/storage` ada).
- `DELETE /api/mobile/social/profile/avatar` → **204**, file terhapus.
- Token uji dibuat lalu dihapus kembali.

## 5. Uji UI di Perangkat

Sudah terbukti sebelumnya: menu **Profil Sosial** muncul, layar memuat `@satriaalm` dari backend, tab Ringkasan/Buku/Daftar/Rating tampil satu baris setelah perbaikan label.

Setelah refactor ViewModel, APK dibangun ulang dan dipasang; proses aplikasi berjalan tanpa `FATAL EXCEPTION`. Namun layar perangkat terkunci saat verifikasi visual ulang, jadi tangkapan layar terakhir tidak bisa diambil.

## 6. Keterbatasan yang Ditemukan

1. **Belum ada jalan menemukan pengguna lain di UI.** Follow/blokir/mute hanya bisa dicapai lewat daftar pengikut/mengikuti, yang masih kosong. Pencarian pengguna belum ada di Phase 1 — perlu diputuskan apakah masuk Phase 2 atau Phase 6.
2. **Uji UI follow/blokir antar dua akun belum dilakukan**; perilaku ini baru terbukti di level API/feature test.
3. Unit test belum mencakup 401 → logout event (T-AVM-10) dan membership 403 (T-AVM-08 penuh).

## 7. Tindak Lanjut yang Sudah Dikerjakan — Pencarian Pengguna (ADR-SR-023)

Keterbatasan #1 (tidak ada jalan menemukan pengguna) sudah ditutup:

- **Backend:** `GET /api/mobile/social/search/users?q=` (auth + throttle `social-read`), `FollowService::paginateSearch()`, `UserSearchTest` **8 test** — menolak `q < 2`, mencocokkan username & nama tampilan, mengecualikan diri sendiri, `hide_from_search`, akun non-aktif, blokir dua arah, serta menempatkan username persis di urutan pertama.
- **Matriks otorisasi** diperluas ke 24 endpoint (tambah U-01) → tetap 401 tanpa token.
- **Android:** `SocialSearchViewModel` (debounce 350 ms, pagination, toggle follow optimistis) + `SocialSearchScreen`, dibuka dari ikon cari di layar Profil Sosial. **5 unit test** baru → total **26 unit test** lulus.
- **Suite backend:** **385 passed, 1 skipped, 1.351 assertion**.
- **Perangkat:** layar pencarian terbukti tampil dengan empty state ("Ketik minimal 2 karakter…") dan keyboard aktif; pengujian ketik otomatis terhenti karena perangkat dipakai pengguna lain (aplikasi lain merebut fokus).

Catatan perilaku: hasil pencarian menampilkan profil privat juga (username bukan rahasia), tetapi isinya tetap 404 sampai diikuti.

## 8. Rekomendasi Berikutnya

1. Coba manual di perangkat: Profil → Profil Sosial → ikon cari → ketik `ndoggo` → ikuti/buka profil.
2. Lanjut Phase 2 (Collection & Reading List): migrasi `user_book_entries`, `reading_lists`, `reading_list_items`, `reading_list_follows`.
