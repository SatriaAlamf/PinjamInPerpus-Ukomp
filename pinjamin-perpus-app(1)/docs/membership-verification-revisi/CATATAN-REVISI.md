# CATATAN REVISI — Formulir & Verifikasi Keanggotaan

Dokumen kerja untuk revisi field formulir (login, registrasi, pengajuan anggota),
konsep verifikasi identitas langsung, dan dashboard staff.

| Field | Nilai |
|---|---|
| Cakupan | `backend-laravel/`, `web-staff-vite/`, `mobileandroid/` |
| Sifat | Rancangan + audit kondisi aktual. **R1–R2 sudah diimplementasikan**; sisanya belum |
| Sumber | Pembacaan langsung model, migration, route, controller, view, dan Kotlin pada kondisi repo saat ini |

---

## 0. Keputusan atas pertanyaan terbuka

**Pertanyaan:** apakah pendaftaran langsung oleh staff harus sekaligus membuatkan
akun aplikasi?

**Keputusan: tidak wajib. Data anggota dibuat lebih dulu, akun aplikasi bersifat
opsional dan ditautkan kemudian.**

Alasannya, dan ini yang menentukan desain:

1. **Layanan fisik tidak boleh bergantung pada email/aplikasi.** Pengunjung yang
   datang ke meja sirkulasi harus bisa langsung jadi anggota dan meminjam buku
   hari itu juga.
2. **`members` adalah satu-satunya sumber kebenaran data anggota.**
   `membership_applications` hanya kotak masuk (intake) untuk jalur online.
   Pendaftaran staff tidak membuat baris pengajuan; ia langsung menulis ke
   `members`. Dengan begitu kedua jalur tetap menghasilkan standar data yang
   sama tanpa memaksa alur pengajuan palsu.
3. **`members.user_id` bersifat nullable**, jadi anggota tanpa akun sudah sah
   secara skema (`database/migrations/2024_01_02_000001_create_members_table.php`,
   `2026_09_20_000001_...` membuat `members.user_id` unik tapi nullable).

### 0.1 Tiga jalur pendaftaran yang harus didukung

| Jalur | Yang terjadi | `members.user_id` |
|---|---|---|
| A. Walk-in tanpa akun | Staff membuat data anggota, `member_id` terbit, anggota bisa meminjam di meja | `NULL` |
| B. Walk-in dengan akun baru | Staff membuat akun + data anggota; akun wajib ganti password saat login pertama, email diverifikasi lewat OTP | terisi |
| C. Pemilik akun yang sudah ada | Staff menautkan anggota ke akun existing lewat email (`use_existing_account`) | terisi |

Ketiganya sudah dirintis di `MemberController::store()` (flag `create_account`
dan `use_existing_account`). Sejak R7 default-nya `false`: pendaftaran walk-in
tidak lagi membuat akun/email kecuali petugas memilih "buat akun".

### 0.2 Klaim akun di kemudian hari

Aturan yang mengikat implementasi:

- Anggota yang didaftarkan tanpa akun menyimpan email/kontak di `members`.
- Bila orang tersebut mendaftar akun sendiri di aplikasi memakai email yang
  tercatat, sistem **harus menautkan** ke baris `members` itu, bukan membuat
  anggota kedua. Endpoint `POST /api/members/{member}/link-account` sudah ada
  dan bisa dipakai ulang untuk jalur ini.
- Satu orang = satu baris `members`. Kunci: `nik` unik dan `user_id` unik.
- Status akun (`users.status`) dan status keanggotaan (`members.status`) tetap
  terpisah, seperti sekarang.

---

## 1. Audit ringkas: apa yang sudah ada

Sudah sesuai usulan, tidak perlu dikerjakan ulang:

