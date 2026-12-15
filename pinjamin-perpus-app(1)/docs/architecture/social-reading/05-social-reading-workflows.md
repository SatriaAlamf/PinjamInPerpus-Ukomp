# 05 — SOCIAL READING WORKFLOWS

Status: **DESIGN ONLY.** Setiap alur menjelaskan: pemicu → UI → API → DB → notifikasi → kegagalan. Nomor endpoint merujuk `09-api-contract.md`.

---

## 1. Pembuatan & Pengeditan Profil

**Pemicu:** pengguna membuka tab Profil pertama kali setelah verifikasi email.

| Langkah | Detail |
|---|---|
| 1 | Android `GET /api/mobile/social/profile/me` |
| 2 | Server: `user_profiles` belum ada → buat baris: `username` = slug(`users.name`) unik (BR-10), `display_name = users.name`, `bio = null`, `avatar_path = users.photo` |
| 3 | Server: buat `user_privacy_settings` default: `profile_visibility=public`, `collection_visibility=followers`, `ratings_visibility=followers`, `followers_list_visibility=public`, `following_list_visibility=public`, `lists_default_visibility=public` |
| 4 | Response memuat profil + `capabilities` (guest/member) |
| 5 | Android menampilkan form edit bila `is_self=true` |

**Edit profil:** `PUT /api/mobile/social/profile` (display_name, bio, avatar) → validasi → simpan → invalidasi cache profil.
**Ganti username:** `PUT /api/mobile/social/profile/username` → cek format/terlarang/unik/cooldown (BR-07..BR-11) → simpan + audit (`profile.username.changed`).
**Upload avatar:** multipart/base64 → `AvatarStorageService` (MIME jpeg/png/webp, maks 2 MB, dimensi 128–2048, strip EXIF, simpan di disk `local` folder `avatars`, nama acak) → simpan **path relatif**, bukan URL eksternal.

**Kegagalan:** username bentrok (409), cooldown (429 `username_cooldown`), file tidak valid (422 `avatar_invalid`).

---

## 2. Follow Profil Publik

```
UI: tombol Follow
API: POST /api/mobile/social/profiles/{username}/follow
Server:
  1. auth + account active
  2. target != self (BR-15)
  3. tidak ada block di kedua arah (BR-16)
  4. target.profile.profile_visibility == public
  5. create user_follows (unique) ; bila sudah ada → 200 idempoten
  6. increment counter cache (followers_count/following_count) dalam transaksi
  7. listener AfterCommit → notifikasi COMMUNITY_FOLLOW ke target (skip bila self/mute/block)
Response: { following: true, requested: false, followers_count }
Android: tombol berubah "Following", counter naik optimistis → rekonsiliasi response
```

**Kegagalan:** target diblokir (404), target suspended (404), rate limit (429 `social-follow`).

---

## 3. Follow Profil Privat (Request → Accept/Reject)

```
UI: tombol "Minta untuk Mengikuti"
API: POST .../follow
Server: profile_visibility == private
  → buat follow_requests(status=pending, unique pasangan) ; TIDAK membuat user_follows
  → notifikasi FOLLOW_REQUEST ke pemilik
Response: { following: false, requested: true }
UI: tombol "Diminta" (disabled, ada aksi Batalkan)
```

**Pemilik** membuka `GET /api/mobile/social/follow-requests`:

| Aksi | API | Efek |
|---|---|---|
| Accept | `POST /follow-requests/{id}/accept` | `follow_requests.status=accepted` + insert `user_follows` + counter + notifikasi `FOLLOW_ACCEPTED` ke peminta |
| Reject | `POST /follow-requests/{id}/reject` | status `rejected`; **tidak** ada notifikasi ke peminta (kebijakan privasi); peminta melihat status "diminta" tetap atau hilang dari daftar setelah refresh |
| Cancel (peminta) | `DELETE /follow-requests/{id}` | status `cancelled` |

