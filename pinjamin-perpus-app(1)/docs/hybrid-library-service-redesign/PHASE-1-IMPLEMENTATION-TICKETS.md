# PHASE 1 — Implementation Tickets

Tiket pelaksanaan **Phase 1 (Circulation foundation)** dari
[CIRCULATION-IMPLEMENTATION-ROADMAP.md](./CIRCULATION-IMPLEMENTATION-ROADMAP.md).
Phase 1 **tidak menyentuh UI web** — tujuannya menjadikan `LoanService` benar-benar
satu-satunya sumber aturan sirkulasi, sehingga Phase 2–4 dibangun di atas fondasi
yang konsisten.

Dokumen ini **rencana kerja**, bukan hasil pekerjaan. Belum ada kode diubah.

| Field | Nilai |
|---|---|
| Tanggal | 2026-11-22 |
| Keputusan yang dipakai | D-05(a), D-06(a), D-08(a), D-03(c), D-09(b) — lihat [DECISIONS.md](./DECISIONS.md) |
| Estimasi total | 10–12 hari (1 backend) |
| Gate masuk | semua item §1 (pre-flight) hijau |

---

## 1. Pre-flight — hal yang bisa menggagalkan implementasi

Semua butir di bawah **diverifikasi langsung dari source code** (bukan asumsi),
lengkap dengan file dan baris. Tujuannya: tidak ada kejutan di tengah Phase 1.

| # | Tingkat | Ringkas |
|---|---|---|
| G-01 | 🔴 **BLOKIR** | `status='overdue'` tidak pernah diperbarui otomatis → D-05(a) bocor |
| G-02 | 🔴 **BLOKIR** | Kuota perpanjangan menghitung **semua** status pengajuan |
| G-03 | 🔴 **BLOKIR** | Dua definisi stok; salah satunya dipakai sebagai **dasar keputusan** di mobile |
| G-04 | 🟠 Tinggi | Jalur mobile menduplikasi aturan & menghilangkan 1 pemeriksaan |
| G-05 | 🔴 **BLOKIR** | Approve perpanjangan menimpa `due_date` tanpa transaksi/lock |
| G-06 | 🟡 Perhatian | `channel` audit ditentukan otomatis — jangan dikirim manual |
| G-07 | 🟡 Perhatian | Jumlah permission dikunci 60 oleh test |
| G-08 | 🟠 Tinggi | Kontrak JSON mobile diurai Gson tanpa validasi → rusak senyap |
| G-09 | 🟡 Perhatian | Notifikasi dipanggil controller, di luar transaksi — dan ada observer di dalamnya |
| G-10 | 🟠 Tinggi | Angka `available_stock` yang berubah terlihat oleh anggota di mobile |

---

### G-01 🔴 Status `overdue` tidak pernah diperbarui otomatis

**Apa yang terjadi**

Ada dua cara sistem "tahu" sebuah pinjaman terlambat, dan keduanya tidak sinkron:

| Sumber | Dasar | Akurat? |
|---|---|---|
| `Borrowing::getIsOverdueAttribute()` (`Borrowing.php`) | `due_date < Carbon::now()->startOfDay()` | ✅ selalu akurat |
| Kolom `borrowings.status = 'overdue'` | hanya berubah bila ada yang memanggil pengubah | ❌ bisa basi berhari-hari |

Pengubah status itu ada, tetapi **tidak pernah berjalan sendiri**:

| Pengubah | Dipanggil oleh | Frekuensi |
|---|---|---|
| `Borrowing::updateOverdueStatus()` (`Borrowing.php:252`) | **tidak ada** (dead code) | tidak pernah |
| `POST /borrowings/update-overdue` (`BorrowingController.php:606`, permission `borrowings.overdue.update`) | tombol manual di web staff | hanya bila staf menekan |
| Scheduler | tidak ada | — |

Bukti tidak ada scheduler: proyek ini Laravel 12 (penjadwalan di
`routes/console.php`, bukan `app/Console/Kernel.php`), dan isi file itu hanya:

```php
Schedule::command(SendBorrowingReminderNotifications::class)
    ->dailyAt('07:00')->withoutOverlapping()->onOneServer();
```

Tidak ada perintah penanda overdue.

**Kenapa ini berbahaya untuk keputusan Anda (D-05a)**

D-05a = "buku terlambat tidak boleh diperpanjang". Implementasi naif:

```php
if ($locked->status !== 'active') { /* tolak */ }   // SALAH
```

Buku yang jatuh tempo kemarin tapi statusnya masih `active` (karena tidak ada
yang menekan tombol manual) akan **lolos** → diperpanjang → keputusan bisnis
dilanggar, dan tidak ada satu pun pesan galat yang muncul. Kegagalan ini
**senyap**: tidak ada error, tidak ada log, hanya tanggal yang tambah jauh.

