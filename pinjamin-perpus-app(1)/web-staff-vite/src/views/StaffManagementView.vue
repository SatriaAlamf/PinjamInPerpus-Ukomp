<script setup lang="ts">
import { ref, computed, onMounted, watch } from 'vue'
import { staffService, roleService, type StaffFormData } from '@/services'
import type { StaffMember, Role } from '@/types'
import { useAuthStore } from '@/stores/auth'
import {
  DataTable, BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, BaseSelect, SearchInput, ConfirmDialog
} from '@/components/common'
import { Plus, Pencil, ShieldCheck, Ban, CheckCircle, KeyRound, History, RefreshCw, Copy } from 'lucide-vue-next'
import { format } from 'date-fns'
import { id as localeId } from 'date-fns/locale'

const authStore = useAuthStore()

const staff = ref<StaffMember[]>([])
const roles = ref<Role[]>([])
const isLoading = ref(false)
const error = ref<string | null>(null)

const searchQuery = ref('')
const roleFilter = ref<string | number>('')
const statusFilter = ref('')

const currentPage = ref(1)
const totalPages = ref(1)
const perPage = ref(15)

const columns = [
  { key: 'name', label: 'Nama', sortable: true },
  { key: 'role', label: 'Role', sortable: false },
  { key: 'status', label: 'Status', sortable: true },
  { key: 'last_login_at', label: 'Login Terakhir', sortable: false },
  { key: 'created_at', label: 'Dibuat', sortable: false },
  { key: 'actions', label: 'Aksi', width: '220px' }
]

const statusOptions = [
  { value: '', label: 'Semua Status' },
  { value: 'active', label: 'Aktif' },
  { value: 'suspended', label: 'Nonaktif' }
]

const roleOptions = computed(() => [
  { value: '', label: 'Semua Role' },
  ...roles.value.map((role) => ({ value: role.id, label: role.name }))
])

const assignableRoleOptions = computed(() =>
  roles.value.map((role) => ({ value: role.id, label: role.name }))
)

// ---------------------------------------------------------------- data load

const fetchRoles = async () => {
  try {
    const response = await roleService.getRoles()
    if (response.success) roles.value = response.data
  } catch (err: any) {
    console.error('Gagal memuat role:', err)
  }
}

