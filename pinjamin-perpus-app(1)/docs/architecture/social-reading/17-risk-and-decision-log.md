# 17 — RISK & DECISION LOG

Status: **DESIGN ONLY.** ADR di sini mengikat seluruh dokumen lain (`README.md` §4).

---

## 1. Register Risiko

Skala: Probabilitas (P) & Dampak (D) = L/M/H. Skor = P×D (L=1, M=2, H=3).

| ID | Risiko | P | D | Skor | Mitigasi | Fase |
|---|---|---|---|---|---|---|
| R-01 | Migrasi rating/komentar kehilangan atau menggandakan data | M | H | 6 | Backfill idempoten, dry-run, verifikasi hitung, legacy tidak di-drop | 3 |
| R-02 | Kebocoran data pinjaman melalui endpoint sosial | M | H | 6 | Serializer allowlist + kontrak test + review keamanan | 1–3 |
| R-03 | Bypass block melalui endpoint lain | M | H | 6 | `SocialAccessService` terpusat + test T-SEC-03 di semua listing | 1–5 |
| R-04 | Notifikasi member-keyed tidak sampai ke Guest | H | M | 6 | Expand `user_id`, dual-write, backfill, test Guest | 4 |
| R-05 | Perubahan visibility tidak langsung berlaku (cache) | M | M | 4 | Cache key dengan `privacy_epoch`, invalidasi on-write, test T-PRIV-05 | 1–2 |
| R-06 | `ALTER TABLE notifications` mengunci tabel lama | M | M | 4 | Maintenance window, ukur pada salinan, siapkan rollback | 4 |
| R-07 | Regresi sirkulasi/denda akibat perubahan `Book` accessor | M | H | 6 | Fallback accessor, regresi wajib, feature flag | 3 |
| R-08 | Moderator tanpa izin menindak akun | L | H | 3 | Permission terpisah + 403 test + UI menyembunyikan | 5 |
| R-09 | Spam komentar/follow dari akun baru | H | M | 6 | Rate limit, membership gate, deteksi pola | 1–3 |
| R-10 | Rating manipulation (banyak akun) | M | M | 4 | Email terverifikasi + membership + monitoring | 3 |
| R-11 | Reorder list menghasilkan posisi duplikat | M | M | 4 | Validasi himpunan + transaksi + test konkurensi | 2 |
| R-12 | Upload avatar/cover disalahgunakan | M | M | 4 | MIME, ukuran, re-encode, nama acak | 1–2 |
| R-13 | Android lama rusak karena DTO berubah | L | H | 3 | Field aditif; perubahan tipe `rating` hanya pada DTO baru | 3 |
| R-14 | Beban query profil (N+1) memperlambat katalog | M | M | 4 | Eager loading, withCount, test N+1 | 1–3 |
| R-15 | Duplikasi sistem favorit (legacy vs baru) | H | L | 3 | Dual-write + adapter + migrasi terjadwal | 2, 6 |
| R-16 | Dua sistem moderasi paralel membingungkan staf | M | M | 4 | Sidebar jelas, redirect bertahap, satu backlog | 5–6 |
| R-17 | Estimasi fase melebihi kapasitas tim | M | M | 4 | Paralelisasi backend/android/web, gate per fase | 1–7 |
| R-18 | Dokumen dan implementasi menyimpang | M | M | 4 | Audit delta Phase 0, ADR wajib untuk perubahan | semua |
| R-19 | Schema drift: `book_ratings`/`book_comments` ada di DB dev tanpa migration tercatat | H | H | 9 | Baseline final + migration reconcile terjaga (hanya drop bila kosong); larang perubahan skema di luar migration | 0, 3 |
| R-20 | Pekerjaan paralel di worktree (rating/komentar, Android) hilang atau terduplikasi | H | M | 6 | Bekukan worktree tersebut; konsolidasi ke `fitur-komunitas` sebelum Phase 1; satu pemilik per area | 0 |

---

## 2. Asumsi

| ID | Asumsi | Dampak bila salah |
|---|---|---|
| A-01 | MySQL 8 InnoDB mendukung `CHECK`; SQLite test mengabaikannya | Validasi rating harus tetap di service |
| A-02 | Sanctum token tetap dipakai (tidak pindah ke cookie session) | CSRF perlu ditinjau ulang |
| A-03 | FCM HTTP v1 tetap tersedia dan `FcmService` berfungsi | Perlu fallback in-app saja |
| A-04 | Queue worker `notifications` berjalan di produksi | Notifikasi tertunda |
| A-05 | Web staff & Android merilis terpisah; backend harus kompatibel dengan keduanya | Perlu versioning |
| A-06 | Tidak ada kebutuhan multi-bahasa pada fase ini | Struktur i18n ditunda |

