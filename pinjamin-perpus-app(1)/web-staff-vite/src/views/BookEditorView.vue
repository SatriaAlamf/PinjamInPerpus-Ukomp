<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BaseBadge, BaseButton, BaseCard, BaseInput, BaseSelect } from '@/components/common'
import { bookService, categoryService, mediaService } from '@/services'
import type { BookFormData } from '@/services/bookService'
import { resolveMediaUrl } from '@/services/mediaService'
import { useAuthStore } from '@/stores/auth'
import type { Category } from '@/types'
import { ArrowLeft, Save, Upload, Smartphone, RefreshCw, ExternalLink } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const bookId = computed(() => Number(route.params.id))

const isLoading = ref(false)
const isSaving = ref(false)
const isUploadingCover = ref(false)
const saveMessage = ref('')
const error = ref('')
const autosaveEnabled = ref(true)
const lastSavedAt = ref<string | null>(null)
const saveTimer = ref<number | null>(null)
const isHydrating = ref(true)
const coverFallback = 'data:image/svg+xml;charset=UTF-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22320%22%20height%3D%22480%22%20viewBox%3D%220%200%20320%20480%22%3E%3Crect%20fill%3D%22%23f3f4f6%22%20width%3D%22320%22%20height%3D%22480%22%2F%3E%3Ctext%20fill%3D%22%239ca3af%22%20font-family%3D%22sans-serif%22%20font-size%3D%2214%22%20text-anchor%3D%22middle%22%20x%3D%22160%22%20y%3D%22246%22%3ENo%20Cover%3C%2Ftext%3E%3C%2Fsvg%3E'

const categories = ref<Category[]>([])
const storageCovers = ref<Array<{ path: string; url: string; name: string }>>([])
const coverMode = ref<'url' | 'storage'>('url')

const formData = ref<BookFormData>({
  isbn: '',
  title: '',
  author: '',
  publisher: '',
  publish_year: new Date().getFullYear(),
  category_id: 0,
  description: '',
  cover: '',
  stock: 1,
  pages: undefined,
  language: 'Indonesia'
})

const categoryOptions = computed(() => categories.value.map((item) => ({ value: item.id, label: item.name })))
const previewCover = computed(() => resolveMediaUrl(formData.value.cover) || coverFallback)
const saveStateLabel = computed(() => {
  if (isSaving.value) return 'Menyimpan perubahan...'
  if (!autosaveEnabled.value) return 'Autosave nonaktif'
  if (!lastSavedAt.value) return 'Belum pernah disimpan'
  return `Terakhir tersimpan ${new Date(lastSavedAt.value).toLocaleTimeString('id-ID')}`
})

const loadCategories = async () => {
  const response = await categoryService.getCategories()
  if (response.success) {
    categories.value = response.data
  }
}

