# 27 — Bukti: Unggah Foto Bukti & Koreksi Manual Admin

**Tanggal:** 2026-01-27
**Test:** `CopyEvidenceUploadTest` (5), `CopyOverrideTest` (4) · Suite backend 329 passed (setelah perbaikan test legacy)
**Web:** typecheck & build bersih · **Android:** tidak berubah pada sesi ini

---

## 1. Unggah foto bukti (N-14, N-15, N-36)

`POST /api/copies/evidence` · permission `copies.status.update`

| Validasi | Aturan |
|---|---|
| Berkas | wajib, gambar JPG/JPEG/PNG/WEBP |
| Ukuran | maksimum 2048 KB |
| Penyimpanan | disk `public`, folder `evidence/copies/YYYY/MM`, nama `<ULID>.<ext>` |
| Respons | `path`, `url`, `mime`, `size`, `label` |
| Otorisasi | kasir/admin; anggota `403`; tamu `401` |

Endpoint check-in/pemeliharaan tetap menerima daftar **path** (aditif), jadi APK/kontrak lama tidak berubah.

Web (`TransactionsView.vue`): modal check-in kini memakai `<input type="file" multiple>`; berkas diunggah lebih dulu, path hasil unggah ditampilkan dan dikirim bersama `photos`. Tombol proses menunggu unggahan selesai. Teks lama "unggah berkas belum tersedia" dihapus.

Uji: unggah JPG berhasil (path tersimpan), `shell.php` ditolak, 3 MB ditolak, anggota 403, tamu 401.

## 2. Koreksi manual admin / override (N-24)

`POST /api/copies/{copy}/override` · permission `copies.override` (admin-only)

| Field | Aturan |
|---|---|
| `to_status` | enum `CopyStatus` (`reserved` bukan enum → 422) |
| `condition` | opsional, enum `CopyCondition` |
| `reason` | wajib, 10–255 karakter |
| `confirm_code` | wajib, harus sama dengan `copy_code` (konfirmasi ketik ulang) |

Efek: `CopyStatusService::apply('manual_correction')` → event `manual_correction` + audit; `CONFIRMATION_MISMATCH` 422 bila kode salah; kasir & book_manager 403.

Web (`CopyDetailView.vue`): tombol **Koreksi Manual (Admin)** hanya untuk pemegang `copies.override`, dengan modal status tujuan, kondisi, alasan, dan ketik ulang kode eksemplar.

## 3. Keputusan kontrak `DOUBLE_RETURN`

Sebelumnya check-in kedua menghasilkan `422 "Buku ini tidak dalam status dipinjam."` (ambigu). Kini:

| Kondisi | Respons |
|---|---|
| Transaksi sudah `returned` | **409** `errors.code = DOUBLE_RETURN` |
| Transaksi lain yang tidak aktif (mis. `cancelled`) | tetap 422 dengan pesan status |

Alasan: aplikasi klien perlu membedakan "sudah dikembalikan" dari kesalahan validasi biasa. Kontrak lama tidak berubah untuk kasus selain double return. Test legacy `test_double_return_is_rejected`, `CopyConcurrencyTest`, dan N-04 diperbarui.

## 4. Batasan

1. Foto belum divisualkan di UI (hanya path); belum ada galeri/penghapusan.
2. Belum ada pemindaian antivirus/EXIF stripping; hanya validasi MIME+ukuran.
3. Job retensi 1095 hari (D-05) belum ada; foto akan menumpuk.
4. `override` belum menangani transisi ke `retired` (tetap lewat aksi `retire` dengan alasan ≥30).
5. Android belum bisa mengunggah foto bukti.
