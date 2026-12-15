<script setup lang="ts">
/**
 * Sirkulasi — Unified Circulation Workspace.
 *
 * W1: kerangka + mode selector.
 * W2: mode Peminjaman berbasis eksemplar (scan copy_code + checkout batch).
 * W3 (berikutnya): pengembalian, perpanjangan, pengajuan, riwayat.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { BookPlus, ClipboardList, History, RotateCcw, Undo2 } from 'lucide-vue-next'
import { BaseCard } from '@/components/common'
import MemberSearchPanel from '@/components/circulation/MemberSearchPanel.vue'
import MemberContextBar from '@/components/circulation/MemberContextBar.vue'
import CopyScanner from '@/components/copies/CopyScanner.vue'
import CheckoutBasket from '@/components/circulation/CheckoutBasket.vue'
import CheckoutSummary, {
  type CheckoutReceipt,
} from '@/components/circulation/CheckoutSummary.vue'
import ReturnPanel from '@/components/circulation/ReturnPanel.vue'
import RenewPanel from '@/components/circulation/RenewPanel.vue'
import ScannedLoanCard from '@/components/circulation/ScannedLoanCard.vue'
import RequestInbox from '@/components/circulation/RequestInbox.vue'
import HistoryPanel from '@/components/circulation/HistoryPanel.vue'
import memberService, { type MemberSearchResult } from '@/services/memberService'
import copyService from '@/services/copyService'
import borrowingService, { type CopyLoanLookup } from '@/services/borrowingService'
import { useAuthStore } from '@/stores/auth'
import { useBadgeStore } from '@/stores/badge'
import type { BasketItem, MemberLoanRow } from '@/types/circulation'

type Mode = 'borrow' | 'return' | 'renew' | 'requests' | 'history'

const MODES: { key: Mode; label: string; icon: unknown; permission?: string; badge?: boolean }[] = [
  { key: 'borrow', label: 'Peminjaman', icon: BookPlus, permission: 'borrowings.view' },
  { key: 'return', label: 'Pengembalian', icon: Undo2, permission: 'borrowings.return' },
  { key: 'renew', label: 'Perpanjangan', icon: RotateCcw, permission: 'borrowings.approve' },
  { key: 'requests', label: 'Pengajuan', icon: ClipboardList, permission: 'confirmations.view', badge: true },
  { key: 'history', label: 'Riwayat', icon: History, permission: 'borrowings.view' },
]

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()
const badgeStore = useBadgeStore()

const STORAGE_KEY = 'circulation.mode'

const visibleModes = computed(() =>
  MODES.filter((mode) => !mode.permission || authStore.hasPermission(mode.permission))
)

const isMode = (value: unknown): value is Mode =>
  typeof value === 'string' && MODES.some((mode) => mode.key === value)

const resolveInitialMode = (): Mode => {
  const fromQuery = route.query.tab
  if (isMode(fromQuery) && visibleModes.value.some((mode) => mode.key === fromQuery)) return fromQuery
  const stored = localStorage.getItem(STORAGE_KEY)
  if (isMode(stored) && visibleModes.value.some((mode) => mode.key === stored)) return stored
  return visibleModes.value[0]?.key ?? 'borrow'
}

const activeMode = ref<Mode>(resolveInitialMode())
const activeLabel = computed(() => MODES.find((m) => m.key === activeMode.value)?.label ?? 'Sirkulasi')

const selectMode = (mode: Mode) => {
  activeMode.value = mode
  localStorage.setItem(STORAGE_KEY, mode)
  router.replace({ query: { ...route.query, tab: mode } })
}

watch(
  () => route.query.tab,
  (tab) => {
    if (isMode(tab) && tab !== activeMode.value && visibleModes.value.some((m) => m.key === tab)) {
      activeMode.value = tab
    }
  }
)

// ---------------------------------------------------------------- anggota

const member = ref<MemberSearchResult | null>(null)
const memberLoans = ref<MemberLoanRow[]>([])
const loadingMember = ref(false)

const ACTIVE_LOAN_STATUSES = ['pending', 'active', 'overdue', 'waiting_return']
const activeLoanCount = computed(
  () => memberLoans.value.filter((loan) => ACTIVE_LOAN_STATUSES.includes(loan.status)).length
)

const maxBooks = ref<number | null>(null)
const quotaLabel = computed(() =>
  maxBooks.value ? `${activeLoanCount.value}/${maxBooks.value}` : `${activeLoanCount.value}`
)

const loadMemberContext = async (selected: MemberSearchResult) => {
  loadingMember.value = true
  maxBooks.value = null
  memberLoans.value = []
  basket.value = []
  receipt.value = null
  try {
    const [detail, loans] = await Promise.allSettled([
      memberService.getMember(selected.id),
      memberService.getBorrowingHistory(selected.id),
    ])

    if (detail.status === 'fulfilled') {
      const type = detail.value.data?.membership_type
      if (type && typeof type === 'object' && 'max_books' in type) {
        maxBooks.value = Number(type.max_books) || null
      }
    }

    if (loans.status === 'fulfilled') {
      memberLoans.value = (loans.value.data ?? []) as MemberLoanRow[]
    }
  } finally {
    loadingMember.value = false
    nextTick(() => scanRef.value?.focus())
  }
}

const onSelectMember = (selected: MemberSearchResult) => {
  member.value = selected
  void loadMemberContext(selected)
}

const clearMember = () => {
  member.value = null
  memberLoans.value = []
  basket.value = []
  receipt.value = null
  maxBooks.value = null
  scannedLoan.value = null
  focusLoanId.value = null
  scanLoanError.value = null
  scanLoanNotice.value = null
}

// ------------------------------------------------- scan pinjaman (kembali/perpanjang)

type ScannedLoan = CopyLoanLookup

/**
 * Mode Pengembalian & Perpanjangan: petugas boleh memindai QR eksemplar yang
 * dibawa anggota tanpa mencari nama lebih dulu. Backend mengembalikan pinjaman
 * aktif beserta identitas peminjam, buku, dan eksemplar fisiknya.
 */
