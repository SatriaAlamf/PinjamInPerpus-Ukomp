<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { confirmationService } from '@/services'
import { useBadgeStore } from '@/stores/badge'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, BaseSelect, SearchInput } from '@/components/common'
import { 
  Clock, 
  CheckCircle, 
  XCircle, 
  AlertTriangle, 
  CalendarPlus,
  BookOpen,
  User,
  UserPlus,
  RefreshCw,
  Mail,
  Phone,
  MapPin,
  ArrowLeftRight,
  BookMarked,
  RotateCcw
} from 'lucide-vue-next'
import { format, differenceInDays, parseISO, addDays } from 'date-fns'
import { id as localeId } from 'date-fns/locale'
import { useAuthStore } from '@/stores/auth'

const badgeStore = useBadgeStore()
const authStore = useAuthStore()

// State
type TabType = 'registrations' | 'borrowings' | 'returns' | 'extensions'
const activeTab = ref<TabType>('registrations')
const searchQuery = ref('')
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref('')
const successMessage = ref('')

// Data - using any[] for flexibility
const pendingRegistrations = ref<any[]>([])
const pendingBorrowings = ref<any[]>([])
const pendingReturns = ref<any[]>([])
const pendingExtensions = ref<any[]>([])

// Counts
const counts = ref({
  registrations: 0,
  borrowings: 0,
  returns: 0,
  extensions: 0,
  total: 0
})

// Modal states
const isApproveModalOpen = ref(false)
const isRejectModalOpen = ref(false)
const isDetailModalOpen = ref(false)

// Selected items
const selectedItem = ref<any>(null)
const selectedType = ref<TabType>('registrations')

// Form data
const rejectionReason = ref('')
const rejectionPhoto = ref('')
const bookCondition = ref<'good' | 'fair' | 'poor' | 'damaged' | 'lost'>('good')

// Fetch all confirmations
const fetchAllConfirmations = async () => {
  isLoading.value = true
  error.value = ''
  
  try {
    const response = await confirmationService.getAllConfirmations()
    if (response.success && response.data) {
      pendingRegistrations.value = response.data.registrations || []
      pendingBorrowings.value = response.data.borrowings || []
      pendingReturns.value = response.data.returns || []
      pendingExtensions.value = response.data.extensions || []
      counts.value = response.data.counts
    }
  } catch (err: any) {
    error.value = err.message || 'Gagal memuat data konfirmasi'
    console.error('Error fetching confirmations:', err)
  } finally {
    isLoading.value = false
  }
}

// Computed - filtered data based on search query
const filteredRegistrations = computed(() => {
  if (!searchQuery.value) return pendingRegistrations.value
  const query = searchQuery.value.toLowerCase()
  return pendingRegistrations.value.filter(m => 
    m.name.toLowerCase().includes(query) || 
    m.email.toLowerCase().includes(query) ||
    (m.nik && m.nik.toLowerCase().includes(query)) ||
    (m.institutional_number && m.institutional_number.toLowerCase().includes(query))
  )
})

const filteredBorrowings = computed(() => {
  if (!searchQuery.value) return pendingBorrowings.value
  const query = searchQuery.value.toLowerCase()
  return pendingBorrowings.value.filter(b => 
    b.member?.name?.toLowerCase().includes(query) || 
    b.book?.title?.toLowerCase().includes(query)
  )
})

const filteredReturns = computed(() => {
  if (!searchQuery.value) return pendingReturns.value
  const query = searchQuery.value.toLowerCase()
  return pendingReturns.value.filter(b => 
    b.member?.name?.toLowerCase().includes(query) || 
    b.book?.title?.toLowerCase().includes(query)
  )
})

const filteredExtensions = computed(() => {
  if (!searchQuery.value) return pendingExtensions.value
  const query = searchQuery.value.toLowerCase()
  return pendingExtensions.value.filter(e => 
    e.borrowing?.member?.name?.toLowerCase().includes(query) || 
    e.borrowing?.book?.title?.toLowerCase().includes(query)
  )
})