**Konsistensi:** hanya pemilik request (`following_id`) yang boleh accept/reject; hanya peminta yang boleh cancel. Bila salah satu pihak memblokir di tengah proses, request otomatis `cancelled`.

---

## 4. Unfollow & Remove Follower

| Aksi | API | Efek |
|---|---|---|
| Unfollow | `DELETE .../profiles/{username}/follow` | hapus `user_follows`, counter −1; tidak ada notifikasi (kecuali diputus karena block) |
| Remove follower | `DELETE .../profiles/me/followers/{user}` | hapus baris; tidak ada notifikasi ke yang dihapus; bila profil private, orang itu harus request ulang (BR-18) |

**Edge:** remove follower **tidak** memblokir; pengguna masih bisa melihat profil publik dan follow lagi (kecuali private → request).

---

## 5. Block

```
UI: menu ⋯ → Blokir (konfirmasi)
API: POST /api/mobile/social/blocks { user_id | username }
Server (transaksi):
  1. insert user_blocks(blocker_id, blocked_id) unique
  2. hapus user_follows dua arah
  3. batalkan follow_requests dua arah (status=cancelled)
  4. hapus mute dua arah (opsional, mute tidak relevan lagi)
  5. invalidasi cache profil kedua pihak
  6. audit log
Response: { blocked: true }
```

**Efek seketika (BR-16):**
- Profil pihak lain → 404 untuk kedua arah.
- Konten (list/komentar) pihak lain → tidak tampil di listing & detail.
- Notifikasi lama yang menunjuk objek pihak lain → saat dibuka, backend mengembalikan 404 aman (BR-48).
- Endpoint lain (search, followers list, mention) wajib menerapkan filter block — diuji pada `15` T-SEC-04.

**Unblock:** `DELETE /api/mobile/social/blocks/{user}` → hubungan follow **tidak** pulih otomatis.

---

## 6. Mute

```
API: POST /api/mobile/social/mutes { username }
Efek: baris user_mutes(owner_id=muter, muted_id)
  - Feed/aktivitas dari yang di-mute disembunyikan (filter di listing)
  - Notifikasi dari yang di-mute: tetap dibuat? → TIDAK untuk push; in-app tetap ada
    tetapi ditandai muted_by_viewer (keputusan ADR-SR-010)
  - Follow tidak berubah; target tidak diberi tahu
Unmute: DELETE /api/mobile/social/mutes/{user}
```

Mute tidak memengaruhi akses konten (masih bisa buka profil langsung), berbeda dari block.

---

## 7. Reading Collection

### 7.1 Tambah/Ubah Status

```
UI: di detail buku → "Tambah ke Koleksi" → pilih status
API: PUT /api/mobile/social/collection/{book}
Body: { status: "currently_reading" }
Server:
  1. gate Active Member
  2. upsert user_book_entries(user_id, book_id)
  3. transisi status:
     - want_to_read → currently_reading : started_at = now
     - currently_reading → read          : finished_at = now
     - read → currently_reading         : finished_at = null (re-read), started_at dipertahankan
     - want_to_read → read              : started_at = started_at ?? now, finished_at = now
     - apa pun → did_not_finish          : finished_at = null
  4. update stats counters (books_read_count) bila masuk/keluar 'read'
Response: entri lengkap + ringkasan koleksi
```

### 7.2 Hapus & Pindah Status

| Aksi | API | Catatan |
|---|---|---|
| Hapus dari koleksi | `DELETE /api/mobile/social/collection/{book}` | Counter read diturunkan bila status sebelumnya `read` |
| Ubah status | `PUT` (sama) | Idempoten |
| Favorit | `PUT` body `{ is_favorite: true }` atau `POST .../favorite` | Tidak mengubah status |

### 7.3 Tampilan

`GET /api/mobile/social/collection?status=read&page=1` → grid/list dengan pagination; filter status; total per status. Visibilitas mengikuti `user_privacy_settings.collection_visibility` saat dilihat orang lain.

