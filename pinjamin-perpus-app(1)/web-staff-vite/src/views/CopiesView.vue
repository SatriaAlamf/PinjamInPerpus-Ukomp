<script setup lang="ts">
/**
 * Manajemen Eksemplar — halaman utama (Blueprint v1.0 §6).
 *
 * Menggantikan hub 9 tab: daftar + registrasi + scan + cetak QR + detail
 * berada di satu halaman. Statistik bisa diklik untuk memfilter tabel (§6.2),
 * multi-select untuk cetak QR massal (§8), export CSV (D-Q11), dan kolom
 * informasi "QR tercetak" (D-Q12).
 */
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { copyService } from '@/services'
import type {
  BookCopy,
  CopyCondition,
  CopyEvent,
  CopyFilters,
  CopyStats,
  CopyStatus,
  Location,
  PrintPreviewResult
} from '@/services/copyService'
import {
  COPY_CONDITION_LABELS,
  COPY_STATUS_BADGES,
  COPY_STATUS_LABELS
} from '@/services/copyService'
import { BaseBadge, BaseButton, BaseCard, BaseModal, BaseSelect, DataTable, SearchInput } from '@/components/common'
import { useAuthStore } from '@/stores/auth'
import { Bell, Download, Printer, QrCode, RefreshCw, ShieldCheck } from 'lucide-vue-next'
import CopyScanner from '@/components/copies/CopyScanner.vue'
import CopyQrCode from '@/components/copies/CopyQrCode.vue'
import QrcodeVue from 'qrcode.vue'

const router = useRouter()
const authStore = useAuthStore()
const route = useRoute()

// ---------------------------------------------------------------- state

const copies = ref<BookCopy[]>([])
const stats = ref<CopyStats | null>(null)
const locations = ref<Location[]>([])
const searchQuery = ref('')
const isbnQuery = ref('')
const statusFilter = ref('')
const conditionFilter = ref('')
const locationFilter = ref('')
const createdFrom = ref('')
const createdUntil = ref('')
const isLoading = ref(false)
const isExporting = ref(false)
const error = ref('')

const currentPage = ref(1)
const totalPages = ref(1)
const totalItems = ref(0)
const perPage = ref(15)

const selectedIds = ref<number[]>([])
const detailOpen = ref(false)
const detailLoading = ref(false)
const selected = ref<BookCopy | null>(null)
const history = ref<CopyEvent[]>([])

// Cetak QR (§8)
const printOpen = ref(false)
const printLayout = ref<'80x50' | '50x30'>('80x50')
const printPreview = ref<PrintPreviewResult | null>(null)
const printLoading = ref(false)
const printNotice = ref('')
const printError = ref('')

// Notifikasi staf (dipertahankan — terkait retire/persetujuan)
const notifications = ref<import('@/services/copyService').StaffNotification[]>([])
const unreadCount = ref(0)
const showNotifications = ref(false)

// Blueprint §9.2: scanner inline di header halaman utama (pengganti
// halaman Scan yang dihapus).
const scanOpen = ref(false)
const scanError = ref('')

const handleScanResult = async (code: string) => {
  scanError.value = ''
  try {
    const response = await copyService.lookup(code)
    const result = response.data as { type?: string; copy?: { id: number } | null } | undefined
    if (result?.type === 'copy' && result.copy?.id) {
      router.push(`/copies/${result.copy.id}`)
      return
    }
    scanError.value = 'Kode tidak dikenali sebagai eksemplar.'
  } catch {
    scanError.value = 'Gagal mencari kode eksemplar.'
  }
}

const canCreate = computed(() => authStore.hasPermission('copies.create'))
const canPrint = computed(() => authStore.hasPermission('copies.label.print'))

const statusOptions = [
  { value: '', label: 'Semua Status' },
  ...Object.entries(COPY_STATUS_LABELS).map(([value, label]) => ({ value, label }))
]

