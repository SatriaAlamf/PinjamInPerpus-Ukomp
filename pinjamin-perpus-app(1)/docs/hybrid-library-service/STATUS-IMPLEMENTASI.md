# STATUS IMPLEMENTASI — Hybrid Library Service

Dokumen ini adalah **catatan otoritatif** keadaan kode. Dokumen lain di folder
ini (`ANALISIS-*`, `AUDIT-*`, `BUSINESS-RULES`, `SPESIFIKASI-*`,
`IMPLEMENTATION-ROADMAP`, `USER-FLOW`) adalah **audit dan rencana** yang ditulis
sebelum implementasi; pernyataan "read-only" di dalamnya berlaku untuk tanggal
dokumen itu dibuat, bukan untuk keadaan kode sekarang. Bila ada perbedaan,
dokumen ini yang berlaku.

| Field | Keterangan |
|---|---|
| Tanggal implementasi | 15 November 2026 |
| Status | **Sebagian diimplementasikan** (Phase 1 dan 2 + identitas anggota) |
| Test backend | 108 lulus / 394 asersi (baseline sebelum pekerjaan: 42 / 180) |
| Test frontend | `npm run typecheck` dan `npm run build` hijau (tidak ada test runner) |
| Build mobile | `:app:compileDebugKotlin` hijau |
| Permission slug baru | **0** (tetap 60, dijaga oleh test) |
| Migrasi baru | 5 |

## 1. Yang sudah diimplementasikan

### Skema database

| Migrasi | Isi |
|---|---|
| `2026_11_16_000001_add_hybrid_service_columns_to_circulation_tables` | `borrowings.source`, `borrowings.condition_on_loan`, `borrowings.received_by`, `extension_requests.source` |
| `2026_11_16_000002_create_transaction_audit_logs_table` | Tabel audit append-only (hanya `created_at`) |
| `2026_11_16_000003_add_search_indexes_to_members_table` | Index `name`, `phone` untuk pencarian di meja |
| `2026_11_16_000004_make_email_nullable_in_members_table` | `members.email` nullable (anggota tanpa akun). Unique index dipertahankan. |
| `2026_11_16_000005_add_identity_fields_to_members_table` | `nik`, `institutional_type`, `institutional_number` di `members` **dan** `membership_applications`, plus backfill nomor institusi dari pengajuan lama |

Model stok **tidak berubah**: `books.stock` tetap total salinan,
`available_stock` tetap accessor turunan (`max(0, stock - borrowed_count)`).
Tidak ada tabel `book_copies` dan tidak ada kolom `available_stock` tersimpan.

### Identitas anggota (D-NIK-1 … D-NIK-5)

Keputusan yang diambil dan alasannya. Tidak ada yang perlu diputuskan ulang.

