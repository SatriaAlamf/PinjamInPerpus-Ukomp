# 05 — APPLICATION & DASHBOARD UI/UX

> Bagian dari blueprint konsolidasi. **ANALYSIS & DESIGN ONLY** — tidak ada komponen atau layar yang diimplementasikan.

Cakupan: prinsip UI lintas platform, peta navigasi, seluruh perubahan Android (member), delapan halaman baru dashboard web, perubahan halaman existing, delapan komponen baru, matriks state, perbedaan tampilan per role, serta spesifikasi QR & stiker.

Basis bukti: `mobileandroid/app/src/main/java/com/pinjaminperpus/mobile_android/` (61 file `.kt`), `web-staff-vite/` (Vue 3.5 + TS + Vite rolldown + Pinia + Tailwind 3.4).

---

## 1. Prinsip UI/UX Lintas Platform

| # | Prinsip | Konsekuensi |
|---|---|---|
| U-1 | **Mobile = member, web = staff** | Tidak ada layar manajemen eksemplar di Android; tidak ada halaman eksemplar untuk member di web |
| U-2 | **Tidak ada design system baru** | Web memakai `BaseButton`, `BaseBadge`, `BaseModal`, `DataTable`, `ConfirmDialog`, `WebcamCapture`; Android memakai Compose Material 3 existing |
| U-3 | **Tidak ada dependency UI baru** | Web: `qrcode.vue`, `jspdf`, `xlsx` sudah ada; scanner memakai `BarcodeDetector` native + keyboard wedge. Android: CameraX + ML Kit sudah ada |
| U-4 | **Status tidak pernah dibedakan warna saja** | Badge selalu berisi teks (A-2) |
| U-5 | **QR bukan kredensial** | QR hanya `copy_code`; tidak ada password/email/token di QR mana pun |
| U-6 | **Satu transisi = satu tombol** | Tidak ada aksi gabungan yang menyembunyikan dua perubahan status |
| U-7 | **Validasi klien hanya UX** | Server tetap memvalidasi ulang seluruh aturan |
| U-8 | **State wajib lengkap** | loading / empty / success / error / offline / partial ditangani eksplisit, bukan `catch {}` kosong |
| U-9 | **Waktu selalu WIB** | Terlepas dari timezone perangkat (M-5) |
| U-10 | **Angka turunan tidak disimpan di klien** | `available_copies` dari server, bukan `stock - borrowed` |

Prinsip mobile (M-1..M-5) dan web (W-1..W-5) tetap berlaku dan dirujuk di §3 dan §4.

| # | Prinsip mobile | Sumber |
|---|---|---|
| M-1 | Member **tidak pernah** melihat `copy_code`, `location`, atau riwayat peminjam sebelumnya | §3.4, §8 |
| M-2 | QR eksemplar hanya dipakai di mode staff; member cukup memindai QR judul | §3.5 |
| M-3 | Scanner tetap berfungsi offline (ML Kit on-device); lookup gagal = state `Offline`, bukan crash | §3.10 |
| M-4 | Tidak ada mutasi status eksemplar dari mobile | §3.8 |
| M-5 | Semua tanggal ditampilkan WIB, terlepas dari timezone perangkat | §3.7 |

| # | Prinsip web | Sumber |
|---|---|---|
| W-1 | Pertahankan design system emerald (`primary-*`), `BaseModal`, `DataTable`, `BaseButton` | §6.1 |
| W-2 | Jangan tambah dependency baru bila `WebcamCapture` + `qrcode.vue` + `jspdf` cukup | §4.4 |
| W-3 | Semua halaman baru memakai `MainLayout` + pola `isLoading`/`error`/empty yang konsisten | §6.3 |
| W-4 | Satu sumber kebenaran tipe: `src/types/index.ts`, bukan duplikat di `services/*` | §5 |
| W-5 | Menu sidebar difilter berdasarkan `authStore.user.role` | §8 |

---

## 2. Peta Navigasi & Hierarki Halaman

| Platform | Halaman | Route | Role | Tujuan |
|---|---|---|---|---|
| Web | Dashboard | `/` (`DashboardView.vue`) | admin, petugas/staff | Ringkasan + 2 kartu baru ("Eksemplar Perlu Perawatan", "Belum Berlabel") |
| Web | Buku | `/books` (`BooksView.vue`) | admin, petugas/staff | Kolom `stock` → "Eksemplar" `available_copies/total_copies`; tautan "Kelola Eksemplar" |
| Web | Editor buku | `/books/:id` (`BookEditorView.vue`) | admin, petugas/staff | Tab "Eksemplar" ringkas |
| Web | **Daftar Eksemplar** | `/copies` (`CopiesView.vue`) | admin, petugas/staff | Registrasi + pencarian eksemplar |
| Web | **Detail Eksemplar** | `/copies/:id` (`CopyDetailView.vue`) | admin, petugas/staff | Kondisi, lokasi, label, riwayat |
| Web | **Scan Center** | `/scan` (`ScanCenterView.vue`) | admin, petugas/staff | Checkout & checkin via QR |
| Web | **Inspeksi** | `/inspections` (`InspectionsView.vue`) | admin, petugas/staff | Daftar sesi stock opname |
| Web | **Jalankan Inspeksi** | `/inspections/:id` (`InspectionRunView.vue`) | admin, petugas/staff | Eksekusi scan per sesi |
| Web | **Perawatan** | `/maintenance` (`MaintenanceView.vue`) | admin, petugas/staff | Kasus kerusakan |
| Web | **Cetak Label** | `/labels` (`LabelPrintView.vue`) | admin, petugas/staff | Pratinjau grid A4 + cetak |
| Web | **Lokasi Rak** | `/locations` (`LocationsView.vue`) | admin, petugas/staff | CRUD lokasi |
| Web | Transaksi | `/transactions` (`TransactionsView.vue`) | admin, petugas/staff | Tambah kolom `copy_code` |
| Web | Konfirmasi | `/confirmations` (`ConfirmationsView.vue`) | admin, petugas/staff | Antrean pinjam + `copy_code` |
| Web | Anggota | `/members` (`MembersView.vue`) | admin, petugas/staff | QR member tanpa password |
| Web | Laporan | `/reports` (`ReportsView.vue`) | admin, petugas/staff | `available_copies` |
| Web | Pengguna | `/users` | **admin** | Tidak berubah |
| Web | Pengaturan | `/settings` | **admin** | Tidak berubah |
| Android | Home | `HomeScreen` | member | Kartu buku + ketersediaan |
| Android | Katalog | `CatalogScreen` | member | Daftar judul |
| Android | Detail buku | `BookDetailScreen` | member | "3 dari 5 eksemplar tersedia" |
| Android | Scanner | `QRScannerScreen` | member | Mode BORROW/RETURN/EXTEND saja |
| Android | Riwayat | `HistoryScreen` | member | Judul + kondisi saat kembali |
| Android | Profil | `ProfileScreen` | member | QR kartu member non-sensitif |
| Android | Bantuan | `HelpScreen` | member | FAQ (reservasi belum tersedia) |

Hierarki web: `MainLayout` → sidebar (difilter role) → view. Tidak ada nested route kecuali `copies/:id` dan `inspections/:id`.

Hierarki Android: `Navigation.kt` (Navigation Compose) → bottom bar (Home, Katalog, Riwayat, Profil) + FAB scan.

> Sidebar wajib menambah 4 menu (`Eksemplar`, `Scan`, `Inspeksi`, `Label`) dan memfilter berdasarkan `ROLE_MATRIX` (§4.1). Menu `Perawatan` dan `Lokasi` juga ditambahkan → total 6 menu baru di sidebar.

---

## 3. Aplikasi Android

### 3.1 Stack terverifikasi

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

### 3.2 Prinsip desain mobile

M-1..M-5 (§1) adalah batas keras. Turunannya:

| # | Aturan tampilan |
|---|---|
| MD-1 | Tidak ada `copy_code` di layar member mana pun |
| MD-2 | Tidak ada nama/lokasi rak di layar member |
| MD-3 | Tidak ada nama peminjam lain di riwayat |
| MD-4 | Tombol aksi selalu satu tujuan (pinjam **atau** kembali **atau** perpanjang, sesuai mode) |
| MD-5 | Error server ditampilkan sebagai dialog dengan kode mesin di baris kecil (mis. `COPY_NOT_AVAILABLE`) agar staff bisa mendiagnosis |
| MD-6 | Scanner tidak pernah memblokir UI thread; indikator `isProcessing` selalu terlihat |

### 3.3 Perubahan wajib pada kode aktual (hapus `ScanMode.LOGIN` C-10, `CameraQrScanner.kt`, `ApiConfig.kt`) — kode verbatim

#### 3.3.1 Hapus `ScanMode.LOGIN` (C-10) — **PRIORITAS KEAMANAN**

Bukti masalah:

| Lokasi | Isi |
|---|---|
| `ui/screens/scanner/QRScannerScreen.kt:28-32` | `enum class ScanMode { LOGIN, BORROW, RETURN, EXTEND }` |
| `ui/viewmodel/QrScannerViewModel.kt:100-127` | `handleLoginScan()` membaca `jsonObject.get("password")` |
| `ui/viewmodel/QrScannerViewModel.kt:57-58` | `pendingLoginEmail`, `pendingLoginPassword` disimpan di ViewModel |
| `web-staff-vite/src/views/MembersView.vue:217-226` | Web **menanamkan** password ke QR member yang dapat diunduh sebagai PNG |
| `ui/screens/profile/ProfileScreen.kt:494-499` | QR kartu member versi mobile **tidak** memuat password |

Kode aktual (verbatim, `QRScannerScreen.kt:28-32`):

```kotlin
enum class ScanMode {
    LOGIN,
    BORROW,
    RETURN,
    EXTEND
}
```

Kode aktual (verbatim, `QrScannerViewModel.kt`):

```kotlin
    // Temporary storage for pending actions
    private var pendingBookDetail: BookDetailResponse? = null
    private var pendingBorrowing: BorrowingResponse? = null
    private var pendingLoginEmail: String? = null
    private var pendingLoginPassword: String? = null
    private var currentMode: ScanMode = ScanMode.BORROW
```

```kotlin
                when (mode) {
                    ScanMode.LOGIN -> handleLoginScan(jsonObject, qrData)
                    ScanMode.BORROW -> handleBorrowScan(jsonObject, qrData, type)
                    ScanMode.RETURN -> handleReturnScan(jsonObject, qrData, type)
                    ScanMode.EXTEND -> handleExtendScan(jsonObject, qrData, type)
                }
```

```kotlin
    private suspend fun handleLoginScan(jsonObject: JsonObject?, qrData: String) {
        if (jsonObject == null || jsonObject.get("type")?.asString != "member") {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Tidak Valid",
                message = "QR Code ini bukan QR member. Gunakan QR Code dari kartu anggota digital Anda."
            )
            return
        }

        val email = jsonObject.get("email")?.asString
        val password = jsonObject.get("password")?.asString

        if (email.isNullOrEmpty() || password.isNullOrEmpty()) {
            _scanResult.value = ScanResultState.Error(
                title = "QR Code Tidak Lengkap",
                message = "QR Code member tidak memiliki data login. Silakan login manual atau minta petugas memperbarui QR Code."
            )
            return
        }

        pendingLoginEmail = email
        pendingLoginPassword = password

        _scanResult.value = ScanResultState.LoginData(
            email = email,
            password = password
        )
    }
```

Risiko: password plaintext tercetak pada kartu anggota, tersimpan di galeri, dan terbaca siapa pun yang memindai kartu. Ini SEC-01 + SEC-02 di `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` dan `04-BACKEND-AND-API-SPECIFICATION.md` §11.1 serta `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §8.4.

**Tindakan:**

1. Hapus nilai `LOGIN` dari `ScanMode`.
2. Hapus `handleLoginScan()`, `pendingLoginEmail`, `pendingLoginPassword`, `ScanResultState.LoginData`, `clearLoginSuccess()`.
3. Hapus `LoginDataContent` di `QRScannerScreen.kt`.
4. Ubah label `ScanMode.LOGIN -> "Login QR Code"` (baris 66) dan hint (baris 172).
5. Ganti QR member menjadi payload non-sensitif (§3.5).

Target (verbatim dari §3.6.1):

```kotlin
enum class ScanMode { BORROW, RETURN, EXTEND }
```

> Ini **bukan** fitur baru — ini penghapusan jalur berbahaya yang saat ini tidak berfungsi.

#### 3.3.2 Perbaiki `CameraQrScanner.kt`

| Masalah | Perbaikan |
|---|---|
| Tidak ada debounce → QR sama diproses berulang | Simpan `lastValue` + `lastTimestamp`; abaikan bila sama dalam 1500 ms |
| `unbindAll()` tidak dipanggil | Panggil di `DisposableEffect.onDispose` |
| Analisis berjalan saat lifecycle tidak aktif | Ikat ke `LocalLifecycleOwner` |
| Tidak ada indikator "terlalu dekat/jauh" | Tambah hint overlay (opsional) |

Bukti aktual: `DisposableEffect(Unit)` ada di baris 77, `cameraProvider.unbindAll()` hanya di dalam blok pemasangan (baris 146), `lifecycleOwner` diambil dari `LocalLifecycleOwner.current` (baris 43) tetapi `ImageAnalysis` tidak diikat ke lifecycle. Akibatnya analyzer terus berjalan setelah layar ditinggalkan.

#### 3.3.3 `ApiConfig.kt`

| Masalah | Perbaikan |
|---|---|
| Base URL ngrok hardcoded | Pindah ke `BuildConfig` / `local.properties`, berbeda per `buildType` |
| `HttpLoggingInterceptor(BODY)` selalu aktif | `level = if (BuildConfig.DEBUG) BODY else NONE` |

Kode aktual (verbatim):

```kotlin
    // Ngrok URL (akses langsung dari HP tanpa adb reverse / satu WiFi)
    private const val NGROK_BASE_URL = "https://survival-unscathed-luridness.ngrok-free.dev"
    private const val USE_NGROK = true
```

```kotlin
        val loggingInterceptor = HttpLoggingInterceptor().apply {
            level = HttpLoggingInterceptor.Level.BODY
        }
```

Ini di luar scope copy management, tapi **wajib** sebelum fitur eksemplar menyentuh produksi karena log akan memuat `copy_code` dan token (SEC-05, SEC-09).

### 3.4 Perubahan model data (`Book.kt`, `BookDetailResponse`/`CatalogResponse`, status peminjaman)

#### 3.4.1 `data/model/Book.kt`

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

Alasan fallback: klien lama harus tetap jalan selama masa transisi dual-write (`03-DATABASE-AND-MIGRATION-DESIGN.md` §3, `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §5).

#### 3.4.2 `BookDetailResponse` / `CatalogResponse`

Tambah `available_copies`. Tidak ada field eksemplar lain — **tidak** `copy_code`, **tidak** `location`, **tidak** daftar eksemplar (M-1).

#### 3.4.3 Status peminjaman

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

Alasan: tanpa `UNKNOWN`, nilai baru dari backend akan membuat `when` tidak ekshaustif atau crash. `WAITING_RETURN` wajib ada karena alur `waiting_return` adalah status nyata backend (C-11 di `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md`).

