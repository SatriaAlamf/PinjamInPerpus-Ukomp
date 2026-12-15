import api, { type ApiResponse, type PaginatedResponse } from './api'

/**
 * Label QR eksemplar dicetak sebagai JSON:
 * `{"type":"copy","copy_code":"PIP-EX-0001-0001","ulid":"…","book_id":1}`.
 * Backend (`CopyQrResolver`) menerima JSON apa adanya, tetapi mengirim kode
 * ringkas lebih aman: tidak kena batas panjang dan tetap terbaca bila hasil
 * scanner menambahkan baris baru. Format lain dikembalikan apa adanya.
 */
export function normalizeCopyScan(raw: string): string {
  const value = (raw ?? '').replace(/\r|\n/g, '').trim()
  if (!value) return ''

  if (value.startsWith('{')) {
    try {
      const parsed = JSON.parse(value) as Record<string, unknown>
      const candidates = [parsed.copy_code, parsed.code, parsed.ulid, parsed.copyCode]
      for (const candidate of candidates) {
        if (typeof candidate === 'string' && candidate.trim()) return candidate.trim()
      }
    } catch {
      /* bukan JSON valid — pakai nilai mentah */
    }
  }

  return value
}

export type CopyStatus =
  | 'pending_label'
  | 'available'
  | 'on_loan'
  | 'maintenance'
  | 'lost'
  | 'retired'

export type CopyCondition = 'excellent' | 'good' | 'fair' | 'poor' | 'damaged'

export interface CopyBookRef {
  id: number
  title: string
  author?: string
  isbn?: string
  cover?: string | null
  stock?: number
}

export interface CopyLocationRef {
  id: number
  code: string
  name: string
}

export interface BookCopy {
  id: number
  ulid: string
  copy_code: string
  book_id: number
  copy_seq: number
  location_id: number | null
  circulation_status: CopyStatus
  condition: CopyCondition
  notes?: string | null
  retired_reason?: string | null
  retired_at?: string | null
  lost_reported_at?: string | null
  last_inspected_at?: string | null
  created_at: string
  book?: CopyBookRef
  location?: CopyLocationRef | null
  loanable?: boolean
  /** Blueprint v1.0 / D-Q12: informasi QR tercetak (read-only, dari event). */
  has_printed_qr?: boolean | number
  qr_last_printed_at?: string | null
  active_borrowing?: {
    id: number
    status: string
    borrow_date: string
    due_date: string
    member_name?: string | null
    member_id?: string | null
  } | null
}

export interface CopyEvent {
  id: number
  event_type: string
  from_status: string | null
  to_status: string | null
  from_condition: string | null
  to_condition: string | null
  reason: string | null
  actor_role: string | null
  actor?: { id: number; name: string } | null
  created_at: string
}

export interface CopyFilters {
  q?: string
  book_id?: number
  location_id?: number
  status?: string
  condition?: string
  /** Blueprint v1.0 §6.3: rentang tanggal registrasi. */
  created_from?: string
  created_until?: string
  sort?: 'copy_code' | 'created_at' | 'last_inspected_at' | 'condition'
  dir?: 'asc' | 'desc'
  page?: number
  per_page?: number
}

export interface CopyStats {
  total: number
  by_status: Record<CopyStatus, number>
  loanable: number
}

export interface CopyRegistrationPayload {
  book_id: number
  quantity?: number
  location_id?: number | null
  condition?: CopyCondition
  acquired_at?: string | null
  acquisition_source?: 'purchase' | 'donation' | 'transfer' | 'other' | null
  acquisition_price?: number | null
  replacement_price?: number | null
  notes?: string | null
}

export interface CopyRegistrationResult {
  copies: BookCopy[]
  generated_codes: string[]
  batch: string
}

export interface CopyLookupResult {
  type: 'copy' | 'book'
  code: string | null
  copy: {
    id: number
    copy_code: string
    circulation_status: CopyStatus
    condition: CopyCondition
    loanable: boolean
    book_id: number
    location?: CopyLocationRef | null
  } | null
  book: CopyBookRef | null
  active: boolean
}

