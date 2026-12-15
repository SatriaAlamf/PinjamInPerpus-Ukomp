# 08 — Security, Integration, and Reliability
## Book Copy Management — PinjamIn Perpus

> Fokus: apa yang **bisa disalahgunakan**, apa yang **harus tetap konsisten** antar-klien, dan bagaimana sistem **tetap dapat dipulihkan**.

---

## 1. Model Keamanan

### 1.1 Permukaan serangan baru

| Permukaan | Risiko | Kontrol |
|---|---|---|
| Endpoint scan/resolve | enumerasi kode, scraping katalog | rate limit, respons minimal, autentikasi staff |
| Endpoint bulk registrasi | pembuatan massal tidak sah | permission `copies.create`, maks 100, audit, rate limit 10/menit |
| Retire/override | penghapusan koleksi tanpa jejak | admin-only, alasan wajib, konfirmasi ketik kode, audit |
| Upload foto kondisi | malware, path traversal, PII | validasi MIME, ukuran, nama file UUID, storage privat |
| Label printing | kebocoran daftar kode | permission `copies.label.print`, maks 50/cetak |
| QR palsu | aksi pada unit salah | verifikasi DB + state guard |
| Mobile resolver | akses data internal | whitelist field publik, tanpa daftar unit |
| Idempotency key | replay checkout | unique (key, copy), payload hash |

### 1.2 QR bukan autentikasi

**Aturan SEC-01.** Memindai QR tidak memberi hak apa pun. Setiap endpoint setelah resolve memeriksa:
1. `auth:sanctum` + `staff-only` (staff) atau `auth:sanctum` + `active-member` (mobile);
2. permission (`copies.*`, `borrowings.*`);
3. state unit (`available`/`on_loan`);
4. kepemilikan transaksi (mobile).

**Aturan SEC-02.** Payload QR tidak memuat token, password, atau data pribadi. Tidak ada endpoint yang menerima kredensial dari QR.

### 1.3 Masalah keamanan yang sudah ada dan wajib diperbaiki

| ID | Temuan | Lokasi | Tindakan di fase ini |
|---|---|---|---|
| SEC-A1 | `ScanMode.LOGIN` memindai QR kartu yang berisi password | `QRScannerScreen.kt:28`, `Navigation.kt:213` | **hapus** pada rilis Android pertama setelah backend siap |
| SEC-A2 | Simulasi "modal tambah peminjaman" di web memakai member & book ID arbitrer | `TransactionsView.vue` | tidak diubah; catat sebagai utang teknis (di luar scope) |
| SEC-A3 | `BookController::store` memakai `$request->all()` | `BookController.php:86` | perbaiki saat menyentuh file (whitelist `validated()`), bukan bagian eksemplar |
| SEC-A4 | `scan-return` memilih transaksi aktif pertama | `BorrowingController.php:587` | diperbaiki oleh §04 §7.6 |
| SEC-A5 | Tidak ada rate limit pada endpoint scan | `routes/api.php` | tambah `throttle:scan` |

---

## 2. Authentication & Authorization

| Lapis | Mekanisme | Catatan |
|---|---|---|
| Staff login | Sanctum token via `/auth/login` | existing |
| Mobile login | Sanctum + OTP/Google | existing |
| Staff route | `auth:sanctum` + `staff-only` + `permission:*` | existing |
| Mobile route | `auth:sanctum` + `active-member` | existing |
| Domain guard | service memeriksa transisi & ownership | **baru** |
| Admin-only | `is_admin_only` pada 6 permission copies | baru |

**Aturan AUTH-01.** UI menyembunyikan aksi tanpa izin, tetapi backend tetap menolak.
**Aturan AUTH-02.** Pesan 403 tidak menyebut data yang ada ("Akses ditolak", bukan "Eksemplar milik rak lain").
**Aturan AUTH-03.** Mobile tidak boleh mengakses endpoint staff (dijaga `staff-only`).

### 2.1 Matriks aksi yang memerlukan perlindungan tambahan

