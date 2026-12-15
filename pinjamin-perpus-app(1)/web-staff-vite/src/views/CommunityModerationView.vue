<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import communityService from '@/services/communityService'
import type {
  CommunityAppealItem,
  CommunityOverview,
  CommunityReportItem,
  ModerationActionKind,
} from '@/services/communityService'
import { BaseBadge, BaseButton, BaseCard, BaseModal } from '@/components/common'
import { ShieldAlert, Flag, Gavel, RefreshCw, AlertTriangle } from 'lucide-vue-next'
import { format } from 'date-fns'
import { id as localeId } from 'date-fns/locale'

const activeTab = ref<'reports' | 'appeals'>('reports')

const overview = ref<CommunityOverview | null>(null)
const reports = ref<CommunityReportItem[]>([])
const appeals = ref<CommunityAppealItem[]>([])

const isLoading = ref(false)
const isSaving = ref(false)
const error = ref('')
const notice = ref('')

const filters = reactive({
  status: '',
  priority: '',
  type: '',
  page: 1,
  per_page: 20,
})

const meta = reactive({ current_page: 1, last_page: 1, total: 0 })

const isResolveOpen = ref(false)
const selectedReport = ref<CommunityReportItem | null>(null)
const resolveForm = reactive({
  action: 'hide_content' as ModerationActionKind,
  reason_code: 'harassment',
  reason_text: '',
  duration_days: 7,
})

const isAppealOpen = ref(false)
const selectedAppeal = ref<CommunityAppealItem | null>(null)
const appealForm = reactive({ status: 'accepted' as 'accepted' | 'rejected', decision_note: '' })

const REASON_OPTIONS = [
  { code: 'harassment', label: 'Pelecekan atau intimidasi' },
  { code: 'spam', label: 'Spam atau promosi' },
  { code: 'hate_speech', label: 'Ujaran kebencian' },
  { code: 'misinformation', label: 'Informasi menyesatkan' },
  { code: 'spoiler', label: 'Spoiler tanpa penanda' },
  { code: 'sexual_content', label: 'Konten seksual' },
  { code: 'violence', label: 'Kekerasan atau ancaman' },
  { code: 'impersonation', label: 'Menyamar sebagai orang lain' },
  { code: 'other', label: 'Lainnya' },
]

const ACTION_OPTIONS: Array<{ value: ModerationActionKind; label: string; hint: string }> = [
  { value: 'no_violation', label: 'Tidak ada pelanggaran', hint: 'Laporan ditolak, konten tetap tampil.' },
  { value: 'hide_content', label: 'Sembunyikan komentar', hint: 'Komentar disembunyikan dari publik.' },
  { value: 'delete_content', label: 'Hapus komentar', hint: 'Komentar dihapus (soft delete).' },
  { value: 'warning', label: 'Peringatan', hint: 'Peringatan tercatat untuk pemilik konten.' },
  { value: 'restrict_feature', label: 'Batasi menulis komentar', hint: 'Akun tidak dapat berkomentar sementara.' },
  { value: 'suspend_account', label: 'Suspend akun', hint: 'Akun dinonaktifkan sementara.' },
]

const needsDuration = computed(() =>
  ['warning', 'restrict_feature', 'suspend_account'].includes(resolveForm.action)
)

const priorityVariant = (priority: string) =>
  priority === 'urgent' || priority === 'high' ? 'danger' : priority === 'low' ? 'default' : 'warning'

const statusVariant = (status: string) =>
  status === 'pending' ? 'warning' : status === 'resolved' ? 'success' : status === 'rejected' ? 'default' : 'info'

const typeLabel = (type: string) =>
  type === 'comment' ? 'Komentar' : type === 'reading_list' ? 'Daftar bacaan' : 'Pengguna'

const reasonLabel = (code: string) => REASON_OPTIONS.find((r) => r.code === code)?.label ?? code