Efek samping lain yang sudah ada sekarang: laporan/statistik yang memakai
`status = 'overdue'` (`BorrowingController@statistics`, `ReportController`)
melaporkan angka terlambat yang **lebih kecil** dari kenyataan.

**Perbaikan wajib**

```php
$isLate = $locked->status === 'overdue'
    || Carbon::parse($locked->due_date)->lt(Carbon::today());

if ($isLate) {
    throw ValidationException::withMessages([
        'status' => 'Buku terlambat tidak dapat diperpanjang. Kembalikan terlebih dahulu.',
    ]);
}
```

**Verifikasi**: test dengan pinjaman `status='active'` + `due_date = kemarin`
→ harus ditolak. Ini **wajib** ada, karena test dengan `status='overdue'` saja
akan lolos padahal bug aslinya tidak tertangkap.

**Batas lingkup**: penjadwal penanda overdue **tidak** dibuat di Phase 1
(dicatat sebagai utang teknis untuk Phase 6). Yang dibuat sekarang hanya
pemeriksaan berbasis tanggal.

---

### G-02 🔴 Kuota perpanjangan menghitung status yang salah

**Apa yang terjadi**

| Jalur | Kode | Yang dihitung |
|---|---|---|
| Staff (perpanjangan langsung) | `LoanService.php:409` `$locked->extensionRequests()->count()` | **semua** status: `pending` + `approved` + `rejected` |
| Mobile (pengajuan) | `Mobile/BorrowingController.php:223` `->where('status','approved')` | hanya `approved` |
| Approve (persetujuan) | `ExtensionRequestController@approve` | **tidak menghitung ulang batas sama sekali** |

**Akibat nyata**

1. Anggota yang pernah **ditolak** tetap kehilangan jatah perpanjangan di meja.
   Contoh: `max_renewals = 2`, riwayat = 1 `rejected` + 1 `approved` → staff
   menolak perpanjangan ketiga padahal seharusnya masih boleh 1 kali lagi.
2. Sebaliknya, jalur approve **tidak** memeriksa batas → pengajuan ke-(max+1)
   bisa disetujui bila lolos dari jalur mobile (mis. diajukan saat batas belum
   tercapai, disetujui setelah perpanjangan lain masuk).
3. Jadi ada tiga angka berbeda untuk satu aturan yang sama.

**Perangkap saat memperbaiki** (penting)

Saat ini `pending` **ikut** memakan kuota. Itu kebetulan mencegah pengajuan
ganda. Kalau kita ubah menjadi "hanya `approved`" tanpa menambahkan pemeriksaan
lain, anggota bisa mengirim **dua pengajuan pending** untuk pinjaman yang sama.

**Perbaikan wajib — dua aturan, bukan satu**

```php
// 1) batas: hanya yang benar-benar disetujui
$used = $locked->extensionRequests()->where('status','approved')->count();
if ($used >= $limit) { /* tolak: renewal_limit_reached */ }

// 2) pengajuan ganda: dicek terpisah (BR-20)
if ($locked->extensionRequests()->where('status','pending')->exists()) {
    /* tolak: pending_request_exists */
}
```

**Verifikasi**: tiga test terpisah — (a) `rejected` tidak memakan kuota,
(b) `pending` memblokir pengajuan kedua, (c) approve ke-(max+1) ditolak.
Test lama `test_extension_is_capped_by_max_renewals` tetap harus lulus.

**Catatan rilis**: setelah perubahan, sebagian anggota akan **mendapat tambahan**
jatah perpanjangan (karena riwayat `rejected` tidak lagi dihitung). Ini perubahan
perilaku yang menguntungkan anggota — harus disebut, bukan disembunyikan.

---

### G-03 🔴 Dua definisi stok, dan yang salah dipakai untuk mengambil keputusan

**Apa yang terjadi**

| Tempat | Status yang dihitung | `waiting_return` |
|---|---|---|
| `Book::getBorrowedCountAttribute()` (`Book.php:86`) | `active`, `overdue`, `pending` | ❌ **tidak dihitung** |
| `LoanService::ACTIVE_STATUSES` (`LoanService.php:31`) | `pending`, `active`, `overdue`, `waiting_return` | ✅ dihitung |

`Book::getAvailableStockAttribute()` = `max(0, stock - borrowed_count)` → memakai
definisi **pertama**. Artinya: buku yang sedang menunggu konfirmasi pengembalian
(`waiting_return`) **dianggap tersedia**.

**Yang membuat ini bukan sekadar tampilan**

| Pemakai | Lokasi | Sifat |
|---|---|---|
| Keputusan stok di mobile | `Mobile/BorrowingController.php:160` — `if ($book->available_stock <= 0)` | **keputusan**, bukan tampilan |
| Laporan ketersediaan | `ReportController.php:166,170,178` | laporan |
| Pemicu notifikasi "buku tersedia" | `BorrowingObserver.php:24` | notifikasi ke anggota |
| Katalog/beranda/favorit mobile | `Mobile/CatalogController`, `HomeController`, `FavoriteController` | tampilan ke anggota |
| Web staff | `BooksView.vue`, `borrowingService.ts` | tampilan |