### 3.5 Format QR yang dipakai mobile (kartu member baru, QR eksemplar) + format lama yang tetap dikenali

#### 3.5.1 QR kartu member (menggantikan format berpassword)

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

#### 3.5.2 QR eksemplar

```json
{ "t": "copy", "v": 1, "c": "PIP-EX-0007-0003" }
```

Atau kode polos `PIP-EX-0007-0003` bila stiker dicetak tanpa JSON (lebih pendek, QR lebih jarang). Format utama stiker adalah kode polos (§9.1, Q-01).

Mobile **tidak** perlu membuat QR eksemplar — itu tugas web/staff (§9). Mobile hanya perlu **membaca**.

#### 3.5.3 Format lama yang tetap dikenali mobile

| Payload | Perlakuan mobile |
|---|---|
| `{"type":"book","id":7,"isbn":"...","title":"..."}` | Tetap berfungsi; resolusi lokal ke `Book` |
| `{"type":"member","id":3,"member_id":"M-003","name":"..."}` | Dikenali sebagai QR member; ditolak di mode pinjam/kembali |
| `{"type":"member",...,"password":"..."}` | Dikenali sebagai QR member; field `password` **diabaikan**; mobile tidak melakukan login |
| `PIP-EX-0007-0003` | Ditolak di mode member: "QR ini untuk petugas" |
| `{"t":"copy","v":1,"c":"..."}` | Ditolak di mode member: "QR ini untuk petugas" |

### 3.6 `QrScannerViewModel`: mode setelah perubahan, resolusi QR terpusat, perilaku per mode, perbaikan `findActiveBorrowingForBook()`

#### 3.6.1 Mode setelah perubahan

```kotlin
enum class ScanMode { BORROW, RETURN, EXTEND }
```

#### 3.6.2 Resolusi QR terpusat

Ganti `findBookFromQr()` dengan pemanggilan endpoint resolver backend:

```kotlin
private suspend fun resolveQr(raw: String): ResolveResult =
    repository.resolveQr(raw)   // GET /api/staff/scan/resolve?code=...
```

> **Catatan penting:** endpoint resolver berada di grup `staff-only`. Member **tidak** boleh memanggilnya. Karena itu mobile member **tetap** memakai resolusi lokal untuk QR judul, dan hanya membaca `type` untuk membedakan QR member vs QR buku.

Konsekuensi: `resolveQr()` hanya boleh dipakai bila build mobile diberi hak staff. Untuk build member, jalur resolusi tetap lokal (`findBookFromQr()` dipertahankan) dan `resolveQr()` tidak dipanggil. **[ASUMSI]** hanya ada satu varian build mobile (member), sehingga `resolveQr()` di atas tidak dipakai dan boleh tidak ditambahkan. Lihat §3.8.

#### 3.6.3 Perilaku per mode (member)

| Mode | Input diterima | Aksi |
|---|---|---|
| `BORROW` | QR `type=book` | Tampilkan detail → `POST /api/mobile/borrowings/request` |
| `BORROW` | QR `type=copy` | **Tolak** dengan pesan "QR ini untuk petugas" |
| `BORROW` | QR `type=member` | Tolak: "Ini QR member, bukan buku" (sudah ada) |
| `RETURN` | QR `type=book` | Cari peminjaman aktif **milik user sendiri** untuk judul itu |
| `RETURN` | QR `type=copy` | Tolak, arahkan ke petugas |
| `EXTEND` | QR `type=book` | Cari peminjaman aktif milik sendiri → ajukan perpanjangan |

Tambahan wajib: QR `type=copy` ditolak di **semua** mode member dengan Snackbar "QR ini hanya untuk petugas perpustakaan", bukan error state yang memblokir scanner (§3.11).

#### 3.6.4 Perbaikan `findActiveBorrowingForBook()`

Bug aktual (`QrScannerViewModel.kt:250`): mencari peminjaman aktif berdasarkan `bookId` saja. Bila member meminjam 2 eksemplar judul sama (dilarang RULE-05, tapi data lama bisa ada), hasil ambigu.

Perbaikan: filter juga `memberId == currentUserId`.

Aturan tambahan: bila hasil filter > 1 baris, pilih `due_date` terdekat dan tampilkan peringatan "Ada lebih dari satu peminjaman aktif untuk judul ini — hubungi petugas". Jangan pernah memilih baris milik member lain (SEC-07 analog di mobile).

### 3.7 Layar yang berubah (termasuk tampilan ketersediaan per eksemplar)

| Layar | Perubahan | Prioritas |
|---|---|---|
| `QRScannerScreen.kt` | Hapus mode LOGIN, tambah penolakan `type=copy` | **Must** |
| `BookDetailScreen.kt` | Tampilkan "3 dari 5 eksemplar tersedia" dari `availableCopies`/`totalCopies` | Must |
| `HomeScreen.kt` | Sama untuk kartu buku | Should |
| `HistoryScreen.kt` | Tampilkan `copy_code`? **Tidak** — cukup judul. Tapi tampilkan kondisi saat kembali bila ada | Should |
| `ProfileScreen.kt` | Ganti payload QR (hapus password bila ada) | **Must** |
| `HelpScreen.kt` | Perbarui FAQ: reservasi **belum tersedia** (GAP-03) | Should |

#### 3.7.1 Detail tampilan ketersediaan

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

#### 3.7.2 Varian kartu di `HomeScreen.kt`

```
┌──────────────────────────────────┐
│ [cover]  Laskar Pelangi          │
│          Andrea Hirata           │
│          ●●●○○  3/5 tersedia     │
└──────────────────────────────────┘
```

Bila `copiesSummary == null` (klien lama / backend lama) → tampilkan `displayAvailable` + total bila ada; bila keduanya null, **jangan** tampilkan baris ketersediaan sama sekali (bukan "0 tersedia").

#### 3.7.3 `HistoryScreen.kt`

```
┌────────────────────────────────────────┐
│ Laskar Pelangi                         │
│ Dipinjam 08 Nov · Kembali 15 Nov       │
│ Kondisi saat kembali: Cukup            │
└────────────────────────────────────────┘
```

Kondisi saat kembali hanya muncul bila `outcome == returned` dan `condition_in != null`. Bila `outcome == lost`, tampilkan "Dilaporkan hilang" tanpa detail kondisi.

### 3.8 Layar baru yang TIDAK dibuat + alasan

| Layar | Alasan |
|---|---|
| Manajemen eksemplar | Itu domain web staff |
| Inspeksi / stock opname | Butuh kamera terus-menerus + tabel lebar → web tablet |
| Maintenance | Web staff |
| Cetak label | Web staff |

> Mobile member tetap **read-only** terhadap eksemplar. Ini menjaga permukaan serangan tetap kecil.

Tambahan yang juga **tidak** dibuat:

| Tidak dibuat | Alasan |
|---|---|
| Mode staff di mobile | Tidak diminta; menambah permukaan otorisasi di klien yang tidak bisa diaudit |
| Pilihan eksemplar oleh member | M-1 + ADR-009: server memilih eksemplar |
| Halaman lokasi rak | M-1 |
| Login via QR (dalam bentuk apa pun) | SEC-01/SEC-02; fitur dihapus, bukan diperbaiki |

### 3.9 Perubahan `ApiService` (mobile)

| Aksi | Endpoint | Status |
|---|---|---|
| Ketersediaan detail | `GET /api/mobile/catalog/{id}/availability` | **baru** |
| Ajukan pinjam | `POST /api/mobile/borrowings/request` | ada, **tanpa** `book_copy_id` — server memilih eksemplar (M-1, ADR-009) |
| Ajukan kembali | `POST /api/mobile/borrowings/{id}/return-request` | ada |
| Ajukan perpanjangan | `POST /api/mobile/borrowings/{id}/extend` | ada |

Tidak ada endpoint staff yang boleh ditambahkan ke `ApiService` mobile.

> **ME-3 (review):** §3.9 versi awal menyuruh mobile mengirim `book_copy_id`. Dihapus — server memilih eksemplar (ADR-009). Jangan menambah field itu kembali.

Kontrak `GET /api/mobile/catalog/{id}/availability` ada di `04-BACKEND-AND-API-SPECIFICATION.md` §7. Bentuk respons yang dipakai UI: `total_copies`, `available_copies`, dan opsional `copies_summary` (enam angka). Tidak ada `copy_code`.

### 3.10 State: loading / empty / success / error / offline

| State | Layar | Tampilan |
|---|---|---|
| `loading` | Detail buku | Skeleton kartu + baris ketersediaan abu |
| `empty` | Katalog / riwayat | Ilustrasi + teks "Belum ada data" + tombol "Muat Ulang" |
| `success` | Detail buku | Titik ketersediaan + tombol `Pinjam` |
| `error` | Semua | Dialog/error state dengan judul, pesan, kode mesin kecil, tombol "Coba Lagi" |
| `offline` | Scanner & detail | State `Offline` + tombol "Coba Lagi"; scanner tetap aktif (M-3) |
| `partial` | Detail buku (ketersediaan gagal, detail sukses) | Detail tampil normal, baris ketersediaan diganti "Ketersediaan tidak dapat dimuat" — **jangan** blanking seluruh layar |

Aturan teknis:

| # | Aturan |
|---|---|
| MS-1 | `isProcessing` mencegah submit ganda; tombol utama disabled selama proses |
| MS-2 | Scanner tidak pernah masuk state error permanen; setelah error, kamera tetap hidup |
| MS-3 | `offline` dibedakan dari `error` 5xx: offline = tidak ada koneksi (`IOException`), 5xx = server error |
| MS-4 | Semua state dapat dicapai ulang lewat "Coba Lagi" tanpa restart aplikasi |

### 3.11 Penanganan kondisi gagal

| Kondisi | Perilaku UI |
|---|---|
| Scan QR eksemplar di mode member | Snackbar: "QR ini hanya untuk petugas perpustakaan" |
| Scan QR member di mode pinjam | Error state (sudah ada) |
| Server 409 `COPY_NOT_AVAILABLE` | Dialog: "Eksemplar baru saja dipinjam orang lain. Coba judul lain." |
| Server 403 `MEMBER_HAS_FINES` | Dialog dengan nominal tunggakan + tombol "Bayar Denda" |
| Offline saat lookup | State `Offline` + tombol "Coba Lagi"; scanner tetap aktif |
| QR tidak dikenali | "QR tidak dikenali. Pastikan Anda memindai QR resmi perpustakaan." |
| QR format lama `type=book` | Tetap berfungsi (kompatibilitas) |

Tambahan:

| Kondisi | Perilaku UI |
|---|---|
| 409 `COPY_ALREADY_ON_LOAN` (double-loan DB) | Dialog sama dengan `COPY_NOT_AVAILABLE`; jangan tampilkan kode mentah |
| 409 `INVALID_INSPECTION_RESULT` | Tidak mungkin dari mobile (mobile tidak melakukan inspeksi) |
| 429 rate limit | Dialog "Terlalu banyak percobaan. Tunggu sebentar." + disable tombol 30 s |
| 401 | Logout paksa + arahkan ke login; hapus token tersimpan |
| 503 `FEATURE_DISABLED` | Banner "Fitur eksemplar belum aktif" — tombol pinjam disembunyikan |
| 500 | "Terjadi kesalahan server" + kode mesin bila ada |

Katalog kode error kanonik: `04-BACKEND-AND-API-SPECIFICATION.md` §7.

### 3.12 Test yang harus ada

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

Tambahan wajib:

| # | Test | Jenis |
|---|---|---|
| 9 | `findActiveBorrowingForBook()` mengembalikan `null` bila peminjaman aktif milik member lain | unit |
| 10 | `availableCopies == 0` → tombol `Pinjam` disabled berlabel `Stok Habis` | UI test |
| 11 | State `Offline` muncul saat `IOException`, bukan dialog error generik | unit |
| 12 | `copiesSummary == null` → baris ketersediaan tidak dirender | UI test |

Rujukan strategi: `07-TESTING-AND-QUALITY-ASSURANCE.md` §8.

### 3.13 Ringkasan dampak

| Area | File disentuh | Risiko |
|---|---|---|
| Scanner | 3 | sedang (kamera) |
| Model | 2 | rendah (aditif) |
| Layar | 5 | rendah |
| Konfigurasi | 1 | rendah |
| **Total** | **11** | — |

Tidak ada perubahan arsitektur. Tidak ada dependency baru.

---

## 4. Dashboard Web — Halaman Baru

### 4.1 Perubahan router

```ts
// src/router/index.ts — tambahan
{ path: 'copies',                name: 'Copies',        component: CopiesView,        meta: { requiresAuth: true, role: 'staff' } },
{ path: 'copies/:id',            name: 'CopyDetail',    component: CopyDetailView,    meta: { requiresAuth: true, role: 'staff' } },
{ path: 'scan',                  name: 'ScanCenter',    component: ScanCenterView,    meta: { requiresAuth: true, role: 'staff' } },
{ path: 'inspections',           name: 'Inspections',   component: InspectionsView,   meta: { requiresAuth: true, role: 'staff' } },
{ path: 'inspections/:id',       name: 'InspectionRun', component: InspectionRunView, meta: { requiresAuth: true, role: 'staff' } },
{ path: 'maintenance',           name: 'Maintenance',   component: MaintenanceView,   meta: { requiresAuth: true, role: 'staff' } },
{ path: 'labels',                name: 'Labels',        component: LabelPrintView,    meta: { requiresAuth: true, role: 'staff' } },
{ path: 'locations',             name: 'Locations',     component: LocationsView,     meta: { requiresAuth: true, role: 'staff' } },
```

Guard diperluas (GAP-01):

```ts
const ROLE_MATRIX: Record<string, string[]> = {
  'users':        ['admin'],
  'settings':     ['admin'],
  'locations':    ['admin', 'petugas', 'staff'],
  'copies':       ['admin', 'petugas', 'staff'],
  'scan':         ['admin', 'petugas', 'staff'],
  'inspections':  ['admin', 'petugas', 'staff'],
  'maintenance':  ['admin', 'petugas', 'staff'],
  'labels':       ['admin', 'petugas', 'staff'],
}
```

> Catatan: guard klien **bukan** keamanan. Backend tetap otoritatif (`04-BACKEND-AND-API-SPECIFICATION.md` §5). `localStorage.user` dapat dimanipulasi (SEC-10).

### 4.2 `CopiesView.vue` (tata letak, kolom `DataTable`, peta warna status, aksi per baris, modal tambah eksemplar)

#### 4.2.1 Tata letak

