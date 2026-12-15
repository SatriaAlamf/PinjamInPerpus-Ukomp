import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { MembershipType, MembershipApplication } from '@/types'

export interface MembershipTypeFormData {
  name: string
  code: string
  description?: string
  max_books: number
  loan_duration_days: number
  max_renewals: number
  renewal_duration_days: number
  fine_per_day: number
  is_active?: boolean
}

export interface ApplicationReviewData {
  action: 'approve' | 'reject' | 'revision'
  rejection_reason?: string
  revision_notes?: string
  /** R19: koreksi data oleh petugas sebelum menyetujui. */
  full_name?: string
  phone?: string
  address?: string
  membership_type_id?: number
  identity_type?: string
  identity_number?: string | null
  nik?: string | null
  date_of_birth?: string | null
  gender?: string | null
  province_code?: string | null
  province_name?: string | null
  city_code?: string | null
  city_name?: string | null
  district_code?: string | null
  district_name?: string | null
  village_code?: string | null
  village_name?: string | null
  postal_code?: string | null
  institutional_number?: string | null
  nisn?: string | null
  institution_name?: string | null
}

export interface ApplicationFilters {
  status?: string
  membership_type_id?: number
  search?: string
  page?: number
  per_page?: number
}

const membershipService = {
  // Get active membership types (for selects & policy rules)
  async getMembershipTypes(includeInactive = false): Promise<ApiResponse<MembershipType[]>> {
    const url = includeInactive ? '/membership-types?include_inactive=1' : '/membership-types'
    const response = await api.get<ApiResponse<MembershipType[]>>(url)
    return response.data
  },

  // Get single membership type
  async getMembershipType(id: number): Promise<ApiResponse<MembershipType>> {
    const response = await api.get<ApiResponse<MembershipType>>(`/membership-types/${id}`)
    return response.data
  },

  // Create membership type (Admin/Staff)
  async createMembershipType(data: MembershipTypeFormData): Promise<ApiResponse<MembershipType>> {
    const response = await api.post<ApiResponse<MembershipType>>('/membership-types', data)
    return response.data
  },

  // Update membership type (Admin/Staff)
  async updateMembershipType(id: number, data: Partial<MembershipTypeFormData>): Promise<ApiResponse<MembershipType>> {
    const response = await api.put<ApiResponse<MembershipType>>(`/membership-types/${id}`, data)
    return response.data
  },

  // Delete membership type (Admin/Staff)
  async deleteMembershipType(id: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/membership-types/${id}`)
    return response.data
  },

  // Get membership applications (Staff review)
  async getApplications(filters: ApplicationFilters = {}): Promise<PaginatedResponse<MembershipApplication>> {
    const params = new URLSearchParams()
    if (filters.status) params.append('status', filters.status)
    if (filters.membership_type_id) params.append('membership_type_id', filters.membership_type_id.toString())
    if (filters.search) params.append('search', filters.search)
    if (filters.page) params.append('page', filters.page.toString())
    if (filters.per_page) params.append('per_page', filters.per_page.toString())

    const response = await api.get<PaginatedResponse<MembershipApplication>>(`/membership-applications?${params.toString()}`)
    return response.data
  },

  // Get single application detail
  async getApplication(id: number): Promise<ApiResponse<MembershipApplication>> {
    const response = await api.get<ApiResponse<MembershipApplication>>(`/membership-applications/${id}`)
    return response.data
  },

  // Review application (Approve, Reject, Revision)
  async reviewApplication(id: number, data: ApplicationReviewData): Promise<ApiResponse<MembershipApplication>> {
    const response = await api.post<ApiResponse<MembershipApplication>>(`/membership-applications/${id}/review`, data)
    return response.data
  }
}

export default membershipService
