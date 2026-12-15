<script setup lang="ts">
import { onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { fineService, memberService } from '@/services'
import type { FineCase, FineTransaction } from '@/services/fineService'
import { AlertTriangle, CloudDownload, CreditCard, Eye, Plus, Printer, RefreshCw, Undo2, Wallet } from 'lucide-vue-next'
import { useAuthStore } from '@/stores/auth'

const route = useRoute()
const authStore = useAuthStore()

const fines = ref<FineCase[]>([])
const members = ref<Array<{ id: number; name: string; member_id?: string }>>([])
const search = ref('')
const statusFilter = ref('')
const currentPage = ref(1)
const totalPages = ref(1)
const isLoading = ref(false)
const isSyncing = ref(false)
const isSubmitting = ref(false)
const error = ref('')
const success = ref('')
// Tautan Snap yang gagal dibuka otomatis (popup diblokir) — ditampilkan manual.
const pendingPaymentUrl = ref('')

const showCreateModal = ref(false)
const showPayModal = ref(false)
const selectedFine = ref<FineCase | null>(null)

// Kebijakan pelunasan: bila cicilan tidak diizinkan admin, nominal pembayaran
// manual dikunci ke sisa denda supaya tidak ada tunggakan yang menggantung.
const allowPartialPayment = ref(false)

// Detail kasus + kuitansi
const showDetailModal = ref(false)
const detailFine = ref<FineCase | null>(null)
const isDetailLoading = ref(false)
const isPrinting = ref(false)

// Pembatalan (void) pembayaran manual yang salah input
const voidTarget = ref<FineTransaction | null>(null)
const voidReason = ref('')
const isVoiding = ref(false)

const manualFineForm = ref({
  member_id: '',
  notes: '',
  description: '',
  amount: 0,
})

const paymentForm = ref({
  amount: 0,
  manual_method: 'cash',
  notes: '',
})

if (typeof route.query.search === 'string') {
  search.value = route.query.search
}

if (typeof route.query.status === 'string') {
  statusFilter.value = route.query.status
}

const statusBadgeClass = (status: string) => {
  const map: Record<string, string> = {
    unpaid: 'bg-rose-50 text-rose-700',
    pending: 'bg-amber-50 text-amber-700',
    paid: 'bg-emerald-50 text-emerald-700',
    partially_paid: 'bg-blue-50 text-blue-700',
    expired: 'bg-slate-100 text-slate-700',
    failed: 'bg-orange-100 text-orange-700',
    cancelled: 'bg-zinc-200 text-zinc-700'
  }
  return map[status] || 'bg-zinc-100 text-zinc-700'
}

// Statistik dari server (agregat seluruh hasil filter, bukan hanya halaman ini).
const stats = ref({ total_outstanding: 0, total_issued: 0, unpaid_count: 0 })

const formatCurrency = (amount: number) =>
  new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount || 0)

const formatDate = (value?: string | null) => {
  if (!value) return '-'
  const date = new Date(value)
  return Number.isNaN(date.getTime()) ? '-' : date.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' })
}

const loadFines = async () => {
  isLoading.value = true
  error.value = ''
  try {
    const res = await fineService.getFines({
      search: search.value || undefined,
      status: statusFilter.value || undefined,
      page: currentPage.value,
      per_page: 15,
    })

    if (res.success) {
      fines.value = res.data || []
      totalPages.value = res.pagination?.last_page || 1
      // Agregat dihitung backend atas seluruh hasil filter.
      if (res.meta) {
        stats.value = {
          total_outstanding: Number(res.meta.total_outstanding ?? 0),
          total_issued: Number(res.meta.total_issued ?? 0),
          unpaid_count: Number(res.meta.unpaid_count ?? 0),
        }
      }
    }
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal memuat data denda'
  } finally {
    isLoading.value = false
  }
}

const syncGateway = async () => {
  isSyncing.value = true
  error.value = ''
  success.value = ''

  try {
    const res = await fineService.syncGateway()
    success.value = res.message || 'Sinkronisasi gateway selesai'
    await loadFines()
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal menyinkronkan status pembayaran'
  } finally {
    isSyncing.value = false
  }
}

