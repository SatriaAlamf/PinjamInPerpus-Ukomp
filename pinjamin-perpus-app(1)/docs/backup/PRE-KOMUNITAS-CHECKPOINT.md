# Checkpoint Sebelum Fitur Komunitas

**Tanggal:** 29 November 2026 (10:45 WIB)
**Tujuan:** Titik pulih yang teruji sebelum perubahan kompleks fitur **komunitas** pada `pinjamin-perpus-app`.
**Sifat:** Tambahan (additive) — tidak ada riwayat git, data, atau dokumen yang dihapus.

---

## 1. Ringkasan Titik Pulih

| Komponen | Nilai |
|---|---|
| Branch git | `feature/perubahan-kompleks-user` |
| Commit HEAD | `37306a9` — chore(checkpoint): simpan kondisi kerja (dokumen & mobile) sebelum fitur komunitas |
| Branch backup | `backup/pre-komunitas-20261129` (menunjuk commit yang sama) |
| Tag annotated | `checkpoint-pre-komunitas-20261129` |
| Database | `pinjaminperpus` @ `127.0.0.1:3306` (MySQL 8.4.3) |
| Dump SQL | `backend-laravel/storage/backups/pinjaminperpus-pre-komunitas-20261129-104517.sql` |
| Ukuran dump | 146.217 bytes, 1.822 baris |
| SHA-256 dump (32 char) | `62553cad7719fcae68478880c6488a00` |
| Arsip dokumen | `backend-laravel/storage/backups/docs-pre-komunitas-20261129-105618.tar.gz` (786.554 bytes, 102 entri) |
| Arsip sumber | `backend-laravel/storage/backups/source-pre-komunitas-20261129-105618.tar.gz` (10.043.707 bytes, 1.674 entri) |
| SHA-256 dokumen (32 char) | `2f5b5c2c6497f88867d28b950afa31e5` |
| SHA-256 sumber (32 char) | `143811375940e9c99d6a63aca9f9e1dc` |

> Nama file arsip memakai stempel waktu saat dibuat. Jika berbeda, gunakan
> `ls -la backend-laravel/storage/backups/ | grep pre-komunitas` untuk melihat nama sebenarnya.

---

## 2. Isi Snapshot Database (terverifikasi)

Dump dibuat dengan `mysqldump --single-transaction --routines --triggers` sehingga konsisten
tanpa mengunci tabel.

| Metrik | Database asli | Hasil restore uji | Status |
|---|---|---|---|
| Tabel | 48 | 48 | ✅ sama |
| Foreign key | 70 | 70 | ✅ sama |
| `books` | 15 | 15 | ✅ sama |
| `book_copies` | 67 | 67 | ✅ sama |
| `members` | 2 | 2 | ✅ sama |
| `users` | 8 | 8 | ✅ sama |
| `permissions` | 80 | 80 | ✅ sama |

Uji restore dilakukan ke database sementara `pinjaminperpus_verify_komunitas`, dibandingkan,
lalu **dihapus**. Tidak ada perubahan pada database asli.

---

## 3. Kondisi Kode Saat Checkpoint

Semua pekerjaan sudah masuk commit — tidak ada perubahan yang menggantung:

- Web Staff design system: sidebar 4 grup, route `/circulation`
- Sirkulasi: mode Peminjaman, Pengembalian, Perpanjangan, Pengajuan, Riwayat
- Panel scan eksemplar dengan 3 opsi: **Ketik kode**, **Kamera**, **Perangkat scanner**
- Kamera: `BarcodeDetector` (bila ada) dengan fallback **jsQR** untuk Chrome/Edge/Firefox desktop
- Dependensi baru: `jsqr@^1.4.0` (hanya dimuat saat tab Kamera dibuka)
- Dokumentasi: `docs/hybrid-library-service-redesign/`, `docs/web-staff-redesign/`, `docs/backup/`

Catatan: 3 dokumen lama (`docs/laporan-analisis-web-staff.md`,
`docs/rbac/ANALISIS-DAN-RANCANGAN-RBAC.md`, `docs/rbac/IMPLEMENTASI-RBAC.md`) sudah dihapus
pada commit sebelumnya; versinya masih dapat diambil dari commit `0fab3a4`.

---

## 4. Cara Kembali — Skenario A: Hanya Kode (DB aman)

Gunakan bila perubahan komunitas hanya menyentuh kode/tampilan.

