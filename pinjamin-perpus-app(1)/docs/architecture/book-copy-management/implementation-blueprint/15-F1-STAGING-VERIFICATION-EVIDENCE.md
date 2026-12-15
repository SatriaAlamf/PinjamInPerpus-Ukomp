# 15 — Bukti Verifikasi F1 (Staging Replica Lokal)

**Tanggal eksekusi:** 2026-01-27 (lihat `migrations` batch 3)
**Tujuan:** membuktikan 8 migration F1 berjalan, terverifikasi, dan dapat di-rollback pada MySQL 8.4.3 dengan data nyata — **bukan** staging produksi.

> **Penting:** staging asli (`staging-api.pinjaminperpus.id`) tidak dapat dijangkau dari mesin ini (tidak ada `.env.staging` berisi kredensial; template hanya `staging_user` @ `127.0.0.1`). Sesuai pilihan owner, verifikasi dijalankan pada **replica staging lokal** `pinjaminperpus_staging` yang dibuat dari clone `pinjaminperpus`.

---

## 1. Lingkungan

| Item | Nilai |
|---|---|
| MySQL | 8.4.3 (Laragon) |
| PHP | 8.3.30 (ZTS, Windows) |
| Laravel | 12.41.1 |
| Database uji | `pinjaminperpus_staging` (clone dari `pinjaminperpus`, 90.841 byte dump) |
| `APP_ENV` saat eksekusi | `staging`, `APP_DEBUG=false` |
| Database aplikasi/dev | **tidak disentuh** (8 migration tetap `Pending`) |

## 2. Baseline data (sebelum migration)

| Tabel | Jumlah |
|---|---|
| `books` | 15 |
| `members` | 2 |
| `borrowings` | 0 |
| `categories` | 10 |
| `fine_cases` | 0 |

## 3. Perintah yang dijalankan

```bash
# 1. clone data (bukan staging produksi)
mysqldump pinjaminperpus > /tmp/pip_dev_clone.sql
mysql pinjaminperpus_staging < /tmp/pip_dev_clone.sql

# 2. review tanpa eksekusi
DB_DATABASE=pinjaminperpus_staging php artisan migrate --pretend --force \
  --path=database/migrations/2026_12_01_000001_create_locations_table.php \
  ... (8 file)

# 3. eksekusi 8 migration F1 saja (7 migration fitur lain tetap Pending)
DB_DATABASE=pinjaminperpus_staging APP_ENV=staging php artisan migrate --force \
  --path=database/migrations/2026_12_01_000001_create_locations_table.php \
  ... (8 file)

# 4. seeder lokasi minimum
DB_DATABASE=pinjaminperpus_staging php artisan db:seed --class=LocationSeeder --force

# 5. verifikasi (skrip sementara, lihat bagian 4)
```

## 4. Hasil verifikasi (`14` §6) — **35 pass, 0 fail**

### 6.1 Tabel & kolom
- 6 tabel baru ada: `locations`, `book_copies`, `book_copy_events`, `inspection_sessions`, `copy_inspections`, `copy_maintenance`.
- `book_copies.circulation_status` = 6 nilai: `pending_label|available|on_loan|maintenance|lost|retired` — **tanpa** `reserved`.
- Tidak ada `reserved_until` / `reserved_for_member_id`.
- `borrowings`: `book_copy_id`, `loan_batch_id`, `checkout_key`, `requested_copy_code`, `outcome`, `active_copy_id` ada.
- `fine_cases.book_copy_id` ada.

### 6.2 Generated column & unique
- `borrowings.active_copy_id`: `EXTRA = STORED GENERATED`, ekspresi memuat `pending/active/overdue/waiting_return` tanpa `reserved`.
- `uq_borrowings_active_copy (active_copy_id)`, `uq_borrowings_checkout_item (checkout_key, book_copy_id)`, `uq_book_copies_code`, `uq_book_copies_ulid`, `uq_book_copies_book_seq (book_id, copy_seq)` semuanya ada.

### 6.3 Foreign key (delete rule)
| Tabel | Constraint | Aturan |
|---|---|---|
| `book_copies` | `fk_book_copies_book` | `books / RESTRICT` |
| `book_copies` | `fk_book_copies_location` | `locations / SET NULL` |
| `borrowings` | `fk_borrowings_copy` | `book_copies / RESTRICT` |
| `fine_cases` | `fk_fine_cases_copy` | `book_copies / SET NULL` |
| `copy_inspections` | `fk_copy_inspections_session` | `inspection_sessions / CASCADE` |
| `copy_maintenance` | `fk_copy_maintenance_copy` | `book_copies / RESTRICT` |

### 6.4 Bukti tidak ada perubahan data
`books=15`, `members=2`, `borrowings=0` — identik dengan baseline.

### Seeder
`locations` baris `UNASSIGNED` = 1; `book_copies` masih 0 (backfill = F2).

## 5. Uji rollback wajib (`14` §7.3)

| Uji | Hasil |
|---|---|
| `migrate:rollback --step=8` | 8/8 DONE, tanpa error FK |
| 6 tabel baru hilang | lulus |
| 12 kolom alter hilang (6 borrowings + 1 fine_cases + 5 lain) | lulus |
| Data lama utuh (`books=15`, `members=2`, `borrowings=0`) | lulus |
| Migrate ulang setelah rollback (idempoten) | lulus, batch 3 |
| Verifikasi ulang pasca re-migrate | **35 pass, 0 fail** |

## 6. Catatan & batasan

1. Ini **replica lokal**, bukan staging produksi. Preflight wajib di staging asli tetap diperlukan sebelum produksi (`13` §2–§3).
2. 7 migration fitur lain (`2026_11_16_*`, `2026_11_23_*`) **tidak** dijalankan dan tetap `Pending` di replica maupun di DB dev — di luar lingkup F1.
3. `book_copies` sengaja kosong: pengisian dilakukan F2 (`copies:backfill --mode=draft --dry-run`).
4. Database `pinjaminperpus_staging` dibiarkan ada sebagai lingkungan uji F2.

## 7. Status F1

- [x] 8 migration dibuat dan lulus di SQLite + MySQL 8.4.3
- [x] 6 model, 2 factory, 1 seeder, 1 test skema
- [x] Test suite backend: 125 passed, 1 skipped
- [x] Verifikasi `14` §6 di replica: 35 pass, 0 fail
- [x] Drill rollback + re-migrate
- [ ] Preflight staging asli (butuh akses/kredensial)
- [ ] F2 backfill dry-run
