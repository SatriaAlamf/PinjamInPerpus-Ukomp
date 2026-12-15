<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useAuthStore } from '@/stores/auth'
import { useBadgeStore } from '@/stores/badge'
import { useNotificationStore } from '@/stores/notification'
import { LayoutDashboard, BookOpen, Library, Users, UserRound, ArrowLeftRight, ClipboardCheck, ClipboardList, BarChart3, Settings, LogOut, ChevronLeft, Menu, Bell, Images, HandCoins, Shield, MapPin, ShieldCheck, ChevronDown, ChevronRight, ShieldAlert } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const badgeStore = useBadgeStore()
const notificationStore = useNotificationStore()

interface MenuEntry {
  path: string
  label: string
  icon: unknown
  permission?: string
  anyPermission?: string[]
  badge?: boolean
  notifBadge?: boolean
}

interface MenuGroup {
  key: string
  label: string | null
  collapsible?: boolean
  items: MenuEntry[]
}

const menuGroups: MenuGroup[] = [
  {
    key: 'utama',
    label: null,
    items: [
      { path: '/dashboard', label: 'Dashboard', icon: LayoutDashboard, permission: 'dashboard.view' },
    ],
  },
  {
    key: 'layanan',
    label: 'Layanan',
    items: [
      {
        path: '/circulation',
        label: 'Sirkulasi',
        icon: ArrowLeftRight,
        anyPermission: ['borrowings.view', 'confirmations.view'],
        badge: true,
      },
      { path: '/fines', label: 'Manajemen Denda', icon: HandCoins, permission: 'fines.view' },
      { path: '/members', label: 'Manajemen Member', icon: Users, permission: 'members.view' },
    ],
  },
  {
    key: 'koleksi',
    label: 'Koleksi',
    items: [
      // D-Q8: Kategori Buku dilebur ke Manajemen Buku — bukan menu terpisah.
      { path: '/books', label: 'Manajemen Buku', icon: BookOpen, permission: 'books.view' },
      { path: '/copies', label: 'Manajemen Eksemplar', icon: Library, permission: 'copies.view' },
      { path: '/locations', label: 'Rak & Lokasi', icon: MapPin, permission: 'copies.view' },
    ],
  },
  {
    // Blueprint §9.1: grup LAPORAN — aktivitas eksemplar & stock opname.
    key: 'laporan',
    label: 'Laporan',
    items: [
      { path: '/copies/activity', label: 'Aktivitas Eksemplar', icon: ClipboardList, permission: 'copies.history.view' },
      { path: '/copies/inspections', label: 'Laporan Stock Opname', icon: ClipboardCheck, permission: 'copies.inspection.view' },
    ],
  },
  {
    key: 'wawasan',
    label: 'Wawasan',
    items: [
      { path: '/reports', label: 'Laporan & Statistik', icon: BarChart3, permission: 'reports.view' },
      {
        path: '/community',
        label: 'Moderasi Komunitas',
        icon: ShieldAlert,
        permission: 'community.view',
      },
    ],
  },
  {
    key: 'sistem',
    label: 'Sistem',
    collapsible: true,
    items: [
      { path: '/users', label: 'Manajemen User', icon: UserRound, permission: 'users.view' },
      { path: '/staff-management', label: 'Manajemen Staff', icon: ShieldCheck, permission: 'staff.view' },
      { path: '/roles', label: 'Role & Permission', icon: Shield, permission: 'roles.view' },
      { path: '/notifications', label: 'Notifikasi', icon: Bell, notifBadge: true, permission: 'notifications.view' },
      { path: '/media-library', label: 'Storage Media', icon: Images, permission: 'media.view' },
      { path: '/settings', label: 'Pengaturan', icon: Settings },
    ],
  },
]

const canSee = (item: MenuEntry): boolean => {
  if (item.anyPermission && item.anyPermission.length > 0) {
    return authStore.hasAnyPermission(item.anyPermission)
  }
  return !item.permission || authStore.hasPermission(item.permission)
}