| Aksi | Konfirmasi | Alasan wajib | Bukti foto | Persetujuan admin | Audit log |
|---|---|---|---|---|---|
| Registrasi eksemplar | — | — | — | — | ✅ |
| Ubah kondisi (turun) | ✅ (dialog) | ✅ | **wajib bila `poor`/`damaged`** | — | ✅ |
| Kirim ke pemeliharaan | ✅ | ✅ | wajib untuk `moderate`/`severe` | — | ✅ |
| Lapor hilang | ✅ | ✅ + berita acara | **tidak ada foto buku** (ADR-020) | — | ✅ |
| Tandai ditemukan | ✅ | opsional | disarankan | — | ✅ |
| Retire | ✅ ketik kode | ✅ ≥30 char | — | notifikasi ke admin | ✅ |
| Override status | ✅ | ✅ | — | ✅ (admin) | ✅ |
| Koreksi stok | ✅ | ✅ | — | ✅ (admin) | ✅ |
| Cetak ulang label | — | ✅ (alasan) | — | — | ✅ |
| Selesaikan sesi inspeksi | ✅ | — | wajib bila ada `damaged` | — | ✅ |

**Aturan SEC-03.** Foto wajib divalidasi di server, bukan hanya di UI (`EVIDENCE_PHOTO_REQUIRED`).
**Aturan SEC-04.** Retire oleh `book_manager` mengirim notifikasi ke semua admin dan tercatat di laporan bulanan.

---

## 3. Validasi & Input

| Risiko | Kontrol |
|---|---|
| Mass assignment | `$guarded` untuk identitas (`id`, `ulid`, `copy_code`, `copy_seq`, `book_id`); `$fillable` untuk sisanya |
| SQL injection | Eloquent/parameter binding; tidak ada `DB::raw` dengan input pengguna |
| XSS | Vue escaping default; jangan `v-html` untuk judul/kode/catatan; sanitasi catatan di server (strip tag) |
| Path traversal | upload disimpan dengan nama UUID; tidak ada input path dari klien |
| IDOR | `book_copy_id` divalidasi terhadap `book_id` pada checkout; mobile memeriksa `member_id` |
| CSV injection | ekspor CSV mem-prefix `'` pada nilai berawalan `=`, `+`, `-`, `@` |
| Denial of service | maks 100 bulk, 50 label, 10 item checkout, 90 hari rentang audit |
| Replay | idempotency key + unique constraint |
| Duplicate scan | debounce klien + unique/upsert server |

**Aturan VAL-01.** Semua input string dinormalisasi (`trim`) dan dibatasi panjangnya.
**Aturan VAL-02.** `copy_code` divalidasi case-insensitive lalu disimpan uppercase.

### 3.1 Keamanan permintaan anggota (ADR-019)

| Risiko | Kontrol |
|---|---|
| Anggota mengajukan untuk orang lain | `member_id` diambil dari token; input `member_id` diabaikan/ditolak |
| Anggota mengajukan permintaan massal | maks 3 permintaan aktif; satu per judul |
| Anggota mengharapkan eksemplar tertentu terkunci | UI menjelaskan bahwa permintaan **bukan reservasi**; eksemplar dipilih staff saat serah terima |
| Anggota mengubah status/kondisi | tidak ada endpoint mobile yang menulis field tersebut |
| Anggota melihat data orang lain | eligibility hanya mengembalikan data publik + `active_borrowing_id` milik sendiri |
| Spam scan/permintaan | rate limit 10/menit (request), 30/menit (eligibility) |
| Permintaan menggantung menumpuk | job `CancelStaleBorrowRequests` harian (pending > 7 hari) |
| Auto-approve tidak sengaja | permintaan tetap `pending`; hanya `borrowings.approve` (staff) yang mengaktifkan |

---

## 4. CSRF, CORS, Rate Limiting

