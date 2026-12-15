# 06 — Android UI/UX and Implementation Design
## Book Copy Management — PinjamIn Perpus

> **Batasan:** Android adalah aplikasi **anggota**, bukan alat operasional staff. Dokumen ini hanya merancang perluasan **Detail Buku**, **Ketersediaan Eksemplar**, **Riwayat**, dan **resolusi QR read-only**. Beranda, Katalog, Profil, bottom navigation (4 item), tema, dan komponen global **tidak diubah**.

---

## 1. Audit Android (as-is)

| Aspek | Kondisi terverifikasi | File |
|---|---|---|
| Bahasa/UI | Kotlin + Jetpack Compose (Material 3) | `ui/theme/*` |
| Total file | 62 file `.kt` | — |
| Navigasi | `PinjamInNavigation`, route string sealed class | `ui/navigation/Navigation.kt` |
| Bottom nav | 4 item (Beranda, Katalog, Riwayat, Profil) | `ui/components/BottomNavBar.kt` |
| Screens | `HomeScreen`, `CatalogScreen`, `BookDetailScreen` (2.667 baris), `HistoryScreen`, `ProfileScreen`, `QRScannerScreen`, `FinePayment*`, `NotificationScreen`, auth screens | `ui/screens/**` |
| ViewModel | `HomeViewModel`, `CatalogViewModel`, `BookDetailViewModel`, `BorrowingViewModel`, `QrScannerViewModel`, `AuthViewModel`, `NotificationViewModel`, `SettingsViewModel` | `ui/viewmodel/**` |
| API layer | Retrofit `ApiService` + `Response<ApiResponse<T>>` | `data/remote/ApiService.kt` |
| DTO | `BookResponse`, `BookDetailResponse`, `ReviewsSummary`, `BorrowingResponse`, `FineResponse`, `NotificationResponse`, `RatingCommentResponse` | `data/remote/response/**` |
| Domain model | `Book`, `Borrowing`, `Review` (dipakai UI & MockData) | `data/model/Book.kt` |
| Repository | `BookRepository`, `BorrowingRepository`, `AuthRepository`, `NotificationRepository` | `data/repository/**` |
| Scanner | `CameraQrScanner` (CameraX + ML Kit), `QrScannerViewModel`, `QrCodeDisplay` | `ui/components/CameraQrScanner.kt`, `ui/viewmodel/QrScannerViewModel.kt` |
| QR sekarang | `ScanMode { LOGIN, BORROW, RETURN, EXTEND }`; `LOGIN` memindai QR kartu member | `ui/screens/scanner/QRScannerScreen.kt:28` |
| Detail Buku | menampilkan `MetadataCard("Stok", currentBook.stock)`; tombol "Pinjam Sekarang" + dialog konfirmasi; tab Deskripsi/Ulasan | `ui/screens/detail/BookDetailScreen.kt` |
| Riwayat | kartu peminjaman (judul, tanggal, status, denda) tanpa identitas eksemplar | `ui/screens/history/HistoryScreen.kt` |
| Katalog | kartu buku dengan `availableStock` | `ui/screens/catalog/CatalogScreen.kt`, `ui/components/BookCard.kt` |

### 1.1 Temuan yang memengaruhi desain

| ID | Temuan | Dampak |
|---|---|---|
| A-01 | `ScanMode.LOGIN` memindai kartu berisi password (C-10) | **risiko keamanan**; harus dihapus |
| A-02 | `MetadataCard("Stok", stock)` hanya menampilkan total, bukan tersedia | anggota tidak tahu ketersediaan riil |
| A-03 | `findActiveBorrowingForBook()` di scanner memilih pinjaman pertama untuk judul | salah transaksi (sama seperti masalah web) |
| A-04 | DTO tidak punya `copy_code` | riwayat tidak dapat menampilkan eksemplar |
| A-05 | `BookResponse` punya `stock` dan `available_stock` (aditif) | aman untuk menambah field baru |
| A-06 | `BookDetailResponse` menyediakan `has_active_borrowing`, `can_review` | bisa dipakai untuk menonaktifkan tombol pinjam |
| A-07 | Tidak ada layar eksemplar | harus dibuat **inline**, bukan layar baru |

---

## 2. Ruang Lingkup Perubahan

