<script setup lang="ts">
/**
 * Mode Pengembalian: check-in berbasis eksemplar.
 *
 * Memakai `POST /borrowings/{id}/checkin` (outcome + kondisi + foto bukti).
 * Jalur lama `/return` sengaja tidak dipakai agar tidak ada dua definisi hasil.
 * Pemindaian QR eksemplar dilakukan di halaman Sirkulasi (`handleLoanScan`)
 * karena petugas boleh memindai eksemplar tanpa mencari anggota lebih dulu;
 * hasilnya datang sebagai prop `focusLoanId` untuk dipilih otomatis di sini.
 */
import { computed, ref, watch } from 'vue'
import { Camera, Loader2, Undo2 } from 'lucide-vue-next'
import borrowingService from '@/services/borrowingService'
import copyService from '@/services/copyService'
import type { MemberLoanRow } from '@/types/circulation'
import type { CheckinResult } from '@/services/borrowingService'

const props = defineProps<{
  loans: MemberLoanRow[]
  memberName?: string
  canUploadEvidence: boolean
  disabled?: boolean
  /** ID pinjaman hasil scan yang harus dipilih otomatis. */
  focusLoanId?: number | null
}>()

const emit = defineEmits<{ done: [] }>()

const OUTCOMES = [
  { value: 'returned_good', label: 'Kembali baik' },
  { value: 'returned_damaged', label: 'Kembali rusak' },
  { value: 'lost', label: 'Hilang' },
] as const

const CONDITIONS = [
  { value: 'excellent', label: 'Sangat baik' },
  { value: 'good', label: 'Baik' },
  { value: 'fair', label: 'Cukup' },
  { value: 'poor', label: 'Kurang' },
  { value: 'damaged', label: 'Rusak' },
] as const

type Outcome = (typeof OUTCOMES)[number]['value']
type Condition = (typeof CONDITIONS)[number]['value']

interface RowState {
  selected: boolean
  outcome: Outcome
  condition: Condition
  photos: string[]
  uploading: boolean
  error: string | null
}

const rows = ref<Record<number, RowState>>({})
const submitting = ref(false)
const submitError = ref<string | null>(null)
const receipt = ref<{ title: string; copy: string; fine: number; maintenance: boolean }[]>([])

const ensureRow = (id: number): RowState => {
  if (!rows.value[id]) {
    rows.value[id] = {
      selected: false,
      outcome: 'returned_good',
      condition: 'good',
      photos: [],
      uploading: false,
      error: null,
    }
  }
  return rows.value[id]
}

const selectableLoans = computed(() =>
  props.loans.filter((loan) => ['active', 'overdue', 'waiting_return'].includes(loan.status))
)

const selectedLoans = computed(() =>
  selectableLoans.value.filter((loan) => ensureRow(loan.id).selected)
)

const canSubmit = computed(
  () => selectedLoans.value.length > 0 && !submitting.value && !props.disabled
)

const copyCodeOf = (loan: MemberLoanRow) => loan.book_copy?.copy_code ?? null

/** Pilih otomatis pinjaman hasil scan (dikirim halaman Sirkulasi). */
const selectLoan = (id: number | null | undefined) => {
  if (!id) return
  const match = selectableLoans.value.find((loan) => loan.id === id)
  if (!match) return
  ensureRow(match.id).selected = true
}

watch(
  () => [props.focusLoanId, props.loans] as const,
  () => selectLoan(props.focusLoanId),
  { immediate: true }
)

const toggle = (loan: MemberLoanRow) => {
  const row = ensureRow(loan.id)
  row.selected = !row.selected
}

const onOutcomeChange = (loan: MemberLoanRow, outcome: Outcome) => {
  const row = ensureRow(loan.id)
  row.outcome = outcome
  if (outcome === 'lost') row.condition = 'damaged'
}