const conditionOptions = [
  { value: '', label: 'Semua Kondisi' },
  ...Object.entries(COPY_CONDITION_LABELS).map(([value, label]) => ({ value, label }))
]

const locationOptions = computed(() => [
  { value: '', label: 'Semua Lokasi' },
  ...locations.value.map(location => ({ value: location.id.toString(), label: `${location.code} — ${location.name}` }))
])

const columns = [
  { key: 'copy_code', label: 'Eksemplar', sortable: true },
  { key: 'book', label: 'Buku' },
  { key: 'location', label: 'Rak' },
  { key: 'condition', label: 'Kondisi' },
  { key: 'circulation_status', label: 'Status' },
  { key: 'qr', label: 'QR', width: '64px' },
  { key: 'actions', label: 'Aksi', width: '90px' }
]

// ---------------------------------------------------------------- filter

const bookFilter = ref<number | null>(
  typeof route.query.book_id === 'string' && route.query.book_id ? Number(route.query.book_id) : null
)
const bookFilterLabel = computed(() => copies.value[0]?.book?.title ?? (bookFilter.value ? `Judul #${bookFilter.value}` : ''))
const clearBookFilter = () => {
  bookFilter.value = null
  router.replace({ path: '/copies' })
  currentPage.value = 1
  fetchCopies()
}

const currentFilters = computed<CopyFilters>(() => ({
  q: searchQuery.value || undefined,
  isbn: isbnQuery.value || undefined,
  status: statusFilter.value || undefined,
  condition: conditionFilter.value || undefined,
  location_id: locationFilter.value ? Number(locationFilter.value) : undefined,
  book_id: bookFilter.value ?? undefined,
  created_from: createdFrom.value || undefined,
  created_until: createdUntil.value || undefined,
  page: currentPage.value,
  per_page: perPage.value
}))

/** Kartu statistik dapat diklik untuk memfilter (§6.2). */
const applyStatFilter = (key: 'all' | 'available' | 'on_loan' | 'attention') => {
  statusFilter.value = key === 'all' || key === 'attention' ? '' : key
  currentPage.value = 1
  fetchCopies()
}

const isStatActive = (key: 'all' | 'available' | 'on_loan' | 'attention') =>
  key === 'all'
    ? statusFilter.value === ''
    : key === 'attention'
      ? false
      : statusFilter.value === key

const fetchCopies = async () => {
  isLoading.value = true
  error.value = ''
  selectedIds.value = selectedIds.value.filter(id => copies.value.some(c => c.id === id))

  try {
    const response = await copyService.getCopies(currentFilters.value)
    if (response.success) {
      copies.value = response.data
      totalPages.value = response.pagination?.last_page || 1
      totalItems.value = response.pagination?.total || 0
    }
  } catch (err) {
    console.error('Error fetching copies:', err)
    error.value = 'Gagal memuat daftar eksemplar'
  } finally {
    isLoading.value = false
  }
}

const fetchStats = async () => {
  try {
    const response = await copyService.getStatistics()
    if (response.success) stats.value = response.data
  } catch (err) {
    console.error('Error fetching copy statistics:', err)
  }
}

const fetchLocations = async () => {
  try {
    const response = await copyService.getLocations()
    if (response.success) locations.value = response.data
  } catch (err) {
    console.error('Error fetching locations:', err)
  }
}

watch([searchQuery, isbnQuery, statusFilter, conditionFilter, locationFilter, createdFrom, createdUntil], () => {
  currentPage.value = 1
  fetchCopies()
})

const exportCsv = () => {
  isExporting.value = true
  try {
    window.open(copyService.exportUrl({ ...currentFilters.value, page: undefined }), '_blank')
  } finally {
    setTimeout(() => { isExporting.value = false }, 500)
  }
}

// ---------------------------------------------------------------- detail

