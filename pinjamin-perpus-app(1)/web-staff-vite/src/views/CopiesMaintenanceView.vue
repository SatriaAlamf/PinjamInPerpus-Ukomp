<script setup lang="ts">
/**
 * Pemeliharaan Eksemplar — Blueprint v1.0 §10 (K-4).
 *
 * Daftar penanganan kerusakan dengan dua panel:
 * - Tindakan petugas  : periksa & ajukan, mulai kerja, selesaikan (layak),
 *                       ajukan pengeluaran (tidak layak).
 * - Keputusan Admin   : setujui/tolak perbaikan, putuskan pengeluaran.
 *
 * Alur: reported → pending_approval → approved|rejected → in_progress →
 * completed | pending_retirement → retired.
 */
import CopySubNav from '@/components/copies/CopySubNav.vue'
import { computed, onMounted, ref, watch } from 'vue'
import { copyService } from '@/services'
import type { MaintenanceCase } from '@/services/copyService'
import { BaseBadge, BaseButton, BaseCard, BaseInput, BaseModal, BaseSelect, SearchInput } from '@/components/common'
import { useAuthStore } from '@/stores/auth'
import { RefreshCw, Wrench } from 'lucide-vue-next'

const authStore = useAuthStore()

const cases = ref<MaintenanceCase[]>([])
const searchQuery = ref('')
const statusFilter = ref('')
const severityFilter = ref('')
const isLoading = ref(false)
const isSaving = ref(false)
const error = ref('')
const notice = ref('')

const currentPage = ref(1)
const totalPages = ref(1)
const totalItems = ref(0)
const perPage = ref(20)

const createOpen = ref(false)
const scanCode = ref('')
const isLookingUp = ref(false)
const pickedCopy = ref<{ id: number; copy_code: string; title: string; status: string } | null>(null)
const form = ref({
  severity: 'minor' as 'minor' | 'moderate' | 'severe',
  description: '',
  estimated_cost: ''
})

type ActionMode = 'submit' | 'approve' | 'reject' | 'start' | 'complete' | 'retire' | 'retire_reject' | 'cancel'

const actionModal = ref<{ mode: ActionMode; case: MaintenanceCase } | null>(null)
const actionForm = ref({
  severity: 'minor' as 'minor' | 'moderate' | 'severe',
  action: '' as '' | 'repair_internal' | 'repair_external' | 'replace' | 'retire',
  estimated_cost: '',
  actual_cost: '',
  notes: '',
  layak: true,
  condition: 'good'
})

const statusOptions = [
  { value: '', label: 'Semua status' },
  { value: 'reported', label: 'Dilaporkan' },
  { value: 'pending_approval', label: 'Menunggu persetujuan' },
  { value: 'approved', label: 'Disetujui' },
  { value: 'in_progress', label: 'Dikerjakan' },
  { value: 'pending_retirement', label: 'Menunggu keputusan pengeluaran' },
  { value: 'completed', label: 'Selesai' },
  { value: 'rejected', label: 'Ditolak / ditutup' }
]

const severityOptions = [
  { value: '', label: 'Semua tingkat' },
  { value: 'minor', label: 'Ringan' },
  { value: 'moderate', label: 'Sedang' },
  { value: 'severe', label: 'Berat' }
]

const actionTypeOptions = [
  { value: '', label: 'Belum dipilih' },
  { value: 'repair_internal', label: 'Perbaikan internal' },
  { value: 'repair_external', label: 'Perbaikan vendor' },
  { value: 'replace', label: 'Ganti unit' },
  { value: 'retire', label: 'Usulkan pengeluaran' }
]

const conditionOptions = [
  { value: 'good', label: 'Baik' },
  { value: 'fair', label: 'Cukup' }
]

// Hak akses blueprint §11 — dua panel sesuai peran.
const canReport = computed(() => authStore.hasPermission('copies.maintenance.report'))
const canWork = computed(() => authStore.hasPermission('copies.maintenance.work'))
const canApprove = computed(() => authStore.hasPermission('copies.maintenance.approve'))
const canDecideRetirement = computed(() => authStore.hasPermission('copies.retire.approve'))
const canCreate = computed(() => canReport.value || canWork.value)

