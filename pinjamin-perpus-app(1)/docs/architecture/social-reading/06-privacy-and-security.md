# 06 — PRIVACY & SECURITY

Status: **DESIGN ONLY.** Keamanan dirancang sebagai kontrol server-side; klien tidak dipercaya.

---

## 1. Klasifikasi Data

| Kelas | Contoh | Penyimpanan | Ditampilkan ke |
|---|---|---|---|
| **Sangat sensitif** | `nik`, `identity_card`, alamat, no. HP, denda, transaksi pembayaran | `members`, `fine_*`, disk `local` | Staf ber-permission; pemilik |
| **Sensitif** | Email, status akun, membership, riwayat pinjam individual | `users`, `members`, `borrowings` | Pemilik; staf ber-permission |
| **Sosial** | username, display_name, bio, avatar, followers, list, rating, komentar | tabel sosial | Sesuai visibility |
| **Agregat** | `borrow_count`, `books_read_count`, `rating_avg` | cache kolom | Publik (BR-24) |
| **Internal** | laporan, kasus, aksi moderasi, identitas pelapor | tabel moderasi | Moderator/admin |

Aturan: **jangan pernah mengirim kelas "sangat sensitif"/"sensitif" melalui endpoint sosial**, bahkan bila klien tidak menampilkannya.

---

## 2. Model Visibility

### 2.1 Definisi Operasional

| Nilai | Semantik | Penegakan |
|---|---|---|
| `public` | Terbuka untuk siapa pun | Tidak ada syarat relasi |
| `followers` | Hanya follower **aktif** (accepted) | Cek `user_follows` |
| `unlisted` | Tidak terdaftar, dapat diakses via link langsung | Tidak muncul di listing/search/feed; `X-Robots-Tag: noindex`; tanpa token khusus |
| `private` | Hanya pemilik | Cek `owner`; staf hanya via permission khusus + audit |

Unlisted **bukan** mekanisme rahasia: keamanan bergantung pada kerahasiaan URL. Karena itu:
- ID tidak boleh mudah ditebak untuk list → gunakan `slug` acak pendek (`/l/{slug}` 10 karakter base62) selain `id`.
- Unlisted tidak diindeks, tidak dimasukkan ke sitemap, tidak muncul di pencarian.
- Bila list unlisted di-*follow*, list tersebut **boleh** muncul di daftar "List yang saya ikuti" milik follower tersebut (karena follower sudah memiliki akses), tetapi tetap tidak masuk penjelajahan publik.

### 2.2 Penegakan Berlapis

1. **Query scope** — `ReadingList::visibleTo($viewer)`, `BookComment::visibleTo($viewer)`; listing tidak pernah memuat objek terlarang.
2. **Policy** — `ReadingListPolicy@view`, `UserProfilePolicy@view`, `BookCommentPolicy@view`.
3. **Response shaping** — serializer hanya memuat field sesuai tingkat akses; `hidden` field pada model untuk kolom internal.
4. **Cache key** — cache per `(objek, viewer_tier)`; perubahan visibility/block menghapus cache (`privacy_epoch` per user; lihat `08` §9).

### 2.3 Perubahan Visibility

- Update baris → `privacy_epoch++` pada pemilik → semua cache dengan epoch lama dianggap invalid.
- Link lama langsung mengikuti kebijakan baru (BR-22): tidak ada token akses permanen.
- Notifikasi/deep link lama divalidasi ulang saat dibuka (BR-48).

---

## 3. Identitas & Kredensial

| Kontrol | Rancangan |
|---|---|
| Token | Sanctum Bearer; maks 5 token/user; token diberi nama device; logout per device |
| Penyimpanan Android | `EncryptedSharedPreferences` (sudah ada: `EncryptedAuthStorage`), fallback DataStore |
| Penyimpanan Web | `localStorage` (existing). Risiko XSS → mitigasi CSP + tidak menyimpan refresh token |
| OTP | 6 digit, hash di DB (`otp_codes`), throttle `auth-otp`, kedaluwarsa 15 menit |
| Password | bcrypt (Laravel), `must_change_password` untuk staf |
| Logout | Hapus token perangkat + nonaktifkan `device_tokens` token tersebut |
| Compromised token | Rotasi token; semua endpoint tetap memeriksa `users.status` |

---

## 4. Block, Mute, Remove Follower

### 4.1 Block (dua arah, keras)

Wajib menutup **semua** jalur berikut (bukan hanya profil):

| Jalur | Kontrol |
|---|---|
| Profil | 404 |
| Follow/follow request | 404 |
| Komentar pada buku yang sama | Disembunyikan dua arah (bukan hanya oleh pemilik buku) |
| Like | 404 |
| Reading list | 403/404 |
| Followers/following list | Baris pihak yang diblokir tidak ditampilkan |
| Pencarian pengguna | Dikecualikan |
| Mention (`@username`) | Tidak dapat menyebut pihak yang memblokir |
| Notifikasi lama | Deep link 404 aman |
| Endpoint "suggestion" | Dikecualikan |