| Item | Nilai |
|---|---|
| CSRF | API berbasis token (Sanctum), tidak ada cookie session → tidak relevan untuk `/api` |
| CORS | hanya origin Staff Web (env `SANCTUM_STATEFUL_DOMAINS`/`CORS_ALLOWED_ORIGINS`) |
| Rate limit login | `throttle:auth-login` (existing) |
| Rate limit scan | **baru** `throttle:scan` → 120/menit staff, 60/menit member |
| Rate limit lookup tak dikenal | 30/menit/IP |
| Rate limit bulk registrasi | 10/menit/staff |
| Rate limit label preview | 20/menit/staff |

---

## 5. Privasi Data

| Data | Klasifikasi | Akses |
|---|---|---|
| Judul, penulis, cover, ketersediaan | publik | mobile tanpa login |
| `copy_code` | internal-operasional | staff; anggota hanya miliknya |
| Lokasi rak | publik-lite | mobile (kode+nama+jumlah) |
| Kondisi per unit | internal | staff |
| Catatan staff | internal | staff |
| Foto kondisi | internal | staff (signed URL) |
| Riwayat peminjaman | pribadi | anggota pemilik + staff |
| Denda | pribadi | anggota + staff dengan `fines.view` |
| Audit log | internal | admin |

**Aturan PRV-01.** Tidak ada endpoint yang mengembalikan nama anggota pada data eksemplar untuk mobile.
**Aturan PRV-02.** Laporan agregat tidak boleh memuat NIK/telepon anggota tanpa permission.

---

## 6. Integrasi Antar-Komponen

### 6.1 Kontrak integrasi

| Integrasi | Arab | Kontrak | Kegagalan |
|---|---|---|---|
| Staff Web → API | request/response JSON | envelope `{success,message,data}` | toast + retry; token expired → login |
| Android → API | JSON | field aditif, nullable | fallback ke field lama |
| API → MySQL | transaksi | lock urut `members → books → copies → borrowings` | rollback, retry 2x |
| API → storage foto | privat | path relatif | aksi tetap tersimpan tanpa foto (jika opsional) |
| API → notifikasi | job queue | `DispatchNotificationJob` | gagal tidak membatalkan transaksi bisnis |
| API → payment gateway | Xendit | existing | tidak berubah |

### 6.2 Aturan konsistensi lintas klien

**Aturan INT-01.** Android dan Staff Web **tidak menghitung** status atau ketersediaan. Semua angka dari API.
**Aturan INT-02.** Satu definisi enum dipakai di backend, web types, dan Android DTO. Perubahan nilai = rilis serentak (aditif lebih dulu).
**Aturan INT-03.** Staff Web dan Android tidak boleh menampilkan "tersedia" bila `circulation_status != available`.
**Aturan INT-04.** Format `copy_code` divalidasi di ketiga tempat dengan regex yang sama.
**Aturan INT-05.** Aplikasi Android lama (tanpa field baru) harus tetap berfungsi; kontrak API hanya aditif pada fase 1.

### 6.3 Sequence: checkout end-to-end

```
Kasir        Staff Web            API                     MySQL
  │ scan copy   │                  │                        │
  ├────────────►│ POST /copies/lookup ────────────────────► │ SELECT copy
  │             │◄──── copy + book + status ───────────────┤
  │ + keranjang │                  │                        │
  ├────────────►│ POST /borrowings/checkout (Idempotency) ─┤
  │             │                  │ BEGIN                  │
  │             │                  │ lock member            │
  │             │                  │ lock book              │
  │             │                  │ select copy FOR UPDATE │
  │             │                  │ insert borrowings      │
  │             │                  │ update copy on_loan    │
  │             │                  │ write event            │
  │             │                  │ recalc stock           │
  │             │                  │ COMMIT                 │
  │             │◄── 201 batch ────┤                        │
  │◄─ struk ────┤                  │                        │
```

---

## 7. Performa

### 7.1 Target desain (bukan hasil pengukuran)

