# 10 — ANDROID UI/UX (Jetpack Compose)

Status: **DESIGN ONLY.** Tidak ada file di `mobileandroid/` yang diubah.

Acuan aktual: `ui/theme/Color.kt` (Primary `#307E32`, Secondary `#C9A961`, Background `#F7FAF0`), `Typography` Roboto dengan display besar, bottom nav 4 item (`Beranda`, `Jelajah`, `Riwayat`, `Profil`), `Navigation.kt` (route string + `NavHost`), komponen existing (`BookCard`, `BookCoverImage`, `CommonComponents`, `Dialogs`).

---

## 1. Arah Visual

| Aspek | Keputusan |
|---|---|
| Karakter | Editorial, tenang, book-centered. Hijau sebagai aksi utama; emas hanya aksen (badge, rating). |
| Permukaan | Netral: `BackgroundLight #F7FAF0`, `Surface #FFFFFF`, garis `Outline #DEE3DE`. |
| Cover buku | Elemen dominan; rasio 2:3; sudut 6 dp; shadow 2 dp; tanpa overlay teks di atas cover kecuali badge kecil. |
| Sudut | Token: `radius-xs 4`, `radius-sm 8`, `radius-md 12`, `radius-pill 999`. **Card = 12**, tombol = 10, chip = 8, avatar = circle, cover = 6. Dilarang memakai pill untuk card/section. |
| Spasi | Grid 4/8: 4, 8, 12, 16, 24, 32. Padding layar horizontal 20. |
| Tipografi | `headlineSmall` untuk judul layar, `titleMedium` untuk nama, `bodyMedium` untuk isi komentar, `labelSmall` untuk metadata. Tidak memakai display >32 sp di dalam list. |
| Garis | Divider 1 dp hanya antar-section; hindari card di dalam card. |
| Warna status | Denda/peringatan: `Warning #FFB370`; error: `#D32F2F`; sukses: `#38B438`. |
| Ikon | Material Icons Extended (sudah ada); ukuran 20/24; semua ikon aksi punya `contentDescription`. |
| Mode gelap | Wajib; semua warna diambil dari `MaterialTheme.colorScheme`, tanpa hardcode. |
| Larangan | Gradient dekoratif, glassmorphism, shadow tebal, emoji sebagai ikon aksi, teks di dalam cover. |

### 1.1 Token Baru (tambahan, bukan mengganti)

```
SocialCardCorner = 12.dp
SocialChipCorner  = 8.dp
CoverCorner       = 6.dp
ScreenPadding     = 20.dp
SectionGap        = 24.dp
ListRowHeight     = 64.dp (min)
TouchTarget       = 48.dp
```

---

## 2. Navigasi

Bottom navigation **tetap 4 item** (tidak ditambah). Sosial masuk melalui:

| Titik masuk | Target |
|---|---|
| Tab **Profil** | Profil sendiri (dengan tab Overview/Books/Lists/Ratings) |
| Avatar/nama di komentar | `PublicProfileScreen(username)` |
| Notifikasi | `NotificationScreen` → deep link |
| Tab **Jelajah** | tambah chip "Reading List" (opsional, fase 6) |
| Tombol "Koleksi" pada Profil | `ReadingCollectionScreen` |

Route baru (mengikuti pola `Screen` sealed class):

```
public_profile/{username}
edit_profile
privacy_settings
followers/{username}
following/{username}
follow_requests
blocked_users
muted_users
reading_collection?status={status}
reading_list/new
reading_list/{listId}/edit
reading_list/{listId}
reading_list/{listId}/followers
book_picker?listId={listId}
notification_settings
moderation_notice/{actionId}
```

Transisi: shared axis horizontal (sudah dipakai 300 ms); profil publik dari komentar memakai slide-in dari kanan, kembali ke posisi scroll komentar (simpan state).

---

## 3. Layar — Profil

### A-SR-01 ProfileScreen (profil sendiri) — rombak `ProfileScreen.kt`

```
┌───────────────────────────────────────────┐
│ AppBar: "Profil"                    ⚙ ⋯   │
├───────────────────────────────────────────┤
│  [Avatar 80]  Budi Santoso                │
│               @budi.santoso               │
│               Pembaca fiksi ilmiah.       │
│                                            │
│   12 Buku   34 Followers   28 Following   │
│                                            │
│   [ Edit Profil ]  [ Pengaturan ]         │
├───────────────────────────────────────────┤
│  Overview | Buku | Daftar | Rating        │  ← TabRow scrollable
├───────────────────────────────────────────┤
│  (isi tab)                                 │
└───────────────────────────────────────────┘
```