**Skenario kegagalan konkret (stok 1)**

1. Anggota A meminjam satu-satunya salinan; buku beredar.
2. A mengajukan pengembalian dari mobile → status `waiting_return` (buku masih
   di tangan A, belum diserahkan ke meja).
3. Anggota B membuka mobile: `available_stock` = 1 → **tombol pinjam aktif**.
4. B mengajukan → sistem membuat `pending` kedua untuk satu salinan.
5. Petugas membuka antrean: dua pengajuan untuk satu buku. Satu harus ditolak
   manual — pekerjaan tambahan, dan anggota B kecewa tanpa alasan yang jelas.

Hal yang sama membuat **kuota** bisa terlampaui: pinjaman `waiting_return` tidak
dihitung di mobile sebagai pinjaman aktif.

**Perbaikan wajib**: satu service, satu konstanta, dan accessor hanya
mendelegasikan (tidak menyalin rumus).

```php
final class AvailabilityService {
    public const RESERVING_STATUSES = ['pending','active','overdue','waiting_return'];
    public function availableFor(Book $book): int { /* stock - count(RESERVING_STATUSES) */ }
}
```

**Verifikasi**: satu test yang membandingkan `AvailabilityService::availableFor()`
dengan `LoanService::availableStock()` dan `Book::available_stock` untuk data
yang sama (termasuk buku `waiting_return`) → ketiganya **harus identik**.
Ini test yang mengunci F-07 agar tidak kambuh.

---

### G-04 🟠 Jalur mobile menduplikasi aturan dan kehilangan satu pemeriksaan

**Apa yang terjadi**

`Mobile\BorrowingController@requestBorrow` (`:131-195`) menulis ulang aturan
peminjaman sendiri, tidak memanggil `LoanService` — dicatat sebagai **F-08** dan
**F-08a** di audit. Perbandingan per pemeriksaan:

| # | Pemeriksaan | `LoanService::assertCanBorrow` | Mobile `requestBorrow` | Selisih |
|---|---|---|---|---|
| 1 | `member.status === 'active'` | ✅ | ✅ | sama |
| 2 | `member.is_blocked_by_fine` | ✅ | ❌ **tidak ada** | anggota yang diblokir **masih bisa mengajukan** dari mobile |
| 3 | denda belum dibayar | ✅ | ✅ (plus `syncMemberOutstandingFines`) | efek samping tambahan |
| 4 | kuota pinjaman | `ACTIVE_STATUSES` (4 status) | `['active','pending','overdue']` | `waiting_return` tidak dihitung → **kuota bisa terlampaui** |
| 5 | ketersediaan stok | hitung ulang `borrowings` **di dalam lock** | `$book->available_stock` (definisi G-03) | definisi berbeda + tanpa lock |
| 6 | duplikat judul | `ACTIVE_STATUSES` | `['active','pending','overdue']` | sama-sama meleset untuk `waiting_return` |
| 7 | atomisitas | `DB::transaction` + `lockForUpdate` | tidak ada | **TOCTOU**: dua request bersamaan bisa dua-duanya lolos |
| 8 | `source` | `web_staff`/`mobile` | tidak diisi | riwayat tidak bisa dibedakan |
| 9 | audit | `AuditLogger` | tidak ada | tidak ada jejak |
| 10 | `condition_on_loan` | dicatat | tidak ada | kondisi buku saat diserahkan hilang |

**Skenario kegagalan konkret (TOCTOU)**

Anggota menekan "Pinjam" dua kali karena jaringan lambat, atau dua anggota
mengajukan pada saat yang sama untuk stok 1. Karena tidak ada lock dan stok
dibaca sebelum insert, keduanya melihat "tersedia" → dua baris `pending`
tersimpan → petugas harus menolak satu, dan angka stok di laporan sempat salah.

**Perbaikan wajib**: mobile memanggil `LoanService::createLoan(..., channel: 'mobile')`
tanpa mengubah URL, body, atau bentuk respons (lihat G-08).

**Verifikasi**: test paralel dua request mobile pada stok 1 → hanya satu
`pending`; test anggota `is_blocked_by_fine = true` → ditolak; test kuota dengan
`waiting_return` → dihitung.

---

### G-05 🔴 Approve perpanjangan menimpa `due_date` tanpa pelindung

**Apa yang terjadi**

`ExtensionRequestController@approve` (`:135-174`) hanya 4 langkah: cek
`status === 'pending'`, validasi input, `update` pengajuan, lalu
`update(['due_date' => $newDueDate])` pada pinjaman. Tidak ada:

| Pelindung | Status |
|---|---|
| `DB::transaction` | ❌ |
| `lockForUpdate` | ❌ |
| perbandingan `due_date` sekarang vs `current_due_date` pengajuan | ❌ |
| cek status pinjaman (masih `active`?) | ❌ |
| cek ulang batas perpanjangan | ❌ |
| audit | ❌ |

