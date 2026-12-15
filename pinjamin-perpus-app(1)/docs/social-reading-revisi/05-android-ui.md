# 05 — RANCANGAN UI ANDROID (SELURUH LAYAR)

Semua layar mengikuti pola existing: Compose + ViewModel + Repository + ApiService.
Pemetaan layar per konsep §24 dan state wajib §26.

## 1. Peta Rute Navigation.kt

```
BOTTOM TAB
  home                    → HomeScreen (revamp)
  explore                 → ExploreScreen (revamp dari Catalog)
  notifications           → NotificationsScreen (revamp)
  history                 → HistoryScreen (tab Riwayat, existing)
  profile                 → ProfileScreen (revamp tab sosial)

DETAIL BUKU
  book/{bookId}           → BookDetailScreen (revamp; host BookSocialScreen content)
  book/{bookId}/comments  → fokus tab Komentar (arg initialTab)
  book/{bookId}/rating    → membuka RatingBottomSheet langsung

PROFIL & SOSIAL
  profile/edit            → SocialEditProfileScreen
  profile/borrowings      → alias ke tab Riwayat (deep link dari Profil)
  profile/privacy         → PrivacySettingsScreen
  profile/relationships   → RelationshipHubScreen (baru: requests in/out,
                            followers, following, blocked, muted)
  profile/{username}      → PublicProfileScreen
  profile/{username}/followers|following → SocialUserListScreen
  list/{listId}           → ReadingListDetailScreen
  lists                   → ReadingListsScreen (Koleksi Saya)

LAINNYA (existing, dipertahankan)
  auth/*, scanner/*, fine/*, settings, about, help, moderation-status
```

Aturan konteks back: setiap navigasi ke Detail Buku/Profil/Koleksi memakai
`navController.navigate` biasa (stack), sehingga back kembali ke asal
(search, profil, koleksi, notifikasi) — bukan selalu Beranda.

## 2. Layar per Layar

### 2.1 Beranda (HomeScreen — revamp)

| Section | Konten | Sumber |
| --- | --- | --- |
| Header | Sapaan + search bar → Jelajah | — |
| Buku yang mungkin kamu sukai | Carousel cover | `home.recommended` |
| Aktivitas pembaca yang kamu ikuti | 3–5 item ringkas → "Lihat semua" → daftar ringan | `home.followed_activity` |
| Sedang ramai dibicarakan | Grid buku | `home.most_commented` |
| Rating menarik | Grid buku + rata-rata | `home.top_rated` |
| Lanjutkan membaca (member) | Currently Reading | `home.continue` |

Tanpa feed postingan. Anonymous: rekomendasi + trending saja.

### 2.2 Jelajah (ExploreScreen — revamp Catalog)

- Search bar utama → hasil terbagi tab `[Buku] [Pembaca]`.
- Eksplorasi buku: Populer · Rating tinggi · Diskusi aktif · Terbaru · Kategori ·
  Penulis.
- Eksplorasi pembaca: profil publik, pembaca dengan koleksi publik.
- Semua kartu → Detail Buku / Profil Publik.

### 2.3 Detail Buku (BookDetailScreen + BookSocialScreen)

Urutan sesuai konsep §5.1:

1. Header: back (stack-aware) · share · more (lapor info buku, salin link).
2. Informasi utama: cover, judul, penulis, kategori, **rating rata-rata + jumlah
   pemberi rating**, tahun, halaman.
3. Aksi pembaca: tombol status bacaan (dropdown 5 status + favorit) → Buku Saya.
4. Informasi katalog: ISBN, penerbit, bahasa, halaman, lokasi.
5. Ketersediaan: stok + status; tap → bottom sheet detail eksemplar.
6. Sinopsis: expand/collapse.
7. **Tab: Sinopsis | Komentar** (rating bukan tab).
   - Baris rating: "4,4 ★ · 128 orang memberikan rating" + blok **Rating Saya**
     (nilai saya + Ubah Rating, atau tombol Beri Rating) → membuka popup.
   - Tab Komentar: list komentar (avatar, nama @username, **badge rating
     penulis** ⭐4,5 bila ada, teks, waktu, like, Balas, menu), balasan 1
     tingkat (expand), form komentar di bawah.
8. Buku Serupa (horizontal).
9. Buku Lain dari Penulis (horizontal).
10. CTA sticky peminjaman: Pinjam / stok habis / antrean.

**RatingBottomSheet (baru):**
- Judul "Beri Rating", pertanyaan "Bagaimana penilaianmu terhadap buku ini?"
- Kontrol setengah bintang (10 nilai, 0,5–5) + label nilai ("4,5 — Sangat bagus").
- Tombol Simpan / Hapus (bila sudah pernah menilai) / Batal.
- State: idle → saving → success (sheet tutup, baris rating update) / error.

**Badge rating komentator:**
- Baris nama: `Nama · @username` lalu chip kecil `⭐ 4,5` **hanya bila**
  `author_rating != null`. Tanpa label "belum menilai".

