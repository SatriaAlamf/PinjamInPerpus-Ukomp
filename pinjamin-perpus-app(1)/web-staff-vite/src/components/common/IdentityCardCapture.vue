<script setup lang="ts">
/**
 * Pengambil gambar kartu identitas (KTP / Kartu Pelajar / KTM).
 *
 * Komponen ini SENGAJA tidak terhubung ke API maupun penyimpanan apa pun.
 * Nilainya hanya hidup di memori sampai formulir ditutup, sehingga
 * pendaftaran tetap lolos walau foto belum diambil. Pemanggil yang memutuskan
 * nanti mau diapakan gambarnya.
 *
 * Karakternya BERBEDA dari scanner QR: ini jepretan satu kali (one-shot),
 * bukan pemindaian terus-menerus. Karena itu jalur utamanya kamera perangkat
 * (input `capture`) yang membuka aplikasi kamera bawaan HP/tablet — kualitas
 * lebih baik dan UI kamera native. Webcam browser (getUserMedia via composable
 * kamera bersama) hanya fallback untuk laptop/PC.
 */
import { ref } from 'vue'
import { Camera, RefreshCw, Upload, Trash2, Check, Smartphone } from 'lucide-vue-next'
import BaseButton from './BaseButton.vue'
import { useCameraStream } from '@/composables/useCameraStream'

const props = withDefaults(defineProps<{
  /** Data URL hasil jepretan; null berarti belum ada gambar. */
  modelValue?: string | null
  label?: string
  hint?: string
}>(), {
  modelValue: null,
  label: 'Foto Kartu Identitas',
  hint: 'KTP untuk Umum, Kartu Pelajar untuk Siswa, KTM untuk Mahasiswa.'
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: string | null): void
}>()

const fileInputRef = ref<HTMLInputElement | null>(null)
const deviceCameraRef = ref<HTMLInputElement | null>(null)

const {
  videoRef,
  active: isCameraActive,
  starting: isStarting,
  error: cameraError,
  start: startCamera,
  stop: stopCamera,
  captureToDataUrl,
} = useCameraStream({ facingMode: 'environment' })

const preview = ref<string | null>(props.modelValue || null)

const setPreview = (value: string | null) => {
  preview.value = value
  emit('update:modelValue', value)
}

const capture = () => {
  const dataUrl = captureToDataUrl(0.85)
  if (!dataUrl) {
    cameraError.value = 'Gagal mengambil gambar. Coba lagi.'
    return
  }
  setPreview(dataUrl)
  stopCamera()
}

const readFile = (file: File) => {
  // Batas 5 MB: cukup untuk foto kartu, tidak membebani memori browser.
  if (file.size > 5 * 1024 * 1024) {
    cameraError.value = 'Ukuran gambar maksimal 5 MB.'
    return
  }

  const reader = new FileReader()
  reader.onload = () => setPreview(String(reader.result || ''))
  reader.onerror = () => { cameraError.value = 'Gagal membaca berkas gambar.' }
  reader.readAsDataURL(file)
}

const handleFileUpload = (event: Event) => {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (file) readFile(file)
}

const handleDeviceCapture = (event: Event) => {
  const file = (event.target as HTMLInputElement).files?.[0]
  if (file) readFile(file)
}

const clear = () => {
  setPreview(null)
  cameraError.value = null
  if (fileInputRef.value) fileInputRef.value.value = ''
  if (deviceCameraRef.value) deviceCameraRef.value.value = ''
}
</script>

<template>
  <div class="rounded-xl border border-gray-200 bg-white p-4">
    <div class="flex items-start justify-between gap-3 mb-3">
      <div>
        <p class="text-sm font-medium text-gray-900">{{ props.label }}</p>
        <p class="text-xs text-gray-500 mt-0.5">{{ props.hint }}</p>
      </div>
      <span class="shrink-0 inline-flex items-center gap-1 text-[11px] font-medium text-amber-700 bg-amber-50 border border-amber-200 rounded-full px-2 py-0.5">
        Opsional
      </span>
    </div>

    <!-- Pratinjau hasil -->
    <div v-if="preview" class="relative">
      <img :src="preview" alt="Pratinjau kartu identitas" class="w-full max-h-56 object-contain bg-gray-50 rounded-lg border border-gray-200" />
      <div class="flex items-center gap-2 mt-3">
        <span class="inline-flex items-center gap-1 text-xs font-medium text-emerald-700">
          <Check class="w-3.5 h-3.5" /> Gambar siap
        </span>
        <BaseButton type="button" variant="secondary" size="sm" @click="clear">
          <Trash2 class="w-3.5 h-3.5 mr-1" /> Hapus
        </BaseButton>
      </div>
    </div>

    <!-- Kamera berjalan -->
    <div v-else-if="isCameraActive" class="space-y-3">
      <video ref="videoRef" class="w-full rounded-lg border border-gray-200 bg-black" autoplay muted playsinline />
      <div class="flex items-center gap-2">
        <BaseButton type="button" size="sm" @click="capture">
          <Camera class="w-3.5 h-3.5 mr-1" /> Jepret
        </BaseButton>
        <BaseButton type="button" variant="secondary" size="sm" @click="stopCamera">Batal</BaseButton>
      </div>
    </div>

    <!-- Belum ada gambar: kamera perangkat adalah jalur UTAMA -->
    <div v-else class="space-y-2">
      <label class="cursor-pointer inline-flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 py-3 text-sm font-semibold text-white shadow-sm hover:bg-emerald-700 transition-colors">
        <Smartphone class="w-4 h-4" /> Buka Kamera Perangkat (HP / Tablet)
        <input
          ref="deviceCameraRef"
          type="file"
          accept="image/*"
          capture="environment"
          class="hidden"
          @change="handleDeviceCapture"
        />
      </label>

      <div class="flex flex-wrap items-center gap-2">
        <BaseButton type="button" variant="secondary" size="sm" :loading="isStarting" @click="startCamera">
          <Camera class="w-4 h-4 mr-1.5 text-emerald-600" /> Kamera Laptop / PC
        </BaseButton>

        <label class="cursor-pointer inline-flex items-center justify-center px-3 py-1.5 text-sm font-medium rounded-lg text-gray-700 bg-white border border-gray-300 shadow-sm hover:bg-gray-50 transition-colors">
          <Upload class="w-4 h-4 mr-1.5 text-gray-500" /> Unggah Berkas
          <input
            ref="fileInputRef"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            class="hidden"
            @change="handleFileUpload"
          />
        </label>

        <span class="inline-flex items-center gap-1 text-xs text-gray-500">
          <RefreshCw class="w-3.5 h-3.5" /> atau lewati dulu
        </span>
      </div>
    </div>

    <p v-if="cameraError" class="text-xs text-red-600 mt-2">{{ cameraError }}</p>
    <p class="text-xs text-gray-400 mt-2">
      Foto belum disimpan ke server. Pendaftaran tetap bisa disimpan tanpa foto.
    </p>
  </div>
</template>