const fetchStaff = async () => {
  isLoading.value = true
  error.value = null

  try {
    const response = await staffService.getStaff({
      search: searchQuery.value || undefined,
      role_id: roleFilter.value ? Number(roleFilter.value) : undefined,
      status: statusFilter.value || undefined,
      page: currentPage.value,
      per_page: perPage.value
    })

    if (response.success) {
      staff.value = response.data
      totalPages.value = response.pagination?.last_page || 1
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memuat data staff'
  } finally {
    isLoading.value = false
  }
}

// ---------------------------------------------------------------- create / edit

const isFormModalOpen = ref(false)
const editingStaff = ref<StaffMember | null>(null)
const isSaving = ref(false)
const formError = ref<string | null>(null)

const form = ref<StaffFormData>({
  name: '',
  email: '',
  phone: '',
  role_id: 0,
  nip_nik: '',
  department: ''
})

const openCreateModal = () => {
  editingStaff.value = null
  formError.value = null
  form.value = { name: '', email: '', phone: '', role_id: 0, nip_nik: '', department: '' }
  isFormModalOpen.value = true
}

const openEditModal = (member: StaffMember) => {
  editingStaff.value = member
  formError.value = null
  form.value = {
    name: member.name,
    email: member.email,
    phone: member.phone || '',
    role_id: member.role?.id || 0,
    nip_nik: member.profile?.nip_nik || '',
    department: member.profile?.department || ''
  }
  isFormModalOpen.value = true
}

const saveStaff = async () => {
  formError.value = null
  isSaving.value = true

  try {
    if (editingStaff.value) {
      const response = await staffService.updateStaff(editingStaff.value.id, {
        name: form.value.name,
        email: form.value.email,
        phone: form.value.phone || undefined,
        nip_nik: form.value.nip_nik || undefined,
        department: form.value.department || undefined
      })

      if (!response.success) {
        formError.value = response.message || 'Gagal menyimpan perubahan.'
        return
      }
    } else {
      if (!form.value.role_id) {
        formError.value = 'Role wajib dipilih.'
        return
      }

      const response = await staffService.createStaff({
        name: form.value.name,
        email: form.value.email,
        phone: form.value.phone || undefined,
        role_id: form.value.role_id,
        nip_nik: form.value.nip_nik || undefined,
        department: form.value.department || undefined
      })

      if (!response.success) {
        formError.value = response.message || 'Gagal membuat akun staff.'
        return
      }

      showTemporaryPassword(
        response.data.staff.name,
        response.data.temporary_password,
        'Akun staff berhasil dibuat'
      )
    }

    isFormModalOpen.value = false
    await fetchStaff()
  } catch (err: any) {
    formError.value = err.response?.data?.message || 'Terjadi kesalahan saat menyimpan.'
  } finally {
    isSaving.value = false
  }
}

// ---------------------------------------------------------------- temporary password

const isPasswordModalOpen = ref(false)
const tempPassword = ref('')
const tempPasswordOwner = ref('')
const tempPasswordNote = ref('')

const showTemporaryPassword = (owner: string, password: string, note: string) => {
  tempPasswordOwner.value = owner
  tempPassword.value = password
  tempPasswordNote.value = note
  isPasswordModalOpen.value = true
}

const copyPassword = async () => {
  try {
    await navigator.clipboard.writeText(tempPassword.value)
  } catch {
    // Clipboard bisa diblokir browser; password tetap terlihat di modal.
  }
}

const resetPassword = async (member: StaffMember) => {
  try {
    const response = await staffService.resetPassword(member.id)
    if (response.success) {
      showTemporaryPassword(
        response.data.staff.name,
        response.data.temporary_password,
        'Password berhasil direset'
      )
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal mereset password staff'
  }
}

// ---------------------------------------------------------------- role assignment

const isRoleModalOpen = ref(false)
const roleTarget = ref<StaffMember | null>(null)
const selectedRoleId = ref<string | number>('')
const isAssigningRole = ref(false)

const openRoleModal = (member: StaffMember) => {
  roleTarget.value = member
  selectedRoleId.value = member.role?.id || ''
  isRoleModalOpen.value = true
}

const assignRole = async () => {
  if (!roleTarget.value || !selectedRoleId.value) return

  isAssigningRole.value = true
  try {
    const response = await staffService.assignRole(roleTarget.value.id, Number(selectedRoleId.value))
    if (response.success) {
      isRoleModalOpen.value = false
      await fetchStaff()
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal mengubah role staff'
  } finally {
    isAssigningRole.value = false
  }
}

// ---------------------------------------------------------------- status toggle

const isStatusDialogOpen = ref(false)
const statusTarget = ref<StaffMember | null>(null)

const confirmToggleStatus = (member: StaffMember) => {
  statusTarget.value = member
  isStatusDialogOpen.value = true
}

const toggleStatus = async () => {
  if (!statusTarget.value) return

  const nextStatus = statusTarget.value.status === 'active' ? 'suspended' : 'active'

  try {
    await staffService.updateStatus(statusTarget.value.id, nextStatus)
    isStatusDialogOpen.value = false
    await fetchStaff()
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal mengubah status staff'
    isStatusDialogOpen.value = false
  }
}

// ---------------------------------------------------------------- activity history

const isActivityModalOpen = ref(false)
const activityTarget = ref<StaffMember | null>(null)
const activities = ref<Record<string, any>[]>([])
const isLoadingActivity = ref(false)

const openActivityModal = async (member: StaffMember) => {
  activityTarget.value = member
  isActivityModalOpen.value = true
  isLoadingActivity.value = true
  activities.value = []

  try {
    const response = await staffService.getActivities(member.id)
    if (response.success) activities.value = response.data
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memuat riwayat aktivitas'
  } finally {
    isLoadingActivity.value = false
  }
}

// ---------------------------------------------------------------- helpers

const formatDate = (value?: string | null) => {
  if (!value) return '-'
  return format(new Date(value), 'dd MMM yyyy HH:mm', { locale: localeId })
}

const statusVariant = (status: string): 'success' | 'danger' | 'default' => {
  if (status === 'active') return 'success'
  if (status === 'suspended') return 'danger'
  return 'default'
}

const isSelf = (member: StaffMember) => member.id === authStore.user?.id

onMounted(async () => {
  await Promise.all([fetchRoles(), fetchStaff()])
})

watch([searchQuery, roleFilter, statusFilter], () => {
  currentPage.value = 1
  fetchStaff()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Manajemen Staff</h1>
        <p class="text-gray-500">Kelola akun staff internal dan role aksesnya</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" @click="fetchStaff" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton v-if="authStore.hasPermission('staff.manage')" @click="openCreateModal">
          <Plus class="w-4 h-4 mr-2" />
          Tambah Staff
        </BaseButton>
      </div>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari nama atau email staff..." />
        </div>
        <div class="sm:w-48">
          <BaseSelect v-model="roleFilter" :options="roleOptions" />
        </div>
        <div class="sm:w-40">
          <BaseSelect v-model="statusFilter" :options="statusOptions" />
        </div>
      </div>
    </BaseCard>

    <BaseCard :no-padding="true">
      <DataTable :columns="columns" :data="staff" :loading="isLoading">
        <template #name="{ row }">
          <div class="font-medium text-gray-900">{{ row.name }}</div>
          <div class="text-xs text-gray-500">{{ row.email }}</div>
        </template>

        <template #role="{ row }">
          <BaseBadge v-if="row.role" :variant="row.role.slug === 'admin' ? 'info' : 'default'">
            {{ row.role.name }}
          </BaseBadge>
          <span v-else class="text-xs text-gray-400">Belum ada role</span>
        </template>

        <template #status="{ row }">
          <BaseBadge :variant="statusVariant(row.status)">{{ row.status }}</BaseBadge>
          <span v-if="row.must_change_password" class="ml-2 text-xs text-amber-600">password sementara</span>
        </template>

        <template #last_login_at="{ row }">
          <span class="text-sm text-gray-600">{{ formatDate(row.last_login_at) }}</span>
        </template>

        <template #created_at="{ row }">
          <span class="text-sm text-gray-600">{{ formatDate(row.created_at) }}</span>
        </template>

        <template #actions="{ row }">
          <div class="flex items-center gap-1">
            <BaseButton
              v-if="authStore.hasPermission('staff.manage')"
              variant="ghost"
              size="sm"
              title="Edit"
              @click.stop="openEditModal(row)"
            >
              <Pencil class="w-4 h-4 text-gray-600" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('staff.role.assign')"
              variant="ghost"
              size="sm"
              title="Ubah role"
              :disabled="isSelf(row)"
              @click.stop="openRoleModal(row)"
            >
              <ShieldCheck class="w-4 h-4 text-blue-600" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('staff.manage')"
              variant="ghost"
              size="sm"
              title="Reset password"
              @click.stop="resetPassword(row)"
            >
              <KeyRound class="w-4 h-4 text-amber-600" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('activity.view')"
              variant="ghost"
              size="sm"
              title="Riwayat aktivitas"
              @click.stop="openActivityModal(row)"
            >
              <History class="w-4 h-4 text-gray-600" />
            </BaseButton>
            <BaseButton
              v-if="authStore.hasPermission('staff.manage')"
              variant="ghost"
              size="sm"
              :title="row.status === 'active' ? 'Nonaktifkan' : 'Aktifkan'"
              :disabled="isSelf(row)"
              @click.stop="confirmToggleStatus(row)"
            >
              <Ban v-if="row.status === 'active'" class="w-4 h-4 text-red-600" />
              <CheckCircle v-else class="w-4 h-4 text-green-600" />
            </BaseButton>
          </div>
        </template>
      </DataTable>

      <div v-if="totalPages > 1" class="flex justify-center gap-2 p-4 border-t">
        <BaseButton
          variant="secondary"
          size="sm"
          :disabled="currentPage === 1"
          @click="currentPage--; fetchStaff()"
        >
          Sebelumnya
        </BaseButton>
        <span class="px-4 py-2 text-sm text-gray-600">Halaman {{ currentPage }} dari {{ totalPages }}</span>
        <BaseButton
          variant="secondary"
          size="sm"
          :disabled="currentPage === totalPages"
          @click="currentPage++; fetchStaff()"
        >
          Selanjutnya
        </BaseButton>
      </div>
    </BaseCard>

    <!-- Create / edit -->
    <BaseModal
      :is-open="isFormModalOpen"
      :title="editingStaff ? 'Edit Staff' : 'Tambah Staff Baru'"
      @close="isFormModalOpen = false"
    >
      <div class="space-y-4">
        <BaseInput v-model="form.name" label="Nama" required />
        <BaseInput v-model="form.email" type="email" label="Email" required />
        <BaseInput v-model="form.phone" type="tel" label="Telepon" />
        <BaseSelect
          v-if="!editingStaff"
          v-model="form.role_id"
          label="Role"
          :options="assignableRoleOptions"
          placeholder="Pilih role"
          required
        />
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <BaseInput v-model="form.nip_nik" label="NIP / NIK" />
          <BaseInput v-model="form.department" label="Departemen" />
        </div>

        <div v-if="formError" class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600">
          {{ formError }}
        </div>
      </div>

      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="isFormModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="saveStaff">
            {{ editingStaff ? 'Simpan Perubahan' : 'Buat Akun' }}
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Temporary password -->
    <BaseModal :is-open="isPasswordModalOpen" title="Password Sementara" @close="isPasswordModalOpen = false">
      <div class="space-y-4">
        <p class="text-sm text-gray-600">
          {{ tempPasswordNote }} untuk <span class="font-semibold">{{ tempPasswordOwner }}</span>.
          Password ini hanya ditampilkan sekali. Sampaikan ke staff dan minta segera diganti saat login pertama.
        </p>
        <div class="flex items-center gap-2 p-3 bg-gray-50 border border-gray-200 rounded-lg">
          <code class="flex-1 font-mono text-sm break-all">{{ tempPassword }}</code>
          <BaseButton variant="ghost" size="sm" @click="copyPassword">
            <Copy class="w-4 h-4" />
          </BaseButton>
        </div>
      </div>

      <template #footer>
        <div class="flex justify-end">
          <BaseButton @click="isPasswordModalOpen = false">Sudah Disalin</BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Role assignment -->
    <BaseModal :is-open="isRoleModalOpen" title="Ubah Role Staff" @close="isRoleModalOpen = false">
      <div class="space-y-4">
        <p class="text-sm text-gray-600">
          Role baru untuk <span class="font-semibold">{{ roleTarget?.name }}</span>.
        </p>
        <BaseSelect v-model="selectedRoleId" label="Role" :options="assignableRoleOptions" required />
      </div>

      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="isRoleModalOpen = false">Batal</BaseButton>
          <BaseButton :loading="isAssigningRole" @click="assignRole">Simpan Role</BaseButton>
        </div>
      </template>
    </BaseModal>

    <!-- Activity history -->
    <BaseModal :is-open="isActivityModalOpen" title="Riwayat Aktivitas" size="lg" @close="isActivityModalOpen = false">
      <div class="space-y-3">
        <p class="text-sm text-gray-600">
          Aktivitas <span class="font-semibold">{{ activityTarget?.name }}</span>.
        </p>

        <div v-if="isLoadingActivity" class="text-sm text-gray-500">Memuat...</div>
        <div v-else-if="activities.length === 0" class="text-sm text-gray-500">
          Belum ada aktivitas tercatat.
        </div>
        <ul v-else class="divide-y divide-gray-100">
          <li v-for="log in activities" :key="log.id" class="py-3">
            <div class="flex items-center justify-between gap-3">
              <span class="font-mono text-xs text-gray-500">{{ log.action }}</span>
              <span class="text-xs text-gray-400">{{ formatDate(log.created_at) }}</span>
            </div>
            <p class="text-sm text-gray-700 mt-1">{{ log.description }}</p>
            <p v-if="log.actor" class="text-xs text-gray-500 mt-1">oleh {{ log.actor.name }}</p>
          </li>
        </ul>
      </div>
    </BaseModal>

    <ConfirmDialog
      :is-open="isStatusDialogOpen"
      title="Ubah Status Staff"
      :message="statusTarget?.status === 'active' ? 'Nonaktifkan akun staff ini? Semua sesi aktif akan dicabut.' : 'Aktifkan kembali akun staff ini?'"
      confirm-text="Simpan"
      cancel-text="Batal"
      @confirm="toggleStatus"
      @cancel="isStatusDialogOpen = false"
    />
  </div>
</template>
