<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { fineService, memberService } from '@/services'
import type { FineCase } from '@/services/fineService'
import { AlertTriangle, CreditCard, Plus, RefreshCw, Wallet } from 'lucide-vue-next'

const route = useRoute()

const fines = ref<FineCase[]>([])
const members = ref<Array<{ id: number; name: string; member_id?: string }>>([])
const search = ref('')
const statusFilter = ref('')
const currentPage = ref(1)
const totalPages = ref(1)
const isLoading = ref(false)
const isSubmitting = ref(false)
const error = ref('')
const success = ref('')

const showCreateModal = ref(false)
const showPayModal = ref(false)
const selectedFine = ref<FineCase | null>(null)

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

const stats = computed(() => {
  const totalOutstanding = fines.value.reduce((sum, item) => sum + (item.outstanding_amount || 0), 0)
  const totalIssued = fines.value.reduce((sum, item) => sum + (item.subtotal_amount || 0), 0)
  const unpaidCount = fines.value.filter(f => ['unpaid', 'pending', 'partially_paid'].includes(f.status)).length

  return { totalOutstanding, totalIssued, unpaidCount }
})

const formatCurrency = (amount: number) =>
  new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(amount || 0)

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
    }
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal memuat data denda'
  } finally {
    isLoading.value = false
  }
}

const loadMembers = async () => {
  try {
    const res = await memberService.getMembers({ status: 'active', per_page: 200 })
    if (res.success) {
      members.value = res.data || []
    }
  } catch {
    // Keep page usable even if member options fail.
  }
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
    amount: fine.outstanding_amount || 0,
    manual_method: 'cash',
    notes: '',
  }
  showPayModal.value = true
}

const submitManualPayment = async () => {
  if (!selectedFine.value) return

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

  try {
    const res = await fineService.createMidtransPayment(fine.id)
    if (res.success) {
      const redirectUrl = res.data?.redirect_url
      if (redirectUrl) {
        window.open(redirectUrl, '_blank')
      }
      success.value = 'Transaksi Midtrans berhasil dibuat. Lanjutkan pembayaran dari halaman Midtrans.'
      await loadFines()
    }
  } catch (e: any) {
    error.value = e?.response?.data?.message || 'Gagal membuat transaksi Midtrans'
  }
}

watch([search, statusFilter], () => {
  currentPage.value = 1
  loadFines()
})

onMounted(async () => {
  await Promise.all([loadFines(), loadMembers()])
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
          <p class="mt-1 text-xl font-semibold text-rose-700">{{ formatCurrency(stats.totalOutstanding) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white/90 p-4">
          <p class="text-xs text-slate-500">Total Denda Terbit</p>
          <p class="mt-1 text-xl font-semibold text-slate-900">{{ formatCurrency(stats.totalIssued) }}</p>
        </div>
        <div class="rounded-2xl border border-slate-200 bg-white/90 p-4">
          <p class="text-xs text-slate-500">Kasus Belum Lunas</p>
          <p class="mt-1 text-xl font-semibold text-amber-700">{{ stats.unpaidCount }}</p>
        </div>
      </div>
    </section>

    <div v-if="error" class="rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">{{ error }}</div>
    <div v-if="success" class="rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-700">{{ success }}</div>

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
              <td class="px-2 py-3">
                <div class="flex flex-wrap gap-2">
                  <button
                    class="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-2 py-1 text-xs text-slate-700 hover:bg-slate-50"
                    :disabled="item.outstanding_amount <= 0"
                    @click="openPayModal(item)"
                  >
                    <Wallet class="h-3.5 w-3.5" />
                    Bayar Manual
                  </button>
                  <button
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
              <td colspan="6" class="px-2 py-8 text-center text-slate-500">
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
          <input v-model.number="paymentForm.amount" type="number" min="1" class="w-full rounded-xl border border-slate-300 px-3 py-2 text-sm" />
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

    <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-700">
      <div class="flex items-start gap-2">
        <AlertTriangle class="mt-0.5 h-4 w-4" />
        <p>
          Untuk pembayaran online di aplikasi mobile, gunakan endpoint Midtrans yang sama. Status denda akan diperbarui otomatis melalui webhook Midtrans.
        </p>
      </div>
    </div>
  </div>
</template>