const formatDate = (value: string | null) =>
  value ? format(new Date(value), 'd MMM yyyy HH:mm', { locale: localeId }) : '-'

const fetchOverview = async () => {
  try {
    const response = await communityService.getOverview()
    overview.value = response.data
  } catch {
    // overview bersifat informatif; kegagalan tidak memblokir antrean
  }
}

const fetchReports = async () => {
  isLoading.value = true
  error.value = ''
  try {
    const response = await communityService.getReports({ ...filters })
    reports.value = response.data.items
    Object.assign(meta, response.data.meta)
  } catch (err: any) {
    error.value = err?.response?.data?.message ?? 'Gagal memuat antrean laporan.'
  } finally {
    isLoading.value = false
  }
}

const fetchAppeals = async () => {
  isLoading.value = true
  error.value = ''
  try {
    const response = await communityService.getAppeals({ page: filters.page, per_page: filters.per_page })
    appeals.value = response.data.items
    Object.assign(meta, response.data.meta)
  } catch (err: any) {
    error.value = err?.response?.data?.message ?? 'Gagal memuat banding.'
  } finally {
    isLoading.value = false
  }
}

const refresh = async () => {
  await fetchOverview()
  if (activeTab.value === 'reports') await fetchReports()
  else await fetchAppeals()
}

const openResolve = (report: CommunityReportItem) => {
  selectedReport.value = report
  resolveForm.action = 'hide_content'
  resolveForm.reason_code = report.reason_code
  resolveForm.reason_text = ''
  resolveForm.duration_days = 7
  isResolveOpen.value = true
}

const submitResolve = async () => {
  if (!selectedReport.value) return
  isSaving.value = true
  error.value = ''
  try {
    await communityService.resolveReport(selectedReport.value.report_id, {
      action: resolveForm.action,
      reason_code: resolveForm.reason_code,
      reason_text: resolveForm.reason_text || reasonLabel(resolveForm.reason_code),
      ...(needsDuration.value ? { duration_days: resolveForm.duration_days } : {}),
    })
    notice.value = 'Aksi moderasi dicatat.'
    isResolveOpen.value = false
    await refresh()
  } catch (err: any) {
    error.value = err?.response?.data?.message ?? 'Gagal menyimpan aksi moderasi.'
  } finally {
    isSaving.value = false
  }
}

const openAppeal = (appeal: CommunityAppealItem) => {
  selectedAppeal.value = appeal
  appealForm.status = 'accepted'
  appealForm.decision_note = ''
  isAppealOpen.value = true
}

const submitAppeal = async () => {
  if (!selectedAppeal.value) return
  isSaving.value = true
  error.value = ''
  try {
    await communityService.decideAppeal(selectedAppeal.value.appeal_id, {
      status: appealForm.status,
      decision_note: appealForm.decision_note || undefined,
    })
    notice.value = appealForm.status === 'accepted' ? 'Banding diterima, restriksi dicabut.' : 'Banding ditolak.'
    isAppealOpen.value = false
    await refresh()
  } catch (err: any) {
    error.value = err?.response?.data?.message ?? 'Gagal memutuskan banding.'
  } finally {
    isSaving.value = false
  }
}

const goToPage = async (page: number) => {
  if (page < 1 || page > meta.last_page) return
  filters.page = page
  if (activeTab.value === 'reports') await fetchReports()
  else await fetchAppeals()
}

watch(activeTab, async () => {
  filters.page = 1
  notice.value = ''
  await refresh()
})

watch(
  () => [filters.status, filters.priority, filters.type],
  async () => {
    filters.page = 1
    if (activeTab.value === 'reports') await fetchReports()
  }
)

