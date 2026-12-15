<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted, watch } from 'vue'
import { useNotificationStore } from '@/stores/notification'
import { memberService } from '@/services'
import {
  Bell,
  Send,
  Megaphone,
  Trash2,
  Search,
  Filter,
  RefreshCw,
  Clock,
  CheckCircle,
  AlertTriangle,
  Info,
  BookOpen,
  DollarSign,
  UserCheck,
  UserX,
  Calendar,
  CalendarX,
  Sparkles,
  Tag,
  X,
  ChevronLeft,
  ChevronRight,
  Users,
  Mail,
  BarChart3,
  BookCheck,
  ArrowLeftRight,
  ShieldAlert,
  Banknote,
} from 'lucide-vue-next'
import type { Notification, NotificationType, Member } from '@/types'
import { useAuthStore } from '@/stores/auth'

const notificationStore = useNotificationStore()
const authStore = useAuthStore()

// ==================== TAB STATE ====================
const activeTab = ref<'list' | 'send' | 'broadcast'>('list')

// ==================== LIST STATE ====================
const searchQuery = ref('')
const filterType = ref<string>('')
const isDeleteDialogOpen = ref(false)
const selectedNotification = ref<Notification | null>(null)

// ==================== SEND STATE ====================
const sendForm = ref({
  member_id: 0,
  title: '',
  message: '',
  type: 'general' as string,
})
const memberSearchQuery = ref('')
const memberSearchResults = ref<Member[]>([])
const isSearchingMembers = ref(false)
const selectedMember = ref<Member | null>(null)

// ==================== BROADCAST STATE ====================
const broadcastForm = ref({
  title: '',
  message: '',
  type: 'announcement' as string,
})
const showBroadcastConfirm = ref(false)

// ==================== NOTIFICATION TYPES ====================
const notificationTypes: { value: string; label: string; icon: any; color: string }[] = [
  { value: 'general', label: 'Umum', icon: Bell, color: 'blue' },
  { value: 'announcement', label: 'Pengumuman', icon: Megaphone, color: 'purple' },
  { value: 'system', label: 'Sistem', icon: Info, color: 'gray' },
  { value: 'loan', label: 'Peminjaman', icon: BookOpen, color: 'indigo' },
  { value: 'due_reminder', label: 'Pengingat', icon: Clock, color: 'yellow' },
  { value: 'borrow_success', label: 'Berhasil Pinjam', icon: CheckCircle, color: 'green' },
  { value: 'return_success', label: 'Pengembalian', icon: CheckCircle, color: 'teal' },
  { value: 'fine', label: 'Denda', icon: DollarSign, color: 'red' },
  { value: 'warning', label: 'Peringatan', icon: AlertTriangle, color: 'orange' },
]

const getTypeConfig = (type: string) => {
  return notificationTypes.find(t => t.value === type) || notificationTypes[0]
}

const getTypeColor = (type: string): string => {
  const colors: Record<string, string> = {
    general: 'bg-blue-100 text-blue-700',
    announcement: 'bg-purple-100 text-purple-700',
    system: 'bg-gray-100 text-gray-700',
    loan: 'bg-indigo-100 text-indigo-700',
    due_reminder: 'bg-yellow-100 text-yellow-700',
    borrow_success: 'bg-green-100 text-green-700',
    return_success: 'bg-teal-100 text-teal-700',
    fine: 'bg-red-100 text-red-700',
    warning: 'bg-orange-100 text-orange-700',
    extension_approved: 'bg-emerald-100 text-emerald-700',
    extension_rejected: 'bg-rose-100 text-rose-700',
    registration_approved: 'bg-green-100 text-green-700',
    registration_rejected: 'bg-red-100 text-red-700',
    new_book: 'bg-cyan-100 text-cyan-700',
    promo: 'bg-pink-100 text-pink-700',
  }
  return colors[type] || 'bg-gray-100 text-gray-700'
}

const getTypeLabel = (type: string): string => {
  const labels: Record<string, string> = {
    general: 'Umum',
    announcement: 'Pengumuman',
    system: 'Sistem',
    loan: 'Peminjaman',
    due_reminder: 'Pengingat',
    borrow_success: 'Berhasil Pinjam',
    return_success: 'Pengembalian',
    fine: 'Denda',
    warning: 'Peringatan',
    extension_approved: 'Perpanjangan OK',
    extension_rejected: 'Perpanjangan Ditolak',
    registration_approved: 'Registrasi OK',
    registration_rejected: 'Registrasi Ditolak',
    new_book: 'Buku Baru',
    promo: 'Promo',
  }
  return labels[type] || type
}

// ==================== COMPUTED ====================
const filteredNotifications = computed(() => {
  let result = notificationStore.notifications
  if (searchQuery.value) {
    const q = searchQuery.value.toLowerCase()
    result = result.filter(
      n =>
        n.title.toLowerCase().includes(q) ||
        n.message.toLowerCase().includes(q) ||
        n.member?.name?.toLowerCase().includes(q) ||
        n.member?.email?.toLowerCase().includes(q)
    )
  }
  return result
})

