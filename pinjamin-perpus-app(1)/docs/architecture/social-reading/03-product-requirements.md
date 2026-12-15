# 03 — PRODUCT REQUIREMENTS

Status: **DESIGN ONLY.** Dokumen ini adalah sumber aturan bisnis (BR-*). Jika bertentangan dengan dokumen lain, urutan prioritas ada di `README.md` §4.

---

## 1. Tujuan Produk

| # | Tujuan | Indikator keberhasilan |
|---|---|---|
| G-1 | Pengguna memiliki identitas membaca yang dapat dibagikan | ≥ 60% member aktif membuat username & bio dalam 60 hari |
| G-2 | Aktivitas membaca terlihat tanpa membocorkan transaksi | 0 insiden kebocoran data pinjaman; statistik agregat tersedia di profil |
| G-3 | Komunitas terkurasi, bukan feed tak terbatas | Reading list & komentar adalah unit utama, bukan like/scroll |
| G-4 | Moderasi terukur dan dapat diaudit | 100% aksi moderasi punya alasan + jejak; 0 aksi tanpa `moderation_actions` |
| G-5 | Tidak merusak alur perpustakaan | Semua endpoint & tabel sirkulasi/denda tetap berfungsi (regresi hijau) |

---

## 2. Functional Requirements

### 2.1 Profil & Identitas

| ID | Requirement | Prioritas |
|---|---|---|
| FR-01 | Pengguna dapat memiliki username unik, display name, bio, avatar | Must |
| FR-02 | Profil sendiri dapat diedit (nama tampilan, bio, avatar) | Must |
| FR-03 | Username dapat diubah dengan batas frekuensi dan tanpa tabrakan | Must |
| FR-04 | Profil publik dapat diakses tanpa login (sesuai privasi) | Must |
| FR-05 | Profil menampilkan statistik: Books Read, Followers, Following, Lists | Must |
| FR-06 | Profil memiliki tab Overview, Books, Lists, Ratings | Must |
| FR-07 | Pemilik dapat mengatur privasi profil & daftar | Must |
| FR-08 | Pemilik dapat melihat followers/following, menghapus follower | Must |
| FR-09 | Pemilik dapat memblokir/mute pengguna lain | Must |
| FR-10 | Profil tidak menampilkan riwayat transaksi peminjaman | Must |

### 2.2 Follow

| ID | Requirement | Prioritas |
|---|---|---|
| FR-11 | Follow profil publik berlaku langsung | Must |
| FR-12 | Follow profil privat membuat follow request | Must |
| FR-13 | Pemilik dapat accept/reject/cancel request | Must |
| FR-14 | Halaman followers/following dengan pencarian & pagination | Must |
| FR-15 | Indikator mutual dan "not following back" | Should |
| FR-16 | Follow list (reading list) terpisah dari follow profil | Must |

### 2.3 Reading Collection

| ID | Requirement | Prioritas |
|---|---|---|
| FR-17 | Menambah buku ke koleksi dengan status baca | Must |
| FR-18 | Mengubah status, menghapus, memindahkan status | Must |
| FR-19 | Status: Currently Reading, Want to Read, Read, Paused, Did Not Finish | Must |
| FR-20 | Favorit sebagai penanda pada entri koleksi | Must |
| FR-21 | Koleksi mengacu ke `books.id`, bukan eksemplar | Must |
| FR-22 | Koleksi mengikuti visibilitas yang diatur pemilik | Must |

### 2.4 Reading List

| ID | Requirement | Prioritas |
|---|---|---|
| FR-23 | Membuat list: judul wajib, deskripsi & cover opsional | Must |
| FR-24 | Menambah/menghapus buku, mengubah urutan (persisten) | Must |
| FR-25 | Visibilitas: public, unlisted, followers, private | Must |
| FR-26 | Pengaturan lanjutan: allow comments, allow copy, allow save/follow | Must |
| FR-27 | Follow list, unfollow, copy list (bila diizinkan), share | Must |
| FR-28 | Detail list menampilkan pembuat, jumlah buku, follower | Must |
| FR-29 | Pemilik dapat mengedit, menghapus (soft delete), melihat follower list | Must |
| FR-30 | Cover otomatis dari gabungan cover buku bila kosong | Should |

### 2.5 Rating

| ID | Requirement | Prioritas |
|---|---|---|
| FR-31 | Member aktif dapat memberi rating 0.5–5 (step 0.5) | Must |
| FR-32 | Rating dapat diubah/dihapus, satu rating aktif per buku | Must |
| FR-33 | Ringkasan: rata-rata, jumlah, distribusi, rating pengguna | Must |
| FR-34 | Rating summary berada di luar tab Sinopsis/Komentar | Must |
| FR-35 | Rating tidak memerlukan peminjaman | Must |