onMounted(refresh)
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-3">
      <div>
        <h1 class="flex items-center gap-2 text-2xl font-semibold text-gray-900">
          <ShieldAlert class="h-6 w-6 text-red-600" />
          Moderasi Komunitas
        </h1>
        <p class="mt-1 text-sm text-gray-500">
          Tinjau laporan konten sosial, catat aksi moderasi, dan putuskan banding pengguna.
        </p>
      </div>
      <BaseButton variant="secondary" :disabled="isLoading" @click="refresh">
        <RefreshCw class="mr-2 h-4 w-4" :class="{ 'animate-spin': isLoading }" />
        Muat ulang
      </BaseButton>
    </div>

    <div v-if="overview" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
      <BaseCard>
        <p class="text-xs uppercase tracking-wide text-gray-500">Laporan baru</p>
        <p class="mt-1 text-2xl font-semibold text-amber-600">{{ overview.reports.new }}</p>
        <p class="text-xs text-gray-500">{{ overview.reports.pending }} menunggu tinjauan</p>
      </BaseCard>
      <BaseCard>
        <p class="text-xs uppercase tracking-wide text-gray-500">Kasus terbuka</p>
        <p class="mt-1 text-2xl font-semibold text-blue-600">{{ overview.cases.open }}</p>
        <p class="text-xs text-gray-500">{{ overview.cases.in_review }} sedang ditinjau</p>
      </BaseCard>
      <BaseCard>
        <p class="text-xs uppercase tracking-wide text-gray-500">Banding menunggu</p>
        <p class="mt-1 text-2xl font-semibold text-purple-600">{{ overview.appeals.pending }}</p>
        <p class="text-xs text-gray-500">Perlu keputusan moderator</p>
      </BaseCard>
      <BaseCard>
        <p class="text-xs uppercase tracking-wide text-gray-500">Restriksi aktif</p>
        <p class="mt-1 text-2xl font-semibold text-red-600">{{ overview.restrictions.active }}</p>
        <p class="text-xs text-gray-500">Akun dalam pembatasan</p>
      </BaseCard>
    </div>

    <div class="flex gap-2 border-b border-gray-200">
      <button
        class="flex items-center gap-2 border-b-2 px-4 py-2 text-sm font-medium"
        :class="activeTab === 'reports' ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700'"
        @click="activeTab = 'reports'"
      >
        <Flag class="h-4 w-4" /> Antrean Laporan
      </button>
      <button
        class="flex items-center gap-2 border-b-2 px-4 py-2 text-sm font-medium"
        :class="activeTab === 'appeals' ? 'border-blue-600 text-blue-700' : 'border-transparent text-gray-500 hover:text-gray-700'"
        @click="activeTab = 'appeals'"
      >
        <Gavel class="h-4 w-4" /> Banding
      </button>
    </div>

    <div v-if="notice" class="rounded-lg bg-green-50 px-4 py-3 text-sm text-green-700">{{ notice }}</div>
    <div v-if="error" class="rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">{{ error }}</div>

    <template v-if="activeTab === 'reports'">
      <div class="flex flex-wrap gap-2">
        <select v-model="filters.status" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
          <option value="">Semua status aktif</option>
          <option value="pending">Menunggu</option>
          <option value="triaged">Ditriase</option>
          <option value="resolved">Selesai</option>
          <option value="rejected">Ditolak</option>
        </select>
        <select v-model="filters.priority" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
          <option value="">Semua prioritas</option>
          <option value="urgent">Urgent</option>
          <option value="high">Tinggi</option>
          <option value="normal">Normal</option>
          <option value="low">Rendah</option>
        </select>
        <select v-model="filters.type" class="rounded-lg border border-gray-300 px-3 py-2 text-sm">
          <option value="">Semua jenis</option>
          <option value="comment">Komentar</option>
          <option value="reading_list">Daftar bacaan</option>
          <option value="user">Pengguna</option>
        </select>
      </div>

      <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
          <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
            <tr>
              <th class="px-4 py-3">Prioritas</th>
              <th class="px-4 py-3">Jenis</th>
              <th class="px-4 py-3">Alasan</th>
              <th class="px-4 py-3">Konten</th>
              <th class="px-4 py-3">Pelapor</th>
              <th class="px-4 py-3">Kasus</th>
              <th class="px-4 py-3">Waktu</th>
              <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-if="isLoading">
              <td colspan="8" class="px-4 py-8 text-center text-gray-500">Memuat...</td>
            </tr>
            <tr v-else-if="reports.length === 0">
              <td colspan="8" class="px-4 py-8 text-center text-gray-500">Tidak ada laporan di antrean.</td>
            </tr>
            <tr v-for="report in reports" v-else :key="report.report_id" class="align-top hover:bg-gray-50">
              <td class="px-4 py-3">
                <BaseBadge :variant="priorityVariant(report.priority)">{{ report.priority }}</BaseBadge>
                <div v-if="report.is_repeat_target" class="mt-1 flex items-center gap-1 text-xs text-red-600">
                  <AlertTriangle class="h-3 w-3" /> target berulang
                </div>
              </td>
              <td class="px-4 py-3 text-gray-700">{{ typeLabel(report.reportable_type) }}</td>
              <td class="px-4 py-3">
                <div class="font-medium text-gray-900">{{ reasonLabel(report.reason_code) }}</div>
                <div v-if="report.reason_text" class="text-xs text-gray-500">{{ report.reason_text }}</div>
              </td>
              <td class="px-4 py-3 text-gray-700">
                <div class="max-w-xs truncate">{{ report.preview ?? '(konten tidak tersedia)' }}</div>
                <div class="text-xs text-gray-400">#{{ report.reportable_id }}</div>
              </td>
              <td class="px-4 py-3 text-gray-700">
                {{ report.reporter.display_name ?? '-' }}
                <div v-if="report.reporter.username" class="text-xs text-gray-400">@{{ report.reporter.username }}</div>
              </td>
              <td class="px-4 py-3 text-xs text-gray-500">{{ report.case_code ?? '-' }}</td>
              <td class="px-4 py-3 text-gray-500">{{ formatDate(report.created_at) }}</td>
              <td class="px-4 py-3 text-right">
                <BaseButton
                  v-if="report.status === 'pending' || report.status === 'triaged'"
                  size="sm"
                  @click="openResolve(report)"
                >
                  Tangani
                </BaseButton>
                <BaseBadge v-else :variant="statusVariant(report.status)">{{ report.status }}</BaseBadge>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <template v-else>
      <div class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
          <thead class="bg-gray-50 text-left text-xs uppercase tracking-wide text-gray-500">
            <tr>
              <th class="px-4 py-3">Aksi asal</th>
              <th class="px-4 py-3">Pesan pengguna</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Waktu</th>
              <th class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-gray-100">
            <tr v-if="isLoading">
              <td colspan="5" class="px-4 py-8 text-center text-gray-500">Memuat...</td>
            </tr>
            <tr v-else-if="appeals.length === 0">
              <td colspan="5" class="px-4 py-8 text-center text-gray-500">Tidak ada banding menunggu.</td>
            </tr>
            <tr v-for="appeal in appeals" v-else :key="appeal.appeal_id" class="align-top hover:bg-gray-50">
              <td class="px-4 py-3 text-gray-700">
                <div class="font-medium">{{ appeal.action ?? '-' }}</div>
                <div class="text-xs text-gray-500">{{ appeal.reason_text }}</div>
              </td>
              <td class="px-4 py-3 text-gray-700">
                <div class="max-w-md whitespace-pre-line">{{ appeal.message }}</div>
              </td>
              <td class="px-4 py-3">
                <BaseBadge :variant="appeal.status === 'pending' ? 'warning' : appeal.status === 'accepted' ? 'success' : 'default'">
                  {{ appeal.status }}
                </BaseBadge>
              </td>
              <td class="px-4 py-3 text-gray-500">{{ formatDate(appeal.created_at) }}</td>
              <td class="px-4 py-3 text-right">
                <BaseButton v-if="appeal.status === 'pending'" size="sm" @click="openAppeal(appeal)">
                  Putuskan
                </BaseButton>
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </template>

    <div class="flex items-center justify-between text-sm text-gray-500">
      <span>Total {{ meta.total }} data</span>
      <div class="flex items-center gap-2">
        <BaseButton size="sm" variant="secondary" :disabled="meta.current_page <= 1" @click="goToPage(meta.current_page - 1)">
          Sebelumnya
        </BaseButton>
        <span>Halaman {{ meta.current_page }} / {{ meta.last_page }}</span>
        <BaseButton
          size="sm"
          variant="secondary"
          :disabled="meta.current_page >= meta.last_page"
          @click="goToPage(meta.current_page + 1)"
        >
          Berikutnya
        </BaseButton>
      </div>
    </div>

    <BaseModal :is-open="isResolveOpen" title="Tindakan Moderasi" size="lg" @close="isResolveOpen = false">
      <div v-if="selectedReport" class="space-y-4">
        <div class="rounded-lg bg-gray-50 p-3 text-sm">
          <div class="font-medium text-gray-900">{{ typeLabel(selectedReport.reportable_type) }} #{{ selectedReport.reportable_id }}</div>
          <div class="mt-1 text-gray-600">{{ selectedReport.preview ?? '(konten tidak tersedia)' }}</div>
          <div class="mt-1 text-xs text-gray-500">Alasan laporan: {{ reasonLabel(selectedReport.reason_code) }}</div>
        </div>

        <div>
          <label class="mb-1 block text-sm font-medium text-gray-700">Aksi</label>
          <select v-model="resolveForm.action" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option v-for="option in ACTION_OPTIONS" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
          <p class="mt-1 text-xs text-gray-500">
            {{ ACTION_OPTIONS.find((o) => o.value === resolveForm.action)?.hint }}
          </p>
        </div>

        <div>
          <label class="mb-1 block text-sm font-medium text-gray-700">Kode alasan</label>
          <select v-model="resolveForm.reason_code" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option v-for="reason in REASON_OPTIONS" :key="reason.code" :value="reason.code">{{ reason.label }}</option>
          </select>
        </div>

        <div v-if="needsDuration">
          <label class="mb-1 block text-sm font-medium text-gray-700">Durasi (hari)</label>
          <input v-model.number="resolveForm.duration_days" type="number" min="1" max="365" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
        </div>

        <div>
          <label class="mb-1 block text-sm font-medium text-gray-700">Catatan moderator</label>
          <textarea
            v-model="resolveForm.reason_text"
            rows="3"
            class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"
            placeholder="Dasar keputusan (wajib, min. 5 karakter)"
          />
        </div>

        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="isResolveOpen = false">Batal</BaseButton>
          <BaseButton :disabled="isSaving" @click="submitResolve">Simpan Keputusan</BaseButton>
        </div>
      </div>
    </BaseModal>

    <BaseModal :is-open="isAppealOpen" title="Putuskan Banding" size="md" @close="isAppealOpen = false">
      <div v-if="selectedAppeal" class="space-y-4">
        <p class="rounded-lg bg-gray-50 p-3 text-sm text-gray-700">{{ selectedAppeal.message }}</p>

        <div>
          <label class="mb-1 block text-sm font-medium text-gray-700">Keputusan</label>
          <select v-model="appealForm.status" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="accepted">Terima banding (cabut restriksi)</option>
            <option value="rejected">Tolak banding</option>
          </select>
        </div>

        <div>
          <label class="mb-1 block text-sm font-medium text-gray-700">Catatan</label>
          <textarea v-model="appealForm.decision_note" rows="3" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" />
        </div>

        <div class="flex justify-end gap-2">
          <BaseButton variant="secondary" @click="isAppealOpen = false">Batal</BaseButton>
          <BaseButton :disabled="isSaving" @click="submitAppeal">Simpan Keputusan</BaseButton>
        </div>
      </div>
    </BaseModal>
  </div>
</template>
