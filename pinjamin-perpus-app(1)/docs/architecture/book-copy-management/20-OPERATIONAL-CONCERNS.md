# 20 — OPERATIONAL CONCERNS

Status: **DESIGN ONLY.**
Cakupan: hal-hal yang membuat sistem tetap benar **setelah** di-deploy — waktu, penjadwalan, backup, storage, rollout, runbook.

---

## 1. Timezone — Risiko Konkret yang Sudah Ada

### 1.1 Temuan

| Item | Nilai | Bukti |
|---|---|---|
| `config/app.php` timezone | **`UTC`** | `'timezone' => 'UTC'` |
| Operasi perpustakaan | WIB (UTC+7) | konteks domain |
| Jadwal pengingat | `dailyAt('07:00')` | `routes/console.php` |

**Akibat nyata:** `Schedule::command(SendBorrowingReminderNotifications::class)->dailyAt('07:00')` berjalan pukul **07:00 UTC = 14:00 WIB**, bukan 07:00 WIB.

Ini bug yang **sudah ada di produksi**, bukan akibat desain baru. Desain copy management menambah titik waktu baru sehingga risikonya bertambah.

### 1.2 Dampak pada fitur eksemplar

| Fitur | Dampak bila timezone salah |
|---|---|
| `reserved_until` | Reservasi kedaluwarsa 7 jam lebih lambat/cepat |
| `due_date` | Jatuh tempo bergeser 1 hari untuk peminjaman sore hari |
| `lost_reported_at`, `retired_at` | Timestamp audit tidak cocok dengan kejadian nyata |
| `inspection_sessions.scheduled_date` | Sesi "hari ini" bisa tampil sebagai kemarin |
| Denda keterlambatan | `FineCalculatorService::buildLateCharge()` memakai `now()->startOfDay()` → selisih 1 hari |

### 1.3 Rekomendasi

| Opsi | Perubahan | Risiko |
|---|---|---|
| **A. Ubah `app.timezone` ke `Asia/Jakarta`** | 1 baris config | Data lama (tersimpan UTC) akan dibaca sebagai WIB → **pergeseran 7 jam pada semua timestamp historis** |
| **B. Pertahankan UTC, eksplisitkan WIB di domain** | Helper `wib()` + cast tanggal | Lebih aman, lebih verbose |
| **C. Ubah timezone + migrasi data** | Config + `UPDATE` semua timestamp | Paling benar, paling berisiko |

> **Rekomendasi: B untuk fase ini.** Mengubah timezone aplikasi pada sistem yang sudah berjalan akan menggeser semua data historis. Itu risiko yang tidak sepadan untuk fitur ini.
>
> **OPEN QUESTION:** apakah data produksi sudah ada yang signifikan? Bila `borrowings` masih kosong (seperti di DB lokal), opsi **A** jauh lebih murah dan sebaiknya diambil **sebelum** fitur ini rilis.

### 1.4 Aturan implementasi

| # | Aturan |
|---|---|
| TZ-1 | Simpan semua timestamp dalam UTC |
| TZ-2 | Jangan menyimpan tanggal lokal sebagai `TIMESTAMP` — gunakan `DATE` untuk tanggal kalender |
| TZ-3 | Perbandingan "hari ini" wajib eksplisit: `now()->setTimezone('Asia/Jakarta')->startOfDay()` |
| TZ-4 | `Schedule` memakai `->timezone('Asia/Jakarta')` pada setiap command |
| TZ-5 | Tampilan klien mengonversi sendiri (web: `date-fns`; Android: `LocalDateTime`) |

### 1.5 Perbaikan jadwal existing

```php
Schedule::command(SendBorrowingReminderNotifications::class)
    ->dailyAt('07:00')
    ->timezone('Asia/Jakarta')      // BARU
    ->withoutOverlapping()
    ->onOneServer();
```

---

## 2. Penjadwalan

### 2.1 Command baru

| Command | Jadwal (WIB) | Durasi est. | Idempoten | `--dry-run` |
|---|---|---|---|---|
| `copies:expire-reservations` | tiap 15 menit | < 1 s | ya | ya |
| `books:recalculate-stock` | 02:00 harian | < 5 s | ya | ya |
| `inspections:flag-missing` | 03:00 harian | < 5 s | ya | ya |
| `borrowings:mark-overdue` | 00:05 harian | < 5 s | ya | ya |

Semua wajib: `->withoutOverlapping()`, `->onOneServer()`, `->timezone('Asia/Jakarta')`.

### 2.2 Scheduler harus berjalan

> **Prasyarat operasional:** cron `* * * * * php artisan schedule:run` **harus** aktif.

