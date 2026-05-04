import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { Borrowing } from '@/types'

export interface BorrowingFilters {
  search?: string
  status?: string          // supports comma-separated e.g. "active,overdue"
  member_id?: number
  book_id?: number
  from_date?: string
  to_date?: string
  page?: number
  per_page?: number
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface BorrowingFormData {
  member_id: number
  book_id: number
  notes?: string
}

export interface ReturnData {
  book_condition?: 'good' | 'fair' | 'poor' | 'damaged' | 'lost'
}

const borrowingService = {
  // Get all borrowings (paginated)
  async getBorrowings(filters: BorrowingFilters = {}): Promise<PaginatedResponse<Borrowing>> {
    const params = new URLSearchParams()
    if (filters.search) params.append('search', filters.search)
    if (filters.status) params.append('status', filters.status)
    if (filters.member_id) params.append('member_id', filters.member_id.toString())
    if (filters.book_id) params.append('book_id', filters.book_id.toString())
    if (filters.from_date) params.append('from_date', filters.from_date)
    if (filters.to_date) params.append('to_date', filters.to_date)
    if (filters.page) params.append('page', filters.page.toString())
    if (filters.per_page) params.append('per_page', filters.per_page.toString())
    if (filters.sort_by) params.append('sort_by', filters.sort_by)
    if (filters.sort_order) params.append('sort_order', filters.sort_order)
    
    const response = await api.get<PaginatedResponse<Borrowing>>(`/borrowings?${params.toString()}`)
    return response.data
  },
  
  // Get single borrowing
  async getBorrowing(id: number): Promise<ApiResponse<Borrowing>> {
    const response = await api.get<ApiResponse<Borrowing>>(`/borrowings/${id}`)
    return response.data
  },
  
  // Create borrowing (loan request)
  async createBorrowing(data: BorrowingFormData): Promise<ApiResponse<Borrowing>> {
    const response = await api.post<ApiResponse<Borrowing>>('/borrowings', data)
    return response.data
  },
  
  // Return a book (POST - matches backend route)
  async returnBook(id: number, data: ReturnData = {}): Promise<ApiResponse<any>> {
    const response = await api.post<ApiResponse<any>>(`/borrowings/${id}/return`, data)
    return response.data
  },
  
  // Scan QR for borrow
  async scanBorrow(data: { member_id: number; qr_data: string }): Promise<ApiResponse<Borrowing>> {
    const response = await api.post<ApiResponse<Borrowing>>('/borrowings/scan-borrow', data)
    return response.data
  },
  
  // Scan QR for return
  async scanReturn(data: { qr_data: string; book_condition?: string }): Promise<ApiResponse<any>> {
    const response = await api.post<ApiResponse<any>>('/borrowings/scan-return', data)
    return response.data
  },
  
  // Get active borrowings (paginated, includes active + overdue)
  async getActiveBorrowings(page: number = 1, perPage: number = 15): Promise<PaginatedResponse<Borrowing>> {
    const response = await api.get<PaginatedResponse<Borrowing>>(`/borrowings/active?page=${page}&per_page=${perPage}`)
    return response.data
  },
  
  // Get overdue borrowings (paginated)
  async getOverdueBorrowings(page: number = 1, perPage: number = 15): Promise<PaginatedResponse<Borrowing>> {
    const response = await api.get<PaginatedResponse<Borrowing>>(`/borrowings/overdue?page=${page}&per_page=${perPage}`)
    return response.data
  },
  
  // Update overdue status
  async updateOverdueStatus(): Promise<ApiResponse<{ updated_count: number }>> {
    const response = await api.post<ApiResponse<any>>('/borrowings/update-overdue')
    return response.data
  },

  // Get recent borrowings (for dashboard)
  async getRecentBorrowings(limit: number = 10): Promise<ApiResponse<Borrowing[]>> {
    const response = await api.get<ApiResponse<any>>(`/borrowings?per_page=${limit}&sort_by=created_at&sort_order=desc`)
    return {
      success: response.data.success,
      data: response.data.data || []
    }
  }
}

export default borrowingService
