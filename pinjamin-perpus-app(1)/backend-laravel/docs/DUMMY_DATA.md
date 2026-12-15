# Data Dummy PinjamIn Perpus

Seeder ekosistem dummy untuk pengujian lokal: 8 guest, 20 member, koleksi
pribadi, reading list, rating, komentar bertingkat, follow, peminjaman fisik,
denda, laporan moderasi, dan notifikasi.

## Penanda data dummy

Semua akun dummy memakai domain email:

```
@dummy.example.com
```

Hanya akun dengan domain itu yang dibuat/dihapus oleh seeder. Data pengguna
asli (admin, petugas, staff, member asli) **tidak pernah disentuh**.

Password seluruh akun dummy: `DummyPass123!`

Email diverifikasi lewat `OtpService` (baris `otp_codes` benar-benar dibuat
lalu diverifikasi), bukan dengan menulis `email_verified_at` secara paksa.

## Perintah

```bash
# Buat / buat ulang seluruh data dummy (idempoten: purge dulu, lalu seed)
php artisan dummy:seed

# Verifikasi jumlah + integritas relasi
php artisan dummy:verify

# Hapus HANYA data dummy
php artisan dummy:purge --force
```

`dummy:seed` menolak berjalan bila `APP_ENV=production`.
Seeder juga dapat dijalankan langsung:

```bash
php artisan db:seed --class="Database\\Seeders\\Dummy\\DummyDataSeeder"
```

## Struktur seeder

| File | Isi |
| --- | --- |
| `database/seeders/Dummy/DummyDataSeeder.php` | Master seeder + `purge()` |
| `database/seeders/Dummy/DummyPersonas.php` | Persona, nama, bio, password, domain email |
| `database/seeders/Dummy/DummyUserSeeder.php` | 8 guest + 20 member, OTP, profil, privasi, pengajuan member |
| `database/seeders/Dummy/DummyLoanSeeder.php` | Peminjaman selesai/aktif/terlambat, perpanjangan, pending, denda |
| `database/seeders/Dummy/DummyCollectionSeeder.php` | Rak baca, favorit, reading list + isi |
| `database/seeders/Dummy/DummySocialSeeder.php` | Rating, komentar, balasan, like |
| `database/seeders/Dummy/DummyFollowSeeder.php` | Jaringan follow/follower + permintaan follow |
| `database/seeders/Dummy/DummyReportSeeder.php` | Laporan konten + aksi moderasi |
| `database/seeders/Dummy/DummyActivitySeeder.php` | Notifikasi transaksi, statistik profil, last active |
| `database/seeders/Dummy/Concerns/UsesDummyData.php` | Helper bersama |

## Persona pembaca (20 member)

Persona dipilih berbobot dari `DummyPersonas::MEMBER_COMPOSITION` (total bobot
100, diskalakan ke 20 akun) dan ditentukan deterministik dari email, sehingga
komposisi tiap seed konsisten tetapi tidak memaksa setiap persona muncul.

| Persona | Bobot | Kecenderungan |
| --- | --- | --- |
| novelis | 9 | novel populer, Fiksi/Sastra |
| thriller | 8 | misteri, plot twist |
| romantis | 8 | romance |
| selfhelp | 9 | self-improvement, bisnis |
| sejarawan | 8 | sejarah, biografi |
| teknolog | 8 | teknologi, sains |
| akademisi | 8 | referensi, pendidikan |
| santai | 9 | aktivitas rendah |
| reviewer | 8 | rajin rating + komentar |
| kolektor | 7 | banyak menyimpan, sedikit komentar |
| kurator | 6 | banyak reading list |
| sosialita | 6 | banyak follow |
| diskusionis | 6 | aktif berdiskusi |
| pasif | 0 | — (persona tersedia, komposisi 0) |

Persona ditentukan deterministik dari alamat email (`crc32`), sehingga seeder
sosial/koleksi/follow konsisten dengan profil yang dibuat.

## Akun contoh

Cari akun sesuai kebutuhan:

```bash
mysql -u root pinjaminperpus -e "
SELECT u.email, p.username, p.followers_count, p.books_read_count
FROM users u JOIN user_profiles p ON p.user_id = u.id
WHERE u.email LIKE '%@dummy.example.com'
ORDER BY p.followers_count DESC LIMIT 5;"
```

Login API:

```bash
curl -X POST http://127.0.0.1:8000/api/auth/login \
  -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"email":"<email-dummy>","password":"DummyPass123!"}'
```

Guest dummy tidak memiliki baris `members`, sehingga tetap kena aturan
`EnsureSocialMember` (tidak bisa rating/komentar/pinjam) seperti aplikasi asli.

## Volume data (contoh hasil satu kali seed)

- 8 guest, 20 member, 28 profil, 28 OTP terverifikasi
- ±46 rating (distribusi 1.0–5.0, tidak semuanya sempurna)
- ±31 komentar induk + ±15 balasan, ±120 like
- ±28 reading list (±136 item), ±80 entri rak baca
- ±93 follow + ±2 permintaan follow pending
- Peminjaman: returned ±15, active ±5, overdue ±1, pending ±2, waiting_return 1
- Denda: 5 kasus dengan status paid / partially_paid / unpaid / pending
- Laporan: pending, triaged, resolved, rejected
- 3 member otomatis diblokir karena denda belum lunas (`members.status`),
  sesuai aturan `FineManagementService` — bukan data rusak.

Angka dapat sedikit berbeda setiap kali seed karena tanggal relatif terhadap
waktu berjalan, tetapi struktur dan proporsinya tetap.

## Business logic yang dipakai

- **Loan**: `LoanService` (`createLoan`, `extendLoan`, `returnLoan`) dengan
  `Carbon::setTestNow()` untuk kronologi. Eksemplar fisik (`book_copies`)
  benar-benar terikat; satu eksemplar tidak bisa dipinjam dua kali.
- **Denda**: dibuat otomatis oleh `FineManagementService::generateFromReturn`
  dan manual (`createManualFine`), dibayar lewat `applyManualPayment`.
- **Sosial**: `RatingService`, `CommentService`, `ReadingListService`,
  `ReadingCollectionService`, `FollowService`, `ReportService`,
  `ModerationService` (agregat, counter, dan notifikasi tetap konsisten).
- **Denda/laporan** tidak mengurangi data asli dan tidak mengubah middleware.

## Integritas yang diperiksa `dummy:verify`

- keunikan email/username, profil 1:1, guest tanpa baris member
- `items_count`, `replies_count`, `liked_count`, `followers_count`
- konsistensi eksemplar `on_loan` ↔ peminjaman aktif
- eksemplar `available` tidak sedang dipinjam
- agregat rating buku, subtotal denda, notifikasi tanpa pemilik

## Pembersihan

`dummy:purge` menghapus:

1. aksi & kasus moderasi milik dummy,
2. laporan konten dummy,
3. notifikasi/device token/token akses/sesi milik dummy,
4. akun dummy (cascade ke member, guest, komentar, rating, koleksi,
   reading list, follow, peminjaman, denda, OTP, profil),
5. lalu menghitung ulang agregat rating buku yang terdampak.

Tidak ada `migrate:fresh`, `db:wipe`, atau truncate tabel produksi.

## Catatan

- Avatar dummy tidak berupa file gambar (kolom `photo`/`avatar_path` kosong),
  sehingga aplikasi menampilkan avatar default.
- Beberapa akun sengaja `suspended`/`blocked` dan beberapa member punya denda
  belum lunas, agar alur penolakan login/pinjam ikut teruji.
- Seeder ini tidak dipanggil dari `DatabaseSeeder` produksi; jalankan manual.