// Table columns
const registrationColumns = [
  { key: 'name', label: 'Nama', sortable: true },
  { key: 'email', label: 'Email' },
  { key: 'identity', label: 'NIK / NIS-NIM-NIP' },
  { key: 'type', label: 'Tipe', sortable: true },
  { key: 'phone', label: 'Telepon' },
  { key: 'created_at', label: 'Tanggal Daftar', sortable: true },
  { key: 'actions', label: 'Aksi', width: '200px' }
]

const borrowingColumns = [
  { key: 'member', label: 'Member', sortable: true },
  { key: 'book', label: 'Buku', sortable: true },
  { key: 'borrow_date', label: 'Tanggal Pinjam', sortable: true },
  { key: 'due_date', label: 'Jatuh Tempo', sortable: true },
  { key: 'actions', label: 'Aksi', width: '200px' }
]

const returnColumns = [
  { key: 'member', label: 'Member', sortable: true },
  { key: 'book', label: 'Buku', sortable: true },
  { key: 'borrow_date', label: 'Tanggal Pinjam', sortable: true },
  { key: 'due_date', label: 'Jatuh Tempo', sortable: true },
  { key: 'status_info', label: 'Status' },
  { key: 'fine', label: 'Denda' },
  { key: 'actions', label: 'Aksi', width: '200px' }
]

const extensionColumns = [
  { key: 'member', label: 'Member', sortable: true },
  { key: 'book', label: 'Buku', sortable: true },
  { key: 'currentDueDate', label: 'Jatuh Tempo Saat Ini', sortable: true },
  { key: 'extensionDays', label: 'Lama Perpanjangan' },
  { key: 'requestedDueDate', label: 'Jatuh Tempo Baru' },
  { key: 'reason', label: 'Alasan' },
  { key: 'actions', label: 'Aksi', width: '200px' }
]

const memberTypeLabels: Record<string, string> = {
  'Siswa': 'Siswa',
  'Mahasiswa': 'Mahasiswa',
  'Umum': 'Umum',
  'Dosen': 'Dosen'
}

const memberTypeColors: Record<string, 'info' | 'success' | 'default' | 'danger' | 'warning'> = {
  'Siswa': 'info',
  'Mahasiswa': 'info',
  'Umum': 'default',
  'Dosen': 'success'
}

const bookConditionOptions = [
  { value: 'good', label: 'Baik' },
  { value: 'fair', label: 'Cukup' },
  { value: 'poor', label: 'Kurang' },
  { value: 'damaged', label: 'Rusak' },
  { value: 'lost', label: 'Hilang' }
]

// Methods
const formatDate = (date: string) => {
  try {
    return format(new Date(date), 'dd MMM yyyy', { locale: localeId })
  } catch {
    return date
  }
}

const formatDateTime = (dateTime: string) => {
  try {
    return format(new Date(dateTime), 'dd MMM yyyy HH:mm', { locale: localeId })
  } catch {
    return dateTime
  }
}

const getDaysRemaining = (dueDate: string) => {
  const days = differenceInDays(parseISO(dueDate), new Date())
  if (days < 0) return `Telat ${Math.abs(days)} hari`
  if (days === 0) return 'Hari ini'
  return `${days} hari lagi`
}

const calculateNewDueDate = (currentDueDate: string, days: number) => {
  return format(addDays(parseISO(currentDueDate), days), 'dd MMM yyyy', { locale: localeId })
}

const clearMessages = () => {
  error.value = ''
  successMessage.value = ''
}

const countBadgeClass = (tab: TabType) => {
  const base = 'ml-2 inline-flex min-w-[1.5rem] h-6 px-2 items-center justify-center rounded-full text-xs font-semibold'
  return `${base} ${activeTab.value === tab ? 'bg-white/20 text-white' : 'bg-red-100 text-red-700 ring-1 ring-red-200'}`
}

// Open modals
const openApproveModal = (item: any, type: TabType) => {
  selectedItem.value = item
  selectedType.value = type
  bookCondition.value = 'good'
  isApproveModalOpen.value = true
  clearMessages()
}

