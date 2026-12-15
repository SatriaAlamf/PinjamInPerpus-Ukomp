<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { copyService } from '@/services'
import type { CopyLocation, LocationPayload } from '@/services'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, BaseSelect, SearchInput, ConfirmDialog } from '@/components/common'
import { Plus, Edit, RefreshCw, MapPin, Library, BookX, Power } from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()
const canManage = computed(() => authStore.hasPermission('copies.location.manage'))

// State
const locations = ref<CopyLocation[]>([])
const searchQuery = ref('')
const statusFilter = ref<'active' | 'inactive' | 'all'>('active')
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref('')
const formError = ref('')
const fieldErrors = ref<Record<string, string>>({})
const successMessage = ref('')

const isFormModalOpen = ref(false)
const editingLocation = ref<CopyLocation | null>(null)
const isToggleDialogOpen = ref(false)
const toggleTarget = ref<CopyLocation | null>(null)

const formData = ref({
  code: '',
  name: '',
  parent_id: '' as string | number,
  floor: '',
  zone: '',
  shelf: '',
  description: '',
  is_active: true
})

const resetForm = () => {
  formData.value = { code: '', name: '', parent_id: '', floor: '', zone: '', shelf: '', description: '', is_active: true }
  fieldErrors.value = {}
  formError.value = ''
}

const fetchLocations = async () => {
  isLoading.value = true
  error.value = ''

  try {
    // Rak nonaktif hanya bisa diambil oleh pemegang permission kelola rak.
    const response = await copyService.getLocations(canManage.value)
    if (response.success) {
      locations.value = response.data
    }
  } catch (err: any) {
    console.error('Error fetching locations:', err)
    error.value = err.response?.data?.message || 'Gagal memuat data rak'
  } finally {
    isLoading.value = false
  }
}

onMounted(fetchLocations)

// Computed
const filteredLocations = computed(() => {
  let rows = locations.value

  if (statusFilter.value === 'active') rows = rows.filter(l => l.is_active)
  if (statusFilter.value === 'inactive') rows = rows.filter(l => !l.is_active)

  const query = searchQuery.value.trim().toLowerCase()
  if (!query) return rows

  return rows.filter(l =>
    [l.code, l.name, l.floor, l.zone, l.shelf, l.description]
      .filter(Boolean)
      .some(value => String(value).toLowerCase().includes(query))
  )
})

const activeCount = computed(() => locations.value.filter(l => l.is_active).length)
const inactiveCount = computed(() => locations.value.filter(l => !l.is_active).length)
const placedCopies = computed(() => locations.value.reduce((sum, l) => sum + (l.copies_count || 0), 0))
const emptyCount = computed(() => locations.value.filter(l => l.is_active && (l.copies_count || 0) === 0).length)

const statusOptions = [
  { value: 'active', label: 'Rak aktif' },
  { value: 'inactive', label: 'Rak nonaktif' },
  { value: 'all', label: 'Semua rak' }
]

const parentOptions = computed<{ value: string | number; label: string }[]>(() => {
  const options: { value: string | number; label: string }[] = [{ value: '', label: '— Tanpa induk —' }]
  return options.concat(
    locations.value
      .filter(l => l.is_active && l.id !== editingLocation.value?.id)
      .map(l => ({ value: l.id, label: `${l.code} — ${l.name}` }))
  )
})

const columns = [
  { key: 'code', label: 'Kode', sortable: true, width: '120px' },
  { key: 'name', label: 'Nama Rak', sortable: true },
  { key: 'position', label: 'Posisi' },
  { key: 'copies', label: 'Eksemplar', sortable: true, width: '120px' },
  { key: 'status', label: 'Status', width: '110px' },
  { key: 'actions', label: 'Aksi', width: '110px' }
]

const positionLabel = (row: CopyLocation) => {
  const parts = [
    row.floor ? `Lt. ${row.floor}` : '',
    row.zone ? `Zona ${row.zone}` : '',
    row.shelf ? `Rak ${row.shelf}` : ''
  ].filter(Boolean)
  return parts.length ? parts.join(' · ') : '-'
}

// Actions
const openCreateModal = () => {
  editingLocation.value = null
  resetForm()
  isFormModalOpen.value = true
}

const openEditModal = (location: CopyLocation) => {
  editingLocation.value = location
  resetForm()
  formData.value = {
    code: location.code,
    name: location.name,
    parent_id: location.parent_id ?? '',
    floor: location.floor ?? '',
    zone: location.zone ?? '',
    shelf: location.shelf ?? '',
    description: location.description ?? '',
    is_active: location.is_active
  }
  isFormModalOpen.value = true
}