| Item | Bukti |
|---|---|
| Input email bertipe email | `mobileandroid/.../login/LoginScreen.kt:231`, `register/RegisterScreen.kt:287` (`KeyboardType.Email`) |
| Password + tombol tampil/sembunyikan | `LoginScreen.kt:282`, `RegisterScreen.kt:326,377` |
| Konfirmasi password | `RegisterScreen.kt` + validasi `confirmed` di `AuthController::register` |
| Verifikasi email OTP & lupa password OTP | `routes/api.php:105-118` (`verify-email`, `forgot-password`, `verify-reset-otp`, `reset-password`) |
| Minimal password 8 karakter di backend | `AuthController::register` (`min:8`, `max:64`) |
| Jenis identitas (KTP/KTM/Kartu Pelajar/SIM/Paspor) | `MembershipApplication` + validasi `identity_type` |
| Alur revisi/tolak pengajuan + alasan | `MembershipApplicationController`, `MembershipApplicationsModal.vue` (`action: revision/reject`) |
| Pencatatan petugas & waktu review | kolom `reviewed_by`, `reviewed_at` |
| Pendaftaran langsung oleh staff | `MemberController::store()` + `MembersView.vue` |
| Field institusi kondisional (NIS/NIM/NIP, NISN, nama sekolah) | `app/Support/MemberIdentity.php` (satu sumber pemetaan) |
| Pisah domain akun staff vs anggota | `hasStaffDomainRole()`, `staff-only` |

## 2. Audit ringkas: yang benar-benar masih kurang

| # | Kekurangan | Lokasi |
|---|---|---|
| G1 | NIK dulu wajib untuk semua kategori → **diperbaiki di R2** (kondisional KTP/KIA) | `MemberIdentity` |
| G2 | Foto identitas masih didukung & disimpan (`identity_photo_path`) | `IdentityStorageService`, `IdentityCardCapture.vue` |
| G3 | Belum ada tanggal lahir, jenis kelamin, kode pos, wilayah bertingkat | `members`, `membership_applications` (tidak ada kolomnya) |
| G4 | Belum ada jejak verifikasi fisik: metode, petugas pemeriksa, waktu, hasil | hanya `reviewed_by/reviewed_at` pada pengajuan |
| G5 | NIK dulu dikirim mentah ke semua staff → **diperbaiki di R5**: `nik` hanya untuk pemegang izin `members.identity.view`, selain itu `nik_masked` | `Member::toArray`, `User::canViewFullNik` |
| G6 | Audit log anggota baru mencakup `member.created`, `member.account_linked`, `member.password_reset`; perubahan data dan hasil verifikasi identitas belum tercatat | `AuditLogger`, `MemberController` |
| G7 | Status keanggotaan dulu belum punya `kedaluwarsa` → **diperbaiki di R6** (enum + command `members:expire`) | enum `members.status` |
| G8 | Kebijakan password dulu lebih ketat dari usulan (wajib huruf **dan** angka) → **diperbaiki di R3** | `AuthController` |
| G9 | **UI pengajuan anggota di aplikasi Android belum ada** — hanya ada `AuthViewModel.requestMembership`, tidak ada layar yang memanggilnya (`apply-membership`/`membership` ada di `ApiService`, `AuthRepository`) | `mobileandroid/.../ui/screens/` |
| G10 | Form staff belum punya jenis identitas & pilihan dokumen yang diperiksa | `MembersView.vue` |

---

## 3. Daftar pekerjaan revisi (revisi dari 23 item)

Urutan ini disusun agar skema berubah lebih dulu, lalu backend, lalu UI.
Item yang sudah selesai tidak dimasukkan lagi.

### Fase 1 — Skema & backend data anggota

- [x] R1. Migrasi `members`: `date_of_birth`, `gender`, `province_code/name`,
      `city_code/name`, `district_code/name`, `village_code/name`, `postal_code`,
      `membership_expires_at`, `identity_verified_at`, `identity_verified_by`,
      `identity_verification_method`, `identity_checked_type`, `identity_type`,
      `identity_number`. Kolom kependudukan yang sama ditambahkan ke
      `membership_applications` agar jalur online bisa membawa data yang sama.
      → `database/migrations/2026_12_07_000001_add_profile_and_verification_fields_to_members.php`,
      `app/Support/MemberProfile.php`
