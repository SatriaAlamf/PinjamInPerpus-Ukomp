# 12 — Testing & QA

> **Status: RENCANA UJI.** Tidak ada tes yang dijalankan. Rencana ini ditulis agar
> dapat dieksekusi pada setiap fase roadmap.

---

## 1. Prinsip pengujian

| # | Prinsip | Konsekuensi |
|---|---|---|
| T1 | **Test keys resmi untuk otomatisasi** | CI tidak boleh bergantung pada challenge nyata |
| T2 | **Test keys TIDAK PERNAH di produksi** | Ada pemeriksaan eksplisit di CI |
| T3 | **Uji kegagalan, bukan hanya kesuksesan** | Jalur 503/422 lebih penting |
| T4 | **Isolasi jaringan** | Uji outage dengan memblokir, bukan menebak |
| T5 | **Bukan hanya unit test** | Integrasi lintas platform wajib |

---

## 2. Test keys resmi Cloudflare

Rujukan: <https://developers.cloudflare.com/turnstile/troubleshooting/testing/>

### 2.1 Sitekeys

| Sitekey | Perilaku | Kegunaan |
|---|---|---|
| `1x00000000000000000000AA` | Selalu lolos | Jalur sukses |
| `2x00000000000000000000AB` | Selalu gagal | Error widget & retry |
| `1x00000000000000000000BB` | Selalu lolos, **invisible** | Alur invisible |
| `2x00000000000000000000BB` | Selalu gagal, **invisible** | Error invisible |
| `3x00000000000000000000FF` | Memaksa challenge interaktif | Uji interaksi pengguna |

### 2.2 Secret keys

| Secret key | Respons siteverify | Kegunaan |
|---|---|---|
| `1x0000000000000000000000000000000AA` | `success: true` | Jalur sukses backend |
| `2x0000000000000000000000000000000AA` | `success: false` | Penanganan penolakan |
| `3x0000000000000000000000000000000AA` | `timeout-or-duplicate` | Uji token sudah terpakai |

### 2.3 Konfigurasi uji

```dotenv
# backend-laravel/.env.testing  (atau .env di dev)
TURNSTILE_ENFORCE=true
TURNSTILE_SITEKEY=1x00000000000000000000AA
TURNSTILE_SECRET_KEY=1x0000000000000000000000000000000AA
TURNSTILE_EXPECTED_HOSTNAMES=      # kosong: test keys tidak mengembalikan hostname bermakna
TURNSTILE_TIMEOUT=5
```

> **Kenapa `TURNSTILE_EXPECTED_HOSTNAMES` kosong saat uji:** respons siteverify dengan
> test secret tidak selalu memuat `hostname` yang bermakna. Bila diisi, semua tes akan
> gagal pada pemeriksaan hostname.

### 2.4 🔴 Pengaman: cegah test keys masuk produksi

Tambahkan pemeriksaan di pipeline CI / skrip deploy:

```bash
# scripts/check-turnstile-keys.sh
set -euo pipefail
if [ "${APP_ENV:-production}" = "production" ]; then
  case "${TURNSTILE_SECRET_KEY:-}" in
    1x0000*|2x0000*|3x0000*) echo "FATAL: test secret key di produksi"; exit 1 ;;
  esac
  case "${TURNSTILE_SITEKEY:-}" in
    1x0000*|2x0000*|3x0000*) echo "FATAL: test sitekey di produksi"; exit 1 ;;
  esac
  [ -n "${TURNSTILE_SECRET_KEY:-}" ] || { echo "FATAL: secret kosong"; exit 1; }
fi
echo "OK turnstile keys"
```

Jalankan sebagai bagian dari deploy. **Tanpa ini**, satu salah konfigurasi = CAPTCHA
yang dapat dilewati siapa pun (kuncinya publik di dokumentasi Cloudflare).

---

## 3. Tes backend

**Lokasi:** `backend-laravel/tests/Feature/TurnstileTest.php`

**Konvensi yang sudah ada:** `tests/Feature/AuthTest.php` memakai `RefreshDatabase` dan
`Mail::fake()`. Ikuti pola itu.

