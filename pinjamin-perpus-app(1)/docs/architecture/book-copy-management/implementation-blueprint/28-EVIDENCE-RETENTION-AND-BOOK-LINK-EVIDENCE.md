# 28 — Bukti: Retensi Foto Bukti (D-05) & Tautan Eksemplar per Judul

**Tanggal:** 2026-01-27
**Test:** `PurgeCopyEvidenceTest` (4 tes, 9 assertion)
**Suite backend:** 333 passed, 1 skipped, 1138 assertions · Web typecheck & build bersih

---

## 1. Job retensi foto bukti

`app/Console/Commands/PurgeCopyEvidence.php`

| Aspek | Isi |
|---|---|
| Signature | `copies:purge-evidence {--days=1095} {--dry-run} {--limit=0}` |
| Cakupan | semua berkas di disk `public` folder `evidence/copies` |
| Seleksi | `lastModified <= now() - days` |
| Aksi | hapus berkas fisik; hitung jumlah + ukuran KB |
| Jadwal | `monthlyOn(1, '03:00')`, `withoutOverlapping`, `onOneServer` |

`php artisan schedule:list`:

```
0 3 1 * *  php artisan copies:purge-evidence   Next Due: 5 days from now
```

Uji: berkas 1200/1100 hari terhapus, berkas 10 hari tetap; `--dry-run` tidak menghapus; `--days=30 --limit=1` menghormati batas; folder tidak ada → sukses tanpa error.

**Konsekuensi yang disengaja:** path foto di database (event, pemeliharaan, inspeksi) **tidak** dihapus agar jejak audit utuh. Setelah retensi lewat, UI yang menampilkan foto akan menemukan berkas hilang. Karena saat ini UI hanya menampilkan path (belum galeri), belum ada gambaran rusak yang terlihat pengguna.

## 2. Tautan "Eksemplar per judul"

`BooksView.vue` — tombol ikon `Library` pada kolom aksi (hanya pemegang `copies.view`):

```
router.push({ path: '/copies', query: { book_id: row.id } })
```

`CopiesView.vue` kini membaca `?book_id=`:

- mengirim `book_id` ke `/api/copies` (filter sudah ada di backend),
- menampilkan banner "Menampilkan eksemplar untuk: <judul>" dengan tombol **Tampilkan semua** yang membersihkan query,
- Kembali ke daftar penuh tanpa reload halaman.

Verifikasi: `npm run typecheck` dan `npm run build` bersih. Perilaku klik belum diuji di browser.

## 3. Batasan

1. Banner memakai judul dari baris pertama hasil; bila filter tidak menghasilkan baris, tampil `Judul #id`.
2. `book_id` tidak divalidasi di UI (ID asal akan menghasilkan daftar kosong).
3. Purge belum memindahkan berkas ke arsip dingin; langsung dihapus.
4. Belum ada laporan berapa banyak path database yang menunjuk berkas terhapus.
