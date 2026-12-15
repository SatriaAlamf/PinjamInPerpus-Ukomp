<script setup lang="ts">
/**
 * Scanner eksemplar terpadu — Blueprint v1.0 §12.
 *
 * SATU komponen untuk semua halaman (Manajemen Eksemplar, Sirkulasi, Opname,
 * Pemeliharaan) dengan SATU bentuk hasil: event `scan` berisi kode mentah.
 * Tiga cara input: ketik manual, kamera, perangkat scanner (USB/Bluetooth
 * keyboard-wedge) — pemanggil tidak perlu tahu cara kode diperoleh.
 */
import { nextTick, ref, watch } from 'vue'
import { Camera, CameraOff, Keyboard, Loader2, RefreshCw, ScanLine, Usb, Zap } from 'lucide-vue-next'
import { useQrCamera } from '@/composables/useQrCamera'

const props = withDefaults(
  defineProps<{
    disabled?: boolean
    loading?: boolean
    error?: string | null
    placeholder?: string
    /** Matikan isi tab kamera (perangkat tanpa kamera) tanpa menyembunyikan tab. */
    enableCamera?: boolean
    /** Fokus otomatis ke kolom aktif saat mount. */
    autofocus?: boolean
  }>(),
  { enableCamera: true, autofocus: false }
)

const emit = defineEmits<{ scan: [code: string] }>()

type Mode = 'ketik' | 'kamera' | 'perangkat'

const mode = ref<Mode>('ketik')
const typedValue = ref('')
const typedRef = ref<HTMLInputElement | null>(null)

const deviceValue = ref('')
const deviceRef = ref<HTMLInputElement | null>(null)
const deviceLast = ref<string | null>(null)

// Kamera (dari composable bersama — satu implementasi untuk seluruh aplikasi).
const {
  videoRef,
  active: cameraActive,
  starting: cameraStarting,
  error: cameraError,
  lastCode: cameraLastCode,
  torchOn,
  torchAvailable,
  deviceCount,
  start: startCamera,
  stop: stopCamera,
  toggleTorch,
  switchCamera,
} = useQrCamera({ onDetect: (code) => emitCode(code) })

const tabs = [
  { key: 'ketik' as Mode, label: 'Ketik kode', icon: Keyboard },
  { key: 'kamera' as Mode, label: 'Kamera', icon: Camera },
  { key: 'perangkat' as Mode, label: 'Perangkat scanner', icon: Usb }
]

const emitCode = (code: string) => {
  const value = code.trim()
  if (!value || props.disabled || props.loading) return
  emit('scan', value)
}

const submitTyped = () => {
  emitCode(typedValue.value)
  typedValue.value = ''
  nextTick(() => typedRef.value?.focus())
}

const submitDevice = () => {
  emitCode(deviceValue.value)
  deviceLast.value = deviceValue.value.trim() || deviceLast.value
  deviceValue.value = ''
  nextTick(() => deviceRef.value?.focus())
}

const focusActive = () => {
  nextTick(() => {
    if (mode.value === 'ketik') typedRef.value?.focus()
    if (mode.value === 'perangkat') deviceRef.value?.focus()
  })
}

// Saat berganti cara: kamera hanya menyala di tab kamera.
watch(mode, (next, prev) => {
  if (prev === 'kamera' && next !== 'kamera') stopCamera()
  if (next === 'kamera' && props.enableCamera !== false) void startCamera()
  focusActive()
})

if (props.autofocus) focusActive()

defineExpose({ focus: focusActive })
</script>

