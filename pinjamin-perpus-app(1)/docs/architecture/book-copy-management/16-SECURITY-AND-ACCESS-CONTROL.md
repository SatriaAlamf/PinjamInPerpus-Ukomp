# 16 — SECURITY & ACCESS CONTROL

Status: **DESIGN ONLY.**
Basis: analisis kode aktual, bukan asumsi. Setiap temuan punya bukti path.

---

## 1. Model Otorisasi Aktual

```
users.role ∈ { admin, petugas, staff, member, guest, tester }

User::isAdmin()      -> role ∈ (admin, petugas, staff, tester)     [User.php:121-124]
User::isMember()     -> role ∈ (member, tester)                    [User.php:137-140]
User::isGuest()      -> role == guest                              [User.php:145-148]
User::isTester()     -> role == tester                             [User.php:129-132]
```

Middleware (registrasi di `bootstrap/app.php`):

| Alias | Kelas | Logika |
|---|---|---|
| `staff-only` | `EnsureStaffOrAdmin` | `!$user \|\| !$user->isAdmin()` → 403 |
| `active-member` | `EnsureActiveMember` | punya `members` aktif & tidak terblokir |

**Tidak ada** `admin-only`. **Tidak ada** Policy. **Tidak ada** Gate.

---

## 2. Temuan Keamanan (kondisi aktual)

| # | Tingkat | Temuan | Bukti | Dampak |
|---|---|---|---|---|
| SEC-01 | **Kritis** | Password plaintext ditanamkan ke QR member & dapat diunduh PNG | `web-staff-vite/src/views/MembersView.vue:217-226, 536` | Kredensial tercetak di kartu anggota |
| SEC-02 | **Kritis** | `ScanMode.LOGIN` membaca `password` dari QR lalu login otomatis | `ui/viewmodel/QrScannerViewModel.kt:100-127` | Kredensial berpindah antar perangkat tanpa enkripsi |
| SEC-03 | **Tinggi** | Tidak ada pemisahan admin vs petugas | `User.php:121-124`, `EnsureStaffOrAdmin.php` | Petugas bisa hapus buku, ubah setting, kelola user |
| SEC-04 | **Tinggi** | `tester` mendapat akses penuh | `User::isAdmin()` mencakup `tester` | Bila akun tester bocor → akses total |
| SEC-05 | **Tinggi** | `HttpLoggingInterceptor(BODY)` selalu aktif di Android | `data/remote/ApiConfig.kt` | Token & data pribadi di logcat |
| SEC-06 | **Tinggi** | Demo credential tercetak di halaman login | `web-staff-vite/src/views/LoginView.vue:11-12, 114-123` | Kredensial default diketahui publik |
| SEC-07 | **Sedang** | `scanReturn()` mencari pinjaman aktif hanya dari `book_id` | `BorrowingController.php:576-578` | Mengembalikan pinjaman milik member lain |
| SEC-08 | **Sedang** | Tidak ada rate limit pada endpoint scan/borrow | `routes/api.php` | Enumerasi & penyalahgunaan |
| SEC-09 | **Sedang** | Base URL ngrok hardcoded | `ApiConfig.kt` | Trafik berpotensi ke host pihak ketiga |
| SEC-10 | **Sedang** | Role hanya dicek saat login di klien | `web-staff-vite/src/stores/auth.ts:22` | `localStorage.user` dimanipulasi = bypass UI |
| SEC-11 | **Sedang** | Tidak ada audit log | tidak ada tabel | Tidak bisa investigasi kehilangan |
| SEC-12 | **Rendah** | `isbn` unik memaksa staff memakai ISBN palsu | `create_books_table` | Data kotor |

---

## 3. Matriks Hak Akses Target

### 3.1 Definisi role

| Role | Deskripsi | Boleh |
|---|---|---|
| `admin` | Kepala perpustakaan / admin sistem | Semua |
| `petugas` | Staff sirkulasi | Operasional harian, **tanpa** operasi destruktif |
| `staff` | Sinonim `petugas` (dipertahankan untuk kompatibilitas) | Sama dengan `petugas` |
| `member` | Anggota | Katalog, pinjam, kembali, perpanjang, denda, ulasan |
| `guest` | Pengunjung tanpa akun | Katalog saja |
| `tester` | Akun uji | **Hanya di environment non-produksi** |