export interface CopyQrPayload {
  payload: string
  copy_code: string
  svg: string | null
  error?: string
}

export interface Location {
  id: number
  code: string
  name: string
  parent_id?: number | null
  floor?: string | null
  zone?: string | null
  shelf?: string | null
  description?: string | null
  is_active: boolean
  copies_count?: number
}

export interface LocationPayload {
  code: string
  name: string
  parent_id?: number | null
  floor?: string | null
  zone?: string | null
  shelf?: string | null
  description?: string | null
  is_active?: boolean
}

export interface CopyLabelCandidate extends BookCopy {}

export interface LabelPreviewItem {
  book_copy_id: number
  copy_code: string
  book_title: string | null
  author: string | null
  isbn: string | null
  location: string | null
  payload: string
}

export interface LabelPreviewResult {
  labels: LabelPreviewItem[]
  missing: string[]
}

export interface InspectionSession {
  id: number
  code: string
  name: string
  scope_type: 'all' | 'category' | 'location' | 'custom' | 'rack'
  scope_category_id?: number | null
  scope_location_id?: number | null
  scheduled_date: string
  started_at?: string | null
  completed_at?: string | null
  status: 'draft' | 'scheduled' | 'in_progress' | 'completed' | 'completed_with_gaps' | 'cancelled'
  assigned_to?: number | null
  created_by?: number | null
  notes?: string | null
  inspections_count?: number
  assignee?: { id: number; name: string } | null
  creator?: { id: number; name: string } | null
  location?: CopyLocationRef | null
  category?: { id: number; name: string } | null
}

export interface InspectionRow {
  id: number
  book_copy_id: number
  result: 'found' | 'not_found' | 'skipped' | 'damaged' | 'wrong_location'
  condition_observed?: string | null
  notes?: string | null
  inspected_at: string
  book_copy?: {
    id: number
    copy_code: string
    condition: string
    location_id?: number | null
    location?: CopyLocationRef | null
    book?: { id: number; title: string; author?: string }
  }
  inspector?: { id: number; name: string } | null
}

/** Blueprint §11.4: ringkasan 6 angka. */
export interface InspectionSummary {
  expected: number
  found: number
  wrong_location: number
  not_found: number
  damaged: number
  on_loan: number
}

/** Blueprint §11.2: baris daftar ekspektasi. */
export interface ExpectedCopyItem {
  id: number
  copy_code: string
  title?: string | null
  circulation_status: string
  condition: string
  category: 'on_shelf' | 'known_via_transaction'
  scanned: boolean
}

/** Blueprint §11.5: laporan opname read-only. */
export interface InspectionReport {
  session: InspectionSession
  summary: InspectionSummary
  not_found: InspectionRow[]
  wrong_location: InspectionRow[]
  damaged: InspectionRow[]
}

export interface InspectionDetail {
  session: InspectionSession
  summary: InspectionSummary
  inspections: InspectionRow[]
  pagination: { current_page: number; last_page: number; total: number }
}

export interface MaintenanceCase {
  id: number
  book_copy_id: number
  source: string
  severity: 'minor' | 'moderate' | 'severe'
  status:
    | 'reported'
    | 'assessed'
    | 'in_progress'
    | 'completed'
    | 'unrepairable'
    | 'cancelled'
    // Blueprint v1.0 §10 (K-4): alur approval Admin.
    | 'pending_approval'
    | 'approved'
    | 'rejected'
    | 'pending_retirement'
  action?: string | null
  description?: string | null
  estimated_cost?: number | null
  actual_cost?: number | null
  photo_before?: string | null
  photo_after?: string | null
  started_at?: string | null
  completed_at?: string | null
  approval_status?: 'pending_approval' | 'approved' | 'rejected' | null
  approval_note?: string | null
  approved_at?: string | null
  repair_status?: string | null
  final_condition?: string | null
  created_at: string
  pic?: { id: number; name: string } | null
  creator?: { id: number; name: string } | null
  book_copy?: {
    id: number
    copy_code: string
    circulation_status: string
    condition: string
    book?: { id: number; title: string; author?: string }
  }
}