const openDetail = async (copy: BookCopy) => {
  detailOpen.value = true
  detailLoading.value = true
  selected.value = copy
  history.value = []

  try {
    const [detail, events] = await Promise.all([
      copyService.getCopy(copy.id),
      copyService.getHistory(copy.id, 1, 20)
    ])
    if (detail.success) selected.value = detail.data
    if (events.success) history.value = events.data
  } catch (err) {
    console.error('Error fetching copy detail:', err)
  } finally {
    detailLoading.value = false
  }
}

// ---------------------------------------------------------------- cetak QR

const openPrint = async () => {
  if (selectedIds.value.length === 0) return
  printOpen.value = true
  printNotice.value = ''
  printError.value = ''
  await loadPrintPreview()
}

const loadPrintPreview = async () => {
  printLoading.value = true
  printError.value = ''
  try {
    const response = await copyService.previewPrint({ copy_ids: selectedIds.value, layout: printLayout.value })
    if (response.success) printPreview.value = response.data
  } catch (err: any) {
    printError.value = err?.response?.data?.message || 'Gagal menyiapkan pratinjau QR.'
  } finally {
    printLoading.value = false
  }
}

const confirmPrint = async () => {
  printLoading.value = true
  printError.value = ''
  try {
    const response = await copyService.recordPrint({
      copy_ids: selectedIds.value,
      layout: printLayout.value
    })
    if (response.success) {
      const printed = response.data.printed.length
      const reprints = response.data.printed.filter(item => item.reprint).length
      printNotice.value = `${printed} QR dicatat tercetak${reprints ? ` (${reprints} cetak ulang)` : ''}. Tempel stiker pada buku fisik.`
      await loadPrintPreview()
      await fetchCopies()
    }
  } catch (err: any) {
    printError.value = err?.response?.data?.message || 'Gagal mencatat pencetakan.'
  } finally {
    printLoading.value = false
  }
}

const toggleAll = () => {
  const printable = copies.value.filter(copy => copy.circulation_status !== 'retired')
  const allSelected = printable.every(copy => selectedIds.value.includes(copy.id))
  selectedIds.value = allSelected ? [] : printable.map(copy => copy.id)
}

const printSheet = () => window.print()

const toggle = (id: number) => {
  selectedIds.value = selectedIds.value.includes(id)
    ? selectedIds.value.filter(value => value !== id)
    : [...selectedIds.value, id]
}

const allSelected = computed(() => {
  const printable = copies.value.filter(copy => copy.circulation_status !== 'retired')
  return printable.length > 0 && printable.every(copy => selectedIds.value.includes(copy.id))
})

// ---------------------------------------------------------------- notifikasi

const fetchNotifications = async () => {
  try {
    const response = await copyService.getStaffNotifications()
    if (response.success) {
      notifications.value = response.data.notifications
      unreadCount.value = response.data.unread_count
    }
  } catch (err) {
    console.error('Error fetching staff notifications:', err)
  }
}

const toggleNotifications = async () => {
  showNotifications.value = !showNotifications.value
  if (showNotifications.value) await fetchNotifications()
}

const readNotification = async (id: number) => {
  try {
    await copyService.markStaffNotificationRead(id)
    await fetchNotifications()
  } catch (err) {
    console.error('Error marking notification read:', err)
  }
}

const readAllNotifications = async () => {
  try {
    await copyService.markAllStaffNotificationsRead()
    await fetchNotifications()
  } catch (err) {
    console.error('Error marking all notifications read:', err)
  }
}

// ---------------------------------------------------------------- util

const statusBadge = (status: CopyStatus) => COPY_STATUS_BADGES[status] ?? 'default'
const statusLabel = (status: CopyStatus) => COPY_STATUS_LABELS[status] ?? status
const conditionLabel = (condition: CopyCondition) => COPY_CONDITION_LABELS[condition] ?? condition
const formatDate = (value?: string | null) => (value ? new Date(value).toLocaleString('id-ID') : '—')