- Statistik dapat diklik: Buku → Collection (tab `read`), Followers/Following → halaman masing-masing, Daftar → tab Lists.
- **Tidak ada** tombol Follow pada profil sendiri.
- Tombol "Pengaturan" membuka `SettingsScreen` (existing) yang kini menautkan Privasi, Akun Diblokir, Akun Di-mute, Permintaan Mengikuti.
- Badge kecil `2` pada ikon notifikasi di AppBar bila ada `pending_follow_requests` + unread.
- Status Guest: kartu ajakan membership di atas tab (`GuestPromoCard`) + tombol "Ajukan Keanggotaan" (route existing membership).

**States:** initial skeleton (shimmer pada avatar/teks), loading, error (retry), restricted banner (bila `restricted_until`), offline (cache profil terakhir + banner).

### A-SR-02 PublicProfileScreen — baru

Perbedaan dari profil sendiri:

| Kondisi | Header action |
|---|---|
| `status=not_following` & profil publik | `Tombol Follow` (filled hijau) + `⋯` |
| `status=following` | `Tombol Following` (outlined) + `⋯` |
| `status=requested` | `Tombol Diminta` (disabled) + `Batalkan` di sheet |
| Mutual | Label kecil `Saling mengikuti` di bawah username |
| Profil privat & belum follower | Bio disembunyikan sebagian; tab Books/Lists/Ratings terkunci (`LockedTab`) |
| Diblokir | Layar penuh "Konten tidak tersedia" (tidak menampilkan identitas) |
| Guest viewer | Tombol Follow tetap tampil; aksi lain memicu `MembershipRequiredSheet` |

`⋯` (UserActionsSheet): Bagikan profil, Mute/Unmute, Blokir, Laporkan, Salin username.

**States:** loading skeleton; empty tab (mis. belum ada list); error 404 → layar "Konten tidak tersedia" dengan tombol Kembali; 403 visibility → `LockedTab` dengan ajakan follow.

### A-SR-03 EditProfileScreen (perluas existing)

Field: avatar (tap → bottom sheet Kamera/Galeri/Hapus), nama tampilan (60), username (dengan status validasi inline + sisa masa cooldown), bio (300, counter karakter). Tombol Simpan sticky di bawah; disabled bila tidak ada perubahan. Validasi klien hanya untuk UX; error server ditampilkan per field.

### A-SR-04 PrivacySettingsScreen — baru

Struktur section + radio rows:

```
Siapa yang dapat melihat profil     (Publik / Privat)
Koleksi buku                        (Publik / Pengikut / Privat)
Rating saya                         (Publik / Pengikut / Privat)
Daftar pengikut                     (Publik / Pengikut / Privat)
Daftar mengikuti                    (Publik / Pengikut / Privat)
Daftar bacaan baru                  (Publik / Tanpa daftar / Pengikut / Privat)
[switch] Izinkan penyebutan @
[switch] Sembunyikan dari pencarian
```

Setiap perubahan langsung dikirim (`PUT`) dengan optimistic UI + rollback + Snackbar error. Description kecil menjelaskan "Tanpa daftar: hanya dapat dibuka lewat tautan".

### A-SR-05/A-SR-06 FollowersScreen & FollowingScreen

AppBar dengan judul + jumlah. Search bar (debounce 350 ms, min 2 karakter). Following memiliki filter chip: `Semua`, `Saling mengikuti`, `Tidak mengikuti balik`. Baris: avatar 44, nama + @username, indikator `Saling mengikuti`, tombol kanan (Follow / Following / Diminta / Hapus untuk pemilik). Tap baris → profil. Menu `⋯` pada follower (bila owner): Hapus pengikut, Blokir, Laporkan.

States: loading skeleton 8 baris, empty ("Belum ada pengikut"), error retry, pagination loading footer, unauthorized (visibility) → locked state.

### A-SR-07 FollowRequestsScreen

Daftar kartu: avatar, nama, @username, waktu, tombol `Terima` (filled) + `Tolak` (text). Aksi optimistis dengan undo Snackbar 5 detik (panggil API setelah undo window). Empty state ilustratif teks saja.

### A-SR-08 BlockedUsersScreen / A-SR-09 MutedUsersScreen

