<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { borrowingService, memberService, bookService } from '@/services'
import type { Borrowing, Member, Book } from '@/types'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, BaseSelect, SearchInput, ConfirmDialog } from '@/components/common'
import { Plus, RefreshCw, Clock, CheckCircle, AlertTriangle, FileText, BookOpen, ArrowLeftRight } from 'lucide-vue-next'
import { format, differenceInDays, parseISO } from 'date-fns'
import { id as localeId } from 'date-fns/locale'

// State
const activeTab = ref<'active' | 'history'>('active')
const borrowings = ref<any[]>([])
const members = ref<Member[]>([])
const books = ref<Book[]>([])
const searchQuery = ref('')
const isReturnModalOpen = ref(false)
const isNewBorrowingModalOpen = ref(false)
const isDetailModalOpen = ref(false)
const selectedBorrowing = ref<any>(null)
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref('')
const successMessage = ref('')

// Pagination
const currentPage = ref(1)
const totalPages = ref(1)
const totalItems = ref(0)
const perPage = ref(15)

// Return form state
const bookCondition = ref<'good' | 'fair' | 'poor' | 'damaged' | 'lost'>('good')

// New borrowing form state
const newBorrowingMemberId = ref<number | ''>('')
const newBorrowingBookId = ref<number | ''>('')
const newBorrowingNotes = ref('')

// Stats
const activeCount = ref(0)
const overdueCount = ref(0)
const returnedCount = ref(0)

// Fetch borrowings based on active tab
const fetchBorrowings = async () => {
  isLoading.value = true
  error.value = ''
  
  try {
    let response: any

    if (activeTab.value === 'active') {
      // Active + overdue borrowings
      response = await borrowingService.getBorrowings({
        status: 'active,overdue',
        search: searchQuery.value || undefined,
        page: currentPage.value,
        per_page: perPage.value,
        sort_by: 'due_date',
        sort_order: 'asc'
      })
    } else {
      // Returned borrowings (history)
      response = await borrowingService.getBorrowings({
        status: 'returned',
        search: searchQuery.value || undefined,
        page: currentPage.value,
        per_page: perPage.value,
        sort_by: 'return_date',
        sort_order: 'desc'
      })
    }
    
    if (response.success) {
      borrowings.value = response.data || []
      totalPages.value = response.pagination?.last_page || 1
      totalItems.value = response.pagination?.total || 0
    }
  } catch (err: any) {
    console.error('Error fetching borrowings:', err)
    error.value = 'Gagal memuat data transaksi'
  } finally {
    isLoading.value = false
  }
}

// Fetch counts for stats
const fetchCounts = async () => {
  try {
    const [activeRes, returnedRes] = await Promise.all([
      borrowingService.getBorrowings({ status: 'active,overdue', per_page: 1 }),
      borrowingService.getBorrowings({ status: 'returned', per_page: 1 })
    ])
    
    activeCount.value = activeRes.pagination?.total || 0
    returnedCount.value = returnedRes.pagination?.total || 0

    // Count overdue separately
    const overdueRes = await borrowingService.getBorrowings({ status: 'overdue', per_page: 1 })
    overdueCount.value = overdueRes.pagination?.total || 0
  } catch (err) {
    console.error('Error fetching counts:', err)
  }
}

// Fetch members and books for new borrowing form
const fetchOptions = async () => {
  try {
    const [membersRes, booksRes] = await Promise.all([
      memberService.getMembers({ status: 'active', per_page: 100 }),
      bookService.getBooks({ per_page: 100 })
    ])
    
    if (membersRes.success) members.value = membersRes.data
    if (booksRes.success) books.value = booksRes.data
  } catch (err) {
    console.error('Error fetching options:', err)
  }
}

onMounted(() => {
  fetchBorrowings()
  fetchCounts()
  fetchOptions()
})

// Watch tab / search changes
watch([activeTab], () => {
  currentPage.value = 1
  searchQuery.value = ''
  fetchBorrowings()
})

watch(searchQuery, () => {
  currentPage.value = 1
  fetchBorrowings()
})

