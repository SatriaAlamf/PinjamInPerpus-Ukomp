<script setup lang="ts">
/**
 * Inbox pengajuan terpadu: peminjaman, pengembalian, perpanjangan.
 * Persetujuan pendaftaran anggota TIDAK di sini (dipindah ke Manajemen Member).
 */
import { computed, onMounted, ref } from 'vue'
import { Check, ClipboardList, Loader2, RefreshCw, X } from 'lucide-vue-next'
import confirmationService from '@/services/confirmationService'
import { useBadgeStore } from '@/stores/badge'
import { useAuthStore } from '@/stores/auth'
import type { Borrowing, ExtensionRequest, Member } from '@/types'

type Kind = 'borrow' | 'return' | 'renewal'

interface Row {
  kind: Kind
  id: number
  memberName: string
  memberNumber: string
  bookTitle: string
  copyCode: string | null
  dueDate: string | null
  raw: Borrowing | ExtensionRequest
}

const CONDITIONS = [
  { value: 'good', label: 'Baik' },
  { value: 'fair', label: 'Cukup' },
  { value: 'poor', label: 'Kurang' },
  { value: 'damaged', label: 'Rusak' },
] as const

const badgeStore = useBadgeStore()
const authStore = useAuthStore()

const rows = ref<Row[]>([])
const registrations = ref<Member[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const kindFilter = ref<'all' | Kind>('all')
const search = ref('')

const actingId = ref<string | null>(null)
const rejectTarget = ref<{ kind: Kind; id: number } | null>(null)
const rejectReason = ref('')
const condition = ref<Record<string, string>>({})

const canApproveBorrow = computed(() => authStore.hasPermission('borrowings.approve'))
const canRejectBorrow = computed(() => authStore.hasPermission('borrowings.reject'))
const canApproveReturn = computed(() => authStore.hasPermission('borrowings.return.approve'))
const canApproveRenewal = computed(() => authStore.hasPermission('extensions.approve'))

const key = (kind: Kind, id: number) => `${kind}-${id}`

const mapBorrowing = (kind: Kind, item: Borrowing): Row => ({
  kind,
  id: item.id,
  memberName: item.member?.name ?? '—',
  memberNumber: item.member?.member_id ?? '—',
  bookTitle: item.book?.title ?? '—',
  copyCode: item.book_copy?.copy_code ?? item.requested_copy_code ?? null,
  dueDate: item.due_date ?? null,
  raw: item,
})

const load = async () => {
  loading.value = true
  error.value = null
  try {
    const response = await confirmationService.getAllConfirmations()
    const data = response.data
    registrations.value = data?.registrations ?? []
    rows.value = [
      ...(data?.borrowings ?? []).map((item) => mapBorrowing('borrow', item)),
      ...(data?.returns ?? []).map((item) => mapBorrowing('return', item)),
      ...(data?.extensions ?? []).map((item) => {
        const borrowing = (item as unknown as { borrowing?: Borrowing }).borrowing
        return {
          kind: 'renewal' as Kind,
          id: item.id,
          memberName: borrowing?.member?.name ?? '—',
          memberNumber: borrowing?.member?.member_id ?? '—',
          bookTitle: borrowing?.book?.title ?? '—',
          copyCode: borrowing?.book_copy?.copy_code ?? null,
          dueDate: item.current_due_date ?? null,
          raw: item,
        }
      }),
    ]
  } catch {
    error.value = 'Gagal memuat pengajuan. Periksa koneksi lalu coba lagi.'
  } finally {
    loading.value = false
  }
}

const filtered = computed(() => {
  const term = search.value.trim().toLowerCase()
  return rows.value.filter((row) => {
    if (kindFilter.value !== 'all' && row.kind !== kindFilter.value) return false
    if (!term) return true
    return (
      row.memberName.toLowerCase().includes(term) ||
      row.memberNumber.toLowerCase().includes(term) ||
      row.bookTitle.toLowerCase().includes(term) ||
      (row.copyCode ?? '').toLowerCase().includes(term)
    )
  })
})

const counts = computed(() => ({
  borrow: rows.value.filter((row) => row.kind === 'borrow').length,
  return: rows.value.filter((row) => row.kind === 'return').length,
  renewal: rows.value.filter((row) => row.kind === 'renewal').length,
}))

const kindLabel = (kind: Kind) =>
  kind === 'borrow' ? 'Peminjaman' : kind === 'return' ? 'Pengembalian' : 'Perpanjangan'

const approve = async (row: Row) => {
  actingId.value = key(row.kind, row.id)
  error.value = null
  try {
    if (row.kind === 'borrow') {
      await confirmationService.confirmBorrowing(row.id, {
        book_condition: condition.value[key(row.kind, row.id)] ?? 'good',
      })
    } else if (row.kind === 'return') {
      await confirmationService.confirmReturn(row.id, {
        book_condition: condition.value[key(row.kind, row.id)] ?? 'good',
      })
    } else {
      await confirmationService.approveExtension(row.id)
    }
    await Promise.all([load(), badgeStore.fetchConfirmationCount()])
  } catch (err) {
    error.value = extractError(err)
  } finally {
    actingId.value = null
  }
}

const openReject = (row: Row) => {
  rejectTarget.value = { kind: row.kind, id: row.id }
  rejectReason.value = ''
}

const submitReject = async () => {
  const target = rejectTarget.value
  if (!target || rejectReason.value.trim().length < 3) return
  actingId.value = key(target.kind, target.id)
  try {
    if (target.kind === 'borrow') {
      await confirmationService.rejectBorrowing(target.id, { reason: rejectReason.value.trim() })
    } else if (target.kind === 'return') {
      await confirmationService.rejectReturn(target.id, { reason: rejectReason.value.trim() })
    } else {
      await confirmationService.rejectExtension(target.id, { reason: rejectReason.value.trim() })
    }
    rejectTarget.value = null
    rejectReason.value = ''
    await Promise.all([load(), badgeStore.fetchConfirmationCount()])
  } catch (err) {
    error.value = extractError(err)
  } finally {
    actingId.value = null
  }
}

const extractError = (err: unknown): string => {
  const detail = err as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }
  const first = detail.response?.data?.errors
    ? Object.values(detail.response.data.errors)[0]?.[0]
    : null
  return first || detail.response?.data?.message || 'Tindakan gagal diproses.'
}

