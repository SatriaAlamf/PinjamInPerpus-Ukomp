import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { ExtensionRequest } from '@/types'

export interface ExtensionFilters {
  status?: string
  member_id?: number
  borrowing_id?: number
  page?: number
  per_page?: number
}

const extensionService = {
  // Get all extension requests (paginated)
  async getExtensions(filters: ExtensionFilters = {}): Promise<PaginatedResponse<ExtensionRequest>> {
    const params = new URLSearchParams()
    if (filters.status) params.append('status', filters.status)
    if (filters.member_id) params.append('member_id', filters.member_id.toString())
    if (filters.borrowing_id) params.append('borrowing_id', filters.borrowing_id.toString())
    if (filters.page) params.append('page', filters.page.toString())
    
    const response = await api.get<PaginatedResponse<ExtensionRequest>>(`/extensions?${params.toString()}`)
    return response.data
  },
  
  // Get single extension request
  async getExtension(id: number): Promise<ApiResponse<ExtensionRequest>> {
    const response = await api.get<ApiResponse<ExtensionRequest>>(`/extensions/${id}`)
    return response.data
  },
  
  // Approve extension request
  async approveExtension(id: number, data?: { notes?: string; new_due_date?: string }): Promise<ApiResponse<ExtensionRequest>> {
    const response = await api.post<ApiResponse<ExtensionRequest>>(`/extensions/${id}/approve`, data || {})
    return response.data
  },
  
  // Reject extension request
  async rejectExtension(id: number, data: { rejection_reason: string }): Promise<ApiResponse<ExtensionRequest>> {
    const response = await api.post<ApiResponse<ExtensionRequest>>(`/extensions/${id}/reject`, data)
    return response.data
  },
  
  // Get pending extension requests
  async getPendingExtensions(): Promise<ApiResponse<ExtensionRequest[]>> {
    const response = await api.get<ApiResponse<ExtensionRequest[]>>('/extensions/pending')
    return response.data
  },
  
  // Get extension statistics
  async getStatistics(): Promise<ApiResponse<{
    total_requests: number
    pending_requests: number
    approved_requests: number
    rejected_requests: number
  }>> {
    const response = await api.get<ApiResponse<any>>('/extension-requests/statistics')
    return response.data
  }
}

export default extensionService
