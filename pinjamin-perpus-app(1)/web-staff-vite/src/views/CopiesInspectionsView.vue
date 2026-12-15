<script setup lang="ts">
import CopySubNav from '@/components/copies/CopySubNav.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { copyService } from '@/services'
import type { InspectionSession, Location } from '@/services/copyService'
import { BaseButton, BaseCard, BaseInput, BaseModal, BaseSelect, SearchInput } from '@/components/common'
import { useAuthStore } from '@/stores/auth'
import { ClipboardList, Plus, RefreshCw } from 'lucide-vue-next'

const router = useRouter()
const authStore = useAuthStore()

const sessions = ref<InspectionSession[]>([])
const locations = ref<Location[]>([])
const searchQuery = ref('')
const isLoading = ref(false)
const error = ref('')
const notice = ref('')

const currentPage = ref(1)
const totalPages = ref(1)
const totalItems = ref(0)
const perPage = ref(20)

const createOpen = ref(false)
const isSaving = ref(false)
const form = ref({
  name: '',
  // Blueprint §11.1: cakupan hanya seluruh koleksi atau per rak.
  scope_type: 'all' as 'all' | 'rack',
  scope_location_id: '' as string | number,
  scheduled_date: new Date().toISOString().slice(0, 10),
  notes: ''
})

const scopeOptions = [
  { value: 'all', label: 'Seluruh koleksi' },
  { value: 'rack', label: 'Per rak tertentu' }
]

const locationOptions = computed(() => [
  { value: '', label: 'Pilih lokasi' },
  ...locations.value.map(location => ({ value: location.id, label: `${location.code} — ${location.name}` }))
])

const canManage = computed(() => authStore.hasPermission('copies.inspection.manage'))
const canRun = computed(() => authStore.hasPermission('copies.inspection.run'))

const fetchSessions = async () => {
  isLoading.value = true
  error.value = ''

  try {
    const response = await copyService.getInspectionSessions({
      page: currentPage.value,
      per_page: perPage.value
    })

    if (response.success) {
      sessions.value = response.data
      totalPages.value = response.pagination?.last_page || 1
      totalItems.value = response.pagination?.total || 0
    }
  } catch (err) {
    console.error('Error fetching inspection sessions:', err)
    error.value = 'Gagal memuat sesi pemeriksaan'
  } finally {
    isLoading.value = false
  }
}

const fetchOptions = async () => {
  try {
    const loc = await copyService.getLocations()
    if (loc.success) locations.value = loc.data
  } catch (err) {
    console.error('Error fetching options:', err)
  }
}

onMounted(() => {
  fetchSessions()
  fetchOptions()
})

watch(searchQuery, () => {
  const term = searchQuery.value.toLowerCase()
  if (!term) {
    fetchSessions()
  }
})

const filteredSessions = computed(() => {
  const term = searchQuery.value.trim().toLowerCase()
  if (!term) return sessions.value
  return sessions.value.filter(
    session => session.code.toLowerCase().includes(term) || session.name.toLowerCase().includes(term)
  )
})

const openCreate = () => {
  createOpen.value = true
  form.value = {
    name: '',
    scope_type: 'all',
    scope_location_id: '',
    scheduled_date: new Date().toISOString().slice(0, 10),
    notes: ''
  }
  error.value = ''
}

const submitCreate = async () => {
  if (!form.value.name.trim()) {
    error.value = 'Nama sesi wajib diisi.'
    return
  }

  // Blueprint §11.1: sesi per rak wajib memilih rak.
  if (form.value.scope_type === 'rack' && !form.value.scope_location_id) {
    error.value = 'Pilih rak yang diperiksa.'
    return
  }

  isSaving.value = true
  error.value = ''

  try {
    const response = await copyService.createInspectionSession({
      name: form.value.name.trim(),
      scope_type: form.value.scope_type,
      scope_location_id: form.value.scope_type === 'rack' ? Number(form.value.scope_location_id) : null,
      scheduled_date: form.value.scheduled_date || null,
      notes: form.value.notes || null
    })

    if (response.success) {
      createOpen.value = false
      notice.value = `Sesi ${response.data.code} dibuat.`
      fetchSessions()
    }
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal membuat sesi.'
  } finally {
    isSaving.value = false
  }
}

const statusVariant = (status: string) =>
  status === 'completed'
    ? 'success'
    : status === 'completed_with_gaps'
      ? 'warning'
      : status === 'in_progress'
        ? 'info'
        : status === 'cancelled'
          ? 'danger'
          : 'default'

const statusLabel = (status: string) =>
  ({
    draft: 'Draft',
    scheduled: 'Terjadwal',
    in_progress: 'Berjalan',
    completed: 'Selesai',
    completed_with_gaps: 'Selesai (ada selisih)',
    cancelled: 'Dibatalkan'
  })[status] ?? status

