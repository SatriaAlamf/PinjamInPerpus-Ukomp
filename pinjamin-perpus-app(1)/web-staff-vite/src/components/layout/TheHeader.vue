<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useMockStore } from '@/stores/mockData'
import { useNotificationStore } from '@/stores/notification'
import StaffNotificationBell from '@/components/layout/StaffNotificationBell.vue'
import { Bell, Search, ChevronDown, User, LogOut, Settings, BellRing, Clock, CheckCircle, AlertTriangle, Info, BookOpen, DollarSign, UserCheck, UserX, Calendar, CalendarX, Sparkles, Tag, Megaphone, BookCheck, Banknote, ShieldAlert } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const mockStore = useMockStore()
const notificationStore = useNotificationStore()

const isProfileOpen = ref(false)
const isNotifOpen = ref(false)
const searchQuery = ref('')

// Bell + dropdown hanya untuk yang berhak; jangan memicu 403 di semua halaman.
const canViewNotifications = computed(() => authStore.hasPermission('notifications.view'))

onMounted(() => {
  if (!canViewNotifications.value) return
  notificationStore.fetchStats()
  notificationStore.fetchNotifications()
})

const roleLabel = computed(() => authStore.access?.role?.name ?? authStore.staff?.role ?? 'Staff')

const unreadCount = computed(() => notificationStore.stats?.unread ?? 0)
const recentNotifs = computed(() => notificationStore.notifications.slice(0, 5))

const goToNotifications = () => {
  isNotifOpen.value = false
  router.push('/notifications')
}

const breadcrumbs = computed(() => {
  const paths = route.path.split('/').filter(Boolean)
  const items = paths.map((path, index) => {
    const fullPath = '/' + paths.slice(0, index + 1).join('/')
    const labels: Record<string, string> = {
      dashboard: 'Dashboard',
      books: 'Manajemen Buku',
      members: 'Manajemen Member',
      transactions: 'Transaksi',
      reports: 'Laporan',
      notifications: 'Notifikasi',
      settings: 'Pengaturan'
    }
    return {
      path: fullPath,
      label: labels[path] || path.charAt(0).toUpperCase() + path.slice(1)
    }
  })
  return items
})

const overdueCount = computed(() => mockStore.overdueBorrowings.length)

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
  return `${days} hari lalu`
}

const getNotifIcon = (type?: string) => {
  const map: Record<string, any> = {
    general: Bell, announcement: Megaphone, system: Info,
    loan: BookOpen, due_reminder: Clock, borrow_success: CheckCircle,
    return_success: BookCheck, fine: Banknote, warning: AlertTriangle,
    extension_approved: Calendar, extension_rejected: CalendarX,
    registration_approved: UserCheck, registration_rejected: UserX,
    new_book: Sparkles, promo: Tag,
  }
  return map[type || ''] || Bell
}

const getNotifIconColor = (type?: string) => {
  const map: Record<string, string> = {
    general: 'text-blue-500 bg-blue-50',
    announcement: 'text-purple-500 bg-purple-50',
    system: 'text-gray-500 bg-gray-50',
    loan: 'text-indigo-500 bg-indigo-50',
    due_reminder: 'text-yellow-600 bg-yellow-50',
    borrow_success: 'text-green-500 bg-green-50',
    return_success: 'text-teal-500 bg-teal-50',
    fine: 'text-red-500 bg-red-50',
    warning: 'text-orange-500 bg-orange-50',
    extension_approved: 'text-emerald-500 bg-emerald-50',
    extension_rejected: 'text-rose-500 bg-rose-50',
    registration_approved: 'text-green-500 bg-green-50',
    registration_rejected: 'text-red-500 bg-red-50',
    new_book: 'text-cyan-500 bg-cyan-50',
    promo: 'text-pink-500 bg-pink-50',
  }
  return map[type || ''] || 'text-gray-500 bg-gray-50'
}
</script>