const onFileSelected = async (loan: MemberLoanRow, event: Event) => {
  const input = event.target as HTMLInputElement
  const file = input.files?.[0]
  if (!file) return
  const row = ensureRow(loan.id)
  row.uploading = true
  row.error = null
  try {
    const response = await copyService.uploadEvidence(file)
    const path = (response.data as { path?: string } | undefined)?.path
    if (path) row.photos.push(path)
  } catch {
    row.error = 'Gagal mengunggah bukti foto.'
  } finally {
    row.uploading = false
    input.value = ''
  }
}

const submit = async () => {
  if (!canSubmit.value) return
  submitting.value = true
  submitError.value = null
  receipt.value = []

  for (const loan of selectedLoans.value) {
    const row = ensureRow(loan.id)
    row.error = null
    // Blueprint v1.0 §9.3: setiap check-in membawa kunci idempotensi
    // sendiri agar klik ganda/retry tidak memproses dua kali.
    const idempotencyKey = crypto.randomUUID()
    try {
      const response = await borrowingService.checkin(
        loan.id,
        {
          outcome: row.outcome,
          condition: row.condition,
          photos: row.photos,
        },
        idempotencyKey
      )
      const data = response.data as CheckinResult | undefined
      receipt.value.push({
        title: data?.borrowing?.book?.title ?? loan.book?.title ?? '—',
        copy: data?.copy?.copy_code ?? copyCodeOf(loan) ?? '—',
        fine: Number(data?.fine ?? 0),
        maintenance: Boolean(data?.maintenance_case)
      })
      row.selected = false
      row.photos = []
    } catch (error) {
      const detail = error as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }
      const firstError = detail.response?.data?.errors
        ? Object.values(detail.response.data.errors)[0]?.[0]
        : null
      row.error = firstError || detail.response?.data?.message || 'Check-in gagal diproses.'
      submitError.value = row.error
      break
    }
  }

  submitting.value = false
  emit('done')
}

const totalFine = computed(() => receipt.value.reduce((sum, row) => sum + row.fine, 0))

// Dipakai halaman Sirkulasi untuk memilih pinjaman hasil scan.
defineExpose({ selectLoan })
</script>