```bash
cd C:/projekUkom-PinjamInPerpus
git checkout feature/perubahan-kompleks-user
git reset --hard checkpoint-pre-komunitas-20261129
```

Alternatif yang lebih aman (pekerjaan komunitas disimpan di branch lain, tidak hilang):

```bash
git checkout -b fitur-komunitas-wip          # simpan pekerjaan baru
git checkout backup/pre-komunitas-20261129   # kembali ke kondisi checkpoint
```

> ⚠️ `reset --hard` menghapus perubahan yang belum di-commit. Jalankan
> `git stash push -u -m "wip komunitas"` lebih dulu bila ragu.

---

## 5. Cara Kembali — Skenario B: Kode + Database

Gunakan bila migrasi/seed komunitas sudah dijalankan dan data ingin dikembalikan.

```bash
cd C:/projekUkom-PinjamInPerpus/pinjamin-perpus-app(1)/backend-laravel

# 1. (Opsional) simpan kondisi sekarang sebagai cadangan pembanding
mysqldump -u root -p pinjaminperpus > storage/backups/sebelum-rollback-komunitas.sql

# 2. Pulihkan dari checkpoint
mysql -u root -p pinjaminperpus < storage/backups/pinjaminperpus-pre-komunitas-20261129-104517.sql

# 3. Kosongkan cache agar konfigurasi lama tidak tertinggal
php artisan optimize:clear
```

Kode:

```bash
cd C:/projekUkom-PinjamInPerpus
git reset --hard checkpoint-pre-komunitas-20261129
```

Catatan penting:

- Dump berisi `DROP TABLE IF EXISTS` per tabel sehingga restore menimpa struktur sekarang.
- **Jangan** jalankan `php artisan migrate` setelah restore — skema di dump sudah final
  (48 tabel, semua migrasi tercatat `Ran`).
- Jika perubahan komunitas menambah tabel baru, tabel itu akan hilang saat restore.
  Simpan `sebelum-rollback-komunitas.sql` di langkah 1 bila datanya masih dibutuhkan.

---

## 6. Cara Kembali — Skenario C: Git Rusak / Repo Hilang

Gunakan arsip sumber tanpa perlu git.

```bash
cd C:/projekUkom-PinjamInPerpus/pinjamin-perpus-app(1)/backend-laravel/storage/backups
tar -xzf source-pre-komunitas-20261129-105618.tar.gz -C C:/tmp/pulih
# lalu salin kembali folder pinjamin-perpus-app(1) ke lokasi kerja
```

Arsip ini **tidak** memuat `node_modules`, `vendor`, `dist`, `build`, `.git`, dan
`storage/backups`. Setelah ekstrak jalankan:

```bash
cd backend-laravel && composer install
cd ../web-staff-vite && npm install
```

---

## 7. Verifikasi Setelah Rollback

```bash
# Kode
cd C:/projekUkom-PinjamInPerpus
git log -1 --oneline        # harus menampilkan 37306a9

# Database
mysql -u root -p -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='pinjaminperpus';"
# harapan: 48

# Aplikasi
cd pinjamin-perpus-app(1)/backend-laravel && php artisan migrate:status | tail -5
cd ../web-staff-vite && npm run check   # vue-tsc + build harus hijau
```

Checklist fungsional cepat:

1. Login Web Staff berhasil
2. `/circulation` menampilkan 5 mode
3. Panel "Scan & tambahkan eksemplar" memiliki 3 tab (Ketik / Kamera / Perangkat)
4. Scan/ketik kode eksemplar → masuk keranjang → checkout berhasil
5. Pengembalian dengan kode eksemplar mengubah status menjadi `returned`

---

## 8. Yang Sengaja TIDAK Dilakukan

- Tidak ada `push` branch/tag ke remote (menunggu persetujuan Anda)
- Tidak ada `git reset --hard`, `git clean -fd`, atau force push
- Tidak ada perubahan skema/migrasi
- Tidak ada penghapusan riwayat atau data
- File `.env`, kredensial, dan dump berisi PII **tidak** di-commit ke git (dump hanya ada
  di `storage/backups/` yang di-ignore)

---

## 9. Setelah Perubahan Komunitas Selesai (Disarankan)

```bash
cd C:/projekUkom-PinjamInPerpus
git tag -a checkpoint-post-komunitas-<tanggal> -m "Fitur komunitas selesai dan teruji"
git branch backup/post-komunitas-<tanggal>
```

Dengan begitu Anda selalu punya dua titik pulih: sebelum dan sesudah fitur komunitas.
