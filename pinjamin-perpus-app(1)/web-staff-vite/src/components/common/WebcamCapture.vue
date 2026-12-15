<script setup lang="ts">
/**
 * Pengambil foto via webcam — memakai composable kamera bersama
 * (`useCameraStream`): hanya satu stream kamera aktif di seluruh aplikasi
 * dan preview selalu tanpa mirror.
 */
import { ref } from 'vue'
import { Camera, RefreshCw, Upload, X, Check } from 'lucide-vue-next'
import BaseButton from './BaseButton.vue'
import { useCameraStream } from '@/composables/useCameraStream'

const props = withDefaults(defineProps<{
  modelValue?: string | null
  label?: string
  hint?: string
}>(), {
  modelValue: null,
  label: 'Foto Kartu Identitas (KTP / KTM / Kartu Pelajar)',
  hint: 'Ambil langsung via webcam atau unggah berkas gambar'
})

const emit = defineEmits<{
  (e: 'update:modelValue', value: string | null): void
}>()

const fileInputRef = ref<HTMLInputElement | null>(null)

const {
  videoRef,
  active: isCameraActive,
  starting: isStarting,
  error: cameraError,
  start: startCamera,
  stop: stopCamera,
  captureToDataUrl,
} = useCameraStream({ facingMode: 'environment' })

const capturedImage = ref<string | null>(props.modelValue || null)

const captureFrame = () => {
  const dataUrl = captureToDataUrl(0.85)
  if (!dataUrl) {
    cameraError.value = 'Gagal mengambil gambar. Coba lagi.'
    return
  }
  capturedImage.value = dataUrl
  emit('update:modelValue', dataUrl)
  stopCamera()
}

const handleFileUpload = (event: Event) => {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0]
  if (!file) return

  if (!file.type.startsWith('image/')) {
    cameraError.value = 'Hanya berkas gambar (JPG, PNG, WebP) yang diperbolehkan.'
    return
  }

  if (file.size > 5 * 1024 * 1024) {
    cameraError.value = 'Ukuran berkas maksimal 5 MB.'
    return
  }

  cameraError.value = null
  const reader = new FileReader()
  reader.onload = (e) => {
    const result = e.target?.result as string
    capturedImage.value = result
    emit('update:modelValue', result)
  }
  reader.readAsDataURL(file)
}

const removeImage = () => {
  capturedImage.value = null
  emit('update:modelValue', null)
  if (fileInputRef.value) {
    fileInputRef.value.value = ''
  }
}
</script>

<template>
  <div class="space-y-2">
    <div class="flex items-center justify-between">
      <label class="block text-sm font-medium text-gray-700">
        {{ label }}
      </label>
      <span v-if="hint" class="text-xs text-gray-500">{{ hint }}</span>
    </div>

    <!-- Error notice -->
    <div v-if="cameraError" class="p-3 text-xs bg-red-50 border border-red-200 text-red-700 rounded-lg">
      {{ cameraError }}
    </div>

    <!-- 1. Captured preview mode -->
    <div v-if="capturedImage" class="relative rounded-xl border-2 border-emerald-500 overflow-hidden bg-gray-900 group">
      <img :src="capturedImage" alt="Kartu Identitas Terambil" class="w-full max-h-56 object-contain mx-auto" />
      <div class="absolute inset-0 bg-black/40 opacity-0 group-hover:opacity-100 transition-opacity flex items-center justify-center gap-3">
        <BaseButton size="sm" variant="secondary" @click="startCamera">
          <RefreshCw class="w-4 h-4 mr-1" /> Ambil Ulang
        </BaseButton>
        <BaseButton size="sm" variant="danger" @click="removeImage">
          <X class="w-4 h-4 mr-1" /> Hapus
        </BaseButton>
      </div>
      <div class="absolute bottom-2 left-2 bg-emerald-600 text-white text-xs px-2.5 py-1 rounded-full flex items-center gap-1 font-medium shadow">
        <Check class="w-3.5 h-3.5" /> Foto Siap Digunakan
      </div>
    </div>

    <!-- 2. Live camera feed mode -->
    <div v-else-if="isCameraActive" class="relative rounded-xl overflow-hidden bg-black border border-gray-800">
      <video ref="videoRef" class="w-full max-h-64 object-cover mx-auto" playsinline autoplay muted></video>

      <!-- Overlay guides for ID card alignment -->
      <div class="absolute inset-4 border-2 border-dashed border-white/60 rounded-lg pointer-events-none flex items-center justify-center">
        <span class="bg-black/60 text-white/90 text-xs px-3 py-1 rounded-full font-medium">Posisikan kartu identitas di dalam bingkai</span>
      </div>

      <!-- Controls bar -->
      <div class="absolute bottom-3 inset-x-0 flex items-center justify-center gap-3">
        <BaseButton size="sm" variant="secondary" @click="stopCamera">
          Batal
        </BaseButton>
        <BaseButton size="sm" class="bg-emerald-600 hover:bg-emerald-700 text-white font-semibold" @click="captureFrame">
          <Camera class="w-4 h-4 mr-1.5" /> Ambil Foto Sekarang
        </BaseButton>
      </div>
    </div>

    <!-- 3. Idle / Action triggers mode -->
    <div v-else class="border-2 border-dashed border-gray-300 rounded-xl p-4 text-center hover:border-primary-400 transition-colors bg-gray-50/50">
      <div class="flex flex-col sm:flex-row items-center justify-center gap-3">
        <BaseButton
          type="button"
          variant="secondary"
          size="sm"
          :loading="isStarting"
          @click="startCamera"
        >
          <Camera class="w-4 h-4 mr-1.5 text-emerald-600" /> Gunakan Kamera Langsung
        </BaseButton>

        <span class="text-xs text-gray-400 font-medium">atau</span>

        <label class="cursor-pointer inline-flex items-center justify-center px-3 py-1.5 text-sm font-medium rounded-lg text-gray-700 bg-white border border-gray-300 shadow-sm hover:bg-gray-50 focus:outline-none transition-colors">
          <Upload class="w-4 h-4 mr-1.5 text-gray-500" /> Unggah Berkas Gambar
          <input
            ref="fileInputRef"
            type="file"
            accept="image/jpeg,image/png,image/webp"
            class="hidden"
            @change="handleFileUpload"
          />
        </label>
      </div>
      <p class="text-xs text-gray-400 mt-2">Mendukung format JPG, PNG, atau WebP (maks. 5 MB)</p>
    </div>
  </div>
</template>
