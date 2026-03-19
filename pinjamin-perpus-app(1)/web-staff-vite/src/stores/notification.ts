import { defineStore } from 'pinia'
import { ref, computed } from 'vue'
import { notificationService } from '@/services'
import type { Notification, NotificationStats, SendNotificationData, BroadcastNotificationData } from '@/types'
import type { NotificationFilters } from '@/services/notificationService'
import type { PaginationInfo } from '@/services/api'

export const useNotificationStore = defineStore('notification', () => {
  // State
  const notifications = ref<Notification[]>([])
  const stats = ref<NotificationStats | null>(null)
  const pagination = ref<PaginationInfo | null>(null)
  const isLoading = ref(false)
  const isSending = ref(false)
  const error = ref<string | null>(null)
  const successMessage = ref<string | null>(null)

  // Filters
  const filters = ref<NotificationFilters>({
    page: 1,
    per_page: 20,
  })

  // Computed
  const totalNotifications = computed(() => stats.value?.total ?? 0)
  const unreadNotifications = computed(() => stats.value?.unread ?? 0)
  const todayNotifications = computed(() => stats.value?.today ?? 0)

  // Actions
  const fetchNotifications = async () => {
    isLoading.value = true
    error.value = null
    try {
      const response = await notificationService.getNotifications(filters.value)
      if (response.success) {
        notifications.value = response.data || []
        pagination.value = response.pagination || null
      }
    } catch (err: any) {
      error.value = err?.response?.data?.message || 'Gagal memuat notifikasi'
      console.error('Failed to fetch notifications:', err)
    } finally {
      isLoading.value = false
    }
  }

  const fetchStats = async () => {
    try {
      const response = await notificationService.getStats()
      if (response.success && response.data) {
        stats.value = response.data
      }
    } catch (err) {
      console.error('Failed to fetch notification stats:', err)
    }
  }

  const sendNotification = async (data: SendNotificationData) => {
    isSending.value = true
    error.value = null
    try {
      const response = await notificationService.sendNotification(data)
      if (response.success) {
        successMessage.value = response.message || 'Notifikasi berhasil dikirim'
        // Refresh data
        await Promise.all([fetchNotifications(), fetchStats()])
        return true
      }
      return false
    } catch (err: any) {
      error.value = err?.response?.data?.message || 'Gagal mengirim notifikasi'
      return false
    } finally {
      isSending.value = false
    }
  }

  const broadcastNotification = async (data: BroadcastNotificationData) => {
    isSending.value = true
    error.value = null
    try {
      const response = await notificationService.broadcastNotification(data)
      if (response.success) {
        const count = response.data?.sent_count ?? 0
        successMessage.value = response.message || `Broadcast berhasil dikirim ke ${count} anggota`
        // Refresh data
        await Promise.all([fetchNotifications(), fetchStats()])
        return true
      }
      return false
    } catch (err: any) {
      error.value = err?.response?.data?.message || 'Gagal mengirim broadcast'
      return false
    } finally {
      isSending.value = false
    }
  }

  const deleteNotification = async (id: number) => {
    try {
      const response = await notificationService.deleteNotification(id)
      if (response.success) {
        notifications.value = notifications.value.filter(n => n.id !== id)
        successMessage.value = 'Notifikasi berhasil dihapus'
        await fetchStats()
        return true
      }
      return false
    } catch (err: any) {
      error.value = err?.response?.data?.message || 'Gagal menghapus notifikasi'
      return false
    }
  }

  const setFilters = (newFilters: Partial<NotificationFilters>) => {
    filters.value = { ...filters.value, ...newFilters, page: newFilters.page ?? 1 }
    fetchNotifications()
  }

  const setPage = (page: number) => {
    filters.value.page = page
    fetchNotifications()
  }

  const clearMessages = () => {
    error.value = null
    successMessage.value = null
  }

  // Polling
  let pollInterval: ReturnType<typeof setInterval> | null = null

  const startPolling = (intervalMs = 30000) => {
    stopPolling()
    fetchStats()
    pollInterval = setInterval(fetchStats, intervalMs)
  }

  const stopPolling = () => {
    if (pollInterval) {
      clearInterval(pollInterval)
      pollInterval = null
    }
  }

  return {
    // State
    notifications,
    stats,
    pagination,
    isLoading,
    isSending,
    error,
    successMessage,
    filters,
    // Computed
    totalNotifications,
    unreadNotifications,
    todayNotifications,
    // Actions
    fetchNotifications,
    fetchStats,
    sendNotification,
    broadcastNotification,
    deleteNotification,
    setFilters,
    setPage,
    clearMessages,
    startPolling,
    stopPolling,
  }
})