// Table columns for active borrowings
const activeColumns = [
  { key: 'member', label: 'Member', sortable: true },
  { key: 'book', label: 'Buku', sortable: true },
  { key: 'borrow_date', label: 'Tgl Pinjam', sortable: true },
  { key: 'due_date', label: 'Jatuh Tempo', sortable: true },
  { key: 'remaining', label: 'Sisa Waktu' },
  { key: 'status', label: 'Status' },
  { key: 'actions', label: 'Aksi', width: '150px' }
]

// Table columns for returned borrowings 
const historyColumns = [
  { key: 'member', label: 'Member', sortable: true },
  { key: 'book', label: 'Buku', sortable: true },
  { key: 'borrow_date', label: 'Tgl Pinjam', sortable: true },
  { key: 'return_date', label: 'Tgl Kembali', sortable: true },
  { key: 'condition', label: 'Kondisi' },
  { key: 'fine', label: 'Denda' },
  { key: 'actions', label: 'Detail', width: '100px' }
]

const availableMembers = computed(() => 
  members.value.map(m => ({
    value: m.id,
    label: `${m.name} (${m.member_id || m.nim_nip || ''})`
  }))
)

const availableBooks = computed(() => 
  books.value
    .filter(b => (b.available_copies ?? b.stock ?? 0) > 0)
    .map(b => ({
      value: b.id,
      label: `${b.title} - ${b.author}`
    }))
)

const conditionOptions = [
  { value: 'good', label: 'Baik' },
  { value: 'fair', label: 'Cukup Baik' },
  { value: 'poor', label: 'Kurang Baik' },
  { value: 'damaged', label: 'Rusak' },
  { value: 'lost', label: 'Hilang' }
]

// Methods
const openReturnModal = (borrowing: any) => {
  selectedBorrowing.value = borrowing
  bookCondition.value = 'good'
  isReturnModalOpen.value = true
  clearMessages()
}

const openDetailModal = (borrowing: any) => {
  selectedBorrowing.value = borrowing
  isDetailModalOpen.value = true
}

const clearMessages = () => {
  error.value = ''
  successMessage.value = ''
}