Implementasi: satu query builder `SocialAccessService::isBlockedBetween($a,$b)` dengan cache pendek (60 detik) yang di-invalidate saat block/unblock; **tidak** boleh hanya mengandalkan filter di satu controller.

### 4.2 Mute (satu arah, lunak)

- Menyembunyikan aktivitas dari feed/daftar aktivitas, menandai notifikasi sebagai `muted_by_viewer`.
- Tidak mengubah akses langsung ke profil/konten.
- Tidak ada pemberitahuan ke target, tidak ada indikator publik.

### 4.3 Remove Follower

- Menghapus relasi; tidak memblokir; tidak memberi notifikasi.
- Pada profil private, akses konten `followers` dicabut seketika.

---

## 5. Threat Analysis

| ID | Ancaman | Vektor | Dampak | Kontrol | Uji |
|---|---|---|---|---|---|
| **T-01** | IDOR objek sosial | Mengganti `list_id`/`comment_id` pada URL | Baca/ubah data orang lain | Policy + scope + `visibleTo`; 404 untuk objek tak berhak | T-SEC-01 |
| **T-02** | Privilege escalation | Body `role`, `is_member`, `visibility` palsu | Akses fitur member | Status diambil dari DB, bukan body; mass-assignment guarded | T-SEC-02 |
| **T-03** | Bypass block | Endpoint alternatif (search, replies, mention, notifikasi) | Pelecehan berlanjut | Filter block terpusat di service + semua listing | T-SEC-03 |
| **T-04** | Kebocoran privasi pinjam | Endpoint sosial mengembalikan relasi `borrowings` | Kebocoran kebiasaan baca | Serializer allowlist; test kontrak memastikan tidak ada field pinjam | T-SEC-04 |
| **T-05** | Spam komentar | Composer otomatis | Banjir konten | Rate limit per user 5 komentar/5 menit, 20/menit per IP; duplicate-body detection 10 menit | T-SEC-05 |
| **T-06** | Follow abuse | Follow/unfollow berulang | Notifikasi spam | Rate limit 30 follow/jam, 5 unfollow/menit; notifikasi follow di-collapse | T-SEC-06 |
| **T-07** | Rating manipulation | Banyak akun memberi rating | Distorsi rating | Gate membership aktif + email terverifikasi; rating minimum bukan syarat (keputusan produk), deteksi pola (banyak rating dari IP sama) via log | T-SEC-07 |
| **T-08** | Report abuse | Laporan massal untuk menekan pengguna | Penyalahgunaan moderasi | Unique per pelapor+objek; bobot pelapor; prioritas bukan auto-hide; rate limit 10 laporan/jam | T-SEC-08 |
| **T-09** | Notifikasi abuse | Trigger event berulang | Spam push/email | Idempotency, rate limit per event, quiet hours, preferensi | T-SEC-09 |
| **T-10** | XSS komentar | HTML/JS di body | Pencurian token (web) | Simpan plain text; escape saat render; Vue auto-escape; CSP; tidak ada `v-html` untuk konten pengguna | T-SEC-10 |
| **T-11** | SQL injection | Query dinamis (`sort`, filter) | Kompromi DB | Allowlist kolom sort; parameter binding; tidak ada `whereRaw` dengan input | T-SEC-11 |
| **T-12** | CSRF | Request lintas situs | Aksi tak diinginkan | API Bearer (tanpa cookie session) → tidak rentan; web memakai header `Authorization`; jangan aktifkan cookie-based Sanctum untuk API | T-SEC-12 |
| **T-13** | Upload abuse | Avatar/cover berisi payload | Malware, XSS berbasis file | MIME sniff server-side, ukuran ≤ 2 MB, re-encode gambar, nama acak, `Content-Disposition`, tidak dieksekusi di web root | T-SEC-13 |
| **T-14** | Token compromise | Perangkat hilang | Pengambilalihan akun | Daftar sesi + revoke; deteksi `last_used_at`; logout semua perangkat | T-SEC-14 |
| **T-15** | Rate limit bypass | Rotasi IP/akun | Spam | Limit per user **dan** per IP; limit per device token; registrasi dibatasi OTP | T-SEC-15 |
| **T-16** | Enumerasi akun | Status 404 vs 403 berbeda | Menemukan keberadaan akun | Selalu 404 untuk objek tak berhak; respon waktu seragam | T-SEC-16 |
| **T-17** | Moderator overreach | Akses data member/denda | Pelanggaran wewenang | Permission terpisah; field sensitif tidak ada di response komunitas; audit setiap baca detail | T-SEC-17 |
| **T-18** | Audit tampering | Update/hapus riwayat | Kehilangan bukti | `moderation_actions` append-only (tanpa update/delete di aplikasi); salinan di `transaction_audit_logs` | T-SEC-18 |
| **T-19** | Data retention leak | Konten lama tetap publik setelah hapus akun | Privasi | Anonimisasi konten + hapus relasi; lihat §7 | T-SEC-19 |
| **T-20** | Export scraping | Crawl daftar publik | Penyalahgunaan data | Pagination maksimum 50, rate limit baca 120/menit/user, `noindex` untuk unlisted, tanpa endpoint bulk | T-SEC-20 |