Bila scheduler mati:

| Fitur | Akibat |
|---|---|
| Reservasi | Eksemplar terkunci `reserved` selamanya |
| Overdue | Status tidak pernah menjadi `overdue` |
| Investigasi | Eksemplar hilang tidak pernah ditandai |
| Cache stok | Drift tidak terdeteksi |

**Mitigasi:** health check `GET /api/health/copy` mengembalikan `last_scheduler_run` dan menandai `stale` bila > 10 menit.

### 2.3 Deteksi scheduler mati

```sql
-- command terakhir menulis cache key
Cache::put('scheduler:last_run', now()->toIso8601String(), now()->addDay());
```

Health check membandingkan dengan `now()`.

---

## 3. Backup & Pemulihan

### 3.1 Yang harus di-backup

| Item | Frekuensi | Retensi |
|---|---|---|
| Database | harian penuh + binlog | 30 hari |
| Storage foto kondisi | harian inkremental | 90 hari |
| Storage identitas (KTP/KTM) | harian inkremental | sesuai kebijakan |
| Konfigurasi (`.env`) | setiap perubahan | versi terkontrol |

### 3.2 Sebelum migrasi

Wajib (lihat `08-DATA-MIGRATION-STRATEGY.md` §2):

```
mysqldump --single-transaction --routines --triggers pinjaminperpus > backup_pre_migration.sql
```

### 3.3 Uji pemulihan

| # | Test | Frekuensi |
|---|---|---|
| B-01 | Restore backup ke DB staging | bulanan |
| B-02 | Verifikasi jumlah baris `book_copies` setelah restore | bulanan |
| B-03 | Verifikasi file foto dapat diakses | bulanan |

Backup yang tidak pernah diuji **bukan** backup.

---

## 4. Storage

### 4.1 Perkiraan pertumbuhan

| Jenis | Per unit | Volume/tahun (1.500 pinjam) |
|---|---|---|
| Foto bukti pengembalian | ~300 KB | ~450 MB |
| Foto maintenance | ~400 KB × 2 | ~10 MB |
| Foto inspeksi | ~250 KB | ~100 MB |
| **Total** | | **~560 MB/tahun** |

Masih kecil, tapi perlu kebijakan retensi.

### 4.2 Kebijakan retensi

| Data | Retensi default | Setting |
|---|---|---|
| Foto kondisi | 3 tahun | `copy_photo_retention_days = 1095` |
| Foto maintenance | 3 tahun | idem |
| `book_copy_events` | permanen | — |
| `audit_logs` | 2 tahun | — |
| Log aplikasi | 30 hari | `config/logging.php` |

> **OPEN QUESTION (GAP-08):** retensi foto belum disepakati. Angka di atas adalah usulan.

### 4.3 Kompresi

| Aturan | Nilai |
|---|---|
| Format | JPEG kualitas 80 |
| Sisi terpanjang maks | 1600 px |
| Ukuran maks per file | 2 MB |
| Thumbnail | 200 px (opsional) |

### 4.4 Disk penuh

Bila disk penuh saat upload foto:

| Perilaku | Detail |
|---|---|
| Upload foto kondisi | Transaksi **tetap** boleh jalan tanpa foto **hanya bila** foto tidak wajib |
| Foto wajib (turun ≥ 2 tingkat) | Transaksi ditolak 422 `PHOTOS_REQUIRED` |
| Transisi status tanpa foto | Tetap berjalan |

Artinya: kegagalan storage tidak boleh membuat perpustakaan berhenti melayani.

---

## 5. Rollout

### 5.1 Urutan rilis

| # | Rilis | Isi | Feature flag |
|---|---|---|---|
| R1 | Backend skema | 7 tabel baru, kolom nullable, seed lokasi | `book_copy_enabled=false` |
| R2 | Backend backfill | command backfill + rekonsiliasi | `false` |
| R3 | Backend fitur | service, controller, endpoint | `true` untuk staff internal |
| R4 | Web | halaman eksemplar, scan center | — |
| R5 | Web label | cetak label | — |
| R6 | Mobile | perbaikan QR, ketersediaan | — |
| R7 | Pembersihan | hapus logika stok lama | — |

**Jangan** merilis R1+R3 bersamaan. Backfill harus selesai dan terverifikasi sebelum fitur aktif.

### 5.2 Feature flag

```
setting: book_copy_enabled = false | true   (default: false)
```

| Nilai | Perilaku |
|---|---|
| `false` | Endpoint baru → 503 `FEATURE_DISABLED`. Perilaku lama penuh |
| `true` | Perilaku baru |