### 3.2 Matriks operasi eksemplar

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

---

## 4. Implementasi

### 4.1 Middleware `admin-only`

```php
// app/Http/Middleware/EnsureAdmin.php
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || $user->role !== 'admin') {
            return response()->json([
                'success' => false,
                'message' => 'Aksi ini hanya dapat dilakukan oleh admin.',
                'errors'  => ['code' => 'ADMIN_ONLY'],
            ], 403);
        }

        return $next($request);
    }
}
```

Registrasi:

```php
// bootstrap/app.php
$middleware->alias([
    // ...yang sudah ada
    'admin-only' => \App\Http\Middleware\EnsureAdmin::class,
]);
```

### 4.2 Policy

```php
// app/Policies/BookCopyPolicy.php
class BookCopyPolicy
{
    public function viewAny(User $user): bool
    {
        return StaffAccess::isStaff($user);
    }

    public function view(User $user, BookCopy $copy): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, BookCopy $copy): bool
    {
        return $this->viewAny($user) && $copy->circulation_status !== 'retired';
    }

    public function retire(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function markLost(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function markFound(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }

    public function delete(User $user, BookCopy $copy): bool
    {
        return $user->role === 'admin';
    }
}
```

Registrasi di `AppServiceProvider::boot()` (file sudah ada).

Policy lain wajib ada dengan aturan yang sama seperti `09-BACKEND-ARCHITECTURE.md` §5.1:

| Policy | Method | Aturan |
|---|---|---|
| `InspectionPolicy` | `create` | `role === 'admin'` |
| | `execute`, `complete` | staff (ditugaskan atau staff mana pun) |
| | `cancel` | `role === 'admin'` |
| `MaintenancePolicy` | `create`, `update` | staff |
| | `close` | staff |
| | `writeOff` | `role === 'admin'` |
| `LabelPrintPolicy` | `print`, `reprint` | staff |