```
┌────────────────────────────────────────────────────────────────────┐
│ Eksemplar Buku                            [ + Tambah Eksemplar ]   │
├────────────────────────────────────────────────────────────────────┤
│ [🔍 Cari kode / judul]  [Status ▾] [Kondisi ▾] [Label ▾] [Lokasi ▾]│
├────────────────────────────────────────────────────────────────────┤
│ Kode          │ Judul          │ Lokasi  │ Status    │ Kondisi │ ⋯  │
│ PIP-EX-0007-01│ Laskar Pelangi │ A-01-03 │ Tersedia  │ Baik    │ ⋯  │
│ PIP-EX-0007-02│ Laskar Pelangi │ A-01-03 │ Dipinjam  │ Baik    │ ⋯  │
│ PIP-EX-0007-03│ Laskar Pelangi │ A-01-04 │ Perawatan │ Rusak   │ ⋯  │
├────────────────────────────────────────────────────────────────────┤
│ Menampilkan 1–15 dari 143            [ ‹ ] 1 2 3 … 10 [ › ]        │
└────────────────────────────────────────────────────────────────────┘
```

Catatan tata letak: `DataTable` existing sudah menyediakan header sticky, paginasi, dan `emptyMessage`. Filter status/kondisi/label/lokasi adalah `BaseSelect` di toolbar, bukan di dalam tabel. Filter disimpan di query string (`?status=&condition=&label=&location=&book_id=&page=`) agar `/copies?book_id=` dari `BooksView.vue` berfungsi.

#### 4.2.2 Kolom `DataTable`

| key | label | sortable | render |
|---|---|---|---|
| `copy_code` | Kode | ya | monospace |
| `book.title` | Judul | ya | link ke `/books` |
| `location.code` | Lokasi | ya | badge abu |
| `circulation_status` | Status | ya | `BaseBadge` |
| `condition` | Kondisi | ya | `BaseBadge` |
| `label_status` | Label | ya | ikon |
| `last_inspected_at` | Inspeksi Terakhir | ya | relatif |
| `actions` | — | tidak | tombol |

Render `label_status` sebagai ikon + tooltip (bukan hanya warna):

| `label_status` | Ikon | Tooltip |
|---|---|---|
| `pending` | `tag` abu | "Belum dicetak" |
| `printed` | `printer` biru | "Sudah dicetak, belum ditempel" |
| `applied` | `check` hijau | "Stiker terpasang" |
| `damaged` | `alert` merah | "Stiker rusak — perlu cetak ulang" |

#### 4.2.3 Peta warna status

| `circulation_status` | Label | `BaseBadge` variant |
|---|---|---|
| `available` | Tersedia | `success` |
| `reserved` | Direservasi | `info` |
| `on_loan` | Dipinjam | `warning` |
| `maintenance` | Perawatan | `warning` |
| `lost` | Hilang | `danger` |
| `retired` | Dikeluarkan | `default` |
| `pending_label` | Belum Berlabel | `default` |

| `condition` | Label | variant |
|---|---|---|
| `excellent` | Sangat Baik | `success` |
| `good` | Baik | `success` |
| `fair` | Cukup | `info` |
| `poor` | Buruk | `warning` |
| `damaged` | Rusak | `danger` |

> Ini **menggantikan** `BookCondition` lama (`good|damaged|lost`) yang tidak lengkap. Nilai enum kanonik: `03-DATABASE-AND-MIGRATION-DESIGN.md` §3 dan `04-BACKEND-AND-API-SPECIFICATION.md` §7.

> **HI-9 (review):** eksemplar `pending_label` yang berkondisi `poor`/`damaged` tidak bisa menjadi `available`. UI **wajib** menyediakan aksi "Kirim ke Perawatan" (`pending_label → maintenance`, T-02b) pada baris seperti ini; tanpa aksi itu baris tersebut buntu. Aksi ini muncul di menu `⋯` hanya bila `circulation_status == 'pending_label'` dan `condition ∈ (poor, damaged)`.

#### 4.2.4 Aksi per baris

| Aksi | Endpoint | Guard |
|---|---|---|
| Lihat detail | `/copies/:id` | staff |
| Ubah kondisi | `PUT .../condition` | staff |
| Pindah lokasi | `PUT .../location` | staff |
| Cetak label | `/labels?copy_ids=` | staff |
| Retire | `POST .../retire` | **admin** (tombol disembunyikan untuk non-admin) |

Aksi tambahan:

| Aksi | Endpoint | Guard | Muncul bila |
|---|---|---|---|
| Kirim ke Perawatan | `POST .../status` (`maintenance`) | staff | `pending_label` + kondisi `poor`/`damaged` (HI-9) |
| Tandai Hilang | `POST .../mark-lost` | **admin** | `circulation_status ∈ (available, maintenance)` |
| Tandai Ditemukan | `POST .../mark-found` | **admin** | `circulation_status == 'lost'` |
| Hapus | `DELETE .../{id}` | **admin** | ≤ 1 event dan < 24 jam (ME-5) |

Menu `⋯` menyembunyikan aksi yang tidak diizinkan role, tetapi backend tetap menolak (`04-BACKEND-AND-API-SPECIFICATION.md` §5.5).

#### 4.2.5 Modal "Tambah Eksemplar"

```
Judul buku      [ pilih buku ▾ ]   (wajib)
Jumlah          [ 1 ]              (1–50)
Kondisi awal    [ Baik ▾ ]
Lokasi rak      [ Belum Ditentukan ▾ ]
Tanggal beli    [ date ]
Sumber          [ Pembelian ▾ ]
Harga           [ 75000 ]
Catatan         [ textarea ]

Pratinjau kode: PIP-EX-0007-0004, PIP-EX-0007-0005
```

Pratinjau kode bersifat **indikatif**; kode final dari server.

Aturan modal:

| # | Aturan |
|---|---|
| CE-1 | `Jumlah` 1..50; endpoint bulk mendukung 1..500 (`POST /staff/book-copies/bulk`) |
| CE-2 | `Kondisi awal ∈ (poor, damaged)` → tampilkan banner "Eksemplar akan masuk Perawatan, bukan Tersedia" (CD-06) |
| CE-3 | `Lokasi rak` default "Belum Ditentukan" (nullable) |
| CE-4 | Tombol submit `:loading` selama request; modal tidak menutup sampai sukses |
| CE-5 | Sukses → banner inline berisi kode yang dibuat + tombol "Cetak Label Sekarang" → `/labels?copy_ids=...` |
| CE-6 | Gagal sebagian tidak mungkin: satu transaksi (`04-BACKEND-AND-API-SPECIFICATION.md` §6.1) |

### 4.3 `CopyDetailView.vue` (struktur, aturan tampilan riwayat)

#### 4.3.1 Struktur

```
┌───────────────────────────────────────────────┬──────────────────┐
│ PIP-EX-0007-0003            [ Tersedia ]      │  [QR 160×160]    │
│ Laskar Pelangi · Andrea Hirata                │  [ Cetak Label ] │
│                                               │                  │
│ Kondisi     Baik                              │  Aksi:           │
│ Lokasi      A-01-03 · Rak Fiksi Lantai 1      │  [Ubah Kondisi]  │
│ Label       Terpasang                         │  [Pindah Rak]    │
│ Diperoleh   01 Mar 2024 · Pembelian · Rp75.000│  [Retire]        │
│ Inspeksi    12 Sep 2026                       │                  │
└───────────────────────────────────────────────┴──────────────────┘
┌──────────────────────────────────────────────────────────────────┐
│ Riwayat                                                          │
│ ● 15 Nov 2026  Dipinjam    → Budi Santoso   (oleh Petugas Ani)   │
│ ● 08 Nov 2026  Kembali     Baik → Cukup                          │
│ ● 12 Sep 2026  Inspeksi    Ditemukan di A-01-03                  │
│ ● 01 Mar 2024  Dibuat      —                                     │
└──────────────────────────────────────────────────────────────────┘
```

QR 160×160 dipakai untuk pratinjau; sumber gambar dari `qrcode.vue` yang merender `copy_code` (bukan dari backend) atau dari endpoint QR backend bila tersedia. **[PERLU KEPUTUSAN PEMILIK]** Q-07 menyatakan QR dibuat backend; pratinjau klien hanya untuk tampilan, bukan sumber cetak.

#### 4.3.2 Aturan tampilan riwayat

| Aturan | Detail |
|---|---|
| R-1 | Urut `created_at` desc |
| R-2 | Paginasi 20 per halaman (lazy) |
| R-3 | Nama peminjam **hanya** untuk staff |
| R-4 | Alasan (`reason`) ditampilkan bila ada |
| R-5 | Event `qr_unreadable` / `manual_identification` ditandai ikon peringatan |

Tambahan:

| Aturan | Detail |
|---|---|
| R-6 | Riwayat bersifat append-only; tidak ada tombol edit/hapus |
| R-7 | Event `label_reprinted` menampilkan `print_count` |
| R-8 | Bila `book_copy_events.actor_id` kosong (sistem), tampilkan "Sistem" |
| R-9 | Riwayat kosong (mis. data migrasi tanpa event) → teks "Belum ada riwayat tercatat", bukan tabel kosong |

### 4.4 `ScanCenterView.vue` (tata letak, kamera tanpa dependency baru, input scanner USB, alur peminjaman, alur pengembalian, state wajib)

#### 4.4.1 Tata letak

```
┌─────────────────────────────────────────────┬──────────────────────────┐
│                                             │  Mode                    │
│           ┌───────────────────┐             │  ( ) Peminjaman          │
│           │                   │             │  ( ) Pengembalian        │
│           │   [KAMERA VIDEO]  │             │                          │
│           │                   │             │  ── Keranjang (2) ──     │
│           └───────────────────┘             │  PIP-EX-0007-0003  ✕     │
│                                             │  PIP-EX-0009-0001  ✕     │
│  Arahkan kamera ke QR eksemplar             │                          │
│                                             │  Anggota                 │
│  [ Input kode manual ]                      │  Budi Santoso (M-003)    │
│                                             │  Kuota 2/3 · Denda Rp0   │
│                                             │                          │
│                                             │  [ Proses Peminjaman ]   │
└─────────────────────────────────────────────┴──────────────────────────┘
```

Layout dua kolom tetap (`lg:grid-cols-[1fr_360px]`); pada `< lg` kolom kanan turun ke bawah panel kamera. Tablet landscape = target utama.

#### 4.4.2 Implementasi kamera — **tanpa dependency baru**

`WebcamCapture.vue` sudah ada dan memakai `getUserMedia` + canvas. Perluas dengan mode QR:

```ts
// src/composables/useQrScanner.ts  (baru, ~60 baris)
// Memakai BarcodeDetector bila tersedia (Chrome/Edge desktop);
// fallback: minta staff memakai scanner USB (keyboard wedge) atau input manual.
```

| Pendekatan | Dependency | Dukungan |
|---|---|---|
| `BarcodeDetector` API | **nol** | Chrome 83+, Edge 83+, Android Chrome. **Tidak** di Safari/Firefox |
| Scanner USB (keyboard wedge) | **nol** | Universal — bertindak sebagai input teks |
| `jsQR` / `html5-qrcode` | +1 paket (~40 KB) | Universal |

> **Rekomendasi:** mulai dengan `BarcodeDetector` + input manual + dukungan scanner USB. Tambah `jsQR` hanya bila Safari/Firefox wajib.
>
> `ponytail:` native `BarcodeDetector` + keyboard wedge. Tambah `jsQR` bila Safari wajib.

#### 4.4.3 Penanganan input scanner USB

```ts
// Scanner USB mengirim karakter cepat + Enter di akhir.
// Deteksi: interval antar karakter < 30 ms dan panjang >= 8.
```

Ini membuat implementasi kamera **opsional** — banyak perpustakaan memakai scanner USB.

Aturan implementasi `useScannerInput.ts`:

| # | Aturan |
|---|---|
| SI-1 | Listener di `window` `keydown`, hanya aktif saat `QrScannerPanel` mounted dan `active == true` |
| SI-2 | Buffer karakter; reset bila jeda > 30 ms |
| SI-3 | `Enter` menutup buffer → emit bila panjang ≥ 8 |
| SI-4 | Abaikan input saat fokus berada di `<input>`/`<textarea>` selain input panel |
| SI-5 | `e.preventDefault()` hanya pada `Enter` yang menutup buffer scan, jangan pada pengetikan biasa |

#### 4.4.4 Alur Peminjaman

```
1. Pilih mode "Peminjaman"
2. Scan QR kartu member (atau cari nama)
   → tampil profil + kuota + tunggakan
   → bila ada tunggakan: banner merah, tombol proses disabled
3. Scan QR eksemplar → masuk keranjang
   → validasi klien: belum ada di keranjang, bukan judul duplikat
   → tampilkan judul + kode + kondisi
4. Tekan "Proses Peminjaman"
   → POST /api/staff/scan/checkout
   → sukses: tampil bukti + tombol "Cetak Bukti"
   → gagal: tampil error per item, keranjang tetap
```

#### 4.4.5 Alur Pengembalian

```
1. Pilih mode "Pengembalian"
2. Scan QR eksemplar
   → GET /api/staff/scan/resolve
   → bila bukan on_loan: "Eksemplar ini tidak sedang dipinjam"
3. Tampil: member, judul, jatuh tempo, hari terlambat, kondisi saat pinjam
4. Pilih hasil: (•) Kembali  ( ) Hilang
   → "Hilang" menonaktifkan form kondisi & menampilkan denda penggantian
5. Bila "Kembali": form pemeriksaan (lihat `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §6.2.5)
6. Sistem tampilkan denda keterlambatan (read-only) + field denda kerusakan (manual)
7. Konfirmasi → POST /api/staff/scan/checkin { outcome, condition_in, inspection, photos }
```

> Referensi form pemeriksaan pada langkah 5 adalah `ConditionForm.vue` di §6.2 dokumen ini (bukan lagi dokumen `13`).

#### 4.4.6 State yang wajib ditangani

| State | Tampilan |
|---|---|
| Kamera ditolak | Panel instruksi + tombol input manual |
| `BarcodeDetector` tidak ada | Fallback otomatis ke input manual, banner info |
| Scan ganda | Debounce 1200 ms, abaikan duplikat |
| Jaringan putus | Banner "Offline — transaksi tidak dapat diproses", keranjang tetap |
| Eksemplar tidak ditemukan | Modal dengan opsi cari manual |
| Eksemplar `pending_label` | Tolak: "Stiker belum ditempel" |

Tambahan state:

| State | Tampilan |
|---|---|
| QR `type=book` (QR judul lama) | Modal pilih eksemplar via `CopySearchSelect`, bukan tebak otomatis |
| QR member dipindai di area eksemplar | Tolak dengan pesan "Ini QR anggota, bukan eksemplar" |
| Keranjang penuh (`maxItems` 10) | Tombol scan dinonaktifkan + banner "Maksimal 10 eksemplar per transaksi" |
| `409 COPY_ALREADY_ON_LOAN` saat proses | Tandai baris item bermasalah merah, keranjang tetap |
| Sesi kedaluwarsa (401) | Arahkan ke login; keranjang hilang (tidak dipersist) |

### 4.5 `InspectionsView.vue` + `InspectionRunView.vue` (tata letak tablet, aturan UI, ringkasan penutupan sesi)

#### 4.5.1 Daftar sesi (`InspectionsView.vue`)

| Kolom | Isi |
|---|---|
| Kode | `INS-2026-0004` |
| Nama | Stock Opname Q4 2026 |
| Cakupan | Semua / Kategori X / Lokasi Y |
| Jadwal | 20 Nov 2026 |
| Status | badge |
| Progres | `87 / 120` + progress bar |
| Petugas | nama |

Status badge: `draft`/`in_progress`/`completed`/`completed_with_gaps`/`cancelled`. `completed_with_gaps` **wajib** dibedakan dari `completed` (label "Selesai dengan celah", variant `warning`) — lihat §4.5.4.

#### 4.5.2 Modal buat sesi (admin)

```
Nama sesi    [                    ]
Cakupan      [ Semua ▾ | Kategori ▾ | Lokasi ▾ ]
  (bila kategori) [ pilih kategori ▾ ]
  (bila lokasi)   [ pilih lokasi ▾ ]