const fetchCases = async () => {
  isLoading.value = true
  error.value = ''

  try {
    const response = await copyService.getMaintenanceCases({
      status: statusFilter.value || undefined,
      severity: severityFilter.value || undefined,
      page: currentPage.value,
      per_page: perPage.value
    })

    if (response.success) {
      cases.value = response.data
      totalPages.value = response.pagination?.last_page || 1
      totalItems.value = response.pagination?.total || 0
    }
  } catch (err) {
    console.error('Error fetching maintenance cases:', err)
    error.value = 'Gagal memuat kasus pemeliharaan'
  } finally {
    isLoading.value = false
  }
}

onMounted(fetchCases)
watch([statusFilter, severityFilter], () => {
  currentPage.value = 1
  fetchCases()
})

const filteredCases = computed(() => {
  const term = searchQuery.value.trim().toLowerCase()
  if (!term) return cases.value
  return cases.value.filter(item => {
    const title = item.book_copy?.book?.title?.toLowerCase() ?? ''
    const code = item.book_copy?.copy_code?.toLowerCase() ?? ''
    return title.includes(term) || code.includes(term)
  })
})

const openCreate = () => {
  createOpen.value = true
  scanCode.value = ''
  pickedCopy.value = null
  form.value = { severity: 'minor', description: '', estimated_cost: '' }
  error.value = ''
}

const lookupCopy = async () => {
  const code = scanCode.value.trim()
  if (!code) return

  isLookingUp.value = true
  error.value = ''

  try {
    const response = await copyService.lookup(code)
    if (!response.data.copy) {
      error.value = 'Kode menunjuk ke judul, bukan eksemplar.'
      pickedCopy.value = null
      return
    }

    pickedCopy.value = {
      id: response.data.copy.id,
      copy_code: response.data.copy.copy_code,
      title: response.data.book?.title ?? '',
      status: response.data.copy.circulation_status
    }
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Eksemplar tidak ditemukan.'
    pickedCopy.value = null
  } finally {
    isLookingUp.value = false
  }
}

const submitCreate = async () => {
  if (!pickedCopy.value) {
    error.value = 'Pilih eksemplar terlebih dahulu.'
    return
  }

  if (form.value.description.trim().length < 5) {
    error.value = 'Deskripsi minimal 5 karakter.'
    return
  }

  isSaving.value = true
  error.value = ''

  try {
    const response = await copyService.createMaintenanceCase({
      book_copy_id: pickedCopy.value.id,
      description: form.value.description.trim(),
      severity: form.value.severity,
      estimated_cost: form.value.estimated_cost ? Number(form.value.estimated_cost) : null
    })

    if (response.success) {
      createOpen.value = false
      notice.value = 'Kasus pemeliharaan dibuat.'
      fetchCases()
    }
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal membuat kasus.'
  } finally {
    isSaving.value = false
  }
}

const openAction = (mode: ActionMode, item: MaintenanceCase) => {
  actionModal.value = { mode, case: item }
  actionForm.value = {
    severity: item.severity ?? 'minor',
    action: (item.action as any) ?? '',
    estimated_cost: item.estimated_cost ? String(item.estimated_cost) : '',
    actual_cost: item.actual_cost ? String(item.actual_cost) : '',
    notes: '',
    layak: true,
    condition: 'good'
  }
  error.value = ''
}

const actionTitle = (mode: ActionMode) =>
  ({
    submit: 'Periksa & Ajukan ke Admin',
    approve: 'Setujui Pemeliharaan',
    reject: 'Tolak Pemeliharaan',
    start: 'Mulai Pengerjaan',
    complete: 'Selesaikan Kasus',
    retire: 'Ajukan Pengeluaran Eksemplar',
    retire_reject: 'Tolak Pengeluaran',
    cancel: 'Tutup Kasus (salah lapor)'
  })[mode]