<template>
  <div class="space-y-4">
    <div class="rounded-2xl border border-gray-200 bg-white">
      <div class="flex items-center justify-between border-b border-gray-100 px-4 py-3">
        <p class="text-sm font-semibold text-gray-900">
          Pinjaman aktif{{ memberName ? ` — ${memberName}` : '' }} ({{ selectableLoans.length }})
        </p>
        <p class="text-xs text-gray-500">Pilih eksemplar yang diterima</p>
      </div>

      <p v-if="selectableLoans.length === 0" class="px-4 py-10 text-center text-sm text-gray-500">
        Tidak ada pinjaman aktif untuk anggota ini.
      </p>

      <ul v-else class="divide-y divide-gray-100">
        <li v-for="loan in selectableLoans" :key="loan.id" class="px-4 py-3">
          <div class="flex items-start gap-3">
            <input
              type="checkbox"
              class="mt-1 h-4 w-4 rounded border-gray-300 text-emerald-600 focus:ring-emerald-500"
              :checked="ensureRow(loan.id).selected"
              :disabled="submitting || props.disabled"
              @change="toggle(loan)"
            />
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-medium text-gray-900">
                {{ loan.book?.title ?? 'Judul tidak diketahui' }}
              </p>
              <p class="mt-0.5 text-xs text-gray-500">
                <span class="font-mono">{{ copyCodeOf(loan) ?? 'eksemplar tidak tercatat' }}</span>
                · jatuh tempo {{ loan.due_date ?? '—' }}
                <span
                  v-if="loan.status === 'overdue'"
                  class="ml-1 rounded bg-amber-50 px-1.5 py-0.5 text-amber-700"
                >
                  terlambat
                </span>
                <span
                  v-else-if="loan.status === 'waiting_return'"
                  class="ml-1 rounded bg-blue-50 px-1.5 py-0.5 text-blue-700"
                >
                  menunggu konfirmasi
                </span>
              </p>

              <div v-if="ensureRow(loan.id).selected" class="mt-3 grid gap-3 sm:grid-cols-2">
                <label class="text-xs text-gray-600">
                  Hasil pengembalian
                  <select
                    class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
                    :value="ensureRow(loan.id).outcome"
                    :disabled="submitting"
                    @change="onOutcomeChange(loan, ($event.target as HTMLSelectElement).value as Outcome)"
                  >
                    <option v-for="option in OUTCOMES" :key="option.value" :value="option.value">
                      {{ option.label }}
                    </option>
                  </select>
                </label>

                <label class="text-xs text-gray-600">
                  Kondisi akhir
                  <select
                    v-model="ensureRow(loan.id).condition"
                    class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
                    :disabled="submitting || ensureRow(loan.id).outcome === 'lost'"
                  >
                    <option v-for="option in CONDITIONS" :key="option.value" :value="option.value">
                      {{ option.label }}
                    </option>
                  </select>
                </label>

                <div v-if="canUploadEvidence" class="sm:col-span-2">
                  <label
                    class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-600 hover:bg-gray-50"
                  >
                    <Camera class="h-4 w-4" />
                    {{ ensureRow(loan.id).uploading ? 'Mengunggah…' : 'Tambah bukti foto' }}
                    <input
                      type="file"
                      accept="image/jpeg,image/png,image/webp"
                      class="hidden"
                      :disabled="submitting || ensureRow(loan.id).uploading"
                      @change="onFileSelected(loan, $event)"
                    />
                  </label>
                  <span class="ml-2 text-xs text-gray-500">
                    opsional · {{ ensureRow(loan.id).photos.length }} dari 5 foto
                  </span>
                </div>
              </div>

              <p v-if="ensureRow(loan.id).error" class="mt-2 text-xs text-red-600">
                {{ ensureRow(loan.id).error }}
              </p>
            </div>
          </div>
        </li>
      </ul>
    </div>

    <div class="rounded-2xl border border-gray-200 bg-white p-4">
      <button
        type="button"
        class="flex w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 py-2.5 text-sm font-medium text-white hover:bg-emerald-700 disabled:cursor-not-allowed disabled:opacity-50"
        :disabled="!canSubmit"
        @click="submit"
      >
        <Loader2 v-if="submitting" class="h-4 w-4 animate-spin" />
        <Undo2 v-else class="h-4 w-4" />
        {{ submitting ? 'Memproses…' : `Terima pengembalian (${selectedLoans.length})` }}
      </button>
      <p class="mt-2 text-xs text-gray-500">
        Pengembalian dicatat per eksemplar; denda dihitung otomatis saat tersimpan.
      </p>

      <p v-if="submitError" class="mt-3 rounded-xl bg-red-50 px-3 py-2 text-xs text-red-700">
        {{ submitError }}
      </p>

      <div v-if="receipt.length > 0" class="mt-4 rounded-xl bg-emerald-50 px-3 py-2" aria-live="polite">
        <p class="text-xs font-semibold text-emerald-800">Pengembalian tersimpan</p>
        <ul class="mt-1 space-y-1 text-xs text-emerald-900">
          <li v-for="row in receipt" :key="row.copy">
            <span class="font-mono">{{ row.copy }}</span> · {{ row.title }}
            <span v-if="row.fine > 0"> · denda Rp {{ row.fine.toLocaleString('id-ID') }}</span>
            <span
              v-if="row.maintenance"
              class="ml-1 rounded bg-amber-100 px-1.5 py-0.5 text-amber-800"
              title="Kasus pemeliharaan otomatis dibuat, menunggu pemeriksaan"
            >
              kasus pemeliharaan dibuat
            </span>
          </li>
        </ul>
        <p class="mt-1 text-xs text-emerald-900">
          Total denda: Rp {{ totalFine.toLocaleString('id-ID') }}
        </p>
      </div>
    </div>
  </div>
</template>