| Kode | Keputusan | Alasan |
|---|---|---|
| **D-NIK-1** | Satu kolom generik `institutional_number` + penanda `institutional_type` (`NIS`/`NIM`/`NIP`/`NIDN`). Siswa=NIS, Mahasiswa=NIM, Dosen=NIP atau NIDN, Umum=tidak ada. | Tiga kolom terpisah (`nis`, `nim`, `nip`) berarti dua kolom selalu NULL dan setiap penambahan tipe berikutnya menambah kolom lagi. Penanda sengaja dinamai `institutional_type`, **bukan** `identity_type`, agar tidak tertukar dengan `membership_applications.identity_type` yang berarti **jenis dokumen** (KTP/KTM/Kartu Pelajar/SIM/Paspor). |
| **D-NIK-2** | `nik` wajib saat pendaftaran **baru**; kolomnya `nullable` di database. | Data lama tidak punya sumber NIK sama sekali. Membuat kolom NOT NULL akan menggagalkan migrasi pada data produksi dan memblokir walk-in yang belum sempat didata. |
| **D-NIK-3** | `nik` unik antar-anggota; NULL boleh berulang. | Preseden yang sama sudah dipakai `admins.nip_nik`. Satu NIK = satu orang mencegah anggota ganda. MySQL/SQLite sama-sama mengizinkan banyak NULL pada unique index. |
| **D-NIK-4** | Siswa **wajib** `nisn` (tepat 10 digit). Siswa dan Mahasiswa **wajib** `institution_name` (nama sekolah / universitas). Umum menolak keduanya; tipe selain Siswa menolak `nisn`. Kedua kolom `nullable` di database. | NISN satu-satunya nomor yang membedakan siswa antar-sekolah, dan NIS saja tidak unik lintas sekolah. Nama sekolah/universitas dibutuhkan untuk verifikasi saat walk-in tanpa akun. Kolom tetap nullable karena data lama tidak memilikinya dan walk-in harus bisa didaftarkan lebih dulu — kewajiban ditegakkan di lapisan validasi, bukan NOT NULL. |
| **D-NIK-5** | Kategori `Dosen / Peneliti` dihapus dari pilihan pendaftaran. `MemberIdentity::SELECTABLE_TYPES = ['Siswa','Mahasiswa','Umum']`. Baris `membership_types` DOSEN **dinonaktifkan** (`is_active = false`), **tidak** dihapus. | Menghapus barisnya akan memutus FK `members.membership_type_id` dan `membership_applications.membership_type_id` milik data lama. Menonaktifkan sudah cukup untuk menghilangkannya dari daftar pilihan mobile maupun staf, sementara baris lama tetap terbaca dan bisa dirawat. Enum `members.type` masih memuat `Dosen` untuk alasan yang sama; validasi hanya menolak tipe ini **saat tipenya benar-benar berubah**, sehingga edit data lama tidak gagal. |

Migrasi: `2026_11_23_000006_add_school_fields_and_retire_dosen` — menambah
`nisn` (10) dan `institution_name` (150) di `members` **dan**
`membership_applications`, lalu menonaktifkan baris `membership_types` ber-kode
`DOSEN`/`DOSEN_PENELITI`.

Satu-satunya sumber aturan ini: `app/Support/MemberIdentity.php`
(`SELECTABLE_TYPES`, `allowedTypes`, `defaultType`, `requiresNumber`,
`requiresNisn`, `requiresInstitutionName`, `institutionNameLabel`,
`assertSelectableType`, `assertSchoolFields`, `normalizeNik`, `normalizeNisn`,
`assertInstitutionalNumber`, `fromMembershipTypeName`). Jangan menduplikasi
peta tipe→nomor di tempat lain.

**Foto kartu identitas — di luar sistem (sementara):** web staf
(`components/common/IdentityCardCapture.vue`) dan mobile
(`ui/components/IdentityCardCapture.kt`) hanya menyediakan **kamera**:
- web: `getUserMedia` (webcam komputer) **atau** `<input capture="environment">`
  yang membuka kamera perangkat lain (HP/tablet), bukan galeri;
- mobile: pratinjau CameraX sebaris, hasil disimpan ke `cacheDir` saja.

Tidak ada endpoint unggah, tidak ada kolom database, tidak ada panggilan API.
Gambarnya hidup di memori/berkas sementara lalu hilang, sehingga **pendaftaran
lolos tanpa foto**. Menyambungkannya ke penyimpanan adalah pekerjaan terpisah
dan butuh keputusan bisnis soal retensi serta akses berkas identitas.

**Normalisasi:** spasi, titik, dan tanda hubung dibuang dari NIK **sebelum**
validasi `digits:16` di semua jalur (staf, `apply`, `revise`). Tanpa ini,
petugas yang mengetik `3273 0101 0001 0001` akan ditolak padahal angkanya benar.

