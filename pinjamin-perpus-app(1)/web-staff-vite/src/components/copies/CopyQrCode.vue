<script lang="ts">
import type { CopyQrPayload } from '@/services/copyService'

/**
 * Cache paylaod QR per eksemplar. Halaman daftar menampilkan puluhan baris,
 * jadi satu kali permintaan per eksemplar cukup sampai halaman dimuat ulang.
 */
const qrCache = new Map<number, CopyQrPayload>()
</script>

<script setup lang="ts">
/**
 * QR eksemplar kanonik.
 *
 * Nilai QR diambil dari backend (`GET /copies/{id}/qr`) yang mengembalikan
 * payload JSON persis seperti label cetak:
 * `{"type":"copy","copy_code":"PIP-EX-…","ulid":"…","book_id":n}` beserta SVG
 * siap tayang. Sebelumnya halaman detail menggambar QR dari `copy_code` saja,
 * sehingga QR di layar berbeda dari label fisik dan bisa gagal dipindai.
 */
import { computed, onMounted, ref, watch } from 'vue'
import QrcodeVue from 'qrcode.vue'
import { copyService } from '@/services'
import { Loader2, RefreshCw } from 'lucide-vue-next'

const props = withDefaults(
  defineProps<{
    copyId: number
    /** Sisi QR dalam piksel. */
    size?: number
    copyCode?: string | null
    /** ULID eksemplar: dipakai menyusun payload cadangan bila endpoint QR ditolak. */
    ulid?: string | null
    bookId?: number | null
    /** Tampilkan kode eksemplar di bawah QR. */
    showCaption?: boolean
    /** Thumbnail tabel: tanpa tombol coba lagi. */
    compact?: boolean
  }>(),
  { size: 120, showCaption: false, compact: false, copyCode: null, ulid: null, bookId: null }
)

const qr = ref<CopyQrPayload | null>(qrCache.get(props.copyId) ?? null)
const loading = ref(false)
const error = ref('')

/**
 * Payload cadangan dengan bentuk yang sama seperti label cetak backend
 * (type, copy_code, ulid, book_id) untuk pengguna yang tidak berhak memanggil
 * endpoint QR. Isi QR tetap data eksemplar yang benar, bukan sekadar kodenya.
 */
const localPayload = computed(() => {
  if (props.copyCode && props.ulid && props.bookId) {
    return JSON.stringify({
      type: 'copy',
      copy_code: props.copyCode,
      ulid: props.ulid,
      book_id: props.bookId,
    })
  }
  return props.copyCode ?? ''
})

const fallbackValue = computed(() => qr.value?.payload ?? localPayload.value)

const load = async (force = false) => {
  if (!props.copyId) return

  const cached = qrCache.get(props.copyId)
  if (cached && !force) {
    qr.value = cached
    return
  }

  loading.value = true
  error.value = ''
  try {
    const response = await copyService.getQr(props.copyId)
    if (response.success && response.data) {
      qr.value = response.data
      qrCache.set(props.copyId, response.data)
    } else {
      error.value = 'QR tidak tersedia'
    }
  } catch {
    error.value = 'Gagal memuat QR'
  } finally {
    loading.value = false
  }
}

watch(
  () => props.copyId,
  () => {
    qr.value = qrCache.get(props.copyId) ?? null
    void load()
  }
)

onMounted(() => load())

defineExpose({ qr })
</script>

<template>
  <div class="inline-flex flex-col items-center">
    <div
      v-if="loading && !qr"
      class="animate-pulse rounded bg-gray-100"
      :style="{ width: `${size}px`, height: `${size}px` }"
      aria-hidden="true"
    />

    <img
      v-else-if="qr?.svg"
      :src="qr.svg"
      :width="size"
      :height="size"
      :alt="`QR eksemplar ${qr.copy_code}`"
      class="rounded bg-white"
    />

    <QrcodeVue
      v-else-if="fallbackValue"
      :value="fallbackValue"
      :size="size"
      level="M"
    />

    <div
      v-else
      class="flex flex-col items-center justify-center rounded bg-gray-50 text-[10px] text-gray-400"
      :style="{ width: `${size}px`, height: `${size}px` }"
    >
      <Loader2 v-if="loading" class="h-4 w-4 animate-spin" />
      <template v-else>
        <span>QR gagal</span>
        <button
          v-if="!compact"
          type="button"
          class="mt-1 inline-flex items-center gap-1 text-emerald-700"
          @click="load(true)"
        >
          <RefreshCw class="h-3 w-3" /> Muat ulang
        </button>
      </template>
    </div>

    <p v-if="showCaption" class="mt-1 font-mono text-xs text-gray-600">
      {{ qr?.copy_code ?? copyCode ?? '—' }}
    </p>
  </div>
</template>
