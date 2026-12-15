# 16 — MIGRATION & BACKWARD COMPATIBILITY

Status: **DESIGN ONLY — tidak ada migration dijalankan.**

Prinsip: **expand → migrate → contract**. Tidak ada drop/rename destruktif pada fase ini. Setiap langkah dapat dihentikan tanpa kehilangan data.

---

## 1. Aturan Migrasi

| # | Aturan | Alasan |
|---|---|---|
| M-1 | Hanya penambahan kolom/tabel pada langkah pertama | Kode lama tetap berjalan |
| M-2 | Kolom `NOT NULL` baru selalu diberi `DEFAULT` atau nullable + backfill | Menghindari kegagalan insert lama |
| M-3 | Backfill idempoten (`insertOrIgnore`, `updateOrInsert`, cek `migrated_*_id`) | Aman dijalankan ulang |
| M-4 | Backfill per batch 500 dalam transaksi | Menghindari lock panjang |
| M-5 | Semua backfill punya `--dry-run` dan laporan hitung | Verifikasi sebelum menulis |
| M-6 | Tabel legacy tidak di-drop pada fase ini | Rollback murah |
| M-7 | Perubahan enum memakai migrasi terpisah + jadwal | Rebuild tabel |
| M-8 | Migrasi reversible, kecuali backfill (didokumentasikan) | Rollback cepat |
| M-9 | Deployment: migration → kode baru (dual-write) → verifikasi → aktifkan fitur | Zero-downtime |
| M-10 | Tidak ada perubahan pada tabel sirkulasi/denda | Melindungi transaksi |

---

## 2. Urutan Migrasi (per fase)

### Fase 1 — Fondasi

```
2026_MM_DD_100001_create_user_profiles_table
2026_MM_DD_100002_create_user_privacy_settings_table
2026_MM_DD_100003_create_user_follows_table
2026_MM_DD_100004_create_follow_requests_table
2026_MM_DD_100005_create_user_blocks_table
2026_MM_DD_100006_create_user_mutes_table
2026_MM_DD_100007_backfill_user_profiles          (data, reversible via delete only for new rows)
```

Backfill:
```php
User::query()->whereDoesntHave('socialProfile')->chunkById(500, function ($users) {
    foreach ($users as $user) {
        DB::table('user_profiles')->insertOrIgnore([
            'user_id' => $user->id,
            'username' => $usernameService->generateFrom($user->name ?: $user->email),
            'display_name' => $user->name ?: 'Pembaca',
            'avatar_path' => $this->normalizeAvatar($user->photo),
            'profile_visibility' => 'public',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('user_privacy_settings')->insertOrIgnore([...defaults...]);
    }
});
```
`generateFrom` menangani bentrok dengan suffix numerik dan memeriksa reserved list.

### Fase 2 — Aktivitas Baca

```
2026_MM_DD_110001_create_user_book_entries_table
2026_MM_DD_110002_create_reading_lists_table
2026_MM_DD_110003_create_reading_list_items_table
2026_MM_DD_110004_create_reading_list_follows_table
2026_MM_DD_110005_backfill_book_favorites_to_entries
```

Backfill favorit:
```php
DB::table('book_favorites')->orderBy('id')->chunk(500, function ($rows) {
    foreach ($rows as $row) {
        $userId = DB::table('members')->where('id', $row->member_id)->value('user_id');
        if (! $userId) continue;                      // orphan: laporkan
        DB::table('user_book_entries')->updateOrInsert(
            ['user_id' => $userId, 'book_id' => $row->book_id],
            ['status' => 'want_to_read', 'is_favorite' => true,
             'created_at' => $row->created_at, 'updated_at' => $row->updated_at]
        );
    }
});
```
Dual-write selama transisi: `Mobile\FavoriteController` tetap menulis `book_favorites` **dan** `user_book_entries`.

### Fase 3 — Rating & Komentar

```
2026_MM_DD_120001_create_book_ratings_table
2026_MM_DD_120002_create_book_comments_table
2026_MM_DD_120003_create_comment_likes_table
2026_MM_DD_120004_add_rating_aggregates_to_books
2026_MM_DD_120005_add_migration_columns_to_book_reviews
2026_MM_DD_120006_backfill_ratings_from_book_reviews
2026_MM_DD_120007_backfill_comments_from_book_reviews
2026_MM_DD_120008_backfill_replies_from_review_replies
2026_MM_DD_120009_backfill_likes_from_review_likes
2026_MM_DD_120010_backfill_reports_from_reported_reviews
2026_MM_DD_120011_recount_rating_aggregates
2026_MM_DD_120012_reconcile_book_ratings_comments_schema   ← drift dev (ADR-SR-022)
```

> **Schema drift (Phase 0):** di DB dev, `book_ratings`/`book_comments` sudah ada dengan skema WIP dan **0 baris**, tanpa baris di tabel `migrations`. Karena itu `120001/120002` wajib memakai guard `Schema::hasTable()` (skip bila sudah ada) dan memuat skema final; `120012` (reconcile) berjalan **setelah** baseline/backfill dan mendeteksi skema lama: bila kedua tabel kosong → drop & create ulang final; bila berisi data → alter + backfill `user_id`; bila ambigu → berhenti dengan exception. Detail: `19` §5, ADR-SR-022.