**`members.type` kanonik:** enum kolom ini hanya menerima
`Siswa`/`Mahasiswa`/`Dosen`/`Umum`, sedangkan `membership_types.name` berisi
`Pelajar` dan `Dosen / Peneliti`. Empat tempat dulu menulis nama membership type
mentah ke enum — di MySQL itu error. Semuanya kini melewati
`MemberIdentity::fromMembershipTypeName()`.

**Nomor tidak lagi hilang saat disetujui:** `staffReview()` sebelumnya tidak
menyalin nomor identitas dari pengajuan ke anggota. Sekarang `nik`,
`institutional_type`, dan `institutional_number` ikut disalin, dan NIK yang
sudah dimiliki anggota lain dilaporkan sebagai **422**, bukan 500.

### Service baru

- `app/Services/Circulation/LoanService.php` — satu sumber aturan sirkulasi:
  `quote`, `availableStock`, `createLoan`, `confirmLoan`, `cancelLoan`,
  `returnLoan`, `extendLoan`, `assertCanBorrow`.
  Semua mutasi dibungkus `DB::transaction` dengan urutan lock tetap
  (`books` lalu `members`) dan validasi ulang **di dalam** lock.
- `app/Services/Audit/AuditLogger.php` — penulis tunggal
  `transaction_audit_logs`. Pelaku eksplisit menang atas guard aktif; kanal
  diturunkan dari jenis pelaku (`staff` → `web_staff`, `member` → `mobile`).
- `app/Support/MemberIdentity.php` — aturan identitas anggota (lihat di atas).
- `app/Models/TransactionAuditLog.php` — model audit baru.

### Endpoint baru

| Method | Path | Izin yang dipakai |
|---|---|---|
| `GET` | `/api/borrowings/quote` | `borrowings.view` |
| `POST` | `/api/borrowings/{borrowing}/extend` | `borrowings.approve` |
| `GET` | `/api/members/search` | `members.view` |
| `POST` | `/api/members/{member}/link-account` | `members.create` |

Tidak ada permission slug baru. Fitur menumpang izin yang sudah ada.

`POST /api/borrowings` menerima `auto_confirm` + `book_condition`.
Tanpa `auto_confirm`, perilaku lama (`pending`) tetap dipertahankan sehingga
klien lama tidak rusak.

`GET /api/fines` kini mengirim blok `meta` berisi agregat
(`total_outstanding`, `total_issued`, `unpaid_count`) yang dihitung atas
**seluruh hasil filter**, bukan hanya halaman aktif. Kunci `meta` hanya muncul
bila diisi, sehingga respons endpoint lain tidak berubah.

`GET /api/members` dan `GET /api/members/search` kini juga mencari pada `nik`
dan `institutional_number`, dan payload pencarian menyertakan ketiga field
identitas agar petugas bisa membedakan dua anggota bernama sama.

### Jalur pendaftaran mana yang mewajibkan NIK

| Jalur | Endpoint | Membuat `Member`? | NIK |
|---|---|---|---|
| Staf mendaftarkan anggota | `POST /api/members` | ya | **wajib** |
| Mobile ajukan keanggotaan (**jalur yang benar-benar dipakai aplikasi**) | `POST /api/member/request-membership` → `apply` | ya (status `pending`) | **wajib** |
| Alias yang sama | `POST /api/member/apply-membership` | ya | **wajib** |
| Perbaikan pengajuan | `POST /api/member/application-revise` → `revise` | ya | wajib bila dikirim; boleh kosong bila sudah ada |
| Registrasi akun murni | `POST /api/member/register` | **tidak** (hanya `User` guest) | tidak berlaku |

`POST /api/member/register` sengaja **tidak** diubah: ia hanya membuat baris
`users`, sehingga NIK belum punya tempat penyimpanan. NIK dikumpulkan di tahap
pengajuan keanggotaan, yang memang punya kolomnya.

### Bug yang ikut diperbaiki