export interface StaffNotification {
  id: number
  type: string
  title: string
  message: string
  read_at: string | null
  created_at: string
  data?: Record<string, unknown> | null
}

export interface ReconciliationDriftRow {
  book_id: number
  title: string
  isbn?: string | null
  stock: number
  copies_total: number
  copies_active: number
  copies_retired: number
  copies_lost: number
}

export interface ReconciliationSummary {
  books: number
  drifted: number
  over: number
  under: number
  stock_total: number
  copies_active: number
}

export interface ReconciliationListResponse {
  success: boolean
  data: ReconciliationDriftRow[]
  pagination: { current_page: number; last_page: number; total: number; per_page: number }
  meta?: { summary?: ReconciliationSummary }
}

/** Blueprint v1.0 §8 — hasil pratinjau/pencatatan cetak QR. */
export interface PrintLabelItem {
  book_copy_id: number
  copy_code: string
  book_title: string | null
  author: string | null
  isbn: string | null
  location: string | null
  payload: string
}

export interface PrintLayout {
  layout: '80x50' | '50x30'
  width_mm: number
  height_mm: number
  per_a4_row: number
}

export interface PrintPreviewResult {
  labels: PrintLabelItem[]
  skipped: { code: string; reason: string }[]
  layout: PrintLayout
}

export interface PrintResult {
  printed: { book_copy_id: number; copy_code: string; reprint: boolean }[]
  skipped: { code: string; reason: string }[]
}

export interface CopyActivityEvent {
  id: number
  event_type: string
  from_status: string | null
  to_status: string | null
  from_condition: string | null
  to_condition: string | null
  reason: string | null
  actor_role: string | null
  created_at: string
  actor?: { id: number; name: string } | null
  book_copy?: {
    id: number
    copy_code: string
    book_id: number
    book?: { id: number; title: string }
  }
}

const toQuery = (filters: object): string => {
  const params = new URLSearchParams()
  Object.entries(filters).forEach(([key, value]) => {
    if (value === undefined || value === null || value === '') return
    params.append(key, String(value))
  })
  const query = params.toString()
  return query ? `?${query}` : ''
}

