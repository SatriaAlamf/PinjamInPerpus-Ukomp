<script setup lang="ts">
import CopySubNav from '@/components/copies/CopySubNav.vue'
import { onMounted, ref, watch } from 'vue'
import { copyService } from '@/services'
import type { CopyActivityEvent } from '@/services/copyService'
import { BaseButton, BaseCard, BaseSelect, SearchInput } from '@/components/common'
import { Activity, RefreshCw } from 'lucide-vue-next'

const events = ref<CopyActivityEvent[]>([])
const searchQuery = ref('')
const eventFilter = ref('')
const isLoading = ref(false)
const error = ref('')

const currentPage = ref(1)
const totalPages = ref(1)
const totalItems = ref(0)

// U-36: nilai filter kini sama dengan event_type di backend (CopyEventType).
// Nilai lama (created/checkin/reported_lost/dst.) tidak pernah ada di DB.
const eventOptions = [
  { value: '', label: 'Semua event' },
  { value: 'registered', label: 'Dibuat' },
  { value: 'loaned', label: 'Checkout' },
  { value: 'returned', label: 'Check-in' },
  { value: 'renewed', label: 'Diperpanjang' },
  { value: 'condition_changed', label: 'Kondisi berubah' },
  { value: 'location_changed', label: 'Lokasi berubah' },
  { value: 'maintenance_opened', label: 'Pemeliharaan dibuka' },
  { value: 'maintenance_approved', label: 'Pemeliharaan disetujui' },
  { value: 'maintenance_rejected', label: 'Pemeliharaan ditolak' },
  { value: 'maintenance_completed', label: 'Pemeliharaan selesai' },
  { value: 'marked_lost', label: 'Dilaporkan hilang' },
  { value: 'found', label: 'Ditemukan kembali' },
  { value: 'inspected', label: 'Diperiksa (opname)' },
  { value: 'qr_printed', label: 'QR dicetak' },
  { value: 'qr_reprinted', label: 'QR dicetak ulang' },
  { value: 'retired', label: 'Dikeluarkan (retire)' }
]

const fetchEvents = async () => {
  isLoading.value = true
  error.value = ''

  try {
    const response = await copyService.getCopyActivity({
      q: searchQuery.value || undefined,
      event_type: eventFilter.value || undefined,
      page: currentPage.value,
      per_page: 30
    })

    if (response.success) {
      events.value = response.data
      totalPages.value = response.pagination?.last_page || 1
      totalItems.value = response.pagination?.total || 0
    }
  } catch (err) {
    console.error('Error fetching copy activity:', err)
    error.value = 'Gagal memuat aktivitas eksemplar.'
  } finally {
    isLoading.value = false
  }
}

onMounted(fetchEvents)
watch([searchQuery, eventFilter], () => {
  currentPage.value = 1
  fetchEvents()
})

const labelFor = (type: string) =>
  ({
    created: 'Dibuat',
    label_printed: 'Label dicetak',
    label_verified: 'Label diverifikasi',
    label_reprinted: 'Label dicetak ulang',
    checkout: 'Checkout',
    checkin: 'Check-in',
    condition_changed: 'Kondisi berubah',
    maintenance_opened: 'Pemeliharaan dibuka',
    maintenance_updated: 'Pemeliharaan diperbarui',
    maintenance_completed: 'Pemeliharaan selesai',
    reported_lost: 'Dilaporkan hilang',
    found_resolved: 'Ditemukan kembali',
    retired: 'Retire',
    loan_extended: 'Perpanjangan',
    return_corrected: 'Koreksi pengembalian'
  })[type] ?? type

const toneFor = (type: string) =>
  type.includes('lost') || type === 'retired'
    ? 'text-red-600'
    : type.includes('maintenance')
      ? 'text-amber-600'
      : type === 'checkout' || type === 'checkin'
        ? 'text-blue-600'
        : 'text-gray-600'

const formatTime = (value: string) =>
  new Date(value).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
</script>

<template>
  <div class="space-y-6">
    <CopySubNav />
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Aktivitas Eksemplar</h1>
        <p class="text-gray-500">Jejak audit seluruh perubahan salinan ({{ totalItems }})</p>
      </div>
      <BaseButton variant="ghost" :disabled="isLoading" @click="fetchEvents">
        <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
      </BaseButton>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">{{ error }}</div>

    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari kode eksemplar atau judul..." />
        </div>
        <div class="sm:w-56">
          <BaseSelect v-model="eventFilter" :options="eventOptions" />
        </div>
      </div>
    </BaseCard>

    <BaseCard :no-padding="true">
      <div v-if="isLoading" class="py-12 text-center text-gray-500">Memuat…</div>
      <div v-else-if="events.length === 0" class="py-12 text-center text-gray-500">
        <Activity class="w-10 h-10 text-gray-300 mx-auto mb-3" />
        Belum ada aktivitas.
      </div>
      <ul v-else class="divide-y divide-gray-100">
        <li v-for="event in events" :key="event.id" class="px-4 py-3 flex flex-col sm:flex-row sm:items-center gap-2">
          <div class="sm:w-56 shrink-0">
            <p class="font-mono text-xs text-gray-900">{{ event.book_copy?.copy_code ?? '—' }}</p>
            <p class="text-xs text-gray-500 line-clamp-1">{{ event.book_copy?.book?.title ?? '' }}</p>
          </div>
          <div class="flex-1">
            <span class="text-sm font-medium" :class="toneFor(event.event_type)">{{ labelFor(event.event_type) }}</span>
            <span v-if="event.from_status && event.to_status" class="text-xs text-gray-500 ml-2">
              {{ event.from_status }} → {{ event.to_status }}
            </span>
            <p v-if="event.reason" class="text-xs text-gray-500 mt-0.5 line-clamp-1">{{ event.reason }}</p>
          </div>
          <div class="sm:text-right shrink-0">
            <p class="text-xs text-gray-500">{{ event.actor?.name ?? 'sistem' }}</p>
            <p class="text-xs text-gray-400">{{ formatTime(event.created_at) }}</p>
          </div>
        </li>
      </ul>

      <div v-if="totalPages > 1" class="flex items-center justify-between p-4 border-t">
        <p class="text-sm text-gray-500">Halaman {{ currentPage }} dari {{ totalPages }}</p>
        <div class="flex gap-2">
          <BaseButton variant="secondary" size="sm" :disabled="currentPage === 1" @click="currentPage--; fetchEvents()">
            Sebelumnya
          </BaseButton>
          <BaseButton variant="secondary" size="sm" :disabled="currentPage === totalPages" @click="currentPage++; fetchEvents()">
            Berikutnya
          </BaseButton>
        </div>
      </div>
    </BaseCard>
  </div>
</template>
