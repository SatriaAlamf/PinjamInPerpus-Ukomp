import api, { type ApiResponse } from './api'

export interface CommunityOverview {
  reports: { new: number; pending: number; resolved_today: number }
  cases: { open: number; in_review: number }
  appeals: { pending: number }
  restrictions: { active: number }
}

export interface CommunityReportItem {
  report_id: number
  reportable_type: 'comment' | 'reading_list' | 'user'
  reportable_id: number
  preview: string | null
  reason_code: string
  reason_text: string | null
  status: 'pending' | 'triaged' | 'resolved' | 'rejected'
  priority: 'low' | 'normal' | 'high' | 'urgent'
  created_at: string | null
  case_id: number | null
  case_code: string | null
  target_owner_id: number | null
  is_repeat_target: boolean
  reporter: { user_id: number | null; username: string | null; display_name: string | null }
}

export interface CommunityAppealItem {
  appeal_id: number
  moderation_action_id: number
  action: string | null
  reason_text: string | null
  message: string
  status: 'pending' | 'accepted' | 'rejected'
  created_at: string | null
}

export interface CommunityPageMeta {
  current_page: number
  last_page: number
  per_page: number
  total: number
}

export interface CommunityReportFilters {
  status?: string
  priority?: string
  type?: string
  page?: number
  per_page?: number
}

export type ModerationActionKind =
  | 'no_violation'
  | 'warning'
  | 'hide_content'
  | 'delete_content'
  | 'restrict_feature'
  | 'suspend_account'

const communityService = {
  async getOverview(): Promise<ApiResponse<CommunityOverview>> {
    const response = await api.get<ApiResponse<CommunityOverview>>('/community/overview')
    return response.data
  },

  async getReports(
    filters: CommunityReportFilters = {}
  ): Promise<ApiResponse<{ items: CommunityReportItem[]; meta: CommunityPageMeta }>> {
    const params = new URLSearchParams()
    if (filters.status) params.append('status', filters.status)
    if (filters.priority) params.append('priority', filters.priority)
    if (filters.type) params.append('type', filters.type)
    params.append('page', String(filters.page ?? 1))
    params.append('per_page', String(filters.per_page ?? 20))

    const response = await api.get<ApiResponse<{ items: CommunityReportItem[]; meta: CommunityPageMeta }>>(
      `/community/reports?${params.toString()}`
    )
    return response.data
  },

  async getReport(id: number): Promise<ApiResponse<CommunityReportItem>> {
    const response = await api.get<ApiResponse<CommunityReportItem>>(`/community/reports/${id}`)
    return response.data
  },

  async resolveReport(
    id: number,
    payload: {
      action: ModerationActionKind
      reason_code: string
      reason_text: string
      duration_days?: number
    }
  ): Promise<
    ApiResponse<{
      action_id: number
      case_id: number | null
      restriction_id: number | null
      report_status: string
    }>
  > {
    const response = await api.post<
      ApiResponse<{
        action_id: number
        case_id: number | null
        restriction_id: number | null
        report_status: string
      }>
    >(`/community/reports/${id}/resolve`, payload)
    return response.data
  },

  async getAppeals(
    filters: { status?: string; page?: number; per_page?: number } = {}
  ): Promise<ApiResponse<{ items: CommunityAppealItem[]; meta: CommunityPageMeta }>> {
    const params = new URLSearchParams()
    if (filters.status) params.append('status', filters.status)
    params.append('page', String(filters.page ?? 1))
    params.append('per_page', String(filters.per_page ?? 20))

    const response = await api.get<ApiResponse<{ items: CommunityAppealItem[]; meta: CommunityPageMeta }>>(
      `/community/appeals?${params.toString()}`
    )
    return response.data
  },

  async decideAppeal(
    id: number,
    payload: { status: 'accepted' | 'rejected'; decision_note?: string }
  ): Promise<ApiResponse<{ appeal_id: number; status: string; reviewed_at: string | null }>> {
    const response = await api.post<
      ApiResponse<{ appeal_id: number; status: string; reviewed_at: string | null }>
    >(`/community/appeals/${id}/decide`, payload)
    return response.data
  },
}

export default communityService