Sama polanya: daftar + tombol `Buka blokir` / `Batalkan mute`, search, empty state, penjelasan singkat perbedaan blokir vs mute (satu paragraf di header).

---

## 4. Layar — Reading Collection

### A-SR-10 ReadingCollectionScreen

```
AppBar: "Koleksi Saya"                     +
Filter: [Semua] [Sedang Dibaca] [Ingin Dibaca] [Selesai] [Ditunda] [Tidak Selesai] [Favorit]
Grid 2 kolom: cover 2:3 + judul 2 baris + author 1 baris + status chip kecil
```

- `+` membuka pencarian buku → pilih → `CollectionStatusSheet`.
- Long-press kartu → bottom sheet: Ubah status, Tandai favorit, Hapus dari koleksi.
- Status chip menggunakan warna netral; **Favorit** memakai ikon hati emas.
- Empty state per filter ("Belum ada buku berstatus Selesai").
- Counter di kanan filter: `Selesai (12)`.

### A-SR-11 CollectionStatusSheet (komponen)

Bottom sheet dengan 5 radio status + switch Favorit + tombol `Simpan`. Menampilkan konsekuensi singkat ("Selesai akan dihitung di statistik Buku Dibaca").

---

## 5. Layar — Reading List

### A-SR-12 ReadingListEditorScreen (buat/edit)

```
TopAppBar: ← "Daftar Baru"              [Simpan]
Cover preview (auto grid 2x2 atau custom) [Ganti]
Judul*                                     (120)
Deskripsi                                  (1000, multiline)
Visibilitas  [Publik ▾]
Buku (12)                                  [+ Tambah Buku]
  ≡ [cover] Judul — penulis            ⋯
  ≡ [cover] Judul — penulis            ⋯
Section "Pengaturan lanjutan" (collapsed):
  [switch] Izinkan komentar
  [switch] Izinkan disalin
  [switch] Izinkan disimpan/diikuti
```

- Reorder: drag handle `≡` pada `LazyColumn` item; memakai library reorder? **Tidak menambah dependency baru**: implementasi drag-and-drop sederhana dengan `pointerInput` + `detectDragGesturesAfterLongPress`, atau fallback tombol naik/turun pada menu `⋯` (aksesibilitas). Rekomendasi: sediakan tombol naik/turun di menu agar dapat diakses Tanpa TalkBack gesture.
- Simpan: kirim meta (`PUT`) lalu urutan (`PUT /books/order`) bila berubah; tombol Simpan menampilkan progress.
- Validasi: judul wajib; daftar kosong diperbolehkan (draf) dengan peringatan sebelum publish.

### A-SR-13 BookPickerScreen

Search bar + hasil katalog existing (reuse endpoint `/api/mobile/catalog/search`), checkbox multi-select, chip "Terpilih (n)", tombol `Tambahkan`. Buku yang sudah ada di list ditandai `Sudah ada` dan non-selectable.

### A-SR-14 ReadingListDetailScreen

```
Cover besar (rasio 16:9) + judul + pemilik (avatar, @username)
Deskripsi (maks 3 baris + "Selengkapnya")
11 buku · 4 pengikut · Publik
[ Ikuti Daftar ] [ Salin ] [ Bagikan ]        (sesuai izin)
Daftar buku berurutan: nomor + cover + judul + penulis
Pemilik: [Edit] [⋯ Hapus daftar]
```

- `Ikuti Daftar` → `Following` (outlined) bila sudah.
- `Salin` hanya bila `can_copy`; setelah sukses → dialog "Daftar disalin" + tombol "Buka".
- `Bagikan` memakai `Intent.ACTION_SEND` dengan tautan `https://…/l/{slug}` (bila web publik tersedia) atau `pinjamin://lists/{slug}`.
- `⋯` → Laporkan, Salin tautan.
- Empty state daftar kosong (hanya pemilik melihat tombol tambah).

### A-SR-15 ListFollowersScreen

Daftar pengikut list (khusus pemilik), dengan `Hapus` per baris. Sama polanya dengan FollowersScreen.

---

## 6. Layar — Detail Buku (rombak)

### A-SR-16 BookDetailScreen

Perubahan dari kondisi sekarang (2 tab: Sinopsis, Ulasan):

```
Cover + judul + penulis + meta (tahun, halaman, kategori)
★★★★☆ 4.3  (57 rating)  · 27 dipinjam     ← ringkasan rating DI LUAR tab
[ Pinjam ]  [ ♡ ]  [ + Koleksi ]
────────────────────────────────────────────
Tab:  Sinopsis  |  Komentar (33)
────────────────────────────────────────────
Sinopsis: deskripsi + info penerbit
Komentar: sort [Terbaru|Terpopuler] + daftar komentar + composer sticky
```

