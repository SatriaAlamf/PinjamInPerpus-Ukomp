# CIRCULATION USER FLOWS — Existing vs Target

Dokumen ini merekonstruksi flow yang **benar-benar berjalan** hari ini, lalu
mendefinisikan flow target. Setiap flow menyebut endpoint nyata dan status yang
berubah.

Legenda aktor: **S** = staff, **M** = anggota (mobile), **Sys** = sistem/scheduler.

---

## Bagian 1 — Flow existing (rekonstruksi dari kode)

### EF-01 Peminjaman staff (1 buku)

| Langkah | Aktor | Aksi | Endpoint | State |
|---|---|---|---|---|
| 1 | S | buka `/transactions`, klik "Peminjaman Baru" | `GET /members?status=active&per_page=100`, `GET /books?per_page=100` | — |
| 2 | S | pilih anggota & buku dari dropdown | — | — |
| 3 | — | watcher memicu pratinjau | `GET /borrowings/quote` | — |
| 4 | S | klik simpan (aktif hanya bila `eligible`) | `POST /borrowings` `{auto_confirm:true}` | `borrowings.status='active'` |
| 5 | Sys | notifikasi | `NotificationEventPublisher` | — |

Titik lemah: dropdown 100; tidak ada pencarian di dalam form; 1 buku/transaksi;
tidak ada ringkasan; anggota bukan konteks.

### EF-02 Pengembalian staff

| Langkah | Aktor | Aksi | Endpoint | State |
|---|---|---|---|---|
| 1 | S | buka `/transactions`, tab aktif | `GET /borrowings?status=active,overdue` | — |
| 2 | S | klik "Kembalikan" pada baris | — | — |
| 3 | S | pilih kondisi buku | — | — |
| 4 | S | simpan | `POST /borrowings/{id}/return` | `returned`, `fine_cases` dibuat, `lost`->`stock--` |
| 5 | S | **baru melihat** denda | — | — |

### EF-03 Perpanjangan staff

| Langkah | Aktor | Aksi | Endpoint | State |
|---|---|---|---|---|
| 1 | S | klik "Perpanjang" pada baris | — | — |
| 2 | S | isi hari (default 7) + alasan | — | — |
| 3 | S | simpan | `POST /borrowings/{id}/extend` | `due_date += days`, `extension_requests` approved |

Titik lemah: batas perpanjangan dihitung `count(semua status)`; tanpa pratinjau;
tidak ada cek pengajuan pending.

### EF-04 Pengajuan peminjaman mobile

| Langkah | Aktor | Aksi | Endpoint | State |
|---|---|---|---|---|
| 1 | M | pilih buku di mobile | `POST /mobile/borrowings/request` | `borrowings.status='pending'`, `source='unknown'` |
| 2 | Sys | (tidak ada audit) | — | — |
| 3 | S | buka `/confirmations` tab Peminjaman | `GET /confirmations` | — |
| 4a | S | setujui + kondisi buku | `POST /borrowings/{id}/confirm` | `active` |
| 4b | S | tolak + alasan | `POST /borrowings/{id}/reject` | `cancelled`, alasan -> `notes` |

### EF-05 Pengajuan pengembalian mobile

| Langkah | Aktor | Aksi | Endpoint | State |
|---|---|---|---|---|
| 1 | M | "Kembalikan" di history | `POST /mobile/borrowings/{id}/request-return` | `waiting_return` (tanpa audit) |
| 2 | S | `/confirmations` tab Pengembalian | `GET /confirmations` | — |
| 3a | S | setujui + kondisi | `POST /borrowings/{id}/confirm-return` | `returned` + denda |
| 3b | S | tolak + alasan | `POST /borrowings/{id}/reject-return` | `active`/`overdue`, alasan **menimpa** `notes` |

### EF-06 Pengajuan perpanjangan mobile

