# 04 — HALAMAN NOTIFIKASI + BOTTOM NAVBAR 5 TAB (TAB KE-4 = RIWAYAT)

> Dokumen fokus sesuai permintaan: **Notifikasi** menjadi halaman + tab bottom
> navbar tersendiri. Notifikasi menangani seluruh notifikasi peminjaman,
> pengembalian, dan perpanjangan yang sudah ada di proyek **dan** notifikasi
> sosial (follow, following, balasan, like).
>
> **Revisi:** slot tab yang pada draf awal disebut "Aktivitas" (feed sosial)
> **diisi ulang dengan halaman Riwayat transaksi** yang sudah ada. Feed sosial
> pembaca yang diikuti tampil sebagai **section Beranda** sesuai konsep §16.1.

## 1. Pemisahan Konseptual

| | **NOTIFIKASI** 🔔 | **RIWAYAT** 🕘 (tab ke-4) | Aktivitas sosial (section Beranda) |
| --- | --- | --- | --- |
| Sifat | Kotak masuk **pribadi** | **Transaksi milik pengguna** | Feed **penemuan/discovery** |
| Pertanyaan | "Ada yang perlu saya tanggapi?" | "Status pinjaman saya bagaimana?" | "Apa yang sedang terjadi di komunitas baca?" |
| Sumber data | Tabel `notifications` (per penerima) | Tabel `borrowings`, `extension_requests`, `fine_*` (existing) | Query agregat `/mobile/social/home` (tahap lanjut: `activity_events`) |
| Isi | Perpustakaan: pinjam, jatuh tempo, terlambat, kembali, perpanjang, denda, reservasi. Komunitas: follow baru, permintaan follow, follow diterima, komentar dibalas, komentar disukai. Sistem: akun, keamanan, pengumuman | Daftar transaksi: status, tanggal pinjam/tempo/kembali, perpanjangan, denda terkait | Rating & status bacaan pembaca yang diikuti, buku ramai dikomentari, rating menarik |
| Read/unread | Ya (inti fitur) | Tidak | Tidak |
| Badge di navbar | Ya (jumlah belum dibaca) | Tidak | — |
| Interaksi | Tap → deep link; tandai dibaca; hapus | Tap → detail transaksi; aksi kembali/perpanjang existing | Tap → Detail Buku / Profil |
| Anonymous | Kosong-state ajakan login | Kosong-state ajakan login | Konten publik saja |
| Guest | Library/system kosong; community tampil | Kosong (belum member) | Konten publik saja |
| Member | Penuh | Penuh | Penuh |

Aturan penting: **aktivitas pembaca yang diikuti TIDAK masuk Notifikasi.**
Notifikasi komunitas hanya interaksi yang ditujukan kepada pemilik inbox.

## 2. BOTTOM NAVBAR — 5 Tab

```
┌──────────────────────────────────────────────────────────┐
│   🏠          🔍           🔔³          🕘           👤    │
│ Beranda    Jelajah    Notifikasi    Riwayat    Profil     │
└──────────────────────────────────────────────────────────┘
```

| Tab | Route | Ikon (filled/outline) | Badge |
| --- | --- | --- | --- |
| Beranda | `home` | home / home_outlined | — |
| Jelajah | `explore` | search / search_outlined | — |
| Notifikasi | `notifications` | notifications / notifications_none | **jumlah belum dibaca (maks tampil 9+)** |
| Riwayat | `history` | history / history_outlined | — |
| Profil | `profile` | person / person_outline | — |

Perubahan dari navbar sekarang (Home, Catalog, History, Profile):

1. `Catalog` → diganti `Explore` (Jelajah: buku **dan** pembaca).
2. `History` **dipertahankan** sebagai tab ke-4, label "Riwayat".
3. `Notifications` naik dari ikon top-bar Home menjadi tab penuh.
4. Ikon bel di top-bar Home **dihapus** (tidak ada duplikat tujuan).

Implementasi (`ui/components/SocialComponents.kt` / `BottomNavItem`):

```kotlin
enum class BottomNavItem(
    val route: String, val label: String,
    val iconFilled: ImageVector, val iconOutlined: ImageVector
) { Home, Explore, Notifications, History, Profile }
```

- Badge: `BadgeBox` pada item Notifikasi, angka dari
  `NotificationViewModel.unreadCounts` (polling ringan saat app resume +
  update dari FCM push).
