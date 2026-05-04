<script setup lang="ts">
import { computed, onMounted, onUnmounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBadgeStore } from '@/stores/badge'
import {
  LayoutDashboard,
  BookOpen,
  Users,
  UserRound,
  ArrowLeftRight,
  ClipboardCheck,
  BarChart3,
  Settings,
  LogOut,
  ChevronLeft,
  Menu,
  MessageSquareWarning,
  Tag,
  Bell,
  Images,
  HandCoins
} from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const badgeStore = useBadgeStore()

import { useNotificationStore } from '@/stores/notification'
const notificationStore = useNotificationStore()

onMounted(() => {
  badgeStore.startPolling(30000)
})

onUnmounted(() => {
  badgeStore.stopPolling()
})

const props = defineProps<{
  isCollapsed: boolean
  isMobileOpen: boolean
}>()

const emit = defineEmits<{
  'toggle-collapse': []
  'toggle-mobile': []
  'close-mobile': []
}>()

const menuItems = [
  { path: '/dashboard', label: 'Dashboard', icon: LayoutDashboard },
  { path: '/books', label: 'Manajemen Buku', icon: BookOpen },
  { path: '/media-library', label: 'Storage Media', icon: Images },
  { path: '/categories', label: 'Kategori Buku', icon: Tag },
  { path: '/users', label: 'Manajemen User', icon: UserRound },
  { path: '/members', label: 'Manajemen Member', icon: Users },
  { path: '/transactions', label: 'Transaksi', icon: ArrowLeftRight },
  { path: '/fines', label: 'Manajemen Denda', icon: HandCoins },
  { path: '/confirmations', label: 'Konfirmasi', icon: ClipboardCheck, badge: true },
  { path: '/reports', label: 'Laporan & Statistik', icon: BarChart3 },
  { path: '/reviews', label: 'Moderasi Ulasan', icon: MessageSquareWarning, reviewBadge: true },
  { path: '/notifications', label: 'Notifikasi', icon: Bell, notifBadge: true },
  { path: '/settings', label: 'Pengaturan', icon: Settings },
]

const isActive = (path: string) => route.path.startsWith(path)

const handleLogout = () => {
  authStore.logout()
  router.push('/login')
}

const toggleSidebar = () => {
  emit('toggle-collapse')
}

const toggleMobile = () => {
  emit('toggle-mobile')
}
</script>

<template>
  <!-- Mobile Menu Button -->
  <button
    @click="toggleMobile"
    class="lg:hidden fixed top-4 left-4 z-50 p-2 bg-white rounded-lg shadow-md"
  >
    <Menu class="w-6 h-6 text-gray-600" />
  </button>

  <!-- Overlay -->
  <div
    v-if="props.isMobileOpen"
    class="lg:hidden fixed inset-0 bg-black/50 z-40"
    @click="emit('close-mobile')"
  />

  <!-- Sidebar -->
  <aside
    :class="[
      'fixed top-0 left-0 h-screen bg-white border-r border-gray-200 z-40 transition-all duration-300 flex flex-col',
      props.isCollapsed ? 'w-20' : 'w-64',
      props.isMobileOpen ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'
    ]"
  >
    <!-- Logo -->
    <div :class="['border-b border-gray-200', props.isCollapsed ? 'px-3 py-4' : 'px-4 py-4']">
      <div v-if="!props.isCollapsed" class="rounded-2xl bg-emerald-50 border border-emerald-100 p-2 shadow-sm">
        <div class="rounded-xl bg-gradient-to-br from-white to-emerald-50/70 border border-emerald-100/80 px-2 py-1.5">
          <img src="/pinjamin-logo-full.png" alt="Pinjamin Perpus" class="w-full h-14 object-contain object-center" />
        </div>
      </div>
      <div v-else class="flex justify-center">
        <div class="rounded-2xl bg-emerald-50 border border-emerald-100 p-1.5 shadow-sm">
          <div class="rounded-xl bg-gradient-to-br from-white to-emerald-50/70 border border-emerald-100/80 p-1.5">
            <img src="/pinjamin-logo-mark.png" alt="Pinjamin" class="w-10 h-10 object-contain object-center" />
          </div>
        </div>
      </div>
    </div>

    <!-- Navigation -->
    <nav class="flex-1 p-4 space-y-1 overflow-y-auto">
      <router-link
        v-for="item in menuItems"
        :key="item.path"
        :to="item.path"
        :class="[
          'flex items-center gap-3 px-4 py-3 rounded-xl transition-all duration-200',
          isActive(item.path)
            ? 'bg-primary-50 text-primary-700 font-medium'
            : 'text-gray-600 hover:bg-gray-100'
        ]"
        @click="emit('close-mobile')"
      >
        <component
          :is="item.icon"
          :class="['w-5 h-5 flex-shrink-0', isActive(item.path) ? 'text-primary-600' : 'text-gray-500']"
        />
        <span v-if="!props.isCollapsed" class="whitespace-nowrap flex-1">{{ item.label }}</span>
        <span 
          v-if="!props.isCollapsed && item.badge && badgeStore.confirmationCount > 0" 
          class="px-2 py-0.5 text-xs rounded-full bg-red-100 text-red-700 font-medium"
        >
          {{ badgeStore.confirmationCount }}
        </span>
        <span 
          v-if="!props.isCollapsed && item.reviewBadge && badgeStore.reportedReviewCount > 0" 
          class="px-2 py-0.5 text-xs rounded-full bg-orange-100 text-orange-700 font-medium"
        >
          {{ badgeStore.reportedReviewCount }}
        </span>
        <span 
          v-if="!props.isCollapsed && (item as any).notifBadge && notificationStore.stats && notificationStore.stats.unread > 0" 
          class="px-2 py-0.5 text-xs rounded-full bg-blue-100 text-blue-700 font-medium"
        >
          {{ notificationStore.stats.unread }}
        </span>
      </router-link>
    </nav>

    <!-- Footer -->
    <div class="p-4 border-t border-gray-200">
      <button
        @click="handleLogout"
        :class="[
          'flex items-center gap-3 w-full px-4 py-3 rounded-xl text-gray-600 hover:bg-red-50 hover:text-red-600 transition-all duration-200',
          props.isCollapsed ? 'justify-center' : ''
        ]"
      >
        <LogOut class="w-5 h-5 flex-shrink-0" />
        <span v-if="!props.isCollapsed">Keluar</span>
      </button>
    </div>

    <!-- Collapse Button (Desktop) -->
    <button
      @click="toggleSidebar"
      class="hidden lg:flex absolute -right-3 top-1/2 transform -translate-y-1/2 w-6 h-6 bg-white border border-gray-200 rounded-full items-center justify-center shadow-sm hover:bg-gray-50 transition-colors"
    >
      <ChevronLeft :class="['w-4 h-4 text-gray-600 transition-transform', props.isCollapsed ? 'rotate-180' : '']" />
    </button>
  </aside>
</template>
