<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { memberService } from '@/services'
import type { Member } from '@/types'
import type { MemberFormData } from '@/services/memberService'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, BaseSelect, SearchInput, ConfirmDialog } from '@/components/common'
import { Plus, Edit, Trash2, QrCode, Eye, Download, Ban, CheckCircle, RefreshCw, DollarSign, FileText, CreditCard } from 'lucide-vue-next'
import QrcodeVue from 'qrcode.vue'
import { format } from 'date-fns'
import { id as localeId } from 'date-fns/locale'

// State
const members = ref<Member[]>([])
const searchQuery = ref('')
const statusFilter = ref('')
const typeFilter = ref('')
const isFormModalOpen = ref(false)
const isDetailModalOpen = ref(false)
const isQRModalOpen = ref(false)
const isDeleteDialogOpen = ref(false)
const isBlockDialogOpen = ref(false)
const isFineModalOpen = ref(false)
const isFineDetailModalOpen = ref(false)
const editingMember = ref<Member | null>(null)
const selectedMember = ref<Member | null>(null)
const isLoading = ref(false)
const isSaving = ref(false)
const isLoadingFines = ref(false)
const isPayingFine = ref(false)
const error = ref<string | null>(null)
const qrPassword = ref('')

// Fine payment state
const finePaymentAmount = ref<number>(0)
const paymentMethod = ref<'cash' | 'transfer'>('cash')
const paymentNotes = ref('')
const fineDetails = ref<any>(null)

// Pagination
const currentPage = ref(1)
const totalPages = ref(1)
const perPage = ref(15)

// Form state
const formData = ref<MemberFormData>({
  nim_nip: '',
  name: '',
  email: '',
  password: '',
  phone: '',
  address: '',
  type: 'mahasiswa'
})

// Fetch members
const fetchMembers = async () => {
  isLoading.value = true
  error.value = null
  
  try {
    const response = await memberService.getMembers({
      search: searchQuery.value || undefined,
      status: statusFilter.value || undefined,
      type: typeFilter.value || undefined,
      page: currentPage.value,
      per_page: perPage.value
    })
    
    if (response.success) {
      members.value = response.data
      totalPages.value = response.pagination?.last_page || 1
    }
  } catch (err: any) {
    console.error('Error fetching members:', err)
    error.value = 'Gagal memuat data member'
  } finally {
    isLoading.value = false
  }
}

onMounted(() => {
  fetchMembers()
})

// Watch for filter changes
watch([searchQuery, statusFilter, typeFilter], () => {
  currentPage.value = 1
  fetchMembers()
})

// Options
const typeOptions = [
  { value: 'Siswa', label: 'Siswa' },
  { value: 'Mahasiswa', label: 'Mahasiswa' },
  { value: 'Dosen', label: 'Dosen' },
  { value: 'Umum', label: 'Umum' }
]

const statusOptions = [
  { value: '', label: 'Semua Status' },
  { value: 'active', label: 'Aktif' },
  { value: 'blocked', label: 'Diblokir' }
]

const columns = [
  { key: 'photo', label: 'Foto', width: '60px' },
  { key: 'member_id', label: 'ID Anggota' },
  { key: 'name', label: 'Nama', sortable: true },
  { key: 'email', label: 'Email', sortable: true },
  { key: 'nim_nip', label: 'NIM/NIP' },
  { key: 'type', label: 'Tipe', sortable: true },
  { key: 'status', label: 'Status', sortable: true },
  { key: 'fines', label: 'Denda', sortable: true },
  { key: 'qr', label: 'QR' },
  { key: 'actions', label: 'Aksi', width: '150px' }
]

// Methods
const openAddModal = () => {
  editingMember.value = null
  formData.value = {
    nim_nip: '',
    name: '',
    email: '',
    password: '',
    phone: '',
    address: '',
    type: 'Mahasiswa'
  }
  isFormModalOpen.value = true
}