const submitAction = async () => {
  const context = actionModal.value
  if (!context) return

  isSaving.value = true
  error.value = ''
  const id = context.case.id
  const notes = actionForm.value.notes.trim()

  try {
    if (context.mode === 'submit') {
      await copyService.submitMaintenanceCase(id, {
        severity: actionForm.value.severity,
        action: actionForm.value.action || undefined,
        estimated_cost: actionForm.value.estimated_cost ? Number(actionForm.value.estimated_cost) : null,
        notes: notes || null
      })
      notice.value = 'Kasus diajukan — menunggu persetujuan Admin.'
    } else if (context.mode === 'approve') {
      await copyService.approveMaintenanceCase(id, notes || undefined)
      notice.value = 'Pemeliharaan disetujui.'
    } else if (context.mode === 'reject') {
      if (notes.length < 5) {
        error.value = 'Alasan penolakan wajib diisi (min. 5 karakter).'
        isSaving.value = false
        return
      }
      await copyService.rejectMaintenanceCase(id, notes)
      notice.value = 'Pengajuan pemeliharaan ditolak.'
    } else if (context.mode === 'start') {
      await copyService.updateMaintenanceCase(id, { action: 'start', notes: notes || null })
      notice.value = 'Pengerjaan dimulai.'
    } else if (context.mode === 'complete') {
      if (actionForm.value.layak) {
        await copyService.completeMaintenanceCase(id, {
          layak: true,
          condition: actionForm.value.condition as any,
          actual_cost: actionForm.value.actual_cost ? Number(actionForm.value.actual_cost) : null,
          notes: notes || null
        })
        notice.value = 'Kasus selesai — eksemplar kembali tersedia.'
      } else {
        // Blueprint §10/T-12: tidak layak → pengajuan pengeluaran,
        // bukan retire langsung.
        if (notes.length < 5) {
          error.value = 'Alasan pengajuan pengeluaran wajib diisi (min. 5 karakter).'
          isSaving.value = false
          return
        }
        await copyService.requestRetirementMaintenanceCase(id, {
          notes,
          actual_cost: actionForm.value.actual_cost ? Number(actionForm.value.actual_cost) : null
        })
        notice.value = 'Pengajuan pengeluaran dikirim ke Admin.'
      }
    } else if (context.mode === 'retire') {
      if (notes.length < 5) {
        error.value = 'Alasan pengajuan wajib diisi (min. 5 karakter).'
        isSaving.value = false
        return
      }
      await copyService.requestRetirementMaintenanceCase(id, { notes })
      notice.value = 'Pengajuan pengeluaran dikirim ke Admin.'
    } else if (context.mode === 'retire_reject') {
      if (notes.length < 5) {
        error.value = 'Alasan penolakan wajib diisi (min. 5 karakter).'
        isSaving.value = false
        return
      }
      await copyService.rejectRetirementMaintenanceCase(id, notes)
      notice.value = 'Pengeluaran ditolak — kasus kembali dikerjakan.'
    } else if (context.mode === 'cancel') {
      if (notes.length < 5) {
        error.value = 'Alasan penutupan wajib diisi (min. 5 karakter).'
        isSaving.value = false
        return
      }
      await copyService.updateMaintenanceCase(id, { action: 'cancel', notes })
      notice.value = 'Kasus ditutup.'
    }

    actionModal.value = null
    fetchCases()
  } catch (err: any) {
    const code = err?.response?.data?.errors?.code
    error.value =
      [err?.response?.data?.message, code ? `(${code})` : ''].filter(Boolean).join(' ') || 'Aksi gagal diproses.'
  } finally {
    isSaving.value = false
  }
}

const statusVariant = (status: string) =>
  status === 'completed' || status === 'approved'
    ? 'success'
    : status === 'rejected' || status === 'unrepairable'
      ? 'danger'
      : status === 'in_progress'
        ? 'info'
        : status === 'pending_approval' || status === 'pending_retirement'
          ? 'warning'
          : 'default'

const statusLabel = (status: string) =>
  ({
    reported: 'Dilaporkan',
    assessed: 'Dinilai (lama)',
    in_progress: 'Dikerjakan',
    completed: 'Selesai',
    unrepairable: 'Tidak dapat diperbaiki (lama)',
    cancelled: 'Dibatalkan (lama)',
    pending_approval: 'Menunggu persetujuan',
    approved: 'Disetujui',
    rejected: 'Ditolak / ditutup',
    pending_retirement: 'Menunggu keputusan pengeluaran'
  })[status] ?? status

const severityLabel = (severity: string) =>
  ({ minor: 'Ringan', moderate: 'Sedang', severe: 'Berat' })[severity] ?? severity

const formatDate = (value?: string | null) => (value ? new Date(value).toLocaleDateString('id-ID') : '—')
</script>