Dibaca dari tabel `settings` lewat `Setting::getBool('book_copy_enabled')` — **bukan** `.env` — agar bisa diubah tanpa deploy. Tidak ada variabel `BOOK_COPY_ENABLED` di `.env`; nama itu hanya muncul di dokumen lama dan sudah diganti.

### 5.3 Gerbang sebelum mengaktifkan flag

| # | Syarat | Verifikasi |
|---|---|---|
| G-01 | Backfill selesai | `books:backfill-copies --dry-run` melaporkan 0 |
| G-02 | Cache konsisten | `books:recalculate-stock --dry-run` selisih 0 |
| G-03 | Semua peminjaman aktif punya `book_copy_id` | query V-2 |
| G-04 | Scheduler berjalan | `last_scheduler_run` < 10 menit |
| G-05 | UAT-04, UAT-05, UAT-07 lulus | manual |
| G-06 | Backup terbaru < 24 jam | — |

---

## 6. Rollback Operasional

### 6.1 Rollback cepat (< 1 menit)

```
1. Set `setting book_copy_enabled = false`
2. Verifikasi katalog & peminjaman masih berfungsi
```

Data eksemplar tetap ada, tidak dipakai. Ini **selalu** langkah pertama.

### 6.2 Rollback skema

Hanya bila belum ada data eksemplar manual:

```
1. Rollback Tahap 5, 4, 2, 1 (08-DATA-MIGRATION-STRATEGY.md §6)
2. Restore backup bila ragu
```

**Setelah** staff mulai mendaftarkan eksemplar baru, rollback skema berarti **kehilangan data**. Saat itu, restore dari backup adalah satu-satunya jalan.

### 6.3 Rollback klien

| Klien | Cara |
|---|---|
| Web | Deploy build sebelumnya (Vite menghasilkan aset statis) |
| Mobile | Tidak bisa rollback paksa; harus kompatibel mundur |

Karena itu mobile **tidak boleh** bergantung pada field yang bisa hilang. Semua field baru harus nullable dengan fallback.

---

## 7. Runbook Insiden

### 7.1 Eksemplar tidak bisa dipinjam padahal ada di rak

```
1. Cek status: GET /staff/book-copies?search=<kode>
2. Bila circulation_status = reserved:
   - cek reserved_until; bila lewat → jalankan copies:expire-reservations
   - bila belum lewat → batalkan reservasi (staff)
3. Bila label_status = pending:
   - cetak & tempel label, lalu PUT .../label { applied }
4. Bila circulation_status = maintenance:
   - cek copy_maintenance terakhir; tutup bila sudah selesai
5. Bila circulation_status = lost:
   - verifikasi fisik, lalu mark-found (admin)
6. Bila ada borrowing aktif untuk eksemplar ini tapi buku ada di rak:
   - kemungkinan salah scan; cek riwayat
```

### 7.2 Cache stok tidak cocok

```
1. Jalankan: php artisan books:recalculate-stock --dry-run
2. Catat buku yang selisih
3. Periksa book_copies untuk buku tersebut
4. Jalankan tanpa --dry-run
5. Investigasi penyebab (observer tidak terpanggil? update manual di DB?)
```

### 7.3 Reservasi menumpuk

```
1. Cek: SELECT COUNT(*) FROM book_copies WHERE circulation_status='reserved' AND reserved_until < NOW();
2. Bila besar → scheduler mati
3. Jalankan manual: php artisan copies:expire-reservations
4. Periksa cron schedule:run
```

### 7.4 Inspeksi menghasilkan banyak "tidak ditemukan"

```
1. JANGAN langsung menandai lost
2. Periksa: berapa banyak yang statusnya on_loan? (normal, tidak di rak)
3. Periksa: apakah cakupan lokasi benar?
4. Periksa: apakah staf salah scan lokasi?
5. Verifikasi fisik sebelum tindakan apa pun
```

### 7.5 QR massal tidak terbaca

```
1. Cek kualitas cetak (dpi, ukuran QR)
2. Cek apakah stiker memakai laminasi yang memantulkan
3. Uji dengan 3 merek HP
4. Bila tetap gagal → perbesar QR ke 35 mm, cetak ulang
5. Sementara: input kode manual tetap berfungsi
```

---

## 8. Monitoring Harian

| Metrik | Ambang | Aksi |
|---|---|---|
| `last_scheduler_run` | > 10 menit | Periksa cron |
| Cache mismatch | > 0 | Rekonsiliasi |
| Reservasi kedaluwarsa belum diproses | > 10 | Jalankan command |
| Error 500 | > 1% | Investigasi |
| `book_copy_events` tidak bertambah saat ada pinjaman | 0 | **Kritis** — observer/service rusak |
| Disk usage | > 80% | Bersihkan/expand |
| Backup terakhir | > 24 jam | Periksa job backup |