| Operasi | Target p95 | Asumsi |
|---|---|---|
| `GET /copies` (20 baris, 3 filter) | < 250 ms | index `(book_id,status)`, 20k baris |
| `GET /copies/{id}` | < 150 ms | 1 query + relasi |
| `POST /copies/bulk` (50 unit) | < 800 ms | insert chunk 50 + event |
| `POST /borrowings/checkout` (3 item) | < 400 ms | lock 3 baris |
| `POST /borrowings/{id}/checkin` | < 500 ms | termasuk denda |
| `GET /copies/{id}/history` | < 200 ms | index `(copy_id, created_at)` |
| `POST /inspection-sessions/{id}/scan` | < 200 ms | upsert |
| `GET /mobile/catalog/books/{id}` | < 200 ms | agregat 1 subquery |
| `GET /copies/reconciliation` | < 2 s | agregat seluruh judul |

### 7.2 Sumber risiko & mitigasi

| Risiko | Mitigasi |
|---|---|
| N+1 daftar | eager load `book:id,title,cover`, `location:id,code,name` |
| Agregat katalog berulang | subquery agregat + cache 60 detik (opsional) |
| Riwayat besar | paginasi 50 + index |
| Statistik mahal | satu agregat `GROUP BY status`, cache 5 menit |
| Bulk 100 | chunk insert, event chunk |
| Lock contention | urutan lock tetap + `SKIP LOCKED` |
| Transaksi panjang | jangan panggil FCM/HTTP di dalam transaksi (queue setelah commit) |
| DataTable client-side | batasi 200 baris + arahkan ke filter |

### 7.3 Caching

| Data | Cache | Invalidasi |
|---|---|---|
| `books.stock` | kolom DB (bukan cache memori) | observer |
| Statistik eksemplar | cache 5 menit | saat ada mutasi copy (tag `copies`) |
| Katalog mobile | cache 60 detik (opsional) | saat stok berubah |
| Permission user | sudah di-cache oleh auth | saat role berubah |

**Aturan PF-01.** Jangan cache status eksemplar individual; risiko salah tampil terlalu tinggi.

### 7.4 Antrian & job

| Job | Frekuensi | Dampak bila gagal |
|---|---|---|
| `CancelStaleBorrowRequests` | harian | permintaan `pending` > 7 hari tidak dibersihkan |
| `DetectMissingCopies` | harian | flag investigasi tertunda |
| `SyncBookStockCache` | manual/harian | cache drift terdeteksi rekonsiliasi |
| `copies:purge-photos` | bulanan | storage membesar |
| Notifikasi | event-driven | tidak memblokir transaksi (queued) |

**Aturan PF-02.** Job harus idempoten dan dapat dijalankan ulang.

---

## 8. Logging, Monitoring, Observability

### 8.1 Yang dicatat

| Kejadian | Tujuan | Retensi |
|---|---|---|
| `transaction_audit_logs` (aksi eksemplar) | audit bisnis | permanen |
| `book_copy_events` | riwayat unit | permanen |
| Scan tidak dikenal / mismatch | keamanan | 90 hari |
| Error 500 | debugging | 30 hari |
| Slow query (> 500 ms) | performa | 14 hari |
| Job gagal | operasional | 30 hari |

### 8.2 Log terstruktur

```
{
  "level":"warning","event":"copy.scan_mismatch","copy_code":"PIP-EX-0007-0003",
  "context":"borrow","actor_id":12,"ip":"10.0.0.5","trace_id":"..."
}
```

**Aturan LOG-01.** Jangan mencatat token, password, NIK, atau isi foto.
**Aturan LOG-02.** Setiap request mutasi punya `trace_id` yang dikembalikan pada error 500.

### 8.3 Metrik yang dipantau

| Metrik | Ambang peringatan |
|---|---|
| p95 checkout | > 800 ms |
| Error rate 5xx | > 1% |
| Double-loan terdeteksi (unique violation) | > 0 (harus nol; jika muncul = bug) |
| Permintaan menggantung > 7 hari | > 50 |
| Drift stok | > 0 pada rekonsiliasi harian |
| Scan gagal (kode tak dikenal) | > 20% dari total scan |
| Storage foto | > 80% kuota |

### 8.4 Dashboard operasional (non-UI baru)

Admin memantau dari `/copies/reconcile` + `/copies/activity`. Tidak membuat dashboard baru terpisah (batasan scope UI).