| Halaman | Perubahan | Diizinkan |
|---|---|---|
| **Detail Buku** | +ketersediaan di dekat tombol pinjam, +section "Ketersediaan Eksemplar" di tab Info, +dialog pinjam menampilkan jumlah tersedia; tombol "Pinjam Sekarang" tetap mengajukan permintaan (bukan langsung aktif) | ✅ |
| **Riwayat** | +baris "Eksemplar: PIP-EX-…" bila tersedia; tombol perpanjang/kembali mengirim **permintaan** | ✅ |
| **Scanner** | hapus `LOGIN`; 4 mode anggota: Cek Buku, Ajukan Pinjam, Ajukan Kembali, Ajukan Perpanjangan; semua hasil = permintaan, bukan mutasi | ✅ |
| **Beranda** | **tidak diubah** (kartu buku tetap memakai `availableStock` yang sudah ada) | ❌ redesign |
| **Katalog** | **tidak diubah** selain nilai `availableStock` yang kini akurat dari backend | ❌ redesign |
| **Profil / Settings / Help / About / Fine** | **tidak diubah** | ❌ |
| **Bottom nav, tema, tipografi, komponen global** | **tidak diubah** | ❌ |
| Layar baru (Daftar Eksemplar, Manajemen Eksemplar) | **tidak dibuat** — bukan tugas anggota | ❌ |

**Aturan AND-01.** Tidak ada perubahan struktur navigasi global. Satu-satunya perubahan route: penghapusan penggunaan `ScanMode.LOGIN` pada `Navigation.kt` dan parameter mode scanner.
**Aturan AND-02.** Tidak ada perubahan `ui/theme/**`, `BottomNavBar.kt`, `BookCard.kt`, `CommonComponents.kt`.

---

## 3. Detail Buku — Perluasan

### 3.1 Prinsip

- Cover tetap elemen utama; sinopsis, penulis, rating, komentar, buku serupa, karya lain penulis tetap.
- Bookmark & ikon hati tetap sticky kanan atas bersama tombol kembali.
- Informasi ketersediaan **ringkas** di dekat tombol "Pinjam Sekarang".
- Informasi eksemplar **lengkap** ditempatkan sebagai bagian di dalam tab "Info" (bukan di samping tombol).
- Tidak menambah tab baru; tidak mengubah urutan tab yang sudah ada.

### 3.2 Perubahan konkret di `BookDetailScreen.kt`

| Elemen | Sebelum | Sesudah |
|---|---|---|
| `MetadataCard("Stok", "${currentBook.stock}")` | hanya total | `MetadataCard("Tersedia", "${available} / ${total}")` |
| Tombol "Pinjam Sekarang" | aktif bila member | tetap; ditambah baris kecil di bawahnya: `Tersedia 2 dari 5 eksemplar` (warna hijau) atau `Semua eksemplar sedang dipinjam` (abu) |
| Dialog konfirmasi pinjam | judul + durasi | +baris "Ketersediaan: 2 dari 5" dan catatan "Eksemplar ditentukan petugas saat pengambilan" |
| Tab "Info" | metadata + deskripsi | +`AvailabilitySection` di bawah metadata, di atas deskripsi |
| Tombol pinjam saat `available == 0` | aktif | disabled + label "Stok Habis" (tanpa mengubah layout) |

### 3.3 `AvailabilitySection` (baru, lokal di file yang sama atau komponen `ui/components/CopyAvailabilitySection.kt`)

```
┌──────────────────────────────────────────────────────┐
│ KETERSEDIAAN EKSEMPLAR                               │
│ ┌──────────────┐ ┌──────────────┐ ┌──────────────┐   │
│ │      2       │ │      5       │ │      1       │   │
│ │  Tersedia    │ │   Total      │ │  Perbaikan   │   │
│ └──────────────┘ └──────────────┘ └──────────────┘   │
│                                                      │
│ Lokasi tersedia                                      │
│ ● A-01-03  Rak Fiksi Lantai 1            2 salinan   │
│ ● B-02-01  Rak Non-Fiksi                 0 salinan   │
│                                                      │
│ ℹ Eksemplar diberikan oleh petugas saat pengambilan. │
└──────────────────────────────────────────────────────┘
```

Aturan:

| Aturan | Isi |
|---|---|
| AND-D01 | Angka berasal dari `copies_availability` backend; Android **tidak** menghitung |
| AND-D02 | Hanya tampil bila `copies_availability` ada; bila field tidak ada (backend lama) → section disembunyikan (fallback aman) |
| AND-D03 | Tidak menampilkan `copy_code` unit lain, kondisi per unit, nama peminjam, catatan staff |
| AND-D04 | `by_location` maksimum 3 baris + "dan N lokasi lain" |
| AND-D05 | Label status memakai teks; warna bukan satu-satunya penanda |

### 3.4 State halaman