| ID | Skenario | Setup | Harapan |
|---|---|---|---|
| B-01 | Token valid | secret "always pass" | `201`/`200`, user dibuat |
| B-02 | Token kosong | tanpa field | `422 code=captcha_required` |
| B-03 | Token null | `cf-turnstile-response: null` | `422 captcha_required` |
| B-04 | Token bukan string | array | `422 captcha_required` |
| B-05 | Token terlalu panjang | 5000 char | `422 captcha_invalid` |
| B-06 | Token invalid | secret "always fail" | `422 captcha_invalid` |
| B-07 | Token expired | secret `3x...` (`timeout-or-duplicate`) | `422 captcha_invalid` |
| B-08 | Token duplikat (dipakai 2×) | token sama, dua request | Request ke-2 `422` |
| B-09 | Hostname tidak sesuai | `EXPECTED_HOSTNAMES=lain.com` + respons berisi `hostname` | `422 captcha_hostname_mismatch` |
| B-10 | Action tidak sesuai | route `register`, token action `login` | `422 captcha_action_mismatch` |
| B-11 | Secret key salah | `TURNSTILE_SECRET_KEY=invalid` | `503 captcha_unavailable`, `Log::error` |
| B-12 | Siteverify timeout | `Http::fake` → delay/exception | `503 captcha_unavailable` |
| B-13 | Siteverify 5xx | `Http::fake` → 500 | `503 captcha_unavailable` |
| B-14 | Enforcement mati | `TURNSTILE_ENFORCE=false` | Request lolos tanpa token |
| B-15 | Rate limit tercapai | 6× registrasi | Request ke-4 (3/mnt) → `429` |
| B-16 | Submit berulang | 2× registrasi email sama | Request ke-2 → `422 email terdaftar` / perilaku aktual |
| B-17 | Token tidak diteruskan ke controller | — | `$request->input('cf-turnstile-response')` = null di controller |
| B-18 | Token tidak di-log | `Log::spy()` | Tidak ada panggilan log berisi token |
| B-19 | Mode conditional: di bawah ambang | 2 login gagal, lalu register | Tidak ada CAPTCHA diminta |
| B-20 | Mode conditional: di atas ambang | 3 login gagal ke akun sama | CAPTCHA diminta |
| B-21 | Counter reset setelah sukses | 3 gagal → 1 sukses → login lagi | CAPTCHA tidak diminta |
| B-22 | Midtrans webhook tidak terpengaruh | POST webhook dengan signature valid | Tetap berhasil (tidak ada `turnstile`) |
| B-23 | Alias `/member/*` juga terlindungi | POST `/api/member/register` tanpa token | `422 captcha_required` |
| B-24 | `GET /api/config/public` | — | Mengembalikan sitekey; **tidak** mengembalikan secret |
| B-25 | Kuota email harian (K-03) | 6× forgot-password di hari sama | Email ke-6 tidak dikirim |

### Contoh kerangka (B-01, B-02, B-14)

```php
public function test_register_requires_captcha_when_enforced(): void
{
    config(['services.turnstile.enabled' => true]);

    $this->postJson('/api/auth/register', [
        'name' => 'Budi', 'email' => 'budi@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertStatus(422)->assertJson(['code' => 'captcha_required']);
}

public function test_register_passes_with_valid_captcha(): void
{
    config([
        'services.turnstile.enabled' => true,
        'services.turnstile.secret'  => '1x0000000000000000000000000000000AA',
    ]);
    Mail::fake();

    $this->postJson('/api/auth/register', [
        'name' => 'Budi', 'email' => 'budi@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
        'cf-turnstile-response' => 'dummy-token',
    ])->assertStatus(201);

    Mail::assertSent(EmailVerificationOtpMail::class);
}

public function test_enforcement_off_allows_register_without_captcha(): void
{
    config(['services.turnstile.enabled' => false]);
    Mail::fake();

    $this->postJson('/api/auth/register', [
        'name' => 'Budi', 'email' => 'budi@example.com',
        'password' => 'password123', 'password_confirmation' => 'password123',
    ])->assertStatus(201);
}
```

> **Catatan:** tes dengan secret test `1x...` **benar-benar memanggil Cloudflare**.
> Untuk CI, gunakan `Http::fake()` dengan respons tiruan agar tidak bergantung jaringan.
> Uji dengan kunci asli dijalankan manual sekali (lihat §7).

---

## 4. Tes Android

