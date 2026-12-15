import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { StaffMember } from '@/types'

export interface StaffFilters {
  search?: string
  role_id?: number
  status?: string
  page?: number
  per_page?: number
}

export interface StaffFormData {
  name: string
  email: string
  phone?: string
  role_id: number
  nip_nik?: string
  department?: string
}

export interface StaffWithPassword {
  staff: StaffMember
  temporary_password: string
}

const staffService = {
  async getStaff(filters: StaffFilters = {}): Promise<PaginatedResponse<StaffMember>> {
    const params = new URLSearchParams()
    if (filters.search) params.append('search', filters.search)
    if (filters.role_id) params.append('role_id', filters.role_id.toString())
    if (filters.status) params.append('status', filters.status)
    if (filters.page) params.append('page', filters.page.toString())
    if (filters.per_page) params.append('per_page', filters.per_page.toString())

    const response = await api.get<PaginatedResponse<StaffMember>>(`/staff?${params.toString()}`)
    return response.data
  },

  async getStaffMember(id: number): Promise<ApiResponse<StaffMember>> {
    const response = await api.get<ApiResponse<StaffMember>>(`/staff/${id}`)
    return response.data
  },

  async createStaff(data: StaffFormData): Promise<ApiResponse<StaffWithPassword>> {
    const response = await api.post<ApiResponse<StaffWithPassword>>('/staff', data)
    return response.data
  },

  async updateStaff(id: number, data: Partial<StaffFormData>): Promise<ApiResponse<StaffMember>> {
    const response = await api.put<ApiResponse<StaffMember>>(`/staff/${id}`, data)
    return response.data
  },

  async assignRole(id: number, roleId: number): Promise<ApiResponse<StaffMember>> {
    const response = await api.patch<ApiResponse<StaffMember>>(`/staff/${id}/role`, { role_id: roleId })
    return response.data
  },

  async updateStatus(id: number, status: 'active' | 'suspended'): Promise<ApiResponse<StaffMember>> {
    const response = await api.patch<ApiResponse<StaffMember>>(`/staff/${id}/status`, { status })
    return response.data
  },

  async resetPassword(id: number): Promise<ApiResponse<StaffWithPassword>> {
    const response = await api.post<ApiResponse<StaffWithPassword>>(`/staff/${id}/reset-password`)
    return response.data
  },

  async getActivities(id: number, page = 1, perPage = 20): Promise<PaginatedResponse<Record<string, unknown>>> {
    const response = await api.get<PaginatedResponse<Record<string, unknown>>>(
      `/staff/${id}/activities?page=${page}&per_page=${perPage}`
    )
    return response.data
  },
}

export default staffService