<template>
  <header class="bg-white border-b border-gray-200 sticky top-0 z-30">
    <div class="flex items-center justify-between gap-4 px-4 sm:px-6 py-4 min-w-0">
      <!-- Left: Breadcrumbs -->
      <div class="flex items-center gap-2 ml-12 lg:ml-0 min-w-0 flex-1">
        <nav class="flex items-center text-sm min-w-0 overflow-x-auto whitespace-nowrap scrollbar-thin">
          <router-link to="/dashboard" class="text-gray-500 hover:text-primary-600 transition-colors">
            Beranda
          </router-link>
          <template v-for="(crumb, index) in breadcrumbs" :key="crumb.path">
            <span class="mx-2 text-gray-400">/</span>
            <router-link
              v-if="index < breadcrumbs.length - 1"
              :to="crumb.path"
              class="text-gray-500 hover:text-primary-600 transition-colors"
            >
              {{ crumb.label }}
            </router-link>
            <span v-else class="text-gray-900 font-medium">{{ crumb.label }}</span>
          </template>
        </nav>
      </div>

      <!-- Right: Search, Notifications, Profile -->
      <div class="flex items-center gap-2 sm:gap-4 shrink-0">
        <!-- Search -->
        <div class="relative hidden md:block">
          <Search class="absolute left-3 top-1/2 -translate-y-1/2 w-4 h-4 text-gray-400" />
          <input
            v-model="searchQuery"
            type="text"
            placeholder="Cari cepat... (Ctrl+K)"
            class="w-64 pl-10 pr-4 py-2 rounded-lg border border-gray-200 bg-gray-50 focus:bg-white focus:outline-none focus:ring-2 focus:ring-primary-500 focus:border-primary-500 text-sm transition-all"
          />
        </div>

        <!-- Notifikasi operasional staff (staff_notifications) -->
        <StaffNotificationBell />

        <!-- Notifications -->
        <div v-if="canViewNotifications" class="relative">
          <button @click="isNotifOpen = !isNotifOpen" class="relative p-2 rounded-lg hover:bg-gray-100 transition-colors">
            <component :is="unreadCount > 0 ? BellRing : Bell" :class="['w-5 h-5', unreadCount > 0 ? 'text-primary-600 animate-pulse' : 'text-gray-600']" />
            <span
              v-if="unreadCount > 0"
              class="absolute -top-0.5 -right-0.5 min-w-[20px] h-5 px-1 bg-red-500 text-white text-[10px] font-bold rounded-full flex items-center justify-center shadow-sm"
            >
              {{ unreadCount > 99 ? '99+' : unreadCount }}
            </span>
          </button>

          <!-- Notification Dropdown -->
          <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95 translate-y-1"
            enter-to-class="opacity-100 scale-100 translate-y-0"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100 translate-y-0"
            leave-to-class="opacity-0 scale-95 translate-y-1"
          >
            <div
              v-if="isNotifOpen"
              class="absolute right-0 mt-2 w-96 bg-white rounded-xl shadow-xl border border-gray-200 z-50 overflow-hidden"
            >
              <div class="px-4 py-3 border-b border-gray-100 flex items-center justify-between bg-gradient-to-r from-primary-50/50 to-white">
                <div class="flex items-center gap-2">
                  <Bell class="w-4 h-4 text-primary-600" />
                  <h3 class="font-semibold text-gray-900 text-sm">Notifikasi</h3>
                </div>
                <span v-if="unreadCount > 0" class="px-2.5 py-0.5 bg-primary-100 text-primary-700 text-xs rounded-full font-semibold">
                  {{ unreadCount }} belum dibaca
                </span>
              </div>
              <div class="max-h-80 overflow-y-auto">
                <div v-if="recentNotifs.length === 0" class="px-4 py-10 text-center">
                  <div class="w-14 h-14 rounded-full bg-gray-50 flex items-center justify-center mx-auto mb-3">
                    <Bell class="w-7 h-7 text-gray-300" />
                  </div>
                  <p class="text-sm text-gray-500 font-medium">Tidak ada notifikasi</p>
                  <p class="text-xs text-gray-400 mt-0.5">Notifikasi baru akan muncul di sini</p>
                </div>
                <button
                  v-for="notif in recentNotifs"
                  :key="notif.id"
                  @click="goToNotifications()"
                  :class="[
                    'flex items-start gap-3 w-full px-4 py-3.5 text-left hover:bg-gray-50 transition-all border-b border-gray-50 last:border-0',
                    !notif.is_read ? 'bg-primary-50/20' : ''
                  ]"
                >
                  <!-- Type Icon -->
                  <div :class="['p-1.5 rounded-lg flex-shrink-0 mt-0.5', getNotifIconColor(notif.type)]">
                    <component :is="getNotifIcon(notif.type)" class="w-3.5 h-3.5" />
                  </div>
                  <div class="min-w-0 flex-1">
                    <div class="flex items-center gap-1.5">
                      <p :class="['text-sm truncate', !notif.is_read ? 'font-semibold text-gray-900' : 'font-medium text-gray-700']">{{ notif.title }}</p>
                      <span v-if="!notif.is_read" class="w-1.5 h-1.5 rounded-full bg-primary-500 flex-shrink-0"></span>
                    </div>
                    <p class="text-xs text-gray-500 truncate mt-0.5">{{ notif.message }}</p>
                    <div class="flex items-center gap-2 mt-1">
                      <span class="text-[10px] text-gray-400 flex items-center gap-0.5">
                        <Clock class="w-2.5 h-2.5" />
                        {{ formatTimeAgo(notif.created_at) }}
                      </span>
                    </div>
                  </div>
                </button>
              </div>
              <div class="px-4 py-3 border-t border-gray-100 bg-gray-50/50">
                <button @click="goToNotifications()" class="w-full text-center text-sm text-primary-600 font-semibold hover:text-primary-700 transition-colors">
                  Lihat Semua Notifikasi →
                </button>
              </div>
            </div>
          </Transition>
        </div>

        <!-- Profile Dropdown -->
        <div class="relative">
          <button
            @click="isProfileOpen = !isProfileOpen"
            class="flex items-center gap-3 p-2 rounded-lg hover:bg-gray-100 transition-colors"
          >
            <img
              :src="authStore.staff?.photo || 'https://ui-avatars.com/api/?name=User'"
              alt="Profile"
              class="w-8 h-8 rounded-full object-cover"
            />
            <div class="hidden sm:block text-left">
              <p class="text-sm font-medium text-gray-900">{{ authStore.staff?.name || 'Staff' }}</p>
              <p class="text-xs text-gray-500">{{ roleLabel }}</p>
            </div>
            <ChevronDown :class="['w-4 h-4 text-gray-500 transition-transform', isProfileOpen ? 'rotate-180' : '']" />
          </button>

          <!-- Dropdown Menu -->
          <Transition
            enter-active-class="transition duration-200 ease-out"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition duration-150 ease-in"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
          >
            <div
              v-if="isProfileOpen"
              class="absolute right-0 mt-2 w-56 bg-white rounded-xl shadow-lg border border-gray-200 py-2 z-50"
            >
              <div class="px-4 py-3 border-b border-gray-100">
                <p class="font-medium text-gray-900">{{ authStore.staff?.name }}</p>
                <p class="text-sm text-gray-500">{{ authStore.staff?.email }}</p>
              </div>
              <router-link
                to="/settings"
                class="flex items-center gap-3 px-4 py-2 text-gray-700 hover:bg-gray-50 transition-colors"
                @click="isProfileOpen = false"
              >
                <Settings class="w-4 h-4" />
                Pengaturan
              </router-link>
              <button
                @click="authStore.logout(); $router.push('/login')"
                class="flex items-center gap-3 w-full px-4 py-2 text-red-600 hover:bg-red-50 transition-colors"
              >
                <LogOut class="w-4 h-4" />
                Keluar
              </button>
            </div>
          </Transition>
        </div>
      </div>
    </div>
  </header>

  <!-- Click outside handler -->
  <div
    v-if="isProfileOpen || isNotifOpen"
    class="fixed inset-0 z-20"
    @click="isProfileOpen = false; isNotifOpen = false"
  />
</template>