| Langkah | Aktor | Aksi | Endpoint | State |
|---|---|---|---|---|
| 1 | M | "Perpanjang" | `POST /mobile/borrowings/{id}/extend` | `extension_requests.status='pending'` |
| 2 | S | `/confirmations` tab Perpanjangan | `GET /confirmations` | — |
| 3a | S | setujui | `POST /extensions/{id}/approve` | `due_date` **ditimpa** `new_due_date` |
| 3b | S | tolak | `POST /extensions/{id}/reject` | `rejected` + `rejection_reason` |

### EF-07 Persetujuan pendaftaran anggota

Langkah: `/confirmations` tab Pendaftaran -> `POST /members/{id}/approve` atau
`/reject`. Tidak ada hubungannya dengan sirkulasi selain berbagi halaman.

---

## Bagian 2 — Titik friksi yang teridentifikasi

| # | Friksi | Flow |
|---|---|---|
| X1 | Staff harus meninggalkan halaman untuk menyelesaikan satu pelayanan | EF-01..EF-06 |
| X2 | Anggota tidak menjadi konteks; anggota dicari ulang di tiap halaman | EF-02, EF-03 |
| X3 | Satu transaksi = satu buku; tidak ada keranjang | EF-01 |
| X4 | Denda baru diketahui setelah pengembalian selesai | EF-02 |
| X5 | Pengajuan perpanjangan tidak menampilkan batas/kelayakan | EF-06 |
| X6 | Persetujuan pendaftaran bercampur dengan transaksi | EF-07 |
| X7 | Tidak ada riwayat keputusan pengajuan | EF-04..EF-06 |
| X8 | Scan pengembalian tidak berkonteks anggota | EF-05 (scan-return) |

---

## Bagian 3 — Flow target

### TF-01 Pelayanan pinjam di meja (UF-01)

```
S buka /circulation?tab=borrow
S cari anggota: "fauzi"                         -> GET /members/search
S pilih anggota                                  -> GET /members/{id} + /members/{id}/borrowings
   [cabang] anggota tidak aktif/diblokir/denda   -> banner + semua tombol disabled
S cari buku "pemrograman" atau scan ISBN/QR     -> GET /books?search= / POST /circulation/scan
S tambah 3 buku ke keranjang
   [cabang] buku stok 0                          -> baris TIDAK TERSEDIA
   [cabang] duplikat judul                       -> info, qty tidak bertambah
S preview validasi otomatis                      -> POST /circulation/loans/preview
S konfirmasi                                     -> ConfirmDialog
                                                 -> POST /circulation/loans
   [cabang] stok berubah                          -> 409 + rollback + baris ditandai
S menerima receipt, cetak, selesai
```

### TF-02 Pelayanan kembali (UF-02)

```
S tab=return
S pilih anggota (konteks wajib)
S melihat pinjaman aktif anggota                -> GET /members/{id}/borrowings?status=active,overdue,waiting_return
S pilih 2 dari 3 buku / scan buku
S set kondisi per buku
S melihat estimasi denda per buku               -> POST /circulation/returns/preview
S konfirmasi                                     -> POST /circulation/returns
   [cabang] baris sudah dikembalikan             -> 409 (rollback seluruh aksi)
S receipt: denda per kasus + tautan /fines?member=id
```

### TF-03 Pelayanan perpanjangan (UF-03)

```
S tab=renew
S pilih anggota
S melihat pinjaman + jumlah perpanjangan terpakai
S pilih buku
   [cabang] ada pengajuan pending               -> arahkan ke tab Pengajuan
   [cabang] batas tercapai                       -> disabled + "2/2"
   [cabang] overdue (BR-27)                      -> disabled + alasan
S pilih durasi (default tipe anggota)
S preview: due_date lama -> baru                 -> POST /circulation/renewals/preview
S konfirmasi                                     -> POST /circulation/renewals
   [cabang] due_date berubah                     -> 409
S receipt
```