const openRejectModal = (item: any, type: TabType) => {
  selectedItem.value = item
  selectedType.value = type
  rejectionReason.value = ''
  isRejectModalOpen.value = true
  clearMessages()
}

const openDetailModal = (item: any, type: TabType) => {
  selectedItem.value = item
  selectedType.value = type
  isDetailModalOpen.value = true
}

// Permission per tab: tombol aksi hanya muncul bila diizinkan backend.
const APPROVE_PERMISSIONS: Record<TabType, string> = {
  registrations: 'members.approve',
  borrowings: 'borrowings.approve',
  returns: 'borrowings.return.approve',
  extensions: 'extensions.approve'
}

const REJECT_PERMISSIONS: Record<TabType, string> = {
  registrations: 'members.reject',
  borrowings: 'borrowings.reject',
  returns: 'borrowings.return.approve',
  extensions: 'extensions.reject'
}

const canApprove = (type: TabType) => authStore.hasPermission(APPROVE_PERMISSIONS[type])
const canReject = (type: TabType) => authStore.hasPermission(REJECT_PERMISSIONS[type])

// Handle approve actions
const handleApprove = async () => {
  if (!selectedItem.value) return
  
  isSaving.value = true
  clearMessages()
  
  try {
    let response: any
    
    switch (selectedType.value) {
      case 'registrations':
        response = await confirmationService.approveMember(selectedItem.value.id)
        break
      case 'borrowings':
        response = await confirmationService.confirmBorrowing(selectedItem.value.id, { 
          book_condition: bookCondition.value 
        })
        break
      case 'returns':
        response = await confirmationService.confirmReturn(selectedItem.value.id, { 
          book_condition: bookCondition.value 
        })
        break
      case 'extensions':
        response = await confirmationService.approveExtension(selectedItem.value.id)
        break
    }
    
    if (response?.success) {
      successMessage.value = getApproveSuccessMessage()
      await fetchAllConfirmations()
      badgeStore.fetchConfirmationCount()
      isApproveModalOpen.value = false
      selectedItem.value = null
    } else {
      error.value = response?.message || 'Gagal menyetujui'
    }
  } catch (err: any) {
    error.value = err.message || 'Gagal menyetujui'
  } finally {
    isSaving.value = false
  }
}

// Handle reject actions
const handleReject = async () => {
  if (!selectedItem.value || !rejectionReason.value) return
  
  isSaving.value = true
  clearMessages()
  
  try {
    let response: any
    
    switch (selectedType.value) {
      case 'registrations':
        response = await confirmationService.rejectMember(selectedItem.value.id, { 
          reason: rejectionReason.value 
        })
        break
      case 'borrowings':
        response = await confirmationService.rejectBorrowing(selectedItem.value.id, { 
          reason: rejectionReason.value 
        })
        break
      case 'returns':
        response = await confirmationService.rejectReturn(selectedItem.value.id, { 
          reason: rejectionReason.value 
        })
        break
      case 'extensions':
        response = await confirmationService.rejectExtension(selectedItem.value.id, { 
          reason: rejectionReason.value 
        })
        break
    }
    
    if (response?.success) {
      successMessage.value = getRejectSuccessMessage()
      await fetchAllConfirmations()
      badgeStore.fetchConfirmationCount()
      isRejectModalOpen.value = false
      selectedItem.value = null
      rejectionReason.value = ''
    } else {
      error.value = response?.message || 'Gagal menolak'
    }
  } catch (err: any) {
    error.value = err.message || 'Gagal menolak'
  } finally {
    isSaving.value = false
  }
}

const getApproveSuccessMessage = () => {
  switch (selectedType.value) {
    case 'registrations': return 'Pendaftaran anggota berhasil disetujui'
    case 'borrowings': return 'Peminjaman berhasil dikonfirmasi'
    case 'returns': return 'Pengembalian berhasil dikonfirmasi'
    case 'extensions': return 'Perpanjangan berhasil disetujui'
    default: return 'Berhasil disetujui'
  }
}

