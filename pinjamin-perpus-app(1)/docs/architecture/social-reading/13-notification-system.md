# 13 — NOTIFICATION SYSTEM

Status: **DESIGN ONLY.** Memperluas sistem yang sudah ada (`notifications`, `notification_logs`, `notification_preferences`, `device_tokens`, `NotificationOrchestratorService`, `FcmService`, `DispatchNotificationJob`).

---

## 1. Kondisi Awal & Masalah

| Aspek | Kondisi as-is | Masalah untuk sosial |
|---|---|---|
| Pemilik notifikasi | `notifications.member_id` NOT NULL | Guest tidak punya `members` → tidak bisa menerima notifikasi |
| Kategori | Tidak ada (hanya `type` enum template) | UI tidak bisa menampilkan tab All/Community/Library/System |
| Preferensi | 3 channel global per member | Tidak bisa mematikan kategori komunitas saja |
| Device token | `device_tokens.member_id` | Guest tidak punya perangkat terdaftar |
| Deep link | `data` JSON tidak terstruktur | Android tidak punya kontrak navigasi |
| Idempotensi | `idempotency_key` unik | Baik — dipertahankan |
| Grouping | Tidak ada | Follow/like beruntun membanjiri |

---

## 2. Model Data Target

### 2.1 `notifications` (diperluas)

| Kolom | Tipe | Keterangan |
|---|---|---|
| `user_id` | FK users NULL | **Kanonik baru**; diisi untuk semua notifikasi baru |
| `member_id` | FK members NULL (dari NOT NULL) | Legacy; diisi selama transisi agar klien lama tetap bekerja |
| `category` | varchar(20) | `community`, `library`, `system` |
| `type` | enum existing | Template tampilan (diperluas dengan `community`, `moderation`) |
| `event_type` | varchar(80) | Diskriminator sebenarnya (existing) |
| `group_key` | varchar(64) NULL | Pengelompokan, mis. `follow:42` |
| `deep_link` | varchar(255) NULL | URI internal |
| `channel`, `delivery_status`, `sent_at`, `failed_at`, `error_message`, `idempotency_key`, `data`, `is_read`, `read_at` | existing | dipertahankan |

Index: `(user_id, category, is_read, created_at)`, `(user_id, group_key)`.

### 2.2 `notification_category_preferences` (baru)

| Kolom | Tipe |
|---|---|
| `id` | bigint |
| `user_id` | FK users, unique bersama `category` |
| `category` | varchar(20) |
| `in_app` | boolean default true |
| `push` | boolean default true |
| `email` | boolean default false |
| `timestamps` | |

Unique `(user_id, category)`. Dibuat lazy saat pertama dibutuhkan.

### 2.3 Preferensi channel global

`notification_preferences` tetap menyimpan `in_app/push/email` + quiet hours + timezone, ditambah `user_id` (unique, backfill dari `members.user_id`). Resolusi final:

```
channel_aktif = global_channel AND category_channel
```

`in_app` untuk kategori `system` selalu true (tidak dapat dimatikan) agar informasi keamanan akun tidak hilang.

---

## 3. Kategori & Event

### 3.1 `community`

| Event | Pemicu | Penerima | `group_key` | Deep link |
|---|---|---|---|---|
| `COMMUNITY_FOLLOW` | follow baru | target (bukan diri sendiri, bukan mute) | `follow:{target}` | `pinjamin://profiles/{actor}` |
| `COMMUNITY_FOLLOW_REQUEST` | request follow | target | `follow_request:{target}` | `pinjamin://profiles/me/followers` |
| `COMMUNITY_FOLLOW_ACCEPTED` | accept | peminta | — | `pinjamin://profiles/{owner}` |
| `COMMENT_REPLY` | balasan komentar | penulis komentar induk | `comment:{comment_id}` | `pinjamin://books/{book}/comments/{id}` |
| `COMMENT_LIKE` | like pertama (debounce 60 s) | penulis komentar | `like:{comment_id}` | `pinjamin://books/{book}/comments/{id}` |
| `COMMENT_MENTION` | `@username` valid | yang disebut | — | `pinjamin://books/{book}/comments/{id}` |
| `LIST_FOLLOW` | follow reading list | pemilik list | `list_follow:{list_id}` | `pinjamin://lists/{slug}` |
| `LIST_UPDATED` | item/visibilitas berubah | follower list (maks 500, batch) | `list_update:{list_id}` | `pinjamin://lists/{slug}` |

