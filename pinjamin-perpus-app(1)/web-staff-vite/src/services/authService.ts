import api, { type ApiResponse } from './api'
import type { Staff, StaffAccess } from '@/types'

export interface LoginCredentials {
  email: string
  password: string
  /** Token Cloudflare Turnstile. Opsional: hanya dikirim bila widget aktif. */
  turnstileToken?: string | null
}

export interface LoginResponse {
  user: Staff
  token: string
  access?: StaffAccess
  profile?: unknown
}

export interface ProfileResponse {
  user: Staff
  profile: unknown
  access?: StaffAccess
}

export interface RegisterData {
  name: string
  email: string
  password: string
  password_confirmation: string
  role?: string
}

const authService = {
  // Login staff (backend memvalidasi role staff pada /staff/login)
  async login(credentials: LoginCredentials): Promise<ApiResponse<LoginResponse>> {
    const response = await api.post<ApiResponse<LoginResponse>>('/staff/login', {
      email: credentials.email,
      password: credentials.password,
      ...(credentials.turnstileToken
        ? { 'cf-turnstile-response': credentials.turnstileToken }
        : {}),
    })

    if (response.data.success && response.data.data?.token) {
      localStorage.setItem('auth_token', response.data.data.token)
      localStorage.setItem('user', JSON.stringify(response.data.data.user))
      if (response.data.data.access) {
        localStorage.setItem('staff_access', JSON.stringify(response.data.data.access))
      }
    }

    return response.data
  },
  
  // Logout user
  async logout(): Promise<void> {
    try {
      await api.post('/staff/logout')
    } finally {
      localStorage.removeItem('auth_token')
      localStorage.removeItem('user')
      localStorage.removeItem('staff_access')
    }
  },
  
  // Get current user profile — backend mengembalikan { user, profile, access }
  async getProfile(): Promise<ApiResponse<ProfileResponse>> {
    const response = await api.get<ApiResponse<ProfileResponse>>('/staff/profile')
    return response.data
  },

  // Get RBAC access (role + permissions)
  async getAccess(): Promise<ApiResponse<StaffAccess>> {
    const response = await api.get<ApiResponse<StaffAccess>>('/staff/access')
    return response.data
  },
  
  // Update profile
  async updateProfile(data: Partial<Staff>): Promise<ApiResponse<Staff>> {
    const response = await api.put<ApiResponse<Staff>>('/staff/profile', data)
    if (response.data.success) {
      localStorage.setItem('user', JSON.stringify(response.data.data))
    }
    return response.data
  },
  
  // Change password
  async changePassword(data: { current_password: string; password: string; password_confirmation: string }): Promise<ApiResponse<null>> {
    const response = await api.post<ApiResponse<null>>('/staff/change-password', data)
    return response.data
  },
  
  // Check if user is authenticated
  isAuthenticated(): boolean {
    return !!localStorage.getItem('auth_token')
  },
  
  // Get stored user
  getStoredUser(): Staff | null {
    const user = localStorage.getItem('user')
    return user ? JSON.parse(user) : null
  },

  // Get cached access (offline fallback sebelum fetchAccess selesai)
  getStoredAccess(): StaffAccess | null {
    const access = localStorage.getItem('staff_access')
    return access ? JSON.parse(access) : null
  },
  
  // Get stored token
  getToken(): string | null {
    return localStorage.getItem('auth_token')
  }
}

export default authService
