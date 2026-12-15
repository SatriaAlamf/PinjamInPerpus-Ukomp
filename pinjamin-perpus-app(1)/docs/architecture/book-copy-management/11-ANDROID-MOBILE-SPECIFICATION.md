# 11 — ANDROID MOBILE SPECIFICATION

Status: **DESIGN ONLY.**
Basis: audit aktual `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/` (61 file `.kt`).

---

## 1. Stack Terverifikasi

| Komponen | Nilai | Bukti |
|---|---|---|
| Bahasa | Kotlin | — |
| UI | Jetpack Compose (Material 3) | `ui/theme/Theme.kt` |
| Kamera QR | CameraX + ML Kit barcode `17.3.0` | `ui/components/CameraQrScanner.kt` |
| HTTP | Retrofit + OkHttp + Gson | `data/remote/ApiService.kt` |
| Token storage | `EncryptedAuthStorage` + `AuthPreferences` | `data/local/` |
| Notifikasi | Firebase Messaging | `notification/PinjamInFirebaseMessagingService.kt` |
| Navigasi | Navigation Compose | `ui/navigation/Navigation.kt` |
| Endpoint | 73 fungsi di `ApiService` | — |

---

## 2. Prinsip Desain Mobile

| # | Prinsip |
|---|---|
| M-1 | Member **tidak pernah** melihat `copy_code`, `location`, atau riwayat peminjam sebelumnya |
| M-2 | QR eksemplar hanya dipakai di mode staff; member cukup memindai QR judul |
| M-3 | Scanner tetap berfungsi offline (ML Kit on-device); lookup gagal = state `Offline`, bukan crash |
| M-4 | Tidak ada mutasi status eksemplar dari mobile |
| M-5 | Semua tanggal ditampilkan WIB, terlepas dari timezone perangkat |

---

## 3. Perubahan Wajib pada Kode Aktual

### 3.1 Hapus `ScanMode.LOGIN` (C-10) — **PRIORITAS KEAMANAN**

Bukti masalah:

| Lokasi | Isi |
|---|---|
| `ui/screens/scanner/QRScannerScreen.kt:28-32` | `enum class ScanMode { LOGIN, BORROW, RETURN, EXTEND }` |
| `ui/viewmodel/QrScannerViewModel.kt:100-127` | `handleLoginScan()` membaca `jsonObject.get("password")` |
| `ui/viewmodel/QrScannerViewModel.kt:57-58` | `pendingLoginEmail`, `pendingLoginPassword` disimpan di ViewModel |
| `web-staff-vite/src/views/MembersView.vue:217-226` | Web **menanamkan** password ke QR member yang dapat diunduh sebagai PNG |
| `ui/screens/profile/ProfileScreen.kt:494-499` | QR kartu member versi mobile **tidak** memuat password |

Risiko: password plaintext tercetak pada kartu anggota, tersimpan di galeri, dan terbaca siapa pun yang memindai kartu.

**Tindakan:**

1. Hapus nilai `LOGIN` dari `ScanMode`.
2. Hapus `handleLoginScan()`, `pendingLoginEmail`, `pendingLoginPassword`, `ScanResultState.LoginData`, `clearLoginSuccess()`.
3. Hapus `LoginDataContent` di `QRScannerScreen.kt`.
4. Ubah label `ScanMode.LOGIN -> "Login QR Code"` (baris 66) dan hint (baris 172).
5. Ganti QR member menjadi payload non-sensitif (lihat §5).

> Ini **bukan** fitur baru — ini penghapusan jalur berbahaya yang saat ini tidak berfungsi.

### 3.2 Perbaiki `CameraQrScanner.kt`

| Masalah | Perbaikan |
|---|---|
| Tidak ada debounce → QR sama diproses berulang | Simpan `lastValue` + `lastTimestamp`; abaikan bila sama dalam 1500 ms |
| `unbindAll()` tidak dipanggil | Panggil di `DisposableEffect.onDispose` |
| Analisis berjalan saat lifecycle tidak aktif | Ikat ke `LocalLifecycleOwner` |
| Tidak ada indikator "terlalu dekat/jauh" | Tambah hint overlay (opsional) |

### 3.3 `ApiConfig.kt`

| Masalah | Perbaikan |
|---|---|
| Base URL ngrok hardcoded | Pindah ke `BuildConfig` / `local.properties`, berbeda per `buildType` |
| `HttpLoggingInterceptor(BODY)` selalu aktif | `level = if (BuildConfig.DEBUG) BODY else NONE` |

Ini di luar scope copy management, tapi **wajib** sebelum fitur eksemplar menyentuh produksi karena log akan memuat `copy_code` dan token.

---

## 4. Perubahan Model Data