- Rating summary adalah section tersendiri: bintang interaktif (tap untuk memberi/mengubah), teks `4.3 dari 57 rating`, distribusi ringkas (bar 0.5–5).
- Untuk Guest: tap bintang → `MembershipRequiredSheet`; rating summary tetap terlihat.
- Tab Komentar memuat `CommentsTab` (A-SR-18). Empty state: "Belum ada komentar. Jadilah yang pertama."
- Semua state: loading skeleton untuk summary & komentar, error retry terpisah per section (rating gagal tidak memblokir sinopsis), pagination footer.
- Deep link `books/{id}/comments/{commentId}` → buka tab komentar, scroll ke komentar, highlight background 1.5 detik.

### A-SR-17 HalfStarRating (komponen)

Implementasi manual dengan `Canvas`/`Icon` berlapis:

```
Row(bintang 1..5):
  for each: Box(width 32) { Icon(StarOutline); Clip(0..fraction) Icon(StarFilled, gold) }
  interaksi: pointerInput → hitung x/lebar → nilai = ceil(x/lebar*10)/2 (0.5 step)
```
Ukuran sentuh 44 dp; label nilai (`4.5`) dapat dibaca TalkBack (`semantics { stateDescription }`).

### A-SR-18 CommentsTab

```
Sort chip
CommentRow:
  avatar 36 | nama + @username + ChipRating(4.5) + waktu
            | isi (spoiler → SpoilerBox "Ketuk untuk menampilkan")
            | ♡ 4   Balas   ⋯ (Edit/Hapus/Laporkan)
  ↳ Replies (maks 3): avatar 28 + nama + isi + ♡
  ↳ "Lihat 2 balasan lainnya"
```

- `ChipRating` kecil (outline emas) hanya muncul bila penulis punya rating untuk buku ini.
- Spoiler: `SpoilerBox` dengan blur/teks tersembunyi + tombol "Tampilkan".
- `⋯` pada komentar orang lain: Laporkan; pada komentar sendiri: Edit, Hapus, (Salin teks).
- Composer (A-SR-19) sticky di bawah saat tab komentar aktif; menampilkan avatar pengguna + placeholder.
- Pagination 20; load more otomatis saat scroll mendekati akhir; error footer dengan retry.
- Moderasi: komentar `status=hidden` milik sendiri tampil dengan banner "Disembunyikan oleh moderator" dan tidak bisa diedit.

### A-SR-19 CommentComposer

Bottom sheet dengan TextField multiline (maks 2000, counter 1900+), switch Spoiler, tombol Kirim. Untuk balasan: header "Membalas @rina". Draft disimpan di `SavedStateHandle` agar tidak hilang saat rotasi.

### A-SR-20 ReportSheet (komponen)

Radio alasan (dari `S-02`), catatan opsional, tombol `Kirim Laporan` (merah outline). Konfirmasi sukses via Snackbar. Untuk `reportable_type=user`, tambahkan konfirmasi "Blokir juga?".

---

## 7. Notifikasi

### A-SR-21 NotificationScreen (perluas)

```
AppBar: "Notifikasi"                [Tandai semua dibaca]
Tab:  Semua | Komunitas | Perpustakaan | Sistem
List item: ikon kategori (warna), judul, pesan 2 baris, waktu relatif, titik biru bila unread
Swipe: arsipkan/hapus (opsional fase 6)
Group: "rina dan 3 lainnya mulai mengikuti Anda" (memakai group_key)
```

- Tap item → deep link; jika fetch gagal 404 → dialog "Konten tidak tersedia lagi".
- Badge unread per tab.
- Empty state per kategori.

### A-SR-22 NotificationSettingsScreen

Matrix kategori × channel (`in_app`, `push`, `email`) dengan switch; quiet hours (time picker); penjelasan singkat. Perubahan langsung `PUT`.

### A-SR-23 ModerationNoticeScreen

Menampilkan sanksi aktif: jenis, alasan (teks kebijakan, bukan identitas pelapor), masa berlaku, dan tombol `Ajukan Banding` (bila `appealable`). Form banding: textarea 2000 + kirim. Status banding ditampilkan bila sudah ada.

---

## 8. Komponen Baru (ringkas)

