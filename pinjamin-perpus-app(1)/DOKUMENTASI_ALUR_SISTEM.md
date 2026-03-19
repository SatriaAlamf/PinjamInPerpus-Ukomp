# 📚 DOKUMENTASI SISTEM PERPUSTAKAAN "PinjamIn Perpus"
## Analisis Lengkap Alur Kerja Aplikasi Mobile & Web Staff

---

## 📋 DAFTAR ISI

1. [Gambaran Umum Sistem](#gambaran-umum-sistem)
2. [Arsitektur Aplikasi](#arsitektur-aplikasi)
3. [Aplikasi Mobile (Android)](#aplikasi-mobile-android)
4. [Aplikasi Web Staff](#aplikasi-web-staff)
5. [Diagram Alur Sistem](#diagram-alur-sistem)
6. [Integrasi Mobile & Web Staff](#integrasi-mobile--web-staff)
7. [Model Data](#model-data)
8. [Workflow Fitur Lengkap](#workflow-fitur-lengkap)

---

## 🎯 GAMBARAN UMUM SISTEM

### Tentang PinjamIn Perpus
**PinjamIn Perpus** adalah sistem manajemen perpustakaan digital yang terintegrasi, terdiri dari:
- **Aplikasi Mobile Android** - Untuk anggota perpustakaan (peminjam)
- **Aplikasi Web Staff** - Untuk petugas perpustakaan (admin/staf)

### Tujuan Sistem
1. Mempermudah proses peminjaman dan pengembalian buku
2. Memberikan pengalaman digital yang modern bagi anggota perpustakaan
3. Menyediakan tools manajemen efisien untuk petugas perpustakaan
4. Mengotomatisasi proses konfirmasi dan pencatatan transaksi

### Aktor dalam Sistem
| Aktor | Platform | Peran |
|-------|----------|-------|
| Anggota/Member | Mobile Android | Mencari buku, meminjam, mengembalikan, memberikan ulasan |
| Petugas/Staff | Web Dashboard | Mengelola buku, member, transaksi, konfirmasi, laporan |
| Admin | Web Dashboard | Semua hak petugas + pengaturan sistem |

---

## 🏗️ ARSITEKTUR APLIKASI

### Teknologi yang Digunakan

#### Mobile Android
```
┌─────────────────────────────────────────────────┐
│             APLIKASI MOBILE                      │
├─────────────────────────────────────────────────┤
│  Language    : Kotlin                            │
│  UI Framework: Jetpack Compose                   │
│  Navigation  : Compose Navigation                │
│  Architecture: MVVM (Model-View-ViewModel)       │
│  State Mgmt  : Compose State + Remember          │
│  Theming     : Material Design 3                 │
└─────────────────────────────────────────────────┘
```

#### Web Staff Dashboard
```
┌─────────────────────────────────────────────────┐
│             WEB STAFF DASHBOARD                  │
├─────────────────────────────────────────────────┤
│  Framework   : Vue 3 + TypeScript               │
│  Build Tool  : Vite                             │
│  State Mgmt  : Pinia                            │
│  Routing     : Vue Router                       │
│  Styling     : Tailwind CSS                     │
│  Charts      : Chart.js                         │
│  Icons       : Lucide Icons                     │
│  Date Util   : date-fns                         │
└─────────────────────────────────────────────────┘
```

### Struktur Folder

#### Mobile Android
```
mobileandroid/
└── app/src/main/java/com/pinjaminperpus/mobile_android/
    ├── MainActivity.kt              # Entry point aplikasi
    ├── data/
    │   ├── MockData.kt              # Data dummy & repository
    │   └── model/
    │       └── Book.kt              # Model data (Book, User, Review, dll)
    ├── ui/
    │   ├── components/              # Komponen UI reusable
    │   │   ├── BookCard.kt          # Card tampilan buku
    │   │   ├── BookCoverImage.kt    # Komponen gambar cover
    │   │   ├── BottomNavBar.kt      # Navigation bar bawah
    │   │   ├── CommonComponents.kt  # Komponen umum
    │   │   └── Dialogs.kt           # Dialog konfirmasi
    │   ├── navigation/
    │   │   └── Navigation.kt        # Setup navigasi
    │   ├── screens/                 # Halaman-halaman
    │   │   ├── catalog/             # Katalog buku
    │   │   ├── detail/              # Detail buku
    │   │   ├── history/             # Riwayat peminjaman
    │   │   ├── home/                # Beranda
    │   │   ├── login/               # Login
    │   │   ├── notification/        # Notifikasi
    │   │   ├── profile/             # Profil (5 sub-screen)
    │   │   ├── register/            # Registrasi
    │   │   └── scanner/             # QR Scanner
    │   └── theme/                   # Theming
    │       ├── Color.kt
    │       ├── Theme.kt
    │       └── Type.kt
```

#### Web Staff
```
web-staff-vite/
└── src/
    ├── main.ts                      # Entry point
    ├── App.vue                      # Root component
    ├── router/
    │   └── index.ts                 # Konfigurasi routing
    ├── stores/
    │   ├── mockData.ts              # State & data management
    │   └── auth.ts                  # Autentikasi & settings
    ├── types/
    │   └── index.ts                 # TypeScript interfaces
    ├── views/                       # Halaman utama
    │   ├── LoginView.vue            # Login staff
    │   ├── DashboardView.vue        # Dashboard overview
    │   ├── BooksView.vue            # Manajemen buku
    │   ├── CategoriesView.vue       # Manajemen kategori
    │   ├── MembersView.vue          # Manajemen member
    │   ├── TransactionsView.vue     # Transaksi
    │   ├── ConfirmationsView.vue    # Konfirmasi pending
    │   ├── ReviewsView.vue          # Moderasi ulasan
    │   ├── ReportsView.vue          # Laporan & statistik
    │   └── SettingsView.vue         # Pengaturan
    └── components/
        ├── common/                  # Komponen reusable
        ├── charts/                  # Komponen grafik
        └── layout/                  # Layout (Sidebar, Header)
```

---

## 📱 APLIKASI MOBILE (ANDROID)

### Struktur Navigasi

```
                    ┌─────────────────┐
                    │   SPLASH/LOGIN   │
                    └────────┬────────┘
                             │
            ┌────────────────┼────────────────┐
            │                │                │
            ▼                ▼                ▼
      ┌──────────┐    ┌──────────┐    ┌──────────┐
      │  LOGIN   │    │ REGISTER │    │   HOME   │
      └────┬─────┘    └──────────┘    └────┬─────┘
           │                               │
           └───────────────┬───────────────┘
                           │
    ┌──────────────────────┼──────────────────────┐
    │                      │                      │
    ▼                      ▼                      ▼
┌────────┐          ┌──────────┐          ┌──────────┐
│  HOME  │◄────────►│ CATALOG  │◄────────►│ HISTORY  │
└───┬────┘          └────┬─────┘          └────┬─────┘
    │                    │                     │
    │         ┌──────────┴──────────┐         │
    │         │                     │         │
    │         ▼                     ▼         │
    │    ┌──────────┐         ┌──────────┐   │
    │    │  DETAIL  │         │   QR     │◄──┘
    │    │   BUKU   │         │ SCANNER  │
    │    └──────────┘         └──────────┘
    │
    ▼
┌────────────────────────────────────────────┐
│                 PROFILE                     │
├────────────────────────────────────────────┤
│  ├── Edit Profile                          │
│  ├── Settings                              │
│  ├── Help                                  │
│  ├── About                                 │
│  └── Logout                                │
└────────────────────────────────────────────┘
```

### Deskripsi Screen Mobile

#### 1. 🔐 Login Screen (`LoginScreen.kt`)
**Fungsi:** Autentikasi pengguna untuk masuk ke aplikasi

**Elemen UI:**
- Logo aplikasi (📚)
- Input email dengan validasi
- Input password dengan toggle visibility
- Tombol "Masuk"
- Tombol "Scan QR" (login via QR code)
- Link ke halaman registrasi
- Link "Lupa Password"

**Alur:**
```
[User membuka app] 
    → [Masukkan email & password]
    → [Tap "Masuk"]
    → [Validasi]
    → [Berhasil: Redirect ke Home]
    → [Gagal: Tampilkan error]
```

#### 2. 📝 Register Screen (`RegisterScreen.kt`)
**Fungsi:** Pendaftaran member baru melalui mobile

**Elemen UI:**
- Form data lengkap (nama, email, password, telepon, alamat)
- Dropdown tipe member (Siswa, Mahasiswa, Dosen, Umum)
- Upload foto profil
- Upload kartu identitas
- Tombol "Daftar"

**Alur:**
```
[User tap "Daftar Akun"]
    → [Isi form lengkap]
    → [Upload foto & identitas]
    → [Submit]
    → [Pending approval di Web Staff]
    → [Notifikasi hasil ke user]
```

#### 3. 🏠 Home Screen (`HomeScreen.kt`)
**Fungsi:** Halaman utama setelah login, menampilkan overview

**Elemen UI:**
- Header: Logo, notifikasi badge, avatar profil
- Search bar
- Banner carousel (promo, pengumuman)
- Filter kategori horizontal
- Section "Buku Populer" (LazyRow)
- Section "Rekomendasi" (LazyRow)
- FAB untuk QR Scanner

**Data yang ditampilkan:**
- Jumlah notifikasi belum dibaca
- Banner promosi aktif
- 5 buku terpopuler (berdasarkan rating)
- 5 buku rekomendasi (berdasarkan kategori user)

**Navigasi:**
- Tap notifikasi → Notification Screen
- Tap avatar → Profile Screen
- Tap buku → Book Detail Screen
- Tap FAB → QR Scanner Screen
- Tap "Lihat Semua" → Catalog Screen

#### 4. 📚 Catalog Screen (`CatalogScreen.kt`)
**Fungsi:** Menampilkan seluruh koleksi buku dengan fitur pencarian

**Elemen UI:**
- Search bar dengan real-time filter
- Filter chip kategori
- Grid/List view toggle
- Daftar buku (LazyColumn/LazyGrid)
- Info ketersediaan setiap buku

**Fitur Pencarian:**
- Cari berdasarkan judul
- Cari berdasarkan penulis
- Cari berdasarkan ISBN
- Filter kategori

**Sorting Options:**
- Terbaru
- Terpopuler
- A-Z / Z-A
- Rating tertinggi

#### 5. 📖 Book Detail Screen (`BookDetailScreen.kt`)
**Fungsi:** Menampilkan informasi lengkap buku dan opsi peminjaman

**Elemen UI:**
- Cover buku besar
- Informasi buku:
  - Judul
  - Penulis
  - Rating (⭐) + jumlah review + tambah review
  - Kategori
  - ISBN
  - Jumlah halaman
  - Bahasa
  - Tahun terbit
  - Status ketersediaan
- Tab: Deskripsi | Ulasan
- Tombol Favorite (♥)
- Tombol "Pinjam Buku"

**Tab Deskripsi:**
- Sinopsis lengkap buku
- Informasi tambahan

**Tab Ulasan:**
- Daftar review dari member lain
- Rating rata-rata
- Opsi tulis ulasan (jika sudah pernah meminjam)

**Alur Peminjaman:**
```
[User tap "Pinjam Buku"]
    → [Dialog konfirmasi muncul]
    → [Tampilkan: judul, durasi pinjam, tanggal kembali]
    → [User tap "Konfirmasi"]
    → [Sistem generate request ke Web Staff]
    → [Dialog sukses muncul]
    → [User dapat scan QR di perpustakaan]
```

#### 6. 📷 QR Scanner Screen (`QRScannerScreen.kt`)
**Fungsi:** Memindai QR code buku untuk peminjaman/pengembalian

**Mode Operasi:**
1. **BORROW Mode** - Untuk peminjaman buku baru
2. **RETURN Mode** - Untuk pengembalian buku

**Elemen UI:**
- Camera preview
- Scan frame dengan animasi
- Mode toggle (Peminjaman/Pengembalian)
- Tombol flash
- Instruksi di bawah frame
- Bottom sheet hasil scan

**Alur Peminjaman via QR:**
```
[User buka QR Scanner]
    → [Pilih mode "Peminjaman"]
    → [Arahkan ke QR buku]
    → [Buku terdeteksi]
    → [Bottom sheet muncul: info buku]
    → [Tap "Pinjam"]
    → [Dialog konfirmasi]
    → [Request dikirim ke Web Staff]
    → [Dialog sukses + notifikasi]
```

**Alur Pengembalian via QR:**
```
[User buka QR Scanner]
    → [Pilih mode "Pengembalian"]
    → [Arahkan ke QR buku]
    → [Buku terdeteksi]
    → [Bottom sheet: info buku + sisa waktu]
    → [Tap "Kembalikan"]
    → [Dialog konfirmasi kondisi buku]
    → [Request dikirim ke Web Staff]
    → [Dialog sukses]
```

#### 7. 📜 History Screen (`HistoryScreen.kt`)
**Fungsi:** Menampilkan riwayat peminjaman user

**Tab:**
1. **Dipinjam** - Buku yang sedang dipinjam
2. **Selesai** - Buku yang sudah dikembalikan

**Informasi per Item (Dipinjam):**
- Cover buku
- Judul & penulis
- Tanggal pinjam
- Tanggal jatuh tempo
- Status (normal/hampir jatuh tempo/terlambat)
- Sisa hari
- Tombol "Perpanjang"
- Tombol "Kembalikan" (redirect ke QR scanner)

**Informasi per Item (Selesai):**
- Cover buku
- Judul & penulis
- Tanggal pinjam - tanggal kembali
- Status: Dikembalikan / Terlambat
- Denda (jika ada)
- Tombol "Tulis Ulasan" (jika belum)

**Fitur Perpanjangan:**
```
[User tap "Perpanjang"]
    → [Dialog muncul]
    → [Tampilkan: jatuh tempo saat ini, jatuh tempo baru]
    → [Input alasan (opsional)]
    → [Tap "Ajukan"]
    → [Request dikirim ke Web Staff]
    → [Menunggu persetujuan]
```

#### 8. 🔔 Notification Screen (`NotificationScreen.kt`)
**Fungsi:** Menampilkan semua notifikasi user

**Tipe Notifikasi:**
| Tipe | Icon | Warna | Deskripsi |
|------|------|-------|-----------|
| DUE_REMINDER | ⏰ | Orange | Pengingat jatuh tempo |
| BORROW_SUCCESS | ✅ | Green | Peminjaman berhasil dikonfirmasi |
| RETURN_SUCCESS | ✅ | Green | Pengembalian berhasil |
| NEW_BOOK | 📚 | Blue | Buku baru tersedia |
| PROMO | 🎉 | Purple | Promo/event perpustakaan |
| SYSTEM | ℹ️ | Gray | Notifikasi sistem |

**Elemen UI:**
- List notifikasi dengan scroll
- Indikator dibaca/belum dibaca
- Timestamp relatif (2 jam lalu, kemarin, dll)
- Aksi per notifikasi (jika ada)
- Swipe to dismiss (opsional)

#### 9. 👤 Profile Screen (`ProfileScreen.kt`)
**Fungsi:** Menampilkan dan mengelola profil user

**Elemen UI:**
- Foto profil (avatar)
- Nama & ID member
- Statistik:
  - Total buku dipinjam
  - Sedang dipinjam
  - Poin membaca
- Menu navigasi:
  - Edit Profil
  - Pengaturan
  - Bantuan
  - Tentang Aplikasi
  - Logout

#### 10. ✏️ Edit Profile Screen (`EditProfileScreen.kt`)
**Fungsi:** Mengubah data profil user

**Data yang dapat diubah:**
- Foto profil
- Nama lengkap
- Email
- Nomor telepon
- Alamat
- Password (dengan konfirmasi)

#### 11. ⚙️ Settings Screen (`SettingsScreen.kt`)
**Fungsi:** Pengaturan preferensi aplikasi

**Opsi:**
- Tema (Light/Dark/System)
- Notifikasi push (on/off)
- Pengingat jatuh tempo (on/off)
- Bahasa
- Hapus cache

#### 12. ❓ Help Screen (`HelpScreen.kt`)
**Fungsi:** Pusat bantuan dan FAQ

**Konten:**
- FAQ (Frequently Asked Questions)
- Cara meminjam buku
- Cara mengembalikan buku
- Cara memperpanjang
- Kontak perpustakaan
- Report masalah

#### 13. ℹ️ About Screen (`AboutScreen.kt`)
**Fungsi:** Informasi tentang aplikasi

**Konten:**
- Logo & nama aplikasi
- Versi aplikasi
- Deskripsi singkat
- Developer info
- Terms of Service
- Privacy Policy
- Open source licenses

---

## 💻 APLIKASI WEB STAFF

### Struktur Navigasi

```
┌──────────────────────────────────────────────────────────────┐
│                         SIDEBAR                               │
├──────────────────────────────────────────────────────────────┤
│  📊 Dashboard          → /                                   │
│  ─────────────────────────────────────────────────────────  │
│  📚 Manajemen Buku     → /books                              │
│  🏷️ Kategori Buku      → /categories                         │
│  👥 Manajemen Member   → /members                            │
│  ─────────────────────────────────────────────────────────  │
│  🔄 Transaksi          → /transactions                       │
│  ✅ Konfirmasi         → /confirmations (badge pending)      │
│  ─────────────────────────────────────────────────────────  │
│  ⭐ Ulasan Buku        → /reviews                            │
│  📈 Laporan            → /reports                            │
│  ─────────────────────────────────────────────────────────  │
│  ⚙️ Pengaturan         → /settings                           │
│  🚪 Keluar             → /login                              │
└──────────────────────────────────────────────────────────────┘
```

### Deskripsi Halaman Web Staff

#### 1. 🔐 Login (`LoginView.vue`)
**Fungsi:** Autentikasi staff/admin

**Elemen UI:**
- Input email
- Input password
- Checkbox "Ingat saya"
- Tombol "Masuk"

**Validasi:**
- Email format valid
- Password tidak kosong
- Kredensial cocok dengan database

#### 2. 📊 Dashboard (`DashboardView.vue`)
**Fungsi:** Overview statistik dan aksi cepat

**Stats Cards:**
| Metrik | Icon | Deskripsi |
|--------|------|-----------|
| Total Buku | 📚 | Jumlah seluruh buku di perpustakaan |
| Member Aktif | 👥 | Jumlah member dengan status aktif |
| Buku Dipinjam | 🔄 | Jumlah buku sedang dipinjam |
| Total Tunggakan | ⚠️ | Total denda yang belum dibayar |

**Grafik:**
1. **Line Chart - Tren Peminjaman (7 hari)**
   - Garis hijau: Jumlah peminjaman
   - Garis biru: Jumlah pengembalian

2. **Doughnut Chart - Distribusi Kategori**
   - Persentase buku per kategori

3. **Bar Chart - Buku Terpopuler**
   - 5 buku paling sering dipinjam

**Quick Actions:**
- Tombol "Konfirmasi Pending" (dengan badge jumlah)
- Tombol "Transaksi"

**Recent Transactions:**
- Tabel 5 transaksi terakhir
- Status: Aktif / Dikembalikan / Terlambat

#### 3. 📚 Manajemen Buku (`BooksView.vue`)
**Fungsi:** CRUD operasi untuk data buku

**Fitur:**
- Tambah buku baru
- Edit data buku
- Hapus buku
- Pencarian & filter
- Generate QR code per buku

**Tabel Kolom:**
| Kolom | Deskripsi |
|-------|-----------|
| Cover | Thumbnail gambar |
| Judul | Judul buku |
| Penulis | Nama penulis |
| ISBN | Nomor ISBN |
| Kategori | Kategori buku |
| Stok | Total / Dipinjam |
| Aksi | Edit, Hapus, QR |

**Form Tambah/Edit Buku:**
```
┌─────────────────────────────────────┐
│         FORM BUKU                   │
├─────────────────────────────────────┤
│  Judul         : [____________]     │
│  Penulis       : [____________]     │
│  Penerbit      : [____________]     │
│  Tahun Terbit  : [____]             │
│  ISBN          : [____________]     │
│  Kategori      : [Dropdown ▼]       │
│  Stok          : [____]             │
│  Deskripsi     : [____________]     │
│                  [____________]     │
│  Cover URL     : [____________]     │
│                                     │
│  [Batal]              [Simpan]      │
└─────────────────────────────────────┘
```

#### 4. 🏷️ Kategori Buku (`CategoriesView.vue`)
**Fungsi:** Mengelola kategori buku

**Fitur:**
- Tambah kategori baru
- Edit kategori
- Hapus kategori (dengan konfirmasi)
- Lihat jumlah buku per kategori

**Tabel Kolom:**
| Kolom | Deskripsi |
|-------|-----------|
| Icon | Emoji/icon kategori |
| Nama | Nama kategori |
| Deskripsi | Keterangan singkat |
| Warna | Badge warna |
| Jumlah Buku | Total buku dalam kategori |
| Aksi | Edit, Hapus |

**Kategori Default:**
1. Fiksi
2. Non-Fiksi
3. Sains
4. Sejarah
5. Teknologi
6. Referensi
7. Sastra
8. Pendidikan

#### 5. 👥 Manajemen Member (`MembersView.vue`)
**Fungsi:** CRUD operasi untuk data member

**Fitur:**
- Tambah member baru
- Edit data member
- Blokir/unblokir member
- Hapus member
- Lihat detail denda

**Tabel Kolom:**
| Kolom | Deskripsi |
|-------|-----------|
| Foto | Avatar member |
| ID Member | Kode unik (M001, M002, dst) |
| Nama | Nama lengkap |
| Tipe | Siswa/Mahasiswa/Dosen/Umum |
| Email | Alamat email |
| Status | Aktif / Diblokir |
| Denda | Total denda belum dibayar |
| Aksi | Edit, Blokir, Hapus |

**Tipe Member & Keistimewaan:**
| Tipe | Max Pinjam | Durasi | Denda/Hari |
|------|------------|--------|------------|
| Siswa | 2 buku | 7 hari | Rp 500 |
| Mahasiswa | 3 buku | 14 hari | Rp 1.000 |
| Dosen | 5 buku | 30 hari | Rp 500 |
| Umum | 2 buku | 7 hari | Rp 1.000 |

#### 6. 🔄 Transaksi (`TransactionsView.vue`)
**Fungsi:** Mengelola transaksi peminjaman dan pengembalian

**Tab:**
1. **Aktif** - Peminjaman yang belum dikembalikan
2. **Riwayat** - Peminjaman yang sudah selesai

**Tab Aktif - Kolom:**
| Kolom | Deskripsi |
|-------|-----------|
| Member | Nama peminjam |
| Buku | Judul buku |
| Tgl Pinjam | Tanggal peminjaman |
| Jatuh Tempo | Batas pengembalian |
| Status | Aktif / Terlambat |
| Aksi | Proses Pengembalian |

**Tab Riwayat - Kolom:**
| Kolom | Deskripsi |
|-------|-----------|
| Member | Nama peminjam |
| Buku | Judul buku |
| Tgl Pinjam | Tanggal peminjaman |
| Tgl Kembali | Tanggal dikembalikan |
| Denda | Nominal denda |
| Kondisi | Baik/Rusak/Hilang |

**Fitur:**
- Peminjaman baru (manual oleh staff)
- Proses pengembalian
- Hitung denda otomatis
- Catat kondisi buku

**Alur Proses Pengembalian:**
```
[Klik "Proses Pengembalian"]
    → [Modal muncul]
    → [Pilih kondisi buku: Baik/Rusak/Hilang]
    → [Sistem hitung denda]
    → [Tampilkan total denda]
    → [Konfirmasi]
    → [Transaksi selesai]
    → [Stok buku bertambah]
```

**Perhitungan Denda:**
```
Denda Keterlambatan = Jumlah Hari Telat × Tarif per Hari
Denda Rusak         = +Rp 10.000
Denda Hilang        = +Rp 50.000
───────────────────────────────────────────────
Total Denda         = Keterlambatan + Kondisi
```

#### 7. ✅ Konfirmasi (`ConfirmationsView.vue`)
**Fungsi:** Memproses request dari aplikasi mobile

**Tab:**
1. **Peminjaman** - Request pinjam dari mobile
2. **Perpanjangan** - Request perpanjang dari mobile
3. **Registrasi** - Pendaftaran member baru

**Tab Peminjaman:**
| Kolom | Deskripsi |
|-------|-----------|
| Member | Nama & ID pemohon |
| Buku | Judul & ISBN |
| Waktu Request | Kapan request dibuat |
| Ketersediaan | Stok tersedia |
| Aksi | Konfirmasi / Tolak |

**Alur Konfirmasi Peminjaman:**
```
[Request masuk dari mobile]
    → [Muncul di daftar pending]
    → [Staff cek ketersediaan]
    → [Klik "Konfirmasi" / "Tolak"]
    → [Jika konfirmasi: Transaksi dibuat, stok berkurang]
    → [Notifikasi dikirim ke member]
```

**Tab Perpanjangan:**
| Kolom | Deskripsi |
|-------|-----------|
| Member | Nama & ID |
| Buku | Judul |
| Jatuh Tempo Saat Ini | Tanggal sekarang |
| Lama Perpanjangan | Berapa hari |
| Jatuh Tempo Baru | Tanggal setelah diperpanjang |
| Alasan | Alasan member |
| Aksi | Setujui / Tolak |

**Alur Konfirmasi Perpanjangan:**
```
[Request masuk dari mobile]
    → [Review alasan perpanjangan]
    → [Cek apakah buku tidak ada waiting list]
    → [Setujui / Tolak]
    → [Jika setujui: Update jatuh tempo]
    → [Notifikasi ke member]
```

**Tab Registrasi:**
| Kolom | Deskripsi |
|-------|-----------|
| Nama | Nama pendaftar |
| Email | Email |
| Telepon | Nomor HP |
| Tipe | Tipe member yang dipilih |
| Tanggal Daftar | Kapan mendaftar |
| Aksi | Detail / Setujui / Tolak |

**Alur Konfirmasi Registrasi:**
```
[Pendaftaran dari mobile]
    → [Verifikasi identitas (KTP/KTM/Kartu Pelajar)]
    → [Cek kelengkapan data]
    → [Setujui: Generate ID member, kirim email]
    → [Tolak: Kirim alasan penolakan]
```

#### 8. ⭐ Ulasan Buku (`ReviewsView.vue`)
**Fungsi:** Moderasi ulasan dari member

**Filter Status:**
- Semua ulasan
- Dilaporkan (reported)
- Normal

**Tabel Kolom:**
| Kolom | Deskripsi |
|-------|-----------|
| Buku | Judul buku |
| Member | Nama pemberi ulasan |
| Rating | Bintang (1-5) |
| Komentar | Isi ulasan |
| Tanggal | Kapan ditulis |
| Status | Normal / Dilaporkan |
| Aksi | Hapus |

**Alur Moderasi:**
```
[Review ditandai "Dilaporkan"]
    → [Staff review konten]
    → [Jika melanggar: Hapus review]
    → [Jika OK: Tandai sebagai reviewed]
```

**Kriteria Penghapusan:**
- Mengandung kata kasar/SARA
- Spam/promosi
- Tidak relevan dengan buku
- Melanggar privasi orang lain

#### 9. 📈 Laporan (`ReportsView.vue`)
**Fungsi:** Statistik dan export data

**Laporan Tersedia:**
1. **Laporan Peminjaman**
   - Per periode (harian/mingguan/bulanan)
   - Per kategori
   - Per member
   
2. **Laporan Pengembalian**
   - Tepat waktu vs terlambat
   - Kondisi buku
   
3. **Laporan Denda**
   - Total denda terkumpul
   - Denda per member
   
4. **Laporan Inventaris**
   - Buku terpopuler
   - Buku jarang dipinjam
   - Stok per kategori

**Export Format:**
- PDF
- Excel (.xlsx)
- CSV

**Grafik Interaktif:**
- Filter rentang tanggal
- Drill-down per kategori
- Perbandingan periode

#### 10. ⚙️ Pengaturan (`SettingsView.vue`)
**Fungsi:** Konfigurasi profil dan sistem

**Tab Profil:**
- Ubah foto profil
- Ubah nama
- Ubah email
- Ubah password

**Tab Sistem:**
| Setting | Default | Deskripsi |
|---------|---------|-----------|
| Durasi Pinjam | 7 hari | Lama peminjaman standar |
| Denda per Hari | Rp 1.000 | Tarif denda keterlambatan |
| Max Buku per Member | 3 | Batas pinjam bersamaan |
| Email Notifikasi | On | Kirim email otomatis |
| Mode Maintenance | Off | Tutup sistem sementara |

---

## 🔄 DIAGRAM ALUR SISTEM

### Alur Peminjaman Lengkap

```
┌─────────────────────────────────────────────────────────────────────────┐
│                        ALUR PEMINJAMAN BUKU                             │
└─────────────────────────────────────────────────────────────────────────┘

    MOBILE APP                                           WEB STAFF
    ──────────                                           ─────────
         │                                                   │
    ┌────┴────┐                                             │
    │ Member  │                                             │
    │ Login   │                                             │
    └────┬────┘                                             │
         │                                                   │
    ┌────┴────────┐                                         │
    │ Cari Buku   │                                         │
    │ di Katalog  │                                         │
    └────┬────────┘                                         │
         │                                                   │
    ┌────┴────────┐                                         │
    │ Lihat       │                                         │
    │ Detail Buku │                                         │
    └────┬────────┘                                         │
         │                                                   │
         ▼                                                   │
    ┌─────────────┐        REQUEST              ┌───────────┴───────┐
    │ Tap "Pinjam"│ ─────────────────────────► │ Halaman Konfirmasi │
    │    atau     │                             │ Tab Peminjaman     │
    │ Scan QR     │                             └─────────┬─────────┘
    └─────────────┘                                       │
         │                                                 │
         │                                           ┌─────┴─────┐
         │                                           │ Staff     │
         │                                           │ Verifikasi│
         │                                           └─────┬─────┘
         │                                                 │
         │                              ┌──────────────────┴───────────────┐
         │                              │                                   │
         │                              ▼                                   ▼
         │                     ┌────────────────┐               ┌──────────────────┐
         │                     │   KONFIRMASI   │               │     TOLAK        │
         │                     └───────┬────────┘               └────────┬─────────┘
         │                             │                                  │
         │                             ▼                                  ▼
         │                   ┌─────────────────┐               ┌──────────────────┐
         │                   │ Transaksi Dibuat│               │ Request Ditolak  │
         │                   │ Stok Berkurang  │               │ + Alasan         │
         │                   └────────┬────────┘               └────────┬─────────┘
         │                            │                                  │
         │         NOTIFIKASI         │         NOTIFIKASI               │
         │◄───────────────────────────┘◄─────────────────────────────────┘
         │
    ┌────┴────────────┐
    │ Notifikasi:     │
    │ "Berhasil" atau │
    │ "Ditolak"       │
    └────┬────────────┘
         │
    ┌────┴────────────┐
    │ Tampil di       │
    │ History Screen  │
    └─────────────────┘
```

### Alur Pengembalian Lengkap

```
┌─────────────────────────────────────────────────────────────────────────┐
│                       ALUR PENGEMBALIAN BUKU                            │
└─────────────────────────────────────────────────────────────────────────┘

    MOBILE APP                                           WEB STAFF
    ──────────                                           ─────────
         │                                                   │
    ┌────┴────────────┐                                     │
    │ History Screen  │                                     │
    │ Tab "Dipinjam"  │                                     │
    └────┬────────────┘                                     │
         │                                                   │
    ┌────┴────────────┐                                     │
    │ Tap "Kembalikan"│                                     │
    └────┬────────────┘                                     │
         │                                                   │
    ┌────┴────────────┐                                     │
    │ QR Scanner      │                                     │
    │ Mode: Return    │                                     │
    └────┬────────────┘                                     │
         │                                                   │
    ┌────┴────────────┐         REQUEST           ┌─────────┴─────────┐
    │ Scan QR Buku    │ ────────────────────────► │ Halaman Transaksi │
    │ & Konfirmasi    │                           │ Tab "Aktif"       │
    └─────────────────┘                           └─────────┬─────────┘
         │                                                   │
         │                                         ┌─────────┴─────────┐
         │                                         │ Staff Proses      │
         │                                         │ Pengembalian      │
         │                                         └─────────┬─────────┘
         │                                                   │
         │                                         ┌─────────┴─────────┐
         │                                         │ Input Kondisi:    │
         │                                         │ Baik/Rusak/Hilang │
         │                                         └─────────┬─────────┘
         │                                                   │
         │                                         ┌─────────┴─────────┐
         │                                         │ Sistem Hitung     │
         │                                         │ Denda Otomatis    │
         │                                         └─────────┬─────────┘
         │                                                   │
         │                                         ┌─────────┴─────────┐
         │                                         │ Konfirmasi        │
         │                                         │ Pengembalian      │
         │                                         └─────────┬─────────┘
         │                                                   │
         │              NOTIFIKASI                           │
         │◄──────────────────────────────────────────────────┘
         │
    ┌────┴────────────┐
    │ Notifikasi:     │
    │ "Berhasil"      │
    │ + Info Denda    │
    └────┬────────────┘
         │
    ┌────┴────────────┐
    │ Pindah ke       │
    │ Tab "Selesai"   │
    └─────────────────┘
```

### Alur Registrasi Member

```
┌─────────────────────────────────────────────────────────────────────────┐
│                      ALUR REGISTRASI MEMBER                             │
└─────────────────────────────────────────────────────────────────────────┘

    MOBILE APP                                           WEB STAFF
    ──────────                                           ─────────
         │                                                   │
    ┌────┴────────────┐                                     │
    │ Tap "Daftar"    │                                     │
    │ di Login Screen │                                     │
    └────┬────────────┘                                     │
         │                                                   │
    ┌────┴────────────┐                                     │
    │ Isi Form:       │                                     │
    │ - Nama          │                                     │
    │ - Email         │                                     │
    │ - Password      │                                     │
    │ - Telepon       │                                     │
    │ - Alamat        │                                     │
    │ - Tipe Member   │                                     │
    └────┬────────────┘                                     │
         │                                                   │
    ┌────┴────────────┐                                     │
    │ Upload:         │                                     │
    │ - Foto Profil   │                                     │
    │ - Kartu ID      │                                     │
    └────┬────────────┘                                     │
         │                                                   │
    ┌────┴────────────┐         REQUEST           ┌─────────┴─────────┐
    │ Submit Form     │ ────────────────────────► │ Halaman Konfirmasi│
    └────┬────────────┘                           │ Tab "Registrasi"  │
         │                                        └─────────┬─────────┘
         │                                                   │
    ┌────┴────────────┐                           ┌─────────┴─────────┐
    │ Tampil Pesan:   │                           │ Staff Verifikasi: │
    │ "Menunggu       │                           │ - Cek foto        │
    │  Verifikasi"    │                           │ - Cek kartu ID    │
    └─────────────────┘                           │ - Cek data        │
         │                                        └─────────┬─────────┘
         │                                                   │
         │                              ┌────────────────────┴───────────────┐
         │                              │                                     │
         │                              ▼                                     ▼
         │                     ┌────────────────┐               ┌────────────────────┐
         │                     │   SETUJUI      │               │      TOLAK         │
         │                     └───────┬────────┘               └─────────┬──────────┘
         │                             │                                   │
         │                             ▼                                   ▼
         │                   ┌─────────────────┐               ┌────────────────────┐
         │                   │ Generate ID     │               │ Kirim Alasan       │
         │                   │ Member (M0XX)   │               │ Penolakan          │
         │                   └────────┬────────┘               └─────────┬──────────┘
         │                            │                                   │
         │         NOTIFIKASI         │         NOTIFIKASI                │
         │◄───────────────────────────┘◄──────────────────────────────────┘
         │
    ┌────┴───────────────┐
    │ Notifikasi:        │
    │ "Selamat! Akun     │
    │  berhasil dibuat"  │
    │ atau               │
    │ "Maaf, pendaftaran │
    │  ditolak karena..."│
    └────────────────────┘
```

---

## 🔗 INTEGRASI MOBILE & WEB STAFF

### Komunikasi Antar Platform

```
┌─────────────────────────────────────────────────────────────────────────┐
│                    INTEGRASI SISTEM                                     │
└─────────────────────────────────────────────────────────────────────────┘

┌─────────────────┐                              ┌─────────────────┐
│   MOBILE APP    │                              │   WEB STAFF     │
│   (Android)     │                              │   (Vue.js)      │
└────────┬────────┘                              └────────┬────────┘
         │                                                │
         │     ┌─────────────────────────────────┐       │
         │     │         DATABASE/API            │       │
         │     │         (Backend)               │       │
         │     │   ┌─────────────────────────┐   │       │
         ├─────┤   │ • Books                 │   ├───────┤
         │     │   │ • Members               │   │       │
         │     │   │ • Borrowings            │   │       │
         │ R/W │   │ • Pending Loan Requests │   │ R/W   │
         │     │   │ • Extension Requests    │   │       │
         │     │   │ • Registrations         │   │       │
         │     │   │ • Reviews               │   │       │
         │     │   │ • Notifications         │   │       │
         │     │   └─────────────────────────┘   │       │
         │     └─────────────────────────────────┘       │
         │                                                │
         ▼                                                ▼
┌─────────────────────────────────────────────────────────────────────────┐
│                         SYNC DATA                                       │
│  ┌──────────────────────────────────────────────────────────────────┐  │
│  │ Mobile CREATE    ──────────────────────────►  Web Staff READ     │  │
│  │ (Request pinjam)                              (Lihat pending)    │  │
│  │                                                                   │  │
│  │ Web Staff UPDATE ──────────────────────────►  Mobile READ        │  │
│  │ (Konfirmasi/Tolak)                            (Notifikasi)       │  │
│  └──────────────────────────────────────────────────────────────────┘  │
└─────────────────────────────────────────────────────────────────────────┘
```

### Data yang Disinkronkan

| Data | Mobile → Web | Web → Mobile |
|------|-------------|--------------|
| **Peminjaman** | Request pinjam, Return request | Konfirmasi, Tolak, Status |
| **Perpanjangan** | Request perpanjang | Approve, Reject |
| **Registrasi** | Data pendaftaran | Status approval |
| **Ulasan** | Tulis review | Delete (moderasi) |
| **Notifikasi** | - | Push notification |
| **Katalog** | - | Data buku terbaru |
| **Profil** | Update profil | - |

### Notifikasi Cross-Platform

| Event | Trigger | Penerima | Channel |
|-------|---------|----------|---------|
| Peminjaman dikonfirmasi | Staff approve | Member | Push + In-app |
| Peminjaman ditolak | Staff reject | Member | Push + In-app |
| Perpanjangan disetujui | Staff approve | Member | Push + In-app |
| Registrasi diterima | Staff approve | Member | Email + In-app |
| Pengingat jatuh tempo | H-2 sebelum due | Member | Push + In-app |
| Buku terlambat | Lewat due date | Member | Push + Email |
| Review dihapus | Staff delete | Member | In-app |

---

## 📦 MODEL DATA

### Entity Relationship Diagram

```
┌─────────────┐       ┌─────────────┐       ┌─────────────┐
│   MEMBER    │       │  BORROWING  │       │    BOOK     │
├─────────────┤       ├─────────────┤       ├─────────────┤
│ id (PK)     │──┐    │ id (PK)     │    ┌──│ id (PK)     │
│ name        │  │    │ memberId(FK)│────┘  │ title       │
│ email       │  └───▶│ bookId (FK) │◀──────│ author      │
│ phone       │       │ borrowDate  │       │ publisher   │
│ address     │       │ dueDate     │       │ isbn        │
│ memberID    │       │ returnDate  │       │ category    │
│ type        │       │ status      │       │ stock       │
│ status      │       │ fine        │       │ borrowed    │
│ fines       │       │ condition   │       │ description │
│ photo       │       └─────────────┘       │ cover       │
│ createdAt   │                             │ createdAt   │
└─────────────┘                             └─────────────┘
       │                                           │
       │                                           │
       ▼                                           ▼
┌─────────────────┐                     ┌─────────────────┐
│ PENDING_REQUEST │                     │     REVIEW      │
├─────────────────┤                     ├─────────────────┤
│ id (PK)         │                     │ id (PK)         │
│ memberId (FK)   │                     │ bookId (FK)     │
│ bookId (FK)     │                     │ memberId (FK)   │
│ requestDate     │                     │ rating          │
│ status          │                     │ comment         │
│ notes           │                     │ createdAt       │
└─────────────────┘                     │ isReported      │
                                        └─────────────────┘
       │
       ▼
┌─────────────────┐
│ EXTENSION_REQ   │
├─────────────────┤
│ id (PK)         │
│ borrowingId(FK) │
│ memberId (FK)   │
│ bookId (FK)     │
│ requestDate     │
│ currentDueDate  │
│ requestedDue    │
│ extensionDays   │
│ reason          │
│ status          │
└─────────────────┘
```

### Interface TypeScript (Web Staff)

```typescript
// Book
interface Book {
  id: number
  title: string
  author: string
  publisher: string
  publishYear: number
  isbn: string
  category: string
  stock: number
  borrowed: number
  description: string
  cover: string
  createdAt: string
}

// Member
interface Member {
  id: number
  name: string
  email: string
  phone: string
  address: string
  memberID: string
  type: 'Siswa' | 'Mahasiswa' | 'Dosen' | 'Umum'
  status: 'active' | 'blocked'
  fines: number
  photo: string
  createdAt: string
}

// Borrowing
interface Borrowing {
  id: number
  memberId: number
  bookId: number
  borrowDate: string
  dueDate: string
  returnDate: string | null
  status: 'active' | 'returned' | 'overdue'
  fine: number
  bookCondition: 'good' | 'damaged' | 'lost'
}

// Category
interface Category {
  id: number
  name: string
  description: string
  icon: string
  color: string
  bookCount: number
  createdAt: string
}
```

### Data Class Kotlin (Mobile)

```kotlin
// Book
data class Book(
    val id: String,
    val title: String,
    val author: String,
    val category: String,
    val isbn: String,
    val coverUrl: String? = null,
    val description: String,
    val rating: Float,
    val reviewCount: Int = 0,
    val totalStock: Int,
    val availableStock: Int,
    val pages: Int = 0,
    val language: String = "Indonesia",
    val year: Int = 2020
)

// User
data class User(
    val id: String,
    val name: String,
    val email: String,
    val phone: String = "",
    val membershipId: String,
    val avatarResId: Int? = null,
    val totalBorrowed: Int = 0,
    val currentlyBorrowing: Int = 0,
    val readingPoints: Int = 0
)

// Borrowing
data class Borrowing(
    val id: String,
    val book: Book,
    val borrowDate: String,
    val dueDate: String,
    val returnDate: String? = null,
    val isActive: Boolean = true,
    val fine: Int = 0,
    val daysRemaining: Int = 0,
    val isOverdue: Boolean = false
)
```

---

## 📝 WORKFLOW FITUR LENGKAP

### 1. Workflow Login

#### Mobile Login
```
PRECONDITION: User sudah terdaftar dan approved

STEPS:
1. User membuka aplikasi
2. Sistem menampilkan Login Screen
3. User memasukkan email dan password
4. User menekan tombol "Masuk"
5. Sistem validasi kredensial
6. IF valid:
   - Redirect ke Home Screen
   - Load data user
   ELSE:
   - Tampilkan pesan error
   - User dapat mencoba lagi

POSTCONDITION: User masuk ke Home Screen
```

#### Web Staff Login
```
PRECONDITION: Staff sudah terdaftar di sistem

STEPS:
1. Staff membuka URL web
2. Sistem menampilkan Login Page
3. Staff memasukkan email dan password
4. Staff menekan tombol "Masuk"
5. Sistem validasi kredensial
6. IF valid:
   - Set session/token
   - Redirect ke Dashboard
   ELSE:
   - Tampilkan pesan error

POSTCONDITION: Staff masuk ke Dashboard
```

### 2. Workflow Peminjaman Buku

#### Via Detail Buku (Mobile)
```
PRECONDITION:
- User sudah login
- Buku tersedia (stock > borrowed)
- User tidak melebihi batas pinjam

STEPS:
1. User mencari buku di Catalog atau Home
2. User tap buku untuk melihat detail
3. User tap tombol "Pinjam Buku"
4. Sistem tampilkan dialog konfirmasi:
   - Judul buku
   - Durasi pinjam
   - Tanggal jatuh tempo
5. User tap "Konfirmasi"
6. Sistem create Pending Loan Request
7. Tampilkan dialog sukses
8. Request masuk ke Web Staff

POSTCONDITION:
- Pending request tercatat
- Menunggu konfirmasi staff
```

#### Via QR Scanner (Mobile)
```
PRECONDITION:
- User sudah login
- User berada di perpustakaan
- Buku memiliki QR code

STEPS:
1. User buka QR Scanner
2. User pilih mode "Peminjaman"
3. User arahkan kamera ke QR buku
4. Sistem decode QR dan cari buku
5. Bottom sheet tampilkan info buku
6. User tap "Pinjam"
7. Dialog konfirmasi muncul
8. User konfirmasi
9. Request dikirim ke Web Staff

POSTCONDITION:
- Pending request tercatat
- Staff dapat approve/reject
```

#### Konfirmasi oleh Staff (Web)
```
PRECONDITION:
- Ada pending loan request
- Staff sudah login

STEPS:
1. Staff buka halaman Konfirmasi
2. Staff lihat daftar pending di tab "Peminjaman"
3. Staff cek ketersediaan buku
4. Staff klik "Konfirmasi" atau "Tolak"
5. IF Konfirmasi:
   - Sistem buat transaksi borrowing
   - Update stok buku (borrowed++)
   - Kirim notifikasi ke member
   ELSE IF Tolak:
   - Input alasan penolakan
   - Kirim notifikasi dengan alasan

POSTCONDITION:
- Request diproses
- Member ternotifikasi
```

### 3. Workflow Pengembalian Buku

#### Via Mobile
```
PRECONDITION:
- User memiliki buku yang dipinjam
- User berada di perpustakaan

STEPS:
1. User buka History Screen
2. User pilih buku yang ingin dikembalikan
3. User tap "Kembalikan"
4. Sistem buka QR Scanner mode Return
5. User scan QR buku
6. Konfirmasi pengembalian
7. Request dikirim ke Web Staff

POSTCONDITION:
- Request return tercatat
- Menunggu proses staff
```

#### Proses oleh Staff (Web)
```
PRECONDITION:
- Ada active borrowing
- Buku sudah di meja pengembalian

STEPS:
1. Staff buka halaman Transaksi
2. Staff cari borrowing di tab "Aktif"
3. Staff klik "Proses Pengembalian"
4. Modal form muncul
5. Staff pilih kondisi buku:
   - Baik (no additional fine)
   - Rusak (+Rp 10.000)
   - Hilang (+Rp 50.000)
6. Sistem hitung denda otomatis:
   - Denda keterlambatan (jika ada)
   - Denda kondisi buku
7. Staff konfirmasi
8. Sistem update:
   - Borrowing status = 'returned'
   - Book borrowed--
   - Member fines += total_denda
9. Kirim notifikasi ke member

POSTCONDITION:
- Buku dikembalikan
- Denda tercatat
- Stok buku bertambah
```

### 4. Workflow Perpanjangan

#### Request dari Mobile
```
PRECONDITION:
- User memiliki active borrowing
- Buku belum overdue (opsional)

STEPS:
1. User buka History Screen
2. User tap buku yang dipinjam
3. User tap "Perpanjang"
4. Dialog perpanjangan muncul:
   - Jatuh tempo saat ini
   - Jatuh tempo baru
   - Durasi perpanjangan
5. User input alasan (opsional)
6. User tap "Ajukan Perpanjangan"
7. Request dikirim ke Web Staff

POSTCONDITION:
- Extension request tercatat
- Status: pending
```

#### Approval oleh Staff (Web)
```
PRECONDITION:
- Ada extension request pending
- Staff sudah login

STEPS:
1. Staff buka halaman Konfirmasi
2. Staff pilih tab "Perpanjangan"
3. Staff review request:
   - Member info
   - Buku info
   - Jatuh tempo saat ini vs baru
   - Alasan perpanjangan
4. Staff klik "Setujui" atau "Tolak"
5. IF Setujui:
   - Update dueDate di borrowing
   - Kirim notifikasi sukses
   ELSE IF Tolak:
   - Input alasan penolakan
   - Kirim notifikasi dengan alasan

POSTCONDITION:
- Request diproses
- Jatuh tempo terupdate (jika approved)
```

### 5. Workflow Registrasi Member Baru

#### Dari Mobile
```
PRECONDITION: User belum memiliki akun

STEPS:
1. User buka aplikasi
2. User tap "Daftar Akun"
3. Register Screen muncul
4. User isi form:
   - Nama lengkap
   - Email
   - Password & konfirmasi
   - Nomor telepon
   - Alamat lengkap
   - Tipe member
5. User upload foto profil
6. User upload kartu identitas:
   - KTP (Umum)
   - KTM (Mahasiswa)
   - KTD (Dosen)
   - Kartu Pelajar (Siswa)
7. User tap "Daftar"
8. Sistem validasi data
9. Request dikirim ke Web Staff
10. Tampilkan pesan "Menunggu verifikasi"

POSTCONDITION:
- Pending registration tercatat
- User tidak bisa login sampai approved
```

#### Verifikasi oleh Staff (Web)
```
PRECONDITION:
- Ada pending registration
- Staff sudah login

STEPS:
1. Staff buka halaman Konfirmasi
2. Staff pilih tab "Registrasi"
3. Staff klik "Detail" untuk review:
   - Foto profil
   - Kartu identitas
   - Data lengkap
4. Staff verifikasi kesesuaian data
5. Staff klik "Setujui" atau "Tolak"
6. IF Setujui:
   - Generate ID Member (M0XX)
   - Buat record member
   - Status = active
   - Kirim email welcome + kredensial
   ELSE IF Tolak:
   - Input alasan penolakan
   - Kirim email penolakan

POSTCONDITION:
- Member terdaftar (jika approved)
- User dapat login
```

### 6. Workflow Moderasi Ulasan

#### Tulis Ulasan (Mobile)
```
PRECONDITION:
- User sudah mengembalikan buku tersebut
- User belum pernah review buku ini

STEPS:
1. User buka History (tab Selesai)
2. User tap buku
3. User tap "Tulis Ulasan"
4. Form review muncul:
   - Rating (1-5 bintang)
   - Komentar
5. User submit
6. Review tercatat

POSTCONDITION:
- Review tampil di detail buku
- Rating buku terupdate
```

#### Moderasi (Web Staff)
```
PRECONDITION:
- Ada review yang dilaporkan
- Staff sudah login

STEPS:
1. Staff buka halaman Ulasan
2. Staff filter "Dilaporkan"
3. Staff review konten ulasan
4. Staff evaluasi:
   - Kata kasar/SARA?
   - Spam/promosi?
   - Tidak relevan?
5. IF Melanggar:
   - Staff klik "Hapus"
   - Konfirmasi penghapusan
   - Review dihapus dari sistem
   ELSE:
   - Tandai sebagai "Reviewed"
   - Hapus flag reported

POSTCONDITION:
- Review dimoderasi
- Kualitas ulasan terjaga
```

---

## 🎨 CATATAN UX/UI

### Mobile App

**Prinsip Desain:**
- Material Design 3
- Bottom Navigation untuk akses cepat (Home, Catalog, History, Profile)
- Pull-to-refresh untuk update data
- Skeleton loading untuk feedback
- Dialog konfirmasi untuk aksi penting
- Toast/Snackbar untuk notifikasi ringan

**Warna Utama:**
- Primary: Hijau (#10b981)
- Secondary: Biru (#3b82f6)
- Error: Merah (#ef4444)
- Surface: Putih/Abu-abu

### Web Staff

**Prinsip Desain:**
- Dashboard-centric layout
- Sidebar navigation fixed
- Responsive (mobile-friendly)
- Card-based content
- Modal untuk forms
- Toast untuk feedback
- Confirmation dialog untuk delete

**Warna Utama:**
- Primary: Hijau (#10b981)
- Background: Abu-abu terang
- Text: Gray-900/Gray-500
- Accent: Blue/Amber/Red untuk status

---

## 📊 STATISTIK & REPORTING

### Dashboard Metrics (Web Staff)

| Metrik | Sumber Data | Update |
|--------|-------------|--------|
| Total Buku | books.length | Real-time |
| Member Aktif | members.filter(active).length | Real-time |
| Buku Dipinjam | borrowings.filter(active).length | Real-time |
| Total Tunggakan | members.reduce(fines) | Real-time |
| Tren 7 Hari | borrowings grouped by date | Daily |
| Distribusi Kategori | books grouped by category | Real-time |
| Buku Terpopuler | borrowings count by book | Weekly |

### Laporan yang Tersedia

1. **Laporan Harian**
   - Peminjaman hari ini
   - Pengembalian hari ini
   - Pendaftaran baru

2. **Laporan Mingguan**
   - Tren peminjaman
   - Member paling aktif
   - Buku paling populer

3. **Laporan Bulanan**
   - Total transaksi
   - Pendapatan denda
   - Pertumbuhan member
   - Inventaris buku

---

## 🔒 KEAMANAN

### Autentikasi
- Email + Password
- Session-based (Web)
- Token-based (Mobile)

### Otorisasi
- Member: Akses mobile app saja
- Staff: Akses web dashboard
- Admin: Full access + settings

### Validasi Data
- Email format validation
- Password minimum length
- Phone number format
- Required field checks

---

## 📝 KESIMPULAN

Sistem PinjamIn Perpus adalah solusi manajemen perpustakaan digital yang terintegrasi dengan baik antara aplikasi mobile untuk member dan dashboard web untuk staff. Dengan workflow yang jelas dan fitur yang lengkap, sistem ini dapat:

1. **Mempermudah member** dalam mencari, meminjam, dan mengembalikan buku
2. **Membantu staff** dalam mengelola inventaris, transaksi, dan member
3. **Mengotomatisasi** proses konfirmasi, perhitungan denda, dan notifikasi
4. **Menyediakan insight** melalui dashboard dan laporan statistik

---

*Dokumentasi ini dibuat untuk PinjamIn Perpus Library Management System*
*Versi: 1.0.0*
*Terakhir diupdate: 2025*