Jadwal       [ date ]
Tugaskan ke  [ pilih staff ▾ ]
Catatan      [ textarea ]
```

Tombol "Buat Sesi" hanya dirender untuk `admin` (`InspectionPolicy::create`).

#### 4.5.3 Tata letak `InspectionRunView.vue` (dioptimalkan untuk tablet)

```
┌───────────────────────────────────────────────────────────────┐
│ INS-2026-0004 · Stock Opname Q4 2026        [ Selesaikan ]    │
│ Progres: 87 / 120  ████████████░░░░░  73%                     │
├──────────────────────────────┬────────────────────────────────┤
│  [ AREA SCAN ]               │  Hasil terakhir                │
│  ┌────────────────────────┐  │  ✓ PIP-EX-0007-0003           │
│  │                        │  │    Ditemukan · Baik            │
│  │      [KAMERA]          │  │    Lokasi: A-01-03 (sesuai)    │
│  └────────────────────────┘  │                                │
│                              │  ✗ PIP-EX-0009-0004           │
│  [ Input kode manual ]       │    Tidak ditemukan di rak      │
│                              │                                │
│                              │  ⚠ 12 eksemplar dipinjam       │
│                              │    (tidak perlu discan)        │
├──────────────────────────────┴────────────────────────────────┤
│  Belum discan (33)                                           │
│  PIP-EX-0007-0005 · Laskar Pelangi · A-01-03                 │
│  PIP-EX-0007-0006 · Laskar Pelangi · A-01-04                 │
└──────────────────────────────────────────────────────────────┘
```

Target perangkat: tablet landscape ≥ 1024 px. Di bawah itu, panel "Hasil terakhir" menjadi drawer.

#### 4.5.4 Aturan UI

| Aturan | Detail |
|---|---|
| I-1 | Eksemplar `on_loan`/`reserved`/`maintenance` **tidak** muncul di daftar "belum discan" |
| I-2 | Tombol "Selesaikan" memunculkan konfirmasi berisi jumlah belum discan |
| I-3 | Tidak ada tombol yang mengubah status eksemplar menjadi `lost` |
| I-4 | Eksemplar dengan lokasi berbeda ditandai ⚠ "Salah rak" |
| I-5 | Scan ulang eksemplar yang sama → update baris, bukan duplikat |

Aturan tambahan:

| Aturan | Detail |
|---|---|
| I-6 | Pilihan hasil scan hanya `found` / `not_found` / `skipped` / `damaged`; **`not_found` hanya untuk `circulation_status == 'available'`** — status lain → `skipped` (HI-10). Bila server menolak, tampilkan pesan "Eksemplar sedang dipinjam — gunakan Lewati" dan ubah pilihan otomatis ke `skipped` |
| I-7 | Eksemplar `lost` **tidak** ditawarkan di "belum discan"; bila dipindai, tampilkan "Eksemplar tercatat hilang" |
| I-8 | Tombol "Selesaikan" hanya untuk sesi `in_progress`; sesi selesai = read-only |
| I-9 | `InspectionRunView` tidak menyediakan aksi "Batal Sesi" untuk staff (cancel = admin) |
| I-10 | Progress bar dihitung dari `diperiksa / total_target`, bukan dari jumlah scan (scan ulang tidak menaikkan progres) |

#### 4.5.5 Ringkasan penutupan sesi

```
┌─────────────────────────────────────────┐
│ Selesaikan Sesi Inspeksi                │
│                                         │
│ Diperiksa       84 dari 120             │
│ Tidak ditemukan  3                      │
│ Belum diperiksa 33                      │
│                                         │
│ ⚠ 33 eksemplar belum diperiksa.         │
│   Sesi akan ditandai "Selesai dengan    │
│   celah", bukan "Selesai".              │
│                                         │
│         [ Batal ]  [ Selesaikan ]       │
└─────────────────────────────────────────┘
```

Setelah sukses, tampilkan halaman ringkasan hasil (read-only) dengan tautan ke `/maintenance` untuk eksemplar `damaged` dan ke `/copies?status=lost` bila ada `not_found` berulang. Aturan investigasi 2 sesi berturut: `06-INSPECTION-MAINTENANCE-AND-AUDIT.md` §3.

### 4.6 `MaintenanceView.vue`

| Kolom | Isi |
|---|---|
| Kode eksemplar | link ke detail |
| Judul | |
| Sumber | Inspeksi / Pengembalian / Laporan / Manual |
| Tingkat | Ringan / Sedang / Berat |
| Status | badge |
| PIC | nama |
| Estimasi biaya | Rp |
| Dibuka | tanggal |

Modal buka kasus: pilih eksemplar (search), sumber, tingkat, deskripsi, estimasi biaya, foto sebelum (upload).

Modal tutup kasus: tindakan (`repair_internal|repair_external|replace|retire`), biaya aktual, foto sesudah, checkbox "kembalikan ke rak".

Aturan tambahan:

| # | Aturan |
|---|---|
| MV-1 | Pilih eksemplar memakai `CopySearchSelect` (bukan input bebas) |
| MV-2 | `replace`/`retire` pada modal tutup kasus hanya untuk admin (`MaintenancePolicy::writeOff`) |
| MV-3 | Checkbox "kembalikan ke rak" memicu `maintenance → available`; bila tidak dicentang dan tindakan `repair_*`, status tetap `maintenance` |
| MV-4 | Foto sebelum/sesudah maksimal 5 file, ≤ 2 MB, `image/jpeg|png` (`04-BACKEND-AND-API-SPECIFICATION.md` §11.3) |
| MV-5 | Kasus `open` pada eksemplar `on_loan` ditolak: "Tutup peminjaman lebih dulu" |

### 4.7 `LabelPrintView.vue` (alur, implementasi, penandaan setelah cetak)

#### 4.7.1 Alur

```
1. Pilih sumber label:
   ( ) Semua eksemplar label_status=pending
   ( ) Per judul   [ pilih buku ▾ ]
   ( ) Pilih manual [ daftar checkbox ]
2. Pilih ukuran: (•) 8×5 cm   ( ) 7×4 cm
3. Pratinjau grid A4 (lihat `05-APPLICATION-AND-DASHBOARD-UI-UX.md` §9.5)
4. [ Cetak PDF ]  atau  [ Cetak Langsung ]
```

Rujukan grid: §9.5 dokumen ini.

#### 4.7.2 Implementasi

`jspdf` sudah terpasang. **Tidak** perlu library baru.

| Langkah | Detail |
|---|---|
| Render QR | `qrcode.vue` → dataURL → `doc.addImage()` |
| Grid | 2 kolom × 5 baris untuk 8×5 cm pada A4 portrait |
| Margin | 10 mm semua sisi |
| Teks | `copy_code` (12 pt bold), judul (9 pt), lokasi (8 pt) |

> Cetak langsung via `window.print()` dengan CSS `@page` adalah alternatif lebih murah. Lihat ADR-006 (`09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §6.2).

Catatan inkonsistensi tipografi yang harus diputuskan: §9.4 menetapkan `copy_code` 10 pt bold monospace pada stiker 80×50, sedangkan tabel di atas menyebut 12 pt bold. **[PERLU KEPUTUSAN PEMILIK]** Rekomendasi: ikuti §9.4 (10 pt) karena 12 pt tidak muat bersama judul 2 baris.

#### 4.7.3 Penandaan setelah cetak

Setelah PDF dibuat, tombol "Tandai Sudah Dicetak" memanggil `POST /api/staff/labels/reprint` atau bulk update `label_status=printed`.

**Jangan** otomatis mengubah `label_status=applied` — stiker belum tentu ditempel (LB-03).

Aturan UI:

| # | Aturan |
|---|---|
| LP-1 | Tombol "Tandai Sudah Dicetak" tidak pernah otomatis; staff harus menekan |
| LP-2 | Bila batch memuat eksemplar `applied`, tampilkan catatan "N eksemplar sudah berlabel — status tidak berubah" (matriks §9.7) |
| LP-3 | `reason` wajib bila minimal satu eksemplar sudah pernah dicetak |
| LP-4 | Setelah "Tandai Sudah Dicetak", tampilkan daftar `copy_code` + tombol "Tandai Terpasang" per baris menuju `PUT /api/staff/book-copies/{id}/label { label_status: 'applied' }` |
| LP-5 | Halaman `/labels` tidak boleh menandai `applied` secara massal — hanya per eksemplar |

### 4.8 `LocationsView.vue`

| Kolom | Isi |
|---|---|
| Kode | `A-01-03` |
| Nama | Rak Fiksi Lantai 1 |
| Lantai | 1 |
| Zona | Fiksi |
| Jumlah eksemplar | 42 |
| Status | Aktif / Nonaktif |

CRUD sederhana memakai `BaseModal` + `DataTable`. Hapus hanya bila 0 eksemplar (selain itu nonaktifkan).

Aturan tambahan:

| # | Aturan |
|---|---|
| LO-1 | Kode lokasi unik; validasi klien hanya untuk UX |
| LO-2 | Nonaktifkan lokasi yang masih berisi eksemplar → peringatan "42 eksemplar masih tercatat di lokasi ini" |
| LO-3 | Lokasi nonaktif tidak muncul di `CopySearchSelect`/modal tambah eksemplar (`is_active = true` wajib, `04-BACKEND-AND-API-SPECIFICATION.md` §11.3) |
| LO-4 | Pindah eksemplar massal **tidak** disediakan di halaman ini; gunakan `CopiesView` per baris |

---

## 5. Dashboard Web — Perubahan Halaman Existing + perbaikan teknis wajib

| Halaman | Perubahan |
|---|---|
| `BooksView.vue` | Kolom `stock` → "Eksemplar" `{{ available_copies }}/{{ total_copies }}`; tombol "Kelola Eksemplar" → `/copies?book_id=`; form hapus field stok, tambah `edition`, `internal_ref`, ISBN tidak wajib |
| `BookEditorView.vue` | Sama; tambah tab "Eksemplar" berisi daftar ringkas + tautan |
| `TransactionsView.vue` | Tambah kolom `copy_code`; filter `available_copies ?? stock` → `available_copies`; modal kembali pakai form pemeriksaan baru |
| `ConfirmationsView.vue` | Antrean peminjaman tampilkan `copy_code` yang direservasi; modal approve menampilkan scan eksemplar |
| `DashboardView.vue` | Tambah kartu "Eksemplar Perlu Perawatan" dan "Belum Berlabel" |
| `ReportsView.vue` | `'Tersedia': (b.stock||0)-(b.borrowed||0)` → `b.available_copies` |
| `TheSidebar.vue` | Tambah 4 menu baru, filter role |
| `MembersView.vue` | **Hapus field password pada QR** (C-10) |
| `src/types/index.ts` | Perluas `BookCondition`, tambah `CopyCondition`, `CirculationStatus`, `BookCopy`, `Location`, `InspectionSession`, `CopyMaintenance` |

Koreksi jumlah menu: `TheSidebar.vue` sebenarnya menambah **6** menu (`Eksemplar`, `Scan`, `Inspeksi`, `Perawatan`, `Label`, `Lokasi`), bukan 4. Filter memakai `ROLE_MATRIX` §4.1.

### 5.1 SEC-01 — `MembersView.vue:217-226` (wajib, blokir rilis)

Kode aktual (verbatim):

```ts
const getQRData = (member: Member) => {
  const data: Record<string, any> = {
    type: 'member',
    id: member.id,
    member_id: member.member_id || member.memberID,
    name: member.name,
    email: member.email
  }
  if (qrPassword.value) {
    data.password = qrPassword.value
  }
  return JSON.stringify(data)
}
```

Perbaikan (target):

```ts
const getQRData = (member: Member) => {
  return JSON.stringify({
    type: 'member',
    v: 2,
    id: member.id,
    member_id: member.member_id || member.memberID,
    name: member.name
  })
}
```

| # | Langkah | Detail |
|---|---|---|
| 1 | Hapus `data.password = qrPassword.value` | Kredensial tidak boleh masuk QR |
| 2 | Hapus input `qrPassword` di modal QR | Tidak ada UI untuk mengisi password |
| 3 | Hapus peringatan baris 536 | Peringatan itu menjelaskan risiko yang kini hilang |
| 4 | Hapus `email` dari payload | QR-2: tanpa email |
| 5 | Tambah `v: 2` | Versi payload eksplisit |
| 6 | Tombol unduh PNG tetap ada | Hanya payload yang berubah |

Pembersihan tambahan di file yang sama: `qrPassword` ref, `downloadQR()` tidak berubah, dan label modal menjadi "QR Kartu Anggota (tanpa kredensial)".

> Migrasi kartu tercetak: `02-BUSINESS-REQUIREMENTS-AND-WORKFLOWS.md` §8.4.3.

### 5.2 Perbaikan teknis wajib (di luar fitur, tapi menghalangi)

| # | Masalah | Perbaikan |
|---|---|---|
| T-01 | `authService.login` fallback catch-all menyamarkan 401 | Fallback hanya pada 404/405 |
| T-02 | `initAuth()` + `fetchProfile()` dipanggil setiap navigasi | Panggil sekali di `App.vue` |
| T-03 | `strictNullChecks: false` menyembunyikan field yang tidak ada | Nyalakan setelah tipe diperbaiki |
| T-04 | Tipe duplikat (`BookFormData` × 2, `CategoryFormData` × 2, `MemberFormData` × 2) | Satukan di `types/index.ts` |
| T-05 | `extensionService` memakai `/extension-requests/statistics` | Samakan prefix |
| T-06 | Demo credentials tercetak di `LoginView.vue` | Hapus sebelum produksi |
| T-07 | `reportService` dan `membershipService` tidak dipakai | Hapus atau pakai |
| T-08 | `stores/mockData.ts` 735 baris, hanya 1 field dipakai | Hapus |
| T-09 | 3 poller independen (sidebar 30 s, header on mount, notifikasi 30 s) | Satukan |

Tambahan yang menyentuh UI:

| # | Masalah | Perbaikan |
|---|---|---|
| T-10 | `scanBorrow`/`scanReturn` ada di `services/borrowingService.ts:65,71` tanpa pemanggil | Sambungkan ke `ScanCenterView` atau hapus |
| T-11 | `FinesView.vue` di luar design system (`slate`/`rose`/`zinc`, `window.confirm`) | Tidak ditiru; perbaikan `FinesView` di luar cakupan dokumen ini |
| T-12 | `vue-toastification` ada di `package.json` tapi tidak diregistrasi | Jangan dipakai; gunakan banner inline (§6.4) |
| T-13 | `WebcamCapture.vue` ada tapi tidak dipakai (`components/common/index.ts:12`) | Pakai ulang sebagai sumber video `QrScannerPanel` |