<template>
  <div class="space-y-6">
    <CopySubNav />
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
      <div>
        <h1 class="text-2xl font-bold text-gray-900">Pemeliharaan Eksemplar</h1>
        <p class="text-gray-500">Penanganan kerusakan — perbaikan wajib persetujuan Admin ({{ totalItems }} kasus)</p>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" :disabled="isLoading" @click="fetchCases">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton v-if="canCreate" @click="openCreate">
          <Wrench class="w-4 h-4" /> Laporkan Kerusakan
        </BaseButton>
      </div>
    </div>

    <div v-if="error" class="p-4 bg-red-50 border border-red-200 rounded-xl text-red-600 flex items-center justify-between">
      <span>{{ error }}</span>
      <button class="text-red-400 hover:text-red-600" @click="error = ''">&times;</button>
    </div>
    <div v-if="notice" class="p-4 bg-green-50 border border-green-200 rounded-xl text-green-700 flex items-center justify-between">
      <span>{{ notice }}</span>
      <button class="text-green-500 hover:text-green-700" @click="notice = ''">&times;</button>
    </div>

    <BaseCard>
      <div class="flex flex-col sm:flex-row gap-4">
        <div class="flex-1">
          <SearchInput v-model="searchQuery" placeholder="Cari kode eksemplar atau judul..." />
        </div>
        <div class="sm:w-56">
          <BaseSelect v-model="statusFilter" :options="statusOptions" />
        </div>
        <div class="sm:w-44">
          <BaseSelect v-model="severityFilter" :options="severityOptions" />
        </div>
      </div>
    </BaseCard>

    <BaseCard :no-padding="true">
      <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200">
          <thead class="bg-gray-50">
            <tr>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Eksemplar</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Masalah</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Tingkat</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Status</th>
              <th class="px-4 py-3 text-left text-xs font-semibold text-gray-600 uppercase">Dibuat</th>
              <th class="px-4 py-3"></th>
            </tr>
          </thead>
          <tbody class="bg-white divide-y divide-gray-100">
            <tr v-if="isLoading">
              <td colspan="6" class="px-4 py-10 text-center text-gray-500">Memuat…</td>
            </tr>
            <tr v-else-if="filteredCases.length === 0">
              <td colspan="6" class="px-4 py-10 text-center text-gray-500">Tidak ada kasus pemeliharaan.</td>
            </tr>
            <tr v-for="item in filteredCases" v-else :key="item.id" class="hover:bg-gray-50">
              <td class="px-4 py-3">
                <p class="font-mono text-sm text-gray-900">{{ item.book_copy?.copy_code ?? '—' }}</p>
                <p class="text-xs text-gray-500">{{ item.book_copy?.book?.title ?? '' }}</p>
              </td>
              <td class="px-4 py-3 text-sm text-gray-700 max-w-xs">
                <p class="line-clamp-2">{{ item.description }}</p>
                <p v-if="item.approval_note" class="text-xs text-gray-500 mt-1">
                  Keputusan: {{ item.approval_note }}
                </p>
                <p v-if="item.actual_cost" class="text-xs text-gray-500 mt-1">
                  Biaya: Rp {{ item.actual_cost.toLocaleString('id-ID') }}
                </p>
              </td>
              <td class="px-4 py-3 text-sm text-gray-600">{{ severityLabel(item.severity) }}</td>
              <td class="px-4 py-3">
                <BaseBadge :variant="statusVariant(item.status)">{{ statusLabel(item.status) }}</BaseBadge>
              </td>
              <td class="px-4 py-3 text-xs text-gray-500">{{ formatDate(item.created_at) }}</td>
              <td class="px-4 py-3 text-right">
                <div class="flex justify-end gap-1 flex-wrap">
                  <!-- Panel petugas -->
                  <template v-if="canWork">
                    <BaseButton v-if="item.status === 'reported'" size="sm" variant="secondary" @click="openAction('submit', item)">
                      Periksa &amp; Ajukan
                    </BaseButton>
                    <BaseButton v-if="item.status === 'approved'" size="sm" @click="openAction('start', item)">
                      Mulai
                    </BaseButton>
                    <BaseButton v-if="item.status === 'in_progress'" size="sm" @click="openAction('complete', item)">
                      Selesaikan
                    </BaseButton>
                    <BaseButton v-if="item.status === 'reported'" size="sm" variant="ghost" @click="openAction('cancel', item)">
                      Tutup
                    </BaseButton>
                  </template>

                  <!-- Panel Admin: keputusan perbaikan -->
                  <template v-if="canApprove && item.status === 'pending_approval'">
                    <BaseButton size="sm" @click="openAction('approve', item)">Setujui</BaseButton>
                    <BaseButton size="sm" variant="ghost" @click="openAction('reject', item)">Tolak</BaseButton>
                  </template>

                  <!-- Panel Admin: keputusan pengeluaran -->
                  <template v-if="canDecideRetirement && item.status === 'pending_retirement'">
                    <BaseButton size="sm" variant="danger" @click="openAction('retire', item)">Setujui Pengeluaran</BaseButton>
                    <BaseButton size="sm" variant="ghost" @click="openAction('retire_reject', item)">Tolak</BaseButton>
                  </template>
                </div>
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <div v-if="totalPages > 1" class="flex items-center justify-between p-4 border-t">
        <p class="text-sm text-gray-500">Halaman {{ currentPage }} dari {{ totalPages }}</p>
        <div class="flex gap-2">
          <BaseButton variant="secondary" size="sm" :disabled="currentPage === 1" @click="currentPage--; fetchCases()">
            Sebelumnya
          </BaseButton>
          <BaseButton variant="secondary" size="sm" :disabled="currentPage === totalPages" @click="currentPage++; fetchCases()">
            Berikutnya
          </BaseButton>
        </div>
      </div>
    </BaseCard>

    <BaseModal :is-open="createOpen" title="Laporkan Kerusakan Eksemplar" size="md" @close="createOpen = false">
      <div class="space-y-4">
        <div class="space-y-2">
          <label class="block text-sm font-medium text-gray-700">Kode eksemplar</label>
          <div class="flex gap-2">
            <input
              v-model="scanCode"
              type="text"
              class="flex-1 px-4 py-2.5 rounded-lg border border-gray-300 font-mono uppercase focus:outline-none focus:ring-2 focus:ring-primary-500"
              placeholder="PIP-EX-0007-0003"
              maxlength="24"
              @keyup.enter="lookupCopy"
            />
            <BaseButton variant="secondary" :loading="isLookingUp" @click="lookupCopy">Cari</BaseButton>
          </div>
          <p v-if="pickedCopy" class="text-sm text-gray-600">
            {{ pickedCopy.copy_code }} · {{ pickedCopy.title }} · status {{ pickedCopy.status }}
          </p>
        </div>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Deskripsi masalah</label>
          <textarea
            v-model="form.description"
            rows="3"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
            placeholder="Sampul lepas, halaman longgar, dsb."
          ></textarea>
        </div>

        <BaseSelect v-model="form.severity" label="Tingkat kerusakan (awal)" :options="severityOptions.filter(o => o.value)" />
        <BaseInput v-model="form.estimated_cost" type="number" label="Estimasi biaya (Rp, opsional)" :min="0" />
      </div>
      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="createOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" :disabled="!pickedCopy" @click="submitCreate">Simpan Laporan</BaseButton>
        </div>
      </template>
    </BaseModal>

    <BaseModal :is-open="!!actionModal" :title="actionModal ? actionTitle(actionModal.mode) : ''" size="md" @close="actionModal = null">
      <div v-if="actionModal" class="space-y-4">
        <p class="text-sm text-gray-600">
          <span class="font-mono">{{ actionModal.case.book_copy?.copy_code }}</span> ·
          {{ actionModal.case.book_copy?.book?.title }}
        </p>

        <template v-if="actionModal.mode === 'submit'">
          <BaseSelect v-model="actionForm.severity" label="Tingkat kerusakan" :options="severityOptions.filter(o => o.value)" />
          <BaseSelect v-model="actionForm.action" label="Tindakan yang diusulkan" :options="actionTypeOptions" />
          <BaseInput v-model="actionForm.estimated_cost" type="number" label="Estimasi biaya (Rp)" :min="0" />
          <p class="text-xs text-gray-500">
            Kasus akan dikirim ke Admin untuk persetujuan (§10). Setelah disetujui, pengerjaan dapat dimulai.
          </p>
        </template>

        <template v-if="actionModal.mode === 'complete'">
          <div class="flex items-center gap-3">
            <input id="layak" v-model="actionForm.layak" type="checkbox" class="rounded border-gray-300" />
            <label for="layak" class="text-sm text-gray-700">Layak dipinjam kembali</label>
          </div>
          <BaseSelect v-if="actionForm.layak" v-model="actionForm.condition" label="Kondisi akhir" :options="conditionOptions" />
          <p v-else class="rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-700">
            Unit tidak layak akan <strong>diajukan untuk pengeluaran</strong> — keputusan akhir oleh Admin (§10).
          </p>
          <BaseInput v-model="actionForm.actual_cost" type="number" label="Biaya aktual (Rp)" :min="0" />
        </template>

        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">
            Catatan
            <span class="text-xs text-gray-400">— wajib untuk penolakan / pengajuan pengeluaran (min. 5 karakter)</span>
          </label>
          <textarea
            v-model="actionForm.notes"
            rows="2"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
          ></textarea>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="actionModal = null">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="submitAction">Konfirmasi</BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