### 2.6 Komentar

| ID | Requirement | Prioritas |
|---|---|---|
| FR-36 | Member aktif dapat membuat komentar (tanpa rating) | Must |
| FR-37 | Edit/hapus komentar milik sendiri | Must |
| FR-38 | Balasan maksimal 1 tingkat | Must |
| FR-39 | Like/unlike komentar | Must |
| FR-40 | Spoiler ditandai dan disamarkan | Must |
| FR-41 | Laporan konten (komentar/list/pengguna) | Must |
| FR-42 | Mention pengguna (fase lanjut, `@username`) | Should |
| FR-43 | Badge rating pengguna di samping nama (live, bukan duplikasi) | Must |
| FR-44 | Sort terbaru/terpopuler, pagination, empty/loading/error state | Must |

### 2.7 Notifikasi

| ID | Requirement | Prioritas |
|---|---|---|
| FR-45 | In-app notification untuk aktivitas komunitas & perpustakaan | Must |
| FR-46 | Push FCM untuk event yang sama | Must |
| FR-47 | Kategori All, Community, Library, System | Must |
| FR-48 | Preferensi per kategori × channel | Must |
| FR-49 | Read/unread, mark all read, deep link ke objek | Must |
| FR-50 | Tidak mengirim notifikasi untuk aksi diri sendiri | Must |
| FR-51 | Cek ulang otorisasi objek sebelum membuka notifikasi | Must |

### 2.8 Moderasi (Web Staff)

| ID | Requirement | Prioritas |
|---|---|---|
| FR-52 | Antrean laporan dengan filter status/prioritas/jenis | Must |
| FR-53 | Detail kasus + konteks konten | Must |
| FR-54 | Aksi: no violation, warning, hide, delete, restrict, suspend, reverse | Must |
| FR-55 | Setiap aksi wajib alasan; tercatat append-only | Must |
| FR-56 | Restriksi pengguna dengan masa berlaku | Must |
| FR-57 | Riwayat moderasi & audit | Must |
| FR-58 | Banding pengguna dan keputusannya | Must |
| FR-59 | Pengaturan komunitas (ambang laporan, kata terlarang, dsb.) | Should |
| FR-60 | Identitas pelapor tidak pernah tampil ke terlapor | Must |

---

## 3. Non-Functional Requirements

| ID | Kategori | Target |
|---|---|---|
| NFR-01 | Performa API baca | p95 < 400 ms untuk feed profil (20 item), < 250 ms untuk list detail (50 item) |
| NFR-02 | Performa tulis | p95 < 500 ms untuk komentar/rating (tanpa menunggu FCM) |
| NFR-03 | Skalabilitas data | Rancangan indeks mendukung 10× data awal tanpa full scan (lihat `07` §11) |
| NFR-04 | Notifikasi | Pengiriman tidak boleh menahan transaksi utama; retry maksimum 3× dengan backoff |
| NFR-05 | Keamanan | Semua endpoint sosial memeriksa otorisasi objek; IDOR test wajib |
| NFR-06 | Privasi | Tidak ada data pinjaman individual pada API sosial (lihat BR-16) |
| NFR-07 | Aksesibilitas | Kontras ≥ 4.5:1, target sentuh ≥ 44×44 dp, `contentDescription` pada semua ikon aksi |
| NFR-08 | Lokalisasi | Bahasa Indonesia, format tanggal `id-ID`, format ISO-8601 untuk API |
| NFR-09 | Observabilitas | Setiap aksi moderasi & spam-block tercatat pada log terstruktur |
| NFR-10 | Kompatibilitas | Klien lama (endpoint review/favorit/notifikasi) tetap berjalan sampai Fase 6 |
| NFR-11 | Konsistensi data | Semua mutasi sosial dalam transaksi DB; counter diperbarui dalam transaksi yang sama |
| NFR-12 | Ketersediaan | Fitur sosial tidak boleh membuat endpoint katalog gagal bila tabel sosial bermasalah (defensive reads) |

---

## 4. Business Rules

### 4.1 Identitas & Keanggotaan

