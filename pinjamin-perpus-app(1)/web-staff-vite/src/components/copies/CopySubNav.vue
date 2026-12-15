<script setup lang="ts">
/** Sub-navigasi halaman eksemplar (dipakai di semua halaman dalam hub). */
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const authStore = useAuthStore()

const TABS = [
  { path: '/copies', label: 'Daftar', permission: 'copies.view' },
  { path: '/copies/new', label: 'Registrasi', permission: 'copies.create' },
  // Blueprint v1.0 §9.1: Scan, Rekonsiliasi, Kesiapan, dan Label dihapus —
  // scan pindah ke halaman utama, laporan ke grup LAPORAN sidebar.
  { path: '/copies/inspections', label: 'Opname', permission: 'copies.inspection.view' },
  { path: '/copies/maintenance', label: 'Pemeliharaan', permission: 'copies.maintenance.view' },
  { path: '/copies/activity', label: 'Aktivitas', permission: 'copies.history.view' },
]

const tabs = computed(() => TABS.filter((tab) => authStore.hasPermission(tab.permission)))

const isActive = (path: string) => route.path === path
</script>

<template>
  <nav
    v-if="tabs.length > 1"
    class="-mx-1 flex flex-wrap gap-1 rounded-xl border border-gray-200 bg-white p-1"
    aria-label="Navigasi eksemplar"
  >
    <router-link
      v-for="tab in tabs"
      :key="tab.path"
      :to="tab.path"
      :class="[
        'rounded-lg px-3 py-2 text-sm transition-colors',
        isActive(tab.path)
          ? 'bg-emerald-50 font-medium text-emerald-800'
          : 'text-gray-600 hover:bg-gray-50',
      ]"
    >
      {{ tab.label }}
    </router-link>
  </nav>
</template>