### 2.4 Profil Saya (ProfileScreen — revamp)

```
Header: avatar, nama, @username, bio, tanggal gabung
Statistik: Books | Followers | Following  (tap → list terkait)
Aksi: [Edit Profil] [Bagikan Profil] [⚙ Pengaturan]
Menu cepat: Riwayat (pintasan ke tab) · Kelola Hubungan · Privasi
Tabs: Buku Saya | Rating | Koleksi Saya
```

- **Buku Saya**: search dalam koleksi, chip filter (Semua · Ingin Dibaca ·
  Sedang · Selesai · Ditunda · Favorit), list cover+judul+penulis+status;
  aksi per item: ubah status, favorit, hapus; tap → Detail Buku.
- **Rating**: list buku yang dinilai (cover, judul, penulis, nilai saya,
  tanggal) → Detail Buku.
- **Koleksi Saya**: grid kartu koleksi (cover collage/cover pertama, judul,
  jumlah buku, privasi) → Detail Koleksi; FAB "+ Koleksi".

### 2.5 Profil Publik (PublicProfileScreen)

- Header identik + tombol Follow / Following / Requested / Request Follow /
  Follow Back / menu (Block, Report, Mute).
- Tabs: **Buku | Rating | Koleksi** — isi sesuai privasi pemilik; konten
  tersembunyi menampilkan placeholder netral ("Bagian ini privat"), bukan error.
- Tanpa tombol follow/copy pada daftar buku/koleksi.

### 2.6 Kelola Hubungan (RelationshipHubScreen — baru)

Tab: Permintaan Masuk (terima/tolak) · Permintaan Terkirim (batalkan) ·
Followers (remove/block/report) · Following (unfollow) · Blocked (buka blokir) ·
Muted (buka mute). Search di setiap tab.

### 2.7 Koleksi (ReadingLists/Detail)

- Buat koleksi: judul (wajib), deskripsi (opsional), privasi (Publik /
  Followers / Privat).
- Detail: cover, judul, deskripsi, pemilik, jumlah buku, daftar buku terurut;
  pemilik: tambah/hapus buku (BookPickerScreen existing), urutkan (drag),
  edit, ubah privasi, hapus.
- Pengunjung: lihat + buka buku. Tanpa follow/copy/save.

### 2.8 Layar yang Dipertahankan Tanpa Perubahan Besar

Auth, scanner, fine, settings, about, help, moderation-status.
`SettingsScreen` mendapat pintasan ke Privasi & Preferensi Notifikasi.

## 3. Komponen Bersama (ui/components/social)

| Komponen | Dipakai di |
| --- | --- |
| `RatingStars(value, halfStar=true)` | Detail Buku, kartu rating, badge komentator |
| `RatingBadgeChip(value)` | baris nama komentator |
| `BookCard` / `BookGridItem` | Beranda, Jelajah, Koleksi, Serupa |
| `ActivityItemRow` | Beranda (section aktivitas) |
| `NotificationCard` | Notifikasi |
| `AvatarStack` | notifikasi teragregasi |
| `EmptyState(icon, title, desc, cta)` | semua layar |
| `PrivacyLockedPlaceholder` | profil publik terbatas |
| `StatusChip(status)` | Buku Saya |

## 4. State UI Wajib (ringkas per layar)

| Layar | State |
| --- | --- |
| Detail Buku | loading · ditemukan · tidak ditemukan · stok ada/habis · anonymous · guest · member · belum/sudah rating · saving/ok/gagal rating · komentar kosong/ada · kirim komentar loading/ok/gagal · tak boleh komentar (akses) · buku ada/belum di Buku Saya |
| Notifikasi | loading · kosong total · kosong per kategori · error · paginate · guest/anonymous · aksi gagal (optimistic revert) |
| Riwayat | loading · kosong · error · filter status · ringkasan (member) · paginate · guest/anonymous CTA |
| Profil | sendiri · publik orang lain · privat · following · requested · belum follow · blocked · muted · tidak ditemukan · dinonaktifkan · loading · error |
| Buku Saya | kosong · berisi · loading · search tanpa hasil · filter kosong · tambah/hapus/status sukses |
| Rating | belum ada · sudah ada · sheet terbuka · nilai dipilih · saving · sukses · gagal |
| Komentar | kosong · ada · loading · terkirim · gagal · balasan ada/kosong · dibatasi (restriction) · dihapus · dilaporkan |
| Koleksi | kosong · belum punya · ada · privat · tidak ditemukan · creating/editing · tambah/hapus buku · hapus koleksi |

## 5. Notifikasi Push ↔ Layar

- `PinjamInFirebaseMessagingService`: parse `category`, `actor`, `deep_link`;
  tampilkan notifikasi sistem sesuai preferensi; foreground → update badge.
- Tap notifikasi sistem → intent deep link → Navigation memetakan ke route
  (butuh handler deep link di `Navigation.kt` dengan `navDeepLink`).