| ID | Skenario | Cara | Harapan |
|---|---|---|---|
| A-01 | WebView berhasil dimuat | Emulator + `adb reverse` | Widget muncul < 3 s |
| A-02 | Widget memberi token | Test sitekey `1x...` | Callback `onSuccess` terpanggil |
| A-03 | Challenge gagal | Test sitekey `2x...` | `onError` → pesan, tombol retry |
| A-04 | Internet mati | Matikan data/Wi-Fi | `network_error`, tidak crash |
| A-05 | WebView ditutup sebelum callback | Tekan back saat memuat | Tidak crash; `destroy()` terpanggil |
| A-06 | Token expired | Tunggu > 300 s, lalu submit | Widget reset, minta token baru |
| A-07 | **Rotasi layar** | Putar layar setelah token diperoleh | Token **tidak** hilang; form **tidak** kosong |
| A-08 | Pengguna kembali ke layar sebelumnya | Back dari form | Tidak ada request terkirim |
| A-09 | Submit berulang | Tekan tombol cepat 5× | Hanya 1 request (`enabled = !loading`) |
| A-10 | WebView tidak tersedia | Disable WebView di perangkat | Pesan jelas, tidak crash |
| A-11 | Logging disaring | Periksa logcat | Token Turnstile & auth **tidak** tercetak |
| A-12 | Build rilis tanpa logging | `assembleRelease` | `Level.NONE` |
| A-13 | HTTPS wajib | Arahkan ke `http://` | Ditolak oleh validasi |
| A-14 | Navigasi dibatasi | Coba navigasi ke domain lain dari halaman | Diblokir |
| A-15 | Layar kecil (5", 360 dp) | Emulator 360×640 | Widget tidak overflow |
| A-16 | Aplikasi ke background > 5 menit | Home, tunggu, kembali | Widget reset dengan pesan |

### Uji A-07 (rotasi) — paling sering gagal

```
1. Buka RegisterScreen, isi semua field
2. Tunggu sampai token diperoleh (widget memberi token)
3. Putar layar
4. HARAPAN: form masih terisi; token masih ada ATAU widget memperoleh token baru
5. BUKAN: form kosong, atau crash
```

Catatan: apakah form bertahan rotasi bergantung pada **apakah state form ada di
ViewModel** — lihat [10](./10-failure-and-recovery.md) §4.

### Perintah uji

```bash
cd mobileandroid
./gradlew :app:assembleDebug
adb reverse tcp:8000 tcp:8000      # agar http://10.0.2.2:8000 / 127.0.0.1:8000 berfungsi
adb install -r app/build/outputs/apk/debug/app-debug.apk
adb logcat -s PinjamInHTTP        # untuk A-11
```

---

## 5. Tes web staff

| ID | Skenario | Cara | Harapan |
|---|---|---|---|
| W-01 | Widget berhasil dimuat | Buka `/login` | Widget < 2 s |
| W-02 | Token diperoleh | Test sitekey | Tombol aktif |
| W-03 | Klik Masuk sebelum widget siap | Klik cepat | Tombol nonaktif |
| W-04 | Token expired | Tunggu > 300 s | Widget reset, tombol nonaktif |
| W-05 | Internet terputus | DevTools → Offline | Pesan "Periksa koneksi", tidak hang |
| W-06 | Submit berulang | Klik 5× | Hanya 1 request |
| W-07 | Sitekey salah | `VITE_TURNSTILE_SITEKEY=abc` | Pesan error, tidak crash |
| W-08 | Cloudflare diblokir | DevTools → Block `challenges.cloudflare.com` | Pesan error, tidak hang |
| W-09 | Server menolak token | secret "always fail" | Widget reset, minta token baru |
| W-10 | Form tidak kosong saat error | Isi email+password, picu error | Field tetap terisi |
| W-11 | Token tidak di `localStorage` | DevTools → Application | Tidak ada entri token Turnstile |
| W-12 | Chrome / Edge / Firefox | Manual | Sama |
| W-13 | Layar 360 px | DevTools responsive | Tidak overflow |
| W-14 | `npm run typecheck` | CLI | Lolos |
| W-15 | `npm run build` | CLI | Lolos |
| W-16 | CSP (jika diaktifkan) | Console | Tidak ada pelanggaran |

### Perintah

```bash
cd web-staff-vite
npm run typecheck
npm run build
npm run dev
```

---

## 6. Tes integrasi lintas platform

| ID | Skenario | Harapan |
|---|---|---|
| I-01 | Registrasi Android → verifikasi OTP → login | Alur penuh berhasil dengan CAPTCHA |
| I-02 | Registrasi web staff tidak ada (hanya login) | — |
| I-03 | Login staff web → dashboard → panggilan API | Tidak ada CAPTCHA setelah login |
| I-04 | Enforcement dimatikan → Android lama tetap login | Berhasil (rollback bekerja) |
| I-05 | Enforcement dimatikan → widget Android tersembunyi | Karena membaca `config/public` |
| I-06 | Cloudflare down → Android & web menampilkan pesan serupa | Konsisten |
| I-07 | Rotasi secret key → kedua platform pulih tanpa rilis klien | Berhasil |
| I-08 | Token dari web staff dipakai di endpoint Android | Ditolak (`action`/`hostname`) |

### I-04 dan I-05 adalah uji rollback

Keduanya membuktikan bahwa kill switch bekerja untuk **klien lama yang belum
diperbarui**. Ini yang membuat peluncuran bertahap mungkin.

---

## 7. Uji dengan kunci produksi (manual, sekali)

Dilakukan **sekali** sebelum peluncuran, oleh Anda, di lingkungan staging
(`⟨BUTUH-INFO-5⟩`) atau di produksi pada jam sepi.

| # | Langkah | Harapan |
|---|---|---|
| P-01 | Set secret produksi + `EXPECTED_HOSTNAMES` | `config:clear` |
| P-02 | Buka halaman `/captcha` di browser | Widget asli muncul |
| P-03 | Selesaikan challenge | Token diperoleh |
| P-04 | Submit registrasi nyata | `201` |
| P-05 | Ulangi token yang sama | `422` |
| P-06 | Periksa Dashboard Cloudflare | Ada metrik kunjungan |
| P-07 | Uji dari jaringan perpustakaan | Widget dimuat |
| P-08 | Uji dari ponsel (data seluler) | Widget dimuat |
| P-09 | Login staf web | Berhasil |
| P-10 | Periksa log | Tidak ada token tercetak |

---

## 8. Matriks cakupan

| Area | Unit | Feature | Manual | Prioritas |
|---|---|---|---|---|
| `TurnstileVerifier` | ✅ | ✅ | — | **Tinggi** |
| `EnsureTurnstile` | — | ✅ | — | **Tinggi** |
| Route + alias | — | ✅ | — | **Tinggi** |
| Penanganan kegagalan | — | ✅ (fake) | ✅ (blokir) | **Tinggi** |
| Mode conditional | — | ✅ | — | Sedang |
| Android WebView | — | — | ✅ | **Tinggi** |
| Web staff widget | — | — | ✅ | Sedang |
| Rollback | — | ✅ | ✅ | **Tinggi** |
| Privasi (token tidak di-log) | — | ✅ | ✅ | **Tinggi** |

---

## 9. Definisi "lulus uji" per fase

| Fase | Lulus bila |
|---|---|
| F1 (konfig) | `config('services.turnstile.enabled')` benar; checker CI menolak test key di produksi |
| F2 (verifier+middleware) | B-01…B-18 lulus |
| F3 (halaman host) | `curl /captcha` menampilkan sitekey; widget tampil di browser |
| F4 (route) | B-23 lulus (**alias `/member/*` terlindungi**) |
| F5 (web staff) | W-01…W-16 lulus |
| F6 (Android) | A-01…A-16 lulus |
| F7 (kondisional) | B-19…B-21 lulus |
| F8 (kuota email) | B-25 lulus |
| Rilis | Semua §6 (integrasi) + §7 (produksi) lulus |

---

## 10. Yang **tidak** diuji oleh rencana ini

Jujur tentang batasnya:

| Tidak diuji | Alasan | Risiko |
|---|---|---|
| Efektivitas Turnstile terhadap serangan nyata | Tidak dapat disimulasikan | Tidak diketahui sampai produksi |
| Perilaku pada semua perangkat Android | Tidak ada perangkat fisik | WebView crash pada model tertentu |
| Cloudflare outage nyata | Tidak dapat direkayasa | Diuji dengan memblokir jaringan |
| Penyalahgunaan oleh manusia cerdas | Di luar cakupan otomatis | Risiko sisa R1 |
| Aksesibilitas (screen reader) pada WebView | Tidak diuji | Pengguna dengan pembaca layar mungkin kesulitan |

### Rekomendasi untuk baris terakhir

WebView dengan JavaScript **umumnya buruk** untuk pembaca layar. Pertimbangkan:

- Pastikan halaman `/captcha` punya `<html lang="id">` (sudah ada di rancangan).
- Sediakan jalur alternatif: pengguna yang tidak dapat menyelesaikan CAPTCHA dapat
  mendaftar di meja perpustakaan (petugas membuat akun). **Ini perlu diputuskan** —
  lihat [14-decision-checklist.md](./14-decision-checklist.md) §D-7.
