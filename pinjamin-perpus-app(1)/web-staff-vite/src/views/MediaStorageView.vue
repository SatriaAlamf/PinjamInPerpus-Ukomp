<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BaseBadge, BaseButton, BaseCard, BaseInput, BaseModal, BaseSelect, SearchInput } from '@/components/common'
import { mediaService } from '@/services'
import type { MediaAsset, MediaFolder } from '@/services/mediaService'
import { Copy, FolderPlus, ImageUp, MoveRight, RefreshCw, Trash2, CheckCircle2, Pencil, GripVertical, FolderX } from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()

const route = useRoute()
const router = useRouter()

const folders = ref<MediaFolder[]>([])
const assets = ref<MediaAsset[]>([])
const selectedFolder = ref('library-media')
const targetFolder = ref('')
const searchQuery = ref('')
const currentPage = ref(1)
const totalPages = ref(1)
const totalItems = ref(0)
const perPage = ref(24)

const loadingFolders = ref(false)
const loadingAssets = ref(false)
const uploading = ref(false)
const error = ref('')
const success = ref('')
const selectedAssetPath = ref('')
const selectedAssetUrl = ref('')
const folderPanelWidth = ref(360)
const isResizingFolderPanel = ref(false)
const folderSearch = ref('')
const cardSize = ref<'compact' | 'comfortable' | 'large'>('comfortable')

const isRenameModalOpen = ref(false)
const renameType = ref<'file' | 'folder'>('folder')
const renameTargetPath = ref('')
const renameInput = ref('')

const deletingFolderPath = ref('')
const toastTimer = ref<number | null>(null)
const toastMessage = ref('')
const toastVariant = ref<'success' | 'error'>('success')

const bookQueryId = computed(() => Number(route.query.book || 0))
const selectedFolderMeta = computed(() => folders.value.find((item) => item.path === selectedFolder.value) || null)
const selectedAsset = computed(() => assets.value.find((item) => item.path === selectedAssetPath.value) || null)
const filteredFolders = computed(() => {
  const query = folderSearch.value.trim().toLowerCase()
  if (!query) return folders.value
  return folders.value.filter((item) => item.path.toLowerCase().includes(query) || item.name.toLowerCase().includes(query))
})

const assetGridClass = computed(() => {
  if (cardSize.value === 'compact') return 'grid-cols-2 md:grid-cols-4 xl:grid-cols-5'
  if (cardSize.value === 'large') return 'grid-cols-1 md:grid-cols-2 xl:grid-cols-3'
  return 'grid-cols-2 md:grid-cols-3 xl:grid-cols-4'
})

const assetImageClass = computed(() => {
  if (cardSize.value === 'compact') return 'h-28'
  if (cardSize.value === 'large') return 'h-48'
  return 'h-36'
})

const folderOptions = computed(() => folders.value.map((folder) => ({ value: folder.path, label: folder.path })))