- [x] R2. Kebijakan NIK kondisional lewat `MemberIdentity` (D-NIK-6): NIK wajib
      hanya untuk KTP/KIA; dokumen lain memakai nomor dokumennya sendiri.
      Berlaku di `apply`, `revise`, `store`, dan `update`.
- [x] R3. Password: minimal 8 karakter, tanpa `letters()->numbers()`; tetap
      `confirmed` + `max:64`. Berlaku di register, reset, set-password,
      change-password (staff & anggota), pembuatan akun oleh staff, dan
      `link-account`.
- [x] R4. Audit log `members.updated` (dengan NIK tersamar) dan
      `members.identity_verified` lewat `AuditLogger`. Verifikasi dicatat oleh
      endpoint `POST /api/members/{member}/verify-identity`
      (`permission:members.update`): jenis dokumen yang diperiksa, petugas,
      waktu, metode `physical_document`, dan catatan opsional.
- [x] R5. Masking NIK: `nik` penuh hanya untuk pemegang izin
      `members.identity.view`; staff lain menerima `nik_masked`
      (`3273**********89`). Penyaringan terjadi di `Member::toArray` sehingga
      daftar, detail, pencarian, dan relasi sirkulasi ikut aman. Pengajuan
      keanggotaan: pemilik melihat NIK sendiri, staff mengikuti izin.
      Izin baru ditambahkan ke `RolePermissionSeeder` (member_manager;
      admin lewat bypass; kasir tidak).
- [x] R6. Status keanggotaan `expired` + command `members:expire`
      (mendukung `--dry-run` dan `--date=`), idempoten, mencatat audit
      `membership.expired`. Status akun tidak disentuh. Anggota kedaluwarsa
      boleh mengajukan keanggotaan lagi, dan persetujuan mengosongkan masa
      berlaku lama yang sudah lewat.
- [x] R7. Default `MemberController::store` `create_account=false` (lihat §0).
      Dashboard staff tetap mengirim nilai eksplisit, jadi perilaku UI belum
      berubah sampai form "tanpa akun" dijadikan default di R17.

### Fase 2 — Formulir & validasi

- [x] R8. Field formulir anggota sesuai tabel §4 di dashboard staff: jenis
      identitas, NIK/nomor dokumen, tanggal lahir, jenis kelamin, wilayah,
      kode pos, institusi kondisional. Formulir mobile menyusul di R14.
- [x] R9. Dropdown wilayah bertingkat (provinsi → kota → kecamatan →
      kelurahan) lewat API pihak ketiga wilayah.id (kode BPS), cache 24 jam,
      plus **mode isi manual** bila API/jaringan gagal agar pendaftaran di meja
      tidak pernah terblokir. → `src/services/regionService.ts`,
      `src/components/common/RegionSelect.vue`
- [x] R10. Date picker tanggal lahir, numeric untuk NIK/NISN/kode pos, dan
      validasi nomor telepon format Indonesia di form staff.
- [x] R11. Field institusi kondisional per jenis anggota tetap dipakai
      (`institutionalTypeFor`, `requiresNisn`, `requiresInstitutionName`).
- [x] R12. Pesan kesalahan autentikasi spesifik: "Email ini belum terdaftar..."
      vs "Kata sandi salah..." (kode `email_not_registered` / `invalid_password`),
      pesan validasi email spesifik, web staff memakai pesan backend, dan di
      Android password dikosongkan saat gagal sementara email tetap.
      Throttle + log kegagalan tetap sama untuk kedua jalur.
- [x] R13. Kewajiban/kamera unggah foto identitas dihapus dari form staff.
      Backend masih membaca data lama (`identity_card`) tetapi tidak lagi
      meminta unggahan baru.

### Fase 3 — Alur verifikasi & UI mobile

