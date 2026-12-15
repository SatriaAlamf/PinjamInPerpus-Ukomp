# 15 — TESTING STRATEGY

Status: **DESIGN ONLY.** Tidak ada test yang ditulis pada tahap ini.

Target eksekusi: PHPUnit 11 (backend, SQLite in-memory + MySQL staging), JUnit/Compose Test (Android), Vitest/Playwright opsional (web), uji manual terarah.

---

## 1. Piramida & Cakupan

| Lapis | Jumlah target | Cakupan |
|---|---|---|
| Unit (backend) | ~60 | `SocialAccessService`, `UsernameService`, `RatingService` (perhitungan), `CommentService` (aturan kedalaman), counter |
| Feature/API (backend) | ~120 | Semua endpoint P/F/B/M/C/L/R/K/S/N/A |
| Authorization (backend) | ~45 | Matriks `04` §3 & §4 per aktor |
| Privacy/security | ~25 | Threat `06` §5 |
| Integritas DB | ~15 | Unique/FK/constraint/counter |
| Concurrency | ~6 | Like, rating, follow accept, reorder, counter |
| Migrasi | ~9 | Backfill & rollback |
| Android unit (VM) | ~35 | State/optimistic/error mapping/pagination |
| Android UI (Compose) | ~20 | State utama & interaksi kunci |
| Web | ~15 | Guard, tabel, aksi, error |
| E2E (manual/otomasi) | 22 skenario | `§5` |

---

## 2. Backend — Unit Test

| ID | Objek | Kasus |
|---|---|---|
| T-U-01 | `SocialAccessService` | public/private/followers/unlisted × {anon, guest, follower, owner, blocked} |
| T-U-02 | `SocialAccessService` | block dua arah menang atas public |
| T-U-03 | `UsernameService` | regex, reserved, cooldown, suffix generation, tabrakan berulang |
| T-U-04 | `RatingService` | rata-rata & distribusi untuk 0.5, campuran, satu rating |
| T-U-05 | `RatingService` | nilai 3.3 ditolak; 0.5 & 5.0 diterima |
| T-U-06 | `CommentService` | balasan pada balasan ditolak |
| T-U-07 | `CommentService` | sanitasi tag & batas 2000 |
| T-U-08 | `ReadingListService` | reorder valid/invalid, reindex |
| T-U-09 | `ReadingCollectionService` | transisi status & `finished_at` |
| T-U-10 | `ModerationService` | reverse action mengembalikan state |
| T-U-11 | Counter | follow/unfollow/like/rating menaikkan/menurunkan tepat 1 |
| T-U-12 | `NotificationContentBuilder` | template 8 event |

---

## 3. Backend — Feature & Authorization

### 3.1 Matriks wajib (dipadatkan)

| Kelompok | Skenario kunci |
|---|---|
| Profil (P) | guest buka profil sendiri (profil dibuat), member edit, non-owner edit → 403, username bentrok → 409, cooldown → 429 |
| Follow (F) | follow public langsung; private → 202; accept oleh non-target → 403; accept dobel → 409; remove follower oleh non-owner → 403 |
| Block/Mute (B/M) | block menghapus follow dua arah; follow setelah block → 404; mute tidak memutus follow |
| Collection (C) | guest PUT → 403; member upsert → 200; statistik benar; delete idempoten |
| List (L) | guest create → 403; list private → 403 untuk non-owner; copy tanpa allow_copy → 403; reorder mismatch → 422; follow list private → 403 |
| Rating (R) | guest → 403; member tanpa pinjam → 200; edit → 1 baris; delete → cache turun |
| Comment (K) | guest → 403; balasan 1 tingkat; like idempoten; edit komentar orang → 403 |
| Report (S) | report diri sendiri → 422; duplikat → 200 idempoten; alasan invalid → 422 |
| Notifikasi (N) | filter kategori; read-all per kategori; milik orang lain → 404 |
| Staff (A) | setiap endpoint tanpa permission → 403; dengan permission → 200; suspend oleh moderator → 403 |

### 3.2 Validasi

