import { createRouter, createWebHistory } from 'vue-router'
import type { RouteRecordRaw } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

declare module 'vue-router' {
  interface RouteMeta {
    requiresAuth?: boolean
    permission?: string
  }
}

const routes: RouteRecordRaw[] = [
  {
    path: '/login',
    name: 'Login',
    component: () => import('@/views/LoginView.vue'),
    meta: { requiresAuth: false }
  },
  {
    path: '/',
    redirect: '/dashboard'
  },
  {
    path: '/',
    component: () => import('@/components/layout/MainLayout.vue'),
    meta: { requiresAuth: true },
    children: [
      {
        path: 'dashboard',
        name: 'Dashboard',
        component: () => import('@/views/DashboardView.vue'),
        meta: { permission: 'dashboard.view' }
      },
      {
        path: 'books',
        name: 'Books',
        component: () => import('@/views/BooksView.vue'),
        meta: { permission: 'books.view' }
      },
      {
        path: 'books/:id/edit',
        name: 'BookEditor',
        component: () => import('@/views/BookEditorView.vue'),
        meta: { permission: 'books.update' }
      },
      {
        path: 'copies',
        name: 'Copies',
        component: () => import('@/views/CopiesView.vue'),
        meta: { permission: 'copies.view' }
      },
      {
        path: 'copies/new',
        name: 'CopyRegistration',
        component: () => import('@/views/CopyRegistrationView.vue'),
        meta: { permission: 'copies.create' }
      },
      {
        // Blueprint v1.0 §9: halaman Scan dihapus — scan pindah ke halaman
        // utama Manajemen Eksemplar; tautan lama dialihkan.
        path: 'copies/scan',
        redirect: '/copies'
      },
      {
        // Blueprint v1.0 §8: pencetakan QR pindah ke halaman utama —
        // route label lama dialihkan agar tautan lama tidak mati.
        path: 'copies/labels',
        redirect: '/copies'
      },
      {
        path: 'copies/inspections',
        name: 'CopiesInspections',
        component: () => import('@/views/CopiesInspectionsView.vue'),
        meta: { permission: 'copies.inspection.view' }
      },
      {
        path: 'copies/maintenance',
        name: 'CopiesMaintenance',
        component: () => import('@/views/CopiesMaintenanceView.vue'),
        meta: { permission: 'copies.maintenance.view' }
      },
      {
        // Blueprint v1.0 §9: rekonsiliasi jadi laporan read-only (D-Q2) —
        // halaman terpisah dihapus.
        path: 'copies/reconcile',
        redirect: '/copies'
      },
      {
        path: 'copies/activity',
        name: 'CopiesActivity',
        component: () => import('@/views/CopiesActivityView.vue'),
        meta: { permission: 'copies.history.view' }
      },
      {
        // Blueprint v1.0 §9: halaman Kesiapan dihapus — penggantinya kartu
        // statistik di halaman utama.
        path: 'copies/readiness',
        redirect: '/copies'
      },
      {
        path: 'copies/inspections/:id(\d+)',
        name: 'CopyInspectionRun',
        component: () => import('@/views/CopyInspectionRunView.vue'),
        meta: { permission: 'copies.inspection.view' }
      },
      {
        // Blueprint §11.5: laporan opname read-only.
        path: 'copies/inspections/:id(\d+)/report',
        name: 'CopyInspectionReport',
        component: () => import('@/views/CopyInspectionReportView.vue'),
        meta: { permission: 'copies.inspection.view' }
      },
      {
        path: 'copies/:id(\\d+)',
        name: 'CopyDetail',
        component: () => import('@/views/CopyDetailView.vue'),
        meta: { permission: 'copies.view' }
      },
      {
        path: 'media-library',
        name: 'MediaLibrary',
        component: () => import('@/views/MediaStorageView.vue'),
        meta: { permission: 'media.view' }
      },
      {
        path: 'categories',
        name: 'Categories',
        component: () => import('@/views/CategoriesView.vue'),
        meta: { permission: 'categories.view' }
      },
      {
        path: 'locations',
        name: 'Locations',
        component: () => import('@/views/LocationsView.vue'),
        meta: { permission: 'copies.view' }
      },
      {
        path: 'members',
        name: 'Members',
        component: () => import('@/views/MembersView.vue'),
        meta: { permission: 'members.view' }
      },
      {
        path: 'users',
        name: 'Users',
        component: () => import('@/views/UsersView.vue'),
        meta: { permission: 'users.view' }
      },
      {
        path: 'circulation',
        name: 'Circulation',
        component: () => import('@/views/CirculationView.vue'),
        meta: { anyPermission: ['borrowings.view', 'confirmations.view'] }
      },
      {
        // Konsolidasi: halaman transaksi lama dialihkan ke Sirkulasi.
        path: 'transactions',
        redirect: { name: 'Circulation' }
      },
      {
        path: 'fines',
        name: 'Fines',
        component: () => import('@/views/FinesView.vue'),
        meta: { permission: 'fines.view' }
      },
      {
        // Konsolidasi: konfirmasi menjadi mode Pengajuan di Sirkulasi.
        path: 'confirmations',
        redirect: { name: 'Circulation', query: { tab: 'requests' } }
      },
      {
        path: 'reports',
        name: 'Reports',
        component: () => import('@/views/ReportsView.vue'),
        meta: { permission: 'reports.view' }
      },
      {
        path: 'community',
        name: 'CommunityModeration',
        component: () => import('@/views/CommunityModerationView.vue'),
        meta: { permission: 'community.view' }
      },
      {
        path: 'notifications',
        name: 'Notifications',
        component: () => import('@/views/NotificationsView.vue'),
        meta: { permission: 'notifications.view' }
      },
      {
        path: 'settings',
        name: 'Settings',
        component: () => import('@/views/SettingsView.vue')
      },
      {
        path: 'staff-management',
        name: 'StaffManagement',
        component: () => import('@/views/StaffManagementView.vue'),
        meta: { permission: 'staff.view' }
      },
      {
        path: 'roles',
        name: 'Roles',
        component: () => import('@/views/RolesView.vue'),
        meta: { permission: 'roles.view' }
      },
      {
        path: 'forbidden',
        name: 'Forbidden',
        component: () => import('@/views/ForbiddenView.vue')
      }
    ]
  },
  // Tujuan redirect Midtrans Snap: tidak butuh login, hanya menampilkan status.
  {
    path: '/payment/finish',
    name: 'PaymentFinish',
    component: () => import('@/views/PaymentResultView.vue'),
    meta: { requiresAuth: false }
  },
  {
    path: '/payment/pending',
    name: 'PaymentPending',
    component: () => import('@/views/PaymentResultView.vue'),
    meta: { requiresAuth: false }
  },
  {
    path: '/payment/error',
    name: 'PaymentError',
    component: () => import('@/views/PaymentResultView.vue'),
    meta: { requiresAuth: false }
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/dashboard'
  }
]

