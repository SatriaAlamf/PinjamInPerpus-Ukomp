import axios, { type AxiosInstance, type InternalAxiosRequestConfig, type AxiosResponse } from 'axios'

// Base API configuration
const API_BASE_URL = import.meta.env.VITE_API_URL || 'http://localhost:8000/api'

// Create axios instance
const api: AxiosInstance = axios.create({
  baseURL: API_BASE_URL,
  timeout: 30000,
  headers: {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
  },
})

// Request interceptor - add auth token
api.interceptors.request.use(
  (config: InternalAxiosRequestConfig) => {
    const token = localStorage.getItem('auth_token')
    if (token) {
      config.headers.Authorization = `Bearer ${token}`
    }
    return config
  },
  (error) => {
    return Promise.reject(error)
  }
)

// Response interceptor - handle errors
api.interceptors.response.use(
  (response: AxiosResponse) => {
    return response
  },
  (error) => {
    if (error.response) {
      const status = error.response.status
      
      // Handle unauthorized
      if (status === 401) {
        localStorage.removeItem('auth_token')
        localStorage.removeItem('user')
        localStorage.removeItem('staff_access')
        window.location.href = '/login'
      }
      
      // Handle forbidden.
      // Hanya `must_change_password` yang dialihkan: itu status akun, bukan sekadar
      // satu request ditolak. 403 lain dibiarkan ditangani pemanggil (pesan error di
      // halaman) supaya request latar belakang (polling notifikasi, badge, dsb.) tidak
      // melempar pengguna ke /forbidden padahal halaman yang dibuka memang berhak.
      // Akses per-halaman sudah dijaga router guard (meta.permission).
      if (status === 403) {
        const code = error.response.data?.code
        const hasToken = !!localStorage.getItem('auth_token')
        const onForbidden = window.location.pathname === '/forbidden'

        if (code === 'must_change_password' && hasToken && !onForbidden) {
          window.location.href = '/forbidden?reason=must_change_password'
        } else if (code !== 'must_change_password') {
          console.warn('403 Forbidden:', error.config?.url, error.response.data?.message)
        }
      }
      
      // Handle validation errors
      if (status === 422) {
        console.error('Validation error:', error.response.data)
      }
      
      // Handle server errors
      if (status >= 500) {
        console.error('Server error:', error.response.data)
      }
    } else if (error.request) {
      console.error('Network error - no response received')
    } else {
      console.error('Error:', error.message)
    }
    
    return Promise.reject(error)
  }
)

// Generic API response type
export interface ApiResponse<T> {
  success: boolean
  message?: string
  data: T
}

// Pagination info from backend
export interface PaginationInfo {
  current_page: number
  last_page: number
  per_page: number
  total: number
  from: number | null
  to: number | null
}

// Paginated response type - matches Laravel backend format
export interface PaginatedResponse<T> {
  success: boolean
  message?: string
  data: T[]
  pagination: PaginationInfo
  /** Agregat opsional dari server; tidak semua endpoint mengirimnya. */
  meta?: Record<string, number | string | null>
}

export default api