---

## 6. Komponen UI Baru

Semua komponen baru memakai primitif yang **sudah ada** di `web-staff-vite/src/components/common/`:
`BaseButton`, `BaseCard`, `BaseInput`, `BaseSelect`, `BaseBadge`, `BaseModal`, `ConfirmDialog`, `DataTable`, `SearchInput`, `StatsCard`, `WebcamCapture`.

Tidak ada design system baru. Tidak ada dependency baru.

### 6.1 Token desain aktual (jangan diubah)

| Token | Nilai | Sumber |
|---|---|---|
| Warna utama | emerald `primary-50`..`primary-900` | `tailwind.config.js` |
| `primary-600` | `#059669` | idem |
| Focus ring | `2px solid #10b981`, offset 2 | `src/style.css` |
| Font | Inter, system-ui | `tailwind.config.js` |
| Radius umum | `rounded-lg` (8 px), `rounded-xl` (12 px) | komponen existing |
| Shadow hover | `0 10px 25px -5px rgb(0 0 0 / .1)` | `.card-hover` |
| Animasi | `fadeIn` .2 s, `slideUp` .3 s, `scaleIn` .2 s | `style.css` |
| Breakpoint | sm 640, md 768, lg 1024, xl 1280 | Tailwind default |

**Larangan:** jangan memakai `slate`/`rose`/`zinc` seperti `FinesView.vue`. Semua komponen baru memakai `gray`/`emerald`.

### 6.2 Komponen: props, emits, state, aturan render

#### 6.2.1 `CopyStatusBadge.vue`

```vue
<script setup lang="ts">
import { computed } from 'vue'
import BaseBadge from '@/components/common/BaseBadge.vue'
import type { CirculationStatus } from '@/types'

const props = defineProps<{ status: CirculationStatus; size?: 'sm' | 'md' }>()

const MAP: Record<CirculationStatus, { label: string; variant: string }> = {
  available:     { label: 'Tersedia',       variant: 'success' },
  reserved:      { label: 'Direservasi',    variant: 'info' },
  on_loan:       { label: 'Dipinjam',       variant: 'warning' },
  maintenance:   { label: 'Perawatan',      variant: 'warning' },
  lost:          { label: 'Hilang',         variant: 'danger' },
  retired:       { label: 'Dikeluarkan',    variant: 'default' },
  pending_label: { label: 'Belum Berlabel', variant: 'default' },
}

const meta = computed(() => MAP[props.status] ?? { label: props.status, variant: 'default' })
</script>

<template>
  <BaseBadge :variant="meta.variant" :size="size ?? 'sm'">{{ meta.label }}</BaseBadge>
</template>
```

| Prop | Tipe | Wajib |
|---|---|---|
| `status` | `CirculationStatus` | ya |
| `size` | `'sm' \| 'md'` | tidak (default `sm`) |

State: stateless. Aturan render: fallback ke label mentah + variant `default` bila status tidak dikenal (jangan crash).

#### 6.2.2 `CopyConditionBadge.vue`

| `condition` | Label | variant |
|---|---|---|
| `excellent` | Sangat Baik | `success` |
| `good` | Baik | `success` |
| `fair` | Cukup | `info` |
| `poor` | Buruk | `warning` |
| `damaged` | Rusak | `danger` |

Prop sama dengan §6.2.1 (`condition` menggantikan `status`). Emit: tidak ada. State: stateless.

> **Konsistensi:** nilai ini **wajib** sama dengan `CopyCondition` enum di `03-DATABASE-AND-MIGRATION-DESIGN.md` §3 dan `04-BACKEND-AND-API-SPECIFICATION.md` §7.

#### 6.2.3 `CopySearchSelect.vue`

```
┌──────────────────────────────────────────────┐
│ Eksemplar                                    │
│ ┌──────────────────────────────────────────┐ │
│ │ 🔍 PIP-EX-0007 atau "Laskar"...          │ │
│ └──────────────────────────────────────────┘ │
│ ┌──────────────────────────────────────────┐ │
│ │ PIP-EX-0007-0003        [Tersedia]       │ │
│ │ Laskar Pelangi · A-01-03 · Baik          │ │
│ ├──────────────────────────────────────────┤ │
│ │ PIP-EX-0007-0004        [Tersedia]       │ │
│ │ Laskar Pelangi · A-01-04 · Baik          │ │
│ └──────────────────────────────────────────┘ │
└──────────────────────────────────────────────┘
```

| Prop | Tipe | Keterangan |
|---|---|---|
| `modelValue` | `BookCopy \| null` | |
| `bookId` | `number \| null` | Filter opsional |
| `onlyLendable` | `boolean` | Default `false` |
| `disabled` | `boolean` | |
| `error` | `string` | |

| Emit | Payload |
|---|---|
| `update:modelValue` | `BookCopy \| null` |

Perilaku:
- Debounce 300 ms.
- Minimum 2 karakter atau kode lengkap.
- Maksimal 10 hasil.
- Menampilkan status; item tidak lendable tetap terlihat tapi diberi label abu dan tidak bisa dipilih bila `onlyLendable`.

State: `idle` (belum mengetik), `loading` (spinner di dropdown), `results`, `empty` ("Tidak ada eksemplar cocok"), `error` (teks `error` prop). Aturan render: hasil dikelompokkan per judul bila query bukan kode; `copy_code` selalu monospace.

#### 6.2.4 `QrScannerPanel.vue`

Komponen inti Scan Center. Membungkus tiga sumber input.

```vue
<script setup lang="ts">
const emit = defineEmits<{ scanned: [value: string]; error: [message: string] }>()
</script>
```

| Prop | Tipe | Default | Keterangan |
|---|---|---|---|
| `active` | `boolean` | `true` | Pause kamera |
| `placeholder` | `string` | `'Arahkan kamera ke QR...'` | |
| `debounceMs` | `number` | `1200` | Anti scan ganda |
| `showManualInput` | `boolean` | `true` | |

**Tiga sumber input**

```
┌─────────────────────────────────────────────┐
│  ┌───────────────────────────────────────┐  │
│  │                                       │  │
│  │          [ KAMERA VIDEO ]             │  │
│  │                                       │  │
│  │      ┌─────────────┐                  │  │
│  │      │  bingkai QR │                  │  │
│  │      └─────────────┘                  │  │
│  └───────────────────────────────────────┘  │
│                                             │
│  Arahkan kamera ke QR eksemplar             │
│                                             │
│  ── atau ──                                 │
│  ┌─────────────────────┐ ┌──────────────┐   │
│  │ Ketik kode manual   │ │   Gunakan    │   │
│  └─────────────────────┘ └──────────────┘   │
└─────────────────────────────────────────────┘
```

| Sumber | Deteksi | Fallback |
|---|---|---|
| Kamera + `BarcodeDetector` | `'BarcodeDetector' in window` | sembunyikan kamera, tampilkan pesan |
| Scanner USB | karakter cepat (< 30 ms) + `Enter` | selalu aktif |
| Input manual | tombol/Enter | selalu aktif |

**State**

| State | Tampilan |
|---|---|
| `idle` | Kamera aktif, hint |
| `scanning` | Kamera aktif, spinner kecil |
| `denied` | Panel abu: "Akses kamera ditolak. Gunakan input manual." |
| `unsupported` | Panel abu: "Browser tidak mendukung pemindaian kamera. Gunakan scanner USB atau input manual." |
| `paused` | Kamera mati, hint |

**Anti-duplikat**

```ts
let last = { value: '', at: 0 }

function onDetected(value: string) {
  const now = Date.now()
  if (value === last.value && now - last.at < props.debounceMs) return
  last = { value, at: now }
  emit('scanned', value)
}
```

Aturan render tambahan:

| # | Aturan |
|---|---|
| QR-UI-1 | Ketiga sumber memakai satu `onDetected()` — anti-duplikat berlaku lintas sumber |
| QR-UI-2 | `scanned` membawa string mentah; normalisasi dilakukan backend |
| QR-UI-3 | Saat `active == false`, kamera dihentikan (`track.stop()`) dan listener USB dilepas |
| QR-UI-4 | `error` hanya untuk kegagalan teknis (izin, kamera hilang), bukan QR tak dikenal |
| QR-UI-5 | Panel tidak pernah menampilkan hasil resolusi; itu tugas parent |

#### 6.2.5 `ConditionForm.vue` — form pemeriksaan pengembalian

Komponen paling penting untuk integritas data kondisi.

**Tata letak**

```
┌───────────────────────────────────────────────────────┐
│ Pemeriksaan Kondisi                                   │
├───────────────────────────────────────────────────────┤
│ Sampul                                                │
│  (•) Baik  ( ) Lecet  ( ) Sobek  ( ) Hilang           │
│                                                       │
│ Halaman                                               │
│  (•) Lengkap  ( ) Ada coretan  ( ) Ada sobek          │
│  ( ) Ada halaman hilang                               │
│                                                       │
│ Kelengkapan tambahan                                  │
│  [x] Lampiran/CD ada   [ ] Bau apek / lembap          │
│                                                       │
│ ── Hasil otomatis ──────────────────────────────────  │
│  Kondisi tercatat: Cukup (fair)                       │
│  Kondisi saat pinjam: Baik (good)                     │
│  ⚠ Penurunan 1 tingkat                                │
├───────────────────────────────────────────────────────┤
│ Catatan                                               │
│  ┌─────────────────────────────────────────────────┐  │
│  │                                                 │  │
│  └─────────────────────────────────────────────────┘  │
│                                                       │
│ Foto bukti  (wajib bila penurunan ≥ 2 tingkat)        │
│  [ + Ambil Foto ]  [ + Unggah ]                       │
│  [thumb] [thumb]                                      │
└───────────────────────────────────────────────────────┘
```

**Matriks penilaian**

| Sampul | Halaman | Kelengkapan | Bau | Hasil |
|---|---|---|---|---|
| Baik | Lengkap | Lengkap | Normal | `excellent` |
| Baik | Lengkap | Lengkap | Apek | `good` |
| Lecet | Lengkap | Lengkap | Normal | `good` |
| Lecet | Coretan | Lengkap | — | `fair` |
| Sobek | Sobek | — | — | `poor` |
| Sobek | Halaman hilang | — | — | `poor` |
| Hilang | — | — | — | `damaged` |

Aturan: **hasil terburuk menang**. Satu item "Hilang" → `damaged`.

**Prop & emit**

| Prop | Tipe | Keterangan |
|---|---|---|
| `conditionOut` | `CopyCondition \| null` | Kondisi saat dipinjam |
| `modelValue` | `ConditionFormValue` | Hasil pemeriksaan kembali |
| `disabled` | `boolean` | |

Tambahan wajib untuk mode pengembalian: **`outcome`** (`'returned' | 'lost'`). Radio di atas form; bila `lost`, seluruh input kondisi dinonaktifkan dan UI menampilkan nominal denda penggantian. Tanpa ini UI tidak punya cara menyatakan "buku tidak kembali".

```ts
interface ConditionFormValue {
  cover: 'good' | 'worn' | 'torn' | 'missing'
  pages: 'complete' | 'marked' | 'torn' | 'missing'
  completeness: boolean
  damp: boolean
  condition: CopyCondition
  notes: string
  photos: string[]
}
```

| Emit | Payload |
|---|---|
| `update:modelValue` | `ConditionFormValue` |
| `update:outcome` | `'returned' \| 'lost'` |
| `escalate` | dipicu saat `condition` ∈ (`poor`, `damaged`) |

> **ME-9 (review):** prop/emit `outcome` ditambahkan agar jalur "hilang" bisa dipilih di UI. Sebelum revisi, komponen tidak punya cara menyatakan `lost`, sehingga `condition_in='lost'` (yang kini dilarang) satu-satunya jalan.
>
> **MI-3 (review):** tabel prop di §6.2.5 versi awal punya baris rusak (baris `disabled` menempel di dalam blok kutipan). Sudah dirapikan di sini.

**Eskalasi**

Saat `condition ∈ (poor, damaged)` atau penurunan ≥ 2 tingkat:

```
┌──────────────────────────────────────────────────┐
│ ⚠ Pemeriksaan Mendalam Diperlukan                │
│                                                  │
│ Kondisi turun dari "Baik" ke "Buruk".            │
│ Diperlukan:                                      │
│  • Minimal 2 foto (keseluruhan + titik rusak)    │
│  • Kategori kerusakan                            │
│  • Estimasi biaya perbaikan                      │
│                                                  │
│         [ Lanjutkan ]  [ Kembali ]               │
└──────────────────────────────────────────────────┘
```

Form tambahan:

```
Kategori kerusakan  [ Sampul ▾ | Halaman ▾ | Jilid ▾ | Lainnya ▾ ]
Deskripsi kerusakan [ textarea, wajib ]
Estimasi biaya      [ Rp ]
Usul denda          [ Rp ]  ← staff yang mengisi, TIDAK otomatis
```

> **Aturan keras (BR-CIRC-07):** denda kerusakan **tidak** dihitung otomatis dari selisih kondisi. Field denda selalu manual dan kosong secara default.

**Kasus `condition_out` NULL**

Bila peminjaman lama tidak punya `condition_out`:

```
┌──────────────────────────────────────────────────┐
│ ℹ Kondisi awal tidak tercatat                    │
│                                                  │
│ Peminjaman ini dibuat sebelum sistem mencatat    │
│ kondisi saat pinjam. Denda kerusakan tidak       │
│ dapat diusulkan otomatis.                        │
│                                                  │
│ Bila menagih denda, isi manual beserta alasannya.│
└──────────────────────────────────────────────────┘
```

Aturan render:

| # | Aturan |
|---|---|
| CF-1 | `conditionOut == null` → tampilkan blok info di atas, **jangan** hitung "penurunan tingkat" |
| CF-2 | `outcome == 'lost'` → seluruh `<fieldset>` kondisi `disabled`, `update:modelValue` tidak dipancarkan, denda penggantian tampil read-only |
| CF-3 | `condition ∈ (poor, damaged)` → `escalate` dipancarkan sekali per perubahan, bukan per render |
| CF-4 | Foto wajib bila penurunan ≥ 2 tingkat; tombol submit disabled sampai minimal 2 foto |
| CF-5 | `notes` maks 1000 karakter |
| CF-6 | Radio memakai `<fieldset>` + `<legend>` per kelompok (A-6) |
| CF-7 | Hasil kondisi adalah **turunan** dari matriks; tidak ada input langsung `condition` |

#### 6.2.6 `MemberLookup.vue`

```
┌───────────────────────────────────────────────┐
│ Anggota                                       │
│ ┌───────────────────────────────────────────┐ │
│ │ 🔍 Nama, email, atau ID anggota           │ │
│ └───────────────────────────────────────────┘ │
│ ┌───────────────────────────────────────────┐ │
│ │ [foto] Budi Santoso                       │ │
│ │        M-2024-003 · Mahasiswa             │ │
│ │        Kuota 1/3 · Denda Rp0              │ │
│ └───────────────────────────────────────────┘ │
└───────────────────────────────────────────────┘
```