- Semua FormRequest: field wajib, tipe, batas panjang, enum.
- `per_page=51` → 422; `sort=xxx` → 422.
- Unicode/emoji dalam bio dan komentar tidak merusak penyimpanan.
- Komentar kosong setelah trim → 422.

### 3.3 Privasi (kontrak response)

| ID | Uji |
|---|---|
| T-PRIV-01 | Response profil publik **tidak** memuat `borrowings`, `member_id`, `email`, `phone`, `fines` |
| T-PRIV-02 | Response komentar tidak memuat email/telepon penulis |
| T-PRIV-03 | `private` mengembalikan 403 untuk tab; 404 untuk profil blocked |
| T-PRIV-04 | `unlisted` tidak muncul di `/lists/discover` dan `/search` |
| T-PRIV-05 | Perubahan visibility langsung berlaku tanpa cache basi (panggil 2× dengan jeda 0) |
| T-PRIV-06 | Statistik pinjam hanya angka (`borrow_count`), tanpa judul/tanggal |
| T-PRIV-07 | Notifikasi lama menunjuk objek yang kini private → 404 |

---

## 4. Android

### 4.1 ViewModel

| ID | Uji |
|---|---|
| T-AVM-01 | `OwnProfileViewModel` memuat profil & capabilities, error 500 → `UiError.Server` |
| T-AVM-02 | `toggleFollow` optimistis; kegagalan mengembalikan state |
| T-AVM-03 | `FollowListViewModel` pagination append + dedupe |
| T-AVM-04 | `ReadingCollectionViewModel` filter status & statistik |
| T-AVM-05 | `ReadingListEditorViewModel` validasi judul, simpan meta+urutan |
| T-AVM-06 | `CommentSectionViewModel` kirim komentar, optimistic append, rollback |
| T-AVM-07 | like optimistis & rollback saat 429 |
| T-AVM-08 | 403 membership → event `MembershipRequired` |
| T-AVM-09 | `NotificationPreferencesViewModel` menyimpan matrix |
| T-AVM-10 | Error mapping 401 → logout event |

### 4.2 Compose UI

- `ProfileScreen`: tab berganti, statistik tampil, tombol edit ada, tidak ada tombol follow.
- `PublicProfileScreen`: 4 state tombol (Follow/Following/Requested/Self).
- `Reviewer` (manual): `HalfStarRating` menghasilkan 0.5–5, aksesibel (contentDescription).
- `CommentsTab`: spoiler tersembunyi & dapat ditampilkan; badge rating muncul/hilang.
- `PrivacySettingsScreen`: perubahan memicu satu panggilan per field.
- `ReadingListEditor`: tambah buku, hapus, reorder tombol naik/turun.
- `NotificationScreen`: tab kategori memfilter; badge unread.

### 4.3 Navigation & State

- Deep link FCM membuka layar yang benar; objek dihapus → state aman.
- Rotasi pada composer tidak menghilangkan draft.
- Back dari profil publik mengembalikan posisi scroll komentar.

---

## 5. End-to-End (Skenario Wajib)