**Edge:** buku dihapus dari katalog → entri dianonimkan (`book_deleted_at`) dan tidak tampil, tetapi tetap dihitung pada statistik historis? **Tidak** — statistik membaca hanya menghitung buku yang masih ada (ADR-SR-011).

---

## 8. Reading List — Pembuatan & Pengelolaan

### 8.1 Buat List

```
UI: FAB/aksi "Buat Daftar" (hanya Member)
API: POST /api/mobile/social/lists
Body: { title, description?, visibility, cover?(file), allow_comments, allow_copy, allow_save }
Server: validasi → insert reading_lists (slug otomatis dari title + id) → response list kosong
UI: lanjut ke pemilih buku (bisa juga simpan dulu)
```

### 8.2 Tambah Buku

```
UI: pencarian katalog (endpoint katalog existing) → multi-select → "Tambahkan"
API: POST /api/mobile/social/lists/{list}/books { book_ids: [..] }
Server:
  - hanya pemilik
  - abaikan duplikat (unique list+book), laporkan `skipped`
  - position = max(position)+1 berurutan sesuai urutan kiriman
  - update items_count
Response: { added, skipped, items }
```

### 8.3 Reorder

```
API: PUT /api/mobile/social/lists/{list}/books/order { items: [{book_id, position}] }
Server: validasi himpunan sama dengan isi list; update dalam transaksi; reindex 0..n-1
UI: drag handle; on drop → kirim seluruh urutan (bukan delta)
```

### 8.4 Edit & Hapus

| Aksi | API | Efek |
|---|---|---|
| Edit meta | `PUT /lists/{list}` | title/description/visibility/flags; invalidasi cache |
| Ganti cover | `POST /lists/{list}/cover` | upload baru; hapus file lama; bila cover dihapus → generate otomatis |
| Hapus buku | `DELETE /lists/{list}/books/{book}` | reindex posisi |
| Hapus list | `DELETE /lists/{list}` | **soft delete**; `reading_list_follows` dihapus; notifikasi follow dibatalkan |

Cover otomatis: ambil 4 cover buku pertama, susun grid 2×2 (client-side render, server hanya menyimpan flag `cover_mode=auto`). Tidak ada file yang dibuat server.

---

## 9. Follow List, Copy, dan Perubahan Visibilitas

### 9.1 Follow List

```
API: POST /api/mobile/social/lists/{list}/follow
Aturan: visibility ≠ private; bila `followers` → user harus follower pemilik list
        (bukan follower profil list, tetapi follower profil pemilik; lihat ADR-SR-009)
        guest diizinkan bila public/unlisted dan allow_save=true
Efek: insert reading_list_follows unique; counter +1; notifikasi LIST_FOLLOW ke pemilik
```

### 9.2 Copy List

```
API: POST /api/mobile/social/lists/{list}/copy
Aturan: Member; allow_copy=true; visibility mengizinkan
Efek: transaksi membuat reading_lists baru milik penyalin (judul = asli + " (salinan)"),
        item disalin dengan urutan sama, visibility=private, cover_mode=auto,
        reading_lists.source_list_id = asli (untuk atribusi)
Response: list baru
```

### 9.3 Perubahan Visibility (kasus penting)

```
List followers → private
Efek: 1) update baris; 2) hapus cache list; 3) semua akses berikutnya 403;
      4) follower list TETAP tersimpan (tidak dihapus), hanya tidak bisa membaca;
      5) notifikasi lama yang menunjuk list → 404 saat dibuka.
```

Ini memenuhi BR-22/BR-29: pernah follow ≠ hak akses permanen.

---

## 10. Rating