---

## 9. Kebutuhan Operasional Baru

| # | Kebutuhan | Alasan |
|---|---|---|
| O-01 | Cron `schedule:run` aktif | 4 command baru |
| O-02 | Akses ke printer A4 untuk staff | Cetak label |
| O-03 | Stok kertas stiker | Operasional fisik |
| O-04 | Scanner USB (opsional) | Mempercepat scan di meja |
| O-05 | SOP penempelan stiker | Mencegah label tertukar |
| O-06 | SOP stock opname | Mencegah panik saat banyak "tidak ditemukan" |
| O-07 | SOP retire eksemplar | Mencegah penghapusan data nyata |

### 9.1 SOP minimum yang harus ditulis (non-teknis)

| # | SOP | Isi |
|---|---|---|
| S-01 | Registrasi eksemplar baru | Terima buku → input → cetak label → tempel → tandai applied |
| S-02 | Peminjaman di meja | Scan kartu → scan buku → proses → serahkan |
| S-03 | Pengembalian | Scan buku → periksa kondisi → konfirmasi → taruh di rak |
| S-04 | Stock opname | Buka sesi → scan rak per rak → selesaikan → tindak lanjut |
| S-05 | Kerusakan | Buka kasus → perbaiki → tutup → kembalikan ke rak |
| S-06 | Kehilangan | Verifikasi 2 sesi → lapor admin → admin tandai lost |

---

## 10. Pelatihan

| Peran | Materi | Durasi |
|---|---|---|
| Staff sirkulasi | S-02, S-03, scan center | 1 jam |
| Staff koleksi | S-01, S-04, S-05 | 2 jam |
| Admin | S-06, retire, laporan, audit | 1 jam |

Titik paling rawan kesalahan manusia:

1. Lupa menandai `label_status = applied` → buku tidak bisa dipinjam.
2. Menandai `lost` saat inspeksi karena tidak menemukan buku yang sedang dipinjam.
3. Mengisi denda kerusakan tanpa bukti.
4. Retire eksemplar yang sebenarnya hanya salah rak.

---

## 11. Biaya Operasional Tambahan

| Item | Perkiraan | Catatan |
|---|---|---|
| Kertas stiker A4 (10 label/lembar) | Rp 5.000–15.000/lembar | 10.000 eksemplar = 1.000 lembar |
| Tinta printer | Rp 300.000–600.000 | Tergantung printer |
| Scanner USB | Rp 250.000–600.000 | Opsional |
| Storage tambahan | ~1 GB/tahun | Kecil |
| Waktu penempelan stiker | ~30 detik/buku | 10.000 buku ≈ 83 jam kerja |

> Penempelan stiker adalah **biaya terbesar** dan bersifat satu kali. Ini harus dianggarkan sebagai proyek, bukan operasional rutin.

---

## 12. Risiko Operasional

| # | Risiko | Kemungkinan | Dampak | Mitigasi |
|---|---|---|---|---|
| RO-01 | Scheduler mati | sedang | tinggi | Health check + alert |
| RO-02 | Staf lupa menandai label applied | **tinggi** | sedang | Laporan "belum berlabel" + pengingat |
| RO-03 | Timezone UTC menggeser tanggal | **tinggi** | sedang | §1 |
| RO-04 | Stiker salah tempel | sedang | tinggi | SOP + event `label_mismatch` |
| RO-05 | Disk penuh | rendah | sedang | Monitoring + retensi |
| RO-06 | Backup tidak teruji | sedang | tinggi | Uji restore bulanan |
| RO-07 | Staff menandai lost terlalu cepat | sedang | tinggi | Guard 2 sesi + verifikasi admin |
| RO-08 | Printer tidak tersedia | sedang | rendah | Cetak ditunda; buku tetap bisa dipinjam setelah label ditempel |
| RO-09 | Rollback setelah data manual masuk | rendah | tinggi | Feature flag + backup |
| RO-10 | Pelatihan tidak dilakukan | sedang | tinggi | SOP + sesi wajib |

---

## 13. Yang Tidak Dibutuhkan

| Item | Alasan |
|---|---|
| Redis / memcached | Cache stok di kolom DB cukup |
| Queue worker tambahan | Notifikasi sudah punya pola; transisi harus sinkron |
| Read replica | Skala kecil |
| Container orchestration | Deployment tunggal |
| Monitoring berbayar | Health check + log cukup |
