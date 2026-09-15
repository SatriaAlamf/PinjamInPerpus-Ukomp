import api, { type ApiResponse } from './api'
import type { Staff } from '@/types'

export interface LoginCredentials {
  email: string
  password: string
}

export interface LoginResponse {
  user: Staff
  token: string
}

export interface RegisterData {
  name: string
  email: string
  password: string
  password_confirmation: string
  role?: string
}

const authService = {
  // Login user (staff/admin or central user)
  async login(credentials: LoginCredentials): Promise<ApiResponse<LoginResponse>> {
    let response
    try {
      response = await api.post<ApiResponse<LoginResponse>>('/auth/login', credentials)
    } catch (e) {
      response = await api.post<ApiResponse<LoginResponse>>('/staff/login', credentials)
    }

    if (response.data.success && response.data.data?.token) {
      localStorage.setItem('auth_token', response.data.data.token)
      localStorage.setItem('user', JSON.stringify(response.data.data.user))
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
    }
  },
  
  // Get current user profile
  async getProfile(): Promise<ApiResponse<Staff>> {
    const response = await api.get<ApiResponse<Staff>>('/staff/profile')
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
    const response = await api.put<ApiResponse<null>>('/staff/change-password', data)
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
  
  // Get stored token
  getToken(): string | null {
    return localStorage.getItem('auth_token')
  }
}

export default authService