---

## 3. Keputusan yang Sudah Ditetapkan Produk (tidak diubah)

| ID | Keputusan |
|---|---|
| PD-01 | Guest boleh follow, melihat profil, mengatur privasi, ajukan membership |
| PD-02 | Guest **tidak** boleh membuat list, mengelola collection, rating, komentar |
| PD-03 | Rating eligibility = `ANY_MEMBER` (tanpa syarat pinjam) |
| PD-04 | Rating 0.5–5, step 0.5 |
| PD-05 | Komentar eligibility = Member |
| PD-06 | Balasan maksimum 1 tingkat |
| PD-07 | Borrowed book visibility = private |
| PD-08 | Borrowing statistics visibility = public (agregat) |
| PD-09 | Navigasi utama Android tetap 4 item |
| PD-10 | Moderasi berada di web staff, bukan aplikasi terpisah |

---

## 4. Architecture Decision Records

### ADR-SR-001 — Semua entitas sosial ber-FK ke `users`, bukan `members`

- **Konteks:** `members` hanya ada setelah membership disetujui; Guest tidak punya baris.
- **Keputusan:** profil, follow, list, collection, rating, komentar, laporan → `users.id`.
- **Alternatif:** FK ke `members` (ditolak: memaksa Guest punya member dummy).
- **Konsekuensi:** gate membership dipisahkan dari kepemilikan data; statistik member diambil via relasi.
- **Status:** Accepted.

### ADR-SR-002 — Otorisasi terpusat di `SocialAccessService` + Policy

- **Konteks:** aturan visibility/block dapat tersebar di puluhan endpoint.
- **Keputusan:** satu resolver + scope model `visibleTo`; controller tidak menulis logika blok.
- **Konsekuensi:** wajib ada test unit resolver; semua listing memakai scope.
- **Status:** Accepted.

### ADR-SR-003 — Unlisted memakai slug acak dan tidak diindeks

- **Konteks:** "dapat diakses via link" tanpa token.
- **Keputusan:** `reading_lists.slug` 10 karakter base62, unik; tidak muncul di discover/search; `noindex`.
- **Status:** Accepted.

### ADR-SR-004 — Objek yang diblokir/tidak berhak → 404, bukan 403

- **Konteks:** mencegah enumerasi keberadaan akun/konten.
- **Keputusan:** block/private/soft-deleted → 404; 403 hanya untuk "ada tetapi visibility tidak cukup" pada objek yang memang diketahui (tab profil).
- **Status:** Accepted.

### ADR-SR-005 — Guest dapat menerima notifikasi (user-level)

- **Konteks:** follow request/balasan komentar relevan bagi Guest.
- **Keputusan:** `notifications.user_id` menjadi kanonik; `member_id` legacy dipertahankan sementara.
- **Status:** Accepted.

### ADR-SR-006 — Favorit adalah flag, bukan status koleksi

- **Konteks:** produk menyebut Favorites sebagai status ke-6; namun favorit dapat berdampingan dengan status lain.
- **Keputusan:** `user_book_entries.is_favorite`; tab Favorit memfilter flag.
- **Alternatif:** enum status `favorite` (ditolak: kehilangan status baca).
- **Status:** Accepted (dengan catatan UD-01).

### ADR-SR-007 — Rating aggregate di-cache di `books`

- **Konteks:** sorting `rating` sudah ada di katalog (`withAvg` pada `reviews`).
- **Keputusan:** `books.rating_avg`, `books.rating_count` diperbarui transaksional + command reconcile.
- **Alternatif:** hitung on-the-fly (ditolak: mahal saat sorting).
- **Status:** Accepted.

### ADR-SR-008 — Rating & komentar dipisah; legacy diarsipkan

- **Konteks:** `book_reviews` menggabungkan keduanya dan mensyaratkan pinjam.
- **Keputusan:** tabel baru, backfill, `book_reviews` read-only sampai Fase 6.
- **Status:** Accepted.

### ADR-SR-009 — Visibilitas objek adalah otoritas objek

- **Konteks:** apakah profil private menurunkan visibilitas list publik?
- **Keputusan:** tidak. Profil private hanya menyembunyikan dari penjelajahan/pencarian; akses langsung mengikuti visibilitas objek. Block tetap mengalahkan semuanya.
- **Konsekuensi:** list `public` milik profil private tidak muncul di discover.
- **Status:** Accepted.