---

## 6. Rate Limiting

Ditambahkan pada `AppServiceProvider` (pola existing `RateLimiter::for`).

| Limiter | Kunci | Batas | Endpoint |
|---|---|---|---|
| `social-follow` | user | 30/jam, 5/menit | follow/unfollow/request |
| `social-collection` | user | 60/jam | PUT/DELETE collection |
| `social-list-write` | user | 20/jam | create/update list |
| `social-comment` | user + IP | 5/5 menit, 20/jam (per user) | komentar/balasan/edit |
| `social-like` | user | 60/menit | like/unlike |
| `social-rating` | user | 30/jam | put/delete rating |
| `social-report` | user | 10/jam | report |
| `social-read` | user/IP | 120/menit | listing sosial |
| `social-appeal` | user | 3/hari | appeal |
| `community-action` | staff | 60/jam | aksi moderasi (mencegah salah klik massal) |

Respons 429 menyertakan `Retry-After` dan `code` (`rate_limited`).

---

## 7. Data Retention & Penghapusan Akun

| Objek | Kebijakan |
|---|---|
| Profil sosial | Anonimisasi saat akun dihapus: `username` → `deleted_<id>`, `display_name` → "Pengguna dihapus", `bio`/`avatar` dihapus |
| Komentar/rating | Dipertahankan untuk integritas thread, ditandai `author_deleted` dan dianonimkan |
| Reading list | Di-soft-delete dan disembunyikan |
| Follow/block/mute | Dihapus |
| Laporan & aksi moderasi | Dipertahankan (audit) dengan `reporter_id` dianonimkan |
| Notifikasi | Dihapus setelah 180 hari (job pembersihan) |
| Log pengiriman | 90 hari |
| Snapshot konten moderasi | 365 hari |

Akun staf dihapus → `staff_activity_logs` dan audit tetap, `user_id` → null (sudah `nullOnDelete` pada beberapa tabel).

---

## 8. Kontrol Khusus Web Staff

- Semua endpoint komunitas di bawah `staff-only` + `permission:community.*`.
- Tidak ada data member sensitif di response komunitas: hanya `user_id`, username, display_name, status akun, jumlah sanksi, tanggal bergabung.
- Detail konten menampilkan **konten + konteks**, bukan riwayat pinjam.
- Konfirmasi wajib untuk `delete_content`, `suspend_account`, `reverse_action` (ketik alasan).
- CSRF tidak relevan untuk Bearer, tetapi tetap: tidak menerima cookie session untuk `/api/community/*`.
- Semua aksi menulis ke `moderation_actions` + `transaction_audit_logs` dengan `actor_type='staff'`.

---

## 9. Logging & Deteksi

| Log | Isi | Retensi |
|---|---|---|
| `moderation_actions` | aksi, alasan, snapshot | permanen |
| `transaction_audit_logs` | aksi sensitif (username change, privacy change, suspend) | 365 hari |
| `notification_logs` | status per channel | 90 hari |
| Structured security log | rate-limit hits, block bypass attempts, 403/404 objek sosial | 30 hari |
| Metrics | komentar/jam, laporan/jam, rasio aksi/laporan, error 5xx | dashboard |

Deteksi anomali (fase 5): lonjakan laporan pada satu objek, akun baru dengan >20 follow/jam, rating burst dari IP yang sama.

---

## 10. Checklist Keamanan Sebelum Rilis

- [ ] Semua endpoint sosial punya test otorisasi (owner/non-owner/blocked/guest).
- [ ] Tidak ada field pinjaman/denda pada serializer sosial (kontrak test).
- [ ] Semua listing memakai scope `visibleTo` + filter block.
- [ ] Upload avatar/cover: MIME, ukuran, re-encode, nama acak.
- [ ] Rate limiter aktif dan teruji.
- [ ] Audit aksi moderasi lengkap (termasuk reverse).
- [ ] Tidak ada `v-html` untuk konten pengguna di web.
- [ ] CSP dan header keamanan web.
- [ ] Token revoke berfungsi (logout semua perangkat).
- [ ] Unlisted tidak terindeks dan tidak muncul di listing.
