import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import type { Staff, UserIdentity, StaffAccess, SystemSettings } from '@/types'
import { authService } from '@/services'

export const useAuthStore = defineStore('auth', () => {
  const isAuthenticated = ref(false)
  const staff = ref<Staff | null>(null)
  const user = ref<UserIdentity | null>(null)
  const access = ref<StaffAccess | null>(null)
  const loading = ref(false)
  const error = ref<string | null>(null)

  const permissions = computed<Set<string>>(() => new Set(access.value?.permissions ?? []))
  const roleSlug = computed<string | null>(() => access.value?.role?.slug ?? null)
  const isSuperAdmin = computed<boolean>(() => access.value?.is_super_admin === true)
  const mustChangePassword = computed<boolean>(() => access.value?.must_change_password === true)

  /**
   * Cek satu permission. Backend tetap sumber kebenaran; ini hanya untuk UI.
   */
  const hasPermission = (slug: string): boolean => {
    if (isSuperAdmin.value) return true
    return permissions.value.has(slug)
  }

  const hasAnyPermission = (slugs: string[]): boolean => {
    if (isSuperAdmin.value) return true
    return slugs.some((slug) => permissions.value.has(slug))
  }

  const applyAccess = (nextAccess?: StaffAccess | null) => {
    if (!nextAccess) return
    access.value = nextAccess
    localStorage.setItem('staff_access', JSON.stringify(nextAccess))
  }

  const fetchAccess = async (): Promise<void> => {
    const response = await authService.getAccess()
    if (response.success && response.data) {
      applyAccess(response.data)
    }
  }

  const login = async (
    email: string,
    password: string,
    turnstileToken?: string | null
  ): Promise<boolean> => {
    loading.value = true
    error.value = null

    try {
      const response = await authService.login({ email, password, turnstileToken })

      if (response.success && response.data) {
        const loggedUser = response.data.user

        staff.value = loggedUser
        user.value = loggedUser as unknown as UserIdentity
        isAuthenticated.value = true
        applyAccess(response.data.access)

        if (!response.data.access) {
          // Fallback bila backend tidak mengirim access pada response login.
          try {
            await fetchAccess()
          } catch {
            await authService.logout()
            isAuthenticated.value = false
            staff.value = null
            user.value = null
            error.value = 'Gagal memuat hak akses akun.'
            return false
          }
        }

        return true
      } else {
        error.value = response.message || 'Login gagal'
        return false
      }
    } catch (err: any) {
      if (err.response?.status === 401) {
        // R12: pakai pesan spesifik dari backend (email belum terdaftar vs
        // kata sandi salah), bukan pesan generik yang menutupi penyebabnya.
        error.value = err.response?.data?.message || 'Email atau kata sandi salah'
      } else if (err.response?.status === 403) {
        error.value = err.response.data?.message || 'Akses ditolak. Akun Anda bukan akun staf.'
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
      access.value = null
      isAuthenticated.value = false
      loading.value = false
      localStorage.removeItem('staff_access')
    }
  }

  const fetchProfile = async (): Promise<void> => {
    try {
      const response = await authService.getProfile()
      if (response.success && response.data) {
        // Backend mengembalikan { user, profile, access } (F-04).
        const { user: profileUser, access: profileAccess } = response.data
        staff.value = profileUser
        user.value = profileUser as unknown as UserIdentity
        localStorage.setItem('user', JSON.stringify(profileUser))
        applyAccess(profileAccess)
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
        if (access.value) {
          access.value = { ...access.value, must_change_password: false }
          localStorage.setItem('staff_access', JSON.stringify(access.value))
        }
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
    const token = authService.getToken()
    const storedUser = authService.getStoredUser()

    if (token && storedUser) {
      isAuthenticated.value = true
      staff.value = storedUser
      user.value = storedUser as unknown as UserIdentity
      access.value = authService.getStoredAccess()

      // Segarkan profil + permission dari backend.
      fetchProfile().catch(() => {
        logout()
      })

      if (!access.value) {
        fetchAccess().catch(() => {
          logout()
        })
      }
    }
  }

  const clearError = () => {
    error.value = null
  }

  return {
    isAuthenticated,
    staff,
    user,
    access,
    loading,
    error,
    permissions,
    roleSlug,
    isSuperAdmin,
    mustChangePassword,
    hasPermission,
    hasAnyPermission,
    fetchAccess,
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