**Tiga cara data rusak**

1. **Tanggal mundur.** Pengajuan dibuat saat tempo 10 Feb. Staff lain sudah
   memperpanjang ke 17 Feb. Approve pengajuan lama menulis `new_due_date` = 17 Feb
   dari *snapshot lama*... atau bila staf mengisi tanggal manual, bisa jadi
   12 Feb → buku "diperpanjang" tetapi temponya **maju lebih pendek**.
2. **Approve ganda.** Dua staff membuka pengajuan yang sama, keduanya menekan
   Setujui. Keduanya lolos cek `pending` (dibaca sebelum update) → `due_date`
   ditambah dua kali, audit tidak mencatat siapa yang sebenarnya berlaku.
3. **Approve untuk pinjaman yang sudah selesai.** Bila buku sudah dikembalikan
   (`returned`), pengajuan `pending` yang tersisa masih bisa disetujui dan
   menulis `due_date` pada pinjaman yang sudah ditutup → data tidak konsisten.

**Perbaikan wajib** (inti P1-02): pindahkan ke service.

```php
public function approveExtension(ExtensionRequest $req, User $actor, ?int $days = null): ExtensionRequest
{
    return DB::transaction(function () use ($req, $actor, $days) {
        $locked = Borrowing::whereKey($req->borrowing_id)->lockForUpdate()->firstOrFail();
        $req = ExtensionRequest::whereKey($req->id)->lockForUpdate()->firstOrFail();

        if ($req->status !== 'pending')              throw /* 409 already_processed */;
        if (!$this->isExtendable($locked))           throw /* 409 loan_not_active / loan_overdue */;
        if ((string) $locked->due_date !== (string) $req->current_due_date)
                                                     throw /* 409 due_date_changed */;

        $newDue = Carbon::parse($locked->due_date)->addDays($req->extension_days);
        // ... update + audit
    });
}
```

**Verifikasi**: (a) approve setelah staff memperpanjang → `409 due_date_changed`
dan `due_date` tidak berubah; (b) dua approve paralel → satu sukses, satu `409`;
(c) approve untuk pinjaman `returned` → `409`; (d) `due_date` hasil **tidak
pernah lebih kecil** dari sebelumnya.

---

### G-06 🟡 `channel` audit ditentukan otomatis — jangan dikirim manual

`AuditLogger::resolveChannel()` memetakan berdasarkan **jenis aktor**:

| Aktor | Channel hasil |
|---|---|
| staff | `web_staff` |
| member | `mobile` |
| tanpa request | `system` |

Parameter `channel` hanya untuk kasus khusus (`system`, backfill). Kalau
implementasi mengirim `channel` sendiri, risikonya: aksi mobile tercatat
`web_staff` → laporan jejak per kanal salah, dan sulit membedakan siapa
melakukan apa saat sengketa.

**Jangan tertukar dengan** `borrowings.source`: itu kolom terpisah (diisi
`LoanService::resolveSource()`), konsepnya "kanal transaksi", bukan "kanal audit".
Keduanya harus konsisten, tetapi diisi oleh mekanisme berbeda.

**Verifikasi**: setelah Phase 1, query audit dikelompokkan per `channel` dan
bandingkan dengan `borrowings.source` untuk periode yang sama → harus sejalan.

---

### G-07 🟡 Jumlah permission dikunci 60 oleh test

`tests/Feature/HybridLibraryEndpointsTest.php:501` berisi:

```php
$this->assertSame(60, \App\Models\Permission::count());
```

Artinya: menambah **satu** slug baru akan menggagalkan test ini, dan mengubah
matriks RBAC (seeder + role) — sesuatu yang sengaja dihindari pada rancangan ini.
Semua kebutuhan Phase 1 sudah tercakup slug existing:

| Kebutuhan | Slug yang dipakai |
|---|---|
| Lihat/transaksi pinjam | `borrowings.view`, `borrowings.create`, `borrowings.approve` |
| Pengembalian | `borrowings.return`, `borrowings.return.approve` |
| Perpanjangan | `borrowings.approve`, `extensions.approve`, `extensions.reject` |
| Inbox pengajuan | `confirmations.view` |
| Penanda overdue manual | `borrowings.overdue.update` |
| Scan | `borrowings.scan` |

**Verifikasi**: jalankan test itu sebagai bagian definition of done setiap tiket.

---

### G-08 🟠 Kontrak JSON mobile diurai tanpa validasi → rusak senyap

Mobile memakai **Gson** (`ApiConfig.kt:120`), bukan parser ketat. Modelnya
memakai properti non-null:

```kotlin
data class BorrowingResponse(
    val id: Int,          // tanpa default, non-null
    val memberId: Int,
    val bookId: Int,
    val status: String = "pending",
    ...
)
```

