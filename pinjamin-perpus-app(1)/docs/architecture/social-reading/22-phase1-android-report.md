# Phase 1 — Laporan Implementasi Android (Profil Sosial & Relasi)

> Status: **SELESAI untuk lingkup Phase 1 Android** (`A-SR-01..09`).
> Verifikasi: `./gradlew :app:compileDebugKotlin` → **BUILD SUCCESSFUL (EXIT 0)**.
> Backend acuan: `21-phase1-backend-report.md` (24 endpoint `/api/mobile/social/*`).
> Belum diuji di emulator/perangkat; yang diverifikasi baru kompilasi + kesesuaian kontrak JSON.

---

## 1. File yang Ditambahkan

| Area | Berkas | Isi |
|---|---|---|
| DTO | `data/remote/response/SocialResponses.kt` | `SocialProfileResponse`, relationship/stats/tabs/capabilities/counts, `SocialUserSummaryResponse`, `SocialFollowResultResponse`, `SocialPrivacyResponse`, request bodies, `SocialPaginatedResponse<T>` |
| Repository | `data/repository/SocialRepository.kt` | 24 operasi + `SocialFailure(message, code, status)`; error backend (`message`, `errors.*`) dipetakan ke Result |
| VM | `ui/viewmodel/SocialProfileViewModel.kt` | Profil sendiri: load/refresh, update bio & nama, ubah username, upload avatar |
| VM | `ui/viewmodel/PublicProfileViewModel.kt` | Profil publik: follow/unfollow, block, mute |
| VM | `ui/viewmodel/SocialListViewModel.kt` | 5 jenis daftar (followers/following/requests/blocks/mutes), paginasi, filter mutual & belum-follow-back, aksi baris |
| VM | `ui/viewmodel/PrivacySettingsViewModel.kt` | Baca/simpan visibilitas + toggle |
| Komponen | `ui/components/social/SocialComponents.kt` | `SocialAvatar`, `SocialFollowButton`, `SocialUserRow`, `SocialEmptyState`, `SocialErrorState`, `SocialSectionTitle` |
| Layar | `ui/screens/social/SocialProfileScreen.kt` | Tab Ringkasan/Buku/Daftar/Rating, statistik, pintasan pengaturan |
| Layar | `ui/screens/social/PublicProfileScreen.kt` | Header publik, state terkunci, menu mute/blokir + dialog konfirmasi |
| Layar | `ui/screens/social/SocialEditProfileScreen.kt` | Avatar (picker → base64 data URI), bio 300 char, username 3–20 char |
| Layar | `ui/screens/social/PrivacySettingsScreen.kt` | 5 selector visibilitas + 2 switch |
| Layar | `ui/screens/social/SocialUserListScreen.kt` | Satu layar untuk 5 jenis daftar, pencarian, filter, muat lebih banyak |

## 2. File yang Diubah

| Berkas | Perubahan |
|---|---|
| `data/remote/ApiService.kt` | +24 deklarasi Retrofit (`mobile/social/...`) |
| `ui/navigation/Navigation.kt` | +9 `Screen` (SocialProfile, SocialEditProfile, SocialPrivacy, SocialFollowRequests, SocialBlockedUsers, SocialMutedUsers, PublicProfile, SocialFollowers, SocialFollowing) + composable-nya |
| `ui/screens/profile/ProfileScreen.kt` | Menu "Profil Sosial" + parameter `onSocialProfileClick` |

## 3. Kesesuaian Kontrak dengan Backend

Dicek langsung terhadap controller/resource backend:

- `GET profile/me` → `ProfileResource`: `user_id`, `username`, `display_name`, `bio`, `avatar_url`, `is_self`, `profile_visibility`, `relationship{status,mutual,followed_by,following,requested,muted,blocked}`, `stats{books_read,followers,following,lists,borrow_count}`, `tabs{overview,books,lists,ratings}`, `capabilities{...}`, `counts`, `pending_follow_requests`, `unread_notifications` — cocok 1:1 dengan `SocialProfileResponse`.
- Follow/unfollow → `status` (`following`/`requested`/`not_following`), `followers_count`, `mutual`, `request_id`; HTTP 202 saat `requested` — tombol membedakan "Ikuti" / "Mengikuti" / "Diminta".
- Daftar → `{success,message,data[],pagination{current_page,last_page,per_page,total,from,to}}` — cocok dengan `SocialPaginatedResponse` + `PaginationInfo`.
- Privasi → 8 field sesuai `PrivacySettingsResource`.
- Avatar → `avatar_base64` menerima data URI `data:image/(jpeg|png|webp);base64,...` yang persis dikirim `SocialEditProfileScreen`.
- 403 `forbidden_visibility` pada daftar ditangkap sebagai `SocialFailure.status == 403` → layar menampilkan state "terkunci", bukan error generik.

## 4. Perilaku UI Penting

- **Guest**: boleh lihat profil, follow, atur privasi, blokir/mute. Banner keanggotaan tampil di tab Ringkasan; tab Buku/Daftar/Rating hanya placeholder (fase berikutnya).
- **Profil privat**: bila `tabs.overview == false` dan bukan pemilik → kartu "Profil ini bersifat privat" dengan ajakan follow, bukan konten kosong.
- **Blokir**: konfirmasi dialog → sukses → kembali ke layar sebelumnya (backend mengembalikan 404 untuk target terblokir, jadi UI tidak pernah menampilkan profil terblokir).
- **Ubah username**: input difilter `a-z0-9._`, tombol nonaktif bila <3/>20 karakter atau sama dengan username lama; error validasi backend tampil di `supportingText`.
- **Avatar**: batas 2 MB di klien (sama dengan `social.avatar.max_kb=2048`); pesan snackbar bila gagal baca/terlalu besar.
- **Tab bar bawah tetap 4 item** — Profil Sosial masuk sebagai menu di dalam Profil.

## 5. Penyimpangan / Catatan

1. **`SocialSessionState` belum dibuat.** State sesi sosial masih diturunkan dari respons `profile/me`; belum ada cache lintas layar. Ini tidak menghalangi Phase 1, tetapi akan dibutuhkan saat badge notifikasi global (Phase 4) — dicatat sebagai AN-01 sisa.
2. **`SafeCall.kt` tidak dibuat terpisah**; pemetaan error dipusatkan di `SocialRepository.call/unit/callPaged`. Fungsinya setara, jumlah file lebih sedikit.
3. **Deep link profil (`@username`) belum didaftarkan** — butuh App Links + halaman web publik (UD-06, Phase 6).
4. **Belum ada unit test VM** (`AN-12`) dan belum dijalankan di perangkat. Verifikasi baru pada tingkat kompilasi.
5. **Tab Buku/Daftar/Rating sengaja placeholder** karena endpoint koleksi/daftar/rating baru ada di Phase 2/3.

## 6. Langkah Berikutnya

1. Jalankan aplikasi di emulator, uji alur: login → Profil → Profil Sosial → Edit (bio/username/avatar) → Privasi → Pengikut → Profil publik → Follow/Blokir.
2. Tambah unit test VM dengan fake repository (`T-AVM-01..03, 08`).
3. Lanjut Phase 2 (reading collection) atau Phase 3 (rating/komentar) sesuai prioritas.
4. Commit Phase 1 (backend + Android + dokumen) setelah gate G-1.