const openEditModal = (member: Member) => {
  editingMember.value = member
  formData.value = {
    nim_nip: member.nim_nip,
    name: member.name,
    email: member.email,
    phone: member.phone || '',
    address: member.address || '',
    type: (member.type || member.member_type || 'Mahasiswa') as 'Siswa' | 'Mahasiswa' | 'Dosen' | 'Umum',
    photo: member.photo || ''
  }
  isFormModalOpen.value = true
}

const openDetailModal = (member: Member) => {
  selectedMember.value = member
  isDetailModalOpen.value = true
}

const openQRModal = (member: Member) => {
  selectedMember.value = member
  qrPassword.value = ''
  isQRModalOpen.value = true
}

const confirmDelete = (member: Member) => {
  selectedMember.value = member
  isDeleteDialogOpen.value = true
}

const confirmToggleBlock = (member: Member) => {
  selectedMember.value = member
  isBlockDialogOpen.value = true
}

const handleSave = async () => {
  isSaving.value = true
  error.value = null
  
  try {
    if (editingMember.value) {
      await memberService.updateMember(editingMember.value.id, formData.value)
    } else {
      await memberService.createMember(formData.value)
    }
    
    isFormModalOpen.value = false
    fetchMembers()
  } catch (err: any) {
    console.error('Error saving member:', err)
    error.value = err.response?.data?.message || 'Gagal menyimpan data member'
  } finally {
    isSaving.value = false
  }
}

const handleDelete = async () => {
  if (!selectedMember.value) return
  
  try {
    await memberService.deleteMember(selectedMember.value.id)
    isDeleteDialogOpen.value = false
    fetchMembers()
  } catch (err: any) {
    console.error('Error deleting member:', err)
    error.value = err.response?.data?.message || 'Gagal menghapus member'
  }
}

const handleToggleBlock = async () => {
  if (!selectedMember.value) return
  
  try {
    const newStatus = selectedMember.value.status === 'active' ? 'blocked' : 'active'
    await memberService.updateStatus(selectedMember.value.id, newStatus)
    isBlockDialogOpen.value = false
    fetchMembers()
  } catch (err: any) {
    console.error('Error updating status:', err)
    error.value = err.response?.data?.message || 'Gagal mengubah status member'
  }
}

// Fine methods
const openFineModal = (member: Member) => {
  selectedMember.value = member
  finePaymentAmount.value = member.total_fines || 0
  paymentMethod.value = 'cash'
  paymentNotes.value = ''
  isFineModalOpen.value = true
}

const openFineDetailModal = async (member: Member) => {
  selectedMember.value = member
  isFineDetailModalOpen.value = true
  isLoadingFines.value = true
  fineDetails.value = null
  
  try {
    const response = await memberService.getFineDetails(member.id)
    if (response.success) {
      fineDetails.value = response.data
    }
  } catch (err: any) {
    console.error('Error loading fine details:', err)
    error.value = 'Gagal memuat detail denda'
  } finally {
    isLoadingFines.value = false
  }
}

const handlePayFine = async () => {
  if (!selectedMember.value || finePaymentAmount.value <= 0) return
  
  isPayingFine.value = true
  error.value = null
  
  try {
    await memberService.payFine(selectedMember.value.id, {
      amount: finePaymentAmount.value,
      payment_method: paymentMethod.value,
      notes: paymentNotes.value || undefined
    })
    isFineModalOpen.value = false
    fetchMembers()
  } catch (err: any) {
    console.error('Error paying fine:', err)
    error.value = err.response?.data?.message || 'Gagal memproses pembayaran denda'
  } finally {
    isPayingFine.value = false
  }
}

const paymentMethodOptions = [
  { value: 'cash', label: 'Tunai' },
  { value: 'transfer', label: 'Transfer' }
]