### 3.2 `library` (existing, hanya ditambah kategori)

`BOOK_BORROWED`, `BOOK_DUE_REMINDER`, `BOOK_OVERDUE`, `BOOK_RETURNED`, `BOOK_AVAILABLE`, `BORROWING_APPROVED`, `BORROWING_REJECTED`, plus `MEMBERSHIP_APPROVED`, `MEMBERSHIP_REJECTED`, `FINE_CREATED`, `FINE_PAID`. Pemetaan kategori di `config/notifications.php` `category_map`.

### 3.3 `system`

`ACCOUNT_ACTIVITY` (login baru, password diubah), `MODERATION_ACTION`, `RESTRICTION_APPLIED`, `APPEAL_DECISION`, `ANNOUNCEMENT`.

---

## 4. Arsitektur Pengiriman

```
Service (transaksi DB)
  └─ DB::afterCommit():
       event(new CommentCreated(...))
              │
              ▼
       Listener (ShouldQueue, queue: notifications)
              │  resolve recipients (owner, mention, follower list)
              ▼
       NotificationOrchestratorService::dispatchForUser(userId, eventType, payload, channels, idempotencyKey)
              │
              ├─ cek users.status (suspended → in-app tetap? TIDAK untuk community)
              ├─ cek block/mute (community)
              ├─ cek rate limit (existing NotificationRateLimiterService)
              ├─ cek preferensi (global × kategori)
              ├─ insert notifications (idempotency_key unique)
              ├─ channel in_app: selesai
              ├─ channel push: FcmService → device_tokens(user_id, is_active)
              ├─ channel email: Mail (hanya library/system; community default off)
              └─ NotificationLog per channel
```

Aturan teknis:
1. **Tidak** ada pengiriman di dalam transaksi bisnis.
2. Kegagalan notifikasi **tidak** menggagalkan aksi bisnis (listener queued, exception ditelan + log).
3. `idempotency_key` wajib untuk semua event; contoh:
   - `follow:{actor}:{target}`
   - `comment_reply:{comment_id}:{actor}`
   - `comment_like:{comment_id}:{actor}` (tanpa timestamp agar like/unlike/like tidak dobel)
   - `list_follow:{list}:{actor}`
4. Retry: `DispatchNotificationJob` `$tries=3`, backoff `[30, 120, 300]` detik; setelah gagal final → `delivery_status=failed` + log.
5. Queue: koneksi `notifications` (existing), worker terpisah dari queue default agar pengiriman lambat tidak menahan job lain.

---

## 5. Grouping

- `group_key` sama dalam 24 jam terakhir → klien menampilkan satu baris: `"{actor} dan {n} lainnya …"`.
- Server tetap menyimpan baris individual (tidak menggabungkan data), hanya membantu tampilan.
- Notifikasi `COMMUNITY_FOLLOW` untuk target yang sama di-collapse maksimum 10 baris/jam (rate limit event).

---

## 6. Preferensi

### 6.1 Default

| Kategori | in_app | push | email |
|---|---|---|---|
| community | true | true | false |
| library | true | true | true |
| system | true | true | true |

### 6.2 Perilaku

- Matikan `community.push` → in-app tetap dibuat, push tidak dikirim.
- Matikan `community.in_app` → baris tetap dibuat? **Tidak**: bila in_app & push & email semuanya off, tidak ada baris (hemat). Untuk `system`, in_app dipaksa true.
- Quiet hours: menunda push (bukan in-app); push dikirim setelah quiet hours berakhir, digabung bila >3 event.
- Perubahan preferensi berlaku untuk event **berikutnya**, tidak retroaktif.

### 6.3 Endpoint

`GET/PUT /api/member/notification-preferences` (N-05) — lihat `09` §12. Backward compatible: field `channels` dipertahankan.

---

## 7. Device Token

| Aksi | Endpoint | Catatan |
|---|---|---|
| Registrasi | `POST /api/member/device-tokens` (existing) + `POST /api/member/fcm-token` | Diperluas: menulis `user_id` selain `member_id` |
| Hapus | `DELETE /api/member/device-tokens` | Menonaktifkan (`is_active=false`), bukan hapus |
| Logout | `POST /api/member/logout` | Nonaktifkan token perangkat saat ini |
| Ganti perangkat | token baru → baris baru; token lama dinonaktifkan setelah 30 hari tidak dipakai | pembersihan terjadwal |