const loadMembers = async () => {
  // `GET /members` butuh `members.view`.
  if (!authStore.hasPermission('members.view')) return
  try {
    const res = await memberService.getMembers({ status: 'active', per_page: 200 })
    if (res.success) {
      members.value = res.data || []
    }
  } catch {
    // Keep page usable even if member options fail.
  }
}

/**
 * Ambil kebijakan pelunasan sekali per halaman.
 * Bila `fine_allow_partial_payment` mati, nominal bayar manual dikunci.
 */
const loadPaymentPolicy = async () => {
  const policy = await fineService.getPaymentPolicy()
  allowPartialPayment.value = policy.allowPartial
}

const openCreateModal = () => {
  manualFineForm.value = { member_id: '', notes: '', description: '', amount: 0 }
  showCreateModal.value = true
}

const submitManualFine = async () => {
  if (!manualFineForm.value.member_id || manualFineForm.value.amount <= 0 || !manualFineForm.value.description.trim()) {
    error.value = 'Isi member, deskripsi, dan nominal denda dengan benar.'
    return
  }

  isSubmitting.value = true
  error.value = ''
  success.value = ''

  try {
    const payload = {
      member_id: Number(manualFineForm.value.member_id),
      notes: manualFineForm.value.notes || undefined,
      charges: [
        {
          description: manualFineForm.value.description,
          amount: Number(manualFineForm.value.amount),
          type: 'additional'
        }
      ]
    }

    const res = await fineService.createManualFine(payload)
    if (res.success) {
      success.value = 'Denda manual berhasil dibuat.'
      showCreateModal.value = false
      await loadFines()
    }
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal membuat denda manual'
  } finally {
    isSubmitting.value = false
  }
}

const openPayModal = (fine: FineCase) => {
  selectedFine.value = fine
  paymentForm.value = {
    // Nominal default = sisa denda. Saat cicilan tidak diizinkan, input dikunci
    // pada nilai ini agar staff tidak bisa mencatat pembayaran sebagian.
    amount: fine.outstanding_amount || 0,
    manual_method: 'cash',
    notes: '',
  }
  showPayModal.value = true
}

const submitManualPayment = async () => {
  if (!selectedFine.value) return

  if (!allowPartialPayment.value && Number(paymentForm.value.amount) !== Number(selectedFine.value.outstanding_amount)) {
    error.value = `Pembayaran harus melunasi seluruh sisa denda (${formatCurrency(selectedFine.value.outstanding_amount)}).`
    return
  }

  isSubmitting.value = true
  error.value = ''
  success.value = ''

  try {
    const res = await fineService.payManual(selectedFine.value.id, {
      amount: Number(paymentForm.value.amount),
      manual_method: paymentForm.value.manual_method,
      notes: paymentForm.value.notes || undefined,
    })

    if (res.success) {
      success.value = 'Pembayaran manual berhasil diproses.'
      showPayModal.value = false
      selectedFine.value = null
      await loadFines()
    }
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal memproses pembayaran manual'
  } finally {
    isSubmitting.value = false
  }
}

