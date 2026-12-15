<script setup lang="ts">
/**
 * Kartu identitas peminjam hasil pindaian eksemplar di meja sirkulasi.
 *
 * Seluruh isi berasal dari `POST /borrowings/lookup-copy` — pinjaman aktif +
 * anggota + buku + eksemplar — sehingga petugas melihat keterangan lengkap
 * "eksemplar ini dipinjam oleh siapa" sebelum memproses kembali/perpanjang.
 */
import { computed } from 'vue'
import { BookOpen, CalendarClock, IdCard, MapPin, Phone, RotateCcw, Undo2 } from 'lucide-vue-next'
import type { CopyLoanLookup } from '@/services/borrowingService'

const props = defineProps<{
  data: CopyLoanLookup
  mode: 'return' | 'renew'
}>()

const emit = defineEmits<{ clear: [] }>()

const borrowing = computed(() => props.data.borrowing)
const member = computed(() => props.data.member)
const copy = computed(() => props.data.copy)
const book = computed(() => props.data.book)

const formatDate = (value?: string | null) => {
  if (!value) return '—'
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return value
  return parsed.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

const statusLabel = (value?: string | null) => {
  switch (value) {
    case 'active':
      return 'Sedang dipinjam'
    case 'overdue':
      return 'Terlambat'
    case 'waiting_return':
      return 'Menunggu konfirmasi kembali'
    default:
      return value ?? '—'
  }
}

const statusClass = computed(() => {
  switch (borrowing.value?.status as string | undefined) {
    case 'overdue':
      return 'bg-red-50 text-red-700'
    case 'waiting_return':
      return 'bg-amber-50 text-amber-700'
    default:
      return 'bg-blue-50 text-blue-700'
  }
})

const daysOverdue = computed(() => Number(borrowing.value?.days_overdue ?? 0))
const fine = computed(() =>
  Number(borrowing.value?.calculated_fine ?? borrowing.value?.fine ?? 0)
)
const isBlockedByFine = computed(() => Boolean(member.value?.is_blocked_by_fine))
</script>

<template>
  <div class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50/50 p-3">
    <div class="flex flex-wrap items-start justify-between gap-2">
      <div class="min-w-0">
        <p class="text-[11px] font-semibold uppercase tracking-wide text-emerald-700">
          Eksemplar ini dipinjam oleh
        </p>
        <p class="mt-0.5 truncate text-sm font-bold text-gray-900">
          {{ member?.name ?? 'Anggota tidak diketahui' }}
        </p>
        <p class="text-xs text-gray-600">
          <span class="font-mono">{{ member?.member_id ?? '—' }}</span>
          <span v-if="member?.membership_type?.name"> · {{ member.membership_type.name }}</span>
          <span v-if="member?.status"> · status {{ member.status }}</span>
        </p>
      </div>
      <span :class="['rounded-full px-2 py-0.5 text-xs font-medium', statusClass]">
        {{ statusLabel(borrowing?.status) }}
      </span>
    </div>

    <dl class="mt-2 grid gap-x-4 gap-y-1 text-xs text-gray-700 sm:grid-cols-2">
      <div class="flex items-center gap-1.5">
        <IdCard class="h-3.5 w-3.5 text-gray-400" />
        <span class="font-mono">{{ copy?.copy_code ?? borrowing?.requested_copy_code ?? '—' }}</span>
        <span v-if="copy?.condition" class="text-gray-500">· kondisi {{ copy.condition }}</span>
      </div>
      <div class="flex items-center gap-1.5">
        <BookOpen class="h-3.5 w-3.5 text-gray-400" />
        <span class="truncate">{{ book?.title ?? 'Judul tidak diketahui' }}</span>
      </div>
      <div class="flex items-center gap-1.5">
        <Phone class="h-3.5 w-3.5 text-gray-400" />
        <span>{{ member?.phone || member?.email || 'kontak tidak tersedia' }}</span>
      </div>
      <div class="flex items-center gap-1.5">
        <MapPin class="h-3.5 w-3.5 text-gray-400" />
        <span>{{ copy?.location?.name ?? copy?.location?.code ?? 'lokasi tidak tercatat' }}</span>
      </div>
      <div class="flex items-center gap-1.5">
        <CalendarClock class="h-3.5 w-3.5 text-gray-400" />
        <span>
          Dipinjam {{ formatDate(borrowing?.borrow_date) }} · jatuh tempo
          {{ formatDate(borrowing?.due_date) }}
        </span>
      </div>
      <div class="flex items-center gap-1.5">
        <component :is="mode === 'renew' ? RotateCcw : Undo2" class="h-3.5 w-3.5 text-gray-400" />
        <span v-if="daysOverdue > 0" class="font-medium text-red-700">
          Terlambat {{ daysOverdue }} hari · denda berjalan Rp
          {{ fine.toLocaleString('id-ID') }}
        </span>
        <span v-else-if="fine > 0" class="font-medium text-amber-700">
          Denda tercatat Rp {{ fine.toLocaleString('id-ID') }}
        </span>
        <span v-else class="text-gray-600">Tidak ada denda berjalan</span>
      </div>
    </dl>

    <p v-if="isBlockedByFine" class="mt-2 rounded-lg bg-red-50 px-2 py-1 text-xs text-red-700">
      Anggota diblokir karena denda belum dibayar — pengembalian tetap bisa diterima.
    </p>

    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
      <p class="text-xs text-gray-600">
        Pinjaman sudah dipilih di daftar bawah. Periksa kondisi fisik lalu konfirmasi.
      </p>
      <button
        type="button"
        class="rounded-lg border border-gray-200 bg-white px-2.5 py-1 text-xs text-gray-700 hover:bg-gray-50"
        @click="emit('clear')"
      >
        Bersihkan hasil scan
      </button>
    </div>
  </div>
</template>