const getRejectSuccessMessage = () => {
  switch (selectedType.value) {
    case 'registrations': return 'Pendaftaran anggota ditolak'
    case 'borrowings': return 'Peminjaman ditolak'
    case 'returns': return 'Permintaan pengembalian ditolak'
    case 'extensions': return 'Perpanjangan ditolak'
    default: return 'Berhasil ditolak'
  }
}

const getModalTitle = (approve: boolean) => {
  const action = approve ? 'Setujui' : 'Tolak'
  switch (selectedType.value) {
    case 'registrations': return `${action} Pendaftaran`
    case 'borrowings': return `${action} Peminjaman`
    case 'returns': return `${action} Pengembalian`
    case 'extensions': return `${action} Perpanjangan`
    default: return action
  }
}

// On mounted
onMounted(() => {
  fetchAllConfirmations()
})
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Konfirmasi</h1>
        <p class="text-gray-500">Kelola permintaan registrasi, peminjaman, pengembalian, dan perpanjangan</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" @click="fetchAllConfirmations" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
      </div>
    </div>

    <!-- Success Message -->
    <div v-if="successMessage" class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-600">
      {{ successMessage }}
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <BaseCard class="!p-4 cursor-pointer hover:shadow-md transition-shadow" @click="activeTab = 'registrations'">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-purple-100 rounded-xl">
            <UserPlus class="w-6 h-6 text-purple-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Pendaftaran</p>
            <p class="text-2xl font-bold text-gray-900">{{ counts.registrations }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="!p-4 cursor-pointer hover:shadow-md transition-shadow" @click="activeTab = 'borrowings'">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-blue-100 rounded-xl">
            <BookMarked class="w-6 h-6 text-blue-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Peminjaman</p>
            <p class="text-2xl font-bold text-gray-900">{{ counts.borrowings }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="!p-4 cursor-pointer hover:shadow-md transition-shadow" @click="activeTab = 'returns'">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-green-100 rounded-xl">
            <RotateCcw class="w-6 h-6 text-green-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Pengembalian</p>
            <p class="text-2xl font-bold text-gray-900">{{ counts.returns }}</p>
          </div>
        </div>
      </BaseCard>
      
      <BaseCard class="!p-4 cursor-pointer hover:shadow-md transition-shadow" @click="activeTab = 'extensions'">
        <div class="flex items-center gap-4">
          <div class="p-3 bg-amber-100 rounded-xl">
            <CalendarPlus class="w-6 h-6 text-amber-600" />
          </div>
          <div>
            <p class="text-sm text-gray-500">Perpanjangan</p>
            <p class="text-2xl font-bold text-gray-900">{{ counts.extensions }}</p>
          </div>
        </div>
      </BaseCard>
    </div>

    <!-- Tabs -->
    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4 sm:items-center sm:justify-between">
        <!-- Tab buttons -->
        <div class="flex flex-wrap gap-2">
          <BaseButton 
            :variant="activeTab === 'registrations' ? 'primary' : 'ghost'"
            size="sm"
            @click="activeTab = 'registrations'"
          >
            <UserPlus class="w-4 h-4" />
            Pendaftaran
            <span v-if="counts.registrations > 0" :class="countBadgeClass('registrations')">
              {{ counts.registrations }}
            </span>
          </BaseButton>
          <BaseButton 
            :variant="activeTab === 'borrowings' ? 'primary' : 'ghost'"
            size="sm"
            @click="activeTab = 'borrowings'"
          >
            <BookMarked class="w-4 h-4" />
            Peminjaman
            <span v-if="counts.borrowings > 0" :class="countBadgeClass('borrowings')">
              {{ counts.borrowings }}
            </span>
          </BaseButton>
          <BaseButton 
            :variant="activeTab === 'returns' ? 'primary' : 'ghost'"
            size="sm"
            @click="activeTab = 'returns'"
          >
            <RotateCcw class="w-4 h-4" />
            Pengembalian
            <span v-if="counts.returns > 0" :class="countBadgeClass('returns')">
              {{ counts.returns }}
            </span>
          </BaseButton>
          <BaseButton 
            :variant="activeTab === 'extensions' ? 'primary' : 'ghost'"
            size="sm"
            @click="activeTab = 'extensions'"
          >
            <CalendarPlus class="w-4 h-4" />
            Perpanjangan
            <span v-if="counts.extensions > 0" :class="countBadgeClass('extensions')">
              {{ counts.extensions }}
            </span>
          </BaseButton>
        </div>
        
        <!-- Search -->
        <div class="w-full sm:w-64">
          <SearchInput v-model="searchQuery" placeholder="Cari..." />
        </div>
      </div>
    </BaseCard>

    <!-- Registrations Table -->
    <BaseCard v-show="activeTab === 'registrations'" :no-padding="true">
      <div v-if="filteredRegistrations.length === 0 && !isLoading" class="p-8 text-center">
        <UserPlus class="w-12 h-12 text-gray-300 mx-auto mb-4" />
        <p class="text-gray-500">Tidak ada pendaftaran yang menunggu persetujuan</p>
      </div>
      <DataTable v-else :columns="registrationColumns" :data="filteredRegistrations" :loading="isLoading">
        <template #name="{ row }">
          <div class="font-medium text-gray-900">{{ row.name }}</div>
        </template>
        
        <template #identity="{ row }">
          <div class="space-y-0.5">
            <div class="font-mono text-sm text-gray-900">{{ row.nik || '-' }}</div>
            <div v-if="row.institutional_number" class="text-xs text-gray-500">
              {{ row.institutional_type }}: {{ row.institutional_number }}
            </div>
          </div>
        </template>
        
        <template #type="{ row }">
          <BaseBadge :variant="memberTypeColors[row.type] || 'default'">
            {{ memberTypeLabels[row.type] || row.type }}
          </BaseBadge>
        </template>
        
        <template #created_at="{ row }">
          <span class="text-gray-600">{{ formatDateTime(row.created_at) }}</span>
        </template>
        
        <template #actions="{ row }">
          <div class="flex items-center gap-2">
            <BaseButton v-if="canApprove('registrations')" size="sm" variant="primary" @click.stop="openApproveModal(row, 'registrations')">
              <CheckCircle class="w-4 h-4" />
              Setujui
            </BaseButton>
            <BaseButton v-if="canReject('registrations')" size="sm" variant="secondary" @click.stop="openRejectModal(row, 'registrations')">
              <XCircle class="w-4 h-4" />
              Tolak
            </BaseButton>
          </div>
        </template>
      </DataTable>
    </BaseCard>

    <!-- Borrowings Table -->
    <BaseCard v-show="activeTab === 'borrowings'" :no-padding="true">
      <div v-if="filteredBorrowings.length === 0 && !isLoading" class="p-8 text-center">
        <BookMarked class="w-12 h-12 text-gray-300 mx-auto mb-4" />
        <p class="text-gray-500">Tidak ada permintaan peminjaman yang menunggu konfirmasi</p>
      </div>
      <DataTable v-else :columns="borrowingColumns" :data="filteredBorrowings" :loading="isLoading">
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
          <span class="text-gray-600">{{ formatDate(row.borrow_date) }}</span>
        </template>
        
        <template #due_date="{ row }">
          <span class="text-gray-600">{{ formatDate(row.due_date) }}</span>
        </template>
        
        <template #actions="{ row }">
          <div class="flex items-center gap-2">
            <BaseButton v-if="canApprove('borrowings')" size="sm" variant="primary" @click.stop="openApproveModal(row, 'borrowings')">
              <CheckCircle class="w-4 h-4" />
              Konfirmasi
            </BaseButton>
            <BaseButton v-if="canReject('borrowings')" size="sm" variant="secondary" @click.stop="openRejectModal(row, 'borrowings')">
              <XCircle class="w-4 h-4" />
              Tolak
            </BaseButton>
          </div>
        </template>
      </DataTable>
    </BaseCard>

    <!-- Returns Table -->
    <BaseCard v-show="activeTab === 'returns'" :no-padding="true">
      <div v-if="filteredReturns.length === 0 && !isLoading" class="p-8 text-center">
        <RotateCcw class="w-12 h-12 text-gray-300 mx-auto mb-4" />
        <p class="text-gray-500">Tidak ada permintaan pengembalian yang menunggu konfirmasi</p>
      </div>
      <DataTable v-else :columns="returnColumns" :data="filteredReturns" :loading="isLoading">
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
          <span class="text-gray-600">{{ formatDate(row.borrow_date) }}</span>
        </template>
        
        <template #due_date="{ row }">
          <div>
            <div>{{ formatDate(row.due_date) }}</div>
            <div :class="[
              'text-xs mt-0.5',
              row.is_overdue ? 'text-red-500 font-medium' : 'text-gray-400'
            ]">
              {{ getDaysRemaining(row.due_date) }}
            </div>
          </div>
        </template>
        
        <template #status_info="{ row }">
          <BaseBadge :variant="row.is_overdue ? 'danger' : 'success'">
            {{ row.is_overdue ? 'Terlambat' : 'Tepat Waktu' }}
          </BaseBadge>
        </template>
        
        <template #fine="{ row }">
          <span :class="row.calculated_fine > 0 ? 'text-red-600 font-medium' : 'text-gray-500'">
            {{ row.calculated_fine > 0 ? 'Rp ' + row.calculated_fine?.toLocaleString('id-ID') : '-' }}
          </span>
        </template>
        
        <template #actions="{ row }">
          <div class="flex items-center gap-2">
            <BaseButton v-if="canApprove('returns')" size="sm" variant="primary" @click.stop="openApproveModal(row, 'returns')">
              <CheckCircle class="w-4 h-4" />
              Konfirmasi
            </BaseButton>
            <BaseButton v-if="canReject('returns')" size="sm" variant="secondary" @click.stop="openRejectModal(row, 'returns')">
              <XCircle class="w-4 h-4" />
              Tolak
            </BaseButton>
          </div>
        </template>
      </DataTable>
    </BaseCard>

    <!-- Extensions Table -->
    <BaseCard v-show="activeTab === 'extensions'" :no-padding="true">
      <div v-if="filteredExtensions.length === 0 && !isLoading" class="p-8 text-center">
        <CalendarPlus class="w-12 h-12 text-gray-300 mx-auto mb-4" />
        <p class="text-gray-500">Tidak ada permintaan perpanjangan yang menunggu persetujuan</p>
      </div>
      <DataTable v-else :columns="extensionColumns" :data="filteredExtensions" :loading="isLoading">
        <template #member="{ row }">
          <div>
            <div class="font-medium text-gray-900">{{ row.borrowing?.member?.name || 'N/A' }}</div>
            <div class="text-xs text-gray-500">{{ row.borrowing?.member?.member_id || '' }}</div>
          </div>
        </template>
        
        <template #book="{ row }">
          <div class="text-gray-600">{{ row.borrowing?.book?.title || 'N/A' }}</div>
        </template>
        
        <template #currentDueDate="{ row }">
          <div>
            <div>{{ formatDate(row.borrowing?.due_date || row.current_due_date || '') }}</div>
            <div class="text-xs text-gray-400 mt-0.5">
              {{ getDaysRemaining(row.borrowing?.due_date || row.current_due_date || new Date().toISOString()) }}
            </div>
          </div>
        </template>
        
        <template #extensionDays="{ row }">
          <BaseBadge variant="info">
            +{{ row.requested_days || row.extension_days || 7 }} hari
          </BaseBadge>
        </template>
        
        <template #requestedDueDate="{ row }">
          <div class="font-medium text-gray-900">
            {{ row.new_due_date ? formatDate(row.new_due_date) : calculateNewDueDate(row.borrowing?.due_date || row.current_due_date || '', row.requested_days || row.extension_days || 7) }}
          </div>
        </template>
        
        <template #reason="{ row }">
          <div class="text-sm text-gray-600 max-w-xs truncate" :title="row.reason">
            {{ row.reason || '-' }}
          </div>
        </template>
        
        <template #actions="{ row }">
          <div class="flex items-center gap-2">
            <BaseButton v-if="canApprove('extensions')" size="sm" variant="primary" @click.stop="openApproveModal(row, 'extensions')">
              <CheckCircle class="w-4 h-4" />
              Setujui
            </BaseButton>
            <BaseButton v-if="canReject('extensions')" size="sm" variant="secondary" @click.stop="openRejectModal(row, 'extensions')">
              <XCircle class="w-4 h-4" />
              Tolak
            </BaseButton>
          </div>
        </template>
      </DataTable>
    </BaseCard>

    <!-- Approve Modal -->
    <BaseModal
      :is-open="isApproveModalOpen"
      :title="getModalTitle(true)"
      size="md"
      @close="isApproveModalOpen = false"
    >
      <div class="space-y-6">
        <!-- Success message -->
        <div class="p-4 bg-green-50 border border-green-200 rounded-xl">
          <div class="flex items-center gap-2 text-green-700 mb-2">
            <CheckCircle class="w-5 h-5" />
            <span class="font-medium">Konfirmasi Persetujuan</span>
          </div>
          <p class="text-sm text-green-600">
            <template v-if="selectedType === 'registrations'">
              Member akan menerima notifikasi bahwa pendaftarannya telah disetujui.
            </template>
            <template v-else-if="selectedType === 'borrowings'">
              Peminjaman akan diaktifkan dan member dapat membawa buku.
            </template>
            <template v-else-if="selectedType === 'returns'">
              Buku akan ditandai sebagai dikembalikan dan denda (jika ada) akan dikalkulasi.
            </template>
            <template v-else-if="selectedType === 'extensions'">
              Tanggal jatuh tempo peminjaman akan diperpanjang sesuai permintaan.
            </template>
          </p>
        </div>

        <!-- Detail info -->
        <div class="p-4 bg-gray-50 rounded-xl space-y-3">
          <!-- Registrations detail -->
          <template v-if="selectedType === 'registrations' && selectedItem">
            <div class="flex justify-between">
              <span class="text-gray-500">Nama</span>
              <span class="font-medium">{{ selectedItem.name }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Email</span>
              <span>{{ selectedItem.email }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Tipe</span>
              <BaseBadge :variant="memberTypeColors[selectedItem.type] || 'default'">
                {{ memberTypeLabels[selectedItem.type] || selectedItem.type }}
              </BaseBadge>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Telepon</span>
              <span>{{ selectedItem.phone }}</span>
            </div>
          </template>

          <!-- Borrowings/Returns detail -->
          <template v-if="(selectedType === 'borrowings' || selectedType === 'returns') && selectedItem">
            <div class="flex justify-between">
              <span class="text-gray-500">Member</span>
              <span class="font-medium">{{ selectedItem.member?.name }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Buku</span>
              <span>{{ selectedItem.book?.title }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Jatuh Tempo</span>
              <span>{{ formatDate(selectedItem.due_date) }}</span>
            </div>
            <template v-if="selectedType === 'returns' && selectedItem.calculated_fine > 0">
              <div class="flex justify-between border-t border-gray-200 pt-3">
                <span class="text-gray-500">Denda</span>
                <span class="font-medium text-red-600">Rp {{ selectedItem.calculated_fine?.toLocaleString('id-ID') }}</span>
              </div>
            </template>
          </template>

          <!-- Extensions detail -->
          <template v-if="selectedType === 'extensions' && selectedItem">
            <div class="flex justify-between">
              <span class="text-gray-500">Member</span>
              <span class="font-medium">{{ selectedItem.borrowing?.member?.name }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Buku</span>
              <span>{{ selectedItem.borrowing?.book?.title }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Jatuh Tempo Saat Ini</span>
              <span>{{ formatDate(selectedItem.borrowing?.due_date || selectedItem.current_due_date || '') }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Perpanjangan</span>
              <span class="font-medium text-primary-600">+{{ selectedItem.requested_days || selectedItem.extension_days || 7 }} hari</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Jatuh Tempo Baru</span>
              <span class="font-medium text-green-600">
                {{ selectedItem.new_due_date ? formatDate(selectedItem.new_due_date) : calculateNewDueDate(selectedItem.borrowing?.due_date || selectedItem.current_due_date || '', selectedItem.requested_days || selectedItem.extension_days || 7) }}
              </span>
            </div>
            <div v-if="selectedItem.reason" class="pt-3 border-t border-gray-200">
              <span class="text-gray-500 text-sm">Alasan:</span>
              <p class="text-gray-700 mt-1">{{ selectedItem.reason }}</p>
            </div>
          </template>
        </div>

        <!-- Book condition (for borrowings and returns) -->
        <template v-if="selectedType === 'borrowings' || selectedType === 'returns'">
          <BaseSelect
            v-model="bookCondition"
            label="Kondisi Buku"
            :options="bookConditionOptions"
          />
        </template>
      </div>

      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isApproveModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="handleApprove">
            <CheckCircle class="w-4 h-4" />
            Setujui
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Reject Modal -->
    <BaseModal
      :is-open="isRejectModalOpen"
      :title="getModalTitle(false)"
      size="md"
      @close="isRejectModalOpen = false"
    >
      <div class="space-y-6">
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl">
          <div class="flex items-center gap-2 text-red-700 mb-2">
            <AlertTriangle class="w-5 h-5" />
            <span class="font-medium">Konfirmasi Penolakan</span>
          </div>
          <p class="text-sm text-red-600">
            <template v-if="selectedType === 'registrations'">
              Member akan menerima notifikasi bahwa pendaftarannya ditolak dengan alasan yang diberikan.
            </template>
            <template v-else-if="selectedType === 'borrowings'">
              Peminjaman akan dibatalkan dan member akan menerima notifikasi penolakan.
            </template>
            <template v-else-if="selectedType === 'returns'">
              Permintaan pengembalian akan ditolak dan member harus membawa buku ke perpustakaan.
            </template>
            <template v-else-if="selectedType === 'extensions'">
              Perpanjangan akan ditolak dan member harus mengembalikan buku sesuai jadwal semula.
            </template>
          </p>
        </div>

        <!-- Detail info -->
        <div class="p-4 bg-gray-50 rounded-xl space-y-3">
          <!-- Registrations detail -->
          <template v-if="selectedType === 'registrations' && selectedItem">
            <div class="flex justify-between">
              <span class="text-gray-500">Nama</span>
              <span class="font-medium">{{ selectedItem.name }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Email</span>
              <span>{{ selectedItem.email }}</span>
            </div>
          </template>

          <!-- Borrowings/Returns detail -->
          <template v-if="(selectedType === 'borrowings' || selectedType === 'returns') && selectedItem">
            <div class="flex justify-between">
              <span class="text-gray-500">Member</span>
              <span class="font-medium">{{ selectedItem.member?.name }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Buku</span>
              <span>{{ selectedItem.book?.title }}</span>
            </div>
          </template>

          <!-- Extensions detail -->
          <template v-if="selectedType === 'extensions' && selectedItem">
            <div class="flex justify-between">
              <span class="text-gray-500">Member</span>
              <span class="font-medium">{{ selectedItem.borrowing?.member?.name }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Buku</span>
              <span>{{ selectedItem.borrowing?.book?.title }}</span>
            </div>
            <div class="flex justify-between">
              <span class="text-gray-500">Perpanjangan</span>
              <span>{{ selectedItem.requested_days || selectedItem.extension_days || 7 }} hari</span>
            </div>
          </template>
        </div>

        <BaseInput
          v-model="rejectionReason"
          label="Alasan Penolakan"
          placeholder="Masukkan alasan penolakan..."
          required
        />
      </div>

      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isRejectModalOpen = false">Batal</BaseButton>
          <BaseButton 
            variant="primary" 
            class="!bg-red-600 hover:!bg-red-700"
            :loading="isSaving" 
            :disabled="!rejectionReason"
            @click="handleReject"
          >
            <XCircle class="w-4 h-4" />
            Tolak
          </BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