const createGatewayPayment = async (fine: FineCase) => {
  error.value = ''
  success.value = ''
  pendingPaymentUrl.value = ''

  // Tab dibuka SEBELUM request agar tidak diblokir popup blocker (window.open
  // setelah await dianggap bukan tindakan pengguna dan ditolak browser).
  const paymentTab = window.open('', '_blank')
  if (paymentTab) {
    try {
      paymentTab.document.title = 'Menyiapkan pembayaran…'
      paymentTab.document.body.innerHTML =
        '<p style="font-family:system-ui;padding:24px;color:#334155">Menyiapkan halaman pembayaran Midtrans…</p>'
    } catch {
      /* tab lintas origin belum bisa ditulis — abaikan */
    }
  }

  try {
    const res = await fineService.createMidtransPayment(fine.id)
    const redirectUrl = res.data?.redirect_url ?? res.data?.invoice_url

    if (!res.success || !redirectUrl) {
      paymentTab?.close()
      error.value = 'Midtrans tidak mengembalikan tautan pembayaran. Coba lagi.'
      return
    }

    if (paymentTab) {
      paymentTab.location.href = redirectUrl
      success.value = `${res.message || 'Transaksi Midtrans dibuat'} (${res.data?.order_id ?? 'Snap'}). Halaman pembayaran dibuka di tab baru.`
    } else {
      pendingPaymentUrl.value = redirectUrl
      success.value = `${res.message || 'Transaksi Midtrans dibuat'} (${res.data?.order_id ?? 'Snap'}). Browser memblokir tab otomatis — buka tautannya manual.`
    }

    await loadFines()
  } catch (e: any) {
    paymentTab?.close()
    error.value = e?.response?.data?.message || 'Gagal membuat transaksi Midtrans'
  }
}

watch([search, statusFilter], () => {
  currentPage.value = 1
  loadFines()
})

const refreshDetail = async () => {
  if (!detailFine.value) return

  isDetailLoading.value = true
  error.value = ''

  try {
    const res = await fineService.getFine(detailFine.value.id)
    if (res.success) {
      detailFine.value = res.data
    }
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal memuat detail denda'
  } finally {
    isDetailLoading.value = false
  }
}

const openDetail = async (fine: FineCase) => {
  detailFine.value = fine
  showDetailModal.value = true
  await refreshDetail()
}

// Label metode: `manual` saja tidak cukup — tunai/transfer/debit/qris ada di
// `manual_method`, sementara pembayaran gateway memakai `method`.
const methodLabel = (tx: FineTransaction) => {
  if (tx.method === 'manual') {
    const map: Record<string, string> = {
      cash: 'Tunai',
      transfer: 'Transfer bank',
      debit: 'Kartu debit',
      qris: 'QRIS',
    }
    return map[(tx.manual_method || '').toLowerCase()] || 'Manual (meja)'
  }

  if (tx.method === 'midtrans') return 'Online (Midtrans)'
  if (tx.method === 'xendit') return 'Online (Xendit)'
  return tx.method.toUpperCase()
}

const openVoidModal = (transaction: FineTransaction) => {
  voidTarget.value = transaction
  voidReason.value = ''
}

const submitVoid = async () => {
  if (!voidTarget.value || !detailFine.value) return

  if (voidReason.value.trim().length < 3) {
    error.value = 'Alasan pembatalan minimal 3 karakter.'
    return
  }

  isVoiding.value = true
  error.value = ''
  success.value = ''

  try {
    const res = await fineService.voidManualPayment(detailFine.value.id, voidTarget.value.id, voidReason.value.trim())

    if (res.success) {
      success.value = 'Pembayaran dibatalkan. Sisa tagihan sudah dipulihkan.'
      voidTarget.value = null
      voidReason.value = ''
      await refreshDetail()
      await loadFines()
    }
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal membatalkan pembayaran'
  } finally {
    isVoiding.value = false
  }
}

