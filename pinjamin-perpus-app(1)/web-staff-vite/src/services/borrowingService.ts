import api, { type ApiResponse, type PaginatedResponse } from './api'
import { normalizeCopyScan } from './copyService'
import type { Borrowing } from '@/types'

export interface BorrowingFilters {
  search?: string
  status?: string          // supports comma-separated e.g. "active,overdue"
  member_id?: number
  book_id?: number
  from_date?: string
  to_date?: string
  /** Kanal transaksi: web_staff (meja) atau mobile. */
  source?: 'web_staff' | 'mobile' | 'system'
  page?: number
  per_page?: number
  sort_by?: string
  sort_order?: 'asc' | 'desc'
}

export interface BorrowingFormData {
  member_id: number
  book_id: number
  notes?: string
  /**
   * true = langsung aktif karena buku diserahkan di meja (satu langkah).
   * Butuh izin borrowings.approve; tanpa izin backend menolak 403.
   */
  auto_confirm?: boolean
  book_condition?: 'good' | 'fair' | 'poor' | 'damaged' | 'lost'
}

export interface ReturnData {
  book_condition?: 'good' | 'fair' | 'poor' | 'damaged' | 'lost'
}

export interface ExtensionData {
  days?: number
  reason?: string
}

export interface CheckoutItem {
  book_id: number
  copy_code?: string
}

export interface CheckoutPayload {
  member_id: number
  items: CheckoutItem[]
  notes?: string
}

export interface CheckoutResult {
  batch: string
  checkout_key: string
  replay: boolean
  borrowings: any[]
  summary: { total_items: number; due_date: string | null }
}

/** Hasil check-in — Blueprint v1.0 §9.2: kasus pemeliharaan otomatis. */
export interface CheckinResult {
  borrowing: any
  copy?: { id: number; copy_code: string; circulation_status: string; condition: string } | null
  fine: number
  fine_case?: any
  maintenance_case?: { id: number; status: string; repair_status: string; description: string } | null
  outcome: string
}

export interface CheckinPayload {
  outcome: 'returned_good' | 'returned_damaged' | 'lost'
  condition: 'excellent' | 'good' | 'fair' | 'poor' | 'damaged'
  photos?: string[]
}

/**
 * Hasil identifikasi eksemplar di meja sirkulasi (`POST /borrowings/lookup-copy`).
 * Berisi pinjaman aktif beserta anggota peminjam, buku, dan eksemplar fisiknya.
 */
export interface CopyLoanLookup {
  borrowing: Borrowing & {
    days_remaining?: number
    is_overdue?: boolean
    days_overdue?: number
    calculated_fine?: number
  }
  member: {
    id: number
    member_id: string | null
    name: string
    email?: string | null
    phone?: string | null
    status?: string | null
    type?: string | null
    fines?: number | null
    is_blocked_by_fine?: boolean | null
    membership_type?: { id: number; name: string; max_books?: number | null } | null
  } | null
  book: { id: number; title: string; author?: string | null; cover?: string | null; isbn?: string | null } | null
  copy: {
    id: number
    copy_code: string
    condition?: string | null
    circulation_status?: string | null
    location?: { id: number; code: string; name: string } | null
  } | null
  scanned?: { type: string; copy_code?: string | null; book_id?: number | null }
}

/**
 * Hasil pratinjau peminjaman. Backend menghitung ini tanpa menulis apa pun,
 * jadi petugas bisa melihat konsekuensinya sebelum menekan tombol.
 */
export interface BorrowingQuote {
  eligible: boolean
  errors: string[]
  member: {
    id: number
    member_id: string | null
    name: string
    max_books: number
    active_loans: number
    remaining_quota: number
    outstanding_fines: number
    blocked_by_fine: boolean
  }
  book: {
    id: number
    title: string
    stock: number
    available_stock: number
  }
  loan: {
    duration_days: number
    borrow_date: string
    due_date: string
  }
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
    if (filters.source) params.append('source', filters.source)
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

  /**
   * Pratinjau kelayakan peminjaman tanpa menulis apa pun.
   * Dipakai untuk menampilkan peringatan sebelum petugas menekan tombol.
   */
  async quote(memberId: number, bookId: number): Promise<ApiResponse<BorrowingQuote>> {
    const response = await api.get<ApiResponse<BorrowingQuote>>('/borrowings/quote', {
      params: { member_id: memberId, book_id: bookId }
    })
    return response.data
  },

  /**
   * Perpanjang pinjaman langsung oleh petugas (tanpa pengajuan anggota).
   * Menumpang izin borrowings.approve.
   */
  async extend(id: number, data: ExtensionData = {}): Promise<ApiResponse<Borrowing>> {
    const response = await api.post<ApiResponse<Borrowing>>(`/borrowings/${id}/extend`, data)
    return response.data
  },
  
  // Return a book (POST - matches backend route)
  // Checkout batch berbasis eksemplar (opsional copy_code per item)
  async checkoutBatch(payload: CheckoutPayload, idempotencyKey?: string): Promise<ApiResponse<CheckoutResult>> {
    const response = await api.post<ApiResponse<CheckoutResult>>('/borrowings/checkout', payload, {
      headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined
    })
    return response.data
  },

  // Check-in dengan outcome + kondisi + foto bukti (staff)
  async checkin(id: number, payload: CheckinPayload, idempotencyKey?: string): Promise<ApiResponse<CheckinResult>> {
    // Blueprint v1.0 §9.3: klik ganda / retry jaringan tidak boleh
    // memproses check-in dua kali.
    const response = await api.post<ApiResponse<CheckinResult>>(`/borrowings/${id}/checkin`, payload, {
      headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined
    })
    return response.data
  },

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

  /**
   * Identifikasi peminjam dari QR eksemplar, tanpa memilih anggota lebih dulu.
   * Jalur ini dipakai mode Pengembalian & Perpanjangan di halaman Sirkulasi.
   */
  async lookupByCopy(code: string): Promise<ApiResponse<CopyLoanLookup>> {
    const response = await api.post<ApiResponse<CopyLoanLookup>>('/borrowings/lookup-copy', {
      code: normalizeCopyScan(code),
    })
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