- Perilaku tap: `navigate(route) { popUpTo(home) { saveState=true };
  launchSingleTop=true; restoreState=true }` — pola existing dipertahankan.
- Ikon top-bar per layar: Beranda (tanpa bel), Jelajah (tanpa bel), Profil
  (Settings gear).

## 3. HALAMAN NOTIFIKASI

### 3.1 Struktur Layar (atas → bawah)

```
┌─────────────────────────────────────────────┐
│ Notifikasi                       [✓ semua] [⚙]│  ← header
│ (✓ semua = tandai semua dibaca; ⚙ = preferensi)│
├─────────────────────────────────────────────┤
│ [Semua] [Perpustakaan] [Komunitas] [Sistem]  │  ← chip kategori + angka unread
├─────────────────────────────────────────────┤
│ HARI INI                                     │  ← pengelompokan waktu (existing helper)
│ ┌─────────────────────────────────────────┐ │
│ │📞 (avatar/ikon)  Buku jatuh tempo 2 hari │ │  ← kartu notifikasi
│ │                  "Laskar Pelangi" jatuh  │ │
│ │                  tempo 7 Des.   • belum  │ │
│ │                  09:00                   │ │
│ └─────────────────────────────────────────┘ │
│ ┌─────────────────────────────────────────┐ │
│ │🧑 (avatar Alam)  Alam mulai mengikuti kamu│ │
│ │                  5 menit lalu     • belum│ │
│ └─────────────────────────────────────────┘ │
│ KEMARIN                                      │
│ ...                                          │
└─────────────────────────────────────────────┘
```

### 3.2 Anatomi Kartu Notifikasi

| Elemen | Sumber data | Aturan |
| --- | --- | --- |
| Leading | `actor.avatar_url` bila ada; jika tidak, ikon per `type` | Avatar bulat 40dp; fallback ikon kategori |
| Judul | `title` | SemiBold; max 2 baris |
| Pesan | `message` | Body kecil; cover buku disebut dengan kutip |
| Thumbnail tambahan | `thumbnail_url` (cover buku) | Untuk notifikasi berkaitan buku |
| Dot belum dibaca | `is_read` | Titik aksen di trailing; kartu background tint tipis |
| Waktu | `created_at` | Relatif ("5 mnt", "2 jam", tanggal untuk >7 hari) |
| Tap | `deep_link` | Navigasi + tandai dibaca otomatis |

### 3.3 Pemetaan Tipe → Tampilan & Tujuan

| Kategori | Type | Ikon/Visual | Deep link tujuan |
| --- | --- | --- | --- |
| library | `borrow_success` | ikon buku hijau + cover | `history` (detail transaksi) |
| library | `due_reminder` | ikon jam oranye + cover | `history` (detail transaksi) |
| library | `overdue` | ikon peringatan merah + cover | `history` (detail transaksi) |
| library | `return_success` | ikon check hijau | `history` (detail transaksi) |
| library | `extension_approved` / `_rejected` | ikon perpanjang | `history` (detail transaksi) |
| library | `fine_created` / `fine_paid` | ikon denda | `fine` |
| library | `reservation_available` | ikon tersedia | `book/{id}` |
| community | `follow_new` | avatar aktor | `profile/{username}` |
| community | `follow_request` | avatar aktor | `relationships/requests` |
| community | `follow_accepted` | avatar aktor | `profile/{username}` |
| community | `comment_reply` | avatar aktor + cover buku | `book/{id}/comments` |
| community | `comment_liked` | avatar aktor (groupable) | `book/{id}/comments` |
| system | `announcement`, `registration_*`, `warning` | ikon info | sesuai `data.target` |

Agregasi via `group_key`: beberapa event serupa dalam window waktu digabung —
"3 orang menyukai komentar kamu", "2 permintaan follow baru" — dengan avatar
stack (maks 3 avatar + angka).

### 3.4 Aksi & Interaksi

- Tap kartu → tandai dibaca → navigasi deep link (konteks kembali = tab Notifikasi).
- Swipe-to-dismiss → hapus (undo snackbar 5 detik).
- Chip "✓ semua" → `markAllAsRead` untuk kategori yang sedang aktif.
- Long-press kartu → menu: Tandai dibaca / Hapus / (komunitas) Lihat profil.
- ⚙ → layar Preferensi Notifikasi existing (grup Community / Reading Activity /
  Library / System, kanal email-push-in-app).

### 3.5 State UI (wajib lengkap)