| State | Tampilan |
|---|---|
| Loading | Skeleton cover + judul + 4 baris (sudah ada pola) |
| Error | Kartu error + "Coba Lagi"/"Kembali" (sudah ada) |
| Empty availability | Section menampilkan "Belum ada data eksemplar" (bukan crash) |
| Semua dipinjam | Tombol disabled + teks "Semua eksemplar sedang dipinjam" |
| Offline | Data terakhir tetap tampil + banner tipis "Menampilkan data tersimpan" |

---

## 4. Ketersediaan untuk Anggota — Batas Data

| Data | Ditampilkan | Catatan |
|---|---|---|
| Jumlah total eksemplar | ✅ | angka |
| Jumlah tersedia | ✅ | angka |
| Jumlah dalam perbaikan | ✅ | angka (membantu ekspektasi) |
| Lokasi tersedia (kode + nama + jumlah) | ✅ | maks 3 |
| Status per unit | ❌ | tidak perlu, membingungkan |
| `copy_code` unit lain | ❌ | bukan informasi publik |
| Kondisi fisik per unit | ❌ | operasional internal |
| Riwayat peminjam lain | ❌ | privasi |
| Foto inspeksi / catatan internal | ❌ | internal |

**Aturan AND-P01.** Endpoint mobile hanya mengembalikan agregat + lokasi. Tidak ada endpoint mobile yang mengembalikan daftar seluruh eksemplar.
**Aturan AND-P02.** `copy_code` hanya dikirim untuk (a) eksemplar yang barusan discan anggota, atau (b) transaksi milik anggota sendiri. Daftar kode unit lain tidak pernah dikirim.

---

## 5. Riwayat — Integrasi Eksemplar

### 5.1 Tampilan kartu (tanpa redesign)

```
┌──────────────────────────────────────────────────────┐
│ [cover]  Laskar Pelangi                              │
│          Andrea Hirata                               │
│          PIP-EX-0007-0003                            │  ← baru (baris kecil, mono)
│          12 Nov – 26 Nov 2026                        │
│          [ Aktif ]  Sisa 3 hari                      │
│          Denda: Rp 0                                 │
│                        [Perpanjang]  [Kembalikan]    │
└──────────────────────────────────────────────────────┘
```

| Aturan | Isi |
|---|---|
| AND-H01 | Baris `PIP-EX-…` hanya tampil bila `copy_code != null`; transaksi lama tidak kosong-kan kartu |
| AND-H02 | Ukuran font `labelSmall`, warna `onSurfaceVariant`, `FontFamily.Monospace` |
| AND-H03 | Di detail riwayat (dialog/sheet) tampil juga kondisi saat dipinjamkan (`condition_on_loan`) bila ada |
| AND-H04 | Tidak menampilkan kondisi saat dikembalikan (`book_condition`) di riwayat anggota — itu catatan internal |

---

## 6. QR Scanner Anggota — Mengajukan, Bukan Memutuskan

### 6.1 Prinsip

| Pertanyaan | Jawaban |
|---|---|
| Apakah anggota boleh scan? | **Ya** |
| Apakah scan boleh langsung mengubah status/kondisi/lokasi? | **Tidak.** Semua hasil scan hanya membuat **permintaan** berstatus `pending`/`waiting_return`. |
| Siapa yang mengonfirmasi? | **Staff** di meja (verifikasi kartu + eksemplar). |
| Apakah `ScanMode.LOGIN` dipertahankan? | **Tidak.** Login lewat QR berisi password adalah risiko keamanan (C-10). |
| Apakah anggota bisa melihat kelayakan eksemplar? | **Ya**, lewat endpoint eligibility (data publik + alasan singkat). |

**Aturan AND-Q00.** Aplikasi anggota tidak pernah mengirim perubahan status; hanya permintaan. Backend menolak aksi staf dari token anggota.

### 6.2 Mode setelah perubahan

| Mode | Label UI | Perilaku | Hasil |
|---|---|---|---|
| `CHECK_BOOK` (default) | Cek Buku | resolve kode → kelayakan + info buku | read-only |
| `REQUEST_BORROW` | Ajukan Pinjam | resolve kode → tombol "Ajukan Pinjam Eksemplar Ini" | transaksi `pending` + preferensi eksemplar (tanpa reservasi) |
| `REQUEST_RETURN` | Ajukan Kembali | hanya transaksi milik anggota | `waiting_return`, eksemplar tetap `on_loan` |
| `REQUEST_EXTENSION` | Ajukan Perpanjangan | hanya transaksi aktif milik anggota | `extension_requests` pending |

