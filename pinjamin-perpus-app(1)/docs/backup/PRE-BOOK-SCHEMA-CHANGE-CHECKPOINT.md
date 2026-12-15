# PRE-BOOK-SCHEMA-CHANGE CHECKPOINT

Titik pemulihan **sebelum** perubahan konsep/skema buku (sistem eksemplar,
`book_copies`, QR per salinan). Dokumen ini mencatat kondisi nyata repository dan
database pada saat checkpoint dibuat — bukan contoh perintah.

> **Cakupan**: kode, konfigurasi, dokumentasi, dan data database.
> **Tidak termasuk**: `.env` (rahasia), `vendor/`, `node_modules/`, media
> unggahan (`storage/app/public`), dan file `.claude/`.

---

## 1. Tanggal & waktu pembuatan

| Field | Nilai |
|---|---|
| Dibuat | **2026-11-25 22:26–22:27 (SEAST / WIB+8)** |
| Dibuat oleh | Sesi agen (audit + checkpoint), atas permintaan pemilik proyek |
| Tujuan | Titik pulih sebelum perubahan arsitektur buku |

---

## 2. Repository

| Field | Nilai |
|---|---|
| Nama | `PinjamInPerpus` (`SatriaAlamf/PinjamInPerpus`) |
| Remote | `https://github.com/SatriaAlamf/PinjamInPerpus.git` |
| Root Git | `C:/projekUkom-PinjamInPerpus` |
| Root aplikasi | `C:/projekUkom-PinjamInPerpus/pinjamin-perpus-app(1)` |
| Stack | Laravel 12 (backend), Vue 3 + Vite (web staff), Kotlin/Compose (mobile) |

Catatan: repository memiliki 4 *worktree* tambahan di `.claude/worktrees/*`
(semua pada commit `89bc9dc`). Worktree tersebut **tidak** terpengaruh checkpoint
ini.

---

## 3. Branch & commit

| Field | Nilai |
|---|---|
| Branch aktif saat checkpoint | `feature/perubahan-kompleks-user` |
| Branch backup | `backup/pre-book-schema-redesign` |
| Commit dokumentasi sirkulasi | **`4f9b6ab`** (`4f9b6ab4c90c49b06395ca7b8c272c5153474da5`) |
| Commit induk (sebelum dokumentasi sirkulasi) | `0fab3a42b78e162eabf131733368eaccb09700b0` (`0fab3a4`) |
| Commit checkpoint (kode + dokumentasi) | **ditunjuk oleh tag** `checkpoint-pre-book-schema-20261122` |
| Tag checkpoint | **`checkpoint-pre-book-schema-20261122`** (annotated) |

> **Hash otoritatif** selalu diambil dari tag, bukan dari tabel ini (tag dapat
> menunjuk ke commit yang lebih baru bila dokumen ini diperbarui):
>
> ```bash
> git rev-parse checkpoint-pre-book-schema-20261122^{commit}
> git rev-list -n1 checkpoint-pre-book-schema-20261122
> ```
>
> Tag dan branch `backup/pre-book-schema-redesign` selalu menunjuk commit yang
> sama. Bila berbeda, tag adalah acuan pemulihan.
| Posisi vs origin | HEAD **ahead 21 commit** dari `origin/HEAD` (belum di-push) |

Commit checkpoint berisi: seluruh kode yang sudah ada + 12 dokumen baru
`docs/hybrid-library-service-redesign/` + dokumen pemulihan ini.

---

## 4. Lokasi backup database

| Field | Nilai |
|---|---|
| File dump | `pinjamin-perpus-app(1)/backend-laravel/storage/backups/pinjaminperpus-pre-book-schema-20261125-222623.sql` |
| Ukuran | 93.240 byte (1.449 baris) |
| SHA-256 | `828a6a4466d62e4cb9e80506608e36bd6f313fc8b6e02e4fae7d7349d0399346` |
| Arsip dokumentasi | `storage/backups/docs-pre-book-schema-20261125.tar.gz` (614.261 byte, 63 entri) |
| SHA-256 arsip | `017e3ef84fac7f05e2fdc86efe70b5455f3c29767fd5ac105377acaedd158a50` |
| Server | MySQL 8.4.3 @ `127.0.0.1:3306` |
| Database | `pinjaminperpus` |