const formatBytes = (bytes: number) => {
  if (bytes < 1024) return `${bytes} B`
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`
}

const clearMessage = () => {
  error.value = ''
  success.value = ''
}

const coverFallback = 'data:image/svg+xml;charset=UTF-8,%3Csvg%20xmlns%3D%22http%3A%2F%2Fwww.w3.org%2F2000%2Fsvg%22%20width%3D%22320%22%20height%3D%22180%22%20viewBox%3D%220%200%20320%20180%22%3E%3Crect%20fill%3D%22%23f3f4f6%22%20width%3D%22320%22%20height%3D%22180%22%2F%3E%3Ctext%20fill%3D%22%239ca3af%22%20font-family%3D%22sans-serif%22%20font-size%3D%2212%22%20text-anchor%3D%22middle%22%20x%3D%22160%22%20y%3D%2294%22%3EImage%20Unavailable%3C%2Ftext%3E%3C%2Fsvg%3E'

const onAssetImageError = (event: Event) => {
  ;(event.target as HTMLImageElement).src = coverFallback
}

const showToast = (variant: 'success' | 'error', message: string) => {
  toastVariant.value = variant
  toastMessage.value = message

  if (toastTimer.value) {
    clearTimeout(toastTimer.value)
  }

  toastTimer.value = window.setTimeout(() => {
    toastMessage.value = ''
  }, 3200)
}

const startFolderResize = (event: MouseEvent) => {
  if (window.innerWidth < 1280) return
  isResizingFolderPanel.value = true
  event.preventDefault()
}

const onMouseMove = (event: MouseEvent) => {
  if (!isResizingFolderPanel.value) return

  const minWidth = 280
  const maxWidth = 560
  folderPanelWidth.value = Math.min(maxWidth, Math.max(minWidth, event.clientX - 28))
}

const onMouseUp = () => {
  isResizingFolderPanel.value = false
}

const setCardSize = (size: 'compact' | 'comfortable' | 'large') => {
  cardSize.value = size
  localStorage.setItem('media_card_size', size)
}

const loadFolders = async () => {
  loadingFolders.value = true
  try {
    const response = await mediaService.getFolders()
    if (response.success) {
      folders.value = response.data
      if (!selectedFolder.value && response.data.length > 0) {
        selectedFolder.value = response.data[0].path
      }
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memuat folder media'
  } finally {
    loadingFolders.value = false
  }
}

const loadAssets = async () => {
  loadingAssets.value = true
  clearMessage()

  try {
    const response = await mediaService.getAssets({
      folder: selectedFolder.value,
      search: searchQuery.value || undefined,
      page: currentPage.value,
      per_page: perPage.value
    })

    if (response.success) {
      assets.value = response.data
      totalPages.value = response.pagination?.last_page || 1
      totalItems.value = response.pagination?.total || 0
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memuat daftar media'
  } finally {
    loadingAssets.value = false
  }
}

const uploadFile = async (event: Event) => {
  const target = event.target as HTMLInputElement
  const file = target.files?.[0]
  if (!file) return

  uploading.value = true
  clearMessage()

  try {
    const response = await mediaService.upload(file, selectedFolder.value)
    if (response.success) {
      success.value = 'File berhasil diunggah ke storage Laravel'
      await loadFolders()
      await loadAssets()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Upload gagal'
  } finally {
    uploading.value = false
    target.value = ''
  }
}

const createFolder = async () => {
  const folder = window.prompt('Masukkan nama folder baru (contoh: books/gallery/novel)')
  if (!folder) return

  clearMessage()
  try {
    const response = await mediaService.createFolder(folder)
    if (response.success) {
      success.value = `Folder ${response.data.path} berhasil dibuat`
      await loadFolders()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal membuat folder'
  }
}

const openRenameFolderModal = (path: string) => {
  renameType.value = 'folder'
  renameTargetPath.value = path
  renameInput.value = path.split('/').pop() || ''
  isRenameModalOpen.value = true
}

const openRenameFileModal = (asset: MediaAsset) => {
  renameType.value = 'file'
  renameTargetPath.value = asset.path
  renameInput.value = asset.name.replace(/\.[^/.]+$/, '')
  isRenameModalOpen.value = true
}

const submitRename = async () => {
  const newName = renameInput.value.trim()
  if (!newName) return

  clearMessage()

  try {
    if (renameType.value === 'folder') {
      const response = await mediaService.renameFolder(renameTargetPath.value, newName)
      if (response.success) {
        success.value = 'Folder berhasil di-rename'
        if (selectedFolder.value === renameTargetPath.value) {
          selectedFolder.value = response.data.path
        }
      }
    } else {
      const response = await mediaService.renameFile(renameTargetPath.value, newName)
      if (response.success) {
        success.value = 'File berhasil di-rename'
        if (selectedAssetPath.value === renameTargetPath.value) {
          selectedAssetPath.value = response.data.path
          selectedAssetUrl.value = response.data.url
        }
      }
    }

    isRenameModalOpen.value = false
    await loadFolders()
    await loadAssets()
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal rename item'
  }
}

const requestDeleteFolder = async (path: string) => {
  if (path === 'library-media') {
    error.value = 'Folder root tidak bisa dihapus'
    return
  }

  const ok = window.confirm(`Hapus folder ${path} beserta semua isinya?`)
  if (!ok) return

  deletingFolderPath.value = path
  clearMessage()

  try {
    const response = await mediaService.removeFolder(path)
    if (response.success) {
      success.value = 'Folder berhasil dihapus'
      if (selectedFolder.value === path) {
        selectedFolder.value = 'library-media'
      }
      await loadFolders()
      await loadAssets()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal menghapus folder'
  } finally {
    deletingFolderPath.value = ''
  }
}

const copyUrl = async (url: string) => {
  await navigator.clipboard.writeText(url)
  selectedAssetUrl.value = url
  success.value = 'URL berhasil disalin'
}

const selectAsset = (asset: MediaAsset) => {
  selectedAssetPath.value = asset.path
  selectedAssetUrl.value = asset.url
}

const removeAsset = async (path: string) => {
  const ok = window.confirm('Hapus file ini dari storage?')
  if (!ok) return

  clearMessage()
  try {
    const response = await mediaService.remove(path)
    if (response.success) {
      success.value = 'File berhasil dihapus'
      if (selectedAssetPath.value === path) {
        selectedAssetPath.value = ''
        selectedAssetUrl.value = ''
      }
      await loadFolders()
      await loadAssets()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal menghapus file'
  }
}

const moveAsset = async () => {
  if (!selectedAssetPath.value || !targetFolder.value) return

  clearMessage()
  try {
    const response = await mediaService.move(selectedAssetPath.value, targetFolder.value)
    if (response.success) {
      success.value = 'File berhasil dipindahkan'
      selectedAssetPath.value = response.data.path
      selectedAssetUrl.value = response.data.url
      await loadFolders()
      await loadAssets()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memindahkan file'
  }
}

const useAsBookCover = () => {
  if (!bookQueryId.value || !selectedAssetUrl.value) return
  router.push(`/books/${bookQueryId.value}/edit?cover=${encodeURIComponent(selectedAssetUrl.value)}`)
}

watch([selectedFolder, searchQuery], () => {
  currentPage.value = 1
  loadAssets()
})

watch(folderPanelWidth, (value) => {
  localStorage.setItem('media_folder_panel_width', String(value))
})

onMounted(async () => {
  window.addEventListener('mousemove', onMouseMove)
  window.addEventListener('mouseup', onMouseUp)

  const savedPanelWidth = Number(localStorage.getItem('media_folder_panel_width') || '360')
  if (!Number.isNaN(savedPanelWidth) && savedPanelWidth >= 280 && savedPanelWidth <= 560) {
    folderPanelWidth.value = savedPanelWidth
  }

  const savedCardSize = localStorage.getItem('media_card_size') as 'compact' | 'comfortable' | 'large' | null
  if (savedCardSize && ['compact', 'comfortable', 'large'].includes(savedCardSize)) {
    cardSize.value = savedCardSize
  }

  selectedFolder.value = typeof route.query.folder === 'string' ? route.query.folder : 'library-media'
  await loadFolders()
  await loadAssets()
})

onUnmounted(() => {
  window.removeEventListener('mousemove', onMouseMove)
  window.removeEventListener('mouseup', onMouseUp)

  if (toastTimer.value) {
    clearTimeout(toastTimer.value)
  }
})

watch(success, (message) => {
  if (message) {
    showToast('success', message)
  }
})

watch(error, (message) => {
  if (message) {
    showToast('error', message)
  }
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Storage Media Laravel</h1>
        <p class="text-gray-500">Kelola gambar cover dan aset lainnya dengan struktur folder bertingkat.</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <div class="inline-flex rounded-lg border border-gray-200 overflow-hidden">
          <button class="px-3 py-2 text-xs" :class="cardSize === 'compact' ? 'bg-primary-50 text-primary-700' : 'bg-white text-gray-600 hover:bg-gray-50'" @click="setCardSize('compact')">Ringkas</button>
          <button class="px-3 py-2 text-xs border-x border-gray-200" :class="cardSize === 'comfortable' ? 'bg-primary-50 text-primary-700' : 'bg-white text-gray-600 hover:bg-gray-50'" @click="setCardSize('comfortable')">Sedang</button>
          <button class="px-3 py-2 text-xs" :class="cardSize === 'large' ? 'bg-primary-50 text-primary-700' : 'bg-white text-gray-600 hover:bg-gray-50'" @click="setCardSize('large')">Besar</button>
        </div>
        <BaseButton variant="secondary" @click="loadAssets" :disabled="loadingAssets">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': loadingAssets }" />
        </BaseButton>
        <BaseButton v-if="authStore.hasPermission('media.manage')" variant="secondary" @click="createFolder">
          <FolderPlus class="w-4 h-4" />
          Folder Baru
        </BaseButton>
        <label v-if="authStore.hasPermission('media.manage')" class="inline-flex items-center gap-2 px-4 py-2 rounded-lg bg-primary-600 text-white cursor-pointer hover:bg-primary-700">
          <ImageUp class="w-4 h-4" />
          {{ uploading ? 'Mengunggah...' : 'Upload Gambar' }}
          <input class="hidden" type="file" accept="image/*" @change="uploadFile" :disabled="uploading" />
        </label>
      </div>
    </div>

    <div v-if="error" class="p-3 rounded-xl border border-red-200 bg-red-50 text-red-700">{{ error }}</div>
    <div v-if="success" class="p-3 rounded-xl border border-green-200 bg-green-50 text-green-700">{{ success }}</div>

    <div
      v-if="toastMessage"
      class="fixed right-6 top-20 z-50 rounded-xl px-4 py-3 shadow-lg border text-sm max-w-sm"
      :class="toastVariant === 'success' ? 'bg-green-50 border-green-200 text-green-700' : 'bg-red-50 border-red-200 text-red-700'"
    >
      {{ toastMessage }}
    </div>

    <div class="flex flex-col xl:flex-row gap-4 xl:gap-0">
      <BaseCard class="w-full xl:shrink-0 xl:w-[var(--folder-panel-width)]" :style="{ '--folder-panel-width': `${folderPanelWidth}px` } as any">
        <div class="flex items-center justify-between mb-3">
          <div class="flex items-center gap-2">
            <h2 class="font-semibold text-gray-900">Folder</h2>
            <BaseBadge variant="default">{{ folders.length }}</BaseBadge>
          </div>
          <div v-if="selectedFolderMeta" class="flex items-center gap-1">
            <BaseButton v-if="authStore.hasPermission('media.manage')" size="sm" variant="ghost" @click="openRenameFolderModal(selectedFolderMeta.path)">
              <Pencil class="w-4 h-4" />
            </BaseButton>
            <BaseButton v-if="authStore.hasPermission('media.manage')" size="sm" variant="ghost" :disabled="selectedFolderMeta.path === 'library-media' || deletingFolderPath === selectedFolderMeta.path" @click="requestDeleteFolder(selectedFolderMeta.path)">
              <FolderX class="w-4 h-4 text-red-500" />
            </BaseButton>
          </div>
        </div>

        <div class="mb-3">
          <SearchInput v-model="folderSearch" placeholder="Filter folder..." />
        </div>

        <div class="space-y-2 max-h-[560px] overflow-auto pr-1">
          <button
            v-for="folder in filteredFolders"
            :key="folder.path"
            class="w-full text-left rounded-xl px-3 py-2 transition border"
            :class="selectedFolder === folder.path ? 'bg-primary-50 text-primary-700 border-primary-100' : 'hover:bg-gray-50 text-gray-700 border-transparent'"
            @click="selectedFolder = folder.path"
          >
            <div class="flex items-start justify-between gap-2">
              <span class="text-xs leading-5 break-all" :style="{ paddingLeft: `${Math.max(0, folder.depth - 1) * 10}px` }">{{ folder.path }}</span>
              <span class="text-[11px] text-gray-400 mt-0.5">{{ folder.file_count }}</span>
            </div>
            <p class="text-[11px] text-gray-400 mt-1">{{ formatBytes(folder.total_size) }}</p>
          </button>
          <div v-if="filteredFolders.length === 0" class="text-xs text-gray-400 text-center py-6">Folder tidak ditemukan.</div>
        </div>
      </BaseCard>

      <div
        class="hidden xl:flex w-4 items-center justify-center cursor-col-resize select-none text-gray-300 hover:text-primary-500"
        @mousedown="startFolderResize"
      >
        <GripVertical class="w-4 h-4" />
      </div>

      <BaseCard class="w-full xl:flex-1">
        <div class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between mb-4">
          <div class="flex-1">
            <SearchInput v-model="searchQuery" placeholder="Cari file gambar..." />
          </div>
          <div class="text-sm text-gray-500">{{ totalItems }} file</div>
        </div>

        <div class="grid gap-4" :class="assetGridClass">
          <div
            v-for="asset in assets"
            :key="asset.path"
            class="rounded-xl border overflow-hidden"
            :class="selectedAssetPath === asset.path ? 'border-primary-500 ring-2 ring-primary-200' : 'border-gray-200'"
          >
            <button class="w-full" @click="selectAsset(asset)">
              <img :src="asset.url || coverFallback" :alt="asset.name" class="w-full object-cover" :class="assetImageClass" @error="onAssetImageError" loading="lazy" />
            </button>
            <div class="p-3 space-y-2">
              <p class="text-xs font-medium text-gray-800 truncate">{{ asset.name }}</p>
              <p class="text-[11px] text-gray-500">{{ formatBytes(asset.size) }}</p>
              <div class="flex items-center gap-1">
                <BaseButton size="sm" variant="secondary" @click="copyUrl(asset.url)">
                  <Copy class="w-3.5 h-3.5" />
                </BaseButton>
                <BaseButton v-if="authStore.hasPermission('media.manage')" size="sm" variant="secondary" @click="openRenameFileModal(asset)">
                  <Pencil class="w-3.5 h-3.5" />
                </BaseButton>
                <BaseButton size="sm" variant="secondary" @click="selectAsset(asset)">
                  Pilih
                </BaseButton>
                <BaseButton v-if="authStore.hasPermission('media.manage')" size="sm" variant="ghost" @click="removeAsset(asset.path)">
                  <Trash2 class="w-3.5 h-3.5 text-red-500" />
                </BaseButton>
              </div>
            </div>
          </div>
        </div>

        <BaseCard v-if="selectedAsset" class="mt-4 border border-primary-100 bg-primary-50/30">
          <div class="flex flex-col md:flex-row gap-4">
            <img :src="selectedAsset.url || coverFallback" :alt="selectedAsset.name" class="w-full md:w-56 h-44 object-cover rounded-lg border border-gray-200" @error="onAssetImageError" />
            <div class="flex-1 space-y-2">
              <h3 class="font-semibold text-gray-900 break-all">{{ selectedAsset.name }}</h3>
              <p class="text-xs text-gray-500 break-all">{{ selectedAsset.path }}</p>
              <div class="flex flex-wrap gap-2 text-xs text-gray-600">
                <BaseBadge variant="default">{{ selectedAsset.mime_type || 'unknown' }}</BaseBadge>
                <BaseBadge variant="default">{{ formatBytes(selectedAsset.size) }}</BaseBadge>
              </div>
              <div class="flex flex-wrap gap-2 pt-2">
                <BaseButton size="sm" variant="secondary" @click="copyUrl(selectedAsset.url)">
                  <Copy class="w-3.5 h-3.5" />
                  Copy URL
                </BaseButton>
                <BaseButton v-if="authStore.hasPermission('media.manage')" size="sm" variant="secondary" @click="openRenameFileModal(selectedAsset)">
                  <Pencil class="w-3.5 h-3.5" />
                  Rename
                </BaseButton>
                <BaseButton v-if="authStore.hasPermission('media.manage')" size="sm" variant="ghost" @click="removeAsset(selectedAsset.path)">
                  <Trash2 class="w-3.5 h-3.5 text-red-500" />
                  Hapus
                </BaseButton>
                <BaseButton v-if="bookQueryId > 0" size="sm" @click="useAsBookCover">
                  <CheckCircle2 class="w-3.5 h-3.5" />
                  Pakai Sebagai Cover
                </BaseButton>
              </div>
            </div>
          </div>
        </BaseCard>

        <div v-if="assets.length === 0 && !loadingAssets" class="text-center py-10 text-gray-500">Belum ada file di folder ini.</div>

        <div v-if="totalPages > 1" class="flex items-center justify-between mt-4 pt-4 border-t">
          <span class="text-sm text-gray-500">Halaman {{ currentPage }} / {{ totalPages }}</span>
          <div class="flex gap-2">
            <BaseButton variant="secondary" size="sm" :disabled="currentPage === 1" @click="currentPage--; loadAssets()">Sebelumnya</BaseButton>
            <BaseButton variant="secondary" size="sm" :disabled="currentPage === totalPages" @click="currentPage++; loadAssets()">Selanjutnya</BaseButton>
          </div>
        </div>
      </BaseCard>
    </div>

    <BaseCard>
      <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 items-end">
        <div class="lg:col-span-2">
          <BaseSelect v-model="targetFolder" label="Pindahkan aset terpilih ke folder" :options="folderOptions" />
        </div>
        <div class="flex gap-2">
          <BaseButton v-if="authStore.hasPermission('media.manage')" variant="secondary" :disabled="!selectedAssetPath || !targetFolder" @click="moveAsset">
            <MoveRight class="w-4 h-4" />
            Pindahkan
          </BaseButton>
          <BaseButton v-if="bookQueryId > 0" :disabled="!selectedAssetUrl" @click="useAsBookCover">
            <CheckCircle2 class="w-4 h-4" />
            Pakai untuk Buku #{{ bookQueryId }}
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <BaseModal :is-open="isRenameModalOpen" :title="renameType === 'folder' ? 'Rename Folder' : 'Rename File'" @close="isRenameModalOpen = false">
      <div class="space-y-4">
        <div class="text-sm text-gray-500 break-all">{{ renameTargetPath }}</div>
        <BaseInput v-model="renameInput" label="Nama Baru" placeholder="Masukkan nama baru" @keydown.enter.prevent="submitRename" />
      </div>
      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="isRenameModalOpen = false">Batal</BaseButton>
          <BaseButton @click="submitRename">Simpan</BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