**Dihapus:** `ScanMode.LOGIN`, `ScanMode.EXTEND` (diganti `REQUEST_EXTENSION`).
**Aturan AND-Q01.** Aksi hanya tampil bila `can_request_* = true` dari eligibility.
**Aturan AND-Q02.** Eksemplar milik transaksi anggota lain → tampil "Eksemplar ini tidak terkait peminjaman Anda", tanpa detail.
**Aturan AND-Q03.** QR judul lama (JSON `{"type":"book"}`) dan ISBN tetap dikenali; hasilnya menawarkan "Lihat Detail Buku" (bukan permintaan eksemplar).
**Aturan AND-Q04.** Setelah aksi sukses, tampil status permintaan + tombol "Kembali ke Beranda"; jangan menampilkan status `active` palsu.

### 6.3 Alur per mode

**A. Cek Buku**

```
scan → POST /mobile/copies/eligibility {code}
     → tampil: judul, penulis, cover, lokasi, "Bisa dipinjam"/alasan
     → tombol: [Ajukan Pinjam] (bila boleh) [Buka Detail Buku]
```

**B. Ajukan Pinjam**

```
scan → eligibility
  bila loanable=false  → tampil alasan + tombol [Lihat Detail]
  bila loanable=true   → [Ajukan Pinjam Eksemplar Ini]
        → POST /mobile/borrowings/request {book_id, copy_code}
        → 201: "Permintaan dikirim. Menunggu konfirmasi petugas di meja."
        → 409 ALREADY_REQUESTED_TITLE
        → 422 REQUEST_LIMIT_REACHED / MEMBER_HAS_FINES / COPY_NOT_LOANABLE
```

**C. Ajukan Kembali**

```
scan → eligibility (can_request_return)
  → tampil transaksi: judul, copy_code, jatuh tempo, denda berjalan
  → [Ajukan Kembali] → POST /mobile/borrowings/{id}/request-return
  → 200: "Permintaan dikembalikan dikirim. Serahkan buku ke petugas."
  → 403 NOT_YOUR_BORROWING / 409 INVALID_STATE
```

**D. Ajukan Perpanjangan**

```
scan → eligibility (can_request_extension)
  → tampil: jatuh tempo sekarang, batas perpanjangan
  → isi alasan (wajib) → POST /mobile/borrowings/{id}/extend
  → 201: "Permintaan perpanjangan dikirim, menunggu persetujuan."
```

### 6.4 Data yang ditampilkan pada hasil scan

| Data | Tampil | Catatan |
|---|---|---|
| Judul, penulis, cover | ✅ | publik |
| `copy_code` (eksemplar yang discan) | ✅ | memang ada di stiker |
| Lokasi rak | ✅ | membantu menemukan |
| `loanable` + alasan singkat | ✅ | tanpa enum kondisi |
| Nama/kondisi detail eksemplar | ❌ | internal |
| Data anggota lain | ❌ | privasi |
| Daftar semua eksemplar judul | ❌ | tidak dikirim |

### 6.5 Perubahan `QrScannerViewModel` / `QRScannerScreen` / `Navigation`

| Item | Perubahan |
|---|---|
| `enum ScanMode` | `CHECK_BOOK`, `REQUEST_BORROW`, `REQUEST_RETURN`, `REQUEST_EXTENSION`; `LOGIN`/`EXTEND` dihapus |
| `resolveCode()` | panggil eligibility untuk copy; fallback `find-by-qr` untuk QR judul lama |
| Aksi | tombol kontekstual per mode; tidak ada aksi otomatis setelah scan |
| Sukses | kartu status permintaan + instruksi ke meja |
| Error | peta kode error backend → pesan manusiawi |
| Navigasi | hapus `ScanMode.LOGIN` dari `Navigation.kt:213`; default `CHECK_BOOK`; fallback mode tak dikenal |
| Debounce | kode sama < 3 detik diabaikan (sudah ada) |
| Offline | tombol aksi disabled + pesan "butuh koneksi" |

---

## 7. Kontrak Data (DTO)

### 7.1 `CatalogResponse.kt` (aditif)

```kotlin
data class BookResponse(
    // ... field lama tidak diubah ...
    @SerializedName("copies_total")      val copiesTotal: Int? = null,
    @SerializedName("copies_available")  val copiesAvailable: Int? = null,
    @SerializedName("copies_maintenance") val copiesMaintenance: Int? = null,
    @SerializedName("copies_availability") val copiesAvailability: CopyAvailability? = null
)

data class CopyAvailability(
    @SerializedName("total")       val total: Int = 0,
    @SerializedName("available")   val available: Int = 0,
    @SerializedName("maintenance") val maintenance: Int = 0,
    @SerializedName("by_location") val byLocation: List<CopyLocationAvailability> = emptyList()
)

data class CopyLocationAvailability(
    @SerializedName("code")      val code: String,
    @SerializedName("name")      val name: String,
    @SerializedName("available") val available: Int
)
```