Konsekuensi bila backend mengubah bentuk respons:

| Perubahan backend | Akibat di HP |
|---|---|
| Key di-rename | Gson tidak error; `id` jadi `0` → data salah, tombol aksi mengenai id 0 |
| Key dihapus | `book: Book` (non-null) jadi `null` → `NullPointerException` saat layar dibuka |
| Nilai dibungkus (`data.borrowing` → `data.items[]`) | seluruh daftar kosong |
| Status baru (mis. `lost`) | aplikasi versi lama tidak mengenalinya → tampilan salah |

Artinya: kesalahan kontrak **tidak** muncul sebagai error 500 di server, tetapi
sebagai crash/angka nol di perangkat pengguna — jauh lebih mahal untuk dilacak.

**Aturan Phase 1**: hanya **menambah** key bila perlu; tidak menghapus, tidak
mengganti nama, tidak mengubah tipe. Bukti dilakukan dengan snapshot:
rekam JSON respons sebelum P1-03, bandingkan setelahnya, dan pastikan semua key
lama masih ada dengan tipe sama.

---

### G-09 🟡 Notifikasi di luar transaksi — dan ada observer di dalamnya

Saat ini `LoanService` **tidak** memanggil notifikasi; controller yang memanggil
(`ExtensionRequestController.php:166` `Notification::createForMember(...)`).
Ini pola yang benar: bila pengiriman push/gagal, transaksi sirkulasi tidak ikut
dibatalkan.

**Tetapi** ada satu jalur yang berjalan **di dalam** transaksi:

```php
// BorrowingObserver::updated()
if ($newStatus === 'returned') {
    if ($borrowing->book->available_stock > 0) { /* publish BOOK_AVAILABLE */ }
}
```

Observer dieksekusi saat `update()` di dalam `DB::transaction` milik
`LoanService::returnLoan`. Implikasi:

1. Kegagalan publisher bisa **me-rollback pengembalian** — padahal buku sudah
   diterima petugas secara fisik.
2. Pemicunya memakai `available_stock` (definisi G-03) → setelah definisi
   disatukan, notifikasi "buku tersedia" bisa **berhenti terkirim** untuk buku
   yang masih `waiting_return` lain (perilaku berubah, disengaja).

**Aturan**: jangan memindahkan notifikasi ke dalam service; tapi **wajib** membuat
publisher tahan-gagal (try/catch + log) agar transaksi tidak ikut mati. Ini
dicatat sebagai item kecil di P1-04.

---

### G-10 🟠 Angka `available_stock` yang berubah terlihat oleh anggota

Menyatukan definisi stok (G-03) **mengubah angka yang dilihat publik**:
buku dengan pinjaman `waiting_return` akan berhenti dihitung "tersedia".

Pemakai angka ini:

| Lapisan | Lokasi |
|---|---|
| Web staff | `BooksView.vue:354,368`, `borrowingService.ts:59` |
| Backend publik | `BookController.php:57,104,237,260,293` |
| Mobile (katalog, beranda, favorit) | `Mobile/CatalogController` (7 tempat), `HomeController` (2), `FavoriteController` (1) |
| Laporan | `ReportController.php:166,170,178,412` |
| Notifikasi | `BorrowingObserver.php:24` |
| Keputusan mobile | `Mobile/BorrowingController.php:160` |

**Yang harus dikomunikasikan** (catatan rilis): setelah rilis, jumlah "tersedia"
di katalog mobile bisa **turun** untuk judul yang sedang menunggu pengembalian.
Itu **bukan** bug, melainkan angka yang benar. Tanpa penjelasan, ini akan
dilaporkan sebagai "stok hilang".

---

## 1b. Peta ketergantungan antar kendala

```mermaid
flowchart TD
    G03["G-03 dua definisi stok"] -->|"disatukan"| G10["G-10 angka publik berubah"]
    G03 -->|"dipakai keputusan"| G04["G-04 mobile duplikasi aturan"]
    G03 -->|"pemicu notifikasi"| G09["G-09 observer di dalam transaksi"]
    G01["G-01 overdue lazy"] -->|"tanpa cek tanggal"| D05["D-05a gagal diterapkan"]
    G02["G-02 hitung semua status"] -->|"ubah ke approved"| PEND["wajib tambah cek pending (BR-20)"]
    G05["G-05 approve tanpa lock"] -->|"pindah ke service"| LOCK["lock + bandingkan due_date"]
    G08["G-08 kontrak mobile"] -->|"batasi"| P103["P1-03 tidak boleh ubah bentuk respons"]
    G07["G-07 60 slug"] -->|"batasi"| SLUG["tanpa slug baru"]
```

---

## 1c. Urutan aman menangani kendala