| Prop | Tipe |
|---|---|
| `modelValue` | `Member \| null` |
| `disabled` | `boolean` |

Emit: `update:modelValue` (`Member | null`), `blocked` (`reason: 'inactive' | 'fines' | 'quota'`).

Menampilkan peringatan bila:
- `status !== 'active'` → banner merah "Anggota tidak aktif"
- `fines > 0` → banner merah "Tunggakan Rp X"
- `active_borrowings_count >= max_books` → banner oranye "Kuota penuh"

Ketiga kondisi membuat tombol "Proses" disabled di parent.

Aturan render: QR member yang dipindai mengisi komponen ini secara otomatis (bukan input terpisah); hasil pencarian maksimal 10; `member_id` selalu ditampilkan karena dipakai verifikasi fisik kartu.

#### 6.2.7 `CopyPickerList.vue` (keranjang scan)

```
┌─────────────────────────────────────────┐
│ Keranjang (2)                           │
├─────────────────────────────────────────┤
│ PIP-EX-0007-0003                    ✕   │
│ Laskar Pelangi · Baik                   │
├─────────────────────────────────────────┤
│ PIP-EX-0009-0001                    ✕   │
│ Bumi Manusia · Cukup                    │
├─────────────────────────────────────────┤
│ + Scan eksemplar lain                   │
└─────────────────────────────────────────┘
```

| Prop | Tipe |
|---|---|
| `items` | `BookCopy[]` |
| `maxItems` | `number` (default 10) |
| `disabled` | `boolean` |

| Emit | Payload |
|---|---|
| `remove` | `copyId: number` |

Validasi klien saat menambah:
1. Kode sudah ada → tolak, toast "Eksemplar sudah di keranjang"
2. Judul sudah ada → tolak, "Judul ini sudah ada di keranjang" (RULE-05)
3. `label_status !== 'applied'` → tolak, "Stiker belum ditempel"
4. `circulation_status !== 'available'` dan bukan `reserved` untuk member ini → tolak

> Validasi klien hanya untuk UX. Server tetap memvalidasi ulang.

Catatan: "toast" pada daftar di atas berarti banner inline (§6.4), karena tidak ada toast library yang diregistrasi. State: `empty` (keranjang kosong → hanya "+ Scan eksemplar lain"), `full` (`items.length >= maxItems` → tombol scan dinonaktifkan).

#### 6.2.8 `LabelGrid.vue`

```
┌─────────────────────────────────────────────────┐
│ A4 · 210 × 297 mm · 2 kolom × 5 baris           │
│                                                 │
│ ┌──────────────┐ ┌──────────────┐               │
│ │ ┌──┐         │ │ ┌──┐         │               │
│ │ │QR│ Laskar  │ │ │QR│ Bumi    │               │
│ │ └──┘ Pelangi │ │ └──┘ Manusia │               │
│ │ PIP-EX-0007..│ │ PIP-EX-0009..│               │
│ │ A-01-03      │ │ A-02-01      │               │
│ └──────────────┘ └──────────────┘               │
│ ┌──────────────┐ ┌──────────────┐               │
│ │ ...          │ │ ...          │               │
│ └──────────────┘ └──────────────┘               │
└─────────────────────────────────────────────────┘
```

| Prop | Tipe |
|---|---|
| `labels` | `LabelData[]` |
| `size` | `'8x5' \| '7x4'` |
| `showCutLines` | `boolean` (default `true`) |

```ts
interface LabelData {
  copy_code: string
  book_title: string
  author: string
  location_code: string | null
  call_number: string | null
  qr_data_url: string
}
```

Detail ukuran, margin, dan tipografi: §9.4–§9.5 dokumen ini.

Aturan render: `copy_code` **tidak pernah** di-ellipsis; judul boleh 2 baris + ellipsis; `location_code == null` → baris lokasi dihilangkan (bukan "null"); `qr_data_url` kosong → kotak placeholder abu + peringatan, jangan cetak label tanpa QR.

### 6.3 Pola state standar (wajib konsisten)

Setiap view baru mengikuti pola yang sama:

```vue
<script setup lang="ts">
const isLoading = ref(true)
const isSubmitting = ref(false)
const error = ref<string | null>(null)
const items = ref<T[]>([])
const page = ref(1)
const lastPage = ref(1)

async function load() {
  isLoading.value = true
  error.value = null
  try {
    const res = await service.list({ page: page.value })
    items.value = res.data
    lastPage.value = res.pagination.last_page
  } catch (e: any) {
    error.value = e.response?.data?.message ?? 'Gagal memuat data'
  } finally {
    isLoading.value = false
  }
}
</script>
```

| State | Tampilan |
|---|---|
| `isLoading` | `<DataTable :loading="true" />` atau skeleton |
| `error` | Banner merah di atas tabel + tombol "Coba Lagi" |
| empty | `emptyMessage` pada `DataTable` |
| `isSubmitting` | `BaseButton :loading` |

**Larangan:** `window.confirm` (seperti `FinesView.vue`) — gunakan `ConfirmDialog`.

Tambahan: state `offline` (navigator offline / `ERR_NETWORK`) memakai banner kuning "Tidak ada koneksi — data mungkin tidak terbaru", dan state `partial` (sebagian request paralel gagal) menampilkan badge "Sebagian data gagal dimuat" pada blok yang gagal saja.

### 6.4 Notifikasi & konfirmasi

| Kejadian | Komponen | Teks |
|---|---|---|
| Retire eksemplar | `ConfirmDialog` type `danger` | "Eksemplar akan dikeluarkan dari koleksi secara permanen. Kode tidak dapat dipakai ulang." |
| Tandai hilang | `ConfirmDialog` type `danger` | "Eksemplar akan ditandai hilang. Tindakan ini tercatat di audit." |
| Hapus eksemplar | `ConfirmDialog` type `danger` | Hanya muncul bila eksemplar tanpa histori |
| Pindah rak | `BaseModal` | Form + alasan wajib |
| Selesaikan inspeksi dengan celah | `BaseModal` | Ringkasan + peringatan |
| Cetak ulang label | `ConfirmDialog` type `warning` | "Kode eksemplar tidak berubah. Stiker lama harus dimusnahkan." |

Tidak ada toast library terpasang (`vue-toastification` ada di `package.json` tapi tidak diregistrasi). Gunakan banner inline, konsisten dengan view yang sudah ada.

Tambahan:

| Kejadian | Komponen | Teks |
|---|---|---|
| Kirim `pending_label` ke perawatan (HI-9) | `ConfirmDialog` type `warning` | "Eksemplar berkondisi buruk akan dipindahkan ke Perawatan, bukan Tersedia." |
| Tandai stiker terpasang | `ConfirmDialog` type `info` | "Pastikan stiker sudah menempel pada eksemplar yang benar. Kode tidak berubah." |
| Scan QR `pending_label` di Scan Center | banner merah | "Stiker belum ditempel. Tempel stiker lalu coba lagi." |
| `not_found` pada eksemplar non-`available` (HI-10) | banner oranye | "Eksemplar sedang dipinjam — gunakan Lewati, bukan Tidak Ditemukan." |

### 6.5 Aksesibilitas

| # | Aturan |
|---|---|
| A-1 | Semua input punya `<label>` (sudah ditangani `BaseInput`/`BaseSelect`) |
| A-2 | Status **tidak** dibedakan hanya dengan warna — selalu ada teks di badge |
| A-3 | Tombol ikon wajib punya `aria-label` |
| A-4 | Modal menangani Escape & focus trap (`BaseModal` sudah) |
| A-5 | Kontras teks minimal 4.5:1 — emerald 700 di atas putih lolos, emerald 500 tidak |
| A-6 | Form pemeriksaan memakai `<fieldset>` + `<legend>` per kelompok |
| A-7 | Scanner tetap bisa dipakai tanpa kamera (input manual) |

Tambahan:

| # | Aturan |
|---|---|
| A-8 | Hasil scan diumumkan lewat `aria-live="polite"` (teks `copy_code` + status) |
| A-9 | Tombol "Proses" yang disabled wajib punya `aria-describedby` ke alasan (tunggakan/kuota) |
| A-10 | Progress bar inspeksi memakai `role="progressbar"` + `aria-valuenow/min/max` |
| A-11 | Fokus otomatis ke field input manual saat state `denied`/`unsupported` |

### 6.6 Ringkasan komponen

| Komponen | Baris (est.) | Dependency baru |
|---|---|---|
| `CopyStatusBadge` | 30 | tidak |
| `CopyConditionBadge` | 30 | tidak |
| `CopySearchSelect` | 90 | tidak |
| `CopyPickerList` | 80 | tidak |
| `QrScannerPanel` | 120 | tidak |
| `MemberLookup` | 90 | tidak |
| `ConditionForm` | 150 | tidak |
| `LabelGrid` | 110 | tidak |
| `useQrScanner` (composable) | 60 | tidak |
| `useScannerInput` (composable) | 40 | tidak |
| **Total** | **~800** | **0** |

Lokasi file:

| Komponen | Path |
|---|---|
| `CopyStatusBadge.vue` | `src/components/copies/CopyStatusBadge.vue` |
| `CopyConditionBadge.vue` | `src/components/copies/CopyConditionBadge.vue` |
| `CopySearchSelect.vue` | `src/components/copies/CopySearchSelect.vue` |
| `CopyPickerList.vue` | `src/components/copies/CopyPickerList.vue` |
| `QrScannerPanel.vue` | `src/components/scanner/QrScannerPanel.vue` |
| `MemberLookup.vue` | `src/components/scanner/MemberLookup.vue` |
| `ConditionForm.vue` | `src/components/returns/ConditionForm.vue` |
| `LabelGrid.vue` | `src/components/labels/LabelGrid.vue` |
| `useQrScanner.ts` | `src/composables/useQrScanner.ts` |
| `useScannerInput.ts` | `src/composables/useScannerInput.ts` |

---

## 7. Matriks State UI (loading/empty/success/error/offline/partial) per halaman utama

| Halaman | loading | empty | success | error | offline | partial |
|---|---|---|---|---|---|---|
| `/copies` | `DataTable :loading` | "Belum ada eksemplar. Tambah eksemplar pertama." + tombol | tabel + paginasi | banner merah + "Coba Lagi" | banner kuning, data cache terakhir | filter gagal dimuat → toolbar menampilkan "Filter tidak tersedia" |
| `/copies/:id` | skeleton header + riwayat | riwayat kosong: "Belum ada riwayat tercatat" | detail + QR + riwayat | halaman error + kembali | banner kuning | QR gagal dirender → placeholder + pesan |
| `/scan` | inisialisasi kamera (spinner) | keranjang kosong | hasil transaksi + bukti | modal error per item | banner "Offline — transaksi tidak dapat diproses", keranjang tetap | kamera gagal tapi USB/manual jalan → banner info |
| `/inspections` | tabel loading | "Belum ada sesi inspeksi" | daftar + progress | banner + retry | banner kuning | progres gagal dimuat → kolom progres "—" |
| `/inspections/:id` | progress + daftar loading | tidak ada target → "Tidak ada eksemplar dalam cakupan" | scan + hasil + progres | error scan per baris | banner, scan lokal tetap tercatat di memori | daftar "belum discan" gagal dimuat → panel kosong + retry |
| `/maintenance` | tabel loading | "Tidak ada kasus perawatan" | daftar kasus | banner + retry | banner kuning | biaya gagal dimuat → "—" |
| `/labels` | batch loading | "Tidak ada label yang perlu dicetak" | pratinjau grid | validasi gagal → daftar V-1..V-6 | banner kuning; cetak tetap bisa dari data terakhir | sebagian `qr_data_url` kosong → label ditandai, tidak dicetak |
| `/locations` | tabel loading | "Belum ada lokasi rak" | daftar + jumlah eksemplar | banner + retry | banner kuning | jumlah eksemplar gagal dimuat → "—" |
| Android detail buku | skeleton | katalog kosong | titik ketersediaan + tombol | dialog error + retry | state `Offline` + retry | detail ada, ketersediaan gagal → baris "Ketersediaan tidak dapat dimuat" |
| Android scanner | `isProcessing` | — | hasil scan | error state + kamera tetap hidup | state `Offline`, scanner tetap aktif | QR dikenali tapi lookup gagal → tampilkan kode + "Coba Lagi" |

Aturan lintas halaman: setiap state harus bisa keluar tanpa reload penuh; `error` tidak boleh menghapus data yang sudah tampil (kecuali 401).

---

## 8. Hak Akses & Perbedaan Tampilan per Role (admin / petugas / member / guest / tester)

### 8.1 Definisi role

| Role | Deskripsi | Boleh |
|---|---|---|
| `admin` | Kepala perpustakaan / admin sistem | Semua |
| `petugas` | Staff sirkulasi | Operasional harian, **tanpa** operasi destruktif |
| `staff` | Sinonim `petugas` (dipertahankan untuk kompatibilitas) | Sama dengan `petugas` |
| `member` | Anggota | Katalog, pinjam, kembali, perpanjang, denda, ulasan |
| `guest` | Pengunjung tanpa akun | Katalog saja |
| `tester` | Akun uji | **Hanya di environment non-produksi** |

### 8.2 Tampilan per halaman

| Halaman | admin | petugas/staff | member | guest | tester |
|---|---|---|---|---|---|
| `/copies` | penuh + Retire/Hilang/Hapus | penuh **tanpa** Retire/Hilang/Hapus | tidak ada menu; 403 bila URL dipaksa | tidak ada | penuh di non-produksi; 403 di produksi |
| `/copies/:id` | penuh | tanpa aksi destruktif | 403 | 403 | sesuai environment |
| `/scan` | penuh | penuh | 403 | 403 | sesuai environment |
| `/inspections` | + tombol "Buat Sesi" | tanpa "Buat Sesi" | 403 | 403 | sesuai environment |
| `/inspections/:id` | penuh + "Batal Sesi" | penuh (tanpa batal) | 403 | 403 | sesuai environment |
| `/maintenance` | penuh (`replace`/`retire`) | tanpa `replace`/`retire` | 403 | 403 | sesuai environment |
| `/labels` | penuh | penuh (cetak + cetak ulang) | 403 | 403 | sesuai environment |
| `/locations` | penuh | penuh (tanpa hapus permanen) | 403 | 403 | sesuai environment |
| `/users`, `/settings` | penuh | 403 | 403 | 403 | 403 di produksi |
| Android katalog | — | — | penuh | katalog saja | sebagai member |
| Android detail buku | — | — | titik ketersediaan, tanpa `copy_code` | katalog saja | sebagai member |

### 8.3 Matriks operasi eksemplar