| # | Skenario | Aktor | Hasil |
|---|---|---|---|
| E2E-01 | Guest melihat profil publik | Guest | Profil + statistik agregat tampil, tanpa data pinjam |
| E2E-02 | Guest mencoba membuat reading list | Guest | 403 `membership_required`; UI menampilkan ajakan membership |
| E2E-03 | Guest mengikuti profil publik | Guest | Follow aktif, target menerima notifikasi |
| E2E-04 | Guest meminta follow profil privat | Guest | Request pending, UI "Diminta" |
| E2E-05 | Pemilik menerima request | Member | Follow aktif, notifikasi ke peminta |
| E2E-06 | Member membuat collection | Member | Entri tersimpan; statistik naik |
| E2E-07 | Member membuat reading list | Member | List dibuat; muncul di profil |
| E2E-08 | Member menambah & mengurutkan buku | Member | Urutan tersimpan setelah refresh |
| E2E-09 | Member memberi rating 3.5 | Member | Rata-rata & distribusi berubah; badge muncul di komentar |
| E2E-10 | Member menulis komentar | Member | Komentar tampil; author badge bila ada rating |
| E2E-11 | Pengguna membalas komentar | Member | Balasan 1 tingkat; notifikasi ke penulis induk |
| E2E-12 | Pengguna menyukai komentar | Member | Like idempoten; notifikasi (setelah debounce) |
| E2E-13 | Pengguna memblokir pengguna lain | Member | Follow putus; profil 404; tidak ada notifikasi |
| E2E-14 | Pengguna menghapus follower | Member | Follower hilang; private → request ulang |
| E2E-15 | Pengguna mengubah visibility list | Member | Akses langsung 403 tanpa refresh klien |
| E2E-16 | Pengguna menerima notifikasi & membukanya | Member | Deep link ke objek yang benar |
| E2E-17 | Pengguna melaporkan komentar | Member | Laporan dibuat; terlapor tidak tahu |
| E2E-18 | Moderator memproses laporan | Moderator | Kasus resolved + aksi tercatat |
| E2E-19 | Moderator menyembunyikan komentar | Moderator | Komentar hilang dari publik; penulis melihat status |
| E2E-20 | Pengguna mengajukan banding | Member | Banding pending; keputusan memicu notifikasi |
| E2E-21 | Peminjaman tetap berjalan setelah fitur sosial | Member | Regresi sirkulasi hijau |
| E2E-22 | Admin mengubah pengaturan komunitas | Admin | Batas komentar berlaku pada komentar baru |

### 5.1 Edge Case Wajib

| # | Kasus | Harapan |
|---|---|---|
| E2E-X1 | 2 like bersamaan | 1 baris; count 1 |
| E2E-X2 | Rating diubah saat list rating dibuka | Angka konsisten setelah refresh |
| E2E-X3 | Balasan pada balasan | 422 |
| E2E-X4 | Komentar induk dihapus | Balasan tampil dengan placeholder |
| E2E-X5 | List di-private setelah di-follow | 403 seketika |
| E2E-X6 | Block saat follow request pending | Request cancel; tidak bisa accept |
| E2E-X7 | Username diganti | Link lama 404, bukan redirect |
| E2E-X8 | Guest menjadi member | Gate terbuka; koleksi/list baru dapat dibuat |
| E2E-X9 | Membership dicabut | Penulisan baru 403; konten lama tetap |
| E2E-X10 | Sanksi kedaluwarsa | Aksi diizinkan kembali |
| E2E-X11 | Moderator suspend lalu unsuspend | Akun aktif; riwayat tetap |
| E2E-X12 | Notifikasi saat preferensi off | In-app ada, push tidak |

---

## 6. Integritas & Konkurensi

| ID | Uji |
|---|---|
| T-DB-01 | `unique(follower_id, following_id)` menolak duplikat |
| T-DB-02 | `unique(book_id, user_id)` pada rating |
| T-DB-03 | `unique(reading_list_id, book_id)` |
| T-DB-04 | `unique(comment_id, user_id)` pada like |
| T-DB-05 | `unique(reporter_id, type, id)` pada report |
| T-DB-06 | CHECK rating di luar 0.5–5 ditolak |
| T-DB-07 | CHECK self-follow ditolak |
| T-DB-08 | Hapus user → cascade profil/entri/list; audit `SET NULL` |
| T-CON-01 | Dua request follow bersamaan → 1 baris, counter 1 |
| T-CON-02 | Dua like bersamaan → 1 baris |
| T-CON-03 | Rating PUT bersamaan → 1 baris, cache benar |
| T-CON-04 | Accept request bersamaan → 1 follow, 1 notifikasi |
| T-CON-05 | Reorder bersamaan → salah satu 409/422, tidak ada posisi duplikat |
| T-CON-06 | Counter `liked_count` tidak negatif |

---

## 7. UAT (Product Sign-off)