### 4.1 `data/model/Book.kt`

Tambah field **opsional** (nullable, default aman):

```kotlin
data class Book(
    // ... field existing
    val totalCopies: Int? = null,
    val availableCopies: Int? = null,
    val copiesSummary: CopiesSummary? = null,
)

data class CopiesSummary(
    val available: Int = 0,
    val onLoan: Int = 0,
    val reserved: Int = 0,
    val maintenance: Int = 0,
    val lost: Int = 0,
    val retired: Int = 0,
)
```

Aturan: **jangan** menghapus `stock`/`availableStock`. Fallback berjenjang:

```kotlin
val displayAvailable: Int
    get() = availableCopies ?: availableStock ?: 0
```

### 4.2 `BookDetailResponse` / `CatalogResponse`

Tambah `available_copies`. Tidak ada field eksemplar lain.

### 4.3 Status peminjaman

`BorrowingResponse.status` saat ini dipetakan ke enum lokal yang lebih sempit (`active/returned/overdue/borrowed`). Backend punya 6 nilai. Perbaiki:

```kotlin
enum class BorrowingStatus {
    PENDING, ACTIVE, WAITING_RETURN, RETURNED, OVERDUE, CANCELLED, UNKNOWN;

    companion object {
        fun from(raw: String?): BorrowingStatus = when (raw?.lowercase()) {
            "pending"        -> PENDING
            "active"         -> ACTIVE
            "waiting_return" -> WAITING_RETURN
            "returned"       -> RETURNED
            "overdue"        -> OVERDUE
            "cancelled"      -> CANCELLED
            else             -> UNKNOWN
        }
    }
}
```

Alasan: tanpa `UNKNOWN`, nilai baru dari backend akan membuat `when` tidak ekshaustif atau crash.

---

## 5. Format QR yang Dipakai Mobile

### 5.1 QR kartu member (menggantikan format berpassword)

```json
{
  "type": "member",
  "v": 2,
  "id": 3,
  "member_id": "M-2024-003",
  "name": "Budi Santoso"
}
```

**Tidak ada** `email`, **tidak ada** `password`. `id` dipakai staff untuk membuka profil di dashboard.

Kompatibilitas: staff tetap bisa memindai QR lama (`type=member` dengan `password`) — resolver backend mengabaikan field `password` dan mengembalikan peringatan `legacy_member_qr_contains_password`.

### 5.2 QR eksemplar

```json
{ "t": "copy", "v": 1, "c": "PIP-EX-0007-0003" }
```

Atau kode polos `PIP-EX-0007-0003` bila stiker dicetak tanpa JSON (lebih pendek, QR lebih jarang).

Mobile **tidak** perlu membuat QR eksemplar — itu tugas web/staff (`14-QR-AND-STICKER-SPECIFICATION.md`). Mobile hanya perlu **membaca**.

---

## 6. Perubahan `QrScannerViewModel`

### 6.1 Mode setelah perubahan

```kotlin
enum class ScanMode { BORROW, RETURN, EXTEND }
```

### 6.2 Resolusi QR terpusat

Ganti `findBookFromQr()` dengan pemanggilan endpoint resolver backend:

```kotlin
private suspend fun resolveQr(raw: String): ResolveResult =
    repository.resolveQr(raw)   // GET /api/staff/scan/resolve?code=...
```

> **Catatan penting:** endpoint resolver berada di grup `staff-only`. Member **tidak** boleh memanggilnya. Karena itu mobile member **tetap** memakai resolusi lokal untuk QR judul, dan hanya membaca `type` untuk membedakan QR member vs QR buku.

### 6.3 Perilaku per mode (member)

| Mode | Input diterima | Aksi |
|---|---|---|
| `BORROW` | QR `type=book` | Tampilkan detail → `POST /api/mobile/borrowings/request` |
| `BORROW` | QR `type=copy` | **Tolak** dengan pesan "QR ini untuk petugas" |
| `BORROW` | QR `type=member` | Tolak: "Ini QR member, bukan buku" (sudah ada) |
| `RETURN` | QR `type=book` | Cari peminjaman aktif **milik user sendiri** untuk judul itu |
| `RETURN` | QR `type=copy` | Tolak, arahkan ke petugas |
| `EXTEND` | QR `type=book` | Cari peminjaman aktif milik sendiri → ajukan perpanjangan |

### 6.4 Perbaikan `findActiveBorrowingForBook()`

Bug aktual (`QrScannerViewModel.kt:250`): mencari peminjaman aktif berdasarkan `bookId` saja. Bila member meminjam 2 eksemplar judul sama (dilarang RULE-05, tapi data lama bisa ada), hasil ambigu.

Perbaikan: filter juga `memberId == currentUserId`.

