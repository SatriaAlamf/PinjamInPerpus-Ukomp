<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { reviewService } from '@/services'
import { useBadgeStore } from '@/stores/badge'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, SearchInput, ConfirmDialog } from '@/components/common'
import { Trash2, Eye, AlertTriangle, Star, MessageSquare, RefreshCw, Filter } from 'lucide-vue-next'
import { format } from 'date-fns'
import { id as localeId } from 'date-fns/locale'
import type { BookReview, ReviewFilterStatus } from '@/types'

const badgeStore = useBadgeStore()

// State
const reviews = ref<BookReview[]>([])
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref('')
const searchQuery = ref('')
const filterStatus = ref<ReviewFilterStatus>('all')
const isDetailModalOpen = ref(false)
const isDeleteDialogOpen = ref(false)
const selectedReview = ref<BookReview | null>(null)

// Pagination
const currentPage = ref(1)
const totalPages = ref(1)
const perPage = ref(15)

// Fetch reviews
const fetchReviews = async () => {
  isLoading.value = true
  error.value = ''
  
  try {
    const params: any = {
      page: currentPage.value,
      per_page: perPage.value,
      search: searchQuery.value || undefined
    }
    
    if (filterStatus.value === 'reported') {
      params.reported = true
    }
    
    const response = await reviewService.getReviews(params)
    if (response.success && response.data) {
      reviews.value = response.data
      totalPages.value = response.pagination?.last_page || 1
    }
  } catch (err: any) {
    error.value = err.message || 'Gagal memuat data ulasan'
    console.error('Error fetching reviews:', err)
  } finally {
    isLoading.value = false
  }
}

// Computed
const filteredReviews = computed(() => {
  let result = reviews.value

  if (filterStatus.value === 'normal') {
    result = result.filter(r => !r.is_reported)
  }

  // Sort by date descending, reported reviews first
  return [...result].sort((a, b) => {
    if (a.is_reported && !b.is_reported) return -1
    if (!a.is_reported && b.is_reported) return 1
    return new Date(b.created_at).getTime() - new Date(a.created_at).getTime()
  })
})

const reportedCount = computed(() => reviews.value.filter(r => r.is_reported).length)
const normalCount = computed(() => reviews.value.filter(r => !r.is_reported).length)

const columns = [
  { key: 'book', label: 'Buku', sortable: true },
  { key: 'member', label: 'Reviewer', sortable: true },
  { key: 'rating', label: 'Rating', sortable: true, width: '120px' },
  { key: 'comment', label: 'Komentar' },
  { key: 'status', label: 'Status', width: '120px' },
  { key: 'date', label: 'Tanggal', sortable: true, width: '130px' },
  { key: 'actions', label: 'Aksi', width: '100px' }
]

// Methods
const formatDate = (date: string) => {
  try {
    return format(new Date(date), 'd MMM yyyy', { locale: localeId })
  } catch {
    return date
  }
}

const truncateComment = (comment: string, maxLength: number = 80) => {
  if (comment.length <= maxLength) return comment
  return comment.substring(0, maxLength) + '...'
}

const openDetailModal = (review: BookReview) => {
  selectedReview.value = review
  isDetailModalOpen.value = true
}

const confirmDelete = (review: BookReview) => {
  selectedReview.value = review
  isDeleteDialogOpen.value = true
}

const handleDelete = async () => {
  if (!selectedReview.value) return
  
  isSaving.value = true
  try {
    const response = await reviewService.deleteReview(selectedReview.value.id)
    if (response.success) {
      await fetchReviews()
      badgeStore.fetchReportedReviewCount()
      isDeleteDialogOpen.value = false
      selectedReview.value = null
    } else {
      error.value = response.message || 'Gagal menghapus ulasan'
    }
  } catch (err: any) {
    error.value = err.message || 'Gagal menghapus ulasan'
  } finally {
    isSaving.value = false
  }
}

const dismissReport = async (review: BookReview) => {
  isSaving.value = true
  try {
    const response = await reviewService.dismissReport(review.id)
    if (response.success) {
      await fetchReviews()
      badgeStore.fetchReportedReviewCount()
    } else {
      error.value = response.message || 'Gagal mengabaikan laporan'
    }
  } catch (err: any) {
    error.value = err.message || 'Gagal mengabaikan laporan'
  } finally {
    isSaving.value = false
  }
}

const setFilter = (status: ReviewFilterStatus) => {
  filterStatus.value = status
  currentPage.value = 1
  fetchReviews()
}

// On mounted
onMounted(() => {
  fetchReviews()
})

