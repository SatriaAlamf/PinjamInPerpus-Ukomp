<script setup lang="ts">
import { ref, computed, onMounted } from 'vue'
import { useAuthStore, useSettingsStore } from '@/stores/auth'
import { authService } from '@/services'
import { BaseButton, BaseCard, BaseInput, BaseSelect } from '@/components/common'
import { User, Settings as SettingsIcon, Save, Bell, Shield, Clock, AlertTriangle, RefreshCw } from 'lucide-vue-next'

const authStore = useAuthStore()
const settingsStore = useSettingsStore()

const canManageSettings = computed(() => authStore.hasPermission('settings.manage'))

// State
const activeTab = ref<'profile' | 'system'>('profile')
const isLoading = ref(false)
const isSaving = ref(false)
const profileSaved = ref(false)
const settingsSaved = ref(false)
const error = ref('')

// Profile form
const profileForm = ref({
  name: '',
  email: '',
  phone: '',
  currentPassword: '',
  newPassword: '',
  confirmPassword: ''
})

// System settings
const systemSettings = ref({
  borrowDuration: 7,
  finePerDay: 1000,
  maxBooksPerMember: 3,
  emailNotifications: true,
  maintenanceMode: false
})

const durationOptions = [
  { value: 3, label: '3 Hari' },
  { value: 7, label: '7 Hari' },
  { value: 14, label: '14 Hari' },
  { value: 30, label: '30 Hari' }
]

const maxBooksOptions = [
  { value: 1, label: '1 Buku' },
  { value: 2, label: '2 Buku' },
  { value: 3, label: '3 Buku' },
  { value: 5, label: '5 Buku' },
  { value: 10, label: '10 Buku' }
]

const fineOptions = [
  { value: 500, label: 'Rp 500 / hari' },
  { value: 1000, label: 'Rp 1.000 / hari' },
  { value: 2000, label: 'Rp 2.000 / hari' },
  { value: 5000, label: 'Rp 5.000 / hari' }
]

// Fetch profile
const fetchProfile = async () => {
  isLoading.value = true
  error.value = ''
  
  try {
    const response = await authService.getProfile()
    if (response.success && response.data) {
      // Backend mengembalikan { user, profile, access } (F-04).
      const profileUser = response.data.user
      profileForm.value.name = profileUser.name || ''
      profileForm.value.email = profileUser.email || ''
      profileForm.value.phone = profileUser.phone || ''
    }
    
    // Load settings from store
    if (settingsStore.settings) {
      systemSettings.value = { ...settingsStore.settings }
    }
  } catch (err: any) {
    error.value = err.message || 'Gagal memuat profil'
  } finally {
    isLoading.value = false
  }
}

// Methods
const saveProfile = async () => {
  isSaving.value = true
  profileSaved.value = false
  error.value = ''
  
  try {
    // Update profile
    const response = await authService.updateProfile({
      name: profileForm.value.name,
      email: profileForm.value.email,
      phone: profileForm.value.phone
    })
    
    if (!response.success) {
      error.value = response.message || 'Gagal menyimpan profil'
      return
    }
    
    // Update auth store
    if (authStore.staff) {
      authStore.staff.name = profileForm.value.name
      authStore.staff.email = profileForm.value.email
    }
    
    // Change password if provided
    if (profileForm.value.currentPassword && profileForm.value.newPassword) {
      if (profileForm.value.newPassword !== profileForm.value.confirmPassword) {
        error.value = 'Konfirmasi password tidak cocok'
        return
      }
      
      const pwdResponse = await authService.changePassword({
        current_password: profileForm.value.currentPassword,
        password: profileForm.value.newPassword,
        password_confirmation: profileForm.value.confirmPassword
      })
      
      if (!pwdResponse.success) {
        error.value = pwdResponse.message || 'Gagal mengubah password'
        return
      }
      
      // Clear password fields
      profileForm.value.currentPassword = ''
      profileForm.value.newPassword = ''
      profileForm.value.confirmPassword = ''
    }
    
    profileSaved.value = true
    setTimeout(() => {
      profileSaved.value = false
    }, 3000)
  } catch (err: any) {
    error.value = err.message || 'Gagal menyimpan perubahan'
  } finally {
    isSaving.value = false
  }
}

const saveSettings = async () => {
  isSaving.value = true
  settingsSaved.value = false
  
  try {
    // Save to local settings store
    settingsStore.updateSettings({
      borrowDuration: systemSettings.value.borrowDuration,
      finePerDay: systemSettings.value.finePerDay,
      maxBooksPerMember: systemSettings.value.maxBooksPerMember,
      emailNotifications: systemSettings.value.emailNotifications,
      maintenanceMode: systemSettings.value.maintenanceMode
    })
    
    settingsSaved.value = true
    setTimeout(() => {
      settingsSaved.value = false
    }, 3000)
  } catch (err: any) {
    error.value = err.message || 'Gagal menyimpan pengaturan'
  } finally {
    isSaving.value = false
  }
}

