<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import api from '@/services/api'
import { useTurnstile } from '@/composables/useTurnstile'
import { AlertCircle, CheckCircle2 } from 'lucide-vue-next'

/**
 * Widget Cloudflare Turnstile untuk form login staff.
 *
 * Perilaku penting:
 * - Bila backend TURNSTILE_ENFORCE=false, widget tidak dirender dan form tetap
 *   dapat dikirim (kill switch bekerja tanpa perlu deploy frontend).
 * - Tombol submit dikendalikan lewat event 'verified' / 'expired'.
 * - Token hanya ada di memori komponen; tidak pernah masuk localStorage.
 */
const props = defineProps<{
  /** Naikkan nilai ini untuk memaksa widget meminta token baru. */
  resetSignal?: number
}>()

const emit = defineEmits<{
  (e: 'verified', token: string): void
  (e: 'error', code: string): void
  (e: 'expired'): void
  (e: 'ready', enabled: boolean): void
}>()

const container = ref<HTMLElement | null>(null)
const state = ref<'loading' | 'ready' | 'error' | 'disabled'>('loading')
const message = ref<string | null>(null)
const sitekey = ref<string | null>(null)

const { mount, reset } = useTurnstile()

async function bootstrap() {
  try {
    const res = await api.get('/config/public')
    const cfg = res.data?.data?.turnstile

    if (!cfg?.enabled || !cfg?.sitekey) {
      state.value = 'disabled'
      emit('ready', false)
      // Form tidak memerlukan CAPTCHA; beri token kosong agar tombol aktif.
      emit('verified', '')
      return
    }

    sitekey.value = cfg.sitekey
    emit('ready', true)

    if (!container.value) return

    await mount(container.value, cfg.sitekey, 'login', {
      onToken: (t) => {
        state.value = 'ready'
        message.value = null
        emit('verified', t)
      },
      onError: (code) => {
        state.value = 'error'
        message.value =
          code === 'network_error' || code === 'turnstile_script_failed'
            ? 'Verifikasi keamanan tidak dapat dimuat. Periksa koneksi internet Anda.'
            : 'Verifikasi keamanan gagal. Silakan coba lagi.'
        emit('error', code)
      },
      onExpired: () => {
        state.value = 'loading'
        message.value = 'Verifikasi kedaluwarsa, memuat ulang…'
        emit('expired')
      },
    })
  } catch {
    // Endpoint config tidak terjangkau: jangan blokir login staff.
    // Backend tetap akan menolak bila enforcement aktif dan token tidak ada.
    state.value = 'disabled'
    emit('ready', false)
    emit('verified', '')
  }
}

onMounted(bootstrap)

watch(
  () => props.resetSignal,
  () => {
    if (state.value === 'disabled') return
    reset()
    state.value = 'loading'
    message.value = null
  }
)
</script>

<template>
  <div v-if="state !== 'disabled'" class="w-full">
    <div
      ref="container"
      class="min-h-[65px] flex items-center justify-center overflow-hidden"
    />

    <p
      v-if="state === 'loading' && !message"
      class="mt-2 text-xs text-gray-500 text-center"
    >
      Menyiapkan verifikasi keamanan…
    </p>

    <div
      v-if="state === 'error'"
      class="mt-2 flex items-start gap-2 justify-center"
    >
      <AlertCircle class="w-4 h-4 text-amber-500 flex-shrink-0 mt-0.5" />
      <p class="text-xs text-amber-600">{{ message }}</p>
    </div>

    <p
      v-else-if="message"
      class="mt-2 text-xs text-amber-600 text-center"
    >
      {{ message }}
    </p>

    <p
      v-if="state === 'ready'"
      class="mt-2 text-xs text-gray-400 text-center flex items-center justify-center gap-1"
    >
      <CheckCircle2 class="w-3 h-3 text-green-500" />
      Terlindungi oleh Cloudflare Turnstile
    </p>
  </div>
</template>