### TF-04 Konfirmasi pengajuan pinjam (UF-04)

```
S klik badge Pengajuan (3) atau tab=requests
S filter: jenis=Peminjaman, status=Menunggu
S pilih pengajuan                                -> GET /circulation/requests/borrow/{id}
S melihat validasi terkini (stok/kuota/denda)
   [cabang] tidak layak                          -> tombol Setujui disabled + alasan
S Setujui (pilih kondisi buku)                   -> POST /circulation/requests/borrow/{id}/approve
   [cabang] stok berubah / sudah diproses        -> 409 + refresh daftar
S atau Tolak (kategori + catatan)                -> POST /.../reject
```

### TF-05 Konfirmasi pengajuan kembali (UF-05)

```
S tab=requests, filter=Pengembalian
S buka detail -> cek fisik buku di meja
   [cabang] buku tidak diterima                  -> Tolak + alasan (status kembali aktif/overdue)
   [cabang] sudah diproses staff lain            -> 409
S Setujui + kondisi buku                         -> POST /.../return/{id}/approve
S receipt denda
```

### TF-06 Konfirmasi pengajuan perpanjangan (UF-06)

```
S tab=requests, filter=Perpanjangan
S buka detail
   [cabang] due_date sudah berubah               -> tombol disabled + "jatuh tempo berubah"
   [cabang] batas tercapai                       -> disabled + "batas 2/2"
S Setujui (opsional sesuaikan hari)              -> POST /.../renewal/{id}/approve
S atau Tolak + alasan                            -> POST /.../renewal/{id}/reject
```

### TF-07 Riwayat (UF-08)

```
S tab=history
S filter: jenis, status, sumber (Meja/Mobile), petugas, rentang tanggal
   -> GET /circulation/history
S lihat kanal transaksi (badge Meja/Mobile)
S export (opsional, fase lanjut)
```

### TF-08 Konflik stok (UF-09)

```
S menekan Simpan
   -> 409 { code: "stock_changed", items: [...] }
S melihat baris yang gagal + pesan
S memperbarui keranjang (hapus/ganti buku)
S mencoba lagi
(transaksi tidak pernah setengah tersimpan)
```

### TF-09 Anggota tanpa akun (UF-10)

```
S menerima anggota walk-in
S daftarkan lewat Manajemen Member (NIK wajib, akun opsional)
S layani di Sirkulasi seperti anggota biasa
```

---

## Bagian 4 — Matriks flow vs mode Sirkulasi

| Flow | Peminjaman | Pengembalian | Perpanjangan | Pengajuan | Riwayat |
|---|---|---|---|---|---|
| TF-01 | ✅ | | | | |
| TF-02 | | ✅ | | | |
| TF-03 | | | ✅ | | |
| TF-04 | | | | ✅ | |
| TF-05 | | (aksi langsung saat melayani) | | ✅ | |
| TF-06 | | | | ✅ | |
| TF-07 | | | | | ✅ |
| TF-08 | ✅ | ✅ | ✅ | | |
| TF-09 | ✅ | ✅ | ✅ | | |

Catatan TF-05: pengajuan pengembalian dapat diproses dari **dua sudut pandang**
yang memanggil aksi yang sama — dari mode Pengembalian (saat melayani anggota
tersebut) dan dari mode Pengajuan (antrean). Tidak ada duplikasi aturan karena
keduanya menuju endpoint approval yang sama.

---

## Bagian 5 — Flow yang sengaja tidak dibuat

| Flow | Alasan |
|---|---|
| Reservasi/antrean buku | tidak ada tabel & kebijakan |
| Peminjaman antar-anggota (transfer) | tidak ada konsep |
| Penggantian eksemplar rusak | butuh sistem eksemplar |
| Edit transaksi selesai | butuh prosedur audit khusus (D-14) |
| Pembatalan pengembalian setelah `returned` | tidak ada kebijakan; memerlukan revert stok + denda |