```
UI: RatingSummary di luar tab; bintang setengah; ketuk = set, ketuk bintang sama = hapus (konfirmasi)
API: PUT    /api/mobile/ratings/{book}  { rating: 3.5 }
     DELETE /api/mobile/ratings/{book}
Server:
  1. gate Active Member
  2. validasi kelipatan 0.5 & rentang
  3. upsert book_ratings (unique book+user)
  4. dalam transaksi: recompute books.rating_avg & rating_count
  5. invalidasi cache rating summary buku
  6. TIDAK mengirim notifikasi ke pemilik buku/staf (kecuali event agregat harian, di luar scope)
Response: { my_rating, average_rating, ratings_count, distribution }
```

**Edit/Delete:** menggunakan endpoint yang sama. Badge pada komentar ikut berubah otomatis (join, bukan salinan).

---

## 11. Komentar, Balasan, Like

### 11.1 Tulis Komentar

```
UI: composer di tab Komentar; toggle Spoiler
API: POST /api/mobile/catalog/books/{book}/comments { body, is_spoiler }
Server: gate Member + cek restriksi (BR-42) → sanitasi (strip HTML) →
        insert book_comments(status=visible) → update reply/comment counters →
        notifikasi ke pemilik komentar induk (bila balasan)
Response 201: komentar + author (username, display_name, avatar, badge_rating)
```

### 11.2 Balas

```
API: POST .../comments/{comment}/replies { body, is_spoiler }
Aturan: comment induk harus parent_id NULL (BR-38); bila bukan → 422 reply_depth_exceeded
Notifikasi: COMMENT_REPLY ke penulis komentar induk (bukan ke semua partisipan)
```

### 11.3 Like

```
API: POST   /api/mobile/comments/{comment}/like
     DELETE /api/mobile/comments/{comment}/like
Server: insert/delete comment_likes unique; counter transaksional;
        notifikasi COMMENT_LIKE hanya pada like pertama oleh user tersebut,
        dan tidak dikirim bila like lalu unlike cepat (< 60 detik) — debounce di listener.
```

### 11.4 Edit & Hapus

- Edit: `PATCH /api/mobile/comments/{comment}` — hanya penulis; set `edited_at`; komentar moderasi yang `hidden` tidak dapat diedit.
- Hapus: `DELETE /api/mobile/comments/{comment}` — penulis → soft delete (`deleted_at`), tampil sebagai "[dihapus]" bila punya balasan, hilang bila tidak. Moderator → `status='removed'` + snapshot.

### 11.5 Tampilan

`GET .../comments?sort=recent|top&page=` mengembalikan komentar induk + maksimum 3 balasan terbaru + `replies_count` (sisanya via `GET /comments/{comment}/replies`). `my_rating` disertakan pada header, bukan per komentar.

---

## 12. Laporan Konten

```
UI: menu ⋯ → Laporkan → pilih alasan (spam, pelecehan, spoiler, kebencian, lain-lain) + catatan
API: POST /api/mobile/social/reports
Body: { reportable_type: "comment|reading_list|user", reportable_id, reason_code, reason_text? }
Server:
  1. gate Member
  2. target ada & bukan milik sendiri
  3. unique(reporter, type, id) → bila sudah ada, 200 idempoten (tidak menambah antrean)
  4. insert content_reports(status=pending, priority dari mapping reason)
  5. moderation_cases: buat/attach (satu kasus per objek aktif)
  6. TIDAK memberi tahu terlapor
Response: { report_id, status: "pending" }
```

Ambang: bila ≥ 5 laporan berbeda pada objek yang sama dalam 24 jam → `priority=high` (hanya prioritas, bukan auto-hide; BR-50).

---

## 13. Moderasi & Banding

```
Moderator membuka /community/queue
  → pilih laporan → detail (konten, konteks, riwayat objek, bukan identitas pelapor)
  → pilih aksi:
      no_violation      → case resolved (dismissed), laporan ditutup
      warning           → user_restrictions(warning) 7 hari + notifikasi
      hide_content      → komentar.status=hidden / list.status=hidden
      delete_content    → soft delete + snapshot
      restrict_feature  → user_restrictions(comment, 7/30 hari)
      suspend_account   → users.status=suspended + durasi
      reverse_action    → aksi baru merujuk aksi lama
  → wajib alasan (reason_code + text)
  → commit: moderation_actions (append-only) + transaction_audit_logs + notifikasi MODERATION_ACTION
```