const scannedLoan = ref<ScannedLoan | null>(null)
const scanningLoan = ref(false)
const scanLoanError = ref<string | null>(null)
const scanLoanNotice = ref<string | null>(null)
const focusLoanId = ref<number | null>(null)

const toMemberSearchResult = (data: NonNullable<ScannedLoan['member']>): MemberSearchResult => ({
  id: data.id,
  member_id: data.member_id ?? null,
  name: data.name,
  phone: data.phone ?? null,
  email: data.email ?? null,
  status: data.status ?? '',
  type: data.type ?? null,
  membership_type: data.membership_type?.name ?? null,
  nik: null,
  institutional_type: null,
  institutional_number: null,
  nisn: null,
  institution_name: null,
  has_account: true,
  blocked_by_fine: Boolean(data.is_blocked_by_fine),
  outstanding_fines: Number(data.fines ?? 0),
  active_loans: 0,
  has_overdue: false,
})

/** Pastikan baris pinjaman hasil scan ada di daftar, agar panel bisa memilihnya. */
const ensureLoanRow = (data: ScannedLoan) => {
  const id = data.borrowing.id
  if (memberLoans.value.some((loan) => loan.id === id)) return

  memberLoans.value = [
    {
      id,
      book_id: data.borrowing.book_id ?? data.book?.id ?? 0,
      due_date: data.borrowing.due_date ?? null,
      status: data.borrowing.status ?? 'active',
      fine: Number(data.borrowing.calculated_fine ?? data.borrowing.fine ?? 0),
      book: data.book ? { id: data.book.id, title: data.book.title, author: data.book.author ?? null } : null,
      book_copy: data.copy ? { id: data.copy.id, copy_code: data.copy.copy_code } : null,
      book_copy_id: data.copy?.id ?? null,
    },
    ...memberLoans.value,
  ]
}

