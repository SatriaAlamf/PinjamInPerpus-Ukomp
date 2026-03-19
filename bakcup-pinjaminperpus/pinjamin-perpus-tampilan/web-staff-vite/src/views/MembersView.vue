<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { memberService } from '@/services'
import type { Member } from '@/types'
import type { MemberFormData } from '@/services/memberService'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, BaseSelect, SearchInput, ConfirmDialog } from '@/components/common'
import { Plus, Edit, Trash2, QrCode, Eye, Download, Ban, CheckCircle, RefreshCw } from 'lucide-vue-next'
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
const editingMember = ref<Member | null>(null)
const selectedMember = ref<Member | null>(null)
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref<string | null>(null)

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
  { value: 'mahasiswa', label: 'Mahasiswa' },
  { value: 'dosen', label: 'Dosen' },
  { value: 'staff', label: 'Staff' },
  { value: 'umum', label: 'Umum' }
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
    type: 'mahasiswa'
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
    type: (member.type?.toLowerCase() || member.member_type || 'mahasiswa') as 'mahasiswa' | 'dosen' | 'staff' | 'umum',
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

const getQRData = (member: Member) => {
  return JSON.stringify({
    type: 'member',
    id: member.id,
    nim_nip: member.nim_nip
  })
}

const downloadQR = () => {
  const canvas = document.querySelector('#qr-canvas canvas') as HTMLCanvasElement
  if (canvas && selectedMember.value) {
    const link = document.createElement('a')
    link.download = `QR-${selectedMember.value.nim_nip}.png`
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
          <span :class="(row.total_fines || 0) > 0 ? 'text-red-600 font-medium' : 'text-gray-500'">
            {{ (row.total_fines || 0) > 0 ? formatCurrency(row.total_fines) : '-' }}
          </span>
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
        <p class="text-sm text-gray-500">NIM/NIP: {{ selectedMember.nim_nip }}</p>
        <div id="qr-canvas" class="flex justify-center py-4">
          <QrcodeVue :value="getQRData(selectedMember)" :size="200" level="H" />
        </div>
        <BaseButton @click="downloadQR" class="w-full">
          <Download class="w-4 h-4" />
          Download QR Code
        </BaseButton>
      </div>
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
