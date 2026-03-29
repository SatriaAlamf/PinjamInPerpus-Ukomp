import api, { type ApiResponse, type PaginatedResponse } from './api'

export interface UserFilters {
  search?: string
  account_type?: 'guest' | 'member'
  status?: 'active' | 'blocked' | 'pending'
  sort_by?: 'name' | 'email' | 'status' | 'account_type' | 'member_id' | 'membership_requested_at' | 'created_at'
  sort_order?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

export interface MobileUser {
  id: number
  name: string
  email: string
  phone?: string | null
  status: 'active' | 'blocked' | 'pending'
  account_type: 'guest' | 'member'
  member_id?: string | null
  membership_status: 'guest' | 'membership_pending' | 'member_active'
  membership_requested_at?: string | null
  membership_rejection_reason?: string | null
  photo?: string | null
  created_at?: string
}

const userService = {
  async getUsers(filters: UserFilters = {}): Promise<PaginatedResponse<MobileUser>> {
    const params = new URLSearchParams()

    if (filters.search) params.append('search', filters.search)
    if (filters.account_type) params.append('account_type', filters.account_type)
    if (filters.status) params.append('status', filters.status)
    if (filters.sort_by) params.append('sort_by', filters.sort_by)
    if (filters.sort_order) params.append('sort_order', filters.sort_order)
    if (filters.page) params.append('page', String(filters.page))
    if (filters.per_page) params.append('per_page', String(filters.per_page))

    const query = params.toString()
    const response = await api.get<PaginatedResponse<MobileUser>>(`/users${query ? `?${query}` : ''}`)
    return response.data
  },

  async getUser(id: number): Promise<ApiResponse<MobileUser>> {
    const response = await api.get<ApiResponse<MobileUser>>(`/users/${id}`)
    return response.data
  },

  async updateStatus(id: number, status: 'active' | 'blocked'): Promise<ApiResponse<MobileUser>> {
    const response = await api.post<ApiResponse<MobileUser>>(`/users/${id}/status`, { status })
    return response.data
  }
}

export default userService