const attentionCount = computed(() =>
  (stats.value?.by_status.lost ?? 0) + (stats.value?.by_status.maintenance ?? 0)
)

onMounted(() => {
  if (typeof route.query.status === 'string') statusFilter.value = route.query.status
  if (typeof route.query.book_id === 'string' && route.query.book_id) {
    // deep-link dari halaman Buku tetap didukung
    fetchCopies()
  }
  fetchCopies()
  fetchStats()
  fetchLocations()
  fetchNotifications()
})
</script>

<template>
  <div class="space-y-6">
    <!-- Header (§6.1) -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Manajemen Eksemplar</h1>
        <p class="text-gray-500">Kelola seluruh buku fisik: registrasi, QR, lokasi, kondisi, dan status ({{ totalItems }} eksemplar)</p>
      </div>
      <div class="flex flex-wrap gap-2">
        <button
          type="button"
          class="relative px-3 py-2 rounded-lg text-gray-600 hover:bg-gray-100"
          title="Notifikasi staf"
          @click="toggleNotifications"
        >
          <Bell class="w-5 h-5" />
          <span
            v-if="unreadCount > 0"
            class="absolute -top-0.5 -right-0.5 min-w-[18px] h-[18px] px-1 rounded-full bg-red-500 text-white text-[10px] leading-[18px] text-center"
          >
            {{ unreadCount }}
          </span>
        </button>
        <BaseButton variant="ghost" :disabled="isLoading" @click="fetchCopies(); fetchStats()">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton variant="secondary" @click="scanOpen = !scanOpen">
          <QrCode class="w-4 h-4" /> Scan QR
        </BaseButton>
        <BaseButton v-if="canCreate" @click="router.push('/copies/new')">
          Registrasi Eksemplar
        </BaseButton>
      </div>
    </div>

    <!-- Scanner inline (§9.2) -->
    <BaseCard v-if="scanOpen">
      <CopyScanner :error="scanError" @scan="handleScanResult" />
      <p class="mt-2 text-xs text-gray-500">Scan QR eksemplar untuk membuka detail unit.</p>
    </BaseCard>

    <!-- Notifikasi staf -->
    <div v-if="showNotifications" class="bg-white border border-gray-200 rounded-xl p-4 space-y-3">
      <div class="flex items-center justify-between">
        <p class="text-sm font-semibold text-gray-800">Notifikasi Staf</p>
        <button v-if="unreadCount > 0" class="text-xs text-primary-600 underline" @click="readAllNotifications">
          Tandai semua dibaca
        </button>
      </div>
      <p v-if="notifications.length === 0" class="text-sm text-gray-500">Belum ada notifikasi.</p>
      <ul v-else class="divide-y divide-gray-100">
        <li
          v-for="item in notifications"
          :key="item.id"
          class="py-2 flex items-start gap-3 cursor-pointer"
          @click="item.read_at === null ? readNotification(item.id) : undefined"
        >
          <span class="mt-1.5 w-2 h-2 rounded-full shrink-0" :class="item.read_at === null ? 'bg-red-500' : 'bg-gray-300'"></span>
          <div class="min-w-0">
            <p class="text-sm" :class="item.read_at === null ? 'font-semibold text-gray-900' : 'text-gray-700'">{{ item.title }}</p>
            <p class="text-xs text-gray-500">{{ item.message }}</p>
            <p class="text-[11px] text-gray-400 mt-0.5">{{ new Date(item.created_at).toLocaleString('id-ID') }}</p>
          </div>
        </li>
      </ul>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 flex items-center justify-between">
      <span>{{ error }}</span>
      <button class="text-red-400 hover:text-red-600" @click="error = ''">&times;</button>
    </div>

    <!-- Statistik dapat diklik (§6.2) -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <button type="button" class="text-left" @click="applyStatFilter('all')">
        <BaseCard :class="['h-full transition-shadow', isStatActive('all') ? 'ring-2 ring-primary-300' : 'hover:shadow-md']">
          <p class="text-sm text-gray-500">Total Eksemplar</p>
          <p class="text-2xl font-bold text-gray-900">{{ stats?.total ?? '—' }}</p>
          <p class="text-xs text-gray-400">Seluruh unit terdaftar</p>
        </BaseCard>
      </button>
      <button type="button" class="text-left" @click="applyStatFilter('available')">
        <BaseCard :class="['h-full transition-shadow', isStatActive('available') ? 'ring-2 ring-green-300' : 'hover:shadow-md']">
          <p class="text-sm text-gray-500">Tersedia</p>
          <p class="text-2xl font-bold text-green-600">{{ stats?.by_status.available ?? '—' }}</p>
          <p class="text-xs text-gray-400">Siap dipinjam</p>
        </BaseCard>
      </button>
      <button type="button" class="text-left" @click="applyStatFilter('on_loan')">
        <BaseCard :class="['h-full transition-shadow', isStatActive('on_loan') ? 'ring-2 ring-blue-300' : 'hover:shadow-md']">
          <p class="text-sm text-gray-500">Dipinjam</p>
          <p class="text-2xl font-bold text-blue-600">{{ stats?.by_status.on_loan ?? '—' }}</p>
          <p class="text-xs text-gray-400">Sedang pada anggota</p>
        </BaseCard>
      </button>
      <button type="button" class="text-left" @click="applyStatFilter('attention')">
        <BaseCard class="h-full hover:shadow-md">
          <p class="text-sm text-gray-500">Perlu Perhatian</p>
          <p class="text-2xl font-bold text-amber-600">{{ attentionCount }}</p>
          <p class="text-xs text-gray-400">Perawatan dan hilang</p>
        </BaseCard>
      </button>
    </div>

    <!-- Filter (§6.3) -->
    <BaseCard>
      <div v-if="bookFilter" class="mb-3 flex items-center gap-2 p-3 bg-primary-50 border border-primary-100 rounded-lg">
        <span class="text-sm text-primary-700">Menampilkan eksemplar untuk: <strong>{{ bookFilterLabel }}</strong></span>
        <button class="text-xs text-primary-600 underline" @click="clearBookFilter">Tampilkan semua</button>
      </div>
      <div class="flex flex-col lg:flex-row gap-3">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari kode eksemplar, judul, atau penulis..." />
        </div>
        <div class="lg:w-48">
          <input
            v-model="isbnQuery"
            type="text"
            placeholder="ISBN"
            class="w-full px-3 py-2 rounded-lg border border-gray-300 text-sm focus:outline-none focus:ring-2 focus:ring-primary-500"
          />
        </div>
        <div class="lg:w-40"><BaseSelect v-model="statusFilter" :options="statusOptions" /></div>
        <div class="lg:w-40"><BaseSelect v-model="conditionFilter" :options="conditionOptions" /></div>
        <div class="lg:w-48"><BaseSelect v-model="locationFilter" :options="locationOptions" /></div>
      </div>
      <div class="mt-3 flex flex-col sm:flex-row sm:items-end gap-3">
        <div>
          <label class="block text-xs text-gray-500 mb-1">Registrasi dari</label>
          <input v-model="createdFrom" type="date" class="px-3 py-2 rounded-lg border border-gray-300 text-sm" />
        </div>
        <div>
          <label class="block text-xs text-gray-500 mb-1">sampai</label>
          <input v-model="createdUntil" type="date" class="px-3 py-2 rounded-lg border border-gray-300 text-sm" />
        </div>
        <div class="flex-1"></div>
        <label v-if="canPrint" class="flex items-center gap-2 text-sm text-gray-600">
          <input type="checkbox" class="rounded border-gray-300" :checked="allSelected" @change="toggleAll" />
          Pilih semua di halaman
        </label>
        <BaseButton variant="secondary" :loading="isExporting" @click="exportCsv">
          <Download class="w-4 h-4" /> Export CSV
        </BaseButton>
        <BaseButton v-if="canPrint" :disabled="selectedIds.length === 0" @click="openPrint">
          <Printer class="w-4 h-4" /> Cetak QR ({{ selectedIds.length }})
        </BaseButton>
      </div>
    </BaseCard>

    <!-- Tabel (§6.4) -->
    <BaseCard :no-padding="true">
      <div v-if="copies.length === 0 && !isLoading" class="p-10 text-center">
        <QrCode class="w-12 h-12 text-gray-300 mx-auto mb-4" />
        <p class="text-gray-500">Belum ada eksemplar yang cocok</p>
        <p class="text-sm text-gray-400 mt-1">Daftarkan unit baru melalui tombol Registrasi Eksemplar.</p>
      </div>
      <template v-else>
        <DataTable :columns="columns" :data="copies" :loading="isLoading" :per-page="perPage">
          <template #copy_code="{ row }">
            <div class="flex items-start gap-2">
              <input
                v-if="canPrint && row.circulation_status !== 'retired'"
                type="checkbox"
                class="mt-1 rounded border-gray-300"
                :checked="selectedIds.includes(row.id)"
                @change="toggle(row.id)"
                @click.stop
              />
              <div>
                <p class="font-mono text-sm font-medium text-gray-900">{{ row.copy_code }}</p>
                <p class="text-xs text-gray-400">#{{ row.copy_seq }}</p>
                <span
                  v-if="row.has_printed_qr"
                  class="mt-0.5 inline-flex items-center gap-0.5 text-[10px] text-emerald-700"
                  title="QR sudah pernah dicetak"
                >
                  <ShieldCheck class="w-3 h-3" /> QR tercetak
                </span>
                <span v-else class="mt-0.5 inline-block text-[10px] text-gray-400">QR belum dicetak</span>
              </div>
            </div>
          </template>
          <template #book="{ row }">
            <div class="min-w-[180px]">
              <p class="text-sm font-medium text-gray-900 line-clamp-2">{{ row.book?.title ?? '—' }}</p>
              <p class="text-xs text-gray-500">{{ row.book?.author ?? '' }}</p>
            </div>
          </template>
          <template #location="{ row }">
            <span v-if="row.location" class="text-sm text-gray-700">
              {{ row.location.code }}
              <span class="block text-xs text-gray-400">{{ row.location.name }}</span>
            </span>
            <span v-else class="text-xs text-gray-400">Belum ditempatkan</span>
          </template>
          <template #condition="{ row }">
            <span class="text-sm text-gray-700">{{ conditionLabel(row.condition) }}</span>
          </template>
          <template #circulation_status="{ row }">
            <BaseBadge :variant="statusBadge(row.circulation_status)">
              {{ statusLabel(row.circulation_status) }}
            </BaseBadge>
          </template>
          <template #qr="{ row }">
            <button
              type="button"
              class="rounded border border-gray-200 bg-white p-0.5 transition hover:border-emerald-400"
              title="Lihat detail & QR eksemplar"
              @click.stop="openDetail(row)"
            >
              <CopyQrCode
                :copy-id="row.id"
                :copy-code="row.copy_code"
                :ulid="row.ulid"
                :book-id="row.book_id"
                :size="44"
                compact
              />
            </button>
          </template>
          <template #actions="{ row }">
            <BaseButton size="sm" variant="ghost" @click.stop="openDetail(row)">Detail</BaseButton>
          </template>
        </DataTable>

        <div v-if="totalPages > 1" class="flex items-center justify-between p-4 border-t">
          <p class="text-sm text-gray-500">
            Halaman {{ currentPage }} dari {{ totalPages }} ({{ totalItems }} eksemplar)
          </p>
          <div class="flex gap-2">
            <BaseButton variant="secondary" size="sm" :disabled="currentPage === 1" @click="currentPage--; fetchCopies()">
              Sebelumnya
            </BaseButton>
            <BaseButton variant="secondary" size="sm" :disabled="currentPage === totalPages" @click="currentPage++; fetchCopies()">
              Berikutnya
            </BaseButton>
          </div>
        </div>
      </template>
    </BaseCard>

    <!-- Modal detail (§6.5, ringkas) -->
    <BaseModal :is-open="detailOpen" title="Detail Eksemplar" size="lg" @close="detailOpen = false">
      <div v-if="detailLoading" class="py-8 text-center text-gray-500">Memuat detail…</div>
      <div v-else-if="selected" class="space-y-5">
        <div class="flex flex-col sm:flex-row gap-5">
          <div class="flex-shrink-0 text-center">
            <CopyQrCode
              :copy-id="selected.id"
              :copy-code="selected.copy_code"
              :ulid="selected.ulid"
              :book-id="selected.book_id"
              :size="132"
              show-caption
            />
            <p class="mt-1 text-[11px] text-gray-400">QR label (payload resmi backend)</p>
          </div>
          <div class="flex-1 space-y-2 text-sm">
            <p class="text-base font-semibold text-gray-900">{{ selected.book?.title }}</p>
            <p class="text-gray-500">{{ selected.book?.author }} · {{ selected.book?.isbn }}</p>
            <div class="flex flex-wrap gap-2 pt-1">
              <BaseBadge :variant="statusBadge(selected.circulation_status)">
                {{ statusLabel(selected.circulation_status) }}
              </BaseBadge>
              <BaseBadge variant="default">Kondisi: {{ conditionLabel(selected.condition) }}</BaseBadge>
              <BaseBadge :variant="selected.has_printed_qr ? 'success' : 'info'">
                QR: {{ selected.has_printed_qr ? 'tercetak' : 'belum' }}
              </BaseBadge>
            </div>
            <dl class="grid grid-cols-2 gap-x-4 gap-y-1 pt-2 text-gray-600">
              <dt>Rak</dt>
              <dd>{{ selected.location ? `${selected.location.code} — ${selected.location.name}` : 'Belum ditempatkan' }}</dd>
              <dt>Diperoleh</dt>
              <dd>{{ formatDate(selected.created_at) }}</dd>
              <dt>Terakhir diperiksa</dt>
              <dd>{{ formatDate(selected.last_inspected_at) }}</dd>
              <dt>Peminjaman aktif</dt>
              <dd>
                <span v-if="selected.active_borrowing">
                  #{{ selected.active_borrowing.id }} · {{ selected.active_borrowing.status }}
                  <span v-if="selected.active_borrowing.member_name" class="block text-xs text-gray-500">
                    {{ selected.active_borrowing.member_name }}
                  </span>
                </span>
                <span v-else>—</span>
              </dd>
            </dl>
            <p v-if="selected.retired_reason" class="text-xs text-red-600">Alasan retire: {{ selected.retired_reason }}</p>
          </div>
        </div>

        <div>
          <h4 class="text-sm font-semibold text-gray-900 mb-2">Riwayat</h4>
          <ul v-if="history.length" class="divide-y divide-gray-100 text-sm">
            <li v-for="event in history" :key="event.id" class="py-2 flex items-start justify-between gap-3">
              <div>
                <p class="font-medium text-gray-800">{{ event.event_type }}</p>
                <p class="text-xs text-gray-500">
                  {{ event.from_status ?? '—' }} → {{ event.to_status ?? '—' }}
                  <span v-if="event.reason"> · {{ event.reason }}</span>
                </p>
              </div>
              <span class="text-xs text-gray-400 whitespace-nowrap">{{ formatDate(event.created_at) }}</span>
            </li>
          </ul>
          <p v-else class="text-sm text-gray-400">Belum ada riwayat.</p>
        </div>
      </div>

      <template #footer>
        <div class="flex items-center justify-between">
          <BaseButton variant="secondary" @click="detailOpen = false">Tutup</BaseButton>
          <BaseButton v-if="selected" @click="detailOpen = false; router.push(`/copies/${selected.id}`)">
            Buka Halaman Detail
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Modal cetak QR (§8) -->
    <BaseModal :is-open="printOpen" title="Cetak QR Eksemplar" size="xl" @close="printOpen = false">
      <div class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
          <div>
            <label class="block text-xs text-gray-500 mb-1">Ukuran stiker</label>
            <select v-model="printLayout" class="rounded-lg border border-gray-300 px-3 py-2 text-sm" @change="loadPrintPreview">
              <option value="80x50">80 × 50 mm (2 per baris A4)</option>
              <option value="50x30">50 × 30 mm (3 per baris A4)</option>
            </select>
          </div>
          <p class="text-sm text-gray-600">{{ printPreview?.labels.length ?? 0 }} label siap · {{ printPreview?.skipped.length ?? 0 }} dilewati</p>
        </div>

        <p v-if="printError" class="rounded-lg bg-red-50 px-3 py-2 text-sm text-red-700">{{ printError }}</p>
        <p v-if="printNotice" class="rounded-lg bg-emerald-50 px-3 py-2 text-sm text-emerald-800">{{ printNotice }}</p>
        <p v-if="printPreview?.skipped.length" class="text-xs text-amber-600">
          Dilewati: {{ printPreview.skipped.map(item => `${item.code} (${item.reason})`).join(', ') }}
        </p>

        <div id="qr-print-area" class="grid gap-2" :style="{ gridTemplateColumns: `repeat(${printPreview?.layout.per_a4_row ?? 2}, minmax(0, 1fr))` }">
          <div
            v-for="item in printPreview?.labels ?? []"
            :key="item.book_copy_id"
            class="qr-label border border-gray-300 rounded p-2 flex gap-2 items-center"
            :style="{ width: (printPreview?.layout.width_mm ?? 80) + 'mm', height: (printPreview?.layout.height_mm ?? 50) + 'mm' }"
          >
            <QrcodeVue :value="item.payload" :size="printLayout === '80x50' ? 96 : 64" level="M" />
            <div class="min-w-0">
              <p class="font-mono text-[11px] font-semibold text-gray-900 break-all">{{ item.copy_code }}</p>
              <p class="text-[10px] text-gray-700 leading-tight line-clamp-2">{{ item.book_title }}</p>
              <p class="text-[9px] text-gray-500">{{ item.isbn ?? 'tanpa ISBN' }}</p>
              <p class="text-[9px] text-gray-500">{{ item.location ?? 'Belum ditempatkan' }}</p>
              <p class="text-[8px] text-gray-400">Perpustakaan PinjamIn · Jangan melepas label ini</p>
            </div>
          </div>
        </div>
      </div>

      <template #footer>
        <div class="flex items-center justify-between w-full">
          <BaseButton variant="secondary" @click="printOpen = false">Tutup</BaseButton>
          <div class="flex gap-2">
            <BaseButton variant="secondary" @click="printSheet">Cetak</BaseButton>
            <BaseButton :loading="printLoading" @click="confirmPrint">Catat Tercetak</BaseButton>
          </div>
        </div>
      </template>
    </BaseModal>
  </div>
</template>

<style>
@media print {
  body * {
    visibility: hidden;
  }

  #qr-print-area,
  #qr-print-area * {
    visibility: visible;
  }

  #qr-print-area {
    position: absolute;
    inset: 0 auto auto 0;
    width: 100%;
  }

  #qr-print-area .qr-label {
    border: 1px dashed #ccc;
    page-break-inside: avoid;
  }

  @page {
    size: A4;
    margin: 0;
  }
}
</style>
