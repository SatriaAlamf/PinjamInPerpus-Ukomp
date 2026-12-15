# 08 — Staff Web Integration (Vue 3 + Vite)

> **Status: RANCANGAN KODE.** Belum ada file diubah.

---

## 1. Fakta yang mengikat implementasi

| Fakta | Nilai | Bukti |
|---|---|---|
| Framework | Vue 3.5, `<script setup>`, TypeScript | `package.json`, `LoginView.vue` |
| Build | Vite (`rolldown-vite@7.2.5`) | `package.json` |
| HTTP | axios, instance tunggal | `src/services/api.ts` |
| State | Pinia (`useAuthStore`) | `src/stores/auth.ts` |
| Form login | `<form @submit.prevent="handleLogin">` | `LoginView.vue:60` |
| Komponen dasar | `BaseButton`, `BaseInput` | `src/components/common/` |
| CSP | **Tidak ada** | `grep -rn "Content-Security-Policy"` → kosong |
| Env | `VITE_API_URL` | `.env` |
| Timeout axios | 30 000 ms | `api.ts:9` |
| Submit ganda | dicegah `:disabled="authStore.loading"` | `LoginView.vue:107-108` |

**Konsekuensi:** tidak ada CSP yang perlu disesuaikan (tetapi sebaiknya ditambahkan),
dan semua `VITE_*` ter-bundle ke browser (secret key **tidak boleh** di sana).

---

## 2. Mengapa web staff jauh lebih sederhana dari Android

| Aspek | Android | Web staff |
|---|---|---|
| Wadah widget | WebView yang harus dibuat dari nol | Browser asli |
| Jembatan token | `JavascriptInterface` | Callback JavaScript biasa |
| Lifecycle | Activity, rotasi, proses mati | Komponen Vue mount/unmount |
| Halaman host | **Perlu** (HTTPS terpisah) | **Tidak perlu** — widget di origin sendiri |
| Dependency baru | Tidak ada (android.webkit bawaan) | Tidak ada (script Cloudflare via CDN) |

**Perkiraan usaha: ± 15% dari usaha Android.**

---

## 3. Arsitektur komponen

```
LoginView.vue
├── BaseInput email
├── BaseInput password
├── TurnstileWidget.vue           ← BARU
│     ├── memuat api.js (sekali, lazy)
│     ├── turnstile.render()
│     └── emit: verified(token) | error(code) | expired()
└── BaseButton "Masuk"            ← disabled sampai verified

authService.login({ email, password, turnstileToken })   ← diubah
```

**Composable atau komponen?** Rekomendasi: **keduanya**.
`useTurnstile.ts` menangani pemuatan script (logika), `TurnstileWidget.vue` menangani
DOM + gaya (tampilan). Alasan: pemuatan script perlu bisa dipakai ulang bila nanti
ada form lain (mis. lupa password staff), sementara tampilan mengikuti design system.

---

## 4. `useTurnstile.ts` — pemuatan script

**Lokasi:** `src/composables/useTurnstile.ts`

```ts
import { ref, onUnmounted } from 'vue'

declare global {
  interface Window {
    turnstile?: {
      render: (el: string | HTMLElement, opts: Record<string, unknown>) => string
      reset: (id?: string) => void
      remove: (id: string) => void
    }
  }
}

const SCRIPT_SRC = 'https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit'
let scriptPromise: Promise<void> | null = null

/** Muat api.js sekali saja untuk seluruh aplikasi. */
function loadScript(): Promise<void> {
  if (window.turnstile) return Promise.resolve()
  if (scriptPromise) return scriptPromise

  scriptPromise = new Promise<void>((resolve, reject) => {
    const el = document.createElement('script')
    el.src = SCRIPT_SRC
    el.async = true
    el.defer = true
    el.onload = () => resolve()
    el.onerror = () => {
      scriptPromise = null   // izinkan percobaan ulang
      reject(new Error('turnstile_script_failed'))
    }
    document.head.appendChild(el)
  })

  return scriptPromise
}

export function useTurnstile() {
  const ready = ref(false)
  const error = ref<string | null>(null)
  let widgetId: string | null = null

  async function mount(container: HTMLElement, sitekey: string, action: string, cb: {
    onToken: (t: string) => void
    onError: (c: string) => void
    onExpired: () => void
  }): Promise<void> {
    error.value = null
    try {
      await loadScript()
      if (!window.turnstile) throw new Error('turnstile_unavailable')

      widgetId = window.turnstile.render(container, {
        sitekey,
        action,
        theme: 'auto',
        language: 'id',
        callback: cb.onToken,
        'error-callback': (c: string) => cb.onError(c || 'widget_error'),
        'expired-callback': cb.onExpired,
        'timeout-callback': () => cb.onError('timeout'),
      })
      ready.value = true
    } catch (e) {
      error.value = (e as Error).message
      cb.onError((e as Error).message)
    }
  }

  function reset(): void {
    if (widgetId && window.turnstile) window.turnstile.reset(widgetId)
  }

  function unmount(): void {
    if (widgetId && window.turnstile) {
      try { window.turnstile.remove(widgetId) } catch { /* sudah hilang */ }
    }
    widgetId = null
  }

  onUnmounted(unmount)

  return { ready, error, mount, reset, unmount }
}
```