| ID | Kriteria | Aktor |
|---|---|---|
| UAT-01 | Profil & privasi dapat dikelola tanpa penjelasan tambahan | Member |
| UAT-02 | Follow/request terasa jelas statusnya | Guest/Member |
| UAT-03 | Collection & list selesai dalam < 2 menit per tugas | Member |
| UAT-04 | Rating dapat diberikan dengan satu ketukan | Member |
| UAT-05 | Komentar & balasan nyaman, spoiler aman | Member |
| UAT-06 | Notifikasi relevan & tidak membanjiri | Member |
| UAT-07 | Laporan diproses < 24 jam pada uji | Moderator |
| UAT-08 | Tidak ada data pinjaman terlihat di sosial | QA |
| UAT-09 | Alur perpustakaan tidak berubah | Kasir |
| UAT-10 | Aksesibilitas dasar lulus (TalkBack, font 200%) | QA |

---

## 8. Security Testing

Eksekusi tiap butir threat `06` §5: T-SEC-01..T-SEC-20. Minimum otomatis:

- IDOR sweep: untuk setiap endpoint dengan `{id}`, uji dengan ID milik pengguna lain.
- Permission sweep: untuk setiap endpoint `community/*`, uji tanpa permission dan dengan permission salah.
- Kontrak response: assert tidak ada key terlarang (`email`, `phone`, `borrowed_books`, `fines`, `due_date`).
- Rate limit: loop sampai 429, pastikan tidak ada bypass dengan header berbeda.
- XSS: komentar `<script>` tersimpan sebagai teks dan tampil sebagai teks (web & Android).

---

## 9. Performance Testing

| Uji | Target |
|---|---|
| GET profil (20 item list) | p95 < 400 ms @ 100 rps |
| GET komentar (20 item, 3 balasan) | p95 < 300 ms @ 150 rps |
| PUT rating | p95 < 250 ms @ 30 rps |
| POST komentar | p95 < 400 ms @ 30 rps |
| Antrean moderasi (50 baris) | p95 < 400 ms @ 20 rps |
| Notifikasi queue | 500 event/menit, backlog < 60 detik |
| N+1 check | query count konstan terhadap jumlah item |

Gunakan data seed 10.000 user, 50.000 komentar, 20.000 rating, 5.000 list.

---

## 10. Migrasi & Rollback Test

| ID | Uji |
|---|---|
| T-MIG-01 | Backfill review→rating/comment 100% dengan hitungan cocok |
| T-MIG-02 | Backfill favorite→entry tidak menghilangkan favorit |
| T-MIG-03 | Backfill profil username tanpa bentrok |
| T-MIG-04 | Backfill notifikasi `user_id` lengkap |
| T-MIG-05 | Dry-run melaporkan selisih tanpa menulis |
| T-MIG-06 | Rollback migration tanpa kehilangan tabel legacy |
| T-MIG-07 | Aplikasi lama tetap berjalan dengan skema baru (dual-read) |
| T-MIG-08 | Idempotensi: backfill dijalankan 2× tidak menggandakan |
| T-MIG-09 | Waktu eksekusi pada salinan produksi < jendela pemeliharaan |

---

## 11. Regresi

Setelah setiap fase, jalankan seluruh suite existing (35 file feature) + smoke manual:

1. Login/OTP/Google.
2. Katalog & pencarian.
3. Pinjam → setujui → kembalikan.
4. Perpanjangan & denda (Xendit sandbox).
5. Eksemplar (QR, inspeksi, maintenance).
6. Membership application → approve.
7. Notifikasi perpustakaan.
8. Web staff: dashboard, sirkulasi, member, laporan.

Kegagalan regresi = blocker fase.

---

## 12. Pelaporan & Traceability

Setiap test wajib merujuk ID requirement:

| Test | Requirement |
|---|---|
| AC-01..20 | FR/BR terkait |
| T-SEC-* | T-01..T-20 |
| E2E-* | FR kelompok alur |

Template laporan fase:

```
Phase X — Test Report
- Total test: n (unit a, feature b, android c, web d)
- Lulus: ...  Gagal: ...  Skipped: ...
- Regresi: hijau/merah (daftar)
- Temuan: (severity, ID, deskripsi, status)
- Gate: G-X lulus/tidak
```