const router = createRouter({
  history: createWebHistory(),
  routes
})

// Halaman pertama yang boleh dibuka kalau role tidak punya `dashboard.view`
// (mis. custom role), supaya tidak mentok di /forbidden tanpa jalan kembali.
const LANDING_FALLBACK = [
  { name: 'Books', permission: 'books.view' },
  { name: 'Members', permission: 'members.view' },
  { name: 'Circulation', anyPermission: ['borrowings.view', 'confirmations.view'] },
  { name: 'Settings', permission: '' },
]

// Navigation guard: autentikasi + permission
router.beforeEach(async (to) => {
  const authStore = useAuthStore()

  // Inisialisasi state dari localStorage (aman dipanggil berulang).
  if (!authStore.isAuthenticated) {
    authStore.initAuth()
  }

  const requiresAuth = to.matched.some(record => record.meta.requiresAuth !== false)

  if (to.path === '/login' && authStore.isAuthenticated) {
    return { name: 'Dashboard' }
  }

  if (!requiresAuth) {
    return true
  }

  if (!authStore.isAuthenticated) {
    return { name: 'Login', query: { redirect: to.fullPath } }
  }

  // Pastikan permission tersedia setelah refresh.
  if (!authStore.access) {
    try {
      await authStore.fetchAccess()
    } catch {
      await authStore.logout()
      return { name: 'Login', query: { redirect: to.fullPath } }
    }
  }

  // Wajib ganti password sementara sebelum modul operasional.
  if (authStore.mustChangePassword && to.name !== 'Forbidden') {
    return { name: 'Forbidden', query: { reason: 'must_change_password' } }
  }

  const required = to.meta.permission as string | undefined
  const anyRequired = (to.meta.anyPermission as string[] | undefined) ?? []

  const deniedByPermission = Boolean(required) && !authStore.hasPermission(required as string)
  const deniedByAny =
    anyRequired.length > 0 && !authStore.hasAnyPermission(anyRequired)

  if (deniedByPermission || deniedByAny) {
    // Dashboard tidak bisa dibuka: lompat ke halaman pertama yang boleh, bukan /forbidden.
    if (to.name === 'Dashboard') {
      const fallback = LANDING_FALLBACK.find((item) => {
        if (!item.permission && !item.anyPermission) return true
        if (item.permission) return authStore.hasPermission(item.permission)
        return authStore.hasAnyPermission(item.anyPermission ?? [])
      })
      if (fallback) return { name: fallback.name }
    }
    return { name: 'Forbidden' }
  }

  return true
})

export default router