### ADR-SR-010 — Mute menekan push, mempertahankan in-app bertanda

- **Konteks:** mute tidak boleh senyap total (pengguna mungkin ingin melihat).
- **Keputusan:** in-app tetap dibuat dengan `muted_by_viewer=true`; push tidak dikirim; email tidak dikirim.
- **Status:** Accepted.

### ADR-SR-011 — Buku terhapus dikecualikan dari statistik baca

- **Konteks:** buku bisa dihapus dari katalog.
- **Keputusan:** entri koleksi disembunyikan; tidak dihitung pada `books_read_count`; data tetap tersimpan.
- **Status:** Accepted.

### ADR-SR-012 — Avatar melalui `AvatarStorageService`, bukan URL eksternal

- **Konteks:** `users.photo` saat ini menerima string bebas.
- **Keputusan:** upload divalidasi + disimpan lokal, `avatar_path` relatif; klien menerima `avatar_url` hasil storage.
- **Status:** Accepted.

### ADR-SR-013 — Komentar disimpan plain text, di-escape saat render

- **Konteks:** mencegah XSS.
- **Keputusan:** `strip_tags`, tanpa HTML/markdown pada fase ini; Android & web merender teks dengan newline.
- **Status:** Accepted.

### ADR-SR-014 — Kedalaman balasan dijaga aplikasi

- **Konteks:** MySQL tidak memiliki CHECK lintas-baris.
- **Keputusan:** `CommentService` memvalidasi induk; `parent_id` hanya untuk induk `parent_id IS NULL`; test wajib.
- **Status:** Accepted.

### ADR-SR-015 — Riwayat moderasi append-only + audit ganda

- **Konteks:** kebutuhan bukti dan anti-tamper.
- **Keputusan:** `moderation_actions` tanpa update/delete + salinan `transaction_audit_logs`.
- **Status:** Accepted.

### ADR-SR-016 — Konfigurasi komunitas memakai tabel `settings` existing

- **Konteks:** menghindari tabel konfigurasi baru.
- **Keputusan:** key `community.*`; validasi tipe di controller.
- **Status:** Accepted.

### ADR-SR-017 — Notifikasi diperluas, bukan tabel baru

- **Konteks:** dua sistem notifikasi akan menduplikasi delivery & preferensi.
- **Keputusan:** perluas `notifications`, `notification_preferences`, `device_tokens`.
- **Status:** Accepted.

### ADR-SR-018 — Middleware `social-member` tidak mengganti user resolver

- **Konteks:** `EnsureActiveMember` mengganti resolver menjadi `Member`, tidak cocok untuk sosial.
- **Keputusan:** middleware baru hanya memeriksa, tidak mengubah `$request->user()`.
- **Status:** Accepted.

### ADR-SR-019 — Rate limit per user **dan** per IP

- **Konteks:** bypass dengan banyak akun/IP.
- **Keputusan:** dua dimensi; respons 429 + `Retry-After`.
- **Status:** Accepted.

### ADR-SR-020 — Perubahan visibility tidak memerlukan republish oleh follower

- **Konteks:** kejelasan produk.
- **Keputusan:** akses selalu dievaluasi ulang; follow tersimpan tetapi bisa tidak dapat diakses.
- **Status:** Accepted.

### ADR-SR-021 — Konsolidasi WIP rating/komentar: path mengikuti WIP, skema mengikuti blueprint

- **Konteks:** ditemukan WIP di worktree (`BookRatingCommentController`, Android `ApiService`) dengan path `/api/mobile/ratings/{book}` dan `/api/mobile/comments/{comment}`, sementara blueprint menetapkan path lain dan skema yang lebih lengkap.
- **Keputusan:**
  1. Path kanonik mengikuti WIP: `GET /api/mobile/catalog/books/{book}/ratings`, `PUT/DELETE /api/mobile/ratings/{book}`, `GET/POST /api/mobile/catalog/books/{book}/comments`, `PATCH/DELETE /api/mobile/comments/{comment}`.
  2. Skema final mengikuti blueprint (`user_id`, `DECIMAL(2,1)`, `parent_id`, `is_spoiler`, `status`, soft delete, `comment_likes`).
  3. Kode WIP di-*evolve*, bukan diduplikasi; tidak ada dua controller/tabel.
  4. Aturan "wajib pernah meminjam" pada WIP dihapus (BR-32).
- **Konsekuensi:** Phase 3 wajib memuat migration reconcile; Android WIP disesuaikan tipe `Double`.
- **Status:** Accepted.

