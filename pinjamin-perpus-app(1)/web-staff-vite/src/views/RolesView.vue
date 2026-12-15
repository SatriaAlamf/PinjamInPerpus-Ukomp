<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { roleService, type PermissionGroup } from '@/services'
import type { Role } from '@/types'
import { useAuthStore } from '@/stores/auth'
import { BaseButton, BaseCard, BaseBadge, BaseModal, BaseInput, ConfirmDialog } from '@/components/common'
import { Plus, Pencil, Trash2, RefreshCw, ShieldCheck, Lock } from 'lucide-vue-next'

const authStore = useAuthStore()

const roles = ref<Role[]>([])
const permissionGroups = ref<PermissionGroup[]>([])
const isLoading = ref(false)
const error = ref<string | null>(null)

const canManage = computed(() => authStore.hasPermission('roles.manage'))

const fetchRoles = async () => {
  isLoading.value = true
  error.value = null

  try {
    const response = await roleService.getRoles()
    if (response.success) roles.value = response.data
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memuat data role'
  } finally {
    isLoading.value = false
  }
}

const fetchPermissions = async () => {
  try {
    const response = await roleService.getPermissions()
    if (response.success) permissionGroups.value = response.data
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal memuat katalog permission'
  }
}

// ---------------------------------------------------------------- editor state

const isEditorOpen = ref(false)
const editingRole = ref<Role | null>(null)
const isSaving = ref(false)
const formError = ref<string | null>(null)

const form = ref({ slug: '', name: '', description: '' })
const selectedPermissions = ref<Set<string>>(new Set())

const isCreateMode = computed(() => editingRole.value === null)
const isAdminRole = computed(() => editingRole.value?.is_admin === true)

const openCreate = () => {
  editingRole.value = null
  form.value = { slug: '', name: '', description: '' }
  selectedPermissions.value = new Set()
  formError.value = null
  isEditorOpen.value = true
}

const openEdit = async (role: Role) => {
  formError.value = null
  isEditorOpen.value = true
  editingRole.value = role
  form.value = { slug: role.slug, name: role.name, description: role.description || '' }
  selectedPermissions.value = new Set()

  try {
    const response = await roleService.getRole(role.id)
    if (response.success && response.data.permissions) {
      selectedPermissions.value = new Set(response.data.permissions.map((p) => p.slug))
    }
  } catch (err: any) {
    formError.value = err.response?.data?.message || 'Gagal memuat detail role.'
  }
}

const togglePermission = (slug: string, adminOnly: boolean) => {
  if (isAdminRole.value) return
  if (adminOnly && !isAdminRole.value) return

  const next = new Set(selectedPermissions.value)
  if (next.has(slug)) {
    next.delete(slug)
  } else {
    next.add(slug)
  }
  selectedPermissions.value = next
}

const saveRole = async () => {
  formError.value = null
  isSaving.value = true

  const payload = {
    name: form.value.name,
    description: form.value.description || undefined,
    permissions: Array.from(selectedPermissions.value)
  }

  try {
    const response = isCreateMode.value
      ? await roleService.createRole({ ...payload, slug: form.value.slug })
      : await roleService.updateRole(editingRole.value!.id, payload)

    if (!response.success) {
      formError.value = response.message || 'Gagal menyimpan role.'
      return
    }

    isEditorOpen.value = false
    await fetchRoles()
  } catch (err: any) {
    formError.value = err.response?.data?.message || 'Terjadi kesalahan saat menyimpan role.'
  } finally {
    isSaving.value = false
  }
}

// ---------------------------------------------------------------- delete

const isDeleteDialogOpen = ref(false)
const deleteTarget = ref<Role | null>(null)

const confirmDelete = (role: Role) => {
  deleteTarget.value = role
  isDeleteDialogOpen.value = true
}

const deleteRole = async () => {
  if (!deleteTarget.value) return

  try {
    await roleService.deleteRole(deleteTarget.value.id)
    isDeleteDialogOpen.value = false
    await fetchRoles()
  } catch (err: any) {
    error.value = err.response?.data?.message || 'Gagal menghapus role'
    isDeleteDialogOpen.value = false
  }
}

const isChecked = (slug: string) => selectedPermissions.value.has(slug)