- [x] R14. Layar pengajuan anggota di Android: jenis anggota, data identitas
      (NIK kondisional), tanggal lahir (date picker), jenis kelamin, wilayah
      bertingkat via wilayah.id + mode isi manual, kode pos, field institusi
      kondisional, dan kirim pengajuan. Entry: Pengaturan → Keanggotaan.
      → `ui/screens/membership/MembershipApplicationScreen.kt`,
      `ui/viewmodel/MembershipApplicationViewModel.kt`, `data/remote/WilayahApi.kt`
- [x] R15. Status akun vs status keanggotaan ditampilkan terpisah: layar
      keanggotaan menampilkan status pengajuan (menunggu / perlu perbaikan /
      ditolak / aktif) tanpa menyentuh status akun.
- [x] R16. Instruksi "datang ke perpustakaan membawa identitas asli" tampil
      pada status menunggu dan setelah pengajuan terkirim.

### Fase 4 — Dashboard staff

- [x] R17. Form pendaftaran langsung dengan tiga pilihan akun (§0.1). Default
      form = **tanpa akun**; "buat akun baru" harus dipilih eksplisit.
- [x] R18. Pilihan jenis dokumen identitas yang diperiksa + checkbox
      "dokumen asli sudah diperiksa" yang wajib dicentang (ditegakkan juga di
      backend lewat `identity_check_confirmed`).
- [x] R19. Koreksi data pengajuan oleh staff sebelum menyetujui: nama, telepon,
      alamat, jenis anggota, jenis/nomor dokumen, NIK, dan data kependudukan.
      Koreksi divalidasi dengan aturan identitas yang sama (D-NIK-6, nomor
      institusi, kolom sekolah) lalu ikut tersalin ke anggota saat disetujui.
- [x] R20. Catat petugas, waktu, metode verifikasi; tampilkan status verifikasi
      di detail anggota (modal "Verifikasi Identitas" di `MembersView.vue`).
- [x] R21. Penolakan/permintaan perbaikan wajib beralasan: backend `min:5`
      (tetap), UI menonaktifkan tombol kirim sampai alasan ≥5 karakter dan
      menampilkan petunjuk/penghitung karakter.
- [x] R22. Halaman riwayat anggota: endpoint `GET /api/members/{member}/audit-logs`
      (`permission:members.view`) + modal "Riwayat" di detail anggota yang
      menampilkan aksi, pelaku, waktu, kolom yang berubah, dan catatan.
      NIK tersamar sejak ditulis ke log.
- [x] R23. Tautkan akun existing ke anggota: tombol "Tautkan Akun" di detail
      anggota memanggil `POST /members/{member}/link-account`; alur diuji oleh
      `HybridLibraryEndpointsTest::test_account_can_be_linked_to_accountless_member`.

---

## 4. Definisi field anggota (satu standar)

| Field | Jenis | Wajib | Catatan |
|---|---|---|---|
| Nama lengkap | Text | Ya | Sesuai identitas |
| Jenis identitas | Dropdown | Ya | KTP, KIA, Kartu Pelajar, KTM, SIM, Paspor |
| NIK / nomor identitas | Numeric | Kondisional | 16 digit bila KTP/KIA; bukan syarat semua kategori |
| Tanggal lahir | Date picker | Ya | Tidak boleh input teks |
| Jenis kelamin | Dropdown | Tidak | L/P |
| Nomor telepon | Phone | Ya | `^(08\|+62)\d{8,12}$` (sudah dipakai) |
| Email | Email | Kondisional | Wajib bila akun aplikasi dibuat |
| Jenis anggota | Dropdown | Ya | Pelajar, Mahasiswa, Umum (Dosen sudah ditutup) |
| Institusi/sekolah | Text | Kondisional | Siswa & Mahasiswa |
| NIS/NIM | Numeric | Kondisional | Mengikuti `MemberIdentity::allowedTypes` |
| NISN | Numeric | Kondisional | Khusus Siswa, 10 digit |
| Provinsi → Kelurahan | Dropdown bertingkat | Ya | Disimpan sebagai kode + nama |
| Kode pos | Numeric | Ya | 5 digit |
| Alamat lengkap | Textarea | Ya | Jalan, nomor, RT/RW |
| Status verifikasi | Read-only | — | Diisi sistem dari hasil pemeriksaan staff |