| Urutan | Kendala | Alasan urutan |
|---|---|---|
| 1 | **G-01** | menentukan bentuk implementasi D-05a; tanpa ini P1-02 salah sejak awal |
| 2 | **G-03** | fondasi angka; semua tiket lain memakainya |
| 3 | **G-02** | satu paket dengan P1-02 (perpanjangan) |
| 4 | **G-05** | perbaikan data-rusak; butuh G-02 sudah jelas |
| 5 | **G-04** + **G-08** | mobile dipindah ke service, dengan kontrak dibekukan |
| 6 | **G-06**, **G-09** | penyempurnaan audit & ketahanan notifikasi |
| 7 | **G-07**, **G-10** | batasan & komunikasi, dicek di akhir |

---

## 1d. Bukti "sudah beres" (dijalankan sebelum Phase 1 dinyatakan selesai)

| Kendala | Perintah/cek | Hasil yang diharapkan |
|---|---|---|
| G-01 | test: `active` + `due_date` kemarin → extend | ditolak `loan_overdue` |
| G-02 | test: riwayat `rejected` + 1 `approved` | perpanjangan berikutnya masih boleh |
| G-02 | test: dua pengajuan `pending` | yang kedua ditolak |
| G-03 | test: bandingkan 3 sumber angka stok | identik, termasuk `waiting_return` |
| G-04 | test: dua request mobile paralel, stok 1 | hanya satu `pending` |
| G-05 | test: approve setelah extend manual | `409`, `due_date` tidak berubah |
| G-06 | query audit group by channel vs source | sejalan |
| G-07 | `php artisan test --filter=HybridLibraryEndpointsTest` | 60 slug, lulus |
| G-08 | snapshot JSON sebelum/sesudah | semua key lama ada, tipe sama |
| G-09 | simulasi publisher gagal saat return | pengembalian tetap commit |
| G-10 | catatan rilis | memuat penjelasan angka stok |

---

## 2. Tiket

### P1-01 — `AvailabilityService`: satu definisi ketersediaan

| Field | Isi |
|---|---|
| Tujuan | Menghapus divergensi G-03/F-07; satu sumber angka stok |
| File baru | `app/Services/Circulation/AvailabilityService.php` |
| File diubah | `app/Models/Book.php`, `app/Services/Circulation/LoanService.php` |
| Isi | `const RESERVING_STATUSES = ['pending','active','overdue','waiting_return']`; `availableFor(Book $book): int`; `availableForIds(array $ids): Collection`; `reservingCount(Book $book): int` |
| Perubahan | `LoanService::availableStock()` mendelegasikan ke service; `LoanService::ACTIVE_STATUSES` menjadi alias `AvailabilityService::RESERVING_STATUSES` (agar kode lain tidak rusak); `Book::getBorrowedCountAttribute()` dan `getAvailableStockAttribute()` memakai service |
| Query | satu agregat `whereIn('status', RESERVING_STATUSES)` dengan index M3 (`book_id,status`) |
| Acceptance | `test_available_stock_is_derived_not_stored` lulus; test baru: buku `waiting_return` **tidak** tersedia; `quote()` dan akses publik menghasilkan angka identik |
| Risiko | publik/mobile melihat angka lebih kecil untuk buku `waiting_return` (disengaja, G-10) |
| Rollback | hapus service, kembalikan accessor |
| Estimasi | 1 hari |
| Dependency | tidak ada (boleh paling awal) |

### P1-02 — Perpanjangan: F-01/F-02/F-03 + D-05(a)

| Field | Isi |
|---|---|
| Tujuan | Approve perpanjangan tidak menimpa tanggal, tidak dobel, batas konsisten, overdue ditolak |
| File diubah | `app/Services/Circulation/LoanService.php`, `app/Http/Controllers/Api/ExtensionRequestController.php` |
| Perubahan 1 (D-05a) | `extendLoan` hanya untuk `status === 'active'` **dan** `due_date >= today`; bila lewat → `ValidationException` key `status` dengan pesan "Terlambat — tidak dapat diperpanjang" + kode `loan_overdue` |
| Perubahan 2 (F-03) | hitung batas: `->where('status','approved')->count()` |
| Perubahan 3 (F-02) | approve pindah ke method baru `LoanService::approveExtension(ExtensionRequest $r, User $actor, ?int $overrideDays)` di dalam `DB::transaction` + `lockForUpdate` pada `borrowings` dan `extension_requests` |
| Perubahan 4 (F-01) | di dalam lock: tolak `409 due_date_changed` bila `$locked->due_date !== $request->current_due_date`; set `due_date = Carbon::parse($locked->due_date)->addDays($request->extension_days)` (**dari tanggal terkini**, bukan `new_due_date` lama) |
| Perubahan 5 | approve menolak bila pinjaman bukan `active` atau sudah terlambat (D-05a) → `409 loan_overdue` |
| Perubahan 6 | audit `renewal.approved` / `renewal.rejected` via `AuditLogger` |
| Controller | `approve()` hanya memvalidasi input + memanggil service; bentuk respons dipertahankan (G-08) |
| Acceptance | `test_staff_can_extend_loan_directly`, `test_extension_is_capped_by_max_renewals` lulus; baru: approve setelah tanggal berubah → `409` & `due_date` tidak mundur; dua approve paralel → satu berhasil; `rejected` tidak memakan kuota; overdue (status **dan** tanggal) ditolak |
| Risiko | perubahan G-02 (kuota jadi lebih longgar) harus dicatat di rilis |
| Rollback | kembalikan status check & counting; method service baru dihapus |
| Estimasi | 2–3 hari |
| Dependency | P1-01 (opsional), M3 index |