**Banding:** pengguna `POST /api/mobile/social/appeals { moderation_action_id, message }` (maks 1 aktif). Moderator dengan `community.appeals.review` memutuskan accept/reject → `moderation_appeals.status`, notifikasi `APPEAL_DECISION`, dan bila accept: buat aksi `reverse_action`.

---

## 14. Notifikasi & Deep Link

```
Event terjadi → transaksi bisnis commit →
listener (ShouldQueue) → NotificationOrchestratorService.dispatchForUser()
  → cek preferensi kategori × channel
  → insert notifications(user_id, category, deep_link, idempotency_key)
  → push FCM (device_tokens user) → log delivery
Android menerima push → deep link → screen tujuan:
  follow          → PublicProfileScreen(username)
  follow_accepted → FollowersScreen
  comment_reply   → BookDetailScreen(book_id, tab=komentar, highlight=comment_id)
  comment_like    → BookDetailScreen(book_id, tab=komentar, highlight=comment_id)
  list_follow     → ReadingListDetailScreen(list_id)
  moderation      → ModerationNoticeScreen
  library/*       → layar perpustakaan existing (pinjam/denda)
```

Setiap pembukaan deep link memanggil endpoint objek; bila akses dicabut → tampil state "Konten tidak tersedia" (bukan crash, bukan bocor).

---

## 15. Edge Cases Wajib Ditangani

| # | Kasus | Perilaku |
|---|---|---|
| E-01 | Follow saat target men-blokir di detik yang sama | Transaksi block menang; follow gagal 404; tidak ada baris parsial |
| E-02 | Accept request yang sudah dibatalkan | 409 `request_not_pending` |
| E-03 | Dua like bersamaan oleh user sama | `unique` menolak; service mengembalikan 200 idempoten |
| E-04 | Rating diubah saat cache dihitung | Recompute dalam transaksi yang sama (`SELECT ... FOR UPDATE` pada baris buku) |
| E-05 | List dihapus saat sedang di-copy | Copy gagal 404, tidak ada list parsial |
| E-06 | Komentar induk dihapus, balasan ada | Balasan tetap tampil dengan placeholder induk "[dihapus]" |
| E-07 | Anggota kehilangan membership saat punya list | List tetap ada & dapat dibaca; penulisan baru ditolak 403 |
| E-08 | Username diganti, deep link lama | 404 aman; tidak dialihkan ke akun lain |
| E-09 | Moderator menghapus komentar, penulis banding | Snapshot tersedia pada `moderation_actions.target_snapshot` |
| E-10 | Objek dilaporkan 100× oleh akun baru | Prioritas naik; auto-hide tidak terjadi; pembatasan pelapor spam dicatat |
| E-11 | Guest mengikuti list lalu menjadi member | Follow list tetap; sekarang boleh copy bila diizinkan |
| E-12 | Buku dihapus dari katalog | Entri koleksi disembunyikan; list item ditandai `book_unavailable`; rating/komentar tetap tersimpan untuk audit |
| E-13 | Notifikasi dibuat saat preferensi berubah | Preferensi dibaca saat dispatch; perubahan berikutnya berlaku untuk event baru |
| E-14 | FCM token ganda perangkat | `device_tokens.token` unique; token lama dinonaktifkan saat logout |
| E-15 | Sanksi kedaluwarsa saat request berjalan | Cek restriksi dilakukan di awal request; konsisten dalam satu transaksi |
| E-16 | Pengguna diblokir lalu unblock | Tidak ada pemulihan follow otomatis; tidak ada notifikasi |