const printReceipt = async (transaction: FineTransaction) => {
  isPrinting.value = true
  error.value = ''

  try {
    const res = await fineService.getInvoice(transaction.id)
    if (!res.success || !res.data) {
      error.value = 'Kuitansi tidak tersedia untuk transaksi ini.'
      return
    }

    const invoice = res.data
    const member = invoice.member ?? {}
    const library = invoice.library ?? {}
    const fine = invoice.fine_case ?? {}
    const rupiah = (value: number) => formatCurrency(Number(value || 0))

    const receiptWindow = window.open('', '_blank', 'width=720,height=900')
    if (!receiptWindow) {
      error.value = 'Browser memblokir jendela cetak. Izinkan popup lalu coba lagi.'
      return
    }

    receiptWindow.document.write(`<!doctype html><html><head><meta charset="utf-8">
      <title>${invoice.invoice_number ?? 'Kuitansi'}</title>
      <style>
        body{font-family:system-ui,sans-serif;padding:32px;color:#0f172a}
        h1{font-size:18px;margin:0 0 4px}
        .muted{color:#64748b;font-size:12px}
        table{width:100%;border-collapse:collapse;margin-top:18px;font-size:13px}
        th,td{text-align:left;padding:8px 0;border-bottom:1px solid #e2e8f0}
        .total{margin-top:18px;font-size:16px;font-weight:700}
      </style></head><body>
      <h1>${library.name ?? 'PinjamIn Perpus'}</h1>
      <p class="muted">${library.address ?? ''}<br>${library.phone ?? ''} ${library.email ?? ''}</p>
      <hr>
      <p class="muted">Kuitansi <b>${invoice.invoice_number ?? '-'}</b><br>
      Tanggal: ${new Date(invoice.issued_at ?? Date.now()).toLocaleString('id-ID')}</p>
      <p>Anggota: <b>${member.name ?? '-'}</b> (${member.member_id ?? '-'})<br>
      Kode denda: <b>${fine.code ?? '-'}</b></p>
      <table>
        <tr><th>Metode</th><td>${methodLabel(transaction)}</td></tr>
        <tr><th>Kode bayar</th><td>${transaction.payment_code ?? '-'}</td></tr>
        <tr><th>Diproses oleh</th><td>${transaction.processed_by_user?.name ?? '-'}</td></tr>
        <tr><th>Total tagihan</th><td>${rupiah(fine.subtotal_amount)}</td></tr>
      </table>
      <p class="total">Dibayar: ${rupiah(transaction.paid_amount || transaction.requested_amount)}</p>
      <p class="muted">Sisa setelah pembayaran: ${rupiah(fine.outstanding_amount)}</p>
      <script>window.onload=()=>window.print()<\/script>
      </body></html>`)
    receiptWindow.document.close()
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal menyiapkan kuitansi'
  } finally {
    isPrinting.value = false
  }
}

onMounted(async () => {
  await Promise.all([loadFines(), loadMembers(), loadPaymentPolicy()])
})
</script>