| State | Tampilan |
| --- | --- |
| Loading pertama | Skeleton 4 kartu |
| Loading paginate | Spinner bawah list |
| Kosong total | Ilustrasi + "Belum ada notifikasi" |
| Kosong per kategori | "Tidak ada notifikasi {kategori}" |
| Error | Pesan + tombol Coba lagi |
| Guest | Library: "Masuk sebagai member untuk menerima info peminjaman" + CTA |
| Anonymous | Ajakan login untuk notifikasi pribadi |
| Kirim aksi gagal (mark read) | Optimistic + revert + snackbar error |

### 3.6 Badge & Sinkronisasi

1. Saat push FCM tiba → increment badge kategori terkait (foreground) atau
   refresh counts.
2. Saat app resume / kembali ke tab → `GET /notifications/counts`.
3. Membuka layar → counts di-refresh; membuka kartu → decrement lokal.

## 4. TAB RIWAYAT (transaksi)

Halaman `HistoryScreen` existing dipromosikan jadi tab ke-4 dengan revamp ringan:

```
┌─────────────────────────────────────────────┐
│ Riwayat                                      │
│ ┌──────────┐ ┌──────────┐ ┌──────────┐       │  ← ringkasan (member)
│ │ Dipinjam │ │ Jatuh    │ │ Denda    │       │
│ │    2     │ │ tempo 1  │ │ Rp 0     │       │
│ └──────────┘ └──────────┘ └──────────┘       │
├─────────────────────────────────────────────┤
│ [Semua] [Dipinjam] [Selesai] [Terlambat]     │  ← filter status
├─────────────────────────────────────────────┤
│ [cover] Laskar Pelangi                       │
│         Dipinjam 3 Des · jatuh tempo 17 Des  │
│         [Perpanjang]          [Kembalikan]   │  ← aksi existing
│ ...                                          │
└─────────────────────────────────────────────┘
```

- Isi dan aksi (kembalikan, perpanjang, lihat denda) **tidak berubah** — hanya
  penempatan dan presentasi.
- Guest: empty state ajakan menjadi member. Anonymous: ajakan login.
- Notifikasi library (`due_reminder`, `overdue`, dll.) deep-link ke transaksi
  pada tab ini.
- Profil tetap menyediakan pintasan sekunder ke Riwayat (tidak wajib).

## 5. AKTIVITAS SOSIAL — SECTION BERANDA (pengganti tab)

Sesuai konsep §16.1, aktivitas pembaca yang diikuti tampil di Beranda:

- Section "Aktivitas pembaca yang kamu ikuti": 3–5 item kalimat terstruktur
  (aktor + verb + objek buku) → tap → Detail Buku; link "Lihat semua" membuka
  daftar ringan (bisa bottom sheet / layar daftar sederhana) — **bukan feed
  postingan**.
- Section "Sedang ramai dibicarakan" dan "Rating menarik" berdampingan.
- Sumber: `GET /mobile/social/home` → `followed_activity` (kosong untuk
  anonymous/guest tanpa following).
- Tabel `activity_events` + endpoint feed dedikasi ditunda (02 §2.1, 03 §1.1).

## 6. RENCANA IMPLEMENTASI ANDROID (bagian ini)

File baru/diubah:

```
ui/navigation/Navigation.kt                  → 5 tab + route notifications + deep link
ui/components/SocialComponents.kt            → BottomNavItem 5 entri + BadgeBox
ui/screens/notification/NotificationScreen.kt → revamp: chip kategori, kartu actor,
                                               group aggregation, swipe dismiss
ui/screens/notification/NotificationViewModel.kt → filter kategori, counts, optimistic read
ui/screens/home/HomeScreen.kt                → section aktivitas pembaca yang diikuti
ui/screens/history/HistoryScreen.kt          → revamp ringan sebagai tab (ringkasan+filter)
data/remote/response/NotificationResponse.kt → tambah actor, action, subject, thumbnail
data/remote/response/HomeResponses.kt        → followed_activity, trending
data/repository/NotificationRepository.kt    → filter category, counts
notification/PinjamInFirebaseMessagingService.kt → parse actor/deep_link, badge
```

Urutan kerja yang disarankan:
1. Backend migrasi notifikasi (kolom sosial) + endpoint counts/category →
2. Android navbar 5 tab + revamp NotificationScreen (library dulu, karena data
   sudah ada) →
3. Android tab Riwayat (revamp ringan) →
4. Backend `/mobile/social/home` + section Beranda →
5. Detail Buku (rating popup & komentar) menyusul.