Aturan backfill review:
1. Konversi `member_id → user_id` via `members.user_id`; bila null → lewati + catat.
2. Rating: `insertOrIgnore(['book_id','user_id'])` dengan `rating = (float) int`.
3. Komentar: satu baris `book_comments` per review, `status='visible'` (`hidden` bila `is_reported` **tidak** — laporan tetap laporan), `created_at` asli.
4. Simpan `book_reviews.migrated_rating_id` & `migrated_comment_id`.
5. Balasan: `review_replies.review_id → comment_id`; `parent_id` = komentar hasil migrasi.
6. Like: `review_likes → comment_likes` dengan pemetaan review→comment.
7. Laporan legacy: `content_reports` dengan `reporter_id` = user reviewer? **Tidak** — pelapor asli tidak tersimpan; buat laporan `status='triaged'` dengan `reason_text` lama dan `reporter_id` = sistem? `reporter_id` NOT NULL → gunakan akun sistem khusus (`users` id tetap, dibuat seeder `system-reporter`) dan `reason_text` diberi prefix `[legacy]`. **Alternatif lebih aman:** jangan migrasi laporan legacy; pertahankan di `/reviews` sampai fase 6. → **Dipilih: tidak migrasi laporan**, legacy review tetap dapat dimoderasi lewat `/reviews`.

**Keputusan penting:** aturan rating baru (BR-32/33) **tidak** memvalidasi ulang data lama; rating legacy 1–5 tetap valid sebagai nilai bulat.

### Fase 4 — Notifikasi

```
2026_MM_DD_130001_add_user_columns_to_notifications
2026_MM_DD_130002_create_notification_category_preferences_table
2026_MM_DD_130003_add_user_id_to_notification_preferences
2026_MM_DD_130004_add_user_id_to_device_tokens
2026_MM_DD_130005_backfill_notification_user_ids
2026_MM_DD_130006_backfill_notification_preferences_user_ids
2026_MM_DD_130007_backfill_device_tokens_user_ids
2026_MM_DD_130008_make_member_id_nullable_on_notifications   (setelah dual-write stabil)
```

Backfill notifikasi memakai SQL batch:
```sql
UPDATE notifications n
JOIN members m ON m.id = n.member_id
SET n.user_id = m.user_id,
    n.category = CASE
        WHEN n.type IN ('due_reminder','borrow_success','return_success','loan',
                        'fine','extension_approved','extension_rejected',
                        'registration_approved','registration_rejected') THEN 'library'
        ELSE 'system' END
WHERE n.user_id IS NULL
LIMIT 1000;
```
Diulang sampai `affectedRows = 0`.

### Fase 5 — Moderasi

```
2026_MM_DD_140001_create_content_reports_table
2026_MM_DD_140002_create_moderation_cases_table
2026_MM_DD_140003_create_moderation_actions_table
2026_MM_DD_140004_create_user_restrictions_table
2026_MM_DD_140005_create_moderation_appeals_table
2026_MM_DD_140006_seed_community_permissions_and_roles
```

Seeder permission wajib idempoten (`updateOrCreate`) karena `RolePermissionSeeder` sudah dijalankan di produksi. Role `moderator` ditambah permission (bukan diganti).

---

## 3. Backfill: Validasi

| Pemeriksaan | Query | Kriteria lulus |
|---|---|---|
| Profil lengkap | `users` tanpa `user_profiles` | 0 |
| Username unik | `GROUP BY username HAVING COUNT(*)>1` | 0 |
| Rating lengkap | `COUNT(book_reviews)` vs `COUNT(book_ratings WHERE migrated)` | selisih ≤ jumlah orphan yang dilaporkan |
| Komentar lengkap | idem | idem |
| Favorit lengkap | `COUNT(book_favorites)` vs entries favorit | selisih ≤ orphan |
| Notifikasi | `notifications WHERE user_id IS NULL` | 0 (setelah backfill) |
| Preferensi | `notification_preferences WHERE user_id IS NULL` | 0 |
| Token | `device_tokens WHERE user_id IS NULL AND member_id IS NOT NULL` | 0 |
| Aggregat rating | `books.rating_count` vs `COUNT(book_ratings)` | sama |

Laporan validasi disimpan sebagai artefak (`storage/app/social-backfill/report-*.json`) dan dilampirkan pada checklist fase.

---

## 4. Rollback

| Langkah | Rollback |
|---|---|
| Tambah tabel | `dropIfExists` (belum ada data produksi yang bergantung) |
| Backfill | Hapus baris hasil (`migrated_*_id IS NOT NULL` → delete target) **hanya** bila belum ada aktivitas baru |
| Tambah kolom | `dropColumn` (aman bila kode lama tidak memakainya) |
| Enum/alter | Migrasi balik eksplisit |
| Setelah aktivitas pengguna | **Jangan rollback data**; gunakan feature flag untuk mematikan fitur |