const copyService = {
  async getCopies(filters: CopyFilters = {}): Promise<PaginatedResponse<BookCopy>> {
    const response = await api.get<PaginatedResponse<BookCopy>>(`/copies${toQuery(filters)}`)
    return response.data
  },

  async getCopy(id: number): Promise<ApiResponse<BookCopy>> {
    const response = await api.get<ApiResponse<BookCopy>>(`/copies/${id}`)
    return response.data
  },

  async getHistory(id: number, page = 1, perPage = 20): Promise<PaginatedResponse<CopyEvent>> {
    const response = await api.get<PaginatedResponse<CopyEvent>>(
      `/copies/${id}/history?page=${page}&per_page=${perPage}`
    )
    return response.data
  },

  async getQr(id: number): Promise<ApiResponse<CopyQrPayload>> {
    const response = await api.get<ApiResponse<CopyQrPayload>>(`/copies/${id}/qr`)
    return response.data
  },

  async getStatistics(bookId?: number): Promise<ApiResponse<CopyStats>> {
    const query = bookId ? `?book_id=${bookId}` : ''
    const response = await api.get<ApiResponse<CopyStats>>(`/copies/statistics${query}`)
    return response.data
  },

  async createCopy(payload: CopyRegistrationPayload): Promise<ApiResponse<CopyRegistrationResult>> {
    const response = await api.post<ApiResponse<CopyRegistrationResult>>('/copies', payload)
    return response.data
  },

  async createCopiesBulk(payload: CopyRegistrationPayload): Promise<ApiResponse<CopyRegistrationResult>> {
    const response = await api.post<ApiResponse<CopyRegistrationResult>>('/copies/bulk', payload)
    return response.data
  },

  async updateCopy(
    id: number,
    payload: Partial<Pick<CopyRegistrationPayload, 'location_id' | 'notes' | 'acquired_at' | 'acquisition_source' | 'acquisition_price' | 'replacement_price'>>
  ): Promise<ApiResponse<BookCopy>> {
    const response = await api.put<ApiResponse<BookCopy>>(`/copies/${id}`, payload)
    return response.data
  },

  async changeCondition(
    id: number,
    payload: { condition: CopyCondition; reason?: string; photos?: string[] }
  ): Promise<ApiResponse<BookCopy>> {
    const response = await api.post<ApiResponse<BookCopy>>(`/copies/${id}/condition`, payload)
    return response.data
  },

  async transition(
    id: number,
    payload: {
      action: string
      reason?: string
      confirm_code?: string
      condition?: CopyCondition
      outcome?: string
      to_status?: CopyStatus
      photos?: string[]
      metadata?: Record<string, unknown>
    }
  ): Promise<ApiResponse<BookCopy>> {
    const response = await api.post<ApiResponse<BookCopy>>(`/copies/${id}/transition`, payload)
    return response.data
  },

  async reportLost(id: number, reason: string): Promise<ApiResponse<BookCopy>> {
    const response = await api.post<ApiResponse<BookCopy>>(`/copies/${id}/report-lost`, { reason })
    return response.data
  },

  async resolveFound(
    id: number,
    payload: { condition: CopyCondition; location_id?: number | null; reason?: string }
  ): Promise<ApiResponse<BookCopy>> {
    const response = await api.post<ApiResponse<BookCopy>>(`/copies/${id}/resolve-found`, payload)
    return response.data
  },

  async retire(id: number, payload: { reason: string; confirm_code: string }): Promise<ApiResponse<BookCopy>> {
    const response = await api.post<ApiResponse<BookCopy>>(`/copies/${id}/retire`, payload)
    return response.data
  },

  async lookup(code: string): Promise<ApiResponse<CopyLookupResult>> {
    const response = await api.post<ApiResponse<CopyLookupResult>>('/copies/lookup', {
      code: normalizeCopyScan(code),
    })
    return response.data
  },

  async lookupBatch(codes: string[]): Promise<ApiResponse<CopyLookupResult[]>> {
    const response = await api.post<ApiResponse<CopyLookupResult[]>>('/copies/lookup/batch', {
      codes: codes.map(normalizeCopyScan),
    })
    return response.data
  },

  async getBookCopies(bookId: number): Promise<ApiResponse<{ book: CopyBookRef; copies: BookCopy[]; stats: CopyStats }>> {
    const response = await api.get<ApiResponse<{ book: CopyBookRef; copies: BookCopy[]; stats: CopyStats }>>(
      `/books/${bookId}/copies`
    )
    return response.data
  },

  async getLocations(includeInactive = false): Promise<ApiResponse<Location[]>> {
    const query = includeInactive ? '?include_inactive=1' : ''
    const response = await api.get<ApiResponse<Location[]>>(`/locations${query}`)
    return response.data
  },

  async createLocation(payload: LocationPayload): Promise<ApiResponse<Location>> {
    const response = await api.post<ApiResponse<Location>>('/locations', payload)
    return response.data
  },

  async updateLocation(id: number, payload: LocationPayload): Promise<ApiResponse<Location>> {
    const response = await api.put<ApiResponse<Location>>(`/locations/${id}`, payload)
    return response.data
  },

  async reprintLabel(id: number, reason?: string): Promise<ApiResponse<BookCopy>> {
    const response = await api.post<ApiResponse<BookCopy>>(`/copies/${id}/label/reprint`, { reason })
    return response.data
  },

  async getInspectionSessions(
    filters: { status?: string; scope_type?: string; page?: number; per_page?: number } = {}
  ): Promise<PaginatedResponse<InspectionSession>> {
    const response = await api.get<PaginatedResponse<InspectionSession>>(`/inspection-sessions${toQuery(filters)}`)
    return response.data
  },

  async createInspectionSession(payload: {
    name: string
    scope_type: 'all' | 'category' | 'location' | 'custom' | 'rack'
    scope_category_id?: number | null
    scope_location_id?: number | null
    scheduled_date?: string | null
    notes?: string | null
  }): Promise<ApiResponse<InspectionSession>> {
    const response = await api.post<ApiResponse<InspectionSession>>('/inspection-sessions', payload)
    return response.data
  },

  async getInspectionSession(id: number, perPage = 100): Promise<ApiResponse<InspectionDetail>> {
    const response = await api.get<ApiResponse<InspectionDetail>>(`/inspection-sessions/${id}?per_page=${perPage}`)
    return response.data
  },

  async startInspectionSession(id: number): Promise<ApiResponse<InspectionSession>> {
    const response = await api.post<ApiResponse<InspectionSession>>(`/inspection-sessions/${id}/start`)
    return response.data
  },

  async scanInspectionSession(
    id: number,
    payload: {
      code: string
      result?: 'found' | 'not_found' | 'skipped' | 'damaged' | 'wrong_location'
      condition_observed?: string | null
      location_observed_id?: number | null
      notes?: string | null
    }
  ): Promise<ApiResponse<InspectionRow>> {
    const response = await api.post<ApiResponse<InspectionRow>>(`/inspection-sessions/${id}/scan`, payload)
    return response.data
  },

  async completeInspectionSession(
    id: number,
    notes?: string
  ): Promise<ApiResponse<{ session: InspectionSession; summary: InspectionSummary; flagged: number }>> {
    const response = await api.post<ApiResponse<{ session: InspectionSession; summary: InspectionSummary; flagged: number }>>(
      `/inspection-sessions/${id}/complete`,
      { notes }
    )
    return response.data
  },

  // ==================== Blueprint v1.0 §11 — Stock opname (K-3) ====================

  async getExpectedList(id: number, limit = 500): Promise<ApiResponse<{ total: number; items: ExpectedCopyItem[] }>> {
    const response = await api.get<ApiResponse<{ total: number; items: ExpectedCopyItem[] }>>(
      `/inspection-sessions/${id}/expected?limit=${limit}`
    )
    return response.data
  },

  async cancelInspectionSession(id: number, reason: string): Promise<ApiResponse<InspectionSession>> {
    const response = await api.post<ApiResponse<InspectionSession>>(`/inspection-sessions/${id}/cancel`, { reason })
    return response.data
  },

  async getInspectionReport(id: number): Promise<ApiResponse<InspectionReport>> {
    const response = await api.get<ApiResponse<InspectionReport>>(`/inspection-sessions/${id}/report`)
    return response.data
  },

  async getMaintenanceCases(
    filters: { status?: string; severity?: string; page?: number; per_page?: number } = {}
  ): Promise<PaginatedResponse<MaintenanceCase>> {
    const response = await api.get<PaginatedResponse<MaintenanceCase>>(`/maintenance${toQuery(filters)}`)
    return response.data
  },

  async createMaintenanceCase(payload: {
    book_copy_id: number
    description: string
    severity?: 'minor' | 'moderate' | 'severe'
    action?: 'repair_internal' | 'repair_external' | 'replace' | 'retire' | null
    estimated_cost?: number | null
    photo_before?: string | null
  }): Promise<ApiResponse<MaintenanceCase>> {
    const response = await api.post<ApiResponse<MaintenanceCase>>('/maintenance', payload)
    return response.data
  },

  async updateMaintenanceCase(
    id: number,
    payload: {
      action: 'assess' | 'start' | 'cancel'
      severity?: 'minor' | 'moderate' | 'severe'
      action_type?: 'repair_internal' | 'repair_external' | 'replace' | 'retire'
      estimated_cost?: number | null
      pic_user_id?: number | null
      notes?: string | null
    }
  ): Promise<ApiResponse<MaintenanceCase>> {
    const response = await api.put<ApiResponse<MaintenanceCase>>(`/maintenance/${id}`, payload)
    return response.data
  },

  async completeMaintenanceCase(
    id: number,
    payload: {
      layak: boolean
      condition?: CopyCondition
      actual_cost?: number | null
      notes?: string | null
      action?: 'repair_internal' | 'repair_external' | 'replace' | 'retire'
      photo_after?: string | null
    }
  ): Promise<ApiResponse<{ case: MaintenanceCase; copy: BookCopy }>> {
    const response = await api.post<ApiResponse<{ case: MaintenanceCase; copy: BookCopy }>>(
      `/maintenance/${id}/complete`,
      payload
    )
    return response.data
  },

  // ==================== Blueprint v1.0 §10 — alur approval Admin (K-4) ====================

  /** Petugas menyelesaikan pemeriksaan awal lalu mengajukan ke Admin. */
  async submitMaintenanceCase(
    id: number,
    payload: {
      severity?: 'minor' | 'moderate' | 'severe'
      action?: 'repair_internal' | 'repair_external' | 'replace' | 'retire'
      estimated_cost?: number | null
      notes?: string | null
    }
  ): Promise<ApiResponse<MaintenanceCase>> {
    const response = await api.post<ApiResponse<MaintenanceCase>>(`/maintenance/${id}/submit`, payload)
    return response.data
  },

  async approveMaintenanceCase(id: number, note?: string): Promise<ApiResponse<MaintenanceCase>> {
    const response = await api.post<ApiResponse<MaintenanceCase>>(`/maintenance/${id}/approve`, { note })
    return response.data
  },

  async rejectMaintenanceCase(id: number, note: string): Promise<ApiResponse<MaintenanceCase>> {
    const response = await api.post<ApiResponse<MaintenanceCase>>(`/maintenance/${id}/reject`, { note })
    return response.data
  },

  /** Unit tidak layak — ajukan pengeluaran (persetujuan Admin). */
  async requestRetirementMaintenanceCase(
    id: number,
    payload: { notes: string; repair_notes?: string | null; actual_cost?: number | null; photo_after?: string | null }
  ): Promise<ApiResponse<MaintenanceCase>> {
    const response = await api.post<ApiResponse<MaintenanceCase>>(`/maintenance/${id}/request-retirement`, payload)
    return response.data
  },

  async approveRetirementMaintenanceCase(
    id: number,
    note: string
  ): Promise<ApiResponse<{ case: MaintenanceCase; copy: BookCopy }>> {
    const response = await api.post<ApiResponse<{ case: MaintenanceCase; copy: BookCopy }>>(
      `/maintenance/${id}/approve-retirement`,
      { note }
    )
    return response.data
  },

  async rejectRetirementMaintenanceCase(id: number, note: string): Promise<ApiResponse<MaintenanceCase>> {
    const response = await api.post<ApiResponse<MaintenanceCase>>(`/maintenance/${id}/reject-retirement`, { note })
    return response.data
  },

  async uploadEvidence(file: File, label?: string): Promise<ApiResponse<{ path: string; url: string; mime: string; size: number }>> {
    const form = new FormData()
    form.append('photo', file)
    if (label) form.append('label', label)

    const response = await api.post<ApiResponse<{ path: string; url: string; mime: string; size: number }>>(
      '/copies/evidence',
      form
    )
    return response.data
  },

  async overrideCopy(
    id: number,
    payload: { to_status: CopyStatus; condition?: CopyCondition | null; reason: string; confirm_code: string }
  ): Promise<ApiResponse<BookCopy>> {
    const response = await api.post<ApiResponse<BookCopy>>(`/copies/${id}/override`, payload)
    return response.data
  },

  async getStaffNotifications(limit = 20): Promise<ApiResponse<{ unread_count: number; notifications: StaffNotification[] }>> {
    const response = await api.get<ApiResponse<{ unread_count: number; notifications: StaffNotification[] }>>(
      `/staff-notifications?limit=${limit}`
    )
    return response.data
  },

  async markStaffNotificationRead(id: number): Promise<ApiResponse<StaffNotification>> {
    const response = await api.post<ApiResponse<StaffNotification>>(`/staff-notifications/${id}/read`)
    return response.data
  },

  async markAllStaffNotificationsRead(): Promise<ApiResponse<{ updated: number }>> {
    const response = await api.post<ApiResponse<{ updated: number }>>('/staff-notifications/read-all')
    return response.data
  },

  async getReconciliation(filters: { q?: string; type?: 'over' | 'under'; page?: number; per_page?: number } = {}) {
    const response = await api.get<ReconciliationListResponse>(`/copies/reconciliation${toQuery(filters)}`)
    return response.data
  },

  /** Ringkasan keselarasan stok judul vs eksemplar (untuk konsol kesiapan). */
  async getReconciliationSummary(): Promise<
    ApiResponse<{
      books: number
      drifted: number
      over: number
      under: number
      stock_total: number
      copies_active: number
    }>
  > {
    const response = await api.get<
      ApiResponse<{
        books: number
        drifted: number
        over: number
        under: number
        stock_total: number
        copies_active: number
      }>
    >('/copies/reconciliation/summary')
    return response.data
  },

  async applyReconciliation(payload: {
    book_id: number
    action: 'sync_cache' | 'register_missing'
    reason: string
  }): Promise<ApiResponse<{
    book_id: number
    action: string
    affected: number
    stock_before: number
    stock_after: number
    copies_active: number
  }>> {
    const response = await api.post<ApiResponse<any>>('/copies/reconciliation/apply', payload)
    return response.data
  },

  // ==================== Blueprint v1.0 §8 — Cetak QR dari daftar ====================

  async previewPrint(payload: { copy_ids: number[]; layout?: '80x50' | '50x30' }): Promise<ApiResponse<PrintPreviewResult>> {
    const response = await api.post<ApiResponse<PrintPreviewResult>>('/copies/print/preview', payload)
    return response.data
  },

  async recordPrint(payload: {
    copy_ids: number[]
    layout?: '80x50' | '50x30'
    printer?: string
    reason?: string
  }): Promise<ApiResponse<PrintResult>> {
    const response = await api.post<ApiResponse<PrintResult>>('/copies/print', payload)
    return response.data
  },

  async reprintPrint(id: number, payload: { layout?: '80x50' | '50x30'; reason?: string }): Promise<ApiResponse<BookCopy>> {
    const response = await api.post<ApiResponse<BookCopy>>(`/copies/${id}/print/reprint`, payload)
    return response.data
  },

  /** URL unduh CSV — pakai window.open/location, bukan axios (blob stream). */
  exportUrl(filters: CopyFilters = {}): string {
    return `/api/copies/export${toQuery(filters)}`
  },

  async getCopyActivity(
    filters: { q?: string; event_type?: string; page?: number; per_page?: number } = {}
  ): Promise<PaginatedResponse<CopyActivityEvent>> {
    const response = await api.get<PaginatedResponse<CopyActivityEvent>>(`/copies/activity${toQuery(filters)}`)
    return response.data
  }
}

export const COPY_STATUS_LABELS: Record<CopyStatus, string> = {
  pending_label: 'Menunggu Label',
  available: 'Tersedia',
  on_loan: 'Dipinjam',
  maintenance: 'Pemeliharaan',
  lost: 'Hilang',
  retired: 'Keluar Koleksi'
}

export const COPY_STATUS_BADGES: Record<CopyStatus, 'success' | 'warning' | 'danger' | 'info' | 'default'> = {
  pending_label: 'warning',
  available: 'success',
  on_loan: 'info',
  maintenance: 'warning',
  lost: 'danger',
  retired: 'default'
}

export const COPY_CONDITION_LABELS: Record<CopyCondition, string> = {
  excellent: 'Sangat Baik',
  good: 'Baik',
  fair: 'Cukup',
  poor: 'Buruk',
  damaged: 'Rusak'
}

export default copyService
