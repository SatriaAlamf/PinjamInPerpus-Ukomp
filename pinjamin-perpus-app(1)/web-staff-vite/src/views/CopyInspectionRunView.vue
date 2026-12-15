<script setup lang="ts">
/**
 * Layar sesi stock opname — Blueprint v1.0 §11 (K-3).
 *
 * Ringkasan 6 angka · expected list · hasil wrong_location · kamera/USB/manual
 * · hasil tidak terbawa ke scan berikutnya · sesi dapat dibatalkan.
 */
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { copyService } from '@/services'
import type { ExpectedCopyItem, InspectionDetail, InspectionSummary } from '@/services/copyService'
import { BaseBadge, BaseButton, BaseCard, BaseModal, BaseSelect } from '@/components/common'
import CopyScanner from '@/components/copies/CopyScanner.vue'
import { useAuthStore } from '@/stores/auth'
import { ArrowLeft, CheckCircle2, ListChecks, Play, RefreshCw, XCircle } from 'lucide-vue-next'

const route = useRoute()
const router = useRouter()
const authStore = useAuthStore()

const sessionId = computed(() => Number(route.params.id))
const detail = ref<InspectionDetail | null>(null)
const expected = ref<ExpectedCopyItem[]>([])
const expectedTotal = ref(0)
const isLoading = ref(true)
const isSaving = ref(false)
const error = ref('')
const notice = ref('')

const scanCode = ref('')
const scanResult = ref<'found' | 'not_found' | 'damaged' | 'wrong_location'>('found')
const scanCondition = ref('')
const scanObservedLocation = ref('')
const scanNotes = ref('')

const completeOpen = ref(false)
const completeNotes = ref('')
const cancelOpen = ref(false)
const cancelReason = ref('')

const canRun = computed(() => authStore.hasPermission('copies.inspection.run'))
const canManage = computed(() => authStore.hasPermission('copies.inspection.manage'))
const isActive = computed(() => detail.value?.session.status === 'in_progress')
const canStart = computed(
  () => canRun.value && ['draft', 'scheduled'].includes(detail.value?.session.status ?? '')
)
const isFinished = computed(() =>
  ['completed', 'completed_with_gaps', 'cancelled'].includes(detail.value?.session.status ?? '')
)

const summary = computed<InspectionSummary>(
  () =>
    detail.value?.summary ?? {
      expected: 0,
      found: 0,
      wrong_location: 0,
      not_found: 0,
      damaged: 0,
      on_loan: 0
    }
)
const scanned = computed(
  () => summary.value.found + summary.value.not_found + summary.value.damaged + summary.value.wrong_location
)

const resultOptions = [
  { value: 'found', label: 'Ditemukan di rak' },
  { value: 'not_found', label: 'Tidak ditemukan' },
  { value: 'damaged', label: 'Ditemukan rusak' },
  { value: 'wrong_location', label: 'Ditemukan di rak salah' }
]

const conditionOptions = [
  { value: '', label: 'Tidak diubah' },
  { value: 'good', label: 'Baik' },
  { value: 'fair', label: 'Cukup' },
  { value: 'damaged', label: 'Rusak' }
]

const observedLocationOptions = computed(() => [
  { value: '', label: 'Pilih rak tempat ditemukan' },
  ...(locations.value.map(location => ({ value: String(location.id), label: `${location.code} — ${location.name}` })))
])

const locations = ref<{ id: number; code: string; name: string }[]>([])

const fetchDetail = async () => {
  isLoading.value = true
  error.value = ''

  try {
    const response = await copyService.getInspectionSession(sessionId.value, 100)
    if (response.success) detail.value = response.data
    await fetchExpected()
  } catch (err: any) {
    error.value = err?.response?.status === 404 ? 'Sesi tidak ditemukan.' : 'Gagal memuat sesi pemeriksaan.'
  } finally {
    isLoading.value = false
  }
}

const fetchExpected = async () => {
  try {
    const response = await copyService.getExpectedList(sessionId.value)
    if (response.success) {
      expected.value = response.data.items
      expectedTotal.value = response.data.total
    }
  } catch {
    /* expected list opsional */
  }
}

const fetchLocations = async () => {
  try {
    const response = await copyService.getLocations()
    if (response.success) locations.value = response.data
  } catch {
    /* tidak kritis */
  }
}