Dump dibuat dengan `mysqldump --single-transaction --routines --triggers --events
--hex-blob --databases` sehingga memuat: struktur tabel, data, indeks, foreign
key (47), trigger, routine, dan definisi database.

**Peringatan**: dump memuat data pribadi anggota (PII). File ini **di-ignore**
Git (`/storage/backups/*.sql`) dan **tidak boleh** dibagikan/di-commit.

---

## 5. Kondisi database pada checkpoint

| Metrik | Nilai |
|---|---|
| Jumlah tabel | **40** |
| Foreign key | **47** |
| `books` | 15 baris |
| `members` | 2 baris |
| `users` | 8 baris |
| `roles` / `permissions` | 5 / **60** |
| `borrowings`, `extension_requests`, `fine_cases` | 0 baris |
| Baris `migrations` | 46 |

### ⚠️ Temuan penting: database tertinggal dari kode

`php artisan migrate:status` menunjukkan **6 migrasi berstatus Pending**:

| Migrasi | Isi |
|---|---|
| `2026_11_16_000001_add_hybrid_service_columns_to_circulation_tables` | `borrowings.source`, `condition_on_loan`, `received_by`, `extension_requests.source` |
| `2026_11_16_000002_create_transaction_audit_logs_table` | tabel audit (belum ada di DB) |
| `2026_11_16_000003_add_search_indexes_to_members_table` | index pencarian anggota |
| `2026_11_16_000004_make_email_nullable_in_members_table` | email nullable |
| `2026_11_16_000005_add_identity_fields_to_members_table` | kolom identitas (NIK dll.) |
| `2026_11_23_000006_add_school_fields_and_retire_dosen` | `nisn`, `institution_name`, nonaktifkan tipe Dosen |

Akibatnya kolom yang ditulis kode **belum ada** di database lokal:
`borrowings.source`, `borrowings.condition_on_loan`, `borrowings.received_by`,
tabel `transaction_audit_logs`, kolom identitas `members`.

**Implikasi**: dump ini mereproduksi kondisi *belum dimigrasi*. Setelah restore,
jalankan `php artisan migrate` agar database setara kode. Migrasi tersebut
bersifat additive (nullable/default) dan memiliki `down()`.

---

## 6. Kondisi Git saat checkpoint

| Jenis | Jumlah | Keterangan |
|---|---|---|
| Perubahan ter-commit dalam checkpoint | 13 file | 12 dokumen sirkulasi + dokumen pemulihan ini |
| File baru belum dilacak (setelah commit) | 0 | semua sudah masuk checkpoint |
| **File terhapus, belum di-commit** | **3** | lihat di bawah — **tidak diubah oleh checkpoint** |

Tiga file berikut terhapus di working tree **sebelum** sesi ini dan sengaja
dibiarkan apa adanya (tidak dipulihkan, tidak dikomit):

| File | Status |
|---|---|
| `pinjamin-perpus-app(1)/docs/laporan-analisis-web-staff.md` | terhapus di working tree, masih utuh di commit `0fab3a4` |
| `pinjamin-perpus-app(1)/docs/rbac/ANALISIS-DAN-RANCANGAN-RBAC.md` | idem |
| `pinjamin-perpus-app(1)/docs/rbac/IMPLEMENTASI-RBAC.md` | idem |

Pemulihan (bila diinginkan):

```bash
cd C:/projekUkom-PinjamInPerpus
git checkout 0fab3a4 -- "pinjamin-perpus-app(1)/docs/laporan-analisis-web-staff.md" \
                        "pinjamin-perpus-app(1)/docs/rbac/ANALISIS-DAN-RANCANGAN-RBAC.md" \
                        "pinjamin-perpus-app(1)/docs/rbac/IMPLEMENTASI-RBAC.md"
```

---

## 7. File & direktori penting yang diamankan