const handleLoanScan = async (code: string) => {
  scanLoanError.value = null
  scanLoanNotice.value = null
  scanningLoan.value = true

  try {
    const response = await borrowingService.lookupByCopy(code)
    const data = response.data

    if (!data?.borrowing || !data.member) {
      scanLoanError.value = 'Eksemplar ini tidak tertaut ke peminjaman aktif.'
      return
    }

    scannedLoan.value = data

    const sameMember = member.value?.id === data.member.id
    if (!sameMember) {
      scanLoanNotice.value = member.value
        ? `Konteks anggota dialihkan ke ${data.member.name} (peminjam eksemplar ini).`
        : null
      member.value = toMemberSearchResult(data.member)
      await loadMemberContext(member.value)
    } else {
      await refreshMemberLoans()
    }

    ensureLoanRow(data)
    focusLoanId.value = data.borrowing.id
  } catch (error) {
    const detail = error as {
      response?: { status?: number; data?: { message?: string; errors?: { code?: string } } }
    }
    const status = detail.response?.status
    scanLoanError.value =
      status === 404
        ? 'Kode eksemplar tidak dikenali. Periksa label atau ketik ulang.'
        : status === 403
          ? 'Anda tidak memiliki izin untuk membaca data peminjaman.'
          : detail.response?.data?.message || 'Gagal memeriksa eksemplar. Periksa koneksi lalu coba lagi.'
  } finally {
    scanningLoan.value = false
  }
}

const clearScanLoan = () => {
  scannedLoan.value = null
  scanLoanError.value = null
  scanLoanNotice.value = null
  focusLoanId.value = null
}

// ---------------------------------------------------------------- checkout

const basket = ref<BasketItem[]>([])
const scanning = ref(false)
const scanError = ref<string | null>(null)
const submitting = ref(false)
const submitError = ref<string | null>(null)
// Blueprint §9.1: error per baris checkout (kunci = copy_code).
const itemErrors = ref<Record<string, string>>({})
const receipt = ref<CheckoutReceipt | null>(null)
const scanRef = ref<InstanceType<typeof CopyScanner> | null>(null)

const canApprove = computed(() => authStore.hasPermission('borrowings.approve'))
const canUploadEvidence = computed(() => authStore.hasPermission('copies.status.update'))



const canSubmit = computed(
  () =>
    Boolean(member.value) &&
    basket.value.length > 0 &&
    !scanning.value &&
    !submitting.value &&
    canApprove.value
)

const blockedReason = computed(() => {
  if (!member.value) return 'Pilih anggota terlebih dahulu.'
  if (!canApprove.value) {
    return 'Butuh izin borrowings.approve untuk mengaktifkan peminjaman langsung.'
  }
  if (basket.value.length === 0) return 'Tambahkan minimal satu eksemplar.'
  const status = (member.value.status || '').toLowerCase()
  if (status !== 'active') return 'Status anggota tidak aktif — peminjaman tidak dapat diproses di sini.'
  if (member.value.blocked_by_fine) return 'Anggota diblokir karena denda yang belum dibayar.'
  if (maxBooks.value && activeLoanCount.value >= maxBooks.value) {
    return `Kuota peminjaman sudah penuh (${quotaLabel.value}).`
  }
  return null
})

const describeUnavailable = (status?: string) => {
  switch (status) {
    case 'on_loan':
      return 'sedang dipinjam'
    case 'maintenance':
      return 'dalam pemeliharaan'
    case 'pending_label':
      return 'label belum diverifikasi'
    case 'lost':
      return 'dilaporkan hilang'
    case 'retired':
      return 'sudah dikeluarkan dari koleksi'
    default:
      return status || 'tidak tersedia'
  }
}