| ID | Aturan |
|---|---|
| **BR-01** | **Guest** = `users` terverifikasi yang belum memiliki `members` aktif. Boleh: katalog, detail buku, profil publik, follow/unfollow, menerima follower, edit profil, atur privasi, ajukan membership. Tidak boleh: list, collection, rating, komentar, like, report. |
| **BR-02** | **Active Member** = `users.status='active'` **dan** punya baris `members` dengan `status='active'`, `member_id` tidak kosong, `membership_type_id` tidak kosong. Ini definisi tunggal yang dipakai semua gate sosial. |
| **BR-03** | **Anonymous** = tanpa token. Hanya baca konten ber-visibility `public`/`unlisted` yang diizinkan. |
| **BR-04** | Status `is_blocked_by_fine` **tidak** membatasi fitur sosial. Blokir denda adalah urusan sirkulasi, bukan perilaku komunitas (kecuali sanksi moderasi eksplisit). |
| **BR-05** | Staf/admin dengan akun staf **tidak otomatis** mendapat profil sosial. Bila staf ingin berinteraksi sosial, gunakan akun member terpisah (satu email = satu akun; staf tidak boleh "menjadi" member pada akun staf). |
| **BR-06** | Suspend/block akun (`users.status`) mencabut seluruh akses sosial seketika, termasuk token aktif tetap valid tetapi setiap request ditolak 403 `account_inactive`. |

### 4.2 Username

| ID | Aturan |
|---|---|
| **BR-07** | Format: `^[a-z0-9](?:[a-z0-9._]{2,28})[a-z0-9]$` (3–30 karakter, huruf kecil, angka, titik, garis bawah; tidak boleh diawali/diakhiri titik/garis bawah; tanpa `..`). |
| **BR-08** | Case-insensitive unik (kolom collation `utf8mb4_unicode_ci` + normalisasi lowercase sebelum simpan/cek). |
| **BR-09** | Daftar terlarang: `admin, administrator, staff, petugas, pinjamin, perpustakaan, support, official, moderator, system, root, api, www` dan varian dengan angka/underscore di akhir. Dicek case-insensitive. |
| **BR-10** | Username dibuat otomatis saat profil pertama kali dibuat: slug dari `users.name` + suffix numerik bila bentrok (`budi`, `budi2`, …). |
| **BR-11** | Perubahan username maksimum 1× per 30 hari, tidak boleh bekas username orang lain dalam 90 hari (tabel riwayat `username_history` opsional; lihat UD-03), dan dicatat di audit. |
| **BR-12** | Nama tampilan (`display_name`) 1–60 karakter, boleh mengandung spasi/emoji terbatas; bukan identifier. |

### 4.3 Follow & Relasi

| ID | Aturan |
|---|---|
| **BR-13** | Follow profil `public` → langsung aktif. Follow profil `private` → `follow_requests.status='pending'`. |
| **BR-14** | Satu pengguna hanya boleh punya satu baris relasi per pasangan (`unique(follower_id, following_id)`) dan satu request pending per pasangan (`unique` parsial di level aplikasi). |
| **BR-15** | Tidak boleh follow diri sendiri; tidak boleh follow pengguna yang memblokir kita (403) atau yang kita blokir (ditolak sebelum request). |
| **BR-16** | Block memutus follow dua arah, membatalkan follow request dua arah, mencegah follow ulang, dan menyembunyikan konten dua arah. |
| **BR-17** | Mute hanya menyembunyikan aktivitas dari feed/notifikasi; tidak memutus follow, tidak memberi tahu yang di-mute. |
| **BR-18** | Remove follower menghapus baris follow. Bila profil private, pengguna tersebut harus mengirim follow request baru untuk kembali. |

### 4.4 Visibilitas

| ID | Aturan |
|---|---|
| **BR-19** | Empat tingkat: `public`, `followers`, `unlisted`, `private`. |
| **BR-20** | `public`: siapa pun (termasuk anonymous) dapat melihat. `followers`: hanya follower aktif yang telah diterima. `unlisted`: dapat diakses via URL langsung oleh siapa pun yang memiliki link, **tidak** muncul di daftar/pencarian/feed, `noindex`. `private`: hanya pemilik (dan staf berizin baca bila diwajibkan moderasi, dengan audit). |
| **BR-21** | Pilihan yang tersedia per objek: profil → `public/private`; koleksi → `public/followers/private`; reading list → keempatnya; tab rating di profil → `public/followers/private` (kolom `ratings_visibility`, independen dari profil); followers/following list → `public/followers/private` (independen satu sama lain). |
| **BR-22** | Perubahan visibilitas berlaku **seketika** untuk request berikutnya, termasuk link lama. Cache (bila ada) harus di-invalidate pada update. |
| **BR-23** | Informasi pinjaman individual **selalu private**: judul yang dipinjam dari transaksi, tanggal pinjam/jatuh tempo, denda, eksemplar, status transaksi, pembayaran. Tidak pernah ada di response sosial mana pun. |
| **BR-24** | Statistik pinjam bersifat publik tetapi **hanya agregat** (`borrow_count`), tidak dapat ditelusuri ke transaksi individual. |

