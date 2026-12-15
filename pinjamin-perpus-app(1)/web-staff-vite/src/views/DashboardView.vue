<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { StatsCard, BaseCard, BaseBadge, BaseButton } from '@/components/common'
import { LineChart, BarChart, DoughnutChart } from '@/components/charts'
import { BookOpen, Users, ArrowLeftRight, AlertTriangle, ClipboardCheck, Eye, RefreshCw } from 'lucide-vue-next'
import { format } from 'date-fns'
import { id } from 'date-fns/locale'
import { dashboardService, borrowingService, extensionService } from '@/services'
import copyService from '@/services/copyService'
import confirmationService from '@/services/confirmationService'
import type { DashboardStats, BorrowingTrend, CategoryDistribution } from '@/services/dashboardService'
import type { Borrowing } from '@/types'

const router = useRouter()
const authStore = useAuthStore()

// Widget yang butuh permission tambahan: jangan dipanggil kalau role tidak berhak,
// supaya dashboard tidak memicu 403 untuk role seperti book_manager/moderator.
const canViewBorrowings = computed(() => authStore.hasPermission('borrowings.view'))
const canViewConfirmations = computed(() => authStore.hasPermission('confirmations.view'))
const canViewCopies = computed(() => authStore.hasPermission('copies.view'))

// State
const loading = ref(true)
const error = ref<string | null>(null)
const stats = ref<DashboardStats>({
  total_books: 0,
  total_members: 0,
  active_borrowings: 0,
  overdue_borrowings: 0,
  pending_extensions: 0,
  books_available: 0,
  new_members_this_month: 0
})
const borrowingTrends = ref<BorrowingTrend[]>([])
const categoryDistribution = ref<CategoryDistribution[]>([])
const recentBorrowings = ref<Borrowing[]>([])
const pendingCount = ref(0)
const pendingByKind = ref({ borrowings: 0, returns: 0, extensions: 0 })
const copyAttention = ref<{ pendingLabel: number; lost: number; maintenance: number } | null>(null)

const totalPendingRequests = computed(
  () => pendingByKind.value.borrowings + pendingByKind.value.returns + pendingByKind.value.extensions
)

const copyAttentionTotal = computed(() => {
  if (!copyAttention.value) return 0
  return copyAttention.value.pendingLabel + copyAttention.value.lost + copyAttention.value.maintenance
})

const loadOperationalWidgets = async () => {
  const tasks: Promise<unknown>[] = []

  if (canViewConfirmations.value) {
    tasks.push(
      confirmationService
        .getCounts()
        .then((response): void => {
          pendingByKind.value = {
            borrowings: response.data?.borrowings ?? 0,
            returns: response.data?.returns ?? 0,
            extensions: response.data?.extensions ?? 0,
          }
        })
        .catch(() => {})
    )
  }

  if (canViewCopies.value) {
    tasks.push(
      copyService
        .getStatistics()
        .then((response): void => {
          const byStatus = response.data?.by_status
          copyAttention.value = {
            pendingLabel: byStatus?.pending_label ?? 0,
            lost: byStatus?.lost ?? 0,
            maintenance: byStatus?.maintenance ?? 0,
          }
        })
        .catch(() => {})
    )
  }

  await Promise.all(tasks)
}

// Fetch dashboard data
const fetchDashboardData = async () => {
  loading.value = true
  error.value = null

  try {
    const [statsRes, trendsRes, categoryRes] = await Promise.all([
      dashboardService.getStatistics(),
      dashboardService.getBorrowingTrends(7),
      dashboardService.getCategoryDistribution()
    ])

    if (statsRes.success) stats.value = statsRes.data
    if (trendsRes.success) borrowingTrends.value = trendsRes.data
    if (categoryRes.success) categoryDistribution.value = categoryRes.data

    // Endpoint ini butuh `borrowings.view` (termasuk /extensions/pending).
    if (canViewBorrowings.value) {
      const [recentRes, pendingRes] = await Promise.all([
        borrowingService.getRecentBorrowings(5),
        extensionService.getPendingExtensions()
      ])
      if (recentRes.success) recentBorrowings.value = recentRes.data
      if (pendingRes.success) pendingCount.value = pendingRes.data.length
    }
  } catch (err: any) {
    console.error('Dashboard fetch error:', err)
    error.value = 'Gagal memuat data dashboard'
  } finally {
    loading.value = false
  }
}