onMounted(() => {
  if (!Number.isFinite(sessionId.value) || sessionId.value <= 0) {
    error.value = 'ID sesi tidak valid.'
    isLoading.value = false
    return
  }
  fetchDetail()
  fetchLocations()
})

const startSession = async () => {
  isSaving.value = true
  error.value = ''

  try {
    const response = await copyService.startInspectionSession(sessionId.value)
    if (response.success) {
      notice.value = 'Sesi dimulai. Mulai pindai eksemplar.'
      await fetchDetail()
    }
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal memulai sesi.'
  } finally {
    isSaving.value = false
  }
}

/**
 * Blueprint §11.3: satu komponen scanner (kamera/USB/manual) — hasil scan
 * langsung dicatat dengan hasil & kondisi yang sedang dipilih.
 */
const onScannerScan = (code: string) => {
  scanCode.value = code
  void submitScan()
}

const submitScan = async () => {
  const code = scanCode.value.trim()
  if (!code) return

  isSaving.value = true
  error.value = ''

  try {
    const response = await copyService.scanInspectionSession(sessionId.value, {
      code,
      result: scanResult.value,
      condition_observed: scanCondition.value || null,
      location_observed_id: scanResult.value === 'wrong_location' ? Number(scanObservedLocation.value) || null : null,
      notes: scanNotes.value || null
    })

    if (response.success) {
      notice.value = `${code} dicatat sebagai ${scanResult.value}.`
      // Blueprint §11.3: hasil TIDAK terbawa ke scan berikutnya.
      scanCode.value = ''
      scanNotes.value = ''
      scanCondition.value = ''
      scanObservedLocation.value = ''
      scanResult.value = 'found'
      await fetchDetail()
    }
  } catch (err: any) {
    const code2 = err?.response?.data?.errors?.code
    error.value =
      [err?.response?.data?.message, code2 ? `(${code2})` : ''].filter(Boolean).join(' ') ||
      'Gagal mencatat hasil scan.'
  } finally {
    isSaving.value = false
  }
}

const completeSession = async () => {
  isSaving.value = true
  error.value = ''

  try {
    const response = await copyService.completeInspectionSession(sessionId.value, completeNotes.value || undefined)
    if (response.success) {
      completeOpen.value = false
      notice.value = 'Sesi selesai. Lihat laporan opname untuk tindak lanjut.'
      await fetchDetail()
    }
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal menyelesaikan sesi.'
  } finally {
    isSaving.value = false
  }
}

const cancelSession = async () => {
  if (cancelReason.value.trim().length < 5) {
    error.value = 'Alasan pembatalan wajib diisi (min. 5 karakter).'
    return
  }

  isSaving.value = true
  error.value = ''

  try {
    const response = await copyService.cancelInspectionSession(sessionId.value, cancelReason.value.trim())
    if (response.success) {
      cancelOpen.value = false
      notice.value = 'Sesi dibatalkan.'
      await fetchDetail()
    }
  } catch (err: any) {
    error.value = err?.response?.data?.message || 'Gagal membatalkan sesi.'
  } finally {
    isSaving.value = false
  }
}

const resultBadge = (result: string) =>
  result === 'found'
    ? 'success'
    : result === 'damaged'
      ? 'danger'
      : result === 'wrong_location'
        ? 'warning'
        : result === 'not_found'
          ? 'warning'
          : 'default'

const resultLabel = (result: string) =>
  ({
    found: 'Ditemukan',
    not_found: 'Tidak ditemukan',
    damaged: 'Rusak',
    wrong_location: 'Rak salah',
    skipped: 'Dilewati (lama)'
  })[result] ?? result

const observedLocationName = (row: { location_observed_id?: number | null; book_copy?: { location?: { code?: string; name?: string } | null } | null }) => {
  const found = locations.value.find(location => location.id === row.location_observed_id)
  return found ? `${found.code} — ${found.name}` : '—'
}