| Lapisan | Lokasi | Cara diamankan |
|---|---|---|
| Backend Laravel | `pinjamin-perpus-app(1)/backend-laravel/` | Git commit (kecuali `.env`, `vendor/`, `storage/app/public`) |
| Web staff | `pinjamin-perpus-app(1)/web-staff-vite/` | Git commit |
| Mobile Android | `pinjamin-perpus-app(1)/mobileandroid/` | Git commit |
| Skrip root | `*.bat`, `db-setup.bat`, dll. | Git commit |
| Dokumentasi arsitektur eksemplar | `docs/architecture/book-copy-management/` (33 file) | Git commit + tarball |
| Dokumentasi Hybrid Library | `docs/hybrid-library-service/` (10 file) | Git commit + tarball |
| Dokumentasi sirkulasi baru | `docs/hybrid-library-service-redesign/` (12 file) | Git commit + tarball |
| Dokumentasi RBAC & laporan | `docs/rbac/`, `docs/laporan-analisis-web-staff.md` | Tersimpan di commit `0fab3a4` |
| Database | MySQL `pinjaminperpus` | Dump SQL (bagian 4) |
| Konfigurasi rahasia | `backend-laravel/.env` | **tidak** di-backup ke Git (rahasia) |

File yang **tidak** di-backup dan alasannya:

| File/dir | Alasan |
|---|---|
| `backend-laravel/.env` | memuat kredensial; jangan masuk repo/arsip |
| `backend-laravel/vendor/`, `node_modules/` | dapat dipasang ulang (`composer install`, `npm ci`) |
| `storage/app/public/library-media/`, `notification/` | media unggahan; bukan bagian skema |
| `.claude/` | worktree agen |

---

## 8. Kondisi pekerjaan saat checkpoint

**Sudah selesai (ter-commit, 21 commit lokal di atas origin):**

1. RBAC web staff (role, permission, staff management, activity log).
2. Arsitektur autentikasi terpusat.
3. Hybrid Library Service: `LoanService` sebagai sumber aturan, endpoint staff,
   `AuditLogger`, `FineManagementService`, test.
4. Identitas anggota: NIK wajib, NIS/NIM/NIP per tipe, NISN + nama sekolah,
   nonaktifkan tipe Dosen.
5. Operasional meja tanpa aplikasi mobile (web staff).
6. Blueprint book-copy management (dokumen desain saja, **tanpa kode**).

**Belum selesai / masih berjalan:**

- 6 migrasi database belum dijalankan (bagian 5) → kode dan DB lokal belum setara.
- Rancangan Unified Circulation Workspace: dokumen + keputusan bisnis selesai,
  **implementasi Phase 1 belum dimulai**.
- Perubahan arsitektur buku/eksemplar: **belum diputuskan final**.

---

## 9. Cara memulihkan Git

### 9.1 Kembali ke checkpoint (kode saja)

```bash
cd C:/projekUkom-PinjamInPerpus

# 1) pastikan pekerjaan berjalan disimpan dulu (jangan hilang)
git status
git stash push -u -m "wip sebelum rollback ke checkpoint"

# 2) lihat checkpoint
git show --stat checkpoint-pre-book-schema-20261122

# 3) buat branch pemulihan dari checkpoint (jangan ganggu branch kerja)
git switch -c restore/pre-book-schema checkpoint-pre-book-schema-20261122
```

Bila ingin **mengembalikan branch kerja** ke kondisi checkpoint:

```bash
git switch feature/perubahan-kompleks-user
git reset --hard checkpoint-pre-book-schema-20261122   # ⚠️ hanya setelah stash/branch aman
```

> `git reset --hard` **menghapus perubahan yang belum di-commit**. Jalankan hanya
> setelah `git stash` atau setelah membuat branch berisi pekerjaan tersebut.

### 9.2 Melihat/memulihkan file tertentu saja

```bash
git show checkpoint-pre-book-schema-20261122:"pinjamin-perpus-app(1)/backend-laravel/routes/api.php" > /tmp/api.php
git checkout checkpoint-pre-book-schema-20261122 -- "pinjamin-perpus-app(1)/backend-laravel/app/Services/Circulation/LoanService.php"
```

---

## 10. Cara memulihkan database

### 10.1 Restore penuh (menimpa `pinjaminperpus`)