| Operasi | admin | petugas/staff | member | guest |
|---|---|---|---|---|
| Lihat daftar eksemplar | ✅ | ✅ | ❌ | ❌ |
| Lihat detail eksemplar | ✅ | ✅ | ❌ | ❌ |
| Buat eksemplar | ✅ | ✅ | ❌ | ❌ |
| Bulk generate | ✅ | ✅ | ❌ | ❌ |
| Ubah kondisi | ✅ | ✅ | ❌ | ❌ |
| Pindah lokasi | ✅ | ✅ | ❌ | ❌ |
| Ubah status label | ✅ | ✅ | ❌ | ❌ |
| Cetak label | ✅ | ✅ | ❌ | ❌ |
| Scan pinjam/kembali | ✅ | ✅ | ❌ | ❌ |
| Jalankan inspeksi | ✅ | ✅ | ❌ | ❌ |
| Buat sesi inspeksi | ✅ | ❌ | ❌ | ❌ |
| Selesaikan inspeksi | ✅ | ✅ | ❌ | ❌ |
| Buka kasus perawatan | ✅ | ✅ | ❌ | ❌ |
| Tutup kasus perawatan | ✅ | ✅ | ❌ | ❌ |
| **Retire eksemplar** | ✅ | ❌ | ❌ | ❌ |
| **Tandai hilang** | ✅ | ❌ | ❌ | ❌ |
| **Tandai ditemukan** | ✅ | ❌ | ❌ | ❌ |
| **Hapus eksemplar** | ✅ | ❌ | ❌ | ❌ |
| **Lihat audit log** | ✅ | ❌ | ❌ | ❌ |
| **Ubah setting** | ✅ | ❌ | ❌ | ❌ |
| **Kelola user** | ✅ | ❌ | ❌ | ❌ |
| Lihat ketersediaan agregat | ✅ | ✅ | ✅ | ✅ |
| Pinjam | ❌ | ❌ | ✅ | ❌ |

> Baris "Cetak label" mencakup cetak pertama dan **cetak ulang** (`LabelPrintPolicy::print`, `::reprint`) — keduanya staff, bukan admin. Alasan: cetak ulang tidak mengubah identitas eksemplar (BR-LABEL-02).

> Perbedaan kunci dari kondisi aktual: **petugas tidak lagi bisa** melakukan operasi destruktif. Ini menutup SEC-03.

### 8.4 Aturan QR per role

| # | Aturan |
|---|---|
| QR-1 | QR eksemplar **hanya** berisi `copy_code`. Tidak ada data pribadi (RULE-09) |
| QR-2 | QR member **tidak** berisi `password`, `email`, atau token |
| QR-3 | QR bukan pengganti autentikasi — semua endpoint tetap memerlukan token |
| QR-4 | Memindai QR orang lain tidak memberi akses apa pun tanpa token staff |
| QR-5 | `copy_code` boleh diketahui publik tanpa risiko (tidak dapat ditebak untuk akses) |

Konsekuensi tampilan:

| Role | QR yang boleh dipindai | QR yang boleh ditampilkan |
|---|---|---|
| admin, petugas/staff | QR eksemplar, QR member, QR judul lama | QR eksemplar (detail + label) |
| member | QR judul (katalog) | QR kartu member sendiri |
| guest | tidak ada (katalog tanpa QR) | tidak ada |
| tester | sama dengan admin **hanya** di non-produksi | sama |

> Guard klien bukan keamanan (SEC-10). `ROLE_MATRIX` hanya mencegah kebingungan UI.

---

## 9. QR & Stiker

Semua angka di bagian ini adalah **spesifikasi desain**, bukan hasil pengukuran perangkat cetak.

### 9.1 Keputusan format

| # | Keputusan | Alasan |
|---|---|---|
| Q-01 | QR eksemplar memuat **kode polos** `PIP-EX-0007-0003`, bukan JSON | Lebih pendek → modul QR lebih besar → lebih mudah dipindai |
| Q-02 | QR lama (`{"type":"book",...}`) tetap dikenali | Stiker lama mungkin masih menempel |
| Q-03 | Satu stiker per **eksemplar fisik**, bukan per judul | Inti perubahan model |
| Q-04 | Ukuran utama **80 × 50 mm** (8 × 5 cm) pada A4 | Diminta requirement; cukup untuk QR 30 mm + 3 baris teks |
| Q-05 | Tanpa logo pada stiker | GAP-09: requirement menyatakan tanpa logo |
| Q-06 | Kode eksemplar **tidak pernah berubah** walau stiker dicetak ulang | BR-LABEL-02 |
| Q-07 | QR dibuat di **backend** (simple-qrcode), bukan klien | Konsistensi + bisa dipakai cetak server-side |

### 9.2 Payload QR (format utama, alternatif, format lama, normalisasi input manual)

#### 9.2.1 Format utama (eksemplar)

```
PIP-EX-0007-0003
```

16 karakter. Level koreksi error **M** (15%) cukup untuk stiker berdebu.

#### 9.2.2 Format alternatif (bila suatu saat butuh tipe eksplisit)

```json
{"t":"copy","v":1,"c":"PIP-EX-0007-0003"}
```

38 karakter. **Hanya dipakai** bila ada kebutuhan membedakan tipe tanpa lookup. Untuk stiker cetak, gunakan §9.2.1.

#### 9.2.3 Format lama yang tetap harus dikenali

| Payload | Sumber | Perlakuan |
|---|---|---|
| `{"type":"book","id":7,"isbn":"...","title":"..."}` | `BookController::qrCode()` baris 160-165 | Resolve ke `Book`, tampilkan pilihan eksemplar |
| `{"type":"member","id":3,"member_id":"M-003","name":"..."}` | `MembersView.vue:216-226` | Resolve ke `Member` |
| `{"type":"member",...,"password":"..."}` | idem (versi lama) | Resolve ke `Member`, **abaikan** `password`, tandai peringatan |
| `PIP-EX-0007-0003` | **baru** | Resolve ke `BookCopy` |
| `https://<host>/c/PIP-EX-0007-0003` | QR berbasis URL (opsional) | Ambil segmen terakhir |

#### 9.2.4 Aturan normalisasi input manual

```php
function normalizeCopyCode(string $raw): string
{
    $s = strtoupper(trim($raw));
    $s = preg_replace('/\s+/', '', $s);

    // toleransi salah baca
    $s = str_replace(['O', 'Q'], '0', $s);
    $s = str_replace(['I', 'L'], '1', $s);   // hanya pada segmen numerik

    // buang pemisah, lalu susun ulang
    $s = preg_replace('/[^A-Z0-9]/', '', $s);

    // cocokkan ke PIP EX XXXX XXXX
    if (preg_match('/^PIPEX(\d{4})(\d{4})$/', $s, $m)) {
        return "PIP-EX-{$m[1]}-{$m[2]}";
    }

    return $raw;
}
```

Diterapkan di `QrResolverService`. Tidak diterapkan pada payload JSON.

Catatan implementasi: komentar "hanya pada segmen numerik" belum tercermin di kode (penggantian `I`/`L` dilakukan pada seluruh string, sehingga `PIP` tetap aman karena tidak mengandung `I`/`L`, tetapi `EX` juga aman). **[GAP]** bila segmen huruf lain ditambahkan nanti, aturan ini harus dipersempit.

### 9.3 Struktur kode eksemplar + alasan bukan ULID di QR

```
PIP-EX-0007-0003
│   │   │    └── nomor urut eksemplar dalam judul (4 digit)
│   │   └─────── nomor urut judul (4 digit)
│   └─────────── penanda "EXemplar"
└─────────────── kode perpustakaan
```

| Segmen | Panjang | Rentang | Catatan |
|---|---|---|---|
| `PIP` | 3 | tetap | Singkatan PinjamIn Perpus |
| `EX` | 2 | tetap | Membedakan dari kode lain |
| urut judul | 4 | `0001`–`9999` | Berdasarkan `books.id` yang dipetakan sekali saat migrasi |
| urut eksemplar | 4 | `0001`–`9999` | Per judul |

| Sifat | Nilai |
|---|---|
| Panjang total | 16 karakter (termasuk 2 tanda hubung) |
| Alfabet | digit + huruf kapital tetap |
| Pemisah | `-` (boleh dihilangkan saat input manual) |
| Panjang maksimum kolom DB | `VARCHAR(24)` (ruang untuk format alternatif) |

#### 9.3.1 Kenapa bukan ULID di QR

| Format | Panjang | Modul QR 30 mm | Pemindaian |
|---|---|---|---|
| `PIP-EX-0007-0003` | 16 | ≈ 0.6 mm/modul | sangat mudah |
| `01JCV3X8K9QW4M2N7P5R6T8YAB` | 26 | ≈ 0.4 mm/modul | perlu kamera lebih dekat |
| `PIP-EX-01JCV3X8K9QW4M2N7P5R6T8` | 33 | ≈ 0.3 mm/modul | sering gagal di kamera HP murah |

`ulid` tetap ada di DB sebagai identitas internal (ADR-001), tapi tidak masuk QR.

> **OPEN QUESTION GAP-02:** bila pustakawan menginginkan format lain (mis. memuat tahun atau kode kategori), ganti `CopyCodeGenerator` saja — tidak ada perubahan skema.

### 9.4 Stiker 80 × 50 mm: wireframe ASCII verbatim, pengukuran, zona aman, contoh isi

#### 9.4.1 Wireframe (skala 1 karakter ≈ 1.25 mm)

```
┌────────────────────────────────────────────────────────────────────┐
│ 80 mm × 50 mm                                                      │
│                                                                    │
│   ┌─────────────────────┐   LASKAR PELANGI                         │
│   │                     │   Andrea Hirata                          │
│   │                     │                                          │
│   │        [ QR ]       │   ──────────────────────────             │
│   │      30 × 30 mm     │                                          │
│   │                     │   PIP-EX-0007-0003                       │
│   │                     │                                          │
│   └─────────────────────┘   A-01-03                                │
│                                                                    │
│  ← 4 mm → ← 30 mm →← 3 →←──────── 39 mm ────────→← 4 mm →          │
└────────────────────────────────────────────────────────────────────┘
```

#### 9.4.2 Pengukuran

| Elemen | Nilai | Keterangan |
|---|---|---|
| Lebar stiker | 80 mm | |
| Tinggi stiker | 50 mm | |
| Margin dalam | 4 mm semua sisi | |
| Area konten | 72 × 42 mm | |
| QR | 30 × 30 mm | Posisi kiri, vertikal center |
| Jarak QR–teks | 3 mm | |
| Area teks | 39 × 42 mm | |
| Judul | 9 pt bold, maks 2 baris, ellipsis | |
| Pengarang | 7.5 pt regular, 1 baris, ellipsis | |
| `copy_code` | 10 pt bold monospace | **elemen terpenting** |
| Kode lokasi | 8 pt regular | Opsional |
| Garis pemisah | 0.3 pt, 1 mm di atas `copy_code` | |

#### 9.4.3 Zona aman

| Zona | Isi |
|---|---|
| Wajib terbaca | `copy_code` (10 pt bold) |
| Sebaiknya terbaca | Judul, pengarang |
| Opsional | Lokasi rak, nomor panggil |

Bila ruang tidak cukup (judul sangat panjang), **potong judul**, jangan perkecil `copy_code`.

#### 9.4.4 Contoh isi

```
┌───────────────────────────────────────┐
│ ┌─────────┐  BUMI MANUSIA             │
│ │         │  Pramoedya A. Toer        │
│ │  [QR]   │  ─────────────────        │
│ │         │  PIP-EX-0009-0001         │
│ └─────────┘  A-02-01                  │
└───────────────────────────────────────┘
```

### 9.5 Halaman A4: grid 80×50, grid 70×40, garis potong

#### 9.5.1 Grid 80 × 50 mm

A4 portrait: **210 × 297 mm**.

| Parameter | Nilai |
|---|---|
| Margin halaman | 10 mm semua sisi |
| Area cetak | 190 × 277 mm |
| Kolom | **2** |
| Baris | **5** |
| Ukuran grid | 160 × 250 mm |
| Sisa horizontal | 30 mm → jarak antar kolom 30 mm (atau 15 mm kiri-kanan) |
| Sisa vertikal | 27 mm → jarak antar baris 5.4 mm |
| Label per halaman | **10** |

```
┌───────────────────────────── A4 210 × 297 ─────────────────────────────┐
│ ←10→                                                              ←10→ │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │ 80×50                │            │ 80×50                │          │
│  └──────────────────────┘            └──────────────────────┘          │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │                      │            │                      │          │
│  └──────────────────────┘            └──────────────────────┘          │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │                      │            │                      │          │
│  └──────────────────────┘            └──────────────────────┘          │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │                      │            │                      │          │
│  └──────────────────────┘            └──────────────────────┘          │
│  ┌──────────────────────┐            ┌──────────────────────┐          │
│  │                      │            │                      │          │
│  └──────────────────────┘            └──────────────────────┘          │
│                                                                        │
│                        ← 10 label / halaman →                          │
└────────────────────────────────────────────────────────────────────────┘
```

#### 9.5.2 Grid 70 × 40 mm (alternatif)

| Parameter | Nilai |
|---|---|
| Kolom × baris | 2 × 6 |
| Ukuran grid | 140 × 240 mm |
| Label per halaman | **12** |
| QR | 25 × 25 mm |
| `copy_code` | 9 pt |

#### 9.5.3 Garis potong

| Opsi | Keterangan |
|---|---|
| `showCutLines: true` (default) | Garis 0.2 pt abu 50% pada batas stiker |
| `showCutLines: false` | Untuk kertas stiker pre-cut (label sheet) |

Garis potong **tidak** boleh menyentuh area konten (margin 4 mm melindungi).

### 9.6 Spesifikasi QR teknis (pemanggilan, uji keterbacaan minimum)

| Parameter | Nilai |
|---|---|
| Library backend | `simplesoftwareio/simple-qrcode ^4.2` (**sudah terpasang**) |
| Format | PNG |
| Ukuran generate | 300 × 300 px |
| Ukuran cetak | 30 × 30 mm (≈ 254 dpi efektif) |
| Error correction | `M` (15%) |
| Margin (quiet zone) | 4 modul |
| Warna | Hitam `#000000` di putih `#FFFFFF` |
| Inversi | **dilarang** (putih di hitam sering gagal) |

#### 9.6.1 Pemanggilan

```php
$png = QrCode::format('png')
    ->size(300)
    ->errorCorrection('M')
    ->margin(1)
    ->generate($copy->copy_code);
```

Pola ini konsisten dengan `BookController::qrCode()` baris 170.

#### 9.6.2 Uji keterbacaan minimum

| Skenario | Syarat |
|---|---|
| Kamera HP 8 MP, jarak 15 cm | Terbaca < 1 detik |
| Cetak laser 600 dpi | Terbaca |
| Cetak inkjet 300 dpi | Terbaca |
| Setelah 100× pemindaian | Masih terbaca (uji ketahanan) |
| Sudut miring 30° | Terbaca |

Bila gagal: perbesar QR ke 35 mm dan kurangi area teks.

### 9.7 Alur cetak (`printed` → `applied`, reprint + aturan LB-03)

```
1. Staff buka /labels
2. Pilih sumber:
   - Semua eksemplar label_status = 'pending'
   - Per judul
   - Pilih manual
3. Sistem ambil data:
   GET /api/staff/labels/batch?book_id=&copy_ids=
4. Pratinjau grid (LabelGrid.vue)
5. Pilih metode:
   (a) PDF klien  → jspdf (SUDAH ADA)
   (b) Cetak langsung → window.print() + @page
   (c) PDF server → BUTUH DEPENDENSI BARU (ADR-006)
6. Setelah tercetak:
   POST /api/staff/labels/reprint  → label_status = 'printed' (kecuali sudah 'applied', lihat §7.2)
7. Staff tempel stiker, lalu:
   PUT /api/staff/book-copies/{id}/label { label_status: 'applied' }
```