// ==================== LIFECYCLE ====================
onMounted(() => {
  notificationStore.fetchNotifications()
  notificationStore.fetchStats()
  notificationStore.startPolling(30000)
})

onUnmounted(() => {
  notificationStore.stopPolling()
})

// ==================== WATCHERS ====================
let searchTimeout: ReturnType<typeof setTimeout> | null = null
watch(searchQuery, (val) => {
  if (searchTimeout) clearTimeout(searchTimeout)
  searchTimeout = setTimeout(() => {
    notificationStore.setFilters({ search: val || undefined })
  }, 400)
})

watch(filterType, (val) => {
  notificationStore.setFilters({ type: val || undefined })
})

// ==================== ACTIONS ====================
const handleRefresh = () => {
  notificationStore.fetchNotifications()
  notificationStore.fetchStats()
}

const openDeleteDialog = (notification: Notification) => {
  selectedNotification.value = notification
  isDeleteDialogOpen.value = true
}

const confirmDelete = async () => {
  if (!selectedNotification.value) return
  await notificationStore.deleteNotification(selectedNotification.value.id)
  isDeleteDialogOpen.value = false
  selectedNotification.value = null
}

// Member search for send form
let memberSearchTimeout: ReturnType<typeof setTimeout> | null = null
watch(memberSearchQuery, (val) => {
  if (memberSearchTimeout) clearTimeout(memberSearchTimeout)
  if (!val || val.length < 2) {
    memberSearchResults.value = []
    return
  }
  memberSearchTimeout = setTimeout(async () => {
    isSearchingMembers.value = true
    try {
      const response = await memberService.getMembers({ search: val, per_page: 10 })
      if (response.success && response.data) {
        memberSearchResults.value = response.data
      }
    } catch (err) {
      console.error('Error searching members:', err)
    } finally {
      isSearchingMembers.value = false
    }
  }, 300)
})

const selectMember = (member: Member) => {
  selectedMember.value = member
  sendForm.value.member_id = member.id
  memberSearchQuery.value = ''
  memberSearchResults.value = []
}

const clearSelectedMember = () => {
  selectedMember.value = null
  sendForm.value.member_id = 0
}

const handleSendNotification = async () => {
  if (!sendForm.value.member_id || !sendForm.value.title || !sendForm.value.message) return
  const success = await notificationStore.sendNotification({
    member_id: sendForm.value.member_id,
    title: sendForm.value.title,
    message: sendForm.value.message,
    type: sendForm.value.type,
  })
  if (success) {
    sendForm.value = { member_id: 0, title: '', message: '', type: 'general' }
    selectedMember.value = null
  }
}

const handleBroadcast = async () => {
  if (!broadcastForm.value.title || !broadcastForm.value.message) return
  const success = await notificationStore.broadcastNotification({
    title: broadcastForm.value.title,
    message: broadcastForm.value.message,
    type: broadcastForm.value.type,
  })
  if (success) {
    broadcastForm.value = { title: '', message: '', type: 'announcement' }
    showBroadcastConfirm.value = false
  }
}

const formatDate = (dateStr?: string) => {
  if (!dateStr) return '-'
  try {
    const date = new Date(dateStr)
    return new Intl.DateTimeFormat('id-ID', {
      day: '2-digit',
      month: 'short',
      year: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    }).format(date)
  } catch {
    return dateStr
  }
}

const formatTimeAgo = (dateStr?: string) => {
  if (!dateStr) return ''
  const diff = Date.now() - new Date(dateStr).getTime()
  const mins = Math.floor(diff / 60000)
  if (mins < 1) return 'Baru saja'
  if (mins < 60) return `${mins} menit lalu`
  const hours = Math.floor(mins / 60)
  if (hours < 24) return `${hours} jam lalu`
  const days = Math.floor(hours / 24)
  if (days < 7) return `${days} hari lalu`
  return formatDate(dateStr)
}

const getTypeIcon = (type: string) => {
  const icons: Record<string, any> = {
    general: Bell,
    announcement: Megaphone,
    system: Info,
    loan: BookOpen,
    due_reminder: Clock,
    borrow_success: CheckCircle,
    return_success: BookCheck,
    fine: Banknote,
    warning: AlertTriangle,
    extension_approved: Calendar,
    extension_rejected: CalendarX,
    registration_approved: UserCheck,
    registration_rejected: UserX,
    new_book: Sparkles,
    promo: Tag,
  }
  return icons[type] || Bell
}

const getDotColorClass = (type: string): string => {
  const colors: Record<string, string> = {
    general: 'bg-blue-500',
    announcement: 'bg-purple-500',
    system: 'bg-gray-400',
    loan: 'bg-indigo-500',
    due_reminder: 'bg-yellow-500',
    borrow_success: 'bg-green-500',
    return_success: 'bg-teal-500',
    fine: 'bg-red-500',
    warning: 'bg-orange-500',
    extension_approved: 'bg-emerald-500',
    extension_rejected: 'bg-rose-500',
    registration_approved: 'bg-green-500',
    registration_rejected: 'bg-red-500',
    new_book: 'bg-cyan-500',
    promo: 'bg-pink-500',
  }
  return colors[type] || 'bg-gray-400'
}

