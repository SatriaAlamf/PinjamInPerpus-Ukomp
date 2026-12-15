import { defineStore } from 'pinia'
import { ref } from 'vue'
import { confirmationService } from '@/services'

export const useBadgeStore = defineStore('badge', () => {
  const confirmationCount = ref(0)
  const isLoading = ref(false)

  let pollInterval: ReturnType<typeof setInterval> | null = null

  const fetchConfirmationCount = async () => {
    try {
      const response = await confirmationService.getCounts()
      if (response.success && response.data) {
        confirmationCount.value = response.data.total || 0
      }
    } catch (err) {
      console.error('Failed to fetch confirmation counts:', err)
    }
  }

  const fetchAll = async () => {
    isLoading.value = true
    await Promise.all([fetchConfirmationCount()])
    isLoading.value = false
  }

  const startPolling = (intervalMs = 30000) => {
    stopPolling()
    fetchAll()
    pollInterval = setInterval(fetchAll, intervalMs)
  }

  const stopPolling = () => {
    if (pollInterval) {
      clearInterval(pollInterval)
      pollInterval = null
    }
  }

  return {
    confirmationCount,
    isLoading,
    fetchConfirmationCount,
    fetchAll,
    startPolling,
    stopPolling
  }
})