const scopeLabel = (session: InspectionSession) =>
  session.scope_type === 'rack' || session.scope_type === 'location'
    ? `Rak ${session.location?.code ?? '-'}`
    : session.scope_type === 'category'
      ? `Kategori ${session.category?.name ?? '-'} (lama)`
      : session.scope_type === 'custom'
        ? 'Manual (lama)'
        : 'Seluruh koleksi'

const openSession = (session: InspectionSession) => router.push(`/copies/inspections/${session.id}`)

const formatDate = (value?: string | null) => (value ? new Date(value).toLocaleDateString('id-ID') : '—')
</script>

<template>
  <div class="space-y-6">
    <CopySubNav />
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Pemeriksaan Koleksi</h1>
        <p class="text-gray-500">Stock opname per rak/kategori — tidak mengubah status sirkulasi ({{ totalItems }} sesi)</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" :disabled="isLoading" @click="fetchSessions">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton v-if="canManage" @click="openCreate">
          <Plus class="w-4 h-4" /> Buat Sesi
        </BaseButton>
      </div>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 flex items-center justify-between">
      <span>{{ error }}</span>
      <button class="text-red-400 hover:text-red-600" @click="error = ''">&times;</button>
    </div>
    <div v-if="notice" class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 flex items-center justify-between">
      <span>{{ notice }}</span>
      <button class="text-green-500 hover:text-green-700" @click="notice = ''">&times;</button>
    </div>

    <BaseCard>
      <SearchInput v-model="searchQuery" placeholder="Cari kode atau nama sesi..." />
    </BaseCard>

    <BaseCard :no-padding="true">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
          <thead class="bg-gray-50">
            <tr>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Kode</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Nama</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Cakupan</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Jadwal</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Unit</th>
              <th class="px-4 py-3"></th>
            </tr>
          </thead>
          <tbody class="bg-white divide-y divide-gray-100">
            <tr v-if="isLoading">
              <td colspan="7" class="px-4 py-10 text-center text-gray-500">Memuat…</td>
            </tr>
            <tr v-else-if="filteredSessions.length === 0">
              <td colspan="7" class="px-4 py-10 text-center text-gray-500">
                <ClipboardList class="w-10 h-10 text-gray-300 mx-auto mb-3" />
                Belum ada sesi pemeriksaan.
              </td>
            </tr>
            <tr v-for="session in filteredSessions" v-else :key="session.id" class="hover:bg-gray-50">
              <td class="px-4 py-3 font-mono text-sm text-gray-900">{{ session.code }}</td>
              <td class="px-4 py-3 text-sm text-gray-900">{{ session.name }}</td>
              <td class="px-4 py-3 text-sm text-gray-600">{{ scopeLabel(session) }}</td>
              <td class="px-4 py-3 text-sm text-gray-600">{{ formatDate(session.scheduled_date) }}</td>
              <td class="px-4 py-3">
                <span
                  class="inline-flex px-2 py-0.5 rounded-full text-xs font-medium"
                  :class="{
                    'bg-green-100 text-green-700': session.status === 'completed',
                    'bg-amber-100 text-amber-700': session.status === 'completed_with_gaps',
                    'bg-blue-100 text-blue-700': session.status === 'in_progress',
                    'bg-red-100 text-red-700': session.status === 'cancelled',
                    'bg-gray-100 text-gray-700': session.status === 'draft' || session.status === 'scheduled'
                  }"
                >
                  {{ statusLabel(session.status) }}
                </span>
              </td>
              <td class="px-4 py-3 text-sm text-gray-600">{{ session.inspections_count ?? 0 }}</td>
              <td class="px-4 py-3 text-right">
                <BaseButton size="sm" variant="ghost" @click="openSession(session)">
                  {{ canRun ? 'Jalankan' : 'Detail' }}
                </BaseButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="totalPages > 1" class="flex items-center justify-between p-4 border-t">
        <p class="text-sm text-gray-500">Halaman {{ currentPage }} dari {{ totalPages }}</p>
        <div class="flex gap-2">
          <BaseButton variant="secondary" size="sm" :disabled="currentPage === 1" @click="currentPage--; fetchSessions()">
            Sebelumnya
          </BaseButton>
          <BaseButton variant="secondary" size="sm" :disabled="currentPage === totalPages" @click="currentPage++; fetchSessions()">
            Berikutnya
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <BaseModal :is-open="createOpen" title="Buat Sesi Pemeriksaan" size="md" @close="createOpen = false">
      <div class="space-y-4">
        <BaseInput v-model="form.name" label="Nama sesi" placeholder="Opname Rak A — Januari" required />
        <BaseSelect v-model="form.scope_type" label="Cakupan" :options="scopeOptions" />
        <BaseSelect
          v-if="form.scope_type === 'rack'"
          v-model="form.scope_location_id"
          label="Rak yang diperiksa"
          :options="locationOptions"
        />
        <BaseInput v-model="form.scheduled_date" type="date" label="Tanggal rencana" />
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
          <textarea
            v-model="form.notes"
            rows="2"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
          ></textarea>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="createOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="submitCreate">Buat Sesi</BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
