<script setup lang="ts">
/**
 * Mode Perpanjangan.
 *
 * Aturan yang ditampilkan mengikuti keputusan D-05a: pinjaman terlambat TIDAK
 * dapat diperpanjang. Backend tetap sumber kebenaran (masih perlu perbaikan
 * G-01 agar memeriksa tanggal, bukan hanya status).
 */
import { computed, ref, watch } from 'vue'
import { Loader2, RotateCcw } from 'lucide-vue-next'
import borrowingService from '@/services/borrowingService'
import type { MemberLoanRow } from '@/types/circulation'

const props = defineProps<{
  loans: MemberLoanRow[]
  memberName?: string
  disabled?: boolean
  /** ID pinjaman hasil scan yang harus dipilih otomatis. */
  focusLoanId?: number | null
}>()

const emit = defineEmits<{ done: [] }>()

const selected = ref<Record<number, boolean>>({})
const days = ref(7)
const reason = ref('')
const submitting = ref(false)
const error = ref<string | null>(null)
const success = ref<{ title: string; dueDate: string | null }[]>([])

const today = new Date()
today.setHours(0, 0, 0, 0)

const isLate = (loan: MemberLoanRow) => {
  if (loan.status === 'overdue') return true
  if (!loan.due_date) return false
  const due = new Date(loan.due_date)
  if (Number.isNaN(due.getTime())) return false
  return due.getTime() < today.getTime()
}

const eligibleLoans = computed(() =>
  props.loans.filter((loan) => loan.status === 'active' || (loan.status === 'overdue' && !isLate(loan)))
)

const rows = computed(() =>
  props.loans.filter((loan) => ['active', 'overdue', 'waiting_return'].includes(loan.status))
)

const selectedLoans = computed(() => rows.value.filter((loan) => selected.value[loan.id]))

const canSubmit = computed(
  () =>
    selectedLoans.value.length > 0 &&
    days.value >= 1 &&
    days.value <= 90 &&
    !submitting.value &&
    !props.disabled
)

const toggle = (loan: MemberLoanRow) => {
  if (isLate(loan)) return
  selected.value[loan.id] = !selected.value[loan.id]
}

/** Pilih otomatis pinjaman hasil scan; yang terlambat tetap tidak bisa dipilih. */
const selectLoan = (id: number | null | undefined) => {
  if (!id) return
  const loan = rows.value.find((row) => row.id === id)
  if (!loan || isLate(loan)) return
  selected.value[loan.id] = true
}

watch(
  () => [props.focusLoanId, props.loans] as const,
  () => selectLoan(props.focusLoanId),
  { immediate: true }
)

const previewDueDate = (loan: MemberLoanRow) => {
  if (!loan.due_date) return '—'
  const base = new Date(loan.due_date)
  if (Number.isNaN(base.getTime())) return '—'
  base.setDate(base.getDate() + days.value)
  return base.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

const submit = async () => {
  if (!canSubmit.value) return
  submitting.value = true
  error.value = null
  success.value = []

  for (const loan of selectedLoans.value) {
    try {
      const response = await borrowingService.extend(loan.id, {
        days: days.value,
        reason: reason.value || undefined,
      })
      const data = response.data as { due_date?: string } | undefined
      success.value.push({
        title: loan.book?.title ?? '—',
        dueDate: data?.due_date ?? previewDueDate(loan),
      })
      selected.value[loan.id] = false
    } catch (err) {
      const detail = err as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }
      const firstError = detail.response?.data?.errors
        ? Object.values(detail.response.data.errors)[0]?.[0]
        : null
      error.value = firstError || detail.response?.data?.message || 'Perpanjangan gagal diproses.'
      break
    }
  }

  submitting.value = false
  emit('done')
}
</script>

<template>
  <div class="space-y-4">
    <div class="rounded-2xl border border-gray-200 bg-white">
      <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
        <p class="text-sm font-semibold text-gray-900">
          Pinjaman{{ memberName ? ` — ${memberName}` : '' }} ({{ rows.length }})
        </p>
        <p class="text-xs text-gray-500">{{ eligibleLoans.length }} dapat diperpanjang</p>
      </div>

      <p v-if="rows.length === 0" class="px-4 py-10 text-center text-sm text-gray-500">
        Tidak ada pinjaman aktif.
      </p>

      <ul v-else class="divide-y divide-gray-100">
        <li v-for="loan in rows" :key="loan.id" class="px-4 py-3">
          <div class="flex items-start gap-3">
            <input
              type="checkbox"
              class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
              :checked="Boolean(selected[loan.id])"
              :disabled="isLate(loan) || submitting || props.disabled"
              @change="toggle(loan)"
            />
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-medium text-gray-900">
                {{ loan.book?.title ?? 'Judul tidak diketahui' }}
              </p>
              <p class="mt-0.5 text-xs text-gray-500">
                <span class="font-mono">{{ loan.book_copy?.copy_code ?? '—' }}</span>
                · jatuh tempo {{ loan.due_date ?? '—' }}
              </p>
              <p v-if="isLate(loan)" class="mt-1 rounded bg-amber-50 px-2 py-1 text-xs text-amber-700">
                Terlambat — kembalikan dulu, perpanjangan tidak tersedia.
              </p>
              <p v-else-if="selected[loan.id]" class="mt-1 text-xs text-emerald-700">
                Jatuh tempo baru: {{ previewDueDate(loan) }}
              </p>
            </div>
          </div>
        </li>
      </ul>
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white p-4">
      <div class="grid gap-3 sm:grid-cols-[140px_1fr]">
        <label class="text-xs text-gray-600">
          Durasi (hari)
          <input
            v-model.number="days"
            type="number"
            min="1"
            max="90"
            class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
            :disabled="submitting"
          />
        </label>
        <label class="text-xs text-gray-600">
          Alasan (opsional)
          <input
            v-model="reason"
            type="text"
            maxlength="200"
            class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
            :disabled="submitting"
            placeholder="mis. permintaan anggota"
          />
        </label>
      </div>

      <button
        type="button"
        class="mt-3 flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-2.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="!canSubmit"
        @click="submit"
      >
        <Loader2 v-if="submitting" class="h-4 w-4 animate-spin" />
        <RotateCcw v-else class="h-4 w-4" />
        {{ submitting ? 'Memproses…' : `Perpanjang (${selectedLoans.length})` }}
      </button>

      <p class="mt-2 text-xs text-gray-500">
        Jatuh tempo dihitung dari tanggal terkini. Bila pengajuan anggota masih menunggu, proses
        dari mode Pengajuan.
      </p>

      <p v-if="error" class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-xs text-red-700">{{ error }}</p>

      <ul v-if="success.length > 0" class="mt-3 space-y-1 rounded-xl bg-emerald-50 px-3 py-2 text-xs text-emerald-900">
        <li v-for="row in success" :key="row.title">
          {{ row.title }} · jatuh tempo baru {{ row.dueDate ?? '—' }}
        </li>
      </ul>
    </div>
  </div>
</template>