Guest: token disimpan dengan `user_id` dan `member_id = null`, memungkinkan push follow request / balasan komentar sebelum menjadi member.

---

## 8. Deep Link

Kontrak di `09` §15. Aturan backend:
- `deep_link` dibangun server, bukan klien.
- Klien **wajib** melakukan fetch ulang saat membuka (BR-48); `deep_link` bukan otorisasi.
- Bila objek tidak dapat diakses → Android menampilkan "Konten tidak tersedia" dan tidak membocorkan keberadaan.

---

## 9. Anti-Spam & Abuse

| Kontrol | Nilai |
|---|---|
| Rate limit follow | 30/jam per aktor; notifikasi follow di-collapse |
| Rate limit like | 1 notifikasi per (komentar, aktor) per 24 jam |
| Debounce like | like lalu unlike dalam 60 detik → tidak kirim |
| Notifikasi ke diri sendiri | diblokir di service |
| Blocked | tidak mengirim ke/dari pihak diblokir |
| Muted | push ditekan, in-app tetap (ditandai) |
| Mass list update | maksimal 500 penerima per event; sisanya batch bertahap |
| Email community | default off |

---

## 10. Kegagalan & Observabilitas

| Skenario | Perilaku |
|---|---|
| FCM token invalid (`UNREGISTERED`) | Nonaktifkan token, log, tidak retry token itu |
| FCM 5xx | Retry 3× backoff |
| Email bounce | Log; tidak retry otomatis (hindari spam) |
| Queue worker mati | Job tetap di queue (database) dan diproses setelah worker hidup |
| Duplikat job | `idempotency_key` mencegah baris ganda |
| Preferensi berubah saat job berjalan | Dibaca saat dispatch; hasil mengikuti nilai saat itu |

Metrik: jumlah notifikasi per kategori/hari, rasio gagal per channel, latensi kirim (p95), jumlah idempotency hit.

---

## 11. Perubahan Kode (Rencana)

| File | Perubahan |
|---|---|
| `NotificationOrchestratorService` | tambah `dispatchForUser`, `resolveRecipients`, kategori |
| `NotificationContentBuilder` | template untuk 8 event komunitas |
| `NotificationPreferenceRepository` | `getOrCreateForUser`, `resolveChannelsForUser` |
| `DeviceTokenRepository` | dukungan `user_id` |
| `FcmService` | kirim ke semua token user (`sendToUser`) + penanganan token invalid |
| `config/notifications.php` | `category_map`, `rate_limit` event baru, `defaults.categories` |
| `App\Enums\NotificationEventType` | 8 konstanta baru |
| `DispatchNotificationJob` | retry & backoff |
| `NotificationController` | filter `category`, hitungan per kategori, `read-all?category` |
| `NotificationPreferenceController` | payload kategori |

---

## 12. Migrasi (ringkas; detail `16` §6)

1. Tambah `user_id`, `category`, `group_key`, `deep_link` (nullable) — tanpa mengubah kode lama.
2. Backfill `user_id` dari `members.user_id`; `category` = `library` untuk type existing yang terkait sirkulasi, `system` untuk sisanya.
3. Deploy kode yang menulis **keduanya** (`user_id` + `member_id` bila ada).
4. Backfill preferensi & device token `user_id`.
5. Setelah 2 rilis stabil: `member_id` nullable → kode berhenti menulis `member_id`.
6. Setelah 1 rilis lagi: pertimbangkan drop kolom (belum dijadwalkan).

---

## 13. Test Wajib

| Kode | Skenario |
|---|---|
| T-NOT-01 | Follow → notifikasi in-app + push hanya ke target |
| T-NOT-02 | Self-like tidak menghasilkan notifikasi |
| T-NOT-03 | Like→unlike <60 s tidak mengirim |
| T-NOT-04 | `idempotency_key` sama diproses 2× → 1 baris |
| T-NOT-05 | Preferensi community push off → tidak ada push, in-app ada |
| T-NOT-06 | User diblokir → tidak ada notifikasi |
| T-NOT-07 | Guest menerima follow request (user_id, member_id null) |
| T-NOT-08 | FCM token invalid → dinonaktifkan, tidak crash |
| T-NOT-09 | Queue worker gagal 3× → `delivery_status=failed` + log |
| T-NOT-10 | Quiet hours menunda push |
| T-NOT-11 | `read-all?category=community` hanya menandai kategori itu |
| T-NOT-12 | Deep link objek yang dihapus → 404 aman |