// On mounted
onMounted(() => {
  fetchProfile()
})
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex items-center justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Pengaturan</h1>
        <p class="text-gray-500">Kelola profil dan konfigurasi sistem</p>
      </div>
      <BaseButton variant="ghost" @click="fetchProfile" :disabled="isLoading">
        <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
      </BaseButton>
    </div>

    <!-- Error Alert -->
    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600">
      {{ error }}
    </div>

    <!-- Tabs -->
    <div class="flex gap-4 border-b border-gray-200">
      <button
        @click="activeTab = 'profile'"
        :class="[
          'pb-4 px-2 font-medium text-sm transition-colors relative',
          activeTab === 'profile'
            ? 'text-primary-600'
            : 'text-gray-500 hover:text-gray-700'
        ]"
      >
        <div class="flex items-center gap-2">
          <User class="w-4 h-4" />
          Profil Staff
        </div>
        <div
          v-if="activeTab === 'profile'"
          class="absolute bottom-0 left-0 right-0 h-0.5 bg-primary-500"
        />
      </button>
      <button
        v-if="canManageSettings"
        @click="activeTab = 'system'"
        :class="[
          'pb-4 px-2 font-medium text-sm transition-colors relative',
          activeTab === 'system'
            ? 'text-primary-600'
            : 'text-gray-500 hover:text-gray-700'
        ]"
      >
        <div class="flex items-center gap-2">
          <SettingsIcon class="w-4 h-4" />
          Pengaturan Sistem
        </div>
        <div
          v-if="activeTab === 'system'"
          class="absolute bottom-0 left-0 right-0 h-0.5 bg-primary-500"
        />
      </button>
    </div>

    <!-- Profile Tab -->
    <div v-if="activeTab === 'profile'" class="grid grid-cols-1 lg:grid-cols-3 gap-6">
      <!-- Profile Card -->
      <BaseCard>
        <div class="text-center">
          <img
            :src="authStore.staff?.photo || `https://ui-avatars.com/api/?name=${encodeURIComponent(authStore.staff?.name || 'S')}&background=10b981&color=fff`"
            :alt="authStore.staff?.name"
            class="w-24 h-24 rounded-full mx-auto mb-4 object-cover ring-4 ring-primary-100"
          />
          <h3 class="text-lg font-semibold text-gray-900">{{ authStore.staff?.name }}</h3>
          <p class="text-gray-500">{{ authStore.staff?.role || 'Staff' }}</p>
          <p class="text-sm text-gray-400 mt-1">{{ authStore.staff?.email }}</p>
          
          <div class="mt-6 pt-6 border-t border-gray-200">
            <BaseButton variant="secondary" class="w-full">
              Ganti Foto
            </BaseButton>
          </div>
        </div>
      </BaseCard>

      <!-- Profile Form -->
      <BaseCard title="Informasi Profil" class="lg:col-span-2">
        <form @submit.prevent="saveProfile" class="space-y-4">
          <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <BaseInput
              v-model="profileForm.name"
              label="Nama Lengkap"
              placeholder="Masukkan nama"
              required
            />
            <BaseInput
              v-model="profileForm.email"
              label="Email"
              type="email"
              placeholder="email@example.com"
              required
            />
            <BaseInput
              v-model="profileForm.phone"
              label="No. HP"
              type="tel"
              placeholder="08xxxxxxxxxx"
            />
          </div>

          <!-- Change Password Section -->
          <div class="pt-6 border-t border-gray-200">
            <h4 class="font-medium text-gray-900 mb-4">Ubah Password</h4>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
              <BaseInput
                v-model="profileForm.currentPassword"
                label="Password Saat Ini"
                type="password"
                placeholder="••••••••"
              />
              <BaseInput
                v-model="profileForm.newPassword"
                label="Password Baru"
                type="password"
                placeholder="••••••••"
              />
              <BaseInput
                v-model="profileForm.confirmPassword"
                label="Konfirmasi Password"
                type="password"
                placeholder="••••••••"
              />
            </div>
          </div>

          <div class="flex items-center justify-end gap-3 pt-4">
            <Transition
              enter-active-class="transition-opacity duration-200"
              enter-from-class="opacity-0"
              enter-to-class="opacity-100"
              leave-active-class="transition-opacity duration-200"
              leave-from-class="opacity-100"
              leave-to-class="opacity-0"
            >
              <span v-if="profileSaved" class="text-sm text-green-600 flex items-center gap-1">
                <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
                  <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                </svg>
                Perubahan tersimpan!
              </span>
            </Transition>
            <BaseButton type="submit" :loading="isSaving">
              <Save class="w-4 h-4" />
              Simpan Perubahan
            </BaseButton>
          </div>
        </form>
      </BaseCard>
    </div>

    <!-- System Settings Tab -->
    <div v-else class="space-y-6">
      <!-- Borrowing Settings -->
      <BaseCard>
        <template #header>
          <div class="flex items-center gap-2">
            <Clock class="w-5 h-5 text-primary-500" />
            <h3 class="font-semibold text-gray-900">Pengaturan Peminjaman</h3>
          </div>
        </template>
        
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
          <div>
            <BaseSelect
              v-model="systemSettings.borrowDuration"
              label="Durasi Peminjaman Default"
              :options="durationOptions"
            />
            <p class="text-xs text-gray-500 mt-1">Lama peminjaman standar untuk setiap buku</p>
          </div>
          
          <div>
            <BaseSelect
              v-model="systemSettings.finePerDay"
              label="Denda per Hari"
              :options="fineOptions"
            />
            <p class="text-xs text-gray-500 mt-1">Denda keterlambatan per hari</p>
          </div>
          
          <div>
            <BaseSelect
              v-model="systemSettings.maxBooksPerMember"
              label="Maksimal Buku per Member"
              :options="maxBooksOptions"
            />
            <p class="text-xs text-gray-500 mt-1">Jumlah maksimal buku yang bisa dipinjam</p>
          </div>
        </div>
      </BaseCard>

      <!-- Notification Settings -->
      <BaseCard>
        <template #header>
          <div class="flex items-center gap-2">
            <Bell class="w-5 h-5 text-blue-500" />
            <h3 class="font-semibold text-gray-900">Pengaturan Notifikasi</h3>
          </div>
        </template>
        
        <div class="space-y-4">
          <label class="flex items-center justify-between p-4 bg-gray-50 rounded-xl cursor-pointer hover:bg-gray-100 transition-colors">
            <div>
              <p class="font-medium text-gray-900">Notifikasi Email</p>
              <p class="text-sm text-gray-500">Kirim email pengingat kepada member sebelum jatuh tempo</p>
            </div>
            <div class="relative">
              <input
                type="checkbox"
                v-model="systemSettings.emailNotifications"
                class="sr-only peer"
              />
              <div class="w-11 h-6 bg-gray-300 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-primary-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-primary-500"></div>
            </div>
          </label>
        </div>
      </BaseCard>

      <!-- System Settings -->
      <BaseCard>
        <template #header>
          <div class="flex items-center gap-2">
            <Shield class="w-5 h-5 text-amber-500" />
            <h3 class="font-semibold text-gray-900">Pengaturan Sistem</h3>
          </div>
        </template>
        
        <div class="space-y-4">
          <label class="flex items-center justify-between p-4 bg-gray-50 rounded-xl cursor-pointer hover:bg-gray-100 transition-colors">
            <div class="flex items-center gap-3">
              <div class="p-2 bg-amber-100 rounded-lg">
                <AlertTriangle class="w-5 h-5 text-amber-600" />
              </div>
              <div>
                <p class="font-medium text-gray-900">Mode Maintenance</p>
                <p class="text-sm text-gray-500">Nonaktifkan akses member sementara untuk pemeliharaan sistem</p>
              </div>
            </div>
            <div class="relative">
              <input
                type="checkbox"
                v-model="systemSettings.maintenanceMode"
                class="sr-only peer"
              />
              <div class="w-11 h-6 bg-gray-300 peer-focus:outline-none peer-focus:ring-4 peer-focus:ring-amber-300 rounded-full peer peer-checked:after:translate-x-full peer-checked:after:border-white after:content-[''] after:absolute after:top-[2px] after:left-[2px] after:bg-white after:rounded-full after:h-5 after:w-5 after:transition-all peer-checked:bg-amber-500"></div>
            </div>
          </label>
        </div>
      </BaseCard>

      <!-- Save Button -->
      <div class="flex items-center justify-end gap-3">
        <Transition
          enter-active-class="transition-opacity duration-200"
          enter-from-class="opacity-0"
          enter-to-class="opacity-100"
          leave-active-class="transition-opacity duration-200"
          leave-from-class="opacity-100"
          leave-to-class="opacity-0"
        >
          <span v-if="settingsSaved" class="text-sm text-green-600 flex items-center gap-1">
            <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20">
              <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
            </svg>
            Pengaturan tersimpan!
          </span>
        </Transition>
        <BaseButton v-if="canManageSettings" :loading="isSaving" @click="saveSettings">
          <Save class="w-4 h-4" />
          Simpan Pengaturan
        </BaseButton>
      </div>
    </div>
  </div>
</template>