| Komponen | Fungsi | Catatan |
|---|---|---|
| `SocialAvatar` | avatar + fallback inisial | ukuran 28/36/44/80; ring saat live? tidak |
| `HalfStarRating` | rating 0.5–5 interaktif/readonly | aksesibel |
| `RatingSummaryBlock` | rata-rata + distribusi | di luar tab |
| `RatingChip` | badge rating di komentar | live data |
| `UserRow` | baris pengguna + aksi follow | dipakai 4 layar |
| `FollowButton` | 4 state (Follow/Following/Requested/Self) | ukuran konsisten |
| `VisibilityChip` | ikon + label visibilitas | di list/profil |
| `ReadingStatusChip` | status koleksi | warna netral |
| `SpoilerBox` | menyembunyikan isi | toggle |
| `EmptyState` | ikon + judul + deskripsi + aksi | reuse untuk semua |
| `ErrorState` | pesan + retry | membedakan 403/404/offline |
| `SkeletonList` | shimmer | jumlah baris sesuai layar |
| `MembershipRequiredSheet` | ajakan membership | dipakai semua gate |
| `ConfirmDialog` | konfirmasi destruktif | teks aksi eksplisit |

---

## 9. UX States (wajib per layar)

| State | Perilaku |
|---|---|
| Initial loading | Skeleton, bukan spinner penuh layar (kecuali detail pertama) |
| Refreshing | Pull-to-refresh pada semua daftar |
| Empty | `EmptyState` dengan aksi relevan |
| Error | `ErrorState` + retry; pesan dibedakan: jaringan, 403, 404, 500 |
| Pagination loading | Footer progress, tidak menggeser posisi |
| Unauthorized (Guest) | Konten tetap tampil; aksi memicu `MembershipRequiredSheet` |
| Restricted | Banner kuning dengan masa berlaku; composer disabled |
| Blocked | Layar "Konten tidak tersedia" (tanpa identitas) |
| Offline | Banner "Anda offline"; data cache terakhir (profil/koleksi) tetap tampil |
| Deleted content | Placeholder `[dihapus]` atau dialog saat deep link |

---

## 10. Aksesibilitas

- Semua ikon aksi: `contentDescription` deskriptif (`"Suka komentar Rina"`).
- Rating: `stateDescription = "4.5 dari 5"`; alternatif input via slider pada mode aksesibilitas.
- Kontras teks minimal 4.5:1 (hijau `#307E32` di atas putih = 4.9:1, aman; emas `#C9A961` **tidak** untuk teks kecil).
- Ukuran sentuh ≥ 48 dp; jarak antar target ≥ 8 dp.
- Urutan fokus: header → aksi → tab → isi.
- Dukungan font scale 200%: teks tidak terpotong; cover tetap rasio.
- TalkBack: grup semantik per komentar (`mergeDescendants`).

---

## 11. Entrance & Motion

| Interaksi | Animasi |
|---|---|
| Follow | Tombol morph 180 ms + counter count-up |
| Like komentar | Ikon scale 1.0→1.15→1.0 (120 ms) |
| Tab profil | Fade + slide 12 dp |
| Bottom sheet | Slide up 240 ms |
| Snackbar undo | 5 detik (follow list/remove follower) |
| Skeleton | Shimmer 1.2 s linear |

Tanpa animasi berlebihan; hormati `Settings.Global.ANIMATOR_DURATION_SCALE` (Compose otomatis).

---

## 12. Pemetaan Layar → Endpoint

| Layar | Endpoint |
|---|---|
| A-SR-01 | P-01, follow-requests count, unread count |
| A-SR-02 | P-06, F-01/F-02/F-10, B-02, M-02 |
| A-SR-03 | P-02, P-03, P-04, P-05 |
| A-SR-04 | P-07, P-08 |
| A-SR-05/06 | F-03, F-04, F-05 |
| A-SR-07 | F-06, F-07, F-08, F-09 |
| A-SR-08/09 | B-01..B-03, M-01..M-03 |
| A-SR-10/11 | C-01..C-04 |
| A-SR-12/13 | L-02, L-04, L-06..L-09 + katalog search |
| A-SR-14/15 | L-03, L-10..L-13, L-12, S-01 |
| A-SR-16..19 | R-01..R-04, K-01..K-08 |
| A-SR-20 | S-01, S-02 |
| A-SR-21/22 | N-01..N-05 |
| A-SR-23 | S-03..S-05 |
