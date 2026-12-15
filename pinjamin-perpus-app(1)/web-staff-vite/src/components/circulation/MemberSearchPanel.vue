<script setup lang="ts">
/** Pencarian anggota sebagai konteks pelayanan (debounce + keyboard). */
import { onBeforeUnmount, ref, watch } from 'vue'
import { Search, UserX } from 'lucide-vue-next'
import memberService, { type MemberSearchResult } from '@/services/memberService'

const emit = defineEmits<{ select: [member: MemberSearchResult] }>()

const query = ref('')
const results = ref<MemberSearchResult[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const activeIndex = ref(-1)
const searched = ref(false)

let debounce: ReturnType<typeof setTimeout> | null = null
let requestId = 0

const runSearch = async (term: string) => {
  const current = ++requestId
  loading.value = true
  error.value = null
  try {
    const response = await memberService.searchMembers(term, 10)
    if (current !== requestId) return
    results.value = response.data?.results ?? []
    searched.value = true
    activeIndex.value = results.value.length > 0 ? 0 : -1
  } catch {
    if (current !== requestId) return
    results.value = []
    error.value = 'Gagal mencari anggota. Periksa koneksi lalu coba lagi.'
  } finally {
    if (current === requestId) loading.value = false
  }
}

watch(query, (value) => {
  if (debounce) clearTimeout(debounce)
  const term = value.trim()
  if (term.length < 2) {
    results.value = []
    searched.value = false
    activeIndex.value = -1
    return
  }
  debounce = setTimeout(() => runSearch(term), 300)
})

onBeforeUnmount(() => {
  if (debounce) clearTimeout(debounce)
})

const choose = (member: MemberSearchResult) => {
  emit('select', member)
  query.value = ''
  results.value = []
  searched.value = false
  activeIndex.value = -1
}

const move = (delta: number) => {
  if (results.value.length === 0) return
  const next = activeIndex.value + delta
  activeIndex.value = Math.min(Math.max(next, 0), results.value.length - 1)
}

const onEnter = () => {
  const member = results.value[activeIndex.value]
  if (member) choose(member)
}
</script>

<template>
  <div class="relative">
    <label class="mb-1 block text-xs font-medium text-gray-600" for="member-search">
      Cari anggota (nama, nomor anggota, atau NIK)
    </label>
    <div class="relative">
      <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
      <input
        id="member-search"
        v-model="query"
        type="text"
        inputmode="search"
        autocomplete="off"
        placeholder="Ketik minimal 2 karakter..."
        class="w-full rounded-xl border border-gray-200 py-2.5 pl-9 pr-3 text-sm focus:border-emerald-400 focus:outline-none focus:ring-2 focus:ring-emerald-100"
        @keydown.down.prevent="move(1)"
        @keydown.up.prevent="move(-1)"
        @keydown.enter.prevent="onEnter"
      />
    </div>

    <p v-if="loading" class="mt-1 text-xs text-gray-500">Mencari...</p>
    <p v-else-if="error" class="mt-1 text-xs text-red-600">{{ error }}</p>

    <ul
      v-if="results.length > 0"
      class="absolute z-40 mt-1 max-h-80 w-full overflow-y-auto rounded-xl border border-gray-200 bg-white shadow-lg"
    >
      <li v-for="(member, index) in results" :key="member.id">
        <button
          type="button"
          :class="[
            'flex w-full items-start justify-between gap-3 px-3 py-2 text-left text-sm',
            index === activeIndex ? 'bg-emerald-50' : 'hover:bg-gray-50',
          ]"
          @click="choose(member)"
          @mouseenter="activeIndex = index"
        >
          <span class="min-w-0">
            <span class="block truncate font-medium text-gray-900">{{ member.name }}</span>
            <span class="block truncate text-xs text-gray-500">
              {{ member.member_id || '—' }}
              <template v-if="member.membership_type"> · {{ member.membership_type }}</template>
              <template v-if="member.institution_name"> · {{ member.institution_name }}</template>
            </span>
          </span>
          <span class="shrink-0 text-right text-xs">
            <span class="block text-gray-600">{{ member.active_loans }} pinjaman</span>
            <span v-if="member.blocked_by_fine || member.outstanding_fines > 0" class="block text-red-600">
              denda {{ member.outstanding_fines }}
            </span>
            <span v-else-if="member.has_overdue" class="block text-amber-600">terlambat</span>
          </span>
        </button>
      </li>
    </ul>

    <p v-else-if="searched && !loading" class="mt-2 flex items-center gap-1 text-xs text-gray-500">
      <UserX class="h-3.5 w-3.5" />
      Anggota tidak ditemukan. Cek nomor anggota atau NIK.
    </p>
  </div>
</template>