### 4.5 Collection & List

| ID | Aturan |
|---|---|
| **BR-25** | Satu entri per `(user_id, book_id)` pada koleksi; status terakhir menang; perubahan status mempertahankan `started_at`/`finished_at` sesuai aturan di `05` §5. |
| **BR-26** | Books Read dihitung dari entri berstatus `read` (bukan dari peminjaman). |
| **BR-27** | Borrow Count = jumlah `borrowings` dengan status `active`, `overdue`, `waiting_return`, `returned` (bukan `pending`, bukan `cancelled`). |
| **BR-28** | Reading list tidak boleh berisi buku duplikat (`unique(reading_list_id, book_id)`); urutan disimpan pada `position` (integer, reindex 0..n-1 saat reorder). |
| **BR-29** | Follow list independen dari follow profil: unfollow profil tidak menghapus follow list; tetapi akses list selalu mengikuti visibilitas **terbaru** list. |
| **BR-30** | Copy list hanya bila `allow_copy=true` dan visibilitas list mengizinkan pembaca tersebut; hasil copy menjadi list baru milik penyalin dengan visibilitas default `private`. |
| **BR-31** | Allow comments/save hanya dapat diubah pemilik; perubahan tidak menghapus follow/komentar yang sudah ada, tetapi mencegah aksi baru. |

### 4.6 Rating & Komentar

| ID | Aturan |
|---|---|
| **BR-32** | Rating memerlukan Active Member (BR-02); tidak memerlukan peminjaman. |
| **BR-33** | Nilai rating ∈ {0.5, 1.0, …, 5.0}; disimpan `DECIMAL(2,1)`; validasi server menolak nilai lain. |
| **BR-34** | Rating bersifat idempoten per `(user_id, book_id)`: `PUT` membuat atau mengubah; `DELETE` menghapus; tidak ada histori rating ganda. |
| **BR-35** | Rata-rata = `SUM(rating)/COUNT(rating)` dibulatkan 2 desimal; ditampilkan 1 desimal. Cache di `books.rating_avg/rating_count` diperbarui dalam transaksi yang sama. |
| **BR-36** | Komentar memerlukan Active Member; tidak memerlukan rating maupun peminjaman. |
| **BR-37** | Komentar maksimum 2.000 karakter; minimal 1 karakter setelah trim; tanpa HTML (disimpan plain text, di-escape saat render). |
| **BR-38** | Balasan maksimum 1 tingkat: komentar dengan `parent_id = NULL` boleh dibalas; balasan tidak boleh dibalas (server menolak dengan 422 `reply_depth_exceeded`). |
| **BR-39** | Badge rating pada komentar **dihitung live** dari `book_ratings` (tidak disalin ke `book_comments`). Jika rating dihapus, badge hilang. |
| **BR-40** | Spoiler: `is_spoiler=true` menyembunyikan isi di klien sampai pengguna menekan "Tampilkan spoiler"; server tetap mengirim teks (bukan rahasia) agar tidak perlu request tambahan. |
| **BR-41** | Like idempoten `(comment_id, user_id)`; unlike menghapus baris; `like_count` cache diperbarui transaksional. |
| **BR-42** | Pengguna yang sedang dibatasi (`user_restrictions` aktif untuk `comment`) tidak dapat membuat/mengedit komentar atau like. |
| **BR-43** | Komentar/list yang dihapus pemilik menggunakan soft delete; konten dihapus moderator menyimpan snapshot pada `moderation_actions` dan menjadi `status='removed'`. |

### 4.7 Notifikasi

| ID | Aturan |
|---|---|
| **BR-44** | Tidak ada notifikasi untuk aksi yang dilakukan sendiri (self-follow, like komentar sendiri, dsb.). |
| **BR-45** | Notifikasi dikirim setelah transaksi utama commit (`DB::afterCommit`), bukan sebelumnya. |
| **BR-46** | `idempotency_key` unik per event logis (contoh `comment_like:{comment_id}:{actor_id}:{date}`), mencegah duplikat pada retry/queue. |
| **BR-47** | Preferensi per kategori dihormati untuk push & email; in-app tetap dibuat kecuali pengguna mematikan kategori tersebut sepenuhnya. |
| **BR-48** | Sebelum deep link dibuka, backend memvalidasi ulang akses ke objek; jika akses dicabut, tampilkan 404/403 yang aman (tanpa membocorkan keberadaan objek). |
| **BR-49** | Pengguna yang diblokir tidak menerima notifikasi interaksi dari pihak yang memblokir. |