const getConditionLabel = (condition: string) => {
  const labels: Record<string, string> = {
    'good': 'Baik',
    'fair': 'Cukup Baik',
    'poor': 'Kurang Baik',
    'damaged': 'Rusak',
    'lost': 'Hilang'
  }
  return labels[condition] || condition
}

const getConditionColor = (condition: string) => {
  const colors: Record<string, string> = {
    'good': 'text-green-600',
    'fair': 'text-blue-600',
    'poor': 'text-amber-600',
    'damaged': 'text-red-600',
    'lost': 'text-red-700'
  }
  return colors[condition] || 'text-gray-600'
}

const getQRData = (member: Member) => {
  const data: Record<string, any> = {
    type: 'member',
    id: member.id,
    member_id: member.member_id || member.memberID,
    name: member.name,
    email: member.email
  }
  if (qrPassword.value) {
    data.password = qrPassword.value
  }
  return JSON.stringify(data)
}

const downloadQR = () => {
  const canvas = document.querySelector('#qr-canvas canvas') as HTMLCanvasElement
  if (canvas && selectedMember.value) {
    const link = document.createElement('a')
    link.download = `QR-${selectedMember.value.member_id || selectedMember.value.memberID}.png`
    link.href = canvas.toDataURL('image/png')
    link.click()
  }
}

const getTypeLabel = (type: string) => {
  const labels: Record<string, string> = {
    'mahasiswa': 'Mahasiswa',
    'dosen': 'Dosen',
    'staff': 'Staff',
    'umum': 'Umum'
  }
  return labels[type] || type
}

const getStatusVariant = (status: string): 'success' | 'warning' | 'info' | 'danger' | 'default' => {
  const variants: Record<string, 'success' | 'warning' | 'info' | 'danger' | 'default'> = {
    'active': 'success',
    'blocked': 'danger',
    'pending': 'warning'
  }
  return variants[status] || 'default'
}

const getStatusLabel = (status: string) => {
  const labels: Record<string, string> = {
    'active': 'Aktif',
    'blocked': 'Diblokir',
    'pending': 'Pending'
  }
  return labels[status] || status
}