**Aturan AND-DTO01.** Semua field baru **nullable dengan default** agar build lama tetap aman.
**Aturan AND-DTO02.** `stock` & `available_stock` lama tidak dihapus (kompatibilitas Beranda/Katalog).

### 7.2 `BorrowingResponse.kt` (aditif)

```kotlin
@SerializedName("book_copy_id") val bookCopyId: Int? = null,
@SerializedName("copy_code")    val copyCode: String? = null,
@SerializedName("condition_on_loan") val conditionOnLoan: String? = null,
@SerializedName("outcome")      val outcome: String? = null
```

### 7.3 `data/model/Book.kt` (domain, aditif)

```kotlin
data class Book(
    // ... field lama ...
    val copiesTotal: Int? = null,
    val copiesAvailable: Int? = null,
    val availability: CopyAvailabilityModel? = null
) {
    val availableCopies: Int get() = copiesAvailable ?: availableStock
    val totalCopies: Int get() = copiesTotal ?: totalStock
    val isAvailable: Boolean get() = availableCopies > 0
}
```

**Aturan AND-DTO03.** UI baru memakai `availability`/`availableCopies`; `availableStock` tetap untuk kompatibilitas.

### 7.4 Eligibility & permintaan (DTO baru)

```kotlin
data class CopyEligibilityResponse(
    @SerializedName("copy") val copy: CopyPublic?,
    @SerializedName("book") val book: BookResponse?,
    @SerializedName("loanable") val loanable: Boolean = false,
    @SerializedName("reason_code") val reasonCode: String? = null,
    @SerializedName("reason_text") val reasonText: String? = null,
    @SerializedName("can_request_borrow") val canRequestBorrow: Boolean = false,
    @SerializedName("can_request_return") val canRequestReturn: Boolean = false,
    @SerializedName("can_request_extension") val canRequestExtension: Boolean = false,
    @SerializedName("active_borrowing_id") val activeBorrowingId: Int? = null,
    @SerializedName("quota_left") val quotaLeft: Int? = null
)

data class RequestResultResponse(
    @SerializedName("id") val id: Int,
    @SerializedName("status") val status: String,
    @SerializedName("requested_copy_code") val requestedCopyCode: String? = null
)
```

**Aturan AND-DTO05.** `reason_text` sudah berbahasa Indonesia dari backend; aplikasi tidak menerjemahkan kode error sendiri.
**Aturan AND-DTO06.** `can_request_*` adalah satu-satunya sumber tampil/tidaknya tombol aksi.

### 7.5 Resolusi QR (legacy + copy)

```kotlin
data class QrResolveResponse(
    @SerializedName("type")        val type: String,          // "copy" | "book"
    @SerializedName("book")        val book: BookResponse?,
    @SerializedName("copy_public") val copyPublic: CopyPublic?,
    @SerializedName("active_borrowing") val activeBorrowing: BorrowingResponse?
)

data class CopyPublic(
    @SerializedName("copy_code") val copyCode: String,
    @SerializedName("status")    val status: String,
    @SerializedName("location")  val location: String?
)
```

**Aturan AND-DTO04.** `active_borrowing` **hanya** diisi bila transaksi milik pengguna yang meminta (backend memfilter), dan hanya berisi field yang sudah ada di `BorrowingResponse`.

---

## 8. API Service & Repository

### 8.1 `ApiService.kt`

| Method | Endpoint | Perubahan |
|---|---|---|
| `getBookDetail(id)` | `GET mobile/catalog/books/{id}` | **tidak berubah** (respons bertambah field) |
| `findBookByQr(qrData)` | `POST mobile/catalog/find-by-qr` | respons diperluas; tetap satu fungsi |
| **baru** `checkCopyEligibility(code)` | `POST mobile/copies/eligibility` | kelayakan eksemplar |
| `requestBorrow(bookId, copyCode?)` | `POST mobile/borrowings/request` | +`copy_code` opsional |
| **baru** `cancelBorrowRequest(id)` | `POST mobile/borrowings/{id}/cancel` | batalkan permintaan |
| `getBorrowings()` / `getHistory()` | `GET mobile/borrowings*` | respons + `copy_code` |
| `requestBorrow(bookId)` | `POST mobile/borrowings/request` | tidak berubah (tetap book-level) |
| `requestReturn(borrowingId)` | `POST mobile/borrowings/{id}/request-return` | tidak berubah |