| Kode | Perbaikan |
|---|---|
| BE-12 | `Member::generateMemberId()` tidak lagi memakai `SUBSTRING/CAST` (tidak portabel); nomor dihitung di PHP + `createWithGeneratedId()` dengan retry |
| BE-21 | `BorrowingController::show()` memakai relasi `receivedBy` (sebelumnya `returnedTo` yang tidak ada) |
| BE-22 | `Member::getHasOverdueAttribute()` mengelompokkan klausa `OR` agar tidak bocor ke query luar |
| BE-23 | `condition_on_loan` benar-benar tersimpan saat serah-terima (sebelumnya menulis kolom tak dikenal) |
| BE-26 | `resetPassword()` menulis ke `users.password` (login anggota memverifikasi tabel itu), bukan hanya `members.password` |
| — | `membership_types.name` ditulis mentah ke enum `members.type` di 4 tempat → kini lewat `MemberIdentity::fromMembershipTypeName()` |
| — | Nomor identitas hilang saat pengajuan keanggotaan disetujui → kini disalin, dan bentrok NIK jadi 422 |
| — | `MemberAuthController::requestMembership()` (tidak dirutekan) dihapus: ia menulis `members.type` langsung dari input klien tanpa NIK, sehingga menjadi jalan pintas yang melewati seluruh aturan identitas bila suatu saat dirutekan |

### Frontend (`web-staff-vite`)

- `MembersView.vue`: field fiktif `nim_nip` dihapus (kolom itu tidak pernah ada
  di skema), opsi "Daftarkan tanpa akun aplikasi", aksi Tautkan Akun dan Reset
  Password sesuai izin. Form kini punya NIK wajib-saat-baru (validasi 16 digit
  di klien sebelum request) dan field NIS/NIM/NIP yang label serta
  placeholder-nya mengikuti tipe anggota; field itu hilang untuk tipe Umum.
- `ConfirmationsView.vue`: kolom fiktif `NIM/NIP` diganti kolom `NIK / NIS-NIM-NIP`
  yang membaca `nik`, `institutional_type`, dan `institutional_number` sungguhan.
- `ReportsView.vue`: ekspor Excel memakai kolom `NIK` dan `NIS/NIM/NIP`; field
  fiktif `nim_nip` dan `fine_amount` dihapus dari ekspor dan template.
- `reportService.ts`: bentuk `members_with_fines` dikoreksi menjadi
  `{ id, member_id, name, fines }` sesuai yang benar-benar dikirim backend.
- `TransactionsView.vue`: peminjaman satu langkah (`auto_confirm`) dengan
  pratinjau kelayakan dari server, perpanjangan langsung, badge kanal
  (Meja/Mobile).
- `FinesView.vue`: kartu statistik memakai agregat server, bukan penjumlahan
  halaman aktif.
- `membersView`/`memberService`: method mati `searchByNimNip` dan `getStatistics`
  dihapus — keduanya menembak rute yang tidak ada dan akan 404.

### Mobile (`mobileandroid`)

- `ProfileScreen.kt`: dialog pengajuan keanggotaan punya field **NIK** (hanya
  angka, maksimal 16 digit, dengan penghitung karakter) dan label nomor
  institusi yang mengikuti tipe (`NIS *` / `NIM *` / `NIP / NIDN *`). Tombol
  kirim nonaktif sampai NIK tepat 16 digit.
- `MembershipRequest`, `AuthRepository.requestMembership()`, dan
  `AuthViewModel.requestMembership()` meneruskan `nik` ke
  `POST /api/member/request-membership`.
- Pemetaan jenis dokumen diperbaiki: `"Siswa"` (enum kanonik) dipetakan ke
  `"Kartu Pelajar"`, bukan hanya `"Pelajar"`.

## 2. Yang BELUM diimplementasikan

