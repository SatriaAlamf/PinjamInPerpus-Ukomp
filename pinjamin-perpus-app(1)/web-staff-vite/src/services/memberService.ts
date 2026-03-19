import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { Member } from '@/types'

export interface MemberFilters {
  search?: string
  type?: string
  status?: string
  page?: number
  per_page?: number
}

export interface MemberFormData {
  nim_nip: string
  name: string
  email: string
  password?: string
  phone?: string
  address?: string
  type: 'mahasiswa' | 'dosen' | 'staff' | 'umum'
  status?: 'active' | 'blocked' | 'pending'
  photo?: string
  membership_expired_at?: string
}

const memberService = {
  // Get all members (paginated)
  async getMembers(filters: MemberFilters = {}): Promise<PaginatedResponse<Member>> {
    const params = new URLSearchParams()
    if (filters.search) params.append('search', filters.search)
    if (filters.type) params.append('type', filters.type)
    if (filters.status) params.append('status', filters.status)
    if (filters.page) params.append('page', filters.page.toString())
    if (filters.per_page) params.append('per_page', filters.per_page.toString())
    
    const response = await api.get<PaginatedResponse<Member>>(`/members?${params.toString()}`)
    return response.data
  },
  
  // Get single member
  async getMember(id: number): Promise<ApiResponse<Member>> {
    const response = await api.get<ApiResponse<Member>>(`/members/${id}`)
    return response.data
  },
  
  // Create member
  async createMember(data: MemberFormData): Promise<ApiResponse<Member>> {
    const response = await api.post<ApiResponse<Member>>('/members', data)
    return response.data
  },
  
  // Update member
  async updateMember(id: number, data: Partial<MemberFormData>): Promise<ApiResponse<Member>> {
    const response = await api.put<ApiResponse<Member>>(`/members/${id}`, data)
    return response.data
  },
  
  // Delete member
  async deleteMember(id: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/members/${id}`)
    return response.data
  },
  
  // Update member status
  async updateStatus(id: number, status: 'active' | 'blocked' | 'pending'): Promise<ApiResponse<Member>> {
    const response = await api.post<ApiResponse<Member>>(`/members/${id}/toggle-status`, { status })
    return response.data
  },
  
  // Get member borrowing history
  async getBorrowingHistory(id: number): Promise<ApiResponse<any[]>> {
    const response = await api.get<ApiResponse<any[]>>(`/members/${id}/borrowings`)
    return response.data
  },
  
  // Search member by NIM/NIP
  async searchByNimNip(nimNip: string): Promise<ApiResponse<Member>> {
    const response = await api.get<ApiResponse<Member>>(`/members/search/${nimNip}`)
    return response.data
  },
  
  // Get member statistics
  async getStatistics(): Promise<ApiResponse<{
    total_members: number
    active_members: number
    blocked_members: number
    pending_members: number
    by_type: Array<{ type: string; count: number }>
  }>> {
    const response = await api.get<ApiResponse<any>>('/members/statistics')
    return response.data
  },
  
  // Pay fine
  async payFine(id: number, data: { amount: number; payment_method?: string; notes?: string }): Promise<ApiResponse<any>> {
    const response = await api.post<ApiResponse<any>>(`/members/${id}/pay-fines`, data)
    return response.data
  },

  // Get member fine details
  async getFineDetails(id: number): Promise<ApiResponse<any>> {
    const response = await api.get<ApiResponse<any>>(`/members/${id}/fine-details`)
    return response.data
  }
}

export default memberService