// Watch for search changes
let searchTimeout: ReturnType<typeof setTimeout>
watch(searchQuery, () => {
  clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    currentPage.value = 1
    fetchReviews()
  }, 300)
})
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Moderasi Ulasan</h1>
        <p class="text-gray-500">Pantau dan hapus ulasan yang tidak pantas dari member</p>
      </div>
      <BaseButton variant="ghost" @click="fetchReviews" :disabled="isLoading">
        <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
      </BaseButton>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
      <BaseCard class="p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-blue-100 rounded-xl">
            <MessageSquare class="w-6 h-6 text-blue-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Total Ulasan</p>
            <p class="text-2xl font-bold text-gray-900">{{ reviews.length }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-red-100 rounded-xl">
            <AlertTriangle class="w-6 h-6 text-red-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Ulasan Dilaporkan</p>
            <p class="text-2xl font-bold text-red-600">{{ reportedCount }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-green-100 rounded-xl">
            <Star class="w-6 h-6 text-green-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Ulasan Normal</p>
            <p class="text-2xl font-bold text-green-600">{{ normalCount }}</p>
          </div>
        </div>
      </BaseCard>
    </div>

    <!-- Filters & Search -->
    <BaseCard class="p-4">
      <div class="flex flex-col md:flex-row gap-4">
        <div class="flex-1">
          <SearchInput
            v-model="searchQuery"
            placeholder="Cari ulasan berdasarkan buku, reviewer, atau komentar..."
          />
        </div>
        <div class="flex gap-2">
          <BaseButton
            :variant="filterStatus === 'all' ? 'primary' : 'secondary'"
            size="sm"
            @click="setFilter('all')"
          >
            Semua
          </BaseButton>
          <BaseButton
            :variant="filterStatus === 'reported' ? 'danger' : 'secondary'"
            size="sm"
            @click="setFilter('reported')"
          >
            <AlertTriangle class="w-4 h-4 mr-1" />
            Dilaporkan ({{ reportedCount }})
          </BaseButton>
          <BaseButton
            :variant="filterStatus === 'normal' ? 'primary' : 'secondary'"
            size="sm"
            @click="setFilter('normal')"
          >
            Normal
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <!-- Reviews Table -->
    <BaseCard :no-padding="true">
      <DataTable
        :data="filteredReviews"
        :columns="columns"
        :loading="isLoading"
      >
        <template #book="{ row }">
          <div class="flex items-center gap-3">
            <img
              :src="row.book?.cover || 'https://via.placeholder.com/60x80?text=No+Cover'"
              :alt="row.book?.title || 'N/A'"
              class="w-10 h-14 object-cover rounded"
            />
            <span class="font-medium text-gray-900 line-clamp-2">
              {{ row.book?.title || 'N/A' }}
            </span>
          </div>
        </template>

        <template #member="{ row }">
          <div class="flex items-center gap-2">
            <img
              :src="row.member?.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(row.member?.name || 'U')}&background=random`"
              :alt="row.member?.name || 'N/A'"
              class="w-8 h-8 rounded-full object-cover"
            />
            <span class="text-gray-700">{{ row.member?.name || 'N/A' }}</span>
          </div>
        </template>

        <template #rating="{ row }">
          <div class="flex items-center gap-1">
            <Star 
              v-for="i in 5" 
              :key="i"
              class="w-4 h-4"
              :class="i <= row.rating ? 'text-yellow-400 fill-yellow-400' : 'text-gray-300'"
            />
          </div>
        </template>

        <template #comment="{ row }">
          <p class="text-gray-600 text-sm">{{ truncateComment(row.comment) }}</p>
        </template>

        <template #status="{ row }">
          <BaseBadge
            :variant="row.is_reported ? 'danger' : 'success'"
          >
            {{ row.is_reported ? 'Dilaporkan' : 'Normal' }}
          </BaseBadge>
        </template>

        <template #date="{ row }">
          <span class="text-gray-500 text-sm">{{ formatDate(row.created_at) }}</span>
        </template>

        <template #actions="{ row }">
          <div class="flex items-center gap-1">
            <BaseButton
              variant="ghost"
              size="sm"
              @click.stop="openDetailModal(row)"
              title="Lihat Detail"
            >
              <Eye class="w-4 h-4" />
            </BaseButton>
            <BaseButton
              variant="ghost"
              size="sm"
              class="text-red-600 hover:bg-red-50"
              @click.stop="confirmDelete(row)"
              title="Hapus Ulasan"
            >
              <Trash2 class="w-4 h-4" />
            </BaseButton>
          </div>
        </template>
      </DataTable>
      
      <!-- Pagination -->
      <div v-if="totalPages > 1" class="flex justify-center gap-2 p-4 border-t">
        <BaseButton 
          variant="secondary" 
          size="sm" 
          :disabled="currentPage === 1"
          @click="currentPage--; fetchReviews()"
        >
          Sebelumnya
        </BaseButton>
        <span class="px-4 py-2 text-sm text-gray-600">
          Halaman {{ currentPage }} dari {{ totalPages }}
        </span>
        <BaseButton 
          variant="secondary" 
          size="sm" 
          :disabled="currentPage === totalPages"
          @click="currentPage++; fetchReviews()"
        >
          Selanjutnya
        </BaseButton>
      </div>
    </BaseCard>

    <!-- Detail Modal -->
    <BaseModal
      :is-open="isDetailModalOpen"
      title="Detail Ulasan"
      size="lg"
      @close="isDetailModalOpen = false"
    >
      <div v-if="selectedReview" class="space-y-6">
        <!-- Book Info -->
        <div class="flex items-start gap-4 p-4 bg-gray-50 rounded-xl">
          <img
            :src="selectedReview.book?.cover || 'https://via.placeholder.com/60x80?text=No+Cover'"
            :alt="selectedReview.book?.title || 'N/A'"
            class="w-16 h-24 object-cover rounded-lg shadow"
          />
          <div>
            <h3 class="font-semibold text-gray-900">{{ selectedReview.book?.title || 'N/A' }}</h3>
            <p class="text-sm text-gray-500 mt-1">Buku yang diulas</p>
          </div>
        </div>

        <!-- Reviewer Info -->
        <div class="flex items-center gap-3 p-4 bg-gray-50 rounded-xl">
          <img
            :src="selectedReview.member?.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(selectedReview.member?.name || 'U')}&background=random`"
            :alt="selectedReview.member?.name || 'N/A'"
            class="w-12 h-12 rounded-full object-cover"
          />
          <div>
            <h4 class="font-medium text-gray-900">{{ selectedReview.member?.name || 'N/A' }}</h4>
            <p class="text-sm text-gray-500">Reviewer</p>
          </div>
        </div>

        <!-- Rating -->
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-2">Rating</label>
          <div class="flex items-center gap-1">
            <Star 
              v-for="i in 5" 
              :key="i"
              class="w-6 h-6"
              :class="i <= selectedReview.rating ? 'text-yellow-400 fill-yellow-400' : 'text-gray-300'"
            />
            <span class="ml-2 text-gray-600">({{ selectedReview.rating }}/5)</span>
          </div>
        </div>

        <!-- Comment -->
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-2">Komentar</label>
          <p class="text-gray-700 bg-white p-4 rounded-lg border border-gray-200">
            {{ selectedReview.comment }}
          </p>
        </div>

        <!-- Report Info (if reported) -->
        <div v-if="selectedReview.is_reported" class="p-4 bg-red-50 border border-red-200 rounded-xl">
          <div class="flex items-center gap-2 text-red-700 mb-2">
            <AlertTriangle class="w-5 h-5" />
            <span class="font-semibold">Ulasan Dilaporkan</span>
          </div>
          <p class="text-sm text-red-600">
            <strong>Alasan:</strong> {{ selectedReview.report_reason || 'Tidak ada alasan' }}
          </p>
          <p v-if="selectedReview.reported_at" class="text-sm text-red-500 mt-1">
            Dilaporkan pada: {{ formatDate(selectedReview.reported_at) }}
          </p>
        </div>

        <!-- Date -->
        <div class="text-sm text-gray-500">
          Ditulis pada: {{ formatDate(selectedReview.created_at) }}
        </div>
      </div>

      <template #footer>
        <div class="flex justify-between w-full">
          <div>
            <BaseButton 
              v-if="selectedReview?.is_reported"
              variant="secondary" 
              @click="dismissReport(selectedReview!); isDetailModalOpen = false"
              :loading="isSaving"
            >
              Abaikan Laporan
            </BaseButton>
          </div>
          <div class="flex gap-3">
            <BaseButton variant="secondary" @click="isDetailModalOpen = false">
              Tutup
            </BaseButton>
            <BaseButton 
              variant="danger" 
              @click="isDetailModalOpen = false; confirmDelete(selectedReview!)"
            >
              <Trash2 class="w-4 h-4 mr-2" />
              Hapus Ulasan
            </BaseButton>
          </div>
        </div>
      </template>
    </BaseModal>

    <!-- Delete Confirmation Dialog -->
    <ConfirmDialog
      :is-open="isDeleteDialogOpen"
      title="Hapus Ulasan"
      message="Apakah Anda yakin ingin menghapus ulasan ini? Tindakan ini tidak dapat dibatalkan."
      confirm-text="Hapus"
      cancel-text="Batal"
      variant="danger"
      @confirm="handleDelete"
      @cancel="isDeleteDialogOpen = false"
    />
  </div>
</template>