### Mengapa `render=explicit`

Sama seperti Android: agar `action` dapat dikirim, dan agar widget dapat di-`reset()`
tanpa me-render ulang DOM.

### Mengapa script dimuat *lazy* (saat halaman login dibuka)

`api.js` ± 100 KB. Memuatnya di setiap halaman dashboard hanya untuk form login adalah
pemborosan. Dimuat sekali, di-cache browser, dan `scriptPromise` mencegah duplikasi.

---

## 5. `TurnstileWidget.vue`

**Lokasi:** `src/components/common/TurnstileWidget.vue`

```vue
<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import { useTurnstile } from '@/composables/useTurnstile'

const props = defineProps<{
  sitekey: string
  action: string
  /** Memaksa reset widget (mis. setelah server menolak token). */
  resetSignal?: number
}>()

const emit = defineEmits<{
  (e: 'verified', token: string): void
  (e: 'error', code: string): void
  (e: 'expired'): void
}>()

const container = ref<HTMLElement | null>(null)
const state = ref<'loading' | 'ready' | 'error'>('loading')
const message = ref<string | null>(null)

const { mount, reset } = useTurnstile()

onMounted(async () => {
  if (!container.value) return
  await mount(container.value, props.sitekey, props.action, {
    onToken: (t) => { state.value = 'ready'; emit('verified', t) },
    onError: (c) => {
      state.value = 'error'
      message.value = c === 'network_error' || c === 'turnstile_script_failed'
        ? 'Verifikasi keamanan tidak dapat dimuat. Periksa koneksi internet Anda.'
        : 'Verifikasi keamanan gagal. Silakan coba lagi.'
      emit('error', c)
    },
    onExpired: () => {
      state.value = 'loading'
      message.value = 'Verifikasi kedaluwarsa, memuat ulang…'
      emit('expired')
    },
  })
})

watch(() => props.resetSignal, () => {
  reset()
  state.value = 'loading'
  message.value = null
})

defineExpose({ reset })
</script>

<template>
  <div class="w-full">
    <div ref="container" class="cf-turnstile-host min-h-[65px] flex items-center justify-center" />

    <p v-if="message" class="mt-2 text-xs text-amber-600 text-center">
      {{ message }}
    </p>

    <!-- Jangan menampilkan spinner di atas widget: Cloudflare sudah punya sendiri. -->
    <p v-if="state === 'loading' && !message" class="mt-2 text-xs text-gray-500 text-center">
      Menyiapkan verifikasi keamanan…
    </p>
  </div>
</template>
```

### Catatan desain visual

| Keputusan | Alasan |
|---|---|
| Tidak ada border/kartu pembungkus | Widget Turnstile sudah bergaya sendiri; menambah kartu membuatnya terlihat seperti elemen asing |
| `min-h-[65px]` | Mencegah layout *shift* saat widget muncul (CLS) |
| Pesan error `text-xs` abu/amber | Konsisten dengan pesan kecil lain di `LoginView.vue:55` |
| Tidak menampilkan spinner sendiri | Widget Cloudflare punya indikator sendiri |

---

## 6. Integrasi ke `LoginView.vue`

**Perubahan minimal** — semua tetap di dalam `<form>` yang sudah ada.

```vue
<script setup lang="ts">
// ...import yang sudah ada...
import TurnstileWidget from '@/components/common/TurnstileWidget.vue'

const turnstileSitekey = import.meta.env.VITE_TURNSTILE_SITEKEY as string
const turnstileToken = ref<string | null>(null)
const captchaReset = ref(0)
const captchaFailed = ref(false)

const canSubmit = computed(() =>
  !!turnstileToken.value && !captchaFailed.value
)

async function handleLogin() {
  if (!canSubmit.value) return
  const ok = await authStore.login(email.value, password.value, turnstileToken.value!)
  if (!ok && authStore.error) {
    // Server menolak token → minta token baru.
    turnstileToken.value = null
    captchaReset.value++
  }
}
</script>

<template>
  <form @submit.prevent="handleLogin" class="space-y-5">
    <!-- BaseInput email + password yang sudah ada -->

    <!-- BARU: verifikasi keamanan, tepat sebelum tombol submit -->
    <TurnstileWidget
      :sitekey="turnstileSitekey"
      action="login"
      :reset-signal="captchaReset"
      @verified="turnstileToken = $event; captchaFailed = false"
      @error="captchaFailed = true"
      @expired="turnstileToken = null"
    />

    <BaseButton
      type="submit"
      :loading="authStore.loading"
      :disabled="authStore.loading || !canSubmit"
    >
      {{ authStore.loading ? 'Memproses...' : 'Masuk' }}
    </BaseButton>
  </form>
</template>
```