const handleReturn = async () => {
  if (!selectedBorrowing.value) return
  
  isSaving.value = true
  clearMessages()
  
  try {
    const response = await borrowingService.returnBook(selectedBorrowing.value.id, {
      book_condition: bookCondition.value
    })
    
    if (response.success) {
      successMessage.value = 'Pengembalian buku berhasil diproses'
      isReturnModalOpen.value = false
      selectedBorrowing.value = null
      fetchBorrowings()
      fetchCounts()
      fetchOptions()
    } else {
      error.value = response.message || 'Gagal memproses pengembalian'
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || err.message || 'Gagal memproses pengembalian'
  } finally {
    isSaving.value = false
  }
}

const handleNewBorrowing = async () => {
  if (!newBorrowingMemberId.value || !newBorrowingBookId.value) return
  
  isSaving.value = true
  clearMessages()
  
  try {
    const response = await borrowingService.createBorrowing({
      member_id: Number(newBorrowingMemberId.value),
      book_id: Number(newBorrowingBookId.value),
      notes: newBorrowingNotes.value || undefined
    })
    
    if (response.success) {
      successMessage.value = 'Peminjaman baru berhasil dibuat'
      isNewBorrowingModalOpen.value = false
      newBorrowingMemberId.value = ''
      newBorrowingBookId.value = ''
      newBorrowingNotes.value = ''
      fetchBorrowings()
      fetchCounts()
      fetchOptions()
    } else {
      error.value = response.message || 'Gagal membuat peminjaman'
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || err.message || 'Gagal membuat peminjaman'
  } finally {
    isSaving.value = false
  }
}

const formatDateDisplay = (date: string) => {
  try {
    return format(new Date(date), 'dd MMM yyyy', { locale: localeId })
  } catch {
    return date || '-'
  }
}

const formatCurrency = (value: number) => 
  new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(value)

const getDaysRemaining = (dueDate: string) => {
  try {
    const days = differenceInDays(parseISO(dueDate), new Date())
    if (days < 0) return `Telat ${Math.abs(days)} hari`
    if (days === 0) return 'Hari ini'
    return `${days} hari lagi`
  } catch {
    return '-'
  }
}

const getConditionLabel = (condition: string) => {
  const labels: Record<string, string> = {
    'good': 'Baik',
    'fair': 'Cukup',
    'poor': 'Kurang',
    'damaged': 'Rusak',
    'lost': 'Hilang'
  }
  return labels[condition] || condition || '-'
}

const getConditionVariant = (condition: string): 'success' | 'warning' | 'info' | 'danger' | 'default' => {
  const variants: Record<string, 'success' | 'warning' | 'info' | 'danger' | 'default'> = {
    'good': 'success',
    'fair': 'info',
    'poor': 'warning',
    'damaged': 'danger',
    'lost': 'danger'
  }
  return variants[condition] || 'default'
}

const getStatusLabel = (status: string) => {
  const labels: Record<string, string> = {
    'active': 'Aktif',
    'overdue': 'Terlambat',
    'pending': 'Menunggu',
    'returned': 'Dikembalikan',
    'waiting_return': 'Proses Kembali',
    'cancelled': 'Dibatalkan'
  }
  return labels[status] || status
}

const getStatusVariant = (status: string): 'success' | 'warning' | 'info' | 'danger' | 'default' => {
  const variants: Record<string, 'success' | 'warning' | 'info' | 'danger' | 'default'> = {
    'active': 'info',
    'overdue': 'danger',
    'pending': 'warning',
    'returned': 'success',
    'waiting_return': 'warning',
    'cancelled': 'default'
  }
  return variants[status] || 'default'
}

// Pagination handlers
const goToPage = (page: number) => {
  currentPage.value = page
  fetchBorrowings()
}
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Transaksi</h1>
        <p class="text-gray-500">Kelola peminjaman dan pengembalian buku</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" @click="fetchBorrowings(); fetchCounts()" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton @click="isNewBorrowingModalOpen = true; clearMessages()">
          <Plus class="w-4 h-4" />
          Peminjaman Baru
        </BaseButton>
      </div>
    </div>

    <!-- Success Message -->
    <div v-if="successMessage" class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-600 flex items-center justify-between">
      <span>{{ successMessage }}</span>
      <button @click="successMessage = ''" class="text-green-400 hover:text-green-600">&times;</button>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 flex items-center justify-between">
      <span>{{ error }}</span>
      <button @click="error = ''" class="text-red-400 hover:text-red-600">&times;</button>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <BaseCard class="!p-4 cursor-pointer hover:shadow-md transition-shadow" @click="activeTab = 'active'">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-blue-100 rounded-xl">
            <BookOpen class="w-6 h-6 text-blue-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Peminjaman Aktif</p>
            <p class="text-2xl font-bold text-gray-900">{{ activeCount }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="!p-4">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-red-100 rounded-xl">
            <AlertTriangle class="w-6 h-6 text-red-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Terlambat</p>
            <p class="text-2xl font-bold text-red-600">{{ overdueCount }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="!p-4 cursor-pointer hover:shadow-md transition-shadow" @click="activeTab = 'history'">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-green-100 rounded-xl">
            <CheckCircle class="w-6 h-6 text-green-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Total Dikembalikan</p>
            <p class="text-2xl font-bold text-gray-900">{{ returnedCount }}</p>
          </div>
        </div>
      </BaseCard>
    </div>

    <!-- Tabs -->
    <div class="flex gap-4 border-b border-gray-200">
      <button
        @click="activeTab = 'active'"
        :class="[
          'pb-4 px-2 font-medium text-sm transition-colors relative',
          activeTab === 'active'
            ? 'text-primary-600'
            : 'text-gray-500 hover:text-gray-700'
        ]"
      >
        <div class="flex items-center gap-2">
          <Clock class="w-4 h-4" />
          Peminjaman Aktif
          <span v-if="activeCount > 0" class="ml-1 px-2 py-0.5 text-xs rounded-full bg-blue-100 text-blue-700 font-semibold">
            {{ activeCount }}
          </span>
        </div>
        <div
          v-if="activeTab === 'active'"
          class="absolute bottom-0 left-0 right-0 h-0.5 bg-primary-500"
        />
      </button>
      <button
        @click="activeTab = 'history'"
        :class="[
          'pb-4 px-2 font-medium text-sm transition-colors relative',
          activeTab === 'history'
            ? 'text-primary-600'
            : 'text-gray-500 hover:text-gray-700'
        ]"
      >
        <div class="flex items-center gap-2">
          <FileText class="w-4 h-4" />
          Riwayat Pengembalian
          <span v-if="returnedCount > 0" class="ml-1 px-2 py-0.5 text-xs rounded-full bg-green-100 text-green-700 font-semibold">
            {{ returnedCount }}
          </span>
        </div>
        <div
          v-if="activeTab === 'history'"
          class="absolute bottom-0 left-0 right-0 h-0.5 bg-primary-500"
        />
      </button>
    </div>

    <!-- Filters -->
    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari member atau judul buku..." />
        </div>
        <div class="text-sm text-gray-500 flex items-center">
          {{ totalItems }} data ditemukan
        </div>
      </div>
    </BaseCard>

    <!-- Active Borrowings Table -->
    <BaseCard v-if="activeTab === 'active'" :no-padding="true">
      <div v-if="borrowings.length === 0 && !isLoading" class="p-8 text-center">
        <BookOpen class="w-12 h-12 text-gray-300 mx-auto mb-4" />
        <p class="text-gray-500">Tidak ada peminjaman aktif</p>
      </div>
      <DataTable v-else :columns="activeColumns" :data="borrowings" :loading="isLoading">
        <template #member="{ row }">
          <div>
            <div class="font-medium text-gray-900">{{ row.member?.name || 'N/A' }}</div>
            <div class="text-xs text-gray-500">{{ row.member?.member_id || '' }}</div>
          </div>
        </template>
        
        <template #book="{ row }">
          <div>
            <div class="font-medium text-gray-800">{{ row.book?.title || 'N/A' }}</div>
            <div class="text-xs text-gray-500">{{ row.book?.author || '' }}</div>
          </div>
        </template>
        
        <template #borrow_date="{ row }">
          <span class="text-gray-600">{{ formatDateDisplay(row.borrow_date) }}</span>
        </template>
        
        <template #due_date="{ row }">
          <span class="text-gray-600">{{ formatDateDisplay(row.due_date) }}</span>
        </template>
        
        <template #remaining="{ row }">
          <div :class="[
            'text-sm font-medium',
            row.is_overdue || row.status === 'overdue' ? 'text-red-600' : 'text-green-600'
          ]">
            {{ getDaysRemaining(row.due_date) }}
          </div>
        </template>
        
        <template #status="{ row }">
          <BaseBadge :variant="getStatusVariant(row.status)">
            <AlertTriangle v-if="row.status === 'overdue' || row.is_overdue" class="w-3 h-3 mr-1" />
            {{ getStatusLabel(row.status) }}
          </BaseBadge>
        </template>
        
        <template #actions="{ row }">
          <BaseButton size="sm" @click.stop="openReturnModal(row)">
            <ArrowLeftRight class="w-4 h-4" />
            Kembalikan
          </BaseButton>
        </template>
      </DataTable>
      
      <!-- Pagination -->
      <div v-if="totalPages > 1" class="flex items-center justify-between p-4 border-t">
        <div class="text-sm text-gray-500">
          Halaman {{ currentPage }} dari {{ totalPages }}
        </div>
        <div class="flex gap-2">
          <BaseButton 
            variant="secondary" 
            size="sm" 
            :disabled="currentPage === 1"
            @click="goToPage(currentPage - 1)"
          >
            Sebelumnya
          </BaseButton>
          <BaseButton 
            variant="secondary" 
            size="sm" 
            :disabled="currentPage === totalPages"
            @click="goToPage(currentPage + 1)"
          >
            Selanjutnya
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <!-- History Table -->
    <BaseCard v-if="activeTab === 'history'" :no-padding="true">
      <div v-if="borrowings.length === 0 && !isLoading" class="p-8 text-center">
        <FileText class="w-12 h-12 text-gray-300 mx-auto mb-4" />
        <p class="text-gray-500">Belum ada riwayat pengembalian</p>
      </div>
      <DataTable v-else :columns="historyColumns" :data="borrowings" :loading="isLoading">
        <template #member="{ row }">
          <div>
            <div class="font-medium text-gray-900">{{ row.member?.name || 'N/A' }}</div>
            <div class="text-xs text-gray-500">{{ row.member?.member_id || '' }}</div>
          </div>
        </template>
        
        <template #book="{ row }">
          <div>
            <div class="font-medium text-gray-800">{{ row.book?.title || 'N/A' }}</div>
            <div class="text-xs text-gray-500">{{ row.book?.author || '' }}</div>
          </div>
        </template>
        
        <template #borrow_date="{ row }">
          <span class="text-gray-600">{{ formatDateDisplay(row.borrow_date) }}</span>
        </template>
        
        <template #return_date="{ row }">
          <span class="text-gray-600">{{ row.return_date ? formatDateDisplay(row.return_date) : '-' }}</span>
        </template>
        
        <template #condition="{ row }">
          <BaseBadge v-if="row.book_condition" :variant="getConditionVariant(row.book_condition)">
            {{ getConditionLabel(row.book_condition) }}
          </BaseBadge>
          <span v-else class="text-gray-400">-</span>
        </template>
        
        <template #fine="{ row }">
          <span :class="(row.fine || 0) > 0 ? 'text-red-600 font-medium' : 'text-gray-500'">
            {{ (row.fine || 0) > 0 ? formatCurrency(row.fine) : '-' }}
          </span>
        </template>
        
        <template #actions="{ row }">
          <BaseButton size="sm" variant="ghost" @click.stop="openDetailModal(row)">
            <FileText class="w-4 h-4" />
          </BaseButton>
        </template>
      </DataTable>
      
      <!-- Pagination -->
      <div v-if="totalPages > 1" class="flex items-center justify-between p-4 border-t">
        <div class="text-sm text-gray-500">
          Halaman {{ currentPage }} dari {{ totalPages }}
        </div>
        <div class="flex gap-2">
          <BaseButton 
            variant="secondary" 
            size="sm" 
            :disabled="currentPage === 1"
            @click="goToPage(currentPage - 1)"
          >
            Sebelumnya
          </BaseButton>
          <BaseButton 
            variant="secondary" 
            size="sm" 
            :disabled="currentPage === totalPages"
            @click="goToPage(currentPage + 1)"
          >
            Selanjutnya
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <!-- Return Modal -->
    <BaseModal
      :is-open="isReturnModalOpen"
      title="Proses Pengembalian"
      size="md"
      @close="isReturnModalOpen = false"
    >
      <div v-if="selectedBorrowing" class="space-y-6">
        <!-- Borrowing Info -->
        <div class="p-4 bg-gray-50 rounded-xl space-y-3">
          <div class="flex justify-between">
            <span class="text-gray-500">Member</span>
            <span class="font-medium">{{ selectedBorrowing.member?.name || 'N/A' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">ID Member</span>
            <span class="text-sm font-mono">{{ selectedBorrowing.member?.member_id || '-' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Buku</span>
            <span class="font-medium">{{ selectedBorrowing.book?.title || 'N/A' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Tanggal Pinjam</span>
            <span>{{ formatDateDisplay(selectedBorrowing.borrow_date) }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Jatuh Tempo</span>
            <span :class="selectedBorrowing.status === 'overdue' || selectedBorrowing.is_overdue ? 'text-red-600 font-medium' : ''">
              {{ formatDateDisplay(selectedBorrowing.due_date) }}
            </span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Status</span>
            <BaseBadge :variant="getStatusVariant(selectedBorrowing.status)">
              {{ getStatusLabel(selectedBorrowing.status) }}
            </BaseBadge>
          </div>
          <div v-if="selectedBorrowing.is_overdue || selectedBorrowing.status === 'overdue'" class="flex justify-between border-t border-gray-200 pt-3">
            <span class="text-gray-500">Keterlambatan</span>
            <span class="text-red-600 font-medium">{{ getDaysRemaining(selectedBorrowing.due_date) }}</span>
          </div>
        </div>

        <!-- Return Form -->
        <div class="space-y-4">
          <BaseSelect
            v-model="bookCondition"
            label="Kondisi Buku"
            :options="conditionOptions"
            required
          />
        </div>

        <!-- Warning if overdue -->
        <div v-if="selectedBorrowing.is_overdue || selectedBorrowing.status === 'overdue'" class="p-4 bg-red-50 border border-red-200 rounded-xl">
          <div class="flex items-center gap-2 text-red-700 mb-1">
            <AlertTriangle class="w-4 h-4" />
            <span class="font-medium text-sm">Buku Terlambat</span>
          </div>
          <p class="text-sm text-red-600">Denda keterlambatan akan dihitung otomatis oleh sistem.</p>
        </div>
      </div>

      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isReturnModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="handleReturn">
            <CheckCircle class="w-4 h-4" />
            Konfirmasi Pengembalian
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Detail Modal -->
    <BaseModal
      :is-open="isDetailModalOpen"
      title="Detail Transaksi"
      size="md"
      @close="isDetailModalOpen = false"
    >
      <div v-if="selectedBorrowing" class="space-y-4">
        <div class="p-4 bg-gray-50 rounded-xl space-y-3">
          <div class="flex justify-between">
            <span class="text-gray-500">Member</span>
            <span class="font-medium">{{ selectedBorrowing.member?.name || 'N/A' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">ID Member</span>
            <span class="text-sm font-mono">{{ selectedBorrowing.member?.member_id || '-' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Buku</span>
            <span class="font-medium">{{ selectedBorrowing.book?.title || 'N/A' }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Penulis</span>
            <span>{{ selectedBorrowing.book?.author || '-' }}</span>
          </div>
          <div class="flex justify-between border-t border-gray-200 pt-3">
            <span class="text-gray-500">Tanggal Pinjam</span>
            <span>{{ formatDateDisplay(selectedBorrowing.borrow_date) }}</span>
          </div>
          <div class="flex justify-between">
            <span class="text-gray-500">Jatuh Tempo</span>
            <span>{{ formatDateDisplay(selectedBorrowing.due_date) }}</span>
          </div>
          <div v-if="selectedBorrowing.return_date" class="flex justify-between">
            <span class="text-gray-500">Tanggal Kembali</span>
            <span>{{ formatDateDisplay(selectedBorrowing.return_date) }}</span>
          </div>
          <div class="flex justify-between border-t border-gray-200 pt-3">
            <span class="text-gray-500">Status</span>
            <BaseBadge :variant="getStatusVariant(selectedBorrowing.status)">
              {{ getStatusLabel(selectedBorrowing.status) }}
            </BaseBadge>
          </div>
          <div v-if="selectedBorrowing.book_condition" class="flex justify-between">
            <span class="text-gray-500">Kondisi Buku</span>
            <BaseBadge :variant="getConditionVariant(selectedBorrowing.book_condition)">
              {{ getConditionLabel(selectedBorrowing.book_condition) }}
            </BaseBadge>
          </div>
          <div v-if="(selectedBorrowing.fine || 0) > 0" class="flex justify-between">
            <span class="text-gray-500">Denda</span>
            <span class="text-red-600 font-medium">{{ formatCurrency(selectedBorrowing.fine) }}</span>
          </div>
          <div v-if="selectedBorrowing.notes" class="border-t border-gray-200 pt-3">
            <span class="text-gray-500 text-sm">Catatan:</span>
            <p class="text-gray-700 mt-1 text-sm">{{ selectedBorrowing.notes }}</p>
          </div>
        </div>
      </div>

      <template #footer>
        <div class="flex justify-end">
          <BaseButton variant="secondary" @click="isDetailModalOpen = false">Tutup</BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- New Borrowing Modal -->
    <BaseModal
      :is-open="isNewBorrowingModalOpen"
      title="Peminjaman Baru"
      size="md"
      @close="isNewBorrowingModalOpen = false"
    >
      <div class="space-y-4">
        <BaseSelect
          v-model="newBorrowingMemberId"
          label="Pilih Member"
          :options="availableMembers"
          placeholder="Pilih member..."
          required
        />
        
        <BaseSelect
          v-model="newBorrowingBookId"
          label="Pilih Buku"
          :options="availableBooks"
          placeholder="Pilih buku..."
          required
        />

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1.5">Catatan (Opsional)</label>
          <textarea
            v-model="newBorrowingNotes"
            rows="2"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
            placeholder="Catatan peminjaman..."
          ></textarea>
        </div>

        <div class="p-4 bg-blue-50 border border-blue-200 rounded-xl">
          <p class="text-sm text-blue-600">
            Peminjaman akan dibuat dengan status <strong>pending</strong> dan perlu dikonfirmasi di halaman Konfirmasi.
          </p>
        </div>
      </div>

      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isNewBorrowingModalOpen = false">Batal</BaseButton>
          <BaseButton 
            :loading="isSaving" 
            :disabled="!newBorrowingMemberId || !newBorrowingBookId"
            @click="handleNewBorrowing"
          >
            <Plus class="w-4 h-4" />
            Buat Peminjaman
          </BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