const handleScan = async (code: string) => {
  scanError.value = null
  if (!member.value) {
    scanError.value = 'Pilih anggota terlebih dahulu.'
    return
  }
  scanning.value = true
  try {
    const response = await copyService.lookup(code)
    const result = response.data

    if (!result?.copy) {
      scanError.value = 'Kode eksemplar tidak dikenali. Periksa label atau ketik ulang.'
      return
    }

    const copy = result.copy

    if (basket.value.some((item) => item.copy_code === copy.copy_code)) {
      scanError.value = `Eksemplar ${copy.copy_code} sudah ada di keranjang.`
      return
    }

    if (!copy.loanable || copy.circulation_status !== 'available') {
      scanError.value = `Eksemplar ${copy.copy_code} tidak dapat dipinjam (${describeUnavailable(copy.circulation_status)}).`
      return
    }

    const alreadyBorrowed = memberLoans.value.some(
      (loan) =>
        ACTIVE_LOAN_STATUSES.includes(loan.status) &&
        loan.book_id === copy.book_id &&
        loan.book_copy?.copy_code === copy.copy_code
    )
    if (alreadyBorrowed) {
      scanError.value = `Eksemplar ${copy.copy_code} sedang dipinjam anggota ini.`
      return
    }

    basket.value.push({
      copy_code: copy.copy_code,
      book_id: copy.book_id,
      title: result.book?.title ?? 'Judul tidak diketahui',
      author: result.book?.author ?? null,
      condition: copy.condition,
      location: copy.location?.name ?? copy.location?.code ?? null,
      warning: copy.condition === 'poor' ? 'Kondisi kurang — periksa fisik sebelum diserahkan.' : null,
    })
  } catch (error) {
    const detail = error as {
      response?: { status?: number; data?: { message?: string; code?: string } }
    }
    const status = detail.response?.status
    if (status === 404) {
      scanError.value = 'Kode eksemplar tidak dikenali. Periksa label atau ketik ulang.'
    } else if (status === 403) {
      scanError.value = 'Anda tidak memiliki izin untuk memindai eksemplar.'
    } else {
      scanError.value =
        detail.response?.data?.message || 'Gagal memeriksa eksemplar. Periksa koneksi lalu coba lagi.'
    }
  } finally {
    scanning.value = false
    nextTick(() => scanRef.value?.focus())
  }
}

const removeItem = (code: string) => {
  basket.value = basket.value.filter((item) => item.copy_code !== code)
  delete itemErrors.value[code]
}

const formatDueDate = (value: string | null): string | null => {
  if (!value) return null
  const parsed = new Date(value)
  if (Number.isNaN(parsed.getTime())) return value
  return parsed.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

const submit = async () => {
  if (!member.value || !canSubmit.value) return
  submitting.value = true
  submitError.value = null
  itemErrors.value = {}
  try {
    const idempotencyKey =
      typeof crypto !== 'undefined' && 'randomUUID' in crypto
        ? crypto.randomUUID()
        : `idem-${Date.now()}-${Math.random().toString(16).slice(2)}`

    const response = await borrowingService.checkoutBatch(
      {
        member_id: member.value.id,
        items: basket.value.map((item) => ({ book_id: item.book_id, copy_code: item.copy_code })),
      },
      idempotencyKey
    )

    const data = response.data
    const rows = (data?.borrowings ?? []) as Record<string, unknown>[]

    receipt.value = {
      batch: data?.batch ?? '',
      due_date: formatDueDate(data?.summary?.due_date ?? null),
      replay: Boolean(data?.replay),
      items: rows.map((row) => {
        const copy = row.bookCopy as Record<string, unknown> | undefined
        const book = row.book as Record<string, unknown> | undefined
        return {
          copy_code: (copy?.copy_code as string) ?? null,
          title: (book?.title as string) ?? '—',
        }
      }),
    }

    if (receipt.value.items.length === 0) {
      receipt.value.items = basket.value.map((item) => ({
        copy_code: item.copy_code,
        title: item.title,
      }))
    }

    basket.value = []
    void refreshMemberLoans()
  } catch (error) {
    const detail = error as { response?: { data?: { message?: string; errors?: Record<string, string[]> } } }
    const firstError = detail.response?.data?.errors
      ? Object.values(detail.response.data.errors)[0]?.[0]
      : null
    submitError.value =
      firstError || detail.response?.data?.message || 'Checkout gagal diproses. Coba lagi.'

    // §9.1: petakan error `items.{index}.copy_code` ke baris keranjang.
    if (detail.response?.data?.errors) {
      const mapped: Record<string, string> = {}
      for (const [key, messages] of Object.entries(detail.response.data.errors)) {
        const match = /^items\.(\d+)\.(copy_code|book_id)$/.exec(key)
        if (!match) continue
        const item = basket.value[Number(match[1])]
        if (item) mapped[item.copy_code] = messages[0]
      }
      itemErrors.value = mapped
    }
  } finally {
    submitting.value = false
  }
}

const refreshMemberLoans = async () => {
  if (!member.value) return
  try {
    const loans = await memberService.getBorrowingHistory(member.value.id)
    memberLoans.value = (loans.data ?? []) as MemberLoanRow[]
  } catch {
    /* daftar pinjaman akan disegarkan saat anggota dipilih ulang */
  }
}

const resetTransaction = () => {
  receipt.value = null
  basket.value = []
  itemErrors.value = {}
  scanError.value = null
  submitError.value = null
  nextTick(() => scanRef.value?.focus())
}

/**
 * Pintasan `/` memfokuskan input utama mode aktif (scan eksemplar atau cari
 * anggota). Tidak aktif saat pengguna sedang mengetik di kolom lain.
 */
const onGlobalKeydown = (event: KeyboardEvent) => {
  if (event.key !== '/' || event.metaKey || event.ctrlKey || event.altKey) return
  const target = event.target as HTMLElement | null
  const tag = target?.tagName?.toLowerCase()
  if (tag === 'input' || tag === 'textarea' || tag === 'select' || target?.isContentEditable) return

  event.preventDefault()
  if (member.value && activeMode.value === 'borrow') {
    scanRef.value?.focus()
    return
  }
  document.getElementById('member-search')?.focus()
}

onMounted(() => {
  if (authStore.hasPermission('confirmations.view')) {
    badgeStore.fetchConfirmationCount()
  }
  window.addEventListener('keydown', onGlobalKeydown)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onGlobalKeydown)
})
</script>