<template>
  <div>
    <div class="mb-3 flex flex-wrap gap-1 rounded-xl bg-gray-100 p-1">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        :class="[
          'inline-flex flex-1 items-center justify-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-medium transition-colors',
          mode === tab.key ? 'bg-white text-gray-900 shadow-sm' : 'text-gray-600 hover:text-gray-900'
        ]"
        :disabled="disabled"
        @click="mode = tab.key"
      >
        <component :is="tab.icon" class="h-3.5 w-3.5" />
        {{ tab.label }}
      </button>
    </div>

    <!-- 1. Ketik manual -->
    <div v-if="mode === 'ketik'">
      <label class="mb-1 block text-xs font-medium text-gray-600" for="copy-scanner-typed">
        Kode eksemplar (format PIP-EX-…)
      </label>
      <div class="flex gap-2">
        <div class="relative flex-1">
          <ScanLine class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
          <input
            id="copy-scanner-typed"
            ref="typedRef"
            v-model="typedValue"
            type="text"
            autocomplete="off"
            :disabled="disabled"
            :placeholder="placeholder ?? 'Ketik atau tempel kode eksemplar…'"
            class="w-full rounded-xl border border-gray-200 py-2.5 pl-9 pr-3 text-sm font-mono uppercase tracking-wide focus:border-emerald-400 focus:outline-none focus:ring-2 focus:ring-emerald-100 disabled:bg-gray-50"
            @keydown.enter.prevent="submitTyped"
          />
        </div>
        <button
          type="button"
          class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
          :disabled="disabled || loading || !typedValue.trim()"
          @click="submitTyped"
        >
          {{ loading ? '…' : 'Kirim' }}
        </button>
      </div>
    </div>

    <!-- 2. Kamera -->
    <div v-else-if="mode === 'kamera'">
      <div v-if="enableCamera === false" class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">
        Pemindaian kamera dinonaktifkan pada perangkat ini. Gunakan opsi Ketik atau Perangkat scanner.
      </div>
      <div v-else class="space-y-2">
        <div class="relative overflow-hidden rounded-xl bg-black">
          <video ref="videoRef" class="aspect-[4/3] w-full object-cover" muted playsinline />

          <div v-if="cameraActive" class="pointer-events-none absolute inset-0 flex items-center justify-center">
            <div class="h-40 w-40 rounded-2xl border-2 border-emerald-400/90 shadow-[0_0_0_9999px_rgba(0,0,0,0.28)]" />
          </div>

          <div v-if="cameraStarting" class="absolute inset-0 flex items-center justify-center bg-black/50 text-white">
            <Loader2 class="mr-2 h-4 w-4 animate-spin" />
            <span class="text-sm">Menyiapkan kamera…</span>
          </div>

          <div v-if="cameraError" class="absolute inset-0 flex items-center justify-center bg-black/75 p-4 text-center">
            <div>
              <CameraOff class="mx-auto h-5 w-5 text-white/80" />
              <p class="mt-2 text-xs text-white">{{ cameraError }}</p>
              <button
                type="button"
                class="mt-2 inline-flex items-center gap-1 rounded-lg bg-white px-3 py-1.5 text-xs font-medium text-gray-800"
                @click="startCamera"
              >
                <RefreshCw class="h-3.5 w-3.5" /> Coba lagi
              </button>
            </div>
          </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <button
            v-if="torchAvailable"
            type="button"
            class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50"
            @click="toggleTorch"
          >
            <Zap class="h-3.5 w-3.5" :class="torchOn ? 'text-amber-500' : ''" />
            {{ torchOn ? 'Lampu mati' : 'Lampu' }}
          </button>
          <button
            v-if="deviceCount > 1"
            type="button"
            class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50"
            @click="switchCamera"
          >
            <RefreshCw class="h-3.5 w-3.5" /> Ganti kamera
          </button>
          <p v-if="cameraLastCode" class="text-xs text-emerald-700">
            Terbaca: <span class="font-mono">{{ cameraLastCode }}</span>
          </p>
          <p v-else class="text-xs text-gray-500">Arahkan QR ke bingkai — terbaca otomatis.</p>
        </div>
      </div>
    </div>

    <!-- 3. Perangkat scanner -->
    <div v-else>
      <p class="mb-2 text-xs text-gray-600">
        Sambungkan scanner barcode/QR USB atau Bluetooth (mode <em>keyboard</em>) ke PC/laptop,
        lalu pastikan kursor berada di kotak di bawah. Hasil scan langsung masuk.
      </p>

      <label
        class="flex cursor-text flex-col items-center justify-center gap-1 rounded-xl border-2 border-dashed px-4 py-6 text-center transition-colors"
        :class="disabled ? 'border-gray-200 bg-gray-50' : 'border-emerald-300 bg-emerald-50/40 hover:bg-emerald-50'"
      >
        <ScanLine class="h-5 w-5 text-emerald-600" />
        <span class="text-sm font-medium text-emerald-800">Klik di sini lalu scan</span>
        <span class="text-xs text-gray-500">Berlaku juga untuk scanner yang mengirim Enter di akhir kode</span>
        <input
          ref="deviceRef"
          v-model="deviceValue"
          type="text"
          autocomplete="off"
          :disabled="disabled"
          placeholder="Menunggu hasil scan…"
          class="mt-2 w-full max-w-sm rounded-lg border border-emerald-200 bg-white px-3 py-2 text-center text-sm font-mono uppercase tracking-wide focus:border-emerald-400 focus:outline-none focus:ring-2 focus:ring-emerald-100"
          @keydown.enter.prevent="submitDevice"
        />
      </label>

      <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
        <p v-if="deviceLast" class="text-xs text-emerald-700">
          Terakhir: <span class="font-mono">{{ deviceLast }}</span>
        </p>
        <p v-else class="text-xs text-gray-500">Belum ada hasil scan.</p>
        <button
          type="button"
          class="rounded-lg border border-gray-200 px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50"
          :disabled="disabled || !deviceValue.trim()"
          @click="submitDevice"
        >
          Kirim tanpa Enter
        </button>
      </div>
    </div>

    <p v-if="error" class="mt-2 text-xs text-red-600">{{ error }}</p>
  </div>
</template>
