<script setup lang="ts">
import { ref, onMounted, watch } from 'vue'
import { userService, type MobileUser } from '@/services'
import { DataTable, BaseButton, BaseCard, BaseBadge, BaseSelect, SearchInput, ConfirmDialog } from '@/components/common'
import { Ban, CheckCircle, RefreshCw } from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'

const authStore = useAuthStore()

const users = ref<MobileUser[]>([])
const searchQuery = ref('')
const accountTypeFilter = ref('')
const statusFilter = ref('')
const isLoading = ref(false)
const error = ref<string | null>(null)

const currentPage = ref(1)
const totalPages = ref(1)
const perPage = ref(15)

const selectedUser = ref<MobileUser | null>(null)
const isStatusDialogOpen = ref(false)

const columns = [
  { key: 'name', label: 'Nama', sortable: true },
  { key: 'email', label: 'Email', sortable: true },
  { key: 'account_type', label: 'Tipe Akun', sortable: true },
  { key: 'membership_status', label: 'Status Keanggotaan', sortable: true },
  { key: 'status', label: 'Status Akun', sortable: true },
  { key: 'member_id', label: 'ID Member', sortable: true },
  { key: 'actions', label: 'Aksi', width: '140px' }
]

const accountTypeOptions = [
  { value: '', label: 'Semua Tipe Akun' },
  { value: 'guest', label: 'Guest' },
  { value: 'member', label: 'Member Request/Member' }
]

const statusOptions = [
  { value: '', label: 'Semua Status' },
  { value: 'active', label: 'Aktif' },
  { value: 'pending', label: 'Pending' },
  { value: 'blocked', label: 'Diblokir' }
]

const fetchUsers = async () => {
  isLoading.value = true
  error.value = null

  try {
    const response = await userService.getUsers({
      search: searchQuery.value || undefined,
      account_type: (accountTypeFilter.value || undefined) as any,
      status: (statusFilter.value || undefined) as any,
      page: currentPage.value,
      per_page: perPage.value
    })

    if (response.success) {
      users.value = response.data
      totalPages.value = response.pagination?.last_page || 1
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memuat data user'
  } finally {
    isLoading.value = false
  }
}

const confirmToggleStatus = (user: MobileUser) => {
  selectedUser.value = user
  isStatusDialogOpen.value = true
}

const handleToggleStatus = async () => {
  if (!selectedUser.value) return

  try {
    const targetStatus = selectedUser.value.status === 'blocked' ? 'active' : 'blocked'
    await userService.updateStatus(selectedUser.value.id, targetStatus)
    isStatusDialogOpen.value = false
    await fetchUsers()
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal mengubah status user'
  }
}

const getMembershipLabel = (membershipStatus: string) => {
  switch (membershipStatus) {
    case 'member_active':
      return 'Member Aktif'
    case 'membership_pending':
      return 'Pengajuan Pending'
    default:
      return 'Guest'
  }
}

const getMembershipVariant = (membershipStatus: string): 'success' | 'warning' | 'default' => {
  switch (membershipStatus) {
    case 'member_active':
      return 'success'
    case 'membership_pending':
      return 'warning'
    default:
      return 'default'
  }
}

const getAccountStatusVariant = (status: string): 'success' | 'warning' | 'danger' | 'default' => {
  switch (status) {
    case 'active':
      return 'success'
    case 'pending':
      return 'warning'
    case 'blocked':
      return 'danger'
    default:
      return 'default'
  }
}

onMounted(fetchUsers)

watch([searchQuery, accountTypeFilter, statusFilter], () => {
  currentPage.value = 1
  fetchUsers()
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Manajemen User</h1>
        <p class="text-gray-500">Kelola semua akun pengguna aplikasi mobile (guest dan member)</p>
      </div>
      <BaseButton variant="ghost" @click="fetchUsers" :disabled="isLoading">
        <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
      </BaseButton>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari nama, email, atau member id..." />
        </div>
        <div class="sm:w-48">
          <BaseSelect v-model="accountTypeFilter" :options="accountTypeOptions" />
        </div>
        <div class="sm:w-40">
          <BaseSelect v-model="statusFilter" :options="statusOptions" />
        </div>
      </div>
    </BaseCard>

    <BaseCard :no-padding="true">
      <DataTable :columns="columns" :data="users" :loading="isLoading">
        <template #name="{ row }">
          <div class="font-medium text-gray-900">{{ row.name }}</div>
          <div class="text-xs text-gray-500">{{ row.phone || '-' }}</div>
        </template>

        <template #account_type="{ row }">
          <BaseBadge>{{ row.account_type === 'member' ? 'Member' : 'Guest' }}</BaseBadge>
        </template>

        <template #membership_status="{ row }">
          <BaseBadge :variant="getMembershipVariant(row.membership_status)">
            {{ getMembershipLabel(row.membership_status) }}
          </BaseBadge>
        </template>

        <template #status="{ row }">
          <BaseBadge :variant="getAccountStatusVariant(row.status)">
            {{ row.status }}
          </BaseBadge>
        </template>

        <template #member_id="{ row }">
          <span class="font-mono text-sm">{{ row.member_id || '-' }}</span>
        </template>

        <template #actions="{ row }">
          <div class="flex items-center gap-1">
            <BaseButton
              v-if="authStore.hasPermission('users.status')"
              variant="ghost"
              size="sm"
              @click.stop="confirmToggleStatus(row)"
            >
              <Ban v-if="row.status !== 'blocked'" class="w-4 h-4 text-amber-600" />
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
          @click="currentPage--; fetchUsers()"
        >
          Sebelumnya
        </BaseButton>
        <span class="px-4 py-2 text-sm text-gray-600">Halaman {{ currentPage }} dari {{ totalPages }}</span>
        <BaseButton
          variant="secondary"
          size="sm"
          :disabled="currentPage === totalPages"
          @click="currentPage++; fetchUsers()"
        >
          Selanjutnya
        </BaseButton>
      </div>
    </BaseCard>

    <ConfirmDialog
      :is-open="isStatusDialogOpen"
      title="Ubah Status User"
      :message="selectedUser?.status === 'blocked' ? 'Aktifkan kembali akun user ini?' : 'Blokir akun user ini?'"
      confirm-text="Simpan"
      cancel-text="Batal"
      @confirm="handleToggleStatus"
      @cancel="isStatusDialogOpen = false"
    />
  </div>
</template>
