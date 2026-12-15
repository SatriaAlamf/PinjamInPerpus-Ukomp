<script setup lang="ts">
/**
 * Bell notifikasi operasional staff (tabel staff_notifications).
 *
 * Terpisah dari bell notifikasi anggota karena sumber datanya berbeda dan
 * dijaga permission `copies.view`.
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRouter } from 'vue-router'
import { Bell, ClipboardCheck, Loader2 } from 'lucide-vue-next'
import copyService, { type StaffNotification } from '@/services/copyService'
import { useAuthStore } from '@/stores/auth'

const router = useRouter()
const authStore = useAuthStore()

const isOpen = ref(false)
const loading = ref(false)
const items = ref<StaffNotification[]>([])
const unread = ref(0)
const error = ref<string | null>(null)

const canSee = computed(() => authStore.hasPermission('copies.view'))

let pollTimer: ReturnType<typeof setInterval> | null = null

const load = async (silent = false) => {
  if (!canSee.value) return
  if (!silent) loading.value = true
  error.value = null
  try {
    const response = await copyService.getStaffNotifications(10)
    items.value = response.data?.notifications ?? []
    unread.value = response.data?.unread_count ?? 0
  } catch {
    if (!silent) error.value = 'Gagal memuat notifikasi.'
  } finally {
    if (!silent) loading.value = false
  }
}

const toggle = () => {
  isOpen.value = !isOpen.value
  if (isOpen.value) void load()
}

const markAll = async () => {
  try {
    await copyService.markAllStaffNotificationsRead()
    await load(true)
  } catch {
    error.value = 'Gagal menandai sudah dibaca.'
  }
}

const openItem = async (item: StaffNotification) => {
  if (!item.read_at) {
    try {
      await copyService.markStaffNotificationRead(item.id)
      unread.value = Math.max(0, unread.value - 1)
      item.read_at = new Date().toISOString()
    } catch {
      /* penandaan bersifat opsional; navigasi tetap dilanjutkan */
    }
  }
  isOpen.value = false

  const data = item.data ?? {}
  const copyId = data.copy_id ?? data.book_copy_id
  if (copyId) {
    router.push(`/copies/${copyId}`)
    return
  }
  router.push('/copies/maintenance')
}

const formatTime = (value: string) => {
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return value
  return parsed.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  })
}

onMounted(() => {
  void load(true)
  pollTimer = setInterval(() => void load(true), 60000)
})

onBeforeUnmount(() => {
  if (pollTimer) clearInterval(pollTimer)
})
</script>

<template>
  <div v-if="canSee" class="relative">
    <button
      type="button"
      class="relative rounded-lg p-2 transition-colors hover:bg-gray-100"
      aria-label="Notifikasi operasional"
      @click="toggle"
    >
      <ClipboardCheck :class="['h-5 w-5', unread > 0 ? 'text-amber-600' : 'text-gray-600']" />
      <span
        v-if="unread > 0"
        class="absolute -right-0.5 -top-0.5 flex h-5 min-w-[20px] items-center justify-center rounded-full bg-amber-500 px-1 text-[10px] font-bold text-white shadow-sm"
      >
        {{ unread > 99 ? '99+' : unread }}
      </span>
    </button>

    <div
      v-if="isOpen"
      class="absolute right-0 z-50 mt-2 w-80 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl"
    >
      <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
        <p class="flex items-center gap-2 text-sm font-semibold text-gray-900">
          <Bell class="h-4 w-4 text-amber-600" />
          Operasional
        </p>
        <button
          v-if="unread > 0"
          type="button"
          class="text-xs text-emerald-700 hover:underline"
          @click="markAll"
        >
          Tandai dibaca
        </button>
      </div>

      <p v-if="loading" class="flex items-center gap-2 px-4 py-6 text-sm text-gray-500">
        <Loader2 class="h-4 w-4 animate-spin" /> Memuat...
      </p>
      <p v-else-if="error" class="px-4 py-4 text-xs text-red-600">{{ error }}</p>
      <p v-else-if="items.length === 0" class="px-4 py-8 text-center text-sm text-gray-500">
        Tidak ada notifikasi operasional.
      </p>

      <ul v-else class="max-h-80 divide-y divide-gray-100 overflow-y-auto">
        <li v-for="item in items" :key="item.id">
          <button
            type="button"
            class="w-full px-4 py-3 text-left hover:bg-gray-50"
            @click="openItem(item)"
          >
            <p class="flex items-center gap-2 text-sm">
              <span
                class="h-1.5 w-1.5 rounded-full"
                :class="item.read_at ? 'bg-gray-300' : 'bg-amber-500'"
              />
              <span class="font-medium text-gray-900">{{ item.title }}</span>
            </p>
            <p class="mt-0.5 line-clamp-2 text-xs text-gray-600">{{ item.message }}</p>
            <p class="mt-1 text-[11px] text-gray-400">{{ formatTime(item.created_at) }}</p>
          </button>
        </li>
      </ul>
    </div>
  </div>
</template>
