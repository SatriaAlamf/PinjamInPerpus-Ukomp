import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import type { Staff, UserIdentity, AuthState, SystemSettings } from '@/types'
import { authService } from '@/services'

export const useAuthStore = defineStore('auth', () => {
  const isAuthenticated = ref(false)
  const staff = ref<Staff | null>(null)
  const user = ref<UserIdentity | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)

  const login = async (email: string, password: string): Promise<boolean> => {
    loading.value = true
    error.value = null

    try {
      const response = await authService.login({ email, password })

      if (response.success && response.data) {
        staff.value = response.data.user
        user.value = response.data.user as unknown as UserIdentity
        isAuthenticated.value = true
        return true
      } else {
        error.value = response.message || 'Login gagal'
        return false
      }
    } catch (err: any) {
      if (err.response?.status === 401) {
        error.value = 'Email atau password salah'
      } else if (err.response?.data?.message) {
        error.value = err.response.data.message
      } else {
        error.value = 'Terjadi kesalahan saat login'
      }
      return false
    } finally {
      loading.value = false
    }
  }

  const logout = async (): Promise<void> => {
    loading.value = true
    try {
      await authService.logout()
    } catch (err) {
      console.error('Logout error:', err)
    } finally {
      staff.value = null
      user.value = null
      isAuthenticated.value = false
      loading.value = false
    }
  }

  const fetchProfile = async (): Promise<void> => {
    try {
      const response = await authService.getProfile()
      if (response.success && response.data) {
        staff.value = response.data
        user.value = response.data as unknown as UserIdentity
      }
    } catch (err) {
      console.error('Failed to fetch profile:', err)
    }
  }

  const updateProfile = async (data: Partial<Staff>): Promise<boolean> => {
    loading.value = true
    error.value = null
    
    try {
      const response = await authService.updateProfile(data)
      if (response.success && response.data) {
        staff.value = response.data
        return true
      }
      error.value = response.message || 'Gagal mengupdate profil'
      return false
    } catch (err: any) {
      error.value = err.response?.data?.message || 'Terjadi kesalahan'
      return false
    } finally {
      loading.value = false
    }
  }

  const changePassword = async (data: { current_password: string; password: string; password_confirmation: string }): Promise<boolean> => {
    loading.value = true
    error.value = null
    
    try {
      const response = await authService.changePassword(data)
      if (response.success) {
        return true
      }
      error.value = response.message || 'Gagal mengubah password'
      return false
    } catch (err: any) {
      error.value = err.response?.data?.message || 'Terjadi kesalahan'
      return false
    } finally {
      loading.value = false
    }
  }

  const initAuth = () => {
    // Check if token exists in localStorage
    const token = authService.getToken()
    const storedUser = authService.getStoredUser()

    if (token && storedUser) {
      isAuthenticated.value = true
      staff.value = storedUser
      user.value = storedUser as unknown as UserIdentity
      // Optionally refresh profile from API
      fetchProfile().catch(() => {
        // Token might be expired, clear auth
        logout()
      })
    }
  }

  const clearError = () => {
    error.value = null
  }

  return {
    isAuthenticated,
    staff,
    user,
    loading,
    error,
    login,
    logout,
    fetchProfile,
    updateProfile,
    changePassword,
    initAuth,
    clearError
  }
})

export const useSettingsStore = defineStore('settings', () => {
  const settings = ref<SystemSettings>({
    borrowDuration: 7,
    finePerDay: 1000,
    maxBooksPerMember: 3,
    emailNotifications: true,
    maintenanceMode: false
  })

  const updateSettings = (newSettings: Partial<SystemSettings>) => {
    settings.value = { ...settings.value, ...newSettings }
    localStorage.setItem('settings', JSON.stringify(settings.value))
  }

  const initSettings = () => {
    const saved = localStorage.getItem('settings')
    if (saved) {
      settings.value = JSON.parse(saved)
    }
  }

  return { settings, updateSettings, initSettings }
})