#### 9.7.1 Kenapa dua langkah (`printed` → `applied`)

| Alasan | Detail |
|---|---|
| Fisik | Mencetak belum berarti menempel |
| Kesalahan | Stiker bisa tertukar saat menempel |
| Guard | LB-03 mencegah eksemplar `available` dengan label `pending` |

Bila `PRINT_MARKS_APPLIED=false`, pencetakan hanya menghasilkan `printed`.

#### 9.7.2 Cetak ulang

| Aturan | Detail |
|---|---|
| Kode **tidak berubah** | BR-LABEL-02 |
| Alasan wajib | `stiker rusak`, `hilang`, `salah tempel` |
| Event | `label_reprinted` dengan `metadata.print_count` |
| Stiker lama | Wajib dimusnahkan; UI menampilkan peringatan |
| Batas | Tidak ada batas, tapi > 3× per eksemplar memicu laporan |

**Aturan status label saat cetak ulang (wajib):**

| `label_status` sebelum | Sesudah cetak ulang | Alasan |
|---|---|---|
| `pending` | `printed` | cetak pertama |
| `damaged` | `printed` | stiker lama rusak, sudah dilepas |
| `printed` | `printed` | cetak ulang sebelum ditempel |
| `applied` | **tetap `applied`** | stiker lama masih menempel dan valid sampai diganti; menurunkan ke `printed` akan melanggar LB-03 (`available` wajib `applied`) |

Endpoint `POST /staff/labels/reprint` menangani **pencatatan cetak** (pertama maupun ulang), bukan menghasilkan PDF. Payload: `{ "copy_ids": [12, 13], "reason": "stiker rusak" }`. `reason` wajib hanya bila minimal satu eksemplar sudah pernah dicetak.

> Nama endpoint dipertahankan demi kompatibilitas dokumen lain, tetapi maknanya "catat cetak". Alternatif yang lebih jelas: `POST /staff/labels/mark-printed`.

> **HI-3 (review):** versi awal `04-BACKEND-AND-API-SPECIFICATION.md` §7 (dahulu `10` §3.9) menulis "reprint → `label_status = printed`" tanpa syarat. Untuk eksemplar `applied` + `available`, itu melanggar LB-03. Matriks di atas adalah koreksinya; UI wajib mengikuti matriks ini, bukan menurunkan semua ke `printed`.

### 9.8 Tiga opsi implementasi cetak + CSS `@page` verbatim

| Opsi | Kebutuhan | Kelebihan | Kekurangan |
|---|---|---|---|
| **A. jspdf (klien)** | Sudah ada | Nol dependency, sudah dipakai `ReportsView` | Kontrol presisi terbatas; QR harus di-render klien (`qrcode.vue`) |
| **B. window.print()** | Sudah ada | Paling presisi (CSS `@page`), dukungan font penuh | Bergantung dialog print browser; sulit diotomasi |
| **C. PDF server** | **Butuh library baru** (`barryvdh/laravel-dompdf` atau `mpdf`) | Konsisten, bisa dijadwalkan, bisa di-email | Menambah dependensi PHP |

> **Rekomendasi:** mulai dengan **B** (paling murah dan paling presisi), sediakan **A** sebagai fallback. **C** ditunda sampai ada kebutuhan cetak massal terjadwal.
>
> Lihat ADR-006 di `09-RISK-GAP-AND-ARCHITECTURE-DECISIONS.md` §6.2.

#### 9.8.1 CSS `@page` untuk opsi B

```css
@page {
  size: A4 portrait;
  margin: 10mm;
}

@media print {
  .no-print { display: none !important; }   /* sudah ada di style.css:152-156 */
  .label-sheet { display: grid; grid-template-columns: repeat(2, 80mm); gap: 5.4mm 30mm; }
  .label { width: 80mm; height: 50mm; break-inside: avoid; }
  -webkit-print-color-adjust: exact;
  print-color-adjust: exact;
}
```

> `.no-print` sudah ada di `src/style.css` tetapi belum dipakai template mana pun — sekarang dipakai.

### 9.9 Validasi sebelum cetak

| # | Cek | Pesan bila gagal |
|---|---|---|
| V-1 | `copy_code` tidak kosong | "Eksemplar belum punya kode" |
| V-2 | `copy_code` unik dalam batch | "Kode ganda terdeteksi" |
| V-3 | `circulation_status !== 'retired'` | "Eksemplar dikeluarkan tidak dapat dicetak" |
| V-4 | `label_status ∈ (pending, damaged)` atau `reprint=true` | "Gunakan menu cetak ulang" |
| V-5 | Jumlah ≤ 500 per batch | "Maksimal 500 label per cetak" |
| V-6 | Judul tidak kosong | "Data buku tidak lengkap" |

Validasi klien hanya UX; server mengulang semuanya.

### 9.10 Penanganan stiker bermasalah

| Masalah | Alur |
|---|---|
| QR tidak terbaca | Staff ketik `copy_code` manual → event `manual_identification` |
| QR terbaca tapi salah eksemplar | `label_mismatch` event + koreksi `book_id` oleh admin |
| Stiker hilang | `label_status = 'damaged'` → cetak ulang |
| Dua stiker sama | Tandai satu `damaged`, investigasi; `copy_code` tidak berubah |
| Stiker menempel di buku salah | Pindahkan stiker **atau** cetak ulang untuk keduanya; catat `label_mismatch` |

### 9.11 Integrasi `QrResolverService`

```
masukan mentah
   │
   ├─ JSON?  → parse, cek "type"/"t"
   │            ├─ "copy"   → BookCopy by copy_code
   │            ├─ "book"   → Book by id  (+ daftar eksemplar available)
   │            └─ "member" → Member by id (abaikan password)
   │
   ├─ URL?   → ambil segmen terakhir → lanjut ke kode polos
   │
   └─ kode polos → normalizeCopyCode() → BookCopy by copy_code
                    └─ gagal? → coba interpretasi sebagai member_id / NIM
```

Keluaran selalu `{ resolved_type, entity, warnings[], suggested_actions[] }`.

Kontrak endpoint: `04-BACKEND-AND-API-SPECIFICATION.md` §7.

### 9.12 Spesifikasi fisik stiker

| Aspek | Rekomendasi | Catatan |
|---|---|---|
| Bahan | Stiker vinyl / polyester | Kertas biasa cepat rusak |
| Perekat | Permanent, tahan lembap | |
| Laminasi | Opsional (glossy) | Melindungi dari gesekan |
| Warna | Putih, cetak hitam | |
| Posisi tempel | Sampul belakang dalam, atau halaman belakang | **OPEN QUESTION** |
| Alternatif | Sampul depan bawah kanan | Lebih cepat dipindai |

**OPEN QUESTION:** posisi tempel baku belum ditentukan. Ini memengaruhi waktu scan (halaman dalam = harus buka buku).

### 9.13 Test yang harus ada

| # | Test | Jenis |
|---|---|---|
| 1 | QR 16 karakter, error correction M | unit |
| 2 | `normalizeCopyCode("pip ex 0007 0003")` → `PIP-EX-0007-0003` | unit |
| 3 | `normalizeCopyCode` menolak input tidak valid | unit |
| 4 | Resolver menerima payload lama `type=book` | unit |
| 5 | Resolver mengabaikan `password` pada QR member lama | unit |
| 6 | Batch 10 label menghasilkan 1 halaman A4 | unit |
| 7 | Batch 11 label menghasilkan 2 halaman | unit |
| 8 | Cetak ulang tidak mengubah `copy_code` | unit |
| 9 | Label `pending` tidak bisa dipinjam | integrasi |
| 10 | QR terbaca dari cetakan nyata | **manual** |

Tambahan:

| # | Test | Jenis |
|---|---|---|
| 11 | Reprint pada `applied` → status tetap `applied` (HI-3) | unit |
| 12 | Reprint tanpa `reason` saat `print_count > 0` → 422 | integrasi |
| 13 | `CopyPickerList` menolak eksemplar `pending_label` | unit |
| 14 | `QrScannerPanel` mengabaikan scan duplikat < 1200 ms | unit |
| 15 | Grid 7×4: 12 label = 1 halaman, 13 label = 2 halaman | unit |

Rujukan strategi: `07-TESTING-AND-QUALITY-ASSURANCE.md` §8.

---

## 10. Yang Sengaja Tidak Dibuat

| Tidak dibuat | Alasan |
|---|---|
| Library scanner QR baru | `BarcodeDetector` + USB + manual cukup |
| Library PDF baru | `jspdf` sudah ada |
| State management baru | Pinia sudah ada |
| Komponen tabel baru | `DataTable` sudah ada |
| Dark mode | Tidak diminta |
| Offline-first (IndexedDB) | Kompleks; scan offline cukup buffer di memori |
| Halaman eksemplar untuk member | Bukan domain member |

Tambahan (mobile & lintas platform):

| Tidak dibuat | Alasan |
|---|---|
| Mode staff di aplikasi Android | Tidak diminta; otorisasi klien tidak dapat diaudit |
| Layar inspeksi di Android | Butuh kamera terus-menerus + tabel lebar → web tablet |
| Cetak label dari Android | Web staff |
| Toast library | Banner inline sudah cukup dan konsisten |
| Design system / tema baru | Design system emerald sudah ada |
| Animasi transisi halaman | Tidak diminta |
| Barcode 1D di stiker | Menunggu GAP-10 |
| Logo pada stiker | GAP-09: requirement menyatakan tanpa logo |
| i18n / multi-bahasa | Tidak diminta |

> `ponytail:` tanpa `jsQR`. Tambah bila Safari/Firefox jadi target wajib.

---

## 11. Yang Belum Diverifikasi

| # | Item | Status | Dampak pada UI/QR |
|---|---|---|---|
| GAP-10 | Perangkat cetak (laser A4 vs thermal) | **Dijawab sementara:** A4 laser, 80×50 mm; **belum diverifikasi pada perangkat** | Menentukan opsi cetak (§9.8). Thermal label printer mengubah grid A4 menjadi satu label per halaman. **[PERLU KEPUTUSAN PEMILIK]** |
| GAP-09 | Logo pada stiker | **Dijawab:** tanpa logo | Tidak ada placeholder logo di wireframe. Bila berubah, area teks menyusut 8–10 mm |
| GAP-02 | Format kode final (`PIP-EX-XXXX-XXXX` vs lain) | **OPEN** | Mengubah lebar `copy_code` pada stiker dan regex validasi |
| — | Posisi tempel baku | **OPEN** | Memengaruhi waktu scan; sampul depan = lebih cepat |
| — | Kertas stiker yang tersedia di pasaran lokal | **GAP** | Menentukan `showCutLines` default |
| — | Apakah perlu barcode 1D selain QR | **OPEN** | Scanner USB lama hanya membaca 1D; bila perlu, tambah barcode horizontal di bawah QR |
| GAP-03 | Reservasi | Belum tersedia | FAQ Android dan label tombol tidak boleh menjanjikan reservasi |
| SEC-10 | Guard role di router | Belum ada (`meta.role` tidak dipakai) | Semua role melihat semua menu saat ini |
| GAP-06 | Akurasi `books.stock` | **OPEN** | Jumlah eksemplar awal di `CopiesView` bisa salah sampai verifikasi fisik |
| — | Dukungan `BarcodeDetector` di browser staff | Belum diuji di perangkat nyata | Bila Safari dipakai, `jsQR` wajib ditambahkan |
| — | Akurasi OCR/pemindaian QR pada cetakan 300 dpi | Belum diuji | Menentukan apakah QR 30 mm cukup atau harus 35 mm |
| — | Perilaku dialog cetak Chrome di Windows untuk margin 10 mm | Belum diuji | Bisa menggeser grid; perlu uji cetak nyata |
| — | Ukuran layar tablet aktual di perpustakaan | **[ASUMSI]** ≥ 1024 px landscape | Tata letak `InspectionRunView` bergantung pada ini |

> Bila scanner USB yang dipakai hanya mendukung barcode 1D (Code 128), tambahkan barcode horizontal di bawah QR yang memuat `copy_code` yang sama. Keputusan ini menunggu GAP-10.

---

## Sumber yang Diserap

| Dokumen asal | Bagian yang diserap |
|---|---|
| `11-ANDROID-MOBILE-SPECIFICATION.md` | §1 stack, §2 prinsip M-1..M-5, §3 perubahan wajib (C-10, `CameraQrScanner.kt`, `ApiConfig.kt`), §4 model data, §5 format QR, §6 `QrScannerViewModel`, §7 layar berubah + wireframe ketersediaan, §8 layar tidak dibuat, §9 `ApiService`, §10 kondisi gagal, §11 test, §12 ringkasan dampak |
| `12-WEB-DASHBOARD-SPECIFICATION.md` | §1 kondisi aktual, §2 prinsip W-1..W-5, §3 halaman baru + router + `ROLE_MATRIX`, §4 `CopiesView`, §5 `CopyDetailView`, §6 `ScanCenterView`, §7 `InspectionsView`, §8 `InspectionRunView`, §9 `MaintenanceView`, §10 `LabelPrintView`, §11 `LocationsView`, §12 halaman existing, §13 T-01..T-09, §14 komponen baru, §15 yang tidak dibuat |
| `13-UI-COMPONENT-SPECIFICATION.md` | §1 token desain, §2–§9 delapan komponen (props/emit/wireframe), §10 pola state, §11 notifikasi & konfirmasi, §12 aksesibilitas A-1..A-7, §13 ringkasan komponen |
| `14-QR-AND-STICKER-SPECIFICATION.md` | §1 Q-01..Q-07, §2 payload + normalisasi, §3 struktur kode + alasan bukan ULID, §4 stiker 80×50, §5 grid A4, §6 QR teknis, §7 alur cetak + matriks reprint, §8 tiga opsi cetak + CSS `@page`, §9 validasi, §10 stiker bermasalah, §11 `QrResolverService`, §12 spesifikasi fisik, §13 GAP, §14 test |
| `22-DESIGN-REVIEW.md` | HI-3 (matriks reprint), HI-9 (`pending_label` buntu), HI-10 (`not_found` hanya `available`), ME-3 (mobile tanpa `book_copy_id`), ME-5 (ambang hard delete), ME-9 (`outcome` di `ConditionForm`), MI-3 (tabel prop `13-UI-COMPONENT-SPECIFICATION.md` §6.3) |
| `16-SECURITY-AND-ACCESS-CONTROL.md` | §3 matriks role & operasi eksemplar, §5 aturan QR (QR-1..QR-5) + perbaikan SEC-01/SEC-02 |
| `01-PROJECT-AUDIT-AND-CURRENT-ARCHITECTURE.md` | C-10, SEC-01, SEC-02, GAP-01, GAP-02, GAP-03, GAP-09, GAP-10 |
