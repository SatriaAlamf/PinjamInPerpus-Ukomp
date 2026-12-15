# 13 — UI COMPONENT SPECIFICATION

Status: **DESIGN ONLY.**
Semua komponen baru memakai primitif yang **sudah ada** di `web-staff-vite/src/components/common/`:
`BaseButton`, `BaseCard`, `BaseInput`, `BaseSelect`, `BaseBadge`, `BaseModal`, `ConfirmDialog`, `DataTable`, `SearchInput`, `StatsCard`, `WebcamCapture`.

Tidak ada design system baru. Tidak ada dependency baru.

---

## 1. Token Desain (aktual, jangan diubah)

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

---

## 2. `CopyStatusBadge.vue`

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

---

## 3. `CopyConditionBadge.vue`

| `condition` | Label | variant |
|---|---|---|
| `excellent` | Sangat Baik | `success` |
| `good` | Baik | `success` |
| `fair` | Cukup | `info` |
| `poor` | Buruk | `warning` |
| `damaged` | Rusak | `danger` |

Prop sama dengan §2 (`condition` menggantikan `status`).

> **Konsistensi:** nilai ini **wajib** sama dengan `CopyCondition` enum di `09-BACKEND-ARCHITECTURE.md` §2.3 dan `06-DATABASE-ARCHITECTURE.md` §3.2.

---

## 4. `CopySearchSelect.vue`

Combobox untuk memilih eksemplar.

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

---

## 5. `QrScannerPanel.vue`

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

### 5.1 Tiga sumber input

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

### 5.2 State

| State | Tampilan |
|---|---|
| `idle` | Kamera aktif, hint |
| `scanning` | Kamera aktif, spinner kecil |
| `denied` | Panel abu: "Akses kamera ditolak. Gunakan input manual." |
| `unsupported` | Panel abu: "Browser tidak mendukung pemindaian kamera. Gunakan scanner USB atau input manual." |
| `paused` | Kamera mati, hint |

### 5.3 Anti-duplikat

```ts
let last = { value: '', at: 0 }

function onDetected(value: string) {
  const now = Date.now()
  if (value === last.value && now - last.at < props.debounceMs) return
  last = { value, at: now }
  emit('scanned', value)
}
```

---

## 6. `ConditionForm.vue` — Form Pemeriksaan Pengembalian

Komponen paling penting untuk integritas data kondisi.

### 6.1 Tata letak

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

### 6.2 Matriks penilaian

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

### 6.3 Prop & emit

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

### 6.4 Eskalasi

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

### 6.5 Kasus `condition_out` NULL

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

---

## 7. `MemberLookup.vue`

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

Menampilkan peringatan bila:
- `status !== 'active'` → banner merah "Anggota tidak aktif"
- `fines > 0` → banner merah "Tunggakan Rp X"
- `active_borrowings_count >= max_books` → banner oranye "Kuota penuh"

Ketiga kondisi membuat tombol "Proses" disabled di parent.

---

## 8. `CopyPickerList.vue` (keranjang scan)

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

---

## 9. `LabelGrid.vue`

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

Detail ukuran, margin, dan tipografi: `14-QR-AND-STICKER-SPECIFICATION.md`.

---

## 10. Pola State Standar (wajib konsisten)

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

---

## 11. Notifikasi & Konfirmasi

| Kejadian | Komponen | Teks |
|---|---|---|
| Retire eksemplar | `ConfirmDialog` type `danger` | "Eksemplar akan dikeluarkan dari koleksi secara permanen. Kode tidak dapat dipakai ulang." |
| Tandai hilang | `ConfirmDialog` type `danger` | "Eksemplar akan ditandai hilang. Tindakan ini tercatat di audit." |
| Hapus eksemplar | `ConfirmDialog` type `danger` | Hanya muncul bila eksemplar tanpa histori |
| Pindah rak | `BaseModal` | Form + alasan wajib |
| Selesaikan inspeksi dengan celah | `BaseModal` | Ringkasan + peringatan |
| Cetak ulang label | `ConfirmDialog` type `warning` | "Kode eksemplar tidak berubah. Stiker lama harus dimusnahkan." |

Tidak ada toast library terpasang (`vue-toastification` ada di `package.json` tapi tidak diregistrasi). Gunakan banner inline, konsisten dengan view yang sudah ada.

---

## 12. Aksesibilitas

| # | Aturan |
|---|---|
| A-1 | Semua input punya `<label>` (sudah ditangani `BaseInput`/`BaseSelect`) |
| A-2 | Status **tidak** dibedakan hanya dengan warna — selalu ada teks di badge |
| A-3 | Tombol ikon wajib punya `aria-label` |
| A-4 | Modal menangani Escape & focus trap (`BaseModal` sudah) |
| A-5 | Kontras teks minimal 4.5:1 — emerald 700 di atas putih lolos, emerald 500 tidak |
| A-6 | Form pemeriksaan memakai `<fieldset>` + `<legend>` per kelompok |
| A-7 | Scanner tetap bisa dipakai tanpa kamera (input manual) |

---

## 13. Ringkasan Komponen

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