---

## 5. Yang tidak dikerjakan (keputusan tetap)

1. Tidak ada unggah/simpan foto KTP. Verifikasi = dokumen asli dilihat petugas.
2. NIK tidak wajib untuk semua kategori; hanya bila kebijakan perpustakaan
   mensyaratkannya dan jenis identitasnya memang bernomor NIK.
3. OTP hanya membuktikan kepemilikan email, bukan pengganti verifikasi identitas.
4. Pendaftaran online tetap boleh, tetapi keanggotaan menunggu verifikasi fisik.
5. Tidak ada anggota ganda: satu baris `members` per orang.

### 5.1 D-NIK-6 — NIK kondisional (ditetapkan saat R2)

- Jenis dokumen yang dikenali: `KTP`, `KIA`, `KTM`, `Kartu Pelajar`, `SIM`, `Paspor`.
- NIK wajib **hanya** untuk `KTP` dan `KIA`. Untuk dokumen lain, nomor pada
  dokumen itu (`identity_number`, atau `institutional_number` bila nomornya
  sekaligus NIS/NIM/NIP) yang wajib diisi.
- Jalur lama yang belum mengirim jenis dokumen tetap berjalan: tidak ada field
  identitas yang dipaksa.
- Satu sumber aturan: `MemberIdentity::nikRules()`, `requiresNik()`,
  `assertIdentityDocument()`, `normalizeIdentityType()`.

## 6. Risiko yang perlu dijaga saat implementasi

### 6.0 Catatan setelah R4–R6, R8–R13

- **Sumber data wilayah: API pihak ketiga `wilayah.id`** (kode BPS) sesuai
  keputusan revisi, dengan cache 24 jam dan mode isi manual saat offline. Bila
  kelak aplikasi wajib jalan tanpa internet, pindahkan dataset ke tabel
  `regions` + endpoint server agar web dan Android berbagi sumber yang sama.
- Command `members:expire` hanya menandai baris yang `membership_expires_at`-nya
  sudah lewat; **durasi keanggotaan belum ditetapkan**. Saat kebijakan
  ditetapkan, isi `membership_expires_at` di persetujuan/pendaftaran.
- Persetujuan pengajuan mengosongkan `membership_expires_at` lama yang sudah
  lewat agar anggota yang diperpanjang tidak langsung `expired` lagi.
- Dashboard staff sudah menampilkan status `Kedaluwarsa` dan memasukkannya ke
  daftar default. Tombol aktif/blokir belum menangani perpanjangan.
- NIK tetap dicari utuh di endpoint pencarian (hasil tersamar); batasi bila
  dianggap bocor.

### 6.0 Catatan setelah R5

- Pencarian anggota tetap boleh memakai NIK (staff perlu mencocokkan di meja);
  hasilnya tetap tersamar, tetapi keberadaan nomor bisa terkonfirmasi lewat
  hasil pencarian. Bila dianggap bocor, batasi pencarian NIK penuh ke pemegang
  `members.identity.view`.
- Form `MembersView.vue` masih mewajibkan 16 digit NIK untuk semua pendaftaran
  baru (validasi klien). Backend sudah kondisional (D-NIK-6), jadi UI harus
  menyesuaikan di R8.

- R2 mengubah aturan yang saat ini `required` di **dua** tempat; keduanya harus
  membaca `MemberIdentity`, jika tidak aturan akan bercabang.
- Data lama berisi NIK penuh; masking (R5) butuh pemetaan izin agar staff lama
  tidak kehilangan fungsi pencarian.
- Menghapus unggah foto (R13) harus tetap menangani baris lama yang sudah punya
  `identity_photo_path` — jangan hapus file otomatis tanpa keputusan kebijakan.