<template>
  <div class="space-y-6">
    <!-- Header -->
    <div class="flex flex-col gap-3 md:flex-row md:items-start md:justify-between">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Sirkulasi</h1>
        <p class="mt-1 text-sm text-gray-600">
          Pusat pelayanan peminjaman, pengembalian, perpanjangan, dan pengajuan anggota.
        </p>
      </div>
      <span class="text-xs text-gray-500">Mode: {{ activeLabel }}</span>
    </div>

    <!-- Mode selector -->
    <div class="flex flex-wrap gap-2">
      <button
        v-for="mode in visibleModes"
        :key="mode.key"
        type="button"
        :class="[
          'inline-flex items-center gap-2 rounded-xl border px-4 py-2 text-sm transition-colors',
          activeMode === mode.key
            ? 'border-emerald-300 bg-emerald-50 font-medium text-emerald-800'
            : 'border-gray-200 bg-white text-gray-600 hover:bg-gray-50',
        ]"
        @click="selectMode(mode.key)"
      >
        <component :is="mode.icon" class="h-4 w-4" />
        <span>{{ mode.label }}</span>
        <span
          v-if="mode.badge && badgeStore.confirmationCount > 0"
          class="rounded-full bg-red-100 px-2 py-0.5 text-xs font-medium text-red-700"
        >
          {{ badgeStore.confirmationCount }}
        </span>
      </button>
    </div>

    <!-- Konteks anggota (tanpa overflow-hidden agar hasil pencarian tidak terpotong) -->
    <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm">
      <MemberSearchPanel v-if="!member" @select="onSelectMember" />
      <MemberContextBar
        v-else
        :member="member"
        :active-loans="activeLoanCount"
        :max-books="maxBooks ?? undefined"
        :loading="loadingMember"
        @clear="clearMember"
      />
    </div>

    <!-- Mode Peminjaman -->
    <template v-if="activeMode === 'borrow'">
      <div class="grid gap-4 lg:grid-cols-[1fr_360px]">
        <div class="space-y-4">
          <BaseCard>
            <div class="mb-3 flex items-center justify-between gap-2">
              <p class="text-sm font-semibold text-gray-900">Scan & tambahkan eksemplar</p>
              <p v-if="!member" class="text-xs text-amber-600">Pilih anggota dulu</p>
            </div>
            <CopyScanner
              ref="scanRef"
              :disabled="!member || Boolean(receipt)"
              :loading="scanning"
              :error="scanError"
              @scan="handleScan"
            />
          </BaseCard>

          <CheckoutBasket :items="basket" :disabled="submitting" :item-errors="itemErrors" @remove="removeItem" />
        </div>

        <div class="space-y-3">
          <CheckoutSummary
            :items="basket"
            :member-name="member?.name"
            :quota-label="member ? quotaLabel : undefined"
            :can-submit="canSubmit"
            :submitting="submitting"
            :blocked-reason="blockedReason"
            :receipt="receipt"
            @submit="submit"
            @reset="resetTransaction"
          />
          <p v-if="submitError" class="rounded-xl bg-red-50 px-3 py-2 text-xs text-red-700">
            {{ submitError }}
          </p>
        </div>
      </div>
    </template>

    <!-- Mode Pengembalian -->
    <template v-else-if="activeMode === 'return'">
      <BaseCard>
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
          <p class="text-sm font-semibold text-gray-900">Scan eksemplar yang dikembalikan</p>
          <span class="text-xs text-gray-500">Tidak perlu mencari anggota lebih dulu</span>
        </div>
        <CopyScanner
          :loading="scanningLoan"
          :error="scanLoanError"
          placeholder="Scan QR eksemplar (PIP-EX-…)"
          @scan="handleLoanScan"
        />
        <ScannedLoanCard
          v-if="scannedLoan"
          :data="scannedLoan"
          mode="return"
          @clear="clearScanLoan"
        />
        <p v-if="scanLoanNotice" class="mt-2 text-xs text-amber-700">{{ scanLoanNotice }}</p>
        <p class="mt-2 text-xs text-gray-500">
          Hasil scan langsung mencentang pinjaman yang sesuai beserta nama peminjamnya.
        </p>
      </BaseCard>

      <ReturnPanel
        v-if="member"
        :loans="memberLoans"
        :member-name="member.name"
        :can-upload-evidence="canUploadEvidence"
        :disabled="loadingMember"
        :focus-loan-id="focusLoanId"
        @done="refreshMemberLoans"
      />
      <BaseCard v-else>
        <p class="py-6 text-center text-sm text-gray-500">
          Scan QR eksemplar di atas, atau cari anggota pada panel paling atas untuk menampilkan
          daftar pinjamannya.
        </p>
      </BaseCard>
    </template>

    <!-- Mode Perpanjangan -->
    <template v-else-if="activeMode === 'renew'">
      <BaseCard>
        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
          <p class="text-sm font-semibold text-gray-900">Scan eksemplar yang diperpanjang</p>
          <span class="text-xs text-gray-500">Tidak perlu mencari anggota lebih dulu</span>
        </div>
        <CopyScanner
          :loading="scanningLoan"
          :error="scanLoanError"
          placeholder="Scan QR eksemplar (PIP-EX-…)"
          @scan="handleLoanScan"
        />
        <ScannedLoanCard
          v-if="scannedLoan"
          :data="scannedLoan"
          mode="renew"
          @clear="clearScanLoan"
        />
        <p v-if="scanLoanNotice" class="mt-2 text-xs text-amber-700">{{ scanLoanNotice }}</p>
        <p class="mt-2 text-xs text-gray-500">
          Hasil scan langsung memilih pinjaman eksemplar tersebut. Pinjaman terlambat tetap harus
          dikembalikan dulu, bukan diperpanjang.
        </p>
      </BaseCard>

      <RenewPanel
        v-if="member"
        :loans="memberLoans"
        :member-name="member.name"
        :disabled="loadingMember"
        :focus-loan-id="focusLoanId"
        @done="refreshMemberLoans"
      />
      <BaseCard v-else>
        <p class="py-6 text-center text-sm text-gray-500">
          Scan QR eksemplar di atas, atau cari anggota pada panel paling atas untuk menampilkan
          daftar pinjamannya.
        </p>
      </BaseCard>
    </template>

    <!-- Mode Pengajuan -->
    <RequestInbox v-else-if="activeMode === 'requests'" />

    <!-- Mode Riwayat -->
    <HistoryPanel v-else :member-id="member?.id ?? null" />
  </div>
</template>
