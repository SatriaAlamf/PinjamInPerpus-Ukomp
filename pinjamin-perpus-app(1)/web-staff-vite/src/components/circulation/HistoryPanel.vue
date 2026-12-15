<script setup lang="ts">
/**
 * Mode Riwayat: jejak transaksi sirkulasi (termasuk kode eksemplar dan kanal).
 * Bila anggota sudah dipilih, daftar dibatasi ke anggota tersebut.
 */
import { computed, onMounted, ref, watch } from 'vue'
import { History, Loader2, RefreshCw, Search } from 'lucide-vue-next'
import borrowingService, { type BorrowingFilters } from '@/services/borrowingService'
import type { Borrowing } from '@/types'

const props = defineProps<{ memberId?: number | null }>()

const STATUS_OPTIONS = [
  { value: '', label: 'Semua status' },
  { value: 'active', label: 'Dipinjam' },
  { value: 'overdue', label: 'Terlambat' },
  { value: 'waiting_return', label: 'Menunggu pengembalian' },
  { value: 'returned', label: 'Dikembalikan' },
  { value: 'cancelled', label: 'Dibatalkan' },
]

const SOURCE_OPTIONS = [
  { value: '', label: 'Semua kanal' },
  { value: 'web_staff', label: 'Meja (staff)' },
  { value: 'mobile', label: 'Mobile (anggota)' },
]

const rows = ref<Borrowing[]>([])
const loading = ref(false)
const error = ref<string | null>(null)
const search = ref('')
const status = ref('')
const source = ref<'' | 'web_staff' | 'mobile'>('')
const fromDate = ref('')
const toDate = ref('')
const page = ref(1)
const lastPage = ref(1)
const total = ref(0)
const perPage = 15

const onlyMine = computed(() => Boolean(props.memberId))

/** Baris dapat dibuka untuk melihat keterangan lengkap transaksi. */
const expanded = ref<Record<number, boolean>>({})
const toggleExpand = (id: number) => {
  expanded.value[id] = !expanded.value[id]
}

type RowDetail = Borrowing & {
  days_overdue?: number
  is_overdue?: boolean
  calculated_fine?: number
  notes?: string | null
  requested_copy_code?: string | null
  processed_by?: number | null
}

const detailOf = (row: Borrowing) => row as RowDetail

const load = async () => {
  loading.value = true
  error.value = null
  try {
    const filters: BorrowingFilters = {
      search: search.value.trim() || undefined,
      status: status.value || undefined,
      source: source.value || undefined,
      from_date: fromDate.value || undefined,
      to_date: toDate.value || undefined,
      member_id: props.memberId ?? undefined,
      page: page.value,
      per_page: perPage,
      sort_by: 'created_at',
      sort_order: 'desc',
    }

    const response = await borrowingService.getBorrowings(filters)
    rows.value = response.data ?? []
    lastPage.value = response.pagination?.last_page ?? 1
    total.value = response.pagination?.total ?? rows.value.length
  } catch {
    error.value = 'Gagal memuat riwayat transaksi.'
  } finally {
    loading.value = false
  }
}

let debounce: ReturnType<typeof setTimeout> | null = null
watch(search, () => {
  if (debounce) clearTimeout(debounce)
  debounce = setTimeout(() => {
    page.value = 1
    void load()
  }, 300)
})

watch([status, source, fromDate, toDate], () => {
  page.value = 1
  void load()
})

watch(
  () => props.memberId,
  () => {
    page.value = 1
    void load()
  }
)

const statusLabel = (value?: string) => {
  switch (value) {
    case 'active':
      return 'Dipinjam'
    case 'overdue':
      return 'Terlambat'
    case 'waiting_return':
      return 'Menunggu kembali'
    case 'returned':
      return 'Dikembalikan'
    case 'cancelled':
      return 'Dibatalkan'
    case 'pending':
      return 'Menunggu persetujuan'
    default:
      return value ?? '—'
  }
}