| Item | Alasan |
|---|---|
| BE-25 (mobile memakai `User`, bukan `Member`) | Pekerjaan terpisah dan berisiko. Endpoint mobile **belum** diseragamkan pada perubahan ini; perilakunya sama seperti sebelumnya. |
| `Mobile/BorrowingController` memakai `LoanService` | Roadmap §2.3. Belum dikerjakan agar perubahan ini tidak memperbesar risiko pada aplikasi mobile. Saat ini aturan sirkulasi mobile **belum** bersumber tunggal. |
| Keputusan bisnis D-01 … D-16 | Butuh keputusan pemilik produk. D-01 (bolehkah anggota tanpa akun meminjam?) secara teknis **sudah bisa** di meja, tetapi kebijakannya belum diputuskan. |
| Melengkapi NIK anggota lama | Tidak ada sumber data. Anggota lama tetap NULL dan sah; NIK dilengkapi bertahap lewat form edit (tidak dipaksa saat mengubah nama saja). |
| Sinkronisasi NIK kembali ke `membership_applications` lama | Migrasi hanya mengisi balik nomor institusi. Kolom NIK pengajuan lama dibiarkan NULL karena datanya memang tidak pernah dikumpulkan. |
| Phase 4 dan seterusnya | Di luar lingkup pekerjaan ini. |

## 3. Perilaku yang perlu diketahui operator

- Anggota tanpa akun (`user_id = null`, `email = null`) sah dan bisa dilayani
  di meja: daftar, cari, pinjam, kembalikan, dikenai denda.
- NIK wajib saat mendaftarkan anggota baru, **termasuk** saat mendaftarkan
  anggota tanpa akun. Untuk anggota lama, buka Edit dan isi NIK begitu tersedia;
  mengubah nama saja tidak akan menolak penyimpanan karena NIK kosong.
- NIK harus 16 digit. Spasi/titik otomatis dibuang, jadi
  `3273 0101 0001 0001` diterima dan disimpan sebagai `3273010100010001`.
- Satu NIK hanya boleh dipakai satu anggota. Bila pendaftaran ditolak dengan
  pesan NIK sudah terdaftar, cari dulu lewat kolom pencarian anggota (sekarang
  mencari NIK juga) — kemungkinan orang itu sudah punya kartu anggota.
- Nomor institusi wajib untuk Siswa (NIS), Mahasiswa (NIM), dan Dosen
  (NIP atau NIDN). Tipe Umum tidak boleh punya nomor institusi.
- Mengganti tipe anggota akan mengosongkan nomor institusi lama, karena NIS
  tidak berlaku sebagai NIM. Isi ulang nomornya setelah mengganti tipe.
- Pengajuan keanggotaan yang disetujui kini membawa NIK dan nomor institusi
  yang diketik pemohon. Sebelumnya nomor itu hilang.
- `pending` **mengikat stok**. Pengajuan pending mengurangi stok tersedia agar
  tidak terjadi over-booking; ini diuji secara eksplisit.
- Buku `lost` mengurangi `books.stock` permanen. Ini satu-satunya mutasi stok
  di alur sirkulasi.
- `lockForUpdate` adalah no-op pada SQLite. Test membuktikan **logika**
  sirkulasi, bukan penguncian baris sungguhan; penguncian nyata terjadi di
  MySQL produksi.

## 4. Cara memverifikasi

```bash
# backend (108 test)
cd backend-laravel && php artisan test

# frontend
cd web-staff-vite && npm run typecheck && npm run build

# mobile (butuh JDK 21 + Android SDK)
cd mobileandroid && ./gradlew :app:compileDebugKotlin
```

Test identitas ada di `tests/Feature/MemberIdentityTest.php` (22 test):
pemetaan tipe, normalisasi NIK, NIK wajib/16 digit/unik/NULL boleh berulang,
NIS/NIM wajib, Dosen NIP-atau-NIDN, penolakan nomor untuk Umum, edit nama tidak
memaksa NIK, NIK ganda saat edit, nomor tidak hilang saat pengajuan disetujui,
NIK wajib baik di `apply-membership` maupun `request-membership`, dan
registrasi akun tidak membuat baris `members`.