interface DateGroup {
  label: string
  notifications: Notification[]
}

const groupedNotifications = computed<DateGroup[]>(() => {
  const notifs = filteredNotifications.value
  if (!notifs.length) return []

  const today = new Date()
  const yesterday = new Date(today)
  yesterday.setDate(yesterday.getDate() - 1)

  const groups: Record<string, Notification[]> = {}
  const order: string[] = []

  for (const n of notifs) {
    const d = n.created_at ? new Date(n.created_at) : null
    let label = 'Lainnya'
    if (d) {
      if (d.toDateString() === today.toDateString()) label = 'Hari Ini'
      else if (d.toDateString() === yesterday.toDateString()) label = 'Kemarin'
      else label = new Intl.DateTimeFormat('id-ID', { day: 'numeric', month: 'long', year: 'numeric' }).format(d)
    }
    if (!groups[label]) {
      groups[label] = []
      order.push(label)
    }
    groups[label].push(n)
  }

  return order.map(label => ({ label, notifications: groups[label] }))
})

const handlePageChange = (page: number) => {
  notificationStore.setPage(page)
}
</script>

<template>
  <div class="space-y-6">
    <!-- Page Header -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 px-4 sm:px-6 pt-4">
      <div>
        <h1 class="text-xl sm:text-2xl font-bold text-gray-900 tracking-tight">Manajemen Notifikasi</h1>
        <p class="text-sm text-gray-500 mt-1">Kirim dan kelola notifikasi untuk anggota perpustakaan</p>
      </div>
      <button
        @click="handleRefresh"
        class="flex items-center gap-2 px-3 py-2 text-sm bg-white border border-gray-200 rounded-lg hover:bg-gray-50 transition-colors"
      >
        <RefreshCw class="w-4 h-4" />
        Refresh
      </button>
    </div>

    <!-- Stats Cards -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 px-4 sm:px-6" v-if="notificationStore.stats">
      <div class="bg-white rounded-xl border border-gray-200 p-3">
        <div class="flex items-center gap-2">
          <div class="p-2 bg-blue-100 rounded-lg">
            <Bell class="w-5 h-5 text-blue-600" />
          </div>
          <div>
            <p class="text-xl font-bold text-gray-900">{{ notificationStore.stats.total }}</p>
            <p class="text-xs text-gray-500">Total</p>
          </div>
        </div>
      </div>
      <div class="bg-white rounded-xl border border-gray-200 p-3">
        <div class="flex items-center gap-2">
          <div class="p-2 bg-yellow-100 rounded-lg">
            <Mail class="w-5 h-5 text-yellow-600" />
          </div>
          <div>
            <p class="text-xl font-bold text-gray-900">{{ notificationStore.stats.unread }}</p>
            <p class="text-xs text-gray-500">Belum Dibaca</p>
          </div>
        </div>
      </div>
      <div class="bg-white rounded-xl border border-gray-200 p-3">
        <div class="flex items-center gap-2">
          <div class="p-2 bg-green-100 rounded-lg">
            <Clock class="w-5 h-5 text-green-600" />
          </div>
          <div>
            <p class="text-xl font-bold text-gray-900">{{ notificationStore.stats.today }}</p>
            <p class="text-xs text-gray-500">Hari Ini</p>
          </div>
        </div>
      </div>
      <div class="bg-white rounded-xl border border-gray-200 p-3">
        <div class="flex items-center gap-2">
          <div class="p-2 bg-purple-100 rounded-lg">
            <BarChart3 class="w-5 h-5 text-purple-600" />
          </div>
          <div>
            <p class="text-xl font-bold text-gray-900">{{ notificationStore.stats.this_week }}</p>
            <p class="text-xs text-gray-500">Minggu Ini</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Tabs -->
    <div class="bg-white rounded-xl border border-gray-200 overflow-hidden px-4 sm:px-6">
      <div class="border-b border-gray-200">
        <nav class="flex -mb-px sm:-mb-px -mb-[-1px]">
          <button
            @click="activeTab = 'list'"
            :class="[
              'flex items-center gap-2 px-4 sm:px-6 py-3 sm:py-4 text-sm sm:text-base font-medium border-b-2 transition-colors',
              activeTab === 'list'
                ? 'border-primary-500 text-primary-600'
                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300',
            ]"
          >
            <Bell class="w-4 h-4 sm:w-5 sm:h-5" />
            Riwayat
          </button>
          <button
            v-if="authStore.hasPermission('notifications.send')"
            @click="activeTab = 'send'"
            :class="[
              'flex items-center gap-2 px-4 sm:px-6 py-3 sm:py-4 text-sm sm:text-base font-medium border-b-2 transition-colors',
              activeTab === 'send'
                ? 'border-primary-500 text-primary-600'
                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300',
            ]"
          >
            <Send class="w-4 h-4 sm:w-5 sm:h-5" />
            Kirim
          </button>
          <button
            v-if="authStore.hasPermission('notifications.send')"
            @click="activeTab = 'broadcast'"
            :class="[
              'flex items-center gap-2 px-4 sm:px-6 py-3 sm:py-4 text-sm sm:text-base font-medium border-b-2 transition-colors',
              activeTab === 'broadcast'
                ? 'border-primary-500 text-primary-600'
                : 'border-transparent text-gray-500 hover:text-gray-700 hover:border-gray-300',
            ]"
          >
            <Megaphone class="w-4 h-4 sm:w-5 sm:h-5" />
            Broadcast
          </button>
        </nav>
      </div>

      <!-- Success/Error Messages -->
      <Transition
        enter-active-class="transition duration-300 ease-out"
        enter-from-class="opacity-0 -translate-y-2"
        enter-to-class="opacity-100 translate-y-0"
        leave-active-class="transition duration-200 ease-in"
        leave-from-class="opacity-100 translate-y-0"
        leave-to-class="opacity-0 -translate-y-2"
      >
        <div v-if="notificationStore.successMessage" class="mx-4 sm:mx-6 mt-4 p-3 bg-green-50 border border-green-200 rounded-lg flex items-center justify-between">
          <div class="flex items-center gap-2">
            <CheckCircle class="w-4 h-4 text-green-600" />
            <span class="text-sm text-green-700">{{ notificationStore.successMessage }}</span>
          </div>
          <button @click="notificationStore.clearMessages()" class="text-green-500 hover:text-green-700">
            <X class="w-4 h-4" />
          </button>
        </div>
      </Transition>
      <Transition
        enter-active-class="transition duration-300 ease-out"
        enter-from-class="opacity-0 -translate-y-2"
        enter-to-class="opacity-100 translate-y-0"
        leave-active-class="transition duration-200 ease-in"
        leave-from-class="opacity-100 translate-y-0"
        leave-to-class="opacity-0 -translate-y-2"
      >
        <div v-if="notificationStore.error" class="mx-4 sm:mx-6 mt-4 p-3 bg-red-50 border border-red-200 rounded-lg flex items-center justify-between">
          <div class="flex items-center gap-2">
            <AlertTriangle class="w-4 h-4 text-red-600" />
            <span class="text-sm text-red-700">{{ notificationStore.error }}</span>
          </div>
          <button @click="notificationStore.clearMessages()" class="text-red-500 hover:text-red-700">
            <X class="w-4 h-4" />
          </button>
        </div>
      </Transition>

      <!-- ==================== TAB: NOTIFICATION LIST ==================== -->
      <div v-if="activeTab === 'list'" class="p-4 sm:p-6">
        <!-- Filters -->
        <div class="flex flex-col sm:flex-row gap-3 mb-5">
          <div class="relative flex-1">
            <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
            <input
              v-model="searchQuery"
              type="text"
              placeholder="Cari notifikasi..."
              class="w-full pl-10 pr-4 py-2.5 rounded-lg border border-gray-200 bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-sm"
            />
          </div>
          <select
            v-model="filterType"
            class="px-3 py-2.5 rounded-lg border border-gray-200 bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 text-sm"
          >
            <option value="">Semua Tipe</option>
            <option v-for="t in notificationTypes" :key="t.value" :value="t.value">{{ t.label }}</option>
          </select>
        </div>

        <!-- Loading -->
        <div v-if="notificationStore.isLoading" class="flex justify-center py-12">
          <div class="flex items-center gap-3">
            <div class="w-5 h-5 border-2 border-primary-500 border-t-transparent rounded-full animate-spin"></div>
            <span class="text-gray-500 text-sm">Memuat notifikasi...</span>
          </div>
        </div>

        <!-- Empty State -->
        <div v-else-if="filteredNotifications.length === 0" class="flex flex-col items-center justify-center py-16 text-center">
          <div class="w-24 h-24 rounded-full bg-primary-50 flex items-center justify-center mb-4">
            <Bell class="w-10 h-10 text-primary-300" />
          </div>
          <p class="text-gray-600 font-semibold text-sm sm:text-base">Belum Ada Notifikasi</p>
          <p class="text-gray-400 text-sm mt-1 max-w-xs mx-auto">Notifikasi yang dikirim akan muncul di sini</p>
        </div>

        <!-- Notification List (Card-based, mobile-first) -->
        <div v-else class="space-y-4">
          <div v-for="(group, gIdx) in groupedNotifications" :key="group.label">
            <!-- Date Section Header -->
            <div class="flex items-center gap-3 mb-3" :class="gIdx > 0 ? 'mt-8' : ''">
              <div class="h-px flex-1 bg-gray-200"></div>
              <span class="px-3 py-1 text-[10px] font-semibold text-primary-600 bg-primary-50 rounded-full whitespace-nowrap uppercase tracking-tight">
                {{ group.label }}
              </span>
              <div class="h-px flex-1 bg-gray-200"></div>
            </div>

            <!-- Notification Items -->
            <div class="space-y-3">
              <div
                v-for="(notification, nIdx) in group.notifications"
                :key="notification.id"
              >
                <!-- Notification Card -->
                <div
                  :class="[
                    'rounded-xl border p-4 sm:p-5 transition-all duration-200 min-w-0',
                    !notification.is_read
                      ? 'bg-white border-gray-200 shadow-sm hover:shadow-md hover:bg-gray-50/50'
                      : 'bg-gray-50 border-gray-100 hover:bg-gray-100',
                  ]"
                  class="flex items-start gap-3 sm:gap-4"
                >
                  <!-- Type Icon -->
                  <div :class="['p-2 sm:p-2.5 rounded-lg flex-shrink-0', getTypeColor(notification.type)]">
                    <component :is="getTypeIcon(notification.type)" class="w-5 h-5 sm:w-6 sm:h-6" />
                  </div>

                  <!-- Content -->
                  <div class="flex-1 min-w-0">
                    <div class="flex items-start justify-between gap-2 mb-1">
                      <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-2">
                          <h4 :class="['text-sm sm:text-base truncate font-semibold', !notification.is_read ? 'text-gray-900' : 'text-gray-500']">
                            {{ notification.title }}
                          </h4>
                          <span
                            v-if="!notification.is_read"
                            class="flex-shrink-0 w-2.5 h-2.5 rounded-full bg-primary-500"
                          ></span>
                        </div>
                        <p class="text-gray-600 text-sm sm:text-base mt-1.5 sm:mt-2 line-clamp-2 leading-relaxed">{{ notification.message }}</p>
                      </div>
                      <button
                        v-if="authStore.hasPermission('notifications.send')"
                        @click="openDeleteDialog(notification)"
                        class="p-2 sm:p-2.5 rounded-lg hover:bg-red-50 text-gray-400 hover:text-red-600 transition-colors flex-shrink-0"
                        title="Hapus notifikasi"
                      >
                        <Trash2 class="w-4 h-4 sm:w-5 sm:h-5" />
                      </button>
                    </div>

                    <!-- Meta row -->
                    <div class="flex items-center flex-wrap gap-2 sm:gap-3 pt-2 sm:pt-2.5">
                      <span :class="['px-2 py-0.5 sm:px-2.5 sm:py-1 text-[10px] sm:text-xs font-medium rounded-full', getTypeColor(notification.type)]">
                        {{ getTypeLabel(notification.type) }}
                      </span>
                      <span v-if="notification.member" class="text-[10px] sm:text-xs text-gray-500 flex items-center gap-1">
                        <Users class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
                        {{ notification.member.name }}
                      </span>
                      <span class="text-[10px] sm:text-xs text-gray-400 flex items-center gap-1">
                        <Clock class="w-3 h-3 sm:w-3.5 sm:h-3.5" />
                        {{ formatTimeAgo(notification.created_at) }}
                      </span>
                      <span
                        :class="[
                          'px-2 py-0.5 sm:px-2.5 sm:py-1 text-[10px] sm:text-xs font-medium rounded-full',
                          notification.is_read ? 'bg-gray-100 text-gray-500' : 'bg-blue-50 text-blue-600 border border-blue-100',
                        ]"
                      >
                        {{ notification.is_read ? 'Dibaca' : 'Belum dibaca' }}
                      </span>
                    </div>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </div>

        <!-- Pagination -->
        <div v-if="notificationStore.pagination && notificationStore.pagination.last_page > 1" class="flex items-center justify-between mt-6 pt-4 border-t border-gray-200">
          <p class="text-sm text-gray-500">
            Menampilkan {{ notificationStore.pagination.from ?? 0 }}-{{ notificationStore.pagination.to ?? 0 }}
            dari {{ notificationStore.pagination.total }} notifikasi
          </p>
          <div class="flex items-center gap-1">
            <button
              :disabled="notificationStore.pagination.current_page <= 1"
              @click="handlePageChange(notificationStore.pagination.current_page - 1)"
              class="p-2.5 rounded-lg border border-gray-200 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
            >
              <ChevronLeft class="w-4 h-4" />
            </button>
            <template v-for="page in notificationStore.pagination.last_page" :key="page">
              <button
                v-if="page === 1 || page === notificationStore.pagination.last_page || Math.abs(page - notificationStore.pagination.current_page) <= 1"
                @click="handlePageChange(page)"
                :class="[
                  'w-8 h-8 sm:w-10 sm:h-10 rounded-lg text-sm font-medium transition-colors',
                  page === notificationStore.pagination.current_page
                    ? 'bg-primary-500 text-white'
                    : 'border border-gray-200 hover:bg-gray-50 text-gray-700',
                ]"
              >
                {{ page }}
              </button>
              <span
                v-else-if="page === 2 || page === notificationStore.pagination.last_page - 1"
                class="px-1 sm:px-1.5 text-gray-400"
              >...</span>
            </template>
            <button
              :disabled="notificationStore.pagination.current_page >= notificationStore.pagination.last_page"
              @click="handlePageChange(notificationStore.pagination.current_page + 1)"
              class="p-2.5 rounded-lg border border-gray-200 hover:bg-gray-50 disabled:opacity-50 disabled:cursor-not-allowed"
            >
              <ChevronRight class="w-4 h-4" />
            </button>
          </div>
        </div>
      </div>

      <!-- ==================== TAB: SEND TO MEMBER ==================== -->
      <div v-if="activeTab === 'send'" class="p-4 sm:p-6">
        <div class="max-w-md mx-auto space-y-6">
          <div class="flex items-center gap-3 mb-2">
            <div class="p-2 sm:p-2.5 bg-blue-100 rounded-lg">
              <Send class="w-5 h-5 sm:w-6 sm:h-6 text-blue-600" />
            </div>
            <div>
              <h3 class="font-semibold text-gray-900 text-sm sm:text-base">Kirim Notifikasi ke Anggota</h3>
              <p class="text-xs sm:text-sm text-gray-500">Kirim notifikasi langsung ke anggota perpustakaan tertentu</p>
            </div>
          </div>

          <!-- Member Search -->
          <div class="space-y-2">
            <label class="block text-sm font-medium text-gray-700">Pilih Anggota <span class="text-red-500">*</span></label>
            <div v-if="selectedMember" class="flex items-center justify-between p-3 sm:p-4 bg-primary-50 border border-primary-200 rounded-lg">
              <div class="flex items-center gap-3 sm:gap-4">
                <div class="w-8 h-8 sm:w-10 sm:h-10 bg-primary-200 rounded-full flex items-center justify-center text-primary-700 font-medium text-sm sm:text-base">
                  {{ selectedMember.name.charAt(0) }}
                </div>
                <div>
                  <p class="font-medium text-gray-900 text-sm sm:text-base">{{ selectedMember.name }}</p>
                  <p class="text-xs sm:text-sm text-gray-500">{{ selectedMember.email }} · {{ selectedMember.member_id || selectedMember.memberID }}</p>
                </div>
              </div>
              <button @click="clearSelectedMember" class="p-2 sm:p-2.5 hover:bg-primary-100 rounded-lg">
                <X class="w-4 h-4 sm:w-5 sm:h-5 text-gray-500" />
              </button>
            </div>
            <div v-else class="relative">
              <Search class="absolute left-3 sm:left-4 top-1/2 -translate-y-1/2 w-4 h-4 sm:w-5 sm:h-5 text-gray-400" />
              <input
                v-model="memberSearchQuery"
                type="text"
                placeholder="Cari nama atau email anggota..."
                class="w-full pl-10 sm:pl-12 pr-4 py-2.5 sm:py-3 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-primary-500 text-sm sm:text-base"
              />
              <!-- Search results dropdown -->
              <div
                v-if="memberSearchResults.length > 0"
                class="absolute left-0 right-0 top-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg z-10 max-h-48 overflow-y-auto"
              >
                <button
                  v-for="member in memberSearchResults"
                  :key="member.id"
                  @click="selectMember(member)"
                  class="flex items-center gap-3 sm:gap-4 w-full px-4 sm:px-5 py-2.5 sm:py-3 hover:bg-gray-50 text-left"
                >
                  <div class="w-7 h-7 sm:w-8 sm:h-8 bg-gray-200 rounded-full flex items-center justify-center text-gray-600 font-medium text-xs sm:text-sm">
                    {{ member.name.charAt(0) }}
                  </div>
                  <div>
                    <p class="text-sm font-medium text-gray-900">{{ member.name }}</p>
                    <p class="text-xs sm:text-sm text-gray-500">{{ member.email }}</p>
                  </div>
                </button>
              </div>
              <div v-if="isSearchingMembers" class="absolute left-0 right-0 top-full mt-1 bg-white border border-gray-200 rounded-lg shadow-lg z-10 p-4 sm:p-6 text-center">
                <div class="w-4 h-4 sm:w-5 sm:h-5 border-2 border-primary-500 border-t-transparent rounded-full animate-spin mx-auto"></div>
              </div>
            </div>
          </div>

          <!-- Notification Type -->
          <div class="space-y-2">
            <label class="block text-sm font-medium text-gray-700">Tipe Notifikasi</label>
            <div class="grid grid-cols-3 gap-2 sm:gap-3">
              <button
                v-for="t in notificationTypes"
                :key="t.value"
                @click="sendForm.type = t.value"
                :class="[
                  'flex flex-col items-center gap-1.5 px-3 sm:px-4 py-2.5 sm:py-3 rounded-lg border text-sm sm:text-base transition-all',
                  sendForm.type === t.value
                    ? 'border-primary-500 bg-primary-50 text-primary-700 ring-1 ring-primary-500'
                    : 'border-gray-200 hover:bg-gray-50 text-gray-700',
                ]"
              >
                <component :is="t.icon" class="w-5 h-5 sm:w-6 sm:h-6" />
                {{ t.label }}
              </button>
            </div>
          </div>

          <!-- Title -->
          <div class="space-y-2">
            <label class="block text-sm font-medium text-gray-700">Judul <span class="text-red-500">*</span></label>
            <input
              v-model="sendForm.title"
              type="text"
              placeholder="Masukkan judul notifikasi..."
              class="w-full px-4 sm:px-5 py-2.5 sm:py-3 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-primary-500 text-sm sm:text-base"
              maxlength="255"
            />
          </div>

          <!-- Message -->
          <div class="space-y-2">
            <label class="block text-sm font-medium text-gray-700">Pesan <span class="text-red-500">*</span></label>
            <textarea
              v-model="sendForm.message"
              placeholder="Tulis pesan notifikasi..."
              rows="4"
              class="w-full px-4 sm:px-5 py-2.5 sm:py-3 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-primary-500 text-sm sm:text-base resize-none"
            ></textarea>
          </div>

          <!-- Send Button -->
          <button
            @click="handleSendNotification"
            :disabled="!sendForm.member_id || !sendForm.title || !sendForm.message || notificationStore.isSending"
            class="flex items-center justify-center gap-2 w-full py-3 sm:py-4 bg-primary-600 text-white rounded-lg hover:bg-primary-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors font-medium text-sm sm:text-base"
          >
            <div v-if="notificationStore.isSending" class="w-4 h-4 sm:w-5 sm:h-5 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
            <Send v-else class="w-4 h-4 sm:w-5 sm:h-5" />
            {{ notificationStore.isSending ? 'Mengirim...' : 'Kirim Notifikasi' }}
          </button>
        </div>
      </div>

      <!-- ==================== TAB: BROADCAST ==================== -->
      <div v-if="activeTab === 'broadcast'" class="p-4 sm:p-6">
        <div class="max-w-md mx-auto space-y-6">
          <div class="flex items-center gap-3 mb-2">
            <div class="p-2 sm:p-2.5 bg-purple-100 rounded-lg">
              <Megaphone class="w-5 h-5 sm:w-6 sm:h-6 text-purple-600" />
            </div>
            <div>
              <h3 class="font-semibold text-gray-900 text-sm sm:text-base">Broadcast Notifikasi</h3>
              <p class="text-xs sm:text-sm text-gray-500">Kirim notifikasi ke seluruh anggota aktif perpustakaan</p>
            </div>
          </div>

          <!-- Warning -->
          <div class="p-3 sm:p-4 bg-amber-50 border border-amber-200 rounded-lg flex items-start gap-3 sm:gap-4">
            <AlertTriangle class="w-5 h-5 sm:w-6 sm:h-6 text-amber-600 flex-shrink-0 mt-0.5" />
            <div>
              <p class="text-sm font-medium text-amber-800">Perhatian</p>
              <p class="text-xs sm:text-sm text-amber-700 mt-0.5">
                Broadcast akan dikirim ke <strong>semua anggota aktif</strong>. Pastikan isi notifikasi sudah benar sebelum mengirim.
              </p>
            </div>
          </div>

          <!-- Notification Type -->
          <div class="space-y-2">
            <label class="block text-sm font-medium text-gray-700">Tipe Notifikasi</label>
            <div class="grid grid-cols-3 gap-2 sm:gap-3">
              <button
                v-for="t in notificationTypes.filter(nt => ['general', 'announcement', 'system', 'warning'].includes(nt.value))"
                :key="t.value"
                @click="broadcastForm.type = t.value"
                :class="[
                  'flex flex-col items-center gap-1.5 px-3 sm:px-4 py-2.5 sm:py-3 rounded-lg border text-sm sm:text-base transition-all',
                  broadcastForm.type === t.value
                    ? 'border-primary-500 bg-primary-50 text-primary-700 ring-1 ring-primary-500'
                    : 'border-gray-200 hover:bg-gray-50 text-gray-700',
                ]"
              >
                <component :is="t.icon" class="w-5 h-5 sm:w-6 sm:h-6" />
                {{ t.label }}
              </button>
            </div>
          </div>

          <!-- Title -->
          <div class="space-y-2">
            <label class="block text-sm font-medium text-gray-700">Judul <span class="text-red-500">*</span></label>
            <input
              v-model="broadcastForm.title"
              type="text"
              placeholder="Masukkan judul broadcast..."
              class="w-full px-4 sm:px-5 py-2.5 sm:py-3 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-primary-500 text-sm sm:text-base"
              maxlength="255"
            />
          </div>

          <!-- Message -->
          <div class="space-y-2">
            <label class="block text-sm font-medium text-gray-700">Pesan <span class="text-red-500">*</span></label>
            <textarea
              v-model="broadcastForm.message"
              placeholder="Tulis pesan broadcast..."
              rows="4"
              class="w-full px-4 sm:px-5 py-2.5 sm:py-3 rounded-lg border border-gray-200 focus:outline-none focus:ring-2 focus:ring-primary-500 text-sm sm:text-base resize-none"
            ></textarea>
          </div>

          <!-- Broadcast Button -->
          <button
            @click="showBroadcastConfirm = true"
            :disabled="!broadcastForm.title || !broadcastForm.message || notificationStore.isSending"
            class="flex items-center justify-center gap-2 w-full py-3 sm:py-4 bg-purple-600 text-white rounded-lg hover:bg-purple-700 disabled:opacity-50 disabled:cursor-not-allowed transition-colors font-medium text-sm sm:text-base"
          >
            <Megaphone class="w-4 h-4 sm:w-5 sm:h-5" />
            Kirim Broadcast
          </button>
        </div>
      </div>
    </div>

    <!-- Delete Confirmation Dialog -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div v-if="isDeleteDialogOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6">
          <div class="fixed inset-0 bg-black/50" @click="isDeleteDialogOpen = false"></div>
          <div class="relative bg-white rounded-xl shadow-2xl max-w-sm w-full p-5 sm:p-6 z-10">
            <div class="flex items-center gap-3 sm:gap-4 mb-4">
              <div class="p-2 sm:p-2.5 bg-red-100 rounded-lg">
                <Trash2 class="w-5 h-5 sm:w-6 sm:h-6 text-red-600" />
              </div>
              <h3 class="font-semibold text-gray-900 text-sm sm:text-base">Hapus Notifikasi</h3>
            </div>
            <p class="text-sm text-gray-600 mb-6">
              Apakah Anda yakin ingin menghapus notifikasi "<strong>{{ selectedNotification?.title }}</strong>"? Tindakan ini tidak dapat dibatalkan.
            </p>
            <div class="flex justify-end gap-3 sm:gap-4">
              <button
                @click="isDeleteDialogOpen = false"
                class="px-4 sm:px-6 py-2 sm:py-2.5 text-sm sm:text-base rounded-lg border border-gray-200 hover:bg-gray-50 text-gray-700"
              >
                Batal
              </button>
              <button
                @click="confirmDelete"
                class="px-4 sm:px-6 py-2 sm:py-2.5 text-sm sm:text-base rounded-lg bg-red-600 text-white hover:bg-red-700"
              >
                Hapus
              </button>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>

    <!-- Broadcast Confirmation Dialog -->
    <Teleport to="body">
      <Transition
        enter-active-class="transition duration-200 ease-out"
        enter-from-class="opacity-0"
        enter-to-class="opacity-100"
        leave-active-class="transition duration-150 ease-in"
        leave-from-class="opacity-100"
        leave-to-class="opacity-0"
      >
        <div v-if="showBroadcastConfirm" class="fixed inset-0 z-50 flex items-center justify-center p-4 sm:p-6">
          <div class="fixed inset-0 bg-black/50" @click="showBroadcastConfirm = false"></div>
          <div class="relative bg-white rounded-xl shadow-2xl max-w-md w-full p-5 sm:p-6 z-10">
            <div class="flex items-center gap-3 sm:gap-4 mb-4">
              <div class="p-2 sm:p-2.5 bg-purple-100 rounded-lg">
                <Megaphone class="w-5 h-5 sm:w-6 sm:h-6 text-purple-600" />
              </div>
              <h3 class="font-semibold text-gray-900 text-sm sm:text-base">Konfirmasi Broadcast</h3>
            </div>
            <div class="space-y-3 sm:space-y-4 mb-6">
              <p class="text-sm text-gray-600">
                Anda akan mengirim broadcast ke <strong>semua anggota aktif</strong>:
              </p>
              <div class="p-3 sm:p-4 bg-gray-50 rounded-lg space-y-1 sm:space-y-2">
                <p class="text-sm font-medium text-gray-900">{{ broadcastForm.title }}</p>
                <p class="text-sm text-gray-600">{{ broadcastForm.message }}</p>
                <span :class="['px-2 sm:px-2.5 py-0.5 sm:py-1 text-xs sm:text-sm rounded-full font-medium inline-block mt-1', getTypeColor(broadcastForm.type)]">
                  {{ getTypeLabel(broadcastForm.type) }}
                </span>
              </div>
            </div>
            <div class="flex justify-end gap-3 sm:gap-4">
              <button
                @click="showBroadcastConfirm = false"
                class="px-4 sm:px-6 py-2 sm:py-2.5 text-sm sm:text-base rounded-lg border border-gray-200 hover:bg-gray-50 text-gray-700"
              >
                Batal
              </button>
              <button
                @click="handleBroadcast"
                :disabled="notificationStore.isSending"
                class="flex items-center gap-2 sm:gap-3 px-4 sm:px-6 py-2 sm:py-2.5 text-sm sm:text-base rounded-lg bg-purple-600 text-white hover:bg-purple-700 disabled:opacity-50"
              >
                <div v-if="notificationStore.isSending" class="w-3.5 h-3.5 sm:w-4 sm:h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></div>
                <Megaphone v-else class="w-3.5 h-3.5 sm:w-4 sm:h-4" />
                {{ notificationStore.isSending ? 'Mengirim...' : 'Kirim Broadcast' }}
              </button>
            </div>
          </div>
        </div>
      </Transition>
    </Teleport>
  </div>
</template>