**Tidak ada endpoint baru yang wajib.** Semua integrasi memakai endpoint yang sama dengan respons yang diperluas (aditif). Ini mengurangi risiko rilis Android.

### 8.2 `BookRepository.kt`

| Fungsi | Perubahan |
|---|---|
| `mapBookResponse()` | +map `copies_availability` → domain `CopyAvailabilityModel` |
| `getBookDetail()` | +teruskan `copiesAvailability` |
| `resolveQr()` | baru: panggil `findBookByQr`, map ke `QrResolveResponse` |
| `mapBorrowing()` | +`copyCode`, `conditionOnLoan`, `outcome` |

### 8.3 `BorrowingRepository.kt`

Tidak ada perubahan signature; hanya mapping field baru.

---

## 9. ViewModel & UI State

### 9.1 `BookDetailViewModel`

```kotlin
data class BookDetailUiState(
    val isLoading: Boolean = false,
    val book: Book? = null,
    val availability: CopyAvailabilityModel? = null,
    val reviews: ReviewsSummary? = null,
    val canBorrow: Boolean = false,
    val borrowBlockedReason: String? = null,   // "Stok habis" | "Anda sudah meminjam buku ini" | ...
    val error: String? = null
)
```

Aturan:

| Aturan | Isi |
|---|---|
| AND-VM01 | `canBorrow` = `availability.available > 0 && !hasActiveBorrowing && memberAktif` |
| AND-VM02 | `borrowBlockedReason` dipakai untuk label tombol & dialog, bukan menghitung ulang aturan backend |
| AND-VM03 | Tidak ada logika stok lokal di ViewModel |

### 9.2 `QrScannerViewModel`

```kotlin
data class QrScannerUiState(
    val mode: ScanMode = ScanMode.CHECK_BOOK,
    val isResolving: Boolean = false,
    val eligibility: CopyEligibilityResponse? = null,
    val isSubmitting: Boolean = false,
    val requestResult: RequestResultResponse? = null,
    val error: String? = null,
    val showManualInput: Boolean = false
)
```

| Aturan | Isi |
|---|---|
| AND-VM04 | Tombol aksi hanya dirender dari `eligibility.can_request_*` |
| AND-VM05 | Setelah submit sukses, `eligibility` tetap tampil dan `requestResult` muncul; tidak ada navigasi otomatis |
| AND-VM06 | Error 409/422 ditampilkan sebagai pesan + saran (mis. "Buka Riwayat" / "Pilih buku lain") |

### 9.3 `BorrowingViewModel` (Riwayat)

Tidak menambah state; `copyCode` dibaca dari item.

---

## 10. Navigation

| Item | Perubahan |
|---|---|
| `Screen.QRScanner.createRoute(mode)` | default `CHECK_BOOK` |
| `Navigation.kt:213` | hapus navigasi `ScanMode.LOGIN` |
| `Navigation.kt` scanner destination | default arg `CHECK_BOOK`; mode `LOGIN`/`EXTEND` ditolak (`ScanMode.valueOf` fallback ke `CHECK_BOOK`) |
| Route lain | **tidak berubah** |

**Aturan AND-NAV01.** Jika versi aplikasi lama mengirim `?mode=LOGIN`, aplikasi baru harus fallback ke `CHECK_BOOK` (bukan crash).
**Aturan AND-NAV02.** Bottom navigation 4 item tidak berubah; scanner tetap diakses dari Beranda (ikon scan yang sudah ada).

---

## 11. Wireframe Android

### 11.1 Detail Buku (scroll, area tombol)

```
┌──────────────────────────────────────────────┐
│ ←  [cover full-width]              ♡  🔖     │
│                                              │
│ Laskar Pelangi                               │
│ Andrea Hirata · Fiksi · ★ 4.6 (128)          │
│                                              │
│ ┌────────────┐ ┌────────────┐                │
│ │     2      │ │     5      │                │
│ │ Tersedia   │ │   Total    │                │
│ └────────────┘ └────────────┘                │
│                                              │
│ [       Pinjam Sekarang       ]              │
│  Tersedia 2 dari 5 eksemplar                 │
│                                              │
│ [ Deskripsi ] [ Info ] [ Ulasan ]            │
│ ──────────────────────────────────────────── │
│ (tab Info)                                   │
│ Kategori        Fiksi                        │
│ Halaman         529 Hal                      │
│ Bahasa          Indonesia                    │
│ Tahun           2005                         │
│ Penerbit        Bentang Pustaka              │
│ ISBN            8519-67-7                    │
│ Tersedia        2 / 5                        │
│                                              │
│ KETERSEDIAAN EKSEMPLAR                       │
│ ┌──────┐ ┌──────┐ ┌──────┐                  │
│ │  2   │ │  5   │ │  1   │                  │
│ │Tersedia│ │Total│ │Perbaikan│               │
│ └──────┘ └──────┘ └──────┘                  │
│ Lokasi tersedia                              │
│ ● A-01-03 Rak Fiksi Lantai 1        2 salinan│
│ ● B-02-01 Rak Non-Fiksi             0 salinan│
│ ℹ Eksemplar diberikan petugas saat pengambilan│
│                                              │
│ Sinopsis …                                   │
└──────────────────────────────────────────────┘
```