```bash
cd C:/projekUkom-PinjamInPerpus/pinjamin-perpus-app(1)/backend-laravel

# backup kondisi saat ini dulu (jangan sampai data terbaru hilang)
mysqldump -h127.0.0.1 -P3306 -uroot --single-transaction --routines --triggers \
  --no-tablespaces --databases pinjaminperpus > storage/backups/before-restore-$(date +%Y%m%d-%H%M%S).sql

# restore checkpoint
mysql -h127.0.0.1 -P3306 -uroot < storage/backups/pinjaminperpus-pre-book-schema-20261125-222623.sql
```

Masukkan password saat diminta, atau gunakan variabel lingkungan (jangan tulis
password di dalam skrip/commit):

```bash
export MYSQL_PWD='<password>'   # lalu jalankan perintah di atas
unset MYSQL_PWD
```

### 10.2 Restore ke database terpisah (disarankan untuk membandingkan)

```bash
mysql -h127.0.0.1 -P3306 -uroot -e "CREATE DATABASE pinjaminperpus_restore CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
sed -e '/^CREATE DATABASE/d' -e '/^USE `pinjaminperpus`;/d' \
  storage/backups/pinjaminperpus-pre-book-schema-20261125-222623.sql \
  | mysql -h127.0.0.1 -P3306 -uroot pinjaminperpus_restore
```

### 10.3 Verifikasi hasil restore

```bash
mysql -h127.0.0.1 -P3306 -uroot -N -B -e "
SELECT 'tables', COUNT(*) FROM information_schema.tables WHERE table_schema='pinjaminperpus';
SELECT 'fk',     COUNT(*) FROM information_schema.referential_constraints WHERE constraint_schema='pinjaminperpus';
SELECT 'books',  COUNT(*) FROM pinjaminperpus.books;
SELECT 'members',COUNT(*) FROM pinjaminperpus.members;
SELECT 'perms',  COUNT(*) FROM pinjaminperpus.permissions;"
```

Nilai yang benar: `tables=40`, `fk=47`, `books=15`, `members=2`, `perms=60`.

### 10.4 Menyamakan database dengan kode setelah restore

```bash
php artisan migrate:status   # harus menampilkan 6 migrasi Pending
php artisan migrate          # menjalankan migrasi additive
```

---

## 11. Verifikasi yang sudah dilakukan

| Pemeriksaan | Hasil |
|---|---|
| Branch backup tersedia | ✅ `backup/pre-book-schema-redesign` |
| Commit checkpoint dapat ditemukan | ✅ via tag & branch `backup/pre-book-schema-redesign` |
| Tag checkpoint tersedia | ✅ `checkpoint-pre-book-schema-20261122` |
| Dokumentasi sirkulasi masuk checkpoint | ✅ 12 file |
| Dump tidak kosong | ✅ 93.240 byte, 1.449 baris |
| Jumlah `CREATE TABLE` di dump | ✅ 40 (sama dengan DB) |
| Foreign key di dump | ✅ 47 (sama dengan DB) |
| Dump berakhir normal | ✅ footer `Dump completed` |
| **Uji restore ke DB sementara** | ✅ 40 tabel, 47 FK, baris identik (books 15, members 2, users 8, permissions 60, migrations 46, roles 5) |
| DB sementara dihapus setelah uji | ✅ (tidak meninggalkan sisa) |
| Database utama tidak diubah | ✅ (hanya `SELECT`; tidak ada migrasi/DML) |
| Dokumentasi terarsip | ✅ `docs-pre-book-schema-20261125.tar.gz` (63 entri) |
| `.env` tidak masuk Git/arsip | ✅ (tetap ter-ignore) |

---

## 12. Hal yang harus diperhatikan saat rollback

1. **Rollback kode ≠ rollback data.** Mengembalikan Git tidak mengembalikan
   database. Keduanya harus dilakukan terpisah (bagian 9 dan 10).
2. **Restore DB menghapus data setelah checkpoint.** Data transaksi yang masuk
   sesudah 2026-11-25 22:26 akan hilang. Selalu dump dulu (langkah 10.1).