> **Catatan konsistensi:** `POST /staff/inspections/{id}/complete` = **staff** (`10` #26, `16` §3.2). Yang admin-only adalah **membuat** dan **membatalkan** sesi. Menyelesaikan sesi tidak mengubah status eksemplar (`10` §3.12), jadi aman untuk staff.

### 4.2.1 Helper role bersama

Agar `tester` konsisten di semua policy, jangan duplikasi `in_array()` di tiap policy:

```php
// app/Support/StaffAccess.php
final class StaffAccess
{
    public static function isStaff(User $user): bool
    {
        if ($user->role === 'tester') {
            return ! app()->environment('production');
        }

        return in_array($user->role, ['admin', 'petugas', 'staff'], true);
    }

    public static function isAdmin(User $user): bool
    {
        return $user->role === 'admin'
            || ($user->role === 'tester' && ! app()->environment('production'));
    }
}
```

Semua policy memakai helper ini. `tester` **tidak** otomatis admin di produksi.

### 4.3 Kenapa bukan `isAdmin()`

`isAdmin()` mengembalikan `true` untuk `petugas`, `staff`, **dan** `tester`. Memakainya untuk operasi destruktif akan mempertahankan SEC-03 dan SEC-04. Policy harus membandingkan `role` secara eksplisit.

### 4.4 Perlakuan `tester`

| Environment | Perilaku |
|---|---|
| `local`, `testing` | `tester` diperlakukan sebagai `admin` |
| `production` | `tester` **ditolak** di semua route `staff-only` |

Implementasi: tambahkan pemeriksaan `app()->environment('production')` di `EnsureStaffOrAdmin`.

```php
if ($user->role === 'tester' && app()->environment('production')) {
    return response()->json([
        'success' => false,
        'message' => 'Akun tester tidak diizinkan di lingkungan produksi.',
    ], 403);
}
```

---

## 5. QR sebagai Bukan Kredensial

### 5.1 Aturan

| # | Aturan |
|---|---|
| QR-1 | QR eksemplar **hanya** berisi `copy_code`. Tidak ada data pribadi (RULE-09) |
| QR-2 | QR member **tidak** berisi `password`, `email`, atau token |
| QR-3 | QR bukan pengganti autentikasi — semua endpoint tetap memerlukan token |
| QR-4 | Memindai QR orang lain tidak memberi akses apa pun tanpa token staff |
| QR-5 | `copy_code` boleh diketahui publik tanpa risiko (tidak dapat ditebak untuk akses) |

### 5.2 Perbaikan SEC-01 & SEC-02

| Langkah | File | Aksi |
|---|---|---|
| 1 | `web-staff-vite/src/views/MembersView.vue` | Hapus `data.password = qrPassword.value`; hapus input `qrPassword`; hapus peringatan baris 536 |
| 2 | `mobileandroid/.../QrScannerViewModel.kt` | Hapus `ScanMode.LOGIN`, `handleLoginScan()`, `pendingLoginPassword` |
| 3 | `mobileandroid/.../QRScannerScreen.kt` | Hapus `LoginDataContent`, ubah label mode |
| 4 | Backend `QrResolverService` | Abaikan field `password` bila ada di payload lama; kembalikan `warning: legacy_member_qr_contains_password` |

### 5.3 Migrasi QR kartu member

Kartu yang sudah tercetak masih memuat password. Tindakan:

| Waktu | Aksi |
|---|---|
| Rilis | Backend menolak login via QR (fitur dihapus) |
| Hari 0 | Pengumuman ke member: cetak ulang kartu |
| Hari 0–30 | Staff dapat mencetak ulang QR baru dari `MembersView` |
| Hari 30+ | Password lama sebaiknya direset untuk member yang kartunya beredar |

> **OPEN QUESTION:** apakah perlu memaksa reset password massal. Bergantung pada seberapa banyak kartu berpassword sudah dicetak.

---

## 6. Perlindungan Transaksi

### 6.1 Race condition (SEC-13)

Kode aktual **tidak** memakai transaksi:

| File | Baris | Risiko |
|---|---|---|
| `BorrowingController::store()` | 110-208 | Dua member bisa meminjam eksemplar terakhir |
| `BorrowingController::confirm()` | 211-281 | Konfirmasi ganda |
| `BorrowingController::returnBook()` | 283-334 | Pengembalian ganda |
| `Mobile\BorrowingController::requestBorrow()` | — | Sama |

**Mitigasi wajib:** semua transisi status eksemplar melalui `BookCopyService` dengan `DB::transaction` + `lockForUpdate`.

### 6.2 Idempotensi

| Endpoint | Mekanisme | Status |
|---|---|---|
| `POST /staff/scan/checkin` | cek status borrowing sebelum update | perlu ditambahkan |
| `POST /staff/inspections/{id}/scan` | `UNIQUE(session, copy)` | desain |
| `POST /staff/book-copies/bulk` | transaksi tunggal | desain |
| `POST /borrowings` (lama) | tidak ada | **GAP** — tambah `Idempotency-Key` opsional |

### 6.3 Lock ordering

Untuk mencegah deadlock pada peminjaman multi-item:

```
1. Lock baris members (opsional, untuk kuota)
2. Lock semua book_copies dalam urutan id ASC
3. Lock borrowings
4. Update
```

**Jangan** lock `borrowings` sebelum `book_copies`.

---

## 7. Validasi Input

| Endpoint | Aturan |
|---|---|
| `copy_code` | regex `^PIP-EX-\d{4}-\d{4}$` setelah normalisasi |
| `reason` | min 10 karakter, max 255, wajib untuk retire/mark-lost/condition/location |
| `photos[]` | maks 5, masing-masing ≤ 2 MB, mime `image/jpeg,image/png` |
| `quantity` (bulk) | 1..500 |
| `copy_codes[]` (checkout) | maks 10, unik |
| `location_id` | exists + `is_active = true` |
| `notes` | max 1000 |

### 7.1 Mencegah mass assignment

Semua input melalui `FormRequest`, bukan `$request->all()`. Model `BookCopy` memakai `$fillable` eksplisit — **jangan** `$guarded = []`.

### 7.2 Mencegah SQL injection

`Book::scopeAvailable()` saat ini memakai `whereRaw()` dengan string literal (aman karena tidak ada input), tetapi desain baru **melarang** `whereRaw` dengan interpolasi. Gunakan `whereIn`/`whereColumn`.

---

## 8. Audit Trail

### 8.1 Apa yang dicatat

| Aksi | Tabel | Wajib |
|---|---|---|
| Semua transisi status eksemplar | `book_copy_events` | ya |
| Retire | `book_copy_events` + `audit_logs` | ya |
| Tandai hilang/ditemukan | keduanya | ya |
| Hapus eksemplar | `audit_logs` | ya |
| Ubah kondisi | `book_copy_events` | ya |
| Penurunan kondisi ≥ 2 tingkat | + `audit_logs` | ya |
| Ubah `books.isbn` | `audit_logs` | ya |
| Cetak ulang label > 3× | `audit_logs` | ya |
| Ubah setting sensitif | `audit_logs` | ya |

### 8.2 Isi minimal

`actor_id`, `actor_role`, `action`, `entity_type`, `entity_id`, `before`, `after`, `reason`, `ip_address`, `user_agent`, `created_at`.

### 8.3 Append-only

Tidak ada endpoint untuk mengubah/menghapus `book_copy_events` atau `audit_logs`. Bahkan admin tidak bisa. Pembersihan hanya lewat retensi terjadwal (bila diperlukan).

---

## 9. Perlindungan Data Pribadi

| Data | Disimpan di | Akses |
|---|---|---|
| Nama peminjam | `members.name` | staff; ditampilkan di `book_copy_events` hanya untuk staff |
| Riwayat pinjam per eksemplar | `borrowings` | staff |
| Foto kondisi | storage | staff |
| Foto KTP/KTM | `IdentityStorageService` | sudah ada, **tidak berubah** |
| Password | `users.password` (hashed) | tidak pernah diekspos |
| Token | `personal_access_tokens` | tidak pernah diekspos |

### 9.1 Aturan tampilan

| Aturan | Detail |
|---|---|
| DP-1 | Riwayat peminjam **tidak** ditampilkan di endpoint mobile |
| DP-2 | `book_copy_events` mengembalikan `actor_id` (bukan nama) untuk non-admin; nama di-resolve terpisah |
| DP-3 | Ekspor laporan yang memuat nama member harus tercatat di `audit_logs` |
| DP-4 | Foto tidak pernah disajikan tanpa token |

---

## 10. Checklist Keamanan Implementasi

| # | Item | Wajib |
|---|---|---|
| 1 | `admin-only` terdaftar di `bootstrap/app.php` | ya |
| 2 | `BookCopyPolicy` terdaftar di `AppServiceProvider` | ya |
| 3 | Semua operasi destruktif memakai `admin-only` **dan** policy | ya |
| 4 | Semua transisi memakai `DB::transaction` + `lockForUpdate` | ya |
| 5 | `ScanMode.LOGIN` dihapus | ya |
| 6 | Password dihapus dari QR member (web & mobile) | ya |
| 7 | `HttpLoggingInterceptor` hanya di debug | ya |
| 8 | Demo credential dihapus dari `LoginView` | ya |
| 9 | Rate limit pada endpoint scan | ya |
| 10 | `book_copy_events` append-only (tidak ada route mutasi) | ya |
| 11 | `tester` ditolak di produksi | ya |
| 12 | `copy_code` divalidasi regex sebelum query | ya |
| 13 | Semua `FormRequest` (tidak ada `$request->all()`) | ya |
| 14 | Foto divalidasi mime & ukuran | ya |
| 15 | `whereRaw` dengan interpolasi dihapus | ya |

---

## 11. Risiko Residual

| # | Risiko | Tingkat | Catatan |
|---|---|---|---|
| RR-01 | Petugas memakai akun admin bersama | tinggi | Kebijakan organisasi, bukan teknis |
| RR-02 | QR difotokopi & ditempel di buku lain | sedang | Mitigasi: `label_mismatch` event + verifikasi fisik |
| RR-03 | `copy_code` ditebak berurutan | rendah | Tidak memberi akses; hanya informasi |
| RR-04 | Inspeksi massal menyembunyikan kehilangan | sedang | Deteksi 2 sesi berturut + audit |
| RR-05 | Backup database tidak teruji | sedang | Di luar cakupan dokumen ini |
| RR-06 | Timezone `UTC` menggeser batas hari | sedang | Lihat `20-OPERATIONAL-CONCERNS.md` |

---

## 12. Di Luar Cakupan

| Item | Alasan |
|---|---|
| 2FA untuk staff | Tidak diminta; catat sebagai rekomendasi |
| Enkripsi kolom DB | Tidak diminta |
| Rotasi token otomatis | Mengubah auth yang sudah ada |
| SSO | Tidak diminta |
| WAF / DDoS | Infrastruktur, bukan aplikasi |