### 11.2 Riwayat (kartu)

```
┌──────────────────────────────────────────────┐
│ [cover] Laskar Pelangi                       │
│         Andrea Hirata                        │
│         PIP-EX-0007-0003                     │
│         12 Nov – 26 Nov 2026                 │
│         [ Aktif ]  Sisa 3 hari               │
│         Denda: Rp 0                          │
│                    [Perpanjang] [Kembalikan] │
└──────────────────────────────────────────────┘
```

### 11.3 Scanner anggota

```
┌──────────────────────────────────────────────┐
│ ←  Scan Buku    [Cek][Pinjam][Kembali][Perpanjang] │
│ ┌──────────────────────────────────────────┐ │
│ │            [ kamera preview ]            │ │
│ │              ┌──────────┐                │ │
│ │              │  frame   │                │ │
│ │              └──────────┘                │ │
│ └──────────────────────────────────────────┘ │
│  Arahkan ke QR pada stiker buku              │
│                                              │
│  HASIL (mode Cek / Ajukan Pinjam)            │
│  Laskar Pelangi · Andrea Hirata              │
│  PIP-EX-0007-0003 · A-01-03                  │
│  ✔ Bisa dipinjam                             │
│  [ Ajukan Pinjam Eksemplar Ini ]             │
│  [ Buka Detail Buku ]                        │
│                                              │
│  Tidak bisa scan? Masukkan kode manual       │
│  [ PIP-EX-__________ ] [Cari]                │
└──────────────────────────────────────────────┘

Setelah permintaan berhasil (mode Ajukan Pinjam):
┌──────────────────────────────────────────────┐
│ ✔ Permintaan dikirim                         │
│ Laskar Pelangi · PIP-EX-0007-0003 (pilihan)   │
│ Status: Menunggu konfirmasi petugas          │
│ Eksemplar diberikan petugas saat serah terima│
│                                              │
│ [ Lihat Riwayat ]   [ Scan Lagi ]            │
└──────────────────────────────────────────────┘
```

---

## 12. Error, Empty, Loading

| Kondisi | Tampilan | Aksi |
|---|---|---|
| QR tidak dikenal | Sheet "Kode tidak dikenali" + input manual | Coba lagi |
| Eksemplar retired | "Eksemplar tidak aktif" | Tutup |
| Eksemplar bukan milik anggota (mode kembali) | "Eksemplar ini tidak terkait peminjaman Anda" | Buka Riwayat |
| Eksemplar yang dipilih sudah dipinjam orang lain | "Eksemplar ini sudah dipinjam, petugas akan memilih eksemplar lain" | Tetap ajukan / pilih lain |
| Batas permintaan tercapai | "Maksimal 3 permintaan aktif" | Buka Riwayat |
| Sudah pernah mengajukan judul sama | "Anda sudah mengajukan buku ini" | Buka Riwayat |
| Permintaan melewati 7 hari | "Permintaan dibatalkan otomatis" | Ajukan ulang |
| Anggota punya denda | "Ada denda belum dibayar" | Buka Denda |
| Kamera ditolak | "Izin kamera diperlukan" + tombol Pengaturan | Input manual |
| Kamera tidak tersedia | "Kamera tidak tersedia di perangkat ini" | Input manual |
| Jaringan gagal | "Tidak dapat terhubung" + Coba lagi | Retry |
| Semua eksemplar dipinjam | tombol pinjam disabled + label | — |
| Belum ada data eksemplar | section disembunyikan (fallback) | — |

---

## 13. File Mapping Android