const loadBook = async () => {
  isLoading.value = true
  error.value = ''

  try {
    const response = await bookService.getBook(bookId.value)
    if (response.success) {
      const data = response.data as any
      formData.value = {
        isbn: data.isbn || '',
        title: data.title || '',
        author: data.author || '',
        publisher: data.publisher || '',
        publish_year: data.publish_year || new Date().getFullYear(),
        category_id: data.category_id || 0,
        description: data.description || '',
        cover: resolveMediaUrl(data.cover, data.cover) || '',
        stock: data.stock || 0,
        pages: data.pages || undefined,
        language: data.language || 'Indonesia'
      }

      if ((data.cover || '').startsWith('/storage/') || (data.cover || '').includes('/storage/library-media/')) {
        coverMode.value = 'storage'
      }
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memuat detail buku'
  } finally {
    isLoading.value = false
    isHydrating.value = false
  }
}

const loadStorageCovers = async () => {
  // `GET /media/assets` butuh `media.view`.
  if (!authStore.hasPermission('media.view')) return
  try {
    const response = await mediaService.getAssets({
      folder: 'library-media/books/covers',
      per_page: 12
    })

    if (response.success) {
      storageCovers.value = response.data.map((item) => ({
        path: item.path,
        url: item.url,
        name: item.name
      }))
    }
  } catch (err) {
    storageCovers.value = []
  }
}

const saveBook = async () => {
  if (isSaving.value) return

  isSaving.value = true
  error.value = ''

  try {
    const response = await bookService.updateBook(bookId.value, formData.value)
    if (response.success) {
      saveMessage.value = 'Perubahan buku berhasil disimpan dan siap dibaca mobile'
      lastSavedAt.value = new Date().toISOString()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal menyimpan perubahan'
  } finally {
    isSaving.value = false
  }
}

const scheduleAutosave = () => {
  if (!autosaveEnabled.value || isHydrating.value) return

  if (saveTimer.value) {
    clearTimeout(saveTimer.value)
  }

  saveTimer.value = window.setTimeout(() => {
    saveBook()
  }, 900)
}

const uploadCover = async (event: Event) => {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0]
  if (!file) return

  isUploadingCover.value = true
  error.value = ''

  try {
    const response = await mediaService.upload(file, 'library-media/books/covers')
    if (response.success) {
      formData.value.cover = response.data.url
      coverMode.value = 'storage'
      await loadStorageCovers()
      scheduleAutosave()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal upload cover'
  } finally {
    isUploadingCover.value = false
    target.value = ''
  }
}

watch(
  () => route.query.cover,
  (cover) => {
    if (typeof cover === 'string' && cover.length > 0) {
      formData.value.cover = resolveMediaUrl(cover, cover)
      coverMode.value = 'storage'
      scheduleAutosave()
    }
  },
  { immediate: true }
)

watch(
  formData,
  () => {
    scheduleAutosave()
  },
  { deep: true }
)

onMounted(async () => {
  await Promise.all([loadCategories(), loadBook(), loadStorageCovers()])
})

onUnmounted(() => {
  if (saveTimer.value) {
    clearTimeout(saveTimer.value)
  }
})

const onCoverError = (event: Event) => {
  ;(event.target as HTMLImageElement).src = coverFallback
}
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <button class="inline-flex items-center gap-2 text-sm text-gray-500 hover:text-gray-700 mb-2" @click="router.push('/books')">
          <ArrowLeft class="w-4 h-4" />
          Kembali ke Manajemen Buku
        </button>
        <h1 class="text-2xl font-bold text-gray-900">Editor Detail Buku</h1>
        <p class="text-gray-500">Edit metadata, cover, dan sinkronkan perubahan secara realtime ke aplikasi mobile.</p>
      </div>
      <div class="flex items-center gap-2">
        <BaseBadge :variant="isSaving ? 'warning' : 'success'">{{ saveStateLabel }}</BaseBadge>
        <BaseButton variant="secondary" @click="loadBook" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton @click="saveBook" :loading="isSaving">
          <Save class="w-4 h-4" />
          Simpan Sekarang
        </BaseButton>
      </div>
    </div>

    <div v-if="saveMessage" class="p-3 rounded-xl border border-green-200 bg-green-50 text-green-700">{{ saveMessage }}</div>
    <div v-if="error" class="p-3 rounded-xl border border-red-200 bg-red-50 text-red-700">{{ error }}</div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
      <BaseCard class="xl:col-span-2">
        <div class="space-y-5">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <BaseInput v-model="formData.title" label="Judul Buku" required />
            <BaseInput v-model="formData.author" label="Penulis" required />
            <BaseInput v-model="formData.publisher" label="Penerbit" required />
            <BaseInput v-model="formData.isbn" label="ISBN" required />
            <BaseInput v-model.number="formData.publish_year" label="Tahun Terbit" type="number" required />
            <BaseSelect v-model="formData.category_id" label="Kategori" :options="categoryOptions" required />
            <BaseInput v-model.number="formData.stock" label="Stok" type="number" required />
            <BaseInput v-model.number="formData.pages" label="Jumlah Halaman" type="number" />
            <BaseInput v-model="formData.language" label="Bahasa" />
          </div>

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1.5">Deskripsi</label>
            <textarea
              v-model="formData.description"
              rows="5"
              class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
              placeholder="Deskripsi buku untuk tampilan mobile"
            />
          </div>

          <div class="space-y-3 border-t pt-4">
            <div class="flex items-center justify-between">
              <h2 class="font-semibold text-gray-900">Sumber Cover</h2>
              <BaseButton variant="secondary" size="sm" @click="router.push(`/media-library?folder=library-media/books/covers&book=${bookId}`)">
                <ExternalLink class="w-4 h-4" />
                Buka Storage Media
              </BaseButton>
            </div>

            <div class="flex gap-2">
              <BaseButton :variant="coverMode === 'url' ? 'primary' : 'secondary'" size="sm" @click="coverMode = 'url'">Link URL</BaseButton>
              <BaseButton :variant="coverMode === 'storage' ? 'primary' : 'secondary'" size="sm" @click="coverMode = 'storage'">Storage Laravel</BaseButton>
            </div>

            <div v-if="coverMode === 'url'">
              <BaseInput v-model="formData.cover" label="URL Cover" placeholder="https://..." />
            </div>

            <div v-else class="space-y-4">
              <div class="flex flex-wrap items-center gap-3">
                <label class="inline-flex items-center gap-2 px-4 py-2 rounded-lg border border-gray-300 text-sm cursor-pointer hover:bg-gray-50">
                  <Upload class="w-4 h-4" />
                  {{ isUploadingCover ? 'Mengunggah...' : 'Upload Cover Baru' }}
                  <input type="file" class="hidden" accept="image/*" @change="uploadCover" :disabled="isUploadingCover" />
                </label>
                <span class="text-xs text-gray-500">Folder: library-media/books/covers</span>
              </div>

              <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3">
                <button
                  v-for="asset in storageCovers"
                  :key="asset.path"
                  class="group relative rounded-xl border overflow-hidden"
                  :class="formData.cover === asset.url ? 'border-primary-500 ring-2 ring-primary-200' : 'border-gray-200'"
                  @click="formData.cover = asset.url"
                >
                  <img :src="resolveMediaUrl(asset.url, asset.path) || coverFallback" :alt="asset.name" class="w-full h-28 object-cover" @error="onCoverError" />
                  <div class="absolute inset-x-0 bottom-0 bg-black/60 text-white text-[11px] px-2 py-1 truncate">{{ asset.name }}</div>
                </button>
              </div>
            </div>
          </div>
        </div>
      </BaseCard>

      <div class="space-y-4">
        <BaseCard>
          <div class="flex items-center gap-2 mb-3">
            <Smartphone class="w-5 h-5 text-primary-600" />
            <h2 class="font-semibold text-gray-900">Preview Mobile</h2>
          </div>
          <div class="rounded-2xl border border-gray-200 p-3 bg-white">
            <img :src="previewCover" alt="Preview Cover" class="w-full h-56 object-cover rounded-xl mb-3" @error="onCoverError" />
            <h3 class="font-semibold text-gray-900 line-clamp-2">{{ formData.title || 'Judul Buku' }}</h3>
            <p class="text-sm text-gray-500 mt-1">{{ formData.author || 'Nama Penulis' }}</p>
            <p class="text-xs text-gray-500 mt-2 line-clamp-4">{{ formData.description || 'Deskripsi buku akan tampil di sini.' }}</p>
            <div class="mt-3 flex items-center gap-2 text-xs text-gray-600">
              <BaseBadge variant="default">{{ formData.language || 'Indonesia' }}</BaseBadge>
              <BaseBadge :variant="(formData.stock || 0) > 0 ? 'success' : 'warning'">Stok {{ formData.stock || 0 }}</BaseBadge>
            </div>
          </div>
        </BaseCard>

        <BaseCard>
          <h2 class="font-semibold text-gray-900 mb-2">Mode Sinkronisasi</h2>
          <label class="flex items-start gap-3">
            <input v-model="autosaveEnabled" type="checkbox" class="mt-1" />
            <span class="text-sm text-gray-600">Autosave aktif (setiap perubahan form akan disimpan otomatis dan terbaca endpoint mobile terbaru).</span>
          </label>
        </BaseCard>
      </div>
    </div>
  </div>
</template>