const formatDate = (value?: string | null) => (value ? new Date(value).toLocaleString('id-ID') : '—')
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-3">
        <BaseButton variant="ghost" @click="router.push('/copies/inspections')">
          <ArrowLeft class="w-4 h-4" />
        </BaseButton>
        <div>
          <h1 class="text-2xl font-bold text-gray-900">{{ detail?.session.name ?? 'Sesi Pemeriksaan' }}</h1>
          <p class="text-gray-500 font-mono text-sm">{{ detail?.session.code ?? '—' }}</p>
        </div>
      </div>
      <div class="flex gap-2">
        <BaseButton variant="ghost" :disabled="isLoading" @click="fetchDetail">
          <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': isLoading }" />
        </BaseButton>
        <BaseButton v-if="canStart" :loading="isSaving" @click="startSession">
          <Play class="w-4 h-4" /> Mulai Sesi
        </BaseButton>
        <BaseButton v-if="isActive && canRun" @click="completeOpen = true">
          <CheckCircle2 class="w-4 h-4" /> Selesaikan
        </BaseButton>
        <BaseButton v-if="canManage && !isFinished" variant="ghost" @click="cancelOpen = true">
          <XCircle class="w-4 h-4" /> Batalkan
        </BaseButton>
        <BaseButton
          v-if="isFinished && detail?.session.status !== 'cancelled'"
          variant="secondary"
          @click="router.push(`/copies/inspections/${sessionId}/report`)"
        >
          <ListChecks class="w-4 h-4" /> Laporan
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

    <div v-if="isLoading" class="py-16 text-center text-gray-500">Memuat sesi…</div>

    <template v-else-if="detail">
      <!-- Ringkasan 6 angka (§11.4) -->
      <div class="grid grid-cols-2 lg:grid-cols-6 gap-4">
        <BaseCard>
          <p class="text-sm text-gray-500">Ekspektasi</p>
          <p class="text-2xl font-bold text-gray-900">{{ summary.expected }}</p>
        </BaseCard>
        <BaseCard>
          <p class="text-sm text-gray-500">Ditemukan</p>
          <p class="text-2xl font-bold text-green-600">{{ summary.found }}</p>
        </BaseCard>
        <BaseCard>
          <p class="text-sm text-gray-500">Rak salah</p>
          <p class="text-2xl font-bold text-amber-600">{{ summary.wrong_location }}</p>
        </BaseCard>
        <BaseCard>
          <p class="text-sm text-gray-500">Tidak ditemukan</p>
          <p class="text-2xl font-bold text-red-600">{{ summary.not_found }}</p>
        </BaseCard>
        <BaseCard>
          <p class="text-sm text-gray-500">Rusak</p>
          <p class="text-2xl font-bold text-red-600">{{ summary.damaged }}</p>
        </BaseCard>
        <BaseCard>
          <p class="text-sm text-gray-500">Dipinjam</p>
          <p class="text-2xl font-bold text-blue-600">{{ summary.on_loan }}</p>
        </BaseCard>
      </div>

      <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <BaseCard class="lg:col-span-1" title="Scan Eksemplar">
          <div v-if="!isActive" class="text-sm text-gray-500">
            Sesi belum berjalan atau sudah selesai. Status:
            <span class="font-medium">{{ detail.session.status }}</span>.
          </div>

          <form v-else class="space-y-3" @submit.prevent="submitScan">
            <!-- Blueprint §11.3: kamera + USB + manual di layar sesi. -->
            <CopyScanner :loading="isSaving" :error="null" @scan="onScannerScan" />
            <BaseSelect v-model="scanResult" label="Hasil" :options="resultOptions" />
            <BaseSelect
              v-if="scanResult === 'wrong_location'"
              v-model="scanObservedLocation"
              label="Ditemukan di rak"
              :options="observedLocationOptions"
            />
            <BaseSelect v-if="scanResult !== 'not_found'" v-model="scanCondition" label="Kondisi (opsional)" :options="conditionOptions" />
            <div>
              <label class="block text-sm font-medium text-gray-700 mb-1">Catatan</label>
              <input
                v-model="scanNotes"
                type="text"
                class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
                placeholder="Opsional"
                maxlength="255"
              />
            </div>
            <p class="text-xs text-gray-500">
              Hasil tidak terbawa ke scan berikutnya. Unit dipinjam diketahui via transaksi — tidak perlu discan.
            </p>
          </form>
        </BaseCard>

        <BaseCard class="lg:col-span-2" title="Hasil Pemeriksaan">
          <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
              <thead class="bg-gray-50">
                <tr>
                  <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase">Kode</th>
                  <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase">Judul</th>
                  <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase">Hasil</th>
                  <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase">Waktu</th>
                </tr>
              </thead>
              <tbody class="divide-y divide-gray-100">
                <tr v-if="detail.inspections.length === 0">
                  <td colspan="4" class="px-3 py-8 text-center text-gray-400">Belum ada unit discan.</td>
                </tr>
                <tr v-for="row in detail.inspections" v-else :key="row.id">
                  <td class="px-3 py-2 font-mono text-xs">{{ row.book_copy?.copy_code ?? '—' }}</td>
                  <td class="px-3 py-2">
                    <p class="text-gray-900">{{ row.book_copy?.book?.title ?? '—' }}</p>
                    <p v-if="row.result === 'wrong_location'" class="text-xs text-amber-600">
                      Ditemukan di: {{ observedLocationName(row) }}
                    </p>
                    <p v-if="row.notes" class="text-xs text-gray-500">{{ row.notes }}</p>
                  </td>
                  <td class="px-3 py-2">
                    <BaseBadge :variant="resultBadge(row.result)">{{ resultLabel(row.result) }}</BaseBadge>
                  </td>
                  <td class="px-3 py-2 text-xs text-gray-500">{{ formatDate(row.inspected_at) }}</td>
                </tr>
              </tbody>
            </table>
          </div>
        </BaseCard>
      </div>

      <!-- Daftar ekspektasi (§11.2) -->
      <BaseCard title="Daftar Ekspektasi">
        <template #actions>
          <span class="text-xs text-gray-500">{{ expectedTotal }} unit dalam cakupan</span>
        </template>
        <div class="overflow-x-auto max-h-96 overflow-y-auto">
          <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 sticky top-0">
              <tr>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase">Kode</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase">Judul</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase">Kategori</th>
                <th class="px-3 py-2 text-left text-xs font-semibold text-gray-600 uppercase">Discan</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
              <tr v-if="expected.length === 0">
                <td colspan="4" class="px-3 py-8 text-center text-gray-400">Tidak ada data.</td>
              </tr>
              <tr v-for="item in expected" v-else :key="item.id">
                <td class="px-3 py-2 font-mono text-xs">{{ item.copy_code }}</td>
                <td class="px-3 py-2">{{ item.title ?? '—' }}</td>
                <td class="px-3 py-2">
                  <BaseBadge :variant="item.category === 'on_shelf' ? 'default' : 'info'">
                    {{ item.category === 'on_shelf' ? 'Di rak' : 'Via transaksi' }}
                  </BaseBadge>
                </td>
                <td class="px-3 py-2">
                  <BaseBadge :variant="item.scanned ? 'success' : 'default'">{{ item.scanned ? 'Ya' : 'Belum' }}</BaseBadge>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="mt-2 flex items-center gap-1 text-xs text-gray-500">
          <ListChecks class="w-3.5 h-3.5" />
          Unit "via transaksi" sedang dipinjam — tidak wajib discan.
        </p>
      </BaseCard>
    </template>

    <BaseModal :is-open="completeOpen" title="Selesaikan Sesi" size="md" @close="completeOpen = false">
      <div class="space-y-4">
        <p class="text-sm text-gray-600">
          Sesi akan ditutup dan hasilnya dikunci. Temuan (tidak ditemukan, rak salah, rusak) ditindaklanjuti lewat laporan opname — tidak ada penandaan otomatis.
        </p>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Catatan penutup</label>
          <textarea
            v-model="completeNotes"
            rows="3"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
          ></textarea>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="completeOpen = false">Batal</BaseButton>
          <BaseButton :loading="isSaving" @click="completeSession">Selesaikan Sesi</BaseButton>
        </div>
      </template>
    </BaseModal>

    <BaseModal :is-open="cancelOpen" title="Batalkan Sesi" size="md" @close="cancelOpen = false">
      <div class="space-y-4">
        <p class="text-sm text-gray-600">Sesi yang dibatalkan tidak dapat dilanjutkan. Hasil yang sudah tercatat tetap tersimpan sebagai riwayat.</p>
        <div>
          <label class="block text-sm font-medium text-gray-700 mb-1">Alasan pembatalan <span class="text-red-500">*</span></label>
          <textarea
            v-model="cancelReason"
            rows="3"
            class="w-full px-4 py-2.5 rounded-lg border border-gray-300 focus:outline-none focus:ring-2 focus:ring-primary-500"
            placeholder="Minimal 5 karakter"
          ></textarea>
        </div>
      </div>
      <template #footer>
        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="cancelOpen = false">Kembali</BaseButton>
          <BaseButton variant="danger" :loading="isSaving" @click="cancelSession">Batalkan Sesi</BaseButton>
        </div>
      </template>
    </BaseModal>
  </div>
</template>