const buildPayload = (): LocationPayload => ({
  code: formData.value.code.trim(),
  name: formData.value.name.trim(),
  parent_id: formData.value.parent_id === '' ? null : Number(formData.value.parent_id),
  floor: formData.value.floor.trim() || null,
  zone: formData.value.zone.trim() || null,
  shelf: formData.value.shelf.trim() || null,
  description: formData.value.description.trim() || null,
  is_active: formData.value.is_active
})

const handleSubmit = async () => {
  isSaving.value = true
  formError.value = ''
  fieldErrors.value = {}

  try {
    if (editingLocation.value) {
      await copyService.updateLocation(editingLocation.value.id, buildPayload())
      successMessage.value = `Rak ${formData.value.code} diperbarui`
    } else {
      await copyService.createLocation(buildPayload())
      successMessage.value = `Rak ${formData.value.code} ditambahkan`
    }

    isFormModalOpen.value = false
    await fetchLocations()
    setTimeout(() => { successMessage.value = '' }, 3000)
  } catch (err: any) {
    const validation = err.response?.data?.errors as Record<string, string[]> | undefined
    if (validation) {
      fieldErrors.value = Object.fromEntries(
        Object.entries(validation).map(([key, messages]) => [key, messages[0]])
      )
      formError.value = 'Periksa kembali isian yang ditandai merah.'
    } else {
      formError.value = err.response?.data?.message || 'Gagal menyimpan rak'
    }
  } finally {
    isSaving.value = false
  }
}

const openToggleDialog = (location: CopyLocation) => {
  toggleTarget.value = location
  isToggleDialogOpen.value = true
}