| File | Status | Perubahan | Tujuan | Prioritas |
|---|---|---|---|---|
| `data/remote/response/CatalogResponse.kt` | ubah | +`CopyAvailability`, `CopyLocationAvailability`, field `copies_*` di `BookResponse` | DTO | P0 |
| `data/remote/response/CopyEligibilityResponse.kt` | baru | eligibility + request result | DTO | P0 |
| `data/remote/response/BorrowingResponse.kt` | ubah | +`bookCopyId`, `copyCode`, `conditionOnLoan`, `outcome` | DTO riwayat | P0 |
| `data/model/Book.kt` | ubah | +`copiesTotal`, `copiesAvailable`, `availability`, accessor | domain | P0 |
| `data/repository/BookRepository.kt` | ubah | mapping availability + `resolveQr` | data | P0 |
| `data/remote/ApiService.kt` | ubah (opsional) | tidak wajib; hanya bila resolver dipisah | API | P1 |
| `ui/viewmodel/BookDetailViewModel.kt` | ubah | +`availability`, `canBorrow`, `borrowBlockedReason` | state | P0 |
| `ui/screens/detail/BookDetailScreen.kt` | ubah | +ketersediaan dekat tombol, +`AvailabilitySection`, +dialog | UI | P0 |
| `ui/components/CopyAvailabilitySection.kt` | baru | section ketersediaan | UI | P1 |
| `ui/viewmodel/QrScannerViewModel.kt` | ubah | mode baru, `resolveCode`, hapus logika login QR | scanner | P0 |
| `ui/screens/scanner/QRScannerScreen.kt` | ubah | 4 mode permintaan, label, tombol kontekstual, input manual | scanner | P0 |
| `ui/navigation/Navigation.kt` | ubah | hapus `ScanMode.LOGIN`, default `CHECK_BOOK`, fallback mode | navigasi | P0 |
| `ui/screens/history/HistoryScreen.kt` | ubah | +baris `copy_code` | riwayat | P1 |
| `ui/components/BottomNavBar.kt` | **tidak diubah** | — | batasan | — |
| `ui/theme/**` | **tidak diubah** | — | batasan | — |
| `ui/screens/home/HomeScreen.kt`, `catalog/CatalogScreen.kt` | **tidak diubah** | — | batasan | — |
| `ui/screens/profile/**`, `fine/**`, `notification/**`, auth | **tidak diubah** | — | batasan | — |
| `ui/components/CameraQrScanner.kt`, `QrCodeDisplay.kt` | **tidak diubah** (kecuali bug yang menghalangi) | — | stabilitas | — |

---

## 14. Test Android (ringkas, detail di `09`)

| Jenis | Test |
|---|---|
| Unit | mapping `BookResponse` → domain (dengan/tanpa `copies_availability`) |
| Unit | `canBorrow` matrix (tersedia 0/1, sudah meminjam, bukan member) |
| Unit | `QrScannerViewModel` fallback mode `LOGIN`/`EXTEND` → `CHECK_BOOK` |
| Unit | `CopyEligibilityResponse` mapping: `can_request_*` tampil benar |
| Repository | `resolveQr` memetakan tipe `copy` vs `book` |
| Repository | `requestBorrow` mengirim `copy_code` bila ada |
| UI | Detail Buku menampilkan "Tersedia 2 dari 5" |
| UI | Tombol pinjam disabled saat `available=0` |
| UI | Tombol aksi scanner hanya tampil bila `can_request_*` |
| UI | Kartu hasil permintaan menampilkan status & eksemplar pilihan |
| UI | Riwayat menyembunyikan baris kode untuk transaksi lama |
| Negatif | `ALREADY_REQUESTED_TITLE` → pesan + buka Riwayat |
| Negatif | `REQUEST_LIMIT_REACHED` → pesan + tombol Buka Riwayat |
| Negatif | respons tanpa field baru tidak crash |

---

## 15. Checklist Android

- [ ] Tidak ada perubahan Beranda, Katalog, Profil, bottom nav, tema
- [ ] `ScanMode.LOGIN` dihapus dan tidak dapat dipanggil
- [ ] Semua field baru nullable + default
- [ ] `stock`/`available_stock` lama tetap dipakai Beranda/Katalog
- [ ] Anggota tidak dapat melihat `copy_code` unit lain
- [ ] Anggota tidak dapat mengubah status/kondisi/lokasi
- [ ] Anggota dapat mengajukan pinjam/kembali/perpanjang; **semua** berstatus pending
- [ ] Tidak ada aksi otomatis setelah scan (selalu lewat tombol konfirmasi)
- [ ] Tombol aksi hanya dirender dari `can_request_*`
- [ ] Anggota tidak dapat mengunci stok (tidak ada reservasi)
- [ ] Detail Buku tetap mempertahankan cover, bookmark, hati, buku serupa
- [ ] Riwayat tetap dapat menampilkan transaksi lama tanpa `copy_code`
- [ ] APK lama tetap berfungsi (kontrak respons aditif)
