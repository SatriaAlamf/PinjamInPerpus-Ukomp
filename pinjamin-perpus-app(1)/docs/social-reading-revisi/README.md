# RANCANGAN REVISI SOCIAL READING PINJAMINPERPUS

> Baseline teknis untuk implementasi. Dokumen ini menerjemahkan **Master Concept —
> Social Reading (revisi)** menjadi rancangan perubahan konkret pada backend Laravel
> dan aplikasi Android yang sudah ada, sehingga tim dapat langsung masuk ke tahap
> implementasi tanpa keputusan desain tersisa.

## Indeks Dokumen

| File | Isi |
| --- | --- |
| [README.md](README.md) | Ringkasan eksekutif, keputusan desain utama, prinsip |
| [01-gap-analysis.md](01-gap-analysis.md) | Audit kondisi kode saat ini vs konsep: pertahankan / ubah / hapus / baru |
| [02-data-model.md](02-data-model.md) | Perubahan database: migrasi baru, deprekasi, relasi antar domain |
| [03-api.md](03-api.md) | Kontrak API lengkap: endpoint baru, perubahan, yang dihapus |
| [04-notifikasi-aktivitas.md](04-notifikasi-aktivitas.md) | **Fokus khusus:** halaman Notifikasi + bottom navbar 5 tab (tab ke-4 = Riwayat transaksi) |
| [05-android-ui.md](05-android-ui.md) | Peta layar Android, navigasi, komponen, daftar state UI wajib |
| [06-roadmap.md](06-roadmap.md) | Tahapan implementasi, urutan kerja, kriteria selesai per tahap |

---

## 1. Ringkasan Eksekutif

Social Reading PinjamInPerpus direvisi dengan lima keputusan struktural:

1. **Postingan dihapus seluruhnya.** Tidak ada model, endpoint, layar, atau feed
   postingan. Profil pembaca murni identitas + referensi bacaan
   (Buku Saya · Rating · Koleksi Saya).
2. **Rating dan komentar dipisah tegas.** Rating = bintang 0,5–5 tanpa teks,
   lewat **popup/bottom sheet** di Detail Buku. Komentar = ruang diskusi bebas
   (pendapat, review percakapan, candaan, balasan 1 tingkat, like).
3. **Rating tampil di samping nama komentator** pada tab Komentar bila pemberi
   komentar pernah menilai buku tersebut.
4. **Buku Saya & Koleksi Saya dibuat sederhana.** Tidak ada follow/copy/save
   koleksi orang lain. Profil orang lain hanya referensi bacaan.
5. **Notifikasi menjadi tab bottom navbar sendiri** (keputusan baru di atas
   konsep dasar): kotak masuk pribadi berisi transaksi perpustakaan (pinjam,
   kembali, perpanjang, denda, reminder), interaksi sosial yang ditujukan ke
   saya (follow, permintaan follow, balasan, like), dan sistem.
6. **Tab "Aktivitas" pada draf awal diisi Riwayat transaksi.** Halaman riwayat
   peminjaman existing kembali ke navbar sebagai tab ke-4 (label "Riwayat");
   aktivitas pembaca yang diikuti tampil sebagai bagian Beranda sesuai konsep
   §16.1. Navbar final: **Beranda · Jelajah · Notifikasi · Riwayat · Profil**.

## 2. Keputusan Desain Utama (Decision Log)