const handleToggleActive = async () => {
  if (!toggleTarget.value) return
  isSaving.value = true

  const target = toggleTarget.value
  try {
    await copyService.updateLocation(target.id, {
      code: target.code,
      name: target.name,
      parent_id: target.parent_id ?? null,
      floor: target.floor ?? null,
      zone: target.zone ?? null,
      shelf: target.shelf ?? null,
      description: target.description ?? null,
      is_active: !target.is_active
    })
    successMessage.value = `Rak ${target.code} ${target.is_active ? 'dinonaktifkan' : 'diaktifkan'}`
    isToggleDialogOpen.value = false
    toggleTarget.value = null
    await fetchLocations()
    setTimeout(() => { successMessage.value = '' }, 3000)
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal mengubah status rak'
  } finally {
    isSaving.value = false
  }
}
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Rak &amp; Lokasi</h1>
        <p class="text-gray-500">Kelola rak penyimpanan koleksi dan tempatkan eksemplar</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" :disabled="isLoading" @click="fetchLocations">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton v-if="canManage" @click="openCreateModal">
          <Plus class="w-4 h-4 mr-2" />
          Tambah Rak
        </BaseButton>
      </div>
    </div>

    <!-- Alerts -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">{{ error }}</div>
    <div v-if="successMessage" class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700">
      {{ successMessage }}
    </div>

    <!-- Stats -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <BaseCard class="!p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-primary-100 rounded-xl">
            <MapPin class="w-6 h-6 text-primary-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Rak Aktif</p>
            <p class="text-2xl font-bold text-gray-900">{{ activeCount }}</p>
          </div>
        </div>
      </BaseCard>
      <BaseCard class="!p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-blue-100 rounded-xl">
            <Library class="w-6 h-6 text-blue-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Eksemplar Ditempatkan</p>
            <p class="text-2xl font-bold text-gray-900">{{ placedCopies }}</p>
          </div>
        </div>
      </BaseCard>
      <BaseCard class="!p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-amber-100 rounded-xl">
            <BookX class="w-6 h-6 text-amber-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Rak Kosong</p>
            <p class="text-2xl font-bold text-gray-900">{{ emptyCount }}</p>
          </div>
        </div>
      </BaseCard>
    </div>

    <!-- Table -->
    <BaseCard title="Daftar Rak">
      <template #header>
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
          <div>
            <h3 class="text-lg font-semibold text-gray-900">Daftar Rak</h3>
            <p class="text-sm text-gray-500 mt-0.5">Kode rak dipakai pada label &amp; stock opname</p>
          </div>
          <div class="flex flex-col sm:flex-row gap-2 sm:items-center">
            <SearchInput v-model="searchQuery" placeholder="Cari kode / nama rak..." class="sm:w-64" />
            <BaseSelect
              v-if="canManage"
              v-model="statusFilter"
              :options="statusOptions"
              class="sm:w-40"
            />
          </div>
        </div>
      </template>

      <DataTable
        :columns="columns"
        :data="filteredLocations"
        :loading="isLoading"
        empty-message="Belum ada rak. Tambahkan rak pertama Anda."
      >
        <template #code="{ row }">
          <span class="font-mono text-sm font-medium text-gray-900">{{ row.code }}</span>
        </template>

        <template #name="{ row }">
          <div>
            <p class="font-medium text-gray-900">{{ row.name }}</p>
            <p v-if="row.description" class="text-xs text-gray-400 line-clamp-1">{{ row.description }}</p>
          </div>
        </template>

        <template #position="{ row }">
          <span class="text-sm text-gray-600">{{ positionLabel(row) }}</span>
        </template>

        <template #copies="{ row }">
          <BaseBadge :variant="(row.copies_count || 0) > 0 ? 'success' : 'default'">
            {{ row.copies_count || 0 }} eksemplar
          </BaseBadge>
        </template>

        <template #status="{ row }">
          <BaseBadge :variant="row.is_active ? 'success' : 'danger'">
            {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
          </BaseBadge>
        </template>

        <template #actions="{ row }">
          <div v-if="canManage" class="flex items-center gap-1">
            <button
              class="p-2 text-gray-400 hover:text-primary-600 hover:bg-primary-50 rounded-lg transition-colors"
              title="Edit rak"
              @click="openEditModal(row)"
            >
              <Edit class="w-4 h-4" />
            </button>
            <button
              class="p-2 text-gray-400 hover:text-amber-600 hover:bg-amber-50 rounded-lg transition-colors"
              :title="row.is_active ? 'Nonaktifkan rak' : 'Aktifkan rak'"
              @click="openToggleDialog(row)"
            >
              <Power class="w-4 h-4" />
            </button>
          </div>
          <span v-else class="text-xs text-gray-400">Hanya lihat</span>
        </template>
      </DataTable>

      <template #footer>
        <p class="text-sm text-gray-500">
          {{ inactiveCount }} rak nonaktif tidak muncul di dropdown registrasi eksemplar.
        </p>
      </template>
    </BaseCard>

    <!-- Form Modal -->
    <BaseModal
      :is-open="isFormModalOpen"
      :title="editingLocation ? `Edit Rak — ${editingLocation.code}` : 'Tambah Rak Baru'"
      size="lg"
      @close="isFormModalOpen = false"
    >
      <form class="space-y-4" @submit.prevent="handleSubmit">
        <div v-if="formError" class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600">
          {{ formError }}
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <BaseInput
            v-model="formData.code"
            label="Kode Rak"
            placeholder="Contoh: A-01"
            required
            :error="fieldErrors.code"
          />
          <BaseInput
            v-model="formData.name"
            label="Nama Rak"
            placeholder="Contoh: Rak A Lantai 1"
            required
            :error="fieldErrors.name"
          />
        </div>

        <BaseSelect
          v-model="formData.parent_id"
          label="Rak Induk (opsional)"
          :options="parentOptions"
          :error="fieldErrors.parent_id"
        />

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <BaseInput v-model="formData.floor" label="Lantai" placeholder="1" :error="fieldErrors.floor" />
          <BaseInput v-model="formData.zone" label="Zona" placeholder="A" :error="fieldErrors.zone" />
          <BaseInput v-model="formData.shelf" label="Nomor Rak" placeholder="A1" :error="fieldErrors.shelf" />
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Deskripsi</label>
          <textarea
            v-model="formData.description"
            rows="2"
            class="w-full px-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
            placeholder="Keterangan lokasi rak (opsional)"
          ></textarea>
          <p v-if="fieldErrors.description" class="text-sm text-red-500 mt-1">{{ fieldErrors.description }}</p>
        </div>

        <label class="flex items-center gap-2 text-sm text-gray-700">
          <input v-model="formData.is_active" type="checkbox" class="rounded border-gray-300 text-primary-600 focus:ring-primary-500" />
          Rak aktif (muncul di dropdown penempatan eksemplar)
        </label>

        <div class="flex justify-end gap-3 pt-2">
          <BaseButton variant="secondary" @click="isFormModalOpen = false">Batal</BaseButton>
          <BaseButton type="submit" :loading="isSaving">
            {{ editingLocation ? 'Simpan Perubahan' : 'Tambah Rak' }}
          </BaseButton>
        </div>
      </form>
    </BaseModal>

    <!-- Toggle Confirm -->
    <ConfirmDialog
      :is-open="isToggleDialogOpen"
      :title="toggleTarget?.is_active ? 'Nonaktifkan Rak' : 'Aktifkan Rak'"
      :message="toggleTarget?.is_active
        ? `Rak '${toggleTarget?.name}' tidak akan muncul di dropdown registrasi eksemplar. Eksemplar yang sudah ada tetap tercatat.`
        : `Aktifkan kembali rak '${toggleTarget?.name}' agar bisa dipilih saat penempatan eksemplar.`"
      :confirm-text="toggleTarget?.is_active ? 'Nonaktifkan' : 'Aktifkan'"
      :type="toggleTarget?.is_active ? 'danger' : 'info'"
      @confirm="handleToggleActive"
      @cancel="isToggleDialogOpen = false"
    />
  </div>
</template>