<template>
  <div class="space-y-6">
    <section class="rounded-3xl border border-slate-200 bg-[radial-gradient(circle_at_top_right,_#ecfeff,_#f8fafc_35%,_#fff_70%)] p-6 shadow-sm">
      <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
          <p class="text-xs uppercase tracking-[0.3em] text-cyan-600">Financial Control</p>
          <h1 class="mt-1 text-2xl font-bold text-slate-900">Manajemen Denda Perpustakaan</h1>
          <p class="mt-2 text-sm text-slate-500">Kelola denda keterlambatan, kerusakan, kehilangan, pembayaran manual, dan Midtrans dalam satu panel.</p>
        </div>
        <div class="flex gap-2">
          <button
            class="inline-flex items-center gap-2 rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 hover:bg-slate-50"
            :disabled="isLoading"
            @click="loadFines"
          >
            <RefreshCw class="h-4 w-4" :class="{ 'animate-spin': isLoading }" />
            Refresh
          </button>
          <button
            class="inline-flex items-center gap-2 rounded-xl border border-cyan-300 bg-cyan-50 px-4 py-2 text-sm font-medium text-cyan-800 hover:bg-cyan-100"
            :disabled="isSyncing"
            @click="syncGateway"
          >
            <CloudDownload class="h-4 w-4" :class="{ 'animate-pulse': isSyncing }" />
            {{ isSyncing ? 'Menyinkronkan…' : 'Sinkronkan' }}
          </button>
          <button
            v-if="authStore.hasPermission('fines.create')"
            class="inline-flex items-center gap-2 rounded-xl bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800"
            @click="openCreateModal"
          >
            <Plus class="h-4 w-4" />
            Tambah Denda Manual
          </button>
        </div>
      </div>

      <div class="mt-6 grid gap-3 md:grid-cols-3">
        <div class="rounded-2xl border border-slate-200 bg-white/90 p-4">
          <p class="text-xs text-slate-500">Total Outstanding</p>
          <p class="mt-1 text-xl font-semibold text-rose-700">{{ formatCurrency(stats.total_outstanding) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white/90 p-4">
          <p class="text-xs text-slate-500">Total Denda Terbit</p>
          <p class="mt-1 text-xl font-semibold text-slate-900">{{ formatCurrency(stats.total_issued) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white/90 p-4">
          <p class="text-xs text-slate-500">Kasus Belum Lunas</p>
          <p class="mt-1 text-xl font-semibold text-amber-700">{{ stats.unpaid_count }}</p>
        </div>
      </div>
    </section>

    <div v-if="error" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</div>
    <div v-if="success" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700">{{ success }}</div>

    <div v-if="pendingPaymentUrl" class="rounded-xl border border-cyan-200 bg-cyan-50 p-3 text-sm text-cyan-800">
      <p class="font-medium">Halaman pembayaran belum terbuka</p>
      <a
        :href="pendingPaymentUrl"
        target="_blank"
        rel="noopener"
        class="mt-1 inline-block font-semibold underline"
      >
        Buka halaman pembayaran Midtrans
      </a>
    </div>

    <section class="rounded-2xl border border-slate-200 bg-white p-4 shadow-sm">
      <div class="mb-4 grid gap-3 md:grid-cols-2">
        <input
          v-model="search"
          type="text"
          placeholder="Cari kode denda, nama member, atau ID member"
          class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-cyan-500 focus:outline-none"
        />
        <select
          v-model="statusFilter"
          class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-cyan-500 focus:outline-none"
        >
          <option value="">Semua Status</option>
          <option value="unpaid">Belum Dibayar</option>
          <option value="pending">Menunggu Pembayaran</option>
          <option value="partially_paid">Dibayar Sebagian</option>
          <option value="paid">Lunas</option>
          <option value="expired">Expired</option>
          <option value="cancelled">Dibatalkan</option>
          <option value="failed">Gagal</option>
        </select>
      </div>

      <div class="overflow-x-auto">
        <table class="min-w-full text-sm">
          <thead>
            <tr class="border-b border-slate-200 text-left text-slate-500">
              <th class="px-2 py-3">Kode</th>
              <th class="px-2 py-3">Member</th>
              <th class="px-2 py-3">Status</th>
              <th class="px-2 py-3">Total</th>
              <th class="px-2 py-3">Outstanding</th>
              <th class="px-2 py-3">Tenggat</th>
              <th class="px-2 py-3">Aksi</th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="item in fines" :key="item.id" class="border-b border-slate-100 align-top">
              <td class="px-2 py-3 font-medium text-slate-800">{{ item.code }}</td>
              <td class="px-2 py-3">
                <p class="font-medium text-slate-800">{{ item.member?.name || '-' }}</p>
                <p class="text-xs text-slate-500">{{ item.member?.member_id || item.member?.email || '-' }}</p>
              </td>
              <td class="px-2 py-3">
                <span :class="['inline-flex rounded-full px-2 py-1 text-xs font-medium', statusBadgeClass(item.status)]">
                  {{ item.status }}
                </span>
              </td>
              <td class="px-2 py-3 text-slate-700">{{ formatCurrency(item.subtotal_amount) }}</td>
              <td class="px-2 py-3 font-semibold text-rose-700">{{ formatCurrency(item.outstanding_amount) }}</td>
              <td class="px-2 py-3 text-xs text-slate-600">
                <span v-if="item.due_at">{{ formatDate(item.due_at) }}</span>
                <span v-else class="text-slate-400">tanpa tenggat</span>
              </td>
              <td class="px-2 py-3">
                <div class="flex flex-wrap gap-2">
                  <button
                    v-if="authStore.hasPermission('fines.view')"
                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-xs text-slate-700 hover:bg-slate-50"
                    @click="openDetail(item)"
                  >
                    <Eye class="h-3.5 w-3.5" />
                    Rincian
                  </button>
                  <button
                    v-if="authStore.hasPermission('fines.pay')"
                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-xs text-slate-700 hover:bg-slate-50"
                    :disabled="item.outstanding_amount <= 0"
                    @click="openPayModal(item)"
                  >
                    <Wallet class="h-3.5 w-3.5" />
                    Bayar Manual
                  </button>
                  <button
                    v-if="authStore.hasPermission('fines.gateway')"
                    class="inline-flex items-center gap-1 rounded-lg border border-cyan-200 bg-cyan-50 px-2 py-1 text-xs text-cyan-700 hover:bg-cyan-100"
                    :disabled="item.outstanding_amount <= 0"
                    @click="createGatewayPayment(item)"
                  >
                    <CreditCard class="h-3.5 w-3.5" />
                    Midtrans
                  </button>
                </div>
              </td>
            </tr>
            <tr v-if="!isLoading && fines.length === 0">
              <td colspan="7" class="px-2 py-8 text-center text-slate-500">
                Belum ada data denda.
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div class="mt-4 flex items-center justify-between text-xs text-slate-500">
        <span>Halaman {{ currentPage }} dari {{ totalPages }}</span>
        <div class="flex gap-2">
          <button
            class="rounded-lg border border-slate-300 px-3 py-1 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="currentPage <= 1"
            @click="currentPage--; loadFines()"
          >
            Sebelumnya
          </button>
          <button
            class="rounded-lg border border-slate-300 px-3 py-1 disabled:cursor-not-allowed disabled:opacity-50"
            :disabled="currentPage >= totalPages"
            @click="currentPage++; loadFines()"
          >
            Berikutnya
          </button>
        </div>
      </div>
    </section>

    <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
      <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
        <h3 class="text-lg font-semibold text-slate-900">Tambah Denda Manual</h3>
        <p class="mt-1 text-sm text-slate-500">Gunakan untuk denda tambahan non-otomatis.</p>

        <div class="mt-4 space-y-3">
          <select v-model="manualFineForm.member_id" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <option value="">Pilih Member</option>
            <option v-for="member in members" :key="member.id" :value="String(member.id)">
              {{ member.name }} ({{ member.member_id || 'N/A' }})
            </option>
          </select>

          <input v-model="manualFineForm.description" type="text" placeholder="Deskripsi denda" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          <input v-model.number="manualFineForm.amount" type="number" min="0" placeholder="Nominal" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
          <textarea v-model="manualFineForm.notes" rows="3" placeholder="Catatan" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
        </div>

        <div class="mt-5 flex justify-end gap-2">
          <button class="rounded-xl border border-slate-300 px-4 py-2 text-sm" @click="showCreateModal = false">Batal</button>
          <button class="rounded-xl bg-slate-900 px-4 py-2 text-sm text-white disabled:opacity-60" :disabled="isSubmitting" @click="submitManualFine">
            Simpan
          </button>
        </div>
      </div>
    </div>

    <div v-if="showPayModal && selectedFine" class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">
      <div class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl">
        <h3 class="text-lg font-semibold text-slate-900">Pembayaran Manual</h3>
        <p class="mt-1 text-sm text-slate-500">{{ selectedFine.code }} • Outstanding {{ formatCurrency(selectedFine.outstanding_amount) }}</p>

        <div class="mt-4 space-y-3">
          <div>
            <input
              v-model.number="paymentForm.amount"
              type="number"
              min="1"
              :readonly="!allowPartialPayment"
              :class="['w-full rounded-xl border px-3 py-2 text-sm', allowPartialPayment ? 'border-slate-300' : 'border-slate-200 bg-slate-100 text-slate-600']"
            />
            <p v-if="!allowPartialPayment" class="mt-1 text-xs text-slate-500">
              Nominal dikunci: sisa denda harus dilunasi sekaligus agar tidak ada tunggakan.
            </p>
            <p v-else class="mt-1 text-xs text-amber-600">
              Cicilan diizinkan admin — sisa tagihan tetap menjadi tunggakan anggota.
            </p>
          </div>
          <select v-model="paymentForm.manual_method" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm">
            <option value="cash">Cash</option>
            <option value="transfer">Transfer</option>
            <option value="debit">Debit</option>
            <option value="qris">QRIS</option>
          </select>
          <textarea v-model="paymentForm.notes" rows="3" placeholder="Catatan pembayaran" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"></textarea>
        </div>

        <div class="mt-5 flex justify-end gap-2">
          <button class="rounded-xl border border-slate-300 px-4 py-2 text-sm" @click="showPayModal = false">Batal</button>
          <button class="rounded-xl bg-emerald-600 px-4 py-2 text-sm text-white disabled:opacity-60" :disabled="isSubmitting" @click="submitManualPayment">
            Konfirmasi Bayar
          </button>
        </div>
      </div>
    </div>

    <div v-if="showDetailModal && detailFine" class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-black/40 p-4">
      <div class="my-8 w-full max-w-2xl rounded-2xl bg-white p-6 shadow-xl">
        <div class="flex items-start justify-between gap-4">
          <div>
            <h3 class="text-lg font-semibold text-slate-900">{{ detailFine.code }}</h3>
            <p class="mt-1 text-sm text-slate-500">
              {{ detailFine.member?.name || '-' }}
              <span v-if="detailFine.member?.member_id"> · {{ detailFine.member?.member_id }}</span>
            </p>
          </div>
          <span :class="['inline-flex rounded-full px-2 py-1 text-xs font-medium', statusBadgeClass(detailFine.status)]">
            {{ detailFine.status }}
          </span>
        </div>

        <div class="mt-4 grid gap-3 sm:grid-cols-3">
          <div class="rounded-xl border border-slate-200 p-3">
            <p class="text-xs text-slate-500">Total denda</p>
            <p class="text-sm font-semibold text-slate-800">{{ formatCurrency(detailFine.subtotal_amount) }}</p>
          </div>
          <div class="rounded-xl border border-slate-200 p-3">
            <p class="text-xs text-slate-500">Sudah dibayar</p>
            <p class="text-sm font-semibold text-emerald-700">{{ formatCurrency(detailFine.paid_amount) }}</p>
          </div>
          <div class="rounded-xl border border-slate-200 p-3">
            <p class="text-xs text-slate-500">Sisa</p>
            <p class="text-sm font-semibold text-rose-700">{{ formatCurrency(detailFine.outstanding_amount) }}</p>
          </div>
        </div>

        <p class="mt-3 text-xs text-slate-500">
          Tenggat pelunasan:
          <span class="font-medium text-slate-700">{{ detailFine.due_at ? formatDate(detailFine.due_at) : 'tanpa tenggat' }}</span>
        </p>

        <h4 class="mt-5 text-sm font-semibold text-slate-800">Rincian tagihan</h4>
        <ul class="mt-2 space-y-1 text-sm text-slate-600">
          <li v-for="charge in detailFine.charges || []" :key="charge.id" class="flex justify-between gap-3">
            <span>{{ charge.description }}</span>
            <span class="font-medium text-slate-800">{{ formatCurrency(charge.amount) }}</span>
          </li>
          <li v-if="!(detailFine.charges || []).length" class="text-slate-400">Tidak ada rincian.</li>
        </ul>

        <h4 class="mt-5 text-sm font-semibold text-slate-800">Riwayat pembayaran</h4>
        <div class="mt-2 overflow-hidden rounded-xl border border-slate-200">
          <table class="min-w-full text-sm">
            <thead>
              <tr class="bg-slate-50 text-left text-xs uppercase tracking-wide text-slate-500">
                <th class="px-3 py-2">Metode</th>
                <th class="px-3 py-2">Nominal</th>
                <th class="px-3 py-2">Diproses</th>
                <th class="px-3 py-2">Status</th>
                <th class="px-3 py-2"></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="tx in detailFine.transactions || []" :key="tx.id" class="border-t border-slate-100">
                <td class="px-3 py-2">
                  <p class="font-medium text-slate-800">{{ methodLabel(tx) }}</p>
                  <p class="text-xs text-slate-500">{{ tx.payment_code }}</p>
                </td>
                <td class="px-3 py-2">{{ formatCurrency(tx.paid_amount || tx.requested_amount) }}</td>
                <td class="px-3 py-2 text-xs text-slate-600">
                  {{ tx.processed_by_user?.name || 'Sistem' }}<br>
                  <span class="text-slate-400">{{ formatDate(tx.paid_at || tx.created_at) }}</span>
                </td>
                <td class="px-3 py-2">
                  <span :class="['inline-flex rounded-full px-2 py-1 text-xs font-medium', statusBadgeClass(tx.status)]">{{ tx.status }}</span>
                </td>
                <td class="px-3 py-2 text-right">
                  <div class="flex items-center justify-end gap-1">
                    <button
                      v-if="tx.status === 'paid'"
                      class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-xs text-slate-700 hover:bg-slate-50 disabled:opacity-60"
                      :disabled="isPrinting"
                      @click="printReceipt(tx)"
                    >
                      <Printer class="h-3.5 w-3.5" />
                      Cetak
                    </button>
                    <button
                      v-if="tx.status === 'paid' && tx.method === 'manual' && authStore.hasPermission('fines.pay')"
                      class="inline-flex items-center gap-1 rounded-lg border border-rose-200 px-2 py-1 text-xs text-rose-700 hover:bg-rose-50"
                      @click="openVoidModal(tx)"
                    >
                      <Undo2 class="h-3.5 w-3.5" />
                      Batalkan
                    </button>
                  </div>
                </td>
              </tr>
              <tr v-if="!(detailFine.transactions || []).length">
                <td colspan="5" class="px-3 py-6 text-center text-slate-400">Belum ada pembayaran.</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p v-if="isDetailLoading" class="mt-2 text-xs text-slate-400">Memuat data terbaru…</p>

        <div class="mt-5 flex justify-end">
          <button class="rounded-xl border border-slate-300 px-4 py-2 text-sm" @click="showDetailModal = false; detailFine = null">
            Tutup
          </button>
        </div>
      </div>
    </div>

    <div v-if="voidTarget" class="fixed inset-0 z-[60] flex items-center justify-center bg-black/50 p-4">
      <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
        <h3 class="text-lg font-semibold text-slate-900">Batalkan Pembayaran</h3>
        <p class="mt-1 text-sm text-slate-500">
          {{ methodLabel(voidTarget) }} · {{ formatCurrency(voidTarget.paid_amount || voidTarget.requested_amount) }}
          <span class="block text-xs text-slate-400">{{ voidTarget.payment_code }}</span>
        </p>
        <p class="mt-3 rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-800">
          Baris transaksi tidak dihapus (uang tetap tercatat). Status berubah menjadi <b>cancelled</b>,
          sisa tagihan kembali, dan anggota otomatis diblokir lagi bila masih ada tunggakan.
        </p>
        <textarea
          v-model="voidReason"
          rows="3"
          placeholder="Alasan pembatalan (wajib, untuk jejak audit)"
          class="mt-3 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm"
        ></textarea>
        <div class="mt-4 flex justify-end gap-2">
          <button class="rounded-xl border border-slate-300 px-4 py-2 text-sm" @click="voidTarget = null; voidReason = ''">
            Batal
          </button>
          <button
            class="rounded-xl bg-rose-600 px-4 py-2 text-sm text-white disabled:opacity-60"
            :disabled="isVoiding"
            @click="submitVoid"
          >
            {{ isVoiding ? 'Memproses…' : 'Batalkan Pembayaran' }}
          </button>
        </div>
      </div>
    </div>

    <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-700">
      <div class="flex items-start gap-2">
        <AlertTriangle class="mt-0.5 h-4 w-4" />
        <p>
          Untuk pembayaran online di aplikasi mobile, gunakan endpoint Midtrans yang sama. Status denda diperbarui otomatis melalui webhook Midtrans (sandbox/production mengikuti konfigurasi server).
        </p>
      </div>
    </div>
  </div>
</template>
