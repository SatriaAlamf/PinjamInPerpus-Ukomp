# 30 — Bukti: Notifikasi Staf Retire & Jadwal `copies:verify`

**Tanggal:** 2026-01-27
**Test:** `StaffNotificationTest` (4 tes, 14 assertion)
**Suite backend:** 342 passed, 1 skipped, 1159 assertions · Web typecheck & build bersih

---

## 1. Notifikasi staf (D-03)

Sebelumnya aplikasi hanya punya notifikasi untuk anggota. Sekarang ada jalur notifikasi internal staf.

| Komponen | Isi |
|---|---|
| Migrasi | `2026_12_01_000009_create_staff_notifications_table.php` — `user_id`, `type`, `title`, `message`, `data` JSON, `read_at`, index `(user_id, read_at)` dan `(type, created_at)` |
| Model | `App\Models\StaffNotification` (+ scope `unread`, `markRead`) |
| Service | `App\Services\Notifications\StaffNotifier::copyRetired()` — penerima `admin` + `book_manager` aktif |
| Hook | `CopyStatusService` setelah event `RETIRED` (dalam transaksi yang sama) |
| Endpoint | `GET /staff-notifications`, `POST /staff-notifications/{id}/read`, `POST /staff-notifications/read-all` (permission `copies.view`) |
| Web | Ikon lonceng + badge jumlah belum dibaca di bagian atas `CopiesView`, panel daftar dengan "Tandai semua dibaca" |

Isi pesan: kode eksemplar, judul, alasan retire (dipotong 160 karakter), aktor role, plus `copy_id`/`book_id` di `data`.

Uji: retire oleh admin menghasilkan 1 notifikasi untuk admin dan 1 untuk book_manager, **tidak** untuk kasir; daftar & tandai dibaca menurunkan `unread_count` ke 0; notifikasi milik orang lain → 403; anggota → 403.

## 2. Jadwal `copies:verify`

`routes/console.php`:

```
0 2 * * *  php artisan copies:verify
```

Berjalan harian 02:00, `withoutOverlapping`, `onOneServer`, exit code 1 bila ada temuan V-1..V-5/D-1..D-3.

Jadwal aktif sekarang:

```
0  7 * * *    notifications:borrowing-reminders
30 1 * * *    requests:cancel-stale
0  2 * * *    copies:verify
0  3 1 * *    copies:purge-evidence
```

## 3. Catatan operasional

1. Migrasi `staff_notifications` **belum dijalankan** di database aplikasi (`pinjaminperpus`); dijalankan saat deploy/cutover bersama 8 migrasi F1 sebelumnya.
2. Notifikasi tidak dikirim via email/WhatsApp; hanya in-app (bell). Bila perlu kanal lain, tinggal menambah channel di `StaffNotifier`.
3. Belum ada halaman riwayat notifikasi penuh; panel menampilkan 20 terakhir dan tidak berpaginasi.
4. Retire yang gagal (mis. 409) tidak membuat notifikasi karena hook berada setelah event tersimpan.

## 4. Verifikasi

| Cek | Hasil |
|---|---|
| `StaffNotificationTest` | 4 passed (14 assertions) |
| `php artisan schedule:list` | 4 job termasuk `copies:verify` |
| Suite backend | 342 passed, 1 skipped, 1159 assertions |
| Web typecheck / build | bersih / sukses |