const formatCurrency = (value: number) => new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(value)
const formatDate = (date: string) => format(new Date(date), 'dd MMM yyyy', { locale: localeId })
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Manajemen Member</h1>
        <p class="text-gray-500">Kelola anggota perpustakaan</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" @click="fetchMembers" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton @click="openAddModal">
          <Plus class="w-4 h-4" />
          Tambah Member
        </BaseButton>
      </div>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <!-- Filters -->
    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari nama, email, atau NIM/NIP..." />
        </div>
        <div class="sm:w-40">
          <BaseSelect v-model="statusFilter" :options="statusOptions" />
        </div>
        <div class="sm:w-40">
          <BaseSelect v-model="typeFilter" :options="[{ value: '', label: 'Semua Tipe' }, ...typeOptions]" />
        </div>
      </div>
    </BaseCard>

    <!-- Data Table -->
    <BaseCard :no-padding="true">
      <DataTable :columns="columns" :data="members" :loading="isLoading">
        <template #photo="{ row }">
          <img 
            :src="row.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(row.name)}&background=10b981&color=fff`" 
            :alt="row.name" 
            class="w-10 h-10 rounded-full object-cover" 
          />
        </template>
        
        <template #member_id="{ row }">
          <span class="font-mono text-sm font-medium text-primary-600">{{ row.member_id || '-' }}</span>
        </template>
        
        <template #name="{ row }">
          <div class="font-medium text-gray-900">{{ row.name }}</div>
          <div class="text-sm text-gray-500">{{ row.phone || '-' }}</div>
        </template>
        
        <template #type="{ row }">
          <BaseBadge>{{ getTypeLabel(row.type) }}</BaseBadge>
        </template>
        
        <template #status="{ row }">
          <BaseBadge :variant="getStatusVariant(row.status)">
            {{ getStatusLabel(row.status) }}
          </BaseBadge>
        </template>
        
        <template #fines="{ row }">
          <div class="flex items-center gap-2">
            <span :class="(row.total_fines || 0) > 0 ? 'text-red-600 font-medium' : 'text-gray-500'">
              {{ (row.total_fines || 0) > 0 ? formatCurrency(row.total_fines) : '-' }}
            </span>
            <BaseButton 
              v-if="(row.total_fines || 0) > 0" 
              variant="ghost" 
              size="sm" 
              @click.stop="openFineModal(row)"
              title="Bayar Denda"
            >
              <DollarSign class="w-4 h-4 text-green-600" />
            </BaseButton>
            <BaseButton
              v-if="(row.total_fines || 0) > 0"
              variant="ghost"
              size="sm"
              @click.stop="openFineDetailModal(row)"
              title="Detail Denda"
            >
              <FileText class="w-4 h-4 text-blue-600" />
            </BaseButton>
          </div>
        </template>
        
        <template #qr="{ row }">
          <BaseButton variant="ghost" size="sm" @click.stop="openQRModal(row)">
            <QrCode class="w-4 h-4" />
          </BaseButton>
        </template>
        
        <template #actions="{ row }">
          <div class="flex items-center gap-1">
            <BaseButton variant="ghost" size="sm" @click.stop="openDetailModal(row)">
              <Eye class="w-4 h-4" />
            </BaseButton>
            <BaseButton variant="ghost" size="sm" @click.stop="openEditModal(row)">
              <Edit class="w-4 h-4" />
            </BaseButton>
            <BaseButton variant="ghost" size="sm" @click.stop="confirmToggleBlock(row)">
              <Ban v-if="row.status === 'active'" class="w-4 h-4 text-amber-500" />
              <CheckCircle v-else class="w-4 h-4 text-green-500" />
            </BaseButton>
            <BaseButton variant="ghost" size="sm" @click.stop="confirmDelete(row)">
              <Trash2 class="w-4 h-4 text-red-500" />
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
          @click="currentPage--; fetchMembers()"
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
          @click="currentPage++; fetchMembers()"
        >
          Selanjutnya
        </BaseButton>
      </div>
    </BaseCard>

    <!-- Add/Edit Modal -->
    <BaseModal
      :is-open="isFormModalOpen"
      :title="editingMember ? 'Edit Member' : 'Tambah Member Baru'"
      size="lg"
      @close="isFormModalOpen = false"
    >
      <form @submit.prevent="handleSave" class="space-y-4">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <BaseInput v-model="formData.nim_nip" label="NIM/NIP" placeholder="Masukkan NIM/NIP" required />
          <BaseInput v-model="formData.name" label="Nama Lengkap" placeholder="Masukkan nama" required />
          <BaseInput v-model="formData.email" label="Email" type="email" placeholder="email@example.com" required />
          <BaseInput 
            v-if="!editingMember" 
            v-model="formData.password" 
            label="Password" 
            type="password" 
            placeholder="Minimal 6 karakter" 
            required 
          />
          <BaseInput v-model="formData.phone" label="No. HP" type="tel" placeholder="08xxxxxxxxxx" />
          <BaseSelect v-model="formData.type" label="Tipe Member" :options="typeOptions" required />
        </div>
        <BaseInput v-model="formData.address" label="Alamat" placeholder="Masukkan alamat lengkap" />
        <BaseInput v-model="formData.photo" label="URL Foto" placeholder="https://..." />
      </form>
      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isFormModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="handleSave">
            {{ editingMember ? 'Simpan Perubahan' : 'Tambah Member' }}
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Detail Modal -->
    <BaseModal
      :is-open="isDetailModalOpen"
      :title="selectedMember?.name || 'Detail Member'"
      size="lg"
      @close="isDetailModalOpen = false"
    >
      <div v-if="selectedMember" class="space-y-6">
        <div class="flex gap-6">
          <img 
            :src="selectedMember.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(selectedMember.name)}&background=10b981&color=fff`" 
            :alt="selectedMember.name" 
            class="w-24 h-24 rounded-full object-cover shadow-md" 
          />
          <div class="space-y-2">
            <div class="flex items-center gap-2">
              <span class="text-xl font-bold text-gray-900">{{ selectedMember.name }}</span>
              <BaseBadge :variant="getStatusVariant(selectedMember.status)">
                {{ getStatusLabel(selectedMember.status) }}
              </BaseBadge>
            </div>
            <p class="text-gray-500">{{ selectedMember.email }}</p>
            <p class="text-gray-500">{{ selectedMember.phone || '-' }}</p>
            <BaseBadge>{{ getTypeLabel(selectedMember.type) }}</BaseBadge>
          </div>
        </div>
        
        <div class="grid grid-cols-4 gap-4 p-4 bg-gray-50 rounded-xl">
          <div class="text-center">
            <p class="text-lg font-bold text-primary-600 font-mono">{{ selectedMember.member_id || '-' }}</p>
            <p class="text-sm text-gray-500">ID Anggota</p>
          </div>
          <div class="text-center">
            <p class="text-lg font-bold text-primary-600 font-mono">{{ selectedMember.nim_nip }}</p>
            <p class="text-sm text-gray-500">NIM/NIP</p>
          </div>
          <div class="text-center">
            <p class="text-2xl font-bold text-blue-600">{{ selectedMember.active_borrowings_count || 0 }}</p>
            <p class="text-sm text-gray-500">Pinjaman Aktif</p>
          </div>
          <div class="text-center">
            <p :class="['text-2xl font-bold', (selectedMember.total_fines || 0) > 0 ? 'text-red-600' : 'text-green-600']">
              {{ formatCurrency(selectedMember.total_fines || 0) }}
            </p>
            <p class="text-sm text-gray-500">Total Denda</p>
            <div v-if="(selectedMember.total_fines || 0) > 0" class="mt-2 flex gap-1 justify-center">
              <BaseButton size="sm" @click="isDetailModalOpen = false; openFineModal(selectedMember!)">
                <DollarSign class="w-3 h-3" />
                Bayar
              </BaseButton>
              <BaseButton variant="secondary" size="sm" @click="isDetailModalOpen = false; openFineDetailModal(selectedMember!)">
                <FileText class="w-3 h-3" />
                Detail
              </BaseButton>
            </div>
          </div>
        </div>
        
        <div>
          <p class="text-sm text-gray-500 mb-1">Alamat</p>
          <p class="text-gray-700">{{ selectedMember.address || '-' }}</p>
        </div>
        
        <div>
          <p class="text-sm text-gray-500 mb-1">Terdaftar Sejak</p>
          <p class="text-gray-700">{{ formatDate(selectedMember.created_at) }}</p>
        </div>
      </div>
    </BaseModal>

    <!-- QR Modal -->
    <BaseModal
      :is-open="isQRModalOpen"
      title="QR Code Member"
      size="sm"
      @close="isQRModalOpen = false"
    >
      <div v-if="selectedMember" class="text-center space-y-4">
        <p class="font-medium text-gray-900">{{ selectedMember.name }}</p>
        <p class="text-sm text-gray-500">ID: {{ selectedMember.member_id || selectedMember.memberID }}</p>
        
        <!-- Password input for QR login -->
        <div class="text-left">
          <label class="block text-sm font-medium text-gray-700 mb-1">Password Member <span class="text-red-500">*</span></label>
          <input
            v-model="qrPassword"
            type="text"
            placeholder="Masukkan password member untuk QR login"
            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:ring-2 focus:ring-emerald-500 focus:border-emerald-500"
          />
          <p class="text-xs text-gray-400 mt-1">Password diperlukan agar member dapat login via scan QR Code di aplikasi mobile</p>
        </div>

        <div id="qr-canvas" class="flex justify-center py-4">
          <QrcodeVue :value="getQRData(selectedMember)" :size="200" level="H" />
        </div>
        <p v-if="!qrPassword" class="text-xs text-amber-600 font-medium">⚠ QR belum berisi password — member tidak bisa login via QR scan</p>
        <p v-else class="text-xs text-green-600 font-medium">✓ QR sudah lengkap dengan password untuk login</p>
        <BaseButton @click="downloadQR" class="w-full">
          <Download class="w-4 h-4" />
          Download QR Code
        </BaseButton>
      </div>
    </BaseModal>

    <!-- Fine Payment Modal -->
    <BaseModal
      :is-open="isFineModalOpen"
      title="Pembayaran Denda"
      size="md"
      @close="isFineModalOpen = false"
    >
      <div v-if="selectedMember" class="space-y-5">
        <!-- Member Info -->
        <div class="flex items-center gap-4 p-4 bg-gray-50 rounded-xl">
          <img 
            :src="selectedMember.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(selectedMember.name)}&background=10b981&color=fff`" 
            :alt="selectedMember.name" 
            class="w-12 h-12 rounded-full object-cover" 
          />
          <div>
            <p class="font-semibold text-gray-900">{{ selectedMember.name }}</p>
            <p class="text-sm text-gray-500">{{ selectedMember.member_id || selectedMember.memberID }}</p>
          </div>
          <div class="ml-auto text-right">
            <p class="text-sm text-gray-500">Denda Tertunggak</p>
            <p class="text-xl font-bold text-red-600">{{ formatCurrency(selectedMember.total_fines || 0) }}</p>
          </div>
        </div>

        <!-- Payment Form -->
        <div class="space-y-4">
          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Jumlah Pembayaran</label>
            <div class="relative">
              <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500 text-sm">Rp</span>
              <input 
                v-model.number="finePaymentAmount" 
                type="number" 
                min="1" 
                :max="selectedMember.total_fines || 0"
                class="w-full pl-10 pr-4 py-2.5 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-lg font-semibold"
                placeholder="0"
              />
            </div>
            <div class="flex gap-2 mt-2">
              <button 
                type="button" 
                @click="finePaymentAmount = selectedMember.total_fines || 0"
                class="px-3 py-1 text-xs font-medium bg-red-50 text-red-600 rounded-full hover:bg-red-100 transition-colors"
              >
                Bayar Lunas
              </button>
              <button 
                v-if="(selectedMember.total_fines || 0) > 10000"
                type="button" 
                @click="finePaymentAmount = Math.ceil((selectedMember.total_fines || 0) / 2)"
                class="px-3 py-1 text-xs font-medium bg-amber-50 text-amber-600 rounded-full hover:bg-amber-100 transition-colors"
              >
                Bayar Setengah
              </button>
            </div>
          </div>

          <BaseSelect 
            v-model="paymentMethod" 
            label="Metode Pembayaran" 
            :options="paymentMethodOptions" 
          />

          <div>
            <label class="block text-sm font-medium text-gray-700 mb-1">Catatan (Opsional)</label>
            <textarea 
              v-model="paymentNotes" 
              rows="2" 
              class="w-full px-3 py-2 border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-sm"
              placeholder="Tambahkan catatan pembayaran..."
            ></textarea>
          </div>
        </div>

        <!-- Payment Summary -->
        <div class="p-4 bg-green-50 border border-green-200 rounded-xl space-y-2">
          <div class="flex justify-between text-sm">
            <span class="text-gray-600">Denda Saat Ini</span>
            <span class="font-medium">{{ formatCurrency(selectedMember.total_fines || 0) }}</span>
          </div>
          <div class="flex justify-between text-sm">
            <span class="text-gray-600">Jumlah Bayar</span>
            <span class="font-medium text-green-600">- {{ formatCurrency(finePaymentAmount || 0) }}</span>
          </div>
          <hr class="border-green-200" />
          <div class="flex justify-between font-semibold">
            <span>Sisa Denda</span>
            <span :class="(selectedMember.total_fines || 0) - (finePaymentAmount || 0) > 0 ? 'text-red-600' : 'text-green-600'">
              {{ formatCurrency(Math.max(0, (selectedMember.total_fines || 0) - (finePaymentAmount || 0))) }}
            </span>
          </div>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-end gap-3">
          <BaseButton variant="secondary" @click="isFineModalOpen = false">Batal</BaseButton>
          <BaseButton 
            :loading="isPayingFine" 
            :disabled="!finePaymentAmount || finePaymentAmount <= 0 || finePaymentAmount > (selectedMember?.total_fines || 0)"
            @click="handlePayFine"
          >
            <CreditCard class="w-4 h-4" />
            Bayar {{ formatCurrency(finePaymentAmount || 0) }}
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Fine Detail Modal -->
    <BaseModal
      :is-open="isFineDetailModalOpen"
      :title="`Detail Denda - ${selectedMember?.name || ''}`"
      size="lg"
      @close="isFineDetailModalOpen = false"
    >
      <div v-if="isLoadingFines" class="flex items-center justify-center py-12">
        <RefreshCw class="w-6 h-6 animate-spin text-primary-500" />
        <span class="ml-2 text-gray-500">Memuat detail denda...</span>
      </div>

      <div v-else-if="fineDetails" class="space-y-6">
        <!-- Summary Cards -->
        <div class="grid grid-cols-3 gap-4">
          <div class="p-4 bg-red-50 rounded-xl text-center">
            <p class="text-2xl font-bold text-red-600">{{ formatCurrency(fineDetails.outstanding_fines || 0) }}</p>
            <p class="text-sm text-red-500 mt-1">Denda Tertunggak</p>
          </div>
          <div class="p-4 bg-amber-50 rounded-xl text-center">
            <p class="text-2xl font-bold text-amber-600">{{ formatCurrency(fineDetails.total_fines_charged || 0) }}</p>
            <p class="text-sm text-amber-500 mt-1">Total Denda Dikenakan</p>
          </div>
          <div class="p-4 bg-green-50 rounded-xl text-center">
            <p class="text-2xl font-bold text-green-600">{{ formatCurrency(fineDetails.total_fines_paid || 0) }}</p>
            <p class="text-sm text-green-500 mt-1">Total Sudah Dibayar</p>
          </div>
        </div>

        <!-- Borrowings with Fines -->
        <div v-if="fineDetails.borrowings_with_fines?.length">
          <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
            <FileText class="w-4 h-4" />
            Peminjaman Bermasalah
          </h3>
          <div class="space-y-3">
            <div 
              v-for="borrowing in fineDetails.borrowings_with_fines" 
              :key="borrowing.id"
              class="p-4 border border-gray-200 rounded-xl hover:border-gray-300 transition-colors"
            >
              <div class="flex items-start justify-between">
                <div class="flex-1">
                  <p class="font-medium text-gray-900">{{ borrowing.book?.title || 'Buku tidak ditemukan' }}</p>
                  <div class="flex flex-wrap gap-x-4 gap-y-1 mt-1 text-sm text-gray-500">
                    <span>Pinjam: {{ formatDate(borrowing.borrow_date) }}</span>
                    <span>Kembali: {{ borrowing.return_date ? formatDate(borrowing.return_date) : '-' }}</span>
                    <span v-if="borrowing.days_overdue > 0" class="text-red-500">Terlambat {{ borrowing.days_overdue }} hari</span>
                    <span 
                      v-if="borrowing.book_condition && borrowing.book_condition !== 'good'" 
                      :class="getConditionColor(borrowing.book_condition)"
                    >
                      Kondisi: {{ getConditionLabel(borrowing.book_condition) }}
                    </span>
                  </div>
                </div>
                <div class="text-right ml-4">
                  <p class="text-lg font-bold text-red-600">{{ formatCurrency(borrowing.fine_amount || borrowing.calculated_fine || 0) }}</p>
                  <BaseBadge :variant="borrowing.status === 'returned' ? 'success' : borrowing.status === 'overdue' ? 'danger' : 'warning'" class="mt-1">
                    {{ borrowing.status === 'returned' ? 'Dikembalikan' : borrowing.status === 'overdue' ? 'Terlambat' : borrowing.status }}
                  </BaseBadge>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Payment History -->
        <div v-if="fineDetails.payment_history?.length">
          <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
            <CreditCard class="w-4 h-4" />
            Riwayat Pembayaran
          </h3>
          <div class="overflow-hidden rounded-xl border border-gray-200">
            <table class="w-full text-sm">
              <thead class="bg-gray-50">
                <tr>
                  <th class="px-4 py-3 text-left font-medium text-gray-600">Tanggal</th>
                  <th class="px-4 py-3 text-left font-medium text-gray-600">Jumlah</th>
                  <th class="px-4 py-3 text-left font-medium text-gray-600">Metode</th>
                  <th class="px-4 py-3 text-left font-medium text-gray-600">Petugas</th>
                  <th class="px-4 py-3 text-left font-medium text-gray-600">Catatan</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-for="payment in fineDetails.payment_history" :key="payment.id" class="hover:bg-gray-50">
                  <td class="px-4 py-3 text-gray-700">{{ formatDate(payment.created_at) }}</td>
                  <td class="px-4 py-3 font-semibold text-green-600">{{ formatCurrency(payment.amount) }}</td>
                  <td class="px-4 py-3">
                    <BaseBadge :variant="payment.payment_method === 'cash' ? 'success' : 'info'">
                      {{ payment.payment_method === 'cash' ? 'Tunai' : 'Transfer' }}
                    </BaseBadge>
                  </td>
                  <td class="px-4 py-3 text-gray-600">{{ payment.processed_by_user?.name || '-' }}</td>
                  <td class="px-4 py-3 text-gray-500">{{ payment.notes || '-' }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </div>

        <!-- Empty State -->
        <div v-if="!fineDetails.borrowings_with_fines?.length && !fineDetails.payment_history?.length" class="text-center py-8">
          <p class="text-gray-400">Tidak ada data denda</p>
        </div>
      </div>

      <template #footer>
        <div class="flex justify-between">
          <BaseButton 
            v-if="(selectedMember?.total_fines || 0) > 0" 
            @click="isFineDetailModalOpen = false; openFineModal(selectedMember!)"
          >
            <DollarSign class="w-4 h-4" />
            Bayar Denda
          </BaseButton>
          <BaseButton variant="secondary" @click="isFineDetailModalOpen = false">Tutup</BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Delete Confirmation -->
    <ConfirmDialog
      :is-open="isDeleteDialogOpen"
      title="Hapus Member"
      :message="`Apakah Anda yakin ingin menghapus member '${selectedMember?.name}'? Tindakan ini tidak dapat dibatalkan.`"
      type="danger"
      confirm-text="Hapus"
      @confirm="handleDelete"
      @cancel="isDeleteDialogOpen = false"
    />

    <!-- Block/Unblock Confirmation -->
    <ConfirmDialog
      :is-open="isBlockDialogOpen"
      :title="selectedMember?.status === 'active' ? 'Blokir Member' : 'Aktifkan Member'"
      :message="selectedMember?.status === 'active' 
        ? `Apakah Anda yakin ingin memblokir member '${selectedMember?.name}'?` 
        : `Apakah Anda yakin ingin mengaktifkan kembali member '${selectedMember?.name}'?`"
      :type="selectedMember?.status === 'active' ? 'warning' : 'success'"
      :confirm-text="selectedMember?.status === 'active' ? 'Blokir' : 'Aktifkan'"
      @confirm="handleToggleBlock"
      @cancel="isBlockDialogOpen = false"
    />
  </div>
</template>