### `authService.login` — tambah parameter

```ts
export interface LoginCredentials {
  email: string
  password: string
  turnstileToken?: string | null     // BARU
}

async login(credentials: LoginCredentials): Promise<ApiResponse<LoginResponse>> {
  const response = await api.post<ApiResponse<LoginResponse>>('/staff/login', {
    email: credentials.email,
    password: credentials.password,
    'cf-turnstile-response': credentials.turnstileToken ?? undefined,
  })
  // ...sisanya tidak berubah
}
```

**Kompatibilitas:** `turnstileToken` opsional → pemanggil lama tetap kompilasi
(`vue-tsc` akan lolos).

---

## 7. Kondisi nyata yang harus ditangani

Ini daftar dari brief Anda, dengan solusi konkret.

### 7.1 Widget belum selesai dimuat saat staff menekan login

**Solusi:** tombol `Masuk` **nonaktif** sampai `turnstileToken` terisi
(`!canSubmit`). Ini lebih baik daripada mengizinkan klik lalu menampilkan error.

**Alternatif yang ditolak:** mengizinkan submit lalu `await` token — akan terasa
seperti aplikasi hang.

### 7.2 Token kedaluwarsa sebelum form dikirim

Token berlaku **300 detik**. Kasus nyata: staff membuka halaman login, lalu pergi
mengambil kopi, lalu kembali dan mengetik kredensial.

**Solusi:** `expired-callback` → `turnstileToken = null` dan widget me-reset diri
(`onExpired` di komponen). Tombol kembali nonaktif sampai token baru diperoleh.

**Tanpa penanganan ini:** staff mengirim token mati, mendapat `422`, bingung.

### 7.3 Staff melakukan submit berkali-kali

**Sudah ditangani:** `:disabled="authStore.loading"` (`LoginView.vue:107-108`).

**Tambahan yang dibutuhkan:** token **sekali pakai**. Setelah submit, token harus
di-null-kan meskipun permintaan gagal, agar percobaan berikutnya tidak mengirim
token yang sudah terpakai:

```ts
const ok = await authStore.login(...)
turnstileToken.value = null
if (!ok) captchaReset.value++      // paksa widget memberi token baru
```

### 7.4 Internet terputus

**Terjadi di dua tempat berbeda:**

| Lokasi | Gejala | Penanganan |
|---|---|---|
| `api.js` gagal dimuat | `script.onerror` → `turnstile_script_failed` | Pesan "Periksa koneksi", tombol tetap nonaktif, **muat ulang halaman** untuk mencoba lagi |
| Token gagal diperoleh | `error-callback` | idem |

**Catatan penting:** pesan harus jelas bahwa masalahnya **jaringan**, bukan kredensial
staff. Jika tidak, staff akan mengira password-nya salah dan menghubungi admin.

### 7.5 Cloudflare tidak dapat diakses (dari sisi user)

Jika `challenges.cloudflare.com` diblokir di jaringan perpustakaan (proxy/firewall),
**staff tidak bisa login sama sekali**.

**Mitigasi wajib:**
- Pesan error eksplisit: "Verifikasi keamanan tidak dapat dimuat."
- **Prosedur darurat tertulis** untuk admin: matikan `TURNSTILE_ENFORCE` di server.
- Uji dari jaringan perpustakaan **sebelum** mengaktifkan di produksi.

Lihat [10-failure-and-recovery.md](./10-failure-and-recovery.md) §2.

### 7.6 Widget gagal mendapatkan token

Kemungkinan penyebab, dengan gejala pembeda:

| Penyebab | Gejala di DevTools |
|---|---|
| Sitekey salah | Console: `error 110200` / `Invalid sitekey` |
| Hostname tidak terdaftar | Widget menampilkan "Unable to connect" |
| Domain tidak cocok | `error 400020` |
| Script diblokir ekstensi (adblock) | Request `api.js` gagal (net::ERR_BLOCKED_BY_CLIENT) |
| CSP memblokir | Console: `Refused to load the script` |

**Solusi:** log `code` dari `error-callback` ke console saat `import.meta.env.DEV`,
agar diagnosis cepat.

### 7.7 Browser dengan pembatasan