const canAct = (row: Row) => {
  if (row.kind === 'borrow') return canApproveBorrow.value || canRejectBorrow.value
  if (row.kind === 'return') return canApproveReturn.value
  return canApproveRenewal.value
}

onMounted(load)
</script>

<template>
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap gap-2">
        <button
          v-for="tab in [
            { key: 'all', label: 'Semua', count: rows.length },
            { key: 'borrow', label: 'Peminjaman', count: counts.borrow },
            { key: 'return', label: 'Pengembalian', count: counts.return },
            { key: 'renewal', label: 'Perpanjangan', count: counts.renewal },
          ]"
          :key="tab.key"
          type="button"
          :class="[
            'rounded-xl border px-3 py-1.5 text-sm',
            kindFilter === tab.key
              ? 'border-emerald-300 bg-emerald-50 font-medium text-emerald-800'
              : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50',
          ]"
          @click="kindFilter = tab.key as 'all' | Kind"
        >
          {{ tab.label }} ({{ tab.count }})
        </button>
      </div>

      <div class="flex items-center gap-2">
        <input
          v-model="search"
          type="search"
          placeholder="Cari anggota / judul / kode..."
          class="rounded-xl border border-gray-200 px-3 py-1.5 text-sm"
        />
        <button
          type="button"
          class="rounded-lg border border-gray-200 p-2 text-gray-600 hover:bg-gray-50"
          aria-label="Muat ulang"
          @click="load"
        >
          <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': loading }" />
        </button>
      </div>
    </div>

    <p v-if="loading" class="flex items-center gap-2 text-sm text-gray-500">
      <Loader2 class="h-4 w-4 animate-spin" /> Memuat pengajuan...
    </p>
    <p v-else-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

    <div v-else-if="filtered.length === 0" class="rounded-2xl border border-gray-200 bg-white py-14 text-center">
      <ClipboardList class="mx-auto h-6 w-6 text-gray-400" />
      <p class="mt-2 text-sm text-gray-600">Tidak ada pengajuan menunggu.</p>
      <p class="mt-1 text-xs text-gray-500">
        Pengajuan anggota dari aplikasi mobile akan muncul di sini.
      </p>
    </div>

    <ul v-else class="space-y-2">
      <li
        v-for="row in filtered"
        :key="key(row.kind, row.id)"
        class="rounded-2xl border border-gray-200 bg-white p-4"
      >
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
          <div class="min-w-0">
            <p class="flex flex-wrap items-center gap-2 text-sm">
              <span class="rounded-full bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700">
                {{ kindLabel(row.kind) }}
              </span>
              <span class="font-medium text-gray-900">{{ row.memberName }}</span>
              <span class="text-xs text-gray-500">{{ row.memberNumber }}</span>
            </p>
            <p class="mt-1 truncate text-sm text-gray-700">{{ row.bookTitle }}</p>
            <p class="mt-0.5 text-xs text-gray-500">
              <span v-if="row.copyCode" class="font-mono">{{ row.copyCode }}</span>
              <span v-if="row.dueDate"> · jatuh tempo {{ row.dueDate }}</span>
            </p>

            <div v-if="rejectTarget?.kind === row.kind && rejectTarget?.id === row.id" class="mt-2">
              <textarea
                v-model="rejectReason"
                rows="2"
                maxlength="200"
                placeholder="Alasan penolakan (wajib, min. 3 karakter)"
                class="w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm"
              />
              <div class="mt-1 flex gap-2">
                <button
                  type="button"
                  class="rounded-lg bg-red-600 px-3 py-1.5 text-xs font-medium text-white disabled:opacity-50"
                  :disabled="rejectReason.trim().length < 3 || Boolean(actingId)"
                  @click="submitReject"
                >
                  Kirim penolakan
                </button>
                <button
                  type="button"
                  class="rounded-lg border border-gray-200 px-3 py-1.5 text-xs text-gray-600"
                  @click="rejectTarget = null"
                >
                  Batal
                </button>
              </div>
            </div>
          </div>

          <div v-if="canAct(row)" class="flex shrink-0 flex-wrap items-start gap-2">
            <select
              v-if="row.kind !== 'renewal'"
              v-model="condition[key(row.kind, row.id)]"
              class="rounded-lg border border-gray-200 px-2 py-1.5 text-xs"
            >
              <option :value="undefined">Kondisi…</option>
              <option v-for="option in CONDITIONS" :key="option.value" :value="option.value">
                {{ option.label }}
              </option>
            </select>
            <button
              type="button"
              class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-emerald-700 disabled:opacity-50"
              :disabled="Boolean(actingId)"
              @click="approve(row)"
            >
              <Loader2 v-if="actingId === key(row.kind, row.id)" class="h-3.5 w-3.5 animate-spin" />
              <Check v-else class="h-3.5 w-3.5" />
              Setujui
            </button>
            <button
              type="button"
              class="inline-flex items-center gap-1 rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-600 hover:bg-red-50 disabled:opacity-50"
              :disabled="Boolean(actingId)"
              @click="openReject(row)"
            >
              <X class="h-3.5 w-3.5" />
              Tolak
            </button>
          </div>
          <p v-else class="shrink-0 text-xs text-gray-500">Butuh izin untuk memproses</p>
        </div>
      </li>
    </ul>

    <p v-if="registrations.length > 0" class="text-xs text-gray-500">
      {{ registrations.length }} pengajuan pendaftaran anggota diproses dari
      <span class="font-medium">Manajemen Member</span>.
    </p>
  </div>
</template>