| # | Keputusan | Alasan | Dampak |
| --- | --- | --- | --- |
| D1 | Bottom navbar 5 tab: Beranda · Jelajah · Notifikasi · **Riwayat** · Profil | Notifikasi = inbox pribadi; Riwayat = transaksi milik pengguna (halaman existing, kembali ke navbar sebagai tab ke-4); aktivitas sosial pembaca yang diikuti tampil sebagai bagian Beranda, bukan tab sendiri | `PinjamInBottomNavBar` dirombak; `HistoryScreen` dipromosikan jadi tab |
| D2 | Notifikasi membaca tabel `notifications` yang ada; feed sosial ringkas di Beranda diambil dari endpoint agregat `/mobile/social/home` | Notifikasi butuh read/unread per user; aktivitas sosial di Beranda cukup dari query agregat; tabel `activity_events` ditunda ke tahap lanjut | Backend lebih ramping di rilis pertama |
| D3 | Rating popup (bottom sheet), bukan halaman penuh | Aksi satu ketukan tanpa teks; pengguna tetap di Detail Buku | Tidak ada route baru; 1 composable + 1 ViewModel method |
| D4 | BookReview / ReviewReply / ReviewLike di-deprekasi (arsip, lalu drop) | Konsep akhir: tidak ada ulasan tertulis; data legacy sudah di-backfill ke `book_ratings` + `book_comments` (migrasi `2026_12_02_120015`) | Hapus route `/books/{book}/reviews` publik + moderasi staff review |
| D5 | `reading_list_follows` dihapus | Tidak ada follow koleksi orang lain | Hapus model, route, UI terkait |
| D6 | Notifikasi diperkaya kolom `actor_id`, `subject_type/subject_id`, `action`, `thumbnail_url`, `category` eksplisit | Kartu notifikasi butuh avatar aktor dan deep-link yang andal; kategori sudah ada sebagian di respons Android | 1 migrasi additive, backward compatible |
| D7 | Aktivitas = event terstruktur dengan scope privasi (`public`/`followers`) | Aktivitas bacaan boleh privat; feed hanya menampilkan event yang boleh dilihat viewer | Tabel `activity_events` + kolom `visibility` + filter di query |
| D8 | Riwayat peminjaman **tetap di bottom nav** sebagai tab ke-4 (label "Riwayat") | Kebutuhan harian member; mengisi slot yang pada draf awal disebut "Aktivitas" | `HistoryScreen` dipertahankan sebagai tab; ikon history; revamp ringan |
| D9 | Notifikasi komunitas hanya yang ditujukan ke saya (follow, balasan, like) | Aktivitas pembaca yang diikuti bukan notifikasi; mencegah spam inbox | Publisher memilah event → notifikasi vs aktivitas |

## 3. Prinsip yang Dipertahankan Sepanjang Implementasi

- **Buku adalah pusat interaksi.** Semua konten sosial menempel pada buku,
  pembaca, atau koleksi — tidak ada konten bebas.
- **Peminjaman bukan aktivitas sosial otomatis.** Data transaksi tidak pernah
  masuk feed publik; hanya muncul sebagai notifikasi pribadi pemilik.
- **Privasi diperiksa di backend.** UI hanya menyembunyikan; API yang memutus.
- **Member aktif = kunci fitur sosial tulis.** Anonymous/Guest hanya-baca
  sesuai privasi; semua aksi tulis (rating, komentar, like, koleksi) butuh
  membership aktif — sudah dijaga middleware `social-member`.
- **Setiap layar punya state lengkap** (loading, kosong, error, empty-filter,
  akses ditolak) sesuai §26 konsep.

## 4. Peta Perubahan Tingkat Tinggi

```
BACKEND (Laravel)
├── MIGRASI BARU
│   ├── create_activity_events_table
│   ├── add_social_columns_to_notifications (actor, subject, action, thumbnail)
│   ├── archive_and_drop_book_reviews (+ review_replies, review_likes)
│   └── drop_reading_list_follows
├── DOMAIN BARU
│   └── ActivityFeed (model, controller, publisher, service scope privasi)
├── DOMAIN DIUBAH
│   ├── NotificationOrchestratorService → routing event ke notifikasi vs aktivitas
│   ├── NotificationContentBuilder → konten ber-avatar + deep link
│   └── CommentController::index → sertakan author_rating per komentar
└── DOMAIN DIHAPUS
    ├── ReviewController + route staff reviews/review-replies
    └── ReadingListFollow + route follow koleksi

ANDROID (Kotlin/Compose)
├── NAVIGASI
│   ├── Bottom nav 5 tab: Beranda · Jelajah · Notifikasi · Riwayat · Profil
│   └── Deep-link map untuk notifikasi
├── LAYAR BARU/DIROMBAK
│   ├── NotificationsScreen (revamp: kategori, avatar aktor, deep link)
│   ├── ExploreScreen (revamp Catalog → Jelajah buku+pembaca)
│   ├── HomeScreen (revamp: rekomendasi + aktivitas pembaca yang diikuti + trending)
│   ├── BookDetailScreen (rating popup, tab Komentar, badge rating komentator)
│   └── SocialProfileScreen (tab Buku Saya | Rating | Koleksi Saya, tanpa postingan)
└── DIHAPUS
    └── Semua UI review tertulis & follow koleksi
```