onMounted(async () => {
  await Promise.all([fetchRoles(), fetchPermissions()])
})
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Role &amp; Permission</h1>
        <p class="text-gray-500">Atur hak akses tiap role. Backend tetap menjadi sumber kebenaran.</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" @click="fetchRoles" :disabled="isLoading">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton v-if="canManage" @click="openCreate">
          <Plus class="w-4 h-4 mr-2" />
          Tambah Role
        </BaseButton>
      </div>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
      <BaseCard v-for="role in roles" :key="role.id">
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="flex items-center gap-2">
              <h3 class="font-semibold text-gray-900">{{ role.name }}</h3>
              <BaseBadge v-if="role.is_system" variant="info">sistem</BaseBadge>
              <BaseBadge v-if="role.is_admin" variant="warning">
                <ShieldCheck class="w-3 h-3 mr-1" /> admin
              </BaseBadge>
            </div>
            <p class="text-xs font-mono text-gray-500 mt-1">{{ role.slug }}</p>
            <p v-if="role.description" class="text-sm text-gray-600 mt-2">{{ role.description }}</p>
          </div>
        </div>

        <div class="flex gap-4 mt-4 text-sm text-gray-600">
          <span>{{ role.users_count ?? 0 }} staff</span>
          <span>{{ role.permissions_count ?? 0 }} permission</span>
        </div>

        <div class="flex items-center gap-2 mt-4">
          <BaseButton variant="secondary" size="sm" @click="openEdit(role)">
            <Pencil class="w-4 h-4 mr-1" />
            {{ role.is_admin ? 'Lihat' : 'Atur Permission' }}
          </BaseButton>
          <BaseButton
            v-if="canManage && !role.is_system"
            variant="ghost"
            size="sm"
            title="Hapus role"
            @click="confirmDelete(role)"
          >
            <Trash2 class="w-4 h-4 text-red-600" />
          </BaseButton>
        </div>
      </BaseCard>
    </div>

    <!-- Permission editor -->
    <BaseModal
      :is-open="isEditorOpen"
      :title="isCreateMode ? 'Tambah Custom Role' : `Permission — ${editingRole?.name}`"
      size="xl"
      @close="isEditorOpen = false"
    >
      <div class="space-y-5">
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <BaseInput v-model="form.slug" label="Slug" :disabled="!isCreateMode" placeholder="contoh: front_office" />
          <BaseInput v-model="form.name" label="Nama Role" :disabled="isAdminRole" required />
        </div>
        <BaseInput v-model="form.description" label="Deskripsi" :disabled="isAdminRole" />

        <div v-if="isAdminRole" class="flex items-start gap-2 p-3 bg-amber-50 border border-amber-200 rounded-lg text-sm text-amber-700">
          <Lock class="w-4 h-4 mt-0.5" />
          <span>Role admin bersifat super admin. Permission-nya tidak dapat diubah dari UI.</span>
        </div>

        <div class="space-y-4">
          <div v-for="group in permissionGroups" :key="group.module" class="border border-gray-200 rounded-lg">
            <div class="px-4 py-2 bg-gray-50 border-b border-gray-200 rounded-t-lg">
              <h4 class="text-sm font-semibold text-gray-700 capitalize">{{ group.module }}</h4>
            </div>
            <div class="p-4 grid grid-cols-1 sm:grid-cols-2 gap-2">
              <label
                v-for="permission in group.permissions"
                :key="permission.slug"
                :class="[
                  'flex items-start gap-2 text-sm',
                  (isAdminRole || permission.is_admin_only) ? 'text-gray-400' : 'text-gray-700'
                ]"
              >
                <input
                  type="checkbox"
                  class="mt-0.5 rounded border-gray-300"
                  :checked="isChecked(permission.slug)"
                  :disabled="isAdminRole || permission.is_admin_only"
                  @change="togglePermission(permission.slug, !!permission.is_admin_only)"
                />
                <span>
                  {{ permission.name }}
                  <span v-if="permission.is_admin_only" class="ml-1 text-xs text-red-500">admin-only</span>
                  <span class="block font-mono text-xs text-gray-400">{{ permission.slug }}</span>
                </span>
              </label>
            </div>
          </div>
        </div>

        <div v-if="formError" class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-600">
          {{ formError }}
        </div>
      </div>

      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="isEditorOpen = false">
            {{ isAdminRole ? 'Tutup' : 'Batal' }}
          </BaseButton>
          <BaseButton v-if="!isAdminRole" :loading="isSaving" @click="saveRole">
            {{ isCreateMode ? 'Buat Role' : 'Simpan Permission' }}
          </BaseButton>
        </div>
      </template>
    </BaseModal>

    <ConfirmDialog
      :is-open="isDeleteDialogOpen"
      title="Hapus Role"
      :message="`Hapus role ${deleteTarget?.name}? Role hanya bisa dihapus bila tidak dipakai staff.`"
      confirm-text="Hapus"
      cancel-text="Batal"
      @confirm="deleteRole"
      @cancel="isDeleteDialogOpen = false"
    />
  </div>
</template>
