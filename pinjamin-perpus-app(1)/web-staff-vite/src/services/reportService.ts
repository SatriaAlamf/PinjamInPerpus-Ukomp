import api, { type ApiResponse } from './api'

export interface ReportFilters {
  start_date?: string
  end_date?: string
  type?: string
}

export interface BorrowingReport {
  total_borrowings: number
  total_returns: number
  overdue_count: number
  total_fines_collected: number
  by_category: Array<{ category: string; count: number }>
  by_member_type: Array<{ type: string; count: number }>
  daily_data: Array<{ date: string; borrowings: number; returns: number }>
}

export interface MemberReport {
  total_members: number
  new_members: number
  active_members: number
  blocked_members: number
  by_type: Array<{ type: string; count: number }>
  members_with_fines: Array<{ id: number; member_id: string | null; name: string; fines: number }>
}

export interface BookReport {
  total_books: number
  total_copies: number
  available_copies: number
  most_borrowed: Array<{ title: string; borrow_count: number }>
  never_borrowed: Array<{ title: string; author: string }>
  by_category: Array<{ category: string; count: number }>
}

const reportService = {
  // Generate borrowing report
  async getBorrowingReport(filters: ReportFilters = {}): Promise<ApiResponse<BorrowingReport>> {
    const params = new URLSearchParams()
    if (filters.start_date) params.append('start_date', filters.start_date)
    if (filters.end_date) params.append('end_date', filters.end_date)
    
    const response = await api.get<ApiResponse<BorrowingReport>>(`/reports/borrowings?${params.toString()}`)
    return response.data
  },
  
  // Generate member report
  async getMemberReport(filters: ReportFilters = {}): Promise<ApiResponse<MemberReport>> {
    const params = new URLSearchParams()
    if (filters.start_date) params.append('start_date', filters.start_date)
    if (filters.end_date) params.append('end_date', filters.end_date)
    
    const response = await api.get<ApiResponse<MemberReport>>(`/reports/members?${params.toString()}`)
    return response.data
  },
  
  // Generate book report
  async getBookReport(): Promise<ApiResponse<BookReport>> {
    const response = await api.get<ApiResponse<BookReport>>('/reports/books')
    return response.data
  },
  
  // Export report to PDF (returns blob URL)
  async exportPdf(reportType: string, filters: ReportFilters = {}): Promise<Blob> {
    const params = new URLSearchParams()
    if (filters.start_date) params.append('start_date', filters.start_date)
    if (filters.end_date) params.append('end_date', filters.end_date)
    params.append('format', 'pdf')
    
    const response = await api.get(`/reports/${reportType}/export?${params.toString()}`, {
      responseType: 'blob'
    })
    return response.data
  },
  
  // Export report to Excel (returns blob URL)
  async exportExcel(reportType: string, filters: ReportFilters = {}): Promise<Blob> {
    const params = new URLSearchParams()
    if (filters.start_date) params.append('start_date', filters.start_date)
    if (filters.end_date) params.append('end_date', filters.end_date)
    params.append('format', 'xlsx')
    
    const response = await api.get(`/reports/${reportType}/export?${params.toString()}`, {
      responseType: 'blob'
    })
    return response.data
  }
}

export default reportService