onMounted(() => {
  fetchDashboardData()
  void loadOperationalWidgets()
})

// Chart data
const trendLabels = computed(() => 
  borrowingTrends.value.map(t => format(new Date(t.date), 'dd MMM', { locale: id }))
)
const trendDatasets = computed(() => [
  {
    label: 'Peminjaman',
    data: borrowingTrends.value.map(t => t.borrowings),
    borderColor: '#10b981',
    backgroundColor: 'rgba(16, 185, 129, 0.1)'
  },
  {
    label: 'Pengembalian',
    data: borrowingTrends.value.map(t => t.returns),
    borderColor: '#3b82f6',
    backgroundColor: 'rgba(59, 130, 246, 0.1)'
  }
])

const categoryLabels = computed(() => categoryDistribution.value.map(c => c.category))
const categoryData = computed(() => categoryDistribution.value.map(c => c.count))

const getStatusVariant = (status: string) => {
  switch (status) {
    case 'borrowed': return 'info'
    case 'returned': return 'success'
    case 'overdue': return 'danger'
    default: return 'default'
  }
}

const getStatusLabel = (status: string) => {
  switch (status) {
    case 'borrowed': return 'Dipinjam'
    case 'returned': return 'Dikembalikan'
    case 'overdue': return 'Terlambat'
    default: return status
  }
}