Feature flag (config/env, bukan tabel baru):
```
SOCIAL_PROFILE_ENABLED=true
SOCIAL_COLLECTION_ENABLED=true
SOCIAL_LISTS_ENABLED=true
SOCIAL_RATINGS_ENABLED=true
SOCIAL_COMMENTS_ENABLED=true
SOCIAL_NOTIFICATIONS_ENABLED=true
COMMUNITY_MODERATION_ENABLED=true
```
Flag mematikan endpoint (503/404 terkontrol) tanpa rollback DB. Semua endpoint baru menghormati flag di middleware/route group.

---

## 5. Migrasi Rating Legacy (Detail Keputusan)

| Opsi | Kelebihan | Kekurangan | Dipilih |
|---|---|---|---|
| A. Ubah `book_reviews` (rename kolom, LONG) | tidak ada tabel baru | menghapus komentar/rating yang menyatu, risiko tinggi | ✗ |
| B. Buat tabel baru + backfill + legacy read-only | aman, reversible, aturan baru bersih | dua sumber selama transisi | ✓ |
| C. Dual-write tanpa backfill | cepat | data lama hilang dari fitur baru | ✗ |
| D. View SQL | tanpa duplikasi | tidak mendukung penulisan baru | ✗ |

Konsekuensi B:
- Setelah Fase 3, endpoint `/reviews` **tetap** membaca `book_reviews` (data lama) sampai Fase 6.
- Halaman detail buku (Android baru) membaca `book_ratings` + `book_comments`.
- Fase 6 mengubah `/reviews` menjadi adapter yang membaca tabel baru, lalu Android melepas pemakaian legacy.

---

## 6. Migrasi Notifikasi (Detail)

Tahap:

| Tahap | Kode lama | Kode baru | Data |
|---|---|---|---|
| 4a | baca `member_id` | tulis `member_id` + `user_id` | backfill user_id |
| 4b | baca `member_id` | tulis keduanya; baca `user_id` bila ada | `member_id` nullable |
| 4c | — | baca/tulis `user_id` saja | `member_id` legacy tetap (tidak di-drop) |

Risiko utama: `ALTER TABLE notifications MODIFY member_id ... NULL` pada MySQL 8 dengan `ALGORITHM=COPY` dapat mengunci tabel. Mitigasi:
- jalankan pada maintenance window atau gunakan `ALGORITHM=INPLACE` bila memungkinkan;
- ukur pada salinan produksi; target < 60 detik;
- siapkan fallback: biarkan `member_id` NOT NULL lebih lama dan isi dengan member placeholder? **Ditolak** (mencemari data). Jika waktu terlalu lama, tunda 4b dan jalankan notifikasi Guest lewat tabel baru? **Ditolak** (duplikasi). Rekomendasi: jadwalkan maintenance 5–10 menit pada fase 4b.

---

## 7. Kompatibilitas Klien

| Klien | Versi | Perilaku dengan skema baru |
|---|---|---|
| Android lama | sebelum rilis sosial | Endpoint lama tidak berubah; kolom baru tidak dikirim ke DTO → diabaikan Gson |
| Android baru | Fase 1+ | Memakai endpoint sosial; tetap bisa membuka review lama |
| Web lama | sebelum modul | Tidak terpengaruh (tidak memakai tabel sosial) |
| Web baru | Fase 5 | Membaca endpoint komunitas |
| Integrasi eksternal | tidak ada | — |

Aturan response: **tidak menghapus** field lama dari response existing; penambahan field aman untuk Gson (nama tidak dikenal diabaikan).

---

## 8. Urutan Deployment (per rilis)

```
1. Backup database (mysqldump) + catat versi migration.
2. Deploy migration penambahan (expand) — tanpa perubahan perilaku.
3. Deploy backend dual-write/dual-read + feature flag OFF.
4. Jalankan backfill --dry-run → verifikasi laporan.
5. Jalankan backfill sebenarnya (batch, monitor).
6. Verifikasi hitung (§3) → artefak laporan.
7. Aktifkan flag untuk internal (staf QA) → smoke test.
8. Aktifkan flag untuk persentase pengguna (bila ada mekanisme) atau 100%.
9. Deploy Android (staged rollout 10% → 50% → 100%).
10. Deploy web modul komunitas (setelah backend A-* aktif).
11. Monitor error rate, latensi, queue depth 24–48 jam.
```

Rollback rilis: matikan flag → jika perlu, rollback kode → migration tetap (aditif, tidak mengganggu).

---

## 9. Data Preservation Checklist

- [ ] `book_reviews`, `review_replies`, `review_likes`, `book_favorites` tetap ada & terbaca.
- [ ] `notifications.member_id` lama tidak dihapus.
- [ ] `members`, `borrowings`, `book_copies`, `fine_*` tidak disentuh.
- [ ] Tidak ada `DROP`/`RENAME` pada fase 1–5.
- [ ] Snapshot konten moderasi menyimpan isi asli sebelum perubahan.
- [ ] Audit `transaction_audit_logs` tidak dihapus.