| Browser | Risiko | Status |
|---|---|---|
| Chrome/Edge/Firefox modern | — | ✅ Didukung |
| Safari iOS | Mungkin ada perbedaan rendering | ✅ Didukung Cloudflare |
| **IE11** | Tidak didukung | ❌ Di luar dukungan (Vue 3 juga tidak) |
| Browser dengan JS mati | CAPTCHA tidak bisa dimuat | ❌ Aplikasi Vue juga tidak jalan |

---

## 8. CSP — tambahkan sekarang, bukan nanti

**FAKTA-KODE:** tidak ada CSP sama sekali (`grep -rn "Content-Security-Policy"` → kosong).

Menambahkan CSP **sekaligus** saat integrasi Turnstile adalah momen termurah untuk
melakukannya, karena kita sudah menyentuh `index.html`.

**Lokasi:** `web-staff-vite/index.html` — tambahkan di `<head>`:

```html
<meta http-equiv="Content-Security-Policy" content="
  default-src 'self';
  script-src 'self' https://challenges.cloudflare.com;
  style-src 'self' 'unsafe-inline';
  img-src 'self' data: blob:;
  font-src 'self' data:;
  connect-src 'self' https://challenges.cloudflare.com __API_ORIGIN__;
  frame-src https://challenges.cloudflare.com;
  object-src 'none';
  base-uri 'self';
">
```

> ⚠️ `__API_ORIGIN__` harus diganti dengan origin API Anda (`⟨BUTUH-INFO-1⟩`).
> `style-src 'unsafe-inline'` diperlukan karena Tailwind + Vue menghasilkan style inline.
> **`script-src` TIDAK memakai `'unsafe-inline'`** — ini bagian yang memberi nilai nyata.

**Konsekuensi yang harus diuji:** CSP yang salah dapat mematikan dashboard.
**Rekomendasi:** aktifkan dalam mode `Content-Security-Policy-Report-Only` lebih dulu,
lihat console, lalu ubah ke mode penegakan. Ini pekerjaan opsional Fase 5b.

---

## 9. Layout responsif

Widget Turnstile berukuran ± 300×65 px (managed). Pertimbangan:

| Lebar layar | Perilaku |
|---|---|
| ≥ 480 px | Widget di tengah, ukuran asli |
| 360–480 px | Widget di tengah; tidak overflow (`max-w-full` pada host) |
| < 360 px | Widget Cloudflare menyesuaikan diri; pastikan host `overflow-hidden` |

Kelas `min-h-[65px] flex items-center justify-center` pada host sudah menangani ini.
**Jangan** menetapkan lebar tetap pada host — biarkan widget menentukan.

---

## 10. Yang **tidak** boleh dilakukan di web staff

| ❌ | Alasan |
|---|---|
| Menampilkan CAPTCHA di seluruh halaman dashboard | Hanya titik masuk yang perlu |
| Menampilkan CAPTCHA saat refresh token / panggilan API biasa | Setelah login, sesi dijaga Bearer token |
| Menyimpan token Turnstile di `localStorage` | Token harus berumur sangat pendek; simpan di memori komponen saja |
| Me-render ulang widget di setiap perubahan input | Akan memaksa challenge berulang — pengalaman buruk |
| Menaruh secret key di `VITE_*` | Ter-bundle ke browser publik |
| Memblokir login sepenuhnya saat widget gagal tanpa jalur darurat | Harus ada prosedur operator |

---

## 11. Ringkasan file

| File | Aksi |
|---|---|
| `src/composables/useTurnstile.ts` | **Baru** |
| `src/components/common/TurnstileWidget.vue` | **Baru** |
| `src/components/common/index.ts` | Ubah — ekspor komponen |
| `src/views/LoginView.vue` | Ubah — sisipkan widget + `canSubmit` |
| `src/services/authService.ts` | Ubah — parameter token |
| `src/stores/auth.ts` | Ubah — teruskan token |
| `index.html` | Ubah (opsional) — CSP |
| `.env` / `.env.example` | Ubah — `VITE_TURNSTILE_SITEKEY` |

**Tidak ada dependency npm baru.** Script dimuat dari CDN Cloudflare.

---

## 12. Uji sebelum dianggap selesai

| Uji | Harapan |
|---|---|
| Buka `/login` dengan test keys | Widget muncul dalam < 2 s |
| Klik Masuk sebelum widget siap | Tombol nonaktif |
| Tunggu 5+ menit lalu submit | Widget sudah reset, tombol nonaktif sampai token baru |
| Matikan Wi-Fi, buka `/login` | Pesan "Periksa koneksi", tidak crash |
| Blokir `challenges.cloudflare.com` di DevTools | Pesan error, tidak hang |
| Sitekey salah (`abc`) | Pesan error, tidak crash |
| Login benar | Masuk dashboard, token Turnstile tidak tersimpan di `localStorage` |
| Lebar 360 px | Widget tidak overflow |
| `npm run typecheck` | Lolos |
| `npm run build` | Lolos |