const formatDate = (date: string) => format(new Date(date), 'dd MMM yyyy', { locale: id })
const formatCurrency = (value: number) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(value)
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Dashboard</h1>
        <p class="text-gray-500">Selamat datang kembali! Berikut ringkasan perpustakaan hari ini.</p>
      </div>
      <div class="flex items-center gap-3">
        <BaseButton variant="ghost" @click="fetchDashboardData" :disabled="loading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': loading }" />
        </BaseButton>
        <BaseButton v-if="canViewConfirmations" variant="secondary" @click="router.push('/circulation?tab=requests')">
          <ClipboardCheck class="w-4 h-4" />
          Pengajuan Menunggu
          <span v-if="pendingCount > 0" class="ml-1 px-1.5 py-0.5 text-xs rounded-full bg-red-500 text-white">
            {{ pendingCount }}
          </span>
        </BaseButton>
        <BaseButton v-if="canViewBorrowings" @click="router.push('/circulation')">
          <ArrowLeftRight class="w-4 h-4" />
          Sirkulasi
        </BaseButton>
      </div>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
      <button @click="fetchDashboardData" class="ml-2 underline">Coba lagi</button>
    </div>

    <!-- Loading Skeleton -->
    <div v-if="loading" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
      <div v-for="i in 4" :key="i" class="bg-white rounded-xl p-6 animate-pulse">
        <div class="h-4 bg-gray-200 rounded w-1/2 mb-4"></div>
        <div class="h-8 bg-gray-200 rounded w-3/4"></div>
      </div>
    </div>

    <!-- Stats Cards -->
    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
      <StatsCard
        title="Total Buku"
        :value="stats.total_books"
        :icon="BookOpen"
        icon-bg-color="bg-primary-100"
      />
      <StatsCard
        title="Member Aktif"
        :value="stats.total_members"
        :icon="Users"
        icon-bg-color="bg-blue-100"
      />
      <StatsCard
        title="Buku Dipinjam"
        :value="stats.active_borrowings"
        :icon="ArrowLeftRight"
        icon-bg-color="bg-amber-100"
      />
      <StatsCard
        title="Terlambat"
        :value="stats.overdue_borrowings"
        :icon="AlertTriangle"
        icon-bg-color="bg-red-100"
      />
    </div>

    <!-- Kartu operasional: antrean pengajuan & kondisi eksemplar -->
    <div v-if="!loading" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
      <button
        v-if="canViewConfirmations"
        type="button"
        class="rounded-2xl border border-gray-200 bg-white p-4 text-left transition-colors hover:border-emerald-200 hover:bg-emerald-50/40"
        @click="router.push('/circulation?tab=requests')"
      >
        <p class="flex items-center gap-2 text-sm font-medium text-gray-700">
          <ClipboardCheck class="h-4 w-4 text-emerald-600" />
          Antrean pengajuan
        </p>
        <p class="mt-1 text-2xl font-bold text-gray-900">{{ totalPendingRequests }}</p>
        <p class="mt-1 text-xs text-gray-500">
          {{ pendingByKind.borrowings }} pinjam · {{ pendingByKind.returns }} kembali ·
          {{ pendingByKind.extensions }} perpanjang
        </p>
      </button>

      <button
        v-if="canViewCopies"
        type="button"
        class="rounded-2xl border border-gray-200 bg-white p-4 text-left transition-colors hover:border-amber-200 hover:bg-amber-50/40"
        @click="router.push('/copies?attention=investigation')"
      >
        <p class="flex items-center gap-2 text-sm font-medium text-gray-700">
          <AlertTriangle class="h-4 w-4 text-amber-600" />
          Eksemplar perlu tindakan
        </p>
        <p class="mt-1 text-2xl font-bold text-gray-900">{{ copyAttentionTotal }}</p>
        <p class="mt-1 text-xs text-gray-500">
          {{ copyAttention?.pendingLabel ?? 0 }} belum berlabel ·
          {{ copyAttention?.lost ?? 0 }} hilang · {{ copyAttention?.maintenance ?? 0 }} pemeliharaan
        </p>
      </button>

      <button
        v-if="canViewCopies"
        type="button"
        class="rounded-2xl border border-gray-200 bg-white p-4 text-left transition-colors hover:border-emerald-200 hover:bg-emerald-50/40"
        @click="router.push('/copies')"
      >
        <p class="flex items-center gap-2 text-sm font-medium text-gray-700">
          <BookOpen class="h-4 w-4 text-emerald-600" />
          Manajemen Eksemplar
        </p>
        <p class="mt-1 text-sm text-gray-600">
          Periksa kelayakan sebelum stok dihitung dari eksemplar.
        </p>
        <p class="mt-2 text-xs font-medium text-emerald-700">Buka konsol →</p>
      </button>
    </div>

    <!-- Charts Row -->
    <div v-if="!loading" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Trend Chart -->
      <BaseCard title="Tren Peminjaman (7 Hari)" class="lg:col-span-2">
        <LineChart
          v-if="borrowingTrends.length > 0"
          :labels="trendLabels"
          :datasets="trendDatasets"
          :height="280"
        />
        <div v-else class="h-[280px] flex items-center justify-center text-gray-400">
          Belum ada data tren
        </div>
      </BaseCard>

      <!-- Category Distribution -->
      <BaseCard title="Distribusi Kategori">
        <DoughnutChart
          v-if="categoryDistribution.length > 0"
          :labels="categoryLabels"
          :data="categoryData"
          :height="280"
        />
        <div v-else class="h-[280px] flex items-center justify-center text-gray-400">
          Belum ada data kategori
        </div>
      </BaseCard>
    </div>

    <!-- Recent Activity -->
    <div v-if="!loading && canViewBorrowings" class="grid grid-cols-1 gap-6">
      <BaseCard title="Aktivitas Terbaru" :no-padding="true">
        <div class="overflow-x-auto">
          <table class="min-w-full divide-y divide-gray-200">
            <thead class="bg-gray-50">
              <tr>
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Member</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Buku</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Tanggal Pinjam</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Jatuh Tempo</th>
                <th class="px-6 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
              </tr>
            </thead>
            <tbody class="bg-white divide-y divide-gray-200">
              <tr v-if="recentBorrowings.length === 0">
                <td colspan="5" class="px-6 py-8 text-center text-gray-500">
                  Belum ada aktivitas peminjaman
                </td>
              </tr>
              <tr v-for="tx in recentBorrowings" :key="tx.id" class="hover:bg-gray-50">
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-900">
                  {{ tx.member?.name || 'N/A' }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-600">
                  {{ tx.book?.title ? (tx.book.title.length > 25 ? tx.book.title.substring(0, 25) + '...' : tx.book.title) : 'N/A' }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                  {{ formatDate(tx.borrow_date) }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap text-sm text-gray-500">
                  {{ formatDate(tx.due_date) }}
                </td>
                <td class="px-6 py-4 whitespace-nowrap">
                  <BaseBadge :variant="getStatusVariant(tx.status)">
                    {{ getStatusLabel(tx.status) }}
                  </BaseBadge>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <template #footer>
          <div class="flex justify-end">
            <BaseButton variant="ghost" size="sm" @click="router.push('/circulation?tab=history')">
              <Eye class="w-4 h-4" />
              Lihat Semua
            </BaseButton>
          </div>
        </template>
      </BaseCard>
    </div>
  </div>
</template>
