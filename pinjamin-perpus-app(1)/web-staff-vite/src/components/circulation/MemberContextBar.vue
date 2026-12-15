<script setup lang="ts">
/** Konteks anggota aktif: identitas ringkas, kelayakan, dan kuota. */
import { computed } from 'vue'
import { UserRound, X } from 'lucide-vue-next'
import type { MemberSearchResult } from '@/services/memberService'

const props = defineProps<{
  member: MemberSearchResult
  activeLoans?: number
  maxBooks?: number
  loading?: boolean
}>()

const emit = defineEmits<{ clear: [] }>()

const maskDigits = (value: string | null | undefined, keep = 4) => {
  if (!value) return '—'
  const clean = value.replace(/\s+/g, '')
  if (clean.length <= keep) return clean
  return `${'*'.repeat(Math.max(0, clean.length - keep))}${clean.slice(-keep)}`
}

const statusLabel = computed(() => {
  const status = (props.member.status || '').toLowerCase()
  if (status === 'active') return 'Aktif'
  if (status === 'pending') return 'Menunggu persetujuan'
  if (status === 'blocked') return 'Diblokir'
  return props.member.status || 'Tidak diketahui'
})

const isActive = computed(() => (props.member.status || '').toLowerCase() === 'active')

const issues = computed(() => {
  const list: string[] = []
  if (!isActive.value) list.push(`Status anggota: ${statusLabel.value}`)
  if (props.member.blocked_by_fine) list.push('Diblokir karena denda yang belum dibayar')
  if ((props.member.outstanding_fines ?? 0) > 0) {
    list.push(
      `Denda belum dibayar: Rp ${Number(props.member.outstanding_fines).toLocaleString('id-ID')}`
    )
  }
  return list
})

const quotaLabel = computed(() => {
  const used = props.activeLoans ?? props.member.active_loans ?? 0
  return props.maxBooks ? `${used}/${props.maxBooks}` : `${used}`
})
</script>

<template>
  <div class="rounded-2xl border border-gray-200 bg-white p-4">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
      <div class="flex items-start gap-3">
        <div
          class="flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-700"
        >
          <UserRound class="h-5 w-5" />
        </div>
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <p class="truncate font-semibold text-gray-900">{{ member.name }}</p>
            <span
              :class="[
                'rounded-full px-2 py-0.5 text-xs font-medium',
                isActive ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700',
              ]"
            >
              {{ statusLabel }}
            </span>
            <span class="text-xs text-gray-500">{{ quotaLabel }} pinjaman</span>
          </div>
          <p class="mt-1 text-xs text-gray-500">
            {{ member.member_id || '—' }}
            <template v-if="member.membership_type"> · {{ member.membership_type }}</template>
            <template v-if="member.institution_name"> · {{ member.institution_name }}</template>
          </p>
          <p class="mt-1 text-xs text-gray-500">
            NIK {{ maskDigits(member.nik) }} · Telepon {{ maskDigits(member.phone) }}
          </p>
        </div>
      </div>

      <button
        type="button"
        class="inline-flex items-center gap-1 self-start rounded-lg px-2 py-1 text-xs text-gray-500 hover:bg-gray-100"
        @click="emit('clear')"
      >
        <X class="h-3.5 w-3.5" />
        Ganti anggota
      </button>
    </div>

    <p v-if="loading" class="mt-2 text-xs text-gray-500">Memuat data pinjaman anggota...</p>

    <ul
      v-if="issues.length > 0"
      class="mt-3 space-y-1 rounded-xl bg-red-50 px-3 py-2 text-xs text-red-700"
    >
      <li v-for="issue in issues" :key="issue">• {{ issue }}</li>
    </ul>
  </div>
</template>