### 4.8 Moderasi

| ID | Aturan |
|---|---|
| **BR-50** | Laporan tidak otomatis = pelanggaran. Aksi hanya setelah pemeriksaan manusia. Ambang laporan hanya menaikkan prioritas. |
| **BR-51** | Setiap aksi moderasi wajib `reason_code` + `reason_text`; tercatat di `moderation_actions` (append-only) dan `transaction_audit_logs`. |
| **BR-52** | Identitas pelapor tidak pernah dikirim ke terlapor atau ke publik. |
| **BR-53** | Sanksi memiliki masa berlaku; `suspend_account` menyetel `users.status='suspended'` dan mencatat pembalikannya. |
| **BR-54** | Reverse action membuat baris aksi baru yang merujuk aksi asal (tidak menghapus baris lama). |
| **BR-55** | Banding hanya untuk sanksi (`warning`, `restrict_feature`, `suspend_account`), maksimum 1 banding aktif per sanksi. |
| **BR-56** | Moderator tidak dapat melihat data sensitif (denda, pembayaran, NIK, alamat) kecuali memiliki permission terkait. |
| **BR-57** | Moderator tidak dapat menindak dirinya sendiri atau anggota staf lain tanpa permission `community.users.restrict`. |

---

## 5. Acceptance Criteria (Contoh Terverifikasi)

| ID | Given | When | Then |
|---|---|---|---|
| AC-01 | Guest login | `POST /api/mobile/social/lists` | 403 `membership_required`, tidak ada baris dibuat |
| AC-02 | Member aktif | `PUT /api/mobile/catalog/books/7/rating` body `{"rating":3.5}` | 200, `book_ratings` 1 baris, `books.rating_count` +1 |
| AC-03 | User sudah rating 4 | `PUT` rating 2.5 | 200, baris diperbarui (bukan duplikat), cache dihitung ulang |
| AC-04 | Profil private | user lain follow | 202, `follow_requests` pending, target menerima notifikasi |
| AC-05 | Profil private | pemilik accept | 200, `user_follows` ada, follower dapat melihat konten `followers` |
| AC-06 | A memblokir B | B membuka profil A | 404 (bukan 403, agar tidak membocorkan), seluruh interaksi ditolak |
| AC-07 | List `followers` | B (bukan follower) mengakses via link | 403 |
| AC-08 | List diubah `private` setelah di-follow | B membuka list | 403 seketika, walau pernah follow |
| AC-09 | Komentar 2.000+ karakter | submit | 422 dengan pesan batas |
| AC-10 | Balasan pada balasan | submit | 422 `reply_depth_exceeded` |
| AC-11 | Komentar di-like 2× oleh user sama | like kedua | 200 idempoten, `like_count` tetap 1 |
| AC-12 | Rating dihapus | profil dibuka | Badge rating pada komentar hilang |
| AC-13 | Laporan dibuat | moderator membuka antrean | Laporan tampil tanpa identitas pelapor ke pihak lain |
| AC-14 | Moderator hide komentar | pengguna membuka detail buku | Komentar tidak tampil; penulis melihat status "disembunyikan" |
| AC-15 | Sanksi aktif expire | pengguna komentar setelah `ends_at` | Diizinkan (restriksi tidak aktif) |
| AC-16 | Notifikasi follow | pengguna membuka | Deep link ke profil; bila profil diblokir, 404 aman |
| AC-17 | Preferensi community push off | ada komentar baru | In-app dibuat, push tidak dikirim |
| AC-18 | Statistik pinjam | anonymous membuka profil publik | Hanya angka agregat; tidak ada judul/tanggal |
| AC-19 | User menghapus list | list muncul di bookmark orang lain | 404, follow list dihapus/ditandai, notifikasi follow tidak dikirim |
| AC-20 | Username diubah | login berikutnya | Profil tampil dengan username baru; link lama 404 (bukan redirect ke akun lain) |

---

## 6. Out of Scope (Fase Ini)

Direct messaging, feed algoritmik, stories, komentar bertingkat, reaksi emoji, grup diskusi, live reading, integrasi media sosial eksternal, API publik pihak ketiga, marketplace buku.