### P1-03 — Mobile memakai `LoanService`

| Field | Isi |
|---|---|
| Tujuan | Satu aturan untuk staff & mobile; menutup F-08 |
| File diubah | `app/Http/Controllers/Api/Mobile/BorrowingController.php` |
| Perubahan | `requestBorrow` → `LoanService::createLoan($member, $book, null, autoConfirm: false, channel: 'mobile')`; `requestReturn` → tetap transisi `waiting_return` tetapi lewat service/transaksi + audit; `requestExtension` → tetap membuat `extension_requests` pending, tetapi memakai `AvailabilityService`/batas `approved` yang sama |
| Larangan | **tidak** mengubah URL, request body, atau bentuk respons (G-08) |
| Acceptance | `TC-REG-01`: ajukan pinjam/kembali/perpanjang dari mobile tetap 200/201 dengan field sama; dua pengajuan bersamaan stok 1 → satu `pending`; log audit muncul dengan `channel = mobile` |
| Risiko | tinggi (mobile terpasang) → wajib kontrak test sebelum & sesudah |
| Rollback | kembalikan isi controller dari git |
| Estimasi | 2–3 hari |
| Dependency | P1-01, P1-04 |

### P1-04 — Audit jalur mobile & approval

| Field | Isi |
|---|---|
| Tujuan | Setiap mutasi punya jejak (F-09/F-10) |
| File diubah | `Mobile/BorrowingController.php`, `ExtensionRequestController.php`, `LoanService.php` |
| Aksi baru | `borrowing.requested`, `borrowing.return_requested`, `renewal.requested`, `renewal.approved`, `renewal.rejected`, `borrowing.return_rejected` |
| Aturan | `AuditLogger::log($action, $subject, $before, $after, $notes)` tanpa `channel` manual (G-06); `actor` = member untuk aksi mobile, staff untuk approval |
| Acceptance | test baru: setiap endpoint mobile/approval menghasilkan 1 baris audit dengan `channel` benar dan `subject_id` tepat; tidak ada mutasi tanpa audit |
| Risiko | volume log bertambah (wajar) |
| Estimasi | 1 hari |
| Dependency | P1-02, P1-03 |

### P1-05 — `source` selalu terisi untuk transaksi baru

| Field | Isi |
|---|---|
| Tujuan | Riwayat bisa membedakan Meja vs Mobile (F-09) |
| File | migrasi `..._add_default_source_to_borrowings.php` (M4), `LoanService.php`, `Mobile/BorrowingController.php` |
| Perubahan | default kolom `web_staff`; semua jalur mengirim `channel` eksplisit (`web_staff`/`mobile`); backfill data lama **opsional** (tidak wajib) |
| Acceptance | transaksi staff → `web_staff`; mobile → `mobile`; tidak ada baris baru dengan `unknown` |
| Risiko | rendah (nullable/default) |
| Estimasi | 0,5 hari |
| Dependency | P1-03 |

### P1-06 — Migrasi index (M3)

| Field | Isi |
|---|---|
| File | `..._add_circulation_indexes.php` |
| Index | `borrowings (book_id,status)`, `borrowings (member_id,status)`, `borrowings (status,due_date)`, `extension_requests (borrowing_id,status)`, `extension_requests (status,created_at)`, `fine_cases (member_id,status)` |
| Aturan | `Schema::hasIndex` guard agar idempoten; `down()` menghapus semua |
| Acceptance | `php artisan migrate` lalu `migrate:rollback` bersih; query ketersediaan memakai index (`EXPLAIN`) |
| Catatan | `return_requests` (M2) **belum** ada di Phase 1 → index-nya menyusul di Phase 4 |
| Estimasi | 0,5 hari |
| Dependency | tidak ada |

### P1-07 — Perpanjangan tanggal manual di UI (tanpa menyentuh Sirkulasi)

| Field | Isi |
|---|---|
| Tujuan | Agar aturan baru tidak mengejutkan staff di UI lama (Phase 1 belum ada halaman baru) |
| File | `web-staff-vite/src/views/TransactionsView.vue` (teks/disabled saja) |
| Perubahan | baris `overdue` tidak lagi menawarkan "Perpanjang"; pesan galat `loan_overdue`/`due_date_changed` ditampilkan apa adanya |
| Batasan | **hanya** penyesuaian minimal agar tidak bertentangan; bukan redesign |
| Acceptance | tidak ada tombol perpanjang pada baris terlambat; pesan 409 muncul |
| Risiko | kecil |
| Estimasi | 0,5 hari |
| Dependency | P1-02 |

