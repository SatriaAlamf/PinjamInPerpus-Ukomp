import api, { type ApiResponse, type PaginatedResponse } from './api'
import type { Notification, NotificationStats, SendNotificationData, BroadcastNotificationData } from '@/types'

export interface NotificationFilters {
  search?: string
  type?: string
  member_id?: number
  is_read?: boolean
  page?: number
  per_page?: number
}

const notificationService = {
  /**
   * Get all notifications (staff view) — paginated with filters
   * GET /api/notifications
   */
  async getNotifications(filters: NotificationFilters = {}): Promise<PaginatedResponse<Notification>> {
    const params = new URLSearchParams()
    if (filters.search) params.append('search', filters.search)
    if (filters.type) params.append('type', filters.type)
    if (filters.member_id) params.append('member_id', filters.member_id.toString())
    if (filters.is_read !== undefined) params.append('is_read', filters.is_read ? '1' : '0')
    if (filters.page) params.append('page', filters.page.toString())
    if (filters.per_page) params.append('per_page', filters.per_page.toString())

    const response = await api.get<PaginatedResponse<Notification>>(`/notifications?${params.toString()}`)
    return response.data
  },

  /**
   * Get notification statistics
   * GET /api/notifications/stats
   */
  async getStats(): Promise<ApiResponse<NotificationStats>> {
    const response = await api.get<ApiResponse<NotificationStats>>('/notifications/stats')
    return response.data
  },

  /**
   * Send notification to a specific member
   * POST /api/notifications/send
   */
  async sendNotification(data: SendNotificationData): Promise<ApiResponse<Notification>> {
    const response = await api.post<ApiResponse<Notification>>('/notifications/send', data)
    return response.data
  },

  /**
   * Broadcast notification to all active members
   * POST /api/notifications/broadcast
   */
  async broadcastNotification(data: BroadcastNotificationData): Promise<ApiResponse<{ sent_count: number }>> {
    const response = await api.post<ApiResponse<{ sent_count: number }>>('/notifications/broadcast', data)
    return response.data
  },

  /**
   * Delete a notification
   * DELETE /api/notifications/{id}
   */
  async deleteNotification(id: number): Promise<ApiResponse<null>> {
    const response = await api.delete<ApiResponse<null>>(`/notifications/${id}`)
    return response.data
  },
}

export default notificationService