---

## 7. Layar yang Berubah

| Layar | Perubahan | Prioritas |
|---|---|---|
| `QRScannerScreen.kt` | Hapus mode LOGIN, tambah penolakan `type=copy` | **Must** |
| `BookDetailScreen.kt` | Tampilkan "3 dari 5 eksemplar tersedia" dari `availableCopies`/`totalCopies` | Must |
| `HomeScreen.kt` | Sama untuk kartu buku | Should |
| `HistoryScreen.kt` | Tampilkan `copy_code`? **Tidak** — cukup judul. Tapi tampilkan kondisi saat kembali bila ada | Should |
| `ProfileScreen.kt` | Ganti payload QR (hapus password bila ada) | **Must** |
| `HelpScreen.kt` | Perbarui FAQ: reservasi **belum tersedia** (GAP-03) | Should |

### 7.1 Detail tampilan ketersediaan

```
┌──────────────────────────────────┐
│ Laskar Pelangi                   │
│ Andrea Hirata · 2005             │
│                                  │
│ Tersedia                         │
│ ●●●○○   3 dari 5 eksemplar       │
│                                  │
│ [ Pinjam ]                       │
└──────────────────────────────────┘
```

Aturan:
- `●` = tersedia, `○` = tidak tersedia.
- Jumlah titik dibatasi maksimal 10; di atas itu tampilkan angka saja.
- Bila `availableCopies == 0` → tombol `Pinjam` disabled dengan label `Stok Habis`.

---

## 8. Layar Baru yang **Tidak** Dibuat

| Layar | Alasan |
|---|---|
| Manajemen eksemplar | Itu domain web staff |
| Inspeksi / stock opname | Butuh kamera terus-menerus + tabel lebar → web tablet |
| Maintenance | Web staff |
| Cetak label | Web staff |

> Mobile member tetap **read-only** terhadap eksemplar. Ini menjaga permukaan serangan tetap kecil.

---

## 9. Perubahan `ApiService` (mobile)

| Aksi | Endpoint | Status |
|---|---|---|
| Ketersediaan detail | `GET /api/mobile/catalog/{id}/availability` | **baru** |
| Ajukan pinjam | `POST /api/mobile/borrowings/request` | ada, **tanpa** `book_copy_id` — server memilih eksemplar (M-1, ADR-009) |
| Ajukan kembali | `POST /api/mobile/borrowings/{id}/return-request` | ada |
| Ajukan perpanjangan | `POST /api/mobile/borrowings/{id}/extend` | ada |

Tidak ada endpoint staff yang boleh ditambahkan ke `ApiService` mobile.

---

## 10. Penanganan Kondisi Gagal

| Kondisi | Perilaku UI |
|---|---|
| Scan QR eksemplar di mode member | Snackbar: "QR ini hanya untuk petugas perpustakaan" |
| Scan QR member di mode pinjam | Error state (sudah ada) |
| Server 409 `COPY_NOT_AVAILABLE` | Dialog: "Eksemplar baru saja dipinjam orang lain. Coba judul lain." |
| Server 403 `MEMBER_HAS_FINES` | Dialog dengan nominal tunggakan + tombol "Bayar Denda" |
| Offline saat lookup | State `Offline` + tombol "Coba Lagi"; scanner tetap aktif |
| QR tidak dikenali | "QR tidak dikenali. Pastikan Anda memindai QR resmi perpustakaan." |
| QR format lama `type=book` | Tetap berfungsi (kompatibilitas) |

---

## 11. Test yang Harus Ada

| # | Test | Jenis |
|---|---|---|
| 1 | `ScanMode.LOGIN` tidak ada di enum | unit |
| 2 | `processQrCode` dengan `type=copy` pada mode BORROW → error state | unit |
| 3 | `processQrCode` dengan payload lama `type=book` → sukses | unit |
| 4 | `BorrowingStatus.from("waiting_return")` → `WAITING_RETURN` | unit |
| 5 | `BorrowingStatus.from("nilai_baru")` → `UNKNOWN` (tidak crash) | unit |
| 6 | `displayAvailable` fallback: `availableCopies=null, availableStock=3` → 3 | unit |
| 7 | Scan ganda < 1500 ms diabaikan | instrumented |
| 8 | QR kartu member tidak memuat `password` | unit (string assertion) |

---

## 12. Ringkasan Dampak

| Area | File disentuh | Risiko |
|---|---|---|
| Scanner | 3 | sedang (kamera) |
| Model | 2 | rendah (aditif) |
| Layar | 5 | rendah |
| Konfigurasi | 1 | rendah |
| **Total** | **11** | — |

Tidak ada perubahan arsitektur. Tidak ada dependency baru.
