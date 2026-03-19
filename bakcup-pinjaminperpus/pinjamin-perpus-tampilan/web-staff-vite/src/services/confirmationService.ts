import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { Member, Borrowing, ExtensionRequest } from '@/types'

export interface ConfirmationCounts {
  registrations: number
  borrowings: number
  returns: number
  extensions: number
  total: number
}

export interface AllConfirmations {
  registrations: Member[]
  borrowings: Borrowing[]
  returns: Borrowing[]
  extensions: ExtensionRequest[]
  counts: ConfirmationCounts
}

const confirmationService = {
  // Get all pending confirmations
  async getAllConfirmations(): Promise<ApiResponse<AllConfirmations>> {
    const response = await api.get<ApiResponse<AllConfirmations>>('/confirmations')
    return response.data
  },

  // Get confirmation counts only (for badges)
  async getCounts(): Promise<ApiResponse<ConfirmationCounts>> {
    const response = await api.get<ApiResponse<ConfirmationCounts>>('/confirmations/counts')
    return response.data
  },

  // Get pending member registrations
  async getPendingRegistrations(params?: { search?: string; page?: number }): Promise<PaginatedResponse<Member>> {
    const queryParams = new URLSearchParams()
    if (params?.search) queryParams.append('search', params.search)
    if (params?.page) queryParams.append('page', params.page.toString())
    
    const response = await api.get<PaginatedResponse<Member>>(`/confirmations/registrations?${queryParams.toString()}`)
    return response.data
  },

  // Get pending borrowings
  async getPendingBorrowings(params?: { search?: string; page?: number }): Promise<PaginatedResponse<Borrowing>> {
    const queryParams = new URLSearchParams()
    if (params?.search) queryParams.append('search', params.search)
    if (params?.page) queryParams.append('page', params.page.toString())
    
    const response = await api.get<PaginatedResponse<Borrowing>>(`/confirmations/borrowings?${queryParams.toString()}`)
    return response.data
  },

  // Get pending returns
  async getPendingReturns(params?: { search?: string; page?: number }): Promise<PaginatedResponse<Borrowing>> {
    const queryParams = new URLSearchParams()
    if (params?.search) queryParams.append('search', params.search)
    if (params?.page) queryParams.append('page', params.page.toString())
    
    const response = await api.get<PaginatedResponse<Borrowing>>(`/confirmations/returns?${queryParams.toString()}`)
    return response.data
  },

  // Get pending extensions
  async getPendingExtensions(params?: { search?: string; page?: number }): Promise<PaginatedResponse<ExtensionRequest>> {
    const queryParams = new URLSearchParams()
    if (params?.search) queryParams.append('search', params.search)
    if (params?.page) queryParams.append('page', params.page.toString())
    
    const response = await api.get<PaginatedResponse<ExtensionRequest>>(`/confirmations/extensions?${queryParams.toString()}`)
    return response.data
  },

  // === Member Registration Actions ===
  
  // Approve member registration
  async approveMember(id: number): Promise<ApiResponse<Member>> {
    const response = await api.post<ApiResponse<Member>>(`/members/${id}/approve`)
    return response.data
  },

  // Reject member registration
  async rejectMember(id: number, data: { reason: string }): Promise<ApiResponse<null>> {
    const response = await api.post<ApiResponse<null>>(`/members/${id}/reject`, data)
    return response.data
  },

  // === Borrowing Actions ===
  
  // Confirm borrowing
  async confirmBorrowing(id: number, data?: { book_condition?: string }): Promise<ApiResponse<Borrowing>> {
    const response = await api.post<ApiResponse<Borrowing>>(`/borrowings/${id}/confirm`, data || {})
    return response.data
  },

  // Reject borrowing
  async rejectBorrowing(id: number, data: { reason: string }): Promise<ApiResponse<Borrowing>> {
    const response = await api.post<ApiResponse<Borrowing>>(`/borrowings/${id}/reject`, data)
    return response.data
  },

  // === Return Actions ===
  
  // Confirm return
  async confirmReturn(id: number, data?: { book_condition?: string }): Promise<ApiResponse<{
    borrowing: Borrowing
    fine: number
    member_total_fines: number
  }>> {
    const response = await api.post<ApiResponse<any>>(`/borrowings/${id}/confirm-return`, data || {})
    return response.data
  },

  // Reject return request
  async rejectReturn(id: number, data: { reason: string }): Promise<ApiResponse<Borrowing>> {
    const response = await api.post<ApiResponse<Borrowing>>(`/borrowings/${id}/reject-return`, data)
    return response.data
  },

  // === Extension Actions ===
  
  // Approve extension
  async approveExtension(id: number, data?: { new_due_date?: string }): Promise<ApiResponse<ExtensionRequest>> {
    const response = await api.post<ApiResponse<ExtensionRequest>>(`/extensions/${id}/approve`, data || {})
    return response.data
  },

  // Reject extension
  async rejectExtension(id: number, data: { reason: string }): Promise<ApiResponse<ExtensionRequest>> {
    const response = await api.post<ApiResponse<ExtensionRequest>>(`/extensions/${id}/reject`, data)
    return response.data
  }
}

export default confirmationService
