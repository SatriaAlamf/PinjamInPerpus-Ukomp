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
  transactions?: FineTransaction[]
}

export interface FineTransaction {
  id: number
  payment_code: string
  method: 'manual' | 'midtrans' | 'xendit' | string
  manual_method?: string | null
  status: 'pending' | 'paid' | 'failed' | 'expired' | 'cancelled'
  requested_amount: number
  paid_amount: number
  notes?: string | null
  paid_at?: string | null
  created_at?: string | null
  processed_by_user?: { id: number; name: string } | null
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

  /**
   * Picu rekonsiliasi status gateway sekarang juga.
   * Menutup celah saat webhook Midtrans tidak bisa menjangkau server (localhost).
   */
  async syncGateway(): Promise<ApiResponse<{ expired: number; checked: number; updated: number; gateway: boolean }>> {
    const response = await api.post<ApiResponse<{ expired: number; checked: number; updated: number; gateway: boolean }>>(
      '/fines/sync-gateway',
    )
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

  /**
   * Buat transaksi Midtrans Snap untuk satu kasus denda.
   * Balasan berisi `redirect_url` (halaman Snap sandbox) dan `token`.
   */
  async createMidtransPayment(fineCaseId: number, payload?: { notes?: string }): Promise<ApiResponse<any>> {
    const response = await api.post<ApiResponse<any>>(`/fines/${fineCaseId}/pay-midtrans`, payload || {})
    return response.data
  },

  /**
   * Kebijakan pelunasan dari `GET /borrowing-rules` (publik).
   * Dipakai untuk mengunci nominal pembayaran manual: sisa denda harus
   * dilunasi sekaligus kecuali admin mengaktifkan cicilan.
   */
  async getPaymentPolicy(): Promise<{ allowPartial: boolean; dueDays: number }> {
    try {
      const response = await api.get<ApiResponse<Record<string, unknown>>>('/borrowing-rules')
      const rules = response.data?.data ?? {}
      return {
        allowPartial: String(rules.fine_allow_partial_payment ?? '0') === '1',
        dueDays: Number(rules.fine_due_days ?? 0),
      }
    } catch {
      return { allowPartial: false, dueDays: 0 }
    }
  },

  /** Data kuitansi untuk dicetak (endpoint invoice yang sudah tersedia di backend). */
  async getInvoice(transactionId: number): Promise<ApiResponse<any>> {
    const response = await api.get<ApiResponse<any>>(`/fine-payments/${transactionId}/invoice`)
    return response.data
  },

  /**
   * Batalkan pembayaran manual yang salah input. Baris transaksi tidak dihapus:
   * status berubah menjadi `cancelled` dan sisa tagihan kembali.
   */
  async voidManualPayment(fineCaseId: number, transactionId: number, reason: string): Promise<ApiResponse<any>> {
    const response = await api.post<ApiResponse<any>>(
      `/fines/${fineCaseId}/transactions/${transactionId}/void`,
      { reason },
    )
    return response.data
  }
}

export default fineService