3. **Database saat ini tertinggal 6 migrasi.** Setelah restore, jalankan
   `php artisan migrate`. Sebaliknya, bila rollback **kode** ke commit lama
   sementara DB sudah dimigrasi, kolom baru hanya "menganggur" (nullable) —
   aman, tetapi `migrations` tidak konsisten secara catatan.
4. **Migrasi yang dilarang saat redesign buku**: jangan `dropColumn`/`drop` tabel
   `books`, `borrowings` tanpa dump baru + uji restore.
5. **Jangan `git reset --hard` / `clean -fd` / force push** sebelum `git stash`
   atau branch penyelamat dibuat.
6. **Tag & branch backup ini belum di-push.** Bila ingin disimpan di remote:
   `git push origin backup/pre-book-schema-redesign --tags` (bukan force).
7. **Dump memuat PII.** Simpan lokal; jangan commit, jangan unggah.
8. **Worktree `.claude/*`** berada di commit lama (`89bc9dc`); jangan dihapus
   tanpa konfirmasi.
9. **`storage/backups/` di-ignore Git** — file di dalamnya **tidak** ikut
   checkpoint. Bila mesin hilang, backup ikut hilang: salin ke media lain.
10. **Perubahan konsep buku belum final.** Dokumen
    `docs/architecture/book-copy-management/` adalah **desain**, bukan keputusan.

---

## 13. Mekanisme rollback untuk pekerjaan berikutnya

| Aturan | Penerapan |
|---|---|
| Commit terstruktur | satu commit per tiket (mis. `P1-01`, `P1-02`), pesan memuat ID tiket |
| Checkpoint per pekerjaan besar | buat tag `checkpoint-<fase>-<tanggal>` sebelum fase dimulai |
| Migrasi wajib punya `down()` | semua migrasi baru harus reversible & idempoten |
| Migrasi tidak menghapus data | larangan `dropColumn`/`drop` pada tabel berisi riwayat tanpa dump + persetujuan |
| Uji di lingkungan dev | jalankan `php artisan migrate` dan `migrate:rollback` di DB sementara lebih dulu |
| Tanpa force push | riwayat yang sudah ada tidak ditulis ulang |
| Dump sebelum migrasi destruktif | `mysqldump` ke `storage/backups/` sebelum migrasi yang menyentuh `books`/`borrowings` |

---

## 14. Ringkasan satu baris

Bagian yang benar-benar menjamin pemulihan adalah **tiga hal**: commit
`4f9b6ab` (+ tag `checkpoint-pre-book-schema-20261122`), file
`storage/backups/pinjaminperpus-pre-book-schema-20261125-222623.sql`, dan
dokumen ini. Ketiganya sudah dibuat dan **diverifikasi** (restore ke database
sementara berhasil, data identik).

---

## 15. Batas pekerjaan setelah checkpoint

**Aman dilanjutkan** (tidak menyentuh konsep/skema buku):

| Pekerjaan | Catatan |
|---|---|
| Phase 1 sirkulasi: `AvailabilityService`, perpanjangan (F-01/F-02/F-03), D-05a, audit, `source` | hanya memakai kolom `stock` yang sudah ada |
| Halaman **Sirkulasi** (Phase 2–3) | UI + endpoint baru, tanpa tabel buku baru |
| Perbaikan RBAC, audit, notifikasi tahan-gagal | tidak menyentuh skema buku |
| Migrasi pending 6 buah (additive) | jalankan setelah dump; tidak menghapus data |
| Dokumentasi & test | tidak menyentuh data |

**Harus menunggu keputusan arsitektur buku:**

| Pekerjaan | Alasan |
|---|---|
| `book_copies` / eksemplar, relasi buku–salinan | skema belum final |
| QR/barcode identitas per salinan | bergantung pada tabel eksemplar |
| Kolom ketersediaan berbasis salinan | akan menggantikan `books.stock` |
| Migrasi data buku → eksemplar | bergantung skema final |
| Perubahan `books.stock` menjadi turunan | menyentuh inti model stok |
| Laporan koleksi per salinan | butuh identitas fisik |

Aturan: bila sebuah tiket Phase 1 menyentuh salah satu item "menunggu", tiket
tersebut **ditahan** dan dicatat sebagai dependensi — jangan membuat solusi
sementara yang harus dibongkar kembali.
