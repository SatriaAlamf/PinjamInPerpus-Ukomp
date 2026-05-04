import api, { type ApiResponse, type PaginatedResponse } from './api'

export interface FineCase {
  id: number
  code: string
  member_id: number
  borrowing_id?: number | null
  status: 'unpaid' | 'pending' | 'paid' | 'failed' | 'expired' | 'cancelled' | 'partially_paid'
  origin: 'automatic' | 'manual'
  subtotal_amount: number
  paid_amount: number
  outstanding_amount: number
  issued_at?: string | null
  due_at?: string | null
  member?: {
    id: number
    member_id?: string
    name: string
    email?: string
  }
  charges?: Array<{
    id: number
    type: string
    description: string
    amount: number
  }>
}

export interface FineFilters {
  search?: string
  status?: string
  member_id?: number
  origin?: string
  page?: number
  per_page?: number
}

const fineService = {
  async getFines(filters: FineFilters = {}): Promise<PaginatedResponse<FineCase>> {
    const params = new URLSearchParams()
    if (filters.search) params.append('search', filters.search)
    if (filters.status) params.append('status', filters.status)
    if (filters.member_id) params.append('member_id', String(filters.member_id))
    if (filters.origin) params.append('origin', filters.origin)
    if (filters.page) params.append('page', String(filters.page))
    if (filters.per_page) params.append('per_page', String(filters.per_page))

    const response = await api.get<PaginatedResponse<FineCase>>(`/fines?${params.toString()}`)
    return response.data
  },

  async getFine(id: number): Promise<ApiResponse<FineCase>> {
    const response = await api.get<ApiResponse<FineCase>>(`/fines/${id}`)
    return response.data
  },

  async createManualFine(payload: {
    member_id: number
    notes?: string
    charges: Array<{ description: string; amount: number; type?: string }>
  }): Promise<ApiResponse<FineCase>> {
    const response = await api.post<ApiResponse<FineCase>>('/fines/manual', payload)
    return response.data
  },

  async payManual(fineCaseId: number, payload: { amount: number; manual_method: string; notes?: string }): Promise<ApiResponse<any>> {
    const response = await api.post<ApiResponse<any>>(`/fines/${fineCaseId}/pay-manual`, payload)
    return response.data
  },

  async createMidtransPayment(fineCaseId: number, payload?: { notes?: string }): Promise<ApiResponse<any>> {
    const response = await api.post<ApiResponse<any>>(`/fines/${fineCaseId}/pay-midtrans`, payload || {})
    return response.data
  }
}

export default fineService