---

## 9. Backup & Recovery

| Aspek | Kebijakan |
|---|---|
| Backup database | harian penuh + binlog (PITR) |
| Backup file foto | harian inkremental |
| Retensi | 30 hari harian, 12 bulan bulanan |
| Uji restore | setiap 3 bulan di staging |
| RPO | ≤ 24 jam (binlog: ≤ 5 menit) |
| RTO | ≤ 4 jam |
| Backup sebelum migrasi | **wajib** + verifikasi checksum |

**Aturan BR-01.** Sebelum T4 (backfill), lakukan backup penuh dan uji restore ke staging.
**Aturan BR-02.** Rollback data hanya dari backup; tidak ada "undo" parsial pada `book_copy_events`.

---

## 10. Ketahanan & Skenario Gagal

| Skenario | Perilaku sistem | Pemulihan |
|---|---|---|
| API mati saat scan | UI menampilkan error + input manual (tidak menyimpan) | ulangi scan setelah pulih |
| DB mati saat checkout | transaksi rollback; tidak ada item tercatat | ulangi checkout (idempotency key sama) |
| Notifikasi gagal | transaksi tetap sukses | job retry |
| Foto gagal upload | aksi tetap tersimpan tanpa foto (jika opsional) | unggah ulang dari detail |
| Printer mati | label tidak tercetak tetapi `printed` belum ditandai | cetak ulang |
| Kamera tidak tersedia | input manual | — |
| Job pembersihan permintaan mati | antrean `pending` menumpuk | jalankan command manual; tidak mempengaruhi stok |
| Cache stok drift | katalog salah sementara | jalankan `SyncBookStockCache` |

**Aturan RES-01.** Tidak ada aksi yang "setengah tersimpan". Semua mutasi majemuk dalam satu transaksi.
**Aturan RES-02.** Kegagalan komponen non-kritis (notifikasi, foto) tidak membatalkan transaksi kritis (sirkulasi).

---

## 11. Deployment & Konfigurasi

| Variabel | Nilai | Fungsi |
|---|---|---|
| `FEATURE_BOOK_COPIES` | `false` → `true` | menampilkan modul |
| `COPIES_STOCK_SOURCE` | `books` → `copies` | sumber angka katalog |
| `COPIES_ENFORCE_CHECKOUT` | `false` → `true` | wajib pilih eksemplar |
| `COPIES_LABEL_MAX_BATCH` | `50` | batas label/cetak |
| `COPIES_PHOTO_DISK` | `local` | disk privat |
| `COPIES_MEMBER_REQUESTS` | `true` | mengaktifkan permintaan pinjam/kembali/perpanjang dari aplikasi anggota |

**Aturan DEP-01.** Setiap flag dapat dimatikan tanpa deploy ulang.
**Aturan DEP-02.** Migrasi harus dapat dijalankan pada DB dengan data produksi tanpa downtime > 1 menit.

---

## 12. Checklist Keamanan & Keandalan

- [ ] QR tidak memuat data sensitif
- [ ] Semua endpoint eksemplar memakai permission
- [ ] Retire/override: override admin-only; retire 2 role dengan notifikasi
- [ ] Permintaan anggota diverifikasi kepemilikannya di server
- [ ] Tidak ada reservasi; batas 3 permintaan + job pembersihan 7 hari
- [ ] Foto wajib untuk kerusakan; berita acara untuk hilang
- [ ] Rate limit scan & lookup
- [ ] Upload foto: MIME, ukuran, nama UUID, storage privat
- [ ] `copy_code`/`ulid` tidak dapat diubah via API
- [ ] Idempotency checkout teruji
- [ ] Unique `active_copy_id` aktif di produksi
- [ ] Audit untuk semua aksi ireversibel
- [ ] Backup + uji restore sebelum migrasi
- [ ] Job idempoten
- [ ] Monitoring drift stok & double-loan
- [ ] `ScanMode.LOGIN` dihapus dari Android
- [ ] Tidak ada N+1 pada 6 query patokan