const statusClass = (value?: string) => {
  switch (value) {
    case 'active':
      return 'bg-blue-50 text-blue-700'
    case 'overdue':
      return 'bg-red-50 text-red-700'
    case 'waiting_return':
      return 'bg-amber-50 text-amber-700'
    case 'returned':
      return 'bg-emerald-50 text-emerald-700'
    default:
      return 'bg-gray-100 text-gray-600'
  }
}

const sourceLabel = (value?: string | null) => {
  if (value === 'mobile') return 'Mobile'
  if (value === 'web_staff') return 'Meja'
  if (value === 'system') return 'Sistem'
  return '—'
}

const formatDate = (value?: string | null) => {
  if (!value) return '—'
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return value
  return parsed.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

const prev = () => {
  if (page.value > 1) {
    page.value -= 1
    void load()
  }
}

const next = () => {
  if (page.value < lastPage.value) {
    page.value += 1
    void load()
  }
}

onMounted(load)
</script>

<template>
  <div class="space-y-4">
    <div class="rounded-2xl border border-gray-200 bg-white p-4">
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <label class="text-xs text-gray-600 lg:col-span-2">
          Cari anggota / judul / ISBN / kode eksemplar
          <span class="relative mt-1 block">
            <Search class="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-gray-400" />
            <input
              v-model="search"
              type="search"
              class="w-full rounded-lg border border-gray-200 py-1.5 pl-8 pr-2 text-sm"
              placeholder="Nama, nomor anggota, judul, ISBN, atau PIP-EX-…"
            />
          </span>
        </label>

        <label class="text-xs text-gray-600">
          Status
          <select v-model="status" class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm">
            <option v-for="option in STATUS_OPTIONS" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
        </label>

        <label class="text-xs text-gray-600">
          Kanal
          <select v-model="source" class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm">
            <option v-for="option in SOURCE_OPTIONS" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
        </label>

        <div class="grid grid-cols-2 gap-2">
          <label class="text-xs text-gray-600">
            Dari
            <input v-model="fromDate" type="date" class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm" />
          </label>
          <label class="text-xs text-gray-600">
            Sampai
            <input v-model="toDate" type="date" class="mt-1 w-full rounded-lg border border-gray-200 px-2 py-1.5 text-sm" />
          </label>
        </div>
      </div>

      <div class="mt-3 flex items-center justify-between">
        <p class="text-xs text-gray-500">
          {{ total }} transaksi{{ onlyMine ? ' untuk anggota ini' : '' }}
        </p>
        <button
          type="button"
          class="inline-flex items-center gap-1 rounded-lg border border-gray-200 px-2 py-1 text-xs text-gray-600 hover:bg-gray-50"
          :disabled="loading"
          @click="load"
        >
          <RefreshCw class="h-3.5 w-3.5" :class="{ 'animate-spin': loading }" />
          Muat ulang
        </button>
      </div>
    </div>

    <p v-if="error" class="rounded-xl bg-red-50 px-3 py-2 text-sm text-red-700">{{ error }}</p>

    <div class="rounded-2xl border border-gray-200 bg-white">
      <p v-if="loading" class="flex items-center gap-2 px-4 py-8 text-sm text-gray-500">
        <Loader2 class="h-4 w-4 animate-spin" /> Memuat riwayat...
      </p>

      <div v-else-if="rows.length === 0" class="px-4 py-12 text-center">
        <History class="mx-auto h-6 w-6 text-gray-400" />
        <p class="mt-2 text-sm text-gray-600">Belum ada transaksi sesuai filter.</p>
      </div>

      <div v-else class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-100 text-sm">
          <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
            <tr>
              <th class="px-4 py-2 text-left font-medium">Tanggal</th>
              <th class="px-4 py-2 text-left font-medium">Anggota</th>
              <th class="px-4 py-2 text-left font-medium">Buku</th>
              <th class="px-4 py-2 text-left font-medium">Eksemplar</th>
              <th class="px-4 py-2 text-left font-medium">Kanal</th>
              <th class="px-4 py-2 text-left font-medium">Jatuh tempo</th>
              <th class="px-4 py-2 text-left font-medium">Status</th>
              <th class="px-4 py-2 text-left font-medium">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <template v-for="row in rows" :key="row.id">
              <tr class="hover:bg-gray-50">
                <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ formatDate(row.borrow_date) }}</td>
                <td class="px-4 py-2">
                  <p class="font-medium text-gray-900">{{ row.member?.name ?? '—' }}</p>
                  <p class="text-xs text-gray-500">{{ row.member?.member_id ?? '—' }}</p>
                </td>
                <td class="max-w-[240px] truncate px-4 py-2 text-gray-700">{{ row.book?.title ?? '—' }}</td>
                <td class="whitespace-nowrap px-4 py-2 font-mono text-xs text-gray-600">
                  {{ row.book_copy?.copy_code ?? row.requested_copy_code ?? '—' }}
                </td>
                <td class="whitespace-nowrap px-4 py-2 text-xs text-gray-600">{{ sourceLabel(row.source) }}</td>
                <td class="whitespace-nowrap px-4 py-2 text-gray-600">{{ formatDate(row.due_date) }}</td>
                <td class="whitespace-nowrap px-4 py-2">
                  <span :class="['rounded-full px-2 py-0.5 text-xs font-medium', statusClass(row.status)]">
                    {{ statusLabel(row.status) }}
                  </span>
                </td>
                <td class="whitespace-nowrap px-4 py-2">
                  <button
                    type="button"
                    class="rounded-lg border border-gray-200 px-2 py-0.5 text-xs text-gray-600 hover:bg-gray-100"
                    @click="toggleExpand(row.id)"
                  >
                    {{ expanded[row.id] ? 'Tutup' : 'Detail' }}
                  </button>
                </td>
              </tr>

              <tr v-if="expanded[row.id]" class="bg-gray-50">
                <td colspan="8" class="px-4 py-3">
                  <div class="grid gap-x-6 gap-y-1 text-xs text-gray-700 sm:grid-cols-2 lg:grid-cols-4">
                    <p>
                      <span class="text-gray-500">Dipinjam:</span>
                      {{ formatDate(detailOf(row).borrow_date) }}
                    </p>
                    <p>
                      <span class="text-gray-500">Dikembalikan:</span>
                      {{ formatDate(detailOf(row).return_date) }}
                    </p>
                    <p>
                      <span class="text-gray-500">Keterlambatan:</span>
                      {{ Number(detailOf(row).days_overdue ?? 0) }} hari
                    </p>
                    <p>
                      <span class="text-gray-500">Denda:</span>
                      Rp
                      {{ Number(detailOf(row).fine ?? detailOf(row).calculated_fine ?? 0).toLocaleString('id-ID') }}
                    </p>
                    <p class="sm:col-span-2">
                      <span class="text-gray-500">Buku:</span>
                      {{ row.book?.title ?? '—' }}
                      <span v-if="row.book?.author"> — {{ row.book.author }}</span>
                      <span v-if="row.book?.isbn" class="text-gray-500"> · ISBN {{ row.book.isbn }}</span>
                    </p>
                    <p>
                      <span class="text-gray-500">Kode eksemplar:</span>
                      <span class="font-mono">{{ row.book_copy?.copy_code ?? row.requested_copy_code ?? '—' }}</span>
                    </p>
                    <p>
                      <span class="text-gray-500">Catatan:</span>
                      {{ detailOf(row).notes || '—' }}
                    </p>
                  </div>
                </td>
              </tr>
            </template>
          </tbody>
        </table>
      </div>

      <div v-if="!loading && rows.length > 0" class="flex items-center justify-between border-t border-gray-100 px-4 py-2">
        <button
          type="button"
          class="rounded-lg border border-gray-200 px-3 py-1 text-xs text-gray-600 disabled:opacity-40"
          :disabled="page <= 1"
          @click="prev"
        >
          Sebelumnya
        </button>
        <p class="text-xs text-gray-500">Halaman {{ page }} dari {{ lastPage }}</p>
        <button
          type="button"
          class="rounded-lg border border-gray-200 px-3 py-1 text-xs text-gray-600 disabled:opacity-40"
          :disabled="page >= lastPage"
          @click="next"
        >
          Berikutnya
        </button>
      </div>
    </div>
  </div>
</template>