### ADR-SR-022 — Skema WIP di DB dev direkonsiliasi, bukan dibiarkan

- **Konteks:** `book_ratings` (dengan kolom report) dan `book_comments` (dengan `book_rating_id`) ada di DB dev, 0 baris, tanpa baris di tabel `migrations` dan tanpa file migration di repo.
- **Keputusan:**
  1. Baseline migration final ditambahkan ke repo (untuk instalasi baru).
  2. Migration reconcile berjalan hanya bila kedua tabel kosong; bila berisi data, jalur alter + backfill.
  3. Dilarang membuat perubahan skema manual tanpa migration.
- **Status:** Accepted.

---

## 5. Hal yang Sudah Diputuskan pada Phase 0 (Unresolved → Resolved)

> **Status per Phase 0 (29 Nov 2026):** UD-01, UD-02, UD-04, UD-05, UD-07, UD-08 → **Accepted (provisional)**; UD-03 dan UD-06 → **Deferred**. Tabel di bawah dipertahankan sebagai catatan opsi, bukan keputusan terbuka. Detail & konsekuensi: `19` §4.

| ID | Pertanyaan | Keputusan | Catatan |
|---|---|---|---|
| UD-01 | Favorites sebagai status tersendiri? | **Flag `is_favorite`** (ADR-SR-006) | Tab Favorit = filter; `book_favorites` dimigrasi menjadi flag |
| UD-02 | Komentar pada reading list? | **Hanya flag `allow_comments`** di Phase 2 | Ditinjau setelah Phase 5; tanpa tabel baru sekarang |
| UD-03 | Reservasi username lama? | **Deferred** | Phase 1 hanya cooldown 30 hari + audit; tanpa `username_history` |
| UD-04 | List unlisted muncul di "diikuti"? | **Ya** | Follower tetap memiliki akses sampai visibilitas berubah |
| UD-05 | Midtrans vs Xendit? | **Xendit** (sesuai kode) | Di luar lingkup sosial |
| UD-06 | Halaman web publik profil/list? | **Deferred ke Phase 6** | Share memakai `pinjamin://` + slug pada Phase 1–2 |
| UD-07 | Preferensi sembunyikan spoiler global? | **Tidak ada** | Spoiler per komentar |
| UD-08 | Batas buku per list | **200** | Validasi batch + pesan error |

Keputusan tambahan Phase 0: D-11..D-15 (jalur endpoint, skema final, reconcile, konsolidasi WIP, rating legacy) — lihat `19` §4.

---

## 6. Konflik yang Diselesaikan (ringkasan)

| ID | Konflik | Resolusi |
|---|---|---|
| C-01 | Account vs membership | ADR-001 + middleware terpisah |
| C-03 | Rating lama vs baru | ADR-008 + `16` §5 |
| C-05 | Notifikasi member-only | ADR-005/017 + `16` §6 |
| C-06 | Favorit ganda | ADR-006 + dual-write |
| C-07 | Rating summary legacy | ADR-007 + fallback accessor |
| C-09 | Tanpa username | `user_profiles.username` + backfill |
| C-12 | RBAC ganda | Sosial = membership; moderasi = RBAC |

---

## 7. Catatan Audit Keputusan

Setiap ADR baru setelah implementasi dimulai wajib:
1. ditambahkan ke tabel §4 dengan nomor lanjut (ADR-SR-021, …);
2. menyebut dokumen yang terdampak;
3. disetujui minimal satu engineer backend + satu product owner;
4. dicatat tanggal & alasan.

### ADR-SR-023 — Pencarian pengguna ditambahkan di Phase 1

- **Konteks:** Gate G-1 menemukan tidak ada jalan menemukan pengguna lain di Android; follow/blokir/mute hanya bisa lewat daftar pengikut yang masih kosong.
- **Keputusan:**
  1. Endpoint `GET /api/mobile/social/search/users` (U-01), wajib login, rate limit `social-read`.
  2. Menghormati `hide_from_search`, status akun, blokir dua arah, dan mengecualikan diri sendiri.
  3. Profil privat tetap muncul sebagai hasil; kontennya tetap terkunci (404) sampai diikuti.
  4. Android: `SocialSearchScreen` dengan debounce 350 ms, dapat diakses dari ikon cari di layar Profil Sosial.
- **Konsekuensi:** pencarian hanya berbasis username/nama tampilan (bukan bio/judul buku); pencarian lanjutan dan saran (suggestion) masuk Phase 6.