const filteredGroups = computed(() =>
  menuGroups
    .map((group) => ({ ...group, items: group.items.filter(canSee) }))
    .filter((group) => group.items.length > 0)
)

// Saat sidebar diciutkan, tampilkan daftar datar (ikon saja) agar tetap rapi.
const flatItems = computed<MenuEntry[]>(() => filteredGroups.value.flatMap((group) => group.items))

// Grup "Sistem" dimulai tertutup; preferensi disimpan per pengguna.
const openGroups = ref<Record<string, boolean>>({})
const isGroupOpen = (group: MenuGroup): boolean => {
  if (!group.collapsible) return true
  const stored = openGroups.value[group.key]
  return stored ?? false
}

const toggleGroup = (group: MenuGroup) => {
  if (!group.collapsible) return
  openGroups.value[group.key] = !isGroupOpen(group)
}

const loadGroupState = () => {
  try {
    const raw = localStorage.getItem('sidebar.groups')
    openGroups.value = raw ? JSON.parse(raw) : {}
  } catch {
    openGroups.value = {}
  }
}

const saveGroupState = () => {
  try {
    localStorage.setItem('sidebar.groups', JSON.stringify(openGroups.value))
  } catch {
    /* preferensi navigasi bersifat opsional */
  }
}

watch(openGroups, saveGroupState, { deep: true })

// Polling badge hanya dijalankan untuk permission yang relevan.
const canPollConfirmations = computed(() => authStore.hasPermission('confirmations.view'))

let pollTimer: ReturnType<typeof setInterval> | null = null

const runPoll = () => {
  if (canPollConfirmations.value) badgeStore.fetchConfirmationCount()
}

onMounted(() => {
  loadGroupState()
  runPoll()
  pollTimer = setInterval(runPoll, 30000)
})

onUnmounted(() => {
  if (pollTimer) {
    clearInterval(pollTimer)
    pollTimer = null
  }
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

// Saat diciutkan: satu grup datar (ikon saja). Saat terbuka: grup berlabel.
const displayedGroups = computed<MenuGroup[]>(() =>
  props.isCollapsed
    ? [{ key: 'flat', label: null, items: flatItems.value }]
    : filteredGroups.value
)

const isActive = (path: string) => {
  if (path === '/books') return route.path === '/books' || route.path.startsWith('/books/')
  if (path === '/copies') return route.path === '/copies' || route.path.startsWith('/copies/')
  if (path === '/circulation') return route.path === '/circulation'
  return route.path === path || route.path.startsWith(`${path}/`)
}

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
    <nav class="flex-1 p-4 overflow-y-auto">
      <template v-for="group in displayedGroups" :key="group.key">
        <!-- Judul grup / tombol lipat -->
        <template v-if="group.label && !props.isCollapsed">
          <button
            v-if="group.collapsible"
            type="button"
            class="mt-3 flex w-full items-center justify-between px-4 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-gray-400 hover:text-gray-600"
            @click="toggleGroup(group)"
          >
            <span>{{ group.label }}</span>
            <component :is="isGroupOpen(group) ? ChevronDown : ChevronRight" class="h-3.5 w-3.5" />
          </button>
          <p v-else class="mt-3 px-4 pb-1 pt-2 text-[11px] font-semibold uppercase tracking-wide text-gray-400">
            {{ group.label }}
          </p>
        </template>

        <div v-if="isGroupOpen(group)" class="space-y-1">
          <router-link
            v-for="item in group.items"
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
              v-if="!props.isCollapsed && item.notifBadge && notificationStore.unreadNotifications > 0"
              class="px-2 py-0.5 text-xs rounded-full bg-blue-100 text-blue-700 font-medium"
            >
              {{ notificationStore.unreadNotifications }}
            </span>
          </router-link>
        </div>
      </template>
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