### P1-08 — Test suite & dokumentasi Phase 1

| Field | Isi |
|---|---|
| File baru | `tests/Feature/AvailabilityServiceTest.php`, `tests/Feature/ExtensionApprovalTest.php`; tambahan di `LoanServiceTest.php`, `tests/Feature/MobileCirculationContractTest.php` |
| Skenario wajib | TC-REN-02, TC-REN-04 (overdue ditolak), TC-REN-06 (tidak mundur), TC-APR-04 (paralel), TC-APR-08/09, TC-REG-01, TC-REG-02, + `waiting_return` tidak tersedia |
| Dokumentasi | catatan rilis: (1) overdue tidak bisa diperpanjang, (2) kuota perpanjangan hanya menghitung `approved`, (3) buku `waiting_return` tidak lagi dihitung tersedia |
| Acceptance | seluruh suite hijau; 60 slug tetap; tidak ada perubahan kontrak mobile |
| Estimasi | 2 hari |
| Dependency | semua tiket |

---

## 3. Urutan eksekusi & gate

```mermaid
flowchart LR
    A["P1-01<br/>AvailabilityService"] --> B["P1-06<br/>index M3"]
    B --> C["P1-02<br/>perpanjangan + D-05a"]
    C --> D["P1-04<br/>audit"]
    A --> E["P1-03<br/>mobile via LoanService"]
    D --> E
    E --> F["P1-05<br/>source"]
    C --> G["P1-07<br/>penyesuaian UI lama"]
    E --> H["P1-08<br/>test + catatan rilis"]
    G --> H
    F --> H
```

| Gate | Syarat lulus |
|---|---|
| Gate A (sebelum P1-02) | P1-01 & P1-06 merge; `php artisan test` hijau |
| Gate B (sebelum P1-03) | P1-02 & P1-04 merge; test approval hijau |
| Gate C (sebelum merge besar) | kontrak mobile direkam (snapshot respons) lalu dibandingkan setelah P1-03 |
| Gate D (rilis Phase 1) | P1-08 hijau + catatan rilis ditulis |

---

## 4. Definition of Done Phase 1

- [ ] Hanya ada **satu** definisi ketersediaan di seluruh backend
- [ ] Buku `waiting_return` tidak dihitung tersedia
- [ ] `proses perpanjangan` menerima **satu** sumber kebenaran (staff = mobile = approval)
- [ ] Approve perpanjangan tidak pernah memundurkan `due_date`
- [ ] Overdue ditolak berdasarkan **tanggal**, bukan hanya status (G-01)
- [ ] Mobile: tidak ada perubahan URL/body/key respons
- [ ] Setiap mutasi (staff, mobile, approval) punya baris audit dengan `channel` benar
- [ ] `source` terisi untuk semua transaksi baru
- [ ] `Permission::count() === 60`
- [ ] Migrasi dapat di-rollback bersih
- [ ] Catatan rilis memuat 3 perubahan perilaku (G-02, G-10, D-05a)

---

## 5. Risiko Phase 1 dan penanganannya

| # | Risiko | Penanganan |
|---|---|---|
| 1 | Mobile terpasang rusak | snapshot kontrak sebelum/sesudah; rilis backend tanpa breaking change |
| 2 | Angka stok publik berubah (lebih kecil) | komunikasi di catatan rilis; bukan regresi |
| 3 | Kuota perpanjangan bertambah untuk data lama | catat di rilis; tidak ada migrasi data |
| 4 | Staff kaget overdue tak bisa diperpanjang | teks UI jelas + pesan galat spesifik; sosialisasi singkat |
| 5 | Status `overdue` tidak akurat (G-01) → laporan salah | di luar lingkup Phase 1; dicatat sebagai utang teknis untuk Phase 6 |
| 6 | Deadlock baru | urutan lock tetap: `books` → `members` → `borrowings` → `extension_requests` |
| 7 | Test lama bergantung perilaku longgar | jalankan suite penuh setelah setiap tiket; perbaiki test, bukan aturan |

---

## 6. Yang **tidak** dikerjakan di Phase 1

| Tidak dikerjakan | Fase |
|---|---|
| Halaman `/circulation` dan seluruh UI Sirkulasi | Phase 2–3 |
| Endpoint `/api/circulation/*` | Phase 3–4 |
| Tabel `return_requests` (M2) | Phase 4 |
| `borrowings.rejection_reason` (M1) | Phase 3 |
| Inbox pengajuan terpadu | Phase 4 |
| Redirect `/confirmations` & sidebar | Phase 5 |
| QR token sekali pakai (M7/D-09) | Phase 6 |
| FK `restrict` (M5/D-08) | Phase 6 |
| Scheduler penanda overdue | belum dijadwalkan (lihat G-01) |
